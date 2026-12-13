<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La finestra «Rimborsa l'acconto di …» (decisioni 1354 e 1358, Coda 1078, bozza 3): il denaro esce da una cassa del condominio verso la persona, fino
 * al saldo dell'acconto. Il bonifico si fa dalla banca; qui si registra l'uscita nella gestione dell'acconto. Si apre dalla dashboard, dall'estratto conto
 * e dal menu della riga dell'incasso, e all'apertura legge i suoi dati dal server (`gestionale.anagrafiche.acconti.finestra`).
 *
 * - L'importo parte dal saldo intero e non lo supera; con una cassa sola, quella è scelta.
 * - Un acconto di due parti, utile e per l'anno dopo (decisione 1365 (2)): il gruppo «Da quale acconto» propone la divisione, prima l'utile, con la
 *   casella «Di cui dall'acconto per il 2027». La casella segue l'importo finché l'amministratore non la cambia; l'altra cifra si calcola. Il modulo la
 *   manda sempre, e il server senza non rimborsa. Con una parte sola il gruppo non c'è e il campo non parte.
 * - Il rifiuto del server (chiave `acconto`: saldo cambiato, esercizio, cassa) sta nel riquadro arancio; gli altri errori in rosso sotto il loro campo.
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
import { centesimiDaImporto } from '@/lib/gestionale/pianiRate/totaliPerTipo';
import { centesimiInEuro } from '@/lib/gestionale/addebiti/addebiti';
import { gestioneInFrase, nellaGestione } from '@/lib/gestionale/incassi/acconto';
import { importoValido, type DatiDellAcconto } from '@/lib/gestionale/incassi/spostaAcconto';
import { dueParti, fraseDellaDivisione, perLAnnoDopo, propostaDellAnnoDopo, rifiutoDellaDivisione } from '@/lib/gestionale/incassi/rimborsaAcconto';

const props = defineProps<{ open: boolean; condominioId: number; anagraficaId: number; gestioneId: number }>();
const emit = defineEmits<{ (e: 'update:open', v: boolean): void }>();

const { generateRoute } = usePermission();
const { euro } = useCurrencyFormatter();

const dati = ref<DatiDellAcconto | null>(null);
const erroreDiLettura = ref<string | null>(null);
const inLettura = ref(false);
let numeroLettura = 0;

const form = useForm({ cassa_id: null as number | null, importo: '', giorno: '', nota: '', di_cui_anno_dopo: '' });
// Il server vuole il campo `data`: nel modulo si chiama `giorno`, perché `useForm()` ha già un metodo `data()` che un campo con quel nome coprirebbe.
// «Di cui per il 2027» parte solo con un acconto di due parti, sempre con la cifra: la casella vuota vale zero, come la legge la finestra.
form.transform(({ giorno, di_cui_anno_dopo, ...altri }) => ({
    ...altri, data: giorno, ...(conDueParti.value ? { di_cui_anno_dopo: centesimiInEuro(centesimiDaImporto(di_cui_anno_dopo)) } : {}),
}));
const moneyOptions = { prefix: '', suffix: '', thousands: '.', decimal: ',', precision: 2, allowBlank: true, masked: true, disableNegative: true };

const percorso = (nome: 'finestra' | 'rimborsa') => route(generateRoute(`gestionale.anagrafiche.acconti.${nome}`),
    { condominio: props.condominioId, anagrafica: props.anagraficaId, gestione: props.gestioneId });

const massimo = computed(() => dati.value?.acconto.saldo ?? 0);
const importoInCentesimi = computed(() => centesimiDaImporto(form.importo));
const importoOk = computed(() => importoValido(importoInCentesimi.value, massimo.value));
const cassa = computed(() => dati.value?.casse.find((c) => c.id === form.cassa_id) ?? null);

// La divisione di un acconto di due parti (decisione 1365 (2)): la proposta toglie prima dall'utile; la casella dice quanto viene dall'anno dopo.
const conDueParti = computed(() => dati.value !== null && dueParti(dati.value.acconto));
const per = computed(() => perLAnnoDopo(dati.value?.acconto.anno_seguente));
const utile = computed(() => dati.value?.acconto.utile ?? 0);
const annoDopo = computed(() => dati.value?.acconto.anno_dopo ?? 0);
const proposta = computed(() => (conDueParti.value ? propostaDellAnnoDopo(importoInCentesimi.value, utile.value, annoDopo.value) : 0));
const diCuiInCentesimi = computed(() => centesimiDaImporto(form.di_cui_anno_dopo));
const rifiutoDellaCasella = computed(() => (conDueParti.value && importoOk.value
    ? rifiutoDellaDivisione(importoInCentesimi.value, diCuiInCentesimi.value, utile.value, annoDopo.value, per.value, euro) : null));
const divisioneOk = computed(() => !conDueParti.value || (importoOk.value && rifiutoDellaCasella.value === null));
const consiglio = computed(() => (diCuiInCentesimi.value === proposta.value
    ? `Consigliato: prima l'acconto utile, poi quello ${per.value}. Se vuoi, cambia la cifra.`
    : `Consigliato: ${fraseDellaDivisione(importoInCentesimi.value, proposta.value, per.value, euro)}.`));
