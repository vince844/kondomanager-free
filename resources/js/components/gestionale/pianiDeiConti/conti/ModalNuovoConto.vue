<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">

import { useForm } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogFooter } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Textarea } from '@/components/ui/textarea'
import { Button } from '@/components/ui/button'
import { Switch } from '@/components/ui/switch'
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip'
import { CircleAlert, Info, Plus } from 'lucide-vue-next'
import InputError from '@/components/InputError.vue'
import { useTabelle } from '@/composables/useTabelle'
import { useCapitoliConti, type CapitoloDropdown } from '@/composables/useCapitoliConti'
import vSelect from 'vue-select'
import MoneyInput from '@/components/MoneyInput.vue'
import SuggerimentoEntrataUsufrutto from './SuggerimentoEntrataUsufrutto.vue'
import { trans } from 'laravel-vue-i18n'
import type { TabellaDropdown } from '@/types/gestionale/tabelle'
import TabellaConAlcuneUnitaDialog from '@/components/gestionale/tabelle/TabellaConAlcuneUnitaDialog.vue'
import { centesimiDaTesto } from '@/lib/gestionale/tabelle/tabellaConAlcuneUnita'

// La natura fiscale della spesa, nel menu «Natura spesa» (decisione 392: v-select, non il <select> del browser): le stesse quattro voci di prima.
const NATURE_SPESA = [
  { value: 'standard', label: 'Standard (Beni/Servizi)' },
  { value: 'professionista', label: 'Professionista (Rit. Acconto)' },
  { value: 'lavori', label: 'Lavori Edili (Bonus/Ristr.)' },
  { value: 'utenza', label: 'Utenza (Luce/Gas/Acqua)' },
]

interface Emits {
  (e: 'update:show', value: boolean): void
  (e: 'success'): void
}

interface Props {
  show: boolean
  condominioId: number
  esercizioId: number
  pianoContoId: number
  fornitori?: Array<{ id: number, ragione_sociale: string }> 
  /**
   * Decisione 1140 (1.13.0-beta.2): dalla pagina di un esercizio terminato una voce nuova nasce a € 0,00, e l'importo si scrive dalla
   * pagina dell'in corso. La frase del server (`ImportoDellaVoce::fraseDelFermo`, anche per l'approvato e il bloccato); null nell'in corso.
   */
  importoFermo?: string | null
  /** «Modifica condomini» (Coda 1016): chi può creare una tabella ha l'ultima riga del menu «Tabella millesimale», «Una tabella con alcune unità…». */
  puoCreareTabelle?: boolean
}

const props = withDefaults(defineProps<Props>(), { importoFermo: null, puoCreareTabelle: false })
const emit = defineEmits<Emits>()
const isCapitolo = ref(false)
const isSottoConto = ref(false)
const richiedeGiaVersato = ref(false)
const { tabelle, isLoading: isLoadingTabelle, fetchTabelle } = useTabelle()
const { capitoli, isLoading: isLoadingCapitoli, fetchCapitoliConti, reset: resetCapitoli } = useCapitoliConti()
/** I capitoli che un piano approvato tiene: una voce nuova sotto di loro cambierebbe quel piano, e il salvataggio lo rifiuta (`CreateContoRequest`). */
const capitoloSelezionabile = (c: CapitoloDropdown) => !c.blocco
const ciSonoCapitoliBloccati = computed(() => capitoli.value.some((c) => !!c.blocco))

const moneyOptions = ref({
  prefix: '',              
  suffix: '',              
  thousands: '.',          
  decimal: ',',          
  precision: 2,            
  allowBlank: false,
  masked: true,
  // Il segno lo decide il tipo della voce: il meno non si scrive (come nel Wallet dei saldi e nel modulo del piano).
  disableNegative: true
})

const form = useForm({
  nome: '',
  codice: '', 
  default_fornitore_id: null as number | null, 
  tipo_spesa: 'standard', 
  tipo: 'spesa' as 'spesa' | 'entrata',
  importo: '',
  descrizione: '',
  note: '',
  parent_id: null as number | null,
  tabella_millesimale_id: '' as string | number,
  percentuale_proprietario: 100,
  percentuale_inquilino: 0,
  percentuale_usufruttuario: 0,
  isCapitolo: false,
  isSottoConto: false,
  richiedeGiaVersato: false,
})

watch(isCapitolo, (val) => {
  if (val) {
    isSottoConto.value = false
    form.parent_id = null
    richiedeGiaVersato.value = false
    form.richiedeGiaVersato = false
  }
  form.isCapitolo = val
})

watch(richiedeGiaVersato, (val) => {
  form.richiedeGiaVersato = val
})

watch(isSottoConto, (val) => {
  if (val) {
    isCapitolo.value = false
  }
  form.isSottoConto = val 
})

