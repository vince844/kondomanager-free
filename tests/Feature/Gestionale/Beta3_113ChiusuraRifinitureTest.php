<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Exceptions\Gestionale\ChiusuraRifiutataException;
use App\Models\Esercizio;
use App\Models\Gestionale\ChiusuraEsercizio;
use App\Models\Gestionale\RendicontoVersione;
use App\Services\Gestionale\Debiti\FascicoloLegale;
use App\Services\Gestionale\Esercizi\ApprovazioneDellEsercizio;
use App\Services\Gestionale\Esercizi\ChiusuraDellEsercizio;
use App\Services\Gestionale\Esercizi\ProspettoChiusuraApertura;
use App\Services\Gestionale\Esercizi\StatoDelConguaglio;
use App\Services\Gestionale\Esercizi\StradaDellaChiusura;
use App\Services\Gestionale\InvioDeiFogli;
use App\Services\Gestionale\ParoleDelConguaglio;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

require_once __DIR__ . '/Beta3_113ChiusuraScenario.php';
require_once __DIR__ . '/FascicoloLegaleScenario.php';

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Le rifiniture della chiusura (1.13.0-beta.3, tappa 5): il riparto approvato dopo «Il verbale non lo dice» si registra anche da bloccato (1313 (3)); le parole
 * prima del clic con il riparto «no»; le date e l'anno della frase «portato»; le spese «da altre gestioni» nel prospetto; il segno del risultato dell'anno.
 */

beforeEach(function () {
    $this->user = be52Utente();
    $this->withoutVite();
    Event::fake([\App\Events\Gestionale\FatturaRegistrata::class]);
});

afterEach(fn () => \Illuminate\Support\Carbon::setTestNow());

function crtVersione(array $s, array $attributi): void
{
    DB::table('rendiconto_versioni')->where('esercizio_id', $s['e26']->id)->where('stato', 'approvata')->update($attributi);
}

it('il riparto approvato dopo «il verbale non lo dice» e «Riporta» ha il suo gesto nella strada, e si registra anche da bloccato', function () {
    $s = chiCaso($this);
    crtVersione($s, ['riparto_approvato' => null]);
    chiApprova($this, $s, ['riparto' => ChiusuraDellEsercizio::RIPARTA]);

    $strada = StradaDellaChiusura::per($s['c']->fresh());
    expect(array_column($strada['secondarie'], 'chiave'))->toBe(['riparto', 'stampa_riporto', 'rifai', 'annulla'])
        ->and($strada['secondarie'][0]['etichetta'])->toBe('Registra l\'approvazione del riparto');

    // Dopo il blocco la strada non c'è più, ma il gesto passa lo stesso: data e verbale, nessuna cifra.
    $this->travelTo('2027-04-01 10:00:00');
    ChiusuraDellEsercizio::blocca($s['c'], $s['e26']->fresh(), $this->user);
    $saldi = chiSaldi($s, 'bianchi');
    $this->travelTo('2028-03-20 10:00:00');
    $v = ChiusuraDellEsercizio::approvaIlRiparto($s['c'], $s['e26']->fresh(), ['data_delibera' => '2028-03-15', 'numero_verbale' => '1/2028'], $this->user);

    expect($v->riparto_approvato)->toBeTrue()->and($v->data_delibera_riparto->format('Y-m-d'))->toBe('2028-03-15')->and($v->numero_verbale_riparto)->toBe('1/2028')
        ->and($s['e26']->fresh()->stato)->toBe(Esercizio::BLOCCATO)->and(chiSaldi($s, 'bianchi'))->toBe($saldi);
    expect(ChiusuraDellEsercizio::ripartoDi(\App\Services\Gestionale\VersioniDelRendiconto::perLaChiusura($s['e26']->fresh())))->toBe('si');
    // Una seconda volta no: è già approvato.
    expect(fn () => ChiusuraDellEsercizio::approvaIlRiparto($s['c'], $s['e26']->fresh(), ['data_delibera' => '2028-03-16'], $this->user))->toThrow(ChiusuraRifiutataException::class);
});

