<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support\Portale;

use App\Actions\Gestionale\Movimenti\StornoIncassoRateAction;
use App\Enums\StatoPianoRate;
use App\Helpers\DateHelper;
use App\Helpers\MoneyHelper;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\ContoCorrente;
use App\Models\Esercizio;
use App\Models\Gestionale\Cassa;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestionale\RataQuote;
use App\Models\Gestionale\RegistroInvio;
use App\Models\Gestionale\ScritturaContabile;
use App\Models\Immobile;
use App\Models\ImpostazioniCondominio;
use App\Services\Gestionale\CreditoService;
use App\Services\Gestionale\Debiti\LetturaDebiti;
use App\Services\Gestionale\EstrattoContoDellaPersona;
use App\Services\Gestionale\EventiRataCondomino;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * «La mia posizione» e le cifre della Casa (1.13.0-beta.5, tappa 13): la posizione di una persona in un palazzo, con le prop del contratto del portale
 * (`PosizioneDelPalazzo`, `Riepilogo`, `RataNelGrafico` di `types/portale.ts`). Tutte le cifre sono in centesimi interi, positivo
 * è debito; le somme le fa il server.
 *
 * **Da dove viene ogni cifra.**
 * - Le rate emesse con qualcosa da pagare o da restituire: il resto e il credito dalla lettura comune per persona ({@see LetturaDebiti::perPersona()}),
 *   riga per riga; il dovuto è l'importo della quota e il versato quello che il resto dice, perché il dare e l'avere della lettura contano anche lo
 *   storno di un incasso.
 * - Le rate emesse e chiuse: la lettura comune non le dà (le righe con dare e avere uguali non ci sono); si leggono dalle quote, con la scrittura
 *   dell'emissione già a giornale. Il dovuto è l'importo della quota, il versato il dovuto meno il riportato.
 * - Le rate non ancora emesse: l'importo dalla quota del piano, il versato (gli acconti) dalla lettura comune (`non_emesse`).
 * - I versamenti, i mesi, «pagata il» e l'ultimo versamento: dal libro, le righe della persona sui crediti verso i condòmini e sugli anticipi degli
 *   incassi non stornati, per incasso. Un incasso che non porta denaro (la rata coperta dal credito) non è un versamento.
 * - Il credito e il da pagare con le parti dell'estratto conto dello studio ({@see CreditoService::nettoDellaPersona()}, decisioni 1513 e 1514):
 *   il credito, con il conguaglio dei passaggi, si mostra accanto al da pagare e non si sottrae; da pagare meno credito è la posizione dello studio.
 *   Il debito che sta ancora nei saldi, e in nessuna rata, ha una riga sua, senza scadenza ({@see self::comeLoStudio()}): il conguaglio di un
 *   passaggio, il riporto di «Approva il …» (Coda 903, decisione 1662) e i saldi scritti a mano.
 * - **Il credito vale per gestione, come nello studio** (decisione 1554 (4)): il credito di una gestione copre solo le rate di quella gestione. Il
 *   netto sotto la casella, «Da pagare adesso», «Da fare per te» della Casa, l'agenda e il server della segnalazione leggono la stessa regola
 *   ({@see self::coperteDalCredito()}). Anna Rossi, € 500,00 di credito sull'ordinaria e € 300,00 scaduti sui lavori: le rate dei lavori chiedono «Ho
 *   fatto il bonifico», e il netto è € 500,00.
 * - I piani in bozza non ci sono (decisione 1509): né le rate né i punti della linea. Il versato sulle loro rate resta nei versamenti con il suo
 *   importo e il versamento lo dice («di cui € 10,80 versati su una rata non ancora emessa»); non è credito (1513).
 * - **Il credito degli anni prima già messo nelle rate** (decisione 1537 (2), con le regole dei crediti della PR 86 e con «Prima rata» e «Tutte le
 *   rate» di prima): il dovuto della rata è già al netto, e `dal_credito` dice quanto il credito ne ha pagato ({@see self::dalCreditoDiPrima()}). Rossi,
 *   € 100,00 di credito «a esaurimento» e rate da € 83,00: la rata 1 resta, a zero, «Coperta dal tuo credito» (prima la riga spariva); la rata 2 è
 *   € 66,00, con € 17,00 già scalati dal credito. Quel credito non è più nel credito della pagina, che è quello dell'estratto conto dello studio: la
 *   frase «si compensa con le prossime rate» vale solo per il credito che le rate non hanno già preso (una prova lo tiene fermo).
 *
 * Le rate di una persona su più unità sono una riga per unità, con la stessa chiave `insieme` (la pagina le accorpa con `rateAccorpate()`); il server
 * fa da sé le somme «insieme», per rata, per il riepilogo, la linea della Casa e «Da fare». Una prova confronta le due somme. La visione d'insieme di
 * chi ha più palazzi non c'è più (decisione 1533 (1)): al suo posto il menu del palazzo della Casa.
 *
 * **L'interruttore** (decisione 1505): con «I condòmini vedono la loro posizione» spento il palazzo non ha cifre (`motivo` «spenta»), e nessuna
 * lettura parte. Le cifre si leggono una volta per richiesta, per persona e palazzo.
 */
final class PosizioneDelPortale
{
    public const TITOLO_INIZIO = 'Situazione a inizio gestione';

    public const SIGLA_INIZIO = 'Inizio';

    /** La nota di una rata non ancora emessa (decisione 1504). */
    public const NOTA_NON_EMESSA = 'lo studio la chiederà più avanti';

    /** Sotto una rata non ancora emessa con un acconto: le parole dell'estratto conto dello studio. */
    public const NOTA_ACCONTO_NON_EMESSA = 'versato su una rata non ancora emessa';

    /** Il debito che lo studio conta e nessuna rata emessa ha ancora (il riporto su una rata in bozza): una riga sua, nel da pagare. */
    public const TITOLO_DA_CHIEDERE = 'Debito non ancora in una rata emessa';

    public const NOTA_DA_CHIEDERE = 'è già nel saldo dello studio, che lo chiederà con le prossime rate';

    /** Sotto un debito dei saldi che la persona ha già versato, tutto o in parte, prima che una rata lo chieda. */
    public const NOTA_VERSATO_IN_ACCONTO = 'versato in acconto: lo studio lo scala dalle prossime rate';

    /** Le parole che non distinguono un piano da un altro, per la sua lettera ({@see self::letteraDelPiano()}). */
    private const PAROLE_COMUNI_DEI_PIANI = ['piano', 'piani', 'rate', 'rata', 'rateale', 'per', 'di', 'del', 'dello', 'della', 'delle', 'dei', 'degli', 'gestione',
        'gestioni', 'il', 'lo', 'la', 'le', 'gli', 'un', 'una', 'uno', 'ed', 'al', 'allo', 'alla', 'alle', 'ai', 'agli', 'da', 'dal', 'dalla', 'in', 'nel', 'nella',
        'su', 'sul', 'sulla', 'con', 'tra', 'fra'];

    private const MESI = [1 => 'gen', 'feb', 'mar', 'apr', 'mag', 'giu', 'lug', 'ago', 'set', 'ott', 'nov', 'dic'];

    /** I campi interni della segnalazione di una riga, vuoti finché il promemoria della rata non li dà (la cifra unica, Coda 1054). */
    private const SEGNALAZIONE_VUOTA = ['_evento_id' => null, '_motivo' => null, '_segnalata_il' => null, '_segnalazione_id' => null, '_importo_segnalato' => null, '_credito_richiesto' => 0,
        '_liberata' => null];

    /**
     * Il limite delle informazioni di un bonifico SEPA (la causale): 140 caratteri. Oltre, le ultime rate della causale diventano «e altre N»
     * ({@see self::causaleDelBonifico()}).
     */
    public const CAUSALE_MASSIMA = 140;

    /** «I condòmini vedono la loro posizione» nel condominio: spento di serie, e senza la riga delle impostazioni. */
    public static function accesa(int $condominioId): bool
    {
        $attributi = request()->attributes;
        $chiave = 'portale.posizione.accesa.' . $condominioId;
        if (! $attributi->has($chiave)) {
            $attributi->set($chiave, (bool) ImpostazioniCondominio::query()->where('condominio_id', $condominioId)->value('portale_mostra_situazione'));
        }

        return (bool) $attributi->get($chiave);
    }

    /**
     * Le due scelte dello studio sul portale del condominio (1.13.0-beta.6): «I condòmini possono usare il loro credito» (decisione 1614) e «I condòmini
     * possono segnalare i bonifici» (decisione 1615). Accese di serie, e senza la riga delle impostazioni: il portale di prima. Una lettura per richiesta
     * e condominio.
     *
     * @return array{usa_credito: bool, segnalazioni: bool}
     */
    public static function scelte(int $condominioId): array
    {
        $attributi = request()->attributes;
        $chiave = 'portale.posizione.scelte.' . $condominioId;
        if (! $attributi->has($chiave)) {
            $riga = ImpostazioniCondominio::query()->where('condominio_id', $condominioId)->first(['portale_usa_credito', 'portale_segnalazioni']);
            $attributi->set($chiave, [
                'usa_credito' => $riga === null || $riga->portale_usa_credito === null || (bool) $riga->portale_usa_credito,
                'segnalazioni' => $riga === null || $riga->portale_segnalazioni === null || (bool) $riga->portale_segnalazioni,
            ]);
        }

        return $attributi->get($chiave);
    }

    /**
     * Il condominio lascia ai condòmini il loro credito (decisione 1614): la cifra lo toglie già, e quando paga tutto si chiede allo studio di usarlo.
     * Spento, la cifra resta intera e il credito si vede a parte: lo usa lo studio, secondo quello che decide l'assemblea.
     */
    public static function usaCredito(int $condominioId): bool
    {
        return self::scelte($condominioId)['usa_credito'];
    }

    /**
     * Il condominio lascia segnalare i bonifici dal portale (decisione 1615). Spento, il portale mostra cifre, IBAN e causale, ma nessuna richiesta parte
     * dal portale: né «Ho fatto il bonifico» né «Chiedi allo studio di usare il credito», e le due rotte la rifiutano.
     */
    public static function segnalazioniAccese(int $condominioId): bool
    {
        return self::scelte($condominioId)['segnalazioni'];
    }

    /**
     * I conti che lo studio può scegliere per i bonifici del portale: quelli delle casse del condominio, mai quelli di un fornitore o di un altro
     * condominio (`ContoCorrente` è polimorfico). Prima il predefinito.
     *
     * @return Collection<int, ContoCorrente>
     */
    public static function contiDelCondominio(int $condominioId): Collection
    {
        $casse = Cassa::query()->where('condominio_id', $condominioId)->pluck('id');

        return ContoCorrente::query()->where('contable_type', (new Cassa())->getMorphClass())->whereIn('contable_id', $casse->all() ?: [0])
            ->orderByDesc('predefinito')->orderBy('id')->get();
    }

    /**
     * I conti che vanno bene per una gestione che si paga a parte (decisione 1611 (3)): quelli di una cassa del condominio di tipo banca, attiva e con un
     * IBAN, come i conti della lettera di sollecito ({@see \App\Services\Gestionale\Lettere\EmissioneLettere::conti()}). Prima il predefinito. Il caso:
     * «Lavori facciata» si paga a parte sul conto BCC; a marzo lo studio chiude il conto e disattiva la cassa BCC, e il portale e il sollecito non dicono
     * più di versare su un conto chiuso. Li usano le impostazioni (il menu e il controllo del salvataggio) e {@see self::gestioniAParte()}.
     *
     * @return Collection<int, ContoCorrente>
     */
    public static function contiPerLeGestioniAParte(int $condominioId): Collection
    {
        $casse = Cassa::query()->where('condominio_id', $condominioId)->where('tipo', 'banca')->where('attiva', true)->pluck('id');

        return ContoCorrente::query()->where('contable_type', (new Cassa())->getMorphClass())->whereIn('contable_id', $casse->all() ?: [0])
            ->orderByDesc('predefinito')->orderBy('id')->get()
            ->filter(fn (ContoCorrente $c) => trim((string) $c->iban) !== '')->values();
    }

    /**
     * Le gestioni del condominio che «si pagano a parte» (decisione 1611 (3)), per id, con il nome e il loro conto: quello scelto dallo studio se è
     * ancora il conto di una cassa bancaria del condominio, attiva e con un IBAN ({@see self::contiPerLeGestioniAParte()}), altrimenti `null`: allora il
     * portale usa il conto del palazzo e la lettera l'IBAN scelto nella finestra. Le gestioni senza il segno entrano nella cifra unica. Il caso: Via
     * Roma, «Lavori facciata 2026» a parte con il conto BCC; l'ordinaria e il riscaldamento no. La leggono il portale (la cifra, la Casa, la
     * segnalazione) e la lettera di sollecito: un posto solo. Una lettura per richiesta e condominio.
     *
     * @return array<int, array{nome: string, conto: ContoCorrente|null}>
     */
    public static function gestioniAParte(int $condominioId): array
    {
        $attributi = request()->attributes;
        $chiave = 'portale.gestioni_a_parte.' . $condominioId;
        if (! $attributi->has($chiave)) {
            $gestioni = \App\Models\Gestione::query()->where('condominio_id', $condominioId)->where('portale_a_parte', true)->orderBy('id')
                ->get(['id', 'nome', 'portale_conto_corrente_id']);
            $conti = $gestioni->whereNotNull('portale_conto_corrente_id')->isEmpty() ? collect() : self::contiPerLeGestioniAParte($condominioId)->keyBy('id');
            $esito = [];
            foreach ($gestioni as $g) {
                $esito[(int) $g->id] = ['nome' => (string) $g->nome,
                    'conto' => $g->portale_conto_corrente_id === null ? null : $conti->get((int) $g->portale_conto_corrente_id)];
            }
            $attributi->set($chiave, $esito);
        }

        return $attributi->get($chiave);
    }

    /** L'IBAN come si mostra e si copia: a gruppi di quattro, «IT60 X054 2811 1010 0000 0123 456». */
    public static function iban(?string $iban): string
    {
        $pulito = strtoupper((string) preg_replace('/\s+/', '', (string) $iban));

        return trim(implode(' ', str_split($pulito, 4)));
    }

    /**
     * Le cifre di un palazzo per la persona collegata (`PalazzoDelPortale`, senza nome e qualifica): `disponibile`, `motivo`, `riepilogo`.
     *
     * @return array{disponibile: bool, motivo: string|null, riepilogo: array<string, mixed>|null}
     */
    public static function cifre(Request $request, int $condominioId): array
    {
        if (! self::accesa($condominioId)) {
            return ['disponibile' => false, 'motivo' => 'spenta', 'riepilogo' => null];
        }
        $lettura = self::lettura($request, $condominioId);
        if ($lettura === null || $lettura['righe'] === []) {
            return ['disponibile' => false, 'motivo' => 'senza_piano', 'riepilogo' => null];
        }

        return ['disponibile' => true, 'motivo' => null, 'riepilogo' => $lettura['riepilogo']];
    }

    /**
     * La lettura del palazzo per chi chiede, una volta per richiesta; `null` con l'interruttore spento o senza anagrafica.
     *
     * @return array<string, mixed>|null
     */
    public static function lettura(Request $request, int $condominioId): ?array
    {
        $anagrafica = $request->user()?->anagrafica;
        if ($anagrafica === null || ! self::accesa($condominioId)) {
            return null;
        }
        $chiave = 'portale.posizione.lettura.' . $condominioId . '.' . $anagrafica->id;
        if (! $request->attributes->has($chiave)) {
            $request->attributes->set($chiave, self::leggi($condominioId, $anagrafica, $request));
        }

        return $request->attributes->get($chiave);
    }

