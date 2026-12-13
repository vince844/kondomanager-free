<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { ref, watch, computed } from 'vue';
import { Label } from '@/components/ui/label';
import { Button } from '@/components/ui/button';
import { ShieldAlert, TriangleAlert, Unlock, CheckCircle2, Wallet } from 'lucide-vue-next';
import vSelect from 'vue-select';
import { useCurrencyFormatter } from '@/composables/useCurrencyFormatter';
import { useFondiRiserva, type FondoRiserva } from '@/composables/useFondiRiserva';

interface VoceInSforo {
    id: number;
    nome: string;
    sforoLordoCents: number;
    giaVersatoCents: number;
    residuoNettoStimatoCents: number;
}

const { euro } = useCurrencyFormatter();

const props = defineProps<{
    show: boolean;
    sforoTotale: number;
    vociInSforo: VoceInSforo[];
    hasSpesePrivate: boolean;
    fondiRiserva: FondoRiserva[];
    isProcessing: boolean;
    /**
     * Decisione 1274 (1): la fattura ha anche una spesa urgente fuori preventivo (la riga «Fuori preventivo» con «Intervento d'urgenza», art. 1135 c.c.),
     * in centesimi. Con quella le due strade restano, ma la finestra lo sa: «Lavori urgenti» è la consigliata (non già scelta) e dice che si ratifica
     * tutta la fattura, «Spesa ordinaria» dice che la spesa urgente va comunque ratificata e solo la parte oltre il preventivo si approva con il rendiconto.
     */
    imprevistoUrgenteCents?: number;
}>();

const conImprevistoUrgente = computed(() => (props.imprevistoUrgenteCents ?? 0) > 0);

// Voci con già-versato attivo: solo per queste il piano integrativo chiede meno dello sforo, perché il
// motore toglie il già versato nella parte che il piano chiede della voce alzata alla spesa
// (`residuoNettoStimatoCents`, calcolato dalla pagina della fattura) — vale la pena spiegarlo solo qui.
const vociConGiaVersato = computed(() => props.vociInSforo.filter(v => v.giaVersatoCents > 0));

const emit = defineEmits<{
    (e: 'update:show', value: boolean): void;
    (e: 'confirm', payload: { strada: StradaDelloSforo; strategia: 'conguaglio_fine_anno' | 'rata_integrativa' | 'fondo_riserva', fondoId: number | null, motivazione: string }): void;
}>();

// ---------------------------------------------------------------------------
// Stato interno
// ---------------------------------------------------------------------------
// Coda 1014 (decisione 1264 (2)): lo sforo ha due strade, e nessuna è già scelta. Con i lavori urgenti (art. 1135 c.c.) la motivazione è obbligatoria e
// l'assemblea ratifica; con la spesa ordinaria oltre il preventivo la nota è facoltativa e la spesa si approva con il rendiconto, senza compiti.
type StradaDelloSforo = 'urgente' | 'rendiconto';
const strada = ref<StradaDelloSforo | null>(null);
const overrideStrategia = ref<'conguaglio_fine_anno' | 'rata_integrativa' | 'fondo_riserva'>('conguaglio_fine_anno');
const overrideFondoId   = ref<number | null>(null);
const overrideMotivazione = ref('');

// ---------------------------------------------------------------------------
// Fondi utilizzabili — logica condivisa via composable
// ---------------------------------------------------------------------------
const fondiRiservaRef = computed(() => props.fondiRiserva ?? []);
const { fondiUtilizzabili } = useFondiRiserva(fondiRiservaRef);

// ---------------------------------------------------------------------------
// Watchers
// ---------------------------------------------------------------------------

// Rilievo B1 dello scettico della tappa 2: strategia, fondo e testo sono dei lavori urgenti. Al cambio di strada si azzerano: il menu del fondo con
// l'asterisco non resta a video sulla spesa ordinaria, e la nota «aumento ISTAT» non vale come motivazione dell'urgenza se si torna indietro.
watch(strada, () => {
    overrideStrategia.value = 'conguaglio_fine_anno';
    overrideFondoId.value   = null;
    overrideMotivazione.value = '';
});

// Reset dello stato quando la modale si apre
watch(() => props.show, (isOpen) => {
    if (isOpen) {
        strada.value = null;
        overrideStrategia.value = 'conguaglio_fine_anno';
        overrideFondoId.value   = null;
        overrideMotivazione.value = '';
    }
});

