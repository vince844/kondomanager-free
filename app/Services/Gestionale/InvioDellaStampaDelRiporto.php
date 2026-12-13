<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale;

use App\Exceptions\Gestionale\FogliNonInviatiException;
use App\Helpers\DateHelper;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestionale\ChiusuraEsercizio;
use App\Models\Gestionale\RegistroInvio;
use App\Models\Saldo;
use App\Models\User;
use App\Notifications\Gestionale\StampaDelRiportoNotification;
use App\Services\Documenti\ArchivioDocumenti;
use App\Services\Gestionale\Esercizi\AperturaDellEsercizio;
use App\Services\Gestionale\Esercizi\StampaDelRiporto;
use App\Services\Gestionale\Invii\InviiPerPersona;
use App\Services\Gestionale\Ricevute\EmissioneRicevute;
use App\Services\Gestionale\Ricevute\ErroreDiPosta;
use App\Services\PDF\PdfService;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * L'invio per email della stampa del riporto ({@see StampaDelRiporto}): la pagina di ogni persona, in PDF, a ognuno dei suoi indirizzi scelti, mai a un'altra
 * persona. Segue le regole dell'invio dei fogli del conguaglio ({@see InvioDeiFogli}), ma è più piccolo:
 *
 * - **Le cifre** sono solo quelle che il riporto ha scritto, lette dalla chiusura approvata ({@see StampaDelRiporto}): questo servizio non legge il conguaglio
 *   di oggi. Senza una chiusura approvata e con il conguaglio riportato non si manda niente.
 * - **Le persone** sono quelle di una scelta ({@see CHI}): chi ha qualcosa che passa o una rata dell'anno ancora da pagare (di partenza), tutte, a debito,
 *   a credito, o chi ha almeno un indirizzo. Con `viste`, solo quelle viste nell'anteprima e rimaste (chi entra dopo non riceve niente, e la risposta lo
 *   dice); una persona che non è fra i condòmini della chiusura è un 404 per tutta la richiesta.
 * - **Gli indirizzi** sono quelli scelti ({@see EmissioneRicevute::indirizzi()}): la primaria e la secondaria proposte, la PEC se si spunta. Chi non ne ha
 *   uno fra quelli scelti resta fuori, e la finestra dice di scaricarne il foglio.
 * - **Il testo**: l'oggetto e il testo della finestra, con i campi [nome], [condominio] ed [esercizio] riempiti per ogni persona; non ci sono modelli dello
 *   studio. Il messaggio aggiunge sempre la riga del giorno e dell'ora in cui il foglio è stato preparato ({@see StampaDelRiportoNotification}).
 * - **Il registro**: una riga di {@see RegistroInvio} per persona e indirizzo, tipo {@see TIPO}, con l'esercizio approvato come «documentabile», il testo
 *   usato, le cifre principali e il giorno e l'ora della preparazione (la rata e la scadenza sono quelle di quel giorno). Il PDF partito si conserva come
 *   documento della riga, con la sua impronta: è la prova di che cosa è partito.
 * - **La posta**: un messaggio per indirizzo, in coda; senza un server di posta non si accoda niente. Con la coda `sync` al massimo
 *   {@see EmissioneRicevute::TETTO_MESSAGGI_SENZA_CODA} messaggi per volta, a persone intere, e con qualunque coda al massimo
 *   {@see ConguaglioDelRendiconto::FOGLI_PER_RICHIESTA} fogli per volta (ogni foglio è un PDF fatto nella richiesta): le altre persone tornano in `restanti`,
 *   per «Invia le altre».
 */
final class InvioDellaStampaDelRiporto
{
    public const TIPO = RegistroInvio::TIPO_STAMPA_RIPORTO;

    /** Le scelte di chi riceve: quelle della stampa ({@see StampaDelRiporto::CHI}) e chi ha un indirizzo. */
    public const CHI = [...StampaDelRiporto::CHI, 'con_email'];

    /** I campi dell'oggetto e del testo, riempiti per ogni persona. */
    public const CAMPI = [
        '[nome]'       => 'il nome della persona',
        '[condominio]' => 'il nome del condominio',
        '[esercizio]'  => 'l\'esercizio da cui viene il riporto',
    ];

    public const OGGETTO_DI_SERIE = '[condominio]: che cosa passa dal [esercizio] al nuovo esercizio';

