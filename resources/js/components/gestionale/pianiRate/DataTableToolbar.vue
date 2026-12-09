<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">

import { computed, ref } from 'vue';
import { watchDebounced } from '@vueuse/core';
import { usePage, Link } from '@inertiajs/vue3';
import { Input } from '@/components/ui/input';
import { Plus } from 'lucide-vue-next';
import { usePermission } from '@/composables/permissions';
import { useTabellaServer } from '@/composables/useTabellaServer';
import type { Table } from '@tanstack/vue-table';
import type { Building } from '@/types/buildings';
import type { PianoRate } from '@/types/gestionale/piani-rate';
import type { Esercizio } from '@/types/gestionale/esercizi';
import { motivoDelNuovoPianoSpento } from '@/lib/gestionale/pianiRate/nuovoPiano';

// Props
const props = defineProps<{ table: Table<PianoRate> }>();

// Page props
const page = usePage<{ condominio: Building; esercizio: Esercizio }>();

// Permissions / routes
const { generateRoute } = usePermission();

// Filters
const { filtra, filtroIniziale } = useTabellaServer(() =>
  route(generateRoute('gestionale.esercizi.piani-rate.index'), { condominio: page.props.condominio.id, esercizio: page.props.esercizio.id  }),
)

// Fuori dall'esercizio in corso il pulsante è spento e la riga sotto dice perché, con la frase del server (decisione 1081, riga P01).
const motivoSpento = computed(() => motivoDelNuovoPianoSpento(page.props.esercizio))

// La casella nasce con la ricerca che il server ha già applicato.
const nameFilter = ref(filtroIniziale('nome'))

// Watch filters with debounce
watchDebounced(
  [nameFilter],
  () => {
    filtra(
      { nome: nameFilter.value || null },
      () => {
        if (!nameFilter.value) props.table.reset()
      },
    )
  },
  { debounce: 300 }
)
</script>

<template>
  <div class="w-full mb-3">
  <div class="flex items-center justify-between w-full">
    
    <div class="flex items-center space-x-2">
      <div class="flex items-center space-x-2">
        <Input
          placeholder="Filtra per nome..."
          v-model="nameFilter"
          class="h-8 w-[150px] lg:w-[250px]"
        />

      </div>
    </div>

    <button
      v-if="motivoSpento"
      type="button"
      disabled
      aria-describedby="nuovo-piano-spento"
      data-testid="nuovo-piano"
      class="inline-flex items-center gap-2 px-3 py-2 rounded-lg bg-slate-900 dark:bg-slate-700 border border-slate-800 shadow-sm text-xs font-medium text-white opacity-50 cursor-not-allowed"
    >
      <Plus class="w-3.5 h-3.5" />
      <span>Nuovo piano rate</span>
    </button>
    <Link
      v-else
      :href="route(generateRoute('gestionale.esercizi.piani-rate.create'), { condominio: page.props.condominio.id, esercizio: page.props.esercizio.id })"
      class="inline-flex items-center gap-2 px-3 py-2 rounded-lg bg-slate-900 dark:bg-slate-700 border border-slate-800 shadow-sm text-xs font-medium text-white hover:bg-slate-800 dark:hover:bg-slate-600 transition-colors"
      data-testid="nuovo-piano"
      prefetch
    >
      <Plus class="w-3.5 h-3.5" />
      <span>Nuovo piano rate</span>
    </Link>

  </div>
  <p v-if="motivoSpento" id="nuovo-piano-spento" class="mt-2 text-xs text-slate-600 dark:text-slate-400 text-right" data-testid="nuovo-piano-spento">{{ motivoSpento }}</p>
  </div>
</template>
