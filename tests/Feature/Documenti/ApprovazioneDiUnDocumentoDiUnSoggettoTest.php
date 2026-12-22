<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * L'approvazione di un documento dell'unità non lo pubblica e non avvisa il palazzo (Coda 1204).
 *
 * Il documento di un'unità ha il condominio collegato e nessun destinatario. Prima, rimettere un'approvazione tolta lo
 * segnava «pubblicato» e faceva partire «Nuovo documento in archivio» a tutti i condòmini del palazzo, con il nome e la
 * descrizione della carta. Adesso «pubblicato» resta ciò che lo studio ha scelto caricandolo, e l'avviso non parte.
 * L'archivio non cambia: lì approvare pubblica e avvisa, e lo provano le prove dell'archivio.
 */

use App\Enums\NotificationType;
use App\Enums\Role;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Documento;
use App\Models\Esercizio;
use App\Models\Gestionale\PianoConto;
use App\Models\Immobile;
use App\Models\User;
use App\Notifications\Documenti\NewDocumentoNotification;
use App\Settings\GeneralSettings;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    Notification::fake();
    Storage::fake('local');
    $impostazioni = app(GeneralSettings::class);
    $impostazioni->portale_condomini = true;
    $impostazioni->save();

    $this->admin = User::factory()->create(['email_verified_at' => now()]);
    $this->admin->assignRole(Role::AMMINISTRATORE->value);
    $this->admin = $this->admin->fresh();
    $this->roma = Condominio::factory()->create(['nome' => 'Via Roma 12']);
    Esercizio::factory()->create(['condominio_id' => $this->roma->id]);
    PianoConto::factory()->create(['condominio_id' => $this->roma->id]);
    $interno = Immobile::create(['condominio_id' => $this->roma->id, 'nome' => 'Interno 4', 'descrizione' => 'Prova', 'interno' => '4']);
    $this->parametri = ['condominio' => $this->roma->id, 'immobile' => $interno->id];
});

/** Un condòmino del palazzo senza legami con l'interno 4, con l'avviso «nuovo documento» acceso. */
function aduCondomino(Condominio $condominio, string $nome): User
{
    $user = User::factory()->create(['email_verified_at' => now(), 'name' => $nome]);
    $user->assignRole(Role::UTENTE->value);
    foreach (NotificationType::cases() as $tipo) {
        DB::table('notification_preferences')->insert(['user_id' => $user->id, 'type' => $tipo->value, 'enabled' => true, 'created_at' => now(), 'updated_at' => now()]);
    }
    Anagrafica::factory()->create(['user_id' => $user->id, 'nome' => $nome])->condomini()->attach($condominio->id);

    return $user;
}

/** Carica sull'interno 4 dalla strada vera, poi toglie e rimette l'approvazione. */
function aduCaricaTogliERimetti($test, bool $pubblicato): Documento
{
    $test->actingAs($test->admin)->post(route('admin.gestionale.immobili.documenti.store', $test->parametri), [
        'name' => 'Contratto di locazione Gallo, morosità', 'description' => 'Sfratto in corso, non divulgare',
        'is_published' => $pubblicato, 'file' => UploadedFile::fake()->create('contratto.pdf', 20, 'application/pdf'),
    ]);
    $documento = Documento::latest('id')->firstOrFail();
    $rotta = route('admin.gestionale.immobili.documenti.toggle-approval', $test->parametri + ['documento' => $documento->id]);
    $test->actingAs($test->admin)->from('/admin')->put($rotta)->assertRedirect();
    expect((bool) $documento->fresh()->is_approved)->toBeFalse();
    $test->actingAs($test->admin)->from('/admin')->put($rotta)->assertRedirect();

    return $documento->fresh();
}

test('caricato ad uso interno: tolta e rimessa l\'approvazione resta non pubblicato, e il palazzo non riceve niente', function () {
    $cecilia = aduCondomino($this->roma, 'Cecilia Riva');
    $bruno = aduCondomino($this->roma, 'Bruno Verdi');

    $documento = aduCaricaTogliERimetti($this, false);

    expect((bool) $documento->is_approved)->toBeTrue()->and((bool) $documento->is_published)->toBeFalse();
    Notification::assertNotSentTo([$cecilia, $bruno], NewDocumentoNotification::class);
    Notification::assertNothingSent();
});

test('caricato «pubblicato»: tolta e rimessa l\'approvazione resta com\'era, e il palazzo non riceve niente lo stesso', function () {
    $cecilia = aduCondomino($this->roma, 'Cecilia Riva');

    $documento = aduCaricaTogliERimetti($this, true);

    expect((bool) $documento->is_approved)->toBeTrue()->and((bool) $documento->is_published)->toBeTrue();
    Notification::assertNotSentTo($cecilia, NewDocumentoNotification::class);
    Notification::assertNothingSent();
});
