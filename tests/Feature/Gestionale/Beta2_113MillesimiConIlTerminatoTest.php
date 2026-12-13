<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2, tappa 2, punto B4 (decisione 1116), riscritta nella 1.13.0-beta.3 (Coda 956, decisione 1281): cambiare i millesimi mentre c'è un esercizio
 * terminato non chiede più «Salva lo stesso» con una frase, ma da quando valgono: «Dal 2027» o «Anche per il 2026». La conferma `conferma_terminato` non
 * esiste più; la scelta è `dal` nella richiesta, e senza di lei il cambio non si scrive e la risposta è la finestra (flash `da_quando`).
 *
 * Il caso: la tabella «Proprietà» ha l'Interno 4 di Rossi a 100 millesimi e l'Interno 5 di Verdi a 900; nel 2026 la voce «Pulizie» ha speso
 * € 10.000,00. Il 2026 è terminato, il 2027 in corso. L'amministratore porta l'Interno 4 a 120 e l'Interno 5 a 880: il conguaglio 2026 di Rossi sale
 * di € 200,00 (da € 1.000,00 a € 1.200,00). Senza scelta non si salva, con «Dal 2027» il 2026 resta com'era, con «Anche per il 2026» cambia; senza un
 * terminato non approvato (il 2026 approvato) si salva subito. Lo stesso per le tabelle della voce («Rimuovi tabella»).
 */

use App\Services\Gestionale\MillesimiConIlTerminato;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Beta51PianoRateScenario.php';
require_once __DIR__.'/ConguaglioMisuraScenario.php';

uses(RefreshDatabase::class);

/**
 * Rossi (Interno 4, 100) e Verdi (Interno 5, 900), € 10.000,00 di «Pulizie» sul giornale del 2026; il 2026 nello stato dato e il 2027 in corso. Con
 * `$dueUnita` (1141 (c)) Rossi ha l'Interno 4 e l'Interno 5, 100 millesimi ciascuno, e Verdi l'Interno 6 con 800.
 */
function b2mtScenario($test, string $stato2026 = 'terminato', bool $dueUnita = false): Beta51Scenario
{
    $test->travelTo('2027-01-20 10:00:00');
    $s = $dueUnita
        ? Beta51Scenario::nuovo($test)->tabella('Proprietà', ['4' => 100, '5' => 100, '6' => 800])->titolare('4', 'rossi')->titolare('5', 'rossi')->titolare('6', 'verdi')->gestione('Ordinaria')
        : Beta51Scenario::nuovo($test)->tabella('Proprietà', ['4' => 100, '5' => 900])->titolare('4', 'rossi')->titolare('5', 'verdi')->gestione('Ordinaria');
    $s->voce('Ordinaria', 'Pulizie', 1000000, ['Proprietà' => 100]);
    // Dalla Coda 714 i millesimi si cambiano con «Modifica condomini».
    \Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'Modifica condomini', 'guard_name' => 'web']);
    $s->admin->givePermissionTo('Modifica condomini');
    $adesso = now()->format('Y-m-d H:i:s');
    $costi = DB::table('conti_contabili')->insertGetId(['condominio_id' => $s->c->id, 'ruolo' => null, 'codice' => 'B2MT-COSTI', 'nome' => 'Costi', 'tipo' => 'costo', 'categoria' => 'costi',
        'created_at' => $adesso, 'updated_at' => $adesso]);
    $debiti = DB::table('conti_contabili')->insertGetId(['condominio_id' => $s->c->id, 'ruolo' => null, 'codice' => 'B2MT-DEB', 'nome' => 'Debiti verso fornitori', 'tipo' => 'passivo',
        'categoria' => 'debiti', 'created_at' => $adesso, 'updated_at' => $adesso]);
    cgmSpesa($s->c, $s->e, (int) $s->gestioni['Ordinaria']['g']->id, (int) $s->voci['Pulizie']['conto']->id, 1000000, '2026-10-01', $costi, $debiti, null, $adesso);
    apriIl2027((int) $s->c->id, (int) $s->gestioni['Ordinaria']['g']->id, (int) $s->e->id, $stato2026);

    return $s;
}

