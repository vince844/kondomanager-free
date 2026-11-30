<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/*
 * Coda 235 — quando il database non si raggiunge, la causa si dice: quale guasto, e se aspettare serve.
 *
 * I messaggi sono quelli che PDO solleva con il driver MySQL. «Definitiva» vuol dire che aspettare non la guarisce
 * (utente, password, database): chi installa deve correggere i valori, e l'attesa si ferma subito.
 */

use App\Support\Errori\CausaDellaConnessione;
use App\Support\Errori\RegistroDegliErrori;

function ccGuasto(string $messaggio, int $codice = 0): PDOException
{
    return new PDOException($messaggio, $codice);
}

it('riconosce utente o password sbagliati, ed è definitiva', function () {
    $causa = CausaDellaConnessione::di(ccGuasto("SQLSTATE[HY000] [1045] Access denied for user 'kondomanager'@'172.18.0.3' (using password: YES)", 1045));

    expect($causa['frase'])->toContain("rifiuta l'accesso")->toContain('utente o password sbagliati')
        ->and($causa['codice'])->toBe(1045)
        ->and($causa['tipo'])->toBe(CausaDellaConnessione::CREDENZIALI)
        ->and($causa['definitiva'])->toBeTrue();
});

it('il database che non esiste o che l\'utente non vede è definitivo', function (string $messaggio, int $codice) {
    $causa = CausaDellaConnessione::di(ccGuasto($messaggio, $codice));

    expect($causa['frase'])->toBe('il database non esiste o l\'utente non lo vede')
        ->and($causa['codice'])->toBe($codice)
        ->and($causa['tipo'])->toBe(CausaDellaConnessione::DATABASE)
        ->and($causa['definitiva'])->toBeTrue();
})->with([
    '1049' => ["SQLSTATE[HY000] [1049] Unknown database 'kondomanager'", 1049],
    '1044' => ["SQLSTATE[HY000] [1044] Access denied for user 'kondomanager'@'%' to database 'altro'", 1044],
]);

it('la porta che rifiuta è «non ancora», non definitiva', function () {
    $causa = CausaDellaConnessione::di(ccGuasto('SQLSTATE[HY000] [2002] Connection refused', 2002));

    expect($causa['frase'])->toContain('non risponde ancora')
        ->and($causa['tipo'])->toBe(CausaDellaConnessione::IRRAGGIUNGIBILE)
        ->and($causa['definitiva'])->toBeFalse();
});

it('il nome dell\'host che non si trova lo dice, e si aspetta lo stesso', function () {
    $causa = CausaDellaConnessione::di(ccGuasto('SQLSTATE[HY000] [2002] php_network_getaddresses: getaddrinfo for dbb failed: nodename nor servname provided', 2002));

    expect($causa['frase'])->toContain('il nome dell\'host non si trova')
        ->and($causa['tipo'])->toBe(CausaDellaConnessione::HOST)
        ->and($causa['definitiva'])->toBeFalse();
});

it('legge la causa anche dall\'eccezione che la avvolge', function () {
    $causa = CausaDellaConnessione::di(new RuntimeException('Errore (Connection: mysql)', 0, ccGuasto("SQLSTATE[HY000] [1045] Access denied for user 'x'@'y'", 1045)));

    expect($causa['codice'])->toBe(1045)->and($causa['definitiva'])->toBeTrue();
});

it('ogni segno di connessione che il registro degli errori riconosce ha la sua frase', function () {
    // L'elenco del registro risponde a «è il database?», questa classe a «quale guasto?»: restano due, e
    // questa prova tiene la seconda in pari con la prima.
    $segni = (new ReflectionClassConstant(RegistroDegliErrori::class, 'CONNESSIONE_MANCATA'))->getValue();

    $senzaFrase = [];
    foreach ($segni as $segno) {
        if (CausaDellaConnessione::di(ccGuasto('SQLSTATE[HY000] prova '.$segno.' prova'))['tipo'] === CausaDellaConnessione::ALTRO) {
            $senzaFrase[] = $segno;
        }
    }

    expect($segni)->not->toBeEmpty()->and($senzaFrase)->toBe([]);
});

it('un guasto che non è di connessione resta «altro», senza codice inventato', function () {
    $causa = CausaDellaConnessione::di(new RuntimeException('Base table or view already exists: 1050 Table \'users\''));

    expect($causa['tipo'])->toBe(CausaDellaConnessione::ALTRO)
        ->and($causa['codice'])->toBeNull()
        ->and($causa['definitiva'])->toBeFalse();
});

it('la password configurata, se comparisse nel messaggio, esce come ***', function () {
    $finto = 'SQLSTATE[HY000] [2002] mysql://kondo:Segreta!2026@db:3306 non risponde';

    expect(CausaDellaConnessione::senzaPassword($finto, 'Segreta!2026'))->toContain('kondo:***@db')->not->toContain('Segreta!2026')
        ->and(CausaDellaConnessione::senzaPassword($finto, null))->toBe($finto)
        ->and(CausaDellaConnessione::senzaPassword($finto, ''))->toBe($finto);
});
