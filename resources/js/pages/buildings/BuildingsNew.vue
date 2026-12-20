<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { BookOpen, Check, ChevronLeft, LoaderCircle, X } from 'lucide-vue-next';
import GuidaCondominiStudio from '@/components/buildings/GuidaCondominiStudio.vue';
import CercaComune from '@/components/comuni/CercaComune.vue';
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/AppLayout.vue';
import { scorriAlPrimoErrore } from '@/lib/scorrimentoAlPrimoErrore';
import AvvisoNonSalvato from '@/components/AvvisoNonSalvato.vue';
import type { BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [];
const guidaAperta = ref(false);

const form = useForm({
    nome: '',
    codice_fiscale: '',
    email: '',
    note: '',
    indirizzo: '',
    comune: '',
    provincia: '',
    cap: '',
    anno_costruzione: '',
    anno_acquisizione: '',
    numero_piani: '',
    comune_catasto: '',
    codice_catasto: '',
    sezione_catasto: '',
    foglio_catasto: '',
    particella_catasto: '',
});

/**
 * Il Comune scelto dall'elenco riempie insieme comune catastale e codice catastale.
 */
const comuneScelto = (c: { nome: string; codice_catasto: string }) => {
    form.comune_catasto = c.nome;
    form.codice_catasto = c.codice_catasto;
    form.clearErrors('comune_catasto');
    form.clearErrors('codice_catasto');
};

const submit = () => {
    form.post(route('condomini.store'), {
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
        },
        onError: (errors) => {
            scorriAlPrimoErrore(errors);
        },
    });
};
</script>

