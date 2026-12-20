<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { type Component, computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { BellRing, BookOpen, KeyRound, UserRound } from 'lucide-vue-next';
import { trans } from 'laravel-vue-i18n';
import { CLASSE_PULSANTE_NERO } from '@/lib/portale/elenco';
import type { PersonaDelProfilo, SchedeDelProfilo } from '@/types/portale';

type ChiaveScheda = keyof SchedeDelProfilo;

const props = defineProps<{
    persona: PersonaDelProfilo;
    schede: SchedeDelProfilo;
    scheda: ChiaveScheda;
}>();

const emit = defineEmits<{
    (e: 'guida'): void;
}>();

const vociSchede = computed<
    ReadonlyArray<{
        chiave: ChiaveScheda;
        href: string;
        icona: Component;
        breve: string;
        intera: string;
    }>
>(() => [
    {
        chiave: 'profilo',
        href: props.schede.profilo,
        icona: UserRound,
        breve: trans('portale.persona.schede_breve.profilo'),
        intera: trans('portale.persona.schede.profilo'),
    },
    {
        chiave: 'accesso',
        href: props.schede.accesso,
        icona: KeyRound,
        breve: trans('portale.persona.schede_breve.accesso'),
        intera: trans('portale.persona.schede.accesso'),
    },
    {
        chiave: 'avvisi',
        href: props.schede.avvisi,
        icona: BellRing,
        breve: trans('portale.persona.schede_breve.avvisi'),
        intera: trans('portale.persona.schede.avvisi'),
    },
]);
</script>

<template>
    <div data-riga="intestazione" class="flex flex-col-reverse gap-2.5 sm:flex-row sm:items-start sm:justify-between">
        <!-- «Guida» alla stessa distanza dalla barra del menu che in ogni pagina: in cima alla riga sul computer, dove le schede sono più alte,
             e prima delle schede al telefono (Vincenzo, 19/12). -->
        <h1 data-campo="nome" class="sr-only">{{ persona.nome }}</h1>
        <nav
            data-riga="schede"
            :aria-label="trans('portale.persona.titolo')"
            class="flex w-full max-w-full gap-1 rounded-[10px] border border-border bg-card p-1 shadow-2xs sm:w-max"
        >
            <Link
                v-for="voce in vociSchede"
                :key="voce.chiave"
                :href="voce.href"
                :data-scheda="voce.chiave"
                :aria-current="voce.chiave === scheda ? 'page' : undefined"
                :class="[
                    'inline-flex h-8 flex-1 items-center justify-center gap-1.5 rounded-[7px] px-2.5 text-center text-[13px] whitespace-nowrap transition-colors sm:h-7 sm:flex-none sm:px-3.5',
                    voce.chiave === scheda
                        ? 'bg-neutral-950 font-semibold text-white shadow-2xs dark:bg-white dark:text-neutral-950'
                        : 'font-medium text-slate-600 hover:bg-muted/70 hover:text-foreground dark:text-neutral-400 dark:hover:text-neutral-100',
                ]"
            >
                <component :is="voce.icona" class="size-3.5 shrink-0" aria-hidden="true" />
                <span class="sm:hidden">{{ voce.breve }}</span>
                <span class="hidden sm:inline">{{ voce.intera }}</span>
            </Link>
        </nav>
        <div data-pulsanti class="ml-auto flex shrink-0 items-center">
            <button
                type="button"
                data-azione="guida"
                :class="CLASSE_PULSANTE_NERO"
                @click="emit('guida')"
            >
                <BookOpen class="size-3.5" aria-hidden="true" />
                <span>{{ trans('portale.guida.pulsante') }}</span>
            </button>
        </div>
    </div>
</template>
