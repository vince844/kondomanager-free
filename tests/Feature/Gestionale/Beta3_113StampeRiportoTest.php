<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Models\Gestionale\ChiusuraEsercizio;
use App\Models\Saldo;
use App\Services\Gestionale\Esercizi\StampaDelRiporto;
use App\Services\Gestionale\VersioniDelRendiconto;

require_once __DIR__ . '/Beta3_113ChiusuraScenario.php';

/**
 * La stampa del riporto: una pagina per condòmino, con le cifre che il riporto ha scritto. Ogni prova confronta, persona per persona, il conguaglio della
 * pagina con quello della versione approvata e il «Passa» con il saldo scritto.
 */

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    // Le stampe che il clic conserva vanno in un disco finto, non nell'archivio vero.
    \Illuminate\Support\Facades\Storage::fake('local');
    $this->user = be52Utente();
});

afterEach(fn () => \Illuminate\Support\Carbon::setTestNow());

/** Le pagine di un PDF, contate con FPDI (la libreria che mPDF porta con sé). */
function strPagine(string $pdf): int
{
    return (new \Mpdf\Mpdf(['tempDir' => storage_path('framework/cache/mpdf')]))->setSourceFile(\setasign\Fpdi\PdfParser\StreamReader::createByString($pdf));
}

/** @return array<string, array<string,mixed>> le voci della stampa, per nome */
function strDati(ChiusuraEsercizio $c, string $chi = 'tutte'): array
{
    $voci = [];
    foreach (StampaDelRiporto::dati($c->fresh(), StampaDelRiporto::persone($c->fresh(), $chi)) as $v) {
        $voci[$v['nome']] = $v;
    }

    return $voci;
}

/** Il conguaglio approvato di una persona, sommato sulle sue righe della versione. */
function strApprovato(ChiusuraEsercizio $c, int $persona): int
{
    $l = VersioniDelRendiconto::perLaChiusura($c->esercizio()->first())['conguaglio'];

    return (int) collect($l['righe'])->where('anagrafica_id', $persona)->sum('conguaglio');
}

/** Per ogni persona della stampa: il conguaglio è quello approvato e «Passa» è la somma dei saldi scritti dalla chiusura. */
function strCoincide(ChiusuraEsercizio $c): void
{
    foreach (strDati($c) as $v) {
        $saldi = (int) Saldo::where('chiusura_id', $c->id)->where('anagrafica_id', $v['anagrafica_id'])->sum('saldo_iniziale');
        expect($v['passa'])->toBe($saldi, $v['nome'] . ': passa')->and($v['conguaglio'])->toBe(strApprovato($c, $v['anagrafica_id']), $v['nome'] . ': conguaglio');
    }
}

/** Le righe di una sezione, come «testo => importo». */
function strRighe(array $sezione): array
{
    $esito = [];
    foreach ($sezione['righe'] as $r) {
        $esito[$r['testo']] = $r['importo'];
    }

    return $esito;
}

it('«Vanno nel saldo»: Bianchi passa € 300,00 con la rata 4, Rossi € 100,00, e le cifre coincidono con il conguaglio e con i saldi', function () {
    $s = chiCaso($this);
    $c = chiApprova($this, $s);
    $d = strDati($c);

    expect(array_keys($d))->toBe(['Bianchi', 'Rossi'])->and($d['Bianchi'])->toMatchArray(['passa' => 30000, 'conguaglio' => 10000, 'restano_cents' => 0, 'restano' => null, 'nessuna' => false])
        ->and($d['Rossi'])->toMatchArray(['passa' => 10000, 'conguaglio' => 10000, 'restano' => null]);
    strCoincide($c);
    $sez = $d['Bianchi']['sezioni'][0];
    expect($sez['titolo'])->toBe('Int. 1 · Ordinaria 2026')->and($sez['ruolo'])->toBe('proprietario')
        ->and(strRighe($sez))->toBe(['Le sue spese del 2026, dal rendiconto approvato' => 130000, '− Le rate del 2026' => 120000, '= Conguaglio approvato' => 10000,
            '+ Rata 4 del 2026, scaduta il 05/06/2026, non pagata' => 20000, '= Passa nel 2027' => 30000])
        // Nessun piano ha preso il saldo: la rata del nuovo anno non si inventa.
        ->and($d['Bianchi']['quando'])->toBe(['etichetta' => 'Quando si versa', 'valore' => 'con le rate del 2027', 'sotto' => null])
        ->and($d['Bianchi']['in_fondo'])->toContain('con una rata del 2027: lo studio le dirà quale.')
        ->and($d['Bianchi']['da_dove'])->toBe(['rendiconto' => '2026', 'approvato_il' => '10/02/2027'])
        ->and($d['Bianchi']['come_leggere'])->toContain('come un saldo solo');
});

