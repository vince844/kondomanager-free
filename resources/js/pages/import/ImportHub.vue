<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * S1 — «Da dove arrivi?»
 *
 * La schermata d'ingresso dell'importazione (§14.1 di docs/import_migrazione_dati.md).
 *
 * Due scelte di disegno che non sono estetiche:
 *
 * 1. **Una dropzone sola, non dodici cicli.** Il driver lavora su un insieme di file, quindi
 *    l'amministratore li trascina tutti insieme e la classificazione la fa il sistema. Chi fa
 *    scegliere il livello *prima* di caricare costringe a ripetere il giro per ogni livello.
 * 2. **La promessa sta sotto ogni schermata, non solo qui.** «Niente viene scritto finché non
 *    confermi» è l'unica cosa che riduce la paura di chi sta per versare in un software
 *    sconosciuto anni di contabilità che non è sua.
 */
import { ref, computed } from 'vue';
import { Head, useForm, Link, usePage } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import ImportGuide from '@/components/guides/ImportGuide.vue';
import BarraImportazione from '@/components/import/BarraImportazione.vue';
import TestaImportazione from '@/components/import/TestaImportazione.vue';
import StradaImportazione from '@/components/import/StradaImportazione.vue';
import Alert from '@/components/Alert.vue';
import { PULSANTE_CHIARO, PULSANTE_NERO, RIQUADRO, TESTA_RIQUADRO } from '@/components/impostazioni/caselle/classi';
import { formatBytes } from '@/utils/formatBytes';
import {
  ArrowRight, Building2, Download, FileSpreadsheet, ListChecks, LoaderCircle, Lock, PencilRuler, Plus, Sparkles, UploadCloud, X,
} from 'lucide-vue-next';
import type { Flash } from '@/types/flash';

const props = defineProps<{
  /** Tutte le importazioni lasciate a metà, non solo l'ultima: uno studio ne apre più d'una. */
  interrotte: {
    uuid: string;
    condominio: string | null;
    file_nomi: string[];
    /** Il nome del file da cui vengono i saldi, se c'è: distingue due importazioni con gli stessi primi file (Coda 1203). */
    file_dei_saldi: string | null;
    /** Nella conferma si è già scelto qualcosa. */
    con_scelte: boolean;
    /** L'indirizzo di «Riprendi»: la conferma, se ci sono scelte già fatte; altrimenti il riconoscimento. */
    riprendi: string;
    livello_corrente: string | null;
    iniziata_il: string | null;
    file: number;
    posizione: number | null;
    livelli_totali: number;
    ha_scritto: boolean;
  }[];
  formati: string[];
  /** Limite già scritto per l'utente («2 MB»), calcolato dal server: non è più il nostro tetto. */
  dimensione_massima: string;
}>();

const STAMPE = [
  { nome: 'Elenco unità', porta: 'Persone, unità e chi possiede cosa' },
  { nome: 'Anagrafica + millesimi', porta: 'Le tabelle millesimali' },
  { nome: 'Consuntivo ripartizioni per unità', porta: 'I saldi di apertura e il totale su cui verificarli' },
  { nome: 'Bilancio consuntivo per conto', porta: 'I capitoli di spesa' },
];

// Lo scarto chiede conferma in linea invece di un dialogo: la domanda è breve, la risposta è
// una sola riga di testo, e un modale per due parole è un ostacolo in più su una cosa che
// l'utente ha già deciso.
//
// ⚠️ Con più importazioni a metà la conferma non può essere un booleano: sarebbe **una sola**,
// aperta su tutte le schede insieme, e un «Sì, scartala» armato su una riga diversa da quella
// che si sta guardando è il modo più diretto di far cancellare la cosa sbagliata. Si tiene lo
// uuid di quella in questione, e null quando non se ne sta scartando nessuna.
const scartando = ref<string | null>(null);
const scarto = useForm({});

function scarta(uuid: string) {
  // Lo stato va richiuso a mano: Inertia riusa il componente dopo il redirect, quindi senza
  // questo la conferma resta aperta — puntata sul lotto **successivo**, che l'utente non ha
  // mai chiesto di scartare.
  scarto.delete(route('import.scarta', uuid), {
    onFinish: () => { scartando.value = null; },
  });
}

