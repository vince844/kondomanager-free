<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.6, Coda 1177 (decisione 1578): nei testi che si leggono non c'è più «Wallet». Dove si parla della pagina in cui i saldi si scrivono si dice
 * il suo nome, «Saldi iniziali», fra virgolette, e non «la pagina dei saldi»; dove si parla di un saldo che nessun piano ha ancora preso, «fra i saldi
 * liberi». E il nome della pagina ha una lettera sola: «Saldi iniziali», non «Saldi Iniziali».
 *
 * La prova legge le stringhe e l'HTML fuori da `<?php` dei file PHP di `app/`, `config/`, `routes/` e `lang/it` (`token_get_all`: i commenti non contano,
 * dicono il codice) e i modelli Blade di `resources/views` senza i commenti. Per i Blade, che `token_get_all` non legge, i commenti si tolgono a mano:
 * `{{-- --}}`, `/* *\/` e `//` fino a capo.
 *
 * Che cosa resta fuori, e perché:
 * - i nomi nel codice: una stringa fatta solo di lettere minuscole, cifre e trattini bassi è una chiave o un nome (`'wallet'`, `'a_suo_credito_nel_wallet'`),
 *   come le variabili dei Blade (`$creditoNelWallet`);
 * - `database/`: il commento della colonna `saldi.passaggio_id` è nello schema, e una migrazione già lanciata non si rilancia;
 * - `lang/en`, `lang/es`, `lang/pt`: il gestionale è solo in italiano, e in inglese «wallet» è una parola sua;
 * - i changelog delle versioni uscite (`resources/data/changelogs`), che sono la storia come è stata pubblicata;
 * - i testi delle pagine Vue e TypeScript, che guarda la prova accanto (`resources/js/lib/nienteWallet.test.ts`).
 */
function nw6Radice(string $percorso = ''): string
{
    return dirname(__DIR__, 3) . ($percorso === '' ? '' : '/' . $percorso);
}

/** @return list<string> I file sotto la cartella che finiscono con il suffisso, in ordine. */
function nw6File(string $cartella, string $suffisso): array
{
    $file = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(nw6Radice($cartella), FilesystemIterator::SKIP_DOTS)) as $f) {
        $p = $f->getPathname();
        if (str_ends_with($p, $suffisso) && ($suffisso === '.blade.php' || ! str_ends_with($p, '.blade.php'))) {
            $file[] = $p;
        }
    }
    sort($file);

    return $file;
}

/** Una stringa che è un nome nel codice, non un testo: solo minuscole, cifre e trattini bassi fra gli apici. */
function nw6ENome(string $letterale): bool
{
    return (bool) preg_match('/^([\'"])[a-z0-9_]+\1$/', $letterale);
}

/** @return list<string> I file PHP che la prova legge (non i Blade). */
function nw6FilePhp(): array
{
    return [...nw6File('app', '.php'), ...nw6File('config', '.php'), ...nw6File('routes', '.php'), ...nw6File('lang/it', '.php')];
}

/**
 * I testi di un sorgente PHP che il modello trova, con la riga: le stringhe (non i nomi) e l'HTML fuori da `<?php`.
 *
 * @return list<string>
 */
function nw6TestiDi(string $sorgente, string $modello): array
{
    $trovati = [];
    foreach (token_get_all($sorgente) as $t) {
        if (! is_array($t) || ! in_array($t[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML], true)
            || ($t[0] !== T_INLINE_HTML && nw6ENome($t[1]))) {
            continue;
        }
        if (preg_match($modello, $t[1])) {
            $trovati[] = $t[2] . ' ' . mb_substr(preg_replace('/\s+/u', ' ', $t[1]), 0, 140);
        }
    }

    return $trovati;
}

/**
 * I testi dei file PHP che il modello trova, con file e riga.
 *
 * @return list<string>
 */
function nw6StringhePhp(string $modello): array
{
    $trovate = [];
    foreach (nw6FilePhp() as $file) {
        foreach (nw6TestiDi(file_get_contents($file), $modello) as $testo) {
            $trovate[] = str_replace(nw6Radice() . '/', '', $file) . ':' . $testo;
        }
    }

    return $trovate;
}

/** Un modello Blade senza i commenti, con gli a capo al loro posto (i numeri delle righe restano quelli del file). */
function nw6BladeSenzaCommenti(string $sorgente): string
{
    $bianco = fn (array $m) => preg_replace('/[^\n]/u', ' ', $m[0]);
    $s = preg_replace_callback('/\{\{--.*?--\}\}/s', $bianco, $sorgente);
    $s = preg_replace_callback('#/\*.*?\*/#s', $bianco, $s);

    return preg_replace('#(^|[^:\'"\\\\])//[^\n]*#m', '$1', $s);
}

/**
 * Le righe dei Blade che il modello trova fuori dai commenti, senza le variabili e le chiavi (`$creditoNelWallet`, `'a_suo_credito_nel_wallet'`).
 *
 * @return list<string>
 */
