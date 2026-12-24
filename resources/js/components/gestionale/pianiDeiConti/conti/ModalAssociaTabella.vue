<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">

import { useForm } from '@inertiajs/vue3'
import { watch, nextTick, computed } from 'vue'
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogFooter } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Button } from '@/components/ui/button'
import { Badge } from '@/components/ui/badge'
import InputError from '@/components/InputError.vue'
import { useTabelle } from '@/composables/useTabelle'
import vSelect from 'vue-select'
import type { TabellaDropdown } from '@/types/gestionale/tabelle'
import type { Conto } from '@/types/gestionale/conti'
import SuggerimentoEntrataUsufrutto from './SuggerimentoEntrataUsufrutto.vue'
import { trans } from 'laravel-vue-i18n'
import { aDueDecimali, percentualeDalTesto, percentualeScritta } from '@/lib/gestionale/pianiConti/percentuale'

interface TabellaAssociata {
  id: number
  nome: string
  coefficiente: number
  ripartizioni: Array<{ soggetto: string; percentuale: number }>
}

interface Emits {
  (e: 'update:show', value: boolean): void
  (e: 'success', data: any): void
}

interface Props {
  show: boolean
  conto: Conto | null
  condominioId: number
  /** Se valorizzato → modalità MODIFICA */
  tabellaEsistente?: TabellaAssociata | null
  /** Residuo disponibile calcolato dal genitore */
  residuoDisponibile?: number
  /** ID delle tabelle già associate — filtra il dropdown in CREATE mode */
  tabelleGiaAssociateIds?: number[]
}

const props = defineProps<Props>()
const emit = defineEmits<Emits>()

const { tabelle, isLoading: isLoadingTabelle, fetchTabelle } = useTabelle()

const isEditMode = computed(() => !!props.tabellaEsistente)

const dialogTitle = computed(() =>
  isEditMode.value ? 'Modifica associazione tabella' : 'Associa tabella millesimale'
)

const submitLabel = computed(() =>
  isEditMode.value ? 'Salva modifiche' : 'Associa'
)

// Dropdown: esclude tabelle già associate al conto (solo in CREATE mode)
const tabelleDisponibili = computed(() => {
  const escludiIds = new Set(props.tabelleGiaAssociateIds ?? [])
  return tabelle.value.filter(t => !escludiIds.has(t.id))
})

const maxCoefficiente = computed(() => {
  if (isEditMode.value && props.tabellaEsistente) {
    return aDueDecimali((props.residuoDisponibile ?? 100) + Number(props.tabellaEsistente.coefficiente))
  }
  return aDueDecimali(props.residuoDisponibile ?? 100)
})

const form = useForm({
  tabella_millesimale_id: null as number | null,
  // Come sono scritte nelle caselle: si leggono con `percentualeDalTesto`, che prende la virgola come il punto.
  coefficiente:              100 as number | string,
  percentuale_proprietario:  100 as number | string,
  percentuale_inquilino:       0 as number | string,
  percentuale_usufruttuario:   0 as number | string,
})

const resetForm = () => {
  if (isEditMode.value && props.tabellaEsistente) {
    const t = props.tabellaEsistente
    form.tabella_millesimale_id    = t.id
    form.coefficiente              = percentualeScritta(Number(t.coefficiente))
    // Le righe a zero non si salvano: una riga assente vale 0 se ce n'è un'altra, e senza nessuna riga la voce è tutta del proprietario.
    // È la regola del motore e di «Modifica voce».
    form.percentuale_proprietario  = percentualeScritta(Number(t.ripartizioni.find(r => r.soggetto === 'proprietario')?.percentuale  ?? (t.ripartizioni.length === 0 ? 100 : 0)))
    form.percentuale_inquilino     = percentualeScritta(Number(t.ripartizioni.find(r => r.soggetto === 'inquilino')?.percentuale     ?? 0))
    form.percentuale_usufruttuario = percentualeScritta(Number(t.ripartizioni.find(r => r.soggetto === 'usufruttuario')?.percentuale ?? 0))
  } else {
    form.reset()
    form.coefficiente              = percentualeScritta(props.residuoDisponibile ?? 100)
    form.percentuale_proprietario  = 100
    form.percentuale_inquilino     = 0
    form.percentuale_usufruttuario = 0
  }
}

