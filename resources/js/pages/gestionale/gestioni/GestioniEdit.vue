<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Link, Head, useForm, usePage } from '@inertiajs/vue3';
import GestionaleLayout from '@/layouts/GestionaleLayout.vue';
import PageHeaderGuide from '@/components/PageHeaderGuide.vue';
import Alert from '@/components/Alert.vue';
import { usePermission } from "@/composables/permissions";
import CondominioDropdown from '@/components/CondominioDropdown.vue';
import { Button } from '@/components/ui/button';
import { Save, LoaderCircle, FolderTree, Layers, CalendarRange, Flag, Undo2 } from 'lucide-vue-next';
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
import type { Gestione } from '@/types/gestionale/gestioni';
import EsitiDellaScheda from '@/components/assemblee/seguito/EsitiDellaScheda.vue';
import FinestraChiudiILavori from '@/components/gestionale/gestioni/FinestraChiudiILavori.vue';
import FinestraRiapriILavori from '@/components/gestionale/gestioni/FinestraRiapriILavori.vue';
import { giornoItaliano } from '@/lib/giorno';
import type { StatoDeiLavori } from '@/lib/gestionale/gestioni/lavori';
import SuggerimentoDellaI from '@/components/assemblee/convocazione/SuggerimentoDellaI.vue';

const props = defineProps<{
  condominio: Building;
  condomini: Building[];
  esercizio: Esercizio;
  gestione: Gestione;
  /** La fine di un'opera che un rendiconto approvato ha già conguagliato (ferma) o detto in corso (solo dopo quell'anno). */
  fine_dell_opera?: { ferma: boolean; frase: string } | null;
  /** I lavori di una straordinaria (Coda 1037): la fine si scrive con «Chiudi i lavori» e si toglie con «Riapri i lavori», non con il campo. */
  lavori?: StatoDeiLavori | null;
}>()

const { generatePath, generateRoute } = usePermission();
const { toBackend } = useDateConverter();

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
  { title: 'Gestionale', href: generatePath('gestionale/:condominio', { condominio: props.condominio.id }) },
  { title: props.condominio.nome, component: "condominio-dropdown" } as any,
  { title: 'Gestioni', href: generatePath('gestionale/:condominio/esercizi/:esercizio/gestioni', { condominio: props.condominio.id, esercizio: props.esercizio.id }) },
  { title: props.gestione.nome, href: '#' },
  { title: 'Modifica', href: '#' },
]);

