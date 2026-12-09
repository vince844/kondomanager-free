<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">

import { ref } from 'vue';
import { watchDebounced } from '@vueuse/core';
import { usePage, Link } from '@inertiajs/vue3';
import { Input } from '@/components/ui/input';
import { Plus } from 'lucide-vue-next';
import { usePermission } from '@/composables/permissions';
import { useTabellaServer } from '@/composables/useTabellaServer';
import type { Table } from '@tanstack/vue-table';
import type { Gestione } from '@/types/gestionale/gestioni';
import type { Building } from '@/types/buildings';
import type { Esercizio } from '@/types/gestionale/esercizi';

// Props
const props = defineProps<{ table: Table<Gestione> }>();

// Page props
const page = usePage<{ condominio: Building; esercizio: Esercizio }>();

// Permissions / routes
const { generateRoute } = usePermission();

// Filters
// Richiesta condivisa: riparte da ciò che c'è nell'URL invece di ricostruirlo
const { filtra, filtroIniziale } = useTabellaServer(() =>
  route(generateRoute('gestionale.esercizi.gestioni.index'), { condominio: page.props.condominio.id, esercizio: page.props.esercizio.id }),
)

// La casella nasce con la ricerca che il server ha già applicato.
const nameFilter = ref(filtroIniziale('nome'))

// Watch filters with debounce
watchDebounced(
  [nameFilter],
  () => {
    filtra(
      {
        nome: nameFilter.value || null,
      },
      () => {
        if (!nameFilter.value) props.table.reset()
      },
    )
  },
  { debounce: 300 }
)
</script>

<template>
  <div class="flex items-center justify-between w-full mb-3">
    
    <div class="flex items-center space-x-2">
      <div class="flex items-center space-x-2">
        <Input
          placeholder="Filtra per nome..."
          v-model="nameFilter"
          class="h-8 w-[150px] lg:w-[250px]"
        />

      </div>
    </div>

    <!-- Un esercizio approvato o bloccato non cambia le sue gestioni (decisione 1235 (1)): niente «Nuova gestione»; il server rifiuta comunque. -->
    <Link
      v-if="!['approvato', 'bloccato', 'chiuso'].includes(page.props.esercizio?.stato ?? '')"
      :href="route(generateRoute('gestionale.esercizi.gestioni.create'), { condominio: page.props.condominio.id, esercizio: page.props.esercizio.id})"
      class="inline-flex items-center gap-2 px-3 py-2 rounded-lg bg-slate-900 dark:bg-slate-700 border border-slate-800 shadow-sm text-xs font-medium text-white hover:bg-slate-800 dark:hover:bg-slate-600 transition-colors"
      prefetch
    >
      <Plus class="w-3.5 h-3.5" />
      <span>Nuova gestione</span>
    </Link>

  </div>
</template>
