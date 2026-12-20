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
    'assign_ticket'             => "You don't have sufficient permissions to assign this ticket.",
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
    'suspend_users'             => "You don't have sufficient permissions to suspend users.",
    'users_self_action'         => "You cannot suspend or delete your own account.",
    'users_self_reinvite'       => "You cannot reinvite your own account: change your password in your settings, under «Password».",
    'users_self_unverify'       => "You cannot remove the email verification from your own account.",
    'users_last_admin'          => "This is the last active administrator: without them nobody could manage this installation.",
    'users_last_admin_self'     => "You are the last active administrator: without your account nobody could manage this installation. To delete it, another active administrator is needed first.",
    'users_privileged_target'   => 'Only an administrator manages this account: it has a role other than «utente» and «fornitore», or additional permissions you do not have.',
    'users_own_from_profile'    => 'Only an administrator manages your account from here: change your name and email in your settings, under «Profile», and your password under «Password».',
    'users_revoke_not_owned'    => 'You cannot remove a permission you do not have yourself.',
    // Roles
    'view_roles'                => 'Roles are managed only by an administrator.',
    'create_roles'              => 'Only an administrator can create a role.',
    'edit_roles'                => 'Only an administrator can edit a role.',
    'delete_roles'              => 'Only an administrator can delete a role.',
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
    'report_payment_events'     => "You can't report the payment for this event.",

    // Coda 1122: la segnalazione bloccata dallo studio, a chi non ha il pannello.
    'ticket_locked_comments'    => 'This ticket has been locked by the office: comments can no longer be added.',
    'ticket_locked_attachments' => 'This ticket has been locked by the office: attachments can no longer be added, renamed or deleted.',
    'ticket_locked_edit'        => 'This ticket has been locked by the office: it can no longer be edited.',
    'ticket_locked_comment_edit' => 'This ticket has been locked by the office: comments already written can no longer be edited.',
    'ticket_locked_comment_delete' => 'This ticket has been locked by the office: comments already written can no longer be deleted.',
    'ticket_locked_delete'      => 'This ticket has been locked by the office: it can no longer be deleted.',

];
