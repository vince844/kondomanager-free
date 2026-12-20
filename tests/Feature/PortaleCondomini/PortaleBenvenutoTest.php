<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # «Benvenuto» con i dati veri (la 986 e la 987 del registro delle decisioni)
 *
 * La pagina di chi è entrato e non è ancora collegato a un condominio prende il posto del modulo di prima
 * (`anagrafiche/UserAnagraficaNew`), allo stesso indirizzo e con la stessa richiesta:
 * - senza anagrafica, la pagina propone il nome dell'account e i tre passi;
 * - chi arriva da un invito accettato legge il nome dei palazzi al posto dei tre passi, e il salvataggio lo porta alla Casa;
 * - chi si è registrato da solo salva, resta su «Benvenuto» con il giorno del salvataggio, e ci torna a ogni ingresso (la Casa)
 *   finché lo studio non lo collega; le altre pagine restano aperte, come per chi è stato scollegato da un palazzo; un secondo
 *   salvataggio cambia solo i campi della pagina;
 * - chi è stato scollegato da un palazzo legge i palazzi di prima, presi dalle sue unità anche chiuse (la 988);
 * - l'indirizzo di residenza è obbligatorio;
 * - chi è già collegato non vede più la pagina, e il salvataggio gli è rifiutato (la Coda 201 del core, unita con la 1.12.0);
 * - chi è stato scollegato salva i suoi dati, ma l'invito di allora non lo ricollega: i condomini dell'invito valgono alla creazione.
 */

use App\Enums\Role;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Immobile;
use App\Models\Invito;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();
    $this->withoutVite();
});

function benvenutoCondomino(string $email = 'mario.rossi@example.com'): User
{
    $user = User::factory()->create(['name' => 'Mario Rossi', 'email' => $email, 'email_verified_at' => now()]);
    $user->assignRole(Role::UTENTE->value);

    return $user->fresh();
}

function benvenutoDati(array $altri = []): array
{
    return [
        'nome' => 'Mario Rossi', 'indirizzo' => 'Via Roma 1, Milano', 'codice_fiscale' => 'RSSMRA80A01F205X',
        'cellulare' => '+39 333 1234567', 'pec' => null, 'tipologia_documento' => 'id_card', 'numero_documento' => 'CA12345AB',
        'scadenza_documento' => now()->addYears(3)->toDateString(), ...$altri,
    ];
}

function benvenutoInvitoAccettato(string $email, array $codici): Invito
{
    return Invito::create([
        'email' => $email, 'building_codes' => $codici, 'expires_at' => now()->addDays(Invito::GIORNI_DI_VALIDITA), 'accepted_at' => now(),
    ]);
}

test('senza anagrafica la pagina è «Benvenuto», con il nome dell\'account e i tre passi', function () {
    $user = benvenutoCondomino();

    $pagina = $this->actingAs($user)->get(route('user.anagrafiche.create'))->assertOk()->viewData('page');

    expect($pagina['component'])->toBe('portale/Benvenuto')
        ->and($pagina['props']['nome_breve'])->toBe('Mario')
        ->and($pagina['props']['email'])->toBe('mario.rossi@example.com')
        ->and($pagina['props']['dati']['nome'])->toBe('Mario Rossi')
        ->and($pagina['props']['dati']['indirizzo'])->toBeNull()
        ->and($pagina['props']['salva_url'])->toBe(route('user.anagrafiche.store'))
        ->and($pagina['props']['salvati_il'])->toBeNull()
        ->and($pagina['props']['invito_per'])->toBe([]);
});

