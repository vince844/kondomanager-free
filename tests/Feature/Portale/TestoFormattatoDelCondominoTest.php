<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # Il testo del condòmino passa dalla stessa pulizia dello studio (1.13.0-beta.5, tappa 4)
 *
 * La descrizione di una comunicazione o di una segnalazione la legge anche l'editor dello studio, che la mostra come
 * HTML. Le tre richieste del portale (creazione e modifica della comunicazione, creazione e modifica della
 * segnalazione) la puliscono con `TestoFormattato::sanifica`, come quelle dello studio. Il testo semplice resta com'è,
 * anche con un «<» che non è un tag. La modifica dello studio pulisce come la creazione.
 *
 * I commenti restano testo semplice, puliti con `strip_tags` su tutte le strade (scelta delegata 1 della tappa 4).
 */

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\Anagrafica;
use App\Models\Comunicazione;
use App\Models\Condominio;
use App\Models\Segnalazione;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;

require_once __DIR__ . '/../../Support/elenchiDelPortale.php';

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();
    $this->withoutVite();

    $this->aurora = Condominio::factory()->create(['nome' => 'Condominio Aurora']);
    $this->admin = User::factory()->create(['email_verified_at' => now()]);
    $this->admin->assignRole(Role::AMMINISTRATORE->value);

    $this->mario = User::factory()->create(['email_verified_at' => now(), 'name' => 'Mario Rossi']);
    $this->mario->assignRole(Role::UTENTE->value);
    $this->mario->givePermissionTo([
        Permission::CREATE_COMUNICAZIONI->value,
        Permission::EDIT_OWN_COMUNICAZIONI->value,
        Permission::EDIT_OWN_SEGNALAZIONI->value,
        Permission::PUBLISH_SEGNALAZIONI->value,
        Permission::PUBLISH_COMUNICAZIONI->value,
    ]);
    Anagrafica::factory()->create(['user_id' => $this->mario->id, 'nome' => 'Mario Rossi'])->condomini()->attach($this->aurora->id);
    $this->mario = $this->mario->fresh();
});

const TESTO_CONDOMINO_SPORCO = '<p onclick="alert(1)">Perdita in <b style="color:red">cantina</b></p>'
    . '<img src=x onerror=alert(1)><iframe src="https://esempio.it"></iframe><script>alert("xss")</script>';

function testoCondominoSegnalazione(User $autore, Condominio $condominio, string $descrizione): Segnalazione
{
    mandaDalPortale($autore, [
        'subject' => 'Perdita', 'description' => $descrizione, 'priority' => 'media', 'stato' => 'aperta',
        'condominio_id' => $condominio->id, 'is_private' => false,
    ])->assertSessionHasNoErrors();

    return Segnalazione::query()->where('created_by', $autore->id)->latest('id')->firstOrFail();
}

function testoCondominoComunicazione(User $autore, Condominio $condominio, string $descrizione): Comunicazione
{
    test()->actingAs($autore)->post(route('user.comunicazioni.store'), [
        'subject' => 'Avviso', 'description' => $descrizione, 'priority' => 'media', 'is_featured' => false,
        'is_private' => false, 'condomini_ids' => [$condominio->id],
    ])->assertSessionHasNoErrors();

    return Comunicazione::query()->where('created_by', $autore->id)->latest('id')->firstOrFail();
}

function testoCondominoPulito(string $descrizione): void
{
    expect($descrizione)->toBe('<p>Perdita in <strong>cantina</strong></p>')
        ->not->toContain('<script')
        ->not->toContain('onerror')
        ->not->toContain('<iframe')
        ->not->toContain('style=');
}

test('la segnalazione del condòmino: creazione e modifica puliscono la descrizione', function () {
    $s = testoCondominoSegnalazione($this->mario, $this->aurora, TESTO_CONDOMINO_SPORCO);
    testoCondominoPulito($s->description);

    $this->actingAs($this->mario)->put(route('user.segnalazioni.update', $s), [
        'subject' => $s->subject, 'description' => '<h2 onmouseover=alert(1)>Ancora</h2>' . TESTO_CONDOMINO_SPORCO,
        'priority' => $s->priority, 'stato' => $s->stato, 'condominio_id' => $s->condominio_id, 'is_private' => false,
    ])->assertSessionHasNoErrors();

    expect($s->fresh()->description)->toBe('<h2>Ancora</h2><p>Perdita in <strong>cantina</strong></p>');
});

test('la comunicazione del condòmino: creazione e modifica puliscono la descrizione', function () {
    $c = testoCondominoComunicazione($this->mario, $this->aurora, TESTO_CONDOMINO_SPORCO);
    testoCondominoPulito($c->description);

    $this->actingAs($this->mario)->put(route('user.comunicazioni.update', $c), [
        'subject' => $c->subject, 'description' => '<ul><li onclick="x">uno</li></ul><svg onload=alert(1)>',
        'priority' => $c->priority, 'is_featured' => false, 'is_private' => false, 'condomini_ids' => [$this->aurora->id],
    ])->assertSessionHasNoErrors();

    expect($c->fresh()->description)->toBe('<ul><li>uno</li></ul>');
});

