<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">

import { ref } from 'vue';
import { watchDebounced } from '@vueuse/core';
import { Link, usePage} from '@inertiajs/vue3';
import { Input } from '@/components/ui/input';
import { Plus, List } from 'lucide-vue-next';
import { usePermission } from "@/composables/permissions";
import { useTabellaServer } from '@/composables/useTabellaServer';
import { Permission } from '@/enums/Permission';
import type { Table } from '@tanstack/vue-table';
import type { Documento } from '@/types/documenti';
import type { Fornitore } from '@/types/fornitori';

// Caricare un documento del fornitore è una modifica del fornitore: la rotta chiede «Modifica anagrafiche»
// (`FornitorePolicy::update`, Coda 402), non i permessi dell'archivio dei documenti.
const { generateRoute, hasPermission, generatePath } = usePermission();

// Change this to allow table reset when filter cleared
const { table } = defineProps<{
  table: Table<Documento>
}>()

// Page props
const page = usePage<{ fornitore: Fornitore }>()

const { filtra, filtroIniziale } = useTabellaServer(() =>
  route(generateRoute('fornitori.documenti.index'), { fornitore: page.props.fornitore.id }),
)

// La casella nasce con la ricerca che il server ha già applicato.
const nameFilter = ref(filtroIniziale('name'))

watchDebounced(
  [nameFilter],
  ([name]) => {
    filtra(
      { name: name || null },
      () => {
        if (!name) {
          table.reset()
        }
      },
    )
  },
  { debounce: 300 }
)

</script>

<template>
<div class="flex flex-wrap items-center justify-between gap-2 w-full mb-3">
  <!-- Left: Filters -->
  <div class="flex items-center space-x-2">
    <!-- Subject Filter -->
    <Input
      placeholder="Filtra per titolo..."
      v-model="nameFilter"
      class="h-8 w-[150px] lg:w-[250px]"
    />

  </div>

  <!-- Right: Action buttons -->
  <div class="flex flex-wrap items-center gap-2">
    <Link 
      as="button"
      v-if="hasPermission([Permission.EDIT_ANAGRAFICHE])"
       :href="route(generateRoute('fornitori.documenti.create'), { fornitore: page.props.fornitore.id })"
      class="inline-flex items-center gap-2 rounded-md bg-primary px-3 py-1.5 text-sm font-medium text-primary-foreground hover:bg-primary/90"
    >
      <Plus class="w-4 h-4" />
      <span>Crea</span>
    </Link>

    <Link
      as="button"
      :href="generatePath('fornitori')"
      class="inline-flex items-center justify-center gap-2 rounded-md bg-primary px-3 py-1.5 text-sm font-medium text-primary-foreground hover:bg-primary/90"
    >
      <List class="w-4 h-4" />
      <span>Fornitori</span>
    </Link>

  </div>
</div>


</template>
