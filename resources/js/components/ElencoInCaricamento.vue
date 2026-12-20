<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Un elenco mentre il server risponde a un filtro, una pagina o un ordinamento (`inCorso` e `caricamentoVisibile` di `useTabellaServer`).
 *
 * Appena parte la richiesta le righe restano ferme e non si cliccano. Se l'attesa si allunga, le righe spariscono e al loro posto compare
 * l'icona del caricamento (decisione 1345): lo spazio dell'elenco resta, così la pagina non salta e non torna in cima, e negli elenchi lunghi
 * l'icona resta a metà dello schermo. Una risposta veloce o già preparata non fa sparire niente.
 */
defineProps<{
    inCorso: boolean;
    visibile: boolean;
}>();
</script>

<template>
    <div class="relative" :class="visibile ? 'min-h-40' : ''" :aria-busy="inCorso || visibile ? 'true' : 'false'">
        <div
            class="transition-[opacity,visibility] duration-150"
            :class="[inCorso || visibile ? 'pointer-events-none' : '', visibile ? 'invisible opacity-0' : '']"
        >
            <slot />
        </div>
        <div v-if="visibile" data-icona-caricamento class="pointer-events-none absolute inset-0 z-10" role="status">
            <div class="sticky top-[40vh] flex flex-col items-center gap-3 py-12 text-muted-foreground">
                <span class="size-7 animate-spin rounded-full border-2 border-muted-foreground/20 border-t-foreground/70" aria-hidden="true" />
                <span class="text-sm">Carico l'elenco…</span>
            </div>
        </div>
    </div>
</template>
