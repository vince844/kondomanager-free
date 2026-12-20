<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Enums\Permission;
use App\Models\Anagrafica;
use App\Models\CategoriaDocumento;
use App\Models\Documento;
use App\Models\User;
use Spatie\Permission\Models\Permission as SpatiePermission;

/**
 * Le categorie dell'archivio nella pagina nuova (decisione 933).
 *
 * - Creare, rinominare ed eliminare seguono «Crea», «Modifica» ed «Elimina documenti archivio»: fino al 03/12/2026 le tre
 *   rotte non controllavano niente oltre al pannello.
 * - Il numero accanto alla categoria conta i documenti dell'archivio, quelli che il suo nome apre; gli allegati di fatture,
 *   persone e fornitori si contano a parte, e anche loro ne impediscono l'eliminazione.
 * - «Fatture» non si elimina mai, anche vuota: la usa il programma per gli allegati delle fatture.
 *
 * Che cosa non copre: le finestre a schermo, che si provano a video.
 */
beforeEach(function () {
    // I permessi veri, come in un'installazione: la policy li chiede per nome, e un permesso che non c'è solleva un errore.
    $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

    $this->utente = User::factory()->create();
    $this->concedi = function (array $permessi) {
        foreach ([Permission::ACCESS_ADMIN_PANEL, Permission::VIEW_ARCHIVE_DOCUMENTS, ...$permessi] as $permesso) {
            SpatiePermission::firstOrCreate(['name' => $permesso->value, 'guard_name' => 'web']);
            $this->utente->givePermissionTo($permesso->value);
        }
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    };
    $this->actingAs($this->utente);
});

it('senza «Crea documenti archivio» una categoria nuova non nasce: 403', function () {
    ($this->concedi)([]);

    $this->post(route('admin.categorie.store'), ['name' => 'Perizie', 'description' => 'Le perizie tecniche'])->assertForbidden();
    expect(CategoriaDocumento::where('name', 'Perizie')->exists())->toBeFalse();

    ($this->concedi)([Permission::CREATE_ARCHIVE_DOCUMENTS]);
    $this->post(route('admin.categorie.store'), ['name' => 'Perizie', 'description' => 'Le perizie tecniche'])->assertRedirect();
    expect(CategoriaDocumento::where('name', 'Perizie')->exists())->toBeTrue();
});

it('rinominare chiede «Modifica documenti archivio», eliminare «Elimina documenti archivio»', function () {
    $categoria = CategoriaDocumento::create(['name' => 'Perizie', 'description' => 'Le perizie tecniche']);
    ($this->concedi)([Permission::CREATE_ARCHIVE_DOCUMENTS]);

    $this->put(route('admin.categorie.update', $categoria), ['name' => 'Perizie e collaudi', 'description' => 'Le perizie tecniche'])->assertForbidden();
    $this->delete(route('admin.categorie.destroy', $categoria))->assertForbidden();
    expect($categoria->refresh()->name)->toBe('Perizie');

    ($this->concedi)([Permission::EDIT_ARCHIVE_DOCUMENTS, Permission::DELETE_ARCHIVE_DOCUMENTS]);
    $this->put(route('admin.categorie.update', $categoria), ['name' => 'Perizie e collaudi', 'description' => 'Le perizie tecniche'])->assertRedirect();
    expect($categoria->refresh()->name)->toBe('Perizie e collaudi');
    $this->delete(route('admin.categorie.destroy', $categoria))->assertRedirect();
    expect(CategoriaDocumento::find($categoria->id))->toBeNull();
});

it('il numero conta i documenti dell\'archivio; gli allegati a parte, e la finestra elenca solo quelli che il nome apre', function () {
    ($this->concedi)([]);
    $categoria = CategoriaDocumento::create(['name' => 'Perizie', 'description' => 'Le perizie tecniche']);
    $crea = fn (string $nome) => Documento::create(['name' => $nome, 'description' => 'Per la prova.', 'path' => 'documenti/' . md5($nome) . '.pdf',
        'mime_type' => 'application/pdf', 'file_size' => 1024, 'created_by' => $this->utente->id, 'is_published' => true, 'is_approved' => true]);

    $crea('Perizia del tetto')->categorie()->attach($categoria->id);
    $allegato = $crea('Perizia allegata alla persona');
    $allegato->forceFill(['documentable_type' => Anagrafica::class, 'documentable_id' => Anagrafica::factory()->create()->id])->saveQuietly();
    $allegato->categorie()->attach($categoria->id);

    $this->get(route('admin.categorie.index', ['name' => 'Perizie']))
        ->assertOk()
        ->assertInertia(fn ($pagina) => $pagina
            ->where('categorie.0.name', 'Perizie')
            ->where('categorie.0.documenti_count', 1)
            ->where('categorie.0.allegati_count', 1)
            ->where('categorie.0.del_programma', false)
            ->has('categorie.0.documenti', 1)
            ->where('categorie.0.documenti.0.name', 'Perizia del tetto')
        );
});

it('«Fatture» non si elimina, anche vuota, e la pagina lo sa', function () {
    ($this->concedi)([Permission::DELETE_ARCHIVE_DOCUMENTS]);
    $fatture = CategoriaDocumento::perFatture() ?? tap(CategoriaDocumento::create(['name' => 'Fatture', 'description' => 'Allegati delle fatture']))
        ->forceFill(['slug' => CategoriaDocumento::SLUG_FATTURE])->saveQuietly();
    $fatture->documenti()->detach();

    $this->delete(route('admin.categorie.destroy', $fatture))
        ->assertRedirect()
        ->assertSessionHas('message.message', __('documenti.category_of_the_program'));
    expect(CategoriaDocumento::find($fatture->id))->not->toBeNull();

    $this->get(route('admin.categorie.index', ['name' => $fatture->name]))
        ->assertInertia(fn ($pagina) => $pagina->where('categorie.0.del_programma', true));
});