test('chi arriva da un invito accettato legge il nome dei palazzi dell\'invito', function () {
    Condominio::factory()->create(['nome' => 'Condominio Zefiro', 'codice_identificativo' => 'ZEF001']);
    Condominio::factory()->create(['nome' => 'Condominio Aurora', 'codice_identificativo' => 'AUR001']);
    Condominio::factory()->create(['nome' => 'Condominio Estraneo', 'codice_identificativo' => 'EST001']);
    $user = benvenutoCondomino();
    benvenutoInvitoAccettato($user->email, ['ZEF001', 'AUR001']);

    $pagina = $this->actingAs($user)->get(route('user.anagrafiche.create'))->assertOk()->viewData('page');

    expect($pagina['props']['invito_per'])->toBe(['Condominio Aurora', 'Condominio Zefiro']);
});

test('con l\'invito, il salvataggio crea l\'anagrafica con l\'indirizzo, la collega ai palazzi dell\'invito e porta alla Casa', function () {
    $condominio = Condominio::factory()->create(['codice_identificativo' => 'ABC123']);
    $user = benvenutoCondomino();
    benvenutoInvitoAccettato($user->email, ['ABC123']);

    $this->actingAs($user)->post(route('user.anagrafiche.store'), benvenutoDati())
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('user.dashboard'));

    $anagrafica = $user->fresh()->anagrafica;
    expect($anagrafica->indirizzo)->toBe('Via Roma 1, Milano')
        ->and($anagrafica->codice_fiscale)->toBe('RSSMRA80A01F205X')
        ->and($anagrafica->condomini->pluck('id')->all())->toBe([$condominio->id]);

    // Collegato, la pagina non si vede più: si va alla Casa.
    $this->actingAs($user->fresh())->get(route('user.anagrafiche.create'))->assertRedirect(route('user.dashboard'));
});

test('senza invito il salvataggio resta su «Benvenuto» con il giorno; un secondo salvataggio cambia solo i campi della pagina', function () {
    $user = benvenutoCondomino();

    $this->actingAs($user)->post(route('user.anagrafiche.store'), benvenutoDati())
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('user.anagrafiche.create'))
        ->assertSessionHas('message', ['type' => 'success', 'message' => __('portale.benvenuto.dati.salvati_avviso')]);

    $anagrafica = $user->fresh()->anagrafica;
    expect($anagrafica)->not->toBeNull()->and($anagrafica->condomini()->exists())->toBeFalse();

    // Lo studio ha scritto una nota sull'anagrafica: il secondo salvataggio non la tocca.
    $anagrafica->update(['note' => 'Scritta dallo studio']);

    $this->actingAs($user->fresh())->post(route('user.anagrafiche.store'), benvenutoDati(['indirizzo' => 'Via Verdi 2, Milano', 'cellulare' => null]))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('user.anagrafiche.create'));

    $dopo = $anagrafica->fresh();
    expect(Anagrafica::where('user_id', $user->id)->count())->toBe(1)
        ->and($dopo->indirizzo)->toBe('Via Verdi 2, Milano')
        ->and($dopo->cellulare)->toBeNull()
        ->and($dopo->note)->toBe('Scritta dallo studio');

    $pagina = $this->actingAs($user->fresh())->get(route('user.anagrafiche.create'))->assertOk()->viewData('page');
    expect($pagina['props']['dati']['indirizzo'])->toBe('Via Verdi 2, Milano')
        ->and($pagina['props']['salvati_il'])->toBe(now()->toDateString());
});

