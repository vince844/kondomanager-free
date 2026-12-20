<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Un riquadro dei moduli del condòmino nel portale, come quelli dei moduli dello studio: il titolo in testa, sopra una riga,
 * con a destra una nota corta («Campi obbligatori *», «2/5 file»), e sotto i campi.
 */
defineProps<{
    titolo: string;
    nota?: string;
}>();
</script>

<template>
    <section class="rounded-xl border border-border bg-card shadow-2xs">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-border/70 px-4 py-3 md:px-5">
            <h2 class="text-sm font-semibold text-foreground">{{ titolo }}</h2>
            <span v-if="nota" class="text-xs text-muted-foreground tabular-nums">{{ nota }}</span>
        </div>

        <div class="space-y-4 p-4 md:p-5">
            <slot />
        </div>
    </section>
</template>
