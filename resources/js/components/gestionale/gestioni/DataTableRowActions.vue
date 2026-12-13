<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">

import { computed, ref } from 'vue'
import { router, Link } from "@inertiajs/vue3"
import { Button } from '@/components/ui/button'
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuTrigger } from '@/components/ui/dropdown-menu'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import { Trash2, FilePenLine, MoreHorizontal, Link2, Flag, Undo2 } from 'lucide-vue-next'
import FinestraChiudiILavori from '@/components/gestionale/gestioni/FinestraChiudiILavori.vue'
import FinestraRiapriILavori from '@/components/gestionale/gestioni/FinestraRiapriILavori.vue'
import { usePermission } from "@/composables/permissions"
import { useDateConverter } from '@/composables/useDateConverter'
import type { AggancioAllInCorso, Gestione } from '@/types/gestionale/gestioni'
import type { Building } from '@/types/buildings'
import type { Esercizio } from '@/types/gestionale/esercizi'

const props = defineProps<{
  gestione: Gestione,
  esercizio: Esercizio
  condominio: Building
  aggancio?: AggancioAllInCorso | null
}>()

const gestioneID = ref<number | null>(null)
const isAlertOpen = ref(false)
const isDropdownOpen = ref(false)
const isDeleting = ref(false)

const { generateRoute } = usePermission()
const { toItalian } = useDateConverter()

function handleDelete(targetGestione: Gestione) {
  gestioneID.value = targetGestione.id
  isDropdownOpen.value = false
  setTimeout(() => {
    isAlertOpen.value = true
  }, 200)
}

function closeModal() {
  gestioneID.value = null
  isAlertOpen.value = false
  isDropdownOpen.value = false
}

// «Aggancia al 2027» (decisione 1161): per una gestione che l'esercizio in corso dopo quello della pagina non ha. Solo l'aggancio, con la fotografia
// delle sue voci: nient'altro della gestione cambia (`GestioneController::aggancio`).
const agganciabile = computed(() => !!props.aggancio && !props.aggancio.gia.includes(props.gestione.id))
// Le gestioni di un esercizio approvato o bloccato non cambiano (1235 (1), 1240): niente «Modifica» né «Elimina», «Aggancia» resta.
// Senza «Aggancia» il menu non ha niente da offrire e non compare.
const esercizioFermo = computed(() => ['approvato', 'bloccato', 'chiuso'].includes(props.esercizio?.stato ?? ''))
// Una straordinaria finita prima dell'inizio dell'in corso (Coda 968) entra senza un periodo, come al clic e nell'importatore: la conferma lo dice prima del
// clic, con la frase del messaggio del server (`GestioneController::aggancio`). Un'ordinaria prende i suoi giorni nell'esercizio (Coda 978).
const giorno = (data?: string | null) => (data ?? '').slice(0, 10)
const senzaPeriodo = computed<string | null>(() => {
  if (props.gestione.tipo !== 'straordinaria' || !props.aggancio) return null
  if (props.gestione.data_fine && giorno(props.gestione.data_fine) < giorno(props.aggancio.inizio)) return `è finita il ${toItalian(props.gestione.data_fine)}`
  if (props.gestione.data_inizio && giorno(props.gestione.data_inizio) > giorno(props.aggancio.fine)) return `comincia il ${toItalian(props.gestione.data_inizio)}`

  return null
})
const descrizioneAggancio = computed(() => senzaPeriodo.value
  ? `La gestione entra anche ${props.aggancio?.nel}, in corso, senza un periodo: ${senzaPeriodo.value}. `
    + `Il suo piano rate ${props.aggancio?.nel.replace(/^nel /, 'del ')} si crea da «Piani rate». Qui nome e date non cambiano.`
  : `La gestione entra anche ${props.aggancio?.nel}, in corso, e lì si crea il suo piano rate. Qui nome e date non cambiano.`)
// «Chiudi i lavori» e «Riapri i lavori» (Coda 1037): una straordinaria in corso si chiude, una chiusa si riapre finché l'anno della fine non è approvato.
// Non dalla pagina di un esercizio fermo, come «Modifica».
const siChiude = computed(() => !esercizioFermo.value && !!props.gestione.lavori?.in_corso)
const siRiapre = computed(() => !esercizioFermo.value && !!props.gestione.lavori?.si_riapre)
const finestraDeiLavori = ref<'chiudi' | 'riapri' | null>(null)

function apriLavori(quale: 'chiudi' | 'riapri') {
  isDropdownOpen.value = false
  setTimeout(() => {
    finestraDeiLavori.value = quale
  }, 200)
}

const isAggancioOpen = ref(false)
const isAgganciando = ref(false)

function apriAggancio() {
  isDropdownOpen.value = false
  setTimeout(() => {
    isAggancioOpen.value = true
  }, 200)
}