it('con il riparto registrato dopo il blocco l\'avviso dell\'art. 63 nel fascicolo per il legale si spegne', function () {
    $s = fslScenario($this);
    $v = fslRendiconto($s, $s['e2025'], RendicontoVersione::APPROVATA);
    $v->forceFill(['riparto_approvato' => null])->save();
    $chiusura = cdpChiusura($s['e2025'], $s['e'], ['versione_id' => $v->id, 'stato' => ChiusuraEsercizio::APPROVATA]);
    [$rata] = explode('|', fslChiavi($s, 'rossi', [3])[0]);
    DB::table('rate_quote')->where('rata_id', (int) $rata)->where('anagrafica_id', $s['persone']['rossi']->id)->update(['chiusura_id' => $chiusura->id]);
    expect(fslAnteprima($this, $s, 'rossi')['avvisi'])->toHaveCount(1);

    DB::table('esercizi')->where('id', $s['e2025']->id)->update(['stato' => Esercizio::BLOCCATO]);
    ChiusuraDellEsercizio::approvaIlRiparto($s['c'], $s['e2025']->fresh(), ['data_delibera' => '2026-05-10', 'numero_verbale' => '5'], $this->user);

    expect(fslAnteprima($this, $s, 'rossi')['avvisi'])->toBe([]);
});

it('prima del clic con il riparto «no» o «il verbale non lo dice» le parole dicono che il riparto no, sulla pagina, sul foglio e nel messaggio', function (?bool $riparto) {
    $s = chiCaso($this);
    crtVersione($s, ['riparto_approvato' => $riparto]);
    $giorno = \Carbon\Carbon::parse(DB::table('rendiconto_versioni')->where('esercizio_id', $s['e26']->id)->where('stato', 'approvata')->value('data_delibera'))->format('d/m/Y');

    $st = StatoDelConguaglio::per($s['e26']->fresh());
    $frase = "Rendiconto approvato il {$giorno}; il riparto no: il conguaglio resta una proposta";

    expect($st['approvato'])->toBeFalse()->and($st['etichetta'])->toBe(StatoDelConguaglio::ETICHETTA_PROPOSTA)
        ->and($st['frase'])->toBe($frase . '.')->and($st['frase'])->not->toContain('approvato dall\'assemblea')
        ->and(ParoleDelConguaglio::proposta($st))->toStartWith($frase . '.')
        ->and(InvioDeiFogli::fraseDelMessaggio($s['e26']->fresh()))->toContain("Il rendiconto è stato approvato il {$giorno} e il riparto no")->not->toContain('approvato dall\'assemblea');
})->with([false, null]);

it('riparto «no» al clic, approvato dopo e riportato un altro giorno: la frase dice il giorno del riparto, quello del riporto, e non «lo stesso giorno»', function () {
    $s = chiCaso($this);
    crtVersione($s, ['riparto_approvato' => false, 'data_delibera' => '2027-02-10']);
    $c = chiApprova($this, $s);
    expect($c->stato)->toBe(ChiusuraEsercizio::RIPORTO_RINVIATO);
    $this->travelTo('2027-06-12 10:00:00');
    ChiusuraDellEsercizio::approvaIlRiparto($s['c'], $s['e26']->fresh(), ['data_delibera' => '2027-06-10', 'numero_verbale' => '3/2027'], $this->user);
    ChiusuraDellEsercizio::riporta($s['c'], $s['e26']->fresh(), chiScelte(), $this->user);

    $st = StatoDelConguaglio::per($s['e26']->fresh());

    expect($st['caso'])->toBe('portato')->and($st['data'])->toBe('10/06/2027')
        ->and($st['frase'])->toBe('Conguaglio approvato il 10/06/2027 e portato nel 2027 il 12/06/2027, nei saldi di 2 persone.')
        ->and($st['frase_foglio'])->toBe('Conguaglio approvato il 10/06/2027: ti sarà chiesto con una rata del 2027.');
});

