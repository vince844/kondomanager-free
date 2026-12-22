<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Lo scenario delle prove della chiusura (1.13.0-beta.3, tappa 4a) e le funzioni per leggere ciò che il clic ha scritto.
 *
 * NON contiene nessun it() o test — solo funzioni di supporto.
 *
 * Il caso di base: ordinaria 2026 da € 2.400,00, Bianchi (interno 1) e Rossi (interno 2) a 500 millesimi, quattro rate da € 300,00 a testa emesse e pagate,
 * tranne la quarta di Bianchi, con un acconto di € 100,00. La spesa è € 2.600,00: il conguaglio di ognuno è € 100,00, e Bianchi deve in tutto € 300,00.
 */

use App\Models\Esercizio;
use App\Models\Gestionale\ChiusuraEsercizio;
use App\Models\Gestionale\Conto;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestionale\RataQuote;
use App\Models\Saldo;
use App\Services\Gestionale\Esercizi\AggancioDellaGestione;
use App\Services\Gestionale\Esercizi\ChiusuraDellEsercizio;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/GestionaleTestHelpers.php';
require_once __DIR__.'/Beta52VoceEntrataScenari.php';
require_once __DIR__.'/LetturaDebitiProva.php';
require_once __DIR__.'/Beta3_113StagioneScenario.php';
require_once __DIR__.'/../../Support/Gestionale/ChiusuraDiProva.php';
require_once __DIR__.'/../../Support/Gestionale/GiornaleDellaChiusura.php';

/**
 * @param array{spesa?: int, emesse?: list<int>, pagate?: array<string, array<int,int>>, unita?: array<string, array{0:string,1:int}>, versione?: bool, agganciata?: bool,
 *     prima_di_terminare?: \Closure, anni?: array{0: array{0:string,1:string}, 1: array{0:string,1:string}}, giorno?: string, preventivo?: int, visibili?: bool} $o
 *     pagate: persona => [numero della rata => centesimi]; `prima_di_terminare` riceve lo scenario con il 2026 ancora in corso; `anni` sono le date dei due
 *     esercizi (un anno a cavallo), e `giorno` quello delle registrazioni; `visibili` è «Rendi visibili ai condòmini» all'emissione
 */
function chiCaso($test, array $o = []): array
{
    $giorno = $o['giorno'] ?? '2026-12-10';
    [$anno, $dopo] = $o['anni'] ?? [['2026-01-01', '2026-12-31'], ['2027-01-01', '2027-12-31']];
    $test->travelTo($giorno . ' 10:00:00');
    $s = lcdScenario($o['unita'] ?? ['1' => ['bianchi', 500], '2' => ['rossi', 500]], 4, 'tutte_rate', [], $o['preventivo'] ?? 240000, '2026-03-05');
    if (isset($o['anni'])) {
        DB::table('esercizi')->where('id', $s['e']->id)->update(['nome' => 'Esercizio 2025/2026', 'data_inizio' => $anno[0], 'data_fine' => $anno[1]]);
        DB::table('gestioni')->where('id', $s['g']->id)->update(['data_inizio' => $anno[0], 'data_fine' => $anno[1]]);
        $s['e'] = $s['e']->fresh();
        $s['g'] = $s['g']->fresh();
    }
    $s['voce'] = Conto::where('nome', 'Spese generali')->latest('id')->first();
    $s['giornale'] = [
        'costi' => DB::table('conti_contabili')->insertGetId(['condominio_id' => $s['c']->id, 'codice' => '60.10', 'nome' => 'Costi', 'tipo' => 'costo', 'categoria' => 'costi', 'created_at' => now(), 'updated_at' => now()]),
        'debiti' => DB::table('conti_contabili')->insertGetId(['condominio_id' => $s['c']->id, 'codice' => '40.10', 'nome' => 'Debiti verso fornitori', 'tipo' => 'passivo',
            'ruolo' => 'debiti_fornitori', 'categoria' => 'debiti', 'created_at' => now(), 'updated_at' => now()]),
        'fornitore' => DB::table('fornitori')->insertGetId(['ragione_sociale' => 'Pulizie Srl', 'soggetto_ritenuta' => false, 'ritenuta_decisa_il' => now(), 'perc_imponibile_ritenuta' => 100,
            'perc_ritenuta' => 4, 'giorni_scadenza' => 30, 'modalita_pagamento_default' => 'bonifico', 'created_at' => now(), 'updated_at' => now()]),
    ];
    $emesse = $o['emesse'] ?? [1, 2, 3, 4];
    if ($emesse !== []) {
        lcdEmetti($test, $s, $emesse, $giorno, $o['visibili'] ?? false);
    }
    foreach ($o['pagate'] ?? ['bianchi' => [1 => 30000, 2 => 30000, 3 => 30000, 4 => 10000], 'rossi' => [1 => 30000, 2 => 30000, 3 => 30000, 4 => 30000]] as $chi => $perRata) {
        foreach ($perRata as $n => $centesimi) {
            $s['incassi'][$chi][$n] = lcdIncassa($test, $s, $chi, [lcdQuota($s, $chi, $n) => $centesimi], $giorno);
        }
    }
    bstSpesa($s, $s['e'], $o['spesa'] ?? 260000, $giorno);
    if (isset($o['prima_di_terminare'])) {
        $o['prima_di_terminare']($s);
    }
    $s['e26'] = $s['e'];
    $s['e27'] = Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => isset($o['anni']) ? 'Esercizio 2026/2027' : 'Esercizio 2027', 'data_inizio' => $dopo[0], 'data_fine' => $dopo[1], 'stato' => 'aperto']);
    if ($o['agganciata'] ?? true) {
        AggancioDellaGestione::aggancia($s['g'], $s['e27']);
    } else {
        // Il nuovo esercizio con un'altra ordinaria: quella del 2026 è finita.
        $s['ordinaria27'] = \App\Models\Gestione::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Ordinaria 2027', 'tipo' => 'ordinaria', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31']);
        legaAEsercizio($s['e27'], $s['ordinaria27']->id);
    }
    DB::table('esercizi')->where('id', $s['e26']->id)->update(['stato' => Esercizio::TERMINATO]);
    $test->travelTo('2027-02-10 10:00:00');
    if ($o['versione'] ?? true) {
        $s['versione'] = cdpVersione($s['e26']->fresh());
    }

    return $s;
}