    public const TESTO_DI_SERIE = "Le mando in PDF che cosa passa dal [esercizio] al nuovo esercizio, dopo l'approvazione del rendiconto: il conguaglio e, se ci sono, "
        . 'le rate non pagate, con l\'anno da cui vengono.';

    public const LUNGHEZZA_OGGETTO = 200;

    public const NON_RIPORTATO = 'La stampa del riporto si manda dopo «Riporta il conguaglio»: per questo esercizio il conguaglio non è ancora nel nuovo esercizio.';
    public const SENZA_SERVER_POSTA = 'Nessun server di posta configurato: le stampe non partono per email. Configuralo nelle impostazioni della posta; intanto puoi scaricarle.';
    public const SCEGLI_CHI_E_DOVE = 'Scegli chi riceve la stampa e a quali indirizzi, poi rifai l\'anteprima.';
    public const SCEGLI_GLI_INDIRIZZI = 'Scegli a quali indirizzi mandare la stampa: primaria, secondaria, PEC.';
    public const SERVE_L_OGGETTO = 'Scrivi l\'oggetto dell\'email.';
    public const SERVE_IL_TESTO = 'Scrivi il testo dell\'email.';
    public const CAMPI_CHE_NON_CI_SONO = 'Nell\'email della stampa del riporto non ci sono [totale] e [termine]: usa [nome], [condominio] ed [esercizio].';
    public const NESSUNA_PERSONA = 'Nessuna persona fra quelle scelte ha un indirizzo fra quelli spuntati: non parte niente. Scarica le loro stampe, o spunta un altro indirizzo.';

    /** I PDF scritti sul disco nell'operazione in corso: se l'operazione non riesce, si tolgono. */
    private array $scritti = [];

    public function __construct(private readonly ArchivioDocumenti $archivio) {}

    // ── La finestra ──────────────────────────────────────────────────────

    /**
     * Quello che la finestra sa prima dell'anteprima: l'oggetto (l'ultimo usato nel condominio, o quello del programma), il testo del programma, gli
     * indirizzi del suo ultimo invio, i campi, quante persone ha ogni scelta, quanti saldi del riporto non sono ancora in un piano (il foglio non può dire la
     * rata), il server di posta, i tetti.
     *
     * @return array<string, mixed>
     */
    public function opzioni(Condominio $condominio, Esercizio $esercizio, ?User $utente): array
    {
        $chiusura = $this->chiusura($esercizio);
        $ultimo = RegistroInvio::where('condominio_id', $condominio->id)->where('tipo', self::TIPO)->orderByDesc('id')->first()?->dati;
        $indirizzi = $utente === null ? null : RegistroInvio::where('condominio_id', $condominio->id)->where('tipo', self::TIPO)->where('emesso_da', $utente->id)
            ->orderByDesc('id')->first()?->dati['tipi_scelti'] ?? null;
        [$scelte] = $this->scelte($chiusura);

        return [
            'oggetto'            => (string) ($ultimo['oggetto_modello'] ?? self::OGGETTO_DI_SERIE),
            'oggetto_di_serie'   => self::OGGETTO_DI_SERIE,
            'testo_di_serie'     => self::TESTO_DI_SERIE,
            'campi'              => self::CAMPI,
            'indirizzi'          => is_array($indirizzi) ? array_values($indirizzi) : EmissioneRicevute::TIPI_PROPOSTI,
            'conteggi'           => array_map('count', $scelte),
            'saldi_senza_piano'  => $this->saldiSenzaPiano($chiusura),
            // Le parole che il foglio dice finché nessun piano ha preso il saldo: «con le rate del 2027».
            'quando_senza_piano' => 'con le rate ' . ($this->nuovoEsercizio($chiusura) === null ? 'del nuovo esercizio' : AperturaDellEsercizio::detto($this->nuovoEsercizio($chiusura), 'del')),
            'senza_server_posta' => EmissioneRicevute::senzaServerPosta(),
            'tetto_messaggi'     => EmissioneRicevute::tettoMessaggi(),
            'tetto_fogli'        => ConguaglioDelRendiconto::FOGLI_PER_RICHIESTA,
        ];
    }

