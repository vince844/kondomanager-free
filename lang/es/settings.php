<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

return [
    'layout' => [
        'title' => 'Settings',
        'description' => 'Manage your profile and account settings',
        'nav' => [
            'profile' => 'Profile',
            'password' => 'Password',
            'two_factor' => '2FA Security',
            'notifications' => 'Notifications',
            'appearance' => 'Appearance',
        ],
    ],

    'appearance' => [
        'title' => 'Appearance Settings',
        'description' => 'Update the application\'s appearance settings',
        'tabs' => [
            'light' => 'Light',
            'dark' => 'Dark',
            'system' => 'System',
        ],
    ],

    'profile' => [
        'title' => 'Profile Settings',
        'heading' => 'Profile Information',
        'description' => 'Update your name and email address',
        'name' => 'Full Name',
        'name_placeholder' => 'Full Name',
        'email' => 'Email Address',
        'email_placeholder' => 'Email Address',
        'email_unverified' => 'Your email address is unverified.',
        'resend_verification' => 'Click here to receive a new verification email.',
        'verification_sent' => 'A new verification link has been sent to your email address.',
        'save' => 'Save',
        'saved' => 'Saved',
        // Coda 261: la password attuale, solo quando l'email cambia.
        'current_password' => 'Contraseña actual',
        'current_password_placeholder' => 'Introduce la contraseña actual',
        'current_password_hint' => 'Para cambiar la dirección de email hace falta la contraseña actual.',
    ],

    'password' => [
        'title' => 'Password Settings',
        'heading' => 'Update Password',
        'description' => 'Use a long and random password to keep your account secure',
        'current_password' => 'Current Password',
        'current_password_placeholder' => 'Current Password',
        'new_password' => 'New Password',
        'new_password_placeholder' => 'New Password',
        'confirm_password' => 'Confirm Password',
        'confirm_password_placeholder' => 'Confirm Password',
        'save' => 'Save Password',
        'saved' => 'Saved',
    ],

    'notifications' => [
        'title' => 'Notification Settings',
        'heading' => 'Notification Settings',
        'description' => 'Select below the email notifications you wish to receive',
        'empty' => 'There are no email notifications available to select.',
        'save' => 'Save Preferences',
        'enable_all' => 'Activar todas',
        'disable_all' => 'Desactivar todas',
        'counter' => ':attive activas de :totali',
    ],

    'two_factor' => [
        // Coda 261: `enable` con la 2FA già confermata.
        'already_enabled' => 'La autenticación de dos factores ya está activa: para cambiarla, primero desactívala.',
        'obbligatoria_per_il_pannello' => 'El estudio pide la verificación en dos pasos a quien entra en el panel: actívala para continuar.',
        'disattivazione_bloccata' => 'El estudio pide la verificación en dos pasos a quien entra en el panel: no se puede desactivar.',
        'title' => 'Two-Factor Authentication',
        'heading' => 'Two-Factor Authentication',
        'description' => 'Manage two-factor authentication (2FA) settings',
        'disabled' => 'Disabled',
        'enabled' => 'Enabled',
        'enable' => 'Enable',
        'disable' => 'Disable 2FA',
        'intro' => 'When two-factor authentication (2FA) is enabled, you will need to enter a secure code during login. You can get this code from the Google Authenticator app on your phone.',
        'download_app' => 'You can download the app here:',
        'store_android' => 'Google Play Store (Android)',
        'store_ios' => 'Apple App Store (iOS)',
        'follow_steps' => 'To enable 2FA, follow the instructions below.',
        'enabled_description' => 'With two-factor authentication enabled, you will be prompted for a secure, random token during authentication, which you can retrieve from your phone\'s Google Authenticator app.',
        'dialog_title_enable' => 'Enable Two-Step Verification',
        'dialog_title_verify' => 'Verify Authentication Code',
        'dialog_desc_enable' => 'Open your authenticator app and select "Scan a QR code"',
        'dialog_desc_verify' => 'Enter the 6-digit code from your authenticator app',
        'continue' => 'Continue',
        'manual_code' => 'or enter the code manually',
        'back' => 'Back',
        'confirm' => 'Confirm',
        'recovery_codes_title' => '2FA Recovery Codes',
        'recovery_codes_desc' => 'Recovery codes allow you to regain access if you lose your 2FA device. Store them in a secure password manager or print and keep them in a safe place.',
        'show_recovery_codes' => 'Show Recovery Codes',
        'hide_recovery_codes' => 'Hide Recovery Codes',
        'regenerate_codes' => 'Regenerate Codes',
        'remaining_codes' => 'You have :count recovery codes remaining. Each code can only be used once to access your account and will be removed after use. If you need new codes, click "Regenerate Codes" above.',
        'invalid_code' => 'Invalid verification code',
        'confirm_error' => 'An error occurred while confirming two-factor authentication',
    ],

    'delete_user' => [
        'title' => 'Delete Account',
        'description' => 'Delete your account and all associated data',
        'warning_title' => 'Warning',
        'warning_description' => 'Proceed with caution, this action is irreversible.',
        'button' => 'Delete Account',
        'confirm_title' => 'Are you sure you want to delete your account?',
        'confirm_description' => 'Tus incidencias y comunicaciones se quedan, con sus adjuntos y con autor «usuario eliminado». Introduce tu contraseña para confirmar.',
        'password' => 'Password',
        'password_placeholder' => 'Password',
        'cancel' => 'Cancel',
    ],

    'notification_types' => [
        'new_communication' => [
            'label' => 'New noticeboard communication',
            'description' => 'Receive a notification when a new communication is created',
        ],
        'approved_communication' => [
            'label' => 'Noticeboard communication approved',
            'description' => 'Receive a notification when your communication is approved',
        ],
        'updated_communication' => [
            'label' => 'Comunicación del tablón actualizada',
            'description' => 'Recibe una notificación cuando se modifica una comunicación que ya has recibido',
        ],
        'scheduled_communication_published' => [
            'label' => 'Comunicación programada publicada',
            'description' => 'Recibe una confirmación cuando se publica una comunicación que programaste',
        ],
        'new_ticket' => [
            'label' => 'New fault report',
            'description' => 'Receive a notification when a new fault report is created',
        ],
        'approved_ticket' => [
            'label' => 'Fault report approved',
            'description' => 'Receive a notification when your fault report is approved',
        ],
        'updated_ticket' => [
            'label' => 'Incidencia actualizada',
            'description' => 'Recibe una notificación cuando se modifica una incidencia que sigues',
        ],
        'error_reported' => [
            'label' => 'Error avisado',
            'description' => 'Recibe un correo con el primer aviso de un error de un residente o de un colaborador: el código, la hora, la página y quién avisó, sin el detalle técnico. Los avisos posteriores del mismo error se cuentan en la tarea de la Action inbox, sin otro correo.',
        ],
        'ticket_assigned' => [
            'label' => 'Aviso de avería asignado',
            'description' => 'Recibe una notificación cuando se te asigna un aviso de avería, o deja de estar asignado a ti',
        ],
        'new_archive_document' => [
            'label' => 'New document in archive',
            'description' => 'Receive a notification when a new document is published in the archive',
        ],
        'approved_archive_document' => [
            'label' => 'Archive document approved',
            'description' => 'Receive a notification when your archive document is approved',
        ],
        'updated_archive_document' => [
            'label' => 'Documento del archivo actualizado',
            'description' => 'Recibe una notificación cuando se modifica un documento que ya has recibido',
        ],
        'new_comment' => [
            'label' => 'Nuevo comentario (incidencias)',
            'description' => 'Recibe una notificación cuando se añade un comentario a una incidencia en la que participas, o que abres desde el panel',
        ],
        'comment_approved' => [
            'label' => 'Comentario aprobado (incidencias)',
            'description' => 'Recibe una notificación cuando tu comentario en una incidencia es aprobado',
        ],
        'comment_deleted' => [
            'label' => 'Comentario oculto (incidencias)',
            'description' => 'Recibe una notificación cuando tu comentario en una incidencia es ocultado',
        ],
        'comment_removed' => [
            'label' => 'Comentario eliminado (incidencias)',
            'description' => 'Recibe una notificación cuando otra persona elimina tu comentario en una incidencia',
        ],
        'new_communication_comment' => [
            'label' => 'Nuevo comentario (comunicados)',
            'description' => 'Recibe una notificación cuando se añade un comentario a un comunicado que recibes, o que abres desde el panel',
        ],
        'communication_comment_approved' => [
            'label' => 'Comentario aprobado (comunicados)',
            'description' => 'Recibe una notificación cuando tu comentario en un comunicado es aprobado',
        ],
        'communication_comment_deleted' => [
            'label' => 'Comentario oculto (comunicados)',
            'description' => 'Recibe una notificación cuando tu comentario en un comunicado es ocultado',
        ],
        'communication_comment_removed' => [
            'label' => 'Comentario eliminado (comunicados)',
            'description' => 'Recibe una notificación cuando otra persona elimina tu comentario en un comunicado',
        ],
        'new_user' => [
            'label' => 'New registered user',
            'description' => 'Receive a notification when a new user registers',
        ],
        'comment_under_moderation' => [
            'label' => 'Comentario por moderar (incidencias)',
            'description' => 'Recibe una notificación quando un nuevo comentario en una incidencia requiere tu aprobación',
        ],
        'comment_edited_under_moderation' => [
            'label' => 'Comentario modificado por moderar (incidencias)',
            'description' => 'Recibe una notificación cuando un comentario modificado en una incidencia requiere tu aprobación',
        ],
        'communication_comment_under_moderation' => [
            'label' => 'Comentario por moderar (comunicados)',
            'description' => 'Recibe una notificación cuando un nuovo comentario en un comunicado requiere tu aprobación',
        ],
        'communication_comment_edited_under_moderation' => [
            'label' => 'Comentario modificado por moderar (comunicados)',
            'description' => 'Recibe una notificación cuando un comentario modificado en un comunicado requiere tu aprobación',
        ],
        'new_attachment' => [
            'label' => 'Nuevo adjunto',
            'description' => 'Recibe una notificación cuando se añaden archivos a una incidencia en la que participas',
        ],
        'attachment_approved' => [
            'label' => 'Adjunto aprobado',
            'description' => 'Recibe una notificación cuando un adjunto tuyo en espera es aprobado',
        ],
        'attachment_deleted' => [
            'label' => 'Adjunto eliminado',
            'description' => 'Recibe una notificación cuando un adjunto tuyo es eliminado por otro',
        ],
        'attachment_under_moderation' => [
            'label' => 'Adjunto por aprobar',
            'description' => 'Recibe una notificación cuando un nuevo adjunto requiere tu aprobación',
        ],
    ],
];