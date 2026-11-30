<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La finestra «Email ferme»: le email in attesa da più di 3 giorni di un condominio (o dello studio, senza condominio), che non partono finché chi lavora
 * non sceglie. Si apre dal compito dell'Action inbox («Scegli quali mandare») e dal collegamento «decidi nell'Action inbox» delle schermate del registro
 * degli invii.
 *
 * - Lo standard delle finestre: ancorata in alto, il contenuto scorre dentro; i gruppi con il titolo piccolo e grigio («Ricevute degli incassi · 3»); il
 *   riepilogo fisso in fondo accanto a «Chiudi», «Non mandare» e «Manda le spuntate», con il segno piccolo del lavoro in corso.
 * - Tutte spuntate all'apertura: si tolgono quelle da non mandare. Una riga che decide un altro non ha la casella e dice chi decide; una che non c'è più
 *   nemmeno, e se ne va con le altre.
 * - «Manda le spuntate»: le spuntate partono, le altre di chi guarda no. «Non mandare» chiede conferma nel riepilogo, poi non ne manda nessuna.
 * - Chi non decide niente legge «avvisa l'amministratore dello studio» e ha solo «Chiudi».
 *
 * L'elenco e le decisioni passano da un JSON (`axios`, `EmailFermeController`); il server ricontrolla riga per riga chi decide.
 */
import { computed, ref, watch } from 'vue';
import axios from 'axios';
import { AlertTriangle, BookOpen, Loader, Mail } from 'lucide-vue-next';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import EmailFermeGuide from '@/components/guides/EmailFermeGuide.vue';
import { ARANCIO, CONTENUTO, CORPO, PIEDE, PRINCIPALE, PULSANTE, PULSANTI, RIEPILOGO, TESTA } from '@/components/assemblee/verbale/finestra';
import {
    AVVISA_L_AMMINISTRATORE, DESCRIZIONE, cifraDellaRiga, NESSUNA, NON_C_E_PIU, RICONTROLLA, confermaDiNonMandare, corpoDiManda, corpoDiNonMandare, decidibili,
    esitoDellaDecisione, gruppiDellElenco, messaggioDellErrore, parametriDellElenco, partiDellaRiga, riepilogo, sottoDellaRiga, spuntateDiSerie, titoloDellaFinestra,
    type ElencoFerme, type RichiestaFerme, type RigaFerma,
} from '@/lib/coda/emailFerme';

const props = defineProps<{ open: boolean; richiesta: RichiestaFerme }>();
const emit = defineEmits<{ (e: 'update:open', v: boolean): void; (e: 'deciso', frase: string): void }>();

const elenco = ref<ElencoFerme | null>(null);
const spuntate = ref<string[]>([]);
const errore = ref<string | null>(null);
const inCorso = ref(false);
const conferma = ref(false);
const guida = ref(false);

const righe = computed(() => elenco.value?.righe ?? []);
const gruppi = computed(() => gruppiDellElenco(righe.value));
const titolo = computed(() => titoloDellaFinestra(righe.value));
const decide = computed(() => decidibili(righe.value).length > 0);
const testoDelRiepilogo = computed(() => {
    if (!elenco.value) return 'Carico le email ferme…';
    if (!righe.value.length) return NESSUNA;
    if (!decide.value) return 'Qui non decidi tu: non parte niente.';

    return conferma.value ? confermaDiNonMandare(righe.value) : riepilogo(righe.value, spuntate.value);
});
const puoMandare = computed(() => !inCorso.value && corpoDiManda(righe.value, spuntate.value).ids.length > 0);

watch(() => props.open, async (aperta) => {
    if (!aperta) return;
    elenco.value = null;
    errore.value = null;
    conferma.value = false;
    spuntate.value = [];
    try {
        const r = await axios.get(route('admin.email-ferme.index'), { params: parametriDellElenco(props.richiesta) });
        elenco.value = r.data as ElencoFerme;
        spuntate.value = spuntateDiSerie(elenco.value.righe);
    } catch (e) {
        elenco.value = { righe: [], puo_decidere: false, totale: 0 };
        errore.value = messaggioDellErrore(e, 'L\'elenco non si è caricato. Riprova.');
    }
}, { immediate: true });

function alterna(r: RigaFerma, si: boolean) {
    conferma.value = false;
    spuntate.value = si ? [...new Set([...spuntate.value, r.chiave])] : spuntate.value.filter((c) => c !== r.chiave);
}

async function decidi(rotta: string, corpo: Record<string, number[]>) {
    inCorso.value = true;
    errore.value = null;
    try {
        const r = await axios.post(route(rotta), corpo);
        emit('deciso', esitoDellaDecisione(r.data as { mandate: number; non_mandate: number }));
        emit('update:open', false);
    } catch (e) {
        errore.value = messaggioDellErrore(e, 'La scelta non è stata salvata. Riprova.');
    } finally {
        inCorso.value = false;
        conferma.value = false;
    }
}

const manda = () => puoMandare.value && decidi('admin.email-ferme.manda', corpoDiManda(righe.value, spuntate.value));
function nonMandare() {
    if (inCorso.value) return;
    if (!conferma.value) {
        conferma.value = true;
        return;
    }
    void decidi('admin.email-ferme.non-mandare', corpoDiNonMandare(righe.value));
}

const BADGE = 'inline-flex items-center rounded-md border px-1.5 py-px text-xs font-medium';
</script>