    /**
     * L'anteprima di chi riceve la stampa: per persona gli indirizzi dei tipi scelti (o che non ne ha uno, e se ha solo la PEC) e il suo ultimo invio;
     * quanti messaggi, chi resta senza, quanti partono con il tetto; il messaggio della prima persona con i campi riempiti.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function anteprima(Condominio $condominio, Esercizio $esercizio, array $input): array
    {
        $chiusura = $this->chiusura($esercizio);
        $scelte = $this->leScelte($input + ['oggetto' => self::OGGETTO_DI_SERIE, 'testo' => self::TESTO_DI_SERIE]);
        [$perScelta, $anagrafiche] = $this->scelte($chiusura);
        $persone = $this->persone($perScelta, $anagrafiche, $scelte['chi']);
        $ultimi = $this->ultimi($condominio, $esercizio, $chiusura, array_keys($persone));
        [$righe, $gruppi, $senza] = $this->gruppi($persone, $scelte['tipi']);
        foreach ($righe as $i => $r) {
            $righe[$i]['ultimo'] = $ultimi[$r['id']] ?? null;
        }
        [$dentro] = self::dentroIlTetto($gruppi);
        $primo = $gruppi[0]['persona'] ?? (reset($persone) ?: null);

        return [
            'persone'            => $righe,
            'messaggi'           => array_sum(array_map(fn ($g) => count($g['destinazioni']), $gruppi)),
            'senza_indirizzo'    => $senza,
            'partono'            => ['persone' => count($dentro), 'messaggi' => array_sum(array_map(fn ($g) => count($g['destinazioni']), $dentro))],
            'tetto_messaggi'     => EmissioneRicevute::tettoMessaggi(),
            'tetto_fogli'        => ConguaglioDelRendiconto::FOGLI_PER_RICHIESTA,
            'conteggi'           => array_map('count', $perScelta),
            'esempio'            => $primo === null ? null : ['persona' => (string) $primo->nome]
                + StampaDelRiportoNotification::testo((string) $condominio->nome, (string) $primo->nome, $this->testoDellaPersona($condominio, $esercizio, $primo, $scelte, self::adesso())),
            'senza_server_posta' => EmissioneRicevute::senzaServerPosta(),
        ];
    }

    // ── L'invio ──────────────────────────────────────────────────────────

    /**
     * L'invio: per ogni persona (nell'ordine dei nomi) la sua pagina di oggi, conservata, e un messaggio per indirizzo; dentro il tetto, a persone intere.
     * La risposta dice quanti messaggi sono partiti, in coda o non partiti con l'errore, chi è rimasto senza indirizzo, chi resta per «Invia le altre», chi è
     * entrato o uscito dalla scelta dopo l'anteprima, e l'ultimo invio di ogni persona fatta.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function invia(Condominio $condominio, Esercizio $esercizio, array $input, ?User $utente): array
    {
        $chiusura = $this->chiusura($esercizio);
        // Chi riceve e a quali indirizzi li sceglie l'amministratore nella finestra, che li manda sempre: una richiesta che non li dice non parte, invece
        // di prendere quelli di partenza (la lente «decide l'amministratore» della chiusura della 1.13.0-beta.3, R2). Senza `viste` partono tutte le
        // persone della scelta: la scelta è sua.
        if (! in_array($input['chi'] ?? null, self::CHI, true) || ! is_array($input['indirizzi'] ?? null)) {
            throw new FogliNonInviatiException(self::SCEGLI_CHI_E_DOVE);
        }
        $scelte = $this->leScelte($input);
        if (EmissioneRicevute::senzaServerPosta()) {
            throw new FogliNonInviatiException(self::SENZA_SERVER_POSTA);
        }
        if ($scelte['tipi'] === []) {
            throw new FogliNonInviatiException(self::SCEGLI_GLI_INDIRIZZI);
        }
        [$perScelta, $anagrafiche] = $this->scelte($chiusura);
        $viste = array_key_exists('viste', $input) && $input['viste'] !== null ? self::identificativi($input['viste']) : null;
        // Fra le viste una persona che non è fra i condòmini della chiusura: 404 per tutta la richiesta, prima di scrivere.
        abort_if($viste !== null && array_diff($viste, $perScelta['tutte']) !== [], 404);

        $persone = $this->persone($perScelta, $anagrafiche, $scelte['chi']);
        $aggiunte = 0;
        $uscite = 0;
        if ($viste !== null) {
            $inAnteprima = array_key_exists('in_anteprima', $input) && $input['in_anteprima'] !== null ? self::identificativi($input['in_anteprima']) : $viste;
            $aggiunte = count(array_diff(array_keys($persone), $inAnteprima));
            $uscite = count(array_diff($viste, array_keys($persone)));
            $persone = array_intersect_key($persone, array_flip($viste));
        }
        [, $gruppi, $senza] = $this->gruppi($persone, $scelte['tipi']);
        if ($gruppi === []) {
            throw new FogliNonInviatiException(self::NESSUNA_PERSONA);
        }
        [$dentro, $fuori] = self::dentroIlTetto($gruppi);

        $ids = array_map(fn ($g) => (int) $g['persona']->id, $dentro);
        $adesso = self::adesso();
        $pdf = StampaDelRiporto::pdfDiOgnuna($chiusura, $ids, $adesso);
        $cifre = array_column(StampaDelRiporto::dati($chiusura, $ids), null, 'anagrafica_id');
        $messaggi = [];
        $fatte = [];
        foreach ($dentro as $g) {
            $id = (int) $g['persona']->id;
            if (! isset($pdf[$id])) {
                continue;
            }
            $righe = $this->scrivi($condominio, $esercizio, $chiusura, $g['persona'], $pdf[$id], $cifre[$id] ?? [], $scelte, $g['destinazioni'], $utente, $adesso);
            $messaggi = [...$messaggi, ...$this->spedisci($righe)];
            $fatte[] = $id;
        }

        return $this->riepilogo($messaggi, count($fatte)) + [
            'senza_indirizzo' => $senza,
            'restanti'        => $fuori === null ? null : ['persone' => array_map(fn ($g) => (int) $g['persona']->id, $fuori),
                'messaggi' => array_sum(array_map(fn ($g) => count($g['destinazioni']), $fuori))],
            'aggiunte'        => $aggiunte,
            'uscite'          => $uscite,
            'ultimi'          => $this->ultimi($condominio, $esercizio, $chiusura, $fatte),
        ];
    }

    /**
     * Il PDF da scaricare: le persone date (se ci sono, e tutte fra i condòmini della chiusura) o quelle della scelta, una pagina per persona.
     *
     * @param  list<int>|null  $persone
     * @return array{pdf: string, nome: string}|null  null: nessuna persona
     */
    public function pdf(Condominio $condominio, Esercizio $esercizio, string $chi, ?array $persone): ?array
    {
        $chiusura = $this->chiusura($esercizio);
        [$perScelta] = $this->scelte($chiusura);
        if ($persone !== null) {
            abort_if(array_diff($persone, $perScelta['tutte']) !== [], 404);
            $ids = $persone;
        } else {
            $ids = $perScelta[in_array($chi, self::CHI, true) ? $chi : 'con_riporto'];
        }
        if ($ids === []) {
            return null;
        }
        $suffisso = count($ids) === 1 ? Str::slug((string) Anagrafica::whereKey($ids[0])->value('nome')) : null;

        return [
            'pdf'  => StampaDelRiporto::pdf($chiusura, $ids),
            'nome' => PdfService::nomeFile('riporto', (string) $condominio->nome, $esercizio->data_inizio->format('Y'), $suffisso),
        ];
    }

