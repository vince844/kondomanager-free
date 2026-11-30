<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La finestra «La nota di credito non ha la ritenuta»: il server si è fermato perché il pagamento compensa una nota di credito senza la ritenuta con una
 * fattura che la ritenuta ce l'ha, dello stesso fornitore. Le cifre le calcola il server (`PagamentoFornitoreService::cifreDellaNotaSenzaRitenuta`):
 * il bonifico, la ritenuta del pagamento e ciò che resterebbe verso l'Erario, così com'è e con la nota con la sua ritenuta.
 *
 * - «Correggi la nota» porta alla modifica della nota, se si può modificare; se no la finestra dice perché e il pulsante resta spento.
 * - «Paga comunque» vuole il motivo (almeno tre caratteri), che resta scritto nel pagamento.
 */
import { computed } from 'vue';
import { AlertTriangle } from 'lucide-vue-next';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { AIUTO, ARANCIO, CONTENUTO, CORPO, GRUPPO, PIEDE, PRINCIPALE, PULSANTE, PULSANTI, RIEPILOGO, TESTA, TITOLO_GRUPPO } from '@/components/assemblee/verbale/finestra';
import { useCurrencyFormatter } from '@/composables/useCurrencyFormatter';
import { motivoScritto, type DatiNotaSenzaRitenuta } from '@/lib/gestionale/pagamenti/finestreDelPagamento';

const props = withDefaults(defineProps<{
    open: boolean;
    dati: DatiNotaSenzaRitenuta;
    motivo: string;
    errore?: string | null;
}>(), { errore: null });

const emit = defineEmits<{
    (e: 'update:open', v: boolean): void;
    (e: 'update:motivo', v: string): void;
    (e: 'correggi', notaId: number): void;
    (e: 'paga'): void;
}>();

const { euro } = useCurrencyFormatter();

const BADGE = 'inline-flex items-center rounded-md border px-1.5 py-px text-xs font-medium';
const TESTA_TABELLA = 'px-3 py-2 text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400';

