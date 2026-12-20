<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Building2, Search, UserRound } from 'lucide-vue-next';
import BadgeElenco from '@/components/BadgeElenco.vue';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { nomiCondomini } from '@/lib/comunicazioni/bachecaStudio';
import type { Comunicazione } from '@/types/comunicazioni';

const props = defineProps<{
    open: boolean;
    comunicazione: Comunicazione | null;
    destinatariScheda?: { tipo: 'condomini' | 'persone' | 'privata'; totale: number; nomi: string[] } | null;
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

const elencoCondomini = computed(() => {
    const daModello = props.comunicazione ? nomiCondomini(props.comunicazione) : [];
    if (daModello.length > 0) {
        return daModello;
    }
    if (props.destinatariScheda?.tipo === 'condomini') {
        return props.destinatariScheda.nomi.filter((nome) => nome.trim() !== '');
    }
    return [];
});

const elencoPersone = computed(() => {
    const daModello = (props.comunicazione?.anagrafiche ?? [])
        .map((a) => a.nome?.trim() || '')
        .filter((nome) => nome !== '');
    if (daModello.length > 0) {
        return daModello;
    }
    if (props.destinatariScheda?.tipo === 'persone') {
        return props.destinatariScheda.nomi.filter((nome) => nome.trim() !== '');
    }
    return [];
});

const mostraRicerca = computed(() => elencoCondomini.value.length + elencoPersone.value.length >= 2);

const condominiFiltrati = computed(() => {
    const q = ricerca.value.trim().toLowerCase();
    if (!q) {
        return elencoCondomini.value;
    }

    return elencoCondomini.value.filter((nome) => nome.toLowerCase().includes(q));
});

const personeFiltrate = computed(() => {
    const q = ricerca.value.trim().toLowerCase();
    if (!q) {
        return elencoPersone.value;
    }

    return elencoPersone.value.filter((nome) => nome.toLowerCase().includes(q));
});
</script>

<template>
    <Sheet :open="open" @update:open="emit('update:open', $event)">
        <SheetContent
            data-cassetto-destinatari
            class="flex w-full flex-col gap-0 overflow-hidden p-0 sm:max-w-[440px]"
        >
            <div class="shrink-0 border-b border-border px-5 py-5 pr-12">
                <SheetHeader class="p-0 text-left">
                    <div class="flex items-center gap-2.5">
                        <div class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-neutral-950 text-white dark:bg-white dark:text-neutral-950">
                            <Building2 class="size-4" aria-hidden="true" />
                        </div>
                        <div class="min-w-0">
                            <SheetTitle class="text-base font-bold tracking-tight text-foreground">
                                Destinatari della comunicazione
                            </SheetTitle>
                            <SheetDescription class="truncate text-xs text-muted-foreground">
                                {{ comunicazione?.subject }}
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
                        type="search"
                        data-campo="cerca-destinatari"
                        placeholder="Cerca nell’elenco…"
                        aria-label="Filtra destinatari"
                        class="h-8 w-full rounded-md border border-border bg-card pr-2.5 pl-8 text-[13px] text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
                    />
                </div>
            </div>

            <div class="min-h-0 flex-1 space-y-5 overflow-y-auto px-5 py-4 text-sm">
                <section v-if="elencoCondomini.length > 0">
                    <div class="mb-2 flex items-center justify-between">
                        <h3 class="text-xs font-semibold text-muted-foreground">
                            Condomini
                        </h3>
                        <BadgeElenco tono="neutro" class="tabular-nums">
                            {{ elencoCondomini.length }}
                        </BadgeElenco>
                    </div>

                    <div class="overflow-hidden rounded-xl border border-border bg-card">
                        <ul v-if="condominiFiltrati.length > 0" class="divide-y divide-border/60">
                            <li
                                v-for="(nome, indice) in condominiFiltrati"
                                :key="`${nome}-${indice}`"
                                class="flex items-center gap-2.5 px-3.5 py-2.5 text-[13px] font-medium text-foreground"
                            >
                                <span class="truncate">{{ nome }}</span>
                            </li>
                        </ul>
                        <p v-else class="px-3.5 py-4 text-xs text-muted-foreground">
                            Nessun condominio corrisponde alla ricerca.
                        </p>
                    </div>
                </section>

                <section v-if="elencoPersone.length > 0">
                    <div class="mb-2 flex items-center justify-between">
                        <h3 class="text-xs font-semibold text-muted-foreground">
                            Destinatari specifici
                        </h3>
                        <BadgeElenco tono="neutro" class="tabular-nums">
                            {{ elencoPersone.length }}
                        </BadgeElenco>
                    </div>

                    <div class="overflow-hidden rounded-xl border border-border bg-card">
                        <ul v-if="personeFiltrate.length > 0" class="divide-y divide-border/60">
                            <li
                                v-for="(nome, indice) in personeFiltrate"
                                :key="`${nome}-${indice}`"
                                class="flex items-center gap-2.5 px-3.5 py-2.5 text-[13px] text-foreground"
                            >
                                <UserRound class="size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                <span class="truncate">{{ nome }}</span>
                            </li>
                        </ul>
                        <p v-else class="px-3.5 py-4 text-xs text-muted-foreground">
                            Nessun destinatario corrisponde alla ricerca.
                        </p>
                    </div>
                </section>
            </div>
        </SheetContent>
    </Sheet>
</template>
