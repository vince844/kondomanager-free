<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Coda 1008 (decisioni 1231 (1) e 1352 (3), 1.13.0-beta.3): la vendita con l'atto in un esercizio già approvato. Il riquadro «Il 2025 dell'ordinaria resta a
 * Paola Galli» dice le spese approvate dell'unità e offre due scelte: «Restano a Paola Galli» (la proposta, non scrive niente) e «Pareggia i giorni del 2025
 * nel 2026» (una coppia nei saldi dell'in corso, con l'anno chiuso come origine). Con la seconda compare il riquadro grigio con le due righe e il «Perché»
 * facoltativo. Le frasi le scrive il server con l'anteprima, che si rifà quando la scelta cambia; è il gemello di `SpeseDopoIlDecesso.vue`. Dalla bozza
 * approvata (`docs/design/tappa7_1008_pareggia_i_giorni_bozza_1.jpg`).
 */
import { computed, ref } from 'vue';
import { ChevronDown } from 'lucide-vue-next';
import type { GiorniDellAnnoChiuso, SceltaGiorniDellAnnoChiuso, SpesaDellAnnoChiuso } from '@/types/gestionale/passaggi';

const props = defineProps<{ riquadro: GiorniDellAnnoChiuso; modelValue: SceltaGiorniDellAnnoChiuso; nota: string; allaData?: number[] }>();
const emit = defineEmits<{ (e: 'update:modelValue', v: SceltaGiorniDellAnnoChiuso): void; (e: 'update:nota', v: string): void; (e: 'update:allaData', v: number[]): void }>();

// Il cassetto delle spese una per una: chiuso di partenza. Le righe stanno raggruppate per voce (o per capitolo), nell'ordine del server.
const aperto = ref(false);
const gruppi = computed(() => {
    const per = new Map<string, SpesaDellAnnoChiuso[]>();
    for (const r of props.riquadro.righe_spese ?? []) per.set(r.gruppo, [...(per.get(r.gruppo) ?? []), r]);
    return [...per.entries()].map(([nome, righe]) => ({ nome, righe }));
});
const dataBreve = (d: string) => d.split('-').reverse().join('/');
/** Chi compra: la riga a debito dei saldi. */
const chiCompra = computed(() => props.riquadro.righe.find((r) => r.segno === 'debito')?.nome ?? null);
const sullaData = (id: number) => (props.allaData ?? []).includes(id);
const imposta = (id: number, allaData: boolean) => {
    const ora = (props.allaData ?? []).filter((x) => x !== id);
    emit('update:allaData', allaData ? [...ora, id] : ora);
};

const scegli = (v: SceltaGiorniDellAnnoChiuso) => emit('update:modelValue', v);
const scrivi = (e: Event) => emit('update:nota', (e.target as HTMLTextAreaElement | HTMLInputElement).value);
</script>

