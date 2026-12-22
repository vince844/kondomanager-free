<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

return [
    /* ------------------------------------------------------------------
     | Backend notifications
     | ------------------------------------------------------------------ */
    'success_create_communication'               => "A nova comunicação foi criada com sucesso.",
    'success_schedule_communication'             => "Comunicação agendada para :date às :time.",
    'success_create_communication_in_moderation' => "A nova comunicação foi criada com sucesso, mas necessita de aprovação pelo administrador.",
    'error_create_communication'                 => "Ocorreu um erro durante a criação da comunicação.",
    'success_update_communication'               => "A comunicação foi atualizada com sucesso.",
    'error_update_communication'                 => "Ocorreu um erro durante a atualização da comunicação.",
    'success_delete_communication'               => "A comunicação foi eliminada com sucesso.",
    'error_delete_communication'                 => "Ocorreu um erro durante a eliminação da comunicação.",
    'success_approve_communication'              => "A comunicação foi aprovada com sucesso.",
    'success_disapprove_communication'           => "A comunicação foi desaprovada com sucesso.",
    'error_approve_communication'                => "Ocorreu um erro durante a aprovação da comunicação.",
    'error_notify_new_communication'             => "A comunicação foi criada, mas ocorreu um erro no envio da notificação.",
    'error_notify_updated_communication'          => "A comunicação foi atualizada, mas ocorreu um erro no envio da notificação.",
    'error_notify_approved_communication'        => "A comunicação foi aprovada, mas ocorreu um erro no envio da notificação.",

    /* ------------------------------------------------------------------
     | Front-end strings (headings, titles, descriptions)
     | ------------------------------------------------------------------ */
    'header' => [
        'list_communications_head'          => "Lista de comunicações do quadro",
        'list_communications_title'         => "Lista de comunicações do quadro",
        'list_communications_description'   => "A seguir a tabela com a lista de todas as comunicações guardadas no quadro do condomínio",
        'new_communication_head'            => "Criar nova comunicação",
        'new_communication_title'           => "Criar nova comunicação",
        'new_communication_description'     => "Preencha o seguinte formulário para criar uma nova comunicação para o quadro do condomínio",
        'edit_communication_head'           => "Editar comunicação",
        'edit_communication_title'          => "Editar comunicação",
        'edit_communication_description'    => "Preencha o seguinte formulário para editar a comunicação do quadro do condomínio",
        'view_communication_head'           => "Visualizar comunicação",
        'view_communication_title'          => "Detalhe da comunicação",
        'view_communication_description'    => "Visualize o conteúdo e as informações de entrega da mensagem.",
        'widget_communications_title'       => "Comunicações recentes registadas",
        'widget_communications_description' => "Lista das últimas comunicações publicadas no quadro",
    ],

    /* ------------------------------------------------------------------
     | Form Sections (Cards)
     | ------------------------------------------------------------------ */
    'section' => [
        'content_title'    => "Conteúdo da comunicação",
        'content_desc'     => "Detalhes principais da mensagem.",
        'recipients_title' => "Destinatários",
        'recipients_desc'  => "Selecione os condomínios e os registos para os quais enviar a comunicação.",
        'settings_title'   => "Definições de publicação",
        'settings_desc'    => "Gira o estado, a prioridade e as permissões do comunicado.",
    ],

    /* ------------------------------------------------------------------
     | Dialogs
     | ------------------------------------------------------------------ */
    'dialogs' => [
        'delete_communication_title'        => "Tem a certeza de que pretende eliminar esta comunicação?",
        'delete_communication_description'  => "Esta ação é irreversível. Eliminará a comunicação e todos os dados a ela associados.",
        'no_communications'                 => "Nenhuma comunicação",
        'no_communications_created'         => "Ainda não foi criada nenhuma comunicação",
        'no_view_permission'                => "Não possui permissões suficientes para visualizar as comunicações!",
        'no_communications_found'           => "Nenhuma comunicação encontrada.",
        'change_search_criteria'            => "Altere os critérios de pesquisa e tente novamente.",
        'cancel_search'                     => "Cancelar pesquisa",
        'loading_error'                     => "Ocorreu um erro durante o carregamento das comunicações. Tente novamente mais tarde.",
        'loading'                           => "A carregar...",
        'try_again'                         => "Tentar novamente",
    ],

    /* ------------------------------------------------------------------
     | Table
     | ------------------------------------------------------------------ */
    // P8 della Fase 1-bis della beta.12: lo scudo dell'approvazione nell'elenco chiede conferma dove il clic ha conseguenze.
    'shield' => [
        'unschedule_title' => 'Retirar a aprovação?',
        'unschedule_description' => 'A comunicação está programada para :date às :time. Ao retirar a aprovação retira-se também a data: não sairá, e ficará à espera de aprovação. Se a aprovar de novo, sai logo.',
        'unschedule_confirm' => 'Retirar a aprovação',
        'publish_title' => 'Aprovar e publicar agora?',
        'publish_description' => 'A comunicação sai logo: os destinatários veem-na no portal.',
        'publish_emails' => 'Saem os emails do aviso para os destinatários que o recebem.',
        'publish_confirm' => 'Aprovar e publicar',
    ],
    'table' => [
        'priority'              => 'Prioridade',
        'status'                => 'Estado',
        'filter_by_title'       => 'Filtrar por título...',
        'title'                 => 'Título',
        'buildings'             => 'Condomínios',
        'residents'             => 'Registos',          
        'visibility'            => 'Visibilidade',
        'selected'              => 'Selecionados',
        'loading'               => 'A carregar...',
        'no_results'            => 'Nenhum resultado encontrado.',
        'clear_all_filters'     => 'Limpar todos os filtros',
        'sort_asc'              => 'Ascendente',
        'sort_desc'             => 'Descendente',
        'approved_tooltip'      => 'Aprovada - clique para remover aprovação',
        'unapproved_tooltip'    => 'Não aprovada - clique para aprovar',
        'actions'               => 'Ações',
    ],

    /* ------------------------------------------------------------------
     | Stats
     | ------------------------------------------------------------------ */
    'stats' => [
        'low_priority'      => "Prioridade baixa",
        'medium_priority'   => "Prioridade média",
        'high_priority'     => "Prioridade alta",
        'urgent_priority'   => "Prioridade urgente",
        'open_tickets'      => "Ocorrências abertas",    
    ],

    /* ------------------------------------------------------------------
     | Labels
     | ------------------------------------------------------------------ */
    'label' => [
        'subject'           => 'Assunto da comunicação',
        'description'       => 'Descrição da comunicação',
        'visibility'        => 'Visibilidade da comunicação',
        'priority'          => 'Prioridade da comunicação',
        'buildings'         => 'Condomínios',
        'residents'         => 'Registos',
        'comments'          => 'Permitir comentários',
        'commenti_moderati' => 'Comentários em moderação',
        'ask_acknowledgement' => 'Pedir tomada de conhecimento',
        'featured'          => 'Comunicação em destaque',
        'notify_update'     => 'Avisar por email quem já recebeu esta comunicação',
        'private'           => 'Criar comunicação como privada',
        'administrator'     => 'Administrador',
        'none'              => 'Nenhuma',
        'published'         => 'Publicado no quadro',
        'draft_hidden'      => 'Rascunho / Oculto',
        'interactions'      => 'Interações',
        'comments_enabled'  => 'Comentários ativados',
        'comments_disabled' => 'Comentários desativados',
        // La scheda: il testo lungo, le interazioni e i destinatari (decisione 467).
        'read_more'         => 'Ler tudo',
        'read_less'         => 'Ler menos',
        'in_evidenza'       => 'Em destaque',
        'recipients'        => 'Destinatários',
        'destinatari_condomini' => '{1} :count condomínio|[2,*] :count condomínios',
        'destinatari_persone'   => '{1} :count pessoa|[2,*] :count pessoas',
        'destinatari_privata'   => 'Privada, com o escritório',
    ],

    /* ------------------------------------------------------------------
     | Placeholders
     | ------------------------------------------------------------------ */
    'placeholder' => [
        'subject'       => 'Inserir assunto da comunicação',
        'description'   => 'Inserir descrição da comunicação',
        'visibility'    => 'Selecionar visibilidade',
        'priority'      => 'Selecionar prioridade',
        'buildings'     => 'Selecionar condomínios',
        'residents'     => 'Selecionar registos',
    ],

    /* ------------------------------------------------------------------
     | Priority
     | ------------------------------------------------------------------ */
    'priority' => [
        'low'       => 'Baixa',
        'medium'    => 'Média',
        'high'      => 'Alta',
        'urgent'    => 'Urgente',
    ],

    /* ------------------------------------------------------------------
     | Visibility
     | ------------------------------------------------------------------ */
    'visibility' => [
        'public'        => 'Pública',
        'private'       => 'Privada',
        'created_on'    => 'Criada em',
        'sent_on_by'    => 'Enviada :date por :name',
    ],

    /* ------------------------------------------------------------------
     | Actions
     | ------------------------------------------------------------------ */
    'actions' => [
        'new_communication'         => 'Criar aviso',
        'edit_communication'        => 'Editar',
        'delete_communication'      => 'Eliminar',
        'save_communication'        => 'Guardar',
        'save'                      => 'Guardar',
        'list_communications'       => 'Lista',
        'show_more'                 => 'Mostrar tudo',
        'show_less'                 => 'Mostrar menos',
        'view_all_communications'   => 'Visualizar todas',
        'cancel'                    => 'Cancelar',
        'back'                      => 'Voltar',
        'back_to_list'              => 'Voltar à lista',
    ],

    /* ------------------------------------------------------------------
     | Tooltips
     | ------------------------------------------------------------------ */
    'tooltip' => [
        'visibility'    => 'Um rascunho, ou uma comunicação a aguardar aprovação, não aparece aos condóminos; depois de publicada e aprovada, veem-na os condóminos a quem se dirige.',
        'priority'      => 'Selecione o nível de prioridade com que esta comunicação deve ser tratada. As prioridades podem influenciar a visibilidade ou a urgência no quadro.',
        'comments'      => 'Quando esta opção é selecionada, os comentários serão ativados para esta comunicação.',
        'commenti_moderati' => 'Os comentários escritos pelos destinatários aguardam a aprovação do gabinete antes de ficarem visíveis.',
        'ask_acknowledgement' => 'Abaixo do comunicado o condómino encontrará o botão «Confirmo que li», e na ficha verá quem confirmou e quem não confirmou. Não tem valor legal.',
        'ask_acknowledgement_email' => 'Ao guardar, o email «Comunicação por confirmar» é enviado a quem já a vê e ainda não confirmou. Não o recebe quem desativou esse aviso.',
        'featured'      => 'As comunicações em destaque são realçadas no quadro para atrair maior atenção.',
        'notify_update' => "Envia um email a quem já era destinatário, a dizer que a comunicação mudou. Deixe-a desligada se estiver a corrigir uma gralha: quem for adicionado agora recebe-a de qualquer forma, porque para ele é nova. Enquanto for um rascunho ou estiver a aguardar aprovação não é enviado nada; quando estiver publicada e aprovada, recebem-na todos os destinatários. Cada email só chega a quem ligou esse aviso.",
        'private'       => 'As comunicações privadas podem ser visualizadas apenas pelos administradores e por si.',
    ],

    /* ------------------------------------------------------------------
     | Breadcrumbs
     | ------------------------------------------------------------------ */
    'breadcrumbs' => [
        'list' => 'Comunicações',
        'new'  => 'Nova comunicação',
        'edit' => 'Editar comunicação',
        'view' => 'Detalhe da comunicação',
    ],

    /* ------------------------------------------------------------------
     | Guides
     | ------------------------------------------------------------------ */
    'guides' => [
        'board_title'      => 'Quadro centralizado',
        'board_desc'       => 'Acompanhe todas as comunicações publicadas e mantenha o histórico organizado por prioridade e estado.',
        'target_title'     => 'Segmentação',
        'target_desc'      => 'Defina condomínios e registos alvo para garantir que cada comunicação chega ao público certo.',
        'delivery_title'   => 'Entrega e aprovação',
        'delivery_desc'    => 'Controle o fluxo de aprovação e publicação para manter a comunicação consistente e segura.',
        'message_title'    => 'Redação da Mensagem',
        'message_desc'     => 'Redija o conteúdo da comunicação definindo um assunto claro e um texto explicativo completo. Certifique-se de que as informações estão estruturadas para garantir a máxima legibilidade.',
        'audience_title'   => 'Seleção de Destinatários',
        'audience_desc'    => 'Identifique com precisão o alvo da sua comunicação. Pode enviar a mensagem para condomínios inteiros ou filtrar registos específicos para comunicações direcionadas e estritamente confidenciais.',
        'priority_title'   => 'Gestão de Prioridades',
        'priority_desc'    => 'Atribua níveis de urgência para destacar as mensagens mais importantes no quadro, decida se pretende destacar o comunicado e gira as permissões de interação ativando ou desativando comentários.',
        'tracking_title'   => 'Leituras',
        'tracking_desc'    => 'Para cada comunicação veja quem confirmou a tomada de conhecimento e, se ativar nas definições gerais, quem a abriu no portal.',
        'history_title'    => 'Histórico Completo',
        'history_desc'     => 'Consulte o arquivo de todas as comunicações anteriores com os respetivos anexos e comentários.',
        'visibility_title' => 'Visibilidade',
        'visibility_desc'  => 'Verifique o estado de publicação e a quem se destina a mensagem.',
    ],

    /* ------------------------------------------------------------------
     | Pubblicazione e privacy (Coda 306)
     | ------------------------------------------------------------------ */
    'publication' => [
        'pending'   => 'A aguardar aprovação',
        'draft'     => 'Rascunho',
        'published' => 'Publicada',
        'scheduled' => 'Agendada',
        'needs_approval' => 'Está a aguardar aprovação: escolher «Publicada» não basta para a mostrar aos condóminos. Vão vê-la quando estiver aprovada, com o escudo ao lado do título na lista de comunicações.',
        'waiting_approver' => 'Está a aguardar aprovação: escolher «Publicada» não basta para a mostrar aos condóminos. Vão vê-la quando for aprovada por quem aprova as comunicações.',
    ],

    'scheduling' => [
        'field_label'        => 'Data e hora de publicação',
        'timezone_hint'      => 'Hora de :timezone.',
        'scheduler_down'     => 'O agendador não parece estar ativo: a comunicação será publicada quando reiniciar. Verifique as configurações do cron.',
        'scheduled_for'      => 'Agendada para :date às :time',
        'date_required'      => 'Escolha a data e a hora de publicação.',
        'must_be_future'     => 'A data de publicação deve ser no futuro.',
        'not_with_published' => 'Uma comunicação publicada imediatamente não tem uma data de publicação agendada.',
        'not_allowed'        => 'Não tem permissão para agendar a publicação.',
        'needs_approval'     => 'Uma comunicação a aguardar aprovação não pode ser agendada: deve ser aprovada primeiro.',
    ],

    'privacy' => [
        'private'      => 'Privada',
        'private_hint' => 'Visível apenas para o autor, as pessoas associadas e o administrador',
        'recipients_required' => 'Uma comunicação privada tem de continuar dirigida a pelo menos um destinatário: sem destinatários só a veria quem a escreveu, além do administrador.',
    ],
    'settings' => [
        'comments_title'              => 'Definições dos comentários',
        'comments_dialog_description' => 'Configure os comentários para esta comunicação.',
        'can_comment'                 => 'Permitir comentários',
        'commenti_moderati'           => 'Comentários em moderação',
    ],
    'readings' => [
        'title'                       => 'Leituras',
        'no_legal_value'              => 'É uma informação para a administração: não tem valor legal.',
        'how_to_enable'               => 'Não é registado nada para este comunicado. Para saber quem o leu, peça a tomada de conhecimento ao editar, ou ative «Registar quando um comunicado é aberto no portal» nas definições gerais.',
        'summary_opened'              => 'Aberto por :count de :total',
        'summary_acknowledged'        => 'Tomado conhecimento por :count de :total',
        'summary_no_access'           => 'Sem acesso ao portal: :count',
        'status_no_access'            => 'Sem acesso ao portal',
        'status_not_opened'           => 'Não aberto',
        'status_not_acknowledged'     => 'Não confirmou',
        'status_opened'               => 'Aberto a :date às :time',
        'status_acknowledged'         => 'Conhecimento tomado a :date às :time',
        'filter_missing'              => 'Quem falta',
        'nobody_missing'              => 'Não falta ninguém.',
        'no_recipients'               => 'Sem destinatários: as leituras são contadas a partir do momento em que o comunicado é publicado.',
        'tracking_off_note'           => 'O registo de aberturas está desativado: aqui constam as registadas anteriormente.',
        'page'                        => 'Página :page de :pages',
        'previous'                    => 'Anterior',
        'next'                        => 'Seguinte',
        'list_opened'                 => 'Aberturas: :count',
        'list_acknowledged'           => 'Tomadas de conhecimento: :count',
        'portal_opened'               => 'A administração pode ver que abriu este comunicado a :date às :time.',
        'confirm_hint'                => 'A administração pede para confirmar que leu este comunicado.',
        'confirm_button'              => 'Confirmo que li',
        'confirmed_on'                => 'Confirmou a tomada de conhecimento a :date às :time.',
    ],

    // Le azioni in blocco dell'elenco (decisione 946).
    'in_blocco' => [
        'approvate' => '{1} :count comunicação aprovada e publicada: os emails do aviso saem como a partir do cartão.|[2,*] :count comunicações aprovadas e publicadas: os emails do aviso saem como a partir do cartão.',
        'gia_approvate' => '{1} :count já estava.|[2,*] :count já estavam.',
        'in_evidenza' => '{1} :count comunicação em destaque.|[2,*] :count comunicações em destaque.',
        'tolte_evidenza' => '{1} :count comunicação retirada do destaque.|[2,*] :count comunicações retiradas do destaque.',
        'eliminate' => '{1} :count comunicação eliminada.|[2,*] :count comunicações eliminadas.',
        'nessuna' => 'Nenhuma comunicação alterada.',
        'rifiutate' => '{1} Para :count não: não tem permissão.|[2,*] Para :count não: não tem permissão.',
    ],
];
