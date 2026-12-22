<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.3, Coda 984 (decisioni 1282, 1283, 1287, 1288): il consuntivo per persona di un'ordinaria a cavallo di due esercizi, la stagione. In corso non
 * propone; finita si conguaglia una volta sola, sulla stagione intera, ogni anno con i suoi millesimi. Le cifre sono le righe della sezione 4 e della 0.7 del
 * progetto della tappa, conti fatti a mano nel commento di ogni prova.
 *
 * Il caso di base è `bstCaso`: riscaldamento 15/10/2026–15/04/2027, esercizi 2026 e 2027, Rossi e Bianchi a 500 millesimi, € 6.000,00 di preventivo in sei
 * rate da € 1.000,00 (€ 3.000,00 a testa), gasolio € 1.800,00 nel 2026 e € 4.200,00 nel 2027.
 */

use App\Models\Gestionale\Conto;
use App\Models\Tabella;
use App\Services\Gestionale\ConsuntivoPerPersona;
use App\Services\Gestionale\MillesimiDellEsercizio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

require_once __DIR__.'/Beta3_113StagioneScenario.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    $ruolo = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $ruolo->givePermissionTo(Permission::firstOrCreate(['name' => 'Accesso pannello amministratore', 'guard_name' => 'web']));
    $this->user = \App\Models\User::factory()->create();
    $this->user->assignRole($ruolo);
    $this->withoutVite();
});

/** Il riscaldamento di base con le due spese, € 1.800,00 nel 2026 e € 4.200,00 nel 2027. */
function bscBase($test, array $o = []): array
{
    $s = bstCaso($test, $o);
    bstSpesa($s, $s['e26'], 180000, '2026-12-15');
    bstSpesa($s, $s['e27'], 420000, '2027-03-15');

    return $s;
}

function bscTermina(array $s, string ...$anni): void
{
    foreach ($anni as $a) {
        DB::table('esercizi')->where('id', $s['es'][$a]->id)->update(['stato' => 'terminato']);
    }
}

/** La somma delle spese che le persone e le non attribuite della gestione dicono di aver diviso (prima del passaggio dell'inquilino): deve fare la spesa. */
function bscSomma(array $letto, int $gestioneId): int
{
    $tot = 0;
    foreach ($letto['persone'][$gestioneId] ?? [] as $perUnita) {
        foreach ($perUnita as $r) {
            $tot += (int) $r['a'];
        }
    }

    return $tot + (int) array_sum($letto['gestioni'][$gestioneId]['non_attribuite'] ?? []);
}

it('2026, la stagione in corso: nessuna spesa divisa, nessuna quota, conguaglio zero; i dati per la frase ferma sono spesi € 1.800,00 e chiesti € 6.000,00', function () {
    $s = bscBase($this);
    $this->travelTo('2027-01-10 10:00:00');
    $letto = (new ConsuntivoPerPersona())->perEsercizio($s['e26']->fresh());
    $g = $letto['gestioni'][$s['g']->id];

    // Prima (la regola del taglio): € 1.800,00 / 2 = 900,00 a testa contro quote di 3.000,00: −€ 2.100,00. Ora la stagione non propone niente.
    expect($g['in_corso'])->toMatchArray(['spesi' => 180000, 'chiesti' => 600000, 'speso_esercizio' => 180000, 'data_fine' => '2027-04-15', 'legata_alla_fine' => true])
        ->and($g['uscite'])->toBe([])->and($g['totali']['conguaglio'])->toBe(0)
        ->and($g['stagione'])->toMatchArray(['stato' => 'in_corso', 'dal' => '2026-10-15', 'al' => '2027-04-15', 'esercizi' => ['Esercizio 2026']])
        ->and(bstRiga($letto, $s, 'rossi')['conguaglio'])->toBe(0)->and(bstRiga($letto, $s, 'bianchi')['conguaglio'])->toBe(0)
        ->and(bstRiga($letto, $s, 'rossi')['a'])->toBe(0)->and(bstRiga($letto, $s, 'rossi')['quote'])->toBe(0);
});

it('2027, la stagione finita: il conguaglio è sull\'intera stagione, € 6.000,00 di spese contro € 6.000,00 di quote, € 0,00 a testa', function () {
    $s = bscBase($this);
    bscTermina($s, '2026');
    $this->travelTo('2027-05-10 10:00:00');
    $letto = (new ConsuntivoPerPersona())->perEsercizio($s['e27']->fresh());
    $g = $letto['gestioni'][$s['g']->id];

    // Prima: € 4.200,00 / 2 = 2.100,00 contro nessuna quota (il piano è del 2026): +€ 2.100,00. Ora 900,00 + 2.100,00 = 3.000,00 contro 3.000,00.
    expect(bstRiga($letto, $s, 'rossi'))->toMatchArray(['a' => 300000, 'quote' => 300000, 'conguaglio' => 0])
        ->and(bstRiga($letto, $s, 'bianchi'))->toMatchArray(['a' => 300000, 'quote' => 300000, 'conguaglio' => 0])
        ->and($g['opera_finita'])->toBe(['data_fine' => '2027-04-15', 'spese_esercizi_prima' => 180000, 'esercizi_prima' => ['Esercizio 2026']])
        ->and($g['stagione'])->toMatchArray(['stato' => 'finita', 'esercizi' => ['Esercizio 2026', 'Esercizio 2027']])
        ->and($g['speso'])->toBe(420000)
        ->and(array_sum($g['uscite']))->toBe(600000)
        // I dati per anno (A5): le persone di ogni esercizio, e i totali sono la loro somma.
        ->and(array_keys($g['anni']))->toBe([$s['e26']->id, $s['e27']->id])
        ->and(array_sum($g['anni'][$s['e26']->id]['uscite']))->toBe(180000)
        ->and(array_sum($g['anni'][$s['e27']->id]['uscite']))->toBe(420000)
        ->and($g['anni'][$s['e26']->id]['nome'])->toBe('Esercizio 2026')
        ->and(bscSomma($letto, $s['g']->id))->toBe(600000);
});

it('riga 5 — Rossi da 500.00 a 600.00 «dal 2027» (e Bianchi da 500.00 a 400.00): Rossi € 3.420,00 contro € 3.000,00, € 420,00 da versare; Bianchi € 420,00 a credito', function () {
    $s = bscBase($this);
    // La fotografia del 2026 com'era (500 e 500), poi il cambio dei millesimi: il 2026 resta com'era.
    bscTermina($s, '2026');
    MillesimiDellEsercizio::scatta($s['e26'], MillesimiDellEsercizio::AGGIORNAMENTO);
    DB::table('quote_tabella')->where('tabella_id', $s['tabella']->id)->where('immobile_id', $s['immobili']['A']->id)->update(['valore' => 600.0]);
    DB::table('quote_tabella')->where('tabella_id', $s['tabella']->id)->where('immobile_id', $s['immobili']['B']->id)->update(['valore' => 400.0]);
    $this->travelTo('2027-05-10 10:00:00');
    $letto = (new ConsuntivoPerPersona())->perEsercizio($s['e27']->fresh());

    // Rossi: 1.800,00 × 0,5 = 900,00 (millesimi del 2026) + 4.200,00 × 0,6 = 2.520,00 (del 2027) = 3.420,00; Bianchi: 900,00 + 1.680,00 = 2.580,00.
    expect(bstRiga($letto, $s, 'rossi'))->toMatchArray(['a' => 342000, 'quote' => 300000, 'conguaglio' => 42000])
        ->and(bstRiga($letto, $s, 'bianchi'))->toMatchArray(['a' => 258000, 'quote' => 300000, 'conguaglio' => -42000])
        ->and($letto['gestioni'][$s['g']->id]['anni'][$s['e26']->id]['persone'][$s['persone']['rossi']->id][$s['immobili']['A']->id][$s['voce']->id])->toBe(90000)
        ->and($letto['gestioni'][$s['g']->id]['anni'][$s['e27']->id]['persone'][$s['persone']['rossi']->id][$s['immobili']['A']->id][$s['voce']->id])->toBe(252000)
        ->and(bscSomma($letto, $s['g']->id))->toBe(600000);
});

