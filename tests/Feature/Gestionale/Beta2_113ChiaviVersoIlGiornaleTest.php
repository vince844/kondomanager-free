<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2, tappa 2, punto B6 (scettico del progetto, M6 e K84): le chiavi esterne che cancellano o mettono a null righe del giornale e dei saldi.
 *
 * La prova legge lo schema e lo confronta con l'elenco di `tests/Support/Gestionale/chiavi_verso_il_giornale.php`, che per ogni chiave nomina la guardia
 * del genitore: una chiave nuova senza guardia la fa fallire. Poi le due guardie che mancavano: la voce con righe nel giornale di un esercizio bloccato
 * (stornate o annullate, che il controllo dei movimenti non conta) e il fornitore con un debito iniziale in un esercizio bloccato non si eliminano.
 */

use App\Models\Fornitore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Beta51PianoRateScenario.php';
require_once __DIR__.'/ConguaglioMisuraScenario.php';

uses(RefreshDatabase::class);

/**
 * Le chiavi dello schema verso le tabelle che cancellano o mettono a null: `tabella.colonna` => [genitore, regola]. Con il giornale e i saldi, la
 * fotografia del preventivo: è il preventivo fermato di un esercizio, e una cascata lo cambierebbe senza guardia (scettico della tappa 2, B2).
 */
function b2cgChiaviDelloSchema(): array
{
    $chiavi = [];
    foreach (['scritture_contabili', 'righe_scritture', 'saldi', 'fotografie_del_preventivo', 'fotografie_dei_millesimi', 'fotografie_dei_valori', 'fotografie_delle_divisioni'] as $tabella) {
        foreach (DB::select("PRAGMA foreign_key_list({$tabella})") as $fk) {
            if (in_array(strtoupper((string) $fk->on_delete), ['CASCADE', 'SET NULL'], true)) {
                $chiavi[$tabella . '.' . $fk->from] = [(string) $fk->table, strtoupper((string) $fk->on_delete)];
            }
        }
    }
    ksort($chiavi);

    return $chiavi;
}

