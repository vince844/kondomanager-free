<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * «Chiudi i lavori» (Coda 1037, decisione 1348): chiede il giorno in cui sono finiti, al più oggi, e prima del clic dice le cifre del conguaglio e in
 * quale rendiconto va. Le cifre le calcola il server con quel giorno (`GestioneController::lavori`), e si aggiornano a ogni giorno scelto. Un giorno che
 * non si può (prima dell'inizio, dopo oggi, un anno approvato con i lavori in corso) lo dice il rifiuto, e il pulsante resta spento.
 * Si apre dal menu della riga dell'elenco delle gestioni, da «Modifica gestione», dalla scheda del conguaglio e dai controlli del rendiconto.
 */
import { computed, ref, watch } from 'vue';
import axios from 'axios';
import { router } from '@inertiajs/vue3';
import { AlertCircle, AlertTriangle, Flag, LoaderCircle } from 'lucide-vue-next';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import CampoGiorno from '@/components/CampoGiorno.vue';
import { usePermission } from '@/composables/permissions';
import { useCurrencyFormatter } from '@/composables/useCurrencyFormatter';
import { giornoItaliano, oggiDiRoma } from '@/lib/giorno';
import { frasePerPersona, nomeDelConguaglio, type AnteprimaDeiLavori } from '@/lib/gestionale/gestioni/lavori';

const props = defineProps<{ open: boolean; condominioId: number; esercizioId: number; gestioneId: number; nome?: string }>();
const emit = defineEmits<{ 'update:open': [boolean] }>();

const { generateRoute } = usePermission();
const { euro } = useCurrencyFormatter();

const giorno = ref('');
const anteprima = ref<AnteprimaDeiLavori | null>(null);
const leggo = ref(false);
const chiudo = ref(false);
const oggi = oggiDiRoma();
let ultima = 0;

const parametri = computed(() => ({ condominio: props.condominioId, esercizio: props.esercizioId, gestione: props.gestioneId }));

async function leggi() {
    const questa = ++ultima;
    leggo.value = true;
    try {
        const r = (await axios.get(route(generateRoute('gestionale.esercizi.gestioni.lavori'), parametri.value), { params: { giorno: giorno.value } })).data as AnteprimaDeiLavori;
        // Una risposta arrivata dopo quella di un giorno scelto più tardi non la copre.
        if (questa === ultima) anteprima.value = r;
    } catch {
        if (questa === ultima) anteprima.value = { nome: props.nome ?? '', rifiuto: 'Le cifre non si leggono adesso: riprova fra poco.' };
    } finally {
        if (questa === ultima) leggo.value = false;
    }
}

// Ogni volta che la finestra si apre il giorno è vuoto, e il server dice il nome e l'inizio (la scheda del conguaglio non li ha).
watch(() => props.open, (aperta) => {
    if (!aperta) return;
    giorno.value = '';
    anteprima.value = null;
    leggi();
}, { immediate: true });
watch(giorno, () => { if (props.open) leggi(); });

const nome = computed(() => anteprima.value?.nome || props.nome || '');
const cifre = computed(() => (giorno.value && !anteprima.value?.rifiuto ? anteprima.value?.cifre ?? null : null));
const pronta = computed(() => !!giorno.value && !leggo.value && !!anteprima.value && !anteprima.value.rifiuto && !!anteprima.value.rendiconto);

function chiudi() {
    if (!pronta.value || chiudo.value) return;
    chiudo.value = true;
    router.post(route(generateRoute('gestionale.esercizi.gestioni.chiudi-i-lavori'), parametri.value), { data_fine: giorno.value }, {
        preserveScroll: true,
        onSuccess: (page: any) => {
            const m = page.props?.flash?.message;
            // Un rifiuto arrivato al clic (qualcuno ha cambiato qualcosa nel frattempo) resta nella finestra, dove si legge.
            if (m?.type === 'error') anteprima.value = { ...(anteprima.value ?? { nome: nome.value }), rifiuto: m.message };
            else emit('update:open', false);
        },
        onFinish: () => { chiudo.value = false; },
    });
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="sm:max-w-[560px]" data-test="chiudi-lavori-finestra">
            <DialogHeader>
                <DialogTitle>Chiudi i lavori · {{ nome }}</DialogTitle>
                <DialogDescription :class="anteprima?.dal ? '' : 'sr-only'">
                    {{ anteprima?.dal ? `In corso dal ${giornoItaliano(anteprima.dal)}.` : 'Il giorno in cui sono finiti i lavori, e il conguaglio che ne viene.' }}
                </DialogDescription>
            </DialogHeader>

            <div class="grid gap-4">
                <div class="grid gap-1.5">
                    <span class="text-sm font-medium text-slate-900 dark:text-slate-100">Il giorno in cui sono finiti</span>
                    <CampoGiorno v-model="giorno" :max="oggi" :min="anteprima?.dal ?? undefined" aria-label="Il giorno in cui sono finiti i lavori"
                        data-testid="chiudi-lavori-giorno" class="h-[30px] max-w-[160px] text-[13px]" />
                    <p class="text-xs text-slate-500 dark:text-slate-400">Al più oggi. Il giorno decide l'anno del conguaglio: quello che lo contiene.</p>
                </div>

                <div v-if="anteprima?.rifiuto" class="flex items-start gap-2 rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800 dark:border-red-900/60 dark:bg-red-950/40 dark:text-red-300"
                    role="alert" data-test="chiudi-lavori-rifiuto">
                    <AlertCircle class="mt-0.5 h-4 w-4 shrink-0" /><span>{{ anteprima.rifiuto }}</span>
                </div>

                <div v-else-if="cifre" class="grid gap-2" data-test="chiudi-lavori-cifre">
                    <span class="text-sm font-medium text-slate-900 dark:text-slate-100">Il conguaglio</span>
                    <p v-if="cifre.non_calcolabile" class="text-sm text-slate-600 dark:text-slate-400">{{ cifre.non_calcolabile }}</p>
                    <template v-else>
                        <dl class="grid grid-cols-3 gap-3 rounded-md border border-slate-200 px-3 py-2.5 dark:border-slate-800">
                            <div><dt class="text-[11px] text-slate-500 dark:text-slate-400">Spesi</dt><dd class="text-[15px] font-semibold tabular-nums text-slate-900 dark:text-white">{{ euro(cifre.spesi) }}</dd></div>
                            <div><dt class="text-[11px] text-slate-500 dark:text-slate-400">Chiesti con le rate</dt><dd class="text-[15px] font-semibold tabular-nums text-slate-900 dark:text-white">{{ euro(cifre.chiesti) }}</dd></div>
                            <div><dt class="text-[11px] text-slate-500 dark:text-slate-400">{{ nomeDelConguaglio(cifre.conguaglio) }}</dt>
                                <dd class="text-[15px] font-semibold tabular-nums" :class="cifre.conguaglio < 0 ? 'text-emerald-700 dark:text-emerald-400' : cifre.conguaglio > 0 ? 'text-rose-700 dark:text-rose-400' : 'text-slate-900 dark:text-white'"
                                    data-test="chiudi-lavori-conguaglio">{{ euro(Math.abs(cifre.conguaglio)) }}</dd></div>
                        </dl>
                        <p class="text-xs text-slate-500 dark:text-slate-400" data-test="chiudi-lavori-persone">{{ frasePerPersona(cifre, anteprima?.rendiconto) }}</p>
                    </template>
                </div>

                <div v-if="!anteprima?.rifiuto && giorno && anteprima?.acconti?.length" class="grid gap-1.5" data-test="chiudi-lavori-acconti">
                    <div v-for="(a, i) in anteprima.acconti" :key="'acconto' + i" class="flex items-start gap-2 rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/30 dark:text-amber-200"
                        data-test="chiudi-lavori-acconto">
                        <AlertTriangle class="mt-0.5 h-4 w-4 shrink-0" /><span><b class="block font-semibold">{{ a.titolo }}</b>{{ a.frase }}</span>
                    </div>
                </div>

                <div v-if="!anteprima?.rifiuto && giorno && anteprima?.avvisi?.length" class="grid gap-1.5">
                    <div v-for="(a, i) in anteprima.avvisi" :key="i" class="flex items-start gap-2 rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/30 dark:text-amber-200"
                        data-test="chiudi-lavori-avviso">
                        <AlertTriangle class="mt-0.5 h-4 w-4 shrink-0" /><span>{{ a }}</span>
                    </div>
                </div>
            </div>

            <DialogFooter class="items-center gap-2 sm:justify-between">
                <span class="mr-auto inline-flex items-center gap-1.5 text-sm text-slate-500 dark:text-slate-400" data-test="chiudi-lavori-piede">
                    <LoaderCircle v-if="leggo" class="h-3.5 w-3.5 animate-spin" />
                    <span v-if="pronta">Il conguaglio va nel <b class="font-semibold text-slate-900 dark:text-white">rendiconto {{ anteprima?.rendiconto }}</b>.</span>
                </span>
                <div class="flex gap-2">
                    <Button type="button" variant="outline" class="h-[30px]" :disabled="chiudo" @click="emit('update:open', false)">Annulla</Button>
                    <Button type="button" class="h-[30px] gap-1.5 bg-neutral-950 text-white hover:bg-neutral-800 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
                        :disabled="!pronta || chiudo" data-test="chiudi-lavori-conferma" @click="chiudi">
                        <LoaderCircle v-if="chiudo" class="h-4 w-4 animate-spin" /><Flag v-else class="h-4 w-4" />
                        Chiudi i lavori
                    </Button>
                </div>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
