<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Due o più scelte una accanto all'altra, una sola accesa: «Elenco | Calendario», «Mese | Settimana | Giorno». Alta come i pulsanti della pagina (30 px).
 * Con `iconeAlTelefono` sul telefono resta la sola icona, con il nome per chi legge con la voce.
 */
import type { Component } from 'vue';

export interface VoceSegmentata {
    chiave: string;
    etichetta: string;
    icona?: Component;
}

const props = defineProps<{
    voci: VoceSegmentata[];
    attiva: string;
    ariaLabel: string;
    iconeAlTelefono?: boolean;
}>();

const emit = defineEmits<{ (e: 'scegli', chiave: string): void }>();

function scegli(chiave: string): void {
    if (chiave !== props.attiva) emit('scegli', chiave);
}
</script>

<template>
    <div role="group" :aria-label="ariaLabel" class="inline-flex h-[30px] shrink-0 items-center gap-0.5 rounded-lg border border-neutral-300 bg-card p-[3px] shadow-2xs dark:border-neutral-700 dark:bg-neutral-800">
        <button
            v-for="voce in voci"
            :key="voce.chiave"
            type="button"
            :data-scelta="voce.chiave"
            :aria-pressed="voce.chiave === attiva ? 'true' : 'false'"
            :aria-label="voce.etichetta"
            class="inline-flex h-full cursor-pointer items-center justify-center gap-1.5 rounded-md px-2.5 text-xs whitespace-nowrap transition-colors"
            :class="
                voce.chiave === attiva
                    ? 'bg-neutral-950 font-semibold text-white dark:bg-white dark:text-neutral-950'
                    : 'font-medium text-muted-foreground hover:bg-muted hover:text-foreground'
            "
            @click="scegli(voce.chiave)"
        >
            <component :is="voce.icona" v-if="voce.icona" class="size-3.5 shrink-0" aria-hidden="true" />
            <span :class="iconeAlTelefono && voce.icona ? 'hidden sm:inline' : ''">{{ voce.etichetta }}</span>
        </button>
    </div>
</template>
