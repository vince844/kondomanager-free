<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/** I file scelti e non ancora salvati, in riquadri: due per riga al computer, uno al telefono (decisione 1461 (4)). */
import FileScelto from './FileScelto.vue';

withDefaults(defineProps<{ file: File[]; disabilitato?: boolean; togli?: string; etichetta?: string }>(), {
    disabilitato: false,
    togli: 'Togli',
    etichetta: undefined,
});

defineEmits<{ (e: 'togli', indice: number): void }>();
</script>

<template>
    <ul v-if="file.length > 0" data-file-scelti role="list" :aria-label="etichetta" class="grid grid-cols-1 gap-2 sm:grid-cols-2">
        <li v-for="(uno, indice) in file" :key="`${uno.name}-${uno.size}-${indice}`" class="min-w-0">
            <FileScelto :file="uno" :disabilitato="disabilitato" :togli="togli" @togli="$emit('togli', indice)" />
        </li>
    </ul>
</template>