it('riga 6 — lo stesso «anche per il 2026»: la fotografia del 2026 si riscrive con i millesimi di oggi, e Rossi è a € 3.600,00', function () {
    $s = bscBase($this);
    bscTermina($s, '2026');
    MillesimiDellEsercizio::scatta($s['e26'], MillesimiDellEsercizio::AGGIORNAMENTO);
    DB::table('quote_tabella')->where('tabella_id', $s['tabella']->id)->where('immobile_id', $s['immobili']['A']->id)->update(['valore' => 600.0]);
    DB::table('quote_tabella')->where('tabella_id', $s['tabella']->id)->where('immobile_id', $s['immobili']['B']->id)->update(['valore' => 400.0]);
    MillesimiDellEsercizio::riscrivi($s['e26'], MillesimiDellEsercizio::ANCHE_PER, [$s['tabella']->id]);
    $this->travelTo('2027-05-10 10:00:00');
    $letto = (new ConsuntivoPerPersona())->perEsercizio($s['e27']->fresh());

    expect(bstRiga($letto, $s, 'rossi'))->toMatchArray(['a' => 360000, 'conguaglio' => 60000])
        ->and(bstRiga($letto, $s, 'bianchi'))->toMatchArray(['a' => 240000, 'conguaglio' => -60000]);
});

it('riga 1 — 01/10/2025–30/09/2026, 12 rate da € 500,00, gasolio € 1.500,00 e € 4.500,00: nel 2025 nessuna proposta, nel 2026 € 0,00 a testa (prima −€ 2.250,00 e +€ 2.250,00)', function () {
    $s = bstCaso($this, ['stagione' => ['2025-10-01', '2026-09-30'], 'prima_scadenza' => '2025-10-05', 'giorno' => 5, 'rate' => 12, 'oggi' => '2025-09-20 10:00:00',
        'esercizi' => [['2025', '2025-01-01', '2025-12-31'], ['2026', '2026-01-01', '2026-12-31']]]);
    bstSpesa($s, $s['es']['2025'], 150000, '2025-11-15');
    bstSpesa($s, $s['es']['2026'], 450000, '2026-02-15');
    bscTermina($s, '2025');

    $this->travelTo('2026-01-10 10:00:00');
    $a = (new ConsuntivoPerPersona())->perEsercizio($s['es']['2025']->fresh());
    expect($a['gestioni'][$s['g']->id]['in_corso'])->toMatchArray(['spesi' => 150000, 'chiesti' => 600000])
        ->and(bstRiga($a, $s, 'rossi')['conguaglio'])->toBe(0)->and(bstRiga($a, $s, 'bianchi')['conguaglio'])->toBe(0);

    $this->travelTo('2026-10-20 10:00:00');
    $b = (new ConsuntivoPerPersona())->perEsercizio($s['es']['2026']->fresh());
    // 2.250,00 + 750,00 = 3.000,00 di spese a testa contro 3.000,00 di quote.
    expect(bstRiga($b, $s, 'rossi'))->toMatchArray(['a' => 300000, 'quote' => 300000, 'conguaglio' => 0])
        ->and(bstRiga($b, $s, 'bianchi'))->toMatchArray(['a' => 300000, 'quote' => 300000, 'conguaglio' => 0])
        ->and(bscSomma($b, $s['g']->id))->toBe(600000);
});

it('riga 2 — lo stesso con 6 rate da € 1.000,00, ottobre–marzo: identico', function () {
    $s = bstCaso($this, ['stagione' => ['2025-10-01', '2026-09-30'], 'prima_scadenza' => '2025-10-05', 'giorno' => 5, 'rate' => 6, 'oggi' => '2025-09-20 10:00:00',
        'esercizi' => [['2025', '2025-01-01', '2025-12-31'], ['2026', '2026-01-01', '2026-12-31']]]);
    bstSpesa($s, $s['es']['2025'], 150000, '2025-11-15');
    bstSpesa($s, $s['es']['2026'], 450000, '2026-02-15');
    bscTermina($s, '2025');
    $this->travelTo('2026-10-20 10:00:00');
    $b = (new ConsuntivoPerPersona())->perEsercizio($s['es']['2026']->fresh());

    expect(bstRiga($b, $s, 'rossi'))->toMatchArray(['a' => 300000, 'quote' => 300000, 'conguaglio' => 0])
        ->and(bstRiga($b, $s, 'bianchi'))->toMatchArray(['a' => 300000, 'quote' => 300000, 'conguaglio' => 0]);
});

it('riga 4 — Bianchi non paga le ultime tre rate: il conguaglio resta € 0,00 e il saldo è € 750,00', function () {
    $s = bstCaso($this, ['stagione' => ['2025-10-01', '2026-09-30'], 'prima_scadenza' => '2025-10-05', 'giorno' => 5, 'rate' => 12, 'oggi' => '2025-09-20 10:00:00',
        'esercizi' => [['2025', '2025-01-01', '2025-12-31'], ['2026', '2026-01-01', '2026-12-31']]]);
    bstSpesa($s, $s['es']['2025'], 150000, '2025-11-15');
    bstSpesa($s, $s['es']['2026'], 450000, '2026-02-15');
    bscTermina($s, '2025');
    $this->travelTo('2026-10-20 10:00:00');
    bstEmettiEIncassa($this, $s, range(1, 12), ['rossi' => 12, 'bianchi' => 9]);
    $b = (new ConsuntivoPerPersona())->perEsercizio($s['es']['2026']->fresh());

    // Le tre rate non pagate sono 3 × € 250,00 di Bianchi: è la sua posizione, non il conguaglio.
    expect(bstRiga($b, $s, 'bianchi'))->toMatchArray(['conguaglio' => 0, 'posizione' => 75000, 'saldo' => 75000])
        ->and(bstRiga($b, $s, 'rossi'))->toMatchArray(['conguaglio' => 0, 'saldo' => 0]);
});

it('riga 3 — la vendita da Rossi a Verdi dal 01/01/2026: la coppia è di € 6,16, il conguaglio di Rossi e di Verdi è € 0,00 e Rossi paga € 756,16', function () {
    $s = bstCaso($this, ['stagione' => ['2025-10-01', '2026-09-30'], 'prima_scadenza' => '2025-10-05', 'giorno' => 5, 'rate' => 12, 'oggi' => '2025-09-20 10:00:00',
        'esercizi' => [['2025', '2025-01-01', '2025-12-31'], ['2026', '2026-01-01', '2026-12-31']]]);
    bstSpesa($s, $s['es']['2025'], 150000, '2025-11-15');
    bstSpesa($s, $s['es']['2026'], 450000, '2026-02-15');
    $this->travelTo('2025-12-20 10:00:00');
    lcdEmetti($this, $s, [1, 2, 3], '2025-10-01');
    $this->travelTo('2026-01-03 10:00:00');
    bscTermina($s, '2025');
    bstVendita($this, $s, 'verdi', '2026-01-01');
    $this->travelTo('2026-10-20 10:00:00');
    $b = (new ConsuntivoPerPersona())->perEsercizio($s['es']['2026']->fresh());

    // Rossi: 3.000,00 × 92/365 = 756,16 (189,04 nel 2025 + 567,12 nel 2026), contro le sue rate 1–3, € 750,00, e la coppia di € 6,16. Verdi: 2.243,84 contro
    // 2.250,00 meno la coppia di € 6,16.
    expect(bstRiga($b, $s, 'rossi'))->toMatchArray(['a' => 75616, 'quote' => 75000, 'coppie' => 616, 'conguaglio' => 0])
        ->and(bstRiga($b, $s, 'verdi'))->toMatchArray(['a' => 224384, 'quote' => 225000, 'coppie' => -616, 'conguaglio' => 0])
        ->and(bstRiga($b, $s, 'bianchi')['conguaglio'])->toBe(0)
        ->and(bscSomma($b, $s['g']->id))->toBe(600000);
});

