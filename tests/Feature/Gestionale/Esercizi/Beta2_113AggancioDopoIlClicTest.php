<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2: la straordinaria agganciata al nuovo esercizio dopo il clic dell'apertura (riga K118 del
 * laboratorio). Al clic del 04/01/2027 la facciata non è spuntata: il 2026 ha la fotografia dell'ordinaria, non quella della facciata. Poi la facciata
 * si aggancia al 2027, e Ponteggi passa da € 60.000,00 a € 62.000,00 nel preventivo del 2027: il 2026 legge ancora € 60.000,00, perché l'aggancio scrive
 * la fotografia della facciata nel 2026 prima che un importo del 2027 possa cambiare.
 *
 * La strada dell'aggancio è quella che la frase del passo 3 indica (decisione 1161): «Aggancia al 2027» nell'elenco delle gestioni del 2026, anche
 * terminato, approvato o bloccato (`GestioneController::aggancio`). Porta la gestione anche nel 2027, con il suo periodo e la fotografia; nient'altro
 * della gestione cambia. La scheda della gestione salvata dalla pagina di un anno approvato o bloccato la portava nell'in corso (E03 e gruppo D): dalla
 * decisione 1240 lì si rifiuta. La scheda salvata dalla pagina dell'in corso, per una gestione che non ci sta ancora, fa lo stesso aggancio, con la
 * fotografia; dall'elenco dell'in corso quella gestione non si raggiunge, ma la regola del server resta provata.
 *
 * Una gestione agganciata da un esercizio senza fotografia non scrive niente; una gestione già fotografata al clic non si fotografa di nuovo.
 */

use App\Models\Esercizio;
use App\Services\Gestionale\ImportoDellaVoce;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/../Beta51PianoRateScenario.php';

uses(RefreshDatabase::class);

// Il clic scrive il riepilogo dell'apertura in PDF (1154): sul disco finto, non in quello della cartella.
beforeEach(fn () => \Illuminate\Support\Facades\Storage::fake('local'));

