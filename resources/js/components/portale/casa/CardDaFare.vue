<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { type Component, computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { CreditCard, FileCheck, Gavel, Megaphone } from 'lucide-vue-next';
import ImportoEuro from '@/components/portale/ImportoEuro.vue';
import { Badge } from '@/components/ui/badge';
import { classiDelBadge, classiDelTonoDelDaFare, statoDellaCosa, tonoDellaCosa } from '@/lib/portale/casa';
import type { CosaDaFare, TipoDaFare } from '@/types/portale';

const props = defineProps<{
    cosa: CosaDaFare;
}>();

const emit = defineEmits<{
    (e: 'promemoria', id: number): void;
}>();

const ICONE: Record<TipoDaFare, Component> = {
    rata: CreditCard,
    delega: Gavel,
    conferma: Megaphone,
    verbale: FileCheck,
};

const badgeStato = computed(() => statoDellaCosa(props.cosa));
const classiIcona = computed(() => classiDelTonoDelDaFare(tonoDellaCosa(props.cosa)));
const icona = computed(() => ICONE[props.cosa.tipo]);
const azioniOrdinate = computed(() => [
    ...props.cosa.azioni.filter((azione) => !azione.principale),
    ...props.cosa.azioni.filter((azione) => azione.principale),
]);

function classiPulsante(principale: boolean): string {
    const base =
        'inline-flex h-8 w-full items-center justify-center gap-2 rounded-lg border px-2.5 text-xs whitespace-nowrap shadow-2xs transition-colors cursor-pointer sm:h-7 sm:w-auto';

    if (principale) {
        return `${base} border-primary bg-primary font-semibold text-primary-foreground hover:bg-primary/90`;
    }

    return `${base} border-neutral-300 bg-card font-medium text-foreground hover:bg-muted/60 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700`;
}
</script>

<template>
    <div
        :data-da-fare="cosa.id"
        :data-tipo="cosa.tipo"
        class="flex h-full min-w-0 flex-col gap-2.5 rounded-xl border border-border bg-card px-4 py-3.5"
    >
        <div
            v-if="cosa.palazzo || badgeStato"
            data-testa
            class="flex min-w-0 items-center justify-between gap-2 text-xs text-muted-foreground"
        >
            <span
                v-if="cosa.palazzo"
                data-campo="palazzo"
                class="min-w-0 truncate font-medium text-slate-700 dark:text-neutral-300"
            >
                {{ cosa.palazzo }}
            </span>
            <Badge
                v-if="badgeStato"
                data-campo="stato"
                variant="outline"
                :class="[
                    'ml-auto shrink-0 rounded-md px-2 font-medium whitespace-nowrap tabular-nums',
                    classiDelBadge(badgeStato.tono),
                ]"
            >
                {{ badgeStato.testo }}
            </Badge>
        </div>

        <div class="flex items-start gap-3">
            <div :class="['flex size-[34px] shrink-0 items-center justify-center rounded-[9px] border', classiIcona]">
                <component :is="icona" class="size-4" />
            </div>
            <div class="min-w-0 flex-1">
                <h4 class="text-sm font-semibold text-foreground">
                    <span data-campo="titolo">{{ cosa.titolo }}</span>
                    <template v-if="cosa.importo !== null">
                        <span>, </span>
                        <span data-campo="importo"><ImportoEuro :centesimi="cosa.importo" /></span>
                    </template>
                </h4>
                <p data-campo="testo" class="mt-0.5 text-[13px] text-muted-foreground">{{ cosa.testo }}</p>
            </div>
        </div>

        <div class="mt-auto flex flex-col-reverse gap-2 sm:flex-row sm:flex-wrap sm:justify-end">
            <template v-for="(azione, indice) in azioniOrdinate" :key="indice">
                <Link
                    v-if="azione.href"
                    :href="azione.href"
                    data-azione-da-fare
                    :class="classiPulsante(azione.principale)"
                >
                    {{ trans(azione.etichetta) }}
                </Link>
                <button
                    v-else-if="azione.promemoria"
                    type="button"
                    data-azione-da-fare
                    :class="classiPulsante(azione.principale)"
                    @click="emit('promemoria', azione.promemoria.id)"
                >
                    {{ trans(azione.etichetta) }}
                </button>
            </template>
        </div>
    </div>
</template>
