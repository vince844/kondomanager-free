<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le impostazioni generali, «Questa installazione»: i due interruttori «Portale dei condòmini» e «Pianificatore interno».
 *
 * - La pagina li riceve con lo stato del pianificatore (come si mostra l'interruttore, l'ultimo giro) e i controlli «per andare online».
 * - Si salvano con il resto del modulo; un modulo che non li manda non li cambia.
 * - Nel contenitore, e dove il pianificatore lo gestisce chi gestisce l'installazione, l'interruttore del pianificatore è fermo: il valore non cambia.
 * - Riaccendere il portale non pubblica le bozze e non manda niente.
 */

use App\Models\Comunicazione;
use App\Models\User;
use App\Settings\GeneralSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

    $ruolo = Role::firstOrCreate(['name' => 'amministratore', 'guard_name' => 'web']);
    $ruolo->givePermissionTo(
        Permission::firstOrCreate(['name' => \App\Enums\Permission::MANAGE_GENERAL_SETTINGS->value, 'guard_name' => 'web'])
    );
    Role::firstOrCreate(['name' => 'utente', 'guard_name' => 'web']);

    $this->admin = User::factory()->create();
    $this->admin->assignRole($ruolo);
});

function igiModulo(array $modifiche = []): array
{
    return array_merge([
        'user_frontend_registration' => false,
        'language' => 'it',
        'app_name' => 'Studio Bianchi',
        'open_condominio_on_login' => false,
        'default_condominio_id' => null,
        'default_user_role' => 'utente',
        'default_per_page' => 10,
    ], $modifiche);
}

it('la pagina riceve i due interruttori, come si mostra il pianificatore e l\'ultimo giro', function () {
    Cache::put('system_cron_heartbeat', now()->subMinute()->timestamp, now()->addMinutes(10));

    $this->actingAs($this->admin)->get(route('impostazioni.generali'))
        ->assertOk()
        ->assertInertia(fn ($p) => $p->component('impostazioni/impostazioniGenerali')
            ->where('portale_condomini', true)
            ->where('pianificatore_interno', false)
            ->where('pianificatore_interno_modo', 'interruttore')
            ->where('ultimo_giro_del_pianificatore', fn ($v) => is_string($v) && $v !== '')
            ->has('per_andare_online', 4));
});

it('senza un giro negli ultimi 10 minuti l\'ultimo giro è vuoto', function () {
    $this->actingAs($this->admin)->get(route('impostazioni.generali'))
        ->assertInertia(fn ($p) => $p->where('ultimo_giro_del_pianificatore', null));
});

it('nel contenitore l\'interruttore è fermo; dove lo gestisce chi gestisce l\'installazione non c\'è', function () {
    config(['kondomanager.container' => true]);
    $this->actingAs($this->admin)->get(route('impostazioni.generali'))
        ->assertInertia(fn ($p) => $p->where('pianificatore_interno_modo', 'contenitore'));

    config(['kondomanager.pianificatore_dell_installazione' => true]);
    $this->actingAs($this->admin)->get(route('impostazioni.generali'))
        ->assertInertia(fn ($p) => $p->where('pianificatore_interno_modo', 'installazione'));
});

