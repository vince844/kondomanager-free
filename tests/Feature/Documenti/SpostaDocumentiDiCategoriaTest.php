<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Spostare i documenti di categoria (decisione 1356), dalle due rotte che la pagina usa:
 *
 * - dalla finestra di una categoria che non si può eliminare (`categorie.sposta`): il documento perde quella e prende
 *   l'altra, le sue altre restano; gli allegati delle schede si spostano insieme, se richiesto;
 * - dal menu «…» della card e dalla barra della selezione (`documenti.sposta-in-blocco`, decisioni 1356 e 1357): il
 *   documento resta solo nella categoria scelta.
 */

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\CategoriaDocumento;
use App\Models\Documento;
use App\Models\Fornitore;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->withoutVite();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create(['email_verified_at' => now()]);
    $this->admin->assignRole(Role::AMMINISTRATORE->value);
    $this->bilanci = CategoriaDocumento::create(['name' => 'Bilanci', 'description' => 'Conti']);
    $this->verbali = CategoriaDocumento::create(['name' => 'Verbali', 'description' => 'Assemblee']);
    $this->contratti = CategoriaDocumento::create(['name' => 'Contratti', 'description' => 'Contratti']);

    $crea = fn (string $nome, array $categorie) => tap(Documento::create(['name' => $nome, 'description' => $nome, 'path' => 'documenti/' . md5($nome) . '.pdf',
        'mime_type' => 'application/pdf', 'file_size' => 20, 'created_by' => $this->admin->id, 'is_published' => true, 'is_approved' => true]),
        fn (Documento $d) => $d->categorie()->attach($categorie));
    $this->rendiconto = $crea('Rendiconto 2025', [$this->bilanci->id]);
    $this->verbale = $crea('Verbale che approva il bilancio', [$this->bilanci->id, $this->verbali->id]);

    $fornitore = Fornitore::create(['ragione_sociale' => 'Idraulica Rossi', 'partita_iva' => '01234567890']);
    $this->allegato = $crea('Preventivo del fornitore', [$this->bilanci->id]);
    $this->allegato->forceFill(['documentable_type' => $fornitore->getMorphClass(), 'documentable_id' => $fornitore->id])->save();
});

function sdcMessaggio($risposta): array
{
    return $risposta->getSession()->get('message');
}

function sdcCategorie(Documento $d): array
{
    return $d->fresh()->categorie->pluck('name')->sort()->values()->all();
}

it('dalla finestra, uno per volta e ognuno dove serve: perde questa, prende l\'altra, le sue altre restano', function () {
    $risposta = $this->actingAs($this->admin)->post(route('admin.categorie.sposta', $this->bilanci), ['a' => $this->contratti->id, 'ids' => [$this->rendiconto->id]]);
    expect(sdcMessaggio($risposta))->toBe(['type' => 'success', 'message' => '1 documento spostato in «Contratti».'])
        ->and(sdcCategorie($this->rendiconto))->toBe(['Contratti']);

    // Il verbale ha già «Verbali»: perde solo «Bilanci», senza doppioni.
    $this->actingAs($this->admin)->post(route('admin.categorie.sposta', $this->bilanci), ['a' => $this->verbali->id, 'ids' => [$this->verbale->id]]);
    expect(sdcCategorie($this->verbale))->toBe(['Verbali'])
        ->and($this->verbale->fresh()->categorie()->count())->toBe(1)
        ->and($this->bilanci->documenti()->whereNull('documenti.documentable_type')->count())->toBe(0);
});

it('dalla finestra, tutti insieme e con gli allegati delle schede: la categoria resta vuota e si elimina', function () {
    $risposta = $this->actingAs($this->admin)->post(route('admin.categorie.sposta', $this->bilanci), [
        'a' => $this->contratti->id, 'ids' => [$this->rendiconto->id, $this->verbale->id], 'allegati' => true,
    ]);

    expect(sdcMessaggio($risposta)['message'])->toBe('2 documenti spostati in «Contratti». 1 allegato spostato in «Contratti».')
        ->and(sdcCategorie($this->verbale))->toBe(['Contratti', 'Verbali'])
        ->and(sdcCategorie($this->allegato))->toBe(['Contratti'])
        ->and($this->bilanci->documenti()->count())->toBe(0);

    $this->actingAs($this->admin)->delete(route('admin.categorie.destroy', $this->bilanci));
    expect(CategoriaDocumento::find($this->bilanci->id))->toBeNull();
});

it('dalla finestra, gli allegati non si toccano se non richiesto, e un documento dell\'archivio non passa come allegato', function () {
    $risposta = $this->actingAs($this->admin)->post(route('admin.categorie.sposta', $this->bilanci), ['a' => $this->contratti->id, 'ids' => [$this->allegato->id]]);

    expect(sdcMessaggio($risposta))->toBe(['type' => 'error', 'message' => 'Nessun documento cambiato. Per 1 no: non hai il permesso.'])
        ->and(sdcCategorie($this->allegato))->toBe(['Bilanci']);
});

