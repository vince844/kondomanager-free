<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La delega dal portale dopo le lenti della 1.13.0-beta.5 (tappa 16, decisione 1554), dalle rotte vere, con la sala di Via Roma 12: Colombo Rita delega
 * Gallo Enzo; oggi è il 26/11/2026 alle 10:00.
 *
 * - **Il PDF della firma con l'accesso** (1554 (1)): dice chi l'ha firmata, il giorno e l'ora, e il numero della delega; l'email dell'account no. L'email
 *   resta nel registro della delega (`dati.accesso`), che vede solo lo studio. Lo stesso nel PDF fatto all'apertura per una delega nata prima del PDF.
 * - **L'email al delegato segue la sua voce «Aggiornamento delega»** (1554 (2)): Gallo con l'account e la voce spenta non la riceve, né quando nasce né
 *   quando si revoca o si sostituisce; la trova in «Rappresenti anche», e la card di Rita e l'email dello studio lo dicono. Senza una scelta vale
 *   l'essenziale di serie (1479). Allo studio e all'indirizzo che Rita scrive per un'altra persona l'email parte sempre.
 * - **Il quinto dell'art. 67 con un nome scritto a mano** (1554 (5)): «Luca Neri», «Neri Luca» e «Lucà Neri» sono la stessa persona.
 * - **La delega oltre il quinto da decidere dal presidente** (dopo il rapporto della tappa 16): l'email al delegato non parte, come per «Rappresenti
 *   anche», che non la conta finché il presidente non la accetta. Il registro, la card e l'email allo studio non dicono che è partita, e la revoca non
 *   manda «non vale più» a chi non l'ha ricevuta.
 * - **Il tipo dell'assemblea nella lingua dell'email** (dopo il rapporto della tappa 16): «the ordinary meeting», «la junta extraordinaria», «a assembleia
 *   ordinária», non «ordinaria» in italiano in ogni lingua.
 *
 * Prefisso `pd16`.
 */

use App\Enums\Assemblee\StatoDelega;
use App\Enums\Assemblee\TipoAssemblea;
use App\Enums\Role;
use App\Models\Assemblee\Assemblea;
use App\Models\Assemblee\DelegaDellAssemblea;
use App\Models\User;
use App\Notifications\Assemblee\DelegaDalPortaleNotification;
use App\Services\Documenti\ArchivioDocumenti;
use App\Services\PDF\PdfService;
use App\Services\RegistroModifiche\ContestoDelRegistro;
use App\Settings\AssembleeSettings;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

require_once __DIR__ . '/../Assemblee/Sala/SalaDiViaRoma12.php';
require_once __DIR__ . '/../Assemblee/Verbale/VerbaleDiViaRoma12.php';

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();
    ContestoDelRegistro::azzera();
    ConvocazioneDiViaRoma12::oggi('2026-11-26 10:00');
    Storage::fake(app(ArchivioDocumenti::class)->nomeDisco());
    $this->withoutVite();
    $this->withoutMiddleware(ThrottleRequests::class);
});
afterEach(fn () => Carbon::setTestNow());

/** La sala di Via Roma 12 con l'ordinaria convocata e mostrata ai convocati. @return array{0: Beta51Scenario, 1: Assemblea} */
function pd16Scena(TestCase $t): array
{
    $s = SalaDiViaRoma12::nuovo($t);
    $a = SalaDiViaRoma12::convoca(SalaDiViaRoma12::ordinaria($s), $s, []);
    $a->forceFill(['nel_portale_dal' => now()])->saveQuietly();

    return [$s, $a->refresh()];
}

/** Il condòmino con l'account del portale: `rita@example.com`, `gallo@example.com`… */
function pd16Condomino(Beta51Scenario $s, string $chi): User
{
    $user = User::factory()->create(['name' => $s->persone[$chi]->nome, 'email' => $chi . '@example.com', 'email_verified_at' => now()]);
    $user->assignRole(Role::UTENTE->value);
    $s->persone[$chi]->forceFill(['user_id' => $user->id])->saveQuietly();
    $s->persone[$chi]->condomini()->syncWithoutDetaching([$s->c->id]);

    return $user->fresh();
}

/** «Dai la delega» dalla finestra, per tutti i punti e con l'accesso se non si dice altro. @param array<string, mixed> $dati */
function pd16Delega(TestCase $t, User $u, Assemblea $a, array $dati)
{
    return $t->actingAs($u)->from(route('user.assemblee.show', $a->id))
        ->post(route('user.assemblee.delega.store', $a->id), $dati + ['tutti_i_punti' => true, 'firma' => 'accesso']);
}

