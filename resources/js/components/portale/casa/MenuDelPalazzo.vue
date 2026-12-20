<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->

<script setup lang="ts">
import { computed, ref } from 'vue';
import { trans } from 'laravel-vue-i18n';
import { ChevronDown } from 'lucide-vue-next';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import type { PalazzoDelPortale } from '@/types/portale';

/**
 * Il menu del palazzo nella riga in alto della Casa, quando la persona ha più palazzi (decisione 1526, forma R1): un pulsante
 * bianco alto come i pulsanti accanto (32 px al telefono, 30 sul computer) col nome del palazzo scelto, come il menu dei condomini della dashboard dello studio, accanto a «Guida».
 * Nel menu i palazzi, ognuno con la qualifica sotto; quello scelto è scritto nel pulsante, senza spunta (decisione 1459).
 * Sul telefono il pulsante prende tutta la riga. Al passaggio del mouse (o col fuoco della tastiera) su un altro palazzo il menu
 * dice `prepara`: la Casa lo precarica con Inertia, e al clic la pagina cambia senza attesa.
 */

const props = defineProps<{
    palazzi: PalazzoDelPortale[];
    scelto: number | null;
}>();

const emit = defineEmits<{
    (e: 'scelto', id: number): void;
    (e: 'prepara', id: number): void;
}>();

const aperto = ref(false);

const nomeScelto = computed(() => props.palazzi.find((palazzo) => palazzo.id === props.scelto)?.nome ?? props.palazzi[0]?.nome ?? '');

function primaMaiuscola(testo: string | null | undefined): string {
    return testo ? testo.charAt(0).toUpperCase() + testo.slice(1) : '';
}

function prepara(id: number): void {
    if (id !== props.scelto) {
        emit('prepara', id);
    }
}

function scegli(id: number): void {
    aperto.value = false;
    if (id !== props.scelto) {
        emit('scelto', id);
    }
}
</script>

<template>
    <DropdownMenu v-model:open="aperto">
        <DropdownMenuTrigger as-child>
            <button
                type="button"
                data-azione="scegli-palazzo"
                class="border-neutral-300 bg-card text-foreground hover:bg-muted/60 focus-visible:ring-ring/50 inline-flex h-8 w-full min-w-0 cursor-pointer items-center justify-between gap-2 rounded-lg border px-3 text-[13px] font-medium shadow-2xs transition-colors focus-visible:ring-2 focus-visible:outline-none sm:h-[30px] sm:w-[240px] dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700"
            >
                <!-- Il nome visibile è nel nome del pulsante (WCAG 2.5.3): chi non vede lo schermo sente «Scegli il palazzo: Via roma». -->
                <span class="sr-only">{{ trans('portale.casa.intestazione.scegli_palazzo') }}: </span>
                <span data-campo="nome-palazzo" class="truncate">{{ nomeScelto }}</span>
                <ChevronDown class="size-4 shrink-0 opacity-50" aria-hidden="true" />
            </button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end" class="w-[var(--reka-dropdown-menu-trigger-width)] min-w-[240px] p-1">
            <!-- Il contenuto del menu non passa gli attributi: il segno per le prove sta qui dentro. -->
            <div data-menu-palazzi>
                <DropdownMenuItem v-for="palazzo in palazzi" :key="palazzo.id" as-child>
                    <button
                        type="button"
                        :data-palazzo="palazzo.id"
                        :aria-current="palazzo.id === scelto ? 'true' : undefined"
                        class="flex w-full cursor-pointer flex-col items-start gap-0.5 rounded-md px-2.5 py-2 text-left"
                        @pointerenter="prepara(palazzo.id)"
                        @focus="prepara(palazzo.id)"
                        @click="scegli(palazzo.id)"
                    >
                        <span
                            class="text-foreground max-w-full truncate text-[13px]"
                            :class="palazzo.id === scelto ? 'font-semibold' : 'font-medium'"
                        >
                            {{ palazzo.nome }}
                        </span>
                        <span v-if="palazzo.qualifica" class="text-muted-foreground text-xs">{{ primaMaiuscola(palazzo.qualifica) }}</span>
                    </button>
                </DropdownMenuItem>
            </div>
        </DropdownMenuContent>
    </DropdownMenu>
</template>
