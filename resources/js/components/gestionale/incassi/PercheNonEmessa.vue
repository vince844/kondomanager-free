<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La riga sotto una rata non ancora emessa scelta nell'incasso (1.13.0-beta.2, decisione 1230 (1), bozza A con l'etichetta): «Non ancora emessa: dopo
 * l'incasso il piano non si ricalcola più · Perché?». Su «Perché?» il suggerimento nero del modello comune (1034) con i punti di `avvisoRataNonEmessa`:
 * al passaggio del mouse, al clic, al tocco; si chiude spostandosi o cliccando fuori. Il clic non cambia niente dell'incasso.
 */
import { ref } from 'vue';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';

defineProps<{ punti: string[] }>();
const aperto = ref(false);
</script>

<template>
    <p class="mt-1 text-[11px] leading-snug text-amber-800 dark:text-amber-300" data-testid="riga-non-emessa">
        Non ancora emessa: dopo l'incasso il piano non si ricalcola più ·
        <TooltipProvider :delay-duration="0">
            <Tooltip v-model:open="aperto" disable-closing-trigger>
                <TooltipTrigger as-child>
                    <button type="button" class="cursor-help font-semibold underline underline-offset-2 focus:outline-none focus-visible:ring-2 focus-visible:ring-slate-400"
                        data-testid="perche-non-emessa" @click.prevent="aperto = !aperto">Perché?</button>
                </TooltipTrigger>
                <TooltipContent class="max-w-80 text-xs leading-snug" data-testid="suggerimento-non-emessa">
                    <ul class="list-disc space-y-0.5 pl-4"><li v-for="(p, i) in punti" :key="i">{{ p }}</li></ul>
                </TooltipContent>
            </Tooltip>
        </TooltipProvider>
    </p>
</template>
