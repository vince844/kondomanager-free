<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * I filtri della scheda «Conguaglio»: una o più persone o unità, la gestione, il verso. Le righe che restano, la stampa, l'archivio dei fogli e l'invio per
 * email seguono le stesse scelte; con le sole righe scelte i totali non ci sono. Il caso è Via Verdi: Neri su U1, Bianchi che vende U2 a Rossi, Verdi su U3.
 */

use App\Models\Anagrafica;
use App\Models\Gestionale\RegistroInvio;
use App\Models\User;
use App\Services\Gestionale\ConguaglioDelRendiconto;
use App\Services\Gestionale\FiltriDelConguaglio;
use App\Services\Gestionale\FogliDelConguaglio;
use App\Services\Gestionale\InvioDeiFogli;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

require_once __DIR__ . '/../Riparto/ConsuntivoPerPersonaPosizioneScenario.php';
require_once __DIR__ . '/RendicontoViaRomaScenario.php';
require_once __DIR__ . '/Beta3_113StagioneScenario.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
    config(['mail.default' => 'array']);
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    $ruolo = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    foreach (['Accesso pannello amministratore', 'Visualizza anagrafiche', 'Crea anagrafiche', 'Modifica anagrafiche', 'Elimina anagrafiche'] as $nome) {
        $ruolo->givePermissionTo(Permission::firstOrCreate(['name' => $nome, 'guard_name' => 'web']));
    }
    $this->user = User::factory()->create(['email' => 'studio@prova.it']);
    $this->user->assignRole($ruolo);
    $this->withoutVite();
});

/** Via Verdi intero, con una voce senza tabella che nessuno paga; Neri ha anche metà di U3. */
function fdcCaso($test): array
{
    $s = cpcViaVerdi($test);
    cpcRateEIncassi($test, $s);
    cpcPassaggio($test, $s);
    cpcSpese($s);
    cpcSpesaPersonale($s, 'U3', 8000, '2026-09-10');
    $s['varie'] = cpmVoce($s, 'Varie', [], 'spesa', 0);
    cpmSpesa($s, $s['giornale'], $s['varie'], 12345);
    DB::table('anagrafica_immobile')->where('immobile_id', $s['unita']['U3']->id)->update(['quota' => 50]);
    DB::table('anagrafica_immobile')->insert(['anagrafica_id' => $s['persone']['Neri']->id, 'immobile_id' => $s['unita']['U3']->id, 'tipologia' => 'proprietario', 'quota' => 50,
        'attivo' => true, 'data_inizio' => '2020-01-01', 'data_fine' => null, 'created_at' => now(), 'updated_at' => now()]);
    $test->travelTo('2027-01-10 10:00:00');

    return $s;
}

function fdcRotta(array $s, string $nome = '', array $query = []): string
{
    return route('admin.gestionale.esercizi.rendiconto.conguaglio'.$nome, [$s['c'], $s['e']]).($query === [] ? '' : '?'.http_build_query($query));
}

function fdcProps($test, array $s, array $query = []): array
{
    return $test->actingAs($test->user)->get(fdcRotta($s, '', $query))->assertOk()->viewData('page')['props'];
}

/** Le righe che si vedono: il nome e l'unità. */
function fdcRighe(array $p): array
{
    return array_map(fn ($r) => $r['nome'].' '.$r['unita'], $p['conguaglio']['righe']);
}

function fdcStampa($test, array $s, array $query): string
{
    $test->actingAs($test->user)->get(fdcRotta($s, '.stampa', $query))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $c = app(ConguaglioDelRendiconto::class);
    $letto = $c->leggi($s['e']);
    $dati = FiltriDelConguaglio::da($query)->perLaStampa($c->righe($s['c'], $s['e'], $letto, null, true), app(FogliDelConguaglio::class)->scheda($s['c'], $s['e'], $letto),
        $c->noteSenzaCifre($letto));

    return vrmTesto(view('pdf.gestionale.conguaglio_per_persona', ['condominio' => $s['c'], 'esercizio' => $s['e'], ...$dati])->render());
}

