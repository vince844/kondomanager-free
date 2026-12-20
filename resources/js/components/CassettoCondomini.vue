<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Il cassetto dei condomìni di una card (decisione 1003), come quello dei destinatari delle comunicazioni: si apre dal badge
 * «Via Roma +2» quando i condomìni sono più di uno.
 *
 * - In testa il titolo (di che cosa sono i condomìni) e, sotto, il nome dell'elemento.
 * - L'elenco dei nomi con il loro numero; con due nomi o più, il campo per filtrarli.
 */
import { computed, ref, watch } from 'vue';
import { Building2, Search } from 'lucide-vue-next';
import BadgeElenco from '@/components/BadgeElenco.vue';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';

const props = defineProps<{
    open: boolean;
    titolo: string;
    sottotitolo?: string | null;
    nomi: string[];
}>();

const emit = defineEmits<{
    (e: 'update:open', valore: boolean): void;
}>();

const ricerca = ref('');

watch(
    () => props.open,
    (aperto) => {
        if (!aperto) ricerca.value = '';
    },
);

const elenco = computed(() => props.nomi.filter((nome) => nome.trim() !== ''));

const filtrati = computed(() => {
    const q = ricerca.value.trim().toLowerCase();
    return q ? elenco.value.filter((nome) => nome.toLowerCase().includes(q)) : elenco.value;
});
</script>

<template>
    <Sheet :open="open" @update:open="emit('update:open', $event)">
        <SheetContent data-cassetto-condomini class="flex w-full flex-col gap-0 overflow-hidden p-0 sm:max-w-[440px]">
            <div class="shrink-0 border-b border-border px-5 py-5 pr-12">
                <SheetHeader class="p-0 text-left">
                    <div class="flex items-center gap-2.5">
                        <div class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-neutral-950 text-white dark:bg-white dark:text-neutral-950">
                            <Building2 class="size-4" aria-hidden="true" />
                        </div>
                        <div class="min-w-0">
                            <SheetTitle class="text-base font-bold tracking-tight text-foreground">{{ titolo }}</SheetTitle>
                            <SheetDescription class="truncate text-xs text-muted-foreground">{{ sottotitolo }}</SheetDescription>
                        </div>
                    </div>
                </SheetHeader>

                <div v-if="elenco.length >= 2" class="relative mt-3.5">
                    <Search class="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
                    <input
                        v-model="ricerca"
                        type="search"
                        data-campo="cerca-condomini"
                        placeholder="Cerca nell’elenco…"
                        aria-label="Filtra i condomini"
                        class="h-8 w-full rounded-md border border-border bg-card pr-2.5 pl-8 text-[13px] text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
                    />
                </div>
            </div>

            <div class="min-h-0 flex-1 overflow-y-auto px-5 py-4 text-sm">
                <div class="mb-2 flex items-center justify-between">
                    <h3 class="text-xs font-semibold text-muted-foreground">Condomini</h3>
                    <BadgeElenco tono="neutro" class="tabular-nums">{{ elenco.length }}</BadgeElenco>
                </div>

                <div class="overflow-hidden rounded-xl border border-border bg-card">
                    <ul v-if="filtrati.length > 0" class="divide-y divide-border/60">
                        <li
                            v-for="(nome, indice) in filtrati"
                            :key="`${nome}-${indice}`"
                            data-voce-condominio
                            class="flex items-center gap-2.5 px-3.5 py-2.5 text-[13px] font-medium text-foreground"
                        >
                            <span class="truncate">{{ nome }}</span>
                        </li>
                    </ul>
                    <p v-else class="px-3.5 py-4 text-xs text-muted-foreground">Nessun condominio corrisponde alla ricerca.</p>
                </div>
            </div>
        </SheetContent>
    </Sheet>
</template>
