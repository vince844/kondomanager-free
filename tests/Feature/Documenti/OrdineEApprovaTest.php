<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # Documenti e comunicazioni dalle più recenti, e «Approva» dalla pagina di modifica del documento
 *
 * Senza un ordine scelto, gli elenchi (pannello e portale) vanno dalle più recenti, non in ordine di titolo. L'ordine che si
 * sceglie con l'intestazione resta quello di prima. «Approva» approva soltanto: da una pagina rimasta aperta, su un documento già
 * approvato non toglie niente.
 */

use App\Enums\Role;
use App\Models\Anagrafica;
use App\Models\Comunicazione;
use App\Models\Condominio;
use App\Models\Documento;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();
    $this->withoutVite();

    $this->aurora = Condominio::factory()->create(['nome' => 'Condominio Aurora']);
    $this->admin = t6i_persona($this, 'Studio Bianchi', Role::AMMINISTRATORE->value);
    $this->mario = t6i_persona($this, 'Mario Rossi');
});

function t6i_persona($test, string $nome, string $ruolo = 'utente'): User
{
    $user = User::factory()->create(['email_verified_at' => now(), 'name' => $nome]);
    $user->assignRole($ruolo);
    Anagrafica::factory()->create(['user_id' => $user->id, 'nome' => $nome])->condomini()->attach($test->aurora->id);

    return $user->fresh();
}

/** Tre documenti dell'archivio, in ordine di nome all'inverso di quello di creazione. */
function t6i_documenti($test): void
{
    foreach (['Alfa, il più vecchio' => '2026-01-10', 'Beta, in mezzo' => '2026-05-10', 'Zeta, il più recente' => '2026-11-10'] as $nome => $giorno) {
        $d = Documento::create([
            'name' => $nome, 'description' => 'Prova', 'created_by' => $test->admin->id, 'is_published' => true, 'is_approved' => true,
            'path' => 'documenti/prova.pdf', 'mime_type' => 'application/pdf', 'file_size' => 10,
        ]);
        $d->condomini()->attach($test->aurora->id);
        Documento::whereKey($d->id)->update(['created_at' => $giorno . ' 10:00:00']);
    }
}

function t6i_nomi(array $righe, string $campo = 'name'): array
{
    return collect(json_decode(json_encode($righe), true))->pluck($campo)->all();
}

test('l\'elenco dei documenti del pannello va dalle più recenti, e l\'intestazione ordina ancora per nome', function () {
    t6i_documenti($this);
    $elenco = fn (array $query = []) => t6i_nomi($this->actingAs($this->admin)->get(route('admin.documenti.index', $query))->assertOk()
        ->viewData('page')['props']['documenti']);

    expect($elenco())->toBe(['Zeta, il più recente', 'Beta, in mezzo', 'Alfa, il più vecchio'])
        ->and($elenco(['sort' => 'name', 'direction' => 'asc']))->toBe(['Alfa, il più vecchio', 'Beta, in mezzo', 'Zeta, il più recente']);
});

test('con tre documenti caricati nello stesso secondo l\'ordine resta stabile: dall\'ultimo caricato', function () {
    foreach (['Primo', 'Secondo', 'Terzo'] as $nome) {
        $d = Documento::create([
            'name' => $nome, 'description' => 'Prova', 'created_by' => $this->admin->id, 'is_published' => true, 'is_approved' => true,
            'path' => 'documenti/prova.pdf', 'mime_type' => 'application/pdf', 'file_size' => 10,
        ]);
        Documento::whereKey($d->id)->update(['created_at' => '2026-11-10 10:00:00']);
    }

    $nomi = t6i_nomi($this->actingAs($this->admin)->get(route('admin.documenti.index'))->assertOk()->viewData('page')['props']['documenti']);

    expect($nomi)->toBe(['Terzo', 'Secondo', 'Primo']);
});

test('anche il portale legge i documenti dalle più recenti', function () {
    t6i_documenti($this);

    // Come il portale: il servizio decide da chi è collegato.
    $this->actingAs($this->mario);
    $dalPortale = t6i_nomi(app(\App\Services\DocumentoService::class)
        ->getDocumenti($this->mario->anagrafica, collect([$this->aurora->id]), ['per_page' => 10])->items());

    expect($dalPortale)->toBe(['Zeta, il più recente', 'Beta, in mezzo', 'Alfa, il più vecchio']);
});

