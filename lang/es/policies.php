<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

return [
    // Settings
    'manage_general_settings'   => "You don't have sufficient permissions to manage general settings.",
    // Communications
    'create_communication'      => "You don't have sufficient permissions to create a new communication.",
    'approve_communication'     => "You don't have sufficient permissions to approve a communication",
    'view_communications'       => "You don't have sufficient permissions to view communications.",
    'view_communication'        => "You don't have sufficient permissions to view this communication.",
    'edit_communications'       => "You don't have sufficient permissions to edit communications.",
    'delete_communications'     => "You don't have sufficient permissions to delete communications.",
    // Tickets
    'view_tickets'              => "You don't have sufficient permissions to view tickets.",
    'view_ticket'               => "You don't have sufficient permissions to view this ticket.",
    'approve_ticket'            => "You don't have sufficient permissions to approve a ticket",
    'create_ticket'             => "You don't have sufficient permissions to create a new ticket.",
    'edit_tickets'              => "You don't have sufficient permissions to edit tickets.",
    'delete_tickets'            => "You don't have sufficient permissions to delete tickets.",
    'assign_ticket'             => '¡No tienes permisos suficientes para asignar este aviso de avería!',
    // Buildings
    'view_buildings'            => "You don't have sufficient permissions to view buildings.",
    'create_building'           => "You don't have sufficient permissions to create a new building.",
    'edit_building'             => "You don't have sufficient permissions to edit the building.",
    'delete_building'           => "You don't have sufficient permissions to delete the building.",
    // Users
    'view_users'                => "You don't have sufficient permissions to view users.",
    'create_users'              => "You don't have sufficient permissions to create users.",
    'edit_users'                => "You don't have sufficient permissions to edit users.",
    'delete_users'              => "You don't have sufficient permissions to delete users.",
    'suspend_users'             => "No tienes permisos suficientes para suspender usuarios.",
    'users_self_action'         => "No puedes suspender ni eliminar tu propia cuenta.",
    'users_self_reinvite'       => "No puedes reinvitar tu propia cuenta: la contraseña se cambia en la configuración, en «Password».",
    'users_self_unverify'       => "No puedes quitar la verificación del correo a tu propia cuenta.",
    'users_last_admin'          => "Este es el último administrador activo: sin esa cuenta nadie podría gestionar la instalación.",
    'users_last_admin_self'     => "Eres el último administrador activo: sin tu cuenta nadie podría gestionar la instalación. Para eliminarla, primero hace falta otro administrador activo.",
    'users_privileged_target'   => 'Solo un administrador gestiona esta cuenta: tiene un rol distinto de «utente» y «fornitore», o permisos adicionales que tú no tienes.',
    'users_own_from_profile'    => 'Solo un administrador gestiona tu cuenta desde aquí: el nombre y el correo se cambian en la configuración, en «Profile», y la contraseña en «Password».',
    'users_revoke_not_owned'    => 'No puedes quitar un permiso que tú mismo no tienes.',
    // Roles
    'view_roles'                => 'Los roles los gestiona solo un administrador.',
    'create_roles'              => 'Solo un administrador puede crear un rol.',
    'edit_roles'                => 'Solo un administrador puede modificar un rol.',
    'delete_roles'              => 'Solo un administrador puede eliminar un rol.',
    // Permissions
    'view_permissions'          => "You don't have sufficient permissions to view permissions.",
    // Archive documents
    'view_archive_documents'    => "You don't have sufficient permissions to view archived documents.",
    'create_archive_documents'  => "You don't have sufficient permissions to create archive documents.",
    'approve_archive_documents' => "You don't have sufficient permissions to approve an archive document.",
    'delete_archive_documents'  => "You don't have sufficient permissions to delete an archive document.",
    'edit_archive_documents'    => "You don't have sufficient permissions to edit an archive document.",
    // Events
    'view_events'               => "You don't have sufficient permissions to view events.",
    'create_events'             => "You don't have sufficient permissions to create a new event.",
    'delete_events'             => "You don't have sufficient permissions to delete events.",
    'edit_events'               => "You don't have sufficient permissions to edit events.",
    'approve_events'            => "You don't have sufficient permissions to approve events.",
    'report_payment_events'     => "No puedes informar del pago de este vencimiento.",

    // Coda 1122: la segnalazione bloccata dallo studio, a chi non ha il pannello.
    'ticket_locked_comments'    => 'El aviso ha sido bloqueado por la administración: no se pueden escribir comentarios.',
    'ticket_locked_attachments' => 'El aviso ha sido bloqueado por la administración: los adjuntos no se pueden añadir, renombrar ni eliminar.',
    'ticket_locked_edit'        => 'El aviso ha sido bloqueado por la administración: no se puede modificar.',
    'ticket_locked_comment_edit' => 'El aviso ha sido bloqueado por la administración: los comentarios ya escritos no se pueden modificar.',
    'ticket_locked_comment_delete' => 'El aviso ha sido bloqueado por la administración: los comentarios ya escritos no se pueden eliminar.',
    'ticket_locked_delete'      => 'El aviso ha sido bloqueado por la administración: no se puede eliminar.',

];
