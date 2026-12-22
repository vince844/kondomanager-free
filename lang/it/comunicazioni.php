<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

return [
    /* ------------------------------------------------------------------
     | Backend notifications
     | ------------------------------------------------------------------ */
    'success_create_communication'                => "La nuova comunicazione è stata creata con successo.",
    'success_schedule_communication'              => "Comunicazione programmata per il :date alle :time.",
    'success_create_communication_in_moderation'  => "La nuova comunicazione è stata creata con successo, ma deve essere approvata dall'amministratore",
    'error_create_communication'                  => "Si è verificato un errore durante la creazione della comunicazione.",
    'success_update_communication'                => "La comunicazione è stata aggiornata con successo",
    'error_update_communication'                  => "Si è verificato un errore durante l'aggiornamento della comunicazione.",
    'success_delete_communication'                => "La comunicazione è stata eliminata con successo.",
    'error_delete_communication'                  => "Si è verificato un errore durante l'eliminazione della comunicazione.",
    'success_approve_communication'               => "La comunicazione è stata approvata con successo.",
    'success_disapprove_communication'            => "La comunicazione è stata disapprovata con successo.",
    'error_approve_communication'                 => "Si è verificato un errore durante l'approvazione della comunicazione.",
    'error_notify_new_communication'              => "La comunicazione è stata creata, ma si è verificato un errore nell'invio della notifica.",
    'error_notify_updated_communication'          => "La comunicazione è stata aggiornata, ma si è verificato un errore nell'invio della notifica.",
    'error_notify_approved_communication'         => "La comunicazione è stata approvata, ma si è verificato un errore nell'invio della notifica.",
    
    /* ------------------------------------------------------------------
     | Front-end strings (headings, titles, descriptions)
     | ------------------------------------------------------------------ */
    'header' => [
        'list_communications_head'          => "Comunicazioni",
        'list_communications_title'         => "Comunicazioni",
        'list_communications_description'   => "Di seguito la tabella con l'elenco di tutte le comunicazioni salvate nella bacheca del condominio",
        'new_communication_head'            => "Nuova comunicazione",
        'new_communication_title'           => "Nuova comunicazione",
        'new_communication_description'     => "Compila il seguente modulo per la creazione di una nuova comunicazione per la bacheca del condominio",
        'edit_communication_head'           => "Modifica comunicazione",
        'edit_communication_title'          => "Modifica comunicazione",
        'edit_communication_description'    => "Compila il seguente modulo per modificare la comunicazione per la bacheca del condominio",
        'view_communication_head'           => "Comunicazione",
        'view_communication_title'          => "Comunicazione",
        'view_communication_description'    => "Visualizza il contenuto e le informazioni di recapito del messaggio.",
        'widget_communications_title'       => "Comunicazioni recenti registrate",
        'widget_communications_description' => "Elenco delle ultime comunicazioni pubblicate in bacheca",                   
    ],

    /* ------------------------------------------------------------------
     | Form Sections (Cards)
     | ------------------------------------------------------------------ */
    'section' => [
        'content_title'    => "Contenuto della comunicazione",
        'content_desc'     => "Dettagli principali del messaggio.",
        'recipients_title' => "Destinatari",
        'recipients_desc'  => "Seleziona i condomini e le anagrafiche a cui inviare la comunicazione.",
        'settings_title'   => "Impostazioni di pubblicazione",
        'settings_desc'    => "Gestisci lo stato, la priorità e i permessi del comunicato.",
    ],

    /* ------------------------------------------------------------------
     | Dialogs
     | ------------------------------------------------------------------ */
    'dialogs' => [
        'delete_communication_title'       => "Eliminare la comunicazione?",
        'delete_communication_description' => "Questa azione non è reversibile. Eliminerà la comunicazione e tutti i dati ad essa associati.",
        'no_communications'                => "Nessuna comunicazione",
        'no_communications_created'        => "Nessuna comunicazione ancora creata",
        'no_view_permission'               => "Non hai permessi sufficienti per visualizzare le comunicazioni!",
        'no_communications_found'          => "Nessuna comunicazione trovata.",
        'change_search_criteria'           => "Modifica i criteri di ricerca e riprova.",
        'cancel_search'                    => "Annulla ricerca",
        'loading_error'                    => "Si è verificato un errore durante il caricamento delle comunicazioni. Riprova più tardi.",
        'loading'                          => "Caricamento in corso...",
        'try_again'                        => "Riprova",
    ],

    /* ------------------------------------------------------------------
     | Table
     | ------------------------------------------------------------------ */
    // P8 della Fase 1-bis della beta.12: lo scudo dell'approvazione nell'elenco chiede conferma dove il clic ha conseguenze.
    'shield' => [
        'unschedule_title' => 'Togliere l\'approvazione?',
        'unschedule_description' => 'La comunicazione è programmata per il :date alle :time. Togliendo l\'approvazione si toglie anche la data: non uscirà, e resterà in attesa di approvazione. Se poi la approvi di nuovo, esce subito.',
        'unschedule_confirm' => 'Togli l\'approvazione',
        'publish_title' => 'Approvare e pubblicare adesso?',
        'publish_description' => 'La comunicazione esce subito: i destinatari la vedono nel portale.',
        'publish_emails' => 'Partono le email dell\'avviso ai destinatari che lo ricevono.',
        'publish_confirm' => 'Approva e pubblica',
    ],
    'table' => [
        'priority'           => 'Priorità',
        'status'             => 'Stato',
        'filter_by_title'    => 'Filtra per titolo...',
        'title'              => 'Titolo',
        'buildings'          => 'Condomini',
        'residents'          => 'Anagrafiche',
        'visibility'         => 'Visibilità',
        'selected'           => 'Selezionati',
        'loading'            => 'Caricamento...',
        'no_results'         => 'Nessun risultato trovato.',
        'clear_all_filters'  => 'Resetta tutti i filtri',
        'sort_asc'           => 'Ascendente',
        'sort_desc'          => 'Discendente',
        'approved_tooltip'   => 'Approvata - clicca per rimuovere approvazione',
        'unapproved_tooltip' => 'Non approvata - clicca per approvare',
        'actions'            => 'Azioni',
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
     | Labels
     | ------------------------------------------------------------------ */
    'label' => [
        'subject'           => 'Oggetto comunicazione',
        'description'       => 'Descrizione comunicazione',
        'visibility'        => 'Visibilità comunicazione',
        'priority'          => 'Priorità comunicazione',
        'buildings'         => 'Condomini',
        'residents'         => 'Anagrafiche',
        'comments'          => 'Consenti commenti',
        'commenti_moderati' => 'Commenti in moderazione',
        'ask_acknowledgement' => 'Chiedi la presa visione',
        'featured'          => 'Comunicazione in evidenza',
        'notify_update'     => 'Avvisa via mail chi ha già ricevuto questa comunicazione',
        'private'           => 'Crea comunicazione come privata',
        'administrator'     => 'Amministratore',
        'none'              => 'Nessuna',
        'published'         => 'Pubblicato in bacheca',
        'draft_hidden'      => 'Bozza / Nascosta',
        'interactions'      => 'Interazioni',
        'comments_enabled'  => 'Commenti abilitati',
        'comments_disabled' => 'Commenti disabilitati',
        // La scheda: il testo lungo, le interazioni e i destinatari (decisione 467).
        'read_more'         => 'Leggi tutto',
        'read_less'         => 'Leggi meno',
        'in_evidenza'       => 'In evidenza',
        'recipients'        => 'Destinatari',
        'destinatari_condomini' => '{1} :count condominio|[2,*] :count condomini',
        'destinatari_persone'   => '{1} :count persona|[2,*] :count persone',
        'destinatari_privata'   => 'Privata, con lo studio',
    ],

    /* ------------------------------------------------------------------
     | Placeholders
     | ------------------------------------------------------------------ */
    'placeholder' => [
        'subject'      => 'Inserisci oggetto comunicazione',
        'description'  => 'Inserisci descrizione comunicazione',
        'visibility'   => 'Seleziona visibilità comunicazione',
        'priority'     => 'Seleziona priorità comunicazione',
        'buildings'    => 'Seleziona condomini',
        'residents'    => 'Seleziona anagrafiche',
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
        'new_communication'       => 'Crea comunicazione',
        'edit_communication'      => 'Modifica',
        'delete_communication'    => 'Elimina',
        'save_communication'      => 'Salva',
        'save'                    => 'Salva',
        'list_communications'     => 'Elenco',
        'show_more'               => 'Mostra tutto',
        'show_less'               => 'Mostra meno',
        'view_all_communications' => 'Visualizza tutte',
        'cancel'                  => 'Annulla',
        'back'                    => 'Indietro',
        'back_to_list'            => "Torna all'elenco",
    ],

    /* ------------------------------------------------------------------
     | Tooltips
     | ------------------------------------------------------------------ */
    'tooltip' => [
        'visibility'  => 'Una bozza, o una comunicazione in attesa di approvazione, non compare ai condòmini; pubblicata e approvata, la vedono i condòmini a cui è indirizzata.',
        'priority'    => 'Seleziona il livello di priorità con cui questa comunicazione deve essere trattata. Le priorità possono influenzare la visibilità o l\'urgenza nella bacheca.',
        'comments'    => 'Quando viene selezionata questa opzione verranno abilitati i commenti per questa comunicazione',
        'commenti_moderati' => 'I commenti scritti dai destinatari attendono l\'approvazione dello studio prima di diventare visibili.',
        'ask_acknowledgement' => 'Sotto la comunicazione il condòmino trova il pulsante «Ho letto», e nella scheda vedi chi ha confermato e chi no. Non ha valore legale.',
        'ask_acknowledgement_email' => 'Quando salvi parte l\'email «Comunicazione da confermare» a chi la vede già e non ha ancora confermato. Non la riceve chi ha spento quell\'avviso.',
        'featured'    => 'Le comunicazioni in evidenza sono evidenziate nella bacheca per attirare maggiore attenzione.',
        'notify_update' => "Manda una mail a chi era già destinatario, per dirgli che la comunicazione è cambiata. Lasciala spenta se stai correggendo un refuso: chi viene aggiunto adesso alla platea la riceve comunque, perché per lui è nuova. Finché è una bozza o è in attesa di approvazione non parte niente; quando è pubblicata e approvata, la ricevono tutti i destinatari. Ogni email arriva solo a chi ha acceso quell'avviso.",
        'private'     => 'Le comunicazioni private possono essere visualizzate solo dagli amministratori e da te.',
    ],

    /* ------------------------------------------------------------------
     | Breadcrumbs
     | ------------------------------------------------------------------ */
    'breadcrumbs' => [
        'list' => 'Comunicazioni',
        'new'  => 'Nuova comunicazione',
        'edit' => 'Modifica comunicazione',
        'view' => 'Dettaglio comunicazione',
    ],

    /* ------------------------------------------------------------------
     | Guides
     | ------------------------------------------------------------------ */
    'guides' => [
        'board_title'       => 'Bacheca centralizzata',
        'board_desc'        => 'Tieni traccia di tutte le comunicazioni pubblicate e mantieni lo storico organizzato per priorità e stato.',
        'target_title'      => 'Segmentazione',
        'target_desc'       => 'Definisci condomini e anagrafiche target per garantire che ogni comunicazione raggiunga il pubblico giusto.',
        'delivery_title'    => 'Consegna e approvazione',
        'delivery_desc'     => 'Controlla il flusso di approvazione e pubblicazione per mantenere la comunicazione coerente e sicura.',
        'message_title'     => 'Stesura del Messaggio',
        'message_desc'      => 'Redigi il contenuto della comunicazione definendo un oggetto chiaro e un testo esplicativo completo. Assicurati che le informazioni siano strutturate per garantirne la massima leggibilità.',
        'audience_title'    => 'Selezione dei Destinatari',
        'audience_desc'     => 'Individua con precisione il target della tua comunicazione. Puoi inviare il messaggio a interi condomini o filtrare specifiche anagrafiche per comunicazioni mirate e strettamente riservate.',
        'priority_title'    => 'Impostazioni e Priorità',
        'priority_desc'     => 'Configura il livello di urgenza del messaggio, decidi se fissare il comunicato in evidenza sulla bacheca e gestisci i permessi di interazione abilitando o disabilitando i commenti.',
        'tracking_title'    => 'Letture',
        'tracking_desc'     => 'Per ogni comunicazione vedi chi ha confermato la presa visione e, se lo attivi nelle impostazioni generali, chi l\'ha aperta nel portale.',
        'history_title'     => 'Storico Completo',
        'history_desc'      => 'Consulta l\'archivio di tutte le comunicazioni passate con i relativi allegati e commenti.',
        'visibility_title'  => 'Visibilità',
        'visibility_desc'   => 'Verifica lo stato di pubblicazione e a chi è rivolto il messaggio.',
        'read_title'        => 'Lettura',
        'read_desc'         => 'Consulta i dettagli e il contenuto completo della comunicazione inviata.',
        'urgency_title'     => 'Urgenza',
        'urgency_desc'      => 'Il livello di priorità indica quanto tempestivamente deve essere recepita.',
    ],

    /* ------------------------------------------------------------------
     | Pubblicazione e privacy (Coda 306)
     | ------------------------------------------------------------------ */
    'publication' => [
        'pending'   => 'Da approvare',
        'draft'     => 'Bozza',
        'published' => 'Pubblicata',
        'scheduled' => 'Programmata',
        'needs_approval' => 'È in attesa di approvazione: scegliere «Pubblicata» non basta a mostrarla ai condòmini. La vedranno quando sarà approvata, con lo scudo accanto al titolo nell\'elenco delle comunicazioni.',
        'waiting_approver' => 'È in attesa di approvazione: scegliere «Pubblicata» non basta a mostrarla ai condòmini. La vedranno quando sarà approvata da chi approva le comunicazioni.',
    ],

    'scheduling' => [
        'field_label'        => 'Data e ora di pubblicazione',
        'timezone_hint'      => 'Ora di :timezone.',
        'scheduler_down'     => 'Il pianificatore non risulta attivo: la comunicazione uscirà quando riparte. Controlla le impostazioni del cron.',
        'scheduled_for'      => 'Programmata per il :date alle :time',
        'date_required'      => 'Scegli la data e l\'ora di pubblicazione.',
        'must_be_future'     => 'La data di pubblicazione deve essere nel futuro.',
        'not_with_published' => 'Una comunicazione pubblicata subito non ha una data di pubblicazione programmata.',
        'not_allowed'        => 'Non hai il permesso di programmare la pubblicazione.',
        'needs_approval'     => 'Una comunicazione in attesa di approvazione non si programma: prima va approvata.',
    ],

    'privacy' => [
        'private'      => 'Privata',
        'private_hint' => 'La vedono solo l\'autore, le persone collegate e l\'amministratore',
        'recipients_required' => 'Una comunicazione privata resta indirizzata ad almeno un destinatario: senza destinatari la vedrebbe solo chi l\'ha scritta, oltre all\'amministratore.',
    ],
    'settings' => [
        'comments_title'              => 'Impostazioni commenti',
        'comments_dialog_description' => 'Configura i commenti per questa comunicazione.',
        'can_comment'                 => 'Consenti commenti',
        'commenti_moderati'           => 'Commenti in moderazione',
    ],
    'readings' => [
        'title'                       => 'Letture',
        'no_legal_value'              => 'È un\'informazione per lo studio: non ha valore legale.',
        'how_to_enable'               => 'Per questa comunicazione non si registra niente. Per sapere chi l\'ha letta, chiedi la presa visione dalla modifica, oppure accendi «Registra quando una comunicazione viene aperta nel portale» nelle impostazioni generali.',
        'summary_opened'              => 'Aperta da :count su :total',
        'summary_acknowledged'        => 'Presa visione di :count su :total',
        'summary_no_access'           => 'Senza accesso al portale: :count',
        'status_no_access'            => 'Senza accesso al portale',
        'status_not_opened'           => 'Non aperta',
        'status_not_acknowledged'     => 'Non ha confermato',
        'status_opened'               => 'Aperta il :date alle :time',
        'status_acknowledged'         => 'Presa visione il :date alle :time',
        'filter_missing'              => 'Chi manca',
        'nobody_missing'              => 'Non manca nessuno.',
        'no_recipients'               => 'Nessun destinatario: le letture si contano da quando la comunicazione esce.',
        'tracking_off_note'           => 'La registrazione delle aperture è spenta: qui ci sono quelle registrate prima.',
        'page'                        => 'Pagina :page di :pages',
        'previous'                    => 'Precedente',
        'next'                        => 'Successiva',
        'list_opened'                 => 'Aperture: :count',
        'list_acknowledged'           => 'Prese visione: :count',
        'portal_opened'               => 'Lo studio vede che hai aperto questa comunicazione il :date alle :time.',
        'confirm_hint'                => 'Lo studio chiede di confermare che hai letto questa comunicazione.',
        'confirm_button'              => 'Ho letto',
        'confirmed_on'                => 'Hai confermato la presa visione il :date alle :time.',
    ],

    // Le azioni in blocco dell'elenco (decisione 946).
    'in_blocco' => [
        'approvate' => '{1} :count comunicazione approvata e pubblicata: le email dell\'avviso partono come dalla card.|[2,*] :count comunicazioni approvate e pubblicate: le email dell\'avviso partono come dalla card.',
        'gia_approvate' => '{1} :count lo era già.|[2,*] :count lo erano già.',
        'in_evidenza' => '{1} :count comunicazione in evidenza.|[2,*] :count comunicazioni in evidenza.',
        'tolte_evidenza' => '{1} :count comunicazione tolta dall\'evidenza.|[2,*] :count comunicazioni tolte dall\'evidenza.',
        'eliminate' => '{1} :count comunicazione eliminata.|[2,*] :count comunicazioni eliminate.',
        'nessuna' => 'Nessuna comunicazione cambiata.',
        'rifiutate' => '{1} Per :count no: non hai il permesso.|[2,*] Per :count no: non hai il permesso.',
    ],
];
