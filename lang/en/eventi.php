<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

return [

    /* ------------------------------------------------------------------
     | Backend notifications
     | ------------------------------------------------------------------ */
    'success_create_event'                => "The new agenda event has been created successfully.",
    'success_create_event_in_moderation'  => "The new agenda event has been created successfully, but it requires approval by the administrator.",
    'error_create_event'                  => "An error occurred while creating the new agenda event.",
    'success_delete_event'                => "The agenda event has been deleted successfully.",
    'success_update_event'                => "The agenda event has been updated successfully.",
    'error_update_event'                  => "An error occurred while updating the agenda event.",
    'error_sposta_serie'                 => "This series, moved like this, would no longer repeat in the same way: change it from «Edit».",
    'success_approve_event'              => "The agenda event has been approved successfully.",
    'success_unapprove_event'            => "Approval removed: owners will not see the event until you approve it again.",
    'unapprove_event_not_allowed'        => "Instalments, tasks and meetings in the calendar are written by the program: their approval cannot be removed.",
    'error_approve_event'                => "An error occurred while approving the agenda event.",

    /* ------------------------------------------------------------------
     | Front-end strings
     | ------------------------------------------------------------------ */
    'header' => [
        'list_events_head'        => "Agenda deadlines list",
        'list_events_title'       => "List of upcoming agenda deadlines",
        'list_events_description' => "Below is the table with the list of all upcoming deadlines in the condominium agenda.",
    ],

    /* ------------------------------------------------------------------
     | Guides
     | ------------------------------------------------------------------ */
    'guides' => [
        'calendar_title'  => 'Planning',
        'calendar_desc'   => 'View all tax, contractual, and maintenance deadlines for the condominium in one place.',
        'reminders_title' => 'Deadline Alerts',
        'tracking_title'  => 'Activity Tracking',
        'tracking_desc'   => 'Check the completion status of various tasks and keep a history of completed operations.',
    ],

    // Le azioni in blocco dell'elenco (decisione 946).
    'in_blocco' => [
        'approvati' => '{1} :count event approved.|[2,*] :count events approved.',
        'gia_approvati' => '{1} :count already was.|[2,*] :count already were.',
        'eliminati' => '{1} :count event deleted.|[2,*] :count events deleted.',
        'rinvii_tolti' => '{1} For :count postponed task only the postponement was removed: it is back in «To do».|[2,*] For :count postponed tasks only the postponement was removed: they are back in «To do».',
        'rinvii_gia_tolti' => '{1} The postponement is no longer there: the task was not deleted. Reload the page.|[2,*] For :count tasks the postponement is no longer there: they were not deleted. Reload the page.',
        'escluse' => '{1} Not for :count: it is changed from its own card (a series, a meeting session or an instalment deadline).|[2,*] Not for :count: they are changed from their own card (series, meeting sessions, instalment deadlines).',
        'nessuna' => 'No event changed.',
        'rifiutate' => '{1} Not for :count: you do not have permission.|[2,*] Not for :count: you do not have permission.',
    ],

    // Le categorie dell'agenda (Coda 936).
    'categorie' => [
        'creata' => "Category “:nome” added.",
        'modificata' => "Category “:nome” saved.",
        'eliminata' => "Category “:nome” deleted.",
        'eliminata_e_spostati' => "{1} Category “:nome” deleted: its event is now in “:dove”.|[2,*] Category “:nome” deleted: its :count events are now in “:dove”.",
        'spostati' => "{1} Its event moved to “:dove”.|[2,*] Its :count events moved to “:dove”.",
        'dove_spostare' => "{1} It has 1 event: choose the category to move it to.|[2,*] It has :count events: choose the category to move them to.",
        'nome_preso' => "There is already a category with this name.",
        'di_serie' => "This is a built-in category: you can change its colour, not delete it.",
    ],
];
