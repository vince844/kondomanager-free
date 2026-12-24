<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">

import { computed } from "vue";
import { Head, Link, usePage } from '@inertiajs/vue3';
import GestionaleLayout from '@/layouts/GestionaleLayout.vue';
import ImmobileLayout from '@/layouts/gestionale/ImmobileLayout.vue';
import Alert from "@/components/Alert.vue";
import PageHeaderGuide from '@/components/PageHeaderGuide.vue';
import { usePermission } from "@/composables/permissions";
import { Permission } from "@/enums/Permission";
import { misuraLeggibile } from '@/lib/gestionale/misure';
import { conteggioStorico } from '@/lib/gestionale/passaggi/conteggioStorico';
import { List, Pencil, Building2, Map, FileText, Ruler, History, UsersRound } from 'lucide-vue-next';
import { Card, CardHeader, CardTitle, CardDescription, CardContent } from '@/components/ui/card';
import TitolaritaSheet from '@/components/gestionale/immobili/TitolaritaSheet.vue';
import BadgeRuolo from '@/components/gestionale/immobili/BadgeRuolo.vue';
import { ref } from 'vue';
import type { BreadcrumbItem } from '@/types';
import type { Flash } from '@/types/flash';
import type { Immobile } from '@/types/gestionale/immobili';
import type { Building } from '@/types/buildings';
import type { StoricoTitolaritaDati } from '@/types/gestionale/passaggi';

const props = defineProps<{
  condominio: Building;
  immobile: Immobile;
  storico: StoricoTitolaritaDati;
}>()

// «Titolare dal 1 maggio 2026» (§6.5 di pertinenze_vendita_locazione.md): i titolari di un diritto
// reale in corso oggi, con il link che apre «Chi ha avuto questa unità».
const storicoAperto = ref(false);
const titolariOggi = computed(() => props.storico.righe.filter(r => r.in_corso && r.diritto !== 'Locazione'));
const occupantiOggi = computed(() => props.storico.righe.filter(r => r.in_corso && r.diritto === 'Locazione'));


/** La superficie come la scrivono l'elenco e la scheda di modifica: vedi `lib/gestionale/misure.ts`. */
const superficieLeggibile = computed(() => misuraLeggibile(props.immobile.superficie));
const { generatePath, hasPermission } = usePermission();
// L'unità e i suoi documenti si modificano con «Modifica condomini» (ImmobileController, ImmobileDocumentoController): senza, i pulsanti non ci sono.
const puoModificare = hasPermission([Permission.EDIT_CONDOMINI]);

const page = usePage<{ flash: { message?: Flash } }>();
const flashMessage = computed(() => page.props.flash.message);

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
  { title: 'Gestionale', href: generatePath('gestionale/:condominio', { condominio: props.condominio.id }) },
  { title: props.condominio.nome, href: '#' },
  { title: 'Immobili', href: generatePath('gestionale/:condominio/immobili', { condominio: props.condominio.id }) },
  { title: props.immobile.nome, href: '#' },
]);

const pageGuides = computed(() => [
  {
    title: 'Scheda Tecnica',
    description: "Visualizza i dettagli strutturali dell'unità: piano, scala e superficie calpestabile.",
    icon: Building2,
    colorVariant: 'blue' as const
  },
  {
    title: 'Identificazione Catastale',
    description: "I dati necessari per la comunicazione all'anagrafe tributaria e la gestione fiscale.",
    icon: Map,
    colorVariant: 'amber' as const
  },
  {
    title: 'Note Operative',
    description: "Informazioni aggiuntive utili per la gestione quotidiana dell'unità immobiliare.",
    icon: FileText,
    colorVariant: 'emerald' as const
  }
]);
</script>