/** «Avvisi per email» del profilo: la voce accesa o spenta, dalla pagina. */
function pd16Voce(TestCase $t, User $u, string $voce, bool $acceso): void
{
    $t->actingAs($u)->from(route('user.profilo.avvisi'))->patch(route('user.profilo.avvisi.update'), ['voce' => $voce, 'acceso' => $acceso])
        ->assertSessionHasNoErrors();
}

/** Le email della delega partite a un indirizzo scritto (non a un utente dello studio), con il loro tipo. @return list<string> «indirizzo tipo» */
function pd16EmailAlDelegato(): array
{
    return collect(Notification::sentNotifications()[AnonymousNotifiable::class] ?? [])
        ->flatMap(fn (array $perClasse) => $perClasse[DelegaDalPortaleNotification::class] ?? [])
        ->map(fn (array $invio) => ($invio['notifiable']->routes['mail'] ?? '') . ' ' . $invio['notification']->tipo)->values()->all();
}

/** Per `partialMock(PdfService::class, …)`: i dati di ogni PDF fatto si raccolgono in `$fatti`, per leggerne la firma; il PDF si fa lo stesso. */
function pd16RaccogliIPdf(array &$fatti): Closure
{
    return function ($m) use (&$fatti) {
        $m->shouldReceive('generate')->withArgs(function ($vista, $dati) use (&$fatti) {
            $fatti[] = $dati;

            return true;
        })->passthru();
    };
}

it('il PDF della delega firmata con l\'accesso dice chi, il giorno, l\'ora e il numero, non l\'email dell\'account; l\'email resta nel registro della delega', function () {
    [$s, $a] = pd16Scena($this);
    $rita = pd16Condomino($s, 'rita');
    $gallo = pd16Condomino($s, 'gallo');
    $fatti = [];
    $this->partialMock(PdfService::class, pd16RaccogliIPdf($fatti));

    pd16Delega($this, $rita, $a, ['a_chi' => 'condomino', 'condomino_id' => $s->persone['gallo']->id])->assertSessionHasNoErrors();
    $d = DelegaDellAssemblea::query()->firstOrFail();
    $firma = ['Firmata con l\'accesso al portale dei condòmini da Colombo Rita, il 26/11/2026 alle 10:00.',
        'È la delega n. ' . $d->id . ' dell\'assemblea, registrata dallo studio con il giorno e l\'ora in cui è arrivata.'];
    // Il PDF conservato, quello che va a Gallo per email e che si scarica: chi, quando e quale delega; l'indirizzo con cui Rita entra nel portale no.
    expect(array_column(array_column($fatti, 'd'), 'firmata'))->toBe([$firma])
        ->and(json_encode($fatti, JSON_UNESCAPED_UNICODE))->not->toContain('rita@example.com')
        // L'account con cui Rita ha firmato resta nella delega, per lo studio.
        ->and($d->dati['accesso'])->toBe(['user_id' => $rita->id, 'email' => 'rita@example.com']);

    // Una delega con l'accesso nata prima del PDF: il PDF fatto all'apertura, per Gallo che la scarica, ha la stessa riga.
    $d->forceFill(['documento_id' => null])->saveQuietly();
    $fatti = [];
    $this->actingAs($gallo)->get(route('user.assemblee.delega.file', ['assemblea' => $a->id, 'delega' => $d->id]))->assertOk();
    expect(array_column(array_column($fatti, 'd'), 'firmata'))->toBe([$firma])
        ->and(json_encode($fatti, JSON_UNESCAPED_UNICODE))->not->toContain('rita@example.com');
});

