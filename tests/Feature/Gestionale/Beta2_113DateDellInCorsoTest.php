<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2, tappa 2, punto B7 (B6 della tappa 1, K86, invariante I26): le date dell'esercizio in corso non si spostano perché finisca prima di un
 * terminato, o cominci prima che il terminato finisca. Prima la modifica guardava solo la sovrapposizione, che non vede un in corso spostato tutto prima.
 * Il caso: il 2026 terminato (01/01–31/12/2026) e il 2027 in corso (01/01–31/12/2027). Dalla decisione 1137 la stessa regola vale per un 2026
 * approvato o bloccato: l'in corso non si sposta prima di nessun altro esercizio dello stesso condominio.
 */

use App\Models\Esercizio;
use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__ . '/Beta52TotaliScenari.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->user = b52tAdmin();
    b52tSqliteJson();
    $this->c = b52tCondominio()['c'];
});

function b2diEsercizio($condominio, string $nome, string $dal, string $al, string $stato): Esercizio
{
    return Esercizio::factory()->create(['condominio_id' => $condominio->id, 'nome' => $nome, 'descrizione' => $nome, 'data_inizio' => $dal, 'data_fine' => $al, 'stato' => $stato]);
}

function b2diModifica($test, Esercizio $e, string $dal, string $al)
{
    return $test->actingAs($test->user)->from('/modifica')->put(route('admin.gestionale.esercizi.update', [$test->c, $e]), [
        'nome' => $e->nome, 'descrizione' => $e->nome, 'data_inizio' => $dal, 'data_fine' => $al,
    ]);
}

it('B7 — l\'in corso spostato tutto prima del 2026 terminato si rifiuta sotto la fine', function () {
    b2diEsercizio($this->c, 'Esercizio 2026', '2026-01-01', '2026-12-31', 'terminato');
    $e2027 = b2diEsercizio($this->c, 'Esercizio 2027', '2027-01-01', '2027-12-31', 'aperto');

    b2diModifica($this, $e2027, '2025-01-01', '2025-12-31')->assertSessionHasErrors(['data_fine' => 'L\'esercizio in corso finirebbe il 31/12/2025, prima dell\'esercizio '
        . '«Esercizio 2026», terminato, che comincia il 01/01/2026: l\'esercizio in corso viene dopo gli altri esercizi.']);
    expect($e2027->fresh()->data_inizio->toDateString())->toBe('2027-01-01');
});

it('B7 — l\'in corso che comincerebbe prima della fine del 2026 terminato si rifiuta sotto l\'inizio', function () {
    b2diEsercizio($this->c, 'Esercizio 2026', '2026-01-01', '2026-12-31', 'terminato');
    $e2027 = b2diEsercizio($this->c, 'Esercizio 2027', '2027-01-01', '2027-12-31', 'aperto');

    b2diModifica($this, $e2027, '2026-12-15', '2027-12-31')->assertSessionHasErrors(['data_inizio' => 'L\'esercizio in corso comincerebbe il 15/12/2026, prima che finisca '
        . 'l\'esercizio «Esercizio 2026», terminato (il 31/12/2026): comincia dal 01/01/2027 in poi.']);
    expect($e2027->fresh()->data_inizio->toDateString())->toBe('2027-01-01');
});

it('B7 — dopo il terminato le date dell\'in corso si cambiano come prima', function () {
    b2diEsercizio($this->c, 'Esercizio 2026', '2026-01-01', '2026-12-31', 'terminato');
    $e2027 = b2diEsercizio($this->c, 'Esercizio 2027', '2027-01-01', '2027-12-31', 'aperto');

    b2diModifica($this, $e2027, '2027-01-01', '2027-06-30')->assertSessionHasNoErrors();
    expect($e2027->fresh()->data_fine->toDateString())->toBe('2027-06-30');
});

