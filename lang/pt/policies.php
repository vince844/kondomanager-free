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
    'assign_ticket'             => 'Não tem permissões suficientes para atribuir este ticket de avaria!',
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
    'suspend_users'             => "Não tens permissões suficientes para suspender utilizadores.",
    'users_self_action'         => "Não podes suspender nem eliminar a tua própria conta.",
    'users_self_reinvite'       => "Não podes reenviar o convite à tua própria conta: a palavra-passe altera-se nas definições, em «Palavra-passe».",
    'users_self_unverify'       => "Não podes retirar a verificação do email à tua própria conta.",
    'users_last_admin'          => "Este é o último administrador ativo: sem essa conta ninguém poderia gerir a instalação.",
    'users_last_admin_self'     => "És o último administrador ativo: sem a tua conta ninguém poderia gerir a instalação. Para a eliminar, é preciso primeiro outro administrador ativo.",
    'users_privileged_target'   => 'Só um administrador gere esta conta: tem um perfil diferente de «utente» e «fornitore», ou permissões adicionais que tu não tens.',
    'users_own_from_profile'    => 'Só um administrador gere a tua conta a partir daqui: o nome e o email alteram-se nas definições, em «Perfil», e a palavra-passe em «Palavra-passe».',
    'users_revoke_not_owned'    => 'Não podes retirar uma permissão que tu próprio não tens.',
    // Roles
    'view_roles'                => 'Os perfis são geridos só por um administrador.',
    'create_roles'              => 'Só um administrador pode criar um perfil.',
    'edit_roles'                => 'Só um administrador pode alterar um perfil.',
    'delete_roles'              => 'Só um administrador pode eliminar um perfil.',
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
    'report_payment_events'     => "Não podes sinalizar o pagamento deste prazo.",

    // Coda 1122: la segnalazione bloccata dallo studio, a chi non ha il pannello.
    'ticket_locked_comments'    => 'O ticket foi bloqueado pela administração: não é possível escrever comentários.',
    'ticket_locked_attachments' => 'O ticket foi bloqueado pela administração: os anexos não podem ser adicionados, renomeados nem eliminados.',
    'ticket_locked_edit'        => 'O ticket foi bloqueado pela administração: não pode ser modificado.',
    'ticket_locked_comment_edit' => 'O ticket foi bloqueado pela administração: os comentários já escritos não podem ser modificados.',
    'ticket_locked_comment_delete' => 'O ticket foi bloqueado pela administração: os comentários já escritos não podem ser eliminados.',
    'ticket_locked_delete'      => 'O ticket foi bloqueado pela administração: não pode ser eliminado.',

];
