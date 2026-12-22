<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

return [
    // Notification for new registered users (RegisteredUserNotification)
    'new_user_registered' => [
        'subject'   => 'New user registered',
        'greeting'  => 'Hello :name',
        'line_1'    => 'A new user has registered on the portal. After they confirm their email address, they will be able to access the private area.',
        'line_2'    => 'Make sure to associate the profile with one or more buildings if you want the user to be able to view their data.',
        'action'    => 'Access the portal',
    ],
    
    // Reset password (CustomResetPasswordNotification)
    'reset_password' => [
        'subject'   => 'Password Reset Notification',
        'greeting'  => 'Hello!',
        'line_1'    => 'You are receiving this email because we received a password reset request for your account.',
        'action'    => 'Reset Password',
        'line_2'    => 'This reset link will expire in :count minutes.',
        'line_3'    => 'If you did not request a password reset, please ignore this email.',
    ],
    
    // Email verification (CustomVerifyEmailNotification)
    'verify_email' => [
        'subject'   => 'Verify Email Address',
        'greeting'  => 'Hello',
        'line_1'    => 'Please click the button below to verify your email address.',
        'action'    => 'Verify Email Address',
        'line_2'    => 'If you did not create an account, please ignore this email.',
    ],
    
    // User invitation (InviteUserNotification)
    'invite_user' => [
        'subject'   => 'Welcome to :appName',
        'line_1'    => 'The condominium administrator has invited you to register your online account.',
        'action'    => 'Register now',
        'line_2'    => 'This invitation will expire in three days.',
        'expired'   => 'This invitation has expired. Ask the administrator to send you a new one.',
        'already_used' => 'This invitation has already been used. Log in with your account.',
        'account_exists' => 'An account with this email already exists: log in, or reset your password if you do not remember it.',
    ],
    
    // New user created by admin (NewUserEmailNotification)
    'new_user_created' => [
        'subject'   => 'Welcome to :appName',
        'greeting'  => 'Hello :name,',
        'line_1'    => 'The condominium administrator has created your profile. Click the following link to set your password.',
        'action'    => 'Set password',
        'line_2'    => 'This link will expire in three days.',
        'password_already_set' => 'Your password has already been set. Please log in with your credentials.',
        'password_set' => 'Your password is set. You can now log in.',
        'link_expired' => 'The invitation link has expired or is no longer valid. Please contact the administrator to receive a new invitation.',
    ],

    // Communication pending approval (ApproveComunicazioneNotification)
    'approve_communication' => [
        'subject'   => 'New communication pending approval',
        'greeting'  => 'Hello :name',
        'line_1'    => 'User :user has created a new communication on the condominium notice board.',
        'line_2'    => 'The communication is pending approval because the user who submitted it does not have sufficient permissions to publish it.',
        'object'    => 'Subject',
        'priority'  => 'Priority',
        'action'    => 'View communication',
    ],

    // Communication approved (ApprovedComunicazioneNotification)
    'approved_communication' => [
        'subject'   => 'Communication approved',
        'greeting'  => 'Hello :name',
        'line_1'    => 'User :user has approved the communication on the condominium notice board.',
        'object'    => 'Subject',
        'priority'  => 'Priority',
        'action'    => 'View communication',
    ],

    'scheduled_communication_published' => [
        'subject'   => 'Communication published: :title',
        'line_1'    => 'The communication ":title", scheduled for :date at :time, has been published.',
        'line_late' => 'It was published late, on :date at :time: at the chosen time the scheduler was not active.',
        'action'    => 'View communication',
    ],

    // New communication published (NewComunicazioneNotification)
    'new_communication' => [
        'subject'   => 'New communication on the notice board',
        'greeting'  => 'Hello :name',
        'line_1'    => 'User :user has created a new communication on the condominium notice board.',
        'object'    => 'Subject',
        'priority'  => 'Priority',
        'action'    => 'View communication',
    ],

    // A new communication that asks for a read confirmation (1.13.0-beta.5, step 12): sent instead of `new_communication`.
    'communication_to_confirm' => [
        'subject'   => 'Communication to confirm',
        'greeting'  => 'Hello :name',
        'line_1'    => 'User :user has published a communication on the condominium notice board and asks you to confirm you have read it.',
        // Chiesta dopo la pubblicazione (Coda 1251).
        'line_1_gia_in_bacheca' => 'User :user asks you to confirm you have read a communication that is already on the condominium notice board.',
        'object'    => 'Subject',
        'priority'  => 'Priority',
        'line_2'    => 'Open the communication and press «I confirm I have read it».',
        'action'    => 'Open the communication',
    ],

    // The outcome of a bank transfer reported from the portal (1.13.0-beta.5, step 12).
    'transfer_reviewed' => [
        'subject_registrato' => 'Your bank transfer has been recorded',
        'subject_rifiutato'  => 'The bank transfer you reported was not found',
        'greeting'           => 'Hello :name',
        'line_registrato'    => 'The office has recorded the bank transfer you reported for «:rata».',
        'line_rifiutato'     => 'The office could not find the bank transfer you reported for «:rata».',
        'motivo'             => 'Reason',
        'line_di_nuovo'      => 'Once you have made the transfer, you can report it again from the portal calendar.',
        // The «Use the credit» request: not a bank transfer.
        'subject_registrato_credito' => 'The office has used your credit',
        'subject_rifiutato_credito'  => 'The office has not used your credit',
        'line_registrato_credito'    => 'The office has used your credit for «:rata».',
        'line_rifiutato_credito'     => 'The office has not used your credit for «:rata».',
        'line_di_nuovo_credito'      => 'You can ask again from «My position» in the portal.',
        'action'             => 'Open the calendar',
    ],

    // Document approved (ApprovedDocumentoNotification)
    'approved_document' => [
        'subject'     => 'Document approved',
        'greeting'    => 'Hello :name',
        'line_1'      => 'User :user has approved the document in the condominium archive.',
        'title'       => 'Title',
        'description' => 'Description',
        'action'      => 'View documents',
    ],

    // Document approval (ApproveDocumentoNotification)
    'approve_document' => [
        'subject'     => 'New document pending approval',
        'greeting'    => 'Hello :name',
        'line_1'      => 'User :user has created a new document in the condominium archive.',
        // Il documento tornato da approvare per un file nuovo cambiato dal portale (19/12/2026).
        'subject_file' => 'Document pending approval again: the file has changed',
        'line_1_file' => 'User :user changed the file of a document in the archive that was already approved: it is waiting for approval again.',
        'line_2'      => 'The document is waiting for approval because the user who submitted it does not have sufficient permissions to publish it.',
        'title'       => 'Title',
        'description' => 'Description',
        'action'      => 'View documents',
    ],

    // New document published (NewDocumentoNotification)
    'new_document' => [
        'subject'     => 'New document in the archive',
        'greeting'    => 'Hello :name',
        'line_1'      => 'User :user has published a new document in the condominium archive.',
        'title'       => 'Title',
        'description' => 'Description',
        'action'      => 'View documents',
    ],

    // Report approved (ApprovedSegnalazioneNotification)
    'approved_ticket' => [
        'subject'     => 'New fault report approved',
        'greeting'    => 'Hello :name',
        'line_1'      => 'User :user has approved the fault report.',
        'object'      => 'Subject',
        'priority'    => 'Priority',
        'action'      => 'View report',
    ],

    // Segnalazione privata resa pubblica (SegnalazioneResaPubblicaNotification)
    'ticket_made_public' => [
        'subject'  => 'Your report is now public',
        'subject_pending' => 'Your report is no longer private',
        'greeting' => 'Hello :name',
        'line_1'   => ':user has made your report public.',
        'line_1_pending' => ':user has decided that your report is no longer private.',
        'object'   => 'Subject',
        'line_2'   => 'All the residents of :condominio can now see it, with your name.',
        'line_2_pending' => 'All the residents of :condominio will see it, with your name, once it is published and approved.',
        'action'   => 'View report',
    ],

    // Why an email to the author has no button to the page (PulsanteSoloSeLaApre)
    'author_cannot_open' => [
        'outside_building' => 'You can no longer see it in the portal: you are not listed among the residents of :condominio.',
        'no_permission'    => 'You cannot see it in the portal: your account does not have permission to open it.',
        'not_published'    => 'You cannot see it in the portal: it is not published and approved at the moment.',
        'not_addressed'    => 'You can no longer see it in the portal: it is no longer addressed to you.',
        'no_anagrafica'    => 'You cannot see it in the portal: your account is not linked to a resident record. To use the portal, sign in and fill in your details.',
    ],

    // Ticket approval (ApproveSegnalazioneNotification)
    'approve_ticket' => [
        'subject'     => 'New ticket pending approval',
        'greeting'    => 'Hello :name',
        'line_1'      => 'User :user has created a new fault ticket for the condominium.',
        'line_2'      => 'The ticket is waiting for approval because the user who submitted it does not have sufficient permissions to publish it.',
        'object'      => 'Subject',
        'priority'    => 'Priority',
        'status'      => 'Status',
        'action'      => 'View ticket',
    ],

    // New ticket (NewSegnalazioneNotification)
    'new_ticket' => [
        'subject'     => 'New fault ticket',
        'greeting'    => 'Hello :name',
        'line_1'      => 'User :user has created a new fault ticket.',
        'object'      => 'Subject',
        'priority'    => 'Priority',
        'status'      => 'Status',
        'action'      => 'View ticket',
    ],

    // New comment
    'new_ticket_comment' => [
        'subject'  => 'New comment on: :entity',
        'greeting' => 'Hello :name',
        'line_1'   => ':user has left a new comment:',
        'action'   => 'View the report',
        'line_2'   => 'You are receiving this email because you are involved in this report.',
    ],

    // Approved comment
    'approved_ticket_comment' => [
        'subject' => 'Your comment has been approved',
        'line_1'  => 'Your comment on the :entity has been approved and published.',
        'action'  => 'View the report',
    ],

    // Pending comment
    'pending_ticket_comment' => [
        'subject' => 'New comment pending approval on «:title»',
        'line_1'  => ':user wrote a comment on ":title" that requires approval.',
        'line_2'  => 'Log in to approve or reject the comment.',
        'action'  => 'View the report',
    ],

    'edited_pending_ticket_comment' => [
        'subject' => 'Edited comment pending approval',
        'line_1'  => ':user has edited a comment on the report ":title":',
        'line_2'  => 'Log in to approve or reject the comment.',
        'action'  => 'View the report',
    ],

    // Deleted comment
    // La parola con cui i due avvisi del commento nascosto o eliminato chiamano l'elemento (con l'articolo, dove la lingua lo chiede).
    'comment_entity' => [
        'ticket'        => 'report',
        'communication' => 'announcement',
    ],

    'hidden_ticket_comment' => [
        'subject' => 'One of your comments has been hidden',
        'subject_pending' => 'One of your comments has not been published',
        'line_1'  => 'Your comment of :data on the :entity has been hidden by the administrator of the condominium: others can no longer see it.',
        'line_1_pending' => 'Your comment of :data on the :entity was not approved by the administrator of the condominium and has not been published.',
        'action'  => 'View report',
    ],

    'deleted_ticket_comment' => [
        'subject'        => 'One of your comments has been deleted',
        'subject_pending' => 'One of your comments has not been published',
        'line_1'         => 'Your comment of :data on the :entity has been deleted by the administrator of the condominium.',
        'line_1_pending' => 'Your comment of :data on the :entity was not approved and has been deleted by the administrator of the condominium.',
        'started'        => 'The comment began like this: «:inizio»',
        'action'         => 'View report',
    ],

    // Communication comments
    'new_communication_comment' => [
        'subject'  => 'New comment on: :entity',
        'greeting' => 'Hello :name',
        'line_1'   => ':user has left a new comment:',
        'action'   => 'View the communication',
        'line_2'   => 'You are receiving this email because you are involved in this communication.',
    ],

    'approved_communication_comment' => [
        'subject' => 'Your comment has been approved',
        'line_1'  => 'Your comment on the :entity has been approved and published.',
        'action'  => 'View communication',
    ],

    'pending_communication_comment' => [
        'subject' => 'New comment pending approval on «:title»',
        'line_1'  => ':user wrote a comment on ":title" that requires approval.',
        'line_2'  => 'Log in to approve or reject the comment.',
        'action'  => 'View communication',
    ],

    'edited_pending_communication_comment' => [
        'subject' => 'Edited comment pending approval',
        'line_1'  => ':user has edited a comment on the communication ":title":',
        'line_2'  => 'Log in to approve or reject the comment.',
        'action'  => 'View communication',
    ],

    'hidden_communication_comment' => [
        'subject' => 'One of your comments has been hidden',
        'subject_pending' => 'One of your comments has not been published',
        'line_1'  => 'Your comment of :data on the :entity has been hidden by the administrator of the condominium: others can no longer see it.',
        'line_1_pending' => 'Your comment of :data on the :entity was not approved by the administrator of the condominium and has not been published.',
        'action'  => 'View announcement',
    ],

    'deleted_communication_comment' => [
        'subject'        => 'One of your comments has been deleted',
        'subject_pending' => 'One of your comments has not been published',
        'line_1'         => 'Your comment of :data on the :entity has been deleted by the administrator of the condominium.',
        'line_1_pending' => 'Your comment of :data on the :entity was not approved and has been deleted by the administrator of the condominium.',
        'started'        => 'The comment began like this: «:inizio»',
        'action'         => 'View announcement',
    ],

    // Common strings for all notifications
    'common' => [
        'regards'             => 'Best regards',
        'trouble_with_button' => 'If you\'re having trouble clicking the ":actionText" button, copy and paste the URL below into your browser:',
        'no_reply'            => 'Please do not reply to this email.',
        'auto_generated'      => 'This is an automatically generated email.',
    ],

    // ─── Update notices (beta.64) ──────────────────────────────────────────────
    'updated_communication' => [
        'subject'   => 'Notice board communication updated',
        'greeting'  => 'Hello :name',
        'line_1'    => 'The communication was updated by :user.',
        'object'    => 'Subject',
        'priority'  => 'Priority',
        'action'    => 'View communication',
    ],

    'updated_ticket' => [
        'subject'   => 'Maintenance ticket updated',
        'greeting'  => 'Hello :name',
        'line_1'    => 'The ticket was updated by :user.',
        'object'    => 'Subject',
        'status'    => 'Status',
        'action'    => 'View ticket',
    ],

    'updated_document' => [
        'subject'     => 'Archive document updated',
        'greeting'    => 'Hello :name',
        'line_1'      => "The document was updated by :user in the building's archive.",
        'title'       => 'Title',
        'description' => 'Description',
        'action'      => 'View documents',
    ],

    // ─── Security alerts to the account holder (Coda 267) ──────────────────────
    'security_alert' => [
        'greeting' => 'Hello :name,',
        'autore'   => 'The change was made by :autore.',
        'sempre'   => 'This alert is sent for every change to the security of your account and cannot be turned off.',
        'password_cambiata' => [
            'subject'   => 'Your account password has been changed',
            'line_1'    => 'On :data at :ora the password of your :appName account was changed.',
            'consiglio' => 'If you did not make this change, reset your password right away with «Password dimenticata?» on the login page and tell the administrator.',
        ],
        'password_reimpostata' => [
            'subject'   => 'Your account password has been reset',
            'line_1'    => 'On :data at :ora the password of your :appName account was reset with the «Password dimenticata?» link.',
            'consiglio' => 'If you did not make this change, reset your password right away with «Password dimenticata?» on the login page and tell the administrator.',
        ],
        'email_cambiata' => [
            'subject'   => 'The email address of your account has been changed',
            'line_1'    => 'On :data at :ora the email address of your :appName account was changed to :email. From now on the new address is used to log in, and password reset links are sent there.',
            'consiglio' => 'If you did not ask for this change, contact the administrator right away.',
        ],
        'due_fattori_attivata' => [
            'subject'   => 'Two-factor authentication turned on',
            'line_1'    => 'On :data at :ora two-factor authentication was turned on for your :appName account.',
            'consiglio' => 'If you did not make this change, change your password right away and tell the administrator.',
        ],
        'due_fattori_disattivata' => [
            'subject'   => 'Two-factor authentication turned off',
            'line_1'    => 'On :data at :ora two-factor authentication was turned off for your :appName account: the password alone is now enough to log in.',
            'consiglio' => 'If you did not make this change, change your password right away, turn two-factor authentication back on and tell the administrator.',
        ],
        'codici_rigenerati' => [
            'subject'   => 'New recovery codes',
            'line_1'    => 'On :data at :ora new two-factor recovery codes were generated for your :appName account: the previous ones no longer work.',
            'consiglio' => 'If you did not make this change, change your password right away and tell the administrator.',
        ],
        'accesso_da_dispositivo_nuovo' => [
            'subject'   => "New sign-in to your account",
            'line_1'    => "On :data at :ora someone signed in to your account on :appName from a device we did not know: :dispositivo.",
            'consiglio' => "If it was you, there is nothing to do. Otherwise change your password right away and tell the administrator.",
            'cookie'    => "If you use private browsing, or your browser deletes cookies, this alert arrives at every sign-in.",
        ],
        'indirizzo' => "The network address was :indirizzo.",
        'dispositivo' => ":browser on :sistema",
        'dispositivo_sconosciuto' => "a browser we do not recognise",
    ],

    'errore_avvisato' => [

        'subject' => 'Error :codice: :nome reported it',

        'line_1' => ':nome (:ruolo) reported an error on :quando.',

        'line_codice' => 'The error code: :codice.',

        'line_pagina' => 'The page: :pagina.',

        'action' => 'Open the error',

        'line_dettaglio' => 'The details, the note and the report are in the «Errori» tab of the settings: they are not in this email.',

    ],

    'assigned_ticket' => [
        'subject' => 'Ticket assigned to you: :title',
        'line_1' => ':user assigned you the ticket ":title" (:building).',
        'action' => 'View ticket',
    ],
    'unassigned_ticket' => [
        'subject' => 'Ticket no longer assigned to you: :title',
        'line_1' => ':user assigned the ticket ":title", which you were following, to :name.',
        'line_1_nobody' => ':user unassigned the ticket ":title", which you were following.',
        'line_1_self' => ':user took over the ticket ":title", which you were following.',
        'action' => 'View ticket',
    ],
    // The proxy given from the portal (1.13.0-beta.5, stage 15, decision 1541): the email to the proxy holder and to the office, with the proxy attached.
    'delega_portale' => [
        'delegato' => [
            'subject' => ':delegante has given you their proxy for the meeting',
            'greeting' => 'Dear :nome,',
            'line_data' => ':delegante has given you their proxy for :assemblea, :punti.',
            'line_allegata' => 'The proxy is attached: bring it with you to the meeting, printed or on your phone.',
            'line_cambia' => 'If the proxy changes or is revoked, we will write to you again.',
            'subject_revocata' => 'The proxy from :delegante is no longer valid',
            'line_revocata' => 'The proxy :delegante had given you for :assemblea is no longer valid: you do not represent them at the meeting.',
            'action' => 'Open the meeting',
        ],
        'studio' => [
            'subject' => 'Proxy from the portal: :delegante to :delegato',
            'line_data' => ':delegante has given their proxy from the portal to :delegato for :assemblea, :punti, :firma.',
            'firma_accesso' => 'signed with their login',
            'firma_mano' => 'signed by hand (the file is attached)',
            'line_valida' => 'It is among the proxies received for the meeting, counted for the one-fifth limit.',
            'line_da_decidere' => 'It exceeds the one-fifth limit: the chair decides when the meeting opens.',
            'line_rifiutata' => 'It was not accepted: :motivo',
            'line_email_si' => 'The email with the proxy has also been sent to :delegato.',
            'line_email_no' => ':delegato did not receive the email: the person giving the proxy will tell them.',
            // Il delegato con l'account che ha spento «Aggiornamento delega» (decisione 1554 (2)).
            'line_email_portale' => ':delegato has chosen not to receive proxy emails: they will find it on the portal, under «You also represent».',
            // La delega oltre il quinto da decidere dal presidente non parte al delegato (tappa 16, dopo la decisione 1554).
            'line_email_da_decidere' => 'The email with the proxy was not sent to :delegato, because the proxy is awaiting the chair\'s decision.',
            'subject_revocata' => 'Proxy revoked from the portal: :delegante',
            'line_revocata' => ':delegante has revoked from the portal the proxy to :delegato for :assemblea.',
            'action' => 'Open the meeting',
        ],
        'tutti_i_punti' => 'for all items',
        'il_punto' => 'for item :punti',
        'i_punti' => 'for items :punti',
        'assemblea' => 'the :tipo meeting of :condominio on :giorno',
        // Il :tipo di «assemblea» nella lingua dell'email (tappa 16, dopo la decisione 1554).
        'tipi' => [
            'ordinaria' => 'ordinary',
            'straordinaria' => 'extraordinary',
        ],
    ],
    // The two portal emails about meetings (1.13.0-beta.5, step 16, decision 1554 (3)): «New meeting on the portal» when the office shows the meeting to
    // those convened, «Minutes published» when it publishes the recorded copy on the portal; the first time only.
    'assemblee_portale' => [
        'nuova' => [
            'subject' => 'New meeting on the portal: :condominio, :giorno',
            'greeting' => 'Hello :name',
            'line_1' => 'The office has put the :tipo meeting of :condominio on :giorno on the residents\' portal.',
            'line_pagina' => 'On the meeting page you will find the dates, the place and the agenda items you are convened for.',
            'line_delega' => 'If you cannot attend, you can give your proxy from there.',
            'line_convocazione' => 'This email is only a notice: the official meeting notice is valid only if it arrives by certified email, registered mail, fax or by hand.',
            'action' => 'Open the meeting',
        ],
        'verbale' => [
            'subject' => 'Minutes published: :condominio, meeting of :giorno',
            'greeting' => 'Hello :name',
            'line_1' => 'The office has published on the residents\' portal the minutes of the :tipo meeting of :condominio on :giorno.',
            'line_pagina' => 'On the meeting page you will find the recorded copy, the outcome of each item and how you took part.',
            'action' => 'Open the meeting',
        ],
        'tipi' => [
            'ordinaria' => 'ordinary',
            'straordinaria' => 'extraordinary',
        ],
    ],
];
