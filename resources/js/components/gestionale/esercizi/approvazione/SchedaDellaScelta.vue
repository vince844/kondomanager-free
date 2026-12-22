<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Una scelta di «Approva il …» (1.13.0-beta.3, tappa 5, ritocchi): una scheda con il radio nero, il nome in grassetto, la frase di ciò che fa (con i nomi e le
 * cifre veri) e, sotto, una riga grigia o altro (lo spazio `default`: il mini prospetto «prima e dopo», le due cifre di «Due importi»). La scheda scelta ha il
 * bordo nero. Una scelta che non si può fare è `spenta`: resta leggibile, con il perché nella frase, e non si sceglie. «Emettile adesso» non è una scheda di questo tipo: ha un pulsante al posto del radio, e sta nella carta delle rate mai emesse.
 */
defineProps<{
    nome: string;
    /** Ciò che la scelta fa. */
    frase?: string | null;
    /** La riga grigia sotto la frase. */
    nota?: string | null;
    attiva: boolean;
    /** Il nome del gruppo di radio: le schede della stessa carta lo condividono. */
    gruppo: string;
    valore: string;
    /** Non si può scegliere: la frase dice perché. */
    spenta?: boolean;
}>();
defineEmits<{ (e: 'scegli'): void }>();
</script>

<template>
    <label class="flex min-w-0 items-start gap-2.5 rounded-lg border bg-card p-3 text-left text-[13px] leading-snug transition-colors"
        :class="[attiva ? 'border-neutral-950 bg-muted/40 dark:border-white' : 'border-neutral-300 dark:border-border', spenta ? 'cursor-not-allowed bg-muted/50' : 'cursor-pointer hover:bg-muted/50']"
        :data-scelta="valore" :data-attiva="attiva ? 'si' : 'no'" :data-spenta="spenta ? 'si' : undefined">
        <input type="radio" :name="gruppo" :value="valore" :checked="attiva" :disabled="spenta" class="mt-0.5 shrink-0 accent-neutral-950 dark:accent-white" @change="$emit('scegli')" />
        <span class="min-w-0 flex-1">
            <span class="block font-semibold" :class="spenta ? 'text-muted-foreground' : 'text-foreground'">{{ nome }}</span>
            <span v-if="frase" class="mt-0.5 block text-xs break-words text-foreground" data-testid="frase-della-scelta">{{ frase }}</span>
            <span v-if="nota" class="mt-0.5 block text-xs break-words text-muted-foreground" data-testid="nota-della-scelta">{{ nota }}</span>
            <slot />
        </span>
    </label>
</template>
