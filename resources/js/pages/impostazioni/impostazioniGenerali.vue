<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Le impostazioni generali nella grafica nuova (decisione 1031): sfondo grigio, in alto «‹ Impostazioni» a sinistra, «Storia» e «Guida» nera
 * a destra; le tre card dello stato salvato; cinque riquadri con le righe una sotto l'altra (Questa installazione, Il programma, Chi si
 * registra, Segnalazioni comunicazioni e allegati, Sicurezza ed errori), come le parti della guida; in basso la barra che resta visibile, con
 * «Salva impostazioni» e «Annulla», che torna all'elenco senza salvare.
 *
 * Regole, dati e comportamento sono quelli di prima (decisione 828): cambia solo l'aspetto.
 */
import { computed, watch, onMounted, onBeforeUnmount, ref, nextTick } from 'vue'
import { Head, useForm, usePage, Link } from '@inertiajs/vue3'
import { router } from '@inertiajs/core'
import AppLayout from '@/layouts/AppLayout.vue'
import { Switch } from '@/components/ui/switch'
import MenuFiltroSelect from '@/components/MenuFiltroSelect.vue'
import { Input } from '@/components/ui/input'
import { NumberField, NumberFieldContent, NumberFieldDecrement, NumberFieldIncrement, NumberFieldInput } from '@/components/ui/number-field'
import { BookOpen, Check, ChevronDown, ChevronLeft, Clock, LoaderCircle, RefreshCw, Search, Users, X } from 'lucide-vue-next'
import SuggerimentoDellaI from '@/components/assemblee/convocazione/SuggerimentoDellaI.vue'
import BadgeElenco from '@/components/BadgeElenco.vue'
import ImpostazioniGeneraliGuide from '@/components/guides/ImpostazioniGeneraliGuide.vue'
import RigaImmagineOnline from '@/components/impostazioni/RigaImmagineOnline.vue'
import StoriaDellaScheda from '@/components/registroModifiche/StoriaDellaScheda.vue'
import Alert from '@/components/Alert.vue'
import AvvisoNonSalvato from '@/components/AvvisoNonSalvato.vue'
import InputError from '@/components/InputError.vue'
import { trans, wTrans, isLoaded, loadLanguageAsync } from 'laravel-vue-i18n'
import type { ControlloPerAndareOnline, GeneralSettings, ModoDelPianificatoreInterno } from '@/types/GeneralSettings'

/* -------------------------------------------------
 * Types
 * ------------------------------------------------- */
type SupportedLanguage = 'it' | 'en' | 'pt' | 'es'

/* -------------------------------------------------
 * Page / State
 * ------------------------------------------------- */
const page = usePage<GeneralSettings>()
const flashMessage = computed(() => page.props.flash?.message)
const translationsLoaded = ref(false)

/* -------------------------------------------------
 * La guida a cassetto
 * ------------------------------------------------- */
const mostraGuida = ref(false)

/* -------------------------------------------------
 * Le classi della grafica nuova
 * ------------------------------------------------- */
/** I pulsanti chiari di 30 px: «‹ Impostazioni», «Annulla», le azioni nelle righe. */
const PULSANTE_CHIARO = 'inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg border border-neutral-300 bg-card px-2.5 text-xs font-semibold whitespace-nowrap text-foreground shadow-2xs transition-colors hover:bg-muted/70 disabled:cursor-not-allowed disabled:opacity-50 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700'
/** Il pulsante nero: «Guida» in alto, «Salva impostazioni» in basso. */
const PULSANTE_NERO = 'inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-2.5 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200'
/** Il riquadro di una parte della pagina, e la sua intestazione. */
const RIQUADRO = 'rounded-xl border border-border bg-card shadow-2xs'
const TESTA_RIQUADRO = 'flex flex-wrap items-baseline justify-between gap-x-4 gap-y-0.5 px-4 py-3 md:px-5'
/** Una riga con l'interruttore piccolo a destra, in alto, anche al telefono (come in fornitori, documenti e ruoli). */
const RIGA_INTERRUTTORE = 'flex items-start justify-between gap-4 px-4 py-3.5 md:px-5'
/** Una riga con un menu o un campo: a destra sullo schermo grande, sotto al telefono. */
const RIGA_CAMPO = 'flex flex-col justify-between gap-3 px-4 py-3.5 sm:flex-row sm:items-center sm:gap-4 md:px-5'
const TITOLO_RIGA = 'mb-1 block text-sm font-semibold text-foreground'
const SPIEGAZIONE_RIGA = 'text-[13px] leading-snug text-muted-foreground'
/** La riga «Adesso: …» sotto un interruttore. */
const ADESSO = 'mt-2 rounded-md border border-border bg-muted/50 px-2.5 py-1.5 text-xs leading-snug text-foreground'

/* -------------------------------------------------
 * i18n labels
 * ------------------------------------------------- */
const languageLabels = computed<
  Record<SupportedLanguage, ReturnType<typeof wTrans>>
>(() => ({
  it: wTrans('impostazioni.placeholder.language.it'),
  en: wTrans('impostazioni.placeholder.language.en'),
  pt: wTrans('impostazioni.placeholder.language.pt'),
  es: wTrans('impostazioni.placeholder.language.es'),
}))

/* -------------------------------------------------
 * Props da Inertia
 * ------------------------------------------------- */
const {
  can_register,
  language,
  app_name,
  open_condominio_on_login,
  default_condominio_id,
  condomini,
  default_user_role,
  roles,
  default_per_page,
  per_page_disponibili,
  ruolo_registrazione_modificabile,
} = page.props

/**
 * Il ruolo predefinito dei nuovi utenti lo cambia solo un amministratore (Coda 258, decisione 134.1): a chi
 * non lo è la tendina si mostra senza farsi cambiare, con la nota che dice perché, e il modulo lo rimanda
 * com'era.
 */
const ruoloRegistrazioneBloccato = ruolo_registrazione_modificabile !== true

/* -------------------------------------------------
 * Form
 * ------------------------------------------------- */
const form = useForm({
  user_frontend_registration: Boolean(can_register),
  language: (language || 'it') as SupportedLanguage,
  app_name: app_name || 'KondoManager',
  open_condominio_on_login: Boolean(Number(open_condominio_on_login)),
  default_condominio_id: default_condominio_id ? String(default_condominio_id) : '',
  default_user_role: default_user_role || 'utenti', 
  commenti_segnalazioni_moderati_di_serie: page.props.commenti_segnalazioni_moderati_di_serie !== undefined
    ? Boolean(page.props.commenti_segnalazioni_moderati_di_serie)
    : false,
  commenti_comunicazioni_moderati_di_serie: page.props.commenti_comunicazioni_moderati_di_serie !== undefined
    ? Boolean(page.props.commenti_comunicazioni_moderati_di_serie)
    : true,
  allegati_moderati_di_serie: page.props.allegati_moderati_di_serie !== undefined
    ? Boolean(page.props.allegati_moderati_di_serie)
    : true,
  allegati_massimo_per_elemento: (page.props as Record<string, unknown>).allegati_massimo_per_elemento !== undefined
    ? Number((page.props as Record<string, unknown>).allegati_massimo_per_elemento)
    : 5,
  segnalazioni_assegnazione_visibile_nel_portale: (page.props as Record<string, unknown>).segnalazioni_assegnazione_visibile_nel_portale !== undefined
    ? Boolean(Number((page.props as Record<string, unknown>).segnalazioni_assegnazione_visibile_nel_portale))
    : false,
  segnalazioni_assegnazione_porta_in_lavorazione: (page.props as Record<string, unknown>).segnalazioni_assegnazione_porta_in_lavorazione !== undefined
    ? Boolean(Number((page.props as Record<string, unknown>).segnalazioni_assegnazione_porta_in_lavorazione))
    : false,
  comunicazioni_registra_aperture: Boolean(
    typeof (page.props as Record<string, unknown>).comunicazioni_registra_aperture === 'string'
      ? (page.props as Record<string, unknown>).comunicazioni_registra_aperture === '1' || (page.props as Record<string, unknown>).comunicazioni_registra_aperture === 'true'
      : (page.props as Record<string, unknown>).comunicazioni_registra_aperture
  ),
  // Coda 788: acceso di serie; senza il valore resta acceso.
  errori_avviso_dalla_pagina: (page.props as Record<string, unknown>).errori_avviso_dalla_pagina === undefined
    ? true
    : Boolean(
      typeof (page.props as Record<string, unknown>).errori_avviso_dalla_pagina === 'string'
        ? (page.props as Record<string, unknown>).errori_avviso_dalla_pagina === '1' || (page.props as Record<string, unknown>).errori_avviso_dalla_pagina === 'true'
        : (page.props as Record<string, unknown>).errori_avviso_dalla_pagina
    ),
  // Spenta di serie: senza il valore resta spenta.
  due_fattori_obbligatoria_pannello: Boolean(
    typeof (page.props as Record<string, unknown>).due_fattori_obbligatoria_pannello === 'string'
      ? (page.props as Record<string, unknown>).due_fattori_obbligatoria_pannello === '1' || (page.props as Record<string, unknown>).due_fattori_obbligatoria_pannello === 'true'
      : (page.props as Record<string, unknown>).due_fattori_obbligatoria_pannello
  ),
  default_per_page: Number(default_per_page) || 10,
  // Acceso di serie; senza il valore resta acceso.
  portale_condomini: page.props.portale_condomini === undefined ? true : Boolean(page.props.portale_condomini),
  // Spento di serie; senza il valore resta spento.
  pianificatore_interno: Boolean(page.props.pianificatore_interno),
})

