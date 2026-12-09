<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2, tappa 2, parte A — la guardia guarda anche la data, e i bassi della tappa 1 sul servizio e sulla guardia.
 *
 * - **La data** (decisione 1129, scettico della tappa 1, M5): una scrittura con la data, di prima o di dopo, nel periodo (estremi compresi) di un esercizio
 *   approvato o bloccato dello stesso condominio si rifiuta, qualunque sia il suo esercizio; l'uscita delle scritture di chiusura vale anche qui.
 * - **B3:** con più di un esercizio in corso la data va in quello che la contiene; fuori da tutti il servizio rifiuta con i nomi, invece di scegliere in
 *   silenzio il più recente.
 * - **B4:** un oggetto data si legge nel fuso dell'amministratore: un `now()` in UTC alle 00:30 di Roma del 01/01 è il 01/01.
 * - **B12** (decisione 1131): il rifiuto della guardia arriva alla pagina come errore del modulo, mai 500, e resta nel registro degli errori; i rifiuti del
 *   servizio arrivano allo stesso modo, sotto il loro codice, e non sono errori da registrare.
 *
 * Che cosa non copre: che la data stia dentro il periodo del suo esercizio (I28), che la guardia non guarda: lo provano i punti che scrivono.
 */

use App\Exceptions\Gestionale\EsercizioDaAprireException;
use App\Exceptions\Gestionale\PiuEserciziInCorsoException;
use App\Exceptions\Gestionale\ScritturaInEsercizioChiusoException;
use App\Models\Condominio;
use App\Models\Errori\Errore;
use App\Models\Esercizio;
use App\Models\Gestionale\ScritturaContabile;
use App\Models\User;
use App\Services\Gestionale\Esercizi\EsercizioDellaData;
use App\Services\Gestionale\Esercizi\GuardiaDegliEsercizi;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

/** Il 2026 nello stato dato e il 2027 in corso, con una gestione. */
function gddScenario(string $stato2026 = 'bloccato'): object
{
    $c = Condominio::factory()->create();
    $e = [];
    foreach ([2026 => $stato2026, 2027 => 'aperto'] as $anno => $stato) {
        $e[$anno] = Esercizio::find(DB::table('esercizi')->insertGetId(['condominio_id' => $c->id, 'nome' => "Esercizio {$anno}",
            'data_inizio' => "{$anno}-01-01", 'data_fine' => "{$anno}-12-31", 'stato' => $stato, 'created_at' => now(), 'updated_at' => now()]));
    }
    $g = DB::table('gestioni')->insertGetId(['condominio_id' => $c->id, 'nome' => 'Ordinaria', 'tipo' => 'ordinaria', 'attiva' => true,
        'created_at' => now(), 'updated_at' => now()]);

    return (object) ['c' => $c, 'g' => $g, 2026 => $e[2026], 2027 => $e[2027]];
}

function gddScrittura(object $s, Esercizio $e, string $data): ScritturaContabile
{
    return ScritturaContabile::create(['condominio_id' => $s->c->id, 'esercizio_id' => $e->id, 'gestione_id' => $s->g, 'data_registrazione' => '2027-05-10',
        'data_competenza' => $data, 'causale' => 'Prova della data', 'tipo_movimento' => 'rettifica', 'stato' => 'registrata']);
}

it('A1: una scrittura nel 2027 in corso con la data 10/12/2026, con il 2026 approvato o bloccato, si rifiuta; con il 01/01/2027 passa', function (string $stato) {
    $s = gddScenario($stato);

    expect(fn () => gddScrittura($s, $s->{2027}, '2026-12-10'))
        ->toThrow(ScritturaInEsercizioChiusoException::class, "Il 10/12/2026 è nel periodo dell'esercizio «Esercizio 2026», {$stato}: con questa data non si registra più niente");
    expect(DB::table('scritture_contabili')->count())->toBe(0);

    $giusta = gddScrittura($s, $s->{2027}, '2027-01-01');
    expect($giusta->exists)->toBeTrue();
})->with(['approvato', 'bloccato']);

