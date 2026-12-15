// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { h } from 'vue'
import DataTableColumnHeader from '@/components/gestionale/movimenti/fatture/DataTableColumnHeader.vue' 
import DropdownAction from './DataTableRowActions.vue'
import { AlertTriangle, CheckCircle, Clock, RotateCcw, Files } from 'lucide-vue-next'
import { useCurrencyFormatter } from '@/composables/useCurrencyFormatter'
import { euroSegno } from '@/lib/gestionale/tesoreria/saldoPrevisto'
import type { FatturaPassiva } from '@/types/gestionale/fatture'
import type { ColumnDef } from '@tanstack/vue-table'
import { HoverCard, HoverCardContent, HoverCardTrigger } from '@/components/ui/hover-card'

const { euro } = useCurrencyFormatter(); 

export const createColumns = (condominioId: number): ColumnDef<FatturaPassiva>[] => [
  {
    accessorKey: 'fornitore',
    header: ({ column }) => h(DataTableColumnHeader, { column, title: 'Fornitore & Documento' }),
    size: 280,
    cell: ({ row }) => {
        const fattura = row.original;
        const fornitoreNome = fattura.fornitore?.ragione_sociale || 'N/D';
        
        // Array degli elementi della seconda riga (Numero, Ritenuta, Download)
        const documentMetaElements = [];
        
        // 1. Numero Documento
        documentMetaElements.push(h('span', `n. ${fattura.numero_documento || 'S/N'}`));

        // «Nota credito» e «Pregresso» accanto al numero, come «Ritenuta»: su una riga loro sotto il numero allungavano la riga e si leggevano staccati
        // dal documento. Badge piccoli e senza icona, da 12 pixel con gli angoli `rounded-md`.
        if (fattura.tipo_documento === 'nota_credito') {
            documentMetaElements.push(
                h('span', { class: 'inline-flex items-center text-xs font-medium px-1 py-px rounded-md border shrink-0 ml-1.5 ' + 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-950/40 dark:text-rose-300 dark:border-rose-900' },
                    ['Nota credito'])
            );
        }
        if (fattura.is_pregresso) {
            documentMetaElements.push(
                h('span', { class: 'inline-flex items-center text-xs font-medium px-1 py-px rounded-md border shrink-0 ml-1.5 ' + 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:border-amber-900' },
                    ['Pregresso'])
            );
        }

        // 2. Badge Ritenuta (se presente)
        // Era un punto ciano di 6 px con la spiegazione solo nel `title`: si
        // notava a fatica e non si capiva senza andarci sopra col mouse — cioè
        // mai, su un elenco che si scorre. Stesso badge dei Pagamenti fornitori,
        // così la stessa informazione ha lo stesso aspetto nelle due pagine.
        if (fattura.importo_ritenuta && fattura.importo_ritenuta > 0) {
            documentMetaElements.push(
                h('span', {
                    class: 'inline-flex items-center text-xs font-medium px-1 py-px rounded-md border shrink-0 ml-1.5 ' + 'bg-cyan-50 text-cyan-700 border-cyan-200 dark:bg-cyan-950/40 dark:text-cyan-300 dark:border-cyan-900',
                    title: 'Soggetto a ritenuta d\'acconto',
                }, ['Ritenuta'])
            );
        }

        // 3. Indicatore allegati (se c'è almeno un documento)
        // ⚠️ Fino alla beta.11 era un link che scaricava direttamente, ed era
        // «il documento» perché non poteva essercene più di uno. Dalla beta.12
        // (Coda 102) gli allegati si accumulano: un link solo non sa più dire
        // cosa farebbe click (scaricare quale?), quindi è tornato a essere solo
        // un indicatore — vedere e scaricare si fa dal menu "..." o dal Dettaglio.
        //
        // ⚠️ Il numero si SCRIVE, non si mette nel `title`. La prima stesura lo
        // affidava a un `title`: si vedeva solo col mouse sopra e su un touch non
        // esisteva — la stessa cosa che questa beta ha corretto sul cestino del
        // Dettaglio, violata qui venti righe dopo averla scritta.
        //
        // ⚠️ E l'icona non è `FileText`: in questo stesso modulo significa già
        // «fattura» (FatturaRegisterNew.vue:734, accanto alla parola «Fattura») e
        // su FatturaShow.vue:564 significa «NESSUN documento allegato», cioè
        // l'opposto di quello che direbbe qui.
        if (fattura.documenti && fattura.documenti.length > 0) {
            const n = fattura.documenti.length;
            documentMetaElements.push(
                h('span', {
                    class: 'inline-flex items-center gap-1 text-slate-400 dark:text-slate-400 ml-2 shrink-0',
                }, [
                    h(Files, { class: 'w-3.5 h-3.5' }),
                    h('span', { class: 'text-[11px] tabular-nums' }, String(n)),
                    h('span', { class: 'sr-only' }, n === 1 ? 'documento allegato' : 'documenti allegati'),
                ])
            );
        }

        return h('div', { class: 'flex flex-col gap-1 overflow-hidden' }, [
            // Riga 1: Ragione sociale
            h('span', { class: 'font-bold text-sm text-slate-900 dark:text-slate-100 truncate' }, fornitoreNome),

            // Riga 2: il numero con i suoi badge (nota di credito, pregresso, ritenuta) e gli allegati
            h('div', { class: 'text-xs text-slate-400 dark:text-slate-400 flex flex-wrap items-center gap-y-1' }, documentMetaElements),
        ]);
    },
    enableSorting: false,
  },
  {
    accessorKey: 'data_documento',
    header: ({ column }) => h(DataTableColumnHeader, { column, title: 'Date' }),
    size: 130,
    cell: ({ row }) => {
        const fattura = row.original;
        
        // Protezione se mancano le date
        const dataDoc = fattura.data_documento 
            ? new Date(fattura.data_documento).toLocaleDateString('it-IT') 
            : '-';
        
        const dataScad = fattura.data_scadenza 
            ? new Date(fattura.data_scadenza).toLocaleDateString('it-IT') 
            : '-';
            
        const isScaduta = fattura.data_scadenza 
            ? new Date(fattura.data_scadenza) < new Date() && fattura.stato_pagamento !== 'pagata'
            : false;

        return h('div', { class: 'flex flex-col gap-0.5' }, [
            h('span', { class: 'text-xs text-slate-600 dark:text-slate-300 font-medium whitespace-nowrap' }, `Doc: ${dataDoc}`),
            h('span', { class: `text-xs whitespace-nowrap ${isScaduta ? 'text-red-600 font-bold' : 'text-slate-400'}` }, `Scad: ${dataScad}`)
        ]);
    },
  },
  {
    accessorKey: 'stato_approvazione',
    header: ({ column }) => h(DataTableColumnHeader, { column, title: 'Approvazione' }),
    size: 150,
    cell: ({ row }) => {
        const stato = row.getValue('stato_approvazione') as string;

        const config: Record<string, { label: string; class: string; icon: any }> = {
            approvata: { 
                label: 'Approvata', 
                class: 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-900', 
                icon: CheckCircle 
            },
            da_approvare: { 
                label: 'Da approvare', 
                class: 'bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400 border border-slate-200 dark:border-slate-700', 
                icon: Clock 
            },
            contestata: { 
                label: 'Contestata', 
                class: 'bg-red-50 dark:bg-red-950/40 text-red-700 dark:text-red-300 border border-red-200 dark:border-red-900', 
                icon: AlertTriangle 
            },
            sforo_motivato: { 
                label: 'Sforo motivato', 
                class: 'bg-indigo-50 dark:bg-indigo-950/40 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-900', 
                icon: AlertTriangle 
            },
        };

        // 1.12.0-beta.13 (R12, decisione 561): la fattura sbloccata per l'urgenza aspetta la delibera dell'assemblea, e quella con la delibera è ratificata.
        const ratifica = (row.original as { ratifica?: string | null }).ratifica ?? null;
        // Coda 1014 (decisione 1264 (2)): la spesa ordinaria oltre il preventivo si approva con il rendiconto, senza ratifica: un badge suo. Lo dice il
        // server (`oltre_il_preventivo`, rilievo B2 dello scettico della tappa 2).
        const oltreIlPreventivoDelServer = (row.original as { oltre_il_preventivo?: boolean }).oltre_il_preventivo === true;
        // Per intero (la fattura resta «Approvata»): il badge prende il posto dello stato.
        const oltreIlPreventivo = oltreIlPreventivoDelServer && ratifica === null && stato === 'approvata';
        // Decisione 1274 (1): la fattura mista ha la spesa urgente da ratificare e una parte con il rendiconto: lo stato resta «Da ratificare» e un secondo
        // badge dice l'altra metà.
        const accantoOltreIlPreventivo = oltreIlPreventivoDelServer && !oltreIlPreventivo && ratifica !== null;
        // Dopo «Approva il …» la parte con il rendiconto è approvata: lo dice il server (`approvata_con_il_rendiconto`), derivato dallo stato dell'esercizio.
        const approvataConIlRendiconto = (row.original as { approvata_con_il_rendiconto?: boolean }).approvata_con_il_rendiconto === true;
        const badgeApprovata = { label: 'Approvata con il rendiconto', class: 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-900', icon: CheckCircle };
        const { label, class: cssClass, icon } = oltreIlPreventivo && approvataConIlRendiconto
            ? badgeApprovata
            : oltreIlPreventivo
            ? { label: 'Oltre il preventivo', class: 'bg-sky-50 dark:bg-sky-950/40 text-sky-700 dark:text-sky-300 border border-sky-200 dark:border-sky-900', icon: AlertTriangle }
            : ratifica === 'ratificata'
            ? { label: 'Ratificata', class: 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-900', icon: CheckCircle }
            : ratifica === 'da_ratificare'
                ? { label: 'Da ratificare', class: 'bg-amber-50 dark:bg-amber-950/40 text-amber-800 dark:text-amber-300 border border-amber-200 dark:border-amber-900', icon: AlertTriangle }
                : (config[stato] ?? config['da_approvare']);

        const badge = (testo: string, classe: string, icona: any) => h('span', {
            class: `inline-flex items-center gap-1.5 text-[10px] font-bold px-2 py-1 rounded-md uppercase tracking-wider whitespace-nowrap ${classe}`
        }, [
            h(icona, { class: 'w-3 h-3 shrink-0' }),
            testo
        ]);

        if (accantoOltreIlPreventivo) {
            return h('div', { class: 'flex flex-col items-start gap-1' }, [
                badge(label, cssClass, icon),
                approvataConIlRendiconto
                    ? badge(badgeApprovata.label, badgeApprovata.class, badgeApprovata.icon)
                    : badge('Oltre il preventivo', 'bg-sky-50 dark:bg-sky-950/40 text-sky-700 dark:text-sky-300 border border-sky-200 dark:border-sky-900', AlertTriangle),
            ]);
        }

        return badge(label, cssClass, icon);
    }
  },
  {
    accessorKey: 'stato_pagamento',
    header: ({ column }) => h(DataTableColumnHeader, { column, title: 'Pagamento' }),
    size: 120,
    cell: ({ row }) => {
        const fattura = row.original;
        const stato = fattura.stato_pagamento as string;
        const isStornata = fattura.dati_extra?.is_stornata === true;
        // La nota nata da uno storno resta «aperta» nel database (l'eliminazione, che riporta in vita la fattura, la vuole così), ma non ha niente da
        // pagare: il server la riconosce, anche le note più vecchie, e qui porta il suo segno.
        const isNotaDelloStorno = (fattura as { e_nata_da_storno?: boolean }).e_nata_da_storno === true;

        const config: Record<string, { label: string; class: string; icon: any }> = {
            nota_storno: {
                label: 'Storno',
                class: 'bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400 border border-slate-200 dark:border-slate-700',
                icon: RotateCcw
            },
            aperta:   { 
                label: 'Da pagare', 
                class: 'bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-900', 
                icon: Clock 
            },
            pagata:   { 
                label: 'Pagata', 
                class: 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-900', 
                icon: CheckCircle 
            },
            parziale: { 
                label: 'Parziale', 
                class: 'bg-blue-50 dark:bg-blue-950/40 text-blue-700 dark:text-blue-300 border border-blue-200 dark:border-blue-900', 
                icon: AlertTriangle 
            },
            stornata: {
                label: 'Stornata',
                class: 'bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400 border border-slate-200 dark:border-slate-700',
                icon: RotateCcw
            },
        };

        // Priorità visiva allo storno
        const stateKey = isStornata ? 'stornata' : (isNotaDelloStorno ? 'nota_storno' : stato);
        const { label, class: cssClass, icon } = config[stateKey] ?? config['aperta'];

        return h('span', { 
            class: `inline-flex items-center gap-1.5 text-[10px] font-bold px-2 py-1 rounded-md uppercase tracking-wider whitespace-nowrap ${cssClass}`,
            title: isStornata ? 'Documento annullato tramite Nota di Credito' : (isNotaDelloStorno ? 'Nota nata dallo storno di una fattura: non c\'è niente da pagare' : '') 
        }, [
            h(icon, { class: 'w-3 h-3 shrink-0' }), 
            label
        ]);
    }
  },
  {
    accessorKey: 'totale_documento', // Cambiamo in totale_documento come dato principale
    header: ({ column }) => h(DataTableColumnHeader, { column, title: 'Importi' }),
    size: 130,
    cell: ({ row }) => {
        const fattura = row.original;
        
        const imponibile = fattura.importo_imponibile;
        const iva = fattura.importo_iva;
        const totaleDoc = fattura.totale_documento;
        const ritenuta = fattura.importo_ritenuta || 0;
        const netto = fattura.netto_a_pagare;

        const isNota = totaleDoc < 0;
        const isStornata = fattura.dati_extra?.is_stornata === true;

        // Righe per il tooltip strutturato
        const rows: Array<{ label: string; value: string; bold?: boolean; textClass?: string; bgClass?: string }> = [
            { label: 'Imponibile', value: euro(imponibile) },
            { label: 'IVA', value: euro(iva) },
            { label: 'Totale Lordo', value: euro(totaleDoc), bold: true },
        ];
        if (ritenuta > 0) {
            rows.push({ label: 'Ritenuta Acconto', value: `-${euro(ritenuta)}`, textClass: 'text-rose-600 dark:text-rose-400' });
        }
        rows.push({ label: 'Da bonificare', value: euro(netto), bold: true, bgClass: 'bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-100 dark:border-emerald-900', textClass: 'text-emerald-700 dark:text-emerald-400' });

        return h(HoverCard, null, {
            default: () => [
                h(HoverCardTrigger, { asChild: false }, {
                    default: () => h('div', { 
                        class: 'flex flex-col group cursor-help'
                    }, [
                        // 1. IL LORDO
                        h('span', { 
                            class: `font-black text-sm whitespace-nowrap transition-colors ${
                                isStornata
                                    ? 'text-slate-400'
                                    : (isNota ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-900 group-hover:text-indigo-600 dark:group-hover:text-indigo-400 dark:text-slate-100')
                            }`
                        }, euroSegno(totaleDoc)),
                        
                        // 2. IL NETTO / BONIFICO
                        ritenuta > 0 && !isStornata
                            ? h('span', { class: 'self-start text-xs text-amber-700 font-semibold mt-0.5 bg-amber-50 px-1.5 py-0.5 rounded-md border border-amber-100 dark:bg-amber-950/40 dark:text-amber-300 dark:border-amber-900' }, `Bonifico: ${euro(netto)}`)
                            : null,
                        
                        // «Accredito» in un badge come «Bonifico: …», non una scritta piccola sotto la cifra.
                        isNota && !isStornata
                            ? h('span', { class: 'self-start text-xs text-emerald-700 font-semibold mt-0.5 bg-emerald-50 px-1.5 py-0.5 rounded-md border border-emerald-100 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-900' }, 'Accredito')
                            : null,
                        
                        // Etichetta "Annullato"
                        isStornata
                            ? h('span', { class: 'self-start text-xs text-slate-500 font-semibold mt-0.5 bg-slate-50 px-1.5 py-0.5 rounded-md border border-slate-200 dark:bg-slate-800/60 dark:text-slate-400 dark:border-slate-700' }, 'Annullato')
                            : null
                    ])
                }),
                h(HoverCardContent, { class: 'w-56 p-0 shadow-xl border-gray-200 dark:border-slate-800 z-50', side: 'top', align: 'end', sideOffset: 5 }, {
                    default: () => h('div', { class: 'flex flex-col' }, [
                        h('div', { class: 'px-3 py-2 bg-gray-50 dark:bg-slate-900 border-b border-gray-100 dark:border-slate-800 rounded-t-md' }, [
                            h('span', { class: 'text-[10px] font-bold text-gray-500 dark:text-slate-400 uppercase tracking-wider' }, 'Dettaglio Importi')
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
        fattura: row.original,
        condominioId: condominioId 
    }),
  },
]