const confermaCancellazioneAperture = ref(false)
const countAperture = computed(() => Number((page.props as Record<string, unknown>).aperture_registrate ?? 0))

function chiediConfermaCancellazione() {
  confermaCancellazioneAperture.value = true
}

function annullaCancellazione() {
  confermaCancellazioneAperture.value = false
}

function eseguiCancellazioneAperture() {
  router.delete(route('impostazioni.generali.aperture.destroy'), {
    preserveScroll: true,
    onSuccess: () => {
      confermaCancellazioneAperture.value = false
    },
  })
}

/* -------------------------------------------------
 * Questa installazione: portale dei condòmini e pianificatore interno
 * ------------------------------------------------- */
const modoPianificatore = computed<ModoDelPianificatoreInterno>(() => page.props.pianificatore_interno_modo ?? 'interruttore')
const controlliPerAndareOnline = computed<ControlloPerAndareOnline[]>(() => page.props.per_andare_online ?? [])

/** «Per andare online» è un cassetto che si apre verso il basso, nel riquadro; chiuso, dice quanti controlli sono da sistemare. */
const onlineAperto = ref(false)
const quantiDaSistemare = computed(() => controlliPerAndareOnline.value.filter((c) => !c.a_posto).length)
const riassuntoOnline = computed(() => quantiDaSistemare.value === 0 ? 'Tutto a posto' : `${quantiDaSistemare.value} da sistemare`)

const INSTALLAZIONE = {
  /** La registrazione la chiude anche il portale spento (`CheckUserRegistration`): l'interruttore lo dice. */
  registrazione: {
    spenta_dal_portale: 'Adesso: registrazione chiusa, perché il portale dei condòmini è spento. Quando il portale è acceso, torna a valere la tua scelta.',
  },
  portale: {
    titolo: 'Portale dei condòmini',
    esempio: 'Per esempio: lavori da solo sul portatile, all\'indirizzo «kondomanager.test». Spento, la comunicazione «Assemblea del 12/12» resta nell\'archivio come bozza e nessun condòmino riceve un\'email con un link che da fuori non si apre.',
    spiegazione: 'Acceso: i condòmini entrano nel portale, ricevono gli inviti e le comunicazioni. Spento, per chi usa il programma da solo: si fermano gli inviti, la registrazione, le pubblicazioni e i loro avvisi per email. Chi ha già un account entra lo stesso.',
    acceso: 'Adesso: acceso. I condòmini entrano nel portale, si invitano e ricevono le comunicazioni pubblicate.',
    spento: 'Adesso: spento. Una comunicazione si salva come bozza e non parte nessuna email. Chi ha già un account entra ancora nel portale.',
  },
  pianificatore: {
    titolo: 'Pianificatore interno',
    esempio: 'Per esempio: registri una fattura con scadenza il 10/12. Acceso, la scadenza arriva in «Da fare» alla pagina dopo; spento e senza un cron, non arriva.',
    spiegazione: 'Acceso: scadenze, promemoria e controllo degli aggiornamenti partono mentre usi il programma; quelli saltati a computer spento partono alla prima pagina del pannello che apri. Con «Automazione cloud» accesa non serve. Spento: li fa partire il cron del server.',
    acceso: 'Adesso: acceso. I lavori partono mentre usi il programma, senza un cron.',
    spento: 'Adesso: spento. Scadenze, promemoria e controllo degli aggiornamenti partono solo con il cron del server.',
    contenitore: 'Qui il pianificatore lo fa girare il contenitore: non serve accenderlo.',
  },
}

/** «1 minuto fa», «12 minuti fa», «meno di un minuto fa». */
function quantoFa(iso: string): string {
  const minuti = Math.floor((Date.now() - new Date(iso).getTime()) / 60000)
  if (minuti < 1) return 'meno di un minuto fa'

  return minuti === 1 ? '1 minuto fa' : `${minuti} minuti fa`
}

/** Le card in alto dicono lo stato salvato, non quello del modulo ancora da salvare. */
const cardDelPortale = computed(() => page.props.portale_condomini === false
  ? { valore: 'Spento', nota: 'inviti e registrazione non si vedono' }
  : { valore: 'Acceso', nota: 'inviti, registrazione e comunicazioni partono' })

const cardDelPianificatore = computed(() => {
  const giro = page.props.ultimo_giro_del_pianificatore
  if (modoPianificatore.value === 'contenitore') return { valore: 'Non serve', nota: 'lo fa girare il contenitore' }
  if (modoPianificatore.value === 'installazione') return { valore: 'Non serve', nota: 'lo fa girare chi gestisce l\'installazione' }
  if (page.props.pianificatore_interno) return { valore: 'Acceso', nota: giro ? `ultimo giro ${quantoFa(giro)}` : 'gira alla prossima pagina che apri' }

  return { valore: 'Spento', nota: giro ? `il cron gira: ultimo giro ${quantoFa(giro)}` : 'nessun cron fa partire i lavori' }
})

const cardDeiLavori = computed(() => {
  const stato = page.props.lavori_in_attesa ?? { quanti: 0, arretrato: false }
  if (stato.quanti === 0) return { quanti: 0, nota: 'niente è rimasto indietro' }
  if (stato.gira === false) return { quanti: stato.quanti, nota: 'aspettano il pianificatore, che non gira' }

  return { quanti: stato.quanti, nota: stato.arretrato ? 'aspettano da tempo: non partono' : 'partono fra poco' }
})

/** Arrivando con «#portale-condomini» o «#pianificatore-interno» (dalla riga di un'altra pagina) la riga dell'interruttore si fa vedere per qualche secondo. */
const evidenziata = ref<string | null>(null)
const SECONDI_DI_EVIDENZA = 4
let fineEvidenza: number | undefined
onBeforeUnmount(() => window.clearTimeout(fineEvidenza))

/* -------------------------------------------------
 * Le scelte dei menu
 * ------------------------------------------------- */