<template>
    <div class="space-y-3 rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-950" data-testid="giorni-dell-anno-chiuso">
        <div>
            <p class="text-sm font-semibold text-slate-900 dark:text-slate-100" data-testid="titolo-giorni-dell-anno-chiuso">{{ riquadro.titolo }}</p>
            <p class="text-xs leading-snug text-slate-600 dark:text-slate-400" data-testid="frase-giorni-dell-anno-chiuso">{{ riquadro.frase }}</p>
        </div>
        <div class="grid gap-2.5 sm:grid-cols-2">
            <label class="flex cursor-pointer items-start gap-3 rounded-lg border p-3 transition-all" data-testid="scelta-restano"
                :class="modelValue === 'restano' ? 'border-slate-400 bg-slate-100 ring-1 ring-slate-400 dark:bg-slate-800' : 'border-slate-200 bg-white hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-950'">
                <input type="radio" name="giorni-dell-anno-chiuso" value="restano" :checked="modelValue === 'restano'" class="mt-0.5 h-4 w-4 border-slate-300 text-slate-700 focus:ring-slate-600"
                    @change="scegli('restano')" />
                <span class="flex flex-col">
                    <span class="text-sm font-semibold text-slate-800 dark:text-slate-200">{{ riquadro.etichetta_restano }}</span>
                    <span class="text-xs text-slate-500 dark:text-slate-400">{{ riquadro.frase_restano }}</span>
                </span>
            </label>
            <label class="flex cursor-pointer items-start gap-3 rounded-lg border p-3 transition-all" data-testid="scelta-pareggia"
                :class="modelValue === 'pareggia' ? 'border-emerald-400 bg-emerald-50 ring-1 ring-emerald-400 dark:bg-emerald-900/20' : 'border-slate-200 bg-white hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-950'">
                <input type="radio" name="giorni-dell-anno-chiuso" value="pareggia" :checked="modelValue === 'pareggia'" class="mt-0.5 h-4 w-4 border-slate-300 text-emerald-600 focus:ring-emerald-600"
                    @change="scegli('pareggia')" />
                <span class="flex flex-col">
                    <span class="text-sm font-semibold text-slate-800 dark:text-slate-200">{{ riquadro.etichetta_pareggia }}</span>
                    <span class="text-xs text-slate-500 dark:text-slate-400">{{ riquadro.frase_pareggia }}</span>
                </span>
            </label>
        </div>

        <!-- Con «Pareggia»: il cassetto delle spese una per una. «A giorni» di partenza; «Alla data» manda la spesa tutta a chi era proprietario quel giorno. -->
        <div v-if="modelValue === 'pareggia' && riquadro.righe_spese?.length" class="rounded-lg border border-slate-200 dark:border-slate-700" data-testid="giorni-spese">
            <button type="button" class="flex w-full items-center justify-between gap-2 px-3 py-2.5 text-left text-sm font-semibold text-slate-900 dark:text-slate-100" :aria-expanded="aperto"
                data-testid="giorni-spese-cassetto" @click="aperto = !aperto">
                <span>{{ (riquadro.spese_titolo ?? '').replace(/ \(\d+\)$/, '') }} <span class="font-normal text-slate-500">({{ riquadro.righe_spese.length }})</span></span>
                <ChevronDown class="h-4 w-4 shrink-0 text-slate-400 transition-transform" :class="aperto ? 'rotate-180' : ''" />
            </button>
            <div v-if="aperto" class="space-y-2 border-t border-slate-200 px-3 py-3 dark:border-slate-700" data-testid="giorni-spese-elenco">
                <p class="text-xs text-slate-500 dark:text-slate-400">{{ riquadro.spese_frase }}</p>
                <!-- I titoli delle colonne, da sm in su: sul telefono ogni riga va a capo e non servono. -->
                <div class="hidden items-center gap-x-3 pt-1 text-[11px] font-semibold uppercase tracking-wide text-slate-400 sm:flex" aria-hidden="true">
                    <span class="w-[78px] shrink-0">Data</span>
                    <span class="min-w-0 flex-1">Spesa</span>
                    <span class="w-[84px] text-right">Dell'unità</span>
                    <span class="w-[118px] shrink-0 text-center">Come</span>
                    <span class="w-[84px] text-right">{{ chiCompra ? `Di ${chiCompra}` : 'Di chi compra' }}</span>
                </div>
                <div v-for="g in gruppi" :key="g.nome" class="space-y-0.5">
                    <p class="pt-1.5 text-[11px] font-semibold uppercase tracking-wide text-slate-400">{{ g.nome }}</p>
                    <div v-for="r in g.righe" :key="r.id" class="border-b border-slate-100 py-1.5 last:border-b-0 dark:border-slate-800" :data-testid="`spesa-${r.id}`">
                        <!-- Telefono: data e descrizione sopra, quota, scelta e cifra sotto; da sm in su una riga sola. -->
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 sm:flex-nowrap">
                            <span class="text-xs tabular-nums text-slate-400 sm:w-[78px] sm:shrink-0">{{ dataBreve(r.data) }}</span>
                            <span class="min-w-0 flex-1 basis-full text-xs text-slate-700 sm:basis-auto dark:text-slate-300">{{ r.descrizione }}</span>
                            <span class="text-xs tabular-nums text-slate-700 sm:w-[84px] sm:text-right dark:text-slate-300">{{ r.quota_formattata }}</span>
                            <span class="shrink-0 sm:flex sm:w-[118px] sm:justify-center"><span class="inline-flex shrink-0 rounded-md bg-slate-100 p-0.5 dark:bg-slate-800" role="group">
                                <button type="button" :data-testid="`spesa-${r.id}-giorni`" class="rounded px-1.5 py-0.5 text-xs transition-colors"
                                    :class="!sullaData(r.id) ? 'bg-white font-semibold text-slate-900 shadow-2xs dark:bg-slate-950 dark:text-slate-100' : 'text-slate-500'" @click="imposta(r.id, false)">A giorni</button>
                                <button type="button" :data-testid="`spesa-${r.id}-alla-data`" class="rounded px-1.5 py-0.5 text-xs transition-colors"
                                    :class="sullaData(r.id) ? 'bg-white font-semibold text-slate-900 shadow-2xs dark:bg-slate-950 dark:text-slate-100' : 'text-slate-500'" @click="imposta(r.id, true)">Alla data</button>
                            </span></span>
                            <span class="ml-auto text-xs font-semibold tabular-nums sm:w-[84px] sm:text-right" :class="r.di_chi_compra === 0 ? 'font-normal text-slate-400' : 'text-slate-900 dark:text-slate-100'">{{ r.di_chi_compra_formattato }}</span>
                        </div>
                        <p v-if="r.dove" class="pt-0.5 text-right text-[11px] text-slate-500 dark:text-slate-400">{{ r.dove }}</p>
                    </div>
                </div>
                <!-- Il totale nelle stesse colonne delle righe: le spese dell'unità sotto le quote, la cifra di chi compra sotto la sua colonna. -->
                <div class="flex flex-wrap items-baseline gap-x-3 gap-y-0.5 border-t border-slate-200 pt-2 text-xs font-semibold text-slate-900 sm:flex-nowrap dark:border-slate-700 dark:text-slate-100" data-testid="giorni-spese-totale">
                    <span class="sm:w-[78px] sm:shrink-0">Totale</span>
                    <span class="hidden min-w-0 flex-1 sm:block"></span>
                    <span class="tabular-nums sm:w-[84px] sm:text-right"><span class="font-normal text-slate-500 sm:hidden">spese </span>{{ riquadro.spese_totale_formattato }}</span>
                    <span class="hidden w-[118px] shrink-0 sm:block"></span>
                    <span class="ml-auto tabular-nums sm:w-[84px] sm:text-right"><span class="font-normal text-slate-500 sm:hidden">{{ chiCompra ? `di ${chiCompra} ` : '' }}</span>{{ riquadro.importo_formattato }}</span>
                </div>
            </div>
        </div>

        <!-- Il ripiego a giorni sul totale, quando le spese una per una non si possono mostrare: lo si dice, non si tace. -->
        <p v-if="modelValue === 'pareggia' && riquadro.spese_ripiego" class="rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-900 dark:bg-amber-900/20 dark:text-amber-200" data-testid="giorni-spese-ripiego">{{ riquadro.spese_ripiego }}</p>

        <!-- Con «Pareggia»: le due righe nei saldi dell'in corso, con l'origine, e il perché facoltativo. -->
        <template v-if="modelValue === 'pareggia'">
            <div class="space-y-1.5 rounded-lg bg-slate-100 px-3 py-2.5 dark:bg-slate-800/60" data-testid="giorni-saldi">
                <p class="text-xs font-semibold text-slate-800 dark:text-slate-200">{{ riquadro.titolo_saldi }}</p>
                <p v-for="r in riquadro.righe" :key="r.anagrafica_id" class="flex items-baseline justify-between gap-3 text-xs text-slate-700 dark:text-slate-300">
                    <span>{{ r.nome }}</span>
                    <span class="font-semibold tabular-nums" :class="r.segno === 'credito' ? 'text-emerald-700 dark:text-emerald-400' : 'text-red-700 dark:text-red-400'">
                        {{ r.segno === 'credito' ? '−' : '+' }}{{ r.importo_formattato }} a {{ r.segno }}
                    </span>
                </p>
                <p class="text-xs text-slate-500 dark:text-slate-400">{{ riquadro.frase_solo_ordinaria }}</p>
            </div>
            <div class="space-y-1">
                <label for="giorni-nota" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Perché <span class="font-normal text-slate-400">(facoltativa)</span></label>
                <input id="giorni-nota" type="text" maxlength="2000" :value="nota" data-testid="giorni-nota" placeholder="Es. il rogito divide le spese dell'anno fra venditore e acquirente"
                    class="h-[34px] w-full rounded-md border border-slate-200 bg-white px-2.5 text-xs text-slate-800 placeholder:text-slate-400 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-200"
                    @input="scrivi" />
            </div>
        </template>
    </div>
</template>
