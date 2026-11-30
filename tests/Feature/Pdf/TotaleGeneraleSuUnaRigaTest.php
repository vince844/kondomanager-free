<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Il totale generale delle tabelle dello scadenziario sta su una riga (Coda 794).
 *
 * Nella ripartizione spese per soggetto, con due piani e otto rate, il «Totale dell'unità» del piede («€ 12.100,92», in grassetto, con il bordo da
 * 2 px) andava a capo: «€» su una riga e «12.100,92» sotto. Le celle delle cifre del piede ora non vanno a capo, nelle due forme della tabella
 * (per soggetto e per condòmino). La prova legge le parole del PDF vero con la loro posizione (`pdftotext -bbox`).
 */

use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestionale\PianoConto;
use App\Models\Gestionale\PianoRate;
use App\Services\PDF\GruppoCarta;
use App\Services\PDF\PdfService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/** Le parole del PDF con la posizione: [testo, xMin, yMin]. */
function tgrParole(string $pdf): array
{
    $file = tempnam(sys_get_temp_dir(), 'tgr');
    file_put_contents($file, $pdf);
    $xml = (string) shell_exec('pdftotext -bbox '.escapeshellarg($file).' - 2>/dev/null');
    @unlink($file);
    preg_match_all('#<word xMin="([\d.]+)" yMin="([\d.]+)" xMax="[\d.]+" yMax="[\d.]+">(.*?)</word>#', $xml, $w, PREG_SET_ORDER);

    return array_map(fn (array $m) => [html_entity_decode($m[3], ENT_QUOTES | ENT_HTML5, 'UTF-8'), (float) $m[1], (float) $m[2]], $w);
}

/** Le cifre «12.100,92» del PDF, ognuna con il simbolo dell'euro che la precede sulla stessa riga: quante ce l'hanno e quante no. */
function tgrCifreConIlSimbolo(string $pdf, string $cifra): array
{
    $parole = tgrParole($pdf);
    $con = 0;
    $senza = 0;
    foreach ($parole as [$testo, $x, $y]) {
        if ($testo !== $cifra) {
            continue;
        }
        $simbolo = array_filter($parole, fn ($p) => $p[0] === '€' && abs($p[2] - $y) < 0.5 && $p[1] < $x && $x - $p[1] < 20);
        $simbolo === [] ? $senza++ : $con++;
    }

    return ['con' => $con, 'senza' => $senza];
}

/** Il PDF di una vista con i dati dati: una tabella come quella del caso segnalato (due piani, due e sei rate, totale € 12.100,92). */
function tgrPdf(string $vista, array $dati): string
{
    $condominio = Condominio::factory()->create(['nome' => 'Condominio Dimostrativo']);
    $esercizio = new Esercizio(['nome' => 'Esercizio anno 2026', 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31']);

    return app(PdfService::class)->generate($vista, $dati + ['condominio' => $condominio, 'esercizio' => $esercizio,
        'gruppo_carta' => GruppoCarta::RENDICONTO_E_ASSEMBLEA], ['orientation' => 'L', 'margin_top' => 32])->Output('', \Mpdf\Output\Destination::STRING_RETURN);
}

/** [colonne «piano:numero», valori in centesimi per soggetto]: le cifre del caso segnalato, con il resto sul box perché la somma faccia € 12.100,92. */
function tgrColonne(): array
{
    $colonne = [];
    foreach ([['Piano rate 2026', 2], ['Addebiti individuali 2026 – Gestione ordinaria', 6]] as $p => [$piano, $quante]) {
        for ($i = 1; $i <= $quante; $i++) {
            $colonne[$p.':'.$i] = ['nome' => $i.'ª Rata', 'scadenza' => '16/11/2026', 'piano' => $piano];
        }
    }

    return $colonne;
}

/** @return list<array{string, string, array<int,int>}> [nome, ruolo, importo per posizione della colonna] */
function tgrSoggetti(): array
{
    return [
        ['Mario Rossi', 'P', [130865, 130865]], ['Paolo Ferrari', 'I', [5760, 5760]], ['Anna Bianchi', 'P', [136625, 136625, 0, 703]],
        ['Luca Verdi', 'P', [68463, 68462, 0, 0, 432]], ['Sara Verdi', 'P', [68463, 68462, 0, 0, 0, 432]], ['Giulia Esposito', 'P', [192825, 192825, 1216, 0, 0, 0, 850]],
        ['Ugo Neri', 'P', [459]],
    ];
}

function tgrPrima(): void
{
    if (trim((string) shell_exec('command -v pdftotext')) === '') {
        test()->markTestSkipped('pdftotext non c\'è su questo computer.');
    }
}

it('ripartizione spese per soggetto: i due totali generali «€ 12.100,92» stanno ognuno su una riga', function () {
    tgrPrima();
    $colonne = tgrColonne();
    $chiavi = array_keys($colonne);
    $righe = [];
    $somma = 0;
    foreach (tgrSoggetti() as $i => [$nome, $ruolo, $valori]) {
        $per = [];
        foreach ($valori as $j => $v) {
            $v !== 0 ? $per[$chiavi[$j]] = $v : null;
        }
        $t = array_sum($per);
        $somma += $t;
        $righe[] = ['etichetta' => 'Interno '.($i + 1), 'dettaglio' => 'int. 1 · Piano terra · C1-0001', 'codice' => 'C1-0001', 'totale' => $t,
            'soggetti' => [['nome' => $nome, 'ruolo' => $ruolo, 'importi_per_rata' => $per, 'totale' => $t]]];
    }
    // Il resto per arrivare al totale del caso, sull'ultima riga.
    $manca = 1210092 - $somma;
    $righe[6]['soggetti'][0]['importi_per_rata'][$chiavi[0]] += $manca;
    $righe[6]['soggetti'][0]['totale'] += $manca;
    $righe[6]['totale'] += $manca;

    $pdf = tgrPdf('pdf.gestionale.ripartizione_spese', ['pianoConto' => new PianoConto(['nome' => 'Preventivo 2026']),
        'colonneRate' => $colonne, 'matrice' => $righe, 'conPiani' => true]);

    expect(tgrCifreConIlSimbolo($pdf, '12.100,92'))->toBe(['con' => 2, 'senza' => 0]);
});

it('scadenziario per condòmino con dodici rate: il totale generale «€ 12.100,92» sta su una riga', function () {
    tgrPrima();
    $colonne = [];
    for ($i = 1; $i <= 12; $i++) {
        $colonne[$i] = ['nome' => $i.'ª Rata', 'scadenza' => '16/11/2026'];
    }
    $matrice = [];
    foreach (['Mario Rossi', 'Anna Bianchi', 'Giulia Esposito'] as $i => $nome) {
        $per = array_fill_keys(range(1, 12), $i === 0 ? 33614 : 33613);
        $matrice[] = ['etichetta' => $nome, 'importi_per_rata' => $per, 'totale' => array_sum($per)];
    }
    $matrice[0]['importi_per_rata'][1] += 1210092 - array_sum(array_column($matrice, 'totale'));
    $matrice[0]['totale'] = array_sum($matrice[0]['importi_per_rata']);

    $pdf = tgrPdf('pdf.gestionale.prospetto_rate', ['pianoRate' => new PianoRate(['nome' => 'Preventivo 2026', 'stato' => 'approvato', 'numero_rate' => 12]),
        'colonneRate' => $colonne, 'modalita' => 'anagrafica', 'matriceAnagrafica' => $matrice, 'matriceImmobile' => null]);

    expect(tgrCifreConIlSimbolo($pdf, '12.100,92'))->toBe(['con' => 1, 'senza' => 0]);
});
