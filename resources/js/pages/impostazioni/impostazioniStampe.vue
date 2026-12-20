<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Le impostazioni delle stampe nella grafica nuova (decisione 1037): in alto «‹ Impostazioni», «Storia» e «Guida»; tre card con lo stato
 * salvato (lo studio, la carta predefinita, la firma); poi i riquadri. «Lo studio, in testa alle stampe» e «Il piede e la firma» sono il modulo delle
 * impostazioni, con «Salva impostazioni» e «Annulla» nella barra in basso, che resta visibile finché si è nel modulo e si ferma prima delle carte; le
 * carte e la scelta per gruppo si salvano da sole, ognuna con il suo pulsante; in fondo il rimando ai modelli delle lettere. Il logo e la firma in
 * due caselle (decisione 1038).
 */
import { Head, Link, useForm, usePage } from '@inertiajs/vue3'
import AppLayout from '@/layouts/AppLayout.vue'
import { ref, computed, watch } from 'vue'
import { Textarea } from '@/components/ui/textarea'
import { Input } from '@/components/ui/input'
import { Switch } from '@/components/ui/switch'
import { BookOpen, Building2, Check, ChevronLeft, ChevronRight, ImageOff, ImageUp, LayoutTemplate, LoaderCircle, PenLine, PenTool, Signature, Trash2, Upload, X } from 'lucide-vue-next'
import { trans } from 'laravel-vue-i18n'
import Alert from '@/components/Alert.vue'
import AvvisoNonSalvato from '@/components/AvvisoNonSalvato.vue'
import StoriaDellaScheda from '@/components/registroModifiche/StoriaDellaScheda.vue'

import PrintSetupGuide from '@/components/guides/PrintSetupGuide.vue'
import CarteDelloStudio from '@/components/stampe/CarteDelloStudio.vue'
import FirmaDaDisegnare from '@/components/stampe/FirmaDaDisegnare.vue'
import SuggerimentoDellaI from '@/components/assemblee/convocazione/SuggerimentoDellaI.vue'

/** I pulsanti chiari di 30 px: «‹ Impostazioni», «Annulla», «Carica», «Togli». */
const PULSANTE_CHIARO = 'inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg border border-neutral-300 bg-card px-2.5 text-xs font-semibold whitespace-nowrap text-foreground shadow-2xs transition-colors hover:bg-muted/70 disabled:cursor-not-allowed disabled:opacity-50 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700'
/** Il pulsante nero: «Guida» in alto, «Salva impostazioni» in basso. */
const PULSANTE_NERO = 'inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-2.5 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200'
/** Il riquadro di una parte della pagina, e la sua intestazione. */
const RIQUADRO = 'rounded-xl border border-border bg-card shadow-2xs'
const TESTA_RIQUADRO = 'flex flex-wrap items-baseline justify-between gap-x-4 gap-y-0.5 px-4 py-3 md:px-5'
/** Una riga con l'interruttore piccolo a destra, in alto, anche al telefono. */
const RIGA_INTERRUTTORE = 'flex items-start justify-between gap-4 px-4 py-3.5 md:px-5'
/** Una riga a tutta larghezza: il titolo, il campo sotto. */
const RIGA = 'px-4 py-3.5 md:px-5'
const TITOLO_RIGA = 'block text-sm font-semibold text-foreground'
const SPIEGAZIONE_RIGA = 'text-[13px] leading-snug text-muted-foreground'
/*
 * Il logo e la firma (decisione 1038): una casella larga uguale per tutti e due. Vuota è un riquadro tratteggiato che si tocca per caricare il file; caricata è
 * l'anteprima sul bianco della carta (le stampe escono su carta bianca, anche nel tema scuro), con sotto da dove viene e «Cambia» e «Togli».
 */
const CASELLA_IMMAGINE = 'w-full shrink-0 sm:w-[260px]'
const DA_CARICARE = 'group flex h-[118px] w-full cursor-pointer flex-col items-center justify-center gap-1 rounded-lg border border-dashed border-neutral-300 bg-muted/30 px-3 text-center transition-colors hover:border-neutral-500 hover:bg-muted/60 dark:border-border dark:hover:border-neutral-500'
const ICONA_DA_CARICARE = 'mb-0.5 flex size-8 items-center justify-center rounded-md bg-card text-muted-foreground shadow-2xs ring-1 ring-border transition-colors group-hover:text-foreground'
const IMMAGINE_CARICATA = 'overflow-hidden rounded-lg border border-border bg-card shadow-2xs'
const FOGLIO = 'flex h-[84px] items-center justify-center bg-white p-3'
const PIEDE_IMMAGINE = 'flex items-center justify-between gap-2 border-t border-border py-1 pr-1 pl-2.5'
const AZIONE_IMMAGINE = 'inline-flex h-[26px] cursor-pointer items-center gap-1 rounded-md px-2 text-xs font-semibold text-foreground transition-colors hover:bg-muted'
const AZIONE_TOGLI = 'text-muted-foreground hover:bg-red-50 hover:text-red-600 dark:hover:bg-red-950/40 dark:hover:text-red-400'
const NON_SI_APRE = 'flex flex-col items-center gap-0.5 px-2 text-center text-[11px] leading-snug text-neutral-500 [&>svg]:mb-0.5'