<template>
  <Head title="Dettagli immobile" />

  <GestionaleLayout>
    <div class="px-6 py-8 space-y-4">
      
      <PageHeaderGuide
        :storia="{ tipo: 'immobile', id: props.immobile.id }"
        page-title="Dettaglio unità immobiliare"
        :page-subtitle="`Scheda informativa dell'immobile: ${immobile.nome}`"
        :guides="pageGuides"
        :breadcrumbs="breadcrumbs"
      >
        <template #actions>
          <div class="flex items-center gap-2">
            <Link
              :href="generatePath('gestionale/:condominio/immobili', { condominio: props.condominio.id })"
              class="inline-flex h-8 items-center justify-center gap-2 rounded-md bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 px-4 text-[10px] font-bold uppercase tracking-widest text-slate-700 dark:text-slate-300 shadow-sm hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors"
            >
              <List class="w-3.5 h-3.5" />
              <span>Elenco</span>
            </Link>

            <Link
              v-if="puoModificare"
              :href="generatePath('gestionale/:condominio/immobili/:immobile/edit', { condominio: props.condominio.id, immobile: props.immobile.id })"
              class="inline-flex h-8 items-center justify-center gap-2 rounded-md shadow px-4 bg-primary text-[10px] font-bold uppercase tracking-widest text-primary-foreground hover:bg-primary/90 transition-colors"
            >
              <Pencil class="w-3.5 h-3.5" />
              <span>Modifica</span>
            </Link>
          </div>
        </template>
      </PageHeaderGuide>

      <ImmobileLayout>
        <div v-if="flashMessage" class="py-3">
          <Alert :message="flashMessage.message" :type="flashMessage.type" />
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
          
          <Card class="border-dashed shadow-sm bg-slate-50/50 dark:bg-slate-900/20">
            <CardHeader class="pb-3 border-b border-dashed mb-4">
              <CardTitle class="text-base font-semibold">Informazioni generali</CardTitle>
              <CardDescription>Caratteristiche fisiche dell'unità.</CardDescription>
            </CardHeader>
            <CardContent class="grid grid-cols-2 gap-y-4">
              <div class="space-y-1">
                <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Tipologia</p>
                <p class="text-sm font-semibold text-indigo-600 dark:text-indigo-400">{{ immobile.tipologia?.nome ?? '—' }}</p>
              </div>
              <div class="space-y-1">
                <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Interno / Piano</p>
                <p class="text-sm font-medium">{{ [immobile.interno, immobile.piano].filter((v) => v != null).join(' / ') || '—' }}</p>
              </div>
              <div class="space-y-1">
                <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Palazzina / Scala</p>
                <p class="text-sm font-medium">{{ immobile.palazzina?.name ?? '-' }} / {{ immobile.scala?.name ?? '-' }}</p>
              </div>
              <div class="space-y-1">
                <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400 flex items-center gap-1">
                  <Ruler class="w-3 h-3" /> Superficie
                </p>
                <!--
                  ⚠️ **Anche qui `misuraLeggibile()`, o le due schermate si contraddicono.** Questa
                  riga interpolava il valore grezzo e scriveva «90.50 m²», mentre l'elenco unità e
                  la scheda di modifica — corretti nella beta.62 — scrivono «90.5». Prima della
                  beta erano d'accordo tutte e tre sul valore grezzo: la divergenza l'avrebbe
                  introdotta la correzione, ed è il difetto che «riallineare due pagine» produce
                  quando se ne riallinea una sola. Trovato dalla revisione avversariale.
                -->
                <p class="text-sm font-medium">{{ superficieLeggibile ? superficieLeggibile + ' m²' : '-' }}</p>
              </div>
              <div class="sm:col-span-2 pt-2 space-y-1">
                <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400 flex items-center gap-1">
                  <UsersRound class="w-3 h-3" /> {{ titolariOggi.length === 1 ? 'Titolare' : 'Titolari' }}
                </p>
                <template v-if="titolariOggi.length">
                  <p v-for="t in titolariOggi" :key="t.id" class="text-sm font-medium flex flex-wrap items-center gap-x-2 gap-y-1">
                    <span>{{ t.anagrafica.nome }}</span>
                    <BadgeRuolo :ruolo="t.tipologia" taglia="sm" />
                    <span class="text-slate-500 dark:text-slate-400 font-normal">{{ t.periodo.replace(' · in corso', '') }}</span>
                  </p>
                </template>
                <p v-else class="text-sm italic text-slate-500">Nessun titolare in corso.</p>
                <p v-if="occupantiOggi.length" class="text-xs text-slate-500 dark:text-slate-400">
                  locato a {{ occupantiOggi.map(o => o.anagrafica.nome).join(', ') }}
                </p>
                <button
                  v-if="storico.righe.length || storico.annullati"
                  type="button"
                  @click="storicoAperto = true"
                  class="inline-flex items-center gap-1 text-[11px] font-medium text-slate-500 hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors mt-0.5"
                >
                  <History class="w-3 h-3" /> Chi ha avuto questa unità{{ conteggioStorico(storico) }}
                </button>
              </div>
              <div class="sm:col-span-2 pt-2">
                <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Descrizione</p>
                <p class="text-xs text-slate-600 dark:text-slate-400 mt-1 leading-relaxed">
                  {{ immobile.descrizione || 'Nessuna descrizione presente.' }}
                </p>
              </div>
            </CardContent>
          </Card>

          <Card class="border-dashed shadow-sm bg-slate-50/50 dark:bg-slate-900/20">
            <CardHeader class="pb-3 border-b border-dashed mb-4">
              <CardTitle class="text-base font-semibold">Identificativi catastali</CardTitle>
              <CardDescription>Dati per visura e anagrafe tributaria.</CardDescription>
            </CardHeader>
            <CardContent class="grid grid-cols-2 gap-y-4">
              <div class="sm:col-span-2 space-y-1">
                <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Comune (Codice)</p>
                <p class="text-sm font-medium">{{ immobile.comune_catasto ?? '-' }} <span class="text-slate-400" v-if="immobile.codice_catasto">({{ immobile.codice_catasto }})</span></p>
              </div>
              <div class="space-y-1">
                <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Sezione / Foglio</p>
                <p class="text-sm">{{ immobile.sezione_catasto ?? '-' }} / {{ immobile.foglio_catasto ?? '-' }}</p>
              </div>
              <div class="space-y-1">
                <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Particella / Sub</p>
                <p class="text-sm">{{ immobile.particella_catasto ?? '-' }} / {{ immobile.subalterno_catasto ?? '-' }}</p>
              </div>
              <div class="sm:col-span-2 pt-2">
                 <div class="bg-amber-50 dark:bg-amber-900/10 border border-amber-100 dark:border-amber-800/50 rounded-lg p-3 flex gap-3">
                    <p class="text-[11px] text-amber-700 dark:text-amber-400 leading-tight">
                      Assicurati che questi dati siano corretti per la generazione automatica dei modelli fiscali.
                    </p>
                 </div>
              </div>
            </CardContent>
          </Card>

          <Card class="lg:col-span-2 border-dashed shadow-sm bg-slate-50/50 dark:bg-slate-900/20">
            <CardHeader class="pb-2">
              <CardTitle class="text-base font-semibold">Note di gestione</CardTitle>
            </CardHeader>
            <CardContent>
              <p class="text-sm text-slate-700 dark:text-slate-300 leading-relaxed italic">
                "{{ immobile.note || 'Nessuna nota registrata per questa unità.' }}"
              </p>
            </CardContent>
          </Card>

        </div>
      </ImmobileLayout>
    </div>
  </GestionaleLayout>

  <TitolaritaSheet v-model:open="storicoAperto" :storico="storico" :unita="`${immobile.nome}${immobile.interno ? ` (Int. ${immobile.interno})` : ''}`"
    :url-anagrafiche="generatePath('gestionale/:condominio/immobili/:immobile/anagrafiche', { condominio: props.condominio.id, immobile: props.immobile.id })" />
</template>