/** Il 2026 in corso con l'ordinaria (Pulizie € 1.230,00) e la facciata (Ponteggi € 60.000,00, a rate nel piano «Facciata»), i lavori fino al 30/06/2027. */
function a3bfScenario($test): Beta51Scenario
{
    $test->travelTo('2026-01-10 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['4' => 600, '5' => 400])->titolare('4', 'rossi')->titolare('5', 'verdi')
        ->gestione('Ordinaria')->gestione('Rifacimento facciata', 'straordinaria');
    app(\App\Services\CondominioService::class)->ensureDefaultConti($s->c);
    $s->voce('Ordinaria', 'Pulizie', 123000, ['Proprietà' => 100])->voce('Rifacimento facciata', 'Ponteggi', 6000000, ['Proprietà' => 100]);
    $s->pianoOrdinario('Preventivo 2026', 'Ordinaria', numeroRate: 4, primaScadenza: '2026-02-05', capitoli: true)->genera('Preventivo 2026');
    $s->pianoStraordinario('Facciata', 'Rifacimento facciata', ['Ponteggi' => 6000000], '2026-09-15', 6, '2026-10-05')->genera('Facciata');
    DB::table('gestioni')->where('id', $s->gestioni['Rifacimento facciata']['g']->id)->update(['data_fine' => '2027-06-30']);

    return $s;
}

/** Il clic di «Apri il 2027» del 04/01/2027, con le straordinarie `$gestioni` spuntate; restituisce il 2027. */
function a3bfApri($test, Beta51Scenario $s, array $gestioni = []): Esercizio
{
    $test->travelTo('2027-01-04 10:00:00');
    $test->actingAs($s->admin)->post(route('admin.gestionale.esercizi.apertura.store', [$s->c]), ['nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01',
        'data_fine' => '2027-12-31', 'gestioni' => $gestioni, 'preventivo' => 'importi'])->assertSessionHasNoErrors();

    return Esercizio::where('condominio_id', $s->c->id)->where('nome', 'Esercizio 2027')->sole();
}

/** La scheda della facciata salvata dalla pagina dell'esercizio: l'aggancio. */
function a3bfAggancia($test, Beta51Scenario $s, Esercizio $dallaPagina)
{
    return $test->actingAs($s->admin)->put(route('admin.gestionale.esercizi.gestioni.update', [$s->c, $dallaPagina, $s->gestioni['Rifacimento facciata']['g']]), [
        'nome' => 'Rifacimento facciata', 'descrizione' => 'Rifacimento facciata', 'data_inizio' => '2026-01-01', 'data_fine' => '2027-06-30', 'tipo' => 'straordinaria',
    ]);
}

/** Ponteggi a `$importo` (in euro, come lo manda la scheda) dalla pagina dell'esercizio. */
function a3bfPonteggi($test, Beta51Scenario $s, Esercizio $dallaPagina, string $importo)
{
    $voce = $s->voci['Ponteggi']['conto']->fresh();

    return $test->actingAs($s->admin)->from('/piano-dei-conti')->put(route('admin.gestionale.esercizi.piani-conti.conti.update',
        [$s->c, $dallaPagina, $s->gestioni['Rifacimento facciata']['pc'], $voce]), [
            'nome' => $voce->nome, 'codice' => '', 'tipo' => $voce->tipo, 'importo' => $importo, 'descrizione' => '', 'note' => '', 'parent_id' => null,
            'tabella_millesimale_id' => $s->tabelle['Proprietà']->id, 'percentuale_proprietario' => 100, 'percentuale_inquilino' => 0,
            'percentuale_usufruttuario' => 0, 'isCapitolo' => false, 'isSottoConto' => false, 'richiedeGiaVersato' => false,
        ]);
}

function a3bfPonteggiId(Beta51Scenario $s): int
{
    return (int) $s->voci['Ponteggi']['conto']->id;
}

it('K118: la facciata non spuntata al clic, agganciata al 2027 con «Aggancia al 2027» dalla pagina del 2026 approvato; Ponteggi a € 62.000,00 nel 2027, il 2026 legge ancora € 60.000,00', function () {
    $s = a3bfScenario($this);
    $e2027 = a3bfApri($this, $s);
    expect(ImportoDellaVoce::fotografia($s->e, [a3bfPonteggiId($s)]))->toBe([]);

    $this->travelTo('2027-01-10 10:00:00');
    // L'approvazione è della beta.3: qui lo stato si scrive a mano, come in `Beta2_113GiaVersatoEGestioniTest`.
    $s->e->update(['stato' => Esercizio::APPROVATO]);
    a3bfAggancioDallElenco($this, $s, $s->e->fresh())->assertSessionHasNoErrors()->assertRedirect(route('admin.gestionale.esercizi.gestioni.index', [$s->c->id, $e2027->id]));
    expect(DB::table('esercizio_gestione')->where('gestione_id', $s->gestioni['Rifacimento facciata']['g']->id)->orderBy('esercizio_id')->pluck('esercizio_id')
        ->map(fn ($id) => (int) $id)->all())->toBe([(int) $s->e->id, (int) $e2027->id]);

    // La fotografia è scritta all'aggancio, prima che un importo del 2027 cambi.
    expect(ImportoDellaVoce::fotografia($s->e, [a3bfPonteggiId($s)]))->toBe([a3bfPonteggiId($s) => 6000000]);

    a3bfPonteggi($this, $s, $e2027, '62.000,00')->assertSessionHasNoErrors();

    expect((int) DB::table('conti')->where('id', a3bfPonteggiId($s))->value('importo'))->toBe(6200000)
        ->and(ImportoDellaVoce::nellEsercizio(a3bfPonteggiId($s), $e2027))->toBe(6200000)
        ->and(ImportoDellaVoce::nellEsercizio(a3bfPonteggiId($s), $s->e->fresh()))->toBe(6000000);
});

it('la facciata spuntata al clic ha già la fotografia: la scheda salvata dopo il cambio dell\'importo non la riscrive', function () {
    $s = a3bfScenario($this);
    $e2027 = a3bfApri($this, $s, [$s->gestioni['Rifacimento facciata']['g']->id]);
    $this->travelTo('2027-01-10 10:00:00');
    a3bfPonteggi($this, $s, $e2027, '62.000,00')->assertSessionHasNoErrors();

    a3bfAggancia($this, $s, $e2027)->assertSessionHasNoErrors();

    expect(ImportoDellaVoce::fotografia($s->e, [a3bfPonteggiId($s)]))->toBe([a3bfPonteggiId($s) => 6000000])
        ->and(ImportoDellaVoce::nellEsercizio(a3bfPonteggiId($s), $e2027))->toBe(6200000);
});

it('una gestione agganciata all\'in corso da un esercizio senza fotografia: non succede niente', function () {
    $s = a3bfScenario($this);
    // Il 2025 bloccato a mano, senza il clic (i dati di prima della 1.13.0-beta.2): non ha la fotografia. La facciata sta nel 2025 e si aggancia al 2026.
    $e2025 = Esercizio::factory()->create(['condominio_id' => $s->c->id, 'nome' => 'Esercizio 2025', 'data_inizio' => '2025-01-01', 'data_fine' => '2025-12-31',
        'stato' => Esercizio::BLOCCATO]);
    DB::table('esercizio_gestione')->where('gestione_id', $s->gestioni['Rifacimento facciata']['g']->id)->delete();
    DB::table('esercizio_gestione')->insert(['esercizio_id' => $e2025->id, 'gestione_id' => $s->gestioni['Rifacimento facciata']['g']->id, 'attiva' => true]);
    $fotografie = DB::table('fotografie_del_preventivo')->count();

    a3bfAggancioDallElenco($this, $s, $e2025)->assertSessionHasNoErrors()->assertRedirect(route('admin.gestionale.esercizi.gestioni.index', [$s->c->id, $s->e->id]));

    expect(DB::table('esercizio_gestione')->where('gestione_id', $s->gestioni['Rifacimento facciata']['g']->id)->where('esercizio_id', $s->e->id)->exists())->toBeTrue()
        ->and(DB::table('fotografie_del_preventivo')->count())->toBe($fotografie)
        ->and($fotografie)->toBe(0);
});

/** «Aggancia al 2027» dall'elenco delle gestioni dell'esercizio della pagina (1161). */
function a3bfAggancioDallElenco($test, Beta51Scenario $s, Esercizio $dallaPagina, ?int $gestione = null)
{
    return $test->actingAs($s->admin)->from(route('admin.gestionale.esercizi.gestioni.index', [$s->c, $dallaPagina]))
        ->post(route('admin.gestionale.esercizi.gestioni.aggancio', [$s->c, $dallaPagina, $gestione ?? $s->gestioni['Rifacimento facciata']['g']->id]));
}

/** I campi della gestione e la sua riga nel 2026, per dire che l'aggancio non cambia nient'altro. */
function a3bfComEra(Beta51Scenario $s): array
{
    $g = $s->gestioni['Rifacimento facciata']['g']->fresh();

    return [
        $g->only(['nome', 'descrizione', 'tipo', 'attiva', 'note', 'saldo_applicato', 'nota_saldo']) + ['dal' => $g->data_inizio?->toDateString(), 'al' => $g->data_fine?->toDateString()],
        (array) DB::table('esercizio_gestione')->where('gestione_id', $g->id)->where('esercizio_id', $s->e->id)->first(['attiva', 'data_inizio', 'data_fine']),
    ];
}

it('1161: la facciata non spuntata al clic del 04/01/2027; il 10/01/2027 «Aggancia al 2027» dalle gestioni del 2026 terminato la porta nel 2027 con la fotografia, e il piano rate 2027 la offre', function () {
    $s = a3bfScenario($this);
    $e2027 = a3bfApri($this, $s);
    $facciata = (int) $s->gestioni['Rifacimento facciata']['g']->id;
    $ordinaria = (int) $s->gestioni['Ordinaria']['g']->id;
    $comEra = a3bfComEra($s);
    $offerte = fn () => collect($this->actingAs($s->admin)->get(route('admin.gestionale.esercizi.piani-rate.create', [$s->c, $e2027]))
        ->viewData('page')['props']['gestioni'])->pluck('id')->map(fn ($id) => (int) $id)->all();

    $this->travelTo('2027-01-10 10:00:00');
    expect($s->e->fresh()->stato)->toBe(Esercizio::TERMINATO)
        ->and($offerte())->toBe([$ordinaria]);

    // L'elenco delle gestioni del 2026 offre l'azione per le gestioni che il 2027 non ha.
    $pagina = $this->actingAs($s->admin)->get(route('admin.gestionale.esercizi.gestioni.index', [$s->c, $s->e]))->viewData('page')['props'];
    expect($pagina['aggancio'])->toBe(['esercizio_id' => (int) $e2027->id, 'nome' => 'Esercizio 2027', 'al' => 'al 2027', 'nel' => 'nel 2027', 'inizio' => '2027-01-01', 'fine' => '2027-12-31', 'gia' => [$ordinaria]]);

    a3bfAggancioDallElenco($this, $s, $s->e->fresh())->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.gestionale.esercizi.gestioni.index', [$s->c->id, $e2027->id]))
        ->assertSessionHas('message', fn ($m) => ($m['type'] ?? null) === 'success'
            && $m['message'] === '«Rifacimento facciata» è anche nel 2027, dal 01/01/2027 al 30/06/2027: il suo piano rate del 2027 si crea da «Piani rate». Nel 2026 le sue voci restano con gli importi di oggi.');

    expect(DB::table('esercizio_gestione')->where('gestione_id', $facciata)->orderBy('esercizio_id')->pluck('esercizio_id')->map(fn ($id) => (int) $id)->all())
        ->toBe([(int) $s->e->id, (int) $e2027->id]);
    $nel2027 = DB::table('esercizio_gestione')->where('gestione_id', $facciata)->where('esercizio_id', $e2027->id)->first();
    expect((bool) $nel2027->attiva)->toBeTrue()
        ->and(substr((string) $nel2027->data_inizio, 0, 10))->toBe('2027-01-01')
        ->and(substr((string) $nel2027->data_fine, 0, 10))->toBe('2027-06-30')
        // La fotografia della facciata nel 2026, prima che un importo del 2027 cambi (B5).
        ->and(ImportoDellaVoce::fotografia($s->e, [a3bfPonteggiId($s)]))->toBe([a3bfPonteggiId($s) => 6000000])
        // Nient'altro cambia: la gestione, la sua riga nel 2026, lo stato del 2026.
        ->and(a3bfComEra($s))->toBe($comEra)
        ->and($s->e->fresh()->stato)->toBe(Esercizio::TERMINATO)
        ->and($offerte())->toBe([$ordinaria, $facciata]);

    // Dopo l'aggancio l'elenco del 2026 non offre più l'azione per la facciata.
    expect($this->actingAs($s->admin)->get(route('admin.gestionale.esercizi.gestioni.index', [$s->c, $s->e]))->viewData('page')['props']['aggancio']['gia'])
        ->toBe([$ordinaria, $facciata]);

    a3bfPonteggi($this, $s, $e2027, '62.000,00')->assertSessionHasNoErrors();
    expect(ImportoDellaVoce::nellEsercizio(a3bfPonteggiId($s), $e2027))->toBe(6200000)
        ->and(ImportoDellaVoce::nellEsercizio(a3bfPonteggiId($s), $s->e->fresh()))->toBe(6000000);
});

it('1161: l\'aggancio si rifiuta dall\'esercizio in corso e per una gestione che è già nel 2027; nessun aggancio senza un esercizio in corso dopo quello della pagina', function () {
    $s = a3bfScenario($this);
    $e2027 = a3bfApri($this, $s, [$s->gestioni['Rifacimento facciata']['g']->id]);
    $this->travelTo('2027-01-10 10:00:00');
    $righe = DB::table('esercizio_gestione')->count();
    $fotografie = DB::table('fotografie_del_preventivo')->count();

    // Già nel 2027.
    a3bfAggancioDallElenco($this, $s, $s->e->fresh())->assertRedirect(route('admin.gestionale.esercizi.gestioni.index', [$s->c, $s->e]))
        ->assertSessionHas('message', fn ($m) => ($m['type'] ?? null) === 'error' && $m['message'] === '«Rifacimento facciata» è già nel 2027.');
    // Dalla pagina dell'in corso non c'è un esercizio dopo.
    a3bfAggancioDallElenco($this, $s, $e2027)->assertSessionHas('message', fn ($m) => ($m['type'] ?? null) === 'error'
        && $m['message'] === 'Non c\'è un esercizio in corso dopo il 2027 a cui agganciare la gestione.');
    expect($this->actingAs($s->admin)->get(route('admin.gestionale.esercizi.gestioni.index', [$s->c, $e2027]))->viewData('page')['props']['aggancio'])->toBeNull()
        ->and(DB::table('esercizio_gestione')->count())->toBe($righe)
        ->and(DB::table('fotografie_del_preventivo')->count())->toBe($fotografie);

    // Una gestione di un altro condominio non si raggiunge (le rotte annidate cercano il figlio dentro il padre).
    $altro = Beta51Scenario::nuovo($this)->gestione('Altra ordinaria');
    a3bfAggancioDallElenco($this, $s, $s->e->fresh(), (int) $altro->gestioni['Altra ordinaria']['g']->id)->assertNotFound();
});

/**
 * Due ordinarie (decisione 1148 con la 1161): «Ordinaria» con Pulizie € 1.230,00 e «Ripianamento A» tecnico € 1.200,00; «Riscaldamento» con Gasolio
 * € 5.000,00 e «Ripianamento B» tecnico € 800,00. Il clic del 04/01/2027 con «Parti dagli importi» porta solo «Ordinaria».
 */
function a3bfDueOrdinarie($test): Beta51Scenario
{
    $test->travelTo('2026-01-10 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['4' => 600, '5' => 400])->titolare('4', 'rossi')->titolare('5', 'verdi')
        ->gestione('Ordinaria')->gestione('Riscaldamento');
    app(\App\Services\CondominioService::class)->ensureDefaultConti($s->c);
    $s->voce('Ordinaria', 'Pulizie', 123000, ['Proprietà' => 100])->voce('Ordinaria', 'Ripianamento A', 120000, ['Proprietà' => 100])
        ->voce('Riscaldamento', 'Gasolio', 500000, ['Proprietà' => 100])->voce('Riscaldamento', 'Ripianamento B', 80000, ['Proprietà' => 100]);
    DB::table('conti')->whereIn('id', [$s->voci['Ripianamento A']['conto']->id, $s->voci['Ripianamento B']['conto']->id])->update(['is_tecnico' => true]);
    $s->pianoOrdinario('Preventivo 2026', 'Ordinaria', numeroRate: 4, primaScadenza: '2026-02-05');
    $s->genera('Preventivo 2026');

    return $s;
}

function a3bfVoce(Beta51Scenario $s, string $nome): int
{
    return (int) $s->voci[$nome]['conto']->id;
}

/** La scheda del Riscaldamento salvata dalla pagina dell'esercizio. */
function a3bfSchedaRiscaldamento($test, Beta51Scenario $s, Esercizio $dallaPagina)
{
    return $test->actingAs($s->admin)->put(route('admin.gestionale.esercizi.gestioni.update', [$s->c, $dallaPagina, $s->gestioni['Riscaldamento']['g']]), [
        'nome' => 'Riscaldamento', 'descrizione' => 'Riscaldamento', 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31', 'tipo' => 'ordinaria',
    ]);
}

it('1148 con la 1161: «Aggancia al 2027» di una seconda ordinaria porta le sue voci tecniche a € 0,00 nel 2027, come al clic; il 2026 le legge dalla fotografia', function () {
    $s = a3bfDueOrdinarie($this);
    $e2027 = a3bfApri($this, $s);
    expect(ImportoDellaVoce::nellEsercizio(a3bfVoce($s, 'Ripianamento A'), $e2027))->toBe(0)
        ->and(ImportoDellaVoce::nellEsercizio(a3bfVoce($s, 'Ripianamento A'), $s->e->fresh()))->toBe(120000);

    $this->travelTo('2027-01-10 10:00:00');
    a3bfAggancioDallElenco($this, $s, $s->e->fresh(), (int) $s->gestioni['Riscaldamento']['g']->id)->assertSessionHasNoErrors()
        ->assertSessionHas('message', fn ($m) => ($m['type'] ?? null) === 'success'
            && $m['message'] === '«Riscaldamento» è anche nel 2027, dal 01/01/2027 al 31/12/2027: il suo piano rate del 2027 si crea da «Piani rate». '
            . 'Nel 2026 le sue voci restano con gli importi di oggi. Nel 2027 le voci tecniche ripartono da € 0,00, come al clic: «Ripianamento B».');

    expect(ImportoDellaVoce::nellEsercizio(a3bfVoce($s, 'Ripianamento B'), $e2027->fresh()))->toBe(0)
        ->and(ImportoDellaVoce::nellEsercizio(a3bfVoce($s, 'Ripianamento B'), $s->e->fresh()))->toBe(80000)
        ->and(ImportoDellaVoce::nellEsercizio(a3bfVoce($s, 'Gasolio'), $e2027->fresh()))->toBe(500000)
        ->and(ImportoDellaVoce::nellEsercizio(a3bfVoce($s, 'Gasolio'), $s->e->fresh()))->toBe(500000);
});

it('1148 con la 1161: dopo «Aggancia al 2027», la scheda salvata dalla pagina del 2027 non riporta a zero ciò che il 2027 ha cambiato', function () {
    $s = a3bfDueOrdinarie($this);
    $e2027 = a3bfApri($this, $s);
    $this->travelTo('2027-01-10 10:00:00');
    // L'approvazione è della beta.3: qui lo stato si scrive a mano, come in K118. Dalla sua pagina la scheda si rifiuta (1240).
    $s->e->update(['stato' => Esercizio::APPROVATO]);
    a3bfSchedaRiscaldamento($this, $s, $s->e->fresh())->assertSessionHas('message', fn ($m) => ($m['message'] ?? null) === 'Il 2026 è approvato: le sue gestioni non cambiano');

    a3bfAggancioDallElenco($this, $s, $s->e->fresh(), (int) $s->gestioni['Riscaldamento']['g']->id)->assertSessionHasNoErrors();
    expect(ImportoDellaVoce::nellEsercizio(a3bfVoce($s, 'Ripianamento B'), $e2027->fresh()))->toBe(0)
        ->and(ImportoDellaVoce::nellEsercizio(a3bfVoce($s, 'Ripianamento B'), $s->e->fresh()))->toBe(80000);

    // Nel 2027 l'amministratore mette € 100,00 sul Ripianamento B; la scheda salvata dal 2027 non è un aggancio, e non lo tocca.
    DB::table('conti')->where('id', a3bfVoce($s, 'Ripianamento B'))->update(['importo' => 10000]);
    a3bfSchedaRiscaldamento($this, $s, $e2027->fresh())->assertSessionHasNoErrors()
        ->assertSessionHas('message', fn ($m) => ($m['type'] ?? null) === 'success' && ! str_contains($m['message'], 'voci tecniche'));
    expect(ImportoDellaVoce::nellEsercizio(a3bfVoce($s, 'Ripianamento B'), $e2027->fresh()))->toBe(10000)
        ->and(ImportoDellaVoce::nellEsercizio(a3bfVoce($s, 'Ripianamento B'), $s->e->fresh()))->toBe(80000);
});

it('1148 con la 1161: se un anno della gestione non ha la fotografia, le voci tecniche non si toccano, e il flash lo dice', function () {
    $s = a3bfDueOrdinarie($this);
    // Il 2025 bloccato a mano, senza il clic (i dati di prima della 1.13.0-beta.2): il Riscaldamento c'era anche lì, e il 2025 legge `conti.importo`.
    $e2025 = Esercizio::factory()->create(['condominio_id' => $s->c->id, 'nome' => 'Esercizio 2025', 'data_inizio' => '2025-01-01', 'data_fine' => '2025-12-31',
        'stato' => Esercizio::BLOCCATO]);
    DB::table('esercizio_gestione')->insert(['esercizio_id' => $e2025->id, 'gestione_id' => $s->gestioni['Riscaldamento']['g']->id, 'attiva' => true]);
    $e2027 = a3bfApri($this, $s);
    $this->travelTo('2027-01-10 10:00:00');

    a3bfAggancioDallElenco($this, $s, $s->e->fresh(), (int) $s->gestioni['Riscaldamento']['g']->id)->assertSessionHasNoErrors()
        ->assertSessionHas('message', fn ($m) => ($m['type'] ?? null) === 'success'
            && str_ends_with($m['message'], ' Le voci tecniche restano con l\'importo di oggi anche nel 2027: il 2025 non ha la fotografia del preventivo, e le leggerebbe cambiate.'));

    expect((int) DB::table('conti')->where('id', a3bfVoce($s, 'Ripianamento B'))->value('importo'))->toBe(80000)
        ->and(ImportoDellaVoce::nellEsercizio(a3bfVoce($s, 'Ripianamento B'), $e2027->fresh()))->toBe(80000)
        ->and(ImportoDellaVoce::nellEsercizio(a3bfVoce($s, 'Ripianamento B'), $e2025->fresh()))->toBe(80000);
});