/** «Salva quote» dalla pagina della tabella, con i millesimi dati per unità. */
function b2mtSalva($test, Beta51Scenario $s, array $millesimi, ?string $dal = null)
{
    $tabella = $s->tabelle['Proprietà'];
    $quote = DB::table('quote_tabella')->where('tabella_id', $tabella->id)->get()->keyBy('immobile_id');
    $righe = [];
    foreach ($millesimi as $unita => $valore) {
        $righe[] = ['id' => (int) $quote[$s->unita[$unita]->id]->id, 'immobile' => ['id' => $s->unita[$unita]->id], 'valore' => $valore];
    }

    return $test->actingAs($s->admin)->from('/millesimi')->put(route('admin.gestionale.tabelle.quote.update', [$s->c, $tabella]),
        ['quote' => $righe, 'created_by' => $s->admin->id, 'updated_by' => $s->admin->id] + ($dal === null ? [] : [MillesimiConIlTerminato::CAMPO => $dal]));
}

function b2mtMillesimi(Beta51Scenario $s): array
{
    return DB::table('quote_tabella')->where('tabella_id', $s->tabelle['Proprietà']->id)->orderBy('immobile_id')->pluck('valore')->map(fn ($v) => (float) $v)->all();
}

it('1281 — con il 2026 terminato, 100 → 120 sull\'Interno 4: non si salva, e la finestra dice che il conguaglio 2026 di Rossi sale da € 1.000,00 a € 1.200,00', function () {
    $s = b2mtScenario($this);

    b2mtSalva($this, $s, ['4' => 120, '5' => 880])->assertRedirect('/millesimi')->assertSessionHasNoErrors();
    $finestra = session(MillesimiConIlTerminato::FLASH);

    expect(b2mtMillesimi($s))->toBe([100.0, 900.0])
        ->and(MillesimiConIlTerminato::conguagli($s->e->fresh())[$s->persona('rossi')->id])->toBe(100000)
        ->and($finestra['scelte'][1]['testo'])->toBe('È la correzione di un errore.')
        ->and($finestra['scelte'][1]['cifre'])->toBe([['titolo' => 'Conguaglio 2026, da versare', 'righe' => [
            ['nome' => 'Rossi', 'prima' => '€ 1.000,00', 'dopo' => '€ 1.200,00'], ['nome' => 'Verdi', 'prima' => '€ 9.000,00', 'dopo' => '€ 8.800,00']], 'altre' => null]])
        ->and($finestra['scelte'][0]['testo'])->toBe('Il 2026 si divide ancora con i millesimi di prima. Il conguaglio 2026 di Rossi resta € 1.000,00.');
});

it('1281 — con «Anche per il 2026» si salva e il conguaglio 2026 di Rossi è € 1.200,00; con «Dal 2027» si salva e resta € 1.000,00', function () {
    $s = b2mtScenario($this);
    b2mtSalva($this, $s, ['4' => 120, '5' => 880], 'anche_terminato')->assertSessionHasNoErrors();
    expect(b2mtMillesimi($s))->toBe([120.0, 880.0])
        ->and(MillesimiConIlTerminato::conguagli($s->e->fresh())[$s->persona('rossi')->id])->toBe(120000);

    $t = b2mtScenario($this);
    b2mtSalva($this, $t, ['4' => 120, '5' => 880], 'prossimo')->assertSessionHasNoErrors();
    expect(b2mtMillesimi($t))->toBe([120.0, 880.0])
        ->and(MillesimiConIlTerminato::conguagli($t->e->fresh())[$t->persona('rossi')->id])->toBe(100000);
});

it('1281 — senza un esercizio terminato non approvato (il 2026 approvato) i millesimi si salvano subito; un cambio che non tocca il conguaglio anche', function () {
    $s = b2mtScenario($this, 'approvato');
    b2mtSalva($this, $s, ['4' => 120, '5' => 880])->assertSessionHasNoErrors();
    expect(b2mtMillesimi($s))->toBe([120.0, 880.0])->and(session(MillesimiConIlTerminato::FLASH))->toBeNull();

    $t = b2mtScenario($this);
    b2mtSalva($this, $t, ['4' => 100, '5' => 900])->assertSessionHasNoErrors();
    expect(b2mtMillesimi($t))->toBe([100.0, 900.0])->and(session(MillesimiConIlTerminato::FLASH))->toBeNull();
});

