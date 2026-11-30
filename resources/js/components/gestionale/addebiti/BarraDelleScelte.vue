<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Poche scelte uguali in una barra affiancata, con quella attiva in nero: le finestre degli addebiti. Sotto sono bottoni di scelta veri (tastiera e
 * lettura dello schermo come al solito). Il nome lungo di una scelta, quando c'è, si legge al passaggio del mouse e da chi usa la lettura dello schermo.
 * Con più voci del previsto la barra si stringe senza rompersi; al telefono va su due colonne.
 */
import { useId } from 'vue';

export interface SceltaDellaBarra {
    valore: string;
    etichetta: string;
    /** Il nome intero, quando l'etichetta è corta. */
    intero?: string;
    spenta?: boolean;
    testid?: string;
}

defineProps<{ modelValue: string; legenda: string; scelte: SceltaDellaBarra[]; invalida?: boolean }>();
const emit = defineEmits<{ (e: 'update:modelValue', v: string): void }>();
const nome = `scelta-${useId()}`;

const stile = (attiva: boolean, spenta: boolean) => [
    'flex min-h-8 items-center justify-center px-2 py-1.5 text-center text-xs font-medium transition-colors has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-inset has-[:focus-visible]:ring-ring',
    spenta ? 'cursor-not-allowed bg-white text-slate-400 dark:bg-slate-950 dark:text-slate-600' : 'cursor-pointer',
    attiva ? 'bg-slate-900 text-white dark:bg-white dark:text-slate-900'
        : spenta ? '' : 'bg-white text-slate-600 hover:bg-slate-50 dark:bg-slate-950 dark:text-slate-300 dark:hover:bg-slate-900',
];
</script>

<template>
    <fieldset>
        <legend class="sr-only">{{ legenda }}</legend>
        <div class="grid grid-cols-2 gap-px overflow-hidden rounded-md border border-slate-200 bg-slate-200 sm:grid-flow-col sm:grid-cols-none sm:auto-cols-fr dark:border-slate-700 dark:bg-slate-700 [&>label:last-child:nth-child(odd)]:col-span-2 sm:[&>label:last-child:nth-child(odd)]:col-span-1"
            :class="invalida ? 'border-rose-500 dark:border-rose-500' : ''">
            <label v-for="s in scelte" :key="s.valore" :title="s.intero" :data-testid="s.testid" :class="stile(modelValue === s.valore, !!s.spenta)">
                <input type="radio" class="sr-only" :name="nome" :value="s.valore" :checked="modelValue === s.valore" :disabled="s.spenta" :aria-label="s.intero ?? s.etichetta"
                    @change="emit('update:modelValue', s.valore)" />
                <span aria-hidden="true">{{ s.etichetta }}</span>
            </label>
        </div>
    </fieldset>
</template>
