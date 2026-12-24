<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale;

use App\Enums\NaturaGestione;
use App\Enums\RuoloAnagraficaImmobile;
use App\Helpers\DateHelper;
use App\Helpers\MoneyHelper;
use App\Models\Esercizio;
use App\Models\Gestionale\ChiusuraEsercizio;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestionale\RataQuote;
use App\Models\Gestionale\RigaRiparto;
use App\Models\Gestionale\Subentro;
use App\Models\Gestione;
use App\Services\CalcoloQuoteService;
use App\Services\Gestionale\Debiti\LetturaDebiti;
use App\Services\Gestionale\Esercizi\AggancioDellaGestione;
use App\Services\Riparto\CompetenzaDelPiano;
use App\Services\Riparto\RisolutoreTitolari;
use App\Services\Riparto\RuoloDellaVoce;
use App\Services\Riparto\StagioneDelPiano;
use App\Support\PeriodoCompetenza;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Il consuntivo per persona: la spesa dell'esercizio che tocca a ogni persona, unità per unità e voce per voce, per gestione.
 *
 * Calcolato e non scritto: legge il giornale (`SpesaPerVoceService`) e divide con il motore del riparto
 * (`CalcoloQuoteService::consuntivoPerGestione`), con le tabelle, i titolari e i giorni del preventivo. Positivo = debito.
 *
 * - **Ordinaria**: lo speso per voce dell'esercizio; i tratti del capitolo dai piani dell'esercizio, se li hanno.
 * - **Straordinaria**: lo speso per fattura, con la competenza scritta sulla fattura (una nota di credito collegata, sempre quella
 *   della fattura che rettifica) o il giorno della delibera dei piani attivi dell'esercizio. Se una spesa senza competenza scritta
 *   non ha la delibera, o quei piani ne hanno più d'una con date diverse, la gestione non si calcola e lo dice.
 *
 * La forma: `persone[gestione][anagrafica][immobile] = ['voci' => [conto => centesimi], 'righe' => [...]]` (le righe solo per
 * le persone chieste) e `gestioni[gestione] = ['nome', 'tipo', 'uscite' => [conto => centesimi], 'voci_ferme' => [voce => centesimi],
 * 'diviso_su' => [voce => [conto => centesimi]], 'non_attribuite' => [conto => centesimi], 'motivi' => [conto => [motivo => centesimi]],
 * 'periodi_diversi' => [voce => [nomi dei piani]], 'periodi_diversi_perche' => [voce => titolare|inquilino|titolare_e_inquilino], 'non_calcolabile' => ?string]`. Il conto è quello su cui la voce si divide (il capitolo del
 * piano con le tabelle, o la voce stessa): `diviso_su` dice dove è finita ogni voce del giornale. `uscite` sono le spese che il motore ha diviso;
 * `voci_ferme` le spese delle voci che non si dividono perché due piani dell'esercizio hanno periodi diversi per la voce e un'unità della voce
 * cambia un titolare, o un inquilino che nella voce ha una parte (`periodi_diversi` dice i piani, `periodi_diversi_perche` che cosa è cambiato): stanno anche fra le non attribuite, con il motivo, e non fra le uscite, che il
 * controllo per unità divide sulle tabelle. Per ogni conto le uscite più le voci ferme sono la somma delle persone più le non attribuite, al
 * centesimo (la spesa delle persone senza togliere il già versato dell'unità).
 *
 * **Il conguaglio e il saldo**, alla data della lettura (la fine dell'esercizio, o oggi se l'esercizio non è finito). Per ogni persona e
 * unità, oltre alle voci:
 * - `a`: la spesa delle voci, con il già versato **dell'unità** che i piani dell'esercizio hanno usato tolto dalla spesa dell'unità prima
 *   di dividerla fra i suoi titolari (in proporzione alla parte di ognuno, cioè ai giorni): `gia_versato_unita` dice quanto;
 * - `personali`: le spese per singole unità non ancora chieste da un piano, riga di fattura per riga, a chi era titolare di diritto reale il
 *   giorno della fattura (o il primo giorno della competenza scritta sulla fattura); `di_cui_esercizi_prima`;
 * - `b`: quanto i piani dell'esercizio le chiedono, emesse o no: la spesa delle quote meno la loro parte personale (`quote`, `di_cui_non_emesse`),
 *   le coppie dei passaggi dell'esercizio (`coppie`), la cifra regolata fra le parti letta dal registro del passaggio, per la rinuncia, il
 *   conguaglio annullato e «non scritto» (`regolato`), il già versato della persona che i piani hanno tolto (`gia_versato_persona`); `totale`;
 * - `conguaglio` = a + personali − b: una proposta, calcolata e non scritta;
 * - `posizione`: la posizione sul giornale alla data (le rate emesse, residuo meno credito, rata 0 compresa; le righe su rate non ancora
 *   emesse; gli anticipi), per le gestioni dell'esercizio; `fuori_dalle_rate`: i saldi dell'esercizio non ancora in un piano (le coppie
 *   comprese) e il pregresso delle quote non ancora emesse;
 * - `saldo` = posizione + fuori dalle rate + conguaglio;
 * - `non_disponibile`: il perché, quando un passaggio dell'unità è regolato fra le parti e la cifra non è nel registro, o un piano dell'esercizio
 *   senza il dettaglio del riparto non si ricostruisce; allora `conguaglio`, `saldo` e `b.totale` sono nulli;
 * - `gia_versato_non_usato`: il già versato registrato per le voci delle gestioni dell'esercizio che i piani dell'esercizio non hanno usato,
 *   l'eccedenza compresa, registrato per questo esercizio (`questo_esercizio`) o per tutti (`tutti_gli_esercizi`): quello della persona resta
 *   suo, quello dell'unità va una volta sola ai titolari di diritto reale alla data, per quota (mai all'inquilino), ma solo se nell'esercizio
 *   l'unità non ha cambiato titolare di diritto reale, né inquilino in una gestione dove l'inquilino paga una parte (i cambi con la regola del
 *   motore: una riga scritta a metà anno senza un predecessore non è un cambio): dopo un cambio non va sul foglio di nessuno, la gestione lo tiene
 *   in `gia_versato_da_decidere` e la riga in `gia_versato_da_decidere` con il perché, `gia_versato_da_decidere_perche` (`titolare`, `inquilino`,
 *   `titolare_e_inquilino`): a chi va lo decide l'amministratore. Spiega e basta, non entra nel conguaglio; che cosa farne lo decide la chiusura;
 * - `avviso_anno_prima`: quando la persona ha sulla stessa unità un saldo iniziale scritto a mano con l'origine dichiarata in un altro esercizio,
 *   applicato o no, **e** una posizione aperta di altre gestioni o spese personali di esercizi prima non ancora chieste (una delle due cifre
 *   diversa da zero, con il suo segno): la frase per l'amministratore con le cifre, e le cifre. Nessuna
 *   cifra si toglie: se il saldo scritto a mano comprende la rata o la spesa dell'anno prima, la stessa cifra conta due volte, e lo controlla
 *   l'amministratore. Sta sulla riga della gestione che ha il saldo.
 * Per gestione, in più: `passaggi` (come è regolato ognuno), `personali_aperte` (le anticipazioni per unità del giornale),
 * `gia_versato_non_tolto` (il già versato dell'unità che nessuna persona dell'unità ha sulla voce).
 *
 * **Da altre gestioni e da esercizi prima** (`da_altre_gestioni`), una riga per persona e unità che non è di nessuna gestione dell'esercizio: la
 * posizione alla data nelle gestioni che l'esercizio non ha (una rata dell'anno prima non ancora pagata, una riga senza gestione) e le spese
 * personali non chieste scritte su quelle gestioni; il loro conguaglio (le sole spese personali) e il loro saldo. Il saldo della persona è la
 * somma delle sue righe delle gestioni e di questa: non dipende dall'ordine in cui le gestioni sono state create.
 *
 * Con l'opzione `per_tabella`, per ogni gestione anche la spesa per persona, unità e tabella millesimale (`per_tabella`), con le tabelle, i
 * millesimi delle unità e il ruolo di ognuno: la stampa del consuntivo per tabella.
 *
 * **La competenza scritta sulla fattura dell'ordinaria**: dove la fattura la dice, la sua spesa va a chi era titolare in quei giorni (tagliati
 * sull'esercizio), altrimenti il capitolo e i giorni; la riga dice ogni spesa così e la parte della persona (`competenze_scritte`, anche zero).
 *
 * **L'opera straordinaria**: finché la data di fine della gestione è vuota o dopo l'esercizio, l'opera è in corso: la gestione dice lo speso (dal suo
 * inizio) e il chiesto (`in_corso`) e non propone: le righe hanno `in_corso`, nessuna spesa dell'opera, nessuna quota, e il conguaglio sono le sole
 * spese personali. Con la data di fine dentro l'esercizio il conguaglio è sull'intera gestione: le spese e le quote di tutti i suoi esercizi fino a
 * questo, con le coppie e i passaggi; `opera_finita` dice le spese degli esercizi prima. `speso` è lo speso dell'esercizio della gestione. In un
 * esercizio dopo quello della fine (`finita_prima`) le spese dell'opera scritte lì si conguagliano lì, da sole: senza quote né coppie, che sono nel
 * conguaglio dell'opera.
 *
 * **Le quote contro il riparto** (`riparto_per_unita`, per gestione): per i piani con le righe del riparto, la spesa delle quote di ogni unità è la
 * somma delle sue righe; dove non torna, il conguaglio delle righe di quell'unità non è disponibile, con il perché.
 *
 * **Le spese personali per unità** (`personali_per_unita`): non chieste, di giorni senza un titolare, chieste con rate non emesse, contro le
 * anticipazioni aperte; `personali_non_calcolabili` (unità => i perché) dice le unità di un piano dell'esercizio senza il dettaglio del riparto che
 * non si ricostruisce, dove la parte personale delle quote non si sa (Coda 681).
 */
class ConsuntivoPerPersona
{
    public function __construct(
        private readonly SpesaPerVoceService $spese = new SpesaPerVoceService(),
    ) {}

    /**
     * @param  list<int>  $righePer  le persone di cui tenere le righe di spiegazione
     * @return array{persone: array<int, array<int, array<int, array{voci: array<int,int>, righe: list<array<string,mixed>>}>>>, gestioni: array<int, array<string,mixed>>}
     */
    public function perEsercizio(Esercizio $esercizio, array $righePer = [], ?string $alla = null, bool $perTabella = false): array
    {
        $oggi = DateHelper::oggiUtente();
        $fine = $esercizio->data_fine === null ? $oggi : substr((string) $esercizio->data_fine, 0, 10);
        $alla ??= min($fine, $oggi);
        $pianiIds = [];
        $pianiPer = [];
        $dalPer = [];
        $eserciziPer = [];
        $inCorso = [];
        $dopoLaFine = [];
        $pianiDopo = [];
        $stagioni = [];
        $gestioni = Gestione::join('esercizio_gestione as eg', 'eg.gestione_id', '=', 'gestioni.id')
            ->where('eg.esercizio_id', $esercizio->id)
            ->orderBy('gestioni.id')
            ->get(['gestioni.*']);
        $speso = $this->spese->perEsercizio($esercizio);
        $competenza = app(CompetenzaDelPiano::class);

        // L'esercizio della lettura: lo leggono i controlli che dividono la spesa sulle tabelle (CU), con i millesimi di quell'anno (Coda 956).
        $risultato = ['persone' => [], 'gestioni' => [], 'esercizio_id' => (int) $esercizio->id];
        $dedotti = [];
        foreach ($gestioni as $gestione) {
            $voci = DB::table('conti')->join('piani_conti as pc', 'pc.id', '=', 'conti.piano_conto_id')
                ->where('pc.gestione_id', $gestione->id)->pluck('conti.id')->map(fn ($id) => (int) $id)->all();
            $straordinaria = NaturaGestione::daStringa($gestione->tipo) === NaturaGestione::Straordinaria;
            // I piani del riparto: il piano degli addebiti a singole persone non è una quota chiesta con le rate (B). Un contributo addebitato
            // resta nella posizione della persona, e la scheda lo dice accanto alle spese non attribuite; preso qui, si toglierebbe dal conguaglio
            // e si chiederebbe due volte.
            $piani = PianoRate::where('gestione_id', $gestione->id)->delRiparto()->orderBy('id')->get();
            // L'opera di una straordinaria: in corso, o finita in questo esercizio con i suoi esercizi; null, l'esercizio da solo.
            // Una stagione (Coda 984, decisioni 1282 e 1283) si comporta allo stesso modo: in corso non propone, finita si conguaglia una volta sola sui suoi
            // esercizi, finita prima conguaglia da sole le spese scritte dopo. Cambia come si divide, non come si legge.
            $stagione = $straordinaria ? null : StagioneDelPiano::stato($gestione, $esercizio);
            $opera = $straordinaria ? $this->opera($gestione, $esercizio) : ($stagione === null ? null : $this->comeUnaOpera($stagione));
            $suoiEsercizi = $opera['esercizi'] ?? [$esercizio];
            $suoiIds = array_map(fn (Esercizio $e) => (int) $e->id, $suoiEsercizi);
            // Le quote di un'opera finita sono quelle di tutti i suoi piani, anche di un esercizio dopo (la rata a saldo): l'opera si conguaglia una volta. Con
            // il rendiconto approvato un piano nato dopo conta nel suo esercizio (Coda 1038, {@see PianiDellOpera}).
            // Quelle di una stagione solo i piani dei suoi esercizi: una gestione riusata porta anche gli anni già conguagliati (scettico B3).
            $pianiDellOpera = $straordinaria ? new PianiDellOpera($competenza, (int) $gestione->id) : null;
            $pianiDellEsercizio = ($opera['stato'] ?? null) === 'finita' && $stagione === null ? $pianiDellOpera->delRendiconto($piani, $esercizio, $esercizio)
                : $piani->filter(fn (PianoRate $p) => in_array($competenza->esercizioDelPiano($p)?->id, $suoiIds, true))->values();
            $idsDeiPiani = $pianiDellEsercizio->pluck('id')->map(fn ($id) => (int) $id)->all();
            // I piani dell'esercizio senza l'esercizio scritto: il programma lo deduce, e la scheda lo dice.
            foreach ($pianiDellEsercizio as $p) {
                if ($competenza->esercizioDedotto($p)) {
                    $dedotti[$gestione->id][] = ['piano' => (string) $p->nome, 'esercizio' => (string) ($competenza->esercizioDelPiano($p)?->nome ?? '')];
                }
            }

            if (($opera['stato'] ?? null) === 'finita_prima') {
                // L'opera finita in un esercizio prima: il suo conguaglio, con tutte le quote, è nel rendiconto di quell'esercizio. Le spese scritte qui,
                // dopo la fine (la fattura finale che arriva l'anno dopo), si conguagliano qui, da sole: divise alla delibera del primo piano dell'opera,
                // quella che l'ha approvata (non a quella del piano a saldo), senza quote e senza coppie, che sono nel conguaglio dell'opera. Un piano di questo
                // esercizio che quel conguaglio non ha (Coda 1038: il rendiconto era già approvato) conta qui, con le coppie dei passaggi di quest'anno.
                $suoiEsercizi = [$esercizio];
                // Per una stagione i piani sono quelli dei suoi esercizi (i capitoli e i tratti di competenza); per un'opera tutti.
                $pianiDellEsercizio = $stagione === null ? $piani->values()
                    : $piani->filter(fn (PianoRate $p) => in_array((int) ($competenza->esercizioDelPiano($p)?->id ?? 0), array_map(fn (Esercizio $e) => (int) $e->id, $stagione['tutti']), true))->values();
                $idsDeiPiani = $pianiDellOpera === null ? [] : $pianiDellOpera->delRendiconto($piani, $opera['della_fine'], $esercizio)
                    ->pluck('id')->map(fn ($id) => (int) $id)->all();
                $dopoLaFine[$gestione->id] = $idsDeiPiani === [];
                if ($stagione === null && $idsDeiPiani !== []) {
                    $pianiDopo[$gestione->id] = $piani->whereIn('id', $idsDeiPiani)->values()->all();
                }
            }
            if (($opera['stato'] ?? null) === 'in_corso') {
                // L'opera in corso: lo speso e il chiesto, senza proporre; il conguaglio si propone quando l'opera è finita.
                $inCorso[$gestione->id] = true;
                $chiesti = $this->chiestiDaiPiani($esercizio, (int) $gestione->id, $idsDeiPiani, $alla);
                $spesoQui = (int) array_sum(array_column($this->spese->perEsercizioEFattura($esercizio, $voci), 'importo'));
                // Lo speso fino a questo esercizio: per un'opera il cumulato della gestione; per una stagione i soli esercizi della stagione (una gestione
                // riusata ha anche gli anni di prima, che non sono suoi).
                $spesiFin = $stagione === null ? (int) $this->spese->cumulatoDellaGestione((int) $gestione->id, substr((string) $esercizio->data_inizio, 0, 10))['consuntivo']
                    : $this->speseDellaStagione($suoiEsercizi, $voci);
                $risultato['gestioni'][$gestione->id] = ['nome' => (string) $gestione->nome, 'tipo' => (string) $gestione->tipo, 'uscite' => [], 'voci_ferme' => [], 'periodi_diversi_perche' => [], 'diviso_su' => [],
                    'non_attribuite' => [], 'motivi' => [], 'non_calcolabile' => null, 'speso' => $spesoQui, 'competenze_scritte' => [], 'divisioni' => [],
                    // I piani che l'opera o la stagione in corso legge per «chiesti» (tappa 4a, 3.2).
                    'piani' => $idsDeiPiani,
                    'in_corso' => ['spesi' => $spesiFin,
                        'chiesti' => $chiesti, 'speso_esercizio' => $spesoQui, 'data_fine' => $opera['data_fine'],
                        // Con la data di fine dopo l'esercizio: la gestione è legata all'esercizio in cui finisce? Se no, lì il conguaglio non si proporrebbe.
                        'legata_alla_fine' => $opera['data_fine'] === null ? null : $opera['legata_alla_fine']]];
                if (($opera['da_agganciare'] ?? null) !== null) {
                    // L'esercizio in cui finisce c'è già e non ha la gestione: la scheda dice come portarcela. Se non c'è ancora, quando nasce la propone l'apertura.
                    $risultato['gestioni'][$gestione->id]['in_corso']['da_agganciare'] = ['nome' => (string) $opera['da_agganciare']->nome,
                        'anni' => AggancioDellaGestione::anni($opera['da_agganciare']), 'in_corso' => $opera['da_agganciare']->stato === Esercizio::IN_CORSO];
                }
                if ($stagione !== null) {
                    $risultato['gestioni'][$gestione->id]['stagione'] = $this->datiDellaStagione($stagione);
                    $stagioni[$gestione->id] = $this->perLeStagioni($stagione, $suoiEsercizi);
                }
                if ($perTabella) {
                    $risultato['per_tabella'][$gestione->id] = ['righe' => [], 'tabelle' => [], 'millesimi' => [], 'ruoli' => []];
                }

                continue;
            }
            $pianiIds = [...$pianiIds, ...$idsDeiPiani];
            $pianiPer[$gestione->id] = $idsDeiPiani;

            $opzioni = ['righe_per' => $righePer, 'per_tabella' => $perTabella];
            $spesoPrima = 0;
            $periodiDiversi = [];
            if ($straordinaria) {
                // Una spesa senza competenza scritta va al giorno della delibera che ha approvato l'opera, quella del primo piano: la spesa straordinaria è
                // di chi era titolare quando l'assemblea l'ha deliberata; un piano dell'anno dopo la finanzia, non la delibera di nuovo, e le spese degli altri
                // esercizi dell'opera vanno a quella. Nell'esercizio del primo piano contano le delibere dei suoi piani attivi: con date diverse il programma
                // non sceglie (un piano dell'anno dopo, o spento, non lo ferma).
                // Un'opera finita in questo esercizio: le spese di tutti i suoi esercizi.
                $dellOpera = $this->cifreDellOpera($suoiEsercizi, $voci, $pianiDellEsercizio, $competenza);
                $cifre = $dellOpera['cifre'];
                $spesoPrima = (int) array_sum(array_diff_key($dellOpera['speso'], [(int) $esercizio->id => 0]));
                $primaDelibera = $dellOpera['prima'];
                $opzioni['delibere'] = $dellOpera['delibere'];
                // Coda 688 (decisione 623 (4)): quando il giorno dell'opera è quello dei lavori urgenti, il conguaglio lo scrive.
                $giornoDellUrgenza = (new DeliberaDellOpera($competenza))->fraseDellUrgenza($pianiDellEsercizio, $primaDelibera);
                $spesoQui = (int) array_sum(array_column($cifre, 'importo')) - $spesoPrima;
            } elseif ($stagione !== null) {
                // La stagione finita (o le spese scritte dopo la sua fine): ogni esercizio divide le sue spese con i suoi millesimi, sul periodo della stagione
                // intera; si sommano voce per voce. Dopo la fine vale l'esercizio in cui la stagione è finita, per i millesimi e per le letture.
                $dellaFine = $stagione['esercizio_della_fine'];
                $finestraS = $this->perLeStagioni($stagione, $suoiEsercizi)['finestra'];
                $stagioneOpz = ['dal' => $stagione['periodo']->dal->toDateString(), 'al' => $stagione['periodo']->al->toDateString(),
                    'tagli' => array_values(array_map(fn (Esercizio $e) => substr((string) $e->data_fine, 0, 10), array_filter($stagione['tutti'], fn (Esercizio $e) => substr((string) $e->data_fine, 0, 10) < $stagione['periodo']->al->toDateString())))];
                $opzioni['stagione'] = $stagioneOpz;
                $opzioni['letture_di'] = (int) ($stagione['stato'] === 'finita' ? $esercizio->id : ($dellaFine?->id ?? $esercizio->id));
                if ($stagione['stato'] === 'finita_prima' && $dellaFine !== null) {
                    $opzioni['millesimi_di'] = (int) $dellaFine->id;
                }
                $opzioni['capitoli'] = $this->capitoliDellEsercizio($pianiDellEsercizio);
                $esiti = [];
                $cifreDi = [];
                foreach ($suoiEsercizi as $e) {
                    $suo = (int) $e->id === (int) $esercizio->id ? $speso : $this->spese->perEsercizio($e);
                    $cifreE = array_filter(array_intersect_key($suo, array_flip($voci)), fn (int $c) => $c !== 0);
                    $cifreDi[(int) $e->id] = $cifreE;
                    $scritteE = array_values(array_filter($this->spese->perEsercizioEFattura($e, array_keys($cifreE)),
                        fn (array $r) => $r['competenza_dal'] !== null && $r['competenza_al'] !== null && $r['importo'] !== 0));
                    $pianiDiE = $pianiDellEsercizio->filter(fn (PianoRate $p) => (int) ($competenza->esercizioDelPiano($p)?->id ?? 0) === (int) $e->id)->values();
                    // Due piani dello stesso esercizio con periodi diversi per la voce: la voce di quell'esercizio non si divide (come per un esercizio solo).
                    foreach ($this->vociConPeriodiDiversi($pianiDiE, array_keys($cifreE), $e, $finestraS) as $vid => $fermata) {
                        $scritte = (int) array_sum(array_column(array_filter($scritteE, fn (array $r) => (int) $r['conto_id'] === $vid), 'importo'));
                        $periodiDiversi[$vid] = ['piani' => array_values(array_unique([...($periodiDiversi[$vid]['piani'] ?? []), ...$fermata['piani']])),
                            'perche' => $fermata['perche'], 'importo' => ($periodiDiversi[$vid]['importo'] ?? 0) + (int) $cifreE[$vid] - $scritte];
                        if ($scritte === 0) {
                            unset($cifreE[$vid]);
                        } else {
                            $cifreE[$vid] = $scritte;
                        }
                    }
                    $esiti[(int) $e->id] = (new CalcoloQuoteService())->consuntivoPerGestione($gestione, $e, $cifreE, $opzioni + ['competenze_scritte' => $scritteE]);
                    if ((int) $e->id !== (int) $esercizio->id) {
                        $spesoPrima += (int) array_sum($cifreDi[(int) $e->id]);
                    }
                }
                $cifre = $cifreDi[(int) $esercizio->id] ?? [];
                $spesoQui = (int) array_sum($cifre);
                $anniEsiti = $esiti;
            } else {
                $cifre = array_filter(array_intersect_key($speso, array_flip($voci)), fn (int $c) => $c !== 0);
                $opzioni['capitoli'] = $this->capitoliDellEsercizio($pianiDellEsercizio);
                // Le fatture con la competenza scritta: la loro spesa va a chi era titolare in quei giorni, solo dove la fattura la dice.
                $opzioni['competenze_scritte'] = array_values(array_filter($this->spese->perEsercizioEFattura($esercizio, array_keys($cifre)),
                    fn (array $r) => $r['competenza_dal'] !== null && $r['competenza_al'] !== null && $r['importo'] !== 0));
                $spesoQui = (int) array_sum($cifre);
                // Due piani dell'esercizio con periodi diversi per la stessa voce, e un'unità della voce che cambia titolare o inquilino: il programma non
                // sceglie quale periodo vale. La voce non si divide (resta fra le uscite che nessuno paga, con il perché); la spesa con la competenza scritta
                // sulla fattura sì.
                $fermate = $this->vociConPeriodiDiversi($pianiDellEsercizio, array_keys($cifre), $esercizio);
                foreach ($fermate as $vid => $fermata) {
                    $scritte = (int) array_sum(array_column(array_filter($opzioni['competenze_scritte'], fn (array $r) => (int) $r['conto_id'] === $vid), 'importo'));
                    $periodiDiversi[$vid] = $fermata + ['importo' => (int) $cifre[$vid] - $scritte];
                    if ($scritte === 0) {
                        unset($cifre[$vid]);
                    } else {
                        $cifre[$vid] = $scritte;
                    }
                }
            }

            $esito = $stagione !== null && ! $straordinaria ? $this->sommaDegliEsiti($anniEsiti, $suoiEsercizi) : (new CalcoloQuoteService())->consuntivoPerGestione($gestione, $esercizio, $cifre, $opzioni);
            // La voce ferma non passa dal motore: resta fra le uscite che nessuno paga, con il motivo, e si dice in un campo suo. Fra le `uscite` no:
            // sono le spese divise, e il controllo per unità le divide sulle tabelle, dove la voce ferma direbbe che le unità non tornano.
            $ferme = [];
            foreach ($periodiDiversi ?? [] as $vid => $fermata) {
                if ($fermata['importo'] !== 0) {
                    $esito['non_attribuite'][$vid] = ($esito['non_attribuite'][$vid] ?? 0) + $fermata['importo'];
                    $esito['motivi'][$vid]['periodi_diversi'] = ($esito['motivi'][$vid]['periodi_diversi'] ?? 0) + abs($fermata['importo']);
                    $ferme[$vid] = $fermata['importo'];
                }
            }

            foreach ($esito['persone'] as $aid => $perUnita) {
                foreach ($perUnita as $iid => $perVoce) {
                    $risultato['persone'][$gestione->id][$aid][$iid] = ['voci' => $perVoce, 'righe' => []];
                }
            }
            foreach ($esito['righe'] as $riga) {
                if ($riga['anagrafica_id'] !== null && isset($risultato['persone'][$gestione->id][$riga['anagrafica_id']][$riga['immobile_id']])) {
                    $risultato['persone'][$gestione->id][$riga['anagrafica_id']][$riga['immobile_id']]['righe'][] = $riga;
                }
            }
            $risultato['gestioni'][$gestione->id] = [
                'nome' => (string) $gestione->nome,
                'tipo' => (string) $gestione->tipo,
                'uscite' => $esito['uscite'],
                'voci_ferme' => $ferme,
                'diviso_su' => $esito['diviso_su'],
                'non_attribuite' => $esito['non_attribuite'],
                'motivi' => $esito['motivi'],
                'non_calcolabile' => $esito['non_calcolabile'],
                'giorno_dell_urgenza' => $straordinaria ? ($giornoDellUrgenza ?? null) : null,
                // I piani che la lettura conta nelle quote di questa gestione (tappa 4a, 3.2): la regola di quali quote porta il riporto sta qui, in un posto solo.
                'piani' => $idsDeiPiani,
                // Gli esercizi di cui il conguaglio divide le spese: il risultato dell'anno, alla chiusura, usa gli stessi (tappa 4b).
                'esercizi' => array_map(fn (Esercizio $e) => (int) $e->id, array_values($suoiEsercizi)),
                // Lo speso dell'esercizio (di un'opera finita, quello di questo esercizio): la 8.3 lo conta per la gestione che non si calcola.
                'speso' => $spesoQui,
                'competenze_scritte' => $esito['competenze_scritte'],
                // Quante volte il motore ha diviso ogni conto (una per competenza): il controllo per unità ne conta i centesimi del resto.
                'divisioni' => $esito['divisioni'],
                // Le voci divise con le letture di fine anno: i coefficienti del preventivo e le percentuali del consuntivo, per tabella.
                'letture' => $esito['letture'] ?? [],
                // Le voci ferme per i periodi diversi di due piani: i piani, per voce, e che cosa è cambiato nelle unità della voce (`titolare`, `inquilino`,
                // `titolare_e_inquilino`, come `gia_versato_da_decidere_perche`).
                'periodi_diversi' => array_map(fn (array $f) => $f['piani'], $periodiDiversi),
                'periodi_diversi_perche' => array_map(fn (array $f) => $f['perche'], $periodiDiversi),
            ];
            if ($stagione !== null) {
                // I dati nuovi della stagione stanno in campi nuovi della gestione, non dentro `in_corso` e `opera_finita`: le versioni conservate li confrontano interi.
                $risultato['gestioni'][$gestione->id]['stagione'] = $this->datiDellaStagione($stagione);
                $risultato['gestioni'][$gestione->id]['anni'] = $this->anniDellaStagione($anniEsiti, $suoiEsercizi);
                $stagioni[$gestione->id] = $this->perLeStagioni($stagione, $suoiEsercizi);
            }
            if (isset($dopoLaFine[$gestione->id])) {
                $risultato['gestioni'][$gestione->id]['finita_prima'] = ['data_fine' => $opera['data_fine'], 'esercizio' => $opera['esercizio_della_fine'], 'speso_esercizio' => $spesoQui];
                // Coda 1038: se il conguaglio è già in un rendiconto approvato la fine non si sposta più; e per un'opera le rate dei piani che contano qui.
                if ($stagione !== null) {
                    $risultato['gestioni'][$gestione->id]['finita_prima']['approvato'] = $stagione['esercizio_della_fine'] !== null && MillesimiDellEsercizio::approvato($stagione['esercizio_della_fine']);
                } else {
                    $risultato['gestioni'][$gestione->id]['finita_prima'] += ['chiesti' => $this->chiestiDaiPiani($esercizio, (int) $gestione->id, $idsDeiPiani, $alla),
                        'approvato' => $opera['della_fine'] !== null && MillesimiDellEsercizio::approvato($opera['della_fine']), 'legata' => $opera['della_fine'] !== null];
                }
            }
            if (($opera['stato'] ?? null) === 'finita' && count($suoiEsercizi) > 1 && $stagione !== null) {
                // Le coppie dei passaggi degli esercizi prima della fine della stagione (e dei suoi giorni) sono nelle quote della stagione; l'inizio è quello della stagione.
                $prima = array_values(array_filter($suoiEsercizi, fn (Esercizio $e) => (int) $e->id !== (int) $esercizio->id));
                $risultato['gestioni'][$gestione->id]['opera_finita'] = ['data_fine' => $opera['data_fine'], 'spese_esercizi_prima' => $spesoPrima,
                    'esercizi_prima' => array_map(fn (Esercizio $e) => (string) $e->nome, $prima)];
                $dalPer[$gestione->id] = $stagione['periodo']->dal->toDateString();
                $eserciziPer[$gestione->id] = array_map(fn (Esercizio $e) => (int) $e->id, $prima);
            } elseif (($opera['stato'] ?? null) === 'finita' && count($suoiEsercizi) > 1) {
                $prima = array_values(array_filter($suoiEsercizi, fn (Esercizio $e) => (int) $e->id !== (int) $esercizio->id));
                $risultato['gestioni'][$gestione->id]['opera_finita'] = ['data_fine' => $opera['data_fine'], 'spese_esercizi_prima' => $spesoPrima,
                    'esercizi_prima' => array_map(fn (Esercizio $e) => (string) $e->nome, $prima)];
                $dalPer[$gestione->id] = substr((string) $suoiEsercizi[0]->data_inizio, 0, 10);
                $eserciziPer[$gestione->id] = array_map(fn (Esercizio $e) => (int) $e->id, $prima);
            }
            if ($perTabella) {
                $risultato['per_tabella'][$gestione->id] = $esito['per_tabella'];
            }
        }

        foreach ($dedotti as $g => $elenco) {
            $risultato['gestioni'][$g]['piani_dedotti'] = $elenco;
        }

        return $this->conguaglio($risultato, $esercizio, $gestioni->pluck('id')->map(fn ($id) => (int) $id)->all(), $pianiIds, $alla,
            ['piani' => $pianiPer, 'dal' => $dalPer, 'esercizi_prima' => $eserciziPer, 'in_corso' => $inCorso, 'dopo_la_fine' => $dopoLaFine, 'piani_dopo' => $pianiDopo, 'stagioni' => $stagioni]);
    }