const page = usePage()

// I valori di partenza del modulo, letti una volta. Dopo un salvataggio riuscito i campi dello studio si rileggono dalle props nuove, cioè come il
// server li ha salvati (senza spazi, il codice fiscale in maiuscolo); un rifiuto lascia quello che si era scritto.
const {
  nota_legale_stampe,
  /** Limite di caricamento già scritto per l'utente («2 MB»), calcolato dal server. */
  limiteFirma,
  /** Lo studio in testa alle stampe. */
  studio,
} = page.props as any

// Quello che il salvataggio cambia, letto dal vivo: dopo una richiesta Inertia tiene la pagina e le dà le props nuove.
const props = computed(() => page.props as any)
/** L'indirizzo della firma e del logo salvati, se ci sono. */
const firmaSalvata = computed<string | null>(() => props.value.firma_stampe_url || null)
const logoSalvato = computed<string | null>(() => props.value.logo_stampe_url || null)
/** Perché la firma salvata pesa su ogni stampa e va caricata di nuovo; null se non serve. */
const firmaDaRicaricareSalvata = computed<string | null>(() => props.value.firma_da_ricaricare || null)
/** Le carte dello studio, la carta di ogni gruppo di documenti (nullo: la predefinita) e i cinque gruppi con i loro esempi. */
const carte = computed(() => props.value.carte ?? [])
const cartaPerGruppo = computed(() => props.value.carta_per_gruppo ?? {})
const gruppiCarta = computed(() => props.value.gruppi_carta ?? [])
/** Il file più grande della carta intestata, già scritto per chi legge, dal server. */
const limiteCarta = computed<string | undefined>(() => props.value.limiteCarta ?? undefined)

/** Lo studio come l'ha salvato il server. */
const studioSalvato = computed<Record<string, string | null | undefined>>(() => props.value.studio ?? {})

const flashMessage = computed(() => props.value.flash?.message)

/** Il messaggio in cima è quello del modulo delle impostazioni: le carte scrivono il loro nella loro sezione. */
const messaggioDelleCarte = ref(false)

const form = useForm({
  nota_legale_stampe: (nota_legale_stampe as string) || '',
  firma_stampe: null as File | null,
  delete_firma_stampe: false,
  logo_stampe: null as File | null,
  delete_logo_stampe: false,
  studio_nome: studio?.nome ?? '',
  studio_indirizzo: studio?.indirizzo ?? '',
  studio_email: studio?.email ?? '',
  studio_pec: studio?.pec ?? '',
  studio_telefono: studio?.telefono ?? '',
  studio_comune: studio?.comune ?? '',
  studio_partita_iva: studio?.partita_iva ?? '',
  studio_codice_fiscale: studio?.codice_fiscale ?? '',
  studio_sito: studio?.sito ?? '',
  /** Decisione 966: indirizzo, telefono ed email dello studio nella pagina iniziale. */
  studio_recapiti_pubblici: Boolean((page.props as any).studio_recapiti_pubblici),
})

/** I campi dello studio: in testa alle stampe, accanto al condominio. */
const campiStudio = [
  { campo: 'studio_nome', etichetta: 'Nome dello studio', tipo: 'text' },
  { campo: 'studio_indirizzo', etichetta: 'Indirizzo', tipo: 'text' },
  { campo: 'studio_partita_iva', etichetta: 'Partita IVA (11 cifre)', tipo: 'text' },
  { campo: 'studio_codice_fiscale', etichetta: 'Codice fiscale', tipo: 'text' },
  { campo: 'studio_email', etichetta: 'Email', tipo: 'email', nota: 'Qui arrivano le risposte a lettere, ricevute, avvisi di compensazione, conguagli e promemoria delle assemblee.' },
  { campo: 'studio_pec', etichetta: 'PEC', tipo: 'email' },
  { campo: 'studio_telefono', etichetta: 'Telefono', tipo: 'text' },
  { campo: 'studio_sito', etichetta: 'Sito', tipo: 'text' },
  { campo: 'studio_comune', etichetta: 'Comune (accanto all\'indirizzo e nel luogo delle lettere; se è vuoto, vale quello del condominio)', tipo: 'text' },
] as const