test('una descrizione del condòmino che dopo la pulizia è vuota è rifiutata, in creazione e in modifica', function () {
    mandaDalPortale($this->mario, [
        'subject' => 'Vuota', 'description' => '<script>alert(1)</script>', 'priority' => 'media', 'stato' => 'aperta',
        'condominio_id' => $this->aurora->id, 'is_private' => false,
    ])->assertSessionHasErrors(['descrizione']); // dalla 1.13.0-beta.5 il campo di «Manda la segnalazione» è `descrizione`

    $this->actingAs($this->mario)->post(route('user.comunicazioni.store'), [
        'subject' => 'Vuota', 'description' => '<img src=x onerror=alert(1)>', 'priority' => 'media', 'is_featured' => false,
        'is_private' => false, 'condomini_ids' => [$this->aurora->id],
    ])->assertSessionHasErrors(['description']);

    $c = testoCondominoComunicazione($this->mario, $this->aurora, 'Testo buono');
    $this->actingAs($this->mario)->put(route('user.comunicazioni.update', $c), [
        'subject' => $c->subject, 'description' => '<p><br></p>', 'priority' => $c->priority, 'is_featured' => false,
        'is_private' => false, 'condomini_ids' => [$this->aurora->id],
    ])->assertSessionHasErrors(['description']);

    expect($c->fresh()->description)->toBe('Testo buono');
});

test('il testo semplice del condòmino resta com\'è, anche con un «<» che non è un tag', function () {
    $testo = "Il tecnico ha detto <<domani>>.\nSe la pressione è <2 bar, o se a<b, chiamate.\nVedi <allegato>";

    expect(testoCondominoSegnalazione($this->mario, $this->aurora, $testo)->description)->toBe($testo)
        ->and(testoCondominoComunicazione($this->mario, $this->aurora, $testo)->description)->toBe($testo);
});

test('la modifica dello studio pulisce come la creazione, per segnalazioni e comunicazioni', function () {
    $s = Segnalazione::factory()->create(['condominio_id' => $this->aurora->id, 'created_by' => $this->admin->id, 'description' => 'Prima']);
    $this->actingAs($this->admin)->put(route('admin.segnalazioni.update', $s), [
        'subject' => 'Infiltrazione', 'description' => TESTO_CONDOMINO_SPORCO, 'priority' => 'alta', 'stato' => 'aperta',
        'condominio_id' => $this->aurora->id, 'can_comment' => true, 'is_featured' => false, 'is_published' => true,
    ])->assertSessionHasNoErrors();
    testoCondominoPulito($s->fresh()->description);

    $c = Comunicazione::factory()->create(['created_by' => $this->admin->id, 'description' => 'Prima']);
    $c->condomini()->attach($this->aurora->id);
    $this->actingAs($this->admin)->put(route('admin.comunicazioni.update', $c), [
        'subject' => 'Sospensione', 'description' => TESTO_CONDOMINO_SPORCO, 'priority' => 'media',
        'condomini_ids' => [$this->aurora->id], 'can_comment' => false, 'is_featured' => false, 'is_published' => true,
    ])->assertSessionHasNoErrors();
    testoCondominoPulito($c->fresh()->description);
});

test('i commenti restano testo semplice: un tag nel corpo non entra, su tutte le strade', function () {
    $s = testoCondominoSegnalazione($this->mario, $this->aurora, 'Perdita');
    $s->update(['can_comment' => true, 'commenti_moderati' => false]);
    $c = testoCondominoComunicazione($this->mario, $this->aurora, 'Avviso');
    $c->update(['can_comment' => true, 'commenti_moderati' => false]);
    $corpo = '<script>alert(1)</script><img src=x onerror=alert(1)>Va bene <b>così</b>';

    $this->actingAs($this->mario)->post(route('user.segnalazioni.commenti.store', $s), ['corpo' => $corpo])->assertSessionHasNoErrors()->assertRedirect();
    $this->actingAs($this->mario)->post(route('user.comunicazioni.commenti.store', $c), ['corpo' => $corpo, 'discussione' => 'tutti'])->assertSessionHasNoErrors()->assertRedirect();
    $this->actingAs($this->admin)->post(route('admin.segnalazioni.commenti.store', $s), ['corpo' => $corpo])->assertSessionHasNoErrors()->assertRedirect();

    $corpi = \App\Models\Commento::query()->pluck('corpo');
    expect($corpi)->toHaveCount(3);
    foreach ($corpi as $scritto) {
        expect($scritto)->not->toContain('<')->not->toContain('>')->toContain('Va bene così');
    }
});