function fdcZip($risposta): array
{
    $zip = new ZipArchive();
    $zip->open($risposta->baseResponse->getFile()->getPathname());
    $nomi = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $nomi[] = $zip->getNameIndex($i);
    }
    $zip->close();
    sort($nomi);

    return $nomi;
}

it('senza filtri la scheda è quella di sempre, e porta le voci dei menu: le persone con le loro unità, le unità con le loro persone', function () {
    $s = fdcCaso($this);
    $p = fdcProps($this, $s);
    $voci = collect($p['filtri']['voci'])->keyBy('id');

    expect(fdcRighe($p))->toBe(['Bianchi Int. U2', 'Neri Int. U1', 'Neri Int. U3', 'Totale di Neri 2 unità', 'Rossi Int. U2', 'Verdi Int. U3'])
        ->and($p['filtri']['attivi'])->toBeFalse()->and($p['filtri']['per_righe'])->toBeFalse()->and((array) $p['filtri']['query'])->toBe([])
        ->and($voci['p'.$s['persone']['Neri']->id])->toBe(['id' => 'p'.$s['persone']['Neri']->id, 'nome' => 'Neri', 'con' => 'Int. U1, Int. U3'])
        ->and($voci['u'.$s['unita']['U2']->id])->toBe(['id' => 'u'.$s['unita']['U2']->id, 'nome' => 'Int. U2', 'con' => 'Bianchi, Rossi'])
        ->and($p['filtri']['gestioni'])->toBe([['id' => (int) $p['conguaglio']['gestioni'][0]['id'], 'nome' => $p['conguaglio']['gestioni'][0]['nome']]]);
});

it('una o più persone: le loro righe in ogni gestione, quante su quante, e i menu restano interi; un\'unità: le persone che l\'hanno avuta', function () {
    $s = fdcCaso($this);
    $neri = 'p'.$s['persone']['Neri']->id;
    $verdi = 'p'.$s['persone']['Verdi']->id;
    $p = fdcProps($this, $s, ['solo' => "$neri,$verdi"]);
    $gid = (int) $p['conguaglio']['gestioni'][0]['id'];

    expect(fdcRighe($p))->toBe(['Neri Int. U1', 'Neri Int. U3', 'Totale di Neri 2 unità', 'Verdi Int. U3'])
        ->and($p['filtri']['solo'])->toBe([$neri, $verdi])->and($p['filtri']['nomi'])->toBe(['Neri', 'Verdi'])->and($p['filtri']['per_righe'])->toBeTrue()
        ->and(((array) $p['filtri']['per_gestione'])[$gid])->toBe(['mostrate' => 2, 'tutte' => 4])
        ->and($p['filtri']['voci'])->toHaveCount(7)
        ->and($p['fogli']['tutto'])->toBe(2)->and($p['conguaglio']['pagine']['righe'])->toBe(4);

    // L'unità U3: la metà di Neri e quella di Verdi; il totale di Neri, che comprende U1, non c'è.
    expect(fdcRighe(fdcProps($this, $s, ['solo' => 'u'.$s['unita']['U3']->id])))->toBe(['Neri Int. U3', 'Verdi Int. U3'])
        ->and(fdcRighe(fdcProps($this, $s, ['solo' => 'u'.$s['unita']['U2']->id.','.$neri])))->toBe(['Bianchi Int. U2', 'Neri Int. U1', 'Neri Int. U3', 'Totale di Neri 2 unità', 'Rossi Int. U2']);
});

