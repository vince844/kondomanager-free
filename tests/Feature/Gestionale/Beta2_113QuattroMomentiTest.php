<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2, tappa 1 — i quattro momenti dell'esercizio nel database e il campo «Stato» che va via (progetto dell'apertura, sezione 1).
 *
 * La migrazione (decisioni 1093, 1118, 1120, 1127; scettico del progetto A3 e A6): un `chiuso` diventa `terminato` se il suo periodo non è finito o è finito da meno di
 * 180 giorni, gli altri `bloccato`; con più `aperto` nello stesso condominio il più recente resta in corso e gli altri terminano; un terminato con dopo di sé un
 * approvato o un bloccato diventa bloccato. Rilanciata, non cambia niente: neanche un anno dopo, quando il «da meno di 180 giorni» non varrebbe più.
 *
 * Il campo «Stato» (Coda 295, decisione 1082; scettico M6 e M7): la modifica non lo accetta più e non cambia le date di un esercizio che non è in corso;
 * la creazione sceglie lo stato da sola e rifiuta un esercizio dopo quello in corso, che nasce solo dall'apertura. La creazione è la funzione unica degli
 * esercizi (`CreazioneDellEsercizio`): la pagina «Nuovo esercizio» non c'è più, e il suo indirizzo porta al wizard del condominio (decisione 1216).
 *
 * Che cosa non copre: la migrazione su MySQL, con l'ENUM allargato e ristretto in tre tempi; la suite gira su SQLite, dove la colonna è una stringa. La
 * prova su MySQL è del laboratorio (scettico A3).
 */

use App\Exceptions\Gestionale\AnnoPassatoNonSiCreaException;
use App\Exceptions\Gestionale\EsercizioDaAprireException;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\User;
use App\Services\Gestionale\Esercizi\CreazioneDellEsercizio;
use App\Services\Gestionale\Esercizi\StatoDellEsercizioNuovo;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    $permesso = Permission::firstOrCreate(['name' => 'Accesso pannello amministratore', 'guard_name' => 'web']);
    $ruolo = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $ruolo->givePermissionTo($permesso);
    $this->user = User::factory()->create();
    $this->user->assignRole($ruolo);
});

function qmMigrazione(): object
{
    return require database_path('migrations/2026_12_06_100000_quattro_momenti_degli_esercizi.php');
}

function qmEsercizio(int $condominioId, string $nome, string $dal, string $al, string $stato): int
{
    return DB::table('esercizi')->insertGetId(['condominio_id' => $condominioId, 'nome' => $nome, 'descrizione' => $nome, 'data_inizio' => $dal,
        'data_fine' => $al, 'stato' => $stato, 'created_at' => now(), 'updated_at' => now()]);
}

/** @param array<string, int> $ids nome => id @return array<string, string> nome => stato */
function qmStati(array $ids): array
{
    $stati = DB::table('esercizi')->whereIn('id', $ids)->pluck('stato', 'id')->all();

    return array_map(fn (int $id) => $stati[$id], $ids);
}