// Se in background compaiono spese private, il fondo riserva non è più disponibile
watch(() => props.hasSpesePrivate, (newVal) => {
    if (newVal && overrideStrategia.value === 'fondo_riserva') {
        overrideStrategia.value = 'conguaglio_fine_anno';
        overrideFondoId.value   = null;
    }
});

// ---------------------------------------------------------------------------
// Computed
// ---------------------------------------------------------------------------
// Che cosa manca per registrare, a parole accanto a «Conferma e registra»: il corpo della finestra scorre, e il campo da riempire può stare sotto il bordo.
const cheCosaManca = computed<string | null>(() => {
    if (strada.value === null) return 'Scegli come si approva lo sforo.';
    // La spesa ordinaria: la nota è facoltativa, la strategia è l'attesa del conguaglio (si approva con il rendiconto).
    if (strada.value === 'rendiconto') return null;
    const manca = [
        ...(overrideStrategia.value === 'fondo_riserva' && !overrideFondoId.value ? ['scegli il fondo'] : []),
        ...(overrideMotivazione.value.length < 10 ? ['scrivi la motivazione dell\'urgenza (almeno 10 caratteri)'] : []),
    ];

    return manca.length > 0 ? `Per registrare ${manca.join(' e ')}.` : null;
});
const isValid = computed(() => cheCosaManca.value === null);

// ---------------------------------------------------------------------------
// Handlers
// ---------------------------------------------------------------------------
const handleCancel  = () => emit('update:show', false);

const handleConfirm = () => {
    if (!isValid.value) return;
    if (strada.value === 'rendiconto') {
        emit('confirm', { strada: 'rendiconto', strategia: 'conguaglio_fine_anno', fondoId: null, motivazione: overrideMotivazione.value.trim() });
        return;
    }
    emit('confirm', {
        strada:      'urgente',
        strategia:   overrideStrategia.value,
        fondoId:     overrideStrategia.value === 'fondo_riserva' ? overrideFondoId.value : null,
        motivazione: overrideMotivazione.value,
    });
};
</script>