it('riga 3 aggiornata dalla beta.2 — la migrazione non prende la coppia della vendita per un conguaglio riportato a mano: la stagione resta a cavallo e Bianchi è a € 0,00', function () {
    // Trovata provando la 984 in una copia (12/12/2026, `tappa3/prova_in_copia_984.md`): creato con la beta.2 e aggiornato, il condominio della vendita restava
    // alle cifre di prima per tutti, Bianchi compreso (−€ 2.250,00 nel 2025, +€ 2.250,00 nel 2026). La coppia del passaggio, ± € 6,16 nel 2026 con l'origine
    // 2025, ha la forma del «conguaglio del primo anno riportato a mano», e la migrazione segnava `stagione_per_anno`.
    $s = bstCaso($this, ['stagione' => ['2025-10-01', '2026-09-30'], 'prima_scadenza' => '2025-10-05', 'giorno' => 5, 'rate' => 12, 'oggi' => '2025-09-20 10:00:00',
        'esercizi' => [['2025', '2025-01-01', '2025-12-31'], ['2026', '2026-01-01', '2026-12-31']]]);
    bstSpesa($s, $s['es']['2025'], 150000, '2025-11-15');
    bstSpesa($s, $s['es']['2026'], 450000, '2026-02-15');
    $this->travelTo('2025-12-20 10:00:00');
    lcdEmetti($this, $s, [1, 2, 3], '2025-10-01');
    $this->travelTo('2026-01-03 10:00:00');
    bscTermina($s, '2025');
    bstVendita($this, $s, 'verdi', '2026-01-01');

    // La coppia c'è, nel 2026 con l'origine 2025: è il caso della migrazione.
    expect(DB::table('saldi')->where('gestione_id', $s['g']->id)->whereNotNull('subentro_id')->where('esercizio_id', $s['es']['2026']->id)
        ->where('esercizio_origine_id', $s['es']['2025']->id)->count())->toBeGreaterThan(0);

    // Com'era prima dell'aggiornamento: nessuna fotografia e nessun segno. Poi la migrazione, come all'aggiornamento.
    DB::table('fotografie_dei_millesimi')->whereIn('esercizio_id', [$s['es']['2025']->id, $s['es']['2026']->id])->delete();
    DB::table('gestioni')->where('id', $s['g']->id)->update(['stagione_per_anno' => false]);
    (require database_path('migrations/2026_12_09_200000_create_fotografie_dei_millesimi_tables.php'))->up();

    expect(DB::table('fotografie_dei_millesimi')->where('esercizio_id', $s['es']['2025']->id)->where('origine', 'aggiornamento')->exists())->toBeTrue()
        ->and((bool) DB::table('gestioni')->where('id', $s['g']->id)->value('stagione_per_anno'))->toBeFalse();

    $this->travelTo('2026-10-20 10:00:00');
    $b = (new ConsuntivoPerPersona())->perEsercizio($s['es']['2026']->fresh());

    // Le cifre della riga 3: Rossi € 756,16 contro € 750,00 e la coppia; Bianchi, che non ha venduto, € 3.000,00 contro € 3.000,00.
    expect(bstRiga($b, $s, 'rossi'))->toMatchArray(['a' => 75616, 'quote' => 75000, 'coppie' => 616, 'conguaglio' => 0])
        ->and(bstRiga($b, $s, 'verdi'))->toMatchArray(['a' => 224384, 'coppie' => -616, 'conguaglio' => 0])
        ->and(bstRiga($b, $s, 'bianchi'))->toMatchArray(['a' => 300000, 'conguaglio' => 0])
        ->and(bscSomma($b, $s['g']->id))->toBe(600000);
});

it('riga 12 — € 1.800,00 con la competenza dal 01/12/2026 al 28/02/2027, l\'unità a metà, Rossi vende dal 01/01/2027: Rossi 31 giorni su 90, € 310,00; Verdi € 590,00', function () {
    $s = bstCaso($this);
    bstSpesa($s, $s['e26'], 180000, '2026-12-20', ['2026-12-01', '2027-02-28']);
    bscTermina($s, '2026');
    // Rossi fino al 31/12/2026, Verdi dal 01/01/2027 sull'unità A.
    $verdi = bstPersona($s['c'], 'verdi', $s['seq']);
    DB::table('anagrafica_immobile')->where('id', $s['righe']['rossi'])->update(['data_fine' => '2026-12-31']);
    DB::table('anagrafica_immobile')->insert(['anagrafica_id' => $verdi->id, 'immobile_id' => $s['immobili']['A']->id, 'tipologia' => 'proprietario', 'quota' => 100, 'attivo' => true,
        'data_inizio' => '2027-01-01', 'data_fine' => null, 'created_at' => now(), 'updated_at' => now()]);
    $s['persone']['verdi'] = $verdi;
    $this->travelTo('2027-05-10 10:00:00');
    $letto = (new ConsuntivoPerPersona())->perEsercizio($s['e27']->fresh());

    // Il periodo è quello della fattura intero (90 giorni), non il solo dicembre del 2026: 900,00 × 31/90 = 310,00 a Rossi, 590,00 a Verdi; Bianchi 900,00.
    expect(bstRiga($letto, $s, 'rossi')['a'])->toBe(31000)
        ->and(bstRiga($letto, $s, 'verdi')['a'])->toBe(59000)
        ->and(bstRiga($letto, $s, 'bianchi')['a'])->toBe(90000)
        ->and(bscSomma($letto, $s['g']->id))->toBe(180000);
});

it('M9 — una fattura di € 600,00 nel 2028, Rossi a 600.00 nel 2027 e a 700.00 nel 2028: si conguaglia nel 2028, da sola, con i millesimi del 2027: € 360,00', function () {
    $s = bstCaso($this, ['esercizi' => [['2026', '2026-01-01', '2026-12-31'], ['2027', '2027-01-01', '2027-12-31'], ['2028', '2028-01-01', '2028-12-31']]]);
    legaAEsercizio($s['es']['2028'], $s['g']->id);
    bscTermina($s, '2026', '2027');
    // Il 2027: Rossi 600 e Bianchi 400; dal 2028 Rossi 700 e Bianchi 300.
    DB::table('quote_tabella')->where('tabella_id', $s['tabella']->id)->where('immobile_id', $s['immobili']['A']->id)->update(['valore' => 600.0]);
    DB::table('quote_tabella')->where('tabella_id', $s['tabella']->id)->where('immobile_id', $s['immobili']['B']->id)->update(['valore' => 400.0]);
    MillesimiDellEsercizio::scatta($s['es']['2027'], MillesimiDellEsercizio::AGGIORNAMENTO);
    DB::table('quote_tabella')->where('tabella_id', $s['tabella']->id)->where('immobile_id', $s['immobili']['A']->id)->update(['valore' => 700.0]);
    DB::table('quote_tabella')->where('tabella_id', $s['tabella']->id)->where('immobile_id', $s['immobili']['B']->id)->update(['valore' => 300.0]);
    bstSpesa($s, $s['es']['2028'], 60000, '2028-02-10');
    $this->travelTo('2028-03-01 10:00:00');
    $letto = (new ConsuntivoPerPersona())->perEsercizio($s['es']['2028']->fresh());
    $g = $letto['gestioni'][$s['g']->id];

    // 600,00 × 0,6 = 360,00 (con 700.00 sarebbero 420,00); sui giorni della stagione (nessun passaggio: l'intero), senza quote né coppie.
    expect($g['finita_prima'])->toMatchArray(['data_fine' => '2027-04-15', 'speso_esercizio' => 60000])
        ->and($g['stagione']['stato'])->toBe('finita_prima')
        ->and(bstRiga($letto, $s, 'rossi'))->toMatchArray(['a' => 36000, 'quote' => 0, 'coppie' => 0, 'conguaglio' => 36000])
        ->and(bstRiga($letto, $s, 'bianchi')['a'])->toBe(24000)
        ->and(bscSomma($letto, $s['g']->id))->toBe(60000);
});

