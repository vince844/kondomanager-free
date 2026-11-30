<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La colonna `documenti.name` è lunga 255 caratteri: un file con un nome più lungo, che MySQL rifiuterebbe («Data too long»),
 * si salva accorciato e con la sua estensione (Coda 532). La regola sta nel modello, perché i punti che scrivono il nome del
 * file caricato sono più di venti.
 */

use App\Models\Documento;

uses(Tests\TestCase::class);

test('un nome di 300 caratteri si accorcia a 255 e tiene l\'estensione', function () {
    $documento = new Documento(['name' => str_repeat('a', 296).'.pdf']);

    expect(mb_strlen($documento->name))->toBe(255)
        ->and($documento->name)->toEndWith('.pdf')
        ->and($documento->name)->toStartWith('aaaa');
});

test('un nome corto resta com\'è', function () {
    expect((new Documento(['name' => 'relazione 2026.pdf']))->name)->toBe('relazione 2026.pdf');
});

test('le lettere accentate non si spezzano a metà e il conto è in caratteri', function () {
    $documento = new Documento(['name' => str_repeat('è', 300).'.pdf']);

    expect(mb_strlen($documento->name))->toBe(255)
        ->and(mb_check_encoding($documento->name, 'UTF-8'))->toBeTrue()
        ->and($documento->name)->toBe(str_repeat('è', 251).'.pdf');
});

test('un titolo lungo senza estensione si taglia a 255, e un punto in mezzo a una frase non è un\'estensione', function () {
    $titolo = 'Verbale. '.str_repeat('assemblea straordinaria ', 20);
    $documento = new Documento(['name' => $titolo]);

    expect($documento->name)->toBe(mb_substr($titolo, 0, 255));
});

test('il nome si accorcia anche quando si cambia un documento che c\'è già', function () {
    $documento = new Documento(['name' => 'breve.pdf']);
    $documento->name = str_repeat('b', 400).'.docx';

    expect(mb_strlen($documento->name))->toBe(255)->and($documento->name)->toEndWith('.docx');
});
