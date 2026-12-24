<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # «Il mio profilo» e «Password e accesso» del portale (1.13.0-beta.5, tappa 11; decisioni 1474–1476, P15, P20)
 *
 * - Il profilo parla solo dell'account che chiede: la persona, «Come ti raggiunge lo studio» (il mezzo «proposto» vale come scelto, senza mezzo `null`;
 *   le due email delle rate unite con « e »), «La tua casa» con i millesimi della tabella di proprietà e la quota, «Per entrare», la sicurezza con
 *   l'ultimo accesso, le due richieste allo studio. `posizione_href` è nullo finché «La mia posizione» non c'è (tappa 13).
 * - «Password e accesso»: il minimo della password, i due passaggi con i loro indirizzi, la password recente, la finestra che si apre con `?attiva=1`.
 * - `profile.update` riporta il condòmino al profilo del portale e lo studio alla sua pagina.
 * - `two-factor.enable` dà le tre chiavi nuove e tiene le due vecchie; il codice sbagliato è un 422 in italiano, sotto il campo `code`.
 */

use App\Enums\Role;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Immobile;
use App\Models\Tabella;
use App\Models\TipologiaImmobile;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();
    $this->withoutVite();
});

function pprCondomino(string $email = 'cecilia@example.com', string $nome = 'Cecilia Angeli'): User
{
    $user = User::factory()->create(['name' => $nome, 'email' => $email, 'email_verified_at' => now()]);
    $user->assignRole(Role::UTENTE->value);

    return $user->fresh();
}

function pprUnita(Anagrafica $anagrafica, Condominio $palazzo, array $dati, string $ruolo): Immobile
{
    $immobile = Immobile::create(['condominio_id' => $palazzo->id, ...$dati]);
    $anagrafica->immobili()->attach($immobile->id, ['tipologia' => $ruolo, 'quota' => 100, 'attivo' => true, 'data_inizio' => '2020-01-01']);

    return $immobile;
}

function pprProps($test, User $user, string $rotta, array $parametri = [], array $sessione = []): array
{
    return $test->actingAs($user)->withSession($sessione)->get(route($rotta, $parametri))->assertOk()->viewData('page');
}