it('il verso del conguaglio e la gestione; un valore che non si riconosce non filtra, una persona di un altro condominio non trova niente', function () {
    $s = fdcCaso($this);
    $tutte = fdcProps($this, $s)['conguaglio'];
    $gid = (int) $tutte['gestioni'][0]['id'];
    $conVerso = fn (int $segno) => array_values(array_map(fn ($r) => $r['nome'].' '.$r['unita'], array_filter($tutte['righe'], fn ($r) => ! $r['subtotale'] && ($r['conguaglio'] <=> 0) === $segno)));
    $senzaTotali = fn (array $p) => array_values(array_filter(fdcRighe($p), fn ($r) => ! str_starts_with($r, 'Totale')));

    expect($conVerso(1))->not->toBe([])
        ->and($senzaTotali(fdcProps($this, $s, ['verso' => 'debito'])))->toBe($conVerso(1))
        ->and($senzaTotali(fdcProps($this, $s, ['verso' => 'credito'])))->toBe($conVerso(-1));

    $p = fdcProps($this, $s, ['gestione' => $gid]);
    expect(fdcRighe($p))->toHaveCount(6)->and($p['filtri']['attivi'])->toBeTrue()->and($p['filtri']['per_righe'])->toBeFalse()
        ->and(fdcRighe(fdcProps($this, $s, ['gestione' => 0])))->toBe([])
        ->and(fdcRighe(fdcProps($this, $s, ['solo' => 'tutti,p,x9,p0', 'gestione' => 'ordinaria', 'verso' => 'pari'])))->toHaveCount(6);

    $fuori = Anagrafica::factory()->create(['nome' => 'Estraneo']);
    $p = fdcProps($this, $s, ['solo' => 'p'.$fuori->id]);
    expect(fdcRighe($p))->toBe([])->and($p['filtri']['nomi'])->toBe([])->and(json_encode($p['filtri']))->not->toContain('Estraneo');
});

it('la stampa per le persone scelte: di chi sono le righe, le sole loro, nessun totale né le uscite del condominio; con la sola gestione i suoi totali restano', function () {
    $s = fdcCaso($this);
    $due = 'p'.$s['persone']['Bianchi']->id.',p'.$s['persone']['Verdi']->id;
    $testo = fdcStampa($this, $s, ['solo' => $due]);

    expect($testo)->toContain('Solo Bianchi e Verdi.')->toContain('Int. U2')->toContain('Int. U3')
        ->not->toContain('Int. U1')->not->toContain('Totale')->not->toContain('Il condominio riconoscerà')->not->toContain('Uscite non divise')
        ->not->toContain('non entra nei totali')
        // Le spese non ancora divise possono cambiare anche il loro conguaglio: la frase resta.
        ->toContain('Queste cifre non comprendono € 123,45');

    // Una riga sola per l'unità venduta: quella di Bianchi, che è fra le persone scelte, e non quella di Rossi.
    expect(substr_count($testo, 'Int. U2'))->toBe(1);

    $gid = (int) fdcProps($this, $s)['conguaglio']['gestioni'][0]['id'];
    $nome = fdcProps($this, $s)['conguaglio']['gestioni'][0]['nome'];
    expect(fdcStampa($this, $s, ['gestione' => $gid]))->toContain('Solo la gestione «'.$nome.'».')->toContain('Totale')->not->toContain('Totale del condominio')
        ->and(fdcStampa($this, $s, ['solo' => $due, 'verso' => 'debito', 'gestione' => $gid]))->toContain('Solo Bianchi e Verdi, con un conguaglio da versare, nella gestione «'.$nome.'».')
        ->and(fdcStampa($this, $s, ['solo' => $due, 'verso' => 'debito']))->toContain('Solo Bianchi e Verdi, nelle gestioni con un conguaglio da versare.')
        ->and(fdcStampa($this, $s, ['verso' => 'credito']))->toContain('Solo chi ha un conguaglio a credito, gestione per gestione.')
        ->and(fdcStampa($this, $s, []))->not->toContain('Solo ')->toContain('Totale del condominio')->toContain('Uscite non divise');
});

it('i fogli in un archivio sono delle persone che si vedono, e la scheda dice quanti; nessuna persona torna alla scheda con gli stessi filtri', function () {
    $s = fdcCaso($this);
    $solo = 'p'.$s['persone']['Neri']->id.',u'.$s['unita']['U2']->id;

    expect(fdcZip($this->actingAs($this->user)->get(fdcRotta($s, '.fogli', ['solo' => $solo]))->assertOk()))
        ->toBe(['Bianchi.pdf', 'Indirizzi email.txt', 'Neri.pdf', 'Rossi.pdf'])
        ->and(fdcProps($this, $s, ['solo' => $solo])['fogli'])->toBe(['tutto' => 3, 'pagina' => 3, 'tetto' => 200]);

    $this->actingAs($this->user)->get(fdcRotta($s, '.fogli', ['solo' => 'p999999']))
        ->assertRedirect(fdcRotta($s, '', ['solo' => 'p999999']));
});

