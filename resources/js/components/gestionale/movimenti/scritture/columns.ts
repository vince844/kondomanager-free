// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { h } from 'vue'
import DataTableColumnHeader from '@/components/gestionale/movimenti/fatture/DataTableColumnHeader.vue'
import { Calendar, AlertTriangle } from 'lucide-vue-next'
import { useCurrencyFormatter } from '@/composables/useCurrencyFormatter'
import type { ColumnDef } from '@tanstack/vue-table'

/**
 * Una riga di partita doppia (conto, dare/avere, dettaglio) — stessa forma sia nell'elenco che nel
 * dettaglio di una scrittura: la serializzano entrambi con ScritturaContabileController::serializzaRighe().
 */
export interface RigaScritturaRow {
  id: number
  tipo_riga: 'dare' | 'avere'
  importo: number
  note: string | null
  conto: { id: number; codice: string | null; nome: string } | null
  cassa: { id: number; nome: string } | null
  voce_spesa: { id: number; nome: string } | null
}

/** Riga del Libro Giornale come serializzata da ScritturaContabileController::index. */
export interface ScritturaRow {
  id: number
  numero_protocollo: string
  data_registrazione: string | null
  causale: string
  descrizione: string | null
  /** Chi ha pagato, o a chi va il movimento: solo sui movimenti di una persona (Coda 859). */
  persona: string | null
  tipo_movimento: string
  tipo_movimento_label: string
  stato: string
  gestione: { id: number; nome: string } | null
  /** Quanto è andato a ogni gestione (centesimi, dalla più pagata) quando le righe di un incasso non sono tutte della gestione dell'intestazione; altrimenti null e vale `gestione`. */
  gestioni?: Array<{ id: number; nome: string; importo: number }> | null
  /** Importo in CENTESIMI (totale dare della scrittura). */
  importo: number
  is_quadrata: boolean
  /** Le righe di partita doppia, per il pannello espanso — vedi Coda 145 dei registri contabili. */
  righe: RigaScritturaRow[]
}

const { euro } = useCurrencyFormatter();

export const badgeBase = 'inline-flex items-center gap-1.5 text-[10px] font-bold px-2 py-1 rounded-md uppercase tracking-wider whitespace-nowrap';

/**
 * Macro-gruppo del tipo movimento, solo per la scelta del colore badge.
 * Rispecchia i commenti di raggruppamento in App\Enums\TipoMovimentoContabile.
 */
export const CATEGORIA_PER_TIPO: Record<string, 'passivo' | 'attivo' | 'prima_nota' | 'fiscale' | 'tecnico'> = {
  fattura_acquisto: 'passivo',
  nota_credito_fornitore: 'passivo',
  pagamento_fornitore: 'passivo',
  storno_fattura: 'passivo',
  storno_pagamento_fornitore: 'passivo',
  emissione_rata: 'attivo',
  incasso_rata: 'attivo',
  storno_credito: 'attivo',
  stralcio_credito: 'attivo',
  rimborso_condomino: 'attivo',
  incasso_diverso: 'attivo',
  storno_incasso_diverso: 'attivo',
  rimborso_assicurativo: 'attivo',
  regolazione_immediata: 'prima_nota',
  storno_regolazione_immediata: 'prima_nota',
  pagamento_f24: 'fiscale',
  storno_pagamento_f24: 'fiscale',
  apertura: 'tecnico',
  chiusura: 'tecnico',
  giroconto: 'tecnico',
  storno_giroconto: 'tecnico',
  rettifica: 'tecnico',
  ripianamento_debito: 'tecnico',
  storno_ripianamento_debito: 'tecnico',
  accantonamento: 'tecnico',
  riparto: 'tecnico',
  riconciliazione_bancaria: 'tecnico',
};

export const COLORI_CATEGORIA: Record<string, string> = {
  passivo: 'bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-900',
  attivo: 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-900',
  prima_nota: 'bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-900',
  fiscale: 'bg-indigo-50 dark:bg-indigo-950/40 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-900',
  tecnico: 'bg-violet-50 dark:bg-violet-950/40 text-violet-700 dark:text-violet-300 border border-violet-200 dark:border-violet-900',
};

export const COLORI_STATO: Record<string, string> = {
  bozza: 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border border-slate-200 dark:border-slate-700',
  registrata: 'bg-blue-50 dark:bg-blue-950/40 text-blue-700 dark:text-blue-300 border border-blue-200 dark:border-blue-900',
  riconciliata: 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-900',
  annullata: 'bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-900',
};

// 'annullata' è il valore reale in DB, ma nel resto del gestionale (incassi,
// pagamenti, fatture, giroconti) l'etichetta per un movimento invertito è
// sempre "Stornata/o": qui si allinea la stessa convenzione.
export const STATO_LABELS: Record<string, string> = { annullata: 'Stornata' };

/**
 * ⚠️ **Niente colonna «azioni» dalla beta.24.** Il rimando al dettaglio della scrittura vive nel
 * pannello che si apre sulla riga — qui e nel registro di contabilità, che è l'elenco gemello:
 * un'icona in coda che duplica quel link costava una colonna e faceva comportare in modo diverso
 * due pagine che mostrano lo stesso giornale. Deciso da Vincenzo il 09/09/2026.
 */
