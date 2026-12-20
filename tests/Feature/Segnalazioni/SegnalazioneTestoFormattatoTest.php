<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Models\Condominio;
use App\Models\Segnalazione;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();

    $this->admin = User::factory()->create();
    $this->admin->assignRole('amministratore');
    $this->condominio = Condominio::factory()->create();
});

test('la creazione sanifica la descrizione dell\'editor mantenendo solo i formati consentiti', function () {
    $htmlSporco = '<h2 onclick="alert(1)">Esito sopralluogo</h2>'
        . '<p style="color:red">Macchia <strong>umida</strong> e <em>gocciolio</em> <u>continuo</u>.</p>'
        . '<ul><li>Box 14</li><li>Box 15</li></ul>'
        . '<script>alert("xss")</script><a href="javascript:void(0)">Link</a>';

    $this->actingAs($this->admin)
        ->post(route('admin.segnalazioni.store'), [
            'subject' => 'Infiltrazione box interrati',
            'description' => $htmlSporco,
            'priority' => 'alta',
            'stato' => 'aperta',
            'condominio_id' => $this->condominio->id,
            'can_comment' => true,
            'is_featured' => false,
            'is_published' => true,
        ])
        ->assertRedirect(route('admin.segnalazioni.index'));

    $creata = Segnalazione::query()->latest('id')->firstOrFail();

    expect($creata->description)
        ->toContain('<h2>Esito sopralluogo</h2>')
        ->toContain('<p>Macchia <strong>umida</strong> e <em>gocciolio</em> <u>continuo</u>.</p>')
        ->toContain('<ul><li>Box 14</li><li>Box 15</li></ul>')
        ->not->toContain('<script')
        ->not->toContain('onclick')
        ->not->toContain('style=')
        ->not->toContain('<a ');
});

test('una descrizione vuota dell\'editor (<p></p>) viene rifiutata e condominio mancante mostra errore breve', function () {
    $this->actingAs($this->admin)
        ->post(route('admin.segnalazioni.store'), [
            'subject' => 'Segnalazione incompleta',
            'description' => '<p>   </p>',
            'priority' => 'media',
            'stato' => 'aperta',
            'can_comment' => true,
            'is_featured' => false,
            'is_published' => true,
        ])
        ->assertSessionHasErrors([
            'description',
            'condominio_id' => 'Seleziona un condominio.',
        ]);
});

test('una descrizione in testo semplice resta intatta senza alterazioni', function () {
    $testo = "Prima riga semplice.\n\nSeconda riga semplice.";

    $this->actingAs($this->admin)
        ->post(route('admin.segnalazioni.store'), [
            'subject' => 'Testo semplice',
            'description' => $testo,
            'priority' => 'bassa',
            'stato' => 'aperta',
            'condominio_id' => $this->condominio->id,
            'can_comment' => true,
            'is_featured' => false,
            'is_published' => true,
        ])
        ->assertRedirect(route('admin.segnalazioni.index'));

    expect(Segnalazione::query()->latest('id')->firstOrFail()->description)->toBe($testo);
});
