<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// La stampa e l'esportazione in Excel e in CSV degli elenchi di condomini, anagrafiche e fornitori (decisione 1466): la testa della stampa,
// con il numero delle righe e i filtri usati. Le colonne sono quelle di «Esporta CSV» (`*.in_blocco.csv`).
return [
    'cerca' => 'Cerca',
    'nessuna_ricerca' => 'nessuna ricerca',
    'ordine' => 'Ordine',
    'a_z' => '(A–Z)',
    'z_a' => '(Z–A)',
    'filtro' => 'Filtro',
    'condominio' => 'Condominio',
    'tutti_i_condomini' => 'Tutti i condomini',
    'nessuna_riga' => 'Nessuna riga con questi filtri.',
    'nessuna_riga_scelte' => 'Nessuna delle righe scelte c\'è ancora.',
    'anagrafiche' => [
        'titolo' => 'Anagrafiche',
        'quante' => '{0} Nessuna anagrafica|{1} :count anagrafica|[2,*] :count anagrafiche',
        'scelte' => '{1} :count anagrafica scelta|[2,*] :count anagrafiche scelte',
        'card' => [
            'senza_unita' => 'Senza unità',
            'non_convocabili' => 'Non convocabili',
            'senza_portale' => 'Senza accesso al portale',
        ],
        'ordine' => [
            'nome' => 'Nome',
            'indirizzo' => 'Indirizzo',
        ],
    ],
    'condomini' => [
        'titolo' => 'Condomini',
        'quante' => '{0} Nessun condominio|{1} :count condominio|[2,*] :count condomini',
        'scelte' => '{1} :count condominio scelto|[2,*] :count condomini scelti',
        'card' => [
            'esercizio_da_chiudere' => 'Esercizio da chiudere',
            'senza_unita' => 'Senza unità',
            'senza_codice_fiscale' => 'Senza codice fiscale',
        ],
        'ordine' => [
            'nome' => 'Nome',
            'indirizzo' => 'Indirizzo',
        ],
    ],
    'fornitori' => [
        'titolo' => 'Fornitori',
        'quante' => '{0} Nessun fornitore|{1} :count fornitore|[2,*] :count fornitori',
        'scelte' => '{1} :count fornitore scelto|[2,*] :count fornitori scelti',
        'card' => [
            'da_pagare' => 'Da pagare',
            'senza_iban' => 'Senza IBAN',
            'con_ritenuta' => 'Con ritenuta',
        ],
        'ordine' => [
            'ragione_sociale' => 'Ragione sociale',
            'categoria' => 'Categoria',
            'indirizzo' => 'Indirizzo',
        ],
        'categoria' => 'Categoria',
        'filtri' => 'Filtri',
        'voci' => [
            'senza_categoria' => 'Senza categoria',
            'senza_contatti' => 'Senza contatti',
            'senza_piva_cf' => 'Senza P.IVA né codice fiscale',
            'scadute' => 'Con fatture scadute',
            'senza_fatture' => 'Nessuna fattura',
            'forfetari' => 'Regime forfetario',
            'non_residenti' => 'Non residenti in Italia',
            'stato_attivo' => 'Stato: attivi',
            'stato_sospeso' => 'Stato: sospesi',
            'stato_cessato' => 'Stato: cessati',
        ],
    ],
];
