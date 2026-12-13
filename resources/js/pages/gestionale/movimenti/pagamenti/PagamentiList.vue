<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import GestionaleLayout from '@/layouts/GestionaleLayout.vue';
import RifiutoEsercizioDaAprire from '@/components/gestionale/esercizi/RifiutoEsercizioDaAprire.vue';
import MovimentiLayout from '@/layouts/gestionale/MovimentiLayout.vue';
import PageHeaderGuide from '@/components/PageHeaderGuide.vue';
import PagamentiGuide from '@/components/guides/PagamentiGuide.vue';
import DataTable from '@/components/gestionale/movimenti/pagamenti/Datatable.vue'
import { createColumns } from '@/components/gestionale/movimenti/pagamenti/columns';
import { usePermission } from '@/composables/permissions';
import { useCurrencyFormatter } from '@/composables/useCurrencyFormatter';
import { CreditCard, RotateCcw, AlertTriangle, Euro } from 'lucide-vue-next';
import Alert from "@/components/Alert.vue";
import type { Building } from '@/types/buildings';
import type { Flash } from '@/types/flash';

const props = defineProps<{
    condominio: Building;
    condomini:  Building[];
    pagamenti:  { data: any[]; meta: any };
    stats:      { totale_pagato_mese: number; totale_stornati: number; totale_ritenute: number };
    filters:    { search?: string; metodo_pagamento?: string; has_ritenuta?: boolean | string; stato?: string };
    /** Le commissioni dell'esercizio aperto scritte prima senza voce (numero e importo in centesimi). */
    commissioni_senza_voce?: { esercizio_id: number; numero: number; importo: number } | null;
}>();

const { generatePath, generateRoute } = usePermission();
const { euro } = useCurrencyFormatter();
const page = usePage<{ flash: { message?: Flash } }>();
const flashMessage = computed(() => page.props.flash.message);

const headerBreadcrumbs = computed(() => [
    { title: 'Gestionale', href: generatePath('gestionale/:condominio', { condominio: props.condominio.id }) },
    { title: 'Movimenti' },
    { title: 'Registro Pagamenti Fornitori' },
]);

/** «Guida» con il suo cassetto e una guida sua, come l'elenco delle fatture. */
const mostraGuida = ref(false);

const pageGuides = [
    { title: 'Registro Uscite', description: 'Tutte le disposizioni di pagamento eseguite verso i fornitori.', icon: CreditCard, colorVariant: 'blue' as const },
    { title: 'Antifrode & Fisco', description: 'Monitoraggio IBAN, ritenute e bonifici parlanti per le detrazioni.', icon: AlertTriangle, colorVariant: 'amber' as const },
    { title: 'Storni', description: 'Gestisci gli annullamenti e recupera le fatture stornate.', icon: RotateCcw, colorVariant: 'slate' as const },
];

</script>