<template>
    <Teleport to="body">
        <div v-if="show" class="fixed inset-0 bg-slate-900/60 dark:bg-slate-950/70 backdrop-blur-sm z-50 flex items-center justify-center p-4">
            <div class="bg-white dark:bg-slate-900 rounded-2xl shadow-2xl w-full max-w-4xl flex flex-col max-h-[90vh] overflow-hidden border border-slate-200 dark:border-slate-800">

                <!-- Header -->
                <div class="bg-rose-50 dark:bg-rose-950/30 p-7 border-b border-rose-100 dark:border-rose-900/30 flex items-start gap-4 shrink-0">
                    <div class="bg-rose-100 dark:bg-rose-900/50 p-2.5 rounded-xl shrink-0">
                        <ShieldAlert class="w-6 h-6 text-rose-600 dark:text-rose-400" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <h3 class="font-black text-rose-900 dark:text-rose-100 text-lg">Spesa oltre il preventivo</h3>
                        <!-- Sotto, la voce con la cifra; con più voci una riga per voce (decisione 1333). -->
                        <ul class="mt-1 space-y-0.5" data-testid="voci-oltre-il-preventivo">
                            <li v-for="v in vociInSforo" :key="v.id" class="text-xs text-rose-700/80 dark:text-rose-200/80">
                                {{ v.nome }}: <span class="font-bold">{{ euro(v.sforoLordoCents) }}</span> in più del preventivo
                            </li>
                        </ul>
                        <p v-if="vociInSforo.length === 0" class="text-xs text-rose-700/80 dark:text-rose-200/80 mt-1">
                            <span class="font-bold">{{ euro(sforoTotale) }}</span> in più del preventivo
                        </p>
                    </div>
                </div>

                <!-- Il corpo scorre e i pulsanti restano in vista: con «Lavori urgenti» e «Fondo di riserva» la finestra è più alta di uno schermo da portatile. -->
                <div class="p-7 space-y-6 overflow-y-auto flex-1 min-h-0" data-testid="corpo-dello-sforo">

                    <!-- Coda 1014: le due strade dello sforo, a scheda; nessuna è già scelta -->
                    <div class="space-y-3" data-testid="strada-dello-sforo">
                        <h4 class="text-sm font-bold text-slate-600 dark:text-slate-300">Come si approva questo sforo? *</h4>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <label class="flex flex-col p-5 rounded-xl border cursor-pointer transition-all relative h-full"
                                :class="strada === 'rendiconto'
                                    ? 'bg-blue-50 border-blue-400 dark:bg-blue-900/20 dark:border-blue-600 shadow-md ring-1 ring-blue-400'
                                    : 'border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-800'">
                                <div class="flex items-start justify-between w-full mb-3">
                                    <div class="font-black text-sm"
                                        :class="strada === 'rendiconto' ? 'text-blue-800 dark:text-blue-200' : 'text-slate-700 dark:text-slate-200'">
                                        Spesa ordinaria oltre il preventivo: si approva con il rendiconto
                                    </div>
                                    <input type="radio" v-model="strada" value="rendiconto"
                                        class="w-4 h-4 mt-0.5 accent-neutral-950 dark:accent-white shrink-0" />
                                </div>
                                <p class="text-xs leading-relaxed flex-1"
                                    :class="strada === 'rendiconto' ? 'text-blue-700/80 dark:text-blue-400/80' : 'text-slate-500 dark:text-slate-400'">
                                    <template v-if="conImprevistoUrgente">
                                        <span data-testid="frase-della-fattura-mista">
                                            La spesa urgente fuori preventivo, {{ euro(imprevistoUrgenteCents ?? 0) }}, va comunque ratificata: nascono la convocazione e la ratifica.
                                            I {{ euro(sforoTotale) }} oltre il preventivo si approvano con il rendiconto.
                                        </span>
                                    </template>
                                    <template v-else>
                                        Per un'utenza o una pulizia che costa più del previsto. La nota è facoltativa, la fattura si paga come ogni spesa ordinaria e non nasce nessun compito per l'assemblea.
                                    </template>
                                </p>
                            </label>

                            <label class="flex flex-col p-5 rounded-xl border cursor-pointer transition-all relative h-full"
                                :class="strada === 'urgente'
                                    ? 'bg-rose-50 border-rose-400 dark:bg-rose-900/20 dark:border-rose-600 shadow-md ring-1 ring-rose-400'
                                    : 'border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-800'">
                                <div class="flex items-start justify-between w-full mb-3">
                                    <div class="font-black text-sm"
                                        :class="strada === 'urgente' ? 'text-rose-800 dark:text-rose-200' : 'text-slate-700 dark:text-slate-200'">
                                        Lavori urgenti (art. 1135 c.c.)
                                        <span v-if="conImprevistoUrgente" class="ml-1.5 inline-block align-middle text-xs font-semibold px-1.5 py-0.5 rounded-md bg-emerald-50 text-emerald-700 border border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-900"
                                            data-testid="strada-consigliata">Consigliata</span>
                                    </div>
                                    <input type="radio" v-model="strada" value="urgente"
                                        class="w-4 h-4 mt-0.5 accent-neutral-950 dark:accent-white shrink-0" />
                                </div>
                                <p class="text-xs leading-relaxed flex-1"
                                    :class="strada === 'urgente' ? 'text-rose-700/80 dark:text-rose-300/80' : 'text-slate-500 dark:text-slate-400'">
                                    Scrivi la motivazione dell'urgenza. L'assemblea ratifica la spesa: nello scadenzario nascono la convocazione e la ratifica.
                                    <template v-if="conImprevistoUrgente">
                                        <span class="block mt-1.5" data-testid="urgente-ratifica-tutta">
                                            Si ratifica tutta la fattura: {{ euro((imprevistoUrgenteCents ?? 0) + sforoTotale) }} oltre il preventivo.
                                        </span>
                                    </template>
                                </p>
                            </label>
                        </div>
                    </div>

                    <!-- Strategia di rientro: solo con i lavori urgenti; la spesa ordinaria aspetta il conguaglio del rendiconto -->
                    <div v-if="strada === 'urgente'" class="space-y-3">
                        <h4 class="text-sm font-bold text-slate-600 dark:text-slate-300 flex items-center gap-2">
                            <TriangleAlert class="w-4 h-4 text-slate-500 dark:text-slate-400" /> Scegli la strategia di rientro *
                        </h4>

                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">

                            <!-- 1. Conguaglio -->
                            <label class="flex flex-col p-5 rounded-xl border cursor-pointer transition-all relative h-full"
                                :class="overrideStrategia === 'conguaglio_fine_anno'
                                    ? 'bg-blue-50 border-blue-400 dark:bg-blue-900/20 dark:border-blue-600 shadow-md ring-1 ring-blue-400'
                                    : 'border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-800'">
                                <div class="flex items-start justify-between w-full mb-3">
                                    <div class="font-black text-sm"
                                        :class="overrideStrategia === 'conguaglio_fine_anno' ? 'text-blue-800 dark:text-blue-200' : 'text-slate-700 dark:text-slate-200'">
                                        1. Attesa conguaglio
                                    </div>
                                    <input type="radio" v-model="overrideStrategia" value="conguaglio_fine_anno"
                                        class="w-4 h-4 mt-0.5 accent-neutral-950 dark:accent-white shrink-0" />
                                </div>
                                <p class="text-xs leading-relaxed flex-1"
                                    :class="overrideStrategia === 'conguaglio_fine_anno' ? 'text-blue-700/80 dark:text-blue-400/80' : 'text-slate-500 dark:text-slate-400'">
                                    Registra lo sforo senza una rata. La differenza entra nel conguaglio per persona, calcolato nel rendiconto, se la voce ha una tabella (in una gestione straordinaria, quando l'opera è finita): è una proposta per l'assemblea, il programma non la chiede da solo.
                                </p>
                            </label>

                            <!-- 2. Rata integrativa -->
                            <label class="flex flex-col p-5 rounded-xl border cursor-pointer transition-all relative h-full"
                                :class="overrideStrategia === 'rata_integrativa'
                                    ? 'bg-amber-50 border-amber-400 dark:bg-amber-900/20 dark:border-amber-600 shadow-md ring-1 ring-amber-400'
                                    : 'border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-800'">
                                <div class="flex items-start justify-between w-full mb-3">
                                    <div class="font-black text-sm"
                                        :class="overrideStrategia === 'rata_integrativa' ? 'text-amber-800 dark:text-amber-300' : 'text-slate-700 dark:text-slate-300'">
                                        2. Rata integrativa
                                    </div>
                                    <input type="radio" v-model="overrideStrategia" value="rata_integrativa"
                                        class="w-4 h-4 mt-0.5 text-amber-600 dark:text-amber-400 border-slate-300 dark:border-slate-600 focus:ring-amber-600 shrink-0" />
                                </div>
                                <p class="text-xs leading-relaxed flex-1"
                                    :class="overrideStrategia === 'rata_integrativa' ? 'text-amber-700/80 dark:text-amber-400/80' : 'text-slate-500 dark:text-slate-400'">
                                    Resta un avviso in Dashboard per ricordarti di creare poi il piano rate «Dalle voci del preventivo» (la rata integrativa).
                                </p>
                            </label>

                            <!-- 3. Fondo riserva -->
                            <label class="flex flex-col p-5 rounded-xl border transition-all relative h-full"
                                :class="[
                                    hasSpesePrivate
                                        ? 'opacity-50 cursor-not-allowed bg-slate-50 border-slate-200 dark:bg-slate-900 dark:border-slate-800'
                                        : 'cursor-pointer',
                                    !hasSpesePrivate && overrideStrategia === 'fondo_riserva'
                                        ? 'bg-emerald-50 border-emerald-400 dark:bg-emerald-900/20 dark:border-emerald-600 shadow-md ring-1 ring-emerald-400'
                                        : '',
                                    !hasSpesePrivate && overrideStrategia !== 'fondo_riserva'
                                        ? 'border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-800'
                                        : '',
                                ]">
                                <div class="flex items-start justify-between w-full mb-3">
                                    <div class="font-black text-sm"
                                        :class="overrideStrategia === 'fondo_riserva' && !hasSpesePrivate ? 'text-emerald-800 dark:text-emerald-300' : 'text-slate-700 dark:text-slate-300'">
                                        3. Fondo di riserva
                                    </div>
                                    <input type="radio" v-model="overrideStrategia" value="fondo_riserva"
                                        :disabled="hasSpesePrivate"
                                        class="w-4 h-4 mt-0.5 text-emerald-600 dark:text-emerald-400 border-slate-300 dark:border-slate-600 focus:ring-emerald-600 shrink-0 disabled:opacity-50" />
                                </div>
                                <p class="text-xs leading-relaxed flex-1"
                                    :class="overrideStrategia === 'fondo_riserva' && !hasSpesePrivate ? 'text-emerald-700/80 dark:text-emerald-400/80' : 'text-slate-500 dark:text-slate-400'">
                                    <span v-if="hasSpesePrivate" class="font-bold text-rose-500 dark:text-rose-300 block mb-1">
                                        Bloccato: presenti spese private (ad personam). Non è possibile usare il fondo riserva del condominio.
                                    </span>
                                    <span v-else>
                                        Pianifica la copertura dal fondo. Il fondo si decurta solo alla conferma,
                                        con un giroconto che troverai proposto sulla fattura e nella pagina Giroconti.
                                    </span>
                                </p>
                            </label>
                        </div>
                    </div>

                    <!-- Già-versato: la cifra che chiederà il piano integrativo, e il piano base da ricalcolare -->
                    <Transition
                        enter-active-class="transition-all duration-300 ease-out"
                        enter-from-class="opacity-0 -translate-y-4"
                        enter-to-class="opacity-100 translate-y-0">
                        <div v-if="strada === 'urgente' && overrideStrategia === 'rata_integrativa' && vociConGiaVersato.length > 0"
                            class="bg-indigo-50 dark:bg-indigo-950/20 border border-indigo-200 dark:border-indigo-900/40 rounded-xl p-4 space-y-2.5">
                            <div class="flex items-start gap-2.5">
                                <Wallet class="w-4 h-4 text-indigo-600 dark:text-indigo-400 shrink-0 mt-0.5" />
                                <p class="text-xs text-indigo-800 dark:text-indigo-300 leading-relaxed" data-testid="integrativo-gia-versato">
                                    <span v-if="vociConGiaVersato.length === 1">Questa voce ha</span>
                                    <span v-else>Queste voci hanno</span>
                                    un già versato: il piano integrativo lo toglie solo nella parte che chiede della voce, e chiede circa:
                                </p>
                            </div>
                            <div class="space-y-1.5 pl-6">
                                <div v-for="v in vociConGiaVersato" :key="v.id"
                                    class="flex items-center justify-between gap-3 text-xs">
                                    <span class="text-indigo-700/80 dark:text-indigo-400/80 truncate">{{ v.nome }}</span>
                                    <span class="shrink-0 tabular-nums font-black text-indigo-800 dark:text-indigo-200">{{ euro(v.residuoNettoStimatoCents) }}</span>
                                </div>
                            </div>
                            <p class="text-xs text-indigo-700/80 dark:text-indigo-400/80 pl-6 leading-relaxed" data-testid="integrativo-ricalcola-base">
                                Il piano base va ricalcolato: ha tolto il già versato sulla voce di prima, e senza il ricalcolo una parte della spesa
                                non la chiede nessun piano.
                            </p>
                            <p class="text-xs text-indigo-500/80 dark:text-indigo-300/70 pl-6 leading-relaxed">
                                Stima: presume che questa fattura sia tutta la spesa della voce. La cifra esatta la calcola il programma quando generi il piano.
                            </p>
                        </div>
                    </Transition>

                    <!-- Citazione legale -->
                    <p v-if="strada === 'urgente'" class="text-xs text-slate-500 dark:text-slate-400 leading-relaxed italic border-l-4 border-rose-200 dark:border-rose-900 pl-4">
                        "L'amministratore non può ordinare lavori di manutenzione straordinaria, salvo carattere urgente..." — Art. 1135 c.c.
                    </p>

                    <!-- Selezione fondo -->
                    <Transition
                        enter-active-class="transition-all duration-300 ease-out"
                        enter-from-class="opacity-0 -translate-y-4"
                        enter-to-class="opacity-100 translate-y-0">
                        <div v-if="strada === 'urgente' && overrideStrategia === 'fondo_riserva'">
                            <Label class="text-xs font-bold text-slate-700 dark:text-slate-200 mb-2 block">
                                Seleziona il fondo da utilizzare *
                            </Label>
                            <v-select
                                v-model="overrideFondoId"
                                :options="fondiUtilizzabili"
                                label="nome"
                                :reduce="(f: FondoRiserva) => f.id"
                                placeholder="Cerca il fondo contabile..."
                                append-to-body>
                                <template #option="{ nome, saldo_attuale, is_override_assemblea }">
                                    <div class="flex justify-between items-center py-1">
                                        <div class="flex flex-col">
                                            <span class="font-bold text-sm">{{ nome }}</span>
                                            <div class="mt-1">
                                                <span v-if="is_override_assemblea"
                                                    class="inline-flex items-center gap-1 text-xs font-semibold text-purple-700 dark:text-purple-300 bg-purple-50 dark:bg-purple-950/40 px-1.5 py-0.5 rounded-md">
                                                    <Unlock class="w-3 h-3" /> Sbloccato (deroga)
                                                </span>
                                                <span v-else
                                                    class="inline-flex items-center gap-1 text-xs font-semibold text-emerald-700 dark:text-emerald-300 bg-emerald-50 dark:bg-emerald-950/40 px-1.5 py-0.5 rounded-md">
                                                    <CheckCircle2 class="w-3 h-3" /> Libero
                                                </span>
                                            </div>
                                        </div>
                                        <span class="text-xs font-bold px-2 py-1 rounded-md border text-emerald-700 dark:text-emerald-300 bg-emerald-50 dark:bg-emerald-950/40 border-emerald-200 dark:border-emerald-800 shadow-sm ml-4">
                                            {{ euro(saldo_attuale) }}
                                        </span>
                                    </div>
                                </template>
                                <template #selected-option="{ nome }">
                                    <div class="flex justify-between items-center w-full pr-2">
                                        <span class="font-bold text-sm">{{ nome }}</span>
                                    </div>
                                </template>
                            </v-select>
                        </div>
                    </Transition>

                    <!-- Motivazione dei lavori urgenti, oppure nota facoltativa della spesa ordinaria -->
                    <div v-if="strada === 'rendiconto'">
                        <Label class="text-xs font-bold text-slate-700 dark:text-slate-200 mb-2 block">
                            Nota (facoltativa)
                        </Label>
                        <textarea
                            v-model="overrideMotivazione"
                            rows="2"
                            data-testid="nota-sforo-ordinario"
                            class="w-full border border-slate-200 dark:border-slate-700 rounded-xl p-4 text-sm bg-slate-50 dark:bg-slate-800 outline-none resize-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-400 transition-all"
                            placeholder="Es: aumento ISTAT del contratto di pulizia" />
                        <p v-if="conImprevistoUrgente" class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                            La nota è della parte oltre il preventivo, che si approva con il rendiconto.
                        </p>
                        <p v-else class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                            Lo sforo si approva con il rendiconto: non serve convocare un'assemblea per ratificarlo.
                        </p>
                    </div>
                    <div v-else-if="strada === 'urgente'">
                        <Label class="text-xs font-bold text-slate-700 dark:text-slate-200 mb-2 block">
                            Motivazione dell'urgenza *
                        </Label>
                        <textarea
                            v-model="overrideMotivazione"
                            rows="3"
                            class="w-full border border-slate-200 dark:border-slate-700 rounded-xl p-4 text-sm bg-slate-50 dark:bg-slate-800 outline-none resize-none focus:ring-2 focus:ring-rose-500/20 focus:border-rose-400 transition-all"
                            placeholder="Es: Rottura improvvisa tubazione, necessaria riparazione immediata per evitare danni maggiori..." />
                        <div class="flex justify-between mt-1 text-xs">
                            <span class="text-slate-400 dark:text-slate-500">Minimo 10 caratteri</span>
                            <span :class="overrideMotivazione.length >= 10 ? 'text-emerald-500 dark:text-emerald-400' : 'text-rose-500 dark:text-rose-400'">
                                {{ overrideMotivazione.length }}
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Azioni -->
                <div class="px-7 py-5 border-t border-slate-100 dark:border-slate-800 flex flex-wrap gap-3 shrink-0" data-testid="azioni-dello-sforo">
                    <p v-if="cheCosaManca" class="w-full text-xs text-slate-500 dark:text-slate-400" data-testid="che-cosa-manca">{{ cheCosaManca }}</p>
                    <Button variant="outline" class="flex-1 h-[30px] rounded-xl text-xs font-bold" @click="handleCancel">
                        Annulla
                    </Button>
                    <Button
                        class="flex-1 h-[30px] rounded-xl text-xs bg-rose-600 hover:bg-rose-700 text-white font-black disabled:opacity-50"
                        :disabled="!isValid || isProcessing"
                        @click="handleConfirm">
                        {{ isProcessing ? 'Registrazione in corso...' : 'Conferma e registra' }}
                    </Button>
                </div>
            </div>
        </div>
    </Teleport>
</template>