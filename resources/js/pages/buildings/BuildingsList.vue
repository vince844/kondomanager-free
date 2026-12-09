<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">

import { computed } from "vue";
import { usePage, Head, Link } from "@inertiajs/vue3";
import DataTable from '@/components/buildings/DataTable.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeaderGuide from '@/components/PageHeaderGuide.vue';
import { columns } from '@/components/buildings/columns';
import Alert from "@/components/Alert.vue";
import { trans } from 'laravel-vue-i18n';
import { Building2, CalendarPlus, MousePointerClick, FolderPlus } from 'lucide-vue-next';
import { PULSANTE_NERO } from '@/lib/gestionale/esercizi/graficaNuova';
import type { BreadcrumbItem } from '@/types';
import type { Flash } from '@/types/flash';
import type { Building } from '@/types/buildings';

defineProps<{ 
  buildings: Building[], 
  meta: {
    current_page: number,
    per_page: number,
    last_page: number,
    total: number
  },
  /** «Apri gli esercizi» (1.13.0-beta.2, tappa 4b): quanti condomini hanno l'esercizio in corso già finito, e dove si apre la pagina. Null se nessuno. */
  aperturaInBlocco?: { quanti: number; href: string } | null
}>()

const page = usePage<{ flash: { message?: Flash } }>();
const flashMessage = computed(() => page.props.flash.message);

const pageGuides = computed(() => [
  {
    title: trans('condomini.guides.portfolio_title'),
    description: trans('condomini.guides.portfolio_desc'),
    icon: Building2,
    colorVariant: 'blue' as const
  },
  {
    title: trans('condomini.guides.quick_access_title'),
    description: trans('condomini.guides.quick_access_desc'),
    icon: MousePointerClick,
    colorVariant: 'emerald' as const
  },
  {
    title: trans('condomini.guides.new_acquisitions_title'),
    description: trans('condomini.guides.new_acquisitions_desc'),
    icon: FolderPlus,
    colorVariant: 'amber' as const
  }
]);

</script>

<template>
  <Head :title="trans('condomini.header.list_buildings_head')" />

  <AppLayout :breadcrumbs="[]"> <div class="px-6 py-8 space-y-4">
      
      <PageHeaderGuide
        :page-title="trans('condomini.header.list_buildings_title')" 
        :page-subtitle="trans('condomini.header.list_buildings_description')"
        :guides="pageGuides"
        :breadcrumbs="[]"
        :video-url="null"
      >
        <!-- Nella testata, non nella fila di «Crea condominio»; al telefono sta sotto «Opzioni» con gli altri pulsanti della testata. -->
        <template v-if="aperturaInBlocco" #actions>
          <Link :href="aperturaInBlocco.href" :class="PULSANTE_NERO" data-testid="apri-gli-esercizi"
            :title="aperturaInBlocco.quanti === 1 ? '1 condominio ha l\'esercizio in corso già finito' : `${aperturaInBlocco.quanti} condomini hanno l'esercizio in corso già finito`">
            <CalendarPlus class="size-3.5 shrink-0" aria-hidden="true" />
            <span>Apri gli esercizi</span>
            <span class="inline-block min-w-5 rounded-md bg-white px-1.5 text-center text-xs leading-[18px] font-semibold text-neutral-950 dark:bg-neutral-950 dark:text-white" data-testid="numero-da-aprire">{{ aperturaInBlocco.quanti }}</span>
          </Link>
        </template>
      </PageHeaderGuide>

      <div class="w-full">
        <section class="w-full">
          <div v-if="flashMessage" class="py-4">
            <Alert :message="flashMessage.message" :type="flashMessage.type" />
          </div>

          <div class="border border-slate-200 dark:border-slate-800 rounded-2xl bg-white dark:bg-slate-950 overflow-hidden shadow-sm p-4">
            <DataTable :columns="columns" :data="buildings" :meta="meta" /> 
          </div>
        </section>
      </div>

    </div>
  </AppLayout> 
</template>