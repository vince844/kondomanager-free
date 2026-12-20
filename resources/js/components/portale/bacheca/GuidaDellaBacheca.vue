<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';
import { CheckCircle2, Eye, Lock, Mail, Megaphone, MessageSquare, Paperclip, Pin } from 'lucide-vue-next';
import { type Component, computed } from 'vue';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { type TonoDellaCasa, classiDelBadge } from '@/lib/portale/casa';

defineOptions({
    name: 'GuidaDellaBacheca',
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
        chiave: 'bacheca',
        tono: 'informazione',
        icona: Megaphone,
        titolo: trans('portale.guida.bacheca.bacheca.titolo'),
        testo: trans('portale.guida.bacheca.bacheca.testo'),
    },
    {
        chiave: 'in_evidenza',
        tono: 'attenzione',
        icona: Pin,
        titolo: trans('portale.guida.bacheca.in_evidenza.titolo'),
        testo: trans('portale.guida.bacheca.in_evidenza.testo'),
    },
    {
        chiave: 'conferma',
        tono: 'positivo',
        icona: CheckCircle2,
        titolo: trans('portale.guida.bacheca.conferma.titolo'),
        testo: trans('portale.guida.bacheca.conferma.testo'),
    },
    {
        chiave: 'solo_per_te',
        tono: 'assemblea',
        icona: Lock,
        titolo: trans('portale.guida.bacheca.solo_per_te.titolo'),
        testo: trans('portale.guida.bacheca.solo_per_te.testo'),
    },
    {
        chiave: 'commenti',
        tono: 'informazione',
        icona: MessageSquare,
        titolo: trans('portale.guida.bacheca.commenti.titolo'),
        testo: trans('portale.guida.bacheca.commenti.testo'),
    },
    {
        chiave: 'allegati',
        tono: 'neutro',
        icona: Paperclip,
        titolo: trans('portale.guida.bacheca.allegati.titolo'),
        testo: trans('portale.guida.bacheca.allegati.testo'),
    },
    {
        chiave: 'email',
        tono: 'attenzione',
        icona: Mail,
        titolo: trans('portale.guida.bacheca.email.titolo'),
        testo: trans('portale.guida.bacheca.email.testo'),
    },
    {
        chiave: 'aperture',
        tono: 'neutro',
        icona: Eye,
        titolo: trans('portale.guida.bacheca.aperture.titolo'),
        testo: trans('portale.guida.bacheca.aperture.testo'),
    },
]);
</script>

<template>
    <Sheet :open="open" @update:open="emit('update:open', $event)">
        <SheetContent data-guida="bacheca" class="w-full overflow-y-auto p-0 sm:max-w-[440px] [&>button]:hidden">
            <div class="px-6 py-5">
                <SheetHeader class="mb-4 p-0 text-left">
                    <div class="flex items-center justify-between gap-3">
                        <SheetTitle class="text-foreground text-[17px] font-bold tracking-tight">
                            {{ trans('portale.guida.bacheca.titolo') }}
                        </SheetTitle>
                        <button
                            type="button"
                            class="border-neutral-300 bg-card text-foreground hover:bg-muted/60 inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center rounded-lg border px-2.5 text-xs font-medium shadow-2xs transition-colors dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700"
                            @click="emit('update:open', false)"
                        >
                            {{ trans('portale.guida.chiudi') }}
                        </button>
                    </div>
                    <SheetDescription class="text-muted-foreground mt-1.5 text-[13px]">
                        {{ trans('portale.guida.bacheca.descrizione') }}
                    </SheetDescription>
                </SheetHeader>

                <div class="divide-border/60 divide-y">
                    <div v-for="voce in voci" :key="voce.chiave" :data-voce="voce.chiave" class="flex items-start gap-3 py-3.5 first:pt-0 last:pb-0">
                        <div :class="['flex size-7 shrink-0 items-center justify-center rounded-lg border', classiDelBadge(voce.tono)]">
                            <component :is="voce.icona" class="size-3.5" aria-hidden="true" />
                        </div>
                        <div class="min-w-0 flex-1 text-[13px]">
                            <div class="text-foreground font-semibold">
                                {{ voce.titolo }}
                            </div>
                            <p class="text-muted-foreground mt-0.5">
                                {{ voce.testo }}
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </SheetContent>
    </Sheet>
</template>
