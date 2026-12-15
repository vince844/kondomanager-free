<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La finestra «Rimetti in ordine i versamenti di …» (1.13.0-beta.4, Coda 1092, decisione 1377, bozza del 13/12/2026, sezioni 2 e 3): che cosa si
 * scrive prima del clic. Il versamento che si registra (dal modulo), quelli che si annullano e si registrano di nuovo con la rata di prima e quella di
 * dopo, quelli che restano dove sono con il perché, la ricevuta nuova, il cambio di gestione e gli interessi di mora.
 *
 * La proposta la legge chi apre la finestra (il modulo, il controllo): qui si mostra. «Rimetti in ordine» emette `conferma`; chi apre manda la richiesta
 * con l'impronta della proposta, e il server non scrive niente se nel frattempo è cambiata.
 */
import { computed } from 'vue';
import { AlertTriangle, Info, Loader2 } from 'lucide-vue-next';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { ARANCIO, CONTENUTO_LARGO, CORPO, PIEDE, PULSANTI, RIEPILOGO, TESTA } from '@/components/assemblee/verbale/finestra';
import { useCurrencyFormatter } from '@/composables/useCurrencyFormatter';
import { giornoItaliano } from '@/lib/giorno';
import {
    daA, fraseDegliInteressi, fraseDelleGestioni, fraseDelleRicevute, nomiDelleRate, type PropostaOrdine,
} from '@/lib/gestionale/incassi/ordineDelleDate';

const props = withDefaults(defineProps<{
    open: boolean;
    proposta: PropostaOrdine | null;
    inLettura?: boolean;
    errore?: string | null;
    inviando?: boolean;
    /** Il testo del pulsante: «Rimetti in ordine», o «Registra e rimetti in ordine» dal modulo. */
    pulsante?: string;
}>(), { inLettura: false, errore: null, inviando: false, pulsante: 'Rimetti in ordine' });
const emit = defineEmits<{ (e: 'update:open', v: boolean): void; (e: 'conferma'): void }>();

const { euro } = useCurrencyFormatter();

const ricevute = computed(() => (props.proposta ? fraseDelleRicevute(props.proposta) : null));
const gestioni = computed(() => (props.proposta ? fraseDelleGestioni(props.proposta) : null));
const interessi = computed(() => (props.proposta ? fraseDegliInteressi(props.proposta, euro) : null));
const pronta = computed(() => !!props.proposta && props.proposta.impronta !== null && !props.inLettura);

const cella = 'px-5 py-2 align-top';
const blu = 'flex items-start gap-2 rounded-lg border border-sky-200 bg-sky-50 px-3 py-2.5 text-xs text-sky-900 dark:border-sky-900 dark:bg-sky-950/40 dark:text-sky-200';
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent :class="CONTENUTO_LARGO" data-testid="finestra-rimetti-in-ordine" @open-auto-focus.prevent>
            <DialogHeader :class="TESTA">
                <DialogTitle>Rimetti in ordine i versamenti di {{ proposta?.persona.nome ?? '…' }}</DialogTitle>
                <DialogDescription>I versamenti vanno sulle rate nell'ordine delle loro date.</DialogDescription>
            </DialogHeader>

            <div :class="[CORPO, 'px-0']">
                <p v-if="inLettura" class="flex items-center gap-2 px-5 py-4 text-xs text-slate-500 dark:text-slate-400"><Loader2 class="h-3.5 w-3.5 animate-spin" />Leggo che cosa si rimette in ordine…</p>
                <template v-else-if="proposta">
                    <table class="w-full border-collapse text-sm" data-testid="rimetti-voci">
                        <tbody>
                            <tr v-if="proposta.nuovo" class="border-b border-slate-100 dark:border-slate-800" data-testid="rimetti-si-registra">
                                <td :class="cella"><span class="font-semibold">Si registra</span><br><span class="text-xs text-slate-500 dark:text-slate-400">{{ giornoItaliano(proposta.nuovo.data) }} · ricevuta nuova</span></td>
                                <td :class="cella">{{ nomiDelleRate(proposta.nuovo.rate) }}</td>
                                <td :class="[cella, 'text-right tabular-nums whitespace-nowrap']">{{ euro(proposta.nuovo.importo) }}</td>
                            </tr>
                            <tr v-for="v in proposta.spostati" :key="v.scrittura_id" class="border-b border-slate-100 dark:border-slate-800" data-testid="rimetti-si-annulla">
                                <td :class="cella"><span class="font-semibold">Si annulla e si registra di nuovo</span><br><span class="text-xs text-slate-500 dark:text-slate-400">{{ giornoItaliano(v.data) }} · {{ v.protocollo }} · ricevuta nuova</span></td>
                                <td :class="cella">{{ daA(v, euro).da }} <span class="px-1 text-slate-400">→</span> {{ daA(v, euro).a }}</td>
                                <td :class="[cella, 'text-right tabular-nums whitespace-nowrap']">{{ euro(v.importo) }}</td>
                            </tr>
                            <tr v-for="v in proposta.restano" :key="`f-${v.scrittura_id}`" class="border-b border-slate-100 text-slate-500 dark:border-slate-800 dark:text-slate-400" data-testid="rimetti-resta">
                                <td :class="cella"><span class="font-semibold">Resta dove è</span><br><span class="text-xs">{{ giornoItaliano(v.data) }} · {{ v.perche }}</span></td>
                                <td :class="cella">{{ nomiDelleRate(v.rate) }}</td>
                                <td :class="[cella, 'text-right tabular-nums whitespace-nowrap']">{{ euro(v.importo) }}</td>
                            </tr>
                        </tbody>
                    </table>
                    <div class="space-y-2 px-5 py-3">
                        <p v-if="ricevute" :class="blu" data-testid="rimetti-ricevute"><Info class="mt-px h-3.5 w-3.5 shrink-0" />{{ ricevute }}</p>
                        <p v-if="gestioni" :class="blu" data-testid="rimetti-gestioni"><Info class="mt-px h-3.5 w-3.5 shrink-0" />{{ gestioni }}</p>
                        <p v-if="interessi" :class="blu" data-testid="rimetti-interessi"><Info class="mt-px h-3.5 w-3.5 shrink-0" />{{ interessi }}</p>
                    </div>
                </template>
                <p v-if="errore" :class="[ARANCIO, 'mx-5 mb-4']" role="alert" data-testid="rimetti-errore"><AlertTriangle class="mt-px h-3.5 w-3.5 shrink-0" />{{ errore }}</p>
            </div>

            <div :class="PIEDE">
                <p :class="RIEPILOGO">
                    <span v-if="proposta && proposta.spostati.length > 0">{{ proposta.spostati.length === 1 ? '1 versamento' : `${proposta.spostati.length} versamenti` }} cambia{{ proposta.spostati.length === 1 ? '' : 'no' }} rata</span>
                </p>
                <div :class="PULSANTI">
                    <Button variant="outline" class="h-[30px] px-3 text-xs" data-testid="rimetti-annulla" @click="emit('update:open', false)">Annulla</Button>
                    <Button class="h-[30px] px-3 text-xs" :disabled="!pronta || inviando" data-testid="rimetti-conferma" @click="emit('conferma')">
                        <Loader2 v-if="inviando" class="mr-1 h-3.5 w-3.5 animate-spin" />{{ pulsante }}
                    </Button>
                </div>
            </div>
        </DialogContent>
    </Dialog>
</template>