function nw6RigheBlade(string $modello): array
{
    $trovate = [];
    foreach (nw6File('resources/views', '.blade.php') as $file) {
        foreach (explode("\n", nw6BladeSenzaCommenti(file_get_contents($file))) as $i => $riga) {
            $senzaNomi = preg_replace(['/\$\w+/', '/([\'"])[a-z0-9_]+\1/'], ' ', $riga);
            if (preg_match($modello, $senzaNomi)) {
                $trovate[] = str_replace(nw6Radice() . '/', '', $file) . ':' . ($i + 1) . ' ' . mb_substr(trim($riga), 0, 140);
            }
        }
    }

    return $trovate;
}

it('nessun testo dei file PHP di app/, config/, routes/ e lang/it dice «Wallet»: si dice «Saldi iniziali» o «fra i saldi liberi»', function () {
    $trovate = nw6StringhePhp('/wallet/i');

    expect($trovate)->toBe([], count($trovate) . " stringhe con «Wallet»:\n" . implode("\n", $trovate));
});

it('nessun modello Blade dice «Wallet» fuori dai commenti', function () {
    $trovate = nw6RigheBlade('/wallet/i');

    expect($trovate)->toBe([], count($trovate) . " righe con «Wallet»:\n" . implode("\n", $trovate));
});

it('il nome della pagina è «Saldi iniziali», con la minuscola, nelle stringhe di app/ e lang/it e nei Blade', function () {
    $trovate = [...nw6StringhePhp('/Saldi Iniziali/'), ...nw6RigheBlade('/Saldi Iniziali/')];

    expect($trovate)->toBe([], count($trovate) . " testi con «Saldi Iniziali»:\n" . implode("\n", $trovate));
});

it('la pagina si chiama con il suo nome, «Saldi iniziali», non «la pagina dei saldi», nei testi PHP e nei Blade', function () {
    $trovate = [...nw6StringhePhp('/pagina dei saldi/i'), ...nw6RigheBlade('/pagina dei saldi/i')];

    expect($trovate)->toBe([], count($trovate) . " testi con «la pagina dei saldi»:\n" . implode("\n", $trovate));
});

it('controprova — i buchi chiusi: config/ e routes/ si leggono, l\'HTML fuori da <?php e «la pagina dei saldi» si trovano', function () {
    $letti = nw6FilePhp();
    expect($letti)->toContain(nw6Radice('config/app.php'))
        ->and($letti)->toContain(nw6Radice('routes/web.php'))
        ->and($letti)->toContain(nw6Radice('app/Models/Saldo.php'))
        ->and($letti)->toContain(nw6Radice('lang/it/gestionale.php'));

    // L'HTML di un file PHP fuori da `<?php`, prima e dopo un blocco di codice.
    $sorgente = "<p>Il saldo è nel Wallet.</p>\n<?php \$a = 'saldo'; ?>\n<span>Correggi dalla pagina dei saldi</span>\n";
    expect(nw6TestiDi($sorgente, '/wallet/i'))->toBe(['1 <p>Il saldo è nel Wallet.</p> '])
        ->and(nw6TestiDi($sorgente, '/pagina dei saldi/i'))->toBe(['3 <span>Correggi dalla pagina dei saldi</span> '])
        ->and(nw6TestiDi("<?php \$f = 'si scrivono nella Pagina dei saldi';", '/pagina dei saldi/i'))->toBe(["1 'si scrivono nella Pagina dei saldi'"])
        // Un nome resta un nome; un commento non conta.
        ->and(nw6TestiDi("<?php \$k = 'nel_wallet'; // dal Wallet\n", '/wallet/i'))->toBe([]);
});

it('controprova — le chiavi e le variabili passano, i commenti dei Blade non contano, una frase sì', function () {
    expect(nw6ENome("'wallet'"))->toBeTrue()
        ->and(nw6ENome("'a_suo_credito_nel_wallet'"))->toBeTrue()
        ->and(nw6ENome("'Rimuovere questo saldo dal wallet?'"))->toBeFalse()
        ->and(nw6ENome("'Wallet saldi'"))->toBeFalse();

    $blade = "{{-- il credito nel Wallet --}}\n@php(\$x = \$creditoNelWallet) // nel Wallet\n<td>{{ 'a suo credito nel Wallet' }}</td>\n<a href=\"https://esempio.it/wallet\">";
    $righe = explode("\n", nw6BladeSenzaCommenti($blade));

    expect(preg_match('/wallet/i', $righe[0]))->toBe(0)
        ->and(preg_match('/wallet/i', preg_replace('/\$\w+/', ' ', $righe[1])))->toBe(0)
        ->and(preg_match('/wallet/i', $righe[2]))->toBe(1)
        ->and($righe[3])->toContain('https://esempio.it/wallet');
});
