<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

return [

    /*
    |--------------------------------------------------------------------------
    | Validation Language Lines
    |--------------------------------------------------------------------------
    |
    | The following language lines contain the default error messages used by
    | the validator class. Some of these rules have multiple versions such
    | as the size rules. Feel free to tweak each of these messages here.
    |
    */

    'accepted' => ':attribute deve essere accettato.',
    'accepted_if' => ':attribute deve essere accettato quando :other è :value.',
    'active_url' => ':attribute non contiene un indirizzo email valido.',
    'after' => ':attribute deve essere successivo a :date.',
    'after_or_equal' => ':attribute deve essere successivo o uguale a :date.',
    'alpha' => ':attribute può contenere solamente lettere.',
    'alpha_dash' => ':attribute può contenere solamente lettere, numeri, trattini e trattini bassi.',
    'alpha_num' => ':attribute può contenere solamente lettere e numeri.',
    'array' => ':attribute deve essere un array.',
    'ascii' => ':attribute deve contenere solo caratteri alfanumerici e simboli a byte singolo.',
    'before' => ':attribute deve essere una data antecedente a :date.',
    'before_or_equal' => ':attribute deve essere una data antecedente o uguale a :date.',
    'between' => [
        'array' => ':attribute deve essere compreso tra :min and :max elementi.',
        'file' => ':attribute deve essere compreso tra :min e :max kilobytes.',
        'numeric' => ':attribute deve essere compreso tra :min e :max.',
        'string' => ':attribute deve essere compreso tra :min and :max caratteri.',
    ],
    'boolean' => ':attribute deve essere vero o falso.',
    'can' => 'Il campo :attribute un valore non autorizzato.',
    'confirmed' => ':attribute non corrisponde.',
    'current_password' => 'La password inserita non è corretta.',
    'date' => ':attribute non è una data valida.',
    'date_equals' => ':attribute deve essere uguale a :date.',
    'date_format' => ':attribute non corrisponde al formato :format.',
    'decimal' => ':attribute deve avere :decimal decimali.',
    'declined' => ':attribute deve essere rifiutato.',
    'declined_if' => ':attribute deve essere rifiutato quando :other è :value.',
    'different' => ':attribute e :other devono essere diversi.',
    'digits' => ':attribute deve essere lungo :digits caratteri.',
    'digits_between' => ':attribute deve essere compreso tra :min e :max cifre.',
    'dimensions' => 'Le dimensioni immagine di :attribute non sono valide.',
    'distinct' => ':attribute contiene dei valori duplicati.',
    'doesnt_end_with' => ':attribute non deve finire con uno dei seguenti valori: :values.',
    'doesnt_start_with' => ':attribute non deve cominciare con uno dei seguenti valori: :values.',
    'email' => ':attribute deve essere un indirizzo email valido.',
    'ends_with' => ':attribute deve finire con uno dei seguenti valori: :values.',
    'enum' => 'L\'elemento :attribute selezionato non è valido.',
    'exists' => 'L\'elemento :attribute selezionato non è valido.',
    'extensions' => 'Il campo :attribute deve avere una delle seguenti estensioni: :values.',
    'file' => ':attribute deve essere un file.',
    'filled' => ':attribute deve essere valorizzato.',
    'gt' => [
        'array' => ':attribute deve contenere più di :value elementi.',
        'file' => ':attribute deve essere più grande di :value kilobytes.',
        'numeric' => ':attribute deve essere maggiore di :value.',
        'string' => ':attribute deve contenere più di :value caratteri.',
    ],
    'gte' => [
        'array' => ':attribute deve contenere almeno :value elementi.',
        'file' => ':attribute deve essere maggiore o uguale a :value kilobytes.',
        'numeric' => ':attribute deve essere maggiore o uguale di :value.',
        'string' => ':attribute deve contenere almeno :value caratteri.',
    ],
    'hex_color' => 'Il campo :attribute deve essere un colore esadecimale valido.',
    'image' => ':attribute deve essere un\'immagine.',
    'in' => ':attribute selezionato non è valido.',
    'in_array' => ':attribute non esiste in :other.',
    'integer' => ':attribute deve essere un intero.',
    'ip' => ':attribute deve essere un indirizzo IP valido.',
    'ipv4' => ':attribute deve essere un indirizzo IPv4 valido.',
    'ipv6' => ':attribute deve essere un indirizzo IPv6 valido.',
    'json' => ':attribute deve contenere una stringa JSON valida.',
    'list' => 'Il campo :attribute deve essere una lista.',
    'lowercase' => ':attribute deve essere minuscolo.',
    'lt' => [
        'array' => ':attribute deve contenere meno di :value elementi.',
        'file' => ':attribute deve essere più piccolo di :value kilobytes.',
        'numeric' => ':attribute deve essere inferiore a :value.',
        'string' => ':attribute deve contenere meno di :value caratteri.',
    ],
    'lte' => [
        'array' => ':attribute deve contenere non più di :value elementi.',
        'file' => ':attribute deve essere minore o uguale a :value kilobytes.',
        'numeric' => ':attribute deve essere inferiore o uguale a :value.',
        'string' => ':attribute deve contenere non più di :value caratteri.',
    ],
    'mac_address' => ':attribute deve essere un indirizzo MAC valido.',
    'max' => [
        'array' => ':attribute non può contenere più di :max elementi.',
        'file' => ':attribute non può essere più grande di :max kilobytes.',
        'numeric' => ':attribute non può essere superiore a :max.',
        'string' => ':attribute non può essere più lungo di :max caratteri.',
    ],
    'max_digits' => ':attribute non deve contenere più di :max caratteri.',
    'mimes' => ':attribute deve contenere un file di tipo: :values.',
    'mimetypes' => ':attribute deve contenere un file di tipo: :values.',
    'min' => [
        'array' => ':attribute deve avere almeno :min elementi.',
        'file' => ':attribute deve essere almeno :min kilobyte.',
        'numeric' => ':attribute deve essere minimo :min.',
        'string' => 'Il campo :attribute deve contenere almeno :min caratteri.',
    ],
    'min_digits' => ':attribute deve avere almeno :min caratteri.',
    'missing' => ':attribute deve essere mancante.',
    'missing_if' => ':attribute deve essere mancante se :other è :value.',
    'missing_unless' => ':attribute deve essere mancante a meno che :other non sia :value.',
    'missing_with' => ':attribute deve essere mancante quando :values è presente.',
    'missing_with_all' => ':attribute deve essere mancante quando :values sono presenti.',
    'multiple_of' => ':attribute deve essere un multiplo di :value.',
    'not_in' => ':attribute selezionato non è valido.',
    'not_regex' => 'Il formato di :attribute non è valido.',
    'numeric' => ':attribute deve essere un numero.',
    'password' => [
        'letters' => ':attribute deve contenere almeno una lettera.',
        'mixed' => ':attribute deve contenere almeno una lettera maiuscola e una minuscola.',
        'numbers' => ':attribute deve contenere almeno un numero.',
        'symbols' => ':attribute deve contenere almeno un simbolo.',
        'uncompromised' => ':attribute compare in una fuga di dati. Scegli un altro :attribute.',
    ],
    'present' => ':attribute deve essere presente.',
    'present_if' => 'Il campo :attribute deve essere presente quando :other è :value.',
    'present_unless' => 'Il campo :attribute deve essere prevente a meno che :other sia :value.',
    'present_with' => 'Il campo :attribute deve essere presente quando :values è presente.',
    'present_with_all' => 'Il campo :attribute deve essere presente quando :values sono presenti.',
    'prohibited' => ':attribute è proibito.',
    'prohibited_if' => ':attribute è proibito quando :other è :value.',
    'prohibited_unless' => ':attribute è proibito a meno che :other non sia :values.',
    'prohibits' => ':attribute proibisce a :other di essere presente.',
    'regex' => 'Il formato di :attribute non è valido.',
    'required' => 'Il campo :attribute è richiesto',
    'required_array_keys' => ':attribute deve contenere uno dei seguenti valori: :values.',
    'required_if' => ':attribute è richiesto quando :other è :value.',
    'required_if_accepted' => ':attribute è richiesto quando :other è accettato.',
    'required_unless' => ':attribute è richiesto salvo che :other sia in :values.',
    'required_with' => ':attribute è richiesto quando :values è presente.',
    'required_with_all' => ':attribute è richiesto quando sono presenti :values.',
    'required_without' => ':attribute è richiesto quando :values non è presente.',
    'required_without_all' => ':attribute è richiesto quanto nessuno di :values è presente.',
    'same' => ':attribute e :other devono corrispondere.',
    'size' => [
        'array' => ':attribute deve contenere :size elementi.',
        'file' => ':attribute deve essere :size kilobytes.',
        'numeric' => ':attribute deve essere :size.',
        'string' => ':attribute deve essere di :size caratteri.',
    ],
    'starts_with' => ':attribute deve cominciare con uno dei seguenti valori: :values.',
    'string' => ':attribute deve essere una stringa.',
    'timezone' => ':attribute deve essere un fuso orario valido.',
    'unique' => 'Il campo :attribute è già in uso.',
    // Questa regola scatta quando è **PHP** ad aver scartato il file, prima che Laravel lo veda:
    // succede quando supera `upload_max_filesize` o `post_max_size` del server. Il messaggio
    // originale («l'upload è fallito») non dava all'utente nessun modo di capirlo — segnalato dal
    // forum il 18/08/2026 da chi provava con un file da 4.376 KB su un server da 2 MB.
    // Gli altri codici d'errore di PHP che finiscono nella stessa regola: disco pieno, cartella
    // temporanea assente, trasferimento interrotto. Dire «troppo grande» manderebbe a rimpicciolire
    // un file che va benissimo (revisione della beta.58).
    'caricamento_interrotto' => 'Il caricamento si è interrotto prima di completarsi, e non per la dimensione del file. Di solito è il disco del server pieno, una cartella temporanea non scrivibile o la connessione caduta a metà. Riprova; se si ripete, il problema è sul server e va guardato lì.',
    'corpo_troppo_grande' => 'Il file che stai caricando supera il limite complessivo di questo server (:limite): la richiesta è stata scartata prima di arrivare al programma, e per questo può sembrare una sessione scaduta. Chiedi a chi gestisce il server di alzare post_max_size (oltre a upload_max_filesize), oppure carica un file più piccolo.',
    'uploaded' => 'Caricamento non riuscito per :attribute: il file supera il limite di questo server (:limite). Chiedi a chi lo gestisce di alzare upload_max_filesize e post_max_size, oppure carica un file più piccolo.',
    'uppercase' => ':attribute deve essere maiuscolo.',
    'url' => ':attribute deve essere un URL valido.',
    'ulid' => ':attribute deve essere un ULID valido.',
    'uuid' => ':attribute deve essere un UUID valido.',

    /*
    |--------------------------------------------------------------------------
    | Custom Validation Language Lines
    |--------------------------------------------------------------------------
    |
    | Here you may specify custom validation messages for attributes using the
    | convention "attribute.rule" to name the lines. This makes it quick to
    | specify a specific custom language line for a given attribute rule.
    |
    */

    'custom' => [
        'roles' => [
            'not_allowed' => 'Non puoi assegnare questo ruolo: chi non è amministratore assegna solo i ruoli «utente» e «fornitore».',
            'last_admin' => "Questo è l'ultimo amministratore attivo: cambiargli ruolo lascerebbe l'installazione senza nessuno che possa governarla.",
            'privileged_target' => 'Solo un amministratore può cambiare i ruoli di questo account: ha un ruolo diverso da «utente» e «fornitore», o permessi aggiuntivi che tu non hai.',
        ],
        'permissions' => [
            'not_allowed' => 'Non puoi concedere un permesso che tu stesso non hai.',
            'admin_panel_only_admin' => '«Accesso pannello amministratore» apre il gestionale di tutti i condomini: lo concede solo un amministratore.',
            'privileged_target' => 'Solo un amministratore può cambiare i permessi aggiuntivi di questo account: ha un ruolo diverso da «utente» e «fornitore», o permessi aggiuntivi che tu non hai.',
        ],
        'default_user_role' => [
            'only_admin' => 'Il ruolo predefinito dei nuovi utenti lo cambia solo un amministratore.',
        ],
        'email' => [
            'required' => 'Il campo :attribute è richiesto',
            'unique' => 'Il campo :attribute è già in uso',
            'lowercase' => 'Il campo :attribute deve essere in minuscolo',
            'email' => 'Il campo :attribute deve essere un indirizzo email valido',
            'unique_email_across_tables' => "Questo indirizzo email è già in uso.",
            'privileged_target' => 'Solo un amministratore può cambiare l\'email di questo account: ha un ruolo diverso da «utente» e «fornitore», o permessi aggiuntivi che tu non hai.',
            'own_from_profile' => "La tua email non si cambia da qui: si cambia dal tuo profilo, dove serve la password attuale.",
            'unique_email_across_tables_in' => "Questo indirizzo email è già in uso: risulta su :dove.",
            'sorgenti' => [
                'anagrafiche' => "un'anagrafica",
                'fornitori'   => 'un altro fornitore',
                'condomini'   => 'un condominio',
            ],
        ],
        'email_secondaria' => [
            'required' => 'Il campo :attribute è richiesto',
            'unique' => 'Il campo :attribute è già in uso',
            'lowercase' => 'Il campo :attribute deve essere in minuscolo',
            'email' => 'Il campo :attribute deve essere un indirizzo email valido'
        ],
        'ruolo' => [
            'required_with' => 'Scegli anche il ruolo del rappresentante',
        ],
        'codice_ateco' => [
            'max' => 'Scrivi solo il codice, senza la descrizione — per esempio 43.22.01',
        ],
        'pec' => [
            'required' => 'Il campo :attribute è richiesto',
            'unique' => 'Il campo :attribute è già in uso',
            'lowercase' => 'Il campo :attribute deve essere in minuscolo',
            'email' => 'Il campo :attribute deve essere un indirizzo email valido',
            'different' => "La PEC deve essere diversa dall'email ordinaria: se la ditta ha un solo indirizzo, lascia vuoto uno dei due campi",
        ],
        'name' => [
            'required' => 'Il campo :attribute è richiesto'
        ],
        'password' => [
            'required' => 'Il campo :attribute è richiesto',
            'confirmed' => 'Il campo :attribute non coincide con la conferma'
        ],
        'building' => [
            'required' => 'Il campo :attribute è richiesto',
            'unique' => 'Esiste già un condominio registrato con questa :attribute',
            'codice_fiscale' => [
                'required' => 'Il campo :attribute è richiesto',
                'unique' => 'Esiste già un condominio registrato con questo :attribute'
            ]
        ],
        'anagrafica' => [
            'after:today' => 'Il campo :attribute deve essere successivo a oggi',
            'before:today' => 'Il campo :attribute deve essere precedente a oggi',
            'codice_fiscale' => [
                'unique' => 'Esiste già un\'anagrafica registrata con questo :attribute'
            ]
        ],
        'evento' => [
            'after_or_equal:today' => 'La :attribute deve essere successivo o uguale a oggi'
        ]
    ],

    /*
    |--------------------------------------------------------------------------
    | Custom Validation Attributes
    |--------------------------------------------------------------------------
    |
    | The following language lines are used to swap our attribute placeholder
    | with something more reader friendly such as "E-Mail Address" instead
    | of "email". This simply helps us make our message more expressive.
    |
    */

    'attributes' => [
        // Gli allegati di segnalazioni, comunicazioni e commenti: il messaggio nomina l'allegato, non il campo «allegati.0».
        'allegati' => 'allegati',
        'allegati.*' => 'allegato',
        'email' => 'indirizzo email',
        'emails' => 'indirizzi email',
        'buildings' => 'condomini',
        'email_secondaria' => 'indirizzo email secondario',
        'pec' => 'indirizzo email pec',
        'name' => 'nome e cognome',
        'building' => [
            'nome' => 'denominazione',
            'roles' => 'Il campo ruoli'
        ],
        'user' => [
            'roles' => 'ruolo'
        ],
        'anagrafica' => [
            'nome' => 'nome e cognome',
            'indirizzo' => 'indirizzo',
            'scadenza_documento' => 'scadenza documento',
            'data_nascita' => 'data nascita',
            'codice_fiscale' => 'codice fiscale'
        ],
        'ruoli' => [
            'name' => 'nome ruolo',
            'description' => 'descrizione ruolo',
        ],
        'comunicazioni' => [
            'subject' => 'oggetto',
            'description' => 'descrizione',
            'is_published' => 'stato',
            'priority' => 'priorità',
            'stato' => 'stato comunicazioni',
            'condomini_ids' => 'condomini',
            'data_programmata' => 'data di pubblicazione',
        ],
        'segnalazioni' => [
            'subject' => 'oggetto segnalazione',
            'description' => 'descrizione segnalazione',
            'is_published' => 'stato segnalazione',
            'priority' => 'priorità segnalazione',
            'stato' => 'stato segnalazione',
            'condominio_id' => 'condominio',
            'dove' => 'dove',
            'dove_altro' => 'dove, a parole',
        ],
        'documenti' => [
            'name' => 'nome',
            'description' => 'descrizione',
            'is_published' => 'stato documento',
            'condomini_ids' => 'condomini',
            'category_id' => 'categoria',
            'categorie' => 'categorie',
        ],
        'categorie' => [
            'name' => 'nome',
            'description' => 'descrizione',
        ],
        'eventi' => [
            'title' => 'titolo',
            'description' => 'descrizione',
            'start_time' => 'data inizio',
            'end_time' => 'data fine',
            'category_id' => 'categoria',
            'recurrence_until' => 'La data di fine ricorrenza',
            'condomini_ids' => 'condomini',
            'visibility' => 'stato pubblicazione',
        ],
        'palazzine' => [
            'name' => 'nome palazzina',
            'description' => 'descrizione palazzina',
        ],
        'scale' => [
            'name' => 'nome scala',
            'description' => 'descrizione scala',
        ],
        'immobili' => [
            'tipologia_id' => 'tipologia immobile',
        ],

    ],

];
