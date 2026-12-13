// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { h } from 'vue'
import DropdownAction from './DataTableRowActions.vue'
import DataTableColumnHeader from './DataTableColumnHeader.vue'
import { CalendarDays, Info, Banknote, Coins, Building2, CheckCircle, RotateCcw } from 'lucide-vue-next'
import { useFormat } from '@/composables/useFormat'
import { HoverCard, HoverCardContent, HoverCardTrigger } from '@/components/ui/hover-card'
import type { ColumnDef } from '@tanstack/vue-table'
import type { Incasso } from '@/types/gestionale/movimenti'

const { formatDate } = useFormat()

export const createColumns = (condominioId: number): ColumnDef<Incasso>[] => [

  // ── 1. RIFERIMENTO: Protocollo + Date accorpati ────────────────────
  {
    accessorKey: 'numero_protocollo',
    header: ({ column }) => h(DataTableColumnHeader, { column, title: 'Riferimento' }),
    enableSorting: false,
    size: 130,
    cell: ({ row }) => {
      const dataComp = formatDate(row.original.data_competenza)
      const dataReg  = row.original.data_registrazione ? formatDate(row.original.data_registrazione) : '-'

      return h('div', { class: 'flex flex-col gap-0.5' }, [
        h('span', { class: 'text-xs font-bold whitespace-nowrap text-slate-700 dark:text-slate-200' },
          '#' + row.getValue('numero_protocollo')
        ),
        h('span', { class: 'text-xs text-slate-600 dark:text-slate-300 font-medium whitespace-nowrap' }, dataComp),
        h('span', { class: 'text-xs text-slate-400 dark:text-slate-400 whitespace-nowrap' }, `Reg: ${dataReg}`),
      ])
    },
  },

  // ── 2. SOGGETTO (invariato) ────────────────────────────────────────
  {
    accessorKey: 'pagante',
      /**
       * ⚠️ **Non ordinabile.** «Soggetto» è una relazione risolta a video riga per riga: senza scegliere la chiave non ha un ordine.
       */
      enableSorting: false,
    header: ({ column }) => h(DataTableColumnHeader, { column, title: 'Soggetto' }),
    size: 180,
    cell: ({ row }) => {
      const pagante      = row.original.pagante || { principale: 'Sconosciuto', altri_count: 0, lista_completa: '', ruolo: '' }
      // Decisione 539 (5), come il dettaglio (538): chi ha pagato davvero, quando il versamento ha scritto le coppie degli eredi. Per il versamento di un
      // erede il suo nome, con sotto «erede, sul debito di …», e il collegamento al suo estratto conto; senza, la posizione come sempre.
      const haPagato     = row.original.ha_pagato ?? null
      const anagraficaId = haPagato ? haPagato.anagrafica_id : row.original.anagrafica_id_principale

      const nameSpan = h('span', {
        class: 'font-bold text-sm text-blue-600 dark:text-blue-400 truncate hover:underline cursor-pointer',
      }, haPagato ? haPagato.nome : pagante.principale)

      const altriBadge = !haPagato && pagante.altri_count > 0
        ? h('span', {
            class: 'inline-flex items-center justify-center px-1.5 py-0.5 text-[10px] font-bold text-blue-700 dark:text-blue-300 bg-blue-100 dark:bg-blue-950/60 rounded-full cursor-help ml-1.5 shrink-0',
            title: pagante.lista_completa,
          }, `+${pagante.altri_count}`)
        : null

      const nameRow = anagraficaId
        ? h('a', {
            href: `/admin/gestionale/${condominioId}/anagrafiche/${anagraficaId}/estratto-conto`,
            class: 'flex items-center min-w-0',
          }, [nameSpan, altriBadge].filter(Boolean))
        : h('div', { class: 'flex items-center min-w-0' }, [nameSpan, altriBadge].filter(Boolean))

      const sotto     = haPagato ? haPagato.sotto : (pagante.ruolo || 'Condòmino')
      const versatoDa = haPagato ? haPagato.versato_da : pagante.versato_da

      return h('div', { class: 'flex flex-col gap-0.5 overflow-hidden' }, [
        nameRow,
        // La riga sotto il nome: il ruolo, o di chi era il debito (una frase, a capo e non troncata).
        sotto ? h('span', { class: haPagato ? 'text-xs text-slate-500 dark:text-slate-400 leading-tight break-words' : 'text-xs text-slate-400 dark:text-slate-400' }, sotto) : null,
        // Coda 167: il versamento l'ha fatto un'altra persona per conto di questa posizione. A capo e non troncato (R18):
        // un nome lungo coi puntini non dice più chi ha versato.
        versatoDa
          ? h('span', { class: 'text-xs text-sky-700 dark:text-sky-300 leading-tight break-words' }, `Versato da ${versatoDa}`)
          : null,
      ].filter(Boolean))
    },
  },

  // ── 3. DESCRIZIONE (invariata) ─────────────────────────────────────
  {
    accessorKey: 'causale',
    header: ({ column }) => h(DataTableColumnHeader, { column, title: 'Descrizione' }),
    size: 240,
    cell: ({ row }) => {
      const gestione   = row.original.gestione_nome || 'Generica'
      const dettagli   = row.original.dettagli_rate || []
      // Per rata e non per numero: con due gestioni le rate «n. 1» sono due.
      const rateUniche = new Set(dettagli.map((d: any) => d.rata_id ?? d.numero)).size
      const piuGestioni = new Set(dettagli.map((d: any) => d.gestione).filter(Boolean)).size > 1
      const haCredito  = dettagli.some((d: any) => d.tipo === 'credito')

      const riassuntoRate = dettagli.length > 0
        ? `${rateUniche} ${rateUniche === 1 ? 'rata' : 'rate'}` + (haCredito ? ' · credito usato' : '')
        : 'Acconto / Generico'

      // Un badge per gestione: l'incasso che paga rate di due gestioni le dice tutte e due, come oggi dice quella dell'intestazione.
      const nomiGestioni: string[] = row.original.gestioni_nomi?.length ? row.original.gestioni_nomi : [gestione]
      const gestioneBadge = h('span', { class: 'inline-flex flex-wrap items-center gap-1' }, nomiGestioni.map((nome: string) => h('span', {
        key: nome,
        class: 'inline-flex items-center gap-1 text-[10px] font-bold px-1.5 py-0.5 rounded-md uppercase tracking-wider whitespace-nowrap bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400 border border-slate-200 dark:border-slate-700 shrink-0 max-w-[200px]',
      }, [
        h(CalendarDays, { class: 'w-3 h-3 shrink-0' }),
        h('span', { class: 'truncate' }, nome),
      ])))

      const dettaglioBadge = dettagli.length > 0
        ? h(HoverCard, null, {
            default: () => [
              h(HoverCardTrigger, { asChild: false }, {
                default: () => h('span', {
                  class: 'inline-flex items-center gap-1 text-[10px] font-bold px-1.5 py-0.5 rounded-md uppercase tracking-wider whitespace-nowrap bg-blue-50 dark:bg-blue-950/40 text-blue-600 dark:text-blue-300 border border-blue-200 dark:border-blue-900 cursor-help shrink-0',
                }, [
                  h(Info, { class: 'w-3 h-3 shrink-0' }),
                  riassuntoRate,
                ]),
              }),
              h(HoverCardContent, { class: 'w-64 p-0 shadow-xl border-gray-200 dark:border-slate-800 z-50', side: 'top', align: 'start', sideOffset: 5 }, {
                default: () => h('div', { class: 'flex flex-col' }, [
                  h('div', { class: 'px-3 py-2 bg-gray-50 dark:bg-slate-900 border-b border-gray-100 dark:border-slate-800 rounded-t-md flex items-center justify-between' }, [
                    h('span', { class: 'text-[10px] font-bold text-gray-500 dark:text-slate-400 uppercase tracking-wider' }, 'Dettaglio Copertura'),
                    (haCredito && dettagli.some((d: any) => d.tipo === 'contanti'))
                      ? h('span', { class: 'text-[9px] bg-blue-100 dark:bg-blue-950/60 text-blue-600 dark:text-blue-300 px-1.5 py-0.5 rounded-full font-semibold' }, 'Misto')
                      : null,
                  ]),
                  h('div', { class: 'p-2 space-y-1.5' },
                    dettagli.map((rata: any) => {
                      const isCredito = rata.tipo === 'credito'
                      return h('div', {
                        class: `flex items-center justify-between text-xs px-2 py-1 rounded-md ${isCredito ? 'bg-blue-50' : 'bg-gray-50'}`,
                      }, [
                        h('div', { class: 'flex items-center gap-2' }, [
                          h(isCredito ? Coins : Banknote, {
                            class: `w-3 h-3 shrink-0 ${isCredito ? 'text-blue-500' : 'text-emerald-500'}`,
                          }),
                          h('div', { class: 'flex flex-col' }, [
                            h('span', { class: 'font-medium text-gray-700 dark:text-slate-200' },
                              `Rata n.${rata.numero}` + (rata.immobile ? ` · ${rata.immobile}` : '') // `immobile` è già l'etichetta («Int. 3» o il nome)
                            ),
                            h('span', { class: 'text-[9px] text-gray-400 dark:text-slate-400' }, piuGestioni && rata.gestione ? `${rata.gestione} · ${rata.scadenza}` : rata.scadenza),
                            // Coda 167 (R6): la rata di chi ha versato che riceve la parte in più.
                            rata.credito_di
                              ? h('span', { class: 'text-[9px] text-sky-700 dark:text-sky-400' }, `parte in più, sulla rata di ${rata.credito_di}`)
                              : null,
                          ]),
                        ]),
                        h('div', { class: 'flex flex-col items-end gap-0.5' }, [
                          h('span', { class: `font-bold ${isCredito ? 'text-blue-600' : 'text-emerald-600'}` }, rata.importo_formatted),
                          h('span', { class: `text-[9px] font-semibold uppercase tracking-wide ${isCredito ? 'text-blue-400' : 'text-emerald-400'}` },
                            isCredito ? 'Credito' : 'Contanti'
                          ),
                        ]),
                      ])
                    })
                  ),
                ]),
              }),
            ],
          })
        : null

      // Decisione 1311: il versamento senza rata nella gestione è un acconto, da scalare dalle rate quando nascono.
      const accontoBadge = row.original.acconto
        ? h('span', {
            'data-testid': 'badge-acconto',
            class: 'inline-flex items-center text-xs font-bold px-1.5 py-0.5 rounded-md uppercase tracking-wider whitespace-nowrap bg-amber-100 dark:bg-amber-950/50 text-amber-800 dark:text-amber-200 border border-amber-200 dark:border-amber-900 shrink-0',
          }, 'Acconto')
        : null

      // Coda 1078: la persona non ha quote nella gestione dell'acconto, e nessuna rata lo scalerà: il segno grigio accanto a «Acconto».
      const senzaQuoteBadge = row.original.acconto && row.original.senza_quote
        ? h('span', {
            'data-testid': 'badge-senza-quote',
            class: 'inline-flex items-center text-xs font-bold px-1.5 py-0.5 rounded-md uppercase tracking-wider whitespace-nowrap bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 shrink-0',
          }, 'Senza quote')
        : null
      const accontoSegni = [accontoBadge, senzaQuoteBadge].filter(Boolean)
      const accontoRiga = accontoSegni.length > 0 ? h('div', { class: 'flex flex-wrap items-center gap-1.5' }, accontoSegni) : null

      return h('div', { class: 'flex flex-col gap-1 overflow-hidden' }, [
        h('span', { class: 'font-bold text-sm text-slate-900 dark:text-slate-100 truncate' }, row.getValue('causale')),
        // Sempre impilate verticalmente (mai affiancate): con "flex-wrap" un
        // badge corto come "1 RATA" finiva sulla stessa riga della gestione,
        // mentre uno più lungo come "1 RATA · CREDITO USATO" andava a capo —
        // stesso layout, resa incoerente in base alla sola lunghezza del testo.
        h('div', { class: 'flex flex-col items-start gap-1 min-w-0' }, [gestioneBadge, dettaglioBadge, accontoRiga].filter(Boolean)),
      ])
    },
  },

  // ── 4. IMPORTO + RISORSA accorpati ────────────────────────────────
  {
    accessorKey: 'importo_totale_raw',
      /**
       * ⚠️ **Non ordinabile.** «Importo» è un totale ricomposto dalle righe della scrittura, non un campo.
       */
      enableSorting: false,
    header: ({ column }) => h(DataTableColumnHeader, { column, title: 'Importo' }),
    size: 150,
    cell: ({ row }) => {
      const formatted = row.original.importo_totale_formatted
      const cassaNome = row.original.cassa_nome || 'N/D'
      const cassaTipo = row.original.cassa_tipo_label || 'Risorsa'
      const dettagli  = row.original.dettagli_rate || []
      const haCredito = dettagli.some((d: any) => d.tipo === 'credito')

      // Se l'amministratore ha chiamato la cassa col nome del suo tipo (es.
      // "Conto Corrente"), il tipo ripeterebbe lo stesso testo appena mostrato
      // sopra: lo mostriamo solo quando aggiunge un'informazione in più.
      const tipoRidondante = cassaNome.trim().toLowerCase() === cassaTipo.trim().toLowerCase()

      // Nessuna cassa toccata (importo versato € 0) ma la scrittura è coperta
      // da credito: "N/D" da solo sembrerebbe un dato mancante, non una scelta
      // intenzionale. Sostituiamo con un'indicazione esplicita.
      const risorsaRow = (cassaNome === 'N/D' && haCredito)
        ? h('div', { class: 'flex items-center gap-1 min-w-0' }, [
            h(Coins, { class: 'w-3 h-3 text-blue-500 shrink-0' }),
            h('span', { class: 'text-[11px] text-blue-600 dark:text-blue-400 font-semibold truncate' }, 'Credito pregresso'),
          ])
        : h('div', { class: 'flex items-center gap-1 min-w-0' }, [
            h(Building2, { class: 'w-3 h-3 text-slate-400 dark:text-slate-400 shrink-0' }),
            h('span', { class: 'text-[11px] text-slate-400 dark:text-slate-400 truncate', title: cassaNome }, cassaNome),
          ])

      return h('div', { class: 'flex flex-col gap-0.5 group cursor-default' }, [
        h('span', { class: 'font-black text-sm whitespace-nowrap text-slate-900 dark:text-slate-100 group-hover:text-emerald-600 dark:group-hover:text-emerald-400 transition-colors tabular-nums' },
          formatted
        ),
        risorsaRow,
        (cassaNome === 'N/D' && haCredito) || tipoRidondante ? null : h('span', { class: 'text-[11px] text-slate-400 dark:text-slate-400 whitespace-nowrap' }, cassaTipo),
      ].filter(Boolean))
    },
  },

  // ── 5. STATO (invariato) ───────────────────────────────────────────
  {
    accessorKey: 'stato',
    header: ({ column }) => h(DataTableColumnHeader, { column, title: 'Stato' }),
    size: 110,
    cell: ({ row }) => {
      // Stornato con il predicato del server (1.13.0-beta.2): l'originale che resta «registrata» in un anno approvato o bloccato si
      // legge «Stornato» come quello «annullata».
      const stato = row.original.stornato ? 'annullata' : row.getValue('stato') as string

      const config: Record<string, { label: string; class: string; icon: any }> = {
        registrata: {
          label: 'Confermato',
          class: 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-900',
          icon: CheckCircle,
        },
        annullata: {
          label: 'Stornato',
          class: 'bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-900',
          icon: RotateCcw,
        },
      }

      const { label, class: cssClass, icon } = config[stato] ?? config['registrata']

      return h('span', {
        class: `inline-flex items-center gap-1.5 text-[10px] font-bold px-2 py-1 rounded-md uppercase tracking-wider whitespace-nowrap ${cssClass}`,
      }, [
        h(icon, { class: 'w-3 h-3 shrink-0' }),
        label,
      ])
    },
  },

  // ── 6. AZIONI (invariato) ──────────────────────────────────────────
  {
    id: 'actions',
    enableHiding: false,
    size: 50,
    cell: ({ row }) => h(DropdownAction, {
      incasso: row.original,
      condominioId: condominioId,
    }),
  },
]