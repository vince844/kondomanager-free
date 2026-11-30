<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Services\Import\Foglio;
use App\Services\Import\Parser\AnagraficaMillesimiParser;
use App\Services\Import\Parser\BilancioConsuntivoParser;
use App\Services\Import\Parser\ElencoUnitaParser;
use App\Services\Import\Parser\RipartoConsuntivoParser;
use App\Services\Import\SpreadsheetReader;

/**
 * «1.000» in un CSV (Coda 772).
 *
 * Excel in italiano salva un CSV con il punto e virgola e scrive le migliaia con il punto: un saldo di mille euro senza decimali è «1.000».
 * Il lettore del foglio lo prendeva per il numero 1 prima che un lettore lo vedesse, e il saldo entrava come € 1,00. Ora, nel CSV con il
 * punto e virgola, quella forma arriva ai lettori come testo: negli importi è sempre mille; nei millesimi è mille se il file scrive i
 * decimali con la virgola, e se non si capisce l'importazione si ferma e chiede di scrivere il numero senza il punto. In un CSV con la
 * virgola come separatore il punto è per forza quello dei decimali, e «166.667» resta 166,667.
 */
function mpcFoglio(string $contenuto): Foglio
{
    $percorso = tempnam(sys_get_temp_dir(), 'mpc_').'.csv';
    file_put_contents($percorso, $contenuto);

    return (new SpreadsheetReader)->leggi($percorso)[0];
}

function mpcMillesimi(string $righe): array
{
    return (new AnagraficaMillesimiParser)->estrai(mpcFoglio("Palazzina;Gruppo;Progressivo;Proprietario;Generale\r\n".$righe), 0);
}

it('nel CSV con il punto e virgola «1.000» arriva ai lettori come testo; «1.000,00» e «53,14» come prima', function () {
    $foglio = mpcFoglio("a;b;c;d\r\n1.000;1.000,00;53,14;12\r\n");

    expect($foglio->riga(1))->toBe(['1.000', '1.000,00', '53,14', 12]);
});

it('il riparto in CSV: un saldo finale di «-1.000» è € 1.000,00 di debito', function () {
    $out = (new RipartoConsuntivoParser)->estrai(mpcFoglio(";;;Saldo finale\r\n01;Pr;TIZIO;-1.000\r\n02;Pr;CAIO;-1.250.000\r\n"), 0);

    expect(array_map(fn ($s) => $s->importoCents, $out['saldi']))->toBe([100000, 125000000]);
});

it('il bilancio in CSV: una voce di «-1.000» è € 1.000,00', function () {
    $out = (new BilancioConsuntivoParser)->estrai(mpcFoglio("Capitolo;Voce;Importo;Totale\r\nPULIZIE;;;\r\n;Pulizia scale;-1.000;-1.000\r\n;Totale;;-1.000\r\n"), 0);

    expect($out['struttura']->voci()[0]->importoCents)->toBe(100000);
});

it('l\'Elenco unità in CSV: un saldo precedente di «-1.000» è € 1.000,00 di debito', function () {
    $out = (new ElencoUnitaParser)->estrai(mpcFoglio(
        "Palazzina;Gruppo unità;Progressivo;Ruolo;Saldo prec;Denominazione;Indirizzo\r\n1;0;1;Pr;-1.000;DEBITORE;Via A 1\r\n"
    ), 0);

    expect($out['titolarita'][0]->saldoPrecedenteCents)->toBe(100000);
});

it('i millesimi in CSV che scrivono i decimali con la virgola: «1.000» è mille', function () {
    $out = mpcMillesimi("1;0;1;ROSSI;1.000\r\n1;0;2;BIANCHI;228,5\r\n");

    expect($out['tabelle']['Generale']->quote)->toBe(['1-0-1' => 1000.0, '1-0-2' => 228.5])
        ->and($out['esito']->confermabile())->toBeTrue();
});

it('i millesimi in CSV senza nessuna virgola: «1.000» non si sa se è mille o uno, e l\'importazione si ferma', function () {
    $out = mpcMillesimi("1;0;1;ROSSI;1.000\r\n1;0;2;BIANCHI;0\r\n");

    $errore = collect($out['esito']->rilievi)->firstWhere('codice', 'tabella.numero_con_il_punto');

    expect($out['esito']->confermabile())->toBeFalse()
        ->and($errore)->not->toBeNull()
        ->and($errore->messaggio)->toContain('«1.000»')->toContain('«Generale»')
        ->and($errore->rimedio)->toContain('1000')
        ->and($errore->riga)->toBe(2);
});

it('i millesimi in CSV con la virgola e anche decimali col punto: non si capisce, e l\'importazione si ferma', function () {
    $out = mpcMillesimi("1;0;1;ROSSI;1.000\r\n1;0;2;BIANCHI;228,5\r\n1;0;3;VERDI;53.14\r\n");

    expect($out['esito']->confermabile())->toBeFalse()
        ->and(collect($out['esito']->rilievi)->pluck('codice'))->toContain('tabella.numero_con_il_punto');
});

it('in un CSV con la virgola come separatore «166.667» resta 166,667', function () {
    $out = (new AnagraficaMillesimiParser)->estrai(mpcFoglio("Palazzina,Gruppo,Progressivo,Proprietario,Generale\r\n1,0,1,ROSSI,166.667\r\n1,0,2,BIANCHI,833.333\r\n"), 0);

    expect($out['tabelle']['Generale']->quote)->toBe(['1-0-1' => 166.667, '1-0-2' => 833.333])
        ->and($out['esito']->confermabile())->toBeTrue();
});

it('anche in un CSV con la virgola come separatore un importo di «-1.000» è € 1.000,00', function () {
    $out = (new RipartoConsuntivoParser)->estrai(mpcFoglio(",,,Saldo finale\r\n01,Pr,TIZIO,-1.000\r\n"), 0);

    expect(array_map(fn ($s) => $s->importoCents, $out['saldi']))->toBe([100000]);
});

it('il rimedio dice le due letture alla pari, senza spingere verso le migliaia', function () {
    $out = (new AnagraficaMillesimiParser)->estrai(mpcFoglio("Palazzina;Gruppo;Progressivo;Proprietario;Generale\r\n1;0;1;ROSSI;166.667\r\n1;0;2;BIANCHI;833.333\r\n"), 0);
    $r = collect($out['esito']->rilievi)->firstWhere('codice', 'tabella.numero_con_il_punto');

    expect($out['esito']->confermabile())->toBeFalse()
        ->and($r->rimedio)->toContain('«166667»')->toContain('«166,667»');
});
