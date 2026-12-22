<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * I testi di «La mia posizione» stanno in `lang/<lingua>/portale.php`, nelle quattro lingue, e le pagine li leggono con
 * `trans()` o `transChoice()`: nessuna frase è scritta nelle pagine.
 *
 * I testi di «La mia posizione» sono fissati qui parola per parola: sono i testi scelti con Vincenzo, e restano com'erano,
 * salvo le due parole del pulsante della rata, «Ho fatto il bonifico» e «Dettaglio», e i due badge della segnalazione, «Bonifico
 * in verifica» e «Da rivedere», come nelle bozze (22/11/2026, decisione 688). Il titolo e la spiegazione di «Come pagare» non ci
 * sono più: i dati del conto stanno nel bollettino di «Da pagare adesso» (1.13.0-beta.6, decisione 1630).
 * Dal compito 1 del portale il file ha anche le chiavi nuove: le fissa, con le prove sulle quattro lingue,
 * `tests/Feature/PortaleCondomini/PortaleTestiTest.php`.
 *
 * Nel core la vecchia dashboard del condòmino (`pages/dashboard/UserDashboard.vue`) non c'è più: le cifre della persona le mostra la Casa
 * (`pages/portale/Casa.vue`), ed è la Casa che si legge.
 */

use Illuminate\Support\Arr;

/** I file che il compito scrive o tocca: le pagine, i componenti, le regole e la Casa. */
function portaleFileDellePagine(): array
{
    $file = [resource_path('js/pages/portale/Casa.vue'), resource_path('js/lib/portale/posizione.ts')];
    foreach ([resource_path('js/pages/portale'), resource_path('js/components/portale')] as $cartella) {
        if (! is_dir($cartella)) {
            continue;
        }
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($cartella, FilesystemIterator::SKIP_DOTS)) as $f) {
            if (preg_match('/\.(vue|ts)$/', $f->getFilename()) && ! str_ends_with($f->getFilename(), '.test.ts')) {
                $file[] = $f->getPathname();
            }
        }
    }

    return array_values(array_unique(array_filter($file, 'is_file')));
}

function portaleTestiItaliani(): array
{
    return [
        'posizione' => [
            'titolo'          => 'La mia posizione',
            'scegli_palazzo'  => 'Condominio',
            'tutti_i_palazzi' => 'Tutti i condomini',
            'nessun_palazzo'  => 'Il tuo account non è collegato a nessun condominio.',
            'aggiornata_al'   => 'Situazione al :giorno',
        ],
        'riepilogo' => [
            'scaduto'              => 'Da pagare per le rate scadute',
            'da_pagare'            => 'Resta da pagare',
            'credito'              => 'Credito a tuo favore',
            'in_regola'            => 'Sei in regola',
            'prossima_rata'        => 'Prossima rata',
            'nessuna_rata'         => 'Nessuna rata da pagare',
            'non_ancora_richiesta' => 'non ancora richiesta',
            'rate_pagate'          => ':pagate di :totali rate pagate',
            'apri'                 => 'Vedi le rate',
        ],
        'rate' => [
            'scadenza' => 'Scadenza',
            'importo'  => 'Importo',
            'versato'  => 'Versato',
            'residuo'  => 'Resta da pagare',
            'credito'  => 'Credito',
            'ritardo'  => '{1} In ritardo di un giorno|[2,*] In ritardo di :giorni giorni',
            // Come nelle bozze, nella Casa e in «La mia posizione» (decisione di Vincenzo del 22/11/2026).
            'segnala'   => 'Ho fatto il bonifico',
            'dettaglio' => 'Dettaglio',
        ],
        'stati' => [
            'pagata'     => 'Pagata',
            'parziale'   => 'Pagata in parte',
            'da_pagare'  => 'Da pagare',
            'scaduta'    => 'Scaduta',
            'non_emessa' => 'Non ancora richiesta',
            'credito'    => 'A credito',
        ],
        // Il badge della riga, come nella bozza (decisione 688, 22/11/2026).
        'segnalazione' => [
            'in_verifica' => 'Bonifico in verifica',
            'rifiutata'   => 'Da rivedere',
        ],
        'come_pagare' => [
            'intestatario'   => 'Intestato a',
            'iban'           => 'IBAN',
            'copia'          => 'Copia l\'IBAN',
            'copiato'        => 'IBAN copiato',
            'non_copiato'    => 'Copia non riuscita: seleziona l\'IBAN e copialo a mano.',
            'conto_mancante' => 'L\'amministratore non ha ancora indicato il conto su cui versare.',
        ],
        'non_disponibile' => [
            'spenta'      => 'L\'amministratore non ha attivato la consultazione della situazione contabile per questo condominio.',
            'senza_piano' => 'Per questo condominio non ci sono ancora rate a tuo nome.',
        ],
        'dashboard' => [
            'titolo'      => 'La tua situazione',
            'descrizione' => 'Quanto resta da pagare e la prossima rata, condominio per condominio',
            'apri'        => 'Vai alla mia posizione',
        ],
    ];
}

test('il file italiano ha ancora i testi di «La mia posizione», parola per parola', function () {
    $file = lang_path('it/portale.php');

    expect(is_file($file))->toBeTrue('Manca lang/it/portale.php.');
    $testi = Arr::dot(require $file);
    foreach (Arr::dot(portaleTestiItaliani()) as $chiave => $testo) {
        expect($testi[$chiave] ?? null)->toBe($testo, "portale.{$chiave} è cambiata");
    }
});

