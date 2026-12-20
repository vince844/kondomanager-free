<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Il menu «Filtri» di un elenco: voci a gruppi, ognuna con la spunta e il numero accanto (decisione 926, fornitori).
 *
 * Il componente sceglie e basta: come si combinano le voci (in OR dentro il gruppo, in AND fra i gruppi) lo decide il
 * server, che riceve l'elenco delle voci accese. L'ordine che esce è quello dei gruppi, non quello dei clic, così
 * l'indirizzo della pagina resta lo stesso a parità di scelte.
 *
 * In fondo al menu può stare altro (lo slot `dopo`: le date «Dal» e «Al» di allegati e commenti, decisione 940). Chi lo
 * usa dice quanti filtri ci sono accesi (`altriAccesi`, contati nel numero accanto a «Filtri») e svuota i suoi su
 * `pulisci`, che parte con «Pulisci».
 */
import { computed, ref } from 'vue';
import { Check, ChevronDown, ListFilter } from 'lucide-vue-next';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';

export interface VoceFiltroAGruppi {
    valore: string;
    etichetta: string;
    numero?: number | null;
}

export interface GruppoFiltri {
    chiave: string;
    titolo: string;
    voci: VoceFiltroAGruppi[];
}

const props = withDefaults(
    defineProps<{
        gruppi: GruppoFiltri[];
        modelValue: string[];
        etichetta?: string;
        ariaLabel?: string;
        altriAccesi?: number;
    }>(),
    {
        etichetta: 'Filtri',
        ariaLabel: 'Altri filtri',
        altriAccesi: 0,
    },
);

const emit = defineEmits<{
    (e: 'update:modelValue', valore: string[]): void;
    (e: 'pulisci'): void;
}>();

const slots = defineSlots<{ dopo?: () => unknown }>();

const aperto = ref(false);
const ordine = computed(() => props.gruppi.flatMap((g) => g.voci.map((v) => v.valore)));
const accese = computed(() => props.modelValue.filter((v) => ordine.value.includes(v)));
const quanti = computed(() => accese.value.length + props.altriAccesi);

function alterna(valore: string): void {
    const prossime = accese.value.includes(valore)
        ? accese.value.filter((v) => v !== valore)
        : [...accese.value, valore];
    emit('update:modelValue', ordine.value.filter((v) => prossime.includes(v)));
}

function pulisci(): void {
    aperto.value = false;
    if (accese.value.length > 0) emit('update:modelValue', []);
    if (props.altriAccesi > 0) emit('pulisci');
}
</script>

<template>
    <Popover v-model:open="aperto">
        <PopoverTrigger as-child>
            <button
                type="button"
                data-menu-filtri
                :aria-label="ariaLabel"
                :aria-expanded="aperto ? 'true' : 'false'"
                class="flex h-8 w-full cursor-pointer items-center justify-between gap-1.5 rounded-md border bg-card px-2.5 text-left text-[13px] transition-colors focus:border-foreground focus:outline-none sm:w-auto"
                :class="aperto ? 'border-foreground' : 'border-border hover:border-border/80'"
            >
                <span
                    class="inline-flex min-w-0 items-center gap-1.5"
                    :class="quanti > 0 ? 'font-medium text-foreground' : 'font-normal text-muted-foreground'"
                >
                    <ListFilter class="size-3.5 shrink-0" aria-hidden="true" />
                    <span>{{ etichetta }}</span>
                    <span
                        v-if="quanti > 0"
                        data-filtri-accesi
                        class="inline-flex h-[18px] min-w-[18px] items-center justify-center rounded-md bg-neutral-950 px-1 text-[11px] font-semibold text-white tabular-nums dark:bg-white dark:text-neutral-950"
                    >
                        {{ quanti }}
                    </span>
                </span>
                <ChevronDown
                    class="size-3.5 shrink-0 text-muted-foreground transition-transform duration-150"
                    :class="aperto ? 'rotate-180' : ''"
                    aria-hidden="true"
                />
            </button>
        </PopoverTrigger>
        <PopoverContent align="start" class="w-72 p-0">
            <div class="max-h-[350px] overflow-y-auto p-1">
                <template v-for="(gruppo, indice) in gruppi" :key="gruppo.chiave">
                    <div v-if="indice > 0" class="my-1 h-px bg-border" />
                    <p class="px-2 pt-1.5 pb-1 text-xs font-semibold text-muted-foreground">{{ gruppo.titolo }}</p>
                    <button
                        v-for="voce in gruppo.voci"
                        :key="voce.valore"
                        type="button"
                        :data-voce-filtro="voce.valore"
                        :aria-pressed="accese.includes(voce.valore) ? 'true' : 'false'"
                        class="flex w-full cursor-pointer items-center gap-2 rounded-md px-2 py-1.5 text-left text-xs transition-colors hover:bg-muted"
                        @click="alterna(voce.valore)"
                    >
                        <span
                            class="inline-flex size-4 shrink-0 items-center justify-center rounded border"
                            :class="
                                accese.includes(voce.valore)
                                    ? 'border-neutral-950 bg-neutral-950 text-white dark:border-white dark:bg-white dark:text-neutral-950'
                                    : 'border-border bg-card'
                            "
                        >
                            <Check v-if="accese.includes(voce.valore)" class="size-3" aria-hidden="true" />
                        </span>
                        <span class="min-w-0 flex-1 truncate text-foreground">{{ voce.etichetta }}</span>
                        <span
                            v-if="voce.numero !== null && voce.numero !== undefined"
                            class="shrink-0 tabular-nums text-muted-foreground"
                        >
                            {{ voce.numero }}
                        </span>
                    </button>
                </template>
                <template v-if="slots.dopo">
                    <div v-if="gruppi.length > 0" class="my-1 h-px bg-border" />
                    <slot name="dopo" />
                </template>
            </div>
            <div
                v-if="quanti > 0"
                class="flex items-center justify-end border-t border-border px-2.5 py-1.5 text-xs text-muted-foreground"
            >
                <button type="button" data-pulisci-filtri class="cursor-pointer font-medium text-foreground hover:underline" @click="pulisci">
                    Pulisci
                </button>
            </div>
        </PopoverContent>
    </Popover>
</template>
