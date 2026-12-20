<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Un riquadro della colonna di destra delle pagine di dettaglio, come «Stato e destinatari» e «Dettagli» dello studio (decisione 1533): il
 * titolo piccolo con una riga sotto, a destra del titolo `#accanto`, poi il contenuto. Le righe «etichetta valore» le mette la pagina,
 * col valore accanto all'etichetta come in tutto il portale (decisione 908), non in fondo alla riga come nello studio.
 */
defineOptions({ name: 'RiquadroLaterale' });

defineProps<{
    titolo: string;
    /** Il `data-riquadro` del riquadro. */
    riquadro: string;
}>();
</script>

<template>
    <section :data-riquadro="riquadro" class="min-w-0 space-y-3 rounded-xl border border-border bg-card p-4 shadow-2xs">
        <div class="flex items-center justify-between gap-2 border-b border-border/70 pb-2.5">
            <h2 class="text-sm font-semibold text-foreground">{{ titolo }}</h2>
            <slot name="accanto" />
        </div>
        <slot />
    </section>
</template>