    // ── Chi l'ha già ricevuta ────────────────────────────────────────────

    /**
     * Le persone a cui la stampa del riporto di questo esercizio è già partita o è in coda, per «Annulla l'approvazione»: il nome, in ordine di nome, e le
     * persone in coda a parte.
     *
     * @return array{partita: list<string>, in_coda: list<string>}
     */
    public static function chiLHaRicevuta(Condominio $condominio, Esercizio $esercizio, ?ChiusuraEsercizio $chiusura): array
    {
        if ($chiusura === null) {
            return ['partita' => [], 'in_coda' => []];
        }
        // Solo gli invii di questa chiusura: quelli di un'approvazione annullata avevano altre cifre, e non sono «già partiti» per questa.
        $righe = RegistroInvio::where('condominio_id', $condominio->id)->where('tipo', self::TIPO)
            ->where('documentabile_type', Esercizio::class)->where('documentabile_id', $esercizio->id)->where('dati->chiusura_id', (int) $chiusura->id)->whereNotNull('anagrafica_id')
            ->whereIn('stato', [RegistroInvio::STATO_INVIATA, RegistroInvio::STATO_IN_CODA])->get(['anagrafica_id', 'stato']);
        if ($righe->isEmpty()) {
            return ['partita' => [], 'in_coda' => []];
        }
        $nomi = Anagrafica::whereIn('id', $righe->pluck('anagrafica_id')->unique()->all())->pluck('nome', 'id')->map(fn ($n) => (string) $n);
        $partite = $righe->where('stato', RegistroInvio::STATO_INVIATA)->pluck('anagrafica_id')->unique();
        $inCoda = $righe->where('stato', RegistroInvio::STATO_IN_CODA)->pluck('anagrafica_id')->unique()->diff($partite);
        $ordinati = fn (Collection $ids) => $ids->map(fn ($id) => (string) ($nomi[$id] ?? ''))->filter()->sort(SORT_NATURAL | SORT_FLAG_CASE)->values()->all();

        return ['partita' => $ordinati($partite), 'in_coda' => $ordinati($inCoda)];
    }

