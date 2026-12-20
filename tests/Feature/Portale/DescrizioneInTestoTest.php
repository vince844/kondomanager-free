<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # La descrizione scritta con l'editor, letta come testo (1.13.0-beta.5, tappa 4, scelta delegata 2)
 *
 * Con l'editor dello studio la descrizione è HTML. Sette punti la mostrano come testo, e senza correzione si vedrebbero
 * i tag: le due card della dashboard (dello studio e del condòmino), l'elenco delle comunicazioni e quello delle
 * segnalazioni del condòmino, la scheda della segnalazione del condòmino, la card dell'Action inbox e le card degli
 * elenchi dello studio (comunicazioni e segnalazioni), dove l'apostrofo si leggeva «&#039;». Il server gliela manda
 * senza tag (`TestoFormattato::inTesto`). Le pagine che la sanno mostrare formattata (la scheda dello studio, la
 * comunicazione aperta, che è la stessa pagina per studio e condòmino) e i moduli di modifica la ricevono com'è.
 */

use App\Enums\EventoTipo;
use App\Enums\Permission;
use App\Enums\Role;
use App\Models\Anagrafica;
use App\Models\Comunicazione;
use App\Models\Condominio;
use App\Models\Evento;
use App\Models\Segnalazione;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

const DESCRIZIONE_HTML = '<h2>Avviso</h2><p>Acqua &amp; gas <strong>sospesi</strong></p><ul><li>giovedì</li></ul>';
const DESCRIZIONE_TESTO = "Avviso\nAcqua & gas sospesi\ngiovedì";
// Dalla 1.13.0-beta.5 il portale la manda come la chiedono le sue pagine nuove: nell'elenco su una riga (`incipit`), nella scheda in paragrafi
// separati da una riga vuota (`descrizione` della segnalazione, `testo` della comunicazione). Sempre senza tag.
const DESCRIZIONE_SU_UNA_RIGA = 'Avviso Acqua & gas sospesi giovedì';
const DESCRIZIONE_IN_PARAGRAFI = "Avviso\n\nAcqua & gas sospesi\n\ngiovedì";

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();
    $this->withoutVite();

    $this->aurora = Condominio::factory()->create(['nome' => 'Condominio Aurora']);
    $this->admin = User::factory()->create(['email_verified_at' => now()]);
    $this->admin->assignRole(Role::AMMINISTRATORE->value);

    $this->mario = User::factory()->create(['email_verified_at' => now(), 'name' => 'Mario Rossi']);
    $this->mario->assignRole(Role::UTENTE->value);
    $this->mario->givePermissionTo([Permission::EDIT_OWN_SEGNALAZIONI->value, Permission::EDIT_OWN_COMUNICAZIONI->value]);
    Anagrafica::factory()->create(['user_id' => $this->mario->id, 'nome' => 'Mario Rossi'])->condomini()->attach($this->aurora->id);
    $this->mario = $this->mario->fresh();

    $this->segnalazione = Segnalazione::factory()->create([
        'condominio_id' => $this->aurora->id, 'created_by' => $this->mario->id, 'description' => DESCRIZIONE_HTML,
        'is_published' => true, 'is_approved' => true, 'is_private' => false, 'stato' => 'aperta',
    ]);
    $this->comunicazione = Comunicazione::factory()->create([
        'created_by' => $this->mario->id, 'description' => DESCRIZIONE_HTML,
        'is_published' => true, 'is_approved' => true, 'is_private' => false,
    ]);
    $this->comunicazione->condomini()->attach($this->aurora->id);
});

test('1 e 2 — le card della dashboard dello studio ricevono la descrizione senza tag', function () {
    $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('segnalazioni.0.description', DESCRIZIONE_TESTO)
            ->where('comunicazioni.0.description', DESCRIZIONE_TESTO));
});

