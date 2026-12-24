<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

return [

    /* ------------------------------------------------------------------
     | Backend notifications
     | ------------------------------------------------------------------ */
    'success_create_event'                => "O novo evento da agenda foi criado com sucesso.",
    'success_create_event_in_moderation'  => "O novo evento da agenda foi criado com sucesso, mas necessita de aprovação pelo administrador.",
    'error_create_event'                  => "Ocorreu um erro durante a criação do novo evento da agenda.",
    'success_delete_event'                => "O evento da agenda foi eliminado com sucesso.",
    'success_update_event'                => "O evento da agenda foi atualizado com sucesso.",
    'error_update_event'                  => "Ocorreu um erro durante a atualização do evento da agenda.",
    'error_sposta_serie'                 => "Esta série, movida assim, já não se repetiria da mesma forma: altere-a em «Editar».",
    'success_approve_event'              => "O evento da agenda foi aprovado com sucesso.",
    'success_unapprove_event'            => "Aprovação retirada: os condóminos não veem o evento até que o aprove de novo.",
    'unapprove_event_not_allowed'        => "As quotas, as tarefas e as assembleias da agenda são escritas pelo programa: a aprovação não se pode retirar.",
    'error_approve_event'                => "Ocorreu um erro durante a aprovação do evento da agenda.",

    /* ------------------------------------------------------------------
     | Front-end strings
     | ------------------------------------------------------------------ */
    'header' => [
        'list_events_head'        => "Lista de prazos da agenda",
        'list_events_title'       => "Lista de próximos prazos na agenda",
        'list_events_description' => "A seguir a tabela com a lista de todos os próximos prazos na agenda do condomínio.",
    ],

    /* ------------------------------------------------------------------
     | Guides
     | ------------------------------------------------------------------ */
    'guides' => [
        'calendar_title'  => 'Planeamento',
        'calendar_desc'   => 'Visualize todos os prazos fiscais, contratuais e de manutenção do condomínio num único local.',
        'reminders_title' => 'Alertas de Prazos',
        'tracking_title'  => 'Acompanhamento de Atividades',
        'tracking_desc'   => 'Verifique o estado de conclusão de várias tarefas e mantenha um histórico das operações concluídas.',
    ],

    // Le azioni in blocco dell'elenco (decisione 946).
    'in_blocco' => [
        'approvati' => '{1} :count evento aprovado.|[2,*] :count eventos aprovados.',
        'gia_approvati' => '{1} :count já estava.|[2,*] :count já estavam.',
        'eliminati' => '{1} :count evento eliminado.|[2,*] :count eventos eliminados.',
        'rinvii_tolti' => '{1} A :count tarefa adiada só foi retirado o adiamento: volta a «A fazer».|[2,*] A :count tarefas adiadas só foi retirado o adiamento: voltam a «A fazer».',
        'rinvii_gia_tolti' => '{1} O adiamento já não existe: a tarefa não foi eliminada. Recarregue a página.|[2,*] Para :count tarefas o adiamento já não existe: não foram eliminadas. Recarregue a página.',
        'escluse' => '{1} Para :count não: altera-se a partir do seu cartão (uma série, uma sessão de assembleia ou um vencimento de prestação).|[2,*] Para :count não: alteram-se a partir do seu cartão (séries, sessões de assembleia, vencimentos de prestações).',
        'nessuna' => 'Nenhum evento alterado.',
        'rifiutate' => '{1} Para :count não: não tem permissão.|[2,*] Para :count não: não tem permissão.',
    ],

    // Le categorie dell'agenda (Coda 936).
    'categorie' => [
        'creata' => "Categoria «:nome» adicionada.",
        'modificata' => "Categoria «:nome» guardada.",
        'eliminata' => "Categoria «:nome» eliminada.",
        'eliminata_e_spostati' => "{1} Categoria «:nome» eliminada: o seu evento está agora em «:dove».|[2,*] Categoria «:nome» eliminada: os seus :count eventos estão agora em «:dove».",
        'spostati' => "{1} O seu evento passou para «:dove».|[2,*] Os seus :count eventos passaram para «:dove».",
        'dove_spostare' => "{1} Tem 1 evento: escolhe a categoria para onde o mover.|[2,*] Tem :count eventos: escolhe a categoria para onde os mover.",
        'nome_preso' => "Já existe uma categoria com este nome.",
        'di_serie' => "É uma categoria de série: muda-se a cor, não se elimina.",
    ],
];
