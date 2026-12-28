<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

return [
    // Settings
    'manage_general_settings'   => "Non hai permessi sufficienti per gestire le impostazioni generali!",
    // Communications
    'create_communication'      => "Non hai permessi sufficienti per creare una comunicazione in bacheca!",
    'approve_communication'     => "Non hai permessi sufficienti per approvare una comunicazione in bacheca!",
    'view_communications'       => "Non hai permessi sufficienti per visualizzare le comunicazioni in bacheca!",
    'view_communication'        => 'Non hai permessi sufficienti per visualizzare questa comunicazione in bacheca!',
    'edit_communications'       => 'Non hai permessi sufficienti per modificare le comunicazioni in bacheca!',
    'delete_communications'     => 'Non hai permessi sufficienti per eliminare le comunicazioni in bacheca!',
    // Tickets
    'view_tickets'              => "Non hai permessi sufficienti per visualizzare le segnalazioni guasto!",
    'view_ticket'               => "Non hai permessi sufficienti per visualizzare questa segnalazione guasto!",
    'approve_ticket'            => "Non hai permessi sufficienti per approvare questa segnalazione guasto!",
    'create_ticket'             => "Non hai permessi sufficienti per creare una segnalazione guasto!",
    'edit_tickets'              => 'Non hai permessi sufficienti per modificare le segnalazioni!',
    'delete_tickets'            => 'Non hai permessi sufficienti per eliminare le segnalazioni!',
    'assign_ticket'             => 'Non hai permessi sufficienti per assegnare questa segnalazione guasto!',
    // Buildings
    'view_buildings'            => "Non hai permessi sufficienti per visualizzare i condomini!",
    'create_building'           => "Non hai permessi sufficienti per creare un nuovo condominio!",
    'edit_building'             => "Non hai permessi sufficienti per modificare il condominio!",
    'delete_building'           => "Non hai permessi sufficienti per eliminare il condominio!",
    // Users
    'view_users'                => "Non hai permessi sufficienti per visualizzare gli utenti!",
    'create_users'              => "Non hai permessi sufficienti per creare nuovi utenti!",
    'edit_users'                => "Non hai permessi sufficienti per modificare gli utenti!",
    'delete_users'              => "Non hai permessi sufficienti per eliminare gli utenti!",
    'suspend_users'             => "Non hai permessi sufficienti per sospendere gli utenti!",
    'users_self_action'         => "Non puoi sospendere o eliminare il tuo stesso account.",
    'users_self_reinvite'       => "Non puoi inviare di nuovo l'accesso al tuo stesso account: la password si cambia nelle impostazioni, in «Password».",
    'users_self_unverify'       => "Non puoi togliere la verifica dell'email al tuo stesso account.",
    'users_last_admin'          => "Questo è l'ultimo amministratore attivo: senza, nessuno potrebbe più governare l'installazione.",
    'users_last_admin_self'     => "Sei l'ultimo amministratore attivo: senza il tuo account nessuno potrebbe più governare l'installazione. Per eliminarlo serve prima un altro amministratore attivo.",
    'users_privileged_target'   => 'Questo account lo gestisce solo un amministratore: ha un ruolo diverso da «utente» e «fornitore», o permessi aggiuntivi che tu non hai.',
    'users_own_from_profile'    => 'Il tuo account da qui lo gestisce solo un amministratore: nome ed email si cambiano nelle impostazioni, in «Profilo», e la password in «Password».',
    'users_revoke_not_owned'    => 'Non puoi togliere un permesso che tu stesso non hai.',
    // Roles
    'view_roles'                => 'I ruoli li gestisce solo un amministratore.',
    'create_roles'              => 'Solo un amministratore può creare un ruolo.',
    'edit_roles'                => 'Solo un amministratore può modificare un ruolo.',
    'delete_roles'              => 'Solo un amministratore può eliminare un ruolo.',
    // Permissions
    'view_permissions'          => "Non hai permessi sufficienti per visualizzare i permessi!",
    // Archive documents
    'view_archive_documents'    => "Non hai permessi sufficienti per visualizzare i documenti in archivio!",
    'create_archive_documents'  => "Non hai permessi sufficienti per creare documenti in archivio!",
    'approve_archive_documents' => "Non hai permessi sufficienti per approvare un documento in archivio!",
    'delete_archive_documents'  => "Non hai permessi sufficienti per eliminare un documento in archivio!",
    'edit_archive_documents'    => "Non hai permessi sufficienti per modificare un documento in archivio!",
    // Events
    'view_events'               => "Non hai permessi sufficienti per visualizzare le scadenze in agenda!",
    'create_events'             => "Non hai permessi sufficienti per creare una scadenza in agenda!",
    'delete_events'             => 'Non hai permessi sufficienti per eliminare la scadenza in agenda!',
    'edit_events'               => "Non hai permessi sufficienti per modificare la scadenza in agenda!",
    'approve_events'            => "Non hai permessi sufficienti per approvare una scadenza in agenda!",
    'report_payment_events'     => "Non puoi segnalare il pagamento di questa scadenza!",

    // Coda 1122: la segnalazione bloccata dallo studio, a chi non ha il pannello.
    'ticket_locked_comments'    => 'La segnalazione è bloccata dallo studio: non si possono scrivere commenti.',
    'ticket_locked_attachments' => 'La segnalazione è bloccata dallo studio: gli allegati non si possono aggiungere, rinominare o eliminare.',
    'ticket_locked_edit'        => 'La segnalazione è bloccata dallo studio: non si può modificare.',
    'ticket_locked_comment_edit' => 'La segnalazione è bloccata dallo studio: i commenti già scritti non si possono modificare.',
    'ticket_locked_comment_delete' => 'La segnalazione è bloccata dallo studio: i commenti già scritti non si possono eliminare.',
    'ticket_locked_delete'      => 'La segnalazione è bloccata dallo studio: non si può eliminare.',

];