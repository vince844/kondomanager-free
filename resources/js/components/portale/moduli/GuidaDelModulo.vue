<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La guida a cassetto dei moduli che il condòmino con i permessi in più compila nel portale (decisione 1547 (3)): una per famiglia,
 * la comunicazione, l'evento, la segnalazione e il documento, nella forma delle altre guide del portale (`GuidaDellaSegnalazione.vue`).
 * Le voci sono quelle dei campi del modulo, ognuna con una riga e un caso. Il documento ha una voce per «Nuovo» (`privato`) e una
 * per «Modifica» (`sostituisci`): `modifica` sceglie quale.
 */
import { computed, type Component } from 'vue';
import { trans } from 'laravel-vue-i18n';
import { CalendarClock, CheckCircle2, Clock, FileText, FolderOpen, Lock, MapPin, PenLine, Repeat, Replace, Siren, Tags } from 'lucide-vue-next';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { type TonoDellaCasa, classiDelTonoDelDaFare } from '@/lib/portale/casa';

export type FamigliaDelModulo = 'comunicazione' | 'evento' | 'segnalazione' | 'documento';

const props = withDefaults(
    defineProps<{
        open: boolean;
        famiglia: FamigliaDelModulo;
        /** Il modulo di modifica: per il documento cambia una voce. */
        modifica?: boolean;
    }>(),
    { modifica: false },
);

const emit = defineEmits<{
    (e: 'update:open', valore: boolean): void;
}>();

type Voce = { chiave: string; tono: TonoDellaCasa; icona: Component };

const VOCI: Record<FamigliaDelModulo, ReadonlyArray<Voce>> = {
    comunicazione: [
        { chiave: 'oggetto', tono: 'informazione', icona: PenLine },
        { chiave: 'condomini', tono: 'assemblea', icona: MapPin },
        { chiave: 'privata', tono: 'attenzione', icona: Lock },
        { chiave: 'approvazione', tono: 'positivo', icona: Clock },
    ],
    evento: [
        { chiave: 'quando', tono: 'informazione', icona: CalendarClock },
        { chiave: 'ripete', tono: 'assemblea', icona: Repeat },
        { chiave: 'categoria', tono: 'attenzione', icona: Tags },
        { chiave: 'approvazione', tono: 'positivo', icona: Clock },
    ],
    segnalazione: [
        { chiave: 'testo', tono: 'informazione', icona: PenLine },
        { chiave: 'priorita', tono: 'attenzione', icona: Siren },
        { chiave: 'stato', tono: 'positivo', icona: CheckCircle2 },
        { chiave: 'privata', tono: 'assemblea', icona: Lock },
    ],
    documento: [
        { chiave: 'file', tono: 'informazione', icona: FileText },
        { chiave: 'nome', tono: 'assemblea', icona: PenLine },
        { chiave: 'cartelle', tono: 'positivo', icona: FolderOpen },
    ],
};

const voci = computed<ReadonlyArray<Voce>>(() => {
    if (props.famiglia !== 'documento') return VOCI[props.famiglia];

    return [
        ...VOCI.documento,
        props.modifica ? { chiave: 'sostituisci', tono: 'attenzione', icona: Replace } : { chiave: 'privato', tono: 'attenzione', icona: Lock },
    ];
});
</script>

<template>
    <Sheet :open="open" @update:open="emit('update:open', $event)">
        <SheetContent :data-guida="`modulo-${famiglia}`" class="w-full overflow-y-auto p-0 sm:max-w-[440px] [&>button]:hidden">
            <div class="px-6 py-5">
                <SheetHeader class="mb-4 p-0 text-left">
                    <div class="flex items-center justify-between gap-3">
                        <SheetTitle class="text-[17px] font-bold tracking-tight text-foreground">
                            {{ trans(`portale.guida.moduli.${famiglia}.titolo`) }}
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
                        {{ trans(`portale.guida.moduli.${famiglia}.descrizione`) }}
                    </SheetDescription>
                </SheetHeader>

                <div class="divide-y divide-border/60">
                    <div
                        v-for="voce in voci"
                        :key="voce.chiave"
                        :data-voce-guida="voce.chiave"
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
                                {{ trans(`portale.guida.moduli.${famiglia}.${voce.chiave}.titolo`) }}
                            </div>
                            <p class="mt-0.5 text-muted-foreground">
                                {{ trans(`portale.guida.moduli.${famiglia}.${voce.chiave}.testo`) }}
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </SheetContent>
    </Sheet>
</template>
