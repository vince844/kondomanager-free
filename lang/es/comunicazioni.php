<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

return [
    /* ------------------------------------------------------------------
     | Backend notifications
     | ------------------------------------------------------------------ */
    'success_create_communication'                => "The new communication has been created successfully.",
    'success_schedule_communication'              => "Comunicación programada para el :date a las :time.",
    'success_create_communication_in_moderation'  => "The new communication has been created successfully, but it requires to be approved by administrator.",
    'error_create_communication'                  => "An error occurred while creating the new communication.",
    'success_update_communication'                => "The communication has been updated successfully.",
    'error_update_communication'                  => "An error occurred while updating the communication.",
    'success_delete_communication'                => "The communication has been deleted successfully.",
    'error_delete_communication'                  => "An error occurred while deleting the communication.",
    'success_approve_communication'               => "The communication has been approved successfully.",
    'success_disapprove_communication'            => "The communication has been disapproved successfully.",
    'error_approve_communication'                 => "An error occurred while approving the communication.",
    'error_notify_new_communication'              => "The communication was created, but there was an error sending the notification.",
    'error_notify_updated_communication'          => "La comunicación se ha actualizado, pero se ha producido un error al enviar la notificación.",
    'error_notify_approved_communication'         => "The communication was approved, but there was an error sending the notification.",
    
    /* ------------------------------------------------------------------
     | Front-end strings (headings, titles, descriptions)
     | ------------------------------------------------------------------ */
    'header' => [
        'list_communications_head'          => "List of communications",
        'list_communications_title'         => "List of communications",
        'list_communications_description'   => "Below is the table with the list of all communications saved on the bulletin board",
        'new_communication_head'            => "Create new communication",
        'new_communication_title'           => "Create new communication",
        'new_communication_description'     => "Fill out the form below to submit a new communication to the bulletin board",
        'edit_communication_head'           => "Edit communication",
        'edit_communication_title'          => "Edit communication",
        'edit_communication_description'    => "Modify the details of the communication on the bulletin board",
        'view_communication_head'           => "View communication",
        'view_communication_title'          => "Communication details",
        'view_communication_description'    => "View the content and delivery information of the message.",
        'widget_communications_title'       => "Recent communications recorded",
        'widget_communications_description' => "Overview of the most recent communications",
    ],

    /* ------------------------------------------------------------------
     | Form Sections (Cards)
     | ------------------------------------------------------------------ */
    'section' => [
        'content_title'    => "Communication content",
        'content_desc'     => "Main details of the message.",
        'recipients_title' => "Recipients",
        'recipients_desc'  => "Select the buildings and residents to send the communication to.",
        'settings_title'   => "Publishing settings",
        'settings_desc'    => "Manage the status, priority, and permissions of the communication.",
    ],

    /* ------------------------------------------------------------------
     | Dialogs
     | ------------------------------------------------------------------ */
    'dialogs' => [
        'delete_communication_title'       => "Are you sure you want to delete this communication?",
        'delete_communication_description' => "This action cannot be undone. It will permanently delete the communication from the system.",
        'no_communications'                => "No communications",
        'no_communications_created'        => "No communications have been created yet",
        'no_view_permission'               => "You do not have permission to view communications!",
        'no_communications_found'          => "No communications found.",
        'change_search_criteria'           => "Please change the search criteria and try again.",
        'cancel_search'                    => "Cancel search",
        'loading_error'                    => "An error occurred while loading the communications. Please try again later.",
        'loading'                          => "Loading...",
        'try_again'                        => "Try again",
    ],

    /* ------------------------------------------------------------------
     | Table 
     | ------------------------------------------------------------------ */
    // P8 della Fase 1-bis della beta.12: lo scudo dell'approvazione nell'elenco chiede conferma dove il clic ha conseguenze.
    'shield' => [
        'unschedule_title' => '¿Quitar la aprobación?',
        'unschedule_description' => 'La comunicación está programada para el :date a las :time. Al quitar la aprobación se quita también la fecha: no saldrá, y quedará pendiente de aprobación. Si la apruebas de nuevo, sale enseguida.',
        'unschedule_confirm' => 'Quitar la aprobación',
        'publish_title' => '¿Aprobar y publicar ahora?',
        'publish_description' => 'La comunicación sale enseguida: los destinatarios la ven en el portal.',
        'publish_emails' => 'Salen los correos del aviso a los destinatarios que lo reciben.',
        'publish_confirm' => 'Aprobar y publicar',
    ],
    'table' => [
        'priority'           => 'Priority',
        'status'             => 'Status',
        'filter_by_title'    => 'Filter by title...',
        'title'              => 'Title',
        'buildings'          => 'Buildings',
        'residents'          => 'Residents',
        'visibility'         => 'Visibilidad',
        'selected'           => 'Selected',
        'loading'            => 'Loading...',
        'no_results'         => 'No results found.',
        'clear_all_filters'  => 'Reset all filters',
        'sort_asc'           => 'Ascending',
        'sort_desc'          => 'Descending',
        'approved_tooltip'   => 'Approved - click to remove approval',
        'unapproved_tooltip' => 'Not approved - click to approve',
        'actions'            => 'Actions',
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
     | Labels
     | ------------------------------------------------------------------ */
    'label' => [
        'subject'           => 'Communication subject',
        'description'       => 'Communication description',
        'visibility'        => 'Communication visibility',
        'priority'          => 'Communication priority',
        'buildings'         => 'Buildings',
        'residents'         => 'Residents',
        'comments'          => 'Permitir comentarios',
        'commenti_moderati' => 'Moderar comentarios',
        'ask_acknowledgement' => 'Solicitar confirmación de lectura',
        'featured'          => 'Featured communication',
        'notify_update'     => 'Avisar por correo a quienes ya recibieron esta comunicación',
        'private'           => 'Create as private communication',
        'administrator'     => 'Administrator',
        'none'              => 'None',
        'published'         => 'Published on board',
        'draft_hidden'      => 'Draft / Hidden',
        'interactions'      => 'Interactions',
        'comments_enabled'  => 'Comments enabled',
        'comments_disabled' => 'Comments disabled',
        // La scheda: il testo lungo, le interazioni e i destinatari (decisione 467).
        'read_more'         => 'Leer todo',
        'read_less'         => 'Leer menos',
        'in_evidenza'       => 'Destacada',
        'recipients'        => 'Destinatarios',
        'destinatari_condomini' => '{1} :count comunidad|[2,*] :count comunidades',
        'destinatari_persone'   => '{1} :count persona|[2,*] :count personas',
        'destinatari_privata'   => 'Privada, con la administración',
    ],

    /* ------------------------------------------------------------------
     | Placeholders
     | ------------------------------------------------------------------ */
    'placeholder' => [
        'subject'      => 'Enter the communication subject',
        'description'  => 'Enter the communication description',
        'visibility'   => 'Select communication visibility',
        'priority'     => 'Select communication priority',
        'buildings'    => 'Select buildings',
        'residents'    => 'Select residents',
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
        'new_communication'         => 'Create new',
        'edit_communication'        => 'Edit',
        'delete_communication'      => 'Delete',
        'save_communication'        => 'Save',
        'save'                      => 'Guardar',
        'list_communications'       => 'List',
        'show_more'                 => 'Show more',
        'show_less'                 => 'Show less',
        'view_all_communications'   => 'View all',
        'cancel'                    => 'Cancel',
        'back'                      => 'Back',
        'back_to_list'              => 'Back to list',
    ],

    /* ------------------------------------------------------------------
     | Tooltips
     | ------------------------------------------------------------------ */
    'tooltip' => [
        'visibility'  => 'Un borrador, o una comunicación pendiente de aprobación, no se muestra a los vecinos; una vez publicada y aprobada, la ven los vecinos a los que va dirigida.',
        'priority'    => 'The priority level may affect the visibility or urgency on the bulletin board.',
        'comments'    => 'When this option is selected, comments will be enabled for this communication.',
        'commenti_moderati' => 'Los comentarios escritos por los destinatarios esperan la aprobación del despacho antes de ser visibles.',
        'ask_acknowledgement' => 'Debajo del comunicado el residente encontrará el botón «Confirmo que he leído», y en la ficha verás quién ha confirmado y quién no. No tiene valor legal.',
        'ask_acknowledgement_email' => 'Al guardar se envía el correo «Comunicación por confirmar» a quienes ya la ven y aún no han confirmado. No lo recibe quien ha desactivado ese aviso.',
        'featured'    => 'Featured communications are highlighted on the bulletin board to draw more attention.',
        'notify_update' => "Envía un correo a quienes ya eran destinatarios para decirles que la comunicación ha cambiado. Déjala desactivada si estás corrigiendo una errata: quien se añada ahora la recibirá igualmente, porque para él es nueva. Mientras sea un borrador o esté pendiente de aprobación no se envía nada; cuando esté publicada y aprobada, la recibirán todos los destinatarios. Cada correo llega solo a quien ha activado ese aviso.",
        'private'     => 'Private communications can only be viewed by administrators and you.',
    ],

    /* ------------------------------------------------------------------
     | Breadcrumbs
     | ------------------------------------------------------------------ */
    'breadcrumbs' => [
        'list' => 'Communications',
        'new'  => 'New communication',
        'edit' => 'Edit communication',
        'view' => 'Communication details',
    ],

    /* ------------------------------------------------------------------
     | Guides
     | ------------------------------------------------------------------ */
    'guides' => [
        'board_title'       => 'Centralized board',
        'board_desc'        => 'Keep track of all published communications and keep the history organized by priority and status.',
        'target_title'      => 'Segmentation',
        'target_desc'       => 'Define target buildings and residents to ensure every communication reaches the right audience.',
        'delivery_title'    => 'Delivery and approval',
        'delivery_desc'     => 'Control the approval and publishing flow to keep communication consistent and secure.',
        'message_title'     => 'Drafting the Message',
        'message_desc'      => 'Draft the communication content by defining a clear subject and comprehensive explanatory text. Ensure the information is structured for maximum readability.',
        'audience_title'    => 'Selecting the Audience',
        'audience_desc'     => 'Accurately identify the target of your communication. You can send the message to entire buildings or filter specific residents for targeted and strictly confidential communications.',
        'priority_title'    => 'Settings and Priority',
        'priority_desc'     => 'Configure the message urgency level, decide whether to pin the announcement on the board, and manage interaction permissions by enabling or disabling comments.',
        'tracking_title'    => 'Lecturas',
        'tracking_desc'     => 'Para cada comunicación consulta quién ha confirmado la lectura y, si lo activas en los ajustes generales, quién la ha abierto en el portal.',
        'history_title'     => 'Complete History',
        'history_desc'      => 'Browse the archive of all past communications along with their attachments and comments.',
        'visibility_title'  => 'Visibility',
        'visibility_desc'   => 'Check the publishing status and who the message is intended for.',
        'read_title'        => 'Reading',
        'read_desc'         => 'View the details and the full content of the sent communication.',
        'urgency_title'     => 'Urgency',
        'urgency_desc'      => 'The priority level indicates how quickly it needs to be acknowledged.',
    ],

    /* ------------------------------------------------------------------
     | Pubblicazione e privacy (Coda 306)
     | ------------------------------------------------------------------ */
    'publication' => [
        'pending'   => 'Pendiente de aprobación',
        'draft'     => 'Borrador',
        'published' => 'Publicada',
        'scheduled' => 'Programada',
        'needs_approval' => 'Está pendiente de aprobación: elegir «Publicada» no basta para mostrarla a los vecinos. La verán cuando esté aprobada, con el escudo junto al título en la lista de comunicaciones.',
        'waiting_approver' => 'Está pendiente de aprobación: elegir «Publicada» no basta para mostrarla a los vecinos. La verán cuando la apruebe quien aprueba las comunicaciones.',
    ],

    'scheduling' => [
        'field_label'        => 'Fecha y hora de publicación',
        'timezone_hint'      => 'Hora de :timezone.',
        'scheduler_down'     => 'El planificador no parece estar activo: la comunicación se publicará cuando se reinicie. Verifica la configuración de cron.',
        'scheduled_for'      => 'Programada para el :date a las :time',
        'date_required'      => 'Elige la fecha y la hora de publicación.',
        'must_be_future'     => 'La fecha de publicación debe ser en el futuro.',
        'not_with_published' => 'Una comunicación publicada de inmediato no tiene una fecha de publicación programada.',
        'not_allowed'        => 'No tienes permiso para programar la publicación.',
        'needs_approval'     => 'Una comunicación pendiente de aprobación no se puede programar: primero debe ser aprobada.',
    ],

    'privacy' => [
        'private'      => 'Privada',
        'private_hint' => 'Solo la ven el autor, las personas vinculadas y el administrador',
        'recipients_required' => 'Una comunicación privada debe seguir dirigida al menos a un destinatario: sin destinatarios solo la vería quien la escribió, además del administrador.',
    ],
    'settings' => [
        'comments_title'              => 'Configuración de comentarios',
        'comments_dialog_description' => 'Configura los comentarios para este comunicado.',
        'can_comment'                 => 'Permitir comentarios',
        'commenti_moderati'           => 'Moderar comentarios',
    ],
    'readings' => [
        'title'                       => 'Lecturas',
        'no_legal_value'              => 'Es información para la administración: no tiene valor legal.',
        'how_to_enable'               => 'No se registra nada para este comunicado. Para saber quién lo ha leído, solicita la confirmación de lectura al editar, o activa «Registrar cuando un comunicado se abre en el portal» en los ajustes generales.',
        'summary_opened'              => 'Abierto por :count de :total',
        'summary_acknowledged'        => 'Confirmada la lectura por :count de :total',
        'summary_no_access'           => 'Sin acceso al portal: :count',
        'status_no_access'            => 'Sin acceso al portal',
        'status_not_opened'           => 'No abierto',
        'status_not_acknowledged'     => 'No ha confirmado',
        'status_opened'               => 'Abierto el :date a las :time',
        'status_acknowledged'         => 'Lectura confirmada el :date a las :time',
        'filter_missing'              => 'Quién falta',
        'nobody_missing'              => 'No falta nadie.',
        'no_recipients'               => 'Sin destinatarios: las lecturas se contabilizan a partir de la publicación del comunicado.',
        'tracking_off_note'           => 'El registro de aperturas está desactivado: aquí se muestran las registradas anteriormente.',
        'page'                        => 'Página :page de :pages',
        'previous'                    => 'Anterior',
        'next'                        => 'Siguiente',
        'list_opened'                 => 'Aperturas: :count',
        'list_acknowledged'           => 'Confirmaciones de lectura: :count',
        'portal_opened'               => 'La administración puede ver que abriste este comunicado el :date a las :time.',
        'confirm_hint'                => 'La administración solicita confirmar que has leído este comunicado.',
        'confirm_button'              => 'Confirmo que he leído',
        'confirmed_on'                => 'Has confirmado la lectura el :date a las :time.',
    ],

    // Le azioni in blocco dell'elenco (decisione 946).
    'in_blocco' => [
        'approvate' => '{1} :count comunicación aprobada y publicada: los correos del aviso salen como desde la tarjeta.|[2,*] :count comunicaciones aprobadas y publicadas: los correos del aviso salen como desde la tarjeta.',
        'gia_approvate' => '{1} :count ya lo estaba.|[2,*] :count ya lo estaban.',
        'in_evidenza' => '{1} :count comunicación destacada.|[2,*] :count comunicaciones destacadas.',
        'tolte_evidenza' => '{1} :count comunicación ya no destacada.|[2,*] :count comunicaciones ya no destacadas.',
        'eliminate' => '{1} :count comunicación eliminada.|[2,*] :count comunicaciones eliminadas.',
        'nessuna' => 'Ninguna comunicación cambiada.',
        'rifiutate' => '{1} Para :count no: no tienes permiso.|[2,*] Para :count no: no tienes permiso.',
    ],
];
