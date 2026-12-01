<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/*
 * L'iscrizione alla newsletter dal programma passa dal sito del programma (kondomanager.com), che tiene la chiave del
 * servizio di posta: l'installazione manda solo l'indirizzo di chi preme «Iscriviti».
 */

use App\Enums\Role;
use App\Models\User;
use Illuminate\Http\Client\Request as RichiestaHttp;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role as RuoloSpatie;

beforeEach(function () {
    $ruolo = RuoloSpatie::firstOrCreate(['name' => Role::AMMINISTRATORE->value, 'guard_name' => 'web']);
    $this->amministratore = User::factory()->create(['email' => 'studio@example.test', 'email_verified_at' => now()]);
    $this->amministratore->assignRole($ruolo);
});

it('manda al sito del programma il solo indirizzo di chi si iscrive', function () {
    Http::fake(['kondomanager.com/*' => Http::response(['success' => true], 200)]);

    $this->actingAs($this->amministratore)->from('/admin/dashboard')
        ->post(route('admin.newsletter.subscribe'))
        ->assertRedirect('/admin/dashboard')
        ->assertSessionHas('success');

    Http::assertSentCount(1);
    Http::assertSent(fn (RichiestaHttp $r) => $r->url() === 'https://kondomanager.com/api/newsletter.php'
        && $r->method() === 'POST'
        && $r->data() === ['email' => 'studio@example.test']);
});

it('se il sito risponde con un errore lo dice e non dà l\'iscrizione per fatta', function () {
    Http::fake(['kondomanager.com/*' => Http::response(['success' => false], 502)]);

    $this->actingAs($this->amministratore)->from('/admin/dashboard')
        ->post(route('admin.newsletter.subscribe'))
        ->assertRedirect('/admin/dashboard')
        ->assertSessionHasErrors(['newsletter'])
        ->assertSessionMissing('success');
});

it('nel programma non resta l\'indirizzo di prima', function () {
    $sorgenti = (string) file_get_contents(app_path('Http/Controllers/Newsletter/NewsletterController.php'));

    expect($sorgenti)->not->toContain('karibusana');
});
