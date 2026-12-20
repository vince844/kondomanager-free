<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La riga della selezione degli elenchi dello studio (decisioni 940, 943 e 944): con qualcosa di scelto prende il posto
 * della riga dei filtri, dentro la stessa card. A sinistra la casella di tutti, nello stesso punto in cui sta accanto alla
 * ricerca, poi quanti sono, le azioni (lo slot, che la pagina riempie con quelle che valgono) e «Togli la selezione».
 * La pagina la mostra solo quando `scelti > 0`; è alta come la riga dei filtri, così l'elenco non si sposta.
 */
import CasellaTuttiElenco from '@/components/moderazione/CasellaTuttiElenco.vue';

defineProps<{
    scelti: number;
    righe: number;
}>();

const emit = defineEmits<{
    (e: 'tutti'): void;
    (e: 'nessuno'): void;
}>();
</script>

<template>
    <div data-barra-blocco class="flex min-h-8 flex-wrap items-center gap-x-3 gap-y-2">
        <CasellaTuttiElenco :scelti="scelti" :righe="righe" @tutti="emit('tutti')" @nessuno="emit('nessuno')" />
        <span data-quanti-scelti class="text-xs font-medium whitespace-nowrap text-muted-foreground">
            {{ `${scelti} ${scelti === 1 ? 'selezionato' : 'selezionati'}` }}
        </span>
        <div class="flex flex-wrap items-center gap-2">
            <slot />
        </div>
        <button
            type="button"
            data-annulla-scelta
            class="ml-auto cursor-pointer text-xs font-medium whitespace-nowrap text-muted-foreground hover:text-foreground hover:underline"
            @click="emit('nessuno')"
        >
            Togli la selezione
        </button>
    </div>
</template>
