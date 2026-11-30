<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La finestra «Pagamento in contanti»: il server si è fermato perché il pagamento di una fattura esce in contanti (il metodo «Contanti» o la cassa dei
 * contanti) senza il motivo scritto. Chiede il motivo, che resta scritto nel pagamento. Le cifre e le fatture sono quelle che il server manda.
 *
 * - «Torna al bonifico» quando è il metodo a fare il contante (la pagina rimette «Bonifico»); «Torna alla pagina» quando è la cassa.
 * - «Registra in contanti» (in modifica «Salva in contanti») parte con il motivo di almeno tre caratteri.
 * - Niente articoli di legge qui: l'obbligo e gli articoli stanno nella guida della pagina.
 */
import { computed } from 'vue';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { AIUTO, CONTENUTO, CORPO, GRUPPO, PIEDE, PRINCIPALE, PULSANTE, PULSANTI, RIEPILOGO, TESTA, TITOLO_GRUPPO } from '@/components/assemblee/verbale/finestra';
import { useCurrencyFormatter } from '@/composables/useCurrencyFormatter';
import { motivoScritto, sottotitoloContanti, testoDelRitorno, type DatiContanti } from '@/lib/gestionale/pagamenti/finestreDelPagamento';

const props = withDefaults(defineProps<{
    open: boolean;
    dati: DatiContanti;
    motivo: string;
    errore?: string | null;
    azione?: string;
}>(), { errore: null, azione: 'Registra in contanti' });

const emit = defineEmits<{
    (e: 'update:open', v: boolean): void;
    (e: 'update:motivo', v: string): void;
    (e: 'torna'): void;
    (e: 'conferma'): void;
}>();

const { euro } = useCurrencyFormatter();

const scritto = computed(() => motivoScritto(props.motivo));
const sottotitolo = computed(() => sottotitoloContanti(props.dati));
const torna = computed(() => testoDelRitorno(props.dati));
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent :class="CONTENUTO" data-testid="finestra-contanti" @open-auto-focus.prevent>
            <DialogHeader :class="TESTA">
                <DialogTitle>Pagamento in contanti</DialogTitle>
                <DialogDescription data-testid="contanti-sottotitolo">{{ sottotitolo }}</DialogDescription>
            </DialogHeader>

            <div :class="CORPO">
                <div :class="GRUPPO">
                    <p :class="TITOLO_GRUPPO">Il motivo</p>
                    <p v-if="dati.dalla_cassa" :class="AIUTO" data-testid="contanti-dalla-cassa">Esce dalla cassa dei contanti: è in contanti anche con un altro metodo.</p>
                    <label for="motivo-contanti" class="block text-xs font-medium text-slate-700 dark:text-slate-300">Perché paghi in contanti</label>
                    <textarea id="motivo-contanti" data-testid="motivo-contanti" rows="3" maxlength="2000"
                        class="w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-slate-300 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100 dark:focus:ring-slate-600"
                        placeholder="Es. riparazione urgente di sabato, il fornitore ha chiesto i contanti"
                        :value="motivo" @input="emit('update:motivo', ($event.target as HTMLTextAreaElement).value)" />
                    <p v-if="errore" class="truncate text-xs text-rose-600 dark:text-rose-400" data-testid="errore-motivo-contanti">{{ errore }}</p>
                    <p v-else :class="AIUTO">Obbligatorio. Resta scritto nel pagamento e si legge nel suo dettaglio.</p>
                </div>
            </div>

            <div :class="PIEDE">
                <p :class="RIEPILOGO" data-testid="contanti-riepilogo"><span><strong class="font-semibold text-slate-900 dark:text-white">{{ euro(dati.importo_cents) }}</strong> in contanti</span></p>
                <div :class="PULSANTI">
                    <button type="button" :class="PULSANTE" class="h-9 px-3.5 text-sm" data-testid="contanti-torna" @click="emit('torna')">{{ torna }}</button>
                    <button type="button" :class="PRINCIPALE" :disabled="!scritto" data-testid="contanti-conferma" @click="emit('conferma')">{{ azione }}</button>
                </div>
            </div>
        </DialogContent>
    </Dialog>
</template>
