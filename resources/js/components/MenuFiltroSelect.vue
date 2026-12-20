<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import { Check, ChevronDown, Search, X } from 'lucide-vue-next';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';

export interface OpzioneFiltroSelect {
    value: string;
    label: string;
    dot?: string;
    // Una parola a destra della voce, in grigio (per esempio «c'è già 1» nella finestra delle azioni in blocco).
    nota?: string;
}

const props = withDefaults(
    defineProps<{
        modelValue: string | null;
        options: OpzioneFiltroSelect[];
        id?: string;
        placeholder?: string;
        searchable?: boolean;
        clearable?: boolean;
        loading?: boolean;
        compatto?: boolean;
        altezzaMedia?: boolean;
        errore?: boolean;
        testoVuoto?: string;
        placeholderRicerca?: string;
        /**
         * Il nome del menu per il lettore di schermo. Senza, il nome viene dall'etichetta del campo (`<Label for>` sull'`id`)
         * o dal testo che si vede; mai dal segnaposto, che resterebbe il nome anche dopo la scelta (Coda 1075). Un menu
         * senza etichetta e con «Azzera» va nominato qui, perché il nome letto dal testo prenderebbe anche «Azzera selezione».
         */
        ariaLabel?: string;
        /** Il menu si vede ma non si apre (per esempio mentre si salva, o a chi non può cambiare la scelta). */
        disabled?: boolean;
    }>(),
    {
        id: undefined,
        placeholder: 'Scegli…',
        searchable: true,
        clearable: true,
        loading: false,
        compatto: false,
        altezzaMedia: false,
        errore: false,
        testoVuoto: 'Nessuna opzione trovata',
        placeholderRicerca: 'Cerca…',
        ariaLabel: undefined,
        disabled: false,
    },
);

const emit = defineEmits<{
    (e: 'update:modelValue', valore: string | null): void;
    (e: 'open'): void;
}>();

const aperto = ref(false);
const ricerca = ref('');
const campoRicercaRef = ref<HTMLInputElement | null>(null);
const elencoRef = ref<HTMLElement | null>(null);

const opzioneSelezionata = computed(() =>
    props.options.find((opzione) => String(opzione.value) === String(props.modelValue ?? '')) ?? null,
);

const opzioniFiltrate = computed(() => {
    const q = props.searchable ? ricerca.value.trim().toLowerCase() : '';
    if (!q) {
        return props.options;
    }

    return props.options.filter((opzione) => opzione.label.toLowerCase().includes(q));
});

// All'apertura la voce scelta si vede senza scorrere (l'anno nel calendario di `CampoGiorno`, decisione 1050 (5)), poi il cursore va nella ricerca.
watch(aperto, async (isOpen) => {
    if (isOpen) {
        ricerca.value = '';
        emit('open');
        await nextTick();
        elencoRef.value?.querySelector<HTMLElement>('[aria-selected="true"]')?.scrollIntoView?.({ block: 'nearest' });
        if (props.searchable) {
            campoRicercaRef.value?.focus();
        }
    }
});

function scegli(valore: string): void {
    emit('update:modelValue', valore);
    aperto.value = false;
}

function azzera(): void {
    emit('update:modelValue', null);
    aperto.value = false;
}
</script>

