<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import { Check, ChevronDown, Search, X } from 'lucide-vue-next';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';

export interface OpzioneMultiSelect {
    value: string | number;
    label: string;
}

const props = withDefaults(
    defineProps<{
        modelValue: Array<string | number>;
        options: OpzioneMultiSelect[];
        id?: string;
        placeholder?: string;
        placeholderRicerca?: string;
        testoVuoto?: string;
        etichettaSingolare?: string;
        etichettaPlurale?: string;
        errore?: boolean;
        disabled?: boolean;
    }>(),
    {
        id: undefined,
        placeholder: 'Scegli…',
        placeholderRicerca: 'Cerca…',
        testoVuoto: 'Nessun risultato trovato',
        etichettaSingolare: 'persona selezionata',
        etichettaPlurale: 'persone selezionate',
        errore: false,
        disabled: false,
    },
);

const emit = defineEmits<{
    (e: 'update:modelValue', valori: Array<string | number>): void;
}>();

const aperto = ref(false);
const ricerca = ref('');
const campoRicercaRef = ref<HTMLInputElement | null>(null);

const selezionati = computed(() =>
    props.options.filter((opzione) =>
        props.modelValue.some((v) => String(v) === String(opzione.value)),
    ),
);

const opzioniFiltrate = computed(() => {
    const q = ricerca.value.trim().toLowerCase();
    if (!q) {
        return props.options;
    }

    return props.options.filter((opzione) => opzione.label.toLowerCase().includes(q));
});

watch(
    () => props.disabled,
    (disabilitato) => {
        if (disabilitato) {
            aperto.value = false;
        }
    },
);

watch(aperto, async (isOpen) => {
    if (isOpen && props.disabled) {
        aperto.value = false;
        return;
    }
    if (isOpen) {
        ricerca.value = '';
        await nextTick();
        campoRicercaRef.value?.focus();
    }
});

function isSelected(valore: string | number): boolean {
    return props.modelValue.some((v) => String(v) === String(valore));
}

function alterna(valore: string | number): void {
    if (isSelected(valore)) {
        emit(
            'update:modelValue',
            props.modelValue.filter((v) => String(v) !== String(valore)),
        );
    } else {
        emit('update:modelValue', [...props.modelValue, valore]);
    }
}

function rimuovi(valore: string | number): void {
    emit(
        'update:modelValue',
        props.modelValue.filter((v) => String(v) !== String(valore)),
    );
}

function svuota(): void {
    emit('update:modelValue', []);
    aperto.value = false;
}
</script>

<template>
    <div class="space-y-2">
        <Popover v-model:open="aperto">
            <PopoverTrigger as-child>
                <button
                    :id="id"
                    type="button"
                    data-menu-multi-filtro
                    :disabled="disabled"
                    :aria-expanded="aperto ? 'true' : 'false'"
                    class="flex h-9 w-full cursor-pointer items-center justify-between gap-1.5 rounded-lg border bg-card px-2.5 text-left text-[13px] transition-colors focus:border-foreground focus:outline-none disabled:cursor-not-allowed disabled:opacity-55"
                    :class="
                        errore
                            ? 'border-red-500 dark:border-red-400'
                            : aperto
                              ? 'border-foreground'
                              : 'border-border hover:border-border/80'
                    "
                >
                    <span
                        class="min-w-0 truncate"
                        :class="selezionati.length > 0 ? 'font-medium text-foreground' : 'font-normal text-muted-foreground'"
                    >
                        <template v-if="selezionati.length > 0">
                            {{ selezionati.length }}
                            {{ selezionati.length === 1 ? etichettaSingolare : etichettaPlurale }}
                        </template>
                        <template v-else>{{ placeholder }}</template>
                    </span>

                    <span class="inline-flex shrink-0 items-center gap-0.5 text-muted-foreground">
                        <span
                            v-if="selezionati.length > 0"
                            role="button"
                            tabindex="0"
                            data-menu-multi-azzera
                            title="Rimuovi tutti"
                            aria-label="Rimuovi tutti"
                            class="inline-flex size-[18px] items-center justify-center rounded hover:bg-muted hover:text-foreground"
                            @pointerdown.stop
                            @click.stop.prevent="svuota"
                            @keydown.enter.stop.prevent="svuota"
                            @keydown.space.stop.prevent="svuota"
                        >
                            <X class="size-3" aria-hidden="true" />
                        </span>
                        <ChevronDown
                            class="size-3.5 transition-transform duration-150"
                            :class="aperto ? 'rotate-180' : ''"
                            aria-hidden="true"
                        />
                    </span>
                </button>
            </PopoverTrigger>

            <PopoverContent
                align="start"
                :side-offset="4"
                class="w-[var(--reka-popover-trigger-width)] min-w-[220px] rounded-lg border border-border bg-card p-1 text-foreground shadow-md"
            >
                <div class="mb-1 border-b border-border/60 p-1 pb-1.5">
                    <div class="relative">
                        <Search
                            class="pointer-events-none absolute top-1/2 left-2 size-3.5 -translate-y-1/2 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <input
                            ref="campoRicercaRef"
                            v-model="ricerca"
                            type="search"
                            data-menu-multi-ricerca
                            :placeholder="placeholderRicerca"
                            :aria-label="placeholderRicerca"
                            class="h-7 w-full rounded-[5px] border border-border bg-background pr-2 pl-7 text-xs text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
                            @keydown.esc="aperto = false"
                        />
                    </div>
                </div>

                <div class="max-h-[210px] space-y-0.5 overflow-y-auto" role="listbox" aria-multiselectable="true">
                    <template v-if="opzioniFiltrate.length > 0">
                        <button
                            v-for="opzione in opzioniFiltrate"
                            :key="String(opzione.value)"
                            type="button"
                            role="option"
                            data-menu-multi-opzione
                            :aria-selected="isSelected(opzione.value) ? 'true' : 'false'"
                            class="flex w-full cursor-pointer items-center justify-between gap-2 rounded-md px-2 py-1.5 text-left text-[13px] transition-colors hover:bg-muted"
                            :class="isSelected(opzione.value) ? 'bg-muted font-semibold text-foreground' : 'font-normal text-foreground'"
                            @click="alterna(opzione.value)"
                        >
                            <span class="truncate">{{ opzione.label }}</span>
                            <Check v-if="isSelected(opzione.value)" class="size-3.5 shrink-0 text-foreground" aria-hidden="true" />
                        </button>
                    </template>
                    <div v-else class="px-2 py-2 text-center text-xs text-muted-foreground">
                        {{ testoVuoto }}
                    </div>
                </div>
            </PopoverContent>
        </Popover>

        <div v-if="selezionati.length > 0" class="flex flex-wrap gap-1.5" data-menu-multi-chip>
            <span
                v-for="item in selezionati"
                :key="String(item.value)"
                class="inline-flex items-center gap-1 rounded-md border border-border bg-muted/70 py-0.5 pr-1 pl-2 text-xs font-medium text-foreground"
            >
                <span class="max-w-[200px] truncate">{{ item.label }}</span>
                <button
                    type="button"
                    :aria-label="`Rimuovi ${item.label}`"
                    class="inline-flex size-4 cursor-pointer items-center justify-center rounded text-muted-foreground hover:bg-card hover:text-foreground"
                    @click="rimuovi(item.value)"
                >
                    <X class="size-3" aria-hidden="true" />
                </button>
            </span>
        </div>
    </div>
</template>
