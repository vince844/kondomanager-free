<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La segnalazione del bonifico usa la finestra di oggi, e non ne costruisce una seconda (decisione di Vincenzo del
 * 14/11/2026: «deve essere praticamente uguale»), da «La mia posizione» e dalla Casa.
 *
 * Sono prove che leggono i file del portale: dicono ciò che un vitest non vede, cioè che cosa nel portale *non* c'è.
 *
 * Compito 1 del portale: la finestra della rata si apre da due pagine, `Posizione.vue` e `Casa.vue`, una per pagina; il
 * telaio ha le sue finestre (il foglio «Altro», «Aspetto», le guide), che non sono la finestra della rata. E «Esci» del
 * portale (`lib/portale/esci.ts`) manda la richiesta di uscita, come «Esci» dello studio.
 *
 * Compito 2 del portale: la finestra «Dai la delega» (`FinestraDelega.vue`) è una finestra sua, non quella della rata; le
 * richieste della delega (la ricerca, l'invio, la revoca) le manda `lib/portale/delega.ts`, e solo lui, agli indirizzi che
 * riceve nei dati (lo guarda `tests/Feature/PortaleCondomini/PortaleAssembleeTestiTest.php`).
 *
 * Compito 5 del portale: la finestra «Nuova segnalazione» (`FinestraNuovaSegnalazione.vue`) è una finestra sua; le richieste
 * delle segnalazioni (la segnalazione nuova, il commento, «Elimina», «Aggiungi una foto») le manda
 * `lib/portale/segnalazioni.ts`, e solo lui (lo guarda `tests/Feature/PortaleCondomini/PortaleSegnalazioniTestiTest.php`).
 * Con «Esci» e la delega, sono le sole richieste del portale.
 *
 * Compito 7 del portale: la finestra «Elimina l'account» (`FinestraEliminaAccount.vue`) è una finestra sua; le richieste del
 * profilo (il nome e l'email, la password, gli avvisi, «Elimina l'account», i dati della pagina di benvenuto) le manda
 * `lib/portale/profilo.ts`, e solo lui (lo guarda `tests/Feature/PortaleCondomini/PortaleProfiloTestiTest.php`).
 * Con «Esci», la delega e le segnalazioni, sono le sole richieste del portale.
 *
 * Compito 8 del portale: le finestre dei due passaggi (`FinestraDuePassaggi.vue`, `FinestraDisattiva.vue`) sono finestre loro; le
 * richieste, in JSON, le manda `lib/portale/duePassaggi.ts`, e solo lui (lo guarda `PortaleDuePassaggiTestiTest.php`).
 *
 * Compito 4 del portale: le richieste della Bacheca (presa visione e commenti) le manda `lib/portale/bacheca.ts`, e solo lui
 * (lo guarda `PortaleBachecaTestiTest.php`). La rotta della segnalazione del bonifico (`report_payment` / `segnala-pagamento`)
 * resta vietata ovunque nel portale, compresi i moduli autorizzati.
 *
 * I ritocchi del 25/11 (entrati con la decisione 907) aggiungono tre cose: l'agenda apre la stessa finestra della rata
 * (`pages/portale/agenda/Agenda.vue`), il profilo ha la sua finestra per chiedere allo studio di correggere i dati
 * (`FinestraCorrezioneDati.vue`) e la richiesta la manda `lib/portale/correzioneDati.ts`, e solo lui (lo guarda
 * `FinestraCorrezioneDati.test.ts`): i moduli autorizzati diventano sette (otto dalla tappa 16 della 1.13.0-beta.5, con `ModuloEventoDelCondomino.vue`).
 *
 * La cifra unica (1.13.0-beta.6, Coda 1054, decisione 1611): la finestra «Ho fatto il bonifico» (`FinestraDelBonifico.vue`) è una finestra sua, una sola
 * per tutto il portale, con le rate di uno stesso bonifico da spuntare; non è la finestra della rata, che resta quella di oggi e non manda più niente
 * (dalla rata si va a «La mia posizione» con la rata spuntata). Manda una richiesta sola, alla rotta nuova `user.posizione.bonifico`: è il nono modulo
 * autorizzato, e la sua guardia dice che non manda altro. La rotta di prima (`report_payment`) resta vietata ovunque nel portale, anche lì.
 */

/** I nove moduli del portale autorizzati alle richieste generiche di scrittura (ciascuno ha la sua guardia dedicata). */
// Dalla tappa 16 della 1.13.0-beta.5 il modulo dell'evento del condòmino sta in components/portale/moduli (prima era dentro pages/eventi/user, fuori
// da queste cartelle): manda il nuovo evento e la modifica, mai il bonifico (la prova della rotta qui sotto vale anche per lui). Dalla 1.13.0-beta.6
// (decisione 1611, Coda 1054) la finestra «Ho fatto il bonifico» manda la segnalazione alla rotta nuova, e solo quella (la sua guardia è qui sotto).
const PORTALE_BONIFICO_MODULI_RICHIESTE = ['esci.ts', 'delega.ts', 'segnalazioni.ts', 'profilo.ts', 'duePassaggi.ts', 'bacheca.ts', 'correzioneDati.ts', 'ModuloEventoDelCondomino.vue', 'FinestraDelBonifico.vue'];

/** I file del portale che chiamano la rotta della segnalazione del bonifico (nome o percorso diretto), inclusi i nove moduli autorizzati. */
function portaleBonificoFileConLaRotta(array $sorgenti): array
{
    $trovati = [];
    foreach ($sorgenti as $percorso => $sorgente) {
        if (preg_match('/report_payment|segnala-pagamento/', $sorgente)) {
            $trovati[] = basename($percorso);
        }
    }

    return $trovati;
}

/** I file del portale fuori dai nove moduli autorizzati che mandano richieste generiche di scrittura. */
function portaleBonificoFileConRichiesteGeneriche(array $sorgenti): array
{
    $trovati = [];
    foreach ($sorgenti as $percorso => $sorgente) {
        if (in_array(basename($percorso), PORTALE_BONIFICO_MODULI_RICHIESTE, true)) {
            continue;
        }
        if (preg_match('/router\s*\.\s*(post|put|patch|delete)\b|useForm\b|\bfetch\(|axios/', $sorgente)) {
            $trovati[] = basename($percorso);
        }
    }

    return $trovati;
}

/** I file del portale: le pagine, i componenti, il telaio e le regole, senza i test. */
function portaleBonificoSorgenti(): array
{
    $file = [];
    foreach ([resource_path('js/layouts/PortaleLayout.vue'), resource_path('js/composables/useMenuDelPortale.ts')] as $singolo) {
        if (is_file($singolo)) {
            $file[$singolo] = file_get_contents($singolo);
        }
    }
    foreach ([resource_path('js/lib/portale'), resource_path('js/pages/portale'), resource_path('js/components/portale')] as $cartella) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($cartella, FilesystemIterator::SKIP_DOTS)) as $f) {
            if (preg_match('/\.(vue|ts)$/', $f->getFilename()) && ! str_ends_with($f->getFilename(), '.test.ts')) {
                $file[$f->getPathname()] = file_get_contents($f->getPathname());
            }
        }
    }

    return $file;
}

