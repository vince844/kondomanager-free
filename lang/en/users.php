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
        'partiti'            => '{0} No invitation sent.|{1} One invitation sent.|[2,*] :count invitations sent.',
        'rimasti_fuori'      => 'Left out:',
        'account'            => ':email already has an account: no invitation is needed. Link it to the buildings from its record, in the address book.',
        'account_senza_dati' => ':email already has an account but has not saved their details yet: once saved, you will find them in the address book and can link them from their record.',
        'invitato'           => ':email already has a pending invitation: it expires on :data.',
    ],
    'rinnovo'                    => [
        'fatto'       => 'Invitation renewed: a new one has been sent to :email, expiring on :data.',
        'non_scaduto' => 'The invitation to :email has not expired: it is still pending.',
        'accettato'   => 'The invitation to :email has already been accepted: it cannot be renewed.',
        'errore'      => 'The invitation could not be renewed.',
    ],
    'inviti_in_blocco'           => [
        'eliminati' => '{1} :count invitation deleted.|[2,*] :count invitations deleted.',
        'rinnovati' => '{1} :count invitation renewed: a new one has been sent, valid for three days.|[2,*] :count invitations renewed: new ones have been sent, valid for three days.',
        'nessuna'   => 'No invitation changed.',
        'escluse'   => '{1} Not for :count: it has not expired, it has already been accepted or the address already has an account.|[2,*] Not for :count: they have not expired, they have already been accepted or the addresses already have an account.',
        'rifiutate' => '{1} Not for :count: the invitation no longer exists.|[2,*] Not for :count: the invitations no longer exist.',
    ],
    'indirizzo_non_valido'       => ':input is not a valid email address.',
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
        'list_invites_description'           => 'Monitor invites sent to new residents and suppliers and their status.',
        'edit_user_head'                     => 'Edit user',
        'new_user_head'                      => 'Create new user',
        'new_user_title'                     => 'Create new user',
        'new_user_description'               => 'Below you can create a new user. You can assign a role, a resident record and specific permissions for this user',
        'permissions_title'                  => 'Permissions inherited from the role',
        'permissions_description_line_1'     => 'These permissions are inherited through the role',
        'permissions_description_line_2'     => 'and will be automatically assigned to the user',
        'additional_permissions_title'       => 'Additional permissions',
        'additional_permissions_description' => 'Permissions assigned directly to the user, in addition to those from the role',
        'new_invite_head' => 'Create new invitation',
        'new_invite_title' => 'Invite users to register',
        'new_invite_description' => 'People you invite register with the link in the email and find the buildings you choose here. The invitation is valid for three days.',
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
        'last_login'         => 'Last login',
        'never_logged_in'    => 'never',
        'suspended'          => 'Suspended',
        'active'             => 'Active',
        'actions'            => 'Actions',
        'filter'             => 'Filter by name...',
        'selected'           => 'selected',
        'loading'            => 'Loading...',
        'no_results'         => 'No results.',
        'clear_all_filters'  => 'Clear filters',
        'no_permissions'     => 'No permissions',
        'verified_tooltip'   => 'User verified - click to revoke verification',
        'unverified_tooltip' => 'User not verified - click to verify',
        'verified_label'     => 'User verified',
        'unverified_label'   => 'User not verified',
        // Coda 398: il filtro «Verifica» accanto a «Stato».
        'verification'       => 'Verification',
        'verified'           => 'Verified',
        'unverified'         => 'Not verified',
    ],
    /* ------------------------------------------------------------------
     | Stats: le card sopra l'elenco (Coda 398)
     | ------------------------------------------------------------------ */
    'stats' => [
        'total'          => 'Total users',
        'to_verify'      => 'To verify',
        'suspended'      => 'Suspended',
        'total_hint'     => 'Show all users, without filters',
        'to_verify_hint' => 'Show users whose email is not verified',
        'suspended_hint' => 'Show suspended users',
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
        'invite_emails' => 'Email addresses',
        'invite_buildings' => 'Buildings',
        // Coda 258, decisione 134.1: sulla scheda di un account fuori dalla portata di chi la apre.
        'fuori_portata' => 'Only an administrator manages this account: it has a role other than «utente» and «fornitore», or additional permissions you do not have.',
        'solo_chi_ha_il_permesso' => 'Only someone who has this permission can remove it.',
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
        'invite_emails' => 'Type an address and press Enter',
        'invite_buildings' => 'Select buildings',
    ],

    /* ------------------------------------------------------------------
     | Actions
     | ------------------------------------------------------------------ */
    'actions' => [
        'new_user'      => 'Create user',
        'edit_user'     => 'Edit',
        'save_user'     => 'Save',
        'delete_user'   => 'Delete',
        'suspend_user'  => 'Suspend',
        'activate_user' => 'Activate',
        'invite_user'   => 'Reinvite',
        'send_invite' => 'Send invitation',
        'send_invites' => 'Send :count invitations',
    ],

    /* ------------------------------------------------------------------
     | Tooltips / Hover cards
     | ------------------------------------------------------------------ */
    'tooltip' => [
        'role_line_1' => 'Select the role to assign to the user. An administrator chooses from all roles, custom ones included; anyone else assigns only «utente» and «fornitore».',
        'role_line_2' => 'Permissions associated with the role will be inherited automatically.',
        'resident'    => 'Select the resident record to associate with the user. The associated resident record will be able to access the system with the credentials of the created user and view their data and related information.',
        'permissions' => 'Select specific permissions to assign to the user in addition to those inherited from the selected role.',
        'resident_drawer_desc' => 'Details of the resident record associated with this user.',
        'invite_emails' => 'You can invite several people at once: type an address, press Enter and type the next one. Each address gets its own invitation.',
        'invite_buildings' => 'The buildings that the new account will be able to view, once its email address is verified.',
    ],

    /* ------------------------------------------------------------------
     | Dialogs
     | ------------------------------------------------------------------ */
    'dialogs' => [
        'no_users_created'         => 'No users created yet',
        'delete_user_title'        => 'Are you sure you want to delete this user?',
        'delete_user_description'  => 'This action is irreversible. Their reports and notices stay, with their attachments and the author «deleted user».',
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
        'anche_dal_ruolo' => 'also given by the role',
        'anche_aggiuntivo' => 'also additional',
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
        'button'        => 'Guide',
        'users_title' => 'Users and Access',
        'users_desc'  => 'Manage who has access to the platform and their related records.',
        'roles_title' => 'Roles and Permissions',
        'roles_desc'  => 'Define authorization levels to protect sensitive data.',
        'invites_title' => 'Invites',
        'invites_desc'  => 'Send and track invitations for new residents and suppliers.',
    ],

    // Bulk actions of the list (decision 952).
    'in_blocco' => [
        'sospesi' => '{1} :count user suspended.|[2,*] :count users suspended.',
        'riattivati' => '{1} :count user reactivated.|[2,*] :count users reactivated.',
        'accesso' => '{1} First access email sent to :count user.|[2,*] First access email sent to :count users.',
        'nessuna' => 'No user changed.',
        'escluse' => '{1} Not for :count: already logged in, resend access from their card.|[2,*] Not for :count: already logged in, resend access from their cards.',
        'rifiutate' => '{1} Not for :count: your own account, the last active administrator or an account you cannot manage.|[2,*] Not for :count: your own account, the last active administrator or accounts you cannot manage.',
        'portale_spento' => '{1} Not for :count: the residents\' portal is off and the invitation to a resident is not sent. To send it, turn the portal on in General settings.|[2,*] Not for :count: the residents\' portal is off and the invitation to residents is not sent. To send it, turn the portal on in General settings.',
        'csv' => [
            'file' => 'users.csv',
            'nome' => 'Full name',
            'email' => 'Email',
            'ruolo' => 'Role',
            'stato' => 'Status',
            'attivo' => 'Active',
            'sospeso' => 'Suspended',
            'verificata' => 'Email verified',
            'si' => 'Yes',
            'no' => 'No',
            'ultimo_accesso' => 'Last login',
            'mai' => 'Never logged in',
            'registrazione' => 'Registration date',
            'anagrafica' => 'Contact',
        ],
    ],
];
