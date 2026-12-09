<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2, tappa 1 — l'ultima linea della guardia comune (progetto dell'apertura, sezione 2, parte 3; decisioni 1081, 1112; scettico del progetto,
 * basso 11).
 *
 * Su `ScritturaContabile`, `RigaScrittura` e `Saldo`, creare, modificare e cancellare con un esercizio approvato o bloccato si rifiuta; con un esercizio in
 * corso o terminato si fa. La modifica guarda l'esercizio di prima e quello di dopo: spostare una registrazione dentro un anno chiuso alla scrittura, o
 * fuori, si rifiuta. Una riga guarda l'esercizio della sua scrittura. L'uscita dichiarata è per le scritture di chiusura della beta.3: vale solo dentro
 * la funzione passata, anche quando la funzione si ferma con un errore.
 *
 * Che cosa non copre: le scritture che non passano dagli eventi dei modelli (le operazioni in blocco, `DB::table`, i `…Quietly`): le elenca la prova che
 * legge il codice, `Beta2_113PuntiCheScrivonoTest.php`, e la chiamata esplicita a `GuardiaDegliEsercizi::controlla()` in ognuna è della tappa 2.
 */

use App\Exceptions\Gestionale\ScritturaInEsercizioChiusoException;
use App\Models\Anagrafica;
use App\Models\Esercizio;
use App\Models\Gestionale\RigaScrittura;
use App\Models\Gestionale\ScritturaContabile;
use App\Models\Saldo;
use App\Services\Gestionale\Esercizi\GuardiaDegliEsercizi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/GestionaleTestHelpers.php';

uses(RefreshDatabase::class);

/**
 * Il 2026 in corso di `setupContabile()` e un 2025 nello stato dato. Le registrazioni del 2025 si scrivono prima di portarlo allo stato, come i dati di
 * oggi: nate quando l'anno era aperto.
 */
function gdeScenario(string $stato2025): object
{
    [$c, $e2026, $g, , , $conto, $immobileId] = setupContabile();
    $e2025 = Esercizio::find(DB::table('esercizi')->insertGetId(['condominio_id' => $c->id, 'nome' => 'Esercizio 2025', 'data_inizio' => '2025-01-01',
        'data_fine' => '2025-12-31', 'stato' => 'aperto', 'created_at' => now(), 'updated_at' => now()]));
    $s = (object) ['c' => $c, 'g' => $g, 'conto' => $conto, 'immobileId' => $immobileId, 'anagrafica' => Anagrafica::factory()->create(),
        2025 => $e2025, 2026 => $e2026];
    $s->scrittura2025 = gdeScrittura($s, $e2025);
    $s->riga2025 = gdeRiga($s, $s->scrittura2025);
    $s->saldo2025 = gdeSaldo($s, $e2025);
    $s->scrittura2026 = gdeScrittura($s, $e2026);
    DB::table('esercizi')->where('id', $e2025->id)->update(['stato' => $stato2025]);

    return $s;
}

function gdeScrittura(object $s, Esercizio $e, string $data = '2025-06-30'): ScritturaContabile
{
    return ScritturaContabile::create(['condominio_id' => $s->c->id, 'esercizio_id' => $e->id, 'gestione_id' => $s->g->id, 'data_registrazione' => $data,
        'data_competenza' => $data, 'causale' => 'Prova della guardia', 'tipo_movimento' => 'giroconto', 'stato' => 'registrata']);
}

function gdeRiga(object $s, ScritturaContabile $sc): RigaScrittura
{
    return RigaScrittura::create(['scrittura_id' => $sc->id, 'conto_contabile_id' => $s->conto->id, 'tipo_riga' => 'dare', 'importo' => 12345]);
}

function gdeSaldo(object $s, Esercizio $e, ?int $anagraficaId = null): Saldo
{
    return Saldo::create(['esercizio_id' => $e->id, 'condominio_id' => $s->c->id, 'anagrafica_id' => $anagraficaId ?? $s->anagrafica->id,
        'immobile_id' => $s->immobileId, 'gestione_id' => $s->g->id, 'saldo_iniziale' => 45000, 'origine' => 'manuale']);
}

/** I conteggi che una scrittura rifiutata non deve cambiare. */
function gdeConteggi(): array
{
    return [DB::table('scritture_contabili')->count(), DB::table('scritture_contabili')->whereNotNull('deleted_at')->count(),
        DB::table('righe_scritture')->count(), DB::table('saldi')->count()];
}

