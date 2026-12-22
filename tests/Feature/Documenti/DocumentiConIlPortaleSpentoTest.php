<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * «Carica documento» e «Modifica» dell'archivio con il portale dei condòmini spento (decisione 1439): la regola delle comunicazioni
 * dalla 1.12.0-beta.16 (`PortaleCondomini::COMUNICAZIONE_IN_BOZZA`).
 *
 * - **«Carica documento» pubblicato**: il documento resta non pubblicato, non parte nessuna email, e la frase lo dice
 *   (`PortaleCondomini::DOCUMENTO_NON_PUBBLICATO`). Caricato non pubblicato, il messaggio è quello di sempre.
 * - **«Modifica» di un documento non pubblicato, messo «pubblicato»**: resta non pubblicato, con la stessa frase.
 * - **«Modifica» di un documento pubblicato, con «Avvisa via mail» o un destinatario in più**: l'email non parte, e la frase lo
 *   dice (`PortaleCondomini::DOCUMENTO_MODIFICATO_SENZA_EMAIL`). Il documento resta pubblicato. Senza un avviso che sarebbe partito,
 *   il messaggio è quello di sempre.
 * - **Con il portale acceso** tutto come prima: pubblicato, «nuovo documento» ai condòmini, «aggiornato» a chi c'era già.
 *
 * «Approva» dell'archivio (decisione 1438) lo prova `System/InBloccoConIlPortaleSpentoTest.php`, insieme al blocco. Qui l'«Approva» dei
 * documenti del fornitore e dell'unità, che passa dallo stesso metodo (`ScaricaEApprovaDocumento::alternaLApprovazione`). I documenti
 * della persona, del fornitore e dell'unità non mandano email quando si caricano o si modificano: lì non cambia niente.
 */

use App\Enums\NotificationType;
use App\Enums\Role;
use App\Models\Anagrafica;
use App\Models\CategoriaDocumento;
use App\Models\Condominio;
use App\Models\Documento;
use App\Models\Esercizio;
use App\Models\Fornitore;
use App\Models\Gestionale\PianoConto;
use App\Models\Immobile;
use App\Models\User;
use App\Notifications\Documenti\ApprovedDocumentoNotification;
use App\Notifications\Documenti\NewDocumentoNotification;
use App\Notifications\Documenti\UpdatedDocumentoNotification;
use App\Settings\GeneralSettings;
use App\Support\PortaleCondomini;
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
    dpsPortale(false);

    $this->admin = User::factory()->create(['email_verified_at' => now()]);
    $this->admin->assignRole(Role::AMMINISTRATORE->value);
    $this->admin = $this->admin->fresh();
    $this->aurora = Condominio::factory()->create(['nome' => 'Aurora']);
    $this->verbali = CategoriaDocumento::create(['name' => 'Verbali', 'description' => 'Assemblee']);
    $this->luigi = dpsCondomino($this->aurora, 'Luigi Verdi');
    $this->carla = dpsCondomino($this->aurora, 'Carla Neri');
});

function dpsPortale(bool $acceso): void
{
    $impostazioni = app(GeneralSettings::class);
    $impostazioni->portale_condomini = $acceso;
    $impostazioni->save();
}

/** Un condòmino dell'Aurora con gli avvisi accesi, come lo lascia la registrazione: la sua anagrafica. */
function dpsCondomino(Condominio $condominio, string $nome): Anagrafica
{
    $user = User::factory()->create(['email_verified_at' => now(), 'name' => $nome]);
    $user->assignRole(Role::UTENTE->value);
    foreach (NotificationType::cases() as $tipo) {
        DB::table('notification_preferences')->insert(['user_id' => $user->id, 'type' => $tipo->value, 'enabled' => true, 'created_at' => now(), 'updated_at' => now()]);
    }
    $anagrafica = Anagrafica::factory()->create(['user_id' => $user->id, 'nome' => $nome]);
    $anagrafica->condomini()->attach($condominio->id);

    return $anagrafica;
}

function dpsCarica($test, bool $pubblicato): array
{
    return $test->actingAs($test->admin)->post(route('admin.documenti.store'), [
        'name' => 'Verbale di dicembre',
        'description' => 'Assemblea ordinaria',
        'categorie' => [$test->verbali->id],
        'is_published' => $pubblicato,
        'file' => UploadedFile::fake()->create('verbale.pdf', 10, 'application/pdf'),
        'condomini_ids' => [$test->aurora->id],
        'anagrafiche' => [],
    ])->assertRedirect(route('admin.documenti.index'))->getSession()->get('message');
}

/** Un documento dell'archivio dell'Aurora, indirizzato a Luigi. */
function dpsDocumento($test, bool $pubblicato): Documento
{
    Storage::disk('local')->put('documenti/regolamento.pdf', '%PDF-1.4');
    $d = Documento::create(['name' => 'Regolamento', 'description' => 'Testo', 'path' => 'documenti/regolamento.pdf', 'mime_type' => 'application/pdf',
        'file_size' => 8, 'created_by' => $test->admin->id, 'is_published' => $pubblicato, 'is_approved' => true]);
    $d->categorie()->attach($test->verbali->id);
    $d->condomini()->attach($test->aurora->id);
    $d->anagrafiche()->attach($test->luigi->id);

    return $d;
}

