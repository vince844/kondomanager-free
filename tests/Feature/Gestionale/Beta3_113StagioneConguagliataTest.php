<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.3, Coda 1049: il riscaldamento 2026/27 già conguagliato nel 2027 approvato tiene i suoi millesimi quando «Anche per il 2026» si sceglie per
 * un'altra spesa. Gasolio: € 1.800,00 nel 2026 e € 4.200,00 nel 2027, metà a testa, sei rate per € 6.000,00: conguaglio € 0,00. Pulizie 2026: € 1.000,00.
 * Nel 2028 la tabella passa da 500 e 500 a 600 e 400.
 */

use App\Models\Esercizio;
use App\Models\Gestionale\Conto;
use App\Models\Gestionale\PianoConto;
use App\Models\Gestione;
use App\Services\Gestionale\ConsuntivoPerPersona;
use App\Services\Gestionale\MillesimiConIlTerminato;
use App\Services\Gestionale\MillesimiDellEsercizio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

require_once __DIR__.'/Beta3_113StagioneScenario.php';
require_once __DIR__.'/../../Support/Gestionale/ChiusuraDiProva.php';

uses(RefreshDatabase::class);

const SCG_FRASE = '«Riscaldamento» resta con i millesimi di prima: è già conguagliata nel 2027, che è approvato.';

beforeEach(function () {
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    $ruolo = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    foreach (['Accesso pannello amministratore', 'Modifica condomini', 'Visualizza condomini'] as $n) {
        $ruolo->givePermissionTo(Permission::firstOrCreate(['name' => $n, 'guard_name' => 'web']));
    }
    $this->user = \App\Models\User::factory()->create();
    $this->user->assignRole($ruolo);
    $this->withoutVite();
});