it('riparto approvato il giorno stesso del riporto: «lo stesso giorno» solo se le date coincidono', function () {
    $s = chiCaso($this);
    crtVersione($s, ['riparto_approvato' => false, 'data_delibera' => '2027-02-10']);
    chiApprova($this, $s);
    $this->travelTo('2027-06-10 10:00:00');
    ChiusuraDellEsercizio::approvaIlRiparto($s['c'], $s['e26']->fresh(), ['data_delibera' => '2027-06-10'], $this->user);
    ChiusuraDellEsercizio::riporta($s['c'], $s['e26']->fresh(), chiScelte(), $this->user);

    expect(StatoDelConguaglio::per($s['e26']->fresh())['frase'])->toBe('Conguaglio approvato il 10/06/2027 e portato nel 2027 lo stesso giorno, nei saldi di 2 persone.');
});

it('il riporto fatto dopo «Approva il 2027» va nel 2028 e la frase dice 2028', function () {
    $s = chiCaso($this, ['versione' => false]);
    cdpVersione($s['e26']->fresh(), ['riparto_approvato' => false]);
    chiApprova($this, $s);
    $e28 = Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Esercizio 2028', 'data_inizio' => '2028-01-01', 'data_fine' => '2028-12-31', 'stato' => 'aperto']);
    \App\Services\Gestionale\Esercizi\AggancioDellaGestione::aggancia($s['g'], $e28);
    DB::table('esercizi')->where('id', $s['e27']->id)->update(['stato' => 'terminato']);
    $this->travelTo('2028-02-10 10:00:00');
    cdpVersione($s['e27']->fresh());
    ChiusuraDellEsercizio::approva($s['c'], $s['e27']->fresh(), chiScelte(), $this->user);
    ChiusuraDellEsercizio::approvaIlRiparto($s['c'], $s['e26']->fresh(), ['data_delibera' => '2028-02-10'], $this->user);
    ChiusuraDellEsercizio::riporta($s['c'], $s['e26']->fresh(), chiScelte(), $this->user);

    $st = StatoDelConguaglio::per($s['e26']->fresh());

    expect($st['caso'])->toBe('portato')->and($st['anno_nuovo'])->toBe('2028')->and($st['frase'])->toContain('e portato nel 2028 ')->and($st['frase_foglio'])->toContain('una rata del 2028');
});

it('il prospetto conta anche le spese «da altre gestioni» in approvato e in oggi: Bianchi torna, senza una causa', function () {
    $s = chiCaso($this, ['prima_di_terminare' => function (array $s) {
        $vecchia = \App\Models\Gestione::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Straordinaria 2025', 'tipo' => 'straordinaria', 'data_inizio' => '2025-01-01', 'data_fine' => '2025-12-31']);
        bstSpesaPersonale(['g' => $vecchia] + $s, $s['e'], 5000, '2026-11-10', '1');
    }]);
    $vecchiaId = (int) DB::table('gestioni')->where('nome', 'Straordinaria 2025')->value('id');
    $riga = fn () => collect(ProspettoChiusuraApertura::per($s['e26']->fresh())['condomini']['righe'])->firstWhere('anagrafica_id', (int) $s['persone']['bianchi']->id);

    expect($riga()['approvato'])->toBe($riga()['oggi'])->and($riga()['approvato'])->toBe(15000);

    chiApprova($this, $s, ['gestioni' => [$vecchiaId => 'ordinaria']]);

    expect($riga())->toMatchArray(['approvato' => 15000, 'portato' => 15000, 'oggi' => 15000, 'torna' => true, 'causa' => null])
        ->and(ProspettoChiusuraApertura::per($s['e26']->fresh())['condomini']['non_tornano'])->toBe(0);
});

it('il risultato dell\'anno e le sue cause si scrivono con il segno: i costi sopra le quote sono «− € 30,00»', function () {
    expect(ApprovazioneDellEsercizio::euroConSegno(-3000))->toBe('− € 30,00')->and(ApprovazioneDellEsercizio::euroConSegno(3000))->toBe('+ € 30,00')
        ->and(ApprovazioneDellEsercizio::euroConSegno(0))->toBe('€ 0,00')->and(ApprovazioneDellEsercizio::euroConSegno(-123456))->toBe('− € 1.234,56');
});