    /**
     * La lettura del palazzo per una persona, senza guardare l'interruttore (la riga «Adesso» della pagina dello studio la usa per l'esempio). Con la
     * richiesta, le righe hanno anche il promemoria della rata e `segnalabile`; senza, `null` e falso.
     *
     * @return array<string, mixed>
     */
    public static function leggi(int $condominioId, Anagrafica $anagrafica, ?Request $request = null): array
    {
        $oggi = DateHelper::oggiUtente();
        // Le rate emesse «senza avvisi» e non ancora pubblicate non ci sono (Coda 1218, decisione 1665): né nelle righe, né nello scaduto, né nel credito.
        $nascoste = EventiRataCondomino::nascosteA((int) $anagrafica->id, $condominioId);
        [$debiti, $restiNascosti] = self::senzaLeNascoste(app(LetturaDebiti::class)->perPersona($condominioId, (int) $anagrafica->id), $nascoste);
        $esercizio = Esercizio::apertoPiuRecente($condominioId)
            ?? Esercizio::query()->where('condominio_id', $condominioId)->orderByDesc('data_inizio')->orderByDesc('id')->first();

        $emesse = [];
        foreach ($debiti['rate'] as $r) {
            $emesse[self::chiave((int) $r['rata_id'], $r['immobile_id'])] = $r;
        }
        $acconti = [];
        foreach ($debiti['non_emesse'] as $r) {
            if ($r['rata_id'] === null) {
                continue;
            }
            $k = self::chiave((int) $r['rata_id'], $r['immobile_id']);
            $acconti[$k] = ($acconti[$k] ?? 0) + (int) $r['versato'];
        }

        // I piani dell'anno (tutte le quote della persona) e quelli delle rate emesse ancora aperte di prima (solo quelle righe). Un piano in bozza non
        // c'è (decisione 1509): niente rate, niente punti della linea, niente lettera; il versato sulle sue rate lo conta il saldo (sotto).
        $pianiAnno = $esercizio === null ? [] : PianoRate::query()->where('condominio_id', $condominioId)->where('stato', '!=', StatoPianoRate::BOZZA->value)
            ->where(fn ($q) => $q->where('esercizio_id', $esercizio->id)
                ->orWhere(fn ($n) => $n->whereNull('esercizio_id')->whereHas('gestione.esercizi', fn ($e) => $e->where('esercizi.id', $esercizio->id))))
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
        $pianiDebiti = array_values(array_unique(array_map(fn ($r) => (int) $r['piano_rate_id'], $debiti['rate'])));
        $piani = PianoRate::query()->whereIn('id', array_values(array_unique([...$pianiAnno, ...$pianiDebiti])) ?: [0])
            ->where('stato', '!=', StatoPianoRate::BOZZA->value)
            ->with('gestione:id,nome,tipo')->orderBy('id')->get()->keyBy('id');
        // Un versamento su una rata nascosta si dice come quello su un piano in bozza: «versato su una rata non ancora emessa».
        $rateInBozza = self::rateDeiPianiInBozza($condominioId, (int) $anagrafica->id) + $nascoste;
        $info = self::infoDeiPiani($piani);

        $quote = RataQuote::query()->where('anagrafica_id', $anagrafica->id)
            ->whereHas('rata', fn ($q) => $q->whereIn('piano_rate_id', $piani->keys()->all() ?: [0]))
            ->with(['rata:id,piano_rate_id,numero_rata,data_scadenza', 'immobile.scala:id,name', 'immobile.tipologiaImmobile:id,nome'])
            ->orderBy('id')->get();
        $aGiornale = ScritturaContabile::query()->whereIn('id', $quote->pluck('scrittura_contabile_id')->filter()->unique()->values()->all() ?: [0])
            ->whereDate('data_competenza', '<=', $oggi)->pluck('id')->map(fn ($id) => (int) $id)->flip();

        $libro = self::versamentiDalLibro($condominioId, (int) $anagrafica->id, $oggi);

        $righe = [];
        foreach ($quote->groupBy(fn (RataQuote $q) => self::chiave((int) $q->rata_id, $q->immobile_id)) as $k => $gruppo) {
            /** @var RataQuote $prima */
            $prima = $gruppo->first();
            $rata = $prima->rata;
            $pianoId = (int) $rata->piano_rate_id;
            if (isset($nascoste[(int) $rata->id]) || (! in_array($pianoId, $pianiAnno, true) && ! isset($emesse[$k]))) {
                continue;
            }
            $importo = (int) $gruppo->sum('importo');
            $riportato = (int) $gruppo->sum('riportato');
            $scadenza = $rata->data_scadenza?->format('Y-m-d');
            $scaduta = false;
            $giorni = null;
            $pregresso = (int) $rata->numero_rata === 0;
            // La parte della rata che il credito di prima ha già pagato (decisione 1537 (2)): la rata 0 ha il suo trattamento e non la conta.
            $dalCredito = $pregresso ? 0 : (int) $gruppo->sum(fn (RataQuote $q) => self::dalCreditoDiPrima($q));
            if (isset($emesse[$k])) {
                $e = $emesse[$k];
                $emessa = true;
                [$residuo, $credito, $riportato] = [(int) $e['residuo'], (int) $e['credito'], (int) $e['riportato']];
                // Il dovuto è la quota, il versato quello che il resto dice: il dare e l'avere della lettura comune contano anche lo storno di un incasso
                // (in dare) e l'incasso stornato (in avere), e con la somma la rata da € 100,00 stornata era «€ 200,00, versati € 100,00».
                // Una quota a credito (il credito della gestione di prima) ha il solo credito.
                $dovuto = max(0, $importo);
                $versato = $importo < 0 ? 0 : max(0, $importo - $residuo - $riportato + $credito);
                $scadenza = $e['scadenza'] ?? $scadenza;
                $scaduta = (bool) $e['scaduta'] && $residuo > 0;
                $giorni = $scaduta ? $e['giorni_ritardo'] : null;
                $pregresso = $pregresso || $e['pregresso'] !== null;
            } elseif ($gruppo->contains(fn (RataQuote $q) => $q->scrittura_contabile_id !== null && isset($aGiornale[(int) $q->scrittura_contabile_id]))) {
                // Emessa e chiusa: la lettura comune non la dà.
                $emessa = true;
                $dovuto = $importo;
                $versato = max(0, $importo - $riportato);
                $residuo = 0;
                $credito = 0;
            } else {
                $emessa = false;
                $dovuto = $importo;
                $versato = $acconti[$k] ?? (int) $gruppo->sum(fn (RataQuote $q) => $q->versato());
                $residuo = max(0, $dovuto - $versato - $riportato);
                // Il versato oltre la quota; il credito di una quota sotto zero lo aggiunge il passo dopo, una volta sola. Prima contava due volte: la
                // rata 3 non emessa da − € 51,00 (il credito di prima che avanza sull'ultima rata) diceva € 102,00 di credito.
                $credito = max(0, $versato - max(0, $dovuto));
            }
            if ($dovuto < 0) {
                // Una rata a credito (il credito della gestione di prima): il credito, non un dovuto negativo.
                $credito += -$dovuto;
                $dovuto = 0;
            }
            // Coperta tutta dal credito di prima: la quota è a zero, ma la rata c'è e lo dice (decisione 1537 (2)). Prima la riga spariva.
            $coperta = $dovuto === 0 && $dalCredito > 0;
            if ($dovuto === 0 && $versato === 0 && $residuo === 0 && $credito === 0 && ! $coperta) {
                continue;
            }
            $stato = match (true) {
                $dovuto === 0 && $credito > 0 && $versato === 0 => 'credito',
                ! $emessa => 'non_emessa',
                $residuo === 0 => 'pagata',
                $scaduta => 'scaduta',
                $versato > 0 => 'parziale',
                default => 'da_pagare',
            };
            $p = $info[$pianoId];
            $numero = (int) $rata->numero_rata;
            $righe[] = [
                'id' => $rata->id . '-' . ($prima->immobile_id ?? 0),
                'numero' => $numero,
                'titolo' => $pregresso && $numero === 0 ? self::TITOLO_INIZIO : 'Rata ' . $numero,
                'sigla' => $numero === 0 ? self::SIGLA_INIZIO : $p['lettera'] . $numero,
                // Una rata non emessa che il credito di prima copre tutta non ha niente che lo studio chiederà: la riga dice solo che è coperta.
                'nota' => $riportato !== 0 && $gruppo->contains(fn (RataQuote $q) => $q->riportata())
                    ? RataQuote::fraseDelRiportoDi($versato, $riportato, $gruppo->first(fn (RataQuote $q) => $q->riportata())?->riportataNel())
                    : (! $emessa ? ($versato > 0 ? self::NOTA_ACCONTO_NON_EMESSA : ($coperta ? null : self::NOTA_NON_EMESSA)) : null),
                'gestione' => $p['nome'],
                'gestione_chiave' => $p['chiave'],
                'scadenza' => $scadenza,
                'dovuto' => $dovuto,
                'versato' => $versato,
                'residuo' => $residuo,
                'credito' => $credito,
                // Quanto della rata il credito di prima ha già pagato, in centesimi (decisione 1537 (2)): il dovuto è già al netto. Con il dovuto a zero
                // la rata è «Coperta dal tuo credito»; altrimenti la pagina scrive «€ 17,00 già scalati dal tuo credito» accanto ai € 66,00.
                'dal_credito' => $dalCredito,
                'stato' => $stato,
                'giorni_ritardo' => $giorni,
                'pregresso' => $pregresso,
                'segnalazione' => null,
                // La segnalazione in verifica o rifiutata era la richiesta «Usa il credito» (rilievo V1 della tappa 5): la riga non dice «Bonifico».
                'richiesta_del_credito' => false,
                'promemoria' => null,
                'segnalabile' => false,
                // Le righe di più unità con la stessa chiave sono la stessa rata: la pagina le mostra insieme, anche senza promemoria.
                'insieme' => 'rata-' . $rata->id,
                '_rata_id' => (int) $rata->id,
                '_piano_id' => $pianoId,
                '_immobile' => $prima->immobile,
                '_emessa' => $emessa,
                '_ordine' => $p['ordine'],
                '_nota_gestione' => $p['nota'],
                '_gestione_id' => (int) ($piani->get($pianoId)?->gestione_id ?? 0),
            ] + self::SEGNALAZIONE_VUOTA;
        }
        usort($righe, fn (array $a, array $b) => [$a['_ordine'], $a['numero'], $a['scadenza'] ?? '', $a['_rata_id']]
            <=> [$b['_ordine'], $b['numero'], $b['scadenza'] ?? '', $b['_rata_id']]);

        // Il promemoria della rata e la segnalazione del bonifico, uguali per le righe delle unità della stessa rata. Su una rata pagata una
        // segnalazione rifiutata di prima non vale più: la riga dice «Pagata», non «Da rivedere».
        if ($request !== null && $righe !== []) {
            $delleRate = AgendaDelPortale::promemoriaDelleRate($request, array_values(array_unique(array_column($righe, '_rata_id'))), $condominioId);
            foreach ($righe as $i => $r) {
                $p = $delleRate[$r['_rata_id']] ?? null;
                if ($p !== null) {
                    $righe[$i]['promemoria'] = $p['promemoria'];
                    $righe[$i]['segnalazione'] = in_array($r['stato'], ['pagata', 'credito'], true) ? null : $p['segnalazione'];
                    $righe[$i]['richiesta_del_credito'] = $righe[$i]['segnalazione'] !== null && ($p['richiesta_del_credito'] ?? false);
                    $righe[$i]['segnalabile'] = $p['segnalabile'];
                    // La cifra unica (Coda 1054): la chiave della rata nella finestra, il motivo del rifiuto, la segnalazione in verifica.
                    $righe[$i]['_evento_id'] = $p['evento_id'] ?? null;
                    $righe[$i]['_motivo'] = $righe[$i]['segnalazione'] === 'rifiutata' ? ($p['motivo'] ?? null) : null;
                    $righe[$i]['_segnalata_il'] = $p['segnalata_il'] ?? null;
                    $righe[$i]['_segnalazione_id'] = $p['segnalazione_id'] ?? null;
                    $righe[$i]['_importo_segnalato'] = $p['importo_segnalato'] ?? null;
                    $righe[$i]['_credito_richiesto'] = $p['credito_richiesto'] ?? 0;
                    $righe[$i]['_liberata'] = $p['liberata'] ?? null;
                }
            }
        }

        $insieme = self::insieme($righe, $libro);
        // Le gestioni che si pagano a parte (Coda 1054), e i bonifici segnalati che lo studio non ha ancora registrato né rifiutato (Coda 1219, decisione 1666,
        // {@see BonificiInViaggio}). Le rate in verifica che il loro bonifico non paga più tornano da versare prima di tutto il resto (Coda 1244).
        $aParte = self::gestioniAParte($condominioId);
        $inViaggio = $request === null ? [] : BonificiInViaggio::della((int) $anagrafica->id, $condominioId, $libro, $aParte);
        $insieme = BonificiInViaggio::liberate($insieme, $inViaggio, $restiNascosti, (int) $anagrafica->id);
        $liberate = collect($insieme)->where('e_liberata', true)->keyBy('rata_id');
        foreach ($righe as $i => $r) {
            $v = $liberate->get($r['_rata_id']);
            if ($v !== null && (int) $r['residuo'] > 0) {
                $righe[$i] = ['segnalazione' => null, 'richiesta_del_credito' => false, 'segnalabile' => $v['segnalabile'], 'promemoria' => $v['promemoria']] + $r;
            }
        }
        $prossima = self::prossima($insieme, $oggi);
        // La nota della prossima rata (decisione 1504): «fra N giorni», sulle righe di quella rata; una non emessa ha già la sua, una scaduta ha i giorni
        // di ritardo.
        if ($prossima !== null) {
            $giorni = (int) Carbon::parse($oggi)->diffInDays(Carbon::parse($prossima['scadenza']), false);
            foreach ($righe as $i => $r) {
                if ($giorni >= 0 && $r['_rata_id'] === $prossima['rata_id'] && $r['nota'] === null) {
                    $righe[$i]['nota'] = match ($giorni) { 0 => 'oggi', 1 => 'domani', default => "fra {$giorni} giorni" };
                }
            }
        }

        // Il credito e il debito che lo studio conta e le rate non dicono (decisioni 1513 e 1514): il conguaglio dei passaggi a debito ha una riga sua.
        [$aggiunte, $credito, $creditoPerGestione] = self::comeLoStudio($righe, $condominioId, (int) $anagrafica->id, $info, $piani, $nascoste);
        if ($aggiunte !== []) {
            $righe = [...$righe, ...$aggiunte];
            usort($righe, fn (array $a, array $b) => [$a['_ordine'], $a['numero'], $a['scadenza'] ?? '', $a['_rata_id']]
                <=> [$b['_ordine'], $b['numero'], $b['scadenza'] ?? '', $b['_rata_id']]);
        }

        // Lo scaduto di ogni gestione, dalla lettura comune: la somma è lo scaduto della casella. Il credito di una gestione si confronta solo con il suo
        // (decisione 1554 (4)).
        $scadutoPerGestione = [];
        foreach ($debiti['rate'] as $r) {
            if ((int) $r['residuo'] > 0 && $r['scaduta']) {
                $g = (int) ($r['gestione_id'] ?? 0);
                $scadutoPerGestione[$g] = ($scadutoPerGestione[$g] ?? 0) + (int) $r['residuo'];
            }
        }

        // Le rate che il credito della loro gestione copre per intero (decisioni 1536 e 1554 (4)) non chiedono «Ho fatto il bonifico» in nessuna parte
        // del portale, e il server rifiuta la segnalazione ({@see BonificoSegnalabile::copertaDalCredito()}): la regola è una, qui.
        // Con «I condòmini possono usare il loro credito» spento (decisione 1614) nessuna rata è coperta né pagata dal credito nel portale: la cifra resta
        // intera, e il credito si vede a parte (`crediti_a_parte` di {@see self::posizione()}). Lo studio lo usa quando l'assemblea decide.
        $usaCredito = self::usaCredito($condominioId);
        $coperte = $usaCredito ? self::coperteDalCredito($insieme, $creditoPerGestione) : [];
        // Il promemoria della rata coperta lo dice alla finestra della rata (`coperta`: il credito della gestione e il suo nome se la persona ne ha più
        // d'una), che al posto dei pulsanti del bonifico e del credito scrive «Coperta dal tuo credito», come la Casa e l'agenda.
        $nomiGestioni = self::nomiDelleGestioni($piani, array_keys($creditoPerGestione), $condominioId);
        $copertura = self::coperturaDelleRate($insieme, $oggi, $coperte, $creditoPerGestione, $nomiGestioni);
        foreach ($righe as $i => $r) {
            if (isset($coperte[$r['_rata_id']])) {
                $righe[$i]['segnalabile'] = false;
                if (is_array($r['promemoria'] ?? null)) {
                    $righe[$i]['promemoria']['coperta'] = $copertura[$r['_rata_id']];
                }
            }
        }
        foreach ($insieme as $i => $r) {
            if (isset($coperte[$r['rata_id']])) {
                $insieme[$i]['segnalabile'] = false;
                if (is_array($r['promemoria'] ?? null)) {
                    $insieme[$i]['promemoria']['coperta'] = $copertura[$r['rata_id']];
                }
            }
        }

        // La cifra unica (1.13.0-beta.6, Coda 1054, decisioni 1611 (1)–(3)): il credito che si toglie adesso dalle rate di ogni gestione
        // ({@see self::conIlCreditoOra()}).
        $creditoInVerifica = self::creditoInVerifica($piani, (int) $anagrafica->id);
        $insieme = self::conIlCreditoOra($insieme, $usaCredito ? $creditoPerGestione : [], $creditoInVerifica, $coperte, $aParte);
        // Il bonifico in viaggio resta in verifica anche se la rata segnalata è cambiata (Coda 1219): le rate che copre sono «in verifica» anche nelle righe e
        // nella finestra della rata.
        [$insieme, $bonificiSenzaRata] = BonificiInViaggio::sulleRate($insieme, $inViaggio, $aParte, $restiNascosti);
        $rateInViaggio = collect($insieme)->where('in_viaggio', true)->keyBy('rata_id');
        foreach ($righe as $i => $r) {
            $v = $rateInViaggio->get($r['_rata_id']);
            if ($v !== null && (int) $r['residuo'] > 0) {
                $righe[$i] = ['segnalazione' => 'in_verifica', 'richiesta_del_credito' => false, 'segnalabile' => false, 'promemoria' => $v['promemoria']] + $r;
            }
        }
        // Rilievo V3 della tappa 5: la rata che il credito della sua gestione paga tutta adesso (qualcosa dal credito, niente da versare; la regola di
        // `paga_il_credito` di {@see self::bonifici()}) non chiede «Ho fatto il bonifico» nella riga di «Tutte le rate» né nella finestra della rata, ma
        // «Chiedi allo studio di usare il credito». Con il credito spento `dal_credito_ora` è zero, e nessuna rata lo è.
        $pagaIlCredito = [];
        foreach ($insieme as $i => $r) {
            $insieme[$i]['paga_il_credito'] = $r['emessa'] && (int) $r['residuo'] > 0 && (int) $r['dal_credito_ora'] > 0 && (int) $r['da_versare'] === 0 && ! $r['coperta'];
            if ($insieme[$i]['paga_il_credito']) {
                $pagaIlCredito[(int) $r['rata_id']] = true;
            }
        }

        // Coda 1147: la rata chiusa dal credito, senza denaro, dice «Pagata col credito il 20/12/2026» anche in «Tutte le rate»: la decide il server (lo
        // stesso `pagata_col_credito` del grafico), la pagina scrive soltanto la frase.
        $chiusaDalCredito = [];
        $chiusaInParte = [];
        foreach ($insieme as $r) {
            if (($r['pagata_col_credito'] ?? false) && ($r['pagata_il'] ?? null) !== null) {
                $chiusaDalCredito[(int) $r['rata_id']] = (string) $r['pagata_il'];
            } elseif ((int) ($r['pagata_in_parte_col_credito'] ?? 0) > 0 && ($r['pagata_il'] ?? null) !== null) {
                // Denaro e credito: «Pagata il 15/12/2026, € 40,00 dal tuo credito».
                $chiusaInParte[(int) $r['rata_id']] = ['giorno' => (string) $r['pagata_il'], 'credito' => (int) $r['pagata_in_parte_col_credito']];
            }
        }
        foreach ($righe as $i => $r) {
            $righe[$i]['pagata_col_credito_il'] = $chiusaDalCredito[$r['_rata_id']] ?? null;
            $righe[$i]['pagata_anche_col_credito'] = $chiusaInParte[$r['_rata_id']] ?? null;
            $righe[$i]['paga_il_credito'] = isset($pagaIlCredito[$r['_rata_id']]);
            if ($righe[$i]['paga_il_credito'] && is_array($r['promemoria'] ?? null)) {
                $righe[$i]['promemoria']['paga_il_credito'] = true;
            }
        }

        $senzaPregresso = array_values(array_filter($insieme, fn (array $r) => ! $r['pregresso']));
        $scaduto = (int) $debiti['totali']['scaduto'];
        $creditoNetto = 0;
        foreach (array_unique([...array_keys($creditoPerGestione), ...array_keys($scadutoPerGestione)]) as $g) {
            $creditoNetto += max(0, ($creditoPerGestione[$g] ?? 0) - ($scadutoPerGestione[$g] ?? 0));
        }
        $riepilogo = [
            'alla' => $oggi,
            'scaduto' => $scaduto,
            'giorni_ritardo' => $scaduto > 0 && (int) $debiti['totali']['ritardo_massimo'] > 0 ? (int) $debiti['totali']['ritardo_massimo'] : null,
            // Il resto delle rate emesse e le righe dei saldi non ancora in una rata: le righe della pagina, sommate.
            'da_pagare' => array_sum(array_map(fn (array $r) => $r['_emessa'] ? $r['residuo'] : 0, $righe)),
            // Accanto al da pagare, non sottratto (1513): da pagare meno credito è la posizione dell'estratto conto dello studio. Il versato su una rata
            // non ancora emessa non è credito: resta nei versamenti, con la frase dell'estratto.
            'credito' => $credito,
            // «€ 358,19 a tuo favore, al netto dello scaduto» di «La mia posizione» (tappa 14, D6): il credito meno lo scaduto, mai sotto zero. È solo
            // una riga sotto la casella: il credito resta quello di sopra, accanto al da pagare. Gestione per gestione (decisione 1554 (4)): la somma di
            // max(0, credito della gestione − scaduto della gestione). Anna Rossi, € 500,00 di credito sull'ordinaria e € 300,00 scaduti sui lavori: € 500,00,
            // non € 200,00. Con una gestione sola è il credito meno lo scaduto, come prima.
            'credito_netto' => $creditoNetto,
            'in_regola' => $scaduto === 0,
            'rate_pagate' => count(array_filter($senzaPregresso, fn (array $r) => in_array($r['stato'], ['pagata', 'credito'], true))),
            'rate_totali' => count($senzaPregresso),
            'prossima_rata' => $prossima === null ? null : [
                // Con il nome della causale e di «Da fare per te»: «Rata 3» del piano principale, «Rata A3» di un altro piano.
                'numero' => $prossima['numero'], 'titolo' => $prossima['numero'] === 0 || ($info[$prossima['piano_id']]['principale'] ?? false)
                    ? $prossima['titolo'] : 'Rata ' . $prossima['sigla'],
                'scadenza' => $prossima['scadenza'],
                'importo' => $prossima['residuo'], 'emessa' => $prossima['emessa'],
                // La più vecchia da pagare può essere già scaduta: la pagina dice «scaduta dal», non «entro il».
                'scaduta' => $prossima['emessa'] && $prossima['scadenza'] !== null && $prossima['scadenza'] < $oggi,
            ],
        ];

        return [
            'condominio_id' => $condominioId,
            'anagrafica' => $anagrafica,
            'esercizio' => $esercizio,
            'anno' => $esercizio !== null ? EstrattoContoDellaPersona::anno($esercizio) : null,
            'righe' => $righe,
            'insieme' => $insieme,
            'riepilogo' => $riepilogo,
            'versamenti' => $libro,
            'info_piani' => $info,
            'rate_in_bozza' => $rateInBozza,
            // Per gestione (decisione 1554 (4)): il credito della pagina, lo scaduto, le rate che il credito della loro gestione copre per intero e il nome
            // di ogni gestione, per la frase del credito di «Da pagare adesso».
            'credito_per_gestione' => $creditoPerGestione,
            'scaduto_per_gestione' => $scadutoPerGestione,
            'coperte' => $coperte,
            'copertura' => $copertura,
            'nomi_gestioni' => $nomiGestioni,
            // La cifra unica (Coda 1054): le gestioni a parte del palazzo ({@see self::gestioniAParte()}) e, per gestione, il credito già chiesto in
            // segnalazioni ancora in verifica (Coda 1051), che non si offre di nuovo.
            'a_parte' => $aParte,
            'credito_in_verifica' => $creditoInVerifica,
            // I bonifici segnalati che non hanno più una rata in verifica (Coda 1219): la pagina li dice lo stesso.
            'bonifici_senza_rata' => $bonificiSenzaRata,
            // Le due scelte dello studio (decisioni 1614 e 1615).
            'usa_credito' => $usaCredito,
            'segnalazioni' => self::segnalazioniAccese($condominioId),
        ];
    }

