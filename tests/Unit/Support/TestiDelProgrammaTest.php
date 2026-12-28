<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Testi che dicono il vero (Coda 900), dove la prova si fa sui file: i messaggi del server, le traduzioni e i README.
 *
 * - Il messaggio dell'utente creato a portale spento nomina il comando con il suo nome nel menu degli utenti.
 * - Nelle quattro lingue chi approva un commento è lo studio (l'avviso dopo l'invio dice «lo studio»), mai un «moderatore».
 * - Lo spagnolo dei commenti non ha frasi rimaste in inglese.
 * - Nessuna lingua promette la riconciliazione bancaria, che il programma non ha.
 * - Le tre voci della distribuzione dei saldi hanno gli stessi nomi del menu del nuovo piano rate.
 * - I README nominano il pulsante che aggiorna il database con il nome che ha nella pagina di conferma, e non dicono automatico ciò che aspetta quel pulsante.
 *
 * Cosa resta scoperto: i testi delle pagine, che stanno nelle prove accanto ai componenti.
 */

use App\Support\PortaleCondomini;

function testiRadice(string $percorso): string
{
    return dirname(__DIR__, 3).'/'.$percorso;
}

function testiLingua(string $lingua, string $file): array
{
    return require testiRadice("lang/{$lingua}/{$file}.php");
}

it('il messaggio a portale spento nomina il comando come lo scrive il menu degli utenti, «Invia di nuovo l\'accesso» (Coda 1290)', function () {
    $comando = testiLingua('it', 'users')['actions']['invite_user'];
    // Il menu della card ha il testo nella pagina, con l'apostrofo tipografico: la parola si legge da lì, non da una copia.
    $menu = str_replace('’', "'", (string) file_get_contents(testiRadice('resources/js/components/utenti/CardUtente.vue')));

    expect($comando)->toBe('Invia di nuovo l\'accesso')
        ->and($menu)->toContain("<span>{$comando}</span>")
        ->and(testiLingua('it', 'policies')['users_self_reinvite'])->not->toContain('reinvit')
        ->and(PortaleCondomini::UTENTE_CREATO_SENZA_EMAIL)->toContain("«{$comando}»")
        ->and(PortaleCondomini::UTENTE_CREATO_SENZA_EMAIL)->not->toContain('«Reinvia»');
});

it('chi approva i commenti ha un nome solo, quello dell\'avviso dopo l\'invio', function (string $lingua, string $chi) {
    $testi = testiLingua($lingua, 'commenti');

    expect($testi['in_attesa_approvazione'])->toContain($chi)
        ->and($testi['rimosso_da_moderatore'])->toMatch('/'.preg_quote($chi, '/').'|administración/')
        ->and(implode(' ', $testi))->not->toMatch('/moderator[ei]?\b|moderador/i');
})->with([
    'italiano' => ['it', 'studio'],
    'inglese' => ['en', 'office'],
    'portoghese' => ['pt', 'administração'],
    'spagnolo' => ['es', 'administración'],
]);

it('l\'avviso dopo l\'invio di un commento dice «lo studio», come la nota sul commento in attesa', function () {
    foreach (['app/Http/Controllers/Segnalazioni/CommentoController.php', 'app/Http/Controllers/Comunicazioni/ComunicazioneCommentoController.php'] as $file) {
        expect(file_get_contents(testiRadice($file)))->toContain('Sarà visibile quando lo studio lo approva.');
    }
});

it('lo spagnolo dei commenti non ha voci rimaste in inglese', function () {
    $spagnolo = testiLingua('es', 'commenti');
    $inglese = testiLingua('en', 'commenti');

    expect(array_keys($spagnolo))->toBe(array_keys($inglese));

    $uguali = array_keys(array_filter($spagnolo, fn (string $frase, string $voce) => $frase === $inglese[$voce], ARRAY_FILTER_USE_BOTH));

    expect($uguali)->toBe([]);
});

it('nessuna lingua promette la riconciliazione nella guida dei conti bancari', function (string $lingua) {
    $descrizione = testiLingua($lingua, 'gestionale')['list_pages']['casse']['guides']['bank_accounts_description'];

    expect($descrizione)->toContain('IBAN')
        ->and($descrizione)->not->toMatch('/riconcilia|reconcil|concilia/i');
})->with(['it', 'en', 'es', 'pt']);

it('le voci italiane della distribuzione dei saldi usano i nomi del menu del piano rate', function () {
    $voci = testiLingua('it', 'gestionale')['piani_rate']['new']['balance_distribution'];

    expect($voci['options']['first_installment'])->toBe('Somma alla prima rata')
        ->and($voci['options']['spread_all'])->toBe('Spalma su tutte le rate')
        ->and($voci['tooltip']['first_title'])->toBe('Somma alla prima rata:')
        ->and($voci['tooltip']['separate_title'])->toBe('Crea rata separata (Rata 0):')
        ->and(file_get_contents(testiRadice('resources/js/pages/gestionale/pianiRate/PianiRateNew.vue')))->toContain("{ label: 'Somma alla prima rata', value: 'prima_rata' }");
});

it('i tre README nominano il pulsante «Aggiorna il database» della pagina di conferma', function (string $readme, string $passoSette, string $automatico) {
    $testo = file_get_contents(testiRadice($readme));

    expect(file_get_contents(testiRadice('resources/js/pages/system/upgrade/Confirm.vue')))->toContain("return 'Aggiorna il database';")
        ->and($testo)->toContain('«Aggiorna il database»')
        ->and($testo)->not->toContain('Avvia aggiornamento')
        // L'aggiornamento manuale: il database si aggiorna al passo 7, con il pulsante, e non sta fra le cose fatte da sé.
        ->and($testo)->toContain($passoSette)
        ->and($testo)->not->toContain($automatico);
})->with([
    'italiano' => ['README.md', 'premi **"Aggiorna il database"**', '- Esecuzione delle migrazioni del database'],
    'inglese' => ['README.en.md', 'press **"Aggiorna il database"**', '- Execution of database migrations.'],
    'portoghese' => ['README.pt-br.md', 'carregue em **"Aggiorna il database"**', '- Execução das migrações da base de dados.'],
]);

it('Coda 902 — dopo la fine dell\'esercizio in corso la pagina del pagamento manda ad aprire il nuovo dall\'elenco, non a cambiare lo stato né a crearne uno', function () {
    $pagamento = file_get_contents(testiRadice('resources/js/pages/gestionale/movimenti/pagamenti/PagamentoEdit.vue'));

    // Dalla 1.13.0-beta.2 (tappa 3) lo stato non si cambia a mano: il nuovo esercizio si apre con «Apri il 2027» dall'elenco degli esercizi.
    expect($pagamento)->not->toContain('mettendo lo stato')
        ->toContain("apri il nuovo dall'elenco degli esercizi")
        ->not->toContain('crea un nuovo esercizio');
});

it('1.13.0-beta.2 — l\'importazione senza un esercizio in corso non manda a cambiare lo stato, né a «Nuovo esercizio», che non c\'è più (decisione 1216)', function () {
    $importazione = file_get_contents(testiRadice('app/Services/Import/ImportVerificaService.php'));

    expect($importazione)->toContain('non ha un esercizio aperto: non ci si può importare niente.')
        ->not->toContain('Crealo dal condominio')
        ->not->toContain('con «Nuovo \'')
        ->not->toContain('mettendo lo ');
});

