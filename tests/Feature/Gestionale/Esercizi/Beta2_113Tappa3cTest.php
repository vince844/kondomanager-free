<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2, tappa 3c: tre ritocchi dopo il clic di «Apri il 2027».
 *
 * - Coda 967: l'elenco delle gestioni dice il periodo della gestione nell'esercizio della pagina (la riga di `esercizio_gestione`), non le date della
 *   gestione; se la riga non ha date si vedono quelle della gestione, e l'elenco lo dice. L'ordinamento per inizio e per fine segue ciò che si vede.
 * - Coda 968: «Aggancia al 2027» di una straordinaria già finita lascia il periodo vuoto, come il clic e l'importatore, e il messaggio lo dice; la pagina
 *   conosce l'inizio dell'esercizio in corso per dirlo anche prima del clic.
 * - Coda 970 (decisione 1170): dopo il clic, il flash `esercizio_aperto` porta l'indirizzo di «Nuovo piano rate» già compilato con l'esercizio nuovo e
 *   con l'ordinaria del nuovo esercizio, se è una sola.
 */

use App\Models\Esercizio;
use App\Services\Gestionale\Esercizi\AperturaDellEsercizio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/../Beta51PianoRateScenario.php';

uses(RefreshDatabase::class);

// Il clic scrive il riepilogo dell'apertura in PDF (1154): sul disco finto, non in quello della cartella.
beforeEach(fn () => \Illuminate\Support\Facades\Storage::fake('local'));

/**
 * Il 2026 in corso con l'ordinaria (Pulizie € 1.230,00), «Rifacimento facciata» dal 01/06/2025 e «Sostituzione ascensore» finita il 30/06/2026, ognuna
 * con la sua voce; `$secondaOrdinaria` aggiunge «Riscaldamento» come seconda ordinaria.
 */