// I menu sono quelli dell'elenco delle segnalazioni (`MenuFiltroSelect`, decisioni 1049 (5) e 1050 (5)), alti come i campi accanto. Ciò che ognuno
// manda col salvataggio: la sigla della lingua, l'id del condominio come testo, le righe come numero, il nome del ruolo com'è scritto.
const opzioniLingua = computed(() => (['it', 'en', 'pt', 'es'] as SupportedLanguage[]).map((valore) => ({ value: valore, label: languageLabels.value[valore].value })))
const opzioniCondominio = computed(() => (condomini ?? []).map((c) => ({ value: String(c.id), label: c.nome })))
const opzioniRighe = computed(() => (per_page_disponibili ?? []).map((n) => ({ value: String(n), label: String(n) })))
/** Il ruolo con l'iniziale maiuscola, nel menu e nella scritta del menu; col salvataggio parte il nome com'è scritto. */
const opzioniRuolo = computed(() => (roles ?? []).map((r) => ({ value: r.name, label: r.name.charAt(0).toUpperCase() + r.name.slice(1) })))

/* -------------------------------------------------
 * Il logo online (decisione 1341): le due righe del riquadro
 * ------------------------------------------------- */
const LOGO_ONLINE = {
  logo: {
    titolo: 'Logo delle pagine di accesso',
    spiegazione: 'Sopra la card dell’accesso, della registrazione e della password dimenticata, alto fino a 48 pixel e senza deformarlo. Di qualsiasi forma; nel tema scuro sta su un fondo bianco.',
  },
  icona: {
    titolo: 'Icona del menu',
    spiegazione: 'Quadrata: nel menu del gestionale e del portale e in alto nella pagina iniziale, al posto del «Km». Si vede piccola, 32 pixel: meglio il disegno senza le scritte.',
  },
} as const
const logoOnlineUrl = computed(() => page.props.logo_online_url ?? null)
const iconaOnlineUrl = computed(() => page.props.icona_online_url ?? null)
const limiteLogoOnline = computed(() => page.props.limite_logo_online ?? '2 MB')

/* -------------------------------------------------
 * La ricerca: filtra le righe, non cambia niente
 * ------------------------------------------------- */
const ricerca = ref('')
const normalizza = (valore: string) => valore.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '')
const titoloEFrase = (chiave: string) => `${trans(`impostazioni.dialogs.${chiave}_title`)} ${trans(`impostazioni.dialogs.${chiave}_description`)}`

/** I sei riquadri, nell'ordine della pagina e della guida, con le righe che contengono. */
type Riquadro = 'installazione' | 'programma' | 'logo' | 'registrazione' | 'segnalazioni' | 'sicurezza'
const RIQUADRI: Record<Riquadro, { titolo: string; righe: readonly string[] }> = {
  installazione: { titolo: 'Questa installazione', righe: ['portale_condomini', 'pianificatore_interno', 'per_andare_online'] },
  programma: { titolo: 'Il programma', righe: ['language', 'app_name', 'open_condominio_on_login', 'default_condominio_id', 'default_per_page'] },
  logo: { titolo: 'Il logo online', righe: ['logo_online', 'icona_online'] },
  registrazione: { titolo: 'Chi si registra', righe: ['user_frontend_registration', 'default_user_role'] },
  segnalazioni: {
    titolo: 'Segnalazioni, comunicazioni e allegati',
    righe: ['commenti_segnalazioni_moderati_di_serie', 'commenti_comunicazioni_moderati_di_serie', 'allegati_moderati_di_serie', 'allegati_massimo_per_elemento',
      'segnalazioni_assegnazione_visibile_nel_portale', 'segnalazioni_assegnazione_porta_in_lavorazione', 'comunicazioni_registra_aperture', 'aperture_registrate'],
  },
  sicurezza: { titolo: 'Sicurezza ed errori', righe: ['errori_avviso_dalla_pagina', 'due_fattori_obbligatoria_pannello'] },
}

/** Che cosa si cerca di ogni riga: il titolo e la spiegazione che si leggono. */
const testoDelleRighe = computed<Record<string, string>>(() => ({
  portale_condomini: `${INSTALLAZIONE.portale.titolo} ${INSTALLAZIONE.portale.spiegazione}`,
  pianificatore_interno: `${INSTALLAZIONE.pianificatore.titolo} ${INSTALLAZIONE.pianificatore.spiegazione}`,
  per_andare_online: `Per andare online ${controlliPerAndareOnline.value.map((c) => c.frase).join(' ')}`,
  language: `${trans('impostazioni.dialogs.language_settings_title')} ${trans('impostazioni.dialogs.language_settings_description')}`,
  app_name: `${trans('impostazioni.dialogs.app_name_settings_title')} ${trans('impostazioni.dialogs.app_name_settings_description')}`,
  open_condominio_on_login: `${trans('impostazioni.dialogs.default_building_title')} ${trans('impostazioni.dialogs.default_building_description')}`,
  default_condominio_id: `${trans('impostazioni.dialogs.select_building_title')} ${trans('impostazioni.dialogs.select_building_description')}`,
  default_per_page: `${trans('impostazioni.dialogs.default_per_page_title')} ${trans('impostazioni.dialogs.default_per_page_description')}`,
  user_frontend_registration: `${trans('impostazioni.dialogs.user_registration_title')} ${trans('impostazioni.dialogs.user_registration_description')}`,
  default_user_role: `${trans('impostazioni.dialogs.default_role_title')} ${trans('impostazioni.dialogs.default_role_description')}`,
  commenti_segnalazioni_moderati_di_serie: titoloEFrase('commenti_segnalazioni_moderati_di_serie'),
  commenti_comunicazioni_moderati_di_serie: titoloEFrase('commenti_comunicazioni_moderati_di_serie'),
  allegati_moderati_di_serie: titoloEFrase('allegati_moderati_di_serie'),
  allegati_massimo_per_elemento: titoloEFrase('allegati_massimo_per_elemento'),
  segnalazioni_assegnazione_visibile_nel_portale: titoloEFrase('segnalazioni_assegnazione_visibile_nel_portale'),
  segnalazioni_assegnazione_porta_in_lavorazione: titoloEFrase('segnalazioni_assegnazione_porta_in_lavorazione'),
  comunicazioni_registra_aperture: titoloEFrase('comunicazioni_registra_aperture'),
  // Il conto delle aperture e la cancellazione stanno con la riga della registrazione.
  aperture_registrate: `${titoloEFrase('comunicazioni_registra_aperture')} ${trans('impostazioni.dialogs.comunicazioni_cancella_aperture')}`,
  errori_avviso_dalla_pagina: titoloEFrase('errori_avviso_dalla_pagina'),
  due_fattori_obbligatoria_pannello: titoloEFrase('due_fattori_obbligatoria_pannello'),
  logo_online: `${LOGO_ONLINE.logo.titolo} ${LOGO_ONLINE.logo.spiegazione}`,
  icona_online: `${LOGO_ONLINE.icona.titolo} ${LOGO_ONLINE.icona.spiegazione}`,
}))

const cercato = computed(() => normalizza(ricerca.value.trim()))
const rigaHaLaParola = (riga: string) => normalizza(testoDelleRighe.value[riga] ?? '').includes(cercato.value)

/**
 * La riga si vede se la parola cercata è nel suo titolo o nella sua spiegazione. Il titolo del riquadro conta solo se nessuna delle sue righe ha la
 * parola: «sicurezza» lascia il riquadro intero, «allegati» (che è anche nel titolo di «Segnalazioni, comunicazioni e allegati») solo le due righe
 * degli allegati.
 */
function siVede(riquadro: Riquadro, riga: string): boolean {
  if (cercato.value === '') return true
  if (rigaHaLaParola(riga)) return true

  return normalizza(RIQUADRI[riquadro].titolo).includes(cercato.value)
    && !RIQUADRI[riquadro].righe.some((altra) => presente(altra) && rigaHaLaParola(altra))
}

/** Le righe che oggi ci sono: il pianificatore manca dove lo gestisce l'installazione, il condominio predefinito con l'apertura spenta. */
function presente(riga: string): boolean {
  if (riga === 'pianificatore_interno') return modoPianificatore.value !== 'installazione'
  if (riga === 'default_condominio_id') return form.open_condominio_on_login
  if (riga === 'per_andare_online') return form.portale_condomini && controlliPerAndareOnline.value.length > 0

  return true
}