    /**
     * La lettura dei debiti senza le rate che la persona non vede ({@see EventiRataCondomino::nascosteA()}), con lo scaduto e il ritardo rifatti sulle altre,
     * e quanto resta di ogni rata nascosta. Il caso: Sala ha le rate 1, 2 e 3 emesse e non pubblicate, € 1.281,75 scaduti per lo studio e € 0,00 qui.
     *
     * @param  array<string, mixed>  $debiti
     * @param  array<int, true>  $nascoste
     * @return array{0: array<string, mixed>, 1: array<int, int>}
     */
    private static function senzaLeNascoste(array $debiti, array $nascoste): array
    {
        if ($nascoste === []) {
            return [$debiti, []];
        }
        $resti = [];
        $viste = [];
        foreach ($debiti['rate'] as $r) {
            if (isset($nascoste[(int) $r['rata_id']])) {
                $resti[(int) $r['rata_id']] = ($resti[(int) $r['rata_id']] ?? 0) + (int) $r['residuo'];
            } else {
                $viste[] = $r;
            }
        }
        $scadute = array_filter($viste, fn (array $r) => $r['scaduta'] && (int) $r['residuo'] > 0);
        $debiti['rate'] = $viste;
        $debiti['totali'] = ['scaduto' => array_sum(array_column($scadute, 'residuo')),
            'ritardo_massimo' => max([0, ...array_map('intval', array_column($scadute, 'giorni_ritardo'))])] + $debiti['totali'];

        return [$debiti, $resti];
    }

    /**
     * Il credito già chiesto dalla persona in segnalazioni ancora in verifica, per gestione, in centesimi (Coda 1051): per ogni gestione dei piani della
     * pagina {@see CreditoService::creditoGiaDichiaratoNellaGestione()}, che legge `meta.credito_richiesto` dei promemoria in verifica di tutti i piani
     * della gestione (un piano senza gestione, piano per piano). Lo stesso credito non si offre due volte. Il caso: Anna Bianchi ha € 300,00 di credito
     * sull'ordinaria e ha segnalato la rata 2 chiedendo di usarne € 300,00; finché lo studio non registra, la rata 3 non riceve niente dal credito.
     *
     * Per gestione e non per piano, come la cifra unica toglie il credito: una richiesta aperta su un piano e il credito usato dallo studio per la rata
     * di un altro piano della stessa gestione si vedono a vicenda. Prima, contato piano per piano, l'incasso della rata A1 degli addebiti col credito del
     * preventivo «liberava» la richiesta aperta sulla rata 1 del preventivo, e la cifra offriva di nuovo quel credito sulla rata 2.
     *
     * @param  Collection<int, PianoRate>  $piani
     * @return array<int, int>
     */
    private static function creditoInVerifica(Collection $piani, int $anagraficaId): array
    {
        $esito = [];
        $servizio = app(CreditoService::class);
        foreach ($piani->groupBy(fn (PianoRate $p) => (int) ($p->gestione_id ?? 0)) as $g => $dellaGestione) {
            $chiesto = (int) $g === 0
                ? (int) $dellaGestione->sum(fn (PianoRate $p) => $servizio->creditoGiaDichiarato((int) $p->id, $anagraficaId))
                : $servizio->creditoGiaDichiaratoNellaGestione((int) $g, $anagraficaId);
            if ($chiesto > 0) {
                $esito[(int) $g] = $chiesto;
            }
        }

        return $esito;
    }

    /**
     * Il credito che si toglie adesso dalle rate (1.13.0-beta.6, decisione 1611 (2), Coda 1063), su ogni rata «insieme»: `dal_credito_ora` è la parte
     * del resto che il credito della sua gestione paga adesso, `da_versare` il resto meno quella parte; `a_parte` dice se la gestione si paga a parte,
     * `in_verifica` se la rata ha un bonifico segnalato che lo studio non ha ancora rivisto.
     *
     * **La regola.** Per ogni gestione il credito disponibile è il credito della gestione come lo conta lo studio (`credito_per_gestione`,
     * {@see self::comeLoStudio()}) meno il credito già chiesto in segnalazioni ancora in verifica della stessa persona sulla stessa gestione (Coda 1051).
     * Si toglie dalle rate emesse con un resto di quella gestione **dalla più vecchia** (scadenza, poi numero), saltando quelle in verifica, finché ce
     * n'è. Il credito di una gestione non tocca un'altra (decisione 30.11). La parte resta sulla rata anche se il condòmino la toglie dal bonifico:
     * il credito va sul debito più vecchio, come lo imputerebbe lo studio, e resta suo finché lo studio non lo usa.
     *
     * Il caso: Anna Bianchi ha € 100,00 di credito sull'ordinaria (ha versato € 650,00 sulla rata 1 da € 550,00): la rata 2 da € 550,00 dice «€ 100,00
     * dal tuo credito: da versare € 450,00». Con € 300,00 e due rate da € 550,00: € 300,00 dalla prima, da versare € 250,00 e € 550,00, € 800,00 in tutto,
     * mai € 500,00. Diverso da `dal_credito`, il credito degli anni prima già messo nella quota (decisione 1537 (2), PR 86): il dovuto è già al netto
     * di quello, e la pagina dice le due cose.
     *
     * @param  list<array<string, mixed>>  $insieme
     * @param  array<int, int>  $creditoPerGestione
     * @param  array<int, int>  $creditoInVerifica
     * @param  array<int, true>  $coperte
     * @param  array<int, array<string, mixed>>  $aParte
     * @return list<array<string, mixed>>
     */
    private static function conIlCreditoOra(array $insieme, array $creditoPerGestione, array $creditoInVerifica, array $coperte, array $aParte): array
    {
        $resta = [];
        // Il credito già chiesto con una segnalazione resta della sua rata, anche se la rata è tornata da versare (Coda 1244).
        $chiesto = [];
        foreach ($creditoPerGestione as $g => $c) {
            $resta[(int) $g] = max(0, (int) $c - (int) ($creditoInVerifica[(int) $g] ?? 0));
            $chiesto[(int) $g] = min((int) $c, (int) ($creditoInVerifica[(int) $g] ?? 0));
        }
        // `insieme` è già in ordine di scadenza, poi numero: la prima rata di ogni gestione è la più vecchia.
        foreach ($insieme as $i => $r) {
            $g = (int) $r['gestione_id'];
            $inVerifica = $r['segnalazione'] === 'in_verifica';
            $ora = 0;
            $suo = min((int) $r['credito_richiesto'], $chiesto[$g] ?? 0);
            $chiesto[$g] = ($chiesto[$g] ?? 0) - $suo;
            // La parte già segnalata di una rata tornata da versare in parte non si paga col credito.
            $scoperto = max(0, (int) $r['residuo'] - (int) ($r['gia_segnalato'] ?? 0));
            if (! $inVerifica && $suo > 0) {
                $ora = min($scoperto, $suo);
            }
            if ($r['emessa'] && $scoperto > $ora && ! $inVerifica && ($resta[$g] ?? 0) > 0) {
                $parte = min($scoperto - $ora, $resta[$g]);
                $ora += $parte;
                $resta[$g] -= $parte;
            }
            $insieme[$i]['dal_credito_ora'] = $ora;
            $insieme[$i]['da_versare'] = $scoperto - $ora;
            $insieme[$i]['a_parte'] = isset($aParte[$g]);
            $insieme[$i]['in_verifica'] = $inVerifica;
            $insieme[$i]['coperta'] = isset($coperte[(int) $r['rata_id']]);
        }

        return $insieme;
    }

    /**
     * Per ogni rata coperta ({@see self::coperteDalCredito()}) ciò che la finestra della rata scrive: il credito della sua gestione e il nome della gestione
     * quando nel palazzo ce n'è più d'una, con rate da pagare adesso o con un credito (la stessa regola della frase di «Da pagare adesso»). Il caso: la
     * rata 2 dell'ordinaria di Anna Rossi, € 700,00 di credito sull'ordinaria e i lavori da pagare: «Il tuo credito di € 700,00 sulla gestione
     * «Ordinaria 2026» la copre».
     *
     * @param  list<array<string, mixed>>  $insieme
     * @param  array<int, true>  $coperte
     * @param  array<int, int>  $creditoPerGestione
     * @param  array<int, string>  $nomi
     * @return array<int, array{credito: int, gestione: string|null}> per id della rata
     */
    private static function coperturaDelleRate(array $insieme, string $oggi, array $coperte, array $creditoPerGestione, array $nomi): array
    {
        if ($coperte === []) {
            return [];
        }
        $elenco = self::rateDaPagareAdesso(['insieme' => $insieme, 'riepilogo' => ['alla' => $oggi]], true);
        $inGioco = array_unique([...array_map(fn (array $r) => (int) $r['gestione_id'], $elenco),
            ...array_keys(array_filter($creditoPerGestione, fn ($c) => (int) $c > 0))]);
        $esito = [];
        // Tutte le rate coperte, anche quelle che non sono fra le rate da pagare adesso (la L2 di marzo, decisione 1556).
        foreach (self::emesseDaPagare($insieme) as $r) {
            $g = (int) $r['gestione_id'];
            if (isset($coperte[(int) $r['rata_id']])) {
                $esito[(int) $r['rata_id']] = ['credito' => (int) ($creditoPerGestione[$g] ?? 0), 'gestione' => count($inGioco) > 1 ? ($nomi[$g] ?? null) : null];
            }
        }

        return $esito;
    }

    /**
     * Le rate emesse e non pagate che il credito della loro gestione copre per intero: quelle di una gestione il cui credito arriva al resto di **tutte**
     * le sue rate emesse e non pagate, non solo di quelle di «Da pagare adesso» (decisione 1536, gestione per gestione dalla 1554 (4), su tutte le rate
     * emesse dalla 1556). Il credito di una gestione non copre le rate di un'altra, come nello studio ({@see CreditoService::nettoDellaPersona()}: «decide
     * l'amministratore»). Se copre solo una parte delle rate della sua gestione, nessuna di quelle è coperta: i pulsanti restano (1536), e lo studio
     * sceglie quando usarlo. Il caso: Anna Rossi ha € 500,00 di credito sull'ordinaria e € 300,00 scaduti sui lavori; nessuna rata dei lavori è coperta.
     * Con € 2.500,00 sui lavori e le rate L1 (scaduta) e L2 (a marzo) da € 100,00, tutte e due sono coperte: prima la L2 chiedeva «Ho fatto il bonifico»
     * perché non era fra le rate da pagare adesso (lente denaro, R1). E lo stesso credito non dà più due esiti secondo la rata futura di un'altra gestione.
     *
     * @param  list<array<string, mixed>>  $insieme
     * @param  array<int, int>  $creditoPerGestione
     * @return array<int, true> per id della rata
     */
    private static function coperteDalCredito(array $insieme, array $creditoPerGestione): array
    {
        $emesse = self::emesseDaPagare($insieme);
        $totali = [];
        foreach ($emesse as $r) {
            $totali[$r['gestione_id']] = ($totali[$r['gestione_id']] ?? 0) + (int) $r['residuo'];
        }
        $coperte = [];
        foreach ($emesse as $r) {
            $credito = (int) ($creditoPerGestione[$r['gestione_id']] ?? 0);
            if ($credito > 0 && $credito >= $totali[$r['gestione_id']]) {
                $coperte[(int) $r['rata_id']] = true;
            }
        }

        return $coperte;
    }

    /**
     * Le rate emesse con ancora qualcosa da pagare, di ogni gestione e di ogni scadenza: quelle che il credito della loro gestione può coprire
     * ({@see self::coperteDalCredito()}). Anche quelle col bonifico in verifica: per lo studio non sono ancora pagate.
     *
     * @param  list<array<string, mixed>>  $insieme
     * @return list<array<string, mixed>>
     */
    private static function emesseDaPagare(array $insieme): array
    {
        return array_values(array_filter($insieme, fn (array $r) => $r['emessa'] && (int) $r['residuo'] > 0));
    }

    /**
     * Il nome di ogni gestione della pagina e di ogni gestione con un credito, per id: dai piani, e per una gestione senza piani nella pagina (il
     * conguaglio di un passaggio) dalla gestione. La chiave 0 (un piano senza gestione) non ha nome.
     *
     * @param  Collection<int, PianoRate>  $piani
     * @param  list<int>  $altre
     * @return array<int, string>
     */
    private static function nomiDelleGestioni(Collection $piani, array $altre, int $condominioId): array
    {
        $nomi = [];
        foreach ($piani as $p) {
            if ((int) ($p->gestione_id ?? 0) > 0 && $p->gestione !== null) {
                $nomi[(int) $p->gestione_id] = (string) $p->gestione->nome;
            }
        }
        $mancano = array_values(array_filter($altre, fn (int $g) => $g > 0 && ! isset($nomi[$g])));
        if ($mancano !== []) {
            foreach (\App\Models\Gestione::query()->where('condominio_id', $condominioId)->whereKey($mancano)->pluck('nome', 'id') as $id => $nome) {
                $nomi[(int) $id] = (string) $nome;
            }
        }

        return $nomi;
    }

    /**
     * Le rate dei piani ancora in bozza del palazzo con una quota della persona (decisione 1509): la pagina non le mostra, e la descrizione di un
     * versamento dice la parte versata su di loro con le parole dell'estratto conto dello studio («versato su una rata non ancora emessa»).
     *
     * @return array<int, true>
     */
    private static function rateDeiPianiInBozza(int $condominioId, int $anagraficaId): array
    {
        return RataQuote::query()->where('anagrafica_id', $anagraficaId)
            ->whereHas('rata.pianoRate', fn ($p) => $p->where('condominio_id', $condominioId)->where('stato', StatoPianoRate::BOZZA->value))
            ->pluck('rata_id')->mapWithKeys(fn ($id) => [(int) $id => true])->all();
    }

