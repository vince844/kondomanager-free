<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

return [
    /* ------------------------------------------------------------------
     | Backend notifications
     | ------------------------------------------------------------------ */
    'success_create_ticket'               => "La nuova segnalazione guasto è stata creata con successo.",
    'success_create_ticket_in_moderation' => "La nuova segnalazione guasto è stata creata con successo, ma richiede l'approvazione di un amministratore.",
    'error_create_ticket'                 => "Si è verificato un errore durante la creazione della segnalazione guasto.",
    'success_update_ticket'               => "La segnalazione guasto è stata aggiornata con successo.",
    'error_update_ticket'                 => "Si è verificato un errore durante l'aggiornamento della segnalazione guasto.",
    'success_delete_ticket'               => "La segnalazione guasto è stata eliminata con successo.",
    'error_delete_ticket'                 => "Si è verificato un errore durante l'eliminazione della segnalazione guasto.",
    'success_approve_ticket'              => "La segnalazione guasto è stata approvata con successo.",
    'error_approve_ticket'                => "Si è verificato un errore durante l'approvazione della segnalazione guasto.",
    'success_unapprove_ticket'            => "La segnalazione guasto è stata messa in moderazione con successo.",
    'error_unapprove_ticket'              => "Si è verificato un errore durante il tentativo di mettere la segnalazione guasto in moderazione.",
    'error_notify_approved_ticket'        => "La segnalazione guasto è stata approvata, ma si è verificato un errore nell'invio della notifica.",
    'error_notify_updated_ticket' => "La segnalazione è stata aggiornata, ma si è verificato un errore nell'invio della notifica.",
    'success_lock_ticket'                 => "La segnalazione guasto è stata bloccata con successo.",
    'error_lock_ticket'                   => "Si è verificato un errore durante il tentativo di bloccare della segnalazione guasto.",
    'success_unlock_ticket'               => "La segnalazione guasto è stata sbloccata con successo.",
    'error_unlock_ticket'                 => "Si è verificato un errore durante il tentativo di sbloccare della segnalazione guasto.",

    /* ------------------------------------------------------------------
     | Front-end strings (headings, titles, descriptions)
     | ------------------------------------------------------------------ */
    'header' => [
        'list_tickets_head'          => "Segnalazioni",
        'list_tickets_title'         => "Segnalazioni",
        'list_tickets_description'   => "Di seguito la tabella con l'elenco di tutte le segnalazioni guasto registrate",
        'new_ticket_head'            => "Nuova segnalazione",
        'new_ticket_title'           => "Nuova segnalazione",
        'new_ticket_description'     => "Compila il seguente modulo per la creazione di una nuova segnalazione guasto",
        'view_ticket_head'           => "Segnalazione",
        'view_ticket_title'          => "Segnalazione",
        'view_ticket_description'    => "Di seguito i dettagli e lo stato della segnalazione guasto",
        'edit_ticket_head'           => "Modifica segnalazione",
        'edit_ticket_title'          => "Modifica segnalazione",
        'edit_ticket_description'    => "Compila il seguente modulo per modificare segnalazione guasto",
        'widget_tickets_title'       => "Ultime segnalazioni guasto",
        'widget_tickets_description' => "Elenco delle ultime segnalazioni guasto inviate",
    ],

    /* ------------------------------------------------------------------
     | «Dove» (1.13.0-beta.6, Coda 1179): la parte del palazzo, come la legge lo studio. Le chiavi sono quelle del portale
     | (`SegnalazioniDelPortale::DOVE`), le parole le stesse tranne «Casa mia», che allo studio si dice «Appartamento».
     | ------------------------------------------------------------------ */
    'dove' => [
        'ingresso'       => 'Ingresso',
        'scale'          => 'Scale',
        'ascensore'      => 'Ascensore',
        'cortile'        => 'Cortile',
        'tetto_facciata' => 'Tetto e facciata',
        'box_cantine'    => 'Box e cantine',
        'casa_mia'       => 'Appartamento',
        'altro'          => 'Altro',
    ],

    /* ------------------------------------------------------------------
     | Form Sections (Cards)
     | ------------------------------------------------------------------ */
    'section' => [
        'content_title'    => "Dettagli segnalazione",
        'content_desc'     => "Inserisci le informazioni relative al problema da segnalare.",
        'location_title'   => "Destinatari",
        'location_desc'    => "Indica il condominio e le anagrafiche legate a questa segnalazione.",
        'settings_title'   => "Gestione operativa",
        'settings_desc'    => "Imposta lo stato di lavorazione, la priorità e la visibilità della segnalazione.",
    ],

    /* ------------------------------------------------------------------
     | View Details (Sidebar)
     | ------------------------------------------------------------------ */
    'details' => [
        'card_title'        => "Dettagli operativi",
        'priority_level'    => "Livello Priorità",
        'visibility_status' => "Stato Visibilità",
        'current_status'    => "Stato Lavorazione",
        'published'         => "Pubblicata",
        'draft'             => "Bozza / Nascosta",
        'interactions'      => "Interazioni",
        'comments_enabled'  => "Commenti abilitati",
        'comments_disabled' => "Commenti disabilitati",
        'admin_sender'      => "Amministratore",
        'locked'            => 'Bloccata',
        'unlocked'          => 'Aperta',
    ],

    /* ------------------------------------------------------------------
     | Dialogs
     | ------------------------------------------------------------------ */
    'dialogs' => [
        'delete_ticket_title'       => "Eliminare la segnalazione?",
        'delete_ticket_description' => "Questa azione non è reversibile. Eliminerà la segnalazione e tutti i dati ad essa associati.",
        'no_tickets'                => "Nessuna segnalazione guasto",
        'no_tickets_created'        => "Nessuna segnalazione guasto ancora creata",
        'no_view_permission'        => "Non hai permessi sufficienti per visualizzare le segnalazioni!",
        'no_tickets_found'          => "Nessuna segnalazione guasto trovata.",
        'change_search_criteria'    => "Modifica i criteri di ricerca e riprova.",
        'cancel_search'             => "Annulla ricerca",
        'loading_error'             => "Si è verificato un errore durante il caricamento delle segnalazioni guasto. Riprova più tardi.",
        'loading'                   => "Caricamento in corso...",
        'try_again'                 => "Riprova",
    ],

    /* ------------------------------------------------------------------
     | Stats
     | ------------------------------------------------------------------ */
    'stats' => [
        'low_priority'    => "Priorità bassa",
        'medium_priority' => "Priorità media",
        'high_priority'   => "Priorità alta",
        'urgent_priority' => "Priorità urgente",
        'open_tickets'    => "Segnalazioni aperte",
    ],

    /* ------------------------------------------------------------------
     | Table
     | ------------------------------------------------------------------ */
    'table' => [
        'priority'           => 'Priorità',
        'status'             => 'Stato',
        'filter_by_title'    => 'Filtra per titolo...',
        'title'              => 'Titolo',
        'buildings'          => 'Condomini',
        'residents'          => 'Anagrafiche',
        'visibility'         => 'Visibilità',
        'approved_tooltip'   => 'Approvata - clicca per rimuovere approvazione',
        'unapproved_tooltip' => 'Non approvata - clicca per approvare',
        'clear_all_filters'  => 'Resetta tutti i filtri',
        'sort_asc'           => 'Ascendente',
        'sort_desc'          => 'Discendente',
        'loading'            => 'Caricamento...',
        'no_results'         => 'Nessun risultato trovato.',
        'selected'           => 'Selezionati',
        'actions'            => 'Azioni',
        'none'               => 'Nessuna',
    ],

    /* ------------------------------------------------------------------
     | Status
     | ------------------------------------------------------------------ */
    'status' => [
        'open'        => 'Aperta',
        'in_progress' => 'In lavorazione',
        'closed'      => 'Chiusa',
    ],

    /* ------------------------------------------------------------------
     | Priority
     | ------------------------------------------------------------------ */
    'priority' => [
        'low'    => 'Bassa',
        'medium' => 'Media',
        'high'   => 'Alta',
        'urgent' => 'Urgente',
    ],

    /* ------------------------------------------------------------------
     | Visibility
     | ------------------------------------------------------------------ */
    'visibility' => [
        'public'     => 'Pubblica',
        'private'    => 'Privata',
        'created_on' => 'Creata il',
        'sent_on_by' => 'Inviata :date da :name',
    ],

    /* ------------------------------------------------------------------
     | Actions
     | ------------------------------------------------------------------ */
    'actions' => [
        'new_ticket'       => 'Crea segnalazione',
        'edit_ticket'      => 'Modifica',
        'delete_ticket'    => 'Elimina',
        'save_ticket'      => 'Salva',
        'save'             => 'Salva',
        'list_tickets'     => 'Elenco',
        'lock_ticket'      => 'Blocca',
        'unlock_ticket'    => 'Sblocca',
        'view_all_tickets' => 'Visualizza tutte',
        'show_more'        => 'Mostra tutto',
        'show_less'        => 'Mostra meno',
        'cancel'           => 'Annulla',
        'approve'          => 'Approva',
        'back'             => 'Indietro',
        'back_to_list'     => "Torna all'elenco",
    ],

    /* ------------------------------------------------------------------
     | Labels
     | ------------------------------------------------------------------ */
    'label' => [
        'approval'           => 'Approvazione',
        'notify_update' => "Avvisa via mail chi segue questa segnalazione",
        'object'             => 'Oggetto segnalazione',
        'description'        => 'Descrizione segnalazione',
        'visibility'         => 'Visibilità segnalazione',
        'priority'           => 'Priorità segnalazione',
        'status'             => 'Stato segnalazione',
        'publication_status' => 'Stato della pubblicazione',
        'published'          => 'Pubblicata',
        'draft'              => 'Bozza',
        'building'           => 'Condominio',
        'resident'           => 'Anagrafica',
        'comments'           => 'Permetti di commentare',
        'commenti_moderati'  => 'Commenti in moderazione',
        'featured'           => 'Segnalazione in evidenza',
        'private'            => 'Crea segnalazione come privata',
        'no_priority'        => 'Nessuna',
        'no_status'          => 'Nessuno',

    ],

    /* ------------------------------------------------------------------
     | Placeholders
     | ------------------------------------------------------------------ */
    'placeholder' => [
        'object'      => 'Inserisci l\'oggetto della segnalazione',
        'description' => 'Inserisci la descrizione della segnalazione',
        'visibility'  => 'Seleziona visibilità',
        'priority'    => 'Seleziona priorità',
        'status'      => 'Seleziona stato',
        'building'    => 'Seleziona condominio',
        'resident'    => 'Seleziona anagrafica',
    ],

    /* ------------------------------------------------------------------
     | Tooltips
     | ------------------------------------------------------------------ */
    'tooltip' => [
        'assigned_to' => 'Chi nello studio segue la segnalazione. Riceve un\'email quando gliela assegni, se ha acceso l\'avviso «Segnalazione guasto assegnata».',
        'approval'    => 'Una segnalazione si vede nel portale quando è pubblicata e approvata. Quando la approvi, chi l\'ha scritta riceve un\'email, se l\'ha accesa fra i suoi avvisi.',
        'notify_update' => "Manda una mail a chi era già destinatario, per dirgli che la segnalazione è cambiata. Lasciala spenta se stai correggendo un refuso: chi viene aggiunto adesso la riceve comunque, perché per lui è nuova. Finché è una bozza o è in attesa di approvazione non parte niente; quando è pubblicata e approvata, la ricevono tutti i destinatari. Ogni email arriva solo a chi ha acceso quell'avviso.",
        'visibility' => 'Una bozza, o una segnalazione in attesa di approvazione, non compare ai condòmini; pubblicata e approvata, la vedono i condòmini a cui è indirizzata.',
        'priority'   => 'Imposta il livello di priorità per questa segnalazione in modo da aiutare gli amministratori a gestirla di conseguenza.',
        'status'     => 'Imposta lo stato attuale della segnalazione per tenere traccia dei progressi.',
        'comments'   => 'Consenti agli utenti di aggiungere commenti a questa segnalazione.',
        'commenti_moderati' => 'I commenti scritti dagli utenti attendono l\'approvazione dello studio prima di diventare visibili.',
        'featured'   => 'La segnalazione verrà messa in evidenza e comparirà sempre in cima all\'elenco delle segnalazioni',
        'private'    => 'Le segnalazioni private possono essere visualizzate solo dagli amministratori e da te.',
    ],

    /* ------------------------------------------------------------------
     | Breadcrumbs
     | ------------------------------------------------------------------ */
    'breadcrumbs' => [
        'list' => 'Segnalazioni',
        'new'  => 'Nuova segnalazione',
        'edit' => 'Modifica segnalazione',
        'view' => 'Dettaglio segnalazione',
    ],

    /* ------------------------------------------------------------------
     | Guides
     | ------------------------------------------------------------------ */
    'guides' => [
        'reports_title'    => 'Registro centralizzato',
        'reports_desc'     => 'Visualizza tutte le segnalazioni guasto in un unico luogo, con stato e priorità sempre aggiornati.',
        'workflow_title'   => 'Flusso operativo',
        'workflow_desc'    => 'Segui l\'intero ciclo del guasto, dall\'apertura alla risoluzione e chiusura.',
        'control_title'    => 'Controllo e priorità',
        'control_desc'     => 'Assegna la priorità alle emergenze critiche e gestisci gli interventi tecnici con criteri chiari e tracciabili.',
        'management_title' => 'Gestione Guasti',
        'management_desc'  => 'Raccogli e centralizza le segnalazioni per una transizione fluida verso i futuri interventi manutentivi.',
        'priority_title'   => 'Filtro Urgenze',
        'priority_desc'    => 'Identifica a colpo d\'occhio le emergenze critiche (tubi rotti, pericoli) e separale dalla manutenzione ordinaria.',
        'resolution_title' => 'Stato Interventi',
        'resolution_desc'  => 'Traccia l\'avanzamento della risoluzione per mantenere i condòmini sempre aggiornati sui progressi.',
        'issue_title'      => 'Dettagli del Guasto',
        'issue_desc'       => 'Fornisci una descrizione chiara e completa del problema riscontrato per agevolare la futura classificazione dell\'intervento.',
        'location_title'   => 'Contesto e Coinvolti',
        'location_desc'    => 'Indica con precisione il condominio interessato e associa le anagrafiche dei residenti per facilitare le comunicazioni e i sopralluoghi.',
        'settings_title'   => 'Parametri Operativi',
        'settings_desc'    => 'Definisci il livello di urgenza, aggiorna lo stato di lavorazione della pratica e regola i permessi di visibilità sulla bacheca.',
    ],

    'approval' => [
        'approved' => 'Approvata',
        'pending'  => 'Da approvare',
    ],

    /* ------------------------------------------------------------------
     | Pubblicazione e privacy (Code 304 e 306)
     | ------------------------------------------------------------------ */
    'publication' => [
        'pending'   => 'Da approvare',
        'draft'     => 'Bozza',
        'published' => 'Pubblicata',
        'needs_approval' => 'Non è ancora approvata: i condòmini non la vedono.',
        'waiting_approver' => 'Non è ancora approvata: i condòmini non la vedono. Deve approvarla chi approva le segnalazioni.',
    ],

    'privacy' => [
        'private'                 => 'Privata',
        'private_hint'            => 'La vedono solo l\'autore, le persone collegate e l\'amministratore',
        'guide_title'             => 'Chi la vede',
        'guide_private'           => 'Questa segnalazione è privata: la vedono solo chi l\'ha aperta, le persone a cui è indirizzata e l\'amministratore.',
        'guide_not_private'       => 'Questa segnalazione non è privata: la vedono i condòmini a cui è indirizzata (tutto il condominio, se non è indirizzata a persone) e l\'amministratore.',
        'guide_private_pending'   => 'Questa segnalazione è privata. Per ora non la vede nessun altro, a parte l\'amministratore: le persone a cui è indirizzata la vedranno quando sarà pubblicata e approvata.',
        'guide_not_private_pending' => 'Questa segnalazione non è privata. Per ora non la vede nessun altro, a parte l\'amministratore: la vedranno i condòmini a cui è indirizzata (tutto il condominio, se non è indirizzata a persone) quando sarà pubblicata e approvata.',
        'make_public'             => 'Rendi pubblica',
        'make_public_title'       => 'Rendere pubblica la segnalazione?',
        'make_public_description' => 'La vedranno tutti i condòmini di :condominio, con il nome di :autore, e chi non la vedeva riceverà l\'avviso di una nuova segnalazione. :autore riceverà un avviso. Non c\'è un comando per renderla di nuovo privata.',
        'make_public_description_pending' => 'La vedranno tutti i condòmini di :condominio, con il nome di :autore, quando sarà pubblicata e approvata: adesso non lo è. :autore riceverà un avviso. Non c\'è un comando per renderla di nuovo privata.',
        'make_public_author_loses_access' => 'Dopo, :autore non la vedrà più nel portale: non risulta fra i condòmini di :condominio.',
        'make_public_confirm'     => 'Rendi pubblica',
        'already_public'          => 'La segnalazione è già pubblica.',
        'success_make_public'     => 'La segnalazione ora è pubblica.',
        'success_make_public_pending' => 'La segnalazione non è più privata: la vedranno tutti i condòmini quando sarà pubblicata e approvata.',
        'error_make_public'       => 'Non è stato possibile rendere pubblica la segnalazione.',
        'error_notify_author'     => 'La segnalazione non è più privata, ma l\'avviso all\'autore non è partito.',
        'error_notify_residents'  => 'La segnalazione non è più privata, ma l\'avviso ai condòmini che non la vedevano non è partito.',
        'error_notify_both'       => 'La segnalazione non è più privata, ma non sono partiti né l\'avviso all\'autore né quello ai condòmini che non la vedevano.',
        'residents_required'      => 'Una segnalazione privata resta indirizzata ad almeno un residente. Per renderla visibile a tutto il condominio usa «Rendi pubblica» nella scheda della segnalazione.',
        'residents_required_ask_approver' => 'Una segnalazione privata resta indirizzata ad almeno un residente. Per renderla visibile a tutto il condominio, la può rendere pubblica chi approva le segnalazioni.',
    ],
    'settings' => [
        'comments_title'              => 'Impostazioni commenti',
        'comments_dialog_description' => 'Configura i commenti per questa segnalazione.',
        'can_comment'                 => 'Consenti commenti',
        'commenti_moderati'           => 'Commenti in moderazione',
    ],

    'assignment' => [
        'label' => 'Assegnata a',
        'none' => 'Nessuno',
        'placeholder' => 'Scegli a chi assegnarla',
        'assign_to_me' => 'Assegna a me',
        'assigned' => 'Segnalazione assegnata a :name.',
        'unassigned' => 'Assegnazione tolta.',
        'not_assignable' => 'Questa persona non può ricevere segnalazioni: non ha accesso al pannello, non può vedere le segnalazioni, o è sospesa.',
        // P6 della Fase 1-bis della beta.12: la persona scelta cancellata mentre la scheda era aperta.
        'not_found' => 'La persona scelta non c\'è più: ricarica la pagina e scegli di nuovo a chi assegnare la segnalazione.',
        'assigned_by' => 'Assegnata da :user il :date alle :time',
        'assigned_on' => 'Assegnata il :date alle :time',
        'inactive' => ':name non può più seguire la segnalazione: assegnala a un\'altra persona.',
        'inactive_short' => 'Non più attivo',
        'followed_by' => 'Seguita da :name',
        'filter_mine' => 'A me',
        'filter_nobody' => 'A nessuno',
    ],
    // Coda 671: le azioni veloci della scheda (decisioni 466 e 487).
    'quick' => [
        'change_status' => 'Cambia lo stato lavorazione',
        'change_priority' => 'Cambia il livello di priorità',
        'close_title' => 'Chiudere la segnalazione?',
        'close_description' => 'La segnalazione passa a «Chiusa» e il suo compito esce da «Da fare»; se la riapri, torna. Non parte nessuna email.',
        'close_confirm' => 'Chiudi la segnalazione',
        // P6 della Fase 1-bis della beta.12: i rifiuti del valore veloce, con le parole della pagina.
        'invalid_status' => 'Scegli uno stato dell\'elenco: aperta, in lavorazione o chiusa.',
        'invalid_priority' => 'Scegli una priorità dell\'elenco: bassa, media, alta o urgente.',
        'one_at_a_time' => 'Cambia una cosa per volta: lo stato o la priorità.',
        'nothing_chosen' => 'Scegli lo stato o la priorità.',
    ],
    // Le azioni in blocco dell'elenco (decisioni 941 e 943): le regole e gli avvisi della scheda, una segnalazione per volta.
    'in_blocco' => [
        'valori' => [
            'aperta' => 'Aperta',
            'in lavorazione' => 'In lavorazione',
            'chiusa' => 'Chiusa',
            'bassa' => 'Bassa',
            'media' => 'Media',
            'alta' => 'Alta',
            'urgente' => 'Urgente',
        ],
        'stato' => '{1} Stato «:valore» per :count segnalazione.|[2,*] Stato «:valore» per :count segnalazioni.',
        'priorita' => '{1} Priorità «:valore» per :count segnalazione.|[2,*] Priorità «:valore» per :count segnalazioni.',
        'nessuna_email' => 'Come dalla scheda, non parte nessuna email.',
        'assegnate' => '{1} :count segnalazione assegnata a :nome. Gli avvisi partono come dalla scheda.|[2,*] :count segnalazioni assegnate a :nome. Gli avvisi partono come dalla scheda.',
        'senza_assegnazione' => '{1} Tolta l\'assegnazione a :count segnalazione. Gli avvisi partono come dalla scheda.|[2,*] Tolta l\'assegnazione a :count segnalazioni. Gli avvisi partono come dalla scheda.',
        'approvate' => '{1} :count segnalazione approvata e pubblicata. Gli avvisi partono come dalla scheda.|[2,*] :count segnalazioni approvate e pubblicate. Gli avvisi partono come dalla scheda.',
        // Decisione 1555 (1): con il portale dei condòmini spento l'approvazione vale, ma non pubblica e non manda email.
        'approvate_portale_spento' => '{1} :count segnalazione approvata. Il portale dei condòmini è spento: non è pubblicata, nel portale la vede solo chi l\'ha scritta e non parte nessuna email.|[2,*] :count segnalazioni approvate. Il portale dei condòmini è spento: non sono pubblicate, nel portale ognuna la vede solo chi l\'ha scritta e non parte nessuna email.',
        'gia_approvate' => '{1} :count lo era già.|[2,*] :count lo erano già.',
        'in_evidenza' => '{1} :count segnalazione in evidenza.|[2,*] :count segnalazioni in evidenza.',
        'tolte_evidenza' => '{1} :count segnalazione tolta dall\'evidenza.|[2,*] :count segnalazioni tolte dall\'evidenza.',
        'eliminate' => '{1} :count segnalazione eliminata.|[2,*] :count segnalazioni eliminate.',
        'nessuna' => 'Nessuna segnalazione cambiata.',
        'rifiutate' => '{1} Per :count no: non hai il permesso.|[2,*] Per :count no: non hai il permesso.',
    ],
];
