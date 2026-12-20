<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * L'elenco dei permessi nella grafica nuova (decisioni 949 e 950), dentro la cornice della sezione «Utenti e accessi».
 *
 * È in sola lettura: i permessi li crea il programma, e si danno dai ruoli e dalla scheda di ogni utente. Invece di 89
 * righe in fila, un riquadro per area (decisione 950 (1), `lib/utenti/permessiPerArea.ts`), con il nome e accanto la
 * descrizione.
 *
 * La barra cerca nel nome e nella descrizione, e «Tutte le aree» mostra un'area sola. Tutto qui nella pagina: i
 * permessi arrivano tutti, e il numero segue la ricerca.
 */
import { computed, ref } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { Key, Search, X } from 'lucide-vue-next';
import Alert from '@/components/Alert.vue';
import BadgeElenco from '@/components/BadgeElenco.vue';
import MenuFiltroSelect, { type OpzioneFiltroSelect } from '@/components/MenuFiltroSelect.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import UtentiLayout from '@/layouts/utenti/Layout.vue';
import { areaDelPermesso, ELENCO_AREE, permessiPerArea } from '@/lib/utenti/permessiPerArea';
import type { Flash } from '@/types/flash';
import type { Permission } from '@/types/permissions';

const props = defineProps<{ permissions: Permission[] }>();

// Il messaggio dell'ultima azione si mostra qui, sopra l'elenco, e non in cima al layout delle schede.
const paginaInertia = usePage<{ flash?: { message?: Flash } }>();
const flashMessage = computed(() => paginaInertia.props.flash?.message);

const ricerca = ref('');
const area = ref<string | null>(null);

// Le aree nell'ordine di sempre, con il loro numero a destra; un'area senza permessi non si offre.
const opzioniAree = computed<OpzioneFiltroSelect[]>(() =>
    ELENCO_AREE.map((voce) => ({
        value: voce.chiave,
        label: voce.titolo,
        nota: String(props.permissions.filter((permesso) => areaDelPermesso(permesso.name) === voce.chiave).length),
    })).filter((opzione) => opzione.nota !== '0'),
);

const filtrati = computed(() => {
    const cercato = ricerca.value.trim().toLowerCase();

    return props.permissions.filter((permesso) => {
        if (area.value && areaDelPermesso(permesso.name) !== area.value) return false;
        if (!cercato) return true;
        return permesso.name.toLowerCase().includes(cercato) || (permesso.description ?? '').toLowerCase().includes(cercato);
    });
});

const aree = computed(() => permessiPerArea(filtrati.value));

const etichettaConteggio = computed(() => (filtrati.value.length === 1 ? '1 permesso' : `${filtrati.value.length} permessi`));
const filtriAttivi = computed(() => ricerca.value.trim() !== '' || area.value !== null);

function azzeraFiltri(): void {
    ricerca.value = '';
    area.value = null;
}
</script>

