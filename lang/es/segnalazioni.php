<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

return [
    /* ------------------------------------------------------------------
     | Backend notifications
     | ------------------------------------------------------------------ */
    'success_create_ticket'               => "The new fault ticket has been created successfully.",
    'success_create_ticket_in_moderation' => "The new fault ticket has been created successfully, but it requires administrator approval.",
    'error_create_ticket'                 => "An error occurred while creating the fault ticket.",
    'success_update_ticket'               => "The fault ticket has been updated successfully.",
    'error_update_ticket'                 => "An error occurred while updating the fault ticket.",
    'success_delete_ticket'               => "The fault ticket has been deleted successfully.",
    'error_delete_ticket'                 => "An error occurred while deleting the fault ticket.",
    'success_approve_ticket'              => "The fault ticket has been approved successfully.",
    'error_approve_ticket'                => "An error occurred while approving the fault ticket.",
    'success_unapprove_ticket'            => "The fault ticket has been successfully placed in moderation.",
    'error_unapprove_ticket'              => "An error occurred while trying to place the fault ticket in moderation.",
    'error_notify_approved_ticket'        => "The fault ticket was approved, but an error occurred while sending the notification.",
    'error_notify_updated_ticket' => "La incidencia se ha actualizado, pero se ha producido un error al enviar la notificación.",
    'success_lock_ticket'                 => "The fault ticket has been locked successfully.",
    'error_lock_ticket'                   => "An error occurred while trying to lock the fault ticket.",
    'success_unlock_ticket'               => "The fault ticket has been unlocked successfully.",
    'error_unlock_ticket'                 => "An error occurred while trying to unlock the fault ticket.",

    /* ------------------------------------------------------------------
     | Front-end strings (headings, titles, descriptions)
     | ------------------------------------------------------------------ */
    'header' => [
        'list_tickets_head'          => "List of fault tickets",
        'list_tickets_title'         => "List of fault tickets",
        'list_tickets_description'   => "Below is the table with the list of all registered fault tickets",
        'new_ticket_head'            => "Create fault ticket",
        'new_ticket_title'           => "Create fault ticket",
        'new_ticket_description'     => "Fill out the form below to create a new fault ticket",
        'view_ticket_head'           => "View fault ticket",
        'view_ticket_title'          => "Ticket details",
        'view_ticket_description'    => "Below are the details and status of the fault ticket",
        'edit_ticket_head'           => "Edit fault ticket",
        'edit_ticket_title'          => "Edit fault ticket",
        'edit_ticket_description'    => "Fill out the form below to edit the fault ticket",
        'widget_tickets_title'       => "Recent fault tickets",
        'widget_tickets_description' => "List of the most recently submitted fault tickets",
    ],

    /* ------------------------------------------------------------------
     | Form Sections (Cards)
     | ------------------------------------------------------------------ */
    'section' => [
        'content_title'    => "Ticket details",
        'content_desc'     => "Enter the information regarding the problem to be reported.",
        'location_title'   => "Recipients",
        'location_desc'    => "Indicate the building and the residents linked to this ticket.",
        'settings_title'   => "Operational management",
        'settings_desc'    => "Set the processing status, priority, and visibility of the ticket.",
    ],

    /* ------------------------------------------------------------------
     | View Details (Sidebar)
     | ------------------------------------------------------------------ */
    'details' => [
        'card_title'        => "Operational details",
        'priority_level'    => "Priority Level",
        'visibility_status' => "Visibility Status",
        'current_status'    => "Processing Status",
        'published'         => "Published",
        'draft'             => "Draft / Hidden",
        'interactions'      => "Interactions",
        'comments_enabled'  => "Comments enabled",
        'comments_disabled' => "Comments disabled",
        'admin_sender'      => "Administrator",
        'locked'            => 'Locked',
        'unlocked'          => 'Open',
    ],

    /* ------------------------------------------------------------------
     | Dialogs
     | ------------------------------------------------------------------ */
    'dialogs' => [
        'delete_ticket_title'       => "Are you sure you want to delete this ticket?",
        'delete_ticket_description' => "This action cannot be undone. It will delete the ticket and all data associated with it.",
        'no_tickets'                => "No fault tickets",
        'no_tickets_created'        => "No fault tickets have been created yet",
        'no_view_permission'        => "You do not have sufficient permissions to view the tickets!",
        'no_tickets_found'          => "No fault tickets found.",
        'change_search_criteria'    => "Please change the search criteria and try again.",
        'cancel_search'             => "Cancel search",
        'loading_error'             => "An error occurred while loading the fault tickets. Please try again later.",
        'loading'                   => "Loading...",
        'try_again'                 => "Try again",
    ],

    /* ------------------------------------------------------------------
     | Stats
     | ------------------------------------------------------------------ */
    'stats' => [
        'low_priority'    => "Low priority",
        'medium_priority' => "Medium priority",
        'high_priority'   => "High priority",
        'urgent_priority' => "Urgent priority",
        'open_tickets'    => "Open tickets",
    ],

    /* ------------------------------------------------------------------
     | Table
     | ------------------------------------------------------------------ */
    'table' => [
        'priority'           => 'Priority',
        'status'             => 'Status',
        'filter_by_title'    => 'Filter by title...',
        'title'              => 'Title',
        'buildings'          => 'Buildings',
        'residents'          => 'Residents',
        'visibility'         => 'Visibility',
        'approved_tooltip'   => 'Approved - click to remove approval',
        'unapproved_tooltip' => 'Not approved - click to approve',
        'clear_all_filters'  => 'Reset all filters',
        'sort_asc'           => 'Ascending',
        'sort_desc'          => 'Descending',
        'loading'            => 'Loading...',
        'no_results'         => 'No results found.',
        'selected'           => 'Selected',
        'actions'            => 'Actions',
    ],

    /* ------------------------------------------------------------------
     | Status
     | ------------------------------------------------------------------ */
    'status' => [
        'open'        => 'Open',
        'in_progress' => 'In progress',
        'closed'      => 'Closed',
    ],

    /* ------------------------------------------------------------------
     | Priority
     | ------------------------------------------------------------------ */
    'priority' => [
        'low'    => 'Low',
        'medium' => 'Medium',
        'high'   => 'High',
        'urgent' => 'Urgent',
    ],

    /* ------------------------------------------------------------------
     | Visibility
     | ------------------------------------------------------------------ */
    'visibility' => [
        'public'     => 'Public',
        'private'    => 'Private',
        'created_on' => 'Created on',
        'sent_on_by' => 'Sent :date by :name',
    ],

    /* ------------------------------------------------------------------
     | Actions
     | ------------------------------------------------------------------ */
    'actions' => [
        'new_ticket'       => 'Create ticket',
        'edit_ticket'      => 'Edit',
        'delete_ticket'    => 'Delete',
        'save_ticket'      => 'Save',
        'save'             => 'Guardar',
        'list_tickets'     => 'List',
        'lock_ticket'      => 'Lock',
        'unlock_ticket'    => 'Unlock',
        'view_all_tickets' => 'View all',
        'show_more'        => 'Show more',
        'show_less'        => 'Show less',
        'cancel'           => 'Cancel',
        'approve'          => 'Aprobar',
        'back'             => 'Back',
        'back_to_list'     => "Back to list",
    ],

    /* ------------------------------------------------------------------
     | Labels
     | ------------------------------------------------------------------ */
    'label' => [
        'approval'           => 'Aprobación',
        'notify_update' => "Avisar por correo a quienes siguen esta incidencia",
        'object'             => 'Ticket subject',
        'description'        => 'Ticket description',
        'visibility'         => 'Ticket visibility',
        'priority'           => 'Ticket priority',
        'status'             => 'Ticket status',
        'publication_status' => 'Publication status',
        'published'          => 'Published',
        'draft'              => 'Draft',
        'building'           => 'Building',
        'resident'           => 'Resident',
        'comments'           => 'Allow comments',
        'commenti_moderati'  => 'Comentarios en moderación',
        'featured'           => 'Featured ticket',
        'private'            => 'Create ticket as private',
        'no_priority'        => 'None',
        'no_status'          => 'None',
    ],

    /* ------------------------------------------------------------------
     | Placeholders
     | ------------------------------------------------------------------ */
    'placeholder' => [
        'object'      => 'Enter the ticket subject',
        'description' => 'Enter the ticket description',
        'visibility'  => 'Select visibility',
        'priority'    => 'Select priority',
        'status'      => 'Select status',
        'building'    => 'Select building',
        'resident'    => 'Select resident',
    ],

    /* ------------------------------------------------------------------
     | Tooltips
     | ------------------------------------------------------------------ */
    'tooltip' => [
        'assigned_to' => 'Quién en el despacho gestiona la incidencia. Recibe un correo electrónico cuando se la asignas, si ha activado el aviso «Aviso de avería asignado».',
        'approval'    => 'Una incidencia se ve en el portal cuando está publicada y aprobada. Cuando la apruebas, quien la escribió recibe un correo, si lo ha activado entre sus avisos.',
        'notify_update' => "Envía un correo a quienes ya eran destinatarios para decirles que la incidencia ha cambiado. Déjala desactivada si estás corrigiendo una errata: quien se añada ahora la recibirá igualmente, porque para él es nueva. Mientras sea un borrador o esté pendiente de aprobación no se envía nada; cuando esté publicada y aprobada, la recibirán todos los destinatarios. Cada correo llega solo a quien ha activado ese aviso.",
        'visibility' => 'Un borrador, o una incidencia pendiente de aprobación, no se muestra a los vecinos; una vez publicada y aprobada, la ven los vecinos a los que va dirigida.',
        'priority'   => 'Set the priority level for this ticket to help administrators manage it accordingly.',
        'status'     => 'Set the current status of the ticket to track progress.',
        'comments'   => 'Allow users to add comments to this ticket.',
        'commenti_moderati' => 'Los comentarios escritos por los usuarios esperarán la aprobación del despacho antes de publicarse.',
        'featured'   => 'The ticket will be featured and will always appear at the top of the ticket list.',
        'private'    => 'Private tickets can only be viewed by administrators and you.',
    ],

    /* ------------------------------------------------------------------
     | Breadcrumbs
     | ------------------------------------------------------------------ */
    'breadcrumbs' => [
        'list' => 'Tickets',
        'new'  => 'New ticket',
        'edit' => 'Edit ticket',
        'view' => 'Ticket details',
    ],

    /* ------------------------------------------------------------------
     | Guides
     | ------------------------------------------------------------------ */
    'guides' => [
        'reports_title'    => 'Centralized log',
        'reports_desc'     => 'View all fault tickets in one place, with status and priority always up to date.',
        'workflow_title'   => 'Operational workflow',
        'workflow_desc'    => 'Follow the entire cycle of the fault, from opening to resolution and closure.',
        'control_title'    => 'Control and priority',
        'control_desc'     => 'Prioritize critical emergencies and manage technical interventions with clear and trackable criteria.',
        'management_title' => 'Fault Management',
        'management_desc'  => 'Collect and centralize tickets for a smooth transition to future maintenance interventions.',
        'priority_title'   => 'Urgency Filter',
        'priority_desc'    => 'Identify critical emergencies at a glance (broken pipes, hazards) and separate them from routine maintenance.',
        'resolution_title' => 'Intervention Status',
        'resolution_desc'  => 'Track the progress of the resolution to keep residents constantly updated on the work.',
        'issue_title'      => 'Fault Details',
        'issue_desc'       => 'Provide a clear and complete description of the problem encountered to facilitate the future classification of the intervention.',
        'location_title'   => 'Context and Involved Parties',
        'location_desc'    => 'Accurately indicate the affected building and associate the residents\' records to facilitate communication and inspections.',
        'settings_title'   => 'Operational Parameters',
        'settings_desc'    => 'Define the level of urgency, update the processing status of the file, and adjust the visibility permissions on the bulletin board.',
    ],

    'approval' => [
        'approved' => 'Aprobada',
        'pending'  => 'Por aprobar',
    ],

    /* ------------------------------------------------------------------
     | Pubblicazione e privacy (Code 304 e 306)
     | ------------------------------------------------------------------ */
    'publication' => [
        'pending'   => 'Pendiente de aprobación',
        'draft'     => 'Borrador',
        'published' => 'Publicada',
        'needs_approval' => 'Aún no está aprobada: los vecinos no la ven.',
        'waiting_approver' => 'Aún no está aprobada: los vecinos no la ven. Debe aprobarla quien aprueba las incidencias.',
    ],

    'privacy' => [
        'private'                 => 'Privada',
        'private_hint'            => 'Solo la ven el autor, las personas vinculadas y el administrador',
        'guide_title'             => 'Quién la ve',
        'guide_private'           => 'Esta incidencia es privada: solo la ven quien la abrió, las personas a las que va dirigida y el administrador.',
        'guide_not_private'       => 'Esta incidencia no es privada: la ven los vecinos a los que va dirigida (toda la comunidad, si no va dirigida a nadie en concreto) y el administrador.',
        'guide_private_pending'   => 'Esta incidencia es privada. Por ahora no la ve nadie más, aparte del administrador: las personas a las que va dirigida la verán cuando esté publicada y aprobada.',
        'guide_not_private_pending' => 'Esta incidencia no es privada. Por ahora no la ve nadie más, aparte del administrador: la verán los vecinos a los que va dirigida (toda la comunidad, si no va dirigida a nadie en concreto) cuando esté publicada y aprobada.',
        'make_public'             => 'Hacer pública',
        'make_public_title'       => '¿Hacer pública la incidencia?',
        'make_public_description' => 'La verán todos los vecinos de :condominio, con el nombre de :autore, y quienes no la veían recibirán el aviso de una nueva incidencia. :autore recibirá un aviso. No hay ningún comando para volver a hacerla privada.',
        'make_public_description_pending' => 'La verán todos los vecinos de :condominio, con el nombre de :autore, cuando esté publicada y aprobada: ahora no lo está. :autore recibirá un aviso. No hay ningún comando para volver a hacerla privada.',
        'make_public_author_loses_access' => 'Después, :autore ya no la verá en el portal: no figura entre los vecinos de :condominio.',
        'make_public_confirm'     => 'Hacer pública',
        'already_public'          => 'La incidencia ya es pública.',
        'success_make_public'     => 'La incidencia ahora es pública.',
        'success_make_public_pending' => 'La incidencia ya no es privada: la verán todos los vecinos cuando esté publicada y aprobada.',
        'error_make_public'       => 'No se ha podido hacer pública la incidencia.',
        'error_notify_author'     => 'La incidencia ya no es privada, pero el aviso al autor no se ha enviado.',
        'error_notify_residents'  => 'La incidencia ya no es privada, pero el aviso a los vecinos que no la veían no se ha enviado.',
        'error_notify_both'       => 'La incidencia ya no es privada, pero no se han enviado ni el aviso al autor ni el de los vecinos que no la veían.',
        'residents_required'      => 'Una incidencia privada debe seguir dirigida al menos a un residente. Para hacerla visible a toda la comunidad, usa «Hacer pública» en la ficha de la incidencia.',
        'residents_required_ask_approver' => 'Una incidencia privada debe seguir dirigida al menos a un residente. Para hacerla visible a toda la comunidad, puede hacerla pública quien aprueba las incidencias.',
    ],
    'settings' => [
        'comments_title'              => 'Configuración de comentarios',
        'comments_dialog_description' => 'Configura los comentarios para esta incidencia.',
        'can_comment'                 => 'Permitir comentarios',
        'commenti_moderati'           => 'Comentarios en moderación',
    ],

    'assignment' => [
        'label' => 'Asignada a',
        'none' => 'Nadie',
        'placeholder' => 'Elige a quién asignarla',
        'assign_to_me' => 'Asignar a mí',
        'assigned' => 'Aviso asignado a :name.',
        'unassigned' => 'Asignación quitada.',
        'not_assignable' => 'Esta persona no puede recibir avisos: no tiene acceso al panel, no puede ver los avisos, o está suspendida.',
        // P6 della Fase 1-bis della beta.12: la persona scelta cancellata mentre la scheda era aperta.
        'not_found' => 'La persona elegida ya no existe: recarga la página y elige de nuevo a quién asignar el aviso.',
        'assigned_by' => 'Asignada por :user el :date a las :time',
        'assigned_on' => 'Asignada el :date a las :time',
        'inactive' => ':name ya no puede seguir este aviso: asígnalo a otra persona.',
        'inactive_short' => 'Ya no está activo',
        'followed_by' => 'Seguida por :name',
        'filter_mine' => 'A mí',
        'filter_nobody' => 'A nadie',
    ],
    // Coda 671: acciones rápidas de la ficha (decisiones 466 y 487).
    'quick' => [
        'change_status' => 'Cambiar el estado de trabajo',
        'change_priority' => 'Cambiar el nivel de prioridad',
        'close_title' => '¿Cerrar la incidencia?',
        'close_description' => 'La incidencia pasa a «Cerrada» y su tarea sale de «Por hacer»; si la reabres, vuelve. No se envía ningún correo.',
        'close_confirm' => 'Cerrar la incidencia',
        // P6 della Fase 1-bis della beta.12: i rifiuti del valore veloce, con le parole della pagina.
        'invalid_status' => 'Elige un estado de la lista: abierto, en curso o cerrado.',
        'invalid_priority' => 'Elige una prioridad de la lista: baja, media, alta o urgente.',
        'one_at_a_time' => 'Cambia una cosa cada vez: el estado o la prioridad.',
        'nothing_chosen' => 'Elige el estado o la prioridad.',
    ],
    // Acciones en bloque de la lista (decisiones 941 y 943): las mismas reglas y avisos de la ficha, una incidencia cada vez.
    'in_blocco' => [
        'valori' => [
            'aperta' => 'Abierta',
            'in lavorazione' => 'En curso',
            'chiusa' => 'Cerrada',
            'bassa' => 'Baja',
            'media' => 'Media',
            'alta' => 'Alta',
            'urgente' => 'Urgente',
        ],
        'stato' => '{1} Estado «:valore» para :count incidencia.|[2,*] Estado «:valore» para :count incidencias.',
        'priorita' => '{1} Prioridad «:valore» para :count incidencia.|[2,*] Prioridad «:valore» para :count incidencias.',
        'nessuna_email' => 'Como en la ficha, no se envía ningún correo.',
        'assegnate' => '{1} :count incidencia asignada a :nome. Los avisos salen como en la ficha.|[2,*] :count incidencias asignadas a :nome. Los avisos salen como en la ficha.',
        'senza_assegnazione' => '{1} Asignación quitada a :count incidencia. Los avisos salen como en la ficha.|[2,*] Asignación quitada a :count incidencias. Los avisos salen como en la ficha.',
        'approvate' => '{1} :count incidencia aprobada y publicada. Los avisos salen como en la ficha.|[2,*] :count incidencias aprobadas y publicadas. Los avisos salen como en la ficha.',
        'approvate_portale_spento' => '{1} :count incidencia aprobada. El portal de los vecinos está apagado: no está publicada, en el portal solo la ve quien la escribió y no sale ningún correo.|[2,*] :count incidencias aprobadas. El portal de los vecinos está apagado: no están publicadas, en el portal cada una la ve solo quien la escribió y no sale ningún correo.',
        'gia_approvate' => '{1} :count ya lo estaba.|[2,*] :count ya lo estaban.',
        'in_evidenza' => '{1} :count incidencia destacada.|[2,*] :count incidencias destacadas.',
        'tolte_evidenza' => '{1} :count incidencia ya no destacada.|[2,*] :count incidencias ya no destacadas.',
        'eliminate' => '{1} :count incidencia eliminada.|[2,*] :count incidencias eliminadas.',
        'nessuna' => 'Ninguna incidencia cambiada.',
        'rifiutate' => '{1} Para :count no: no tienes permiso.|[2,*] Para :count no: no tienes permiso.',
    ],
];
