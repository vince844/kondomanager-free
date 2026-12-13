<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Con «In anticipo» acceso, la colonna destra di «Nuovo incasso» (tappa 7, decisione 1352 (2), bozza 5): «Dove va il versamento» con il badge «Acconto 2027»,
 * il riquadro ambra se la persona ha ancora rate dell'esercizio in corso da pagare, e l'anteprima «Acconto per il 2027 · Mario Rossi». Prende il posto
 * della «Ripartizione debito» e dell'anteprima delle rate.
 */
import { computed } from 'vue';
import { AlertTriangle, Receipt } from 'lucide-vue-next';
import { fraseDelleRateDaPagare, fraseDelloScalo, fraseDoveVa } from '@/lib/gestionale/incassi/accontoAnnoDopo';

const props = defineProps<{
    nome: string;
    anno: string;
    annoDopo: string;
    /** In centesimi. */
    importo: number;
    gestione: string;
    cassa: string | null;
    rateDaPagare: { rate: number; centesimi: number } | null;
    euro: (centesimi: number) => string;
}>();

const avviso = computed(() => (props.rateDaPagare ? fraseDelleRateDaPagare(props.nome, props.anno, props.rateDaPagare, props.euro) : null));
</script>

<template>
    <div class="contents" data-testid="dove-va-acconto-anticipo">
        <div class="flex min-h-0 flex-1 flex-col overflow-hidden rounded-xl border bg-white shadow-sm dark:bg-slate-900">
            <div class="shrink-0 border-b bg-gray-50 p-3 dark:bg-slate-800/40">
                <h3 class="text-sm font-semibold text-gray-900 dark:text-slate-100">Dove va il versamento</h3>
            </div>
            <div class="flex-1 space-y-3 overflow-y-auto p-4">
                <div class="rounded-lg border border-slate-300 p-3 dark:border-slate-600">
                    <div class="flex items-start justify-between gap-2">
                        <span data-testid="dove-va-riga" class="text-sm font-medium text-slate-900 dark:text-slate-100">{{ fraseDoveVa(nome, annoDopo, importo, euro) }}</span>
                        <span data-testid="badge-acconto-anno-dopo" class="shrink-0 rounded-md bg-amber-100 px-1.5 py-0.5 text-xs font-medium text-amber-800 dark:bg-amber-950/60 dark:text-amber-200">Acconto {{ annoDopo }}</span>
                    </div>
                    <p data-testid="dove-va-scalo" class="mt-1 text-xs leading-snug text-slate-600 dark:text-slate-300">{{ fraseDelloScalo(annoDopo, anno) }}</p>
                </div>
                <div v-if="avviso" data-testid="rate-da-pagare-avviso" class="flex items-start gap-2 rounded-lg border border-amber-300 bg-amber-50 p-3 text-xs leading-snug text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200">
                    <AlertTriangle class="mt-0.5 h-4 w-4 shrink-0" />
                    <p><b>{{ avviso.primo }}</b> {{ avviso.secondo }}</p>
                </div>
            </div>
        </div>

        <div class="flex shrink-0 flex-col overflow-hidden rounded-xl border border-slate-700 bg-slate-900 text-white shadow-sm" data-testid="anteprima-acconto-anticipo">
            <div class="flex shrink-0 items-center justify-between border-b border-slate-700 bg-slate-800/50 p-3">
                <h3 class="flex items-center text-sm font-semibold"><Receipt class="mr-2 h-4 w-4 text-emerald-400" /> Anteprima registrazione</h3>
                <div class="flex items-center gap-1.5 text-xs">
                    <span class="text-slate-400">Allocato:</span>
                    <span class="font-bold tabular-nums text-emerald-400">{{ euro(importo) }}</span>
                </div>
            </div>
            <div class="p-4">
                <div class="flex items-start justify-between text-xs">
                    <div class="mr-4 flex-1">
                        <div class="font-medium text-slate-200">
                            Acconto per il {{ annoDopo }} · {{ nome }}
                            <span class="ml-1.5 inline-flex items-center rounded-md border border-slate-500 px-1.5 py-0.5 align-middle text-[11px] font-semibold text-slate-200">{{ gestione }}</span>
                        </div>
                        <div class="mt-0.5 text-[11px] text-slate-400">{{ cassa ?? 'La cassa' }} al conto degli acconti dei condòmini</div>
                    </div>
                    <div class="shrink-0 text-right">
                        <div class="font-bold tabular-nums text-white">{{ euro(importo) }}</div>
                        <span class="text-[11px] font-bold uppercase tracking-wider text-amber-400">Acconto</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