it('«Restano sulle rate»: passa solo il conguaglio, e la pagina dice che cosa resta da pagare e quanto deve in tutto', function () {
    $s = chiCaso($this);
    $c = chiApprova($this, $s, ['rate_non_pagate' => ChiusuraEsercizio::RESTANO]);
    $d = strDati($c);

    expect($d['Bianchi'])->toMatchArray(['passa' => 10000, 'conguaglio' => 10000, 'restano_cents' => 20000])
        ->and($d['Bianchi']['restano']['frase'])->toBe('Resta da pagare sul piano del 2026: rata 4, scaduta il 05/06/2026, € 200,00. In tutto deve ancora € 300,00.')
        ->and($d['Bianchi']['restano']['in_tutto'])->toBe(30000)->and($d['Bianchi']['come_leggere'])->toContain('che restano sul loro piano')
        ->and(strRighe($d['Bianchi']['sezioni'][0]))->not->toHaveKey('+ Rata 4 del 2026, scaduta il 05/06/2026, non pagata')->and($d['Rossi']['restano'])->toBeNull();
    strCoincide($c);
    // Chi ha qualcosa che passa o una rata ancora da pagare, e chi è a debito in tutto.
    expect(StampaDelRiporto::persone($c, 'a_debito'))->toHaveCount(2)->and(StampaDelRiporto::persone($c, 'a_credito'))->toBe([]);
});

/** Bianchi versa € 400,00 sulla rata 3, che è di € 300,00, e non paga la rata 4: i € 100,00 in più restano un credito sulla rata 3 (Coda 1086). */
function strConUnCredito($test): array
{
    return chiCaso($test, ['pagate' => ['bianchi' => [1 => 30000, 2 => 30000], 'rossi' => [1 => 30000, 2 => 30000, 3 => 30000, 4 => 30000]],
        'prima_di_terminare' => fn (array $s) => lcdIncassa($test, $s, 'bianchi', [lcdQuota($s, 'bianchi', 3) => 30000], '2026-12-10', 10000)]);
}

it('la parte versata in più su una rata resta un credito lì: la pagina la dice accanto a ciò che passa, e il totale è quello dell\'estratto', function (string $scelta, int $passa, ?string $restano) {
    $s = strConUnCredito($this);
    expect(chiResta($s, 'bianchi', 3))->toBe(-10000)->and(chiResta($s, 'bianchi', 4))->toBe(30000);
    $c = chiApprova($this, $s, ['rate_non_pagate' => $scelta]);
    $d = strDati($c);

    // La cifra che passa non cambia: il credito è una riga in più, e «in tutto» lo conta.
    expect($d['Bianchi'])->toMatchArray(['passa' => $passa, 'conguaglio' => 10000, 'credito_cents' => 10000])
        ->and($d['Bianchi']['credito'])->toBe('Ha ancora un credito di € 100,00 sulla rata 3 del 2026: non è in ciò che passa nel 2027. In tutto deve ancora € 300,00.')
        ->and($d['Bianchi']['restano']['frase'] ?? null)->toBe($restano)->and($d['Rossi']['credito'])->toBeNull();
    strCoincide($c);
    expect(chiSaldi($s, 'bianchi'))->toBe([$passa])->and(lcdEstratto($this, $s, 'bianchi'))->toBe(30000);
    // La riga è anche sul foglio stampato.
    $foglio = null;
    \Illuminate\Support\Facades\View::composer(StampaDelRiporto::VISTA, function ($vista) use (&$foglio) { $foglio = $vista; });
    StampaDelRiporto::pdf($c->fresh(), [$s['persone']['bianchi']->id]);
    expect(html_entity_decode((string) $foglio?->render()))->toContain('Ha ancora un credito di');
})->with([
    'vanno nel saldo' => [ChiusuraEsercizio::NEL_SALDO, 40000, null],
    'restano sulle rate' => [ChiusuraEsercizio::RESTANO, 10000, 'Resta da pagare sul piano del 2026: rata 4, scaduta il 05/06/2026, € 300,00.'],
]);

