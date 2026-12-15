<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Models\Gestionale\RendicontoVersione;
use App\Services\Gestionale\ControlliDelRendiconto;
use App\Services\Gestionale\StatoPatrimonialePaginaService;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Beta3_113ChiusuraScenario.php';
require_once __DIR__.'/RendicontoViaRomaScenario.php';
require_once __DIR__.'/Beta51PianoRateScenario.php';
require_once __DIR__.'/../Riparto/ConsuntivoPerPersonaPosizioneScenario.php';
require_once __DIR__.'/Beta3_113StagioneScenario.php';

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->user = be52Utente();
    $this->withoutVite();
    \Illuminate\Support\Facades\Event::fake([\App\Events\Gestionale\FatturaRegistrata::class]);
});

/**
 * Coda 1105 (decisione 1405): la situazione patrimoniale dopo «Approva il …». Il caso è quello delle prove della chiusura: quattro rate da € 600,00,
 * € 2.600,00 di spese e € 30,00 il 20/12/2026; dopo il clic i crediti verso i condòmini passano da € 200,00 a € 400,00.
 */
function sdcCaso($test): array
{
    $s = chiCaso($test, ['spesa' => 260000]);
    bstSpesa($s, $s['e26'], 3000, '2026-12-20');

    return $s;
}

/** Le cifre di ogni controllo: nome, le due parti e l'esito. */
function sdcCifre(array $controlli): array
{
    return array_map(fn (array $c) => [$c['nome'] ?? $c['id'] ?? '?', $c['sinistra'] ?? null, $c['destra'] ?? null, $c['esito'] ?? null], $controlli);
}

it('1105 (1): dopo «Approva il …» i controlli della stampa sono quelli della scheda «Controlli», letti senza la chiusura; la situazione con la chiusura ne ha di diversi', function () {
    $s = sdcCaso($this);
    chiApprova($this, $s, ['rate_non_pagate' => 'restano']);
    $pagine = app(StatoPatrimonialePaginaService::class);

    $conLaChiusura = $pagine->costruisci($s['c'], $s['e26']->fresh(), null, true);
    $scheda = app(ControlliDelRendiconto::class)->perEsercizio($s['c'], $s['e26']->fresh());
    $stampa = $pagine->perIControlli($s['c'], $s['e26']->fresh(), $conLaChiusura);

    expect(sdcCifre($stampa['controlli']))->toBe(sdcCifre($scheda['pagina']['controlli']))
        // La prova morde: con la chiusura almeno un controllo ha altre cifre, e la stampa di prima le dava.
        ->and(sdcCifre($conLaChiusura['controlli']))->not->toBe(sdcCifre($scheda['pagina']['controlli']));
});

it('1105 (1): senza una chiusura le due letture sono la stessa, e la situazione non si rilegge', function () {
    $s = sdcCaso($this);
    $pagine = app(StatoPatrimonialePaginaService::class);
    $conLaChiusura = $pagine->costruisci($s['c'], $s['e26']->fresh(), null, true);
    $conLaChiusura['segno'] = 'la stessa lettura';

    expect($pagine->perIControlli($s['c'], $s['e26']->fresh(), $conLaChiusura)['segno'] ?? null)->toBe('la stessa lettura');
});

it('1105 (4): «Nel rendiconto votato» legge la cifra dalla versione approvata, non la ricalcola; senza la cifra lo dice con altre parole', function () {
    $s = sdcCaso($this);
    chiApprova($this, $s, ['rate_non_pagate' => 'restano']);
    $leggi = fn () => app(StatoPatrimonialePaginaService::class)->costruisci($s['c'], $s['e26']->fresh(), null, true)['prima_della_chiusura'];
    $versione = RendicontoVersione::where('esercizio_id', $s['e26']->id)->where('stato', 'approvata')->sole();

    expect($leggi())->toBe(['crediti_condomini' => 20000, 'versione' => (int) $versione->numero, 'al' => null]);

    // Una registrazione fatta fra il voto e «Approva il …» cambia la lettura senza la chiusura, non la cifra votata: qui la versione dice un'altra cifra.
    $cifre = $versione->cifre;
    $cifre['situazione']['crediti_condomini'] = 18500;
    DB::table('rendiconto_versioni')->where('id', $versione->id)->update(['cifre' => json_encode($cifre)]);
    expect($leggi())->toBe(['crediti_condomini' => 18500, 'versione' => (int) $versione->numero, 'al' => null]);

    // Una versione fermata prima della fine dell'esercizio (scettico): la cifra è di quel giorno, e la pagina lo dice.
    $cifre['situazione']['data'] = '2026-12-15';
    DB::table('rendiconto_versioni')->where('id', $versione->id)->update(['cifre' => json_encode($cifre)]);
    expect($leggi())->toBe(['crediti_condomini' => 18500, 'versione' => (int) $versione->numero, 'al' => '2026-12-15']);

    // Una versione senza la cifra: la lettura senza la chiusura, e la pagina non dice «votato».
    unset($cifre['situazione']['crediti_condomini']);
    DB::table('rendiconto_versioni')->where('id', $versione->id)->update(['cifre' => json_encode($cifre)]);
    expect($leggi())->toBe(['crediti_condomini' => 20000, 'versione' => null, 'al' => null]);
});

