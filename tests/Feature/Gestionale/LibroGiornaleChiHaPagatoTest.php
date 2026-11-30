<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Actions\Gestionale\Movimenti\StoreIncassoRateAction;
use App\Actions\Gestionale\Movimenti\StornoIncassoRateAction;
use App\Actions\Gestionale\Rimborsi\RimborsaCreditoAction;
use App\Enums\NaturaStorno;
use App\Enums\TipoMovimentoContabile;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestionale\Cassa;
use App\Models\Gestionale\ContoContabile;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestionale\Rata;
use App\Models\Gestionale\RataQuote;
use App\Models\Gestionale\RigaScrittura;
use App\Models\Gestionale\ScritturaContabile;
use App\Models\Gestione;
use App\Models\Immobile;
use App\Models\User;
use App\Services\Gestionale\RegistroContabilitaService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

/**
 * Coda 859: sotto la causale del libro giornale c'è chi ha pagato (o a chi va il movimento), solo sui movimenti di una persona. Il nome è lo stesso
 * che il registro di contabilità scrive come controparte, e la ricerca lo trova.
 */
function lg859Scenario(): object
{
    app()[PermissionRegistrar::class]->forgetCachedPermissions();
    $permesso = Permission::firstOrCreate(['name' => 'Accesso pannello amministratore', 'guard_name' => 'web']);
    $ruolo = Role::firstOrCreate(['name' => 'amministratore', 'guard_name' => 'web']);
    $ruolo->givePermissionTo($permesso);
    $admin = User::factory()->create();
    $admin->assignRole($ruolo);

    $condominio = Condominio::create([
        'nome' => 'Condominio Giornale', 'uuid' => (string) Str::uuid(),
        'indirizzo' => 'Via Roma 1', 'citta' => 'Roma', 'cap' => '00100', 'provincia' => 'RM',
    ]);
    $esercizio = Esercizio::create([
        'condominio_id' => $condominio->id, 'nome' => '2026',
        'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31', 'stato' => 'aperto',
    ]);
    $gestione = Gestione::create([
        'condominio_id' => $condominio->id, 'nome' => 'Ordinaria', 'tipo' => 'ordinaria', 'data_inizio' => '2026-01-01',
    ]);
    $gestione->esercizi()->attach($esercizio->id, ['attiva' => true]);

    $conto = fn (string $codice, string $nome, string $tipo, string $ruoloConto) => ContoContabile::create([
        'condominio_id' => $condominio->id, 'codice' => $codice, 'nome' => $nome, 'tipo' => $tipo, 'ruolo' => $ruoloConto, 'categoria' => 'liquidita',
    ]);
    $contoBanca = $conto('10.10', 'Banca', 'attivo', 'banca');
    $contoCrediti = $conto('10.20', 'Crediti vs Condomini', 'attivo', 'crediti_condomini');
    $contoPassate = $conto('30.10', 'Passate gestioni', 'passivo', 'passate_gestioni');
    $cassa = Cassa::create([
        'condominio_id' => $condominio->id, 'conto_contabile_id' => $contoBanca->id,
        'nome' => 'Banca', 'tipo' => 'banca', 'attiva' => true,
    ]);

    $persona = function (string $nome) use ($condominio) {
        $p = Anagrafica::create([
            'nome' => $nome, 'email' => Str::slug($nome).'@test.it', 'indirizzo' => 'Via Roma 1', 'cap' => '00100', 'citta' => 'Roma',
            'provincia' => 'RM', 'codice_fiscale' => strtoupper(Str::random(16)),
        ]);
        $p->condomini()->attach($condominio->id);

        return $p;
    };
    $mario = $persona('Mario Rossi');
    $anna = $persona('Anna Rossi');
    $lucia = $persona('Lucia Bianchi');
    $carlo = $persona('Carlo Verdi');

    $immobile = Immobile::create([
        'condominio_id' => $condominio->id, 'nome' => 'Interno 1', 'descrizione' => 'Appartamento',
        'interno' => '1', 'foglio' => '1', 'particella' => '1', 'subalterno' => '1',
    ]);
    $immobile->anagrafiche()->attach($mario->id, ['tipologia' => 'proprietario', 'quota' => 100, 'attivo' => true, 'data_inizio' => '2020-01-01']);

    $piano = PianoRate::create([
        'condominio_id' => $condominio->id, 'gestione_id' => $gestione->id, 'nome' => 'Piano 2026', 'numero_rate' => 2,
    ]);
    $rata1 = Rata::create(['piano_rate_id' => $piano->id, 'numero_rata' => 1, 'data_scadenza' => '2026-03-31', 'importo_totale' => 30000, 'stato' => 'emessa']);
    $debito = RataQuote::create([
        'rata_id' => $rata1->id, 'anagrafica_id' => $mario->id, 'immobile_id' => $immobile->id,
        'importo' => 30000, 'importo_pagato' => 0, 'stato' => 'da_pagare', 'data_scadenza' => '2026-03-31',
    ]);

    return (object) compact(
        'admin', 'condominio', 'esercizio', 'gestione', 'cassa', 'contoBanca', 'contoCrediti', 'contoPassate', 'immobile', 'piano', 'rata1', 'debito',
        'mario', 'anna', 'lucia', 'carlo'
    );
}

