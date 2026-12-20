<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Il riquadro «Permessi scelti» nella colonna destra dei moduli «Nuovo ruolo» e «Modifica ruolo» (decisioni 949 e 950).
 *
 * Per primo l'accesso al pannello, se l'interruttore è acceso: non ha la X, perché lo comanda l'interruttore. Poi i
 * permessi divisi per area (`lib/utenti/permessiPerArea.ts`), ognuno con la X per toglierlo; quelli non ancora salvati
 * portano «Da salvare».
 *
 * Il riquadro non decide che cosa fa la X: lo dice la pagina (`togli`). In «Nuovo ruolo» il permesso esce dal modulo;
 * in «Modifica ruolo» un permesso già salvato si revoca subito, come prima, e uno non salvato esce dal modulo.
 */
import { computed } from 'vue';
import { Check, LoaderCircle, X } from 'lucide-vue-next';
import { permessiPerArea } from '@/lib/utenti/permessiPerArea';
import BadgeElenco from '@/components/BadgeElenco.vue';
import type { Permission } from '@/types/permissions';

const props = withDefaults(
    defineProps<{
        /** I permessi scelti, senza l'accesso al pannello, nell'ordine in cui si mostrano. */
        permessi: Permission[];
        /** L'interruttore «Entra nel pannello amministratore». */
        pannello: boolean;
        /** Gli id dei permessi già salvati sul ruolo: questi non portano «Da salvare». */
        salvati?: number[];
        /** Gli id dei permessi che si stanno revocando: la loro X aspetta. */
        inRevoca?: number[];
    }>(),
    { salvati: () => [], inRevoca: () => [] },
);

const emit = defineEmits<{
    (e: 'togli', permesso: Permission): void;
}>();

const aree = computed(() => permessiPerArea(props.permessi));

const totale = computed(() => props.permessi.length + (props.pannello ? 1 : 0));
const conto = computed(() => (totale.value === 1 ? '1 permesso' : `${totale.value} permessi`));

function salvato(permesso: Permission): boolean {
    return props.salvati.includes(permesso.id);
}

function inAttesa(permesso: Permission): boolean {
    return props.inRevoca.includes(permesso.id);
}
</script>

<template>
    <section data-permessi-scelti class="rounded-xl border border-border bg-card shadow-2xs">
        <div class="flex items-center justify-between gap-2 border-b border-border/70 px-4 py-3 md:px-5">
            <h2 class="text-sm font-semibold text-foreground">Permessi scelti</h2>
            <span data-conto-scelti class="text-xs text-muted-foreground tabular-nums">{{ conto }}</span>
        </div>

        <div class="space-y-4 p-4 md:p-5">
            <div v-if="pannello" data-permesso-pannello class="flex items-center gap-1.5 text-[13px] font-semibold text-foreground">
                <Check class="size-3.5 shrink-0 text-emerald-600 dark:text-emerald-400" aria-hidden="true" />
                Accesso pannello amministratore
            </div>

            <div v-if="aree.length > 0" class="max-h-[520px] space-y-3 overflow-y-auto pr-1">
                <div v-for="area in aree" :key="area.chiave" :data-area-scelta="area.chiave">
                    <div class="mb-1 text-xs font-semibold text-muted-foreground">{{ area.titolo }}</div>
                    <ul class="space-y-0.5">
                        <li
                            v-for="permesso in area.permessi"
                            :key="permesso.id"
                            :data-permesso-scelto="permesso.id"
                            class="flex items-center justify-between gap-2 text-[13px] text-foreground"
                        >
                            <span class="inline-flex min-w-0 flex-wrap items-center gap-1.5">
                                <Check class="size-3.5 shrink-0 text-emerald-600 dark:text-emerald-400" aria-hidden="true" />
                                <span class="break-words">{{ permesso.name }}</span>
                                <BadgeElenco
                                    v-if="!salvato(permesso)"
                                    data-da-salvare
                                    tono="ambra"
                                >
                                    Da salvare
                                </BadgeElenco>
                            </span>
                            <button
                                type="button"
                                data-togli-permesso
                                :disabled="inAttesa(permesso)"
                                :aria-label="`Togli ${permesso.name}`"
                                :title="salvato(permesso) ? 'Revoca il permesso' : 'Togli il permesso'"
                                class="inline-flex size-6 shrink-0 cursor-pointer items-center justify-center rounded text-muted-foreground transition-colors hover:bg-muted hover:text-foreground disabled:cursor-not-allowed disabled:opacity-50"
                                @click="emit('togli', permesso)"
                            >
                                <LoaderCircle v-if="inAttesa(permesso)" class="size-3.5 animate-spin" aria-hidden="true" />
                                <X v-else class="size-3.5" aria-hidden="true" />
                            </button>
                        </li>
                    </ul>
                </div>
            </div>

            <p v-else-if="!pannello" data-nessun-permesso-scelto class="text-[13px] text-muted-foreground">Ancora nessun permesso.</p>
        </div>
    </section>
</template>