it('1281 — «Rimuovi tabella» dalla voce «Pulizie» con il 2026 terminato chiede da quando vale; con la scelta la tabella si toglie', function () {
    $s = b2mtScenario($this);
    $rotta = route('admin.gestionale.esercizi.piani-conti.conti.dissocia-tabella',
        [$s->c, $s->e, $s->gestioni['Ordinaria']['pc'], $s->voci['Pulizie']['conto'], $s->tabelle['Proprietà']]);
    $legami = fn () => DB::table('conto_tabella_millesimale')->where('conto_id', $s->voci['Pulizie']['conto']->id)->count();

    $this->actingAs($s->admin)->from('/voci')->delete($rotta)->assertSessionHasNoErrors();
    expect(session(MillesimiConIlTerminato::FLASH)['titolo'])->toBe('Da quando vale la nuova divisione di «Pulizie»?')->and($legami())->toBe(1);

    $this->actingAs($s->admin)->from('/voci')->delete($rotta, [MillesimiConIlTerminato::CAMPO => 'prossimo'])->assertSessionHasNoErrors();
    expect($legami())->toBe(0);
});

it('1141 (c) — Rossi ha l\'Interno 4 e l\'Interno 5, e 20 millesimi passano dal 4 al 5 con il 2026 terminato: il suo totale non cambia, ma la finestra si apre e dice le unità', function () {
    $s = b2mtScenario($this, dueUnita: true);

    // Il confronto è per persona e per unità: il totale di Rossi resta € 2.000,00, e il rendiconto per unità del 2026 cambia.
    b2mtSalva($this, $s, ['4' => 80, '5' => 120, '6' => 800])->assertRedirect('/millesimi')->assertSessionHasNoErrors();
    $finestra = session(MillesimiConIlTerminato::FLASH);

    expect($finestra['scelte'][1]['cifre'][0]['righe'])->toBe([
        ['nome' => 'Rossi, «Interno 4»', 'prima' => '€ 1.000,00', 'dopo' => '€ 800,00'], ['nome' => 'Rossi, «Interno 5»', 'prima' => '€ 1.000,00', 'dopo' => '€ 1.200,00']]);
    expect(b2mtMillesimi($s))->toBe([100.0, 100.0, 800.0])
        ->and(MillesimiConIlTerminato::conguagli($s->e->fresh())[$s->persona('rossi')->id])->toBe(200000);

    b2mtSalva($this, $s, ['4' => 80, '5' => 120, '6' => 800], 'anche_terminato')->assertSessionHasNoErrors();
    expect(b2mtMillesimi($s))->toBe([80.0, 120.0, 800.0]);
});

it('la (i) della prova insieme: con le cifre a credito il titolo del gruppo dice «a credito», senza segni meno; le persone oltre la seconda sono una parola', function () {
    $passo = (new ReflectionClass(MillesimiConIlTerminato::class))->newInstanceWithoutConstructor();
    $gruppo = fn (array $cifre) => (new ReflectionMethod($passo, 'gruppo'))->invoke($passo, 'Conguaglio 2026',
        ['righe' => array_map(fn (array $c) => ['nome' => $c[0], 'unita' => null, 'prima' => $c[1], 'dopo' => $c[2]], $cifre), 'altre' => 0]);

    expect($gruppo([['Elio Prova', -50000, -52000], ['Rossi', -48000, 0], ['Verdi', -100, -200]]))->toBe(['titolo' => 'Conguaglio 2026, a credito', 'righe' => [
        ['nome' => 'Elio Prova', 'prima' => '€ 500,00', 'dopo' => '€ 520,00'], ['nome' => 'Rossi', 'prima' => '€ 480,00', 'dopo' => '€ 0,00']], 'altre' => 'Cambia anche per un\'altra persona.'])
        ->and($gruppo([['Elio Prova', -50000, 2000], ['Rossi', 1, 2], ['Verdi', 1, 2], ['Neri', 1, 2]]))->toMatchArray(['titolo' => 'Conguaglio 2026', 'altre' => 'Cambia anche per altre 2 persone.'])
        ->and($gruppo([['Elio Prova', -50000, 2000]])['righe'][0])->toBe(['nome' => 'Elio Prova', 'prima' => 'a credito € 500,00', 'dopo' => 'da versare € 20,00'])
        ->and($gruppo([]))->toBeNull();
});
