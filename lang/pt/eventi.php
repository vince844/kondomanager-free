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
    'success_approve_event'              => "O evento da agenda foi aprovado com sucesso.",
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
        'reminders_desc'  => 'Evite atrasos e penalizações monitorizando as datas limite e programando intervenções atempadamente.',
        'tracking_title'  => 'Acompanhamento de Atividades',
        'tracking_desc'   => 'Verifique o estado de conclusão de várias tarefas e mantenha um histórico das operações concluídas.',
    ]

];