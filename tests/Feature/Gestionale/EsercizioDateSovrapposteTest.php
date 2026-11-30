<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Coda 525 (1) — un giorno sta in un esercizio solo: la creazione e la modifica rifiutano le date che si sovrappongono a un altro esercizio del condominio.
 * La modifica le controlla solo se le date cambiano: un esercizio già sovrapposto da una versione di prima si deve poter rinominare. L'elenco degli esercizi
 * dice, sulla riga, con quali si sovrappone.
 *
 * Fonte dell'atteso: le date scritte nelle prove. Che cosa non copre: l'importazione e il ripristino, che scrivono esercizi senza passare dalle richieste.
 */

use App\Models\Esercizio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__ . '/Beta52TotaliScenari.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->user = b52tAdmin();
    b52tSqliteJson();
    $this->c = b52tCondominio()['c'];
    $this->e2025 = esdsEsercizio($this->c, '2025', '2025-01-01', '2025-12-31', 'chiuso');
});

function esdsEsercizio($condominio, string $nome, string $dal, string $al, string $stato = 'chiuso'): Esercizio
{
    return Esercizio::factory()->create(['condominio_id' => $condominio->id, 'nome' => $nome, 'descrizione' => $nome, 'data_inizio' => $dal, 'data_fine' => $al, 'stato' => $stato]);
}

function esdsCrea($test, string $dal, string $al, string $nome = 'Nuovo')
{
    return $test->actingAs($test->user)->from('/nuovo')->post(route('admin.gestionale.esercizi.store', [$test->c]), [
        'nome' => $nome, 'descrizione' => $nome, 'data_inizio' => $dal, 'data_fine' => $al, 'stato' => 'chiuso',
    ]);
}

function esdsModifica($test, Esercizio $e, string $dal, string $al, ?string $nome = null)
{
    return $test->actingAs($test->user)->from('/modifica')->put(route('admin.gestionale.esercizi.update', [$test->c, $e]), [
        'nome' => $nome ?? $e->nome, 'descrizione' => $e->nome, 'data_inizio' => $dal, 'data_fine' => $al, 'stato' => $e->stato,
    ]);
}

const ESDS_RIFIUTO = 'Le date si sovrappongono all\'esercizio «2025» (01/01/2025–31/12/2025): un giorno sta in un esercizio solo.';

it('la creazione rifiuta le date che si sovrappongono, anche di un solo giorno', function (string $dal, string $al) {
    esdsCrea($this, $dal, $al)->assertSessionHasErrors(['data_inizio' => ESDS_RIFIUTO]);

    expect(Esercizio::where('condominio_id', $this->c->id)->count())->toBe(1);
})->with([
    'un giorno in comune' => ['2025-12-31', '2026-12-30'],
    'dentro' => ['2025-03-01', '2025-04-30'],
    'intorno' => ['2024-01-01', '2026-12-31'],
]);

it('la creazione accetta le date accanto, e quelle di un altro condominio non contano', function () {
    esdsEsercizio(b52tCondominio()['c'], '2026 altrove', '2026-01-01', '2026-12-31');
    esdsCrea($this, '2026-01-01', '2026-12-31')->assertSessionHasNoErrors();
    esdsCrea($this, '2024-01-01', '2024-12-31', '2024')->assertSessionHasNoErrors();

    expect(Esercizio::where('condominio_id', $this->c->id)->count())->toBe(3);
});

it('la modifica rifiuta una data nuova che si sovrappone', function () {
    $e = esdsEsercizio($this->c, '2026', '2026-01-01', '2026-12-31');

    esdsModifica($this, $e, '2025-12-01', '2026-12-31')->assertSessionHasErrors(['data_inizio' => ESDS_RIFIUTO]);

    expect($e->fresh()->data_inizio->toDateString())->toBe('2026-01-01');
});

it('la modifica di un esercizio già sovrapposto, con le date com\'erano, passa; con date nuove non sovrapposte passa', function () {
    $bis = esdsEsercizio($this->c, '2025 bis', '2025-12-01', '2026-11-30');

    esdsModifica($this, $bis, '2025-12-01', '2026-11-30', '2025 bis rinominato')->assertSessionHasNoErrors();
    expect($bis->fresh()->nome)->toContain('rinominato');

    esdsModifica($this, $bis->fresh(), '2026-01-01', '2026-11-30')->assertSessionHasNoErrors();
    expect($bis->fresh()->data_inizio->toDateString())->toBe('2026-01-01');
});

it('l\'elenco degli esercizi dice sulla riga con quali si sovrappone', function () {
    $bis = esdsEsercizio($this->c, '2025 bis', '2025-12-01', '2026-11-30');
    $dopo = esdsEsercizio($this->c, '2027', '2027-01-01', '2027-12-31', 'aperto');

    $this->actingAs($this->user)->get(route('admin.gestionale.esercizi.index', [$this->c]))
        ->assertOk()
        ->assertInertia(fn (Assert $p) => $p->component('gestionale/esercizi/EserciziList')
            ->where('sovrapposizioni.' . $this->e2025->id, ['2025 bis'])
            ->where('sovrapposizioni.' . $bis->id, ['2025'])
            ->missing('sovrapposizioni.' . $dopo->id));
});
