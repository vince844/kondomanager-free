<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">

import { computed } from 'vue';
import { Link, Head, useForm, usePage } from '@inertiajs/vue3';
import GestionaleLayout from '@/layouts/GestionaleLayout.vue';
import PageHeaderGuide from '@/components/PageHeaderGuide.vue';
import Alert from '@/components/Alert.vue';
import { usePermission } from "@/composables/permissions";
import CondominioDropdown from '@/components/CondominioDropdown.vue';
import { Button } from '@/components/ui/button';
import { Plus, LoaderCircle, FolderTree, Layers, CalendarRange } from 'lucide-vue-next';
import { Label } from '@/components/ui/label';
import { Input } from '@/components/ui/input';
import InputError from '@/components/InputError.vue';
import { Textarea } from '@/components/ui/textarea';
import { Card, CardHeader, CardTitle, CardDescription, CardContent } from '@/components/ui/card';
import { useDateConverter } from '@/composables/useDateConverter';
import vSelect from "vue-select";
import VueDatePicker from '@vuepic/vue-datepicker';
import '@vuepic/vue-datepicker/dist/main.css';
import type { Building } from '@/types/buildings';
import type { Flash } from '@/types/flash';
import type { BreadcrumbItem } from '@/types';
import type { DropdownType } from '@/types/dropdown';
import type { Esercizio } from '@/types/gestionale/esercizi';
import SuggerimentoDellaI from '@/components/assemblee/convocazione/SuggerimentoDellaI.vue';

const props = defineProps<{
  condominio: Building;
  condomini: Building[];
  esercizio: Esercizio;
}>()

const { generatePath, generateRoute } = usePermission();
const { toBackend } = useDateConverter();

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
  { title: 'Gestionale', href: generatePath('gestionale/:condominio', { condominio: props.condominio.id }) },
  { title: props.condominio.nome, component: "condominio-dropdown" } as any,
  { title: 'Gestioni', href: generatePath('gestionale/:condominio/esercizi/:esercizio/gestioni', { condominio: props.condominio.id, esercizio: props.esercizio.id }) },
  { title: 'Nuova gestione', href: '#' },
]);

const pageGuides = computed(() => [
  {
    title: 'Cos\'è una gestione',
    description: `Le gestioni sono sottogruppi dell'esercizio "${props.esercizio.nome}". Ogni esercizio può avere più gestioni — ad esempio "Ordinaria" e "Straordinaria Facciata" — ognuna con il proprio piano dei costi e piano rate.`,
    icon: FolderTree,
    colorVariant: 'blue' as const
  },
  {
    title: 'Tipologia',
    description: 'La gestione Ordinaria copre le spese ricorrenti annuali (pulizie, luce scale, amministrazione). La Straordinaria è usata per interventi una tantum come ristrutturazioni o lavori straordinari.',
    icon: Layers,
    colorVariant: 'amber' as const
  },
  {
    title: 'Date di competenza',
    description: 'Le date definiscono il periodo contabile della gestione. Di norma coincidono con quelle dell\'esercizio. Per una straordinaria la fine è facoltativa: se non sai quando finiscono i lavori lasciala vuota, e la scrivi con «Chiudi i lavori» quando sono finiti.',
    icon: CalendarRange,
    colorVariant: 'emerald' as const
  },
]);

const tipologie = [
  { label: 'Ordinaria',     id: 'ordinaria' },
  { label: 'Straordinaria', id: 'straordinaria' },
];

const page = usePage<{ flash: { message?: Flash } }>();
const avviso = computed(() => page.props.flash?.message);

const form = useForm({
  nome: '',
  descrizione: '',
  note: '',
  data_inizio: '',
  data_fine: '',
  tipo: 'ordinaria',
});

const submit = () => {
    form.data_inizio = toBackend(form.data_inizio);
    form.data_fine   = toBackend(form.data_fine);

    form.post(route(...generateRoute('gestionale.esercizi.gestioni.store', { condominio: props.condominio.id, esercizio: props.esercizio.id })), {
        // Con un errore in un campo la pagina resta ferma; con un rifiuto torna in cima, dove c'è l'avviso, e quello che si è scritto non si perde.
        preserveScroll: 'errors',
        onSuccess: () => { if (avviso.value?.type !== 'error') form.reset(); }
    });
};
</script>