/** Un esercizio di un altro scenario, dopo di quello che si chiude: `bstCaso` e gli altri lo fanno da sé o no, la versione si ferma qui. */
function chiTermina($test, array $s, string $oggi = '2027-02-10', bool $versione = true): array
{
    DB::table('esercizi')->where('id', $s['e26']->id)->update(['stato' => Esercizio::TERMINATO]);
    $test->travelTo($oggi . ' 10:00:00');
    if ($versione) {
        $s['versione'] = cdpVersione($s['e26']->fresh());
    }

    return $s;
}

/**
 * C8: l'interno 1 è di Galli al 60% e Neri al 40%; Verdi, inquilino, ha la quarta rata da € 300,00, con € 150,00 già versati. `$fino` è l'ultimo giorno di Verdi.
 */
function chiRataDellInquilino($test, ?string $fino = null): array
{
    $s = chiCaso($test, ['versione' => false, 'spesa' => 240000, 'pagate' => ['bianchi' => [4 => 15000], 'rossi' => [1 => 30000, 2 => 30000, 3 => 30000, 4 => 30000]]]);
    foreach (['galli' => 60, 'neri' => 40, 'verdi' => 100] as $chi => $quota) {
        $s['persone'][$chi] = bstPersona($s['c'], $chi, 900 + $quota);
        DB::table('anagrafica_immobile')->insert(['anagrafica_id' => $s['persone'][$chi]->id, 'immobile_id' => $s['immobili']['1']->id, 'tipologia' => $chi === 'verdi' ? 'inquilino' : 'proprietario', 'quota' => $quota,
            'attivo' => $chi !== 'verdi' || $fino === null, 'data_inizio' => '2020-01-01', 'data_fine' => $chi === 'verdi' ? $fino : null, 'created_at' => now(), 'updated_at' => now()]);
    }
    DB::table('anagrafica_immobile')->where('anagrafica_id', $s['persone']['bianchi']->id)->update(['data_fine' => '2019-12-31', 'attivo' => false]);
    $s['quota'] = lcdQuota($s, 'bianchi', 4);
    DB::table('rate_quote')->where('id', $s['quota'])->update(['anagrafica_id' => $s['persone']['verdi']->id]);
    // Anche nel giornale la rata è sua, con l'acconto: la scena la dà a lui dopo averla emessa.
    DB::table('righe_scritture')->where('rata_id', lcdRata($s, 4))->where('anagrafica_id', $s['persone']['bianchi']->id)->update(['anagrafica_id' => $s['persone']['verdi']->id]);
    DB::table('righe_riparto')->where('rata_id', lcdRata($s, 4))->where('anagrafica_id', $s['persone']['bianchi']->id)->delete();
    $s['versione'] = cdpVersione($s['e26']->fresh());

    return $s;
}

/** Il conguaglio di una persona nella lettura di oggi di un esercizio, su tutte le gestioni e le unità. */
function chiConguaglio(Esercizio $e, int $persona): int
{
    $l = app(\App\Services\Gestionale\ConguaglioDelRendiconto::class)->leggi($e->fresh());

    return (int) collect($l['persone'])->sum(fn ($perPersona) => array_sum(array_column($perPersona[$persona] ?? [], 'conguaglio')))
        + (int) array_sum(array_column($l['da_altre_gestioni']['persone'][$persona] ?? [], 'conguaglio'));
}

/** Le scelte del clic: rate non pagate «nel saldo», rate mai emesse nel conguaglio; `$altre` aggiunge o cambia. */
function chiScelte(array $altre = []): array
{
    return $altre + ['rate_non_pagate' => ChiusuraEsercizio::NEL_SALDO, 'rate_mai_emesse' => ChiusuraEsercizio::NEL_CONGUAGLIO];
}