<template>
    <Head :title="trans('users.header.list_permissions_head')" />

    <AppLayout :breadcrumbs="[]" sfondo="grigio">
        <UtentiLayout titolo="Permessi">
            <!-- La barra: ricerca, area e conteggio -->
            <div data-card-ricerca class="space-y-2.5 rounded-xl border border-border bg-card px-3.5 py-2.5 shadow-2xs">
                <div class="flex flex-col gap-2.5 lg:flex-row lg:items-center lg:justify-between">
                    <div class="flex flex-1 flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center">
                        <div class="relative w-full sm:max-w-[290px] sm:flex-1">
                            <Search class="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
                            <input
                                v-model="ricerca"
                                type="text"
                                autocomplete="off"
                                data-campo="cerca-permessi"
                                placeholder="Cerca un permesso…"
                                aria-label="Cerca un permesso per nome o descrizione"
                                class="h-8 w-full rounded-md border border-border bg-card pr-8 pl-8 text-[13px] text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
                            />
                            <button
                                v-if="ricerca"
                                type="button"
                                data-azione="azzera-ricerca"
                                aria-label="Svuota la ricerca"
                                class="absolute top-1/2 right-1.5 inline-flex size-5 -translate-y-1/2 cursor-pointer items-center justify-center rounded text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                                @click="ricerca = ''"
                            >
                                <X class="size-3.5" aria-hidden="true" />
                            </button>
                        </div>

                        <div data-filtro-area class="w-full sm:w-[190px]">
                            <MenuFiltroSelect
                                :model-value="area"
                                :options="opzioniAree"
                                placeholder="Tutte le aree"
                                aria-label="Mostra un'area sola"
                                :searchable="false"
                                @update:model-value="area = $event"
                            />
                        </div>
                    </div>

                    <div class="flex items-center justify-between gap-2 lg:justify-end">
                        <span data-conteggio-permessi class="text-xs font-medium whitespace-nowrap text-muted-foreground tabular-nums">
                            {{ etichettaConteggio }}
                        </span>
                    </div>
                </div>
            </div>

            <!-- Il messaggio dell'ultima azione: sotto i filtri, subito sopra l'elenco, vicino a ciò che è cambiato -->
            <div v-if="flashMessage">
                <Alert :message="flashMessage.message" :type="flashMessage.type" />
            </div>

            <!-- Un riquadro per area, oppure lo stato vuoto -->
            <div v-if="aree.length > 0" class="space-y-3">
                <section
                    v-for="gruppo in aree"
                    :key="gruppo.chiave"
                    :data-area-permessi="gruppo.chiave"
                    class="rounded-xl border border-border bg-card shadow-2xs"
                >
                    <header
                        class="flex items-center justify-between gap-2 rounded-t-xl border-b border-border/60 bg-slate-50/70 px-3.5 py-2.5 md:px-5 dark:bg-zinc-900/50"
                    >
                        <h2 class="flex items-center gap-2 text-sm font-semibold text-foreground">
                            <Key class="size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                            <span data-titolo-area>{{ gruppo.titolo }}</span>
                        </h2>
                        <BadgeElenco
                            data-numero-area
                            tono="neutro" class="tabular-nums"
                        >
                            {{ gruppo.permessi.length }}
                        </BadgeElenco>
                    </header>
                    <ul class="divide-y divide-border/60">
                        <li
                            v-for="permesso in gruppo.permessi"
                            :key="permesso.id"
                            :data-permesso="permesso.id"
                            class="flex flex-col gap-0.5 px-3.5 py-2.5 md:flex-row md:items-baseline md:gap-4 md:px-5"
                        >
                            <span data-nome-permesso class="text-[13px] font-semibold text-foreground md:w-[17rem] md:shrink-0">{{ permesso.name }}</span>
                            <span class="text-[13px] text-muted-foreground">{{ permesso.description }}</span>
                        </li>
                    </ul>
                </section>
            </div>

            <div v-else data-stato-vuoto class="rounded-xl border border-dashed border-border bg-card px-6 py-12 text-center shadow-2xs">
                <div class="mx-auto mb-3 flex size-11 items-center justify-center rounded-xl bg-muted text-muted-foreground">
                    <Search v-if="filtriAttivi" class="size-5" aria-hidden="true" />
                    <Key v-else class="size-5" aria-hidden="true" />
                </div>
                <h2 class="text-sm font-semibold text-foreground">
                    {{ filtriAttivi ? 'Nessun permesso con questa ricerca' : 'Nessun permesso' }}
                </h2>
                <p v-if="filtriAttivi" class="mx-auto mt-1 max-w-xl text-[13px] text-muted-foreground">
                    Prova con un’altra parola, oppure
                    <button
                        type="button"
                        data-azione="azzera-filtri"
                        class="cursor-pointer font-medium text-foreground underline underline-offset-2"
                        @click="azzeraFiltri"
                    >
                        mostra tutti i permessi</button
                    >.
                </p>
            </div>
        </UtentiLayout>
    </AppLayout>
</template>