it('in un esercizio chiuso alla scrittura non si crea niente', function (string $stato) {
    $s = gdeScenario($stato);
    $prima = gdeConteggi();

    expect(fn () => gdeScrittura($s, $s->{2025}))->toThrow(ScritturaInEsercizioChiusoException::class, "L'esercizio «Esercizio 2025» è {$stato}")
        ->and(fn () => gdeRiga($s, $s->scrittura2025))->toThrow(ScritturaInEsercizioChiusoException::class)
        ->and(fn () => gdeSaldo($s, $s->{2025}, Anagrafica::factory()->create()->id))->toThrow(ScritturaInEsercizioChiusoException::class)
        ->and(fn () => $s->scrittura2025->righe()->create(['conto_contabile_id' => $s->conto->id, 'tipo_riga' => 'avere', 'importo' => 12345]))
        ->toThrow(ScritturaInEsercizioChiusoException::class);

    expect(gdeConteggi())->toBe($prima);
})->with(['approvato', 'bloccato']);

it('in un esercizio chiuso alla scrittura non si modifica e non si cancella niente', function (string $stato) {
    $s = gdeScenario($stato);
    $prima = gdeConteggi();

    $tentativi = [
        'la scrittura, modificata' => fn () => $s->scrittura2025->update(['causale' => 'Cambiata']),
        'la scrittura, salvata dopo un\'assegnazione' => function () use ($s) {
            $s->scrittura2025->stato = 'annullata';
            $s->scrittura2025->save();
        },
        'la scrittura, cancellata' => fn () => $s->scrittura2025->fresh()->delete(),
        'la scrittura, cancellata per sempre' => fn () => $s->scrittura2025->fresh()->forceDelete(),
        'la riga, modificata' => fn () => $s->riga2025->update(['importo' => 1]),
        'la riga, cancellata' => fn () => $s->riga2025->fresh()->delete(),
        'il saldo, modificato' => fn () => $s->saldo2025->update(['saldo_iniziale' => 1]),
        'il saldo, aumentato' => fn () => $s->saldo2025->fresh()->increment('saldo_iniziale', 100),
        'il saldo, diminuito' => fn () => $s->saldo2025->fresh()->decrement('saldo_iniziale', 100),
        'il saldo, cancellato' => fn () => $s->saldo2025->fresh()->delete(),
    ];
    foreach ($tentativi as $che => $tentativo) {
        expect($tentativo)->toThrow(ScritturaInEsercizioChiusoException::class);
    }

    expect(gdeConteggi())->toBe($prima)
        ->and(DB::table('scritture_contabili')->where('id', $s->scrittura2025->id)->value('causale'))->toBe('Prova della guardia')
        ->and(DB::table('righe_scritture')->where('id', $s->riga2025->id)->value('importo'))->toBe(12345)
        ->and(DB::table('saldi')->where('id', $s->saldo2025->id)->value('saldo_iniziale'))->toBe(45000);
})->with(['approvato', 'bloccato']);

it('una scrittura cancellata in un esercizio poi bloccato non torna: anche il ripristino è una modifica', function () {
    $s = gdeScenario('terminato');
    $s->scrittura2025->delete();
    DB::table('esercizi')->where('id', $s->{2025}->id)->update(['stato' => 'bloccato']);

    expect(fn () => ScritturaContabile::withTrashed()->find($s->scrittura2025->id)->restore())->toThrow(ScritturaInEsercizioChiusoException::class);
    expect(DB::table('scritture_contabili')->where('id', $s->scrittura2025->id)->value('deleted_at'))->not->toBeNull();
});

it('spostare una registrazione dentro un esercizio chiuso alla scrittura, o fuori, si rifiuta (scettico, basso 11)', function (string $stato) {
    $s = gdeScenario($stato);
    $saldo2026 = gdeSaldo($s, $s->{2026}, Anagrafica::factory()->create()->id);
    $riga2026 = gdeRiga($s, $s->scrittura2026);

    // Dentro: dal 2026 in corso al 2025 chiuso.
    expect(fn () => $s->scrittura2026->update(['esercizio_id' => $s->{2025}->id]))->toThrow(ScritturaInEsercizioChiusoException::class)
        ->and(fn () => $saldo2026->update(['esercizio_id' => $s->{2025}->id]))->toThrow(ScritturaInEsercizioChiusoException::class)
        ->and(fn () => $riga2026->update(['scrittura_id' => $s->scrittura2025->id]))->toThrow(ScritturaInEsercizioChiusoException::class);

    // Fuori: dal 2025 chiuso al 2026 in corso.
    expect(fn () => $s->scrittura2025->fresh()->update(['esercizio_id' => $s->{2026}->id]))->toThrow(ScritturaInEsercizioChiusoException::class)
        ->and(fn () => $s->saldo2025->fresh()->update(['esercizio_id' => $s->{2026}->id]))->toThrow(ScritturaInEsercizioChiusoException::class)
        ->and(fn () => $s->riga2025->fresh()->update(['scrittura_id' => $s->scrittura2026->id]))->toThrow(ScritturaInEsercizioChiusoException::class);

    expect(DB::table('scritture_contabili')->where('esercizio_id', $s->{2025}->id)->pluck('id')->all())->toBe([$s->scrittura2025->id])
        ->and(DB::table('righe_scritture')->where('scrittura_id', $s->scrittura2025->id)->pluck('id')->all())->toBe([$s->riga2025->id]);
})->with(['approvato', 'bloccato']);