it('l\'invio per email va alle sole persone scelte, e i filtri restano scritti con l\'invio', function () {
    Queue::fake();
    $s = fdcCaso($this);
    $scelte = ['solo' => 'p'.$s['persone']['Neri']->id.',p'.$s['persone']['Rossi']->id, 'indirizzi' => ['email'],
        'oggetto' => InvioDeiFogli::OGGETTO_DI_SERIE, 'testo' => InvioDeiFogli::TESTO_DI_SERIE];
    $anteprima = $this->actingAs($this->user)->postJson(fdcRotta($s, '.invio.anteprima'), $scelte)->assertOk()->json();
    expect(array_column($anteprima['persone'], 'nome'))->toBe(['Neri', 'Rossi'])->and($anteprima['messaggi'])->toBe(2);

    $this->actingAs($this->user)->postJson(fdcRotta($s, '.invio'), $scelte)->assertOk();
    $righe = RegistroInvio::where('condominio_id', $s['c']->id)->where('tipo', InvioDeiFogli::TIPO)->orderBy('id')->get();
    expect($righe->pluck('anagrafica_id')->map(fn ($i) => (int) $i)->all())->toBe([$s['persone']['Neri']->id, $s['persone']['Rossi']->id])
        ->and($righe[0]->dati['filtri'])->toBe(['solo' => $scelte['solo']]);
});

it('le spese non ancora divise di una gestione senza righe per le persone scelte restano nella stampa, la stessa cifra che sta sul loro foglio', function () {
    $s = fdcCaso($this);
    // «Tetto», straordinaria, con € 10.000,00 su una voce senza tabella: nessuna persona ha una riga lì, ma divisi toccherebbero tutti.
    $tetto = \App\Models\Gestione::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Tetto', 'tipo' => 'straordinaria', 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31']);
    legaAEsercizio($s['e'], $tetto->id);
    $t = ['gestione' => $tetto, 'pianoConto' => \App\Models\Gestionale\PianoConto::create(['condominio_id' => $s['c']->id, 'gestione_id' => $tetto->id, 'nome' => 'PC Tetto'])] + $s;
    cpmSpesa($t, $s['giornale'], cpmVoce($t, 'Ponteggio', [], 'spesa', 0), 1000000, ['competenza_dal' => '2026-10-01', 'competenza_al' => '2026-10-31']);
    $ordinaria = (int) collect(fdcProps($this, $s)['conguaglio']['gestioni'])->firstWhere('nome', '!=', 'Tetto')['id'];
    $rossi = 'p'.$s['persone']['Rossi']->id;

    expect(fdcStampa($this, $s, ['solo' => $rossi]))->toContain('Queste cifre non comprendono € 10.123,45')
        ->and(fdcStampa($this, $s, ['solo' => $rossi, 'gestione' => $ordinaria]))->toContain('Queste cifre non comprendono € 123,45')
        ->and(fdcStampa($this, $s, ['solo' => $rossi, 'gestione' => $tetto->id]))->toContain('Queste cifre non comprendono € 10.000,00')
        ->and(fdcStampa($this, $s, []))->toContain('€ 10.123,45');
});

