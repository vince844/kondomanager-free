<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # I codici di recupero dello studio si vedono una volta (1.13.0-beta.6, Coda 1184, decisione 1590)
 *
 * Il caso: Marco scrive la password alle 9:00, apre «Sicurezza 2FA» e va in riunione con il computer acceso. Alle 12:00 chi passa non trova i codici di
 * recupero né nella pagina né nel suo sorgente: la pagina sa solo quanti ne restano. I codici arrivano nella risposta della conferma (all'attivazione) e
 * di «Nuovi codici di recupero», come nel portale, e la pagina li tiene finché non la si lascia.
 *
 * - la pagina, aperta dal browser (l'HTML intero) o come visita Inertia, non ha nessuno degli otto codici e ha il loro numero;
 * - il numero segue i codici usati alla sfida; è 0 senza verifica o con i codici che non si leggono più (Coda 760);
 * - la conferma e «Nuovi codici di recupero» rendono ancora i codici nel JSON, e la pagina riaperta dopo non li ha.
 *
 * Che cosa non copre: la pagina a video (`resources/js/pages/settings/TwoFactor.test.ts`); la conferma della password scaduta
 * (`ConfermaPasswordNellaPaginaTest.php`); il portale, che ha la sua finestra e non legge questa pagina.
 */

use App\Enums\Role;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use PragmaRX\Google2FA\Google2FA;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();
    $this->withoutVite();
});

/** Gli otto codici di Marco, noti: si cercano nella pagina. */
function cr6Codici(): array
{
    return array_map(fn (int $n) => sprintf('marco-recupero-%04d', $n), range(1, 8));
}

/** Marco, collaboratore dello studio, con la verifica attiva e i codici dati (cifrati con la chiave data, o con quella di adesso). */
function cr6Marco(?array $codici = null, ?Encrypter $chiave = null, ?string $segreto = null): User
{
    $cifra = fn (string $valore) => $chiave ? $chiave->encrypt($valore) : encrypt($valore);

    $marco = User::factory()->create([
        'name'                      => 'Marco Ferri',
        'email'                     => 'marco.ferri@studio.example',
        'email_verified_at'         => now(),
        'two_factor_secret'         => encrypt($segreto ?? (new Google2FA)->generateSecretKey()),
        'two_factor_recovery_codes' => $cifra(json_encode($codici ?? cr6Codici())),
        'two_factor_confirmed_at'   => now(),
    ]);
    // Le pagine dell'account sono dello studio: un account senza ruolo è del portale e va al suo profilo (`portale.rimanda`).
    $marco->assignRole(Role::COLLABORATORE->value);

    return $marco;
}

/** La password ridigitata alle 9:00: la pagina è dietro `password.recente`. */
function cr6PasswordRidigitata(): array
{
    return ['auth.password_confirmed_at' => time()];
}

/** La pagina come la apre il browser: l'HTML intero, con i dati della pagina dentro. */
function cr6PaginaIntera($test, User $chi)
{
    return $test->flushHeaders()->actingAs($chi)->withSession(cr6PasswordRidigitata())->get(route('two-factor.show'));
}

/** La pagina come la apre un collegamento di Inertia: solo i dati, con la versione dei file della pagina. */
function cr6PaginaInertia($test, User $chi)
{
    return $test->flushHeaders()->actingAs($chi)->withSession(cr6PasswordRidigitata())
        ->withHeaders([
            'X-Inertia'         => 'true',
            'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
            'X-Requested-With'  => 'XMLHttpRequest',
            'Accept'            => 'text/html, application/xhtml+xml',
        ])
        ->get(route('two-factor.show'));
}

/**
 * Il codice dell'app di adesso. La libreria legge l'orologio vero: negli ultimi tre secondi di un periodo si aspetta il successivo, così il codice e la
 * sua verifica cadono nello stesso periodo.
 */
function cr6CodiceDellApp(string $segreto): string
{
    $secondo = fmod(microtime(true), 30);
    if ($secondo > 27) {
        usleep((int) ((30 - $secondo) * 1_000_000) + 100_000);
    }

    return (new Google2FA)->getCurrentOtp($segreto);
}

it('Coda 1184 — la pagina aperta dal browser non ha nessuno degli otto codici, nemmeno nel sorgente', function () {
    $marco = cr6Marco();

    $pagina = cr6PaginaIntera($this, $marco)->assertOk();

    // La pagina è quella giusta, con i suoi dati: la prova non passa per una pagina vuota.
    $pagina->assertSee('TwoFactor')->assertSee('marco.ferri@studio.example');
    foreach (cr6Codici() as $codice) {
        $pagina->assertDontSee($codice);
    }

    // Né il segreto né i codici, nemmeno cifrati: i nomi dei campi e i due testi salvati nel database.
    $pagina->assertDontSee('two_factor_secret')->assertDontSee('two_factor_recovery_codes');
    $salvati = DB::table('users')->where('id', $marco->id)->first(['two_factor_secret', 'two_factor_recovery_codes']);
    expect($salvati->two_factor_secret)->not->toBeEmpty()->and($salvati->two_factor_recovery_codes)->not->toBeEmpty();
    $pagina->assertDontSee($salvati->two_factor_secret, false)->assertDontSee($salvati->two_factor_recovery_codes, false);
});