it('Gallo ha spento «Aggiornamento delega»: la delega non gli arriva per email, né la revoca; la trova in «Rappresenti anche», e la card e lo studio lo dicono', function () {
    [$s, $a] = pd16Scena($this);
    $rita = pd16Condomino($s, 'rita');
    $gallo = pd16Condomino($s, 'gallo');
    pd16Voce($this, $gallo, 'delega', false);
    // La ricerca della finestra non promette l'email a chi non la vuole.
    expect($this->actingAs($rita)->getJson(route('user.assemblee.delegabili', ['assemblea' => $a->id, 'cerca' => 'Gallo']))->assertOk()->json())
        ->toBe([['id' => $s->persone['gallo']->id, 'nome' => 'Gallo Enzo', 'scala' => null, 'email' => false]]);
    $riga = ViaRoma12::ultimaRiga();

    pd16Delega($this, $rita, $a, ['a_chi' => 'condomino', 'condomino_id' => $s->persone['gallo']->id])->assertSessionHasNoErrors();
    $d = DelegaDellAssemblea::query()->firstOrFail();
    expect($d->stato)->toBe(StatoDelega::VALIDA)->and($d->dati['email_al_delegato'])->toBeNull()
        ->and(ViaRoma12::righe($riga)->pluck('riepilogo')->all())
        ->toBe(['Assemblea ordinaria del 15/12/2026: delega di Colombo Rita a Gallo Enzo, data dal portale il 26/11/2026, firmata con l\'accesso']);
    expect(pd16EmailAlDelegato())->toBe([]);
    // Allo studio parte sempre, e dice dove Gallo la trova.
    Notification::assertSentTo($s->admin, DelegaDalPortaleNotification::class, function ($n) use ($s) {
        $righe = implode(' ', $n->toMail($s->admin)->introLines);

        return $n->per === DelegaDalPortaleNotification::ALLO_STUDIO && $n->tipo === DelegaDalPortaleNotification::DATA
            && str_contains($righe, 'Gallo Enzo ha scelto di non ricevere le email delle deleghe: la trova nel portale, in «Rappresenti anche».');
    });

    // La card di Rita non dice «Mandata per email a Gallo Enzo»: dice che Gallo la trova nel portale.
    $props = $this->actingAs($rita)->get(route('user.assemblee.show', $a->id))->assertOk()->viewData('page')['props'];
    expect($props['assemblea']['delega'])->toMatchArray(['stato' => 'ricevuta', 'email_al_delegato' => false, 'nel_portale_del_delegato' => true]);
    // Gallo la vede in «Rappresenti anche».
    $suoi = $this->actingAs($gallo)->get(route('user.assemblee.show', $a->id))->assertOk()->viewData('page')['props'];
    expect(array_column($suoi['assemblea']['deleghe_ricevute'], 'id'))->toBe([$d->id]);

    // Scritto a mano con un indirizzo, «Enzo Gallo» è Gallo: lo studio ha la sua email, e vale la sua voce. L'indirizzo scritto vale per un'altra persona.
    pd16Delega($this, $rita, $a, ['a_chi' => 'altra', 'nome' => 'Enzo', 'cognome' => 'Gallo', 'email' => 'enzo.gallo@example.org'])->assertSessionHasNoErrors();
    expect(DelegaDellAssemblea::query()->latest('id')->firstOrFail()->dati['email_al_delegato'])->toBeNull()->and(pd16EmailAlDelegato())->toBe([]);

    // La revoca: allo studio sì, a Gallo no.
    $this->actingAs($rita)->from(route('user.assemblee.show', $a->id))->delete(route('user.assemblee.delega.destroy', $a->id))->assertSessionHasNoErrors();
    expect(pd16EmailAlDelegato())->toBe([]);
    Notification::assertSentTo($s->admin, DelegaDalPortaleNotification::class, fn ($n) => $n->tipo === DelegaDalPortaleNotification::REVOCATA);
});

it('la voce si legge a ogni email: senza una scelta Gallo riceve la delega (essenziale); spenta dopo, la revoca e la sostituzione non gli arrivano; all\'altra persona sì', function () {
    [$s, $a] = pd16Scena($this);
    $rita = pd16Condomino($s, 'rita');
    $gallo = pd16Condomino($s, 'gallo');
    $revoca = fn () => $this->actingAs($rita)->from(route('user.assemblee.show', $a->id))->delete(route('user.assemblee.delega.destroy', $a->id))
        ->assertSessionHasNoErrors();

    // Gallo non ha mai scelto: la voce è nell'essenziale, accesa di serie (decisione 1479).
    pd16Delega($this, $rita, $a, ['a_chi' => 'condomino', 'condomino_id' => $s->persone['gallo']->id])->assertSessionHasNoErrors();
    expect(pd16EmailAlDelegato())->toBe(['gallo@example.com ' . DelegaDalPortaleNotification::DATA])
        ->and($this->actingAs($rita)->get(route('user.assemblee.show', $a->id))->viewData('page')['props']['assemblea']['delega'])
        ->toMatchArray(['email_al_delegato' => true, 'nel_portale_del_delegato' => false]);

    // Poi la spegne, e Rita revoca: la delega gli era arrivata per email, la revoca no; allo studio sì.
    pd16Voce($this, $gallo, 'delega', false);
    Notification::fake();
    $revoca();
    expect(pd16EmailAlDelegato())->toBe([]);
    Notification::assertSentTo($s->admin, DelegaDalPortaleNotification::class, fn ($n) => $n->tipo === DelegaDalPortaleNotification::REVOCATA);

    // La riaccende: Rita gliela ridà, e l'email parte. La rispegne, e Rita dà la delega a Giulia Ferrara, che non è condòmina, con la sua email: a Giulia
    // arriva, a Gallo il «non vale più» no.
    pd16Voce($this, $gallo, 'delega', true);
    pd16Delega($this, $rita, $a, ['a_chi' => 'condomino', 'condomino_id' => $s->persone['gallo']->id])->assertSessionHasNoErrors();
    expect(pd16EmailAlDelegato())->toBe(['gallo@example.com ' . DelegaDalPortaleNotification::DATA]);
    pd16Voce($this, $gallo, 'delega', false);
    Notification::fake();
    pd16Delega($this, $rita, $a, ['a_chi' => 'altra', 'nome' => 'Giulia', 'cognome' => 'Ferrara', 'email' => 'giulia@example.com'])->assertSessionHasNoErrors();
    expect(pd16EmailAlDelegato())->toBe(['giulia@example.com ' . DelegaDalPortaleNotification::DATA]);

    // E la revoca della delega a Giulia le arriva sempre: l'indirizzo l'ha scritto Rita.
    Notification::fake();
    $revoca();
    expect(pd16EmailAlDelegato())->toBe(['giulia@example.com ' . DelegaDalPortaleNotification::REVOCATA]);
});