    // ── Interni ──────────────────────────────────────────────────────────

    /** La chiusura valida dell'esercizio, solo se il conguaglio è riportato: con il riporto rinviato o senza approvazione non c'è niente da mandare. */
    private function chiusura(Esercizio $esercizio): ChiusuraEsercizio
    {
        $chiusura = ChiusuraEsercizio::dellEsercizio((int) $esercizio->id);
        if ($chiusura === null || $chiusura->stato !== ChiusuraEsercizio::APPROVATA) {
            throw new FogliNonInviatiException(self::NON_RIPORTATO);
        }

        return $chiusura;
    }

    private function nuovoEsercizio(ChiusuraEsercizio $chiusura): ?Esercizio
    {
        return $chiusura->nuovoEsercizio ?? Esercizio::apertoPiuRecente((int) $chiusura->condominio_id);
    }

    /** I saldi scritti dal riporto che nessun piano ha ancora preso: finché ci sono, il foglio non può dire la rata e la scadenza. */
    private function saldiSenzaPiano(ChiusuraEsercizio $chiusura): int
    {
        return Saldo::query()->where('chiusura_id', $chiusura->id)->whereNull('piano_rate_id')->where('is_applicato', false)->where('saldo_iniziale', '!=', 0)->count();
    }

    /**
     * Gli id di ogni scelta di chi riceve, nell'ordine dei nomi, e le anagrafiche dei condòmini della chiusura.
     *
     * @return array{0: array<string, list<int>>, 1: Collection<int, Anagrafica>}
     */
    private function scelte(ChiusuraEsercizio $chiusura): array
    {
        $perScelta = StampaDelRiporto::tutteLeScelte($chiusura);
        $anagrafiche = $perScelta['tutte'] === [] ? collect() : Anagrafica::whereIn('id', $perScelta['tutte'])->get()->keyBy('id');
        $perScelta['con_email'] = array_values(array_filter($perScelta['tutte'], fn (int $id) => EmissioneRicevute::indirizzi($anagrafiche->get($id)) !== []));

        return [$perScelta, $anagrafiche];
    }

    /**
     * Le persone di una scelta, nell'ordine dei nomi.
     *
     * @param  array<string, list<int>>  $perScelta
     * @param  Collection<int, Anagrafica>  $anagrafiche
     * @return array<int, Anagrafica>
     */
    private function persone(array $perScelta, Collection $anagrafiche, string $chi): array
    {
        $persone = [];
        foreach ($perScelta[$chi] ?? [] as $id) {
            if ($anagrafiche->has($id)) {
                $persone[(int) $id] = $anagrafiche->get($id);
            }
        }

        return $persone;
    }

    /**
     * Le scelte della finestra: chi riceve, i tipi di indirizzo, l'oggetto e il testo (non vuoti, nella loro lunghezza, senza i campi delle lettere che
     * l'email non ha).
     *
     * @param  array<string, mixed>  $input
     * @return array{chi: string, tipi: list<string>, oggetto: string, testo: string}
     */
    private function leScelte(array $input): array
    {
        $chi = in_array($input['chi'] ?? null, self::CHI, true) ? (string) $input['chi'] : 'con_riporto';
        $tipi = array_values(array_intersect(array_keys(EmissioneRicevute::TIPI_INDIRIZZO),
            array_map('strval', array_filter((array) ($input['indirizzi'] ?? EmissioneRicevute::TIPI_PROPOSTI), 'is_scalar'))));
        $oggetto = trim((string) preg_replace('/\s+/u', ' ', self::comeTesto($input['oggetto'] ?? null, 'L\'oggetto')));
        $testo = str_replace("\r\n", "\n", trim(self::comeTesto($input['testo'] ?? null, 'Il testo')));
        if ($oggetto === '') {
            throw new FogliNonInviatiException(self::SERVE_L_OGGETTO);
        }
        if ($testo === '') {
            throw new FogliNonInviatiException(self::SERVE_IL_TESTO);
        }
        if (mb_strlen($oggetto) > self::LUNGHEZZA_OGGETTO) {
            throw new FogliNonInviatiException('L\'oggetto è troppo lungo: al massimo ' . self::LUNGHEZZA_OGGETTO . ' caratteri.');
        }
        if (mb_strlen($testo) > \App\Services\Gestionale\Lettere\TestiLettere::LUNGHEZZA_MASSIMA) {
            throw new FogliNonInviatiException('Il testo è troppo lungo: al massimo ' . \App\Services\Gestionale\Lettere\TestiLettere::LUNGHEZZA_MASSIMA . ' caratteri.');
        }
        if (InvioDeiFogli::conCampiDelleLettere($oggetto . ' ' . $testo)) {
            throw new FogliNonInviatiException(self::CAMPI_CHE_NON_CI_SONO);
        }

        return ['chi' => $chi, 'tipi' => $tipi, 'oggetto' => $oggetto, 'testo' => $testo];
    }

