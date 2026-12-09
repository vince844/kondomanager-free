<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">

import { computed, ref } from "vue";
import { Head, usePage, Link } from '@inertiajs/vue3';
import GestionaleLayout from '@/layouts/GestionaleLayout.vue';
import DataTable from '@/components/gestionale/gestioni/DataTable.vue'; 
import { createColumns } from '@/components/gestionale/gestioni/columns'
import Alert from "@/components/Alert.vue";
import { usePermission } from "@/composables/permissions";
import PageHeaderGuide from '@/components/PageHeaderGuide.vue';
import GestioniGuide from '@/components/guides/GestioniGuide.vue';
import { Network, Split, Infinity } from 'lucide-vue-next';
import type { Flash } from '@/types/flash';
import type { AggancioAllInCorso, Gestione } from '@/types/gestionale/gestioni';
import type { Building } from '@/types/buildings';
import type { Esercizio } from "@/types/gestionale/esercizi";
import type { PaginationMeta } from '@/types/pagination';

const props = defineProps<{
  condominio: Building;
  esercizio: Esercizio;
  esercizi: Esercizio[],
  condomini: Building[];
  gestioni: Gestione[];
  meta: PaginationMeta;
  // «Aggancia al 2027» (decisione 1161): null dalla pagina dell'esercizio in corso.
  aggancio?: AggancioAllInCorso | null;
}>()

// La guida della pagina, nel cassetto: «Guida» nell'intestazione, come nelle altre pagine (con «Aggancia al 2027», decisione 1161).
const mostraGuida = ref(false);

const { generatePath } = usePermission();
const page = usePage<{ flash: { message?: Flash } }>();
const flashMessage = computed(() => page.props.flash.message);

// Breadcrumbs testuali per il componente Header
const headerBreadcrumbs = computed(() => [
  { title: 'Gestionale', href: generatePath('gestionale/:condominio', { condominio: props.condominio.id }) },
  { title: 'Elenco Gestioni' }
]);

const pageGuides = [
  {
    title: 'Gerarchia Flessibile',
    description: 'Un singolo Esercizio può contenere infinite Gestioni. L\'Ordinaria funge da contenitore principale per l\'anno in corso.',
    icon: Network,
    colorVariant: 'blue' as const
  },
  {
    title: 'Tipologie di Spesa',
    description: 'Separa i fondi in modo netto. Crea gestioni separate per Lavori Straordinari o Riscaldamento.',
    icon: Split,
    colorVariant: 'emerald' as const
  },
  {
    title: 'Durata Senza Limiti',
    description: 'Le gestioni Straordinarie possono avere solo una data di inizio e rimanere aperte su più esercizi contabili.',
    icon: Infinity,
    colorVariant: 'amber' as const
  }
];
</script>

<template>
  <Head title="Elenco gestioni" />

  <GestionaleLayout>

    <div class="px-6 py-8 space-y-4"> 

      <!-- La chiave è l'esercizio: dopo «Aggancia al 2027» Inertia porta qui un altro esercizio senza rimontare la pagina, e il nome in testa (`selectedEsercizio`
           di `PageHeaderGuide`, che nasce dalla prop una volta) resterebbe quello di prima (Coda 968). -->
      <PageHeaderGuide
        :key="props.esercizio.id"
        page-title="Elenco gestioni"
        page-subtitle="Crea e amministra i contenitori di spesa (ordinaria, straordinaria, riscaldamento) per strutturare la contabilità del condominio."
        :guides="pageGuides"
        :breadcrumbs="headerBreadcrumbs"
        :video-url="null /* 'https://youtube.com/...' */"
        :condominio="props.condominio"
        :condomini="props.condomini"
        :esercizio="props.esercizio"
        :esercizi="props.esercizi"
        has-text-guide
        text-guide-title="Guida"
        @open-text-guide="mostraGuida = true"
      />
      <GestioniGuide v-model:open="mostraGuida" />
        
      <div class="w-full">
        <section class="w-full">
          <div v-if="flashMessage" class="py-3">
              <Alert :message="flashMessage.message" :type="flashMessage.type" />
          </div>

          <div class="border border-slate-200 dark:border-slate-800 rounded-2xl bg-white dark:bg-slate-950 overflow-hidden shadow-sm p-4">
             <DataTable 
                :columns="createColumns(props.condominio, esercizio, props.aggancio ?? null)" 
                :meta="props.meta" 
                :condominio="props.condominio"
                :data="props.gestioni"
              />
          </div>
        </section>
      </div>

    </div>
  </GestionaleLayout>
</template>