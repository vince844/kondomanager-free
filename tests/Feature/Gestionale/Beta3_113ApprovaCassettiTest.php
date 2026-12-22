<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Models\Condominio;
use App\Models\Documento;
use App\Models\Esercizio;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/Beta3_113ChiusuraScenario.php';

/**
 * I dati dei ritocchi della pagina «Approva il 2026» (1.13.0-beta.3, tappa 5): i cassetti, le cifre accanto alle frasi, i titoli delle carte, il «prima e dopo»
 * delle rate non pagate e la composizione del conguaglio. Il contratto è quello dei costruttori della pagina; le cifre sono scritte a mano dal caso di base
 * (`chiCaso`: ordinaria da € 2.400,00, Bianchi e Rossi a 500 millesimi, spesa € 2.600,00, quarta rata di Bianchi pagata per € 100,00 su € 300,00).
 */

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->user = be52Utente();
});

afterEach(fn () => \Illuminate\Support\Carbon::setTestNow());

function cstUrl(array $s, ?Esercizio $e = null): string
{
    return route('admin.gestionale.esercizi.approvazione', ['condominio' => $s['c']->id, 'esercizio' => ($e ?? $s['e26'])->id]);
}

/** Le proprietà della pagina intera, lette dalla risposta; il cassetto non c'è, perché nessuno l'ha chiesto. */
function cstPagina($test, array $s, array $query = []): array
{
    $test->flushHeaders();
    $r = $test->actingAs($test->user)->get(cstUrl($s) . ($query === [] ? '' : '?' . http_build_query($query)));
    $r->assertOk();

    return $r->viewData('page')['props'];
}

/** Il cassetto come lo chiede la pagina: una visita parziale che chiede solo `cassetto`, con `?cassetto=tipo:id` nell'indirizzo. */
function cstCassetto($test, array $s, string $richiesta, ?Esercizio $e = null): ?array
{
    $test->flushHeaders();
    $prima = $test->actingAs($test->user)->get(cstUrl($s, $e));
    $prima->assertOk();
    $r = $test->actingAs($test->user)->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => $prima->viewData('page')['version'],
        'X-Inertia-Partial-Component' => 'gestionale/esercizi/ApprovaEsercizio', 'X-Inertia-Partial-Data' => 'cassetto'])
        ->get(cstUrl($s, $e) . '?' . http_build_query(['cassetto' => $richiesta]));
    $r->assertOk();
    $props = $r->json('props');
    expect(array_keys($props))->toContain('cassetto');

    return $props['cassetto'];
}

/** Una fattura dell'esercizio con una riga sulla voce data, il giorno dato. */
function cstFattura(array $s, Esercizio $e, string $fornitore, string $giorno, int $importo = 10000, array $extra = []): int
{
    static $n = 0;
    $n++;
    $fornitoreId = DB::table('fornitori')->where('ragione_sociale', $fornitore)->value('id') ?? DB::table('fornitori')->insertGetId(['ragione_sociale' => $fornitore,
        'soggetto_ritenuta' => false, 'ritenuta_decisa_il' => now(), 'perc_imponibile_ritenuta' => 100, 'perc_ritenuta' => 4, 'giorni_scadenza' => 30, 'modalita_pagamento_default' => 'bonifico',
        'created_at' => now(), 'updated_at' => now()]);
    $f = DB::table('fatture_passive')->insertGetId(array_merge(['condominio_id' => $s['c']->id, 'esercizio_id' => $e->id, 'fornitore_id' => $fornitoreId, 'tipo_documento' => 'fattura',
        'numero_documento' => 'CST-' . $n, 'data_documento' => $giorno, 'data_scadenza' => $giorno, 'importo_imponibile' => $importo, 'importo_iva' => 0, 'totale_documento' => $importo,
        'netto_a_pagare' => $importo, 'stato_approvazione' => 'approvata', 'created_at' => now(), 'updated_at' => now()], $extra));
    DB::table('righe_fattura')->insert(['fattura_passiva_id' => $f, 'conto_id' => $s['voce']->id, 'descrizione' => 'Luce', 'importo_imponibile' => $importo, 'aliquota_iva' => 0,
        'importo_iva' => 0, 'created_at' => now(), 'updated_at' => now()]);

    return $f;
}

/** Il 2025 con la stessa ordinaria del 2026: la voce «Spese generali» ha 3 fatture di Enel nel 2025 (gennaio, marzo, maggio) e 1 nel 2026 (marzo). */
function cstCasoConLeFatture($test): array
{
    $s = chiCaso($test, ['versione' => false]);
    $e25 = Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Esercizio 2025', 'data_inizio' => '2025-01-01', 'data_fine' => '2025-12-31', 'stato' => Esercizio::APPROVATO]);
    legaAEsercizio($e25, $s['g']->id);
    $s['e25'] = $e25;
    $s['f25'] = [cstFattura($s, $e25, 'Enel', '2025-01-15'), cstFattura($s, $e25, 'Enel', '2025-03-14'), cstFattura($s, $e25, 'Enel', '2025-05-16')];
    $s['f26'] = [cstFattura($s, $s['e26'], 'Enel', '2026-03-12', 12000)];
    $s['versione'] = cdpVersione($s['e26']->fresh());

    return $s;
}

// --- I cassetti: la richiesta e il rifiuto ---------------------------------------------------------------------------------------------------

it('senza `?cassetto` la pagina non manda il cassetto, e con una richiesta sconosciuta manda null', function () {
    $s = chiCaso($this);
    expect(cstPagina($this, $s))->not->toHaveKey('cassetto')
        ->and(cstCassetto($this, $s, 'cosa:1'))->toBeNull()->and(cstCassetto($this, $s, 'fattura'))->toBeNull()->and(cstCassetto($this, $s, 'fattura:abc'))->toBeNull()
        ->and(cstCassetto($this, $s, 'controlli:3'))->toBeNull();
});

it('il cassetto dei controlli li elenca come la scheda del rendiconto, e «controllo:{id}» lo apre con quel controllo in evidenza', function () {
    $s = chiCaso($this);
    $p = cstPagina($this, $s);
    $riga = collect($p['controlli'])->firstWhere('chiave', 'tornano');
    expect($riga['cassetto'])->toBe('controlli');

    $c = cstCassetto($this, $s, 'controlli');
    expect($c['tipo'])->toBe('controlli')->and($c['titolo'])->toBe('I controlli del 2026')->and($c['evidenzia'])->toBeNull()->and($c['controlli'])->not->toBe([])
        ->and($c['href'])->toBe(route('admin.gestionale.esercizi.rendiconto.controlli', ['condominio' => $s['c']->id, 'esercizio' => $s['e26']->id], false))
        ->and(array_keys($c['controlli'][0]))->toBe(['id', 'nome', 'esito', 'breve', 'nota']);
    $tornano = count(array_filter($c['controlli'], fn (array $x) => $x['esito'] === 'quadra'));
    expect($c['sotto'])->toStartWith($tornano === 1 ? '1 torna' : $tornano . ' tornano');

    $id = $c['controlli'][0]['id'];
    $uno = cstCassetto($this, $s, 'controllo:' . $id);
    expect($uno['tipo'])->toBe('controlli')->and($uno['evidenzia'])->toBe($id)->and($uno['controlli'])->toBe($c['controlli']);
    expect(cstCassetto($this, $s, 'controllo:NONESISTE'))->toBeNull();
});

