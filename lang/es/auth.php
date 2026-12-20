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
    'suspended'                 => 'Tu cuenta ha sido suspendida. Contacta con el administrador de la finca.',
    'password'                  => 'The password you entered is incorrect.',
    'throttle'                  => 'Too many failed attempts. Please try again in :seconds seconds.',
    'reset_link_sent'           => 'A reset link will be sent to the email address if an associated account exists.',
    'not_authenticated'         => 'The user has not been authenticated or an associated profile is missing.',
    'missing_2fa_code'          => 'Please enter a valid two-factor authentication code.',
    'invalid_2fa_code'          => 'The provided two-factor authentication code is invalid.',
    'invalid_2fa_recovery_code' => 'The provided two-factor authentication recovery code is invalid.',
    'too_many_2fa_attempts'     => 'Too many two-factor authentication attempts. Try again in :seconds seconds.',
    'two_factor_expired'        => 'La verificación del código ha caducado: introduce de nuevo email y contraseña.',
    'two_factor_restart'        => 'Demasiados códigos erróneos: introduce de nuevo email y contraseña.',
    'two_factor_key_changed'    => 'La clave de esta instalación ha cambiado: el código no se puede comprobar. Quien gestiona la instalación tiene que volver a poner la clave anterior.',
    // Il codice sbagliato alla conferma dei due passaggi, nello studio e nel portale (1.13.0-beta.5, tappa 11).
    'two_factor_code_wrong'     => 'El código no es correcto, o ha caducado.',
    'two_factor_key_restart'    => 'La clave de esta instalación ha cambiado: introduce de nuevo tu email y contraseña.',
    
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
        'back_to_login'   => 'Volver al acceso',
        'or_back_to_login'=> '¿Recuerdas la contraseña?',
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
        'password_min' => 'Al menos 10 caracteres.',
    ],

    /* ------------------------------------------------------------------
     | La ventana que vuelve a pedir la contraseña (Coda 404): aparece sobre la
     | página cuando una acción sensible la exige, y la acción se reanuda sola.
     | ------------------------------------------------------------------ */
    'confirm_password_dialog' => [
        'title'          => 'Confirma tu contraseña',
        'description'    => 'Para continuar, vuelve a escribir tu contraseña. Tras confirmar, la acción que pediste se reanuda sola, sin tener que reescribir nada. Si cancelas, no se ejecuta y lo que escribiste queda como está.',
        'cancel'         => 'Cancelar',
        'confirm'        => 'Confirmar',
        'too_many'       => 'Demasiados intentos en poco tiempo: vuelve a intentarlo en un minuto.|Demasiados intentos en poco tiempo: vuelve a intentarlo en :count minutos.',
        'too_many_later' => 'Demasiados intentos en poco tiempo: vuelve a intentarlo más tarde.',
        'error_generic'  => 'No se pudo comprobar la contraseña. Inténtalo de nuevo.',
        'session_ended'  => 'La sesión ha caducado: recarga la página y, si hace falta, inicia sesión de nuevo.',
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
     | Página del código al iniciar sesión (verificación en dos pasos)
     | ------------------------------------------------------------------ */
    'codice' => [
        'titolo'              => 'El código de la aplicación',
        'testo'               => 'Abre la aplicación de códigos y escribe las seis cifras junto a KondoManager.',
        'entra'               => 'Entrar',
        'usa_recupero'        => '¿No tienes el teléfono? Usa un código de recuperación',
        'sbagliato'           => '¿Te equivocaste de cuenta?',
        'torna'               => 'Volver al acceso',
        'recupero_titolo'     => 'Un código de recuperación',
        'recupero_testo'      => 'Uno de los ocho que guardaste cuando activaste los dos pasos.',
        'recupero_campo'      => 'El código de recuperación',
        'recupero_segnaposto' => 'p. ej. k7p2-m9xq',
        'usa_app'             => 'Tengo el teléfono: uso el código de la aplicación',
        'recupero_dopo'       => 'Después de entrar, genera «Nuevos códigos de recuperación».',
        'cifra'               => 'Cifra :numero de 6',
    ],
];