const riquadroSiVede = (riquadro: Riquadro) => RIQUADRI[riquadro].righe.some((riga) => presente(riga) && siVede(riquadro, riga))

/** Il conto della barra: le impostazioni, non il conto delle aperture né i controlli per andare online. */
const quanteSiVedono = computed(() => (Object.keys(RIQUADRI) as Riquadro[])
  .flatMap((riquadro) => RIQUADRI[riquadro].righe.filter((riga) => riga !== 'aperture_registrate' && riga !== 'per_andare_online' && presente(riga) && siVede(riquadro, riga)))
  .length)
const etichettaConteggio = computed(() => (quanteSiVedono.value === 1 ? '1 impostazione' : `${quanteSiVedono.value} impostazioni`))
const nienteTrovato = computed(() => !(Object.keys(RIQUADRI) as Riquadro[]).some(riquadroSiVede))

/* -------------------------------------------------
 * Lifecycle
 * ------------------------------------------------- */
onMounted(async () => {
  const ancora = typeof window !== 'undefined' ? window.location.hash.replace('#', '') : ''
  if (ancora === 'portale-condomini' || ancora === 'pianificatore-interno') {
    evidenziata.value = ancora
    await nextTick()
    document.getElementById(ancora)?.scrollIntoView?.({ block: 'center' })
    fineEvidenza = window.setTimeout(() => { evidenziata.value = null }, SECONDI_DI_EVIDENZA * 1000)
  }
  if (!isLoaded()) {
    await loadLanguageAsync(form.language)
  }
  await nextTick()
  translationsLoaded.value = true
})

/* -------------------------------------------------
 * Watchers
 * ------------------------------------------------- */
watch(
  () => form.default_condominio_id,
  (newValue) => {
    if (newValue) {
      form.clearErrors('default_condominio_id')
    }
  }
)

/* -------------------------------------------------
 * Submit
 * ------------------------------------------------- */
