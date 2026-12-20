<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Impostazioni;

use App\Enums\Role as RoleEnum;
use App\Http\Controllers\Controller;
use App\Http\Middleware\ConfermaPasswordRecente;
use App\Http\Requests\Settings\CreateImpostazioniGeneraliRequest;
use App\Models\ComunicazioneLettura;
use App\Models\Condominio;
use App\Settings\GeneralSettings;
use App\Support\Comunicazioni\LettureComunicazione;
use App\Support\Pianificatore\StatoDelPianificatore;
use App\Support\RilevatoreDelLocale;
use App\Traits\HandleFlashMessages;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Spatie\Permission\Models\Role;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class ImpostazioniGeneraliController extends Controller
{
    use HandleFlashMessages;

    /**
     * Show general settings page
     */
    public function __invoke(GeneralSettings $settings): Response
    {
        Gate::authorize('manage', $settings);

        $user = Auth::user();

        $roles = Role::select('id', 'name')->get();
        $logoOnline = ImpostazioniLogoOnlineController::perLePagine();
        
        return Inertia::render('impostazioni/impostazioniGenerali', [
            'can_register'             => (bool) $settings->user_frontend_registration,
            'language'                 => (string) $settings->language,
            'app_name'                 => (string) $settings->app_name,
            'open_condominio_on_login' => $user->userPreferences->open_condominio_on_login,
            'default_condominio_id'    => $user->userPreferences->default_condominio_id,
            'condomini'                => Condominio::select('id','nome')->get(),
            'default_user_role'        => (string) $settings->default_user_role,
            'commenti_segnalazioni_moderati_di_serie' => (bool) $settings->commenti_segnalazioni_moderati_di_serie,
            'commenti_comunicazioni_moderati_di_serie' => (bool) $settings->commenti_comunicazioni_moderati_di_serie,
            'allegati_moderati_di_serie' => (bool) $settings->allegati_moderati_di_serie,
            'allegati_massimo_per_elemento' => (int) $settings->allegati_massimo_per_elemento,
            'segnalazioni_assegnazione_visibile_nel_portale' => (bool) $settings->segnalazioni_assegnazione_visibile_nel_portale,
            'segnalazioni_assegnazione_porta_in_lavorazione' => (bool) $settings->segnalazioni_assegnazione_porta_in_lavorazione,
            'comunicazioni_registra_aperture' => (bool) $settings->comunicazioni_registra_aperture,
            'errori_avviso_dalla_pagina' => (bool) $settings->errori_avviso_dalla_pagina,
            'due_fattori_obbligatoria_pannello' => (bool) $settings->due_fattori_obbligatoria_pannello,
            'portale_condomini'        => (bool) $settings->portale_condomini,
            'pianificatore_interno'    => (bool) $settings->pianificatore_interno,
            'pianificatore_interno_modo' => self::modoDelPianificatoreInterno(),
            'ultimo_giro_del_pianificatore' => self::ultimoGiroDelPianificatore(),
            'per_andare_online'        => self::controlliPerAndareOnline(),
            // La terza card: i lavori in coda non ancora presi, e se il più vecchio aspetta da troppo.
            'lavori_in_attesa'         => ['quanti' => StatoDelPianificatore::lavoriInAttesa(), 'arretrato' => StatoDelPianificatore::arretrato(),
                'gira' => self::qualcosaFaGirareILavori()],
            'aperture_registrate'      => ComunicazioneLettura::whereNotNull('aperta_il')->count(),
            'default_per_page'         => (int) $settings->default_per_page,
            // Il logo online (decisione 1341): gli indirizzi per l'anteprima, e il file più grande che il server prende.
            'logo_online_url'          => $logoOnline['logo'],
            'icona_online_url'         => $logoOnline['icona'],
            'limite_logo_online'       => \App\Support\LimiteCaricamento::etichetta(2.0),
            // Il 100 resta fuori: il portale condòmino non ha un selettore per le righe, quindi un
            // valore globale così alto gli darebbe cento schede da scorrere e nessun comando per
            // ridurle. Chi lavora sul gestionale può comunque sceglierlo tabella per tabella.
            'per_page_disponibili'     => array_values(array_filter(
                config('pagination.consentite') ?? [],
                fn (int $v) => $v <= 50,
            )),
            'roles'                    => $roles,
            // Coda 258, decisione 134.1: il ruolo della registrazione lo cambia solo un amministratore, e la
            // pagina lo dice a chi non lo è invece di lasciarglielo scegliere.
            'ruolo_registrazione_modificabile' => $user->hasRole(RoleEnum::AMMINISTRATORE->value),
        ]);
    }

    /**
     * Store updated settings
     */
    public function store(CreateImpostazioniGeneraliRequest $request, GeneralSettings $settings): RedirectResponse|SymfonyResponse
    {

        Gate::authorize('manage', $settings);

        // Coda 261, decisione 134.1: cambiare il ruolo della registrazione pubblica vale quanto concederlo a
        // chiunque si registri, e chiede la password ridigitata da poco. Lo stesso vale per accendere la
        // registrazione quando quel ruolo non è `utente` né `fornitore`: da lì chiunque si registra riceve
        // i suoi poteri. Salvare il resto con lo stesso ruolo, spegnere la registrazione o lasciarla accesa
        // non chiede niente.
        $ruolo = $request->validated('default_user_role');
        $accendeConPoteri = $request->validated('user_frontend_registration')
            && ! $settings->user_frontend_registration
            && ! in_array($ruolo, RoleEnum::concedibiliDaTutti(), true);

        if (($ruolo !== $settings->default_user_role || $accendeConPoteri)
            && ConfermaPasswordRecente::scaduta($request)) {
            return ConfermaPasswordRecente::richiedi($request, 'impostazioni.generali');
        }

        try {

            $user = Auth::user();

            $validated = $request->validated();

            $settings->user_frontend_registration = $validated['user_frontend_registration'];
            $settings->language = $validated['language'];
            $settings->app_name = $validated['app_name'];
            $settings->default_user_role = $validated['default_user_role'];
            if (array_key_exists('commenti_segnalazioni_moderati_di_serie', $validated)) {
                $settings->commenti_segnalazioni_moderati_di_serie = (bool) $validated['commenti_segnalazioni_moderati_di_serie'];
            }
            if (array_key_exists('commenti_comunicazioni_moderati_di_serie', $validated)) {
                $settings->commenti_comunicazioni_moderati_di_serie = (bool) $validated['commenti_comunicazioni_moderati_di_serie'];
            }
            if (array_key_exists('allegati_moderati_di_serie', $validated)) {
                $settings->allegati_moderati_di_serie = (bool) $validated['allegati_moderati_di_serie'];
            }
            if (array_key_exists('allegati_massimo_per_elemento', $validated)) {
                $settings->allegati_massimo_per_elemento = (int) $validated['allegati_massimo_per_elemento'];
            }
            if (array_key_exists('segnalazioni_assegnazione_visibile_nel_portale', $validated)) {
                $settings->segnalazioni_assegnazione_visibile_nel_portale = (bool) $validated['segnalazioni_assegnazione_visibile_nel_portale'];
            }
            if (array_key_exists('segnalazioni_assegnazione_porta_in_lavorazione', $validated)) {
                $settings->segnalazioni_assegnazione_porta_in_lavorazione = (bool) $validated['segnalazioni_assegnazione_porta_in_lavorazione'];
            }
            if (array_key_exists('comunicazioni_registra_aperture', $validated)) {
                $settings->comunicazioni_registra_aperture = (bool) $validated['comunicazioni_registra_aperture'];
            }
            if (array_key_exists('errori_avviso_dalla_pagina', $validated)) {
                $settings->errori_avviso_dalla_pagina = (bool) $validated['errori_avviso_dalla_pagina'];
            }
            if (array_key_exists('due_fattori_obbligatoria_pannello', $validated)) {
                $settings->due_fattori_obbligatoria_pannello = (bool) $validated['due_fattori_obbligatoria_pannello'];
            }
            // Accendere il portale non pubblica le bozze e non manda niente: cambia che cosa parte da qui in avanti.
            if (array_key_exists('portale_condomini', $validated)) {
                $settings->portale_condomini = (bool) $validated['portale_condomini'];
            }
            // Dove il pianificatore lo fa girare il contenitore o chi gestisce l'installazione l'interruttore è fermo: il valore salvato non cambia.
            if (array_key_exists('pianificatore_interno', $validated) && self::modoDelPianificatoreInterno() === 'interruttore') {
                $settings->pianificatore_interno = (bool) $validated['pianificatore_interno'];
            }
            $settings->default_per_page = $validated['default_per_page'];
            $settings->save();

            $userPreferences = $user->userPreferences;

            $userPreferences->open_condominio_on_login = $validated['open_condominio_on_login'];
            $userPreferences->default_condominio_id = $validated['open_condominio_on_login']
                ? $validated['default_condominio_id']
                : null;

            app()->setLocale($settings->language);
            config(['app.name' => $settings->app_name]);

            $userPreferences->save();

         } catch (\Exception $e) {

            Log::error('Error saving general settings: ' . $e->getMessage());

            return back()->with(
                $this->flashError(__('impostazioni.error_save_general_settings'))
            );
        }

        return back()->with(
            $this->flashSuccess(__('impostazioni.success_save_general_settings'))
        );

    }

    /**
     * Come si mostra l'interruttore «Pianificatore interno»: `interruttore` dove lo sceglie lo studio; `contenitore` dove il pianificatore
     * lo fa girare il contenitore (fermo, con la frase); `installazione` dove lo gestisce chi gestisce l'installazione (non si mostra).
     */
    public static function modoDelPianificatoreInterno(): string
    {
        if ((bool) config('kondomanager.pianificatore_dell_installazione', false)) {
            return 'installazione';
        }

        return (bool) config('kondomanager.container', false) ? 'contenitore' : 'interruttore';
    }

    /** L'ultimo giro del pianificatore, in ISO; `null` se non ha girato di recente. */
    private static function ultimoGiroDelPianificatore(): ?string
    {
        return StatoDelPianificatore::battito()?->toIso8601String();
    }

    /**
     * I controlli «per andare online» col portale acceso: l'indirizzo pubblico, la posta, il pianificatore e la coda. Ognuno dice se è a posto, la frase, i consigli
     * per sistemarlo quando non c'è un pulsante che lo fa e, se serve, l'azione che lo sistema. Accendere il portale non si blocca: si avvisa.
     *
     * @return list<array{chiave: string, a_posto: bool, frase: string, consigli: list<string>, azione: ?array{etichetta: string, url: string}}>
     */
    private static function controlliPerAndareOnline(): array
    {
        $indirizzo = (string) config('app.url');
        $host = parse_url(preg_match('#^[a-z][a-z0-9+.-]*://#i', $indirizzo) ? $indirizzo : 'http://'.$indirizzo, PHP_URL_HOST) ?: $indirizzo;
        $indirizzoLocale = $indirizzo === '' || RilevatoreDelLocale::eLocale($indirizzo);

        $mailer = (string) config('mail.default');
        $postaSpenta = in_array($mailer, ['log', 'array'], true);

        return [
            [
                'chiave' => 'indirizzo',
                'a_posto' => ! $indirizzoLocale,
                'frase' => $indirizzoLocale ? self::fraseDellIndirizzoLocale($host) : 'L\'indirizzo «'.$host.'» si raggiunge da internet.',
                'consigli' => $indirizzoLocale ? self::consigliPerLIndirizzo() : [],
                'azione' => null,
            ],
            [
                'chiave' => 'posta',
                'a_posto' => ! $postaSpenta,
                'frase' => $postaSpenta ? 'La posta non parte: manca il server di posta.' : 'La posta ha il suo server.',
                'consigli' => [],
                'azione' => $postaSpenta ? ['etichetta' => 'Configura la posta', 'url' => route('impostazioni.mail')] : null,
            ],
            self::controlloDelPianificatore(),
            self::controlloDellaCoda(),
        ];
    }

    /** Che cosa vuol dire un indirizzo di questo computer o della rete dello studio, per chi accende il portale. */
    private static function fraseDellIndirizzoLocale(string $host): string
    {
        $conseguenza = 'i condòmini non lo raggiungono, e i link nelle email (inviti, recupero della password) non si aprono.';

        return match (true) {
            $host === '' => 'L\'indirizzo dell\'installazione non è scritto: '.$conseguenza,
            RilevatoreDelLocale::eLaMacchinaStessa($host) => 'L\'indirizzo «'.$host.'» si apre solo da questo computer: '.$conseguenza,
            default => 'L\'indirizzo «'.$host.'» vale solo su questo computer o nella rete dello studio: '.$conseguenza,
        };
    }

    /**
     * Come si sistema l'indirizzo: dal pannello non si cambia, sta in `APP_URL` del file `.env` (come dice il README); con Docker il contenitore lo legge
     * quando si ricrea (come dice la guida del Synology).
     *
     * @return list<string>
     */
    private static function consigliPerLIndirizzo(): array
    {
        return [
            'Su un server con un dominio: scrivi l\'indirizzo vero in «APP_URL» nel file «.env», per esempio «https://condominio.tuostudio.it», e ricarica questa pagina. Con Docker, prima ricrea il contenitore perché lo legga.',
            'Su questo computer: per il portale serve un server raggiungibile da internet, con un dominio. Finché non c\'è, il portale si può spegnere: lo studio lavora lo stesso.',
        ];
    }

    /** @return array{chiave: string, a_posto: bool, frase: string, consigli: list<string>, azione: ?array{etichetta: string, url: string}} */
    private static function controlloDelPianificatore(): array
    {
        $gira = StatoDelPianificatore::vivo();
        $aPosto = $gira || StatoDelPianificatore::pianificatoreInternoAcceso();

        return [
            'chiave' => 'pianificatore',
            'a_posto' => $aPosto,
            'frase' => $gira ? 'Il pianificatore gira.'
                : ($aPosto ? 'Il pianificatore gira mentre usi il programma.' : 'Il pianificatore non gira: scadenze e promemoria non si aggiornano.'),
            'consigli' => [],
            'azione' => ! $aPosto && self::modoDelPianificatoreInterno() === 'interruttore'
                ? ['etichetta' => 'Accendi il pianificatore interno', 'url' => route('impostazioni.generali').'#pianificatore-interno']
                : null,
        ];
    }

    /** Un giro recente, o il pianificatore interno che gira mentre si usa il programma. */
    private static function qualcosaFaGirareILavori(): bool
    {
        return StatoDelPianificatore::vivo() || StatoDelPianificatore::pianificatoreInternoAcceso();
    }

    /** @return array{chiave: string, a_posto: bool, frase: string, consigli: list<string>, azione: null} */
    private static function controlloDellaCoda(): array
    {
        $quanti = StatoDelPianificatore::lavoriInAttesa();
        $arretrato = StatoDelPianificatore::arretrato();

        $gira = self::qualcosaFaGirareILavori();

        return [
            'chiave' => 'coda',
            'a_posto' => $quanti === 0 || ($gira && ! $arretrato),
            'frase' => match (true) {
                $quanti === 0 => 'Nessun lavoro in attesa.',
                ! $gira => $quanti === 1 ? 'Un lavoro aspetta il pianificatore, che non gira.' : "{$quanti} lavori aspettano il pianificatore, che non gira.",
                $arretrato => $quanti === 1 ? 'Un lavoro aspetta da tempo: non parte.' : "{$quanti} lavori aspettano da tempo: non partono.",
                default => $quanti === 1 ? 'Un lavoro in attesa, parte fra poco.' : "{$quanti} lavori in attesa, partono fra poco.",
            },
            'consigli' => [],
            'azione' => null,
        ];
    }

    /**
     * Cancella le aperture registrate per tutte le comunicazioni.
     */
    public function cancellaAperture(GeneralSettings $settings): RedirectResponse
    {
        Gate::authorize('manage', $settings);

        LettureComunicazione::cancellaAperture();

        return back()->with(
            $this->flashSuccess(__('impostazioni.success_delete_openings'))
        );
    }
}