watch(() => props.show, (newVal) => {
  if (newVal) {
    fetchTabelle(props.condominioId)
    resetForm()
    nextTick(() => { document.getElementById('coefficiente')?.focus() })
  }
})

watch(() => props.tabellaEsistente, () => {
  if (props.show) resetForm()
})

const closeModal = () => {
  emit('update:show', false)
  form.reset()
}

const onDropdownTabelleOpen = () => {
  if (tabelle.value.length === 0) fetchTabelle(props.condominioId)
}

const sommaPercentuali = computed(() => aDueDecimali(
  percentualeDalTesto(form.percentuale_proprietario) +
  percentualeDalTesto(form.percentuale_inquilino) +
  percentualeDalTesto(form.percentuale_usufruttuario)
))

const coefficiente = computed(() => percentualeDalTesto(form.coefficiente))
const coefficienteNonValido = computed(() => !(coefficiente.value > 0 && coefficiente.value <= maxCoefficiente.value))

// Senza la tabella non c'è niente da associare: il pulsante resta spento, invece di mandare una richiesta che il server rifiuta.
const senzaTabella = computed(() => !isEditMode.value && !form.tabella_millesimale_id)

const submit = () => {
  if (!props.conto) return

  if (senzaTabella.value) {
    form.setError('tabella_millesimale_id', 'Scegli la tabella millesimale.')
    return
  }

  if (coefficienteNonValido.value) {
    form.setError('coefficiente', `Il coefficiente deve essere più di 0 e al massimo ${percentualeScritta(maxCoefficiente.value)}%`)
    return
  }

  if (sommaPercentuali.value !== 100) {
    form.setError('percentuale_proprietario', 'La somma delle percentuali deve essere 100%')
    return
  }

  emit('success', {
    tabella_millesimale_id:    form.tabella_millesimale_id,
    coefficiente:              coefficiente.value,
    percentuale_proprietario:  percentualeDalTesto(form.percentuale_proprietario),
    percentuale_inquilino:     percentualeDalTesto(form.percentuale_inquilino),
    percentuale_usufruttuario: percentualeDalTesto(form.percentuale_usufruttuario),
    _tabellaId: isEditMode.value ? props.tabellaEsistente!.id : null,
    _isEdit:    isEditMode.value,
  })

  closeModal()
}
</script>