it('in un esercizio terminato o in corso si crea, si modifica e si cancella', function (string $stato) {
    $s = gdeScenario($stato);

    $nuova = gdeScrittura($s, $s->{2025});
    $riga = gdeRiga($s, $nuova);
    $saldo = gdeSaldo($s, $s->{2025}, Anagrafica::factory()->create()->id);
    $nuova->update(['causale' => 'Cambiata']);
    $riga->update(['importo' => 500]);
    $saldo->increment('saldo_iniziale', 100);
    $saldo->decrement('saldo_iniziale', 40);
    $s->riga2025->delete();
    $s->saldo2025->delete();
    $s->scrittura2025->delete();
    // Fra due esercizi scrivibili si sposta.
    $s->scrittura2026->update(['esercizio_id' => $s->{2025}->id]);

    expect(DB::table('scritture_contabili')->where('id', $nuova->id)->value('causale'))->toBe('Cambiata')
        ->and(DB::table('saldi')->where('id', $saldo->id)->value('saldo_iniziale'))->toBe(45060)
        ->and(DB::table('saldi')->where('id', $s->saldo2025->id)->exists())->toBeFalse()
        ->and(DB::table('scritture_contabili')->where('id', $s->scrittura2026->id)->value('esercizio_id'))->toBe($s->{2025}->id);
})->with(['terminato', 'aperto']);

it('l\'uscita dichiarata delle scritture di chiusura scrive in un esercizio chiuso, e solo dentro la sua funzione', function () {
    $s = gdeScenario('bloccato');

    $chiusura = GuardiaDegliEsercizi::perLeScrittureDiChiusura(function () use ($s) {
        $sc = gdeScrittura($s, $s->{2025}, '2025-12-31');
        gdeRiga($s, $sc);
        $s->saldo2025->update(['saldo_iniziale' => 50000]);

        return $sc;
    });

    expect(DB::table('scritture_contabili')->where('id', $chiusura->id)->value('esercizio_id'))->toBe($s->{2025}->id)
        ->and(DB::table('righe_scritture')->where('scrittura_id', $chiusura->id)->count())->toBe(1)
        ->and(DB::table('saldi')->where('id', $s->saldo2025->id)->value('saldo_iniziale'))->toBe(50000);

    // Fuori dalla funzione la guardia è di nuovo lì.
    expect(fn () => gdeScrittura($s, $s->{2025}))->toThrow(ScritturaInEsercizioChiusoException::class);
});

it('l\'uscita dichiarata si richiude anche quando la sua funzione si ferma con un errore', function () {
    $s = gdeScenario('bloccato');

    expect(fn () => GuardiaDegliEsercizi::perLeScrittureDiChiusura(function () {
        throw new \RuntimeException('La chiusura si è fermata.');
    }))->toThrow(\RuntimeException::class, 'La chiusura si è fermata.');

    expect(fn () => gdeScrittura($s, $s->{2025}))->toThrow(ScritturaInEsercizioChiusoException::class);
});

it('la chiamata esplicita per le operazioni in blocco rifiuta un esercizio chiuso alla scrittura e lascia passare gli altri', function () {
    $s = gdeScenario('approvato');

    expect(fn () => GuardiaDegliEsercizi::controlla([$s->{2026}->id, $s->{2025}->id], 'i saldi del condominio, cancellati in blocco'))
        ->toThrow(ScritturaInEsercizioChiusoException::class, "L'esercizio «Esercizio 2025» è approvato: non accetta più registrazioni (i saldi del condominio, cancellati in blocco).");

    GuardiaDegliEsercizi::controlla([$s->{2026}->id, null], 'i saldi del condominio, cancellati in blocco');
    GuardiaDegliEsercizi::perLeScrittureDiChiusura(fn () => GuardiaDegliEsercizi::controlla([$s->{2025}->id], 'la chiusura'));

    expect(true)->toBeTrue();
});

it('un esercizio rimasto «chiuso» (il codice prima della migrazione, o la migrazione fermata a metà) resta chiuso alla scrittura (scettico della tappa 1, M7)', function () {
    $s = gdeScenario('chiuso');
    $prima = gdeConteggi();
    $e2025 = Esercizio::find($s->{2025}->id);

    expect($e2025->chiusoAllaScrittura())->toBeTrue()
        ->and($e2025->scrivibile())->toBeFalse()
        ->and(Esercizio::statoChiusoAllaScrittura('chiuso'))->toBeTrue()
        ->and(Esercizio::statoChiusoAllaScrittura(null))->toBeFalse()
        ->and(fn () => gdeScrittura($s, $s->{2025}))->toThrow(ScritturaInEsercizioChiusoException::class)
        ->and(fn () => gdeSaldo($s, $s->{2025}, Anagrafica::factory()->create()->id))->toThrow(ScritturaInEsercizioChiusoException::class);

    expect(gdeConteggi())->toBe($prima);
});
