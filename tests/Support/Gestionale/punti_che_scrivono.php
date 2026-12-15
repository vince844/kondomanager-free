<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * L'elenco dei punti che scrivono `scritture_contabili`, `righe_scritture` e `saldi` (1.13.0-beta.2, tappa 1; progetto dell'apertura, sezione 2, parte 4).
 * Lo legge `tests/Feature/Gestionale/Beta2_113PuntiCheScrivonoTest.php`, che lo confronta con ciò che `LettoreDeiPuntiCheScrivono` trova in `app/`.
 *
 * File e metodo => [quante istruzioni scrivono passando dagli eventi dei modelli, quante senza, che cosa fanno quelle senza, e la guardia: `controlla`
 * se il metodo chiama `GuardiaDegliEsercizi::controlla…()` con gli esercizi che tocca, o «non serve: …» con la ragione (1.13.0-beta.2, tappa 2, A4)].
 *
 * - **Con gli eventi:** la guardia sui modelli (`SottoLaGuardiaDegliEsercizi`) le vede da sola; rifiuta un esercizio approvato o bloccato.
 * - **Senza gli eventi** (le operazioni in blocco, `DB::table`, i `…Quietly`): la guardia non le vede. Ognuna vuole la chiamata esplicita a
 *   `GuardiaDegliEsercizi::controlla()` con gli esercizi che tocca, o la ragione per cui non serve: è la tappa 2 (scettico del progetto, M5).
 *
 * Un punto nuovo fa fallire la prova finché non entra qui, con la sua riga se scrive senza gli eventi.
 */

