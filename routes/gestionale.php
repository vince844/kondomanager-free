<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Http\Controllers\Gestionale\Controlli\ControlliPostImportController;
use App\Http\Controllers\Gestionale\Casse\CassaController;
use App\Http\Controllers\Gestionale\Dashboard\DashboardController;
use App\Http\Controllers\Gestionale\Esercizi\ApprovazioneEsercizioController;
use App\Http\Controllers\Gestionale\Esercizi\AperturaEsercizioController;
use App\Http\Controllers\Gestionale\Esercizi\EsercizioController;
use App\Http\Controllers\Gestionale\Gestioni\GestioneController;
use App\Http\Controllers\Gestionale\Immobili\Anagrafiche\ImmobileAnagraficaController;
use App\Http\Controllers\Gestionale\Immobili\Anagrafiche\PassaggioController;
use App\Http\Controllers\Gestionale\Immobili\Documenti\ImmobileDocumentoController;
use App\Http\Controllers\Gestionale\Immobili\ProspettoOneriController;
use App\Http\Controllers\Gestionale\Immobili\ImmobileController;
use App\Http\Controllers\Gestionale\Movimenti\CollegamentoNotaCreditoController;
use App\Http\Controllers\Gestionale\Movimenti\FatturaPassivaController;
use App\Http\Controllers\Gestionale\Movimenti\FetchFattureSimiliController;
use App\Http\Controllers\Gestionale\Movimenti\ImportaFatturaXmlController;
use App\Http\Controllers\Gestionale\Movimenti\GirocontoController;
use App\Http\Controllers\Gestionale\Movimenti\CommissioniSenzaVoceController;
use App\Http\Controllers\Gestionale\Movimenti\IncassoDaTerziController;
use App\Http\Controllers\Gestionale\Movimenti\IncassoRateController;
use App\Http\Controllers\Gestionale\Movimenti\MovimentiController;
use App\Http\Controllers\Gestionale\Movimenti\PagamentoFornitoreController;
use App\Http\Controllers\Gestionale\Movimenti\MastrinoController;
use App\Http\Controllers\Gestionale\Movimenti\RegistroContabilitaController;
use App\Http\Controllers\Gestionale\Movimenti\RiallineaCreditiController;
use App\Http\Controllers\Gestionale\Movimenti\StatoPatrimonialeController;
use App\Http\Controllers\Gestionale\Movimenti\RiepilogoPerCompetenzaController;
use App\Http\Controllers\Gestionale\Movimenti\RegolazioneImmediataController;
use App\Http\Controllers\Gestionale\Movimenti\DelegaF24Controller;
use App\Http\Controllers\Gestionale\Movimenti\DelegaF24PrintController;
use App\Http\Controllers\Gestionale\Movimenti\ScritturaContabileController;
use App\Http\Controllers\Gestionale\Movimenti\SituazioneDebitoriaController;
use App\Http\Controllers\Gestionale\Movimenti\RateDiChiHaVersatoController;
use App\Http\Controllers\Gestionale\Movimenti\RicevuteIncassiController;
use App\Http\Controllers\Gestionale\Movimenti\StornoFatturaController;
use App\Http\Controllers\Gestionale\Movimenti\StornoIncassoController;
use App\Http\Controllers\Gestionale\Movimenti\StornoPagamentoController;
use App\Http\Controllers\Gestionale\Palazzine\PalazzinaController;
use App\Http\Controllers\Gestionale\PianiConti\Conti\AssociaTabellaController;
use App\Http\Controllers\Gestionale\PianiConti\Conti\ContoController;
use App\Http\Controllers\Gestionale\PianiConti\Conti\DissociaTabellaController;
use App\Http\Controllers\Gestionale\PianiConti\Conti\AggiornaTabellaController;
use App\Http\Controllers\Gestionale\PianiConti\Conti\LettureDiFineAnnoController;
use App\Http\Controllers\Gestionale\PianiConti\Conti\FetchCapitoliContiController;
use App\Http\Controllers\Gestionale\PianiConti\MovimentiPerVoceController;
use App\Http\Controllers\Gestionale\PianiConti\PianoContiController;
use App\Http\Controllers\Gestionale\PianiConti\PianoContiPrintController;
use App\Http\Controllers\Gestionale\PianiRate\BudgetMovementController;
use App\Http\Controllers\Gestionale\PianiRate\EmissioneRateController;
use App\Http\Controllers\Gestionale\PianiRate\EstrattoContoAnagraficaController;
use App\Http\Controllers\Gestionale\PianiRate\FetchCapitoliPerGestioneController;
use App\Http\Controllers\Gestionale\PianiRate\FetchFattureStraordinarieController;
use App\Http\Controllers\Gestionale\PianiRate\PianoRatePrintController;
use App\Http\Controllers\Gestionale\PianiRate\PianoRateController;
use App\Http\Controllers\Gestionale\PianiRate\PianoRateGenerationController;
use App\Http\Controllers\Gestionale\Saldi\SaldoInizialeController;
use App\Http\Controllers\Gestionale\Scale\ScalaController;
use App\Http\Controllers\Gestionale\Struttura\StrutturaController;
use App\Http\Controllers\Gestionale\Tabelle\FetchTabelleController;
use App\Http\Controllers\Gestionale\Tabelle\Quote\TabellaQuotaController;
use App\Http\Controllers\Gestionale\Tabelle\DuplicaTabellaController;
use App\Http\Controllers\Gestionale\Tabelle\TabellaConAlcuneUnitaController;
use App\Http\Controllers\Gestionale\Tabelle\TabellaController;
use App\Http\Middleware\EnsureCondominioHasEsercizio;
use App\Http\Middleware\EnsureCondominioHasPianoConti;
use Illuminate\Support\Facades\Route;

