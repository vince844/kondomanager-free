<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

return [
    /* ------------------------------------------------------------------
     | Backend notifications
     | ------------------------------------------------------------------ */
    'success_create_user'        => 'Il nuovo utente è stato creato con successo.',
    'error_create_user'          => 'Si è verificato un errore durante la creazione del nuovo utente.',
    'success_update_user'        => 'L\'utente è stato aggiornato con successo',
    'error_update_user'          => 'Si è verificato un errore durante l\'aggiornamento dell\'utente.',
    'success_delete_user'        => 'L\'utente è stato eliminato con successo.',
    'error_delete_user'          => 'Si è verificato un errore durante l\'eliminazione dell\'utente.',
    'success_send_user_invite'   => 'L\'invito è stato inviato con successo.',
    'error_send_user_invite'     => 'Si è verificato un errore durante l\'invio dell\'invito all\'utente.',
    'esito_invio'                => [
        'partiti'            => '{0} Nessun invito partito.|{1} Un invito partito.|[2,*] :count inviti partiti.',
        'rimasti_fuori'      => 'Rimasti fuori:',
        'account'            => ':email ha già un account: non serve un invito. Collegalo ai condomini dalla sua scheda, in Rubrica.',
        'account_senza_dati' => ':email ha già un account, ma non ha ancora salvato i suoi dati: quando li salva lo trovi in Rubrica e lo colleghi dalla sua scheda.',
        'invitato'           => ':email ha già un invito che aspetta: scade il :data.',
    ],
    'rinnovo'                    => [
        'fatto'       => 'Invito rinnovato: a :email ne è partito uno nuovo, che scade il :data.',
        'non_scaduto' => 'L\'invito a :email non è scaduto: aspetta ancora.',
        'accettato'   => 'L\'invito a :email è già stato accettato: non si rinnova.',
        'errore'      => 'Non è stato possibile rinnovare l\'invito.',
    ],
    'inviti_in_blocco'           => [
        'eliminati' => '{1} Eliminato :count invito.|[2,*] Eliminati :count inviti.',
        'rinnovati' => '{1} Rinnovato :count invito: ne è partito uno nuovo, che vale tre giorni.|[2,*] Rinnovati :count inviti: ne sono partiti di nuovi, che valgono tre giorni.',
        'nessuna'   => 'Nessun invito cambiato.',
        'escluse'   => '{1} Per :count no: non è scaduto, è già accettato o l\'indirizzo ha già un account.|[2,*] Per :count no: non sono scaduti, sono già accettati o gli indirizzi hanno già un account.',
        'rifiutate' => '{1} Per :count no: l\'invito non c\'è più.|[2,*] Per :count no: gli inviti non ci sono più.',
    ],
    'indirizzo_non_valido'       => ':input non è un indirizzo email valido.',
    'success_delete_user_invite' => 'L\'invito è stato eliminato con successo.',
    'error_delete_user_invite'   => 'Si è verificato un errore durante l\'eliminazione dell\'invito.',
    'success_suspend_user'       => 'L\'utente è stato sospeso con successo.',
    'error_suspend_user'         => 'Si è verificato un errore durante il tentativo di sospendere l\'utente.',
    'success_unsuspend_user'     => 'L\'utente è stato riattivato con successo.',
    'error_unsuspend_user'       => 'Si è verificato un errore durante il tentativo di riattivare l\'utente.',
    'success_verify_user'        => 'L\'utente è stato verificato con successo.',
    'success_revoke_verify_user' => 'La verifica dell\'utente è stata revocata.',
    'error_verify_user'          => 'Si è verificato un errore durante la verifica dell\'utente.',
    'error_email_not_sent'       => 'L\'utente è stato creato correttamente, ma non è stato possibile inviare l\'email di invito.',
    /* ------------------------------------------------------------------
     | Front‑end strings (headings, titles, descriptions)
     | ------------------------------------------------------------------ */
    'header' => [
        'list_users_head'                    => 'Utenti',
        'list_roles_head'                    => 'Ruoli',
        'list_roles_description'             => 'Definisci e gestisci i livelli di accesso per ogni tipologia di utente.',
        'list_permissions_head'              => 'Permessi',
        'list_permissions_description'       => 'Visualizza tutti i permessi disponibili all\'interno dell\'applicazione.',
        'list_invites_head'                  => 'Inviti',
        'list_invites_description'           => 'Monitora gli inviti inviati ai nuovi condòmini e fornitori e il loro stato.',
        'edit_user_head'                     => 'Modifica utente',
        'new_user_head'                      => 'Nuovo utente',
        'new_user_title'                     => 'Nuovo utente',
        'new_user_description'               => 'Di seguito è possibile creare un nuovo utente, puoi assegnare un ruolo, un\'anagrafica e dei permessi specifici per questo utente',
        'permissions_title'                  => 'Permessi ereditati dal ruolo',
        'permissions_description_line_1'     => 'Questi permessi sono ereditati tramite il ruolo',
        'permissions_description_line_2'     => 'e verranno assegnati automaticamente all\'utente',
        'additional_permissions_title'       => 'Permessi aggiuntivi',
        'additional_permissions_description' => 'Permessi assegnati direttamente all\'utente, oltre a quelli del ruolo',
        'new_invite_head' => 'Nuovo invito',
        'new_invite_title' => 'Invita utenti a registrarsi',
        'new_invite_description' => 'Chi riceve l\'invito si registra con il link della mail e trova i condomini che scegli qui. L\'invito vale tre giorni.',
    ],
    /* ------------------------------------------------------------------
     | Table 
     | ------------------------------------------------------------------ */
    'table' => [
        'name'               => 'Nome e cognome',
        'email'              => 'Indirizzo email',
        'role'               => 'Ruolo',
        'permissions'        => 'Permessi',
        'anagrafica'         => 'Anagrafica',
        'no_anagrafica'      => 'Nessuna anagrafica',
        'status'             => 'Stato',
        'last_login'         => 'Ultimo accesso',
        'never_logged_in'    => 'mai',
        'suspended'          => 'Sospeso',
        'active'             => 'Attivo',
        'actions'            => 'Azioni',
        'filter'             => 'Filtra per nome...',
        'selected'           => 'selezionati',
        'loading'            => 'Caricamento...',
        'no_results'         => 'Nessun risultato.',
        'clear_all_filters'  => 'Rimuovi filtri',
        'no_permissions'     => 'Nessun permesso',
        'verified_tooltip'   => 'Utente verificato - clicca per revocare verifica',
        'unverified_tooltip' => 'Utente non verificato - clicca per verificare',
        'verified_label'     => 'Utente verificato',
        'unverified_label'   => 'Utente non verificato',
        // Coda 398: il filtro «Verifica» accanto a «Stato».
        'verification'       => 'Verifica',
        'verified'           => 'Verificati',
        'unverified'         => 'Non verificati',
    ],
    /* ------------------------------------------------------------------
     | Stats: le card sopra l'elenco (Coda 398)
     | ------------------------------------------------------------------ */
    'stats' => [
        'total'          => 'Totale utenti',
        'to_verify'      => 'Da verificare',
        'suspended'      => 'Sospesi',
        'total_hint'     => 'Mostra tutti gli utenti, senza filtri',
        'to_verify_hint' => 'Mostra gli utenti con l\'email da verificare',
        'suspended_hint' => 'Mostra gli utenti sospesi',
    ],
    /* ------------------------------------------------------------------
     | Labels for fields
     | ------------------------------------------------------------------ */
    'label' => [
        'name'                         => 'Nome e cognome',
        'email'                        => 'Indirizzo email',
        'role'                         => 'Ruolo utente',
        'resident'                     => 'Anagrafica associata',
        'permissions'                  => 'Permessi aggiuntivi',
        'permission_notice'            => 'I permessi del ruolo selezionato sono ereditati automaticamente',
        'permissions_assigned'         => 'Permessi utente',
        'permissions_assigned_to_user' => 'Permessi assegnati a :name',
        'permissions_count'            => ':count permessi',
        'invite_emails' => 'Indirizzi email',
        'invite_buildings' => 'Condomini',
        // Coda 258, decisione 134.1: sulla scheda di un account fuori dalla portata di chi la apre.
        'fuori_portata' => 'Questo account lo gestisce solo un amministratore: ha un ruolo diverso da «utente» e «fornitore», o permessi aggiuntivi che tu non hai.',
        'solo_chi_ha_il_permesso' => 'Lo può togliere solo chi ha questo permesso.',
    ],
    /* ------------------------------------------------------------------
     | Placeholders
     | ------------------------------------------------------------------ */
    'placeholder' => [
        'name'        => 'Inserisci nome e cognome',
        'email'       => 'Inserisci indirizzo email',
        'role'        => 'Seleziona ruolo utente',
        'resident'    => 'Seleziona anagrafica',
        'permissions' => 'Seleziona permessi aggiuntivi',
        'invite_emails' => 'Scrivi un indirizzo e premi Invio',
        'invite_buildings' => 'Seleziona condomini',
    ],
    /* ------------------------------------------------------------------
     | Actions
     | ------------------------------------------------------------------ */
    'actions' => [
        'new_user'      => 'Crea utente',
        'edit_user'     => 'Modifica',
        'save_user'     => 'Salva',
        'delete_user'   => 'Elimina',
        'suspend_user'  => 'Sospendi',
        'activate_user' => 'Attiva',
        'invite_user'   => 'Invia di nuovo l\'accesso',
        'send_invite' => 'Invia invito',
        'send_invites' => 'Invia :count inviti',
    ],
    /* ------------------------------------------------------------------
     | Tooltips / Hover cards
     | ------------------------------------------------------------------ */
    'tooltip' => [
        'role_line_1' => 'Seleziona il ruolo da assegnare all\'utente. L\'amministratore sceglie fra tutti i ruoli, compresi quelli su misura; chi non è amministratore assegna solo «utente» e «fornitore».',
        'role_line_2' => 'I permessi associati al ruolo verranno ereditati automaticamente.',
        'resident'    => 'Seleziona l\'anagrafica da associare all\'utente. L\'anagrafica associata potrà accedere al sistema con le credenziali dell\'utente creato e consultare i propri dati e quelli a lui collegati.',
        'permissions' => 'Seleziona permessi specifici da assegnare all\'utente oltre a quelli ereditati dal ruolo selezionato.',
        'resident_drawer_desc' => 'Dettagli dell\'anagrafica associata a questo utente.',
        'invite_emails' => 'Puoi invitare più persone insieme: scrivi un indirizzo, premi Invio e scrivi il successivo. A ogni indirizzo parte un invito suo.',
        'invite_buildings' => 'I condomini che chi si registra potrà consultare, una volta verificato il proprio indirizzo email.',
    ],
    /* ------------------------------------------------------------------
     | Dialogs
     | ------------------------------------------------------------------ */
    'dialogs' => [
        'no_users_created'         => 'Nessun utente ancora creato',
        'delete_user_title'        => 'Sei sicuro di volere eliminare questo utente?',
        'delete_user_description'  => 'Questa azione non è reversibile. Le sue segnalazioni e comunicazioni restano, con i loro allegati e con autore «utente eliminato».',
        'invite_user_title'        => 'Sei sicuro di volere invitare nuovamente questo utente?',
        'invite_user_description'  => 'L\'utente riceverà una email con un nuovo link per la creazione di una nuova password. Se aveva già una password, appena premi «Invia» non vale più.',
    ],
    /* ------------------------------------------------------------------
     | Empty states
     | ------------------------------------------------------------------ */
    'empty_state' => [
        'inherited_permissions'   => 'Nessun permesso ereditato dal ruolo',
        'additional_permissions'  => 'Nessun permesso aggiuntivo assegnato',
        'no_assigned_permissions' => 'Nessun permesso',
    ],
    /* ------------------------------------------------------------------
     | Badges (etichette/stati)
     | ------------------------------------------------------------------ */
    'badge' => [
        'previously_direct' => 'in precedenza assegnato',
        'anche_dal_ruolo' => 'dato anche dal ruolo',
        'anche_aggiuntivo' => 'anche aggiuntivo',
    ],

    'roles' => [
        'admin' => 'Amministratore',
        'collaborator' => 'Collaboratore',
        'supplier' => 'Fornitore',
        'user' => 'Utente',
    ],

    /* ------------------------------------------------------------------
     | Layout 
     | ------------------------------------------------------------------ */
    'layout' => [
        'heading_title'       => 'Gestione utenti',
        'heading_description' => 'Di seguito un elenco degli utenti registrati, ruoli, permessi e inviti',
    ],

    /* ------------------------------------------------------------------
     | Guides
     | ------------------------------------------------------------------ */
    'guides' => [
        'button'        => 'Guida',
        'users_title' => 'Utenti e Accessi',
        'users_desc'  => 'Gestisci chi ha accesso alla piattaforma e le relative anagrafiche.',
        'roles_title' => 'Ruoli e Permessi',
        'roles_desc'  => 'Definisci i livelli di autorizzazione per proteggere i dati sensibili.',
        'invites_title' => 'Inviti',
        'invites_desc'  => 'Invia e monitora gli inviti per i nuovi condòmini e fornitori.',
    ],

    // Le azioni in blocco dell'elenco (decisione 952).
    'in_blocco' => [
        'sospesi' => '{1} Sospeso :count utente.|[2,*] Sospesi :count utenti.',
        'riattivati' => '{1} Riattivato :count utente.|[2,*] Riattivati :count utenti.',
        'accesso' => '{1} Email del primo accesso mandata a :count utente.|[2,*] Email del primo accesso mandata a :count utenti.',
        'nessuna' => 'Nessun utente cambiato.',
        'escluse' => '{1} Per :count no: è già entrato, l\'accesso si rimanda dalla sua card.|[2,*] Per :count no: sono già entrati, l\'accesso si rimanda dalla loro card.',
        'rifiutate' => '{1} Per :count no: è il tuo account, l\'ultimo amministratore attivo o un account che non puoi gestire.|[2,*] Per :count no: il tuo account, l\'ultimo amministratore attivo o account che non puoi gestire.',
        'portale_spento' => '{1} Per :count no: il portale dei condòmini è spento e l\'invito a un condòmino non parte. Per mandarlo accendi il portale in Impostazioni generali.|[2,*] Per :count no: il portale dei condòmini è spento e l\'invito ai condòmini non parte. Per mandarlo accendi il portale in Impostazioni generali.',
        'csv' => [
            'file' => 'utenti.csv',
            'nome' => 'Nome e cognome',
            'email' => 'Email',
            'ruolo' => 'Ruolo',
            'stato' => 'Stato',
            'attivo' => 'Attivo',
            'sospeso' => 'Sospeso',
            'verificata' => 'Email verificata',
            'si' => 'Sì',
            'no' => 'No',
            'ultimo_accesso' => 'Ultimo accesso',
            'mai' => 'Mai entrato',
            'registrazione' => 'Data di registrazione',
            'anagrafica' => 'Anagrafica',
        ],
    ],
];
