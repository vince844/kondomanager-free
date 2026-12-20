<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # La pulizia del testo, da sola (`TestoFormattato`, 1.13.0-beta.5)
 *
 * `sanifica` tiene gli 11 tag dell'editor senza attributi e butta via il resto; il testo semplice dei condòmini, che
 * può avere un «<» che non è un tag, resta com'è. `inTesto` dà la descrizione senza tag a chi la mostra come testo.
 */

use App\Support\TestoFormattato;

test('i tag pericolosi si tolgono con il loro contenuto, anche uno dentro l\'altro', function (string $sporco, string $atteso) {
    expect(TestoFormattato::sanifica($sporco))->toBe($atteso);
})->with([
    'svg con script'          => ['<svg><script>alert(1)</script></svg>ciao', 'ciao'],
    'svg con onload'          => ['<p>prima</p><svg/onload=alert(1)>', '<p>prima</p>'],
    'iframe'                  => ['<p>a</p><iframe src="https://esempio.it"></iframe>', '<p>a</p>'],
    'style'                   => ['<style>p{color:red}</style>testo', 'testo'],
    'script spezzato'         => ['<scr<script>ipt>alert(1)</script>', '&lt;scr'],
    'script senza chiusura'   => ['<p>ciao</p><script', '<p>ciao</p>'],
    'object'                  => ['<object data="x"></object>fine', 'fine'],
    'embed, con ciò che segue' => ['<p>a</p><embed src="x">resto', '<p>a</p>'],
]);

test('gli attributi cadono sempre, anche sui tag ammessi e scritti senza spazi', function (string $sporco, string $atteso) {
    expect(TestoFormattato::sanifica($sporco))->toBe($atteso);
})->with([
    'onclick'               => ['<p onclick="alert(1)">ciao</p>', '<p>ciao</p>'],
    'style'                 => ['<strong style="color:red">forte</strong>', '<strong>forte</strong>'],
    'img con onerror'       => ['<p>foto</p><img src=x onerror=alert(1)>', '<p>foto</p>'],
    'img senza spazi'       => ['<img/src=x/onerror=alert(1)>', ''],
    'link javascript'       => ['<a href="javascript:alert(1)">Link</a>', 'Link'],
    'math con xlink'        => ['<math><mi xlink:href="javascript:alert(1)">x</mi></math>', 'x'],
    'b e i diventano strong ed em' => ['<b>uno</b> <i>due</i>', '<strong>uno</strong> <em>due</em>'],
]);

test('commenti HTML e tag chiusi male', function (string $sporco, string $atteso) {
    expect(TestoFormattato::sanifica($sporco))->toBe($atteso);
})->with([
    'commento'          => ['<!-- nascosto -->ciao', 'ciao'],
    'commento nel testo' => ['<p>uno<!-- <script>alert(1)</script> -->due</p>', '<p>unodue</p>'],
    'annidati male'     => ['<p><b>x</p></b>', '<p><strong>x</strong></p>'],
    'b non chiuso'      => ['<p>testo <b>forte</p>', '<p>testo <strong>forte</strong></p>'],
]);

test('un testo che dopo la pulizia è vuoto diventa vuoto, e `required` lo rifiuta', function (string $sporco) {
    expect(TestoFormattato::sanifica($sporco))->toBe('');
})->with(['<p></p>', '<p><br></p>', '<p>   </p>', '<script>alert(1)</script>', '<img src=x onerror=alert(1)>', '   ']);

test('il testo semplice resta com\'è, anche con un «<» che non è un tag', function (string $testo) {
    expect(TestoFormattato::sanifica($testo))->toBe($testo);
})->with([
    'righe'                 => ["Prima riga.\n\nSeconda riga."],
    'a<b'                   => ['se a<b allora'],
    'un minore e un numero' => ['x<5 e y>3'],
    'virgolette'            => ['Il tecnico ha detto <<domani>>'],
    'una parola fra < e >'  => ['Vedi <allegato> e basta'],
    'b non chiuso alla fine' => ['scrivo a <b'],
    'entità già scritte'    => ['&lt;script&gt;'],
    'e commerciale'         => ['Rossi & figli'],
]);

test('un «<» che non è un tag resta testo anche accanto a un tag vero', function () {
    expect(TestoFormattato::sanifica('se a<b allora <p>x</p>'))->toBe('se a&lt;b allora <p>x</p>');
});

test('un tag scritto a metà con un attributo non passa per testo', function () {
    // «=» dopo il «<»: è un attributo, non un testo. Va alla pulizia: l'attributo cade, il tag resta vuoto.
    expect(TestoFormattato::sanifica('a <b onmouseover=alert(1)'))->toBe('a <strong></strong>')
        ->and(TestoFormattato::sanifica('<script x'))->toBe('');
});

test('inTesto toglie i tag dell\'editor, va a capo dopo paragrafi, titoli e voci, e rimette i caratteri', function () {
    $html = '<h2>Avviso</h2><p>Acqua &amp; gas <strong>giovedì</strong></p><ul><li>uno</li><li>due</li></ul><p>a&lt;b</p>';

    expect(TestoFormattato::inTesto($html))->toBe("Avviso\nAcqua & gas giovedì\nuno\ndue\n\na<b")
        ->and(TestoFormattato::inTesto('<p>riga<br>sotto</p>'))->toBe("riga\nsotto");
});

test('inTesto lascia com\'è il testo semplice, scritto prima dell\'editor o dal condòmino', function () {
    expect(TestoFormattato::inTesto("Riga uno\n\nRiga due"))->toBe("Riga uno\n\nRiga due")
        ->and(TestoFormattato::inTesto('Rossi &amp; figli'))->toBe('Rossi &amp; figli')
        ->and(TestoFormattato::inTesto('se a<b allora'))->toBe('se a<b allora')
        ->and(TestoFormattato::inTesto(null))->toBe('');
});
