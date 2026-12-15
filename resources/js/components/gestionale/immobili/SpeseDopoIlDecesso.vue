<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Decisioni 1143 e 1146 (1.13.0-beta.2): la successione registrata dopo l'approvazione dell'anno della morte. Il riquadro «Le spese del 2026 dopo
 * il decesso» dice la cifra che il conguaglio della stessa successione registrata in tempo darebbe agli eredi, con due scelte: «Restano a Rossi» (la
 * proposta, non scrive niente) e «Passano agli eredi nel 2027» (un conguaglio nei saldi dell'esercizio in corso). Le frasi le scrive il server con
 * l'anteprima, che si rifà quando la scelta cambia. Dalla bozza approvata (`docs/design/apertura_esercizio_wizard_bozza.html`, pannello 3).
 */
import type { SceltaSpeseDopoIlDecesso, SpeseDopoIlDecesso } from '@/types/gestionale/passaggi';

defineProps<{ riquadro: SpeseDopoIlDecesso; modelValue: SceltaSpeseDopoIlDecesso }>();
const emit = defineEmits<{ (e: 'update:modelValue', v: SceltaSpeseDopoIlDecesso): void }>();

const scegli = (v: SceltaSpeseDopoIlDecesso) => emit('update:modelValue', v);
</script>

<template>
    <div class="space-y-3" data-testid="spese-dopo-il-decesso">
        <div>
            <p class="text-sm font-semibold text-slate-900 dark:text-slate-100" data-testid="titolo-spese-dopo-il-decesso">{{ riquadro.titolo }}</p>
            <p class="text-xs text-slate-600 dark:text-slate-400 leading-snug" data-testid="frase-spese-dopo-il-decesso">{{ riquadro.frase }}</p>
        </div>
        <div class="grid gap-2.5 sm:grid-cols-2">
            <label class="flex items-start gap-3 rounded-lg border p-3 cursor-pointer transition-all" data-testid="scelta-restano"
                :class="modelValue === 'restano' ? 'bg-slate-100 border-slate-400 ring-1 ring-slate-400 dark:bg-slate-800' : 'bg-white border-slate-200 hover:bg-slate-50 dark:bg-slate-950 dark:border-slate-700'">
                <input type="radio" name="spese-dopo-il-decesso" value="restano" :checked="modelValue === 'restano'" class="w-4 h-4 mt-0.5 text-slate-700 border-slate-300 focus:ring-slate-600"
                    @change="scegli('restano')" />
                <span class="flex flex-col">
                    <span class="text-sm font-semibold text-slate-800 dark:text-slate-200">{{ riquadro.etichetta_restano }}</span>
                    <span class="text-xs text-slate-500 dark:text-slate-400">{{ riquadro.frase_restano }}</span>
                </span>
            </label>
            <!-- Decisione 1407: senza un esercizio in corso il conguaglio non ha dove andare, e la scelta è spenta; la frase dice di aprirlo. -->
            <label class="flex items-start gap-3 rounded-lg border p-3 transition-all" data-testid="scelta-agli-eredi"
                :class="[riquadro.agli_eredi_possibile === false ? 'opacity-60 cursor-not-allowed' : 'cursor-pointer',
                    modelValue === 'agli_eredi' ? 'bg-emerald-50 border-emerald-400 ring-1 ring-emerald-400 dark:bg-emerald-900/20' : 'bg-white border-slate-200 hover:bg-slate-50 dark:bg-slate-950 dark:border-slate-700']">
                <input type="radio" name="spese-dopo-il-decesso" value="agli_eredi" :checked="modelValue === 'agli_eredi'" :disabled="riquadro.agli_eredi_possibile === false"
                    class="w-4 h-4 mt-0.5 text-emerald-600 border-slate-300 focus:ring-emerald-600"
                    @change="scegli('agli_eredi')" />
                <span class="flex flex-col">
                    <span class="text-sm font-semibold text-slate-800 dark:text-slate-200">{{ riquadro.etichetta_agli_eredi }}</span>
                    <span class="text-xs text-slate-500 dark:text-slate-400">{{ riquadro.frase_agli_eredi }}</span>
                </span>
            </label>
        </div>
    </div>
</template>