return [
    'app/Actions/Cassa/RegistraAperturaCassaAction.php::execute' => [3, 0],
    'app/Actions/Cassa/RegistraContributoInCassaAction.php::execute' => [3, 0],
    'app/Actions/Condominio/CreaCondominioDimostrativoAction.php::rimuovi' => [0, 4, 'toglie il condominio di prova con tutto ciò che ha: righe, scritture e saldi di ogni esercizio', 'non serve: toglie tutto il condominio di prova, con i suoi esercizi; non resta un anno da proteggere'],
    'app/Actions/Gestionale/Movimenti/ConfermaVersamentoF24Action.php::scriviVersamento' => [3, 0],
    'app/Actions/Gestionale/Movimenti/RegistraAccontoAction.php::execute' => [3, 0],
    'app/Actions/Gestionale/Movimenti/RegistraGirocontoAction.php::execute' => [3, 0],
    'app/Actions/Gestionale/Movimenti/RegistraIncassoDaTerziAction.php::execute' => [3, 0],
    'app/Actions/Gestionale/Movimenti/RegistraRegolazioneImmediataAction.php::registra' => [3, 0],
    'app/Actions/Gestionale/Movimenti/SpostaAccontoAction.php::restaAcconto' => [6, 0],
    'app/Actions/Gestionale/Movimenti/SpostaAccontoAction.php::suLeRate' => [2, 0],
    'app/Actions/Gestionale/Movimenti/StoreIncassoRateAction.php::execute' => [10, 0],
    'app/Actions/Gestionale/Movimenti/StornaGirocontoAction.php::execute' => [2, 0],
    'app/Actions/Gestionale/Movimenti/StornaIncassoDaTerziAction.php::execute' => [4, 0],
    'app/Actions/Gestionale/Movimenti/StornaRegolazioneImmediataAction.php::execute' => [2, 0],
    'app/Actions/Gestionale/Movimenti/StornaVersamentoF24Action.php::esegui' => [3, 0],
    'app/Actions/Gestionale/Movimenti/StornoIncassoRateAction.php::execute' => [4, 0],
    'app/Actions/Gestionale/Movimenti/StornoIncassoRateAction.php::riportaFraICrediti' => [3, 0],
    'app/Actions/Gestionale/Movimenti/StornoIncassoRateAction.php::scriviLaQuotaRimastaFuori' => [4, 0],
    'app/Actions/Gestionale/Rimborsi/RimborsaAccontoAction.php::execute' => [3, 0],
    'app/Actions/Gestionale/Rimborsi/RimborsaCreditoAction.php::execute' => [3, 0],
    'app/Actions/PianoRate/RigeneraRateTenendoILegami.php::rigenera' => [0, 1, 'riaggancia le righe degli incassi alle rate rigenerate del piano (rata_id), anche quelle di un anno chiuso', 'controlla'],
    'app/Actions/Subentro/AnnullaConguaglioAction.php::execute' => [0, 1, 'cancella i saldi del conguaglio di un passaggio annullato', 'controlla'],
    'app/Actions/Subentro/AnnullaPassaggioAction.php::annullaUno' => [0, 2, 'cancella i saldi scritti dal passaggio e quelli legati, all\'annullamento', 'controlla'],
    'app/Actions/Subentro/RegistraSubentroAction.php::scriviArretrato' => [1, 0],
    'app/Actions/Subentro/RegistraSubentroAction.php::scriviCoppie' => [1, 0],
    'app/Actions/Subentro/RegistraSubentroAction.php::scriviGiorniDellAnnoChiuso' => [1, 0],
    'app/Actions/Subentro/RegistraSubentroAction.php::scriviSpeseDopoIlDecesso' => [1, 0],
    'app/Http/Controllers/Fornitori/FornitoreSituazioneDebitoriaController.php::destroy' => [1, 0],
    'app/Http/Controllers/Fornitori/FornitoreSituazioneDebitoriaController.php::store' => [1, 0],
    'app/Http/Controllers/Gestionale/Casse/CassaController.php::stornaLeAperture' => [3, 0],
    'app/Http/Controllers/Gestionale/Movimenti/FatturaPassivaController.php::destroy' => [1, 1, 'cancella le righe delle scritture della fattura eliminata (`$scrittura->righe()->delete()`); la scrittura poi passa dagli eventi', 'controlla'],
    'app/Http/Controllers/Gestionale/Movimenti/StornoFatturaController.php::__invoke' => [1, 1, 'svuota il cestino delle scritture del condominio per liberare il protocollo', 'non serve: dalla 1.13.0-beta.2 il cestino si svuota solo negli esercizi in corso e terminati (X04)'],
    'app/Http/Controllers/Gestionale/PianiRate/EmissioneRateController.php::destroy' => [0, 3, 'annulla un\'emissione: stacca le figlie, cancella righe e scritture dell\'emissione', 'controlla'],
    'app/Http/Controllers/Gestionale/PianiRate/PianoRateController.php::destroy' => [0, 1, 'rilascia i saldi assorbiti dal piano eliminato (is_applicato, piano_rate_id)', 'non serve: cambia solo il lucchetto del piano sui saldi (is_applicato, piano_rate_id), non importi, esercizi o date'],
    'app/Http/Controllers/Gestionale/Saldi/DichiaraOrigineSaldiController.php::__invoke' => [0, 1, '«Dichiara l\'origine»: riscrive l\'origine e l\'esercizio d\'origine dei saldi scelti', 'controlla'],
    'app/Http/Controllers/Gestionale/Saldi/SaldoInizialeController.php::destroy' => [1, 0],
    'app/Http/Controllers/Gestionale/Saldi/SaldoInizialeController.php::sblocca' => [1, 0],
    'app/Http/Controllers/Gestionale/Saldi/SaldoInizialeController.php::scriviLegata' => [1, 0],
    'app/Http/Controllers/Gestionale/Saldi/SaldoInizialeController.php::scriviManuale' => [1, 0],
    'app/Http/Controllers/Gestionale/Saldi/SaldoInizialeController.php::update' => [1, 0],
    'app/Services/Gestionale/Accessori/AccessoriDaIncassare.php::scriviIlVersamento' => [1, 0],
    'app/Services/Gestionale/Accessori/VersamentoDegliEredi.php::coppia' => [1, 0],
    'app/Services/Gestionale/Accessori/VersamentoDegliEredi.php::registraAgliEredi' => [3, 0],
    'app/Services/Gestionale/Accessori/VersamentoDegliEredi.php::registraDellErede' => [1, 0],
    'app/Services/Gestionale/Accessori/VersamentoDegliEredi.php::storna' => [0, 1, 'cancella i saldi del versamento degli eredi stornato', 'controlla'],
    'app/Services/Gestionale/Addebiti/AddebitiIndividuali.php::annulla' => [0, 3, 'annulla gli addebiti individuali: stacca le figlie, cancella righe e scritture', 'controlla'],
    'app/Services/Gestionale/CommissioniSenzaVoce.php::assegna' => [0, 2, 'assegna la voce alle righe delle commissioni senza voce, con la nota', 'controlla'],
    'app/Services/Gestionale/CommissioniSenzaVoce.php::riscrivi' => [0, 1, 'riscrive conto e voce delle righe di una commissione, con la nota', 'controlla'],
    'app/Services/Gestionale/Esercizi/ChiusuraDellEsercizio.php::rimetti' => [1, 0],
    'app/Services/Gestionale/Esercizi/ChiusuraDellEsercizio.php::scrivi' => [2, 0],
    'app/Services/Gestionale/Esercizi/ScrittureDiChiusura.php::righe' => [0, 1, 'scrive in blocco le righe di una scrittura di chiusura appena creata', 'non serve: la scrittura è nata un momento prima, nello stesso gesto, e la guardia sui modelli ha guardato il suo esercizio; le due sole chiamate sono `scrivi` e `storna`'],
    'app/Services/Gestionale/Esercizi/ScrittureDiChiusura.php::scrivi' => [1, 0],
    'app/Services/Gestionale/Esercizi/ScrittureDiChiusura.php::storna' => [1, 0],
    'app/Services/Gestionale/Esercizi/ScrittureDiChiusura.php::togliDalPiano' => [1, 1, 'cancella le righe dei conguagli passati a una rata rimasta in bozza, quando le rate del piano si cancellano; le testate passano dagli eventi', 'controlla'],
    'app/Services/Gestionale/Esercizi/RegistrazioniDelNuovoPeriodo.php::scrivi' => [0, 1, 'all\'apertura porta nel nuovo esercizio le registrazioni dell\'uscente datate nel suo periodo (esercizio_id), a catene intere', 'non serve: dentro il clic dell\'apertura, dall\'uscente che il clic trova in corso al nuovo appena aperto; nessun anno approvato o bloccato'],
    'app/Services/Gestionale/FatturaPassivaService.php::aggiornaFattura' => [6, 2, 'cancella le righe della scrittura della fattura modificata e rovescia dare e avere di quelle nuove di una nota di credito', 'controlla'],
    'app/Services/Gestionale/FatturaPassivaService.php::registraFattura' => [10, 1, 'rovescia dare e avere delle righe appena scritte di una nota di credito (la scrittura è nata nello stesso metodo)', 'non serve: rovescia le righe della scrittura nata nello stesso metodo, che è passata dagli eventi'],
    'app/Services/Gestionale/FattureToccateDallaModifica.php::correggi' => [0, 1, 'corregge la gestione delle scritture di competenza delle fatture toccate (anche dal comando `--correggi`)', 'controlla'],
    'app/Services/Gestionale/Incassi/OrdineDelleDate.php::riscrivi' => [1, 0],
    'app/Services/Gestionale/PagamentoFornitoreService.php::aggiornaPagamento' => [4, 1, 'cancella le righe della scrittura del pagamento modificato, che poi le riscrive', 'controlla'],
    'app/Services/Gestionale/PagamentoFornitoreService.php::registraPagamento' => [5, 0],
    'app/Services/Gestionale/PagamentoFornitoreService.php::stornaPagamento' => [2, 0],
    'app/Services/Gestionale/RiallineaCreditiService.php::riallinea' => [9, 0],
    'app/Services/Gestionale/RiallineaFondiService.php::riallinea' => [3, 0],
    'app/Services/Gestionale/RipianamentoDelDeficit.php::scrivi' => [3, 0],
    'app/Services/Gestionale/RipianamentoDelDeficit.php::togli' => [2, 0],
    'app/Services/Gestionale/SaldoEsercizioService.php::rilasciaLucchetti' => [0, 1, 'apre i lucchetti dei saldi assorbiti da un piano', 'non serve: cambia solo il lucchetto del piano sui saldi (is_applicato, piano_rate_id), non importi, esercizi o date'],
    'app/Services/Gestionale/SaldoEsercizioService.php::sincronizzaLucchetti' => [0, 2, 'chiude e apre i lucchetti dei saldi assorbiti da un piano (is_applicato, piano_rate_id)', 'non serve: cambia solo il lucchetto del piano sui saldi (is_applicato, piano_rate_id), non importi, esercizi o date'],
    'app/Services/Gestionale/ScaloDegliAcconti.php::scala' => [1, 0],
    'app/Services/Gestionale/ScaloDegliAcconti.php::scriviLaQuota' => [1, 0],
    'app/Services/Gestionale/ScaloDegliAcconti.php::toglieDallaRata' => [1, 1, 'cancella le righe degli scali di acconto di una rata, all\'annullamento della sua emissione', 'controlla'],
    'app/Services/Gestionale/ScaloDegliAcconti.php::toglieDellaPersona' => [0, 3, 'toglie o riduce lo scalo di acconto di una persona (righe e pivot della quota), allo storno dell\'incasso dell\'acconto già scalato', 'controlla'],
    'app/Services/Gestionale/ScritturaDiEmissione.php::scrivi' => [5, 0],
    'app/Services/Import/Livelli/LivelloSaldi.php::commit' => [1, 0],
    'app/Services/Subentro/AccessoriAgliEredi.php::annulla' => [0, 2, 'all\'annullamento di un passaggio cancella righe e scrittura degli accessori passati agli eredi', 'controlla'],
    'app/Services/Subentro/AccessoriAgliEredi.php::scrivi' => [3, 0],
];
