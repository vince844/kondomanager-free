<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Coda 1116: la stampa del prospetto «chiusura e apertura» da sola, con la scelta delle righe dei condòmini (`righe=non_tornano|chi_deve|a_credito|tutti`).
 *
 * - Senza il parametro, o con un valore che non si riconosce, tutti, come prima.
 * - Le righe scelte; i totali «Chi deve», «Chi è a credito», «Netto» e la frase finale restano di tutti; sopra la tabella una frase dice che cosa si vede.
 * - Chi deve e chi è a credito con una regola sola: i numeri del menu (`chi_deve`, `a_credito`), le righe della stampa filtrata e i totali sono gli stessi.
 * - Il riepilogo della chiusura, con lo stesso parziale, resta intero.
 *
 * Il caso: Bianchi (500 millesimi), Rossi e Verdi (250 ciascuno) pagano tutte le rate; le spese generali sono più basse del preventivo, e Bianchi e Verdi
 * sono a credito di € 100,00 e € 50,00; Rossi ha anche una spesa di € 150,00 della sua unità e deve € 100,00. Con una spesa di € 10,00 dell'unità di Verdi
 * registrata dopo la versione, Verdi non torna: − € 50,00 approvati, − € 40,00 oggi. Cifre in centesimi. Prefisso `sdp`.
 */

use App\Services\Gestionale\Esercizi\ProspettoChiusuraApertura;

require_once __DIR__ . '/Beta3_113ChiusuraScenario.php';

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    \Illuminate\Support\Facades\Storage::fake('local');
    $this->user = be52Utente();
    $this->withoutVite();
});

afterEach(fn () => \Illuminate\Support\Carbon::setTestNow());

/** Tre condòmini: due a credito, uno che deve. Con `$verdiNonTorna`, una spesa di € 10,00 della sola unità di Verdi registrata dopo la versione. */
function sdpCaso($test, bool $verdiNonTorna = false): array
{
    $s = chiCaso($test, ['unita' => ['1' => ['bianchi', 500], '2' => ['rossi', 250], '3' => ['verdi', 250]], 'spesa' => 220000,
        'pagate' => ['bianchi' => [1 => 30000, 2 => 30000, 3 => 30000, 4 => 30000], 'rossi' => [1 => 15000, 2 => 15000, 3 => 15000, 4 => 15000],
            'verdi' => [1 => 15000, 2 => 15000, 3 => 15000, 4 => 15000]],
        // Una spesa di € 150,00 della sola unità di Rossi: Rossi deve € 100,00.
        'prima_di_terminare' => fn (array $s) => bstSpesaPersonale($s, $s['e'], 15000, '2026-11-10', '2')]);
    if ($verdiNonTorna) {
        bstSpesaPersonale($s, $s['e26'], 1000, '2026-12-20', '3');
    }

    return $s;
}

/** Un PdfService che si ricorda la vista e i dati di ogni stampa, e stampa davvero. */
function sdpSpia(): object
{
    $spia = new class extends \App\Services\PDF\PdfService
    {
        /** @var list<array{0: string, 1: array<string,mixed>}> */
        public array $stampe = [];

        public function generate(string $view, array $data = [], array $config = []): \Mpdf\Mpdf
        {
            $this->stampe[] = [$view, $data];

            return parent::generate($view, $data, $config);
        }
    };
    app()->instance(\App\Services\PDF\PdfService::class, $spia);

    return $spia;
}

/** Il testo di una vista, senza i tag e con gli spazi uniti. */
function sdpTesto(string $vista, array $dati): string
{
    return preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace(['</td>', '</th>', '</p>'], ' ', view($vista, $dati)->render())), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
}

/** I condòmini della tabella stampata, in ordine: fra l'intestazione e la riga «Chi deve». Il nome del condominio, inventato, resta fuori. */
function sdpChi(string $testo): array
{
    $tabella = substr($testo, strpos($testo, 'Unità Condòmino Ruolo'), strpos($testo, 'Chi deve (') - strpos($testo, 'Unità Condòmino Ruolo'));
    preg_match_all('/\b(Bianchi|Rossi|Verdi|Galli)\b/u', $tabella, $nomi);

    return $nomi[1];
}

