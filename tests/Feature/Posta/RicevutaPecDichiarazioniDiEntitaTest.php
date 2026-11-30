<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Il `daticert.xml` di una ricevuta PEC non dichiara entità: un file che ne dichiara una non è una ricevuta. Il DOCTYPE da solo non
 * basta a scartarlo, e il testo si porta in UTF-8 prima del controllo, quindi la regola vale in ogni codifica che il programma legge.
 */

use App\Services\Posta\RicevutaPec;

function daticertDiProva(string $prima = '', string $oggetto = 'Prova'): string
{
    return '<?xml version="1.0" encoding="UTF-8"?>'.$prima.'<postacert tipo="avvenuta-consegna" errore="nessuno"><intestazione>'
        .'<mittente>studio@pec.it</mittente><oggetto>'.$oggetto.'</oggetto></intestazione><dati><gestore-emittente>Gestore di prova</gestore-emittente>'
        .'<data zona="+0100"><giorno>03/12/2026</giorno><ora>10:14:22</ora></data><identificativo>id-1</identificativo>'
        .'<consegna>neri.carla@pec.it</consegna></dati></postacert>';
}

function emlConDaticert(string $xml): string
{
    return "From: posta-certificata@pec.gestore.it\r\nSubject: CONSEGNA: Prova\r\nMIME-Version: 1.0\r\nContent-Type: multipart/mixed; boundary=confine\r\n\r\n"
        ."--confine\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\nRicevuta di avvenuta consegna\r\n"
        ."--confine\r\nContent-Type: application/xml; name=daticert.xml\r\nContent-Disposition: attachment; filename=daticert.xml\r\n"
        ."Content-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode($xml), 76, "\r\n")."\r\n--confine--\r\n";
}

it('un daticert che dichiara un\'entità non è una ricevuta', function () {
    $xml = daticertDiProva('<!DOCTYPE postacert [<!ENTITY a "AAAA">]>', '&a;&a;');

    expect(RicevutaPec::leggi(emlConDaticert($xml)))->toBeNull()
        ->and(RicevutaPec::daiDati($xml))->toBeNull();
});

it('un daticert in UTF-16 che dichiara un\'entità non è una ricevuta', function (bool $bom) {
    $testo = str_replace('encoding="UTF-8"', 'encoding="UTF-16"', daticertDiProva('<!DOCTYPE postacert [<!ENTITY a "AAAA">]>', '&a;'));
    $xml = ($bom ? "\xFF\xFE" : '').mb_convert_encoding($testo, 'UTF-16LE', 'UTF-8');

    expect(RicevutaPec::daiDati($xml))->toBeNull();
})->with(['con BOM' => true, 'senza BOM' => false]);

it('un daticert con un DOCTYPE senza entità resta una ricevuta', function () {
    $r = RicevutaPec::daiDati(daticertDiProva('<!DOCTYPE postacert SYSTEM "daticert.dtd">'));

    expect($r)->not->toBeNull()
        ->and($r->eDiConsegna())->toBeTrue();
});

it('un daticert in UTF-16 senza entità resta una ricevuta', function () {
    $testo = str_replace('encoding="UTF-8"', 'encoding="UTF-16"', daticertDiProva());
    $r = RicevutaPec::daiDati("\xFF\xFE".mb_convert_encoding($testo, 'UTF-16LE', 'UTF-8'));

    expect($r)->not->toBeNull()
        ->and($r->consegnataA)->toBe('neri.carla@pec.it');
});

it('un daticert in una codifica fuori elenco non è una ricevuta', function () {
    expect(RicevutaPec::daiDati(str_replace('encoding="UTF-8"', 'encoding="UTF-7"', daticertDiProva())))->toBeNull();
});

it('la ricevuta di consegna della fixture resta una ricevuta', function () {
    $r = RicevutaPec::leggi((string) file_get_contents(base_path('tests/Fixtures/pec/ricevuta_consegna_rossi.eml')));

    expect($r)->not->toBeNull()
        ->and($r->eDiConsegna())->toBeTrue()
        ->and($r->consegnataA)->not->toBeNull();
});
