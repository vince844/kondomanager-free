<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le combinazioni della pagina «Approva il 2026» (1.13.0-beta.3, tappa 5): il caso A (come il condominio 290 della prova a video), le sue cifre scritte a mano,
 * e i gesti dalle rotte vere. NON contiene nessun it() o test: solo funzioni di supporto.
 *
 * **Il caso A.** Ordinaria 2026 con tre proprietari: Rossi (interno 1, 400 millesimi), Bianchi (interno 2, 300), Galli (interno 3, 300); Verdi è l'inquilino
 * dell'interno 3 e non ha rate a suo nome. Preventivo € 2.400,00 in quattro rate (Rossi € 240,00, Bianchi e Galli € 180,00 a rata), tutte emesse; Rossi non
 * paga la quarta. Spese generali € 2.660,00, e «Acqua» € 300,00 a carico degli inquilini (fuori dal preventivo).
 * Una straordinaria «Tetto 2026», che il 2027 non ha: voce € 6.000,00 in due rate da € 3.000,00 (Rossi € 1.200,00, Bianchi e Galli € 900,00); emessa e pagata
 * la prima, la seconda mai emessa; fattura € 6.240,00. Il verbale approva il consuntivo e non dice il riparto.
 *
 * **Le cifre** si scrivono qui dalle costanti, mai dal motore: ogni funzione `apc…` ha il suo commento.
 */

use App\Models\Esercizio;
use App\Models\Gestionale\ChiusuraEsercizio;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestionale\SceltaInquilinoSenzaRate;
use App\Models\Saldo;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/Beta3_113ChiusuraScenario.php';

// --- Le costanti del caso A (centesimi) ------------------------------------------------------------------------------------------------------------

/** I millesimi di ognuno nella tabella (la somma è mille). */
const APC_MILLESIMI = ['rossi' => 400, 'bianchi' => 300, 'galli' => 300];

const APC_PREVENTIVO = 240000;          // spese generali: preventivo dell'ordinaria, in quattro rate
const APC_SPESA = 266000;               // spese generali: la spesa vera, € 260,00 sopra il preventivo
const APC_ACQUA = 30000;                // «Acqua»: tutta degli inquilini, fuori dal preventivo
const APC_TETTO_VOCE = 600000;          // preventivo del tetto, in due rate
const APC_TETTO_SPESA = 624000;         // la fattura del tetto, € 240,00 sopra il preventivo

/** La quota di una cifra per i millesimi di una persona: tutti i conti del caso tornano all'euro, nessun arrotondamento. */
function apcQuota(int $totale, string $chi): int
{
    return intdiv($totale * APC_MILLESIMI[$chi], 1000);
}

/** Chi ha l'inquilino sull'unità: la parte dell'acqua che sarebbe sua è quella dell'interno 3. */
function apcParteDiVerdi(): int
{
    return apcQuota(APC_ACQUA, 'galli');
}

// --- Il caso A -------------------------------------------------------------------------------------------------------------------------------------

/**
 * @param array{emetti_tetto?: bool} $o `emetti_tetto`: la seconda rata del tetto si emette (con l'emissione vera della pagina del piano rate) prima del clic
 */