function chiApprova($test, array $s, array $altre = []): ChiusuraEsercizio
{
    return ChiusuraDellEsercizio::approva($s['c'], $s['e26']->fresh(), chiScelte($altre), $test->user);
}

/** I saldi di una persona nel nuovo esercizio: [gestione => centesimi] della chiusura, o la somma di tutto. */
function chiSaldi(array $s, string $chi): array
{
    return Saldo::where('esercizio_id', $s['e27']->id)->where('anagrafica_id', $s['persone'][$chi]->id)->orderBy('id')->pluck('saldo_iniziale')->map(fn ($c) => (int) $c)->all();
}

/** Ciò che resta sulla rata di una persona. */
function chiResta(array $s, string $chi, int $numero): int
{
    $q = RataQuote::findOrFail(lcdQuota($s, $chi, $numero));

    return (int) $q->importo - (int) $q->importo_pagato;
}

/** Quanto deve una persona in tutto: i saldi nel nuovo esercizio e ciò che resta su ogni quota, emessa o no. */
function chiDeve(array $s, string $chi): int
{
    return array_sum(chiSaldi($s, $chi)) + (int) RataQuote::where('anagrafica_id', $s['persone'][$chi]->id)->get()->sum(fn ($q) => (int) $q->importo - (int) $q->importo_pagato);
}

/** Le tabelle che il clic tocca, riga per riga, senza la data di modifica. */
function chiFoto(array $s): array
{
    $foto = [];
    foreach (['saldi' => 'condominio_id', 'scelte_inquilino_senza_rate' => 'condominio_id', 'accordi_rientro' => 'condominio_id'] as $tabella => $colonna) {
        $foto[$tabella] = DB::table($tabella)->where($colonna, $s['c']->id)->orderBy('id')->get();
    }
    $foto['esercizi'] = DB::table('esercizi')->where('condominio_id', $s['c']->id)->orderBy('id')->get(['id', 'stato']);
    $foto['rate_quote'] = DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->join('piani_rate as p', 'p.id', '=', 'rate.piano_rate_id')->where('p.condominio_id', $s['c']->id)
        ->orderBy('rate_quote.id')->get(['rate_quote.*']);
    $gestioni = DB::table('gestioni')->where('condominio_id', $s['c']->id)->pluck('id');
    $foto['esercizio_gestione'] = DB::table('esercizio_gestione')->whereIn('gestione_id', $gestioni)->orderBy('gestione_id')->orderBy('esercizio_id')->get(['esercizio_id', 'gestione_id', 'data_inizio', 'data_fine']);
    $foto['conti'] = DB::table('conti')->whereIn('piano_conto_id', DB::table('piani_conti')->whereIn('gestione_id', $gestioni)->pluck('id'))->orderBy('id')->get();
    $foto['fotografie_del_preventivo'] = DB::table('fotografie_del_preventivo')->whereIn('conto_id', $foto['conti']->pluck('id'))->orderBy('id')->get();

    return array_map(fn ($righe) => $righe->map(fn ($r) => array_diff_key((array) $r, ['updated_at' => true]))->all(), $foto);
}

/** Dopo «Annulla» e dopo «Rifai le scelte» tutto è com'era; poi si approva di nuovo, e le cifre sono le stesse. */
function chiAndataERitorno($test, array $s, array $altre, \Closure $cifre): void
{
    $prima = chiFoto($s);
    $chiusura = chiApprova($test, $s, $altre);
    $attese = $cifre($s);
    ChiusuraDellEsercizio::rifai($s['c'], $s['e26']->fresh(), $test->user);
    expect(chiFoto($s))->toEqual($prima)->and($chiusura->fresh()->stato)->toBe(ChiusuraEsercizio::ANNULLATA);
    chiApprova($test, $s, $altre);
    expect($cifre($s))->toEqual($attese);
    ChiusuraDellEsercizio::annulla($s['c'], $s['e26']->fresh(), ChiusuraEsercizio::ERRORE_MATERIALE, null, $test->user);
    expect(chiFoto($s))->toEqual($prima);
}

/** Un accordo di rientro in corso sulla rata di una persona: tutto ciò che ci resta, o una parte. */
function chiAccordo(array $s, string $chi, int $numero, ?int $coperti): int
{
    $q = RataQuote::findOrFail(lcdQuota($s, $chi, $numero));
    $resta = (int) $q->importo - (int) $q->importo_pagato;
    $a = \App\Models\Gestionale\AccordoRientro::create(['condominio_id' => $s['c']->id, 'anagrafica_id' => $q->anagrafica_id, 'data_accordo' => '2027-01-20', 'fino_al' => '2027-09-30',
        'autorizzato_assemblea' => false, 'registrato_da' => null]);
    $a->rate()->create(['rata_id' => $q->rata_id, 'immobile_id' => $q->immobile_id, 'importo_riconosciuto' => $coperti ?? $resta, 'residuo_iniziale' => $resta]);

    return (int) $a->id;
}
