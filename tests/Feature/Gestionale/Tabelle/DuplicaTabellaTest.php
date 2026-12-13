<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Enums\Permission as PermissionEnum;
use App\Enums\Role;
use App\Models\Condominio;
use App\Models\RegistroModifica;
use App\Models\Tabella;
use App\Models\User;
use App\Services\Gestionale\Tabelle\DuplicaTabella;
use App\Services\RegistroModifiche\ContestoDelRegistro;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role as RuoloSpatie;

/**
 * Coda 1015 (decisione 1266): «Duplica» una tabella millesimale. Il caso: «Riscaldamento», 24 unità, 1.000 millesimi; tre unità con i coefficienti diversi.
 * La copia ha le stesse 24 righe con valori e coefficienti, le date vuote, nessuna voce di spesa; la tabella di partenza resta com'era, riga per riga.
 */

beforeEach(function () {
    ContestoDelRegistro::azzera();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->andrea = User::factory()->create(['name' => 'Andrea Costa']);
    $this->andrea->assignRole(Role::AMMINISTRATORE->value);
    $this->c = Condominio::factory()->create(['nome' => 'Via Roma 12']);
    $this->altro = Condominio::factory()->create(['nome' => 'Via Verdi 3']);

    DB::table('esercizi')->insert(['condominio_id' => $this->c->id, 'nome' => 'Esercizio 2026', 'stato' => 'aperto',
        'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31', 'created_at' => now(), 'updated_at' => now()]);
    $palazzina = DB::table('palazzine')->insertGetId(['condominio_id' => $this->c->id, 'name' => 'Palazzina A', 'created_at' => now(), 'updated_at' => now()]);

    $this->origine = Tabella::query()->create(['condominio_id' => $this->c->id, 'palazzina_id' => $palazzina, 'nome' => 'Riscaldamento', 'tipo' => 'riscaldamento',
        'quota' => 'millesimi', 'numero_decimali' => 3, 'descrizione' => 'Caldaia centralizzata', 'note' => 'Approvata in assemblea il 12/03/2024',
        'regole_calcolo' => ['arrotonda' => true], 'attiva' => true, 'data_inizio' => '2024-01-01', 'data_fine' => '2030-12-31', 'di_un_gruppo' => true]);

    // 24 unità da 41,667 (il resto sull'ultima, per fare 1.000), con coefficienti su tre.
    $this->unita = [];
    for ($i = 1; $i <= 24; $i++) {
        $id = DB::table('immobili')->insertGetId(['condominio_id' => $this->c->id, 'codice_immobile' => 'U' . $i, 'nome' => 'Appartamento ' . $i,
            'interno' => (string) $i, 'attivo' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->unita[$i] = $id;
        DB::table('quote_tabella')->insert(['tabella_id' => $this->origine->id, 'immobile_id' => $id, 'valore' => $i === 24 ? 41.659 : 41.667,
            'coefficienti' => in_array($i, [3, 11, 20], true) ? json_encode(['piano' => $i === 3 ? 0.8 : 1.2]) : null, 'escluso' => $i === 11,
            'created_by' => $this->andrea->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    // Una voce di spesa che usa la tabella di partenza.
    $gestione = DB::table('gestioni')->insertGetId(['condominio_id' => $this->c->id, 'nome' => 'Gestione Ordinaria', 'tipo' => 'ordinaria',
        'attiva' => true, 'created_at' => now(), 'updated_at' => now()]);
    $piano = DB::table('piani_conti')->insertGetId(['condominio_id' => $this->c->id, 'gestione_id' => $gestione, 'nome' => 'Piano dei conti 2026',
        'created_at' => now(), 'updated_at' => now()]);
    $voce = DB::table('conti')->insertGetId(['piano_conto_id' => $piano, 'nome' => 'Gasolio', 'tipo' => 'spesa', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('conto_tabella_millesimale')->insert(['conto_id' => $voce, 'tabella_id' => $this->origine->id, 'coefficiente' => 100, 'created_at' => now(), 'updated_at' => now()]);
});

/** Le righe di una tabella, per unità, con tutto ciò che si copia. */
function quoteDellaTabella(int $tabella): array
{
    return DB::table('quote_tabella')->where('tabella_id', $tabella)->orderBy('immobile_id')
        ->get(['immobile_id', 'valore', 'coefficienti', 'escluso'])->map(fn ($q) => (array) $q)->all();
}

function duplica($test, Tabella $tabella, string $nome, ?User $chi = null, ?Condominio $condominio = null)
{
    return $test->actingAs($chi ?? $test->andrea)->post(route('admin.gestionale.tabelle.duplica', [($condominio ?? $test->c)->id, $tabella->id]), ['nome' => $nome]);
}

it('la copia ha le stesse 24 unità con valori e coefficienti, le date vuote e nessuna voce; la tabella di partenza resta com\'era', function () {
    $originePrima = DB::table('tabelle')->where('id', $this->origine->id)->first();
    $quotePrima = quoteDellaTabella($this->origine->id);
    expect($quotePrima)->toHaveCount(24);

    $risposta = duplica($this, $this->origine, 'Riscaldamento (copia)');

    $copia = Tabella::query()->where('nome', 'Riscaldamento (copia)')->firstOrFail();
    $risposta->assertRedirect(route('admin.gestionale.tabelle.quote.index', [$this->c->id, $copia->id]));

    expect($copia->id)->not->toBe($this->origine->id)
        ->and($copia->condominio_id)->toBe($this->c->id)
        ->and($copia->tipo)->toBe('riscaldamento')
        ->and($copia->quota)->toBe('millesimi')
        ->and($copia->numero_decimali)->toBe(3)
        ->and($copia->palazzina_id)->toBe($this->origine->palazzina_id)
        ->and($copia->descrizione)->toBe('Caldaia centralizzata')
        ->and($copia->regole_calcolo)->toBe(['arrotonda' => true])
        ->and($copia->attiva)->toBeTrue()
        // Le date restano vuote; le note e il segno «di un gruppo» sono della tabella di partenza.
        ->and($copia->data_inizio)->toBeNull()
        ->and($copia->data_fine)->toBeNull()
        ->and($copia->note)->toBeNull()
        ->and($copia->di_un_gruppo)->toBeFalse()
        ->and($copia->created_by)->toBe($this->andrea->id);

    $quoteCopia = quoteDellaTabella($copia->id);
    expect($quoteCopia)->toHaveCount(24)->and($quoteCopia)->toBe($quotePrima);
    expect(collect($quoteCopia)->firstWhere('immobile_id', $this->unita[3])['coefficienti'])->toBe('{"piano":0.8}')
        ->and(collect($quoteCopia)->firstWhere('immobile_id', $this->unita[11])['escluso'])->toBe(1);

    // Nessuna voce di spesa usa la copia; quella della tabella di partenza è ancora lì.
    expect(DB::table('conto_tabella_millesimale')->where('tabella_id', $copia->id)->count())->toBe(0)
        ->and(DB::table('conto_tabella_millesimale')->where('tabella_id', $this->origine->id)->count())->toBe(1);

    // La tabella di partenza è identica a prima, riga per riga.
    expect(DB::table('tabelle')->where('id', $this->origine->id)->first())->toEqual($originePrima)
        ->and(quoteDellaTabella($this->origine->id))->toBe($quotePrima);
});

it('la copia è indipendente: cambiare una sua unità non tocca la tabella di partenza', function () {
    duplica($this, $this->origine, 'Riscaldamento (copia)');
    $copia = Tabella::query()->where('nome', 'Riscaldamento (copia)')->firstOrFail();
    DB::table('quote_tabella')->where('tabella_id', $copia->id)->where('immobile_id', $this->unita[5])->update(['valore' => 50]);

    expect((float) DB::table('quote_tabella')->where('tabella_id', $this->origine->id)->where('immobile_id', $this->unita[5])->value('valore'))->toBe(41.667);
});

it('il nome proposto è «(copia)», e «(copia 2)» se esiste già un nome uguale nel condominio', function () {
    expect(DuplicaTabella::nomeProposto($this->c, 'Riscaldamento'))->toBe('Riscaldamento (copia)');

    duplica($this, $this->origine, 'Riscaldamento (copia)');
    expect(DuplicaTabella::nomeProposto($this->c, 'Riscaldamento'))->toBe('Riscaldamento (copia 2)');

    // Un nome uguale in un altro condominio non conta.
    Tabella::query()->create(['condominio_id' => $this->altro->id, 'nome' => 'Ascensore (copia)', 'tipo' => 'standard', 'quota' => 'millesimi', 'numero_decimali' => 2]);
    expect(DuplicaTabella::nomeProposto($this->c, 'Ascensore'))->toBe('Ascensore (copia)');

    // L'elenco lo porta a ogni riga, come la finestra lo mostra.
    $this->actingAs($this->andrea)->get(route('admin.gestionale.tabelle.index', $this->c->id))->assertInertia(fn ($pagina) => $pagina
        ->where('tabelle.0.nome_copia', 'Riscaldamento (copia 2)'));
});

it('scrive una riga sola nel registro delle modifiche, con il riepilogo e le 24 unità', function () {
    $prima = RegistroModifica::query()->max('id') ?? 0;

    duplica($this, $this->origine, 'Riscaldamento (copia)')->assertSessionHasNoErrors();

    $copia = Tabella::query()->where('nome', 'Riscaldamento (copia)')->firstOrFail();
    $righe = RegistroModifica::query()->where('id', '>', $prima)->where('autore_tipo', 'persona')->get();
    expect($righe)->toHaveCount(1)
        ->and($righe[0]->area)->toBe('millesimi')
        ->and($righe[0]->oggetto_tipo)->toBe('tabella')
        ->and((int) $righe[0]->oggetto_id)->toBe($copia->id)
        ->and($righe[0]->oggetto_nome)->toBe('Tabella «Riscaldamento (copia)»')
        ->and($righe[0]->riepilogo)->toBe('Tabella «Riscaldamento (copia)» duplicata da «Riscaldamento»: 24 unità')
        ->and($righe[0]->condomini())->toBe([$this->c->id => 'Via Roma 12'])
        ->and(ContestoDelRegistro::scrittureFuoriGesto())->toBe([]);
});

it('una tabella di un altro condominio non si duplica', function () {
    $estranea = Tabella::query()->create(['condominio_id' => $this->altro->id, 'nome' => 'Scale', 'tipo' => 'scale', 'quota' => 'millesimi', 'numero_decimali' => 2]);
    $prima = Tabella::query()->count();

    duplica($this, $estranea, 'Scale (copia)')->assertNotFound();

    expect(Tabella::query()->count())->toBe($prima);
});

it('senza «Modifica condomini» la risposta è 403 e non nasce niente', function () {
    $ruolo = RuoloSpatie::create(['name' => 'Segreteria', 'guard_name' => 'web']);
    $ruolo->givePermissionTo(PermissionEnum::ACCESS_ADMIN_PANEL->value);
    $segreteria = User::factory()->create(['email_verified_at' => now()]);
    $segreteria->assignRole($ruolo);
    $prima = Tabella::query()->count();

    duplica($this, $this->origine, 'Riscaldamento (copia)', $segreteria)->assertForbidden();

    expect(Tabella::query()->count())->toBe($prima);
});

it('il nome della copia è obbligatorio', function () {
    $prima = Tabella::query()->count();

    duplica($this, $this->origine, '   ')->assertSessionHasErrors('nome');

    expect(Tabella::query()->count())->toBe($prima);
});

it('le colonne di «tabelle» e di «quote_tabella» stanno tutte in una delle due liste: se una pull request ne porta una nuova, chi la accoglie decide', function () {
    $messaggio = fn (string $tabella, array $nuove) => 'La tabella «' . $tabella . '» ha colonne che la duplicazione non conosce: ' . implode(', ', $nuove)
        . '. Decidi per ciascuna se «Duplica tabella» (Coda 1015) la copia o no, e scrivila in app/Services/Gestionale/Tabelle/DuplicaTabella.php, '
        . 'in TABELLE_COPIATE / QUOTE_COPIATE se la copia, o in TABELLE_ESCLUSE / QUOTE_ESCLUSE con la ragione se no. '
        . '(Per `tabelle.provvisoria` e per la tabella interna di un edificio: una copia di una tabella provvisoria è provvisoria? una copia dell\'interna di un edificio è anch\'essa interna?)';

    $conosciute = [
        'tabelle' => [DuplicaTabella::TABELLE_COPIATE, array_keys(DuplicaTabella::TABELLE_ESCLUSE)],
        'quote_tabella' => [DuplicaTabella::QUOTE_COPIATE, array_keys(DuplicaTabella::QUOTE_ESCLUSE)],
    ];
    foreach ($conosciute as $tabella => [$copiate, $escluse]) {
        $vere = Schema::getColumnListing($tabella);
        $nuove = array_values(array_diff($vere, $copiate, $escluse));
        expect($nuove)->toBe([], $messaggio($tabella, $nuove));

        // L'altro verso: una colonna delle liste che nel database non c'è più è una lista che invecchia.
        $sparite = array_values(array_diff([...$copiate, ...$escluse], $vere));
        expect($sparite)->toBe([], 'Le liste di DuplicaTabella nominano colonne di «' . $tabella . '» che non ci sono più: ' . implode(', ', $sparite));

        // Una colonna non sta in tutte e due le liste.
        expect(array_values(array_intersect($copiate, $escluse)))->toBe([]);
    }
});
