<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La pagina «Edifici» di una tabella (issue #75): i dati del primo passaggio e la pagina. Il ricalcolo è provato in TabellaInDuePassaggiTest.
 *
 * Salvare scrive le righe degli edifici e segna la tabella «in due passaggi»; un edificio non pronto non scrive le sue unità. Le righe accettano solo tabelle interne a mano
 * di questo condominio, una tabella che fa da tabella interna non diventa in due passaggi, e «Torna a mano» toglie le righe lasciando le quote.
 */

use App\Models\Condominio;
use App\Models\Tabella;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function edtUtente(bool $modifica = true): \App\Models\User
{
    Permission::firstOrCreate(['name' => 'Accesso pannello amministratore', 'guard_name' => 'web']);
    Permission::firstOrCreate(['name' => 'Modifica condomini', 'guard_name' => 'web']);
    $utente = \App\Models\User::factory()->create();
    $utente->givePermissionTo(...($modifica ? ['Accesso pannello amministratore', 'Modifica condomini'] : ['Accesso pannello amministratore']));

    return $utente;
}

/** Un condominio con l'esercizio, la gestione e il piano dei conti che i middleware della rotta pretendono. */
function edtCondominio(): Condominio
{
    $condominio = Condominio::factory()->create();
    DB::table('esercizi')->insert(['condominio_id' => $condominio->id, 'nome' => 'Esercizio 2026', 'stato' => 'aperto',
        'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31', 'created_at' => now(), 'updated_at' => now()]);
    $gestioneId = DB::table('gestioni')->insertGetId(['condominio_id' => $condominio->id, 'nome' => 'Gestione Ordinaria', 'tipo' => 'ordinaria',
        'attiva' => true, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('piani_conti')->insert(['condominio_id' => $condominio->id, 'gestione_id' => $gestioneId, 'nome' => 'Piano dei conti 2026',
        'created_at' => now(), 'updated_at' => now()]);

    return $condominio;
}

function edtTabella(Condominio $condominio, string $nome): Tabella
{
    return Tabella::create(['condominio_id' => $condominio->id, 'nome' => $nome, 'tipo' => 'standard', 'quota' => 'millesimi',
        'numero_decimali' => 2, 'attiva' => true, 'data_inizio' => now()]);
}

/** Un edificio con le sue unità e la sua tabella di proprietà, scelta per la palazzina. @return array{palazzina: int, tabella: Tabella, unita: list<int>} */
function edtEdificio(Condominio $condominio, string $nome, array $millesimi): array
{
    $palazzina = DB::table('palazzine')->insertGetId(['condominio_id' => $condominio->id, 'name' => $nome, 'created_at' => now(), 'updated_at' => now()]);
    $tabella = edtTabella($condominio, 'Proprietà — ' . $nome);
    $unita = [];
    foreach ($millesimi as $i => $valore) {
        $unita[] = $id = DB::table('immobili')->insertGetId(['condominio_id' => $condominio->id, 'palazzina_id' => $palazzina,
            'codice_immobile' => 'U' . uniqid(), 'nome' => 'Appartamento ' . ($i + 1), 'attivo' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('quote_tabella')->insert(['tabella_id' => $tabella->id, 'immobile_id' => $id, 'valore' => $valore, 'created_at' => now(), 'updated_at' => now()]);
    }
    DB::table('palazzine')->where('id', $palazzina)->update(['tabella_proprieta_id' => $tabella->id]);

    return ['palazzina' => $palazzina, 'tabella' => $tabella, 'unita' => $unita];
}

it('la pagina propone una riga per palazzina, con la tabella di proprietà della palazzina come tabella interna di serie', function () {
    $condominio = edtCondominio();
    $a = edtEdificio($condominio, 'Edificio A', [600, 400]);
    $b = edtEdificio($condominio, 'Edificio B', [500, null]);
    $tabella = edtTabella($condominio, 'Millesimi complesso');

    $this->actingAs(edtUtente())->get(route('admin.gestionale.tabelle.edifici.index', [$condominio->id, $tabella->id]))
        ->assertOk()
        ->assertInertia(fn ($pagina) => $pagina->component('gestionale/tabelle/edifici/EdificiList')
            ->where('tabella.formazione', 'a_mano')
            ->where('edifici.0.edificio', 'Edificio A')->where('edifici.0.tabella_interna_id', $a['tabella']->id)->where('edifici.0.unita', 2)
            ->where('edifici.1.tabella_interna_id', $b['tabella']->id)
            // Le tabelle interne possibili, con lo stato: la B ha un millesimo non compilato. La tabella stessa non c'è.
            ->where('interne', fn ($interne) => collect($interne)->pluck('id')->sort()->values()->all() === [$a['tabella']->id, $b['tabella']->id]
                && collect($interne)->firstWhere('id', $b['tabella']->id)['vuoti'] === 1
                && collect($interne)->firstWhere('id', $a['tabella']->id)['totale'] === '1000'
                && collect($interne)->every(fn ($t) => $t['provvisoria'] === false)));
});

it('salvare gli edifici scrive le righe e segna la tabella in due passaggi, e lascia fuori le unità dell\'edificio non pronto', function () {
    $condominio = edtCondominio();
    $a = edtEdificio($condominio, 'Edificio A', [600, 400]);
    $b = edtEdificio($condominio, 'Edificio B', [500, 500]);
    $c = edtEdificio($condominio, 'Edificio C', [1000]);
    $tabella = edtTabella($condominio, 'Millesimi complesso');

    $this->actingAs(edtUtente())
        ->put(route('admin.gestionale.tabelle.edifici.update', [$condominio->id, $tabella->id]), ['edifici' => [
            ['palazzina_id' => $a['palazzina'], 'valore' => '86', 'tabella_interna_id' => $a['tabella']->id],
            ['palazzina_id' => $b['palazzina'], 'valore' => '108,5', 'tabella_interna_id' => null],
            // Un edificio che non c'entra: niente valore, niente tabella, nessuna riga.
            ['palazzina_id' => $c['palazzina'], 'valore' => null, 'tabella_interna_id' => null],
        ]])
        ->assertSessionHasErrors('edifici.1.valore');

    $this->actingAs(edtUtente())
        ->put(route('admin.gestionale.tabelle.edifici.update', [$condominio->id, $tabella->id]), ['edifici' => [
            ['palazzina_id' => $a['palazzina'], 'valore' => '86', 'tabella_interna_id' => $a['tabella']->id],
            ['palazzina_id' => $b['palazzina'], 'valore' => '108.5', 'tabella_interna_id' => null],
            ['palazzina_id' => $c['palazzina'], 'valore' => null, 'tabella_interna_id' => null],
        ]])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.gestionale.tabelle.edifici.index', [$condominio->id, $tabella->id]))
        ->assertSessionHas('message', fn ($m) => ($m['message'] ?? null) === 'Edifici salvati: i millesimi delle unità sono stati ricalcolati.');

    expect($tabella->refresh()->inDuePassaggi())->toBeTrue()
        ->and(DB::table('tabelle_primo_passaggio')->where('tabella_id', $tabella->id)->orderBy('palazzina_id')->get(['palazzina_id', 'tabella_interna_id', 'valore'])
            ->map(fn ($r) => [(int) $r->palazzina_id, $r->tabella_interna_id === null ? null : (int) $r->tabella_interna_id, (float) $r->valore])->all())
        ->toBe([[$a['palazzina'], $a['tabella']->id, 86.0], [$b['palazzina'], null, 108.5]])
        ->and(DB::table('quote_tabella')->where('tabella_id', $tabella->id)->whereIn('immobile_id', $b['unita'])->count())->toBe(0)
        // L'edificio B non ha la tabella interna: la pagina lo dice.
        ->and(\App\Services\Tabelle\TabellaInDuePassaggi::incompleti($tabella))
        ->toBe([['palazzina_id' => $b['palazzina'], 'edificio' => 'Edificio B', 'motivo' => 'non ha una tabella interna']]);
});

it('la tabella interna è una tabella a mano di questo condominio, non la tabella stessa né una in due passaggi', function () {
    $condominio = edtCondominio();
    $altro = edtCondominio();
    $a = edtEdificio($condominio, 'Edificio A', [600, 400]);
    $fuori = edtTabella($altro, 'Di un altro condominio');
    $tabella = edtTabella($condominio, 'Millesimi complesso');
    $dueDue = edtTabella($condominio, 'Già in due passaggi');
    $dueDue->forceFill(['formazione' => Tabella::DUE_PASSAGGI])->save();
    $salva = fn (int $interna) => $this->actingAs(edtUtente())->put(route('admin.gestionale.tabelle.edifici.update', [$condominio->id, $tabella->id]),
        ['edifici' => [['palazzina_id' => $a['palazzina'], 'valore' => '86', 'tabella_interna_id' => $interna]]]);

    $salva($tabella->id)->assertSessionHasErrors('edifici.0.tabella_interna_id');
    $salva($fuori->id)->assertSessionHasErrors('edifici.0.tabella_interna_id');
    $salva($dueDue->id)->assertSessionHasErrors('edifici.0.tabella_interna_id');

    expect($tabella->refresh()->inDuePassaggi())->toBeFalse()
        ->and(DB::table('tabelle_primo_passaggio')->where('tabella_id', $tabella->id)->count())->toBe(0);
});

it('una tabella che fa da tabella interna a un\'altra non diventa a sua volta in due passaggi', function () {
    $condominio = edtCondominio();
    $a = edtEdificio($condominio, 'Edificio A', [600, 400]);
    $complesso = edtTabella($condominio, 'Millesimi complesso');
    DB::table('tabelle_primo_passaggio')->insert(['tabella_id' => $complesso->id, 'palazzina_id' => $a['palazzina'],
        'tabella_interna_id' => $a['tabella']->id, 'valore' => 86, 'created_at' => now(), 'updated_at' => now()]);
    $complesso->forceFill(['formazione' => Tabella::DUE_PASSAGGI])->save();

    $this->actingAs(edtUtente())
        ->put(route('admin.gestionale.tabelle.edifici.update', [$condominio->id, $a['tabella']->id]),
            ['edifici' => [['palazzina_id' => $a['palazzina'], 'valore' => '1000', 'tabella_interna_id' => null]]])
        ->assertSessionHasErrors('edifici');

    expect($a['tabella']->refresh()->inDuePassaggi())->toBeFalse();
});

it('«Torna a mano» toglie le righe degli edifici e lascia i millesimi delle unità come sono', function () {
    $condominio = edtCondominio();
    $a = edtEdificio($condominio, 'Edificio A', [600, 400]);
    $tabella = edtTabella($condominio, 'Millesimi complesso');
    DB::table('tabelle_primo_passaggio')->insert(['tabella_id' => $tabella->id, 'palazzina_id' => $a['palazzina'],
        'tabella_interna_id' => $a['tabella']->id, 'valore' => 86, 'created_at' => now(), 'updated_at' => now()]);
    $tabella->forceFill(['formazione' => Tabella::DUE_PASSAGGI])->save();
    DB::table('quote_tabella')->insert(['tabella_id' => $tabella->id, 'immobile_id' => $a['unita'][0], 'valore' => 51.6, 'created_at' => now(), 'updated_at' => now()]);

    $this->actingAs(edtUtente())->delete(route('admin.gestionale.tabelle.edifici.destroy', [$condominio->id, $tabella->id]))
        ->assertRedirect(route('admin.gestionale.tabelle.quote.index', [$condominio->id, $tabella->id]));

    expect($tabella->refresh()->inDuePassaggi())->toBeFalse()
        ->and(DB::table('tabelle_primo_passaggio')->where('tabella_id', $tabella->id)->count())->toBe(0)
        ->and((float) DB::table('quote_tabella')->where('tabella_id', $tabella->id)->value('valore'))->toBe(51.6);
});

it('gli edifici si cambiano solo con «Modifica condomini», e solo per una tabella di questo condominio', function () {
    $condominio = edtCondominio();
    $altro = edtCondominio();
    $a = edtEdificio($condominio, 'Edificio A', [600, 400]);
    $tabella = edtTabella($condominio, 'Millesimi complesso');
    $dellAltro = edtTabella($altro, 'Millesimi altrui');
    $righe = ['edifici' => [['palazzina_id' => $a['palazzina'], 'valore' => '86', 'tabella_interna_id' => $a['tabella']->id]]];

    $this->actingAs(edtUtente(false))->put(route('admin.gestionale.tabelle.edifici.update', [$condominio->id, $tabella->id]), $righe)->assertForbidden();
    $this->actingAs(edtUtente(false))->delete(route('admin.gestionale.tabelle.edifici.destroy', [$condominio->id, $tabella->id]))->assertForbidden();
    $this->actingAs(edtUtente())->get(route('admin.gestionale.tabelle.edifici.index', [$condominio->id, $dellAltro->id]))->assertNotFound();

    expect($tabella->refresh()->inDuePassaggi())->toBeFalse();
});

it('il menu della tabella offre «Edifici» solo dove ci sono palazzine, o la tabella è già in due passaggi', function () {
    $conPalazzine = edtCondominio();
    edtEdificio($conPalazzine, 'Edificio A', [1000]);
    $senza = edtCondominio();
    $risorsa = fn (Tabella $t) => (new \App\Http\Resources\Gestionale\Tabelle\TabellaResource($t))->toArray(request());

    expect($risorsa(edtTabella($conPalazzine, 'Generale'))['con_edifici'])->toBeTrue()
        ->and($risorsa(edtTabella($senza, 'Generale'))['con_edifici'])->toBeFalse();
});