test('le altre tre lingue hanno le chiavi di «La mia posizione», tutte piene', function (string $lingua) {
    $file = lang_path("{$lingua}/portale.php");
    expect(is_file($file))->toBeTrue("Manca lang/{$lingua}/portale.php.");

    $testi = Arr::dot(require $file);
    foreach (array_keys(Arr::dot(portaleTestiItaliani())) as $chiave) {
        expect(is_string($testi[$chiave] ?? null) && trim($testi[$chiave]) !== '')->toBeTrue("In {$lingua} la chiave portale.{$chiave} manca o è vuota.");
    }
})->with(['en', 'es', 'pt']);

test('le altre tre lingue sono tradotte, non una copia dell\'italiano', function (string $lingua) {
    $italiano = Arr::dot(portaleTestiItaliani());
    $uguali = [];
    foreach (Arr::only(Arr::dot(require lang_path("{$lingua}/portale.php")), array_keys($italiano)) as $chiave => $testo) {
        // Le frasi lunghe non possono essere uguali in due lingue; le parole corte («IBAN», «Banca» in portoghese) sì.
        if (mb_strlen($italiano[$chiave]) >= 25 && $testo === $italiano[$chiave]) {
            $uguali[] = $chiave;
        }
    }

    expect($uguali)->toBe([], "In {$lingua} queste frasi sono rimaste in italiano: " . implode(', ', $uguali));
})->with(['en', 'es', 'pt']);

test('i segnaposto restano gli stessi in ogni lingua', function (string $lingua) {
    $italiano = Arr::dot(portaleTestiItaliani());
    foreach (Arr::only(Arr::dot(require lang_path("{$lingua}/portale.php")), array_keys($italiano)) as $chiave => $testo) {
        preg_match_all('/:[a-z_]+/', $italiano[$chiave], $attesi);
        preg_match_all('/:[a-z_]+/', $testo, $trovati);
        expect(array_values(array_unique($trovati[0])))->toEqualCanonicalizing(array_values(array_unique($attesi[0])), "portale.{$chiave} in {$lingua}");
    }
})->with(['en', 'es', 'pt']);

test('le pagine esistono e leggono i testi dal file di lingua', function () {
    $file = portaleFileDellePagine();
    $nomi = array_map('basename', $file);

    // `RiepilogoPalazzo.vue` e `SceltaPalazzo.vue` non ci sono più: nessuna pagina li usava (tappa 16). `ComePagare.vue` nemmeno: dalla 1.13.0-beta.6
    // i dati del bonifico stanno nel bollettino di «Da pagare adesso», `ModuloDelBonifico.vue` (decisione 1630).
    foreach (['Posizione.vue', 'RateDellUnita.vue', 'ModuloDelBonifico.vue', 'ImportoEuro.vue', 'posizione.ts'] as $atteso) {
        expect($nomi)->toContain($atteso);
    }

    $usate = [];
    foreach ($file as $f) {
        preg_match_all('/\b(?:trans|transChoice|wTrans)\(\s*[\'"`](portale\.[a-z_.]+)[\'"`]/', file_get_contents($f), $m);
        $usate = array_merge($usate, $m[1]);
    }
    $usate = array_values(array_unique($usate));
    expect($usate)->not->toBe([], 'Nessuna pagina legge una chiave di portale.php.');

    $testi = ['portale' => require lang_path('it/portale.php')];
    foreach ($usate as $chiave) {
        expect(Arr::has($testi, $chiave))->toBeTrue("La chiave {$chiave} è usata in una pagina e manca in lang/it/portale.php.");
    }

    // Le due parole del pulsante della rata le sceglie una regola, e la regola nomina le due chiavi.
    $regole = file_get_contents(resource_path('js/lib/portale/posizione.ts'));
    foreach (['portale.rate.segnala', 'portale.rate.dettaglio'] as $chiave) {
        expect(preg_match('/[\'"`]' . preg_quote($chiave, '/') . '[\'"`]/', $regole))->toBe(1, "La chiave {$chiave} non è in posizione.ts.");
    }
});

test('nessuna frase dei testi è scritta dentro una pagina', function () {
    $frasi = array_filter(Arr::dot(portaleTestiItaliani()), fn (string $t) => mb_strlen($t) >= 12 && ! str_contains($t, '|'));
    $trovate = [];
    foreach (portaleFileDellePagine() as $f) {
        $sorgente = file_get_contents($f);
        foreach ($frasi as $chiave => $frase) {
            if (str_contains($sorgente, $frase) || str_contains($sorgente, str_replace('\'', '&#39;', $frase))) {
                $trovate[] = basename($f) . ': portale.' . $chiave;
            }
        }
    }

    expect($trovate)->toBe([], 'Frasi scritte nelle pagine invece che in lang/: ' . implode('; ', $trovate));
});

test('nessuna pagina divide o moltiplica per cento', function () {
    $trovate = [];
    foreach (portaleFileDellePagine() as $f) {
        if (preg_match('/[\w)\]]\s*[\/*]\s*100\b/', file_get_contents($f))) {
            $trovate[] = basename($f);
        }
    }

    expect($trovate)->toBe([], 'Gli importi arrivano in centesimi e si scrivono con useCurrencyFormatter: ' . implode(', ', $trovate));
});
