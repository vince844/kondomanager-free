<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Enums\NotificationType;
use App\Enums\Permission;

return [
    'types' => [
        'common' => [
            NotificationType::NEW_COMMUNICATION->value => [
                'label'       => 'Nuova comunicazione bacheca',
                'description' => 'Ricevi una notifica quando viene creata una nuova comunicazione',
                'permission'  => Permission::VIEW_COMUNICAZIONI,
            ],
            NotificationType::APPROVED_COMMUNICATION->value => [
                'label'       => 'Comunicazione bacheca approvata',
                'description' => 'Ricevi una notifica quando viene approvata la comunicazione da te inviata',
                'permission'  => Permission::VIEW_COMUNICAZIONI
            ],
            // ⚠️ Aggiunta nella beta.64, e **separata da «nuova» di proposito**: prima l'avviso di
            // modifica viaggiava sulla preferenza delle comunicazioni nuove, quindi chi voleva
            // sapere delle nuove riceveva anche gli aggiornamenti senza poter scegliere. Sono due
            // cose diverse — una è un fatto nuovo, l'altra una correzione a qualcosa che hai già
            // letto — e chi riceve deve poterle distinguere.
            NotificationType::UPDATED_COMMUNICATION->value => [
                'label'       => 'Comunicazione bacheca aggiornata',
                'description' => 'Ricevi una notifica quando una comunicazione che hai già ricevuto viene modificata',
                'permission'  => Permission::VIEW_COMUNICAZIONI,
            ],
            NotificationType::SCHEDULED_COMMUNICATION_PUBLISHED->value => [
                'label'       => 'Comunicazione programmata pubblicata',
                'description' => 'Ricevi una conferma quando una comunicazione che hai programmato viene pubblicata',
                'permission'  => Permission::PUBLISH_COMUNICAZIONI,
            ],
            NotificationType::NEW_TICKET->value => [
                'label'       => 'Nuova segnalazione guasto',
                'description' => 'Ricevi una notifica quando viene creata una nuova segnalazione guasto',
                'permission'  => Permission::VIEW_SEGNALAZIONI
            ],
            NotificationType::APPROVED_TICKET->value => [
                'label'       => 'Segnalazione guasto approvata',
                'description' => 'Ricevi una notifica quando viene approvata la segnalazione guasto da te inviata',
                'permission'  => Permission::VIEW_SEGNALAZIONI
            ],
            NotificationType::UPDATED_TICKET->value => [
                'label'       => 'Segnalazione guasto aggiornata',
                'description' => 'Ricevi una notifica quando una segnalazione guasto che segui viene modificata',
                'permission'  => Permission::VIEW_SEGNALAZIONI,
            ],
            NotificationType::TICKET_ASSIGNED->value => [
                'label'       => 'Segnalazione guasto assegnata',
                'description' => 'Ricevi una notifica quando una segnalazione guasto ti viene assegnata, o non è più assegnata a te',
                'permission'  => Permission::ACCESS_ADMIN_PANEL,
            ],
            NotificationType::NEW_ARCHIVE_DOCUMENT->value => [
                'label'       => 'Nuovo documento in archivio',
                'description' => 'Ricevi una notifica quando viene pubblicato un nuovo documento in archivio',
                'permission'  => Permission::VIEW_ARCHIVE_DOCUMENTS,
            ],
            NotificationType::APPROVED_ARCHIVE_DOCUMENT->value => [
                'label'       => 'Documento in archivio approvato',
                'description' => 'Ricevi una notifica quando viene approvato un documento in archivio da te inviato',
                'permission'  => Permission::VIEW_ARCHIVE_DOCUMENTS
            ],
            NotificationType::UPDATED_ARCHIVE_DOCUMENT->value => [
                'label'       => 'Documento in archivio aggiornato',
                'description' => 'Ricevi una notifica quando un documento che hai già ricevuto viene modificato',
                'permission'  => Permission::VIEW_ARCHIVE_DOCUMENTS,
            ],
            NotificationType::NEW_COMMENT->value => [
                'label'       => 'Nuovo commento (segnalazioni)',
                'description' => 'Ricevi una notifica quando viene aggiunto un commento a una segnalazione a cui partecipi',
                'permission'  => Permission::COMMENT_SEGNALAZIONI
            ],
            NotificationType::COMMENT_APPROVED->value => [
                'label'       => 'Commento approvato (segnalazioni)',
                'description' => 'Ricevi una notifica quando un tuo commento a una segnalazione viene approvato',
                'permission'  => Permission::COMMENT_SEGNALAZIONI
            ],
            NotificationType::COMMENT_HIDDEN->value => [
                'label'       => 'Commento nascosto (segnalazioni)',
                'description' => 'Ricevi una notifica quando un tuo commento a una segnalazione viene nascosto',
                'permission'  => Permission::COMMENT_SEGNALAZIONI
            ],
            NotificationType::COMMENT_REMOVED->value => [
                'label'       => 'Commento eliminato (segnalazioni)',
                'description' => 'Ricevi una notifica quando un tuo commento a una segnalazione viene eliminato da un altro',
                'permission'  => Permission::COMMENT_SEGNALAZIONI
            ],
            NotificationType::NEW_COMMUNICATION_COMMENT->value => [
                'label'       => 'Nuovo commento (comunicazioni)',
                'description' => 'Ricevi una notifica quando viene aggiunto un commento a una comunicazione che ricevi',
                'permission'  => Permission::COMMENT_COMUNICAZIONI,
            ],
            NotificationType::COMMUNICATION_COMMENT_APPROVED->value => [
                'label'       => 'Commento approvato (comunicazioni)',
                'description' => 'Ricevi una notifica quando un tuo commento a una comunicazione viene approvato',
                'permission'  => Permission::COMMENT_COMUNICAZIONI,
            ],
            NotificationType::COMMUNICATION_COMMENT_HIDDEN->value => [
                'label'       => 'Commento nascosto (comunicazioni)',
                'description' => 'Ricevi una notifica quando un tuo commento a una comunicazione viene nascosto',
                'permission'  => Permission::COMMENT_COMUNICAZIONI,
            ],
            NotificationType::COMMUNICATION_COMMENT_REMOVED->value => [
                'label'       => 'Commento eliminato (comunicazioni)',
                'description' => 'Ricevi una notifica quando un tuo commento a una comunicazione viene eliminato da un altro',
                'permission'  => Permission::COMMENT_COMUNICAZIONI,
            ],
            NotificationType::NEW_ATTACHMENT->value => [
                'label'       => 'Nuovo allegato',
                'description' => 'Ricevi una notifica quando viene aggiunto un allegato a una segnalazione a cui partecipi',
                'permission'  => Permission::CREATE_ATTACHMENTS_SEGNALAZIONI,
            ],
            NotificationType::ATTACHMENT_APPROVED->value => [
                'label'       => 'Allegato approvato',
                'description' => 'Ricevi una notifica quando un tuo allegato in attesa viene approvato',
                // Coda 683 (3): l'allegato può essere di una segnalazione o di una comunicazione; basta uno dei due permessi.
                'permission'  => [Permission::CREATE_ATTACHMENTS_SEGNALAZIONI, Permission::CREATE_ATTACHMENTS_COMUNICAZIONI],
            ],
            NotificationType::ATTACHMENT_DELETED->value => [
                'label'       => 'Allegato eliminato',
                'description' => 'Ricevi una notifica quando un tuo allegato viene eliminato',
                'permission'  => [Permission::CREATE_ATTACHMENTS_SEGNALAZIONI, Permission::CREATE_ATTACHMENTS_COMUNICAZIONI],
            ],
        ],
        'admin' => [
            NotificationType::NEW_USER->value => [
                'label'       => 'Nuovo utente registrato',
                'description' => 'Ricevi una notifica quando un nuovo utente si registra',
                'permission'  => Permission::VIEW_USERS,
                // Decisione 884 (2): l'avviso va solo agli amministratori, quindi la voce è solo loro: il permesso da solo non basta.
                'solo_amministratori' => true,
            ],
            NotificationType::COMMENT_UNDER_MODERATION->value => [
                'label'       => 'Commento da moderare (segnalazioni)',
                'description' => 'Ricevi una notifica quando un nuovo commento a una segnalazione richiede la tua approvazione',
                'permission'  => Permission::APPROVE_COMMENTS_SEGNALAZIONI,
            ],
            NotificationType::COMMENT_EDITED_UNDER_MODERATION->value => [
                'label'       => 'Commento modificato da moderare (segnalazioni)',
                'description' => 'Ricevi una notifica quando un commento modificato a una segnalazione richiede la tua approvazione',
                'permission'  => Permission::APPROVE_COMMENTS_SEGNALAZIONI,
            ],
            NotificationType::COMMUNICATION_COMMENT_UNDER_MODERATION->value => [
                'label'       => 'Commento da moderare (comunicazioni)',
                'description' => 'Ricevi una notifica quando un nuovo commento a una comunicazione richiede la tua approvazione',
                'permission'  => Permission::APPROVE_COMMENTS_COMUNICAZIONI,
            ],
            NotificationType::COMMUNICATION_COMMENT_EDITED_UNDER_MODERATION->value => [
                'label'       => 'Commento modificato da moderare (comunicazioni)',
                'description' => 'Ricevi una notifica quando un commento modificato a una comunicazione richiede la tua approvazione',
                'permission'  => Permission::APPROVE_COMMENTS_COMUNICAZIONI,
            ],
            NotificationType::ATTACHMENT_UNDER_MODERATION->value => [
                'label'       => 'Allegato da moderare',
                'description' => 'Ricevi una notifica quando un nuovo allegato richiede la tua approvazione',
                // Coda 683 (3): chi approva gli allegati delle segnalazioni o quelli delle comunicazioni (l'email parte solo per il tipo che approva).
                'permission'  => [Permission::APPROVE_ATTACHMENTS_SEGNALAZIONI, Permission::APPROVE_ATTACHMENTS_COMUNICAZIONI],
            ],
            // 1.12.0-beta.14 (decisione 701): l'email dell'avviso di un errore, a chi governa l'installazione e la scheda «Errori». Spenta di serie
            // (`2026_11_22_200100_seed_preferenza_notifica_errore_avvisato`); senza il permesso la voce non si vede e l'email non parte.
            NotificationType::ERROR_REPORTED->value => [
                'label'       => 'Errore avvisato',
                'description' => 'Ricevi un\'email quando un condòmino o un collaboratore ti avvisa di un errore dalla pagina d\'errore',
                'permission'  => Permission::MANAGE_GENERAL_SETTINGS,
            ],
        ],

        // Gli avvisi del portale (1.13.0-beta.5, tappa 11, decisioni 1477–1479). Li governa la pagina «Avvisi per email» del profilo del condòmino
        // (`App\Support\Portale\AvvisiDelPortale`), non la pagina dello studio, che legge solo i due gruppi sopra.
        // - `predefinito`: senza una scelta salvata l'avviso è acceso (le quattro voci dell'essenziale: la conferma, la risposta dello studio, la
        //   delega, il bonifico). Gli altri tipi, sopra e sotto, senza riga sono spenti, come prima. A portale spento il predefinito non vale per
        //   l'invio: parte solo ciò che la persona ha acceso lei (`App\Support\Notifiche\PreferenzeDegliAvvisi`).
        // - `eredita`: senza una riga di questo tipo vale la riga salvata del tipo da cui nasce. Chi aveva spento «nuovo commento» (segnalazioni)
        //   non riceve le risposte dello studio, chi aveva spento «nuova comunicazione» non riceve le richieste di conferma: chi ha già scelto resta
        //   com'è (1479).
        // Partono tutti dalla 1.13.0-beta.5. «Lo studio risponde», «Comunicazione da confermare» e «Bonifico rivisto» dalle tappe 11 e 12. «Delega»
        // è l'email al condòmino delegato quando un altro gli dà dal portale una delega che vale (non oltre il quinto, non da decidere dal presidente)
        // e quando non vale più (decisione 1541): dalla tappa 16 parte solo con questa voce accesa (1554 (2)). Allo studio parte sempre, all'altra
        // persona di cui chi delega scrive l'indirizzo senza voce (`App\Support\Portale\AssembleeDelPortale`). «Assemblea nel portale» e «Verbale»
        // dalla tappa 16 (1554 (3)).
        'portale' => [
            NotificationType::COMMUNICATION_TO_CONFIRM->value => [
                'label'       => 'Comunicazione da confermare',
                'description' => 'Ricevi un\'email quando lo studio ti chiede di confermare di aver letto una comunicazione',
                'permission'  => Permission::VIEW_COMUNICAZIONI,
                'predefinito' => true,
                'eredita'     => NotificationType::NEW_COMMUNICATION->value,
            ],
            NotificationType::NEW_COMMENT_FROM_STUDIO->value => [
                'label'       => 'Lo studio risponde',
                'description' => 'Ricevi un\'email quando lo studio commenta una segnalazione che segui',
                'permission'  => Permission::COMMENT_SEGNALAZIONI,
                'predefinito' => true,
                'eredita'     => NotificationType::NEW_COMMENT->value,
            ],
            NotificationType::MEETING_IN_PORTAL->value => [
                'label'       => 'Assemblea nel portale',
                'description' => 'Ricevi un\'email quando lo studio mette nel portale un\'assemblea a cui sei convocato, la prima volta che la vedi',
            ],
            NotificationType::MEETING_PROXY->value => [
                'label'       => 'Delega',
                'description' => 'Ricevi un\'email quando un condòmino ti dà la delega per un\'assemblea, con la delega allegata, e quando la revoca o la dà a un altro',
                'predefinito' => true,
            ],
            NotificationType::MEETING_MINUTES->value => [
                'label'       => 'Verbale',
                'description' => 'Ricevi un\'email quando lo studio pubblica nel portale la copia registrata del verbale di un\'assemblea a cui sei convocato',
            ],
            NotificationType::TRANSFER_REVIEWED->value => [
                'label'       => 'Bonifico rivisto',
                'description' => 'Ricevi un\'email quando lo studio registra o rifiuta il bonifico che hai segnalato',
                'predefinito' => true,
            ],
        ],
    ],
];

