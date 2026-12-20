<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { BookOpen } from 'lucide-vue-next';
import { trans } from 'laravel-vue-i18n';

defineProps<{
    titolo: string;
    sottotitolo?: string | null;
    compatta?: boolean;
    senzaGuida?: boolean;
}>();

const emit = defineEmits<{
    (e: 'guida'): void;
}>();
</script>

<template>
    <div data-intestazione class="flex flex-col justify-between gap-3 md:flex-row md:items-center">
        <div :class="compatta ? 'sr-only' : 'min-w-0'">
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5">
                <h1 data-campo="titolo" class="text-xl leading-tight font-semibold tracking-tight text-foreground">
                    {{ titolo }}
                </h1>
                <slot name="accanto-al-titolo" />
            </div>
            <p v-if="sottotitolo" class="mt-0.5 max-w-2xl text-[13px] text-slate-500 dark:text-neutral-400">
                {{ sottotitolo }}
            </p>
        </div>

        <div class="flex w-full shrink-0 flex-wrap items-center justify-end gap-2 md:w-auto md:flex-nowrap" :class="{ 'md:ml-auto': compatta }">
            <slot name="pulsanti" />
            <button
                v-if="!senzaGuida"
                type="button"
                data-azione="guida"
                class="inline-flex h-8 cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-2.5 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 md:h-[30px] dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
                @click="emit('guida')"
            >
                <BookOpen class="size-3.5 shrink-0" aria-hidden="true" />
                <span>{{ trans('portale.guida.pulsante') }}</span>
            </button>
        </div>
    </div>
</template>