/** La stampa da sola con la scelta data (null: senza il parametro): [il nome del file, il testo del foglio, la scelta che la vista ha avuto]. */
function sdpStampa($test, array $s, ?string $righe): array
{
    $spia = sdpSpia();
    $url = route('admin.gestionale.esercizi.rendiconto.prospetto.stampa', ['condominio' => $s['c']->id, 'esercizio' => $s['e26']->id] + ($righe === null ? [] : ['righe' => $righe]));
    $r = $test->actingAs($test->user)->get($url)->assertOk();
    expect(substr($r->getContent(), 0, 5))->toBe('%PDF-');
    [$vista, $dati] = end($spia->stampe);
    preg_match('/filename="([^"]+)"/', (string) $r->headers->get('Content-Disposition'), $nome);

    return [$nome[1], sdpTesto($vista, $dati), $dati['sceltaDelleRighe']];
}

it('chi deve e chi è a credito: la regola sola dà il verso di ogni riga e i due numeri del menu, dopo le chiavi di prima', function () {
    $s = sdpCaso($this);
    chiApprova($this, $s);
    $con = ProspettoChiusuraApertura::per($s['e26']->fresh())['condomini'];
    $verso = collect($con['righe'])->mapWithKeys(fn ($r) => [$r['nome'] => [$r['approvato'], $r['verso']]])->all();

    expect(array_keys($con))->toBe(['totale', 'non_tornano', 'frase', 'righe', 'chi_deve', 'a_credito'])
        ->and($verso)->toEqual(['Bianchi' => [-10000, 'credito'], 'Rossi' => [10000, 'deve'], 'Verdi' => [-5000, 'credito']])
        ->and($con['chi_deve'])->toBe(1)->and($con['a_credito'])->toBe(2)->and($con['non_tornano'])->toBe(0);
});

it('la regola: la cifra che passa, o l\'approvata quando non passa niente; a zero, nessuno dei due', function () {
    $riga = fn (int $approvato, ?int $portato) => ['approvato' => $approvato, 'portato' => $portato];

    expect(ProspettoChiusuraApertura::verso($riga(10000, -500), false))->toBe('credito')
        ->and(ProspettoChiusuraApertura::verso($riga(10000, -500), true))->toBe('deve')
        ->and(ProspettoChiusuraApertura::verso($riga(-7800, null), false))->toBe('credito')
        ->and(ProspettoChiusuraApertura::verso($riga(0, 0), false))->toBeNull();
});

it('la scelta dell\'indirizzo: le quattro si riconoscono; senza, vuota o sconosciuta, tutti', function () {
    foreach (['non_tornano', 'tutti', 'chi_deve', 'a_credito'] as $scelta) {
        expect(ProspettoChiusuraApertura::sceltaDelleRighe($scelta))->toBe($scelta);
    }
    foreach ([null, '', 'pippo', 'CHI_DEVE', ['chi_deve'], 3] as $altro) {
        expect(ProspettoChiusuraApertura::sceltaDelleRighe($altro))->toBe('tutti');
    }
});

