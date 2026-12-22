<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestione;
use App\Models\Gestionale\Conto;
use App\Models\Gestionale\PianoConto;
use App\Services\Gestionale\Esercizi\FattureAttese;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/GestionaleTestHelpers.php';

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Le fatture attese per voce (decisione 1312, Coda 960). Il caso: Via Roma, la stessa ordinaria nel 2025 e nel 2026, le voci Luce, Utenze e Pulizia.
 */

/** @return array{c:Condominio, e25:Esercizio, e26:Esercizio, g:Gestione, voci:array<string,Conto>} */
function fatCaso(): array
{
    $c = Condominio::factory()->create();
    $e25 = Esercizio::factory()->create(['condominio_id' => $c->id, 'nome' => 'Esercizio 2025', 'data_inizio' => '2025-01-01', 'data_fine' => '2025-12-31', 'stato' => 'bloccato']);
    $e26 = Esercizio::factory()->create(['condominio_id' => $c->id, 'nome' => 'Esercizio 2026', 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31', 'stato' => 'terminato']);
    $g = Gestione::factory()->create(['condominio_id' => $c->id, 'nome' => 'Ordinaria', 'tipo' => 'ordinaria', 'data_inizio' => '2025-01-01', 'data_fine' => '2026-12-31']);
    legaAEsercizio($e25, $g->id);
    legaAEsercizio($e26, $g->id);
    $pc = PianoConto::create(['condominio_id' => $c->id, 'gestione_id' => $g->id, 'nome' => 'PC']);
    $voci = [];
    foreach (['Luce', 'Utenze', 'Pulizia'] as $nome) {
        $voci[$nome] = Conto::create(['piano_conto_id' => $pc->id, 'nome' => $nome, 'tipo' => 'spesa', 'natura_spesa' => 'ordinaria', 'importo' => 100000]);
    }

    return compact('c', 'e25', 'e26', 'g', 'voci');
}

function fatFornitore(string $nome): int
{
    return DB::table('fornitori')->where('ragione_sociale', $nome)->value('id')
        ?? DB::table('fornitori')->insertGetId(['ragione_sociale' => $nome, 'soggetto_ritenuta' => false, 'ritenuta_decisa_il' => now(), 'perc_imponibile_ritenuta' => 100,
            'perc_ritenuta' => 4, 'giorni_scadenza' => 30, 'modalita_pagamento_default' => 'bonifico', 'created_at' => now(), 'updated_at' => now()]);
}

/**
 * Una fattura dell'esercizio con le righe date (una voce per riga).
 *
 * @param list<string> $righe i nomi delle voci, una per riga
 */
function fatFattura(array $s, Esercizio $e, string $fornitore, array $righe, array $extra = []): int
{
    static $n = 0;
    $n++;
    $f = DB::table('fatture_passive')->insertGetId(array_merge(['condominio_id' => $s['c']->id, 'esercizio_id' => $e->id, 'fornitore_id' => fatFornitore($fornitore), 'tipo_documento' => 'fattura',
        'numero_documento' => 'FA-' . $n, 'data_documento' => $e->data_inizio->format('Y-m-d'), 'data_scadenza' => $e->data_inizio->format('Y-m-d'), 'importo_imponibile' => 1000 * count($righe),
        'importo_iva' => 0, 'totale_documento' => 1000 * count($righe), 'netto_a_pagare' => 1000 * count($righe), 'stato_approvazione' => 'approvata', 'created_at' => now(), 'updated_at' => now()], $extra));
    foreach ($righe as $voce) {
        DB::table('righe_fattura')->insert(['fattura_passiva_id' => $f, 'conto_id' => $s['voci'][$voce]->id, 'descrizione' => $voce, 'importo_imponibile' => 1000, 'aliquota_iva' => 0,
            'importo_iva' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }

    return $f;
}

function fatMolte(array $s, Esercizio $e, string $fornitore, string $voce, int $quante): void
{
    for ($i = 0; $i < $quante; $i++) {
        fatFattura($s, $e, $fornitore, [$voce]);
    }
}

/** La riga della voce, o null. */
function fatRiga(array $letto, string $voce): ?array
{
    return collect($letto['righe'])->firstWhere('voce', $voce);
}

it('il caso della decisione: la luce passa da Enel a Iren, 12 fatture e 11 — la riga dice solo i due numeri, con i fornitori dei due anni', function () {
    $s = fatCaso();
    fatMolte($s, $s['e25'], 'Enel', 'Luce', 12);
    fatMolte($s, $s['e26'], 'Enel', 'Luce', 6);
    fatMolte($s, $s['e26'], 'Iren', 'Luce', 5);

    $letto = FattureAttese::per($s['e26']);
    $riga = fatRiga($letto, 'Luce');

    expect($letto['confronto_non_fatto'])->toBeNull()->and($letto['anno'])->toBe('2026')->and($letto['anno_prima'])->toBe('2025')
        ->and($riga['frase'])->toBe('Luce: 12 fatture nel 2025, 11 nel 2026')
        ->and([$riga['prima'], $riga['adesso'], (int) $riga['voce_id']])->toBe([12, 11, (int) $s['voci']['Luce']->id])
        ->and($riga['fornitori'])->toBe([['nome' => 'Enel', 'prima' => 12, 'adesso' => 6], ['nome' => 'Iren', 'prima' => 0, 'adesso' => 5]])
        ->and($riga['href'])->toContain('/fatture')->toContain('data_da=2026-01-01')
        ->and($riga['frase'])->not->toContain('manca');
});

it('due esercizi che stanno in due anni: «nell\'«Esercizio 2024/2025»», e nel cassetto «2024/2025» accanto ai mesi (Coda 1243)', function () {
    $s = fatCaso();
    foreach (['e25' => ['Esercizio 2024/2025', '2024-10-01', '2025-09-30'], 'e26' => ['Esercizio 2025/2026', '2025-10-01', '2026-09-30']] as $chiave => [$nome, $dal, $al]) {
        DB::table('esercizi')->where('id', $s[$chiave]->id)->update(['nome' => $nome, 'data_inizio' => $dal, 'data_fine' => $al]);
        $s[$chiave] = $s[$chiave]->fresh();
    }
    fatMolte($s, $s['e25'], 'Enel', 'Luce', 12);
    fatMolte($s, $s['e26'], 'Enel', 'Luce', 6);
    $cassetto = \App\Services\Gestionale\Esercizi\CassettiDellApprovazione::per('fatture_voce:' . $s['voci']['Luce']->id, $s['c'], $s['e26'], []);

    expect(fatRiga(FattureAttese::per($s['e26']), 'Luce')['frase'])->toBe('Luce: 12 fatture nell\'«Esercizio 2024/2025», 6 nell\'«Esercizio 2025/2026»')
        ->and($cassetto['titolo'])->toBe('Luce: le fatture dell\'«Esercizio 2024/2025» e dell\'«Esercizio 2025/2026»')
        ->and(array_column($cassetto['anni'], 'anno'))->toBe(['2024/2025', '2025/2026']);
});

it('il totale è uguale ma un fornitore scende senza che ce ne sia uno nuovo: la riga esce; con un fornitore nuovo no', function () {
    $s = fatCaso();
    fatMolte($s, $s['e25'], 'Acqua Spa', 'Utenze', 4);
    fatMolte($s, $s['e25'], 'Gas Nord', 'Utenze', 12);
    fatMolte($s, $s['e26'], 'Acqua Spa', 'Utenze', 5);
    fatMolte($s, $s['e26'], 'Gas Nord', 'Utenze', 11);
    // La pulizia: 3 e 3, ma Alfa è sostituita da Beta, un fornitore nuovo: è un cambio di fornitore.
    fatMolte($s, $s['e25'], 'Alfa', 'Pulizia', 3);
    fatMolte($s, $s['e26'], 'Beta', 'Pulizia', 3);

    $letto = FattureAttese::per($s['e26']);

    expect(fatRiga($letto, 'Utenze')['frase'])->toBe('Utenze: 16 fatture nel 2025, 16 nel 2026')
        ->and(fatRiga($letto, 'Utenze')['fornitori'])->toBe([['nome' => 'Gas Nord', 'prima' => 12, 'adesso' => 11], ['nome' => 'Acqua Spa', 'prima' => 4, 'adesso' => 5]])
        ->and(fatRiga($letto, 'Pulizia'))->toBeNull();
});

it('una voce che sale o resta uguale con gli stessi fornitori non ha riga', function () {
    $s = fatCaso();
    fatMolte($s, $s['e25'], 'Enel', 'Luce', 5);
    fatMolte($s, $s['e26'], 'Enel', 'Luce', 5);
    fatMolte($s, $s['e25'], 'Alfa', 'Pulizia', 2);
    fatMolte($s, $s['e26'], 'Alfa', 'Pulizia', 3);

    expect(FattureAttese::per($s['e26'])['righe'])->toBe([]);
});

it('una fattura con più righe sulla stessa voce conta una volta; le note di credito e le stornate non contano; le contestate sì', function () {
    $s = fatCaso();
    fatMolte($s, $s['e25'], 'Enel', 'Luce', 4);
    // Nel 2026: una fattura con tre righe sulla luce (1), una contestata (2), una nota di credito, una stornata per stato e una per il segno nei dati.
    fatFattura($s, $s['e26'], 'Enel', ['Luce', 'Luce', 'Luce']);
    fatFattura($s, $s['e26'], 'Enel', ['Luce'], ['stato_approvazione' => 'contestata']);
    fatFattura($s, $s['e26'], 'Enel', ['Luce'], ['tipo_documento' => 'nota_credito']);
    fatFattura($s, $s['e26'], 'Enel', ['Luce'], ['stato_pagamento' => 'stornata']);
    fatFattura($s, $s['e26'], 'Enel', ['Luce'], ['dati_extra' => json_encode(['is_stornata' => true])]);

    $riga = fatRiga(FattureAttese::per($s['e26']), 'Luce');

    expect([$riga['prima'], $riga['adesso']])->toBe([4, 2])->and($riga['frase'])->toBe('Luce: 4 fatture nel 2025, 2 nel 2026');
});

it('una fattura sola si dice al singolare, e le fatture di un altro esercizio non entrano nei conti', function () {
    $s = fatCaso();
    fatMolte($s, $s['e25'], 'Enel', 'Luce', 1);
    $altro = fatCaso();
    fatMolte($altro, $altro['e25'], 'Enel', 'Luce', 7);

    expect(FattureAttese::per($s['e26'])['righe'][0]['frase'])->toBe('Luce: 1 fattura nel 2025, 0 nel 2026');
});

it('la gestione ordinaria del 2026 è nuova e le voci non sono quelle del 2025: nessuna riga per voce, una frase sola', function () {
    $s = fatCaso();
    fatMolte($s, $s['e25'], 'Enel', 'Luce', 12);
    // Il 2026 ha un'altra ordinaria, con le sue voci; quella del 2025 non continua.
    DB::table('esercizio_gestione')->where('esercizio_id', $s['e26']->id)->delete();
    $nuova = Gestione::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Ordinaria 2026', 'tipo' => 'ordinaria', 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31']);
    legaAEsercizio($s['e26'], $nuova->id);
    $pc = PianoConto::create(['condominio_id' => $s['c']->id, 'gestione_id' => $nuova->id, 'nome' => 'PC2']);
    Conto::create(['piano_conto_id' => $pc->id, 'nome' => 'Luce', 'tipo' => 'spesa', 'natura_spesa' => 'ordinaria', 'importo' => 1]);

    $letto = FattureAttese::per($s['e26']);

    expect($letto['righe'])->toBe([])->and($letto['confronto_non_fatto'])->toBe('La gestione ordinaria del 2026 è nuova e le sue voci non sono quelle del 2025: le fatture per voce non si confrontano.');
});

it('il primo esercizio del condominio, o uno senza gestione ordinaria, non ha niente da confrontare', function () {
    $s = fatCaso();
    $primo = FattureAttese::per($s['e25']);
    expect($primo['righe'])->toBe([])->and($primo['anno_prima'])->toBeNull()->and($primo['confronto_non_fatto'])->toBeNull();

    // Una straordinaria da sola non si confronta: non si ripete.
    DB::table('gestioni')->where('id', $s['g']->id)->update(['tipo' => 'straordinaria']);
    expect(FattureAttese::per($s['e26'])['righe'])->toBe([])->and(FattureAttese::per($s['e26'])['confronto_non_fatto'])->toBeNull();
});

it('la voce rinominata resta la stessa: il confronto non si rompe', function () {
    $s = fatCaso();
    fatMolte($s, $s['e25'], 'Enel', 'Luce', 3);
    fatMolte($s, $s['e26'], 'Enel', 'Luce', 1);
    DB::table('conti')->where('id', $s['voci']['Luce']->id)->update(['nome' => 'Energia elettrica']);

    expect(FattureAttese::per($s['e26'])['righe'][0]['frase'])->toBe('Energia elettrica: 3 fatture nel 2025, 1 nel 2026');
});
