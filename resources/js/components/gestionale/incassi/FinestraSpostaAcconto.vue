<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La finestra «Sposta l'acconto di …» (decisioni 1354 e 1358, Coda 1078, bozza 2): l'acconto di una persona che nella gestione non ha quote va in una
 * gestione dove le ha. Si apre dalla dashboard, dall'estratto conto e dal menu della riga dell'incasso, e all'apertura legge i suoi dati dal server
 * (`gestionale.anagrafiche.acconti.finestra`): le destinazioni, con le rate emesse da pagare già nell'ordine in cui l'acconto le paga, e la parte che si
 * può spostare. La finestra riempie le rate in quell'ordine (`distribuisci`) e non riordina niente.
 *
 * - Il massimo è l'«utile» dell'acconto e, se la destinazione ha rate da pagare, non oltre quanto resta da pagare; la parte «per l'anno dopo» non si
 *   sposta. Senza rate l'acconto resta un acconto nella destinazione.
 * - Il rifiuto di una destinazione (rate non ancora emesse) e quello di «Sposta» (niente da spostare, nessuna altra gestione) sono nel riquadro arancio,
 *   e il pulsante resta spento. Anche il rifiuto del server (chiave `acconto`) sta lì; gli altri errori stanno in rosso sotto il loro campo.
 * - Se va bene la finestra si chiude e la pagina si rilegge da sé.
 */
import { computed, ref, watch } from 'vue';
import axios from 'axios';
import { useForm } from '@inertiajs/vue3';
import vSelect from 'vue-select';
import 'vue-select/dist/vue-select.css';
import { AlertTriangle, Loader2 } from 'lucide-vue-next';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import CampoGiorno from '@/components/CampoGiorno.vue';
import MoneyInput from '@/components/MoneyInput.vue';
import {
    AIUTO, ARANCIO, CONTENUTO, CORPO, GRUPPO, menuFuoriDallaFinestra, PIEDE, PULSANTI, restaSeNelMenu, RIEPILOGO, TESTA, TITOLO_GRUPPO,
} from '@/components/assemblee/verbale/finestra';
import { usePermission } from '@/composables/permissions';
import { useCurrencyFormatter } from '@/composables/useCurrencyFormatter';
import { giornoItaliano } from '@/lib/giorno';
import { centesimiDaImporto } from '@/lib/gestionale/pianiRate/totaliPerTipo';
import { centesimiInEuro } from '@/lib/gestionale/addebiti/addebiti';
import { gestioneInFrase, nellaGestione } from '@/lib/gestionale/incassi/acconto';
import {
    distribuisci, fraseDelleRate, importoValido, massimoDelloSpostamento, restaNellaGestione, type DatiDellAcconto, type DestinazioneDellAcconto,
} from '@/lib/gestionale/incassi/spostaAcconto';

const props = defineProps<{ open: boolean; condominioId: number; anagraficaId: number; gestioneId: number }>();
const emit = defineEmits<{ (e: 'update:open', v: boolean): void }>();

const { generateRoute } = usePermission();
const { euro } = useCurrencyFormatter();

const dati = ref<DatiDellAcconto | null>(null);
const erroreDiLettura = ref<string | null>(null);
const inLettura = ref(false);
let numeroLettura = 0;

const form = useForm({ gestione_id: null as number | null, importo: '', giorno: '', nota: '' });
// Il server vuole il campo `data`: nel modulo si chiama `giorno`, perché `useForm()` ha già un metodo `data()` che un campo con quel nome coprirebbe.
form.transform(({ giorno, ...altri }) => ({ ...altri, data: giorno }));
const moneyOptions = { prefix: '', suffix: '', thousands: '.', decimal: ',', precision: 2, allowBlank: true, masked: true, disableNegative: true };

const percorso = (nome: 'finestra' | 'sposta') => route(generateRoute(`gestionale.anagrafiche.acconti.${nome}`),
    { condominio: props.condominioId, anagrafica: props.anagraficaId, gestione: props.gestioneId });

const destinazione = computed<DestinazioneDellAcconto | null>(() => dati.value?.destinazioni.find((d) => d.gestione_id === form.gestione_id) ?? null);
const massimo = computed(() => (dati.value ? massimoDelloSpostamento(dati.value.acconto.utile, destinazione.value) : 0));
const importoInCentesimi = computed(() => centesimiDaImporto(form.importo));
const importoOk = computed(() => importoValido(importoInCentesimi.value, massimo.value));
const rifiutoDellaDestinazione = computed(() => destinazione.value?.rifiuto ?? null);
const righe = computed(() => (destinazione.value && !rifiutoDellaDestinazione.value ? distribuisci(destinazione.value.rate, importoInCentesimi.value) : []));
const fraseRate = computed(() => (dati.value ? fraseDelleRate(dati.value.persona.nome, destinazione.value, euro) : ''));
const senzaRate = computed(() => destinazione.value !== null && !rifiutoDellaDestinazione.value && destinazione.value.rate.length === 0);
const resta = computed(() => (dati.value ? restaNellaGestione(dati.value.acconto.saldo, importoOk.value ? importoInCentesimi.value : 0) : 0));
const pronto = computed(() => dati.value !== null && !dati.value.rifiuto_sposta && destinazione.value !== null && !rifiutoDellaDestinazione.value
    && importoOk.value && form.giorno !== '');
