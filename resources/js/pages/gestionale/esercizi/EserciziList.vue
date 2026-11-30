<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">

import { computed } from "vue";
import { Head, Link, usePage } from '@inertiajs/vue3';
import GestionaleLayout from '@/layouts/GestionaleLayout.vue';
import DataTable from '@/components/gestionale/esercizi/DataTable.vue';
import { getColumns, type StatoRendicontoBreve } from '@/components/gestionale/esercizi/columns';
import Alert from "@/components/Alert.vue";
import { usePermission } from "@/composables/permissions";
import PageHeaderGuide from '@/components/PageHeaderGuide.vue';
import { CalendarRange, ArrowRightLeft, Lock } from 'lucide-vue-next';
import type { Flash } from '@/types/flash';
import type { Esercizio } from '@/types/gestionale/esercizi';
import type { Building } from '@/types/buildings';
import type { PaginationMeta } from '@/types/pagination';

const props = defineProps<{
  condominio: Building;
  condomini: Building[];
  esercizi: Esercizio[];
  meta: PaginationMeta;
  /** Lo stato del rendiconto di ogni esercizio della pagina. */
  stati_rendiconto?: Record<number, StatoRendicontoBreve>;
  /** Gli esercizi con le date sovrapposte: per ognuno, i nomi di quelli che tocca. */
  sovrapposizioni?: Record<number, string[]>;
}>()

const { generatePath } = usePermission();

const columns = computed(() => getColumns(props.condominio, props.stati_rendiconto ?? {}, props.sovrapposizioni ?? {}));

const page = usePage<{ flash: { message?: Flash } }>();
const flashMessage = computed(() => page.props.flash.message);

// Breadcrumbs testuali per il componente Header
const headerBreadcrumbs = computed(() => [
  { title: 'Gestionale', href: generatePath('gestionale/:condominio', { condominio: props.condominio.id }) },
  { title: 'Elenco Esercizi' }
]);

// Configurazione della guida specifica per gli Esercizi Contabili
const pageGuides = [
  {
    title: 'Ciclo Contabile',
    description: 'L\'Esercizio definisce l\'anno contabile (es. 2024). È il contenitore master che raggruppa tutte le gestioni ordinarie e straordinarie del periodo.',
    icon: CalendarRange,
    colorVariant: 'blue' as const
  },
  {
    title: 'Transizione Fluida',
    description: 'Il sistema ti permette di gestire i mesi a cavallo d\'anno senza interruzioni operative sui pagamenti e sulle fatture.',
    icon: ArrowRightLeft,
    colorVariant: 'emerald' as const
  },
  {
    title: 'Fine anno',
    description: 'Il programma non ha una procedura di fine anno: non scrive le scritture di chiusura, non riporta i saldi pregressi (Rata 0) sull\'esercizio nuovo e non apre il successivo. Lo stato «Chiuso» non fa niente di tutto questo: tieni aperto l\'esercizio in corso.',
    icon: Lock, // Il lucchetto è lo stato «Chiuso», che non fa il passaggio all'anno nuovo
    colorVariant: 'amber' as const
  }
];
</script>

<template>
  <Head title="Elenco esercizi" />

  <GestionaleLayout>

    <div class="px-6 py-8 space-y-4"> 

      <PageHeaderGuide
        page-title="Esercizi contabili"
        page-subtitle="Gli anni contabili del condominio. Il programma non ha il passaggio all'anno nuovo: non mettere lo stato su «Chiuso», tieni aperto l'esercizio in corso."
        :guides="pageGuides"
        :breadcrumbs="headerBreadcrumbs"
        :video-url="null /* TODO: Inserire URL YouTube 'Come gestire gli anni contabili' */"
        :condominio="props.condominio"
        :condomini="props.condomini"
      />
        
      <div class="w-full">
        <section class="w-full">
          <div v-if="flashMessage" class="py-3">
              <Alert :message="flashMessage.message" :type="flashMessage.type" />
          </div>

          <div class="flex justify-end pb-2">
            <!-- La dispensa dell'assemblea dall'agire entro sei mesi: per esercizio, e per alcune persone se la delibera lo dice. -->
            <Link :href="generatePath('gestionale/:condominio/dispense-sei-mesi', { condominio: props.condominio.id })" data-testid="dispense-sei-mesi"
                  class="text-xs font-semibold text-indigo-700 dark:text-indigo-300 underline">Dispense dei sei mesi</Link>
          </div>
          <div class="border border-slate-200 dark:border-slate-800 rounded-2xl bg-white dark:bg-slate-950 overflow-hidden shadow-sm p-4">
            <DataTable 
              :columns="columns" 
              :data="props.esercizi" 
              :meta="props.meta" 
              :condominio="props.condominio"
            />
          </div>

        </section>
      </div>

    </div>
  </GestionaleLayout>
</template>