function lg859Incassa(object $s, array $campi = []): ScritturaContabile
{
    return app(StoreIncassoRateAction::class)->execute(array_merge([
        'pagante_id' => $s->mario->id,
        'cassa_id' => $s->cassa->id,
        'gestione_id' => $s->gestione->id,
        'data_pagamento' => '2026-06-10',
        'importo_totale' => 300.00,
        'descrizione' => 'Bonifico',
        'eccedenza' => 0,
        'dettaglio_pagamenti' => [['rata_id' => $s->debito->id, 'importo' => 300.00]],
    ], $campi), $s->condominio, $s->esercizio);
}

/** Una scrittura scritta a mano, con le righe date come [anagrafica|null, tipo_riga, importo, cassa?]. */
function lg859Scrittura(object $s, TipoMovimentoContabile $tipo, array $righe, string $causale = 'Scrittura', ?int $padre = null): ScritturaContabile
{
    $scrittura = ScritturaContabile::create([
        'condominio_id' => $s->condominio->id, 'esercizio_id' => $s->esercizio->id, 'gestione_id' => $s->gestione->id,
        'data_registrazione' => '2026-06-11', 'data_competenza' => '2026-06-11', 'causale' => $causale,
        'tipo_movimento' => $tipo->value, 'stato' => 'registrata', 'scrittura_padre_id' => $padre,
    ]);
    foreach ($righe as [$anagrafica, $verso, $importo]) {
        RigaScrittura::create([
            'scrittura_id' => $scrittura->id, 'conto_contabile_id' => $s->contoCrediti->id,
            'anagrafica_id' => $anagrafica?->id, 'tipo_riga' => $verso, 'importo' => $importo,
        ]);
    }

    return $scrittura;
}

/** Le righe dell'elenco a schermo, per id della scrittura. */
function lg859Elenco(object $s, array $query = []): array
{
    $risposta = test()->actingAs($s->admin)
        ->get(route('admin.gestionale.esercizi.scritture.index', array_merge([$s->condominio, $s->esercizio], $query)));
    $risposta->assertOk();
    $righe = json_decode(json_encode($risposta->viewData('page')['props']['scritture']['data']), true);

    return collect($righe)->keyBy('id')->all();
}

/** La persona del dettaglio della scrittura. */
function lg859Dettaglio(object $s, ScritturaContabile $scrittura): ?string
{
    $risposta = test()->actingAs($s->admin)->get(route('admin.gestionale.scritture.show', [$s->condominio, $scrittura]));
    $risposta->assertOk();
    $props = $risposta->viewData('page')['props']['scrittura'];

    return $props['persona'] ?? null;
}

/** La controparte che il registro di contabilità scrive sulla riga di cassa di una scrittura. */
function lg859DalRegistro(object $s, ScritturaContabile $scrittura): ?string
{
    $righe = app(RegistroContabilitaService::class)->registro($s->esercizio);

    return collect($righe)->firstWhere('scrittura_id', $scrittura->id)['controparte'] ?? null;
}

test('un incasso porta il nome di chi ha pagato, nell\'elenco, nel dettaglio e come nel registro', function () {
    $s = lg859Scenario();
    $incasso = lg859Incassa($s);

    expect(lg859Elenco($s)[$incasso->id]['persona'])->toBe('Mario Rossi')
        ->and(lg859Dettaglio($s, $incasso))->toBe('Mario Rossi')
        ->and(lg859DalRegistro($s, $incasso))->toBe('Mario Rossi');
});

test('un incasso versato da un\'altra persona dice «per conto di», come il registro, e così il suo storno', function () {
    $s = lg859Scenario();
    $incasso = lg859Incassa($s, ['versato_da_id' => $s->anna->id]);

    expect(lg859Elenco($s)[$incasso->id]['persona'])->toBe('Anna Rossi per conto di Mario Rossi')
        ->and(lg859Dettaglio($s, $incasso))->toBe('Anna Rossi per conto di Mario Rossi')
        ->and(lg859DalRegistro($s, $incasso))->toBe('Anna Rossi per conto di Mario Rossi');

    app(StornoIncassoRateAction::class)->execute($incasso, $s->condominio, NaturaStorno::VERSAMENTO_TORNATO);
    $storno = ScritturaContabile::where('scrittura_padre_id', $incasso->id)->where('tipo_movimento', 'rettifica')->firstOrFail();

    expect(lg859Elenco($s)[$storno->id]['persona'])->toBe('Anna Rossi per conto di Mario Rossi')
        ->and(lg859Dettaglio($s, $storno))->toBe('Anna Rossi per conto di Mario Rossi')
        ->and(lg859DalRegistro($s, $storno))->toBe('Anna Rossi per conto di Mario Rossi');
});