const pageGuides = computed(() => [
  {
    title: 'Modifica gestione',
    description: `Stai modificando la gestione "${props.gestione.nome}" dell'esercizio "${props.esercizio.nome}". Attenzione: modificare le date di competenza potrebbe influire sui controlli dei movimenti associati.`,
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
    description: 'Le date definiscono il periodo contabile della gestione. Di norma coincidono con quelle dell\'esercizio. Per una straordinaria la fine è il giorno in cui finiscono i lavori: si scrive con «Chiudi i lavori», che dice prima le cifre del conguaglio, e si toglie con «Riapri i lavori».',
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
  nome: props.gestione.nome,
  descrizione: props.gestione.descrizione ?? '',
  note: props.gestione.note,
  data_inizio: props.gestione.data_inizio,
  data_fine: props.gestione.data_fine,
  tipo: props.gestione.tipo,
});

// Una straordinaria che resta tale non ha il campo della fine (decisione 1348 (2)): lo stato dei lavori e il gesto. Cambiando la tipologia il campo torna.
const restaStraordinaria = computed(() => !!props.lavori && form.tipo === 'straordinaria');
const finestra = ref<'chiudi' | 'riapri' | null>(null);
// Dopo «Chiudi» o «Riapri» la pagina torna con la fine nuova: il modulo la prende, così un cambio di tipologia parte da lì.
watch(() => props.gestione.data_fine, (fine) => { form.data_fine = fine; form.defaults('data_fine', fine); });

const submit = () => {
    form.data_inizio = toBackend(form.data_inizio);
    form.data_fine   = toBackend(form.data_fine);

    form.put(route(...generateRoute('gestionale.esercizi.gestioni.update', { condominio: props.condominio.id, esercizio: props.esercizio.id, gestione: props.gestione.id })), {
        // Con un errore in un campo la pagina resta ferma; con un rifiuto torna in cima, dove c'è l'avviso.
        preserveScroll: 'errors',
        // In fase di modifica è preferibile non resettare il form onSuccess, 
        // così l'utente vede i dati aggiornati ricaricarsi o rimanere a schermo.
    });
};
</script>

<template>
    <Head title="Modifica gestione" />

    <GestionaleLayout>
        <template #breadcrumb-condominio>
            <CondominioDropdown :condominio="props.condominio" :condomini="props.condomini" />
        </template>

        <div class="px-6 py-8 space-y-6">

            <PageHeaderGuide
                :storia="{ tipo: 'gestione', id: props.gestione.id }"
                :page-title="`Modifica gestione — ${props.gestione.nome}`"
                page-subtitle="Aggiorna i dettagli della gestione contabile esistente. Modifica il periodo o la tipologia per adattarla all'esercizio in corso."
                :guides="pageGuides"
                :breadcrumbs="(breadcrumbs as any)"
                :back-url="generatePath('gestionale/:condominio/esercizi/:esercizio/gestioni', { condominio: props.condominio.id, esercizio: props.esercizio.id })"
                back-text="Torna all'elenco"
            />

            <!-- Il rifiuto del server (per esempio le date che lascerebbero fuori una spesa): senza, «Salva» non direbbe niente. -->
            <div v-if="avviso" data-test="avviso">
                <Alert :message="avviso.message" :type="avviso.type" />
            </div>

            <!-- Gli esiti delle delibere sulla gestione: «Lavori respinti dall'assemblea …», «Rinviati …», i segni; con «Apri l'assemblea». -->
            <EsitiDellaScheda :condominio-id="props.condominio.id" tipo="gestione" :id="props.gestione.id" class="mb-4" />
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

                            <div v-if="restaStraordinaria && lavori" class="sm:col-span-3" data-test="stato-dei-lavori">
                                <Label>Data fine</Label>
                                <div class="mt-1 flex min-h-9 flex-wrap items-center gap-2">
                                    <span v-if="lavori.in_corso" class="rounded-md bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-900 dark:bg-amber-900/40 dark:text-amber-200">Lavori in corso</span>
                                    <span v-else class="text-sm text-slate-900 dark:text-slate-100">Finiti il {{ giornoItaliano(lavori.fine) }}</span>
                                    <Button v-if="lavori.in_corso" type="button" variant="outline" class="h-[30px] gap-1.5" data-test="chiudi-lavori" @click="finestra = 'chiudi'">
                                        <Flag class="h-4 w-4" /> Chiudi i lavori
                                    </Button>
                                    <Button v-else-if="lavori.si_riapre" type="button" variant="outline" class="h-[30px] gap-1.5" data-test="riapri-lavori" @click="finestra = 'riapri'">
                                        <Undo2 class="h-4 w-4" /> Riapri i lavori
                                    </Button>
                                </div>
                                <p v-if="fine_dell_opera" class="mt-1 text-xs text-muted-foreground">{{ fine_dell_opera.frase }}</p>
                            </div>

                            <div v-else class="sm:col-span-3">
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
                                    :disabled="fine_dell_opera?.ferma ?? false"
                                    @update:modelValue="form.clearErrors('data_fine')"
                                    :placeholder="form.tipo === 'straordinaria' ? 'Lavori in corso' : 'Seleziona data'"
                                />
                                <p v-if="fine_dell_opera" class="mt-1 text-xs text-muted-foreground">{{ fine_dell_opera.frase }}</p>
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
                        <Save v-else class="h-3.5 w-3.5" />
                        Salva modifiche
                    </Button>
                </div>

            </form>

            <FinestraChiudiILavori v-if="lavori?.in_corso && finestra === 'chiudi'" :open="true" :condominio-id="props.condominio.id" :esercizio-id="props.esercizio.id"
                :gestione-id="props.gestione.id" :nome="props.gestione.nome" @update:open="finestra = $event ? 'chiudi' : null" />
            <FinestraRiapriILavori v-if="lavori?.si_riapre && finestra === 'riapri'" :open="true" :condominio-id="props.condominio.id" :esercizio-id="props.esercizio.id"
                :gestione-id="props.gestione.id" :nome="props.gestione.nome" @update:open="finestra = $event ? 'riapri' : null" />
        </div>
    </GestionaleLayout>
</template>

<style src="vue-select/dist/vue-select.css"></style>