const erroreDellaData = computed(() => (form.errors as Record<string, string | undefined>).data ?? null);
const rifiutoDelServer = computed(() => (form.errors as Record<string, string | undefined>).acconto ?? null);
const opzioni = computed(() => (dati.value?.destinazioni ?? []).map((d) => ({ id: d.gestione_id, etichetta: d.esercizio ? `${d.nome} · ${d.esercizio}` : d.nome })));

const aiutoDellaGestione = computed(() => `Le gestioni aperte del condominio.${fraseRate.value ? ` ${fraseRate.value}` : ''}`);
const testoDelPulsante = computed(() => (importoOk.value ? `Sposta ${euro(importoInCentesimi.value)}` : 'Sposta'));

const proponi = () => {
    form.importo = massimo.value > 0 ? centesimiInEuro(massimo.value) : '';
};

async function leggi() {
    const numero = ++numeroLettura;
    inLettura.value = true;
    erroreDiLettura.value = null;
    dati.value = null;
    form.reset();
    form.clearErrors();
    try {
        const r = (await axios.get(percorso('finestra'))).data as DatiDellAcconto;
        if (numero !== numeroLettura) {
            return;
        }
        dati.value = r;
        // La prima destinazione che accetta l'acconto; se nessuna lo accetta, la prima, con il suo rifiuto.
        form.gestione_id = (r.destinazioni.find((d) => !d.rifiuto) ?? r.destinazioni[0])?.gestione_id ?? null;
        form.giorno = r.oggi;
        proponi();
    } catch {
        if (numero === numeroLettura) {
            erroreDiLettura.value = 'Non riesco a leggere l\'acconto: chiudi la finestra e riprova.';
        }
    } finally {
        if (numero === numeroLettura) {
            inLettura.value = false;
        }
    }
}

watch(() => props.open, (aperta) => { if (aperta) void leggi(); }, { immediate: true });

function scegli(id: number) {
    form.gestione_id = id;
    form.clearErrors();
    proponi();
}

function sposta() {
    if (!pronto.value) {
        return;
    }
    form.post(percorso('sposta'), { preserveScroll: true, onSuccess: () => emit('update:open', false) });
}

