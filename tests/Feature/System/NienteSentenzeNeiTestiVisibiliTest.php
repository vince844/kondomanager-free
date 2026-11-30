<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Coda 886 — nessuna sentenza in ciò che si vede (schermate, guide, stampe, email, messaggi del server), solo gli articoli di legge.
 *
 * La guardia legge `app/`, `resources/js` (senza le prove), `resources/views` e `lang`, toglie i commenti e cerca «Cass.», «Cassazione» e «sez. un.».
 * Nei commenti la sentenza resta, ed è giusto: dice da dove viene una regola. Le novità già uscite (`resources/data/changelogs`) non si leggono.
 *
 * Che cosa non copre: un richiamo senza quelle parole («alcune sentenze», «la giurisprudenza»), che non è la citazione di una pronuncia.
 */

/** Le forme di una citazione: «Cass.» (anche «Cass. SU», «Cass. civ.»), «Cassazione», «sez. un.», «sezioni unite». */
const NSV_CITAZIONE = '/\bCass\.|\b(?i:cassazione)\b|(?i:\bsez\.\s*un\.|\bsezioni\s+unite\b|\bss\.\s?uu\.)/u';

/** Le cartelle dei testi visibili. */
const NSV_CARTELLE = ['app', 'resources/js', 'resources/views', 'lang'];

/**
 * Il sorgente senza i commenti, con le stesse righe di prima (il numero di riga di ciò che si trova resta quello del file). Il PHP si legge con il suo
 * tokenizzatore; il resto (Vue, TypeScript, Blade, JSON) con tre forme: `<!-- -->` e `{{-- --}}`, `/* … *\/` e `// …` a inizio riga o dopo uno spazio.
 */
function nsvSenzaCommenti(string $sorgente, string $file): string
{
    $vuoto = fn (string $commento): string => str_repeat("\n", substr_count($commento, "\n"));

    if (str_ends_with($file, '.php') && ! str_ends_with($file, '.blade.php')) {
        $pulito = '';
        foreach (token_get_all($sorgente) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                $pulito .= $vuoto($token[1]);

                continue;
            }
            $pulito .= is_array($token) ? $token[1] : $token;
        }

        return $pulito;
    }

    $sorgente = preg_replace_callback('/<!--.*?-->|\{\{--.*?--\}\}/s', fn ($m) => $vuoto($m[0]), $sorgente);
    // `image/*` e `'/admin/*'` non aprono un commento: prima di `/*` non ci può stare una lettera, una virgoletta, una barra o un asterisco.
    $sorgente = preg_replace_callback('#(?<![\w"\'`/*])/\*.*?\*/#s', fn ($m) => $vuoto($m[0]), $sorgente);

    return preg_replace('#(?<=^|\s)//[^\n]*#m', '', $sorgente);
}

/** @return list<string> i file dei testi visibili, come percorsi relativi alla radice del programma */
function nsvFileVisibili(): array
{
    $file = [];
    foreach (NSV_CARTELLE as $cartella) {
        $radice = base_path($cartella);
        if (! is_dir($radice)) {
            continue;
        }
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($radice, FilesystemIterator::SKIP_DOTS)) as $voce) {
            $relativo = str_replace(base_path() . '/', '', $voce->getPathname());
            if (preg_match('/\.(php|vue|ts|js|json)$/', $relativo) !== 1) {
                continue;
            }
            // Le prove non si vedono: i file `.test.`/`.spec.`, le cartelle `__tests__` e gli aiuti di `resources/js/test`.
            if (preg_match('#\.(test|spec)\.[tj]s$|/__tests__/|^resources/js/test/#', $relativo) === 1) {
                continue;
            }
            $file[] = $relativo;
        }
    }
    sort($file);

    return $file;
}

it('in schermate, guide, stampe, email e messaggi del server non c\'è la citazione di una sentenza', function () {
    $file = nsvFileVisibili();
    $trovate = [];
    foreach ($file as $relativo) {
        $righe = explode("\n", nsvSenzaCommenti(file_get_contents(base_path($relativo)), $relativo));
        foreach ($righe as $i => $riga) {
            if (preg_match(NSV_CITAZIONE, $riga, $m, PREG_OFFSET_CAPTURE) === 1) {
                $trovate[] = sprintf('%s:%d «%s»', $relativo, $i + 1, trim(mb_strcut($riga, max(0, $m[0][1] - 60), 110)));
            }
        }
    }

    // Una guardia che non legge niente passa sempre: i file letti sono centinaia.
    expect(count($file))->toBeGreaterThan(500)
        ->and($trovate)->toBe([]);
});

it('la guardia distingue il testo dai commenti, e non si ferma su «image/*» né su un indirizzo', function () {
    $php = "<?php\n// Cass. 1/2000 in un commento\n/** Cassazione in un docblock */\n\$frase = 'regola (Cass. 2/2000)';\n";
    expect(preg_match_all(NSV_CITAZIONE, nsvSenzaCommenti($php, 'app/X.php')))->toBe(1);

    $vue = <<<'VUE'
<script setup lang="ts">
// Cass. 3/2000
/* sez. un. in un commento */
const accept = 'image/*';
const frase = 'si legge (Cassazione 4/2000)'; // Cass. 5/2000
</script>
<template>
    <!-- Cass. 6/2000 -->
    <a href="https://esempio.it">l'unità: Sez. Un. 7/2000</a>
</template>
VUE;
    $pulito = nsvSenzaCommenti($vue, 'resources/js/X.vue');
    expect(preg_match_all(NSV_CITAZIONE, $pulito))->toBe(2)
        ->and(substr_count($pulito, "\n"))->toBe(substr_count($vue, "\n"))
        ->and($pulito)->toContain('https://esempio.it')
        ->and(preg_match(NSV_CITAZIONE, 'La cassa del condominio. Cassa. Una classe.'))->toBe(0);

    $blade = "{{-- Cass. 8/2000 --}}\n<p>@php // Cass. 9/2000\n@endphp Cass. 10/2000</p>";
    expect(preg_match_all(NSV_CITAZIONE, nsvSenzaCommenti($blade, 'resources/views/x.blade.php')))->toBe(1);
});
