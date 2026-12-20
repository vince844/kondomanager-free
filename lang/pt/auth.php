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

    'failed'                    => 'As credenciais inseridas estão incorretas.',
    'suspended'                 => 'A tua conta foi suspensa. Contacta o administrador do condomínio.',
    'password'                  => 'A senha inserida está incorreta.',
    'throttle'                  => 'Muitas tentativas falhadas. Por favor, tente novamente em :seconds segundos.',
    'reset_link_sent'           => 'Um link de redefinição será enviado para o endereço de email se existir uma conta associada.',
    'not_authenticated'         => 'O utilizador não foi autenticado ou falta um perfil associado.',
    'missing_2fa_code'          => 'Por favor, insira um código de autenticação de dois fatores válido.',
    'invalid_2fa_code'          => 'O código de autenticação de dois fatores fornecido é inválido.',
    'invalid_2fa_recovery_code' => 'O código de recuperação da autenticação de dois fatores fornecido é inválido.',
    'too_many_2fa_attempts'     => 'Muitas tentativas de autenticação de dois fatores. Tente novamente em :seconds segundos.',
    'two_factor_expired'        => 'A verificação do código expirou: insira de novo o email e a palavra-passe.',
    'two_factor_restart'        => 'Demasiados códigos errados: insira de novo o email e a palavra-passe.',
    'two_factor_key_changed'    => 'A chave desta instalação mudou: o código não pode ser verificado. Quem gere a instalação tem de repor a chave anterior.',
    // Il codice sbagliato alla conferma dei due passaggi, nello studio e nel portale (1.13.0-beta.5, tappa 11).
    'two_factor_code_wrong'     => 'O código não está certo, ou expirou.',
    'two_factor_key_restart'    => 'A chave desta instalação mudou: introduza novamente o email e a palavra-passe.',
    
    /* ------------------------------------------------------------------
     | Headers, Titles and Descriptions
     | ------------------------------------------------------------------ */
    'header' => [
        'login' => [
            'head'        => 'Login',
            'title'       => 'Entrar na sua conta',
            'description' => 'Insira o seu email e a sua senha para entrar',
        ],
        'forgot_password' => [
            'head'        => 'Redefinição de senha',
            'title'       => 'Redefinir senha',
            'description' => 'Insira o seu endereço de email para receber o link de redefinição de senha',
        ],
        'confirm_password' => [
            'head'        => 'Confirmar senha',
            'title'       => 'Confirme a sua senha',
            'description' => 'Esta é uma área segura. Por favor, confirme a sua senha antes de continuar.',
        ],
        'register' => [
            'head'        => 'Registar',
            'title'       => 'Criar uma conta',
            'description' => 'Insira os seus dados para criar uma nova conta',
        ],
        'reset_password' => [
            'head'        => 'Redefinição de senha',
            'title'       => 'Redefinir senha',
            'description' => 'Por favor, insira a sua nova senha',
        ],
        'two_factor_challenge' => [
            'head'                             => 'Autenticação de dois fatores',
            'title_authentication_code'        => 'Código de autenticação',
            'title_recovery_code'              => 'Código de recuperação',
            'description_authentication_code'  => 'Insira o código de autenticação fornecido pela sua aplicação de autenticação.',
            'description_recovery_code'        => 'Confirme o acesso à sua conta inserindo um dos seus códigos de recuperação de emergência.',
        ],
        'verification_notice' => [
            'head'        => 'Verificação de email',
            'title'       => 'Verificar endereço de email',
            'description' => 'Por favor, verifique o seu endereço de email clicando no link que enviámos para o seu email.',
        ],
        'invitation_register' => [
            'head'        => 'Registar',
            'title'       => 'Criar uma conta',
            'description' => 'Insira os seus dados para criar uma nova conta',
        ],
        'set_password' => [
            'head'        => 'Definir senha',
            'title'       => 'Redefinir senha',
            'description' => 'Por favor, defina uma nova senha',
        ],
    ],
    
    /* ------------------------------------------------------------------
     | Labels for form fields
     | ------------------------------------------------------------------ */
    'label' => [
        'login' => [
            'email'    => 'Endereço de email',
            'password' => 'Senha',
            'remember' => 'Lembrar-me',
        ],
        'confirm_password' => [
            'password' => 'Senha',
        ],
        'register' => [
            'name'                  => 'Nome completo',
            'email'                 => 'Endereço de email',
            'password'              => 'Senha',
            'password_confirmation' => 'Confirmar senha',
        ],
        'reset_password' => [
            'email'                 => 'Endereço de email',
            'password'              => 'Senha',
            'password_confirmation' => 'Confirmar senha',
        ],
        'two_factor_challenge' => [
            'code'          => 'Código de autenticação',
            'recovery_code' => 'Código de recuperação',
        ],
        'invitation_register' => [
            'name'                  => 'Nome completo',
            'email'                 => 'Endereço de email',
            'password'              => 'Senha',
            'password_confirmation' => 'Confirmar senha',
        ],
        'set_password' => [
            'email'                 => 'Endereço de email',
            'password'              => 'Senha',
            'password_confirmation' => 'Confirmar senha',
        ],
    ],
    
    /* ------------------------------------------------------------------
     | Buttons
     | ------------------------------------------------------------------ */
    'button' => [
        'login'                => 'Entrar',
        'forgot_password'      => 'Enviar link de redefinição',
        'confirm_password'     => 'Confirmar senha',
        'register'             => 'Criar conta',
        'reset_password'       => 'Redefinir senha',
        'two_factor_challenge' => 'Continuar',
        'verification_notice'  => 'Reenviar email de verificação',
        'logout'               => 'Sair',
        'invitation_register'  => 'Criar conta',
        'set_password'         => 'Guardar senha',
    ],
    
    /* ------------------------------------------------------------------
     | Placeholders for inputs
     | ------------------------------------------------------------------ */
    'placeholder' => [
        'login' => [
            'email'    => 'exemplo@email.com',
            'password' => 'Insira a sua senha',
        ],
        'confirm_password' => [
            'password' => 'Insira a sua senha',
        ],
        'register' => [
            'name'                  => 'Nome completo',
            'email'                 => 'email@example.com',
            'password'              => 'Senha',
            'password_confirmation' => 'Confirmar senha',
        ],
        'reset_password' => [
            'password'              => 'Senha',
            'password_confirmation' => 'Confirmar senha',
        ],
        'two_factor_challenge' => [
            'recovery_code' => 'Insira o código de recuperação',
        ],
        'invitation_register' => [
            'name'                  => 'Nome completo',
            'password'              => 'Senha',
            'password_confirmation' => 'Confirmar senha',
        ],
        'set_password' => [
            'password'              => 'Senha',
            'password_confirmation' => 'Confirmar senha',
        ],
    ],
    
    /* ------------------------------------------------------------------
     | Links
     | ------------------------------------------------------------------ */
    'link' => [
        'forgot_password' => 'Esqueceu a senha?',
        'register'        => 'Registar',
        'no_account'      => 'Ainda não tem uma conta?',
        'back_to_login'   => 'Voltar ao acesso',
        'or_back_to_login'=> 'Lembra da senha?',
        'have_account'    => 'Já tem uma conta?',
        'login'           => 'Entrar',
        'logout'          => 'Sair',
        'two_factor_challenge' => [
            'toggle_authentication_code' => 'entrar usando um código de autenticação',
            'toggle_recovery_code'       => 'entrar usando um código de recuperação',
            'or'                         => 'ou pode',
        ],
    ],

    /* ------------------------------------------------------------------
     | Hints next to form fields
     | ------------------------------------------------------------------ */
    'hint' => [
        // La lunghezza minima di ogni password nuova (Coda 262): `Password::defaults()`.
        'password_min' => 'Pelo menos 10 caracteres.',
    ],

    /* ------------------------------------------------------------------
     | A janela que volta a pedir a senha (Coda 404): aparece sobre a página
     | quando uma ação sensível a exige, e a ação recomeça sozinha.
     | ------------------------------------------------------------------ */
    'confirm_password_dialog' => [
        'title'          => 'Confirme a sua senha',
        'description'    => 'Para continuar, introduza novamente a sua senha. Depois de confirmar, a ação que pediu recomeça sozinha, sem ter de reescrever nada. Se cancelar, não é executada e o que escreveu fica como está.',
        'cancel'         => 'Cancelar',
        'confirm'        => 'Confirmar',
        'too_many'       => 'Demasiadas tentativas em pouco tempo: tente novamente dentro de um minuto.|Demasiadas tentativas em pouco tempo: tente novamente dentro de :count minutos.',
        'too_many_later' => 'Demasiadas tentativas em pouco tempo: tente novamente mais tarde.',
        'error_generic'  => 'Não foi possível verificar a senha. Tente novamente.',
        'session_ended'  => 'A sessão expirou: recarregue a página e, se necessário, inicie sessão novamente.',
    ],

    /* ------------------------------------------------------------------
     | Status Messages
     | ------------------------------------------------------------------ */
    'status' => [
        'verification_link_sent' => 'Um novo link de verificação foi enviado para o endereço de email utilizado no registo.',
        'verification_required'  => 'Verifique o seu endereço de email para continuar.',
        'already_verified'       => 'O seu endereço de email já foi verificado.',
    ],

    /* ------------------------------------------------------------------
     | Página do código ao iniciar sessão (verificação em dois passos)
     | ------------------------------------------------------------------ */
    'codice' => [
        'titolo'              => 'O código da aplicação',
        'testo'               => 'Abra a aplicação de códigos e escreva os seis dígitos junto ao KondoManager.',
        'entra'               => 'Entrar',
        'usa_recupero'        => 'Não tem o telemóvel? Use um código de recuperação',
        'sbagliato'           => 'Conta errada?',
        'torna'               => 'Voltar ao início de sessão',
        'recupero_titolo'     => 'Um código de recuperação',
        'recupero_testo'      => 'Um dos oito que guardou quando ativou os dois passos.',
        'recupero_campo'      => 'O código de recuperação',
        'recupero_segnaposto' => 'ex. k7p2-m9xq',
        'usa_app'             => 'Tenho o telemóvel: uso o código da aplicação',
        'recupero_dopo'       => 'Depois de entrar, gere «Novos códigos de recuperação».',
        'cifra'               => 'Dígito :numero de 6',
    ],
];