    /**
     * Le spese di un esercizio nelle stagioni che continuano oltre la sua fine, divise sul periodo dell'intera stagione, per persona e unità
     * (Coda 984, B2): quello che di una stagione in corso tocca a ognuno in questo esercizio, con i millesimi di questo esercizio. Per la finestra dei
     * millesimi: dentro `MillesimiDellEsercizio::comeSe` il motore legge la fotografia in memoria, perché il lettore dei millesimi lo crea qui dentro.
     * Non tocca il consuntivo conservato e non scrive. Le gestioni che non sono una stagione in corso in questo esercizio non ci sono.
     *
     * @return array<int, array<int, array<int, int>>> gestione => anagrafica => immobile => centesimi (voci sommate)
     */
    public function speseNelleStagioniCheContinuano(Esercizio $esercizio): array
    {
        $esito = [];
        $speso = $this->spese->perEsercizio($esercizio);
        $gestioni = Gestione::join('esercizio_gestione as eg', 'eg.gestione_id', '=', 'gestioni.id')->where('eg.esercizio_id', $esercizio->id)
            ->where('gestioni.tipo', '!=', 'straordinaria')->orderBy('gestioni.id')->get(['gestioni.*']);
        foreach ($gestioni as $gestione) {
            $stagione = StagioneDelPiano::stato($gestione, $esercizio);
            if ($stagione === null || $stagione['stato'] !== 'in_corso') {
                continue;
            }
            $voci = DB::table('conti')->join('piani_conti as pc', 'pc.id', '=', 'conti.piano_conto_id')->where('pc.gestione_id', $gestione->id)->pluck('conti.id')->map(fn ($id) => (int) $id)->all();
            $cifre = array_filter(array_intersect_key($speso, array_flip($voci)), fn (int $c) => $c !== 0);
            if ($cifre === []) {
                continue;
            }
            $scritte = array_values(array_filter($this->spese->perEsercizioEFattura($esercizio, array_keys($cifre)),
                fn (array $r) => $r['competenza_dal'] !== null && $r['competenza_al'] !== null && $r['importo'] !== 0));
            $al = $stagione['periodo']->al->toDateString();
            $opzioni = ['righe_per' => [], 'per_tabella' => false, 'competenze_scritte' => $scritte, 'stagione' => ['dal' => $stagione['periodo']->dal->toDateString(), 'al' => $al,
                'tagli' => array_values(array_map(fn (Esercizio $e) => substr((string) $e->data_fine, 0, 10), array_filter($stagione['tutti'], fn (Esercizio $e) => substr((string) $e->data_fine, 0, 10) < $al)))]];
            $risultato = (new CalcoloQuoteService())->consuntivoPerGestione($gestione, $esercizio, $cifre, $opzioni);
            foreach ($risultato['persone'] as $aid => $perUnita) {
                foreach ($perUnita as $iid => $perVoce) {
                    $esito[(int) $gestione->id][(int) $aid][(int) $iid] = (int) array_sum($perVoce);
                }
            }
        }

        return $esito;
    }

    /**
     * Le spese di un'opera scritte fino a oggi, di tutti i suoi esercizi, divise fra le persone come le dividerà il suo conguaglio: la finestra «Da quando
     * valgono?» le mostra quando i lavori sono ancora in corso (Coda 1039). Senza quote e senza coppie: è la parte della spesa, non un conguaglio.
     *
     * @return array<int, array<int, int>> persona => unità => centesimi
     */
    public function speseDellOperaFinora(Gestione $gestione): array
    {
        $esercizi = $gestione->esercizi()->whereDate('esercizi.data_inizio', '<=', DateHelper::oggiUtente())->orderBy('esercizi.data_inizio')->get()->all();
        $voci = DB::table('conti')->join('piani_conti as pc', 'pc.id', '=', 'conti.piano_conto_id')->where('pc.gestione_id', $gestione->id)->pluck('conti.id')->map(fn ($id) => (int) $id)->all();
        $d = $esercizi === [] ? ['cifre' => []] : $this->cifreDellOpera($esercizi, $voci, PianoRate::where('gestione_id', $gestione->id)->delRiparto()->orderBy('id')->get(), app(CompetenzaDelPiano::class));
        if ($d['cifre'] === []) {
            return [];
        }
        $esito = (new CalcoloQuoteService())->consuntivoPerGestione($gestione, end($esercizi), $d['cifre'], ['righe_per' => [], 'per_tabella' => false, 'delibere' => $d['delibere']]);

        return array_map(fn (array $perUnita) => array_map(fn (array $perVoce) => (int) array_sum($perVoce), $perUnita), $esito['persone']);
    }

    /**
     * Le spese di un'opera negli esercizi dati, fattura per fattura, ognuna con la delibera a cui va se non ha la competenza scritta.
     *
     * @param  list<Esercizio>  $esercizi
     * @param  list<int>  $voci
     * @param  Collection<int, PianoRate>  $piani
     * @return array{cifre: list<array<string, mixed>>, speso: array<int, int>, prima: ?string, delibere: list<string>} `speso` per esercizio
     */
    private function cifreDellOpera(array $esercizi, array $voci, Collection $piani, CompetenzaDelPiano $competenza): array
    {
        [$delibereDi, $prima, $esercizioDelPrimo] = $this->delibereDellOpera($piani, $competenza);
        $cifre = [];
        $speso = [];
        foreach ($esercizi as $e) {
            $sue = $this->spese->perEsercizioEFattura($e, $voci);
            $speso[(int) $e->id] = (int) array_sum(array_column($sue, 'importo'));
            $sueDelibere = (int) $e->id === $esercizioDelPrimo ? ($delibereDi[(int) $e->id] ?? []) : [];
            foreach ($sue as $riga) {
                $cifre[] = $riga + ['delibera' => count($sueDelibere) === 1 ? $sueDelibere[0] : ($sueDelibere === [] ? $prima : null),
                    'delibere_diverse' => count($sueDelibere) > 1];
            }
        }

        return ['cifre' => $cifre, 'speso' => $speso, 'prima' => $prima, 'delibere' => array_values(array_unique(array_merge(...array_values($delibereDi ?: [[]]))))];
    }

    /**
     * Lo stato della stagione nella forma dell'opera, perché il resto del consuntivo la tratti allo stesso modo: in corso non propone, finita si
     * conguaglia sui suoi esercizi, finita prima conguaglia le sole spese scritte dopo (Coda 984).
     *
     * @return array{stato: string, esercizi: list<Esercizio>, data_fine: ?string, legata_alla_fine: bool, esercizio_della_fine: ?string}
     */
    private function comeUnaOpera(array $stagione): array
    {
        return ['stato' => $stagione['stato'], 'esercizi' => $stagione['esercizi'], 'data_fine' => $stagione['data_fine'], 'legata_alla_fine' => $stagione['legata_alla_fine'],
            'esercizio_della_fine' => $stagione['esercizio_della_fine'] === null ? null : (string) $stagione['esercizio_della_fine']->nome];
    }

    /** Lo speso delle voci in tutti gli esercizi della stagione fino a quello dato (una gestione riusata ha anche gli anni di prima, che non sono suoi). */
    private function speseDellaStagione(array $esercizi, array $voci): int
    {
        $tot = 0;
        foreach ($esercizi as $e) {
            $tot += (int) array_sum(array_column($this->spese->perEsercizioEFattura($e, $voci), 'importo'));
        }

        return $tot;
    }

    /** I dati della stagione per chi legge il consuntivo: stato, periodo intero, esercizi (nomi). Campo nuovo della gestione, mai dentro `in_corso` né `opera_finita`. */
    private function datiDellaStagione(array $stagione): array
    {
        return ['stato' => $stagione['stato'], 'dal' => $stagione['periodo']->dal->toDateString(), 'al' => $stagione['periodo']->al->toDateString(),
            'esercizi' => array_map(fn (Esercizio $e) => (string) $e->nome, $stagione['esercizi']), 'esercizio_della_fine' => $stagione['esercizio_della_fine']?->nome];
    }

    /** Per il conguaglio: il periodo della stagione e la finestra (l'esercizio con le date della stagione) con cui contare giorni, inquilini e cambi. */
    private function perLeStagioni(array $stagione, array $esercizi): array
    {
        $ultimo = end($esercizi) ?: null;
        $finestra = null;
        if ($ultimo !== null) {
            $finestra = $ultimo->replicate();
            $finestra->id = $ultimo->id;
            $finestra->exists = true;
            $finestra->data_inizio = $stagione['periodo']->dal->toDateString();
            $finestra->data_fine = $stagione['periodo']->al->toDateString();
        }

        return ['stato' => $stagione['stato'], 'dal' => $stagione['periodo']->dal->toDateString(), 'al' => $stagione['periodo']->al->toDateString(), 'finestra' => $finestra,
            'esercizi_ids' => array_map(fn (Esercizio $e) => (int) $e->id, $stagione['tutti'])];
    }

    /**
     * La parte personale di una coppia viene da un piano di questo esercizio, o di uno degli esercizi prima che questo conguaglia insieme (l'opera e la stagione finite)?
     *
     * @param  array<string,mixed>  $personale  una voce di `coppie_personali`
     * @param  list<int>  $eserciziPrima
     */
    private static function delPianoDi(array $personale, Esercizio $esercizio, array $eserciziPrima): bool
    {
        $suo = $personale['esercizio_id'] ?? null;

        return $suo === null || (int) $suo === (int) $esercizio->id || in_array((int) $suo, array_map('intval', $eserciziPrima), true);
    }

