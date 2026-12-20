<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { scorriAlPrimoErrore } from '@/lib/scorrimentoAlPrimoErrore';
import AvvisoNonSalvato from '@/components/AvvisoNonSalvato.vue';
import { BookOpen, Check, ChevronLeft, LoaderCircle, X } from 'lucide-vue-next';
import Alert from '@/components/Alert.vue';
import GuidaAnagraficheStudio from '@/components/anagrafiche/GuidaAnagraficheStudio.vue';
import ComeSiConvoca from '@/components/assemblee/convocazione/ComeSiConvoca.vue';
import CampoGiorno from '@/components/CampoGiorno.vue';
import InputError from '@/components/InputError.vue';
import MenuFiltroMultiSelect, { type OpzioneMultiSelect } from '@/components/MenuFiltroMultiSelect.vue';
import MenuFiltroSelect, { type OpzioneFiltroSelect } from '@/components/MenuFiltroSelect.vue';
import StoriaDellaScheda from '@/components/registroModifiche/StoriaDellaScheda.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { usePermission } from '@/composables/permissions';
import { useGiroFlash } from '@/composables/useGiroFlash';
import { Permission } from '@/enums/Permission';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import type { Anagrafica } from '@/types/anagrafiche';
import type { Building } from '@/types/buildings';
import type { Flash } from '@/types/flash';
import SuggerimentoDellaI from '@/components/assemblee/convocazione/SuggerimentoDellaI.vue';

const props = defineProps<{
    anagrafica: Anagrafica;
    condomini: Building[];
}>();

const { generateRoute, hasPermission } = usePermission();

// L'elenco chiede «Visualizza anagrafiche», questo modulo «Modifica anagrafiche» (`AnagraficaPolicy`): un ruolo su
// misura può avere il modulo senza l'elenco. «Anagrafiche» e «Annulla» portano all'elenco solo a chi lo può consultare;
// agli altri portano alla dashboard del pannello.
const consultaElenco = computed(() => hasPermission([Permission.VIEW_ANAGRAFICHE]));
const ritorno = computed(() => route(generateRoute(consultaElenco.value ? 'anagrafiche.index' : 'dashboard')));
const testoRitorno = computed(() => (consultaElenco.value ? 'Anagrafiche' : 'Dashboard'));

// «Crealo in Nuovo condominio» compare solo con «Visualizza condomini» e «Crea condomini» (Coda 403, decisione 924).
const puoRegistrareCondomini = computed(
    () => hasPermission([Permission.VIEW_CONDOMINI]) && hasPermission([Permission.CREATE_CONDOMINI]),
);

function ricaricaCondominiAlRitorno(): void {
    if (document.visibilityState === 'visible') {
        router.reload({ only: ['condomini'] });
    }
}

const page = usePage<{ flash: { message?: Flash } }>();
const flashMessage = computed(() => page.props.flash?.message);
const giroFlash = useGiroFlash();

const breadcrumbs: BreadcrumbItem[] = [];
const guidaAperta = ref(false);

const opzioniCondomini = computed<OpzioneMultiSelect[]>(() => {
    const lista = Array.isArray(props.condomini)
        ? props.condomini
        : ((props.condomini as unknown as { data?: Building[] })?.data ?? []);
    return lista.map((c) => ({ value: c.id, label: c.nome }));
});

const opzioniDocumenti = computed<OpzioneFiltroSelect[]>(() => [
    { value: 'passport', label: trans('anagrafiche.label.passport') },
    { value: 'id_card', label: trans('anagrafiche.label.id_card') },
]);