it('A1: gli estremi del periodo chiuso sono compresi', function (string $data) {
    $s = gddScenario();

    expect(fn () => gddScrittura($s, $s->{2027}, $data))->toThrow(ScritturaInEsercizioChiusoException::class);
})->with(['il primo giorno' => '2026-01-01', 'l\'ultimo giorno' => '2026-12-31']);

it('A1: con il 2026 terminato la data del 2026 passa, anche in una scrittura del 2027', function () {
    // La guardia non guarda I28 (decisione 1129 (1)): lo garantiscono i punti che scrivono.
    $s = gddScenario('terminato');

    expect(gddScrittura($s, $s->{2027}, '2026-12-10')->exists)->toBeTrue();
});

it('A1: la modifica della data di una scrittura dell\'in corso dentro il periodo del bloccato si rifiuta, e anche il cambio di una scrittura già datata lì', function () {
    $s = gddScenario('terminato');
    $nel2027 = gddScrittura($s, $s->{2027}, '2027-02-01');
    // Una scrittura di prima della beta: il 2027 in corso, datata nel 2026 quando il 2026 era ancora terminato (oltre il confine).
    $oltre = gddScrittura($s, $s->{2027}, '2026-11-30');
    DB::table('esercizi')->where('id', $s->{2026}->id)->update(['stato' => 'bloccato']);

    expect(fn () => $nel2027->update(['data_competenza' => '2026-12-31']))->toThrow(ScritturaInEsercizioChiusoException::class, 'Il 31/12/2026')
        ->and(fn () => $oltre->update(['causale' => 'Cambiata']))->toThrow(ScritturaInEsercizioChiusoException::class, 'Il 30/11/2026')
        ->and(fn () => $oltre->fresh()->delete())->toThrow(ScritturaInEsercizioChiusoException::class);

    expect(DB::table('scritture_contabili')->where('id', $nel2027->id)->value('data_competenza'))->toStartWith('2027-02-01')
        ->and(DB::table('scritture_contabili')->where('id', $oltre->id)->value('causale'))->toBe('Prova della data')
        ->and(GuardiaDegliEsercizi::siCambia($oltre->fresh()))->toBeFalse()
        ->and(GuardiaDegliEsercizi::siCambia($nel2027->fresh()))->toBeTrue();

    // Spostarla avanti dentro il 2027 si può: la data di prima è del 2027.
    $nel2027->update(['data_competenza' => '2027-03-01']);
    expect(DB::table('scritture_contabili')->where('id', $nel2027->id)->value('data_competenza'))->toStartWith('2027-03-01');
});

it('A1: l\'uscita delle scritture di chiusura vale anche per la data', function () {
    $s = gddScenario();

    $chiusura = GuardiaDegliEsercizi::perLeScrittureDiChiusura(fn () => gddScrittura($s, $s->{2027}, '2026-12-31'));

    expect($chiusura->exists)->toBeTrue()
        ->and(fn () => gddScrittura($s, $s->{2027}, '2026-12-31'))->toThrow(ScritturaInEsercizioChiusoException::class);
});

it('A1: conta solo un esercizio chiuso dello stesso condominio', function () {
    $s = gddScenario('terminato');
    $altro = gddScenario('bloccato');

    expect(gddScrittura($s, $s->{2027}, '2026-12-10')->exists)->toBeTrue()
        ->and(fn () => gddScrittura($altro, $altro->{2027}, '2026-12-10'))->toThrow(ScritturaInEsercizioChiusoException::class);
});

