<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2, tappa 2, punto B4 (decisione 1116): cambiare i millesimi mentre c'è un esercizio terminato chiede la conferma con le cifre.
 *
 * Il caso: la tabella «Proprietà» ha l'Interno 4 di Rossi a 100 millesimi e l'Interno 5 di Verdi a 900; nel 2026 la voce «Pulizie» ha speso
 * € 10.000,00. Il 2026 è terminato, il 2027 in corso. L'amministratore porta l'Interno 4 a 120 e l'Interno 5 a 880: il conguaglio 2026 di Rossi sale
 * di € 200,00 (da € 1.000,00 a € 1.200,00). Senza conferma non si salva, con la conferma sì; senza un terminato (il 2026 approvato) si salva subito.
 * Lo stesso per le tabelle della voce («Rimuovi tabella»).
 */

use App\Services\Gestionale\MillesimiConIlTerminato;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Beta51PianoRateScenario.php';
require_once __DIR__.'/ConguaglioMisuraScenario.php';

uses(RefreshDatabase::class);

const B2MT_FRASE = 'Il conguaglio dell\'esercizio «Esercizio 2026», terminato, non è ancora approvato e si calcola con le tabelle di oggi: cambiandole ora cambia anche il suo. '
    . 'Chi cambia di più: il conguaglio di Rossi sale di € 200,00 (da € 1.000,00 a € 1.200,00); cambia anche per un\'altra persona.';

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
function b2mtSalva($test, Beta51Scenario $s, array $millesimi, bool $conferma = false)
{
    $tabella = $s->tabelle['Proprietà'];
    $quote = DB::table('quote_tabella')->where('tabella_id', $tabella->id)->get()->keyBy('immobile_id');
    $righe = [];
    foreach ($millesimi as $unita => $valore) {
        $righe[] = ['id' => (int) $quote[$s->unita[$unita]->id]->id, 'immobile' => ['id' => $s->unita[$unita]->id], 'valore' => $valore];
    }

    return $test->actingAs($s->admin)->from('/millesimi')->put(route('admin.gestionale.tabelle.quote.update', [$s->c, $tabella]),
        ['quote' => $righe, 'created_by' => $s->admin->id, 'updated_by' => $s->admin->id] + ($conferma ? [MillesimiConIlTerminato::CAMPO => true] : []));
}

function b2mtMillesimi(Beta51Scenario $s): array
{
    return DB::table('quote_tabella')->where('tabella_id', $s->tabelle['Proprietà']->id)->orderBy('immobile_id')->pluck('valore')->map(fn ($v) => (float) $v)->all();
}

it('1116 — con il 2026 terminato, 100 → 120 sull\'Interno 4: non si salva, e la frase dice che il conguaglio 2026 di Rossi sale di € 200,00', function () {
    $s = b2mtScenario($this);

    b2mtSalva($this, $s, ['4' => 120, '5' => 880])->assertRedirect('/millesimi')->assertSessionHasErrors([MillesimiConIlTerminato::CAMPO => B2MT_FRASE]);

    expect(b2mtMillesimi($s))->toBe([100.0, 900.0])
        ->and(MillesimiConIlTerminato::conguagli($s->e->fresh())[$s->persona('rossi')->id])->toBe(100000);
});

it('1116 — con la conferma si salva come prima, e il conguaglio 2026 di Rossi è € 1.200,00', function () {
    $s = b2mtScenario($this);

    b2mtSalva($this, $s, ['4' => 120, '5' => 880], conferma: true)->assertSessionHasNoErrors();

    expect(b2mtMillesimi($s))->toBe([120.0, 880.0])
        ->and(MillesimiConIlTerminato::conguagli($s->e->fresh())[$s->persona('rossi')->id])->toBe(120000);
});

