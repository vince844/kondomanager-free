<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # Il registro dei giri del pianificatore e la scheda «Pianificatore» della dashboard (decisione 1053)
 *
 * Il battito segna l'ora (al più un giro al minuto); i lavori a orario scrivono una riga quando partono e l'esito quando finiscono, il recupero la
 * scrive come recuperata sull'orario saltato; quelli di ogni minuto tengono l'ultimo giro nella cache. 30 giorni, poi si toglie. La scheda conta gli
 * orari dovuti: fatti, recuperati, saltati, non riusciti, da quando c'è il registro.
 *
 * La pagina: `resources/js/components/dashboard/SchedaPianificatoreStudio.test.ts` e `resources/js/lib/pianificatore/schedaDelPianificatore.test.ts`.
 * Il recupero: `RecuperoDeiLavoriTest.php`.
 */

use App\Enums\Role;
use App\Models\User;
use App\Support\Pianificatore\LavoriRecuperabili;
use App\Support\Pianificatore\RegistroDeiGiri;
use App\Support\Pianificatore\SchedaDelPianificatore;
use App\Support\Pianificatore\StatoDelPianificatore;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Http::fake();
});

function rdgOre(): array
{
    return DB::table('pianificatore_ore')->orderBy('ora')->get()->map(fn ($r) => [Carbon::parse($r->ora)->format('Y-m-d H:i'), (int) $r->giri])->all();
}

function rdgEsiti(string $lavoro): array
{
    return DB::table('pianificatore_esiti')->where('lavoro', $lavoro)->orderBy('id')->get()->map(fn ($r) => [
        'dovuto' => Carbon::parse($r->dovuto_il)->format('Y-m-d H:i'),
        'esito' => $r->esito,
        'recuperato' => (bool) $r->recuperato,
        'messaggio' => $r->messaggio,
        'finito' => $r->finito_il !== null,
    ])->all();
}

/** Un evento di prova, agganciato al registro come quelli veri, in una pianificazione a parte. */
function rdgEvento(Schedule $schedule, string $nome, Closure $lavoro, string $orario = '04:00'): \Illuminate\Console\Scheduling\Event
{
    $evento = $schedule->call($lavoro)->name($nome)->dailyAt($orario);
    RegistroDeiGiri::agganciaGliEsiti($schedule);

    return $evento;
}

function rdgRiga(string $lavoro, string $dovuto, string $partito, ?string $esito, bool $recuperato = false, ?string $messaggio = null): void
{
    DB::table('pianificatore_esiti')->insert([
        'lavoro' => $lavoro, 'dovuto_il' => $dovuto, 'partito_il' => $partito, 'finito_il' => $esito ? $partito : null,
        'esito' => $esito, 'recuperato' => $recuperato, 'messaggio' => $messaggio,
    ]);
}

function rdgUtente(string $ruolo = Role::AMMINISTRATORE->value): User
{
    test()->seed(RolesAndPermissionsSeeder::class);
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->assignRole($ruolo);

    return $user->fresh();
}

describe('il segno delle ore', function () {
    test('il battito segna un giro all\'ora in corso, al più uno al minuto; l\'ora dopo è una riga nuova', function () {
        $this->travelTo(Carbon::parse('2026-12-06 10:05:10', 'UTC'));
        StatoDelPianificatore::battiOra();
        StatoDelPianificatore::conLaSorgente('richiesta', fn () => StatoDelPianificatore::battiOra());
        expect(rdgOre())->toBe([['2026-12-06 10:00', 1]]);

        $this->travelTo(Carbon::parse('2026-12-06 10:06:00', 'UTC'));
        StatoDelPianificatore::battiOra();
        $this->travelTo(Carbon::parse('2026-12-06 11:00:00', 'UTC'));
        StatoDelPianificatore::battiOra();

        expect(rdgOre())->toBe([['2026-12-06 10:00', 2], ['2026-12-06 11:00', 1]]);
    });

    test('il battito ricorda con che cosa ha girato l\'ultima volta, anche quando il battito vero è scaduto', function () {
        $this->travelTo(Carbon::parse('2026-12-06 10:05:00', 'UTC'));
        StatoDelPianificatore::conLaSorgente('webhook', fn () => StatoDelPianificatore::battiOra());
        $this->travel(3)->days();

        expect(StatoDelPianificatore::sorgente())->toBeNull()
            ->and(StatoDelPianificatore::ultimaSorgente())->toBe('webhook');
    });

    test('il primo segno del giorno toglie le ore e gli esiti di più di 31 giorni fa, e tiene gli altri', function () {
        DB::table('pianificatore_ore')->insert([['ora' => '2026-11-04 10:00:00', 'giri' => 60], ['ora' => '2026-11-05 10:00:00', 'giri' => 60]]);
        rdgRiga('check-updates', '2026-11-04 04:00:00', '2026-11-04 04:00:00', 'fatto');
        rdgRiga('check-updates', '2026-11-05 04:00:00', '2026-11-05 04:00:00', 'fatto');

        $this->travelTo(Carbon::parse('2026-12-06 10:05:00', 'UTC'));
        StatoDelPianificatore::battiOra();

        expect(collect(rdgOre())->pluck(0)->all())->toBe(['2026-11-05 10:00', '2026-12-06 10:00'])
            ->and(collect(rdgEsiti('check-updates'))->pluck('dovuto')->all())->toBe(['2026-11-05 04:00']);
    });

    test('senza le tabelle (il codice nuovo prima delle migrazioni) il battito gira lo stesso', function () {
        Schema::drop('pianificatore_ore');
        Schema::drop('pianificatore_esiti');

        StatoDelPianificatore::battiOra();

        expect(StatoDelPianificatore::vivo())->toBeTrue();
    });
});