const form = useForm({
    nome: props.anagrafica?.nome,
    indirizzo: props.anagrafica?.indirizzo,
    codice_fiscale: props.anagrafica?.codice_fiscale,
    luogo_nascita: props.anagrafica?.luogo_nascita,
    data_nascita: props.anagrafica?.data_nascita,
    numero_documento: props.anagrafica?.numero_documento,
    tipologia_documento: props.anagrafica?.tipologia_documento,
    scadenza_documento: props.anagrafica?.scadenza_documento,
    email: props.anagrafica?.email,
    email_secondaria: props.anagrafica?.email_secondaria,
    pec: props.anagrafica?.pec,
    mezzo_convocazione: props.anagrafica?.mezzo_convocazione,
    pec_comunicata_il: props.anagrafica?.pec_comunicata_il,
    telefono: props.anagrafica?.telefono,
    cellulare: props.anagrafica?.cellulare,
    note: props.anagrafica?.note,
    condomini: props.anagrafica?.condomini?.map((condominio) => condominio.id) || [],
});

onMounted(() => {
    form.condomini = props.anagrafica?.condomini?.map((condominio) => condominio.id) || [];
    document.addEventListener('visibilitychange', ricaricaCondominiAlRitorno);
});

onBeforeUnmount(() => {
    document.removeEventListener('visibilitychange', ricaricaCondominiAlRitorno);
});

watch(
    () => props.anagrafica,
    () => {
        form.condomini = props.anagrafica?.condomini?.map((condominio) => condominio.id) || [];
    },
);

const submit = () => {
    form.put(route(generateRoute('anagrafiche.update'), { id: props.anagrafica.id }), {
        // «Salva» sta in fondo e il messaggio in testa: dopo un salvataggio la pagina torna in cima, dove si legge l'esito
        // (anche quando si torna a questo stesso modulo); con un errore di validazione resta dov'è, accanto ai campi.
        preserveScroll: 'errors',
        onError: (errors) => {
            scorriAlPrimoErrore(errors);
        },
    });
};
</script>

