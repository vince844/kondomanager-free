<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3'
import AppLayout from '@/layouts/AppLayout.vue'
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'
import axios from 'axios'
import { Input } from '@/components/ui/input'
import { NumberField, NumberFieldContent, NumberFieldDecrement, NumberFieldIncrement, NumberFieldInput } from '@/components/ui/number-field'
import { Switch } from '@/components/ui/switch'
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu'
import { ARANCIO, CONTENUTO, CORPO, GRUPPO, PIEDE, PULSANTI, RIEPILOGO, TESTA, TITOLO_GRUPPO } from '@/components/assemblee/verbale/finestra'
import { AVVISO, CAMPO, PULSANTE_CHIARO, PULSANTE_NERO, RIGA, RIQUADRO, SOPRA_INTERRUTTORE, SPIEGAZIONE_RIGA, TESTA_RIQUADRO, TITOLO_RIGA }
  from '@/components/impostazioni/caselle/classi'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import { richiediConferma } from '@/composables/useConfermaPassword'
import Alert from '@/components/Alert.vue'
import StoriaDellaScheda from '@/components/registroModifiche/StoriaDellaScheda.vue'
import SuggerimentoDellaI from '@/components/assemblee/convocazione/SuggerimentoDellaI.vue'
import BackupGuide from '@/components/guides/BackupGuide.vue'
import { Dialog, DialogContent, DialogTitle, DialogDescription } from '@/components/ui/dialog'
import { trans, transChoice } from 'laravel-vue-i18n'
import type { BackupItem, BackupPreflight, PreflightCheck } from '@/types/backups'
import {
  AlertCircle, AlertTriangle, BookOpen, Check, CheckCircle2, ChevronDown, ChevronLeft, Copy, Database, DatabaseBackup,
  Download, Eye, EyeOff, FileArchive, History, Info, Loader2, Lock, Pencil, Play, RotateCcw, Trash2, X,
  XCircle,
} from 'lucide-vue-next'
import { PULSANTE_SCURO } from '@/lib/finestre/pulsanti'

const showGuide = ref(false)

const props = defineProps<{
  backups: any;
  runningBackup: BackupItem | null;
  preflight: BackupPreflight;
  retention_keep_last: number;
  backup_has_password: boolean;
  documenti_esterni?: boolean;
}>()

const page = usePage()
const flashMessage = computed(() => (page.props as any).flash?.message)

/**
 * I testi nuovi della grafica nuova (decisione 1043), in italiano: il gestionale è solo in italiano. Le scritte di prima restano nel file di
 * lingua; qui non c'è `trans()`, perché fuori da `computed()` le traduzioni si congelerebbero.
 */
const TESTI = {
  conferme: { interrompi: 'Interrompi' },
  card: {
    ultimo: "L'ultimo backup",
    nessuno: 'Nessuno',
    nessunoNota: 'Il primo si crea qui sotto.',
    altraPagina: "È nella prima pagina dell'elenco.",
    sulServer: 'Sul server',
    tiene: (n: number) => (n === 1 ? 'ne tiene 1: il più vecchio si cancella da solo' : `ne tiene ${n}: i più vecchi si cancellano da soli`),
    password: 'La password dei backup',
    impostata: 'Impostata',
    nonImpostata: 'Non impostata',
    notaImpostata: 'i backup protetti si aprono solo con lei',
    notaNonImpostata: 'i backup si aprono senza password',
    nonDisponibile: 'Non disponibile',
    notaNonDisponibile: 'questo server non sa cifrare gli archivi',
  },
  nuovo: {
    testa: 'Meglio quando nessuno sta registrando pagamenti o caricando documenti.',
    esempioTipo: "Esempio: prima di chiudere l'esercizio basta «Solo database»; per portare lo studio su un altro server serve «Completo».",
  },
  requisiti: { pronto: 'Il server è pronto.' },
  impronta: { copia: "Copia l'impronta SHA-256", copiata: 'Impronta copiata' },
  // Nell'elenco, accanto allo stato: «Completo» accanto a «Completato» si leggerebbe male (decisione 1073).
  elenco: { completo: 'Backup completo' },
  impostazioni: {
    titolo: 'Le impostazioni dei backup',
    testa: 'Il numero si salva con «Salva impostazioni»; la password dalla sua finestra.',
    niente: 'Niente da salvare.',
    unoInMeno: 'Uno in meno',
    unoInPiu: 'Uno in più',
  },
  finestraPassword: {
    imposta: 'Imposta la password dei backup',
    cambia: 'Cambia la password dei backup',
    gruppo: 'La password nuova',
    riepilogo: 'Vale per i backup protetti che crei da adesso.',
    riepilogoCambia: 'Vale per i backup protetti che crei da adesso: quelli già fatti si aprono con la password di quando sono nati.',
    salva: 'Salva la password',
  },
}

/* ------------------------------------------------------------------
 | Esecuzione a step con polling sequenziale
 | ------------------------------------------------------------------ */
const running = ref<BackupItem | null>(props.runningBackup)
const polling = ref(false)
const creating = ref(false)
const localError = ref<string | null>(null)
const localSuccess = ref<string | null>(null)
const unmounted = ref(false)

const RUNNING_STATUSES = ['pending', 'dumping_database', 'archiving_files', 'finalizing']

const isRunning = (backup: BackupItem | null) => !!backup && RUNNING_STATUSES.includes(backup.status)

const sleep = (ms: number) => new Promise(resolve => setTimeout(resolve, ms))

const reloadLists = () => {
  router.reload({ only: ['backups', 'runningBackup', 'preflight'] })
}

async function pump() {
  if (!running.value || polling.value) return

  polling.value = true
  localError.value = null

  try {
    let lastPercent = -1

    while (!unmounted.value && running.value && isRunning(running.value)) {
      const { data } = await axios.post(route('impostazioni.backups.step', running.value.uuid))
      running.value = data.backup

      const percent = running.value?.progress?.percent ?? 0

      // Se un altro processo sta già eseguendo lo step (lock attivo) lo stato
      // non avanza: si attende un po' di più prima di riprovare.
      await sleep(percent === lastPercent ? 2000 : 300)
      lastPercent = percent
    }

    if (unmounted.value || !running.value) return

    if (running.value.status === 'completed') {
      localSuccess.value = trans('impostazioni.backup_success_completed')
    } else if (running.value.status === 'failed') {
      localError.value = running.value.error || trans('impostazioni.backup_error_generic')
    }

    running.value = null
    reloadLists()
  } catch (error: any) {
    if (error?.response?.status === 404) {
      // Il backup è stato eliminato/annullato nel frattempo
      running.value = null
      reloadLists()
    } else {
      localError.value = error?.response?.data?.message || trans('impostazioni.backup_error_generic')
    }
  } finally {
    polling.value = false
  }
}

/* Opzioni di creazione: tipo di backup e protezione con la password salvata.
   Con una password impostata la cifratura parte attiva di default: chi la
   configura una volta si aspetta backup protetti senza altri gesti. */
const backupType = ref<'full' | 'db_only'>('full')
const protectWithPassword = ref(props.backup_has_password === true)

// La protezione è disponibile solo se il server supporta la cifratura E
// l'amministratore ha salvato una password nelle impostazioni sotto.
const hasSavedPassword = computed(() => props.backup_has_password === true)
const canProtect = computed(() => props.preflight.encryption_supported && hasSavedPassword.value)

// La descrizione facoltativa (Coda 836): si ritrova nell'elenco, anche dopo un ripristino.
const descrizione = ref('')
const descrizioneErrore = ref<string | null>(null)

async function createBackup() {
  if (creating.value || isRunning(running.value)) return

  creating.value = true
  localError.value = null
  localSuccess.value = null
  descrizioneErrore.value = null

  try {
    const { data } = await axios.post(route('impostazioni.backups.store'), {
      type: backupType.value,
      protect: protectWithPassword.value && canProtect.value,
      description: descrizione.value,
    })
    running.value = data.backup
    descrizione.value = ''
    pump()
  } catch (error: any) {
    const sottoIlCampo = error?.response?.data?.errors?.description?.[0]
    if (sottoIlCampo) descrizioneErrore.value = sottoIlCampo
    else localError.value = error?.response?.data?.message || trans('impostazioni.backup_error_generic')
  } finally {
    creating.value = false
  }
}

onMounted(() => {
  // Ripresa automatica di un backup rimasto in corso (es. pagina ricaricata)
  if (isRunning(running.value)) pump()
})

onBeforeUnmount(() => {
  unmounted.value = true
})

const progressPercent = computed(() => running.value?.progress?.percent ?? 0)

// Con un backup in corso il ripristino non parte: i pulsanti sono spenti, e la pagina dice perché (Coda 760).
const unBackupInCorso = computed(() => isRunning(running.value))

// Righe della tabella: il backup in corso viene mostrato come prima riga
// "live" dedicata, quindi va tolto dall'elenco se già presente (caso di
// pagina ricaricata a backup in corso)
const tableBackups = computed(() => {
  const rows = props.backups?.data ?? []
  if (!running.value) return rows
  return rows.filter((backup: BackupItem) => backup.uuid !== running.value!.uuid)
})

// ⚠️ Qui il ripiego serve davvero — la chiave è dinamica e uno stato nuovo può non averla — ma
// `||` non basta: `trans()` su una chiave mancante restituisce **la chiave**, che è truthy, quindi
// l'utente leggerebbe «impostazioni.backup_phase.running» invece di «running». Si confronta.
const phaseLabel = (status: string) => {
  const chiave = `impostazioni.backup_phase.${status}`
  const tradotto = trans(chiave)

  return tradotto === chiave ? status : tradotto
}

/* ------------------------------------------------------------------
 | La descrizione dall'elenco (Coda 836)
 | ------------------------------------------------------------------ */