/** La stagione, il 2026 e il 2027 terminati, il 2028 in corso. Con `$approvato` il 2027 ha il rendiconto approvato. Con `$pulizie` una spesa dell'ordinaria nel 2026. */
function stcgCaso($test, bool $approvato, bool $pulizie = true): array
{
    $s = bstCaso($test, ['rate' => 3]);
    bstSpesa($s, $s['e26'], 180000, '2026-12-15');
    bstSpesa($s, $s['e27'], 420000, '2027-03-15');
    if ($pulizie) {
        $g = Gestione::create(['condominio_id' => $s['c']->id, 'nome' => 'Ordinaria 2026', 'tipo' => 'ordinaria', 'descrizione' => 'Ordinaria 2026', 'attiva' => true, 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31']);
        legaAEsercizio($s['e26'], $g->id);
        $pc = PianoConto::create(['condominio_id' => $s['c']->id, 'gestione_id' => $g->id, 'nome' => 'Ordinaria 2026']);
        $voce = Conto::create(['piano_conto_id' => $pc->id, 'nome' => 'Pulizie', 'tipo' => 'spesa', 'natura_spesa' => 'ordinaria', 'importo' => 100000]);
        $legame = DB::table('conto_tabella_millesimale')->insertGetId(['conto_id' => $voce->id, 'tabella_id' => $s['tabella']->id, 'coefficiente' => 100, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('conto_tabella_ripartizioni')->insert(['conto_tabella_millesimale_id' => $legame, 'soggetto' => 'proprietario', 'percentuale' => 100, 'created_at' => now(), 'updated_at' => now()]);
        bstSpesa(['g' => $g] + $s, $s['e26'], 100000, '2026-11-15', null, $voce);
    }
    foreach ([['e26', '2027-01-10'], ['e27', '2028-01-20']] as [$quale, $giorno]) {
        $test->travelTo($giorno.' 10:00:00');
        if ($quale === 'e27') {
            Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Esercizio 2028', 'data_inizio' => '2028-01-01', 'data_fine' => '2028-12-31', 'stato' => 'aperto']);
        }
        DB::table('esercizi')->where('id', $s[$quale]->id)->update(['stato' => 'terminato']);
        MillesimiDellEsercizio::scatta($s[$quale]->fresh(), MillesimiDellEsercizio::APERTURA);
    }
    if ($approvato) {
        cdpVersione($s['e27']->fresh());
    }

    return $s;
}

/** «Salva quote» con Rossi e Bianchi ai millesimi dati, e la scelta se c'è. Ritorna la finestra, se compare. */
function stcgCambia($test, array $s, float $rossi, ?string $dal = null): ?array
{
    $righe = DB::table('quote_tabella')->where('tabella_id', $s['tabella']->id)->get()
        ->map(fn ($r) => ['id' => $r->id, 'immobile' => ['id' => $r->immobile_id], 'valore' => (int) $r->immobile_id === (int) $s['immobili']['A']->id ? $rossi : 1000 - $rossi])->all();
    $test->actingAs($test->user)->from('/m')->put(route('admin.gestionale.tabelle.quote.update', [$s['c'], $s['tabella']]),
        ['quote' => $righe, 'created_by' => $test->user->id, 'updated_by' => $test->user->id] + ($dal === null ? [] : ['dal' => $dal]))->assertSessionHasNoErrors();

    return session(MillesimiConIlTerminato::FLASH);
}

/** Il conguaglio della stagione nel 2027, Rossi e Bianchi. @return array{0: int, 1: int} */
function stcgConguaglio(array $s): array
{
    $l = (new ConsuntivoPerPersona())->perEsercizio($s['e27']->fresh());

    return [bstRiga($l, $s, 'rossi')['conguaglio'], bstRiga($l, $s, 'bianchi')['conguaglio']];
}

/** La fotografia del 2026 di Rossi: gestione (0 = tutte) => millesimi. @return array<int, float> */
function stcgFotografia(array $s): array
{
    return DB::table('fotografie_dei_valori as v')->join('fotografie_dei_millesimi as f', 'f.id', '=', 'v.fotografia_id')->where('f.esercizio_id', $s['e26']->id)->where('f.tipo', 'tabella')
        ->where('f.oggetto_id', $s['tabella']->id)->where('v.immobile_id', $s['immobili']['A']->id)->orderBy('f.gestione_id')->pluck('v.valore', 'f.gestione_id')->map(fn ($v) => (float) $v)->all();
}

it('la stagione conguagliata nel 2027 approvato tiene i suoi millesimi: la finestra lo dice, e una seconda correzione non la tocca', function () {
    $s = stcgCaso($this, true);
    $prima = stcgConguaglio($s);

    expect($prima)->toBe([0, 0]);
    $finestra = stcgCambia($this, $s, 600);
    expect(array_column($finestra['scelte'], 'titolo'))->toBe(['Dal 2028', 'Anche per il 2026'])
        ->and($finestra['scelte'][1]['testo'])->toContain(SCG_FRASE)->and($finestra['scelte'][0]['testo'])->not->toContain('Riscaldamento')
        // Le cifre sono quelle delle sole pulizie: Rossi da € 500,00 a € 600,00.
        ->and(collect($finestra['scelte'][1]['cifre'])->pluck('righe')->flatten(1)->firstWhere('nome', $s['persone']['rossi']->nome))->toMatchArray(['prima' => '€ 500,00', 'dopo' => '€ 600,00']);

    stcgCambia($this, $s, 600, 'anche_terminato');
    expect(stcgConguaglio($s))->toBe($prima)->and(stcgFotografia($s))->toBe([0 => 600.0, $s['g']->id => 500.0]);

    stcgCambia($this, $s, 610, 'anche_terminato');
    expect(stcgConguaglio($s))->toBe($prima)->and(stcgFotografia($s))->toBe([0 => 610.0, $s['g']->id => 500.0]);
});

it('con il solo riscaldamento nel 2026 non c\'è niente da chiedere, e il 2027 approvato resta com\'era', function () {
    $s = stcgCaso($this, true, false);
    $prima = stcgConguaglio($s);

    expect(stcgCambia($this, $s, 600))->toBeNull()->and(stcgConguaglio($s))->toBe($prima);
});

it('«Usa questi anche per il 2026», dalla pagina della tabella, lascia ferma la stagione conguagliata', function () {
    $s = stcgCaso($this, true);
    $prima = stcgConguaglio($s);
    stcgCambia($this, $s, 600, 'prossimo');
    expect(stcgFotografia($s))->toBe([0 => 500.0]);

    expect(MillesimiConIlTerminato::perLaRiga($s['c']->id, $s['tabella']->fresh())->usaAnche())->toBeTrue();
    expect(stcgConguaglio($s))->toBe($prima)->and(stcgFotografia($s))->toBe([0 => 600.0, $s['g']->id => 500.0]);
});

it('annullata l\'approvazione del 2027, «Usa questi anche per…» riprende anche la stagione rimasta ferma', function () {
    $s = stcgCaso($this, true);
    stcgCambia($this, $s, 600, 'anche_terminato');
    expect(MillesimiConIlTerminato::perLaRiga($s['c']->id, $s['tabella']->fresh())->usaAnche())->toBeFalse()->and(stcgConguaglio($s))->toBe([0, 0]);

    DB::table('rendiconto_versioni')->where('esercizio_id', $s['e27']->id)->update(['stato' => 'annullata']);
    $riga = MillesimiConIlTerminato::perLaRiga($s['c']->id, $s['tabella']->fresh());
    expect($riga->usaAnche())->toBeTrue()->and(stcgFotografia($s))->toBe([0 => 600.0])
        // Tutti e due gli anni sono di nuovo da approvare: € 6.000,00 a 600 e 400 invece che a metà, € 600,00 di differenza.
        ->and(stcgConguaglio($s))->toBe([60000, -60000]);
});

it('con il 2027 ancora da approvare la stagione segue la correzione, come prima', function () {
    $s = stcgCaso($this, false);
    $finestra = stcgCambia($this, $s, 600);
    expect(json_encode($finestra, JSON_UNESCAPED_UNICODE))->not->toContain('già conguagliata');
    [$rossi, $bianchi] = stcgConguaglio($s);

    stcgCambia($this, $s, 600, 'anche_terminato');
    // € 6.000,00 a 600 e 400: Rossi € 600,00 in più, Bianchi € 600,00 in meno.
    expect(stcgConguaglio($s))->toBe([$rossi + 60000, $bianchi - 60000]);
});

it('la divisione di una voce del riscaldamento conguagliato cambia solo dal 2028, senza domanda', function () {
    $s = stcgCaso($this, true, false);
    $prima = stcgConguaglio($s);
    // Dal 2028 il gasolio è diviso in un altro modo: la pagina della voce dice la differenza con il 2026, ma non offre di riscriverlo.
    DB::table('conto_tabella_ripartizioni')->whereIn('conto_tabella_millesimale_id', DB::table('conto_tabella_millesimale')->where('conto_id', $s['voce']->id)->pluck('id'))->update(['soggetto' => 'inquilino']);
    $riga = MillesimiConIlTerminato::perLaRiga($s['c']->id, null, $s['voce']->fresh());
    expect($riga->riga())->not->toBeNull()->and($riga->riga()['puo_usarli'])->toBeFalse()->and($riga->usaAnche())->toBeFalse()->and(stcgConguaglio($s))->toBe($prima);
});