/*
 * L'esito si legge nella barra in basso, accanto a «Salva impostazioni»: la pagina resta dov'è (`preserveScroll`), e il
 * messaggio in cima, salvando dal fondo, non si vedeva. Resta finché non si cambia di nuovo qualcosa; il messaggio in cima
 * per lo stesso salvataggio non si ripete.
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
  const dellEsito = esitoDelSalvataggio.value?.flash
  return inCima && !(dellEsito && inCima.message === dellEsito.message && inCima.type === dellEsito.type) ? inCima : null
})
const oraDiAdesso = () => new Date().toLocaleTimeString('it-IT', { hour: '2-digit', minute: '2-digit' })

const submit = () => {
  esitoDelSalvataggio.value = null
  form.post(route('impostazioni.generali.store'), {
    preserveScroll: true,
    onSuccess: (pagina) => {
      const flash = (pagina.props as { flash?: { message?: MessaggioDelServer } }).flash?.message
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
</script>

<template>
  <AppLayout :breadcrumbs="[]" sfondo="grigio">
    <Head :title="trans('impostazioni.header.general_settings_title')" />

    <div class="mx-auto w-full max-w-7xl space-y-5 px-4 pt-4 pb-28 sm:px-6 md:pt-6 md:pb-0">
      <h1 class="sr-only">{{ trans('impostazioni.header.general_settings_title') }}</h1>

      <!-- In alto: «‹ Impostazioni» a sinistra; «Storia» e «Guida» nera, per ultima, a destra. -->
      <div class="flex flex-wrap items-center justify-between gap-2">
        <Link href="/impostazioni" data-azione="impostazioni" :class="PULSANTE_CHIARO">
          <ChevronLeft class="size-3.5 shrink-0" aria-hidden="true" />
          <span>{{ trans('impostazioni.label.settings') }}</span>
        </Link>
        <div
          class="sm:min-h-[38px] flex flex-wrap items-center justify-end gap-2 [&_button[data-testid='pulsante-storia']]:h-[30px] [&_button[data-testid='pulsante-storia']]:rounded-lg [&_button[data-testid='pulsante-storia']]:border-neutral-300 [&_button[data-testid='pulsante-storia']]:dark:border-neutral-700 [&_button[data-testid='pulsante-storia']]:dark:bg-neutral-800 [&_button[data-testid='pulsante-storia']]:dark:hover:bg-neutral-700 [&_button[data-testid='pulsante-storia']]:bg-card [&_button[data-testid='pulsante-storia']]:px-2.5 [&_button[data-testid='pulsante-storia']]:text-xs [&_button[data-testid='pulsante-storia']]:font-semibold [&_button[data-testid='pulsante-storia']]:text-foreground [&_button[data-testid='pulsante-storia']]:shadow-2xs [&_button[data-testid='pulsante-storia']]:hover:bg-muted/70"
        >
          <StoriaDellaScheda tipo="impostazioni_generali" />
          <button type="button" data-azione="guida" :class="PULSANTE_NERO" @click="mostraGuida = true">
            <BookOpen class="size-3.5 shrink-0" aria-hidden="true" />
            <span>Guida</span>
          </button>
        </div>
      </div>

      <div v-if="flashInCima">
        <Alert :message="flashInCima.message" :type="flashInCima.type" />
      </div>

      <!-- Le card in alto: lo stato salvato di questa installazione. -->
      <div class="grid gap-3 sm:grid-cols-3" data-testid="card-installazione">
        <div :class="[RIQUADRO, 'px-4 py-3.5']" data-card="portale">
          <p class="flex items-center gap-1.5 text-xs font-medium text-muted-foreground"><Users class="size-3.5 shrink-0" aria-hidden="true" /> Portale dei condòmini</p>
          <p class="mt-1 text-lg font-semibold text-foreground">{{ cardDelPortale.valore }}</p>
          <p class="text-[13px] leading-snug text-muted-foreground">{{ cardDelPortale.nota }}</p>
        </div>
        <div :class="[RIQUADRO, 'px-4 py-3.5']" data-card="pianificatore">
          <p class="flex items-center gap-1.5 text-xs font-medium text-muted-foreground"><RefreshCw class="size-3.5 shrink-0" aria-hidden="true" /> Pianificatore interno</p>
          <p class="mt-1 text-lg font-semibold text-foreground">{{ cardDelPianificatore.valore }}</p>
          <p class="text-[13px] leading-snug text-muted-foreground">{{ cardDelPianificatore.nota }}</p>
        </div>
        <div :class="[RIQUADRO, 'px-4 py-3.5']" data-card="lavori">
          <p class="flex items-center gap-1.5 text-xs font-medium text-muted-foreground"><Clock class="size-3.5 shrink-0" aria-hidden="true" /> Lavori in attesa</p>
          <p class="mt-1 text-lg font-semibold tabular-nums" :class="cardDeiLavori.quanti === 0 ? 'text-muted-foreground' : 'text-foreground'">{{ cardDeiLavori.quanti }}</p>
          <p class="text-[13px] leading-snug text-muted-foreground">{{ cardDeiLavori.nota }}</p>
        </div>
      </div>

      <!-- La barra: la ricerca fra le impostazioni e il conto. -->
      <div data-card-ricerca class="rounded-xl border border-border bg-card px-3.5 py-2.5 shadow-2xs">
        <div class="flex items-center justify-between gap-3">
          <div class="relative min-w-0 flex-1 sm:max-w-[290px]">
            <Search class="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
            <input
              v-model="ricerca"
              type="text"
              autocomplete="off"
              data-campo="filtra-impostazioni"
              placeholder="Cerca un'impostazione…"
              aria-label="Cerca un'impostazione"
              class="h-8 w-full rounded-md border border-border bg-card pr-8 pl-8 text-[13px] text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
              @keydown.enter.prevent
            />
            <button
              v-if="ricerca"
              type="button"
              data-azione="azzera-ricerca"
              title="Azzera ricerca"
              aria-label="Azzera ricerca"
              class="absolute top-1/2 right-1.5 inline-flex size-5 -translate-y-1/2 cursor-pointer items-center justify-center rounded text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
              @click="ricerca = ''"
            >
              <X class="size-3.5" aria-hidden="true" />
            </button>
          </div>
          <span data-conteggio-impostazioni class="text-xs font-medium whitespace-nowrap text-muted-foreground tabular-nums">{{ etichettaConteggio }}</span>
        </div>
      </div>

      <form class="space-y-5" @submit.prevent="submit">
        <!-- QUESTA INSTALLAZIONE: i due interruttori, ognuno con la riga «Adesso: …», e «Per andare online» -->
        <section v-show="riquadroSiVede('installazione')" :class="RIQUADRO" data-testid="sezione-installazione" data-riquadro-impostazioni="installazione">
          <div :class="TESTA_RIQUADRO">
            <h2 class="text-sm font-semibold text-foreground">Questa installazione</h2>
            <p class="text-xs text-muted-foreground">Come lavora KondoManager dove l'hai installato. Cambiano con «Salva impostazioni».</p>
          </div>

          <div v-show="siVede('installazione', 'portale_condomini')" id="portale-condomini" data-impostazione="portale_condomini"
            class="border-t border-border transition-shadow" :class="[RIGA_INTERRUTTORE, { 'ring-2 ring-inset ring-slate-400 dark:ring-slate-500': evidenziata === 'portale-condomini' }]">
            <div class="min-w-0 flex-1">
              <div class="mb-1 flex items-center gap-1.5">
                <label for="interruttore-portale" class="text-sm font-semibold text-foreground">{{ INSTALLAZIONE.portale.titolo }}</label>
                <SuggerimentoDellaI :testo="INSTALLAZIONE.portale.esempio" testid="info-portale" />
              </div>
              <p :class="SPIEGAZIONE_RIGA">{{ INSTALLAZIONE.portale.spiegazione }}</p>
              <p :class="ADESSO" data-testid="adesso-portale">
                {{ form.portale_condomini ? INSTALLAZIONE.portale.acceso : INSTALLAZIONE.portale.spento }}
              </p>
            </div>
            <Switch id="interruttore-portale" v-model="form.portale_condomini" size="sm" class="mt-0.5 shrink-0" data-testid="interruttore-portale" />
          </div>

          <div v-if="modoPianificatore !== 'installazione'" v-show="siVede('installazione', 'pianificatore_interno')" id="pianificatore-interno" data-impostazione="pianificatore_interno"
            class="border-t border-border transition-shadow" :class="[RIGA_INTERRUTTORE, { 'ring-2 ring-inset ring-slate-400 dark:ring-slate-500': evidenziata === 'pianificatore-interno' }]">
            <div class="min-w-0 flex-1">
              <div class="mb-1 flex items-center gap-1.5">
                <label for="interruttore-pianificatore" class="text-sm font-semibold text-foreground">{{ INSTALLAZIONE.pianificatore.titolo }}</label>
                <SuggerimentoDellaI :testo="INSTALLAZIONE.pianificatore.esempio" testid="info-pianificatore" />
              </div>
              <p v-if="modoPianificatore === 'interruttore'" :class="SPIEGAZIONE_RIGA">{{ INSTALLAZIONE.pianificatore.spiegazione }}</p>
              <p :class="ADESSO" data-testid="adesso-pianificatore">
                {{ modoPianificatore === 'contenitore' ? INSTALLAZIONE.pianificatore.contenitore
                  : form.pianificatore_interno ? INSTALLAZIONE.pianificatore.acceso : INSTALLAZIONE.pianificatore.spento }}
              </p>
            </div>
            <Switch id="interruttore-pianificatore" :model-value="modoPianificatore === 'contenitore' ? false : form.pianificatore_interno"
              :disabled="modoPianificatore === 'contenitore'" size="sm" class="mt-0.5 shrink-0" data-testid="interruttore-pianificatore"
              @update:model-value="(v: boolean) => { if (modoPianificatore === 'interruttore') form.pianificatore_interno = v }" />
          </div>

          <!-- PER ANDARE ONLINE: da acceso, i controlli in un cassetto che si apre verso il basso; accenderlo non si blocca, si avvisa. -->
          <div v-if="form.portale_condomini && controlliPerAndareOnline.length" v-show="siVede('installazione', 'per_andare_online')" class="border-t border-border" data-testid="per-andare-online">
            <button
              type="button"
              data-azione="apri-per-andare-online"
              :aria-expanded="onlineAperto ? 'true' : 'false'"
              aria-controls="controlli-per-andare-online"
              class="flex w-full cursor-pointer items-start justify-between gap-4 px-4 py-3.5 text-left transition-colors hover:bg-muted/40 md:px-5"
              :class="onlineAperto ? '' : 'rounded-b-xl'"
              @click="onlineAperto = !onlineAperto"
            >
              <span class="min-w-0 flex-1">
                <span class="mb-1 block text-sm font-semibold text-foreground">Per andare online</span>
                <span class="block text-[13px] leading-snug text-muted-foreground">I controlli prima di aprire il portale ai condòmini. Si può tenere acceso lo stesso: decidi tu.</span>
              </span>
              <span class="flex shrink-0 items-center gap-2">
                <BadgeElenco :tono="quantiDaSistemare === 0 ? 'verde' : 'ambra'" data-riassunto-online>{{ riassuntoOnline }}</BadgeElenco>
                <ChevronDown class="size-4 shrink-0 text-muted-foreground transition-transform duration-150" :class="onlineAperto ? 'rotate-180' : ''" aria-hidden="true" />
              </span>
            </button>
            <ul v-show="onlineAperto" id="controlli-per-andare-online" class="border-t border-border/60 bg-muted/30 py-1.5 rounded-b-xl">
              <li v-for="c in controlliPerAndareOnline" :key="c.chiave" :data-controllo="c.chiave"
                class="flex flex-col gap-2 px-4 py-2 sm:flex-row sm:items-center sm:justify-between md:px-5">
                <div class="flex min-w-0 items-start gap-2.5">
                  <span class="mt-[5px] size-2 shrink-0 rounded-full" :class="c.a_posto ? 'bg-emerald-500' : 'bg-amber-500'" :data-pallino="c.a_posto ? 'a-posto' : 'da-sistemare'" aria-hidden="true" />
                  <div class="min-w-0">
                    <p class="text-[13px] leading-snug text-foreground"><span class="sr-only">{{ c.a_posto ? 'A posto: ' : 'Da sistemare: ' }}</span>{{ c.frase }}</p>
                    <p v-if="c.consigli?.length" class="mt-1 text-[13px] leading-snug text-muted-foreground" data-consigli>{{ c.consigli.join(' ') }}</p>
                  </div>
                </div>
                <Link v-if="c.azione" :href="c.azione.url" :class="PULSANTE_CHIARO" :data-azione="`controllo-${c.chiave}`">{{ c.azione.etichetta }}</Link>
              </li>
            </ul>
          </div>
        </section>

        <!-- IL PROGRAMMA: lingua, nome, apertura del condominio al login, righe per pagina -->
        <section v-show="riquadroSiVede('programma')" :class="RIQUADRO" data-riquadro-impostazioni="programma">
          <div :class="TESTA_RIQUADRO">
            <h2 class="text-sm font-semibold text-foreground">Il programma</h2>
            <p class="text-xs text-muted-foreground">Per tutto lo studio, tranne «Apri condominio al login»</p>
          </div>

          <div v-show="siVede('programma', 'language')" class="border-t border-border" :class="RIGA_CAMPO" data-impostazione="language">
            <div class="min-w-0 flex-1">
              <label :class="TITOLO_RIGA">{{ trans('impostazioni.dialogs.language_settings_title') }}</label>
              <p :class="SPIEGAZIONE_RIGA">{{ trans('impostazioni.dialogs.language_settings_description') }}</p>
            </div>
            <div class="w-full shrink-0 sm:w-[240px]">
              <MenuFiltroSelect v-if="translationsLoaded" :model-value="form.language" :options="opzioniLingua" :searchable="false" :clearable="false"
                altezza-media :aria-label="trans('impostazioni.dialogs.language_settings_title')"
                @update:model-value="(v) => { if (v) form.language = v as SupportedLanguage }" />
              <div v-else class="h-9 w-full animate-pulse rounded-lg bg-muted/50" />
            </div>
          </div>

          <div v-show="siVede('programma', 'app_name')" class="border-t border-border" :class="RIGA_CAMPO" data-impostazione="app_name">
            <div class="min-w-0 flex-1">
              <label :class="TITOLO_RIGA">{{ trans('impostazioni.dialogs.app_name_settings_title') }}</label>
              <p :class="SPIEGAZIONE_RIGA">{{ trans('impostazioni.dialogs.app_name_settings_description') }}</p>
            </div>
            <div class="w-full shrink-0 sm:w-[240px]">
              <Input v-model="form.app_name" type="text" maxlength="255" :aria-label="trans('impostazioni.dialogs.app_name_settings_title')"
                :placeholder="trans('impostazioni.placeholder.app_name')"
                class="w-full rounded-lg border-border text-sm shadow-none" />
              <InputError :message="form.errors.app_name" />
            </div>
          </div>

          <div v-show="siVede('programma', 'open_condominio_on_login')" class="border-t border-border" :class="RIGA_INTERRUTTORE" data-impostazione="open_condominio_on_login">
            <div class="min-w-0 flex-1">
              <label :class="TITOLO_RIGA">{{ trans('impostazioni.dialogs.default_building_title') }}</label>
              <p :class="SPIEGAZIONE_RIGA">{{ trans('impostazioni.dialogs.default_building_description') }}</p>
            </div>
            <Switch :aria-label="trans('impostazioni.dialogs.default_building_title')" v-model="form.open_condominio_on_login" size="sm" class="mt-0.5 shrink-0" />
          </div>

          <div v-if="form.open_condominio_on_login" v-show="siVede('programma', 'default_condominio_id')" class="border-t border-border" :class="RIGA_CAMPO" data-impostazione="default_condominio_id">
            <div class="min-w-0 flex-1">
              <label :class="TITOLO_RIGA">{{ trans('impostazioni.dialogs.select_building_title') }}</label>
              <p :class="SPIEGAZIONE_RIGA">{{ trans('impostazioni.dialogs.select_building_description') }}</p>
            </div>
            <div class="w-full shrink-0 sm:w-[240px]">
              <MenuFiltroSelect :model-value="form.default_condominio_id || null"
                :options="opzioniCondominio" :clearable="false" altezza-media :errore="!!form.errors.default_condominio_id"
                :placeholder="trans('impostazioni.placeholder.select_building')" :testo-vuoto="trans('impostazioni.placeholder.no_building')"
                placeholder-ricerca="Cerca il condominio…" :aria-label="trans('impostazioni.dialogs.select_building_title')"
                @update:model-value="(v) => { if (v) form.default_condominio_id = v }" />
              <p v-if="form.errors.default_condominio_id" class="mt-1 text-sm text-red-600 dark:text-red-400">
                {{ form.errors.default_condominio_id }}
              </p>
            </div>
          </div>

          <div v-show="siVede('programma', 'default_per_page')" class="border-t border-border" :class="RIGA_CAMPO" data-impostazione="default_per_page">
            <div class="min-w-0 flex-1">
              <label :class="TITOLO_RIGA">{{ trans('impostazioni.dialogs.default_per_page_title') }}</label>
              <p :class="SPIEGAZIONE_RIGA">{{ trans('impostazioni.dialogs.default_per_page_description') }}</p>
            </div>
            <div class="w-full shrink-0 sm:w-[240px]">
              <MenuFiltroSelect :model-value="String(form.default_per_page)" :options="opzioniRighe" :searchable="false" :clearable="false"
                altezza-media :errore="!!form.errors.default_per_page" :aria-label="trans('impostazioni.dialogs.default_per_page_title')"
                @update:model-value="(v) => { if (v) form.default_per_page = Number(v) }" />
              <p v-if="form.errors.default_per_page" class="mt-1 text-sm text-red-600 dark:text-red-400">
                {{ form.errors.default_per_page }}
              </p>
            </div>
          </div>
        </section>

        <!-- IL LOGO ONLINE (decisione 1341): il logo delle pagine di accesso e l'icona del menu, separati da quello delle stampe; ognuno si salva da solo. -->
        <section v-show="riquadroSiVede('logo')" :class="RIQUADRO" data-riquadro-impostazioni="logo">
          <div :class="TESTA_RIQUADRO">
            <h2 class="text-sm font-semibold text-foreground">Il logo online</h2>
            <p class="text-xs text-muted-foreground">Separato dal logo delle stampe; si salva appena scegli il file</p>
          </div>
          <RigaImmagineOnline v-show="siVede('logo', 'logo_online')" campo="logo_online" :titolo="LOGO_ONLINE.logo.titolo"
            :spiegazione="LOGO_ONLINE.logo.spiegazione" :url="logoOnlineUrl" :limite="limiteLogoOnline" />
          <RigaImmagineOnline v-show="siVede('logo', 'icona_online')" campo="icona_online" :titolo="LOGO_ONLINE.icona.titolo"
            :spiegazione="LOGO_ONLINE.icona.spiegazione" :url="iconaOnlineUrl" :limite="limiteLogoOnline" />
        </section>

        <!-- CHI SI REGISTRA: la registrazione dal sito e il ruolo dei nuovi utenti -->
        <section v-show="riquadroSiVede('registrazione')" :class="RIQUADRO" data-riquadro-impostazioni="registrazione">
          <div :class="TESTA_RIQUADRO">
            <h2 class="text-sm font-semibold text-foreground">Chi si registra</h2>
          </div>

          <div v-show="siVede('registrazione', 'user_frontend_registration')" class="border-t border-border" :class="RIGA_INTERRUTTORE" data-impostazione="user_frontend_registration">
            <div class="min-w-0 flex-1">
              <label :class="TITOLO_RIGA">{{ trans('impostazioni.dialogs.user_registration_title') }}</label>
              <p :class="SPIEGAZIONE_RIGA">{{ trans('impostazioni.dialogs.user_registration_description') }}</p>
              <p v-if="!form.portale_condomini" :class="ADESSO" data-testid="adesso-registrazione">
                {{ INSTALLAZIONE.registrazione.spenta_dal_portale }}
              </p>
            </div>
            <Switch :aria-label="trans('impostazioni.dialogs.user_registration_title')" v-model="form.user_frontend_registration" :disabled="!form.portale_condomini" size="sm" class="mt-0.5 shrink-0" data-testid="interruttore-registrazione" />
          </div>

          <div v-show="siVede('registrazione', 'default_user_role')" class="border-t border-border" :class="RIGA_CAMPO" data-impostazione="default_user_role">
            <div class="min-w-0 flex-1">
              <label :class="TITOLO_RIGA">{{ trans('impostazioni.dialogs.default_role_title') }}</label>
              <p :class="SPIEGAZIONE_RIGA">{{ trans('impostazioni.dialogs.default_role_description') }}</p>
            </div>
            <div class="w-full shrink-0 sm:w-[240px]">
              <MenuFiltroSelect :model-value="form.default_user_role || null" :options="opzioniRuolo" :searchable="false" :clearable="false"
                :disabled="ruoloRegistrazioneBloccato" altezza-media :errore="!!form.errors.default_user_role"
                :placeholder="trans('impostazioni.placeholder.select_role')" :aria-label="trans('impostazioni.dialogs.default_role_title')"
                @update:model-value="(v) => { if (v) form.default_user_role = v }" />
              <p v-if="form.errors.default_user_role" class="mt-1 text-sm text-red-600 dark:text-red-400">
                {{ form.errors.default_user_role }}
              </p>
              <p v-else-if="ruoloRegistrazioneBloccato" data-test="ruolo-registrazione-bloccato" class="mt-1 text-xs text-muted-foreground">
                {{ trans('impostazioni.ruolo_registrazione.solo_amministratore') }}
              </p>
            </div>
          </div>
        </section>

        <!-- SEGNALAZIONI, COMUNICAZIONI E ALLEGATI: moderazione di serie, allegati, assegnazione, aperture -->
        <section v-show="riquadroSiVede('segnalazioni')" :class="RIQUADRO" data-riquadro-impostazioni="segnalazioni">
          <div :class="TESTA_RIQUADRO">
            <h2 class="text-sm font-semibold text-foreground">Segnalazioni, comunicazioni e allegati</h2>
          </div>

          <div v-show="siVede('segnalazioni', 'commenti_segnalazioni_moderati_di_serie')" class="border-t border-border" :class="RIGA_INTERRUTTORE" data-impostazione="commenti_segnalazioni_moderati_di_serie">
            <div class="min-w-0 flex-1">
              <label :class="TITOLO_RIGA">{{ trans('impostazioni.dialogs.commenti_segnalazioni_moderati_di_serie_title') }}</label>
              <p :class="SPIEGAZIONE_RIGA">{{ trans('impostazioni.dialogs.commenti_segnalazioni_moderati_di_serie_description') }}</p>
            </div>
            <Switch :aria-label="trans('impostazioni.dialogs.commenti_segnalazioni_moderati_di_serie_title')" v-model="form.commenti_segnalazioni_moderati_di_serie" size="sm" class="mt-0.5 shrink-0" />
          </div>

          <div v-show="siVede('segnalazioni', 'commenti_comunicazioni_moderati_di_serie')" class="border-t border-border" :class="RIGA_INTERRUTTORE" data-impostazione="commenti_comunicazioni_moderati_di_serie">
            <div class="min-w-0 flex-1">
              <label :class="TITOLO_RIGA">{{ trans('impostazioni.dialogs.commenti_comunicazioni_moderati_di_serie_title') }}</label>
              <p :class="SPIEGAZIONE_RIGA">{{ trans('impostazioni.dialogs.commenti_comunicazioni_moderati_di_serie_description') }}</p>
            </div>
            <Switch :aria-label="trans('impostazioni.dialogs.commenti_comunicazioni_moderati_di_serie_title')" v-model="form.commenti_comunicazioni_moderati_di_serie" size="sm" class="mt-0.5 shrink-0" />
          </div>

          <div v-show="siVede('segnalazioni', 'allegati_moderati_di_serie')" class="border-t border-border" :class="RIGA_INTERRUTTORE" data-impostazione="allegati_moderati_di_serie">
            <div class="min-w-0 flex-1">
              <label :class="TITOLO_RIGA">{{ trans('impostazioni.dialogs.allegati_moderati_di_serie_title') }}</label>
              <p :class="SPIEGAZIONE_RIGA">{{ trans('impostazioni.dialogs.allegati_moderati_di_serie_description') }}</p>
            </div>
            <Switch :aria-label="trans('impostazioni.dialogs.allegati_moderati_di_serie_title')" v-model="form.allegati_moderati_di_serie" size="sm" class="mt-0.5 shrink-0" />
          </div>

          <div v-show="siVede('segnalazioni', 'allegati_massimo_per_elemento')" class="border-t border-border" :class="RIGA_CAMPO" data-impostazione="allegati_massimo_per_elemento">
            <div class="min-w-0 flex-1">
              <label :class="TITOLO_RIGA">{{ trans('impostazioni.dialogs.allegati_massimo_per_elemento_title') }}</label>
              <p :class="SPIEGAZIONE_RIGA">{{ trans('impostazioni.dialogs.allegati_massimo_per_elemento_description') }}</p>
            </div>
            <div class="w-full shrink-0 sm:w-[240px]">
              <NumberField v-model="form.allegati_massimo_per_elemento" :min="1" :max="50" :step="1" interi @update:model-value="form.clearErrors('allegati_massimo_per_elemento')">
                <NumberFieldContent :class="form.errors.allegati_massimo_per_elemento ? 'border-red-500 dark:border-red-400' : ''">
                  <NumberFieldDecrement />
                  <NumberFieldInput :aria-label="trans('impostazioni.dialogs.allegati_massimo_per_elemento_title')" />
                  <NumberFieldIncrement />
                </NumberFieldContent>
              </NumberField>
              <InputError :message="form.errors.allegati_massimo_per_elemento" />
            </div>
          </div>

          <div v-show="siVede('segnalazioni', 'segnalazioni_assegnazione_visibile_nel_portale')" class="border-t border-border" :class="RIGA_INTERRUTTORE" data-impostazione="segnalazioni_assegnazione_visibile_nel_portale">
            <div class="min-w-0 flex-1">
              <label :class="TITOLO_RIGA">{{ trans('impostazioni.dialogs.segnalazioni_assegnazione_visibile_nel_portale_title') }}</label>
              <p :class="SPIEGAZIONE_RIGA">{{ trans('impostazioni.dialogs.segnalazioni_assegnazione_visibile_nel_portale_description') }}</p>
            </div>
            <Switch :aria-label="trans('impostazioni.dialogs.segnalazioni_assegnazione_visibile_nel_portale_title')" v-model="form.segnalazioni_assegnazione_visibile_nel_portale" size="sm" class="mt-0.5 shrink-0" />
          </div>

          <div v-show="siVede('segnalazioni', 'segnalazioni_assegnazione_porta_in_lavorazione')" class="border-t border-border" :class="RIGA_INTERRUTTORE" data-impostazione="segnalazioni_assegnazione_porta_in_lavorazione">
            <div class="min-w-0 flex-1">
              <label :class="TITOLO_RIGA">{{ trans('impostazioni.dialogs.segnalazioni_assegnazione_porta_in_lavorazione_title') }}</label>
              <p :class="SPIEGAZIONE_RIGA">{{ trans('impostazioni.dialogs.segnalazioni_assegnazione_porta_in_lavorazione_description') }}</p>
            </div>
            <Switch :aria-label="trans('impostazioni.dialogs.segnalazioni_assegnazione_porta_in_lavorazione_title')" v-model="form.segnalazioni_assegnazione_porta_in_lavorazione" size="sm" class="mt-0.5 shrink-0" />
          </div>

          <div v-show="siVede('segnalazioni', 'comunicazioni_registra_aperture')" class="border-t border-border" :class="RIGA_INTERRUTTORE" data-impostazione="comunicazioni_registra_aperture">
            <div class="min-w-0 flex-1">
              <label :class="TITOLO_RIGA">{{ trans('impostazioni.dialogs.comunicazioni_registra_aperture_title') }}</label>
              <p :class="SPIEGAZIONE_RIGA">{{ trans('impostazioni.dialogs.comunicazioni_registra_aperture_description') }}</p>
              <p data-nota="privacy-aperture" class="pt-1.5 text-xs leading-snug text-amber-700 dark:text-amber-400">
                {{ trans('impostazioni.dialogs.comunicazioni_registra_aperture_privacy') }}
              </p>
            </div>
            <Switch :aria-label="trans('impostazioni.dialogs.comunicazioni_registra_aperture_title')" v-model="form.comunicazioni_registra_aperture" size="sm" class="mt-0.5 shrink-0" />
          </div>

          <!-- Le aperture registrate e la loro cancellazione: agisce subito, dopo la conferma, senza salvare il modulo. -->
          <div v-show="siVede('segnalazioni', 'aperture_registrate')" data-riquadro="aperture-registrate" class="border-t border-border" :class="RIGA_CAMPO">
            <div class="min-w-0 flex-1">
              <div class="text-sm font-semibold text-foreground tabular-nums">
                {{ trans('impostazioni.dialogs.comunicazioni_aperture_registrate', { count: countAperture }) }}
              </div>
              <p v-if="confermaCancellazioneAperture" class="pt-1 text-xs text-red-600 dark:text-red-400">
                {{ trans('impostazioni.dialogs.comunicazioni_cancella_aperture_conferma') }}
              </p>
            </div>
            <div class="flex shrink-0 items-center gap-2">
              <button
                v-if="!confermaCancellazioneAperture"
                type="button"
                data-azione="cancella-aperture"
                :disabled="countAperture === 0"
                :class="PULSANTE_CHIARO"
                @click="chiediConfermaCancellazione"
              >
                {{ trans('impostazioni.dialogs.comunicazioni_cancella_aperture') }}
              </button>
              <template v-else>
                <button
                  type="button"
                  data-azione="conferma-cancella-aperture"
                  class="inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-red-600 px-2.5 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-red-700"
                  @click="eseguiCancellazioneAperture"
                >
                  {{ trans('impostazioni.dialogs.comunicazioni_cancella_aperture_si') }}
                </button>
                <button
                  type="button"
                  data-azione="annulla-cancella-aperture"
                  :class="PULSANTE_CHIARO"
                  @click="annullaCancellazione"
                >
                  {{ trans('impostazioni.dialogs.comunicazioni_cancella_aperture_no') }}
                </button>
              </template>
            </div>
          </div>
        </section>

        <!-- SICUREZZA ED ERRORI: l'avviso dalla pagina d'errore (Coda 788, decisione 713) e la verifica in due passaggi -->
        <section v-show="riquadroSiVede('sicurezza')" :class="RIQUADRO" data-riquadro-impostazioni="sicurezza">
          <div :class="TESTA_RIQUADRO">
            <h2 class="text-sm font-semibold text-foreground">Sicurezza ed errori</h2>
          </div>

          <div v-show="siVede('sicurezza', 'errori_avviso_dalla_pagina')" class="border-t border-border" :class="RIGA_INTERRUTTORE" data-impostazione="errori_avviso_dalla_pagina">
            <div class="min-w-0 flex-1">
              <label :class="TITOLO_RIGA">{{ trans('impostazioni.dialogs.errori_avviso_dalla_pagina_title') }}</label>
              <p :class="SPIEGAZIONE_RIGA">{{ trans('impostazioni.dialogs.errori_avviso_dalla_pagina_description') }}</p>
            </div>
            <Switch :aria-label="trans('impostazioni.dialogs.errori_avviso_dalla_pagina_title')" v-model="form.errori_avviso_dalla_pagina" size="sm" class="mt-0.5 shrink-0" />
          </div>

          <div v-show="siVede('sicurezza', 'due_fattori_obbligatoria_pannello')" class="border-t border-border" :class="RIGA_INTERRUTTORE" data-impostazione="due_fattori_obbligatoria_pannello">
            <div class="min-w-0 flex-1">
              <label :class="TITOLO_RIGA">{{ trans('impostazioni.dialogs.due_fattori_obbligatoria_pannello_title') }}</label>
              <p :class="SPIEGAZIONE_RIGA">{{ trans('impostazioni.dialogs.due_fattori_obbligatoria_pannello_description') }}</p>
            </div>
            <Switch :aria-label="trans('impostazioni.dialogs.due_fattori_obbligatoria_pannello_title')" v-model="form.due_fattori_obbligatoria_pannello" size="sm" class="mt-0.5 shrink-0" />
          </div>
        </section>

        <div v-if="nienteTrovato" data-stato-vuoto class="rounded-xl border border-dashed border-border bg-card px-6 py-12 text-center shadow-2xs">
          <div class="mx-auto mb-3 flex size-11 items-center justify-center rounded-xl bg-muted text-muted-foreground">
            <Search class="size-5" aria-hidden="true" />
          </div>
          <h2 class="text-sm font-semibold text-foreground">Nessuna impostazione trovata con questa ricerca</h2>
          <p class="mx-auto mt-1 max-w-xl text-[13px] text-muted-foreground">
            Prova con un'altra parola, per esempio «lingua», «allegati» o «portale».
          </p>
        </div>

        <!-- In basso: «Salva impostazioni» poi «Annulla», in una barra che resta visibile (decisione 924). -->
        <div class="sticky bottom-0 z-20 hidden items-center justify-end gap-2 border-t border-border bg-slate-50 py-3 md:flex dark:bg-zinc-950">
          <p v-if="esitoNellaBarra" :role="esitoNellaBarra.riuscito ? 'status' : 'alert'" data-esito-salvataggio
            class="mr-1 inline-flex items-center gap-1.5 text-xs font-medium" :class="esitoNellaBarra.riuscito ? 'text-emerald-700 dark:text-emerald-400' : 'text-red-600 dark:text-red-500'">
            <Check v-if="esitoNellaBarra.riuscito" class="size-3.5 shrink-0" aria-hidden="true" />
            <span>{{ esitoNellaBarra.testo }}</span>
          </p>
          <AvvisoNonSalvato :visibile="form.hasErrors" class="mr-1" />
          <button type="submit" :disabled="form.processing" data-azione="salva-basso" :class="[PULSANTE_NERO, 'px-3']">
            <LoaderCircle v-if="form.processing" class="size-3.5 shrink-0 animate-spin" aria-hidden="true" />
            <Check v-else class="size-3.5 shrink-0" aria-hidden="true" />
            <span>{{ trans('impostazioni.actions.save_settings') }}</span>
          </button>
          <Link href="/impostazioni" data-azione="annulla-basso" :class="[PULSANTE_CHIARO, 'px-3']">
            <X class="size-3.5 shrink-0" aria-hidden="true" />
            <span>Annulla</span>
          </Link>
        </div>

        <div class="fixed inset-x-0 bottom-0 z-40 flex flex-wrap items-center gap-2 border-t border-border bg-card/95 px-4 pt-2.5 pb-[max(0.625rem,env(safe-area-inset-bottom))] backdrop-blur md:hidden">
          <p v-if="esitoNellaBarra" :role="esitoNellaBarra.riuscito ? 'status' : 'alert'" data-esito-salvataggio
            class="w-full inline-flex items-center gap-1.5 text-xs font-medium" :class="esitoNellaBarra.riuscito ? 'text-emerald-700 dark:text-emerald-400' : 'text-red-600 dark:text-red-500'">
            <Check v-if="esitoNellaBarra.riuscito" class="size-3.5 shrink-0" aria-hidden="true" />
            <span>{{ esitoNellaBarra.testo }}</span>
          </p>
          <AvvisoNonSalvato :visibile="form.hasErrors" class="w-full" />
          <button
            type="submit"
            :disabled="form.processing"
            data-azione="salva-mobile"
            class="inline-flex h-[34px] flex-[1.6] cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-3 text-xs font-semibold text-white transition-colors hover:bg-neutral-800 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
          >
            <LoaderCircle v-if="form.processing" class="size-3.5 shrink-0 animate-spin" aria-hidden="true" />
            <Check v-else class="size-3.5 shrink-0" aria-hidden="true" />
            <span>{{ trans('impostazioni.actions.save_settings') }}</span>
          </button>
          <Link
            href="/impostazioni"
            data-azione="annulla-mobile"
            class="inline-flex h-[34px] flex-1 items-center justify-center gap-1.5 rounded-lg border border-border bg-card px-3 text-xs font-semibold text-foreground transition-colors hover:bg-muted/70"
          >
            <X class="size-3.5 shrink-0" aria-hidden="true" />
            <span>Annulla</span>
          </Link>
        </div>
      </form>
    </div>

    <ImpostazioniGeneraliGuide v-model:open="mostraGuida" />
  </AppLayout>
</template>

