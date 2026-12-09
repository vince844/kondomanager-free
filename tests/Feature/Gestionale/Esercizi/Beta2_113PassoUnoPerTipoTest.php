<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2, la prova insieme: il passo 1 del wizard con le registrazioni per tipo (decisione 1228), il ritorno all'apertura dalle pagine dei
 * collegamenti (1229 (1)) e, partendo da un esercizio bloccato, nessun consiglio che non si può seguire (la (v)).
 */

use App\Models\Esercizio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/../Beta51PianoRateScenario.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    \Illuminate\Support\Facades\Storage::fake('local');
});

/** Il 2026 con l'ordinaria e Pulizie a € 1.230,00, nello stato dato; oggi il 04/01/2027. */
function pu1Caso($test, string $stato = Esercizio::IN_CORSO): Beta51Scenario
{
    $test->travelTo('2026-01-10 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['4' => 600, '5' => 400])->titolare('4', 'rossi')->titolare('5', 'verdi')->gestione('Ordinaria');
    app(\App\Services\CondominioService::class)->ensureDefaultConti($s->c);
    $s->voce('Ordinaria', 'Pulizie', 123000, ['Proprietà' => 100]);
    DB::table('esercizi')->where('id', $s->e->id)->update(['stato' => $stato]);
    $test->travelTo('2027-01-04 10:00:00');

    return $s;
}

/** Una registrazione del 2026 con la data, l'importo, la causale e il tipo: dare sui costi, avere sui debiti. */
function pu1Scrittura(Beta51Scenario $s, string $giorno, int $importo, string $causale, string $tipo = 'altro'): int
{
    $adesso = now()->format('Y-m-d H:i:s');
    $conti = DB::table('conti_contabili')->where('condominio_id', $s->c->id)->whereIn('codice', ['PU1-C', 'PU1-D'])->pluck('id', 'codice')->all();
    $costi = $conti['PU1-C'] ?? DB::table('conti_contabili')->insertGetId(['condominio_id' => $s->c->id, 'codice' => 'PU1-C', 'nome' => 'Costi', 'tipo' => 'costo',
        'categoria' => 'costi', 'created_at' => $adesso, 'updated_at' => $adesso]);
    $debiti = $conti['PU1-D'] ?? DB::table('conti_contabili')->insertGetId(['condominio_id' => $s->c->id, 'codice' => 'PU1-D', 'nome' => 'Debiti', 'tipo' => 'passivo',
        'categoria' => 'debiti', 'created_at' => $adesso, 'updated_at' => $adesso]);
    $sc = DB::table('scritture_contabili')->insertGetId(['condominio_id' => $s->c->id, 'gestione_id' => $s->gestioni['Ordinaria']['g']->id, 'esercizio_id' => $s->e->id,
        'data_registrazione' => $giorno, 'data_competenza' => $giorno, 'numero_protocollo' => 'PU1-' . $giorno . '-' . $importo, 'causale' => $causale,
        'tipo_movimento' => $tipo, 'stato' => 'registrata', 'created_at' => $adesso, 'updated_at' => $adesso]);
    DB::table('righe_scritture')->insert([
        ['scrittura_id' => $sc, 'conto_contabile_id' => $costi, 'tipo_riga' => 'dare', 'importo' => $importo, 'created_at' => $adesso, 'updated_at' => $adesso],
        ['scrittura_id' => $sc, 'conto_contabile_id' => $debiti, 'tipo_riga' => 'avere', 'importo' => $importo, 'created_at' => $adesso, 'updated_at' => $adesso],
    ]);

    return $sc;
}

function pu1Pagina($test, Beta51Scenario $s): array
{
    return $test->actingAs($s->admin)->get(route('admin.gestionale.esercizi.apertura', [$s->c]))->assertOk()->viewData('page')['props'];
}

it('1228 — le registrazioni che passano, per tipo: quante, dal … al …, il totale, le prime cinque e «Elenco completo»; una sola si dice al singolare', function () {
    $s = pu1Caso($this);
    foreach (range(1, 7) as $n) {
        pu1Scrittura($s, '2027-01-0' . $n, 1000 * $n, 'Spesa ' . $n);
    }

    $c = collect(pu1Pagina($this, $s)['controlli'])->firstWhere('chiave', 'oltre_il_confine_passano');

    expect($c['frase'])->toBe('Al clic passano nel 2027: 7 registrazioni (€ 280,00)')
        ->and($c['collegamento'])->toBe(['etichetta' => 'Elenco completo', 'href' => '/admin/gestionale/' . $s->c->id . '/esercizi/' . $s->e->id . '/rendiconto/controlli'])
        ->and($c['righe'])->toBe([])
        ->and($c['motivo'])->toBeNull()
        ->and($c['gruppi'])->toHaveCount(1)
        ->and(\Illuminate\Support\Arr::except($c['gruppi'][0], ['righe']))->toBe(['tipo' => 'altro', 'numero' => 7, 'dal' => '2027-01-01', 'al' => '2027-01-07',
            'importo' => 28000, 'etichetta' => 'Altre registrazioni', 'altre' => 2])
        ->and($c['gruppi'][0]['righe'])->toHaveCount(5)
        ->and(\Illuminate\Support\Arr::except($c['gruppi'][0]['righe'][0], ['href']))->toBe(['descrizione' => 'Spesa 1', 'data' => '2027-01-01', 'importo' => 1000, 'nota' => null]);

    DB::table('scritture_contabili')->where('causale', '!=', 'Spesa 1')->where('condominio_id', $s->c->id)->delete();
    $uno = collect(pu1Pagina($this, $s)['controlli'])->firstWhere('chiave', 'oltre_il_confine_passano');
    expect($uno['gruppi'][0]['etichetta'])->toBe('Altra registrazione')
        ->and($uno['collegamento']['etichetta'])->toBe('Vedi la registrazione');
});

it('1219 e la (v) — partendo da un 2026 bloccato non ci sono i consigli che non si seguono: preventivo non a rate, passaggi, rate da emettere, termine', function () {
    $aperto = collect(pu1Pagina($this, pu1Caso($this))['controlli'])->pluck('chiave')->all();
    expect($aperto)->toContain('preventivo_non_a_rate')->toContain('passaggi_da_registrare')->toContain('termini');

    $bloccato = collect(pu1Pagina($this, pu1Caso($this, Esercizio::BLOCCATO))['controlli'])->pluck('chiave')->all();
    expect($bloccato)->toContain('in_corso')
        ->not->toContain('preventivo_non_a_rate')->not->toContain('passaggi_da_registrare')->not->toContain('da_emettere')->not->toContain('termini');
});

it('1229 (1) — una pagina aperta da un collegamento del passo 1 (`dall_apertura=1`) ha «Torna all\'apertura del 2027»; senza il segno no', function () {
    $s = pu1Caso($this);

    $con = $this->actingAs($s->admin)->get(route('admin.gestionale.saldi.index', [$s->c]) . '?dall_apertura=1')->assertOk()->viewData('page')['props'];
    $senza = $this->actingAs($s->admin)->get(route('admin.gestionale.saldi.index', [$s->c]))->assertOk()->viewData('page')['props'];
    $altro = $this->actingAs($s->admin)->get(route('admin.gestionale.saldi.index', [$s->c]) . '?dall_apertura=2')->assertOk()->viewData('page')['props'];

    expect($con['torna_all_apertura'])->toBe(['href' => '/admin/gestionale/' . $s->c->id . '/esercizi/apertura', 'etichetta' => 'Torna all\'apertura del 2027'])
        ->and($senza['torna_all_apertura'])->toBeNull()
        ->and($altro['torna_all_apertura'])->toBeNull();
});

it('1229 (4) — il termine passato dice che cosa fare, e «Sei mesi per agire» porta alla riga del rendiconto nella dashboard', function () {
    $s = pu1Caso($this);
    $this->travelTo('2027-07-10 10:00:00');

    $c = collect(pu1Pagina($this, $s)['controlli'])->firstWhere('chiave', 'termini');

    expect($c['frase'])->toBe('Il termine per presentare il rendiconto 2026 all\'assemblea era il 29/06/2027: è passato. Convoca l\'assemblea appena puoi: '
        . 'l\'apertura del 2027 non la aspetta')
        ->and($c['collegamento'])->toBe(['etichetta' => 'Sei mesi per agire', 'href' => '/admin/gestionale/' . $s->c->id . '#rendiconto-' . $s->e->id]);
});
