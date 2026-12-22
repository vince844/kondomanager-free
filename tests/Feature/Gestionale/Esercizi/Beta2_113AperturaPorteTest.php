<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2, tappa 3a: le porte lato server di «Apri il 2027».
 *
 * - l'elenco degli esercizi riceve la prop `apertura` (`null` senza un in corso; `attiva` falsa prima del giorno dopo la fine, 1094);
 * - l'indirizzo di «Nuovo esercizio», che rifiutava l'anno dopo l'in corso con la frase e i dati del pulsante (1125), ora apre il wizard del condominio:
 *   la pagina non c'è più (decisione 1216);
 * - la modifica dell'in corso con date che lasciano fuori registrazioni dell'esercizio: la prima volta la domanda sotto `conferma_registrazioni_fuori`,
 *   con la cifra; con la conferma si salva (1123 (1)).
 */

use App\Exceptions\Gestionale\EsercizioDaAprireException;
use App\Models\Esercizio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/../Beta51PianoRateScenario.php';

uses(RefreshDatabase::class);

function ap3pScenario($test, string $oggi): Beta51Scenario
{
    $test->travelTo('2026-01-10 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['4' => 600, '5' => 400])->titolare('4', 'rossi')->titolare('5', 'verdi')->gestione('Ordinaria');
    $test->travelTo($oggi);

    return $s;
}

/** Una scrittura dell'esercizio con la data (dare e avere su due conti della prova). */
function ap3pScrittura(Beta51Scenario $s, string $giorno, string $tipo = 'altro'): int
{
    $adesso = now()->format('Y-m-d H:i:s');
    $conti = DB::table('conti_contabili')->where('condominio_id', $s->c->id)->whereIn('codice', ['AP3P-C', 'AP3P-D'])->pluck('id', 'codice')->all();
    $costi = $conti['AP3P-C'] ?? DB::table('conti_contabili')->insertGetId(['condominio_id' => $s->c->id, 'codice' => 'AP3P-C', 'nome' => 'Costi', 'tipo' => 'costo',
        'categoria' => 'costi', 'created_at' => $adesso, 'updated_at' => $adesso]);
    $debiti = $conti['AP3P-D'] ?? DB::table('conti_contabili')->insertGetId(['condominio_id' => $s->c->id, 'codice' => 'AP3P-D', 'nome' => 'Debiti', 'tipo' => 'passivo',
        'categoria' => 'debiti', 'created_at' => $adesso, 'updated_at' => $adesso]);
    $sc = DB::table('scritture_contabili')->insertGetId(['condominio_id' => $s->c->id, 'gestione_id' => $s->gestioni['Ordinaria']['g']->id, 'esercizio_id' => $s->e->id,
        'data_registrazione' => $giorno, 'data_competenza' => $giorno, 'numero_protocollo' => 'AP3P-' . $giorno . '-' . uniqid(), 'causale' => 'Spesa',
        'tipo_movimento' => $tipo, 'stato' => 'registrata', 'created_at' => $adesso, 'updated_at' => $adesso]);
    DB::table('righe_scritture')->insert([
        ['scrittura_id' => $sc, 'conto_contabile_id' => $costi, 'tipo_riga' => 'dare', 'importo' => 1000, 'created_at' => $adesso, 'updated_at' => $adesso],
        ['scrittura_id' => $sc, 'conto_contabile_id' => $debiti, 'tipo_riga' => 'avere', 'importo' => 1000, 'created_at' => $adesso, 'updated_at' => $adesso],
    ]);

    return $sc;
}

function ap3pModifica($test, Beta51Scenario $s, array $piu = [])
{
    return $test->actingAs($s->admin)->from('/modifica')->put(route('admin.gestionale.esercizi.update', [$s->c, $s->e]), array_merge([
        'nome' => 'Esercizio 2026', 'descrizione' => 'Esercizio 2026', 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31', 'note' => null,
    ], $piu));
}

it('l\'elenco: «Apri il 2027 dal 01/01/2027» spento prima del giorno, acceso dal 01/01/2027; senza un esercizio in corso parte dall\'ultimo (1219)', function () {
    $s = ap3pScenario($this, '2026-12-10 10:00:00');
    $elenco = fn () => $this->actingAs($s->admin)->get(route('admin.gestionale.esercizi.index', [$s->c]))->assertOk()->viewData('page')['props']['apertura'];

    expect($elenco())->toBe(['etichetta' => '2027', 'si_apre_dal' => '2027-01-01', 'attiva' => false,
        'href' => '/admin/gestionale/' . $s->c->id . '/esercizi/apertura', 'finisce' => 'il 2026']);

    $this->travelTo('2027-01-01 10:00:00');
    expect($elenco()['attiva'])->toBeTrue();

    // Decisione 1219: senza un esercizio in corso il pulsante c'è, dal giorno dopo la fine dell'ultimo.
    DB::table('esercizi')->where('id', $s->e->id)->update(['stato' => Esercizio::TERMINATO]);
    expect($elenco())->toBe(['etichetta' => '2027', 'si_apre_dal' => '2027-01-01', 'attiva' => true,
        'href' => '/admin/gestionale/' . $s->c->id . '/esercizi/apertura', 'finisce' => 'il 2026']);
});

it('un esercizio che sta in due anni: `finisce` è il nome del pulsante «Approva l\'«Esercizio 2025/2026»», non un anno contato all\'indietro', function () {
    $s = ap3pScenario($this, '2026-12-10 10:00:00');
    DB::table('esercizi')->where('id', $s->e->id)->update(['nome' => 'Esercizio 2025/2026', 'data_inizio' => '2025-11-01', 'data_fine' => '2026-10-31']);

    expect($this->actingAs($s->admin)->get(route('admin.gestionale.esercizi.index', [$s->c]))->viewData('page')['props']['apertura']['finisce'])
        ->toBe('l\'«Esercizio 2025/2026»');
});

it('l\'elenco con l\'«Esercizio 2027» bloccato già creato: l\'etichetta è la sua', function () {
    $s = ap3pScenario($this, '2027-01-04 10:00:00');
    Esercizio::factory()->create(['condominio_id' => $s->c->id, 'nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31',
        'stato' => Esercizio::BLOCCATO]);

    expect($this->actingAs($s->admin)->get(route('admin.gestionale.esercizi.index', [$s->c]))->viewData('page')['props']['apertura'])
        ->toBe(['etichetta' => '2027', 'si_apre_dal' => '2027-01-01', 'attiva' => true, 'href' => '/admin/gestionale/' . $s->c->id . '/esercizi/apertura', 'finisce' => 'il 2026']);
});

it('l\'indirizzo di «Nuovo esercizio» il 04/01/2027 apre «Apri il 2027» del condominio, e non scrive niente (decisione 1216)', function () {
    $s = ap3pScenario($this, '2027-01-04 10:00:00');

    $this->actingAs($s->admin)->get(route('admin.gestionale.esercizi.create', [$s->c]))
        ->assertRedirect(route('admin.gestionale.esercizi.apertura', [$s->c]));
    // Il wizard si apre, con il 2027 da aprire.
    $this->actingAs($s->admin)->get(route('admin.gestionale.esercizi.apertura', [$s->c]))->assertOk()
        ->assertInertia(fn ($p) => $p->component('gestionale/esercizi/AperturaEsercizio'));

    expect(session(EsercizioDaAprireException::CODICE))->toBeNull()
        ->and(Esercizio::where('condominio_id', $s->c->id)->count())->toBe(1);
});

it('la modifica dell\'in corso che lascia fuori 12 registrazioni: la domanda con la cifra; con la conferma si salva', function () {
    $s = ap3pScenario($this, '2026-12-20 10:00:00');
    foreach (range(1, 12) as $n) {
        ap3pScrittura($s, '2026-12-' . str_pad((string) $n, 2, '0', STR_PAD_LEFT));
    }
    ap3pScrittura($s, '2026-06-10');
    // Le cancellate e le aperture non contano.
    DB::table('scritture_contabili')->where('id', ap3pScrittura($s, '2026-12-15'))->update(['deleted_at' => now()]);
    ap3pScrittura($s, '2026-12-16', 'apertura');

    ap3pModifica($this, $s, ['data_fine' => '2026-11-30'])->assertSessionHasErrors(['conferma_registrazioni_fuori' => 'Con queste date 12 registrazioni dell\'«Esercizio 2026» '
        . 'restano fuori dal suo periodo: le trovi nei controlli dell\'apertura. Salva lo stesso?']);
    expect($s->e->fresh()->data_fine->toDateString())->toBe('2026-12-31');

    ap3pModifica($this, $s, ['data_fine' => '2026-11-30', 'conferma_registrazioni_fuori' => true])->assertSessionHasNoErrors();
    expect($s->e->fresh()->data_fine->toDateString())->toBe('2026-11-30');
});

it('la modifica che non lascia fuori niente non chiede: allungare l\'in corso, cambiare il nome, una registrazione sola al singolare', function () {
    $s = ap3pScenario($this, '2026-12-20 10:00:00');
    ap3pScrittura($s, '2026-12-10');

    ap3pModifica($this, $s, ['nome' => 'Anno 2026'])->assertSessionHasNoErrors();
    ap3pModifica($this, $s, ['nome' => 'Anno 2026', 'data_inizio' => '2025-12-01'])->assertSessionHasNoErrors();
    expect($s->e->fresh()->data_inizio->toDateString())->toBe('2025-12-01');

    ap3pModifica($this, $s, ['nome' => 'Anno 2026', 'data_inizio' => '2025-12-01', 'data_fine' => '2026-11-30'])
        ->assertSessionHasErrors(['conferma_registrazioni_fuori' => 'Con queste date 1 registrazione dell\'esercizio «Anno 2026» resta fuori dal suo periodo: le trovi nei '
            . 'controlli dell\'apertura. Salva lo stesso?']);
});

it('le date di un terminato restano ferme con la frase di prima, senza la domanda', function () {
    $s = ap3pScenario($this, '2027-01-04 10:00:00');
    ap3pScrittura($s, '2026-12-10');
    DB::table('esercizi')->where('id', $s->e->id)->update(['stato' => Esercizio::TERMINATO]);

    ap3pModifica($this, $s, ['data_fine' => '2026-11-30', 'conferma_registrazioni_fuori' => true])->assertSessionHasErrors(['data_fine'])
        ->assertSessionDoesntHaveErrors(['conferma_registrazioni_fuori']);
});
