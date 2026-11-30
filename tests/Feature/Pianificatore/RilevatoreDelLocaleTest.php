<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # Il rilevatore del proprio computer
 *
 * Dall'indirizzo scritto nel passo «Ambiente» del wizard, `RilevatoreDelLocale::dove()` dice quale risposta preselezionare alla
 * domanda «Dove installi KondoManager?» e perché. È una proposta: decide chi installa, e il rilevatore da solo non spegne niente.
 *
 * Di questo computer o della rete locale: `localhost` e i nomi `.localhost`, `.test`, `.local`, `.internal`, i nomi senza punto,
 * `127.x`, `::1`, gli indirizzi privati e quelli riservati. Tutto il resto è un server raggiungibile da internet.
 *
 * `RadiceDeiLink` ne usa la parte stretta, `eLaMacchinaStessa()` (i nomi e gli indirizzi che portano sempre alla macchina
 * stessa): solo lì la radice dei link è quella della richiesta. Un `.test` o un indirizzo privato scritto in `APP_URL` resta la
 * radice dei link, perché l'host della richiesta si può falsificare.
 */

use App\Support\RadiceDeiLink;

const RDL_CLASSE = 'App\\Support\\RilevatoreDelLocale';

function rdlDove(string $indirizzo): ?array
{
    return call_user_func([RDL_CLASSE, 'dove'], $indirizzo);
}

it('preseleziona «su questo computer» per un indirizzo di questo computer o della rete locale, con la ragione', function (string $indirizzo, string $host) {
    $esito = rdlDove($indirizzo);

    expect($esito['dove'])->toBe(constant(RDL_CLASSE.'::SU_QUESTO_COMPUTER'))
        ->and($esito['host'])->toBe($host)
        ->and($esito['ragione'])->toContain('«'.$host.'»');
})->with([
    'ServBay' => ['http://kondomanager.test', 'kondomanager.test'],
    'senza schema, con la porta' => ['kondomanager.test:8080', 'kondomanager.test'],
    'in maiuscolo con la sottocartella' => ['HTTP://KONDO.TEST/studio/', 'kondo.test'],
    'localhost' => ['http://localhost:8000', 'localhost'],
    '.localhost' => ['http://kondo.localhost', 'kondo.localhost'],
    '.local' => ['http://mac-studio.local', 'mac-studio.local'],
    '.internal' => ['https://km.studio.internal', 'km.studio.internal'],
    'nome senza punto' => ['http://server-ufficio', 'server-ufficio'],
    '127.0.0.1' => ['http://127.0.0.1:8001', '127.0.0.1'],
    '127.0.1.1' => ['http://127.0.1.1', '127.0.1.1'],
    '::1' => ['http://[::1]:8000', '::1'],
    'rete di casa' => ['http://192.168.1.20', '192.168.1.20'],
    'rete 10' => ['http://10.0.0.5', '10.0.0.5'],
    'rete 172.16' => ['http://172.20.3.4', '172.20.3.4'],
    'IPv6 della rete locale' => ['http://[fd12:3456::1]', 'fd12:3456::1'],
    'punto finale' => ['http://kondomanager.test.', 'kondomanager.test'],
]);

it('preseleziona «su un server raggiungibile da internet» per un nome o un indirizzo pubblico', function (string $indirizzo, string $host) {
    $esito = rdlDove($indirizzo);

    expect($esito['dove'])->toBe(constant(RDL_CLASSE.'::SU_UN_SERVER'))
        ->and($esito['host'])->toBe($host)
        ->and($esito['ragione'])->toContain('«'.$host.'»');
})->with([
    'dominio' => ['https://gestionale.studiobianchi.it', 'gestionale.studiobianchi.it'],
    'sottocartella di un hosting' => ['https://karibusana.altervista.org/km', 'karibusana.altervista.org'],
    'indirizzo pubblico' => ['http://93.184.216.34', '93.184.216.34'],
    'un nome che contiene test ma non finisce in .test' => ['https://test.studio.it', 'test.studio.it'],
    '172.32 non è privato' => ['http://172.32.0.1', '172.32.0.1'],
]);

it('senza un indirizzo non preseleziona niente', function (string $indirizzo) {
    expect(rdlDove($indirizzo))->toBeNull();
})->with(['vuoto' => [''], 'spazi' => ['   '], 'solo lo schema' => ['http://']]);

it('la radice dei link prende l\'indirizzo della richiesta per i nomi e gli indirizzi della macchina stessa', function (string $configurato) {
    config(['app.url' => $configurato]);

    expect(RadiceDeiLink::configurata())->toBeNull();
})->with(['127.0.1.1' => ['http://127.0.1.1'], '.localhost' => ['http://kondo.localhost:8000'], 'localhost' => ['http://localhost'], '::1' => ['http://[::1]']]);

it('la radice dei link resta APP_URL per un .test o un indirizzo privato', function (string $configurato) {
    config(['app.url' => $configurato]);

    expect(RadiceDeiLink::configurata())->toBe($configurato);
})->with(['.test' => ['http://kondomanager.test'], 'rete di casa' => ['http://192.168.1.20']]);