/** Le finestre del telaio e delle guide: un cassetto o una finestra loro, che non sono la finestra della rata. */
function portaleBonificoFinestreDelTelaio(string $percorso): bool
{
    // Il cassetto del giorno della linea del tempo (decisione 1533 (5)) legge le rate di una scadenza e porta a «La mia posizione»: il bonifico no
    // (la prova sotto lo tiene così). Il visore delle foto della segnalazione (decisione 1534) mostra le foto e basta. Il cassetto dell'ordine del
    // giorno della Casa («+ altri N punti», commit d1fa4a7f2) mostra i punti dell'assemblea e basta. La domanda «Solo quella / Tutta la serie» di
    // «Modifica» nell'agenda (19/12/2026) sceglie fra due indirizzi e basta. La finestra «Ho fatto il bonifico» della cifra unica (decisione 1611, Coda
    // 1054) sceglie le rate di un bonifico e manda la segnalazione alla rotta nuova: non è la finestra della rata (la prova sotto lo tiene così). «Che cosa
    // paghi» (decisione 1630) ha il cassetto con tutte le rate della cifra: le elenca e basta, e il pulsante lo passa alla pagina.
    return in_array(basename($percorso), ['FoglioAltro.vue', 'FinestraSerieDellaVoce.vue', 'FinestraAspetto.vue', 'FinestraDelega.vue', 'FinestraNuovaSegnalazione.vue', 'FinestraConfermaEliminazione.vue', 'FinestraEliminaAccount.vue', 'FinestraDuePassaggi.vue', 'FinestraDisattiva.vue', 'FinestraCorrezioneDati.vue', 'CassettoDelGiorno.vue', 'CassettoDellOrdineDelGiorno.vue', 'VisoreDelleFoto.vue', 'FinestraDelBonifico.vue', 'CheCosaPaghi.vue'], true)
        || str_starts_with(basename($percorso), 'Guida');
}