/** Rossi sull'Interno 4, la voce «Pulizie» e il 2026 nello stato dato, con il 2027 in corso. */
function b2cgScenario($test, string $stato2026): array
{
    $test->travelTo('2027-02-10 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['4' => 1000])->titolare('4', 'rossi')->gestione('Ordinaria');
    $s->voce('Ordinaria', 'Pulizie', 120000, ['Proprietà' => 100]);
    $e2027 = apriIl2027((int) $s->c->id, (int) $s->gestioni['Ordinaria']['g']->id, (int) $s->e->id, $stato2026);

    return [$s, $e2027];
}

it('B6 — ogni chiave che cancella o mette a null righe di scritture, righe e saldi ha la sua guardia nell\'elenco, e l\'elenco è lo schema', function () {
    $elenco = require base_path('tests/Support/Gestionale/chiavi_verso_il_giornale.php');
    $schema = b2cgChiaviDelloSchema();

    expect($schema)->not->toBeEmpty();
    $senzaGuardia = array_diff(array_keys($schema), array_keys($elenco));
    $nonPiuNelloSchema = array_diff(array_keys($elenco), array_keys($schema));
    expect($senzaGuardia)->toBe([], 'Chiavi nuove senza guardia: ' . implode(', ', $senzaGuardia))
        ->and($nonPiuNelloSchema)->toBe([], 'Chiavi nell\'elenco che lo schema non ha più: ' . implode(', ', $nonPiuNelloSchema));
    foreach ($schema as $chiave => [$genitore, $regola]) {
        expect([$elenco[$chiave][0], $elenco[$chiave][1]])->toBe([$genitore, $regola], $chiave)
            ->and(trim((string) ($elenco[$chiave][2] ?? '')))->not->toBe('', $chiave);
    }
});

it('B6 — la voce «Pulizie» con righe annullate nel giornale del 2026 bloccato (o approvato) non si elimina, e la frase dice l\'esercizio', function (string $stato) {
    [$s, $e2027] = b2cgScenario($this, $stato);
    $voce = $s->voci['Pulizie']['conto'];
    $adesso = now()->format('Y-m-d H:i:s');
    $costi = DB::table('conti_contabili')->insertGetId(['condominio_id' => $s->c->id, 'codice' => 'B2CG-C', 'nome' => 'Costi', 'tipo' => 'costo', 'categoria' => 'costi',
        'created_at' => $adesso, 'updated_at' => $adesso]);
    $debiti = DB::table('conti_contabili')->insertGetId(['condominio_id' => $s->c->id, 'codice' => 'B2CG-D', 'nome' => 'Debiti', 'tipo' => 'passivo', 'categoria' => 'debiti',
        'created_at' => $adesso, 'updated_at' => $adesso]);
    cgmSpesa($s->c, $s->e, (int) $s->gestioni['Ordinaria']['g']->id, (int) $voce->id, 30000, '2026-06-10', $costi, $debiti, null, $adesso);
    // Annullata: il controllo dei movimenti della voce non la conta, la riga però è nel giornale del 2026.
    DB::table('scritture_contabili')->where('esercizio_id', $s->e->id)->update(['stato' => 'annullata']);

    $this->actingAs($s->admin)->from('/piano-dei-conti')
        ->delete(route('admin.gestionale.esercizi.piani-conti.conti.destroy', [$s->c, $e2027, $s->gestioni['Ordinaria']['pc'], $voce]));

    expect(session('message')['message'] ?? null)->toBe('La voce «Pulizie» ha righe nel giornale dell\'esercizio «Esercizio 2026», ' . $stato
        . ', che non cambia più: eliminata, quelle righe resterebbero senza la voce. Lasciala nel piano dei conti.')
        ->and(DB::table('conti')->where('id', $voce->id)->exists())->toBeTrue()
        ->and(DB::table('righe_scritture')->where('voce_spesa_id', $voce->id)->count())->toBe(1);
})->with(['bloccato', 'approvato']);

it('B6 — il fornitore con un debito iniziale nel 2026 bloccato non si elimina; quello senza si elimina come prima', function () {
    [$s] = b2cgScenario($this, 'bloccato');
    \Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'Elimina anagrafiche', 'guard_name' => 'web']);
    $s->admin->givePermissionTo('Elimina anagrafiche');
    $nuovo = fn (string $nome) => Fornitore::find(DB::table('fornitori')->insertGetId(['ragione_sociale' => $nome, 'soggetto_ritenuta' => false, 'ritenuta_decisa_il' => now(),
        'perc_imponibile_ritenuta' => 100, 'perc_ritenuta' => 4, 'giorni_scadenza' => 30, 'modalita_pagamento_default' => 'bonifico', 'created_at' => now(), 'updated_at' => now()]));
    $conDebito = $nuovo('Pulizie Srl');
    $saldo = DB::table('saldi')->insertGetId(['condominio_id' => $s->c->id, 'esercizio_id' => $s->e->id, 'fornitore_id' => $conDebito->id, 'saldo_iniziale' => -45000,
        'created_at' => now(), 'updated_at' => now()]);

    $this->actingAs($s->admin)->from('/fornitori')->delete(route('admin.fornitori.destroy', $conDebito));

    expect(session('message')['message'] ?? null)->toBe('Il fornitore «Pulizie Srl» ha un debito iniziale dell\'esercizio «Esercizio 2026», bloccato, che non cambia più: '
        . 'eliminato, quel debito resterebbe senza fornitore e passerebbe fra i saldi dei condòmini. Lascialo in elenco.')
        ->and(Fornitore::whereKey($conDebito->id)->exists())->toBeTrue()
        ->and((int) DB::table('saldi')->where('id', $saldo)->value('fornitore_id'))->toBe((int) $conDebito->id);

    $libero = $nuovo('Giardini Srl');
    $this->actingAs($s->admin)->from('/fornitori')->delete(route('admin.fornitori.destroy', $libero));
    expect(session('message')['type'] ?? null)->toBe('success')->and(Fornitore::whereKey($libero->id)->exists())->toBeFalse();
});

/*
 * Decisione 1139: le guardie che mancavano. L'unità con righe del giornale o saldi in un esercizio approvato o bloccato non si elimina (la cascata
 * toglierebbe l'unità alle righe e cancellerebbe i saldi di un anno che non cambia più); l'esercizio che è l'origine dichiarata dei saldi di un altro
 * esercizio non si elimina.
 */

/** Una scrittura registrata nell'esercizio, con una riga sull'unità (la quota emessa di Rossi). */
function b2cgRigaSullUnita(Beta51Scenario $s, \App\Models\Esercizio $esercizio, int $immobileId, string $giorno): int
{
    $adesso = now()->format('Y-m-d H:i:s');
    $crediti = DB::table('conti_contabili')->insertGetId(['condominio_id' => $s->c->id, 'codice' => 'B2CG-R' . $immobileId . '-' . $esercizio->id, 'nome' => 'Crediti',
        'tipo' => 'attivo', 'categoria' => 'crediti', 'created_at' => $adesso, 'updated_at' => $adesso]);
    $sc = DB::table('scritture_contabili')->insertGetId(['condominio_id' => $s->c->id, 'gestione_id' => $s->gestioni['Ordinaria']['g']->id, 'esercizio_id' => $esercizio->id,
        'data_registrazione' => $giorno, 'data_competenza' => $giorno, 'numero_protocollo' => 'B2CG-' . $immobileId . '-' . $esercizio->id, 'causale' => 'emissione rata',
        'tipo_movimento' => 'emissione_rata', 'stato' => 'registrata', 'created_at' => $adesso, 'updated_at' => $adesso]);
    DB::table('righe_scritture')->insert(['scrittura_id' => $sc, 'conto_contabile_id' => $crediti, 'immobile_id' => $immobileId, 'anagrafica_id' => $s->persona('rossi')->id,
        'tipo_riga' => 'dare', 'importo' => 30000, 'created_at' => $adesso, 'updated_at' => $adesso]);

    return $sc;
}