it('Coda 1184 — come risposta Inertia la pagina ha il numero dei codici, 8, e non i codici', function () {
    $marco = cr6Marco();

    // Dal browser: i dati della pagina dentro l'HTML.
    cr6PaginaIntera($this, $marco)
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina->component('settings/TwoFactor')
            ->where('confirmed', true)
            ->where('codiciRimasti', 8)
            ->missing('recoveryCodes'));

    // Da un collegamento di Inertia: i soli dati, in JSON.
    cr6PaginaInertia($this, $marco)
        ->assertOk()
        ->assertJsonPath('component', 'settings/TwoFactor')
        ->assertJsonPath('props.codiciRimasti', 8)
        ->assertJsonMissingPath('props.recoveryCodes')
        ->assertDontSee('two_factor_secret')
        ->assertDontSee('two_factor_recovery_codes');

    // Nemmeno con un altro nome: gli otto codici, per valore, non ci sono.
    $inertia = cr6PaginaInertia($this, $marco);
    foreach (cr6Codici() as $codice) {
        $inertia->assertDontSee($codice);
    }
});

it('chi torna indietro con il browser non ritrova la pagina com\'era: la risposta ha no-store, nella visita intera e in quella di Inertia', function () {
    $marco = cr6Marco();

    expect(cr6PaginaIntera($this, $marco)->assertOk()->headers->get('Cache-Control'))->toContain('no-store');
    expect(cr6PaginaInertia($this, $marco)->assertOk()->headers->get('Cache-Control'))->toContain('no-store');
});

it('Coda 1184 — con un codice usato alla sfida il numero scende a 7', function () {
    $marco = cr6Marco();

    $this->withSession(['login.id' => $marco->id, 'login.remember' => false, 'login.at' => now()->getTimestamp(), 'login.tentativi' => 0])
        ->post('/two-factor-challenge', ['recovery_code' => 'marco-recupero-0003'])
        ->assertSessionHasNoErrors();
    $this->assertAuthenticatedAs($marco);

    cr6PaginaIntera($this, $marco->fresh())
        ->assertInertia(fn (Assert $pagina) => $pagina->where('codiciRimasti', 7)->missing('recoveryCodes'));
});

it('Coda 1184 — con un codice solo rimasto il numero è 1', function () {
    cr6PaginaIntera($this, cr6Marco(['marco-recupero-0008']))
        ->assertInertia(fn (Assert $pagina) => $pagina->where('codiciRimasti', 1)->missing('recoveryCodes'));
});

it('Coda 1184 — con i codici che non si leggono più (la chiave dell\'applicazione cambiata, Coda 760) il numero è 0', function () {
    $marco = cr6Marco(chiave: new Encrypter(random_bytes(32), 'AES-256-CBC'));

    cr6PaginaIntera($this, $marco)
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina->where('confirmed', true)->where('codiciRimasti', 0)->missing('recoveryCodes'));
});

it('Coda 1184 — senza la verifica il numero è 0', function () {
    $sara = User::factory()->create(['email_verified_at' => now()]);
    $sara->assignRole(Role::COLLABORATORE->value);

    cr6PaginaIntera($this, $sara)
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina->where('confirmed', false)->where('codiciRimasti', 0)->missing('recoveryCodes'));
});

it('Coda 1184 — la conferma rende gli otto codici nel JSON, una volta: la pagina riaperta dopo ne ha il numero e non i codici', function () {
    $segreto = (new Google2FA)->generateSecretKey();
    $marco = cr6Marco(segreto: $segreto);
    $marco->forceFill(['two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();

    $risposta = $this->actingAs($marco)->withSession(cr6PasswordRidigitata())
        ->postJson(route('two-factor.confirm'), ['code' => cr6CodiceDellApp($segreto)])
        ->assertOk()
        ->assertJsonPath('status', 'two-factor-authentication-confirmed')
        ->assertJsonCount(8, 'recovery_codes');
    $codici = $risposta->json('recovery_codes');

    $pagina = cr6PaginaIntera($this, $marco->fresh())->assertOk();
    foreach ($codici as $codice) {
        $pagina->assertDontSee($codice);
    }
    cr6PaginaIntera($this, $marco->fresh())
        ->assertInertia(fn (Assert $p) => $p->where('confirmed', true)->where('codiciRimasti', 8)->missing('recoveryCodes'));
});

it('Coda 1184 — «Nuovi codici di recupero» rende gli otto codici nuovi nel JSON, una volta: la pagina riaperta dopo non ha né i nuovi né i vecchi', function () {
    $marco = cr6Marco();

    $risposta = $this->actingAs($marco)->withSession(cr6PasswordRidigitata())
        ->postJson(route('two-factor.regenerate-recovery-codes'))
        ->assertOk()
        ->assertJsonCount(8, 'recovery_codes');
    $nuovi = $risposta->json('recovery_codes');
    expect(array_intersect($nuovi, cr6Codici()))->toBe([]);

    $pagina = cr6PaginaIntera($this, $marco->fresh())->assertOk();
    foreach ([...$nuovi, ...cr6Codici()] as $codice) {
        $pagina->assertDontSee($codice);
    }
    cr6PaginaIntera($this, $marco->fresh())
        ->assertInertia(fn (Assert $p) => $p->where('codiciRimasti', 8)->missing('recoveryCodes'));
});

it('dopo «Nuovi codici di recupero» un codice di prima, alla sfida, è rifiutato e chi lo scrive resta fuori', function () {
    $marco = cr6Marco();

    $this->actingAs($marco)->withSession(cr6PasswordRidigitata())
        ->postJson(route('two-factor.regenerate-recovery-codes'))
        ->assertOk();
    auth()->logout();

    $this->withSession(['login.id' => $marco->id, 'login.remember' => false, 'login.at' => now()->getTimestamp(), 'login.tentativi' => 0])
        ->from('/two-factor-challenge')
        ->post('/two-factor-challenge', ['recovery_code' => 'marco-recupero-0003'])
        ->assertSessionHasErrors(['recovery_code']);

    $this->assertGuest();
});
