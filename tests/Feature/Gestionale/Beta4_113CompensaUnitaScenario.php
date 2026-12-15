<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Lo scenario delle prove della compensazione fra le unità della stessa persona (1.13.0-beta.4, Coda 1057). NON contiene nessun it() o test.
 *
 * Il caso di base, sullo scenario della chiusura ({@see chiCaso()}): ordinaria 2026 da € 2.400,00 in quattro rate, Bianchi (interno 1) a 500 millesimi, Rossi
 * con l'interno 2 («l'appartamento», 200 millesimi) e l'interno 3 («il box», 300). La spesa è € 2.150,00: ognuno ha un credito in proporzione (Bianchi
 * − € 125,00, l'appartamento − € 50,00, il box − € 75,00). Le spese personali (€ 170,00 sull'appartamento, € 25,00 sul box) portano l'appartamento a
 * € 120,00 e il box a − € 50,00. Della rata 4 Rossi versa € 220,00 su € 300,00: il denaro va prima alla quota più grande (quella del box), quindi restano
 * € 80,00 dell'appartamento. Con «nel saldo» l'appartamento apre il 2027 con € 200,00, il box con − € 50,00: il caso della Coda.
 */

use App\Models\Gestionale\Conto;
use App\Models\Gestionale\PianoConto;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestione;
use App\Models\Saldo;
use App\Models\Tabella;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/Beta3_113ChiusuraScenario.php';

/**
 * Il caso di base, con le varianti: `personale` (unità => centesimi della spesa personale nell'ordinaria), `pagate` come in {@see chiCaso()} (persona =>
 * [rata => centesimi]; dentro una rata il denaro va prima alla quota più grande), `prima_di_terminare` come in {@see chiCaso()}, `versione` falso per
 * fermarla dopo, `agganciata` come in {@see chiCaso()}.
 *
 * @param  array<string,mixed>  $o
 */
function cmpCaso($test, array $o = []): array
{
    $giorno = '2026-12-10';
    $dopo = $o['prima_di_terminare'] ?? null;

    return chiCaso($test, [
        'unita' => $o['unita'] ?? ['1' => ['bianchi', 500], '2' => ['rossi', 200], '3' => ['rossi', 300]],
        'spesa' => $o['spesa'] ?? 215000,
        'pagate' => $o['pagate'] ?? ['bianchi' => [1 => 30000, 2 => 30000, 3 => 30000, 4 => 30000], 'rossi' => [1 => 30000, 2 => 30000, 3 => 30000, 4 => 22000]],
        'versione' => $o['versione'] ?? true,
        'agganciata' => $o['agganciata'] ?? true,
        'prima_di_terminare' => function (array &$s) use ($o, $giorno, $dopo) {
            foreach ($o['personale'] ?? ['2' => 17000, '3' => 2500] as $unita => $importo) {
                bstSpesaPersonale($s, $s['e'], $importo, $giorno, (string) $unita);
            }
            if ($dopo !== null) {
                $dopo($s);
            }
        },
    ]);
}

/**
 * Una seconda gestione del 2026, finita il 31/12 (il 2027 non la ha): un piano suo di due rate, la stessa tabella, la spesa uguale al preventivo e le spese
 * personali date. `pagate`: persona => [rata => centesimi], come nell'ordinaria; senza, ognuno paga tutto. Rende lo scenario con `g2`, `piano2` e `voce2`.
 *
 * @param  array<string,mixed>  $o
 */
