<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # La Casa del portale nella tappa 11 (1.13.0-beta.5; decisioni 1474, 1475; S1)
 *
 * `user.dashboard` rende `portale/Casa` nella forma `PaginaCasa` delle pagine nuove:
 * - il saluto con la prima parola del nome dell'account; il sottotitolo con il palazzo scelto, le unità attive della persona in quel palazzo
 *   («Scala B, interno 4», «Interno 7», «Box 2») e la qualifica («Proprietario e inquilino»);
 * - i riquadri delle tappe 13 e 14 arrivano `null` o vuoti; quelli della tappa 12, senza niente da mostrare, elenchi vuoti (le righe sono in
 *   `PortaleCasaRiquadriTest`), e le linguette con il numero zero: nessun dato di un vicino o di un altro palazzo;
 * - il palazzo scelto dall'indirizzo cambia il sottotitolo; uno non suo è un 404.
 */

use App\Enums\Role;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Immobile;
use App\Models\Scala;
use App\Models\TipologiaImmobile;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();
    $this->withoutVite();
});

function pcsCondomino(string $nome = 'Marta Acciaioli', string $email = 'marta@example.com'): User
{
    $user = User::factory()->create(['name' => $nome, 'email' => $email, 'email_verified_at' => now()]);
    $user->assignRole(Role::UTENTE->value);

    return $user->fresh();
}

function pcsUnita(Anagrafica $anagrafica, Condominio $palazzo, array $dati, string $ruolo, bool $attiva = true): Immobile
{
    $immobile = Immobile::create(['condominio_id' => $palazzo->id, ...$dati]);
    $anagrafica->immobili()->attach($immobile->id, [
        'tipologia' => $ruolo, 'quota' => 100, 'attivo' => $attiva, 'data_inizio' => '2020-01-01', 'data_fine' => $attiva ? null : '2024-12-31',
    ]);

    return $immobile;
}

test('la Casa ha la forma della pagina nuova: il saluto, il sottotitolo, il telaio e i riquadri vuoti', function () {
    $roma = Condominio::factory()->create(['nome' => 'Condominio Via Roma 12']);
    $user = pcsCondomino('  Marta Elena Acciaioli ');
    $anagrafica = Anagrafica::create(['user_id' => $user->id, 'nome' => 'Marta Acciaioli', 'indirizzo' => 'Via Roma 12']);
    $anagrafica->condomini()->attach($roma->id);
    $scalaB = Scala::create(['condominio_id' => $roma->id, 'name' => 'B']);
    $box = TipologiaImmobile::create(['nome' => 'Box', 'categoria' => 'C/6']);
    pcsUnita($anagrafica, $roma, ['nome' => 'Appartamento', 'interno' => '4', 'scala_id' => $scalaB->id], 'proprietario');
    pcsUnita($anagrafica, $roma, ['nome' => 'Box 2', 'interno' => null, 'tipologia_id' => $box->id], 'inquilino');
    pcsUnita($anagrafica, $roma, ['nome' => 'Cantina', 'interno' => '7'], 'proprietario');
    // Un'unità chiusa non entra nel sottotitolo.
    pcsUnita($anagrafica, $roma, ['nome' => 'Vecchio box', 'interno' => '9'], 'inquilino', false);

    $pagina = $this->actingAs($user->fresh())->get(route('user.dashboard'))->assertOk()->viewData('page');
    $props = $pagina['props'];

    expect($pagina['component'])->toBe('portale/Casa')
        ->and($props)->toHaveKeys(['saluto', 'sottotitolo', 'palazzi', 'scelto', 'da_fare', 'situazione', 'anno', 'ultimo_versamento', 'rate_grafico',
            'oggi', 'prossima_assemblea', 'bacheca', 'segnalazioni', 'agenda', 'documenti', 'linguette', 'conteggi'])
        ->and($props['saluto'])->toBe('Buongiorno, Marta')
        ->and($props['sottotitolo'])->toBe('Condominio Via Roma 12 · Scala B, interno 4, Box 2 e Interno 7 · Proprietario e inquilino')
        ->and($props['scelto'])->toBe($roma->id)
        ->and($props['situazione'])->toBe(['id' => $roma->id, 'nome' => 'Condominio Via Roma 12', 'qualifica' => 'Proprietario e inquilino',
            'disponibile' => false, 'motivo' => 'spenta', 'riepilogo' => null])
        ->and($props['da_fare'])->toBe([])
        ->and($props['rate_grafico'])->toBe([])
        ->and($props['oggi'])->toBe(\App\Helpers\DateHelper::oggiUtente())
        ->and($props['conteggi'])->toBe(['assemblee' => 0, 'documenti' => 0])
        // Le linguette ci sono tutte e quattro, con il numero zero (tappa 14; i numeri sono in `PortaleCasaLinguetteTest`).
        ->and($props['linguette'])->toBe(['bacheca' => 0, 'segnalazioni' => 0, 'agenda' => 0, 'documenti' => 0]);
    // Le cifre e la prossima assemblea arrivano con le tappe 13 e 14: `null`. La bacheca, le segnalazioni, l'agenda e i documenti (tappa 12) sono
    // elenchi, vuoti se non c'è niente: `null` solo senza il permesso (decisione 1493, `PortaleCasaRiquadriTest`).
    foreach (['anno', 'ultimo_versamento', 'prossima_assemblea'] as $vuoto) {
        expect($props[$vuoto])->toBeNull($vuoto);
    }
    foreach (['bacheca', 'segnalazioni', 'agenda', 'documenti'] as $vuoto) {
        expect($props[$vuoto])->toBe([], $vuoto);
    }
});

