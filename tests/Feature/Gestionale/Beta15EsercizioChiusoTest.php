<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * L'unico esercizio messo su «Chiuso» e l'esercizio nuovo creato dopo.
 *
 * Con il solo esercizio chiuso, la registrazione di un incasso dava una pagina 500: l'azione vuole un esercizio e riceveva null. Ora torna al
 * modulo con il motivo, e non scrive niente. E l'esercizio creato dalla pagina nasceva senza nessuna gestione: ora la gestione ordinaria del
 * condominio ci si aggancia, come alla creazione del condominio, e il primo saldo iniziale ha dove andare. Il legame entra nel registro delle
 * modifiche, e l'esercizio chiuso non si tocca.
 *
 * Lo scenario è quello di `Beta52TotaliScenari.php`: le unità di Ugo e Bice, la gestione ordinaria sull'esercizio 2026, le voci e il piano.
 *
 * Dalla 1.13.0-beta.2 lo stato non si sceglie più dal modulo degli esercizi (il campo è andato via): la prova lo scrive nel database, e il «chiuso» di
 * allora è «bloccato» (decisione 1118). Lo stato dell'esercizio nuovo lo sceglie il programma (decisione 1123). La pagina «Nuovo esercizio» non c'è più
 * (decisione 1216): le prove chiedono l'esercizio nuovo alla funzione unica da cui la pagina passava (`CreazioneDellEsercizio`), e il messaggio della
 * pagina, che nominava la gestione agganciata, se ne è andato con lei.
 *
 * Che cosa non copre: le altre registrazioni senza un esercizio aperto; i database diversi da sqlite.
 */

use App\Exceptions\Gestionale\AnnoPassatoNonSiCreaException;
use App\Models\Esercizio;
use App\Models\Gestione;
use App\Services\Gestionale\Esercizi\CreazioneDellEsercizio;
use App\Services\Gestionale\Esercizi\EsercizioCreato;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Beta52TotaliScenari.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->user = b52tAdmin();
    b52tSqliteJson();
});

// La frase di `NessunEsercizioInCorsoException`: dalla decisione 1216 non manda più a «Nuovo esercizio», che non c'è.
const B15EC_SENZA_ESERCIZIO = 'Il condominio non ha un esercizio in corso: non c\'è un esercizio dove registrare.';

/** Lo stato dell'esercizio, scritto nel database: la pagina degli esercizi non lo cambia più (1.13.0-beta.2). */
function b15ecStato($test, array $s, Esercizio $e, string $stato): void
{
    DB::table('esercizi')->where('id', $e->id)->update(['stato' => $stato]);
    expect($e->fresh()->stato)->toBe($stato);
}

/**
 * Un condominio senza gestioni, con il 2026 già chiuso: senza nessun esercizio il gestionale ne creerebbe uno da sé alla prima richiesta
 * (`EnsureCondominioHasEsercizio`), e la prova non misurerebbe l'esercizio nuovo che nasce dopo un anno chiuso.
 */
function b15ecSenzaGestioni(): array
{
    $s = b52tCondominio();
    $s['e'] = Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Esercizio 2026', 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31', 'stato' => 'bloccato']);

    return $s;
}

/** L'esercizio 2027 dalla funzione unica degli esercizi, come lo creava la pagina «Nuovo esercizio»; lo stato lo sceglie il programma. */
function b15ecCrea(array $s, int $anno = 2027): EsercizioCreato
{
    return app(CreazioneDellEsercizio::class)->crea($s['c'], [
        'nome' => "Esercizio {$anno}", 'descrizione' => "Anno {$anno}", 'data_inizio' => "{$anno}-01-01", 'data_fine' => "{$anno}-12-31",
    ], rifiutaSovrapposizioni: true);
}

/** Le gestioni agganciate all'esercizio: tipo => id. */
function b15ecGestioni(int $esercizioId): array
{
    return DB::table('esercizio_gestione as eg')->join('gestioni as g', 'g.id', '=', 'eg.gestione_id')->where('eg.esercizio_id', $esercizioId)
        ->orderBy('g.id')->get(['g.tipo', 'g.id'])->map(fn ($r) => [$r->tipo, (int) $r->id])->all();
}