it('ogni riga dei controlli che si apre ha il suo cassetto, e «Vincoli e casse fondo» di un anno finito non ce l\'ha', function () {
    $s = chiCaso($this, ['prima_di_terminare' => function (array $s) {
        bstSpesa($s, $s['e'], 30000, '2026-12-10', ['2026-01-01', '2026-12-31']);
    }]);
    $p = cstPagina($this, $s, ['scelte' => json_encode(chiScelte())]);
    $righe = collect($p['controlli'])->keyBy('chiave');

    expect($righe['tornano']['cassetto'])->toBe('controlli')->and($righe['fatture_da_pagare']['cassetto'])->toBe('fatture_da_pagare')
        ->and($righe['tornano']['collegamento'])->toBeNull();
    foreach ($p['controlli'] as $riga) {
        if (str_starts_with($riga['chiave'], 'controllo_')) {
            // Anche «Vincoli e casse fondo» di un anno finito, che è un «Per sapere», apre il cassetto: nessuna riga porta fuori dalla pagina.
            expect($riga['cassetto'])->toBe('controllo:' . substr($riga['chiave'], 10));
        }
    }
    // Ogni cassetto dichiarato si apre.
    foreach ($p['controlli'] as $riga) {
        if ($riga['cassetto'] !== null) {
            expect(cstCassetto($this, $s, $riga['cassetto']))->not->toBeNull();
        }
    }
});

// --- Le fatture da pagare ---------------------------------------------------------------------------------------------------------------------

it('le fatture da pagare alla fine dell\'anno si aprono in un cassetto, con quella pagata dopo e il collegamento di ognuna', function () {
    $s = chiCaso($this, ['prima_di_terminare' => function (array $s) {
        bstSpesa($s, $s['e'], 30000, '2026-12-10', ['2026-01-01', '2026-12-31']);
        bstSpesa($s, $s['e'], 24000, '2026-12-11', ['2026-01-01', '2026-12-31']);
    }]);
    $c = cstCassetto($this, $s, 'fatture_da_pagare');

    expect($c['tipo'])->toBe('fatture_da_pagare')->and($c['titolo'])->toBe('Le fatture da pagare alla fine del 2026')->and($c['sotto'])->toBe('2 fatture, € 540,00 da pagare')
        ->and($c['href'])->toBe(route('admin.gestionale.fatture.index', ['condominio' => $s['c']->id], false))
        ->and($c['fatture'])->toHaveCount(2)->and(array_column($c['fatture'], 'importo'))->toBe([30000, 24000])->and(array_column($c['fatture'], 'da_pagare'))->toBe([30000, 24000])
        ->and(array_column($c['fatture'], 'pagata_il'))->toBe([null, null])->and($c['fatture'][0]['cassetto'])->toBe('fattura:' . $c['fatture'][0]['fattura_id'])
        ->and($c['fatture'][0]['fornitore'])->toBe('Pulizie Srl')->and($c['fatture'][0]['data'])->toBe('2026-12-10');

    // E dal cassetto si apre la fattura.
    $f = cstCassetto($this, $s, $c['fatture'][0]['cassetto']);
    expect($f['tipo'])->toBe('fattura')->and($f['titolo'])->toStartWith('Fattura BST-')->and(collect($f['righe'])->firstWhere('etichetta', 'Totale')['valore'])->toBe('€ 300,00')
        ->and(collect($f['righe'])->firstWhere('etichetta', 'Fornitore')['valore'])->toBe('Pulizie Srl')
        ->and($f['href'])->toBe(route('admin.gestionale.fatture.show', ['condominio' => $s['c']->id, 'fattura' => $c['fatture'][0]['fattura_id']], false));
});

it('senza fatture da pagare il cassetto è null', function () {
    $s = chiCaso($this);
    expect(cstCassetto($this, $s, 'fatture_da_pagare'))->toBeNull();
});

// --- Le voci oltre il preventivo --------------------------------------------------------------------------------------------------------------

it('lo sforo delle voci si apre con il preventivo, la spesa e di quanto', function () {
    // Preventivo € 2.400,00 sulla voce, spesa € 2.600,00: oltre per € 200,00. Il preventivo si legge solo se l'ordinaria non continua nell'anno dopo (altrimenti non è conservato).
    $s = chiCaso($this, ['agganciata' => false]);
    $riga = collect(cstPagina($this, $s, ['scelte' => json_encode(chiScelte(['gestioni' => [$s['g']->id => 'ordinaria']]))])['controlli'])->firstWhere('chiave', 'sforo_delle_voci');
    expect($riga['cassetto'])->toBe('sforo');

    $c = cstCassetto($this, $s, 'sforo');
    expect($c['tipo'])->toBe('sforo')->and($c['sotto'])->toBe('1 voce ordinaria ha superato il preventivo di € 200,00')
        ->and($c['voci'])->toBe([['voce_id' => (int) $s['voce']->id, 'voce' => 'Spese generali', 'preventivo' => 240000, 'speso' => 260000, 'oltre' => 20000]])
        ->and($c['href'])->toBe(route('admin.gestionale.esercizi.rendiconto.riepilogo', ['condominio' => $s['c']->id, 'esercizio' => $s['e26']->id], false));
});

// --- Le fatture attese per voce ---------------------------------------------------------------------------------------------------------------

it('la riga delle fatture attese ha il suo cassetto: i mesi dei due anni per fornitore e le fatture dell\'esercizio, ognuna con il suo', function () {
    $s = cstCasoConLeFatture($this);
    $p = cstPagina($this, $s);
    $riga = collect($p['fatture_attese']['righe'])->firstWhere('voce', 'Spese generali');
    expect($riga['cassetto'])->toBe('fatture_voce:' . $s['voce']->id)->and($riga['frase'])->toBe('Spese generali: 3 fatture nel 2025, 1 nel 2026');

    $c = cstCassetto($this, $s, $riga['cassetto']);
    expect($c['tipo'])->toBe('fatture_voce')->and($c['titolo'])->toBe('Spese generali: le fatture del 2025 e del 2026')->and($c['sotto'])->toBe('Enel 3 → 1')
        ->and($c['anni'])->toBe([
            ['anno' => '2025', 'fornitore' => 'Enel', 'mesi' => [1, 0, 1, 0, 1, 0, 0, 0, 0, 0, 0, 0]],
            ['anno' => '2026', 'fornitore' => 'Enel', 'mesi' => [0, 0, 1, 0, 0, 0, 0, 0, 0, 0, 0, 0]],
        ])
        ->and($c['fatture'])->toHaveCount(1)->and($c['fatture'][0]['fattura_id'])->toBe($s['f26'][0])->and($c['fatture'][0]['importo'])->toBe(12000)
        ->and($c['fatture'][0]['data'])->toBe('2026-03-12')->and($c['fatture'][0]['cassetto'])->toBe('fattura:' . $s['f26'][0])
        ->and($c['href'])->toBe($riga['href']);

    // Una fattura dell'anno prima si apre lo stesso (la riga dice 3 fatture nel 2025), e il collegamento della fattura è la sua pagina.
    $f = cstCassetto($this, $s, 'fattura:' . $s['f25'][0]);
    expect($f['tipo'])->toBe('fattura')->and($f['sotto'])->toBe('Enel · 15/01/2025')->and(collect($f['righe'])->firstWhere('etichetta', 'Registrata nell\'esercizio')['valore'])->toBe('Esercizio 2025');
});

