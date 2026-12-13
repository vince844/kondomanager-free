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
import { Plus, UsersRound } from 'lucide-vue-next';
import TabellaConAlcuneUnitaDialog from '@/components/gestionale/tabelle/TabellaConAlcuneUnitaDialog.vue';
import { usePermission } from '@/composables/permissions';
import { Permission } from '@/enums/Permission';
import { useTabellaServer } from '@/composables/useTabellaServer';
import type { Table } from '@tanstack/vue-table';
import type { Tabella } from '@/types/gestionale/tabelle';
import type { Building } from '@/types/buildings';

// Props
const props = defineProps<{ table: Table<Tabella> }>();

// Page props
const page = usePage<{ condominio: Building }>();

// Permissions / routes
const { generateRoute, hasPermission } = usePermission();
// Palazzine, scale, tabelle e millesimi si cambiano con «Modifica condomini» (PalazzinaController, ScalaController, TabellaController, TabellaQuotaController): senza, i pulsanti non ci sono.
const puoModificare = hasPermission([Permission.EDIT_CONDOMINI]);

// Una sola richiesta che porta tutto: filtri, pagina, righe per pagina, ordinamento
const { filtra, filtroIniziale } = useTabellaServer(() =>
  route(generateRoute('gestionale.tabelle.index'), { condominio: page.props.condominio.id }),
)

// «Con alcune unità» (Coda 1016, decisione 1276 (3)): la finestra della tabella per una spesa che serve solo ad alcune unità, accanto a «Nuova tabella».
const alcuneUnitaAperta = ref(false)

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

    <div v-if="puoModificare" class="flex items-center gap-2">
      <button
        type="button"
        class="inline-flex items-center gap-2 px-3 py-2 rounded-lg bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 shadow-sm text-xs font-medium text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-900 transition-colors"
        data-test="apri-con-alcune-unita"
        @click="alcuneUnitaAperta = true"
      >
        <UsersRound class="w-3.5 h-3.5" />
        <span>Con alcune unità</span>
      </button>

      <Link
        :href="route(generateRoute('gestionale.tabelle.create'), { condominio: page.props.condominio.id })"
        class="inline-flex items-center gap-2 px-3 py-2 rounded-lg bg-slate-900 dark:bg-slate-700 border border-slate-800 shadow-sm text-xs font-medium text-white hover:bg-slate-800 dark:hover:bg-slate-600 transition-colors"
        prefetch
      >
        <Plus class="w-3.5 h-3.5" />
        <span>Nuova tabella</span>
      </Link>
    </div>

  </div>

  <!-- Dalla pagina «Tabelle» il pulsante della finestra è «Crea»: non c'è una voce in cui metterla; dopo, si apre la pagina dei millesimi della tabella nuova. -->
  <TabellaConAlcuneUnitaDialog
    v-if="alcuneUnitaAperta"
    v-model:open="alcuneUnitaAperta"
    :condominio-id="page.props.condominio.id"
    contesto="pagina"
  />
</template>
