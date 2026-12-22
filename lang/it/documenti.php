<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

return [
    /* ------------------------------------------------------------------
     | Backend notifications
     | ------------------------------------------------------------------ */
    'success_create_document'        => 'Il nuovo documento è stato creato con successo.',
    // Il documento caricato dal portale che aspetta lo studio (19/12/2026): chi l'ha caricato lo ritrova con «In attesa dello studio», gli altri no.
    'success_create_document_in_moderation' => 'Il documento è stato caricato e aspetta l\'approvazione dello studio: fino ad allora lo vedi solo tu, con «In attesa dello studio».',
    'success_update_document_in_moderation' => 'Il documento è stato aggiornato e aspetta l\'approvazione dello studio: fino ad allora lo vede solo chi l\'ha caricato, con «In attesa dello studio».',
    'error_create_document'          => 'Si è verificato un errore durante la creazione del documento.',
    'no_file_uploaded'               => 'Nessun file caricato. Per favore riprova.',
    'file_not_found'                 => 'Nessun file trovato nel server.',
    'success_delete_document'        => 'Il documento è stato eliminato con successo.',
    'success_update_document'        => 'Il documento è stato aggiornato con successo.',
    'error_update_document'          => 'Si è verificato un errore durante l\'aggiornamento del documento.',
    'error_delete_document'          => 'Si è verificato un errore durante l\'eliminazione del documento.',
    'error_downloading_document'     => 'Si è verificato un errore durante il download del documento.',
    'success_approve_document'       => 'Il documento è stato approvato con successo.',
    'success_unapprove_document'     => 'L\'approvazione è stata tolta: il documento non si vede più nel portale ed è tornato fra quelli «Da approvare».',
    'error_approve_document'         => 'Si è verificato un errore durante l\'approvazione del documento.',
    'error_notify_new_document'      => 'Il documento è stato creato, ma si è verificato un errore nell\'invio della notifica.',
    'error_notify_approved_document' => 'Il documento è stato approvato, ma si è verificato un errore nell\'invio della notifica.',
    'error_notify_updated_document' => "Il documento è stato aggiornato, ma si è verificato un errore nell'invio della notifica.",
    'category_has_documents'         => 'La categoria non è stata eliminata: ci sono documenti che la usano. Toglila dai loro documenti e riprova.',
    'category_of_the_program'        => 'Questa categoria non si elimina: la usa il programma per gli allegati delle fatture. Si può rinominare.',
    'success_delete_versions'        => '{1} Versione di prima eliminata: il suo file è tolto dal disco.|[2,*] :n versioni di prima eliminate: i loro file sono tolti dal disco.',
    'error_delete_versions'          => 'Le versioni di prima non sono state eliminate: si è verificato un errore. Riprova.',
    'no_versions_to_delete'          => 'Il documento non ha versioni di prima da eliminare.',
    'success_delete_category'        => 'La categoria documenti è stata eliminata con successo.',
    'error_delete_category'          => 'Si è verificato un errore durante l\'eliminazione della categoria documento.',
    'success_create_category'        => 'La categoria documenti è stata creata con successo.',
    'error_create_category'          => 'Si è verificato un errore durante la creazione della categoria documento.',
    'success_update_category'        => 'La categoria documenti è stata aggiornata con successo.',
    'error_update_category'          => 'Si è verificato un errore durante l\'aggiornamento della categoria documenti.',

    /* ------------------------------------------------------------------
     | Front-end strings (headings, titles, descriptions)
     | ------------------------------------------------------------------ */
    'header' => [
        'list_documents_head'           => 'Documenti',
        'list_documents_title'          => 'Documenti',
        'list_documents_description'    => 'Di seguito la tabella con l\'elenco di tutti i documenti salvati nell\'archivio del condominio',
        'new_document_head'             => 'Carica documento',
        'new_document_title'            => 'Carica documento',
        'new_document_description'      => 'Compila il seguente modulo per la creazione di un nuovo documento per l\'archivio del condominio',
        'edit_document_head'            => 'Modifica documento',
        'edit_document_title'           => 'Modifica documento',
        'edit_document_description'     => 'Compila il seguente modulo per modificare documento per l\'archivio del condominio',
        'list_categories_head'          => 'Categorie dei documenti',
        'list_categories_title'         => 'Categorie dei documenti',
        'list_categories_description'   => 'Di seguito la tabella con l\'elenco di tutte le categorie documenti dell\'archivio del condominio',
        'categories' => [
            'new_category_title'            => 'Crea nuova categoria',
            'new_category_description'      => 'Aggiungi una nuova categoria per i documenti',
            'edit_category_title'           => 'Modifica categoria: :category',
            'edit_category_description'     => 'Di seguito puoi modificare i dettagli della categoria',
        ],
    ],

    /* ------------------------------------------------------------------
     | Form Sections (Cards)
     | ------------------------------------------------------------------ */
    'section' => [
        'content_title'    => 'File e descrizione',
        'content_desc'     => 'Allega il documento e inserisci i metadati principali.',
        'settings_title'   => 'Classificazione',
        'settings_desc'    => 'Organizza il documento in archivio selezionando una categoria e definiscine la visibilità.',
        'recipients_title' => 'Destinatari del documento',
        'recipients_desc'  => 'Collega il file a specifici condomini e residenti (Anagrafiche).',
    ],

    /* ------------------------------------------------------------------
     | View Details (Sidebar)
     | ------------------------------------------------------------------ */
    'details' => [
        'card_title'        => 'Dettagli classificazione',
        'current_status'    => 'Stato File',
        'visibility_status' => 'Stato Visibilità',
        'published'         => 'Pubblico',
        'draft'             => 'Privato (Solo Admin)',
    ],

    /* ------------------------------------------------------------------
     | Table
     | ------------------------------------------------------------------ */
    'table' => [
        'name'                  => 'Nome documento',
        'category'              => 'Categoria',
        'no_category'                   => 'senza categoria',
        'date'                          => 'Data',
        'buildings'             => 'Condomini',
        'buildings_desc'                => 'Gli stabili a cui questo documento è collegato. Apri una scheda per vederne i dati.',
        'residents'             => 'Anagrafiche',
        'residents_desc'                => 'Le persone con cui questo documento è stato condiviso. Apri una scheda per vedere i recapiti.',
        'status'                => 'Stato',
        'filter_by'             => 'Filtra per nome...',
        'approved_tooltip'      => 'Approvato - clicca per rimuovere approvazione',
        'unapproved_tooltip'    => 'Non approvato - clicca per approvare',
        'no_results'            => 'Nessun risultato trovato.',
        'actions'               => 'Azioni',
        'selected'              => 'selezionati',
        'loading'               => 'Caricamento...',
        'clear_all_filters'     => 'Resetta tutti i filtri',
        'sort_asc'              => 'Ascendente',
        'sort_desc'             => 'Discendente',
        'categories' => [
            'name'        => 'Nome categoria',
            'documents'     => 'Documenti',
            'description' => 'Descrizione categoria',
            'filter_by'   => 'Filtra per nome...',
            'no_results'  => 'Nessun risultato trovato.',
            'actions'     => 'Azioni',
        ],
    ],

    /* ------------------------------------------------------------------
     | Labels
     | ------------------------------------------------------------------ */
    'label' => [
        'notify_update' => "Avvisa via mail chi ha già ricevuto questo documento",
        'name'                          => 'Nome documento',
        'description'                   => 'Descrizione documento',
        'category'                      => 'Categorie',
        'buildings'                     => 'Condomini',
        'residents'                     => 'Anagrafiche',
        'visibility'                    => 'Visibilità documento',
        'select_document'               => 'Seleziona documento',
        'replace_document'              => 'Sostituisci file',
        'remove_document'               => 'Rimuovi file',
        'replace_existing_document'     => 'Questo file sostituirà quello esistente.',
        'document'                      => 'Documento',
        'document_info'                 => 'Informazioni',
        'created'                       => 'Creato il:',
        'status'                        => 'Stato file:',
        'missing'                       => 'Mancante',
        'existing'                      => 'Presente',
        'categories' => [
            'category_name'        => 'Nome',
            'category_description' => 'Descrizione',
        ],
    ],

    /* ------------------------------------------------------------------
     | Placeholders
     | ------------------------------------------------------------------ */
    'placeholder' => [
        'name'        => 'Inserisci nome documento',
        'description' => 'Inserisci descrizione documento',
        'category'    => 'Seleziona categoria',
        'visibility'  => 'Seleziona visibilità documento',
        'buildings'   => 'Seleziona condomini',
        'residents'   => 'Seleziona anagrafiche',
        'categories'  => [
            'category_name'        => 'Nome della categoria',
            'category_description' => 'Descrizione della categoria',
        ],
    ],

    /* ------------------------------------------------------------------
     | Dialogs
     | ------------------------------------------------------------------ */
    'dialogs' => [
        'no_documents_created'          => 'Nessun documento in archivio ancora creato.',
        'delete_document_title'         => 'Sei sicuro di voler eliminare questo documento?',
        'delete_document_description'   => 'Questa azione non è reversibile. Eliminerà il documento e tutti i dati associati.',
        'select_document_title'         => 'Trascina qui il tuo documento',
        'select_document_description'   => 'Oppure clicca per selezionarlo dal tuo dispositivo.',
        'document_supported_types'      => 'È ammesso solo il formato PDF.',
        'categories' => [
            'delete_category_title'       => 'Sei sicuro di voler eliminare questa categoria?',
            'delete_category_description' => 'Questa azione non è reversibile. I documenti non vengono toccati: una categoria che ne contiene non si può eliminare.',
        ],
    ],

    /* ------------------------------------------------------------------
     | Toast
     | ------------------------------------------------------------------ */

    'toast' => [
        'success_title'   => 'Successo',
        'success_message' => 'Categoria creata con successo.',
        'error_title'     => 'Errore',
        'error_message'   => 'Impossibile creare la categoria. Riprova più tardi.',
    ],

    /* ------------------------------------------------------------------
     | Stats
     | ------------------------------------------------------------------ */
    /*
     * ⚠️ **Ogni etichetta dice «archivio», e non è pignoleria.**
     *
     * Questi quattro numeri contano **solo** i documenti d'archivio: `getAdminDocumentiStats()`
     * filtra su `documentable_type` nullo, quindi esclude gli allegati delle fatture, i documenti
     * delle unità immobiliari e quelli dei fornitori. L'esclusione è voluta — l'archivio è un
     * posto, e l'allegato di una fattura vive sulla fattura — ma fino alla beta.62 le etichette
     * promettevano un totale: «Documenti totali», «Spazio totale utilizzato».
     *
     * Misurato il 21/08/2026 sul database di sviluppo: **sei** documenti su disco, i riquadri ne
     * contavano **due**; spazio reale ~11 MB, i riquadri dicevano **414 KB**. Segnalato da un
     * amministratore sul forum e confermato da Vincenzo.
     *
     * ⏳ **Ma la domanda vera non è quella dello spazio.** Ragionandoci il 21/08/2026 è emerso che
     * il riquadro ne mescolava tre — *dov'è finito quel file*, *quanto disco occupo*, *quale
     * condominio lo occupa* — e che **la prima non ha risposta da nessuna parte**: non esiste
     * nessuna vista «tutti i documenti di questo condominio», quindi per ritrovare un file bisogna
     * già sapere dove lo si è messo. La beta.63 costruisce quella, non un totale migliore. Il
     * totale dello spazio va dove ha una conseguenza — la pagina dei backup, che misura già il
     * disco libero. Vedi «Coda 55» in `docs/roadmap.md`.
     */
    'stats' => [
        'total_storage_bytes'  => 'Spazio dell\'archivio',
        'total_documents'      => 'Documenti in archivio',
        'uploaded_this_month'  => 'In archivio questo mese',
        'average_size_bytes'   => 'Dimensione media in archivio',
    ],

    /* ------------------------------------------------------------------
     | Visibility
     | ------------------------------------------------------------------ */
    'visibility' => [
        'public'                => 'Pubblico',
        'private'               => 'Privato',
        'created_on'            => 'Creato il',
        'sent_on_by'            => 'Inviato :date da :name',
        'sent_on_by_category'   => 'Inviato :date da :name in :category',
    ],

    /* ------------------------------------------------------------------
     | Tooltips
     | ------------------------------------------------------------------ */
    'tooltip' => [
        'notify_update' => "Manda una mail a chi era già destinatario, per dirgli che il documento è cambiato. Lasciala spenta se stai correggendo un refuso: chi viene aggiunto adesso lo riceve comunque, perché per lui è nuovo. Finché è una bozza o è in attesa di approvazione non parte niente; quando è pubblicato e approvato, lo ricevono tutti i destinatari. Ogni email arriva solo a chi ha acceso quell'avviso.",
        'visibility' => 'Un documento in bozza o in attesa di approvazione non compare ai condòmini; pubblicato e approvato, lo vedono i condòmini a cui è indirizzato.',
        'category'   => 'Un documento può stare in più categorie, e si trova dentro ognuna. Selezionane almeno una, oppure creane una nuova.',
    ],

    /* ------------------------------------------------------------------
     | Actions
     | ------------------------------------------------------------------ */
    'actions' => [
        'new_document'       => 'Crea documento',
        'list_categories'    => 'Categorie',
        'edit_document'      => 'Modifica',
        'delete_document'    => 'Elimina',
        'save_document'      => 'Salva',
        'approve'            => 'Approva',
        'list_documents'     => 'Elenco',
        'cancel'             => 'Annulla',
        'back'               => 'Indietro',
        'back_to_list'       => 'Torna all\'elenco',
        'show_more'          => 'Mostra tutto',
        'show_less'          => 'Mostra meno',
        'categories' => [
            'new_category'      => 'Crea categoria',
            'list_documents'    => 'Documenti',
            'save_category'     => 'Salva',
            'edit_category'     => 'Modifica',
            'delete_category'   => 'Elimina',
            'back_to_documents' => 'Torna ai documenti',
        ],
    ],

    /* ------------------------------------------------------------------
     | Default Categories
     | ------------------------------------------------------------------ */
    'categories' => [
        'bilanci'   => 'Bilanci',
        'verbali'   => 'Verbali',
        'avvisi'    => 'Avvisi',
        'contratti' => 'Contratti',
    ],

    /* ------------------------------------------------------------------
     | User Dashboard (Frontend)
     | ------------------------------------------------------------------ */
    'user' => [
        'latest_documents_title'       => 'Ultimi documenti caricati',
        'latest_documents_description' => 'Elenco degli ultimi documenti in archivio.',
        'pdf_only'                     => 'Sono ammessi solo file PDF.',
        'selected_file'                => 'File selezionato',
        'private_document_label'       => 'Crea documento privato',
        'private_document_title'       => 'Crea documento privato',
        'private_document_description' => 'Quando questa opzione è selezionata, il documento sarà privato e visibile solo agli amministratori.',
    ],

    /* ------------------------------------------------------------------
     | User Document List
     | ------------------------------------------------------------------ */
    'user_list' => [
        'category_title'             => 'Documenti: :category',
        'category_description'       => 'Gestione dei documenti digitali relativi a questa categoria del condominio.',
        'search_placeholder'         => 'Cerca per titolo...',
        'loading'                    => 'Aggiornamento...',
        'load_error'                 => 'Errore di caricamento.',
        'try_again'                  => 'Riprova',
        'no_results_title'           => 'Nessun risultato trovato',
        'no_results_description'     => 'Prova a modificare i termini di ricerca.',
        'empty_category_title'       => 'Categoria vuota',
        'empty_category_description' => 'Nessun documento è stato ancora caricato in questa categoria.',
        'clear_search'               => 'Cancella ricerca',
        'upload_document'            => 'Carica documento',
    ],

    /* ------------------------------------------------------------------
     | Breadcrumbs
     | ------------------------------------------------------------------ */
    'breadcrumbs' => [
        'list' => 'Documenti',
        'new'  => 'Nuovo documento',
        'edit' => 'Modifica documento',
        'view' => 'Dettaglio documento',
    ],

    /* ------------------------------------------------------------------
     | Guides
     | ------------------------------------------------------------------ */
    'guides' => [
        'storage_title'             => 'Archivio Centralizzato',
        'storage_desc'              => 'Conserva fatture, contratti e verbali in un unico spazio cloud sempre accessibile.',
        'organization_title'        => 'Organizzazione Veloce',
        'organization_desc'         => 'Usa cartelle e tag per ritrovare immediatamente i documenti importanti durante le assemblee.',
        'privacy_title'             => 'Privacy e Permessi',
        'privacy_desc'              => 'Gestisci chi può visualizzare i documenti impostando livelli di visibilità pubblici o privati.',
        'upload_title'              => 'Caricamento',
        'upload_desc'               => 'Allega il file e definisci nome e descrizione per identificarlo rapidamente nell\'archivio.',
        'category_title'            => 'Classificazione',
        'category_desc'             => 'Assegna una categoria organizzativa e stabilisci il livello di visibilità del documento.',
        'audience_title'            => 'Destinatari',
        'audience_desc'             => 'Associa il file a specifici condomini e residenti per renderlo visibile solo agli interessati.',
        'categories_org_title'      => 'Organizzazione',
        'categories_org_desc'       => 'Usa le categorie per creare faldoni digitali (es. "Fatture", "Verbali", "Contratti").',
        'categories_assoc_title'    => 'Associazione',
        'categories_assoc_desc'     => 'Ogni documento che carichi in archivio potrà essere assegnato a una di queste categorie.',
        'categories_search_title'   => 'Ricerca Veloce',
        'categories_search_desc'    => 'Filtrare l\'archivio per categoria ti permette di trovare istantaneamente i file durante le assemblee.',
    ],

    'categoria_bloccata' => [
        'titolo' => 'Questa categoria non si può eliminare',
        'intro'  => '{1} C\'è un documento che usa «:nome». Finché è così, eliminarla lo lascerebbe senza categoria.|[2,*] Ci sono :count documenti che usano «:nome». Finché è così, eliminarla li lascerebbe senza categoria.',
        'come'   => 'Apri un documento e togli questa categoria dal suo elenco: quando non la usa più nessuno, l\'eliminazione funziona.',
        'del_programma' => 'La usa il programma per gli allegati delle fatture: si può rinominare, ma deve restare.',
        'chiudi' => 'Ho capito',
        'usata'  => '{0} Nessuno|{1} 1 documento|[2,*] :count documenti',
    ],

    /* ------------------------------------------------------------------
     | Pubblicazione (Coda 306): i documenti non hanno la privacy
     | ------------------------------------------------------------------ */
    'publication' => [
        'draft'     => 'Bozza',
        'published' => 'Pubblicato',
        'pending'   => 'Da approvare',
        'needs_approval' => 'È in attesa di approvazione: i condòmini lo vedranno quando sarà approvato, con «Approva» in alto.',
        'waiting_approver' => 'È in attesa di approvazione: scegliere «Pubblicato» non basta a mostrarlo ai condòmini. Lo vedranno quando sarà approvato da chi approva i documenti.',
    ],

    // Le azioni in blocco dell'elenco (decisione 946).
    'in_blocco' => [
        'approvati' => '{1} :count documento approvato e pubblicato: l\'avviso parte come dalla card.|[2,*] :count documenti approvati e pubblicati: gli avvisi partono come dalla card.',
        'gia_approvati' => '{1} :count lo era già.|[2,*] :count lo erano già.',
        'categoria' => '{1} Categoria «:nome» aggiunta a :count documento.|[2,*] Categoria «:nome» aggiunta a :count documenti.',
        'gia_categoria' => '{1} :count l\'aveva già.|[2,*] :count l\'avevano già.',
        'spostati' => '{1} :count documento spostato in «:nome».|[2,*] :count documenti spostati in «:nome».',
        'allegati_spostati' => '{1} :count allegato spostato in «:nome».|[2,*] :count allegati spostati in «:nome».',
        'gia_solo_li' => '{1} :count era già solo lì.|[2,*] :count erano già solo lì.',
        'non_la_usava' => '{1} :count non la usava già più.|[2,*] :count non la usavano già più.',
        'stessa_categoria' => 'Scegli una categoria diversa da quella da cui sposti.',
        'pubblicati' => '{1} :count documento pubblicato: la persona lo vede nella sua area riservata.|[2,*] :count documenti pubblicati: la persona li vede nella sua area riservata.',
        'gia_pubblicati' => '{1} :count lo era già.|[2,*] :count lo erano già.',
        'nascosti' => '{1} :count documento non più pubblicato: resta solo allo studio.|[2,*] :count documenti non più pubblicati: restano solo allo studio.',
        'gia_nascosti' => '{1} :count non lo era già.|[2,*] :count non lo erano già.',
        'eliminati' => '{1} :count documento eliminato, con le sue versioni di prima.|[2,*] :count documenti eliminati, con le loro versioni di prima.',
        'nessuna' => 'Nessun documento cambiato.',
        'zip_vuoto' => 'Fra i documenti scelti non c\'è nessun file da scaricare.',
        'zip_nome' => 'documenti.zip',
        'rifiutate' => '{1} Per :count no: non hai il permesso.|[2,*] Per :count no: non hai il permesso.',
    ],
];
