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
        'current_password' => 'Current password',
        'current_password_placeholder' => 'Enter your current password',
        'current_password_hint' => 'Changing the email address requires your current password.',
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
        'enable_all' => 'Enable all',
        'disable_all' => 'Disable all',
        'counter' => ':attive of :totali enabled',
    ],

    'two_factor' => [
        // Coda 261: `enable` con la 2FA già confermata.
        'already_enabled' => 'Two-factor authentication is already on: to change it, turn it off first.',
        'obbligatoria_per_il_pannello' => 'The office requires two-step verification to enter the panel: turn it on to continue.',
        'disattivazione_bloccata' => 'The office requires two-step verification to enter the panel: it cannot be turned off.',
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
        'confirm_description' => 'Your reports and notices stay, with their attachments and the author «deleted user». Enter your password to confirm.',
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
            'label' => 'Notice board communication updated',
            'description' => 'Get a notification when a communication you already received is changed',
        ],
        'scheduled_communication_published' => [
            'label' => 'Scheduled communication published',
            'description' => 'Receive a confirmation when a communication you scheduled is published',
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
            'label' => 'Maintenance ticket updated',
            'description' => 'Get a notification when a ticket you follow is changed',
        ],
        'error_reported' => [
            'label' => 'Error reported',
            'description' => 'Receive an email at the first notice of an error from a resident or a collaborator: the code, the time, the page and who reported it, without the technical details. Later notices of the same error are counted in the Action inbox task, without another email.',
        ],
        'ticket_assigned' => [
            'label' => 'Ticket assigned',
            'description' => 'Receive a notification when a ticket is assigned to you, or is no longer assigned to you',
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
            'label' => 'Archive document updated',
            'description' => 'Get a notification when a document you already received is changed',
        ],
        'new_comment' => [
            'label' => 'New comment (tickets)',
            'description' => 'Receive a notification when a comment is added to a report you are participating in, or that you can open from the dashboard',
        ],
        'comment_approved' => [
            'label' => 'Comment approved (tickets)',
            'description' => 'Receive a notification when your comment on a report is approved',
        ],
        'comment_deleted' => [
            'label' => 'Comment hidden (tickets)',
            'description' => 'Receive a notification when your comment on a report is hidden',
        ],
        'comment_removed' => [
            'label' => 'Comment deleted (tickets)',
            'description' => 'Receive a notification when your comment on a report is deleted by someone else',
        ],
        'new_communication_comment' => [
            'label' => 'New comment (communications)',
            'description' => 'Receive a notification when a comment is added to an announcement you receive, or that you can open from the dashboard',
        ],
        'communication_comment_approved' => [
            'label' => 'Comment approved (communications)',
            'description' => 'Receive a notification when your comment on an announcement is approved',
        ],
        'communication_comment_deleted' => [
            'label' => 'Comment hidden (communications)',
            'description' => 'Receive a notification when your comment on an announcement is hidden',
        ],
        'communication_comment_removed' => [
            'label' => 'Comment deleted (communications)',
            'description' => 'Receive a notification when your comment on an announcement is deleted by someone else',
        ],
        'new_user' => [
            'label' => 'New registered user',
            'description' => 'Receive a notification when a new user registers',
        ],
        'comment_under_moderation' => [
            'label' => 'Comment to be moderated (tickets)',
            'description' => 'Receive a notification when a new comment on a report requires your approval',
        ],
        'comment_edited_under_moderation' => [
            'label' => 'Edited comment to be moderated (tickets)',
            'description' => 'Receive a notification when an edited comment on a ticket requires your approval',
        ],
        'communication_comment_under_moderation' => [
            'label' => 'Comment to be moderated (communications)',
            'description' => 'Receive a notification when a new comment on an announcement requires your approval',
        ],
        'communication_comment_edited_under_moderation' => [
            'label' => 'Edited comment to be moderated (communications)',
            'description' => 'Receive a notification when an edited comment on a communication requires your approval',
        ],
        'new_attachment' => [
            'label' => 'New attachment',
            'description' => 'Receive a notification when files are added to a fault report you participate in',
        ],
        'attachment_approved' => [
            'label' => 'Attachment approved',
            'description' => 'Receive a notification when your pending attachment is approved',
        ],
        'attachment_deleted' => [
            'label' => 'Attachment deleted',
            'description' => 'Receive a notification when your attachment is deleted by someone else',
        ],
        'attachment_under_moderation' => [
            'label' => 'Attachment awaiting approval',
            'description' => 'Receive a notification when a new attachment requires your approval',
        ],
    ],
];