it('B3: con più di un esercizio in corso la data va in quello che la contiene; fuori da tutti si rifiuta con i nomi, invece di scegliere il più recente', function () {
    $s = gddScenario('aperto');

    // Il 01/03/2026 è nel 2026 in corso: prima andava nel 2027, il più recente, al suo primo giorno.
    expect(EsercizioDellaData::per($s->c->id, '2026-03-01')->esercizio->id)->toBe($s->{2026}->id)
        ->and(EsercizioDellaData::per($s->c->id, '2026-03-01')->dataNelGiornale)->toBe('2026-03-01')
        ->and(EsercizioDellaData::per($s->c->id, '2027-03-01')->esercizio->id)->toBe($s->{2027}->id);

    foreach (['2025-06-01', '2028-01-04'] as $fuori) {
        expect(fn () => EsercizioDellaData::per($s->c->id, $fuori))
            ->toThrow(PiuEserciziInCorsoException::class, 'Il condominio ha più di un esercizio in corso («Esercizio 2026», «Esercizio 2027»): non si sa in quale registrare.');
    }

    try {
        EsercizioDellaData::per($s->c->id, '2025-06-01');
        $this->fail('Doveva rifiutare.');
    } catch (PiuEserciziInCorsoException $e) {
        expect($e->perLaPagina()->errors())->toBe([PiuEserciziInCorsoException::CODICE => [$e->getMessage()]]);
    }
});

it('B4: un oggetto data si legge nel fuso dell\'amministratore: alle 00:30 di Roma del 01/01/2027 è il 01/01', function () {
    $s = gddScenario('terminato');

    // Le 00:30 del 01/01/2027 a Roma sono le 23:30 UTC del 31/12/2026.
    $adesso = Carbon::parse('2026-12-31 23:30:00', 'UTC');

    expect(EsercizioDellaData::per($s->c->id, $adesso)->esercizio->id)->toBe($s->{2027}->id)
        ->and(EsercizioDellaData::per($s->c->id, $adesso)->dataNelGiornale)->toBe('2027-01-01')
        // Una data di un modello (il giorno a mezzanotte UTC) resta il suo giorno.
        ->and(EsercizioDellaData::per($s->c->id, Carbon::parse('2026-12-31'))->esercizio->id)->toBe($s->{2026}->id);
});

it('B12: il rifiuto della guardia arriva alla pagina come errore del modulo, non come 500, e resta nel registro degli errori', function () {
    $s = gddScenario();
    Route::middleware('web')->post('/prova-guardia-alla-pagina', fn () => gddScrittura($s, $s->{2026}, '2026-06-30'));

    $risposta = $this->actingAs(User::factory()->create())->from('/pagina-di-prima')->post('/prova-guardia-alla-pagina');

    $risposta->assertRedirect('/pagina-di-prima')
        ->assertSessionHasErrors([ScritturaInEsercizioChiusoException::CODICE => "L'esercizio «Esercizio 2026» è bloccato: non accetta più registrazioni."]);
    expect(Errore::query()->where('classe', ScritturaInEsercizioChiusoException::class)->count())->toBe(1)
        ->and(DB::table('scritture_contabili')->count())->toBe(0);
});

it('B12: nelle richieste JSON il rifiuto della guardia è un 422 con la frase', function () {
    $s = gddScenario();
    Route::middleware('web')->post('/prova-guardia-json', fn () => gddScrittura($s, $s->{2027}, '2026-06-30'));

    $this->actingAs(User::factory()->create())->postJson('/prova-guardia-json')
        ->assertStatus(422)
        ->assertJsonPath('errors.' . ScritturaInEsercizioChiusoException::CODICE . '.0',
            "Il 30/06/2026 è nel periodo dell'esercizio «Esercizio 2026», bloccato: con questa data non si registra più niente.");
});

it('i rifiuti del servizio arrivano alla pagina sotto il loro codice anche se il punto non li intercetta, e non vanno nel registro degli errori', function () {
    $s = gddScenario('terminato');
    Route::middleware('web')->post('/prova-rifiuto-della-data', fn () => EsercizioDellaData::per($s->c->id, '2028-01-04'));

    $this->actingAs(User::factory()->create())->from('/pagina-di-prima')->post('/prova-rifiuto-della-data')
        ->assertRedirect('/pagina-di-prima')
        ->assertSessionHasErrors([EsercizioDaAprireException::CODICE => 'Il 04/01/2028 non cade in nessun esercizio: il 2027 è finito il 31/12/2027. Apri il 2028 e registra di nuovo.']);
    expect(Errore::query()->count())->toBe(0);
});
