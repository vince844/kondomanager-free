<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// A impressão e a exportação para Excel e CSV das listas de condomínios, pessoas e fornecedores: o cabeçalho da impressão, com o número
// de linhas e os filtros usados. As colunas são as de «Exportar CSV» (`*.in_blocco.csv`).
return [
    'cerca' => 'Pesquisa',
    'nessuna_ricerca' => 'nenhuma pesquisa',
    'ordine' => 'Ordem',
    'a_z' => '(A–Z)',
    'z_a' => '(Z–A)',
    'filtro' => 'Filtro',
    'condominio' => 'Condomínio',
    'tutti_i_condomini' => 'Todos os condomínios',
    'nessuna_riga' => 'Nenhuma linha com estes filtros.',
    'nessuna_riga_scelte' => 'Nenhuma das linhas selecionadas existe já.',
    'anagrafiche' => [
        'titolo' => 'Pessoas',
        'quante' => '{0} Nenhuma pessoa|{1} :count pessoa|[2,*] :count pessoas',
        'scelte' => '{1} :count pessoa selecionada|[2,*] :count pessoas selecionadas',
        'card' => [
            'senza_unita' => 'Sem unidades',
            'non_convocabili' => 'Não convocáveis',
            'senza_portale' => 'Sem acesso ao portal',
        ],
        'ordine' => [
            'nome' => 'Nome',
            'indirizzo' => 'Endereço',
        ],
    ],
    'condomini' => [
        'titolo' => 'Condomínios',
        'quante' => '{0} Nenhum condomínio|{1} :count condomínio|[2,*] :count condomínios',
        'scelte' => '{1} :count condomínio selecionado|[2,*] :count condomínios selecionados',
        'card' => [
            'esercizio_da_chiudere' => 'Exercício por fechar',
            'senza_unita' => 'Sem unidades',
            'senza_codice_fiscale' => 'Sem código fiscal',
        ],
        'ordine' => [
            'nome' => 'Nome',
            'indirizzo' => 'Endereço',
        ],
    ],
    'fornitori' => [
        'titolo' => 'Fornecedores',
        'quante' => '{0} Nenhum fornecedor|{1} :count fornecedor|[2,*] :count fornecedores',
        'scelte' => '{1} :count fornecedor selecionado|[2,*] :count fornecedores selecionados',
        'card' => [
            'da_pagare' => 'A pagar',
            'senza_iban' => 'Sem IBAN',
            'con_ritenuta' => 'Com retenção',
        ],
        'ordine' => [
            'ragione_sociale' => 'Razão social',
            'categoria' => 'Categoria',
            'indirizzo' => 'Endereço',
        ],
        'categoria' => 'Categoria',
        'filtri' => 'Filtros',
        'voci' => [
            'senza_categoria' => 'Sem categoria',
            'senza_contatti' => 'Sem contactos',
            'senza_piva_cf' => 'Sem NIF nem código fiscal',
            'scadute' => 'Com faturas vencidas',
            'senza_fatture' => 'Nenhuma fatura',
            'forfetari' => 'Regime simplificado',
            'non_residenti' => 'Não residentes em Itália',
            'stato_attivo' => 'Estado: ativos',
            'stato_sospeso' => 'Estado: suspensos',
            'stato_cessato' => 'Estado: cessados',
        ],
    ],
];
