<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La finestra «Inquilino senza rate» della scheda «Conguaglio»: che cosa fa l'inquilino senza rate a suo nome con la sua parte, su una riga di quattro
 * scelte, con il perché che resta nel registro. Prima di salvare dice di chi cambia anche la proposta; nel piede la cifra di chi ha le rate con la
 * scelta. Un esercizio chiuso si legge e non si salva.
 */
import { computed, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import BarraDelleScelte from '@/components/gestionale/addebiti/BarraDelleScelte.vue';
import { AIUTO, CONTENUTO, CORPO, GRUPPO, PIEDE, PRINCIPALE, PULSANTE, PULSANTI, RIEPILOGO, TESTA, TITOLO_GRUPPO } from '@/components/assemblee/verbale/finestra';
import { centesimiDaImporto } from '@/lib/gestionale/pianiRate/totaliPerTipo';
import { useCurrencyFormatter } from '@/composables/useCurrencyFormatter';
import {
    SCELTE_SENZA_RATE, allInquilino, cambiaGliAnniDopo, conguaglioDiChiHaLeRate, erroreDellImporto, fraseDellaScelta, propostaCheCambia, type SceltaSenzaRate, type SenzaRate,
} from '@/lib/gestionale/rendiconto/inquilinoSenzaRate';

const props = defineProps<{ riga: SenzaRate | null; unita: string | null; url: string }>();
const emit = defineEmits<{ (e: 'chiudi'): void }>();
const { euro } = useCurrencyFormatter();

const scelta = ref<SceltaSenzaRate>('proprietario_rimborsa');
const importo = ref('');
const nota = ref('');
const errori = ref<Record<string, string>>({});
const inCorso = ref(false);
watch(() => props.riga, (r) => {
    if (!r) return;
    scelta.value = r.scelta;
    importo.value = r.scelta === 'due_importi' ? (r.importo_inquilino / 100).toFixed(2).replace('.', ',') : '';
    nota.value = r.nota ?? '';
    errori.value = {};
}, { immediate: true });

const scritto = computed(() => centesimiDaImporto(importo.value));
const conSegno = (v: number) => (v > 0 ? euro(v).replace(/^€(\s*)/, '€$1+') : euro(v));
/** «Luca e Mara», se salvando cambia la loro proposta; vuoto se non cambia quella di nessuno. */
const cambiaAnche = computed(() => {
    const nomi = props.riga ? propostaCheCambia(props.riga, scelta.value, scritto.value, nota.value) : [];
    return nomi.length < 2 ? nomi.join('') : `${nomi.slice(0, -1).join(', ')} e ${nomi[nomi.length - 1]}`;
});
const erroreImporto = computed(() => (props.riga ? erroreDellImporto(scelta.value, props.riga.parte, scritto.value) : null));
const anniDopo = computed(() => !!props.riga && cambiaGliAnniDopo(props.riga, scelta.value, scritto.value, nota.value));
const piede = computed(() => {
    const r = props.riga;
    if (!r) return '';
    const suo = allInquilino(scelta.value, r.parte, scritto.value);
    const chi = conguaglioDiChiHaLeRate(r, scelta.value, scritto.value);
    const parti = [chi === null ? null : `${r.a_chi} ${conSegno(chi)}`, suo !== 0 ? `${r.inquilino} ${euro(suo)} al condominio` : null];
    return parti.filter(Boolean).join(' · ');
});

const salva = () => {
    if (!props.riga || props.riga.chiuso) return;
    inCorso.value = true;
    router.post(props.url, {
        gestione_id: props.riga.gestione_id, immobile_id: props.riga.immobile_id, anagrafica_id: props.riga.inquilino_id,
        scelta: scelta.value, importo_inquilino: scelta.value === 'due_importi' ? importo.value : null, nota: nota.value,
    }, {
        preserveScroll: true,
        onSuccess: () => emit('chiudi'),
        onError: (e) => { errori.value = e as Record<string, string>; },
        onFinish: () => { inCorso.value = false; },
    });
};
</script>

<template>
    <Dialog :open="riga !== null" @update:open="(v: boolean) => { if (!v) emit('chiudi'); }">
        <DialogContent v-if="riga" :class="CONTENUTO" data-testid="finestra-senza-rate">
            <DialogHeader :class="TESTA">
                <DialogTitle class="text-base">Inquilino senza rate</DialogTitle>
                <DialogDescription class="text-xs">{{ riga.inquilino }}<template v-if="unita"> · {{ unita }}</template> · <strong>{{ euro(riga.parte) }}</strong></DialogDescription>
            </DialogHeader>
            <div :class="CORPO">
                <div :class="GRUPPO">
                    <div :class="TITOLO_GRUPPO">Che cosa fa l'inquilino</div>
                    <BarraDelleScelte v-model="(scelta as string)" legenda="Che cosa fa l'inquilino" :scelte="SCELTE_SENZA_RATE.map((s) => ({ ...s, spenta: riga!.chiuso && s.valore !== riga!.scelta }))" />
                    <p :class="AIUTO" data-testid="frase-della-scelta">{{ fraseDellaScelta(scelta, riga.inquilino, riga.a_chi, riga.parte) }}</p>
                    <p v-if="cambiaAnche" class="text-xs text-amber-700 dark:text-amber-400" data-testid="cambia-la-proposta">Cambia anche la proposta di {{ cambiaAnche }}.</p>
                    <p v-if="anniDopo" class="text-xs text-amber-700 dark:text-amber-400" data-testid="cambia-gli-anni-dopo">Cambia anche la proposta degli anni dopo, dove non è salvata.</p>
                    <div v-if="scelta === 'due_importi'" class="grid gap-2 sm:grid-cols-2">
                        <label class="space-y-1 text-xs">
                            <span :class="TITOLO_GRUPPO">A {{ riga.inquilino }}, dal condominio</span>
                            <span class="relative block">
                                <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-sm text-slate-500 dark:text-slate-400">€</span>
                                <Input v-model="importo" inputmode="decimal" autocomplete="off" class="h-9 pl-7 text-sm tabular-nums" :disabled="riga.chiuso" data-testid="importo-inquilino" />
                            </span>
                            <span v-if="errori.importo_inquilino || erroreImporto" class="block text-xs text-rose-600" data-testid="errore-importo">{{ erroreImporto ?? errori.importo_inquilino }}</span>
                        </label>
                        <div class="space-y-1 text-xs">
                            <span :class="TITOLO_GRUPPO">A {{ riga.a_chi }}, {{ riga.parte < 0 ? 'che glielo dà' : 'che lo rimborsa' }}</span>
                            <div class="flex h-9 items-center rounded-md border border-slate-200 bg-slate-50 px-3 text-sm tabular-nums dark:border-slate-700 dark:bg-slate-900">
                                {{ euro(riga.parte - allInquilino('due_importi', riga.parte, scritto)) }}
                            </div>
                        </div>
                    </div>
                </div>
                <div :class="GRUPPO">
                    <label :class="TITOLO_GRUPPO" for="perche-senza-rate">Perché (resta nel registro)</label>
                    <Textarea id="perche-senza-rate" v-model="nota" maxlength="1000" rows="2" class="text-sm" :disabled="riga.chiuso" data-testid="perche" />
                    <p v-if="riga.chiuso" :class="AIUTO">L'esercizio è chiuso: la scelta non si cambia.</p>
                    <span v-if="errori.scelta" class="block text-xs text-rose-600">{{ errori.scelta }}</span>
                </div>
            </div>
            <div :class="PIEDE">
                <div :class="RIEPILOGO" class="tabular-nums" data-testid="piede-senza-rate">{{ piede }}</div>
                <div :class="PULSANTI">
                    <button type="button" :class="PULSANTE" @click="emit('chiudi')">Annulla</button>
                    <button type="button" :class="PRINCIPALE" :disabled="riga.chiuso || inCorso || !!erroreImporto" data-testid="salva-senza-rate" @click="salva">Salva</button>
                </div>
            </div>
        </DialogContent>
    </Dialog>
</template>
