<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts" generic="TData">

import { Link, usePage } from '@inertiajs/vue3';
import { Plus, List } from 'lucide-vue-next';
import { usePermission } from "@/composables/permissions";
import { Permission }  from "@/enums/Permission";
import type { Table } from '@tanstack/vue-table';
import type { Fornitore } from '@/types/fornitori';

defineProps<{
  table: Table<TData>
}>()

// Associare un referente è una modifica del fornitore: la rotta chiede «Modifica anagrafiche» (`FornitorePolicy::update`,
// Coda 402).
const { hasPermission, generateRoute, generatePath } = usePermission();
const page = usePage<{ fornitore: Fornitore}>()

</script>

<template>
  <div class="flex flex-wrap items-center justify-between gap-2 w-full mb-3">

    <Link 
      as="button"
      v-if="hasPermission([Permission.EDIT_ANAGRAFICHE])"
      :href="route(generateRoute('fornitori.anagrafiche.create'), { fornitore: page.props.fornitore.id })" 
      class="inline-flex items-center gap-2 rounded-md bg-primary px-3 py-1.5 text-sm font-medium text-primary-foreground hover:bg-primary/90 order-last lg:order-none lg:ml-auto"
    >
      <Plus class="w-4 h-4" />
      <span>Associa</span>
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
</template>