function cmpSecondaGestione($test, array $s, array $o = []): array
{
    $giorno = '2026-12-10';
    $g2 = Gestione::factory()->create(['condominio_id' => $s['c']->id, 'nome' => $o['nome'] ?? 'Riscaldamento', 'tipo' => $o['tipo'] ?? 'ordinaria', 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31']);
    legaAEsercizio($s['e'], $g2->id);
    $pc = PianoConto::create(['condominio_id' => $s['c']->id, 'gestione_id' => $g2->id, 'nome' => 'PC ' . $g2->nome]);
    $preventivo = $o['preventivo'] ?? 100000;
    $voce = Conto::create(['piano_conto_id' => $pc->id, 'nome' => 'Spese ' . $g2->nome, 'tipo' => 'spesa', 'natura_spesa' => $o['tipo'] ?? 'ordinaria', 'importo' => $preventivo]);
    $tabella = Tabella::where('condominio_id', $s['c']->id)->orderBy('id')->firstOrFail();
    $ctm = DB::table('conto_tabella_millesimale')->insertGetId(['conto_id' => $voce->id, 'tabella_id' => $tabella->id, 'coefficiente' => 100, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('conto_tabella_ripartizioni')->insert(['conto_tabella_millesimale_id' => $ctm, 'soggetto' => 'proprietario', 'percentuale' => 100, 'created_at' => now(), 'updated_at' => now()]);
    $piano = PianoRate::create(['gestione_id' => $g2->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $s['e']->id, 'nome' => 'Piano ' . $g2->nome, 'stato' => 'approvato', 'tipo' => 'ordinario',
        'numero_rate' => 2, 'giorno_scadenza' => 5, 'data_prima_scadenza' => '2026-03-05', 'metodo_distribuzione' => 'tutte_rate', 'applica_saldi' => false]
        + (($o['tipo'] ?? 'ordinaria') === 'straordinaria' ? ['data_delibera_assemblea' => '2026-01-20'] : []));
    app(\App\Actions\PianoRate\GeneratePianoRateAction::class)->execute($piano, accettaDestinatari: true, notaDestinatari: 'Prova', esercizio: $s['e']);
    $s2 = ['g' => $g2, 'piano' => $piano, 'voce' => $voce] + $s;
    lcdEmetti($test, $s2, [1, 2], $giorno);
    $rata = fn (int $n) => (int) DB::table('rate')->where('piano_rate_id', $piano->id)->where('numero_rata', $n)->value('id');
    $pagate = $o['pagate'] ?? null;
    if ($pagate === null) {
        foreach ($s['persone'] as $chi => $p) {
            for ($n = 1; $n <= 2; $n++) {
                $pagate[$chi][$n] = (int) DB::table('rate_quote')->where('rata_id', $rata($n))->where('anagrafica_id', $p->id)->sum('importo');
            }
        }
    }
    foreach ($pagate as $chi => $perRata) {
        foreach ($perRata as $n => $centesimi) {
            $faro = (int) DB::table('rate_quote')->where('rata_id', $rata($n))->where('anagrafica_id', $s['persone'][$chi]->id)->value('id');
            if ($centesimi > 0 && $faro > 0) {
                lcdIncassa($test, $s2, $chi, [$faro => $centesimi], $giorno);
            }
        }
    }
    bstSpesa($s2, $s['e'], $o['spesa'] ?? $preventivo, $giorno);
    foreach ($o['personale'] ?? [] as $unita => $importo) {
        bstSpesaPersonale($s2, $s['e'], $importo, $giorno, (string) $unita);
    }

    return $s + ['g2' => $g2, 'piano2' => $piano, 'voce2' => $voce];
}

/** I saldi della chiusura nel 2027: «persona|unità|gestione» => centesimi. */
function cmpSaldi(array $s): array
{
    $per = [];
    foreach (Saldo::where('esercizio_id', $s['e27']->id)->whereNotNull('chiusura_id')->orderBy('id')->get() as $x) {
        $chi = array_search((int) $x->anagrafica_id, array_map(fn ($p) => (int) $p->id, $s['persone']), true);
        $unita = array_search((int) $x->immobile_id, array_map(fn ($i) => (int) $i->id, $s['immobili']), true);
        $per[$chi . '|' . $unita . '|' . DB::table('gestioni')->where('id', $x->gestione_id)->value('nome')] = (int) $x->saldo_iniziale;
    }
    ksort($per);

    return $per;
}

/** Il piano del 2027 sull'ordinaria agganciata, con i saldi: € 2.400,00 in quattro rate, tutto nella prima. */
function cmpPiano27(array $s): PianoRate
{
    DB::table('conti')->where('id', $s['voce']->id)->update(['importo' => 240000]);
    $piano = PianoRate::create(['gestione_id' => $s['g']->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $s['e27']->id, 'nome' => 'Ordinaria 2027', 'stato' => 'bozza', 'tipo' => 'ordinario',
        'numero_rate' => 4, 'giorno_scadenza' => 5, 'data_prima_scadenza' => '2027-03-05', 'metodo_distribuzione' => 'prima_rata', 'applica_saldi' => true]);
    app(\App\Actions\PianoRate\GeneratePianoRateAction::class)->execute($piano, forzaApplicazioneSaldi: true, accettaDestinatari: true, notaDestinatari: 'Prova', esercizio: $s['e27']);

    return $piano->fresh();
}

/** Le quote di un piano per persona e unità: «persona|unità» => centesimi. */
function cmpQuoteDelPiano(array $s, PianoRate $piano): array
{
    $per = [];
    foreach (DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->where('rate.piano_rate_id', $piano->id)->get(['rate_quote.anagrafica_id', 'rate_quote.immobile_id', 'rate_quote.importo']) as $q) {
        $chi = array_search((int) $q->anagrafica_id, array_map(fn ($p) => (int) $p->id, $s['persone']), true);
        $unita = array_search((int) $q->immobile_id, array_map(fn ($i) => (int) $i->id, $s['immobili']), true);
        $per[$chi . '|' . $unita] = ($per[$chi . '|' . $unita] ?? 0) + (int) $q->importo;
    }
    ksort($per);

    return $per;
}

/** La scelta della carta per una persona: `scelta` e, se servono, gli importi «arrivo|unità|origine» => centesimi. */
function cmpScelta(array $s, string $chi, string $scelta = 'compensa', ?array $importi = null): array
{
    return ['anagrafica_id' => (int) $s['persone'][$chi]->id, 'scelta' => $scelta] + ($importi === null ? [] : ['importi' => $importi]);
}

/** Le scritture di chiusura nel 2027, con le righe: [causale => [[conto ruolo, dare/avere, importo, persona, unità, nota]]]. */
function cmpScritture(array $s, string $simile): array
{
    $esito = [];
    foreach (DB::table('scritture_contabili')->where('esercizio_id', $s['e27']->id)->whereNotNull('chiusura_id')->where('causale', 'like', '%' . $simile . '%')->orderBy('id')->get() as $sc) {
        foreach (DB::table('righe_scritture as rs')->join('conti_contabili as cc', 'cc.id', '=', 'rs.conto_contabile_id')->where('rs.scrittura_id', $sc->id)->orderBy('rs.id')
            ->get(['cc.ruolo', 'rs.tipo_riga', 'rs.importo', 'rs.anagrafica_id', 'rs.immobile_id', 'rs.note']) as $r) {
            $chi = $r->anagrafica_id === null ? null : array_search((int) $r->anagrafica_id, array_map(fn ($p) => (int) $p->id, $s['persone']), true);
            $unita = $r->immobile_id === null ? null : array_search((int) $r->immobile_id, array_map(fn ($i) => (int) $i->id, $s['immobili']), true);
            $esito[$sc->causale][] = [$r->ruolo, $r->tipo_riga, (int) $r->importo, $chi, $unita === false ? null : $unita, $r->note];
        }
    }

    return $esito;
}