it('la migrazione porta i chiusi, i doppi aperti e i terminati prima di un bloccato ai quattro momenti, e rilanciata non cambia niente', function () {
    // La migrazione il 06/12/2026 a Roma: 180 giorni prima è il 09/06/2026.
    $this->travelTo(Carbon::parse('2026-12-06 10:00', 'Europe/Rome'));
    $c = fn () => Condominio::factory()->create()->id;

    $ids = [];
    // Il chiuso a mano dopo il rendiconto (decisione 1092): finito da più di 180 giorni, bloccato; l'aperto dopo resta in corso.
    $vecchio = $c();
    $ids['vecchio 2025'] = qmEsercizio($vecchio, 'Esercizio 2025', '2025-01-01', '2025-12-31', 'chiuso');
    $ids['vecchio 2026'] = qmEsercizio($vecchio, 'Esercizio 2026', '2026-01-01', '2026-12-31', 'aperto');
    // Il giro a tre passi a metà (scettico A4 (i)): il 2026 chiuso a dicembre, mentre il suo periodo non è finito, e il 2027 già aperto.
    $giro = $c();
    $ids['giro 2026'] = qmEsercizio($giro, 'Esercizio 2026', '2026-01-01', '2026-12-31', 'chiuso');
    $ids['giro 2027'] = qmEsercizio($giro, 'Esercizio 2027', '2027-01-01', '2027-12-31', 'aperto');
    // Un anno non solare finito il 30/06/2026, 159 giorni prima: terminato.
    $nonSolare = $c();
    $ids['non solare 2025/26'] = qmEsercizio($nonSolare, 'Esercizio 2025/2026', '2025-07-01', '2026-06-30', 'chiuso');
    $ids['non solare 2026/27'] = qmEsercizio($nonSolare, 'Esercizio 2026/2027', '2026-07-01', '2027-06-30', 'aperto');
    // Il bordo dei 180 giorni: finito il 10/06/2026 (179 giorni) terminato, finito il 09/06/2026 (180 giorni) bloccato.
    $bordo179 = $c();
    $ids['179 giorni'] = qmEsercizio($bordo179, 'Esercizio A', '2025-06-11', '2026-06-10', 'chiuso');
    qmEsercizio($bordo179, 'Esercizio B', '2026-06-11', '2027-06-10', 'aperto');
    $bordo180 = $c();
    $ids['180 giorni'] = qmEsercizio($bordo180, 'Esercizio A', '2025-06-10', '2026-06-09', 'chiuso');
    qmEsercizio($bordo180, 'Esercizio B', '2026-06-10', '2027-06-09', 'aperto');
    // Due aperti dall'importazione (decisione 1093): il più recente resta in corso, l'altro termina.
    $doppi = $c();
    $ids['doppi 2025'] = qmEsercizio($doppi, 'Esercizio 2025', '2025-01-01', '2025-12-31', 'aperto');
    $ids['doppi 2026'] = qmEsercizio($doppi, 'Esercizio 2026', '2026-01-01', '2026-12-31', 'aperto');
    // A pari data d'inizio vince l'ultimo scritto, come in `apertoPiuRecente`.
    $pari = $c();
    $ids['pari primo'] = qmEsercizio($pari, 'Esercizio uno', '2026-01-01', '2026-12-31', 'aperto');
    $ids['pari secondo'] = qmEsercizio($pari, 'Esercizio due', '2026-01-01', '2026-12-31', 'aperto');
    // Un solo aperto con la fine passata e nessun successivo: resta in corso (è il gennaio prima dell'apertura).
    $solo = $c();
    $ids['solo 2025'] = qmEsercizio($solo, 'Esercizio 2025', '2025-01-01', '2025-12-31', 'aperto');
    // Il caso dello scettico A6: 2024 aperto dall'importazione, 2025 chiuso da più di 180 giorni, 2026 aperto. Il 2024 terminerebbe, ma ha dopo di sé
    // un bloccato: diventa bloccato anche lui (un terminato non sta mai prima di un approvato o di un bloccato).
    $importato = $c();
    $ids['importato 2024'] = qmEsercizio($importato, 'Esercizio 2024', '2024-01-01', '2024-12-31', 'aperto');
    $ids['importato 2025'] = qmEsercizio($importato, 'Esercizio 2025', '2025-01-01', '2025-12-31', 'chiuso');
    $ids['importato 2026'] = qmEsercizio($importato, 'Esercizio 2026', '2026-01-01', '2026-12-31', 'aperto');

    $attesi = [
        'vecchio 2025' => 'bloccato', 'vecchio 2026' => 'aperto',
        'giro 2026' => 'terminato', 'giro 2027' => 'aperto',
        'non solare 2025/26' => 'terminato', 'non solare 2026/27' => 'aperto',
        '179 giorni' => 'terminato', '180 giorni' => 'bloccato',
        'doppi 2025' => 'terminato', 'doppi 2026' => 'aperto',
        'pari primo' => 'terminato', 'pari secondo' => 'aperto',
        'solo 2025' => 'aperto',
        'importato 2024' => 'bloccato', 'importato 2025' => 'bloccato', 'importato 2026' => 'aperto',
    ];

    $migrazione = qmMigrazione();
    $migrazione->up();
    expect(qmStati($ids))->toBe($attesi);

    // Rilanciata (la ripresa dopo un'interruzione), e un anno dopo: i terminati restano terminati.
    $migrazione->up();
    $this->travelTo(Carbon::parse('2027-12-06 10:00', 'Europe/Rome'));
    $migrazione->up();
    expect(qmStati($ids))->toBe($attesi);
});

it('la migrazione interrotta a metà delle righe si riprende: le righe già portate restano, le altre arrivano', function () {
    $this->travelTo(Carbon::parse('2026-12-06 10:00', 'Europe/Rome'));
    $c = Condominio::factory()->create()->id;
    // Il primo passo sulle righe è già stato fatto per il 2024 (bloccato), non per il 2025; i due aperti sono ancora due.
    $ids = [
        '2024' => qmEsercizio($c, 'Esercizio 2024', '2024-01-01', '2024-12-31', 'bloccato'),
        '2025' => qmEsercizio($c, 'Esercizio 2025', '2025-01-01', '2025-12-31', 'chiuso'),
        '2026' => qmEsercizio($c, 'Esercizio 2026', '2026-01-01', '2026-12-31', 'aperto'),
        '2027' => qmEsercizio($c, 'Esercizio 2027', '2027-01-01', '2027-12-31', 'aperto'),
    ];

    qmMigrazione()->up();

    expect(qmStati($ids))->toBe(['2024' => 'bloccato', '2025' => 'bloccato', '2026' => 'terminato', '2027' => 'aperto']);
});

