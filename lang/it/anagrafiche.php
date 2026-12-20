<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

return [
    'success_create_anagrafica' => 'La nuova anagrafica è stata creata con successo.',
    'error_create_anagrafica'   => 'Si è verificato un errore durante la creazione della nuova anagrafica.',
    'success_update_anagrafica' => 'L\'anagrafica è stata aggiornata con successo.',
    'error_update_anagrafica'   => 'Si è verificato un errore durante l\'aggiornamento dell\'anagrafica.',
    'success_delete_anagrafica' => 'L\'anagrafica è stata eliminata con successo.',
    'error_delete_anagrafica'   => 'Si è verificato un errore durante l\'eliminazione dell\'anagrafica.',
    'anagrafica_has_building'   => 'L\'anagrafica non può essere eliminata perché è associata a dei condomini',

    // Il portale di un account senza anagrafica (CheckHasAnagrafica): la pagina dei propri dati dice perché ci si arriva.
    'account_without_anagrafica' => 'Il tuo account non è ancora collegato a un\'anagrafica: per usare il portale compila qui i tuoi dati.',

    // Le pagine e le azioni delle anagrafiche del pannello, a chi non ha il permesso (AnagraficaPolicy).
    'permessi' => [
        'view' => "Non hai permessi sufficienti per visualizzare le anagrafiche registrate!",
        'create' => "Non hai permessi sufficienti per creare anagrafiche!",
        'update' => "Non hai permessi sufficienti per modificare le anagrafiche registrate!",
        'delete' => "Non hai permessi sufficienti per eliminare le anagrafiche registrate!",
        // La tendina «Destinatari» di comunicazioni, scadenze e documenti (AnagraficaPolicy::sceglieDestinatari).
        'destinatari' => "Non hai permessi sufficienti per scegliere i destinatari fra le anagrafiche!",
    ],

    /* ------------------------------------------------------------------
     | Front‑end strings (headings, titles, descriptions)
     | ------------------------------------------------------------------ */
    'header' => [
        'list_residents_head'         => 'Anagrafiche',
        'list_residents_title'        => 'Anagrafiche',
        'list_residents_description'  => 'Di seguito la tabella con l\'elenco di tutte le anagrafiche registrate in rubrica',
        'new_resident_head'           => 'Nuova anagrafica',
        'new_resident_title'          => 'Nuova anagrafica',
        'new_resident_description'    => 'Compila il seguente modulo per la creazione di una nuova anagrafica',
        'edit_resident_head'          => 'Modifica anagrafica',
        'edit_resident_title'         => 'Modifica anagrafica',
        'edit_resident_description'   => 'Compila il seguente modulo per modificare l\'anagrafica registrata in rubrica',
        'resident_info_heading'       => 'Dati anagrafici',
        'resident_info_description'   => 'Di seguito è possibile specificare i dati anagrafici generici dell\'anagrafica',
        'resident_fiscal_heading'     => 'Dati fiscali',
        'resident_fiscal_description' => 'Di seguito è possibile specificare i dati fiscali dell\'anagrafica',
    ],

    /* ------------------------------------------------------------------
     | Table
     | ------------------------------------------------------------------ */
    'table' => [
        'name'      => 'Nome e cognome',
        'contacts'  => 'Contatti',
        'address'   => 'Indirizzo',
        'buildings' => 'Condomini',
        'actions'   => 'Azioni',
        'filter'    => 'Cerca per nome…',
        'no_contacts' => 'Nessun contatto',
    ],

    /* ------------------------------------------------------------------
     | Actions
     | ------------------------------------------------------------------ */
    'actions' => [
        'new_resident'    => 'Crea anagrafica',
        'edit_resident'   => 'Modifica',
        'delete_resident' => 'Elimina',
        'save_resident'   => 'Salva',
        'list_residents'  => 'Elenco',
        'back_to_dashboard' => 'Torna alla dashboard',
    ],

    /* ------------------------------------------------------------------
     | Labels for form fields
     | ------------------------------------------------------------------ */
    'label' => [
        'name'              => 'Nome e cognome',
        'address'           => 'Indirizzo di residenza',
        'telephone'         => 'Telefono',
        'mobile'            => 'Cellulare',
        'primary_email'     => 'Indirizzo email primario',
        'secondary_email'   => 'Indirizzo email secondario',
        'pec'               => 'Indirizzo email PEC',
        'document_type'     => 'Tipologia documento',
        'document_number'   => 'Numero documento',
        'document_expiry'   => 'Scadenza documento',
        'fiscal_code'       => 'Codice fiscale',
        'birth_place'       => 'Luogo di nascita',
        'birthday'          => 'Data di nascita',
        'buildings'         => 'Condomini',
        'notes'             => 'Note aggiuntive',
        'passport'          => 'Passaporto',
        'id_card'           => 'Carta d\'identità',
    ],

    /* ------------------------------------------------------------------
     | Placeholders for inputs
     | ------------------------------------------------------------------ */
    'placeholder' => [
        'name'              => 'Es. Mario Rossi',
        'address'           => 'Es. Via Roma 12',
        'telephone'         => 'Es. 02 1234567',
        'mobile'            => 'Es. 333 1234567',
        'primary_email'     => 'nome@esempio.it',
        'secondary_email'   => 'Un secondo indirizzo, se serve',
        'pec'               => 'nome@pec.esempio.it',
        'document_type'     => 'Scegli il tipo di documento',
        'document_number'   => 'Es. CA 48291 XY',
        'document_expiry'   => 'Data scadenza documento',
        'fiscal_code'       => 'Es. RSSMRA80A01H501U',
        'birth_place'       => 'Es. Milano',
        'birthday'          => 'Data di nascita',
        'buildings'         => 'Scegli uno o più condomini',
        'notes'             => 'Un appunto in più',
    ],

    /* ------------------------------------------------------------------
     | Tooltips
     | ------------------------------------------------------------------ */
    'tooltip' => [
        'buildings_header'      => 'Seleziona e associa condomini',
        'buildings_description' => 'Puoi selezionare uno o più di un condominio da associare all\'anagrafica, questo permetterà all\'anagrafica di visualizzare i dati dei condomini associati ad essa',
        'buildings_missing_registered_only' => "Qui compaiono solo i condomini già registrati a sistema.",
        'system_notifications'  => 'Notifiche di sistema',
        'primary_email_desc'    => 'A questo indirizzo verranno inviate tutte le notifiche del sistema per questa anagrafica (es. nuove segnalazioni). L\'indirizzo email che l\'utente associato utilizza per accedere al portale può essere diverso.',
        'secondary_email_desc'  => 'Indirizzo aggiuntivo per ricevere una copia delle notifiche di sistema inviate a questa anagrafica.',
    ],

    /* ------------------------------------------------------------------
     | Dialogs
     | ------------------------------------------------------------------ */
    'dialogs' => [
        'delete_resident_title'       => 'Sei sicuro di volere eliminare questa anagrafica?',
        'delete_resident_description' => 'Questa azione non è reversibile. Eliminerà l\'anagrafica e tutti i dati ad essa associati.',
        'no_residents_created'        => 'Nessuna anagrafica ancora creata',
    ],

    /* ------------------------------------------------------------------
     | Page Guides (Cards)
     | ------------------------------------------------------------------ */
    'guides' => [
        'centralized_book_title' => 'Rubrica Centralizzata',
        'centralized_book_desc'  => 'Gestisci tutti i contatti (proprietari, inquilini, fornitori) del tuo studio in un unico archivio condiviso.',
        'building_link_title'    => 'Associazione Stabili',
        'building_link_desc'     => 'Collega le anagrafiche ai rispettivi condomini per semplificare i subentri e le assegnazioni delle unità.',
        'fiscal_data_title'      => 'Dati Fiscali e Documenti',
        'fiscal_data_desc'       => 'Mantieni aggiornati codici fiscali e documenti d\'identità per garantire la conformità delle pratiche e delle fatture.',
        'come_si_convoca_desc'   => 'In «Come si convoca» scegli il mezzo delle convocazioni delle assemblee (PEC, raccomandata, a mano, fax): vuoto, lo propone il programma dai dati. L\'email semplice non vale.',
    ],
    // Le azioni in blocco dell'elenco (decisioni 941 e 943): il messaggio nomina le persone fatte e quelle no.
    'in_blocco' => [
        'e' => 'e',
        'e_altre' => 'e altre :count',
        'aggiunte' => '{1} :count persona aggiunta a «:condominio»: :nomi.|[2,*] :count persone aggiunte a «:condominio»: :nomi.',
        'nessuna_aggiunta' => 'Nessuna persona aggiunta a «:condominio».',
        'gia' => '{1} :nomi c\'era già.|[2,*] :nomi c\'erano già.',
        'tolte' => '{1} :count persona tolta da «:condominio»: :nomi.|[2,*] :count persone tolte da «:condominio»: :nomi.',
        'nessuna_tolta' => 'Nessuna persona tolta da «:condominio».',
        'restano' => '{1} Per :nomi no: ha unità in questo condominio.|[2,*] Per :nomi no: hanno unità in questo condominio.',
        'restano_con_dati' => '{1} Per :nomi no: in questo condominio ha ancora quote da pagare, crediti da usare o saldi non ancora in un piano.|[2,*] Per :nomi no: in questo condominio hanno ancora quote da pagare, crediti da usare o saldi non ancora in un piano.',
        'fuori' => '{1} :nomi non era in questo condominio.|[2,*] :nomi non erano in questo condominio.',
        'rifiutate' => '{1} Per :count persona no: non la puoi modificare.|[2,*] Per :count persone no: non le puoi modificare.',
        'csv' => [
            'file' => 'anagrafiche.csv',
            'nome' => 'Nome',
            'codice_fiscale' => 'Codice fiscale',
            'indirizzo' => 'Indirizzo',
            'email' => 'Email',
            'pec' => 'PEC',
            'telefono' => 'Telefono',
            'cellulare' => 'Cellulare',
            'condomini' => 'Condomini',
        ],
    ],
];
