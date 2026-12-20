<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Enums\Permission as PermissionEnum;
use App\Models\Comunicazione;
use App\Models\Condominio;
use App\Models\User;
use Spatie\Permission\Models\Permission;

beforeEach(function () {
    foreach ([
        PermissionEnum::ACCESS_ADMIN_PANEL->value,
        PermissionEnum::VIEW_COMUNICAZIONI->value,
        PermissionEnum::CREATE_COMUNICAZIONI->value,
        PermissionEnum::PUBLISH_COMUNICAZIONI->value,
    ] as $permesso) {
        Permission::findOrCreate($permesso, 'web');
    }

    $this->admin = User::factory()->create(['email_verified_at' => now()]);
    $this->admin->givePermissionTo([
        PermissionEnum::ACCESS_ADMIN_PANEL->value,
        PermissionEnum::VIEW_COMUNICAZIONI->value,
        PermissionEnum::CREATE_COMUNICAZIONI->value,
        PermissionEnum::PUBLISH_COMUNICAZIONI->value,
    ]);
    $this->condominio = Condominio::factory()->create();
});

it('sanifica il testo formattato della comunicazione in creazione rimuovendo script e attributi pericolosi', function () {
    $htmlSporco = '<h2 style="color:red">Avviso idrico</h2><p onclick="alert(1)"><strong>Giovedì</strong> sospensione.</p><script>alert("xss")</script><ul><li>Chiudere i rubinetti</li></ul>';

    $this->actingAs($this->admin)
        ->post(route('admin.comunicazioni.store'), [
            'subject' => 'Sospensione acqua',
            'description' => $htmlSporco,
            'priority' => 'urgente',
            'condomini_ids' => [$this->condominio->id],
            'can_comment' => false,
            'is_featured' => false,
            'is_published' => true,
            'chiedi_presa_visione' => true,
        ])
        ->assertSessionHasNoErrors();

    $comunicazione = Comunicazione::query()->latest('id')->firstOrFail();

    expect($comunicazione->description)
        ->toContain('<h2>Avviso idrico</h2>')
        ->toContain('<strong>Giovedì</strong>')
        ->toContain('<ul><li>Chiudere i rubinetti</li></ul>')
        ->not->toContain('<script')
        ->not->toContain('onclick')
        ->not->toContain('style=');
});

it('rifiuta una descrizione composta solo da HTML vuoto dell\'editor', function () {
    $this->actingAs($this->admin)
        ->post(route('admin.comunicazioni.store'), [
            'subject' => 'Avviso senza testo',
            'description' => '<p><br></p>',
            'priority' => 'media',
            'condomini_ids' => [$this->condominio->id],
            'can_comment' => false,
            'is_featured' => false,
            'is_published' => true,
        ])
        ->assertSessionHasErrors(['description']);
});

it('mostra un messaggio breve su un rigo quando manca il condominio', function () {
    $this->actingAs($this->admin)
        ->post(route('admin.comunicazioni.store'), [
            'subject' => 'Avviso senza palazzo',
            'description' => 'Testo valido.',
            'priority' => 'media',
            'condomini_ids' => [],
            'can_comment' => false,
            'is_featured' => false,
            'is_published' => true,
        ])
        ->assertSessionHasErrors([
            'condomini_ids' => 'Seleziona almeno un condominio.',
        ]);
});