test('il profilo: la persona, come la raggiunge lo studio, la sua casa con i millesimi, per entrare, la sicurezza e le richieste', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-17 09:00:00', 'UTC'));
    $roma = Condominio::factory()->create(['nome' => 'Condominio Via Roma 12']);
    $altro = Condominio::factory()->create(['nome' => 'Condominio Vicino']);
    $user = pprCondomino();
    $user->forceFill(['created_at' => '2025-03-10 10:00:00', 'last_login_at' => '2026-12-16 09:30:00'])->save();
    $anagrafica = Anagrafica::create([
        'user_id' => $user->id, 'nome' => 'Cecilia Angeli', 'indirizzo' => 'Via Roma 12, Milano', 'email' => 'cecilia.rate@example.com',
        'email_secondaria' => 'cecilia.altra@example.com', 'pec' => 'cecilia@pec.example.com', 'mezzo_convocazione' => 'pec',
    ]);
    $anagrafica->condomini()->attach($roma->id);
    $abitazione = TipologiaImmobile::create(['nome' => 'Abitazione', 'categoria' => 'A/2']);
    $a = pprUnita($anagrafica, $roma, ['nome' => 'Appartamento', 'interno' => '4', 'tipologia_id' => $abitazione->id, 'piano' => '2'], 'proprietario');
    $b = pprUnita($anagrafica, $roma, ['nome' => 'Box 2', 'interno' => null, 'piano' => '0'], 'inquilino');
    $c = pprUnita($anagrafica, $roma, ['nome' => 'Soffitta', 'interno' => '9'], 'proprietario');
    // La tabella di proprietà del palazzo: 38,5 e 61,5 millesimi suoi, 900 di un vicino; la soffitta non c'è.
    $vicino = Immobile::create(['condominio_id' => $roma->id, 'nome' => 'Del vicino', 'interno' => '5']);
    $tabella = Tabella::query()->create(['condominio_id' => $roma->id, 'nome' => 'Proprietà', 'tipo' => 'standard', 'quota' => 'millesimi', 'numero_decimali' => 2, 'attiva' => true]);
    foreach ([$a->id => 38.5, $b->id => 61.5, $vicino->id => 900] as $immobile => $valore) {
        DB::table('quote_tabella')->insert(['tabella_id' => $tabella->id, 'immobile_id' => $immobile, 'valore' => $valore, 'created_at' => now(), 'updated_at' => now()]);
    }
    $roma->forceFill(['tabella_proprieta_id' => $tabella->id])->save();

    $pagina = pprProps($this, $user->fresh(), 'user.profilo');
    $p = $pagina['props'];

    expect($pagina['component'])->toBe('portale/profilo/Profilo')
        ->and($p['persona'])->toBe(['nome' => 'Cecilia Angeli', 'palazzi' => [['qualifica' => 'Proprietario e inquilino', 'palazzo' => 'Condominio Via Roma 12']],
            'nel_portale_dal' => '2025-03-10'])
        ->and($p['schede'])->toBe(['profilo' => route('user.profilo'), 'accesso' => route('user.profilo.accesso'), 'avvisi' => route('user.profilo.avvisi')])
        ->and($p['raggiunge'])->toBe([
            'convocazioni' => ['mezzo' => 'pec', 'indirizzo' => 'cecilia@pec.example.com'],
            'rate' => 'cecilia.rate@example.com e cecilia.altra@example.com',
            'portale' => 'cecilia@example.com',
            'correzione_href' => null,
        ])
        ->and($p['per_entrare'])->toBe(['nome' => 'Cecilia Angeli', 'email' => 'cecilia@example.com', 'salva_url' => route('profile.update')])
        ->and($p['sicurezza'])->toBe(['due_passaggi' => false, 'ultimo_accesso' => '2026-12-16 10:30',
            'due_passaggi_href' => route('user.profilo.accesso', ['attiva' => 1])])
        ->and($p['eliminazione'])->toBe(['manda_url' => route('user.profilo.eliminazione.store'), 'chiesta_il' => null, 'annulla_url' => null])
        ->and($p['correzione'])->toBe(['manda_url' => route('user.profilo.correzione.store'), 'aperta' => null, 'simulazione' => false])
        ->and($p['oggi'])->toBe('2026-12-17')
        ->and($p['conteggi'])->toBe(['assemblee' => 0, 'documenti' => 0])
        ->and($p['casa'])->toHaveCount(1)
        ->and($p['casa'][0]['palazzo']['id'])->toBe($roma->id)
        ->and($p['casa'][0]['posizione_href'])->toBe(route('user.posizione', ['condominio' => $roma->id]))
        ->and($p['casa'][0]['unita'])->toBe([
            ['id' => $a->id, 'nome' => 'Interno 4', 'descrizione' => 'abitazione · secondo piano', 'qualifica' => 'Proprietario', 'millesimi' => 38.5, 'quota' => 3.85],
            ['id' => $b->id, 'nome' => 'Box 2', 'descrizione' => 'piano terra', 'qualifica' => 'Inquilino', 'millesimi' => 61.5, 'quota' => 6.15],
            ['id' => $c->id, 'nome' => 'Interno 9', 'descrizione' => null, 'qualifica' => 'Proprietario', 'millesimi' => null, 'quota' => null],
        ]);
    // Niente del palazzo vicino né dell'unità del vicino.
    expect(json_encode($p))->not->toContain('Condominio Vicino')->not->toContain('Del vicino');
});

