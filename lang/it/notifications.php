<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

return [
    // Notifica per nuovi utenti registrati (RegisteredUserNotification)
    'new_user_registered' => [
        'subject'   => 'Nuovo utente registrato',
        'greeting'  => 'Salve :name',
        'line_1'    => 'Un nuovo utente si è registrato sul portale. Dopo che avrà confermato il suo indirizzo email potrà accedere all\'area privata.',
        'line_2'    => 'Assicurati di associare l\'anagrafica a uno o più condomini se vuoi permettere all\'utente di visualizzare i dati di questi.',
        'action'    => 'Accedi al portale',
    ],
    
    // Reset password (CustomResetPasswordNotification)
    'reset_password' => [
        'subject'   => 'Notifica di ripristino password',
        'greeting'  => 'Salve!',
        'line_1'    => 'Stai ricevendo questa email perché abbiamo ricevuto una richiesta di ripristino della password per il tuo account.',
        'action'    => 'Ripristina password',
        'line_2'    => 'Questo link di ripristino scadrà in :count minuti.',
        'line_3'    => 'Se non hai richiesto il ripristino della password, per favore ignora questa email.',
    ],
    
    // Verifica email (CustomVerifyEmailNotification)
    'verify_email' => [
        'subject'   => 'Verifica indirizzo email',
        'greeting'  => 'Salve',
        'line_1'    => 'Per favore clicca sul seguente pulsante per verificare il tuo indirizzo email.',
        'action'    => 'Verifica indirizzo email',
        'line_2'    => 'Se non hai creato un account, per favore ignora questa email.',
    ],
    
    // Invito utente (InviteUserNotification)
    'invite_user' => [
        'subject'   => 'Benvenuto su :appName',
        'line_1'    => 'L\'amministratore di condominio ti ha invitato a registrare il tuo account online.',
        'action'    => 'Registrati adesso',
        'line_2'    => 'Questo invito scadrà tra tre giorni.',
        'expired'   => 'L\'invito è scaduto. Chiedi all\'amministratore di mandartene uno nuovo.',
        'already_used' => 'Questo invito è già stato usato. Accedi con il tuo account.',
        'account_exists' => 'Esiste già un account con questa email: accedi, oppure recupera la password se non la ricordi.',
    ],
    
    // Nuovo utente creato dall'amministratore (NewUserEmailNotification)
    'new_user_created' => [
        'subject'   => 'Benvenuto su :appName',
        'greeting'  => 'Salve :name,',
        'line_1'    => 'L\'amministratore di condominio ha creato il tuo profilo. Clicca sul seguente link per impostare la tua password.',
        'action'    => 'Imposta password',
        'line_2'    => 'Questo link scadrà tra tre giorni.',
        'password_already_set' => 'La password è già stata impostata. Effettua il login con le tue credenziali.',
        'password_set' => 'La password è impostata: ora puoi accedere.',
        'link_expired' => 'Il link di invito è scaduto o non è più valido. Contatta l\'amministratore per ricevere un nuovo invito.',
    ],

    // Approvazione comunicazione (ApproveComunicazioneNotification)
    'approve_communication' => [
        'subject'   => 'Nuova comunicazione da approvare',
        'greeting'  => 'Salve :name',
        'line_1'    => 'L\'utente :user ha creato una nuova comunicazione nella bacheca del condominio.',
        'line_2'    => 'La comunicazione è in attesa di approvazione perché l\'utente che l\'ha inviata non ha permessi sufficienti per pubblicarla.',
        'object'    => 'Oggetto',
        'priority'  => 'Priorità',
        'action'    => 'Visualizza comunicazione',
    ],

    // Comunicazione approvata (ApprovedComunicazioneNotification)
    'approved_communication' => [
        'subject'   => 'Comunicazione approvata',
        'greeting'  => 'Salve :name',
        'line_1'    => 'L\'utente :user ha approvato la comunicazione nella bacheca del condominio.',
        'object'    => 'Oggetto',
        'priority'  => 'Priorità',
        'action'    => 'Visualizza comunicazione',
    ],

    'scheduled_communication_published' => [
        'subject'   => 'Comunicazione pubblicata: :title',
        'line_1'    => 'La comunicazione ":title", programmata per il :date alle :time, è stata pubblicata.',
        'line_late' => 'È uscita in ritardo, il :date alle :time: all\'ora scelta il pianificatore non era attivo.',
        'action'    => 'Visualizza comunicazione',
    ],

    // Nuova comunicazione pubblicata (NewComunicazioneNotification)
    'new_communication' => [
        'subject'   => 'Nuova comunicazione in bacheca',
        'greeting'  => 'Salve :name',
        'line_1'    => 'L\'utente :user ha creato una nuova comunicazione nella bacheca del condominio.',
        'object'    => 'Oggetto',
        'priority'  => 'Priorità',
        'action'    => 'Visualizza comunicazione',
    ],

    // La comunicazione nuova che chiede la conferma di lettura (1.13.0-beta.5, tappa 12): parte al posto di `new_communication`.
    'communication_to_confirm' => [
        'subject'   => 'Comunicazione da confermare',
        'greeting'  => 'Salve :name',
        'line_1'    => 'L\'utente :user ha pubblicato una comunicazione nella bacheca del condominio e chiede di confermare di averla letta.',
        // Chiesta dopo la pubblicazione (Coda 1251).
        'line_1_gia_in_bacheca' => 'L\'utente :user chiede di confermare di aver letto una comunicazione che è già nella bacheca del condominio.',
        'object'    => 'Oggetto',
        'priority'  => 'Priorità',
        'line_2'    => 'Apri la comunicazione e premi «Ho letto».',
        'action'    => 'Apri la comunicazione',
    ],

    // L'esito del bonifico segnalato dal portale (1.13.0-beta.5, tappa 12): lo studio l'ha registrato, o non l'ha trovato.
    'transfer_reviewed' => [
        'subject_registrato' => 'Il tuo bonifico è stato registrato',
        'subject_rifiutato'  => 'Il bonifico che hai segnalato non risulta',
        'greeting'           => 'Salve :name',
        'line_registrato'    => 'Lo studio ha registrato il bonifico che hai segnalato per «:rata».',
        'line_rifiutato'     => 'Lo studio non ha trovato il bonifico che hai segnalato per «:rata».',
        'motivo'             => 'Motivo',
        'line_di_nuovo'      => 'Quando hai fatto il bonifico, puoi segnalarlo di nuovo dall\'agenda del portale.',
        // La richiesta «Usa il credito» (rilievo V1 della tappa 5): non è un bonifico.
        'subject_registrato_credito' => 'Lo studio ha usato il tuo credito',
        'subject_rifiutato_credito'  => 'Lo studio non ha usato il tuo credito',
        'line_registrato_credito'    => 'Lo studio ha usato il tuo credito per «:rata».',
        'line_rifiutato_credito'     => 'Lo studio non ha usato il tuo credito per «:rata».',
        'line_di_nuovo_credito'      => 'Puoi chiederlo di nuovo da «La mia posizione» del portale.',
        'action'             => 'Apri l\'agenda',
    ],

    // Documento approvato (ApprovedDocumentoNotification)
    'approved_document' => [
        'subject'     => 'Nuovo documento approvato',
        'greeting'    => 'Salve :name',
        'line_1'      => "L'utente :user ha approvato il documento in archivio del condominio.",
        'title'       => 'Titolo',
        'description' => 'Descrizione',
        'action'      => 'Visualizza documenti',
    ],

    // Approvazione documento (ApproveDocumentoNotification)
    'approve_document' => [
        'subject'     => 'Nuovo documento archivio da approvare',
        'greeting'    => 'Salve :name',
        'line_1'      => "L'utente :user ha creato un nuovo documento in archivio del condominio.",
        // Il documento tornato da approvare per un file nuovo cambiato dal portale (19/12/2026).
        'subject_file' => 'Documento archivio da approvare di nuovo: il file è cambiato',
        'line_1_file' => "L'utente :user ha cambiato il file di un documento in archivio che era già approvato: è tornato da approvare.",
        'line_2'      => "Il documento è in attesa di essere approvato perché l'utente che l'ha inviato non ha permessi sufficienti per pubblicarlo.",
        'title'       => 'Titolo',
        'description' => 'Descrizione',
        'action'      => 'Visualizza documenti',
    ],

    // Nuovo documento pubblicato (NewDocumentoNotification)
    'new_document' => [
        'subject'     => 'Nuovo documento in archivio',
        'greeting'    => 'Salve :name',
        'line_1'      => "L'utente :user ha pubblicato un nuovo documento nell'archivio del condominio.",
        'title'       => 'Titolo',
        'description' => 'Descrizione',
        'action'      => 'Visualizza documenti',
    ],

    // Segnalazione approvata (ApprovedSegnalazioneNotification)
    'approved_ticket' => [
        'subject'     => 'Nuova segnalazione guasto approvata',
        'greeting'    => 'Salve :name',
        'line_1'      => 'L\'utente :user ha approvato la segnalazione guasto.',
        'object'      => 'Oggetto',
        'priority'    => 'Priorità',
        'action'      => 'Visualizza segnalazione',
    ],

    // Segnalazione privata resa pubblica (SegnalazioneResaPubblicaNotification)
    'ticket_made_public' => [
        'subject'  => 'La tua segnalazione ora è pubblica',
        'subject_pending' => 'La tua segnalazione non è più privata',
        'greeting' => 'Salve :name',
        'line_1'   => ':user ha reso pubblica la tua segnalazione.',
        'line_1_pending' => ':user ha deciso che la tua segnalazione non è più privata.',
        'object'   => 'Oggetto',
        'line_2'   => 'Ora la vedono tutti i condòmini di :condominio, con il tuo nome.',
        'line_2_pending' => 'La vedranno tutti i condòmini di :condominio, con il tuo nome, quando sarà pubblicata e approvata.',
        'action'   => 'Visualizza segnalazione',
    ],

    // Il motivo per cui una mail all'autore parte senza il pulsante verso la scheda (PulsanteSoloSeLaApre)
    'author_cannot_open' => [
        'outside_building' => 'Non la vedi più nel portale: non risulti fra i condòmini di :condominio.',
        'no_permission'    => 'Non la vedi nel portale: il tuo account non ha il permesso di aprirla.',
        'not_published'    => 'Non la vedi nel portale: in questo momento non è pubblicata e approvata.',
        'not_addressed'    => 'Non la vedi più nel portale: non è più indirizzata a te.',
        'no_anagrafica'    => 'Non la vedi nel portale: il tuo account non è collegato a un\'anagrafica. Per usare il portale accedi e compila i tuoi dati.',
    ],

    // Approvazione ticket (ApproveSegnalazioneNotification)
    'approve_ticket' => [
        'subject'     => 'Nuova segnalazione da approvare',
        'greeting'    => 'Salve :name',
        'line_1'      => "L'utente :user ha creato una nuova segnalazione guasto per il condominio.",
        'line_2'      => "La segnalazione guasto è in attesa di approvazione perché l'utente che l'ha inviato non ha permessi sufficienti per pubblicarlo.",
        'object'      => 'Oggetto',
        'where'       => 'Dove',
        'priority'    => 'Priorità',
        'status'      => 'Stato',
        'action'      => 'Visualizza segnalazione',
    ],

    // Nuovo ticket (NewSegnalazioneNotification)
    'new_ticket' => [
        'subject'     => 'Nuova segnalazione guasto',
        'greeting'    => 'Salve :name',
        'line_1'      => "L'utente :user ha creato una nuova segnalazione guasto.",
        'object'      => 'Oggetto',
        'where'       => 'Dove',
        'priority'    => 'Priorità',
        'status'      => 'Stato',
        'action'      => 'Visualizza segnalazione',
    ],

    // Nuovo commento
    'new_ticket_comment' => [
        'subject'  => 'Nuovo commento su: :entity',
        'greeting' => 'Salve :name',
        'line_1'   => ':user ha lasciato un nuovo commento:',
        'action'   => 'Visualizza la segnalazione',
        'line_2'   => 'Ricevi questa email perché sei coinvolto in questa segnalazione.',
    ],

    // Commento approvato
    'approved_ticket_comment' => [
        'subject' => 'Il tuo commento è stato approvato',
        'line_1'  => 'Il tuo commento sulla :entity è stato approvato e pubblicato.',
        'action'  => 'Visualizza segnalazione',
    ],

    // Commento in attesa di approvazione
    'pending_ticket_comment' => [
        'subject' => 'Nuovo commento da moderare su «:title»',
        'line_1'  => ':user ha scritto un commento in ":title" che richiede approvazione.',
        'line_2'  => 'Accedi per approvare o rifiutare il commento.',
        'action'  => 'Visualizza Segnalazione',
    ],

    // Commento modificato in attesa di approvazione
    'edited_pending_ticket_comment' => [
        'subject' => 'Commento modificato in attesa di approvazione',
        'line_1'  => ':user ha modificato un commento per la segnalazione ":title":',
        'line_2'  => 'Accedi per approvare o rifiutare il commento.',
        'action'  => 'Visualizza segnalazione',
    ],

    // Commento eliminato
    // La parola con cui i due avvisi del commento nascosto o eliminato chiamano l'elemento (con l'articolo, dove la lingua lo chiede).
    'comment_entity' => [
        'ticket'        => 'segnalazione',
        'communication' => 'comunicazione',
    ],

    'hidden_ticket_comment' => [
        'subject' => 'Un tuo commento è stato nascosto',
        'subject_pending' => 'Un tuo commento non è stato pubblicato',
        'line_1'  => 'Il tuo commento del :data sulla :entity è stato nascosto dall\'amministratore del condominio: gli altri non lo vedono più.',
        'line_1_pending' => 'Il tuo commento del :data sulla :entity non è stato approvato dall\'amministratore del condominio e non è stato pubblicato.',
        'action'  => 'Visualizza segnalazione',
    ],

    'deleted_ticket_comment' => [
        'subject'        => 'Un tuo commento è stato eliminato',
        'subject_pending' => 'Un tuo commento non è stato pubblicato',
        'line_1'         => 'Il tuo commento del :data sulla :entity è stato eliminato dall\'amministratore del condominio.',
        'line_1_pending' => 'Il tuo commento del :data sulla :entity non è stato approvato ed è stato eliminato dall\'amministratore del condominio.',
        'started'        => 'Il commento cominciava così: «:inizio»',
        'action'         => 'Visualizza segnalazione',
    ],

    // Commenti alle comunicazioni
    'new_communication_comment' => [
        'subject'  => 'Nuovo commento su: :entity',
        'greeting' => 'Salve :name',
        'line_1'   => ':user ha lasciato un nuovo commento:',
        'action'   => 'Visualizza la comunicazione',
        'line_2'   => 'Ricevi questa email perché sei coinvolto in questa comunicazione.',
    ],

    'approved_communication_comment' => [
        'subject' => 'Il tuo commento è stato approvato',
        'line_1'  => 'Il tuo commento sulla :entity è stato approvato e pubblicato.',
        'action'  => 'Visualizza comunicazione',
    ],

    'pending_communication_comment' => [
        'subject' => 'Nuovo commento da moderare su «:title»',
        'line_1'  => ':user ha scritto un commento in ":title" che richiede approvazione.',
        'line_2'  => 'Accedi per approvare o rifiutare il commento.',
        'action'  => 'Visualizza comunicazione',
    ],

    'edited_pending_communication_comment' => [
        'subject' => 'Commento modificato in attesa di approvazione',
        'line_1'  => ':user ha modificato un commento per la comunicazione ":title":',
        'line_2'  => 'Accedi per approvare o rifiutare il commento.',
        'action'  => 'Visualizza comunicazione',
    ],

    'hidden_communication_comment' => [
        'subject' => 'Un tuo commento è stato nascosto',
        'subject_pending' => 'Un tuo commento non è stato pubblicato',
        'line_1'  => 'Il tuo commento del :data sulla :entity è stato nascosto dall\'amministratore del condominio: gli altri non lo vedono più.',
        'line_1_pending' => 'Il tuo commento del :data sulla :entity non è stato approvato dall\'amministratore del condominio e non è stato pubblicato.',
        'action'  => 'Visualizza comunicazione',
    ],

    'deleted_communication_comment' => [
        'subject'        => 'Un tuo commento è stato eliminato',
        'subject_pending' => 'Un tuo commento non è stato pubblicato',
        'line_1'         => 'Il tuo commento del :data sulla :entity è stato eliminato dall\'amministratore del condominio.',
        'line_1_pending' => 'Il tuo commento del :data sulla :entity non è stato approvato ed è stato eliminato dall\'amministratore del condominio.',
        'started'        => 'Il commento cominciava così: «:inizio»',
        'action'         => 'Visualizza comunicazione',
    ],

    // Stringhe comuni a tutte le notifiche
    'common' => [
        'regards'               => 'Cordiali saluti',
        'trouble_with_button'   => 'Se hai problemi a cliccare il pulsante ":actionText", copia e incolla l\'URL seguente nel tuo browser:',
        'no_reply'              => 'Si prega di non rispondere a questa email.',
        'auto_generated'        => 'Questa è un\'email generata automaticamente.',
    ],

    // ─── Avvisi di MODIFICA (beta.64) ──────────────────────────────────────────
    // Partono solo se l'amministratore spunta «avvisa i destinatari» in modifica: correggere un
    // refuso non deve mandare una mail a tutto il condominio. Chi viene AGGIUNTO in modifica
    // riceve invece l'avviso di creazione qui sopra, perché per lui l'oggetto è nuovo davvero.
    'updated_communication' => [
        'subject'   => 'Comunicazione aggiornata in bacheca',
        'greeting'  => 'Salve :name',
        'line_1'    => 'La comunicazione è stata aggiornata da :user.',
        'object'    => 'Oggetto',
        'priority'  => 'Priorità',
        'action'    => 'Visualizza comunicazione',
    ],

    'updated_ticket' => [
        'subject'   => 'Segnalazione guasto aggiornata',
        'greeting'  => 'Salve :name',
        'line_1'    => 'La segnalazione è stata aggiornata da :user.',
        'object'    => 'Oggetto',
        'status'    => 'Stato',
        'action'    => 'Visualizza segnalazione',
    ],

    'updated_document' => [
        'subject'     => 'Documento aggiornato in archivio',
        'greeting'    => 'Salve :name',
        'line_1'      => "Il documento è stato aggiornato da :user nell'archivio del condominio.",
        'title'       => 'Titolo',
        'description' => 'Descrizione',
        'action'      => 'Visualizza documenti',
    ],

    // ─── Avvisi di sicurezza al titolare dell'account (Coda 267) ───────────────
    // Partono sempre: le preferenze di notifica scelgono i destinatari degli avvisi del portale, e
    // questi non passano di lì. Nel testo data e ora, mai l'indirizzo IP. L'avviso dell'email cambiata
    // va al vecchio indirizzo, con il nuovo mascherato.
    'security_alert' => [
        'greeting' => 'Salve :name,',
        'autore'   => 'La modifica è stata fatta da :autore.',
        'sempre'   => 'Questo avviso parte a ogni modifica della sicurezza del tuo account e non si può disattivare.',
        'password_cambiata' => [
            'subject'   => 'La password del tuo account è stata cambiata',
            'line_1'    => 'Il :data alle :ora la password del tuo account su :appName è stata cambiata.',
            'consiglio' => "Se la modifica non l'hai fatta tu, reimposta subito la password con «Password dimenticata?» nella pagina di accesso e avvisa l'amministratore.",
        ],
        'password_reimpostata' => [
            'subject'   => 'La password del tuo account è stata reimpostata',
            'line_1'    => 'Il :data alle :ora la password del tuo account su :appName è stata reimpostata con il link «Password dimenticata?».',
            'consiglio' => "Se la modifica non l'hai fatta tu, reimposta subito la password con «Password dimenticata?» nella pagina di accesso e avvisa l'amministratore.",
        ],
        'email_cambiata' => [
            'subject'   => "L'indirizzo email del tuo account è stato cambiato",
            'line_1'    => "Il :data alle :ora l'indirizzo email del tuo account su :appName è stato cambiato in :email. Da adesso per accedere si usa il nuovo indirizzo, e i link per reimpostare la password arrivano lì.",
            'consiglio' => "Se la modifica non l'hai chiesta tu, contatta subito l'amministratore.",
        ],
        'due_fattori_attivata' => [
            'subject'   => 'Autenticazione a due fattori attivata',
            'line_1'    => "Il :data alle :ora è stata attivata l'autenticazione a due fattori del tuo account su :appName.",
            'consiglio' => "Se la modifica non l'hai fatta tu, cambia subito la password e avvisa l'amministratore.",
        ],
        'due_fattori_disattivata' => [
            'subject'   => 'Autenticazione a due fattori disattivata',
            'line_1'    => "Il :data alle :ora è stata disattivata l'autenticazione a due fattori del tuo account su :appName: per accedere adesso basta la password.",
            'consiglio' => "Se la modifica non l'hai fatta tu, cambia subito la password, riattiva l'autenticazione a due fattori e avvisa l'amministratore.",
        ],
        'codici_rigenerati' => [
            'subject'   => 'Nuovi codici di recupero',
            'line_1'    => "Il :data alle :ora sono stati generati nuovi codici di recupero per l'autenticazione a due fattori del tuo account su :appName: quelli di prima non valgono più.",
            'consiglio' => "Se la modifica non l'hai fatta tu, cambia subito la password e avvisa l'amministratore.",
        ],
        'accesso_da_dispositivo_nuovo' => [
            'subject'   => "Nuovo accesso al tuo account",
            'line_1'    => "Il :data alle :ora qualcuno è entrato nel tuo account su :appName da un dispositivo che non conoscevamo: :dispositivo.",
            'consiglio' => "Se l'accesso l'hai fatto tu, non devi fare niente. Altrimenti cambia subito la password e avvisa l'amministratore.",
            'cookie'    => "Se usi la navigazione privata, o se il browser cancella i cookie, questo avviso arriva a ogni accesso.",
        ],
        'indirizzo' => "L'indirizzo di rete era :indirizzo.",
        'dispositivo' => ":browser su :sistema",
        'dispositivo_sconosciuto' => "un browser che non riconosciamo",
    ],

    // Assegnazione segnalazioni (decisione 294)
    'errore_avvisato' => [
        'subject' => 'Errore :codice: ti ha avvisato :nome',
        'line_1' => ':nome (:ruolo) ti ha avvisato di un errore il :quando.',
        'line_codice' => 'Il codice dell\'errore: :codice.',
        'line_pagina' => 'La pagina: :pagina.',
        'action' => 'Apri l\'errore',
        'line_dettaglio' => 'Il dettaglio, la nota e il rapporto sono nella scheda «Errori» delle impostazioni: in questa email non ci sono.',
    ],
    'assigned_ticket' => [
        'subject' => 'Segnalazione assegnata a te: :title',
        'line_1' => ':user ti ha assegnato la segnalazione ":title" (:building).',
        'action' => 'Visualizza segnalazione',
    ],
    'unassigned_ticket' => [
        'subject' => 'Segnalazione non più assegnata a te: :title',
        'line_1' => ':user ha assegnato a :name la segnalazione ":title", che seguivi tu.',
        'line_1_nobody' => ':user ha tolto l\'assegnazione della segnalazione ":title", che seguivi tu.',
        'line_1_self' => ':user ha preso per sé la segnalazione ":title", che seguivi tu.',
        'action' => 'Visualizza segnalazione',
    ],
    // La delega data dal portale (1.13.0-beta.5, tappa 15, decisione 1541): l'email al delegato e allo studio, con la delega allegata.
    'delega_portale' => [
        'delegato' => [
            'subject' => ':delegante ti ha dato la delega per l\'assemblea',
            'greeting' => 'Gentile :nome,',
            'line_data' => ':delegante ti ha dato la delega per :assemblea, :punti.',
            'line_allegata' => 'La delega è allegata: portala con te in sala, stampata o sul telefono.',
            'line_cambia' => 'Se la delega cambia o viene revocata, ti scriviamo di nuovo.',
            'subject_revocata' => 'La delega di :delegante non vale più',
            'line_revocata' => 'La delega che :delegante ti aveva dato per :assemblea non vale più: in sala non la rappresenti.',
            'action' => 'Apri l\'assemblea',
        ],
        'studio' => [
            'subject' => 'Delega dal portale: :delegante a :delegato',
            'line_data' => ':delegante ha dato dal portale la delega a :delegato per :assemblea, :punti, :firma.',
            'firma_accesso' => 'firmata con l\'accesso',
            'firma_mano' => 'firmata a mano (il file è allegato)',
            'line_valida' => 'È fra le deleghe ricevute dell\'assemblea, con il conto del quinto.',
            'line_da_decidere' => 'Supera il quinto: la decide il presidente all\'apertura della sala.',
            'line_rifiutata' => 'Non è stata accettata: :motivo',
            'line_email_si' => 'L\'email con la delega è partita anche a :delegato.',
            'line_email_no' => ':delegato non ha ricevuto l\'email: lo avvisa chi delega.',
            // Il delegato con l'account che ha spento «Aggiornamento delega» (decisione 1554 (2)).
            'line_email_portale' => ':delegato ha scelto di non ricevere le email delle deleghe: la trova nel portale, in «Rappresenti anche».',
            // La delega oltre il quinto da decidere dal presidente non parte al delegato (tappa 16, dopo la decisione 1554).
            'line_email_da_decidere' => 'A :delegato l\'email con la delega non è partita, perché la delega aspetta la decisione del presidente.',
            'subject_revocata' => 'Delega revocata dal portale: :delegante',
            'line_revocata' => ':delegante ha revocato dal portale la delega a :delegato per :assemblea.',
            'action' => 'Apri l\'assemblea',
        ],
        'tutti_i_punti' => 'per tutti i punti',
        'il_punto' => 'per il punto :punti',
        'i_punti' => 'per i punti :punti',
        'assemblea' => 'l\'assemblea :tipo del :condominio del :giorno',
        // Il :tipo di «assemblea» nella lingua dell'email (tappa 16, dopo la decisione 1554).
        'tipi' => [
            'ordinaria' => 'ordinaria',
            'straordinaria' => 'straordinaria',
        ],
    ],
    // Le due email del portale sulle assemblee (1.13.0-beta.5, tappa 16, decisione 1554 (3)): «Nuova assemblea nel portale» quando lo studio mostra
    // l'assemblea ai convocati, «Verbale pubblicato» quando pubblica nel portale la copia registrata; la prima volta sola.
    'assemblee_portale' => [
        'nuova' => [
            'subject' => 'Nuova assemblea nel portale: :condominio, :giorno',
            'greeting' => 'Salve :name',
            'line_1' => 'Lo studio ha messo nel portale dei condòmini l\'assemblea :tipo del :condominio del :giorno.',
            'line_pagina' => 'Nella pagina dell\'assemblea trovi le date, il luogo e i punti all\'ordine del giorno per cui sei convocato.',
            'line_delega' => 'Se non puoi esserci, da lì puoi dare la delega.',
            'line_convocazione' => 'Questa email è un avviso: la convocazione vale solo se arriva per PEC, raccomandata, fax o a mano.',
            'action' => 'Apri l\'assemblea',
        ],
        'verbale' => [
            'subject' => 'Verbale pubblicato: :condominio, assemblea del :giorno',
            'greeting' => 'Salve :name',
            'line_1' => 'Lo studio ha pubblicato nel portale dei condòmini il verbale dell\'assemblea :tipo del :condominio del :giorno.',
            'line_pagina' => 'Nella pagina dell\'assemblea trovi la copia registrata, l\'esito di ogni punto e come hai partecipato.',
            'action' => 'Apri l\'assemblea',
        ],
        'tipi' => [
            'ordinaria' => 'ordinaria',
            'straordinaria' => 'straordinaria',
        ],
    ],
];