function apcCasoA($test, array $o = []): array
{
    $tetto = [];
    $pagate = [];
    foreach (APC_MILLESIMI as $chi => $m) {
        $rata = apcQuota(APC_PREVENTIVO, $chi) / 4;
        $pagate[$chi] = [1 => (int) $rata, 2 => (int) $rata, 3 => (int) $rata] + ($chi === 'rossi' ? [] : [4 => (int) $rata]);
    }
    $s = chiCaso($test, ['versione' => false, 'unita' => ['1' => ['rossi', 400], '2' => ['bianchi', 300], '3' => ['galli', 300]], 'preventivo' => APC_PREVENTIVO, 'spesa' => APC_SPESA,
        'pagate' => $pagate, 'prima_di_terminare' => function (array $s) use (&$tetto, $test) {
            // Verdi, inquilino dell'interno 3, senza rate: «Acqua» è tutta dell'inquilino.
            $acqua = \App\Models\Gestionale\Conto::create(['piano_conto_id' => $s['voce']->piano_conto_id, 'nome' => 'Acqua', 'tipo' => 'spesa', 'natura_spesa' => 'ordinaria', 'importo' => 0]);
            $tabella = DB::table('conto_tabella_millesimale')->where('conto_id', $s['voce']->id)->value('tabella_id');
            $ctm = DB::table('conto_tabella_millesimale')->insertGetId(['conto_id' => $acqua->id, 'tabella_id' => $tabella, 'coefficiente' => 100, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('conto_tabella_ripartizioni')->insert(['conto_tabella_millesimale_id' => $ctm, 'soggetto' => 'inquilino', 'percentuale' => 100, 'created_at' => now(), 'updated_at' => now()]);
            $verdi = bstPersona($s['c'], 'verdi', 951);
            DB::table('anagrafica_immobile')->insert(['anagrafica_id' => $verdi->id, 'immobile_id' => $s['immobili']['3']->id, 'tipologia' => 'inquilino', 'quota' => 100, 'attivo' => true,
                'data_inizio' => '2020-01-01', 'data_fine' => null, 'created_at' => now(), 'updated_at' => now()]);
            bstSpesa($s, $s['e'], APC_ACQUA, '2026-12-10', null, $acqua);

            // «Tetto 2026»: la straordinaria che il 2027 non avrà.
            $g = \App\Models\Gestione::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Tetto 2026', 'tipo' => 'ordinaria', 'data_inizio' => '2026-03-01', 'data_fine' => '2026-12-31']);
            legaAEsercizio($s['e'], $g->id);
            $pc = \App\Models\Gestionale\PianoConto::create(['condominio_id' => $s['c']->id, 'gestione_id' => $g->id, 'nome' => 'PC tetto']);
            $voce = \App\Models\Gestionale\Conto::create(['piano_conto_id' => $pc->id, 'nome' => 'Rifacimento del tetto', 'tipo' => 'spesa', 'natura_spesa' => 'ordinaria', 'importo' => APC_TETTO_VOCE]);
            $c2 = DB::table('conto_tabella_millesimale')->insertGetId(['conto_id' => $voce->id, 'tabella_id' => $tabella, 'coefficiente' => 100, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('conto_tabella_ripartizioni')->insert(['conto_tabella_millesimale_id' => $c2, 'soggetto' => 'proprietario', 'percentuale' => 100, 'created_at' => now(), 'updated_at' => now()]);
            $piano = PianoRate::create(['gestione_id' => $g->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $s['e']->id, 'nome' => 'Rate tetto 2026', 'stato' => 'approvato', 'tipo' => 'ordinario',
                'numero_rate' => 2, 'giorno_scadenza' => 5, 'data_prima_scadenza' => '2026-04-05', 'metodo_distribuzione' => 'tutte_rate', 'applica_saldi' => false, 'data_delibera_assemblea' => '2026-03-10']);
            app(\App\Actions\PianoRate\GeneratePianoRateAction::class)->execute($piano, accettaDestinatari: true, notaDestinatari: 'Prova', esercizio: $s['e']);
            $t = ['g' => $g, 'piano' => $piano] + $s;
            lcdEmetti($test, $t, [1], '2026-12-10');
            foreach (array_keys(APC_MILLESIMI) as $chi) {
                lcdIncassa($test, $t, $chi, [lcdQuota($t, $chi, 1) => apcQuota(APC_TETTO_VOCE, $chi) / 2], '2026-12-10');
            }
            bstSpesa($t, $s['e'], APC_TETTO_SPESA, '2026-12-10', null, $voce);
            // Le rate si calcolano come quelle di un'ordinaria; poi la gestione diventa la straordinaria che è (come nelle prove C14 e C15).
            DB::table('gestioni')->where('id', $g->id)->update(['tipo' => 'straordinaria']);
            DB::table('piani_rate')->where('id', $piano->id)->update(['tipo' => 'straordinario']);
            $tetto = ['g' => $g->fresh(), 'piano' => $piano->fresh(), 'voce' => $voce];
        }]);
    $s['persone']['verdi'] = \App\Models\Anagrafica::where('nome', 'Verdi')->latest('id')->first();
    $s['tetto'] = $tetto;
    // La scelta salvata per Verdi è quella «come prima»: al condominio, cioè la parte è sua. È dentro la versione approvata.
    SceltaInquilinoSenzaRate::create(['condominio_id' => $s['c']->id, 'esercizio_id' => $s['e26']->id, 'gestione_id' => $s['g']->id, 'immobile_id' => $s['immobili']['3']->id,
        'anagrafica_id' => $s['persone']['verdi']->id, 'scelta' => SceltaInquilinoSenzaRate::AL_CONDOMINIO]);
    $s['versione'] = cdpVersione($s['e26']->fresh(), ['riparto_approvato' => null]);
    if ($o['emetti_tetto'] ?? false) {
        // «Emettile adesso»: l'emissione della pagina del piano rate, dopo la versione e prima del clic.
        lcdEmetti($test, ['piano' => $tetto['piano']] + $s, [2], '2027-02-10');
    }

    return $s;
}

// --- Le scelte e le cifre di una combinazione -----------------------------------------------------------------------------------------------------

/** L'importo di «Due importi»: all'inquilino € 50,00. */
const APC_DUE_IMPORTI = 5000;

/** Le quattro scelte per l'inquilino senza rate, con il nome che hanno a video. */
const APC_INQUILINO = ['rimborsa' => SceltaInquilinoSenzaRate::RIMBORSA, 'condominio' => SceltaInquilinoSenzaRate::AL_CONDOMINIO, 'fra_loro' => SceltaInquilinoSenzaRate::FRA_LORO,
    'due' => SceltaInquilinoSenzaRate::DUE_IMPORTI];

/**
 * Le scelte della pagina per una combinazione, come le manda il browser: l'importo di «Due importi» in euro con la virgola, «Emettile adesso» senza la conferma
 * delle rate mai emesse (non ce ne sono più), la gestione finita con la sua scelta.
 *
 * @param array{riparto:string, inquilino:string, mai_emesse:string, gestione:string, non_pagate:string} $c
 */
function apcScelte(array $s, array $c): array
{
    $inquilino = ['gestione_id' => $s['g']->id, 'immobile_id' => $s['immobili']['3']->id, 'anagrafica_id' => $s['persone']['verdi']->id, 'scelta' => APC_INQUILINO[$c['inquilino']],
        'importo_inquilino' => $c['inquilino'] === 'due' ? '50,00' : null, 'nota' => ''];

    return ['riparto' => $c['riparto'], 'rate_non_pagate' => $c['non_pagate'], 'inquilini' => [$inquilino], 'gestioni' => [$s['tetto']['g']->id => $c['gestione']]]
        + ($c['mai_emesse'] === 'conguaglio' ? ['rate_mai_emesse' => ChiusuraEsercizio::NEL_CONGUAGLIO] : []);
}

/** L'altra strada: ogni scelta cambia (le rate mai emesse no, perché «Emettile adesso» non si disfa), per la seconda approvazione dopo «Rifai le scelte». */
function apcAltra(array $c): array
{
    return ['inquilino' => ['condominio' => 'rimborsa', 'rimborsa' => 'fra_loro', 'fra_loro' => 'due', 'due' => 'condominio'][$c['inquilino']],
        'gestione' => $c['gestione'] === 'sua' ? 'ordinaria' : 'sua', 'non_pagate' => $c['non_pagate'] === 'restano' ? 'nel_saldo' : 'restano', 'riparto' => 'riporta'] + $c;
}

/**
 * Le cifre che «Approva» deve lasciare, scritte dalle costanti del caso. Per ogni persona:
 *
 * - `conguaglio`: [ordinaria, tetto], il conguaglio approvato di ogni gestione. Ordinaria: spese generali meno preventivo (€ 260,00 in più, a millesimi:
 *   Rossi € 104,00, Bianchi e Galli € 78,00), più l'acqua (€ 300,00 a millesimi: € 120,00, € 90,00, € 90,00). L'acqua è dell'inquilino; senza un inquilino sull'unità
 *   è del proprietario (Rossi e Bianchi), e sull'interno 3 è di Verdi o di Galli secondo la scelta: con «Al condominio» Verdi ha € 90,00, con «Due importi» € 50,00
 *   e Galli il resto (€ 90,00 − € 50,00), con le altre due Galli ha tutti i € 90,00. Tetto: fattura € 6.240,00 meno voce € 6.000,00, a millesimi.
 * - `riga`: ciò che il riporto scrive per gestione d'origine: il conguaglio, più la quarta rata di Rossi con «Nel saldo», più la seconda rata del tetto (mai emessa,
 *   o emessa e non pagata con «Nel saldo»; emessa con «Restano» resta sulla sua rata).
 * - `dove`: le stesse cifre per gestione d'arrivo: con «Sull'ordinaria» il tetto si somma all'ordinaria, con «Su una sua» ha la sua gestione.
 * - `deve`: quanto la persona deve nel giornale dopo il clic, sapendo che la seconda rata del tetto è sempre un credito del condominio (l'ha emessa lei o la chiusura):
 *   conguagli + la quarta rata di Rossi (resta o nel saldo, è sempre un debito) + la seconda del tetto.
 *
 * @param array{inquilino:string, mai_emesse:string, gestione:string, non_pagate:string} $c
 * @return array{persone: array<string, array{conguaglio: array{ord:int, tetto:int}, riga: array{ord:int, tetto:int}, dove: array{ord:int, tetto:int}, deve:int}>, conguaglio:int, mai_emesse:int, non_pagate:int, riporto:int, righe:int}
 */
function apcAttese(array $c): array
{
    $paga = match ($c['inquilino']) {
        'condominio' => apcParteDiVerdi(),
        'due' => APC_DUE_IMPORTI,
        default => 0,
    };
    $emessa = $c['mai_emesse'] === 'adesso';
    $nelSaldo = $c['non_pagate'] === 'nel_saldo';
    $quarta = intdiv(apcQuota(APC_PREVENTIVO, 'rossi'), 4);
    $esito = ['persone' => [], 'conguaglio' => 0, 'mai_emesse' => 0, 'non_pagate' => 0, 'riporto' => 0, 'righe' => 0];
    foreach (['rossi', 'bianchi', 'galli', 'verdi'] as $chi) {
        $conguaglio = $chi === 'verdi' ? ['ord' => $paga, 'tetto' => 0] : [
            'ord' => apcQuota(APC_SPESA, $chi) - apcQuota(APC_PREVENTIVO, $chi) + apcQuota(APC_ACQUA, $chi) - ($chi === 'galli' ? $paga : 0),
            'tetto' => apcQuota(APC_TETTO_SPESA, $chi) - apcQuota(APC_TETTO_VOCE, $chi)];
        $seconda = $chi === 'verdi' ? 0 : intdiv(apcQuota(APC_TETTO_VOCE, $chi), 2);
        $quartaDi = $chi === 'rossi' ? $quarta : 0;
        $riga = ['ord' => $conguaglio['ord'] + ($nelSaldo ? $quartaDi : 0), 'tetto' => $conguaglio['tetto'] + (! $emessa || $nelSaldo ? $seconda : 0)];
        $dove = $c['gestione'] === 'ordinaria' ? ['ord' => $riga['ord'] + $riga['tetto'], 'tetto' => 0] : $riga;
        $esito['persone'][$chi] = ['conguaglio' => $conguaglio, 'riga' => $riga, 'dove' => $dove, 'deve' => $conguaglio['ord'] + $conguaglio['tetto'] + $quartaDi + $seconda];
        $esito['conguaglio'] += $conguaglio['ord'] + $conguaglio['tetto'];
        $esito['mai_emesse'] += $emessa ? 0 : $seconda;
        $esito['non_pagate'] += ($nelSaldo ? $quartaDi : 0) + ($emessa && $nelSaldo ? $seconda : 0);
        $esito['riporto'] += $riga['ord'] + $riga['tetto'];
        $esito['righe'] += ($riga['ord'] !== 0 ? 1 : 0) + ($riga['tetto'] !== 0 ? 1 : 0);
    }

    return $esito;
}

// --- Le letture e i gesti ---------------------------------------------------------------------------------------------------------------------------

/** I saldi di una persona nel nuovo esercizio, per gestione d'arrivo: l'ordinaria e il tetto. */
function apcSaldi(array $s, string $chi): array
{
    $per = fn (int $gestione) => (int) Saldo::where('esercizio_id', $s['e27']->id)->where('anagrafica_id', $s['persone'][$chi]->id)->where('gestione_id', $gestione)->sum('saldo_iniziale');

    return ['ord' => $per((int) $s['g']->id), 'tetto' => $per((int) $s['tetto']['g']->id)];
}

/** Quanto resta da pagare su una rata di una persona di un piano: l'importo meno il versato. */
function apcRestaSuRata(array $s, PianoRate $piano, string $chi, int $numero): int
{
    $q = \App\Models\Gestionale\RataQuote::findOrFail(lcdQuota(['piano' => $piano] + $s, $chi, $numero));

    return (int) $q->importo - (int) $q->importo_pagato;
}

/** Il giornale: quanto la persona deve (crediti verso condomini, tutto il condominio). */
function apcDeveNelGiornale(array $s, string $chi): int
{
    return gdcPersona($s, $chi)[0];
}

/** Le proprietà della pagina «Approva il 2026» con le scelte nell'indirizzo, come le manda il browser. */
function apcPagina($test, array $s, array $scelte): array
{
    $r = $test->actingAs($test->user)->get(route('admin.gestionale.esercizi.approvazione', ['condominio' => $s['c']->id, 'esercizio' => $s['e26']->id]) . '?' . http_build_query(['scelte' => json_encode($scelte)]));
    $r->assertOk();

    return $r->viewData('page')['props'];
}

/** Un gesto della pagina, dalla rotta: senza errori in sessione. */
function apcGesto($test, array $s, string $rotta, array $dati = [])
{
    return $test->actingAs($test->user)->post(route('admin.gestionale.esercizi.approvazione' . ($rotta === '' ? '.store' : '.' . $rotta), ['condominio' => $s['c']->id, 'esercizio' => $s['e26']->id]), $dati);
}

function apcApprova($test, array $s, array $scelte): void
{
    apcGesto($test, $s, '', ['scelte' => $scelte])->assertSessionHasNoErrors()->assertRedirect(route('admin.gestionale.esercizi.index', $s['c']->id));
}

/** Tutto ciò che il clic ha scritto, a confronto con le cifre scritte a mano per quella combinazione. */
function apcControlla(array $s, array $c): void
{
    $a = apcAttese($c);
    foreach ($a['persone'] as $chi => $p) {
        expect(apcSaldi($s, $chi))->toBe($p['dove'], "i saldi di $chi nel 2027")
            ->and(apcDeveNelGiornale($s, $chi))->toBe($p['deve'], "quanto $chi deve nel giornale");
    }
    $tutti = Saldo::where('esercizio_id', $s['e27']->id)->whereNotNull('chiusura_id');
    expect((int) $tutti->sum('saldo_iniziale'))->toBe($a['riporto'], 'la somma dei saldi della chiusura')->and((int) $tutti->count())->toBe($a['righe'], 'le righe scritte');

    // Le rate: la quarta di Rossi e la seconda del tetto, portate nel saldo o rimaste dove sono.
    $nelSaldo = $c['non_pagate'] === 'nel_saldo';
    $emessa = $c['mai_emesse'] === 'adesso';
    $quarta = intdiv(apcQuota(APC_PREVENTIVO, 'rossi'), 4);
    expect(chiResta($s, 'rossi', 4))->toBe($nelSaldo ? 0 : $quarta, 'la quarta rata di Rossi');
    foreach (['rossi', 'bianchi', 'galli'] as $chi) {
        $seconda = intdiv(apcQuota(APC_TETTO_VOCE, $chi), 2);
        // Mai emessa: la porta il conguaglio. Emessa: segue la scelta delle rate non pagate.
        expect(apcRestaSuRata($s, $s['tetto']['piano'], $chi, 2))->toBe(! $emessa || $nelSaldo ? 0 : $seconda, "la seconda rata del tetto di $chi");
    }
    expect(gdcNonTorna((int) $s['c']->id))->toBe([], 'il giornale della chiusura');

    $chiusura = ChiusuraEsercizio::where('esercizio_id', $s['e26']->id)->latest('id')->firstOrFail();
    // Le quote: portate, hanno il versato che arriva all'importo, lo stato «pagata», la cifra portata e la chiusura; rimaste, non cambiano niente.
    $quote = [['rossi', $s['piano'], 4, $quarta, $nelSaldo]];
    foreach (['rossi', 'bianchi', 'galli'] as $chi) {
        $quote[] = [$chi, $s['tetto']['piano'], 2, intdiv(apcQuota(APC_TETTO_VOCE, $chi), 2), ! $emessa || $nelSaldo];
    }
    foreach ($quote as [$chi, $piano, $numero, $importo, $portata]) {
        $q = \App\Models\Gestionale\RataQuote::findOrFail(lcdQuota(['piano' => $piano] + $s, $chi, $numero));
        if ($portata) {
            expect([(int) $q->importo, (int) $q->riportato, (int) $q->importo_pagato, $q->stato, (int) $q->chiusura_id])->toBe([$importo, $importo, $importo, 'pagata', (int) $chiusura->id], "la rata $numero di $chi, portata");
        } else {
            expect([(int) $q->importo, (int) $q->riportato, (int) $q->importo_pagato, $q->chiusura_id])->toBe([$importo, 0, 0, null], "la rata $numero di $chi, rimasta")->and($q->stato)->not->toBe('pagata');
        }
    }

    expect($chiusura->stato)->toBe(ChiusuraEsercizio::APPROVATA)->and($chiusura->rate_non_pagate)->toBe($c['non_pagate'])
        ->and($chiusura->rate_mai_emesse)->toBe($emessa ? null : ChiusuraEsercizio::NEL_CONGUAGLIO)->and($s['e26']->fresh()->stato)->toBe(Esercizio::APPROVATO)
        ->and((int) $chiusura->nuovo_esercizio_id)->toBe((int) $s['e27']->id)
        ->and(SceltaInquilinoSenzaRate::where('esercizio_id', $s['e26']->id)->sole()->scelta)->toBe(APC_INQUILINO[$c['inquilino']])
        ->and(DB::table('esercizio_gestione')->where('esercizio_id', $s['e27']->id)->where('gestione_id', $s['tetto']['g']->id)->exists())->toBe($c['gestione'] === 'sua');
}

/** Ciò che la pagina dice prima del clic: nessuna scelta che manca, e il totale che il clic scrive. */
function apcControllaLaConferma(array $p, array $c): void
{
    $a = apcAttese($c);
    expect($p['conferma']['mancano'])->toBe([])->and($p['conferma']['si_puo'])->toBeTrue()->and($p['decidere']['da_scegliere'])->toBe(0)
        ->and($p['conferma']['riporto'])->toMatchArray(['totale' => $a['riporto'], 'conguaglio' => $a['conguaglio'], 'non_pagate' => $a['non_pagate'], 'mai_emesse' => $a['mai_emesse'],
            'persone' => count(array_filter($a['persone'], fn (array $x) => $x['riga']['ord'] !== 0 || $x['riga']['tetto'] !== 0))]);
}

/** Le trentadue combinazioni di «Riporta», con i nomi che le scelte hanno a video. */
function apcCombinazioni(): \Generator
{
    $inquilini = ['rimborsa' => 'Rimborsa', 'condominio' => 'Al condominio', 'fra_loro' => 'Non rimborsa', 'due' => 'Due importi'];
    $mai = ['conguaglio' => 'Nel conguaglio', 'adesso' => 'Emettile adesso'];
    $gestioni = ['ordinaria' => 'Sull\'ordinaria', 'sua' => 'Su una sua'];
    $pagate = ['restano' => 'Restano', 'nel_saldo' => 'Nel saldo'];
    foreach ($inquilini as $i => $ni) {
        foreach ($mai as $m => $nm) {
            foreach ($gestioni as $g => $ng) {
                foreach ($pagate as $p => $np) {
                    yield "Riporta · $ni · $nm · $ng · $np" => [['riparto' => 'riporta', 'inquilino' => $i, 'mai_emesse' => $m, 'gestione' => $g, 'non_pagate' => $p]];
                }
            }
        }
    }
}

/** Ciò che il giornale dice prima del clic: la quarta rata di Rossi, e la seconda del tetto se è emessa. */
function apcDevePrima(array $s, array $c): array
{
    $quarta = intdiv(apcQuota(APC_PREVENTIVO, 'rossi'), 4);
    $esito = [];
    foreach (['rossi', 'bianchi', 'galli', 'verdi'] as $chi) {
        $esito[$chi] = ($chi === 'rossi' ? $quarta : 0) + ($c['mai_emesse'] === 'adesso' && $chi !== 'verdi' ? intdiv(apcQuota(APC_TETTO_VOCE, $chi), 2) : 0);
    }

    return $esito;
}

function apcControllaPrima(array $s, array $c): void
{
    foreach (apcDevePrima($s, $c) as $chi => $deve) {
        expect(apcDeveNelGiornale($s, $chi))->toBe($deve, "quanto $chi deve nel giornale prima del clic");
    }
    expect(Saldo::where('esercizio_id', $s['e27']->id)->count())->toBe(0)->and($s['e26']->fresh()->stato)->toBe(Esercizio::TERMINATO);
}

// --- Il caso B: l'accordo di rientro, il saldo scritto a mano, i fondi ----------------------------------------------------------------------------

/**
 * Il caso B, quello che il 290 non ha (di base è il caso della prova della chiusura: Bianchi e Rossi a 500 millesimi, quattro rate da € 300,00, spesa € 2.600,00 su
 * un preventivo di € 2.400,00, quindi un conguaglio di € 100,00 a testa; Bianchi ha pagato solo € 100,00 della quarta, e gli restano € 200,00). Sopra:
 * un accordo di rientro di Bianchi che copre € 100,00 di quella rata, e un saldo scritto a mano sul 2027 di Bianchi, a credito di € 50,00. Il verbale approva anche il riparto.
 */
const APC_B_CONGUAGLIO = 10000;     // spesa € 2.600,00 meno preventivo € 2.400,00, diviso in due
const APC_B_RESTA_QUARTA = 20000;   // la quarta rata di Bianchi: € 300,00 meno € 100,00 pagati
const APC_B_ACCORDO = 10000;        // la parte della rata che l'accordo di rientro tiene
const APC_B_A_MANO = -5000;         // il saldo scritto a mano sul 2027

/** @return array{0: array<string,mixed>, 1: int, 2: int} lo scenario, l'accordo, il saldo a mano */
function apcCasoB($test): array
{
    $s = chiCaso($test);
    $accordo = chiAccordo($s, 'bianchi', 4, APC_B_ACCORDO);
    $mano = Saldo::create(['condominio_id' => $s['c']->id, 'esercizio_id' => $s['e27']->id, 'gestione_id' => $s['g']->id, 'anagrafica_id' => $s['persone']['bianchi']->id,
        'immobile_id' => $s['immobili']['1']->id, 'saldo_iniziale' => APC_B_A_MANO, 'origine' => 'manuale', 'is_applicato' => false, 'descrizione' => 'Acconto']);

    return [$s, $accordo, (int) $mano->id];
}

/**
 * Le scelte del caso B per una combinazione. La scelta dell'accordo si chiede solo con «Nel saldo» per le rate non pagate dell'anno; la mandiamo sempre,
 * come la pagina la tiene finché non la si cambia.
 *
 * @param array{accordo:string, a_mano:string, non_pagate:string} $c
 */
function apcScelteB(array $s, int $accordo, int $mano, array $c): array
{
    return ['rate_non_pagate' => $c['non_pagate'], 'rate_mai_emesse' => ChiusuraEsercizio::NEL_CONGUAGLIO, 'accordi' => [$accordo => $c['accordo']], 'saldi' => [$mano => $c['a_mano']]];
}

/**
 * Le cifre del caso B, a mano. Bianchi: il conguaglio € 100,00; con «Nel saldo» (dell'anno) le sue rate non pagate vanno nel saldo, tranne la parte che un accordo
 * tiene sulla rata se l'accordo resta (€ 100,00 vanno, € 100,00 restano), e tutta se l'accordo va nel saldo (€ 200,00, e l'accordo si chiude). Con «Restano» del
 * 'anno non va niente e l'accordo non si chiede. Il saldo a mano di € −50,00: «Tieni» lo lascia accanto al riporto, «Sostituisci» lo toglie. Rossi: € 100,00.
 *
 * @param array{accordo:string, a_mano:string, non_pagate:string} $c
 * @return array{bianchi: list<int>, rossi: int, resta: int, chiuso: bool, deve: int}
 */
function apcAtteseB(array $c): array
{
    $anno = $c['non_pagate'] === 'nel_saldo';
    $portato = ! $anno ? 0 : ($c['accordo'] === 'nel_saldo' ? APC_B_RESTA_QUARTA : APC_B_RESTA_QUARTA - APC_B_ACCORDO);
    $riporto = APC_B_CONGUAGLIO + $portato;

    return ['bianchi' => $c['a_mano'] === 'tieni' ? [APC_B_A_MANO, $riporto] : [$riporto], 'rossi' => APC_B_CONGUAGLIO, 'resta' => APC_B_RESTA_QUARTA - $portato, 'chiuso' => $anno && $c['accordo'] === 'nel_saldo',
        // Quanto deve Bianchi in tutto non cambia: sono gli stessi € 300,00 (€ 100,00 + € 200,00), e con «Tieni» c'è il credito di € 50,00.
        'deve' => APC_B_CONGUAGLIO + APC_B_RESTA_QUARTA + ($c['a_mano'] === 'tieni' ? APC_B_A_MANO : 0)];
}

function apcControllaB(array $s, int $accordo, array $c): void
{
    $a = apcAtteseB($c);
    expect(chiSaldi($s, 'bianchi'))->toBe($a['bianchi'], 'i saldi di Bianchi')->and(chiSaldi($s, 'rossi'))->toBe([$a['rossi']])->and(chiResta($s, 'bianchi', 4))->toBe($a['resta'], 'la quarta rata di Bianchi')
        ->and(chiDeve($s, 'bianchi'))->toBe($a['deve'], 'quanto deve Bianchi in tutto')->and(chiResta($s, 'rossi', 4))->toBe(0);
    $dopo = DB::table('accordi_rientro')->find($accordo);
    expect($dopo->chiuso_il !== null)->toBe($a['chiuso'], 'l\'accordo è chiuso')->and($dopo->nota_chiusura)->toBe($a['chiuso'] ? 'Rate portate nel 2027 con la chiusura del 2026' : null);
    // Il giornale: il conguaglio e la quarta rata sono debiti, il saldo a mano non è nel giornale.
    expect(apcDeveNelGiornale($s, 'bianchi'))->toBe(APC_B_CONGUAGLIO + APC_B_RESTA_QUARTA)->and(apcDeveNelGiornale($s, 'rossi'))->toBe(APC_B_CONGUAGLIO)->and(gdcNonTorna((int) $s['c']->id))->toBe([]);
    $chiusura = ChiusuraEsercizio::where('esercizio_id', $s['e26']->id)->latest('id')->firstOrFail();
    expect($chiusura->stato)->toBe(ChiusuraEsercizio::APPROVATA)->and($chiusura->rate_non_pagate)->toBe($c['non_pagate'])->and($s['e26']->fresh()->stato)->toBe(Esercizio::APPROVATO);
}

/** Le otto combinazioni: accordo × saldo a mano × rate non pagate. */
function apcCombinazioniB(): \Generator
{
    foreach (['restano' => 'Restano', 'nel_saldo' => 'Nel saldo'] as $a => $na) {
        foreach (['tieni' => 'Tieni', 'sostituisci' => 'Sostituisci'] as $m => $nm) {
            foreach (['restano' => 'Restano', 'nel_saldo' => 'Nel saldo'] as $p => $np) {
                yield "Accordo: $na · Saldo a mano: $nm · Rate non pagate: $np" => [['accordo' => $a, 'a_mano' => $m, 'non_pagate' => $p]];
            }
        }
    }
}

/** Un'altra strada per la seconda approvazione: ogni scelta cambia. */
function apcAltraB(array $c): array
{
    return ['accordo' => $c['accordo'] === 'restano' ? 'nel_saldo' : 'restano', 'a_mano' => $c['a_mano'] === 'tieni' ? 'sostituisci' : 'tieni', 'non_pagate' => $c['non_pagate'] === 'restano' ? 'nel_saldo' : 'restano'];
}
