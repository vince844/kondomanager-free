<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * I percorsi che le prove leggono hanno le maiuscole delle cartelle vere (Coda 828).
 *
 * Su un disco che non distingue le maiuscole (il Mac di serie, Windows) una prova che scrive la cartella dei file finti con la minuscola passa;
 * su Linux non trova il file e fallisce. Chi contribuisce, o la verifica automatica, vedrebbe rosso dove l'autore ha visto verde.
 *
 * La guardia legge ogni stringa fra apici o apici inversi che comincia con la cartella delle prove, in tutti i file PHP delle prove, e confronta
 * i nomi segmento per segmento con quelli veri del disco. Segnala solo il caso in cui il nome esiste con altre maiuscole: un percorso che
 * non esiste affatto (un file che la prova crea, un esempio) non è affare suo.
 *
 * Cosa NON copre: i percorsi composti a pezzi (`'tests/Fixtures/'.$nome`) sono controllati solo fino al primo pezzo variabile; le prove in
 * JavaScript sotto `resources/js` e i percorsi che non cominciano dalla cartella delle prove non si guardano.
 */

/** Il nome di un segmento esiste solo con altre maiuscole: la prova che funziona sul Mac e non su Linux. */
function pezzoConAltreMaiuscole(string $radice, string $percorso): bool
{
    $qui = $radice;

    foreach (explode('/', trim($percorso, '/')) as $pezzo) {
        if ($pezzo === '' || ! is_dir($qui)) {
            return false;
        }

        $nomi = scandir($qui);

        if (! in_array($pezzo, $nomi, true)) {
            foreach ($nomi as $nome) {
                if (strcasecmp($nome, $pezzo) === 0) {
                    return true;
                }
            }

            return false;
        }

        $qui .= '/'.$pezzo;
    }

    return false;
}

/**
 * I percorsi con le maiuscole sbagliate nelle prove sotto `$radice`, come «file: percorso», e quanti percorsi si sono letti in tutto.
 *
 * @return array{sbagliati: list<string>, letti: int}
 */
function percorsiDelleProveConAltreMaiuscole(string $radice): array
{
    $sbagliati = [];
    $letti = 0;
    $file = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($radice.'/tests', FilesystemIterator::SKIP_DOTS));

    foreach ($file as $uno) {
        if (! str_ends_with((string) $uno, '.php')) {
            continue;
        }

        preg_match_all('#[\'"`](tests/[A-Za-z0-9_./-]+)#', (string) file_get_contents((string) $uno), $trovati);

        foreach ($trovati[1] as $percorso) {
            $percorso = rtrim($percorso, '.');
            $letti++;

            if (pezzoConAltreMaiuscole($radice, $percorso)) {
                $sbagliati[] = substr((string) $uno, strlen($radice) + 1).': '.$percorso;
            }
        }
    }

    $sbagliati = array_values(array_unique($sbagliati));
    sort($sbagliati);

    return ['sbagliati' => $sbagliati, 'letti' => $letti];
}

it('le prove scrivono i percorsi con le maiuscole delle cartelle vere', function () {
    $esito = percorsiDelleProveConAltreMaiuscole(base_path());

    // Se la lettura smette di riconoscere i percorsi, la guardia sarebbe verde per aver guardato il vuoto.
    expect($esito['letti'])->toBeGreaterThan(100)
        ->and($esito['sbagliati'])->toBe([], "Percorsi con le maiuscole diverse da quelle vere (rossi su Linux):\n".implode("\n", $esito['sbagliati']));
});

it('la guardia delle maiuscole morde: un percorso che esiste solo con altre maiuscole si vede, uno giusto o inesistente no', function () {
    $radice = sys_get_temp_dir().'/km_maiuscole_'.uniqid();
    mkdir($radice.'/tests/Fixtures', 0777, true);
    file_put_contents($radice.'/tests/Fixtures/a.txt', 'a');
    // Il pezzo «tests» è composto a metà perché la guardia legge anche questo file: scritto intero, si segnalerebbe da sé.
    $prova = 'tes'.'ts/';
    file_put_contents(
        $radice.'/tests/UnaTest.php',
        "<?php\n'{$prova}Fixtures/a.txt';\n'{$prova}fixtures/a.txt';\n// `{$prova}Fixtures/A.TXT`.\n'{$prova}Fixtures/non_esiste.txt';\n"
    );

    try {
        expect(percorsiDelleProveConAltreMaiuscole($radice))->toBe([
            'sbagliati' => ["tests/UnaTest.php: {$prova}Fixtures/A.TXT", "tests/UnaTest.php: {$prova}fixtures/a.txt"],
            'letti' => 4,
        ]);
    } finally {
        unlink($radice.'/tests/Fixtures/a.txt');
        unlink($radice.'/tests/UnaTest.php');
        rmdir($radice.'/tests/Fixtures');
        rmdir($radice.'/tests');
        rmdir($radice);
    }
});