function a3cScenario($test, bool $secondaOrdinaria = false): Beta51Scenario
{
    $test->travelTo('2026-01-10 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['4' => 600, '5' => 400])->titolare('4', 'rossi')->titolare('5', 'verdi')
        ->gestione('Ordinaria')->gestione('Rifacimento facciata', 'straordinaria')->gestione('Sostituzione ascensore', 'straordinaria');
    if ($secondaOrdinaria) {
        $s->gestione('Riscaldamento');
    }
    app(\App\Services\CondominioService::class)->ensureDefaultConti($s->c);
    $s->voce('Ordinaria', 'Pulizie', 123000, ['Proprietà' => 100])->voce('Rifacimento facciata', 'Ponteggi', 6000000, ['Proprietà' => 100])
        ->voce('Sostituzione ascensore', 'Cabina', 900000, ['Proprietà' => 100]);
    if ($secondaOrdinaria) {
        $s->voce('Riscaldamento', 'Gasolio', 500000, ['Proprietà' => 100]);
    }
    $s->pianoOrdinario('Preventivo 2026', 'Ordinaria', numeroRate: 4, primaScadenza: '2026-02-05', capitoli: true)->genera('Preventivo 2026');
    DB::table('gestioni')->where('id', $s->gestioni['Rifacimento facciata']['g']->id)->update(['data_inizio' => '2025-06-01', 'data_fine' => '2027-06-30']);
    DB::table('gestioni')->where('id', $s->gestioni['Sostituzione ascensore']['g']->id)->update(['data_inizio' => '2026-01-01', 'data_fine' => '2026-06-30']);

    return $s;
}

/** Il clic di «Apri il 2027» del 04/01/2027, con le gestioni `$gestioni` spuntate; restituisce il 2027. */
function a3cApri($test, Beta51Scenario $s, array $gestioni = []): Esercizio
{
    $test->travelTo('2027-01-04 10:00:00');
    $test->actingAs($s->admin)->post(route('admin.gestionale.esercizi.apertura.store', [$s->c]), ['nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01',
        'data_fine' => '2027-12-31', 'gestioni' => $gestioni, 'preventivo' => 'importi'])->assertSessionHasNoErrors();

    return Esercizio::where('condominio_id', $s->c->id)->where('nome', 'Esercizio 2027')->sole();
}

function a3cId(Beta51Scenario $s, string $nome): int
{
    return (int) $s->gestioni[$nome]['g']->id;
}

/** Le righe dell'elenco delle gestioni di `$esercizio`, per nome: il periodo come lo manda il server. */
function a3cElenco($test, Beta51Scenario $s, Esercizio $esercizio, array $query = []): array
{
    $props = $test->actingAs($s->admin)->get(route('admin.gestionale.esercizi.gestioni.index', [$s->c, $esercizio] + $query))->viewData('page')['props'];

    return collect($props['gestioni'])->mapWithKeys(fn ($g) => [$g['nome'] => $g['periodo']])->all();
}

it('967: dopo «Apri il 2027» l\'elenco del 2027 dice il periodo dell\'ordinaria nel 2027, non le date del suo primo anno', function () {
    $s = a3cScenario($this);
    $e2027 = a3cApri($this, $s);

    expect(a3cElenco($this, $s, $e2027)['Ordinaria'])->toBe(['data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'della_gestione' => false])
        // Il 2026 della prova ha la riga senza date (come la creazione del condominio e l'importatore): per un'ordinaria il periodo è l'esercizio, in nero (M1).
        ->and(a3cElenco($this, $s, $s->e->fresh())['Ordinaria'])->toBe(['data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31', 'della_gestione' => false]);
});

it('967: una riga senza date nell\'esercizio mostra quelle della gestione, e lo dice; la scheda della gestione resta con le sue date', function () {
    $s = a3cScenario($this);
    $e2027 = a3cApri($this, $s);
    $this->travelTo('2027-01-10 10:00:00');
    $this->actingAs($s->admin)->post(route('admin.gestionale.esercizi.gestioni.aggancio', [$s->c, $s->e->fresh(), a3cId($s, 'Sostituzione ascensore')]))->assertSessionHasNoErrors();

    expect(a3cElenco($this, $s, $e2027)['Sostituzione ascensore'])->toBe(['data_inizio' => '2026-01-01', 'data_fine' => '2026-06-30', 'della_gestione' => true]);
    $scheda = $this->actingAs($s->admin)->get(route('admin.gestionale.esercizi.gestioni.edit', [$s->c, $e2027, a3cId($s, 'Sostituzione ascensore')]))->viewData('page')['props'];
    expect(substr((string) $scheda['gestione']['data_inizio'], 0, 10))->toBe('2026-01-01');
});

it('967: l\'ordinamento per inizio e per fine segue il periodo che si vede, non le date della gestione', function () {
    $s = a3cScenario($this);
    $e2027 = a3cApri($this, $s, [a3cId($s, 'Rifacimento facciata')]);
    // La facciata comincia prima dell'ordinaria (01/06/2025 contro 01/01/2026) ma nel 2027 più tardi (01/03/2027 contro 01/01/2027); finisce dopo nelle date della
    // gestione (30/06/2027 contro 31/12/2026) e prima nel 2027 (30/06/2027 contro 31/12/2027).
    DB::table('esercizio_gestione')->where('esercizio_id', $e2027->id)->where('gestione_id', a3cId($s, 'Rifacimento facciata'))->update(['data_inizio' => '2027-03-01', 'data_fine' => '2027-06-30']);
    // L'ordinaria di un anno nato con «Nuovo esercizio» ha la riga senza date: il periodo è l'esercizio, e l'ordine lo segue (M1).
    DB::table('esercizio_gestione')->where('esercizio_id', $e2027->id)->where('gestione_id', a3cId($s, 'Ordinaria'))->update(['data_inizio' => null, 'data_fine' => null]);
    $nomi = fn (string $sort, string $direction) => array_keys(a3cElenco($this, $s, $e2027, ['sort' => $sort, 'direction' => $direction]));

    expect($nomi('data_inizio', 'asc'))->toBe(['Ordinaria', 'Rifacimento facciata'])
        ->and($nomi('data_inizio', 'desc'))->toBe(['Rifacimento facciata', 'Ordinaria'])
        ->and($nomi('data_fine', 'asc'))->toBe(['Rifacimento facciata', 'Ordinaria'])
        ->and($nomi('data_fine', 'desc'))->toBe(['Ordinaria', 'Rifacimento facciata']);
});

it('968: «Aggancia al 2027» di una straordinaria finita il 30/06/2026 lascia il periodo vuoto e il messaggio dice perché', function () {
    $s = a3cScenario($this);
    $e2027 = a3cApri($this, $s);
    $this->travelTo('2027-01-10 10:00:00');

    $this->actingAs($s->admin)->from(route('admin.gestionale.esercizi.gestioni.index', [$s->c, $s->e->fresh()]))
        ->post(route('admin.gestionale.esercizi.gestioni.aggancio', [$s->c, $s->e->fresh(), a3cId($s, 'Sostituzione ascensore')]))
        ->assertSessionHasNoErrors()->assertRedirect(route('admin.gestionale.esercizi.gestioni.index', [$s->c->id, $e2027->id]))
        ->assertSessionHas('message', fn ($m) => ($m['type'] ?? null) === 'success'
            && str_starts_with($m['message'], '«Sostituzione ascensore» è anche nel 2027, senza un periodo: è finita il 30/06/2026. '
                . 'Il suo piano rate del 2027 si crea da «Piani rate».'));

    $riga = DB::table('esercizio_gestione')->where('gestione_id', a3cId($s, 'Sostituzione ascensore'))->where('esercizio_id', $e2027->id)->first();
    expect($riga)->not->toBeNull()->and($riga->data_inizio)->toBeNull()->and($riga->data_fine)->toBeNull();
});

it('968: l\'aggancio manda alla pagina l\'inizio dell\'esercizio in corso, per dire prima del clic che una gestione finita non ha un periodo', function () {
    $s = a3cScenario($this);
    $e2027 = a3cApri($this, $s);
    $this->travelTo('2027-01-10 10:00:00');

    $aggancio = $this->actingAs($s->admin)->get(route('admin.gestionale.esercizi.gestioni.index', [$s->c, $s->e->fresh()]))->viewData('page')['props']['aggancio'];
    expect($aggancio['esercizio_id'])->toBe((int) $e2027->id)->and($aggancio['inizio'])->toBe('2027-01-01');
});

it('970: dopo il clic il flash porta l\'indirizzo di «Nuovo piano rate» del 2027 con la sua ordinaria', function () {
    $s = a3cScenario($this);
    $e2027 = a3cApri($this, $s);

    expect(session('esercizio_aperto')['piano_rate'])->toBe(route('admin.gestionale.esercizi.piani-rate.create',
        ['condominio' => $s->c->id, 'esercizio' => $e2027->id, 'gestione_id' => a3cId($s, 'Ordinaria')], false))
        // L'anno nel nome del pulsante: «Crea il piano rate del 2027».
        ->and(session('esercizio_aperto')['anni'])->toBe('2027');
});

it('970: con due ordinarie nel 2027, o nessuna, l\'indirizzo è senza gestione, e l\'amministratore sceglie', function () {
    $s = a3cScenario($this, secondaOrdinaria: true);
    $e2027 = a3cApri($this, $s);
    $senzaGestione = route('admin.gestionale.esercizi.piani-rate.create', ['condominio' => $s->c->id, 'esercizio' => $e2027->id], false);
    // Il clic aggancia una sola ordinaria: la seconda entra poi con «Aggancia al 2027». Con tutte e due, l'indirizzo non sceglie per l'amministratore.
    expect(AperturaDellEsercizio::indirizzoDelPianoRate($s->c, $e2027))->toContain('gestione_id=' . a3cId($s, 'Ordinaria'));
    DB::table('esercizio_gestione')->insert(['esercizio_id' => $e2027->id, 'gestione_id' => a3cId($s, 'Riscaldamento'), 'attiva' => true]);
    expect(AperturaDellEsercizio::indirizzoDelPianoRate($s->c, $e2027))->toBe($senzaGestione);

    // Nessuna ordinaria nel 2027: lo stesso.
    DB::table('esercizio_gestione')->where('esercizio_id', $e2027->id)->whereIn('gestione_id', [a3cId($s, 'Ordinaria'), a3cId($s, 'Riscaldamento')])->delete();
    expect(AperturaDellEsercizio::indirizzoDelPianoRate($s->c, $e2027))->toBe($senzaGestione);
});

it('970: l\'indirizzo del flash apre «Nuovo piano rate» con la gestione già scelta, e non crea niente', function () {
    $s = a3cScenario($this);
    $e2027 = a3cApri($this, $s);
    $piani = DB::table('piani_rate')->count();

    $indirizzo = session('esercizio_aperto')['piano_rate'];
    $props = $this->actingAs($s->admin)->get($indirizzo)->assertOk()->viewData('page')['props'];

    expect(DB::table('piani_rate')->count())->toBe($piani)
        ->and(collect($props['gestioni'])->pluck('id')->map(fn ($id) => (int) $id)->all())->toContain(a3cId($s, 'Ordinaria'))
        ->and((int) $props['esercizio']['id'])->toBe((int) $e2027->id);
});

it('M1: un\'ordinaria con la riga senza date (anno nato con «Nuovo esercizio») ha le date dell\'esercizio, in nero; una straordinaria no, in grigio', function () {
    $s = a3cScenario($this);
    $e2027 = a3cApri($this, $s, [a3cId($s, 'Rifacimento facciata')]);
    DB::table('esercizio_gestione')->where('esercizio_id', $e2027->id)->whereIn('gestione_id', [a3cId($s, 'Ordinaria'), a3cId($s, 'Rifacimento facciata')])
        ->update(['data_inizio' => null, 'data_fine' => null]);

    $elenco = a3cElenco($this, $s, $e2027);
    expect($elenco['Ordinaria'])->toBe(['data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'della_gestione' => false])
        ->and($elenco['Rifacimento facciata'])->toBe(['data_inizio' => '2025-06-01', 'data_fine' => '2027-06-30', 'della_gestione' => true]);
});

/** La straordinaria «Lavori in corso» con le date `$dal` e `$al` (`null` = fine aperta), non spuntata al clic del 2027, e «Aggancia al 2027» dal 2026. */
function a3cAgganciaLavori($test, Beta51Scenario $s, ?string $dal, ?string $al)
{
    DB::table('gestioni')->where('id', a3cId($s, 'Sostituzione ascensore'))->update(['data_inizio' => $dal, 'data_fine' => $al]);
    $e2027 = a3cApri($test, $s);
    $test->travelTo('2027-01-10 10:00:00');

    return [$e2027, $test->actingAs($s->admin)->post(route('admin.gestionale.esercizi.gestioni.aggancio', [$s->c, $s->e->fresh(), a3cId($s, 'Sostituzione ascensore')]))];
}

it('B5: una straordinaria che comincia dopo la fine dell\'in corso entra senza un periodo, e il messaggio dice quando comincia', function () {
    $s = a3cScenario($this);
    [$e2027, $risposta] = a3cAgganciaLavori($this, $s, '2028-03-01', '2028-12-31');

    $risposta->assertSessionHasNoErrors()->assertSessionHas('message', fn ($m) => ($m['type'] ?? null) === 'success'
        && str_starts_with($m['message'], '«Sostituzione ascensore» è anche nel 2027, senza un periodo: comincia il 01/03/2028. Il suo piano rate del 2027 si crea da «Piani rate».'));
    expect(DB::table('esercizio_gestione')->where('gestione_id', a3cId($s, 'Sostituzione ascensore'))->where('esercizio_id', $e2027->id)->value('data_inizio'))->toBeNull();
    // La pagina conosce anche la fine dell'in corso, per dirlo prima del clic.
    expect($this->actingAs($s->admin)->get(route('admin.gestionale.esercizi.gestioni.index', [$s->c, $s->e->fresh()]))->viewData('page')['props']['aggancio']['fine'])->toBe('2027-12-31');
});

it('B6: una straordinaria senza data di fine si aggancia: il periodo va dal più tardo degli inizi alla fine dell\'esercizio', function () {
    $s = a3cScenario($this);
    [$e2027, $risposta] = a3cAgganciaLavori($this, $s, '2026-03-01', null);

    $risposta->assertSessionHasNoErrors()->assertSessionHas('message', fn ($m) => ($m['type'] ?? null) === 'success'
        && str_starts_with($m['message'], '«Sostituzione ascensore» è anche nel 2027, dal 01/01/2027 al 31/12/2027: il suo piano rate del 2027 si crea da «Piani rate».'));
    $riga = DB::table('esercizio_gestione')->where('gestione_id', a3cId($s, 'Sostituzione ascensore'))->where('esercizio_id', $e2027->id)->first();
    expect(substr((string) $riga->data_inizio, 0, 10))->toBe('2027-01-01')->and(substr((string) $riga->data_fine, 0, 10))->toBe('2027-12-31');
});

it('B6: la stessa funzione al clic del wizard: una straordinaria senza fine, spuntata, entra con il periodo dall\'inizio alla fine dell\'esercizio', function () {
    $s = a3cScenario($this);
    DB::table('gestioni')->where('id', a3cId($s, 'Rifacimento facciata'))->update(['data_fine' => null]);
    $e2027 = a3cApri($this, $s, [a3cId($s, 'Rifacimento facciata')]);

    $riga = DB::table('esercizio_gestione')->where('gestione_id', a3cId($s, 'Rifacimento facciata'))->where('esercizio_id', $e2027->id)->first();
    expect(substr((string) $riga->data_inizio, 0, 10))->toBe('2027-01-01')->and(substr((string) $riga->data_fine, 0, 10))->toBe('2027-12-31');
});
