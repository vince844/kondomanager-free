<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Services\Import\EsitoVerifica;
use App\Services\Import\Rilievo;

/**
 * I quattro numeri della verifica di un'importazione (Coda 1028).
 *
 * Il caso. Si importa un'altra volta un condominio che c'è già: sette persone del file sono già in archivio e due righe portano due nomi in
 * un campo solo. Le decisioni sono nove, ma quelle senza una riga finivano tutte nella riga zero e il riquadro diceva 3.
 */
it('conta una per una le decisioni che non stanno su una riga, e lascia valide le righe del file', function () {
    $rilievi = array_map(fn (int $n) => Rilievo::daDecidere('soggetto.duplicato', "Persona {$n}", chiaveDecisione: "soggetti:{$n}"), range(1, 7));
    $rilievi[] = Rilievo::daDecidere('soggetto.due_persone_in_una_cella', 'Due nomi', null, 7, 'Denominazione', 'soggetto:nome:a / b');
    $rilievi[] = Rilievo::daDecidere('soggetto.due_persone_in_una_cella', 'Due nomi', null, 8, 'Denominazione', 'soggetto:nome:c / d');

    $esito = new EsitoVerifica(9, $rilievi);

    expect($esito->daDecidere())->toBe(9)
        ->and($esito->valide())->toBe(7)
        ->and($esito->errori())->toBe(0)
        ->and($esito->confermabile())->toBeFalse();
});

it('una coppia su tre righe è una decisione sola, e le tre righe aspettano', function () {
    $esito = new EsitoVerifica(10, array_map(
        fn (int $riga) => Rilievo::daDecidere('soggetto.due_persone_in_una_cella', 'Due nomi', null, $riga, 'Denominazione', 'soggetto:nome:a / b'),
        [7, 9, 12],
    ));

    expect($esito->daDecidere())->toBe(1)->and($esito->valide())->toBe(7);
});

it('due decisioni senza chiave restano due, e un errore sulla stessa riga non ne nasconde nessuna', function () {
    $esito = new EsitoVerifica(6, [
        Rilievo::daDecidere('saldi.non_quadrano', 'Lo scarto'),
        Rilievo::daDecidere('saldi.unita_sconosciuta', 'Un saldo', null, 4),
        Rilievo::errore('saldi.importo_illeggibile', 'L\'importo', null, 4),
    ]);

    expect($esito->daDecidere())->toBe(2)->and($esito->errori())->toBe(1)->and($esito->valide())->toBe(5);
});

it('gli errori si contano uno per uno, le righe valide no: due errori sulla stessa riga ne tolgono una', function () {
    $esito = new EsitoVerifica(24, [
        Rilievo::errore('unita.sigla', 'Manca la sigla', null, 12, 'Sigla', '1 unità'),
        Rilievo::errore('unita.tipo', 'Tipo sconosciuto', null, 12, 'Tipo', '1 unità'),
        Rilievo::avviso('unita.piano', 'Manca il piano', null, 13),
    ]);

    expect($esito->errori())->toBe(2)->and($esito->valide())->toBe(23)->and($esito->avvisi())->toBe(1);
});

it('un errore sul file intero toglie la riga che il file non ha dato, e non si va sotto zero', function () {
    $errore = Rilievo::errore('condominio.nessun_file_lo_dichiara', 'Manca il condominio');

    expect((new EsitoVerifica(1, [$errore]))->valide())->toBe(0)
        ->and((new EsitoVerifica(0, [$errore]))->valide())->toBe(0)
        ->and((new EsitoVerifica(0, [$errore]))->errori())->toBe(1);
});