it('una gestione che non si calcola e non ha righe per le persone scelte è detta per nome; con un\'altra gestione scelta no', function () {
    $s = fdcCaso($this);
    $tetto = \App\Models\Gestione::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Tetto', 'tipo' => 'straordinaria', 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31']);
    legaAEsercizio($s['e'], $tetto->id);
    $t = ['gestione' => $tetto, 'pianoConto' => \App\Models\Gestionale\PianoConto::create(['condominio_id' => $s['c']->id, 'gestione_id' => $tetto->id, 'nome' => 'PC Tetto'])] + $s;
    // Senza la data della delibera e senza competenza sulla fattura la straordinaria non si divide.
    cpmSpesa($t, $s['giornale'], cpmVoce($t, 'Ponteggio', [[$s['generali'], 100]], 'spesa', 0), 1000000);
    $gestioni = collect(fdcProps($this, $s)['conguaglio']['gestioni']);
    expect($gestioni->firstWhere('nome', 'Tetto')['non_calcolabile'])->not->toBeNull();
    $rossi = 'p'.$s['persone']['Rossi']->id;

    expect(fdcStampa($this, $s, ['solo' => $rossi]))->toContain('Queste cifre non comprendono la gestione «Tetto»: il conguaglio non è ancora calcolato.')
        ->and(fdcStampa($this, $s, ['solo' => $rossi, 'gestione' => $gestioni->firstWhere('nome', '!=', 'Tetto')['id']]))->not->toContain('«Tetto»');
});

it('il verso sceglie la persona: chi ha un\'unità da versare e una a credito si vede con tutte e due e il suo totale, e la stampa lo dice', function () {
    $s = fdcCaso($this);
    // Una nota di credito di € 600,00 abbassa il conguaglio di U1 sotto zero, e quello di U3, più alto, no.
    cpmSpesa($s, $s['giornale'], $s['manutenzioni'], -60000);
    $righe = collect(fdcProps($this, $s)['conguaglio']['righe'])->where('nome', 'Neri')->where('subtotale', false)->pluck('conguaglio');
    expect($righe->filter(fn ($c) => $c > 0)->count())->toBe(1)->and($righe->filter(fn ($c) => $c < 0)->count())->toBe(1);
    $neri = 'p'.$s['persone']['Neri']->id;

    foreach (['debito', 'credito'] as $verso) {
        expect(fdcRighe(fdcProps($this, $s, ['solo' => $neri, 'verso' => $verso])))->toBe(['Neri Int. U1', 'Neri Int. U3', 'Totale di Neri 2 unità']);
    }
    $testo = fdcStampa($this, $s, ['solo' => $neri, 'verso' => 'debito']);
    expect($testo)->toContain('Solo Neri, nelle gestioni con un conguaglio da versare.')->toContain('Int. U1')->toContain('Int. U3')->toContain('Totale di Neri')
        ->toContain('c\'è anche il totale, se qui ci sono tutte')
        // L'unità scelta senza l'altra: il verso si guarda su quella, e il totale non c'è.
        ->and(fdcRighe(fdcProps($this, $s, ['solo' => 'u'.$s['unita']['U1']->id, 'verso' => $righe->values()[0] > 0 ? 'debito' : 'credito'])))->toBe(['Neri Int. U1'])
        ->and(fdcRighe(fdcProps($this, $s, ['solo' => 'u'.$s['unita']['U1']->id, 'verso' => $righe->values()[0] > 0 ? 'credito' : 'debito'])))->toBe([]);
});

