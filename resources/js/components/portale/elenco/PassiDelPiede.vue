<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * I passi nel piede di una scheda del portale (tappa 14): «Inviata il 17/12 → Presa in carico → Risolta», «Inviata da … il 23/11 → Letta».
 * Il passo fatto ha il pallino verde, quello da fare il cerchio vuoto; la linea è verde quando il passo dopo è fatto.
 */
import {
    classeDellaLinea,
    classiDelPallinoDelPasso,
    classiDelTestoDelPasso,
    pezziDelPasso,
    type PassoDelPiede,
} from '@/lib/portale/elenco';

defineProps<{
    passi: PassoDelPiede[];
}>();
</script>

<template>
    <span data-passi class="inline-flex flex-wrap items-center gap-1.5">
        <template v-for="(passo, i) in passi" :key="passo.chiave">
            <span v-if="i > 0" aria-hidden="true" data-linea class="h-px w-5 shrink-0" :class="classeDellaLinea(passo)" />
            <span
                :data-passo="passo.chiave"
                :data-fatto="passo.fatto ? 'true' : 'false'"
                class="inline-flex items-center gap-1.5 sm:whitespace-nowrap"
                :class="classiDelTestoDelPasso(passo)"
            >
                <span class="size-2 shrink-0 rounded-full" :class="classiDelPallinoDelPasso(passo)" aria-hidden="true" />
                <span>
                    <template v-for="(pezzo, j) in pezziDelPasso(passo)" :key="j">
                        <strong v-if="pezzo.grassetto" class="font-semibold">{{ pezzo.testo }}</strong>
                        <template v-else>{{ pezzo.testo }}</template>
                    </template>
                </span>
            </span>
        </template>
    </span>
</template>
