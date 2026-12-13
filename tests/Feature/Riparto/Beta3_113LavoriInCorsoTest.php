<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * I lavori in corso (1.13.0-beta.3, Coda 1037, decisioni 1298 e 1348): la fine di una straordinaria si lascia vuota, e si scrive con «Chiudi i lavori»,
 * che prima dice le cifre del conguaglio e il rendiconto in cui va. La facciata è quella di `opxCaso`: Neri e Verdi a metà, piano da € 60.000,00, spese
 * € 40.000,00 il 15/09/2026 e € 25.000,00 il 15/05/2027.
 */

use App\Models\Gestionale\RendicontoVersione;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

require_once __DIR__.'/../Gestionale/GestionaleTestHelpers.php';
require_once __DIR__.'/../Gestionale/LetturaDebitiProva.php';
require_once __DIR__.'/../../Support/Gestionale/ChiusuraDiProva.php';
require_once __DIR__.'/OperaSuPiuAnniScenario.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    $ruolo = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $ruolo->givePermissionTo(Permission::firstOrCreate(['name' => 'Accesso pannello amministratore', 'guard_name' => 'web']));
    $this->user = User::factory()->create();
    $this->user->assignRole($ruolo);
    $this->withoutVite();
});

/** Che cosa dice la finestra, con il giorno o per riaprire, dalla pagina del 2027. */
function licFinestra($test, array $s, ?string $giorno = null, bool $riapri = false): array
{
    $query = $riapri ? ['riapri' => 1] : ['giorno' => $giorno];

    return $test->actingAs($test->user)->getJson(route('admin.gestionale.esercizi.gestioni.lavori', [$s['c'], $s['e27'], $s['facciata']]) . '?' . http_build_query($query))
        ->assertOk()->json();
}

/** Il clic, dalla pagina del 2027; rende il messaggio. */
function licClic($test, array $s, string $quale, array $campi = []): array
{
    $risposta = $test->actingAs($test->user)->from('/')->post(route('admin.gestionale.esercizi.gestioni.' . $quale, [$s['c'], $s['e27'], $s['facciata']]), $campi);

    return (array) $risposta->getSession()->get('message');
}

function licFine(array $s): ?string
{
    $f = DB::table('gestioni')->where('id', $s['facciata']->id)->value('data_fine');

    return $f === null ? null : substr((string) $f, 0, 10);
}

/** La facciata con i periodi veri nei due esercizi, come li scrivono «Nuova gestione» e l'apertura (lo scenario la lega con il periodo vuoto). */
function licCaso($test, ?string $fine, bool $legataAl2027 = true): array
{
    $s = opxCaso($test, $fine, $legataAl2027);
    foreach (['e', 'e27'] as $chiave) {
        DB::table('esercizio_gestione')->where('esercizio_id', $s[$chiave]->id)->where('gestione_id', $s['facciata']->id)
            ->update(\App\Services\Gestionale\CreazioneDellaGestione::periodoNellEsercizio($s['facciata']->fresh(), $s[$chiave]->fresh()));
    }

    return $s;
}

/** Il periodo della facciata nell'esercizio dato, come lo scrive `esercizio_gestione`. */
function licPeriodo(array $s, string $chiave): array
{
    $p = DB::table('esercizio_gestione')->where('esercizio_id', $s[$chiave]->id)->where('gestione_id', $s['facciata']->id)->first(['data_inizio', 'data_fine']);

    return [$p->data_inizio === null ? null : substr((string) $p->data_inizio, 0, 10), $p->data_fine === null ? null : substr((string) $p->data_fine, 0, 10)];
}

it('«Nuova gestione»: la straordinaria nasce senza fine, l\'ordinaria la vuole', function () {
    $s = licCaso($this, null);
    $nuova = fn (array $campi) => $this->actingAs($this->user)->post(route('admin.gestionale.esercizi.gestioni.store', [$s['c'], $s['e27']]), $campi + [
        'nome' => 'Tetto', 'descrizione' => null, 'data_inizio' => '2027-03-01', 'data_fine' => null, 'note' => null]);

    $nuova(['tipo' => 'straordinaria'])->assertSessionHasNoErrors();
    $tetto = DB::table('gestioni')->where('nome', 'Tetto')->first();
    expect($tetto->data_fine)->toBeNull()
        // Il periodo nell'esercizio: dal giorno d'inizio alla fine dell'anno, il confine aperto.
        ->and(licPeriodo(['e27' => $s['e27'], 'facciata' => (object) ['id' => $tetto->id]], 'e27'))->toBe(['2027-03-01', '2027-12-31']);

    $nuova(['tipo' => 'ordinaria', 'nome' => 'Altra'])->assertSessionHasErrors(['data_fine' => 'La gestione ordinaria ha una data di fine: quella dell\'anno che copre.']);
});

