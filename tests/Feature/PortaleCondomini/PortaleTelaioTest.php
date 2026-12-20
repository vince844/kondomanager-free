<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # Il telaio del portale (1.13.0-beta.5, tappa 11; decisioni 348, 1474, 1475)
 *
 * Ogni pagina del portale riceve i palazzi della persona, il palazzo scelto e i numeri del menu (`TelaioDelPortale`, middleware `portale.telaio`):
 * - i palazzi sono solo quelli dell'anagrafica collegata, per id, con la qualifica dei ruoli attivi uniti con «e» («Proprietario e inquilino»);
 * - `?condominio=` di un palazzo non suo risponde 404 e non cambia il palazzo tenuto in sessione; uno suo resta scelto anche dopo;
 * - un precaricamento di Inertia (`Purpose: prefetch`, il menu del palazzo della Casa) risponde per il palazzo chiesto ma non lo ricorda;
 * - un palazzo in sessione da cui la persona è stata scollegata non vale più: si ricade sul primo; senza palazzi `scelto` è `null`;
 * - le cinque pagine dello studio sull'account rimandano il condòmino al profilo del portale; un collaboratore le vede come prima (punto 32 del giro).
 */

use App\Enums\Role;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Immobile;
use App\Models\User;
use App\Support\Portale\TelaioDelPortale;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();
    $this->withoutVite();
});

function ptlCondomino(string $email = 'marta@example.com'): User
{
    $user = User::factory()->create(['name' => 'Marta Acciaioli', 'email' => $email, 'email_verified_at' => now()]);
    $user->assignRole(Role::UTENTE->value);

    return $user->fresh();
}

/** Un'unità nel palazzo, legata all'anagrafica con il ruolo dato. */
function ptlUnita(Anagrafica $anagrafica, Condominio $palazzo, string $interno, string $ruolo, bool $attiva = true): Immobile
{
    $immobile = Immobile::create(['condominio_id' => $palazzo->id, 'nome' => 'Immobile ' . $interno, 'interno' => $interno]);
    $anagrafica->immobili()->attach($immobile->id, [
        'tipologia' => $ruolo, 'quota' => 100, 'attivo' => $attiva, 'data_inizio' => '2020-01-01', 'data_fine' => $attiva ? null : '2024-12-31',
    ]);

    return $immobile;
}

function ptlProps($test, User $user, string $indirizzo): array
{
    return $test->actingAs($user)->get($indirizzo)->assertOk()->viewData('page')['props'];
}

test('i palazzi sono solo quelli della persona, per id, con la qualifica dei ruoli attivi uniti con «e»; i numeri del menu sono zero', function () {
    $estraneo = Condominio::factory()->create(['nome' => 'Condominio Estraneo']);
    $zefiro = Condominio::factory()->create(['nome' => 'Condominio Zefiro']);
    $aurora = Condominio::factory()->create(['nome' => 'Condominio Aurora']);
    $user = ptlCondomino();
    $anagrafica = Anagrafica::create(['user_id' => $user->id, 'nome' => 'Marta Acciaioli', 'indirizzo' => 'Via Roma 1']);
    $anagrafica->condomini()->attach([$aurora->id, $zefiro->id]);
    // Aurora: inquilino in 1B, proprietario in 1A e 1C (il caso di Marta); Zefiro: usufruttuario, nudo proprietario, e un'unità chiusa da inquilino.
    ptlUnita($anagrafica, $aurora, '1B', 'inquilino');
    ptlUnita($anagrafica, $aurora, '1A', 'proprietario');
    ptlUnita($anagrafica, $aurora, '1C', 'proprietario');
    ptlUnita($anagrafica, $zefiro, '2', 'usufruttuario');
    ptlUnita($anagrafica, $zefiro, '3', 'nuda_proprietario');
    ptlUnita($anagrafica, $zefiro, '4', 'inquilino', false);

    $props = ptlProps($this, $user->fresh(), route('user.dashboard'));

    expect(array_map(fn ($p) => [$p['id'], $p['nome'], $p['qualifica']], $props['palazzi']))->toBe([
        [$zefiro->id, 'Condominio Zefiro', 'Nudo proprietario e usufruttuario'],
        [$aurora->id, 'Condominio Aurora', 'Proprietario e inquilino'],
    ])
        ->and($props['palazzi'][0])->toMatchArray(['disponibile' => false, 'motivo' => 'spenta', 'riepilogo' => null])
        ->and($props['scelto'])->toBe($zefiro->id)
        ->and($props['conteggi'])->toBe(['assemblee' => 0, 'documenti' => 0])
        ->and(json_encode($props))->not->toContain('Condominio Estraneo');
});

