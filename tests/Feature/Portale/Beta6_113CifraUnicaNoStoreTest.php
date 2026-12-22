<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * «Password e accesso» del portale non resta nella cache del browser (1.13.0-beta.6, Coda 1196).
 *
 * La finestra dei due passaggi mostra la chiave, il QR e i codici di recupero. Anna Rossi attiva i due passaggi dal computer della biblioteca, esce, e
 * chi si siede dopo di lei preme «Indietro»: con `no-store, private` il browser non ha la pagina da ridare, la chiede al server, e il server chiede
 * l'accesso. Come la pagina «Sicurezza 2FA» dello studio. La pagina si apre come prima, anche con `?attiva=1`; nella navigazione di Inertia (la
 * richiesta con l'intestazione `X-Inertia`) vale lo stesso.
 */

use App\Enums\Role;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    $this->anna = User::factory()->create(['email_verified_at' => now()]);
    $this->anna->assignRole(Role::UTENTE->value);
    Anagrafica::forceCreate(['nome' => 'Anna Rossi', 'email' => 'anna@example.com', 'indirizzo' => 'Via Roma 1', 'codice_fiscale' => 'RSSNNA80A41H501Z', 'user_id' => $this->anna->id])
        ->condomini()->syncWithoutDetaching([Condominio::factory()->create()->id]);
});

test('«Password e accesso» risponde con no-store e private, anche con ?attiva=1 e nella navigazione di Inertia', function () {
    foreach ([[], ['attiva' => 1]] as $query) {
        $r = $this->actingAs($this->anna)->get(route('user.profilo.accesso', $query))->assertOk();
        expect($r->headers->get('Cache-Control'))->toContain('no-store')->toContain('private')
            ->and($r->viewData('page')['component'])->toBe('portale/profilo/Accesso');
    }

    $versione = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $r = $this->actingAs($this->anna)->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) $versione])->get(route('user.profilo.accesso'))->assertOk();
    expect($r->headers->get('Cache-Control'))->toContain('no-store')->toContain('private')
        ->and($r->json('component'))->toBe('portale/profilo/Accesso');
});

test('dalla Coda 1205 anche le altre pagine del profilo non restano in copia: «Avvisi per email»', function () {
    $r = $this->actingAs($this->anna)->get(route('user.profilo.avvisi'))->assertOk();
    expect($r->headers->get('Cache-Control'))->toBe('no-store, private');
});