    /**
     * Il credito del riepilogo e le righe che lo studio conta e le rate della pagina non dicono (decisioni 1513 e 1514), con le parti dell'estratto conto
     * dello studio ({@see CreditoService::nettoDellaPersona()}), gestione per gestione: il da pagare della gestione è il resto delle sue rate emesse più il
     * debito che sta ancora nei saldi, in nessuna rata, una riga per unità e senza scadenza: «Conguaglio del passaggio del 15/11/2026», «Saldo del 2026» per il
     * riporto di «Approva il 2026», «Situazione a inizio gestione» per un saldo scritto a mano. Il credito è il da pagare più il saldo dello studio (credito
     * meno debito). Così da pagare meno credito è, in ogni gestione, il netto dello studio: Cecilia ha € 1,09 da pagare e € 359,28 di credito, € 358,19
     * nell'estratto. Se lo studio conta un debito che le rate emesse non hanno (il riporto su una rata non ancora emessa, la situazione a inizio gestione di un
     * piano in bozza), il credito non va sotto zero: quel debito ha una riga sua.
     *
     * Il riporto della chiusura (Coda 903, decisione 1662): Conti ha la rata 1 del 2027 da € 255,62 e € 308,40 riportati dal 2026, che nessun piano ha ancora
     * preso. Prima la pagina diceva € 255,62, e pagati quelli € 0,00; adesso € 564,02, come il suo estratto conto. Se ne ha già versati € 100,00 in acconto, la
     * riga ne chiede € 208,40.
     *
     * Il credito resta anche gestione per gestione (decisione 1554 (4)): il credito di una gestione copre solo le rate della sua, come nello studio.
     *
     * Le rate nascoste (Coda 1218) contano come non ancora emesse: il debito degli anni prima che portano con sé resta nella riga «Debito non ancora in una
     * rata emessa», come il giorno prima dell'emissione, e la spesa dell'anno no.
     *
     * @param  list<array<string, mixed>>  $righe
     * @param  array<int, array<string, mixed>>  $info
     * @param  Collection<int, PianoRate>  $piani
     * @param  array<int, true>  $nascoste
     * @return array{0: list<array<string, mixed>>, 1: int, 2: array<int, int>} [le righe in più, il credito in centesimi, il credito per gestione]
     */
    private static function comeLoStudio(array $righe, int $condominioId, int $anagraficaId, array $info, Collection $piani, array $nascoste): array
    {
        $studio = app(CreditoService::class)->nettoDellaPersona($condominioId, $anagraficaId, $nascoste);
        $daPagare = [];
        foreach ($righe as $r) {
            if ($r['_emessa'] && $r['residuo'] > 0) {
                $daPagare[$r['_gestione_id']] = ($daPagare[$r['_gestione_id']] ?? 0) + $r['residuo'];
            }
        }
        // I saldi in nessuna rata, netti per gestione, unità e provenienza: a debito sono una riga, a credito stanno nel credito della gestione.
        $saldi = [];
        foreach ($studio['conguaglio_righe'] as $c) {
            $g = (int) ($c['gestione_id'] ?? 0);
            $origine = $c['passaggio_id'] !== null ? 'passaggio' : ($c['dal_esercizio_id'] !== null ? 'dal-' . $c['dal_esercizio_id'] : 'a-mano');
            $k = $g . '|' . (int) ($c['immobile_id'] ?? 0) . '|' . $origine;
            $saldi[$k] ??= ['gestione_id' => $g, 'immobile_id' => $c['immobile_id'], 'importo' => 0, 'passaggi' => [], 'dal_esercizio_id' => $c['dal_esercizio_id'], 'origine' => $origine];
            $saldi[$k]['importo'] += (int) $c['importo'];
            if ($c['passaggio_id'] !== null) {
                $saldi[$k]['passaggi'][(int) $c['passaggio_id']] = true;
            }
        }
        $saldi = array_filter($saldi, fn (array $c) => $c['importo'] > 0);
        $passaggi = [];
        foreach ($saldi as $c) {
            $passaggi += $c['passaggi'];
        }
        $date = \App\Models\Gestionale\Subentro::query()->whereIn('id', array_keys($passaggi) ?: [0])
            ->get(['id', 'data_atto', 'decorrenza'])->mapWithKeys(fn ($p) => [(int) $p->id => $p->data_atto ?? $p->decorrenza])->all();
        $anni = Esercizio::query()->whereIn('id', array_values(array_filter(array_column($saldi, 'dal_esercizio_id'))) ?: [0])->get()
            ->mapWithKeys(fn (Esercizio $e) => [(int) $e->id => EstrattoContoDellaPersona::anno($e)])->all();
        $unita = Immobile::query()->whereIn('id', array_values(array_filter(array_column($saldi, 'immobile_id'))) ?: [0])
            ->with(['scala:id,name', 'tipologiaImmobile:id,nome'])->get()->keyBy('id');

        $aggiunte = [];
        $acconti = $studio['saldi_coperti_dagli_acconti'];
        foreach ($saldi as $c) {
            $g = $c['gestione_id'];
            // L'acconto già versato, dalla riga più vecchia: su una riga può coprirne solo una parte.
            $versato = min($c['importo'], $acconti[$g] ?? 0);
            $acconti[$g] = ($acconti[$g] ?? 0) - $versato;
            $daPagare[$g] = ($daPagare[$g] ?? 0) + $c['importo'] - $versato;
            $passaggi = array_keys($c['passaggi']);
            $giorno = count($passaggi) === 1 && ($date[$passaggi[0]] ?? null) !== null ? Carbon::parse($date[$passaggi[0]])->format('d/m/Y') : null;
            $titolo = match (true) {
                count($passaggi) > 1 => 'Conguaglio di ' . count($passaggi) . ' passaggi',
                $c['origine'] === 'passaggio' => 'Conguaglio del passaggio' . ($giorno !== null ? ' del ' . $giorno : ''),
                isset($anni[$c['dal_esercizio_id']]) => 'Saldo del ' . $anni[$c['dal_esercizio_id']],
                default => self::TITOLO_INIZIO,
            };
            $nota = $versato > 0 ? self::NOTA_VERSATO_IN_ACCONTO : ($c['origine'] === 'passaggio' ? null : self::NOTA_DA_CHIEDERE);
            $unitaDellaRiga = $unita->get((int) ($c['immobile_id'] ?? 0)) ?? self::unitaDellaGestione($righe, $g, $condominioId, $anagraficaId);
            $id = $c['origine'] === 'passaggio' ? 'conguaglio-' . $g . '-' . (int) ($c['immobile_id'] ?? 0) . '-' . implode('-', $passaggi)
                : 'saldo-' . $g . '-' . (int) ($c['immobile_id'] ?? 0) . '-' . $c['origine'];
            $aggiunte[] = self::rigaDelloStudio($id, $titolo, $nota, $c['importo'], $g, $unitaDellaRiga, $info, $piani, $condominioId, $versato);
        }

        $credito = 0;
        $perGestione = [];
        $gestioni = array_unique([...array_keys($studio['parti_per_gestione']), ...array_keys($daPagare)]);
        sort($gestioni);
        foreach ($gestioni as $g) {
            $p = $studio['parti_per_gestione'][$g] ?? ['credito' => 0, 'debito' => 0];
            $c = ($daPagare[$g] ?? 0) + (int) $p['credito'] - (int) $p['debito'];
            if ($c >= 0) {
                $credito += $c;
                if ($c > 0) {
                    $perGestione[(int) $g] = $c;
                }

                continue;
            }
            // Lo studio conta un debito che le rate emesse della pagina non hanno.
            $aggiunte[] = self::rigaDelloStudio('da-chiedere-' . $g, self::TITOLO_DA_CHIEDERE, self::NOTA_DA_CHIEDERE, -$c, $g,
                self::unitaDellaGestione($righe, $g, $condominioId, $anagraficaId), $info, $piani, $condominioId);
        }

        return [$aggiunte, $credito, $perGestione];
    }

    /**
     * Una riga che lo studio conta e le rate non hanno, nella forma della situazione a inizio gestione: senza scadenza, quindi mai scaduta, da pagare,
     * nella gestione del suo piano (il principale, se la gestione ne ha uno nella pagina). `$versato` è la parte già versata in acconto.
     *
     * @param  array<int, array<string, mixed>>  $info
     * @param  Collection<int, PianoRate>  $piani
     * @return array<string, mixed>
     */
    private static function rigaDelloStudio(string $id, string $titolo, ?string $nota, int $importo, int $gestioneId, ?Immobile $immobile, array $info, Collection $piani,
        int $condominioId, int $versato = 0): array
    {
        $piano = $piani->filter(fn (PianoRate $p) => (int) ($p->gestione_id ?? 0) === $gestioneId)
            ->sortBy(fn (PianoRate $p) => $info[(int) $p->id]['ordine'] ?? PHP_INT_MAX)->first();
        $p = $piano !== null ? $info[(int) $piano->id] : null;
        $nome = $p['nome'] ?? (string) (\App\Models\Gestione::query()->where('condominio_id', $condominioId)->whereKey($gestioneId)->value('nome') ?? 'Senza gestione');

        return [
            'id' => $id,
            'numero' => 0,
            'titolo' => $titolo,
            'sigla' => self::SIGLA_INIZIO,
            'nota' => $nota,
            'gestione' => $nome,
            'gestione_chiave' => $p['chiave'] ?? 'gestione-' . $gestioneId,
            'scadenza' => null,
            'dovuto' => $importo,
            'versato' => $versato,
            'residuo' => $importo - $versato,
            'credito' => 0,
            'dal_credito' => 0,
            'stato' => $versato === 0 ? 'da_pagare' : ($versato < $importo ? 'parziale' : 'pagata'),
            'giorni_ritardo' => null,
            'pregresso' => true,
            'segnalazione' => null,
            'richiesta_del_credito' => false,
            'promemoria' => null,
            'segnalabile' => false,
            'insieme' => $id,
            '_rata_id' => 0,
            '_piano_id' => $piano !== null ? (int) $piano->id : 0,
            '_immobile' => $immobile,
            '_emessa' => true,
            '_ordine' => $p['ordine'] ?? PHP_INT_MAX,
            '_nota_gestione' => $p['nota'] ?? null,
            '_gestione_id' => $gestioneId,
        ] + self::SEGNALAZIONE_VUOTA;
    }

    /**
     * L'unità di una riga senza la sua: la prima della gestione nella pagina, la prima della pagina, o la prima unità della persona nel palazzo.
     *
     * @param  list<array<string, mixed>>  $righe
     */
    private static function unitaDellaGestione(array $righe, int $gestioneId, int $condominioId, int $anagraficaId): ?Immobile
    {
        foreach ($righe as $r) {
            if ($r['_gestione_id'] === $gestioneId && $r['_immobile'] !== null) {
                return $r['_immobile'];
            }
        }

        return $righe[0]['_immobile'] ?? Immobile::query()->where('condominio_id', $condominioId)
            ->whereIn('id', DB::table('anagrafica_immobile')->where('anagrafica_id', $anagraficaId)->select('immobile_id'))
            ->with(['scala:id,name', 'tipologiaImmobile:id,nome'])->orderBy('id')->first();
    }

    /**
     * Il dettaglio del palazzo scelto (`PosizioneDelPalazzo`), o `null` senza cifre.
     *
     * @return array<string, mixed>|null
     */
    public static function posizione(Request $request, int $condominioId): ?array
    {
        $palazzo = collect(TelaioDelPortale::palazzi($request))->firstWhere('id', $condominioId);
        $lettura = self::lettura($request, $condominioId);
        if ($palazzo === null || ! $palazzo['disponibile'] || $lettura === null) {
            return null;
        }
        $esercizio = $lettura['esercizio'];
        $delLAnno = array_values(array_filter($lettura['versamenti'], fn (array $v) => $esercizio === null
            || ($v['giorno'] >= $esercizio->data_inizio?->format('Y-m-d') && ($esercizio->data_fine === null || $v['giorno'] <= $esercizio->data_fine->format('Y-m-d')))));
        $ricevute = self::ricevuteEmesse(array_map(fn (array $v) => $v['incasso_id'], $delLAnno), (int) $lettura['anagrafica']->id);
        $avvisi = self::avvisiEmessi(array_map(fn (array $v) => $v['incasso_id'], array_filter($delLAnno, fn (array $v) => $v['compensazione'] || $v['dal_credito'] > 0)),
            (int) $lettura['anagrafica']->id);
        $versamenti = array_map(fn (array $v) => [
            'id' => 'v-' . $v['incasso_id'],
            'giorno' => $v['giorno'],
            'importo' => $v['importo'],
            'descrizione' => self::descrizioneDelVersamento($v, $lettura),
            'ricevuta_url' => ! $v['compensazione'] && isset($ricevute[$v['incasso_id']]) && Route::has('user.ricevute.show') ? route('user.ricevute.show', ['incasso' => $v['incasso_id']]) : null,
            // La compensazione (Coda 1147): non è denaro nuovo, e la pagina la mostra come tale; il suo avviso in PDF, se lo studio l'ha emesso.
            'tipo' => $v['compensazione'] ? 'compensazione' : 'versamento',
            'dal_credito' => (int) $v['dal_credito'],
            'avviso_url' => isset($avvisi[$v['incasso_id']]) && Route::has('user.avvisi-compensazione.show')
                ? route('user.avvisi-compensazione.show', ['incasso' => $v['incasso_id']]) : null,
        ], $delLAnno);

        // «Versato nel …»: il denaro, non le compensazioni (Coda 1147).
        $versatoAnno = array_sum(array_map(fn (array $v) => $v['tipo'] === 'compensazione' ? 0 : $v['importo'], $versamenti));

        $bonifici = self::bonifici($lettura);
        $segnalazioni = (bool) ($lettura['segnalazioni'] ?? true);
        // Con «I condòmini possono segnalare i bonifici» spento (decisione 1615) nessuna riga di «Tutte le rate» ha «Ho fatto il bonifico»; le cifre restano.
        $righe = $segnalazioni ? $lettura['righe'] : array_map(fn (array $r) => ['segnalabile' => false] + $r, $lettura['righe']);

        return [
            'palazzo' => $palazzo,
            'come_pagare' => self::comePagare($lettura, $bonifici),
            'unita' => self::unita($righe),
            'versamenti' => $versamenti,
            'mesi' => self::mesi(self::soloDenaro($lettura['versamenti']), $lettura['riepilogo']['alla']),
            'versato_anno' => $versatoAnno,
            'anno' => (string) ($lettura['anno'] ?? substr($lettura['riepilogo']['alla'], 0, 4)),
            'estratto_conto_url' => $esercizio !== null && Route::has('user.estratto-conto') ? route('user.estratto-conto', ['condominio' => $condominioId]) : null,
            // «Le scadenze dell'anno» (decisioni 1521 e 1525 (3)): la stessa linea del tempo della Casa, al posto del grafico «Le rate dell'anno».
            'rate_grafico' => self::rateDelGrafico($lettura),
            'da_pagare_adesso' => self::daPagareAdesso($lettura, $bonifici),
            'differenza_versato' => self::differenzaDelVersato($lettura, self::soloDenaro($delLAnno), $versatoAnno),
            // La cifra unica (1.13.0-beta.6, Coda 1054): il bonifico del palazzo e uno per ogni gestione che si paga a parte, per la finestra «Ho fatto il
            // bonifico»; e la finestra da aprire subito, se la pagina arriva da «Ho fatto il bonifico» della Casa ({@see self::apriBonifico()}).
            'bonifici' => $bonifici,
            'apri_bonifico' => $segnalazioni ? self::apriBonifico(request(), $bonifici) : null,
            // Le due scelte dello studio (decisioni 1614 e 1615), per i pulsanti e le frasi del credito; e, con il credito spento, il credito di ogni
            // gestione da mostrare a parte: «Il tuo credito: € 150,00 sulla gestione «Ordinaria 2026». Come usarlo lo decide lo studio.»
            'usa_credito' => (bool) ($lettura['usa_credito'] ?? true),
            'segnalazioni' => $segnalazioni,
            'crediti_a_parte' => self::creditiAParte($lettura),
        ];
    }

    /**
     * Il credito della persona nel palazzo, gestione per gestione, quando lo studio non lo lascia usare dal portale (decisione 1614): la cifra resta intera
     * e il credito si dice a parte, con il nome della gestione. Vuoto con il credito acceso, o senza credito. Il caso: Anna Bianchi, € 150,00 di credito
     * sull'ordinaria e la rata 1 da € 100,00: «Da versare € 100,00», e sotto «Il tuo credito: € 150,00 sulla gestione «Ordinaria 2026»».
     *
     * @return list<array{gestione: string|null, importo: int}>
     */
    private static function creditiAParte(array $lettura): array
    {
        if ($lettura['usa_credito'] ?? true) {
            return [];
        }
        $esito = [];
        foreach ($lettura['credito_per_gestione'] ?? [] as $g => $c) {
            if ((int) $c > 0) {
                $esito[] = ['gestione' => $lettura['nomi_gestioni'][(int) $g] ?? null, 'importo' => (int) $c];
            }
        }

        return $esito;
    }

    /**
     * La finestra «Ho fatto il bonifico» da aprire all'arrivo (`?bonifico=` di `user.posizione`): `palazzo` apre il bonifico del palazzo con le
     * rate di serie spuntate; `gestione-<id>` quello della gestione a parte; l'id di un promemoria apre il bonifico della sua rata con quella sola
     * spuntata (dalla finestra di una rata della Casa o dell'agenda). Un valore che non è uno di questi, o una rata che non si segnala, non apre niente.
     *
     * @param  list<array<string, mixed>>  $bonifici
     * @return array{chiave: string, promemoria: int|null}|null
     */
    private static function apriBonifico(Request $request, array $bonifici): ?array
    {
        $valore = trim((string) $request->query('bonifico', ''));
        if ($valore === '') {
            return null;
        }
        // Solo la parola, non «1»: un numero è l'id di un promemoria.
        if ($valore === 'palazzo') {
            return $bonifici !== [] ? ['chiave' => (string) $bonifici[0]['chiave'], 'promemoria' => null] : null;
        }
        foreach ($bonifici as $b) {
            if ($b['chiave'] === $valore) {
                return ['chiave' => (string) $b['chiave'], 'promemoria' => null];
            }
            if (ctype_digit($valore)) {
                foreach ($b['rate'] as $r) {
                    if ($r['chiave'] === (int) $valore && $r['segnalabile']) {
                        return ['chiave' => (string) $b['chiave'], 'promemoria' => (int) $valore];
                    }
                }
            }
        }

        return null;
    }