/**
 * Come si riconosce un'importazione a metà, quando il condominio non si sa ancora.
 *
 * ⚠️ **Il nome del condominio esiste solo dal secondo livello in poi.** Un lotto fermo prima non
 * ce l'ha, ed è proprio quello che va distinto dagli altri: con tre migrazioni aperte le schede
 * erano identiche a meno dell'ora. Allora si dice quali file contiene — che è l'unica cosa che
 * l'amministratore riconosce, perché li ha trascinati lui.
 *
 * Due nomi e poi il conto: l'elenco intero su quattro file lungo una riga la spezzerebbe, e la
 * scheda serve a riconoscere, non a inventariare.
 */
function comeSiRiconosce(b: { condominio: string | null; file_nomi: string[] }): string {
  if (b.condominio) {
    return b.condominio;
  }

  if (b.file_nomi.length === 0) {
    return 'nessun file';
  }

  const primi = b.file_nomi.slice(0, 2).join(', ');
  const altri = b.file_nomi.length - 2;

  return altri > 0 ? `${primi} e altri ${altri}` : primi;
}

// Il flash si legge dai props di pagina: `<Alert />` senza props rende una scatola vuota
// con la sua × — un avviso che avvisa di niente, e in cima alla schermata più delicata.
const page = usePage<{ flash: { message?: Flash } }>();
const flashMessage = computed(() => page.props.flash.message);

const mostraGuida = ref(false);

const form = useForm<{ file: File[] }>({ file: [] });
const trascinando = ref(false);
const inputFile = ref<HTMLInputElement | null>(null);

const conFile = computed(() => form.file.length > 0);
const testoCarica = computed(() => {
  if (form.processing) {
    return form.progress?.percentage != null
      ? `Carico i file… ${form.progress.percentage}%`
      : 'Carico i file…';
  }

  return conFile.value ? `Carica ${form.file.length} file` : 'Carica i file';
});

function erroreDelFile(indice: number): string | undefined {
  return (form.errors as Record<string, string | undefined>)[`file.${indice}`];
}

function raccogli(lista: FileList | null) {
  if (!lista) return;
  form.file = [...form.file, ...Array.from(lista)];
}

function suSceltaFile(e: Event) {
  const campo = e.target as HTMLInputElement;
  raccogli(campo.files);
  // Il campo va svuotato dopo la lettura, così un file tolto dall'elenco si può riscegliere.
  campo.value = '';
}

/** Apre la scelta dei file: la zona intera fa da pulsante (decisione 1467). */
function apriLaScelta() {
  inputFile.value?.click();
}

function suDrop(e: DragEvent) {
  trascinando.value = false;
  raccogli(e.dataTransfer?.files ?? null);
}

function togli(indice: number) {
  form.file = form.file.filter((_, i) => i !== indice);

  // Gli errori per riga arrivano indicizzati (file.0, file.1…): togliendo un file vanno scalati insieme ai file rimasti.
  const precedenti = { ...(form.errors as Record<string, string>) };
  const chiaviDaPulire: string[] = [];
  const aggiornati: Record<string, string> = {};

  for (const [chiave, messaggio] of Object.entries(precedenti)) {
    const corrispondenza = /^file\.(\d+)$/.exec(chiave);
    if (!corrispondenza || !messaggio) continue;
    chiaviDaPulire.push(chiave);
    const posizione = Number(corrispondenza[1]);
    if (posizione < indice) {
      aggiornati[chiave] = messaggio;
    } else if (posizione > indice) {
      aggiornati[`file.${posizione - 1}`] = messaggio;
    }
  }

  if (chiaviDaPulire.length > 0) {
    form.clearErrors(...(chiaviDaPulire as Array<keyof typeof form.errors>));
    if (Object.keys(aggiornati).length > 0) {
      form.setError(aggiornati as Partial<Record<keyof typeof form.errors, string>>);
    }
  }
}

function invia() {
  form.post(route('import.store'), { forceFormData: true });
}

const etichettaLivello = (chiave: string | null) => ({
  condominio: 'Condominio',
  esercizi: 'Esercizi',
  soggetti: 'Persone',
  unita: 'Unità immobiliari',
  titolarita: 'Chi possiede cosa',
  tabelle: 'Tabelle millesimali',
  saldi: 'Saldi di apertura',
}[chiave ?? ''] ?? chiave);
</script>