const isDescrizioneOpen = ref(false)
const backupDaDescrivere = ref<BackupItem | null>(null)
const descrizioneForm = useForm({ description: '' })

const askDescrizione = (backup: BackupItem) => {
  backupDaDescrivere.value = backup
  descrizioneForm.description = backup.description ?? ''
  descrizioneForm.clearErrors()
  isDescrizioneOpen.value = true
}

const salvaDescrizione = () => {
  if (!backupDaDescrivere.value || descrizioneForm.processing) return

  descrizioneForm.patch(route('impostazioni.backups.update', backupDaDescrivere.value.uuid), {
    preserveScroll: true,
    only: ['backups', 'flash'],
    onSuccess: () => { isDescrizioneOpen.value = false },
  })
}

/* ------------------------------------------------------------------
 | Eliminazione / annullamento
 | ------------------------------------------------------------------ */
const isDeleteDialogOpen = ref(false)
const backupToDelete = ref<BackupItem | null>(null)

const askDelete = (backup: BackupItem) => {
  backupToDelete.value = backup
  isDeleteDialogOpen.value = true
}

const confirmDelete = () => {
  if (!backupToDelete.value) return

  const uuid = backupToDelete.value.uuid

  router.delete(route('impostazioni.backups.destroy', uuid), {
    preserveScroll: true,
    onSuccess: () => {
      if (running.value?.uuid === uuid) running.value = null
      backupToDelete.value = null
    },
  })
}

/* ------------------------------------------------------------------
 | Ripristino di un backup
 | ------------------------------------------------------------------
 | Solo backup di QUESTA installazione (quelli in lista): stessa APP_KEY,
 | .env intatto, nessun tema di dominio. Il dialog chiede la password
 | dell'account (sudo, operazione distruttiva), la password dell'archivio
 | se cifrato e se creare un backup di sicurezza. Poi un overlay mostra
 | l'avanzamento: gli step si autenticano col token, non con la sessione
 | (che l'import sovrascrive). Vedi docs/ripristino_backup_design.md.
 */
const RESTORE_RUNNING_PHASES = ['pending', 'safety_backup', 'extracting', 'verifying', 'importing_database', 'restoring_files', 'finalizing']

const isRestoreDialogOpen = ref(false)
const backupToRestore = ref<BackupItem | null>(null)
const restoreAccountPassword = ref('')
const restoreArchivePassword = ref('')
const restoreSafetyBackup = ref(true)
const showRestoreAccountPassword = ref(false)
const showRestoreArchivePassword = ref(false)
const restoreSubmitting = ref(false)
const restoreErrors = ref<Record<string, string>>({})

const restoreRunning = ref(false)
const restoreToken = ref<string | null>(null)
const restorePhase = ref<string | null>(null)
const restoreErrorMessage = ref<string | null>(null)
const restoreUuid = ref<string | null>(null)
const restoreFailedPhase = ref<string | null>(null)
// Vero solo quando l'ultima risposta del server (uno step o «Riprendi») dice che il ripristino si è fermato. Un passo
// che non risponde viene sempre dopo una risposta «in corso»: resta falso, perché la finestra non sa fin dove il
// ripristino è arrivato. Per la stessa ragione torna falso quando «Riprendi» non riceve risposta, o riceve un errore del
// server.
const restoreFailedOnServer = ref(false)
const restoreFailedAt = ref<number | null>(null)
const restoreAppVersion = ref<string | null>(null)
const restoreRecovering = ref(false)
// Perché l'ultimo «Riprendi» o «Sblocca» non è riuscito (Coda 400): una riga rossa sotto i due pulsanti.
const restoreRecoveryError = ref<string | null>(null)
const restoreCopied = ref(false)

const askRestore = (backup: BackupItem) => {
  backupToRestore.value = backup
  restoreAccountPassword.value = ''
  restoreArchivePassword.value = ''
  restoreSafetyBackup.value = true
  showRestoreAccountPassword.value = false
  showRestoreArchivePassword.value = false
  restoreErrors.value = {}
  isRestoreDialogOpen.value = true
}

const restorePhaseLabel = computed(() =>
  restorePhase.value ? trans(`impostazioni.restore_phase.${restorePhase.value}`) : ''
)

// Lo scarico chiede la password ridigitata da poco (Coda 261). Il collegamento non è una richiesta della pagina e non può
// ricevere il 423 senza scaricare il file in memoria: prima si chiede lo stato della conferma. Senza conferma si apre la
// finestra e lo scarico parte da solo dopo; se lo stato non si legge si va comunque al file, e il server rimanda alla
// conferma come pagina (Coda 404).
async function scarica(backup: { uuid: string }) {
  const indirizzo = route('impostazioni.backups.download', backup.uuid)
  const vai = () => { window.location.href = indirizzo }

  let confermata: boolean
  try {
    const { data } = await axios.get(route('password.confirm.stato'))
    confermata = data?.confermata === true
  } catch {
    vai()
    return
  }

  if (confermata) vai()
  else richiediConferma(vai)
}

// I minuti da aspettare vengono dal server (`Retry-After`, in secondi); senza, il testo non promette un tempo.
function troppeProveDellaPassword(retryAfter: unknown): string {
  const secondi = Number(retryAfter)
  if (!Number.isFinite(secondi) || secondi <= 0) return trans('impostazioni.restore_error_too_many_later')

  const minuti = Math.ceil(secondi / 60)

  return transChoice('impostazioni.restore_error_too_many', minuti, { count: String(minuti) })
}

async function submitRestore() {
  if (!backupToRestore.value || restoreSubmitting.value) return

  restoreSubmitting.value = true
  restoreErrors.value = {}

  try {
    const { data } = await axios.post(
      route('impostazioni.backups.restore.start', backupToRestore.value.uuid),
      {
        account_password: restoreAccountPassword.value,
        password: restoreArchivePassword.value || null,
        safety_backup: restoreSafetyBackup.value,
        adopt_app_key: false,
      }
    )

    restoreToken.value = data.token
    restorePhase.value = 'pending'
    restoreErrorMessage.value = null
    restoreRecoveryError.value = null
    isRestoreDialogOpen.value = false
    restoreRunning.value = true
    pollRestore()
  } catch (error: any) {
    if (error?.response?.status === 422) {
      const errs = error.response.data?.errors ?? {}
      restoreErrors.value = Object.fromEntries(
        Object.entries(errs).map(([k, v]) => [k, Array.isArray(v) ? v[0] : String(v)])
      )
    } else if (error?.response?.status === 429) {
      // L'avvio conta fra le prove della password attuale (Coda 261): oltre il limite il messaggio del server
      // è quello del framework, in inglese. Va sotto la password dell'account, il campo che si sta provando.
      restoreErrors.value = { account_password: troppeProveDellaPassword(error.response.headers?.['retry-after']) }
    } else {
      restoreErrors.value = { archive: error?.response?.data?.message || trans('impostazioni.restore_error_generic') }
    }
  } finally {
    restoreSubmitting.value = false
  }
}

async function pollRestore() {
  while (restoreRunning.value && restorePhase.value && RESTORE_RUNNING_PHASES.includes(restorePhase.value)) {
    try {
      const { data } = await axios.post(route('ripristino.step'), {}, {
        headers: { 'X-Restore-Token': restoreToken.value ?? '' },
      })

      const state = data.restore
      restorePhase.value = state?.phase ?? null
      restoreErrorMessage.value = state?.error ?? null
      restoreUuid.value = state?.uuid ?? restoreUuid.value
      restoreFailedPhase.value = state?.failed_phase ?? null
      restoreFailedOnServer.value = restorePhase.value === 'failed'
      restoreFailedAt.value = state?.failed_at ?? null
      restoreAppVersion.value = state?.app_version ?? null

      if (restorePhase.value === 'completed') {
        // Ripristino riuscito: le sessioni sono azzerate, la pagina di esito
        // è pubblica e richiede un nuovo login.
        window.location.href = route('ripristino.result')
        return
      }

      if (restorePhase.value === 'failed') {
        return // l'overlay mostra l'errore; l'app resta in modalità ripristino
      }

      await sleep(1200)
    } catch (error: any) {
      // 403 = token scaduto/non valido: interrompe il polling mostrando errore. Il log dice la fase in cui la finestra
      // ha perso il contatto, non quella di un fallimento di prima.
      restoreErrorMessage.value = error?.response?.data?.message || trans('impostazioni.restore_error_generic')
      restoreFailedPhase.value = restorePhase.value
      restorePhase.value = 'failed'
      return
    }
  }
}

// Fermo nel backup di sicurezza, detto dal server: il database non è stato toccato. Senza la risposta del server la
// finestra non lo sa (il passo può essere andato oltre), e resta sulle frasi generiche.
const restoreStoppedBeforeDatabase = computed(() =>
  restoreFailedOnServer.value && restoreFailedPhase.value === 'safety_backup',
)

// Fermo prima del database, al posto della frase generica («il database potrebbe essere incompleto») la finestra dice
// la frase del server, con il perché e che cosa fare. Nelle altre fasi l'errore resta nei dettagli tecnici.
const restoreFailedBody = computed(() =>
  restoreStoppedBeforeDatabase.value && restoreErrorMessage.value
    ? restoreErrorMessage.value
    : trans('impostazioni.restore_recovery.failed_body'),
)

// Log tecnico compatto da copiare e inviare all'assistenza
const restoreSupportLog = computed(() => [
  'KondoManager restore log',
  `uuid: ${restoreUuid.value ?? '—'}`,
  `version: ${restoreAppVersion.value ?? '—'}`,
  `failed_phase: ${restoreFailedPhase.value ?? restorePhase.value ?? '—'}`,
  `failed_at: ${restoreFailedAt.value ? new Date(restoreFailedAt.value * 1000).toISOString().replace('T', ' ').slice(0, 19) : '—'}`,
  `error: ${restoreErrorMessage.value ?? '—'}`,
].join('\n'))

