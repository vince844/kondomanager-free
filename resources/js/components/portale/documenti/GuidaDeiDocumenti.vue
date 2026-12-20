<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { type Component, computed } from 'vue';
import { trans } from 'laravel-vue-i18n';
import { Download, Folder, Search, Sparkles } from 'lucide-vue-next';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { type TonoDellaCasa, classiDelBadge } from '@/lib/portale/casa';

defineOptions({
    name: 'GuidaDeiDocumenti',
});

defineProps<{
    open: boolean;
}>();

const emit = defineEmits<{
    (e: 'update:open', valore: boolean): void;
}>();

interface VoceDellaGuida {
    chiave: string;
    tono: TonoDellaCasa;
    icona: Component;
    titolo: string;
    testo: string;
}

const voci = computed<ReadonlyArray<VoceDellaGuida>>(() => [
    {
        chiave: 'nuovi',
        tono: 'assemblea',
        icona: Sparkles,
        titolo: trans('portale.documenti.guida.nuovi.titolo'),
        testo: trans('portale.documenti.guida.nuovi.testo'),
    },
    {
        chiave: 'ricerca',
        tono: 'informazione',
        icona: Search,
        titolo: trans('portale.documenti.guida.ricerca.titolo'),
        testo: trans('portale.documenti.guida.ricerca.testo'),
    },
    {
        chiave: 'cartelle',
        tono: 'attenzione',
        icona: Folder,
        titolo: trans('portale.documenti.guida.cartelle.titolo'),
        testo: trans('portale.documenti.guida.cartelle.testo'),
    },
    {
        chiave: 'scarica',
        tono: 'positivo',
        icona: Download,
        titolo: trans('portale.documenti.guida.scarica.titolo'),
        testo: trans('portale.documenti.guida.scarica.testo'),
    },
]);
</script>

<template>
    <Sheet :open="open" @update:open="emit('update:open', $event)">
        <SheetContent data-guida="documenti" class="w-full overflow-y-auto p-0 sm:max-w-[440px] [&>button]:hidden">
            <div class="px-6 py-5">
                <SheetHeader class="mb-4 p-0 text-left">
                    <div class="flex items-center justify-between gap-3">
                        <SheetTitle class="text-[17px] font-bold tracking-tight text-foreground">
                            {{ trans('portale.documenti.guida.titolo') }}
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
                        {{ trans('portale.documenti.guida.descrizione') }}
                    </SheetDescription>
                </SheetHeader>

                <div class="divide-y divide-border/60">
                    <div
                        v-for="voce in voci"
                        :key="voce.chiave"
                        :data-voce="voce.chiave"
                        class="flex items-start gap-3 py-3.5 first:pt-0 last:pb-0"
                    >
                        <div :class="['flex size-7 shrink-0 items-center justify-center rounded-lg border', classiDelBadge(voce.tono)]">
                            <component :is="voce.icona" class="size-3.5" aria-hidden="true" />
                        </div>
                        <div class="min-w-0 flex-1 text-[13px]">
                            <div class="font-semibold text-foreground">{{ voce.titolo }}</div>
                            <p class="mt-0.5 text-muted-foreground">{{ voce.testo }}</p>
                        </div>
                    </div>
                </div>
            </div>
        </SheetContent>
    </Sheet>
</template>