/**
 * Decisione 1127: il giro a tre passi di oggi (creare il 2027 «chiuso», chiudere il 2026, aprire il 2027) lasciato a metà. R1: un chiuso che comincia
 * dopo la fine dell'aperto (senza aperti: dopo oggi) è bloccato, e il wizard lo aprirà con le sue date; R2: senza aperto, il terminato più recente
 * torna in corso; R3: la 1120 guarda solo gli approvati e i bloccati che cominciano prima dell'in corso.
 */
it('il giro a tre passi lasciato a metà: dopo ogni passo, con la migrazione a dicembre e a febbraio (decisione 1127)', function (string $giorno, array $stati, array $attesi) {
    $this->travelTo(Carbon::parse($giorno . ' 10:00', 'Europe/Rome'));
    $c = Condominio::factory()->create()->id;
    $ids = [
        '2026' => qmEsercizio($c, 'Esercizio 2026', '2026-01-01', '2026-12-31', $stati[0]),
        '2027' => qmEsercizio($c, 'Esercizio 2027', '2027-01-01', '2027-12-31', $stati[1]),
    ];

    $migrazione = qmMigrazione();
    $migrazione->up();
    expect(qmStati($ids))->toBe($attesi);

    $migrazione->up();
    expect(qmStati($ids))->toBe($attesi);
})->with([
    'dopo il passo 1, il 10/12/2026' => ['2026-12-10', ['aperto', 'chiuso'], ['2026' => 'aperto', '2027' => 'bloccato']],
    'dopo il passo 2, il 10/12/2026' => ['2026-12-10', ['chiuso', 'chiuso'], ['2026' => 'aperto', '2027' => 'bloccato']],
    'dopo il passo 3, il 10/12/2026' => ['2026-12-10', ['chiuso', 'aperto'], ['2026' => 'terminato', '2027' => 'aperto']],
    'dopo il passo 1, il 20/02/2027' => ['2027-02-20', ['aperto', 'chiuso'], ['2026' => 'aperto', '2027' => 'bloccato']],
    'dopo il passo 2, il 20/02/2027' => ['2027-02-20', ['chiuso', 'chiuso'], ['2026' => 'terminato', '2027' => 'aperto']],
    'dopo il passo 3, il 20/02/2027' => ['2027-02-20', ['chiuso', 'aperto'], ['2026' => 'terminato', '2027' => 'aperto']],
]);

it('un condominio con soli chiusi vecchi resta senza esercizio in corso, come prima della migrazione (decisione 1127)', function () {
    $this->travelTo(Carbon::parse('2026-12-10 10:00', 'Europe/Rome'));
    $c = Condominio::factory()->create()->id;
    $ids = [
        '2023' => qmEsercizio($c, 'Esercizio 2023', '2023-01-01', '2023-12-31', 'chiuso'),
        '2024' => qmEsercizio($c, 'Esercizio 2024', '2024-01-01', '2024-12-31', 'chiuso'),
    ];

    qmMigrazione()->up();

    expect(qmStati($ids))->toBe(['2023' => 'bloccato', '2024' => 'bloccato']);
});

