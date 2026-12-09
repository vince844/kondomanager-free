<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Lo storno di un pagamento al fornitore, dall'elenco e dal dettaglio (decisione 1099; 1.13.0-beta.2): chiede perché, come lo storno
 * dell'incasso, e niente è già scelto. La registrazione sbagliata vale dal giorno del pagamento, il pagamento tornato indietro da oggi; senza la scelta
 * non si conferma. Il server sceglie l'esercizio con la data (`EsercizioDellaData::perLoStorno`).
 */
import { computed, watch } from 'vue';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Button } from '@/components/ui/button'
import { Textarea } from '@/components/ui/textarea'
import { Label } from '@/components/ui/label'
import { Loader2, AlertTriangle } from 'lucide-vue-next'
import { useForm } from '@inertiajs/vue3'
import { usePermission } from '@/composables/permissions'
import RifiutoEsercizioDaAprire from '@/components/gestionale/esercizi/RifiutoEsercizioDaAprire.vue'
import { fraseDaAprire } from '@/lib/gestionale/esercizi/esercizioDaAprire'
import { SCELTE_DELLO_STORNO_DEL_PAGAMENTO, type NaturaStornoPagamento } from '@/lib/gestionale/pagamenti/stornoDelPagamento'

const props = defineProps<{
    pagamento: { id: number; data_pagamento?: string | null; fornitore?: { ragione_sociale?: string } | null; fornitore_snapshot?: { ragione_sociale?: string } | null },
    condominioId: number
}>()
const aperta = defineModel<boolean>('open', { default: false })

const { generateRoute } = usePermission()

const stornoForm = useForm({
    motivo: '',
    natura: null as NaturaStornoPagamento | null,
});

// Alla riapertura la finestra riparte vuota: la natura è un fatto di quel pagamento, e non si ricorda.
watch(aperta, (si) => {
    if (si) {
        stornoForm.reset();
        stornoForm.clearErrors();
    }
});

const fornitore = computed(() => props.pagamento.fornitore?.ragione_sociale || props.pagamento.fornitore_snapshot?.ragione_sociale || 'questo fornitore')
const puoConfermare = computed(() => !stornoForm.processing && stornoForm.natura !== null && stornoForm.motivo.length >= 10)

const conferma = () => {
    if (!puoConfermare.value) return;
    stornoForm.post(
        route(generateRoute('gestionale.pagamenti-fornitori.storno'), {
            condominio: props.condominioId,
            pagamento: props.pagamento.id,
        }),
        {
            onSuccess: () => {
                aperta.value = false;
                stornoForm.reset();
            },
            preserveScroll: true,
        }
    );
};
</script>

<template>
  <Dialog v-model:open="aperta">
    <DialogContent class="sm:max-w-[480px]">
      <DialogHeader>
        <DialogTitle class="flex items-center gap-2 text-rose-600">
          <AlertTriangle class="w-5 h-5" />
          Storna pagamento
        </DialogTitle>
        <DialogDescription>
          Stai per annullare il pagamento di
          <span class="font-bold text-slate-900 dark:text-slate-100">{{ fornitore }}</span>.
          <br />
          <strong class="text-slate-700 dark:text-slate-300">Il sistema creerà una scrittura contabile inversa</strong>
          (append-only) e riaprirà le fatture collegate. Il saldo del conto corrente sarà ripristinato.
        </DialogDescription>
      </DialogHeader>

      <div class="grid gap-2">
        <span class="font-semibold text-slate-900 dark:text-slate-100 text-sm">Perché lo storni? <span class="text-rose-500">*</span></span>
        <div class="space-y-2" role="radiogroup" aria-label="Perché lo storni" data-testid="natura-storno-pagamento">
          <label v-for="s in SCELTE_DELLO_STORNO_DEL_PAGAMENTO" :key="s.valore" class="flex cursor-pointer items-start gap-2 rounded-md border p-2 text-xs"
                 :class="stornoForm.natura === s.valore ? 'border-red-300 bg-red-50 dark:border-red-800 dark:bg-red-950/30' : 'border-slate-200 dark:border-slate-700'">
            <input v-model="stornoForm.natura" type="radio" name="natura_storno_pagamento" :value="s.valore" class="mt-0.5" />
            <span>
              <span class="block text-slate-800 dark:text-slate-100">{{ s.titolo }}</span>
              <span class="block text-slate-500 dark:text-slate-400">{{ s.valeDal }}</span>
            </span>
          </label>
        </div>
        <p class="text-xs text-slate-500 dark:text-slate-400">Se l'esercizio del pagamento è approvato o bloccato, la registrazione sbagliata va nell'esercizio in corso, dal suo primo giorno.</p>
        <p v-if="stornoForm.errors.natura" class="text-xs text-red-600 font-medium">{{ stornoForm.errors.natura }}</p>
      </div>

      <div class="bg-amber-50 border border-amber-200 rounded-lg p-3 text-xs text-amber-700 dark:bg-amber-950/30 dark:border-amber-800 dark:text-amber-200">
        <strong class="font-bold block mb-1">Operazione irreversibile</strong>
        Lo storno non elimina il pagamento originale: entrambe le scritture rimarranno nel libro giornale per garantire l'integrità del registro contabile.
      </div>

      <div class="grid gap-2">
        <Label for="motivo-storno" class="text-slate-900 dark:text-slate-100 font-semibold">
          Motivo dello storno <span class="text-rose-500">*</span>
        </Label>
        <Textarea
          id="motivo-storno"
          v-model="stornoForm.motivo"
          placeholder="Es: Bonifico tornato indietro per IBAN errato del fornitore. Contattato il fornitore per conferma coordinate bancarie aggiornate..."
          class="resize-none min-h-[100px]"
          :class="{'border-red-500 focus-visible:ring-red-500': stornoForm.errors.motivo}"
          maxlength="1000"
        />
        <div class="flex justify-between items-center">
          <p v-if="stornoForm.errors.motivo" class="text-xs text-red-600 font-medium">
            {{ stornoForm.errors.motivo }}
          </p>
          <p class="text-xs text-slate-400 ml-auto">{{ stornoForm.motivo.length }}/1000</p>
        </div>
        <!-- Il rifiuto «apri il 2027» ha la sua chiave (decisione 1125): la data dello storno oltre la fine dell'esercizio in corso. Il riquadro
             comune lo mostra con il pulsante. -->
        <RifiutoEsercizioDaAprire solo-rifiuto :errore="fraseDaAprire(stornoForm.errors)" :condominio-id="condominioId" />
      </div>

      <DialogFooter>
        <Button variant="outline" class="h-[30px]" @click="aperta = false" :disabled="stornoForm.processing">
          Annulla
        </Button>
        <Button variant="destructive" class="h-[30px]" data-testid="conferma-storno-pagamento" @click="conferma" :disabled="!puoConfermare">
          <Loader2 v-if="stornoForm.processing" class="w-4 h-4 mr-2 animate-spin" />
          Conferma storno
        </Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
