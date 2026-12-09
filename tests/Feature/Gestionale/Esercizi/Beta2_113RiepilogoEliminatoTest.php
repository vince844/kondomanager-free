<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2: il riepilogo dell'apertura (decisione 1154) se ne va con l'esercizio a cui è legato. È un `Documento` polimorfo, senza
 * chiave verso `esercizi`: eliminato l'esercizio, la riga e il file restavano, orfani, e nessuna pagina li mostrava più.
 *
 * Il giro «apri il 2027, elimina il 2027, riapri il 2027» oggi non si fa: un esercizio in corso non si elimina (`EsercizioController::destroy`), e il 2026
 * terminato non torna in corso dalla modifica. La prima prova lo fissa, con «Parti vuoto»: il rifiuto non tocca niente. Un riepilogo resta senza esercizio
 * solo quando si elimina un esercizio terminato che ce l'ha: il 2027, dopo il clic del 2028, in un condominio la cui ordinaria non ha voci (senza voci
 * non c'è fotografia, e la fotografia tratterrebbe il 2027).
 */

use App\Models\Documento;
use App\Models\Esercizio;
use App\Services\Gestionale\ImportoDellaVoce;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

require_once __DIR__ . '/../Beta51PianoRateScenario.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
});

/** Il clic di «Apri …» del 04/01 dell'anno dopo, come lo manda la pagina; restituisce l'esercizio aperto. */
function a3breApri($test, Beta51Scenario $s, int $anno, string $preventivo = 'importi'): Esercizio
{
    $test->travelTo($anno . '-01-04 10:00:00');
    $test->actingAs($s->admin)->post(route('admin.gestionale.esercizi.apertura.store', [$s->c]), ['nome' => 'Esercizio ' . $anno,
        'data_inizio' => $anno . '-01-01', 'data_fine' => $anno . '-12-31', 'gestioni' => [], 'preventivo' => $preventivo])->assertSessionHasNoErrors();

    return Esercizio::where('condominio_id', $s->c->id)->where('nome', 'Esercizio ' . $anno)->sole();
}

function a3breRiepilogo(Esercizio $e): ?Documento
{
    return Documento::query()->where('documentable_type', Esercizio::class)->where('documentable_id', $e->id)->first();
}

function a3breElimina($test, Beta51Scenario $s, Esercizio $e)
{
    return $test->actingAs($s->admin)->from(route('admin.gestionale.esercizi.index', [$s->c]))
        ->delete(route('admin.gestionale.esercizi.destroy', [$s->c, $e]));
}

it('il giro: il 2027 appena aperto con «Parti vuoto» non si elimina, e il rifiuto non tocca il riepilogo, il 2026 né il preventivo', function () {
    $this->travelTo('2026-01-10 10:00:00');
    $s = Beta51Scenario::nuovo($this)->tabella('Proprietà', ['4' => 600, '5' => 400])->titolare('4', 'rossi')->titolare('5', 'verdi')->gestione('Ordinaria');
    $s->voce('Ordinaria', 'Pulizie', 123000, ['Proprietà' => 100]);
    $pulizie = (int) $s->voci['Pulizie']['conto']->id;

    $e2027 = a3breApri($this, $s, 2027, 'vuoto');
    $riepilogo = a3breRiepilogo($e2027);
    expect($riepilogo)->not->toBeNull()
        ->and(Storage::disk('local')->exists($riepilogo->path))->toBeTrue();

    a3breElimina($this, $s, $e2027)->assertRedirect(route('admin.gestionale.esercizi.index', [$s->c]))
        ->assertSessionHas('message', fn ($m) => ($m['type'] ?? null) === 'error' && $m['message'] === __('gestionale.error_delete_opened_esercizio'));

    expect(Esercizio::find($e2027->id)?->stato)->toBe(Esercizio::IN_CORSO)
        ->and($s->e->fresh()->stato)->toBe(Esercizio::TERMINATO)
        ->and(Documento::find($riepilogo->id))->not->toBeNull()
        ->and(Storage::disk('local')->exists($riepilogo->path))->toBeTrue()
        // «Parti vuoto»: la voce dell'in corso a € 0,00, il 2026 legge € 1.230,00 dalla sua fotografia, una riga sola.
        ->and((int) DB::table('conti')->where('id', $pulizie)->value('importo'))->toBe(0)
        ->and(ImportoDellaVoce::fotografia($s->e, [$pulizie]))->toBe([$pulizie => 123000])
        ->and(DB::table(ImportoDellaVoce::TABELLA)->where('esercizio_id', $s->e->id)->count())->toBe(1);
});

it('il 2027 terminato eliminato dopo il clic del 2028: il suo riepilogo se ne va con il file; quello del 2028 resta, il 2026 resta terminato', function () {
    $this->travelTo('2026-01-10 10:00:00');
    // L'ordinaria senza voci: il clic non scrive la fotografia, e niente trattiene il 2027 quando è terminato.
    $s = Beta51Scenario::nuovo($this)->tabella('Proprietà', ['4' => 600, '5' => 400])->titolare('4', 'rossi')->titolare('5', 'verdi')->gestione('Ordinaria');
    $e2027 = a3breApri($this, $s, 2027);
    $e2028 = a3breApri($this, $s, 2028);
    $del2027 = a3breRiepilogo($e2027);
    $del2028 = a3breRiepilogo($e2028);
    expect($del2027)->not->toBeNull()->and($del2028)->not->toBeNull()
        ->and($e2027->fresh()->stato)->toBe(Esercizio::TERMINATO)
        ->and(ImportoDellaVoce::haLaFotografia($e2027))->toBeFalse();

    a3breElimina($this, $s, $e2027->fresh())->assertRedirect(route('admin.gestionale.esercizi.index', [$s->c]))
        ->assertSessionHas('message', fn ($m) => ($m['type'] ?? null) === 'success');

    expect(Esercizio::find($e2027->id))->toBeNull()
        ->and(Documento::find($del2027->id))->toBeNull()
        ->and(Storage::disk('local')->exists($del2027->path))->toBeFalse()
        ->and(Documento::find($del2028->id))->not->toBeNull()
        ->and(Storage::disk('local')->exists($del2028->path))->toBeTrue()
        ->and($s->e->fresh()->stato)->toBe(Esercizio::TERMINATO)
        ->and($e2028->fresh()->stato)->toBe(Esercizio::IN_CORSO)
        ->and(Documento::query()->where('documentable_type', Esercizio::class)->count())->toBe(1);
});

it('un esercizio che non si elimina tiene il suo riepilogo: il 2027 terminato con la fotografia', function () {
    $this->travelTo('2026-01-10 10:00:00');
    $s = Beta51Scenario::nuovo($this)->tabella('Proprietà', ['4' => 600, '5' => 400])->titolare('4', 'rossi')->titolare('5', 'verdi')->gestione('Ordinaria');
    $s->voce('Ordinaria', 'Pulizie', 123000, ['Proprietà' => 100]);
    $e2027 = a3breApri($this, $s, 2027);
    a3breApri($this, $s, 2028);
    $riepilogo = a3breRiepilogo($e2027);

    a3breElimina($this, $s, $e2027->fresh())->assertSessionHas('message', fn ($m) => ($m['type'] ?? null) === 'error');

    expect(Esercizio::find($e2027->id))->not->toBeNull()
        ->and(Documento::find($riepilogo->id))->not->toBeNull()
        ->and(Storage::disk('local')->exists($riepilogo->path))->toBeTrue();
});