it('con il solo esercizio chiuso l\'incasso torna al modulo con il motivo, non dà una pagina 500 e non scrive niente', function () {
    $s = b52tScenario($this);
    $piano = b52tPiano($this, $s);
    b52tApprova($this, $s, $piano);
    b52tEmetti($this, $s, $piano, 1, false);
    $quota = DB::table('rate_quote')->where('rata_id', b52tRata($piano, 1))->where('anagrafica_id', $s['persone']['ugo']->id)->first();
    $richiesta = [
        'pagante_id' => $s['persone']['ugo']->id, 'cassa_id' => $s['cassa']->id, 'data_pagamento' => '2026-03-05',
        'importo_totale' => number_format($quota->importo / 100, 2, '.', ''), 'eccedenza' => '0.00',
        'dettaglio_pagamenti' => [['rata_id' => $quota->id, 'importo' => number_format($quota->importo / 100, 2, '.', '')]], 'descrizione' => 'Bonifico di Ugo',
    ];
    $incassi = fn () => DB::table('scritture_contabili')->where('condominio_id', $s['c']->id)->where('tipo_movimento', 'incasso_rata')->count();
    b15ecStato($this, $s, $s['e'], 'bloccato');

    $this->actingAs($this->user)->from('/nuovo-incasso')->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]), $richiesta)
        ->assertRedirect('/nuovo-incasso')
        // Dalla 1.13.0-beta.2 lo dice il servizio dell'esercizio della data, sotto il suo codice (decisioni 1121 (e), 1125): la frase è la stessa.
        ->assertSessionHasErrors([\App\Exceptions\Gestionale\NessunEsercizioInCorsoException::CODICE => B15EC_SENZA_ESERCIZIO]);

    expect($incassi())->toBe(0)
        ->and((int) DB::table('rate_quote')->where('id', $quota->id)->value('importo_pagato'))->toBe(0);

    // La controprova: con l'esercizio riaperto la stessa richiesta si registra.
    b15ecStato($this, $s, $s['e']->fresh(), 'aperto');
    $this->actingAs($this->user)->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]), $richiesta)->assertRedirect()->assertSessionHasNoErrors();
    expect($incassi())->toBe(1);
});

it('l\'esercizio nuovo nasce con la gestione ordinaria del condominio agganciata, la pagina delle gestioni la mostra e il primo saldo iniziale si salva', function () {
    $s = b52tScenario($this);
    b15ecStato($this, $s, $s['e'], 'bloccato');
    $delChiuso = DB::table('esercizio_gestione')->where('esercizio_id', $s['e']->id)->get()->map(fn ($r) => (array) $r)->all();

    $nuovo = b15ecCrea($s)->esercizio;
    expect($nuovo->stato)->toBe(Esercizio::IN_CORSO);

    expect(b15ecGestioni($nuovo->id))->toBe([['ordinaria', (int) $s['g']->id]])
        // La gestione è la stessa del 2026, non una seconda, e le righe dell'esercizio chiuso sono quelle di prima.
        ->and(Gestione::where('condominio_id', $s['c']->id)->count())->toBe(1)
        ->and(DB::table('esercizio_gestione')->where('esercizio_id', $s['e']->id)->get()->map(fn ($r) => (array) $r)->all())->toBe($delChiuso);

    // Il legame nel registro delle modifiche, come quando si aggancia dalla pagina della gestione.
    $riga = DB::table('registro_modifiche')->where('oggetto_tipo', \App\Services\RegistroModifiche\CatalogoDelRegistro::tipoDi($s['g']))
        ->where('oggetto_id', $s['g']->id)->orderByDesc('id')->first();
    $campo = collect(json_decode($riga?->campi ?? '[]', true))->firstWhere('chiave', 'esercizi');
    expect($riga?->azione)->toBe('modificata')
        ->and($campo['prima'] ?? null)->toBe('Esercizio 2026')
        ->and($campo['dopo'] ?? null)->toBe('Esercizio 2026, Esercizio 2027');

    $gestioni = $this->actingAs($this->user)->get(route('admin.gestionale.esercizi.gestioni.index', [$s['c'], $nuovo]))->assertOk()
        ->viewData('page')['props']['gestioni'];
    expect(array_column($gestioni, 'id'))->toBe([$s['g']->id]);

    // Il capo della catena: il primo saldo iniziale dell'anno nuovo.
    $this->actingAs($this->user)->post(route('admin.gestionale.saldi.store', [$s['c']]), [
        'immobile_id' => $s['unita']['A']->id, 'anagrafica_id' => $s['persone']['ugo']->id, 'gestione_id' => b15ecGestioni($nuovo->id)[0][1], 'saldo_iniziale' => 5000,
    ])->assertRedirect()->assertSessionHasNoErrors();

    $saldo = DB::table('saldi')->where('condominio_id', $s['c']->id)->first();
    expect($saldo)->not->toBeNull()
        ->and((int) $saldo->esercizio_id)->toBe($nuovo->id)
        ->and((int) $saldo->gestione_id)->toBe((int) $s['g']->id)
        ->and((int) $saldo->saldo_iniziale)->toBe(5000);
});