<template>
    <Head title="Registro pagamenti" />
    <GestionaleLayout>
        <div class="px-6 py-8 space-y-3">
            <PageHeaderGuide
                page-title="Registro pagamenti"
                page-subtitle="Consulta lo storico dei pagamenti ai fornitori, scarica le distinte e gestisci gli storni contabili."
                :guides="pageGuides"
                :breadcrumbs="(headerBreadcrumbs as any)"
                :condominio="(props.condominio as any)"
                :condomini="(props.condomini as any)"
                has-text-guide
                text-guide-title="Guida"
                @open-text-guide="mostraGuida = true"
            />
            <PagamentiGuide v-model:open="mostraGuida" />

            <div class="w-full">
                <section class="w-full space-y-4">
                    <MovimentiLayout>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">

                            <!-- Card: Pagato questo mese -->
                            <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl p-4 shadow-sm flex items-center gap-4">
                                <div class="bg-blue-50 dark:bg-blue-950/30 p-2.5 rounded-lg border border-blue-100 dark:border-blue-900/60">
                                    <Euro class="w-5 h-5 text-blue-600 dark:text-blue-400" />
                                </div>
                                <div>
                                    <p class="text-xs text-slate-500 dark:text-slate-400 font-medium uppercase tracking-wider">Pagato nel mese</p>
                                    <p class="text-2xl font-black text-slate-900 dark:text-slate-100">{{ euro(stats.totale_pagato_mese) }}</p>
                                </div>
                            </div>

                            <!-- Card: Pagamenti con Ritenuta -->
                            <button 
                                @click="router.visit(route(generateRoute('gestionale.pagamenti-fornitori.index'), { condominio: props.condominio.id, has_ritenuta: filters.has_ritenuta ? undefined : true }), { preserveState: true })"
                                class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl p-4 shadow-sm flex items-center gap-4 hover:border-cyan-300 hover:ring-2 hover:ring-cyan-100 transition-all text-left outline-none"
                                :class="filters.has_ritenuta ? 'ring-2 ring-cyan-500 border-cyan-500' : ''"
                            >
                                <div class="bg-cyan-50 p-2.5 rounded-lg border border-cyan-100">
                                    <CreditCard class="w-5 h-5 text-cyan-600" />
                                </div>
                                <div class="flex-1">
                                    <p class="text-xs text-slate-500 dark:text-slate-400 font-medium uppercase tracking-wider">Con Ritenuta d'Acconto</p>
                                    <p class="text-2xl font-black text-slate-900 dark:text-slate-100">{{ stats.totale_ritenute }}</p>
                                </div>
                            </button>

                            <!-- Card: Pagamenti Stornati -->
                            <button 
                                @click="router.visit(route(generateRoute('gestionale.pagamenti-fornitori.index'), { condominio: props.condominio.id, stato: filters.stato === 'stornato' ? undefined : 'stornato' }), { preserveState: true })"
                                class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl p-4 shadow-sm flex items-center gap-4 hover:opacity-100 hover:border-slate-400 hover:ring-2 hover:ring-slate-100 transition-all text-left outline-none"
                                :class="filters.stato === 'stornato' ? 'ring-2 ring-slate-400 border-slate-400 opacity-100' : 'opacity-80'"
                            >
                                <div class="bg-slate-100 dark:bg-slate-800 p-2.5 rounded-lg border border-slate-200 dark:border-slate-700">
                                    <RotateCcw class="w-5 h-5 text-slate-500 dark:text-slate-400" />
                                </div>
                                <div class="flex-1">
                                    <p class="text-xs text-slate-500 dark:text-slate-400 font-medium uppercase tracking-wider">Operazioni Stornate</p>
                                    <p class="text-2xl font-black text-slate-900 dark:text-slate-100">{{ stats.totale_stornati }}</p>
                                </div>
                            </button>

                        </div>

                        <div v-if="flashMessage" class="mb-3">
                            <Alert :message="flashMessage.message" :type="flashMessage.type" />
                        </div>
                        <!-- Il ritorno dopo l'apertura, da uno storno di questo elenco: la riga verde del riquadro comune (il flash `esercizio_aperto`). -->
                        <RifiutoEsercizioDaAprire class="mb-3" :condominio-id="props.condominio.id" />

                        <!-- Le commissioni scritte prima senza voce restano fuori dal consuntivo delle voci: la voce si assegna a mano, negli esercizi aperti. -->
                        <div v-if="(props.commissioni_senza_voce?.numero ?? 0) > 0" data-blocco="commissioni-senza-voce"
                             class="mb-3 flex flex-wrap items-center gap-3 rounded-xl border border-amber-300 dark:border-amber-900/60 bg-amber-50 dark:bg-amber-950/30 px-4 py-3 text-sm text-amber-900 dark:text-amber-300">
                            <AlertTriangle class="w-4 h-4 text-amber-600 dark:text-amber-400 shrink-0" />
                            <span class="flex-1 min-w-0">
                                {{ props.commissioni_senza_voce!.numero === 1 ? '1 commissione di questo esercizio è senza voce e può ancora prenderla' : `${props.commissioni_senza_voce!.numero} commissioni di questo esercizio sono senza voce e possono ancora prenderla` }}
                                ({{ euro(props.commissioni_senza_voce!.importo) }}): {{ props.commissioni_senza_voce!.numero === 1 ? 'resta fuori' : 'restano fuori' }} dal consuntivo delle voci.
                            </span>
                            <Link :href="route(generateRoute('gestionale.esercizi.commissioni-senza-voce.index'), { condominio: props.condominio.id, esercizio: props.commissioni_senza_voce!.esercizio_id })"
                                  class="font-semibold underline underline-offset-2 hover:text-amber-950">
                                Assegna la voce
                            </Link>
                        </div>

                        <div>
                            <DataTable 
                                :columns="createColumns(props.condominio.id)"
                                :data="props.pagamenti.data"
                                :meta="props.pagamenti.meta || props.pagamenti" 
                                :condominio="props.condominio"
                            />
                        </div>

                    </MovimentiLayout>
                </section>
            </div>
        </div>
    </GestionaleLayout>
</template>
