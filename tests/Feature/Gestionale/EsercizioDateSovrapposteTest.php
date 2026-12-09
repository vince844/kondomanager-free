<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Coda 525 (1) — un giorno sta in un esercizio solo: la creazione e la modifica rifiutano le date che si sovrappongono a un altro esercizio del condominio.
 * La creazione è la funzione unica degli esercizi (`CreazioneDellEsercizio`, con `rifiutaSovrapposizioni`, come la chiama la creazione del condominio):
 * la pagina «Nuovo esercizio» non c'è più (decisione 1216). La modifica le controlla solo se le date cambiano: un esercizio già sovrapposto da una
 * versione di prima si deve poter rinominare. L'elenco degli esercizi dice, sulla riga, con quali si sovrappone.
 *
 * Fonte dell'atteso: le date scritte nelle prove. Che cosa non copre: l'importazione e il ripristino, che scrivono esercizi senza rifiutare le
 * sovrapposizioni (l'importazione le segnala con i suoi avvisi).
 */

use App\Exceptions\Gestionale\AnnoPassatoNonSiCreaException;
use App\Exceptions\Gestionale\EsercizioSovrappostoException;
use App\Models\Esercizio;
use App\Services\Gestionale\Esercizi\CreazioneDellEsercizio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__ . '/Beta52TotaliScenari.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->user = b52tAdmin();
    b52tSqliteJson();
    $this->c = b52tCondominio()['c'];
    $this->e2025 = esdsEsercizio($this->c, '2025', '2025-01-01', '2025-12-31', 'bloccato');
});

function esdsEsercizio($condominio, string $nome, string $dal, string $al, string $stato = 'bloccato'): Esercizio
{
    return Esercizio::factory()->create(['condominio_id' => $condominio->id, 'nome' => $nome, 'descrizione' => $nome, 'data_inizio' => $dal, 'data_fine' => $al, 'stato' => $stato]);
}

/** L'esercizio dalla funzione unica, con le sovrapposizioni rifiutate sotto il lucchetto. */
function esdsCrea($test, string $dal, string $al, string $nome = 'Nuovo'): Esercizio
{
    return app(CreazioneDellEsercizio::class)->crea($test->c, ['nome' => $nome, 'descrizione' => $nome, 'data_inizio' => $dal, 'data_fine' => $al],
        rifiutaSovrapposizioni: true)->esercizio;
}

function esdsModifica($test, Esercizio $e, string $dal, string $al, ?string $nome = null)
{
    return $test->actingAs($test->user)->from('/modifica')->put(route('admin.gestionale.esercizi.update', [$test->c, $e]), [
        'nome' => $nome ?? $e->nome, 'descrizione' => $e->nome, 'data_inizio' => $dal, 'data_fine' => $al, 'stato' => $e->stato,
    ]);
}

const ESDS_RIFIUTO = 'Le date si sovrappongono all\'esercizio «2025» (01/01/2025–31/12/2025): un giorno sta in un esercizio solo.';

it('la creazione rifiuta le date che si sovrappongono, anche di un solo giorno', function (string $dal, string $al) {
    expect(fn () => esdsCrea($this, $dal, $al))->toThrow(EsercizioSovrappostoException::class, ESDS_RIFIUTO);

    expect(Esercizio::where('condominio_id', $this->c->id)->count())->toBe(1);
})->with([
    'un giorno in comune' => ['2025-12-31', '2026-12-30'],
    'dentro' => ['2025-03-01', '2025-04-30'],
    'intorno' => ['2024-01-01', '2026-12-31'],
]);

it('la creazione accetta le date accanto, e quelle di un altro condominio non contano', function () {
    esdsEsercizio(b52tCondominio()['c'], '2026 altrove', '2026-01-01', '2026-12-31');
    expect(esdsCrea($this, '2026-01-01', '2026-12-31')->stato)->toBe(Esercizio::IN_CORSO);
    // Un anno prima di un esercizio che c'è già non si crea a mano: entra con l'importazione.
    expect(fn () => esdsCrea($this, '2024-01-01', '2024-12-31', '2024'))->toThrow(AnnoPassatoNonSiCreaException::class);

    expect(Esercizio::where('condominio_id', $this->c->id)->count())->toBe(2);
});

it('la modifica rifiuta una data nuova che si sovrappone', function () {
    // L'esercizio in corso: dalla 1.13.0-beta.2 le date degli altri non si cambiano più (decisione 1123).
    $e = esdsEsercizio($this->c, '2026', '2026-01-01', '2026-12-31', 'aperto');

    // Il 2025 dello scenario è bloccato: dalla decisione 1137 l'in corso non comincia prima che finisca un altro esercizio terminato, approvato o
    // bloccato, e il rifiuto dice quale, con il suo stato, invece della frase della sovrapposizione (che resta per gli esercizi ancora aperti).
    esdsModifica($this, $e, '2025-12-01', '2026-12-31')->assertSessionHasErrors(['data_inizio' => 'L\'esercizio in corso comincerebbe il 01/12/2025, prima che finisca '
        . 'l\'esercizio «2025», bloccato (il 31/12/2025): comincia dal 01/01/2026 in poi.']);

    expect($e->fresh()->data_inizio->toDateString())->toBe('2026-01-01');
});

it('la modifica di un esercizio già sovrapposto, con le date com\'erano, passa; con date nuove non sovrapposte passa', function () {
    $bis = esdsEsercizio($this->c, '2025 bis', '2025-12-01', '2026-11-30', 'aperto');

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