<template>
    <Popover v-model:open="aperto">
        <PopoverTrigger as-child>
            <button
                :id="id"
                type="button"
                data-menu-filtro
                :disabled="disabled"
                :aria-label="ariaLabel"
                :aria-expanded="aperto ? 'true' : 'false'"
                class="flex w-full cursor-pointer items-center justify-between gap-1.5 border bg-card px-2.5 text-left transition-colors focus:border-foreground focus:outline-none disabled:cursor-not-allowed disabled:opacity-60"
                :class="[
                    altezzaMedia ? 'h-9 rounded-lg' : 'h-8 rounded-md',
                    compatto ? 'text-xs' : 'text-[13px]',
                    errore
                        ? 'border-red-500 dark:border-red-400'
                        : aperto
                          ? 'border-foreground'
                          : 'border-border hover:border-border/80',
                ]"
            >
                <span
                    class="inline-flex min-w-0 items-center gap-2 truncate"
                    :class="opzioneSelezionata ? 'font-medium text-foreground' : 'font-normal text-muted-foreground'"
                >
                    <span
                        v-if="opzioneSelezionata?.dot"
                        class="size-2 shrink-0 rounded-full"
                        :class="opzioneSelezionata.dot"
                        aria-hidden="true"
                    />
                    <span class="truncate">{{ opzioneSelezionata ? opzioneSelezionata.label : placeholder }}</span>
                </span>

                <span class="inline-flex shrink-0 items-center gap-0.5 text-muted-foreground">
                    <span
                        v-if="clearable && opzioneSelezionata"
                        role="button"
                        tabindex="0"
                        data-menu-filtro-azzera
                        title="Azzera"
                        aria-label="Azzera selezione"
                        class="inline-flex size-[18px] items-center justify-center rounded hover:bg-muted hover:text-foreground"
                        @pointerdown.stop
                        @click.stop.prevent="azzera"
                        @keydown.enter.stop.prevent="azzera"
                        @keydown.space.stop.prevent="azzera"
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
            class="w-[var(--reka-popover-trigger-width)] min-w-[200px] rounded-lg border border-border bg-card p-1 text-foreground shadow-md"
        >
            <div v-if="searchable" class="mb-1 border-b border-border/60 p-1 pb-1.5">
                <div class="relative">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-2 size-3.5 -translate-y-1/2 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <input
                        ref="campoRicercaRef"
                        v-model="ricerca"
                        type="search"
                        data-menu-filtro-ricerca
                        :placeholder="placeholderRicerca"
                        :aria-label="placeholderRicerca"
                        class="h-7 w-full rounded-[5px] border border-border bg-background pr-2 pl-7 text-xs text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
                        @keydown.esc="aperto = false"
                    />
                </div>
            </div>

            <!-- Fino a otto voci `compatto` le mostra tutte: con 210 px l'ottava restava nascosta senza che si vedesse. Le liste lunghe scorrono come prima. -->
            <div
                ref="elencoRef"
                class="space-y-0.5 overflow-y-auto"
                :class="compatto && options.length <= 8 ? 'max-h-[250px]' : 'max-h-[210px]'"
                role="listbox"
            >
                <div v-if="loading" class="px-2 py-2 text-center text-xs text-muted-foreground">
                    Caricamento…
                </div>

                <template v-else-if="opzioniFiltrate.length > 0">
                    <button
                        v-for="opzione in opzioniFiltrate"
                        :key="opzione.value"
                        type="button"
                        role="option"
                        data-menu-filtro-opzione
                        :data-valore="opzione.value"
                        :aria-selected="String(opzione.value) === String(modelValue ?? '') ? 'true' : 'false'"
                        class="flex w-full cursor-pointer items-center justify-between gap-2 rounded-md px-2 py-1.5 text-left transition-colors hover:bg-muted"
                        :class="[
                            compatto ? 'text-xs' : 'text-[13px]',
                            String(opzione.value) === String(modelValue ?? '')
                                ? 'bg-muted font-semibold text-foreground'
                                : 'font-normal text-foreground',
                        ]"
                        @click="scegli(opzione.value)"
                    >
                        <span class="inline-flex min-w-0 items-center gap-2 truncate">
                            <span
                                v-if="opzione.dot"
                                class="size-2 shrink-0 rounded-full"
                                :class="opzione.dot"
                                aria-hidden="true"
                            />
                            <span class="truncate">{{ opzione.label }}</span>
                        </span>
                        <span v-if="opzione.nota" data-nota-opzione class="ml-auto shrink-0 text-xs font-normal text-muted-foreground">{{ opzione.nota }}</span>
                        <Check
                            v-if="String(opzione.value) === String(modelValue ?? '')"
                            class="size-3.5 shrink-0 text-foreground"
                            aria-hidden="true"
                        />
                    </button>
                </template>

                <div v-else class="px-2 py-2 text-center text-xs text-muted-foreground">
                    {{ testoVuoto }}
                </div>
            </div>
        </PopoverContent>
    </Popover>
</template>