const scritto = computed(() => motivoScritto(props.motivo));
const numeriNote = computed(() => props.dati.note.map((n) => `n. ${n.numero}`).join(', '));
const daCorreggere = computed(() => props.dati.note.find((n) => n.modificabile) ?? null);
const bloccate = computed(() => props.dati.note.filter((n) => !n.modificabile));
const titoloDocumenti = computed(() => (props.dati.fatture.length + props.dati.note.length === 2 ? 'I due documenti di ' : 'I documenti di ') + props.dati.fornitore);
const righe = computed(() => [
    { cifra: 'Bonifico al fornitore', com: props.dati.bonifico_cents, corretta: props.dati.bonifico_corretto_cents, evidenzia: props.dati.in_meno_cents > 0 },
    { cifra: 'Ritenuta del pagamento', com: props.dati.ritenuta_cents, corretta: props.dati.ritenuta_corretta_cents, evidenzia: false },
    { cifra: 'Resta verso l\'Erario senza F24', com: props.dati.erario_cents, corretta: props.dati.erario_corretto_cents, evidenzia: props.dati.erario_cents > 0 },
]);
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent :class="CONTENUTO" data-testid="finestra-nota-senza-ritenuta" @open-auto-focus.prevent>
            <DialogHeader :class="TESTA">
                <DialogTitle>{{ dati.note.length === 1 ? 'La nota di credito non ha la ritenuta' : 'Le note di credito non hanno la ritenuta' }}</DialogTitle>
                <DialogDescription>{{ dati.note.length === 1 ? 'La stai compensando' : 'Le stai compensando' }} con una fattura che la ritenuta ce l'ha.</DialogDescription>
            </DialogHeader>

            <div :class="CORPO">
                <div :class="GRUPPO">
                    <p :class="TITOLO_GRUPPO">{{ titoloDocumenti }}</p>
                    <div v-for="f in dati.fatture" :key="'f' + f.numero" class="flex items-center justify-between gap-3 rounded-lg border border-slate-200 px-3 py-2 dark:border-slate-800">
                        <div class="min-w-0">
                            <p class="truncate text-sm font-semibold text-slate-900 dark:text-white">Fattura n. {{ f.numero }}</p>
                            <p class="text-xs text-slate-500 dark:text-slate-400">{{ euro(f.totale_cents) }}</p>
                        </div>
                        <span :class="[BADGE, 'shrink-0 border-slate-200 bg-slate-50 text-slate-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200']">Ritenuta {{ euro(f.ritenuta_cents) }}</span>
                    </div>
                    <div v-for="n in dati.note" :key="'n' + n.id" class="flex items-center justify-between gap-3 rounded-lg border border-slate-200 px-3 py-2 dark:border-slate-800">
                        <div class="min-w-0">
                            <p class="truncate text-sm font-semibold text-slate-900 dark:text-white">Nota di credito n. {{ n.numero }}</p>
                            <p class="text-xs text-slate-500 dark:text-slate-400">{{ euro(n.totale_cents) }}</p>
                        </div>
                        <span :class="[BADGE, 'shrink-0 border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-300']">Senza ritenuta</span>
                    </div>
                </div>

                <div :class="GRUPPO">
                    <p :class="TITOLO_GRUPPO">Che cosa succede</p>
                    <div class="overflow-hidden rounded-lg border border-slate-200 dark:border-slate-800">
                        <table class="w-full text-sm" data-testid="cifre-nota-senza-ritenuta">
                            <thead class="bg-slate-50 dark:bg-slate-900/60">
                                <tr>
                                    <th :class="[TESTA_TABELLA, 'text-left']">Cifra</th>
                                    <th :class="[TESTA_TABELLA, 'text-right']">Così com'è</th>
                                    <th :class="[TESTA_TABELLA, 'text-right']">Nota corretta</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="r in righe" :key="r.cifra" class="border-t border-slate-100 dark:border-slate-800">
                                    <td class="px-3 py-2 text-slate-700 dark:text-slate-300">{{ r.cifra }}</td>
                                    <td class="px-3 py-2 text-right font-semibold tabular-nums" :class="r.evidenzia ? 'text-amber-700 dark:text-amber-400' : 'text-slate-900 dark:text-white'">{{ euro(r.com) }}</td>
                                    <td class="px-3 py-2 text-right font-semibold tabular-nums text-slate-900 dark:text-white">{{ euro(r.corretta) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div :class="ARANCIO" data-testid="nota-senza-ritenuta-avviso">
                        <AlertTriangle class="h-4 w-4 shrink-0" />
                        <span>
                            Il fornitore riceverebbe <strong>{{ euro(dati.in_meno_cents) }} in meno</strong>.
                            <template v-if="daCorreggere"> Accendi la ritenuta sulla nota {{ numeriNote }} e poi paga.</template>
                            <template v-for="n in bloccate" :key="'b' + n.id"> La nota n. {{ n.numero }} non si può modificare: {{ n.motivo_blocco }}</template>
                        </span>
                    </div>
                </div>

                <div :class="GRUPPO">
                    <p :class="TITOLO_GRUPPO">Se la nota è giusta senza ritenuta</p>
                    <label for="motivo-nota-senza-ritenuta" class="block text-xs font-medium text-slate-700 dark:text-slate-300">Perché la paghi così</label>
                    <textarea id="motivo-nota-senza-ritenuta" data-testid="motivo-nota-senza-ritenuta" rows="3" maxlength="2000"
                        class="w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-slate-300 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100 dark:focus:ring-slate-600"
                        placeholder="Es. la nota corregge solo l'IVA"
                        :value="motivo" @input="emit('update:motivo', ($event.target as HTMLTextAreaElement).value)" />
                    <p v-if="errore" class="truncate text-xs text-rose-600 dark:text-rose-400" data-testid="errore-motivo-nota">{{ errore }}</p>
                    <p v-else :class="AIUTO">Serve per «Paga comunque». Resta scritto nel pagamento.</p>
                </div>
            </div>

            <div :class="PIEDE">
                <p :class="RIEPILOGO"><span>Bonifico di <strong class="font-semibold text-slate-900 dark:text-white">{{ euro(dati.bonifico_cents) }}</strong></span></p>
                <div :class="PULSANTI">
                    <button type="button" :class="PULSANTE" class="h-9 px-3.5 text-sm" :disabled="!scritto" data-testid="paga-comunque" @click="emit('paga')">Paga comunque</button>
                    <button type="button" :class="PRINCIPALE" :disabled="!daCorreggere" data-testid="correggi-la-nota"
                        @click="daCorreggere && emit('correggi', daCorreggere.id)">Correggi la nota</button>
                </div>
            </div>
        </DialogContent>
    </Dialog>
</template>