    /**
     * «Da pagare adesso» di «La mia posizione» (tappa 14, scelta D10): le rate di «Da fare per te», cioè le scadute non pagate e la prossima non
     * ancora scaduta ({@see self::rateDaPagareAdesso()}), anche quando il credito copre lo scaduto (decisione 1525 (2): qui restano, con la frase del
     * credito), e anche le scadute col bonifico in verifica. Per ognuna il nome della causale («Rata A3»), le unità che hanno ancora qualcosa da pagare, il piano, la scadenza, i giorni di
     * ritardo, quanto resta e il promemoria per «Ho fatto il bonifico». Le somme del badge («3 scadute · € 1,09») e del piede («In tutto») le fa il
     * server; `copre` dice se il credito copre tutte le rate dell'elenco (`tutto`), una parte (`parte`) o se nessun credito ne copre (`null`).
     * Quando le copre tutte nessuna rata chiede «Ho fatto il bonifico» (`segnalabile` falso, decisione 1536): il piede dice che lo studio le compensa, e
     * tre pulsanti neri gli davano torto. La rata si apre ancora con «Dettaglio». Con il credito che ne copre una parte i pulsanti restano.
     *
     * **Per gestione** (decisione 1554 (4)): il credito di una gestione copre solo le rate di quella gestione, come nello studio. `copre` è `tutto` solo se
     * ogni rata è coperta dal credito della sua gestione ({@see self::coperteDalCredito()}), `parte` se il credito di qualche gestione dell'elenco c'è; le rate
     * coperte non sono segnalabili, le altre sì. `credito` è il credito delle gestioni dell'elenco, la cifra della frase del piede; `gestione` il nome
     * della gestione di quel credito quando è una sola e la persona ne ha più d'una nel palazzo, perché la frase la nomini. Il caso: Anna Rossi ha € 500,00
     * di credito sull'ordinaria e € 300,00 scaduti sui lavori: le tre rate dei lavori chiedono «Ho fatto il bonifico», `copre` è `null`. Con una gestione
     * sola le cifre sono quelle di prima.
     *
     * **La cifra unica** (1.13.0-beta.6, Coda 1054, decisione 1611): l'elenco è quello della finestra (le scadute e **tutte** le rate del prossimo giorno
     * di scadenza con qualcosa da versare, delle gestioni non a parte), e ogni rata ha `dal_credito_ora`, `da_versare`, lo spaccato per unità, `di_serie`
     * e la chiave del promemoria; in testa la cifra di serie del bonifico del palazzo (`cifra`), il giorno (`entro`), quante rate, il credito che la
     * cifra usa e le segnalazioni in verifica. Mario Rossi il 20/01/2027: rata 1 (€ 120,00) e R3 (€ 80,00) entro il 31/01, cifra € 200,00.
     *
     * @return array{rate: list<array<string, mixed>>, scadute: int, scaduto: int, totale: int, copre: string|null, credito: int, gestione: string|null,
     *     cifra: int, entro: string|null, numero_rate: int, dal_credito_ora: int, in_verifica: list<array{importo: int, giorno: string|null, numero_rate: int, credito: bool, dal_credito: int, rate: list<string>}>}
     */
    public static function daPagareAdesso(array $lettura, ?array $bonifici = null): array
    {
        $oggi = $lettura['riepilogo']['alla'];
        // Le cifre della cifra unica (Coda 1054) dal bonifico del palazzo: le gestioni a parte non sono qui, hanno il loro bonifico.
        $bonifici ??= self::bonifici($lettura);
        $delBonifico = collect($bonifici[0]['rate'] ?? [])->keyBy('rata_id');
        $rate = [];
        foreach (self::rateDaPagareAdesso($lettura, true) as $r) {
            $righe = array_values(array_filter($lettura['righe'], fn (array $x) => $x['_rata_id'] === $r['rata_id'] && $x['residuo'] > 0));
            $unita = array_values(array_unique(array_filter(array_map(fn (array $x) => $x['_immobile'] !== null ? TelaioDelPortale::nomeUnita($x['_immobile']) : null, $righe))));
            $giorni = array_values(array_filter(array_map(fn (array $x) => $x['giorni_ritardo'], $righe), fn ($g) => $g !== null));
            $b = $delBonifico->get($r['rata_id']);
            $rate[] = [
                'id' => 'rata-' . $r['rata_id'],
                'titolo' => self::nomeDellaRata($r, $lettura['info_piani']),
                'unita' => $unita === [] ? null : TelaioDelPortale::unisci($unita),
                'gestione' => (string) ($lettura['info_piani'][$r['piano_id']]['nome'] ?? ''),
                'scadenza' => $r['scadenza'],
                'scaduta' => $r['_scaduta'],
                // I giorni della lettura comune, come la casella «Resta da pagare»; senza, dalla scadenza a oggi.
                'giorni_ritardo' => ! $r['_scaduta'] ? null : ($giorni !== [] ? max($giorni) : (int) Carbon::parse($r['scadenza'])->diffInDays(Carbon::parse($oggi))),
                'residuo' => $r['residuo'],
                // La parte che il credito di prima ha già pagato (decisione 1537 (2)): «€ 66,00» e sotto «€ 17,00 già scalati dal tuo credito».
                'dal_credito' => (int) ($r['dal_credito'] ?? 0),
                // La cifra unica (decisione 1611 (2)): la parte che il credito della gestione paga adesso, e quanto resta da versare con il bonifico.
                'dal_credito_ora' => (int) ($r['dal_credito_ora'] ?? 0),
                // La parte già segnalata con un bonifico ancora in verifica (Coda 1219): non si chiede di nuovo.
                'gia_segnalato' => (int) ($r['gia_segnalato'] ?? 0),
                'da_versare' => (int) ($r['da_versare'] ?? $r['residuo']),
                // Le unità con la loro cifra: «Int. 8 € 100,00 · Box 12 € 20,00».
                'spaccato' => $b['unita'] ?? [],
                // Entra nella cifra di serie: né in verifica né coperta dal credito.
                'di_serie' => (bool) ($b['di_serie'] ?? false),
                // Il credito della sua gestione la copre tutta (decisione 1536): la riga dice «Coperta dal tuo credito», senza cifra da versare.
                'coperta' => (bool) ($b['coperta'] ?? false),
                'chiave' => $b['chiave'] ?? null,
                'motivo' => $b['motivo'] ?? null,
                'segnalazione' => $r['segnalazione'],
                'richiesta_del_credito' => (bool) ($r['richiesta_del_credito'] ?? false),
                'promemoria' => $r['promemoria'],
                'segnalabile' => $r['segnalabile'],
            ];
        }
        $scadute = array_values(array_filter($rate, fn (array $r) => $r['scaduta']));
        $totale = array_sum(array_column($rate, 'residuo'));

        // Il credito per gestione (decisione 1554 (4)): quello delle gestioni che hanno rate nell'elenco, e quali sono coperte per intero.
        $creditoPerGestione = $lettura['credito_per_gestione'] ?? [];
        $coperte = $lettura['coperte'] ?? [];
        $gestioniDellElenco = array_values(array_unique(array_map(fn (array $r) => (int) $r['gestione_id'], self::rateDaPagareAdesso($lettura, true))));
        $conCredito = array_values(array_filter($gestioniDellElenco, fn (int $g) => (int) ($creditoPerGestione[$g] ?? 0) > 0));
        $credito = (int) array_sum(array_map(fn (int $g) => (int) $creditoPerGestione[$g], $conCredito));
        $tutteCoperte = $rate !== [] && ! in_array(false, array_map(fn (array $r) => isset($coperte[(int) substr((string) $r['id'], strlen('rata-'))]), $rate), true);
        // Con il credito spento (decisione 1614) la frase del credito non c'è: il credito si dice a parte (`crediti_a_parte`).
        $copre = $totale === 0 || $credito <= 0 || ! ($lettura['usa_credito'] ?? true) ? null : ($tutteCoperte ? 'tutto' : 'parte');
        // La gestione si nomina quando il credito della frase è di una gestione sola e nel palazzo ce n'è più d'una, con rate dell'elenco o con un credito:
        // «Il tuo credito di € 200,00 sulla gestione «Ordinaria 2026» ne copre una parte…». Con una gestione sola la frase resta quella di prima.
        $gestioniInGioco = array_unique([...$gestioniDellElenco, ...array_keys(array_filter($creditoPerGestione, fn ($c) => (int) $c > 0))]);
        $gestione = $copre !== null && count($conCredito) === 1 && count($gestioniInGioco) > 1
            ? ($lettura['nomi_gestioni'][$conCredito[0]] ?? null) : null;
        $rate = array_map(fn (array $r) => isset($coperte[(int) substr((string) $r['id'], strlen('rata-'))]) ? ['segnalabile' => false] + $r : $r, $rate);
        $palazzo = $bonifici[0] ?? null;

        return [
            'rate' => $rate,
            'scadute' => count($scadute),
            'scaduto' => array_sum(array_column($scadute, 'residuo')),
            'totale' => $totale,
            'copre' => $copre,
            'credito' => $copre === null ? 0 : $credito,
            'gestione' => $gestione,
            // La cifra unica (Coda 1054): la cifra di serie del bonifico del palazzo, già sommata, il prossimo giorno di scadenza e quante rate.
            'cifra' => (int) ($palazzo['cifra'] ?? 0),
            'entro' => $palazzo['entro'] ?? null,
            'numero_rate' => (int) ($palazzo['numero_rate'] ?? 0),
            // Quanto del credito delle gestioni toglie adesso dalla cifra: «€ 50,00 dal tuo credito».
            'dal_credito_ora' => (int) array_sum(array_map(fn (array $r) => $r['di_serie'] ? $r['dal_credito_ora'] : 0, $rate)),
            'in_verifica' => $palazzo['in_verifica'] ?? [],
            // Le sigle delle rate che il credito paga tutte (decisione 1614): «Non devi versare niente: il tuo credito paga la rata 1.».
            'paga_il_credito' => $palazzo['paga_il_credito'] ?? [],
        ];
    }

    /**
     * La riga sotto «Totale» di «Tutte le rate» (tappa 14, scelta D9): il versato dell'anno della casella e il versato sulle rate della pagina sono due
     * cifre vere e diverse quando una parte dei versamenti dell'anno è andata su rate che la pagina non ha (i piani in bozza, decisione 1509), o quando
     * le rate contano versamenti di altri anni. `null` quando coincidono. `verso` è `anno` quando l'anno ha versato più di quanto dicono le rate, `rate`
     * quando le rate dicono di più. `rate_non_emesse` è il numero delle rate dei piani in bozza su cui è andata tutta la differenza, 0 altrimenti
     * (Cecilia: € 406,74 nel 2026, € 395,94 sulle rate, € 10,80 su una rata non ancora emessa).
     *
     * @param  list<array<string, mixed>>  $versamenti  i versamenti dell'anno, dal libro
     * @return array{differenza: int, verso: string, rate_non_emesse: int}|null
     */
    private static function differenzaDelVersato(array $lettura, array $versamenti, int $versatoAnno): ?array
    {
        $versatoRate = array_sum(array_map(fn (array $r) => (int) $r['versato'], $lettura['righe']));
        if ($versatoRate === $versatoAnno) {
            return null;
        }
        $inBozza = [];
        foreach ($versamenti as $v) {
            foreach (array_intersect_key($v['rate'], $lettura['rate_in_bozza'] ?? []) as $rataId => $importo) {
                $inBozza[$rataId] = ($inBozza[$rataId] ?? 0) + (int) $importo;
            }
        }
        $tuttaSulleBozze = $inBozza !== [] && $versatoAnno - $versatoRate === array_sum($inBozza);

        return [
            'differenza' => abs($versatoAnno - $versatoRate),
            'verso' => $versatoAnno > $versatoRate ? 'anno' : 'rate',
            'rate_non_emesse' => $tuttaSulleBozze ? count($inBozza) : 0,
        ];
    }

    /**
     * Per l'agenda del portale (decisione 1538): il nome di ogni rata come qui e nella causale, con il suo piano («Rata A3 · addebiti individuali –
     * gestione ordinaria 2026-2027»), e le rate emesse che il credito della loro gestione copre per intero (decisioni 1536, 1554 (4) e 1556,
     * {@see self::coperteDalCredito()}). Il caso: Cecilia Angeli ha tre rate scadute del piano degli addebiti individuali, che l'agenda chiamava «Rata 3 ·
     * gestione ordinaria», come la rata 3 di marzo da € 218,95; tutte e tre coperte dal suo credito di € 359,28. Anna Rossi, con il credito sull'ordinaria
     * e lo scaduto sui lavori, non ha rate dei lavori coperte.
     *
     * `di_prima` (decisione 1537 (2)): per ogni rata con una parte già pagata dal credito degli anni prima, quella parte e il dovuto che resta, perché
     * l'agenda e la Casa scrivano «coperta dal tuo credito» (dovuto a zero) o «€ 17,00 già scalati dal tuo credito». Rossi, € 100,00 di credito e rate
     * da € 83,00: la rata 1 [8300, 0], la rata 2 [1700, 6600].
     *
     * `in_viaggio` (Coda 1219): le rate che un bonifico già segnalato copre anche se il loro promemoria non lo dice, con il giorno della segnalazione.
     *
     * @return array{nomi: array<int, string>, coperte: list<int>, di_prima: array<int, array{dal_credito: int, dovuto: int}>, paga_il_credito: list<int>, in_viaggio: array<int, string>, liberate: array<int, ?string>, gia_segnalate: array<int, int>}
     */
    public static function perLAgenda(array $lettura): array
    {
        $nomi = [];
        $diPrima = [];
        foreach ($lettura['insieme'] as $r) {
            $piano = (string) ($lettura['info_piani'][$r['piano_id']]['nome'] ?? '');
            $nome = self::nomeDellaRata($r, $lettura['info_piani']);
            $nomi[(int) $r['rata_id']] = $piano === '' ? $nome : $nome . ' · ' . mb_strtolower(mb_substr($piano, 0, 1)) . mb_substr($piano, 1);
            if ((int) ($r['dal_credito'] ?? 0) > 0) {
                $diPrima[(int) $r['rata_id']] = ['dal_credito' => (int) $r['dal_credito'], 'dovuto' => (int) $r['dovuto']];
            }
        }
        // Rilievo V3: le rate che il credito paga tutte adesso, per «Chiedi allo studio di usare il credito» nell'agenda e nella finestra della rata.
        $pagaIlCredito = array_values(array_map(fn (array $r) => (int) $r['rata_id'], array_filter($lettura['insieme'], fn (array $r) => (bool) ($r['paga_il_credito'] ?? false))));

        // Coda 1219: le rate che un bonifico segnalato e non ancora registrato paga tutte, con il giorno della segnalazione.
        $inViaggio = [];
        foreach ($lettura['insieme'] as $r) {
            if ($r['in_viaggio'] ?? false) {
                $inViaggio[(int) $r['rata_id']] = (string) $r['segnalata_il'];
            }
        }
        // Coda 1244: le rate segnalate tornate da versare, con la frase di dove è andato il versamento.
        $liberate = [];
        foreach ($lettura['insieme'] as $r) {
            if ($r['e_liberata'] ?? false) {
                $liberate[(int) $r['rata_id']] = $r['frase_del_versamento'];
            }
        }

        // La parte di ogni rata già in un bonifico segnalato, se la rata si paga per il resto.
        $giaSegnalate = array_filter(array_map('intval', array_column($lettura['insieme'], 'gia_segnalato', 'rata_id')));

        return ['nomi' => $nomi, 'coperte' => array_map('intval', array_keys($lettura['coperte'] ?? [])), 'di_prima' => $diPrima, 'paga_il_credito' => $pagaIlCredito,
            'in_viaggio' => $inViaggio, 'liberate' => $liberate, 'gia_segnalate' => $giaSegnalate];
    }

    /** Il nome della rata come nella causale e in «Da fare per te»: «Rata 3» del piano principale, «Rata A3» di un altro, la situazione a inizio gestione. */
    private static function nomeDellaRata(array $r, array $info): string
    {
        if ($r['numero'] === 0) {
            return self::TITOLO_INIZIO;
        }

        return 'Rata ' . (($info[$r['piano_id']]['principale'] ?? false) ? $r['numero'] : $r['sigla']);
    }

    /**
     * La linea del tempo della Casa (decisione 1508, che supera la 1501): un punto per giorno di scadenza, con tutto ciò che scade quel giorno per la
     * persona nel palazzo, tutte le gestioni e tutti i piani; il pregresso resta fuori. `importo` e `versato` sono somme; `stato` è «pagata» solo se tutte
     * le rate del giorno sono pagate, altrimenti lo stato della rata più grave del giorno (decisione 1555 (2), che cambia la «meno pagata» della 1508):
     * scaduta, poi pagata in parte, poi da pagare, poi non ancora richiesta ({@see self::GRAVITA}). Il caso: il 05/05 Anna ha la rata 1 scaduta con
     * € 90,00 versati su € 100,00 e la rata S1 dei lavori non ancora richiesta; il punto era grigio (la meno pagata era la S1) e la scaduta non si
     * vedeva; ora è rosso. `pagata_il` è il giorno dell'ultimo versamento che ha chiuso l'ultima rata del giorno (1502). `giorno` è la scadenza
     * intera, `parti` le rate di quel giorno, per il cassetto che si apre sul punto (decisione 1533 (5)): il punto del 05/01 di Cecilia è grigio
     * perché la S1 non è ancora richiesta, anche se la rata 1 è pagata, e il cassetto le mostra tutte e due.
     *
     * Un giorno con qualcosa da pagare conta solo le rate già richieste (decisione 1672): il 05/01 di Cecilia scadono la P2 delle pulizie (€ 60,00,
     * richiesta) e la rata 3 dell'ordinaria (€ 120,00, non ancora emessa); il punto ambra diceva € 180,00, e con le due scadute da € 120,00 faceva
     * € 420,00 contro i € 300,00 da versare. Ora dice € 60,00; la rata 3 resta nel cassetto, fuori dal totale. Il giorno grigio (niente da pagare, una
     * rata non ancora richiesta) conta tutto, come prima.
     *
     * @return list<array<string, mixed>>
     */
    public static function rateDelGrafico(array $lettura): array
    {
        $oggi = $lettura['riepilogo']['alla'];
        $perGiorno = [];
        foreach ($lettura['insieme'] as $r) {
            if ($r['pregresso'] || $r['scadenza'] === null) {
                continue;
            }
            $perGiorno[$r['scadenza']][] = $r;
        }
        ksort($perGiorno);
        $punti = [];
        foreach ($perGiorno as $giorno => $tutteLeRate) {
            // Una gestione «che si paga a parte» (decisione 1611 (3)) esce dalla somma del giorno: il 31/01 di Mario Rossi dice € 200,00, la cifra del
            // bonifico del palazzo, anche se quel giorno scade una rata dei lavori a parte. Le sue rate restano nel cassetto del punto, segnate `a_parte`;
            // un giorno con le sole rate a parte ha il suo punto, segnato `a_parte`.
            $nostre = array_values(array_filter($tutteLeRate, fn (array $r) => ! ($r['a_parte'] ?? false)));
            $soloAParte = $nostre === [];
            $rate = $soloAParte ? $tutteLeRate : $nostre;
            $tutte = ! in_array(false, array_map(fn (array $r) => in_array($r['stato'], ['pagata', 'credito'], true), $rate), true);
            $meno = $rate[0];
            foreach ($rate as $r) {
                if ((self::GRAVITA[$r['stato']] ?? 0) > (self::GRAVITA[$meno['stato']] ?? 0)) {
                    $meno = $r;
                }
            }
            $chiusa = array_filter(array_map(fn (array $r) => $r['pagata_il'], $rate));
            // Le rate non ancora richieste fuori dalla somma, se quel giorno c'è qualcosa da pagare (decisione 1672; `fuoriDalTotale()` nel cassetto).
            $contate = ! $tutte && $meno['stato'] !== 'non_emessa' ? array_filter($rate, fn (array $r) => $r['stato'] !== 'non_emessa') : $rate;
            $punti[] = [
                'etichetta' => substr($giorno, 8, 2) . '/' . substr($giorno, 5, 2),
                'importo' => array_sum(array_column($contate, 'dovuto')),
                'stato' => $tutte ? 'pagata' : $meno['stato'],
                'versato' => array_sum(array_column($contate, 'versato')),
                'pagata_il' => $tutte && $chiusa !== [] ? max($chiusa) : null,
                // Coda 1147: tutte le rate del giorno pagate, e l'ultima chiusa col credito, senza denaro: «pagata col credito il 20/12».
                'pagata_col_credito' => $tutte && $chiusa !== [] && collect($rate)->filter(fn (array $r) => $r['pagata_il'] === max($chiusa))
                    ->every(fn (array $r) => $r['pagata_col_credito'] ?? false),
                'passata' => $giorno < $oggi,
                'giorno' => $giorno,
                'a_parte' => $soloAParte,
                'parti' => array_map(fn (array $r) => self::parteDelPunto($r, $lettura), $tutteLeRate),
            ];
        }

        return $punti;
    }

