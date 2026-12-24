<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

return [
    /* ------------------------------------------------------------------
     | Backend notifications
     | ------------------------------------------------------------------ */
    'success_create_user'        => 'O novo utilizador foi criado com sucesso.',
    'error_create_user'          => 'Ocorreu um erro durante a criação do novo utilizador.',
    'success_update_user'        => 'O utilizador foi atualizado com sucesso.',
    'error_update_user'          => 'Ocorreu um erro durante a atualização do utilizador.',
    'success_delete_user'        => 'O utilizador foi eliminado com sucesso.',
    'error_delete_user'          => 'Ocorreu um erro durante a eliminação do utilizador.',
    'success_send_user_invite'   => 'O convite foi enviado com sucesso.',
    'error_send_user_invite'     => 'Ocorreu um erro durante o envio do convite ao utilizador.',
    'esito_invio'                => [
        'partiti'            => '{0} Nenhum convite enviado.|{1} Um convite enviado.|[2,*] :count convites enviados.',
        'rimasti_fuori'      => 'Ficaram de fora:',
        'account'            => ':email já tem uma conta: não é preciso convite. Associe-a aos condomínios a partir da sua ficha, na lista de contactos.',
        'account_senza_dati' => ':email já tem uma conta, mas ainda não guardou os seus dados: quando o fizer, encontra-a na lista de contactos e associa-a a partir da sua ficha.',
        'invitato'           => ':email já tem um convite pendente: expira a :data.',
    ],
    'rinnovo'                    => [
        'fatto'       => 'Convite renovado: um novo foi enviado para :email, que vence em :data.',
        'non_scaduto' => 'O convite para :email não venceu: ainda está pendente.',
        'accettato'   => 'O convite para :email já foi aceito: não é renovado.',
        'errore'      => 'Não foi possível renovar o convite.',
    ],
    'inviti_in_blocco'           => [
        'eliminati' => '{1} :count convite excluído.|[2,*] :count convites excluídos.',
        'rinnovati' => '{1} :count convite renovado: um novo foi enviado, válido por três dias.|[2,*] :count convites renovados: novos foram enviados, válidos por três dias.',
        'nessuna'   => 'Nenhum convite alterado.',
        'escluse'   => '{1} Para :count não: não venceu, já foi aceito ou o endereço já tem uma conta.|[2,*] Para :count não: não venceram, já foram aceitos ou os endereços já têm uma conta.',
        'rifiutate' => '{1} Para :count não: o convite não existe mais.|[2,*] Para :count não: os convites não existem mais.',
    ],
    'indirizzo_non_valido'       => ':input não é um endereço de email válido.',
    'success_delete_user_invite' => 'O convite foi eliminado com sucesso.',
    'error_delete_user_invite'   => 'Ocorreu um erro durante a eliminação do convite.',
    'success_suspend_user'       => 'O utilizador foi suspenso com sucesso.',
    'error_suspend_user'         => 'Ocorreu um erro ao tentar suspender o utilizador.',
    'success_unsuspend_user'     => 'O utilizador foi reativado com sucesso.',
    'error_unsuspend_user'       => 'Ocorreu um erro ao tentar reativar o utilizador.',
    'success_verify_user'        => 'O utilizador foi verificado com sucesso.',
    'success_revoke_verify_user' => 'A verificação do utilizador foi revogada.',
    'error_verify_user'          => 'Ocorreu um erro durante a verificação do utilizador.',
    'error_email_not_sent'       => 'O utilizador foi criado corretamente, mas não foi possível enviar o email de convite.',

    /* ------------------------------------------------------------------
     | Front‑end strings (headings, titles, descriptions)
     | ------------------------------------------------------------------ */
    'header' => [
        'list_users_head'                    => 'Lista de utilizadores',
        'list_roles_head'                    => 'Gestão de Papéis',
        'list_roles_description'             => 'Defina e gira os níveis de acesso para cada tipo de utilizador.',
        'list_permissions_head'              => 'Lista de Permissões',
        'list_permissions_description'       => 'Visualize todas as permissões disponíveis na aplicação.',
        'list_invites_head'                  => 'Lista de Convites',
        'list_invites_description'           => 'Monitorize os convites enviados a novos condóminos e fornecedores e o seu estado.',
        'edit_user_head'                     => 'Editar utilizador',
        'new_user_head'                      => 'Criar novo utilizador',
        'new_user_title'                     => 'Criar novo utilizador',
        'new_user_description'               => 'A seguir pode criar um novo utilizador. Pode atribuir um papel, um registo e permissões específicas para este utilizador',
        'permissions_title'                  => 'Permissões herdadas do papel',
        'permissions_description_line_1'     => 'Estas permissões são herdadas através do papel',
        'permissions_description_line_2'     => 'e serão atribuídas automaticamente ao utilizador',
        'additional_permissions_title'       => 'Permissões adicionais',
        'additional_permissions_description' => 'Permissões atribuídas diretamente ao utilizador, além das do papel',
        'new_invite_head' => 'Criar novo convite',
        'new_invite_title' => 'Convidar a registar-se',
        'new_invite_description' => 'Quem recebe o convite regista-se com o link do email e encontra os condomínios que escolher aqui. O convite é válido durante três dias.',
    ],

    /* ------------------------------------------------------------------
     | Table
     | ------------------------------------------------------------------ */
    'table' => [
        'name'               => 'Nome e apelido',
        'email'              => 'Endereço de correio eletrónico',
        'role'               => 'Perfil',
        'permissions'        => 'Permissões',
        'anagrafica'         => 'Registo',
        'no_anagrafica'      => 'Sem registo',
        'status'             => 'Estado',
        'last_login'         => 'Último acesso',
        'never_logged_in'    => 'nunca',
        'suspended'          => 'Suspenso',
        'active'             => 'Ativo',
        'actions'            => 'Ações',
        'filter'             => 'Filtrar por nome...',
        'selected'           => 'selecionados',
        'loading'            => 'A carregar...',
        'no_results'         => 'Sem resultados.',
        'clear_all_filters'  => 'Remover filtros',
        'no_permissions'     => 'Nenhuma permissão',
        'verified_tooltip'   => 'Utilizador verificado - clique para revogar verificação',
        'unverified_tooltip' => 'Utilizador não verificado - clique para verificar',
        'verified_label'     => 'Utilizador verificado',
        'unverified_label'   => 'Utilizador não verificado',
        // Coda 398: il filtro «Verifica» accanto a «Stato».
        'verification'       => 'Verificação',
        'verified'           => 'Verificados',
        'unverified'         => 'Não verificados',
    ],
    /* ------------------------------------------------------------------
     | Stats: le card sopra l'elenco (Coda 398)
     | ------------------------------------------------------------------ */
    'stats' => [
        'total'          => 'Total de utilizadores',
        'to_verify'      => 'Por verificar',
        'suspended'      => 'Suspensos',
        'total_hint'     => 'Mostrar todos os utilizadores, sem filtros',
        'to_verify_hint' => 'Mostrar os utilizadores com o correio eletrónico por verificar',
        'suspended_hint' => 'Mostrar os utilizadores suspensos',
    ],

    /* ------------------------------------------------------------------
     | Labels for fields
     | ------------------------------------------------------------------ */
    'label' => [
        'name'                         => 'Nome completo',
        'email'                        => 'Endereço de correio eletrónico',
        'role'                         => 'Papel do utilizador',
        'resident'                     => 'Registo associado',
        'permissions'                  => 'Permissões adicionais',
        'permission_notice'            => 'As permissões do papel selecionado são herdadas automaticamente',
        'permissions_assigned'         => 'Permissões do utilizador',
        'permissions_assigned_to_user' => 'Permissões atribuídas a :name',
        'permissions_count'            => ':count permissões',
        'invite_emails' => 'Endereços de email',
        'invite_buildings' => 'Condomínios',
        // Coda 258, decisione 134.1: sulla scheda di un account fuori dalla portata di chi la apre.
        'fuori_portata' => 'Só um administrador gere esta conta: tem um papel diferente de «utente» e «fornitore», ou permissões adicionais que não tem.',
        'solo_chi_ha_il_permesso' => 'Só a pode retirar quem tem esta permissão.',
    ],

    /* ------------------------------------------------------------------
     | Placeholders
     | ------------------------------------------------------------------ */
    'placeholder' => [
        'name'        => 'Inserir nome completo',
        'email'       => 'Inserir endereço de correio eletrónico',
        'role'        => 'Selecionar papel do utilizador',
        'resident'    => 'Selecionar registo',
        'permissions' => 'Selecionar permissões adicionais',
        'invite_emails' => 'Escreva um endereço e prima Enter',
        'invite_buildings' => 'Selecione condomínios',
    ],

    /* ------------------------------------------------------------------
     | Actions
     | ------------------------------------------------------------------ */
    'actions' => [
        'new_user'      => 'Criar utilizador',
        'edit_user'     => 'Editar',
        'save_user'     => 'Guardar',
        'delete_user'   => 'Eliminar',
        'suspend_user'  => 'Suspender',
        'activate_user' => 'Ativar',
        'invite_user'   => 'Reenviar convite',
        'send_invite' => 'Enviar convite',
        'send_invites' => 'Enviar :count convites',
    ],

    /* ------------------------------------------------------------------
     | Tooltips / Hover cards
     | ------------------------------------------------------------------ */
    'tooltip' => [
        'role_line_1' => 'Selecione o papel a atribuir ao utilizador. Um administrador escolhe entre todos os papéis, incluindo os personalizados; quem não é administrador atribui só «utente» e «fornitore».',
        'role_line_2' => 'As permissões associadas ao papel serão herdadas automaticamente.',
        'resident'    => 'Selecione o registo a associar ao utilizador. O registo associado poderá aceder ao sistema com as credenciais do utilizador criado e consultar os seus dados e os relacionados.',
        'permissions' => 'Selecione permissões específicas a atribuir ao utilizador além das herdadas do papel selecionado.',
        'resident_drawer_desc' => 'Detalhes do registo associado a este utilizador.',
        'invite_emails' => 'Pode convidar várias pessoas de uma vez: escreva um endereço, prima Enter e escreva o seguinte. Cada endereço recebe o seu próprio convite.',
        'invite_buildings' => 'Os condomínios que quem se registar poderá consultar, depois de verificar o seu endereço de email.',
    ],

    /* ------------------------------------------------------------------
     | Dialogs
     | ------------------------------------------------------------------ */
    'dialogs' => [
        'no_users_created'         => 'Ainda não foi criado nenhum utilizador',
        'delete_user_title'        => 'Tem a certeza de que pretende eliminar este utilizador?',
        'delete_user_description'  => 'Esta ação é irreversível. As suas ocorrências e comunicações ficam, com os seus anexos e com autor «utilizador eliminado».',
        'invite_user_title'        => 'Tem a certeza de que pretende reenviar o convite a este utilizador?',
        'invite_user_description'  => 'O utilizador receberá um email com um novo link para criar uma nova palavra-passe. Se já tinha uma palavra-passe, deixa de ser válida assim que enviar o email.',
    ],

    /* ------------------------------------------------------------------
     | Empty states
     | ------------------------------------------------------------------ */
    'empty_state' => [
        'inherited_permissions'   => 'Nenhuma permissão herdada do papel',
        'additional_permissions'  => 'Nenhuma permissão adicional atribuída',
        'no_assigned_permissions' => 'Nenhuma permissão atribuída',
    ],

    /* ------------------------------------------------------------------
     | Badges (labels/statuses)
     | ------------------------------------------------------------------ */
    'badge' => [
        'previously_direct' => 'atribuído anteriormente',
        'anche_dal_ruolo' => 'também dado pelo perfil',
        'anche_aggiuntivo' => 'também adicional',
    ],

    'roles' => [
        'admin' => 'Administrador',
        'collaborator' => 'Colaborador',
        'supplier' => 'Fornecedor',
        'user' => 'Utilizador',
    ],

    /* ------------------------------------------------------------------
     | Layout
     | ------------------------------------------------------------------ */
    'layout' => [
        'heading_title'       => 'Gestão de Utilizadores',
        'heading_description' => 'Abaixo encontra-se uma lista de utilizadores registados, papéis, permissões e convites',
    ],

    /* ------------------------------------------------------------------
     | Guides
     | ------------------------------------------------------------------ */
    'guides' => [
        'button'        => 'Guia',
        'users_title' => 'Utilizadores e Acessos',
        'users_desc'  => 'Faça a gestão de quem tem acesso à plataforma e respetivos registos.',
        'roles_title' => 'Papéis e Permissões',
        'roles_desc'  => 'Defina os níveis de autorização para proteger dados sensíveis.',
        'invites_title' => 'Convites',
        'invites_desc'  => 'Envie e gira convites para novos condóminos e fornecedores.',
    ],

    // Ações em bloco da lista (decisão 952).
    'in_blocco' => [
        'sospesi' => '{1} :count utilizador suspenso.|[2,*] :count utilizadores suspensos.',
        'riattivati' => '{1} :count utilizador reativado.|[2,*] :count utilizadores reativados.',
        'accesso' => '{1} Email do primeiro acesso enviado a :count utilizador.|[2,*] Email do primeiro acesso enviado a :count utilizadores.',
        'nessuna' => 'Nenhum utilizador alterado.',
        'escluse' => '{1} Para :count não: já entrou, o acesso reenvia-se a partir do seu cartão.|[2,*] Para :count não: já entraram, o acesso reenvia-se a partir dos seus cartões.',
        'rifiutate' => '{1} Para :count não: a sua própria conta, o último administrador ativo ou uma conta que não pode gerir.|[2,*] Para :count não: a sua própria conta, o último administrador ativo ou contas que não pode gerir.',
        'portale_spento' => '{1} Para :count não: o portal dos condóminos está desligado e o convite a um condómino não é enviado. Para enviá-lo, liga o portal nas Definições gerais.|[2,*] Para :count não: o portal dos condóminos está desligado e os convites aos condóminos não são enviados. Para enviá-los, liga o portal nas Definições gerais.',
        'csv' => [
            'file' => 'utilizadores.csv',
            'nome' => 'Nome completo',
            'email' => 'Email',
            'ruolo' => 'Função',
            'stato' => 'Estado',
            'attivo' => 'Ativo',
            'sospeso' => 'Suspenso',
            'verificata' => 'Email verificado',
            'si' => 'Sim',
            'no' => 'Não',
            'ultimo_accesso' => 'Último acesso',
            'mai' => 'Nunca entrou',
            'registrazione' => 'Data de registo',
            'anagrafica' => 'Ficha',
        ],
    ],
];