describe('gli esiti dei lavori', function () {
    test('alle 04:00 il controllo degli aggiornamenti parte con `schedule:run`: una riga, fatto, sull\'orario delle 04:00', function () {
        $this->travelTo(Carbon::parse('2026-12-06 04:00:20', 'UTC'));
        LavoriRecuperabili::segna('check-updates', Carbon::parse('2026-12-05 04:00:00', 'UTC'));

        $this->artisan('schedule:run')->assertSuccessful();

        expect(rdgEsiti('check-updates'))->toBe([['dovuto' => '2026-12-06 04:00', 'esito' => 'fatto', 'recuperato' => false, 'messaggio' => null, 'finito' => true]]);
    });

    test('i lavori di ogni minuto non scrivono righe: l\'ultimo giro e il suo esito stanno nella cache', function () {
        $this->travelTo(Carbon::parse('2026-12-06 10:07:00', 'UTC'));

        $this->artisan('schedule:run')->assertSuccessful();

        $ultimo = RegistroDeiGiri::ultimoDiOgniMinuto('pubblica-comunicazioni-programmate');
        expect(DB::table('pianificatore_esiti')->where('lavoro', 'pubblica-comunicazioni-programmate')->count())->toBe(0)
            ->and($ultimo['esito'])->toBe('fatto')
            ->and($ultimo['partito']->format('Y-m-d H:i'))->toBe('2026-12-06 10:07');
    });

    test('saltato tre giorni di fila e recuperato alle 09:10: una riga sola, recuperata, sull\'orario delle 04:00 di oggi', function () {
        $this->travelTo(Carbon::parse('2026-12-05 09:10:00', 'UTC'));
        LavoriRecuperabili::segna('check-updates', Carbon::parse('2026-12-01 04:00:00', 'UTC'));

        $this->artisan('schedule:run')->assertSuccessful();

        expect(rdgEsiti('check-updates'))->toBe([['dovuto' => '2026-12-05 04:00', 'esito' => 'fatto', 'recuperato' => true, 'messaggio' => null, 'finito' => true]]);
    });

    test('un lavoro che solleva un\'eccezione è non riuscito, con la prima riga del messaggio', function () {
        $this->travelTo(Carbon::parse('2026-12-06 04:00:00', 'UTC'));
        $evento = rdgEvento(new Schedule(), 'check-updates', fn () => throw new RuntimeException("Il server degli aggiornamenti non risponde\nstack"));

        expect(fn () => $evento->run(app()))->toThrow(RuntimeException::class);

        expect(rdgEsiti('check-updates'))->toBe([['dovuto' => '2026-12-06 04:00', 'esito' => 'non_riuscito', 'recuperato' => false, 'messaggio' => 'Il server degli aggiornamenti non risponde', 'finito' => true]]);
    });

    test('un comando che finisce con un codice diverso da zero è non riuscito; `false` anche', function () {
        $this->travelTo(Carbon::parse('2026-12-06 04:00:00', 'UTC'));
        rdgEvento(new Schedule(), 'check-updates', fn () => 1)->run(app());
        // `system-prune` e non `update-cron-ips`: quello non è fra i lavori della scheda (la prova qui sotto, «il filtro del core…»).
        rdgEvento(new Schedule(), 'system-prune', fn () => false, '04:00')->run(app());

        expect(rdgEsiti('check-updates')[0]['esito'])->toBe('non_riuscito')
            ->and(rdgEsiti('check-updates')[0]['messaggio'])->toBe('Il comando è finito con il codice 1.')
            ->and(rdgEsiti('system-prune')[0]['esito'])->toBe('non_riuscito');
    });

    test('il filtro del core su `update-cron-ips` (Coda 1007): dove non passa il lavoro non parte e non scrive, e la scheda non lo conta «saltato»', function () {
        // Il core (1.13.0-beta.3) fa partire la richiesta a cron-job.org solo con il cron esterno acceso e fuori dal pianificatore dell'installazione
        // (`routes/console.php`). Dove il filtro non passa, `schedule:run` alle 05:00 non lo fa partire, `before`/`then` non scattano e non nasce una riga:
        // con il lavoro fra quelli della scheda, l'orario delle 05:00 sarebbe «saltato» ogni giorno. Per questo non è in `RegistroDeiGiri::LAVORI`.
        $schedule = app(Schedule::class);
        $evento = collect($schedule->events())->firstWhere('description', 'update-cron-ips');
        expect($evento)->not->toBeNull()
            ->and($evento->filtersPass(app()))->toBeFalse();

        // Il registro comincia alle 04:30; i lavori recuperabili hanno già il loro segno, così il recupero non fa partire niente.
        DB::table('pianificatore_ore')->insert(['ora' => '2026-12-07 04:30:00', 'giri' => 1]);
        $this->travelTo(Carbon::parse('2026-12-07 05:00:10', 'UTC'));
        foreach (LavoriRecuperabili::NOMI as $nome) {
            LavoriRecuperabili::segna($nome);
        }
        $this->artisan('schedule:run')->assertSuccessful();
        expect(DB::table('pianificatore_esiti')->where('lavoro', 'update-cron-ips')->count())->toBe(0);

        $this->travelTo(Carbon::parse('2026-12-07 05:10:00', 'UTC'));
        StatoDelPianificatore::battiOra();
        $scheda = SchedaDelPianificatore::per(rdgUtente(), $schedule);

        expect($scheda['esiti']['saltati'])->toBe(0)
            ->and(collect($scheda['lavori'])->pluck('nome')->all())->not->toContain('update-cron-ips');
    });

    test('un lavoro che non è della scheda non scrive niente', function () {
        $this->travelTo(Carbon::parse('2026-12-06 04:00:00', 'UTC'));
        rdgEvento(new Schedule(), 'un-altro-lavoro', fn () => 0)->run(app());

        expect(DB::table('pianificatore_esiti')->count())->toBe(0);
    });
});