test('la qualifica: una parola per ruolo, una volta sola, nell\'ordine proprietario, nudo proprietario, usufruttuario, inquilino', function () {
    expect(TelaioDelPortale::qualifica(['inquilino', 'proprietario', 'inquilino']))->toBe('Proprietario e inquilino')
        ->and(TelaioDelPortale::qualifica(['inquilino', 'usufruttuario', 'nuda_proprietario', 'proprietario']))
        ->toBe('Proprietario, nudo proprietario, usufruttuario e inquilino')
        ->and(TelaioDelPortale::qualifica(['proprietario']))->toBe('Proprietario')
        ->and(TelaioDelPortale::qualifica([]))->toBeNull();
});

test('un palazzo non suo nell\'indirizzo risponde 404 e non cambia il palazzo scelto; uno suo resta scelto anche dopo', function () {
    [$primo, $secondo, $altrui] = Condominio::factory()->count(3)->create()->all();
    $user = ptlCondomino();
    $anagrafica = Anagrafica::create(['user_id' => $user->id, 'nome' => 'Marta Acciaioli', 'indirizzo' => 'Via Roma 1']);
    $anagrafica->condomini()->attach([$primo->id, $secondo->id]);
    $user = $user->fresh();

    // Il secondo, scelto dall'indirizzo, resta in sessione.
    expect(ptlProps($this, $user, route('user.dashboard', ['condominio' => $secondo->id]))['scelto'])->toBe($secondo->id)
        ->and(session(TelaioDelPortale::SESSIONE))->toBe($secondo->id)
        ->and(ptlProps($this, $user, route('user.dashboard'))['scelto'])->toBe($secondo->id);

    // Un palazzo che esiste ma non è suo, uno che non esiste, un valore che non è un numero: 404, e la sessione non cambia.
    foreach ([$altrui->id, 999999, 'abc'] as $chiesto) {
        $this->actingAs($user)->get(route('user.dashboard', ['condominio' => $chiesto]))->assertNotFound();
        $this->actingAs($user)->get(route('user.profilo', ['condominio' => $chiesto]))->assertNotFound();
        expect(session(TelaioDelPortale::SESSIONE))->toBe($secondo->id);
    }
    expect(ptlProps($this, $user, route('user.dashboard'))['scelto'])->toBe($secondo->id);
});

test('un precaricamento della Casa di un altro palazzo risponde per quel palazzo ma non lo ricorda', function () {
    [$primo, $secondo] = Condominio::factory()->count(2)->create()->all();
    $user = ptlCondomino();
    $anagrafica = Anagrafica::create(['user_id' => $user->id, 'nome' => 'Marta Acciaioli', 'indirizzo' => 'Via Roma 1']);
    $anagrafica->condomini()->attach([$primo->id, $secondo->id]);
    $user = $user->fresh();

    // Il menu della Casa prepara il secondo palazzo al passaggio del mouse: la risposta è sua, la sessione resta sul primo.
    expect(ptlProps($this, $user, route('user.dashboard', ['condominio' => $primo->id]))['scelto'])->toBe($primo->id);
    $precaricata = $this->actingAs($user)->withHeaders(['Purpose' => 'prefetch'])
        ->get(route('user.dashboard', ['condominio' => $secondo->id]))->assertOk()->viewData('page')['props'];
    expect($precaricata['scelto'])->toBe($secondo->id)
        ->and(session(TelaioDelPortale::SESSIONE))->toBe($primo->id)
        ->and(ptlProps($this, $user, route('user.dashboard'))['scelto'])->toBe($primo->id);

    // Un palazzo non suo resta un 404 anche precaricato.
    $this->actingAs($user)->withHeaders(['Purpose' => 'prefetch'])
        ->get(route('user.dashboard', ['condominio' => 999999]))->assertNotFound();
});