<template>
    <Head :title="trans('condomini.header.new_building_head')" />

    <AppLayout :breadcrumbs="breadcrumbs" sfondo="grigio">
        <div class="min-h-full">
            <form
                class="mx-auto w-full max-w-7xl space-y-5 px-4 pt-4 pb-24 sm:px-6 md:pt-6 md:pb-0"
                @submit.prevent="submit"
            >
                <!-- Barra superiore allineata a SegnalazioniNew.vue -->
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex min-w-0 items-center gap-2 text-xs text-muted-foreground">
                        <h1 class="sr-only">{{ trans('condomini.header.new_building_title') }}</h1>
                        <Link
                            :href="route('condomini.index')"
                            data-azione="torna-elenco"
                            class="inline-flex h-[30px] shrink-0 items-center gap-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-2.5 text-xs font-semibold text-foreground shadow-2xs transition-colors hover:bg-muted/70"
                        >
                            <ChevronLeft class="size-3.5 shrink-0" aria-hidden="true" />
                            <span>Condomini</span>
                        </Link>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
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

                <!-- Griglia 2 colonne: dati anagrafici, ubicazione e catasto a sinistra; fabbricato e note a destra -->
                <div class="grid grid-cols-1 items-start gap-5 lg:grid-cols-[minmax(0,1fr)_410px]">
                    <!-- COLONNA SINISTRA -->
                    <div class="min-w-0 space-y-4">
                        <!-- Card 1: Informazioni principali -->
                        <section class="rounded-xl border border-border bg-card shadow-2xs">
                            <div class="flex items-center justify-between gap-2 border-b border-border/70 px-4 py-3 md:px-5">
                                <h2 class="text-sm font-semibold text-foreground">
                                    {{ trans('condomini.cards.info_title') }}
                                </h2>
                                <span class="text-xs text-muted-foreground">Campi obbligatori *</span>
                            </div>

                            <div class="space-y-4 p-4 md:p-5">
                                <div class="space-y-1.5">
                                    <Label for="nome" class="text-xs font-semibold text-foreground">
                                        {{ trans('condomini.label.name') }} <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                                    </Label>
                                    <Input
                                        id="nome"
                                        v-model="form.nome"
                                        :placeholder="trans('condomini.placeholder.name')"
                                        class="h-9 rounded-lg border-border bg-card shadow-none"
                                        :class="form.errors.nome ? 'border-red-500 dark:border-red-400' : ''"
                                        @input="form.clearErrors('nome')"
                                    />
                                    <InputError data-errore="nome" :message="form.errors.nome" />
                                </div>

                                <div class="grid grid-cols-1 gap-x-3.5 gap-y-2.5 sm:grid-cols-2">
                                    <div class="space-y-1.5 sm:order-1">
                                        <Label for="codice_fiscale" class="text-xs font-semibold text-foreground">
                                            {{ trans('condomini.label.tax_code') }} <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                                        </Label>
                                        <!-- L'errore sul codice fiscale si spegne appena il campo viene ritoccato -->
                                        <Input
                                            id="codice_fiscale"
                                            v-model="form.codice_fiscale"
                                            :placeholder="trans('condomini.placeholder.tax_code')"
                                            class="h-9 rounded-lg border-border bg-card shadow-none tabular-nums"
                                            :class="form.errors.codice_fiscale ? 'border-red-500 dark:border-red-400' : ''"
                                            @input="form.clearErrors('codice_fiscale')"
                                        />
                                    </div>
                                    <InputError
                                        data-errore="codice_fiscale"
                                        :message="form.errors.codice_fiscale"
                                        class="-mt-1 sm:order-3 sm:col-span-2"
                                    />

                                    <div class="space-y-1.5 sm:order-2">
                                        <Label for="email" class="text-xs font-semibold text-foreground">
                                            {{ trans('condomini.label.email') }}
                                        </Label>
                                        <Input
                                            id="email"
                                            v-model="form.email"
                                            type="email"
                                            :placeholder="trans('condomini.placeholder.email')"
                                            class="h-9 rounded-lg border-border bg-card shadow-none"
                                            :class="form.errors.email ? 'border-red-500 dark:border-red-400' : ''"
                                            @input="form.clearErrors('email')"
                                        />
                                    </div>
                                    <InputError
                                        data-errore="email"
                                        :message="form.errors.email"
                                        class="-mt-1 sm:order-4 sm:col-span-2"
                                    />
                                </div>
                            </div>
                        </section>

                        <!-- Card 2: Ubicazione -->
                        <section class="rounded-xl border border-border bg-card shadow-2xs">
                            <div class="flex items-center justify-between gap-2 border-b border-border/70 px-4 py-3 md:px-5">
                                <h2 class="text-sm font-semibold text-foreground">
                                    {{ trans('condomini.cards.location_title') }}
                                </h2>
                                <span class="text-xs text-muted-foreground">Indirizzo dello stabile</span>
                            </div>

                            <div class="space-y-4 p-4 md:p-5">
                                <div class="space-y-1.5">
                                    <Label for="indirizzo" class="text-xs font-semibold text-foreground">
                                        {{ trans('condomini.label.address') }} <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                                    </Label>
                                    <Input
                                        id="indirizzo"
                                        v-model="form.indirizzo"
                                        :placeholder="trans('condomini.placeholder.address')"
                                        class="h-9 rounded-lg border-border bg-card shadow-none"
                                        :class="form.errors.indirizzo ? 'border-red-500 dark:border-red-400' : ''"
                                        @input="form.clearErrors('indirizzo')"
                                    />
                                    <InputError data-errore="indirizzo" :message="form.errors.indirizzo" />
                                </div>

                                <div class="grid grid-cols-1 gap-x-3.5 gap-y-2.5 sm:grid-cols-6">
                                    <div class="space-y-1.5 sm:order-1 sm:col-span-3">
                                        <Label for="comune" class="text-xs font-semibold text-foreground">
                                            {{ trans('condomini.label.city') }}
                                        </Label>
                                        <Input
                                            id="comune"
                                            v-model="form.comune"
                                            :placeholder="trans('condomini.placeholder.city')"
                                            class="h-9 rounded-lg border-border bg-card shadow-none"
                                            :class="form.errors.comune ? 'border-red-500 dark:border-red-400' : ''"
                                            @input="form.clearErrors('comune')"
                                        />
                                    </div>
                                    <InputError
                                        data-errore="comune"
                                        :message="form.errors.comune"
                                        class="-mt-1 sm:order-4 sm:col-span-6"
                                    />

                                    <div class="space-y-1.5 sm:order-2 sm:col-span-1">
                                        <Label for="provincia" class="text-xs font-semibold text-foreground">
                                            {{ trans('condomini.label.province') }}
                                        </Label>
                                        <Input
                                            id="provincia"
                                            v-model="form.provincia"
                                            :placeholder="trans('condomini.placeholder.province')"
                                            maxlength="2"
                                            class="h-9 rounded-lg border-border bg-card shadow-none"
                                            :class="form.errors.provincia ? 'border-red-500 dark:border-red-400' : ''"
                                            @input="form.clearErrors('provincia')"
                                        />
                                    </div>
                                    <InputError
                                        data-errore="provincia"
                                        :message="form.errors.provincia"
                                        class="-mt-1 sm:order-5 sm:col-span-6"
                                    />

                                    <div class="space-y-1.5 sm:order-3 sm:col-span-2">
                                        <Label for="cap" class="text-xs font-semibold text-foreground">
                                            {{ trans('condomini.label.zip_code') }}
                                        </Label>
                                        <Input
                                            id="cap"
                                            v-model="form.cap"
                                            :placeholder="trans('condomini.placeholder.zip_code')"
                                            maxlength="5"
                                            class="h-9 rounded-lg border-border bg-card shadow-none tabular-nums"
                                            :class="form.errors.cap ? 'border-red-500 dark:border-red-400' : ''"
                                            @input="form.clearErrors('cap')"
                                        />
                                    </div>
                                    <InputError
                                        data-errore="cap"
                                        :message="form.errors.cap"
                                        class="-mt-1 sm:order-6 sm:col-span-6"
                                    />
                                </div>
                            </div>
                        </section>

                        <!-- Card 3: Estremi catastali -->
                        <section class="rounded-xl border border-border bg-card shadow-2xs">
                            <div class="flex items-center justify-between gap-2 border-b border-border/70 px-4 py-3 md:px-5">
                                <h2 class="text-sm font-semibold text-foreground">Estremi catastali</h2>
                                <span class="text-xs text-muted-foreground">Facoltativi</span>
                            </div>

                            <div class="space-y-4 p-4 md:p-5">
                                <div class="grid grid-cols-1 gap-x-3.5 gap-y-2.5 sm:grid-cols-6">
                                    <div class="space-y-1.5 sm:order-1 sm:col-span-4">
                                        <Label for="comune_catasto" class="text-xs font-semibold text-foreground">
                                            {{ trans('condomini.label.municipality') }}
                                        </Label>
                                        <div class="flex items-center gap-2">
                                            <Input
                                                id="comune_catasto"
                                                v-model="form.comune_catasto"
                                                :placeholder="trans('condomini.placeholder.municipality')"
                                                class="h-9 rounded-lg border-border bg-card shadow-none"
                                                :class="form.errors.comune_catasto ? 'border-red-500 dark:border-red-400' : ''"
                                                @input="form.clearErrors('comune_catasto')"
                                            />
                                            <CercaComune @scelto="comuneScelto" />
                                        </div>
                                    </div>
                                    <InputError
                                        data-errore="comune_catasto"
                                        :message="form.errors.comune_catasto"
                                        class="-mt-1 sm:order-3 sm:col-span-6"
                                    />

                                    <div class="space-y-1.5 sm:order-2 sm:col-span-2">
                                        <Label for="codice_catasto" class="text-xs font-semibold text-foreground">
                                            {{ trans('condomini.label.municipality_code') }}
                                        </Label>
                                        <Input
                                            id="codice_catasto"
                                            v-model="form.codice_catasto"
                                            :placeholder="trans('condomini.placeholder.municipality_code')"
                                            class="h-9 rounded-lg border-border bg-card shadow-none tabular-nums"
                                            :class="form.errors.codice_catasto ? 'border-red-500 dark:border-red-400' : ''"
                                            @input="form.clearErrors('codice_catasto')"
                                        />
                                    </div>
                                    <InputError
                                        data-errore="codice_catasto"
                                        :message="form.errors.codice_catasto"
                                        class="-mt-1 sm:order-4 sm:col-span-6"
                                    />
                                </div>

                                <p class="text-xs text-muted-foreground">
                                    Premi la lente accanto a «{{ trans('condomini.label.municipality') }}» per compilare insieme comune e codice catastale dall’elenco ISTAT.
                                </p>

                                <div class="border-t border-border/70" />

                                <div class="grid grid-cols-1 gap-x-3.5 gap-y-2.5 sm:grid-cols-3">
                                    <div class="space-y-1.5 sm:order-1">
                                        <Label for="sezione_catasto" class="text-xs font-semibold text-foreground">
                                            {{ trans('condomini.label.section') }}
                                        </Label>
                                        <Input
                                            id="sezione_catasto"
                                            v-model="form.sezione_catasto"
                                            :placeholder="trans('condomini.placeholder.section')"
                                            class="h-9 rounded-lg border-border bg-card shadow-none"
                                            :class="form.errors.sezione_catasto ? 'border-red-500 dark:border-red-400' : ''"
                                            @input="form.clearErrors('sezione_catasto')"
                                        />
                                    </div>
                                    <InputError
                                        data-errore="sezione_catasto"
                                        :message="form.errors.sezione_catasto"
                                        class="-mt-1 sm:order-4 sm:col-span-3"
                                    />

                                    <div class="space-y-1.5 sm:order-2">
                                        <Label for="foglio_catasto" class="text-xs font-semibold text-foreground">
                                            {{ trans('condomini.label.sheet') }}
                                        </Label>
                                        <Input
                                            id="foglio_catasto"
                                            v-model="form.foglio_catasto"
                                            :placeholder="trans('condomini.placeholder.sheet')"
                                            class="h-9 rounded-lg border-border bg-card shadow-none tabular-nums"
                                            :class="form.errors.foglio_catasto ? 'border-red-500 dark:border-red-400' : ''"
                                            @input="form.clearErrors('foglio_catasto')"
                                        />
                                    </div>
                                    <InputError
                                        data-errore="foglio_catasto"
                                        :message="form.errors.foglio_catasto"
                                        class="-mt-1 sm:order-5 sm:col-span-3"
                                    />

                                    <div class="space-y-1.5 sm:order-3">
                                        <Label for="particella_catasto" class="text-xs font-semibold text-foreground">
                                            {{ trans('condomini.label.parcel') }}
                                        </Label>
                                        <Input
                                            id="particella_catasto"
                                            v-model="form.particella_catasto"
                                            :placeholder="trans('condomini.placeholder.parcel')"
                                            class="h-9 rounded-lg border-border bg-card shadow-none tabular-nums"
                                            :class="form.errors.particella_catasto ? 'border-red-500 dark:border-red-400' : ''"
                                            @input="form.clearErrors('particella_catasto')"
                                        />
                                    </div>
                                    <InputError
                                        data-errore="particella_catasto"
                                        :message="form.errors.particella_catasto"
                                        class="-mt-1 sm:order-6 sm:col-span-3"
                                    />
                                </div>
                            </div>
                        </section>
                    </div>

                    <!-- COLONNA DESTRA -->
                    <div class="min-w-0 space-y-4">
                        <!-- Card B: Dati del fabbricato -->
                        <section class="rounded-xl border border-border bg-card shadow-2xs">
                            <div class="flex items-center justify-between gap-2 border-b border-border/70 px-4 py-3 md:px-5">
                                <h2 class="text-sm font-semibold text-foreground">Dati del fabbricato</h2>
                                <span class="text-xs text-muted-foreground">Facoltativi</span>
                            </div>

                            <div class="space-y-4 p-4 md:p-5">
                                <div class="grid grid-cols-1 gap-x-3.5 gap-y-2.5 sm:grid-cols-2">
                                    <div class="space-y-1.5 sm:order-1">
                                        <Label for="anno_costruzione" class="text-xs font-semibold text-foreground">
                                            {{ trans('condomini.label.build_year') }}
                                        </Label>
                                        <Input
                                            id="anno_costruzione"
                                            v-model="form.anno_costruzione"
                                            inputmode="numeric"
                                            :placeholder="trans('condomini.placeholder.build_year')"
                                            class="h-9 rounded-lg border-border bg-card shadow-none tabular-nums"
                                            :class="form.errors.anno_costruzione ? 'border-red-500 dark:border-red-400' : ''"
                                            @input="form.clearErrors('anno_costruzione')"
                                        />
                                    </div>
                                    <InputError
                                        data-errore="anno_costruzione"
                                        :message="form.errors.anno_costruzione"
                                        class="-mt-1 sm:order-3 sm:col-span-2"
                                    />

                                    <div class="space-y-1.5 sm:order-2">
                                        <Label for="anno_acquisizione" class="text-xs font-semibold text-foreground">
                                            {{ trans('condomini.label.acquisition_year') }}
                                        </Label>
                                        <Input
                                            id="anno_acquisizione"
                                            v-model="form.anno_acquisizione"
                                            inputmode="numeric"
                                            :placeholder="trans('condomini.placeholder.acquisition_year')"
                                            class="h-9 rounded-lg border-border bg-card shadow-none tabular-nums"
                                            :class="form.errors.anno_acquisizione ? 'border-red-500 dark:border-red-400' : ''"
                                            @input="form.clearErrors('anno_acquisizione')"
                                        />
                                    </div>
                                    <InputError
                                        data-errore="anno_acquisizione"
                                        :message="form.errors.anno_acquisizione"
                                        class="-mt-1 sm:order-4 sm:col-span-2"
                                    />
                                </div>

                                <div class="space-y-1.5">
                                    <Label for="numero_piani" class="text-xs font-semibold text-foreground">
                                        {{ trans('condomini.label.floors') }}
                                    </Label>
                                    <Input
                                        id="numero_piani"
                                        v-model="form.numero_piani"
                                        inputmode="numeric"
                                        :placeholder="trans('condomini.placeholder.floors')"
                                        class="h-9 rounded-lg border-border bg-card shadow-none tabular-nums"
                                        :class="form.errors.numero_piani ? 'border-red-500 dark:border-red-400' : ''"
                                        @input="form.clearErrors('numero_piani')"
                                    />
                                    <InputError data-errore="numero_piani" :message="form.errors.numero_piani" />
                                </div>
                            </div>
                        </section>

                        <!-- Card C: Note interne -->
                        <section class="rounded-xl border border-border bg-card shadow-2xs">
                            <div class="flex items-center justify-between gap-2 border-b border-border/70 px-4 py-3 md:px-5">
                                <h2 class="text-sm font-semibold text-foreground">Note interne</h2>
                                <span class="text-xs text-muted-foreground">Solo studio</span>
                            </div>

                            <div class="space-y-1.5 p-4 md:p-5">
                                <Label for="note" class="text-xs font-semibold text-foreground">
                                    {{ trans('condomini.label.notes') }}
                                </Label>
                                <Textarea
                                    id="note"
                                    v-model="form.note"
                                    rows="5"
                                    :placeholder="trans('condomini.placeholder.notes')"
                                    class="w-full rounded-lg border-border bg-card shadow-none"
                                    :class="form.errors.note ? 'border-red-500 dark:border-red-400' : ''"
                                    @input="form.clearErrors('note')"
                                />
                                <InputError data-errore="note" :message="form.errors.note" />
                                <p class="text-xs leading-relaxed text-muted-foreground">
                                    {{ trans('condomini.cards.notes_helper') }}
                                </p>
                            </div>
                        </section>
                    </div>
                </div>

                <!-- Barra azioni finale desktop -->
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
                        <span>{{ trans('condomini.actions.save_building') }}</span>
                    </button>

                    <Link
                        :href="route('condomini.index')"
                        data-azione="annulla-basso"
                        class="inline-flex h-[30px] items-center justify-center gap-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-3 text-xs font-semibold text-foreground shadow-2xs transition-colors hover:bg-muted/70"
                    >
                        <X class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>{{ trans('condomini.actions.cancel') }}</span>
                    </Link>
                </div>

                <!-- Barra fissa mobile -->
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
                        <span>{{ trans('condomini.actions.save_building') }}</span>
                    </button>

                    <Link
                        :href="route('condomini.index')"
                        class="inline-flex h-[34px] flex-1 items-center justify-center gap-1.5 rounded-lg border border-border bg-card px-3 text-xs font-semibold text-foreground transition-colors hover:bg-muted/70"
                    >
                        <X class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>{{ trans('condomini.actions.cancel') }}</span>
                    </Link>
                </div>
            </form>
        </div>

        <GuidaCondominiStudio
            :open="guidaAperta"
            variante="nuovo"
            @update:open="guidaAperta = $event"
        />
    </AppLayout>
</template>