test('come la raggiunge lo studio: il mezzo proposto vale come scelto; senza un mezzo è nullo, e senza email per le rate anche', function () {
    $roma = Condominio::factory()->create();
    // Marta: nessun mezzo scelto, l'indirizzo c'è: la raccomandata proposta vale.
    $marta = pprCondomino('marta@example.com', 'Marta Acciaioli');
    Anagrafica::create(['user_id' => $marta->id, 'nome' => 'Marta Acciaioli', 'indirizzo' => 'Via Roma 12', 'email' => 'marta.rate@example.com'])
        ->condomini()->attach($roma->id);
    // Danilo: né PEC né indirizzo né email nell'anagrafica.
    $danilo = pprCondomino('danilo@example.com', 'Danilo Allegretti');
    Anagrafica::create(['user_id' => $danilo->id, 'nome' => 'Danilo Allegretti', 'indirizzo' => ''])->condomini()->attach($roma->id);
    // Senza anagrafica: niente da dire sulle convocazioni e sulle rate, il portale sì.
    $nuovo = pprCondomino('nuovo@example.com', 'Nuovo Arrivato');

    expect(pprProps($this, $marta->fresh(), 'user.profilo')['props']['raggiunge'])->toBe([
        'convocazioni' => ['mezzo' => 'raccomandata', 'indirizzo' => 'Via Roma 12'], 'rate' => 'marta.rate@example.com',
        'portale' => 'marta@example.com', 'correzione_href' => null,
    ])
        ->and(pprProps($this, $danilo->fresh(), 'user.profilo')['props']['raggiunge'])->toBe([
            'convocazioni' => ['mezzo' => null, 'indirizzo' => null], 'rate' => null, 'portale' => 'danilo@example.com', 'correzione_href' => null,
        ])
        ->and(pprProps($this, $nuovo, 'user.profilo')['props']['raggiunge'])->toBe([
            'convocazioni' => ['mezzo' => null, 'indirizzo' => null], 'rate' => null, 'portale' => 'nuovo@example.com', 'correzione_href' => null,
        ])
        ->and(pprProps($this, $nuovo, 'user.profilo')['props']['casa'])->toBe([]);
});

test('password e accesso: il minimo, i due passaggi con i loro indirizzi, la password recente e la finestra con ?attiva=1', function () {
    $user = pprCondomino();

    $p = pprProps($this, $user, 'user.profilo.accesso', ['attiva' => 1])['props'];
    expect($p['password_url'])->toBe(route('password.update'))
        ->and($p['minimo'])->toBe(10)
        ->and($p['due_passaggi'])->toBe([
            'attiva' => false, 'attiva_dal' => null, 'codici_rimasti' => 0, 'password_recente' => false,
            'password_url' => route('password.confirm.store'), 'prepara_url' => route('two-factor.enable'), 'conferma_url' => route('two-factor.confirm'),
            'codici_url' => route('two-factor.regenerate-recovery-codes'), 'disattiva_url' => route('two-factor.disable'),
        ])
        ->and($p['apri_attivazione'])->toBeTrue()
        ->and($p['schede']['accesso'])->toBe(route('user.profilo.accesso'));

    // Con la password ridigitata da poco, e senza `?attiva=1`.
    $p = pprProps($this, $user, 'user.profilo.accesso', [], ['auth.password_confirmed_at' => time()])['props'];
    expect($p['due_passaggi']['password_recente'])->toBeTrue()->and($p['apri_attivazione'])->toBeFalse();

    // A due passaggi attivi la finestra non si apre, e il giorno c'è.
    $user->forceFill(['two_factor_secret' => encrypt('ABCDEFGHIJKLMNOP'), 'two_factor_confirmed_at' => '2026-11-02 23:30:00'])->save();
    $p = pprProps($this, $user->fresh(), 'user.profilo.accesso', ['attiva' => 1])['props'];
    expect($p['due_passaggi']['attiva'])->toBeTrue()
        ->and($p['due_passaggi']['attiva_dal'])->toBe('2026-11-03')
        ->and($p['apri_attivazione'])->toBeFalse();
});

