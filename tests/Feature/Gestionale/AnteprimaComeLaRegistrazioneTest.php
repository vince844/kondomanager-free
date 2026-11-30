<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * «Cosa cambierà» rifiuta come la registrazione: quando le quote di un ruolo, dopo il passaggio, supererebbero 100 (dati che non tornano, di solito da
 * un'importazione), l'anteprima risponde 422 sullo stesso campo e con la stessa frase di «Registra passaggio», e nessuna delle due scrive. I cinque tipi:
 * vendita, riserva d'usufrutto, vendita della nuda proprietà, estinzione dell'usufrutto, successione. Prima il pannello mostrava tutto e l'errore arrivava
 * al clic.
 *
 * Accanto: un'anteprima che la registrazione accetta resta 200 (anche quando alla registrazione mancherebbe solo la spunta del cancello o la scelta sul
 * conguaglio, che il pannello chiede) e non lascia niente scritto.
 */

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

require_once __DIR__.'/Support/ScenariFineLocazione.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutMiddleware([\App\Http\Middleware\HandleInertiaRequests::class]);
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    $permesso = Permission::firstOrCreate(['name' => 'Accesso pannello amministratore', 'guard_name' => 'web']);
    $ruolo = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $ruolo->givePermissionTo($permesso);
    $this->user = User::factory()->create();
    $this->user->assignRole($ruolo);
});

/** Che cosa un passaggio scrive: le righe di titolarità, i passaggi, i saldi, le quote e il registro delle modifiche. */
function t5s_scritto(array $s): array
{
    return [
        'righe' => DB::table('anagrafica_immobile')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all(),
        'passaggi' => DB::table('subentri')->count(),
        'saldi' => DB::table('saldi')->count(),
        'quote' => DB::table('rate_quote')->orderBy('id')->get(['id', 'anagrafica_id', 'importo'])->map(fn ($r) => (array) $r)->all(),
        'registro' => DB::table('registro_modifiche')->count(),
    ];
}

/** La stessa richiesta all'anteprima e alla registrazione: il messaggio dell'errore sul campo, uguale, senza scrivere niente. */
function t5s_rifiutanoInsieme($test, array $s, array $dati, string $campo, string $frase): void
{
    $prima = t5s_scritto($s);

    $anteprima = fclAnteprimaRisposta($test, $s, $dati);
    $anteprima->assertStatus(422)->assertJsonValidationErrors([$campo => $frase]);

    session()->forget('errors');
    $test->actingAs($test->user)->post(route('admin.gestionale.immobili.passaggi.store', [$s['c'], $s['unita']]),
        $dati + ['ho_letto' => true, 'nota_cancello' => 'Atto letto, rate controllate'])->assertSessionHasErrors([$campo => $anteprima->json("errors.$campo.0")]);

    expect(t5s_scritto($s))->toEqual($prima);
}

function t5s_modulo(array $s, string $tipo, string $esce, string $ruoloUscente, array $extra): array
{
    return ['riga_uscente_id' => fclRiga($s, $esce, $ruoloUscente), 'decorrenza' => '2026-05-01', 'quota' => 100, 'copia_autentica' => false, 'pertinenze' => []]
        + ['tipo' => $tipo] + $extra;
}

it('la vendita a chi è già proprietario per intero si rifiuta già nell\'anteprima', function () {
    $s = fclScenario([['Ugo', 'proprietario', 100], ['Elsa', 'proprietario', 100]], ['inquilini' => []]);

    t5s_rifiutanoInsieme($this, $s, t5s_modulo($s, 'vendita', 'Ugo', 'proprietario', ['tipologia' => 'proprietario', 'anagrafica_entrante_id' => $s['persone']['Elsa']->id]),
        'quota', 'Interno 1 — la somma delle quote per proprietario non può superare 100: il 1 maggio 2026 farebbe 200.');
});