it('la finestra «Chiudi i lavori» dice le cifre del conguaglio e il rendiconto, e non scrive niente', function () {
    $s = licCaso($this, null);
    $this->travelTo('2027-06-01 10:00:00');

    $f = licFinestra($this, $s, '2027-05-31');
    expect($f['rifiuto'])->toBeNull()
        ->and($f['rendiconto'])->toBe('2027')
        ->and($f['cifre'])->toBe(['spesi' => 6500000, 'chiesti' => 6000000, 'conguaglio' => 500000, 'versano' => 2, 'a_credito' => 0, 'non_disponibili' => 0, 'non_calcolabile' => null])
        // L'anteprima si annulla: la fine resta vuota e i periodi come prima.
        ->and(licFine($s))->toBeNull()
        ->and(licPeriodo($s, 'e27'))->toBe(['2027-01-01', '2027-12-31']);

    // Chiusa nel 2026, prima di approvarlo: lì il conguaglio, € 10.000,00 a credito a testa.
    $f = licFinestra($this, $s, '2026-12-15');
    expect($f['rendiconto'])->toBe('2026')
        ->and($f['cifre'])->toMatchArray(['spesi' => 4000000, 'chiesti' => 6000000, 'conguaglio' => -2000000, 'versano' => 0, 'a_credito' => 2]);
});

it('un giorno prima di una spesa dei lavori di un anno dopo: la finestra lo dice con l\'anno in cui si conguaglia, e chiudere resta possibile', function () {
    $s = licCaso($this, null);
    $this->travelTo('2027-06-01 10:00:00');
    $dopo = fn (array $f) => array_values(array_filter($f['avvisi'] ?? [], fn (string $a) => str_contains($a, 'dopo il giorno scelto')));

    // Decisione 1365 (3): chiusa il 15/12/2026, la spesa del 15/05/2027 sta nel 2027 e lì si conguaglia da sola.
    $f = licFinestra($this, $s, '2026-12-15');
    expect($f['rifiuto'])->toBeNull()->and($f['rendiconto'])->toBe('2026')
        ->and($dopo($f))->toBe(['C\'è una spesa dei lavori del 15/05/2027 (€ 25.000,00) dopo il giorno scelto: con questo giorno si conguaglia nel 2027.']);

    // Una spesa dopo il giorno ma nello stesso esercizio va nello stesso conguaglio: non si dice. Il 10/09/2026 viene prima della spesa del 15/09/2026.
    expect($dopo(licFinestra($this, $s, '2026-09-10')))->toBe(['C\'è una spesa dei lavori del 15/05/2027 (€ 25.000,00) dopo il giorno scelto: con questo giorno si conguaglia nel 2027.'])
        // Con il giorno dopo l'ultima spesa niente da dire.
        ->and($dopo(licFinestra($this, $s, '2027-05-31')))->toBe([]);

    // Più spese: una frase sola, quante, il totale e l'ultima data.
    opxSpesa($s, $s['e27'], $s['facciata'], $s['voce'], $s['giornale'], 300000, '2027-04-10');
    expect($dopo(licFinestra($this, $s, '2026-12-15')))
        ->toBe(['Ci sono 2 spese dei lavori dopo il giorno scelto (€ 28.000,00 in tutto, l\'ultima del 15/05/2027): con questo giorno si conguagliano nel 2027.']);

    // L'avviso non ferma: il clic chiude i lavori con quel giorno.
    expect(licClic($this, $s, 'chiudi-i-lavori', ['data_fine' => '2026-12-15'])['type'])->toBe('success')
        ->and(licFine($s))->toBe('2026-12-15');
});

it('«Chiudi i lavori» scrive la fine e rifà i periodi; «Riapri i lavori» li rimette in corso', function () {
    $s = licCaso($this, null);
    $this->travelTo('2027-06-01 10:00:00');

    expect(licClic($this, $s, 'chiudi-i-lavori', ['data_fine' => '2027-05-31']))
        ->toEqual(['message' => 'I lavori di «Facciata» sono chiusi, finiti il 31/05/2027: il conguaglio si propone nel rendiconto 2027.', 'type' => 'success'])
        ->and(licFine($s))->toBe('2027-05-31')
        ->and(licPeriodo($s, 'e27'))->toBe(['2027-01-01', '2027-05-31'])
        ->and(licPeriodo($s, 'e'))->toBe(['2026-01-01', '2026-12-31']);

    // La finestra per riaprire dice il conguaglio che non si propone più.
    $f = licFinestra($this, $s, riapri: true);
    expect($f['rifiuto'])->toBeNull()->and($f['rendiconto'])->toBe('2027')->and($f['cifre']['conguaglio'])->toBe(500000);

    expect(licClic($this, $s, 'riapri-i-lavori'))->toEqual(['message' => 'I lavori di «Facciata» sono di nuovo in corso: il conguaglio si propone quando li chiudi.', 'type' => 'success'])
        ->and(licFine($s))->toBeNull()
        ->and(licPeriodo($s, 'e27'))->toBe(['2027-01-01', '2027-12-31']);
});

