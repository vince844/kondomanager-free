// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { h } from 'vue'
import DataTableColumnHeader from '@/components/gestionale/movimenti/fatture/DataTableColumnHeader.vue' 
import DropdownAction from './DataTableRowActions.vue'
import { CheckCircle, RotateCcw, Building2, Calendar, FileText } from 'lucide-vue-next'
import { useCurrencyFormatter } from '@/composables/useCurrencyFormatter'
import type { ColumnDef } from '@tanstack/vue-table'
import { HoverCard, HoverCardContent, HoverCardTrigger } from '@/components/ui/hover-card'

const { euro } = useCurrencyFormatter(); 

export const createColumns = (condominioId: number): ColumnDef<any>[] => [
  {
    accessorKey: 'fornitore',
    header: ({ column }) => h(DataTableColumnHeader, { column, title: 'Fornitore' }),
    size: 250,
    cell: ({ row }) => {
        const pagamento = row.original;
        
        // Cerca il fornitore reale, altrimenti usa lo snapshot se è stato eliminato
        const fornitoreNome = pagamento.fornitore?.ragione_sociale 
            || pagamento.fornitore_snapshot?.ragione_sociale 
            || 'Fornitore Sconosciuto';
            
        const isStornato = pagamento.stato === 'stornato';

        const badgeRow = [];

        // Badge Bonifico Parlante
        if (pagamento.bonifico_parlante) {
            badgeRow.push(
                h('span', { 
                    class: 'inline-flex items-center gap-1 bg-indigo-50 dark:bg-indigo-950/40 text-indigo-600 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-900 text-[9px] font-black uppercase tracking-wider px-1.5 py-0.5 rounded' 
                }, [h(FileText, { class: 'w-3 h-3' }), ' Detrazione ' + (pagamento.tipo_detrazione || '')])
            );
        }
        
        // Ritenuta d'acconto
        if (pagamento.importo_ritenuta > 0) {
            badgeRow.push(
                h('span', { 
                    class: 'inline-flex items-center gap-1 bg-cyan-50 dark:bg-cyan-950/40 text-cyan-600 dark:text-cyan-300 border border-cyan-200 dark:border-cyan-900 text-[9px] font-black uppercase tracking-wider px-1.5 py-0.5 rounded' 
                }, ['Ritenuta'])
            );
        }

        return h('div', { class: 'flex flex-col gap-1 overflow-hidden' }, [
            h('span', { class: `font-bold text-sm truncate ${isStornato ? 'text-slate-400' : 'text-slate-900 dark:text-slate-100'}` }, fornitoreNome),
            
            // Badge (solo se presenti)
            badgeRow.length > 0
                ? h('div', { class: 'flex items-center gap-1 flex-wrap mt-0.5' }, badgeRow)
                : h('span', { class: 'text-xs text-slate-400 dark:text-slate-400' }, 'Pagamento standard')
        ]);
    },
    enableSorting: false,
  },
  {
    accessorKey: 'conto_corrente',
    header: ({ column }) => h(DataTableColumnHeader, { column, title: 'Addebito' }),
    size: 200,
    cell: ({ row }) => {
        const pagamento = row.original;
        const contoNome = pagamento.conto_corrente?.nome || 'Cassa/Conto non trovato';
        const iban = pagamento.conto_corrente?.iban || '';

        return h('div', { class: 'flex flex-col gap-0.5' }, [
            h('span', { class: 'text-xs font-semibold text-slate-700 dark:text-slate-200 flex items-center gap-1' }, [
                h(Building2, { class: 'w-3.5 h-3.5 text-slate-400 dark:text-slate-400' }),
                contoNome
            ]),
            iban ? h('span', { class: 'text-[10px] text-slate-500 dark:text-slate-400 tracking-tight' }, iban) : null
        ]);
    },
    enableSorting: false,
  },
  {
    accessorKey: 'data_pagamento',
    header: ({ column }) => h(DataTableColumnHeader, { column, title: 'Data & Metodo' }),
    size: 150,
    cell: ({ row }) => {
        const pagamento = row.original;
        
        const dataPagamento = pagamento.data_pagamento_fmt || '-';
        const metodo = pagamento.metodo_pagamento || '-';

        return h('div', { class: 'flex flex-col gap-0.5' }, [
            h('span', { class: 'text-xs font-bold text-slate-700 dark:text-slate-200 flex items-center gap-1.5' }, [
                h(Calendar, { class: 'w-3.5 h-3.5 text-slate-400 dark:text-slate-400' }),
                dataPagamento
            ]),
            h('span', { class: 'text-[10px] text-slate-500 dark:text-slate-400 uppercase tracking-wider font-semibold' }, metodo)
        ]);
    },
  },
  {
    accessorKey: 'stato',
    header: ({ column }) => h(DataTableColumnHeader, { column, title: 'Stato' }),
    size: 130,
    cell: ({ row }) => {
        const stato = row.original.stato as string;
        const isStorno = row.original.is_storno as boolean;

        const config: Record<string, { label: string; class: string; icon: any }> = {
            confermato: { 
                label: isStorno ? 'Storno Confermato' : 'Confermato', 
                class: isStorno ? 'bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-900' : 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-900', 
                icon: isStorno ? RotateCcw : CheckCircle 
            },
            stornato: { 
                label: 'Originale Stornato', 
                class: 'bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400 border border-slate-200 dark:border-slate-700 decoration-slate-400', 
                icon: RotateCcw 
            },
        };

        const { label, class: cssClass, icon } = config[stato] ?? { label: stato, class: 'bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400', icon: CheckCircle };

        return h('span', { 
            class: `inline-flex items-center gap-1.5 text-[10px] font-bold px-2 py-1 rounded-md uppercase tracking-wider whitespace-nowrap ${cssClass}`
        }, [
            h(icon, { class: 'w-3 h-3 shrink-0' }), 
            label
        ]);
    }
  },
  {
    accessorKey: 'importi',
      /**
       * ⚠️ **Non ordinabile.** «Importi» monta lordo, ritenuta e netto: tre numeri, tre ordinamenti possibili, nessuno predefinito.
       */
      enableSorting: false,
    header: ({ column }) => h(DataTableColumnHeader, { column, title: 'Importi' }),
    size: 150,
    cell: ({ row }) => {
        const pagamento = row.original;
        
        const lordo = pagamento.importo_lordo;
        const netto = pagamento.importo_netto;
        const ritenuta = pagamento.importo_ritenuta || 0;
        const commissioni = pagamento.importo_commissione || 0;

        const isStornato = pagamento.stato === 'stornato';

        // Righe per il tooltip strutturato
        const rows: Array<{ label: string; value: string; bold?: boolean; textClass?: string; bgClass?: string }> = [
            { label: 'Totale Debito Saldato', value: euro(lordo), bold: true },
        ];
        if (ritenuta > 0) {
            rows.push({ label: 'Ritenuta (Trattenuta)', value: `-${euro(ritenuta)}`, textClass: 'text-rose-600 dark:text-rose-400' });
        }
        rows.push({ label: 'Importo Bonificato', value: euro(netto) });
        if (commissioni > 0) {
            rows.push({ label: 'Commissioni Bancarie', value: `+${euro(commissioni)}`, textClass: 'text-amber-600 dark:text-amber-400' });
        }
        rows.push({ label: 'Totale Uscita Cassa', value: euro(netto + commissioni), bold: true, bgClass: 'bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-100 dark:border-emerald-900', textClass: 'text-emerald-700 dark:text-emerald-400' });

        return h(HoverCard, null, {
            default: () => [
                h(HoverCardTrigger, { asChild: false }, {
                    default: () => h('div', { 
                        class: 'flex flex-col items-end group cursor-help'
                    }, [
                        h('span', { class: 'text-[9px] font-black uppercase text-slate-400 dark:text-slate-400 tracking-wider' }, 'Totale Pagato'),
                        h('span', { 
                            class: `font-black text-sm whitespace-nowrap transition-colors ${
                                isStornato ? 'text-slate-400' : 'text-slate-900 group-hover:text-indigo-600 dark:group-hover:text-indigo-400 dark:text-slate-100'
                            }` 
                        }, euro(lordo)),
                        
                        ritenuta > 0 && !isStornato
                            ? h('span', { class: 'text-[10px] text-amber-600 dark:text-amber-400 font-bold mt-0.5' }, `Netto: ${euro(netto)}`)
                            : null
                    ])
                }),
                h(HoverCardContent, { class: 'w-60 p-0 shadow-xl border-gray-200 dark:border-slate-800 z-50', side: 'top', align: 'end', sideOffset: 5 }, {
                    default: () => h('div', { class: 'flex flex-col' }, [
                        h('div', { class: 'px-3 py-2 bg-gray-50 dark:bg-slate-900 border-b border-gray-100 dark:border-slate-800 rounded-t-md' }, [
                            h('span', { class: 'text-[10px] font-bold text-gray-500 dark:text-slate-400 uppercase tracking-wider' }, 'Dettaglio Transazione')
                        ]),
                        h('div', { class: 'p-2 space-y-1' }, rows.map(r => 
                            h('div', { class: `flex items-center justify-between text-xs px-2 py-1.5 rounded-md ${r.bgClass || 'bg-white dark:bg-slate-900'}` }, [
                                h('span', { class: `font-medium text-slate-600 dark:text-slate-300` }, r.label),
                                h('span', { class: `${r.bold ? 'font-bold' : ''} ${r.textClass || 'text-slate-900 dark:text-slate-100'}` }, r.value)
                            ])
                        ))
                    ])
                })
            ]
        });
    },
  },
  {
    id: 'actions',
    enableHiding: false,
    size: 50,
    cell: ({ row }) => h(DropdownAction, { 
        pagamento: row.original,
        condominioId: condominioId 
    }),
  },
]