export const createColumns = (): ColumnDef<ScritturaRow>[] => {
  return [
    {
      accessorKey: 'numero_protocollo',
      header: ({ column }) => h(DataTableColumnHeader, { column: column as any, title: 'Protocollo' }),
      size: 100,
      cell: ({ row }) => h('span', { class: 'font-bold text-xs whitespace-nowrap text-slate-900 dark:text-slate-100' }, row.original.numero_protocollo),
      enableSorting: false,
    },
    {
      accessorKey: 'data_registrazione',
      header: ({ column }) => h(DataTableColumnHeader, { column: column as any, title: 'Data' }),
      size: 110,
      cell: ({ row }) => h('span', { class: 'text-xs font-bold text-slate-700 dark:text-slate-200 flex items-center gap-1.5 whitespace-nowrap' }, [
        h(Calendar, { class: 'w-3.5 h-3.5 text-slate-400 dark:text-slate-400 shrink-0' }),
        row.original.data_registrazione || '-'
      ]),
      // Niente ordinamento server-side su questa pagina: un sort client-side riordinerebbe
      // solo le righe della pagina corrente, non l'intero Libro Giornale filtrato.
      enableSorting: false,
    },
    {
      id: 'gestione',
      header: ({ column }) => h(DataTableColumnHeader, { column: column as any, title: 'Gestione' }),
      size: 160,
      cell: ({ row }) => {
        // Un incasso su più gestioni dice quanto è andato a ognuna, e non l'intestazione sola; con una gestione sola diversa dall'intestazione, quella delle
        // righe. Si accorcia il nome, mai la cifra.
        const gestioni = row.original.gestioni;
        if (gestioni && gestioni.length > 0) {
          return h('div', { class: 'flex flex-col gap-0.5', 'data-testid': 'gestioni-della-scrittura' },
            gestioni.map(g => h('span', { key: g.id, class: 'flex min-w-0 items-baseline gap-1 text-xs font-semibold text-slate-600 dark:text-slate-300', title: g.nome }, [
              h('span', { class: 'min-w-0 truncate' }, g.nome),
              h('span', { class: 'shrink-0 tabular-nums' }, euro(g.importo)),
            ])));
        }
        const gestione = row.original.gestione;
        if (!gestione) return h('span', { class: 'text-xs text-slate-400 dark:text-slate-400' }, '—');
        return h('span', { class: 'text-xs font-semibold text-slate-600 dark:text-slate-300 truncate block' }, gestione.nome);
      },
      enableSorting: false,
    },
    {
      accessorKey: 'causale',
      header: ({ column }) => h(DataTableColumnHeader, { column: column as any, title: 'Causale' }),
      size: 260,
      cell: ({ row }) => {
        const scrittura = row.original;
        const causale = h('span', {
          class: 'block text-xs truncate text-slate-600 dark:text-slate-300',
          title: scrittura.descrizione || scrittura.causale,
        }, scrittura.causale || '-');
        if (!scrittura.persona) return causale;
        return h('div', { class: 'min-w-0' }, [
          causale,
          h('span', {
            class: 'block text-xs truncate text-muted-foreground',
            title: scrittura.persona,
            'data-testid': 'chi-della-scrittura',
          }, scrittura.persona),
        ]);
      },
      enableSorting: false,
    },
    {
      accessorKey: 'tipo_movimento',
      header: ({ column }) => h(DataTableColumnHeader, { column: column as any, title: 'Tipo movimento' }),
      size: 170,
      cell: ({ row }) => {
        const scrittura = row.original;
        const categoria = CATEGORIA_PER_TIPO[scrittura.tipo_movimento] ?? 'tecnico';
        return h('span', { class: `${badgeBase} ${COLORI_CATEGORIA[categoria]}` }, scrittura.tipo_movimento_label);
      },
      enableSorting: false,
    },
    {
      accessorKey: 'importo',
      header: ({ column }) => h('div', { class: 'text-right w-full flex justify-end items-center' }, h(DataTableColumnHeader, { column: column as any, title: 'Importo' })),
      size: 120,
      // Niente ordinamento server-side: vedi il commento sulla colonna 'data_registrazione'.
      enableSorting: false,
      cell: ({ row }) => {
        const scrittura = row.original;
        return h('div', { class: 'flex items-center justify-end gap-1.5' }, [
          !scrittura.is_quadrata
            ? h(AlertTriangle, { class: 'w-3.5 h-3.5 text-amber-500 shrink-0', title: 'Scrittura non quadrata' })
            : null,
          h('span', { class: 'font-black text-sm whitespace-nowrap text-slate-900 dark:text-slate-100' }, euro(scrittura.importo)),
        ]);
      },
      enableSorting: false,
    },
    {
      accessorKey: 'stato',
      header: ({ column }) => h(DataTableColumnHeader, { column: column as any, title: 'Stato' }),
      size: 120,
      cell: ({ row }) => {
        const stato = row.original.stato;
        return h('span', { class: `${badgeBase} ${COLORI_STATO[stato] ?? COLORI_STATO.bozza}` }, STATO_LABELS[stato] ?? stato);
      },
      enableSorting: false,
    },
  ];
}
