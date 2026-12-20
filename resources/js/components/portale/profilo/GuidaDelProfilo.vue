<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { type Component, computed } from 'vue';
import { trans } from 'laravel-vue-i18n';
import { BellRing, ChevronRight, KeyRound, ShieldAlert, UserRound, X } from 'lucide-vue-next';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { classiDelTonoDelDaFare } from '@/lib/portale/casa';

defineProps<{
    open: boolean;
}>();

const emit = defineEmits<{
    (e: 'update:open', valore: boolean): void;
}>();

interface VoceGuida {
    chiave: string;
    titolo: string;
    testo: string;
}

interface SezioneGuida {
    chiave: string;
    titolo: string;
    icona: Component;
    voci: ReadonlyArray<VoceGuida>;
}

const sezioni = computed<ReadonlyArray<SezioneGuida>>(() => [
    {
        chiave: 'profilo',
        titolo: trans('portale.persona.schede.profilo'),
        icona: UserRound,
        voci: [
            {
                chiave: 'raggiunge',
                titolo: trans('portale.guida.profilo.raggiunge.titolo'),
                testo: trans('portale.guida.profilo.raggiunge.testo'),
            },
            {
                chiave: 'casa',
                titolo: trans('portale.guida.profilo.casa.titolo'),
                testo: trans('portale.guida.profilo.casa.testo'),
            },
            {
                chiave: 'sicurezza',
                titolo: trans('portale.guida.profilo.sicurezza.titolo'),
                testo: trans('portale.guida.profilo.sicurezza.testo'),
            },
        ],
    },
    {
        chiave: 'accesso',
        titolo: trans('portale.persona.schede.accesso'),
        icona: KeyRound,
        voci: [
            {
                chiave: 'password',
                titolo: trans('portale.guida.profilo.password.titolo'),
                testo: trans('portale.guida.profilo.password.testo'),
            },
            {
                chiave: 'due_passaggi',
                titolo: trans('portale.guida.profilo.due_passaggi.titolo'),
                testo: trans('portale.guida.profilo.due_passaggi.testo'),
            },
        ],
    },
    {
        chiave: 'avvisi',
        titolo: trans('portale.persona.schede.avvisi'),
        icona: BellRing,
        voci: [
            {
                chiave: 'avvisi',
                titolo: trans('portale.guida.profilo.avvisi.titolo'),
                testo: trans('portale.guida.profilo.avvisi.testo'),
            },
            {
                chiave: 'essenziale',
                titolo: trans('portale.guida.profilo.essenziale.titolo'),
                testo: trans('portale.guida.profilo.essenziale.testo'),
            },
        ],
    },
]);

const voceDati = computed<VoceGuida>(() => ({
    chiave: 'dati',
    titolo: trans('portale.guida.profilo.dati.titolo'),
    testo: trans('portale.guida.profilo.dati.testo'),
}));
</script>

<template>
    <Sheet :open="open" @update:open="emit('update:open', $event)">
        <SheetContent
            data-guida="profilo"
            class="w-full overflow-y-auto p-0 sm:w-[600px] sm:max-w-2xl [&>button]:hidden"
        >
            <button
                type="button"
                class="ring-offset-background focus:ring-ring absolute top-4 right-4 cursor-pointer rounded-xs opacity-70 transition-opacity hover:opacity-100 focus:ring-2 focus:ring-offset-2 focus:outline-hidden"
                @click="emit('update:open', false)"
            >
                <X class="size-4" aria-hidden="true" />
                <span class="sr-only">{{ trans('portale.guida.chiudi') }}</span>
            </button>

            <div class="px-6 py-8">
                <SheetHeader class="mb-8 p-0 text-left">
                    <div class="mb-2 flex items-center gap-3">
                        <div class="rounded-lg bg-slate-900 p-2 text-white dark:bg-white dark:text-neutral-900">
                            <UserRound class="h-6 w-6" aria-hidden="true" />
                        </div>
                        <SheetTitle class="text-2xl font-extrabold tracking-tight">
                            {{ trans('portale.guida.profilo.titolo') }}
                        </SheetTitle>
                    </div>
                    <SheetDescription class="text-base text-slate-600 dark:text-neutral-400">
                        {{ trans('portale.guida.profilo.descrizione') }}
                    </SheetDescription>
                </SheetHeader>

                <div class="space-y-8 text-sm text-slate-700 dark:text-neutral-300">
                    <section v-for="sezione in sezioni" :key="sezione.chiave">
                        <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white">
                            <component :is="sezione.icona" class="h-4 w-4 shrink-0" aria-hidden="true" />
                            {{ sezione.titolo }}
                        </h3>
                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-neutral-800 dark:bg-neutral-800/50">
                            <ul class="space-y-2.5">
                                <li
                                    v-for="voce in sezione.voci"
                                    :key="voce.chiave"
                                    :data-voce-guida="voce.chiave"
                                    class="flex gap-2"
                                >
                                    <ChevronRight
                                        class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-neutral-400"
                                        aria-hidden="true"
                                    />
                                    <span>
                                        <strong class="font-semibold text-slate-900 dark:text-white">{{ voce.titolo }}:</strong>
                                        {{ voce.testo }}
                                    </span>
                                </li>
                            </ul>
                        </div>
                    </section>

                    <div
                        data-voce-guida="dati"
                        :class="[
                            'flex gap-3 rounded-xl border p-4',
                            classiDelTonoDelDaFare('attenzione'),
                        ]"
                    >
                        <ShieldAlert class="mt-0.5 h-5 w-5 shrink-0" aria-hidden="true" />
                        <div class="text-[13px] leading-relaxed">
                            <strong class="font-semibold">{{ voceDati.titolo }}:</strong>
                            {{ voceDati.testo }}
                        </div>
                    </div>
                </div>
            </div>
        </SheetContent>
    </Sheet>
</template>
