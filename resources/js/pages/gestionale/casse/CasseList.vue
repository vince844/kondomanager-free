<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">

import { computed } from "vue";
import { Head, usePage } from '@inertiajs/vue3';
import GestionaleLayout from '@/layouts/GestionaleLayout.vue';
import StrutturaLayout from '@/layouts/gestionale/StrutturaLayout.vue';
import DataTable from '@/components/gestionale/casse/DataTable.vue';
import { getColumns } from '@/components/gestionale/casse/columns';
import Alert from "@/components/Alert.vue";
import { usePermission } from "@/composables/permissions";
import PageHeaderGuide from '@/components/PageHeaderGuide.vue';
import { Landmark, Wallet, ShieldCheck } from 'lucide-vue-next';
import type { Flash } from '@/types/flash';
import type { Cassa } from '@/types/gestionale/casse';
import type { Building } from '@/types/buildings';
import type { PaginationMeta } from '@/types/pagination';

const props = defineProps<{
  condominio: Building;
  condomini: Building[];
  casse: Cassa[];
  meta: PaginationMeta;
}>()

const { generatePath } = usePermission();

const columns = computed(() => getColumns(props.condominio));

const page = usePage<{ flash: { message?: Flash } }>();
const flashMessage = computed(() => page.props.flash.message);

// Breadcrumbs testuali per il nuovo componente Header
const headerBreadcrumbs = computed(() => [
  { title: 'Gestionale', href: generatePath('gestionale/:condominio', { condominio: props.condominio.id }) },
  { title: 'Struttura', href: '#' },
  { title: 'Risorse e Fondi' }
]);

// Configurazione della guida per Risorse e Fondi
const pageGuides = [
  {
    title: 'Conti Correnti',
    description: 'Scrivi con cura l\'IBAN e i dati della banca: l\'IBAN si può mettere nelle lettere, per il bonifico, e compare nella distinta dei pagamenti.',
    icon: Landmark,
    colorVariant: 'blue' as const
  },
  {
    title: 'Fondi e Riserve',
    description: 'Oltre al conto principale, puoi gestire casse contanti o fondi accantonati (es. Fondo TFR Portiere o Fondo Morosità).',
    icon: Wallet,
    colorVariant: 'emerald' as const
  },
  {
    title: 'Saldi Iniziali',
    description: 'Assicurati di inserire il saldo di partenza corretto per ogni risorsa per garantire la quadratura perfetta tra software e banca.',
    icon: ShieldCheck,
    colorVariant: 'amber' as const
  }
];
</script>

<template>
  <Head title="Elenco risorse e fondi" />

  <GestionaleLayout>

    <div class="px-6 py-8 space-y-4">
      
      <PageHeaderGuide
        :storia="{ tipo: 'casse', id: props.condominio.id }"
        page-title="Risorse e fondi"
        page-subtitle="Configura i conti bancari, le casse e i fondi del condominio. Una corretta impostazione è la base per una tesoreria sana."
        :guides="pageGuides"
        :breadcrumbs="headerBreadcrumbs"
        :video-url="null /* 'https://youtube.com/...' */"
        :condominio="props.condominio"
        :condomini="props.condomini"
      >
      </PageHeaderGuide>

      <div class="w-full">
        <StrutturaLayout>

          <div class="container mx-auto p-0 mt-4 space-y-4">
            
            <div v-if="flashMessage">
                <Alert :message="flashMessage.message" :type="flashMessage.type" />
            </div>

            <div>
              <DataTable 
                :columns="columns" 
                :data="props.casse" 
                :meta="props.meta" 
                :condominio="props.condominio"
              /> 
            </div>

          </div>

        </StrutturaLayout>
      </div>

    </div>

  </GestionaleLayout>
</template>