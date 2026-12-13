<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La finestra «Riprendi dalle spese del 2025» (1.13.0-beta.3, tappa 7, Coda 962, decisione 1352 (1)): un aumento in percentuale per tutte le voci, e per ogni voce
 * il preventivo di prima, le spese di prima e il preventivo nuovo, che si può scrivere. Le cifre sono le stesse del server (`lib/gestionale/esercizi/riprendiDalleSpese`):
 * il server le ricontrolla, e scrive in una transazione, con un gesto solo nel registro.
 *
 * - Una voce che un piano con le rate emesse tiene ha il lucchetto: sale, ma non scende sotto quanto chiedono le rate («resta € 1.200,00, quanto chiedono le rate»).
 * - Una voce ferma (il piano la tiene con una cifra che non si cambia) si legge soltanto.
 * - La voce senza spese resta com'è. Le voci tecniche, le entrate e le straordinarie non ci sono.
 */
import { computed, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { Lock, LoaderCircle } from 'lucide-vue-next';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { CONTENUTO_LARGO, CORPO, GRUPPO, PIEDE, PULSANTI, TESTA, ARANCIO } from '@/components/assemblee/verbale/finestra';
import { euro as euroIntero } from '@/lib/gestionale/fatture/fatturaRettificata';
import { alMinimo, centesimiDa, propostaDellaVoce, puntiBaseDa, type VoceDaRiprendere } from '@/lib/gestionale/esercizi/riprendiDalleSpese';

export interface FinestraRiprendi {
    anno_prima: string;
    anno: string;
    voci: VoceDaRiprendere[];
    piani: Array<{ nome: string; emesse: number; totale: number }>;
    non_emesse: number;
    totale_attuale: number;
    href: string;
}

const props = defineProps<{ open: boolean; dati: FinestraRiprendi | null }>();
const emit = defineEmits<{ (e: 'update:open', aperta: boolean): void }>();

const PULSANTE_CHIARO = 'inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg border border-neutral-300 bg-card px-2.5 text-xs font-semibold whitespace-nowrap text-foreground shadow-2xs transition-colors hover:bg-muted disabled:cursor-not-allowed disabled:opacity-50';
const PULSANTE_NERO = 'inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-2.5 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 disabled:cursor-not-allowed disabled:opacity-50';

const euro = (c: number) => euroIntero(c);
const percentuale = ref('0');
/** Le cifre scritte a mano: vincono sulla percentuale finché non la si cambia. */
const scritte = ref<Record<number, string>>({});
const nota = ref('');
const inCorso = ref(false);
const errore = ref<string | null>(null);

const voci = computed(() => props.dati?.voci ?? []);
const punti = computed(() => puntiBaseDa(percentuale.value));

/** La cifra di una voce: quella scritta, o la proposta della percentuale. */
function cifraDi(v: VoceDaRiprendere): number | null {
    if (v.fissa) return v.attuale;
    const scritta = scritte.value[v.id];
    if (scritta !== undefined) return centesimiDa(scritta);
    return propostaDellaVoce(v, punti.value ?? 0);
}

watch(() => props.open, (aperta) => {
    if (!aperta) return;
    percentuale.value = '0';
    scritte.value = {};
    nota.value = '';
    errore.value = null;
    inCorso.value = false;
});

watch(percentuale, () => { scritte.value = {}; });

const cifre = computed(() => voci.value.map((v) => ({ v, cifra: cifraDi(v) })));
const totaleNuovo = computed(() => cifre.value.reduce((somma, { v, cifra }) => somma + (cifra ?? v.attuale), 0));
const cifraValida = (v: VoceDaRiprendere, cifra: number | null) => cifra !== null && cifra >= v.minimo && cifra >= 0;
const tutteValide = computed(() => punti.value !== null && cifre.value.every(({ v, cifra }) => cifraValida(v, cifra)));
const cambiate = computed(() => cifre.value.filter(({ v, cifra }) => cifra !== null && cifra !== v.attuale));

/** Il riquadro «Le voci con le rate già emesse»: per quanti piani e quante rate restano da pagare con le cifre vecchie. */
const conLucchetto = computed(() => voci.value.filter((v) => v.lucchetto));
const fraseDelleRate = computed(() => {
    const piani = props.dati?.piani ?? [];
    if (piani.length === 0) return '';
    const nomi = piani.map((p) => `«${p.nome}»`).join(' e ');
    const emesse = piani.reduce((s, p) => s + p.emesse, 0);
    const totali = piani.reduce((s, p) => s + p.totale, 0);
    return `${conLucchetto.value.length === 1 ? 'Una voce è' : `${conLucchetto.value.length} voci sono`} in ${piani.length === 1 ? 'un piano' : 'piani'} con le rate già emesse (${nomi}: ${emesse} rate su ${totali}). `
        + 'Possono salire, ma non scendere sotto quanto chiedono le rate: il piano non cambia e nessuna rata si muove. La differenza si chiede dopo, con un piano sulle rate che mancano.';
});

const capitoli = computed(() => {
    const gruppi: Array<{ capitolo: string | null; righe: typeof cifre.value }> = [];
    for (const r of cifre.value) {
        const ultimo = gruppi[gruppi.length - 1];
        if (ultimo && ultimo.capitolo === r.v.capitolo) ultimo.righe.push(r);
        else gruppi.push({ capitolo: r.v.capitolo, righe: [r] });
    }
    return gruppi;
});

function salva() {
    if (!props.dati || !tutteValide.value || inCorso.value) return;
    const importi: Record<number, number> = {};
    for (const { v, cifra } of cifre.value) {
        if (cifra !== null && cifra !== v.attuale) importi[v.id] = cifra;
    }
    inCorso.value = true;
    errore.value = null;
    router.post(props.dati.href, { importi, nota: nota.value.trim() || null }, {
        preserveScroll: true,
        onSuccess: () => emit('update:open', false),
        onError: (e) => { errore.value = Object.values(e)[0] as string; },
        onFinish: () => { inCorso.value = false; },
    });
}
</script>

<template>
    <Dialog :open="open" @update:open="(v: boolean) => { if (!inCorso) emit('update:open', v); }">
        <DialogContent :class="CONTENUTO_LARGO" data-testid="finestra-riprendi-dalle-spese">
            <DialogHeader :class="TESTA">
                <DialogTitle class="text-base">Riprendi dalle spese del {{ dati?.anno_prima }}</DialogTitle>
                <DialogDescription class="text-xs">Il preventivo del {{ dati?.anno }} parte da ciò che si è speso nel {{ dati?.anno_prima }}. Ogni cifra si può cambiare.</DialogDescription>
            </DialogHeader>
            <div v-if="dati" :class="CORPO">
                <div :class="GRUPPO">
                    <label class="grid max-w-[220px] gap-1 text-xs text-muted-foreground">Aumento per tutte le voci (%)
                        <input v-model="percentuale" type="text" inputmode="decimal" class="h-[30px] rounded-lg border border-neutral-300 bg-card px-2.5 text-[13px] text-foreground tabular-nums" aria-label="Aumento per tutte le voci" data-testid="percentuale">
                    </label>
                    <p v-if="punti === null" class="text-xs text-red-600" role="alert">Scrivi una percentuale, per esempio 2 o 2,5.</p>
                </div>
                <div :class="GRUPPO">
                    <!-- Telefono: una voce per blocco, le cifre dell'anno prima in una riga e la cifra nuova sotto; da sm in su la tabella. -->
                    <div class="space-y-0 sm:hidden" data-testid="voci-da-riprendere-telefono">
                        <template v-for="g in capitoli" :key="`t-${g.capitolo ?? '-'}`">
                            <p v-if="g.capitolo" class="border-t border-border pt-2 pb-1 text-[11px] font-semibold text-muted-foreground">{{ g.capitolo }}</p>
                            <div v-for="{ v, cifra } in g.righe" :key="`t-${v.id}`" class="space-y-1 border-t border-border py-2 text-xs tabular-nums">
                                <p class="inline-flex items-center gap-1.5 font-medium">{{ v.nome }}<Lock v-if="v.lucchetto" class="size-3 text-amber-600" aria-label="Con le rate già emesse" /></p>
                                <p class="text-muted-foreground">{{ dati.anno_prima }}: preventivo {{ euro(v.preventivo_prima) }} · spese {{ euro(v.spese_prima) }}</p>
                                <div class="flex items-center justify-between gap-3">
                                    <span v-if="v.fissa">{{ euro(v.attuale) }}</span>
                                    <input v-else type="text" inputmode="decimal" class="h-[30px] w-32 rounded-lg border border-neutral-300 bg-card px-2 text-right text-xs tabular-nums"
                                        :value="scritte[v.id] ?? (cifra === null ? '' : (cifra / 100).toFixed(2).replace('.', ','))" :aria-label="`Preventivo ${dati.anno} di ${v.nome}`"
                                        @input="(e) => { scritte[v.id] = (e.target as HTMLInputElement).value; }">
                                    <span :class="cifra !== null && cifra > v.attuale ? 'text-foreground' : 'text-muted-foreground'">{{ cifra !== null && cifra > v.attuale ? `sale di ${euro(cifra - v.attuale)}` : 'non sale' }}</span>
                                </div>
                                <p v-if="v.fissa" class="text-[11px] text-muted-foreground">Resta com'è: un piano la tiene con la sua cifra.</p>
                                <p v-else-if="v.spese_prima <= 0" class="text-[11px] text-muted-foreground">Nessuna spesa nel {{ dati.anno_prima }}: resta com'è.</p>
                                <p v-else-if="cifra !== null && alMinimo(v, cifra)" class="text-[11px] text-amber-700 dark:text-amber-300">resta {{ euro(v.minimo) }}, quanto chiedono le rate</p>
                                <p v-if="cifra === null || (!v.fissa && cifra < v.minimo)" class="text-[11px] text-red-600">Non sotto {{ euro(v.minimo) }}, quanto chiedono le rate.</p>
                            </div>
                        </template>
                    </div>
                    <div class="hidden overflow-x-auto sm:block">
                        <table class="w-full min-w-[560px] text-xs" data-testid="voci-da-riprendere">
                            <thead><tr class="text-left text-muted-foreground">
                                <th class="py-1 pr-2 font-medium">Voce</th>
                                <th class="py-1 pr-2 text-right font-medium">Preventivo {{ dati.anno_prima }}</th>
                                <th class="py-1 pr-2 text-right font-medium">Spese {{ dati.anno_prima }}</th>
                                <th class="py-1 pr-2 text-right font-medium">Preventivo {{ dati.anno }}</th>
                                <th class="py-1 text-right font-medium">Sale di</th>
                            </tr></thead>
                            <tbody>
                                <template v-for="g in capitoli" :key="g.capitolo ?? '-'">
                                    <tr v-if="g.capitolo" class="border-t border-border"><td colspan="5" class="pt-2 pb-1 text-[11px] font-semibold text-muted-foreground">{{ g.capitolo }}</td></tr>
                                    <tr v-for="{ v, cifra } in g.righe" :key="v.id" class="border-t border-border align-top tabular-nums" :data-voce="v.id">
                                        <td class="py-1.5 pr-2 break-words">
                                            <span class="inline-flex items-center gap-1.5">{{ v.nome }}<Lock v-if="v.lucchetto" class="size-3 text-amber-600" aria-label="Con le rate già emesse" /></span>
                                            <span v-if="v.fissa" class="block text-[11px] text-muted-foreground" data-testid="voce-ferma">Resta com'è: un piano la tiene con la sua cifra.</span>
                                            <span v-else-if="v.spese_prima <= 0" class="block text-[11px] text-muted-foreground">Nessuna spesa nel {{ dati.anno_prima }}: resta com'è.</span>
                                            <span v-else-if="cifra !== null && alMinimo(v, cifra)" class="block text-[11px] text-amber-700 dark:text-amber-300" data-testid="nota-al-minimo">resta {{ euro(v.minimo) }}, quanto chiedono le rate</span>
                                            <span v-if="cifra === null || (!v.fissa && cifra < v.minimo)" class="block text-[11px] text-red-600" role="alert">Non sotto {{ euro(v.minimo) }}, quanto chiedono le rate.</span>
                                        </td>
                                        <td class="py-1.5 pr-2 text-right">{{ euro(v.preventivo_prima) }}</td>
                                        <td class="py-1.5 pr-2 text-right">{{ euro(v.spese_prima) }}</td>
                                        <td class="py-1.5 pr-2 text-right">
                                            <span v-if="v.fissa">{{ euro(v.attuale) }}</span>
                                            <input v-else type="text" inputmode="decimal" class="h-[28px] w-28 rounded-lg border border-neutral-300 bg-card px-2 text-right text-xs tabular-nums"
                                                :value="scritte[v.id] ?? (cifra === null ? '' : (cifra / 100).toFixed(2).replace('.', ','))" :aria-label="`Preventivo ${dati.anno} di ${v.nome}`"
                                                :data-testid="`cifra-${v.id}`" @input="(e) => { scritte[v.id] = (e.target as HTMLInputElement).value; }">
                                        </td>
                                        <td class="py-1.5 text-right" :class="cifra !== null && cifra > v.attuale ? 'text-foreground' : 'text-muted-foreground'">{{ cifra !== null && cifra > v.attuale ? `+ ${euro(cifra - v.attuale)}` : '—' }}</td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div v-if="fraseDelleRate" :class="GRUPPO">
                    <p :class="ARANCIO" data-testid="voci-con-rate-emesse"><span><strong>Le voci con le rate già emesse.</strong> {{ fraseDelleRate }}</span></p>
                </div>
                <div :class="GRUPPO">
                    <label class="grid gap-1 text-xs text-muted-foreground">Nota per la storia (facoltativa)
                        <textarea v-model="nota" rows="2" maxlength="1000" class="rounded-lg border border-neutral-300 bg-card px-2.5 py-1.5 text-[13px] text-foreground" aria-label="Nota per la storia" data-testid="nota" />
                    </label>
                    <p v-if="errore" class="text-xs text-red-600" role="alert" data-testid="errore-riprendi">{{ errore }}</p>
                </div>
            </div>
            <div :class="PIEDE">
                <p class="min-w-[120px] flex-1 text-[13px] text-muted-foreground tabular-nums" data-testid="riepilogo-riprendi">
                    <template v-if="dati">Preventivo {{ dati.anno }}: {{ euro(dati.totale_attuale) }} → {{ euro(totaleNuovo) }}</template>
                </p>
                <div :class="PULSANTI">
                    <button type="button" :class="PULSANTE_CHIARO" :disabled="inCorso" data-azione="annulla-riprendi" @click="emit('update:open', false)">Annulla</button>
                    <button type="button" :class="PULSANTE_NERO" :disabled="inCorso || !tutteValide || cambiate.length === 0" data-azione="salva-riprendi" @click="salva">
                        <LoaderCircle v-if="inCorso" class="size-3.5 shrink-0 animate-spin" aria-hidden="true" />Salva il preventivo
                    </button>
                </div>
            </div>
        </DialogContent>
    </Dialog>
</template>
