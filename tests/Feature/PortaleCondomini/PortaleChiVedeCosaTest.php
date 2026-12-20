<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # Chi vede che cosa nelle pagine del portale della tappa 11 (1.13.0-beta.5)
 *
 * Due condòmini nello stesso palazzo, uno dei due anche in un secondo; una collaboratrice dello studio.
 * - Nessuno vede i palazzi, le unità, i millesimi, le richieste o il profilo di un altro: né nella Casa, né nelle tre schede del profilo.
 * - Il palazzo di un altro nell'indirizzo è un 404, su ogni pagina del telaio, e la scelta in sessione non cambia.
 * - Le richieste non hanno un numero nell'indirizzo: si annulla solo la propria; il compito non si legge dal portale.
 * - La collaboratrice che apre il profilo del portale vede solo il suo account: nessuna casa, nessun palazzo, nessun dato di un condòmino.
 */

use App\Enums\Role;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Immobile;
use App\Models\Portale\RichiestaDalPortale;
use App\Models\Tabella;
use App\Models\User;
use App\Support\Portale\TelaioDelPortale;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();
    $this->withoutVite();

    $this->roma = Condominio::factory()->create(['nome' => 'Condominio Via Roma 12']);
    $this->pini = Condominio::factory()->create(['nome' => 'Condominio Via dei Pini 3']);
    $tabella = Tabella::query()->create(['condominio_id' => $this->roma->id, 'nome' => 'Proprietà', 'tipo' => 'standard', 'quota' => 'millesimi',
        'numero_decimali' => 2, 'attiva' => true]);
    $this->roma->forceFill(['tabella_proprieta_id' => $tabella->id])->save();

    // Marta: solo Via Roma, interno 4 con 120,25 millesimi.
    [$this->marta, $this->unitaMarta] = pcvPersona('marta@example.com', 'Marta Acciaioli', 'marta.pec@pec.example.com', [$this->roma], 'Interno quattro', '4');
    // Luigi: Via Roma (interno 9, 333,33 millesimi) e Via dei Pini.
    [$this->luigi, $this->unitaLuigi] = pcvPersona('luigi@example.com', 'Luigi Verdi', 'luigi.pec@pec.example.com', [$this->roma, $this->pini], 'Mansarda di Luigi', '9');
    foreach ([$this->unitaMarta->id => 120.25, $this->unitaLuigi->id => 333.33] as $immobile => $valore) {
        DB::table('quote_tabella')->insert(['tabella_id' => $tabella->id, 'immobile_id' => $immobile, 'valore' => $valore, 'created_at' => now(), 'updated_at' => now()]);
    }

    $this->paola = User::factory()->create(['name' => 'Paola Studio', 'email' => 'paola@example.com', 'email_verified_at' => now()]);
    $this->paola->assignRole(Role::COLLABORATORE->value);
});

/** @return array{0: User, 1: Immobile} */
function pcvPersona(string $email, string $nome, string $pec, array $palazzi, string $unita, string $interno): array
{
    $user = User::factory()->create(['name' => $nome, 'email' => $email, 'email_verified_at' => now()]);
    $user->assignRole(Role::UTENTE->value);
    $anagrafica = Anagrafica::create(['user_id' => $user->id, 'nome' => $nome, 'indirizzo' => 'Via Roma 12', 'pec' => $pec, 'mezzo_convocazione' => 'pec',
        'email' => 'rate.' . $email, 'telefono' => '+39 333 000' . $interno]);
    $anagrafica->condomini()->attach(array_map(fn (Condominio $c) => $c->id, $palazzi));
    $immobile = Immobile::create(['condominio_id' => $palazzi[0]->id, 'nome' => $unita, 'interno' => $interno]);
    $anagrafica->immobili()->attach($immobile->id, ['tipologia' => 'proprietario', 'quota' => 100, 'attivo' => true, 'data_inizio' => '2020-01-01']);

    return [$user->fresh(), $immobile];
}

function pcvTesto($test, User $chi, string $rotta, array $parametri = []): string
{
    return json_encode($test->actingAs($chi)->get(route($rotta, $parametri))->assertOk()->viewData('page')['props'], JSON_UNESCAPED_UNICODE);
}