describe('la scheda', function () {
    /** Il registro dal 1° dicembre; il controllo degli aggiornamenti: fatto, fatto, saltato, non riuscito, recuperato. Adesso: il 5 alle 10:00. */
    function rdgScenario(): Schedule
    {
        DB::table('pianificatore_ore')->insert([['ora' => '2026-12-01 00:00:00', 'giri' => 60], ['ora' => '2026-12-05 09:00:00', 'giri' => 20]]);
        rdgRiga('check-updates', '2026-12-01 04:00:00', '2026-12-01 04:00:02', 'fatto');
        rdgRiga('check-updates', '2026-12-02 04:00:00', '2026-12-02 04:00:03', 'fatto');
        rdgRiga('check-updates', '2026-12-04 04:00:00', '2026-12-04 04:00:01', 'non_riuscito', false, 'Il server degli aggiornamenti non risponde');
        rdgRiga('check-updates', '2026-12-05 04:00:00', '2026-12-05 09:10:00', 'fatto', true);
        test()->travelTo(Carbon::parse('2026-12-05 10:00:00', 'UTC'));

        $schedule = new Schedule();
        $schedule->call(fn () => 0)->name('check-updates')->dailyAt('04:00');
        $schedule->call(fn () => 0)->name('pubblica-comunicazioni-programmate')->everyMinute();
        $schedule->call(fn () => 0)->name('battito')->everyFiveMinutes();

        return $schedule;
    }

    test('conta gli orari dovuti da quando c\'è il registro: 2 fatti, 1 saltato, 1 non riuscito, 1 recuperato', function () {
        $scheda = SchedaDelPianificatore::per(rdgUtente(), rdgScenario());

        expect($scheda['esiti'])->toBe(['fatti' => 2, 'recuperati' => 1, 'saltati' => 1, 'non_riusciti' => 1])
            ->and($scheda['registro_dal'])->toBe('2026-12-01T00:00:00+00:00')
            ->and($scheda['esiti_dal'])->toBe('2026-12-01T00:00:00+00:00')
            ->and($scheda['ore'])->toBe([['ora' => '2026-12-01T00:00:00+00:00', 'giri' => 60], ['ora' => '2026-12-05T09:00:00+00:00', 'giri' => 20]])
            ->and($scheda['recuperi'])->toBe([['nome' => 'check-updates', 'dovuto_il' => '2026-12-05T04:00:00+00:00', 'partito_il' => '2026-12-05T09:10:00+00:00']]);
    });

    test('i lavori, uno per uno, nell\'ordine della scheda e senza il battito; quello a orario dice «recuperato»', function () {
        $schedule = rdgScenario();
        $ogniMinuto = collect($schedule->events())->firstWhere('description', 'pubblica-comunicazioni-programmate');
        RegistroDeiGiri::partito('pubblica-comunicazioni-programmate', $ogniMinuto);
        RegistroDeiGiri::finito('pubblica-comunicazioni-programmate', $ogniMinuto);
        StatoDelPianificatore::battiOra();
        $scheda = SchedaDelPianificatore::per(rdgUtente(), $schedule);
        $lavori = collect($scheda['lavori'])->keyBy('nome');

        expect(collect($scheda['lavori'])->pluck('nome')->all())->toBe(['pubblica-comunicazioni-programmate', 'check-updates'])
            ->and($lavori['check-updates']['frequenza'])->toBe('giorno')
            ->and($lavori['check-updates']['esito'])->toBe('recuperato')
            ->and($lavori['check-updates']['ultima'])->toBe('2026-12-05T09:10:00+00:00')
            ->and($lavori['check-updates']['prossima'])->toBe('2026-12-06T04:00:00+00:00')
            ->and($lavori['pubblica-comunicazioni-programmate']['frequenza'])->toBe('minuti')
            ->and($lavori['pubblica-comunicazioni-programmate']['ogni_minuti'])->toBe(1)
            ->and($lavori['pubblica-comunicazioni-programmate']['prossima'])->toBe('2026-12-05T10:01:00+00:00')
            ->and($lavori['pubblica-comunicazioni-programmate']['ultima'])->toBe('2026-12-05T10:00:00+00:00')
            ->and($lavori['pubblica-comunicazioni-programmate']['esito'])->toBe('fatto');
    });

    test('a pianificatore fermo il lavoro di ogni minuto dice «fermo» e non ha una prossima volta; quello a orario non partito dice «fermo»', function () {
        $schedule = rdgScenario();
        DB::table('pianificatore_esiti')->where('dovuto_il', '2026-12-05 04:00:00')->delete();
        $lavori = collect(SchedaDelPianificatore::per(rdgUtente(), $schedule)['lavori'])->keyBy('nome');

        expect($lavori['pubblica-comunicazioni-programmate']['esito'])->toBe('fermo')
            ->and($lavori['pubblica-comunicazioni-programmate']['prossima'])->toBeNull()
            ->and($lavori['check-updates']['esito'])->toBe('fermo');
    });

    test('con il pianificatore che gira, l\'orario passato senza riga è «saltato»; nei primi due minuti dopo l\'orario non ancora', function () {
        $schedule = rdgScenario();
        DB::table('pianificatore_esiti')->where('dovuto_il', '2026-12-05 04:00:00')->delete();
        StatoDelPianificatore::battiOra();
        expect(collect(SchedaDelPianificatore::per(rdgUtente(), $schedule)['lavori'])->firstWhere('nome', 'check-updates')['esito'])->toBe('saltato');

        $this->travelTo(Carbon::parse('2026-12-06 04:01:00', 'UTC'));
        StatoDelPianificatore::battiOra();
        rdgRiga('check-updates', '2026-12-05 04:00:00', '2026-12-05 09:10:00', 'fatto', true);
        expect(collect(SchedaDelPianificatore::per(rdgUtente(), $schedule)['lavori'])->firstWhere('nome', 'check-updates')['esito'])->toBe('recuperato');
    });

    test('un lavoro partito da più di sei ore e mai finito si conta non riuscito', function () {
        $schedule = rdgScenario();
        rdgRiga('check-updates', '2026-12-03 04:00:00', '2026-12-03 04:00:00', null);

        expect(SchedaDelPianificatore::per(rdgUtente(), $schedule)['esiti'])->toBe(['fatti' => 2, 'recuperati' => 1, 'saltati' => 0, 'non_riusciti' => 2]);
    });

    test('il messaggio dell\'ultimo non riuscito e i collegamenti solo a chi gestisce le impostazioni generali', function () {
        $schedule = rdgScenario();
        $admin = SchedaDelPianificatore::per(rdgUtente(), $schedule);
        $collaboratore = SchedaDelPianificatore::per(rdgUtente(Role::COLLABORATORE->value), $schedule);

        expect($admin['ultimo_non_riuscito'])->toBe(['nome' => 'check-updates', 'dovuto_il' => '2026-12-04T04:00:00+00:00', 'messaggio' => 'Il server degli aggiornamenti non risponde'])
            ->and($admin['link_automazione'])->toContain('impostazioni/cron')
            ->and($collaboratore['ultimo_non_riuscito']['messaggio'])->toBeNull()
            ->and($collaboratore['puo_cambiare'])->toBeFalse()
            ->and($collaboratore['link_automazione'])->toBeNull()
            ->and($collaboratore['link_registri'])->toBeNull();
    });

    test('il registro più vecchio di 30 giorni: gli esiti si contano dagli ultimi 30 giorni', function () {
        DB::table('pianificatore_ore')->insert(['ora' => '2026-10-20 00:00:00', 'giri' => 60]);
        $schedule = rdgScenario();

        expect(SchedaDelPianificatore::per(rdgUtente(), $schedule)['esiti_dal'])->toBe('2026-11-05T10:00:00+00:00');
    });

    test('senza registro non conta niente: un orario senza riga non è «saltato» se nessuno guardava (visto a video, 154 saltati)', function () {
        rdgRiga('check-updates', '2026-12-04 04:00:00', '2026-12-04 04:00:01', 'non_riuscito', false, 'Il server degli aggiornamenti non risponde');
        test()->travelTo(Carbon::parse('2026-12-05 10:00:00', 'UTC'));
        $schedule = new Schedule();
        $schedule->call(fn () => 0)->name('check-updates')->dailyAt('04:00');

        $scheda = SchedaDelPianificatore::per(rdgUtente(), $schedule);

        expect($scheda['registro_dal'])->toBeNull()
            ->and($scheda['esiti'])->toBe(['fatti' => 0, 'recuperati' => 0, 'saltati' => 0, 'non_riusciti' => 0])
            ->and($scheda['esiti_dal'])->toBe('2026-12-05T10:00:00+00:00')
            ->and($scheda['ultimo_non_riuscito'])->toBeNull();
    });

    test('nella richiesta web, dove la console non è partita e la pianificazione è vuota, la scheda la avvia per leggere i lavori', function () {
        // L'utente prima: il seme dei ruoli passa dalla console e la avvierebbe lui.
        $utente = rdgUtente();
        // Lo stato di una richiesta web: la console non ha caricato `routes/console.php`, la pianificazione non ha eventi.
        (fn () => $this->commandsLoaded = false)->call(app(\Illuminate\Contracts\Console\Kernel::class));
        app()->forgetInstance(Schedule::class);
        \Illuminate\Support\Facades\Schedule::clearResolvedInstance(Schedule::class);
        expect(app(Schedule::class)->events())->toBe([]);

        $scheda = SchedaDelPianificatore::per($utente);

        expect(collect($scheda['lavori'])->pluck('nome')->all())->toBe(RegistroDeiGiri::LAVORI)
            ->and(collect(app(Schedule::class)->events())->where('description', 'check-updates'))->toHaveCount(1);
        // Una seconda lettura non li registra due volte.
        SchedaDelPianificatore::per($utente);
        expect(collect(app(Schedule::class)->events())->where('description', 'check-updates'))->toHaveCount(1);
    });

    test('la dashboard la porta come prop differita a chi vede la barra delle schede', function () {
        $this->withoutVite();
        $admin = rdgUtente();

        $iniziale = $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->viewData('page');

        expect($iniziale['deferredProps'] ?? [])->toHaveKey('pianificatore')
            ->and($iniziale['deferredProps']['pianificatore'])->toBe(['pianificatore_scheda'])
            ->and($iniziale['props'])->not->toHaveKey('pianificatore_scheda');
    });
});

test('la migrazione interrotta dopo le tabelle e prima degli indici si riprende e li mette', function () {
    $migrazione = require database_path('migrations/2026_12_16_110000_create_registro_dei_giri_del_pianificatore.php');
    Schema::table('pianificatore_ore', fn ($t) => $t->dropUnique('pianificatore_ore_ora_unique'));
    Schema::table('pianificatore_esiti', fn ($t) => $t->dropIndex('pianificatore_esiti_lavoro_dovuto_il_index'));

    $migrazione->up();

    expect(Schema::hasIndex('pianificatore_ore', 'pianificatore_ore_ora_unique'))->toBeTrue()
        ->and(Schema::hasIndex('pianificatore_esiti', 'pianificatore_esiti_lavoro_dovuto_il_index'))->toBeTrue()
        ->and(Schema::hasIndex('pianificatore_esiti', 'pianificatore_esiti_partito_il_index'))->toBeTrue();
});