test('«Password e accesso» dice quanti codici di recupero restano, mai quali (Coda 1272)', function (array $restano) {
    $user = pprCondomino();
    $user->forceFill(['two_factor_secret' => encrypt('ABCDEFGHIJKLMNOP'), 'two_factor_confirmed_at' => '2026-11-02 23:30:00',
        'two_factor_recovery_codes' => encrypt(json_encode($restano))])->save();

    $p = pprProps($this, $user->fresh(), 'user.profilo.accesso')['props'];
    expect($p['due_passaggi']['codici_rimasti'])->toBe(count($restano));
    foreach ($restano as $codice) {
        expect(json_encode($p))->not->toContain($codice);
    }
})->with(['tutti e otto' => [['AAAA-1', 'AAAA-2', 'AAAA-3', 'AAAA-4', 'AAAA-5', 'AAAA-6', 'AAAA-7', 'AAAA-8']],
    'sei, dopo due accessi con un codice' => [['AAAA-3', 'AAAA-4', 'AAAA-5', 'AAAA-6', 'AAAA-7', 'AAAA-8']], 'uno' => [['AAAA-8']], 'nessuno' => [[]]]);

test('i codici che non si leggono più contano zero, e la pagina si apre (Coda 760)', function () {
    $user = pprCondomino();
    $user->forceFill(['two_factor_secret' => encrypt('ABCDEFGHIJKLMNOP'), 'two_factor_confirmed_at' => '2026-11-02 23:30:00', 'two_factor_recovery_codes' => 'illeggibile'])->save();
    expect(pprProps($this, $user->fresh(), 'user.profilo.accesso')['props']['due_passaggi']['codici_rimasti'])->toBe(0);
});

test('«Salva» di «Per entrare» riporta il condòmino al profilo del portale e lo studio alla sua pagina', function () {
    $condomino = pprCondomino();
    $this->actingAs($condomino)->patch(route('profile.update'), ['name' => 'Cecilia Maria Angeli', 'email' => $condomino->email])
        ->assertSessionHasNoErrors()->assertRedirect(route('user.profilo'));
    expect($condomino->fresh()->name)->toBe('Cecilia Maria Angeli');

    $collaboratore = User::factory()->create(['email' => 'paola@example.com', 'email_verified_at' => now()]);
    $collaboratore->assignRole(Role::COLLABORATORE->value);
    $this->actingAs($collaboratore)->patch(route('profile.update'), ['name' => 'Paola Studio', 'email' => $collaboratore->email])
        ->assertSessionHasNoErrors()->assertRedirect(route('profile.edit'));
});

test('«Prepara» dei due passaggi dà l\'immagine, la chiave e il collegamento, e tiene le due chiavi della pagina dello studio', function () {
    $user = pprCondomino();

    $risposta = $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])->postJson(route('two-factor.enable'))->assertOk();

    expect($risposta->json())->toHaveKeys(['qrCode', 'secret', 'qr_immagine', 'chiave', 'collegamento'])
        ->and($risposta->json('qr_immagine'))->toBe('data:image/svg+xml;base64,' . $risposta->json('qrCode'))
        ->and(base64_decode(substr($risposta->json('qr_immagine'), strlen('data:image/svg+xml;base64,'))))->toContain('<svg')
        ->and($risposta->json('chiave'))->toBe($risposta->json('secret'))
        ->and($risposta->json('collegamento'))->toStartWith('otpauth://totp/')->toContain('secret=' . $risposta->json('secret'))
        ->and(decrypt($user->fresh()->two_factor_secret))->toBe($risposta->json('secret'));
});

test('il codice sbagliato alla conferma dei due passaggi è un 422 in italiano, sotto il campo del codice', function () {
    $user = pprCondomino();
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])->postJson(route('two-factor.enable'))->assertOk();

    $this->actingAs($user->fresh())->withSession(['auth.password_confirmed_at' => time()])
        ->postJson(route('two-factor.confirm'), ['code' => '000000'])
        ->assertStatus(422)
        ->assertJsonPath('message', 'Il codice non è giusto, o è scaduto.')
        ->assertJsonPath('errors.code.0', 'Il codice non è giusto, o è scaduto.');
    expect($user->fresh()->two_factor_confirmed_at)->toBeNull();
});
