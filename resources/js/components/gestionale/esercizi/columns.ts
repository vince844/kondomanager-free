// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// columns.ts
import { h } from 'vue'
import { FileDown } from 'lucide-vue-next'
import DropdownAction from '@/components/gestionale/esercizi/DataTableRowActions.vue'
import MenuStampeDellaChiusura, { type GruppoDelleStampe } from '@/components/gestionale/esercizi/MenuStampeDellaChiusura.vue'
import DataTableColumnHeader from '@/components/gestionale/esercizi/DataTableColumnHeader.vue'
import { BADGE_DEL_MOMENTO, MOMENTI_DELL_ESERCIZIO } from '@/lib/gestionale/esercizi/constants';
import { useDateConverter } from '@/composables/useDateConverter';
import type { ColumnDef } from '@tanstack/vue-table'
import type { Esercizio, MomentoDellEsercizio } from '@/types/gestionale/esercizi'
import type { Building } from '@/types/buildings'

const { toItalian } = useDateConverter();

/** Lo stato del rendiconto di un esercizio, come lo manda il server: in bozza, fermato per l'assemblea, approvato. */
export interface StatoRendicontoBreve { stato: 'bozza' | 'presentata' | 'approvata' | 'annullata'; frase: string; breve: string }

/** «A», «A» e «B», «A», «B» e «C». */
const elenco = (nomi: string[]): string => {
  const chi = nomi.map((n) => `«${n}»`);
  return chi.length < 2 ? chi.join('') : `${chi.slice(0, -1).join(', ')} e ${chi[chi.length - 1]}`;
};

/**
 * Le colonne dell'elenco degli esercizi. `riepiloghi`: gli esercizi che hanno il riepilogo dell'apertura in PDF (decisione 1154), con l'indirizzo per
 * scaricarlo; la riga lo mostra sotto il nome. `conguagliPortati`: la riga della decisione 1309, «Conguaglio portato nel 2027 il 15/04/2027».
 * `stampeChiusura`: per esercizio, i gruppi delle stampe conservate con l'approvazione (decisione 1185); sotto il nome c'è il menu «Le stampe della chiusura (n)».
 */
export function getColumns(condominio: Building, statiRendiconto: Record<number, StatoRendicontoBreve> = {}, sovrapposizioni: Record<number, string[]> = {},
  riepiloghi: Record<number, string> = {}, conguagliPortati: Record<number, { frase: string }> = {}, stampeChiusura: Record<number, GruppoDelleStampe[]> = {}): ColumnDef<Esercizio>[] {
  return [
    {
      accessorKey: 'nome',
      header: ({ column }) => h(DataTableColumnHeader, { column, title: 'Denominazione' }),
      cell: ({ row }) => {
        // Le date che si sovrappongono a un altro esercizio (da versioni di prima, o dall'importazione): si correggono le date.
        const con = sovrapposizioni[(row.original as Esercizio).id] ?? [];
        const riepilogo = riepiloghi[(row.original as Esercizio).id];
        const portato = conguagliPortati[(row.original as Esercizio).id];
        const stampe = stampeChiusura[(row.original as Esercizio).id] ?? [];
        return h('div', [
          h('div', { class: 'font-bold' }, row.getValue('nome')),
          con.length
            ? h('div', { class: 'mt-0.5 inline-block rounded-md border border-amber-300 bg-amber-50 px-1.5 py-0.5 text-xs text-amber-800 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-300', 'data-sovrapposizione': '' }, `Si sovrappone a ${elenco(con)}`)
            : null,
          // Lo storico della 1309: quando e in quale anno il conguaglio dell'esercizio è stato riportato.
          portato ? h('div', { class: 'mt-0.5 text-xs text-muted-foreground', 'data-conguaglio-portato': '' }, portato.frase) : null,
          // Il riepilogo dell'apertura (1154): il PDF di com'erano le cose al clic, conservato con l'esercizio aperto.
          riepilogo
            ? h('div', { class: 'mt-0.5' }, h('a', { href: riepilogo, target: '_blank', rel: 'noopener', 'data-riepilogo': '',
                class: 'inline-flex items-center gap-1 text-xs font-semibold text-indigo-700 underline underline-offset-2 dark:text-indigo-300' },
                [h(FileDown, { class: 'size-3.5 shrink-0', 'aria-hidden': 'true' }), 'Riepilogo dell\'apertura']))
            : null,
          // Le stampe della chiusura (1185): riepilogo, stampa del riporto, fascicolo e rate non pagate, conservati al clic di «Approva».
          stampe.length ? h('div', { class: 'mt-0.5' }, h(MenuStampeDellaChiusura, { gruppi: stampe })) : null,
        ]);
      },

    },
    {
      accessorKey: 'descrizione',
      header: ({ column }) => h(DataTableColumnHeader, { column, title: 'Descrizione' }),
      cell: ({ row }) => h('div', row.getValue('descrizione')),

    },
    {
      accessorKey: 'data_inizio',
      header: ({ column }) => h(DataTableColumnHeader, { column, title: 'Inizio' }),
      cell: ({ row }) => h('div', toItalian(row.getValue('data_inizio'))),

    },
    {
      accessorKey: 'data_fine',
      header: ({ column }) => h(DataTableColumnHeader, { column, title: 'Fine' }),
      cell: ({ row }) => h('div', toItalian(row.getValue('data_fine'))),

    },
    {
      accessorKey: 'stato',
      header: ({ column }) => h(DataTableColumnHeader, { column, title: 'Stato' }),
      // Il momento dell'esercizio (decisione 1081), nel badge della bozza approvata: «In corso» verde, «Terminato», «Approvato», «Bloccato» grigi.
      cell: ({ row }) => {
        const value = row.getValue('stato') as MomentoDellEsercizio;
        const momento = MOMENTI_DELL_ESERCIZIO[value];
        if (!momento) return h('span', '–');

        return h('span', { class: `${BADGE_DEL_MOMENTO} ${momento.classi}`, 'data-momento': value }, momento.label);
      }
    },
    {
      id: 'rendiconto',
      header: 'Rendiconto',
      cell: ({ row }) => {
        const stato = statiRendiconto[(row.original as Esercizio).id];
        if (!stato) return h('span', '–');
        const colore = { bozza: 'text-slate-500 dark:text-slate-400', presentata: 'text-sky-700 dark:text-sky-300', approvata: 'text-emerald-700 dark:text-emerald-300', annullata: 'text-amber-700 dark:text-amber-300' }[stato.stato];
        return h('span', { class: colore, title: stato.frase, 'data-stato-rendiconto': stato.stato }, stato.breve);
      },
    },
    {
      id: 'actions',
      enableHiding: false,
      cell: ({ row }) => {
        const esercizio = row.original as Esercizio
        return h('div', { class: 'relative' },
          h(DropdownAction, { esercizio, condominio })
        )
      },
    },
  ]
}
