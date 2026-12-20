<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->

<script setup lang="ts">
import type { Component } from 'vue';

/**
 * Il vuoto dentro una scheda del portale, com'è nelle schede della dashboard dello studio («Attività recenti», «Scadenze»):
 * un riquadro tratteggiato al centro della scheda, l'icona in un quadrato bianco, un titolo e una frase. Sotto, se la
 * pagina lo dà, il pulsante. È lo stesso vuoto in tutte le pagine del portale (decisione 1532): una pagina vuota lo mette dentro
 * la cornice bianca della scheda (`rounded-xl border bg-card`), come fa `VuotoDelPortale`. Il testo si può non dare (una ricerca
 * senza risultati dice tutto nel titolo).
 */

defineProps<{
    icona: Component;
    titolo: string;
    testo?: string | null;
}>();
</script>

<template>
    <div class="flex flex-1 p-4 sm:p-5">
        <div
            class="flex flex-1 flex-col items-center justify-center rounded-xl border border-dashed border-border bg-muted/20 px-6 py-9 text-center"
        >
            <div
                aria-hidden="true"
                class="flex size-11 items-center justify-center rounded-xl border border-border/80 bg-card text-muted-foreground shadow-2xs"
            >
                <component :is="icona" class="size-5" />
            </div>
            <p data-campo="titolo" class="mt-3.5 text-sm font-semibold text-foreground">{{ titolo }}</p>
            <p v-if="testo" data-campo="testo" class="mt-1 max-w-[420px] text-xs leading-relaxed text-muted-foreground">{{ testo }}</p>
            <div v-if="$slots.default" class="mt-4 flex flex-wrap justify-center gap-2">
                <slot />
            </div>
        </div>
    </div>
</template>
