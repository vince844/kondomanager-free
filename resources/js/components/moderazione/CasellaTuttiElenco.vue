<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La casella «Seleziona tutti in questa pagina» degli elenchi dello studio (decisione 944): un quadrato alto come la
 * ricerca, alla sua sinistra nella card dei filtri. Vuota sceglie tutte le righe della pagina; con qualcosa di scelto
 * (il trattino, o la spunta se sono tutte) toglie la selezione. Resta anche con l'elenco vuoto, spenta, così la ricerca
 * non si sposta.
 */
import { computed } from 'vue';
import { Check, Minus } from 'lucide-vue-next';

const props = defineProps<{
    scelti: number;
    righe: number;
}>();

const emit = defineEmits<{
    (e: 'tutti'): void;
    (e: 'nessuno'): void;
}>();

const etichetta = computed(() => (props.scelti > 0 ? 'Togli la selezione' : 'Seleziona tutti in questa pagina'));

function alterna(): void {
    if (props.scelti > 0) emit('nessuno');
    else emit('tutti');
}
</script>

<template>
    <button
        type="button"
        data-scegli-tutti
        :disabled="righe === 0 && scelti === 0"
        :title="etichetta"
        :aria-label="etichetta"
        :aria-pressed="scelti > 0 ? 'true' : 'false'"
        class="inline-flex size-8 shrink-0 cursor-pointer items-center justify-center rounded-md border border-border bg-card transition-colors hover:bg-muted/70 disabled:cursor-not-allowed disabled:opacity-50"
        @click="alterna"
    >
        <span
            class="inline-flex size-4 shrink-0 items-center justify-center rounded border"
            :class="scelti > 0 ? 'border-foreground bg-foreground text-background' : 'border-border bg-card'"
        >
            <Check v-if="scelti > 0 && scelti === righe" class="size-3" aria-hidden="true" />
            <Minus v-else-if="scelti > 0" class="size-3" aria-hidden="true" />
        </span>
    </button>
</template>