/** «Elimina» dell'unità dall'elenco delle unità: la rotta chiede «Modifica condomini». */
function b2cgEliminaLUnita($test, Beta51Scenario $s, \App\Models\Immobile $unita)
{
    \Spatie\Permission\Models\Permission::firstOrCreate(['name' => \App\Enums\Permission::EDIT_CONDOMINI->value, 'guard_name' => 'web']);
    $s->admin->givePermissionTo(\App\Enums\Permission::EDIT_CONDOMINI->value);

    return $test->actingAs($s->admin)->from('/unita')->delete(route('admin.gestionale.immobili.destroy', [$s->c, $unita]));
}

it('1139 — l\'Interno 4 con una riga del giornale nel 2026 bloccato (o approvato) non si elimina, con la frase; la riga resta sull\'unità', function (string $stato) {
    [$s, $e2027] = b2cgScenario($this, $stato);
    $unita = $s->unita['4'];
    b2cgRigaSullUnita($s, $s->e->fresh(), (int) $unita->id, '2026-03-05');

    b2cgEliminaLUnita($this, $s, $unita);

    expect(session('message')['message'] ?? null)->toBe('L\'unità «Interno 4» ha registrazioni nell\'esercizio «Esercizio 2026», ' . $stato . ', che non cambia più: '
        . 'eliminata, quelle righe resterebbero senza l\'unità. Lasciala in elenco.')
        ->and(DB::table('immobili')->where('id', $unita->id)->exists())->toBeTrue()
        ->and(DB::table('righe_scritture')->where('immobile_id', $unita->id)->count())->toBe(1);
})->with(['bloccato', 'approvato']);

it('1139 — l\'Interno 4 con il solo saldo iniziale nel 2026 bloccato non si elimina: la cascata cancellerebbe il saldo', function () {
    [$s, $e2027] = b2cgScenario($this, 'bloccato');
    $unita = $s->unita['4'];
    DB::table('saldi')->insert(['condominio_id' => $s->c->id, 'esercizio_id' => $s->e->id, 'immobile_id' => $unita->id, 'anagrafica_id' => $s->persona('rossi')->id,
        'saldo_iniziale' => 45000, 'created_at' => now(), 'updated_at' => now()]);

    b2cgEliminaLUnita($this, $s, $unita);

    expect(session('message')['message'] ?? null)->toBe('L\'unità «Interno 4» ha registrazioni nell\'esercizio «Esercizio 2026», bloccato, che non cambia più: '
        . 'eliminata, quelle righe resterebbero senza l\'unità. Lasciala in elenco.')
        ->and(DB::table('saldi')->where('immobile_id', $unita->id)->count())->toBe(1);
});

it('1139 — con il 2026 terminato, o con le righe solo nel 2027 in corso, l\'unità si elimina come prima', function (string $stato, string $dove) {
    [$s, $e2027] = b2cgScenario($this, $stato);
    $unita = $s->unita['4'];
    b2cgRigaSullUnita($s, $dove === '2026' ? $s->e->fresh() : $e2027, (int) $unita->id, $dove === '2026' ? '2026-03-05' : '2027-01-05');

    b2cgEliminaLUnita($this, $s, $unita);

    expect(session('message')['type'] ?? null)->toBe('success')
        ->and(DB::table('immobili')->where('id', $unita->id)->exists())->toBeFalse();
})->with([['terminato', '2026'], ['bloccato', '2027']]);