    /**
     * Per ogni persona gli indirizzi dei tipi scelti: le righe dell'anteprima, i gruppi dell'invio (la persona e le sue destinazioni) e i nomi di chi non ne
     * ha uno.
     *
     * @param  array<int, Anagrafica>  $persone
     * @param  list<string>  $tipi
     * @return array{0: list<array<string, mixed>>, 1: list<array{persona: Anagrafica, destinazioni: list<array{0: string, 1: string}>}>, 2: list<string>}
     */
    private function gruppi(array $persone, array $tipi): array
    {
        $righe = [];
        $gruppi = [];
        $senza = [];
        foreach ($persone as $id => $p) {
            $tutti = EmissioneRicevute::indirizzi($p);
            $scelti = array_intersect_key($tutti, array_flip($tipi));
            $righe[] = ['id' => (int) $id, 'nome' => (string) $p->nome, 'indirizzi' => array_map(fn ($t, $i) => ['tipo' => $t, 'indirizzo' => $i], array_keys($scelti), $scelti),
                'senza_email' => $scelti === [], 'solo_pec' => $scelti === [] && isset($tutti['pec'])];
            if ($scelti === []) {
                $senza[] = (string) $p->nome;

                continue;
            }
            $gruppi[] = ['persona' => $p, 'destinazioni' => array_map(fn ($t, $i) => [$i, $t], array_keys($scelti), $scelti)];
        }

        return [$righe, $gruppi, $senza];
    }

    /**
     * Le persone dentro il tetto, a persone intere, e quelle che restano (null se nessuna): prima i messaggi per volta senza il servizio della coda, poi i
     * fogli per volta con qualunque coda.
     *
     * @return array{0: list<array<string, mixed>>, 1: ?list<array<string, mixed>>}
     */
    private static function dentroIlTetto(array $gruppi): array
    {
        return InviiPerPersona::dentroIDueTetti($gruppi, EmissioneRicevute::tettoMessaggi(), ConguaglioDelRendiconto::FOGLI_PER_RICHIESTA,
            fn (array $g) => count($g['destinazioni']));
    }

    /** Il giorno e l'ora di adesso, per l'utente: il foglio è del momento in cui si prepara. */
    private static function adesso(): CarbonInterface
    {
        return DateHelper::adessoUtente();
    }

