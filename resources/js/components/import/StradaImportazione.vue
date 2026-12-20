<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Check, ChevronDown, ChevronRight, X } from 'lucide-vue-next';

const props = defineProps<{ passo: 0 | 1 | 2 | 3 | 4; uuid?: string; esito?: 'completata' | 'interrotta' }>();

const PASSI = ['I file', 'Riconoscimento', 'Verifica', 'Conferma', 'Esito'];
const elencoAperto = ref(false);

const fatto = (i: number) => i < props.passo || props.esito === 'completata';
const fermo = (i: number) => i === 4 && props.esito === 'interrotta';
/** Si torna solo al riconoscimento e alla verifica, e solo finché l'importazione non è finita. */
const dove = (i: number) => {
    if (!props.uuid || props.esito || i >= props.passo) {
        return null;
    }
    if (i === 1) {
        return route('import.riconoscimento', props.uuid);
    }
    if (i === 2) {
        return route('import.verifica', props.uuid);
    }

    return null;
};
const cerchio = (i: number) => {
    if (fermo(i)) return 'border-rose-600 bg-card text-rose-700 dark:border-rose-400 dark:text-rose-300';
    if (fatto(i)) return 'border-emerald-600 bg-card text-emerald-700 dark:border-emerald-400 dark:text-emerald-300';
    if (i === props.passo) return 'border-neutral-950 bg-neutral-950 text-white dark:border-white dark:bg-white dark:text-neutral-950';

    return 'border-neutral-300 bg-card text-foreground dark:border-neutral-600';
};
const riempimento = computed(() => `${((props.passo + 1) / PASSI.length) * 100}%`);
</script>

<template>
    <!-- Dal tablet in su -->
    <ol class="relative hidden grid-cols-5 px-1.5 pt-3.5 pb-2.5 sm:grid" aria-label="I passi dell'importazione" data-testid="strada">
        <li v-for="(nome, i) in PASSI" :key="nome" class="relative min-w-0">
            <span v-if="i > 0" class="absolute top-[15px] -left-1/2 right-1/2 h-0.5" :class="i <= passo ? 'bg-emerald-600 dark:bg-emerald-400' : 'bg-neutral-300 dark:bg-neutral-700'" aria-hidden="true" />
            <component
                :is="dove(i) ? Link : 'div'"
                :href="dove(i) ?? undefined"
                class="relative flex w-full flex-col items-center rounded-lg px-1 text-center focus-visible:outline-2 focus-visible:outline-neutral-400"
                :aria-current="i === passo ? 'step' : undefined"
            >
                <span class="relative z-10 flex size-[30px] items-center justify-center rounded-full border-2 text-xs font-medium" :class="cerchio(i)">
                    <X v-if="fermo(i)" class="size-3.5" aria-hidden="true" />
                    <Check v-else-if="fatto(i)" class="size-3.5" aria-hidden="true" />
                    <template v-else>{{ i + 1 }}</template>
                </span>
                <span class="mt-1.5 block max-w-full text-xs break-words" :class="i === passo ? 'font-semibold text-foreground' : 'text-muted-foreground'">{{ nome }}</span>
            </component>
        </li>
    </ol>

    <!-- Al telefono -->
    <div class="px-4 pt-3.5 pb-3 sm:hidden" data-testid="strada-telefono">
        <button type="button" class="flex w-full items-center justify-between gap-3 text-left" :aria-expanded="elencoAperto ? 'true' : 'false'" @click="elencoAperto = !elencoAperto">
            <span class="min-w-0">
                <span class="block text-xs text-muted-foreground">Passo {{ passo + 1 }} di 5</span>
                <span class="block text-[15px] font-semibold text-foreground">{{ PASSI[passo] }}</span>
            </span>
            <ChevronDown class="size-4 shrink-0 text-muted-foreground transition-transform" :class="{ 'rotate-180': elencoAperto }" aria-hidden="true" />
        </button>
        <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-muted">
            <span class="block h-full" :class="esito === 'interrotta' ? 'bg-rose-600 dark:bg-rose-400' : 'bg-emerald-600 dark:bg-emerald-400'" :style="{ width: riempimento }" />
        </div>
        <ol v-if="elencoAperto" class="mt-2 divide-y divide-border border-t border-border">
            <li v-for="(nome, i) in PASSI" :key="nome">
                <component :is="dove(i) ? Link : 'div'" :href="dove(i) ?? undefined" class="flex items-center gap-2.5 py-2 text-[13px]" :class="i === passo ? 'font-semibold text-foreground' : 'text-muted-foreground'">
                    <span class="flex size-5 shrink-0 items-center justify-center rounded-full border text-xs font-medium" :class="cerchio(i)">
                        <X v-if="fermo(i)" class="size-3" aria-hidden="true" />
                        <Check v-else-if="fatto(i)" class="size-3" aria-hidden="true" />
                        <template v-else>{{ i + 1 }}</template>
                    </span>
                    <span class="min-w-0 flex-1">{{ nome }}</span>
                    <ChevronRight v-if="dove(i)" class="size-3.5 shrink-0" aria-hidden="true" />
                </component>
            </li>
        </ol>
    </div>
</template>