it('1105 (5): la nota della «Partita doppia» non dice più che è il totale del Libro giornale', function () {
    $s = sdcCaso($this);
    $nota = collect(app(StatoPatrimonialePaginaService::class)->costruisci($s['c'], $s['e26']->fresh())['controlli'])->firstWhere('nome', 'Partita doppia')['nota'];

    expect($nota)->toContain('Somma le scritture di tutti gli esercizi fino alla data, senza la chiusura di questo esercizio: il Libro Giornale conta le scritture di un esercizio solo, compresa la sua chiusura, e il suo totale è un altro numero.')
        ->not->toContain('ed è lo stesso totale del Libro Giornale')->not->toContain('lo stesso totale solo nel primo');
});

it('1105 (1), dalla rotta: dopo «Approva il …» la stampa dei controlli ha le cifre della scheda, e il § 7 dice perché non sono quelle del § 1', function () {
    $s = sdcCaso($this);
    chiApprova($this, $s, ['rate_non_pagate' => 'restano']);
    $spia = new class extends \App\Services\PDF\PdfService
    {
        public array $dati = [];

        public function generate(string $view, array $data = [], array $config = []): \Mpdf\Mpdf
        {
            $this->dati = $data;

            return parent::generate($view, $data, $config);
        }
    };
    app()->instance(\App\Services\PDF\PdfService::class, $spia);
    $scheda = app(ControlliDelRendiconto::class)->perEsercizio($s['c'], $s['e26']->fresh());
    $conLaChiusura = app(StatoPatrimonialePaginaService::class)->costruisci($s['c'], $s['e26']->fresh(), null, true);

    foreach (['controlli', null] as $parte) {
        $url = route('admin.gestionale.esercizi.stato-patrimoniale.print', [$s['c'], $s['e26']]).($parte ? '?parte='.$parte : '');
        $this->actingAs($this->user)->get($url)->assertOk();
        // I controlli della situazione passati alla stampa (gli altri sono del conguaglio) hanno le cifre della scheda; quelli della situazione con la
        // chiusura no (la stampa di prima li dava).
        $nomi = array_column(sdcCifre($scheda['pagina']['controlli']), 0);
        $stampati = array_values(array_filter(sdcCifre($spia->dati['controlli']), fn (array $r) => in_array($r[0], $nomi, true)));
        expect($stampati)->toBe(sdcCifre($scheda['pagina']['controlli']))
            ->and($stampati)->not->toBe(sdcCifre($conLaChiusura['controlli']));
    }

    $testo = vrmTesto(view('pdf.gestionale.stato_patrimoniale', $spia->dati)->render());
    expect($testo)->toContain('I controlli leggono la situazione senza la chiusura dell\'esercizio, com\'era quando l\'assemblea l\'ha votata, come la scheda «Controlli»: per questo le cifre della quadratura non sono quelle del § 1.');
});

it('1105 (3): la stampa dice «cumulato della stagione» per una stagione, come la pagina (l\'opera resta «dell\'opera», non provata qui)', function () {
    $s = bstCaso($this);
    bstSpesa($s, $s['e26'], 180000, '2026-12-15');
    bstSpesa($s, $s['e27'], 420000, '2027-03-15');
    DB::table('esercizi')->where('id', $s['e26']->id)->update(['stato' => 'terminato']);
    $pagina = app(StatoPatrimonialePaginaService::class)->costruisci($s['c'], $s['e27']->fresh(), null, true);
    $riga = collect($pagina['per_gestione']['righe'])->first(fn ($r) => $r['cumulato_opera'] !== null);
    expect($riga['cumulato_opera']['di'] ?? null)->toBe('stagione');

    $testo = vrmTesto(view('pdf.gestionale.stato_patrimoniale', ['gruppo_carta' => \App\Services\PDF\GruppoCarta::RENDICONTO_E_ASSEMBLEA, 'condominio' => $s['c'],
        'esercizio' => $s['e27']->fresh(), 'pagina' => $pagina, 'parte' => 'situazione', 'controlli' => null, 'esito' => null, 'anno_a_cavallo' => null,
        'debiti_certi' => [], 'senza_firma' => true])->render());

    expect($testo)->toContain('cumulato della stagione')->not->toContain('cumulato dell\'opera');
});