function copyRestoreLog() {
  navigator.clipboard?.writeText(restoreSupportLog.value).then(() => {
    restoreCopied.value = true
    setTimeout(() => (restoreCopied.value = false), 2000)
  }).catch(() => {})
}

// Perché «Riprendi» o «Sblocca» non sono riusciti: un rifiuto (password, token) dice la frase del server; senza risposta,
// con un errore del server o a ripristino non più attivo, la frase è quella di riprovare.
function perchéNonÈRiuscito(error: any): string {
  const stato = error?.response?.status
  if (stato === 429) return trans('impostazioni.restore_error_too_many_later')
  if (stato && stato < 500 && stato !== 404) {
    const dati = error.response.data
    const primo = dati?.errors ? (Object.values(dati.errors).flat()[0] as string | undefined) : null
    if (primo || dati?.message) return String(primo ?? dati.message)
  }

  return trans('impostazioni.restore_recovery.no_response')
}

// Riprende un ripristino fallito col token ancora in memoria (l'overlay è
// aperto), poi riprende il polling degli step come un avvio normale.
async function resumeRestore() {
  if (restoreRecovering.value) return
  restoreRecovering.value = true
  restoreRecoveryError.value = null
  try {
    const { data } = await axios.post(route('ripristino.resume'), {}, {
      headers: { 'X-Restore-Token': restoreToken.value ?? '' },
    })
    if (data.token) restoreToken.value = data.token
    restorePhase.value = data.restore?.phase ?? 'pending'
    // Un ripristino che si ferma di nuovo subito (il backup di sicurezza che non riesce ancora) porta il suo errore:
    // la finestra lo mostra come dopo uno step.
    restoreErrorMessage.value = data.restore?.error ?? null
    restoreFailedPhase.value = data.restore?.failed_phase ?? null
    restoreFailedOnServer.value = restorePhase.value === 'failed'
    restoreFailedAt.value = data.restore?.failed_at ?? null
    if (restorePhase.value === 'completed') {
      window.location.href = route('ripristino.result')
      return
    }
    if (restorePhase.value && RESTORE_RUNNING_PHASES.includes(restorePhase.value)) {
      pollRestore()
    }
  } catch (error: any) {
    // Resta sullo stato fallito: l'utente può riprovare o sbloccare. Una sola richiesta di «Riprendi» rifà il backup di
    // sicurezza e può arrivare a togliere il database: senza risposta, o con un errore del server, la finestra non sa fin
    // dove è arrivata, e torna alle frasi generiche (la fase resta nel log). Un 4xx viene prima di ogni azione.
    const stato = error?.response?.status
    if (!stato || stato >= 500) restoreFailedOnServer.value = false
    restoreRecoveryError.value = perchéNonÈRiuscito(error)
  } finally {
    restoreRecovering.value = false
  }
}

// Annulla e sblocca l'applicazione: il DB può restare parziale (la UI avvisa).
async function abortRestore() {
  if (restoreRecovering.value) return
  restoreRecovering.value = true
  restoreRecoveryError.value = null
  try {
    await axios.post(route('ripristino.abort'), {}, {
      headers: { 'X-Restore-Token': restoreToken.value ?? '' },
    })
    window.location.href = '/'
  } catch (error: any) {
    restoreRecoveryError.value = perchéNonÈRiuscito(error)
    restoreRecovering.value = false
  }
}

/* ------------------------------------------------------------------
 | Impostazioni backup: retention + password di protezione in un'unica
 | card con un solo "Salva impostazioni". La password è impostata una
 | volta sola e riusata per tutti i backup cifrati; il valore reale non
 | arriva mai al client (solo il booleano backup_has_password).
 | ------------------------------------------------------------------ */
const settingsForm = useForm({
  retention_keep_last: props.retention_keep_last as number | null,
  password: '',
  password_confirmation: '',
})

const editingPassword = ref(false)
const showPassword = ref(false)
const passwordSubmitAttempted = ref(false)

const passwordError = computed<string | null>(() => {
  if (!editingPassword.value || !passwordSubmitAttempted.value) return null
  if (settingsForm.password.length < 8) return trans('impostazioni.label.backup_password_error_min')
  return settingsForm.errors.password ?? null
})

const confirmError = computed<string | null>(() => {
  if (!editingPassword.value || !passwordSubmitAttempted.value) return null
  if (settingsForm.password_confirmation !== settingsForm.password) return trans('impostazioni.label.backup_password_error_mismatch')
  return null
})

const startEditingPassword = () => {
  editingPassword.value = true
  showPassword.value = false
  passwordSubmitAttempted.value = false
  settingsForm.password = ''
  settingsForm.password_confirmation = ''
}

const cancelEditingPassword = () => {
  editingPassword.value = false
  showPassword.value = false
  passwordSubmitAttempted.value = false
  settingsForm.password = ''
  settingsForm.password_confirmation = ''
  settingsForm.clearErrors('password')
}

// «Salva impostazioni»: solo «Backup da conservare». La password si salva dalla sua finestra.
const saveSettings = () => {
  settingsForm
    .transform(data => ({ retention_keep_last: data.retention_keep_last }))
    .post(route('impostazioni.backups.settings'), { preserveScroll: true })
}

// La finestra della password: stessa rotta di prima, con il numero già salvato, così un numero cambiato
// e non ancora salvato resta in attesa del suo «Salva impostazioni». Si controlla qui PRIMA di inviare:
// una password sbagliata renderebbe irrecuperabili i backup futuri.
const salvaLaPassword = () => {
  passwordSubmitAttempted.value = true
  if (settingsForm.password.length < 8 || settingsForm.password_confirmation !== settingsForm.password) return

  settingsForm
    .transform(data => ({ retention_keep_last: props.retention_keep_last, password: data.password, password_confirmation: data.password_confirmation }))
    .post(route('impostazioni.backups.settings'), {
      preserveScroll: true,
      onSuccess: () => cancelEditingPassword(),
    })
}

const isRemovePasswordDialogOpen = ref(false)

const removePassword = () => {
  router.post(route('impostazioni.backups.password'), { remove: true }, {
    preserveScroll: true,
    onSuccess: () => {
      protectWithPassword.value = false
      cancelEditingPassword()
    },
  })
}

/* ------------------------------------------------------------------
 | Helpers presentazione
 | ------------------------------------------------------------------ */
const formatDate = (dateString: string | null) => {
  if (!dateString) return '-'
  return new Date(dateString).toLocaleString('it-IT', {
    day: '2-digit', month: '2-digit', year: 'numeric',
    hour: '2-digit', minute: '2-digit'
  })
}

const humanSize = (bytes: number | null | undefined) => {
  if (bytes === null || bytes === undefined) return '-'
  if (bytes < 1024) return `${bytes} B`
  const units = ['KB', 'MB', 'GB', 'TB']
  let value = bytes
  let unit = ''
  for (const candidate of units) {
    value /= 1024
    unit = candidate
    if (value < 1024) break
  }
  const cifre = value >= 100 ? 0 : 1
  return `${value.toLocaleString('it-IT', { minimumFractionDigits: cifre, maximumFractionDigits: cifre })} ${unit}`
}

const copiedChecksum = ref<string | null>(null)

const copyChecksum = async (checksum: string) => {
  try {
    await navigator.clipboard.writeText(checksum)
    copiedChecksum.value = checksum
    setTimeout(() => { copiedChecksum.value = null }, 2000)
  } catch {
    // clipboard non disponibile (http non sicuro): nessun feedback
  }
}

// Stessa ragione della `phaseLabel` qui sopra.
const preflightLabel = (key: string) => {
  const chiave = `impostazioni.backup_preflight.${key}`
  const tradotto = trans(chiave)

  return tradotto === chiave ? key : tradotto
}

/** Come si chiama un backup nell'elenco: la descrizione, se c'è, o il giorno. */
const nomeDelBackup = (backup: BackupItem) => backup.description || formatDate(backup.created_at)

/** La riga grigia sotto il nome: il giorno (quando il nome è la descrizione) e chi l'ha fatto. */
const sottoIlNome = (backup: BackupItem) =>
  [backup.description ? formatDate(backup.created_at) : null, backup.created_by].filter(Boolean).join(' · ')

// Le colonne dell'elenco, per intestazione e righe. Si dispongono sulla larghezza della scheda (`@container`), non dello
// schermo: accanto ci sono il menu e le impostazioni.
// La dimensione non ha più una colonna: sta accanto al tipo, sotto il nome (decisione 1073).
const COLONNE = '@lg:grid @lg:grid-cols-[minmax(0,1fr)_auto] @lg:gap-3'

// Lo stato è un pallino con la parola accanto, non un badge (decisione 1073): verde riuscito, rosso fallito, blu in corso.
const colorePallino = (status: string) => {
  if (status === 'completed') return 'bg-emerald-500'
  if (status === 'failed') return 'bg-red-500'
  return 'bg-blue-500'
}

/** Il tipo del backup accanto allo stato, con la dimensione quando c'è: «Solo database · 66,4 KB», «Backup completo · 10,2 MB». */
const tipoEDimensione = (backup: BackupItem) => {
  const tipo = backup.type === 'db_only' ? trans('impostazioni.label.backup_db_only_label') : TESTI.elenco.completo
  return backup.size !== null && backup.size !== undefined ? `${tipo} · ${humanSize(backup.size)}` : tipo
}

/* ------------------------------------------------------------------
 | Grafica nuova: le card, i due tipi, il server pronto
 | ------------------------------------------------------------------ */
// I tipi di backup, nelle due caselle; i testi sono quelli di prima, dal file di lingua.
const tipiDiBackup = computed(() => [
  { valore: 'full' as const, icona: FileArchive, titolo: trans('impostazioni.label.backup_type_full'), testo: trans('impostazioni.label.backup_type_full_desc') },
  { valore: 'db_only' as const, icona: Database, titolo: trans('impostazioni.label.backup_type_db'), testo: trans('impostazioni.label.backup_type_db_desc') },
])