test('le pagine di Marta non portano niente di Luigi: né il palazzo in più, né l\'unità, né i millesimi, né la sua richiesta', function () {
    // Luigi ha una richiesta di correzione aperta, con dati suoi.
    $this->actingAs($this->luigi)->post(route('user.profilo.correzione.store'), [
        'campi' => ['telefono'], 'condominio_id' => $this->roma->id, 'nuovo_telefono' => '+39 347 5550199', 'nota' => 'Il numero nuovo di Luigi',
    ])->assertSessionHasNoErrors();
    expect(RichiestaDalPortale::count())->toBe(1);

    foreach (['user.dashboard', 'user.profilo', 'user.profilo.accesso', 'user.profilo.avvisi'] as $rotta) {
        $testo = pcvTesto($this, $this->marta, $rotta);
        foreach (['Luigi', 'luigi@example.com', 'luigi.pec@pec.example.com', 'rate.luigi@example.com', 'Mansarda di Luigi', 'Via dei Pini 3', '333.33', '+39 347 5550199',
            'Il numero nuovo di Luigi'] as $di) {
            expect($testo)->not->toContain($di, "{$rotta}: {$di}");
        }
    }

    $p = $this->actingAs($this->marta)->get(route('user.profilo'))->viewData('page')['props'];
    expect(array_column($p['casa'][0]['unita'], 'id'))->toBe([$this->unitaMarta->id])
        ->and($p['casa'][0]['unita'][0]['millesimi'])->toBe(120.25)
        ->and($p['correzione']['aperta'])->toBeNull()
        ->and($p['eliminazione']['chiesta_il'])->toBeNull()
        ->and(array_column($p['persona']['palazzi'], 'palazzo'))->toBe(['Condominio Via Roma 12']);
});

test('il palazzo di un altro nell\'indirizzo è un 404 su ogni pagina del telaio, e la scelta in sessione resta quella di prima', function () {
    $this->actingAs($this->marta)->get(route('user.profilo', ['condominio' => $this->roma->id]))->assertOk();
    expect(session(TelaioDelPortale::SESSIONE))->toBe($this->roma->id);

    foreach (['user.dashboard', 'user.profilo', 'user.profilo.accesso', 'user.profilo.avvisi'] as $rotta) {
        $this->actingAs($this->marta)->get(route($rotta, ['condominio' => $this->pini->id]))->assertNotFound();
        expect(session(TelaioDelPortale::SESSIONE))->toBe($this->roma->id, $rotta);
    }
    // Luigi lo sceglie: è suo.
    $this->actingAs($this->luigi)->get(route('user.profilo', ['condominio' => $this->pini->id]))->assertOk();
});

test('una richiesta si annulla solo dalla persona che l\'ha fatta; il compito non si legge dal portale', function () {
    $this->actingAs($this->luigi)->post(route('user.profilo.eliminazione.store'), ['password' => 'password'])->assertSessionHasNoErrors();
    $r = RichiestaDalPortale::sole();

    // Marta non ha richieste: il suo «Annulla» non tocca quella di Luigi.
    $this->actingAs($this->marta)->delete(route('user.profilo.eliminazione.destroy'))->assertNotFound();
    expect($r->fresh()->stato)->toBe('in_attesa');
    // Le pagine dello studio con il compito non si aprono dal portale.
    $this->actingAs($this->marta)->get(route('admin.inbox'))->assertForbidden();
    $this->actingAs($this->marta)->get(route('admin.eventi.edit', $r->evento_id))->assertForbidden();
    $this->actingAs($this->marta)->get(route('user.eventi.edit', $r->evento_id))->assertForbidden();
});

test('la collaboratrice che apre il profilo del portale vede solo il suo account', function () {
    $p = $this->actingAs($this->paola)->get(route('user.profilo'))->assertOk()->viewData('page')['props'];

    expect($p['persona']['nome'])->toBe('Paola Studio')
        ->and($p['persona']['palazzi'])->toBe([])
        ->and($p['casa'])->toBe([])
        ->and($p['raggiunge'])->toBe(['convocazioni' => ['mezzo' => null, 'indirizzo' => null], 'rate' => null, 'portale' => 'paola@example.com',
            'correzione_href' => null])
        ->and($p['per_entrare']['email'])->toBe('paola@example.com');
    $testo = json_encode($p, JSON_UNESCAPED_UNICODE);
    foreach (['Marta', 'Luigi', 'Via Roma 12', 'Via dei Pini', '120.25', '333.33'] as $di) {
        expect($testo)->not->toContain($di);
    }
});