function dpsModifica($test, Documento $d, array $campi): array
{
    return $test->actingAs($test->admin)->put(route('admin.documenti.update', ['documento' => $d->id]), array_merge([
        'name' => $d->name,
        'description' => $d->description,
        'is_published' => (bool) $d->is_published,
        'categorie' => [$test->verbali->id],
        'condomini_ids' => [$test->aurora->id],
        'anagrafiche' => [$test->luigi->id],
        'avvisa_destinatari' => false,
    ], $campi))->assertRedirect(route('admin.documenti.index'))->getSession()->get('message');
}

/**
 * Gli avvisi partiti, per persona: «Nome: Classe × N». Dalla 1.13.0-beta.5 (decisione 1477) l'avviso parte all'account di chi ce l'ha: si contano
 * quelli dell'anagrafica e quelli del suo account.
 */
function dpsAvvisi(array $anagrafiche): array
{
    $avvisi = [];
    foreach ($anagrafiche as $a) {
        foreach ([NewDocumentoNotification::class, UpdatedDocumentoNotification::class] as $classe) {
            $quanti = Notification::sent($a, $classe)->count() + ($a->user !== null ? Notification::sent($a->user, $classe)->count() : 0);
            if ($quanti > 0) {
                $avvisi[] = $a->nome . ': ' . class_basename($classe) . ' × ' . $quanti;
            }
        }
    }

    return $avvisi;
}

test('«Carica documento» pubblicato a portale spento: resta non pubblicato, non parte nessuna email, e la frase lo dice', function () {
    $messaggio = dpsCarica($this, true);
    $d = Documento::query()->latest('id')->firstOrFail();

    expect($messaggio)->toBe(['type' => 'warning', 'message' => PortaleCondomini::DOCUMENTO_NON_PUBBLICATO])
        ->and([(bool) $d->is_approved, (bool) $d->is_published])->toBe([true, false]);
    Notification::assertNothingSent();
});

test('«Carica documento» non pubblicato a portale spento: il messaggio di sempre, nessuna email', function () {
    $messaggio = dpsCarica($this, false);

    expect($messaggio)->toBe(['type' => 'success', 'message' => __('documenti.success_create_document')])
        ->and((bool) Documento::query()->latest('id')->firstOrFail()->is_published)->toBeFalse();
    Notification::assertNothingSent();
});

test('«Carica documento» pubblicato a portale acceso, come prima: pubblicato, e i condòmini ricevono «nuovo documento»', function () {
    dpsPortale(true);

    $messaggio = dpsCarica($this, true);

    expect($messaggio)->toBe(['type' => 'success', 'message' => __('documenti.success_create_document')])
        ->and((bool) Documento::query()->latest('id')->firstOrFail()->is_published)->toBeTrue()
        ->and(dpsAvvisi([$this->luigi, $this->carla]))->toBe(['Luigi Verdi: NewDocumentoNotification × 1', 'Carla Neri: NewDocumentoNotification × 1']);
});

test('«Modifica» di un documento non pubblicato, messo «pubblicato» a portale spento: resta non pubblicato, come al caricamento', function () {
    $d = dpsDocumento($this, false);

    $messaggio = dpsModifica($this, $d, ['is_published' => true, 'avvisa_destinatari' => true]);

    expect($messaggio)->toBe(['type' => 'warning', 'message' => PortaleCondomini::DOCUMENTO_NON_PUBBLICATO])
        ->and((bool) $d->fresh()->is_published)->toBeFalse();
    Notification::assertNothingSent();
});

test('«Modifica» di un documento pubblicato con «Avvisa via mail» e un destinatario in più, a portale spento: nessuna email, e la frase lo dice', function () {
    $d = dpsDocumento($this, true);

    $messaggio = dpsModifica($this, $d, ['anagrafiche' => [$this->luigi->id, $this->carla->id], 'avvisa_destinatari' => true]);

    expect($messaggio)->toBe(['type' => 'warning', 'message' => PortaleCondomini::DOCUMENTO_MODIFICATO_SENZA_EMAIL])
        ->and((bool) $d->fresh()->is_published)->toBeTrue()
        ->and($d->fresh()->anagrafiche()->pluck('anagrafiche.id')->sort()->values()->all())->toBe(collect([$this->luigi->id, $this->carla->id])->sort()->values()->all());
    Notification::assertNothingSent();
});

test('«Modifica» di un documento pubblicato senza un avviso da mandare, a portale spento: il messaggio di sempre', function () {
    $d = dpsDocumento($this, true);

    $messaggio = dpsModifica($this, $d, ['name' => 'Regolamento 2027']);

    expect($messaggio)->toBe(['type' => 'success', 'message' => __('documenti.success_update_document')])
        ->and($d->fresh()->name)->toBe('Regolamento 2027');
    Notification::assertNothingSent();
});

