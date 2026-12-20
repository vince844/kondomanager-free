<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// Le richieste del condòmino allo studio dal profilo del portale (1.13.0-beta.5, tappa 11; decisioni 709 e 1480): le risposte del server e le email. Le parole delle pagine stanno in `portale.php`.
return [
    'eliminazione' => [
        'duplicata' => 'You have already asked to delete your account: the office will reply by email.',
        'mandata' => 'Request sent: the office will reply by email.',
        'annullata' => 'Request cancelled: your account stays as it is.',
    ],
    'correzione' => [
        'mandata' => 'Request sent: the office will update your details after checking them.',
        'annullata' => 'Correction request cancelled.',
    ],
    'compito' => [
        'fatto_rifiutato' => 'This task has no «Done»: the account is deleted from the user list with «Delete»; to reply without deleting it choose «No longer needed» and write the reason, which the person receives by email.',
    ],
    'campi' => [
        'convocazioni' => 'PEC or address for meeting notices',
        'rate' => 'Email for instalments and receipts',
        'indirizzo' => 'Home address',
        'telefono' => 'Phone or mobile',
        'anagrafica' => 'Personal details or units',
        'altro' => 'Other',
    ],
    'riepilogo' => [
        'convocazioni' => 'Meeting notices: :valore',
        'rate' => 'Instalment email: :valore',
        'telefono' => 'Phone: :valore',
    ],
    'studio' => [
        'subject_eliminazione' => 'Request to delete an account: :nome',
        'subject_correzione' => 'Request to correct details: :nome',
        'line_eliminazione' => ':nome (:email) asked on :giorno to delete their portal account.',
        'line_correzione' => ':nome (:email) asked on :giorno to correct their details: :campi.',
        'line_palazzo' => 'The building: :palazzo.',
        'line_riepilogo' => 'What they wrote: :riepilogo',
        'come_eliminazione' => 'Delete the account from the user list with «Delete», or reply with «No longer needed» and the reason: the person receives the reply by email.',
        'come_correzione' => 'Update the personal record and mark the task as done, or reply with «No longer needed» and the reason.',
        'action' => 'Open «To do»',
    ],
    'persona' => [
        'subject_eliminata' => 'Your account has been deleted',
        'line_eliminata' => 'The office has deleted your portal account, as you asked on :giorno.',
        'line_dati' => 'Your details in the building stay with the office, which keeps them for its management.',
        'subject_risposta' => 'Your request to delete your account',
        'line_risposta' => 'The office has replied to the request to delete your account that you sent on :giorno, and has not deleted it.',
        'line_motivo' => 'The reason: «:motivo»',
        'line_entra' => 'You can keep signing in to the portal as usual.',
    ],
];
