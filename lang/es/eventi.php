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
    'success_approve_event'              => "El evento de la agenda se ha aprobado correctamente.",
    'error_approve_event'                => "Se ha producido un error al aprobar el evento de la agenda.",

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
        'reminders_desc'  => 'Avoid delays and penalties by monitoring due dates and scheduling interventions ahead of time.',
        'tracking_title'  => 'Activity Tracking',
        'tracking_desc'   => 'Check the completion status of various tasks and keep a history of completed operations.',
    ]

];