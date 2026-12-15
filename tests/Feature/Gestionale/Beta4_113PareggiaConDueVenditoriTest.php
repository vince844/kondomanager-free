<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.4, Coda 1099: «Pareggia i giorni» scelta con un venditore, poi un secondo venditore spuntato. Il riquadro della scelta c'è solo con un
 * venditore, ma il modulo manda sempre `giorni_dell_anno_chiuso`: la prova guarda che cosa ne fa il server quando escono due persone insieme.
 *
 * Il caso: Galli e Bianchi, al 50 % l'una, vendono l'Interno 3 a Neri con l'atto del 15/06/2025; il 2025 è approvato, il 2026 in corso, oggi il
 * 15/03/2026. Le spese approvate del 2025 dell'ordinaria sono € 687,00 per ognuna. Cifre in centesimi; segno positivo = debito.
 */

use App\Models\Esercizio;
use App\Models\Gestionale\RendicontoVersione;
use App\Models\Gestionale\Subentro;
use App\Models\Saldo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Beta51PianoRateScenario.php';

uses(RefreshDatabase::class);

/** Galli e Bianchi sull'Interno 3 al 50 %, Rossi sull'Interno 1; il 2025 approvato con il suo rendiconto, il 2026 in corso; oggi il 15/03/2026. */
function pdvScenario($test): Beta51Scenario
{
    $test->travelTo('2026-03-15 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['1' => 600, '3' => 400])->titolare('1', 'rossi')->titolare('3', 'galli', 'proprietario', 50)
        ->titolare('3', 'bianchi', 'proprietario', 50)->gestione('Ordinaria');
    $s->persona('neri');
    $e25 = Esercizio::factory()->create(['condominio_id' => $s->c->id, 'nome' => 'Esercizio 2025', 'data_inizio' => '2025-01-01', 'data_fine' => '2025-12-31', 'stato' => 'approvato']);
    $ordinaria = (int) $s->gestioni['Ordinaria']['g']->id;
    $riga = fn (string $chi, string $unita, int $a) => ['gestione_id' => $ordinaria, 'anagrafica_id' => $s->persona($chi)->id, 'immobile_id' => $s->unita[$unita]->id,
        'nome' => ucfirst($chi), 'unita' => 'Int. ' . $unita, 'a' => $a, 'personali' => 0, 'b' => ['quote' => $a, 'totale' => $a], 'conguaglio' => 0, 'posizione' => 0, 'saldo' => 0, 'non_disponibile' => null];
    RendicontoVersione::create(['condominio_id' => $s->c->id, 'esercizio_id' => $e25->id, 'numero' => 1, 'stato' => RendicontoVersione::APPROVATA, 'forma' => RendicontoVersione::FORMA,
        'cifre' => ['forma' => RendicontoVersione::FORMA, 'conguaglio' => [
            'gestioni' => [['gestione_id' => $ordinaria, 'nome' => 'Ordinaria', 'tipo' => 'ordinaria']],
            'righe' => [$riga('galli', '3', 68700), $riga('bianchi', '3', 68700), $riga('rossi', '1', 205000)],
        ]], 'calcolato_il' => '2026-03-01 10:00:00', 'data_delibera' => '2026-03-10', 'riparto_approvato' => true, 'pdf' => ['parti' => [], 'documenti' => []]]);

    return $s;
}

/** Il modulo della vendita delle due, come lo manda la pagina con i due venditori spuntati, con o senza la scelta rimasta da prima. */
function pdvModulo(Beta51Scenario $s, ?string $giorni): array
{
    $righe = DB::table('anagrafica_immobile')->where('immobile_id', $s->unita['3']->id)->whereIn('anagrafica_id', [$s->persona('galli')->id, $s->persona('bianchi')->id])
        ->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();

    return ['tipo' => 'vendita', 'righe_uscenti' => $righe, 'riga_uscente_id' => null, 'anagrafica_entrante_id' => $s->persona('neri')->id, 'decorrenza' => '2025-06-15',
        'quota' => 100, 'tipologia' => 'proprietario', 'copia_autentica' => false, 'estremi_titolo' => 'atto della prova', 'pertinenze' => [],
        'giorni_dell_anno_chiuso' => $giorni];
}

/** Registra l'insieme dalla rotta, come la pagina: il pannello, poi la registrazione con la sua impronta. @return list<Subentro> */
function pdvRegistra($test, Beta51Scenario $s, ?string $giorni): array
{
    $modulo = pdvModulo($s, $giorni);
    $pannello = $test->actingAs($s->admin)->postJson(route('admin.gestionale.immobili.passaggi.anteprima', [$s->c, $s->unita['3']]), $modulo)->assertOk()->json();
    $modulo += ['impronta_del_gruppo' => $pannello['impronta']];
    if ($pannello['cancello']['richiesto'] ?? false) {
        $modulo += ['ho_letto' => true, 'nota_cancello' => 'Letto: la vendita delle due registrata nella prova'];
    }
    $r = $test->actingAs($s->admin)->postJson(route('admin.gestionale.immobili.passaggi.store', [$s->c, $s->unita['3']]), $modulo);
    expect($r->status())->toBeLessThan(400, mb_substr((string) $r->getContent(), 0, 1500));
    $insieme = (int) Subentro::where('immobile_id', $s->unita['3']->id)->whereNull('subentro_padre_id')->max('insieme_id');

    return Subentro::where('insieme_id', $insieme)->whereNull('subentro_padre_id')->orderBy('id')->get()->all();
}

it('1099 — il pannello dei due venditori porta per ognuno «Restano a chi vende», anche se il modulo manda «pareggia»', function () {
    $s = pdvScenario($this);

    $pannello = $this->actingAs($s->admin)->postJson(route('admin.gestionale.immobili.passaggi.anteprima', [$s->c, $s->unita['3']]), pdvModulo($s, 'pareggia'))->assertOk()->json();

    // Il pannello del gruppo ha una parte per venditore: nessuna porta la scelta «pareggia». Le coppie restano nel pannello come calcolo di ciò
    // che «Pareggia» scriverebbe: la registrazione le scrive solo con quella scelta (prova sotto).
    expect($pannello['parti'] ?? [])->toHaveCount(2);
    foreach ($pannello['parti'] as $parte) {
        expect(data_get($parte, 'anteprima.rate.giorni_dell_anno_chiuso.scelta'))->toBe('restano');
    }
});

it('1099 — con due venditori la scelta «pareggia» rimasta nel modulo non scrive coppie nei saldi: si registra come «Restano a chi vende»', function () {
    $s = pdvScenario($this);

    $passaggi = pdvRegistra($this, $s, 'pareggia');

    expect($passaggi)->toHaveCount(2)
        ->and(Saldo::whereIn('subentro_id', collect($passaggi)->pluck('id'))->count())->toBe(0)
        ->and(Saldo::where('condominio_id', $s->c->id)->where('anagrafica_id', $s->persona('neri')->id)->count())->toBe(0);
    foreach ($passaggi as $p) {
        expect(data_get($p->registro, 'giorni_dell_anno_chiuso.scelta'))->toBe('restano');
    }
});
