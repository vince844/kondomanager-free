<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La «i» (l'icona `Info`, come nel resto del programma) della convocazione con il suggerimento del programma (`ui/tooltip`), al posto del `title` del browser, che compare dopo un secondo fermi e mai
 * al tocco: qui il suggerimento compare subito al passaggio del mouse, arrivandoci con il tasto Tab e al tocco sul telefono (un secondo tocco, o un tocco
 * fuori, lo chiude). Il testo è anche l'etichetta per chi legge lo schermo.
 *
 * È la «i» di tutte le pagine dello studio (decisione del 05/12/2026): grigia, nera al passaggio, e il suggerimento nero di `ui/tooltip`. Con `titolo`
 * la prima riga è in grassetto; con il contenuto fra i tag (un elenco, più paragrafi) il suggerimento mostra quello, e `testo` resta l'etichetta.
 */
import { ref } from 'vue';
import { Info } from 'lucide-vue-next';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { CLASSE_DELLA_I } from '@/lib/suggerimento';

withDefaults(defineProps<{ testo: string; testid?: string; titolo?: string; lato?: 'top' | 'right' | 'bottom' | 'left' }>(), {
    testid: undefined,
    titolo: undefined,
    lato: 'top',
});

const aperto = ref(false);
</script>

<template>
    <TooltipProvider :delay-duration="0">
        <Tooltip v-model:open="aperto" disable-closing-trigger>
            <TooltipTrigger as-child>
                <button
                    type="button"
                    class="inline-flex shrink-0 cursor-help items-center justify-center rounded-md focus:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    :class="CLASSE_DELLA_I"
                    :aria-label="titolo ? `${titolo}. ${testo}` : testo"
                    :data-testid="testid"
                    @click.prevent="aperto = !aperto"
                ><Info class="h-3.5 w-3.5" aria-hidden="true" /></button>
            </TooltipTrigger>
            <TooltipContent :side="lato" class="space-y-1.5" data-testid="suggerimento">
                <p v-if="titolo" class="font-semibold">{{ titolo }}</p>
                <slot><p>{{ testo }}</p></slot>
            </TooltipContent>
        </Tooltip>
    </TooltipProvider>
</template>