it('R1 guarda la fine dell\'aperto più recente, e il bloccato dopo l\'in corso non blocca chi gli sta prima (decisione 1127, R1 e R3)', function () {
    $this->travelTo(Carbon::parse('2026-12-10 10:00', 'Europe/Rome'));
    // Due aperti con un chiuso in mezzo: conta la fine dell'aperto più recente (il 2027), e il 2026 chiuso segue la 1118.
    $doppi = Condominio::factory()->create()->id;
    $ids = [
        'doppi 2025' => qmEsercizio($doppi, 'Esercizio 2025', '2025-01-01', '2025-12-31', 'aperto'),
        'doppi 2026' => qmEsercizio($doppi, 'Esercizio 2026', '2026-01-01', '2026-12-31', 'chiuso'),
        'doppi 2027' => qmEsercizio($doppi, 'Esercizio 2027', '2027-01-01', '2027-12-31', 'aperto'),
    ];
    // Un anno non solare finito il 30/06/2026 (163 giorni prima), quello in corso, e il successivo già creato «chiuso»: il successivo è bloccato (R1), ma
    // comincia dopo l'in corso e non rende bloccato il terminato (R3).
    $nonSolare = Condominio::factory()->create()->id;
    $ids += [
        'non solare 2025/26' => qmEsercizio($nonSolare, 'Esercizio 2025/2026', '2025-07-01', '2026-06-30', 'chiuso'),
        'non solare 2026/27' => qmEsercizio($nonSolare, 'Esercizio 2026/2027', '2026-07-01', '2027-06-30', 'aperto'),
        'non solare 2027/28' => qmEsercizio($nonSolare, 'Esercizio 2027/2028', '2027-07-01', '2028-06-30', 'chiuso'),
    ];

    qmMigrazione()->up();

    expect(qmStati($ids))->toBe([
        'doppi 2025' => 'terminato', 'doppi 2026' => 'terminato', 'doppi 2027' => 'aperto',
        'non solare 2025/26' => 'terminato', 'non solare 2026/27' => 'aperto', 'non solare 2027/28' => 'bloccato',
    ]);
});

it('la colonna dello stato nasce «aperto» quando non lo si dice', function () {
    $id = DB::table('esercizi')->insertGetId(['condominio_id' => Condominio::factory()->create()->id, 'nome' => 'Esercizio 2026',
        'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31', 'created_at' => now(), 'updated_at' => now()]);

    expect(DB::table('esercizi')->where('id', $id)->value('stato'))->toBe('aperto');
});

it('i predicati dei quattro momenti', function (string $stato, bool $inCorso, bool $terminato, bool $scrivibile, bool $chiuso) {
    $e = new Esercizio(['stato' => $stato]);

    expect([$e->inCorso(), $e->terminato(), $e->scrivibile(), $e->chiusoAllaScrittura()])->toBe([$inCorso, $terminato, $scrivibile, $chiuso])
        ->and([Esercizio::statoScrivibile($stato), Esercizio::statoChiusoAllaScrittura($stato)])->toBe([$scrivibile, $chiuso]);
})->with([
    'in corso' => ['aperto', true, false, true, false],
    'terminato' => ['terminato', false, true, true, false],
    'approvato' => ['approvato', false, false, false, true],
    'bloccato' => ['bloccato', false, false, false, true],
]);

it('nessun esercizio non è né scrivibile né chiuso alla scrittura', function () {
    expect(Esercizio::statoScrivibile(null))->toBeFalse()
        ->and(Esercizio::statoChiusoAllaScrittura(null))->toBeFalse();
});

/** Un condominio con il 2025 e il 2026 negli stati dati. */
function qmCondominio(string $stato2025 = 'terminato', string $stato2026 = 'aperto'): array
{
    $c = Condominio::factory()->create();

    return [
        'c' => $c,
        2025 => Esercizio::find(qmEsercizio($c->id, 'Esercizio 2025', '2025-01-01', '2025-12-31', $stato2025)),
        2026 => Esercizio::find(qmEsercizio($c->id, 'Esercizio 2026', '2026-01-01', '2026-12-31', $stato2026)),
    ];
}

function qmModifica($test, Condominio $c, Esercizio $e, array $campi): \Illuminate\Testing\TestResponse
{
    return $test->actingAs($test->user)->from('/modifica')->put(route('admin.gestionale.esercizi.update', [$c, $e]), $campi + [
        'nome' => $e->nome, 'descrizione' => $e->nome, 'data_inizio' => $e->data_inizio->format('Y-m-d'), 'data_fine' => $e->data_fine->format('Y-m-d'),
    ]);
}

/** L'esercizio nuovo dalla funzione unica degli esercizi, con le sovrapposizioni rifiutate come le rifiutava la pagina «Nuovo esercizio». */
function qmNuovo(Condominio $c, string $nome, string $dal, string $al): Esercizio
{
    return app(CreazioneDellEsercizio::class)->crea($c, ['nome' => $nome, 'descrizione' => $nome, 'data_inizio' => $dal, 'data_fine' => $al],
        rifiutaSovrapposizioni: true)->esercizio;
}

it('la modifica dell\'esercizio non cambia più lo stato: il campo non c\'è (Coda 295)', function () {
    $s = qmCondominio();

    qmModifica($this, $s['c'], $s[2026], ['nome' => 'Esercizio 2026 ordinario', 'stato' => 'bloccato'])->assertSessionHasNoErrors();

    expect($s[2026]->fresh()->only(['nome', 'stato']))->toBe(['nome' => 'Esercizio 2026 ordinario', 'stato' => 'aperto']);
});