it('la stampa da sola: senza parametro e con un valore sconosciuto tutti; con le altre scelte le sue righe, i totali di tutti e la frase sopra la tabella', function () {
    $s = sdpCaso($this, verdiNonTorna: true);
    chiApprova($this, $s);
    $totali = 'Chi deve (1 persona) € 100,00 € 100,00 € 100,00 Chi è a credito (2 persone) − € 150,00 − € 150,00 − € 140,00 Netto − € 50,00 − € 50,00 − € 40,00';

    foreach ([null, 'pippo', 'tutti'] as $righe) {
        [$nome, $testo, $scelta] = sdpStampa($this, $s, $righe);
        expect($scelta)->toBe('tutti')->and($nome)->toEndWith('-2026.pdf')->and($testo)->not->toContain('Solo chi')
            ->and(sdpChi($testo))->toBe(['Bianchi', 'Rossi', 'Verdi'])->and($testo)->toContain($totali)->toContain('3 condòmini: 2 tornano, 1 no.');
    }

    [$nome, $testo, $scelta] = sdpStampa($this, $s, 'chi_deve');
    expect($scelta)->toBe('chi_deve')->and($nome)->toEndWith('-2026-chi-deve.pdf')->and(sdpChi($testo))->toBe(['Rossi'])
        ->and($testo)->toContain('Solo chi deve: 1 dei 3 condòmini. I totali sono di tutti i 3.')->toContain($totali)->toContain('3 condòmini: 2 tornano, 1 no.');

    [$nome, $testo] = sdpStampa($this, $s, 'a_credito');
    expect($nome)->toEndWith('-2026-a-credito.pdf')->and(sdpChi($testo))->toBe(['Bianchi', 'Verdi'])
        ->and($testo)->toContain('Solo chi è a credito: 2 dei 3 condòmini. I totali sono di tutti i 3.')->toContain($totali);

    [$nome, $testo] = sdpStampa($this, $s, 'non_tornano');
    expect($nome)->toEndWith('-2026-non-tornano.pdf')->and(sdpChi($testo))->toBe(['Verdi'])
        ->and($testo)->toContain('Solo chi non torna: 1 dei 3 condòmini. I totali sono di tutti i 3.')->toContain('Verdi non torna proprietario − € 50,00 − € 50,00 − € 40,00')
        ->toContain($totali)->toContain('3 condòmini: 2 tornano, 1 no.');
});

it('i numeri del menu sono quelli dei totali e delle righe stampate con la scelta', function () {
    $s = sdpCaso($this, verdiNonTorna: true);
    chiApprova($this, $s);
    $con = ProspettoChiusuraApertura::per($s['e26']->fresh())['condomini'];
    expect([$con['chi_deve'], $con['a_credito'], $con['non_tornano'], $con['totale']])->toBe([1, 2, 1, 3]);

    [, $tutti] = sdpStampa($this, $s, null);
    expect($tutti)->toContain('Chi deve (1 persona)')->toContain('Chi è a credito (2 persone)')->toContain('3 condòmini: 2 tornano, 1 no.');
    foreach (['chi_deve' => $con['chi_deve'], 'a_credito' => $con['a_credito'], 'non_tornano' => $con['non_tornano'], 'tutti' => $con['totale']] as $scelta => $numero) {
        [, $testo] = sdpStampa($this, $s, $scelta);
        expect(count(sdpChi($testo)))->toBe($numero)->and(count(ProspettoChiusuraApertura::righeScelte($con, $scelta)))->toBe($numero);
    }
});

