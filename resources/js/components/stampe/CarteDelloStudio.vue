<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Le carte dello studio, nelle impostazioni delle stampe: l'elenco delle carte con «Prova la carta», la carta nuova e la modifica, e «Quale carta
 * per quale documento». Una carta è a campi (lo studio e il condominio li scrive il programma, con il logo o senza) o con la carta intestata (lo studio
 * è stampato sulla carta, un PDF di una o due pagine o un'immagine A4, con i quattro margini dove la carta lascia lo spazio al testo); in tutte e due
 * il colore dei titoli e delle righe (nullo: i colori di sempre di ogni stampa). Ognuno dei cinque gruppi di documenti ha la sua carta, o la
 * predefinita; «La stessa per tutti» mette la stessa carta nei cinque. Una carta intestata appena caricata chiede di essere provata. Una carta che va
 * a campi tiene il file della carta intestata, salvo «Togli la carta intestata».
 *
 * Dopo una richiesta Inertia tiene la pagina e le dà le props nuove: le carte e i menu le leggono dal vivo, e la scelta per gruppo si rilegge
 * quando quella salvata cambia. Il messaggio di una richiesta delle carte esce qui, accanto a quello che si è fatto (la pagina resta dove è), e
 * `richiesta` dice alla pagina di non scriverlo anche in cima.
 */
import { computed, reactive, ref, watch } from 'vue'
import { router } from '@inertiajs/vue3'
import vSelect from 'vue-select'
import { Check, CircleAlert, ExternalLink, Pencil, Plus, Trash2, X } from 'lucide-vue-next'
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { NumberField, NumberFieldContent, NumberFieldDecrement, NumberFieldIncrement, NumberFieldInput } from '@/components/ui/number-field'
import Alert from '@/components/Alert.vue'
import CampoFile from '@/components/CampoFile.vue'
import { FILA_PULSANTI, PULSANTE_ROSSO, PULSANTE_SCURO } from '@/lib/finestre/pulsanti'
import { CAMPO } from '@/lib/moduli/campi'

/*
 * La grafica nuova (decisione 1037): due riquadri, «Le carte dello studio» con «Nuova carta» nell'intestazione e «Quale carta per quale
 * documento» con il salvataggio in fondo; la carta nuova o da cambiare in una finestra ancorata in alto, e «Elimina» con la sua finestra di conferma.
 */
const PULSANTE_CHIARO = 'inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg border border-neutral-300 bg-card px-2.5 text-xs font-semibold whitespace-nowrap text-foreground shadow-2xs transition-colors hover:bg-muted/70 disabled:cursor-not-allowed disabled:opacity-50 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700'
const PULSANTE_NERO = 'inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-2.5 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200'
const RIQUADRO = 'rounded-xl border border-border bg-card shadow-2xs'
const TESTA_RIQUADRO = 'flex flex-wrap items-center justify-between gap-x-4 gap-y-2 px-4 py-3 md:px-5'
/** Il titolo piccolo e grigio di un gruppo nella finestra della carta. */
const GRUPPO = 'text-xs font-semibold text-slate-500 dark:text-slate-400'
/** Una scelta della barra affiancata «A campi» / «Carta intestata»: la radio è nascosta, la scelta fatta è nera. */
const SCELTA = 'flex flex-1 cursor-pointer items-start gap-2 rounded-lg border border-neutral-300 bg-card px-3 py-2 text-sm transition-colors hover:bg-muted/60 has-checked:border-neutral-950 has-checked:ring-1 has-checked:ring-neutral-950 dark:border-border dark:has-checked:border-white dark:has-checked:ring-white'
const CASELLA = 'flex items-start gap-2 text-sm [&>input]:mt-0.5 [&>input]:size-4 [&>input]:shrink-0 [&>input]:accent-neutral-900 dark:[&>input]:accent-white'

interface Margini {
  alto: number
  basso: number
  sinistro: number
  destro: number
}
interface Carta {
  id: number
  nome: string
  aspetto: string
  mostra_logo: boolean
  colore: string | null
  predefinita: boolean
  usata_da: string[]
  carta_tipo?: string | null
  carta_pagine?: number | null
  margini?: Margini | null
  carta_illeggibile?: string | null
}
interface Gruppo {
  valore: string
  nome: string
  esempi: string
}

const props = defineProps<{
  carte: Carta[]
  cartaPerGruppo: Record<string, number | null>
  gruppi: Gruppo[]
  /** Il file più grande della carta intestata, già scritto per chi legge («10 MB»), dal server. */
  limiteCarta?: string
}>()

const emit = defineEmits<{ richiesta: [] }>()

interface Messaggio {
  type: 'success' | 'error' | 'warning' | 'info'
  message: string
}

/** Il valore di una scelta nei menu: l'id della carta, o «predefinita» per la carta predefinita (nullo). */
const PREDEFINITA = 'predefinita'
const valore = (id: number | null) => (id === null ? PREDEFINITA : String(id))
const id = (v: string) => (v === PREDEFINITA ? null : Number(v))

const predefinita = computed(() => props.carte.find((c) => c.predefinita) ?? null)

/** Le scelte dei menu dei gruppi: la predefinita con il suo nome intero, poi le carte. */
interface Scelta {
  valore: string
  etichetta: string
}
const sceltePerGruppo = computed<Scelta[]>(() => [
  { valore: PREDEFINITA, etichetta: `La carta predefinita${predefinita.value ? ` («${predefinita.value.nome}»)` : ''}` },
  ...props.carte.map((c) => ({ valore: String(c.id), etichetta: c.nome })),
])
const scelteStessaPerTutti = computed<Scelta[]>(() => [{ valore: '', etichetta: 'Una carta per ogni gruppo' }, ...sceltePerGruppo.value])
const riduci = (s: Scelta) => s.valore

// La scelta per gruppo, com'è arrivata: rimandata senza toccare niente è la stessa.
const scelteDa = (perGruppo: Record<string, number | null>) =>
  Object.fromEntries(props.gruppi.map((g) => [g.valore, valore(perGruppo[g.valore] ?? null)]))
const scelte = reactive<Record<string, string>>(scelteDa(props.cartaPerGruppo))

// La scelta salvata cambia (salvata da qui, o una carta scelta che non c'è più): i menu la rileggono. Un rifiuto rimanda la stessa scelta salvata, e
// i menu restano come li ha lasciati chi sceglieva.
watch(
  () => JSON.stringify(scelteDa(props.cartaPerGruppo)),
  () => Object.assign(scelte, scelteDa(props.cartaPerGruppo)),
)

/** Il messaggio dell'ultima richiesta delle carte, e dove esce: accanto alle carte o sotto la scelta per gruppo. */
const messaggio = ref<Messaggio | null>(null)
const doveIlMessaggio = ref<'carte' | 'scelte'>('carte')
const giroDelMessaggio = ref(0)
const leggiIlMessaggio = (dove: 'carte' | 'scelte') => (pagina: any) => {
  messaggio.value = (pagina?.props?.flash?.message as Messaggio | null | undefined) ?? null
  doveIlMessaggio.value = dove
  giroDelMessaggio.value++
}

const erroriScelte = ref<Record<string, string>>({})

/** «La stessa per tutti»: la carta dei cinque gruppi quando è la stessa; vuota quando i gruppi ne hanno di diverse. */
const stessaPerTutti = computed({
  get: () => {
    const tutte = Object.values(scelte)
    return tutte.length > 0 && tutte.every((v) => v === tutte[0]) ? tutte[0] : ''
  },
  set: (v: string) => {
    if (v === '') return
    for (const g of props.gruppi) scelte[g.valore] = v
  },
})

const salvaScelte = () => {
  emit('richiesta')
  router.put(route('impostazioni.stampe.carte.gruppi'), {
    carta_per_gruppo: Object.fromEntries(props.gruppi.map((g) => [g.valore, id(scelte[g.valore])])),
  }, {
    preserveScroll: true,
    onSuccess: (pagina: any) => {
      erroriScelte.value = {}
      leggiIlMessaggio('scelte')(pagina)
    },
    onError: (e: Record<string, string>) => {
      erroriScelte.value = e
      messaggio.value = null
    },
  })
}

// La carta nuova o da cambiare.
const COLORE_DI_PARTENZA = '#1e3a5f'
/** I margini proposti per una carta intestata nuova, in mm: si cambiano guardando la carta con «Prova la carta». */
const MARGINI_DI_PARTENZA: Margini = { alto: 45, basso: 25, sinistro: 20, destro: 20 }
/** I quattro margini, con il massimo di `CarteDelloStudio::regole()` (`MARGINE_ALTO_BASSO`, `MARGINE_LATI`): l'alto e il basso insieme li controlla il server. */
const LATI = [
  { lato: 'alto', etichetta: 'Alto', massimo: 150 },
  { lato: 'basso', etichetta: 'Basso', massimo: 150 },
  { lato: 'sinistro', etichetta: 'Sinistro', massimo: 50 },
  { lato: 'destro', etichetta: 'Destro', massimo: 50 },
] as const
const aperto = ref(false)
const modulo = reactive({
  id: null as number | null, nome: '', mostra_logo: true, conColore: false, colore: COLORE_DI_PARTENZA, predefinita: false,
  aspetto: 'campi', file: null as File | null, margini: { ...MARGINI_DI_PARTENZA } as Margini, togliCarta: false,
})
const errori = ref<Record<string, string>>({})
/** La carta intestata già salvata della carta che si cambia, detta in parole («PDF di 2 pagine»), anche se la carta è tornata a campi; null se non c'è. */
const cartaSalvata = ref<string | null>(null)

/** Che cosa è il file della carta intestata di una carta, in parole: «PDF di 2 pagine», «immagine A4»; null se non c'è. Una carta tornata a campi lo tiene. */
const fileDellaCarta = (c: Carta): string | null => {
  if (!c.carta_tipo) return null
  if (c.carta_tipo === 'pdf') return c.carta_pagine === 1 ? 'PDF di una pagina' : `PDF di ${c.carta_pagine} pagine`
  return 'immagine A4'
}
/** La carta intestata di una carta che la usa, in parole; null per una carta a campi. */
const comeECaricata = (c: Carta): string | null => (c.aspetto === 'carta' ? fileDellaCarta(c) : null)

const nuova = () => {
  Object.assign(modulo, { id: null, nome: '', mostra_logo: true, conColore: false, colore: COLORE_DI_PARTENZA, predefinita: false,
    aspetto: 'campi', file: null, margini: { ...MARGINI_DI_PARTENZA }, togliCarta: false })
  cartaSalvata.value = null
  errori.value = {}
  aperto.value = true
}

const modifica = (c: Carta) => {
  Object.assign(modulo, { id: c.id, nome: c.nome, mostra_logo: c.mostra_logo, conColore: c.colore !== null, colore: c.colore ?? COLORE_DI_PARTENZA, predefinita: c.predefinita,
    aspetto: c.aspetto === 'carta' ? 'carta' : 'campi', file: null, margini: { ...(c.margini ?? MARGINI_DI_PARTENZA) }, togliCarta: false })
  cartaSalvata.value = fileDellaCarta(c)
  errori.value = {}
  aperto.value = true
}

/**
 * La carta appena salvata con un file nuovo: la sua riga chiede di provarla. Una carta nuova si riconosce dal nome (unico). Una carta che le stampe usano
 * già (la predefinita, o scelta per un gruppo) esce così da subito.
 */
const daProvare = ref<{ id: number | null; nome: string } | null>(null)
const vaProvata = (c: Carta) => daProvare.value !== null
  && (daProvare.value.id !== null ? daProvare.value.id === c.id : c.nome.toLowerCase() === daProvare.value.nome.toLowerCase())
const giaUsata = (c: Carta) => c.predefinita || c.usata_da.length > 0

const salvaCarta = () => {
  const dati: Record<string, any> = { nome: modulo.nome, mostra_logo: modulo.mostra_logo, colore: modulo.conColore ? modulo.colore : null, predefinita: modulo.predefinita,
    aspetto: modulo.aspetto }
  // Il file della carta intestata si toglie solo da una carta che va a campi, e solo se lo si chiede.
  if (modulo.aspetto === 'campi' && modulo.togliCarta && cartaSalvata.value !== null) dati.togli_carta_intestata = true
  if (modulo.aspetto === 'carta') {
    // Un margine cancellato resta vuoto: il server chiede di scriverlo.
    for (const { lato } of LATI) {
      const scritto = modulo.margini[lato] as number | string | null
      dati[`margine_${lato}`] = scritto === '' || scritto === null ? null : Number(scritto)
    }
  }
  const conFile = modulo.aspetto === 'carta' && modulo.file !== null
  const salvata = { id: modulo.id, nome: modulo.nome.trim().replace(/\s+/g, ' ') }
  const opzioni = {
    preserveScroll: true,
    onSuccess: (pagina: any) => {
      aperto.value = false
      daProvare.value = conFile ? salvata : null
      leggiIlMessaggio('carte')(pagina)
    },
    onError: (e: Record<string, string>) => { errori.value = e },
  }
  emit('richiesta')
  // Un file va con un modulo: per la carta che si cambia, con il metodo detto nel modulo (il server lo legge come un PUT).
  if (conFile) {
    const conIlFile = { ...dati, carta: modulo.file }
    if (modulo.id === null) {
      router.post(route('impostazioni.stampe.carte.store'), conIlFile, { ...opzioni, forceFormData: true })
    } else {
      router.post(route('impostazioni.stampe.carte.update', { carta: modulo.id }), { ...conIlFile, _method: 'put' }, { ...opzioni, forceFormData: true })
    }
  } else if (modulo.id === null) {
    router.post(route('impostazioni.stampe.carte.store'), dati, opzioni)
  } else {
    router.put(route('impostazioni.stampe.carte.update', { carta: modulo.id }), dati, opzioni)
  }
}

/** L'indirizzo della prova della carta: il PDF si apre in una scheda nuova. */
const indirizzoDellaProva = (c: Carta) => route('impostazioni.stampe.carte.prova', { carta: c.id })

/** La carta da eliminare, nella finestra di conferma; null a finestra chiusa. */
const daEliminare = ref<Carta | null>(null)
const elimina = (c: Carta) => {
  daEliminare.value = c
}
const confermaElimina = () => {
  const c = daEliminare.value
  if (!c) return
  daEliminare.value = null
  emit('richiesta')
  router.delete(route('impostazioni.stampe.carte.destroy', { carta: c.id }), { preserveScroll: true, onSuccess: leggiIlMessaggio('carte') })
}
</script>

<template>
  <div class="space-y-5">
    <section :class="RIQUADRO" data-testid="carte-dello-studio">
      <div :class="TESTA_RIQUADRO">
        <div class="min-w-0 flex-1">
          <h2 class="text-sm font-semibold text-foreground">Le carte dello studio</h2>
          <p class="text-xs text-muted-foreground">
            Come esce la testata delle stampe: a campi, con lo studio scritto dal programma, o con la carta intestata dello studio sotto le stampe verticali.
            La predefinita la usano i documenti per cui non ne scegli un'altra.
          </p>
        </div>
        <button type="button" :class="PULSANTE_CHIARO" data-testid="nuova-carta" @click="nuova"><Plus class="size-3.5 shrink-0" aria-hidden="true" /> Nuova carta</button>
      </div>
      <!-- Il messaggio senza un contenitore suo: un successo si chiude da solo, e un contenitore vuoto resterebbe come una striscia nel riquadro. -->
      <Alert v-if="messaggio && doveIlMessaggio === 'carte'" :key="giroDelMessaggio" :message="messaggio.message" :type="messaggio.type" class="mx-4 mb-3 w-auto md:mx-5" />

      <ul class="divide-y divide-border border-t border-border">
        <li v-for="c in carte" :key="c.id" class="flex flex-col gap-3 px-4 py-3.5 sm:flex-row sm:items-center md:px-5" :data-testid="`carta-${c.id}`">
          <div class="min-w-0 flex-1 space-y-1">
            <div class="flex flex-wrap items-center gap-2">
              <span class="text-sm font-semibold text-foreground">{{ c.nome }}</span>
              <span v-if="c.predefinita" class="rounded-md bg-neutral-100 px-1.5 py-0.5 text-[11px] font-semibold text-neutral-700 dark:bg-neutral-800 dark:text-neutral-300">Predefinita</span>
            </div>
            <div class="flex flex-wrap items-center gap-x-2 gap-y-0.5 text-xs text-muted-foreground">
              <span>{{ comeECaricata(c) ? `Carta intestata: ${comeECaricata(c)}` : 'A campi' }}</span>
              <span aria-hidden="true">·</span>
              <span>{{ c.mostra_logo ? (c.aspetto === 'carta' ? 'Con il logo (sulle orizzontali)' : 'Con il logo') : 'Senza il logo' }}</span>
              <span aria-hidden="true">·</span>
              <span v-if="c.colore" class="inline-flex items-center gap-1">
                <span class="inline-block size-3 rounded-full border border-border" :style="{ backgroundColor: c.colore }"></span>{{ c.colore }}
              </span>
              <span v-else>I colori di sempre</span>
              <template v-if="c.usata_da.length > 0">
                <span aria-hidden="true">·</span>
                <span>Usata per: {{ c.usata_da.join(', ') }}</span>
              </template>
            </div>
            <p v-if="c.carta_illeggibile" class="text-xs text-red-600 dark:text-red-400" data-testid="carta-illeggibile">{{ c.carta_illeggibile }}</p>
            <p v-if="vaProvata(c)" class="text-xs text-amber-700 dark:text-amber-400" data-testid="da-provare">
              {{ giaUsata(c) ? 'La carta intestata è caricata, e le stampe che la usano escono già così: aprila con' : 'La carta intestata è caricata: prima di usarla, aprila con' }}
              <a :href="indirizzoDellaProva(c)" target="_blank" rel="noopener" class="font-medium underline">Prova la carta</a>
              e guarda dove cadono il condominio, il testo e il piede; se serve, cambia i margini.
            </p>
          </div>
          <div class="flex flex-wrap items-center gap-1.5">
            <a :href="indirizzoDellaProva(c)" target="_blank" rel="noopener" :class="PULSANTE_CHIARO" data-testid="prova-carta">
              <ExternalLink class="size-3.5 shrink-0" aria-hidden="true" /> Prova la carta
            </a>
            <button type="button" :class="PULSANTE_CHIARO" data-testid="modifica-carta" @click="modifica(c)"><Pencil class="size-3.5 shrink-0" aria-hidden="true" /> Modifica</button>
            <button v-if="!c.predefinita" type="button" :class="[PULSANTE_CHIARO, 'text-red-600 dark:text-red-400']" data-testid="elimina-carta" @click="elimina(c)">
              <Trash2 class="size-3.5 shrink-0" aria-hidden="true" /> Elimina
            </button>
          </div>
        </li>
      </ul>
    </section>

    <section :class="RIQUADRO" data-testid="carta-per-documento">
      <div :class="TESTA_RIQUADRO">
        <div class="min-w-0 flex-1">
          <h2 class="text-sm font-semibold text-foreground">Quale carta per quale documento</h2>
          <p class="text-xs text-muted-foreground">
            Ogni gruppo di documenti esce con la sua carta; senza una scelta, con la carta predefinita. Il modello F24 non ha carta: è dell'Agenzia delle Entrate.
          </p>
        </div>
      </div>
      <p v-if="erroriScelte.carta_per_gruppo" class="flex items-center gap-1.5 border-t border-border px-4 py-2.5 text-xs text-red-600 md:px-5 dark:text-red-400" data-testid="errore-carte-per-documento">
        <CircleAlert class="size-3.5 shrink-0" aria-hidden="true" />{{ erroriScelte.carta_per_gruppo }}
      </p>
      <div class="flex flex-col gap-2 border-t border-border bg-muted/40 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:gap-4 md:px-5" data-testid="stessa-per-tutti">
        <span class="text-sm font-semibold text-foreground">La stessa per tutti</span>
        <div class="menu-campo w-full sm:w-[360px]">
          <v-select v-model="stessaPerTutti" :options="scelteStessaPerTutti" label="etichetta" :reduce="riduci" :clearable="false"
            :searchable="false" class="carta-menu w-full bg-card text-sm" />
        </div>
      </div>
      <div v-for="g in gruppi" :key="g.valore" class="flex flex-col gap-2 border-t border-border px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:gap-4 md:px-5" :data-testid="`gruppo-${g.valore}`">
        <span class="min-w-0 flex-1">
          <span class="block text-sm font-semibold text-foreground">{{ g.nome }}</span>
          <span class="block text-[13px] leading-snug text-muted-foreground">{{ g.esempi }}</span>
        </span>
        <div class="w-full sm:w-[360px]">
          <div class="menu-campo w-full">
            <v-select v-model="scelte[g.valore]" :options="sceltePerGruppo" label="etichetta" :reduce="riduci" :clearable="false"
              :searchable="false" class="carta-menu w-full bg-card text-sm" />
          </div>
          <span v-if="erroriScelte[`carta_per_gruppo.${g.valore}`]" class="mt-1 flex items-center gap-1.5 text-xs text-red-600 dark:text-red-400">
            <CircleAlert class="size-3.5 shrink-0" aria-hidden="true" />{{ erroriScelte[`carta_per_gruppo.${g.valore}`] }}
          </span>
        </div>
      </div>
      <div class="flex flex-wrap items-center justify-end gap-2 border-t border-border px-4 py-3 md:px-5">
        <div v-if="messaggio && doveIlMessaggio === 'scelte'" class="mr-auto min-w-0 flex-1">
          <Alert :key="giroDelMessaggio" :message="messaggio.message" :type="messaggio.type" />
        </div>
        <button type="button" :class="[PULSANTE_NERO, 'px-3']" data-testid="salva-carte-per-documento" @click="salvaScelte">
          <Check class="size-3.5 shrink-0" aria-hidden="true" /> Salva la scelta delle carte
        </button>
      </div>
    </section>

    <!-- La carta nuova o da cambiare: una finestra ancorata in alto, come le altre (decisione 608). -->
    <Dialog :open="aperto" @update:open="(v: boolean) => (aperto = v)">
      <DialogContent class="top-[10vh] flex max-h-[80vh] translate-y-0 flex-col gap-0 p-0 sm:max-w-xl" @open-auto-focus.prevent>
        <div class="flex min-h-0 flex-1 flex-col" data-testid="modulo-carta">
          <DialogHeader class="border-b border-border px-6 pt-6 pb-4 text-left">
            <DialogTitle>{{ modulo.id === null ? 'Nuova carta' : 'Modifica la carta' }}</DialogTitle>
            <DialogDescription>«Prova la carta», dopo il salvataggio, apre un PDF con dati d'esempio e la testata della carta.</DialogDescription>
          </DialogHeader>

          <div class="min-h-0 flex-1 space-y-4 overflow-y-auto px-6 py-4">
            <label class="block space-y-1">
              <span :class="GRUPPO">Nome della carta</span>
              <Input v-model="modulo.nome" :class="CAMPO" data-testid="modulo-nome" />
              <span v-if="errori.nome" class="flex items-center gap-1.5 text-xs text-red-600 dark:text-red-400"><CircleAlert class="size-3.5 shrink-0" aria-hidden="true" />{{ errori.nome }}</span>
            </label>

            <div class="space-y-1.5 border-t border-border pt-4">
              <span :class="GRUPPO">Aspetto</span>
              <div class="flex flex-col gap-2 sm:flex-row">
                <label :class="SCELTA">
                  <input v-model="modulo.aspetto" type="radio" value="campi" class="sr-only" data-testid="aspetto-campi" />
                  <span><span class="block font-semibold">A campi</span><span class="block text-xs text-muted-foreground">Lo studio e il condominio li scrive il programma</span></span>
                </label>
                <label :class="SCELTA">
                  <input v-model="modulo.aspetto" type="radio" value="carta" class="sr-only" data-testid="aspetto-carta" />
                  <span><span class="block font-semibold">Carta intestata</span><span class="block text-xs text-muted-foreground">Lo studio è stampato sulla carta, sotto le stampe verticali</span></span>
                </label>
              </div>
            </div>

            <div v-if="modulo.aspetto === 'carta'" class="space-y-3 rounded-lg border border-border bg-muted/40 p-3" data-testid="modulo-carta-intestata">
              <div class="space-y-1">
                <span :class="GRUPPO">La carta intestata</span>
                <p v-if="cartaSalvata" class="text-sm">Caricata: {{ cartaSalvata }}. Scegli un file solo per cambiarla.</p>
                <CampoFile v-model="modulo.file" accept="application/pdf,image/jpeg" testid="modulo-file-carta" />
                <p class="text-xs text-muted-foreground">
                  Un PDF di una o due pagine A4 verticali (la prima pagina, e quella delle pagine seguenti), o un'immagine A4 verticale in JPG larga almeno 1.240 pixel{{
                    limiteCarta ? `, fino a ${limiteCarta}` : '' }}. Un PDF che il programma non legge si carica come immagine JPG.
                </p>
                <span v-if="errori.carta" class="flex items-center gap-1.5 text-xs text-red-600 dark:text-red-400"><CircleAlert class="size-3.5 shrink-0" aria-hidden="true" />{{ errori.carta }}</span>
              </div>
              <div class="space-y-1">
                <span :class="GRUPPO">I margini, in mm</span>
                <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                  <div v-for="m in LATI" :key="m.lato" class="space-y-1">
                    <label :for="`margine-${m.lato}`" class="block text-xs text-muted-foreground">{{ m.etichetta }}</label>
                    <NumberField :id="`margine-${m.lato}`" v-model="modulo.margini[m.lato]" :min="0" :max="m.massimo" :step="0.5">
                      <NumberFieldContent :class="errori[`margine_${m.lato}`] ? 'border-red-500 dark:border-red-400' : ''">
                        <NumberFieldDecrement />
                        <NumberFieldInput unita="mm" :data-testid="`margine-${m.lato}`" />
                        <NumberFieldIncrement />
                      </NumberFieldContent>
                    </NumberField>
                    <span v-if="errori[`margine_${m.lato}`]" class="block text-xs text-red-600 dark:text-red-400">{{ errori[`margine_${m.lato}`] }}</span>
                  </div>
                </div>
                <p class="text-xs text-muted-foreground">
                  I margini sinistro e destro fino a 50 mm; l'alto e il basso insieme fino a 150 mm. Il programma scrive il condominio in cima allo spazio libero, il
                  piede subito sopra il margine basso; nelle lettere il destinatario sta a destra, con le righe allineate al margine destro (la sua colonna comincia a 112 mm dal bordo del foglio): se usi buste con la finestra, guarda con «Prova la carta» dove cade l'indirizzo.
                </p>
              </div>
              <p class="text-xs text-muted-foreground">
                Sulle stampe orizzontali, e quando la carta non si legge, lo studio lo scrive il programma con i dati di «Lo studio, in testa alle stampe»: senza il
                nome non c'è.
              </p>
            </div>

            <div class="space-y-2.5 border-t border-border pt-4">
              <span :class="GRUPPO">Come esce</span>
              <label v-if="modulo.aspetto === 'campi' && cartaSalvata" :class="CASELLA" data-testid="togli-carta-intestata">
                <input v-model="modulo.togliCarta" type="checkbox" />
                <span>Togli la carta intestata caricata ({{ cartaSalvata }}): il file si cancella quando salvi. Senza la spunta resta, per tornare alla carta intestata
                  senza caricarla di nuovo.</span>
              </label>
              <label :class="CASELLA">
                <input v-model="modulo.mostra_logo" type="checkbox" data-testid="modulo-logo" />
                <span>Con il logo dello studio, accanto al nome{{ modulo.aspetto === 'carta' ? ' (nelle stampe orizzontali, che hanno la testata a campi)' : '' }}</span>
              </label>
              <div class="space-y-1.5">
                <label :class="CASELLA">
                  <input v-model="modulo.conColore" type="checkbox" data-testid="modulo-con-colore" />
                  <span>Un colore per i titoli e le righe (senza, ogni stampa ha i colori di sempre)</span>
                </label>
                <div v-if="modulo.conColore" class="flex items-center gap-2 pl-6">
                  <input v-model="modulo.colore" type="color" class="h-8 w-12 cursor-pointer rounded-md border border-border bg-card" data-testid="modulo-colore" />
                  <span class="text-xs text-muted-foreground">{{ modulo.colore }}: il corpo e le cifre restano del colore di sempre</span>
                </div>
                <span v-if="errori.colore" class="flex items-center gap-1.5 text-xs text-red-600 dark:text-red-400"><CircleAlert class="size-3.5 shrink-0" aria-hidden="true" />{{ errori.colore }}</span>
              </div>
              <label :class="CASELLA">
                <input v-model="modulo.predefinita" type="checkbox" :disabled="modulo.id !== null && predefinita?.id === modulo.id" data-testid="modulo-predefinita" />
                <span>La carta predefinita, per i documenti senza una carta scelta</span>
              </label>
              <span v-if="errori.predefinita" class="flex items-center gap-1.5 text-xs text-red-600 dark:text-red-400"><CircleAlert class="size-3.5 shrink-0" aria-hidden="true" />{{ errori.predefinita }}</span>
            </div>
          </div>

          <div :class="[FILA_PULSANTI, 'border-t border-border px-6 py-4']">
            <button type="button" :class="PULSANTE_SCURO" data-testid="salva-carta" @click="salvaCarta"><Check class="size-3.5 shrink-0" aria-hidden="true" /> Salva la carta</button>
            <button type="button" :class="[PULSANTE_CHIARO, 'px-3']" data-testid="annulla-carta" @click="aperto = false"><X class="size-3.5 shrink-0" aria-hidden="true" /> Annulla</button>
          </div>
        </div>
      </DialogContent>
    </Dialog>

    <!-- «Elimina»: la conferma in una finestra, con il nome della carta. -->
    <Dialog :open="daEliminare !== null" @update:open="(v: boolean) => { if (!v) daEliminare = null }">
      <DialogContent class="sm:max-w-md" data-testid="finestra-elimina-carta">
        <DialogHeader class="text-left">
          <DialogTitle>Eliminare la carta «{{ daEliminare?.nome }}»?</DialogTitle>
          <DialogDescription>Con la carta si cancella anche la carta intestata caricata, se c'è.</DialogDescription>
        </DialogHeader>
        <div :class="FILA_PULSANTI">
          <button type="button" :class="PULSANTE_ROSSO" data-testid="conferma-elimina-carta" @click="confermaElimina">
            <Trash2 class="size-3.5 shrink-0" aria-hidden="true" /> Elimina
          </button>
          <button type="button" :class="[PULSANTE_CHIARO, 'px-3']" @click="daEliminare = null"><X class="size-3.5 shrink-0" aria-hidden="true" /> Annulla</button>
        </div>
      </DialogContent>
    </Dialog>
  </div>
</template>

<style src="vue-select/dist/vue-select.css"></style>

<style scoped>
/* I colori del menu seguono il tema, come il fondo (bianco, e scuro nel tema scuro): il nome scelto e le scelte della lista aperta. */
.carta-menu {
  --vs-selected-color: var(--foreground);
  --vs-dropdown-bg: var(--background);
  --vs-dropdown-option-color: var(--foreground);
  --vs-controls-color: var(--muted-foreground);
}

/* La casella di ricerca del menu (che qui non cerca) non ruba spazio al nome scelto. */
.carta-menu :deep(.vs__search) {
  width: 0;
  min-width: 0;
  padding-left: 0 !important;
  padding-right: 0 !important;
}

/* Il nome intero della carta, nel menu e nella lista aperta: la scelta va a capo invece di tagliarsi o di uscire dalla colonna. */
.carta-menu :deep(.vs__selected),
.carta-menu :deep(.vs__dropdown-option) {
  white-space: normal;
}
</style>