it('dalla finestra, un documento che non la usa più si conta, e la stessa categoria non si sceglie', function () {
    $this->rendiconto->categorie()->sync([$this->verbali->id]);
    $risposta = $this->actingAs($this->admin)->post(route('admin.categorie.sposta', $this->bilanci), ['a' => $this->contratti->id, 'ids' => [$this->rendiconto->id]]);
    expect(sdcMessaggio($risposta)['message'])->toBe('1 non la usava già più.')
        ->and(sdcCategorie($this->rendiconto))->toBe(['Verbali']);

    $this->actingAs($this->admin)->from(route('admin.categorie.index'))
        ->post(route('admin.categorie.sposta', $this->bilanci), ['a' => $this->bilanci->id, 'ids' => [$this->verbale->id]])
        ->assertSessionHasErrors(['a' => 'Scegli una categoria diversa da quella da cui sposti.']);
    expect(sdcCategorie($this->verbale))->toBe(['Bilanci', 'Verbali']);
});

it('dal menu della card: resta solo nella categoria scelta, e chi è già solo lì si conta', function () {
    $risposta = $this->actingAs($this->admin)->post(route('admin.documenti.sposta-in-blocco'), ['ids' => [$this->verbale->id], 'categoria_id' => $this->contratti->id]);
    expect(sdcMessaggio($risposta))->toBe(['type' => 'success', 'message' => '1 documento spostato in «Contratti».'])
        ->and(sdcCategorie($this->verbale))->toBe(['Contratti']);

    $risposta = $this->actingAs($this->admin)->post(route('admin.documenti.sposta-in-blocco'), ['ids' => [$this->verbale->id], 'categoria_id' => $this->contratti->id]);
    expect(sdcMessaggio($risposta)['message'])->toBe('1 era già solo lì.');

    // L'allegato di un fornitore non è dell'archivio: dal menu della card non si sposta.
    $this->actingAs($this->admin)->post(route('admin.documenti.sposta-in-blocco'), ['ids' => [$this->allegato->id], 'categoria_id' => $this->contratti->id]);
    expect(sdcCategorie($this->allegato))->toBe(['Bilanci']);
});

it('dalla barra della selezione: più documenti insieme, chi è già solo lì si conta a parte', function () {
    $this->actingAs($this->admin)->post(route('admin.documenti.sposta-in-blocco'), ['ids' => [$this->rendiconto->id], 'categoria_id' => $this->verbali->id]);

    $risposta = $this->actingAs($this->admin)->post(route('admin.documenti.sposta-in-blocco'), [
        'ids' => [$this->rendiconto->id, $this->verbale->id],
        'categoria_id' => $this->verbali->id,
    ]);

    expect(sdcMessaggio($risposta)['message'])->toBe('1 documento spostato in «Verbali». 1 era già solo lì.')
        ->and(sdcCategorie($this->rendiconto))->toBe(['Verbali'])
        ->and(sdcCategorie($this->verbale))->toBe(['Verbali']);
});

it('senza il permesso di modificare i documenti niente si sposta', function () {
    $lettore = User::factory()->create(['email_verified_at' => now()]);
    $lettore->givePermissionTo([Permission::ACCESS_ADMIN_PANEL->value, Permission::VIEW_ARCHIVE_DOCUMENTS->value]);

    $this->actingAs($lettore->fresh())->post(route('admin.categorie.sposta', $this->bilanci), ['a' => $this->contratti->id, 'ids' => [$this->rendiconto->id]])
        ->assertForbidden();
    $risposta = $this->actingAs($lettore->fresh())->post(route('admin.documenti.sposta-in-blocco'), ['ids' => [$this->rendiconto->id], 'categoria_id' => $this->contratti->id]);

    expect(sdcMessaggio($risposta)['type'])->toBe('error')
        ->and(sdcCategorie($this->rendiconto))->toBe(['Bilanci']);
});

it('l\'elenco delle categorie manda anche tutte le categorie, per i menu «Sposta in», non solo quelle filtrate', function () {
    CategoriaDocumento::create(['name' => 'Perizie del tetto', 'description' => 'Perizie']);
    $this->actingAs($this->admin)->get(route('admin.categorie.index', ['name' => 'Perizie del tetto']))
        ->assertInertia(fn ($pagina) => $pagina
            ->has('categorie', 1)
            ->has('tutte_le_categorie', CategoriaDocumento::count())
            ->where('tutte_le_categorie', fn ($tutte) => collect($tutte)->pluck('id')->intersect([$this->bilanci->id, $this->contratti->id, $this->verbali->id])->count() === 3
                && collect($tutte)->pluck('name')->all() === collect($tutte)->pluck('name')->sort()->values()->all()));
});