it('il parziale: «Solo chi non torna» mostra la sola riga che non torna, con la sua causa; i totali e la frase finale sono di tutte', function () {
    $riga = fn (int $id, string $nome, string $unita, int $immobile, string $ruolo, int $approvato, int $oggi, ?string $causa = null) => ['anagrafica_id' => $id, 'nome' => $nome, 'unita' => $unita,
        'immobile_id' => $immobile, 'ruolo' => $ruolo, 'approvato' => $approvato, 'portato' => $approvato, 'oggi' => $oggi, 'torna' => $causa === null, 'causa' => $causa];
    $p = ['da' => ['id' => 1, 'nome' => 'Esercizio 2026', 'anno' => '2026', 'al' => '2026-12-31'], 'a' => ['id' => 2, 'nome' => 'Esercizio 2027', 'anno' => '2027', 'dal' => '2027-01-01'], 'portato' => true,
        'da_guardare' => 0, 'voci' => [],
        'condomini' => ['totale' => 3, 'non_tornano' => 1, 'frase' => null, 'righe' => [
            $riga(3, 'Verdi', 'Int. 2', 20, 'proprietario', -5000, -5000),
            $riga(2, 'Rossi', 'Int. 1', 10, 'proprietario', 12000, 13500, 'Oggi € 15,00 in più: una fattura registrata dopo la versione.'),
            $riga(1, 'Galli', 'Int. 1', 10, 'inquilino', 8000, 8000),
        ]], 'fornitori' => []];
    $totali = 'Chi deve (2 persone) € 200,00 € 200,00 € 215,00 Chi è a credito (1 persona) − € 50,00 − € 50,00 − € 50,00 Netto € 150,00 € 150,00 € 165,00';

    $soloChiNonTorna = sdpTesto('pdf.gestionale._prospetto_chiusura_apertura', ['prospetto' => $p, 'soloRighe' => 'non_tornano']);
    expect($soloChiNonTorna)->toContain('Solo chi non torna: 1 dei 3 condòmini. I totali sono di tutti i 3.')->toContain('Rossi non torna proprietario € 120,00')
        ->toContain('Oggi € 15,00 in più')->not->toContain('Galli')->not->toContain('Verdi')->toContain($totali)->toContain('3 condòmini: 2 tornano, 1 no.');

    $chiDeve = sdpTesto('pdf.gestionale._prospetto_chiusura_apertura', ['prospetto' => $p, 'soloRighe' => 'chi_deve']);
    // Nello stesso ordine di unità: Rossi (proprietario dell'Int. 1) prima di Galli (inquilino).
    expect($chiDeve)->toContain('Solo chi deve: 2 dei 3 condòmini.')->toContain('Rossi')->toContain('Galli')->not->toContain('Verdi')->toContain($totali)
        ->and(strpos($chiDeve, 'Rossi'))->toBeLessThan(strpos($chiDeve, 'Galli'));

    // Senza la scelta (il riepilogo della chiusura), tutte le righe e nessuna frase in più.
    $intero = sdpTesto('pdf.gestionale._prospetto_chiusura_apertura', ['prospetto' => $p]);
    expect($intero)->toContain('Verdi')->toContain('Galli')->toContain('Rossi')->not->toContain('Solo chi')->toContain($totali);
});

it('con un solo condòmino la frase non dice «1 dei 1»', function () {
    $con = ['totale' => 1, 'non_tornano' => 0, 'frase' => null, 'righe' => [['approvato' => 5000, 'portato' => 5000, 'torna' => true]]];

    expect(ProspettoChiusuraApertura::fraseDelleRighe($con, 'chi_deve'))->toBe('Solo chi deve: l\'unico condòmino.')
        ->and(ProspettoChiusuraApertura::fraseDelleRighe($con, 'a_credito'))->toBe('Solo chi è a credito: nessuno.')
        ->and(ProspettoChiusuraApertura::fraseDelleRighe($con, 'tutti'))->toBeNull();
});

it('il riepilogo della chiusura, con lo stesso parziale, resta intero', function () {
    $s = sdpCaso($this);
    $spia = sdpSpia();
    // Il clic della pagina «Approva», che conserva le stampe della chiusura.
    $this->actingAs($this->user)->post(route('admin.gestionale.esercizi.approvazione.store', ['condominio' => $s['c']->id, 'esercizio' => $s['e26']->id]), ['scelte' => chiScelte([])])
        ->assertSessionHasNoErrors();
    $riepilogo = collect($spia->stampe)->first(fn (array $st) => $st[0] === 'pdf.gestionale.riepilogo_chiusura');
    expect($riepilogo)->not->toBeNull();

    $testo = sdpTesto('pdf.gestionale.riepilogo_chiusura', $riepilogo[1]);
    expect(sdpChi($testo))->toBe(['Bianchi', 'Rossi', 'Verdi'])->and($testo)->not->toContain('Solo chi')
        ->toContain('Chi deve (1 persona)')->toContain('Chi è a credito (2 persone)')->toContain('3 condòmini: 3 tornano, 0 no.');
});

it('senza una versione approvata la scelta non conta: il foglio dice che i condòmini si confrontano dopo, e il nome è quello di sempre', function () {
    $s = chiCaso($this, ['versione' => false]);

    [$nome, $testo, $scelta] = sdpStampa($this, $s, 'chi_deve');
    expect($scelta)->toBe('tutti')->and($nome)->toEndWith('-2026.pdf')->and($testo)->toContain("I condòmini si confrontano dopo l'approvazione del rendiconto 2026.")
        ->not->toContain('Solo chi');
});