<template>
  <Dialog v-model:open="props.show" @update:open="closeModal">
    <DialogContent class="sm:max-w-[500px]">
      <DialogHeader>
        <DialogTitle>{{ dialogTitle }}</DialogTitle>
      </DialogHeader>

      <form @submit.prevent="submit" class="space-y-4 mt-4">

        <!-- Tabella millesimale -->
        <div>
          <Label for="tabella" class="required">Tabella millesimale</Label>

          <!-- EDIT MODE: nome bloccato -->
          <div v-if="isEditMode"
               class="flex items-center gap-2 px-3 py-2 rounded-md border bg-muted/40 text-sm font-medium text-foreground">
            <span class="flex-1">{{ props.tabellaEsistente?.nome }}</span>
            <span class="text-[10px] font-bold uppercase tracking-wider text-muted-foreground bg-muted px-2 py-0.5 rounded">
              bloccata
            </span>
          </div>

          <!-- CREATE MODE: dropdown filtrato -->
          <v-select
            v-else
            id="tabella"
            :options="tabelleDisponibili"
            label="nome"
            v-model="form.tabella_millesimale_id"
            placeholder="Seleziona tabella millesimale"
            :reduce="(t: TabellaDropdown) => t.id"
            @open="onDropdownTabelleOpen"
            :loading="isLoadingTabelle"
            :clearable="true"
          >
            <template #no-options>
              <div class="text-sm text-gray-500 p-2">
                <template v-if="isLoadingTabelle">Caricamento tabelle...</template>
                <template v-else-if="tabelleDisponibili.length === 0">
                  Tutte le tabelle disponibili sono già associate a questa voce
                </template>
                <template v-else>Nessuna tabella disponibile</template>
              </div>
            </template>
            <template #option="option">
              <span>{{ option.nome }}</span>
            </template>
          </v-select>

          <InputError :message="form.errors.tabella_millesimale_id" />
        </div>

        <!-- Coefficiente di attribuzione -->
        <div>
          <div class="flex items-center justify-between mb-1">
            <Label for="coefficiente" class="required">Coefficiente di attribuzione</Label>
            <Badge
              variant="outline"
              class="text-[10px] px-2 h-5 rounded-md tabular-nums"
              :class="maxCoefficiente === 0
                ? 'bg-red-50 text-red-600 border-red-200'
                : 'bg-emerald-50 text-emerald-700 border-emerald-200'"
            >
              max {{ percentualeScritta(maxCoefficiente) }}% disponibile
            </Badge>
          </div>

          <div class="relative">
            <Input
              id="coefficiente"
              v-model="form.coefficiente"
              inputmode="decimal"
              placeholder="100"
              class="pr-12"
              :class="coefficienteNonValido && form.coefficiente ? 'border-red-400' : ''"
            />
            <div class="absolute inset-y-0 right-0 flex items-center pr-3 pointer-events-none">
              <span class="text-gray-500">%</span>
            </div>
          </div>

          <p class="text-xs text-gray-500 mt-1">
            Percentuale della voce attribuita a questa tabella
            <span class="font-medium">(al massimo {{ percentualeScritta(maxCoefficiente) }}%)</span>
          </p>
          <InputError :message="form.errors.coefficiente" />
        </div>

        <!-- Ripartizioni per soggetti -->
        <div class="border-t pt-4">
          <Label class="text-sm font-medium mb-3 block">Ripartizione per soggetti</Label>
          <div class="grid grid-cols-3 gap-4">
            <div>
              <Label for="proprietario" class="text-xs">{{ trans('gestionale.list_pages.piani_conti.show.new_entry_modal.labels.owner_percent') }}</Label>
              <Input
                id="proprietario"
                v-model="form.percentuale_proprietario"
                inputmode="decimal"
                placeholder="100"
              />
            </div>
            <div>
              <Label for="inquilino" class="text-xs">{{ trans('gestionale.list_pages.piani_conti.show.new_entry_modal.labels.tenant_percent') }}</Label>
              <Input
                id="inquilino"
                v-model="form.percentuale_inquilino"
                inputmode="decimal"
                placeholder="0"
              />
            </div>
            <div>
              <Label for="usufruttuario" class="text-xs">{{ trans('gestionale.list_pages.piani_conti.show.new_entry_modal.labels.usufructuary_percent') }}</Label>
              <Input
                id="usufruttuario"
                v-model="form.percentuale_usufruttuario"
                inputmode="decimal"
                placeholder="0"
              />
            </div>
          </div>

          <div class="flex justify-between items-center mt-2">
            <p class="text-xs font-medium"
               :class="sommaPercentuali === 100 ? 'text-emerald-600' : 'text-red-500'">
              <template v-if="Number.isNaN(sommaPercentuali)">Scrivi le percentuali in cifre.</template>
              <template v-else>
                Totale: {{ percentualeScritta(sommaPercentuali) }}%
                <span v-if="sommaPercentuali < 100"> (mancano {{ percentualeScritta(100 - sommaPercentuali) }}%)</span>
                <span v-else-if="sommaPercentuali > 100"> ({{ percentualeScritta(sommaPercentuali - 100) }}% in più)</span>
              </template>
            </p>
            <Button
              v-if="sommaPercentuali !== 100"
              type="button" variant="outline" size="sm" class="text-xs"
              @click="form.percentuale_proprietario = 100; form.percentuale_inquilino = 0; form.percentuale_usufruttuario = 0;"
            >
              Reset
            </Button>
          </div>
          <InputError :message="form.errors.percentuale_proprietario" />
          <SuggerimentoEntrataUsufrutto v-if="props.conto?.tipo === 'entrata'" class="mt-3" />
        </div>

        <DialogFooter class="flex justify-end space-x-2 mt-6">
          <Button type="button" variant="outline" @click="closeModal">Annulla</Button>
          <Button
            type="submit"
            :disabled="form.processing || senzaTabella || coefficienteNonValido || sommaPercentuali !== 100"
          >
            {{ form.processing ? 'Salvataggio...' : submitLabel }}
          </Button>
        </DialogFooter>
      </form>
    </DialogContent>
  </Dialog>
</template>

<style src="vue-select/dist/vue-select.css"></style>

<style scoped>
.required::after {
  content: " *";
  color: #ef4444;
}
input:focus {
  outline: none !important;
  box-shadow: none !important;
  border-color: #d1d5db !important;
}
</style>