watch(() => form.tabella_millesimale_id, () => {
  form.clearErrors('tabella_millesimale_id')
})

watch(() => form.parent_id, () => {
  form.clearErrors('parent_id')
})

watch(() => form.codice, () => {
  form.clearErrors('codice')
})

const closeModal = () => {
  emit('update:show', false)
  form.reset()
  form.clearErrors()
  // Gli interruttori con il modulo: la finestra resta montata, e riaperta li mostrerebbe accesi con il modulo che dice di no.
  isCapitolo.value = false
  isSottoConto.value = false
  richiedeGiaVersato.value = false
}

// «Una tabella con alcune unità» (Coda 1016): la finestra si apre sopra questa, e la tabella nata torna scelta nella voce **senza** toccare ciò che c'è già scritto
// (la richiesta è una chiamata JSON, non un invio di pagina). L'elenco delle tabelle si rilegge, così la nuova c'è e le altre pure.
const alcuneUnitaAperta = ref(false)
const importoDellaVoce = computed(() => centesimiDaTesto(form.importo))

// Il fuoco esce dal menu prima che la finestra si apra: alla chiusura torna dov'era, e sul menu lo riaprirebbe da solo.
const campoTabella = ref<HTMLElement | null>(null)
const apriAlcuneUnita = () => {
  campoTabella.value?.focus({ preventScroll: true })
  alcuneUnitaAperta.value = true
}

const usaLaTabella = async (tabella: { id: number, nome: string }) => {
  await fetchTabelle(props.condominioId)
  form.tabella_millesimale_id = tabella.id
}

const onDropdownTabelleOpen = () => {
  if (tabelle.value.length === 0) {
    fetchTabelle(props.condominioId)
  }
}

const onDropdownCapitoliOpen = () => {
  if (capitoli.value.length === 0) {
    fetchCapitoliConti(props.condominioId, props.pianoContoId)
  }
}

// Il terminato (decisione 1140): la voce nasce a € 0,00, e il campo spento lo mostra da subito.
watch(() => [props.show, props.importoFermo], () => {
  if (props.show && props.importoFermo !== null) form.importo = '0,00'
}, { immediate: true })

const submit = () => {
  if (props.importoFermo !== null) form.importo = '0,00'
  form.post(route('admin.gestionale.esercizi.piani-conti.conti.store', {
    condominio: props.condominioId,
    esercizio: props.esercizioId,
    pianoConto: props.pianoContoId 
  }), {
    preserveScroll: true,
    // Dopo un rifiuto la finestra resta com'è, con ogni motivo sotto la sua casella: si corregge e si salva di nuovo la stessa voce. Spegnere «È un
    // sotto-conto» toglieva il capitolo, e il secondo «Salva» creava la voce fuori.
    onSuccess: () => {
      resetCapitoli()
      emit('success')
      closeModal()
    },
  })
}
</script>