const showGuide = ref(false)

const signaturePreviewUrl = ref<string | null>(firmaSalvata.value)

/** La richiesta di caricare di nuovo la firma: sparisce quando se ne sceglie una nuova. */
const firmaDaRicaricare = ref<string | null>(firmaDaRicaricareSalvata.value)

/** Una firma nuova, scelta come file o disegnata (decisione 1039): per il modulo è lo stesso file, da mandare con «Salva impostazioni». */
const usaLaFirma = (file: File) => {
  form.firma_stampe = file
  form.delete_firma_stampe = false
  signaturePreviewUrl.value = URL.createObjectURL(file)
  firmaDaRicaricare.value = null
}

const handleSignatureUpload = (e: Event) => {
  const target = e.target as HTMLInputElement
  if (target.files && target.files.length > 0) usaLaFirma(target.files[0])
}

/** «Disegna la firma»: la finestra con il riquadro; la firma disegnata prende il posto del file scelto, se c'era. */
const disegnaFirma = ref(false)
const usaLaFirmaDisegnata = (file: File) => {
  const input = document.getElementById('firma-stampe-upload') as HTMLInputElement | null
  if (input) input.value = ''
  usaLaFirma(file)
}

const removeSignature = () => {
  form.firma_stampe = null
  form.delete_firma_stampe = true
  signaturePreviewUrl.value = null
  const input = document.getElementById('firma-stampe-upload') as HTMLInputElement
  if (input) input.value = ''
}

/** Il logo dello studio: come la firma, un PNG o un JPG; si stampa accanto al nome dello studio. */
const anteprimaLogo = ref<string | null>(logoSalvato.value)

// Un salvataggio che cambia la firma o il logo (caricato, o tolto): l'anteprima è quella del server, e il file scelto non si manda di nuovo. Un
// rifiuto rimanda gli stessi indirizzi, e quello che si era scelto resta da mandare.
watch(firmaSalvata, (nuova) => {
  signaturePreviewUrl.value = nuova
  form.firma_stampe = null
  form.delete_firma_stampe = false
  const input = document.getElementById('firma-stampe-upload') as HTMLInputElement | null
  if (input) input.value = ''
})
watch(logoSalvato, (nuovo) => {
  anteprimaLogo.value = nuovo
  form.logo_stampe = null
  form.delete_logo_stampe = false
  const input = document.getElementById('logo-stampe-upload') as HTMLInputElement | null
  if (input) input.value = ''
})
/** L'anteprima che il browser non riesce ad aprire (per esempio il file salvato che non c'è più sul disco): al posto dell'icona rotta, una frase. */
const logoNonSiApre = ref(false)
const firmaNonSiApre = ref(false)
watch(anteprimaLogo, () => { logoNonSiApre.value = false })
watch(signaturePreviewUrl, () => { firmaNonSiApre.value = false })
watch(firmaDaRicaricareSalvata, (nuova) => {
  firmaDaRicaricare.value = nuova
})

const caricaLogo = (e: Event) => {
  const target = e.target as HTMLInputElement
  if (target.files && target.files.length > 0) {
    const file = target.files[0]
    form.logo_stampe = file
    form.delete_logo_stampe = false
    anteprimaLogo.value = URL.createObjectURL(file)
  }
}

const rimuoviLogo = () => {
  form.logo_stampe = null
  form.delete_logo_stampe = true
  anteprimaLogo.value = null
  const input = document.getElementById('logo-stampe-upload') as HTMLInputElement
  if (input) input.value = ''
}

/*
 * L'esito si legge nella barra in basso, accanto a «Salva impostazioni», come nelle impostazioni generali: la pagina resta dov'è
 * (`preserveScroll`), e il messaggio in cima, salvando dal fondo, non si vedeva. Resta finché non si cambia di nuovo qualcosa; il messaggio in
 * cima per lo stesso salvataggio non si ripete.
 */
