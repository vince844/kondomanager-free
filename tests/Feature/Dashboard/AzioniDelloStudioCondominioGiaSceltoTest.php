<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * «Azioni» nella dashboard dello studio (decisione 1469, Coda 1133): con un condominio scelto nel menu in alto, la pagina nuova lo ha già compilato.
 *
 * - La segnalazione, il documento e l'evento leggono `?condominio=<id>` e lo passano alla pagina come `condominio_gia_scelto`.
 * - La comunicazione lo sa già leggere, da `?condomini[]=<id>` (decisione 946): la dashboard usa quello.
 * - Il perimetro è quello della dashboard e di «Scrivi una comunicazione»: chi vede i condomini (`view` sul condominio) e solo un condominio di
 *   `CardElencoCondomini::baseVisibile`. Un condominio che chi scrive non vede, uno che non c'è o un valore che non è un numero intero positivo si
 *   ignorano: la pagina si apre vuota, come prima, e non dà errore.
 * - La persona e il fornitore si aprono vuoti: non hanno un campo del condominio.
 */

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\Condominio;
use App\Models\User;
use App\Services\Condomini\CardElencoCondomini;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Eloquent\Builder;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Role as RuoloSpatie;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    $this->withoutVite();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->aurora = Condominio::factory()->create(['nome' => 'Condominio Aurora']);
    $this->borea = Condominio::factory()->create(['nome' => 'Condominio Borea']);
    $this->admin = User::factory()->create(['email_verified_at' => now()]);
    $this->admin->assignRole(Role::AMMINISTRATORE->value);
});

dataset('pagine col condominio già scelto', [
    'la segnalazione' => ['admin.segnalazioni.create', 'segnalazioni/SegnalazioniNew'],
    'il documento' => ['admin.documenti.create', 'documenti/DocumentiNew'],
    "l'evento" => ['admin.eventi.create', 'eventi/EventiNew'],
]);

/** Solo questi condomini si vedono: il perimetro di chi scrive, come la prova dell'esportazione dei condomini (decisione 1466). */
function azioniStudioSoloQuesti(array $ids): void
{
    app()->instance(CardElencoCondomini::class, new class($ids) extends CardElencoCondomini
    {
        public function __construct(private array $ids) {}

        public function baseVisibile(User $user): Builder
        {
            return Condominio::query()->whereIn('condomini.id', $this->ids);
        }
    });
}

it('con il condominio scelto nella dashboard, la pagina nuova lo ha già', function (string $rotta, string $pagina) {
    $this->actingAs($this->admin)->get(route($rotta, ['condominio' => $this->borea->id]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->component($pagina)->where('condominio_gia_scelto', $this->borea->id)->etc());
})->with('pagine col condominio già scelto');

it('senza condominio, o con un valore che non torna, la pagina si apre vuota come prima, senza errori', function (string $rotta, string $pagina, string $caso) {
    $parametri = match ($caso) {
        'nessuno' => [],
        'uno che non c\'è' => ['condominio' => 999999],
        'lo zero' => ['condominio' => '0'],
        'un numero negativo' => ['condominio' => '-' . $this->borea->id],
        'con il segno più' => ['condominio' => '+' . $this->borea->id],
        'un testo' => ['condominio' => 'abc'],
        'con la virgola' => ['condominio' => $this->borea->id . '.0'],
        'una lista' => ['condominio' => [$this->borea->id]],
        'troppe cifre' => ['condominio' => str_repeat('9', 30)],
    };

    $this->actingAs($this->admin)->get(route($rotta, $parametri))
        ->assertOk()
        ->assertSessionHasNoErrors()
        ->assertInertia(fn (AssertableInertia $p) => $p->component($pagina)->where('condominio_gia_scelto', null)->etc());
})->with('pagine col condominio già scelto')->with([
    'nessuno', 'uno che non c\'è', 'lo zero', 'un numero negativo', 'con il segno più', 'un testo', 'con la virgola', 'una lista', 'troppe cifre',
]);

it('il perimetro: un condominio che chi scrive non vede si ignora e non si compila; quello che vede sì', function (string $rotta, string $pagina) {
    azioniStudioSoloQuesti([$this->aurora->id]);

    $this->actingAs($this->admin)->get(route($rotta, ['condominio' => $this->borea->id]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->component($pagina)->where('condominio_gia_scelto', null)->etc());

    $this->actingAs($this->admin)->get(route($rotta, ['condominio' => $this->aurora->id]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->component($pagina)->where('condominio_gia_scelto', $this->aurora->id)->etc());
})->with('pagine col condominio già scelto');

it('senza «Visualizza condomini» il condominio dell\'indirizzo si ignora, anche se esiste: la pagina si apre lo stesso', function (string $rotta, string $pagina) {
    RuoloSpatie::findByName(Role::COLLABORATORE->value, 'web')->revokePermissionTo(Permission::VIEW_CONDOMINI->value);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $chi = User::factory()->create(['email_verified_at' => now()]);
    $chi->assignRole(Role::COLLABORATORE->value);

    $this->actingAs($chi->fresh())->get(route($rotta, ['condominio' => $this->borea->id]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->component($pagina)->where('condominio_gia_scelto', null)->etc());
})->with('pagine col condominio già scelto');

it('la comunicazione, da `condomini[]`: il condominio scelto c\'è; fuori dal perimetro o senza «Visualizza condomini» si apre vuota', function () {
    $this->actingAs($this->admin)->get(route('admin.comunicazioni.create', ['condomini' => [$this->borea->id]]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->where('precompilata.condomini_ids', [$this->borea->id])->where('precompilata.anagrafiche', [])->etc());

    azioniStudioSoloQuesti([$this->aurora->id]);
    $this->actingAs($this->admin)->get(route('admin.comunicazioni.create', ['condomini' => [$this->borea->id]]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->where('precompilata', null)->etc());

    RuoloSpatie::findByName(Role::COLLABORATORE->value, 'web')->revokePermissionTo(Permission::VIEW_CONDOMINI->value);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $chi = User::factory()->create(['email_verified_at' => now()]);
    $chi->assignRole(Role::COLLABORATORE->value);
    $this->actingAs($chi->fresh())->get(route('admin.comunicazioni.create', ['condomini' => [$this->aurora->id]]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->where('precompilata', null)->etc());
});

it('la persona e il fornitore si aprono vuoti: il condominio dell\'indirizzo non cambia niente', function (string $rotta, string $pagina) {
    $this->actingAs($this->admin)->get(route($rotta, ['condominio' => $this->borea->id]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->component($pagina)->missing('condominio_gia_scelto')->etc());
})->with([
    'la persona' => ['admin.anagrafiche.create', 'anagrafiche/AnagraficheNew'],
    'il fornitore' => ['admin.fornitori.create', 'fornitori/FornitoriNew'],
]);