/** Il riscaldamento in corso: Rossi e Bianchi hanno le rate, Verdi ha l'interno C e nessuna rata, quindi solo la cifra a oggi. */
function fdcStagione($test): array
{
    $s = bstCaso($test);
    $verdi = bstPersona($s['c'], 'verdi', 900 + $s['seq']);
    $c = \App\Models\Immobile::create(['condominio_id' => $s['c']->id, 'tipo' => 'appartamento', 'codice_immobile' => 'BST-'.$s['seq'].'-C', 'nome' => 'Interno C', 'interno' => 'C']);
    DB::table('quote_tabella')->insert(['tabella_id' => $s['tabella']->id, 'immobile_id' => $c->id, 'valore' => 500.0, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('anagrafica_immobile')->insert(['anagrafica_id' => $verdi->id, 'immobile_id' => $c->id, 'tipologia' => 'proprietario', 'quota' => 100, 'attivo' => true,
        'data_inizio' => '2019-01-01', 'data_fine' => null, 'created_at' => now(), 'updated_at' => now()]);
    bstSpesa($s, $s['e26'], 180000, '2026-12-15');
    $test->travelTo('2026-12-28 10:00:00');
    bstEmettiEIncassa($test, $s, [1, 2], ['rossi' => 2]);

    return ['e' => $s['e26'], 'persone' => ['verdi' => $verdi] + $s['persone']] + $s;
}

it('la stagione in corso: chi ha solo la cifra a oggi si conta, ha il suo foglio e la stampa lo dice; gli importi del condominio non stanno accanto a un nome', function () {
    $s = fdcStagione($this);
    $solo = ['solo' => 'p'.$s['persone']['verdi']->id];
    $p = fdcProps($this, $s, $solo);

    expect(array_column($p['conguaglio']['righe'], 'nome'))->toBe(['Verdi'])->and($p['fogli']['tutto'])->toBe(1)
        ->and(fdcProps($this, $s)['fogli']['tutto'])->toBe(3)
        // Una persona sola: il suo foglio in PDF, non un archivio (Coda 1094).
        ->and($this->actingAs($this->user)->get(fdcRotta($s, '.fogli', $solo))->assertOk()->assertHeader('Content-Type', 'application/pdf')->headers->get('Content-Disposition'))->toContain('-verdi.pdf')
        ->and($this->actingAs($this->user)->postJson(fdcRotta($s, '.invio.anteprima'), $solo + ['indirizzi' => ['email']])->assertOk()->json('persone.0.nome'))->toBe('Verdi');

    $testo = fdcStampa($this, $s, $solo);
    expect($testo)->toContain('Solo Verdi.')->toContain('Senza cifre in questa stampa: Verdi.')->not->toContain('Nessuna persona con queste scelte');

    // Bianchi non ha pagato le sue rate, quindi ha una riga: la nota della gestione c'è, senza lo speso e il chiesto di tutti.
    $testo = fdcStampa($this, $s, ['solo' => 'p'.$s['persone']['bianchi']->id]);
    expect($testo)->toContain('Stagione in corso fino al 15/04/2027. Il conguaglio è nel rendiconto 2027.')->not->toContain('€ 1.800,00')->not->toContain('€ 6.000,00')
        ->and(fdcStampa($this, $s, []))->toContain('spesi € 1.800,00, chiesti € 6.000,00');
});

it('una pagina che non esiste non dà errore, l\'archivio filtrato ha il suo nome e troppe righe riportano alla scheda con gli stessi filtri', function () {
    $s = fdcCaso($this);
    $solo = ['solo' => 'p'.$s['persone']['Neri']->id];
    $enorme = '9223372036854775807';

    $this->actingAs($this->user)->get(fdcRotta($s, '.fogli', ['pagina' => $enorme]))->assertRedirect();
    $this->actingAs($this->user)->postJson(fdcRotta($s, '.invio.anteprima'), ['pagina' => $enorme, 'indirizzi' => ['email']])->assertOk()->assertJsonPath('persone', []);
    expect(fdcProps($this, $s, ['pagina' => $enorme])['conguaglio']['righe'])->not->toBe([]);

    $nome = fn (array $query) => (string) $this->actingAs($this->user)->get(fdcRotta($s, '.fogli', $query))->assertOk()->headers->get('Content-Disposition');
    // L'archivio di più persone scelte ha «-scelte» nel nome; una persona sola ha il suo foglio, con il suo nome (Coda 1094).
    expect($nome(['solo' => 'p'.$s['persone']['Neri']->id.',p'.$s['persone']['Rossi']->id]))->toContain('-scelte')->and($nome([]))->not->toContain('-scelte')
        ->and($nome($solo))->toEndWith('-neri.pdf"')->and($nome($solo + ['pagina' => '1']))->toEndWith('-neri.pdf"');

    $metodo = new ReflectionMethod(\App\Http\Controllers\Gestionale\Movimenti\RendicontoConguaglioController::class, 'troppe');
    $risposta = $metodo->invoke(app(\App\Http\Controllers\Gestionale\Movimenti\RendicontoConguaglioController::class), $s['c'], $s['e'], 99999, null, $solo);
    expect($risposta->getTargetUrl())->toBe(fdcRotta($s, '', $solo));
});