it('una voce che non è fra le fatture attese, o di un altro condominio, dà null', function () {
    $s = cstCasoConLeFatture($this);
    $altro = Condominio::factory()->create();
    $e = Esercizio::factory()->create(['condominio_id' => $altro->id, 'nome' => 'Esercizio 2026', 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31']);
    $g = \App\Models\Gestione::factory()->create(['condominio_id' => $altro->id, 'nome' => 'Altra', 'tipo' => 'ordinaria', 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31']);
    $pc = \App\Models\Gestionale\PianoConto::create(['condominio_id' => $altro->id, 'gestione_id' => $g->id, 'nome' => 'PC']);
    $voceAltrui = \App\Models\Gestionale\Conto::create(['piano_conto_id' => $pc->id, 'nome' => 'Altrui', 'tipo' => 'spesa', 'natura_spesa' => 'ordinaria', 'importo' => 1000]);

    expect(cstCassetto($this, $s, 'fatture_voce:' . $voceAltrui->id))->toBeNull()->and(cstCassetto($this, $s, 'fatture_voce:999999'))->toBeNull()
        ->and($e->id)->not->toBe($s['e26']->id);
});

it('una fattura di un altro condominio, o di un anno che non c\'entra, dà null', function () {
    $s = cstCasoConLeFatture($this);
    $altro = Condominio::factory()->create();
    $eAltro = Esercizio::factory()->create(['condominio_id' => $altro->id, 'nome' => 'Esercizio 2026', 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31']);
    $sAltro = ['c' => $altro, 'voce' => $s['voce']];
    $estranea = cstFattura($sAltro, $eAltro, 'Enel', '2026-04-01');
    $vecchia = cstFattura($s, Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Esercizio 2020', 'data_inizio' => '2020-01-01', 'data_fine' => '2020-12-31', 'stato' => Esercizio::BLOCCATO]), 'Enel', '2020-04-01');

    expect(cstCassetto($this, $s, 'fattura:' . $estranea))->toBeNull()->and(cstCassetto($this, $s, 'fattura:' . $vecchia))->toBeNull()
        ->and(cstCassetto($this, $s, 'fattura:' . $s['f26'][0]))->not->toBeNull();
});

// --- Le registrazioni ------------------------------------------------------------------------------------------------------------------------

it('una registrazione dell\'esercizio si apre con le sue righe in dare e in avere; una di un altro esercizio o condominio dà null', function () {
    $s = chiCaso($this);
    $nuova = (int) DB::table('scritture_contabili')->where('esercizio_id', $s['e26']->id)->where('numero_protocollo', 'like', 'BST-%')->value('id');
    $c = cstCassetto($this, $s, 'scrittura:' . $nuova);

    expect($c['tipo'])->toBe('scrittura')->and($c['titolo'])->toStartWith('Registrazione BST-')->and($c['sotto'])->toBe('10/12/2026 · fattura')
        ->and($c['righe'])->toBe([['conto' => '60.10 Costi', 'dare' => 260000, 'avere' => 0], ['conto' => '40.10 Debiti verso fornitori', 'dare' => 0, 'avere' => 260000]])
        ->and($c['href'])->toBe(route('admin.gestionale.scritture.show', ['condominio' => $s['c']->id, 'scrittura' => $nuova], false));

    // Una scritta nell'altro esercizio e con la data fuori dal 2026 non è di questo.
    $fuori = DB::table('scritture_contabili')->insertGetId(['condominio_id' => $s['c']->id, 'gestione_id' => $s['g']->id, 'esercizio_id' => $s['e27']->id, 'data_registrazione' => '2027-03-01',
        'data_competenza' => '2027-03-01', 'numero_protocollo' => 'CST-FUORI', 'causale' => 'fattura', 'tipo_movimento' => 'fattura_acquisto', 'stato' => 'registrata', 'created_at' => now(), 'updated_at' => now()]);
    $altro = Condominio::factory()->create();
    $estranea = DB::table('scritture_contabili')->insertGetId(['condominio_id' => $altro->id, 'gestione_id' => null, 'esercizio_id' => $s['e26']->id, 'data_registrazione' => '2026-03-01',
        'data_competenza' => '2026-03-01', 'numero_protocollo' => 'CST-ALTRO', 'causale' => 'fattura', 'tipo_movimento' => 'fattura_acquisto', 'stato' => 'registrata', 'created_at' => now(), 'updated_at' => now()]);

    expect(cstCassetto($this, $s, 'scrittura:' . $fuori))->toBeNull()->and(cstCassetto($this, $s, 'scrittura:' . $estranea))->toBeNull()->and(cstCassetto($this, $s, 'scrittura:999999'))->toBeNull();
});

// --- L'estratto di una persona ---------------------------------------------------------------------------------------------------------------

it('«Chi sono» ha il cassetto di ognuno, e l\'estratto mostra chiesto, pagato e resto delle rate dell\'anno', function () {
    $s = chiCaso($this);
    $p = cstPagina($this, $s);
    $bianchi = $s['persone']['bianchi']->id;
    $chi = $p['rate_non_pagate']['chi'];

    expect($chi)->toHaveCount(1)->and($chi[0]['anagrafica_id'])->toBe($bianchi)->and($chi[0]['estratto'])->toBe('estratto:' . $bianchi);
    $e = cstCassetto($this, $s, $chi[0]['estratto']);

    expect($e['tipo'])->toBe('estratto')->and($e['titolo'])->toBe('Bianchi, ' . $chi[0]['unita'][0])->and($e['sotto'])->toBe('Estratto conto del 2026, ' . $s['g']->nome)->and($e['rate'])->toHaveCount(4)
        ->and(array_column($e['rate'], 'numero'))->toBe([1, 2, 3, 4])->and(array_column($e['rate'], 'chiesto'))->toBe([30000, 30000, 30000, 30000])
        ->and(array_column($e['rate'], 'pagato'))->toBe([30000, 30000, 30000, 10000])->and(array_column($e['rate'], 'resta'))->toBe([0, 0, 0, 20000])
        ->and(array_column($e['rate'], 'portata'))->toBe([false, false, false, false])
        ->and($e['totali'])->toBe(['chiesto' => 120000, 'pagato' => 100000, 'resta' => 20000])
        ->and($e['rate'][0]['gestione'])->toBe($s['g']->nome)->and($e['href'])->toBe(route('admin.gestionale.anagrafiche.estratto-conto', ['condominio' => $s['c']->id, 'anagrafica' => $bianchi], false));
});

it('l\'estratto di chi non ha rate non pagate nel passo, o di un altro condominio, dà null', function () {
    $s = chiCaso($this);
    $altro = Condominio::factory()->create();
    $estraneo = bstPersona($altro, 'estraneo', 990);

    expect(cstCassetto($this, $s, 'estratto:' . $s['persone']['rossi']->id))->toBeNull()->and(cstCassetto($this, $s, 'estratto:' . $estraneo->id))->toBeNull()
        ->and(cstCassetto($this, $s, 'estratto:999999'))->toBeNull();
});

it('il cassetto di un altro esercizio non è quello della pagina: la richiesta si risponde solo per l\'esercizio della rotta', function () {
    $s = chiCaso($this);
    // L'estratto di Bianchi vale per il 2026; chiesto dalla pagina del 2027 (che non si approva) non si apre: la pagina riporta all'elenco.
    $this->actingAs($this->user)->get(cstUrl($s, $s['e27']) . '?cassetto=controlli')->assertRedirect(route('admin.gestionale.esercizi.index', $s['c']->id));
});

// --- La delibera: i documenti della versione --------------------------------------------------------------------------------------------------

it('la versione manda gli indirizzi del verbale e del PDF, se i documenti ci sono, e il giorno in cui è stata presentata', function () {
    $s = chiCaso($this, ['versione' => false]);
    $verbale = Documento::forceCreate(['name' => 'Verbale 1-2027.pdf', 'path' => 'prove/verbale.pdf', 'mime_type' => 'application/pdf', 'file_size' => 10, 'created_by' => $this->user->id]);
    $pdf = Documento::forceCreate(['name' => 'Fascicolo.pdf', 'path' => 'prove/fascicolo.pdf', 'mime_type' => 'application/pdf', 'file_size' => 10, 'created_by' => $this->user->id]);
    $v = cdpVersione($s['e26']->fresh(), ['verbale_documento_id' => $verbale->id, 'numero_verbale' => '1/2027',
        'pdf' => ['documenti' => [['documento_id' => $pdf->id, 'parte' => 'fascicolo', 'impronta' => 'x']]]]);
    $versione = cstPagina($this, $s, ['scelte' => json_encode(chiScelte())])['delibera']['versione'];
    $href = fn (int $d) => route('admin.gestionale.esercizi.rendiconto.versioni.documento', ['condominio' => $s['c']->id, 'esercizio' => $s['e26']->id, 'versione' => $v->id, 'documento' => $d], false);

    expect($versione['verbale_href'])->toBe($href($verbale->id))->and($versione['verbale_nome'])->toBe('Verbale 1-2027.pdf')->and($versione['verbale_mime'])->toBe('application/pdf')
        ->and($versione['pdf_href'])->toBe($href($pdf->id))->and($versione['presentata_il'])->toBe('2027-02-10')->and($versione['verbale'])->toBe('1/2027')
        ->and($versione['verbale_documento_id'])->toBe($verbale->id);
});

it('senza i documenti gli indirizzi sono null', function () {
    $s = chiCaso($this);
    $versione = cstPagina($this, $s, ['scelte' => json_encode(chiScelte())])['delibera']['versione'];

    expect($versione['verbale_href'])->toBeNull()->and($versione['pdf_href'])->toBeNull()->and($versione['verbale_nome'])->toBeNull()->and($versione['presentata_il'])->toBe('2027-02-10');
});

// --- La delibera: le cifre accanto alle frasi --------------------------------------------------------------------------------------------------

it('una registrazione dopo la versione cambia le spese: la tabella ha una riga per cifra, la frase di oggi è identica, e la registrazione ha importo e cassetto', function () {
    $s = chiCaso($this);
    bstSpesa($s, $s['e26'], 30000, '2026-12-22');
    $c = cstPagina($this, $s, ['scelte' => json_encode(chiScelte())])['delibera']['confronto'];
    $euro = fn (string $x) => '€' . "\u{00A0}" . $x;

    expect($c['cambiato'])->toBeTrue()->and($c['frasi'][1])->toBe('le spese dell\'esercizio erano ' . $euro('2.600,00') . ', oggi sono ' . $euro('2.900,00'))
        ->and($c['frasi'][0])->toBe('nel giornale 1 registrazione nuova')
        ->and($c['voci'][0])->toBe(['etichetta' => 'Spese dell\'esercizio', 'prima' => 260000, 'oggi' => 290000, 'sotto' => false])
        ->and($c['voci'][1])->toBe(['etichetta' => 'di cui Spese generali', 'prima' => 260000, 'oggi' => 290000, 'sotto' => true])
        ->and(array_keys($c['voci'][0]))->toBe(['etichetta', 'prima', 'oggi', 'sotto']);
    expect($c['scritture'])->toHaveCount(1)->and($c['scritture'][0]['cosa'])->toBe('nuova')->and($c['scritture'][0]['importo'])->toBe(30000)
        ->and($c['scritture'][0]['cassetto'])->toBe('dopo:nuova:' . $c['scritture'][0]['scrittura_id'])->and($c['scritture'][0]['data'])->toBe('2026-12-22')
        ->and($c['scritture'][0]['quando'])->toBe(\App\Helpers\DateHelper::istanteUtente(now(), 'Y-m-d'))
        ->and($c['scritture_quante'])->toBe(['nuova' => 1, 'cambiata' => 0, 'tolta' => 0]);

    // Senza una fattura né un pagamento il cassetto è la registrazione: quando è nata, e che si corregge da dove è stata registrata (la sua pagina è di sola lettura).
    $cassetto = cstCassetto($this, $s, $c['scritture'][0]['cassetto']);
    expect($cassetto['tipo'])->toBe('scrittura')->and($cassetto['righe'][0])->toBe(['conto' => '60.10 Costi', 'dare' => 30000, 'avere' => 0])
        ->and($cassetto['avviso']['titolo'])->toBe('Registrata dopo l\'approvazione')
        ->and($cassetto['avviso']['testo'])->toStartWith('L\'hai registrata il ' . \App\Helpers\DateHelper::istanteUtente(now(), 'd/m/Y') . ', dopo l\'assemblea del ')
        ->and($cassetto['avviso']['testo'])->toEndWith(': nel rendiconto approvato non c\'è.')
        ->and(array_column($cassetto['che_fare'], 'titolo'))->toBe(['È del 2026 e va bene così', 'È di un altro anno, o è sbagliata'])
        ->and($cassetto['che_fare'][1]['testo'])->toContain('la correggi da dove l\'hai registrata')
        ->and($cassetto['nota'])->toBeNull()->and($cassetto['apri'])->toBe('Apri la registrazione')
        ->and($cassetto['href'])->toBe(route('admin.gestionale.scritture.show', ['condominio' => $s['c']->id, 'scrittura' => $c['scritture'][0]['scrittura_id']], false));
});

it('la registrazione di una fattura dopo l\'approvazione apre la fattura: voce, registrazione in dare e avere, e lo storno se è pagata', function () {
    $s = chiCaso($this);
    bstSpesa($s, $s['e26'], 30000, '2026-12-22', ['2026-12-01', '2026-12-31']);
    $scrittura = (int) DB::table('scritture_contabili')->where('esercizio_id', $s['e26']->id)->orderByDesc('id')->value('id');
    $fattura = (int) DB::table('fattura_scrittura')->where('scrittura_contabile_id', $scrittura)->value('fattura_passiva_id');
    DB::table('righe_fattura')->insert(['fattura_passiva_id' => $fattura, 'conto_id' => $s['voce']->id, 'descrizione' => 'Pulizie', 'importo_imponibile' => 30000, 'aliquota_iva' => 0,
        'importo_iva' => 0, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('fatture_passive')->where('id', $fattura)->update(['stato_pagamento' => 'pagata']);
    $riga = cstPagina($this, $s, ['scelte' => json_encode(chiScelte())])['delibera']['confronto']['scritture'][0];
    $c = cstCassetto($this, $s, $riga['cassetto']);
    $numero = (string) DB::table('fatture_passive')->where('id', $fattura)->value('numero_documento');

    expect($riga['cassetto'])->toBe('dopo:nuova:' . $scrittura)
        ->and($c['tipo'])->toBe('fattura')->and($c['titolo'])->toBe('Fattura ' . $numero)->and($c['sotto'])->toEndWith(' · 22/12/2026 · ' . \App\Helpers\MoneyHelper::format(30000))
        ->and(array_column($c['righe'], 'etichetta'))->toBe(['Fornitore', 'Fattura', 'Voce', 'Totale', 'Pagamento', 'Esercizio'])
        ->and($c['righe'][1]['valore'])->toBe($numero . ' del 22/12/2026')->and($c['righe'][2]['valore'])->toBe($s['voce']->nome)->and($c['righe'][4]['valore'])->toBe('Pagata')
        ->and($c['registrazione'])->toBe([['conto' => '60.10 Costi', 'dare' => 30000, 'avere' => 0], ['conto' => '40.10 Debiti verso fornitori', 'dare' => 0, 'avere' => 30000]])
        ->and($c['avviso']['titolo'])->toBe('Registrata dopo l\'approvazione')->and($c['che_fare'][1]['testo'])->toContain('la correggi dalla fattura')
        ->and($c['nota'])->toBe('È già pagata: si corregge con lo storno, prima del pagamento (da «Pagamenti fornitori») e poi della fattura.')
        ->and($c['href'])->toBe(route('admin.gestionale.fatture.show', ['condominio' => $s['c']->id, 'fattura' => $fattura], false));
});

it('una registrazione tolta dopo l\'approvazione è «tolta», non «nuova», e il suo cassetto lo dice', function () {
    $s = chiCaso($this);
    $tolta = (int) DB::table('scritture_contabili')->where('esercizio_id', $s['e26']->id)->where('numero_protocollo', 'like', 'BST-%')->value('id');
    DB::table('scritture_contabili')->where('id', $tolta)->update(['deleted_at' => now()]);
    $c = cstPagina($this, $s, ['scelte' => json_encode(chiScelte())])['delibera']['confronto'];
    $riga = collect($c['scritture'])->firstWhere('scrittura_id', $tolta);

    expect($riga['cosa'])->toBe('tolta')->and($riga['cassetto'])->toBe('dopo:tolta:' . $tolta)->and($c['scritture_quante']['tolta'])->toBe(1)->and($c['scritture_quante']['nuova'])->toBe(0);
    $cassetto = cstCassetto($this, $s, $riga['cassetto']);
    expect($cassetto['avviso']['titolo'])->toBe('Tolta dopo l\'approvazione')->and($cassetto['avviso']['testo'])->toEndWith(': nel rendiconto approvato c\'è ancora.')
        ->and($cassetto['che_fare'][0]['titolo'])->toBe('Andava tolta')->and($cassetto['href'])->toBeNull();
});

it('una registrazione cancellata del tutto resta nell\'elenco, segnata, e senza cassetto', function () {
    $s = chiCaso($this);
    $via = (int) DB::table('scritture_contabili')->where('esercizio_id', $s['e26']->id)->where('numero_protocollo', 'like', 'BST-%')->value('id');
    // Come l'eliminazione di una fattura: le righe e la registrazione, per sempre.
    DB::table('righe_scritture')->where('scrittura_id', $via)->delete();
    DB::table('scritture_contabili')->where('id', $via)->delete();
    $riga = collect(cstPagina($this, $s, ['scelte' => json_encode(chiScelte())])['delibera']['confronto']['scritture'])->firstWhere('scrittura_id', $via);

    expect($riga)->toMatchArray(['cosa' => 'tolta', 'cancellata' => true, 'cassetto' => null, 'causale' => null, 'importo' => null, 'quando' => null])
        ->and(cstCassetto($this, $s, 'dopo:tolta:' . $via))->toBeNull();
});

it('la registrazione di un pagamento dopo l\'approvazione apre il pagamento, e si corregge con lo storno', function () {
    $s = chiCaso($this);
    bstSpesa($s, $s['e26'], 30000, '2026-12-22');
    $scrittura = (int) DB::table('scritture_contabili')->where('esercizio_id', $s['e26']->id)->orderByDesc('id')->value('id');
    $conto = DB::table('conti_correnti')->insertGetId(['contable_type' => Condominio::class, 'contable_id' => $s['c']->id, 'created_at' => now(), 'updated_at' => now()]);
    $pagamento = DB::table('pagamenti_fornitori')->insertGetId(['uuid' => (string) \Illuminate\Support\Str::uuid(), 'scrittura_contabile_id' => $scrittura, 'condominio_id' => $s['c']->id,
        'fornitore_id' => $s['giornale']['fornitore'], 'conto_corrente_id' => $conto, 'importo_lordo' => 30000, 'importo_netto' => 30000, 'metodo_pagamento' => 'bonifico',
        'data_pagamento' => '2026-12-22', 'created_at' => now(), 'updated_at' => now()]);
    $c = cstCassetto($this, $s, 'dopo:nuova:' . $scrittura);

    expect($c['tipo'])->toBe('scrittura')->and($c['apri'])->toBe('Apri il pagamento')
        ->and($c['href'])->toBe(route('admin.gestionale.pagamenti-fornitori.show', ['condominio' => $s['c']->id, 'pagamento' => $pagamento], false))
        ->and($c['che_fare'][1]['testo'])->toStartWith('la correggi dal pagamento, con lo storno');
});

it('le persone del conguaglio si contano una volta, anche con due unità: la tessera e «su quante» non contano le righe', function () {
    $s = chiCaso($this, ['unita' => ['1' => ['bianchi', 300], '2' => ['bianchi', 200], '3' => ['rossi', 500]]]);
    bstSpesa($s, $s['e26'], 30000, '2026-12-22');
    $c = cstPagina($this, $s, ['scelte' => json_encode(chiScelte())])['delibera']['confronto'];

    expect($c['persone_cambiate'])->toBe(3)->and($c['persone_diverse'])->toBe(2)->and($c['persone_su'])->toBe(2)
        ->and(collect($c['frasi'])->first(fn ($f) => str_starts_with($f, 'il conguaglio è cambiato per')))->toBe('il conguaglio è cambiato per 2 persone su 2');
});

it('il cassetto di una registrazione dopo l\'approvazione rifiuta ciò che non è suo', function () {
    $s = chiCaso($this);
    $nostra = (int) DB::table('scritture_contabili')->where('esercizio_id', $s['e26']->id)->where('numero_protocollo', 'like', 'BST-%')->value('id');
    $altro = Condominio::factory()->create();
    $estranea = DB::table('scritture_contabili')->insertGetId(['condominio_id' => $altro->id, 'gestione_id' => null, 'esercizio_id' => $s['e26']->id, 'data_registrazione' => '2026-03-01',
        'data_competenza' => '2026-03-01', 'numero_protocollo' => 'CST-ALTRO', 'causale' => 'fattura', 'tipo_movimento' => 'fattura_acquisto', 'stato' => 'registrata', 'created_at' => now(), 'updated_at' => now()]);

    expect(cstCassetto($this, $s, 'dopo:nuova:' . $nostra))->not->toBeNull()
        ->and(cstCassetto($this, $s, 'dopo:boh:' . $nostra))->toBeNull()->and(cstCassetto($this, $s, 'dopo:nuova:abc'))->toBeNull()
        ->and(cstCassetto($this, $s, 'dopo:nuova'))->toBeNull()->and(cstCassetto($this, $s, 'dopo:nuova:' . $estranea))->toBeNull();
});

it('senza cambiamenti il confronto non ha voci né registrazioni', function () {
    $s = chiCaso($this);
    $c = cstPagina($this, $s, ['scelte' => json_encode(chiScelte())])['delibera']['confronto'];

    expect($c['cambiato'])->toBeFalse()->and($c['voci'])->toBe([])->and($c['frasi'])->toBe([])->and($c['scritture'])->toBe([]);
});

// --- Il prospetto: «Aprila» apre la fattura nel cassetto ---------------------------------------------------------------------------------------

it('nel prospetto la voce che porta a una fattura sola ha anche il cassetto della fattura, e le altre null', function () {
    $s = chiCaso($this);
    $this->flushHeaders();
    $r = $this->actingAs($this->user)->get(cstUrl($s));
    $r->assertInertia(fn ($p) => $p->loadDeferredProps(fn ($d) => $d->has('prospetto.voci')));
    $prospetto = $this->actingAs($this->user)->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => $r->viewData('page')['version'],
        'X-Inertia-Partial-Component' => 'gestionale/esercizi/ApprovaEsercizio', 'X-Inertia-Partial-Data' => 'prospetto'])->get(cstUrl($s))->json('props.prospetto');
    foreach ($prospetto['voci'] as $voce) {
        expect(array_key_exists('cassetto', $voce))->toBeTrue()->and($voce['cassetto'])->toBeNull();
    }

    // Una fattura datata nel 2027 e registrata nel 2026: il prospetto la dice, e «Aprila» è il suo cassetto.
    $f = cstFattura(['c' => $s['c'], 'voce' => $s['voce']], $s['e26'], 'Pulizie Srl', '2027-01-05', 7000);
    $sc = DB::table('scritture_contabili')->insertGetId(['condominio_id' => $s['c']->id, 'gestione_id' => $s['g']->id, 'esercizio_id' => $s['e26']->id, 'data_registrazione' => '2027-01-05',
        'data_competenza' => '2027-01-05', 'numero_protocollo' => 'CST-OLTRE', 'causale' => 'fattura', 'tipo_movimento' => 'fattura_acquisto', 'stato' => 'registrata', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('righe_scritture')->insert([
        ['scrittura_id' => $sc, 'conto_contabile_id' => $s['giornale']['costi'], 'voce_spesa_id' => $s['voce']->id, 'tipo_riga' => 'dare', 'importo' => 7000, 'created_at' => now(), 'updated_at' => now()],
        ['scrittura_id' => $sc, 'conto_contabile_id' => $s['giornale']['debiti'], 'voce_spesa_id' => null, 'tipo_riga' => 'avere', 'importo' => 7000, 'created_at' => now(), 'updated_at' => now()]]);
    DB::table('fattura_scrittura')->insert(['fattura_passiva_id' => $f, 'scrittura_contabile_id' => $sc, 'importo_allocato' => 7000, 'tipo' => 'competenza', 'created_at' => now(), 'updated_at' => now()]);
    $dopo = \App\Services\Gestionale\Esercizi\ProspettoChiusuraApertura::per($s['e26']->fresh());
    $fornitori = collect($dopo['voci'])->firstWhere('chiave', 'fornitori');

    expect($fornitori['torna'])->toBeFalse()->and($fornitori['cassetto'])->toBe('fattura:' . $f)->and($fornitori['href'])->toContain('/fatture/' . $f);
    expect(cstCassetto($this, $s, $fornitori['cassetto']))->not->toBeNull();
});

// --- Da decidere: titolo e caso di ogni carta -------------------------------------------------------------------------------------------------

/** Un inquilino senza rate sull'interno 1 (Bianchi proprietario) con una spesa di € 160,00 tutta sua: la sua parte è € 80,00 come nella prova della pagina. */
function cstConInquilino($test): array
{
    $s = chiCaso($test, ['versione' => false, 'prima_di_terminare' => function (array $s) {
        $acqua = \App\Models\Gestionale\Conto::create(['piano_conto_id' => $s['voce']->piano_conto_id, 'nome' => 'Acqua', 'tipo' => 'spesa', 'natura_spesa' => 'ordinaria', 'importo' => 0]);
        $tabella = DB::table('conto_tabella_millesimale')->where('conto_id', $s['voce']->id)->value('tabella_id');
        $ctm = DB::table('conto_tabella_millesimale')->insertGetId(['conto_id' => $acqua->id, 'tabella_id' => $tabella, 'coefficiente' => 100, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('conto_tabella_ripartizioni')->insert(['conto_tabella_millesimale_id' => $ctm, 'soggetto' => 'inquilino', 'percentuale' => 100, 'created_at' => now(), 'updated_at' => now()]);
        $verdi = bstPersona($s['c'], 'verdi', 951);
        DB::table('anagrafica_immobile')->insert(['anagrafica_id' => $verdi->id, 'immobile_id' => $s['immobili']['1']->id, 'tipologia' => 'inquilino', 'quota' => 100,
            'attivo' => true, 'data_inizio' => '2020-01-01', 'data_fine' => null, 'created_at' => now(), 'updated_at' => now()]);
        bstSpesa($s, $s['e'], 16000, '2026-12-10', null, $acqua);
    }]);
    $s['versione'] = cdpVersione($s['e26']->fresh());
    $s['persone']['verdi'] = \App\Models\Anagrafica::where('nome', 'Verdi')->latest('id')->first();

    return $s;
}

it('la carta dell\'inquilino ha il titolo, la riga del caso con le cifre e i nomi dei proprietari', function () {
    $s = cstConInquilino($this);
    $carta = collect(cstPagina($this, $s, ['scelte' => json_encode(chiScelte())])['decidere']['carte'])->firstWhere('chiave', 'inquilino');
    $unita = $carta['unita'];

    expect($carta['parte'])->toBe(8000)->and($carta['proprietari'])->toBe('Bianchi')->and($carta['titolo'])->toBe('Verdi, inquilino ' . (preg_match('/^[AEIOU]/i', $unita) ? 'dell\'' : 'di ') . $unita . ', non ha rate a suo nome')
        ->and($carta['caso'])->toBe('La sua parte del consuntivo è € 80,00. Nel 2026 le rate ' . ($unita === '' ? 'della sua unità' : 'dell\'' . $unita) . ' erano a nome di Bianchi, il proprietario. A chi le chiede il condominio?')
        ->and($carta['frase'])->toBe('Verdi non ha rate a suo nome: scegli a chi si chiede la sua parte, € 80,00.');
});

it('la conferma dice, per ogni inquilino, dove va la sua parte: le quattro scelte', function () {
    $s = cstConInquilino($this);
    $scelta = fn (string $quale, ?string $importo = null) => chiScelte(['inquilini' => [['gestione_id' => $s['g']->id, 'immobile_id' => $s['immobili']['1']->id, 'anagrafica_id' => $s['persone']['verdi']->id,
        'scelta' => $quale, 'importo_inquilino' => $importo, 'nota' => '']]]);
    $frase = fn (array $scelte) => cstPagina($this, $s, ['scelte' => json_encode($scelte)])['conferma']['inquilini'];

    $r = $frase($scelta('proprietario_rimborsa'));
    expect($r)->toHaveCount(1)->and($r[0]['nome'])->toBe('Verdi')->and($r[0]['frase'])->toBe('€ 80,00 nel saldo di Bianchi, che se li fa rimborsare.');
    expect($frase($scelta('inquilino'))[0]['frase'])->toBe('€ 80,00 nel suo saldo.')
        ->and($frase($scelta('fra_loro'))[0]['frase'])->toBe('€ 80,00 nel saldo di Bianchi, senza rimborso: se li vedono fra loro.')
        ->and($frase($scelta('due_importi', '50,00'))[0]['frase'])->toBe('€ 50,00 nel suo saldo; € 30,00 nel saldo di Bianchi, che se li fa rimborsare.');

    // Finché la scelta manca: nessuna riga, e fra le scelte che mancano c'è la sua, con il passo e la riga corta.
    $p = cstPagina($this, $s, ['scelte' => json_encode(chiScelte())]);
    $mancano = array_values(array_filter($p['conferma']['mancano'], fn (array $m) => $m['chiave'] === 'inquilini'));
    expect($p['conferma']['inquilini'])->toBe([])->and($mancano)->toHaveCount(1)->and($mancano[0]['passo'])->toBe('decidere')
        ->and($mancano[0]['breve'])->toStartWith('A chi si chiede la parte di Verdi');
});

it('le rate mai emesse: titolo con la cifra, il caso con il piano e la scadenza, e per ogni rata le rotte dell\'emissione di sempre', function () {
    $s = chiCaso($this, ['emesse' => [1, 2, 3]]);
    $p = cstPagina($this, $s, ['scelte' => json_encode(['rate_non_pagate' => 'nel_saldo'])]);
    $carta = collect($p['decidere']['carte'])->firstWhere('chiave', 'rate_mai_emesse');
    $piano = \App\Models\Gestionale\PianoRate::where('condominio_id', $s['c']->id)->first();
    $rata = \App\Models\Gestionale\Rata::where('piano_rate_id', $piano->id)->where('numero_rata', 4)->first();
    $scade = \Carbon\CarbonImmutable::parse(substr((string) $rata->data_scadenza, 0, 10))->format('d/m/Y');

    expect($carta['importo'])->toBe(20000)->and($carta['titolo'])->toBe('Rate mai emesse, € 200,00')
        ->and($carta['caso'])->toBe('Nel piano «' . $piano->nome . '» la rata 4, con scadenza ' . $scade . ', non è mai stata emessa. Il conguaglio la conta come già chiesta: se non scegli, quei soldi non li chiede nessuno.')
        ->and($carta['rate'])->toBe([['piano_rate_id' => $piano->id, 'piano' => $piano->nome, 'rata_id' => $rata->id, 'numero' => 4, 'scadenza' => substr((string) $rata->data_scadenza, 0, 10),
            'importo' => 20000, 'persone' => 1,
            'emetti_href' => route('admin.gestionale.piani-rate.emetti', ['condominio' => $s['c']->id, 'pianoRate' => $piano->id], false),
            'acconti_href' => route('admin.gestionale.piani-rate.acconti-da-scalare', ['condominio' => $s['c']->id, 'pianoRate' => $piano->id], false)]]);
});

it('la carta della gestione che il nuovo anno non ha, e le altre del caso, hanno titolo e riga del caso', function () {
    $s = chiCaso($this, ['agganciata' => false]);
    $carta = collect(cstPagina($this, $s, ['scelte' => json_encode(chiScelte())])['decidere']['carte'])->firstWhere('chiave', 'gestione');

    expect($carta['titolo'])->toBe('La gestione «' . $s['g']->nome . '» non c\'è nel 2027')->and($carta['caso'])->toBe('Il suo conguaglio è € 400,00 per 2 persone. Dove va nel 2027?');
});

// --- Rate non pagate: il «prima e dopo» ---------------------------------------------------------------------------------------------------------

it('le rate non pagate hanno le persone, l\'esempio con la gestione e le rate, e l\'esempio c\'è anche prima di scegliere', function () {
    $s = chiCaso($this);
    $senza = cstPagina($this, $s)['rate_non_pagate'];
    $con = cstPagina($this, $s, ['scelte' => json_encode(chiScelte())])['rate_non_pagate'];

    foreach ([$senza, $con] as $r) {
        expect($r['totale'])->toBe(20000)->and($r['persone'])->toBe(1)
            ->and($r['esempio'])->toBe(['nome' => 'Bianchi', 'unita' => $r['esempio']['unita'], 'gestione' => $s['g']->nome, 'rate' => 'La rata 4 del 2026', 'non_pagate' => 20000,
                // Bianchi: il conguaglio € 100,00; con «Nel saldo» si aggiungono i € 200,00 della quarta rata. Le cifre sono quelle che il clic scrive.
                'saldo_gestione' => $s['g']->nome, 'restano' => 10000, 'nel_saldo' => 30000]);
    }
    expect($senza['scelta'])->toBeNull()->and($con['scelta'])->toBe('nel_saldo');
});

it('con due rate della stessa persona l\'esempio dice «Le rate 3 e 4»', function () {
    $s = chiCaso($this, ['pagate' => ['bianchi' => [1 => 30000, 2 => 30000, 4 => 10000], 'rossi' => [1 => 30000, 2 => 30000, 3 => 30000, 4 => 30000]]]);
    $r = cstPagina($this, $s)['rate_non_pagate'];

    expect($r['esempio']['rate'])->toBe('Le rate 3 e 4 del 2026')->and($r['esempio']['non_pagate'])->toBe(50000)->and($r['totale'])->toBe(50000);
});

// --- La conferma: la composizione del conguaglio e le scelte che mancano ---------------------------------------------------------------------------

it('la conferma ha una colonna per gestione: il conguaglio approvato, le rate non pagate, le mai emesse e il totale che torna con il riporto', function () {
    $s = chiCaso($this);
    $r = cstPagina($this, $s, ['scelte' => json_encode(chiScelte())])['conferma']['riporto'];

    expect($r['per_gestione'])->toBe([['gestione_id' => $s['g']->id, 'nome' => $s['g']->nome, 'dove' => null, 'conguaglio' => 20000, 'non_pagate' => 20000, 'mai_emesse' => 0, 'totale' => 40000]])
        ->and($r['totale'])->toBe(40000)->and($r['persone'])->toBe(2);

    // Prima della scelta delle rate non pagate la cifra è «da scegliere», e il totale non la conta.
    $prima = cstPagina($this, $s)['conferma']['riporto']['per_gestione'];
    expect($prima[0]['non_pagate'])->toBeNull()->and($prima[0]['totale'])->toBe(20000)->and($prima[0]['mai_emesse'])->toBe(0);
});

it('con «Restano» le rate non pagate sono zero nel saldo; con una gestione finita la colonna dice dove va', function () {
    $s = chiCaso($this, ['agganciata' => false]);
    $nome = $s['g']->nome;
    $scelta = fn (string $dove) => cstPagina($this, $s, ['scelte' => json_encode(chiScelte(['rate_non_pagate' => 'restano', 'gestioni' => [$s['g']->id => $dove]]))])['conferma'];

    $a = $scelta('ordinaria');
    expect($a['riporto']['per_gestione'][0]['non_pagate'])->toBe(0)->and($a['riporto']['per_gestione'][0]['dove'])->toBe('sull\'ordinaria «Ordinaria 2027»')
        ->and($a['riporto']['per_gestione'][0]['totale'])->toBe(20000)->and($a['riporto']['per_gestione'][0]['nome'])->toBe($nome);
    expect($scelta('sua')['riporto']['per_gestione'][0]['dove'])->toBe('su una gestione sua');

    // Senza la scelta: dove è null (la pagina scrive «da scegliere»), come in `gestioni_finite`.
    $senza = cstPagina($this, $s, ['scelte' => json_encode(chiScelte(['rate_non_pagate' => 'restano']))])['conferma'];
    expect($senza['riporto']['per_gestione'][0]['dove'])->toBeNull()->and($senza['gestioni_finite'][0]['dove'])->toBeNull();
});

it('le scelte che mancano hanno il passo dove si fanno e la riga corta, una per scelta', function () {
    // La quarta rata non è emessa: le rate mai emesse, e la gestione che il nuovo anno non ha.
    $s = chiCaso($this, ['agganciata' => false, 'emesse' => [1, 2, 3]]);
    $mancano = cstPagina($this, $s)['conferma']['mancano'];
    $per = collect($mancano)->keyBy('chiave');

    expect(array_column($mancano, 'chiave'))->toBe(['rate_mai_emesse', 'gestioni'])
        ->and($per['gestioni']['passo'])->toBe('decidere')->and($per['gestioni']['breve'])->toBe('Il conguaglio di «' . $s['g']->nome . '»: sull\'ordinaria o su una gestione sua')
        ->and($per['rate_mai_emesse']['passo'])->toBe('decidere')->and($per['rate_mai_emesse']['breve'])->toBe('Le rate mai emesse, € 200,00: nel conguaglio o emesse prima')
        ->and($per['gestioni']['frase'])->toContain('non ha');

    $fatto = cstPagina($this, $s, ['scelte' => json_encode(chiScelte(['gestioni' => [$s['g']->id => 'sua']]))])['conferma'];
    expect($fatto['mancano'])->toBe([])->and($fatto['si_puo'])->toBeTrue();
});

it('le rate emesse e non pagate, finché non si sceglie, mancano nel passo «rate»', function () {
    $s = chiCaso($this);
    $mancano = cstPagina($this, $s)['conferma']['mancano'];

    expect($mancano)->toHaveCount(1)->and($mancano[0]['chiave'])->toBe('rate_non_pagate')->and($mancano[0]['passo'])->toBe('rate')
        ->and($mancano[0]['breve'])->toBe('Le rate emesse e non pagate, € 200,00: restano sulle loro rate o vanno nel saldo');
});

it('il riparto che il verbale non dice e i fondi fra le scelte che mancano hanno il loro passo', function () {
    $s = chiCaso($this, ['versione' => false]);
    cdpVersione($s['e26']->fresh(), ['riparto_approvato' => null]);
    $p = cstPagina($this, $s, ['scelte' => json_encode(chiScelte())]);
    $m = collect($p['conferma']['mancano'])->firstWhere('chiave', 'riparto');

    expect($m['passo'])->toBe('decidere')->and($m['breve'])->toBe('Il riparto: il verbale non lo dice')
        ->and($p['decidere']['carte'][0]['caso'])->toStartWith('Il verbale approva il rendiconto e non dice se l\'assemblea ha approvato anche il riparto');
});

it('l\'accordo di rientro e il saldo scritto a mano hanno il titolo e la riga del caso, e le scelte che mancano la loro riga corta', function () {
    $s = chiCaso($this);
    $accordo = chiAccordo($s, 'bianchi', 4, null);
    $mano = \App\Models\Saldo::create(['condominio_id' => $s['c']->id, 'esercizio_id' => $s['e27']->id, 'gestione_id' => $s['g']->id, 'anagrafica_id' => $s['persone']['bianchi']->id,
        'immobile_id' => $s['immobili']['1']->id, 'saldo_iniziale' => -5000, 'origine' => 'manuale', 'is_applicato' => false, 'descrizione' => 'Saldo di prova']);
    $p = cstPagina($this, $s, ['scelte' => json_encode(['rate_non_pagate' => 'nel_saldo'])]);
    // La carta dell'accordo sta nel passo «Rate non pagate»: nasce dopo «Vanno nel saldo».
    $carte = collect($p['decidere']['carte'])->keyBy('chiave')->merge(collect($p['rate_non_pagate']['carte'])->keyBy('chiave'));
    $unita = $s['immobili']['1']->etichetta;

    expect($carte['accordo']['titolo'])->toBe('Bianchi ha un accordo di rientro')
        ->and($carte['accordo']['caso'])->toBe('L\'accordo è del 20/01/2027, fino al 30/09/2027, e ha € 200,00 su rate da portare: restano sull\'accordo, o vanno nel saldo e l\'accordo si chiude.')
        ->and($carte['saldo']['titolo'])->toBe('Un saldo scritto a mano per Bianchi')
        ->and($carte['saldo']['caso'])->toBe('Sul 2027 c\'è già un saldo scritto a mano per ' . $unita . ', − € 50,00 («Saldo di prova»). Il conguaglio del 2026 è € 100,00: è lo stesso, o un\'altra cosa?');

    $mancano = collect($p['conferma']['mancano'])->keyBy('chiave');
    expect($mancano['accordi']['breve'])->toBe('L\'accordo di rientro di Bianchi: restano sull\'accordo o vanno nel saldo')->and($mancano['accordi']['passo'])->toBe('rate')
        ->and($mancano['saldi']['breve'])->toBe('Il saldo scritto a mano per Bianchi: è già questo conguaglio, si tiene o si sostituisce')->and($accordo)->toBeInt()->and($mano->id)->toBeInt();
});

it('D6: nel cassetto dei controlli «Vincoli e casse fondo» di un anno finito è un «Per sapere», come nella pagina, e non conta fra quelli da guardare', function () {
    $s = chiCaso($this);
    $letti = ['controlli' => [
        ['id' => 'R1', 'nome' => 'Uno', 'esito' => 'quadra', 'breve' => null, 'nota' => 'Torna.'],
        ['id' => 'R6', 'nome' => 'Quadratura patrimoniale', 'esito' => 'non_quadra', 'breve' => null, 'nota' => 'Guarda.'],
        ['id' => 'R8', 'nome' => 'Vincoli e casse fondo', 'esito' => 'segnalazione', 'breve' => 'per un esercizio finito il confronto non si fa', 'nota' => 'Un paragrafo lungo che non serve qui.'],
        ['id' => 'R9', 'nome' => 'Un controllo da leggere', 'esito' => 'segnalazione', 'breve' => null, 'nota' => 'Leggi.'],
    ]];
    $c = \App\Services\Gestionale\Esercizi\CassettiDellApprovazione::per('controlli', $s['c'], $s['e26'], ['controlli' => fn () => $letti, 'sforo' => fn () => [], 'con_rate' => fn () => [], 'esercizi' => [], 'oggi' => '2027-01-10']);
    $righe = collect($c['controlli'])->keyBy('id');

    // La pagina mette R8 «Per sapere» e senza la nota lunga ({@see ApprovazioneDellEsercizio::delControllo()}): il cassetto dice lo stesso.
    $paginaR8 = \App\Services\Gestionale\Esercizi\ApprovazioneDellEsercizio::delControllo($letti['controlli'][2], '/c');
    expect($paginaR8['livello'])->toBe('per_sapere')->and($righe['R8']['esito'])->toBe('per_sapere')->and($righe['R8']['nota'])->toBeNull()
        ->and($righe['R8']['breve'])->toBe('per un esercizio finito il confronto non si fa')
        ->and($righe['R9']['esito'])->toBe('segnalazione')->and($righe['R6']['esito'])->toBe('non_quadra');
    // Da guardare sono R6 e R9, non R8.
    expect($c['sotto'])->toBe('1 torna, 2 da guardare');
});