test('lo storno di un incasso senza «Versato da» ha il nome dell\'incasso, come il registro', function () {
    $s = lg859Scenario();
    $incasso = lg859Incassa($s);
    app(StornoIncassoRateAction::class)->execute($incasso, $s->condominio, NaturaStorno::VERSAMENTO_TORNATO);
    $storno = ScritturaContabile::where('scrittura_padre_id', $incasso->id)->where('tipo_movimento', 'rettifica')->firstOrFail();

    expect(lg859Elenco($s)[$storno->id]['persona'])->toBe('Mario Rossi')
        ->and(lg859DalRegistro($s, $storno))->toBe('Mario Rossi');
});

test('la compensazione con il credito e il rimborso dicono la persona', function () {
    $s = lg859Scenario();

    // La parte in più dell'incasso resta credito di Mario: poi si rimborsa.
    $incasso = lg859Incassa($s, ['importo_totale' => 350.00, 'eccedenza' => 50.00]);
    $rimborso = app(RimborsaCreditoAction::class)->execute(
        $s->condominio, $s->esercizio, $s->debito->fresh(), $s->cassa, CarbonImmutable::parse('2026-06-12'), 2000, null
    );

    // La compensazione: un'altra rata pagata con il credito che resta.
    $rata2 = Rata::create(['piano_rate_id' => $s->piano->id, 'numero_rata' => 2, 'data_scadenza' => '2026-07-31', 'importo_totale' => 2000, 'stato' => 'emessa']);
    $debito2 = RataQuote::create([
        'rata_id' => $rata2->id, 'anagrafica_id' => $s->mario->id, 'immobile_id' => $s->immobile->id,
        'importo' => 2000, 'importo_pagato' => 0, 'stato' => 'da_pagare', 'data_scadenza' => '2026-07-31',
    ]);
    lg859Incassa($s, [
        'importo_totale' => 0, 'eccedenza' => 0,
        'dettaglio_pagamenti' => [
            ['rata_id' => $debito2->id, 'importo' => 20.00],
            ['rata_id' => $s->debito->id, 'importo' => -20.00],
        ],
    ]);
    $compensazione = ScritturaContabile::where('tipo_movimento', 'storno_credito')->firstOrFail();

    $elenco = lg859Elenco($s);
    expect($elenco[$incasso->id]['persona'])->toBe('Mario Rossi')
        ->and($elenco[$rimborso->id]['persona'])->toBe('Mario Rossi')
        ->and($elenco[$compensazione->id]['persona'])->toBe('Mario Rossi');
});

test('un incasso da terzi con la persona la dice, senza persona no', function () {
    $s = lg859Scenario();
    $con = lg859Scrittura($s, TipoMovimentoContabile::INCASSO_DIVERSO, [[$s->carlo, 'dare', 1000], [$s->carlo, 'avere', 1000]], 'Antenna');
    $senza = lg859Scrittura($s, TipoMovimentoContabile::INCASSO_DIVERSO, [[null, 'dare', 1000], [null, 'avere', 1000]], 'Interessi');
    $storno = lg859Scrittura($s, TipoMovimentoContabile::STORNO_INCASSO_DIVERSO, [[$s->carlo, 'avere', 1000], [$s->carlo, 'dare', 1000]], 'Storno antenna', $con->id);

    $elenco = lg859Elenco($s);
    expect($elenco[$con->id]['persona'])->toBe('Carlo Verdi')
        ->and($elenco[$senza->id]['persona'])->toBeNull()
        ->and($elenco[$storno->id]['persona'])->toBe('Carlo Verdi');
});