test('chi è stato scollegato salva i suoi dati e resta su «Benvenuto»: l\'invito di allora non lo ricollega; chi è collegato riceve il rifiuto', function () {
    $aurora = Condominio::factory()->create(['nome' => 'Condominio Aurora']);
    $user = benvenutoCondomino();
    benvenutoInvitoAccettato($user->email, [$aurora->codice_identificativo]);

    // L'invito di allora lo ha collegato ad Aurora; poi lo studio lo ha scollegato.
    $this->actingAs($user)->post(route('user.anagrafiche.store'), benvenutoDati())->assertRedirect(route('user.dashboard'));
    $anagrafica = $user->fresh()->anagrafica;
    expect($anagrafica->condomini->pluck('id')->all())->toBe([$aurora->id]);

    $this->actingAs($user->fresh())->post(route('user.anagrafiche.store'), benvenutoDati(['indirizzo' => 'Via Verdi 2, Milano']))->assertForbidden();
    expect($anagrafica->fresh()->indirizzo)->toBe('Via Roma 1, Milano');

    $anagrafica->condomini()->detach();

    $this->actingAs($user->fresh())->post(route('user.anagrafiche.store'), benvenutoDati(['indirizzo' => 'Via Verdi 2, Milano']))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('user.anagrafiche.create'));

    expect(Anagrafica::where('user_id', $user->id)->count())->toBe(1)
        ->and($anagrafica->fresh()->indirizzo)->toBe('Via Verdi 2, Milano')
        ->and($anagrafica->fresh()->condomini()->exists())->toBeFalse();
});

test('chi è stato scollegato da un palazzo legge i palazzi delle sue unità, anche chiuse; chi è nuovo no (la 988)', function () {
    $aurora = Condominio::factory()->create(['nome' => 'Condominio Aurora']);
    $user = benvenutoCondomino();
    $anagrafica = Anagrafica::create(['user_id' => $user->id, 'nome' => 'Mario Rossi', 'indirizzo' => 'Via Roma 1, Milano']);
    // `Immobile` non ha una factory: si crea a mano, come negli altri test del gestionale.
    $immobile = Immobile::create(['condominio_id' => $aurora->id, 'nome' => 'Interno 3', 'descrizione' => 'Appartamento', 'interno' => '3']);
    $anagrafica->immobili()->attach($immobile->id, [
        'tipologia' => 'proprietario', 'quota' => 100, 'attivo' => false, 'data_inizio' => '2020-01-01', 'data_fine' => '2026-06-30',
    ]);

    $pagina = $this->actingAs($user->fresh())->get(route('user.anagrafiche.create'))->assertOk()->viewData('page');
    expect($pagina['props']['scollegato_da'])->toBe(['Condominio Aurora'])
        ->and($pagina['props']['agenda_href'])->toBe(route('user.eventi.index'));

    $nuovo = benvenutoCondomino('nuovo@example.com');
    $pagina = $this->actingAs($nuovo)->get(route('user.anagrafiche.create'))->assertOk()->viewData('page');
    expect($pagina['props']['scollegato_da'])->toBe([]);
});

test('l\'indirizzo di residenza è obbligatorio', function () {
    $user = benvenutoCondomino();

    $this->actingAs($user)->post(route('user.anagrafiche.store'), benvenutoDati(['indirizzo' => '']))
        ->assertSessionHasErrors('indirizzo');

    expect($user->fresh()->anagrafica)->toBeNull();
});

test('il condòmino con l\'anagrafica non collegata entra su «Benvenuto»: la Casa lo rimanda, le altre pagine no; il fornitore passa come prima', function () {
    $condomino = benvenutoCondomino();
    Anagrafica::create(['user_id' => $condomino->id, 'nome' => 'Mario Rossi', 'indirizzo' => 'Via Roma 1, Milano']);

    $this->actingAs($condomino->fresh())->get(route('user.dashboard'))->assertRedirect(route('user.anagrafiche.create'));
    // Chi è stato scollegato da un palazzo segnala ancora il pagamento delle sue rate e corregge le sue segnalazioni: le altre pagine restano.
    $this->actingAs($condomino->fresh())->get(route('user.segnalazioni.index'))->assertOk();

    $fornitore = User::factory()->create(['email_verified_at' => now()]);
    $fornitore->assignRole(Role::FORNITORE->value);
    Anagrafica::create(['user_id' => $fornitore->id, 'nome' => 'Idraulica Bianchi', 'indirizzo' => 'Via Po 3, Torino']);

    $this->actingAs($fornitore->fresh())->get(route('user.segnalazioni.index'))->assertOk();
});