it('la riserva d\'usufrutto su una nuda proprietà già piena si rifiuta già nell\'anteprima', function () {
    $s = fclScenario([['Ugo', 'proprietario', 100], ['Elsa', 'nuda_proprietario', 100]], ['inquilini' => []]);

    t5s_rifiutanoInsieme($this, $s, t5s_modulo($s, 'vendita', 'Ugo', 'proprietario', ['sottotipo' => 'riserva_usufrutto', 'tipologia' => 'nuda_proprietario',
        'anagrafica_entrante_id' => $s['persone']['Elsa']->id, 'ordinaria_dopo_atto' => 'usufruttuario']),
        'quota', 'Interno 1 — la somma delle quote per nudo proprietario non può superare 100: il 1 maggio 2026 farebbe 200.');
});

it('la vendita della nuda proprietà a chi la ha già per intero si rifiuta già nell\'anteprima', function () {
    $s = fclScenario([['Ugo', 'nuda_proprietario', 100], ['Elsa', 'nuda_proprietario', 100], ['Anna', 'usufruttuario', 100]], ['inquilini' => []]);

    t5s_rifiutanoInsieme($this, $s, t5s_modulo($s, 'vendita', 'Ugo', 'nuda_proprietario', ['tipologia' => 'nuda_proprietario', 'anagrafica_entrante_id' => $s['persone']['Elsa']->id]),
        'quota', 'Interno 1 — la somma delle quote per nudo proprietario non può superare 100: il 1 maggio 2026 farebbe 200.');
});

it('l\'estinzione dell\'usufrutto accanto a un proprietario per intero si rifiuta già nell\'anteprima', function () {
    $s = fclScenario([['Ugo', 'nuda_proprietario', 100], ['Anna', 'usufruttuario', 100], ['Elsa', 'proprietario', 100]], ['inquilini' => []]);

    t5s_rifiutanoInsieme($this, $s, t5s_modulo($s, 'usufrutto', 'Anna', 'usufruttuario', ['sottotipo' => 'estinzione', 'tipologia' => 'proprietario']),
        'quota', 'Interno 1 — la somma delle quote per proprietario non può superare 100: il 1 maggio 2026 farebbe 200.');
});

it('la successione che porterebbe i proprietari al 160 % si rifiuta già nell\'anteprima', function () {
    $s = fclScenario([['Ugo', 'proprietario', 100], ['Elsa', 'proprietario', 60]], ['inquilini' => []]);
    $marco = fclPersona($s, 'Marco');

    t5s_rifiutanoInsieme($this, $s, t5s_modulo($s, 'successione', 'Ugo', 'proprietario', ['tipologia' => 'proprietario',
        'eredi' => [['anagrafica_id' => $marco->id, 'quota' => 100]], 'arretrato' => 'eredi']),
        'quota', 'Interno 1 — la somma delle quote per proprietario non può superare 100: il 1 maggio 2026 farebbe 160.');
});

it('la vendita che le quote reggono resta 200 anche senza la spunta, e l\'anteprima non scrive niente', function () {
    $s = fclScenario([['Ugo', 'proprietario', 50], ['Elsa', 'proprietario', 50]], ['inquilini' => []]);
    fclGenera($s);
    fclEmetti($this, $s, '2026-04-30');
    $dati = t5s_modulo($s, 'vendita', 'Ugo', 'proprietario', ['tipologia' => 'proprietario', 'anagrafica_entrante_id' => $s['persone']['Elsa']->id]);
    $dati['quota'] = 50;
    $prima = t5s_scritto($s);

    $anteprima = fclAnteprima($this, $s, $dati);

    expect($anteprima['cancello']['richiesto'])->toBeTrue()
        ->and(t5s_scritto($s))->toEqual($prima);
});

it('nella successione con l\'arretrato a nome del defunto l\'anteprima non pretende la scelta sul conguaglio, che il pannello chiede', function () {
    $s = fclScenario([['Ugo', 'proprietario', 100]], ['inquilini' => []]);
    $marco = fclPersona($s, 'Marco');
    fclGenera($s);
    fclEmetti($this, $s, '2026-06-30');
    $prima = t5s_scritto($s);

    $anteprima = fclAnteprima($this, $s, t5s_modulo($s, 'successione', 'Ugo', 'proprietario', ['tipologia' => 'proprietario',
        'eredi' => [['anagrafica_id' => $marco->id, 'quota' => 100]], 'arretrato' => 'defunto']));

    expect($anteprima['rate']['conguaglio']['coppie'] ?? [])->not->toBeEmpty()
        ->and(t5s_scritto($s))->toEqual($prima);
});
