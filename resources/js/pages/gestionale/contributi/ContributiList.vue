<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import GestionaleLayout from '@/layouts/GestionaleLayout.vue';
import StrutturaLayout from '@/layouts/gestionale/StrutturaLayout.vue';
import PageHeaderGuide from '@/components/PageHeaderGuide.vue';
import PulsanteGuida from '@/components/PulsanteGuida.vue';
import GiaVersatoGuide from '@/components/guides/GiaVersatoGuide.vue';
import { Input } from '@/components/ui/input';
import { useCurrencyFormatter } from '@/composables/useCurrencyFormatter';
import { usePermission } from '@/composables/permissions';
import type { Building } from '@/types/buildings';
import { AlertTriangle, Wallet, Search, ArrowRight, CheckCircle2, Circle, ListFilter, Scale } from 'lucide-vue-next';

interface Voce {
  id: number;
  nome: string;
  gestione: string | null;
  gestione_tipo: string | null;
  importo_cents: number;
  coperto_cents: number;
  unita_coperte: number;
  /** Coda 438: per quale esercizio vale il già versato, a parole («Tutti gli esercizi», il nome di un esercizio); nullo senza già versato. */
  vale_per: string | null;
  /** Coda 1234: una cassa ha più o meno del già versato della voce, per un salvataggio di una versione di prima. */
  cassa_diversa?: boolean;
}

const props = defineProps<{
  condominio: Building;
  voci: Voce[];
}>();

const { euro } = useCurrencyFormatter({ fromCents: true });
const { generatePath } = usePermission();

const search = ref('');

/** Il pannello della guida: l'interruttore si accende altrove, gli importi si registrano qui. */
const mostraGuida = ref(false);

const filtrate = computed(() => {
  const q = search.value.toLowerCase().trim();
  if (!q) return props.voci;
  return props.voci.filter(v =>
    v.nome.toLowerCase().includes(q) || (v.gestione ?? '').toLowerCase().includes(q)
  );
});

const percentuale = (v: Voce) =>
  v.importo_cents > 0 ? Math.min(100, Math.round((v.coperto_cents / v.importo_cents) * 100)) : 0;

const headerBreadcrumbs = computed(() => [
  { title: 'Gestionale', href: generatePath('gestionale/:condominio', { condominio: props.condominio.id }) },
  { title: 'Struttura', href: '#' },
  { title: 'Già versato', href: '#' },
]);

const guide = [
  {
    title: 'Quando serve',
    description: 'Se il condominio arriva da un altro gestionale portandosi un accantonamento già raccolto, registralo qui: il riparto chiederà solo la differenza.',
    icon: Wallet,
    colorVariant: 'emerald' as const,
  },
  {
    title: 'Quali voci vedi qui',
    description: 'Solo le voci marcate "da esercizio precedente" al momento della creazione. Non trovi quella che cerchi? Aprila nel piano dei conti e attiva l\'opzione.',
    icon: ListFilter,
    colorVariant: 'blue' as const,
  },
  {
    title: 'Effetto sul riparto',
    description: 'Una volta registrato il già versato, il piano rate per quella voce chiede automaticamente solo il residuo — nessun ricalcolo manuale.',
    icon: Scale,
    colorVariant: 'amber' as const,
  },
];
</script>

