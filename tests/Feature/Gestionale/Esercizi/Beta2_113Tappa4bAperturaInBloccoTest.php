<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2: «Apri gli esercizi» (tappa 4b, decisioni 1109 e 1173), dalla Coda 990 (decisione 1195) la fila dei wizard, lato server.
 *
 * Il caso della bozza, il 04/01/2027: Via Roma 12; Via Bianchi 4 con 2 registrazioni datate nel 2027 e scritte nel 2026; Corso Italia 30 con
 * «Rifacimento facciata» che continua; Via Verdi 9 con un piano del 2026 in bozza; Largo Augusto 3 con l'esercizio in corso non ancora finito (fuori
 * dalla fila). La pagina non apre niente: ogni condominio si apre con il suo wizard, che torna qui; «Aperto oggi» è un riepilogo dell'apertura di oggi.
 */

use App\Http\Controllers\Gestionale\Esercizi\AperturaEsercizioController;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\User;
use App\Services\Gestionale\Esercizi\AperturaDellEsercizio;
use App\Services\Gestionale\Esercizi\AperturaInBlocco;
use App\Services\Gestionale\Esercizi\RiepilogoDellApertura;
use Illuminate\Support\Facades\Route;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

require_once __DIR__ . '/../Beta51PianoRateScenario.php';

uses(RefreshDatabase::class);

// Il clic scrive il riepilogo dell'apertura in PDF (1154): sul disco finto, non in quello della cartella.
beforeEach(fn () => Storage::fake('local'));

/**
 * Un condominio con il 2026 in corso e l'ordinaria con Pulizie a € 1.230,00, costruito a gennaio 2026 e lasciato al 10/12/2026.
 * `pronto`: il preventivo tutto a rate ed emesso, niente da guardare. `bozza`: un piano del 2026 in bozza, che il clic non porta avanti (1124).
 */