it('si salvano con il resto del modulo, e un modulo che non li manda non li cambia', function () {
    $this->actingAs($this->admin)
        ->post(route('impostazioni.generali.store'), igiModulo(['portale_condomini' => false, 'pianificatore_interno' => true]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    app()->forgetInstance(GeneralSettings::class);
    expect(app(GeneralSettings::class)->portale_condomini)->toBeFalse()
        ->and(app(GeneralSettings::class)->pianificatore_interno)->toBeTrue();

    $this->actingAs($this->admin)->post(route('impostazioni.generali.store'), igiModulo())->assertRedirect()->assertSessionHasNoErrors();

    app()->forgetInstance(GeneralSettings::class);
    expect(app(GeneralSettings::class)->portale_condomini)->toBeFalse()
        ->and(app(GeneralSettings::class)->pianificatore_interno)->toBeTrue();
});

it('un valore che non è sì o no si rifiuta', function () {
    $this->actingAs($this->admin)
        ->post(route('impostazioni.generali.store'), igiModulo(['portale_condomini' => 'forse']))
        ->assertSessionHasErrors('portale_condomini');
});

it('nel contenitore e dove lo gestisce chi gestisce l\'installazione il pianificatore interno non si accende', function (string $chiave) {
    config([$chiave => true]);

    $this->actingAs($this->admin)
        ->post(route('impostazioni.generali.store'), igiModulo(['pianificatore_interno' => true]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    app()->forgetInstance(GeneralSettings::class);
    expect(app(GeneralSettings::class)->pianificatore_interno)->toBeFalse();
})->with(['kondomanager.container', 'kondomanager.pianificatore_dell_installazione']);

it('per andare online: un indirizzo di questo computer e la posta sul registro sono da sistemare, con l\'azione', function () {
    config(['app.url' => 'http://kondomanager.test', 'mail.default' => 'log']);

    $this->actingAs($this->admin)->get(route('impostazioni.generali'))
        ->assertInertia(fn ($p) => $p
            ->where('per_andare_online.0.chiave', 'indirizzo')
            ->where('per_andare_online.0.a_posto', false)
            ->where('per_andare_online.0.frase', 'L\'indirizzo «kondomanager.test» vale solo su questo computer o nella rete dello studio: i condòmini non lo raggiungono, e i link nelle email (inviti, recupero della password) non si aprono.')
            ->has('per_andare_online.0.consigli', 2)
            ->where('per_andare_online.0.consigli.0', fn ($consiglio) => str_contains($consiglio, '«APP_URL» nel file «.env»'))
            ->where('per_andare_online.0.consigli.1', fn ($consiglio) => str_contains($consiglio, 'il portale si può spegnere'))
            ->where('per_andare_online.1.consigli', [])
            ->where('per_andare_online.1.chiave', 'posta')
            ->where('per_andare_online.1.a_posto', false)
            ->where('per_andare_online.1.frase', 'La posta non parte: manca il server di posta.')
            ->where('per_andare_online.1.azione.etichetta', 'Configura la posta')
            ->where('per_andare_online.1.azione.url', route('impostazioni.mail')));
});

it('per andare online: «localhost» si apre solo da questo computer', function () {
    config(['app.url' => 'http://localhost:8000']);

    $this->actingAs($this->admin)->get(route('impostazioni.generali'))
        ->assertInertia(fn ($p) => $p
            ->where('per_andare_online.0.a_posto', false)
            ->where('per_andare_online.0.frase', 'L\'indirizzo «localhost» si apre solo da questo computer: i condòmini non lo raggiungono, e i link nelle email (inviti, recupero della password) non si aprono.')
            ->has('per_andare_online.0.consigli', 2));
});

it('per andare online: un indirizzo pubblico e un server di posta sono a posto', function () {
    config(['app.url' => 'https://studio-bianchi.it', 'mail.default' => 'smtp']);

    $this->actingAs($this->admin)->get(route('impostazioni.generali'))
        ->assertInertia(fn ($p) => $p
            ->where('per_andare_online.0.a_posto', true)
            ->where('per_andare_online.0.frase', 'L\'indirizzo «studio-bianchi.it» si raggiunge da internet.')
            ->where('per_andare_online.0.consigli', [])
            ->where('per_andare_online.1.a_posto', true)
            ->where('per_andare_online.1.frase', 'La posta ha il suo server.')
            ->where('per_andare_online.1.azione', null));
});

it('riaccendere il portale non pubblica le bozze e non manda niente', function () {
    Notification::fake();
    $impostazioni = app(GeneralSettings::class);
    $impostazioni->portale_condomini = false;
    $impostazioni->save();

    $bozza = Comunicazione::factory()->create(['is_published' => false]);

    $this->actingAs($this->admin)
        ->post(route('impostazioni.generali.store'), igiModulo(['portale_condomini' => true]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($bozza->fresh()->is_published)->toBeFalsy();
    Notification::assertNothingSent();
});

it('la terza card conta i lavori in attesa e i controlli per andare online dicono se il pianificatore e la coda sono a posto', function () {
    Cache::forget('system_cron_heartbeat');
    \Illuminate\Support\Facades\DB::table('jobs')->insert([
        'queue' => 'default', 'payload' => json_encode(['displayName' => 'x']), 'attempts' => 0, 'reserved_at' => null,
        'available_at' => now()->subHour()->timestamp, 'created_at' => now()->subHour()->timestamp,
    ]);

    $this->actingAs($this->admin)->get(route('impostazioni.generali'))
        ->assertInertia(fn ($p) => $p->where('lavori_in_attesa.quanti', 1)->where('lavori_in_attesa.arretrato', true)
            ->has('per_andare_online', 4)
            ->where('per_andare_online.2.chiave', 'pianificatore')->where('per_andare_online.2.a_posto', false)
            ->where('per_andare_online.3.chiave', 'coda')->where('per_andare_online.3.a_posto', false));

    \Illuminate\Support\Facades\DB::table('jobs')->delete();
    Cache::put('system_cron_heartbeat', now()->timestamp, now()->addMinutes(10));

    $this->actingAs($this->admin)->get(route('impostazioni.generali'))
        ->assertInertia(fn ($p) => $p->where('lavori_in_attesa.quanti', 0)->where('lavori_in_attesa.arretrato', false)
            ->where('per_andare_online.2.a_posto', true)->where('per_andare_online.3.a_posto', true));
});

it('col pianificatore fermo i lavori in attesa non «partono fra poco»', function () {
    Cache::forget('system_cron_heartbeat');
    \Illuminate\Support\Facades\DB::table('jobs')->insert([
        'queue' => 'default', 'payload' => json_encode(['displayName' => 'x']), 'attempts' => 0, 'reserved_at' => null,
        'available_at' => now()->timestamp, 'created_at' => now()->timestamp,
    ]);

    $this->actingAs($this->admin)->get(route('impostazioni.generali'))
        ->assertInertia(fn ($p) => $p->where('lavori_in_attesa.gira', false)
            ->where('per_andare_online.3.a_posto', false)
            ->where('per_andare_online.3.frase', 'Un lavoro aspetta il pianificatore, che non gira.'));
});
