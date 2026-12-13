<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Models\Esercizio;
use App\Models\Gestionale\ChiusuraEsercizio;
use App\Services\Gestionale\Debiti\FascicoloLegale;
use App\Services\Gestionale\Esercizi\ApprovazioneDellEsercizio;
use App\Services\Gestionale\Esercizi\ChiusuraDellEsercizio;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__ . '/Beta3_113ChiusuraScenario.php';

/**
 * «Approva il 2026», le prove dopo la prova a video (1.13.0-beta.3, tappa 5): le schede «Da decidere» con il riparto «non detto», e il risultato dell'anno
 * che dice le stesse cifre in «Controlli», in «Conferma» e nel giornale dopo il clic.
 */

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->user = be52Utente();
});

afterEach(fn () => \Illuminate\Support\Carbon::setTestNow());

/** Una gestione finita a sé, senza piano, con una spesa divisa come l'ordinaria. */
function rirGestioneFinita(array $s, int $spesa, string $nome = 'Tetto 2026'): void
{
    $g = \App\Models\Gestione::factory()->create(['condominio_id' => $s['c']->id, 'nome' => $nome, 'tipo' => 'ordinaria', 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31']);
    legaAEsercizio($s['e'], $g->id);
    $pc = \App\Models\Gestionale\PianoConto::create(['condominio_id' => $s['c']->id, 'gestione_id' => $g->id, 'nome' => 'PC tetto']);
    $voce = \App\Models\Gestionale\Conto::create(['piano_conto_id' => $pc->id, 'nome' => 'Lavori', 'tipo' => 'spesa', 'natura_spesa' => 'ordinaria', 'importo' => 0]);
    $ctm = DB::table('conto_tabella_millesimale')->insertGetId(['conto_id' => $voce->id, 'tabella_id' => DB::table('conto_tabella_millesimale')->where('conto_id', $s['voce']->id)->value('tabella_id'),
        'coefficiente' => 100, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('conto_tabella_ripartizioni')->insert(['conto_tabella_millesimale_id' => $ctm, 'soggetto' => 'proprietario', 'percentuale' => 100, 'created_at' => now(), 'updated_at' => now()]);
    bstSpesa(['g' => $g] + $s, $s['e'], $spesa, '2026-12-10', null, $voce);
}

/** Il caso della prova a video, ridotto: una rata mai emessa, una gestione finita, una spesa registrata dopo la versione. */
function rirCaso($test, ?bool $riparto): array
{
    $s = chiCaso($test, ['versione' => false, 'emesse' => [1, 2, 3], 'pagate' => ['bianchi' => [1 => 30000, 2 => 30000, 3 => 30000], 'rossi' => [1 => 30000, 2 => 30000, 3 => 30000]],
        'prima_di_terminare' => fn (array $s) => rirGestioneFinita($s, 24000)]);
    cdpVersione($s['e26']->fresh(), ['riparto_approvato' => $riparto]);
    bstSpesa($s, $s['e26'], 30000, '2026-12-20');

    return $s;
}

function rirScelte(array $s, array $altre = []): array
{
    $tetto = \App\Models\Gestione::where('nome', 'Tetto 2026')->value('id');

    return chiScelte(['gestioni' => [$tetto => 'ordinaria']] + $altre);
}

function rirPagina($test, array $s, array $scelte): array
{
    $r = $test->actingAs($test->user)->get(route('admin.gestionale.esercizi.approvazione', ['condominio' => $s['c']->id, 'esercizio' => $s['e26']->id]) . '?' . http_build_query(['scelte' => json_encode($scelte)]));
    $r->assertOk();

    return $r->viewData('page')['props'];
}

/** Il risultato dell'anno per gestione, in centesimi, com'è nei «Controlli» (la riga) e nella «Conferma». */
function rirCifre(array $p): array
{
    $riga = collect($p['controlli'])->firstWhere('chiave', 'risultato_dell_anno');

    return ['controlli' => $riga['frase'] ?? null, 'conferma' => array_map(fn (array $r) => [$r['gestione'], $r['importo'], $r['frase']], $p['conferma']['risultato'])];
}

it('con il riparto «non detto» e nessuna scelta le schede si mostrano subito, con le cifre di «riporta»; con «aspetta» spariscono', function () {
    $s = rirCaso($this, null);
    $p = rirPagina($this, $s, []);

    $chiavi = array_column($p['decidere']['carte'], 'chiave');
    expect($chiavi[0])->toBe('riparto')->and($chiavi)->toContain('rate_mai_emesse')->and($chiavi)->toContain('gestione')
        ->and($p['decidere']['carte'][0]['avviso'])->toBe(FascicoloLegale::FRASE_RIPARTO_NON_DETTO)
        ->and($p['decidere']['carte'][0]['persone'])->toBe(2)->and($p['decidere']['carte'][0]['netto'])->toBeInt()
        ->and(array_column($p['passi'], 'chiave'))->toContain('decidere')->and($p['conferma']['rinviato'])->toBeFalse();

    $aspetta = rirPagina($this, $s, ['riparto' => 'aspetta']);
    expect(array_column($aspetta['decidere']['carte'], 'chiave'))->toBe(['riparto'])->and($aspetta['conferma']['rinviato'])->toBeTrue();

    $riporta = rirPagina($this, $s, ['riparto' => 'riporta']);
    expect(array_column($riporta['decidere']['carte'], 'chiave'))->toBe($chiavi)->and($riporta['decidere']['carte'][0]['da_scegliere'])->toBeFalse();
});

it('il risultato dell\'anno dice le stesse cifre prima della scelta, dopo «Riporta il conguaglio», nel giornale dopo il clic e con il riparto «sì»', function () {
    $s = rirCaso($this, null);
    $prima = rirCifre(rirPagina($this, $s, []));
    $dopo = rirCifre(rirPagina($this, $s, rirScelte($s, ['riparto' => 'riporta'])));
    $chiusura = ChiusuraDellEsercizio::approva($s['c'], $s['e26']->fresh(), rirScelte($s, ['riparto' => 'riporta']), $this->user);
    $scritto = array_map(fn (array $r) => [$r['gestione'], $r['importo'], $r['cause']], $chiusura->fresh()->righe['risultato']);

    $si = rirCaso($this, true);
    $conSi = rirCifre(rirPagina($this, $si, rirScelte($si)));

    $atteso = [['Ordinaria 2026', -30000, 'Ordinaria 2026: registrazioni cambiate dopo la versione approvata − € 300,00']];
    expect($prima['conferma'])->toBe($atteso)->and($dopo['conferma'])->toBe($atteso)->and($conSi['conferma'])->toBe($atteso)
        ->and($prima['controlli'])->toBe($dopo['controlli'])->and($dopo['controlli'])->toBe($conSi['controlli'])
        ->and($dopo['controlli'])->toBe('Fra le quote e i costi dell\'anno restano − € 300,00 (Ordinaria 2026: registrazioni cambiate dopo la versione approvata − € 300,00).')
        ->and(json_encode($dopo))->not->toContain('altro, non spiegato')
        // Il giornale dopo il clic dice lo stesso: il risultato di € 300,00 sull'ordinaria, e niente sulla gestione finita.
        ->and($scritto)->toBe([['Ordinaria 2026', -30000, ['dopo_la_versione' => -30000]]])
        ->and(collect(gdcScritture($s['c']->id))->filter(fn ($x) => str_contains($x['causale'], 'risultato dell\'anno'))->map(fn ($x) => $x['righe'])->values()->all())
        ->toBe([[['gestione_rate', null, -30000], ['passate_gestioni', null, 30000]]]);
});

it('con «Aspetta il riparto» il risultato dell\'anno è lo stesso, e il clic lo scrive uguale', function () {
    $s = rirCaso($this, null);
    $p = rirCifre(rirPagina($this, $s, rirScelte($s, ['riparto' => 'aspetta'])));
    $chiusura = ChiusuraDellEsercizio::approva($s['c'], $s['e26']->fresh(), rirScelte($s, ['riparto' => 'aspetta']), $this->user);

    expect($p['conferma'])->toBe([['Ordinaria 2026', -30000, 'Ordinaria 2026: registrazioni cambiate dopo la versione approvata − € 300,00']])
        ->and($chiusura->stato)->toBe(ChiusuraEsercizio::RIPORTO_RINVIATO)->and(array_map(fn (array $r) => $r['importo'], $chiusura->fresh()->righe['risultato']))->toBe([-30000]);
});

it('«Vincoli e casse fondo» di un esercizio finito è un «Per sapere» con una frase sola, e apre il cassetto dei controlli come gli altri; gli altri controlli restano «Da guardare»', function () {
    $r8 = ['id' => 'R8', 'nome' => 'Vincoli e casse fondo', 'breve' => 'per un esercizio finito il confronto non si fa', 'esito' => 'segnalazione', 'nota' => 'Un paragrafo lungo che non serve qui.'];
    $riga = ApprovazioneDellEsercizio::delControllo($r8, '/controlli');
    expect($riga['livello'])->toBe('per_sapere')->and($riga['dettaglio'])->toBeNull()->and($riga['frase'])->toBe('Vincoli e casse fondo: per un esercizio finito il confronto non si fa')
        ->and($riga['collegamento'])->toBe(['etichetta' => 'Apri i controlli', 'href' => '/controlli'])->and($riga['cassetto'])->toBe('controllo:R8');

    $altro = ApprovazioneDellEsercizio::delControllo(['id' => 'R6', 'nome' => 'Quadratura patrimoniale', 'breve' => null, 'esito' => 'non_quadra', 'nota' => 'Guarda.'] , '/controlli');
    expect($altro['livello'])->toBe('da_guardare')->and($altro['dettaglio'])->toBe('Guarda.');
});

it('finché la scelta della gestione finita manca la conferma non dice dove va il conguaglio', function () {
    $s = rirCaso($this, true);
    $senza = rirPagina($this, $s, chiScelte());
    $con = rirPagina($this, $s, rirScelte($s));
    expect($senza['conferma']['gestioni_finite'][0]['dove'])->toBeNull()->and($con['conferma']['gestioni_finite'][0]['dove'])->toBe('sull\'ordinaria «Ordinaria 2026»');
});