// L'elenco è dal più recente: l'ultimo backup riuscito è il primo completato della prima pagina.
const primaPagina = computed(() => (props.backups?.current_page ?? 1) === 1)
const cardUltimo = computed(() => {
  if (!primaPagina.value) return { valore: '—', nota: TESTI.card.altraPagina }
  const ultimo = (props.backups?.data ?? []).find((b: BackupItem) => b.status === 'completed') as BackupItem | undefined
  if (!ultimo) return { valore: TESTI.card.nessuno, nota: TESTI.card.nessunoNota }

  const tipo = ultimo.type === 'db_only' ? trans('impostazioni.label.backup_type_db') : trans('impostazioni.label.backup_type_full')
  return {
    valore: formatDate(ultimo.created_at),
    nota: [tipo, humanSize(ultimo.size), ultimo.encrypted ? trans('impostazioni.label.backup_encrypted_badge') : null].filter(Boolean).join(' · '),
  }
})
const quantiSulServer = computed(() => props.backups?.total ?? (props.backups?.data ?? []).length)
const cardPassword = computed(() => {
  if (!props.preflight.encryption_supported) return { valore: TESTI.card.nonDisponibile, nota: TESTI.card.notaNonDisponibile }
  return hasSavedPassword.value
    ? { valore: TESTI.card.impostata, nota: TESTI.card.notaImpostata }
    : { valore: TESTI.card.nonImpostata, nota: TESTI.card.notaNonImpostata }
})

// Il server: una riga quando è tutto a posto, con i dettagli nella «i»; in rosso solo quello che manca.
const requisitiMancanti = computed(() => (props.preflight.checks ?? []).filter((c: PreflightCheck) => !c.ok))
const minuscola = (s: string) => s.charAt(0).toLowerCase() + s.slice(1)
const NOMI_DEI_DATABASE: Record<string, string> = { mysql: 'MySQL', mariadb: 'MariaDB', sqlite: 'SQLite', pgsql: 'PostgreSQL' }
const nomeDelDatabase = (driver: unknown) => NOMI_DEI_DATABASE[String(driver)] ?? String(driver).toUpperCase()
const dettagliDelServer = computed(() => (props.preflight.checks ?? []).flatMap((c: PreflightCheck) => {
  if (c.key === 'zip_extension') return [`${preflightLabel(c.key)}: ${minuscola(trans(props.preflight.encryption_supported ? 'impostazioni.label.backup_preflight_aes_supported' : 'impostazioni.label.backup_preflight_aes_unsupported'))}.`]
  if (c.key === 'db_driver' && c.detail.driver) return [`${preflightLabel(c.key)}: ${nomeDelDatabase(c.detail.driver)}.`]
  if (c.key === 'dir_writable' && (c.detail as { path?: string }).path) return [`${preflightLabel(c.key)}: ${(c.detail as { path?: string }).path}.`]
  // Lo spazio su disco è già scritto accanto alla «i».
  return []
}).join(' '))
const cosaManca = (c: PreflightCheck) => {
  if (c.key === 'disk_space') return `${trans('impostazioni.label.backup_estimated_size')}: ${trans('impostazioni.label.backup_estimated_about', { size: humanSize(props.preflight.estimated_bytes) })} · ${trans('impostazioni.label.backup_free_space')}: ${humanSize(props.preflight.free_bytes)}`
  if (c.key === 'dir_writable' && (c.detail as { path?: string }).path) return String((c.detail as { path?: string }).path)
  if (c.key === 'db_driver' && c.detail.driver) return nomeDelDatabase(c.detail.driver)
  return trans('impostazioni.label.backup_preflight_aes_unsupported')
}

// La finestra si chiude con «Annulla», la X o Esc: i campi si svuotano.
const finestraDellaPassword = (aperta: boolean) => { if (!aperta) cancelEditingPassword() }

// «Salva impostazioni» si accende quando il numero cambia.
const impostazioniCambiate = computed(() => Number(settingsForm.retention_keep_last) !== props.retention_keep_last)
</script>

