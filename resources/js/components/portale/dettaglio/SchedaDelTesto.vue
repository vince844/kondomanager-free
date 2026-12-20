<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La prima scheda della pagina di dettaglio, come nello studio (decisione 1533): il titolo dentro la scheda, sotto la riga di chi e
 * quando (`#sottotitolo`), a destra i badge (`#badge`), una riga, poi il testo (slot) e in fondo ciò che segue il testo (`#sotto`: la conferma
 * della lettura).
 */
defineOptions({ name: 'SchedaDelTesto' });

defineProps<{
    titolo: string;
}>();
</script>

<template>
    <section data-riquadro="testo" class="min-w-0 rounded-xl border border-border bg-card p-4 shadow-2xs md:p-5">
        <div class="mb-4 border-b border-border/70 pb-4">
            <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between sm:gap-3">
                <div class="min-w-0 flex-1">
                    <h1 data-campo="titolo" class="text-lg leading-snug font-semibold tracking-tight text-foreground md:text-[19px]">
                        {{ titolo }}
                    </h1>
                    <div
                        v-if="$slots.sottotitolo"
                        data-campo="meta"
                        class="mt-1.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs leading-relaxed text-muted-foreground md:text-[13px]"
                    >
                        <slot name="sottotitolo" />
                    </div>
                </div>
                <div v-if="$slots.badge" class="flex shrink-0 flex-wrap items-center gap-1.5 sm:pt-0.5">
                    <slot name="badge" />
                </div>
            </div>
        </div>

        <slot />

        <slot name="sotto" />
    </section>
</template>
