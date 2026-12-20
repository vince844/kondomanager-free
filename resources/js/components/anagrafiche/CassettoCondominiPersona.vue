<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import { ArrowRight, Building2, MapPin, Search, X } from 'lucide-vue-next';
import BadgeElenco from '@/components/BadgeElenco.vue';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { usePermission } from '@/composables/permissions';
import type { Anagrafica } from '@/types/anagrafiche';
import type { Building } from '@/types/buildings';

const props = defineProps<{
    open: boolean;
    anagrafica: Anagrafica | null;
}>();

const emit = defineEmits<{
    (e: 'update:open', valore: boolean): void;
}>();

const { generateRoute } = usePermission();

const ricerca = ref('');

watch(
    () => props.open,
    (aperto) => {
        if (!aperto) {
            ricerca.value = '';
        }
    },
);

const condomini = computed<Building[]>(() => props.anagrafica?.condomini ?? []);
const mostraRicerca = computed(() => condomini.value.length >= 6);

function indirizzoCompleto(condominio: Building): string {
    const parti: string[] = [];
    if (condominio.indirizzo) {
        parti.push(condominio.indirizzo);
    }
    const localita = [
        condominio.cap,
        condominio.comune,
        condominio.provincia ? `(${condominio.provincia})` : '',
    ]
        .filter(Boolean)
        .join(' ');
    if (localita) {
        parti.push(localita);
    }

    return parti.join(' · ');
}

function urlGestionale(condominio: Building): string {
    return route(generateRoute('gestionale.index'), { condominio: condominio.id });
}

const condominiFiltrati = computed<Building[]>(() => {
    const q = ricerca.value.trim().toLowerCase();
    if (!q) {
        return condomini.value;
    }

    return condomini.value.filter((condominio) => {
        const nome = (condominio.nome ?? '').toLowerCase();
        const indirizzo = indirizzoCompleto(condominio).toLowerCase();
        return nome.includes(q) || indirizzo.includes(q);
    });
});

const etichettaTotale = computed(() =>
    condominiFiltrati.value.length === 1
        ? '1 condominio'
        : `${condominiFiltrati.value.length} condomini`,
);
</script>

<template>
    <Sheet :open="open" @update:open="emit('update:open', $event)">
        <SheetContent
            data-cassetto-condomini-persona
            class="flex w-full flex-col gap-0 overflow-hidden p-0 sm:max-w-[460px]"
        >
            <div class="shrink-0 border-b border-border px-5 py-5 pr-12">
                <SheetHeader class="p-0 text-left">
                    <div class="flex items-center gap-2.5">
                        <div class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-neutral-950 text-white dark:bg-white dark:text-neutral-950">
                            <Building2 class="size-4" aria-hidden="true" />
                        </div>
                        <div class="min-w-0">
                            <SheetTitle class="text-base font-bold tracking-tight text-foreground">
                                Condomini della persona
                            </SheetTitle>
                            <SheetDescription class="truncate text-xs text-muted-foreground tabular-nums">
                                {{ anagrafica?.nome }}<template v-if="anagrafica?.codice_fiscale"> · {{ anagrafica.codice_fiscale }}</template>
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
                        data-campo="cerca-condomini-persona"
                        placeholder="Cerca per nome o indirizzo…"
                        aria-label="Filtra condomini della persona"
                        class="h-8 w-full rounded-md border border-border bg-card pr-8 pl-8 text-[13px] text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
                    />
                    <button
                        v-if="ricerca"
                        type="button"
                        aria-label="Azzera filtro condomini"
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
                            Condomini associati
                        </h3>
                        <BadgeElenco tono="neutro" class="tabular-nums">
                            {{ etichettaTotale }}
                        </BadgeElenco>
                    </div>

                    <div v-if="condominiFiltrati.length > 0" class="overflow-hidden rounded-xl border border-border bg-card">
                        <ul class="divide-y divide-border/60">
                            <li
                                v-for="(condominio, indice) in condominiFiltrati"
                                :key="condominio.id ?? `${condominio.nome}-${indice}`"
                            >
                                <Link
                                    :href="urlGestionale(condominio)"
                                    data-cassetto-condominio-link
                                    class="group flex items-center gap-3 px-3.5 py-2.5 transition-colors hover:bg-muted/40"
                                >
                                    <div class="min-w-0 flex-1">
                                        <div class="truncate text-[13px] font-semibold text-foreground underline-offset-2 group-hover:underline">
                                            {{ condominio.nome }}
                                        </div>
                                        <div class="mt-0.5 flex items-center gap-1.5 text-xs text-muted-foreground">
                                            <MapPin class="size-3.5 shrink-0" aria-hidden="true" />
                                            <span
                                                class="truncate pr-0.5"
                                                :class="indirizzoCompleto(condominio) ? '' : 'italic'"
                                            >
                                                {{ indirizzoCompleto(condominio) || 'Indirizzo non indicato' }}
                                            </span>
                                        </div>
                                    </div>
                                    <ArrowRight
                                        class="size-3.5 shrink-0 text-muted-foreground transition-transform group-hover:translate-x-0.5 group-hover:text-foreground"
                                        aria-hidden="true"
                                    />
                                </Link>
                            </li>
                        </ul>
                    </div>

                    <p v-else class="text-[13px] text-muted-foreground">
                        {{ ricerca.trim() ? 'Nessun condominio corrisponde alla ricerca.' : 'Nessun condominio associato a questa persona.' }}
                    </p>
                </section>
            </div>
        </SheetContent>
    </Sheet>
</template>