type MessaggioDelServer = { message: string; type: string }
type EsitoDelSalvataggio = { riuscito: boolean; testo: string; flash: MessaggioDelServer; dati: string }
const esitoDelSalvataggio = ref<EsitoDelSalvataggio | null>(null)
const datiDelModulo = () => JSON.stringify(form.data())
const esitoNellaBarra = computed(() => {
  const esito = esitoDelSalvataggio.value
  return esito && !form.hasErrors && esito.dati === datiDelModulo() ? esito : null
})
const flashInCima = computed(() => {
  const inCima = flashMessage.value
  if (!inCima || messaggioDelleCarte.value) return null
  const dellEsito = esitoDelSalvataggio.value?.flash
  return dellEsito && inCima.message === dellEsito.message && inCima.type === dellEsito.type ? null : inCima
})
const oraDiAdesso = () => new Date().toLocaleTimeString('it-IT', { hour: '2-digit', minute: '2-digit' })

const submit = () => {
  messaggioDelleCarte.value = false
  esitoDelSalvataggio.value = null
  form.post(route('impostazioni.stampe.store'), {
    preserveScroll: true,
    onSuccess: (pagina: any) => {
      for (const { campo } of campiStudio) (form as any)[campo] = studioSalvato.value[campo.slice('studio_'.length)] ?? ''
      form.studio_recapiti_pubblici = Boolean(props.value.studio_recapiti_pubblici)
      const flash = (pagina?.props as { flash?: { message?: MessaggioDelServer } } | undefined)?.flash?.message
      if (!flash) return
      esitoDelSalvataggio.value = {
        riuscito: flash.type === 'success',
        testo: flash.type === 'success' ? `Impostazioni salvate alle ${oraDiAdesso()}` : flash.message,
        flash: { message: flash.message, type: flash.type },
        dati: datiDelModulo(),
      }
    },
  })
}

/*
 * Le tre card in alto: lo stato salvato, letto dalle props (non dal modulo che si sta scrivendo).
 */
const cardDelloStudio = computed(() => {
  const nome = (studioSalvato.value.nome ?? '').trim()
  return nome
    ? { valore: nome, nota: 'In testa alle stampe a campi, accanto al condominio' }
    : { valore: 'Senza nome', nota: 'Senza il nome, la testata è quella del solo condominio' }
})
const cardDellaCarta = computed(() => {
  const tutte = carte.value as { nome: string; predefinita: boolean; aspetto: string; mostra_logo: boolean }[]
  const predefinita = tutte.find((c) => c.predefinita)
  const quante = tutte.length === 1 ? 'una carta in tutto' : `${tutte.length} carte in tutto`
  if (!predefinita) return { valore: 'Nessuna', nota: quante }
  const aspetto = predefinita.aspetto === 'carta' ? 'Carta intestata' : (predefinita.mostra_logo ? 'A campi, con il logo' : 'A campi, senza il logo')
  return { valore: predefinita.nome, nota: `${aspetto}; ${quante}` }
})
const cardDellaFirma = computed(() => {
  if (!firmaSalvata.value) return { valore: 'Nessuna firma', nota: 'Riparti, prospetti, lettere e ricevute escono senza' }
  if (firmaDaRicaricareSalvata.value) return { valore: 'Da caricare di nuovo', nota: 'La firma salvata pesa su ogni stampa' }
  return { valore: 'Caricata', nota: 'Su riparti, prospetti, lettere, ricevute e avvisi' }
})
</script>