it('il passo «Rate non pagate» dice prima della scelta che il credito resta sulla sua rata', function () {
    $s = strConUnCredito($this);
    $this->withoutVite();
    $rate = $this->actingAs($this->user)->get(route('admin.gestionale.esercizi.approvazione', [$s['c'], $s['e26']]))->assertOk()->viewData('page')['props']['rate_non_pagate'];

    expect($rate['totale'])->toBe(30000)->and($rate['crediti'])
        ->toBe('Una di queste persone ha anche un credito su una rata del 2026: Bianchi, € 100,00 sulla rata 3. Il credito resta su quella rata e non entra nel saldo.');
});

it('le rate mai emesse: una riga «mai chieste» prima del totale, e il saldo è il conguaglio più la rata', function () {
    $s = chiCaso($this, ['emesse' => [1, 2, 3], 'pagate' => ['bianchi' => [1 => 30000, 2 => 30000, 3 => 30000], 'rossi' => [1 => 30000, 2 => 30000, 3 => 30000]]]);
    $c = chiApprova($this, $s);
    $d = strDati($c);

    expect($d['Bianchi']['passa'])->toBe(40000)->and(strRighe($d['Bianchi']['sezioni'][0]))->toHaveKey('+ Rate del 2026 mai chieste', 30000)
        ->and(array_key_last(strRighe($d['Bianchi']['sezioni'][0])))->toBe('= Passa nel 2027');
    strCoincide($c);
});

it('un credito: «a suo credito», e il filtro «a credito» lo trova', function () {
    $s = chiCaso($this, ['spesa' => 220000]);
    $c = chiApprova($this, $s);
    $d = strDati($c);

    expect($d['Rossi']['passa'])->toBeLessThan(0)->and(StampaDelRiporto::persone($c, 'a_credito'))->toBe([$s['persone']['rossi']->id]);
    strCoincide($c);
    $pdf = StampaDelRiporto::pdf($c, StampaDelRiporto::persone($c, 'a_credito'));
    expect(substr($pdf, 0, 5))->toBe('%PDF-')->and(strPagine($pdf))->toBe(1);
});

it('una persona a € 0,00 ha la sua pagina: «non passa niente»', function () {
    $s = chiCaso($this, ['spesa' => 240000, 'pagate' => ['bianchi' => [1 => 30000, 2 => 30000, 3 => 30000, 4 => 30000], 'rossi' => [1 => 30000, 2 => 30000, 3 => 30000, 4 => 30000]]]);
    $c = chiApprova($this, $s);
    $d = strDati($c);

    expect($d['Bianchi'])->toMatchArray(['passa' => 0, 'nessuna' => true, 'quando' => null, 'in_fondo' => null])
        // Senza niente che passa non c'è nessuno nel filtro di partenza, e tutte le pagine sono due.
        ->and(StampaDelRiporto::persone($c, 'con_riporto'))->toBe([])->and(StampaDelRiporto::persone($c, 'tutte'))->toHaveCount(2);
    expect(strPagine(StampaDelRiporto::pdf($c, StampaDelRiporto::persone($c, 'tutte'))))->toBe(2);
});

it('il PDF ha una pagina per persona, nell\'ordine dato, e un id che non c\'è non c\'è', function () {
    $s = chiCaso($this);
    $c = chiApprova($this, $s);
    $tutte = StampaDelRiporto::persone($c, 'tutte');

    expect($tutte)->toBe([$s['persone']['bianchi']->id, $s['persone']['rossi']->id])
        ->and(strPagine(StampaDelRiporto::pdf($c, $tutte)))->toBe(2)->and(strPagine(StampaDelRiporto::pdf($c, [$tutte[1]])))->toBe(1)
        ->and(array_column(StampaDelRiporto::dati($c, [$tutte[1], $tutte[0], 999999]), 'nome'))->toBe(['Rossi', 'Bianchi']);
});