it('i rifiuti della chiusura: prima dell\'inizio, dopo oggi, già chiusi, anno approvato in corso, gestione non nell\'anno della fine', function () {
    $s = licCaso($this, null, legataAl2027: false);
    $this->travelTo('2027-06-01 10:00:00');

    // Il 2027 non ha la facciata: la finestra si chiede dalla pagina del 2026, che la gestione ha.
    $dal2026 = ['e27' => $s['e']] + $s;
    expect(licFinestra($this, $dal2026, '2025-12-31')['rifiuto'])->toBe('I lavori non finiscono prima di cominciare: «Facciata» è in corso dal 01/01/2026.')
        ->and(licFinestra($this, $dal2026, '2027-06-02')['rifiuto'])->toBe('I lavori si chiudono quando sono finiti: il giorno è al più oggi, il 01/06/2027.')
        // Appena aperta, senza il giorno: il nome e l'inizio, nessun errore e nessuna cifra; un giorno che non è un giorno sì.
        ->and(licFinestra($this, $dal2026, ''))->toBe(['nome' => 'Facciata', 'dal' => '2026-01-01', 'rifiuto' => null])
        ->and(licFinestra($this, $dal2026, '2027-02-30')['rifiuto'])->toBe('Scrivi il giorno in cui sono finiti i lavori.')
        // Lì il conguaglio non si proporrebbe.
        ->and(licFinestra($this, $dal2026, '2027-05-31')['rifiuto'])->toBe('La gestione non è nel 2027, dove i lavori finiscono, e lì il conguaglio non si proporrebbe: '
            .'portala lì con «Aggancia al 2027», dall\'elenco delle gestioni del 2026, poi chiudi i lavori.');

    // Il 2026 approvato con i lavori in corso: la fine va dopo il 31/12/2026 (Coda 1038).
    legaAEsercizio($s['e27'], $s['facciata']->id);
    DB::table('esercizi')->where('id', $s['e']->id)->update(['stato' => 'terminato']);
    cdpVersione($s['e']->fresh());
    expect(licFinestra($this, $s, '2026-12-15')['rifiuto'])->toBe('Il rendiconto 2026 è approvato con «Facciata» in corso: la fine va dopo il 31/12/2026, e il conguaglio si fa '
        .'in quell\'anno. Il giorno vero scrivilo nelle note.')
        ->and(licClic($this, $s, 'chiudi-i-lavori', ['data_fine' => '2026-12-15'])['type'])->toBe('error')
        ->and(licFine($s))->toBeNull();

    // Chiusi: per cambiare il giorno si riaprono prima.
    expect(licClic($this, $s, 'chiudi-i-lavori', ['data_fine' => '2027-05-31'])['type'])->toBe('success')
        ->and(licFinestra($this, $s, '2027-05-30')['rifiuto'])->toBe('I lavori di «Facciata» sono già chiusi, il 31/05/2027: per cambiare il giorno riaprili prima.');
});

it('non si riaprono i lavori già conguagliati in un rendiconto approvato', function () {
    $s = licCaso($this, '2026-11-30');
    $this->travelTo('2027-02-01 10:00:00');
    DB::table('esercizi')->where('id', $s['e']->id)->update(['stato' => 'terminato']);
    $versione = cdpVersione($s['e']->fresh());
    $frase = '«Facciata» è già conguagliata nel rendiconto 2026, che è approvato: la fine resta il 30/11/2026. Le spese scritte dopo la fine si conguagliano nel loro anno.';

    expect(licFinestra($this, $s, riapri: true)['rifiuto'])->toBe($frase)
        ->and(licClic($this, $s, 'riapri-i-lavori'))->toEqual(['message' => $frase, 'type' => 'error'])
        ->and(licFine($s))->toBe('2026-11-30');

    // Con l'approvazione annullata si riaprono.
    $versione->update(['stato' => RendicontoVersione::ANNULLATA]);
    expect(licClic($this, $s, 'riapri-i-lavori')['type'])->toBe('success')->and(licFine($s))->toBeNull();
});

