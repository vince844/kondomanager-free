<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

return [
    /*
    |--------------------------------------------------------------------------
    | Authentication Language Lines
    |--------------------------------------------------------------------------
    |
    | The following language lines are used during authentication for various
    | messages that we need to display to the user. You are free to modify
    | these language lines according to your application's requirements.
    |
    */

    'failed'                    => 'The credentials you entered are incorrect.',
    'suspended'                 => 'Your account has been suspended. Please contact the building administrator.',
    'password'                  => 'The password you entered is incorrect.',
    'throttle'                  => 'Too many failed attempts. Please try again in :seconds seconds.',
    'reset_link_sent'           => 'A reset link will be sent to the email address if an associated account exists.',
    'not_authenticated'         => 'The user has not been authenticated or an associated profile is missing.',
    'missing_2fa_code'          => 'Please enter a valid two-factor authentication code.',
    'invalid_2fa_code'          => 'The provided two-factor authentication code is invalid.',
    'invalid_2fa_recovery_code' => 'The provided two-factor authentication recovery code is invalid.',
    'too_many_2fa_attempts'     => 'Too many two-factor authentication attempts. Try again in :seconds seconds.',
    'two_factor_expired'        => 'The code check has expired: enter your email and password again.',
    'two_factor_restart'        => 'Too many wrong codes: enter your email and password again.',
    'two_factor_key_changed'    => 'The key of this installation has changed: the code cannot be checked. Whoever manages the installation has to put the previous key back.',
    // Il codice sbagliato alla conferma dei due passaggi, nello studio e nel portale (1.13.0-beta.5, tappa 11).
    'two_factor_code_wrong'     => 'The code is not right, or it has expired.',
    'two_factor_key_restart'    => 'The key of this installation has changed: enter your email and password again.',
    
    /* ------------------------------------------------------------------
     | Headers, Titles and Descriptions
     | ------------------------------------------------------------------ */
    'header' => [
        'login' => [
            'head'        => 'Login',
            'title'       => 'Sign in to your account',
            'description' => 'Enter your email and password to sign in',
        ],
        'forgot_password' => [
            'head'        => 'Password reset',
            'title'       => 'Reset password',
            'description' => 'Enter your email address to receive the password reset link',
        ],
        'confirm_password' => [
            'head'        => 'Confirm password',
            'title'       => 'Confirm your password',
            'description' => 'This is a secure area. Please confirm your password before continuing.',
        ],
        'register' => [
            'head'        => 'Register',
            'title'       => 'Create an account',
            'description' => 'Enter your details to create a new account',
        ],
        'reset_password' => [
            'head'        => 'Password reset',
            'title'       => 'Reset password',
            'description' => 'Please enter your new password',
        ],
        'two_factor_challenge' => [
            'head'                             => 'Two-factor authentication',
            'title_authentication_code'        => 'Authentication code',
            'title_recovery_code'              => 'Recovery code',
            'description_authentication_code'  => 'Enter the authentication code provided by your authentication application.',
            'description_recovery_code'        => 'Confirm access to your account by entering one of your emergency recovery codes.',
        ],
        'verification_notice' => [
            'head'        => 'Email verification',
            'title'       => 'Verify email address',
            'description' => 'Please verify your email address by clicking the link we sent to your email.',
        ],
        'invitation_register' => [
            'head'        => 'Register',
            'title'       => 'Create an account',
            'description' => 'Enter your details to create a new account',
        ],
        'set_password' => [
            'head'        => 'Set password',
            'title'       => 'Reset password',
            'description' => 'Please set a new password',
        ],
    ],
    
    /* ------------------------------------------------------------------
     | Labels for form fields
     | ------------------------------------------------------------------ */
    'label' => [
        'login' => [
            'email'    => 'Email address',
            'password' => 'Password',
            'remember' => 'Remember me',
        ],
        'confirm_password' => [
            'password' => 'Password',
        ],
        'register' => [
            'name'                  => 'Full name',
            'email'                 => 'Email address',
            'password'              => 'Password',
            'password_confirmation' => 'Confirm password',
        ],
        'reset_password' => [
            'email'                 => 'Email address',
            'password'              => 'Password',
            'password_confirmation' => 'Confirm password',
        ],
        'two_factor_challenge' => [
            'code'          => 'Authentication code',
            'recovery_code' => 'Recovery code',
        ],
        'invitation_register' => [
            'name'                  => 'Full name',
            'email'                 => 'Email address',
            'password'              => 'Password',
            'password_confirmation' => 'Confirm password',
        ],
        'set_password' => [
            'email'                 => 'Email address',
            'password'              => 'Password',
            'password_confirmation' => 'Confirm password',
        ],
    ],
    
    /* ------------------------------------------------------------------
     | Buttons
     | ------------------------------------------------------------------ */
    'button' => [
        'login'                => 'Sign in',
        'forgot_password'      => 'Send reset link',
        'confirm_password'     => 'Confirm password',
        'register'             => 'Create account',
        'reset_password'       => 'Reset password',
        'two_factor_challenge' => 'Continue',
        'verification_notice'  => 'Resend verification email',
        'logout'               => 'Log out',
        'invitation_register'  => 'Create account',
        'set_password'         => 'Save password',
    ],
    
    /* ------------------------------------------------------------------
     | Placeholders for inputs
     | ------------------------------------------------------------------ */
    'placeholder' => [
        'login' => [
            'email'    => 'example@email.com',
            'password' => 'Enter your password',
        ],
        'confirm_password' => [
            'password' => 'Enter your password',
        ],
        'register' => [
            'name'                  => 'Full name',
            'email'                 => 'email@example.com',
            'password'              => 'Password',
            'password_confirmation' => 'Confirm password',
        ],
        'reset_password' => [
            'password'              => 'Password',
            'password_confirmation' => 'Confirm password',
        ],
        'two_factor_challenge' => [
            'recovery_code' => 'Enter recovery code',
        ],
        'invitation_register' => [
            'name'                  => 'Full name',
            'password'              => 'Password',
            'password_confirmation' => 'Confirm password',
        ],
        'set_password' => [
            'password'              => 'Password',
            'password_confirmation' => 'Confirm password',
        ],
    ],
    
    /* ------------------------------------------------------------------
     | Links
     | ------------------------------------------------------------------ */
    'link' => [
        'forgot_password' => 'Forgot password?',
        'register'        => 'Register',
        'no_account'      => 'Don’t have an account yet?',
        'back_to_login'   => 'Back to sign in',
        'or_back_to_login'=> 'Remember your password?',
        'have_account'    => 'Already have an account?',
        'login'           => 'Sign in',
        'logout'          => 'Log out',
        'two_factor_challenge' => [
            'toggle_authentication_code' => 'sign in using an authentication code',
            'toggle_recovery_code'       => 'sign in using a recovery code',
            'or'                         => 'or you can',
        ],
    ],

    /* ------------------------------------------------------------------
     | Hints next to form fields
     | ------------------------------------------------------------------ */
    'hint' => [
        // La lunghezza minima di ogni password nuova (Coda 262): `Password::defaults()`.
        'password_min' => 'At least 10 characters.',
    ],

    /* ------------------------------------------------------------------
     | The window that asks for the password again (Coda 404): it appears over
     | the page when a sensitive action requires it, and the action restarts by itself.
     | ------------------------------------------------------------------ */
    'confirm_password_dialog' => [
        'title'          => 'Confirm your password',
        'description'    => 'To continue, enter your password again. After you confirm, the action you asked for restarts by itself, with nothing to retype. If you cancel, it is not carried out and what you wrote stays as it is.',
        'cancel'         => 'Cancel',
        'confirm'        => 'Confirm',
        'too_many'       => 'Too many attempts in a short time: try again in a minute.|Too many attempts in a short time: try again in :count minutes.',
        'too_many_later' => 'Too many attempts in a short time: try again later.',
        'error_generic'  => 'The password could not be checked. Try again.',
        'session_ended'  => 'Your session has expired: reload the page and, if needed, sign in again.',
    ],

    /* ------------------------------------------------------------------
     | Status Messages
     | ------------------------------------------------------------------ */
    'status' => [
        'verification_link_sent' => 'A new verification link has been sent to the email address used during registration.',
        'verification_required'  => 'Verify your email address to continue.',
        'already_verified'       => 'Your email address has already been verified.',
    ],

    /* ------------------------------------------------------------------
     | Code page at sign-in (two-step verification)
     | ------------------------------------------------------------------ */
    'codice' => [
        'titolo'              => 'Code from the app',
        'testo'               => 'Open your authenticator app and enter the six digits next to KondoManager.',
        'entra'               => 'Sign in',
        'usa_recupero'        => 'Don\'t have your phone? Use a recovery code',
        'sbagliato'           => 'Wrong account?',
        'torna'               => 'Back to sign in',
        'recupero_titolo'     => 'A recovery code',
        'recupero_testo'      => 'One of the eight you saved when you enabled two-step verification.',
        'recupero_campo'      => 'Recovery code',
        'recupero_segnaposto' => 'e.g. k7p2-m9xq',
        'usa_app'             => 'I have my phone: use the app code',
        'recupero_dopo'       => 'After signing in, generate «New recovery codes».',
        'cifra'               => 'Digit :numero of 6',
    ],
];