    /**
     * La pagina di una persona e le sue righe: il PDF conservato come documento della prima riga, una riga per indirizzo con l'impronta, l'oggetto e il testo
     * riempiti e le cifre. Dentro una transazione: se il PDF non si salva non resta niente, e il file scritto si toglie.
     *
     * @param  array<string, mixed>  $cifre  la voce della stampa di questa persona
     * @param  list<array{0: string, 1: string}>  $destinazioni  [indirizzo, tipo]
     * @return list<RegistroInvio>
     */
    private function scrivi(Condominio $condominio, Esercizio $esercizio, ChiusuraEsercizio $chiusura, Anagrafica $persona, string $pdf, array $cifre, array $scelte,
        array $destinazioni, ?User $utente, CarbonInterface $adesso): array
    {
        $allegato = PdfService::nomeFile('riporto', (string) $condominio->nome, $esercizio->data_inizio->format('Y'), Str::slug((string) $persona->nome));
        $dati = array_filter($this->testoDellaPersona($condominio, $esercizio, $persona, $scelte, $adesso) + [
            'stampa'          => (string) Str::uuid(),
            'esercizio_id'    => (int) $esercizio->id,
            'esercizio'       => (string) $esercizio->nome,
            'chiusura_id'     => (int) $chiusura->id,
            'persona'         => ['id' => (int) $persona->id, 'nome' => (string) $persona->nome],
            'oggetto_modello' => $scelte['oggetto'],
            'testo_modello'   => $scelte['testo'],
            'cifre'           => ['passa' => (int) ($cifre['passa'] ?? 0), 'conguaglio' => (int) ($cifre['conguaglio'] ?? 0), 'restano' => (int) ($cifre['restano_cents'] ?? 0)],
            'allegato'        => $allegato,
            'chi'             => $scelte['chi'],
            'tipi_scelti'     => $scelte['tipi'],
        ], fn ($v) => $v !== null);

        $prima = count($this->scritti);
        try {
            return DB::transaction(function () use ($condominio, $persona, $destinazioni, $utente, $adesso, $pdf, $dati, $allegato, $esercizio) {
                $percorso = $this->archivio->salvaContenuto($pdf, 'pdf', ArchivioDocumenti::CARTELLA . '/' . $condominio->id . '/riporto');
                $this->scritti[] = $percorso;
                $righe = [];
                foreach ($destinazioni as [$indirizzo, $tipo]) {
                    $righe[] = RegistroInvio::create(['condominio_id' => $condominio->id, 'anagrafica_id' => $persona->id, 'tipo' => self::TIPO,
                        'canale' => RegistroInvio::CANALE_EMAIL, 'documentabile_type' => Esercizio::class, 'documentabile_id' => $esercizio->id, 'destinatario' => $indirizzo,
                        'stato' => RegistroInvio::STATO_IN_CODA, 'impronta' => hash('sha256', $pdf), 'emesso_da' => $utente?->id, 'emesso_il' => now(),
                        'dati' => $dati + ['tipo_indirizzo' => $tipo, 'gettone' => (string) Str::uuid()]]);
                }
                $documento = $righe[0]->documenti()->create([
                    'name'         => $allegato,
                    'description'  => 'Stampa del riporto, ' . $esercizio->nome . ', a ' . $persona->nome . ', del ' . $adesso->format('d/m/Y'),
                    'path'         => $percorso,
                    'mime_type'    => 'application/pdf',
                    'file_size'    => strlen($pdf),
                    'created_by'   => $utente?->id,
                    'is_published' => false,
                    'is_approved'  => true,
                ]);
                foreach ($righe as $r) {
                    $r->update(['dati' => (array) $r->dati + ['documento_id' => $documento->id]]);
                }

                return $righe;
            });
        } catch (\Throwable $e) {
            foreach (array_slice($this->scritti, $prima) as $percorso) {
                $this->archivio->elimina($percorso);
            }
            array_splice($this->scritti, $prima);

            throw $e;
        }
    }

    /**
     * L'oggetto e il testo di una persona, con i campi riempiti, e il giorno e l'ora in cui il foglio è preparato.
     *
     * @return array{oggetto: string, testo: string, preparata_il: string}
     */
    private function testoDellaPersona(Condominio $condominio, Esercizio $esercizio, Anagrafica $persona, array $scelte, CarbonInterface $adesso): array
    {
        $anno = AperturaDellEsercizio::anno($esercizio);
        // «dal 2026»: per un periodo dentro un anno, il numero; per gli altri il nome fra virgolette.
        $esercizioDetto = preg_match('/^\d{4}$/', $anno) === 1 ? $anno : '«' . $esercizio->nome . '»';

        return [
            'oggetto'      => InvioDeiFogli::riempi($scelte['oggetto'], (string) $persona->nome, $esercizioDetto, (string) $condominio->nome),
            'testo'        => InvioDeiFogli::riempi($scelte['testo'], (string) $persona->nome, $esercizioDetto, (string) $condominio->nome),
            'preparata_il' => $adesso->format('d/m/Y') . ' alle ' . $adesso->format('H:i'),
        ];
    }

