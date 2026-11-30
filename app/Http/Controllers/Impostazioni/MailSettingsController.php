<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Impostazioni;

use App\Http\Controllers\Controller;
use App\Models\MailLog;
use App\Notifications\Impostazioni\ProvaDellaPostaNotification;
use App\Services\Posta\CaselleDelloStudio;
use App\Services\Posta\ErroreDellaPec;
use App\Services\Posta\ImprontaDellaCasella;
use App\Services\Posta\MotivoDellaProva;
use App\Services\Posta\ProveDelleCaselle;
use App\Settings\MailSettings;
use App\Support\FunzioniInstallazione;
use App\Support\SegretoCifrato;
use App\Traits\HandleFlashMessages;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * MailSettingsController
 *
 * Gestisce la configurazione del sistema di invio email dal pannello
 * amministrativo. Le impostazioni vengono salvate nel database tramite
 * Spatie Laravel Settings e applicate a runtime dal MailConfigServiceProvider.
 *
 * Driver supportati: smtp, sendmail, phpmail (la posta dell'hosting: la funzione mail() di PHP).
 *
 * La password SMTP salvata vale solo verso il server per cui è stata salvata: stesso host, porta e
 * cifratura. Con il campo della password vuoto, la prova e il salvataggio verso un'altra destinazione
 * chiedono di riscriverla: la password salvata non parte mai verso un server diverso da quello per cui
 * è stata scritta, e non resta accanto a un server nuovo (Coda 311). La password salvata che non si
 * legge più (la chiave dell'applicazione è cambiata) non parte: la pagina lo dice e la prova chiede di
 * riscriverla (Coda 760).
 *
 * Dalla 1.12.0-beta.13 la pagina è l'elenco delle caselle dello studio (decisione 572): la posta, qui, e
 * la casella PEC ({@see CasellaPecController}). Il programma ricorda l'ultima prova di ogni casella con
 * l'impronta della casella provata ({@see ProveDelleCaselle}); dove la posta la prepara chi gestisce
 * l'installazione, salvarla e provarla rispondono 403.
 */
class MailSettingsController extends Controller
{
    use HandleFlashMessages;

    /**
     * Mostra la pagina di configurazione email.
     * Passa al frontend le impostazioni correnti, l'host SMTP dal .env
     * (per mostrare lo stato del fallback) e un flag che indica se
     * la password è già salvata (per gestire il placeholder dinamico).
     * La password non esce, nemmeno cifrata: la pagina sa solo se c'è e se si legge (Code 311 e 760).
     */
    public function edit(Request $request, MailSettings $settings, CaselleDelloStudio $caselle)
    {
        return Inertia::render('impostazioni/impostazioniMail', [
            // L'ultima prova (con l'impronta) e il giorno dell'impostazione sono del programma: la pagina li legge già scritti in `caselle`.
            'settings'      => Arr::except($settings->toArray(), ['mail_password', 'mail_impostata_il', 'mail_ultima_prova', 'promemoria_convocazioni']),
            'mail_host_env' => config('mail.mailers.smtp.host'),
            'password_set'  => SegretoCifrato::decifra($settings->mail_password) !== null,
            // C'è ma non si decifra più (Coda 760): va riscritta.
            'password_illeggibile' => SegretoCifrato::illeggibile($settings->mail_password),
            'caselle'       => ['posta' => $caselle->posta(), 'pec' => $caselle->pec()],
            'invii'         => $caselle->invii(),
            // «Prima imposta la casella PEC dello studio» porta qui con la PEC aperta (proposta 11).
            'apri'          => in_array($request->query('apri'), ['posta', 'pec'], true) ? $request->query('apri') : null,
            'promemoria'    => self::promemoriaPerLaPagina($settings),
        ]);
    }

    /**
     * «Promemoria per email delle convocazioni da spedire»: si cambia da solo, senza salvare la casella. È dello studio, non della casella: si cambia anche
     * dove la posta la prepara chi gestisce l'installazione, e non chiede la password ridigitata, perché non manda la posta altrove. Il cambio è una riga
     * della «Storia» della pagina ({@see \App\Services\RegistroModifiche\ImpostazioniNelRegistro}).
     */
    public function promemoria(Request $request, MailSettings $settings)
    {
        $request->validate(['acceso' => ['required', 'boolean']]);
        $settings->promemoria_convocazioni = $request->boolean('acceso');
        $settings->save();

        return back();
    }

    /** L'interruttore e la sua riga «Adesso»: acceso di serie; senza un server di posta il promemoria non parte, e la riga lo dice. @return array{acceso: bool, adesso: string} */
    private static function promemoriaPerLaPagina(MailSettings $settings): array
    {
        $acceso = (bool) $settings->promemoria_convocazioni;

        return [
            'acceso' => $acceso,
            'adesso' => match (true) {
                ! $acceso => 'Adesso: spento. Il compito resta nell\'Action inbox, senza email.',
                \App\Services\Gestionale\Ricevute\EmissioneRicevute::senzaServerPosta() => 'Adesso: acceso, ma senza un server di posta il promemoria non parte.',
                default => 'Adesso: acceso. A chi ha preparato l\'assemblea, due giorni lavorativi prima del giorno limite per spedire la convocazione e la mattina '
                    . 'di quel giorno, se restano avvisi da spedire.',
            },
        ];
    }

    /**
     * Salva la configurazione email nel database.
     *
     * Logica di validazione condizionale:
     * - I campi SMTP (host, port, password) sono obbligatori solo se
     *   il driver è smtp E la configurazione è abilitata.
     * - Con sendmail non servono credenziali, solo il mittente.
     * - La password viene criptata prima del salvataggio.
     * - Se l'utente non reinserisce la password, quella esistente viene mantenuta, ma solo se server,
     *   porta e cifratura restano quelli salvati: verso un'altra destinazione va riscritta (Coda 311).
     * - Quando si passa a sendmail, i campi SMTP vengono azzerati.
     */
    public function update(Request $request, MailSettings $settings)
    {
        $this->nonDellInstallazione();

        $driver = $request->mail_driver ?? 'smtp';

        $rules = [
            'mail_enabled'      => 'boolean',
            'mail_driver'       => 'required|in:smtp,sendmail,phpmail',
            'mail_from_address' => 'required|email',
            'mail_from_name'    => 'nullable|string',
        ];

        // Campi SMTP obbligatori solo se il driver è smtp e la mail è abilitata
        if ($request->boolean('mail_enabled') && $driver === 'smtp') {
            $rules['mail_host'] = 'required|string';
            $rules['mail_port'] = 'required|numeric';
            // Password obbligatoria solo al primo salvataggio (quando non esiste ancora)
            $rules['mail_password'] = empty($settings->mail_password)
                ? 'required|string'
                : 'nullable|string';
        }

        $request->validate($rules);

        // Anche con la posta spenta: il server salvato oggi è quello verso cui la password partirà
        // quando la posta si riaccende.
        if ($driver === 'smtp' && $this->usaPasswordSalvata($request, $settings) && ! $this->stessaDestinazione($request, $settings)) {
            throw ValidationException::withMessages([
                'mail_password' => __('impostazioni.error_save_mail_password_required'),
            ]);
        }

        try {
            $improntaDiPrima = ProveDelleCaselle::improntaDellaPosta($settings);

            $settings->mail_enabled      = $request->boolean('mail_enabled');
            $settings->mail_driver       = $driver;
            $settings->mail_from_address = $request->mail_from_address;
            $settings->mail_from_name    = $request->mail_from_name;

            if ($driver === 'smtp') {
                $settings->mail_host       = $request->mail_host;
                $settings->mail_port       = (int) $request->mail_port;
                $settings->mail_username   = $request->mail_username;
                $settings->mail_encryption = $request->mail_encryption;
                // Aggiorna la password solo se l'utente ne ha inserita una nuova
                if ($request->filled('mail_password')) {
                    $settings->mail_password = Crypt::encryptString($request->mail_password);
                }
            } else {
                // Sendmail e la posta dell'hosting non usano credenziali SMTP — puliamo i campi per consistenza
                $settings->mail_host       = null;
                $settings->mail_port       = 587; // valore di default
                $settings->mail_username   = null;
                $settings->mail_password   = null;
                $settings->mail_encryption = null;
            }

            // Il modo, il server, la porta, la cifratura, l'utente o la password cambiati: la casella torna «Da provare» (l'ultima prova ha
            // un'altra impronta) e la riga «Adesso» dice da quando è impostata così.
            $improntaDopo = ProveDelleCaselle::improntaDellaPosta($settings);
            if ($improntaDopo !== null && ($improntaDopo !== $improntaDiPrima || $settings->mail_impostata_il === null)) {
                $settings->mail_impostata_il = now()->toIso8601String();
            }

            $settings->save();

            return back()->with($this->flashSuccess(__('impostazioni.success_save_mail_settings')));

        } catch (\Exception $e) {
            return back()->with($this->flashError(__('impostazioni.error_save_mail_settings')));
        }
    }

    /**
     * Esegue un test di invio email con la configurazione corrente del form.
     *
     * Applica temporaneamente la configurazione a runtime (senza salvarla)
     * e tenta l'invio di una email di prova all'indirizzo specificato.
     * In caso di errore, salva il dettaglio nel MailLog per diagnostica.
     *
     * Nota: usa i valori del form, non quelli già salvati nel DB,
     * così l'utente può testare prima di salvare. Per la password,
     * se il form è vuoto usa quella già salvata nel DB (decriptata), ma solo verso
     * il server salvato (Coda 311).
     *
     * I due controlli stanno fuori dal `try`: un indirizzo non valido o la password da riscrivere
     * sono errori del modulo (422), non prove fallite, e non vanno nel registro delle email.
     */
    public function testConnection(Request $request, MailSettings $settings)
    {
        $this->nonDellInstallazione();

        $driver = $request->mail_driver ?? 'smtp';

        $request->validate(['test_email' => ['required', 'email']]);

        $passwordSalvata = $driver === 'smtp' && $this->usaPasswordSalvata($request, $settings);

        // La password salvata che non si legge più non si prova: non ha niente da mandare al server (Coda 760).
        if ($passwordSalvata && SegretoCifrato::illeggibile($settings->mail_password)) {
            return response()->json([
                'success' => false,
                'campo' => 'password',
                'message' => __('impostazioni.error_test_mail_password_unreadable'),
            ], 422);
        }

        if ($passwordSalvata && ! $this->stessaDestinazione($request, $settings)) {
            return response()->json([
                'success' => false,
                'message' => __('impostazioni.error_test_mail_password_required'),
            ], 422);
        }

        // La casella provata, per ricordare la prova (decisione 572): vale per la casella salvata solo se è la stessa.
        $password = $passwordSalvata ? SegretoCifrato::decifra($settings->mail_password) : $request->mail_password;
        $impronta = match ($driver) {
            'smtp' => ImprontaDellaCasella::di('smtp', $request->mail_host, $request->mail_port, $request->mail_encryption, $request->mail_username, $password),
            'phpmail' => ImprontaDellaCasella::postaDellHosting(),
            default => ImprontaDellaCasella::sendmail(),
        };

        try {
            if ($driver === 'smtp') {
                // Priorità alla password del form; quella salvata solo verso il server salvato (calcolata sopra)

                Config::set('mail.default', 'smtp');
                Config::set('mail.mailers.smtp.host',       $request->mail_host);
                Config::set('mail.mailers.smtp.port',       (int) $request->mail_port);
                Config::set('mail.mailers.smtp.username',   $request->mail_username);
                Config::set('mail.mailers.smtp.password',   $password);
                Config::set('mail.mailers.smtp.encryption', $request->mail_encryption);
                // Vedi MailConfigServiceProvider::applySmtpConfig(): 'scheme' è la chiave
                // che Laravel usa davvero per decidere TLS/SSL, non 'encryption'.
                Config::set('mail.mailers.smtp.scheme', $request->mail_encryption === 'ssl' ? 'smtps' : null);
            } elseif ($driver === 'phpmail') {
                // La posta dell'hosting: la funzione mail() di PHP, senza credenziali
                Config::set('mail.mailers.phpmail', ['transport' => 'phpmail']);
                Config::set('mail.default', 'phpmail');
            } else {
                // Sendmail: nessuna credenziale necessaria
                Config::set('mail.default', 'sendmail');
            }

            Config::set('mail.from.address', $request->mail_from_address);
            Config::set('mail.from.name',    $request->mail_from_name ?? 'KondoManager');

            // Forza la ricreazione del mailer con i nuovi parametri
            if (app()->resolved('mail.manager')) {
                app('mail.manager')->forgetMailers();
            }

            // Composta come le email vere, in testo e HTML: sulla posta dell'hosting una di solo testo prende una scritta in fondo che le altre non hanno,
            // e una riga sola finiva nello spam mentre le ricevute arrivavano (Coda 875).
            Notification::route('mail', $request->test_email)->notifyNow(new ProvaDellaPostaNotification((string) $request->mail_from_address));

            ProveDelleCaselle::ricordaPosta(true, null, (string) $request->test_email, $impronta);

            // Solo «success», come prima: il giorno e l'ora della prova la pagina li scrive da sé (Coda 121, controprova).
            return response()->json(['success' => true]);

        } catch (\Exception $e) {
            // Il motivo va anche nel registro del programma (storage/logs/laravel.log), il primo posto dove si guarda: il messaggio
            // dell'eccezione può nominare destinatario e mittente, la password non c'è mai (Coda 121).
            Log::error('Prova di invio email fallita: ' . $e->getMessage(), [
                'driver' => $driver,
                'host' => $driver === 'smtp' ? $request->mail_host : null,
                'porta' => $driver === 'smtp' ? (int) $request->mail_port : null,
                'cifratura' => $driver === 'smtp' ? $request->mail_encryption : null,
            ]);

            // Salva il fallimento nel log email per diagnostica
            MailLog::create([
                'recipient'     => $request->test_email,
                'subject'       => ProvaDellaPostaNotification::oggetto(),
                'mailer'        => $driver,
                'status'        => 'failed',
                'error_message' => $e->getMessage(),
                'sent_at'       => now(),
            ]);

            ProveDelleCaselle::ricordaPosta(false, $e->getMessage(), (string) $request->test_email, $impronta);

            // Il suggerimento è una chiave a parte: il motivo della libreria resta quello che il registro delle email e quello del programma hanno scritto.
            // Il motivo in parole semplici e l'azione giusta (decisione 572, proposta 7) sono un'altra chiave ancora.
            $risposta = [
                'success' => false,
                'message' => $e->getMessage(),
                'motivo' => MotivoDellaProva::per(ErroreDellaPec::motivo($e->getMessage()), 'posta'),
            ];

            // Con Sendmail su un hosting condiviso PHP ha spenta proc_open: il programma sendmail non si può lanciare (Coda 720).
            if ($driver === 'sendmail' && stripos($e->getMessage(), 'proc_open') !== false) {
                $risposta['motivo'] = [
                    'chiave' => MotivoDellaProva::ALTRO,
                    'titolo' => 'Questo hosting non permette di lanciare il programma sendmail.',
                    'fai' => 'Scegli «La posta dell\'hosting» o un server di posta (SMTP).',
                    'breve' => 'questo hosting non permette di lanciare il programma sendmail',
                    'azione' => null,
                ];
            }

            if (($suggerimento = $this->suggerimentoDelRifiuto($e->getMessage(), (int) $request->mail_port)) !== null) {
                $risposta['suggerimento'] = $suggerimento;
            }

            return response()->json($risposta, 500);
        }
    }

    /**
     * Sotto la prova fallita, quando la connessione è stata rifiutata e la porta non è la 587: una frase che dice le due cause possibili (il server di
     * posta non accetta quella porta, o il provider del server blocca le connessioni in uscita su quella porta) e la strada che di solito apre (Coda 121).
     *
     * Il rifiuto esce dal sistema operativo prima di qualsiasi byte SMTP e la libreria lo scrive «Connection could not be established with host …
     * (Connection refused)»: solo quella forma conta. Un tempo scaduto, la risposta di un server che si è raggiunto (anche se il suo testo nomina un
     * rifiuto) e la 587 rifiutata non hanno il suggerimento, e neppure una porta vuota: la prova non sa quale porta ha usato. Con sendmail la richiesta
     * porta lo stesso la porta del modulo, ma il messaggio non ha quella forma: non serve un controllo a parte sul driver.
     */
    private function suggerimentoDelRifiuto(string $motivo, int $porta): ?string
    {
        if ($porta <= 0 || $porta === 587) {
            return null;
        }

        $eUnRifiutoDellaConnessione = str_starts_with($motivo, 'Connection could not be established with host')
            && str_ends_with($motivo, '(Connection refused)');

        return $eUnRifiutoDellaConnessione
            ? __('impostazioni.error_test_mail_connection_refused', ['porta' => $porta])
            : null;
    }

    /** Dove la posta la prepara chi gestisce l'installazione, lo studio non la cambia né la prova (decisione 572). */
    private function nonDellInstallazione(): void
    {
        abort_if(FunzioniInstallazione::postaDellInstallazione(), 403, 'La posta la prepara chi gestisce questa installazione: qui non si cambia.');
    }

    /**
     * Il campo della password è vuoto e una password è salvata: si userebbe quella salvata.
     * «Vuoto» come per il salvataggio (`filled`): una password «0» è una password.
     */
    private function usaPasswordSalvata(Request $request, MailSettings $settings): bool
    {
        return ! $request->filled('mail_password') && ! empty($settings->mail_password);
    }

    /**
     * Server, porta e cifratura della richiesta sono quelli salvati? L'host senza maiuscole e spazi,
     * la porta come numero, la cifratura con «nessuna» scritta in qualunque modo (la pagina manda la
     * stringa "null"): così anche il passaggio a una connessione in chiaro sullo stesso server conta
     * come un'altra destinazione. L'utente non conta: la password andrebbe comunque al server salvato.
     */
    private function stessaDestinazione(Request $request, MailSettings $settings): bool
    {
        return $this->normalizzaHost($request->input('mail_host')) === $this->normalizzaHost($settings->mail_host)
            && (int) $request->input('mail_port') === (int) $settings->mail_port
            && $this->normalizzaCifratura($request->input('mail_encryption')) === $this->normalizzaCifratura($settings->mail_encryption);
    }

    private function normalizzaHost(mixed $host): string
    {
        return is_scalar($host) ? strtolower(trim((string) $host)) : '';
    }

    private function normalizzaCifratura(mixed $cifratura): string
    {
        $cifratura = is_scalar($cifratura) ? strtolower(trim((string) $cifratura)) : '';

        return in_array($cifratura, ['', 'null', 'none'], true) ? '' : $cifratura;
    }
}