function ap4bCondominio($test, string $nome, string $come = 'pronto'): Beta51Scenario
{
    $test->travelTo('2026-01-10 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['4' => 600, '5' => 400])->titolare('4', 'rossi')->titolare('5', 'verdi')->gestione('Ordinaria');
    app(\App\Services\CondominioService::class)->ensureDefaultConti($s->c);
    $s->voce('Ordinaria', 'Pulizie', 123000, ['Proprietà' => 100]);
    $s->c->update(['nome' => $nome]);
    if ($come === 'facciata') {
        $s->gestione('Rifacimento facciata', 'straordinaria');
        DB::table('gestioni')->where('id', $s->gestioni['Rifacimento facciata']['g']->id)->update(['data_fine' => '2027-06-30']);
    }
    $test->travelTo('2026-12-10 10:00:00');
    if ($come === 'bozza') {
        $s->pianoOrdinario('Rate 2026 bis', 'Ordinaria', bozza: true);
    } elseif ($come === 'senza_piano') {
        // Il preventivo c'è e nessun piano lo chiede: l'unico controllo è «non sono a rate» (1181).
    } else {
        $s->pianoOrdinario('Preventivo 2026', 'Ordinaria', numeroRate: 4, primaScadenza: '2026-02-05', capitoli: true)->genera('Preventivo 2026');
        $s->emetti('Preventivo 2026', '2026-12-31')->assertSessionHasNoErrors();
    }

    return $s;
}

/** Una scrittura del 2026 con la data dopo la fine dell'anno: la registrazione «oltre il confine». */
function ap4bOltreIlConfine(Beta51Scenario $s, string $giorno, int $importo): void
{
    $adesso = now()->format('Y-m-d H:i:s');
    $conti = DB::table('conti_contabili')->where('condominio_id', $s->c->id)->whereIn('codice', ['AP4B-C', 'AP4B-D'])->pluck('id', 'codice')->all();
    $costi = $conti['AP4B-C'] ?? DB::table('conti_contabili')->insertGetId(['condominio_id' => $s->c->id, 'codice' => 'AP4B-C', 'nome' => 'Costi', 'tipo' => 'costo',
        'categoria' => 'costi', 'created_at' => $adesso, 'updated_at' => $adesso]);
    $debiti = $conti['AP4B-D'] ?? DB::table('conti_contabili')->insertGetId(['condominio_id' => $s->c->id, 'codice' => 'AP4B-D', 'nome' => 'Debiti', 'tipo' => 'passivo',
        'categoria' => 'debiti', 'created_at' => $adesso, 'updated_at' => $adesso]);
    $sc = DB::table('scritture_contabili')->insertGetId(['condominio_id' => $s->c->id, 'gestione_id' => $s->gestioni['Ordinaria']['g']->id, 'esercizio_id' => $s->e->id,
        'data_registrazione' => $giorno, 'data_competenza' => $giorno, 'numero_protocollo' => 'AP4B-' . $giorno . '-' . $importo, 'causale' => 'Fattura del ' . $giorno,
        'tipo_movimento' => 'altro', 'stato' => 'registrata', 'created_at' => $adesso, 'updated_at' => $adesso]);
    DB::table('righe_scritture')->insert([
        ['scrittura_id' => $sc, 'conto_contabile_id' => $costi, 'tipo_riga' => 'dare', 'importo' => $importo, 'created_at' => $adesso, 'updated_at' => $adesso],
        ['scrittura_id' => $sc, 'conto_contabile_id' => $debiti, 'tipo_riga' => 'avere', 'importo' => $importo, 'created_at' => $adesso, 'updated_at' => $adesso],
    ]);
}

/** I sei condomini della bozza che servono qui, e l'amministratore: restituisce [i condomini per nome, l'amministratore]. */
function ap4bCaso($test): array
{
    $roma = ap4bCondominio($test, 'Via Roma 12');
    $bianchi = ap4bCondominio($test, 'Via Bianchi 4');
    ap4bOltreIlConfine($bianchi, '2027-01-02', 70000);
    ap4bOltreIlConfine($bianchi, '2027-01-03', 48000);
    $italia = ap4bCondominio($test, 'Corso Italia 30', 'facciata');
    $verdi = ap4bCondominio($test, 'Via Verdi 9', 'bozza');
    // Largo Augusto 3: ha già il 2027 in corso, non finito.
    $largo = Condominio::factory()->create(['nome' => 'Largo Augusto 3']);
    Esercizio::factory()->create(['condominio_id' => $largo->id, 'nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'stato' => Esercizio::IN_CORSO]);
    $test->travelTo('2027-01-04 10:00:00');

    return [['roma' => $roma, 'bianchi' => $bianchi, 'italia' => $italia, 'verdi' => $verdi, 'largo' => $largo], $roma->admin];
}

/** Le query del log che leggono gli esercizi o i condomini: quelle del conto (i permessi dell'utente sono un'altra cosa). */
function ap4bQueryDelConto(): int
{
    return count(array_filter(DB::getQueryLog(), fn ($q) => str_contains($q['query'], 'from "esercizi"') || str_contains($q['query'], 'from "condomini"')));
}

function ap4bPagina($test, User $admin): array
{
    return $test->actingAs($admin)->get(route('admin.esercizi.apertura-in-blocco'))->assertOk()->viewData('page')['props'];
}

/** Il clic del wizard di un condominio, con il ritorno alla fila: le proposte del 2027, «Parti dagli importi del 2026». */
function ap4bApriColWizard($test, User $admin, Beta51Scenario $s, array $gestioni = [])
{
    return $test->actingAs($admin)->post(route('admin.gestionale.esercizi.apertura.store', ['condominio' => $s->c->id]), ['nome' => 'Esercizio 2027',
        'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'gestioni' => $gestioni, 'preventivo' => 'importi', 'ritorno' => '/admin/apri-gli-esercizi']);
}

/** La prop `fila` del wizard di un condominio aperto dalla riga della pagina. */
function ap4bFilaDelWizard($test, User $admin, string $nome): mixed
{
    $url = collect(ap4bPagina($test, $admin)['righe'])->firstWhere('nome', $nome)['wizard'];

    return $test->actingAs($admin)->get($url)->assertOk()->viewData('page')['props']['fila'];
}

it('la fila del 04/01/2027: quattro da aprire per nome, l\'esercizio da chiudere con il giorno della fine, il wizard con il ritorno; Largo Augusto si conta', function () {
    [$c, $admin] = ap4bCaso($this);

    $p = ap4bPagina($this, $admin);
    $righe = collect($p['righe'])->keyBy('nome');

    expect(collect($p['righe'])->pluck('nome')->all())->toBe(['Corso Italia 30', 'Via Bianchi 4', 'Via Roma 12', 'Via Verdi 9'])
        ->and(collect($p['righe'])->pluck('stato')->unique()->all())->toBe(['da_aprire'])
        ->and($p['non_finiti'])->toBe(1)
        ->and($p['elenco'])->toBe(route('condomini.index', [], false));

    $roma = $righe['Via Roma 12'];
    expect($roma['uscente'])->toBe(['id' => $c['roma']->e->id, 'nome' => 'Esercizio 2026', 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31'])
        ->and($roma['wizard'])->toBe('/admin/gestionale/' . $c['roma']->c->id . '/esercizi/apertura?ritorno=%2Fadmin%2Fapri-gli-esercizi')
        ->and($roma['avviso'])->toBeNull()
        ->and($roma['nuovo'])->toBeNull()->and($roma['riepilogo'])->toBeNull()->and($roma['piano_rate'])->toBeNull();

    // Niente gestioni né preventivo nella riga: sono nel wizard.
    expect(array_keys($roma))->toBe(['condominio_id', 'nome', 'stato', 'uscente', 'da_guardare', 'avviso', 'apribile', 'wizard', 'nuovo', 'riepilogo', 'piano_rate'])
        ->and($roma['apribile'])->toBeTrue();
});

it('«Controlli» è il numero dei controlli da guardare del passo 1 del wizard, per ogni condominio: Via Roma 12 nessuno, Via Bianchi 4 nessuno (le sue registrazioni passano al clic), Via Verdi 9 due', function () {
    [$c, $admin] = ap4bCaso($this);
    $righe = collect(ap4bPagina($this, $admin)['righe'])->keyBy('nome');

    foreach (['roma' => 'Via Roma 12', 'bianchi' => 'Via Bianchi 4', 'italia' => 'Corso Italia 30', 'verdi' => 'Via Verdi 9'] as $chi => $nome) {
        $this->actingAs($admin);
        $delWizard = collect(AperturaDellEsercizio::pagina($c[$chi]->c)['controlli'])->where('livello', 'da_guardare')->count();
        expect($righe[$nome]['da_guardare'])->toBe($delWizard);
    }
    // Via Bianchi 4: le 2 registrazioni oltre il confine passano al clic (per sapere, non da guardare). Via Verdi 9: il piano in bozza, e Pulizie che nessun piano chiede.
    expect($righe->map(fn ($r) => $r['da_guardare'])->all())->toBe(['Corso Italia 30' => 0, 'Via Bianchi 4' => 0, 'Via Roma 12' => 0, 'Via Verdi 9' => 2]);
});

it('il wizard aperto dalla fila riceve gli aperti oggi e il prossimo: «aperti oggi: 0 di 4», il prossimo è il primo da aprire per nome tolto lui', function () {
    [$c, $admin] = ap4bCaso($this);

    expect(ap4bFilaDelWizard($this, $admin, 'Corso Italia 30'))->toBe(['aperti' => 0, 'totale' => 4, 'prossimo' => 'Via Bianchi 4', 'oggi' => '2027-01-04'])
        // Aperto fuori ordine: il prossimo è quello che la barra in fondo dirà tornando, il primo della pagina.
        ->and(ap4bFilaDelWizard($this, $admin, 'Via Roma 12'))->toBe(['aperti' => 0, 'totale' => 4, 'prossimo' => 'Corso Italia 30', 'oggi' => '2027-01-04']);

    // Senza il ritorno alla fila, o con il ritorno agli esercizi del condominio, niente fila.
    $s = $c['roma'];
    $senza = $this->actingAs($admin)->get(route('admin.gestionale.esercizi.apertura', ['condominio' => $s->c->id]))->assertOk()->viewData('page')['props'];
    $esercizi = $this->actingAs($admin)->get(route('admin.gestionale.esercizi.apertura', ['condominio' => $s->c->id, 'ritorno' => '/admin/gestionale/' . $s->c->id . '/esercizi']))
        ->assertOk()->viewData('page')['props'];
    expect($senza['fila'])->toBeNull()->and($esercizi['fila'])->toBeNull();
});

it('il clic del wizard torna alla fila: Via Roma 12 «Aperto oggi» al suo posto, con il riepilogo e il piano rate; il wizard del prossimo dice «aperti oggi: 1 di 4»', function () {
    [$c, $admin] = ap4bCaso($this);
    $s = $c['roma'];

    ap4bApriColWizard($this, $admin, $s)->assertRedirect('/admin/apri-gli-esercizi');

    $p = ap4bPagina($this, $admin);
    $righe = collect($p['righe'])->keyBy('nome');
    $nuovo = Esercizio::where('condominio_id', $s->c->id)->where('stato', Esercizio::IN_CORSO)->sole();
    $roma = $righe['Via Roma 12'];

    expect(collect($p['righe'])->pluck('nome')->all())->toBe(['Corso Italia 30', 'Via Bianchi 4', 'Via Roma 12', 'Via Verdi 9'])
        ->and($roma['stato'])->toBe('aperto_oggi')
        ->and($roma['uscente'])->toMatchArray(['id' => $s->e->id, 'nome' => 'Esercizio 2026', 'data_fine' => '2026-12-31'])
        ->and($s->e->fresh()->stato)->toBe(Esercizio::TERMINATO)
        ->and($roma['nuovo'])->toBe(['nome' => 'Esercizio 2027', 'anni' => '2027'])
        ->and($roma['riepilogo'])->toBe(RiepilogoDellApertura::indirizzo($s->c, $nuovo))
        ->and($roma['piano_rate'])->toBe(AperturaDellEsercizio::indirizzoDelPianoRate($s->c, $nuovo))
        ->and($roma['wizard'])->toBeNull()->and($roma['da_guardare'])->toBeNull()
        // Il 2027 di Via Roma 12 è in corso e non finito, ma è aperto oggi: non si conta fra i non finiti.
        ->and($p['non_finiti'])->toBe(1);

    expect(ap4bFilaDelWizard($this, $admin, 'Corso Italia 30'))->toBe(['aperti' => 1, 'totale' => 4, 'prossimo' => 'Via Bianchi 4', 'oggi' => '2027-01-04']);
});

it('«Aperto oggi» vale per oggi, nel giorno dell\'amministratore: alle 00:30 di Roma del 05/01 Via Roma 12 non è più in fila, e si conta fra i non finiti', function () {
    [$c, $admin] = ap4bCaso($this);
    // Le 23:30 di Roma del 04/01 (22:30 UTC).
    $this->travelTo('2027-01-04 22:30:00');
    ap4bApriColWizard($this, $admin, $c['roma'])->assertRedirect('/admin/apri-gli-esercizi');
    expect(collect(ap4bPagina($this, $admin)['righe'])->firstWhere('nome', 'Via Roma 12')['stato'])->toBe('aperto_oggi');

    // Le 00:30 di Roma del 05/01 (23:30 UTC del 04/01): il riepilogo è di ieri.
    $this->travelTo('2027-01-04 23:30:00');
    $p = ap4bPagina($this, $admin);

    expect(collect($p['righe'])->pluck('nome')->all())->toBe(['Corso Italia 30', 'Via Bianchi 4', 'Via Verdi 9'])
        ->and($p['non_finiti'])->toBe(2);
});

it('un esercizio nuovo creato oggi senza il wizard non è «Aperto oggi»: «Aperto oggi» è il riepilogo dell\'apertura', function () {
    [$c, $admin] = ap4bCaso($this);
    // Via Roma 12: il 2026 terminato a mano e il 2027 creato oggi, senza il clic del wizard (niente riepilogo).
    DB::table('esercizi')->where('id', $c['roma']->e->id)->update(['stato' => Esercizio::TERMINATO]);
    Esercizio::factory()->create(['condominio_id' => $c['roma']->c->id, 'nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31',
        'stato' => Esercizio::IN_CORSO]);

    $p = ap4bPagina($this, $admin);

    expect(collect($p['righe'])->pluck('nome')->all())->not->toContain('Via Roma 12')
        ->and($p['non_finiti'])->toBe(2);
});

it('l\'ultimo della fila: il wizard dice che non ne resta nessuno, e tornati la fila ha solo «Aperto oggi»', function () {
    [$c, $admin] = ap4bCaso($this);
    // Gli altri tre con l'esercizio in corso non ancora finito: resta Via Roma 12.
    DB::table('esercizi')->whereIn('id', [$c['bianchi']->e->id, $c['italia']->e->id, $c['verdi']->e->id])->update(['data_fine' => '2027-12-31']);

    expect(ap4bFilaDelWizard($this, $admin, 'Via Roma 12'))->toBe(['aperti' => 0, 'totale' => 1, 'prossimo' => null, 'oggi' => '2027-01-04']);

    ap4bApriColWizard($this, $admin, $c['roma'])->assertRedirect('/admin/apri-gli-esercizi');
    $p = ap4bPagina($this, $admin);

    expect(collect($p['righe'])->map(fn ($r) => [$r['nome'], $r['stato']])->all())->toBe([['Via Roma 12', 'aperto_oggi']])
        ->and($p['non_finiti'])->toBe(4);
});

it('la pagina non apre niente: l\'indirizzo del clic in blocco non c\'è più, e nessun codice apre fuori dal wizard', function () {
    [$c, $admin] = ap4bCaso($this);

    $this->actingAs($admin)->postJson('/admin/apri-gli-esercizi/' . $c['roma']->c->id, ['uscente_id' => $c['roma']->e->id, 'gestioni' => []])->assertNotFound();
    $this->actingAs($admin)->post('/admin/apri-gli-esercizi', [])->assertStatus(405);

    expect($c['roma']->e->fresh()->stato)->toBe(Esercizio::IN_CORSO)
        ->and(Route::has('admin.esercizi.apertura-in-blocco.store'))->toBeFalse()
        ->and(method_exists(AperturaInBlocco::class, 'apri'))->toBeFalse()
        ->and(class_exists(\App\Http\Requests\Gestionale\Esercizio\AperturaInBloccoRequest::class))->toBeFalse();
});

it('i permessi: chi non entra nel pannello non vede la pagina (403); la funzione di chi si vede è una sola', function () {
    [$c, $admin] = ap4bCaso($this);
    $altro = User::factory()->create();

    $this->actingAs($altro)->get(route('admin.esercizi.apertura-in-blocco'))->assertForbidden();

    expect(AperturaInBlocco::condominiVisibili($altro)->count())->toBe(0)
        ->and(AperturaInBlocco::visibile($altro, $c['roma']->c))->toBeFalse()
        ->and(AperturaInBlocco::visibile($admin, $c['roma']->c))->toBeTrue()
        ->and(AperturaInBlocco::quanti($altro))->toBe(0)
        ->and(AperturaInBlocco::fila($altro)['righe'])->toBe([])
        ->and(AperturaInBlocco::posto($altro, $c['roma']->c))->toBeNull();
});

it('il conto del pulsante è quello dei da aprire della pagina, e non costa una query per condominio', function () {
    [$c, $admin] = ap4bCaso($this);

    DB::flushQueryLog();
    DB::enableQueryLog();
    $quanti = AperturaInBlocco::quanti($admin);
    $query = ap4bQueryDelConto();
    DB::disableQueryLog();

    // Una query sola sugli esercizi (le altre del log sono la lettura dei permessi dell'utente, che si fa una volta).
    expect($quanti)->toBe(4)->and($query)->toBe(1)
        ->and(collect(ap4bPagina($this, $admin)['righe'])->where('stato', 'da_aprire')->count())->toBe($quanti);

    // Cento condomini in più, tutti con l'esercizio finito: il conto sale, le query no.
    foreach (range(1, 100) as $n) {
        $x = Condominio::factory()->create(['nome' => 'Condominio ' . $n]);
        Esercizio::factory()->create(['condominio_id' => $x->id, 'nome' => 'Esercizio 2026', 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31', 'stato' => Esercizio::IN_CORSO]);
    }
    DB::flushQueryLog();
    DB::enableQueryLog();
    $dopo = AperturaInBlocco::quanti($admin);
    $queryDopo = ap4bQueryDelConto();
    DB::disableQueryLog();

    expect($dopo)->toBe(104)->and($queryDopo)->toBe($query);
});

it('la porta: l\'elenco dei condomini riceve il numero e l\'indirizzo; senza esercizi finiti, o senza il permesso del pannello, niente', function () {
    [$c, $admin] = ap4bCaso($this);
    \Illuminate\Support\Facades\Cache::flush();
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    $ruolo = \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'amministratore', 'guard_name' => 'web']);
    foreach (\App\Enums\Permission::cases() as $permesso) {
        \Spatie\Permission\Models\Permission::findOrCreate($permesso->value, 'web');
    }
    $ruolo->syncPermissions(\App\Enums\Permission::cases());
    $utente = User::factory()->create();
    $utente->assignRole($ruolo);

    $props = $this->actingAs($utente)->get(route('condomini.index'))->assertOk()->viewData('page')['props'];
    expect($props['aperturaInBlocco'])->toBe(['quanti' => 4, 'href' => '/admin/apri-gli-esercizi']);

    // Un utente che vede i condomini ma non entra nel pannello: nessun pulsante.
    $solo = User::factory()->create();
    \Spatie\Permission\Models\Permission::findOrCreate('Visualizza condomini', 'web');
    $solo->givePermissionTo('Visualizza condomini');
    $props = $this->actingAs($solo)->get(route('condomini.index'))->assertOk()->viewData('page')['props'];
    expect($props['aperturaInBlocco'])->toBeNull();

    // Tutti già aperti: nessun pulsante.
    DB::table('esercizi')->update(['data_fine' => '2030-12-31']);
    $props = $this->actingAs($utente)->get(route('condomini.index'))->assertOk()->viewData('page')['props'];
    expect($props['aperturaInBlocco'])->toBeNull();
});

it('il ritorno del wizard accetta, oltre alle pagine del condominio, solo l\'indirizzo esatto di «Apri gli esercizi»', function () {
    $c = Condominio::factory()->create();
    $pagina = '/admin/apri-gli-esercizi';

    expect(AperturaEsercizioController::ritorno($c, $pagina))->toBe($pagina);
    foreach ([
        $pagina . '/', $pagina . '?x=1', $pagina . '#a', $pagina . '/../../x', '/admin/apri-gli-esercizi/..', '//evil.example' . $pagina, 'https://evil.example' . $pagina,
        'http:' . $pagina, '%2Fadmin%2Fapri-gli-esercizi', '/..' . $pagina, strtoupper($pagina), '\\' . $pagina, ' ' . $pagina, $pagina . "\n", $pagina . '/x',
        $pagina . '%2F..%2F..%2Fx', '/admin/apri-gli-esercizi%00', '/admin', '/',
    ] as $cattivo) {
        expect(AperturaEsercizioController::ritorno($c, $cattivo))->toBeNull();
    }
    // Quello di prima resta com'era: una pagina dello stesso condominio.
    expect(AperturaEsercizioController::ritorno($c, '/admin/gestionale/' . $c->id . '/esercizi'))->toBe('/admin/gestionale/' . $c->id . '/esercizi')
        ->and(AperturaEsercizioController::ritorno($c, '/admin/gestionale/' . ($c->id + 1) . '/esercizi'))->toBeNull();
});

it('un\'eccezione nei controlli di un condominio non porta a 500 la pagina: la riga resta da aprire, senza il wizard, con una frase semplice', function () {
    [$c, $admin] = ap4bCaso($this);
    // Un dato rotto in Via Roma 12: la lettura dei suoi piani rate lancia (un'eccezione che nessun controllo prevede), solo per quel condominio.
    $roma = $c['roma']->c->id;
    DB::listen(function ($q) use ($roma) {
        if (str_contains($q->sql, 'from "piani_rate"') && in_array($roma, $q->bindings, true)) {
            throw new \RuntimeException('dato rotto');
        }
    });
    \Illuminate\Support\Facades\Log::spy();

    $righe = collect(ap4bPagina($this, $admin)['righe'])->keyBy('nome');

    // Il wizard legge gli stessi controlli: senza il pulsante, che porterebbe a un errore, e mai il prossimo.
    expect($righe['Via Roma 12']['stato'])->toBe('da_aprire')
        ->and($righe['Via Roma 12']['da_guardare'])->toBeNull()
        ->and($righe['Via Roma 12']['avviso'])->toBe('Non riesco a leggere i controlli di questo condominio: l\'errore è scritto nel registro dell\'applicazione')
        ->and($righe['Via Roma 12']['wizard'])->toBeNull()
        ->and($righe['Via Roma 12']['apribile'])->toBeFalse()
        ->and($righe['Via Bianchi 4']['avviso'])->toBeNull()
        ->and($righe['Corso Italia 30']['da_guardare'])->toBeInt();
    \Illuminate\Support\Facades\Log::shouldHaveReceived('error')->once();
});

it('un condominio con due esercizi in corso resta da aprire con la frase del wizard, non con un numero, e non è mai il prossimo', function () {
    [$c, $admin] = ap4bCaso($this);
    // Corso Italia 30, il primo per nome, con il 2025 e il 2026 in corso.
    Esercizio::factory()->create(['condominio_id' => $c['italia']->c->id, 'nome' => 'Esercizio 2025', 'data_inizio' => '2025-01-01', 'data_fine' => '2025-12-31',
        'stato' => Esercizio::IN_CORSO]);

    $r = collect(ap4bPagina($this, $admin)['righe'])->firstWhere('nome', 'Corso Italia 30');

    expect($r['stato'])->toBe('da_aprire')
        ->and($r['da_guardare'])->toBeNull()
        ->and($r['apribile'])->toBeFalse()
        ->and($r['avviso'])->toBe(\App\Exceptions\Gestionale\AperturaRifiutataException::piuDiUnInCorso(
            Esercizio::where('condominio_id', $c['italia']->c->id)->where('stato', Esercizio::IN_CORSO)->orderBy('data_inizio')->orderBy('id')->get())->getMessage())
        // «Apri col wizard» resta: il wizard porta agli esercizi del condominio con la stessa frase.
        ->and($r['wizard'])->toContain('/esercizi/apertura');

    // Il wizard di Via Bianchi 4 dice il prossimo saltando Corso Italia 30.
    expect(ap4bFilaDelWizard($this, $admin, 'Via Bianchi 4'))->toBe(['aperti' => 0, 'totale' => 4, 'prossimo' => 'Via Roma 12', 'oggi' => '2027-01-04']);
});

it('un anno di prima aperto in ritardo, già finito: il wizard riceve oggi, e tornati il condominio resta da aprire, per l\'anno dopo', function () {
    [$c, $admin] = ap4bCaso($this);
    // Via Roma 12 è indietro di un anno: in corso il 2025, finito il 31/12/2025; il 2026 non c'è ancora.
    DB::table('esercizi')->where('id', $c['roma']->e->id)->update(['nome' => 'Esercizio 2025', 'data_inizio' => '2025-01-01', 'data_fine' => '2025-12-31']);

    $fila = ap4bFilaDelWizard($this, $admin, 'Via Roma 12');
    expect($fila['oggi'])->toBe('2027-01-04');

    $this->actingAs($admin)->post(route('admin.gestionale.esercizi.apertura.store', ['condominio' => $c['roma']->c->id]), ['nome' => 'Esercizio 2026',
        'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31', 'gestioni' => [], 'preventivo' => 'importi', 'ritorno' => '/admin/apri-gli-esercizi'])
        ->assertRedirect('/admin/apri-gli-esercizi');
    $roma = collect(ap4bPagina($this, $admin)['righe'])->firstWhere('nome', 'Via Roma 12');

    expect($roma['stato'])->toBe('da_aprire')
        ->and($roma['uscente'])->toMatchArray(['nome' => 'Esercizio 2026', 'data_fine' => '2026-12-31']);
});

it('un aperto oggi di cui si elimina il terminato non ha la riga, e si conta fra i non finiti', function () {
    [$c, $admin] = ap4bCaso($this);
    ap4bApriColWizard($this, $admin, $c['roma'])->assertRedirect('/admin/apri-gli-esercizi');
    // Il terminato sparisce (la pagina degli esercizi lo permette a un anno senza scritture): qui lo si toglie dal database.
    DB::table('esercizi')->where('id', $c['roma']->e->id)->update(['condominio_id' => $c['largo']->id]);

    $p = ap4bPagina($this, $admin);

    expect(collect($p['righe'])->pluck('nome')->all())->toBe(['Corso Italia 30', 'Via Bianchi 4', 'Via Verdi 9'])
        ->and($p['non_finiti'])->toBe(2);
});

it('Piazza Garibaldi 2 (dal 01/07 al 30/06) e Via dei Mille 5 (due piani in bozza) escono dal server come le props della pagina', function () {
    // Via dei Mille 5: un piano in bozza e un piano senza esercizio.
    $m = ap4bCondominio($this, 'Via dei Mille 5', 'bozza');
    $m->pianoOrdinario('Acqua 2026', 'Ordinaria', bozza: true);
    DB::table('piani_rate')->where('condominio_id', $m->c->id)->where('nome', 'Acqua 2026')->update(['esercizio_id' => null]);
    // Piazza Garibaldi 2: un anno dal 01/07/2025 al 30/06/2026, con una registrazione del 02/07/2026 scritta nel 2025/2026.
    $this->travelTo('2025-07-10 10:00:00');
    $g = Beta51Scenario::nuovo($this);
    DB::table('esercizi')->where('id', $g->e->id)->update(['nome' => 'Esercizio 2025/2026', 'data_inizio' => '2025-07-01', 'data_fine' => '2026-06-30']);
    $g->e->refresh();
    $g->tabella('Proprietà', ['4' => 600, '5' => 400])->titolare('4', 'rossi')->titolare('5', 'verdi')->gestione('Ordinaria');
    // L'ordinaria con le date del suo esercizio, come la crea il programma (`CondominioService`): lo scenario la fa dal 01/01 al 31/12/2026.
    $g->gestioni['Ordinaria']['g']->update(['data_inizio' => '2025-07-01', 'data_fine' => '2026-06-30']);
    app(\App\Services\CondominioService::class)->ensureDefaultConti($g->c);
    $g->voce('Ordinaria', 'Pulizie', 123000, ['Proprietà' => 100]);
    $g->c->update(['nome' => 'Piazza Garibaldi 2']);
    $g->pianoOrdinario('Preventivo 2025/2026', 'Ordinaria', numeroRate: 4, primaScadenza: '2025-08-05', capitoli: true)->genera('Preventivo 2025/2026');
    $this->travelTo('2026-06-20 10:00:00');
    $g->emetti('Preventivo 2025/2026', '2026-06-30')->assertSessionHasNoErrors();
    ap4bOltreIlConfine($g, '2026-07-02', 45000);

    $this->travelTo('2027-01-04 10:00:00');
    $this->actingAs($g->admin);
    $righe = collect(AperturaInBlocco::elenco($g->admin)['righe'])->keyBy('nome');

    expect($righe['Piazza Garibaldi 2']['stato'])->toBe('da_aprire')
        ->and($righe['Piazza Garibaldi 2']['uscente'])->toMatchArray(['nome' => 'Esercizio 2025/2026', 'data_inizio' => '2025-07-01', 'data_fine' => '2026-06-30'])
        ->and($righe['Piazza Garibaldi 2']['da_guardare'])->toBe(collect(AperturaDellEsercizio::pagina($g->c)['controlli'])->where('livello', 'da_guardare')->count());
    expect($righe['Via dei Mille 5']['stato'])->toBe('da_aprire')
        ->and($righe['Via dei Mille 5']['da_guardare'])->toBe(collect(AperturaDellEsercizio::pagina($m->c)['controlli'])->where('livello', 'da_guardare')->count())
        ->and($righe['Piazza Garibaldi 2']['da_guardare'])->toBe(0)
        ->and($righe['Via dei Mille 5']['da_guardare'])->toBe(3);
});