test('emissione, pagamento a un fornitore, giroconto e rettifica di un\'emissione non hanno nessun nome', function () {
    $s = lg859Scenario();
    $emissione = lg859Scrittura($s, TipoMovimentoContabile::EMISSIONE_RATA, [[$s->mario, 'dare', 1000], [$s->lucia, 'dare', 1000], [null, 'avere', 2000]]);
    $pagamento = lg859Scrittura($s, TipoMovimentoContabile::PAGAMENTO_FORNITORE, [[$s->mario, 'dare', 1000], [null, 'avere', 1000]]);
    $giroconto = lg859Scrittura($s, TipoMovimentoContabile::GIROCONTO, [[null, 'dare', 1000], [null, 'avere', 1000]]);
    $rettifica = lg859Scrittura($s, TipoMovimentoContabile::RETTIFICA, [[$s->mario, 'avere', 1000], [null, 'dare', 1000]], 'Rettifica', $emissione->id);
    $senzaPadre = lg859Scrittura($s, TipoMovimentoContabile::RETTIFICA, [[$s->mario, 'avere', 1000], [null, 'dare', 1000]], 'Riallineamento');

    $elenco = lg859Elenco($s);
    foreach ([$emissione, $pagamento, $giroconto, $rettifica, $senzaPadre] as $scrittura) {
        expect($elenco[$scrittura->id])->toHaveKey('persona')
            ->and($elenco[$scrittura->id]['persona'])->toBeNull();
    }
});

test('con due persone si leggono tutte e due, con tre o più la prima e quante altre', function () {
    $s = lg859Scenario();
    $due = lg859Scrittura($s, TipoMovimentoContabile::INCASSO_RATA, [[null, 'dare', 2000], [$s->mario, 'avere', 1000], [$s->lucia, 'avere', 1000]]);
    $tre = lg859Scrittura($s, TipoMovimentoContabile::INCASSO_RATA, [[null, 'dare', 3000], [$s->mario, 'avere', 1000], [$s->lucia, 'avere', 1000], [$s->carlo, 'avere', 1000]]);

    $elenco = lg859Elenco($s);
    expect($elenco[$due->id]['persona'])->toBe('Mario Rossi e Lucia Bianchi')
        ->and($elenco[$tre->id]['persona'])->toBe('Mario Rossi e altri 2');
});

test('la stampa scrive il nome sotto la causale, e il PDF lo contiene', function () {
    $s = lg859Scenario();
    $incasso = lg859Incassa($s, ['versato_da_id' => $s->anna->id]);
    lg859Scrittura($s, TipoMovimentoContabile::GIROCONTO, [[null, 'dare', 1000], [null, 'avere', 1000]], 'Giroconto fondo');

    $dati = null;
    View::composer('pdf.gestionale.libro_giornale', function ($v) use (&$dati) {
        $dati ??= $v->getData();
    });
    $risposta = test()->actingAs($s->admin)->get(route('admin.gestionale.esercizi.scritture.print', [$s->condominio, $s->esercizio]));
    $risposta->assertOk();
    expect($risposta->headers->get('Content-Type'))->toBe('application/pdf');

    $perScrittura = collect($dati['righe'])->groupBy('causale');
    expect($perScrittura['Bonifico']->pluck('persona')->unique()->all())->toBe(['Anna Rossi per conto di Mario Rossi'])
        ->and($perScrittura['Giroconto fondo']->pluck('persona')->unique()->all())->toBe([null]);

    $testo = preg_replace('/\s+/u', ' ', strip_tags(view('pdf.gestionale.libro_giornale', $dati)->render()));
    expect($testo)->toContain('Bonifico Anna Rossi per conto di Mario Rossi');
});

test('la ricerca trova il nome scritto sotto la causale, non quello nascosto nelle righe di un\'emissione', function () {
    $s = lg859Scenario();
    $incasso = lg859Incassa($s, ['versato_da_id' => $s->anna->id]);
    $diMario = lg859Scrittura($s, TipoMovimentoContabile::INCASSO_DIVERSO, [[$s->mario, 'dare', 1000], [$s->mario, 'avere', 1000]], 'Antenna');
    $emissione = lg859Scrittura($s, TipoMovimentoContabile::EMISSIONE_RATA, [[$s->mario, 'dare', 1000], [$s->lucia, 'dare', 1000], [null, 'avere', 2000]], 'Emissione rata 2');
    app(StornoIncassoRateAction::class)->execute($incasso, $s->condominio, NaturaStorno::VERSAMENTO_TORNATO);
    $storno = ScritturaContabile::where('scrittura_padre_id', $incasso->id)->where('tipo_movimento', 'rettifica')->firstOrFail();

    expect(array_keys(lg859Elenco($s, ['search' => 'rossi'])))->toEqualCanonicalizing([$incasso->id, $diMario->id, $storno->id])
        ->and(array_keys(lg859Elenco($s, ['search' => 'Anna Rossi'])))->toEqualCanonicalizing([$incasso->id, $storno->id])
        ->and(array_keys(lg859Elenco($s, ['search' => 'Bianchi'])))->toBe([])
        ->and(array_keys(lg859Elenco($s, ['search' => 'Emissione'])))->toBe([$emissione->id]);
});
