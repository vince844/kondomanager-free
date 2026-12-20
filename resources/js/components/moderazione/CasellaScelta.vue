<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La casella che sceglie una card per le azioni in blocco (decisioni 940 e 943): la stessa delle card di allegati e
 * commenti, qui una volta sola per le card di anagrafiche e segnalazioni.
 */
import { Check } from 'lucide-vue-next';

defineProps<{
    scelto: boolean;
    etichetta: string;
}>();

const emit = defineEmits<{
    (e: 'scegli'): void;
}>();
</script>

<template>
    <button
        type="button"
        data-scegli
        :aria-pressed="scelto ? 'true' : 'false'"
        :aria-label="`Seleziona ${etichetta}`"
        class="inline-flex size-4 shrink-0 cursor-pointer items-center justify-center rounded border"
        :class="scelto ? 'border-foreground bg-foreground text-background' : 'border-border bg-card'"
        @click="emit('scegli')"
    >
        <Check v-if="scelto" class="size-3" aria-hidden="true" />
    </button>
</template>