<template>
  <Dialog v-model:open="props.show" @update:open="closeModal">
    <DialogContent class="sm:max-w-[700px]"> <DialogHeader>
        <DialogTitle>Nuova voce di spesa o capitolo</DialogTitle>
      </DialogHeader>

      <div class="grid gap-4 py-4 overflow-y-auto px-6 max-h-[70vh]">
          <form @submit.prevent="submit" class="space-y-4 mt-2">
            <input type="hidden" v-model="form.isCapitolo" />
            <input type="hidden" v-model="form.isSottoConto" />
            <input type="hidden" v-model="form.richiedeGiaVersato" />

            <div class="grid grid-cols-4 gap-4">
               <div class="col-span-1">
                  <Label for="codice">Codice</Label>
                  <Input id="codice" v-model="form.codice" placeholder="A.1" class="mt-1" :aria-invalid="form.errors.codice ? 'true' : undefined" />
               </div>
               <div class="col-span-3">
                  <Label for="nome">Nome Voce</Label>
                  <Input id="nome" v-model="form.nome" placeholder="Es. Pulizia Scale" class="mt-1" required />
                  <InputError :message="form.errors.nome" />
               </div>
               <p v-if="form.errors.codice" class="col-span-4 -mt-2 flex items-center gap-1.5 text-xs text-red-600 dark:text-red-500" data-errore-codice>
                  <CircleAlert class="h-3.5 w-3.5 shrink-0" />
                  <span class="truncate" :title="form.errors.codice">{{ form.errors.codice }}</span>
               </p>
            </div>

            <div>
              <Label for="descrizione">Descrizione</Label>
              <Textarea id="descrizione" v-model="form.descrizione" placeholder="Descrizione..." class="mt-1" />
            </div>

            <div class="flex items-center gap-6 pb-2">
              <Label class="font-medium">Tipo di movimento</Label>
              <div class="flex items-center gap-2">
                <input type="radio" id="spesa" value="spesa" v-model="form.tipo" />
                <Label for="spesa">Spesa (uscita)</Label>
              </div>
              <div class="flex items-center gap-2">
                <input type="radio" id="entrata" value="entrata" v-model="form.tipo" />
                <Label for="entrata">Entrata</Label>
              </div>
            </div>
            <InputError :message="form.errors.tipo" />

            <div class="flex flex-col gap-3 border-y border-gray-100 py-3">
               <div class="flex items-center justify-between">
                 <Label for="isCapitolo" class="cursor-pointer">È un capitolo di spesa?</Label>
                 <Switch id="isCapitolo" v-model="isCapitolo" :disabled="isSottoConto" />
               </div>
               <div class="flex items-center justify-between">
                 <Label for="isSottoConto" class="cursor-pointer">È un sotto-conto di spesa?</Label>
                 <Switch id="isSottoConto" v-model="isSottoConto" :disabled="isCapitolo" />
               </div>
               <div v-if="!isCapitolo" class="flex items-center justify-between">
                 <div class="flex items-center gap-1.5">
                   <Label for="richiedeGiaVersato" class="cursor-pointer">Voce di spesa da esercizio precedente</Label>
                   <TooltipProvider :delay-duration="300">
                     <Tooltip>
                       <TooltipTrigger as-child>
                         <Info class="h-3.5 w-3.5 cursor-help text-muted-foreground transition-colors hover:text-foreground" />
                       </TooltipTrigger>
                       <TooltipContent side="top">
                         Attiva questa opzione se la voce riporta una spesa già in parte
                         raccolta prima di passare a Kondomanager (es. un accantonamento
                         deliberato l'anno scorso). Comparirà nell'elenco "Già versato",
                         dove potrai registrare quanto ogni unità ha già versato: il
                         riparto chiederà poi solo il residuo.
                       </TooltipContent>
                     </Tooltip>
                   </TooltipProvider>
                 </div>
                 <Switch id="richiedeGiaVersato" v-model="richiedeGiaVersato" />
               </div>
            </div>
            <InputError :message="form.errors.isCapitolo ?? form.errors.isSottoConto ?? form.errors.richiedeGiaVersato" />

            <div v-if="isSottoConto">
              <Label>Capitolo padre</Label>
              <v-select
                :options="capitoli"
                label="nome"
                v-model="form.parent_id"
                placeholder="Seleziona capitolo padre"
                :reduce="(c: CapitoloDropdown) => c.id"
                @open="onDropdownCapitoliOpen"
                :loading="isLoadingCapitoli"
                :clearable="true"
                :selectable="capitoloSelezionabile"
                class="mt-1"
              >
                <template #option="capitolo">
                  <span :class="{ 'text-slate-400': !!capitolo.blocco }">{{ capitolo.blocco ? `${capitolo.nome} (${capitolo.blocco})` : capitolo.nome }}</span>
                </template>
              </v-select>
              <p v-if="ciSonoCapitoliBloccati" class="text-[11px] text-slate-500 mt-1">
                I capitoli che un piano approvato tiene non si scelgono finché il piano non torna in bozza.
              </p>
              <InputError :message="form.errors.parent_id" />
            </div>

            <div v-if="!isCapitolo" class="bg-slate-50 dark:bg-slate-900 p-4 rounded-md border border-slate-200 dark:border-slate-800 grid grid-cols-2 gap-4">
                <div>
                   <Label for="fornitore" class="text-xs font-semibold uppercase text-slate-500 dark:text-slate-400">Fornitore Suggerito</Label>
                   <!-- Decisione 392 (Coda 634): i menu con v-select, non con il <select> del browser. Vuoto è «nessun fornitore». -->
                   <v-select
                      input-id="fornitore"
                      :options="props.fornitori ?? []"
                      label="ragione_sociale"
                      v-model="form.default_fornitore_id"
                      :reduce="(f: { id: number }) => f.id"
                      :clearable="true"
                      placeholder="Nessuno"
                      class="mt-1"
                   />
                   <p class="text-[10px] text-slate-500 dark:text-slate-400 mt-1">Verrà precompilato nelle fatture.</p>
                   <InputError :message="form.errors.default_fornitore_id" />
                </div>

                <div>
                   <Label for="tipo_spesa" class="text-xs font-semibold uppercase text-slate-500 dark:text-slate-400">Natura Spesa (Fiscale)</Label>
                   <v-select
                      input-id="tipo_spesa"
                      :options="NATURE_SPESA"
                      label="label"
                      v-model="form.tipo_spesa"
                      :reduce="(n: { value: string }) => n.value"
                      :clearable="false"
                      class="mt-1"
                   />
                   <InputError :message="form.errors.tipo_spesa" />
                </div>
            </div>

            <div v-if="!isCapitolo">
              <Label for="importo">Importo Preventivato</Label>
              <MoneyInput
                id="importo"
                v-model="form.importo"
                :money-options="moneyOptions"
                :lazy="true" 
                placeholder="0,00"
                class="mt-1"
                :disabled="props.importoFermo !== null"
                :class="{ 'opacity-60 bg-gray-100 cursor-not-allowed': props.importoFermo !== null }"
                @focus="form.clearErrors('importo')"
              />
              <p v-if="props.importoFermo" class="mt-1 text-xs text-slate-600 dark:text-slate-400" data-testid="importo-fermo">La voce nasce a € 0,00. {{ props.importoFermo }}</p>
              <p v-else class="mt-1 text-xs text-muted-foreground">Si scrive senza il segno: lo decide il tipo della voce.</p>
              <!-- Seconda prova a video della beta.12: una voce di entrata si crea anche con il preventivo a zero (gli interessi di mora, per esempio). -->
              <p v-if="form.tipo === 'entrata'" class="mt-1 text-xs text-muted-foreground" data-testid="entrata-a-zero">Per una voce di entrata puoi lasciarlo a zero: per esempio gli interessi di mora, che non si prevedono.</p>
              <InputError :message="form.errors.importo" />
            </div>

            <div v-if="!isCapitolo" ref="campoTabella" tabindex="-1" class="outline-none">
              <Label>Tabella millesimale</Label>
              <v-select
                :options="tabelle"
                label="nome"
                v-model="form.tabella_millesimale_id"
                placeholder="Seleziona tabella millesimale"
                :reduce="(t: TabellaDropdown) => t.id"
                @open="onDropdownTabelleOpen"
                :loading="isLoadingTabelle"
                :clearable="true"
                class="mt-1"
              >
                <!-- Coda 1016: l'ultima riga del menu. -->
                <template v-if="props.puoCreareTabelle" #list-footer>
                  <li class="flex cursor-pointer items-center gap-1.5 border-t px-3 py-1.5 text-sm hover:bg-slate-100 dark:hover:bg-slate-800" data-testid="tabella-con-alcune-unita"
                      @mousedown.prevent.stop="apriAlcuneUnita">
                    <Plus class="h-3.5 w-3.5" /> Una tabella con alcune unità…
                  </li>
                </template>
              </v-select>
              <InputError :message="form.errors.tabella_millesimale_id" />
            </div>

            <div v-if="!isCapitolo" class="grid grid-cols-3 gap-4 bg-gray-50 dark:bg-slate-900 p-3 rounded-md">
              <div>
                <Label class="text-xs">{{ trans('gestionale.list_pages.piani_conti.show.new_entry_modal.labels.owner_percent') }}</Label>
                <Input v-model="form.percentuale_proprietario" placeholder="100" class="h-8 mt-1" />
              </div>
              <div>
                <Label class="text-xs">{{ trans('gestionale.list_pages.piani_conti.show.new_entry_modal.labels.tenant_percent') }}</Label>
                <Input v-model="form.percentuale_inquilino" placeholder="0" class="h-8 mt-1" />
              </div>
              <div>
                <Label class="text-xs">{{ trans('gestionale.list_pages.piani_conti.show.new_entry_modal.labels.usufructuary_percent') }}</Label>
                <Input v-model="form.percentuale_usufruttuario" placeholder="0" class="h-8 mt-1" />
              </div>
              <!-- «La somma delle percentuali deve essere 100%» arriva sul proprietario: sotto le tre caselle, come in «Modifica voce». -->
              <InputError class="col-span-3" data-errore-percentuali
                :message="form.errors.percentuale_proprietario ?? form.errors.percentuale_inquilino ?? form.errors.percentuale_usufruttuario" />
            </div>

            <SuggerimentoEntrataUsufrutto v-if="!isCapitolo && form.tipo === 'entrata'" />

            <div>
              <Label for="note">Note</Label>
              <Textarea id="note" v-model="form.note" placeholder="Note opzionali..." class="mt-1" />
            </div>

            <DialogFooter class="flex justify-end space-x-2 mt-6">
              <Button type="button" variant="outline" @click="closeModal">Annulla</Button>
              <Button type="submit" :disabled="form.processing">
                {{ form.processing ? 'Salvataggio...' : 'Salva' }}
              </Button>
            </DialogFooter>
          </form>
      </div>

      <TabellaConAlcuneUnitaDialog
        v-if="alcuneUnitaAperta"
        v-model:open="alcuneUnitaAperta"
        :condominio-id="props.condominioId"
        contesto="voce"
        :importo-centesimi="importoDellaVoce"
        @creata="usaLaTabella"
      />
    </DialogContent>
  </Dialog>
</template>

<style src="vue-select/dist/vue-select.css"></style>