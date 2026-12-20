<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

return [
    /* ------------------------------------------------------------------
     | Backend notifications
     | ------------------------------------------------------------------ */
    'success_create_anagrafica' => 'O novo registo foi criado com sucesso.',
    'error_create_anagrafica'   => 'Ocorreu um erro durante a criação do novo registo.',
    'success_update_anagrafica' => 'O registo foi atualizado com sucesso.',
    'error_update_anagrafica'   => 'Ocorreu um erro durante a atualização do registo.',
    'success_delete_anagrafica' => 'O registo foi eliminado com sucesso.',
    'error_delete_anagrafica'   => 'Ocorreu um erro durante a eliminação do registo.',
    'anagrafica_has_building'   => 'O registo não pode ser eliminado porque está associado a um ou mais condomínios',

    // O portal de uma conta sem registo (CheckHasAnagrafica): a página dos próprios dados diz porque se chega lá.
    'account_without_anagrafica' => 'A sua conta ainda não está associada a um registo: para usar o portal, preencha aqui os seus dados.',

    // As páginas e as ações dos registos do painel, para quem não tem a permissão (AnagraficaPolicy).
    'permessi' => [
        'view' => "Não tem permissões suficientes para ver os registos.",
        'create' => "Não tem permissões suficientes para criar registos.",
        'update' => "Não tem permissões suficientes para modificar os registos.",
        'delete' => "Não tem permissões suficientes para eliminar os registos.",
        // A lista «Destinatários» de comunicações, prazos e documentos (AnagraficaPolicy::sceglieDestinatari).
        'destinatari' => "Não tem permissões suficientes para escolher os destinatários entre os registos.",
    ],

    /* ------------------------------------------------------------------
     | Front‑end strings (headings, titles, descriptions)
     | ------------------------------------------------------------------ */
    'header' => [
        'list_residents_head'         => 'Lista de registos',
        'list_residents_title'        => 'Registos na lista de contactos',
        'list_residents_description'  => 'A seguir a tabela com a lista de todos os registos na lista de contactos',
        'new_resident_head'           => 'Criar registo',
        'new_resident_title'          => 'Criar novo registo',
        'new_resident_description'    => 'Preencha o seguinte formulário para criar um novo registo',
        'edit_resident_head'          => 'Editar registo',
        'edit_resident_title'         => 'Editar registo',
        'edit_resident_description'   => 'Preencha o seguinte formulário para editar o registo na lista de contactos',
        'resident_info_heading'       => 'Dados pessoais',
        'resident_info_description'   => 'A seguir pode especificar os dados pessoais gerais do registo',
        'resident_fiscal_heading'     => 'Dados fiscais',
        'resident_fiscal_description' => 'A seguir pode especificar os dados fiscais do registo',
    ],

    /* ------------------------------------------------------------------
     | Table
     | ------------------------------------------------------------------ */
    'table' => [
        'name'      => 'Nome completo',
        'contacts'  => 'Contatos',
        'address'   => 'Morada',
        'buildings' => 'Condomínios',
        'actions'   => 'Ações',
        'filter'    => 'Filtrar por nome...',
        'click_to_view' => 'Clique para visualizar',
        'no_contacts'  => 'Sem contacto',
    ],

    /* ------------------------------------------------------------------
     | Actions
     | ------------------------------------------------------------------ */
    'actions' => [
        'new_resident'    => 'Criar',
        'edit_resident'   => 'Editar',
        'delete_resident' => 'Eliminar',
        'save_resident'   => 'Guardar',
        'list_residents'  => 'Lista',
        'back_to_dashboard' => 'Voltar ao painel',
    ],

    /* ------------------------------------------------------------------
     | Labels for form fields
     | ------------------------------------------------------------------ */
    'label' => [
        'name'              => 'Nome completo',
        'address'           => 'Morada de residência',
        'telephone'         => 'Telefone fixo',
        'mobile'            => 'Telemóvel',
        'primary_email'     => 'Endereço de correio eletrónico principal',
        'secondary_email'   => 'Endereço de correio eletrónico secundário',
        'pec'               => 'Endereço de correio eletrónico certificado (PEC)',
        'document_type'     => 'Tipo de documento',
        'document_number'   => 'Número do documento',
        'document_expiry'   => 'Data de validade do documento',
        'fiscal_code'       => 'Número de contribuinte',
        'birth_place'       => 'Local de nascimento',
        'birthday'          => 'Data de nascimento',
        'buildings'         => 'Condomínios',
        'notes'             => 'Notas adicionais',
        'passport'          => 'Passaporte',
        'id_card'           => 'Cartão de cidadão',
    ],

    /* ------------------------------------------------------------------
     | Placeholders for inputs
     | ------------------------------------------------------------------ */
    'placeholder' => [
        'name'              => 'Inserir nome completo',
        'address'           => 'Inserir morada de residência',
        'telephone'         => 'Inserir número de telefone fixo',
        'mobile'            => 'Inserir número de telemóvel',
        'primary_email'     => 'Inserir endereço de correio eletrónico principal',
        'secondary_email'   => 'Inserir endereço de correio eletrónico secundário',
        'pec'               => 'Inserir endereço de correio eletrónico certificado (PEC)',
        'document_type'     => 'Selecionar tipo de documento',
        'document_number'   => 'Inserir número do documento',
        'document_expiry'   => 'Data de validade do documento',
        'fiscal_code'       => 'Inserir número de contribuinte',
        'birth_place'       => 'Inserir local de nascimento',
        'birthday'          => 'Inserir data de nascimento',
        'buildings'         => 'Selecionar condomínios',
        'notes'             => 'Inserir uma nota adicional',
    ],

    /* ------------------------------------------------------------------
     | Tooltips
     | ------------------------------------------------------------------ */
    'tooltip' => [
        'buildings_header'      => 'Selecionar e associar condomínios',
        'buildings_description' => 'Pode selecionar um ou mais condomínios para associar a este registo. Isto permitirá que o registo visualize os dados dos condomínios associados.',
        'buildings_missing_registered_only' => "Aqui só aparecem os condomínios já registados no sistema.",
        'system_notifications'  => 'Notificações de sistema',
        'primary_email_desc'    => 'Todas as notificações do sistema para este registo (ex. novos tickets) serão enviadas para este endereço. O endereço de correio eletrónico que o utilizador associado utiliza para iniciar sessão pode ser diferente.',
        'secondary_email_desc'  => 'Endereço adicional para receber uma cópia das notificações de sistema enviadas para este registo.',
    ],

    /* ------------------------------------------------------------------
     | Dialogs
     | ------------------------------------------------------------------ */
    'dialogs' => [
        'delete_resident_title'       => 'Tem a certeza de que pretende eliminar este registo?',
        'delete_resident_description' => 'Esta ação é irreversível. Eliminará o registo e todos os dados associados.',
        'no_residents_created'        => 'Ainda não foi criado nenhum registo',
    ],

    /* ------------------------------------------------------------------
     | Page Guides (Cards)
     | ------------------------------------------------------------------ */
    'guides' => [
        'centralized_book_title' => 'Lista de Contactos Centralizada',
        'centralized_book_desc'  => 'Faça a gestão de todos os contactos (proprietários, inquilinos, fornecedores) do seu estúdio num único arquivo partilhado.',
        'building_link_title'    => 'Associação de Edifícios',
        'building_link_desc'     => 'Ligue os contactos aos respetivos edifícios para simplificar as sucessões e as atribuições de frações.',
        'fiscal_data_title'      => 'Dados Fiscais e Documentos',
        'fiscal_data_desc'       => 'Mantenha os números de contribuinte e os documentos de identificação atualizados para garantir a conformidade das faturas.',
        'come_si_convoca_desc'   => 'Em «Come si convoca» escolhes como a pessoa é convocada para as assembleias (PEC, carta registada, em mão, fax): vazio, o programa propõe-no a partir dos dados. O e-mail simples não vale.',
    ],
    // Ações em bloco da lista (decisões 941 e 943): a mensagem nomeia quem foi feito e quem não.
    'in_blocco' => [
        'e' => 'e',
        'e_altre' => 'e outras :count',
        'aggiunte' => '{1} :count pessoa adicionada a «:condominio»: :nomi.|[2,*] :count pessoas adicionadas a «:condominio»: :nomi.',
        'nessuna_aggiunta' => 'Nenhuma pessoa adicionada a «:condominio».',
        'gia' => '{1} :nomi já estava.|[2,*] :nomi já estavam.',
        'tolte' => '{1} :count pessoa removida de «:condominio»: :nomi.|[2,*] :count pessoas removidas de «:condominio»: :nomi.',
        'nessuna_tolta' => 'Nenhuma pessoa removida de «:condominio».',
        'restano' => '{1} Para :nomi não: tem unidades neste condomínio.|[2,*] Para :nomi não: têm unidades neste condomínio.',
        'restano_con_dati' => '{1} Para :nomi não: neste condomínio ainda tem quotas por pagar, créditos por usar ou saldos que ainda não estão num plano.|[2,*] Para :nomi não: neste condomínio ainda têm quotas por pagar, créditos por usar ou saldos que ainda não estão num plano.',
        'fuori' => '{1} :nomi não estava neste condomínio.|[2,*] :nomi não estavam neste condomínio.',
        'rifiutate' => '{1} Para :count pessoa não: não a pode editar.|[2,*] Para :count pessoas não: não as pode editar.',
        'csv' => [
            'file' => 'pessoas.csv',
            'nome' => 'Nome',
            'codice_fiscale' => 'Código fiscal',
            'indirizzo' => 'Endereço',
            'email' => 'Email',
            'pec' => 'PEC',
            'telefono' => 'Telefone',
            'cellulare' => 'Celular',
            'condomini' => 'Condomínios',
        ],
    ],
];
