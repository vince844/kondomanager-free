<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// Printing and exporting the lists of buildings, people and suppliers to Excel and CSV: the head of the printout, with the number of rows
// and the filters in use. The columns are those of «Export CSV» (`*.in_blocco.csv`).
return [
    'cerca' => 'Search',
    'nessuna_ricerca' => 'no search',
    'ordine' => 'Order',
    'a_z' => '(A–Z)',
    'z_a' => '(Z–A)',
    'filtro' => 'Filter',
    'condominio' => 'Building',
    'tutti_i_condomini' => 'All buildings',
    'nessuna_riga' => 'No rows with these filters.',
    'nessuna_riga_scelte' => 'None of the selected rows exists any more.',
    'anagrafiche' => [
        'titolo' => 'People',
        'quante' => '{0} No people|{1} :count person|[2,*] :count people',
        'scelte' => '{1} :count person selected|[2,*] :count people selected',
        'card' => [
            'senza_unita' => 'Without units',
            'non_convocabili' => 'Cannot be summoned',
            'senza_portale' => 'Without portal access',
        ],
        'ordine' => [
            'nome' => 'Name',
            'indirizzo' => 'Address',
        ],
    ],
    'condomini' => [
        'titolo' => 'Buildings',
        'quante' => '{0} No buildings|{1} :count building|[2,*] :count buildings',
        'scelte' => '{1} :count building selected|[2,*] :count buildings selected',
        'card' => [
            'esercizio_da_chiudere' => 'Financial year to close',
            'senza_unita' => 'Without units',
            'senza_codice_fiscale' => 'Without tax code',
        ],
        'ordine' => [
            'nome' => 'Name',
            'indirizzo' => 'Address',
        ],
    ],
    'fornitori' => [
        'titolo' => 'Suppliers',
        'quante' => '{0} No suppliers|{1} :count supplier|[2,*] :count suppliers',
        'scelte' => '{1} :count supplier selected|[2,*] :count suppliers selected',
        'card' => [
            'da_pagare' => 'To pay',
            'senza_iban' => 'Without IBAN',
            'con_ritenuta' => 'With withholding tax',
        ],
        'ordine' => [
            'ragione_sociale' => 'Company name',
            'categoria' => 'Category',
            'indirizzo' => 'Address',
        ],
        'categoria' => 'Category',
        'filtri' => 'Filters',
        'voci' => [
            'senza_categoria' => 'Without category',
            'senza_contatti' => 'Without contacts',
            'senza_piva_cf' => 'Without VAT number or tax code',
            'scadute' => 'With overdue invoices',
            'senza_fatture' => 'No invoices',
            'forfetari' => 'Flat-rate scheme',
            'non_residenti' => 'Not resident in Italy',
            'stato_attivo' => 'Status: active',
            'stato_sospeso' => 'Status: suspended',
            'stato_cessato' => 'Status: closed',
        ],
    ],
];