    /** Il passaggio ha preso nel suo conguaglio uno di questi piani. @param list<PianoRate> $piani */
    private static function passaggioDeiPiani(Subentro $sub, array $piani): bool
    {
        foreach ($piani as $piano) {
            if ($piano->presoNelConguaglioDa($sub)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Il passaggio riguarda le rate della stagione? Con la decorrenza dentro la stagione sì. Con la decorrenza **prima** dell'inizio o **dopo** la fine sì, se
     * ha una coppia (o una parte regolata fra le parti) su questa gestione: prima, le rate della stagione erano già di chi vende e la coppia le ha passate a chi
     * compra; dopo, una rata che scade a stagione finita è passata a chi compra e la coppia la rimette a chi ha venduto. Senza contarla il conguaglio
     * rifaceva lo stesso conto, e le due persone pagavano o ricevevano due volte.
     *
     * Una gestione riusata ha anche i piani di una stagione di prima: lì la coppia conta solo se il registro del passaggio ha spostato rate dei piani di questa.
     *
     * @param  array{dal: string, al: string, esercizi_ids: list<int>}  $stagione  `perLeStagioni`
     */
    private static function passaggioDellaStagione(Subentro $sub, int $g, array $stagione): bool
    {
        $decorrenza = substr((string) $sub->decorrenza, 0, 10);
        if ($decorrenza >= $stagione['dal'] && $decorrenza <= $stagione['al']) {
            return true;
        }
        $padre = $sub->subentro_padre_id === null ? $sub : (Subentro::find($sub->subentro_padre_id) ?? $sub);
        $conLaCoppia = DB::table('saldi')->where('subentro_id', $sub->id)->where('gestione_id', $g)->whereNotIn('id', $sub->saldiFuoriDalleQuote() ?: [0])->exists()
            || collect((array) ($padre->registro['regolato_fuori'] ?? []))->contains(fn ($v) => is_array($v) && (int) ($v['gestione_id'] ?? 0) === $g);
        if (! $conLaCoppia) {
            return false;
        }
        $piani = PianoRate::where('gestione_id', $g)->delRiparto()->pluck('esercizio_id', 'id');
        $suoi = $piani->filter(fn ($e) => $e === null || in_array((int) $e, $stagione['esercizi_ids'], true))->keys()->all();
        if (count($suoi) === $piani->count()) {
            return true;
        }
        $rate = collect([...(array) ($sub->registro['quote'] ?? []), ...(array) ($padre->registro['quote'] ?? [])])->pluck('rata_id')->filter()->unique()->values()->all();

        return $rate !== [] && DB::table('rate')->whereIn('id', $rate)->whereIn('piano_rate_id', $suoi)->exists();
    }

    /**
     * Gli esiti del motore, uno per esercizio della stagione, in uno: le cifre delle persone si sommano voce per voce, le uscite e le non attribuite per voce.
     * La somma delle persone fa la spesa dell'intera stagione al centesimo, perché ogni esercizio la fa già.
     *
     * @param  array<int, array<string,mixed>>  $esiti  esercizio => esito del motore
     */
    private function sommaDegliEsiti(array $esiti, array $esercizi): array
    {
        $somma = ['persone' => [], 'uscite' => [], 'diviso_su' => [], 'non_attribuite' => [], 'motivi' => [], 'righe' => [], 'non_calcolabile' => null, 'per_tabella' => null,
            'competenze_scritte' => [], 'divisioni' => [], 'letture' => []];
        foreach ($esiti as $esito) {
            foreach ($esito['persone'] as $aid => $perUnita) {
                foreach ($perUnita as $iid => $perVoce) {
                    foreach ($perVoce as $vid => $cifra) {
                        $somma['persone'][$aid][$iid][$vid] = ($somma['persone'][$aid][$iid][$vid] ?? 0) + $cifra;
                    }
                }
            }
            foreach (['uscite', 'non_attribuite', 'divisioni'] as $k) {
                foreach ($esito[$k] as $vid => $cifra) {
                    $somma[$k][$vid] = ($somma[$k][$vid] ?? 0) + $cifra;
                }
            }
            // voce => conto => centesimi: si sommano i due livelli, non si uniscono le chiavi (la stessa voce nei due anni fa la somma dei due).
            foreach ($esito['diviso_su'] as $vid => $perConto) {
                foreach ((array) $perConto as $cid => $cifra) {
                    $somma['diviso_su'][$vid][$cid] = ($somma['diviso_su'][$vid][$cid] ?? 0) + (int) $cifra;
                }
            }
            foreach ($esito['motivi'] as $vid => $m) {
                foreach ((array) $m as $k => $c) {
                    $somma['motivi'][$vid][$k] = ($somma['motivi'][$vid][$k] ?? 0) + (is_numeric($c) ? $c : 0);
                }
            }
            $somma['righe'] = [...$somma['righe'], ...$esito['righe']];
            $somma['non_calcolabile'] ??= $esito['non_calcolabile'];
            foreach ($esito['competenze_scritte'] as $iid => $perConto) {
                foreach ((array) $perConto as $cid => $c) {
                    if (! isset($somma['competenze_scritte'][$iid][$cid])) {
                        $somma['competenze_scritte'][$iid][$cid] = $c;

                        continue;
                    }
                    $t = &$somma['competenze_scritte'][$iid][$cid];
                    $t['spese'] += $c['spese'];
                    $t['unita'] += $c['unita'];
                    $t['dal'] = min($t['dal'], $c['dal']);
                    $t['al'] = max($t['al'], $c['al']);
                    foreach ($c['persone'] as $aid => $v) {
                        $t['persone'][$aid] = ($t['persone'][$aid] ?? 0) + $v;
                    }
                    unset($t);
                }
            }
            // Le letture sono quelle dell'esercizio in cui la stagione finisce (`letture_di`), uguali in ogni anno: la prima vale per tutti. Quelle di ogni anno
            // sono in `anni`.
            $somma['letture'] = $somma['letture'] + $esito['letture'];
            if ($esito['per_tabella'] !== null) {
                $somma['per_tabella'] = $somma['per_tabella'] === null ? $esito['per_tabella'] : $this->sommaPerTabella($somma['per_tabella'], $esito['per_tabella']);
            }
        }

        return $somma;
    }

    /**
     * Le tabelle della lettura per tabella, sommate fra gli esercizi della stagione: le righe si sommano per persona, unità e tabella (con `[...$a, ...$b]` le
     * chiavi, che sono gli id delle persone, si perdevano e la stampa per tabella leggeva zero), i millesimi sono quelli dell'ultimo anno.
     */
    private function sommaPerTabella(array $a, array $b): array
    {
        foreach ($b['righe'] ?? [] as $aid => $perUnita) {
            foreach ($perUnita as $iid => $perTabella) {
                foreach ($perTabella as $tid => $importo) {
                    $a['righe'][$aid][$iid][$tid] = ($a['righe'][$aid][$iid][$tid] ?? 0) + $importo;
                }
            }
        }
        foreach (['tabelle', 'millesimi', 'ruoli'] as $k) {
            $a[$k] = ($b[$k] ?? []) + ($a[$k] ?? []);
        }

        return $a;
    }

    /**
     * I dati per anno della stagione (Coda 984, scettico A5): per ogni esercizio, le persone e le uscite divise con i suoi millesimi. I totali della
     * gestione sono la loro somma; l'anno dice quanto di ogni cifra viene da quale esercizio.
     *
     * @return array<int, array{nome: string, persone: array, uscite: array<int,int>}>
     */
    private function anniDellaStagione(array $esiti, array $esercizi): array
    {
        $anni = [];
        foreach ($esercizi as $e) {
            $esito = $esiti[(int) $e->id] ?? null;
            if ($esito !== null) {
                // Gli stessi nomi che i dati hanno nel risultato della gestione: chi verifica le quote con i millesimi di quell'anno e chi stampa una riga per anno
                // per tabella li trova qui (Coda 984, A5).
                $anni[(int) $e->id] = ['nome' => (string) $e->nome, 'persone' => $esito['persone'], 'uscite' => $esito['uscite'], 'divisioni' => $esito['divisioni'],
                    'letture' => $esito['letture'], 'competenze_scritte' => $esito['competenze_scritte'], 'per_tabella' => $esito['per_tabella']];
            }
        }

        return $anni;
    }

    /**
     * Quanto chiedono i piani dati per una gestione, senza le spese personali: il «chiesto» di un'opera o di una stagione in corso, e quello dei piani nati
     * dopo il conguaglio approvato di un'opera.
     *
     * @param  list<int>  $piani
     */
    private function chiestiDaiPiani(Esercizio $esercizio, int $gestioneId, array $piani, string $alla): int
    {
        $chiesti = 0;
        foreach ($piani === [] ? [] : app(LetturaDebiti::class)->quoteDeiPianiPerUnita((int) $esercizio->condominio_id, $piani, $alla) as $perGestione) {
            foreach ($perGestione[$gestioneId] ?? [] as $q) {
                $chiesti += $q['spesa'] - $q['personale'];
            }
        }

        return $chiesti;
    }

    /**
     * L'opera di una gestione straordinaria, per l'esercizio: **in corso** finché la data di fine della gestione è vuota o dopo l'esercizio; **finita**
     * quando la data di fine è dentro l'esercizio, e allora il conguaglio è sull'intera gestione, con i suoi esercizi fino a questo (`esercizi`,
     * dal primo); **finita prima** quando la data di fine è prima dell'esercizio: il conguaglio è nel rendiconto dell'esercizio in cui è finita, e qui
     * si conguagliano solo le spese scritte dopo la fine.
     *
     * @return array{stato: string, esercizi: list<Esercizio>, data_fine: ?string, legata_alla_fine?: bool, esercizio_della_fine?: ?string, della_fine?: ?Esercizio, da_agganciare?: ?Esercizio}
     */
    private function opera(Gestione $gestione, Esercizio $esercizio): array
    {
        $fine = $gestione->data_fine === null ? null : substr((string) $gestione->data_fine, 0, 10);
        $inizio = substr((string) $esercizio->data_inizio, 0, 10);
        // Gli esercizi a cui la gestione è legata, in ordine.
        $legati = Esercizio::join('esercizio_gestione as eg', 'eg.esercizio_id', '=', 'esercizi.id')->where('eg.gestione_id', $gestione->id)
            ->orderBy('esercizi.data_inizio')->get(['esercizi.*']);
        $contiene = fn (Esercizio $e) => substr((string) $e->data_inizio, 0, 10) <= $fine && $fine <= substr((string) $e->data_fine, 0, 10);
        if ($fine !== null && $fine < $inizio) {
            $legata = $legati->first($contiene);
            $della = $legata ?? Esercizio::where('condominio_id', $esercizio->condominio_id)->get()->first($contiene);

            // `della_fine`: solo un esercizio che ha la gestione conta i suoi piani ({@see PianiDellOpera}).
            return ['stato' => 'finita_prima', 'esercizi' => [], 'data_fine' => $fine, 'esercizio_della_fine' => $della === null ? null : (string) $della->nome, 'della_fine' => $legata];
        }
        $esercizi = $legati->filter(fn (Esercizio $e) => substr((string) $e->data_inizio, 0, 10) <= $inizio && (int) $e->id !== (int) $esercizio->id)->values()
            ->push($esercizio)->all();

        $legata = $fine !== null && $legati->contains($contiene);

        return ['stato' => $fine === null || $fine > substr((string) $esercizio->data_fine, 0, 10) ? 'in_corso' : 'finita', 'esercizi' => $esercizi, 'data_fine' => $fine,
            'legata_alla_fine' => $legata, 'da_agganciare' => $fine === null || $legata ? null : Esercizio::where('condominio_id', $esercizio->condominio_id)->get()->first($contiene)];
    }

    /**
     * Le delibere dei piani attivi di un'opera, per esercizio del piano; la prima (del primo piano: quello con la delibera più vecchia, a parità il numero più
     * basso, non quello scritto per primo), quella che ha approvato l'opera e che vale per le spese degli altri esercizi dell'opera; e l'esercizio del primo piano.
     *
     * @return array{0: array<int, list<string>>, 1: ?string, 2: ?int}
     */
    private function delibereDellOpera($piani, CompetenzaDelPiano $competenza): array
    {
        // La regola sta in un posto solo (§16 del progetto della 1.12.0-beta.13): la chiamano anche gli addebiti.
        return (new DeliberaDellOpera($competenza))->delibere($piani);
    }

    /**
     * Aggiunge alla spesa delle voci il già versato, le spese personali, le quote dei piani, la posizione e il saldo (vedi la classe).
     *
     * @param array{piani?: array<int, list<int>>, dal?: array<int,string>, esercizi_prima?: array<int, list<int>>, in_corso?: array<int,bool>, dopo_la_fine?: array<int,bool>, piani_dopo?: array<int, list<PianoRate>>} $opere
     *        per gestione: i piani delle quote, e per un'opera finita su più esercizi il primo giorno e gli esercizi prima; le opere in corso; le opere
     *        finite in un esercizio prima, con le spese scritte qui: vero se sono senza quote né coppie, falso se un loro piano conta qui (Coda 1038), e quei piani
     */
    private function conguaglio(array $risultato, Esercizio $esercizio, array $gestioniIds, array $pianiIds, string $alla, array $opere = []): array
    {
        $condominioId = (int) $esercizio->condominio_id;
        $lettura = app(LetturaDebiti::class);
        $quote = $lettura->quoteDeiPianiPerUnita($condominioId, $pianiIds, $alla);
        $nelleGestioni = array_flip($gestioniIds);
        $inCorso = $opere['in_corso'] ?? [];
        $dopoLaFine = $opere['dopo_la_fine'] ?? [];
        $ripartoNon = [];
        foreach ($this->quoteControRiparto($condominioId, $quote, $opere['piani'] ?? [], $alla) as $g => $controllo) {
            $risultato['gestioni'][$g]['riparto_per_unita'] = $controllo;
            foreach ($controllo['non_tornano'] as $iid => $f) {
                $ripartoNon[$g][$iid] = 'Le quote dei piani su questa unità ('.self::euro($f['quote']).') non sono il riparto registrato ('.self::euro($f['riparto'])
                    .'): il piano è cambiato dopo il riparto, per esempio una tabella. Il conguaglio di questa unità non si calcola.';
            }
        }

        // La posizione delle gestioni dell'esercizio, e quella delle altre (l'ordinaria dell'anno prima non ancora riportata, una riga senza
        // gestione), per persona e unità: la riga «da altre gestioni e da esercizi prima».
        $posizioni = [];
        $altre = [];
        foreach ($lettura->posizioniPerUnita($condominioId, $alla) as $aid => $perGestione) {
            foreach ($perGestione as $g => $perUnita) {
                foreach ($perUnita as $iid => $cifra) {
                    if (isset($nelleGestioni[$g])) {
                        $posizioni[$aid][$g][$iid] = $cifra;
                    } else {
                        $altre[$aid][$iid] = ($altre[$aid][$iid] ?? 0) + $cifra;
                    }
                }
            }
        }
        // Le anticipazioni aperte per unità; quelle di una gestione fuori dall'esercizio a parte (`0`).
        $aperte = [];
        foreach ($lettura->anticipazioniPerUnita($condominioId, $alla) as $g => $perUnita) {
            foreach ($perUnita as $iid => $cifra) {
                $dove = isset($nelleGestioni[$g]) ? $g : 0;
                $aperte[$dove][$iid] = ($aperte[$dove][$iid] ?? 0) + $cifra;
            }
        }

        // Il già versato che i piani dell'esercizio hanno tolto: le righe `netting` del riparto, della persona e dell'unità.
        $versatoPersona = [];
        $versatoUnita = [];
        $usato = [];
        $toltoDaiPiani = [];
        foreach (DB::table('righe_riparto as rr')->join('piani_rate as p', 'p.id', '=', 'rr.piano_rate_id')
            ->whereIn('rr.piano_rate_id', $pianiIds)->where('rr.tipo', RigaRiparto::TIPO_NETTING)
            ->get(['p.gestione_id', 'rr.anagrafica_id', 'rr.immobile_id', 'rr.conto_id', 'rr.importo', 'rr.riga_descrizione']) as $r) {
            $g = (int) $r->gestione_id;
            $dellaPersona = $r->riga_descrizione === CalcoloQuoteService::NETTING_DELLA_PERSONA;
            if ($dellaPersona) {
                $versatoPersona[$g][(int) $r->anagrafica_id][(int) $r->immobile_id] = ($versatoPersona[$g][(int) $r->anagrafica_id][(int) $r->immobile_id] ?? 0) - (int) $r->importo;
            } else {
                $versatoUnita[$g][(int) $r->conto_id][(int) $r->immobile_id] = ($versatoUnita[$g][(int) $r->conto_id][(int) $r->immobile_id] ?? 0) - (int) $r->importo;
            }
            $chi = $dellaPersona ? (int) $r->anagrafica_id : 0;
            $usato[$g][(int) $r->immobile_id][$chi] = ($usato[$g][(int) $r->immobile_id][$chi] ?? 0) - (int) $r->importo;
            $toltoDaiPiani[$g][(int) $r->immobile_id][$chi][(int) $r->conto_id] = ($toltoDaiPiani[$g][(int) $r->immobile_id][$chi][(int) $r->conto_id] ?? 0) - (int) $r->importo;
        }
        // La cifra di oggi, non quella che i piani hanno tolto (Coda 1258): dove il già versato è sceso dopo, la differenza la chiede il conguaglio.
        foreach ($this->giaVersatoNonPiuRegistrato($esercizio, $toltoDaiPiani, $opere['esercizi_prima'] ?? []) as [$g, $iid, $chi, $conto, $cents]) {
            if ($chi === 0) {
                $versatoUnita[$g][$conto][$iid] -= $cents;
            } else {
                $versatoPersona[$g][$chi][$iid] -= $cents;
            }
        }
        // Il già versato non usato: quello della persona resta suo; quello dell'unità va una volta sola, ai titolari di diritto reale alla data, per
        // quota (mai all'inquilino), nell'ordine della catena del saldo pregresso della gestione (ordinaria: prima l'usufruttuario; straordinaria:
        // prima il nudo proprietario); senza un titolare quel giorno resta della gestione.
        $nonUsato = [];
        $nonUsatoSenzaTitolare = [];
        $daDecidere = [];
        $titolariNonUsato = app(RisolutoreTitolari::class);
        $daDividere = $this->giaVersatoNonUsato($esercizio, $usato, $opere['esercizi_prima'] ?? []);
        // Dopo un cambio nell'esercizio il già versato dell'unità non usato non va sul foglio di nessuno: a chi va lo decide l'amministratore. Un cambio
        // di titolare di diritto reale in ogni gestione; un cambio d'inquilino solo nelle gestioni dove l'inquilino paga una parte, perché il
        // contributo dell'unità non dice chi l'ha versato, e lì può essere denaro dell'inquilino che esce (un anticipo delle spese a suo carico).
        // Ogni gestione guarda il suo periodo: una stagione, i giorni dell'intera stagione (Coda 984, punto C dell'inventario); le altre, l'esercizio.
        $deiCambi = [];
        $cambiDi = function (int $g) use (&$deiCambi, $esercizio, $opere, $daDividere, $pianiIds): array {
            $f = ($opere['stagioni'][$g]['finestra'] ?? null) ?? $esercizio;
            $chiave = substr((string) $f->data_inizio, 0, 10).'/'.substr((string) $f->data_fine, 0, 10);
            if (! isset($deiCambi[$chiave])) {
                $cambiano = $this->unitaCheCambiano($f);
                $conInquilino = array_keys(array_filter($cambiano, fn (array $ruoli) => isset($ruoli[RuoloAnagraficaImmobile::INQUILINO->value])));
                $deiCambi[$chiave] = [$cambiano, $conInquilino === [] ? [] : $this->partiDellInquilino($conInquilino, $pianiIds, array_keys($daDividere), $f)['per_gestione']];
            }

            return $deiCambi[$chiave];
        };
        $perche = [];
        $tipi = $daDividere === [] ? [] : DB::table('gestioni')->whereIn('id', array_keys($daDividere))->pluck('tipo', 'id')->all();
        foreach ($daDividere as $g => $perUnita) {
            [$cambiano, $inquilinoPaga] = $cambiDi((int) $g);
            $ordine = self::ordineDeiTitolari($tipi[$g] ?? null);
            foreach ($perUnita as $iid => $perChi) {
                foreach ($perChi as $chi => $ambiti) {
                    $destinatari = $chi !== 0 ? [$chi => 1.0] : $this->titolariDiDirittoReale($titolariNonUsato, (int) $iid, $alla, $ordine);
                    if ($destinatari === []) {
                        $nonUsatoSenzaTitolare[$g][$iid] = ($nonUsatoSenzaTitolare[$g][$iid] ?? 0) + $ambiti['questo_esercizio'] + $ambiti['tutti_gli_esercizi'];

                        continue;
                    }
                    $cambio = $chi === 0 ? self::cambioDellUnita($cambiano[(int) $iid] ?? [], isset($inquilinoPaga[$g][(int) $iid])) : null;
                    if ($cambio !== null) {
                        $daDecidere[$g][$iid] = ($daDecidere[$g][$iid] ?? 0) + $ambiti['questo_esercizio'] + $ambiti['tutti_gli_esercizi'];
                        $perche[$g][$iid] = $cambio;

                        continue;
                    }
                    foreach ($ambiti as $ambito => $importo) {
                        foreach (MoneyHelper::ripartisciPerQuote($importo, $destinatari) as $aid => $parte) {
                            $nonUsato[$g][$aid][$iid][$ambito] = ($nonUsato[$g][$aid][$iid][$ambito] ?? 0) + $parte;
                        }
                    }
                }
            }
        }

        // I saldi dell'esercizio: le coppie dei passaggi (in B) e quelli non ancora in un piano (fuori dalle rate). In B solo le righe del conguaglio del
        // passaggio: l'arretrato passato agli eredi (con gli addebiti del defunto) e i giorni di un anno già approvato («Pareggia i giorni», «Passano agli
        // eredi») portano da uno all'altro ciò che è rimasto aperto, non rate dell'esercizio, e in B il conguaglio li renderebbe a chi li ha presi (Code 1215
        // e 1216, `Subentro::saldiFuoriDalleQuote()`). Restano fuori dalle rate finché un piano non le prende.
        $coppie = [];
        $liberi = [];
        // I saldi scritti a mano con l'origine dichiarata in un altro esercizio, applicati o no, per gestione, persona e unità: se la stessa persona ha
        // anche rate o spese personali aperte di esercizi prima, la stessa cifra può essere nelle due (l'avviso sulla riga).
        $conOrigine = [];
        // Una coppia di passaggio (`subentro_id`) appartiene all'esercizio da cui viene (`esercizio_origine_id`), se c'è, altrimenti a quello dove è scritta:
        // la vendita del 15/06/2026 registrata il 10/05/2027 la scrive nel 2027, ma è una cifra del conguaglio 2026 (tappa 4a, 3.9). Nell'altro esercizio non
        // entra in B, né la sua parte personale. Come cifra da incassare (`liberi`, fuori dalle rate) resta contata anche dove è scritta, perché «saldo =
        // posizione + fuori + conguaglio» sia vero in tutti e due.
        $saldiDellEsercizio = DB::table('saldi')->where('condominio_id', $condominioId)->whereIn('gestione_id', $gestioniIds)->whereNotNull('anagrafica_id')
            ->where(fn ($q) => $q->where('esercizio_id', $esercizio->id)->orWhere(fn ($o) => $o->whereNotNull('subentro_id')->where('esercizio_origine_id', $esercizio->id)))
            ->get(['id', 'anagrafica_id', 'immobile_id', 'gestione_id', 'subentro_id', 'saldo_iniziale', 'is_applicato', 'esercizio_id', 'esercizio_origine_id', 'chiusura_id']);
        $fuoriDalleQuote = Subentro::righeFuoriDalleQuote($saldiDellEsercizio->pluck('subentro_id')->all());
        // Una stagione conta le coppie dei passaggi che riguardano le sue rate (Coda 984): anche una vendita di prima dell'inizio o di dopo la fine, se ha
        // spostato rate della stagione; non quella che riguarda le rate di un'altra stagione della stessa gestione. Lo stesso dopo la fine di un'opera (Coda
        // 1038): conta la coppia del passaggio che ha preso un piano contato qui, non quella delle rate già conguagliate con l'opera.
        $fuori = [];
        $fuoriStagione = function (int $g, ?int $subentroId) use (&$fuori, $opere): bool {
            if ($subentroId === null || (! isset($opere['stagioni'][$g]) && ! isset($opere['piani_dopo'][$g]))) {
                return false;
            }

            return $fuori[$g][$subentroId] ??= ($sub = Subentro::find($subentroId)) !== null && ! (isset($opere['stagioni'][$g])
                ? self::passaggioDellaStagione($sub, $g, $opere['stagioni'][$g]) : self::passaggioDeiPiani($sub, $opere['piani_dopo'][$g]));
        };
        $liberiContati = [];
        $coppieSue = collect();
        $dellEsercizioDi = self::diChiEraLaCoppia($saldiDellEsercizio);
        foreach ($saldiDellEsercizio as $r) {
            $k = [(int) $r->gestione_id, (int) $r->anagrafica_id, (int) $r->immobile_id];
            $scrittaQui = (int) $r->esercizio_id === (int) $esercizio->id;
            if ($r->subentro_id !== null && $dellEsercizioDi($r) === (int) $esercizio->id) {
                $coppieSue->push($r);
                if (! isset($fuoriDalleQuote[(int) $r->id]) && ! $fuoriStagione($k[0], (int) $r->subentro_id)) {
                    $coppie[$k[0]][$k[1]][$k[2]] = ($coppie[$k[0]][$k[1]][$k[2]] ?? 0) + (int) $r->saldo_iniziale;
                }
            }
            if (! (bool) $r->is_applicato && ($scrittaQui || $dellEsercizioDi($r) === (int) $esercizio->id)) {
                $liberi[$k[0]][$k[1]][$k[2]] = ($liberi[$k[0]][$k[1]][$k[2]] ?? 0) + (int) $r->saldo_iniziale;
                $liberiContati[(int) $r->id] = true;
            }
            // Il riporto di una chiusura ha l'origine dichiarata per costruzione: non è una cifra scritta a mano che può contare due volte.
            if ($scrittaQui && $r->subentro_id === null && $r->chiusura_id === null && $r->esercizio_origine_id !== null && (int) $r->esercizio_origine_id !== (int) $esercizio->id) {
                $o = &$conOrigine[$k[0]][$k[1]][$k[2]];
                $o ??= ['importo' => 0, 'applicati' => 0, 'esercizi' => []];
                $o['importo'] += (int) $r->saldo_iniziale;
                $o['applicati'] += (bool) $r->is_applicato ? (int) $r->saldo_iniziale : 0;
                $o['esercizi'][(int) $r->esercizio_origine_id] = (int) $r->esercizio_origine_id;
                unset($o);
            }
        }
        // La parte delle coppie che viene da spese di una sola unità (la spesa data a una persona nel piano, o con il periodo scritto sulla fattura): la
        // spesa personale chiesta da un piano non è né in A né nelle quote di B, e la sua parte della coppia nemmeno. Senza, il rendiconto restituiva a chi
        // entra ciò che il passaggio gli ha fatto pagare. Il registro del passaggio la conserva (`coppie_personali`); un passaggio registrato prima non la ha.
        $conCoppia = $coppieSue->filter(fn ($r) => ! isset($fuoriDalleQuote[(int) $r->id]))->pluck('subentro_id')->map(fn ($id) => (int) $id)
            ->unique()->mapWithKeys(fn (int $id) => [$id => array_fill_keys(array_map('intval', $gestioniIds), true)])->all();
        // Un'opera o una stagione finita in questo esercizio conta anche le coppie, e i piani, dei suoi esercizi prima: la loro parte personale si toglie come quella di qui.
        foreach ($opere['esercizi_prima'] ?? [] as $g => $esercizi) {
            $coppiePrima = DB::table('saldi')->where('condominio_id', $condominioId)->whereIn('gestione_id', $gestioniIds)->whereNotNull('anagrafica_id')->whereNotNull('subentro_id')
                ->where(fn ($q) => $q->whereIn('esercizio_id', $esercizi)->orWhereIn('esercizio_origine_id', $esercizi))
                ->get(['id', 'subentro_id', 'esercizio_id', 'esercizio_origine_id']);
            $diChi = self::diChiEraLaCoppia($coppiePrima);
            $fuoriPrima = Subentro::righeFuoriDalleQuote($coppiePrima->pluck('subentro_id')->all());
            foreach ($coppiePrima as $r) {
                if (! isset($fuoriPrima[(int) $r->id]) && in_array($diChi($r), array_map('intval', $esercizi), true)) {
                    $conCoppia[(int) $r->subentro_id][(int) $g] = true;
                }
            }
        }
        foreach (Subentro::whereIn('id', array_keys($conCoppia) ?: [0])->get() as $sub) {
            foreach ((array) ($sub->registro['coppie_personali'] ?? []) as $p) {
                $g = (int) ($p['gestione_id'] ?? 0);
                if (! isset($conCoppia[(int) $sub->id][$g]) || ! self::delPianoDi($p, $esercizio, $opere['esercizi_prima'][$g] ?? []) || $fuoriStagione($g, (int) $sub->id)) {
                    continue;
                }
                $iid = (int) $p['immobile_id'];
                $coppie[$g][(int) $p['anagrafica_entrante_id']][$iid] = ($coppie[$g][(int) $p['anagrafica_entrante_id']][$iid] ?? 0) - (int) $p['importo'];
                $coppie[$g][(int) $p['anagrafica_uscente_id']][$iid] = ($coppie[$g][(int) $p['anagrafica_uscente_id']][$iid] ?? 0) + (int) $p['importo'];
            }
        }
        // Le coppie dei passaggi degli esercizi prima di un'opera finita in questo: le sue quote sono di tutti i suoi esercizi, e le coppie con loro; quelle
        // non ancora in un piano sono anche fuori dalle rate, come le coppie dell'esercizio: nel saldo come nelle quote.
        foreach ($opere['esercizi_prima'] ?? [] as $g => $esercizi) {
            $prima = DB::table('saldi')->where('condominio_id', $condominioId)->where('gestione_id', $g)->whereNotNull('anagrafica_id')->whereNotNull('subentro_id')
                ->where(fn ($q) => $q->whereIn('esercizio_id', $esercizi)->orWhereIn('esercizio_origine_id', $esercizi))
                ->get(['id', 'anagrafica_id', 'immobile_id', 'subentro_id', 'saldo_iniziale', 'is_applicato', 'esercizio_id', 'esercizio_origine_id']);
            $fuoriPrima = Subentro::righeFuoriDalleQuote($prima->pluck('subentro_id')->all());
            $diChi = self::diChiEraLaCoppia($prima);
            foreach ($prima as $r) {
                // Come per l'esercizio: la coppia è dell'esercizio d'origine, se il passaggio decorre lì (tappa 4a, 3.9).
                if (in_array($diChi($r), array_map('intval', $esercizi), true)
                    && ! isset($fuoriPrima[(int) $r->id]) && ! $fuoriStagione((int) $g, (int) $r->subentro_id)) {
                    $coppie[$g][(int) $r->anagrafica_id][(int) $r->immobile_id] = ($coppie[$g][(int) $r->anagrafica_id][(int) $r->immobile_id] ?? 0) + (int) $r->saldo_iniziale;
                }
                if (! (bool) $r->is_applicato && ! isset($liberiContati[(int) $r->id])) {
                    $liberi[$g][(int) $r->anagrafica_id][(int) $r->immobile_id] = ($liberi[$g][(int) $r->anagrafica_id][(int) $r->immobile_id] ?? 0) + (int) $r->saldo_iniziale;
                }
            }
        }

        [$regolato, $passaggi, $nonDisponibile, $comeDi] = $this->passaggi($esercizio, $gestioniIds, $opere['dal'] ?? [], $opere['stagioni'] ?? [], $opere['esercizi_prima'] ?? [], $opere['piani_dopo'] ?? []);
        [$personali, $senzaTitolare, $nonRicostruite, $nonEmessePerUnita, $chiesteDi, $portateTolte] = $this->personali($esercizio, $nelleGestioni, $alla, $opere['stagioni'] ?? []);
        // Le spese personali per unità: non chieste, di giorni senza un titolare, chieste con rate non ancora emesse, contro le anticipazioni aperte. Dove non
        // tornano, una spesa personale non è né da chiedere né in un piano: il controllo delle spese personali e la riga dell'unità lo dicono.
        $personaliPerUnita = [];
        $zero = ['non_chieste' => 0, 'senza_titolare' => 0, 'non_emesse' => 0, 'aperte' => 0];
        foreach ($personali as $perPersona) {
            foreach ($perPersona as $perUnita) {
                foreach ($perUnita as $iid => $sue) {
                    $personaliPerUnita[$iid] ??= $zero;
                    $personaliPerUnita[$iid]['non_chieste'] += (int) array_sum(array_column($sue, 'importo'));
                }
            }
        }
        foreach ([['senza_titolare', $senzaTitolare], ['aperte', $aperte]] as [$chiave, $fonte]) {
            foreach ($fonte as $perUnita) {
                foreach ($perUnita as $iid => $cifra) {
                    if ((int) $iid !== 0) {
                        $personaliPerUnita[$iid] ??= $zero;
                        $personaliPerUnita[$iid][$chiave] += (int) $cifra;
                    }
                }
            }
        }
        foreach ($nonEmessePerUnita as $iid => $cifra) {
            $personaliPerUnita[$iid] ??= $zero;
            $personaliPerUnita[$iid]['non_emesse'] += (int) $cifra;
        }
        // Le spese personali già portate da una chiusura (tappa 4a, 3.8): non sono più da chiedere, ma sul giornale restano aperte finché la 4b non lo muove,
        // e il controllo CA le conta fra le spese dette. La chiave c'è solo dove c'è qualcosa, così le cifre di un esercizio senza chiusure non cambiano.
        foreach ($portateTolte as $iid => $cifra) {
            $personaliPerUnita[$iid] ??= $zero;
            $personaliPerUnita[$iid]['portate'] = $cifra;
        }
        $personaliPerUnita = array_filter($personaliPerUnita, fn (array $u) => $u !== $zero);
        // Coda 681 (1.12.0-beta.14): le unità di un piano dell'esercizio senza il dettaglio del riparto che non si ricostruisce, con il perché. La parte
        // personale delle sue quote non si sa: il controllo delle spese personali le dice non calcolabili, invece di un «torna» o «non torna» a caso.
        $personaliNonCalcolabili = [];
        foreach ($nonRicostruite as $perUnita) {
            foreach ($perUnita as $iid => $motivo) {
                $personaliNonCalcolabili[(int) $iid][$motivo] = $motivo;
            }
        }
        $personaliNonCalcolabili = array_map('array_values', $personaliNonCalcolabili);
        $nonRegistrati = $this->passaggiNonRegistrati($esercizio);
        foreach ($nonRicostruite as $g => $perUnita) {
            foreach ($perUnita as $iid => $motivo) {
                foreach ($quote as $aid => $perGestione) {
                    if (isset($perGestione[$g][$iid])) {
                        $nonDisponibile[$g][$aid][$iid] ??= $motivo;
                    }
                }
            }
        }

        // La riga «da altre gestioni e da esercizi prima», per persona e unità: la posizione e le spese personali non chieste delle gestioni che
        // l'esercizio non ha. Il suo conguaglio sono le sole spese personali (A e B sono delle gestioni dell'esercizio).
        $daAltre = ['persone' => [], 'personali_aperte' => $aperte[0] ?? [], 'personali_senza_titolare' => $senzaTitolare[0] ?? [],
            'totali' => ['posizione' => 0, 'personali' => 0, 'conguaglio' => 0, 'saldo' => 0]];
        $chiaviAltre = [];
        foreach ([$altre, $personali[0] ?? []] as $fonte) {
            foreach ($fonte as $aid => $perUnita) {
                foreach ($perUnita as $iid => $_) {
                    $chiaviAltre[$aid][$iid] = true;
                }
            }
        }
        foreach ($chiaviAltre as $aid => $perUnita) {
            foreach ($perUnita as $iid => $_) {
                $sue = $personali[0][$aid][$iid] ?? [];
                $nonChieste = (int) array_sum(array_column($sue, 'importo'));
                $riga = ['posizione' => $altre[$aid][$iid] ?? 0, 'personali' => ['non_chieste' => $nonChieste,
                    'di_cui_esercizi_prima' => (int) array_sum(array_column(array_filter($sue, fn ($r) => $r['esercizio_prima']), 'importo')), 'righe' => $sue,
                    'chieste' => $chiesteDi[0][$aid][$iid] ?? []]];
                $riga['conguaglio'] = $nonChieste;
                $riga['saldo'] = $riga['posizione'] + $riga['conguaglio'];
                if ($riga['posizione'] === 0 && $nonChieste === 0 && $sue === []) {
                    continue;
                }
                $daAltre['persone'][$aid][$iid] = $riga;
                foreach (['posizione' => $riga['posizione'], 'personali' => $nonChieste, 'conguaglio' => $riga['conguaglio'], 'saldo' => $riga['saldo']] as $k => $v) {
                    $daAltre['totali'][$k] += $v;
                }
            }
        }
        // Quello che la persona ha ancora aperto di esercizi prima, su ogni unità, in due cifre con il loro segno: la posizione delle altre gestioni (anche
        // un credito), e le spese personali nate prima non ancora chieste (anche un rimborso), di altre gestioni o di una gestione dell'esercizio.
        $apertoPrima = [];
        foreach ($daAltre['persone'] as $aid => $perUnita) {
            foreach ($perUnita as $iid => $riga) {
                $apertoPrima[$aid][$iid] = ['posizione' => $riga['posizione'], 'personali' => $riga['personali']['di_cui_esercizi_prima']];
            }
        }
        foreach ($personali as $g => $perPersona) {
            if ($g === 0) {
                continue;
            }
            foreach ($perPersona as $aid => $perUnita) {
                foreach ($perUnita as $iid => $sue) {
                    $prima = (int) array_sum(array_column(array_filter($sue, fn ($r) => $r['esercizio_prima']), 'importo'));
                    if ($prima !== 0) {
                        $apertoPrima[$aid][$iid] ??= ['posizione' => 0, 'personali' => 0];
                        $apertoPrima[$aid][$iid]['personali'] += $prima;
                    }
                }
            }
        }
        $nomiEsercizi = $conOrigine === [] ? [] : Esercizio::where('condominio_id', $condominioId)->pluck('nome', 'id')->all();
        $successioni = $this->successioniConLaPosizioneAgliEredi($esercizio);

        $vuota = ['voci' => [], 'righe' => []];
        $senzaRatePer = [];
        $scelte = null;
        $proposta = null;
        foreach ($gestioniIds as $g) {
            // Una stagione conta inquilini e giorni sul suo periodo intero (Coda 984, scettico M4), le altre gestioni sull'esercizio.
            $finestra = ($opere['stagioni'][$g]['finestra'] ?? null) ?? $esercizio;
            $chiaveFinestra = substr((string) $finestra->data_inizio, 0, 10).'/'.substr((string) $finestra->data_fine, 0, 10);
            $senzaRate = $senzaRatePer[$chiaveFinestra] ??= $this->inquiliniDelleUnita($finestra);
            $scelte ??= $senzaRate === [] ? null : \App\Models\Gestionale\SceltaInquilinoSenzaRate::dellEsercizio((int) $esercizio->id);
            $persone = $risultato['persone'][$g] ?? [];
            // L'inquilino che nei piani dell'esercizio di questa gestione non ha nessuna quota a suo nome sull'unità: la sua parte non si chiede due volte.
            // Come, lo sceglie l'amministratore (`SceltaInquilinoSenzaRate`); prima di salvare vale la proposta. Si sposta prima del già versato dell'unità,
            // che va a chi paga la voce.
            $nascondi = [];
            if (! isset($inCorso[$g]) && $senzaRate !== []) {
                $proposta ??= \App\Models\Gestionale\SceltaInquilinoSenzaRate::proposta($esercizio);
                [$persone, $risultato['gestioni'][$g]['conduttori_senza_rate'], $nascondi] = $this->conduttoriSenzaRate($persone, $g, $quote, $senzaRate, ($scelte ?? [])[$g] ?? [], $proposta, $finestra);
            }
            $chiavi = [];
            foreach ([$persone, $personali[$g] ?? [], $coppie[$g] ?? [], $liberi[$g] ?? [], $regolato[$g] ?? [], $versatoPersona[$g] ?? [], $nonUsato[$g] ?? []] as $fonte) {
                foreach ($fonte as $aid => $perUnita) {
                    foreach ($perUnita as $iid => $_) {
                        $chiavi[$aid][$iid] = true;
                    }
                }
            }
            foreach ([$quote, $posizioni] as $fonte) {
                foreach ($fonte as $aid => $perGestione) {
                    foreach ($perGestione[$g] ?? [] as $iid => $_) {
                        $chiavi[$aid][$iid] = true;
                    }
                }
            }

            // Gli eredi a cui passa il conguaglio del defunto hanno una riga anche in un esercizio prima del decesso, dove non hanno spese né rate.
            $soloEredi = [];
            foreach ($successioni as $x) {
                foreach (array_intersect($x['unita'], array_keys($chiavi[$x['defunto']] ?? [])) as $iid) {
                    foreach (array_keys($x['pesi']) as $erede) {
                        if (! isset($chiavi[$erede][$iid])) {
                            $chiavi[$erede][$iid] = true;
                            $soloEredi[] = [$erede, $iid];
                        }
                    }
                }
            }

            // Il già versato dell'unità, tolto dalla spesa della voce dell'unità prima dei giorni: diviso fra le persone dell'unità in
            // proporzione alla loro parte della voce.
            $tolto = [];
            $nonTolto = [];
            foreach ($versatoUnita[$g] ?? [] as $conto => $perUnita) {
                foreach ($perUnita as $iid => $versato) {
                    $pesi = [];
                    foreach ($persone as $aid => $perImmobile) {
                        if (isset($perImmobile[$iid]['voci'][$conto])) {
                            $pesi[$aid] = (float) max(0, $perImmobile[$iid]['voci'][$conto]);
                        }
                    }
                    if ($pesi === [] || array_sum($pesi) <= 0) {
                        $nonTolto[$iid][$conto] = ($nonTolto[$iid][$conto] ?? 0) + $versato;

                        continue;
                    }
                    foreach (MoneyHelper::ripartisciPerQuote($versato, $pesi) as $aid => $parte) {
                        $persone[$aid][$iid]['voci'][$conto] -= $parte;
                        $tolto[$aid][$iid] = ($tolto[$aid][$iid] ?? 0) + $parte;
                    }
                }
            }

            $totali = ['a' => 0, 'personali' => 0, 'b' => 0, 'conguaglio' => 0, 'posizione' => 0, 'fuori_dalle_rate' => 0, 'saldo' => 0, 'non_disponibili' => 0, 'a_non_disponibili' => 0];
            foreach ($chiavi as $aid => $perUnita) {
                foreach ($perUnita as $iid => $_) {
                    $riga = $persone[$aid][$iid] ?? $vuota;
                    $q = $quote[$aid][$g][$iid] ?? null;
                    // L'opera in corso non propone: le quote, le coppie e la cifra regolata contano quando l'opera è finita, sull'intera gestione. Le spese
                    // scritte dopo la fine di un'opera finita prima non hanno quote né coppie: sono tutte nel conguaglio dell'opera. Le ha se un piano conta qui.
                    $operaInCorso = isset($inCorso[$g]);
                    $senzaCoppie = $operaInCorso || ($dopoLaFine[$g] ?? false);
                    $b = [
                        'quote' => $q === null ? 0 : $q['spesa'] - $q['personale'],
                        'di_cui_non_emesse' => $q === null ? 0 : $q['spesa_non_emessa'] - $q['personale_non_emessa'],
                        'coppie' => $senzaCoppie ? 0 : $coppie[$g][$aid][$iid] ?? 0,
                        'regolato' => $senzaCoppie ? 0 : $regolato[$g][$aid][$iid] ?? 0,
                        'gia_versato_persona' => $versatoPersona[$g][$aid][$iid] ?? 0,
                    ];
                    $riga['in_corso'] = $operaInCorso;
                    $pu = $personaliPerUnita[$iid] ?? null;
                    $riga['personali_non_tornano'] = $pu !== null && $pu['non_chieste'] + $pu['senza_titolare'] + $pu['non_emesse'] + ($pu['portate'] ?? 0) !== $pu['aperte'] ? $pu : null;
                    $riga['passaggio_non_registrato'] = $nonRegistrati[$iid] ?? [];
                    $riga['gia_versato_da_decidere'] = (int) ($daDecidere[$g][$iid] ?? 0);
                    // Che cosa è cambiato nell'unità, per la frase della scheda: `titolare`, `inquilino` o `titolare_e_inquilino`.
                    $riga['gia_versato_da_decidere_perche'] = $perche[$g][$iid] ?? null;
                    // La spesa con la competenza scritta sulla fattura che tocca l'unità, per conto, e la parte della persona (anche zero: quei giorni non
                    // erano suoi), con il primo e l'ultimo giorno e quante spese.
                    $riga['competenze_scritte'] = array_values(array_map(fn (array $c) => ['conto_id' => $c['conto_id'], 'dal' => $c['dal'], 'al' => $c['al'],
                        'spese' => $c['spese'], 'importo' => (int) ($c['persone'][$aid] ?? 0), 'unita' => $c['unita']], $risultato['gestioni'][$g]['competenze_scritte'][$iid] ?? []));
                    $b['totale'] = $b['quote'] + $b['coppie'] + $b['regolato'] + $b['gia_versato_persona'];
                    $sue = $personali[$g][$aid][$iid] ?? [];
                    $riga['a'] = (int) array_sum($riga['voci']);
                    $riga['gia_versato_unita'] = $tolto[$aid][$iid] ?? 0;
                    $riga['gia_versato_non_usato'] = ['questo_esercizio' => $nonUsato[$g][$aid][$iid]['questo_esercizio'] ?? 0,
                        'tutti_gli_esercizi' => $nonUsato[$g][$aid][$iid]['tutti_gli_esercizi'] ?? 0];
                    $riga['personali'] = [
                        'non_chieste' => (int) array_sum(array_column($sue, 'importo')),
                        'di_cui_esercizi_prima' => (int) array_sum(array_column(array_filter($sue, fn ($r) => $r['esercizio_prima']), 'importo')),
                        'righe' => $sue,
                        // Quanto i piani e gli addebiti fino a questo esercizio hanno già chiesto a questa persona su questa unità, riga di fattura per riga
                        // di fattura, anche dove il non chiesto è zero (tappa 4a, 3.8): il riporto della chiusura ne toglie ciò che è stato chiesto dopo la versione.
                        'chieste' => $chiesteDi[$g][$aid][$iid] ?? [],
                        // La parte personale delle quote dei piani dell'esercizio non ancora emesse: chiesta, ma non ancora sul giornale della persona.
                        'chieste_non_emesse' => (int) ($q['personale_non_emessa'] ?? 0),
                    ];
                    $riga['posizione'] = $posizioni[$aid][$g][$iid] ?? 0;
                    $riga['fuori_dalle_rate'] = ($liberi[$g][$aid][$iid] ?? 0) + ($q['riporto_non_emesso'] ?? 0);
                    // Una gestione che non si calcola non propone niente: senza la spesa divisa, A − B direbbe meno tutte le quote.
                    $nonCalcolabile = $risultato['gestioni'][$g]['non_calcolabile'] ?? null;
                    $riga['non_disponibile'] = $nonDisponibile[$g][$aid][$iid] ?? $ripartoNon[$g][$iid]
                        ?? ($nonCalcolabile === null ? null : 'La gestione non si calcola: '.$nonCalcolabile);
                    // Come il passaggio dell'unità entra nelle quote: la coppia, la cifra regolata fra le parti, la parte di un passaggio non scritto.
                    $riga['passaggio'] = $comeDi[$g][$aid][$iid] ?? ($b['coppie'] !== 0 ? 'coppia' : null);
                    $aperto = $apertoPrima[$aid][$iid] ?? ['posizione' => 0, 'personali' => 0];
                    $riga['avviso_anno_prima'] = isset($conOrigine[$g][$aid][$iid]) && ($aperto['posizione'] !== 0 || $aperto['personali'] !== 0)
                        ? $this->avvisoAnnoPrima($conOrigine[$g][$aid][$iid], $aperto, $nomiEsercizi)
                        : null;
                    if ($riga['non_disponibile'] === null) {
                        $riga['b'] = $b;
                        $riga['conguaglio'] = $riga['a'] + $riga['personali']['non_chieste'] - $b['totale'];
                        $riga['saldo'] = $riga['posizione'] + $riga['fuori_dalle_rate'] + $riga['conguaglio'];
                        foreach (['a' => $riga['a'], 'personali' => $riga['personali']['non_chieste'], 'b' => $b['totale'], 'conguaglio' => $riga['conguaglio'], 'posizione' => $riga['posizione'],
                            'fuori_dalle_rate' => $riga['fuori_dalle_rate'], 'saldo' => $riga['saldo']] as $k => $v) {
                            $totali[$k] += $v;
                        }
                    } else {
                        // Senza la cifra regolata (o la parte personale) la riga non ha un conguaglio né un saldo: due cifre false sono peggio di nessuna.
                        $riga['b'] = ['totale' => null] + $b;
                        $riga['conguaglio'] = null;
                        $riga['saldo'] = null;
                        $totali['non_disponibili']++;
                        // La spesa dell'esercizio di una riga non disponibile si conosce: la si dice accanto ai totali, che non la contano.
                        $totali['a_non_disponibili'] += $riga['a'];
                    }
                    // L'inquilino senza rate a cui non resta niente (la sua parte la chiede il condominio a chi ha le rate): nessuna riga.
                    if (isset($nascondi[$aid][$iid]) && $riga['a'] === 0 && $riga['personali']['non_chieste'] === 0 && ($riga['b']['totale'] ?? 0) === 0
                        && $riga['posizione'] === 0 && $riga['fuori_dalle_rate'] === 0 && $riga['non_disponibile'] === null) {
                        unset($risultato['persone'][$g][$aid][$iid]);
                        if (($risultato['persone'][$g][$aid] ?? null) === []) {
                            unset($risultato['persone'][$g][$aid]);
                        }

                        continue;
                    }
                    $risultato['persone'][$g][$aid][$iid] = $riga;
                }
            }

            // Di un'opera in corso il conguaglio non si propone: passa agli eredi quando l'opera è finita, per tutti i suoi esercizi.
            if ($successioni !== [] && (! isset($inCorso[$g]) || isset($opere['stagioni'][$g]))) {
                $risultato['persone'][$g] = $this->passaAgliEredi($risultato['persone'][$g] ?? [], $successioni, $totali);
            }
            foreach ($soloEredi as [$erede, $iid]) {
                $riga = $risultato['persone'][$g][$erede][$iid] ?? null;
                if ($riga !== null && ! isset($riga['agli_eredi']) && $riga['a'] === 0 && ($riga['conguaglio'] ?? 0) === 0 && $riga['posizione'] === 0 && $riga['fuori_dalle_rate'] === 0) {
                    $totali['non_disponibili'] -= $riga['non_disponibile'] === null ? 0 : 1;
                    unset($risultato['persone'][$g][$erede][$iid]);
                    $risultato['persone'][$g] = array_filter($risultato['persone'][$g]);
                }
            }

            unset($risultato['gestioni'][$g]['competenze_scritte']);
            $risultato['gestioni'][$g] = ($risultato['gestioni'][$g] ?? []) + [
                'passaggi' => $passaggi[$g] ?? [],
                'personali_aperte' => $aperte[$g] ?? [],
                'personali_senza_titolare' => $senzaTitolare[$g] ?? [],
                'gia_versato_non_tolto' => $nonTolto,
                'gia_versato_non_usato_senza_titolare' => $nonUsatoSenzaTitolare[$g] ?? [],
                'gia_versato_da_decidere' => $daDecidere[$g] ?? [],
                'totali' => $totali,
            ];
        }
        $risultato['da_altre_gestioni'] = $daAltre;
        // Le spese personali già chieste di chi non ha una riga nel consuntivo (il non chiesto è zero e il resto pure): `[gestione][persona][unità]`, in una
        // chiave a parte per non far nascere righe che oggi non ci sono.
        $risultato['personali_chieste'] = [];
        foreach ($chiesteDi as $g => $perPersona) {
            foreach ($perPersona as $aid => $perUnita) {
                foreach ($perUnita as $iid => $elenco) {
                    $haLaRiga = $g === 0 ? isset($daAltre['persone'][$aid][$iid]) : isset($risultato['persone'][$g][$aid][$iid]);
                    if (! $haLaRiga) {
                        $risultato['personali_chieste'][$g][$aid][$iid] = $elenco;
                    }
                }
            }
        }
        $risultato['alla'] = $alla;
        $risultato['personali_per_unita'] = $personaliPerUnita;
        $risultato['personali_non_calcolabili'] = $personaliNonCalcolabili;
        $risultato['passaggi_non_registrati'] = $nonRegistrati;

        return $risultato;
    }

    /**
     * Le successioni con «Arretrato agli eredi» (decisione 1664), dalla prima: chi è morto, le unità del passaggio con le pertinenze, gli eredi con la quota.
     * Non quelle registrate quando l'esercizio era già approvato: il suo conguaglio era già un saldo del defunto nel nuovo anno, e l'arretrato lo ha già
     * passato agli eredi. Lo stesso per un anno finito prima del decesso e chiuso senza «Approva», con una versione che non l'aveva.
     *
     * @return list<array{defunto: int, unita: list<int>, pesi: array<int, float>}>
     */
    private function successioniConLaPosizioneAgliEredi(Esercizio $esercizio): array
    {
        $fine = substr((string) $esercizio->data_fine, 0, 10);
        $chiusura = ChiusuraEsercizio::dellEsercizio((int) $esercizio->id);
        $chiusoSenza = $chiusura === null && $esercizio->chiusoAllaScrittura();

        return Subentro::conLaPosizioneAgliEredi((int) $esercizio->condominio_id)
            ->reject(fn (Subentro $s) => ($chiusura !== null && $chiusura->created_at < $s->created_at) || ($chiusoSenza && substr((string) $s->decorrenza, 0, 10) > $fine))
            ->map(fn (Subentro $s) => ['defunto' => (int) $s->anagrafica_uscente_id, 'unita' => $s->unitaDelPassaggio(), 'pesi' => $s->pesiDegliEredi()])->values()->all();
    }

    /**
     * Con «Arretrato agli eredi» la posizione del defunto si chiude (decisione 1664): il suo conguaglio sull'unità, anche quello dei giorni in cui era vivo, passa
     * agli eredi per quota. In B del defunto `agli_eredi` chiude la riga a zero, in quella di ogni erede c'è la sua parte con il segno opposto: i totali non
     * cambiano. La chiave c'è solo dove c'è qualcosa, così le cifre degli altri e le versioni conservate restano come sono.
     *
     * Le successioni vanno in ordine di data: se un erede muore a sua volta, passa anche ciò che ha ricevuto. Se la riga di un erede non ha una cifra nemmeno
     * quella del defunto ce l'ha: metà conguaglio passato e metà no non si potrebbe controllare.
     *
     * @param  array<int, array<int, array<string,mixed>>>  $persone  persona => unità => riga, già calcolate
     * @param  list<array{defunto: int, unita: list<int>, pesi: array<int, float>}>  $successioni
     * @param  array<string, int>  $totali
     * @return array<int, array<int, array<string,mixed>>>
     */
    private function passaAgliEredi(array $persone, array $successioni, array &$totali): array
    {
        $sposta = function (int $aid, int $iid, int $cifra) use (&$persone): void {
            $r = &$persone[$aid][$iid];
            $r['b']['agli_eredi'] = ($r['b']['agli_eredi'] ?? 0) + $cifra;
            $r['b']['totale'] += $cifra;
            $r['conguaglio'] -= $cifra;
            $r['saldo'] -= $cifra;
        };
        foreach ($successioni as $x) {
            foreach ($x['unita'] as $iid) {
                $sua = $persone[$x['defunto']][$iid] ?? null;
                if (($sua['conguaglio'] ?? 0) === 0) {
                    continue;
                }
                $senzaCifra = collect(array_keys($x['pesi']))->map(fn (int $erede) => $persone[$erede][$iid]['non_disponibile'] ?? null)->filter()->first();
                if ($senzaCifra !== null) {
                    foreach (['a' => $sua['a'], 'personali' => $sua['personali']['non_chieste'], 'b' => $sua['b']['totale'], 'conguaglio' => $sua['conguaglio'],
                        'posizione' => $sua['posizione'], 'fuori_dalle_rate' => $sua['fuori_dalle_rate'], 'saldo' => $sua['saldo']] as $k => $v) {
                        $totali[$k] -= $v;
                    }
                    $totali['non_disponibili']++;
                    $totali['a_non_disponibili'] += $sua['a'];
                    $persone[$x['defunto']][$iid] = ['non_disponibile' => $senzaCifra, 'conguaglio' => null, 'saldo' => null, 'b' => ['totale' => null] + $sua['b']] + $sua;

                    continue;
                }
                $passa = (int) $sua['conguaglio'];
                $sposta($x['defunto'], $iid, $passa);
                $persone[$x['defunto']][$iid]['agli_eredi']['passa'] = ($persone[$x['defunto']][$iid]['agli_eredi']['passa'] ?? 0) + $passa;
                foreach (MoneyHelper::ripartisciPerQuote($passa, $x['pesi']) as $erede => $parte) {
                    if ($parte !== 0) {
                        $sposta((int) $erede, $iid, -$parte);
                        $da = &$persone[$erede][$iid]['agli_eredi']['riceve'][$x['defunto']];
                        $da = ($da ?? 0) + $parte;
                        unset($da);
                    }
                }
            }
        }

        return $persone;
    }

    /**
     * Gli inquilini delle unità nell'esercizio, con i loro giorni: `[immobile][anagrafica] => giorni`. Chi sull'unità è anche titolare di un diritto
     * reale non è fra questi.
     *
     * @return array<int, array<int, int>>
     */
    private function inquiliniDelleUnita(Esercizio $esercizio): array
    {
        $dal = substr((string) $esercizio->data_inizio, 0, 10);
        $al = substr((string) ($esercizio->data_fine ?? $dal), 0, 10);
        $righe = app(RisolutoreTitolari::class)->vincolaQuery(DB::table('anagrafica_immobile')
            ->whereIn('immobile_id', DB::table('immobili')->where('condominio_id', $esercizio->condominio_id)->select('id')), new PeriodoCompetenza($dal, $al))
            ->get(['anagrafica_id', 'immobile_id', 'tipologia', 'data_inizio', 'data_fine']);
        $inquilini = [];
        $titolari = [];
        foreach ($righe as $r) {
            if ($r->tipologia !== RuoloAnagraficaImmobile::INQUILINO->value) {
                $titolari[(int) $r->immobile_id][(int) $r->anagrafica_id] = true;

                continue;
            }
            $inizio = max($dal, $r->data_inizio === null ? $dal : substr((string) $r->data_inizio, 0, 10));
            $fine = min($al, $r->data_fine === null ? $al : substr((string) $r->data_fine, 0, 10));
            if ($fine >= $inizio) {
                $inquilini[(int) $r->immobile_id][(int) $r->anagrafica_id] = ($inquilini[(int) $r->immobile_id][(int) $r->anagrafica_id] ?? 0)
                    + (int) CarbonImmutable::parse($inizio)->diffInDays(CarbonImmutable::parse($fine)) + 1;
            }
        }
        foreach ($inquilini as $iid => $perPersona) {
            $inquilini[$iid] = array_diff_key($perPersona, $titolari[$iid] ?? []);
        }

        return array_filter($inquilini);
    }

    /**
     * La parte di ogni inquilino senza quote a suo nome nei piani della gestione, sull'unità, spostata come dice la scelta (o la proposta): a chi ha le
     * rate dell'unità (con più d'uno, ai giorni in cui ognuno era titolare insieme all'inquilino: `giorniConLInquilino`), tutta («Rimborsa», «Non rimborsa») o meno l'importo scritto per l'inquilino («Due importi»); con
     * «Al condominio» resta all'inquilino. Senza nessuno con le rate sull'unità non si sposta niente.
     *
     * @param  array<int, array<int, array<string,mixed>>>  $persone
     * @param  array<int, array<int, int>>  $inquilini  [immobile][anagrafica] => giorni
     * @param  array<int, array<int, \App\Models\Gestionale\SceltaInquilinoSenzaRate>>  $salvate  [immobile][anagrafica]
     * @return array{0: array<int, array<int, array<string,mixed>>>, 1: array<int, array<int, array<string,mixed>>>, 2: array<int, array<int, true>>}
     *         le persone, `conduttori_senza_rate[immobile][anagrafica]`, e gli inquilini la cui riga si toglie se resta vuota
     */
    private function conduttoriSenzaRate(array $persone, int $g, array $quote, array $inquilini, array $salvate, string $proposta, ?Esercizio $esercizio = null): array
    {
        $senza = [];
        $nascondi = [];
        foreach ($inquilini as $iid => $perInquilino) {
            foreach ($perInquilino as $aid => $giorni) {
                $voci = $persone[$aid][$iid]['voci'] ?? [];
                $parte = (int) array_sum($voci);
                $pesi = $parte === 0 ? [] : self::chiHaLeRate($quote, $g, (int) $iid, (int) $aid, $perInquilino);
                if ($pesi === []) {
                    continue;
                }
                if (count($pesi) > 1 && $esercizio !== null) {
                    $giorniInsieme = $this->giorniConLInquilino((int) $iid, (int) $aid, array_keys($pesi), $esercizio);
                    if (array_sum($giorniInsieme) > 0) {
                        $pesi = $giorniInsieme;
                    }
                }
                $salvata = $salvate[$iid][$aid] ?? null;
                $scelta = $salvata?->scelta ?? $proposta;
                // La divisione voce per voce sta in una funzione sola: la usa anche il servizio della chiusura (tappa 4a, 3.6), con gli stessi centesimi.
                $divisa = self::dividiInquilinoSenzaRate($voci, $pesi, $scelta, $salvata?->importo_inquilino === null ? null : (int) $salvata->importo_inquilino);
                $restano = $divisa['inquilino'];
                $all = (int) array_sum($restano);
                $aChi = [];
                foreach ($divisa['a_chi'] as $chi => $perVoce) {
                    foreach ($perVoce as $conto => $pezzo) {
                        $persone[$chi][$iid]['voci'][$conto] = ($persone[$chi][$iid]['voci'][$conto] ?? 0) + $pezzo;
                        $persone[$chi][$iid]['righe'] ??= [];
                        $aChi[$chi] = ($aChi[$chi] ?? 0) + $pezzo;
                    }
                }
                $persone[$aid][$iid]['voci'] = array_filter(array_map('intval', $restano), fn (int $c) => $c !== 0);
                if ($all === 0) {
                    $nascondi[$aid][$iid] = true;
                }
                $senza[$iid][$aid] = ['voci' => $voci, 'parte' => $parte, 'giorni' => $giorni, 'a_chi' => array_map('intval', $aChi),
                    'chi_ha_le_rate' => array_keys($pesi), 'pesi' => $pesi, 'scelta' => $scelta, 'salvata' => $salvata !== null, 'importo_inquilino' => $all,
                    'importo_salvato' => $salvata?->importo_inquilino, 'nota' => $salvata?->nota, 'salvata_il' => $salvata?->updated_at?->toDateString()];
            }
        }

        return [$persone, $senza, $nascondi];
    }

    /**
     * La parte di un inquilino senza rate, divisa voce per voce fra lui e chi ha le rate dell'unità (tappa 4a, 3.6). Pura, senza accesso ai dati: la usano il
     * consuntivo e il servizio della chiusura, perché i centesimi siano gli stessi.
     *
     * Le scelte sono quelle di {@see \App\Models\Gestionale\SceltaInquilinoSenzaRate::SCELTE}: «Al condominio» lascia tutto all'inquilino, «Due importi»
     * gli lascia `$importoInquilino` (tenuto fra zero e la sua parte), le altre spostano tutto a chi ha le rate, per i loro pesi (con uno solo, tutto a lui).
     *
     * @param  array<int,int>  $voci  conto => centesimi della parte dell'inquilino
     * @param  array<int,float>  $pesi  chi ha le rate => peso
     * @return array{inquilino: array<int,int>, a_chi: array<int, array<int,int>>} le voci che restano all'inquilino (conto => centesimi, anche zero) e
     *         quelle che vanno a ognuno (persona => conto => centesimi)
     */
    public static function dividiInquilinoSenzaRate(array $voci, array $pesi, string $scelta, ?int $importoInquilino): array
    {
        $Scelta = \App\Models\Gestionale\SceltaInquilinoSenzaRate::class;
        $parte = (int) array_sum($voci);
        $all = match ($scelta) {
            $Scelta::AL_CONDOMINIO => $parte,
            $Scelta::DUE_IMPORTI => max(min((int) $importoInquilino, max($parte, 0)), min($parte, 0)),
            default => 0,
        };
        // Le voci che restano all'inquilino, in proporzione alle sue voci; le altre vanno a chi ha le rate, voce per voce.
        $restano = $all === $parte ? $voci : ($all === 0 ? array_map(fn () => 0, $voci)
            : MoneyHelper::ripartisciPerQuote($all, array_map(fn (int $c) => (float) abs($c), $voci)));
        $aChi = [];
        foreach ($voci as $conto => $cifra) {
            $sposta = (int) $cifra - (int) ($restano[$conto] ?? 0);
            if ($sposta === 0 || $pesi === []) {
                continue;
            }
            foreach (count($pesi) === 1 ? [array_key_first($pesi) => $sposta] : MoneyHelper::ripartisciPerQuote($sposta, $pesi) as $chi => $pezzo) {
                $aChi[$chi][$conto] = ($aChi[$chi][$conto] ?? 0) + $pezzo;
            }
        }

        return ['inquilino' => array_map('intval', $restano), 'a_chi' => $aChi];
    }

    /**
     * Chi ha le rate dell'unità in una gestione al posto di un inquilino senza rate a suo nome, con il peso della sua spesa. Vuoto: l'inquilino ha le
     * sue rate, o sull'unità non le ha nessun altro che non sia un inquilino.
     *
     * @param  array<int, array<int, array<int, array<string,int>>>>  $quote  le quote dei piani: persona, gestione, unità
     * @param  array<int, int>  $perInquilino  gli inquilini dell'unità
     * @return array<int, float> anagrafica => peso
     */
    private static function chiHaLeRate(array $quote, int $g, int $immobileId, int $inquilinoId, array $perInquilino): array
    {
        if (($quote[$inquilinoId][$g][$immobileId] ?? null) !== null) {
            return [];
        }
        $pesi = [];
        foreach ($quote as $chi => $perGestione) {
            if ((int) $chi !== $inquilinoId && ! isset($perInquilino[$chi]) && isset($perGestione[$g][$immobileId])) {
                $pesi[(int) $chi] = (float) max(1, abs((int) $perGestione[$g][$immobileId]['spesa']));
            }
        }

        return $pesi;
    }

    /**
     * La scelta che vale per ogni inquilino senza rate di un'unità, anche prima che l'esercizio abbia spese: gestione per gestione dei piani dati,
     * quella salvata o, altrimenti, la proposta, come nel conguaglio.
     *
     * @param  list<int>  $pianiIds  i piani dell'esercizio
     * @return array<int, list<string>> anagrafica => le scelte, senza doppioni
     */
    public function scelteDegliInquiliniSenzaRate(Esercizio $esercizio, int $immobileId, array $pianiIds): array
    {
        $inquilini = $this->inquiliniDelleUnita($esercizio)[$immobileId] ?? [];
        if ($inquilini === [] || $pianiIds === []) {
            return [];
        }
        $quote = app(LetturaDebiti::class)->quoteDeiPianiPerUnita((int) $esercizio->condominio_id, $pianiIds);
        $gestioni = [];
        foreach ($quote as $perGestione) {
            foreach ($perGestione as $g => $perUnita) {
                if (isset($perUnita[$immobileId])) {
                    $gestioni[(int) $g] = true;
                }
            }
        }
        $salvate = \App\Models\Gestionale\SceltaInquilinoSenzaRate::dellEsercizio((int) $esercizio->id);
        $proposta = null;
        $scelte = [];
        foreach (array_keys($gestioni) as $g) {
            foreach (array_keys($inquilini) as $aid) {
                if (self::chiHaLeRate($quote, $g, $immobileId, (int) $aid, $inquilini) !== []) {
                    $scelte[(int) $aid][] = $salvate[$g][$immobileId][$aid]->scelta
                        ?? ($proposta ??= \App\Models\Gestionale\SceltaInquilinoSenzaRate::proposta($esercizio));
                }
            }
        }

        return array_map(fn (array $s) => array_values(array_unique($s)), $scelte);
    }

    /**
     * Per chi ha le rate sull'unità, i giorni dell'esercizio in cui era titolare insieme all'inquilino, con la catena del riparto della parte
     * dell'inquilino (`RuoloAnagraficaImmobile::catenaRiparto`): ogni giorno dell'inquilino va al primo ruolo della catena che quel giorno c'è, fra chi
     * ha le rate, e fra più persone dello stesso ruolo per le loro quote. Bianchi fino al 30/09 e Neri dal 01/10, l'inquilino dal 01/07: 92 e 92.
     *
     * @param  list<int>  $chi
     * @return array<int, float> anagrafica => giorni
     */
    private function giorniConLInquilino(int $immobileId, int $inquilinoId, array $chi, Esercizio $esercizio): array
    {
        $dal = substr((string) $esercizio->data_inizio, 0, 10);
        $al = substr((string) ($esercizio->data_fine ?? $dal), 0, 10);
        $righe = app(RisolutoreTitolari::class)->vincolaQuery(DB::table('anagrafica_immobile')->where('immobile_id', $immobileId)
            ->whereIn('anagrafica_id', [...$chi, $inquilinoId]), new PeriodoCompetenza($dal, $al))
            ->get(['anagrafica_id', 'tipologia', 'quota', 'data_inizio', 'data_fine']);
        $catena = array_slice(array_map(fn (RuoloAnagraficaImmobile $r) => $r->value, RuoloAnagraficaImmobile::catenaRiparto(RuoloAnagraficaImmobile::INQUILINO->value)), 1);
        $giorni = array_fill_keys($chi, 0.0);
        $vale = fn (object $r, string $g): bool => ($r->data_inizio === null || substr((string) $r->data_inizio, 0, 10) <= $g)
            && ($r->data_fine === null || substr((string) $r->data_fine, 0, 10) >= $g);
        for ($d = CarbonImmutable::parse($dal); $d->toDateString() <= $al; $d = $d->addDay()) {
            $g = $d->toDateString();
            if (! $righe->contains(fn ($r) => (int) $r->anagrafica_id === $inquilinoId && $r->tipologia === RuoloAnagraficaImmobile::INQUILINO->value && $vale($r, $g))) {
                continue;
            }
            foreach ($catena as $ruolo) {
                $quote = [];
                foreach ($righe as $r) {
                    if ((int) $r->anagrafica_id !== $inquilinoId && $r->tipologia === $ruolo && $vale($r, $g)) {
                        $quote[(int) $r->anagrafica_id] = ($quote[(int) $r->anagrafica_id] ?? 0.0) + max(0.0, (float) ($r->quota ?? 100));
                    }
                }
                if ($quote !== []) {
                    $somma = array_sum($quote) ?: count($quote);
                    foreach ($quote as $id => $q) {
                        $giorni[$id] += array_sum($quote) > 0 ? $q / $somma : 1 / $somma;
                    }
                    break;
                }
            }
        }

        return array_filter($giorni, fn (float $x) => $x > 0);
    }

    /**
     * Le quote contro il riparto registrato, per gestione e unità (la regola del deliberato ricostruito, decisa per unità): per i piani delle quote che
     * hanno le righe del riparto, la spesa delle quote di un'unità (`RataQuote::componenti()['spesa']`, il pregresso fuori) è la somma delle sue righe
     * con un soggetto. Dove non torna il piano è cambiato dopo il riparto (una tabella, una quota), e il conguaglio di quell'unità non si calcola.
     * Quando una gestione ha anche piani senza le righe, le quote dei soli piani con le righe si leggono a parte.
     *
     * @param array<int, array<int, array<int, array<string,int>>>> $quote la lettura delle quote dei piani (persona, gestione, unità)
     * @param array<int, list<int>> $pianiPer gestione => piani delle quote
     * @return array<int, array{controllate:int, non_tornano: array<int, array{quote:int, riparto:int, piano_rate_id:int}>, tabelle_cambiate: array<int, list<array<string,mixed>>>, piano_rate_id:int}>
     */
    private function quoteControRiparto(int $condominioId, array $quote, array $pianiPer, string $alla): array
    {
        $tutti = array_merge(...array_values($pianiPer ?: [[]]));
        if ($tutti === []) {
            return [];
        }
        $conRegistro = array_flip(DB::table('righe_riparto')->whereIn('piano_rate_id', $tutti)->distinct()->pluck('piano_rate_id')->map(fn ($id) => (int) $id)->all());
        $esito = [];
        foreach ($pianiPer as $g => $ids) {
            $registrati = array_values(array_filter($ids, fn (int $id) => isset($conRegistro[$id])));
            if ($registrati === []) {
                continue;
            }
            $riparto = [];
            $pianoDi = [];
            foreach (DB::table('righe_riparto')->whereIn('piano_rate_id', $registrati)->whereNotNull('anagrafica_id')->groupBy('immobile_id')
                ->get(['immobile_id', DB::raw('SUM(importo) as importo'), DB::raw('MIN(piano_rate_id) as piano')]) as $r) {
                $riparto[(int) $r->immobile_id] = (int) $r->importo;
                $pianoDi[(int) $r->immobile_id] = (int) $r->piano;
            }
            $dellePersone = count($registrati) === count($ids) ? $quote : app(LetturaDebiti::class)->quoteDeiPianiPerUnita($condominioId, $registrati, $alla);
            $spesa = [];
            foreach ($dellePersone as $perGestione) {
                foreach ($perGestione[$g] ?? [] as $iid => $q) {
                    $spesa[(int) $iid] = ($spesa[(int) $iid] ?? 0) + (int) $q['spesa'];
                }
            }
            $non = [];
            $unita = array_unique([...array_keys($riparto), ...array_keys($spesa)]);
            foreach ($unita as $iid) {
                if (($riparto[$iid] ?? 0) !== ($spesa[$iid] ?? 0)) {
                    $non[$iid] = ['quote' => $spesa[$iid] ?? 0, 'riparto' => $riparto[$iid] ?? 0, 'piano_rate_id' => $pianoDi[$iid] ?? $registrati[0]];
                }
            }
            $esito[$g] = ['controllate' => count($unita), 'non_tornano' => $non, 'tabelle_cambiate' => $this->tabelleCambiate($registrati, $g), 'piano_rate_id' => $registrati[0]];
        }

        return $esito;
    }

    /**
     * Le tabelle cambiate dopo il piano, per unità: le righe del riparto hanno il millesimo dell'unità, la somma dei millesimi e il coefficiente della voce
     * che il piano ha usato; si confrontano con quelli di oggi. Le quote e il riparto restano quelli del piano, le spese dell'esercizio si dividono con la
     * tabella di oggi: il conguaglio comprende la differenza, e il controllo la fa leggere (una segnalazione, non una riga non disponibile).
     *
     * **Il confronto è con la fotografia dell'esercizio del piano** (Coda 956, scettico M14), non con oggi: un piano del 2026 letto dal 2027 non dice «tabella
     * cambiata dopo il piano» per un cambio che vale dal 2027. Senza la fotografia (l'esercizio in corso) i dati di oggi, come prima. I piani di
     * esercizi diversi (una stagione) si confrontano ognuno con il suo.
     *
     * @param  list<int>  $piani  i piani con le righe del riparto
     * @return array<int, list<array{tabella:string, prima:float, somma_prima:float, oggi:?float, somma_oggi:float, coefficiente_prima:?float, coefficiente_oggi:?float}>>
     */
    private function tabelleCambiate(array $piani, int $gestioneId = 0): array
    {
        $perEsercizio = DB::table('piani_rate')->whereIn('id', $piani)->pluck('esercizio_id', 'id');
        $gruppi = [];
        foreach ($piani as $piano) {
            $gruppi[(int) ($perEsercizio[$piano] ?? 0)][] = (int) $piano;
        }
        $cambiate = [];
        foreach ($gruppi as $esercizioId => $pianiDelGruppo) {
            $lettore = MillesimiDellEsercizio::per($esercizioId === 0 ? null : $esercizioId, $gestioneId === 0 ? null : $gestioneId);
            foreach ($this->tabelleCambiateNellEsercizio($pianiDelGruppo, $lettore) as $iid => $perTabella) {
                $cambiate[$iid] = array_merge($cambiate[$iid] ?? [], $perTabella);
            }
        }

        return array_map('array_values', $cambiate);
    }

    /** @return array<int, array<int, array<string, mixed>>> unità => tabella => la riga */
    private function tabelleCambiateNellEsercizio(array $piani, MillesimiDellEsercizio $lettore): array
    {
        $usati = DB::table('righe_riparto')->whereIn('piano_rate_id', $piani)->whereNotNull('tabella_id')->whereNotNull('immobile_id')
            ->distinct()->get(['tipo', 'tabella_id', 'tabella_nome', 'immobile_id', 'valore_millesimo', 'somma_valori']);
        if ($usati->isEmpty()) {
            return [];
        }
        $tabelle = $usati->pluck('tabella_id')->unique()->map(fn ($id) => (int) $id)->all();
        $oggi = [];
        $somme = [];
        foreach ($lettore->valori($tabelle) as $tid => $perUnita) {
            foreach ($perUnita as $iid => $q) {
                $oggi[(int) $tid][(int) $iid] = $q['valore'] === null ? null : (float) $q['valore'];
                $somme[(int) $tid] = ($somme[(int) $tid] ?? 0.0) + (float) $q['valore'];
            }
        }
        // Il coefficiente di ogni voce sulla tabella, nel piano e in quell'esercizio: un coefficiente cambiato cambia la parte di tutte le unità della voce.
        $coeffOggi = [];
        $vociDelPiano = DB::table('righe_riparto')->whereIn('piano_rate_id', $piani)->whereNotNull('tabella_id')->whereNotNull('conto_id')->distinct()->pluck('conto_id')
            ->map(fn ($id) => (int) $id)->all();
        foreach ($lettore->legami($vociDelPiano) as $contoId => $legami) {
            foreach ($legami as $l) {
                $coeffOggi[$contoId.'|'.$l->tabella_id] = (float) $l->coefficiente;
            }
        }
        $coeffCambiati = [];
        foreach (DB::table('righe_riparto')->whereIn('piano_rate_id', $piani)->whereNotNull('tabella_id')->whereNotNull('conto_id')->distinct()
            ->get(['conto_id', 'tabella_id', 'coefficiente']) as $r) {
            $adesso = $coeffOggi[$r->conto_id.'|'.$r->tabella_id] ?? null;
            if ($r->coefficiente !== null && ($adesso === null || abs($adesso - (float) $r->coefficiente) > 0.0001)) {
                $coeffCambiati[(int) $r->tabella_id] = ['prima' => (float) $r->coefficiente, 'oggi' => $adesso];
            }
        }
        // La somma della tabella nel piano, dalle righe che la portano: la riga a quota zero non ce l'ha.
        $sommeDelPiano = $usati->whereNotNull('somma_valori')->pluck('somma_valori', 'tabella_id');
        $cambiate = [];
        foreach ($usati as $u) {
            $t = (int) $u->tabella_id;
            $iid = (int) $u->immobile_id;
            $adesso = $oggi[$t][$iid] ?? null;
            // Un'unità che nel piano era a zero, o non compilata, e che oggi lo è ancora non paga niente su quella tabella, né prima né adesso: la sua riga non
            // ha la somma, e una somma o un coefficiente cambiati per le altre non la toccano (Coda 1201).
            if ($u->tipo === RigaRiparto::TIPO_QUOTA_ZERO && abs((float) $adesso) <= 0.0001) {
                continue;
            }
            $diverso = $u->valore_millesimo === null || $adesso === null || abs($adesso - (float) $u->valore_millesimo) > 0.0001
                || abs(($somme[$t] ?? 0.0) - (float) $u->somma_valori) > 0.0001 || isset($coeffCambiati[$t]);
            if ($diverso && ! isset($cambiate[$iid][$t])) {
                $cambiate[$iid][$t] = ['tabella' => (string) $u->tabella_nome, 'prima' => (float) $u->valore_millesimo, 'somma_prima' => (float) ($u->somma_valori ?? $sommeDelPiano[$t] ?? 0.0),
                    'oggi' => $adesso, 'somma_oggi' => (float) ($somme[$t] ?? 0.0),
                    'coefficiente_prima' => $coeffCambiati[$t]['prima'] ?? null, 'coefficiente_oggi' => $coeffCambiati[$t]['oggi'] ?? null];
            }
        }

        return $cambiate;
    }

    private static function euro(int $c): string
    {
        return '€ '.number_format($c / 100, 2, ',', '.');
    }

    /**
     * L'avviso della riga che ha un saldo iniziale scritto a mano con l'origine in un altro esercizio, quando la persona ha anche rate o spese
     * personali ancora aperte di esercizi prima: la frase per l'amministratore, con le cifre, e le cifre. Nessuna cifra si toglie.
     *
     * @param array{importo:int, applicati:int, esercizi: array<int,int>} $origine
     * @param array<int,string> $nomiEsercizi
     */
    private function avvisoAnnoPrima(array $origine, array $aperto, array $nomiEsercizi): array
    {
        $nomi = array_map(fn (int $id) => '«' . ($nomiEsercizi[$id] ?? 'esercizio ' . $id) . '»', array_values($origine['esercizi']));
        $da = count($nomi) === 1 ? $nomi[0] : implode(', ', array_slice($nomi, 0, -1)) . ' e ' . end($nomi);
        $euro = fn (int $c) => '€ ' . number_format($c / 100, 2, ',', '.');
        $nelleRate = $origine['applicati'] === 0 ? ''
            : ($origine['applicati'] === $origine['importo'] ? ' ed è già nelle rate di questo esercizio' : ', ' . $euro($origine['applicati']) . ' già nelle rate di questo esercizio,');
        // Le due cifre con il loro segno, quella che c'è: con un credito o con due cifre che si annullano la frase le dice tutte e due.
        $cosa = array_values(array_filter([
            $aperto['posizione'] !== 0 ? 'la posizione ancora aperta di altre gestioni (' . $euro($aperto['posizione']) . ')' : null,
            $aperto['personali'] !== 0 ? 'le spese personali di esercizi prima non ancora chieste (' . $euro($aperto['personali']) . ')' : null,
        ]));

        return [
            'perche' => 'Ci sono rate o spese personali ancora aperte di esercizi prima e anche un saldo iniziale scritto a mano con l\'origine in un esercizio prima: se il saldo le comprende, la stessa cifra conta due volte.',
            'frase' => 'Il saldo iniziale scritto a mano di ' . $euro($origine['importo']) . ' viene da ' . $da . $nelleRate . ': se comprende già ' . implode(' o ', $cosa)
                . ', la stessa cifra conta due volte. Controllalo nei saldi iniziali dell\'esercizio, e togli la parte che è già nell\'altra cifra.',
            'altre_gestioni' => $aperto['posizione'],
            'personali_esercizi_prima' => $aperto['personali'],
            'saldi_con_origine' => $origine['importo'],
            'applicati' => $origine['applicati'],
            'esercizi_origine' => array_values($origine['esercizi']),
        ];
    }

    /**
     * Il già versato registrato per le voci delle gestioni dell'esercizio (`contributi_versati` su una voce, dell'esercizio o di tutti gli
     * esercizi) che i piani dell'esercizio non hanno usato, l'eccedenza compresa: per gestione, unità e persona (`0` per quello dell'unità). Non entra
     * nel conguaglio e non prende un esercizio da solo: la riga lo dice, la regola è della chiusura.
     *
     * Per ambito: `questo_esercizio` (registrato per l'esercizio) e `tutti_gli_esercizi` (registrato senza esercizio: un piano di un altro esercizio
     * può ancora usarlo); quello che i piani hanno usato si toglie prima dal primo.
     *
     * Di un'opera o di una stagione finita in questo esercizio contano anche gli esercizi prima (`$eserciziPrima`, per gestione): `$usato` ha già i loro piani.
     *
     * @param array<int, array<int, array<int,int>>> $usato le righe `netting` dei piani dell'esercizio, positive
     * @return array<int, array<int, array<int, array{questo_esercizio:int, tutti_gli_esercizi:int}>>>
     */
    private function giaVersatoNonUsato(Esercizio $esercizio, array $usato, array $eserciziPrima = []): array
    {
        [$voci, $versati] = $this->giaVersatoRegistrato($esercizio, $eserciziPrima);
        if ($voci === []) {
            return [];
        }
        $registrato = [];
        foreach ($versati as [$g, $iid, $chi, , $ambito, $cents]) {
            $registrato[$g][$iid][$chi][$ambito] = ($registrato[$g][$iid][$chi][$ambito] ?? 0) + $cents;
        }
        // Quello per tutti gli esercizi lo usano anche i piani degli altri esercizi della gestione: di ogni esercizio, quello che i suoi piani hanno usato
        // oltre il già versato registrato per lui.
        $usatoAltrove = $this->usatoDaTuttiNegliAltriEsercizi($esercizio, array_keys($registrato), array_keys($voci), $eserciziPrima);
        // Quello che i piani dell'esercizio hanno usato si toglie prima dal già versato registrato per l'esercizio, poi da quello per tutti gli esercizi.
        $nonUsato = [];
        foreach ($registrato as $g => $perUnita) {
            foreach ($perUnita as $iid => $perChi) {
                foreach ($perChi as $chi => $ambiti) {
                    $usatoQui = $usato[$g][$iid][$chi] ?? 0;
                    $questo = max(0, ($ambiti['questo_esercizio'] ?? 0) - $usatoQui);
                    $tutti = max(0, ($ambiti['tutti_gli_esercizi'] ?? 0) - max(0, $usatoQui - ($ambiti['questo_esercizio'] ?? 0)) - ($usatoAltrove[$g][$iid][$chi] ?? 0));
                    if ($questo + $tutti > 0) {
                        $nonUsato[$g][$iid][$chi] = ['questo_esercizio' => $questo, 'tutti_gli_esercizi' => $tutti];
                    }
                }
            }
        }

        return $nonUsato;
    }

    /**
     * Il già versato registrato oggi sulle voci delle gestioni dell'esercizio, una riga per versamento e per persona (`0` per l'unità).
     *
     * @return array{0: array<int, int>, 1: list<array{0:int, 1:int, 2:int, 3:int, 4:string, 5:int}>}  le voci (voce => gestione), e le righe: gestione, unità,
     *                                                                                                 persona, voce, ambito, centesimi
     */
    private function giaVersatoRegistrato(Esercizio $esercizio, array $eserciziPrima = []): array
    {
        $voci = DB::table('conti')->join('piani_conti as pc', 'pc.id', '=', 'conti.piano_conto_id')
            ->join('esercizio_gestione as eg', 'eg.gestione_id', '=', 'pc.gestione_id')->where('eg.esercizio_id', $esercizio->id)
            ->pluck('pc.gestione_id', 'conti.id')->map(fn ($g) => (int) $g)->all();
        $righe = [];
        foreach ($voci === [] ? [] : DB::table('contributi_versati')->where('condominio_id', $esercizio->condominio_id)->where('target_type', \App\Models\Gestionale\Conto::class)
            ->whereIn('target_id', array_keys($voci))
            ->where(fn ($q) => $q->whereIn('esercizio_id', [(int) $esercizio->id, ...array_merge([], ...array_values($eserciziPrima))])->orWhereNull('esercizio_id'))
            ->get(['target_id', 'immobile_id', 'anagrafica_id', 'importo_cents', 'esercizio_id', 'data_versamento', 'a_chi']) as $r) {
            $g = $voci[(int) $r->target_id];
            if ($r->esercizio_id !== null && (int) $r->esercizio_id !== (int) $esercizio->id && ! in_array((int) $r->esercizio_id, $eserciziPrima[$g] ?? [], true)) {
                continue;
            }
            // Il versamento senza persona con il giorno è di chi era titolare quel giorno, come nel motore (`ContributoVersato::aChiVa`).
            foreach (\App\Models\Gestionale\ContributoVersato::aChiVa((int) $r->importo_cents, $r->anagrafica_id === null ? null : (int) $r->anagrafica_id, $r->data_versamento, (int) $r->immobile_id, (int) $r->target_id, $r->a_chi, (int) $esercizio->id) as $chi => $cents) {
                $righe[] = [$g, (int) $r->immobile_id, (int) ($chi === '' ? 0 : $chi), (int) $r->target_id, $r->esercizio_id === null ? 'tutti_gli_esercizi' : 'questo_esercizio', $cents];
            }
        }

        return [$voci, $righe];
    }

    /**
     * Il già versato che i piani hanno tolto dalle rate e che oggi non è più registrato, da togliere al conguaglio (Coda 1258). Il caso: Sarti ha € 200,00 già
     * versati, il piano li toglie e le rate si emettono; poi lo studio corregge a € 150,00 e la cassa scende di € 50,00. Le rate emesse non cambiano: i € 50,00
     * li chiede il conguaglio. Fino alla 1.13.0-beta.6 il conguaglio toglieva ancora € 200,00, e la differenza non la chiedeva nessuno.
     *
     * Si confronta il totale dell'unità nella gestione, non la singola voce né la persona: un versato spostato da una voce all'altra, o dall'unità a chi l'ha
     * versato, c'è ancora. Quello «per tutti gli esercizi» lo consumano prima i piani degli esercizi prima di questo. Una voce che non è più nella gestione non
     * si confronta: il suo versato non si legge più.
     *
     * @param  array<int, array<int, array<int, array<int,int>>>>  $tolto  le righe `netting` dei piani dell'esercizio, positive: gestione, unità, persona, voce
     * @return list<array{0:int, 1:int, 2:int, 3:int, 4:int}>  gestione, unità, persona, voce, centesimi da non togliere più
     */
    private function giaVersatoNonPiuRegistrato(Esercizio $esercizio, array $tolto, array $eserciziPrima = []): array
    {
        if ($tolto === []) {
            return [];
        }
        [$voci, $versati] = $this->giaVersatoRegistrato($esercizio, $eserciziPrima);
        $registrato = $perAmbito = [];
        foreach ($versati as [$g, $iid, $chi, $conto, $ambito, $cents]) {
            $registrato[$g][$iid][$chi][$conto] = ($registrato[$g][$iid][$chi][$conto] ?? 0) + $cents;
            $perAmbito[$g][$iid][$ambito] = ($perAmbito[$g][$iid][$ambito] ?? 0) + $cents;
        }
        $usatoPrima = null;
        $esito = [];
        foreach ($tolto as $g => $perUnita) {
            foreach ($perUnita as $iid => $perChi) {
                $perChi = array_filter(array_map(fn (array $perVoce) => array_filter($perVoce, fn (int $conto) => ($voci[$conto] ?? null) === $g, ARRAY_FILTER_USE_KEY), $perChi));
                $tutti = $perAmbito[$g][$iid]['tutti_gli_esercizi'] ?? 0;
                if ($tutti > 0) {
                    $usatoPrima ??= $this->usatoDaTuttiNegliAltriEsercizi($esercizio, array_keys($tolto), array_keys($voci), $eserciziPrima, true);
                    $tutti = max(0, $tutti - (int) array_sum($usatoPrima[$g][$iid] ?? []));
                }
                $manca = (int) array_sum(array_map('array_sum', $perChi)) - $tutti - ($perAmbito[$g][$iid]['questo_esercizio'] ?? 0);
                // Prima dove il versato è sceso, poi dal resto (un «per tutti gli esercizi» già consumato prima di questo).
                foreach ([true, false] as $doveScende) {
                    foreach ($perChi as $chi => $perVoce) {
                        foreach ($perVoce as $conto => $cents) {
                            $parte = min($manca, $doveScende ? max(0, $cents - ($registrato[$g][$iid][$chi][$conto] ?? 0)) : $cents);
                            if ($parte > 0) {
                                $esito[] = [$g, $iid, $chi, $conto, $parte];
                                $perChi[$chi][$conto] -= $parte;
                                $manca -= $parte;
                            }
                        }
                    }
                }
            }
        }

        return $esito;
    }

    /**
     * Il già versato per tutti gli esercizi usato dai piani degli **altri** esercizi delle gestioni, per gestione, unità e persona (`0` per l'unità):
     * di ogni esercizio, quello che i suoi piani hanno tolto (le righe `netting`) oltre il già versato registrato per quell'esercizio. Un piano senza
     * un esercizio conta tutto su quello per tutti gli esercizi.
     *
     * @param  list<int>  $gestioni
     * @param  list<int>  $voci  le voci delle gestioni dell'esercizio
     * @param  bool  $soloPrima  solo gli esercizi cominciati prima di questo
     * @return array<int, array<int, array<int,int>>>
     */
    private function usatoDaTuttiNegliAltriEsercizi(Esercizio $esercizio, array $gestioni, array $voci, array $eserciziPrima = [], bool $soloPrima = false): array
    {
        $competenza = app(CompetenzaDelPiano::class);
        $esercizioDi = [];
        foreach (PianoRate::whereIn('gestione_id', $gestioni)->get() as $p) {
            $suo = $competenza->esercizioDelPiano($p);
            $e = (int) ($suo?->id ?? 0);
            if ($soloPrima && ($suo === null || substr((string) $suo->data_inizio, 0, 10) >= substr((string) $esercizio->data_inizio, 0, 10))) {
                continue;
            }
            if ($e !== (int) $esercizio->id && ! in_array($e, $eserciziPrima[(int) $p->gestione_id] ?? [], true)) {
                $esercizioDi[(int) $p->id] = $e;
            }
        }
        if ($esercizioDi === []) {
            return [];
        }
        $usatoPer = [];
        foreach (DB::table('righe_riparto as rr')->join('piani_rate as p', 'p.id', '=', 'rr.piano_rate_id')->whereIn('rr.piano_rate_id', array_keys($esercizioDi))
            ->where('rr.tipo', RigaRiparto::TIPO_NETTING)->get(['rr.piano_rate_id', 'p.gestione_id', 'rr.anagrafica_id', 'rr.immobile_id', 'rr.importo', 'rr.riga_descrizione']) as $r) {
            $chi = $r->riga_descrizione === CalcoloQuoteService::NETTING_DELLA_PERSONA ? (int) $r->anagrafica_id : 0;
            $e = $esercizioDi[(int) $r->piano_rate_id];
            $usatoPer[(int) $r->gestione_id][(int) $r->immobile_id][$chi][$e] = ($usatoPer[(int) $r->gestione_id][(int) $r->immobile_id][$chi][$e] ?? 0) - (int) $r->importo;
        }
        $registratoPer = [];
        $eserciziAltri = array_values(array_unique(array_filter($esercizioDi)));
        if ($eserciziAltri !== []) {
            foreach (DB::table('contributi_versati as cv')->join('conti', 'conti.id', '=', 'cv.target_id')->join('piani_conti as pc', 'pc.id', '=', 'conti.piano_conto_id')
                ->where('cv.condominio_id', $esercizio->condominio_id)->where('cv.target_type', \App\Models\Gestionale\Conto::class)->whereIn('cv.esercizio_id', $eserciziAltri)
                ->whereIn('pc.gestione_id', $gestioni)->get(['pc.gestione_id', 'cv.immobile_id', 'cv.anagrafica_id', 'cv.importo_cents', 'cv.esercizio_id', 'cv.data_versamento', 'cv.target_id', 'cv.a_chi']) as $r) {
                foreach (\App\Models\Gestionale\ContributoVersato::aChiVa((int) $r->importo_cents, $r->anagrafica_id === null ? null : (int) $r->anagrafica_id, $r->data_versamento, (int) $r->immobile_id, (int) $r->target_id, $r->a_chi, (int) $r->esercizio_id) as $chi => $cents) {
                    $chi = (int) ($chi === '' ? 0 : $chi);
                    $registratoPer[(int) $r->gestione_id][(int) $r->immobile_id][$chi][(int) $r->esercizio_id] = ($registratoPer[(int) $r->gestione_id][(int) $r->immobile_id][$chi][(int) $r->esercizio_id] ?? 0) + $cents;
                }
            }
        }
        $usatoAltrove = [];
        foreach ($usatoPer as $g => $perUnita) {
            foreach ($perUnita as $iid => $perChi) {
                foreach ($perChi as $chi => $perEsercizio) {
                    foreach ($perEsercizio as $e => $importo) {
                        $usatoAltrove[$g][$iid][$chi] = ($usatoAltrove[$g][$iid][$chi] ?? 0) + max(0, $importo - ($registratoPer[$g][$iid][$chi][$e] ?? 0));
                    }
                }
            }
        }

        return $usatoAltrove;
    }


    /**
     * I passaggi dell'esercizio (non annullati, l'unità principale): con la coppia scritta la cifra è nei saldi; con la rinuncia, il conguaglio annullato o
     * «non scritto» la cifra regolata fra le parti si legge dal registro, per gestione, persona e unità, come una coppia: positiva per chi entra, il suo
     * opposto per chi esce. Un passaggio può spostare le rate di due anni: ogni esercizio conta le righe sue (`regolato_per_esercizio`, Coda 1217), con la
     * regola delle coppie scritte ({@see diChiEraLaCoppia()}), anche quando l'atto è di un anno prima.
     *
     * Un registro di prima di quelle righe ha la sola cifra della gestione (`regolato_fuori`), che nel cambio d'inquilino è per unità (`per_unita`) e
     * altrimenti va tutta sull'unità del passaggio: per persona torna, per unità no. Vale nell'esercizio delle rate prese dal passaggio; se sono di più
     * esercizi non si divide, e il conguaglio di quelle persone su quell'unità non è disponibile. Lo stesso senza la cifra nel registro (i passaggi di prima
     * che la tenesse, la successione con più eredi senza le cifre di ciascuno).
     *
     * @return array{0: array<int, array<int, array<int, int>>>, 1: array<int, array<int, array{come:string, motivo:?string}>>, 2: array<int, array<int, array<int, string>>>, 3: array<int, array<int, array<int, string>>>}
     */
    private function passaggi(Esercizio $esercizio, array $gestioniIds, array $dalPer = [], array $stagioni = [], array $eserciziPrima = [], array $pianiDopo = []): array
    {
        $comeDi = [];
        $regolato = [];
        $passaggi = [];
        $nonDisponibile = [];
        $dal = substr((string) $esercizio->data_inizio, 0, 10);
        $al = substr((string) $esercizio->data_fine, 0, 10);
        // Un'opera finita in questo esercizio conta anche i passaggi dei suoi esercizi prima (`$dalPer`, gestione => primo giorno).
        $primo = min([$dal, ...array_values($dalPer)]);
        // Una stagione conta anche le vendite di prima del suo inizio che hanno passato le sue rate (`passaggioDellaStagione`): per lei non c'è un primo giorno.
        // Una cifra regolata fra le parti può riguardare le rate di questo esercizio qualunque sia il giorno dell'atto: lo dicono le righe del registro.
        $subentri = Subentro::where('condominio_id', $esercizio->condominio_id)->whereNull('subentro_padre_id')
            ->where(fn ($q) => $q->where(fn ($d) => $d->when($stagioni === [], fn ($s) => $s->whereDate('decorrenza', '>=', $primo))->whereDate('decorrenza', '<=', $al))
                ->orWhereNotNull('registro->regolato_fuori'))->orderBy('id')->get();
        foreach ($subentri as $sub) {
            $fuori = $sub->conguaglioRinunciato() || $sub->conguaglioAnnullato();
            $come = ! $fuori ? 'coppia' : ($sub->conguaglioNonScritto() ? 'non_scritto' : 'regolato');
            $uscente = $sub->anagrafica_uscente_id === null ? null : (int) $sub->anagrafica_uscente_id;
            $voci = $sub->registro['regolato_fuori'] ?? null;
            $righe = $fuori ? self::regolatoPerEsercizio($sub) : null;
            $decorrenza = substr((string) $sub->decorrenza, 0, 10);
            foreach ($gestioniIds as $g) {
                // Dopo la fine della stagione si conguagliano le sole spese arrivate dopo: le quote e i passaggi sono già nel conguaglio della stagione.
                $sue = isset($stagioni[$g]) ? $stagioni[$g]['stato'] !== 'finita_prima' && self::passaggioDellaStagione($sub, (int) $g, $stagioni[$g])
                    : ! isset($pianiDopo[$g]) || self::passaggioDeiPiani($sub, $pianiDopo[$g]);
                if (! $sue) {
                    continue;
                }
                $nelPeriodo = $decorrenza <= $al && (isset($stagioni[$g]) || $decorrenza >= ($dalPer[$g] ?? $dal));
                if (! $fuori) {
                    if ($nelPeriodo) {
                        $passaggi[$g][(int) $sub->id] = ['come' => $come, 'motivo' => null];
                        $this->senzaLaPartePersonale($sub, $g, $uscente, $passaggi, $nonDisponibile, conLaCoppia: true);
                    }

                    continue;
                }
                $diQui = [(int) $esercizio->id, ...array_map('intval', $eserciziPrima[$g] ?? [])];
                $motivo = null;
                if (! is_array($voci)) {
                    $motivo = 'Il passaggio è regolato fra le parti, ma la cifra non è nel registro: si legge dalla nota del passaggio, e il conguaglio di queste persone su questa unità si fa a mano.';
                } elseif ($righe === null) {
                    $esercizi = $this->eserciziDelRegolato($sub, (int) $g);
                    if ($esercizi !== [] && array_intersect($esercizi, $diQui) === []) {
                        continue;
                    }
                    $nelPeriodo = $nelPeriodo || $esercizi !== [];
                    if ($sub->successione() && count($sub->eredi()) > 1 && collect($voci)->contains(fn ($v) => (int) ($v['gestione_id'] ?? 0) === $g && ! array_key_exists('persone', $v))) {
                        $motivo = 'Il passaggio è regolato fra le parti, ma le cifre di ciascun erede non sono nel registro: si leggono dalla nota del passaggio, e il conguaglio di queste persone su questa unità si fa a mano.';
                    } elseif (array_diff($esercizi, $diQui) !== []) {
                        $motivo = 'Il conguaglio del passaggio è regolato fra le parti e riguarda le rate di più esercizi, ma il registro di questo passaggio, scritto da una versione più vecchia del programma, '
                            . 'ha una cifra sola: il conguaglio di queste persone su questa unità si fa a mano.';
                    }
                } else {
                    $righeQui = array_filter($righe, fn (array $r) => $r['gestione_id'] === (int) $g && in_array($r['esercizio'], $diQui, true));
                    $nelPeriodo = $nelPeriodo || $righeQui !== [];
                }
                if (! $nelPeriodo) {
                    continue;
                }
                $passaggi[$g][(int) $sub->id] = ['come' => $motivo === null ? $come : 'non_disponibile', 'motivo' => $motivo];
                if ($motivo !== null) {
                    $chi = array_filter([$uscente, $sub->anagrafica_entrante_id === null ? null : (int) $sub->anagrafica_entrante_id]);
                    foreach ($chi as $aid) {
                        $nonDisponibile[$g][$aid][(int) $sub->immobile_id] = $motivo;
                    }

                    continue;
                }
                if ($this->senzaLaPartePersonale($sub, $g, $uscente, $passaggi, $nonDisponibile)) {
                    continue;
                }
                // La parte regolata fra le parti che viene da spese di una sola unità: fuori, come dalle coppie (le spese personali non sono nelle quote).
                foreach ((array) ($sub->registro['coppie_personali'] ?? []) as $p) {
                    if ((int) ($p['gestione_id'] ?? 0) !== $g || ! self::delPianoDi($p, $esercizio, $eserciziPrima[$g] ?? [])) {
                        continue;
                    }
                    $iid = (int) $p['immobile_id'];
                    $regolato[$g][(int) $p['anagrafica_entrante_id']][$iid] = ($regolato[$g][(int) $p['anagrafica_entrante_id']][$iid] ?? 0) - (int) $p['importo'];
                    $regolato[$g][(int) $p['anagrafica_uscente_id']][$iid] = ($regolato[$g][(int) $p['anagrafica_uscente_id']][$iid] ?? 0) + (int) $p['importo'];
                }
                foreach ($righe === null ? self::righeDellaGestione($sub, (int) $g, $uscente) : $righeQui as $r) {
                    $regolato[$g][$r['anagrafica_id']][$r['immobile_id']] = ($regolato[$g][$r['anagrafica_id']][$r['immobile_id']] ?? 0) + $r['importo'];
                    $comeDi[$g][$r['anagrafica_id']][$r['immobile_id']] = $come;
                }
            }
        }

        return [$regolato, $passaggi, $nonDisponibile, $comeDi];
    }

    /**
     * Le righe regolate fra le parti con l'esercizio che le conta ({@see diChiEraLaCoppia()}); null con un registro di prima, che ha la sola cifra della gestione.
     *
     * @return list<array{gestione_id: int, immobile_id: int, anagrafica_id: int, importo: int, esercizio: int}>|null
     */
    private static function regolatoPerEsercizio(Subentro $sub): ?array
    {
        $righe = $sub->registro['regolato_per_esercizio'] ?? null;
        if (! is_array($righe)) {
            return null;
        }
        $righe = array_map(fn (array $r) => (object) ($r + ['subentro_id' => (int) $sub->id]), $righe);
        $diChi = self::diChiEraLaCoppia(collect($righe));

        return array_map(fn (object $r) => ['gestione_id' => (int) $r->gestione_id, 'immobile_id' => (int) $r->immobile_id, 'anagrafica_id' => (int) $r->anagrafica_id,
            'importo' => (int) $r->importo, 'esercizio' => $diChi($r)], $righe);
    }

    /**
     * Con un registro di prima, gli esercizi delle rate che il passaggio ha preso per la gestione: quelli dei suoi piani che finiscono dopo l'atto e hanno
     * ancora quote a nome di chi esce, perché le bozze passate a chi entra non fanno una coppia. Vuoto se non si sa: allora vale il giorno dell'atto.
     *
     * @return list<int>
     */
    private function eserciziDelRegolato(Subentro $sub, int $g): array
    {
        $competenza = app(CompetenzaDelPiano::class);
        $decorrenza = substr((string) $sub->decorrenza, 0, 10);
        $esercizi = [];
        foreach (PianoRate::where('gestione_id', $g)->get() as $piano) {
            $e = $piano->presoNelConguaglioDa($sub) ? $competenza->esercizioDelPiano($piano) : null;
            if ($e !== null && ! isset($esercizi[(int) $e->id]) && substr((string) $e->data_fine, 0, 10) >= $decorrenza
                && RataQuote::whereIn('rata_id', DB::table('rate')->where('piano_rate_id', $piano->id)->select('id'))->where('anagrafica_id', $sub->anagrafica_uscente_id)
                    ->whereIn('immobile_id', $sub->unitaDelPassaggio())->where('importo', '!=', 0)->exists()) {
                $esercizi[(int) $e->id] = (int) $e->id;
            }
        }

        return array_values($esercizi);
    }

    /**
     * Le righe di una gestione da `regolato_fuori`, il registro senza gli esercizi: le persone dette, e chi esce per il resto a zero.
     *
     * @return list<array{immobile_id: int, anagrafica_id: int, importo: int}>
     */
    private static function righeDellaGestione(Subentro $sub, int $g, ?int $uscente): array
    {
        $righe = [];
        foreach ((array) ($sub->registro['regolato_fuori'] ?? []) as $v) {
            if ((int) ($v['gestione_id'] ?? 0) !== $g) {
                continue;
            }
            $gruppi = $v['per_unita']
                ?? [['immobile_id' => (int) $sub->immobile_id, 'persone' => $v['persone'] ?? [['anagrafica_id' => (int) $sub->anagrafica_entrante_id, 'importo' => (int) ($v['importo'] ?? 0)]]]];
            foreach ($gruppi as $gruppo) {
                $iid = (int) $gruppo['immobile_id'];
                $sue = array_map(fn (array $p) => ['immobile_id' => $iid, 'anagrafica_id' => (int) ($p['anagrafica_id'] ?? 0), 'importo' => (int) ($p['importo'] ?? 0)], $gruppo['persone']);
                if ($uscente !== null && ! in_array($uscente, array_column($sue, 'anagrafica_id'), true)) {
                    $sue[] = ['immobile_id' => $iid, 'anagrafica_id' => $uscente, 'importo' => -array_sum(array_column($sue, 'importo'))];
                }
                array_push($righe, ...$sue);
            }
        }

        return $righe;
    }

    /**
     * Di quale esercizio è la coppia di un passaggio: di quello da cui viene (`esercizio_origine_id`) solo se il passaggio decorre dentro quell'esercizio
     * (la vendita del 15/06/2026 scritta nel 2027 è del 2026). Una successione che decorre dal 01/01/2027 con il 2026 approvato è del 2027, dove è scritta:
     * il 2026 non cambia (decisione 1143). La stessa regola per l'esercizio che si legge e per quelli prima di un'opera finita: con due regole una coppia
     * si conterebbe due volte, o nessuna.
     *
     * @param  Collection<int, object>  $righe  righe di `saldi` con `subentro_id`, `esercizio_id` ed `esercizio_origine_id`
     * @return \Closure(object): int
     */
    private static function diChiEraLaCoppia(Collection $righe): \Closure
    {
        $decorrenze = DB::table('subentri')->whereIn('id', $righe->pluck('subentro_id')->filter()->unique()->all())->pluck('decorrenza', 'id');
        $fineDegliEsercizi = DB::table('esercizi')->whereIn('id', $righe->pluck('esercizio_origine_id')->filter()->unique()->all())->pluck('data_fine', 'id');

        return function (object $r) use ($decorrenze, $fineDegliEsercizi): int {
            $origine = $r->esercizio_origine_id === null ? null : (int) $r->esercizio_origine_id;
            if ($origine === null || $origine === (int) $r->esercizio_id) {
                return (int) $r->esercizio_id;
            }
            $fine = substr((string) ($fineDegliEsercizi[$origine] ?? ''), 0, 10);
            $decorre = substr((string) ($decorrenze[(int) $r->subentro_id] ?? ''), 0, 10);

            return $fine !== '' && $decorre !== '' && $decorre <= $fine ? $origine : (int) $r->esercizio_id;
        };
    }

    /**
     * Un passaggio registrato prima che il registro conservasse la parte della coppia che viene da spese di una sola unità (`coppie_personali`): se sulle
     * sue unità, in un piano della gestione, c'è una spesa di una sola unità con il periodo che attraversa il giorno del passaggio, quella parte è nella
     * coppia (o nella cifra regolata fra le parti) e non si sa quanto vale. Non si ricostruisce: il piano può essere stato rigenerato dopo, una rata in
     * bozza può essere passata a chi entra, le quote possono essere cambiate, e una cifra scritta in silenzio sarebbe sbagliata. Il conguaglio di chi
     * esce e di chi entra su quelle unità si controlla a mano, come per gli altri passaggi senza la cifra nel registro.
     *
     * @param  array<int, array<int, array{come: string, motivo: ?string}>>  $passaggi
     * @param  array<int, array<int, array<int, string>>>  $nonDisponibile
     */
    private function senzaLaPartePersonale(Subentro $sub, int $g, ?int $uscente, array &$passaggi, array &$nonDisponibile, bool $conLaCoppia = false): bool
    {
        if (array_key_exists('coppie_personali', (array) $sub->registro)) {
            return false;
        }
        // Una coppia che su questa gestione non c'è non porta niente nel consuntivo.
        if ($conLaCoppia && ! DB::table('saldi')->where('subentro_id', $sub->id)->where('gestione_id', $g)->exists()) {
            return false;
        }
        $decorrenza = substr((string) $sub->decorrenza, 0, 10);
        $unita = [(int) $sub->immobile_id, ...Subentro::where('subentro_padre_id', $sub->id)->pluck('immobile_id')->map(fn ($id) => (int) $id)->all()];
        $attraversano = DB::table('righe_riparto as r')->join('piani_rate as p', 'p.id', '=', 'r.piano_rate_id')
            ->where('p.gestione_id', $g)->where('r.tipo', RigaRiparto::TIPO_AD_PERSONAM)->whereIn('r.immobile_id', $unita)
            ->whereDate('r.competenza_dal', '<', $decorrenza)->whereDate('r.competenza_al', '>=', $decorrenza)
            ->distinct()->pluck('r.immobile_id')->map(fn ($id) => (int) $id)->all();
        if ($attraversano === []) {
            return false;
        }
        $motivo = 'La parte della coppia che viene da spese di una sola unità non è nel registro di questo passaggio, registrato prima che il programma la conservasse: il conguaglio di queste persone su questa unità si controlla a mano.';
        $passaggi[$g][(int) $sub->id] = ['come' => 'non_disponibile', 'motivo' => $motivo];
        foreach (array_filter([$uscente, $sub->anagrafica_entrante_id === null ? null : (int) $sub->anagrafica_entrante_id]) as $aid) {
            foreach ($attraversano as $iid) {
                $nonDisponibile[$g][$aid][$iid] ??= $motivo;
            }
        }

        return true;
    }

    /**
     * Le spese per singole unità non ancora chieste da un piano, alla data: le righe di fattura con l'unità di ogni gestione del condominio,
     * con la scrittura fino alla data. Quelle di una gestione che l'esercizio non ha (l'anno prima) vanno sotto la chiave `0`, la riga «da altre
     * gestioni e da esercizi prima», e la
     * data del documento prima dell'esercizio le dice «nate in esercizi prima».
     *
     * «Chiesta» vuol dire presa da un piano di questo esercizio o di uno prima (quelli di cui B la toglie, o che l'hanno già chiesta), **per
     * importo**: le righe `ad_personam` del riparto con quella riga di fattura dicono quanto il piano ne ha chiesto (un piano che finanzia una parte
     * della fattura ne chiede una parte di ogni riga), e il resto è ancora da chiedere. Per un piano senza il registro del riparto (di prima della
     * 1.11.0-beta.29) le righe della ricostruzione, o, se non si ricostruisce, tutte le righe con l'unità delle sue fatture per intero, e allora la
     * parte personale delle sue quote non si sa: le unità di un piano dell'esercizio così sono «non disponibili». Un piano di un esercizio dopo non
     * cambia il foglio di oggi.
     *
     * L'importo è quello della riga com'è scritto, con il suo segno (imponibile + IVA, come la riga del giornale): una nota di credito è già in
     * meno. Per una fattura con una parte chiesta su un'unità, la fattura e le sue note collegate su quell'unità sono una cifra sola: le righe, più
     * le note, meno il chiesto (il piano che chiede il netto ha già tolto la nota; una nota arrivata dopo il piano resta a credito).
     *
     * Ognuna a chi era titolare di diritto reale (proprietario, poi nudo proprietario, poi usufruttuario, come l'addebito diretto del motore; su
     * un'unità mista anche il ruolo gemello, come il motore) il giorno della fattura; con la competenza scritta su più giorni, per giorni fra chi era
     * titolare in quei giorni, come una spesa comune con la competenza scritta. Fra più titolari per quota.
     *
     * @param array<int, int> $nelleGestioni le gestioni dell'esercizio (id => posizione)
     * @return array{0: array<int, array<int, array<int, list<array<string,mixed>>>>>, 1: array<int, array<int, int>>, 2: array<int, array<int, string>>, 3: array<int, int>}
     */
    private function personali(Esercizio $esercizio, array $nelleGestioni, string $alla, array $stagioni = []): array
    {
        $dopo = CarbonImmutable::parse($alla, 'UTC')->addDay()->format('Y-m-d');
        $inizio = substr((string) $esercizio->data_inizio, 0, 10);

        // I piani fino a questo esercizio.
        $competenza = app(CompetenzaDelPiano::class);
        $piani = PianoRate::where('condominio_id', $esercizio->condominio_id)->orderBy('id')->get()
            ->filter(function (PianoRate $p) use ($competenza, $inizio) {
                $suo = $competenza->esercizioDelPiano($p);

                return $suo !== null && substr((string) $suo->data_inizio, 0, 10) <= $inizio;
            });
        $pianiIds = $piani->pluck('id')->map(fn ($id) => (int) $id)->all();
        // Quanto ogni piano ha chiesto di ogni riga di fattura: la somma delle sue righe `ad_personam`.
        $chiesto = [];
        $conAdPersonam = [];
        // Quanto è già stato chiesto, per riga di fattura, persona e unità (1.13.0-beta.3, tappa 4a, 3.8): lo legge il riporto della chiusura per
        // sapere quanto di una spesa personale è stato chiesto con un piano o un addebito dopo la versione. `riga|persona|unità => [piano => gestione]`.
        $chiestoDi = [];
        $gestioneDelPiano = $piani->pluck('gestione_id', 'id')->map(fn ($g) => (int) $g)->all();
        $gestioneChiesta = [];
        if ($pianiIds !== []) {
            foreach (DB::table('righe_riparto')->whereIn('piano_rate_id', $pianiIds)->where('tipo', RigaRiparto::TIPO_AD_PERSONAM)->whereNotNull('riga_fattura_id')
                ->groupBy('riga_fattura_id', 'piano_rate_id', 'anagrafica_id', 'immobile_id')
                ->select('riga_fattura_id', 'piano_rate_id', 'anagrafica_id', 'immobile_id', DB::raw('SUM(importo) as importo'))->get() as $r) {
                $chiesto[(int) $r->riga_fattura_id] = ($chiesto[(int) $r->riga_fattura_id] ?? 0) + (int) $r->importo;
                $conAdPersonam[(int) $r->piano_rate_id] = true;
                $gestioneChiesta[(int) $r->riga_fattura_id] ??= $gestioneDelPiano[(int) $r->piano_rate_id] ?? 0;
                if ($r->anagrafica_id !== null && $r->immobile_id !== null) {
                    $chiestoDi[(int) $r->riga_fattura_id][(int) $r->anagrafica_id][(int) $r->immobile_id] = ($chiestoDi[(int) $r->riga_fattura_id][(int) $r->anagrafica_id][(int) $r->immobile_id] ?? 0) + (int) $r->importo;
                }
            }
        }
        $conRegistro = $pianiIds === [] ? [] : array_flip(DB::table('righe_riparto')->whereIn('piano_rate_id', $pianiIds)->distinct()->pluck('piano_rate_id')->map(fn ($id) => (int) $id)->all());
        $tutta = [];
        $nonRicostruite = [];
        foreach ($piani as $piano) {
            if (isset($conRegistro[(int) $piano->id])) {
                continue;
            }
            $delPiano = DB::table('piano_rate_fatture as prf')->join('righe_fattura as rf', 'rf.fattura_passiva_id', '=', 'prf.fattura_passiva_id')
                ->where('prf.piano_rate_id', $piano->id)->whereNotNull('rf.immobile_id')->get(['rf.id', 'rf.immobile_id']);
            if ($delPiano->isEmpty()) {
                continue;
            }
            $ricostruite = RataQuote::righeRicostruiteAdPersonam($piano);
            if ($ricostruite !== null) {
                foreach ($ricostruite as $r) {
                    if ($r['riga_fattura_id'] !== null) {
                        $chiesto[(int) $r['riga_fattura_id']] = ($chiesto[(int) $r['riga_fattura_id']] ?? 0) + (int) $r['importo'];
                        $gestioneChiesta[(int) $r['riga_fattura_id']] ??= (int) $piano->gestione_id;
                        if (($r['anagrafica_id'] ?? null) !== null && ($r['immobile_id'] ?? null) !== null) {
                            $chiestoDi[(int) $r['riga_fattura_id']][(int) $r['anagrafica_id']][(int) $r['immobile_id']] = ($chiestoDi[(int) $r['riga_fattura_id']][(int) $r['anagrafica_id']][(int) $r['immobile_id']] ?? 0) + (int) $r['importo'];
                        }
                    }
                }
                $conAdPersonam[(int) $piano->id] = true;

                continue;
            }
            foreach ($delPiano as $r) {
                $tutta[(int) $r->id] = true;
                if (isset($nelleGestioni[(int) $piano->gestione_id]) && $competenza->esercizioDelPiano($piano)?->id === $esercizio->id) {
                    $nonRicostruite[(int) $piano->gestione_id][(int) $r->immobile_id] = 'Il piano «' . $piano->nome . '» non ha il dettaglio del riparto e non si ricostruisce: la parte personale delle sue quote non si sa.';
                }
            }
        }

        $righe = DB::table('righe_fattura as rf')
            ->join('fatture_passive as fp', 'fp.id', '=', 'rf.fattura_passiva_id')
            ->join('fattura_scrittura as fs', 'fs.fattura_passiva_id', '=', 'fp.id')
            ->join('scritture_contabili as sc', 'sc.id', '=', 'fs.scrittura_contabile_id')
            ->where('fp.condominio_id', $esercizio->condominio_id)
            ->whereNotNull('rf.immobile_id')
            ->where('fs.tipo', 'competenza')
            ->whereNull('sc.deleted_at')
            // La fattura datata dopo la fine dell'esercizio e registrata in questo esercizio è di questo esercizio, a fine anno: si conta qui.
            ->where(fn ($q) => $q->where('sc.data_competenza', '<', $dopo)
                ->when($alla >= substr((string) $esercizio->data_fine, 0, 10), fn ($q) => $q->orWhere('sc.esercizio_id', $esercizio->id)))
            ->groupBy('rf.id', 'rf.fattura_passiva_id', 'rf.immobile_id', 'rf.conto_id', 'rf.conto_addebito_id', 'rf.importo_imponibile', 'rf.importo_iva', 'fp.fattura_rettificata_id', 'fp.data_documento', 'fp.competenza_dal', 'fp.competenza_al', 'fp.is_pregresso', 'sc.gestione_id', 'sc.esercizio_id')
            ->orderBy('rf.id')
            ->get(['rf.id', 'rf.fattura_passiva_id', 'rf.immobile_id', 'rf.conto_id', 'rf.conto_addebito_id', 'rf.importo_imponibile', 'rf.importo_iva', 'fp.fattura_rettificata_id', 'fp.data_documento', 'fp.competenza_dal', 'fp.competenza_al', 'fp.is_pregresso', 'sc.gestione_id', 'sc.esercizio_id']);

        // Le fatture con una parte chiesta su un'unità: con le loro note collegate su quell'unità fanno una cifra sola (righe + note − chiesto).
        $chiestoSu = [];
        foreach ($righe as $r) {
            $id = (int) $r->id;
            $lordo = (int) $r->importo_imponibile + (int) $r->importo_iva;
            $quanto = isset($tutta[$id]) ? $lordo : ($chiesto[$id] ?? 0);
            if ($quanto !== 0 || isset($tutta[$id])) {
                $k = (int) ($r->fattura_rettificata_id ?? $r->fattura_passiva_id) . '|' . (int) $r->immobile_id;
                $chiestoSu[$k] = ($chiestoSu[$k] ?? 0) + $quanto;
            }
        }
        $voci = [];
        $gruppi = [];
        foreach ($righe as $r) {
            $lordo = (int) $r->importo_imponibile + (int) $r->importo_iva;
            $k = (int) ($r->fattura_rettificata_id ?? $r->fattura_passiva_id) . '|' . (int) $r->immobile_id;
            if (! isset($chiestoSu[$k])) {
                // Niente chiesto di questa fattura su questa unità: ogni riga per sé, con la sua data.
                $voci[] = ['r' => $r, 'importo' => $lordo, 'righe' => [(int) $r->id]];

                continue;
            }
            if (! isset($gruppi[$k])) {
                // La cifra della fattura sta al posto della sua prima riga.
                $gruppi[$k] = ['r' => $r, 'importo' => -$chiestoSu[$k], 'righe' => []];
                $voci[] = ['gruppo' => $k];
            }
            $gruppi[$k]['importo'] += $lordo;
            $gruppi[$k]['righe'][] = (int) $r->id;
            // La riga della fattura (non della nota) dice la data, la gestione e il legame.
            if ($r->fattura_rettificata_id === null && $gruppi[$k]['r']->fattura_rettificata_id !== null) {
                $gruppi[$k]['r'] = $r;
            }
        }
        $voci = array_map(fn (array $v) => isset($v['gruppo']) ? $gruppi[$v['gruppo']] : $v, $voci);

        $titolari = app(RisolutoreTitolari::class);
        $destinatariDi = [];
        $esito = [];
        $senzaTitolare = [];
        // La natura della gestione della scrittura e la voce della riga: la spesa di un'unità in usufrutto segue la voce, e senza una voce che dica
        // un ruolo solo, su un'ordinaria, può essere dell'usufruttuario (`ordineDelleSpesePersonali`), come nel piano da fatture.
        $tipiDelleGestioni = DB::table('gestioni')->whereIn('id', $righe->pluck('gestione_id')->filter()->unique()->all())->pluck('tipo', 'id')->all();
        $basi = [];
        $ruoliDelleVoci = [];
        $lettoriDelleVoci = [];
        // A chi va la spesa con la data fuori dal periodo, come l'ha scelta l'amministratore nel carrello del piano (`AChiVaLaSpesaVecchia`).
        $scelte = \App\Models\Gestionale\SceltaSpesaSenzaPeriodo::perRighe($righe->pluck('id')->map(fn ($id) => (int) $id)->all());
        $perPersonaDopoIPassaggi = \App\Services\Subentro\SpeseAssegnateNelPassaggio::perRighe(array_keys(array_filter($scelte, fn ($s) => $s->scelta === \App\Models\Gestionale\SceltaSpesaSenzaPeriodo::PERSONA)));
        // Ciò che le chiusure dei rendiconti già approvati hanno portato nel nuovo esercizio, per riga di fattura, unità e persona (tappa 4a, 3.8): in un
        // esercizio dopo, una spesa già portata non si chiede di nuovo. L'esercizio chiuso e quelli prima si leggono com'erano.
        $portate = $this->portateDalleChiusure($esercizio);
        $portateTolte = [];
        $gestioneDellaRiga = [];
        foreach ($righe as $r) {
            $gestioneDellaRiga[(int) $r->id] = (int) ($r->gestione_id ?? 0);
        }
        foreach ($voci as ['r' => $r, 'importo' => $importo, 'righe' => $delleRighe]) {
            // La fattura e le sue note fanno una cifra sola quando una parte è chiesta: il portato è quello di tutte le sue righe, non della sola che la
            // rappresenta. Fattura € 120,00 e nota € −40,00 portate riga per riga, € 50,00 chiesti: € 70,00 e € −40,00, e qui non resta niente.
            $portataDellaRiga = [];
            foreach ($delleRighe as $rid) {
                foreach ($portate[$rid][(int) $r->immobile_id] ?? [] as $aid => $x) {
                    $portataDellaRiga[$aid] = ['importo' => ($portataDellaRiga[$aid]['importo'] ?? 0) + $x['importo'],
                        'esercizi' => array_values(array_unique([...($portataDellaRiga[$aid]['esercizi'] ?? []), ...$x['esercizi']]))];
                }
            }
            $portatoInTutto = (int) array_sum(array_column($portataDellaRiga, 'importo'));
            if ($importo === 0 && $portatoInTutto === 0) {
                continue;
            }
            $giorno = substr((string) ($r->competenza_dal ?? $r->data_documento), 0, 10);
            $fino = $r->competenza_dal !== null && $r->competenza_al !== null ? substr((string) $r->competenza_al, 0, 10) : $giorno;
            $g = isset($nelleGestioni[(int) $r->gestione_id]) ? (int) $r->gestione_id : 0;
            // Una spesa personale di una stagione si conta una volta sola, nell'esercizio in cui è scritta (Coda 984, scettico M4): non si riporta negli altri
            // esercizi della stessa stagione, dove ricomparirebbe come «di esercizi prima» e si conterebbe due volte.
            if ($g !== 0 && isset($stagioni[$g]) && $r->esercizio_id !== null && (int) $r->esercizio_id !== (int) $esercizio->id
                && in_array((int) $r->esercizio_id, $stagioni[$g]['esercizi_ids'], true)) {
                continue;
            }
            $iid = (int) $r->immobile_id;
            // Ciò che una chiusura ha già portato di questa riga resta aperto sul giornale finché la 4b non lo muove: il controllo CA lo conta fra le spese dette.
            if ($portatoInTutto !== 0) {
                $portateTolte[$iid] = ($portateTolte[$iid] ?? 0) + $portatoInTutto;
            }
            // Tutta la riga è già stata portata: non c'è più. Le parti dei giorni senza titolare non sono mai state portate, quindi non pareggiano.
            if ($portatoInTutto !== 0 && $portatoInTutto === $importo) {
                continue;
            }
            // La spesa vecchia senza periodo, come nel piano da fatture (`CalcoloQuoteService::giornoDellaSpesaPersonale`): su una gestione ordinaria
            // dell'esercizio, senza la competenza scritta, con il giorno della fattura prima della base o pregressa, non si indovina chi era titolare quando
            // il costo è maturato, e si divide sui giorni della base, quella delle spese comuni senza competenza (la gestione dentro l'esercizio).
            // Su una gestione che l'esercizio non ha (la riga «da altre gestioni»), la regola della gestione su cui la spesa è scritta: la sua base nel suo
            // esercizio, come il piano di quella gestione e il consuntivo del suo anno. Senza, la stessa spesa letta da due esercizi andava a due persone.
            $gDellaRiga = (int) ($r->gestione_id ?? 0);
            $base = $gDellaRiga === 0 || ($r->competenza_dal !== null && $r->competenza_al !== null) ? null
                : ($g !== 0 ? ($basi[$g] ??= $this->baseDellaGestione($g, $esercizio))
                    : ($basi['altra|' . $gDellaRiga . '|' . (int) ($r->esercizio_id ?? 0)] ??= $this->baseDellaGestioneNelSuoEsercizio($gDellaRiga, $r->esercizio_id === null ? null : (int) $r->esercizio_id)));
            // La fattura datata dopo la fine della base è fuori dal periodo come quella di prima: la stessa regola, e la stessa scelta.
            $sulleBase = $base !== null && NaturaGestione::daStringa($tipiDelleGestioni[$gDellaRiga] ?? null) !== NaturaGestione::Straordinaria
                && ((bool) $r->is_pregresso || substr((string) $r->data_documento, 0, 10) < $base->dal->toDateString()
                    || substr((string) $r->data_documento, 0, 10) > $base->al->toDateString());
            $scelta = $sulleBase && ! (bool) $r->is_pregresso ? ($scelte[(int) $r->id] ?? null) : null;
            $allaPersona = $scelta?->scelta === \App\Models\Gestionale\SceltaSpesaSenzaPeriodo::PERSONA && $scelta->anagrafica_id !== null ? (int) $scelta->anagrafica_id : null;
            // La persona indicata che non è più titolare dell'unità fra il giorno della fattura e la base (un passaggio annullato): come il motore in
            // sola lettura (`CalcoloQuoteService::giornoDellaSpesaPersonale`), la spesa torna sui giorni della base, non a chi non è più condòmino.
            if ($allaPersona !== null && \App\Services\Gestionale\AChiVaLaSpesaVecchia::trattoDellaPersona($iid, $allaPersona,
                substr((string) $r->data_documento, 0, 10), \App\Support\InsiemePeriodi::uno($base)) === null) {
                $allaPersona = null;
            }
            if ($scelta?->scelta === \App\Models\Gestionale\SceltaSpesaSenzaPeriodo::GIORNO_DELLA_FATTURA || $allaPersona !== null) {
                $sulleBase = false;
            }
            if ($sulleBase) {
                $giorno = $base->dal->toDateString();
                $fino = $base->al->toDateString();
            }
            // Un giorno solo (o titolari che non cambiano nei giorni scritti): chi era titolare, per quota. Più tratti: per giorni fra chi era titolare in ognuno.
            $tratti = $this->trattiDellUnita($iid, $giorno, max($giorno, $fino));
            $tipo = $tipiDelleGestioni[(int) $r->gestione_id] ?? null;
            // La voce della riga (`conto_id`, sulle righe scritte prima della 1.9.0), altrimenti la voce dell'addebito: la riga di un'unità scritta dalla
            // pagina della fattura ha la voce comune vuota e la voce scelta in `conto_addebito_id`.
            $idVoce = $r->conto_id ?? $r->conto_addebito_id;
            // Il ruolo della voce com'era in quell'esercizio (Coda 956): il già versato e le spese personali di un anno terminato seguono le percentuali di allora.
            $voce = $idVoce === null ? null : ($ruoliDelleVoci[(int) $idVoce] ??= [RuoloDellaVoce::di((int) $idVoce, $this->millesimiDellaVoce($esercizio, (int) $idVoce, $lettoriDelleVoci))])[0];
            $chiave = $tipo . '|' . ($voce?->value ?? '');
            if (count($tratti) === 1) {
                $pesi = $destinatariDi[$iid . '|' . $giorno . '|' . $chiave] ??= $this->titolariDiDirittoReale($titolari, $iid, $giorno, $this->ordineDelleSpesePersonali($titolari, $iid, $giorno, $tipo, $voce));
                $tratti = [];
            } else {
                $pesi = [];
            }
            if ($allaPersona !== null) {
                // La persona che l'amministratore ha indicato paga tutta la spesa; dopo un passaggio, come l'amministratore l'ha scelta lì
                // (`SpeseAssegnateNelPassaggio::perRighe`, la stessa funzione del motore e del conguaglio).
                $pesi = array_map(fn (int $c) => (float) abs($c), $perPersonaDopoIPassaggi[(int) $r->id] ?? [$allaPersona => 1]);
                $tratti = [];
            }
            $scoperti = 0;
            foreach ($tratti as [$dal, $giorni]) {
                $chi = $destinatariDi[$iid . '|' . $dal . '|' . $chiave] ??= $this->titolariDiDirittoReale($titolari, $iid, $dal, $this->ordineDelleSpesePersonali($titolari, $iid, $dal, $tipo, $voce));
                if ($chi === []) {
                    $scoperti += $giorni;

                    continue;
                }
                $somma = array_sum($chi);
                foreach ($chi as $aid => $quota) {
                    $pesi[$aid] = ($pesi[$aid] ?? 0.0) + $giorni * $quota / ($somma > 0 ? $somma : 1.0);
                }
            }
            if ($scoperti > 0) {
                $pesi[0] = (float) $scoperti;
            }
            if ($pesi === []) {
                $senzaTitolare[$g][$iid] = ($senzaTitolare[$g][$iid] ?? 0) + $importo;

                continue;
            }
            $parti = $importo === 0 ? [] : (count($pesi) === 1 ? [array_key_first($pesi) => $importo] : MoneyHelper::ripartisciPerQuote($importo, $pesi));
            // Chi aveva la sua parte già portata e ora non c'è fra chi la deve (il titolare è cambiato): il suo riporto si toglie come credito, perché la
            // cifra di chi la deve adesso è intera.
            foreach ($portataDellaRiga as $aid => $_) {
                $parti[$aid] ??= 0;
            }
            foreach ($parti as $aid => $parte) {
                if ((int) $aid === 0) {
                    $senzaTitolare[$g][$iid] = ($senzaTitolare[$g][$iid] ?? 0) + $parte;

                    continue;
                }
                $portata = (int) ($portataDellaRiga[(int) $aid]['importo'] ?? 0);
                $parte -= $portata;
                if ($parte === 0) {
                    continue;
                }
                $entrata = ['riga_fattura_id' => (int) $r->id, 'fattura_passiva_id' => (int) $r->fattura_passiva_id, 'gestione_id' => $gDellaRiga,
                    'giorno' => $sulleBase ? substr((string) $r->data_documento, 0, 10) : $giorno,
                    'importo' => $parte, 'esercizio_prima' => substr((string) $r->data_documento, 0, 10) < $inizio,
                    // La spesa senza periodo divisa sui giorni della base: le stampe dicono quei giorni, non il solo giorno della fattura.
                    'divisa_sui_giorni' => $sulleBase ? $base->toArray() : null];
                if ($portata !== 0) {
                    // Quanto una chiusura ne ha già portato nel nuovo esercizio, e con quale esercizio: la spiegazione lo dice.
                    $entrata['gia_portata'] = $portata;
                    $entrata['portata_con'] = $portataDellaRiga[(int) $aid]['esercizi'];
                }
                $esito[$g][$aid][$iid][] = $entrata;
            }
        }

        // Le spese personali già chieste, per persona e unità, con la gestione della riga: anche dove il non chiesto è zero.
        $chieste = [];
        foreach ($chiestoDi as $rigaId => $perPersona) {
            $gestioneId = $gestioneDellaRiga[$rigaId] ?? ($gestioneChiesta[$rigaId] ?? 0);
            $g = isset($nelleGestioni[$gestioneId]) ? $gestioneId : 0;
            foreach ($perPersona as $aid => $perUnita) {
                foreach ($perUnita as $iid => $importo) {
                    if ($importo !== 0) {
                        $chieste[$g][$aid][$iid][] = ['riga_fattura_id' => $rigaId, 'gestione_id' => $gestioneId, 'importo' => $importo];
                    }
                }
            }
        }

        // La parte personale delle quote dei piani fino a questo esercizio ancora da emettere, per unità: chiesta, ma ancora fra le anticipazioni aperte.
        $nonEmesse = [];
        if ($conAdPersonam !== []) {
            foreach (app(LetturaDebiti::class)->quoteDeiPianiPerUnita((int) $esercizio->condominio_id, array_keys($conAdPersonam), $alla) as $perGestione) {
                foreach ($perGestione as $perUnita) {
                    foreach ($perUnita as $iid => $q) {
                        $nonEmesse[(int) $iid] = ($nonEmesse[(int) $iid] ?? 0) + (int) ($q['personale_non_emessa'] ?? 0);
                    }
                }
            }
        }

        return [$esito, $senzaTitolare, $nonRicostruite, $nonEmesse, $chieste, $portateTolte];
    }

    /**
     * Ciò che le chiusure valide e approvate dei rendiconti di esercizi **prima** di questo hanno già portato nel nuovo esercizio come spesa personale, per
     * riga di fattura, unità e persona (1.13.0-beta.3, tappa 4a, 3.8). La chiusura lo conserva riga per riga in `righe.persone[].personali`.
     * L'esercizio chiuso e quelli prima si leggono com'erano: non toglie niente. La chiusura con il riporto rinviato non ha portato niente.
     *
     * @return array<int, array<int, array<int, array{importo: int, esercizi: list<string>}>>> riga di fattura => unità => persona
     */
    private function portateDalleChiusure(Esercizio $esercizio): array
    {
        $inizio = substr((string) $esercizio->data_inizio, 0, 10);
        $prima = Esercizio::where('condominio_id', $esercizio->condominio_id)->whereDate('data_fine', '<', $inizio)->pluck('nome', 'id')->all();
        if ($prima === []) {
            return [];
        }
        $portate = [];
        foreach (\App\Models\Gestionale\ChiusuraEsercizio::valide()->where('stato', \App\Models\Gestionale\ChiusuraEsercizio::APPROVATA)
            ->where('condominio_id', $esercizio->condominio_id)->whereIn('esercizio_id', array_keys($prima))->orderBy('id')->get() as $chiusura) {
            foreach ((array) ($chiusura->righe['persone'] ?? []) as $p) {
                $aid = (int) ($p['anagrafica_id'] ?? 0);
                $iid = (int) ($p['immobile_id'] ?? 0);
                foreach ((array) ($p['personali'] ?? []) as $voce) {
                    $rid = (int) ($voce['riga_fattura_id'] ?? 0);
                    if ($rid === 0 || $aid === 0 || (int) ($voce['importo'] ?? 0) === 0) {
                        continue;
                    }
                    $dove = &$portate[$rid][$iid][$aid];
                    $dove ??= ['importo' => 0, 'esercizi' => []];
                    $dove['importo'] += (int) $voce['importo'];
                    $dove['esercizi'][$prima[(int) $chiusura->esercizio_id]] = $prima[(int) $chiusura->esercizio_id];
                    unset($dove);
                }
            }
        }
        foreach ($portate as &$perUnita) {
            foreach ($perUnita as &$perPersona) {
                foreach ($perPersona as &$p) {
                    $p['esercizi'] = array_values($p['esercizi']);
                }
            }
        }

        return $portate;
    }

    /**
     * La base di una gestione ordinaria nell'esercizio, la stessa del motore per le spese comuni senza competenza (`CalcoloQuoteService::preparaConsuntivo`):
     * i giorni della gestione dentro l'esercizio, o l'esercizio se la gestione non ha le due date o non ha un giorno in comune con lui.
     */
    private function baseDellaGestione(int $gestioneId, Esercizio $esercizio): ?PeriodoCompetenza
    {
        $periodoEsercizio = PeriodoCompetenza::daEsercizio($esercizio);
        $gestione = Gestione::find($gestioneId);
        if ($periodoEsercizio === null || $gestione === null) {
            return $periodoEsercizio;
        }
        // Una stagione: la base delle spese senza periodo è la stagione intera, in tutti e due gli anni (Coda 984, M4).
        if (($stagione = StagioneDelPiano::stato($gestione, $esercizio)) !== null) {
            return $stagione['periodo'];
        }

        return PeriodoCompetenza::daGestione($gestione)?->intersezione($periodoEsercizio) ?? $periodoEsercizio;
    }

    /**
     * La base di una gestione letta da un altro esercizio: i suoi giorni nel suo esercizio (quello a cui è legata; legata a più d'uno, quello della
     * scrittura; a nessuno, le date della gestione). Senza niente di questo, null: la spesa resta al giorno della fattura.
     */
    private function baseDellaGestioneNelSuoEsercizio(int $gestioneId, ?int $esercizioDellaScrittura): ?PeriodoCompetenza
    {
        $legati = DB::table('esercizio_gestione')->where('gestione_id', $gestioneId)->pluck('esercizio_id')->map(fn ($id) => (int) $id)->all();
        $suo = count($legati) === 1 ? $legati[0] : ($legati !== [] && in_array($esercizioDellaScrittura, $legati, true) ? $esercizioDellaScrittura : null);
        if ($suo !== null && ($esercizio = Esercizio::find($suo)) !== null) {
            return $this->baseDellaGestione($gestioneId, $esercizio);
        }
        $gestione = Gestione::find($gestioneId);

        return $gestione === null ? null : PeriodoCompetenza::daGestione($gestione);
    }

    /**
     * I tratti di un'unità fra due giorni in cui i suoi titolari non cambiano: `[primo giorno, giorni]`, dai giorni di inizio e dai giorni dopo la fine
     * delle sue righe. Un giorno solo: un tratto.
     *
     * @return list<array{0: string, 1: int}>
     */
    private function trattiDellUnita(int $immobileId, string $dal, string $al): array
    {
        if ($dal === $al) {
            return [[$dal, 1]];
        }
        $tagli = [$dal => true];
        foreach (DB::table('anagrafica_immobile')->where('immobile_id', $immobileId)->get(['data_inizio', 'data_fine']) as $r) {
            foreach ([$r->data_inizio === null ? null : substr((string) $r->data_inizio, 0, 10),
                $r->data_fine === null ? null : CarbonImmutable::parse(substr((string) $r->data_fine, 0, 10))->addDay()->format('Y-m-d')] as $giorno) {
                if ($giorno !== null && $giorno > $dal && $giorno <= $al) {
                    $tagli[$giorno] = true;
                }
            }
        }
        $inizi = array_keys($tagli);
        sort($inizi);
        $tratti = [];
        foreach ($inizi as $i => $giorno) {
            $fine = isset($inizi[$i + 1]) ? CarbonImmutable::parse($inizi[$i + 1])->subDay()->format('Y-m-d') : $al;
            $tratti[] = [$giorno, (int) CarbonImmutable::parse($giorno)->diffInDays(CarbonImmutable::parse($fine)) + 1];
        }

        return $tratti;
    }

    /**
     * I titolari di diritto reale nell'ordine della catena del saldo pregresso della gestione (`catenaSaldoSolidale`), e dopo gli altri: in una
     * gestione ordinaria prima l'usufruttuario (art. 1004 c.c.), in una straordinaria prima il nudo proprietario (art. 1005 c.c.).
     *
     * @return list<RuoloAnagraficaImmobile>
     */
    public static function ordineDeiTitolari(?string $tipoGestione): array
    {
        $catena = RuoloAnagraficaImmobile::catenaSaldoSolidale($tipoGestione);

        return [...$catena, ...array_values(array_filter(RuoloAnagraficaImmobile::titolariDiDirittoReale(), fn ($r) => ! in_array($r, $catena, true)))];
    }

    /**
     * L'ordine dei titolari per la spesa di una sola unità in un giorno, la stessa regola del piano da fatture (`CalcoloQuoteService::ordineDellAddebito`).
     * La spesa segue la voce su cui è scritta (`RuoloDellaVoce`): sul solo «Usufruttuario» prima l'usufruttuario, poi il proprietario e il nudo
     * proprietario; sul solo «Proprietario» l'ordine di sempre (`null`). Senza una voce che dica un ruolo solo: su una gestione ordinaria, quando quel
     * giorno l'unità ha delle righe d'usufrutto e ognuna è nata da un passaggio registrato che ha scelto «l'ordinaria all'usufruttuario», prima
     * l'usufruttuario; altrimenti `null`, l'ordine di sempre.
     *
     * @return list<RuoloAnagraficaImmobile>|null
     */
    private function ordineDelleSpesePersonali(RisolutoreTitolari $titolari, int $immobileId, string $giorno, ?string $tipoGestione, ?RuoloAnagraficaImmobile $voce = null): ?array
    {
        if ($voce !== null) {
            return $voce === RuoloAnagraficaImmobile::USUFRUTTUARIO
                ? [RuoloAnagraficaImmobile::USUFRUTTUARIO, RuoloAnagraficaImmobile::PROPRIETARIO, RuoloAnagraficaImmobile::NUDA_PROPRIETA] : null;
        }
        if ($tipoGestione !== 'ordinaria') {
            return null;
        }
        $usufrutti = $titolari->vincolaQuery(DB::table('anagrafica_immobile')->where('immobile_id', $immobileId), PeriodoCompetenza::puntuale($giorno))
            ->where('tipologia', RuoloAnagraficaImmobile::USUFRUTTUARIO->value)->get(['id']);
        $allUsufruttuario = $usufrutti->isNotEmpty() && $usufrutti->every(function ($riga) use ($immobileId) {
            $origine = Subentro::origineDellUsufrutto((int) $riga->id, $immobileId);

            return $origine !== null && ! $origine->ordinariaComeLaVoce();
        });

        return $allUsufruttuario ? [RuoloAnagraficaImmobile::USUFRUTTUARIO, RuoloAnagraficaImmobile::PROPRIETARIO, RuoloAnagraficaImmobile::NUDA_PROPRIETA] : null;
    }

    /**
     * I titolari di diritto reale di un'unità in un giorno, con la loro quota (`anagrafica_id => quota`), nella preferenza dell'addebito diretto. Su
     * un'unità mista anche il ruolo gemello dell'altra parte, per la sua quota, come l'addebito diretto del motore: non il
     * primo ruolo trovato, che darebbe tutto a chi ha la piena proprietà di metà.
     *
     * @return array<int, float>
     */
    public function titolariDiDirittoReale(RisolutoreTitolari $titolari, int $immobileId, string $giorno, ?array $ordine = null): array
    {
        $giornoSolo = PeriodoCompetenza::puntuale($giorno);
        $attivi = $titolari->vincolaQuery(DB::table('anagrafica_immobile')->where('immobile_id', $immobileId), $giornoSolo)
            ->orderBy('data_inizio')->orderBy('id')->get();
        foreach ($ordine ?? RuoloAnagraficaImmobile::titolariDiDirittoReale() as $ruolo) {
            $destinatari = $attivi->where('tipologia', $ruolo->value)->values();
            if ($destinatari->isNotEmpty()) {
                $tutte = $titolari->vincolaQuery(DB::table('anagrafica_immobile')->where('immobile_id', $immobileId))->get();
                $gemelle = (new \App\Services\Riparto\UnitaMista($titolari))->righeGemelle($tutte, $destinatari, $ruolo->value, $giornoSolo);
                if ($gemelle->isNotEmpty()) {
                    $idGemelle = $gemelle->map(fn ($r) => (int) $r->id)->flip()->all();
                    $destinatari = $destinatari->concat($attivi->filter(fn ($r) => isset($idGemelle[(int) $r->id])))->values();
                }
                $pesi = [];
                foreach ($destinatari as $d) {
                    $pesi[(int) $d->anagrafica_id] = ($pesi[(int) $d->anagrafica_id] ?? 0) + (float) $d->quota;
                }

                return $pesi;
            }
        }

        return [];
    }

    /**
     * Le voci con la spesa dell'esercizio che due piani dell'esercizio dividono con periodi diversi (i tratti del capitolo: su un piano sì e sull'altro no,
     * o diversi), quando almeno un'unità delle tabelle della voce cambia nell'esercizio un ruolo che nella voce ha una parte: un titolare di diritto
     * reale sempre, un inquilino solo se la voce gli dà una parte su una tabella dell'unità o le righe del riparto gliene hanno data una
     * ({@see partiDellInquilino()}). `voce => ['piani' => nomi dei piani, 'perche' => titolare|inquilino|titolare_e_inquilino]`. Senza un cambio così i
     * periodi non cambiano la parte di nessuno, e la voce si divide come sempre (con i periodi del primo piano).
     *
     * @param  list<int>  $voci
     * @return array<int, array{piani: list<string>, perche: string}>
     */
    private function vociConPeriodiDiversi($pianiDellEsercizio, array $voci, Esercizio $esercizio, ?Esercizio $finestra = null): array
    {
        $pianiIds = $pianiDellEsercizio->pluck('id')->map(fn ($id) => (int) $id)->all();
        if (count($pianiIds) < 2 || $voci === []) {
            return [];
        }
        $righe = DB::table('piano_rate_capitoli as prc')->join('piani_rate as p', 'p.id', '=', 'prc.piano_rate_id')->whereIn('prc.piano_rate_id', $pianiIds)
            ->orderBy('prc.id')->get(['prc.id', 'prc.conto_id', 'prc.piano_rate_id', 'p.nome']);
        $tratti = DB::table('competenze_capitolo')->whereIn('piano_rate_capitolo_id', $righe->pluck('id')->all())->orderBy('dal')->get(['piano_rate_capitolo_id', 'dal', 'al'])
            ->groupBy('piano_rate_capitolo_id')->map(fn ($t) => $t->map(fn ($x) => substr((string) $x->dal, 0, 10).'/'.substr((string) $x->al, 0, 10))->implode(','));
        $diversi = [];
        foreach ($righe->groupBy('conto_id') as $cid => $perConto) {
            if ($perConto->pluck('piano_rate_id')->unique()->count() < 2) {
                continue;
            }
            if ($perConto->map(fn ($r) => (string) ($tratti[$r->id] ?? ''))->unique()->count() > 1) {
                $diversi[(int) $cid] = $perConto->pluck('nome')->map(fn ($n) => (string) $n)->unique()->values()->all();
            }
        }
        if ($diversi === []) {
            return [];
        }
        // Le voci della spesa che stanno sotto un capitolo con i periodi diversi (la voce stessa, o un suo capitolo).
        $padri = [];
        for ($cerca = $voci, $passi = 0; $cerca !== [] && $passi < 20; $passi++) {
            $nuovi = DB::table('conti')->whereIn('id', $cerca)->whereNotNull('parent_id')->pluck('parent_id', 'id')->map(fn ($id) => (int) $id)->all();
            $padri += $nuovi;
            $cerca = array_values(array_diff(array_unique(array_values($nuovi)), array_keys($padri)));
        }
        // Una stagione guarda i cambi nel periodo intero (Coda 984, punto C dell'inventario): la finestra è l'esercizio con le date della stagione.
        $cambiano = $this->unitaCheCambiano($finestra ?? $esercizio);
        $lettoriDelleVoci = [];
        $conInquilino = array_keys(array_filter($cambiano, fn (array $ruoli) => isset($ruoli[RuoloAnagraficaImmobile::INQUILINO->value])));
        $parti = $conInquilino === [] ? ['per_conto' => []] : $this->partiDellInquilino($conInquilino, $pianiIds, null, $finestra ?? $esercizio);
        $esito = [];
        foreach ($voci as $vid) {
            $capitolo = null;
            for ($c = (int) $vid, $passi = 0; $c !== 0 && $passi < 20; $c = (int) ($padri[$c] ?? 0), $passi++) {
                if (isset($diversi[$c])) {
                    $capitolo = $c;
                    break;
                }
            }
            if ($capitolo === null) {
                continue;
            }
            // Le unità che hanno un millesimo sulle tabelle della voce e del suo capitolo, com'erano in quell'esercizio (Coda 956).
            $lettore = $this->millesimiDellaVoce($esercizio, (int) $vid, $lettoriDelleVoci);
            $tabelleDellaVoce = [];
            foreach ($lettore->legami([(int) $vid, $capitolo]) as $legami) {
                foreach ($legami as $l) {
                    $tabelleDellaVoce[(int) $l->tabella_id] = true;
                }
            }
            $unita = [];
            foreach ($lettore->valori(array_keys($tabelleDellaVoce)) as $perUnita) {
                foreach ($perUnita as $iid => $q) {
                    if ($q['valore'] !== null && (float) $q['valore'] > 0) {
                        $unita[(int) $iid] = (int) $iid;
                    }
                }
            }
            $unita = array_values($unita);
            $titolare = false;
            $inquilino = false;
            foreach (array_intersect_key($cambiano, array_flip($unita)) as $iid => $ruoli) {
                $paga = isset($parti['per_conto'][(int) $vid][$iid]) || isset($parti['per_conto'][$capitolo][$iid]);
                $cambio = self::cambioDellUnita($ruoli, $paga);
                $titolare = $titolare || in_array($cambio, ['titolare', 'titolare_e_inquilino'], true);
                $inquilino = $inquilino || in_array($cambio, ['inquilino', 'titolare_e_inquilino'], true);
            }
            if ($titolare || $inquilino) {
                $esito[(int) $vid] = ['piani' => $diversi[$capitolo], 'perche' => $titolare && $inquilino ? 'titolare_e_inquilino' : ($titolare ? 'titolare' : 'inquilino')];
            }
        }

        return $esito;
    }

    /**
     * Le unità del condominio con un cambio dentro l'esercizio, con i ruoli che cambiano, secondo la regola del motore per ogni unità e ruolo
     * (`RisolutoreTitolari::cambiaTitolaritaNelPeriodo`, D7): una riga che finisce prima dell'ultimo giorno, o che comincia dopo il primo con un
     * predecessore chiuso il giorno prima o con un passaggio registrato. Una riga che comincia dentro l'anno senza né l'uno né l'altro non è un
     * ingresso: quella data è il giorno in cui è stata scritta nel programma, e il motore la fa valere da sempre. Lo leggono la voce con i periodi
     * diversi di due piani e il già versato dell'unità non usato.
     *
     * @return array<int, array<string, true>> unità => ruolo => true
     */
    public function unitaCheCambiano(Esercizio $esercizio): array
    {
        $inizio = substr((string) $esercizio->data_inizio, 0, 10);
        $fine = substr((string) $esercizio->data_fine, 0, 10);
        // Le sole unità con una data dentro l'esercizio; di quelle tutte le righe attive, perché il predecessore può essere chiuso prima dell'esercizio.
        $unita = DB::table('anagrafica_immobile as ai')->join('immobili as i', 'i.id', '=', 'ai.immobile_id')->where('i.condominio_id', $esercizio->condominio_id)
            ->where('ai.attivo', true)
            ->where(fn ($w) => $w->where(fn ($x) => $x->where('ai.data_inizio', '>', $inizio)->where('ai.data_inizio', '<=', $fine))
                ->orWhere(fn ($x) => $x->where('ai.data_fine', '>=', $inizio)->where('ai.data_fine', '<', $fine)))
            ->distinct()->pluck('ai.immobile_id')->map(fn ($id) => (int) $id)->all();
        $periodo = PeriodoCompetenza::daEsercizio($esercizio);
        $risolutore = app(RisolutoreTitolari::class);
        $esito = [];
        foreach (array_chunk($unita, 1000) as $ids) {
            $righe = DB::table('anagrafica_immobile')->whereIn('immobile_id', $ids)->where('attivo', true)
                ->get(['id', 'anagrafica_id', 'immobile_id', 'tipologia', 'quota', 'attivo', 'data_inizio', 'data_fine']);
            foreach ($righe->groupBy(fn ($r) => $r->immobile_id.'|'.$r->tipologia) as $coppia) {
                if ($risolutore->cambiaTitolaritaNelPeriodo($coppia, $periodo)) {
                    $esito[(int) $coppia->first()->immobile_id][(string) $coppia->first()->tipologia] = true;
                }
            }
        }

        return $esito;
    }

    /**
     * Che cosa è cambiato in un'unità, per il già versato dell'unità non usato: `titolare` (un titolare di diritto reale), `inquilino` (un inquilino,
     * quando nella gestione l'inquilino paga una parte), `titolare_e_inquilino`; null se niente che conti.
     *
     * @param  array<string, true>  $ruoli  i ruoli che cambiano nell'unità ({@see unitaCheCambiano()})
     */
    private static function cambioDellUnita(array $ruoli, bool $inquilinoPaga): ?string
    {
        $titolare = array_intersect_key($ruoli, array_flip(array_map(fn (RuoloAnagraficaImmobile $r) => $r->value, RuoloAnagraficaImmobile::titolariDiDirittoReale()))) !== [];
        $inquilino = $inquilinoPaga && isset($ruoli[RuoloAnagraficaImmobile::INQUILINO->value]);

        return match (true) {
            $titolare && $inquilino => 'titolare_e_inquilino',
            $titolare => 'titolare',
            $inquilino => 'inquilino',
            default => null,
        };
    }

    /**
     * Il lettore dei millesimi di quell'esercizio per la gestione della voce (Coda 956): la sua riga vince su quella di tutte. Uno per gestione, tenuto da chi
     * chiama per tutta la sua lettura: ogni lettore legge i legami una volta per voce e i valori una volta per tabella.
     *
     * @param  array<int, MillesimiDellEsercizio>  $lettori  gestione => lettore, quelli già fatti
     */
    private function millesimiDellaVoce(Esercizio $esercizio, int $voceId, array &$lettori): MillesimiDellEsercizio
    {
        $gestione = (int) DB::table('conti')->join('piani_conti', 'piani_conti.id', '=', 'conti.piano_conto_id')->where('conti.id', $voceId)->value('piani_conti.gestione_id');

        return $lettori[$gestione] ??= MillesimiDellEsercizio::per($esercizio, $gestione === 0 ? null : $gestione);
    }

    /**
     * Dove l'inquilino di un'unità paga una parte, per gestione e per conto: una voce con una parte per l'inquilino (percentuale maggiore di zero) su una
     * tabella dove l'unità ha i millesimi (la regola con cui il consuntivo divide), o una riga del riparto dei piani data a un inquilino dell'unità
     * (quello che le rate gli hanno chiesto, anche se la voce è cambiata dopo). Senza l'una e l'altra l'inquilino lì non paga niente: nessuna catena di
     * ripiego porta una parte all'inquilino. La leggono il già versato dell'unità (per gestione) e la voce con i periodi diversi (per conto).
     *
     * @param  list<int>  $unita
     * @param  list<int>  $pianiIds  i piani dell'esercizio
     * Con l'esercizio, le voci che quell'anno ha fotografato (Coda 956) si leggono com'erano: la parte dell'inquilino e i millesimi delle unità di allora.
     *
     * @param  list<int>|null  $gestioni  solo queste gestioni; null, tutte
     * @return array{per_gestione: array<int, array<int, true>>, per_conto: array<int, array<int, true>>}
     */
    private function partiDellInquilino(array $unita, array $pianiIds, ?array $gestioni = null, ?Esercizio $esercizio = null): array
    {
        $esito = ['per_gestione' => [], 'per_conto' => []];
        // Per gestione: un'opera legge l'anno della sua delibera (Coda 1039), e la sua voce può essere fotografata lì e non in questo esercizio.
        $lettori = [];
        $gestioneDi = $esercizio === null ? collect() : DB::table('conti')->join('piani_conti', 'piani_conti.id', '=', 'conti.piano_conto_id')
            ->where('piani_conti.condominio_id', $esercizio->condominio_id)->when($gestioni !== null, fn ($q) => $q->whereIn('piani_conti.gestione_id', $gestioni))
            ->pluck('piani_conti.gestione_id', 'conti.id')
            ->filter(function ($g, $voce) use (&$lettori, $esercizio) {
                $lettori[(int) $g] ??= MillesimiDellEsercizio::per($esercizio, (int) $g);

                return $lettori[(int) $g]->haLaVoce((int) $voce);
            });
        $fotografate = $gestioneDi->keys()->map(fn ($id) => (int) $id)->all();
        $q = DB::table('conto_tabella_ripartizioni as r')->join('conto_tabella_millesimale as ctm', 'ctm.id', '=', 'r.conto_tabella_millesimale_id')
            ->join('conti', 'conti.id', '=', 'ctm.conto_id')->join('piani_conti as pc', 'pc.id', '=', 'conti.piano_conto_id')
            ->join('quote_tabella as qt', 'qt.tabella_id', '=', 'ctm.tabella_id')
            ->whereIn('qt.immobile_id', $unita)->where('qt.valore', '>', 0)
            ->where('r.soggetto', RuoloAnagraficaImmobile::INQUILINO->value)->where('r.percentuale', '>', 0);
        if ($gestioni !== null) {
            $q->whereIn('pc.gestione_id', $gestioni);
        }
        if ($fotografate !== []) {
            $q->whereNotIn('ctm.conto_id', $fotografate);
        }
        $trovate = $q->distinct()->get(['pc.gestione_id', 'ctm.conto_id', 'qt.immobile_id'])->all();
        // Le voci fotografate: le tabelle di allora con una parte per l'inquilino, e le unità che ci avevano un millesimo.
        if ($fotografate !== []) {
            foreach ($gestioneDi->groupBy(fn ($g) => (int) $g, preserveKeys: true) as $g => $voci) {
                $lettore = $lettori[(int) $g];
                $perVoce = $lettore->legami($voci->keys()->map(fn ($id) => (int) $id)->all());
                $valori = $lettore->valori(array_values(array_unique(array_map(fn (object $l) => (int) $l->tabella_id, array_merge(...array_values($perVoce) ?: [[]])))));
                foreach ($perVoce as $voceId => $legami) {
                    foreach ($legami as $l) {
                        if (! collect($l->ripartizioni)->contains(fn ($r) => $r->soggetto === RuoloAnagraficaImmobile::INQUILINO->value && (float) $r->percentuale > 0)) {
                            continue;
                        }
                        foreach ($valori[(int) $l->tabella_id] ?? [] as $iid => $riga) {
                            if (in_array((int) $iid, $unita, true) && $riga['valore'] !== null && (float) $riga['valore'] > 0) {
                                $trovate[] = (object) ['gestione_id' => (int) $g, 'conto_id' => (int) $voceId, 'immobile_id' => (int) $iid];
                            }
                        }
                    }
                }
            }
        }
        if ($pianiIds !== []) {
            $q = DB::table('righe_riparto as rr')->join('piani_rate as p', 'p.id', '=', 'rr.piano_rate_id')->whereIn('rr.piano_rate_id', $pianiIds)
                ->whereIn('rr.immobile_id', $unita)->where('rr.ruolo_risolto', RuoloAnagraficaImmobile::INQUILINO->value)->where('rr.importo', '!=', 0);
            if ($gestioni !== null) {
                $q->whereIn('p.gestione_id', $gestioni);
            }
            array_push($trovate, ...$q->distinct()->get(['p.gestione_id', 'rr.conto_id', 'rr.immobile_id'])->all());
        }
        foreach ($trovate as $x) {
            $esito['per_gestione'][(int) $x->gestione_id][(int) $x->immobile_id] = true;
            if ($x->conto_id !== null) {
                $esito['per_conto'][(int) $x->conto_id][(int) $x->immobile_id] = true;
            }
        }

        return $esito;
    }

    /**
     * Le unità con un cambio di titolare dentro l'esercizio con giorni scoperti fra chi esce e chi entra e senza un passaggio registrato: la frase, per
     * unità. Il motore conta chi entra dalla sua data, come con il passaggio registrato (`RisolutoreTitolari::haPredecessoreChiuso`, il buco fra due
     * titolari), e i giorni in mezzo restano senza titolare; la scheda e i controlli dicono di registrare il passaggio.
     *
     * @return array<int, list<string>>
     */
    private function passaggiNonRegistrati(Esercizio $esercizio): array
    {
        $inizio = substr((string) $esercizio->data_inizio, 0, 10);
        $fine = substr((string) $esercizio->data_fine, 0, 10);
        $righe = DB::table('anagrafica_immobile as ai')->join('immobili as i', 'i.id', '=', 'ai.immobile_id')->where('i.condominio_id', $esercizio->condominio_id)
            ->where('ai.attivo', true)->orderBy('ai.immobile_id')->orderBy('ai.tipologia')->orderBy('ai.data_inizio')
            ->get(['ai.id', 'ai.immobile_id', 'ai.anagrafica_id', 'ai.tipologia', 'ai.data_inizio', 'ai.data_fine']);
        $entranti = DB::table('subentri')->where('condominio_id', $esercizio->condominio_id)->whereNotNull('riga_entrante_id')->pluck('riga_entrante_id')
            ->map(fn ($id) => (int) $id)->flip()->all();
        $trovati = [];
        foreach ($righe->groupBy(fn ($r) => $r->immobile_id.'|'.$r->tipologia) as $coppia) {
            foreach ($coppia as $b) {
                $dal = $b->data_inizio === null ? null : substr((string) $b->data_inizio, 0, 10);
                if ($dal === null || $dal <= $inizio || $dal > $fine || isset($entranti[(int) $b->id])) {
                    continue;
                }
                $vigilia = CarbonImmutable::parse($dal)->subDay()->format('Y-m-d');
                $prima = $coppia->filter(fn ($a) => (int) $a->id !== (int) $b->id && $a->data_fine !== null && substr((string) $a->data_fine, 0, 10) < $dal);
                $contiguo = $coppia->contains(fn ($a) => (int) $a->id !== (int) $b->id && ($a->data_inizio === null || substr((string) $a->data_inizio, 0, 10) < $dal)
                    && ($a->data_fine === null || substr((string) $a->data_fine, 0, 10) >= $vigilia));
                if ($prima->isEmpty() || $contiguo) {
                    continue;
                }
                $a = $prima->sortBy(fn ($x) => substr((string) $x->data_fine, 0, 10))->last();
                $trovati[] = ['iid' => (int) $b->immobile_id, 'esce' => (int) $a->anagrafica_id, 'fino' => substr((string) $a->data_fine, 0, 10), 'entra' => (int) $b->anagrafica_id, 'dal' => $dal];
            }
        }
        if ($trovati === []) {
            return [];
        }
        $nomi = DB::table('anagrafiche')->whereIn('id', array_merge(array_column($trovati, 'esce'), array_column($trovati, 'entra')))->pluck('nome', 'id')->all();
        $unita = \App\Models\Immobile::whereIn('id', array_column($trovati, 'iid'))->get()->mapWithKeys(fn ($i) => [(int) $i->id => (string) $i->etichetta])->all();
        $data = fn (string $d) => CarbonImmutable::parse($d)->format('d/m/Y');
        $esito = [];
        foreach ($trovati as $t) {
            $entra = (string) ($nomi[$t['entra']] ?? '');
            $esito[$t['iid']][] = ($unita[$t['iid']] ?? 'Unità '.$t['iid']).': '.($nomi[$t['esce']] ?? '').' fino al '.$data($t['fino']).', '.$entra.' dal '.$data($t['dal'])
                .', senza un passaggio registrato. '.$entra.' conta dal '.$data($t['dal'])
                .', come se il passaggio fosse registrato: i giorni in mezzo non hanno un titolare e la loro parte non è divisa fra le persone.';
        }

        return $esito;
    }

    /**
     * Le righe dei capitoli dei piani dell'esercizio (`conto_id => id della riga`): la chiave dei tratti di competenza del capitolo
     * del preventivo, che il motore legge allo stesso modo.
     *
     * @return array<int,int>
     */
    private function capitoliDellEsercizio($pianiDellEsercizio): array
    {
        $pianiIds = $pianiDellEsercizio->pluck('id')->all();
        if ($pianiIds === []) {
            return [];
        }

        $capitoli = [];
        foreach (DB::table('piano_rate_capitoli')->whereIn('piano_rate_id', $pianiIds)->orderBy('id')->get(['id', 'conto_id']) as $riga) {
            $capitoli[(int) $riga->conto_id] ??= (int) $riga->id;
        }

        return $capitoli;
    }
}
