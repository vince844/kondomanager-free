<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La linguetta «Assemblee» della scheda di una persona (decisione 651; prima, «Le sue assemblee» stavano in «Dettagli», decisione 622 (5)).
 *
 * In testa tre card (quante assemblee e in quanti condomini, «Può impugnare», come si convoca), poi i filtri per condominio e per anno e l'elenco a pagine.
 * **I filtri e le pagine lavorano sul server** e non ricaricano la pagina: una visita parziale di `righe`, `meta` e `filtri`, con `preserveState` e
 * `preserveScroll`; un filtro cambiato torna alla prima pagina e tiene le righe per pagina. Le card contano tutte le assemblee, non solo la pagina.
 * **Solo lo studio** (con «Vede le assemblee»); i menu sono `MenuFiltroSelect`.
 */
import { computed, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import AnagraficaLayout from '@/layouts/anagrafiche/AnagraficaLayout.vue';
import BarraPaginazioneElenco from '@/components/BarraPaginazioneElenco.vue';
import GuidaAnagraficheStudio from '@/components/anagrafiche/GuidaAnagraficheStudio.vue';
import TestaSchedaAnagrafica from '@/components/anagrafiche/TestaSchedaAnagrafica.vue';
import ElencoAssembleeDellaPersona from '@/components/assemblee/ElencoAssembleeDellaPersona.vue';
import MenuFiltroSelect, { type OpzioneFiltroSelect } from '@/components/MenuFiltroSelect.vue';
import { usePermission } from '@/composables/permissions';
import { parolaDelMezzo, type PersonaInAssemblea } from '@/lib/assemblee/persona';
import type { BreadcrumbItem } from '@/types';

interface Riepilogo {
    totale: number;
    condomini: number;
    ultima: string | null;
    puo_impugnare: { quante: number; fino_al: string | null };
}

const props = defineProps<{
    anagrafica: {
        id: number;
        nome: string;
        codice_fiscale?: string | null;
        condomini?: Array<{ id: number; nome: string }> | null;
        mezzo_convocazione?: string | null;
        [chiave: string]: unknown;
    };
    riepilogo: Riepilogo;
    righe: PersonaInAssemblea[];
    meta: { current_page: number; last_page: number; per_page: number; total: number };
    condomini: { id: number; nome: string }[];
    anni: number[];
    filtri: { condominio: number | null; anno: number | null };
}>();

const { generatePath } = usePermission();

const breadcrumbs: BreadcrumbItem[] = [];
const guidaAperta = ref(false);

const frase = (n: number, uno: string, molti: string) => `${n} ${n === 1 ? uno : molti}`;
const assemblee = computed(() => `${frase(props.riepilogo.totale, 'assemblea', 'assemblee')} in ${frase(props.riepilogo.condomini, 'condominio', 'condomini')}`);
const impugnare = computed(() => props.riepilogo.puo_impugnare.quante === 0 ? 'Nessuna'
    : `${props.riepilogo.puo_impugnare.quante}${props.riepilogo.puo_impugnare.fino_al ? `, fino al ${props.riepilogo.puo_impugnare.fino_al}` : ', trenta giorni dal verbale'}`);
const comeSiConvoca = computed(() => parolaDelMezzo(props.anagrafica.mezzo_convocazione) ?? 'Lo propone il programma dai dati');

const indirizzo = () => generatePath('anagrafiche/:anagrafica/assemblee', { anagrafica: props.anagrafica.id });

/** Una visita parziale: solo ciò che cambia, senza ricaricare la pagina. */
function visita(extra: Record<string, number | null>) {
    const dati: Record<string, number> = {};
    const tutto = { condominio: props.filtri.condominio, anno: props.filtri.anno, per_page: props.meta.per_page, ...extra };
    for (const [k, v] of Object.entries(tutto)) if (v !== null && v !== undefined) dati[k] = v;
    router.get(indirizzo(), dati, { preserveState: true, preserveScroll: true, replace: true, only: ['righe', 'meta', 'filtri'] });
}
const opzioniCondomini = computed<OpzioneFiltroSelect[]>(() =>
    props.condomini.map((c) => ({ value: String(c.id), label: c.nome })),
);
const opzioniAnni = computed<OpzioneFiltroSelect[]>(() =>
    props.anni.map((a) => ({ value: String(a), label: String(a) })),
);

const cambiaCondominio = (valore: string | null) => visita({ condominio: valore ? Number(valore) : null, page: null });
const cambiaAnno = (valore: string | null) => visita({ anno: valore ? Number(valore) : null, page: null });
const vaiAllaPagina = (page: number) => visita({ page });
const cambiaMisura = (per_page: number) => visita({ per_page, page: null });
const haFiltriAttivi = computed(() => props.filtri.condominio !== null || props.filtri.anno !== null);

const card = 'rounded-xl border border-border bg-card px-4 py-3.5 shadow-2xs sm:px-5';
</script>

<template>
    <Head :title="`Assemblee — ${anagrafica.nome}`" />

    <AppLayout :breadcrumbs="breadcrumbs" sfondo="grigio">
        <div class="min-h-full">
            <div class="mx-auto w-full max-w-7xl space-y-4 px-4 pt-4 pb-16 sm:px-6 md:space-y-5 md:py-6">
                <TestaSchedaAnagrafica
                    :anagrafica="anagrafica"
                    :storia="{ tipo: 'anagrafica', id: anagrafica.id }"
                    @apri-guida="guidaAperta = true"
                />

                <AnagraficaLayout>
                    <div class="space-y-4">
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3" data-testid="card-in-testa">
                            <div :class="card" data-testid="card-assemblee">
                                <span class="block text-xs font-medium text-muted-foreground">Assemblee</span>
                                <span class="mt-0.5 block text-sm font-semibold text-foreground tabular-nums">{{ assemblee }}</span>
                            </div>
                            <div :class="card" data-testid="card-impugnare">
                                <span class="block text-xs font-medium text-muted-foreground">Può impugnare</span>
                                <span class="mt-0.5 block text-sm font-semibold text-foreground tabular-nums">{{ impugnare }}</span>
                            </div>
                            <div :class="card" data-testid="card-convocazione">
                                <span class="block text-xs font-medium text-muted-foreground">Come si convoca</span>
                                <span class="mt-0.5 block text-sm font-semibold text-foreground">{{ comeSiConvoca }}</span>
                            </div>
                        </div>

                        <section class="overflow-hidden rounded-xl border border-border bg-card shadow-2xs">
                            <div class="flex flex-col gap-2 border-b border-border/70 px-4 py-3 sm:flex-row sm:items-center sm:px-5" data-testid="filtri">
                                <div class="w-full sm:w-56" data-testid="filtro-condominio">
                                    <MenuFiltroSelect
                                        :model-value="filtri.condominio !== null ? String(filtri.condominio) : null"
                                        :options="opzioniCondomini"
                                        placeholder="Tutti i condomini"
                                        testo-vuoto="Nessun condominio trovato"
                                        placeholder-ricerca="Cerca condominio…"
                                        aria-label="Filtra per condominio"
                                        searchable
                                        clearable
                                        @update:model-value="cambiaCondominio"
                                    />
                                </div>
                                <div class="w-full sm:w-44" data-testid="filtro-anno">
                                    <MenuFiltroSelect
                                        :model-value="filtri.anno !== null ? String(filtri.anno) : null"
                                        :options="opzioniAnni"
                                        placeholder="Tutti gli anni"
                                        testo-vuoto="Nessun anno trovato"
                                        aria-label="Filtra per anno"
                                        :searchable="false"
                                        clearable
                                        @update:model-value="cambiaAnno"
                                    />
                                </div>
                            </div>
                            <ElencoAssembleeDellaPersona :assemblee="righe" :filtrata="haFiltriAttivi" />
                        </section>

                        <BarraPaginazioneElenco
                            :meta="meta"
                            aria-label="Paginazione assemblee"
                            @cambia-pagina="vaiAllaPagina"
                            @cambia-righe="cambiaMisura"
                        />
                    </div>
                </AnagraficaLayout>
            </div>
        </div>

        <GuidaAnagraficheStudio
            :open="guidaAperta"
            variante="assemblee"
            @update:open="guidaAperta = $event"
        />
    </AppLayout>
</template>