it('le date dell\'esercizio in corso si cambiano ancora', function () {
    $s = qmCondominio();

    qmModifica($this, $s['c'], $s[2026], ['data_fine' => '2027-01-31'])->assertSessionHasNoErrors();

    expect($s[2026]->fresh()->data_fine->toDateString())->toBe('2027-01-31');
});

it('le date di un esercizio che non è in corso non si cambiano più; il nome sì (scettico M6)', function (string $stato) {
    $s = qmCondominio($stato);

    qmModifica($this, $s['c'], $s[2025], ['data_fine' => '2025-11-30'])
        ->assertSessionHasErrors(['data_fine' => 'Le date dell\'esercizio «Esercizio 2025» non si cambiano più: le registrazioni stanno nell\'esercizio della loro data, e cambiarle le sposterebbe da un anno all\'altro. Si cambiano solo le date dell\'esercizio in corso.']);
    expect($s[2025]->fresh()->data_fine->toDateString())->toBe('2025-12-31');

    qmModifica($this, $s['c'], $s[2025], ['nome' => 'Esercizio 2025 rinominato'])->assertSessionHasNoErrors();
    expect($s[2025]->fresh()->only(['nome', 'stato']))->toBe(['nome' => 'Esercizio 2025 rinominato', 'stato' => $stato]);
})->with(['terminato', 'approvato', 'bloccato']);

it('il primo esercizio di un condominio nasce in corso', function () {
    // Dalla pagina non si arriva a un condominio senza esercizi: `EnsureCondominioHasEsercizio` ne crea uno alla prima richiesta. Si chiede alla regola.
    expect(StatoDellEsercizioNuovo::per(Condominio::factory()->create()->id, '2026-01-01'))->toBe('aperto');
});

it('un anno prima dell\'esercizio in corso non si crea a mano: la frase dice dove vanno le fatture, i debiti e la storia', function () {
    $s = qmCondominio();

    expect(fn () => qmNuovo($s['c'], 'Esercizio 2024', '2024-01-01', '2024-12-31'))->toThrow(AnnoPassatoNonSiCreaException::class,
        'Il 2024 viene prima dell\'«Esercizio 2026»: un anno passato non si crea a mano. '
        . 'Le fatture rimaste del 2024 si registrano come pregresse nel 2026, i debiti dell\'anno prima si scrivono nella pagina dei saldi, e la storia degli anni passati entra '
        . 'con l\'importazione.');

    expect(Esercizio::where('condominio_id', $s['c']->id)->where('nome', 'Esercizio 2024')->exists())->toBeFalse();
});

it('un anno prima di un bloccato o di un approvato non si crea a mano nemmeno senza un in corso', function (string $dopo) {
    $s = qmCondominio($dopo);

    expect(fn () => qmNuovo($s['c'], 'Esercizio 2024', '2024-01-01', '2024-12-31'))->toThrow(AnnoPassatoNonSiCreaException::class);

    expect(Esercizio::where('condominio_id', $s['c']->id)->where('nome', 'Esercizio 2024')->exists())->toBeFalse();
})->with(['bloccato', 'approvato']);

it('un esercizio dopo quello in corso non nasce dalla funzione unica: si apre con «Apri», con il codice del pulsante; l\'indirizzo di «Nuovo esercizio» porta al wizard (scettico M5, M7; decisione 1216)', function () {
    $s = qmCondominio();

    try {
        qmNuovo($s['c'], 'Esercizio 2027', '2027-01-01', '2027-12-31');
        $this->fail('Doveva rifiutare.');
    } catch (EsercizioDaAprireException $e) {
        expect($e->codice())->toBe(EsercizioDaAprireException::CODICE)
            ->and($e->getMessage())->toBe('L\'esercizio dopo quello in corso («Esercizio 2026») non si crea da qui: si apre con «Apri il 2027» dall\'elenco degli esercizi, dal 01/01/2027.');
    }
    expect(Esercizio::where('condominio_id', $s['c']->id)->count())->toBe(2);

    // La pagina che lo rifiutava non c'è più: il suo indirizzo apre il wizard di questo condominio.
    $this->actingAs($this->user)->get(route('admin.gestionale.esercizi.create', [$s['c']]))
        ->assertRedirect(route('admin.gestionale.esercizi.apertura', [$s['c']]));
});

it('con tutti gli esercizi chiusi alla scrittura, l\'anno dopo l\'ultimo nasce in corso', function () {
    $s = qmCondominio('bloccato', 'bloccato');

    expect(qmNuovo($s['c'], 'Esercizio 2027', '2027-01-01', '2027-12-31')->stato)->toBe('aperto');
});
