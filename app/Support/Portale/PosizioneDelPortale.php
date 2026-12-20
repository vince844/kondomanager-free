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
 *   Il conguaglio a debito non ancora in una rata ha una riga sua, senza scadenza ({@see self::comeLoStudio()}).
 * - **Il credito vale per gestione, come nello studio** (decisione 1554 (4)): il credito di una gestione copre solo le rate di quella gestione. Il
 *   netto sotto la casella, «Da pagare adesso», «Da fare per te» della Casa, l'agenda e il server della segnalazione leggono la stessa regola
 *   ({@see self::coperteDalCredito()}). Anna Rossi, € 500,00 di credito sull'ordinaria e € 300,00 scaduti sui lavori: le rate dei lavori chiedono «Ho
 *   fatto il bonifico», e il netto è € 500,00.
 * - I piani in bozza non ci sono (decisione 1509): né le rate né i punti della linea. Il versato sulle loro rate resta nei versamenti con il suo
 *   importo e il versamento lo dice («di cui € 10,80 versati su una rata non ancora emessa»); non è credito (1513).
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

    /** Le parole che non distinguono un piano da un altro, per la sua lettera ({@see self::letteraDelPiano()}). */
    private const PAROLE_COMUNI_DEI_PIANI = ['piano', 'piani', 'rate', 'rata', 'rateale', 'per', 'di', 'del', 'dello', 'della', 'delle', 'dei', 'degli', 'gestione',
        'gestioni', 'il', 'lo', 'la', 'le', 'gli', 'un', 'una', 'uno', 'ed', 'al', 'allo', 'alla', 'alle', 'ai', 'agli', 'da', 'dal', 'dalla', 'in', 'nel', 'nella',
        'su', 'sul', 'sulla', 'con', 'tra', 'fra'];

    private const MESI = [1 => 'gen', 'feb', 'mar', 'apr', 'mag', 'giu', 'lug', 'ago', 'set', 'ott', 'nov', 'dic'];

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
        $debiti = app(LetturaDebiti::class)->perPersona($condominioId, (int) $anagrafica->id);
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
        $rateInBozza = self::rateDeiPianiInBozza($condominioId, (int) $anagrafica->id);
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
            if (! in_array($pianoId, $pianiAnno, true) && ! isset($emesse[$k])) {
                continue;
            }
            $importo = (int) $gruppo->sum('importo');
            $riportato = (int) $gruppo->sum('riportato');
            $scadenza = $rata->data_scadenza?->format('Y-m-d');
            $scaduta = false;
            $giorni = null;
            $pregresso = (int) $rata->numero_rata === 0;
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
                $credito = max(0, $versato - $dovuto);
            }
            if ($dovuto < 0) {
                // Una rata a credito (il credito della gestione di prima): il credito, non un dovuto negativo.
                $credito += -$dovuto;
                $dovuto = 0;
            }
            if ($dovuto === 0 && $versato === 0 && $residuo === 0 && $credito === 0) {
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
                'nota' => $riportato !== 0 && $gruppo->contains(fn (RataQuote $q) => $q->riportata())
                    ? RataQuote::fraseDelRiportoDi($versato, $riportato, $gruppo->first(fn (RataQuote $q) => $q->riportata())?->riportataNel())
                    : (! $emessa ? ($versato > 0 ? self::NOTA_ACCONTO_NON_EMESSA : self::NOTA_NON_EMESSA) : null),
                'gestione' => $p['nome'],
                'gestione_chiave' => $p['chiave'],
                'scadenza' => $scadenza,
                'dovuto' => $dovuto,
                'versato' => $versato,
                'residuo' => $residuo,
                'credito' => $credito,
                'stato' => $stato,
                'giorni_ritardo' => $giorni,
                'pregresso' => $pregresso,
                'segnalazione' => null,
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
            ];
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
                    $righe[$i]['segnalabile'] = $p['segnalabile'];
                }
            }
        }

        $insieme = self::insieme($righe, $libro);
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
        [$aggiunte, $credito, $creditoPerGestione] = self::comeLoStudio($righe, $condominioId, (int) $anagrafica->id, $info, $piani);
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
        $coperte = self::coperteDalCredito($insieme, $creditoPerGestione);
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
            // Il resto delle rate emesse e le righe del conguaglio: le righe della pagina, sommate.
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
        ];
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
     * conguaglio a debito dei passaggi non ancora in una rata (una riga per unità, «Conguaglio del passaggio del 15/11/2026», senza scadenza); il credito
     * è il da pagare più il saldo dello studio (credito meno debito). Così da pagare meno credito è, in ogni gestione, il netto dello studio: Cecilia ha
     * € 1,09 da pagare e € 359,28 di credito, € 358,19 nell'estratto. Se lo studio conta un debito che le rate emesse non hanno (il riporto su una rata
     * non ancora emessa, la situazione a inizio gestione di un piano in bozza), il credito non va sotto zero: quel debito ha una riga sua.
     *
     * Il credito resta anche gestione per gestione (decisione 1554 (4)): il credito di una gestione copre solo le rate della sua, come nello studio.
     *
     * @param  list<array<string, mixed>>  $righe
     * @param  array<int, array<string, mixed>>  $info
     * @param  Collection<int, PianoRate>  $piani
     * @return array{0: list<array<string, mixed>>, 1: int, 2: array<int, int>} [le righe in più, il credito in centesimi, il credito per gestione]
     */
    private static function comeLoStudio(array $righe, int $condominioId, int $anagraficaId, array $info, Collection $piani): array
    {
        $studio = app(CreditoService::class)->nettoDellaPersona($condominioId, $anagraficaId);
        $daPagare = [];
        foreach ($righe as $r) {
            if ($r['_emessa'] && $r['residuo'] > 0) {
                $daPagare[$r['_gestione_id']] = ($daPagare[$r['_gestione_id']] ?? 0) + $r['residuo'];
            }
        }
        // Il conguaglio, netto per gestione e unità: a debito è una riga, a credito sta nel credito della gestione.
        $conguagli = [];
        foreach ($studio['conguaglio_righe'] as $c) {
            $g = (int) ($c['gestione_id'] ?? 0);
            $k = $g . '|' . (int) ($c['immobile_id'] ?? 0);
            $conguagli[$k] ??= ['gestione_id' => $g, 'immobile_id' => $c['immobile_id'], 'importo' => 0, 'passaggi' => []];
            $conguagli[$k]['importo'] += (int) $c['importo'];
            $conguagli[$k]['passaggi'][(int) $c['passaggio_id']] = true;
        }
        $conguagli = array_filter($conguagli, fn (array $c) => $c['importo'] > 0);
        $passaggi = [];
        foreach ($conguagli as $c) {
            $passaggi += $c['passaggi'];
        }
        $date = \App\Models\Gestionale\Subentro::query()->whereIn('id', array_keys($passaggi) ?: [0])
            ->get(['id', 'data_atto', 'decorrenza'])->mapWithKeys(fn ($p) => [(int) $p->id => $p->data_atto ?? $p->decorrenza])->all();
        $unita = Immobile::query()->whereIn('id', array_values(array_filter(array_column($conguagli, 'immobile_id'))) ?: [0])
            ->with(['scala:id,name', 'tipologiaImmobile:id,nome'])->get()->keyBy('id');

        $aggiunte = [];
        foreach ($conguagli as $c) {
            $g = $c['gestione_id'];
            $daPagare[$g] = ($daPagare[$g] ?? 0) + $c['importo'];
            $passaggi = array_keys($c['passaggi']);
            $giorno = count($passaggi) === 1 && ($date[$passaggi[0]] ?? null) !== null ? Carbon::parse($date[$passaggi[0]])->format('d/m/Y') : null;
            $titolo = count($passaggi) > 1 ? 'Conguaglio di ' . count($passaggi) . ' passaggi'
                : 'Conguaglio del passaggio' . ($giorno !== null ? ' del ' . $giorno : '');
            $unitaDellaRiga = $unita->get((int) ($c['immobile_id'] ?? 0)) ?? self::unitaDellaGestione($righe, $g, $condominioId, $anagraficaId);
            $aggiunte[] = self::rigaDelloStudio('conguaglio-' . $g . '-' . (int) ($c['immobile_id'] ?? 0) . '-' . implode('-', $passaggi), $titolo, null, $c['importo'], $g,
                $unitaDellaRiga, $info, $piani, $condominioId);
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
     * nella gestione del suo piano (il principale, se la gestione ne ha uno nella pagina).
     *
     * @param  array<int, array<string, mixed>>  $info
     * @param  Collection<int, PianoRate>  $piani
     * @return array<string, mixed>
     */
    private static function rigaDelloStudio(string $id, string $titolo, ?string $nota, int $importo, int $gestioneId, ?Immobile $immobile, array $info, Collection $piani,
        int $condominioId): array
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
            'versato' => 0,
            'residuo' => $importo,
            'credito' => 0,
            'stato' => 'da_pagare',
            'giorni_ritardo' => null,
            'pregresso' => true,
            'segnalazione' => null,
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
        ];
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
        $versamenti = array_map(fn (array $v) => [
            'id' => 'v-' . $v['incasso_id'],
            'giorno' => $v['giorno'],
            'importo' => $v['importo'],
            'descrizione' => self::descrizioneDelVersamento($v, $lettura),
            'ricevuta_url' => isset($ricevute[$v['incasso_id']]) && Route::has('user.ricevute.show') ? route('user.ricevute.show', ['incasso' => $v['incasso_id']]) : null,
        ], $delLAnno);

        $versatoAnno = array_sum(array_column($versamenti, 'importo'));

        return [
            'palazzo' => $palazzo,
            'come_pagare' => self::comePagare($lettura),
            'unita' => self::unita($lettura['righe']),
            'versamenti' => $versamenti,
            'mesi' => self::mesi($lettura['versamenti'], $lettura['riepilogo']['alla']),
            'versato_anno' => $versatoAnno,
            'anno' => (string) ($lettura['anno'] ?? substr($lettura['riepilogo']['alla'], 0, 4)),
            'estratto_conto_url' => $esercizio !== null && Route::has('user.estratto-conto') ? route('user.estratto-conto', ['condominio' => $condominioId]) : null,
            // «Le scadenze dell'anno» (decisioni 1521 e 1525 (3)): la stessa linea del tempo della Casa, al posto del grafico «Le rate dell'anno».
            'rate_grafico' => self::rateDelGrafico($lettura),
            'da_pagare_adesso' => self::daPagareAdesso($lettura),
            'differenza_versato' => self::differenzaDelVersato($lettura, $delLAnno, $versatoAnno),
        ];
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
     * @return array{rate: list<array<string, mixed>>, scadute: int, scaduto: int, totale: int, copre: string|null, credito: int, gestione: string|null}
     */
    public static function daPagareAdesso(array $lettura): array
    {
        $oggi = $lettura['riepilogo']['alla'];
        $rate = [];
        foreach (self::rateDaPagareAdesso($lettura, true) as $r) {
            $righe = array_values(array_filter($lettura['righe'], fn (array $x) => $x['_rata_id'] === $r['rata_id'] && $x['residuo'] > 0));
            $unita = array_values(array_unique(array_filter(array_map(fn (array $x) => $x['_immobile'] !== null ? TelaioDelPortale::nomeUnita($x['_immobile']) : null, $righe))));
            $giorni = array_values(array_filter(array_map(fn (array $x) => $x['giorni_ritardo'], $righe), fn ($g) => $g !== null));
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
                'segnalazione' => $r['segnalazione'],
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
        $copre = $totale === 0 || $credito <= 0 ? null : ($tutteCoperte ? 'tutto' : 'parte');
        // La gestione si nomina quando il credito della frase è di una gestione sola e nel palazzo ce n'è più d'una, con rate dell'elenco o con un credito:
        // «Il tuo credito di € 200,00 sulla gestione «Ordinaria 2026» ne copre una parte…». Con una gestione sola la frase resta quella di prima.
        $gestioniInGioco = array_unique([...$gestioniDellElenco, ...array_keys(array_filter($creditoPerGestione, fn ($c) => (int) $c > 0))]);
        $gestione = $copre !== null && count($conCredito) === 1 && count($gestioniInGioco) > 1
            ? ($lettura['nomi_gestioni'][$conCredito[0]] ?? null) : null;
        $rate = array_map(fn (array $r) => isset($coperte[(int) substr((string) $r['id'], strlen('rata-'))]) ? ['segnalabile' => false] + $r : $r, $rate);

        return [
            'rate' => $rate,
            'scadute' => count($scadute),
            'scaduto' => array_sum(array_column($scadute, 'residuo')),
            'totale' => $totale,
            'copre' => $copre,
            'credito' => $copre === null ? 0 : $credito,
            'gestione' => $gestione,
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
     * @return array{nomi: array<int, string>, coperte: list<int>}
     */
    public static function perLAgenda(array $lettura): array
    {
        $nomi = [];
        foreach ($lettura['insieme'] as $r) {
            $piano = (string) ($lettura['info_piani'][$r['piano_id']]['nome'] ?? '');
            $nome = self::nomeDellaRata($r, $lettura['info_piani']);
            $nomi[(int) $r['rata_id']] = $piano === '' ? $nome : $nome . ' · ' . mb_strtolower(mb_substr($piano, 0, 1)) . mb_substr($piano, 1);
        }
        return ['nomi' => $nomi, 'coperte' => array_map('intval', array_keys($lettura['coperte'] ?? []))];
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
        foreach ($perGiorno as $giorno => $rate) {
            $tutte = ! in_array(false, array_map(fn (array $r) => in_array($r['stato'], ['pagata', 'credito'], true), $rate), true);
            $meno = $rate[0];
            foreach ($rate as $r) {
                if ((self::GRAVITA[$r['stato']] ?? 0) > (self::GRAVITA[$meno['stato']] ?? 0)) {
                    $meno = $r;
                }
            }
            $chiusa = array_filter(array_map(fn (array $r) => $r['pagata_il'], $rate));
            $punti[] = [
                'etichetta' => substr($giorno, 8, 2) . '/' . substr($giorno, 5, 2),
                'importo' => array_sum(array_column($rate, 'dovuto')),
                'stato' => $tutte ? 'pagata' : $meno['stato'],
                'versato' => array_sum(array_column($rate, 'versato')),
                'pagata_il' => $tutte && $chiusa !== [] ? max($chiusa) : null,
                'passata' => $giorno < $oggi,
                'giorno' => $giorno,
                'parti' => array_map(fn (array $r) => self::parteDelPunto($r, $lettura), $rate),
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
            'stato' => $r['stato'],
            'pagata_il' => $r['pagata_il'],
            'giorni_ritardo' => $r['stato'] !== 'scaduta' ? null
                : ($giorni !== [] ? max($giorni) : (int) Carbon::parse($r['scadenza'])->diffInDays(Carbon::parse($lettura['riepilogo']['alla']))),
        ];
    }

    /** L'ultimo versamento della persona nel palazzo (`UltimoVersamento`), o `null`. @return array{giorno: string, importo: int}|null */
    public static function ultimoVersamento(array $lettura): ?array
    {
        $v = $lettura['versamenti'][0] ?? null;

        return $v === null ? null : ['giorno' => $v['giorno'], 'importo' => $v['importo']];
    }

    /**
     * Le rate da pagare per «Da fare per te» della Casa: quelle di «Da pagare adesso» ({@see self::rateDaPagareAdesso()}), tranne le scadute quando il
     * credito della persona nel palazzo copre tutto lo scaduto (decisione 1525 (2)): lo studio le compensa, e dalla Casa non chiedono «Ho fatto il
     * bonifico». Restano scadute nella linea del tempo e in «Da pagare adesso» di «La mia posizione». Se il credito copre solo una parte, restano tutte.
     * Il caso: Cecilia Angeli, € 1,09 scaduti in tre rate e € 359,28 di credito, nessuna rata in «Da fare per te».
     *
     * **Per gestione** (decisione 1554 (4)): il credito di una gestione toglie solo le scadute della sua, se copre tutto il suo scaduto; ed esce anche la
     * rata non ancora scaduta che il credito della sua gestione copre per intero ({@see self::coperteDalCredito()}): non chiede «Ho fatto il bonifico»,
     * che il server rifiuta, e non c'è niente da fare. Anna Rossi, € 500,00 di credito sull'ordinaria e € 300,00 scaduti sui lavori: le tre rate dei
     * lavori restano.
     *
     * @return list<array<string, mixed>>
     */
    public static function rateDaFare(array $lettura): array
    {
        $coperte = $lettura['coperte'] ?? [];
        $credito = $lettura['credito_per_gestione'] ?? [];
        $scaduto = $lettura['scaduto_per_gestione'] ?? [];

        return array_values(array_filter(self::rateDaPagareAdesso($lettura), function (array $r) use ($coperte, $credito, $scaduto) {
            $g = (int) $r['gestione_id'];
            $scadutoCoperto = ($scaduto[$g] ?? 0) > 0 && ($credito[$g] ?? 0) >= $scaduto[$g];

            return ! isset($coperte[(int) $r['rata_id']]) && ! ($r['_scaduta'] && $scadutoCoperto);
        }));
    }

    /**
     * Le rate da pagare adesso, «insieme» per rata: tutte le scadute non pagate e, per ogni palazzo, la prossima da pagare non ancora scaduta. Non ci
     * sono le rate non ancora emesse né quelle già segnalate e in verifica (non c'è niente da fare). Quella rifiutata dallo studio è «da rivedere».
     * Con `$conInVerifica` ci sono anche le scadute segnalate e in verifica: per lo studio non sono ancora pagate, e «Da pagare adesso» di «La mia
     * posizione» le mostra con la loro segnalazione, così il suo badge e la casella «di cui … scaduto» dicono la stessa cifra.
     *
     * @return list<array<string, mixed>>
     */
    public static function rateDaPagareAdesso(array $lettura, bool $conInVerifica = false): array
    {
        $oggi = $lettura['riepilogo']['alla'];
        $esito = [];
        $prossimaVista = false;
        foreach ($lettura['insieme'] as $r) {
            if (! $r['emessa'] || $r['residuo'] <= 0) {
                continue;
            }
            $scaduta = $r['scadenza'] !== null && $r['scadenza'] < $oggi;
            if ($r['segnalazione'] === 'in_verifica' && (! $conInVerifica || ! $scaduta)) {
                continue;
            }
            if (! $scaduta) {
                if ($prossimaVista) {
                    continue;
                }
                $prossimaVista = true;
            }
            $esito[] = $r + ['_scaduta' => $scaduta];
        }

        return $esito;
    }

    /** La chiave di una riga: la rata e l'unità. */
    private static function chiave(int $rataId, mixed $immobileId): string
    {
        return $rataId . '|' . (int) ($immobileId ?? 0);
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
     * Le rate «insieme», una per rata con le unità sommate: il dovuto, il versato, il resto, il credito, lo stato dalle somme e «pagata il» (il giorno
     * dell'ultimo versamento sulla rata, per una rata pagata).
     *
     * @return list<array<string, mixed>>
     */
    private static function insieme(array $righe, array $versamenti): array
    {
        $ultimo = [];
        foreach ($versamenti as $v) {
            foreach (array_keys($v['rate']) as $rataId) {
                $ultimo[$rataId] = max($ultimo[$rataId] ?? '', $v['giorno']);
            }
        }
        $perRata = [];
        foreach ($righe as $r) {
            $id = $r['_rata_id'];
            if (! isset($perRata[$id])) {
                $perRata[$id] = ['rata_id' => $id, 'numero' => $r['numero'], 'titolo' => $r['titolo'], 'sigla' => $r['sigla'], 'scadenza' => $r['scadenza'],
                    'piano_id' => $r['_piano_id'], 'gestione_id' => $r['_gestione_id'], 'pregresso' => $r['pregresso'], 'emessa' => $r['_emessa'], 'dovuto' => 0, 'versato' => 0, 'residuo' => 0,
                    'credito' => 0, 'scaduta' => false, 'segnalazione' => $r['segnalazione'], 'promemoria' => $r['promemoria'], 'segnalabile' => $r['segnalabile']];
            }
            foreach (['dovuto', 'versato', 'residuo', 'credito'] as $cifra) {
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
     * @return list<array{incasso_id: int, giorno: string, importo: int, rate: array<int, int>, contanti: bool}>
     */
    private static function versamentiDalLibro(int $condominioId, int $anagraficaId, string $oggi): array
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
        if ($perIncasso !== []) {
            $tipi = DB::table('righe_scritture as rs')->join('casse as c', 'c.id', '=', 'rs.cassa_id')
                ->whereIn('rs.scrittura_id', array_keys($perIncasso))->where('rs.tipo_riga', 'dare')
                ->get(['rs.scrittura_id', 'c.tipo'])->groupBy('scrittura_id');
            foreach ($perIncasso as $id => $v) {
                $diQuesto = $tipi->get($id, collect())->pluck('tipo')->unique()->values()->all();
                $perIncasso[$id]['contanti'] = $diQuesto !== [] && $diQuesto === ['contanti'];
            }
        }

        return array_values($perIncasso);
    }

    /**
     * «Bonifico · rata 3», «Contanti · acconto sulla rata 2», «Bonifico · rate 2, I1 e S1» (decisione 1503). La rata del piano principale si chiama con
     * il numero, quella di un altro piano con la sigla; la rata zero è la situazione a inizio gestione.
     */
    private static function descrizioneDelVersamento(array $v, array $lettura): string
    {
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
            $u['gestioni'][$r['gestione_chiave']]['numero_rate']++;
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
    private static function comePagare(array $lettura): ?array
    {
        $condominioId = (int) $lettura['condominio_id'];
        $scelto = ImpostazioniCondominio::query()->where('condominio_id', $condominioId)->value('portale_conto_corrente_id');
        $conto = $scelto === null ? null : self::contiDelCondominio($condominioId)->firstWhere('id', (int) $scelto);
        if ($conto === null || trim((string) $conto->iban) === '') {
            return null;
        }

        return [
            'intestatario' => trim((string) $conto->intestatario) !== '' ? (string) $conto->intestatario : (string) Condominio::query()->whereKey($condominioId)->value('nome'),
            'iban' => self::iban($conto->iban),
            'banca' => trim((string) $conto->istituto) !== '' ? (string) $conto->istituto : null,
            'causale' => self::causale($lettura),
        ];
    }

    /**
     * La causale del bonifico (decisione 1500): il nome della persona, le sue unità e la rata da pagare, con la regola della prossima rata della Casa
     * (la più vecchia emessa con qualcosa da pagare, anche scaduta; mai una non emessa): «Cecilia Angeli, int. 1A, 1B e 1C, rata 3». Senza una rata
     * da pagare, nessuna causale.
     */
    public static function causale(array $lettura): ?string
    {
        $rata = collect($lettura['insieme'])->first(fn (array $r) => $r['emessa'] && $r['residuo'] > 0);
        if ($rata === null) {
            return null;
        }
        $principale = $lettura['info_piani'][$rata['piano_id']]['principale'] ?? false;
        $nomeRata = $rata['numero'] === 0 ? 'situazione a inizio gestione' : 'rata ' . ($principale ? $rata['numero'] : $rata['sigla']);
        $unita = collect($lettura['righe'])->pluck('_immobile')->filter()->unique('id')->sortBy('id')
            ->map(fn (Immobile $i) => trim((string) $i->interno) !== '' ? trim((string) $i->interno) : TelaioDelPortale::nomeUnita($i))->values()->all();
        $parti = [(string) $lettura['anagrafica']->nome];
        if ($unita !== []) {
            $parti[] = 'int. ' . TelaioDelPortale::unisci($unita);
        }
        $parti[] = $nomeRata;

        return implode(', ', $parti);
    }
}