Route::prefix('/gestionale/{condominio}')
    ->name('gestionale.')
    ->middleware([
        EnsureCondominioHasEsercizio::class,   
        EnsureCondominioHasPianoConti::class  
    ])
    /*
     * ⚠️ **Le cose di un condominio non si aprono da un altro condominio (beta.66).**
     *
     * Fino alla beta.65 l'indirizzo `/gestionale/16/tabelle/29` serviva la tabella 29 **anche se
     * apparteneva al condominio 18**: il figlio veniva cercato per id e basta. Su 112 rotte annidate
     * solo 29 avevano una guardia scritta a mano nel controller.
     *
     * `scopeBindings()` dice a Laravel di cercare il figlio **dentro** il padre. Il nome della
     * relazione lo decide `App\Traits\RisolveIFigliDelleRotte`, montato sui modelli padre: senza,
     * Laravel lo deriva con una pluralizzazione inglese e su nomi italiani cerca
     * `Condominio::tabellas()` — cioè risponde 500 anche alle richieste legittime.
     *
     * **È acceso sul gruppo, non risorsa per risorsa, ed è una scelta.** Così una rotta annidata
     * nuova nasce protetta: chi la aggiunge senza mappare la coppia ottiene un errore rumoroso in
     * sviluppo invece di una fuga silenziosa in produzione. Le poche che non si possono scopare —
     * il figlio non ha una relazione col padre perché non ne ha la colonna — sono disattivate una
     * per una qui sotto, ciascuna col suo perché.
     */
    ->scopeBindings()
    ->group(function () {
    
    Route::get('/', DashboardController::class)
        ->name('index');

    // Le risposte dell'amministratore dal riquadro «Sei mesi per agire» e dal suo compito nell'Inbox (hai agito, fatto, non serve, ricordamelo, riapri,
    // mettilo in agenda): l'esercizio e le persone sono nel corpo della richiesta, e il controller li cerca dentro il condominio.
    Route::post('/sei-mesi/risposta', \App\Http\Controllers\Gestionale\Dashboard\SeiMesiRisposteController::class)
        ->name('sei-mesi.risposta');
    
    // «Da controllare dopo l'importazione». Sta qui e non nel gruppo dell'import perché la
    // domanda arriva giorni dopo, quando l'uuid del lotto non ce l'ha più nessuno — e perché il
    // permesso giusto è quello del gestionale: chi non poteva importare deve poter sistemare.
    Route::get('/controlli-import', [ControlliPostImportController::class, 'index'])
        ->name('controlli-import.index');

    Route::put('/controlli-import/{batch}', [ControlliPostImportController::class, 'aggiorna'])
        ->name('controlli-import.aggiorna');

    Route::get('/struttura', [StrutturaController::class, 'index'])
        ->name('struttura.index');

    // Il registro delle modifiche del condominio (1.12.0-beta.13, §14): la voce in fondo al sottomenu della struttura, e la stampa. Il permesso lo
    // controlla il controller («Vede il registro delle modifiche», mai i ruoli del portale).
    Route::get('/registro-modifiche', [\App\Http\Controllers\RegistroModifiche\RegistroController::class, 'delCondominio'])
        ->name('registro-modifiche.index');
    Route::get('/registro-modifiche/stampa', [\App\Http\Controllers\RegistroModifiche\RegistroController::class, 'stampaDelCondominio'])
        ->name('registro-modifiche.stampa');
    // Il conto della finestra della stampa: quante righe uscirebbero e il limite di una stampa sola, con gli stessi filtri e permessi; niente PDF.
    Route::get('/registro-modifiche/stampa/conto', [\App\Http\Controllers\RegistroModifiche\RegistroController::class, 'contaDelCondominio'])
        ->name('registro-modifiche.stampa.conto');

    Route::get('/fetch-tabelle', FetchTabelleController::class)
        ->name('fetch-tabelle');

    Route::get('/fetch-capitoli-conti', FetchCapitoliContiController::class)
        ->name('fetch-capitoli-conti');

    Route::get('fetch-capitoli-gestione', FetchCapitoliPerGestioneController::class)
        ->name('fetch-capitoli-gestione');

    // --- INIZIO FIX: NUOVA ROUTE CARRELLO STRAORDINARIO ---
    Route::get('fetch-fatture-straordinarie', FetchFattureStraordinarieController::class)
        ->name('fetch-fatture-straordinarie');
    // --- FINE FIX ---

    // Coda 686 (a): ciò che il carrello vuoto dello straordinario non mostra, e dove andare. Sola lettura.
    Route::get('fetch-fatture-fuori-dal-carrello', \App\Http\Controllers\Gestionale\PianiRate\FetchFuoriDalCarrelloController::class)
        ->name('fetch-fatture-fuori-dal-carrello');
    
    /*
     * ⛔ **`show` escluso: il metodo non è mai stato scritto.**
     * `Route::resource` la generava lo stesso, e il corpo del controller era un `//`. Su una rotta
     * annidata quel metodo non riceve nemmeno il modello giusto — la firma non accetta
     * `{condominio}`, quindi il dispatcher passa gli argomenti per posizione e il controller si
     * vede arrivare l'id del condominio al posto del figlio: **500 a chiunque ci arrivi per URL**.
     * Nessuna pagina ci linkava; scoperta dalla guardia dello scoping nella beta.66, stessa
     * famiglia delle quattro rimosse nella beta.48 e delle due nella beta.61.
     */
    Route::resource('palazzine', PalazzinaController::class)
        ->except(['show'])
        ->parameters(['palazzine' => 'palazzina']);
    
    Route::resource('scale', ScalaController::class)
        ->except(['show'])   // idem: metodo mai scritto, vedi la nota qui sopra
        ->parameters(['scale' => 'scala']);
    
    // `only()` e non un `resource` intero: `SaldoInizialeController` implementa **solo** queste
    // quattro azioni. `create`, `show` ed `edit` puntavano a metodi inesistenti e rispondevano
    // **500** a chiunque ci arrivasse per URL — i saldi iniziali si dichiarano tutti dalla pagina
    // di elenco, e quelle tre schermate non sono mai state volute. Rimosse nella beta.61, stesso
    // difetto e stesso rimedio delle quattro di `ContoController` nella beta.48.
    Route::resource('saldi', SaldoInizialeController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->parameters(['saldi' => 'saldo']);

    // Sblocco manuale di un lucchetto senza titolare (dati storici anteriori alla
    // beta.32, o il caso ambiguo che la migrazione di riparazione lascia chiuso
    // di proposito quando più piani rivendicano gli stessi saldi).
    Route::post('saldi/{saldo}/sblocca', [SaldoInizialeController::class, 'sblocca'])
        ->name('saldi.sblocca');

    // 1.12.0-beta.4: «Dichiara l'origine» del pregresso, su uno o più saldi; non tocca l'importo, quindi vale anche per un saldo fermo in un
    // piano emesso. I saldi arrivano nella richiesta: che siano di questo condominio lo controlla il controller (404).
    Route::post('saldi/origine', \App\Http\Controllers\Gestionale\Saldi\DichiaraOrigineSaldiController::class)
        ->name('saldi.origine');

    // 1.12.0-beta.4: la dispensa dell'assemblea dall'agire entro sei mesi (art. 1129 c. 9): l'elenco, la registrazione, la revoca, il verbale.
    // `{dispensa}` arriva grezzo: che sia di questo condominio lo controlla il controller (404).
    Route::get('dispense-sei-mesi', [\App\Http\Controllers\Gestionale\Esercizi\DispensaSeiMesiController::class, 'index'])->name('dispense.index');
    Route::post('dispense-sei-mesi', [\App\Http\Controllers\Gestionale\Esercizi\DispensaSeiMesiController::class, 'store'])->name('dispense.store');
    Route::post('dispense-sei-mesi/{dispensa}/revoca', [\App\Http\Controllers\Gestionale\Esercizi\DispensaSeiMesiController::class, 'revoca'])->name('dispense.revoca');
    Route::post('dispense-sei-mesi/{dispensa}/sollecito', [\App\Http\Controllers\Gestionale\Esercizi\DispensaSeiMesiController::class, 'sollecito'])->name('dispense.sollecito');
    Route::get('dispense-sei-mesi/{dispensa}/verbale', [\App\Http\Controllers\Gestionale\Esercizi\DispensaSeiMesiController::class, 'verbale'])->name('dispense.verbale');

    // Già versato per voce di spesa: alimenta il netting del riparto (beta.26).
    Route::get('contributi', [\App\Http\Controllers\Gestionale\Contributi\ContributoVersatoController::class, 'index'])
        ->name('contributi.index');
    Route::get('contributi/{conto}', [\App\Http\Controllers\Gestionale\Contributi\ContributoVersatoController::class, 'edit'])
        ->name('contributi.edit');
    Route::put('contributi/{conto}', [\App\Http\Controllers\Gestionale\Contributi\ContributoVersatoController::class, 'update'])
        ->name('contributi.update');

    Route::get('esercizi/{esercizio}/fetch-saldi-analitici/{gestione}', [PianoRateController::class, 'fetchSaldiAnalitici'])
        ->name('fetch-saldi-analitici');
    
    Route::resource('immobili', ImmobileController::class)
        ->parameters(['immobili' => 'immobile']);

    // «Registra passaggio» (1.11.0-beta.31, B2 del progetto sul subentro): la pagina, il pannello
    // «Cosa cambierà» calcolato dal server, la scrittura. Prima della resource sorella perché
    // `passaggi` non deve essere letto come un `{titolarita}`.
    Route::get('immobili/{immobile}/passaggi/create', [PassaggioController::class, 'create'])
        ->name('immobili.passaggi.create');
    Route::post('immobili/{immobile}/passaggi/anteprima', [PassaggioController::class, 'anteprima'])
        ->name('immobili.passaggi.anteprima');
    Route::post('immobili/{immobile}/passaggi', [PassaggioController::class, 'store'])
        ->name('immobili.passaggi.store');
    Route::post('immobili/{immobile}/passaggi/anagrafica', [PassaggioController::class, 'creaAnagrafica'])
        ->name('immobili.passaggi.anagrafica');
    // S6: la copia autentica del titolo arriva dopo il rogito; il «finché non la ricevi» deve potersi spegnere.
    Route::patch('immobili/{immobile}/passaggi/{subentro}/copia-autentica', [PassaggioController::class, 'copiaAutentica'])
        ->name('immobili.passaggi.copia-autentica');
    // S6: le due righe del conguaglio si tolgono insieme e con una nota, mai una sola dal Wallet.
    Route::delete('immobili/{immobile}/passaggi/{subentro}/conguaglio', [PassaggioController::class, 'annullaConguaglio'])
        ->name('immobili.passaggi.annulla-conguaglio');
    // 1.11.0-beta.37: l'annullamento dell'ultimo passaggio dell'unità, a rate intatte (decisione 27). Un passaggio
    // annullato resta nello storico; il binding lo trova (`Immobile::subentriConAnnullati`), e una seconda richiesta
    // riceve «già annullato» invece di un 404.
    Route::delete('immobili/{immobile}/passaggi/{subentro}', [PassaggioController::class, 'annulla'])
        ->name('immobili.passaggi.annulla');

    // ⚠️ `{titolarita}` e non più `{anagrafica}`: dalla 1.11.0-beta.31 `edit`, `update` e `destroy`
    // ricevono l'**id della riga** di `anagrafica_immobile` (`TitolaritaImmobile`), non della persona.
    // La stessa persona può avere due periodi sulla stessa unità — vende e ricompra, l'inquilino che
    // diventa proprietario — e «quale dei due» lo dice solo la riga (decisione 13). I nomi delle rotte
    // non cambiano; cambia il valore che il frontend passa (`titolarita: anagrafica.pivot.id`).
    Route::resource('immobili.anagrafiche', ImmobileAnagraficaController::class)
        ->except(['show'])   // mai scritta
        ->parameters([
            'immobili' => 'immobile',
            'anagrafiche' => 'titolarita'
        ]);
    
    // `except(['show'])`: `ImmobileDocumentoController` non implementa `show` — un documento si
    // scarica, non si "apre in una scheda". La rotta generata rispondeva **500**. Rimossa nella
    // beta.61.
    Route::resource('immobili.documenti', ImmobileDocumentoController::class)
        ->except(['show'])
        ->parameters([
            'immobili'  => 'immobile',
            'documenti' => 'documento'
        ]);

    // Scaricare e approvare un documento dell'unità si fa dalla sua scheda: le rotte dell'archivio
    // (`documenti.download`, `documenti.toggle-approval`) lavorano solo sui documenti dell'archivio. Il documento si
    // cerca dentro l'unità, come per le altre rotte annidate del gruppo.
    Route::get('immobili/{immobile}/documenti/{documento}/download', [ImmobileDocumentoController::class, 'download'])
        ->name('immobili.documenti.download');

    Route::put('immobili/{immobile}/documenti/{documento}/toggle-approval', [ImmobileDocumentoController::class, 'approvazione'])
        ->name('immobili.documenti.toggle-approval');

    // Le pertinenze di un'unità: sola lettura. Il legame si dichiara dalla scheda della
    // **pertinenza**, non da qui — è la pertinenza che punta al principale, e un secondo punto di
    // scrittura sullo stesso dato sarebbe due verità con due regole.
    Route::get('immobili/{immobile}/pertinenze', [ImmobileController::class, 'pertinenze'])
        ->name('immobili.pertinenze.index');

    // B3a (1.11.0-beta.34): il prospetto degli oneri accessori dell'unità, per esercizio (in query).
    Route::get('immobili/{immobile}/prospetto-oneri', [ProspettoOneriController::class, 'stampa'])
        ->name('immobili.prospetto-oneri');
    
    // --- CASSE ---
    Route::resource('casse', CassaController::class)
        ->except(['show'])   // mai scritta: la cassa si apre dalla sua modifica
        ->parameters(['casse' => 'cassa']);

    // Porta a giornale il saldo di apertura di una cassa che l'ha in colonna ma non in
    // contabilità. È l'azione che mancava alla diagnosi del Libro Giornale: il widget
    // sapeva nominare la causa dello sbilancio e non offriva niente per curarla.
    Route::post('casse/{cassa}/registra-apertura', [CassaController::class, 'registraApertura'])
        ->name('casse.registra-apertura');
    
    // «Una tabella con alcune unità» (Coda 1016, decisioni 1275 e 1276): prima della risorsa, perché `tabelle/con-alcune-unita` non sia letto come una `{tabella}`.
    Route::get('tabelle/con-alcune-unita', [TabellaConAlcuneUnitaController::class, 'dati'])->name('tabelle.con-alcune-unita.dati');
    Route::post('tabelle/con-alcune-unita/controlla', [TabellaConAlcuneUnitaController::class, 'controlla'])->name('tabelle.con-alcune-unita.controlla');
    Route::post('tabelle/con-alcune-unita', [TabellaConAlcuneUnitaController::class, 'store'])->name('tabelle.con-alcune-unita.store');

    Route::resource('tabelle', TabellaController::class)
        ->except(['show'])   // metodo mai scritto: vedi la nota su `palazzine`
        ->parameters(['tabelle' => 'tabella']);
    
    Route::prefix('tabelle/{tabella}')->group(function () {
        Route::get('/quote', [TabellaQuotaController::class, 'index'])->name('tabelle.quote.index');
        Route::put('/quote', [TabellaQuotaController::class, 'update'])->name('tabelle.quote.update');
        // «Usa questi anche per il 2026» (Coda 956): i passi sono due, la finestra con le cifre e la conferma con `dal`.
        Route::post('/usa-anche', [\App\Http\Controllers\Gestionale\Tabelle\Quote\UsaAnchePerGliAnniController::class, 'tabella'])->name('tabelle.quote.usa-anche');
        // «Duplica tabella» (Coda 1015, decisione 1266).
        Route::post('/duplica', DuplicaTabellaController::class)->name('tabelle.duplica');
    });

    // «Apri il 2027» (1.13.0-beta.2, tappa 3): la pagina a passi e il clic. Prima della risorsa, perché `esercizi/apertura` non sia letto come un
    // `{esercizio}`; il permesso è quello delle altre pagine degli esercizi.
    Route::get('esercizi/apertura', [AperturaEsercizioController::class, 'show'])->name('esercizi.apertura');
    Route::post('esercizi/apertura', [AperturaEsercizioController::class, 'store'])->name('esercizi.apertura.store');
    // Il riepilogo dell'apertura in PDF (1154), conservato con l'esercizio aperto: dall'elenco degli esercizi e dalla riga verde dopo il clic.
    Route::get('esercizi/{esercizio}/riepilogo-apertura', [AperturaEsercizioController::class, 'riepilogo'])->name('esercizi.apertura.riepilogo');

    // «Approva il 2026» (1.13.0-beta.3, tappa 5): la pagina a passi, il clic e i gesti intorno; stesso permesso delle altre pagine degli esercizi.
    Route::get('esercizi/{esercizio}/approva', [ApprovazioneEsercizioController::class, 'show'])->name('esercizi.approvazione');
    Route::post('esercizi/{esercizio}/approva', [ApprovazioneEsercizioController::class, 'store'])->name('esercizi.approvazione.store');
    Route::post('esercizi/{esercizio}/approva/riparto', [ApprovazioneEsercizioController::class, 'riparto'])->name('esercizi.approvazione.riparto');
    Route::post('esercizi/{esercizio}/approva/annulla', [ApprovazioneEsercizioController::class, 'annulla'])->name('esercizi.approvazione.annulla');
    Route::post('esercizi/{esercizio}/approva/rifai', [ApprovazioneEsercizioController::class, 'rifai'])->name('esercizi.approvazione.rifai');
    Route::post('esercizi/{esercizio}/approva/blocca', [ApprovazioneEsercizioController::class, 'blocca'])->name('esercizi.approvazione.blocca');
    // Le stampe conservate con l'esercizio approvato: il riepilogo della chiusura, la stampa del riporto, le rate non pagate. Il fascicolo della versione si apre
    // dalla sua rotta (`esercizi.rendiconto.versioni.documento`).
    Route::get('esercizi/{esercizio}/stampe-chiusura/{documento}', [ApprovazioneEsercizioController::class, 'stampa'])->whereNumber('documento')->name('esercizi.stampe-chiusura');
    // «Manda la stampa del riporto» (dalla strada della chiusura): la finestra, l'anteprima, l'invio e il PDF delle persone scelte.
    Route::get('esercizi/{esercizio}/stampa-riporto/opzioni', [\App\Http\Controllers\Gestionale\Esercizi\StampaDelRiportoInvioController::class, 'opzioni'])
        ->name('esercizi.stampa-riporto.opzioni');
    Route::post('esercizi/{esercizio}/stampa-riporto/anteprima', [\App\Http\Controllers\Gestionale\Esercizi\StampaDelRiportoInvioController::class, 'anteprima'])
        ->name('esercizi.stampa-riporto.anteprima');
    Route::post('esercizi/{esercizio}/stampa-riporto/invia', [\App\Http\Controllers\Gestionale\Esercizi\StampaDelRiportoInvioController::class, 'invia'])
        ->name('esercizi.stampa-riporto.invia');
    Route::get('esercizi/{esercizio}/stampa-riporto/pdf', [\App\Http\Controllers\Gestionale\Esercizi\StampaDelRiportoInvioController::class, 'pdf'])
        ->name('esercizi.stampa-riporto.pdf');

    // «Nuovo esercizio» non c'è più (decisione 1216): il primo esercizio nasce con il condominio, l'anno dopo dal wizard, un anno passato solo
    // dall'importazione. `create` resta con il suo nome e porta al wizard del condominio; `store` non c'è.
    Route::resource('esercizi', EsercizioController::class)
        ->except(['show', 'store'])   // `show`: metodo mai scritto, vedi la nota su `palazzine`
        ->parameters(['esercizi' => 'esercizio']);
    
    Route::resource('esercizi.gestioni', GestioneController::class)
        ->except(['show'])   // metodo mai scritto: vedi la nota su `palazzine`
        ->parameters([
            'esercizi' => 'esercizio',
            'gestioni' => 'gestione'
        ]);
    // «Aggancia al 2027» (decisione 1161): dall'elenco delle gestioni di un esercizio che non è in corso, la gestione entra anche nell'esercizio in corso.
    Route::post('esercizi/{esercizio}/gestioni/{gestione}/aggancio', [GestioneController::class, 'aggancio'])->name('esercizi.gestioni.aggancio');
    // «Chiudi i lavori» e «Riapri i lavori» di una straordinaria (Coda 1037): che cosa dicono le finestre prima del clic, e i due clic.
    Route::get('esercizi/{esercizio}/gestioni/{gestione}/lavori', [GestioneController::class, 'lavori'])->name('esercizi.gestioni.lavori');
    Route::post('esercizi/{esercizio}/gestioni/{gestione}/chiudi-i-lavori', [GestioneController::class, 'chiudiILavori'])->name('esercizi.gestioni.chiudi-i-lavori');
    Route::post('esercizi/{esercizio}/gestioni/{gestione}/riapri-i-lavori', [GestioneController::class, 'riapriILavori'])->name('esercizi.gestioni.riapri-i-lavori');
    
    Route::resource('esercizi.piani-conti', PianoContiController::class)
        ->parameters([
            'esercizi'    => 'esercizio',
            'piani-conti' => 'pianoConto'
        ]);
        
    // Coda 680 (decisione 493 (15)): le voci di entrata con un mastro di costo passano al mastro delle entrate, su comando dell'amministratore.
    Route::post('esercizi/{esercizio}/piani-conti/{pianoConto}/voci-di-entrata', [PianoContiController::class, 'correggiVociDiEntrata'])
        ->name('esercizi.piani-conti.voci-di-entrata');

    // Coda 962 (decisione 1352): «Riprendi dalle spese dell'anno prima» e il piano della differenza delle voci salite.
    Route::post('esercizi/{esercizio}/piani-conti/{pianoConto}/riprendi-dalle-spese', \App\Http\Controllers\Gestionale\PianiConti\RiprendiDalleSpeseController::class)
        ->name('esercizi.piani-conti.riprendi-dalle-spese');
    Route::post('esercizi/{esercizio}/piani-conti/{pianoConto}/piano-della-differenza', \App\Http\Controllers\Gestionale\PianiConti\PianoDellaDifferenzaController::class)
        ->name('esercizi.piani-conti.piano-della-differenza');

    Route::get('esercizi/{esercizio}/piani-conti/{pianoConto}/print-distinta', [PianoContiPrintController::class, 'distinta'])
        ->name('esercizi.piani-conti.print-distinta');

    Route::get('esercizi/{esercizio}/piani-conti/{pianoConto}/print-riparto', [PianoContiPrintController::class, 'riparto'])
        ->name('esercizi.piani-conti.print-riparto');
    
    // `only()` e non un `resource` intero: `ContoController` implementa **solo** queste tre
    // azioni. Le altre quattro che `Route::resource` generava — `index`, `create`, `show`,
    // `edit` — puntavano a metodi inesistenti e rispondevano **500** a chiunque ci arrivasse
    // per URL. Nessuna pagina le linkava, quindi il difetto era latente: le voci di spesa si
    // gestiscono tutte dalla pagina del piano dei conti e dai suoi modali, e quelle quattro
    // schermate non sono mai state volute. Rimosse nella beta.48.
    Route::resource('esercizi.piani-conti.conti', ContoController::class)
        ->only(['store', 'update', 'destroy'])
        ->parameters([
            'esercizi'    => 'esercizio',
            'piani-conti' => 'pianoConto',
            'conti'       => 'conto'
        ]);

    /*
     * Drill-down della colonna Consuntivo: i movimenti che compongono lo speso di una voce.
     *
     * ⛔ **L'unica rotta del gestionale senza scoping, e l'unica coppia non mappabile.** Da
     * `{esercizio}` a `{conto}` ci sono **tre** salti — il pivot `esercizio_gestione`, poi
     * `piani_conti.gestione_id`, poi `conti.piano_conto_id` — e nessuna relazione Eloquent li fa
     * tutti e tre. Ovunque altrove la coppia si è potuta mappare (vedi `Esercizio::pianiConti()` e
     * `Condominio::conti()`); qui no, e con lo scoping acceso questa rotta risponderebbe 500 anche
     * a chi ha diritto di aprirla.
     *
     * La guardia resta quindi quella scritta a mano in `MovimentiPerVoceController`, che verifica
     * l'appartenenza del conto al condominio. Il presidio che questa resti l'unica eccezione è
     * `tests/Feature/System/ScopingDelleRotteAnnidateTest.php`.
     */
    Route::get('esercizi/{esercizio}/voci/{conto}/movimenti', MovimentiPerVoceController::class)
        ->withoutScopedBindings()
        ->name('esercizi.voci.movimenti');

    Route::post('esercizi/{esercizio}/piani-conti/{pianoConto}/conti/{conto}/associa-tabella', AssociaTabellaController::class)
        ->name('esercizi.piani-conti.conti.associa-tabella');

    Route::delete('esercizi/{esercizio}/piani-conti/{pianoConto}/conti/{conto}/dissocia-tabella/{tabella}', DissociaTabellaController::class)
        ->name('esercizi.piani-conti.conti.dissocia-tabella');
    
    Route::put('esercizi/{esercizio}/piani-conti/{pianoConto}/conti/{conto}/aggiorna-tabella/{tabella}', AggiornaTabellaController::class)
        ->name('esercizi.piani-conti.conti.aggiorna-tabella');

    // «Usa questi anche per il 2026», dalla pagina della voce (Coda 956).
    Route::post('esercizi/{esercizio}/piani-conti/{pianoConto}/conti/{conto}/usa-anche', [\App\Http\Controllers\Gestionale\Tabelle\Quote\UsaAnchePerGliAnniController::class, 'voce'])
        ->name('esercizi.piani-conti.conti.usa-anche');
    Route::get('esercizi/{esercizio}/piani-conti/{pianoConto}/conti/{conto}/da-quando', [\App\Http\Controllers\Gestionale\Tabelle\Quote\UsaAnchePerGliAnniController::class, 'rigaDellaVoce'])
        ->name('esercizi.piani-conti.conti.da-quando');

    // Le letture di fine anno dei sottocontatori di una voce (`LettureDiFineAnno`): si leggono aprendo la voce, si scrivono e si tolgono.
    Route::get('esercizi/{esercizio}/piani-conti/{pianoConto}/conti/{conto}/letture-di-fine-anno', [LettureDiFineAnnoController::class, 'show'])
        ->name('esercizi.piani-conti.conti.letture-di-fine-anno.show');
    Route::put('esercizi/{esercizio}/piani-conti/{pianoConto}/conti/{conto}/letture-di-fine-anno', [LettureDiFineAnnoController::class, 'update'])
        ->name('esercizi.piani-conti.conti.letture-di-fine-anno.update');
    Route::delete('esercizi/{esercizio}/piani-conti/{pianoConto}/conti/{conto}/letture-di-fine-anno', [LettureDiFineAnnoController::class, 'destroy'])
        ->name('esercizi.piani-conti.conti.letture-di-fine-anno.destroy');

    // `only()` e non un `resource` intero: `PianoRateController` non implementa `edit` né
    // `update` — un piano rate non si modifica in quel modo, si rigenera (`regenerate`) o se ne
    // cambia lo stato (`update-stato`). Le due rotte generate rispondevano **500**. Rimosse nella
    // beta.61.
    Route::match(['get', 'post'], 'esercizi/{esercizio}/anteprima-scadenze', [PianoRateController::class, 'anteprimaScadenze'])
        ->name('esercizi.piani-rate.anteprima-scadenze');

    Route::resource('esercizi.piani-rate', PianoRateController::class)
        ->only(['index', 'create', 'store', 'show', 'destroy'])
        ->parameters([
            'esercizi'   => 'esercizio',
            'piani-rate' => 'pianoRate',
        ]);

    Route::get('esercizi/{esercizio}/piani-rate/{pianoRate}/print-scadenziario', [PianoRatePrintController::class, 'scadenziario'])
        ->name('esercizi.piani-rate.print-scadenziario');

    Route::get('esercizi/{esercizio}/piani-rate/{pianoRate}/print-riparto-tabelle', [PianoRatePrintController::class, 'ripartoTabelle'])
        ->name('esercizi.piani-rate.print-riparto-tabelle');

    Route::get('esercizi/{esercizio}/piani-rate/{pianoRate}/print-riparto-capitoli', [PianoRatePrintController::class, 'ripartoCapitoli'])
        ->name('esercizi.piani-rate.print-riparto-capitoli');

    Route::put('/esercizi/{esercizio}/piani-rate/{pianoRate}/stato', [PianoRateController::class, 'updateStato'])
    ->name('piani-rate.update-stato');

    // «Esercizio: 2026 · Cambia» nella pagina del piano: l'esercizio di un piano senza rate emesse né incassi.
    Route::put('/esercizi/{esercizio}/piani-rate/{pianoRate}/esercizio', [PianoRateController::class, 'updateEsercizio'])
        ->name('esercizi.piani-rate.update-esercizio');

    Route::post('esercizi/{esercizio}/piani-rate/{pianoRate}/publish-silent', [EmissioneRateController::class, 'publishSilent'])
        ->name('piani-rate.publish-silent');

    // Emissione Rate (Massiva)
    Route::post('/piani-rate/{pianoRate}/emetti', [EmissioneRateController::class, 'store'])
        ->name('piani-rate.emetti');

    // Decisione 1311 (Coda 1042): le persone con un acconto in questa gestione, per le rate che si stanno per emettere; la finestra propone di scalarlo.
    Route::get('/piani-rate/{pianoRate}/acconti-da-scalare', [EmissioneRateController::class, 'accontiDaScalare'])
        ->name('piani-rate.acconti-da-scalare');

    // Annulla Emissione Singola Rata
    Route::delete('/piani-rate/{pianoRate}/rate/{rata}/annulla-emissione', [EmissioneRateController::class, 'destroy'])
        ->name('piani-rate.annulla-emissione');
    
    Route::delete('esercizi/{esercizio}/piani-rate/{pianoRate}/capitoli/{capitolo}', [PianoRateController::class, 'detachCapitolo'])
        ->name('piani-rate.capitoli.detach');
    
    // Route for "Sposta Spesa" (Budget Reallocation)
    Route::post('/piani-rate/{pianoRate}/move-budget', [BudgetMovementController::class, 'store'])
        ->name('piani-rate.move-budget');

    // Storno di un movimento di Sposta Spesa — beta.73, prima non esisteva nessuna via.
    Route::post('/piani-rate/{pianoRate}/budget-movements/{budgetMovement}/reverse', [BudgetMovementController::class, 'reverse'])
        ->name('piani-rate.budget-movements.reverse');
    
    // Rotta per vedere l'estratto conto (accessibile dal piano rate). Senza vincolo sul figlio: la persona si cerca con la regola del pagante
    // (`Anagrafica::delCondominio`, anche chi è stato tolto dal condominio con rate ancora sue), e la guardia è nel controller (`personaDelCondominio`).
    Route::get('/anagrafiche/{anagrafica}/estratto-conto', [EstrattoContoAnagraficaController::class, 'show'])
        ->withoutScopedBindings()
        ->name('anagrafiche.estratto-conto');
    
    Route::get('/anagrafiche/{anagrafica}/estratto-conto/print', [EstrattoContoAnagraficaController::class, 'print'])
        ->withoutScopedBindings()
        ->name('anagrafiche.estratto-conto.print');

    // Il fascicolo per il legale di una persona. L'anteprima per la finestra (un GET: non scrive niente), l'archivio .zip con la riga del
    // registro della persona, e l'indice e il prospetto conservati, riaperti dalla sua pagina. Solo nel pannello, mai fra le rotte del portale.
    // Come l'estratto conto, senza vincolo sul figlio: chi è stato tolto dal condominio con rate ancora sue ha ancora il suo fascicolo, e la guardia è nel
    // controller (`Anagrafica::delCondominio`).
    Route::get('/anagrafiche/{anagrafica}/fascicolo-legale', [\App\Http\Controllers\Gestionale\Movimenti\FascicoloLegaleController::class, 'anteprima'])
        ->withoutScopedBindings()
        ->name('anagrafiche.fascicolo-legale');
    Route::post('/anagrafiche/{anagrafica}/fascicolo-legale', [\App\Http\Controllers\Gestionale\Movimenti\FascicoloLegaleController::class, 'prepara'])
        ->withoutScopedBindings()
        ->name('anagrafiche.fascicolo-legale.prepara');
    Route::get('/anagrafiche/{anagrafica}/fascicolo-legale/documenti/{documento}', [\App\Http\Controllers\Gestionale\Movimenti\FascicoloLegaleController::class, 'documento'])
        ->withoutScopedBindings()
        ->whereNumber('documento')->name('anagrafiche.fascicolo-legale.documento');

    // B2, S6: il rimborso del credito dall'estratto conto — denaro che esce a fronte di una quota a credito. Senza vincolo sul figlio, come l'estratto
    // conto da cui parte: la guardia è nel controller (`Anagrafica::delCondominio`).
    Route::post('/anagrafiche/{anagrafica}/rimborsi', [\App\Http\Controllers\Gestionale\Rimborsi\RimborsoCreditoController::class, 'store'])
        ->withoutScopedBindings()
        ->name('anagrafiche.rimborsi.store');

    // Coda 1078: «Sposta» e «Rimborsa» l'acconto di una persona in una gestione dove non ha quote. La finestra legge i suoi dati dal GET; senza vincolo sul
    // figlio, come il rimborso del credito: la guardia è nel controller e nella richiesta (`Anagrafica::delCondominio`).
    Route::get('/anagrafiche/{anagrafica}/acconti/{gestione}', [\App\Http\Controllers\Gestionale\Incassi\AccontoDellaPersonaController::class, 'finestra'])
        ->withoutScopedBindings()->whereNumber('gestione')
        ->name('anagrafiche.acconti.finestra');
    Route::post('/anagrafiche/{anagrafica}/acconti/{gestione}/sposta', [\App\Http\Controllers\Gestionale\Incassi\AccontoDellaPersonaController::class, 'sposta'])
        ->withoutScopedBindings()->whereNumber('gestione')
        ->name('anagrafiche.acconti.sposta');
    // Coda 1092 (decisione 1381): con una data prima di versamenti già registrati, che cosa cambia se lo spostamento paga le rate di quel giorno. Sola lettura.
    Route::post('/anagrafiche/{anagrafica}/acconti/{gestione}/ordine', [\App\Http\Controllers\Gestionale\Incassi\AccontoDellaPersonaController::class, 'ordine'])
        ->withoutScopedBindings()->whereNumber('gestione')
        ->name('anagrafiche.acconti.ordine');
    Route::post('/anagrafiche/{anagrafica}/acconti/{gestione}/rimborsa', [\App\Http\Controllers\Gestionale\Incassi\AccontoDellaPersonaController::class, 'rimborsa'])
        ->withoutScopedBindings()->whereNumber('gestione')
        ->name('anagrafiche.acconti.rimborsa');
    
    Route::post('/esercizi/{esercizio}/piani-rate/{pianoRate}/regenerate', PianoRateGenerationController::class)
    ->name('esercizi.piani-rate.regenerate');

    // Coda 1009 (decisione 1352): «Ridividi con il preventivo del nuovo anno» — l'esercizio del piano e il ricalcolo, in un gesto solo.
    Route::post('/esercizi/{esercizio}/piani-rate/{pianoRate}/ridividi', \App\Http\Controllers\Gestionale\PianiRate\RidividiConIlPreventivoController::class)
        ->name('esercizi.piani-rate.ridividi');

    // Libro Giornale — elenco scritture contabili, annidato per esercizio così
    // il dropdown esercizio di PageHeaderGuide funziona out-of-the-box.
    Route::get('esercizi/{esercizio}/scritture', [ScritturaContabileController::class, 'index'])
        ->name('esercizi.scritture.index');

    // Stampa riga per riga (§10.1.2 di docs/registri_contabili.md) — stessi filtri dell'elenco.
    Route::get('esercizi/{esercizio}/scritture/print', [ScritturaContabileController::class, 'stampa'])
        ->name('esercizi.scritture.print');

    // Registro di contabilità (art. 1130, comma 1, n. 7 c.c.) — punto 1 della sequenza di
    // docs/registri_contabili.md. È la voce «Registro di contabilità» del menu Movimenti.
    Route::get('esercizi/{esercizio}/registro-contabilita', [RegistroContabilitaController::class, 'index'])
        ->name('esercizi.registro-contabilita.index');

    Route::get('esercizi/{esercizio}/registro-contabilita/print', [RegistroContabilitaController::class, 'stampa'])
        ->name('esercizi.registro-contabilita.print');

    // Stato patrimoniale — punto 3 di docs/registri_contabili.md (D16–D20), beta.25.
    Route::get('esercizi/{esercizio}/stato-patrimoniale', [StatoPatrimonialeController::class, 'index'])
        ->name('esercizi.stato-patrimoniale.index');

    Route::get('esercizi/{esercizio}/stato-patrimoniale/print', [StatoPatrimonialeController::class, 'stampa'])
        ->name('esercizi.stato-patrimoniale.print');

    // Il rendiconto: la sintesi (l'esito dei controlli, i riquadri, il prospetto della gestione), la cassa e i controlli, una scheda per richiesta;
    // il fascicolo per l'assemblea in un PDF solo. Dietro il pannello, mai fra le rotte del portale.
    Route::get('esercizi/{esercizio}/rendiconto', [\App\Http\Controllers\Gestionale\Movimenti\RendicontoController::class, 'sintesi'])
        ->name('esercizi.rendiconto.sintesi');
    Route::get('esercizi/{esercizio}/rendiconto/cassa', [\App\Http\Controllers\Gestionale\Movimenti\RendicontoController::class, 'cassa'])
        ->name('esercizi.rendiconto.cassa');
    Route::get('esercizi/{esercizio}/rendiconto/controlli', [\App\Http\Controllers\Gestionale\Movimenti\RendicontoController::class, 'controlli'])
        ->name('esercizi.rendiconto.controlli');
    // Il prospetto «chiusura e apertura» stampato da solo, con le cifre di questo momento.
    Route::get('esercizi/{esercizio}/rendiconto/prospetto-chiusura-apertura/stampa', [\App\Http\Controllers\Gestionale\Movimenti\RendicontoController::class, 'prospettoStampa'])
        ->name('esercizi.rendiconto.prospetto.stampa');
    // Le possibili cause di una differenza con la banca: «Ignora» con la nota, «Riapri». Il registro sta nella nota sintetica, e lo scrive solo il programma.
    Route::post('esercizi/{esercizio}/rendiconto/controlli/banca/ignora', [\App\Http\Controllers\Gestionale\Movimenti\RendicontoBancaController::class, 'ignora'])
        ->name('esercizi.rendiconto.controlli.banca.ignora');
    Route::post('esercizi/{esercizio}/rendiconto/controlli/banca/riapri', [\App\Http\Controllers\Gestionale\Movimenti\RendicontoBancaController::class, 'riapri'])
        ->name('esercizi.rendiconto.controlli.banca.riapri');
    Route::get('esercizi/{esercizio}/rendiconto/fascicolo', [\App\Http\Controllers\Gestionale\Movimenti\RendicontoController::class, 'fascicolo'])
        ->name('esercizi.rendiconto.fascicolo');

    // La nota sintetica esplicativa del rendiconto: la scheda, la bozza, la copia da un altro esercizio, i testi dello studio, la stampa da sola. Dietro il
    // pannello, mai fra le rotte del portale.
    Route::get('esercizi/{esercizio}/rendiconto/nota', [\App\Http\Controllers\Gestionale\Movimenti\RendicontoNotaController::class, 'show'])
        ->name('esercizi.rendiconto.nota');
    Route::put('esercizi/{esercizio}/rendiconto/nota', [\App\Http\Controllers\Gestionale\Movimenti\RendicontoNotaController::class, 'update'])
        ->name('esercizi.rendiconto.nota.update');
    Route::get('esercizi/{esercizio}/rendiconto/nota/copia', [\App\Http\Controllers\Gestionale\Movimenti\RendicontoNotaController::class, 'copia'])
        ->name('esercizi.rendiconto.nota.copia');
    Route::get('esercizi/{esercizio}/rendiconto/nota/stampa', [\App\Http\Controllers\Gestionale\Movimenti\RendicontoNotaController::class, 'stampa'])
        ->name('esercizi.rendiconto.nota.stampa');
    Route::post('esercizi/{esercizio}/rendiconto/nota/genera', [\App\Http\Controllers\Gestionale\Movimenti\RendicontoNotaController::class, 'genera'])
        ->name('esercizi.rendiconto.nota.genera');
    Route::post('nota-sintetica/testi', [\App\Http\Controllers\Gestionale\Movimenti\RendicontoNotaController::class, 'salvaTesto'])
        ->name('nota-sintetica.testi.store');
    // `{testo}` arriva grezzo: che sia un testo della nota valido nel condominio lo controlla il controller (404).
    Route::put('nota-sintetica/testi/{testo}', [\App\Http\Controllers\Gestionale\Movimenti\RendicontoNotaController::class, 'rinominaTesto'])
        ->name('nota-sintetica.testi.update');
    Route::delete('nota-sintetica/testi/{testo}', [\App\Http\Controllers\Gestionale\Movimenti\RendicontoNotaController::class, 'eliminaTesto'])
        ->name('nota-sintetica.testi.destroy');

    // Le versioni del rendiconto per l'assemblea: «Ferma per l'assemblea», le parti conservate una per una, il PDF mandato, l'approvazione, l'eliminazione
    // di una versione mai approvata, e i documenti di una versione. Dietro il pannello, mai fra le rotte del portale.
    Route::post('esercizi/{esercizio}/rendiconto/versioni', [\App\Http\Controllers\Gestionale\Movimenti\RendicontoVersioniController::class, 'store'])
        ->name('esercizi.rendiconto.versioni.store');
    Route::post('esercizi/{esercizio}/rendiconto/versioni/{versione}/parti', [\App\Http\Controllers\Gestionale\Movimenti\RendicontoVersioniController::class, 'parte'])
        ->whereNumber('versione')->name('esercizi.rendiconto.versioni.parte');
    Route::post('esercizi/{esercizio}/rendiconto/versioni/{versione}/pdf', [\App\Http\Controllers\Gestionale\Movimenti\RendicontoVersioniController::class, 'carica'])
        ->whereNumber('versione')->name('esercizi.rendiconto.versioni.carica');
    Route::post('esercizi/{esercizio}/rendiconto/versioni/{versione}/approvazione', [\App\Http\Controllers\Gestionale\Movimenti\RendicontoVersioniController::class, 'approva'])
        ->whereNumber('versione')->name('esercizi.rendiconto.versioni.approva');
    Route::delete('esercizi/{esercizio}/rendiconto/versioni/{versione}', [\App\Http\Controllers\Gestionale\Movimenti\RendicontoVersioniController::class, 'destroy'])
        ->whereNumber('versione')->name('esercizi.rendiconto.versioni.destroy');
    Route::get('esercizi/{esercizio}/rendiconto/versioni/{versione}/documenti/{documento}', [\App\Http\Controllers\Gestionale\Movimenti\RendicontoVersioniController::class, 'documento'])
        ->whereNumber('versione')->whereNumber('documento')->name('esercizi.rendiconto.versioni.documento');

    // Il rendiconto: il riepilogo finanziario per competenza, una scheda con la sua richiesta, e la sua stampa.
    Route::get('esercizi/{esercizio}/rendiconto/riepilogo-finanziario', [RiepilogoPerCompetenzaController::class, 'index'])
        ->name('esercizi.rendiconto.riepilogo');
    Route::get('esercizi/{esercizio}/rendiconto/riepilogo-finanziario/stampa', [RiepilogoPerCompetenzaController::class, 'stampa'])
        ->name('esercizi.rendiconto.riepilogo.stampa');

    // Il rendiconto: la scheda «Condòmini», le posizioni (§ 9) e i crediti per anzianità (§ 10), con le loro stampe. Sono i dati di tutti i
    // condòmini: qui, dietro il pannello, mai fra le rotte del portale.
    Route::get('esercizi/{esercizio}/rendiconto/condomini', [\App\Http\Controllers\Gestionale\Movimenti\RendicontoCondominiController::class, 'index'])
        ->name('esercizi.rendiconto.condomini');
    Route::get('esercizi/{esercizio}/rendiconto/condomini/posizioni/stampa', [\App\Http\Controllers\Gestionale\Movimenti\RendicontoCondominiController::class, 'stampaPosizioni'])
        ->name('esercizi.rendiconto.condomini.posizioni.stampa');
    Route::get('esercizi/{esercizio}/rendiconto/condomini/crediti/stampa', [\App\Http\Controllers\Gestionale\Movimenti\RendicontoCondominiController::class, 'stampaCrediti'])
        ->name('esercizi.rendiconto.condomini.crediti.stampa');

    // Il rendiconto: la scheda «Conguaglio», la proposta di conguaglio per persona e unità, con le sue due stampe e il foglio della persona, uno per uno o
    // in un archivio. Sono i dati di tutti i condòmini: qui, dietro il pannello, mai fra le rotte del portale.
    Route::get('esercizi/{esercizio}/rendiconto/conguaglio', [\App\Http\Controllers\Gestionale\Movimenti\RendicontoConguaglioController::class, 'index'])
        ->name('esercizi.rendiconto.conguaglio');
    // Che cosa fa l'inquilino senza rate a suo nome con la sua parte: la scelta della riga, con il perché nel registro.
    Route::post('esercizi/{esercizio}/rendiconto/conguaglio/inquilino-senza-rate', [\App\Http\Controllers\Gestionale\Movimenti\RendicontoConguaglioController::class, 'inquilinoSenzaRate'])
        ->name('esercizi.rendiconto.conguaglio.inquilino-senza-rate');
    Route::get('esercizi/{esercizio}/rendiconto/conguaglio/stampa', [\App\Http\Controllers\Gestionale\Movimenti\RendicontoConguaglioController::class, 'stampaPerPersona'])
        ->name('esercizi.rendiconto.conguaglio.stampa');
    Route::get('esercizi/{esercizio}/rendiconto/conguaglio/per-tabella/stampa', [\App\Http\Controllers\Gestionale\Movimenti\RendicontoConguaglioController::class, 'stampaPerTabella'])
        ->name('esercizi.rendiconto.conguaglio.per-tabella.stampa');
    Route::get('esercizi/{esercizio}/rendiconto/conguaglio/fogli', [\App\Http\Controllers\Gestionale\Movimenti\RendicontoConguaglioController::class, 'fogli'])
        ->name('esercizi.rendiconto.conguaglio.fogli');
    Route::get('esercizi/{esercizio}/rendiconto/conguaglio/fogli/{persona}', [\App\Http\Controllers\Gestionale\Movimenti\RendicontoConguaglioController::class, 'foglio'])
        ->whereNumber('persona')->name('esercizi.rendiconto.conguaglio.foglio');
    // I fogli per email: la finestra, l'anteprima, l'invio, il rinvio dei non partiti, lo stato degli invii che la scheda rilegge e il PDF partito.
    Route::get('esercizi/{esercizio}/rendiconto/conguaglio/invio/opzioni', [\App\Http\Controllers\Gestionale\Movimenti\RendicontoConguaglioInvioController::class, 'opzioni'])
        ->name('esercizi.rendiconto.conguaglio.invio.opzioni');
    Route::post('esercizi/{esercizio}/rendiconto/conguaglio/invio/anteprima', [\App\Http\Controllers\Gestionale\Movimenti\RendicontoConguaglioInvioController::class, 'anteprima'])
        ->name('esercizi.rendiconto.conguaglio.invio.anteprima');
    Route::post('esercizi/{esercizio}/rendiconto/conguaglio/invio', [\App\Http\Controllers\Gestionale\Movimenti\RendicontoConguaglioInvioController::class, 'invia'])
        ->name('esercizi.rendiconto.conguaglio.invio');
    Route::post('esercizi/{esercizio}/rendiconto/conguaglio/invio/riprova', [\App\Http\Controllers\Gestionale\Movimenti\RendicontoConguaglioInvioController::class, 'riprova'])
        ->name('esercizi.rendiconto.conguaglio.invio.riprova');
    Route::get('esercizi/{esercizio}/rendiconto/conguaglio/invio/stato', [\App\Http\Controllers\Gestionale\Movimenti\RendicontoConguaglioInvioController::class, 'stato'])
        ->name('esercizi.rendiconto.conguaglio.invio.stato');
    Route::get('esercizi/{esercizio}/rendiconto/conguaglio/invio/{invio}/pdf', [\App\Http\Controllers\Gestionale\Movimenti\RendicontoConguaglioInvioController::class, 'pdf'])
        ->whereNumber('invio')->name('esercizi.rendiconto.conguaglio.invio.pdf');

    // Il mastrino di un conto contabile — punto 2 di docs/registri_contabili.md (D21), beta.26.
    // Pagina figlia dello Stato patrimoniale, non una voce della barra. Il conto si risolve
    // dentro il condominio dell'esercizio (`Esercizio::contiContabili()`): scoped come le altre.
    Route::get('esercizi/{esercizio}/conti/{contoContabile}/movimenti', [MastrinoController::class, 'index'])
        ->name('esercizi.conti.movimenti');

    Route::get('esercizi/{esercizio}/conti/{contoContabile}/movimenti/print', [MastrinoController::class, 'stampa'])
        ->name('esercizi.conti.movimenti.print');

    // Il libro mastro: tutti i mastrini dell'esercizio in un foglio solo.
    Route::get('esercizi/{esercizio}/libro-mastro/print', [MastrinoController::class, 'stampaLibroMastro'])
        ->name('esercizi.libro-mastro.print');

    Route::get('situazione-debitoria', SituazioneDebitoriaController::class)
        ->name('situazione-debitoria');

    // Coda 167, decisione 30.8: le rate di chi ha versato per un altro, per scegliere dove va la parte in più.
    Route::get('rate-di-chi-ha-versato', RateDiChiHaVersatoController::class)
        ->name('rate-di-chi-ha-versato');
    
    // `only()` e non un `resource` intero: `IncassoRateController` implementa **solo** queste
    // quattro azioni. Un incasso non si modifica e non si cancella: si **storna** (la rotta qui
    // sotto), perché la partita doppia non ammette la riscrittura di una scrittura registrata.
    // `edit`, `update` e `destroy` puntavano a metodi inesistenti e rispondevano **500**. Rimosse
    // nella beta.61.
    Route::resource('movimenti-rate', IncassoRateController::class)
        ->only(['index', 'create', 'store', 'show'])
        ->parameters(['movimenti-rate' => 'scrittura']);

    // 1.12.0-beta.3 (decisioni 217 e 218): prima di salvare, il modulo chiede se la distribuzione segue l'ordine delle scadenze. Sola lettura.
    Route::post('movimenti-rate/ordine', \App\Http\Controllers\Gestionale\Movimenti\OrdineImputazioneController::class)
        ->name('movimenti-rate.ordine');

    // 1.13.0-beta.4 (Coda 1092, decisione 1377): «Rimetti in ordine». La finestra del modulo dell'incasso e quella del controllo (sola lettura), la scrittura
    // dal controllo e «Chiudi» sul suo riquadro. Il modulo e lo storno scrivono dalle loro rotte.
    Route::post('movimenti-rate/rimetti-in-ordine/anteprima-incasso', [\App\Http\Controllers\Gestionale\Movimenti\RimettiInOrdineController::class, 'anteprimaIncasso'])
        ->name('movimenti-rate.rimetti-in-ordine.anteprima-incasso');
    Route::get('movimenti-rate/rimetti-in-ordine/anteprima', [\App\Http\Controllers\Gestionale\Movimenti\RimettiInOrdineController::class, 'anteprima'])
        ->name('movimenti-rate.rimetti-in-ordine.anteprima');
    Route::post('movimenti-rate/rimetti-in-ordine', [\App\Http\Controllers\Gestionale\Movimenti\RimettiInOrdineController::class, 'store'])
        ->name('movimenti-rate.rimetti-in-ordine');
    Route::post('movimenti-rate/rimetti-in-ordine/chiudi', [\App\Http\Controllers\Gestionale\Movimenti\RimettiInOrdineController::class, 'chiudi'])
        ->name('movimenti-rate.rimetti-in-ordine.chiudi');

    Route::post('movimenti-rate/{scrittura}/storno', StornoIncassoController::class)
        ->name('movimenti-rate.storno');

    // Coda 209 (1.11.0-beta.49, decisione 75.5): l'avviso della conferma dello storno, in sola lettura.
    Route::get('movimenti-rate/{scrittura}/storno/anteprima', [StornoIncassoController::class, 'anteprima'])
        ->name('movimenti-rate.storno.anteprima');

    // 1.12.0-beta.2 (decisioni 197, 200, 201): le ricevute degli incassi, una o tante, stampate o inviate per email. `{scrittura}` e `{invio}`
    // arrivano grezzi, come nelle rotte degli incassi: il controllo che siano di questo condominio lo fa il controller (404).
    Route::get('ricevute', [RicevuteIncassiController::class, 'index'])->name('ricevute.index');
    // I PDF si chiedono con un POST (la stampa scrive il registro). Un GET sullo stesso indirizzo è la scheda di un PDF ricaricata, riaperta
    // dalla cronologia o copiata: non rifà niente e non scrive niente, riporta alla pagina delle ricevute con una frase, invece del 405. Stanno
    // prima delle rotte con `{scrittura}`, perché nessuna le prenda; i nomi sono loro, perché quelli delle POST restano dei POST.
    Route::get('ricevute/stampa', [RicevuteIncassiController::class, 'riapriPdf'])->defaults('pdf', 'stampa')->name('ricevute.stampa.riapri');
    Route::get('ricevute/pdf-anteprima', [RicevuteIncassiController::class, 'riapriPdf'])->defaults('pdf', 'pdf-anteprima')->name('ricevute.pdf-anteprima.riapri');
    Route::get('ricevute/pdf-per-persona', [RicevuteIncassiController::class, 'riapriPdf'])->defaults('pdf', 'pdf-per-persona')->name('ricevute.pdf-per-persona.riapri');
    Route::get('ricevute/{scrittura}/opzioni', [RicevuteIncassiController::class, 'opzioni'])->name('ricevute.opzioni');
    Route::post('ricevute/anteprima', [RicevuteIncassiController::class, 'anteprima'])->name('ricevute.anteprima');
    Route::post('ricevute/stampa', [RicevuteIncassiController::class, 'stampa'])->name('ricevute.stampa');
    // Lo stesso PDF della stampa, che non è una ricevuta: non scrive il registro, quindi non brucia l'originale (decisione 204).
    Route::post('ricevute/pdf-anteprima', [RicevuteIncassiController::class, 'anteprimaPdf'])->name('ricevute.pdf-anteprima');
    // Un PDF per persona in un archivio .zip, con l'elenco degli indirizzi, per chi le manda dal suo programma di posta (decisione 207.2).
    Route::post('ricevute/pdf-per-persona', [RicevuteIncassiController::class, 'pdfPerPersona'])->name('ricevute.pdf-per-persona');
    Route::post('ricevute/invia', [RicevuteIncassiController::class, 'invia'])->name('ricevute.invia');
    Route::post('ricevute/prova', [RicevuteIncassiController::class, 'provaAMe'])->name('ricevute.prova');
    Route::post('ricevute/riprova', [RicevuteIncassiController::class, 'riprova'])->name('ricevute.riprova');
    // L'invio a un indirizzo scritto a mano ha un limite di dieci al minuto per utente (decisione 204), che il controller conta per questa rotta, per
    // «Invia di nuovo» e per «Riprova» (`LimiteAltroIndirizzo`).
    Route::post('ricevute/{scrittura}/invia', [RicevuteIncassiController::class, 'inviaUna'])->name('ricevute.invia-una');
    Route::post('ricevute/invii/{invio}/di-nuovo', [RicevuteIncassiController::class, 'inviaDiNuovo'])->name('ricevute.invia-di-nuovo');
    // «Non serve comunicarla»: l'avviso delle annullate da comunicare per questa ricevuta si spegne (decisione 205).
    Route::post('ricevute/{scrittura}/non-serve-comunicarla', [RicevuteIncassiController::class, 'nonServeComunicarla'])->name('ricevute.non-serve-comunicarla');

    // 1.12.0-beta.4: gli avvisi di compensazione, dalla sezione «Compensazioni senza avviso» della pagina delle ricevute: la stampa (un POST: scrive il
    // registro) e l'invio per email. Le compensazioni arrivano nella richiesta: che siano di questo condominio lo controlla il servizio (404).
    Route::post('compensazioni/avvisi/stampa', [\App\Http\Controllers\Gestionale\Movimenti\AvvisiCompensazioneController::class, 'stampa'])->name('ricevute.avvisi-compensazione.stampa');
    Route::post('compensazioni/avvisi/invia', [\App\Http\Controllers\Gestionale\Movimenti\AvvisiCompensazioneController::class, 'invia'])->name('ricevute.avvisi-compensazione.invia');

    // 1.12.0-beta.4: le rate scadute, una riga per persona, con i filtri nell'indirizzo; la vista «In scadenza nei prossimi N giorni»; la
    // stampa dell'elenco (un GET: non scrive niente). Solo nel pannello, mai fra le rotte del portale.
    Route::get('rate-scadute', [\App\Http\Controllers\Gestionale\Movimenti\RateScaduteController::class, 'index'])->name('rate-scadute.index');
    Route::get('rate-scadute/stampa', [\App\Http\Controllers\Gestionale\Movimenti\RateScaduteController::class, 'stampa'])->name('rate-scadute.stampa');

    // 1.12.0-beta.4: l'accordo di rientro di una persona, dalla riga delle rate scadute: gli accordi e le rate che un accordo può coprire, la
    // registrazione, l'autorizzazione dell'assemblea arrivata dopo, la chiusura, la scansione firmata. `{accordo}` arriva grezzo: che sia di
    // questo condominio lo controlla il controller (404).
    Route::get('accordi-rientro', [\App\Http\Controllers\Gestionale\Movimenti\AccordiRientroController::class, 'index'])->name('accordi-rientro.index');
    Route::post('accordi-rientro', [\App\Http\Controllers\Gestionale\Movimenti\AccordiRientroController::class, 'store'])->name('accordi-rientro.store');
    Route::post('accordi-rientro/{accordo}/autorizza', [\App\Http\Controllers\Gestionale\Movimenti\AccordiRientroController::class, 'autorizza'])->name('accordi-rientro.autorizza');
    Route::post('accordi-rientro/{accordo}/parte-fuori', [\App\Http\Controllers\Gestionale\Movimenti\AccordiRientroController::class, 'parteFuori'])->name('accordi-rientro.parte-fuori');
    Route::post('accordi-rientro/{accordo}/chiudi', [\App\Http\Controllers\Gestionale\Movimenti\AccordiRientroController::class, 'chiudi'])->name('accordi-rientro.chiudi');
    // La decadenza, registrata dall'amministratore: chiude l'accordo. La stampa dell'accordo con il calendario, per la persona (un GET: non scrive niente).
    Route::post('accordi-rientro/{accordo}/decadenza', [\App\Http\Controllers\Gestionale\Movimenti\AccordiRientroController::class, 'decadenza'])->name('accordi-rientro.decadenza');
    Route::get('accordi-rientro/{accordo}/stampa', [\App\Http\Controllers\Gestionale\Movimenti\AccordiRientroController::class, 'stampa'])->name('accordi-rientro.stampa');
    Route::get('accordi-rientro/{accordo}/documento', [\App\Http\Controllers\Gestionale\Movimenti\AccordiRientroController::class, 'documento'])->name('accordi-rientro.documento');

    // Gli addebiti a una persona sola, dal riquadro delle quote non assegnate del piano, dall'estratto conto e dalla scheda «Conguaglio»: la proposta,
    // la registrazione, l'annullamento. `{addebito}` arriva grezzo: che sia un addebito di questo condominio lo controlla il controller (404).
    Route::get('addebiti/proposta', [\App\Http\Controllers\Gestionale\Movimenti\AddebitiController::class, 'proposta'])->name('addebiti.proposta');
    Route::post('addebiti', [\App\Http\Controllers\Gestionale\Movimenti\AddebitiController::class, 'store'])->name('addebiti.store');
    Route::post('addebiti/{addebito}/annulla', [\App\Http\Controllers\Gestionale\Movimenti\AddebitiController::class, 'annulla'])->name('addebiti.annulla');

    // Gli interessi di mora, dall'elenco delle rate scadute: la proposta a una data per le persone scelte, riga per riga, e la registrazione delle righe
    // tenute. Le spese per il ritardo senza fattura in blocco: la proposta (l'unità di ognuno, dove si scrivono, le voci). Le persone devono essere di
    // questo condominio (404).
    Route::get('addebiti/interessi/proposta', [\App\Http\Controllers\Gestionale\Movimenti\InteressiController::class, 'proposta'])->name('addebiti.interessi.proposta');
    Route::post('addebiti/interessi', [\App\Http\Controllers\Gestionale\Movimenti\InteressiController::class, 'store'])->name('addebiti.interessi.store');
    Route::get('addebiti/spese/proposta', [\App\Http\Controllers\Gestionale\Movimenti\InteressiController::class, 'spese'])->name('addebiti.spese.proposta');

    // Le regole del recupero dei crediti del condominio, con la loro storia: l'elenco, una regola nuova, l'eliminazione di una regola mai usata.
    // La regola nuova e l'eliminazione le fa chi ha «Modifica condomini» (il controller, 403): l'elenco lo vede chiunque abbia il pannello.
    // `{regola}` arriva grezzo: che sia di questo condominio lo controlla il controller (404).
    Route::get('recupero-crediti', [\App\Http\Controllers\Gestionale\Struttura\RegoleRecuperoController::class, 'index'])->name('recupero-crediti.index');
    Route::post('recupero-crediti', [\App\Http\Controllers\Gestionale\Struttura\RegoleRecuperoController::class, 'store'])->name('recupero-crediti.store');
    // Il tasso legale di un anno che il programma non ha ancora, scritto a mano per tutti i condomini: lo scrive e lo toglie chi gestisce le impostazioni
    // generali (il controller, 403). L'anno arriva nel corpo; queste due stanno prima di `{regola}`, che altrimenti prenderebbe «tasso-legale».
    // Decisioni 493 e 494 (1): le otto scelte sugli interessi degli eredi del condominio (chi modifica il condominio, il controller: 403).
    Route::post('recupero-crediti/interessi-eredi', [\App\Http\Controllers\Gestionale\Struttura\RegoleRecuperoController::class, 'salvaInteressiEredi'])->name('recupero-crediti.interessi-eredi');
    Route::post('recupero-crediti/tasso-legale', [\App\Http\Controllers\Gestionale\Struttura\RegoleRecuperoController::class, 'scriviTassoLegale'])->name('recupero-crediti.tasso-legale.store');
    Route::delete('recupero-crediti/tasso-legale', [\App\Http\Controllers\Gestionale\Struttura\RegoleRecuperoController::class, 'togliTassoLegale'])->name('recupero-crediti.tasso-legale.destroy');
    Route::delete('recupero-crediti/{regola}', [\App\Http\Controllers\Gestionale\Struttura\RegoleRecuperoController::class, 'destroy'])->name('recupero-crediti.destroy');

    // Le impostazioni del condominio, la scheda «Impostazioni» dell'area «Condominio»: la pagina e «Salva» (chi modifica il condominio, il controller: 403).
    Route::get('impostazioni', [\App\Http\Controllers\Gestionale\Struttura\ImpostazioniCondominioController::class, 'index'])->name('impostazioni.index');
    Route::post('impostazioni', [\App\Http\Controllers\Gestionale\Struttura\ImpostazioniCondominioController::class, 'update'])->name('impostazioni.update');
    // «Il portale dei condòmini» della stessa scheda (1505): l'interruttore delle cifre e il conto per i bonifici, con il suo «Salva».
    Route::patch('impostazioni/portale', [\App\Http\Controllers\Gestionale\Struttura\ImpostazioniCondominioController::class, 'portale'])->name('impostazioni.portale');

    // 1.12.0-beta.4: le lettere ai condòmini (promemoria, sollecito, diffida, messa in mora) dalle rate scadute e dall'estratto conto. Il PDF si
    // chiede con un POST (la stampa scrive il registro); un GET sugli stessi indirizzi riporta alle rate scadute con una frase. `{invio}` e
    // `{documento}` arrivano grezzi: che siano di questo condominio e di una lettera lo controlla il controller (404).
    Route::get('lettere/opzioni', [\App\Http\Controllers\Gestionale\Movimenti\LettereController::class, 'opzioni'])->name('lettere.opzioni');
    Route::post('lettere/anteprima', [\App\Http\Controllers\Gestionale\Movimenti\LettereController::class, 'anteprima'])->name('lettere.anteprima');
    Route::get('lettere/stampa', [\App\Http\Controllers\Gestionale\Movimenti\LettereController::class, 'riapriPdf'])->name('lettere.stampa.riapri');
    Route::get('lettere/pdf-anteprima', [\App\Http\Controllers\Gestionale\Movimenti\LettereController::class, 'riapriPdf'])->name('lettere.pdf-anteprima.riapri');
    Route::get('lettere/pdf-per-persona', [\App\Http\Controllers\Gestionale\Movimenti\LettereController::class, 'riapriPdf'])->name('lettere.pdf-per-persona.riapri');
    Route::post('lettere/stampa', [\App\Http\Controllers\Gestionale\Movimenti\LettereController::class, 'stampa'])->name('lettere.stampa');
    Route::post('lettere/pdf-anteprima', [\App\Http\Controllers\Gestionale\Movimenti\LettereController::class, 'anteprimaPdf'])->name('lettere.pdf-anteprima');
    Route::post('lettere/pdf-per-persona', [\App\Http\Controllers\Gestionale\Movimenti\LettereController::class, 'pdfPerPersona'])->name('lettere.pdf-per-persona');
    Route::post('lettere/invia', [\App\Http\Controllers\Gestionale\Movimenti\LettereController::class, 'invia'])->name('lettere.invia');
    Route::post('lettere/prova', [\App\Http\Controllers\Gestionale\Movimenti\LettereController::class, 'prova'])->name('lettere.prova');
    Route::post('lettere/riprova', [\App\Http\Controllers\Gestionale\Movimenti\LettereController::class, 'riprova'])->name('lettere.riprova');
    // «Salva come modello…» e «Aggiorna» dalla finestra. `{modello}` arriva grezzo: che sia di questo condominio, o per tutti, lo controlla il controller (404).
    Route::post('lettere/modelli', [\App\Http\Controllers\Gestionale\Movimenti\LettereController::class, 'salvaModello'])->name('lettere.modelli.store');
    Route::put('lettere/modelli/{modello}', [\App\Http\Controllers\Gestionale\Movimenti\LettereController::class, 'aggiornaModello'])->name('lettere.modelli.update');
    Route::post('lettere/spedizione', [\App\Http\Controllers\Gestionale\Movimenti\LettereController::class, 'spedizione'])->name('lettere.spedizione');
    Route::post('lettere/invii/{invio}/di-nuovo', [\App\Http\Controllers\Gestionale\Movimenti\LettereController::class, 'inviaDiNuovo'])->name('lettere.invia-di-nuovo');
    // 1.12.0-beta.13 (decisioni 569, 577 e 588): le lettere per PEC dalla casella dello studio, «Manda di nuovo per PEC» e la ricevuta di consegna sulla riga.
    Route::post('lettere/pec', [\App\Http\Controllers\Gestionale\Movimenti\LettereController::class, 'pec'])->name('lettere.pec');
    Route::post('lettere/invii/{invio}/pec-di-nuovo', [\App\Http\Controllers\Gestionale\Movimenti\LettereController::class, 'pecDiNuovo'])->name('lettere.pec-di-nuovo');
    // Le PEC non partite o non consegnate: in blocco dalla casella dello studio, o stampate per la posta (tutte, o quelle della riga).
    Route::post('lettere/pec-non-partite', [\App\Http\Controllers\Gestionale\Movimenti\LettereController::class, 'pecNonPartite'])->name('lettere.pec-non-partite');
    Route::post('lettere/pec-non-partite/stampa', [\App\Http\Controllers\Gestionale\Movimenti\LettereController::class, 'stampaPecNonPartite'])
        ->name('lettere.pec-non-partite.stampa');
    Route::post('lettere/invii/{invio}/ricevuta', [\App\Http\Controllers\Gestionale\Movimenti\LettereController::class, 'ricevuta'])->name('lettere.ricevuta');
    Route::post('lettere/invii/{invio}/spedizione', [\App\Http\Controllers\Gestionale\Movimenti\LettereController::class, 'correggiSpedizione'])->name('lettere.spedizione.correggi');
    Route::get('lettere/invii/{invio}/pdf', [\App\Http\Controllers\Gestionale\Movimenti\LettereController::class, 'pdfConservato'])->name('lettere.pdf');
    Route::post('lettere/invii/{invio}/prove', [\App\Http\Controllers\Gestionale\Movimenti\LettereController::class, 'allegaProva'])->name('lettere.prove.store');
    Route::get('lettere/invii/{invio}/prove/{documento}', [\App\Http\Controllers\Gestionale\Movimenti\LettereController::class, 'scaricaProva'])->name('lettere.prove.scarica');
    Route::delete('lettere/invii/{invio}/prove/{documento}', [\App\Http\Controllers\Gestionale\Movimenti\LettereController::class, 'togliProva'])->name('lettere.prove.togli');

    // La conferma della card «Crediti da riallineare» della pagina «Incassi rate» (decisioni 75.1 e 76.1).
    Route::post('/riallinea-crediti', RiallineaCreditiController::class)
        ->name('riallinea-crediti');
    // «Chiudi» sulla stessa card quando è in sola lettura (Coda 285): ricordato per l'utente, torna quando le voci cambiano. Non scrive niente
    // in contabilità.
    Route::post('/riallinea-crediti/chiudi', [IncassoRateController::class, 'chiudiRiquadroCrediti'])
        ->name('riallinea-crediti.chiudi');
    
    Route::get('/movimenti', [MovimentiController::class, 'index'])
        ->name('movimenti.index');

    // --- PRIMA NOTA DIRETTA: REGOLAZIONE IMMEDIATA (costo → banca, senza fattura) ---
    Route::get('/regolazioni-immediate/create', [RegolazioneImmediataController::class, 'create'])
        ->name('regolazioni-immediate.create');

    Route::post('/regolazioni-immediate', [RegolazioneImmediataController::class, 'store'])
        ->name('regolazioni-immediate.store');

    Route::post('/regolazioni-immediate/{scrittura}/storno', [RegolazioneImmediataController::class, 'storno'])
        ->name('regolazioni-immediate.storno');

    // --- INCASSO DA TERZI: l'affitto dell'antenna, gli interessi, un rimborso (cassa → voce di entrata, senza rate) ---
    Route::get('/incassi-da-terzi/create', [IncassoDaTerziController::class, 'create'])
        ->name('incassi-da-terzi.create');

    Route::post('/incassi-da-terzi', [IncassoDaTerziController::class, 'store'])
        ->name('incassi-da-terzi.store');

    Route::post('/incassi-da-terzi/{scrittura}/storno', [IncassoDaTerziController::class, 'storno'])
        ->name('incassi-da-terzi.storno');

    // Le commissioni dei pagamenti scritte senza voce, per assegnarla a mano negli esercizi aperti: un elenco per esercizio.
    Route::get('esercizi/{esercizio}/commissioni-senza-voce', [CommissioniSenzaVoceController::class, 'index'])
        ->name('esercizi.commissioni-senza-voce.index');

    Route::post('esercizi/{esercizio}/commissioni-senza-voce/assegna', [CommissioniSenzaVoceController::class, 'assegna'])
        ->name('esercizi.commissioni-senza-voce.assegna');

    // «Assegnate da qui»: la voce data dall'elenco si cambia o si toglie, finché l'esercizio è aperto.
    Route::post('esercizi/{esercizio}/commissioni-senza-voce/cambia', [CommissioniSenzaVoceController::class, 'cambia'])
        ->name('esercizi.commissioni-senza-voce.cambia');

    Route::post('esercizi/{esercizio}/commissioni-senza-voce/togli', [CommissioniSenzaVoceController::class, 'togli'])
        ->name('esercizi.commissioni-senza-voce.togli');

    // --- GIROCONTI: spostamenti di liquidità fra casse (fondi = partizioni del c/c) ---
    Route::get('/giroconti', [GirocontoController::class, 'index'])
        ->name('giroconti.index');

    Route::get('/giroconti/create', [GirocontoController::class, 'create'])
        ->name('giroconti.create');

    Route::post('/giroconti', [GirocontoController::class, 'store'])
        ->name('giroconti.store');

    Route::post('/giroconti/{scrittura}/storno', [GirocontoController::class, 'storno'])
        ->name('giroconti.storno');

    Route::post('/giroconti/riallinea-fondi', [GirocontoController::class, 'riallinea'])
        ->name('giroconti.riallinea');

    // --- CICLO PASSIVO: FATTURE ---
    Route::get('/fatture', [FatturaPassivaController::class, 'index'])
        ->name('fatture.index');

    // Decisione D4 (1.11.0-beta.13): interrogato mentre il modulo si compila, per il
    // controllo duplicati a due livelli, mai bloccante. Sta prima di 'fetch-*' con
    // trattino per coerenza col resto del gruppo, dopo 'create' perché è lì che serve.
    Route::get('/fetch-fatture-simili', FetchFattureSimiliController::class)
        ->name('fetch-fatture-simili');

    // Coda 165 (1.11.0-beta.36): le fatture che una nota di credito del fornitore può rettificare,
    // con i motivi della scala già calcolati. In sola lettura, per il modulo e per «Collega a una fattura».
    Route::get('/fetch-fatture-rettificabili', [CollegamentoNotaCreditoController::class, 'candidate'])
        ->name('fetch-fatture-rettificabili');

    // Beta.14, decisione 1 di apertura: legge l'XML e restituisce i dati per
    // precompilare il form — non crea niente, il salvataggio resta 'fatture.store'.
    Route::post('/fatture/importa-xml', ImportaFatturaXmlController::class)
        ->name('fatture.importa-xml');

    Route::get('/fatture/create', [FatturaPassivaController::class, 'create'])
        ->name('fatture.create');

    Route::post('/fatture', [FatturaPassivaController::class, 'store'])
        ->name('fatture.store');

    Route::get('/fatture/{fattura}', [FatturaPassivaController::class, 'show'])
        ->name('fatture.show');

    Route::get('/fatture/{fattura}/edit', [FatturaPassivaController::class, 'edit'])
        ->name('fatture.edit');

    // Coda 689: «Metti a rate questa spesa» dal menu della riga dell'elenco: la scheda giusta del nuovo piano, con tutto già scelto.
    Route::get('/fatture/{fattura}/metti-a-rate', \App\Http\Controllers\Gestionale\Movimenti\MettiARateController::class)
        ->name('fatture.metti-a-rate');

    Route::put('/fatture/{fattura}', [FatturaPassivaController::class, 'update'])
        ->name('fatture.update');

    Route::delete('/fatture/{fattura}', [FatturaPassivaController::class, 'destroy'])
        ->name('fatture.destroy');

    Route::post('/fatture/{fattura}/storno', StornoFatturaController::class)
        ->name('fatture.storno');

    // Coda 687 (decisione 507): la correzione proposta per una fattura che una modifica ha spostato su un'altra gestione o spogliato di «Fuori
    // preventivo», su comando dell'amministratore dall'elenco delle fatture. Mai automatica.
    Route::post('/fatture/{fattura}/riporta-come-era', [FatturaPassivaController::class, 'riportaComeEra'])
        ->name('fatture.riporta-come-era');

    // Coda 165: il collegamento fra la nota di credito del fornitore e la fattura che rettifica,
    // per le note già registrate. {fattura} qui è la NOTA.
    Route::post('/fatture/{fattura}/collega-fattura', [CollegamentoNotaCreditoController::class, 'collega'])
        ->name('fatture.collega-fattura');

    Route::post('/fatture/{fattura}/scollega-fattura', [CollegamentoNotaCreditoController::class, 'scollega'])
        ->name('fatture.scollega-fattura');
    
    // --- APPROVAZIONE BASE: transizione da_approvare → approvata ---
    Route::post('/fatture/{fattura}/approva', [FatturaPassivaController::class, 'approva'])
        ->name('fatture.approva');
    
    // --- RATIFICA SFORO: transizione sforo_motivato → approvata dopo delibera assembleare ---
    Route::post('/fatture/{fattura}/approva-sforo', [FatturaPassivaController::class, 'approvaSforo'])
        ->name('fatture.approva-sforo');
    
    Route::get('/fatture/{fattura}/download/{documento}', [FatturaPassivaController::class, 'download'])
        ->name('fatture.download');

    // Allegati fuori dalla riscrittura contabile — Coda 102, 1.11.0-beta.12.
    Route::post('/fatture/{fattura}/documenti', [FatturaPassivaController::class, 'storeDocumento'])
        ->name('fatture.documenti.store');

    Route::delete('/fatture/{fattura}/documenti/{documento}', [FatturaPassivaController::class, 'destroyDocumento'])
        ->name('fatture.documenti.destroy');
    
    // --- CICLO PASSIVO: PAGAMENTI (v1.9.1) ---
    Route::get('/pagamenti-fornitori', [PagamentoFornitoreController::class, 'index'])
        ->name('pagamenti-fornitori.index');
        
    Route::get('/pagamenti-fornitori/create', [PagamentoFornitoreController::class, 'create'])
        ->name('pagamenti-fornitori.create');

    Route::post('/pagamenti-fornitori', [PagamentoFornitoreController::class, 'store'])
        ->name('pagamenti-fornitori.store');

    Route::get('/pagamenti-fornitori/pendenze', [PagamentoFornitoreController::class, 'pendenze'])
        ->name('pagamenti-fornitori.pendenze');

    Route::get('/pagamenti-fornitori/{pagamento}/distinta', [PagamentoFornitoreController::class, 'distinta'])
        ->name('pagamenti-fornitori.distinta');

    Route::get('/pagamenti-fornitori/{pagamento}', [PagamentoFornitoreController::class, 'show'])
        ->name('pagamenti-fornitori.show');

    Route::get('/pagamenti-fornitori/{pagamento}/edit', [PagamentoFornitoreController::class, 'edit'])
        ->name('pagamenti-fornitori.edit');

    Route::put('/pagamenti-fornitori/{pagamento}', [PagamentoFornitoreController::class, 'update'])
        ->name('pagamenti-fornitori.update');

    Route::post('/pagamenti-fornitori/{pagamento}/storno', StornoPagamentoController::class)
        ->name('pagamenti-fornitori.storno');

    // --- RITENUTE E DELEGHE F24 (v1.10.0-beta.38) ---
    Route::get('/f24', [DelegaF24Controller::class, 'index'])
        ->name('f24.index');

    Route::post('/f24/genera', [DelegaF24Controller::class, 'genera'])
        ->name('f24.genera');

    Route::get('/f24/{delega}', [DelegaF24Controller::class, 'show'])
        ->name('f24.show');

    // Il modello ministeriale, per chi paga allo sportello (v1.10.0-beta.39).
    Route::get('/f24/{delega}/modello', DelegaF24PrintController::class)
        ->name('f24.modello');

    Route::post('/f24/{delega}/versa', [DelegaF24Controller::class, 'conferma'])
        ->name('f24.versa');

    // Lo stato «Confermata» si raggiunge da qui (1.12.0-beta.14, Coda 754 (10)): la guardia è quella delle altre azioni della delega.
    Route::post('/f24/{delega}/conferma-delega', [DelegaF24Controller::class, 'confermaDelega'])
        ->name('f24.conferma-delega');

    Route::post('/f24/{delega}/riporta-in-bozza', [DelegaF24Controller::class, 'riportaInBozza'])
        ->name('f24.riporta-in-bozza');

    Route::post('/f24/{delega}/storna', [DelegaF24Controller::class, 'storna'])
        ->name('f24.storna');

    Route::post('/f24/{delega}/annulla', [DelegaF24Controller::class, 'annulla'])
        ->name('f24.annulla');

    // Le ritenute di una bozza segnate versate fuori dal programma (1.12.0-beta.16): la guardia è quella delle altre azioni della delega.
    Route::post('/f24/{delega}/versata-fuori', [DelegaF24Controller::class, 'versataFuori'])
        ->name('f24.versata-fuori');

    // --- DETTAGLIO SCRITTURA CONTABILE (v1.9.1-beta.7) ---
    Route::get('/scritture/{scrittura}', [ScritturaContabileController::class, 'show'])
        ->name('scritture.show');
});