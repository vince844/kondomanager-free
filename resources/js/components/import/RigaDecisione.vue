<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Una cosa da decidere nella schermata di conferma: che cos'è, perché lo chiedo, e le scelte una accanto all'altra. Quella presa diventa
 * nera, e per cambiare idea si preme l'altra.
 */
import type { Component } from 'vue';
import { Check } from 'lucide-vue-next';

defineProps<{
    nome: string;
    perche?: string;
    /** Le scelte; vuoto quando non c'è niente da scegliere (manca un permesso). */
    scelte: { valore: string; testo: string }[];
    /** La scelta presa, o niente se è ancora da prendere. */
    decisa?: string;
    icona?: Component;
    /** Che cos'è, per chi non vede l'icona: «condominio», «persona». */
    tipo?: string;
}>();

const emit = defineEmits<{ (e: 'scegli', valore: string): void }>();
</script>

<template>
    <div class="flex flex-col gap-2 px-3.5 py-2.5 sm:flex-row sm:items-center sm:gap-4" data-decisione :data-decisa="decisa ?? ''">
        <div class="flex min-w-0 flex-1 items-start gap-2.5 text-[13px] leading-snug">
            <component :is="icona" v-if="icona" class="mt-0.5 size-4 shrink-0 text-muted-foreground" role="img" :aria-label="tipo" />
            <div class="min-w-0 flex-1 break-words">
                <p class="flex flex-wrap items-center gap-x-2 gap-y-0.5">
                    <span class="font-semibold text-foreground">{{ nome }}</span>
                    <span v-if="perche" class="text-muted-foreground">{{ perche }}</span>
                </p>
                <slot />
            </div>
        </div>

        <div
            v-if="scelte.length"
            class="inline-flex shrink-0 self-start rounded-lg border border-neutral-300 bg-card p-0.5 shadow-2xs sm:self-auto dark:border-neutral-700 dark:bg-neutral-800"
            role="group"
            :aria-label="`Che cosa fare con ${nome}`"
        >
            <template v-for="(s, i) in scelte" :key="s.valore">
                <span v-if="i && !decisa" class="my-1.5 w-px bg-neutral-300 dark:bg-border" aria-hidden="true" />
                <button
                    type="button"
                    :aria-pressed="decisa === s.valore ? 'true' : 'false'"
                    class="inline-flex h-[26px] cursor-pointer items-center gap-1 rounded-md px-2.5 text-xs font-semibold whitespace-nowrap transition-colors"
                    :class="decisa === s.valore
                        ? 'bg-neutral-950 text-white dark:bg-white dark:text-neutral-950'
                        : decisa ? 'text-muted-foreground hover:bg-muted/70 hover:text-foreground' : 'text-foreground hover:bg-muted/70'"
                    @click="decisa !== s.valore && emit('scegli', s.valore)"
                >
                    <Check v-if="decisa === s.valore" class="size-3 shrink-0" aria-hidden="true" />{{ s.testo }}
                </button>
            </template>
        </div>
    </div>
</template>
