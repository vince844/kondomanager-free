<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

return [
    /* ------------------------------------------------------------------
     | Backend notifications
     | ------------------------------------------------------------------ */
    'success_create_user'        => 'The new user has been created successfully.',
    'error_create_user'          => 'An error occurred while creating the new user.',
    'success_update_user'        => 'The user has been updated successfully.',
    'error_update_user'          => 'An error occurred while updating the user.',
    'success_delete_user'        => 'The user has been deleted successfully.',
    'error_delete_user'          => 'An error occurred while deleting the user.',
    'success_send_user_invite'   => 'The invitation has been sent successfully.',
    'error_send_user_invite'     => 'An error occurred while sending the invitation to the user.',
    'esito_invio'                => [
        'partiti'            => '{0} No se ha enviado ninguna invitación.|{1} Se ha enviado una invitación.|[2,*] Se han enviado :count invitaciones.',
        'rimasti_fuori'      => 'Quedan fuera:',
        'account'            => ':email ya tiene una cuenta: no hace falta una invitación. Vincúlela a las comunidades desde su ficha, en la agenda.',
        'account_senza_dati' => ':email ya tiene una cuenta, pero aún no ha guardado sus datos: cuando lo haga la encontrará en la agenda y podrá vincularla desde su ficha.',
        'invitato'           => ':email ya tiene una invitación pendiente: caduca el :data.',
    ],
    'rinnovo'                    => [
        'fatto'       => 'Invitación renovada: se ha enviado una nueva a :email, que vence el :data.',
        'non_scaduto' => 'La invitación a :email no ha vencido: sigue pendiente.',
        'accettato'   => 'La invitación a :email ya fue aceptada: no se renueva.',
        'errore'      => 'No se ha podido renovar la invitación.',
    ],
    'inviti_in_blocco'           => [
        'eliminati' => '{1} :count invitación eliminada.|[2,*] :count invitaciones eliminadas.',
        'rinnovati' => '{1} :count invitación renovada: se ha enviado una nueva, válida tres días.|[2,*] :count invitaciones renovadas: se han enviado nuevas, válidas tres días.',
        'nessuna'   => 'Ninguna invitación modificada.',
        'escluse'   => '{1} Para :count no: no ha vencido, ya fue aceptada o la dirección ya tiene una cuenta.|[2,*] Para :count no: no han vencido, ya fueron aceptadas o las direcciones ya tienen una cuenta.',
        'rifiutate' => '{1} Para :count no: la invitación ya no existe.|[2,*] Para :count no: las invitaciones ya no existen.',
    ],
    'indirizzo_non_valido'       => ':input no es una dirección de correo electrónico válida.',
    'success_delete_user_invite' => 'The invitation has been deleted successfully.',
    'error_delete_user_invite'   => 'An error occurred while deleting the invitation.',
    'success_suspend_user'       => 'The user has been suspended successfully.',
    'error_suspend_user'         => 'An error occurred while attempting to suspend the user.',
    'success_unsuspend_user'     => 'The user has been reactivated successfully.',
    'error_unsuspend_user'       => 'An error occurred while attempting to reactivate the user.',
    'success_verify_user'        => 'The user has been verified successfully.',
    'success_revoke_verify_user' => 'The user\'s verification has been revoked.',
    'error_verify_user'          => 'An error occurred while verifying the user.',
    'error_email_not_sent'       => 'The user has been created successfully, but it was not possible to send the invitation email.',

    /* ------------------------------------------------------------------
     | Front‑end strings (headings, titles, descriptions)
     | ------------------------------------------------------------------ */
    'header' => [
        'list_users_head'                    => 'Users list',
        'list_roles_head'                    => 'Roles Management',
        'list_roles_description'             => 'Define and manage access levels for each type of user.',
        'list_permissions_head'              => 'Permissions List',
        'list_permissions_description'       => 'View all permissions available within the application.',
        'list_invites_head'                  => 'Invites List',
        'list_invites_description'           => 'Supervisa las invitaciones enviadas a nuevos residentes y proveedores y su estado.',
        'edit_user_head'                     => 'Edit user',
        'new_user_head'                      => 'Create new user',
        'new_user_title'                     => 'Create new user',
        'new_user_description'               => 'Below you can create a new user. You can assign a role, a resident record and specific permissions for this user',
        'permissions_title'                  => 'Permissions inherited from the role',
        'permissions_description_line_1'     => 'These permissions are inherited through the role',
        'permissions_description_line_2'     => 'and will be automatically assigned to the user',
        'additional_permissions_title'       => 'Additional permissions',
        'additional_permissions_description' => 'Permissions assigned directly to the user, in addition to those from the role',
        'new_invite_head' => 'Crear nueva invitación',
        'new_invite_title' => 'Invitar a registrarse',
        'new_invite_description' => 'Quien recibe la invitación se registra con el enlace del correo y encuentra los condominios que elija aquí. La invitación es válida durante tres días.',
    ],

    /* ------------------------------------------------------------------
     | Table
     | ------------------------------------------------------------------ */
    'table' => [
        'name'               => 'Full name',
        'email'              => 'Email address',
        'role'               => 'Role',
        'permissions'        => 'Permissions',
        'anagrafica'         => 'Resident record',
        'no_anagrafica'      => 'No resident record',
        'status'             => 'Status',
        'last_login'         => 'Último acceso',
        'never_logged_in'    => 'nunca',
        'suspended'          => 'Suspended',
        'active'             => 'Active',
        'actions'            => 'Actions',
        'filter'             => 'Filter by name...',
        'selected'           => 'seleccionados',
        'loading'            => 'Cargando...',
        'no_results'         => 'Sin resultados.',
        'clear_all_filters'  => 'Quitar filtros',
        'no_permissions'     => 'No permissions',
        'verified_tooltip'   => 'User verified - click to revoke verification',
        'unverified_tooltip' => 'User not verified - click to verify',
        'verified_label'     => 'Usuario verificado',
        'unverified_label'   => 'Usuario no verificado',
        // Coda 398: il filtro «Verifica» accanto a «Stato».
        'verification'       => 'Verificación',
        'verified'           => 'Verificados',
        'unverified'         => 'No verificados',
    ],
    /* ------------------------------------------------------------------
     | Stats: le card sopra l'elenco (Coda 398)
     | ------------------------------------------------------------------ */
    'stats' => [
        'total'          => 'Total de usuarios',
        'to_verify'      => 'Por verificar',
        'suspended'      => 'Suspendidos',
        'total_hint'     => 'Mostrar todos los usuarios, sin filtros',
        'to_verify_hint' => 'Mostrar los usuarios con el correo sin verificar',
        'suspended_hint' => 'Mostrar los usuarios suspendidos',
    ],

    /* ------------------------------------------------------------------
     | Labels for fields
     | ------------------------------------------------------------------ */
    'label' => [
        'name'                         => 'Full name',
        'email'                        => 'Email address',
        'role'                         => 'User role',
        'resident'                     => 'Associated resident record',
        'permissions'                  => 'Additional permissions',
        'permission_notice'            => 'Permissions from the selected role are inherited automatically',
        'permissions_assigned'         => 'User permissions',
        'permissions_assigned_to_user' => 'Permissions assigned to :name',
        'permissions_count'            => ':count permissions',
        'invite_emails' => 'Direcciones de correo electrónico',
        'invite_buildings' => 'Condominios',
        // Coda 258, decisione 134.1: sulla scheda di un account fuori dalla portata di chi la apre.
        'fuori_portata' => 'Solo un administrador gestiona esta cuenta: tiene un rol distinto de «utente» y «fornitore», o permisos adicionales que no tienes.',
        'solo_chi_ha_il_permesso' => 'Solo puede quitarlo quien tiene este permiso.',
    ],

    /* ------------------------------------------------------------------
     | Placeholders
     | ------------------------------------------------------------------ */
    'placeholder' => [
        'name'        => 'Enter full name',
        'email'       => 'Enter email address',
        'role'        => 'Select user role',
        'resident'    => 'Select resident record',
        'permissions' => 'Select additional permissions',
        'invite_emails' => 'Escriba una dirección y pulse Intro',
        'invite_buildings' => 'Seleccione condominios',
    ],

    /* ------------------------------------------------------------------
     | Actions
     | ------------------------------------------------------------------ */
    'actions' => [
        'new_user'      => 'Create user',
        'edit_user'     => 'Edit',
        'save_user'     => 'Guardar',
        'delete_user'   => 'Delete',
        'suspend_user'  => 'Suspend',
        'activate_user' => 'Activate',
        'invite_user'   => 'Reinvite',
        'send_invite' => 'Enviar invitación',
        'send_invites' => 'Enviar :count invitaciones',
    ],

    /* ------------------------------------------------------------------
     | Tooltips / Hover cards
     | ------------------------------------------------------------------ */
    'tooltip' => [
        'role_line_1' => 'Selecciona el rol que asignar al usuario. Un administrador elige entre todos los roles, también los personalizados; quien no es administrador asigna solo «utente» y «fornitore».',
        'role_line_2' => 'Permissions associated with the role will be inherited automatically.',
        'resident'    => 'Select the resident record to associate with the user. The associated resident record will be able to access the system with the credentials of the created user and view their data and related information.',
        'permissions' => 'Select specific permissions to assign to the user in addition to those inherited from the selected role.',
        'resident_drawer_desc' => 'Details of the resident record associated with this user.',
        'invite_emails' => 'Puede invitar a varias personas a la vez: escriba una dirección, pulse Intro y escriba la siguiente. Cada dirección recibe su propia invitación.',
        'invite_buildings' => 'Los condominios que podrá consultar quien se registre, una vez verificada su dirección de correo electrónico.',
    ],

    /* ------------------------------------------------------------------
     | Dialogs
     | ------------------------------------------------------------------ */
    'dialogs' => [
        'no_users_created'         => 'No users created yet',
        'delete_user_title'        => 'Are you sure you want to delete this user?',
        'delete_user_description'  => 'Esta acción es irreversible. Sus incidencias y comunicaciones se quedan, con sus adjuntos y con autor «usuario eliminado».',
        'invite_user_title'        => 'Are you sure you want to reinvite this user?',
        'invite_user_description'  => 'The user will receive an email with a new link to create a new password. If they already had a password, it stops working as soon as you send the email.',
    ],

    /* ------------------------------------------------------------------
     | Empty states
     | ------------------------------------------------------------------ */
    'empty_state' => [
        'inherited_permissions'   => 'No permissions inherited from the role',
        'additional_permissions'  => 'No additional permissions assigned',
        'no_assigned_permissions' => 'No permissions assigned',
    ],

    /* ------------------------------------------------------------------
     | Badges (labels/statuses)
     | ------------------------------------------------------------------ */
    'badge' => [
        'previously_direct' => 'previously assigned',
        'anche_dal_ruolo' => 'también dado por el rol',
        'anche_aggiuntivo' => 'también adicional',
    ],

    'roles' => [
        'admin' => 'Administrator',
        'collaborator' => 'Collaborator',
        'supplier' => 'Supplier',
        'user' => 'User',
    ],

    /* ------------------------------------------------------------------
     | Layout
     | ------------------------------------------------------------------ */
    'layout' => [
        'heading_title'       => 'User Management',
        'heading_description' => 'Below is a list of registered users, roles, permissions, and invites',
    ],

    /* ------------------------------------------------------------------
     | Guides
     | ------------------------------------------------------------------ */
    'guides' => [
        'button'        => 'Guía',
        'users_title' => 'Users and Access',
        'users_desc'  => 'Manage who has access to the platform and their related records.',
        'roles_title' => 'Roles and Permissions',
        'roles_desc'  => 'Define authorization levels to protect sensitive data.',
        'invites_title' => 'Invites',
        'invites_desc'  => 'Envía y supervisa las invitaciones para nuevos residentes y proveedores.',
    ],

    // Acciones en bloque de la lista (decisión 952).
    'in_blocco' => [
        'sospesi' => '{1} :count usuario suspendido.|[2,*] :count usuarios suspendidos.',
        'riattivati' => '{1} :count usuario reactivado.|[2,*] :count usuarios reactivados.',
        'accesso' => '{1} Email del primer acceso enviado a :count usuario.|[2,*] Email del primer acceso enviado a :count usuarios.',
        'nessuna' => 'Ningún usuario cambiado.',
        'escluse' => '{1} Para :count no: ya ha entrado, el acceso se reenvía desde su tarjeta.|[2,*] Para :count no: ya han entrado, el acceso se reenvía desde sus tarjetas.',
        'rifiutate' => '{1} Para :count no: tu propia cuenta, el último administrador activo o una cuenta que no puedes gestionar.|[2,*] Para :count no: tu propia cuenta, el último administrador activo o cuentas que no puedes gestionar.',
        'portale_spento' => '{1} Para :count no: el portal de los propietarios está apagado y la invitación a un propietario no se envía. Para enviarla, enciende el portal en Ajustes generales.|[2,*] Para :count no: el portal de los propietarios está apagado y la invitación a los propietarios no se envía. Para enviarla, enciende el portal en Ajustes generales.',
        'csv' => [
            'file' => 'usuarios.csv',
            'nome' => 'Nombre y apellidos',
            'email' => 'Email',
            'ruolo' => 'Rol',
            'stato' => 'Estado',
            'attivo' => 'Activo',
            'sospeso' => 'Suspendido',
            'verificata' => 'Email verificado',
            'si' => 'Sí',
            'no' => 'No',
            'ultimo_accesso' => 'Último acceso',
            'mai' => 'Nunca ha entrado',
            'registrazione' => 'Fecha de registro',
            'anagrafica' => 'Ficha',
        ],
    ],
];
