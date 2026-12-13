<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La finestra «Da quando valgono?» (Coda 956, decisioni 1281, 1287, 1288): una sola per le quattro strade che cambiano i millesimi, i consumi o la
 * divisione di una voce. Due scelte, con le cifre per persona; «Annulla» lascia tutto com'era, anche la griglia. Niente scelta nascosta: la finestra
 * compare sempre, anche quando una scelta è già segnata.
 */
import { ref, watch, computed } from 'vue'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { euroFermo } from '@/lib/euroFermo'
import {
  sceltaIniziale,
  scelteInOrdine,
  type FinestraDaQuando,
  type ValoreDellaScelta,
} from '@/lib/gestionale/daQuando/daQuando'

const props = defineProps<{ finestra: FinestraDaQuando | null }>()
const emit = defineEmits<{ (e: 'scelta', valore: ValoreDellaScelta): void; (e: 'annulla'): void }>()

const scelta = ref<ValoreDellaScelta>('prossimo')
watch(() => props.finestra, (f) => { if (f) scelta.value = sceltaIniziale(f) }, { immediate: true })

const scelte = computed(() => (props.finestra ? scelteInOrdine(props.finestra) : []))
const conferma = () => emit('scelta', scelta.value)
</script>

<template>
  <Dialog :open="finestra !== null" @update:open="(aperta: boolean) => { if (!aperta) emit('annulla') }">
    <DialogContent v-if="finestra" class="max-w-xl">
      <DialogHeader class="pr-8">
        <DialogTitle>{{ finestra.titolo }}</DialogTitle>
        <DialogDescription>{{ finestra.sottotitolo }}</DialogDescription>
      </DialogHeader>

      <div class="space-y-3" role="radiogroup" :aria-label="finestra.titolo">
        <label
          v-for="s in scelte"
          :key="s.valore"
          class="flex cursor-pointer items-start gap-3 rounded-md border p-3 transition-colors"
          :class="scelta === s.valore
            ? 'border-primary bg-primary/5 dark:bg-primary/10'
            : 'border-slate-200 hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800/60'"
        >
          <input v-model="scelta" type="radio" name="da-quando" :value="s.valore" class="mt-1 h-4 w-4 shrink-0 accent-primary" />
          <span class="min-w-0 flex-1 space-y-1">
            <span class="flex flex-wrap items-center gap-2">
              <span class="text-sm font-semibold">{{ s.titolo }}</span>
              <span
                v-if="s.consigliata"
                class="rounded-md bg-emerald-100 px-1.5 py-0.5 text-[11px] font-semibold text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300"
              >Consigliata</span>
            </span>
            <span class="block text-sm text-slate-600 dark:text-slate-300">{{ euroFermo(s.testo) }}</span>
            <span v-for="g in s.cifre ?? []" :key="g.titolo" class="block pt-1.5 text-sm" data-testid="da-quando-cifre">
              <span class="block text-xs font-semibold text-slate-700 dark:text-slate-200">{{ g.titolo }}</span>
              <span
                v-for="(r, i) in g.righe"
                :key="i"
                class="flex flex-wrap items-baseline justify-between gap-x-4 border-b border-slate-200/70 py-1 text-slate-600 dark:border-slate-700/70 dark:text-slate-300"
              >
                <span class="min-w-0">{{ r.nome }}</span>
                <span class="ml-auto whitespace-nowrap tabular-nums">
                  {{ euroFermo(r.prima) }} <span aria-hidden="true" class="text-slate-400">→</span><span class="sr-only">, poi</span>
                  <span class="ml-1 font-semibold text-slate-800 dark:text-slate-100">{{ euroFermo(r.dopo) }}</span>
                </span>
              </span>
              <span v-if="g.altre" class="block pt-1 text-xs text-slate-500 dark:text-slate-400">{{ g.altre }}</span>
            </span>
          </span>
        </label>
      </div>

      <p class="text-xs text-slate-500 dark:text-slate-400">{{ finestra.nota }}</p>

      <DialogFooter class="gap-2 sm:gap-2">
        <Button type="button" variant="ghost" class="h-[30px] px-4 text-xs" @click="emit('annulla')">Annulla</Button>
        <Button type="button" class="h-[30px] px-4 text-xs" @click="conferma">Salva</Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
