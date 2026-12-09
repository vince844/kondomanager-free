<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Coda 987 della 1.13.0-beta.2 (decisione 1192): il preventivo di un riscaldamento a cavallo non è «non a rate» nell'esercizio dopo.
 *
 * Il riscaldamento dal 01/10/2025 al 30/09/2026 ha il preventivo di € 6.000,00 e il piano della stagione nel 2025, dove la stagione comincia (12 rate da
 * € 500,00). Aprendo il 2027, il controllo del 2026 contava solo i piani del 2026: «Gasolio: € 6.000,00 non a rate — chiesti dai piani € 0,00», e
 * consigliava di metterli a rate prima di aprire. Chi lo seguiva chiedeva la stagione due volte. Nel condominio 248 della prova a video: € 3.600,00.
 * Ora per un'ordinaria a cavallo contano i piani della gestione di ogni esercizio; le altre voci restano come prima.
 */

use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestionale\Conto;
use App\Models\Gestionale\PianoConto;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestione;
use App\Models\Immobile;
use App\Models\Tabella;
use App\Services\Gestionale\Esercizi\PreventivoNonARate;
use App\Services\Riparto\StagioneDelPiano;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../GestionaleTestHelpers.php';

uses(RefreshDatabase::class);

/** Il condominio con la generale del 2025 e del 2026 (Pulizie € 1.000,00, senza piano nel 2026) e il riscaldamento con il piano del 2025, generato. */
function snpCaso($test): array
{
    $test->travelTo('2025-09-20 10:00:00');
    $c = Condominio::factory()->create();
    $e25 = Esercizio::factory()->create(['condominio_id' => $c->id, 'nome' => 'Esercizio 2025', 'data_inizio' => '2025-01-01', 'data_fine' => '2025-12-31', 'stato' => 'aperto']);
    $generale = Gestione::factory()->create(['condominio_id' => $c->id, 'nome' => 'Gestione ordinaria', 'tipo' => 'ordinaria', 'data_inizio' => '2025-01-01', 'data_fine' => '2025-12-31']);
    legaAEsercizio($e25, $generale->id);
    $g = Gestione::factory()->create(['condominio_id' => $c->id, 'nome' => 'Riscaldamento 2025/2026', 'tipo' => 'ordinaria', 'data_inizio' => '2025-10-01', 'data_fine' => '2026-09-30']);
    legaAEsercizio($e25, $g->id);
    $pc = PianoConto::create(['condominio_id' => $c->id, 'gestione_id' => $g->id, 'nome' => 'PC Riscaldamento']);
    $gasolio = Conto::create(['piano_conto_id' => $pc->id, 'nome' => 'Gasolio', 'tipo' => 'spesa', 'natura_spesa' => 'ordinaria', 'importo' => 600000]);
    $pcGenerale = PianoConto::create(['condominio_id' => $c->id, 'gestione_id' => $generale->id, 'nome' => 'PC Generale']);
    Conto::create(['piano_conto_id' => $pcGenerale->id, 'nome' => 'Pulizie', 'tipo' => 'spesa', 'natura_spesa' => 'ordinaria', 'importo' => 100000]);
    $tabella = Tabella::create(['condominio_id' => $c->id, 'nome' => 'Riscaldamento', 'tipo' => 'standard', 'quota' => 'millesimi', 'attiva' => true]);
    $ctm = DB::table('conto_tabella_millesimale')->insertGetId(['conto_id' => $gasolio->id, 'tabella_id' => $tabella->id, 'coefficiente' => 100, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('conto_tabella_ripartizioni')->insert(['conto_tabella_millesimale_id' => $ctm, 'soggetto' => 'proprietario', 'percentuale' => 100, 'created_at' => now(), 'updated_at' => now()]);
    foreach (['A' => 'rossi', 'B' => 'bianchi'] as $interno => $chi) {
        $immobile = Immobile::create(['condominio_id' => $c->id, 'tipo' => 'appartamento', 'codice_immobile' => "SNP-{$c->id}-{$interno}", 'nome' => "Interno {$interno}", 'interno' => $interno]);
        DB::table('quote_tabella')->insert(['tabella_id' => $tabella->id, 'immobile_id' => $immobile->id, 'valore' => 500.0, 'created_at' => now(), 'updated_at' => now()]);
        $persona = Anagrafica::forceCreate(['nome' => ucfirst($chi), 'email' => "snp-{$chi}{$c->id}@test.it", 'indirizzo' => 'Via Roma 1',
            'codice_fiscale' => strtoupper(str_pad($chi, 6, 'X')) . str_pad((string) $c->id, 10, '0', STR_PAD_LEFT)]);
        $persona->condomini()->syncWithoutDetaching([$c->id]);
        DB::table('anagrafica_immobile')->insert(['anagrafica_id' => $persona->id, 'immobile_id' => $immobile->id, 'tipologia' => 'proprietario', 'quota' => 100,
            'attivo' => true, 'data_inizio' => '2019-01-01', 'data_fine' => null, 'created_at' => now(), 'updated_at' => now()]);
    }
    $piano = PianoRate::create([
        'gestione_id' => $g->id, 'condominio_id' => $c->id, 'esercizio_id' => $e25->id, 'nome' => 'Riscaldamento 2025/2026', 'stato' => 'approvato', 'tipo' => 'ordinario',
        'numero_rate' => 12, 'giorno_scadenza' => 5, 'data_prima_scadenza' => '2025-10-05', 'metodo_distribuzione' => 'tutte_rate', 'applica_saldi' => false,
    ]);
    // Il piano nomina la sua voce, come lo crea la pagina: è quello che il controllo conta come «chiesto».
    $piano->capitoli()->attach($gasolio->id, ['importo' => 600000, 'note' => 'La stagione']);
    app(\App\Actions\PianoRate\GeneratePianoRateAction::class)->execute($piano, accettaDestinatari: true, notaDestinatari: 'Prova', esercizio: $e25);

    // L'apertura del 2026: il 2025 terminato, il 2026 in corso con la generale e il riscaldamento dal 01/01 al 30/09/2026.
    $test->travelTo('2026-01-03 10:00:00');
    DB::table('esercizi')->where('id', $e25->id)->update(['stato' => 'terminato']);
    $e26 = Esercizio::factory()->create(['condominio_id' => $c->id, 'nome' => 'Esercizio 2026', 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31', 'stato' => 'aperto']);
    legaAEsercizio($e26, $generale->id);
    legaAEsercizio($e26, $g->id);
    DB::table('esercizio_gestione')->where('esercizio_id', $e26->id)->where('gestione_id', $g->id)->update(['data_inizio' => '2026-01-01', 'data_fine' => '2026-09-30']);

    return compact('c', 'e25', 'e26', 'generale', 'g', 'piano');
}

/** Le voci «non a rate» per nome, con il chiesto: nome => [preventivo, chiesto, non a rate], in centesimi. */
function snpVoci(array $esito): array
{
    return collect($esito['voci'])->mapWithKeys(fn ($v) => [$v['nome'] => [$v['preventivo_cents'], $v['chiesto_cents'], $v['non_a_rate_cents']]])->all();
}

it('Coda 987 — nel 2026 il Gasolio del riscaldamento non è «non a rate»: lo chiede il piano della stagione, del 2025', function () {
    $s = snpCaso($this);
    $this->travelTo('2027-01-04 10:00:00');

    expect(StagioneDelPiano::dellaGestione($s['g'], $s['e26']))->not->toBeNull();
    $esito = PreventivoNonARate::dellEsercizio($s['c'], $s['e26']);

    // Prima: «Gasolio: € 6.000,00 non a rate», chiesti dai piani € 0,00. Le Pulizie della generale, senza piano nel 2026, restano.
    expect(snpVoci($esito))->toBe(['Pulizie' => [100000, 0, 100000]])
        ->and($esito['non_a_rate_cents'])->toBe(100000)
        // Il collegamento porta ai piani del 2026, dove quello delle Pulizie si crea: non al piano della stagione, del 2025 (scettico della Coda 987).
        ->and($esito['piani'])->toBe(['etichetta' => 'Apri i piani',
            'href' => route('admin.gestionale.esercizi.piani-rate.index', ['condominio' => $s['c']->id, 'esercizio' => $s['e26']->id], false)]);
});

it('Coda 987 — nel 2025, dove la stagione comincia, il Gasolio è chiesto tutto, come prima; e un riscaldamento dentro l\'esercizio conta solo i suoi piani', function () {
    $s = snpCaso($this);

    expect(snpVoci(PreventivoNonARate::dellEsercizio($s['c'], $s['e25'])))->not->toHaveKey('Gasolio');

    // Il controesempio: un riscaldamento che sta tutto nel 2026 non è una stagione, e il piano del 2025 non lo copre nel 2026.
    $s['g']->update(['data_inizio' => '2026-01-01', 'data_fine' => '2026-09-30']);
    expect(StagioneDelPiano::dellaGestione($s['g']->fresh(), $s['e26']))->toBeNull()
        ->and(snpVoci(PreventivoNonARate::dellEsercizio($s['c'], $s['e26']))['Gasolio'] ?? null)->toBe([600000, 0, 600000]);
});