test('il cassetto del giorno non segnala bonifici e non apre la finestra della rata', function () {
    $sorgente = file_get_contents(resource_path('js/components/portale/casa/CassettoDelGiorno.vue'));

    expect($sorgente)->not->toMatch('/promemoria|segnala|ho-fatto-il-bonifico|EventDetailsDialog/i');
});

test('il visore delle foto non tocca le rate: niente bonifico, niente finestra della rata', function () {
    $sorgente = file_get_contents(resource_path('js/components/portale/segnalazioni/VisoreDelleFoto.vue'));

    expect($sorgente)->not->toMatch('/promemoria|bonifico|rata|EventDetailsDialog/i');
});

test('il cassetto dell\'ordine del giorno mostra i punti e basta: niente bonifico, niente finestra della rata', function () {
    // L'esenzione per nome in `portaleBonificoFinestreDelTelaio()` vale finché il cassetto resta così: una finestra della rata dentro non passerebbe.
    $sorgente = file_get_contents(resource_path('js/components/portale/casa/CassettoDellOrdineDelGiorno.vue'));

    expect($sorgente)->not->toMatch('/promemoria|bonifico|rata|EventDetailsDialog/i');
});

test('la domanda «Solo quella / Tutta la serie» dell\'agenda sceglie un indirizzo e basta: niente bonifico, niente finestra della rata', function () {
    // L'esenzione per nome in `portaleBonificoFinestreDelTelaio()` vale finché la finestra resta così.
    $sorgente = file_get_contents(resource_path('js/components/portale/agenda/FinestraSerieDellaVoce.vue'));

    expect($sorgente)->not->toMatch('/promemoria|bonifico|rata|EventDetailsDialog/i');
});

test('il cassetto con tutte le rate da pagare le elenca e basta: non manda niente e non apre la finestra della rata', function () {
    // L'esenzione per nome in `portaleBonificoFinestreDelTelaio()` vale finché il cassetto resta così.
    $sorgente = file_get_contents(resource_path('js/components/portale/CheCosaPaghi.vue'));

    expect($sorgente)->not->toMatch('/EventDetailsDialog|FinestraDelBonifico|\brouter\b|\broute\(|useForm\b|\bfetch\(|axios/');
    expect(portaleBonificoLettureDelMeta($sorgente))->toBeFalse();
});

test('la finestra «Ho fatto il bonifico» non è la finestra della rata: non la apre, non legge il meta, e manda una richiesta sola, alla rotta nuova', function () {
    // L'esenzione per nome in `portaleBonificoFinestreDelTelaio()` e il posto fra i moduli autorizzati valgono finché la finestra resta così.
    $sorgente = file_get_contents(resource_path('js/components/portale/FinestraDelBonifico.vue'));

    expect($sorgente)->not->toMatch('/EventDetailsDialog|report_payment|segnala-pagamento|useForm\b|\bfetch\(|axios/');
    expect(portaleBonificoLettureDelMeta($sorgente))->toBeFalse();
    preg_match_all('/router\s*\.\s*(post|put|patch|delete)\s*\(\s*(route\(\s*\'[^\']*\'\s*\)|[^,)]*)/', $sorgente, $richieste);
    expect($richieste[2])->toBe(["route('user.posizione.bonifico')"], 'FinestraDelBonifico.vue manda una richiesta sola: router.post(route(\'user.posizione.bonifico\'), …)');
    foreach (portaleBonificoSorgenti() as $percorso => $altro) {
        if (basename($percorso) !== 'FinestraDelBonifico.vue') {
            expect(str_contains($altro, "route('user.posizione.bonifico')"))->toBeFalse(basename($percorso) . ': la segnalazione passa dalla finestra del bonifico');
        }
    }
});