// Dalla 1.13.0-beta.5 (tappa 12) la dashboard del condòmino è la Casa del portale: le segnalazioni e la bacheca hanno la descrizione su una riga, come
// i loro elenchi (`incipit`), senza tag.
test('1 e 2 — le stesse card nella dashboard del condòmino ricevono la descrizione senza tag', function () {
    $casa = $this->actingAs($this->mario)->get(route('user.dashboard'))->assertOk()->viewData('page')['props'];
    expect(data_get($casa, 'segnalazioni.0.incipit'))->toBe(DESCRIZIONE_SU_UNA_RIGA)
        ->and(data_get($casa, 'bacheca.0.incipit'))->toBe(DESCRIZIONE_SU_UNA_RIGA)
        ->and(json_encode([$casa['segnalazioni'], $casa['bacheca']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))->not->toContain('<strong>')
        ->not->toContain('&amp;');
});

test('3 e 4 — gli elenchi del condòmino ricevono la descrizione senza tag', function () {
    $this->actingAs($this->mario)->get(route('user.comunicazioni.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('comunicazioni.0.incipit', DESCRIZIONE_SU_UNA_RIGA));
    $this->actingAs($this->mario)->get(route('user.segnalazioni.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('segnalazioni.0.incipit', DESCRIZIONE_SU_UNA_RIGA));
});

test('5 — la scheda della segnalazione del condòmino riceve la descrizione senza tag, la sua modifica com\'è', function () {
    $this->actingAs($this->mario)->get(route('user.segnalazioni.show', $this->segnalazione))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('segnalazione.descrizione', DESCRIZIONE_IN_PARAGRAFI));
    $this->actingAs($this->mario)->get(route('user.segnalazioni.edit', $this->segnalazione))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('segnalazione.description', DESCRIZIONE_HTML));
});

test('6 — la card dell\'Action inbox ha la descrizione senza tag', function () {
    $compito = Evento::query()
        ->where('eventable_type', $this->segnalazione->getMorphClass())
        ->where('eventable_id', $this->segnalazione->id)
        ->where('tipo', EventoTipo::SEGNALAZIONE_GUASTO->value)
        ->firstOrFail();

    expect($compito->description)->toBe(DESCRIZIONE_TESTO);
});

test('7 — gli elenchi dello studio ricevono la descrizione senza tag, con l\'apostrofo e la «&» scritti con l\'editor', function () {
    $comune = ['priority' => 'media', 'can_comment' => false, 'is_featured' => false, 'is_published' => true];
    $this->actingAs($this->admin)->post(route('admin.comunicazioni.store'), $comune + [
        'subject' => 'Ascensore', 'description' => "<p>L'ascensore è fermo & la scala è chiusa</p>", 'condomini_ids' => [$this->aurora->id],
    ])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post(route('admin.segnalazioni.store'), $comune + [
        'subject' => 'Ascensore', 'description' => "<p>L'ascensore è fermo & la scala è chiusa</p>", 'stato' => 'aperta', 'condominio_id' => $this->aurora->id,
    ])->assertSessionHasNoErrors();

    // Nel database resta l'HTML pulito, con le entità: è quello che la scheda mostra formattato.
    $comunicazione = Comunicazione::query()->latest('id')->firstOrFail();
    $segnalazione = Segnalazione::query()->latest('id')->firstOrFail();
    expect($comunicazione->getRawOriginal('description'))->toBe('<p>L&#039;ascensore è fermo &amp; la scala è chiusa</p>')
        ->and($segnalazione->getRawOriginal('description'))->toBe('<p>L&#039;ascensore è fermo &amp; la scala è chiusa</p>');

    $nellElenco = function (string $rotta, string $prop, int $id): ?string {
        $righe = $this->actingAs($this->admin)->get(route($rotta), ['X-Inertia' => 'true', 'X-Inertia-Version' => \Inertia\Inertia::getVersion()])
            ->assertOk()->json("props.{$prop}");

        return collect($righe['data'] ?? $righe)->firstWhere('id', $id)['description'] ?? null;
    };
    expect($nellElenco('admin.comunicazioni.index', 'comunicazioni', $comunicazione->id))->toBe("L'ascensore è fermo & la scala è chiusa")
        ->and($nellElenco('admin.segnalazioni.index', 'segnalazioni', $segnalazione->id))->toBe("L'ascensore è fermo & la scala è chiusa");

    // La scheda e la modifica dello studio la ricevono ancora com'è.
    foreach (['show', 'edit'] as $pagina) {
        $this->actingAs($this->admin)->get(route("admin.comunicazioni.{$pagina}", $comunicazione))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('comunicazione.description', '<p>L&#039;ascensore è fermo &amp; la scala è chiusa</p>'));
        $this->actingAs($this->admin)->get(route("admin.segnalazioni.{$pagina}", $segnalazione))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('segnalazione.description', '<p>L&#039;ascensore è fermo &amp; la scala è chiusa</p>'));
    }
});

test('le pagine che la mostrano formattata e i moduli dello studio la ricevono com\'è', function () {
    $this->actingAs($this->admin)->get(route('admin.segnalazioni.show', $this->segnalazione))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('segnalazione.description', DESCRIZIONE_HTML));
    $this->actingAs($this->admin)->get(route('admin.segnalazioni.edit', $this->segnalazione))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('segnalazione.description', DESCRIZIONE_HTML));
    $this->actingAs($this->admin)->get(route('admin.comunicazioni.edit', $this->comunicazione))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('comunicazione.description', DESCRIZIONE_HTML));
    // Dalla 1.13.0-beta.5 la comunicazione aperta del condòmino è una pagina del portale (`portale/bacheca/Comunicazione`), con il testo in paragrafi
    // semplici (contratto `PaginaComunicazione`); quella dello studio la mostra ancora formattata.
    $this->actingAs($this->mario)->get(route('user.comunicazioni.show', $this->comunicazione))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('portale/bacheca/Comunicazione')->where('comunicazione.testo', DESCRIZIONE_IN_PARAGRAFI));
    $this->actingAs($this->admin)->get(route('admin.comunicazioni.show', $this->comunicazione))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('comunicazione.description', DESCRIZIONE_HTML));
});

test('il testo semplice arriva com\'è anche dove si mostra come testo', function () {
    $this->segnalazione->update(['description' => "Riga uno\n\nse a<b, Rossi &amp; figli"]);

    $this->actingAs($this->mario)->get(route('user.segnalazioni.show', $this->segnalazione))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('segnalazione.descrizione', "Riga uno\n\nse a<b, Rossi &amp; figli"));
});
