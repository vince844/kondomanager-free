<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Il pannello che compare sotto una riga del Libro Giornale quando la si espande.
 *
 * Stessa tabella dare/avere di Show.vue:490-571 (conto, dettaglio, dare, avere) — il malinteso da
 * cui è nato `docs/registri_contabili.md` era proprio che questa vista esistesse solo nel
 * dettaglio: qui compare senza cambiare pagina. Niente footer né badge di quadratura: quelli
 * restano un buon motivo per aprire il dettaglio vero, non vanno duplicati qui.
 */
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Landmark, FileText, ArrowUpRight } from 'lucide-vue-next';
import { useCurrencyFormatter } from '@/composables/useCurrencyFormatter';
import { usePermission } from '@/composables/permissions';
import type { RigaScritturaRow } from './columns';

const props = defineProps<{
  righe: RigaScritturaRow[];
  scritturaId: number;
  condominioId: number;
  esercizioId: number;
}>();

const { euro } = useCurrencyFormatter();
const { generateRoute, generatePath } = usePermission();

/**
 * La quarta porta del mastrino (beta.26, D21.7): davanti a una riga la domanda naturale è «e
 * tutto il resto di questo conto?». Il nome del conto porta al suo mastrino, sull'esercizio in
 * barra, con «indietro» che riporta qui.
 */
const linkMastrino = (contoId: number) => generatePath('gestionale/:condominio/esercizi/:esercizio/conti/:contoContabile/movimenti', {
  condominio: props.condominioId,
  esercizio: props.esercizioId,
  contoContabile: contoId,
}) + '?da=libro-giornale';

/**
 * ⚠️ **Il link al dettaglio vive qui dalla beta.24.** Prima stava in una colonna «azioni» in coda
 * alla tabella; toglierla senza mettere il rimando qui avrebbe lasciato questa pagina senza alcuna
 * via verso il dettaglio della scrittura — che è il difetto che Vincenzo ha visto arrivare.
 */
const linkDettaglio = () => route(generateRoute('gestionale.scritture.show'), {
  condominio: props.condominioId,
  scrittura: props.scritturaId,
});

// Stessa regola di presentazione di Show.vue: prima le righe in DARE, poi in AVERE.
const righeOrdinate = computed(() => {
  return [...props.righe].sort((a, b) => {
    if (a.tipo_riga === 'dare' && b.tipo_riga === 'avere') return -1;
    if (a.tipo_riga === 'avere' && b.tipo_riga === 'dare') return 1;
    return 0;
  });
});
</script>

<template>
  <div class="rounded-md border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-950 overflow-hidden">
    <Table>
      <TableHeader>
        <TableRow class="hover:bg-transparent bg-slate-50/50 dark:bg-slate-900/50">
          <TableHead class="w-1/3 font-bold text-xs">Conto contabile</TableHead>
          <TableHead class="font-bold text-xs">Dettaglio</TableHead>
          <TableHead class="text-right font-bold text-xs text-emerald-700 dark:text-emerald-400 w-32">Dare</TableHead>
          <TableHead class="text-right font-bold text-xs text-blue-700 dark:text-blue-400 w-32">Avere</TableHead>
        </TableRow>
      </TableHeader>
      <TableBody>
        <TableRow v-for="riga in righeOrdinate" :key="riga.id" class="hover:bg-slate-50/50 dark:hover:bg-slate-900/50 transition-colors">
          <TableCell>
            <div class="flex flex-col gap-0.5">
              <Link
                v-if="riga.conto"
                :href="linkMastrino(riga.conto.id)"
                class="text-xs font-bold text-slate-800 dark:text-slate-100 underline decoration-dotted decoration-slate-300 underline-offset-4 hover:text-primary hover:decoration-primary w-fit"
                title="Apri il mastrino: tutti i movimenti di questo conto"
              >{{ riga.conto.nome }}</Link>
              <span v-else class="text-xs font-bold text-slate-800 dark:text-slate-100">Conto non specificato</span>
              <span v-if="riga.conto?.codice" class="text-[10px] text-slate-400 dark:text-slate-400 tabular-nums">{{ riga.conto.codice }}</span>
            </div>
          </TableCell>
          <TableCell>
            <div class="flex flex-col gap-0.5">
              <span v-if="riga.cassa" class="text-xs text-slate-500 dark:text-slate-400 flex items-center gap-1">
                <Landmark class="w-3 h-3 text-slate-400 dark:text-slate-400" />{{ riga.cassa.nome }}
              </span>
              <span v-if="riga.voce_spesa" class="text-xs text-slate-500 dark:text-slate-400 flex items-center gap-1">
                <FileText class="w-3 h-3 text-slate-400 dark:text-slate-400" />{{ riga.voce_spesa.nome }}
              </span>
              <span v-if="riga.note" class="text-xs text-slate-400 dark:text-slate-400 italic">{{ riga.note }}</span>
              <span v-if="!riga.cassa && !riga.voce_spesa && !riga.note" class="text-xs text-slate-400 dark:text-slate-400 italic">
                Nessun dettaglio aggiuntivo
              </span>
            </div>
          </TableCell>
          <TableCell class="text-right">
            <span v-if="riga.tipo_riga === 'dare'" class="font-black text-xs text-emerald-700 dark:text-emerald-400">{{ euro(riga.importo) }}</span>
          </TableCell>
          <TableCell class="text-right">
            <span v-if="riga.tipo_riga === 'avere'" class="font-black text-xs text-blue-700 dark:text-blue-400">{{ euro(riga.importo) }}</span>
          </TableCell>
        </TableRow>
      </TableBody>
    </Table>
    <div class="px-4 py-2 border-t border-slate-100 dark:border-slate-800 bg-slate-50/40 dark:bg-slate-900/40">
      <Link
        :href="linkDettaglio()"
        class="inline-flex items-center gap-1 text-[11px] font-semibold text-primary hover:underline"
      >
        Vedi la scrittura per intero
        <ArrowUpRight class="w-3 h-3" />
      </Link>
    </div>
  </div>
</template>