const etichetta = 'mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300';
const errore = 'text-xs text-rose-700 dark:text-rose-400';
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent :class="CONTENUTO" data-testid="finestra-sposta-acconto" @open-auto-focus.prevent @interact-outside="restaSeNelMenu">
            <DialogHeader :class="TESTA">
                <DialogTitle>Sposta l'acconto di {{ dati?.persona.nome ?? '…' }}</DialogTitle>
                <DialogDescription v-if="dati" data-testid="sposta-sottotitolo">
                    {{ euro(dati.acconto.saldo) }} {{ nellaGestione(dati.acconto.gestione) }}<template v-if="dati.acconto.senza_quote">, dove non ha quote</template>.<template v-if="dati.acconto.data_formattata"> Versato il {{ dati.acconto.data_formattata }}.</template>
                </DialogDescription>
                <DialogDescription v-else>Leggo l'acconto…</DialogDescription>
            </DialogHeader>

            <div :class="CORPO">
                <p v-if="erroreDiLettura" :class="[ARANCIO, 'my-4']" data-testid="sposta-errore-lettura"><AlertTriangle class="mt-px h-3.5 w-3.5 shrink-0" />{{ erroreDiLettura }}</p>
                <p v-else-if="inLettura" class="flex items-center gap-2 py-4 text-xs text-slate-500 dark:text-slate-400"><Loader2 class="h-3.5 w-3.5 animate-spin" />Leggo l'acconto…</p>

                <template v-if="dati">
                    <p v-if="dati.rifiuto_sposta" :class="[ARANCIO, 'my-4']" data-testid="rifiuto-sposta"><AlertTriangle class="mt-px h-3.5 w-3.5 shrink-0" />{{ dati.rifiuto_sposta }}</p>

                    <template v-else>
                        <div :class="GRUPPO">
                            <p :class="TITOLO_GRUPPO">Dove va</p>
                            <div class="menu-campo min-w-0 text-sm" data-testid="sposta-gestione">
                                <label :class="etichetta" for="gestione-di-arrivo">Gestione</label>
                                <v-select input-id="gestione-di-arrivo" :model-value="form.gestione_id" :options="opzioni" label="etichetta" :reduce="(o: { id: number }) => o.id"
                                    :searchable="false" :clearable="false" append-to-body :calculate-position="menuFuoriDallaFinestra"
                                    class="w-full min-w-0 [&_[class*=dropdown-toggle]]:min-h-9!" @update:model-value="scegli" />
                            </div>
                            <p v-if="form.errors.gestione_id" :class="errore" role="alert" data-testid="errore-gestione">{{ form.errors.gestione_id }}</p>
                            <p :class="AIUTO" data-testid="sposta-aiuto-gestione">{{ aiutoDellaGestione }}</p>
                        </div>

                        <div :class="GRUPPO" data-testid="sposta-che-cosa-paga">
                            <p :class="TITOLO_GRUPPO">Che cosa paga</p>
                            <p v-if="rifiutoDellaDestinazione" :class="ARANCIO" data-testid="rifiuto-destinazione"><AlertTriangle class="mt-px h-3.5 w-3.5 shrink-0" />{{ rifiutoDellaDestinazione }}</p>
                            <template v-else-if="destinazione && destinazione.rate.length > 0">
                                <p class="text-sm text-slate-700 dark:text-slate-200">L'acconto paga le sue rate, dalla più vecchia, come «Nuovo incasso»:</p>
                                <ul class="divide-y divide-slate-100 rounded-lg border border-slate-200 dark:divide-slate-800 dark:border-slate-700" data-testid="sposta-rate">
                                    <li v-for="r in righe" :key="r.rata_quote_id" class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 px-3 py-2" data-testid="sposta-rata">
                                        <span class="text-sm text-slate-800 dark:text-slate-100">Rata {{ r.numero }} · {{ giornoItaliano(r.scadenza) }} · {{ euro(r.importo) }}</span>
                                        <span class="flex items-center gap-2">
                                            <strong class="text-sm font-semibold tabular-nums text-slate-900 dark:text-white">{{ euro(r.paga) }}</strong>
                                            <span v-if="r.pagata" class="rounded-md bg-emerald-50 px-1.5 py-0.5 text-xs font-medium text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300" data-testid="sposta-rata-pagata">Pagata</span>
                                            <span v-else :class="AIUTO" data-testid="sposta-rata-resta">restano {{ euro(r.resta) }}</span>
                                        </span>
                                    </li>
                                    <li v-if="righe.length === 0" class="px-3 py-2 text-xs text-slate-500 dark:text-slate-400" data-testid="sposta-nessuna-rata">Con questo importo nessuna rata si paga.</li>
                                </ul>
                            </template>
                            <p v-else-if="senzaRate" :class="AIUTO" data-testid="sposta-senza-rate">In una gestione dove non ha rate, l'acconto resta un acconto lì, e la prima emissione propone di scalarlo.</p>
                        </div>

                        <div :class="GRUPPO">
                            <p :class="TITOLO_GRUPPO">Quanto e quando</p>
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <label class="block min-w-0"><span :class="etichetta">Importo<span class="sr-only"> in euro</span></span>
                                    <span class="relative block">
                                        <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-sm text-slate-500 dark:text-slate-400" aria-hidden="true">€</span>
                                        <MoneyInput v-model="form.importo" :money-options="moneyOptions" :lazy="true" class="h-9 pl-7 text-sm" data-testid="sposta-importo"
                                            :class="form.errors.importo ? 'border-rose-500 dark:border-rose-500' : ''" />
                                    </span>
                                </label>
                                <div class="block min-w-0"><span :class="etichetta">Data</span>
                                    <CampoGiorno v-model="form.giorno" :max="dati.oggi" aria-label="Data dello spostamento" class="h-9 text-sm" data-testid="sposta-data" />
                                </div>
                            </div>
                            <p :class="AIUTO" data-testid="sposta-massimo">Al massimo {{ euro(massimo) }}</p>
                            <p v-if="form.errors.importo" :class="errore" role="alert" data-testid="errore-importo">{{ form.errors.importo }}</p>
                            <p v-if="erroreDellaData" :class="errore" role="alert" data-testid="errore-data">{{ erroreDellaData }}</p>
                        </div>

                        <div :class="GRUPPO">
                            <p :class="TITOLO_GRUPPO">Nota (facoltativa)</p>
                            <Input v-model="form.nota" maxlength="500" class="h-9 text-sm" placeholder="Per esempio: la facciata è stata rifatta con la tabella giusta" aria-label="Nota" data-testid="sposta-nota" />
                            <p v-if="form.errors.nota" :class="errore" role="alert" data-testid="errore-nota">{{ form.errors.nota }}</p>
                        </div>
                    </template>

                    <p v-if="rifiutoDelServer" :class="[ARANCIO, 'mb-4']" data-testid="sposta-rifiuto-del-server"><AlertTriangle class="mt-px h-3.5 w-3.5 shrink-0" />{{ rifiutoDelServer }}</p>
                </template>
            </div>

            <div :class="PIEDE">
                <p :class="RIEPILOGO" data-testid="sposta-riepilogo">
                    <span v-if="dati && !dati.rifiuto_sposta">Nella {{ gestioneInFrase(dati.acconto.gestione) }} restano <strong class="font-semibold text-slate-900 dark:text-white">{{ euro(resta) }}</strong></span>
                </p>
                <div :class="PULSANTI">
                    <Button variant="outline" class="h-[30px] px-3 text-xs" data-testid="sposta-annulla" @click="emit('update:open', false)">Annulla</Button>
                    <Button class="h-[30px] px-3 text-xs" :disabled="!pronto || form.processing" data-testid="sposta-conferma" @click="sposta">{{ testoDelPulsante }}</Button>
                </div>
            </div>
        </DialogContent>
    </Dialog>
</template>