    /**
     * Una rata nel cassetto del punto (decisione 1533 (5)): il nome come nella causale («Rata 1», «Rata S1»), l'unità solo se la rata è di una
     * unità sola («Interno 1A»: gli addebiti individuali), il piano, le cifre, lo stato, il giorno del pagamento e, se è scaduta, da quanti giorni.
     *
     * @return array<string, mixed>
     */
    private static function parteDelPunto(array $r, array $lettura): array
    {
        $righe = array_values(array_filter($lettura['righe'], fn (array $x) => $x['_rata_id'] === $r['rata_id']));
        $unita = array_values(array_unique(array_filter(array_map(fn (array $x) => $x['_immobile'] !== null ? TelaioDelPortale::nomeUnita($x['_immobile']) : null, $righe))));
        $giorni = array_values(array_filter(array_map(fn (array $x) => $x['giorni_ritardo'], $righe), fn ($g) => $g !== null));

        return [
            'id' => 'rata-' . $r['rata_id'],
            'titolo' => self::nomeDellaRata($r, $lettura['info_piani']),
            'unita' => count($unita) === 1 ? $unita[0] : null,
            'piano' => (string) ($lettura['info_piani'][$r['piano_id']]['nome'] ?? ''),
            'importo' => $r['dovuto'],
            'versato' => $r['versato'],
            'residuo' => $r['residuo'],
            // La parte già pagata dal credito di prima (decisione 1537 (2)): con l'importo a zero il cassetto dice «coperta dal tuo credito».
            'dal_credito' => (int) ($r['dal_credito'] ?? 0),
            'stato' => $r['stato'],
            'pagata_il' => $r['pagata_il'],
            // Coda 1147: la rata è stata chiusa dal credito, senza denaro, il giorno di `pagata_il`.
            'pagata_col_credito' => (bool) ($r['pagata_col_credito'] ?? false),
            'giorni_ritardo' => $r['stato'] !== 'scaduta' ? null
                : ($giorni !== [] ? max($giorni) : (int) Carbon::parse($r['scadenza'])->diffInDays(Carbon::parse($lettura['riepilogo']['alla']))),
            // La gestione si paga a parte (decisione 1611 (3)): la rata non è nella somma del punto.
            'a_parte' => (bool) ($r['a_parte'] ?? false),
        ];
    }

    /** L'ultimo versamento della persona nel palazzo (`UltimoVersamento`), o `null`; una compensazione non lo è (Coda 1147). @return array{giorno: string, importo: int}|null */
    public static function ultimoVersamento(array $lettura): ?array
    {
        $v = self::soloDenaro($lettura['versamenti'])[0] ?? null;

        return $v === null ? null : ['giorno' => $v['giorno'], 'importo' => $v['importo']];
    }

    /**
     * Le rate da pagare adesso, «insieme» per rata, con la regola della cifra unica (1.13.0-beta.6, decisione 1611 (1)): le rate emesse con un resto
     * già scadute, più **tutte** le rate del prossimo giorno di scadenza non ancora passato ({@see self::finestra()}), delle gestioni che non si pagano
     * a parte (le gestioni a parte hanno il loro bonifico, {@see self::bonifici()}). Prima la «prossima» era una rata sola: con l'ordinaria e il
     * riscaldamento che scadono tutte e due il 31/01 il riscaldamento restava fuori, e Mario Rossi segnalava due volte lo stesso bonifico.
     *
     * Le rate già segnalate e in verifica ci sono con `$conInVerifica` («Da pagare adesso» le mostra con la loro segnalazione: per lo studio non sono
     * ancora pagate), altrimenti no (non c'è niente da fare). Quella rifiutata dallo studio c'è, «da rivedere».
     *
     * @return list<array<string, mixed>>
     */
    public static function rateDaPagareAdesso(array $lettura, bool $conInVerifica = false): array
    {
        $candidate = array_values(array_filter($lettura['insieme'], fn (array $r) => $r['emessa'] && (int) $r['residuo'] > 0 && ! ($r['a_parte'] ?? false)));

        return array_values(array_filter(self::finestra($candidate, $lettura['riepilogo']['alla'])['rate'],
            fn (array $r) => $conInVerifica || $r['segnalazione'] !== 'in_verifica'));
    }

    /**
     * La finestra della cifra (decisione 1611 (1)): fra le rate date (emesse con un resto), le scadute e tutte quelle del prossimo giorno di scadenza
     * da oggi in poi. Il prossimo giorno si legge sulle rate da pagare e su quelle in verifica, non su quelle che il credito della loro gestione copre
     * per intero (decisione 1536: non c'è niente da fare). Mario Rossi il 20/01: la rata 1 e la R3 scadono il 31/01, la F2 il 15/02; la finestra è il
     * 31/01, con le prime due. Dopo la segnalazione, finché lo studio non registra, la finestra resta il 31/01 e la cifra è € 0,00. Una rata senza
     * scadenza non è mai nella finestra: si può aggiungere.
     *
     * @param  list<array<string, mixed>>  $candidate
     * @return array{entro: string|null, rate: list<array<string, mixed>>} le rate con `_scaduta`
     */
    private static function finestra(array $candidate, string $oggi): array
    {
        $giorni = array_values(array_filter(array_map(fn (array $r) => $r['scadenza'] !== null && $r['scadenza'] >= $oggi && ! ($r['coperta'] ?? false)
            ? $r['scadenza'] : null, $candidate)));
        $entro = $giorni === [] ? null : min($giorni);
        $rate = [];
        foreach ($candidate as $r) {
            $scaduta = $r['scadenza'] !== null && $r['scadenza'] < $oggi;
            if ($scaduta || ($entro !== null && $r['scadenza'] === $entro)) {
                $rate[] = $r + ['_scaduta' => $scaduta];
            }
        }

        return ['entro' => $entro, 'rate' => $rate];
    }

    /**
     * I bonifici della persona nel palazzo (1.13.0-beta.6, Coda 1054, decisioni 1316, 1318, 1537 e 1611; contratto `Bonifico` di `types/portale.ts`):
     * prima quello del palazzo, con le rate di tutte le gestioni che non si pagano a parte e il conto per i bonifici del palazzo; poi uno per ogni
     * gestione a parte con qualcosa da pagare, con le sue sole rate e il suo conto (quello scelto dallo studio, o il conto del palazzo se non ne ha uno).
     * La finestra «Ho fatto il bonifico» si apre su uno di questi, e la segnalazione del server ({@see \App\Http\Controllers\Portale\BonificoDelPortaleController})
     * rifà le stesse cifre con la stessa funzione.
     *
     * Le rate sono tutte quelle emesse con un resto: quelle della finestra ({@see self::finestra()}) sono `nella_finestra`, e `di_serie` quelle che
     * entrano nella cifra di serie (né in verifica né coperte dal credito, decisione 1536); le altre segnalabili si possono aggiungere. La cifra di
     * serie è la somma di `da_versare` delle `di_serie`. Il caso: Mario Rossi il 20/01/2027, rata 1 dell'ordinaria (int. 8 € 100,00 e box 12
     * € 20,00) e rata R3 del riscaldamento (€ 80,00) entro il 31/01, F2 dei lavori (€ 250,00) entro il 15/02: € 200,00, 2 rate, entro il 31/01; la F2
     * si può aggiungere. Con i lavori a parte, un secondo bonifico da € 250,00 sul conto della BCC.
     *
     * @return list<array<string, mixed>>
     */
    public static function bonifici(array $lettura): array
    {
        $oggi = $lettura['riepilogo']['alla'];
        $aParte = $lettura['a_parte'] ?? [];
        $emesse = array_values(array_filter($lettura['insieme'], fn (array $r) => $r['emessa'] && (int) $r['residuo'] > 0));
        $gruppi = ['palazzo' => array_values(array_filter($emesse, fn (array $r) => ! ($r['a_parte'] ?? false)))];
        foreach (array_keys($aParte) as $g) {
            $sue = array_values(array_filter($emesse, fn (array $r) => (int) $r['gestione_id'] === (int) $g));
            if ($sue !== []) {
                $gruppi['gestione-' . $g] = $sue;
            }
        }
        $contoDelPalazzo = self::contoDelPalazzo((int) $lettura['condominio_id']);
        // Le segnalazioni in verifica di tutte le rate, e quelle già dette: una segnalazione si dice una volta sola, nel primo bonifico in cui compare.
        $segnalazioni = self::segnalazioniInVerifica($emesse, $lettura['info_piani']);
        $dette = [];
        $esito = [];
        foreach ($gruppi as $chiave => $candidate) {
            $gestioneId = $chiave === 'palazzo' ? null : (int) substr($chiave, strlen('gestione-'));
            $finestra = self::finestra($candidate, $oggi);
            $nellaFinestra = array_flip(array_map(fn (array $r) => (int) $r['rata_id'], $finestra['rate']));
            $rate = array_map(fn (array $r) => self::rataDelBonifico($r, $lettura, $oggi, isset($nellaFinestra[(int) $r['rata_id']])), $candidate);
            $diSerie = array_values(array_filter($rate, fn (array $r) => $r['di_serie']));
            $conto = $gestioneId !== null && ($aParte[$gestioneId]['conto'] ?? null) !== null ? $aParte[$gestioneId]['conto'] : $contoDelPalazzo;
            $esito[] = [
                'chiave' => $chiave,
                'a_parte' => $gestioneId !== null,
                'gestione' => $gestioneId !== null ? (string) ($aParte[$gestioneId]['nome'] ?? '') : null,
                'conto' => $conto === null ? null : self::datiDelConto($conto, (int) $lettura['condominio_id']),
                'entro' => $finestra['entro'],
                'cifra' => array_sum(array_column($diSerie, 'da_versare')),
                'numero_rate' => count($diSerie),
                // Il credito paga tutte le rate di serie (decisione 1614, rilievo U1): le loro sigle, per «Non devi versare niente: il tuo credito paga la
                // rata 1.»; vuoto se c'è qualcosa da versare. Con il credito spento la cifra resta intera, e qui non c'è mai niente.
                'paga_il_credito' => $diSerie !== [] && array_sum(array_column($diSerie, 'da_versare')) === 0
                    && ! collect($diSerie)->contains(fn (array $r) => (int) $r['dal_credito_ora'] <= 0) ? array_column($diSerie, 'sigla') : [],
                'causale' => self::causaleDelBonifico($lettura, $rate),
                'in_verifica' => [...self::segnalazioniDelBonifico($candidate, $segnalazioni, $dette),
                    ...self::segnalazioniSenzaRata($lettura['bonifici_senza_rata'] ?? [], $gestioneId, array_keys($gruppi))],
                'rate' => $rate,
            ];
        }

        return $esito;
    }

    /**
     * Una rata nella finestra «Ho fatto il bonifico» (`RataDelBonifico`): la chiave stabile è l'id del promemoria della rata (nullo senza la richiesta o
     * senza il promemoria: allora la rata non si segnala), il nome come nel portale («Rata 1 · Ordinaria 2027», «Rata A3 · Addebiti individuali»,
     * decisione 1503), le cifre, lo spaccato per unità, la segnalazione e il pezzo della causale.
     *
     * @return array<string, mixed>
     */
    private static function rataDelBonifico(array $r, array $lettura, string $oggi, bool $nellaFinestra): array
    {
        $righe = array_values(array_filter($lettura['righe'], fn (array $x) => $x['_rata_id'] === $r['rata_id'] && $x['residuo'] > 0));
        $nome = self::nomeDellaRata($r, $lettura['info_piani']);
        $gestione = (string) ($lettura['info_piani'][$r['piano_id']]['nome'] ?? '');
        $coperta = (bool) ($r['coperta'] ?? false);
        $inVerifica = $r['segnalazione'] === 'in_verifica';
        $segnalabile = (bool) $r['segnalabile'] && ! $coperta && ! $inVerifica && $r['evento_id'] !== null;
        $scaduta = $r['scadenza'] !== null && $r['scadenza'] < $oggi;
        $unita = [];
        foreach ($righe as $x) {
            if ($x['_immobile'] !== null) {
                $unita[] = ['nome' => TelaioDelPortale::nomeUnita($x['_immobile']), 'residuo' => (int) $x['residuo']];
            }
        }

        return [
            'chiave' => $r['evento_id'] !== null ? (int) $r['evento_id'] : null,
            'rata_id' => (int) $r['rata_id'],
            'titolo' => $gestione === '' ? $nome : $nome . ' · ' . $gestione,
            'nome' => $nome,
            'gestione' => $gestione,
            'gestione_id' => (int) $r['gestione_id'],
            'scadenza' => $r['scadenza'],
            'scaduta' => $scaduta,
            'giorni_ritardo' => $scaduta ? (int) Carbon::parse($r['scadenza'])->diffInDays(Carbon::parse($oggi)) : null,
            'residuo' => (int) $r['residuo'],
            'dal_credito' => (int) ($r['dal_credito'] ?? 0),
            'dal_credito_ora' => (int) ($r['dal_credito_ora'] ?? 0),
            // La parte già segnalata con un bonifico ancora in verifica (Coda 1219): «€ 255,61 già segnalati: da versare € 52,79».
            'gia_segnalato' => (int) ($r['gia_segnalato'] ?? 0),
            'da_versare' => (int) ($r['da_versare'] ?? $r['residuo']),
            'unita' => $unita,
            'interni' => self::interniDelleRighe($righe),
            'sigla' => self::siglaDellaCausale($r, $lettura['info_piani']),
            'nella_finestra' => $nellaFinestra,
            // Nella cifra di serie solo ciò che la finestra può segnalare (né coperta, né in verifica, con il suo promemoria): una rata nella finestra che
            // non si segnala resta in elenco, ma la cifra della Casa e quella della segnalazione sono la stessa. Con le segnalazioni spente (decisione 1615)
            // nessuna rata si segnala, e il promemoria non conta: la rata 1 da € 100,00 e la rata 2 da € 50,00 senza promemoria fanno € 150,00.
            'di_serie' => $nellaFinestra && (($lettura['segnalazioni'] ?? true) ? $segnalabile : ! $coperta && ! $inVerifica),
            'segnalabile' => $segnalabile,
            'coperta' => $coperta,
            'segnalazione' => $r['segnalazione'],
            'richiesta_del_credito' => (bool) ($r['richiesta_del_credito'] ?? false),
            'motivo' => $r['segnalazione'] === 'rifiutata' ? ($r['motivo'] ?? null) : null,
        ];
    }

    /**
     * Le segnalazioni ancora in verifica fra le rate date, una per segnalazione (le rate segnalate insieme hanno la stessa `segnalazione_id`), per chiave
     * e nell'ordine in cui compaiono: la cifra segnalata, il giorno e quante rate. «Il bonifico di € 200,00 del 20/01 è in verifica: lo studio lo
     * registra.» Una segnalazione di una rata sola fatta prima della cifra unica non ha la cifra: vale il resto della rata.
     *
     * La richiesta «Usa il credito» (rilievo V1 della tappa 5) non è un bonifico: `credito` vero e le sigle delle sue rate, per «Hai chiesto allo studio
     * di usare il credito per la rata 1: la registra lui.». Prima la pagina scriveva «Il bonifico di € 0,00 del 17/12 è in verifica».
     *
     * `dal_credito` è il credito chiesto insieme al bonifico: due rate da € 94,95 segnalate con € 64,95 di bonifico e € 30,00 di credito.
     *
     * @param  list<array<string, mixed>>  $candidate
     * @return array<string, array{importo: int, giorno: string|null, numero_rate: int, credito: bool, dal_credito: int, rate: list<string>}>
     */
    private static function segnalazioniInVerifica(array $candidate, array $info): array
    {
        $perSegnalazione = [];
        foreach ($candidate as $r) {
            $k = self::chiaveDellaSegnalazione($r);
            if ($k === null) {
                continue;
            }
            $perSegnalazione[$k] ??= ['importo' => $r['importo_segnalato'], 'giorno' => null, 'numero_rate' => 0, '_resti' => 0, 'credito' => true, 'dal_credito' => 0, 'rate' => []];
            $perSegnalazione[$k]['numero_rate']++;
            $perSegnalazione[$k]['_resti'] += (int) $r['residuo'];
            $perSegnalazione[$k]['dal_credito'] += (int) ($r['credito_richiesto'] ?? 0);
            // Del credito solo se lo sono tutte le sue rate: il segno lo scrive la richiesta per tutte.
            $perSegnalazione[$k]['credito'] = $perSegnalazione[$k]['credito'] && (bool) ($r['richiesta_del_credito'] ?? false);
            $perSegnalazione[$k]['rate'][] = self::siglaDellaCausale($r, $info);
            if ($r['segnalata_il'] !== null) {
                $giorno = DateHelper::istanteUtente(Carbon::parse((string) $r['segnalata_il']), 'Y-m-d');
                $perSegnalazione[$k]['giorno'] = $perSegnalazione[$k]['giorno'] === null ? $giorno : min($perSegnalazione[$k]['giorno'], $giorno);
            }
        }

        return array_map(fn (array $s) => ['importo' => $s['importo'] !== null ? (int) $s['importo'] : $s['_resti'], 'giorno' => $s['giorno'],
            'numero_rate' => $s['numero_rate'], 'credito' => $s['credito'], 'dal_credito' => $s['dal_credito'], 'rate' => $s['credito'] ? $s['rate'] : []], $perSegnalazione);
    }

    /**
     * Le segnalazioni in verifica che il bonifico dice: quelle delle sue rate non ancora dette da un bonifico prima (nell'ordine di {@see self::bonifici()}:
     * prima il palazzo), con la cifra intera e il numero di tutte le rate della segnalazione. Nei bonifici dopo la rata resta «in verifica» nella sua riga,
     * senza la frase. Il caso: Anna Rossi segnala € 200,00 per la rata 1 dell'ordinaria e la rata 1 dei lavori, poi lo studio segna i lavori «a parte». Il
     * bonifico del palazzo dice «Il bonifico di € 200,00 del 17/12 è in verifica», con 2 rate; quello dei lavori non lo ripete. Prima lo dicevano tutti e
     * due, e si leggevano € 400,00 in verifica.
     *
     * @param  list<array<string, mixed>>  $candidate
     * @param  array<string, array{importo: int, giorno: string|null, numero_rate: int, credito: bool, dal_credito: int, rate: list<string>}>  $segnalazioni
     * @param  array<string, true>  $dette
     * @return list<array{importo: int, giorno: string|null, numero_rate: int, credito: bool, dal_credito: int, rate: list<string>}>
     */
    private static function segnalazioniDelBonifico(array $candidate, array $segnalazioni, array &$dette): array
    {
        $esito = [];
        foreach ($candidate as $r) {
            $k = self::chiaveDellaSegnalazione($r);
            if ($k === null || isset($dette[$k]) || ! isset($segnalazioni[$k])) {
                continue;
            }
            $dette[$k] = true;
            $esito[] = $segnalazioni[$k];
        }

        return $esito;
    }