    /**
     * L'ultimo invio della stampa di ogni persona data: lo stato dell'ultimo gruppo di righe (inviata, in coda, non partita, in parte), con le righe e il giorno.
     *
     * @param  list<int>  $aids
     * @return array<int, array{quando: string, stato: string, righe: list<array<string, mixed>>}>
     */
    private function ultimi(Condominio $condominio, Esercizio $esercizio, ChiusuraEsercizio $chiusura, array $aids): array
    {
        if ($aids === []) {
            return [];
        }
        // L'ultimo invio di questa chiusura: il PDF di un'approvazione annullata non è l'ultimo invio della stampa di adesso.
        $righe = RegistroInvio::where('condominio_id', $condominio->id)->where('tipo', self::TIPO)
            ->where('documentabile_type', Esercizio::class)->where('documentabile_id', $esercizio->id)->where('dati->chiusura_id', (int) $chiusura->id)->whereIn('anagrafica_id', $aids)
            ->orderBy('id')->get(['id', 'anagrafica_id', 'destinatario', 'stato', 'errore', 'emesso_il', 'dati->stampa as stampa', 'dati->tipo_indirizzo as tipo_indirizzo']);
        $fuso = (string) config('app.user_timezone', 'Europe/Rome');
        $ultimi = [];
        foreach ($righe->groupBy('anagrafica_id') as $aid => $sue) {
            $ultima = $sue->last();
            $dellUltima = $sue->where('stampa', $ultima->stampa)->values();
            $stati = array_values(array_unique($dellUltima->pluck('stato')->all()));
            $ultimi[(int) $aid] = [
                'quando' => $ultima->emesso_il->copy()->setTimezone($fuso)->format('Y-m-d H:i'),
                'stato'  => count($stati) > 1 ? 'in_parte' : match ($stati[0]) {
                    RegistroInvio::STATO_INVIATA => 'inviato', RegistroInvio::STATO_IN_CODA => 'in_coda', default => 'non_partito',
                },
                'righe'  => $dellUltima->map(fn (RegistroInvio $r) => [
                    'id' => (int) $r->id, 'destinatario' => $r->destinatario, 'tipo' => $r->tipo_indirizzo, 'stato' => $r->stato,
                    'quando' => $r->emesso_il->copy()->setTimezone($fuso)->format('Y-m-d H:i'), 'errore' => ErroreDiPosta::frase($r->errore),
                ])->all(),
            ];
        }

        return $ultimi;
    }

    /**
     * I messaggi di una pagina: uno per riga (un indirizzo), con il gettone che lega la riga al registro delle email. Un errore della posta mentre il
     * messaggio parte (con la coda `sync`) fa la riga «non partita», con l'errore.
     *
     * @param  list<RegistroInvio>  $righe
     * @return list<int>
     */
    private function spedisci(array $righe): array
    {
        $ids = [];
        foreach ($righe as $r) {
            try {
                $notifica = new StampaDelRiportoNotification([$r->id]);
                $notifica->id = (string) $r->dati['gettone'];
                Notification::route('mail', $r->destinatario)->notify($notifica);
            } catch (\Throwable $e) {
                Log::warning('Stampa del riporto non partita: ' . $e->getMessage(), ['invio' => $r->id]);
                RegistroInvio::whereKey($r->id)->where('stato', RegistroInvio::STATO_IN_CODA)->update(['stato' => RegistroInvio::STATO_NON_PARTITA, 'errore' => ErroreDiPosta::daEccezione($e)]);
            }
            $ids[] = (int) $r->id;
        }

        return $ids;
    }

    /** @param  list<int>  $ids */
    private function riepilogo(array $ids, int $persone): array
    {
        $scritte = RegistroInvio::whereIn('id', $ids ?: [0])->get(['id', 'stato', 'errore']);
        $conta = fn (string $stato) => $scritte->where('stato', $stato)->count();

        return [
            'persone'        => $persone,
            'messaggi'       => count($ids),
            'inviate'        => $conta(RegistroInvio::STATO_INVIATA),
            'in_coda'        => $conta(RegistroInvio::STATO_IN_CODA),
            'non_partite'    => $conta(RegistroInvio::STATO_NON_PARTITA),
            'errori'         => $scritte->pluck('errore')->filter()->unique()->take(3)->map(fn (string $e) => ErroreDiPosta::frase($e))->unique()->values()->all(),
            'tetto_messaggi' => EmissioneRicevute::tettoMessaggi(),
        ];
    }

    /** Un campo che deve essere un testo: un elenco o un oggetto si rifiuta, non si converte. */
    private static function comeTesto(mixed $valore, string $campo): string
    {
        if ($valore === null) {
            return '';
        }
        if (! is_scalar($valore)) {
            throw new FogliNonInviatiException($campo . ' deve essere un testo.');
        }

        return (string) $valore;
    }

    /** @return list<int> */
    private static function identificativi(mixed $valori): array
    {
        return array_values(array_unique(array_map('intval', array_filter((array) $valori, 'is_numeric'))));
    }
}
