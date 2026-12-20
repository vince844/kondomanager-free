<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Le linguette della seconda scheda delle pagine di dettaglio, come «Commenti | Allegati» dello studio (decisione 1533): una barra con le
 * linguette e il loro numero, la scelta senza ricaricare. Le parti sotto le mostra la pagina, con `v-show`: il commento a metà resta.
 */
import { trans } from 'laravel-vue-i18n';
import type { Component } from 'vue';

defineOptions({ name: 'LinguetteDellaScheda' });

interface Linguetta {
    chiave: string;
    testo: string;
    icona: Component;
    numero?: number | null;
}

defineProps<{
    linguette: Linguetta[];
    attiva: string;
}>();

defineEmits<{ 'update:attiva': [chiave: string] }>();
</script>

<template>
    <div class="flex flex-wrap items-center justify-between gap-2.5 border-b border-border/70 px-4 py-3 md:px-5">
        <div
            role="tablist"
            :aria-label="trans('portale.dettaglio.sezioni')"
            class="inline-flex max-w-full items-center gap-0.5 overflow-x-auto rounded-[10px] border border-border bg-muted/40 p-1"
        >
            <button
                v-for="linguetta in linguette"
                :key="linguetta.chiave"
                type="button"
                role="tab"
                :data-linguetta="linguetta.chiave"
                :aria-selected="attiva === linguetta.chiave ? 'true' : 'false'"
                :class="[
                    'inline-flex h-[30px] cursor-pointer items-center gap-1.5 rounded-[7px] px-3 text-[13px] whitespace-nowrap transition-colors',
                    attiva === linguetta.chiave
                        ? 'bg-neutral-950 font-semibold text-white shadow-2xs dark:bg-white dark:text-neutral-950'
                        : 'font-medium text-muted-foreground hover:text-foreground',
                ]"
                @click="$emit('update:attiva', linguetta.chiave)"
            >
                <component :is="linguetta.icona" class="size-3.5 shrink-0" aria-hidden="true" />
                <span>{{ linguetta.testo }}</span>
                <span v-if="linguetta.numero !== undefined && linguetta.numero !== null" data-numero class="text-xs tabular-nums opacity-75">
                    {{ linguetta.numero }}
                </span>
            </button>
        </div>
        <slot name="azioni" />
    </div>
</template>
