<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Un documento che la persona ha aperto dal portale non è più «nuovo» per lei (decisione 1545). Il numero di «Documenti» nel menu e nella Casa, «N
 * nuovi» della cartella e il badge «Nuovo» della riga contano solo i documenti recenti che non ha ancora aperto. Gli elenchi dei recenti (la Casa,
 * «Nuovi» nella pagina dei documenti) restano com'erano: come nella bacheca, cambia il segno, non l'elenco. L'apertura è di chi scarica: per gli
 * altri il documento resta nuovo. Un precaricamento non conta.
 */

use App\Enums\Role;
use App\Models\Anagrafica;
use App\Models\CategoriaDocumento;
use App\Models\Condominio;
use App\Models\Documento;
use App\Models\DocumentoLettura;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();
    $this->withoutVite();
    config(['kondomanager.disco_documenti' => 'local']);
    Storage::fake('local');
    Storage::disk('local')->put('documenti/avviso.pdf', '%PDF-1.4');

    $this->aurora = Condominio::factory()->create(['nome' => 'Condominio Aurora']);
    $this->admin = User::factory()->create(['email_verified_at' => now()]);
    $this->admin->assignRole(Role::AMMINISTRATORE->value);
    $this->cartella = CategoriaDocumento::create(['name' => 'Avvisi', 'description' => 'x']);

    $this->mario = dapResidente($this->aurora, 'Mario Rossi', 'mario.dap@example.test');
    $this->anna = dapResidente($this->aurora, 'Anna Bianchi', 'anna.dap@example.test');
    $this->avviso = dapDocumento($this->aurora, $this->admin, $this->cartella, 'Raccolta differenziata 2027');
});

function dapResidente(Condominio $condominio, string $nome, string $email): User
{
    $user = User::factory()->create(['email_verified_at' => now(), 'name' => $nome, 'email' => $email]);
    $user->assignRole(Role::UTENTE->value);
    $a = Anagrafica::factory()->create(['user_id' => $user->id, 'nome' => $nome]);
    $a->condomini()->attach($condominio->id);

    return $user->fresh();
}

function dapDocumento(Condominio $condominio, User $autore, CategoriaDocumento $cartella, string $nome): Documento
{
    $d = Documento::create(['name' => $nome, 'description' => 'x', 'created_by' => $autore->id, 'is_published' => true, 'is_approved' => true,
        'path' => 'documenti/avviso.pdf', 'mime_type' => 'application/pdf', 'file_size' => 1024]);
    $d->categorie()->attach($cartella->id);
    $d->condomini()->attach($condominio->id);

    return $d;
}

/** @return array<string, mixed> */
function dapProps($test, User $user, string $url): array
{
    return $test->actingAs($user)->get($url)->assertOk()->viewData('page')['props'];
}

test('aperto dal portale, il documento esce dai numeri e perde «Nuovo»; resta fra i recenti della Casa e della pagina', function () {
    $casa = dapProps($this, $this->mario, route('user.dashboard'));
    expect($casa['conteggi']['documenti'])->toBe(1)
        ->and($casa['linguette']['documenti'])->toBe(1);

    $this->actingAs($this->mario)->get(route('user.documenti.download', $this->avviso))->assertOk();

    $casa = dapProps($this, $this->mario, route('user.dashboard'));
    expect($casa['conteggi']['documenti'])->toBe(0)
        ->and($casa['linguette']['documenti'])->toBe(0)
        ->and(collect($casa['documenti'])->pluck('id')->all())->toBe([(int) $this->avviso->id]);

    $pagina = dapProps($this, $this->mario, route('user.categorie-documenti.index'));
    expect(collect($pagina['nuovi'])->pluck('id')->all())->toBe([(int) $this->avviso->id])
        ->and($pagina['nuovi'][0]['nuovo'])->toBeFalse()
        ->and(collect($pagina['cartelle'])->firstWhere('nome', 'Avvisi')['nuovi'])->toBe(0)
        ->and($pagina['conteggi_menu']['documenti'])->toBe(0);
});

test('l\'apertura è di chi scarica: per un altro condòmino il documento resta nuovo', function () {
    $this->actingAs($this->mario)->get(route('user.documenti.download', $this->avviso))->assertOk();

    $pagina = dapProps($this, $this->anna, route('user.categorie-documenti.index'));
    expect($pagina['conteggi_menu']['documenti'])->toBe(1)
        ->and($pagina['nuovi'][0]['nuovo'])->toBeTrue()
        ->and(collect($pagina['cartelle'])->firstWhere('nome', 'Avvisi')['nuovi'])->toBe(1);
});

test('una riga sola per documento e persona, con la prima apertura', function () {
    $this->travelTo(now()->setTime(9, 0));
    $this->actingAs($this->mario)->get(route('user.documenti.download', $this->avviso))->assertOk();
    $prima = DocumentoLettura::query()->sole()->aperto_il;
    $this->travelTo(now()->addHours(3));
    $this->actingAs($this->mario)->get(route('user.documenti.download', $this->avviso))->assertOk();

    expect(DocumentoLettura::query()->count())->toBe(1)
        ->and(DocumentoLettura::query()->sole()->aperto_il->equalTo($prima))->toBeTrue()
        ->and((int) DocumentoLettura::query()->sole()->user_id)->toBe((int) $this->mario->id);
});

test('un precaricamento non conta; un file che manca non conta', function () {
    $this->actingAs($this->mario)->get(route('user.documenti.download', $this->avviso), ['Purpose' => 'prefetch'])->assertOk();
    expect(DocumentoLettura::query()->count())->toBe(0);
    // Anche il precaricamento del browser, con `Sec-Purpose` (decisione 1554 (5), lente sicurezza R3).
    foreach (['prefetch', 'prefetch;prerender'] as $valore) {
        $this->actingAs($this->mario)->get(route('user.documenti.download', $this->avviso), ['Sec-Purpose' => $valore])->assertOk();
    }
    $this->flushHeaders();
    expect(DocumentoLettura::query()->count())->toBe(0);

    Storage::disk('local')->delete('documenti/avviso.pdf');
    $this->actingAs($this->mario)->get(route('user.documenti.download', $this->avviso));
    expect(DocumentoLettura::query()->count())->toBe(0);
});

test('un documento caricato più di trenta giorni fa non è nuovo, aperto o no', function () {
    $this->avviso->forceFill(['created_at' => now()->subDays(31)])->saveQuietly();

    $pagina = dapProps($this, $this->mario, route('user.categorie-documenti.index'));
    expect($pagina['conteggi_menu']['documenti'])->toBe(0)
        ->and($pagina['nuovi'])->toBe([]);
});

test('le aperture si cancellano con il documento', function () {
    $this->actingAs($this->mario)->get(route('user.documenti.download', $this->avviso))->assertOk();
    expect(DocumentoLettura::query()->count())->toBe(1);

    $this->avviso->categorie()->detach();
    $this->avviso->condomini()->detach();
    $this->avviso->forceDelete();

    expect(DocumentoLettura::query()->count())->toBe(0);
});