it('una stagione con quota fissa e quota a consumo (due tabelle con i coefficienti 40 e 60): Rossi € 3.720,00 e Bianchi € 2.280,00, e il 2027 chiede € 720,00', function () {
    $s = bscBase($this);
    bscTermina($s, '2026');
    // La tabella dei consumi: Rossi 700, Bianchi 300; la voce passa da 100 a 40 sulla quota fissa e 60 sui consumi.
    $consumi = Tabella::create(['condominio_id' => $s['c']->id, 'nome' => 'Consumi', 'tipo' => 'standard', 'quota' => 'millesimi', 'attiva' => true]);
    foreach (['A' => 700.0, 'B' => 300.0] as $u => $v) {
        DB::table('quote_tabella')->insert(['tabella_id' => $consumi->id, 'immobile_id' => $s['immobili'][$u]->id, 'valore' => $v, 'created_at' => now(), 'updated_at' => now()]);
    }
    DB::table('conto_tabella_millesimale')->where('id', $s['ctm'])->update(['coefficiente' => 40]);
    $ctm2 = DB::table('conto_tabella_millesimale')->insertGetId(['conto_id' => $s['voce']->id, 'tabella_id' => $consumi->id, 'coefficiente' => 60, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('conto_tabella_ripartizioni')->insert(['conto_tabella_millesimale_id' => $ctm2, 'soggetto' => 'proprietario', 'percentuale' => 100, 'created_at' => now(), 'updated_at' => now()]);
    $this->travelTo('2027-05-10 10:00:00');
    $letto = (new ConsuntivoPerPersona())->perEsercizio($s['e27']->fresh());

    // Rossi: 6.000,00 × (0,4 × 0,5 + 0,6 × 0,7) = 6.000,00 × 0,62 = 3.720,00 (1.116,00 nel 2026, 2.604,00 nel 2027); Bianchi 2.280,00.
    expect(bstRiga($letto, $s, 'rossi'))->toMatchArray(['a' => 372000, 'conguaglio' => 72000])
        ->and(bstRiga($letto, $s, 'bianchi'))->toMatchArray(['a' => 228000, 'conguaglio' => -72000])
        ->and($letto['gestioni'][$s['g']->id]['anni'][$s['e26']->id]['persone'][$s['persone']['rossi']->id][$s['immobili']['A']->id][$s['voce']->id])->toBe(111600)
        ->and(bscSomma($letto, $s['g']->id))->toBe(600000);
});

it('un usufrutto che finisce dentro la stagione: la parte dell\'usufruttuario va ai suoi 78 giorni, quella del proprietario ai 105 del 2027', function () {
    $s = bscBase($this, ['ripartizione' => 'usufruttuario']);
    bscTermina($s, '2026');
    // L'unità A: Rossi usufruttuario fino al 31/12/2026, Neri nudo proprietario, che dal 01/01/2027 ha anche la piena proprietà (l'usufrutto è finito).
    $neri = bstPersona($s['c'], 'neri', $s['seq']);
    DB::table('anagrafica_immobile')->where('id', $s['righe']['rossi'])->update(['tipologia' => 'usufruttuario', 'data_fine' => '2026-12-31']);
    DB::table('anagrafica_immobile')->insert(['anagrafica_id' => $neri->id, 'immobile_id' => $s['immobili']['A']->id, 'tipologia' => 'nuda_proprietario', 'quota' => 100, 'attivo' => true,
        'data_inizio' => '2019-01-01', 'data_fine' => '2026-12-31', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('anagrafica_immobile')->insert(['anagrafica_id' => $neri->id, 'immobile_id' => $s['immobili']['A']->id, 'tipologia' => 'proprietario', 'quota' => 100, 'attivo' => true,
        'data_inizio' => '2027-01-01', 'data_fine' => null, 'created_at' => now(), 'updated_at' => now()]);
    $s['persone']['neri'] = $neri;
    $this->travelTo('2027-05-10 10:00:00');
    $letto = (new ConsuntivoPerPersona())->perEsercizio($s['e27']->fresh());

    // L'unità A vale € 3.000,00: Rossi 78/183, € 1.278,69; Neri 105/183, € 1.721,31. Bianchi € 3.000,00.
    expect(bstRiga($letto, $s, 'rossi')['a'])->toBe(127869)
        ->and(bstRiga($letto, $s, 'neri')['a'])->toBe(172131)
        ->and(bstRiga($letto, $s, 'bianchi')['a'])->toBe(300000)
        ->and(bscSomma($letto, $s['g']->id))->toBe(600000);
});

it('un inquilino che entra il 01/12/2026: la sua parte e i suoi giorni sono quelli della stagione (136), non quelli del 2027 (105)', function () {
    $s = bscBase($this, ['ripartizione' => 'proprietario']);
    bscTermina($s, '2026');
    // La voce divide 70 al proprietario e 30 all'inquilino; Verdi è inquilino dell'unità B dal 01/12/2026.
    DB::table('conto_tabella_ripartizioni')->where('conto_tabella_millesimale_id', $s['ctm'])->update(['percentuale' => 70]);
    DB::table('conto_tabella_ripartizioni')->insert(['conto_tabella_millesimale_id' => $s['ctm'], 'soggetto' => 'inquilino', 'percentuale' => 30, 'created_at' => now(), 'updated_at' => now()]);
    $verdi = bstPersona($s['c'], 'verdi', $s['seq']);
    DB::table('anagrafica_immobile')->insert(['anagrafica_id' => $verdi->id, 'immobile_id' => $s['immobili']['B']->id, 'tipologia' => 'inquilino', 'quota' => 100, 'attivo' => true,
        'data_inizio' => '2026-12-01', 'data_fine' => null, 'created_at' => now(), 'updated_at' => now()]);
    $s['persone']['verdi'] = $verdi;
    $this->travelTo('2027-05-10 10:00:00');
    $letto = (new ConsuntivoPerPersona())->perEsercizio($s['e27']->fresh());
    $g = $letto['gestioni'][$s['g']->id];

    // Inquilino senza rate: la sua parte è il 30% della spesa dell'unità, € 900,00 (270,00 nel 2026 e 630,00 nel 2027, come per un anno solo); i giorni che si
    // contano sono i 136 della stagione intera, non i 105 del 2027.
    expect($g['conduttori_senza_rate'][$s['immobili']['B']->id][$verdi->id]['giorni'])->toBe(136)
        ->and($g['conduttori_senza_rate'][$s['immobili']['B']->id][$verdi->id]['parte'])->toBe(90000)
        ->and(bscSomma($letto, $s['g']->id))->toBe(600000);
});

it('un passaggio dopo la fine della stagione non entra nella sua coppia: Rossi vende a Verdi dal 01/07/2027, il conguaglio della stagione di Verdi è € 0,00 e quello di Rossi è com\'era', function () {
    $s = bscBase($this);
    bscTermina($s, '2026');
    $this->travelTo('2027-05-10 10:00:00');
    $senza = (new ConsuntivoPerPersona())->perEsercizio($s['e27']->fresh());
    $this->travelTo('2027-07-03 10:00:00');
    bstVendita($this, $s, 'verdi', '2027-07-01');
    $this->travelTo('2027-08-10 10:00:00');
    $con = (new ConsuntivoPerPersona())->perEsercizio($s['e27']->fresh());

    // Rossi: 3.000,00 di spese contro 3.000,00 di quote, conguaglio 0 e nessuna coppia; Verdi non è titolare nella stagione: niente spese, niente coppia.
    expect(bstRiga($con, $s, 'rossi'))->toMatchArray(['a' => 300000, 'quote' => 300000, 'coppie' => 0, 'conguaglio' => 0])
        ->and(bstRiga($con, $s, 'rossi')['conguaglio'])->toBe(bstRiga($senza, $s, 'rossi')['conguaglio'])
        ->and(bstRiga($con, $s, 'verdi'))->toMatchArray(['a' => 0, 'coppie' => 0, 'conguaglio' => 0])
        // Il passaggio non è fra quelli della stagione, e nessun saldo di coppia del 2027 le è stato dato.
        ->and($con['gestioni'][$s['g']->id]['passaggi'])->toBe([])
        ->and(bscSomma($con, $s['g']->id))->toBe(600000);
});

it('la vendita di prima dell\'inizio, con tre rate della stagione già emesse a Rossi: la coppia di € 750,00 conta, Rossi e Verdi hanno conguaglio € 0,00, e la cifra a oggi non c\'è', function () {
    $s = bstCaso($this, ['stagione' => ['2025-10-01', '2026-09-30'], 'prima_scadenza' => '2025-10-05', 'giorno' => 5, 'rate' => 12, 'oggi' => '2025-09-10 10:00:00',
        'esercizi' => [['2025', '2025-01-01', '2025-12-31'], ['2026', '2026-01-01', '2026-12-31']]]);
    lcdEmetti($this, $s, [1, 2, 3], '2025-09-10');
    $this->travelTo('2025-09-22 10:00:00');
    bstVendita($this, $s, 'verdi', '2025-09-20');
    bstSpesa($s, $s['es']['2025'], 150000, '2025-11-15');
    bstSpesa($s, $s['es']['2026'], 450000, '2026-02-15');
    $this->travelTo('2026-10-20 10:00:00');
    bscTermina($s, '2025');
    $b = (new ConsuntivoPerPersona())->perEsercizio($s['es']['2026']->fresh());

    // Verdi è titolare per tutta la stagione: € 3.000,00 di spese contro € 2.250,00 di rate sue più € 750,00 passate dalla coppia. Senza la coppia il 2026
    // rendeva a Rossi € 750,00 che il passaggio gli aveva già reso, e li richiedeva a Verdi.
    expect(bstRiga($b, $s, 'rossi'))->toMatchArray(['a' => 0, 'quote' => 75000, 'coppie' => -75000, 'conguaglio' => 0])
        ->and(bstRiga($b, $s, 'verdi'))->toMatchArray(['a' => 300000, 'quote' => 225000, 'coppie' => 75000, 'conguaglio' => 0])
        ->and(bstRiga($b, $s, 'bianchi')['conguaglio'])->toBe(0)
        ->and(array_column($b['gestioni'][$s['g']->id]['passaggi'], 'come'))->toBe(['coppia'])
        ->and(bscSomma($b, $s['g']->id))->toBe(600000);

    $aOggi = (new \App\Services\Gestionale\StagioneAOggi())->per($s['g']->fresh(), $s['es']['2026']->fresh(), '2026-02-28');
    $unita = $s['immobili']['A']->id;
    foreach (['rossi', 'verdi'] as $chi) {
        expect($aOggi['persone'][$s['persone'][$chi]->id][$unita])->toMatchArray(['differenza' => null, 'perche' => 'passaggio']);
    }
    expect($aOggi['persone'][$s['persone']['bianchi']->id][$s['immobili']['B']->id]['differenza'])->toBeInt();
});

it('una gestione riusata: la coppia di una vendita sulla stagione di prima non entra nel conguaglio di questa', function () {
    $s = bstCaso($this, ['stagione' => ['2025-10-01', '2026-09-30'], 'prima_scadenza' => '2025-10-05', 'giorno' => 5, 'rate' => 12, 'oggi' => '2025-09-10 10:00:00',
        'esercizi' => [['2025', '2025-01-01', '2025-12-31'], ['2026', '2026-01-01', '2026-12-31'], ['2027', '2027-01-01', '2027-12-31']]]);
    lcdEmetti($this, $s, [1, 2, 3], '2025-09-10');
    $this->travelTo('2025-11-22 10:00:00');
    bstVendita($this, $s, 'verdi', '2025-11-20');
    expect(DB::table('saldi')->where('gestione_id', $s['g']->id)->whereNotNull('subentro_id')->count())->toBeGreaterThan(0);

    // La stessa gestione passa alla stagione dopo: 01/10/2026–30/09/2027, senza rate nuove. La coppia del 2025 è sulle rate del piano del 2025.
    DB::table('gestioni')->where('id', $s['g']->id)->update(['data_inizio' => '2026-10-01', 'data_fine' => '2027-09-30']);
    foreach (['2026', '2027'] as $a) {
        DB::table('esercizio_gestione')->updateOrInsert(['esercizio_id' => $s['es'][$a]->id, 'gestione_id' => $s['g']->id], []);
    }
    bscTermina($s, '2025', '2026');
    bstSpesa($s, $s['es']['2027'], 100000, '2027-02-15');
    $this->travelTo('2027-10-20 10:00:00');
    $b = (new ConsuntivoPerPersona())->perEsercizio($s['es']['2027']->fresh());

    expect(bstRiga($b, $s, 'rossi'))->toMatchArray(['a' => 0, 'coppie' => 0, 'conguaglio' => 0])
        ->and(bstRiga($b, $s, 'verdi'))->toMatchArray(['a' => 50000, 'coppie' => 0, 'conguaglio' => 50000]);
});

it('una gestione riusata senza cambiare le date, con un piano del 2027: le rate del 2027 contano, € 0,00 e non + € 3.000,00 a testa, e i controlli lo dicono', function () {
    $s = bstCaso($this, ['stagione' => ['2025-10-15', '2026-04-15'], 'prima_scadenza' => '2025-10-15', 'oggi' => '2025-10-01 10:00:00',
        'esercizi' => [['2025', '2025-01-01', '2025-12-31'], ['2026', '2026-01-01', '2026-12-31'], ['2027', '2027-01-01', '2027-12-31']]]);
    legaAEsercizio($s['es']['2027'], $s['g']->id);
    bscTermina($s, '2025', '2026');
    bstSpesa($s, $s['es']['2025'], 180000, '2025-12-15');
    bstSpesa($s, $s['es']['2026'], 420000, '2026-03-15');
    $this->travelTo('2027-01-10 10:00:00');
    $piano = \App\Models\Gestionale\PianoRate::create(['gestione_id' => $s['g']->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $s['es']['2027']->id, 'nome' => 'Riscaldamento 2027',
        'stato' => 'approvato', 'tipo' => 'ordinario', 'numero_rate' => 6, 'giorno_scadenza' => 15, 'data_prima_scadenza' => '2027-10-15', 'metodo_distribuzione' => 'tutte_rate', 'applica_saldi' => false]);
    app(\App\Actions\PianoRate\GeneratePianoRateAction::class)->execute($piano, accettaDestinatari: true, notaDestinatari: 'Prova', esercizio: $s['es']['2027']);
    bstSpesa($s, $s['es']['2027'], 600000, '2027-11-15');
    $this->travelTo('2027-12-31 10:00:00');

    $a = (new ConsuntivoPerPersona())->perEsercizio($s['es']['2026']->fresh());
    $b = (new ConsuntivoPerPersona())->perEsercizio($s['es']['2027']->fresh());
    expect(bstRiga($a, $s, 'rossi'))->toMatchArray(['a' => 300000, 'quote' => 300000, 'conguaglio' => 0])
        ->and(bstRiga($b, $s, 'rossi'))->toMatchArray(['a' => 300000, 'quote' => 300000, 'conguaglio' => 0])
        ->and(bstRiga($b, $s, 'bianchi')['conguaglio'])->toBe(0);
    $riga = collect(\App\Services\Gestionale\PerSapereDelConguaglio::tutti($b))->firstWhere('id', 'PD-'.$s['g']->id);
    expect(json_encode($riga, JSON_UNESCAPED_UNICODE))->toContain('ha le date di una stagione già finita')->toContain('crea una gestione per ogni stagione');
});

it('una rata della stagione che scade dopo la fine e la vendita dal 01/05/2027: la coppia di € 375,00 conta, il conguaglio di Rossi e di Verdi è € 0,00', function () {
    $s = bstCaso($this, ['rate' => 8]);
    bstSpesa($s, $s['e26'], 180000, '2026-12-15');
    bstSpesa($s, $s['e27'], 420000, '2027-03-15');
    bscTermina($s, '2026');
    $this->travelTo('2027-04-20 10:00:00');
    lcdEmetti($this, $s, [1, 2, 3, 4, 5, 6, 7], '2027-04-20');
    $this->travelTo('2027-05-03 10:00:00');
    bstVendita($this, $s, 'verdi', '2027-05-01');
    $this->travelTo('2027-07-10 10:00:00');
    $b = (new ConsuntivoPerPersona())->perEsercizio($s['e27']->fresh());

    // La rata 8, del 15/05/2027, è passata a Verdi e la coppia la rimette a Rossi, titolare per tutta la stagione. Senza la coppia il conguaglio la
    // chiedeva a Rossi un'altra volta, e la rendeva a Verdi un'altra volta.
    expect(bstRiga($b, $s, 'rossi'))->toMatchArray(['a' => 300000, 'quote' => 262500, 'coppie' => 37500, 'conguaglio' => 0])
        ->and(bstRiga($b, $s, 'verdi'))->toMatchArray(['a' => 0, 'quote' => 37500, 'coppie' => -37500, 'conguaglio' => 0])
        ->and(bscSomma($b, $s['g']->id))->toBe(600000);
});

it('la parte personale della coppia chiesta da un piano del primo anno: € 304,00 fuori dal conguaglio, Rossi e Verdi a € 0,00, anche se regolata fra le parti', function (string $dal, string $quando, bool $regolata, int $parte) {
    $s = bstCaso($this, ['stagione' => ['2025-10-01', '2026-09-30'], 'prima_scadenza' => '2025-10-05', 'giorno' => 5, 'rate' => 12, 'oggi' => '2025-09-20 10:00:00',
        'esercizi' => [['2025', '2025-01-01', '2025-12-31'], ['2026', '2026-01-01', '2026-12-31']]]);
    DB::table('esercizi')->where('id', $s['es']['2026']->id)->update(['stato' => 'terminato']);
    bstSpesa($s, $s['es']['2025'], 150000, '2025-11-15');
    // Una fattura di € 365,00 della sola unità di Rossi, con la competenza su tutta la stagione (un euro al giorno), chiesta da un piano del 2025.
    $this->travelTo('2025-11-10 10:00:00');
    $f = bstSpesaPersonale($s, $s['es']['2025'], 36500, '2025-11-10');
    DB::table('fatture_passive')->where('id', $f)->update(['competenza_dal' => '2025-10-01', 'competenza_al' => '2026-09-30', 'is_pregresso' => false]);
    $scrittura = DB::table('fattura_scrittura')->where('fattura_passiva_id', $f)->value('scrittura_contabile_id');
    DB::table('righe_scritture')->where('scrittura_id', $scrittura)->where('tipo_riga', 'dare')->update(['immobile_id' => $s['immobili']['A']->id,
        'conto_contabile_id' => DB::table('conti_contabili')->where('condominio_id', $s['c']->id)->where('ruolo', 'crediti_condomini')->value('id')]);
    $this->actingAs($this->user)->post(route('admin.gestionale.esercizi.piani-rate.store', [$s['c'], $s['es']['2025']]), [
        'tipo' => 'straordinario', 'gestione_id' => $s['g']->id, 'nome' => 'Spese A', 'metodo_distribuzione' => 'prima_rata', 'numero_rate' => 1, 'giorno_scadenza' => 15, 'data_prima_scadenza' => '2025-11-15',
        'genera_subito' => 1, 'fatture_config' => [['id' => $f, 'importo' => '365,00']], 'tipo_autorizzazione' => 'delibera', 'motivazione_autorizzazione' => 'Delibera di prova',
        'data_delibera_assemblea' => '2025-11-08', 'accetta_destinatari' => 1, 'nota_destinatari' => 'Il citofono, letto il pannello', 'scelte_spese' => []])->assertSessionHasNoErrors();
    $piano = \App\Models\Gestionale\PianoRate::where('nome', 'Spese A')->firstOrFail();
    DB::table('piani_rate')->where('id', $piano->id)->update(['stato' => 'approvato']);
    $this->travelTo('2025-12-02 10:00:00');
    lcdEmetti($this, $s, [1, 2], '2025-12-02');
    $this->actingAs($this->user)->post(route('admin.gestionale.piani-rate.emetti', [$s['c'], $piano]),
        ['rate_ids' => DB::table('rate')->where('piano_rate_id', $piano->id)->pluck('id')->all(), 'data_emissione' => '2025-12-02', 'invia_notifiche' => false])->assertSessionHasNoErrors();

    $this->travelTo($quando);
    if ($dal > '2026') {
        DB::table('esercizi')->where('id', $s['es']['2025']->id)->update(['stato' => 'terminato']);
        DB::table('esercizi')->where('id', $s['es']['2026']->id)->update(['stato' => 'aperto']);
    }
    $s['persone']['verdi'] = bstPersona($s['c'], 'verdi', $s['seq']);
    $this->actingAs($this->user)->post(route('admin.gestionale.immobili.passaggi.store', [$s['c'], $s['immobili']['A']]), [
        'tipo' => 'vendita', 'riga_uscente_id' => $s['righe']['rossi'], 'anagrafica_entrante_id' => $s['persone']['verdi']->id, 'decorrenza' => $dal, 'quota' => 100, 'tipologia' => 'proprietario',
        'copia_autentica' => true, 'copia_autentica_il' => $dal, 'estremi_titolo' => 'atto notaio Bruni, rep. 7', 'pertinenze' => [], 'ho_letto' => true, 'nota_cancello' => 'Rogito letto, il pannello pure',
    ] + ($regolata ? ['rinuncia_conguaglio' => true, 'nota_conguaglio' => 'Regolato nel rogito, notaio Gialli'] : []))->assertSessionHasNoErrors();
    expect(\App\Models\Gestionale\Subentro::latest('id')->first()->registro['coppie_personali'][0]['importo'])->toBe($parte);

    DB::table('esercizi')->where('id', $s['es']['2025']->id)->update(['stato' => 'terminato']);
    DB::table('esercizi')->where('id', $s['es']['2026']->id)->update(['stato' => 'aperto']);
    bstSpesa($s, $s['es']['2026'], 450000, '2026-02-15');
    $this->travelTo('2026-10-20 10:00:00');
    $b = (new ConsuntivoPerPersona())->perEsercizio($s['es']['2026']->fresh());

    // La spesa personale non è né nelle spese divise né nelle quote: la sua parte della coppia nemmeno. Lasciata dentro, Rossi pagava € 304,00 in più.
    expect(bstRiga($b, $s, 'rossi')['conguaglio'])->toBe(0)->and(bstRiga($b, $s, 'verdi')['conguaglio'])->toBe(0)->and(bstRiga($b, $s, 'bianchi')['conguaglio'])->toBe(0);
})->with([
    'venduta nel primo anno' => ['2025-12-01', '2025-12-03 10:00:00', false, 30400],
    'venduta nel secondo' => ['2026-01-01', '2026-01-03 10:00:00', false, 27300],
    'regolata fra le parti' => ['2025-12-01', '2025-12-03 10:00:00', true, 30400],
]);

it('il piano dell\'inverno dopo nella stessa gestione: i controlli del 2026 dicono che il conguaglio conta insieme due stagioni', function () {
    $s = bstCaso($this, ['stagione' => ['2025-10-15', '2026-04-15'], 'prima_scadenza' => '2025-10-15', 'oggi' => '2025-10-01 10:00:00',
        'esercizi' => [['2025', '2025-01-01', '2025-12-31'], ['2026', '2026-01-01', '2026-12-31']]]);
    bscTermina($s, '2025');
    $this->travelTo('2026-05-10 10:00:00');
    $righe = fn () => array_column(\App\Services\Gestionale\PerSapereDelConguaglio::tutti((new ConsuntivoPerPersona())->perEsercizio($s['es']['2026']->fresh())), 'nota');
    expect($righe())->toBe([]);

    $piano = \App\Models\Gestionale\PianoRate::create(['gestione_id' => $s['g']->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $s['es']['2026']->id, 'nome' => 'Riscaldamento 2026/27',
        'stato' => 'approvato', 'tipo' => 'ordinario', 'numero_rate' => 6, 'giorno_scadenza' => 15, 'data_prima_scadenza' => '2026-10-15', 'metodo_distribuzione' => 'tutte_rate', 'applica_saldi' => false]);
    app(\App\Actions\PianoRate\GeneratePianoRateAction::class)->execute($piano, accettaDestinatari: true, notaDestinatari: 'Prova', esercizio: $s['es']['2026']);
    expect($righe())->toHaveCount(1)->and($righe()[0])->toBe('La gestione «Riscaldamento» ha un piano con le rate dal 15/10/2026, dopo la fine della stagione (15/04/2026): il conguaglio conta insieme due stagioni. Crea una gestione per ogni stagione.');
});

it('una gestione annuale che esce di ventinove giorni dall\'esercizio si conguaglia nel suo esercizio; un riscaldamento in un primo esercizio di tre mesi è una stagione', function () {
    // L'esercizio 2026 finisce il 02/12 e «Scala B» il 31/12: dodici rate da € 500,00, la 12 scade il 15/12 ed è emessa; € 6.000,00 di spese.
    $s = bstCaso($this, ['stagione' => ['2026-01-01', '2026-12-31'], 'prima_scadenza' => '2026-01-15', 'rate' => 12, 'oggi' => '2026-01-02 10:00:00', 'esercizi' => [['2026', '2026-01-01', '2026-12-02']]]);
    bstSpesa($s, $s['e26'], 600000, '2026-06-15');
    $this->travelTo('2026-12-10 10:00:00');
    $letto = (new ConsuntivoPerPersona())->perEsercizio($s['e26']->fresh());
    expect($letto['gestioni'][$s['g']->id]['stagione'] ?? null)->toBeNull()
        ->and(bstRiga($letto, $s, 'rossi'))->toMatchArray(['a' => 300000, 'quote' => 300000, 'conguaglio' => 0])
        // Il controllo delle date lo dice, e la data di fine si può correggere anche con la rata 12 emessa.
        ->and(\App\Services\Gestionale\ControlliDelConguaglio::gestioniDaCorreggere($letto))->not->toBe([])
        ->and(\App\Services\Riparto\DateDellaStagione::rifiuto($s['g']->fresh(), '2026-01-01', '2026-12-02'))->toBeNull();

    $b = bstCaso($this, ['stagione' => ['2026-10-01', '2027-09-30'], 'esercizi' => [['2026', '2026-10-01', '2026-12-31'], ['2027', '2027-01-01', '2027-12-31']]]);
    expect(\App\Services\Riparto\StagioneDelPiano::stato($b['g']->fresh(), $b['e26'])['stato'])->toBe('in_corso');
});

it('il già versato del 2026 che nessun piano ha usato: € 200,00 di Rossi, detti anche nel 2027 in cui la stagione si conguaglia', function () {
    $s = bscBase($this);
    DB::table('contributi_versati')->insert(['condominio_id' => $s['c']->id, 'esercizio_id' => $s['e26']->id, 'immobile_id' => $s['immobili']['A']->id, 'anagrafica_id' => $s['persone']['rossi']->id,
        'target_type' => \App\Models\Gestionale\Conto::class, 'target_id' => $s['voce']->id, 'importo_cents' => 20000, 'data_versamento' => '2026-11-01', 'created_at' => now(), 'updated_at' => now()]);
    bscTermina($s, '2026');
    $this->travelTo('2027-05-10 10:00:00');
    $letto = (new ConsuntivoPerPersona())->perEsercizio($s['e27']->fresh());
    $riga = $letto['persone'][$s['g']->id][$s['persone']['rossi']->id][$s['immobili']['A']->id];
    expect($riga['gia_versato_non_usato'])->toBe(['questo_esercizio' => 20000, 'tutti_gli_esercizi' => 0])->and($riga['conguaglio'])->toBe(0);
});

it('Rossi vende la nuda proprietà dentro la stagione e tiene l\'usufrutto, con il piano in bozza: le spese ordinarie restano sue, anche la parte del 2026', function () {
    // € 1.800,00 nel 2026, terminato e fotografato, e € 4.200,00 nel 2027. Dal 01/02/2027 la voce è dell'«Usufruttuario».
    $s = bscBase($this);
    DB::table('piani_rate')->where('id', $s['piano']->id)->update(['stato' => 'bozza']);
    bscTermina($s, '2026');
    \App\Services\Gestionale\MillesimiDellEsercizio::scatta($s['e26']->fresh(), \App\Services\Gestionale\MillesimiDellEsercizio::APERTURA);
    // Una voce annuale con la stessa tabella: il suo 2026 è finito prima della vendita e tiene la divisione di prima.
    $pc = \App\Models\Gestionale\PianoConto::create(['condominio_id' => $s['c']->id, 'gestione_id' => $s['ordinaria']->id, 'nome' => 'PC ordinaria']);
    $luce = \App\Models\Gestionale\Conto::create(['piano_conto_id' => $pc->id, 'nome' => 'Luce', 'tipo' => 'spesa', 'natura_spesa' => 'ordinaria', 'importo' => 10000]);
    $ctm = DB::table('conto_tabella_millesimale')->insertGetId(['conto_id' => $luce->id, 'tabella_id' => $s['tabella']->id, 'coefficiente' => 100, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('conto_tabella_ripartizioni')->insert(['conto_tabella_millesimale_id' => $ctm, 'soggetto' => 'proprietario', 'percentuale' => 100, 'created_at' => now(), 'updated_at' => now()]);

    $this->travelTo('2027-02-05 10:00:00');
    $s['persone']['verdi'] = bstPersona($s['c'], 'verdi', $s['seq']);
    $this->actingAs($this->user)->post(route('admin.gestionale.immobili.passaggi.store', [$s['c'], $s['immobili']['A']]), [
        'tipo' => 'vendita', 'sottotipo' => 'riserva_usufrutto', 'riga_uscente_id' => $s['righe']['rossi'], 'anagrafica_entrante_id' => $s['persone']['verdi']->id,
        'decorrenza' => '2027-02-01', 'quota' => 100, 'tipologia' => 'nuda_proprietario', 'copia_autentica' => true, 'copia_autentica_il' => '2027-02-01',
        'estremi_titolo' => 'atto notaio Bruni, rep. 8', 'pertinenze' => [], 'ordinaria_dopo_atto' => \App\Models\Gestionale\Subentro::ORDINARIA_ALL_USUFRUTTUARIO, 'voci_da_tenere' => [],
        'ho_letto' => true, 'nota_cancello' => 'Atto letto, il pannello pure',
    ])->assertSessionHasNoErrors()->assertRedirect();
    expect(DB::table('conto_tabella_ripartizioni')->where('conto_tabella_millesimale_id', $s['ctm'])->pluck('soggetto')->all())->toBe(['usufruttuario']);

    $soggetto = fn (int $voce, int $gestione) => collect(\App\Services\Gestionale\MillesimiDellEsercizio::per($s['e26']->fresh(), $gestione)->legami([$voce])[$voce] ?? [])
        ->flatMap(fn ($l) => collect($l->ripartizioni)->pluck('soggetto'))->unique()->values()->all();
    expect($soggetto((int) $s['voce']->id, (int) $s['g']->id))->toBe(['usufruttuario'])
        ->and($soggetto((int) $luce->id, (int) $s['ordinaria']->id))->toBe(['proprietario']);

    $this->travelTo('2027-05-10 10:00:00');
    $letto = (new ConsuntivoPerPersona())->perEsercizio($s['e27']->fresh());
    $unita = $letto['persone'][$s['g']->id];
    $totale = fn (string $chi) => array_sum(array_map(fn ($r) => (int) $r['a'], $unita[$s['persone'][$chi]->id] ?? []));
    expect($totale('rossi'))->toBe(300000)->and($totale('verdi'))->toBe(0)->and($totale('bianchi'))->toBe(300000);
});

it('con il piano già emesso (Coda 1030) la voce resta sul «Proprietario» e il consuntivo segue il passaggio: con la riserva niente a Verdi, con l\'usufrutto costituito i suoi 74 giorni', function (string $tipo) {
    $s = bscBase($this);
    lcdEmetti($this, $s, [1, 2, 3, 4, 5, 6], '2026-10-10');
    bscTermina($s, '2026');
    $this->travelTo('2027-02-05 10:00:00');
    $s['persone']['verdi'] = bstPersona($s['c'], 'verdi', $s['seq']);
    $this->actingAs($this->user)->post(route('admin.gestionale.immobili.passaggi.store', [$s['c'], $s['immobili']['A']]), [
        'riga_uscente_id' => $s['righe']['rossi'], 'anagrafica_entrante_id' => $s['persone']['verdi']->id, 'decorrenza' => '2027-02-01', 'quota' => 100, 'copia_autentica' => true,
        'copia_autentica_il' => '2027-02-01', 'estremi_titolo' => 'atto notaio Bruni, rep. 9', 'pertinenze' => [], 'voci_da_tenere' => [],
        'ordinaria_dopo_atto' => \App\Models\Gestionale\Subentro::ORDINARIA_ALL_USUFRUTTUARIO, 'ho_letto' => true, 'nota_cancello' => 'Atto letto, il pannello pure',
    ] + ($tipo === 'riserva' ? ['tipo' => 'vendita', 'sottotipo' => 'riserva_usufrutto', 'tipologia' => 'nuda_proprietario'] : ['tipo' => 'usufrutto', 'sottotipo' => 'costituzione', 'tipologia' => 'usufruttuario']))
        ->assertSessionHasNoErrors()->assertRedirect();
    expect(DB::table('conto_tabella_ripartizioni')->where('conto_tabella_millesimale_id', $s['ctm'])->pluck('soggetto')->all())->toBe(['proprietario']);

    $this->travelTo('2027-05-10 10:00:00');
    $letto = (new ConsuntivoPerPersona())->perEsercizio($s['e27']->fresh());
    // La stagione è di 183 giorni, 74 dal 1° febbraio: 3.000,00 × 74/183 = 1.213,11. Le rate dell'interno A sono € 3.000,00, quanto le spese: nessun conguaglio.
    $verdi = $tipo === 'riserva' ? 0 : 121311;
    expect(bstRiga($letto, $s, 'verdi'))->toMatchArray(['a' => $verdi, 'coppie' => $verdi, 'conguaglio' => 0])
        ->and(bstRiga($letto, $s, 'rossi'))->toMatchArray(['a' => 300000 - $verdi, 'conguaglio' => 0]);
})->with(['riserva', 'costituzione']);

it('M4 — una spesa personale di Rossi di € 100,00 nel 2026 e la vendita a Verdi dal 01/01/2027: 2026 € 100,00 a Rossi, 2027 nessuna in più; la somma dei due anni è € 100,00', function () {
    $s = bscBase($this);
    bstSpesaPersonale($s, $s['e26'], 10000, '2026-11-10');
    $this->travelTo('2026-12-20 10:00:00');
    $a = (new ConsuntivoPerPersona())->perEsercizio($s['e26']->fresh());
    $this->travelTo('2027-01-03 10:00:00');
    bscTermina($s, '2026');
    bstVendita($this, $s, 'verdi', '2027-01-01');
    $this->travelTo('2027-05-10 10:00:00');
    $b = (new ConsuntivoPerPersona())->perEsercizio($s['e27']->fresh());

    // A mano. La spesa è scritta il 10/11/2026, quando Rossi era titolare dell'unità A: tocca a lui, € 100,00, nell'anno in cui è scritta (il 2026, dove il conguaglio
    // della stagione in corso sono le sole spese personali). Nel 2027, stagione finita, non si riporta: € 0,00. Somma dei due anni € 100,00, non 200,00.
    $personali = fn (array $letto, string $chi) => (int) bstRiga($letto, $s, $chi)['personali'] + (int) (bstRiga($letto, $s, $chi)['personali']);
    expect(bstRiga($a, $s, 'rossi')['personali'])->toBe(10000)
        ->and(bstRiga($a, $s, 'rossi')['conguaglio'])->toBe(10000)
        ->and(bstRiga($b, $s, 'rossi')['personali'])->toBe(0)
        ->and(bstRiga($b, $s, 'verdi')['personali'])->toBe(0)
        ->and(bstRiga($a, $s, 'rossi')['personali'] + bstRiga($b, $s, 'rossi')['personali'] + bstRiga($b, $s, 'verdi')['personali'] + bstRiga($b, $s, 'bianchi')['personali'])->toBe(10000);
});

it('punto C — un inquilino che cambia a dicembre 2026, il conguaglio è del 2027: il cambio è nel periodo della stagione, anche se è fuori dal 2027', function () {
    $s = bscBase($this);
    bscTermina($s, '2026');
    // Verdi inquilino dell'unità B dal 01/12/2026 al 31/12/2026, poi Neri dal 01/01/2027 (il cambio d'inquilino, fuori dall'esercizio 2027).
    DB::table('conto_tabella_ripartizioni')->where('conto_tabella_millesimale_id', $s['ctm'])->update(['percentuale' => 70]);
    DB::table('conto_tabella_ripartizioni')->insert(['conto_tabella_millesimale_id' => $s['ctm'], 'soggetto' => 'inquilino', 'percentuale' => 30, 'created_at' => now(), 'updated_at' => now()]);
    $verdi = bstPersona($s['c'], 'verdi', $s['seq']);
    DB::table('anagrafica_immobile')->insert(['anagrafica_id' => $verdi->id, 'immobile_id' => $s['immobili']['B']->id, 'tipologia' => 'inquilino', 'quota' => 100, 'attivo' => true,
        'data_inizio' => '2026-11-01', 'data_fine' => '2026-12-15', 'created_at' => now(), 'updated_at' => now()]);
    $this->travelTo('2027-05-10 10:00:00');
    $c = new ConsuntivoPerPersona();
    $cambiano = $c->unitaCheCambiano($s['e27']->fresh());
    $finestra = $s['e27']->fresh()->replicate();
    $finestra->id = $s['e27']->id;
    $finestra->exists = true;
    $finestra->data_inizio = '2026-10-15';
    $finestra->data_fine = '2027-04-15';

    // Con l'esercizio da solo il cambio del 15/12/2026 non si vede; con il periodo della stagione sì, ed è quello che il conguaglio del 2027 guarda.
    expect($cambiano)->toBe([])->and(array_keys($c->unitaCheCambiano($finestra)))->toBe([$s['immobili']['B']->id]);
    $letto = $c->perEsercizio($s['e27']->fresh());
    expect($letto['gestioni'][$s['g']->id]['conduttori_senza_rate'][$s['immobili']['B']->id][$verdi->id]['giorni'])->toBe(45);
});

it('diviso_su, divisioni e motivi della gestione sono la somma degli anni: la stessa voce nei due anni fa € 6.000,00, non € 1.800,00', function () {
    $s = bscBase($this);
    bscTermina($s, '2026');
    $this->travelTo('2027-05-10 10:00:00');
    $letto = (new ConsuntivoPerPersona())->perEsercizio($s['e27']->fresh());
    $g = $letto['gestioni'][$s['g']->id];

    expect(array_sum($g['diviso_su'][$s['voce']->id]))->toBe(600000)
        ->and($g['divisioni'][$s['voce']->id])->toBe(2)
        ->and(array_sum($g['uscite']))->toBe(600000)
        ->and(array_keys($g['anni'][$s['e26']->id]))->toEqual(['nome', 'persone', 'uscite', 'divisioni', 'letture', 'competenze_scritte', 'per_tabella'])
        ->and($g['anni'][$s['e26']->id]['divisioni'][$s['voce']->id])->toBe(1);
});