const erroreDellaCasella = computed(() => rifiutoDellaCasella.value ?? (form.errors as Record<string, string | undefined>).di_cui_anno_dopo ?? null);
// La casella segue l'importo finché ha la proposta di prima: cambiata a mano, resta com'è.
watch(proposta, (nuova, vecchia) => {
    if (conDueParti.value && diCuiInCentesimi.value === vecchia) {
        form.di_cui_anno_dopo = centesimiInEuro(nuova);
    }
});
// Un rifiuto del server sulla divisione vale per la cifra che aveva: cambiata la cifra, conta di nuovo il controllo della finestra.
watch(() => form.di_cui_anno_dopo, () => form.clearErrors('di_cui_anno_dopo'));

const pronto = computed(() => dati.value !== null && cassa.value !== null && importoOk.value && divisioneOk.value && form.giorno !== '');
const testoDelPulsante = computed(() => (importoOk.value ? `Rimborsa ${euro(importoInCentesimi.value)}` : 'Rimborsa'));
const erroreDellaData = computed(() => (form.errors as Record<string, string | undefined>).data ?? null);
// Senza la casella (l'acconto letto con una parte sola) anche il rifiuto della divisione sta nel riquadro arancio.
const rifiutoDelServer = computed(() => (form.errors as Record<string, string | undefined>).acconto
    ?? (conDueParti.value ? null : (form.errors as Record<string, string | undefined>).di_cui_anno_dopo) ?? null);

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
        form.cassa_id = r.casse.length === 1 ? r.casse[0].id : null;
        form.giorno = r.oggi;
        form.importo = centesimiInEuro(r.acconto.saldo);
        form.di_cui_anno_dopo = dueParti(r.acconto) ? centesimiInEuro(propostaDellAnnoDopo(r.acconto.saldo, r.acconto.utile, r.acconto.anno_dopo)) : '';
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

function rimborsa() {
    if (!pronto.value) {
        return;
    }
    form.post(percorso('rimborsa'), { preserveScroll: true, onSuccess: () => emit('update:open', false) });
}

