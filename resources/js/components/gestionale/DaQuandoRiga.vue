<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La riga «Questi millesimi valgono dal 2027…» (Coda 956, decisione 1281): sulla pagina dei millesimi e su quella della voce, quando un anno già fatto ha dati
 * diversi da quelli di oggi. Una frase sola, con i pulsanti a destra. Per i millesimi la griglia ha una colonna in sola lettura per ogni anno: «Nascondi il
 * 2026» la toglie e lascia la frase, con «Mostra il 2026». Con «Usa questi anche per il 2026» le cifre si calcolano al clic e si confermano nella finestra.
 * Con il 2026 approvato il pulsante non c'è e la colonna resta: il gesto c'è solo se una stagione ancora aperta lo tocca (decisione 1288).
 */
import { computed, ref } from 'vue'
import { router } from '@inertiajs/vue3'
import { Info } from 'lucide-vue-next'
import { Button } from '@/components/ui/button'
import DaQuandoValgonoDialog from '@/components/gestionale/DaQuandoValgonoDialog.vue'
import { useDaQuando } from '@/composables/useDaQuando'
import { etichettaDelNascondi, fraseDellaRiga, haIlGesto, type RigaDaQuando, type ValoreDellaScelta } from '@/lib/gestionale/daQuando/daQuando'

const props = withDefaults(defineProps<{
  riga: RigaDaQuando | null | undefined
  /** La rotta del gesto: POST senza `dal` dà la finestra con le cifre, con `dal = anche_terminato` scrive. */
  url: string
  /** La colonna degli anni fatti è a vista (la pagina dei millesimi); nella pagina della voce non c'è colonna. */
  mostra?: boolean
}>(), { mostra: true })

const emit = defineEmits<{ (e: 'fatto'): void; (e: 'update:mostra', valore: boolean): void }>()

const lavora = ref(false)
const daQuando = useDaQuando()

const conColonna = computed(() => props.riga?.genere !== 'voce')

const invia = (dal?: ValoreDellaScelta) => {
  lavora.value = true
  router.post(props.url, dal ? { dal } : {}, {
    preserveScroll: true,
    onFinish: () => { lavora.value = false },
    onSuccess: (page: any) => {
      const chiede = daQuando.apri(page, (scelta: ValoreDellaScelta) => {
        if (scelta === 'anche_terminato') invia('anche_terminato')
      })
      if (!chiede) emit('fatto')
    },
  })
}

/** La finestra di questo gesto si apre con «Anche per…» già segnata: è la scelta che l'utente ha appena fatto con il clic. */
const finestra = computed(() => (daQuando.finestra.value ? { ...daQuando.finestra.value, predefinita: 'anche_terminato' as const } : null))
</script>

<template>
  <div
    v-if="riga"
    data-testid="da-quando-riga"
    class="flex flex-wrap items-center justify-between gap-3 rounded-md border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm text-slate-700 dark:border-slate-700 dark:bg-slate-800/50 dark:text-slate-200"
  >
    <p class="flex min-w-0 flex-1 items-start gap-2">
      <Info class="mt-0.5 h-4 w-4 shrink-0 text-slate-400" />
      <span>{{ fraseDellaRiga(riga) }}</span>
    </p>
    <div class="flex flex-wrap gap-2">
      <Button
        v-if="conColonna"
        type="button"
        variant="outline"
        class="h-[30px] px-3 text-xs"
        data-testid="da-quando-nascondi"
        @click="emit('update:mostra', !props.mostra)"
      >
        {{ etichettaDelNascondi(riga, props.mostra) }}
      </Button>
      <Button v-if="haIlGesto(riga)" type="button" variant="outline" class="h-[30px] px-3 text-xs" :disabled="lavora" @click="invia()">
        Usa questi anche per il {{ riga.anni[0] ?? riga.righe[0].nome }}
      </Button>
    </div>
  </div>

  <DaQuandoValgonoDialog :finestra="finestra" @scelta="daQuando.scegli" @annulla="daQuando.annulla" />
</template>