it('il quinto con un\'altra persona scritta a mano: «Neri Luca» e «Lucà Neri» sono «Luca Neri», e la sesta delega si rifiuta', function (string $nome, string $cognome) {
    [$s, $a] = pd16Scena($this);
    foreach (['c31', 'c32', 'c33', 'c34', 'c35'] as $chi) {
        pd16Delega($this, pd16Condomino($s, $chi), $a, ['a_chi' => 'altra', 'nome' => 'Luca', 'cognome' => 'Neri'])->assertSessionHasNoErrors();
    }
    expect(DelegaDellAssemblea::query()->where('stato', StatoDelega::VALIDA->value)->count())->toBe(5);

    $c36 = pd16Condomino($s, 'c36');
    pd16Delega($this, $c36, $a, ['a_chi' => 'altra', 'nome' => $nome, 'cognome' => $cognome])->assertSessionHasNoErrors();
    $sesta = DelegaDellAssemblea::query()->latest('id')->firstOrFail();
    expect($sesta->stato)->toBe(StatoDelega::RIFIUTATA)->and($sesta->delegato_anagrafica_id)->toBeNull()
        ->and($sesta->motivo)->toContain('rappresenterebbe 6 condòmini su 5')
        ->and($this->actingAs($c36)->get(route('user.assemblee.show', $a->id))->viewData('page')['props']['assemblea']['delega'])
        ->toMatchArray(['stato' => 'non_accettata', 'motivo' => 'quinto']);
})->with([
    'in un altro ordine' => ['Neri', 'Luca'],
    'con un accento' => ['Lucà', 'Neri'],
]);