const etichetta = 'mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300';
const errore = 'text-xs text-rose-700 dark:text-rose-400';
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent :class="CONTENUTO" data-testid="finestra-rimborsa-acconto" @open-auto-focus.prevent @interact-outside="restaSeNelMenu">
            <DialogHeader :class="TESTA">
                <DialogTitle>Rimborsa l'acconto di {{ dati?.persona.nome ?? '…' }}</DialogTitle>
                <DialogDescription v-if="dati" data-testid="rimborsa-sottotitolo">
                    {{ euro(dati.acconto.saldo) }} {{ nellaGestione(dati.acconto.gestione) }}<template v-if="dati.acconto.senza_quote">, dove non ha quote</template>.<template v-if="dati.acconto.data_formattata"> Versato il {{ dati.acconto.data_formattata }}.</template>
                </DialogDescription>
                <DialogDescription v-else>Leggo l'acconto…</DialogDescription>
            </DialogHeader>

            <div :class="CORPO">
                <p v-if="erroreDiLettura" :class="[ARANCIO, 'my-4']" data-testid="rimborsa-errore-lettura"><AlertTriangle class="mt-px h-3.5 w-3.5 shrink-0" />{{ erroreDiLettura }}</p>
                <p v-else-if="inLettura" class="flex items-center gap-2 py-4 text-xs text-slate-500 dark:text-slate-400"><Loader2 class="h-3.5 w-3.5 animate-spin" />Leggo l'acconto…</p>

                <template v-if="dati">
                    <div :class="GRUPPO">
                        <p :class="TITOLO_GRUPPO">Da dove esce</p>
                        <div class="menu-campo min-w-0 text-sm" data-testid="rimborsa-cassa">
                            <label :class="etichetta" for="cassa-del-rimborso">Cassa</label>
                            <v-select input-id="cassa-del-rimborso" :model-value="form.cassa_id" :options="dati.casse" label="nome" :reduce="(c: { id: number }) => c.id"
                                :searchable="false" :clearable="false" placeholder="Da dove esce il denaro?" append-to-body :calculate-position="menuFuoriDallaFinestra"
                                class="w-full min-w-0 [&_[class*=dropdown-toggle]]:min-h-9!" @update:model-value="(v: number) => { form.cassa_id = v; form.clearErrors('cassa_id'); }">
                                <template #option="{ nome, saldo }"><span class="text-sm">{{ nome }} <span class="text-slate-500 dark:text-slate-400">· {{ euro(saldo) }}</span></span></template>
                                <template #selected-option="{ nome, saldo }"><span class="text-sm">{{ nome }} <span class="text-slate-500 dark:text-slate-400">· {{ euro(saldo) }}</span></span></template>
                                <template #no-options><span class="text-xs text-slate-500">Nessuna cassa banca o contanti attiva.</span></template>
                            </v-select>
                        </div>
                        <p v-if="form.errors.cassa_id" :class="errore" role="alert" data-testid="errore-cassa">{{ form.errors.cassa_id }}</p>
                        <p :class="AIUTO" data-testid="rimborsa-aiuto-cassa">{{ cassa?.tipo === 'contanti' ? `Il denaro a ${dati.persona.nome} lo dai in contanti` : `Il bonifico a ${dati.persona.nome} lo fai dalla banca` }}: qui si registra l'uscita, nella {{ gestioneInFrase(dati.acconto.gestione) }}.</p>
                    </div>

                    <div :class="GRUPPO">
                        <p :class="TITOLO_GRUPPO">Quanto e quando</p>
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <label class="block min-w-0"><span :class="etichetta">Importo<span class="sr-only"> in euro</span></span>
                                <span class="relative block">
                                    <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-sm text-slate-500 dark:text-slate-400" aria-hidden="true">€</span>
                                    <MoneyInput v-model="form.importo" :money-options="moneyOptions" :lazy="true" class="h-9 pl-7 text-sm" data-testid="rimborsa-importo"
                                        :class="form.errors.importo ? 'border-rose-500 dark:border-rose-500' : ''" />
                                </span>
                            </label>
                            <div class="block min-w-0"><span :class="etichetta">Data del bonifico</span>
                                <CampoGiorno v-model="form.giorno" :max="dati.oggi" aria-label="Data del bonifico" class="h-9 text-sm" data-testid="rimborsa-data" />
                            </div>
                        </div>
                        <p :class="AIUTO" data-testid="rimborsa-massimo">Al massimo {{ euro(massimo) }}</p>
                        <p v-if="form.errors.importo" :class="errore" role="alert" data-testid="errore-importo">{{ form.errors.importo }}</p>
                        <p v-if="erroreDellaData" :class="errore" role="alert" data-testid="errore-data">{{ erroreDellaData }}</p>
                    </div>

                    <div v-if="conDueParti" :class="GRUPPO" data-testid="rimborsa-da-quale-acconto">
                        <p :class="TITOLO_GRUPPO">Da quale acconto</p>
                        <p :class="AIUTO" data-testid="rimborsa-parti">Ha {{ euro(utile) }} di acconto utile e {{ euro(annoDopo) }} {{ per }}.</p>
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <label class="block min-w-0"><span :class="etichetta">Di cui dall'acconto {{ per }}<span class="sr-only"> in euro</span></span>
                                <span class="relative block">
                                    <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-sm text-slate-500 dark:text-slate-400" aria-hidden="true">€</span>
                                    <MoneyInput v-model="form.di_cui_anno_dopo" :money-options="moneyOptions" :lazy="true" class="h-9 pl-7 text-sm" data-testid="rimborsa-di-cui-anno-dopo"
                                        :class="erroreDellaCasella ? 'border-rose-500 dark:border-rose-500' : ''" />
                                </span>
                            </label>
                        </div>
                        <p v-if="erroreDellaCasella" :class="errore" role="alert" data-testid="errore-di-cui">{{ erroreDellaCasella }}</p>
                        <p v-else-if="importoOk" :class="AIUTO" data-testid="rimborsa-divisione">{{ fraseDellaDivisione(importoInCentesimi, diCuiInCentesimi, per, euro) }}</p>
                        <p :class="AIUTO" data-testid="rimborsa-consiglio">{{ consiglio }}</p>
                    </div>

                    <div :class="GRUPPO">
                        <p :class="TITOLO_GRUPPO">Nota (facoltativa)</p>
                        <Input v-model="form.nota" maxlength="500" class="h-9 text-sm" placeholder="Per esempio: non ha millesimi nel cortile" aria-label="Nota" data-testid="rimborsa-nota" />
                        <p v-if="form.errors.nota" :class="errore" role="alert" data-testid="errore-nota">{{ form.errors.nota }}</p>
                    </div>

                    <p v-if="rifiutoDelServer" :class="[ARANCIO, 'mb-4']" data-testid="rimborsa-rifiuto-del-server"><AlertTriangle class="mt-px h-3.5 w-3.5 shrink-0" />{{ rifiutoDelServer }}</p>
                </template>
            </div>

            <div :class="PIEDE">
                <p :class="RIEPILOGO" data-testid="rimborsa-riepilogo">
                    <span v-if="dati && cassa">{{ cassa.tipo === 'contanti' ? 'Dalla cassa contanti' : 'Dal conto corrente' }} escono <strong class="font-semibold text-slate-900 dark:text-white">{{ euro(importoOk ? importoInCentesimi : 0) }}</strong></span>
                    <span v-else-if="dati">Scegli la cassa da cui esce il denaro</span>
                </p>
                <div :class="PULSANTI">
                    <Button variant="outline" class="h-[30px] px-3 text-xs" data-testid="rimborsa-annulla" @click="emit('update:open', false)">Annulla</Button>
                    <Button class="h-[30px] px-3 text-xs" :disabled="!pronto || form.processing" data-testid="rimborsa-conferma" @click="rimborsa">{{ testoDelPulsante }}</Button>
                </div>
            </div>
        </DialogContent>
    </Dialog>
</template>
