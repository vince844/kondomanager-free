<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// Le richieste del condòmino allo studio dal profilo del portale (1.13.0-beta.5, tappa 11; decisioni 709 e 1480): le risposte del server e le email. Le parole delle pagine stanno in `portale.php`.
return [
    'eliminazione' => [
        'duplicata' => 'Você já pediu para excluir a conta: a administração responde por email.',
        'mandata' => 'Pedido enviado: a administração responde por email.',
        'annullata' => 'Pedido cancelado: a sua conta fica como está.',
    ],
    'correzione' => [
        'mandata' => 'Pedido enviado: a administração atualiza os seus dados depois de verificá-los.',
        'annullata' => 'Pedido de correção cancelado.',
    ],
    'compito' => [
        'fatto_rifiutato' => 'Esta tarefa não tem «Feito»: a conta é excluída na lista de utilizadores com «Excluir»; para responder sem excluí-la escolha «Não é mais necessário» e escreva o motivo, que a pessoa recebe por email.',
    ],
    'campi' => [
        'convocazioni' => 'PEC ou endereço para as convocações',
        'rate' => 'Email para parcelas e recibos',
        'indirizzo' => 'Endereço de residência',
        'telefono' => 'Telefone ou celular',
        'anagrafica' => 'Dados pessoais ou unidades',
        'altro' => 'Outro',
    ],
    'riepilogo' => [
        'convocazioni' => 'Convocações: :valore',
        'rate' => 'Email das parcelas: :valore',
        'telefono' => 'Telefone: :valore',
    ],
    'studio' => [
        'subject_eliminazione' => 'Pedido para excluir uma conta: :nome',
        'subject_correzione' => 'Pedido de correção dos dados: :nome',
        'line_eliminazione' => ':nome (:email) pediu em :giorno para excluir a sua conta do portal.',
        'line_correzione' => ':nome (:email) pediu em :giorno para corrigir os seus dados: :campi.',
        'line_palazzo' => 'O condomínio: :palazzo.',
        'line_riepilogo' => 'O que escreve: :riepilogo',
        'come_eliminazione' => 'Exclua a conta na lista de utilizadores com «Excluir», ou responda com «Não é mais necessário» e o motivo: a pessoa recebe a resposta por email.',
        'come_correzione' => 'Atualize o cadastro e marque a tarefa como feita, ou responda com «Não é mais necessário» e o motivo.',
        'action' => 'Abrir «A fazer»',
    ],
    'persona' => [
        'subject_eliminata' => 'A sua conta foi excluída',
        'line_eliminata' => 'A administração excluiu a sua conta do portal, como você pediu em :giorno.',
        'line_dati' => 'Os seus dados no condomínio ficam com a administração, que os guarda para a gestão.',
        'subject_risposta' => 'O seu pedido para excluir a conta',
        'line_risposta' => 'A administração respondeu ao pedido para excluir a conta que você enviou em :giorno, e não a excluiu.',
        'line_motivo' => 'O motivo: «:motivo»',
        'line_entra' => 'Você pode continuar entrando no portal como sempre.',
    ],
];