it('oltre il quinto con «Decide il presidente»: l\'email al delegato non parte e nessuno dice che è partita; la revoca e il cambio non mandano «non vale più» a Gallo', function () {
    $impostazioni = app(AssembleeSettings::class);
    $impostazioni->delega_oltre_il_quinto = AssembleeSettings::DECIDE_IL_PRESIDENTE;
    $impostazioni->save();
    [$s, $a] = pd16Scena($this);
    pd16Condomino($s, 'gallo');
    foreach (['c31', 'c32', 'c33', 'c34', 'c35'] as $chi) {
        pd16Delega($this, pd16Condomino($s, $chi), $a, ['a_chi' => 'condomino', 'condomino_id' => $s->persone['gallo']->id])->assertSessionHasNoErrors();
    }
    expect(pd16EmailAlDelegato())->toHaveCount(5);

    // La sesta a Gallo supera il quinto: resta da decidere, e l'email a Gallo non parte.
    Notification::fake();
    $c36 = pd16Condomino($s, 'c36');
    $riga = ViaRoma12::ultimaRiga();
    pd16Delega($this, $c36, $a, ['a_chi' => 'condomino', 'condomino_id' => $s->persone['gallo']->id])->assertSessionHasNoErrors();
    $sesta = DelegaDellAssemblea::query()->latest('id')->firstOrFail();
    expect($sesta->stato)->toBe(StatoDelega::VALIDA)->and($sesta->dati['da_decidere'])->toBeTrue()
        ->and(pd16EmailAlDelegato())->toBe([])
        // Nessuno dice che è partita: non i dati della delega, non il registro, non la card di chi l'ha data.
        ->and($sesta->dati['email_al_delegato'])->toBeNull()
        ->and(ViaRoma12::righe($riga)->pluck('riepilogo')->all())
        ->toBe(['Assemblea ordinaria del 15/12/2026: delega di Condomino 36 a Gallo Enzo, data dal portale il 26/11/2026, firmata con l\'accesso'])
        ->and($this->actingAs($c36)->get(route('user.assemblee.show', $a->id))->viewData('page')['props']['assemblea']['delega'])
        ->toMatchArray(['stato' => 'ricevuta', 'email_al_delegato' => false, 'nel_portale_del_delegato' => false]);
    // L'email allo studio dice che a Gallo non è partita, e perché.
    Notification::assertSentTo($s->admin, DelegaDalPortaleNotification::class, function ($n) use ($s) {
        $righe = implode(' ', $n->toMail($s->admin)->introLines);

        return $n->tipo === DelegaDalPortaleNotification::DATA && str_contains($righe, 'Supera il quinto')
            && str_contains($righe, 'A Gallo Enzo l\'email con la delega non è partita, perché la delega aspetta la decisione del presidente.')
            && ! str_contains($righe, 'è partita anche a');
    });

    // Condomino 36 la revoca: a Gallo, che non l'aveva ricevuta, niente.
    Notification::fake();
    $this->actingAs($c36)->from(route('user.assemblee.show', $a->id))->delete(route('user.assemblee.delega.destroy', $a->id))->assertSessionHasNoErrors();
    expect(pd16EmailAlDelegato())->toBe([]);

    // Condomino 37 dà la delega a Gallo (da decidere), poi la cambia con Giulia Ferrara: a Gallo niente «non vale più», a Giulia la delega.
    $c37 = pd16Condomino($s, 'c37');
    pd16Delega($this, $c37, $a, ['a_chi' => 'condomino', 'condomino_id' => $s->persone['gallo']->id])->assertSessionHasNoErrors();
    Notification::fake();
    pd16Delega($this, $c37, $a, ['a_chi' => 'altra', 'nome' => 'Giulia', 'cognome' => 'Ferrara', 'email' => 'giulia@example.com'])->assertSessionHasNoErrors();
    expect(pd16EmailAlDelegato())->toBe(['giulia@example.com ' . DelegaDalPortaleNotification::DATA]);
});

it('il tipo dell\'assemblea nell\'email della delega è nella lingua dell\'email, al delegato e allo studio', function () {
    [$s, $a] = pd16Scena($this);
    $gallo = pd16Condomino($s, 'gallo');
    pd16Delega($this, pd16Condomino($s, 'c31'), $a, ['a_chi' => 'condomino', 'condomino_id' => $s->persone['gallo']->id])->assertSessionHasNoErrors();
    // A Gallo parte all'indirizzo scritto nella delega, allo studio all'utente.
    $alDelegato = collect(Notification::sentNotifications()[AnonymousNotifiable::class] ?? [])
        ->flatMap(fn (array $perClasse) => $perClasse[DelegaDalPortaleNotification::class] ?? [])->pluck('notification')->first();
    $alloStudio = Notification::sent($s->admin, DelegaDalPortaleNotification::class)->first();
    expect($alDelegato)->not->toBeNull()->and($alloStudio)->not->toBeNull();

    // La prima riga di ognuna, composta nella lingua data come la compone l'invio vero.
    $righe = function (string $lingua) use ($alDelegato, $alloStudio, $gallo, $s): array {
        $prima = app()->getLocale();
        try {
            app()->setLocale($lingua);

            return [$alDelegato->toMail($gallo)->introLines[0], $alloStudio->toMail($s->admin)->introLines[0]];
        } finally {
            app()->setLocale($prima);
        }
    };
    $attese = [
        'it' => ['l\'assemblea ordinaria del', 'l\'assemblea straordinaria del'],
        'en' => ['the ordinary meeting of', 'the extraordinary meeting of'],
        'es' => ['la junta ordinaria de', 'la junta extraordinaria de'],
        'pt' => ['a assembleia ordinária de', 'a assembleia extraordinária de'],
    ];
    foreach ($attese as $lingua => [$ordinaria]) {
        foreach ($righe($lingua) as $riga) {
            expect($riga)->toContain($ordinaria);
        }
    }
    $a->forceFill(['tipo' => TipoAssemblea::STRAORDINARIA])->saveQuietly();
    foreach ($attese as $lingua => [, $straordinaria]) {
        foreach ($righe($lingua) as $riga) {
            expect($riga)->toContain($straordinaria);
        }
    }
});
