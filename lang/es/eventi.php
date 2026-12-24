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
    'error_sposta_serie'                 => "Esta serie, movida así, ya no se repetiría del mismo modo: cámbiala desde «Editar».",
    'success_approve_event'              => "El evento de la agenda se ha aprobado correctamente.",
    'success_unapprove_event'            => "Aprobación retirada: los propietarios no verán el evento hasta que lo apruebes de nuevo.",
    'unapprove_event_not_allowed'        => "Las cuotas, las tareas y las juntas de la agenda las escribe el programa: su aprobación no se puede retirar.",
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
        'tracking_title'  => 'Activity Tracking',
        'tracking_desc'   => 'Check the completion status of various tasks and keep a history of completed operations.',
    ],

    // Le azioni in blocco dell'elenco (decisione 946).
    'in_blocco' => [
        'approvati' => '{1} :count evento aprobado.|[2,*] :count eventos aprobados.',
        'gia_approvati' => '{1} :count ya lo estaba.|[2,*] :count ya lo estaban.',
        'eliminati' => '{1} :count evento eliminado.|[2,*] :count eventos eliminados.',
        'rinvii_tolti' => '{1} A :count tarea aplazada solo se le quitó el aplazamiento: vuelve a «Por hacer».|[2,*] A :count tareas aplazadas solo se les quitó el aplazamiento: vuelven a «Por hacer».',
        'rinvii_gia_tolti' => '{1} El aplazamiento ya no está: la tarea no se ha eliminado. Recarga la página.|[2,*] Para :count tareas el aplazamiento ya no está: no se han eliminado. Recarga la página.',
        'escluse' => '{1} Para :count no: se cambia desde su tarjeta (una serie, una sesión de junta o un vencimiento de cuota).|[2,*] Para :count no: se cambian desde su tarjeta (series, sesiones de junta, vencimientos de cuotas).',
        'nessuna' => 'Ningún evento cambiado.',
        'rifiutate' => '{1} Para :count no: no tienes permiso.|[2,*] Para :count no: no tienes permiso.',
    ],

    // Le categorie dell'agenda (Coda 936).
    'categorie' => [
        'creata' => "Categoría «:nome» añadida.",
        'modificata' => "Categoría «:nome» guardada.",
        'eliminata' => "Categoría «:nome» eliminada.",
        'eliminata_e_spostati' => "{1} Categoría «:nome» eliminada: su evento está ahora en «:dove».|[2,*] Categoría «:nome» eliminada: sus :count eventos están ahora en «:dove».",
        'spostati' => "{1} Su evento ha pasado a «:dove».|[2,*] Sus :count eventos han pasado a «:dove».",
        'dove_spostare' => "{1} Tiene 1 evento: elige a qué categoría moverlo.|[2,*] Tiene :count eventos: elige a qué categoría moverlos.",
        'nome_preso' => "Ya existe una categoría con este nombre.",
        'di_serie' => "Es una categoría de serie: se cambia el color, no se elimina.",
    ],
];