it('il saldo preso da un piano dice la rata e la scadenza', function () {
    $s = chiCaso($this);
    $c = chiApprova($this, $s);
    $bianchi = $s['persone']['bianchi']->id;
    $saldo = Saldo::where('chiusura_id', $c->id)->where('anagrafica_id', $bianchi)->firstOrFail();
    // Un piano del 2027 con due rate: la persona ha la rata zero che porta il saldo, scritta come la scrive la generazione delle rate.
    $piano = \App\Models\Gestionale\PianoRate::create(['gestione_id' => $s['g']->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $s['e27']->id, 'nome' => 'Saldi 2026', 'stato' => 'approvato',
        'tipo' => 'ordinario', 'numero_rate' => 1, 'giorno_scadenza' => 31, 'data_prima_scadenza' => '2027-05-31', 'metodo_distribuzione' => 'prima_rata', 'applica_saldi' => true]);
    $rata = DB::table('rate')->insertGetId(['piano_rate_id' => $piano->id, 'numero_rata' => 1, 'data_scadenza' => '2027-05-31', 'descrizione' => 'Rata 1', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('rate_quote')->insert(['rata_id' => $rata, 'anagrafica_id' => $bianchi, 'immobile_id' => $s['immobili']['1']->id, 'importo' => 30000, 'importo_pagato' => 0, 'stato' => 'da_pagare',
        'tipo' => 'ordinaria', 'regole_calcolo' => json_encode(['dettagli_saldo' => ['saldo_origine_id' => $saldo->id], 'parametri' => ['numero_rata' => 1]]), 'created_at' => now(), 'updated_at' => now()]);
    $saldo->update(['piano_rate_id' => $piano->id]);
    $d = strDati($c);

    expect($d['Bianchi']['quando'])->toBe(['etichetta' => 'Quando si versa', 'valore' => 'entro il 31/05/2027', 'sotto' => 'rata 1 del piano «Saldi 2026»'])
        ->and($d['Bianchi']['in_fondo'])->toContain('con rata 1 del piano «Saldi 2026», entro il 31/05/2027')
        // Rossi non ha un piano: la rata non si inventa.
        ->and($d['Rossi']['quando']['valore'])->toBe('con le rate del 2027');
});

it('con due saldi dalla chiusura e un piano che ne prende uno solo, la rata non si dice: «con le rate del 2027»', function () {
    $s = chiCaso($this);
    $c = chiApprova($this, $s);
    $bianchi = $s['persone']['bianchi']->id;
    $saldo = Saldo::where('chiusura_id', $c->id)->where('anagrafica_id', $bianchi)->firstOrFail();
    $piano = \App\Models\Gestionale\PianoRate::create(['gestione_id' => $s['g']->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $s['e27']->id, 'nome' => 'Saldi 2026', 'stato' => 'approvato',
        'tipo' => 'ordinario', 'numero_rate' => 1, 'giorno_scadenza' => 31, 'data_prima_scadenza' => '2027-05-31', 'metodo_distribuzione' => 'prima_rata', 'applica_saldi' => true]);
    $rata = DB::table('rate')->insertGetId(['piano_rate_id' => $piano->id, 'numero_rata' => 1, 'data_scadenza' => '2027-05-31', 'descrizione' => 'Rata 1', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('rate_quote')->insert(['rata_id' => $rata, 'anagrafica_id' => $bianchi, 'immobile_id' => $s['immobili']['1']->id, 'importo' => 30000, 'importo_pagato' => 0, 'stato' => 'da_pagare',
        'tipo' => 'ordinaria', 'regole_calcolo' => json_encode(['dettagli_saldo' => ['saldo_origine_id' => $saldo->id], 'parametri' => ['numero_rata' => 1]]), 'created_at' => now(), 'updated_at' => now()]);
    $saldo->update(['piano_rate_id' => $piano->id]);
    // Un secondo saldo della stessa chiusura (un'altra gestione, per esempio il riscaldamento) che il piano non ha preso.
    $altro = $saldo->replicate();
    $altro->fill(['piano_rate_id' => null, 'saldo_iniziale' => 15000])->save();
    $altro->forceFill(['chiusura_id' => $c->id])->save();
    $d = strDati($c);

    expect($d['Bianchi']['quando']['valore'])->toBe('con le rate del 2027')->and($d['Bianchi']['in_fondo'])->not->toContain('rata 1 del piano');
});

it('un saldo del nuovo esercizio che non viene dal riporto è nel § «Nel 2027», con da dove parte', function () {
    $s = chiCaso($this);
    $c = chiApprova($this, $s);
    Saldo::create(['esercizio_id' => $s['e27']->id, 'condominio_id' => $s['c']->id, 'anagrafica_id' => $s['persone']['bianchi']->id, 'immobile_id' => $s['immobili']['1']->id,
        'gestione_id' => $s['g']->id, 'saldo_iniziale' => -5000, 'descrizione' => 'Acconto', 'origine' => 'manuale']);
    $d = strDati($c);

    expect($d['Bianchi']['nel_nuovo']['parte_da'])->toBe(25000)->and(array_column($d['Bianchi']['nel_nuovo']['righe'], 'importo'))->toBe([30000, -5000])
        ->and($d['Rossi']['nel_nuovo'])->toBeNull();
});