test('la finestra della rata, aperta dal portale, non manda la segnalazione: ha il collegamento a «La mia posizione», e i pulsanti di invio sono dello studio', function () {
    $finestra = file_get_contents(resource_path('js/components/eventi/EventDetailsDialog.vue'));

    // Nel portale la finestra della rata ha solo il collegamento (cifra unica, decisione 1611); i due invii alla rotta di prima restano dietro `!portale`.
    expect($finestra)->toContain('<div v-if="portale && bonificoHref" data-bonifico-nel-portale>')
        ->and($finestra)->toContain('<div v-if="!portale && creditoDisponibile > 0.01" class="mb-5">')
        ->and($finestra)->toContain('<div v-if="!portale && !(creditoDisponibile > 0.01 && creditoCapiente)">');
});

test('la finestra di oggi la importano le pagine, una volta ciascuna, e nessun altro file del portale', function () {
    $importano = [];
    foreach (portaleBonificoSorgenti() as $percorso => $sorgente) {
        if (str_contains($sorgente, '@/components/eventi/EventDetailsDialog.vue')) {
            $importano[] = basename($percorso);
        }
    }
    sort($importano);

    // Prima del compito 1 del portale la importava solo «La mia posizione»; la Casa arriva con il compito, l'agenda con i ritocchi del 25/11.
    expect(array_diff($importano, ['Agenda.vue', 'Casa.vue', 'Posizione.vue']))->toBe([], 'La finestra della rata si apre dalle pagine, una per pagina: la importano ' . implode(', ', $importano));
    expect($importano)->toContain('Posizione.vue');
});

test('nel portale non nasce una seconda finestra della rata', function () {
    $trovati = [];
    foreach (portaleBonificoSorgenti() as $percorso => $sorgente) {
        if (portaleBonificoFinestreDelTelaio($percorso)) {
            if (preg_match('/components\/ui\/(alert-dialog|drawer)\b|<AlertDialog\b|<Drawer\b|role="dialog"/', $sorgente)) {
                $trovati[] = basename($percorso);
            }

            continue;
        }
        if (preg_match('/components\/ui\/(dialog|alert-dialog|sheet|drawer)\b|<Dialog\b|<AlertDialog\b|<Sheet\b|<Drawer\b|role="dialog"/', $sorgente)) {
            $trovati[] = basename($percorso);
        }
    }

    expect($trovati)->toBe([], 'La finestra della rata è quella di oggi (EventDetailsDialog.vue): qui non se ne costruisce un\'altra. Trovata in ' . implode(', ', $trovati));
});

test('la segnalazione la manda la finestra: nel portale nessuno chiama la rotta del bonifico, nemmeno i nove moduli autorizzati', function () {
    $trovati = portaleBonificoFileConLaRotta(portaleBonificoSorgenti());

    expect($trovati)->toBe([], 'La rotta della segnalazione la chiama solo la finestra della rata. Trovata in ' . implode(', ', $trovati));
});

test('nel portale nessuno manda richieste generiche fuori dai nove moduli autorizzati', function () {
    $trovati = portaleBonificoFileConRichiesteGeneriche(portaleBonificoSorgenti());

    expect($trovati)->toBe([], 'Le richieste di scrittura del portale passano solo dai nove moduli autorizzati. Trovate in ' . implode(', ', $trovati));
});

test('le controprove: la guardia morde nome della rotta e percorso diretto anche nei moduli autorizzati, e ammette le richieste lecite della Bacheca', function () {
    $conNomeRotta = [
        resource_path('js/lib/portale/bacheca.ts') => "router.post(route('user.eventi.report_payment', id), {});",
        resource_path('js/pages/portale/bacheca/Bacheca.vue') => "const u = route('user.eventi.report_payment', 1);",
    ];
    expect(portaleBonificoFileConLaRotta($conNomeRotta))->toBe(['bacheca.ts', 'Bacheca.vue']);

    $conPercorsoDiretto = [
        resource_path('js/lib/portale/esci.ts') => "router.post('/user/eventi/1/segnala-pagamento', {});",
        resource_path('js/lib/portale/bacheca.ts') => "router.post('/user/eventi/1/segnala-pagamento', {});",
    ];
    expect(portaleBonificoFileConLaRotta($conPercorsoDiretto))->toBe(['esci.ts', 'bacheca.ts']);

    $bachecaReale = file_get_contents(resource_path('js/lib/portale/bacheca.ts'));
    $richiesteBacheca = [resource_path('js/lib/portale/bacheca.ts') => $bachecaReale];
    expect(portaleBonificoFileConLaRotta($richiesteBacheca))->toBe([]);
    expect(portaleBonificoFileConRichiesteGeneriche($richiesteBacheca))->toBe([]);

    $fuoriDaiModuli = [resource_path('js/pages/portale/bacheca/Comunicazione.vue') => "router.post(url, {}, { preserveScroll: true });"];
    expect(portaleBonificoFileConRichiesteGeneriche($fuoriDaiModuli))->toBe(['Comunicazione.vue']);
});