<template>
    <Head title="Crea nuova gestione" />

    <GestionaleLayout>
        <template #breadcrumb-condominio>
            <CondominioDropdown :condominio="props.condominio" :condomini="props.condomini" />
        </template>

        <div class="px-6 py-8 space-y-6">

            <PageHeaderGuide
                :page-title="`Nuova gestione — ${props.esercizio.nome}`"
                page-subtitle="Aggiungi una gestione contabile all'esercizio corrente. Ogni gestione ha un proprio piano di spesa e piano rate."
                :guides="pageGuides"
                :breadcrumbs="(breadcrumbs as any)"
                :back-url="generatePath('gestionale/:condominio/esercizi/:esercizio/gestioni', { condominio: props.condominio.id, esercizio: props.esercizio.id })"
                back-text="Torna all'elenco"
            />

            <!-- Il rifiuto del server (per esempio le date che lascerebbero fuori una spesa): senza, «Salva» non direbbe niente. -->
            <div v-if="avviso" data-test="avviso">
                <Alert :message="avviso.message" :type="avviso.type" />
            </div>

            <form @submit.prevent="submit" class="space-y-6">

                <Card class="border-dashed shadow-sm bg-slate-50/50 dark:bg-slate-900/20">
                    <CardHeader class="pb-3 border-b border-dashed mb-4">
                        <CardTitle class="text-base font-semibold">Dati principali</CardTitle>
                        <CardDescription>Nome, tipologia e periodo di competenza della gestione.</CardDescription>
                    </CardHeader>
                    <CardContent class="space-y-6">

                        <div class="grid grid-cols-1 gap-x-6 gap-y-4 sm:grid-cols-6">
                            <div class="sm:col-span-3">
                                <Label for="nome">Nome gestione</Label>
                                <Input
                                    id="nome"
                                    class="mt-1 block w-full bg-white dark:bg-slate-950"
                                    v-model="form.nome"
                                    @focus="form.clearErrors('nome')"
                                    placeholder="Es. Gestione ordinaria 2026"
                                />
                                <InputError :message="form.errors.nome" />
                            </div>

                            <div class="sm:col-span-3">
                                <Label for="tipo">Tipologia</Label>
                                <v-select
                                    :options="tipologie"
                                    label="label"
                                    class="mt-1 block w-full bg-white dark:bg-slate-950"
                                    v-model="form.tipo"
                                    placeholder="Seleziona tipologia"
                                    @update:modelValue="form.clearErrors('tipo')"
                                    :reduce="(d: DropdownType) => d.id"
                                    :clearable="false"
                                />
                                <InputError :message="form.errors.tipo" />
                            </div>
                        </div>

                        <div class="grid grid-cols-1 gap-x-6 gap-y-4 sm:grid-cols-6">
                            <div class="sm:col-span-6">
                                <Label for="descrizione">Descrizione</Label>
                                <Input
                                    id="descrizione"
                                    class="mt-1 block w-full bg-white dark:bg-slate-950"
                                    v-model="form.descrizione"
                                    @focus="form.clearErrors('descrizione')"
                                    placeholder="Descrizione opzionale"
                                />
                                <InputError :message="form.errors.descrizione" />
                            </div>
                        </div>

                        <div class="grid grid-cols-1 gap-x-6 gap-y-4 sm:grid-cols-6">
                            <div class="sm:col-span-3">
                                <Label for="data_inizio">Data inizio</Label>
                                <VueDatePicker
                                    v-model="form.data_inizio"
                                    class="w-full mt-1"
                                    format="dd/MM/yyyy"
                                    locale="it"
                                    :enable-time-picker="false"
                                    auto-apply
                                    @update:modelValue="form.clearErrors('data_inizio')"
                                    placeholder="Seleziona data"
                                />
                                <InputError :message="form.errors.data_inizio" />
                            </div>

                            <div class="sm:col-span-3">
                                <!-- Coda 1037 (decisione 1348): la fine di una straordinaria si può lasciare vuota, i lavori restano in corso. -->
                                <div class="flex items-center gap-1.5">
                                    <Label for="data_fine">Data fine <span v-if="form.tipo === 'straordinaria'" class="font-normal text-muted-foreground">(facoltativa)</span></Label>
                                    <SuggerimentoDellaI v-if="form.tipo === 'straordinaria'" testo="Lasciala vuota se non sai quando finiscono i lavori: restano in corso finché non premi «Chiudi i lavori», e il conguaglio si fa allora." testid="fine-facoltativa" />
                                </div>
                                <VueDatePicker
                                    v-model="form.data_fine"
                                    class="w-full mt-1"
                                    format="dd/MM/yyyy"
                                    locale="it"
                                    :enable-time-picker="false"
                                    auto-apply
                                    @update:modelValue="form.clearErrors('data_fine')"
                                    :placeholder="form.tipo === 'straordinaria' ? 'Lavori in corso' : 'Seleziona data'"
                                />
                                <InputError :message="form.errors.data_fine" />
                            </div>
                        </div>

                    </CardContent>
                </Card>

                <Card class="border-dashed shadow-sm bg-slate-50/50 dark:bg-slate-900/20">
                    <CardHeader class="pb-3 border-b border-dashed mb-4">
                        <CardTitle class="text-base font-semibold">Note interne</CardTitle>
                        <CardDescription>Annotazioni visibili solo agli amministratori.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <div class="grid grid-cols-1 gap-x-6 gap-y-4 sm:grid-cols-6">
                            <div class="sm:col-span-6">
                                <Label for="note">Note</Label>
                                <Textarea
                                    id="note"
                                    placeholder="Inserisci una nota qui..."
                                    v-model="form.note"
                                    @focus="form.clearErrors('note')"
                                    class="mt-1 bg-white dark:bg-slate-950 resize-none"
                                    rows="3"
                                />
                                <InputError :message="form.errors.note" />
                            </div>
                        </div>
                    </CardContent>
                </Card>

                <div class="flex items-center justify-end gap-3">
                    <Link
                        :href="generatePath('gestionale/:condominio/esercizi/:esercizio/gestioni', { condominio: props.condominio.id, esercizio: props.esercizio.id })"
                        class="inline-flex h-9 items-center justify-center gap-2 rounded-md bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 px-6 text-[10px] font-bold uppercase tracking-widest text-slate-700 dark:text-slate-300 shadow-sm hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors"
                    >
                        Annulla
                    </Link>

                    <Button
                        type="submit"
                        :disabled="form.processing"
                        class="h-9 px-8 text-[10px] font-bold uppercase tracking-widest shadow-md gap-2"
                    >
                        <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" />
                        <Plus v-else class="h-3.5 w-3.5" />
                        Salva gestione
                    </Button>
                </div>

            </form>
        </div>
    </GestionaleLayout>
</template>

<style src="vue-select/dist/vue-select.css"></style>