    /**
     * I bonifici segnalati che non hanno più una rata in verifica (Coda 1219), nel bonifico della loro gestione se si paga a parte, altrimenti in quello del
     * palazzo. Il caso: Conti segnala € 255,61 per la rata 3 del 2026, che «Approva il 2026» porta nel saldo; la rata 0 del 2027 è di € 308,40, e il bonifico
     * del palazzo dice ancora «Il bonifico di € 255,61 del 10/03 è in verifica».
     *
     * @param  list<array{importo: int, giorno: string, numero_rate: int, gestione: int}>  $senzaRata
     * @param  list<string>  $chiavi  i bonifici della pagina
     * @return list<array{importo: int, giorno: string|null, numero_rate: int, credito: bool, dal_credito: int, rate: list<string>}>
     */
    private static function segnalazioniSenzaRata(array $senzaRata, ?int $gestioneId, array $chiavi): array
    {
        $sue = array_filter($senzaRata, fn (array $b) => $gestioneId !== null ? $b['gestione'] === $gestioneId
            : ($b['gestione'] === 0 || ! in_array('gestione-' . $b['gestione'], $chiavi, true)));

        return array_values(array_map(fn (array $b) => ['importo' => $b['importo'], 'giorno' => $b['giorno'], 'numero_rate' => $b['numero_rate'], 'credito' => false,
            'dal_credito' => 0, 'rate' => []], $sue));
    }

    /** La chiave della segnalazione in verifica della rata: la `segnalazione_id`, o il promemoria per una segnalazione di prima; `null` fuori verifica. */
    private static function chiaveDellaSegnalazione(array $r): ?string
    {
        if ($r['segnalazione'] !== 'in_verifica') {
            return null;
        }

        return $r['segnalazione_id'] !== null ? 's' . $r['segnalazione_id'] : 'e' . ($r['evento_id'] ?? $r['rata_id']);
    }

    /**
     * Il pezzo della rata nella causale (decisione 1500): il numero per il piano principale («1»), la sigla per un altro piano («R3», «F2», «A3»), e
     * «situazione a inizio gestione» per la rata 0. Lo stesso nome di «I miei versamenti» ({@see self::descrizioneDelVersamento()}).
     */
    private static function siglaDellaCausale(array $r, array $info): string
    {
        if ((int) $r['numero'] === 0) {
            return 'situazione a inizio gestione';
        }

        return ($info[$r['piano_id']]['principale'] ?? false) ? (string) $r['numero'] : (string) $r['sigla'];
    }

    /**
     * Gli interni delle righe per la causale, nell'ordine delle unità: l'interno, o il nome dell'unità senza interno.
     *
     * @param  list<array<string, mixed>>  $righe
     * @return list<string>
     */
    private static function interniDelleRighe(array $righe): array
    {
        return collect($righe)->pluck('_immobile')->filter()->unique('id')->sortBy('id')
            ->map(fn (Immobile $i) => trim((string) $i->interno) !== '' ? trim((string) $i->interno) : TelaioDelPortale::nomeUnita($i))->unique()->values()->all();
    }

    /**
     * I pezzi della causale del bonifico e la causale di serie (`CausaleDelBonifico`): il nome della persona, tutti gli interni delle rate del bonifico
     * nel loro ordine, le sigle delle rate di serie, e la frase di serie ({@see self::causaleDelBonifico()}). La pagina la rifà quando la scelta cambia,
     * con la stessa regola e gli stessi pezzi: gli interni delle rate scelte (nell'ordine di `interni`) e le loro sigle (nell'ordine delle rate).
     *
     * @param  list<array<string, mixed>>  $rate
     * @return array{nome: string, interni: list<string>, sigle_di_serie: list<string>, testo: string|null}
     */
    private static function causaleDelBonifico(array $lettura, array $rate): array
    {
        $tutti = [];
        foreach ($rate as $r) {
            $tutti = [...$tutti, ...$r['interni']];
        }
        // Nell'ordine delle unità della persona nel palazzo, come la causale di prima.
        $ordine = self::interniDelleRighe($lettura['righe']);
        $interni = array_values(array_filter($ordine, fn (string $i) => in_array($i, $tutti, true)));
        $diSerie = array_values(array_filter($rate, fn (array $r) => $r['di_serie']));
        $interniDiSerie = array_values(array_filter($interni, fn (string $i) => in_array($i, array_merge([], ...array_column($diSerie, 'interni')), true)));
        $sigle = array_column($diSerie, 'sigla');
        $nome = (string) $lettura['anagrafica']->nome;

        return ['nome' => $nome, 'interni' => $interni, 'sigle_di_serie' => $sigle,
            'testo' => $sigle === [] ? null : self::testoDellaCausale($nome, $interniDiSerie, $sigle)];
    }

    /**
     * **La regola della causale** (decisioni 1500 e 1611; la pagina la rifà uguale in TypeScript per la scelta che cambia nella finestra): il nome
     * della persona, «int.» con gli interni delle rate scelte uniti all'italiana («int. 8 e 12»; senza interni il pezzo non c'è), e «rata 1» o
     * «rate 1 e R3» con le sigle delle rate scelte nel loro ordine («situazione a inizio gestione» per la rata 0), separati da una virgola e uno spazio:
     * «Mario Rossi, int. 8 e 12, rate 1 e R3». Al massimo {@see self::CAUSALE_MASSIMA} caratteri (il limite delle informazioni di un bonifico SEPA):
     * oltre, si tengono le prime sigle e le altre diventano «e altre N» («e un'altra» se è una sola): «Mario Rossi, int. 8, rate 1, 2, 3 e altre 9».
     * Se nemmeno la prima sigla ci sta, la frase si tronca a 140 caratteri.
     *
     * @param  list<string>  $interni
     * @param  list<string>  $sigle
     */
    public static function testoDellaCausale(string $nome, array $interni, array $sigle): string
    {
        $testa = trim($nome) . ($interni === [] ? '' : ', int. ' . TelaioDelPortale::unisci($interni)) . ', ';
        $n = count($sigle);
        $tutta = $testa . ($n === 1 ? 'rata ' : 'rate ') . TelaioDelPortale::unisci($sigle);
        if (mb_strlen($tutta) <= self::CAUSALE_MASSIMA || $n < 2) {
            return mb_substr($tutta, 0, self::CAUSALE_MASSIMA);
        }
        for ($k = $n - 1; $k >= 1; $k--) {
            $altre = $n - $k;
            $frase = $testa . 'rate ' . implode(', ', array_slice($sigle, 0, $k)) . ($altre === 1 ? ' e un\'altra' : ' e altre ' . $altre);
            if (mb_strlen($frase) <= self::CAUSALE_MASSIMA) {
                return $frase;
            }
        }

        return mb_substr($testa . 'rate ' . $sigle[0] . ' e altre ' . ($n - 1), 0, self::CAUSALE_MASSIMA);
    }

    /** Il conto per i bonifici del palazzo (decisione 1505), se è ancora il conto di una cassa del condominio e ha un IBAN; altrimenti `null`. */
    private static function contoDelPalazzo(int $condominioId): ?ContoCorrente
    {
        $scelto = ImpostazioniCondominio::query()->where('condominio_id', $condominioId)->value('portale_conto_corrente_id');
        $conto = $scelto === null ? null : self::contiDelCondominio($condominioId)->firstWhere('id', (int) $scelto);

        return $conto === null || trim((string) $conto->iban) === '' ? null : $conto;
    }

    /** @return array{intestatario: string, iban: string, banca: string|null}|null */
    private static function datiDelConto(ContoCorrente $conto, int $condominioId): ?array
    {
        if (trim((string) $conto->iban) === '') {
            return null;
        }

        return [
            'intestatario' => trim((string) $conto->intestatario) !== '' ? (string) $conto->intestatario : (string) Condominio::query()->whereKey($condominioId)->value('nome'),
            'iban' => self::iban($conto->iban),
            'banca' => trim((string) $conto->istituto) !== '' ? (string) $conto->istituto : null,
        ];
    }

    /** La chiave di una riga: la rata e l'unità. */
    private static function chiave(int $rataId, mixed $immobileId): string
    {
        return $rataId . '|' . (int) ($immobileId ?? 0);
    }

    /**
     * Quanto di una quota di una rata ordinaria il credito degli anni prima ha già pagato, in centesimi, mai sotto zero (decisione 1537 (2)): la parte
     * del credito di prima messa nella quota, non oltre la quota che resterebbe senza. Il credito di prima nella quota lo dicono i saldi di origine
     * (`dettagli_saldo[].quota_nella_rata` negativi, con le regole distinte dei debiti e dei crediti della PR 86) o, per le quote di prima, il saldo
     * della quota (`importi.saldo_usato`, se negativo: «Prima rata» e «Tutte le rate» del `metodo_distribuzione`). Il caso: Rossi ha € 100,00 di
     * credito «a esaurimento» e rate da € 83,00. La rata 1 ha la quota a zero e il credito ne ha pagato € 83,00 (coperta); la rata 2 ha la quota a
     * € 66,00 e € 17,00 dal credito. Il credito che avanza sull'ultima rata (la quota sotto zero) non paga niente oltre la rata: resta credito.
     *
     * Una quota passata a chi entra con un passaggio di proprietà (`riassegnazione`) non ha un credito di prima suo: il pregresso resta a chi esce, e
     * quando il suo debito e il suo credito si compensano nella rata la quota passa con i `dettagli_saldo` di chi esce. Il caso: Bianchi, € 300,00 di
     * debito e € 300,00 di credito nella rata 3, vende a Verdi; Verdi non legge «€ 300,00 già scalati dal tuo credito».
     */
    private static function dalCreditoDiPrima(RataQuote $q): int
    {
        $regole = is_string($q->regole_calcolo) ? json_decode($q->regole_calcolo, true) : $q->regole_calcolo;
        if (! is_array($regole) || isset($regole['riassegnazione'])) {
            return 0;
        }
        $dettagli = $regole['dettagli_saldo'] ?? null;
        $credito = 0;
        if (is_array($dettagli) && array_is_list($dettagli) && $dettagli !== [] && is_array($dettagli[0]) && array_key_exists('quota_nella_rata', $dettagli[0])) {
            foreach ($dettagli as $d) {
                $credito += max(0, -(int) ($d['quota_nella_rata'] ?? 0));
            }
        } else {
            $credito = max(0, -(int) ($regole['importi']['saldo_usato'] ?? 0));
        }
        if ($credito === 0) {
            return 0;
        }

        return min($credito, max(0, (int) $q->importo + $credito));
    }

    /**
     * Quanto è grave lo stato di una rata, per il colore del punto della linea del tempo (decisione 1555 (2)): la scaduta prima di tutto, poi la pagata in
     * parte, la da pagare, la non ancora richiesta; la pagata e quella a credito per ultime.
     */
    private const GRAVITA = ['scaduta' => 4, 'parziale' => 3, 'da_pagare' => 2, 'non_emessa' => 1, 'pagata' => 0, 'credito' => 0];

    /**
     * Per ogni piano la chiave del gruppo, il nome, la nota della delibera, la lettera della sigla (decisione 1506) e l'ordine. Il piano principale di
     * una gestione ordinaria (il primo ordinario, che non sia degli addebiti) ha la «R» e il nome della gestione; ogni altro piano la prima lettera della
     * prima parola del suo nome che lo distingue ({@see self::letteraDelPiano()}: «Piano rate spesa urgente non preventivata» è «S»), con un numero in
     * più se la lettera c'è già («S», poi «S2·»), e il suo nome; una straordinaria lo dice.
     *
     * @param  Collection<int, PianoRate>  $piani
     * @return array<int, array{chiave: string, nome: string, nota: string|null, lettera: string, principale: bool, ordine: int}>
     */
    private static function infoDeiPiani(Collection $piani): array
    {
        $principali = $piani->filter(fn (PianoRate $p) => $p->gestione?->tipo === 'ordinaria' && $p->tipo === 'ordinario' && $p->natura !== PianoRate::NATURA_ADDEBITI)
            ->groupBy('gestione_id')->map(fn (Collection $g) => (int) $g->sortBy('id')->first()->id)->values()->all();
        $ordinati = $piani->sortBy(fn (PianoRate $p) => [in_array((int) $p->id, $principali, true) ? 0 : 1, (int) $p->id])->values();
        $lettere = [];
        $info = [];
        foreach ($ordinati as $i => $p) {
            $principale = in_array((int) $p->id, $principali, true);
            $base = $principale ? 'R' : self::letteraDelPiano((string) $p->nome);
            $lettere[$base] = ($lettere[$base] ?? 0) + 1;
            $nome = $principale ? (string) ($p->gestione?->nome ?? $p->nome) : (string) $p->nome;
            $info[(int) $p->id] = [
                'chiave' => 'piano-' . $p->id,
                'nome' => $p->tipo === 'straordinario' ? $nome . ' · straordinaria' : $nome,
                'nota' => $p->data_delibera_assemblea !== null ? 'deliberata il ' . Carbon::parse($p->data_delibera_assemblea)->format('d/m') : null,
                'lettera' => $lettere[$base] === 1 ? $base : $base . $lettere[$base] . '·',
                'principale' => $principale,
                'ordine' => $i,
            ];
        }

        return $info;
    }

