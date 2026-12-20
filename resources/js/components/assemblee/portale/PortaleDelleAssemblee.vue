<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * «Nel portale dei condòmini», nel passo «Convocazione» (tappa 15, decisione 684): due righe con interruttore. «Mostra l'assemblea ai convocati» (di serie
 * spento: finché non lo accendi nessuno la vede) e «Deleghe dal portale» (di serie acceso: i convocati danno la delega dal portale finché la sala non si
 * apre). Ogni gesto è una riga del registro; spegnere chiede il motivo. Con le deleghe accese, «Come si firmano» (decisione 1541): con l'accesso o a mano,
 * oppure solo a mano.
 */
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { Globe } from 'lucide-vue-next';
import type { StatoDelPortale } from '@/types/assemblee';
import InterruttoreDelPortale from './InterruttoreDelPortale.vue';
import { SOLO_CONVOCAZIONE } from '../convocazione/aiuti';

const props = defineProps<{ portale: { mostra: StatoDelPortale; deleghe: StatoDelPortale } }>();

const inCorso = ref(false);
const errore = ref<string | null>(null);

function firma(soloAMano: boolean) {
    const d = props.portale.deleghe;
    if (!d.si_puo || !d.firma_rotta || inCorso.value || soloAMano === d.solo_a_mano) return;
    inCorso.value = true;
    errore.value = null;
    router.patch(d.firma_rotta, { solo_a_mano: soloAMano }, {
        preserveScroll: true,
        preserveState: true,
        only: SOLO_CONVOCAZIONE,
        onError: (e) => { errore.value = Object.values(e as Record<string, string>).join(' '); },
        onFinish: () => { inCorso.value = false; },
    });
}

const segmento = (attivo: boolean) => attivo
    ? 'border border-slate-300 bg-white text-slate-900 shadow-sm dark:border-slate-600 dark:bg-slate-800 dark:text-white'
    : 'border border-transparent text-slate-500 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white';
</script>

<template>
    <div class="rounded-xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-950" data-testid="card-portale">
        <div class="px-4 pb-2.5 pt-3.5 sm:px-5">
            <h3 class="flex items-center gap-2 text-base font-semibold text-slate-900 dark:text-slate-100"><Globe class="h-4 w-4 shrink-0" /> Nel portale dei condòmini</h3>
        </div>
        <div class="space-y-4 px-4 pb-4 sm:px-5">
            <InterruttoreDelPortale titolo="Mostra l'assemblea ai convocati" :stato="portale.mostra" prova="portale-mostra" :ricarica="SOLO_CONVOCAZIONE"
                togliere="Togli l'assemblea dal portale"
                conseguenza="I convocati non la vedono più nel portale: né la convocazione, né i punti, né la delega. Le deleghe già date restano nel registro dello studio." />
            <InterruttoreDelPortale titolo="Deleghe dal portale" :stato="portale.deleghe" prova="portale-deleghe" :ricarica="SOLO_CONVOCAZIONE"
                togliere="Spegni le deleghe dal portale"
                conseguenza="I convocati non danno né ritirano la delega dal portale: la delega si dà con il modulo di carta. Quelle già date restano valide." />
            <div v-if="portale.deleghe.acceso && portale.deleghe.firma_rotta" class="ml-12 space-y-1.5" data-testid="portale-firma">
                <p class="text-sm font-medium text-slate-900 dark:text-slate-100">Come si firmano</p>
                <div class="inline-flex gap-[3px] rounded-lg border border-slate-200 bg-slate-50 p-[3px] dark:border-slate-700 dark:bg-slate-900" role="group" aria-label="Come si firmano">
                    <button type="button" class="cursor-pointer rounded-md px-2.5 py-1 text-xs font-medium disabled:cursor-not-allowed" :class="segmento(!portale.deleghe.solo_a_mano)"
                        :aria-pressed="!portale.deleghe.solo_a_mano" :disabled="!portale.deleghe.si_puo || inCorso" data-testid="portale-firma-tutte" @click="firma(false)">
                        Con l'accesso o a mano
                    </button>
                    <button type="button" class="cursor-pointer rounded-md px-2.5 py-1 text-xs font-medium disabled:cursor-not-allowed" :class="segmento(!!portale.deleghe.solo_a_mano)"
                        :aria-pressed="!!portale.deleghe.solo_a_mano" :disabled="!portale.deleghe.si_puo || inCorso" data-testid="portale-firma-mano" @click="firma(true)">
                        Solo a mano
                    </button>
                </div>
                <p class="text-xs leading-relaxed text-slate-500 dark:text-slate-400" data-testid="portale-firma-adesso">Adesso: {{ portale.deleghe.firma_adesso }}</p>
                <p v-if="errore" class="text-xs text-rose-700 dark:text-rose-300">{{ errore }}</p>
            </div>
        </div>
    </div>
</template>
