<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Le persone di una rata raggruppata dell'agenda dello studio, con l'importo di ognuna, in un cassetto a destra: lo stesso
 * dei condomini («Persone del palazzo») e delle anagrafiche («Condomìni della persona»). Prima si aprivano sotto la card.
 * Dal 12/12 anche le persone scelte di un evento qualunque («Persone dell'evento», senza importi), come i destinatari
 * delle comunicazioni: sulla card c'è solo il numero, i nomi stanno qui.
 *
 * - Il nome porta alla scheda della persona solo a chi ha «Visualizza anagrafiche».
 * - Dalle sei persone in su c'è il filtro per nome, come negli altri cassetti; il totale resta quello della rata.
 * - «Apri il piano rate» in fondo, se la rata ha il suo piano: è la stessa voce del menu della card.
 */
import { computed, ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import { ArrowRight, Banknote, Search, Users, X } from 'lucide-vue-next';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { usePermission } from '@/composables/permissions';
import { Permission } from '@/enums/Permission';
import { euroDaiCentesimi } from '@/lib/eventi/agenda';
import type { RigaAgendaStudio } from '@/types/eventi';

const props = defineProps<{
    open: boolean;
    evento: RigaAgendaStudio | null;
}>();

const emit = defineEmits<{
    (e: 'update:open', valore: boolean): void;
}>();

const { generateRoute, hasPermission } = usePermission();

const ricerca = ref('');

watch(
    () => props.open,
    (aperto) => {
        if (!aperto) {
            ricerca.value = '';
        }
    },
);

interface PersonaDelCassetto {
    chiave: number;
    anagrafica_id: number | null;
    nome: string;
    /** Centesimi; `null` per le persone di un evento che non è una rata. */
    importo: number | null;
}

const eRata = computed(() => Boolean(props.evento?.gruppo));
const persone = computed<PersonaDelCassetto[]>(() =>
    props.evento?.gruppo
        ? props.evento.gruppo.persone.map((p) => ({ chiave: p.evento_id, anagrafica_id: p.anagrafica_id, nome: p.nome, importo: p.importo }))
        : (props.evento?.anagrafiche ?? []).map((a) => ({ chiave: a.id, anagrafica_id: a.id, nome: a.nome ?? '', importo: null })),
);
const mostraRicerca = computed(() => persone.value.length >= 6);

const personeFiltrate = computed(() => {
    const q = ricerca.value.trim().toLowerCase();
    if (!q) {
        return persone.value;
    }

    return persone.value.filter((persona) => (persona.nome ?? '').toLowerCase().includes(q));
});

const etichettaTotale = computed(() => (personeFiltrate.value.length === 1 ? '1 persona' : `${personeFiltrate.value.length} persone`));

const condomini = computed(() =>
    (props.evento?.condomini ?? [])
        .map((c) => (c as { nome?: string }).nome ?? '')
        .filter(Boolean)
        .join(', '),
);

const vediSchede = computed(() => hasPermission([Permission.VIEW_ANAGRAFICHE]));
const urlScheda = (id: number) => route(generateRoute('anagrafiche.show'), { anagrafica: id });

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
        <SheetContent data-cassetto-persone-rata class="flex w-full flex-col gap-0 overflow-hidden p-0 sm:max-w-[460px]">
            <div class="shrink-0 border-b border-border px-5 py-5 pr-12">
                <SheetHeader class="p-0 text-left">
                    <div class="flex items-center gap-2.5">
                        <div class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-neutral-950 text-white dark:bg-white dark:text-neutral-950">
                            <Banknote v-if="eRata" class="size-4" aria-hidden="true" />
                            <Users v-else class="size-4" aria-hidden="true" />
                        </div>
                        <div class="min-w-0">
                            <SheetTitle class="text-base font-bold tracking-tight text-foreground">{{ eRata ? 'Persone della rata' : 'Persone dell’evento' }}</SheetTitle>
                            <SheetDescription class="truncate text-xs text-muted-foreground">
                                {{ evento?.title }}<template v-if="condomini"> · {{ condomini }}</template>
                            </SheetDescription>
                        </div>
                    </div>
                </SheetHeader>

                <div v-if="mostraRicerca" class="relative mt-3.5">
                    <Search class="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
                    <input
                        v-model="ricerca"
                        type="text"
                        autocomplete="off"
                        data-campo="cerca-persone-rata"
                        placeholder="Cerca per nome…"
                        :aria-label="eRata ? 'Filtra le persone della rata' : 'Filtra le persone dell’evento'"
                        class="h-8 w-full rounded-md border border-border bg-card pr-8 pl-8 text-[13px] text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
                    />
                    <button
                        v-if="ricerca"
                        type="button"
                        aria-label="Azzera il filtro delle persone"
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
                        <h3 class="text-xs font-semibold text-muted-foreground">{{ eRata ? 'Chi la deve pagare' : 'Chi lo vede' }}</h3>
                        <span
                            data-numero-persone
                            class="rounded-md border border-border bg-muted/60 px-2 py-0.5 text-xs font-medium text-muted-foreground tabular-nums"
                        >
                            {{ etichettaTotale }}
                        </span>
                    </div>

                    <div v-if="personeFiltrate.length > 0" class="overflow-hidden rounded-xl border border-border bg-card">
                        <ul class="divide-y divide-border/60">
                            <li v-for="persona in personeFiltrate" :key="persona.chiave" data-persona-della-rata>
                                <component
                                    :is="vediSchede && persona.anagrafica_id ? Link : 'div'"
                                    v-bind="vediSchede && persona.anagrafica_id ? { href: urlScheda(persona.anagrafica_id) } : {}"
                                    class="group flex items-center gap-3 px-3.5 py-2.5"
                                    :class="vediSchede && persona.anagrafica_id ? 'outline-none transition-colors hover:bg-muted/40 focus-visible:bg-muted/60' : ''"
                                >
                                    <div class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-muted text-xs font-bold text-foreground">
                                        {{ iniziali(persona.nome) }}
                                    </div>
                                    <div
                                        data-nome
                                        class="min-w-0 flex-1 truncate text-[13px] font-semibold text-foreground"
                                        :class="vediSchede && persona.anagrafica_id ? 'underline-offset-2 group-hover:underline' : ''"
                                    >
                                        {{ persona.nome }}
                                    </div>
                                    <span v-if="persona.importo !== null" data-importo class="shrink-0 text-[13px] font-medium text-foreground/90 tabular-nums">
                                        {{ euroDaiCentesimi(persona.importo) }}
                                    </span>
                                    <ArrowRight
                                        v-if="vediSchede && persona.anagrafica_id"
                                        class="size-3.5 shrink-0 text-muted-foreground transition-transform group-hover:translate-x-0.5 group-hover:text-foreground"
                                        aria-hidden="true"
                                    />
                                </component>
                            </li>
                        </ul>
                        <div
                            v-if="evento?.gruppo"
                            data-totale-rata
                            class="flex items-center justify-between gap-3 border-t border-border bg-muted/40 px-3.5 py-2.5 text-[13px] dark:bg-zinc-900/50"
                        >
                            <span class="font-medium text-muted-foreground">In tutto</span>
                            <span class="flex items-center gap-3">
                                <strong class="font-semibold text-foreground tabular-nums">{{ euroDaiCentesimi(evento.gruppo.totale) }}</strong>
                                <!-- Lo spazio della freccia delle righe, così il totale sta sotto gli importi. -->
                                <span v-if="vediSchede && persone.some((p) => p.anagrafica_id)" class="size-3.5 shrink-0" aria-hidden="true" />
                            </span>
                        </div>
                    </div>

                    <p v-else class="text-[13px] text-muted-foreground">Nessuna persona corrisponde alla ricerca.</p>
                </section>

                <Link
                    v-if="evento?.gruppo?.piano_url"
                    :href="evento.gruppo.piano_url"
                    data-azione="apri-piano-rate"
                    class="inline-flex h-8 items-center gap-1.5 rounded-md border border-border bg-card px-3 text-[13px] font-medium text-foreground shadow-2xs transition-colors hover:bg-muted/50"
                >
                    <Banknote class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                    Apri il piano rate
                </Link>
            </div>
        </SheetContent>
    </Sheet>
</template>