    /**
     * La lettera di un piano (decisione 1506): la prima lettera della prima parola del nome che non sia una delle
     * parole comuni dei nomi dei piani («Piano», «rate», «per», «della», «gestione»…), né un numero o una lettera sola. Nei nomi veri del cantiere 227 piani
     * su 277 cominciano con «Rate» e 8 con «Piano»: con la prima lettera del nome erano quasi tutti «R2·» o «P». «Piano rate spesa urgente non
     * preventivata» è «S», «Addebiti individuali – Gestione ordinaria» è «A». Un nome fatto solo di parole comuni tiene la sua prima lettera.
     */
    public static function letteraDelPiano(string $nome): string
    {
        $parole = preg_split('/[^\p{L}]+/u', $nome, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach ($parole as $parola) {
            if (mb_strlen($parola) > 1 && ! in_array(mb_strtolower($parola), self::PAROLE_COMUNI_DEI_PIANI, true)) {
                return mb_strtoupper(mb_substr($parola, 0, 1));
            }
        }

        return $parole !== [] ? mb_strtoupper(mb_substr($parole[0], 0, 1)) : 'P';
    }

    /**
     * Le rate «insieme», una per rata con le unità sommate: il dovuto, il versato, il resto, il credito, la parte già pagata dal credito di prima, lo stato
     * dalle somme e «pagata il» (il giorno dell'ultimo versamento sulla rata, per una rata pagata).
     *
     * @return list<array<string, mixed>>
     */
    private static function insieme(array $righe, array $versamenti): array
    {
        $ultimo = [];
        // Il giorno in cui la rata ha preso denaro e quello in cui ha preso credito (Coda 1147): una rata chiusa l'ultimo giorno solo dal credito è
        // «pagata col credito il 20/12/2026».
        $conDenaro = [];
        $conCredito = [];
        $creditoSulla = [];
        foreach ($versamenti as $v) {
            foreach (array_keys($v['rate']) as $rataId) {
                $ultimo[$rataId] = max($ultimo[$rataId] ?? '', $v['giorno']);
                $conDenaro[$rataId][$v['giorno']] = true;
            }
            foreach ($v['rate_col_credito'] ?? [] as $rataId => $importo) {
                $ultimo[$rataId] = max($ultimo[$rataId] ?? '', $v['giorno']);
                $conCredito[$rataId][$v['giorno']] = true;
                $creditoSulla[$rataId] = ($creditoSulla[$rataId] ?? 0) + (int) $importo;
            }
        }
        $perRata = [];
        foreach ($righe as $r) {
            $id = $r['_rata_id'];
            if (! isset($perRata[$id])) {
                $perRata[$id] = ['rata_id' => $id, 'numero' => $r['numero'], 'titolo' => $r['titolo'], 'sigla' => $r['sigla'], 'scadenza' => $r['scadenza'],
                    'piano_id' => $r['_piano_id'], 'gestione_id' => $r['_gestione_id'], 'pregresso' => $r['pregresso'], 'emessa' => $r['_emessa'], 'dovuto' => 0, 'versato' => 0, 'residuo' => 0,
                    'credito' => 0, 'dal_credito' => 0, 'scaduta' => false, 'segnalazione' => $r['segnalazione'], 'promemoria' => $r['promemoria'], 'segnalabile' => $r['segnalabile'],
                    'richiesta_del_credito' => (bool) ($r['richiesta_del_credito'] ?? false), 'evento_id' => $r['_evento_id'] ?? null, 'motivo' => $r['_motivo'] ?? null, 'segnalata_il' => $r['_segnalata_il'] ?? null,
                    'segnalazione_id' => $r['_segnalazione_id'] ?? null, 'importo_segnalato' => $r['_importo_segnalato'] ?? null,
                    'credito_richiesto' => (int) ($r['_credito_richiesto'] ?? 0), 'liberata' => $r['_liberata'] ?? null];
            }
            // La segnalazione è della rata, ma la riga di un'unità già pagata non la porta: vale la prima riga che ce l'ha (Coda 1221). Il caso: la rata da
            // € 427,25 di Sala, interno 2 pagato e € 127,25 del box segnalati; la prima riga è l'interno 2, e la pagina li chiedeva di nuovo.
            if ($perRata[$id]['segnalazione'] === null && $r['segnalazione'] !== null) {
                $perRata[$id] = ['segnalazione' => $r['segnalazione'], 'richiesta_del_credito' => (bool) ($r['richiesta_del_credito'] ?? false), 'motivo' => $r['_motivo'] ?? null] + $perRata[$id];
            }
            foreach (['dovuto', 'versato', 'residuo', 'credito', 'dal_credito'] as $cifra) {
                $perRata[$id][$cifra] += $r[$cifra];
            }
            $perRata[$id]['scaduta'] = $perRata[$id]['scaduta'] || $r['stato'] === 'scaduta';
        }
        foreach ($perRata as $id => $r) {
            $perRata[$id]['stato'] = match (true) {
                $r['dovuto'] === 0 && $r['credito'] > 0 && $r['versato'] === 0 => 'credito',
                ! $r['emessa'] => 'non_emessa',
                $r['residuo'] === 0 => 'pagata',
                $r['scaduta'] => 'scaduta',
                $r['versato'] > 0 => 'parziale',
                default => 'da_pagare',
            };
            $perRata[$id]['pagata_il'] = $perRata[$id]['stato'] === 'pagata' ? ($ultimo[$id] ?? null) : null;
            $giorno = $perRata[$id]['pagata_il'];
            // «Pagata col credito» solo se la rata non ha preso denaro in nessun giorno: Anna versa € 60,00 sulla rata 3 il 10/12 e lo studio la chiude con
            // € 40,00 del credito il 15/12; la rata dice «Pagata il 15/12/2026, € 40,00 dal tuo credito», non «Pagata col credito», che faceva pensare a
            // un bonifico mai arrivato. Lo stesso vale per la linea del tempo.
            $perRata[$id]['pagata_col_credito'] = $giorno !== null && isset($conCredito[$id][$giorno]) && ! isset($conDenaro[$id]);
            $perRata[$id]['pagata_in_parte_col_credito'] = $giorno !== null && isset($conCredito[$id]) && isset($conDenaro[$id]) ? (int) ($creditoSulla[$id] ?? 0) : 0;
        }
        $esito = array_values($perRata);
        usort($esito, fn (array $a, array $b) => [$a['scadenza'] ?? '9999', $a['numero'], $a['rata_id']] <=> [$b['scadenza'] ?? '9999', $b['numero'], $b['rata_id']]);

        return $esito;
    }

    /**
     * La prossima rata del riepilogo, con la regola della causale (1500) e della prossima rata dell'agenda (P2): la più vecchia emessa con qualcosa da
     * pagare, anche scaduta. Senza una rata emessa da pagare, la prima non ancora emessa da oggi in poi («non ancora richiesta»), come prima.
     */
    private static function prossima(array $insieme, string $oggi): ?array
    {
        return collect($insieme)->first(fn (array $r) => $r['emessa'] && $r['residuo'] > 0)
            ?? collect($insieme)->first(fn (array $r) => ! $r['emessa'] && $r['scadenza'] !== null && $r['scadenza'] >= $oggi && $r['residuo'] > 0);
    }

    /**
     * I versamenti della persona nel palazzo, dal libro, dal più recente: per ogni incasso non stornato quanto è entrato per lei (le sue righe in avere sui
     * crediti verso i condòmini e sugli anticipi, meno quelle in dare), le rate che ha toccato e se è entrato in banca o in contanti (1503).
     *
     * Con le compensazioni (Coda 1147): `compensazione` vero per un incasso fatto solo di credito per la persona (l'importo è il credito usato, che
     * non è denaro nuovo: fuori da «Versato nel …», dai mesi e dall'ultimo versamento); `dal_credito` per un incasso in parte credito; `rate_col_credito`
     * le rate pagate col credito, rata per rata.
     *
     * @return list<array{incasso_id: int, giorno: string, importo: int, rate: array<int, int>, contanti: bool, compensazione: bool, dal_credito: int, rate_col_credito: array<int, int>}>
     */
    public static function versamentiDalLibro(int $condominioId, int $anagraficaId, string $oggi): array
    {
        $righe = DB::table('righe_scritture as rs')
            ->join('scritture_contabili as sc', 'sc.id', '=', 'rs.scrittura_id')
            ->join('conti_contabili as cc', 'cc.id', '=', 'rs.conto_contabile_id')
            ->whereNull('sc.deleted_at')
            ->where('sc.condominio_id', $condominioId)
            ->where('sc.tipo_movimento', 'incasso_rata')
            ->whereRaw('NOT ' . StornoIncassoRateAction::stornataSql('sc.id', 'sc.stato'))
            ->whereDate('sc.data_competenza', '<=', $oggi)
            ->where('rs.anagrafica_id', $anagraficaId)
            ->whereIn('cc.ruolo', ['crediti_condomini', 'anticipi_condomini'])
            ->orderByDesc('sc.data_competenza')->orderByDesc('sc.id')
            ->get(['sc.id', 'sc.data_competenza', 'rs.tipo_riga', 'rs.importo', 'rs.rata_id']);
        $perIncasso = [];
        foreach ($righe as $r) {
            $id = (int) $r->id;
            $perIncasso[$id] ??= ['incasso_id' => $id, 'giorno' => substr((string) $r->data_competenza, 0, 10), 'importo' => 0, 'rate' => [], 'contanti' => false];
            $segno = $r->tipo_riga === 'avere' ? 1 : -1;
            $perIncasso[$id]['importo'] += $segno * (int) $r->importo;
            if ($r->rata_id !== null && $segno > 0) {
                $perIncasso[$id]['rate'][(int) $r->rata_id] = ($perIncasso[$id]['rate'][(int) $r->rata_id] ?? 0) + (int) $r->importo;
            }
        }
        $perIncasso = array_filter($perIncasso, fn (array $v) => $v['importo'] > 0);
        // Le compensazioni dello studio («Usa credito» nell'incasso, decisioni 30.7 e 30.11; Coda 1147): la figlia `storno_credito` dell'incasso, con
        // netto zero per la persona (il credito scende, le rate si pagano), che prima spariva dai versamenti. Si leggono dalle quote della persona: il
        // netto della compensazione su una quota a debito è la parte della rata pagata col credito; le quote del credito (prelievo e riaccredito) no.
        // Cecilia: lo studio compensa le rate A3, A4 e A5 (€ 1,09) col suo credito di € 359,28; il 20/12/2026 c'è «Compensazione · rate A3, A4 e A5».
        foreach (self::compensazioniDalLibro($condominioId, $anagraficaId, $oggi) as $id => $c) {
            if (isset($perIncasso[$id])) {
                // Un incasso in parte bonifico e in parte credito: il versamento è il denaro, e il credito usato si dice accanto («più € 50,00 dal tuo
                // credito»); le rate sono quelle di tutti e due.
                $perIncasso[$id]['dal_credito'] = $c['importo'];
                foreach ($c['rate'] as $rataId => $importo) {
                    $perIncasso[$id]['rate_col_credito'][$rataId] = $importo;
                }

                continue;
            }
            $perIncasso[$id] = ['incasso_id' => $id, 'giorno' => $c['giorno'], 'importo' => $c['importo'], 'rate' => [], 'contanti' => false,
                'compensazione' => true, 'rate_col_credito' => $c['rate']];
        }
        if ($perIncasso !== []) {
            $tipi = DB::table('righe_scritture as rs')->join('casse as c', 'c.id', '=', 'rs.cassa_id')
                ->whereIn('rs.scrittura_id', array_keys($perIncasso))->where('rs.tipo_riga', 'dare')
                ->get(['rs.scrittura_id', 'c.tipo'])->groupBy('scrittura_id');
            foreach ($perIncasso as $id => $v) {
                $diQuesto = $tipi->get($id, collect())->pluck('tipo')->unique()->values()->all();
                $perIncasso[$id]['contanti'] = $diQuesto !== [] && $diQuesto === ['contanti'];
            }
        }
        $esito = array_map(fn (array $v) => $v + ['compensazione' => false, 'dal_credito' => 0, 'rate_col_credito' => []], array_values($perIncasso));
        // Dal più recente, come prima: le compensazioni si mettono al loro posto fra i versamenti.
        usort($esito, fn (array $a, array $b) => [$b['giorno'], $b['incasso_id']] <=> [$a['giorno'], $a['incasso_id']]);

        return $esito;
    }

    /**
     * Le compensazioni della persona nel palazzo (Coda 1147), per incasso: il giorno dell'incasso, la parte delle sue rate pagata col credito, rata per
     * rata. Solo le figlie `storno_credito` di un incasso delle rate non stornato, entro il giorno dato; il netto della figlia su ogni quota a debito
     * della persona (la quota del credito ha il prelievo in negativo e il riaccredito in positivo, e non conta).
     *
     * @return array<int, array{giorno: string, importo: int, rate: array<int, int>}>
     */
    private static function compensazioniDalLibro(int $condominioId, int $anagraficaId, string $oggi): array
    {
        $righe = DB::table('quota_scrittura as qs')
            ->join('rate_quote as q', 'q.id', '=', 'qs.rate_quota_id')
            ->join('scritture_contabili as f', 'f.id', '=', 'qs.scrittura_contabile_id')
            ->join('scritture_contabili as sc', 'sc.id', '=', 'f.scrittura_padre_id')
            ->whereNull('f.deleted_at')->whereNull('sc.deleted_at')
            ->where('f.tipo_movimento', 'storno_credito')
            ->where('sc.tipo_movimento', 'incasso_rata')
            ->where('sc.condominio_id', $condominioId)
            ->whereRaw('NOT ' . StornoIncassoRateAction::stornataSql('sc.id', 'sc.stato'))
            ->whereDate('sc.data_competenza', '<=', $oggi)
            ->where('q.anagrafica_id', $anagraficaId)
            ->where('q.importo', '>', 0)
            ->groupBy('sc.id', 'sc.data_competenza', 'q.id', 'q.rata_id')
            ->selectRaw('sc.id as incasso_id, sc.data_competenza as giorno, q.rata_id as rata_id, SUM(qs.importo_pagato) as netto')
            ->get();
        $esito = [];
        foreach ($righe as $r) {
            if ((int) $r->netto <= 0) {
                continue;
            }
            $id = (int) $r->incasso_id;
            $esito[$id] ??= ['giorno' => substr((string) $r->giorno, 0, 10), 'importo' => 0, 'rate' => []];
            $esito[$id]['importo'] += (int) $r->netto;
            $esito[$id]['rate'][(int) $r->rata_id] = ($esito[$id]['rate'][(int) $r->rata_id] ?? 0) + (int) $r->netto;
        }

        return $esito;
    }

    /**
     * «Bonifico · rata 3», «Contanti · acconto sulla rata 2», «Bonifico · rate 2, I1 e S1» (decisione 1503). La rata del piano principale si chiama con
     * il numero, quella di un altro piano con la sigla; la rata zero è la situazione a inizio gestione.
     */
    private static function descrizioneDelVersamento(array $v, array $lettura): string
    {
        // La compensazione (Coda 1147): «Compensazione · rate A3, A4 e A5»; l'incasso in parte credito: «Bonifico · rate 2 e 3 · più € 50,00 dal tuo
        // credito», con le rate del denaro e del credito insieme. La cifra del versamento resta il denaro.
        if (($v['compensazione'] ?? false) || ($v['dal_credito'] ?? 0) > 0) {
            $rate = $v['rate'] ?? [];
            foreach ($v['rate_col_credito'] ?? [] as $rataId => $importo) {
                $rate[$rataId] = ($rate[$rataId] ?? 0) + (int) $importo;
            }
            $base = self::descrizioneDelVersamento(['rate' => $rate, 'compensazione' => false, 'dal_credito' => 0] + $v, $lettura);
            if ($v['compensazione'] ?? false) {
                return 'Compensazione' . substr($base, strlen($v['contanti'] ? 'Contanti' : 'Bonifico'));
            }

            return $base . ' · più ' . MoneyHelper::format((int) $v['dal_credito']) . ' dal tuo credito';
        }
        $mezzo = $v['contanti'] ? 'Contanti' : 'Bonifico';
        $insieme = collect($lettura['insieme'])->keyBy('rata_id');
        $nomi = [];
        // Prima le rate del piano principale, poi le altre, ognuna per scadenza: «rate 2, I1 e P1».
        $ordine = $insieme->filter(fn (array $r) => isset($v['rate'][$r['rata_id']]))
            ->sortBy(fn (array $r) => [($lettura['info_piani'][$r['piano_id']]['principale'] ?? false) ? 0 : 1, $r['scadenza'] ?? '', $r['numero']])->keys();
        foreach ($ordine as $rataId) {
            $r = $insieme->get($rataId);
            if ($r === null) {
                continue;
            }
            $principale = $lettura['info_piani'][$r['piano_id']]['principale'] ?? false;
            $nomi[$rataId] = $r['numero'] === 0 ? 'situazione a inizio gestione' : ($principale ? (string) $r['numero'] : $r['sigla']);
        }
        // La parte sulle rate di un piano in bozza, che nella pagina non ci sono (decisione 1509): con le parole dell'estratto conto dello studio.
        $inBozza = array_intersect_key($v['rate'], $lettura['rate_in_bozza'] ?? []);
        $suBozze = array_sum($inBozza);
        $suUna = count($inBozza) === 1 ? 'su una rata non ancora emessa' : 'su rate non ancora emesse';
        if ($nomi === []) {
            return $suBozze > 0 ? $mezzo . ' · versato ' . $suUna : $mezzo;
        }
        $diCui = $suBozze > 0 ? ' · di cui ' . MoneyHelper::format($suBozze) . ' versati ' . $suUna : '';
        if (count($nomi) > 1) {
            return $mezzo . ' · rate ' . TelaioDelPortale::unisci(array_values($nomi)) . $diCui;
        }
        $rataId = array_key_first($nomi);
        if ($nomi[$rataId] === 'situazione a inizio gestione') {
            return $mezzo . ' · situazione a inizio gestione' . $diCui;
        }
        $acconto = $v['rate'][$rataId] < (int) ($insieme->get($rataId)['dovuto'] ?? 0);

        return $mezzo . ' · ' . ($acconto ? 'acconto sulla rata ' : 'rata ') . $nomi[$rataId] . $diCui;
    }

    /**
     * I versamenti con il denaro, senza le compensazioni (Coda 1147): «Versato nel …», i mesi, l'ultimo versamento e la riga sotto «Totale» contano
     * i soldi entrati, e una compensazione non ne porta.
     *
     * @param  list<array<string, mixed>>  $versamenti
     * @return list<array<string, mixed>>
     */
    private static function soloDenaro(array $versamenti): array
    {
        return array_values(array_filter($versamenti, fn (array $v) => ! ($v['compensazione'] ?? false)));
    }

    /**
     * Gli incassi della lista con l'avviso di compensazione già emesso a nome della persona (Coda 1147): stampato, inviato o spedito, come la
     * ricevuta (decisione 1499) il portale dà solo ciò che lo studio ha già emesso, con il bollo e le scelte di allora.
     *
     * @param  list<int>  $incassi
     * @return array<int, true>
     */
    public static function avvisiEmessi(array $incassi, int $anagraficaId): array
    {
        if ($incassi === []) {
            return [];
        }

        return RegistroInvio::query()->where('documentabile_type', ScritturaContabile::class)->whereIn('documentabile_id', $incassi)
            ->where('tipo', RegistroInvio::TIPO_AVVISO_COMPENSAZIONE)->whereIn('stato', self::AVVISO_EMESSO)->where('anagrafica_id', $anagraficaId)
            ->whereNotNull('dati')->pluck('documentabile_id')->mapWithKeys(fn ($id) => [(int) $id => true])->all();
    }

    /** Gli stati di un avviso di compensazione già uscito dallo studio: stampato, inviato per email o spedito. In coda no: non è ancora partito. */
    public const AVVISO_EMESSO = [RegistroInvio::STATO_STAMPATA, RegistroInvio::STATO_INVIATA, RegistroInvio::STATO_SPEDITA];

    /**
     * Gli incassi della lista con la ricevuta già emessa (stampata o inviata) a nome della persona (decisione 1499): solo quelli hanno «Ricevuta».
     *
     * @param  list<int>  $incassi
     * @return array<int, true>
     */
    public static function ricevuteEmesse(array $incassi, int $anagraficaId): array
    {
        if ($incassi === []) {
            return [];
        }

        return RegistroInvio::query()->where('documentabile_type', ScritturaContabile::class)->whereIn('documentabile_id', $incassi)
            ->where('tipo', RegistroInvio::TIPO_RICEVUTA)->whereIn('stato', RegistroInvio::STATI_USCITI)->where('anagrafica_id', $anagraficaId)
            ->pluck('documentabile_id')->mapWithKeys(fn ($id) => [(int) $id => true])->all();
    }

    /** Gli ultimi dodici mesi, dal più vecchio; l'ultimo è il mese del giorno dato. @return list<array{mese: string, etichetta: string, importo: int}> */
    private static function mesi(array $versamenti, string $alla): array
    {
        $esito = [];
        $fine = Carbon::parse($alla)->startOfMonth();
        for ($i = 11; $i >= 0; $i--) {
            $mese = $fine->copy()->subMonthsNoOverflow($i);
            $chiave = $mese->format('Y-m');
            $esito[] = ['mese' => $chiave, 'etichetta' => self::MESI[(int) $mese->format('n')],
                'importo' => array_sum(array_map(fn (array $v) => str_starts_with($v['giorno'], $chiave) ? $v['importo'] : 0, $versamenti))];
        }

        return $esito;
    }

    /**
     * Le unità della pagina (`UnitaDellaPersona`): le righe dell'unità, le sue gestioni con il numero delle rate e il totale, i totali (il resto solo
     * delle rate emesse).
     *
     * @return list<array<string, mixed>>
     */
    private static function unita(array $righe): array
    {
        $perUnita = [];
        foreach ($righe as $r) {
            /** @var Immobile|null $immobile */
            $immobile = $r['_immobile'];
            $id = (int) ($immobile?->id ?? 0);
            $perUnita[$id] ??= ['id' => $id, 'nome' => $immobile !== null ? TelaioDelPortale::nomeUnita($immobile) : 'Senza unità', 'rate' => [], 'gestioni' => [],
                'totali' => ['dovuto' => 0, 'versato' => 0, 'residuo' => 0]];
            $u = &$perUnita[$id];
            $u['rate'][] = array_filter($r, fn (string $k) => ! str_starts_with($k, '_'), ARRAY_FILTER_USE_KEY);
            $u['gestioni'][$r['gestione_chiave']] ??= ['chiave' => $r['gestione_chiave'], 'nome' => $r['gestione'], 'nota' => $r['_nota_gestione'], 'numero_rate' => 0, 'totale' => 0,
                'assemblea_href' => null];
            // Le righe dello studio ({@see self::rigaDelloStudio()}) non sono rate: «3 rate» con «Saldo del 2026» accanto, non «4 rate».
            $u['gestioni'][$r['gestione_chiave']]['numero_rate'] += $r['_rata_id'] > 0 ? 1 : 0;
            $u['gestioni'][$r['gestione_chiave']]['totale'] += $r['dovuto'];
            $u['totali']['dovuto'] += $r['dovuto'];
            $u['totali']['versato'] += $r['versato'];
            $u['totali']['residuo'] += $r['_emessa'] ? $r['residuo'] : 0;
            unset($u);
        }
        ksort($perUnita);

        return array_values(array_map(fn (array $u) => ['gestioni' => array_values($u['gestioni'])] + $u, $perUnita));
    }

    /**
     * «Come pagare» (`ComePagare`): il conto scelto dallo studio (decisione 1505), se è ancora il conto di una cassa del condominio, e la causale
     * pronta (decisione 1500); `null` senza un conto o senza IBAN.
     *
     * @return array{intestatario: string, iban: string, banca: string|null, causale: string|null}|null
     */
    private static function comePagare(array $lettura, ?array $bonifici = null): ?array
    {
        $palazzo = ($bonifici ?? self::bonifici($lettura))[0] ?? null;
        if ($palazzo === null || $palazzo['conto'] === null) {
            return null;
        }

        return $palazzo['conto'] + ['causale' => $palazzo['causale']['testo']];
    }

    /**
     * La causale del bonifico del palazzo (decisioni 1500 e 1611): quella della cifra di serie, con le rate di serie ({@see self::testoDellaCausale()}):
     * «Mario Rossi, int. 8 e 12, rate 1 e R3». Senza rate di serie, nessuna causale.
     */
    public static function causale(array $lettura): ?string
    {
        return self::bonifici($lettura)[0]['causale']['testo'] ?? null;
    }
}