<template>
    <Dialog :open="open" @update:open="$emit('update:open', $event)">
        <!-- Lo standard delle finestre: ancorata in alto, il contenuto scorre dentro, il riepilogo e i pulsanti fissi in fondo. -->
        <DialogContent :class="[CONTENUTO, 'sm:max-w-[640px]']" data-testid="finestra-email-ferme" @open-auto-focus.prevent>
            <DialogHeader :class="TESTA">
                <DialogTitle class="flex items-center gap-2"><Mail class="h-4 w-4 shrink-0" /> {{ titolo }}</DialogTitle>
                <DialogDescription class="flex flex-wrap items-center gap-x-3 gap-y-1">
                    <span>{{ DESCRIZIONE }}</span>
                    <button type="button" data-testid="guida-email-ferme" class="inline-flex items-center gap-1 text-xs font-semibold text-indigo-600 hover:underline dark:text-indigo-400"
                        @click="guida = true"><BookOpen class="h-3.5 w-3.5" /> Guida</button>
                </DialogDescription>
            </DialogHeader>

            <div :class="[CORPO, 'min-w-0 px-0']" data-testid="corpo-email-ferme">
                <div v-if="elenco && righe.length && !decide" :class="[ARANCIO, 'mx-5 my-3']" data-testid="avvisa-l-amministratore">
                    <AlertTriangle class="h-4 w-4 shrink-0" /> <span>{{ AVVISA_L_AMMINISTRATORE }}</span>
                </div>
                <p v-if="elenco && !righe.length && !errore" class="px-5 py-6 text-sm text-slate-500 dark:text-slate-400">{{ NESSUNA }}</p>

                <template v-for="g in gruppi" :key="g.titolo">
                    <div class="border-b border-slate-100 bg-slate-50 px-5 py-2 text-xs font-semibold text-slate-500 dark:border-slate-800 dark:bg-slate-900/60 dark:text-slate-400"
                        data-testid="gruppo-email-ferme">{{ g.titolo }} · {{ g.righe.length }}</div>
                    <label v-for="r in g.righe" :key="r.chiave" data-testid="riga-email-ferma"
                        class="grid grid-cols-[1.125rem_minmax(0,1fr)_auto] items-center gap-3 border-b border-slate-100 px-5 py-3 last:border-b-0 dark:border-slate-800"
                        :class="r.si_puo_mandare && r.puo_decidere ? 'cursor-pointer hover:bg-slate-50/70 dark:hover:bg-slate-800/40' : ''">
                        <Checkbox v-if="r.si_puo_mandare && r.puo_decidere" data-testid="casella-ferma" :model-value="spuntate.includes(r.chiave)" :disabled="inCorso"
                            :aria-label="`Manda: ${partiDellaRiga(r).titolo}`" @update:model-value="(v: boolean | 'indeterminate') => alterna(r, v === true)" />
                        <span v-else class="h-4 w-4" aria-hidden="true"></span>
                        <span class="min-w-0">
                            <span class="block truncate text-sm font-medium text-slate-900 dark:text-white" :title="r.argomento">{{ partiDellaRiga(r).titolo }}</span>
                            <span class="mt-0.5 flex flex-wrap items-center gap-1.5 text-xs text-slate-500 dark:text-slate-400">
                                <span v-if="sottoDellaRiga(r)">{{ sottoDellaRiga(r) }}</span>
                                <span v-if="r.nota" :class="[BADGE, 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-300']"
                                    :title="r.nota">{{ RICONTROLLA }}</span>
                                <span v-if="r.esiste && r.non_parte" data-testid="non-parte-ferma" :class="[BADGE, 'border-slate-200 bg-slate-50 text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300']">{{ r.non_parte }}</span>
                                <span v-if="!r.esiste" :class="[BADGE, 'border-rose-200 bg-rose-50 text-rose-700 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-300']">{{ NON_C_E_PIU }}</span>
                                <span v-else-if="!r.puo_decidere && r.chi_decide" :class="[BADGE, 'border-slate-200 bg-slate-50 text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300']">{{ r.chi_decide }}</span>
                                <span v-if="r.condominio && richiesta.condominio === null">· {{ r.condominio.nome }}</span>
                            </span>
                        </span>
                        <span class="whitespace-nowrap text-right text-sm tabular-nums text-slate-700 dark:text-slate-200" data-testid="cifra-ferma">{{ cifraDellaRiga(r) }}</span>
                    </label>
                </template>
                <p v-if="errore" class="px-5 py-3 text-sm text-rose-700 dark:text-rose-400" data-testid="errore-email-ferme">{{ errore }}</p>
            </div>

            <div :class="PIEDE" data-testid="piede-email-ferme">
                <p :class="RIEPILOGO" data-testid="riepilogo-email-ferme" aria-live="polite">
                    <Loader v-if="inCorso || !elenco" class="h-3.5 w-3.5 shrink-0 animate-spin text-slate-400" aria-hidden="true" />
                    <Mail v-else class="h-3.5 w-3.5 shrink-0 text-slate-400" aria-hidden="true" />
                    <span>{{ testoDelRiepilogo }}</span>
                </p>
                <div :class="PULSANTI">
                    <button type="button" :class="PULSANTE" class="h-9 px-3.5 text-sm" data-testid="chiudi-email-ferme" @click="$emit('update:open', false)">Chiudi</button>
                    <template v-if="decide">
                        <button type="button" :class="PULSANTE" class="h-9 px-3.5 text-sm"
                            :data-conferma="conferma ? 'true' : 'false'" :disabled="inCorso" data-testid="non-mandare" @click="nonMandare">{{ conferma ? 'Sì, non mandare' : 'Non mandare' }}</button>
                        <button type="button" :class="PRINCIPALE" :disabled="!puoMandare" data-testid="manda-le-spuntate" @click="manda">
                            <Mail class="h-4 w-4" /> Manda le spuntate
                        </button>
                    </template>
                </div>
            </div>
        </DialogContent>
    </Dialog>
    <EmailFermeGuide v-model:open="guida" />
</template>
