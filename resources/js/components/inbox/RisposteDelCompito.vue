<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Le finestre delle risposte a un compito dell'agenda, una sola istanza per pagina: il menu «⋯» di ogni riga la apre con `apri(voce, compito)`. Sono le
 * finestre delle risposte dei sei mesi, con le loro parti (il titolo, il compito in grigio, il campo, i pulsanti piccoli in fondo):
 *
 * - «Fatto»: la nota facoltativa; Invio conferma (Maiuscolo+Invio va a capo).
 * - «Non serve»: il motivo; sul bonifico segnalato dal portale è il rifiuto della segnalazione, e il motivo lo legge il condòmino.
 * - «Ricordamelo»: il giorno, da domani nel giorno dell'amministratore (arriva dal server, non dal browser), e la nota; il giorno va nell'agenda.
 * - «Il registro»: le risposte del compito, la più recente prima.
 *
 * Le scrive il server (`admin.inbox.risposta`); i rifiuti arrivano con le loro frasi. Una pagina può togliere subito il compito dal suo elenco (`ottimista`,
 * l'aggiornamento ottimistico di Inertia): la riga sparisce prima della risposta del server, e torna da sola se il server rifiuta. Vale solo per una risposta
 * che il server può accettare: «Non serve» con un motivo di almeno 3 lettere, «Ricordamelo» con un giorno da domani. Ogni risposta svuota i precaricamenti
 * della pagina (`invalidateCacheTags`), che altrimenti mostrerebbero ancora il compito.
 */
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import type { OptimisticCallback } from '@inertiajs/core';
import CampoGiorno from '@/components/CampoGiorno.vue';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { BellRing, Check, Loader2, X, XCircle } from 'lucide-vue-next';
import { FILA_PULSANTI, ICONA, PULSANTE_CHIARO, PULSANTE_ROSSO, PULSANTE_SCURO } from '@/lib/finestre/pulsanti';
import { CAMPO_LUNGO } from '@/lib/moduli/campi';
import { domani as giornoDopo } from '@/lib/gestionale/lettere/lettere';
import { ETICHETTA_PRECARICAMENTI } from '@/lib/inbox/actionInbox';
import { eUnBonificoSegnalato, fraseDelPromemoriaAParte, fraseDopoLaScadenza, rigaDelRegistroDelCompito, type CompitoConRisposte, type VoceDelCompito } from '@/lib/inbox/risposteDelCompito';

const props = defineProps<{
    oggi: string;
    /** Le prop della pagina senza il compito: si usano mentre la risposta va al server (l'aggiornamento ottimistico di Inertia). */
    ottimista?: (compitoId: number) => OptimisticCallback;
    /** Dopo una risposta tolta subito dall'elenco e poi rifiutata dal server: la pagina rilegge l'elenco (la 983 del registro delle decisioni). */
    seRifiutata?: () => void;
}>();

const compito = ref<CompitoConRisposte | null>(null);
const voce = ref<VoceDelCompito | null>(null);
const aperta = ref(false);
const registroAperto = ref(false);
const giornoScelto = ref('');
const testo = ref('');
const errori = ref<Record<string, string>>({});
const inCorso = ref(false);

const domani = computed(() => (props.oggi ? giornoDopo(props.oggi) : ''));
const bonifico = computed(() => (compito.value ? eUnBonificoSegnalato(compito.value) : false));
/** «Rifiuta la segnalazione»: il pulsante è rosso, il titolo resta nero come in tutte le finestre. */
const rifiuto = computed(() => voce.value === 'non_serve' && bonifico.value);
const dopoLaScadenza = computed(() => (compito.value?.scadenza && giornoScelto.value && giornoScelto.value > compito.value.scadenza
    ? fraseDopoLaScadenza(compito.value.scadenza) : null));
const titolo = computed(() => {
    switch (voce.value) {
        case 'fatto': return 'Fatto';
        case 'non_serve': return bonifico.value ? 'Rifiuta la segnalazione' : 'Non serve';
        default: return 'Ricordamelo';
    }
});
const etichettaConferma = computed(() => {
    switch (voce.value) {
        case 'fatto': return 'Fatto';
        case 'non_serve': return bonifico.value ? 'Rifiuta la segnalazione' : 'Registra';
        default: return 'Ricordamelo';
    }
});

function apri(v: VoceDelCompito, c: CompitoConRisposte) {
    compito.value = c;
    voce.value = v;
    errori.value = {};
    testo.value = '';
    giornoScelto.value = domani.value;
    if (v === 'registro') {
        registroAperto.value = true;

        return;
    }
    aperta.value = true;
}

function conferma() {
    const c = compito.value;
    if (!c || !voce.value || voce.value === 'registro' || inCorso.value) return;
    const dati = voce.value === 'fatto' ? { tipo: 'fatto', nota: testo.value }
        : voce.value === 'non_serve' ? { tipo: 'non_serve', motivo: testo.value }
        : { tipo: 'ricordamelo', giorno: giornoScelto.value, nota: testo.value };
    inCorso.value = true;
    const accettabile = voce.value === 'fatto' || (voce.value === 'non_serve' && testo.value.trim().length >= 3)
        || (voce.value === 'ricordamelo' && !!giornoScelto.value && giornoScelto.value >= domani.value);
    const ottimista = !!props.ottimista && accettabile;
    router.post(route('admin.inbox.risposta', c.id), dati, {
        preserveScroll: true,
        invalidateCacheTags: [ETICHETTA_PRECARICAMENTI],
        ...(ottimista ? { optimistic: props.ottimista!(c.id) } : {}),
        onSuccess: () => { aperta.value = false; },
        onError: (e: Record<string, string>) => {
            errori.value = e;
            if (ottimista) props.seRifiutata?.();
        },
        onFinish: () => { inCorso.value = false; },
    });
}

/** Con «Fatto» e «Non serve» il cursore va nel campo, e Invio conferma subito; con «Ricordamelo» no: sul telefono si aprirebbe il calendario. */
function fuoco(e: Event) {
    if (voce.value === 'ricordamelo') e.preventDefault();
}

/** Nella finestra di «Fatto» Invio conferma: il gesto resta veloce. */
function invio(e: KeyboardEvent) {
    if (voce.value !== 'fatto' || e.shiftKey) return;
    e.preventDefault();
    conferma();
}

defineExpose({ apri });
</script>

<template>
    <Dialog v-model:open="aperta">
        <DialogContent class="sm:max-w-[450px]" data-testid="finestra-risposta" @open-auto-focus="fuoco">
            <DialogHeader class="text-left">
                <DialogTitle>{{ titolo }}</DialogTitle>
                <DialogDescription class="text-slate-500 dark:text-slate-400">{{ compito?.title }}</DialogDescription>
            </DialogHeader>

            <div class="grid gap-3 py-2 text-sm">
                <p v-if="voce === 'fatto' && bonifico" class="text-xs text-slate-600 dark:text-slate-300">Chiude il compito. L'incasso si registra con «Registra l'incasso».</p>
                <p v-if="voce === 'non_serve' && bonifico" class="text-xs text-slate-600 dark:text-slate-300">Il motivo lo legge il condòmino nel portale.</p>
                <template v-if="voce === 'ricordamelo'">
                    <p class="text-xs text-slate-600 dark:text-slate-300">Il giorno va nell'agenda.</p>
                    <p v-if="compito?.promemoria_a_parte" class="text-xs text-slate-600 dark:text-slate-300">{{ fraseDelPromemoriaAParte(compito.type) }}</p>
                    <div class="grid gap-1.5">
                        <Label for="compito-giorno" class="text-xs font-semibold">Il giorno</Label>
                        <CampoGiorno id="compito-giorno" v-model="giornoScelto" class="h-9 w-44 text-sm" data-testid="giorno" :min="domani" />
                        <p v-if="dopoLaScadenza" class="text-xs text-amber-700 dark:text-amber-400" data-testid="dopo-la-scadenza">{{ dopoLaScadenza }}</p>
                    </div>
                </template>
                <div class="grid gap-1.5">
                    <Label for="compito-testo" class="text-xs font-semibold">{{ voce === 'non_serve' ? 'Perché' : 'Una nota, se vuoi' }}</Label>
                    <Textarea id="compito-testo" v-model="testo" rows="3" :class="[CAMPO_LUNGO, 'min-h-[80px] resize-none']" @keydown.enter="invio" />
                </div>
                <ul v-if="Object.keys(errori).length" class="list-disc pl-4 text-xs text-rose-700 dark:text-rose-300" data-testid="errori">
                    <li v-for="(m, k) in errori" :key="k">{{ m }}</li>
                </ul>
            </div>

            <div :class="FILA_PULSANTI">
                <button type="button" :class="rifiuto ? PULSANTE_ROSSO : PULSANTE_SCURO" :disabled="inCorso" data-testid="conferma" @click="conferma">
                    <Loader2 v-if="inCorso" :class="[ICONA, 'animate-spin']" aria-hidden="true" />
                    <XCircle v-else-if="rifiuto" :class="ICONA" aria-hidden="true" />
                    <BellRing v-else-if="voce === 'ricordamelo'" :class="ICONA" aria-hidden="true" />
                    <Check v-else :class="ICONA" aria-hidden="true" />
                    <span>{{ etichettaConferma }}</span>
                </button>
                <button type="button" :class="PULSANTE_CHIARO" :disabled="inCorso" @click="aperta = false">
                    <X :class="ICONA" aria-hidden="true" />
                    <span>Annulla</span>
                </button>
            </div>
        </DialogContent>
    </Dialog>

    <Dialog v-model:open="registroAperto">
        <DialogContent class="sm:max-w-[450px]" data-testid="finestra-registro">
            <DialogHeader class="text-left">
                <DialogTitle>Il registro</DialogTitle>
                <DialogDescription class="text-slate-500 dark:text-slate-400">{{ compito?.title }}</DialogDescription>
            </DialogHeader>
            <ul class="space-y-1 py-2 text-xs text-slate-600 dark:text-slate-300">
                <li v-for="(r, i) in compito?.risposta?.registro ?? []" :key="i">
                    {{ rigaDelRegistroDelCompito(r) }}
                </li>
            </ul>
            <div :class="FILA_PULSANTI">
                <button type="button" :class="PULSANTE_CHIARO" @click="registroAperto = false">
                    <X :class="ICONA" aria-hidden="true" />
                    <span>Chiudi</span>
                </button>
            </div>
        </DialogContent>
    </Dialog>
</template>