<template>
    <Head :title="trans('anagrafiche.header.edit_resident_head')" />

    <AppLayout :breadcrumbs="breadcrumbs" sfondo="grigio">
        <div class="min-h-full">
            <form
                class="mx-auto w-full max-w-7xl space-y-5 px-4 pt-4 pb-24 sm:px-6 md:pt-6 md:pb-0"
                @submit.prevent="submit"
            >
                <!-- Barra superiore (decisione 924: ‹ Anagrafiche a sinistra, Storia e Guida a destra; Salva e Annulla solo in basso) -->
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex min-w-0 items-center gap-2 text-xs text-muted-foreground">
                        <h1 class="sr-only">{{ trans('anagrafiche.header.edit_resident_title') }}</h1>
                        <Link
                            :href="ritorno"
                            data-azione="torna-elenco"
                            class="inline-flex h-[30px] shrink-0 items-center gap-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-2.5 text-xs font-semibold text-foreground shadow-2xs transition-colors hover:bg-muted/70"
                        >
                            <ChevronLeft class="size-3.5 shrink-0" aria-hidden="true" />
                            <span>{{ testoRitorno }}</span>
                        </Link>
                    </div>

                    <div
                        class="flex flex-wrap items-center gap-2 [&_button[data-testid='pulsante-storia']]:h-[30px] [&_button[data-testid='pulsante-storia']]:rounded-lg [&_button[data-testid='pulsante-storia']]:border-neutral-300 [&_button[data-testid='pulsante-storia']]:dark:border-neutral-700 [&_button[data-testid='pulsante-storia']]:dark:bg-neutral-800 [&_button[data-testid='pulsante-storia']]:dark:hover:bg-neutral-700 [&_button[data-testid='pulsante-storia']]:bg-card [&_button[data-testid='pulsante-storia']]:px-2.5 [&_button[data-testid='pulsante-storia']]:text-xs [&_button[data-testid='pulsante-storia']]:font-medium [&_button[data-testid='pulsante-storia']]:text-foreground [&_button[data-testid='pulsante-storia']]:shadow-2xs [&_button[data-testid='pulsante-storia']]:hover:bg-muted/70"
                    >
                        <StoriaDellaScheda tipo="anagrafica" :id="props.anagrafica.id" />

                        <button
                            type="button"
                            data-azione="guida"
                            class="inline-flex h-[30px] cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-2.5 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
                            @click="guidaAperta = true"
                        >
                            <BookOpen class="size-3.5 shrink-0" aria-hidden="true" />
                            <span>Guida</span>
                        </button>
                    </div>
                </div>

                <div v-if="flashMessage">
                    <Alert :key="giroFlash" :message="flashMessage.message" :type="flashMessage.type" />
                </div>

                <!-- Griglia 2 colonne -->
                <div class="grid grid-cols-1 items-start gap-5 lg:grid-cols-[minmax(0,1fr)_410px]">
                    <!-- COLONNA SINISTRA: Dati anagrafici + Recapiti e convocazioni -->
                    <div class="min-w-0 space-y-4">
                        <!-- Card 1: Dati anagrafici -->
                        <section class="rounded-xl border border-border bg-card shadow-2xs">
                            <div class="flex items-center justify-between gap-2 border-b border-border/70 px-4 py-3 md:px-5">
                                <h2 class="text-sm font-semibold text-foreground">
                                    {{ trans('anagrafiche.header.resident_info_heading') }}
                                </h2>
                                <span class="text-xs text-muted-foreground">Campi obbligatori *</span>
                            </div>

                            <div class="space-y-4 p-4 md:p-5">
                                <div class="space-y-1.5">
                                    <Label for="nome" class="text-xs font-semibold text-foreground">
                                        {{ trans('anagrafiche.label.name') }}
                                        <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                                    </Label>
                                    <Input
                                        id="nome"
                                        v-model="form.nome"
                                        :placeholder="trans('anagrafiche.placeholder.name')"
                                        class="h-9 rounded-lg border-border bg-card shadow-none"
                                        :class="form.errors.nome ? 'border-red-500 dark:border-red-400' : ''"
                                        @input="form.clearErrors('nome')"
                                    />
                                    <InputError data-errore="nome" :message="form.errors.nome" />
                                </div>

                                <div class="grid grid-cols-1 gap-x-3.5 gap-y-2.5 sm:grid-cols-2">
                                    <div class="space-y-1.5 sm:order-1">
                                        <Label for="luogo_nascita" class="text-xs font-semibold text-foreground">
                                            {{ trans('anagrafiche.label.birth_place') }}
                                        </Label>
                                        <Input
                                            id="luogo_nascita"
                                            v-model="form.luogo_nascita"
                                            :placeholder="trans('anagrafiche.placeholder.birth_place')"
                                            class="h-9 rounded-lg border-border bg-card shadow-none"
                                            :class="form.errors.luogo_nascita ? 'border-red-500 dark:border-red-400' : ''"
                                            @input="form.clearErrors('luogo_nascita')"
                                        />
                                    </div>
                                    <InputError
                                        data-errore="luogo_nascita"
                                        :message="form.errors.luogo_nascita"
                                        class="-mt-1 sm:order-3 sm:col-span-2"
                                    />

                                    <div class="space-y-1.5 sm:order-2">
                                        <Label for="data_nascita" class="text-xs font-semibold text-foreground">
                                            {{ trans('anagrafiche.label.birthday') }}
                                        </Label>
                                        <CampoGiorno
                                            id="data_nascita"
                                            class="h-9 text-sm"
                                            svuotabile
                                            :model-value="form.data_nascita"
                                            @update:model-value="
                                                (v: string) => {
                                                    form.data_nascita = (v || null) as any;
                                                    form.clearErrors('data_nascita');
                                                }
                                            "
                                        />
                                    </div>
                                    <InputError
                                        data-errore="data_nascita"
                                        :message="form.errors.data_nascita"
                                        class="-mt-1 sm:order-4 sm:col-span-2"
                                    />
                                </div>
                            </div>
                        </section>

                        <!-- Card 2: Recapiti e convocazioni -->
                        <section class="rounded-xl border border-border bg-card shadow-2xs">
                            <div class="flex items-center justify-between gap-2 border-b border-border/70 px-4 py-3 md:px-5">
                                <h2 class="text-sm font-semibold text-foreground">Recapiti e convocazioni</h2>
                                <span class="text-xs text-muted-foreground">Indirizzo, contatti e art. 66</span>
                            </div>

                            <div class="space-y-4 p-4 md:p-5">
                                <div class="space-y-1.5">
                                    <Label for="indirizzo" class="text-xs font-semibold text-foreground">
                                        {{ trans('anagrafiche.label.address') }}
                                        <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                                    </Label>
                                    <Input
                                        id="indirizzo"
                                        v-model="form.indirizzo"
                                        :placeholder="trans('anagrafiche.placeholder.address')"
                                        class="h-9 rounded-lg border-border bg-card shadow-none"
                                        :class="form.errors.indirizzo ? 'border-red-500 dark:border-red-400' : ''"
                                        @input="form.clearErrors('indirizzo')"
                                    />
                                    <InputError data-errore="indirizzo" :message="form.errors.indirizzo" />
                                </div>

                                <div class="grid grid-cols-1 gap-x-3.5 gap-y-2.5 sm:grid-cols-2">
                                    <div class="space-y-1.5 sm:order-1">
                                        <Label for="telefono" class="text-xs font-semibold text-foreground">
                                            {{ trans('anagrafiche.label.telephone') }}
                                        </Label>
                                        <Input
                                            id="telefono"
                                            v-model="form.telefono"
                                            :placeholder="trans('anagrafiche.placeholder.telephone')"
                                            class="h-9 rounded-lg border-border bg-card shadow-none tabular-nums"
                                            :class="form.errors.telefono ? 'border-red-500 dark:border-red-400' : ''"
                                            @input="form.clearErrors('telefono')"
                                        />
                                    </div>
                                    <InputError
                                        data-errore="telefono"
                                        :message="form.errors.telefono"
                                        class="-mt-1 sm:order-3 sm:col-span-2"
                                    />

                                    <div class="space-y-1.5 sm:order-2">
                                        <Label for="cellulare" class="text-xs font-semibold text-foreground">
                                            {{ trans('anagrafiche.label.mobile') }}
                                        </Label>
                                        <Input
                                            id="cellulare"
                                            v-model="form.cellulare"
                                            :placeholder="trans('anagrafiche.placeholder.mobile')"
                                            class="h-9 rounded-lg border-border bg-card shadow-none tabular-nums"
                                            :class="form.errors.cellulare ? 'border-red-500 dark:border-red-400' : ''"
                                            @input="form.clearErrors('cellulare')"
                                        />
                                    </div>
                                    <InputError
                                        data-errore="cellulare"
                                        :message="form.errors.cellulare"
                                        class="-mt-1 sm:order-4 sm:col-span-2"
                                    />
                                </div>

                                <div class="border-t border-border/70 pt-4">
                                    <div class="grid grid-cols-1 gap-x-3.5 gap-y-2.5 sm:grid-cols-2">
                                        <div class="space-y-1.5 sm:order-1">
                                            <div class="flex min-h-[20px] items-center gap-1.5">
                                                <Label for="email" class="text-xs font-semibold text-foreground">
                                                    {{ trans('anagrafiche.label.primary_email') }}
                                                </Label>
                                                <SuggerimentoDellaI :titolo="trans('anagrafiche.tooltip.system_notifications')" :testo="trans('anagrafiche.tooltip.primary_email_desc')" />
                                            </div>
                                            <Input
                                                id="email"
                                                v-model="form.email"
                                                :placeholder="trans('anagrafiche.placeholder.primary_email')"
                                                class="h-9 rounded-lg border-border bg-card shadow-none"
                                                :class="form.errors.email ? 'border-red-500 dark:border-red-400' : ''"
                                                @input="form.clearErrors('email')"
                                            />
                                        </div>
                                        <InputError
                                            data-errore="email"
                                            :message="form.errors.email"
                                            class="-mt-1 sm:order-3 sm:col-span-2"
                                        />

                                        <div class="space-y-1.5 sm:order-2">
                                            <div class="flex min-h-[20px] items-center gap-1.5">
                                                <Label for="email_secondaria" class="text-xs font-semibold text-foreground">
                                                    {{ trans('anagrafiche.label.secondary_email') }}
                                                </Label>
                                                <SuggerimentoDellaI :titolo="trans('anagrafiche.tooltip.system_notifications')" :testo="trans('anagrafiche.tooltip.secondary_email_desc')" />
                                            </div>
                                            <Input
                                                id="email_secondaria"
                                                v-model="form.email_secondaria"
                                                :placeholder="trans('anagrafiche.placeholder.secondary_email')"
                                                class="h-9 rounded-lg border-border bg-card shadow-none"
                                                :class="form.errors.email_secondaria ? 'border-red-500 dark:border-red-400' : ''"
                                                @input="form.clearErrors('email_secondaria')"
                                            />
                                        </div>
                                        <InputError
                                            data-errore="email_secondaria"
                                            :message="form.errors.email_secondaria"
                                            class="-mt-1 sm:order-4 sm:col-span-2"
                                        />
                                    </div>
                                </div>

                                <div class="space-y-1.5">
                                    <Label for="pec" class="text-xs font-semibold text-foreground">
                                        {{ trans('anagrafiche.label.pec') }}
                                    </Label>
                                    <Input
                                        id="pec"
                                        v-model="form.pec"
                                        :placeholder="trans('anagrafiche.placeholder.pec')"
                                        class="h-9 rounded-lg border-border bg-card shadow-none"
                                        :class="form.errors.pec ? 'border-red-500 dark:border-red-400' : ''"
                                        @input="form.clearErrors('pec')"
                                    />
                                    <InputError data-errore="pec" :message="form.errors.pec" />
                                </div>

                                <div class="grid grid-cols-1 gap-x-3.5 gap-y-3 border-t border-border/70 pt-4 sm:grid-cols-6">
                                    <ComeSiConvoca
                                        v-model:mezzo="form.mezzo_convocazione"
                                        v-model:pec-comunicata-il="form.pec_comunicata_il"
                                        :errore-mezzo="form.errors.mezzo_convocazione"
                                        :errore-pec="form.errors.pec_comunicata_il"
                                    />
                                </div>
                            </div>
                        </section>
                    </div>

                    <!-- COLONNA DESTRA: Condomini, Dati fiscali e documento, Note -->
                    <div class="min-w-0 space-y-4">
                        <!-- Card 3: Condomini associati -->
                        <section class="rounded-xl border border-border bg-card shadow-2xs">
                            <div class="flex items-center justify-between gap-2 border-b border-border/70 px-4 py-3 md:px-5">
                                <h2 class="text-sm font-semibold text-foreground">Condomini associati</h2>
                                <span class="text-xs text-muted-foreground">Stabili collegati</span>
                            </div>

                            <div class="space-y-3 p-4 md:p-5">
                                <div class="space-y-1.5">
                                    <Label for="condomini" class="text-xs font-semibold text-foreground">
                                        {{ trans('anagrafiche.label.buildings') }}
                                    </Label>
                                    <MenuFiltroMultiSelect
                                        id="condomini"
                                        v-model="form.condomini"
                                        :options="opzioniCondomini"
                                        :placeholder="trans('anagrafiche.placeholder.buildings')"
                                        placeholder-ricerca="Cerca condominio…"
                                        testo-vuoto="Nessun condominio trovato"
                                        etichetta-singolare="condominio selezionato"
                                        etichetta-plurale="condomini selezionati"
                                        :errore="Boolean(form.errors.condomini)"
                                    />
                                    <InputError data-errore="condomini" :message="form.errors.condomini" />
                                </div>

                                <!-- Manca un condominio? (Coda 403 / decisione 924 — provato da AnagraficheCollegamentoCondomini.test.ts) -->
                                <div class="rounded-lg border border-border/80 bg-muted/40 px-3 py-2.5 text-xs leading-relaxed text-muted-foreground">
                                    <span class="font-semibold text-foreground">Manca un condominio?</span><br />
                                    <template v-if="puoRegistrareCondomini">
                                        Crealo in
                                        <a
                                            :href="route('condomini.create')"
                                            target="_blank"
                                            rel="noopener"
                                            class="font-medium text-sky-700 underline underline-offset-2 hover:text-sky-800 dark:text-sky-300 dark:hover:text-sky-200"
                                        >Nuovo condominio</a>
                                        (si apre in un'altra scheda).
                                    </template>
                                    <template v-else>
                                        {{ trans('anagrafiche.tooltip.buildings_missing_registered_only') }}
                                    </template>
                                </div>
                            </div>
                        </section>

                        <!-- Card 4: Dati fiscali e documento -->
                        <section class="rounded-xl border border-border bg-card shadow-2xs">
                            <div class="flex items-center justify-between gap-2 border-b border-border/70 px-4 py-3 md:px-5">
                                <h2 class="text-sm font-semibold text-foreground">
                                    {{ trans('anagrafiche.header.resident_fiscal_heading') }} e documento
                                </h2>
                                <span class="text-xs text-muted-foreground">Facoltativi</span>
                            </div>

                            <div class="space-y-4 p-4 md:p-5">
                                <div class="space-y-1.5">
                                    <Label for="codice_fiscale" class="text-xs font-semibold text-foreground">
                                        {{ trans('anagrafiche.label.fiscal_code') }}
                                    </Label>
                                    <Input
                                        id="codice_fiscale"
                                        v-model="form.codice_fiscale"
                                        :placeholder="trans('anagrafiche.placeholder.fiscal_code')"
                                        class="h-9 rounded-lg border-border bg-card shadow-none tabular-nums"
                                        :class="form.errors.codice_fiscale ? 'border-red-500 dark:border-red-400' : ''"
                                        @input="form.clearErrors('codice_fiscale')"
                                    />
                                    <InputError data-errore="codice_fiscale" :message="form.errors.codice_fiscale" />
                                </div>

                                <div class="space-y-4 border-t border-border/70 pt-4">
                                    <div class="space-y-1.5">
                                        <Label for="tipologia_documento" class="text-xs font-semibold text-foreground">
                                            {{ trans('anagrafiche.label.document_type') }}
                                        </Label>
                                        <MenuFiltroSelect
                                            id="tipologia_documento"
                                            altezza-media
                                            :model-value="form.tipologia_documento || null"
                                            :options="opzioniDocumenti"
                                            :placeholder="trans('anagrafiche.placeholder.document_type')"
                                            :searchable="false"
                                            clearable
                                            @update:model-value="
                                                (v: string | null) => {
                                                    form.tipologia_documento = (v ?? null) as any;
                                                    form.clearErrors('tipologia_documento');
                                                }
                                            "
                                        />
                                        <InputError data-errore="tipologia_documento" :message="form.errors.tipologia_documento" />
                                    </div>

                                    <div class="grid grid-cols-1 gap-x-3.5 gap-y-2.5 sm:grid-cols-2">
                                        <div class="space-y-1.5 sm:order-1">
                                            <Label for="numero_documento" class="text-xs font-semibold text-foreground">
                                                {{ trans('anagrafiche.label.document_number') }}
                                            </Label>
                                            <Input
                                                id="numero_documento"
                                                v-model="form.numero_documento"
                                                placeholder="Es. CA 48291 XY"
                                                class="h-9 rounded-lg border-border bg-card shadow-none tabular-nums"
                                                :class="form.errors.numero_documento ? 'border-red-500 dark:border-red-400' : ''"
                                                @input="form.clearErrors('numero_documento')"
                                            />
                                        </div>
                                        <InputError
                                            data-errore="numero_documento"
                                            :message="form.errors.numero_documento"
                                            class="-mt-1 sm:order-3 sm:col-span-2"
                                        />

                                        <div class="space-y-1.5 sm:order-2">
                                            <Label for="scadenza_documento" class="text-xs font-semibold text-foreground">
                                                {{ trans('anagrafiche.label.document_expiry') }}
                                            </Label>
                                            <CampoGiorno
                                                id="scadenza_documento"
                                                class="h-9 text-sm"
                                                svuotabile
                                                :model-value="form.scadenza_documento"
                                                @update:model-value="
                                                    (v: string) => {
                                                        form.scadenza_documento = (v || null) as any;
                                                        form.clearErrors('scadenza_documento');
                                                    }
                                                "
                                            />
                                        </div>
                                        <InputError
                                            data-errore="scadenza_documento"
                                            :message="form.errors.scadenza_documento"
                                            class="-mt-1 sm:order-4 sm:col-span-2"
                                        />
                                    </div>
                                </div>
                            </div>
                        </section>

                        <!-- Card 5: Note aggiuntive -->
                        <section class="rounded-xl border border-border bg-card shadow-2xs">
                            <div class="flex items-center justify-between gap-2 border-b border-border/70 px-4 py-3 md:px-5">
                                <h2 class="text-sm font-semibold text-foreground">
                                    {{ trans('anagrafiche.label.notes') }}
                                </h2>
                                <span class="text-xs text-muted-foreground">Uso interno</span>
                            </div>

                            <div class="space-y-1.5 p-4 md:p-5">
                                <Label for="note" class="sr-only">{{ trans('anagrafiche.label.notes') }}</Label>
                                <Textarea
                                    id="note"
                                    v-model="form.note"
                                    rows="4"
                                    :placeholder="trans('anagrafiche.placeholder.notes')"
                                    class="min-h-[96px] rounded-lg border-border bg-card shadow-none"
                                    @input="form.clearErrors('note')"
                                />
                                <InputError data-errore="note" :message="form.errors.note" />
                            </div>
                        </section>
                    </div>
                </div>

                <!-- Barra azioni in basso (desktop: Salva poi Annulla) -->
                <div class="sticky bottom-0 z-20 hidden items-center justify-end gap-2 border-t border-border bg-slate-50 py-3 md:flex dark:bg-zinc-950">
                    <AvvisoNonSalvato :visibile="form.hasErrors" class="mr-1" />
                    <button
                        type="submit"
                        :disabled="form.processing"
                        data-azione="salva-basso"
                        class="inline-flex h-[30px] cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-3 text-xs font-semibold text-white shadow-2xs transition-colors hover:bg-neutral-800 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
                    >
                        <LoaderCircle v-if="form.processing" class="size-3.5 shrink-0 animate-spin" aria-hidden="true" />
                        <Check v-else class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>{{ trans('anagrafiche.actions.save_resident') }}</span>
                    </button>

                    <Link
                        :href="ritorno"
                        data-azione="annulla-basso"
                        class="inline-flex h-[30px] items-center justify-center gap-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-3 text-xs font-semibold text-foreground shadow-2xs transition-colors hover:bg-muted/70"
                    >
                        <X class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>Annulla</span>
                    </Link>
                </div>

                <!-- Barra fissa al telefono (Salva poi Annulla) -->
                <div class="fixed inset-x-0 bottom-0 z-40 flex flex-wrap items-center gap-2 border-t border-border bg-card/95 px-4 pt-2.5 pb-[max(0.625rem,env(safe-area-inset-bottom))] backdrop-blur md:hidden">
                    <AvvisoNonSalvato :visibile="form.hasErrors" class="w-full" />
                    <button
                        type="submit"
                        :disabled="form.processing"
                        data-azione="salva-mobile"
                        class="inline-flex h-[34px] flex-[1.6] cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-3 text-xs font-semibold text-white transition-colors hover:bg-neutral-800 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
                    >
                        <LoaderCircle v-if="form.processing" class="size-3.5 shrink-0 animate-spin" aria-hidden="true" />
                        <Check v-else class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>{{ trans('anagrafiche.actions.save_resident') }}</span>
                    </button>

                    <Link
                        :href="ritorno"
                        class="inline-flex h-[34px] flex-1 items-center justify-center gap-1.5 rounded-lg border border-border bg-card px-3 text-xs font-semibold text-foreground transition-colors hover:bg-muted/70"
                    >
                        <X class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>Annulla</span>
                    </Link>
                </div>
            </form>
        </div>

        <GuidaAnagraficheStudio
            :open="guidaAperta"
            variante="modifica"
            @update:open="guidaAperta = $event"
        />
    </AppLayout>
</template>