test('«Esci» del portale manda solo la richiesta di uscita, e nessun altro file la manda', function () {
    $sorgenti = portaleBonificoSorgenti();
    $esci = resource_path('js/lib/portale/esci.ts');

    expect(array_key_exists($esci, $sorgenti))->toBeTrue('Manca resources/js/lib/portale/esci.ts.');
    preg_match_all('/router\s*\.\s*(post|put|patch|delete)\s*\(\s*(route\(\s*\'[^\']*\'\s*\)|[^,)]*)/', $sorgenti[$esci], $richieste);
    expect($richieste[2])->toBe(["route('logout')"], 'esci.ts manda una richiesta sola: router.post(route(\'logout\'), …)');
    expect($sorgenti[$esci])->not->toMatch('/report_payment|useForm\b|\bfetch\(|axios/');
    foreach ($sorgenti as $percorso => $sorgente) {
        if ($percorso !== $esci) {
            expect(str_contains($sorgente, "route('logout')"))->toBeFalse(basename($percorso) . ': «Esci» passa da esciDalPortale()');
        }
    }
});

/**
 * Del `meta` del promemoria le pagine leggono solo due campi, per le righe difficili della bozza (decisione 688): il giorno
 * della segnalazione (`reported_at`) e il motivo del rifiuto (`rejection_reason`). Le cifre, lo stato e il resto li legge la
 * finestra.
 */
function portaleBonificoLettureDelMeta(string $sorgente): bool
{
    return (bool) preg_match('/(?<!import)\.meta\b(?!\??\.(reported_at|rejection_reason)\b)|\bimporto_(restante|originale|pagato|versato)\b|\bcredito_rata_zero\b|\bis_emitted\b/', $sorgente);
}

test('le pagine passano il promemoria intero e non ne leggono le cifre', function () {
    $trovati = [];
    foreach (portaleBonificoSorgenti() as $percorso => $sorgente) {
        if (basename($percorso) === 'casiDiProva.ts') {
            continue;
        }
        if (portaleBonificoLettureDelMeta($sorgente)) {
            $trovati[] = basename($percorso);
        }
    }

    expect($trovati)->toBe([], 'Se il bonifico si può segnalare lo dice `segnalabile`, che manda il server; del `meta` le pagine leggono solo `reported_at` e `rejection_reason`. Trovato in ' . implode(', ', $trovati));
});

test('il riconoscitore delle letture del meta ammette solo il giorno della segnalazione e il motivo del rifiuto', function () {
    expect(portaleBonificoLettureDelMeta('rata.promemoria?.meta.reported_at'))->toBeFalse();
    expect(portaleBonificoLettureDelMeta('rata.promemoria?.meta?.rejection_reason'))->toBeFalse();
    expect(portaleBonificoLettureDelMeta('const v = import.meta.env'))->toBeFalse();
    expect(portaleBonificoLettureDelMeta('rata.promemoria.meta.status'))->toBeTrue();
    expect(portaleBonificoLettureDelMeta('const { reported_at } = rata.promemoria.meta'))->toBeTrue();
    expect(portaleBonificoLettureDelMeta('promemoria.meta.importo_restante'))->toBeTrue();
});

test('la finestra di oggi è al suo posto, con le props e la rotta di sempre', function () {
    $finestra = file_get_contents(resource_path('js/components/eventi/EventDetailsDialog.vue'));

    // `portale`, dalla tappa 14 della 1.13.0-beta.5: aperta dal portale, la finestra non usa indigo né viola (decisione 1515).
    expect($finestra)->toContain('defineProps<{ isOpen: boolean; evento: any; portale?: boolean }>()');
    expect($finestra)->toContain("defineEmits(['close'])");
    expect(substr_count($finestra, "route('user.eventi.report_payment', props.evento.id)"))->toBe(2);
});