it('1139 — l\'Esercizio 2025, origine dichiarata del saldo di Rossi nel 2026, non si elimina: la frase lo dice fra i dati che lo trattengono', function () {
    $this->travelTo('2026-02-10 10:00:00');
    $s = Beta51Scenario::nuovo($this)->tabella('Proprietà', ['4' => 1000])->titolare('4', 'rossi')->gestione('Ordinaria');
    $e2025 = \App\Models\Esercizio::factory()->create(['condominio_id' => $s->c->id, 'nome' => 'Esercizio 2025', 'data_inizio' => '2025-01-01', 'data_fine' => '2025-12-31',
        'stato' => 'approvato']);
    legaAEsercizio($e2025, (int) $s->gestioni['Ordinaria']['g']->id);
    $saldo = DB::table('saldi')->insertGetId(['condominio_id' => $s->c->id, 'esercizio_id' => $s->e->id, 'esercizio_origine_id' => $e2025->id, 'immobile_id' => $s->unita['4']->id,
        'anagrafica_id' => $s->persona('rossi')->id, 'saldo_iniziale' => 45000, 'created_at' => now(), 'updated_at' => now()]);

    $this->actingAs($s->admin)->from('/esercizi')->delete(route('admin.gestionale.esercizi.destroy', [$s->c, $e2025]))->assertRedirect();

    expect(session('message')['message'] ?? '')->toContain('1 saldo di un altro esercizio («Esercizio 2026») che viene da questo esercizio')
        ->and(\App\Models\Esercizio::whereKey($e2025->id)->exists())->toBeTrue()
        ->and((int) DB::table('saldi')->where('id', $saldo)->value('esercizio_origine_id'))->toBe((int) $e2025->id);

    // Senza l'origine dichiarata l'esercizio vuoto si elimina come prima.
    DB::table('saldi')->where('id', $saldo)->update(['esercizio_origine_id' => null]);
    $this->actingAs($s->admin)->from('/esercizi')->delete(route('admin.gestionale.esercizi.destroy', [$s->c, $e2025]))->assertRedirect();
    expect(session('message')['type'] ?? null)->toBe('success')->and(\App\Models\Esercizio::whereKey($e2025->id)->exists())->toBeFalse();
});

/*
 * Lo scettico della tappa 2, B2: `fotografie_del_preventivo.conto_id` cancella con la voce. Una voce mai spesa, con un importo nel preventivo fermato di
 * un esercizio approvato o bloccato, eliminata dal 2027 porterebbe via la sua riga della fotografia, e quel preventivo perderebbe il suo importo (I27).
 */

/** Il 2026 nello stato dato, il 2027 in corso e la fotografia del 2026 con Pulizie € 1.200,00 e Giardino € 400,00, mai spesa. */
function b2cgdGiardino($test, string $stato2026): array
{
    [$s, $e2027] = b2cgScenario($test, $stato2026);
    $s->voce('Ordinaria', 'Giardino', 40000, ['Proprietà' => 100]);
    $test->travel(1)->seconds(); // il clic dell'apertura viene dopo la nascita dell'anno
    expect(\App\Services\Gestionale\ImportoDellaVoce::fotografa($s->e->fresh(), $e2027))->toBe(2);

    return [$s, $e2027, $s->voci['Giardino']['conto']];
}

function b2cgdElimina($test, Beta51Scenario $s, \App\Models\Esercizio $esercizio, \App\Models\Gestionale\Conto $voce)
{
    return $test->actingAs($s->admin)->from('/piano-dei-conti')
        ->delete(route('admin.gestionale.esercizi.piani-conti.conti.destroy', [$s->c, $esercizio, $s->gestioni['Ordinaria']['pc'], $voce]));
}

it('B2 — Giardino, € 400,00 nel preventivo fermato del 2026 bloccato (o approvato), non si elimina dal 2027; la fotografia resta', function (string $stato) {
    [$s, $e2027, $giardino] = b2cgdGiardino($this, $stato);

    b2cgdElimina($this, $s, $e2027, $giardino);

    expect(session('message')['message'] ?? null)->toBe('La voce «Giardino» ha il preventivo dell\'esercizio «Esercizio 2026», ' . $stato
        . ', che non cambia più: eliminata, quel preventivo perderebbe € 400,00. Lasciala nel piano dei conti.')
        ->and(DB::table('conti')->where('id', $giardino->id)->exists())->toBeTrue()
        ->and(\App\Services\Gestionale\ImportoDellaVoce::fotografia($s->e, [(int) $giardino->id]))->toBe([(int) $giardino->id => 40000]);
})->with(['bloccato', 'approvato']);

it('B2 — con il 2026 terminato la voce si trattiene con la frase della 1138 (tappa 3, I31); con € 0,00 nella fotografia del 2026 bloccato si elimina come prima', function () {
    [$s, $e2027, $giardino] = b2cgdGiardino($this, 'terminato');
    b2cgdElimina($this, $s, $e2027, $giardino);
    expect(session('message')['message'] ?? null)->toBe('La voce «Giardino» ha il preventivo dell\'esercizio «Esercizio 2026», terminato, fermato all\'apertura del '
        . '2027: eliminata, quel preventivo perderebbe € 400,00. Lasciala nel piano dei conti.')
        ->and(DB::table('conti')->where('id', $giardino->id)->exists())->toBeTrue();

    [$s, $e2027, $giardino] = b2cgdGiardino($this, 'bloccato');
    DB::table('fotografie_del_preventivo')->where('conto_id', $giardino->id)->update(['importo' => 0]);
    b2cgdElimina($this, $s, $e2027, $giardino);
    expect(session('message')['type'] ?? null)->toBe('success')->and(DB::table('conti')->where('id', $giardino->id)->exists())->toBeFalse();
});