<template>
  <Head title="Già versato" />

  <GestionaleLayout>
    <div class="px-6 py-8 space-y-6">

      <PageHeaderGuide
        page-title="Già versato per voce di spesa"
        page-subtitle="Quanto i condòmini hanno versato prima che la spesa venga ripartita"
        :guides="guide"
        :breadcrumbs="headerBreadcrumbs"
        :condominio="condominio"
      >
        <!--
          ⚠️ La stessa guida che sta sulla pagina del piano dei conti, e non è una ripetizione:
          l'interruttore si accende **là**, gli importi si registrano **qui**, e chi arriva da
          questa parte non ha visto l'altra pagina. Un solo componente, montato in tutti e due i
          punti in cui serve.
        -->
        <template #actions>
          <PulsanteGuida testo="Guida completa" @click="mostraGuida = true" />
        </template>
      </PageHeaderGuide>

      <GiaVersatoGuide v-model:open="mostraGuida" />

      <div class="w-full">
        <StrutturaLayout>

          <div class="container mx-auto p-0 mt-4 space-y-4">

            <div class="relative max-w-sm">
              <Search class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" />
              <Input v-model="search" placeholder="Cerca una voce di spesa..." class="pl-9 h-10" />
            </div>

            <div class="bg-white dark:bg-slate-900 border rounded-2xl overflow-hidden overflow-x-auto dark:border-slate-800">
              <table class="w-full text-sm min-w-[640px]">
                <thead>
                  <tr class="text-xs uppercase tracking-wide text-slate-400 border-b bg-slate-50/60 dark:bg-slate-800/40">
                    <th class="text-left px-6 py-3 font-bold">Voce di spesa</th>
                    <th class="text-right px-3 py-3 font-bold">Importo</th>
                    <th class="text-left px-6 py-3 font-bold w-56">Già versato</th>
                    <th class="px-6 py-3"></th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                  <tr v-for="v in filtrate" :key="v.id" class="hover:bg-slate-50/60 dark:hover:bg-slate-800/40">
                    <td class="px-6 py-3">
                      <div class="font-semibold text-slate-800 dark:text-slate-100 text-xs">{{ v.nome }}</div>
                      <div v-if="v.gestione" class="text-xs text-slate-400 mt-0.5">
                        {{ v.gestione }}
                      </div>
                    </td>
                    <td class="px-3 py-3 text-right text-xs tabular-nums text-slate-600 dark:text-slate-300">
                      {{ euro(v.importo_cents) }}
                    </td>
                    <td class="px-6 py-3">
                      <div v-if="v.coperto_cents > 0">
                        <div class="flex items-center gap-2 mb-1">
                          <CheckCircle2 class="w-3.5 h-3.5 text-emerald-500 shrink-0" />
                          <span class="text-xs font-bold text-emerald-700 dark:text-emerald-400 tabular-nums">
                            {{ euro(v.coperto_cents) }}
                          </span>
                          <span class="text-xs text-slate-400">
                            su {{ v.unita_coperte }} {{ v.unita_coperte === 1 ? 'unità' : 'unità' }}
                          </span>
                        </div>
                        <div v-if="v.vale_per" class="text-xs text-slate-500 dark:text-slate-400 mb-1">Vale per: {{ v.vale_per }}</div>
                        <div class="h-1.5 bg-slate-100 dark:bg-slate-800 rounded-full overflow-hidden">
                          <div class="h-full bg-emerald-500 rounded-full transition-all"
                            :style="{ width: percentuale(v) + '%' }"></div>
                        </div>
                      </div>
                      <div v-else class="flex items-center gap-2 text-xs text-slate-400">
                        <Circle class="w-3.5 h-3.5 shrink-0" />
                        Nessun versamento registrato
                      </div>
                      <div v-if="v.cassa_diversa" class="mt-1 flex items-center gap-1.5 text-xs text-amber-700 dark:text-amber-300" data-testid="cassa-non-corrisponde">
                        <AlertTriangle class="w-3.5 h-3.5 shrink-0" />
                        La cassa non corrisponde: apri la voce
                      </div>
                    </td>
                    <td class="px-6 py-3 text-right">
                      <Link
                        :href="generatePath('gestionale/:condominio/contributi/:conto', {
                          condominio: condominio.id, conto: v.id })"
                        class="inline-flex items-center gap-1.5 text-xs font-bold text-indigo-600 dark:text-indigo-400 hover:gap-2.5 transition-all">
                        Gestisci <ArrowRight class="w-3.5 h-3.5" />
                      </Link>
                    </td>
                  </tr>
                  <tr v-if="filtrate.length === 0">
                    <td colspan="4" class="px-6 py-12 text-center text-slate-400 text-sm">
                      Nessuna voce di spesa trovata
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>

          </div>

        </StrutturaLayout>
      </div>

    </div>
  </GestionaleLayout>
</template>