<template>
  <Head title="Importa dati" />

  <AppLayout :breadcrumbs="[]" sfondo="grigio">
    <div class="mx-auto w-full max-w-7xl space-y-5 px-4 pt-4 pb-8 sm:px-6 md:pt-6">
      <TestaImportazione titolo="Importa dati" @guida="mostraGuida = true" />

      <Alert v-if="flashMessage" :message="flashMessage.message" :type="flashMessage.type" />

      <!-- Il lavoro a metà viene per primo: è l'unica cosa che nessun altro gli ricorderà -->
      <section v-if="props.interrotte.length > 0" :class="RIQUADRO" data-testid="importazioni-a-meta">
        <div :class="TESTA_RIQUADRO">
          <h2 class="text-sm font-semibold text-foreground">Importazioni ferme a metà</h2>
          <p class="text-xs text-muted-foreground">Riprendi da dove eri, o scartale.</p>
        </div>
        <div
          v-for="b in props.interrotte"
          :key="b.uuid"
          class="flex flex-col gap-3 border-t border-border px-4 py-3 sm:flex-row sm:items-center md:px-5"
          :data-importazione="b.uuid"
        >
          <div class="min-w-0 flex-1">
            <p class="text-[13px] font-semibold break-words text-foreground">{{ comeSiRiconosce(b) }}</p>
            <p class="text-xs leading-snug text-muted-foreground">
              <template v-if="b.iniziata_il">Iniziata il {{ b.iniziata_il }} · </template>{{ b.file }} file<template v-if="b.file_dei_saldi">, saldi da «{{ b.file_dei_saldi }}»</template><template v-if="b.con_scelte"> · con delle scelte già fatte</template><template v-if="b.livello_corrente"> · arrivata a «{{ etichettaLivello(b.livello_corrente) }}»<template v-if="b.posizione">, {{ b.posizione }} livelli su {{ b.livelli_totali }}</template></template>
            </p>

            <!--
              Chi ha già scritto qualcosa deve saperlo prima di premere «Scarta», non dopo: qui
              si chiude la sessione, non si disfa l'importazione.
            -->
            <p v-if="scartando === b.uuid" class="mt-1.5 max-w-2xl text-[13px] leading-snug text-rose-700 dark:text-rose-300">
              <template v-if="b.ha_scritto">
                Scartandola chiudi questa sessione e cancelli i file caricati. Quello che è già entrato in archivio resta: per toglierlo si va nelle schermate del condominio.
              </template>
              <template v-else>
                Scartandola cancelli i file caricati. Niente è ancora entrato in archivio, quindi non si perde altro.
              </template>
            </p>
          </div>
          <div class="flex shrink-0 gap-2">
            <template v-if="scartando === b.uuid">
              <button type="button" :class="PULSANTE_CHIARO" @click="scartando = null">Lascia stare</button>
              <button
                type="button"
                :class="[PULSANTE_CHIARO, 'border-rose-300 text-rose-700 hover:bg-rose-50 dark:border-rose-900 dark:text-rose-300 dark:hover:bg-rose-950/40']"
                :disabled="scarto.processing"
                @click="scarta(b.uuid)"
              >
                Sì, scartala
              </button>
            </template>
            <template v-else>
              <button type="button" :class="PULSANTE_CHIARO" @click="scartando = b.uuid">Scarta</button>
              <Link :href="b.riprendi" :class="PULSANTE_NERO">
                Riprendi <ArrowRight class="size-3.5 shrink-0" aria-hidden="true" />
              </Link>
            </template>
          </div>
        </div>
      </section>

      <section :class="RIQUADRO" data-testid="i-file">
        <StradaImportazione :passo="0" />

        <div class="grid gap-4 border-t border-border px-4 pt-4 pb-5 md:px-5 lg:grid-cols-[minmax(0,1fr)_340px] lg:gap-5">
          <div class="min-w-0 space-y-3">
            <!-- Decisione 1467: la zona intera apre la scelta dei file, senza il pulsante «Scegli i file»: con un clic o un tocco, e con la tastiera (Tab, poi
                 Invio o Spazio). Il campo file sta fuori dalla zona (prima, nascosto, così non aggiunge spazio), e il suo clic non torna alla zona. -->
            <input
              ref="inputFile"
              type="file"
              multiple
              class="hidden"
              :accept="props.formati.map((f) => '.' + f).join(',')"
              data-testid="campo-dei-file"
              @change="suSceltaFile"
            />
            <div
              class="flex cursor-pointer flex-col items-center justify-center rounded-xl border-2 border-dashed px-5 text-center transition-colors focus-visible:border-neutral-950 focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none dark:focus-visible:border-white"
              :class="[
                conFile ? 'py-5' : 'h-full min-h-[240px] py-8',
                trascinando ? 'border-neutral-950 bg-muted dark:border-white' : 'border-neutral-300 bg-muted/30 hover:border-neutral-400 hover:bg-muted/50 dark:border-neutral-700 dark:hover:border-neutral-600',
              ]"
              data-testid="zona-dei-file"
              role="button"
              tabindex="0"
              :aria-label="conFile ? 'Scegli altri file da caricare' : 'Scegli i file da caricare'"
              aria-describedby="formati-dei-file"
              @click="apriLaScelta"
              @keydown.enter.prevent="apriLaScelta"
              @keydown.space.prevent="apriLaScelta"
              @dragover.prevent="trascinando = true"
              @dragleave.prevent="trascinando = false"
              @drop.prevent="suDrop"
            >
              <span v-if="!conFile" class="mb-3 flex size-11 items-center justify-center rounded-xl border border-border bg-card text-foreground shadow-2xs">
                <UploadCloud class="size-5" aria-hidden="true" />
              </span>
              <p class="text-sm font-semibold text-foreground">{{ conFile ? 'Trascina qui altri file' : 'Trascina qui i file del vecchio gestionale' }}</p>
              <p v-if="!conFile" class="mt-0.5 text-[13px] leading-snug text-balance text-muted-foreground">Tutti insieme, in qualsiasi ordine: che cosa c'è in ognuno lo capisco io.</p>
              <p id="formati-dei-file" class="text-xs text-muted-foreground" :class="conFile ? 'mt-0.5' : 'order-last mt-2.5'">{{ props.formati.join(', ').toUpperCase() }} · massimo {{ props.dimensione_massima }} per file</p>
            </div>

            <ul v-if="conFile" class="divide-y divide-border rounded-lg border border-border" data-testid="file-scelti">
              <li v-for="(file, i) in form.file" :key="`${file.name}-${file.size}-${i}`" class="flex items-start gap-2.5 px-3 py-2">
                <FileSpreadsheet
                  class="mt-0.5 size-4 shrink-0"
                  :class="erroreDelFile(i) ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400'"
                  aria-hidden="true"
                />
                <div class="min-w-0 flex-1">
                  <p class="text-[13px] font-medium break-words text-foreground">{{ file.name }}<span class="font-normal text-muted-foreground"> · <span class="whitespace-nowrap tabular-nums">{{ formatBytes(file.size, 0, true) }}</span></span></p>
                  <p v-if="erroreDelFile(i)" class="mt-0.5 text-xs leading-snug text-rose-700 dark:text-rose-300">{{ erroreDelFile(i) }}</p>
                </div>
                <button
                  type="button"
                  class="-my-0.5 inline-flex size-6 shrink-0 cursor-pointer items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                  :aria-label="`Togli ${file.name}`"
                  title="Togli"
                  @click="togli(i)"
                >
                  <X class="size-3.5" aria-hidden="true" />
                </button>
              </li>
            </ul>

            <p v-if="form.errors.file" class="text-xs leading-snug text-rose-700 dark:text-rose-300">{{ form.errors.file }}</p>
          </div>

          <aside class="min-w-0 self-start rounded-lg border border-border" data-testid="le-stampe-di-danea">
            <p class="flex items-center gap-1.5 border-b border-border px-3 py-2 text-xs font-semibold text-foreground"><ListChecks class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" /> Da Danea Domustudio: quattro stampe in Excel</p>
            <ol class="divide-y divide-border">
              <li v-for="(s, i) in STAMPE" :key="s.nome" class="flex gap-2.5 px-3 py-2">
                <span class="mt-px w-3 shrink-0 text-xs font-medium text-muted-foreground tabular-nums">{{ i + 1 }}</span>
                <span class="min-w-0">
                  <span class="block text-[13px] font-medium text-foreground">{{ s.nome }}</span>
                  <span class="block text-xs leading-snug text-muted-foreground">{{ s.porta }}</span>
                </span>
              </li>
            </ol>
          </aside>
        </div>
      </section>

      <section :class="[RIQUADRO, 'px-4 py-4 md:px-5']" data-testid="quale-condominio">
        <div class="grid gap-x-13.5 gap-y-4 md:grid-cols-2">
          <div class="flex items-start gap-3">
            <span class="flex size-9 shrink-0 items-center justify-center rounded-lg border border-border bg-muted/40 text-foreground"><Plus class="size-4" aria-hidden="true" /></span>
            <div class="min-w-0 flex-1">
              <h2 class="text-sm font-semibold text-foreground">Un condominio nuovo</h2>
              <p class="mt-0.5 text-[13px] leading-snug text-muted-foreground">Con le stampe di Danea in Excel o il modello compilato a mano: lo creo io, con il suo esercizio e le date esatte. Se c'è già, te lo chiedo.</p>
            </div>
          </div>
          <div class="flex items-start gap-3">
            <span class="flex size-9 shrink-0 items-center justify-center rounded-lg border border-border bg-muted/40 text-foreground"><Building2 class="size-4" aria-hidden="true" /></span>
            <div class="min-w-0 flex-1">
              <h2 class="text-sm font-semibold text-foreground">Un condominio che hai già</h2>
              <p class="mt-0.5 text-[13px] leading-snug text-muted-foreground">Con il modello compilato a mano: lo riconosco dal codice fiscale o dal nome. O con l'export «Import/Export tramite Excel» di Danea: lì il nome non c'è, quindi lo scegli tu nella verifica, e deve avere un esercizio aperto.</p>
            </div>
          </div>
        </div>
      </section>

      <BarraImportazione>
        <!-- Verificato: `ImportUploadService` salva i file sul disco privato e `scarta` li cancella. -->
        <div class="flex min-w-0 flex-1 items-start gap-2 text-xs leading-snug text-muted-foreground" data-rassicurazioni>
          <Lock class="mt-px size-3.5 shrink-0 text-foreground" aria-hidden="true" />
          <div class="min-w-0 space-y-0.5">
            <p class="font-medium text-foreground">Caricarli non scrive niente: in archivio entra solo ciò che confermi alla fine.</p>
            <p>I file restano su questo server, in una cartella privata, e non vanno da nessun'altra parte. Se scarti un'importazione a metà, vengono cancellati.</p>
          </div>
        </div>
        <button type="button" :class="PULSANTE_NERO" :disabled="!conFile || form.processing" @click="invia">
          <LoaderCircle v-if="form.processing" class="size-3.5 shrink-0 animate-spin" aria-hidden="true" />
          <UploadCloud v-else class="size-3.5 shrink-0" aria-hidden="true" />
          <span class="tabular-nums">{{ testoCarica }}</span>
        </button>
      </BarraImportazione>

      <div class="grid gap-3 md:grid-cols-2" data-testid="altre-strade">
        <!--
          Il file non è un allegato statico: `import.modello` lo genera a ogni richiesta con
          lo stesso servizio che il parser sa rileggere.
        -->
        <div :class="[RIQUADRO, 'flex items-start gap-3 px-4 py-3.5 md:px-5']" data-card="modello">
          <span class="flex size-9 shrink-0 items-center justify-center rounded-lg border border-border bg-muted/40 text-foreground"><PencilRuler class="size-4" aria-hidden="true" /></span>
          <div class="min-w-0 flex-1">
            <h2 class="text-sm font-semibold text-foreground">Compilo a mano</h2>
            <p class="mt-0.5 text-[13px] leading-snug text-muted-foreground">Il vecchio gestionale non esporta: scarichi il modello, lo compili e lo carichi qui sopra.</p>
            <a :href="route('import.modello')" download :class="[PULSANTE_CHIARO, 'mt-2.5']"><Download class="size-3.5 shrink-0" aria-hidden="true" /> Scarica il modello</a>
          </div>
        </div>
        <div :class="[RIQUADRO, 'flex items-start gap-3 px-4 py-3.5 md:px-5']" data-card="da-zero">
          <span class="flex size-9 shrink-0 items-center justify-center rounded-lg border border-border bg-muted/40 text-foreground"><Sparkles class="size-4" aria-hidden="true" /></span>
          <div class="min-w-0 flex-1">
            <h2 class="text-sm font-semibold text-foreground">Parto da zero</h2>
            <p class="mt-0.5 text-[13px] leading-snug text-muted-foreground">Niente da importare: crei il condominio e aggiungi unità e persone dalle sue pagine.</p>
            <Link :href="route('condomini.create')" :class="[PULSANTE_CHIARO, 'mt-2.5']"><Building2 class="size-3.5 shrink-0" aria-hidden="true" /> Crea un condominio</Link>
          </div>
        </div>
      </div>
    </div>

    <ImportGuide v-model:open="mostraGuida" />
  </AppLayout>
</template>
