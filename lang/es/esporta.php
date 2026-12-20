<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// La impresión y la exportación a Excel y CSV de las listas de comunidades, personas y proveedores: la cabecera de la impresión, con el
// número de filas y los filtros usados. Las columnas son las de «Exportar CSV» (`*.in_blocco.csv`).
return [
    'cerca' => 'Buscar',
    'nessuna_ricerca' => 'ninguna búsqueda',
    'ordine' => 'Orden',
    'a_z' => '(A–Z)',
    'z_a' => '(Z–A)',
    'filtro' => 'Filtro',
    'condominio' => 'Comunidad',
    'tutti_i_condomini' => 'Todas las comunidades',
    'nessuna_riga' => 'Ninguna fila con estos filtros.',
    'nessuna_riga_scelte' => 'Ninguna de las filas seleccionadas existe ya.',
    'anagrafiche' => [
        'titolo' => 'Personas',
        'quante' => '{0} Ninguna persona|{1} :count persona|[2,*] :count personas',
        'scelte' => '{1} :count persona seleccionada|[2,*] :count personas seleccionadas',
        'card' => [
            'senza_unita' => 'Sin unidades',
            'non_convocabili' => 'No convocables',
            'senza_portale' => 'Sin acceso al portal',
        ],
        'ordine' => [
            'nome' => 'Nombre',
            'indirizzo' => 'Dirección',
        ],
    ],
    'condomini' => [
        'titolo' => 'Comunidades',
        'quante' => '{0} Ninguna comunidad|{1} :count comunidad|[2,*] :count comunidades',
        'scelte' => '{1} :count comunidad seleccionada|[2,*] :count comunidades seleccionadas',
        'card' => [
            'esercizio_da_chiudere' => 'Ejercicio por cerrar',
            'senza_unita' => 'Sin unidades',
            'senza_codice_fiscale' => 'Sin código fiscal',
        ],
        'ordine' => [
            'nome' => 'Nombre',
            'indirizzo' => 'Dirección',
        ],
    ],
    'fornitori' => [
        'titolo' => 'Proveedores',
        'quante' => '{0} Ningún proveedor|{1} :count proveedor|[2,*] :count proveedores',
        'scelte' => '{1} :count proveedor seleccionado|[2,*] :count proveedores seleccionados',
        'card' => [
            'da_pagare' => 'Por pagar',
            'senza_iban' => 'Sin IBAN',
            'con_ritenuta' => 'Con retención',
        ],
        'ordine' => [
            'ragione_sociale' => 'Razón social',
            'categoria' => 'Categoría',
            'indirizzo' => 'Dirección',
        ],
        'categoria' => 'Categoría',
        'filtri' => 'Filtros',
        'voci' => [
            'senza_categoria' => 'Sin categoría',
            'senza_contatti' => 'Sin contactos',
            'senza_piva_cf' => 'Sin NIF ni código fiscal',
            'scadute' => 'Con facturas vencidas',
            'senza_fatture' => 'Ninguna factura',
            'forfetari' => 'Régimen simplificado',
            'non_residenti' => 'No residentes en Italia',
            'stato_attivo' => 'Estado: activos',
            'stato_sospeso' => 'Estado: suspendidos',
            'stato_cessato' => 'Estado: cesados',
        ],
    ],
];
