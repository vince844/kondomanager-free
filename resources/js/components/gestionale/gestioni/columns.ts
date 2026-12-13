// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// columns.ts
import { h } from 'vue'
import DropdownAction from '@/components/gestionale/gestioni/DataTableRowActions.vue'
import DataTableColumnHeader from '@/components/gestionale/gestioni/DataTableColumnHeader.vue'
import { typeConstants } from '@/lib/gestionale/gestioni/constants';
import DataDellaGestione from '@/components/gestionale/gestioni/DataDellaGestione.vue'
import { etichettaDelPeriodo } from '@/lib/gestionale/esercizi/dateDellApertura';
import type { ColumnDef } from '@tanstack/vue-table'
import type { AggancioAllInCorso, Gestione } from '@/types/gestionale/gestioni'
import type { Building } from '@/types/buildings'
import type { Esercizio } from '@/types/gestionale/esercizi';

/**
 * Le colonne «Inizio» e «Fine» dicono il periodo della gestione nell'esercizio della pagina (Coda 967). Se la riga non ha date nell'esercizio (le scrive
 * vuote l'importatore, e l'aggancio di una gestione finita) si vedono quelle della gestione, in grigio, con il suggerimento che lo dice.
 */
export const dataDelPeriodo = (gestione: Gestione, esercizio: Esercizio, quale: 'data_inizio' | 'data_fine') => {
  const periodo = gestione.periodo;
  const nelPeriodo = periodo ? periodo[quale] : gestione[quale];
  const anni = etichettaDelPeriodo(esercizio.data_inizio, esercizio.data_fine);

  return h(DataDellaGestione, {
    data: nelPeriodo,
    suggerimento: periodo?.della_gestione ? `Le date della gestione: ${anni ? `nel ${anni}` : 'in questo esercizio'} non ha un periodo` : null,
  });
};

// `aggancio`: «Aggancia al 2027» nel menu della riga (decisione 1161), null dalla pagina dell'esercizio in corso.
export const createColumns = (condominio: Building, esercizio: Esercizio, aggancio: AggancioAllInCorso | null = null): ColumnDef<Gestione>[] => [
  {
    accessorKey: 'nome',
    header: ({ column }) => h(DataTableColumnHeader, { column, title: 'Denominazione' }),
    cell: ({ row }) => h('div', { class: 'font-bold' }, row.getValue('nome')),

  },
  {
      accessorKey: 'descrizione',
      header: ({ column }) => h(DataTableColumnHeader, { column, title: 'Descrizione' }),
      cell: ({ row }) => h('div', row.getValue('descrizione')),

  },
  {
    accessorKey: 'data_inizio',
    header: ({ column }) => h(DataTableColumnHeader, { column, title: 'Inizio' }),
    cell: ({ row }) => dataDelPeriodo(row.original as Gestione, esercizio, 'data_inizio'),

  },
  {
    accessorKey: 'data_fine',
    header: ({ column }) => h(DataTableColumnHeader, { column, title: 'Fine' }),
    // Una straordinaria senza la fine ha i lavori in corso (Coda 1037): «In corso», non il 31/12 dell'esercizio.
    cell: ({ row }) => (row.original as Gestione).lavori?.in_corso
      ? h('span', { class: 'rounded-md bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-900 dark:bg-amber-900/40 dark:text-amber-200', 'data-test': 'lavori-in-corso' }, 'In corso')
      : dataDelPeriodo(row.original as Gestione, esercizio, 'data_fine'),

  },
  {
    accessorKey: 'tipo',
    header: ({ column }) => h(DataTableColumnHeader, { column, title: 'Tipologia' }),
    cell: ({ row }) => {

      const value = row.getValue('tipo');
      const stato = typeConstants.find(p => p.value === value);
  
      if (!stato) return h('span', '–');
  
      return h('div', { class: 'flex items-center gap-2' }, [
        h(stato.icon, { class: `h-4 w-4 ${stato.colorClass}` }),
        h('span', stato.label)
      ]);
    }
  },
  {
    id: 'actions',
    enableHiding: false,
    cell: ({ row }) => {
      const gestione = row.original as Gestione
      return h('div', { class: 'relative' },
        h(DropdownAction, { gestione, condominio, esercizio, aggancio })
      )
    },
  },
]
