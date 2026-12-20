<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Il testo aperto di una novità, quando nel file è scritto a gruppi («Successioni: …. Ritenute: ….»): in un riquadro grigio chiaro, l'etichetta a
 * sinistra in grassetto e le frasi a destra, una per riga con il pallino; un gruppo di una frase sola resta senza pallino. Sul telefono l'etichetta
 * sta sopra le frasi. Lo usano le righe delle novità e «Dettagli» del riquadro del database (`system/upgrade/Changelog.vue`).
 */
import type { GruppoDelTesto } from '@/lib/novita';

defineProps<{ gruppi: GruppoDelTesto[] }>();
</script>

<template>
    <div class="rounded-lg border border-slate-100 bg-slate-50 px-3.5 py-0.5 text-[12.5px] leading-relaxed text-slate-600 dark:border-slate-800 dark:bg-slate-800/40 dark:text-slate-300" data-testid="gruppi">
        <div v-for="(g, i) in gruppi" :key="i" class="grid gap-x-4 gap-y-0.5 border-slate-200 py-2 sm:grid-cols-[190px_1fr] dark:border-slate-700/60" :class="i > 0 ? 'border-t' : ''" data-testid="gruppo">
            <p class="font-semibold text-slate-800 dark:text-slate-100" data-testid="gruppo-etichetta">{{ g.etichetta }}</p>
            <p v-if="g.frasi.length === 1" data-testid="gruppo-frase">{{ g.frasi[0] }}</p>
            <ul v-else class="space-y-[3px]">
                <li v-for="(f, j) in g.frasi" :key="j" class="flex gap-2" data-testid="gruppo-frase">
                    <span class="mt-2 size-1 shrink-0 rounded-full bg-slate-400 dark:bg-slate-500" aria-hidden="true"></span>
                    <span>{{ f }}</span>
                </li>
            </ul>
        </div>
    </div>
</template>