test('il palazzo in sessione da cui la persona è stata scollegata non vale più: si ricade sul primo', function () {
    [$primo, $secondo] = Condominio::factory()->count(2)->create()->all();
    $user = ptlCondomino();
    $anagrafica = Anagrafica::create(['user_id' => $user->id, 'nome' => 'Marta Acciaioli', 'indirizzo' => 'Via Roma 1']);
    $anagrafica->condomini()->attach([$primo->id, $secondo->id]);

    expect(ptlProps($this, $user->fresh(), route('user.dashboard', ['condominio' => $secondo->id]))['scelto'])->toBe($secondo->id);

    $anagrafica->condomini()->detach($secondo->id);
    $props = ptlProps($this, $user->fresh(), route('user.dashboard'));

    expect($props['scelto'])->toBe($primo->id)
        ->and(array_column($props['palazzi'], 'id'))->toBe([$primo->id]);
    // E l'indirizzo con il palazzo di prima è un 404.
    $this->actingAs($user->fresh())->get(route('user.dashboard', ['condominio' => $secondo->id]))->assertNotFound();
});

test('senza palazzi il profilo si apre con scelto nullo e nessun palazzo, anche senza anagrafica', function () {
    $senzaAnagrafica = ptlCondomino('nuovo@example.com');
    $props = ptlProps($this, $senzaAnagrafica, route('user.profilo'));
    expect($props['palazzi'])->toBe([])->and($props['scelto'])->toBeNull()->and($props['conteggi'])->toBe(['assemblee' => 0, 'documenti' => 0]);

    $scollegato = ptlCondomino('scollegato@example.com');
    Anagrafica::create(['user_id' => $scollegato->id, 'nome' => 'Danilo Allegretti', 'indirizzo' => 'Via Verdi 2']);
    $props = ptlProps($this, $scollegato->fresh(), route('user.profilo'));
    expect($props['palazzi'])->toBe([])->and($props['scelto'])->toBeNull();
});

test('il condòmino che apre le cinque pagine dello studio sull\'account va alle pagine del portale; un collaboratore le vede come prima', function () {
    $condomino = ptlCondomino();
    $collaboratore = User::factory()->create(['email' => 'paola@example.com', 'email_verified_at' => now()]);
    $collaboratore->assignRole(Role::COLLABORATORE->value);
    Anagrafica::create(['user_id' => $collaboratore->id, 'nome' => 'Paola Studio', 'indirizzo' => 'Via Studio 1']);
    $rimandi = [
        'profile.edit' => 'user.profilo',
        'password.edit' => 'user.profilo.accesso',
        'two-factor.show' => 'user.profilo.accesso',
        'appearance' => 'user.profilo',
        'user.settings.notifications.index' => 'user.profilo.avvisi',
    ];

    foreach ($rimandi as $studio => $portale) {
        $this->actingAs($condomino)->withSession(['auth.password_confirmed_at' => time()])->get(route($studio))
            ->assertRedirect(route($portale));
        $this->actingAs($collaboratore->fresh())->withSession(['auth.password_confirmed_at' => time()])->get(route($studio))->assertOk();
    }
});

test('la voce «La mia posizione» ha la sua rotta dalla tappa 13; quella delle assemblee dalla 15', function () {
    expect(Route::has('user.posizione'))->toBeTrue()
        ->and(Route::has('user.assemblee.index'))->toBeTrue()
        ->and(Route::has('user.profilo'))->toBeTrue()
        ->and(Route::has('user.profilo.accesso'))->toBeTrue()
        ->and(Route::has('user.profilo.avvisi'))->toBeTrue();
});