<template>
  <AppLayout :breadcrumbs="[]" sfondo="grigio">
    <Head :title="trans('impostazioni.dialogs.backups_settings_title')" />

    <div class="mx-auto w-full max-w-7xl space-y-5 px-4 pt-4 pb-8 sm:px-6 md:pt-6">
      <h1 class="sr-only">{{ trans('impostazioni.dialogs.backups_settings_title') }}</h1>

      <!-- In alto: «‹ Impostazioni» a sinistra; «Storia» e «Guida» nera, per ultima, a destra. -->
      <div class="flex flex-wrap items-center justify-between gap-2">
        <Link href="/impostazioni" data-azione="impostazioni" :class="PULSANTE_CHIARO">
          <ChevronLeft class="size-3.5 shrink-0" aria-hidden="true" />
          <span>{{ trans('impostazioni.label.settings') }}</span>
        </Link>
        <div
          class="sm:min-h-[38px] flex flex-wrap items-center justify-end gap-2 [&_button[data-testid='pulsante-storia']]:h-[30px] [&_button[data-testid='pulsante-storia']]:rounded-lg [&_button[data-testid='pulsante-storia']]:border-neutral-300 [&_button[data-testid='pulsante-storia']]:dark:border-neutral-700 [&_button[data-testid='pulsante-storia']]:dark:bg-neutral-800 [&_button[data-testid='pulsante-storia']]:dark:hover:bg-neutral-700 [&_button[data-testid='pulsante-storia']]:bg-card [&_button[data-testid='pulsante-storia']]:px-2.5 [&_button[data-testid='pulsante-storia']]:text-xs [&_button[data-testid='pulsante-storia']]:font-semibold [&_button[data-testid='pulsante-storia']]:text-foreground [&_button[data-testid='pulsante-storia']]:shadow-2xs [&_button[data-testid='pulsante-storia']]:hover:bg-muted/70"
        >
          <StoriaDellaScheda tipo="impostazioni_backup" />
          <button type="button" data-azione="guida" :class="PULSANTE_NERO" @click="showGuide = true">
            <BookOpen class="size-3.5 shrink-0" aria-hidden="true" />
            <span>Guida</span>
          </button>
        </div>
      </div>

      <Alert v-if="flashMessage" :message="flashMessage.message" :type="flashMessage.type" />
      <Alert v-if="localSuccess" :message="localSuccess" type="success" />
      <Alert v-if="localError" :message="localError" type="error" />

      <!-- Le card in alto: l'ultimo backup, quanti ne restano sul server, la password. Dati che la pagina ha già. -->
      <div class="grid gap-3 sm:grid-cols-3" data-testid="card-dei-backup">
        <div :class="[RIQUADRO, 'min-w-0 px-4 py-3.5']" data-card="ultimo">
          <p class="flex items-center gap-1.5 text-xs font-medium text-muted-foreground"><History class="size-3.5 shrink-0" aria-hidden="true" /> {{ TESTI.card.ultimo }}</p>
          <p class="mt-1 truncate text-lg font-semibold tabular-nums" data-valore>{{ cardUltimo.valore }}</p>
          <p class="text-[13px] leading-snug text-muted-foreground">{{ cardUltimo.nota }}</p>
        </div>
        <div :class="[RIQUADRO, 'min-w-0 px-4 py-3.5']" data-card="sul-server">
          <p class="flex items-center gap-1.5 text-xs font-medium text-muted-foreground"><FileArchive class="size-3.5 shrink-0" aria-hidden="true" /> {{ TESTI.card.sulServer }}</p>
          <p class="mt-1 text-lg font-semibold tabular-nums" data-valore>{{ quantiSulServer }}</p>
          <p class="text-[13px] leading-snug text-muted-foreground">{{ TESTI.card.tiene(props.retention_keep_last) }}</p>
        </div>
        <div :class="[RIQUADRO, 'min-w-0 px-4 py-3.5']" data-card="password">
          <p class="flex items-center gap-1.5 text-xs font-medium text-muted-foreground"><Lock class="size-3.5 shrink-0" aria-hidden="true" /> {{ TESTI.card.password }}</p>
          <p class="mt-1 text-lg font-semibold" data-valore>{{ cardPassword.valore }}</p>
          <p class="text-[13px] leading-snug text-muted-foreground">{{ cardPassword.nota }}</p>
        </div>
      </div>

      <!-- Un backup nuovo: che cosa salva, la protezione, la descrizione; in fondo il server pronto e «Crea backup». -->
      <section :class="RIQUADRO" data-testid="crea-backup">
        <div :class="TESTA_RIQUADRO">
          <h2 class="text-sm font-semibold text-foreground">{{ trans('impostazioni.label.backup_create_title') }}</h2>
          <p class="text-xs text-muted-foreground">{{ TESTI.nuovo.testa }}</p>
        </div>

        <template v-if="!isRunning(running)">
          <div :class="[RIGA, 'border-t border-border']" data-riga="tipo">
            <div class="mb-2 flex items-center gap-1.5">
              <span :class="TITOLO_RIGA">{{ trans('impostazioni.label.backup_type_title') }}</span>
              <SuggerimentoDellaI :testo="TESTI.nuovo.esempioTipo" testid="info-tipo-di-backup" />
            </div>
            <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2" role="radiogroup" :aria-label="trans('impostazioni.label.backup_type_title')">
              <button
                v-for="t in tipiDiBackup" :key="t.valore" type="button" role="radio" :aria-checked="backupType === t.valore" :data-testid="`tipo-${t.valore}`"
                :class="['flex items-start gap-2.5 rounded-lg border bg-card px-3 py-2.5 text-left transition-colors',
                  backupType === t.valore ? 'border-foreground ring-1 ring-foreground' : 'border-border hover:bg-muted/40']"
                @click="backupType = t.valore"
              >
                <component :is="t.icona" class="mt-0.5 size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                <span class="min-w-0">
                  <b class="block text-[13px] font-semibold text-foreground">{{ t.titolo }}</b>
                  <span class="mt-0.5 block text-xs leading-snug text-muted-foreground">{{ t.testo }}</span>
                </span>
              </button>
            </div>
            <p v-if="props.documenti_esterni" :class="[AVVISO, 'mt-2.5']" data-testid="documenti-esterni">
              <Info class="mt-px size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
              <span>{{ trans('impostazioni.label.backup_documenti_esterni') }}</span>
            </p>
          </div>

          <div v-if="preflight.encryption_supported" :class="[RIGA, 'border-t border-border']" data-riga="protezione">
            <div :class="SOPRA_INTERRUTTORE">
              <label for="interruttore-protezione" :class="[TITOLO_RIGA, hasSavedPassword ? '' : 'text-muted-foreground']">{{ trans('impostazioni.label.backup_protect_toggle') }}</label>
              <Switch id="interruttore-protezione" v-model="protectWithPassword" size="sm" :disabled="!hasSavedPassword" />
            </div>
            <p :class="[SPIEGAZIONE_RIGA, 'mt-0.5']">{{ hasSavedPassword ? trans('impostazioni.label.backup_protect_card_desc') : trans('impostazioni.label.backup_protect_no_password_hint') }}</p>
          </div>

          <div :class="[RIGA, 'border-t border-border']" data-riga="descrizione">
            <label for="descrizione-del-backup" :class="[TITOLO_RIGA, 'mb-1.5 block']">{{ trans('impostazioni.label.backup_description_optional') }}</label>
            <Input
              id="descrizione-del-backup"
              v-model="descrizione"
              maxlength="200"
              autocomplete="off"
              :class="CAMPO"
              :placeholder="trans('impostazioni.placeholder.backup_description')"
            />
            <div class="mt-1 flex items-start justify-between gap-3 text-xs">
              <p v-if="descrizioneErrore" class="flex min-w-0 items-center gap-1 text-red-600 dark:text-red-400">
                <AlertCircle class="size-3.5 shrink-0" />
                <span data-testid="errore-della-descrizione">{{ descrizioneErrore }}</span>
              </p>
              <span class="ml-auto shrink-0 tabular-nums text-muted-foreground">{{ descrizione.length }}/200</span>
            </div>
          </div>
        </template>

        <!-- Il backup in corso: la fase e la barra; la pagina va lasciata aperta. -->
        <div v-else :class="[RIGA, 'border-t border-border']" data-riga="in-corso">
          <div class="mb-1.5 flex items-center justify-between gap-3 text-xs text-muted-foreground">
            <span class="flex min-w-0 items-center gap-2">
              <Loader2 class="size-3.5 shrink-0 animate-spin" />
              <span class="truncate">{{ phaseLabel(running!.status) }}<template v-if="running!.progress?.detail"> ({{ running!.progress.detail }})</template></span>
            </span>
            <span class="font-semibold tabular-nums text-foreground">{{ progressPercent }}%</span>
          </div>
          <div class="h-2 w-full overflow-hidden rounded-full bg-muted">
            <div class="h-full rounded-full bg-foreground transition-all duration-500" :style="{ width: `${progressPercent}%` }" />
          </div>
          <p :class="[SPIEGAZIONE_RIGA, 'mt-2']">{{ trans('impostazioni.label.backup_in_progress_help') }}</p>
        </div>

        <!-- In fondo: se il server è pronto (o che cosa manca), e «Crea backup». -->
        <div class="flex flex-col gap-2.5 rounded-b-xl border-t border-border bg-muted/30 px-4 py-3 sm:flex-row sm:items-center md:px-5" data-testid="barra-crea">
          <div class="min-w-0 flex-1 text-xs leading-snug" data-testid="requisiti">
            <p v-if="requisitiMancanti.length === 0" class="flex items-start gap-1.5 text-muted-foreground">
              <CheckCircle2 class="mt-px size-3.5 shrink-0 text-foreground" aria-hidden="true" />
              <span>
                <span class="font-semibold text-foreground">{{ TESTI.requisiti.pronto }}</span>
                {{ trans('impostazioni.label.backup_estimated_size') }}: {{ trans('impostazioni.label.backup_estimated_about', { size: humanSize(preflight.estimated_bytes) }) }}<template v-if="preflight.free_bytes !== null && preflight.free_bytes !== undefined"> · {{ trans('impostazioni.label.backup_free_space') }}: {{ humanSize(preflight.free_bytes) }}</template>
              </span>
              <SuggerimentoDellaI :testo="dettagliDelServer" testid="info-requisiti" />
            </p>
            <ul v-else class="space-y-1" data-testid="requisiti-mancanti">
              <li v-for="check in requisitiMancanti" :key="check.key" class="flex items-start gap-1.5 text-red-700 dark:text-red-400">
                <AlertCircle class="mt-px size-3.5 shrink-0" aria-hidden="true" />
                <span><b class="font-semibold">{{ preflightLabel(check.key) }}:</b> {{ cosaManca(check) }}</span>
              </li>
            </ul>
          </div>
          <div class="flex shrink-0 flex-wrap gap-2">
            <template v-if="isRunning(running)">
              <button v-if="!polling" type="button" :class="PULSANTE_CHIARO" data-azione="riprendi-backup" @click="pump">
                <Play class="size-3.5 shrink-0" aria-hidden="true" />
                {{ trans('impostazioni.actions.resume_backup') }}
              </button>
              <button type="button" :class="[PULSANTE_CHIARO, 'text-red-700 dark:text-red-400']" data-azione="annulla-backup" @click="askDelete(running!)">
                <XCircle class="size-3.5 shrink-0" aria-hidden="true" />
                {{ trans('impostazioni.actions.cancel_backup') }}
              </button>
            </template>
            <button
              v-else
              type="button"
              :class="PULSANTE_NERO"
              data-azione="crea-backup"
              :disabled="creating || !(backupType === 'db_only' ? preflight.ok_db_only : preflight.ok)"
              @click="createBackup"
            >
              <Loader2 v-if="creating" class="size-3.5 shrink-0 animate-spin" />
              <DatabaseBackup v-else class="size-3.5 shrink-0" />
              {{ trans('impostazioni.actions.create_backup') }}
            </button>
          </div>
        </div>
      </section>

      <!-- L'elenco: dal più recente; le azioni hanno la scritta. Scorre dentro il riquadro. -->
      <section :class="[RIQUADRO, '@container w-full min-w-0 overflow-hidden']" data-testid="elenco-dei-backup">
        <div :class="TESTA_RIQUADRO">
          <h2 class="text-sm font-semibold text-foreground">{{ trans('impostazioni.label.backup_list_title') }}</h2>
          <p class="text-xs text-muted-foreground">{{ trans('impostazioni.label.backup_list_help') }}</p>
        </div>

        <div v-if="unBackupInCorso && tableBackups.some((b: BackupItem) => b.status === 'completed')" class="border-t border-border px-4 py-3 md:px-5">
          <div :class="ARANCIO">
            <AlertTriangle class="mt-px size-3.5 shrink-0" />
            <p data-testid="backup-in-corso">{{ trans('impostazioni.restore_engine.backup_running') }}</p>
          </div>
        </div>

        <div role="table" :aria-label="trans('impostazioni.label.backup_list_title')" class="max-h-[420px] overflow-y-auto border-t border-border">
          <div role="row" :class="COLONNE" class="sticky top-0 z-10 hidden border-b border-border bg-muted px-4 py-2 text-xs font-medium text-muted-foreground md:px-5">
            <span role="columnheader">{{ trans('impostazioni.label.backup_column') }}</span>
            <span role="columnheader" class="text-right">{{ trans('impostazioni.label.backup_actions') }}</span>
          </div>

          <!-- La riga del backup in corso -->
          <div v-if="isRunning(running)" role="row" :class="COLONNE" class="space-y-2 border-b border-border bg-muted/40 px-4 py-3 @lg:space-y-0 md:px-5">
            <div role="cell" class="min-w-0">
              <p class="break-words text-sm font-semibold text-foreground" data-testid="titolo-del-backup">{{ nomeDelBackup(running!) }}</p>
              <p v-if="sottoIlNome(running!)" class="break-words text-xs text-muted-foreground">{{ sottoIlNome(running!) }}</p>
              <div class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-muted-foreground">
                <span class="inline-flex items-center gap-1.5 font-medium whitespace-nowrap text-foreground" data-testid="stato-del-backup">
                  <Loader2 class="size-3 animate-spin text-blue-500" aria-hidden="true" />
                  {{ phaseLabel(running!.status) }}
                </span>
                <span class="inline-flex items-center gap-1 whitespace-nowrap" data-testid="tipo-del-backup">
                  <component :is="running!.type === 'db_only' ? Database : FileArchive" class="size-3 shrink-0" aria-hidden="true" />{{ tipoEDimensione(running!) }}
                </span>
                <span v-if="running!.encrypted" class="inline-flex items-center gap-1"><Lock class="size-3" />{{ trans('impostazioni.label.backup_encrypted_badge') }}</span>
              </div>
              <div class="mt-2 flex max-w-[260px] items-center gap-2">
                <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-muted">
                  <div class="h-full rounded-full bg-foreground transition-all duration-500" :style="{ width: `${progressPercent}%` }" />
                </div>
                <span class="text-xs font-semibold tabular-nums text-foreground">{{ progressPercent }}%</span>
              </div>
            </div>
            <div role="cell" class="flex flex-wrap gap-1.5 @lg:flex-nowrap @lg:justify-end" data-testid="azioni-del-backup">
              <button
                type="button"
                :class="[PULSANTE_CHIARO, 'text-red-700 dark:text-red-400']"
                :aria-label="`${trans('impostazioni.actions.cancel_backup')} — ${nomeDelBackup(running!)}`"
                data-testid="annulla-dalla-riga"
                @click="askDelete(running!)"
              >{{ trans('impostazioni.actions.cancel_backup') }}</button>
            </div>
          </div>

          <div v-for="backup in tableBackups" :key="backup.uuid" role="row" :class="COLONNE" class="space-y-2 border-b border-border px-4 py-3 last:border-b-0 @lg:space-y-0 md:px-5">
            <div role="cell" class="min-w-0">
              <p class="break-words text-sm font-semibold text-foreground" data-testid="titolo-del-backup">{{ nomeDelBackup(backup) }}</p>
              <p class="break-words text-xs text-muted-foreground">
                {{ sottoIlNome(backup) }}
              </p>
              <div class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-muted-foreground">
                <span class="inline-flex items-center gap-1.5 font-medium whitespace-nowrap text-foreground" data-testid="stato-del-backup">
                  <span class="size-1.5 shrink-0 rounded-full" :class="colorePallino(backup.status)" aria-hidden="true" />{{ phaseLabel(backup.status) }}
                </span>
                <span class="inline-flex items-center gap-1 whitespace-nowrap tabular-nums" data-testid="tipo-del-backup">
                  <component :is="backup.type === 'db_only' ? Database : FileArchive" class="size-3 shrink-0" aria-hidden="true" />{{ tipoEDimensione(backup) }}
                </span>
                <span v-if="backup.encrypted" class="inline-flex items-center gap-1"><Lock class="size-3" />{{ trans('impostazioni.label.backup_encrypted_badge') }}</span>
                <span v-if="copiedChecksum && copiedChecksum === backup.checksum" class="inline-flex items-center gap-1 text-foreground" data-testid="impronta-copiata"><Check class="size-3" />{{ TESTI.impronta.copiata }}</span>
              </div>
              <p v-if="backup.status === 'failed' && backup.error" class="mt-1 line-clamp-2 break-words text-xs text-red-600 dark:text-red-400" :title="backup.error">
                {{ backup.error }}
              </p>
            </div>
            <div role="cell" class="flex flex-wrap gap-1.5 @lg:flex-nowrap @lg:justify-end" data-testid="azioni-del-backup">
              <button
                v-if="backup.status === 'completed'"
                type="button"
                :class="PULSANTE_CHIARO"
                :disabled="unBackupInCorso"
                :title="unBackupInCorso ? trans('impostazioni.restore_engine.backup_running') : undefined"
                :aria-label="`${trans('impostazioni.actions.restore_backup')} — ${nomeDelBackup(backup)}`"
                data-testid="ripristina"
                @click="askRestore(backup)"
              >
                <RotateCcw class="size-3.5 shrink-0" aria-hidden="true" />
                {{ trans('impostazioni.actions.restore_backup') }}
              </button>
              <a
                v-if="backup.status === 'completed'"
                :href="route('impostazioni.backups.download', backup.uuid)"
                :class="PULSANTE_CHIARO"
                :aria-label="`${trans('impostazioni.actions.download')} — ${nomeDelBackup(backup)}`"
                @click.exact.prevent="scarica(backup)"
              >
                <Download class="size-3.5 shrink-0" aria-hidden="true" />
                {{ trans('impostazioni.actions.download') }}
              </a>
              <DropdownMenu :modal="false">
                <DropdownMenuTrigger as-child>
                  <button type="button" :class="PULSANTE_CHIARO" :aria-label="`${trans('impostazioni.actions.more')} — ${nomeDelBackup(backup)}`">
                    {{ trans('impostazioni.actions.more') }}
                    <ChevronDown class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                  </button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end">
                  <DropdownMenuItem v-if="!isRunning(backup)" @select="askDescrizione(backup)">
                    <Pencil class="h-4 w-4" aria-hidden="true" />
                    {{ trans('impostazioni.actions.edit_description') }}
                  </DropdownMenuItem>
                  <DropdownMenuItem v-if="backup.checksum" data-testid="copia-impronta" @select="copyChecksum(backup.checksum)">
                    <Copy class="h-4 w-4" aria-hidden="true" />
                    {{ TESTI.impronta.copia }}
                  </DropdownMenuItem>
                  <DropdownMenuItem class="text-red-600 focus:text-red-600" @select="askDelete(backup)">
                    <Trash2 class="h-4 w-4" aria-hidden="true" />
                    {{ trans('impostazioni.actions.delete') }}
                  </DropdownMenuItem>
                </DropdownMenuContent>
              </DropdownMenu>
            </div>
          </div>

          <div v-if="tableBackups.length === 0 && !isRunning(running)" role="row" class="flex h-28 flex-col items-center justify-center gap-2 text-sm text-muted-foreground">
            <DatabaseBackup class="size-7 opacity-30" />
            <span role="cell">{{ trans('impostazioni.label.backup_empty') }}</span>
          </div>
        </div>

        <div v-if="backups.links && backups.links.length > 3" class="flex items-center justify-between gap-3 border-t border-border px-4 py-3 md:px-5">
          <p class="text-xs text-muted-foreground">Pagina {{ backups.current_page }} di {{ backups.last_page }}</p>
          <div class="flex gap-1">
            <Link
              v-for="(link, i) in backups.links" :key="i"
              :href="link.url || '#'"
              :class="[PULSANTE_CHIARO, 'w-[30px] px-0', link.active ? 'border-foreground' : '', !link.url ? 'pointer-events-none opacity-50' : '']"
              preserve-scroll
              v-html="link.label.includes('Previous') ? '&lsaquo;' : link.label.includes('Next') ? '&rsaquo;' : link.label"
            />
          </div>
        </div>
      </section>

      <!-- Le impostazioni: quanti backup tenere, con «Salva impostazioni», e la password, con la sua finestra. -->
      <form @submit.prevent="saveSettings">
        <section :class="RIQUADRO" data-testid="impostazioni-dei-backup">
          <div :class="TESTA_RIQUADRO">
            <h2 class="text-sm font-semibold text-foreground">{{ TESTI.impostazioni.titolo }}</h2>
            <p class="text-xs text-muted-foreground">{{ TESTI.impostazioni.testa }}</p>
          </div>

          <div :class="[RIGA, 'border-t border-border']" data-riga="da-conservare">
            <div class="flex flex-col gap-2.5 sm:flex-row sm:items-start sm:justify-between sm:gap-6">
              <div class="min-w-0">
                <p :class="TITOLO_RIGA">{{ trans('impostazioni.label.backup_retention') }}</p>
                <p :class="[SPIEGAZIONE_RIGA, 'mt-0.5']">{{ trans('impostazioni.label.backup_retention_help') }}</p>
              </div>
              <NumberField v-model="settingsForm.retention_keep_last" :min="1" :max="50" :step="1" interi class="w-[128px] shrink-0">
                <NumberFieldContent :class="settingsForm.errors.retention_keep_last ? 'border-red-500 dark:border-red-400' : ''">
                  <NumberFieldDecrement :etichetta="TESTI.impostazioni.unoInMeno" />
                  <NumberFieldInput :aria-label="trans('impostazioni.label.backup_retention')" class="font-semibold" />
                  <NumberFieldIncrement :etichetta="TESTI.impostazioni.unoInPiu" />
                </NumberFieldContent>
              </NumberField>
            </div>
            <p v-if="settingsForm.errors.retention_keep_last" class="mt-1.5 text-xs text-red-600 dark:text-red-400">{{ settingsForm.errors.retention_keep_last }}</p>
          </div>

          <div v-if="preflight.encryption_supported" id="password-dei-backup" :class="[RIGA, 'border-t border-border']" data-riga="password">
            <div class="flex flex-col gap-2.5 sm:flex-row sm:items-start sm:justify-between sm:gap-6">
              <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                  <p :class="TITOLO_RIGA">{{ trans('impostazioni.label.backup_password_setting_title') }}</p>
                  <span
                    class="inline-flex items-center gap-1 rounded-md px-1.5 py-0.5 text-xs font-medium whitespace-nowrap"
                    :class="hasSavedPassword ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-400' : 'bg-muted text-muted-foreground'"
                    data-testid="stato-della-password"
                  >{{ hasSavedPassword ? trans('impostazioni.label.backup_password_set') : trans('impostazioni.label.backup_password_not_set') }}</span>
                </div>
                <p :class="[SPIEGAZIONE_RIGA, 'mt-0.5']">{{ trans('impostazioni.label.backup_password_setting_help') }}</p>
              </div>
              <!-- A destra, come i pulsanti della riga sopra: aprono la finestra della password. -->
              <div class="flex shrink-0 flex-wrap items-center gap-2" data-testid="pulsanti-della-password">
                <button type="button" :class="PULSANTE_CHIARO" data-azione="imposta-password" @click="startEditingPassword">
                  <Lock class="size-3.5 shrink-0" aria-hidden="true" />
                  {{ hasSavedPassword ? trans('impostazioni.actions.change_backup_password') : trans('impostazioni.actions.set_backup_password') }}
                </button>
                <button
                  v-if="hasSavedPassword"
                  type="button"
                  :class="[PULSANTE_CHIARO, 'text-red-700 dark:text-red-400']"
                  data-azione="rimuovi-password"
                  @click="isRemovePasswordDialogOpen = true"
                >
                  {{ trans('impostazioni.actions.remove_backup_password') }}
                </button>
              </div>
            </div>
          </div>

          <!-- In fondo: «Salva impostazioni», spento finché non si cambia qualcosa. -->
          <div class="flex items-center justify-end gap-2 rounded-b-xl border-t border-border bg-muted/30 px-4 py-3 md:px-5" data-testid="barra-impostazioni">
            <p v-if="!impostazioniCambiate" class="mr-auto text-xs text-muted-foreground">{{ TESTI.impostazioni.niente }}</p>
            <button type="submit" :class="PULSANTE_NERO" data-azione="salva-impostazioni" :disabled="settingsForm.processing || !impostazioniCambiate">
              <Loader2 v-if="settingsForm.processing" class="size-3.5 shrink-0 animate-spin" />
              <Check v-else class="size-3.5 shrink-0" />
              {{ trans('impostazioni.actions.save_settings') }}
            </button>
          </div>
        </section>
      </form>
    </div>

    <ConfirmDialog
      v-model:modelValue="isDeleteDialogOpen"
      :title="isRunning(backupToDelete) ? trans('impostazioni.confirmations.cancel_backup_title') : trans('impostazioni.confirmations.delete_backup_title')"
      :description="isRunning(backupToDelete) ? trans('impostazioni.confirmations.cancel_backup_description') : trans('impostazioni.confirmations.delete_backup_description')"
      :confirm-text="isRunning(backupToDelete) ? TESTI.conferme.interrompi : trans('impostazioni.actions.delete')"
      variant="destructive"
      @confirm="confirmDelete"
    />

    <ConfirmDialog
      v-model:modelValue="isRemovePasswordDialogOpen"
      :title="trans('impostazioni.confirmations.remove_backup_password_title')"
      :description="trans('impostazioni.confirmations.remove_backup_password_description')"
      :confirm-text="trans('impostazioni.actions.remove_backup_password')"
      variant="destructive"
      @confirm="removePassword"
    />

    <!-- La password dei backup: da «Imposta password» della riga in fondo; si salva da qui. Nella protezione c'è solo l'interruttore. -->
    <Dialog :open="editingPassword" @update:open="finestraDellaPassword">
      <DialogContent :class="CONTENUTO" data-testid="finestra-della-password">
        <div :class="TESTA">
          <DialogTitle>{{ hasSavedPassword ? TESTI.finestraPassword.cambia : TESTI.finestraPassword.imposta }}</DialogTitle>
          <DialogDescription class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
            {{ trans('impostazioni.label.backup_password_setting_help') }}
          </DialogDescription>
        </div>
        <form class="contents" @submit.prevent="salvaLaPassword">
          <div :class="CORPO">
            <div :class="GRUPPO">
              <p :class="TITOLO_GRUPPO">{{ TESTI.finestraPassword.gruppo }}</p>
              <div class="grid grid-cols-1 gap-x-4 gap-y-3 sm:grid-cols-2">
                <div>
                  <label for="password-backup" class="mb-1 block text-xs font-medium text-muted-foreground">{{ trans('impostazioni.label.backup_password') }}</label>
                  <div class="relative">
                    <Input
                      id="password-backup"
                      v-model="settingsForm.password"
                      :type="showPassword ? 'text' : 'password'"
                      autocomplete="new-password"
                      :class="[CAMPO, 'pr-9', passwordError ? 'border-red-400 focus-visible:ring-red-400' : '']"
                      :placeholder="trans('impostazioni.placeholder.backup_password')"
                    />
                    <button
                      type="button"
                      class="absolute top-1/2 right-2 -translate-y-1/2 text-muted-foreground outline-none hover:text-foreground"
                      :aria-label="trans(showPassword ? 'impostazioni.label.backup_password_hide' : 'impostazioni.label.backup_password_show')"
                      @click="showPassword = !showPassword"
                    >
                      <EyeOff v-if="showPassword" class="size-4" />
                      <Eye v-else class="size-4" />
                    </button>
                  </div>
                  <p v-if="passwordError" class="mt-1 text-xs text-red-600 dark:text-red-400">{{ passwordError }}</p>
                </div>
                <div>
                  <label for="password-backup-conferma" class="mb-1 block text-xs font-medium text-muted-foreground">{{ trans('impostazioni.label.backup_password_confirm') }}</label>
                  <div class="relative">
                    <Input
                      id="password-backup-conferma"
                      v-model="settingsForm.password_confirmation"
                      :type="showPassword ? 'text' : 'password'"
                      autocomplete="new-password"
                      :class="[CAMPO, 'pr-9', confirmError ? 'border-red-400 focus-visible:ring-red-400' : '']"
                      :placeholder="trans('impostazioni.placeholder.backup_password')"
                    />
                    <button
                      type="button"
                      class="absolute top-1/2 right-2 -translate-y-1/2 text-muted-foreground outline-none hover:text-foreground"
                      :aria-label="trans(showPassword ? 'impostazioni.label.backup_password_hide' : 'impostazioni.label.backup_password_show')"
                      @click="showPassword = !showPassword"
                    >
                      <EyeOff v-if="showPassword" class="size-4" />
                      <Eye v-else class="size-4" />
                    </button>
                  </div>
                  <p v-if="confirmError" class="mt-1 text-xs text-red-600 dark:text-red-400">{{ confirmError }}</p>
                </div>
              </div>
              <div :class="ARANCIO" data-testid="avviso-password">
                <AlertTriangle class="mt-px size-3.5 shrink-0" />
                <p>{{ trans('impostazioni.label.backup_password_warning') }}</p>
              </div>
            </div>
          </div>
          <div :class="PIEDE">
            <p :class="RIEPILOGO">
              <Loader2 v-if="settingsForm.processing" class="h-3.5 w-3.5 shrink-0 animate-spin" />
              {{ hasSavedPassword ? TESTI.finestraPassword.riepilogoCambia : TESTI.finestraPassword.riepilogo }}
            </p>
            <div :class="PULSANTI">
              <button type="submit" :class="PULSANTE_SCURO" data-azione="salva-password" :disabled="settingsForm.processing"><Check class="size-3.5 shrink-0" aria-hidden="true" /> {{ TESTI.finestraPassword.salva }}</button>
              <button type="button" :class="[PULSANTE_CHIARO, 'px-3']" data-azione="annulla-password" @click="cancelEditingPassword"><X class="size-3.5 shrink-0" aria-hidden="true" /> {{ trans('impostazioni.actions.cancel_backup') }}</button>
            </div>
          </div>
        </form>
      </DialogContent>
    </Dialog>

    <!-- La descrizione di un backup, dall'elenco (Coda 836) -->
    <Dialog v-model:open="isDescrizioneOpen">
      <DialogContent :class="CONTENUTO">
        <div :class="TESTA">
          <DialogTitle>{{ trans('impostazioni.confirmations.edit_description_title') }}</DialogTitle>
          <DialogDescription class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
            {{ trans('impostazioni.confirmations.edit_description_help', { data: formatDate(backupDaDescrivere?.created_at ?? null) }) }}
          </DialogDescription>
        </div>
        <form class="contents" @submit.prevent="salvaDescrizione">
          <div :class="CORPO">
            <div :class="GRUPPO">
              <label for="nuova-descrizione" class="block" :class="TITOLO_GRUPPO">{{ trans('impostazioni.label.backup_description_optional') }}</label>
              <Input
                id="nuova-descrizione"
                v-model="descrizioneForm.description"
                :class="CAMPO"
                maxlength="200"
                autocomplete="off"
                :placeholder="trans('impostazioni.placeholder.backup_description')"
              />
              <div class="flex items-start justify-between gap-3 text-xs">
                <p v-if="descrizioneForm.errors.description" class="flex min-w-0 items-center gap-1 text-red-600 dark:text-red-400">
                  <AlertCircle class="h-3.5 w-3.5 shrink-0" />
                  <span>{{ descrizioneForm.errors.description }}</span>
                </p>
                <span class="ml-auto shrink-0 tabular-nums text-slate-400">{{ (descrizioneForm.description ?? '').length }}/200</span>
              </div>
            </div>
          </div>
          <div :class="PIEDE">
            <p :class="RIEPILOGO">
              <Loader2 v-if="descrizioneForm.processing" class="h-3.5 w-3.5 animate-spin" />
              {{ trans('impostazioni.label.backup_description_empty') }}
            </p>
            <div :class="PULSANTI">
              <button type="submit" :class="PULSANTE_SCURO" :disabled="descrizioneForm.processing"><Check class="size-3.5 shrink-0" aria-hidden="true" /> {{ trans('impostazioni.actions.save') }}</button>
              <button type="button" :class="[PULSANTE_CHIARO, 'px-3']" @click="isDescrizioneOpen = false"><X class="size-3.5 shrink-0" aria-hidden="true" /> {{ trans('impostazioni.actions.cancel_backup') }}</button>
            </div>
          </div>
        </form>
      </DialogContent>
    </Dialog>

    <!-- Dialog di conferma ripristino: operazione distruttiva → sudo + avvisi -->
    <Dialog v-model:open="isRestoreDialogOpen">
      <DialogContent :class="CONTENUTO">
        <div :class="TESTA">
          <DialogTitle>{{ trans('impostazioni.confirmations.restore_backup_title') }}</DialogTitle>
          <DialogDescription class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
            {{ trans('impostazioni.confirmations.restore_backup_description') }}
          </DialogDescription>
        </div>

        <div v-if="backupToRestore" :class="CORPO">
          <!-- Riepilogo del backup da ripristinare -->
          <section :class="GRUPPO">
            <h4 :class="TITOLO_GRUPPO">{{ trans('impostazioni.label.restore_group_backup') }}</h4>
            <dl class="space-y-1">
              <div class="flex items-start justify-between gap-3">
                <dt class="text-muted-foreground">{{ trans('impostazioni.label.backup_date') }}</dt>
                <dd class="font-medium">{{ formatDate(backupToRestore.created_at) }}</dd>
              </div>
              <div v-if="backupToRestore.description" class="flex items-start justify-between gap-3">
                <dt class="shrink-0 text-muted-foreground">{{ trans('impostazioni.label.backup_description') }}</dt>
                <dd class="min-w-0 break-words text-right font-medium" data-testid="ripristina-descrizione">{{ backupToRestore.description }}</dd>
              </div>
              <div class="flex items-start justify-between gap-3">
                <dt class="text-muted-foreground">{{ trans('impostazioni.label.backup_type_title') }}</dt>
                <dd class="flex items-center gap-1 font-medium">
                  <Database v-if="backupToRestore.type === 'db_only'" class="w-3.5 h-3.5" />
                  <FileArchive v-else class="w-3.5 h-3.5" />
                  {{ backupToRestore.type === 'db_only' ? trans('impostazioni.label.backup_type_db') : trans('impostazioni.label.backup_type_full') }}
                </dd>
              </div>
              <div class="flex items-start justify-between gap-3">
                <dt class="text-muted-foreground">{{ trans('impostazioni.label.backup_size') }}</dt>
                <dd class="font-medium tabular-nums">{{ humanSize(backupToRestore.size) }}</dd>
              </div>
            </dl>

            <!-- Avviso distruttivo -->
            <div :class="ARANCIO">
              <AlertTriangle class="mt-px h-3.5 w-3.5 shrink-0" />
              <p data-testid="ripristina-avviso">
                {{ trans(backupToRestore.type === 'db_only' ? 'impostazioni.label.restore_warning_db_only' : 'impostazioni.label.restore_warning') }}
              </p>
            </div>
          </section>

          <section :class="GRUPPO">
            <h4 :class="TITOLO_GRUPPO">{{ trans('impostazioni.label.restore_group_confirm') }}</h4>

            <!-- Password dell'archivio (solo se cifrato) -->
            <div v-if="backupToRestore.encrypted">
              <label class="block text-xs font-medium text-muted-foreground mb-1">
                {{ trans('impostazioni.label.restore_archive_password') }}
              </label>
              <div class="relative">
                <Input
                  v-model="restoreArchivePassword"
                  :type="showRestoreArchivePassword ? 'text' : 'password'"
                  autocomplete="off"
                  :class="[CAMPO, 'pr-9', restoreErrors.password ? 'border-red-400 focus-visible:ring-red-400' : '']"
                  :placeholder="trans('impostazioni.placeholder.backup_password')"
                />
                <button type="button" class="absolute right-2 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground"
                  :aria-label="trans(showRestoreArchivePassword ? 'impostazioni.label.backup_password_hide' : 'impostazioni.label.backup_password_show')"
                  @click="showRestoreArchivePassword = !showRestoreArchivePassword">
                  <EyeOff v-if="showRestoreArchivePassword" class="w-4 h-4" />
                  <Eye v-else class="w-4 h-4" />
                </button>
              </div>
              <p v-if="restoreErrors.password" class="mt-1 flex items-center gap-1 text-xs text-red-600"><AlertCircle class="h-3.5 w-3.5 shrink-0" />{{ restoreErrors.password }}</p>
            </div>

            <!-- Backup di sicurezza -->
            <label class="flex items-start gap-3 rounded-lg border border-slate-200 p-3 cursor-pointer hover:bg-muted/40 dark:border-slate-800">
              <Switch v-model="restoreSafetyBackup" :aria-label="trans('impostazioni.label.restore_safety_backup')" size="sm" class="mt-0.5" />
              <span>
                <span class="block text-sm font-medium">{{ trans('impostazioni.label.restore_safety_backup') }}</span>
                <span class="block text-xs text-muted-foreground mt-0.5" data-testid="ripristina-sicurezza">
                  {{ trans(backupToRestore.type === 'db_only' ? 'impostazioni.label.restore_safety_backup_hint' : 'impostazioni.label.restore_safety_backup_hint_full') }}
                </span>
              </span>
            </label>

            <!-- Password account (sudo) -->
            <div>
              <label class="block text-xs font-medium text-muted-foreground mb-1">
                {{ trans('impostazioni.label.restore_account_password') }}
              </label>
              <div class="relative">
                <Input
                  v-model="restoreAccountPassword"
                  :type="showRestoreAccountPassword ? 'text' : 'password'"
                  autocomplete="current-password"
                  :class="[CAMPO, 'pr-9', restoreErrors.account_password ? 'border-red-400 focus-visible:ring-red-400' : '']"
                  :placeholder="trans('impostazioni.placeholder.restore_account_password')"
                />
                <button type="button" class="absolute right-2 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground"
                  :aria-label="trans(showRestoreAccountPassword ? 'impostazioni.label.backup_password_hide' : 'impostazioni.label.backup_password_show')"
                  @click="showRestoreAccountPassword = !showRestoreAccountPassword">
                  <EyeOff v-if="showRestoreAccountPassword" class="w-4 h-4" />
                  <Eye v-else class="w-4 h-4" />
                </button>
              </div>
              <p v-if="restoreErrors.account_password" class="mt-1 flex items-center gap-1 text-xs text-red-600"><AlertCircle class="h-3.5 w-3.5 shrink-0" />{{ restoreErrors.account_password }}</p>
            </div>

            <p v-if="restoreErrors.archive" class="flex items-start gap-1 text-xs text-red-600"><AlertCircle class="mt-px h-3.5 w-3.5 shrink-0" />{{ restoreErrors.archive }}</p>
          </section>
        </div>

        <div :class="PIEDE">
          <p :class="RIEPILOGO">
            <Loader2 v-if="restoreSubmitting" class="h-3.5 w-3.5 animate-spin" />
            {{ trans(restoreSafetyBackup ? 'impostazioni.label.restore_with_safety' : 'impostazioni.label.restore_without_safety') }}
          </p>
          <div :class="PULSANTI">
            <button type="button" :class="PULSANTE_SCURO" :disabled="restoreSubmitting || !restoreAccountPassword" data-azione="conferma-ripristino" @click="submitRestore">
              <RotateCcw class="size-3.5 shrink-0" aria-hidden="true" />
              {{ trans('impostazioni.actions.confirm_restore') }}
            </button>
            <button type="button" :class="[PULSANTE_CHIARO, 'px-3']" @click="isRestoreDialogOpen = false">
              <X class="size-3.5 shrink-0" aria-hidden="true" />
              {{ trans('impostazioni.actions.cancel_backup') }}
            </button>
          </div>
        </div>
      </DialogContent>
    </Dialog>

    <!-- Overlay a pieno schermo durante il ripristino -->
    <div v-if="restoreRunning" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/90 p-4">
      <div class="w-full max-w-md rounded-2xl bg-white dark:bg-slate-900 p-8 text-center shadow-2xl">
        <template v-if="restorePhase !== 'failed'">
          <Loader2 class="w-10 h-10 mx-auto mb-4 animate-spin text-amber-600" />
          <h2 class="text-lg font-bold text-slate-900 dark:text-slate-100">{{ trans('impostazioni.label.restore_in_progress') }}</h2>
          <p class="mt-2 text-sm text-muted-foreground">{{ restorePhaseLabel }}</p>
          <p class="mt-4 text-[12px] text-muted-foreground">{{ trans('impostazioni.label.restore_do_not_close') }}</p>
        </template>
        <template v-else>
          <XCircle class="w-10 h-10 mx-auto mb-4 text-red-600" />
          <h2 class="text-lg font-bold text-red-700 dark:text-red-400">{{ trans('impostazioni.label.restore_failed') }}</h2>
          <p class="mt-2 text-sm text-muted-foreground" data-testid="frase-del-ripristino">{{ restoreFailedBody }}</p>

          <!-- Dettagli tecnici + log copiabile per l'assistenza -->
          <details class="mt-4 rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/50 p-3 text-left">
            <summary class="cursor-pointer select-none text-[12px] font-medium text-muted-foreground">{{ trans('impostazioni.restore_recovery.details') }}</summary>
            <p class="mt-2 max-h-32 overflow-auto whitespace-pre-wrap break-words rounded border border-slate-100 dark:border-slate-700 bg-white dark:bg-slate-900 p-2 text-xs leading-relaxed text-muted-foreground" data-testid="log-del-ripristino">{{ restoreSupportLog }}</p>
            <p class="mt-1.5 text-xs text-muted-foreground">{{ trans('impostazioni.restore_recovery.log_intro') }}</p>
            <button type="button" :class="[PULSANTE_CHIARO, 'mt-2']" @click="copyRestoreLog">
              <component :is="restoreCopied ? Check : Copy" class="h-3.5 w-3.5" />
              {{ restoreCopied ? trans('impostazioni.restore_recovery.copied') : trans('impostazioni.restore_recovery.copy_log') }}
            </button>
          </details>

          <!-- Azioni di recupero: token ancora in memoria (overlay aperto) -->
          <div class="mt-5 flex flex-col gap-2">
            <!-- Pulsanti piccoli anche qui, come nelle finestre (decisione 1050 (6)). -->
            <button type="button" :class="PULSANTE_NERO" :disabled="restoreRecovering" @click="resumeRestore">
              <Loader2 v-if="restoreRecovering" class="size-3.5 animate-spin" />
              {{ trans('impostazioni.restore_recovery.resume') }}
            </button>
            <button type="button" :class="[PULSANTE_CHIARO, 'text-red-700 dark:text-red-400']" :disabled="restoreRecovering" @click="abortRestore">
              {{ trans('impostazioni.restore_recovery.unlock') }}
            </button>
            <p v-if="restoreRecoveryError" role="alert" class="text-xs text-red-600 dark:text-red-400" data-testid="errore-del-recupero">{{ restoreRecoveryError }}</p>
            <p class="text-xs text-muted-foreground">{{ restoreStoppedBeforeDatabase ? trans('impostazioni.restore_recovery.database_untouched') : trans('impostazioni.restore_recovery.unlock_note') }}</p>
          </div>
        </template>
      </div>
    </div>

    <BackupGuide v-model:open="showGuide" />
  </AppLayout>
</template>
