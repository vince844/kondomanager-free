<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/*
 * 1.13.0-beta.4, lente «decide l'amministratore» della chiusura, R2: il giorno da cui il passaggio vale nei conti si ricalcola alla registrazione dallo
 * stato degli esercizi. La pagina rimanda il giorno che ha mostrato (`decorrenza_vista`); se nel frattempo un esercizio è stato approvato o riaperto,
 * niente si scrive. Il 2025 è approvato, il 2026 terminato, il 2027 in corso; la vendita di Galli a Neri è del 15/06/2025.
 */

use App\Models\Esercizio;
use App\Models\Gestionale\RendicontoVersione;
use App\Models\Gestionale\Subentro;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Beta51PianoRateScenario.php';

uses(RefreshDatabase::class);

function ldvScenario($test): array
{
    $test->travelTo('2026-03-15 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['1' => 600, '3' => 400])->titolare('1', 'rossi')->titolare('3', 'galli')->gestione('Ordinaria');
    $s->persona('neri');
    $e25 = Esercizio::factory()->create(['condominio_id' => $s->c->id, 'nome' => 'Esercizio 2025', 'data_inizio' => '2025-01-01', 'data_fine' => '2025-12-31', 'stato' => 'approvato']);
    $ordinaria = (int) $s->gestioni['Ordinaria']['g']->id;
    $riga = fn (string $chi, string $unita, int $a) => ['gestione_id' => $ordinaria, 'anagrafica_id' => $s->persona($chi)->id, 'immobile_id' => $s->unita[$unita]->id,
        'nome' => ucfirst($chi), 'unita' => 'Int. ' . $unita, 'a' => $a, 'personali' => 0, 'b' => ['quote' => $a, 'totale' => $a], 'conguaglio' => 0, 'posizione' => 0, 'saldo' => 0, 'non_disponibile' => null];
    RendicontoVersione::create(['condominio_id' => $s->c->id, 'esercizio_id' => $e25->id, 'numero' => 1, 'stato' => RendicontoVersione::APPROVATA, 'forma' => RendicontoVersione::FORMA,
        'cifre' => ['forma' => RendicontoVersione::FORMA, 'conguaglio' => [
            'gestioni' => [['gestione_id' => $ordinaria, 'nome' => 'Ordinaria', 'tipo' => 'ordinaria']],
            'righe' => [$riga('galli', '3', 137400), $riga('rossi', '1', 205000)],
        ]], 'calcolato_il' => '2026-03-01 10:00:00', 'data_delibera' => '2026-03-10', 'riparto_approvato' => true, 'pdf' => ['parti' => [], 'documenti' => []]]);
    DB::table('esercizi')->where('id', $s->e->id)->update(['stato' => Esercizio::TERMINATO]);
    $e27 = Esercizio::factory()->create(['condominio_id' => $s->c->id, 'nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'stato' => 'aperto']);
    DB::table('esercizio_gestione')->insertOrIgnore(['esercizio_id' => $e27->id, 'gestione_id' => $ordinaria, 'attiva' => true, 'created_at' => now(), 'updated_at' => now()]);
    $test->travelTo('2027-03-20 10:00:00');

    return [$s, $e25];
}

/** L'anteprima, e il modulo come la pagina lo manda dopo: l'impronta dell'ordinaria, il cancello, il giorno mostrato. */
function ldvAnteprimaEModulo($test, Beta51Scenario $s): array
{
    $dati = $s->modulo('vendita', '3', 'galli', 'neri', '2025-06-15');
    $anteprima = $test->actingAs($s->admin)->postJson(route('admin.gestionale.immobili.passaggi.anteprima', [$s->c, $s->unita['3']]), $dati)->assertOk()->json();
    if ($anteprima['cancello']['richiesto'] ?? false) {
        $dati += ['ho_letto' => true, 'nota_cancello' => 'Letto: la vendita registrata nella prova'];
    }
    if (($anteprima['ordinaria']['impronta'] ?? null) !== null) {
        $dati += ['ordinaria_impronta' => $anteprima['ordinaria']['impronta']];
    }

    return [$anteprima, $dati + ['decorrenza_vista' => $anteprima['riferimento']['entrante_dal']]];
}

function ldvPassaggi(Beta51Scenario $s): int
{
    return Subentro::where('immobile_id', $s->unita['3']->id)->count();
}

it('R2: la pagina mostra «vale dal 01/01/2026», nel frattempo il 2026 viene approvato: il clic non scrive e la frase dice il giorno nuovo', function () {
    [$s] = ldvScenario($this);
    [$anteprima, $dati] = ldvAnteprimaEModulo($this, $s);
    expect($anteprima['riferimento']['entrante_dal'])->toBe('2026-01-01');
    DB::table('esercizi')->where('id', $s->e->id)->update(['stato' => Esercizio::APPROVATO]);

    $r = $this->actingAs($s->admin)->postJson(route('admin.gestionale.immobili.passaggi.store', [$s->c, $s->unita['3']]), $dati)->assertStatus(422);

    expect($r->json('errors.decorrenza_vista.0'))->toBe('Nel frattempo è cambiato lo stato di un esercizio: nei conti il passaggio ora vale dal 01/01/2027, non dal '
        . '01/01/2026 che il pannello mostrava. Il pannello è stato ricalcolato: ricontrollalo e conferma di nuovo.')
        ->and(ldvPassaggi($s))->toBe(0);
});

it('R2: il 2025 torna non approvato dopo l\'anteprima: il passaggio varrebbe dal giorno dell\'atto, e il clic non scrive', function () {
    [$s, $e25] = ldvScenario($this);
    [, $dati] = ldvAnteprimaEModulo($this, $s);
    DB::table('esercizi')->where('id', $e25->id)->update(['stato' => Esercizio::TERMINATO]);

    $r = $this->actingAs($s->admin)->postJson(route('admin.gestionale.immobili.passaggi.store', [$s->c, $s->unita['3']]), $dati)->assertStatus(422);

    expect($r->json('errors.decorrenza_vista.0'))->toContain('ora vale dal 15/06/2025, non dal 01/01/2026')
        ->and(ldvPassaggi($s))->toBe(0);
});

it('R2: con niente cambiato il passaggio si registra dal giorno mostrato', function () {
    [$s] = ldvScenario($this);
    [, $dati] = ldvAnteprimaEModulo($this, $s);

    $this->actingAs($s->admin)->postJson(route('admin.gestionale.immobili.passaggi.store', [$s->c, $s->unita['3']]), $dati)->assertSessionHasNoErrors();

    $p = Subentro::where('immobile_id', $s->unita['3']->id)->whereNull('subentro_padre_id')->latest('id')->first();
    expect($p?->decorrenza?->toDateString())->toBe('2026-01-01');
});

it('R2, scettico: due venditori insieme, il 2025 terminato al pannello e approvato prima del clic: l\'impronta del gruppo cambia e niente si scrive', function () {
    $this->travelTo('2026-03-15 10:00:00');
    $s = Beta51Scenario::nuovo($this)->tabella('Proprietà', ['1' => 600, '3' => 400])->titolare('1', 'rossi')->titolare('3', 'galli', 'proprietario', 50)
        ->titolare('3', 'bianchi', 'proprietario', 50)->gestione('Ordinaria');
    $s->persona('neri');
    $e25 = Esercizio::factory()->create(['condominio_id' => $s->c->id, 'nome' => 'Esercizio 2025', 'data_inizio' => '2025-01-01', 'data_fine' => '2025-12-31', 'stato' => Esercizio::TERMINATO]);
    $righe = DB::table('anagrafica_immobile')->where('immobile_id', $s->unita['3']->id)->whereIn('anagrafica_id', [$s->persona('galli')->id, $s->persona('bianchi')->id])
        ->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    $modulo = ['tipo' => 'vendita', 'righe_uscenti' => $righe, 'riga_uscente_id' => null, 'anagrafica_entrante_id' => $s->persona('neri')->id, 'decorrenza' => '2025-06-15',
        'quota' => 100, 'tipologia' => 'proprietario', 'copia_autentica' => false, 'estremi_titolo' => 'atto della prova', 'pertinenze' => [], 'giorni_dell_anno_chiuso' => null];
    $pannello = $this->actingAs($s->admin)->postJson(route('admin.gestionale.immobili.passaggi.anteprima', [$s->c, $s->unita['3']]), $modulo)->assertOk()->json();
    expect($pannello['riferimento']['entrante_dal'])->toBe('2025-06-15');
    $modulo += ['impronta_del_gruppo' => $pannello['impronta']];
    if ($pannello['cancello']['richiesto'] ?? false) {
        $modulo += ['ho_letto' => true, 'nota_cancello' => 'Letto: la vendita delle due registrata nella prova'];
    }

    DB::table('esercizi')->where('id', $e25->id)->update(['stato' => Esercizio::APPROVATO]);
    $r = $this->actingAs($s->admin)->postJson(route('admin.gestionale.immobili.passaggi.store', [$s->c, $s->unita['3']]), $modulo)->assertStatus(422);

    expect($r->json('errors.passaggio.0'))->toStartWith('Mentre registravi è cambiato qualcosa')
        ->and(Subentro::where('immobile_id', $s->unita['3']->id)->count())->toBe(0);
});
