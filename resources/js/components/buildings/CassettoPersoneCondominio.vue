<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { MapPin, Search, Users, X } from 'lucide-vue-next';
import { trans, transChoice } from 'laravel-vue-i18n';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import type { Building } from '@/types/buildings';

const props = defineProps<{
    open: boolean;
    building: Building | null;
}>();

const emit = defineEmits<{
    (e: 'update:open', valore: boolean): void;
}>();

const ricerca = ref('');

watch(
    () => props.open,
    (aperto) => {
        if (!aperto) {
            ricerca.value = '';
        }
    },
);

const anagrafiche = computed(() => props.building?.anagrafiche ?? []);
const mostraRicerca = computed(() => anagrafiche.value.length >= 6);

const personeFiltrate = computed(() => {
    const q = ricerca.value.trim().toLowerCase();
    if (!q) {
        return anagrafiche.value;
    }

    return anagrafiche.value.filter((persona) => {
        const nome = (persona.nome ?? '').toLowerCase();
        const indirizzo = (persona.indirizzo ?? '').toLowerCase();
        return nome.includes(q) || indirizzo.includes(q);
    });
});

function iniziali(nome: string): string {
    if (!nome) return '?';
    return nome
        .split(' ')
        .filter(Boolean)
        .map((parola) => parola[0]?.toUpperCase() ?? '')
        .join('')
        .slice(0, 2);
}
</script>

<template>
    <Sheet :open="open" @update:open="emit('update:open', $event)">
        <SheetContent
            data-cassetto-persone-condominio
            class="flex w-full flex-col gap-0 overflow-hidden p-0 sm:max-w-[460px]"
        >
            <div class="shrink-0 border-b border-border px-5 py-5 pr-12">
                <SheetHeader class="p-0 text-left">
                    <div class="flex items-center gap-2.5">
                        <div class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-neutral-950 text-white dark:bg-white dark:text-neutral-950">
                            <Users class="size-4" aria-hidden="true" />
                        </div>
                        <div class="min-w-0">
                            <SheetTitle class="text-base font-bold tracking-tight text-foreground">
                                Persone del palazzo
                            </SheetTitle>
                            <SheetDescription class="truncate text-xs text-muted-foreground">
                                {{ building?.nome }}<template v-if="building?.codice_identificativo"> · {{ building.codice_identificativo }}</template>
                            </SheetDescription>
                        </div>
                    </div>
                </SheetHeader>

                <div v-if="mostraRicerca" class="relative mt-3.5">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <input
                        v-model="ricerca"
                        type="text"
                        autocomplete="off"
                        data-campo="cerca-persone-condominio"
                        placeholder="Cerca per nome o indirizzo…"
                        aria-label="Filtra persone del palazzo"
                        class="h-8 w-full rounded-md border border-border bg-card pr-8 pl-8 text-[13px] text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
                    />
                    <button
                        v-if="ricerca"
                        type="button"
                        aria-label="Azzera filtro persone"
                        class="absolute top-1/2 right-1.5 inline-flex size-5 -translate-y-1/2 cursor-pointer items-center justify-center rounded text-muted-foreground hover:bg-muted hover:text-foreground"
                        @click="ricerca = ''"
                    >
                        <X class="size-3.5" aria-hidden="true" />
                    </button>
                </div>
            </div>

            <div class="min-h-0 flex-1 space-y-4 overflow-y-auto px-5 py-4 text-sm">
                <section>
                    <div class="mb-2 flex items-center justify-between gap-2">
                        <h3 class="text-xs font-semibold text-muted-foreground">
                            {{ trans('condomini.table.residents') }}
                        </h3>
                        <span class="rounded-md border border-border bg-muted/60 px-2 py-0.5 text-xs font-medium text-muted-foreground tabular-nums">
                            {{ transChoice('condomini.table.total', personeFiltrate.length, { count: String(personeFiltrate.length) }) }}
                        </span>
                    </div>

                    <div v-if="personeFiltrate.length > 0" class="overflow-hidden rounded-xl border border-border bg-card">
                        <ul class="divide-y divide-border/60">
                            <li
                                v-for="(persona, indice) in personeFiltrate"
                                :key="persona.id ?? `${persona.nome}-${indice}`"
                                class="flex items-start gap-3 px-3.5 py-2.5"
                            >
                                <div class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-muted text-xs font-bold text-foreground">
                                    {{ iniziali(persona.nome) }}
                                </div>
                                <div class="min-w-0 flex-1">
                                    <div class="truncate text-[13px] font-semibold text-foreground">
                                        {{ persona.nome }}
                                    </div>
                                    <div class="mt-0.5 flex items-center gap-1.5 text-xs text-muted-foreground">
                                        <MapPin class="size-3.5 shrink-0" aria-hidden="true" />
                                        <span
                                            class="truncate pr-0.5"
                                            :class="persona.indirizzo ? '' : 'italic'"
                                        >
                                            {{ persona.indirizzo || trans('condomini.placeholder.no_address') }}
                                        </span>
                                    </div>
                                </div>
                            </li>
                        </ul>
                    </div>

                    <p v-else class="text-[13px] text-muted-foreground">
                        {{ ricerca.trim() ? 'Nessuna persona corrisponde alla ricerca.' : 'Nessuna persona associata a questo condominio.' }}
                    </p>
                </section>
            </div>
        </SheetContent>
    </Sheet>
</template>