function aggancia() {
  if (isAgganciando.value) return
  isAgganciando.value = true

  router.post(route(generateRoute('gestionale.esercizi.gestioni.aggancio'), { condominio: props.condominio.id, esercizio: props.esercizio.id, gestione: props.gestione.id }), {}, {
    preserveScroll: true,
    // L'elenco che arriva è di un altro esercizio con lo stesso componente: si rimonta la pagina, così il filtro e la pagina del 2026 non restano nel 2027.
    preserveState: false,
    onSuccess: () => {
      isAggancioOpen.value = false
    },
    onFinish: () => {
      isAgganciando.value = false
    }
  })
}

function deleteGestione() {
  if (gestioneID.value === null || isDeleting.value) return

  const id = gestioneID.value
  isDeleting.value = true

  router.delete(route(generateRoute('gestionale.esercizi.gestioni.destroy'), { condominio: props.condominio.id, esercizio: props.esercizio.id, gestione: props.gestione.id }), {
    preserveScroll: true,
    preserveState: true,
    only: ['flash', 'gestioni'],
    onSuccess: () => {
      closeModal()
    },
    onError: () => {
      console.error('Errore durante la cancellazione.')
    },
    onFinish: () => {
      isDeleting.value = false
    }
  })
}
</script>


<template>
  <DropdownMenu v-if="!esercizioFermo || agganciabile">
    <DropdownMenuTrigger as-child>
      <Button variant="ghost" class="w-8 h-8 p-0" aria-label="Apri menu azioni">
        <MoreHorizontal class="w-4 h-4" />
      </Button>
    </DropdownMenuTrigger>
    <DropdownMenuContent align="end">
      <DropdownMenuLabel>Azioni</DropdownMenuLabel>

      <DropdownMenuItem v-if="!esercizioFermo" data-test="modifica">
        <Link
          :href="route(generateRoute('gestionale.esercizi.gestioni.edit'), { condominio: props.condominio.id, esercizio: props.esercizio.id, gestione: props.gestione.id })"
          preserve-state
          class="flex items-center gap-2"
        >
          <FilePenLine class="w-4 h-4 text-xs" />
          Modifica
        </Link>
      </DropdownMenuItem>

      <DropdownMenuItem v-if="siChiude" data-test="chiudi-lavori" @click="apriLavori('chiudi')">
        <Flag class="w-4 h-4 text-xs" />
        Chiudi i lavori
      </DropdownMenuItem>

      <DropdownMenuItem v-if="siRiapre" data-test="riapri-lavori" @click="apriLavori('riapri')">
        <Undo2 class="w-4 h-4 text-xs" />
        Riapri i lavori
      </DropdownMenuItem>

      <DropdownMenuItem v-if="agganciabile" data-test="aggancia" @click="apriAggancio">
        <Link2 class="w-4 h-4 text-xs" />
        Aggancia {{ aggancio?.al }}
      </DropdownMenuItem>

      <DropdownMenuItem
        v-if="!esercizioFermo"
        data-test="elimina"
        @click="handleDelete(gestione)"
      >
        <Trash2 class="w-4 h-4 text-xs" />
        Elimina
      </DropdownMenuItem>
    </DropdownMenuContent>
  </DropdownMenu>

  <ConfirmDialog
    v-model:modelValue="isAlertOpen"
    title="Sei sicuro di voler eliminare questa gestione?"
    description="Questa azione non è reversibile. Eliminerà la gestione e tutti i dati ad essa associati."
    :loading="isDeleting"
    @confirm="deleteGestione"
  />

  <ConfirmDialog
    v-if="agganciabile"
    v-model:modelValue="isAggancioOpen"
    :title="`Agganciare «${gestione.nome}» ${aggancio?.al}?`"
    :description="descrizioneAggancio"
    :confirm-text="`Aggancia ${aggancio?.al}`"
    :loading="isAgganciando"
    @confirm="aggancia"
  />

  <FinestraChiudiILavori
    v-if="siChiude && finestraDeiLavori === 'chiudi'"
    :open="true"
    :condominio-id="props.condominio.id"
    :esercizio-id="props.esercizio.id"
    :gestione-id="props.gestione.id"
    :nome="props.gestione.nome"
    @update:open="finestraDeiLavori = $event ? 'chiudi' : null"
  />

  <FinestraRiapriILavori
    v-if="siRiapre && finestraDeiLavori === 'riapri'"
    :open="true"
    :condominio-id="props.condominio.id"
    :esercizio-id="props.esercizio.id"
    :gestione-id="props.gestione.id"
    :nome="props.gestione.nome"
    @update:open="finestraDeiLavori = $event ? 'riapri' : null"
  />

</template>
