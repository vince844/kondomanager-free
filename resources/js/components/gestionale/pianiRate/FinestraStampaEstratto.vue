<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La finestra «Stampa l'estratto conto»: quali esercizi mettere nel PDF, una casella per esercizio con il saldo (di oggi, o alla sua fine) e lo stato;
 * già spuntati quelli che la pagina mostra, e almeno uno resta. Nel piede quanti sono e il saldo più recente. La finestra non stampa e non legge niente:
 * la pagina le passa i saldi (quelli degli esercizi non a video arrivano quando si apre) e, con «Apri il PDF», apre lei la stampa.
 *
 * La forma è quella delle finestre del programma (`components/assemblee/verbale/finestra.ts`).
 */
import { computed, ref, watch } from 'vue';
import { Loader2 } from 'lucide-vue-next';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { AIUTO, CONTENUTO, CORPO, GRUPPO, PIEDE, PULSANTI, RIEPILOGO, TESTA, TITOLO_GRUPPO } from '@/components/assemblee/verbale/finestra';

/** La chiusura di un esercizio letto da solo, come la dà il server: quella del suo blocco. */
export interface SaldoDellaStampa { id: number; di_oggi: boolean; fine: string | null; chiusura_raw: number; chiusura: string }

const props = withDefaults(defineProps<{
    open: boolean;
    persona: string;
    /** Le unità della persona, in breve: «Int. A». */
    unita?: string | null;
    /** Gli esercizi del condominio, dal più recente. */
    esercizi: Array<{ id: number; nome: string; stato: string }>;
    /** Quelli che la pagina mostra: già spuntati all'apertura. */
    scelti: number[];
    saldi: SaldoDellaStampa[];
    /** I saldi degli esercizi non a video stanno arrivando. */
    caricamento?: boolean;
}>(), { unita: null, caricamento: false });
const emit = defineEmits<{ (e: 'update:open', v: boolean): void; (e: 'stampa', esercizi: number[]): void }>();

const spuntati = ref<number[]>([]);
watch(() => props.open, (aperta) => {
    if (aperta) spuntati.value = props.esercizi.filter((e) => props.scelti.includes(e.id)).map((e) => e.id);
}, { immediate: true });

/** Gli spuntati nell'ordine del menu: dal più recente. */
const inOrdine = computed(() => props.esercizi.filter((e) => spuntati.value.includes(e.id)).map((e) => e.id));
/** Almeno un esercizio resta spuntato. */
const cambia = (id: number, spuntato: boolean | 'indeterminate') => {
    if (spuntato === true) {
        spuntati.value = [...spuntati.value.filter((x) => x !== id), id];
    } else if (spuntati.value.length > 1) {
        spuntati.value = spuntati.value.filter((x) => x !== id);
    }
};

const saldoDi = (id: number) => props.saldi.find((s) => s.id === id) ?? null;
const quando = (s: SaldoDellaStampa) => s.di_oggi ? 'saldo a oggi' : (s.fine ? `saldo al ${s.fine}` : 'saldo');
// Nel piede il saldo di oggi, se l'esercizio di oggi è spuntato; con soli esercizi passati quello del più recente.
const saldoDelPiede = computed(() => {
    const saldi = inOrdine.value.map(saldoDi).filter((s): s is SaldoDellaStampa => s !== null);

    return saldi.find((s) => s.di_oggi) ?? (inOrdine.value.length ? saldoDi(inOrdine.value[0]) : null);
});

const apri = () => {
    if (inOrdine.value.length && !props.caricamento) emit('stampa', inOrdine.value);
};
</script>

<template>
    <Dialog :open="open" @update:open="(v: boolean) => emit('update:open', v)">
        <DialogContent :class="CONTENUTO" data-testid="finestra-stampa-estratto" @open-auto-focus.prevent>
            <DialogHeader :class="[TESTA, 'gap-0.5']">
                <DialogTitle class="text-base" data-testid="titolo-finestra">Stampa l'estratto conto</DialogTitle>
                <DialogDescription class="text-xs" data-testid="persona-finestra">{{ persona }}<template v-if="unita"> · {{ unita }}</template></DialogDescription>
            </DialogHeader>

            <div :class="CORPO">
                <div :class="GRUPPO">
                    <p :class="TITOLO_GRUPPO" data-testid="titolo-gruppo">Quali esercizi stampare</p>
                    <p v-if="!esercizi.length" :class="AIUTO" data-testid="nessun-esercizio">Il condominio non ha ancora un esercizio: non c'è niente da stampare.</p>
                    <label v-for="e in esercizi" :key="e.id" class="flex cursor-pointer items-center gap-2.5 py-0.5" :data-testid="`riga-stampa-${e.id}`">
                        <Checkbox :model-value="spuntati.includes(e.id)" :disabled="spuntati.length === 1 && spuntati.includes(e.id)"
                            @update:model-value="(v: boolean | 'indeterminate') => cambia(e.id, v)" />
                        <span class="flex min-w-0 flex-1 flex-wrap items-baseline gap-x-1">
                            <span class="text-sm font-medium text-slate-900 dark:text-slate-100">{{ e.nome }}</span> <span v-if="saldoDi(e.id)" class="w-full text-xs text-slate-500 sm:w-auto dark:text-slate-400"><span class="hidden sm:inline">· </span>{{ quando(saldoDi(e.id)!) }} {{ saldoDi(e.id)!.chiusura }}</span>
                            <Loader2 v-else-if="caricamento" class="h-3 w-3 shrink-0 animate-spin self-center text-slate-400" data-testid="saldo-in-arrivo" />
                        </span> <span class="shrink-0 rounded-md border border-slate-200 px-2 py-0.5 text-xs dark:border-slate-700"
                            :class="e.stato === 'aperto' ? 'text-slate-600 dark:text-slate-300' : 'text-slate-500 dark:text-slate-400'">{{ e.stato }}</span>
                    </label>
                    <p v-if="esercizi.length" :class="AIUTO" data-testid="aiuto-stampa">Sono già spuntati quelli che stai leggendo a video. Il PDF li mette dal più recente, ognuno con il suo saldo iniziale e di chiusura.</p>
                </div>
            </div>

            <div :class="PIEDE">
                <p :class="RIEPILOGO" data-testid="riepilogo-stampa">
                    <Loader2 v-if="caricamento" class="h-3.5 w-3.5 shrink-0 animate-spin" data-testid="lavoro-in-corso" />
                    <span v-if="inOrdine.length">{{ inOrdine.length === 1 ? '1 esercizio' : `${inOrdine.length} esercizi` }}<template v-if="saldoDelPiede"> · {{ quando(saldoDelPiede) }} <strong class="text-slate-900 dark:text-white">{{ saldoDelPiede.chiusura }}</strong></template></span>
                </p>
                <div :class="PULSANTI">
                    <Button variant="outline" data-testid="annulla-stampa" @click="emit('update:open', false)">Annulla</Button>
                    <Button :disabled="!inOrdine.length || caricamento" data-testid="apri-pdf" @click="apri">Apri il PDF</Button>
                </div>
            </div>
        </DialogContent>
    </Dialog>
</template>
