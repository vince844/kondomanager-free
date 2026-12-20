<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Search, UserRound } from 'lucide-vue-next';
import BadgeElenco from '@/components/BadgeElenco.vue';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { nomeCondominioSegnalazione, nomiPersoneCoinvolte } from '@/lib/segnalazioni/elencoStudio';
import type { Segnalazione } from '@/types/segnalazioni';

const props = defineProps<{
    open: boolean;
    segnalazione: Segnalazione | null;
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

const nomeCondominio = computed(() => (props.segnalazione ? nomeCondominioSegnalazione(props.segnalazione) : ''));
const elencoPersone = computed(() => (props.segnalazione ? nomiPersoneCoinvolte(props.segnalazione) : []));
const mostraRicerca = computed(() => elencoPersone.value.length >= 6);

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
            data-cassetto-persone
            class="flex w-full flex-col gap-0 overflow-hidden p-0 sm:max-w-[440px]"
        >
            <div class="shrink-0 border-b border-border px-5 py-5 pr-12">
                <SheetHeader class="p-0 text-left">
                    <div class="flex items-center gap-2.5">
                        <div class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-neutral-950 text-white dark:bg-white dark:text-neutral-950">
                            <UserRound class="size-4" aria-hidden="true" />
                        </div>
                        <div class="min-w-0">
                            <SheetTitle class="text-base font-bold tracking-tight text-foreground">
                                Persone coinvolte
                            </SheetTitle>
                            <SheetDescription class="truncate text-xs text-muted-foreground">
                                {{ segnalazione?.subject }}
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
                        data-campo="cerca-persone-coinvolte"
                        placeholder="Cerca nell’elenco…"
                        aria-label="Filtra persone coinvolte"
                        class="h-8 w-full rounded-md border border-border bg-card pr-2.5 pl-8 text-[13px] text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
                    />
                </div>
            </div>

            <div class="min-h-0 flex-1 space-y-5 overflow-y-auto px-5 py-4 text-sm">
                <section v-if="nomeCondominio">
                    <div class="mb-2 flex items-center justify-between">
                        <h3 class="text-xs font-semibold text-muted-foreground">
                            Condominio
                        </h3>
                        <BadgeElenco tono="neutro" class="tabular-nums">
                            1
                        </BadgeElenco>
                    </div>

                    <div class="overflow-hidden rounded-xl border border-border bg-card">
                        <div class="flex items-center gap-2.5 px-3.5 py-2.5 text-[13px] font-medium text-foreground">
                            <span class="truncate">{{ nomeCondominio }}</span>
                        </div>
                    </div>
                </section>

                <section>
                    <div class="mb-2 flex items-center justify-between">
                        <h3 class="text-xs font-semibold text-muted-foreground">
                            Persone coinvolte
                        </h3>
                        <BadgeElenco tono="neutro" class="tabular-nums">
                            {{ personeFiltrate.length }}
                        </BadgeElenco>
                    </div>

                    <div v-if="personeFiltrate.length > 0" class="overflow-hidden rounded-xl border border-border bg-card">
                        <ul class="divide-y divide-border/60">
                            <li
                                v-for="(nome, indice) in personeFiltrate"
                                :key="`${nome}-${indice}`"
                                class="flex items-center gap-2.5 px-3.5 py-2.5 text-[13px] font-medium text-foreground"
                            >
                                <UserRound class="size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                <span class="truncate">{{ nome }}</span>
                            </li>
                        </ul>
                    </div>

                    <p v-else class="text-[13px] text-muted-foreground">
                        {{ ricerca.trim() ? 'Nessuna persona corrisponde alla ricerca.' : 'Nessuna persona collegata in modo specifico.' }}
                    </p>
                </section>
            </div>
        </SheetContent>
    </Sheet>
</template>
