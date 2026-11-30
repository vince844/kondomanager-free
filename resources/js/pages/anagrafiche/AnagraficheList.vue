<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, onMounted, watch } from "vue";
import { usePage, Head, router } from "@inertiajs/vue3";
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeaderGuide from '@/components/PageHeaderGuide.vue';
import DataTable from '@/components/anagrafiche/DataTable.vue';
import { columns } from '@/components/anagrafiche/columns';
import Alert from "@/components/Alert.vue";
import { trans } from 'laravel-vue-i18n';
import { Users, Link as LinkIcon, ShieldCheck } from 'lucide-vue-next';
import type { Flash } from '@/types/flash';
import type { Anagrafica } from '@/types/anagrafiche';
import type { BreadcrumbItem } from '@/types';
import { usePermission } from "@/composables/permissions";
import { useTabellaServer } from '@/composables/useTabellaServer';

/** Chi non ha più un'unità nel suo condominio (`AnagraficaController::senzaUnita`): quante persone, e dove. Nullo se nessuna. */
interface SenzaUnita { totale: number; condomini: { id: number; nome: string; persone: number }[] }

const props = defineProps<{ 
  anagrafiche: Anagrafica[],
  meta: {
    current_page: number,
    per_page: number,
    last_page: number,
    total: number
  },
  senza_unita?: SenzaUnita | null
}>()

const page = usePage<{ flash: { message?: Flash } }>();
const flashMessage = computed(() => page.props.flash.message);

// Usiamo il tipo corretto come nel modello fornitori
const breadcrumbs: BreadcrumbItem[] = [];

// Guide reattive per le traduzioni
const pageGuides = computed(() => [
  {
    title: trans('anagrafiche.guides.centralized_book_title'),
    description: trans('anagrafiche.guides.centralized_book_desc'),
    icon: Users,
    colorVariant: 'blue' as const
  },
  {
    title: trans('anagrafiche.guides.building_link_title'),
    description: trans('anagrafiche.guides.building_link_desc'),
    icon: LinkIcon,
    colorVariant: 'emerald' as const
  },
  {
    title: trans('anagrafiche.guides.fiscal_data_title'),
    description: trans('anagrafiche.guides.fiscal_data_desc'),
    icon: ShieldCheck,
    colorVariant: 'amber' as const
  }
]);

// L'avviso sopra l'elenco: «Guardale» mostra solo quelle persone, «Mostra tutte» torna all'elenco. Una visita parziale che tiene gli altri filtri.
const { generateRoute } = usePermission();
const { filtriAttivi, righePerPagina } = useTabellaServer(() => route(generateRoute('anagrafiche.index')));
const filtroSenzaUnita = computed(() => ['1', 1, true, 'true'].includes((page.props as { filters?: Record<string, unknown> }).filters?.senza_unita as never));
const fraseSenzaUnita = computed(() => {
  const a = props.senza_unita;
  if (!a) return null;
  const una = a.totale === 1;
  // Tre condomìni per nome; gli altri si contano, perché con uno studio grande l'elenco diventava un muro di testo.
  const altri = a.condomini.length - 3;
  const coda = altri <= 0 ? '' : altri === 1 ? ' e un altro condominio' : ` e altri ${altri} condomìni`;
  return {
    titolo: una ? '1 persona non ha più un\'unità nel suo condominio' : `${a.totale} persone non hanno più un'unità nel loro condominio`,
    dove: `${a.condomini.slice(0, 3).map(c => `${c.nome} (${c.persone})`).join(' · ')}${coda}. ${una ? 'Riceve' : 'Ricevono'} ancora ciò che va «a tutti».`,
  };
});
function guardaSenzaUnita(attivo: boolean) {
  const altri = { ...filtriAttivi() };
  delete altri.senza_unita;
  const perPagina = righePerPagina();
  router.get(route(generateRoute('anagrafiche.index')), { ...altri, ...(perPagina ? { per_page: perPagina } : {}), ...(attivo ? { senza_unita: 1 } : {}), page: 1 }, {
    only: ['anagrafiche', 'meta', 'filters', 'senza_unita'], preserveState: true, preserveScroll: true, replace: true,
  });
}

const scrollToTop = () => window.scrollTo({ top: 0, behavior: 'smooth' });

onMounted(() => {
  if (flashMessage.value) scrollToTop();
});

watch(flashMessage, (newValue) => {
  if (newValue) scrollToTop();
});
</script>

<template>
  <Head :title="trans('anagrafiche.header.list_residents_head')" />

  <AppLayout :breadcrumbs="breadcrumbs">
    <div class="px-6 py-8 space-y-6">
      
      <PageHeaderGuide
        :page-title="trans('anagrafiche.header.list_residents_title')"
        :page-subtitle="trans('anagrafiche.header.list_residents_description')"
        :guides="pageGuides"
        :breadcrumbs="breadcrumbs"
        :video-url="null"
      />
    
      <div class="w-full">
        <section class="w-full">
          <div v-if="flashMessage" class="py-3"> 
            <Alert :message="flashMessage.message" :type="flashMessage.type" />
          </div>

          <div class="border border-slate-200 dark:border-slate-800 rounded-2xl bg-white dark:bg-slate-950 overflow-hidden shadow-sm p-4 mt-2">
            <div v-if="fraseSenzaUnita" data-testid="avviso-senza-unita"
              class="mb-4 flex flex-col gap-3 rounded-xl border border-amber-200 bg-amber-50 p-3 sm:flex-row sm:items-center dark:border-amber-900/60 dark:bg-amber-950/30">
              <span class="hidden sm:inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-md bg-amber-100 text-sm font-bold text-amber-700 dark:bg-amber-900/50 dark:text-amber-300" aria-hidden="true">!</span>
              <div class="min-w-0 flex-1">
                <p class="text-sm font-semibold text-amber-900 dark:text-amber-200">{{ fraseSenzaUnita.titolo }}</p>
                <p class="text-xs text-amber-800 dark:text-amber-300/90">{{ fraseSenzaUnita.dove }}</p>
              </div>
              <button type="button" @click="guardaSenzaUnita(!filtroSenzaUnita)"
                class="shrink-0 rounded-md bg-slate-900 px-3 py-2 text-xs font-medium text-white hover:bg-slate-800 dark:bg-slate-700 dark:hover:bg-slate-600">
                {{ filtroSenzaUnita ? 'Mostra tutte' : 'Guardale' }}
              </button>
            </div>
            <DataTable :columns="columns" :data="anagrafiche" :meta="meta" />
          </div>
        </section>
      </div>

    </div>
  </AppLayout> 
</template>