it('«Modifica gestione» di una straordinaria non tocca la fine, e la pagina dice lo stato dei lavori', function () {
    $s = licCaso($this, null);
    $this->travelTo('2027-06-01 10:00:00');
    $salva = fn (array $campi) => $this->actingAs($this->user)->from('/')->put(route('admin.gestionale.esercizi.gestioni.update', [$s['c'], $s['e27'], $s['facciata']]), $campi + [
        'nome' => 'Facciata', 'descrizione' => 'Facciata', 'tipo' => 'straordinaria', 'data_inizio' => '2026-01-01', 'note' => null]);

    $salva(['data_fine' => '2026-12-31', 'nome' => 'Facciata sud'])->assertSessionHasNoErrors();
    expect(licFine($s))->toBeNull()->and(DB::table('gestioni')->where('id', $s['facciata']->id)->value('nome'))->toBe('Facciata sud');

    $pagina = fn () => $this->actingAs($this->user)->get(route('admin.gestionale.esercizi.gestioni.edit', [$s['c'], $s['e27'], $s['facciata']]))->assertOk();
    $pagina()->assertInertia(fn (AssertableInertia $p) => $p->where('lavori', ['in_corso' => true, 'fine' => null, 'si_riapre' => false])->etc());

    licClic($this, $s, 'chiudi-i-lavori', ['data_fine' => '2027-05-31']);
    $pagina()->assertInertia(fn (AssertableInertia $p) => $p->where('lavori', ['in_corso' => false, 'fine' => '2027-05-31', 'si_riapre' => true])->etc());

    // Diventa ordinaria: la fine si chiede.
    $salva(['tipo' => 'ordinaria'])->assertSessionHasErrors('data_fine');
});

it('la scheda del rendiconto dice «Lavori in corso» e il gesto; i controlli lo ricordano prima del voto, «Approva» dopo', function () {
    $s = licCaso($this, null);
    $this->travelTo('2027-02-01 10:00:00');
    $letto = app(\App\Services\Gestionale\ConguaglioDelRendiconto::class)->leggi($s['e']->fresh());
    $scheda = app(\App\Services\Gestionale\ConguaglioDelRendiconto::class)->righe($s['c'], $s['e']->fresh(), $letto);
    $facciata = collect($scheda['gestioni'])->firstWhere('id', $s['facciata']->id);
    expect($facciata['in_corso'])->toMatchArray(['frase' => 'Spesi € 40.000,00, chiesti € 60.000,00. Il conguaglio si propone quando chiudi i lavori.',
        'senza_data_fine' => true, 'lavori_in_corso' => true]);

    // Prima del voto: la riga «per sapere» dei controlli, con il gesto.
    $riga = collect(\App\Services\Gestionale\PerSapereDelConguaglio::tutti($letto))->firstWhere('id', 'PL-' . $s['facciata']->id);
    expect($riga)->toMatchArray(['esito' => 'per_sapere', 'nome' => 'Lavori in corso', 'azione' => 'chiudi-lavori', 'azione_parametro' => (string) $s['facciata']->id,
        'nota' => 'Facciata: lavori in corso dal 01/01/2026, spesi € 40.000,00, chiesti € 60.000,00. Se sono finiti nel 2026, chiudili prima che l\'assemblea approvi il '
            .'rendiconto: dopo, il conguaglio va nel 2027.']);

    // Il rendiconto approvato: la riga dei controlli non c'è più, e «Approva il 2026» ha la sua.
    DB::table('esercizi')->where('id', $s['e']->id)->update(['stato' => 'terminato']);
    cdpVersione($s['e']->fresh());
    expect(collect(\App\Services\Gestionale\PerSapereDelConguaglio::tutti(app(\App\Services\Gestionale\ConguaglioDelRendiconto::class)->leggi($s['e']->fresh())))
        ->firstWhere('id', 'PL-' . $s['facciata']->id))->toBeNull();
    $p = $this->actingAs($this->user)->get(route('admin.gestionale.esercizi.approvazione', ['condominio' => $s['c']->id, 'esercizio' => $s['e']->id]))->assertOk()
        ->viewData('page')['props'];
    expect(collect($p['controlli'])->firstWhere('chiave', 'stagione_in_corso')['frase'])
        ->toBe('Facciata: lavori in corso dal 01/01/2026, spesi € 40.000,00, chiesti € 60.000,00. Le sue cifre non si toccano: il conguaglio si fa nell\'anno in cui chiudi i lavori.');
});
