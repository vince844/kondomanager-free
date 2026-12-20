<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * «Tutte le categorie» dell'agenda dello studio: una o più, con la ricerca. La usano l'elenco e il calendario (Coda 1055).
 *
 * Con `conteggi` accanto a ogni categoria c'è quanti eventi ha nei prossimi 60 giorni (l'elenco); senza, il pallino del suo colore (il calendario).
 */
import { computed, ref, watch } from 'vue';
import { Check, ChevronDown } from 'lucide-vue-next';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { coloreDellaCategoria } from '@/lib/eventi/coloriCategorie';

const props = withDefaults(
    defineProps<{
        categorie: Array<{ id: number; name: string }>;
        scelte: string[];
        conteggi?: Record<string, number> | null;
    }>(),
    { conteggi: null },
);

const emit = defineEmits<{
    (e: 'alterna', id: string): void;
    (e: 'pulisci'): void;
}>();

const aperto = ref(false);
const ricerca = ref('');

watch(aperto, (ora) => {
    if (ora) ricerca.value = '';
});

const filtrate = computed(() => {
    const q = ricerca.value.trim().toLowerCase();
    return q ? props.categorie.filter((c) => c.name.toLowerCase().includes(q)) : props.categorie;
});

const quanti = (id: number): number => Number(props.conteggi?.[String(id)] ?? 0);

const etichetta = computed(() => {
    const n = props.scelte.length;
    if (n === 0) return 'Tutte le categorie';
    if (n === 1) return props.categorie.find((c) => String(c.id) === props.scelte[0])?.name ?? `Categoria #${props.scelte[0]}`;
    return `${n} categorie`;
});

function pulisci(): void {
    aperto.value = false;
    emit('pulisci');
}
</script>

<template>
    <Popover v-model:open="aperto">
        <PopoverTrigger as-child>
            <button
                type="button"
                data-filtro-categorie
                aria-label="Filtra per categoria"
                :aria-expanded="aperto ? 'true' : 'false'"
                class="flex h-8 w-full cursor-pointer items-center justify-between gap-1.5 rounded-md border bg-card px-2.5 text-left text-[13px] transition-colors focus:border-foreground focus:outline-none sm:w-[190px]"
                :class="aperto ? 'border-foreground' : 'border-border hover:border-border/80'"
            >
                <span class="min-w-0 truncate" :class="scelte.length > 0 ? 'font-medium text-foreground' : 'font-normal text-muted-foreground'">
                    {{ etichetta }}
                </span>
                <ChevronDown
                    class="size-3.5 shrink-0 text-muted-foreground transition-transform duration-150"
                    :class="aperto ? 'rotate-180' : ''"
                    aria-hidden="true"
                />
            </button>
        </PopoverTrigger>
        <PopoverContent align="start" class="w-72 p-0">
            <div class="border-b border-border p-2">
                <input
                    v-model="ricerca"
                    type="text"
                    autocomplete="off"
                    placeholder="Cerca categoria…"
                    aria-label="Cerca categoria nel filtro"
                    class="h-8 w-full rounded-md border border-border bg-card px-2.5 text-xs text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
                />
            </div>
            <div class="max-h-56 overflow-y-auto p-1">
                <p v-if="filtrate.length === 0" class="px-2.5 py-3 text-center text-xs text-muted-foreground">Nessuna categoria trovata.</p>
                <button
                    v-for="categoria in filtrate"
                    :key="categoria.id"
                    type="button"
                    :data-opzione-categoria="categoria.id"
                    class="flex w-full cursor-pointer items-center gap-2 rounded-md px-2 py-1.5 text-left text-xs transition-colors hover:bg-muted"
                    @click="emit('alterna', String(categoria.id))"
                >
                    <span
                        class="inline-flex size-4 shrink-0 items-center justify-center rounded border"
                        :class="
                            scelte.includes(String(categoria.id))
                                ? 'border-neutral-950 bg-neutral-950 text-white dark:border-white dark:bg-white dark:text-neutral-950'
                                : 'border-border bg-card'
                        "
                    >
                        <Check v-if="scelte.includes(String(categoria.id))" class="size-3" aria-hidden="true" />
                    </span>
                    <span v-if="!conteggi" class="size-2 shrink-0 rounded-full" :class="coloreDellaCategoria(categoria).punto" aria-hidden="true" />
                    <span class="min-w-0 flex-1 truncate text-foreground">{{ categoria.name }}</span>
                    <span v-if="conteggi" class="shrink-0 tabular-nums text-muted-foreground">
                        {{ quanti(categoria.id) }}
                    </span>
                </button>
            </div>
            <div
                v-if="conteggi || scelte.length > 0"
                class="flex items-center justify-between border-t border-border px-2.5 py-1.5 text-xs text-muted-foreground"
            >
                <span>{{ conteggi ? 'Il numero: nei prossimi 60 giorni' : '' }}</span>
                <button v-if="scelte.length > 0" type="button" class="cursor-pointer font-medium text-foreground hover:underline" @click="pulisci">Pulisci</button>
            </div>
        </PopoverContent>
    </Popover>
</template>