<template>
  <AppLayout :breadcrumbs="[]" sfondo="grigio">
    <Head :title="trans('impostazioni.dialogs.print_settings_title')" />

    <div class="mx-auto w-full max-w-7xl space-y-5 px-4 pt-4 pb-8 sm:px-6 md:pt-6">
      <h1 class="sr-only">{{ trans('impostazioni.dialogs.print_settings_title') }}</h1>

      <!-- In alto: «‹ Impostazioni» a sinistra; «Storia» e «Guida» nera, per ultima, a destra. -->
      <div class="flex flex-wrap items-center justify-between gap-2">
        <Link href="/impostazioni" data-azione="impostazioni" :class="PULSANTE_CHIARO">
          <ChevronLeft class="size-3.5 shrink-0" aria-hidden="true" />
          <span>{{ trans('impostazioni.label.settings') }}</span>
        </Link>
        <div
          class="sm:min-h-[38px] flex flex-wrap items-center justify-end gap-2 [&_button[data-testid='pulsante-storia']]:h-[30px] [&_button[data-testid='pulsante-storia']]:rounded-lg [&_button[data-testid='pulsante-storia']]:border-neutral-300 [&_button[data-testid='pulsante-storia']]:dark:border-neutral-700 [&_button[data-testid='pulsante-storia']]:dark:bg-neutral-800 [&_button[data-testid='pulsante-storia']]:dark:hover:bg-neutral-700 [&_button[data-testid='pulsante-storia']]:bg-card [&_button[data-testid='pulsante-storia']]:px-2.5 [&_button[data-testid='pulsante-storia']]:text-xs [&_button[data-testid='pulsante-storia']]:font-semibold [&_button[data-testid='pulsante-storia']]:text-foreground [&_button[data-testid='pulsante-storia']]:shadow-2xs [&_button[data-testid='pulsante-storia']]:hover:bg-muted/70"
        >
          <StoriaDellaScheda tipo="impostazioni_stampe" />
          <button type="button" data-azione="guida" :class="PULSANTE_NERO" @click="showGuide = true">
            <BookOpen class="size-3.5 shrink-0" aria-hidden="true" />
            <span>Guida</span>
          </button>
        </div>
      </div>

      <div v-if="flashInCima">
        <Alert :message="flashInCima.message" :type="flashInCima.type" />
      </div>

      <!-- Le card in alto: lo stato salvato delle stampe. -->
      <div class="grid gap-3 sm:grid-cols-3" data-testid="card-stampe">
        <div :class="[RIQUADRO, 'min-w-0 px-4 py-3.5']" data-card="studio">
          <p class="flex items-center gap-1.5 text-xs font-medium text-muted-foreground"><Building2 class="size-3.5 shrink-0" aria-hidden="true" /> Lo studio</p>
          <p class="mt-1 truncate text-lg font-semibold text-foreground" :class="{ 'text-muted-foreground': cardDelloStudio.valore === 'Senza nome' }">{{ cardDelloStudio.valore }}</p>
          <p class="text-[13px] leading-snug text-muted-foreground">{{ cardDelloStudio.nota }}</p>
        </div>
        <div :class="[RIQUADRO, 'min-w-0 px-4 py-3.5']" data-card="carta">
          <p class="flex items-center gap-1.5 text-xs font-medium text-muted-foreground"><LayoutTemplate class="size-3.5 shrink-0" aria-hidden="true" /> Carta predefinita</p>
          <p class="mt-1 truncate text-lg font-semibold text-foreground">{{ cardDellaCarta.valore }}</p>
          <p class="text-[13px] leading-snug text-muted-foreground">{{ cardDellaCarta.nota }}</p>
        </div>
        <div :class="[RIQUADRO, 'min-w-0 px-4 py-3.5']" data-card="firma">
          <p class="flex items-center gap-1.5 text-xs font-medium text-muted-foreground"><PenTool class="size-3.5 shrink-0" aria-hidden="true" /> La firma</p>
          <p class="mt-1 truncate text-lg font-semibold" :class="cardDellaFirma.valore === 'Caricata' ? 'text-foreground' : 'text-muted-foreground'">{{ cardDellaFirma.valore }}</p>
          <p class="text-[13px] leading-snug text-muted-foreground">{{ cardDellaFirma.nota }}</p>
        </div>
      </div>

      <form class="space-y-5" @submit.prevent="submit">
        <!-- LO STUDIO: i dati in testa alle stampe, il logo, i recapiti nella pagina iniziale -->
        <section :class="RIQUADRO" data-testid="studio-delle-stampe">
          <div :class="TESTA_RIQUADRO">
            <h2 class="flex items-center gap-1.5 text-sm font-semibold text-foreground">
              Lo studio, in testa alle stampe
              <SuggerimentoDellaI titolo="Lo studio, in testa alle stampe" testo="Nelle lettere, nelle ricevute e negli avvisi lo studio sta in alto a sinistra e sotto il condominio, perché a destra c'è il destinatario. Con la carta intestata, lo studio è quello stampato sulla carta.">
                <p>
                  Nelle lettere, nelle ricevute e negli avvisi lo studio sta in alto a sinistra e sotto il condominio, perché a destra c'è il destinatario (nelle ricevute, quando vanno per posta); con la
                  carta intestata, lo studio è quello stampato sulla carta. Senza il nome dello studio la testata delle stampe a campi è quella del solo condominio.
                </p>
              </SuggerimentoDellaI>
            </h2>
            <p class="text-xs text-muted-foreground">In testa a tutte le stampe, tranne il modello F24, con una carta a campi: a sinistra il logo e lo studio con i suoi dati, a destra il condominio.</p>
          </div>

          <div class="grid gap-x-4 gap-y-3 border-t border-border px-4 py-4 sm:grid-cols-2 md:px-5">
            <label v-for="c in campiStudio" :key="c.campo" class="space-y-1">
              <span class="block text-xs font-medium text-muted-foreground">{{ c.etichetta }}</span>
              <Input v-model="(form as any)[c.campo]" :type="c.tipo" class="h-9 rounded-lg border-border bg-card shadow-none" :data-testid="c.campo" />
              <span v-if="'nota' in c" class="block text-xs text-muted-foreground" :data-testid="`nota-${c.campo}`">{{ c.nota }}</span>
              <span v-if="(form.errors as any)[c.campo]" class="block text-xs text-red-600 dark:text-red-400">{{ (form.errors as any)[c.campo] }}</span>
            </label>
          </div>

          <div class="flex flex-col gap-3 border-t border-border sm:flex-row sm:items-center sm:justify-between sm:gap-6" :class="RIGA">
            <div class="min-w-0 flex-1">
              <span :class="[TITOLO_RIGA, 'mb-1']">Logo dello studio</span>
              <p :class="SPIEGAZIONE_RIGA">
                PNG o JPG, fino a {{ limiteFirma }}. Si stampa accanto al nome dello studio, alto al massimo 14 mm e largo al massimo 40 mm; uno sfondo trasparente resta trasparente.
              </p>
              <p v-if="form.errors.logo_stampe" class="mt-1 text-xs text-red-600 dark:text-red-400">{{ form.errors.logo_stampe }}</p>
            </div>
            <!-- Il logo: vuoto, un riquadro tratteggiato che si tocca per caricare; caricato, l'anteprima sul bianco della carta con «Cambia» e «Togli» sotto. -->
            <div :class="CASELLA_IMMAGINE" data-testid="casella-logo">
              <input type="file" id="logo-stampe-upload" accept="image/jpeg,image/png" class="hidden" @change="caricaLogo" />
              <div v-if="anteprimaLogo" :class="IMMAGINE_CARICATA">
                <div :class="FOGLIO">
                  <img v-if="!logoNonSiApre" :src="anteprimaLogo" class="max-h-full max-w-full object-contain" data-testid="anteprima-logo" @error="logoNonSiApre = true" />
                  <span v-else :class="NON_SI_APRE"><ImageOff class="size-4" aria-hidden="true" /><span class="font-semibold text-neutral-700">L'anteprima non si apre</span><span>Carica di nuovo il file</span></span>
                </div>
                <div :class="PIEDE_IMMAGINE">
                  <span class="min-w-0 truncate text-[11px]" :class="form.logo_stampe ? 'font-semibold text-foreground' : 'text-muted-foreground'" :title="form.logo_stampe?.name">{{ form.logo_stampe ? 'Da salvare' : 'Salvato' }}</span>
                  <span class="flex shrink-0 items-center gap-0.5">
                    <label for="logo-stampe-upload" :class="AZIONE_IMMAGINE"><Upload class="size-3 shrink-0" aria-hidden="true" /> Cambia</label>
                    <button type="button" :class="[AZIONE_IMMAGINE, AZIONE_TOGLI]" data-testid="rimuovi-logo" @click="rimuoviLogo"><Trash2 class="size-3 shrink-0" aria-hidden="true" /> Togli</button>
                  </span>
                </div>
              </div>
              <label v-else for="logo-stampe-upload" :class="DA_CARICARE">
                <span :class="ICONA_DA_CARICARE"><ImageUp class="size-4" aria-hidden="true" /></span>
                <span class="text-xs font-semibold text-foreground">Carica il logo</span>
                <span class="text-[11px] text-muted-foreground">{{ form.delete_logo_stampe && logoSalvato ? 'Si toglie con «Salva impostazioni»' : `PNG o JPG, fino a ${limiteFirma}` }}</span>
              </label>
            </div>
          </div>

          <div class="border-t border-border" :class="RIGA_INTERRUTTORE" data-testid="recapiti-pubblici">
            <div class="min-w-0 flex-1">
              <label for="interruttore-recapiti-pubblici" :class="[TITOLO_RIGA, 'mb-1']">Mostra i recapiti nella pagina iniziale</label>
              <p :class="SPIEGAZIONE_RIGA">
                Indirizzo, telefono ed email dello studio nella pagina che vede chi apre l’indirizzo del programma, anche senza essere entrato.
                Il nome, il comune, il logo e la partita IVA si vedono sempre. L’email non sta nel codice della pagina, così i programmi che
                raccolgono indirizzi non la leggono.
              </p>
            </div>
            <Switch id="interruttore-recapiti-pubblici" v-model="form.studio_recapiti_pubblici" size="sm" class="mt-0.5 shrink-0" />
          </div>
        </section>

        <!-- IL PIEDE E LA FIRMA: la nota legale in fondo alle pagine, la firma dell'amministratore -->
        <section :class="RIQUADRO" data-testid="piede-e-firma">
          <div :class="TESTA_RIQUADRO">
            <h2 class="text-sm font-semibold text-foreground">Il piede e la firma</h2>
            <p class="text-xs text-muted-foreground">In fondo alle pagine e sotto i documenti. Cambiano con «Salva impostazioni».</p>
          </div>

          <div class="border-t border-border" :class="RIGA">
            <div class="mb-1.5 flex items-center gap-1.5">
              <label for="nota-legale-stampe" :class="TITOLO_RIGA">{{ trans('impostazioni.label.print_legal_note') }}</label>
              <SuggerimentoDellaI :titolo="trans('impostazioni.label.print_legal_note')" :testo="trans('impostazioni.label.print_legal_note_tooltip').replace(/<[^>]+>/g, '')">
                <p v-html="trans('impostazioni.label.print_legal_note_tooltip')"></p>
              </SuggerimentoDellaI>
            </div>
            <Textarea id="nota-legale-stampe" v-model="form.nota_legale_stampe" rows="3" class="rounded-lg border-border bg-card shadow-none" :placeholder="trans('impostazioni.placeholder.print_legal_note')" />
            <p :class="[SPIEGAZIONE_RIGA, 'mt-1.5']">{{ trans('impostazioni.label.print_legal_note_help') }}</p>
            <p v-if="form.errors.nota_legale_stampe" class="mt-1 text-xs text-red-600 dark:text-red-400">{{ form.errors.nota_legale_stampe }}</p>
          </div>

          <div class="flex flex-col gap-3 border-t border-border sm:flex-row sm:items-center sm:justify-between sm:gap-6" :class="RIGA">
            <div class="min-w-0 flex-1">
              <div class="mb-1 flex items-center gap-1.5">
                <span :class="TITOLO_RIGA">{{ trans('impostazioni.label.print_admin_signature') }}</span>
                <SuggerimentoDellaI :titolo="trans('impostazioni.label.print_admin_signature')" :testo="trans('impostazioni.label.print_admin_signature_tooltip').replace(/<[^>]+>/g, '')">
                  <p v-html="trans('impostazioni.label.print_admin_signature_tooltip')"></p>
                </SuggerimentoDellaI>
              </div>
              <p :class="SPIEGAZIONE_RIGA">{{ trans('impostazioni.label.print_admin_signature_help', { limite: String(limiteFirma ?? '') }) }}</p>
              <p v-if="firmaDaRicaricare" class="mt-1 text-xs font-medium text-amber-700 dark:text-amber-400" data-testid="firma-da-ricaricare">{{ firmaDaRicaricare }}</p>
              <p v-if="form.errors.firma_stampe" class="mt-1 text-xs text-red-600 dark:text-red-400">{{ form.errors.firma_stampe }}</p>
            </div>
            <!-- La firma, come il logo. -->
            <div :class="CASELLA_IMMAGINE" data-testid="casella-firma">
              <!-- ⚠️ `image/*` comprende GIF, BMP, WEBP **e SVG**: il selettore lasciava scegliere proprio l'SVG che la regola respinge. -->
              <input type="file" id="firma-stampe-upload" accept="image/jpeg,image/png" class="hidden" @change="handleSignatureUpload" />
              <div v-if="signaturePreviewUrl" :class="IMMAGINE_CARICATA">
                <div :class="FOGLIO">
                  <img v-if="!firmaNonSiApre" :src="signaturePreviewUrl" class="max-h-full max-w-full object-contain" data-testid="anteprima-firma" @error="firmaNonSiApre = true" />
                  <span v-else :class="NON_SI_APRE"><ImageOff class="size-4" aria-hidden="true" /><span class="font-semibold text-neutral-700">L'anteprima non si apre</span><span>Carica di nuovo il file</span></span>
                </div>
                <div :class="PIEDE_IMMAGINE">
                  <span class="min-w-0 truncate text-[11px]" :class="form.firma_stampe ? 'font-semibold text-foreground' : 'text-muted-foreground'" :title="form.firma_stampe?.name">{{ form.firma_stampe ? 'Da salvare' : 'Salvata' }}</span>
                  <span class="flex shrink-0 items-center gap-0.5">
                    <label for="firma-stampe-upload" :class="AZIONE_IMMAGINE"><Upload class="size-3 shrink-0" aria-hidden="true" /> Cambia</label>
                    <button type="button" :class="[AZIONE_IMMAGINE, AZIONE_TOGLI]" data-testid="rimuovi-firma" @click="removeSignature"><Trash2 class="size-3 shrink-0" aria-hidden="true" /> Togli</button>
                  </span>
                </div>
              </div>
              <label v-else for="firma-stampe-upload" :class="DA_CARICARE">
                <span :class="ICONA_DA_CARICARE"><Signature class="size-4" aria-hidden="true" /></span>
                <span class="text-xs font-semibold text-foreground">Carica la firma</span>
                <span class="text-[11px] text-muted-foreground">{{ form.delete_firma_stampe && firmaSalvata ? 'Si toglie con «Salva impostazioni»' : `PNG o JPG, fino a ${limiteFirma}` }}</span>
              </label>
              <!-- Al posto del file, la firma fatta con il dito (decisione 1039): c'è sempre, anche con una firma già caricata. -->
              <button type="button" :class="[PULSANTE_CHIARO, 'mt-2 w-full']" data-testid="disegna-firma" @click="disegnaFirma = true">
                <PenLine class="size-3.5 shrink-0" aria-hidden="true" /> Disegna la firma
              </button>
            </div>
          </div>
        </section>

        <!-- In basso: «Salva impostazioni» poi «Annulla», in una barra che resta visibile finché si è nel modulo: si ferma prima delle carte, che si salvano da sole. -->
        <div class="sticky bottom-0 z-20 flex flex-wrap items-center justify-end gap-2 border-t border-border bg-slate-50 py-3 dark:bg-zinc-950" data-testid="barra-salva">
          <p v-if="esitoNellaBarra" :role="esitoNellaBarra.riuscito ? 'status' : 'alert'" data-esito-salvataggio
            class="mr-1 inline-flex w-full items-center gap-1.5 text-xs font-medium sm:w-auto" :class="esitoNellaBarra.riuscito ? 'text-emerald-700 dark:text-emerald-400' : 'text-red-600 dark:text-red-500'">
            <Check v-if="esitoNellaBarra.riuscito" class="size-3.5 shrink-0" aria-hidden="true" />
            <span>{{ esitoNellaBarra.testo }}</span>
          </p>
          <AvvisoNonSalvato :visibile="form.hasErrors" class="mr-1 w-full sm:w-auto" />
          <button type="submit" :disabled="form.processing" data-azione="salva-basso" :class="[PULSANTE_NERO, 'flex-[1.6] px-3 sm:flex-none']">
            <LoaderCircle v-if="form.processing" class="size-3.5 shrink-0 animate-spin" aria-hidden="true" />
            <Check v-else class="size-3.5 shrink-0" aria-hidden="true" />
            <span>{{ trans('impostazioni.actions.save_settings') }}</span>
          </button>
          <Link href="/impostazioni" data-azione="annulla-basso" :class="[PULSANTE_CHIARO, 'flex-1 px-3 sm:flex-none']">
            <X class="size-3.5 shrink-0" aria-hidden="true" />
            <span>Annulla</span>
          </Link>
        </div>
      </form>

      <!-- Le carte si salvano da sole, ognuna con il suo pulsante: fuori dal modulo delle impostazioni. -->
      <CarteDelloStudio :carte="carte" :carta-per-gruppo="cartaPerGruppo" :gruppi="gruppiCarta" :limite-carta="limiteCarta" @richiesta="messaggioDelleCarte = true" />

      <!-- I modelli delle lettere hanno la loro pagina: un riquadro per arrivarci. -->
      <section :class="[RIQUADRO, 'flex flex-col gap-3 px-4 py-3.5 sm:flex-row sm:items-center sm:justify-between md:px-5']" data-testid="riquadro-modelli-lettere">
        <div class="min-w-0 flex-1">
          <h2 class="mb-0.5 text-sm font-semibold text-foreground">Modelli delle lettere</h2>
          <p :class="SPIEGAZIONE_RIGA">
            I modelli delle lettere (promemoria, solleciti, diffide e messe in mora), per tutti i condomini o per uno: nella finestra della lettera li scegli, e il testo resta modificabile per ogni invio.
          </p>
        </div>
        <Link :href="route('impostazioni.stampe.modelli-lettere')" :class="PULSANTE_CHIARO">
          Apri i modelli delle lettere <ChevronRight class="size-3.5 shrink-0" aria-hidden="true" />
        </Link>
      </section>
    </div>

    <PrintSetupGuide v-model:open="showGuide" />
    <FirmaDaDisegnare v-model:open="disegnaFirma" @firma="usaLaFirmaDisegnata" />
  </AppLayout>
</template>