it('1137 — con il 2026 bloccato l\'in corso spostato tutto al 2025 si rifiuta sotto la fine, come con il terminato', function () {
    b2diEsercizio($this->c, 'Esercizio 2026', '2026-01-01', '2026-12-31', 'bloccato');
    $e2027 = b2diEsercizio($this->c, 'Esercizio 2027', '2027-01-01', '2027-12-31', 'aperto');

    // Prima della 1137 la regola guardava solo il terminato, e la sovrapposizione non vede un in corso spostato tutto prima: il 2027 diventava il 2025.
    b2diModifica($this, $e2027, '2025-01-01', '2025-12-31')->assertSessionHasErrors(['data_fine' => 'L\'esercizio in corso finirebbe il 31/12/2025, prima dell\'esercizio '
        . '«Esercizio 2026», bloccato, che comincia il 01/01/2026: l\'esercizio in corso viene dopo gli altri esercizi.']);
    expect($e2027->fresh()->data_inizio->toDateString())->toBe('2027-01-01');
});

it('1137 — con il 2026 bloccato o approvato l\'in corso che comincerebbe il 15/12/2026 si rifiuta sotto l\'inizio, con la frase dell\'esercizio e del suo stato', function (string $stato) {
    b2diEsercizio($this->c, 'Esercizio 2026', '2026-01-01', '2026-12-31', $stato);
    $e2027 = b2diEsercizio($this->c, 'Esercizio 2027', '2027-01-01', '2027-12-31', 'aperto');

    // Riscritta per la 1137: prima, senza un terminato, valeva la frase della sovrapposizione («Le date si sovrappongono all'esercizio …»).
    b2diModifica($this, $e2027, '2026-12-15', '2027-12-31')->assertSessionHasErrors(['data_inizio' => 'L\'esercizio in corso comincerebbe il 15/12/2026, prima che finisca '
        . "l'esercizio «Esercizio 2026», {$stato} (il 31/12/2026): comincia dal 01/01/2027 in poi."]);
    expect($e2027->fresh()->data_inizio->toDateString())->toBe('2027-01-01');
})->with(['bloccato', 'approvato']);

it('M3 — il 2026 in corso e il 2027 bloccato dopo (1127, R1): la fine del 2026 portata al 30/11/2026 passa', function () {
    $e2026 = b2diEsercizio($this->c, 'Esercizio 2026', '2026-01-01', '2026-12-31', 'aperto');
    b2diEsercizio($this->c, 'Esercizio 2027', '2027-01-01', '2027-12-31', 'bloccato');

    // Il 2027 comincia dopo l'in corso: non è un esercizio che l'in corso deve seguire, e lo tiene solo la regola delle sovrapposizioni.
    b2diModifica($this, $e2026, '2026-01-01', '2026-11-30')->assertSessionHasNoErrors();
    expect($e2026->fresh()->data_fine->toDateString())->toBe('2026-11-30');
});

it('M3 — il 2026 in corso e il 2027 bloccato dopo: la fine del 2026 portata al 31/03/2027 la rifiuta la sovrapposizione', function () {
    $e2026 = b2diEsercizio($this->c, 'Esercizio 2026', '2026-01-01', '2026-12-31', 'aperto');
    b2diEsercizio($this->c, 'Esercizio 2027', '2027-01-01', '2027-12-31', 'bloccato');

    b2diModifica($this, $e2026, '2026-01-01', '2027-03-31')->assertSessionHasErrors(['data_inizio' => 'Le date si sovrappongono all\'esercizio «Esercizio 2027» '
        . '(01/01/2027–31/12/2027): un giorno sta in un esercizio solo.']);
    expect($e2026->fresh()->data_fine->toDateString())->toBe('2026-12-31');
});

it('M3 — un 2026 «chiuso» rimasto (M7 della tappa 1): l\'in corso spostato tutto al 2025 si rifiuta sotto la fine, come con il bloccato', function () {
    b2diEsercizio($this->c, 'Esercizio 2026', '2026-01-01', '2026-12-31', 'chiuso');
    $e2027 = b2diEsercizio($this->c, 'Esercizio 2027', '2027-01-01', '2027-12-31', 'aperto');

    b2diModifica($this, $e2027, '2025-01-01', '2025-12-31')->assertSessionHasErrors(['data_fine' => 'L\'esercizio in corso finirebbe il 31/12/2025, prima dell\'esercizio '
        . '«Esercizio 2026», chiuso, che comincia il 01/01/2026: l\'esercizio in corso viene dopo gli altri esercizi.']);
    expect($e2027->fresh()->data_inizio->toDateString())->toBe('2027-01-01');
});
