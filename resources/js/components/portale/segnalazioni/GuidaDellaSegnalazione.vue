<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import type { Component } from 'vue';
import { trans } from 'laravel-vue-i18n';
import { Camera, CheckCircle2, Clock, Gavel, MessageSquare } from 'lucide-vue-next';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { type TonoDellaCasa, classiDelTonoDelDaFare } from '@/lib/portale/casa';

defineProps<{
    open: boolean;
}>();

const emit = defineEmits<{
    (e: 'update:open', valore: boolean): void;
}>();

const VOCI: ReadonlyArray<{ chiave: string; tono: TonoDellaCasa; icona: Component }> = [
    { chiave: 'strada', tono: 'informazione', icona: Clock },
    { chiave: 'assemblea', tono: 'assemblea', icona: Gavel },
    { chiave: 'stato', tono: 'positivo', icona: CheckCircle2 },
    { chiave: 'commenti', tono: 'neutro', icona: MessageSquare },
    { chiave: 'foto', tono: 'attenzione', icona: Camera },
];
</script>

<template>
    <Sheet :open="open" @update:open="emit('update:open', $event)">
        <SheetContent data-guida="segnalazione" class="w-full overflow-y-auto p-0 sm:max-w-[440px] [&>button]:hidden">
            <div class="px-6 py-5">
                <SheetHeader class="mb-4 p-0 text-left">
                    <div class="flex items-center justify-between gap-3">
                        <SheetTitle class="text-[17px] font-bold tracking-tight text-foreground">
                            {{ trans('portale.guida.segnalazione.titolo') }}
                        </SheetTitle>
                        <button
                            type="button"
                            class="inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center rounded-lg border border-neutral-300 bg-card px-2.5 text-xs font-medium text-foreground shadow-2xs transition-colors hover:bg-muted/60 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700"
                            @click="emit('update:open', false)"
                        >
                            {{ trans('portale.guida.chiudi') }}
                        </button>
                    </div>
                    <SheetDescription class="mt-1.5 text-[13px] text-muted-foreground">
                        {{ trans('portale.guida.segnalazione.descrizione') }}
                    </SheetDescription>
                </SheetHeader>

                <div class="divide-y divide-border/60">
                    <div
                        v-for="voce in VOCI"
                        :key="voce.chiave"
                        class="flex items-start gap-3 py-3.5 first:pt-0 last:pb-0"
                    >
                        <div
                            :class="[
                                'flex size-7 shrink-0 items-center justify-center rounded-lg border',
                                classiDelTonoDelDaFare(voce.tono),
                            ]"
                        >
                            <component :is="voce.icona" class="size-3.5" />
                        </div>
                        <div class="min-w-0 flex-1 text-[13px]">
                            <div class="font-semibold text-foreground">
                                {{ trans(`portale.guida.segnalazione.${voce.chiave}.titolo`) }}
                            </div>
                            <p class="mt-0.5 text-muted-foreground">
                                {{ trans(`portale.guida.segnalazione.${voce.chiave}.testo`) }}
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </SheetContent>
    </Sheet>
</template>