it('un condominio senza gestione ordinaria la riceve con l\'esercizio nuovo, anche se l\'esercizio nasce chiuso', function (int $anno, string $stato) {
    $s = b15ecSenzaGestioni();

    $nuovo = b15ecCrea($s, $anno)->esercizio;
    $ordinaria = Gestione::where('condominio_id', $s['c']->id)->where('tipo', 'ordinaria')->get();

    expect($nuovo->stato)->toBe($stato)
        ->and($ordinaria)->toHaveCount(1)
        ->and(b15ecGestioni($nuovo->id))->toBe([['ordinaria', $ordinaria[0]->id]]);
})->with([
    // Dopo il 2026 bloccato, senza un esercizio in corso: il 2027 nasce in corso. Un anno prima del 2026 non si crea a mano (1104, 1176).
    'in corso' => [2027, 'aperto'],
]);

it('un anno prima di un bloccato non si crea a mano, nemmeno senza un in corso', function () {
    $s = b15ecSenzaGestioni();

    expect(fn () => b15ecCrea($s, 2025))->toThrow(AnnoPassatoNonSiCreaException::class);

    expect(Esercizio::where('condominio_id', $s['c']->id)->where('nome', 'Esercizio 2025')->exists())->toBeFalse();
});

it('se la gestione non si può agganciare, l\'esercizio non resta creato a metà', function () {
    $s = b15ecSenzaGestioni();
    // Il nome della gestione ordinaria è già di una straordinaria: la creazione della gestione fallisce sull'indice unico.
    Gestione::create(['condominio_id' => $s['c']->id, 'nome' => 'Gestione ordinaria', 'tipo' => 'straordinaria', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31']);

    expect(fn () => b15ecCrea($s))->toThrow(\Illuminate\Database\QueryException::class);

    expect(Esercizio::where('condominio_id', $s['c']->id)->pluck('nome')->all())->toBe(['Esercizio 2026']);
});

it('con due gestioni ordinarie l\'esercizio nuovo aggancia la prima attiva, non una spenta', function () {
    $s = b52tScenario($this);
    b15ecStato($this, $s, $s['e'], 'bloccato');
    $s['g']->forceFill(['attiva' => false, 'nome' => 'Ordinaria 2026'])->save();
    $attiva = Gestione::create(['condominio_id' => $s['c']->id, 'nome' => 'Ordinaria 2027', 'tipo' => 'ordinaria', 'attiva' => true, 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31']);

    $nato = b15ecCrea($s);

    expect(b15ecGestioni($nato->esercizio->id))->toBe([['ordinaria', (int) $attiva->id]])
        ->and($nato->gestione->id)->toBe($attiva->id);
});

it('con due gestioni ordinarie attive l\'esercizio nuovo aggancia la prima, e con una sola quella', function () {
    $s = b52tScenario($this);
    b15ecStato($this, $s, $s['e'], 'bloccato');
    $seconda = Gestione::create(['condominio_id' => $s['c']->id, 'nome' => 'Ordinaria bis', 'tipo' => 'ordinaria', 'attiva' => true, 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31']);

    $nuovo = b15ecCrea($s)->esercizio;
    expect(b15ecGestioni($nuovo->id))->toBe([['ordinaria', (int) $s['g']->id]])
        ->and(b15ecGestioni($nuovo->id))->not->toContain(['ordinaria', (int) $seconda->id]);

    $seconda->delete();
    // Il 2028 dopo il 2027 in corso non nasce dalla funzione unica (decisione 1125): il 2027 si chiude prima, nel database.
    b15ecStato($this, $s, $nuovo, 'bloccato');
    $nato = b15ecCrea($s, 2028);
    expect($nato->gestione->id)->toBe((int) $s['g']->id)
        ->and(b15ecGestioni($nato->esercizio->id))->toBe([['ordinaria', (int) $s['g']->id]]);
});