test('il palazzo scelto dall\'indirizzo cambia il sottotitolo; un palazzo non suo è un 404', function () {
    [$aurora, $zefiro, $altrui] = Condominio::factory()->count(3)->create()->all();
    $aurora->update(['nome' => 'Condominio Aurora']);
    $zefiro->update(['nome' => 'Condominio Zefiro']);
    $user = pcsCondomino();
    $anagrafica = Anagrafica::create(['user_id' => $user->id, 'nome' => 'Marta Acciaioli', 'indirizzo' => 'Via Roma 1']);
    $anagrafica->condomini()->attach([$aurora->id, $zefiro->id]);
    pcsUnita($anagrafica, $aurora, ['nome' => 'Immobile 1A', 'interno' => '1A'], 'proprietario');
    pcsUnita($anagrafica, $zefiro, ['nome' => 'Immobile 3', 'interno' => '3'], 'usufruttuario');
    $user = $user->fresh();

    expect($this->actingAs($user)->get(route('user.dashboard'))->viewData('page')['props']['sottotitolo'])
        ->toBe('Condominio Aurora · Interno 1A · Proprietario')
        ->and($this->actingAs($user)->get(route('user.dashboard', ['condominio' => $zefiro->id]))->viewData('page')['props']['sottotitolo'])
        ->toBe('Condominio Zefiro · Interno 3 · Usufruttuario');

    $this->actingAs($user)->get(route('user.dashboard', ['condominio' => $altrui->id]))->assertNotFound();
});

test('la scala chiamata «Scala A» nello studio non ripete la parola: «Scala A, interno 1C»', function () {
    $roma = Condominio::factory()->create(['nome' => 'Via Roma 12']);
    $nomi = collect(['Scala A', 'scala 2', 'B', 'Scala'])->map(function (string $nome, int $i) use ($roma) {
        $scala = Scala::create(['condominio_id' => $roma->id, 'name' => $nome]);
        $unita = Immobile::create(['condominio_id' => $roma->id, 'nome' => 'Appartamento', 'interno' => '1C', 'scala_id' => $scala->id]);

        return \App\Support\Portale\TelaioDelPortale::nomeUnita($unita->fresh());
    })->all();

    expect($nomi)->toBe(['Scala A, interno 1C', 'Scala 2, interno 1C', 'Scala B, interno 1C', 'Interno 1C']);
});

test('un palazzo senza unità attive della persona: il sottotitolo è il solo nome', function () {
    $roma = Condominio::factory()->create(['nome' => 'Via Roma 12']);
    $user = pcsCondomino('Ugo');
    Anagrafica::create(['user_id' => $user->id, 'nome' => 'Ugo Bianchi', 'indirizzo' => 'Via Roma 12'])->condomini()->attach($roma->id);

    $props = $this->actingAs($user->fresh())->get(route('user.dashboard'))->assertOk()->viewData('page')['props'];

    expect($props['saluto'])->toBe('Buongiorno, Ugo')
        ->and($props['sottotitolo'])->toBe('Via Roma 12')
        ->and($props['situazione']['qualifica'])->toBeNull();
});

test('chi ha un\'anagrafica senza palazzi va a «Benvenuto» dalla Casa (decisione 987)', function () {
    $user = pcsCondomino();
    Anagrafica::create(['user_id' => $user->id, 'nome' => 'Marta Acciaioli', 'indirizzo' => 'Via Roma 1']);

    $this->actingAs($user->fresh())->get(route('user.dashboard'))->assertRedirect(route('user.anagrafiche.create'));
});