test('le comunicazioni vanno dalle più recenti, nel pannello e nel portale', function () {
    foreach (['Alfa, la più vecchia' => '2026-01-10', 'Beta, in mezzo' => '2026-05-10', 'Zeta, la più recente' => '2026-11-10'] as $titolo => $giorno) {
        $c = Comunicazione::create([
            'subject' => $titolo, 'description' => 'Prova', 'priority' => 'media', 'created_by' => $this->admin->id,
            'is_private' => false, 'is_published' => true, 'is_approved' => true, 'is_featured' => false, 'can_comment' => true,
        ]);
        $c->condomini()->attach($this->aurora->id);
        Comunicazione::whereKey($c->id)->update(['created_at' => $giorno . ' 10:00:00', 'pubblicata_il' => $giorno . ' 10:00:00']);
    }
    $attese = ['Zeta, la più recente', 'Beta, in mezzo', 'Alfa, la più vecchia'];
    // Dalla 1.13.0-beta.5 la riga della bacheca del portale ha il `titolo` (contratto `ComunicazioneNellaBacheca`).

    $pannello = $this->actingAs($this->admin)->get(route('admin.comunicazioni.index'))->assertOk()->viewData('page')['props']['comunicazioni'];
    $portale = $this->actingAs($this->mario)->get(route('user.comunicazioni.index'))->assertOk()->viewData('page')['props']['comunicazioni'];

    expect(t6i_nomi($pannello, 'subject'))->toBe($attese)
        ->and(t6i_nomi($portale['data'] ?? $portale, 'titolo'))->toBe($attese);
});

test('nel portale una comunicazione programmata e uscita oggi sta in cima, anche se scritta un mese fa', function () {
    $nuova = function (string $titolo, string $scritta, string $uscita) {
        $c = Comunicazione::create([
            'subject' => $titolo, 'description' => 'Prova', 'priority' => 'media', 'created_by' => $this->admin->id,
            'is_private' => false, 'is_published' => true, 'is_approved' => true, 'is_featured' => false, 'can_comment' => true,
        ]);
        $c->condomini()->attach($this->aurora->id);
        Comunicazione::whereKey($c->id)->update(['created_at' => $scritta, 'pubblicata_il' => $uscita]);
    };
    $nuova('Rinvio dell\'assemblea', '2026-10-01 10:00:00', '2026-11-28 08:00:00');
    $nuova('Pulizia delle scale', '2026-11-20 10:00:00', '2026-11-20 10:00:00');

    $portale = $this->actingAs($this->mario)->get(route('user.comunicazioni.index'))->assertOk()->viewData('page')['props']['comunicazioni'];

    expect(t6i_nomi($portale['data'] ?? $portale, 'titolo'))->toBe(['Rinvio dell\'assemblea', 'Pulizia delle scale']);
});

test('«Approva» della pagina di modifica approva il documento, e da una pagina rimasta aperta non toglie l\'approvazione', function () {
    Event::fake([\App\Events\Documenti\NotifyUserOfApprovedDocumento::class]);
    $d = Documento::create([
        'name' => 'Verbale', 'description' => 'Prova', 'created_by' => $this->mario->id, 'is_published' => false, 'is_approved' => false,
        'path' => 'documenti/prova.pdf', 'mime_type' => 'application/pdf', 'file_size' => 10,
    ]);
    $approva = fn () => $this->actingAs($this->admin)->put(route('admin.documenti.toggle-approval', $d), ['solo_approva' => true]);

    $approva()->assertRedirect();
    expect($d->fresh()->is_approved)->toBeTruthy()->and($d->fresh()->is_published)->toBeTruthy();

    $approva()->assertRedirect();
    expect($d->fresh()->is_approved)->toBeTruthy('una pagina rimasta aperta ha tolto l\'approvazione');
    Event::assertDispatchedTimes(\App\Events\Documenti\NotifyUserOfApprovedDocumento::class, 1);

    // Lo scudo dell'elenco resta un interruttore.
    $this->actingAs($this->admin)->put(route('admin.documenti.toggle-approval', $d))->assertRedirect();
    expect($d->fresh()->is_approved)->toBeFalsy();
});

test('«Approva» chiede il permesso di approvare', function () {
    $d = Documento::create([
        'name' => 'Verbale', 'description' => 'Prova', 'created_by' => $this->mario->id, 'is_published' => false, 'is_approved' => false,
        'path' => 'documenti/prova.pdf', 'mime_type' => 'application/pdf', 'file_size' => 10,
    ]);
    \Spatie\Permission\Models\Role::create(['name' => 'Archivio senza approvare', 'guard_name' => 'web'])
        ->givePermissionTo(['Accesso pannello amministratore', 'Visualizza documenti archivio', 'Modifica documenti archivio']);
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    $chi = t6i_persona($this, 'Anna Senza Approvare', 'Archivio senza approvare');

    $this->actingAs($chi)->put(route('admin.documenti.toggle-approval', $d), ['solo_approva' => true]);

    expect($d->fresh()->is_approved)->toBeFalsy();
});