it('1116 — senza un esercizio terminato (il 2026 approvato) i millesimi si salvano subito; un cambio che non tocca il conguaglio del terminato anche', function () {
    $s = b2mtScenario($this, 'approvato');
    b2mtSalva($this, $s, ['4' => 120, '5' => 880])->assertSessionHasNoErrors();
    expect(b2mtMillesimi($s))->toBe([120.0, 880.0]);

    $t = b2mtScenario($this);
    b2mtSalva($this, $t, ['4' => 100, '5' => 900])->assertSessionHasNoErrors();
    expect(b2mtMillesimi($t))->toBe([100.0, 900.0]);
});

it('1116 — «Rimuovi tabella» dalla voce «Pulizie» con il 2026 terminato chiede la conferma; con la conferma la tabella si toglie', function () {
    $s = b2mtScenario($this);
    $rotta = route('admin.gestionale.esercizi.piani-conti.conti.dissocia-tabella',
        [$s->c, $s->e, $s->gestioni['Ordinaria']['pc'], $s->voci['Pulizie']['conto'], $s->tabelle['Proprietà']]);
    $legami = fn () => DB::table('conto_tabella_millesimale')->where('conto_id', $s->voci['Pulizie']['conto']->id)->count();

    $r = $this->actingAs($s->admin)->from('/voci')->delete($rotta);
    $r->assertSessionHasErrors(MillesimiConIlTerminato::CAMPO);
    expect(session('errors')->first(MillesimiConIlTerminato::CAMPO))->toStartWith('Il conguaglio dell\'esercizio «Esercizio 2026», terminato, non è ancora approvato')
        ->and($legami())->toBe(1);

    $this->actingAs($s->admin)->from('/voci')->delete($rotta, [MillesimiConIlTerminato::CAMPO => true])->assertSessionHasNoErrors();
    expect($legami())->toBe(0);
});

it('1141 (c) — Rossi ha l\'Interno 4 e l\'Interno 5, e 20 millesimi passano dal 4 al 5 con il 2026 terminato: il suo totale non cambia, ma la conferma si chiede e dice l\'unità', function () {
    $s = b2mtScenario($this, dueUnita: true);

    // Prima il confronto era per persona: il totale di Rossi resta € 2.000,00, e i millesimi si salvavano senza conferma, cambiando il rendiconto per unità.
    b2mtSalva($this, $s, ['4' => 80, '5' => 120, '6' => 800])->assertRedirect('/millesimi')->assertSessionHasErrors([MillesimiConIlTerminato::CAMPO =>
        'Il conguaglio dell\'esercizio «Esercizio 2026», terminato, non è ancora approvato e si calcola con le tabelle di oggi: cambiandole ora cambia anche il suo. '
        . 'Chi cambia di più: il conguaglio di Rossi per l\'unità «Interno 4» scende di € 200,00 (da € 1.000,00 a € 800,00), e il suo totale non cambia; '
        // La (p) della prova insieme della 1.13.0-beta.2: l'altra unità, quando è una sola, si nomina.
        . 'cambia anche per l\'unità «Interno 5».']);
    expect(b2mtMillesimi($s))->toBe([100.0, 100.0, 800.0])
        ->and(MillesimiConIlTerminato::conguagli($s->e->fresh())[$s->persona('rossi')->id])->toBe(200000);

    b2mtSalva($this, $s, ['4' => 80, '5' => 120, '6' => 800], conferma: true)->assertSessionHasNoErrors();
    expect(b2mtMillesimi($s))->toBe([80.0, 120.0, 800.0]);
});

it('la (i) della prova insieme: con le cifre a credito la frase dice «il credito … sale di», senza segni meno; a debito resta «il conguaglio»', function () {
    $come = new ReflectionMethod(\App\Services\Gestionale\MillesimiConIlTerminato::class, 'comeCambia');

    expect($come->invoke(null, 'di Elio Prova', -50000, -52000))->toBe('il credito di Elio Prova sale di € 20,00 (da € 500,00 a € 520,00)')
        ->and($come->invoke(null, 'di Elio Prova', -50000, -48000))->toBe('il credito di Elio Prova scende di € 20,00 (da € 500,00 a € 480,00)')
        ->and($come->invoke(null, 'di Rossi', 100000, 120000))->toBe('il conguaglio di Rossi sale di € 200,00 (da € 1.000,00 a € 1.200,00)');
});
