<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

return [
    /*
    |--------------------------------------------------------------------------
    | Authentication Language Lines
    |--------------------------------------------------------------------------
    |
    | The following language lines are used during authentication for various
    | messages that we need to display to the user. You are free to modify
    | these language lines according to your application's requirements.
    |
    */

    'failed'                    => 'Le credenziali che hai inserito non sono corrette.',
    'suspended'                 => 'Il tuo account è stato sospeso. Contatta l\'amministratore del condominio.',
    'password'                  => 'La password che hai inserito non è corretta.',
    'throttle'                  => 'Troppi tentativi falliti. Ti preghiamo di riprovare tra :seconds secondi.',
    'reset_link_sent'           => 'Un link di ripristino verrà inviato all\'indirizzo email se esiste un account associato.',
    'not_authenticated'         => 'L\'utente non è stato autenticato oppure manca un\'anagrafica associata.',
    'missing_2fa_code'          => 'Per favore inserisci un codice di autenticazione a due fattori valido.',
    'invalid_2fa_code'          => 'Il codice di autenticazione a due fattori fornito non è valido.',
    'invalid_2fa_recovery_code' => 'Il codice di recupero dell\'autenticazione a due fattori fornito non è valido.',
    'too_many_2fa_attempts'     => 'Troppi tentativi di autenticazione a due fattori. Riprova tra :seconds secondi.',
    'two_factor_expired'        => 'La verifica del codice è scaduta: inserisci di nuovo email e password.',
    'two_factor_restart'        => 'Troppi codici sbagliati: inserisci di nuovo email e password.',
    'two_factor_key_changed'    => 'La chiave di questa installazione è cambiata: il codice non si può controllare. Chi gestisce l\'installazione deve rimettere la chiave di prima.',
    // Il codice sbagliato alla conferma dei due passaggi, nello studio e nel portale (1.13.0-beta.5, tappa 11).
    'two_factor_code_wrong'     => 'Il codice non è giusto, o è scaduto.',
    'two_factor_key_restart'    => 'La chiave di questa installazione è cambiata: inserisci di nuovo email e password.',
    
    /* ------------------------------------------------------------------
     | Headers, Titles and Descriptions
     | ------------------------------------------------------------------ */
    'header' => [
        'login' => [
            'head'        => 'Accesso',
            'title'       => 'Accedi al tuo account',
            'description' => 'Inserisci la tua email e password per accedere',
        ],
        'forgot_password' => [
            'head'        => 'Ripristino password',
            'title'       => 'Ripristina password',
            'description' => 'Inserisci il tuo indirizzo email per ricevere il link per il ripristino della password',
        ],
        'confirm_password' => [
            'head'        => 'Conferma password',
            'title'       => 'Conferma la tua password',
            'description' => 'Questa è un\'area sicura. Per favore conferma la tua password prima di continuare.',
        ],
        'register' => [
            'head'        => 'Registrati',
            'title'       => 'Crea un account',
            'description' => 'Inserisci i tuoi dettagli per creare un nuovo account',
        ],
        'reset_password' => [
            'head'        => 'Nuova password',
            'title'       => 'Reimposta password',
            'description' => 'Per favore inserisci la tua nuova password',
        ],
        'two_factor_challenge' => [
            'head'                         => 'Verifica in due passaggi',
            'title_authentication_code'    => 'Codice di Autenticazione',
            'title_recovery_code'          => 'Codice di Recupero',
            'description_authentication_code' => 'Inserisci il codice di autenticazione fornito dalla tua applicazione di autenticazione.',
            'description_recovery_code'    => 'Conferma l\'accesso al tuo account inserendo uno dei tuoi codici di recupero di emergenza.',
        ],
        'verification_notice' => [
            'head'        => 'Verifica email',
            'title'       => 'Verifica indirizzo email',
            'description' => 'Per favore verifica il tuo indirizzo email cliccando sul link che abbiamo inviato al tuo indirizzo email.',
        ],
        'invitation_register' => [
            'head'        => 'Registrati',
            'title'       => 'Crea un account',
            'description' => 'Inserisci i tuoi dettagli per creare un nuovo account',
        ],
        'set_password' => [
            'head'        => 'Imposta password',
            'title'       => 'Reimposta password',
            'description' => 'Per favore imposta una nuova password',
        ],
    ],
    
    /* ------------------------------------------------------------------
     | Labels for form fields
     | ------------------------------------------------------------------ */
    'label' => [
        'login' => [
            'email'    => 'Indirizzo email',
            'password' => 'Password',
            'remember' => 'Ricordami',
        ],
        'confirm_password' => [
            'password' => 'Password',
        ],
        'register' => [
            'name'                  => 'Nome e cognome',
            'email'                 => 'Indirizzo email',
            'password'              => 'Password',
            'password_confirmation' => 'Conferma password',
        ],
        'reset_password' => [
            'email'                 => 'Indirizzo email',
            'password'              => 'Password',
            'password_confirmation' => 'Conferma password',
        ],
        'two_factor_challenge' => [
            'code'          => 'Codice di autenticazione',
            'recovery_code' => 'Codice di recupero',
        ],
        'invitation_register' => [
            'name'                  => 'Nome e cognome',
            'email'                 => 'Indirizzo email',
            'password'              => 'Password',
            'password_confirmation' => 'Conferma password',
        ],
        'set_password' => [
            'email'                 => 'Indirizzo email',
            'password'              => 'Password',
            'password_confirmation' => 'Conferma password',
        ],
    ],
    
    /* ------------------------------------------------------------------
     | Buttons
     | ------------------------------------------------------------------ */
    'button' => [
        'login'               => 'Accedi',
        'forgot_password'     => 'Invia link di ripristino',
        'confirm_password'    => 'Conferma password',
        'register'            => 'Crea account',
        'reset_password'      => 'Reimposta password',
        'two_factor_challenge' => 'Continua',
        'verification_notice' => 'Reinvia email di verifica',
        'logout'              => 'Esci',
        'invitation_register' => 'Crea account',
        'set_password'        => 'Salva password',
    ],
    
    /* ------------------------------------------------------------------
     | Placeholders for inputs
     | ------------------------------------------------------------------ */
    'placeholder' => [
        'login' => [
            'email'    => 'esempio@email.com',
            'password' => 'La tua password',
        ],
        'confirm_password' => [
            'password' => 'La tua password',
        ],
        'register' => [
            'name'                  => 'Nome e cognome',
            'email'                 => 'email@example.com',
            'password'              => 'Password',
            'password_confirmation' => 'Conferma password',
        ],
        'reset_password' => [
            'password'              => 'Password',
            'password_confirmation' => 'Conferma password',
        ],
        'two_factor_challenge' => [
            'recovery_code' => 'Inserisci il codice di recupero',
        ],
        'invitation_register' => [
            'name'                  => 'Nome e cognome',
            'password'              => 'Password',
            'password_confirmation' => 'Conferma password',
        ],
        'set_password' => [
            'password'              => 'Password',
            'password_confirmation' => 'Conferma password',
        ],
    ],
    
    /* ------------------------------------------------------------------
     | Links
     | ------------------------------------------------------------------ */
    'link' => [
        'forgot_password' => 'Password dimenticata?',
        'register'        => 'Registrati',
        'no_account'      => 'Non hai ancora un account?',
        'back_to_login'   => 'Torna all\'accesso',
        'or_back_to_login' => 'Ricordi la password?',
        'have_account'    => 'Hai già creato un account?',
        'login'           => 'Accedi',
        'logout'          => 'Esci',
        'two_factor_challenge' => [
            'toggle_authentication_code' => 'accedere usando un codice di autenticazione',
            'toggle_recovery_code'       => 'accedere usando un codice di recupero',
            'or'                         => 'oppure puoi',
        ],
    ],

    /* ------------------------------------------------------------------
     | Hints next to form fields
     | ------------------------------------------------------------------ */
    'hint' => [
        // La lunghezza minima di ogni password nuova (Coda 262): `Password::defaults()`.
        'password_min' => 'Almeno 10 caratteri.',
    ],

    /* ------------------------------------------------------------------
     | La finestra che chiede di nuovo la password (Coda 404): compare sopra la
     | pagina quando un'azione sensibile la richiede, e l'azione riparte da sola.
     | ------------------------------------------------------------------ */
    'confirm_password_dialog' => [
        'title'          => 'Conferma la tua password',
        'description'    => 'Per continuare ridigita la tua password. Dopo la conferma l\'azione che hai chiesto riparte da sola, senza bisogno di riscrivere niente. Se annulli, non viene eseguita e quello che hai scritto resta com\'è.',
        'cancel'         => 'Annulla',
        'confirm'        => 'Conferma',
        'too_many'       => 'Troppi tentativi in poco tempo: riprova fra un minuto.|Troppi tentativi in poco tempo: riprova fra :count minuti.',
        'too_many_later' => 'Troppi tentativi in poco tempo: riprova più tardi.',
        'error_generic'  => 'Non è stato possibile controllare la password. Riprova.',
        'session_ended'  => 'La sessione è scaduta: ricarica la pagina e, se serve, accedi di nuovo.',
    ],

    /* ------------------------------------------------------------------
     | Status Messages
     | ------------------------------------------------------------------ */
    'status' => [
        'verification_link_sent' => 'Un nuovo link di verifica è stato inviato all\'indirizzo email usato per la registrazione sul portale.',
        'verification_required'  => 'Verifica il tuo indirizzo email per continuare.',
        'already_verified'       => 'Il tuo indirizzo email è già stato verificato.',
    ],

    /* ------------------------------------------------------------------
     | La pagina del codice all'accesso (verifica in due passaggi)
     | ------------------------------------------------------------------ */
    'codice' => [
        'titolo'              => 'Il codice dell\'app',
        'testo'               => 'Apri l\'app dei codici e scrivi le sei cifre accanto a KondoManager.',
        'entra'               => 'Entra',
        'usa_recupero'        => 'Non hai il telefono? Usa un codice di recupero',
        'sbagliato'           => 'Hai sbagliato account?',
        'torna'               => 'Torna all\'accesso',
        'recupero_titolo'     => 'Un codice di recupero',
        'recupero_testo'      => 'Uno degli otto che hai salvato quando hai attivato i due passaggi.',
        'recupero_campo'      => 'Il codice di recupero',
        'recupero_segnaposto' => 'es. k7p2-m9xq',
        'usa_app'             => 'Ho il telefono: uso il codice dell\'app',
        'recupero_dopo'       => 'Dopo l\'accesso, fai «Nuovi codici di recupero».',
        'cifra'               => 'Cifra :numero di 6',
    ],
];