test('«Modifica» con «Avvisa via mail» e un destinatario in più a portale acceso, come prima: «aggiornato» a chi c\'era, «nuovo» a chi entra', function () {
    dpsPortale(true);
    $d = dpsDocumento($this, true);

    $messaggio = dpsModifica($this, $d, ['anagrafiche' => [$this->luigi->id, $this->carla->id], 'avvisa_destinatari' => true]);

    expect($messaggio)->toBe(['type' => 'success', 'message' => __('documenti.success_update_document')])
        ->and(dpsAvvisi([$this->luigi, $this->carla]))->toBe(['Luigi Verdi: UpdatedDocumentoNotification × 1', 'Carla Neri: NewDocumentoNotification × 1']);
});

/**
 * Un documento da approvare del fornitore o di un'unità dell'Aurora, caricato da un collaboratore con l'avviso «documento approvato»
 * acceso: la rotta della sua card, i parametri, il documento e chi l'ha caricato.
 *
 * @return array{0: string, 1: array<string, int>, 2: Documento, 3: User}
 */
function dpsDocumentoDi($test, string $di): array
{
    $autore = User::factory()->create(['email_verified_at' => now(), 'name' => 'Collaboratore']);
    $autore->assignRole(Role::COLLABORATORE->value);
    DB::table('notification_preferences')->insert(['user_id' => $autore->id, 'type' => NotificationType::APPROVED_ARCHIVE_DOCUMENT->value, 'enabled' => true,
        'created_at' => now(), 'updated_at' => now()]);
    Storage::disk('local')->put('documenti/durc.pdf', '%PDF-1.4');
    $dati = ['name' => 'DURC 2026', 'description' => 'Prova', 'path' => 'documenti/durc.pdf', 'mime_type' => 'application/pdf', 'file_size' => 8,
        'created_by' => $autore->id, 'is_published' => false, 'is_approved' => false];

    if ($di === 'fornitore') {
        $fornitore = Fornitore::create(['ragione_sociale' => 'Idraulica Prova S.r.l.', 'stato' => 'attivo', 'giorni_scadenza' => 30,
            'modalita_pagamento_default' => 'bonifico', 'soggetto_ritenuta' => false, 'perc_imponibile_ritenuta' => 100]);
        $d = $fornitore->documenti()->create($dati);

        return ['admin.fornitori.documenti.toggle-approval', ['fornitore' => $fornitore->id, 'documento' => $d->id], $d, $autore];
    }

    Esercizio::factory()->create(['condominio_id' => $test->aurora->id]);
    PianoConto::factory()->create(['condominio_id' => $test->aurora->id]);
    $interno = Immobile::create(['condominio_id' => $test->aurora->id, 'nome' => 'Interno 7', 'descrizione' => 'Prova', 'interno' => '7']);
    $d = $interno->documenti()->create($dati);

    return ['admin.gestionale.immobili.documenti.toggle-approval', ['condominio' => $test->aurora->id, 'immobile' => $interno->id, 'documento' => $d->id], $d, $autore];
}

test('«Approva» dalla card di un documento :dataset a portale spento: approvato, non pubblicato, nessun avviso, e la frase del portale', function (string $di) {
    [$rotta, $parametri, $documento] = dpsDocumentoDi($this, $di);

    $messaggio = $this->actingAs($this->admin)->from('/admin')->put(route($rotta, $parametri))->assertRedirect('/admin')->getSession()->get('message');

    expect($messaggio)->toBe(['type' => 'warning', 'message' => PortaleCondomini::DOCUMENTO_APPROVATO_NON_PUBBLICATO])
        ->and([(bool) $documento->fresh()->is_approved, (bool) $documento->fresh()->is_published])->toBe([true, false]);
    Notification::assertNothingSent();
})->with(['del fornitore' => ['fornitore'], "dell'unità" => ['unita']]);

test('«Approva» dalla card di un documento :dataset a portale acceso: approvato, «pubblicato» resta com\'era (Coda 1204), e chi l\'ha caricato è avvisato', function (string $di) {
    dpsPortale(true);
    [$rotta, $parametri, $documento, $autore] = dpsDocumentoDi($this, $di);
    $pubblicatoPrima = (bool) $documento->fresh()->is_published;

    $messaggio = $this->actingAs($this->admin)->from('/admin')->put(route($rotta, $parametri))->assertRedirect('/admin')->getSession()->get('message');

    expect($messaggio)->toBe(['type' => 'success', 'message' => __('documenti.success_approve_document')])
        ->and([(bool) $documento->fresh()->is_approved, (bool) $documento->fresh()->is_published])->toBe([true, $pubblicatoPrima])
        ->and(Notification::sent($autore, ApprovedDocumentoNotification::class)->count())->toBe(1);
})->with(['del fornitore' => ['fornitore'], "dell'unità" => ['unita']]);
