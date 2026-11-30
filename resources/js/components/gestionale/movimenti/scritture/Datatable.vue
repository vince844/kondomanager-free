<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { ref } from 'vue';
import { useTabellaServer } from '@/composables/useTabellaServer';
import { router } from '@inertiajs/vue3';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { FlexRender, getCoreRowModel, useVueTable } from '@tanstack/vue-table';
import { Empty, EmptyHeader, EmptyMedia, EmptyTitle, EmptyDescription } from '@/components/ui/empty';
import DataTablePagination from '@/components/DataTablePagination.vue';
import DataTableToolbar from './DataTableToolbar.vue';
import { usePermission } from "@/composables/permissions";
import { ScrollText, ChevronRight } from 'lucide-vue-next';
import RigheEspanse from './RigheEspanse.vue';
import type { ColumnDef, SortingState } from '@tanstack/vue-table';
import type { Building } from '@/types/buildings';
import type { Esercizio } from '@/types/gestionale/esercizi';
import type { ScritturaRow } from './columns';

const props = defineProps<{
  columns: ColumnDef<ScritturaRow>[],
  data: ScritturaRow[],
  condominio: Building,
  esercizio: Esercizio,
  meta: {
    current_page: number,
    per_page: number,
    last_page: number,
    total: number
  }
}>()

const { generateRoute } = usePermission();
const { inCorso, ordinamento, suPaginazione, suOrdinamento } =
  useTabellaServer(() => route(generateRoute('gestionale.esercizi.scritture.index'), { condominio: props.condominio.id, esercizio: props.esercizio.id, }));

// ⚠️ **Stesso idioma delle altre quattro liste che espandono una riga** (Comunicazioni, Eventi,
// Documenti, Segnalazioni: `expandedIds` + `isExpanded`/`toggleExpanded`), non il modello di
// espansione di TanStack — qui il pannello aperto non è una sotto-riga TanStack, è un `<tr>` in
// più con `colspan`, deciso così in docs/registri_contabili.md §10.4 per non introdurre un
// modello di riga per una cosa che riga non è.
const expandedIds = ref<Set<number>>(new Set());
const isExpanded = (id: number) => expandedIds.value.has(id);
const toggleExpanded = (id: number) => {
  if (expandedIds.value.has(id)) {
    expandedIds.value.delete(id);
  } else {
    expandedIds.value.add(id);
  }
};

const table = useVueTable({
  get data() { return props.data ?? [] },
  get columns() { return props.columns ?? [] },
  pageCount: props.meta.last_page,
  state: {
    pagination: {
      pageIndex: props.meta.current_page - 1,
      pageSize: props.meta.per_page,
    },
    get sorting() { return ordinamento.value },
  },
  manualPagination: true,
  // Senza questo la libreria ordina le righe che ha, cioè la pagina visibile.
  manualSorting: true,
  onPaginationChange: updater => {
    const stato = table.getState().pagination
    const p = typeof updater === 'function' ? updater(stato) : updater
    suPaginazione(p.pageIndex + 1, p.pageSize, stato.pageSize)
  },
  onSortingChange: suOrdinamento,
  getCoreRowModel: getCoreRowModel(),
})
</script>

<template>
  <div class="space-y-4">
    <div class="flex items-center">
      <DataTableToolbar :table="table" />
    </div>

    <div class="rounded-md border bg-white dark:bg-slate-950 overflow-hidden">

      <Table v-if="table.getRowModel().rows?.length > 0" class="table-fixed w-full">
        <TableHeader>
          <TableRow v-for="headerGroup in table.getHeaderGroups()" :key="headerGroup.id" class="bg-gray-50/50 dark:bg-slate-900/50">
            <!-- Colonna del chevron: fuori dal modello TanStack, è il segnale visivo che la riga
                 è cliccabile e si espande — vedi la nota sopra sul motivo della scelta. -->
            <TableHead class="w-8 px-2" />
            <TableHead
              v-for="header in headerGroup.headers"
              :key="header.id"
              class="px-4"
              :style="{ width: header.getSize() + 'px' }"
            >
              <FlexRender
                v-if="!header.isPlaceholder"
                :render="header.column.columnDef.header"
                :props="header.getContext()"
              />
            </TableHead>
          </TableRow>
        </TableHeader>
        <TableBody>
          <template v-for="row in table.getRowModel().rows" :key="row.id">
            <TableRow
              :data-state="row.getIsSelected() ? 'selected' : undefined"
              class="hover:bg-gray-50/50 dark:hover:bg-slate-900/50 transition-colors cursor-pointer"
              @click="toggleExpanded(row.original.id)"
            >
              <TableCell class="w-8 px-2 py-3">
                <!-- Un pulsante vero, non un'icona: la riga si apre col mouse cliccando ovunque,
                     ma da tastiera serve un elemento focalizzabile. Tolta la colonna azioni, non
                     ne restava nessuno — trovato dalla revisione della beta.24. `.stop` perché
                     il clic sul pulsante non deve risalire alla riga e richiudere il pannello. -->
                <button
                  type="button"
                  class="inline-flex items-center justify-center rounded focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary/40"
                  :aria-expanded="isExpanded(row.original.id)"
                  :aria-label="isExpanded(row.original.id) ? 'Chiudi il dettaglio' : 'Apri il dettaglio'"
                  @click.stop="toggleExpanded(row.original.id)"
                >
                  <ChevronRight
                    class="w-4 h-4 text-slate-400 dark:text-slate-400 transition-transform"
                    :class="{ 'rotate-90': isExpanded(row.original.id) }"
                  />
                </button>
              </TableCell>
              <TableCell
                v-for="cell in row.getVisibleCells()"
                :key="cell.id"
                class="px-4 py-3"
                :style="{ width: cell.column.getSize() + 'px' }"
              >
                <FlexRender :render="cell.column.columnDef.cell" :props="cell.getContext()" />
              </TableCell>
            </TableRow>
            <!-- Il pannello richiesto dal §10.1.1: le righe di partita doppia, senza cambiare
                 pagina. `colspan` include la colonna del chevron: +1 sulle celle visibili. -->
            <TableRow v-if="isExpanded(row.original.id)" class="bg-slate-50/40 dark:bg-slate-900/40 hover:bg-slate-50/40 dark:hover:bg-slate-900/40">
              <TableCell :colspan="row.getVisibleCells().length + 1" class="px-4 py-3">
                <RigheEspanse :righe="row.original.righe" :scrittura-id="row.original.id" :condominio-id="props.condominio.id" :esercizio-id="props.esercizio.id" />
              </TableCell>
            </TableRow>
          </template>
        </TableBody>
      </Table>

      <Empty v-else class="py-12 bg-slate-50/50 dark:bg-slate-900/50">
        <EmptyHeader class="max-w-4xl">
          <EmptyMedia variant="icon" class="bg-violet-50/50 dark:bg-violet-900/20 text-violet-500">
            <ScrollText class="w-8 h-8" />
          </EmptyMedia>
          <EmptyTitle>Nessuna scrittura trovata</EmptyTitle>
          <EmptyDescription>
            Non ci sono scritture contabili che corrispondono ai criteri. <br>
            Modifica i filtri di ricerca o cambia esercizio.
          </EmptyDescription>
        </EmptyHeader>
      </Empty>

    </div>

    <div v-if="table.getRowModel().rows?.length > 0 && props.meta.last_page > 1" class="flex items-center justify-end">
      <DataTablePagination :table="table" :meta="props.meta" />
    </div>
  </div>
</template>
