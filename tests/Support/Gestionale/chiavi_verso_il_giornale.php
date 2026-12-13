<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le chiavi esterne che cancellano o mettono a null righe di `scritture_contabili`, `righe_scritture` e `saldi`, con la guardia del genitore (1.13.0-beta.2,
 * tappa 2, B6; scettico del progetto, M6 e K84), e quelle della fotografia del preventivo, `fotografie_del_preventivo` (decisione 1122; scettico della
 * tappa 2, B2). Lo legge `tests/Feature/Gestionale/Beta2_113ChiaviVersoIlGiornaleTest.php`, che lo confronta con lo schema.
 *
 * `tabella.colonna` => [genitore, regola, la guardia: chi rifiuta l'eliminazione del genitore quando le righe stanno in un esercizio approvato o bloccato,
 * o «non serve: …» con la ragione]. Una chiave nuova fa fallire la prova finché non entra qui con la sua guardia. Le chiavi «restrict» non ci sono: il
 * database rifiuta da sé.
 */

return [
    'scritture_contabili.condominio_id' => ['condomini', 'CASCADE', 'non serve: il condominio se ne va tutto, con i suoi esercizi; lo trattengono le chiavi «restrict» di casse, pagamenti e deleghe F24 e il rendiconto conservato (`CondominioController::destroy`); il dimostrativo ha la sua strada'],
    'scritture_contabili.gestione_id' => ['gestioni', 'CASCADE', '`GestioneController::destroy`: rifiuta la gestione con scritture, rate generate o saldi'],
    'scritture_contabili.esercizio_id' => ['esercizi', 'CASCADE', '`EsercizioController::destroy`: il muro contabile rifiuta l\'esercizio con scritture, anche eliminate'],
    'scritture_contabili.scrittura_padre_id' => ['scritture_contabili', 'SET NULL', 'la scrittura si elimina dai modelli, sotto `GuardiaDegliEsercizi`, o dai punti di `punti_che_scrivono.php` con la loro guardia'],
    'scritture_contabili.created_by' => ['users', 'SET NULL', 'non serve: dice chi ha scritto, non che cosa; importi, esercizi e date non cambiano'],
    'scritture_contabili.registrata_by' => ['users', 'SET NULL', 'non serve: dice chi ha registrato, non che cosa'],
    'righe_scritture.scrittura_id' => ['scritture_contabili', 'CASCADE', 'la scrittura si elimina dai modelli, sotto `GuardiaDegliEsercizi`, o dai punti di `punti_che_scrivono.php` con la loro guardia'],
    'righe_scritture.conto_contabile_id' => ['conti_contabili', 'CASCADE', '`ContoContabile` si elimina solo per finta (`SoftDeletes`): la riga del conto resta; l\'eliminazione vera è solo nel condominio dimostrativo, che toglie tutto'],
    'righe_scritture.cassa_id' => ['casse', 'SET NULL', '`Cassa::motivoBloccoEliminazione()`: rifiuta la cassa con movimenti, e con l\'apertura in un esercizio approvato o bloccato'],
    'righe_scritture.voce_spesa_id' => ['conti', 'SET NULL', '`ContoController::destroy`: righe di fattura, movimenti, piani che la tengono, e `RigheNegliAnniChiusi` per le righe in un esercizio approvato o bloccato'],
    'righe_scritture.immobile_id' => ['immobili', 'SET NULL', '`ImmobileController::destroy`: l\'unità con passaggi registrati, e `RigheNegliAnniChiusi` per le righe e i saldi dell\'unità in un esercizio approvato o bloccato (decisione 1139)'],
    'righe_scritture.anagrafica_id' => ['anagrafiche', 'SET NULL', '`AnagraficaController::destroy`: la persona collegata a un condominio, o parte di un passaggio, non si elimina'],
    'righe_scritture.rata_id' => ['rate', 'SET NULL', 'le rate se ne vanno con il piano: `PianoRateController::destroy` rifiuta il piano di un esercizio terminato, approvato o bloccato e quello con emissioni o pagamenti; la rigenerazione con `RigeneraRateTenendoILegami` ha `controlla`'],
    'righe_scritture.voce_assegnata_da' => ['users', 'SET NULL', 'non serve: dice chi ha assegnato la voce, non quale'],
    'saldi.origine_dichiarata_da' => ['users', 'SET NULL', 'non serve: dice chi ha dichiarato l\'origine, non quale'],
    'saldi.piano_rate_id' => ['piani_rate', 'SET NULL', '`PianoRateController::destroy`: rifiuta il piano di un esercizio terminato, approvato o bloccato; altrimenti cambia solo il lucchetto del piano sul saldo'],
    'saldi.fornitore_id' => ['fornitori', 'SET NULL', '`FornitoreController::destroy`: fatture e regolazioni, e `RigheNegliAnniChiusi` per un debito iniziale in un esercizio approvato o bloccato'],
    'saldi.esercizio_id' => ['esercizi', 'CASCADE', '`EsercizioController::destroy`: i saldi dell\'esercizio lo trattengono (`datiCheTrattengonoLEsercizio`)'],
    'saldi.condominio_id' => ['condomini', 'CASCADE', 'non serve: il condominio se ne va tutto, con i suoi esercizi (vedi `scritture_contabili.condominio_id`)'],
    'saldi.anagrafica_id' => ['anagrafiche', 'CASCADE', '`AnagraficaController::destroy`: la persona collegata a un condominio, o con un saldo di un passaggio, non si elimina'],
    'saldi.immobile_id' => ['immobili', 'CASCADE', '`ImmobileController::destroy`: l\'unità con passaggi registrati, e `RigheNegliAnniChiusi` per le righe e i saldi dell\'unità in un esercizio approvato o bloccato (decisione 1139)'],
    'fotografie_del_preventivo.esercizio_id' => ['esercizi', 'CASCADE', '`EsercizioController::destroy`: la fotografia trattiene l\'esercizio, «il preventivo fermato all\'apertura dell\'esercizio successivo» (`datiCheTrattengonoLEsercizio`)'],
    'fotografie_del_preventivo.conto_id' => ['conti', 'CASCADE', '`ContoController::destroy`: `ImportoDellaVoce::rifiutoDellEliminazione` per un importo diverso da € 0,00 nel preventivo fermato di un esercizio approvato o bloccato (scettico della tappa 2, B2); nel terminato la voce si elimina come prima'],
    'fotografie_dei_millesimi.esercizio_id' => ['esercizi', 'CASCADE', 'non serve: la fotografia dei millesimi non trattiene l\'esercizio, se ne va con lui (Coda 956, `EsercizioController::destroy`)'],
    'fotografie_dei_valori.fotografia_id' => ['fotografie_dei_millesimi', 'CASCADE', 'non serve: i valori della tabella sono parte della testata, e se ne vanno con lei (`MillesimiDellEsercizio::togli`)'],
    'fotografie_dei_valori.immobile_id' => ['immobili', 'CASCADE', '`ImmobileController::destroy`: `MillesimiDellEsercizio::rifiutoDellEliminazioneDellUnita` per l\'unità con un millesimo nella fotografia di un esercizio non in corso (decisioni 1139 e 1281)'],
    'fotografie_delle_divisioni.fotografia_id' => ['fotografie_dei_millesimi', 'CASCADE', 'non serve: la divisione di una voce è parte della sua testata, e se ne va con lei'],
    'fotografie_delle_divisioni.tabella_id' => ['tabelle', 'CASCADE', '`TabellaController::destroy`: `MillesimiDellEsercizio::rifiutoDellEliminazioneDellaTabella` per la tabella che una voce ha nella fotografia di un esercizio non in corso'],
    'saldi.esercizio_origine_id' => ['esercizi', 'SET NULL', '`EsercizioController::destroy`: il muro contabile e i dati che lo trattengono, fra cui l\'origine dichiarata dei saldi di un altro esercizio (`datiCheTrattengonoLEsercizio`, decisione 1139)'],
];
