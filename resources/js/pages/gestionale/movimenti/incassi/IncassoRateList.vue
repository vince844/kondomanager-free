<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">

import { computed, ref } from "vue";
import { Head, router, usePage } from '@inertiajs/vue3';
import GestionaleLayout from '@/layouts/GestionaleLayout.vue';
import RifiutoEsercizioDaAprire from '@/components/gestionale/esercizi/RifiutoEsercizioDaAprire.vue';
import MovimentiLayout from '@/layouts/gestionale/MovimentiLayout.vue';
import DataTable from '@/components/gestionale/movimenti/incassi/DataTable.vue';
import { createColumns } from '@/components/gestionale/movimenti/incassi/columns';
import { usePermission } from "@/composables/permissions";
import PageHeaderGuide from '@/components/PageHeaderGuide.vue';
import { Wallet, Coins, CheckCircle, RotateCcw, AlertTriangle, ChevronDown, Loader2, ExternalLink, X } from 'lucide-vue-next';
import Alert from "@/components/Alert.vue";
import { Button } from '@/components/ui/button';
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/components/ui/collapsible';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useCurrencyFormatter } from '@/composables/useCurrencyFormatter';
import type { Building } from '@/types/buildings';
import type { Esercizio } from "@/types/gestionale/esercizi";
import type { Flash } from '@/types/flash';
import axios from 'axios';
import FinestraRimettiInOrdine from '@/components/gestionale/incassi/FinestraRimettiInOrdine.vue';
import { quantePersone, rigaDelControllo, type PropostaOrdine } from '@/lib/gestionale/incassi/ordineDelleDate';

/** Il rilevamento di `RiallineaCreditiService` (decisioni 75.1 e 76.1, 1.11.0-beta.49). Importi in centesimi. */
interface RiallineamentoCrediti {
  compensazioni: Array<{ scrittura_id: number; protocollo: string | null; data: string | null; quota_id: number; numero_rata: number; persona: string; importo: number }>;
  rate: Array<{ rata_id: number; numero_rata: number; piano: string; azione: 'scrivi' | 'esercizio_chiuso'; persone: Array<{ nome: string; spesa: number; credito: number; ad_personam?: number }> }>;
  da_emettere: Array<{ rata_id: number; numero_rata: number; piano: string; url: string }>;
  restano: Array<{ motivo: string }>;
  // Coda 313: le emissioni con la spesa ad personam addebitata due volte, per rata e unità. Con «scrivi» la conferma chiude
  // l'anticipazione nell'esercizio `nell_esercizio` alla data `data_rettifica`; con «resta» la voce è solo elencata, con il perché.
  // I piani per cui la cifra non si calcola sono solo elencati.
  ad_personam?: Array<{ rata_id: number; numero_rata: number; piano: string; immobile_id: number; unita: string; data: string | null; esercizio: string | null; esercizio_aperto: boolean; importo: number; azione?: 'scrivi' | 'resta'; nell_esercizio?: string | null; data_rettifica?: string | null; motivo?: string | null }>;
  ad_personam_non_calcolabili?: Array<{ piano_id: number; piano: string; motivo: string }>;
}

const props = defineProps<{
  condominio: Building;
  condomini: Building[];
  esercizio: Esercizio;
  esercizi: Esercizio[];
  movimenti: { data: any[], meta: any };
  stats: { totale_incassi: number; incassi_mese: number; stornati: number };
  filters: any;
  riallineamento_crediti?: RiallineamentoCrediti | null;
  /** Se il riquadro si può chiudere (l'impronta delle voci, solo in sola lettura) e se chi guarda l'ha chiuso. */
  riquadro_crediti?: { impronta: string | null; chiuso: boolean } | null;
  /** Coda 1092: le persone con versamenti fuori dall'ordine delle date, con l'impronta dei casi e se chi guarda ha chiuso il riquadro. */
  fuori_ordine?: { casi: PropostaOrdine[]; impronta: string; chiuso: boolean } | null;
}>();

const { generatePath, generateRoute } = usePermission();
const { euro } = useCurrencyFormatter();
const page = usePage<{ flash: { message?: Flash } }>();
const flashMessage = computed(() => page.props.flash?.message);

// ── Crediti da riallineare ──────────────────────────────────────────────────
// La card compare se il rilevamento trova qualcosa da scrivere, una rata da emettere o voci che restano come sono (queste in sola
// lettura, senza il pulsante: rilievo LDA-8 della Fase 1-bis e 76.3 ritoccata); la conferma scrive solo scritture in aggiunta. Le
// rate «emesse» senza righe non le scrive il riallineamento: si emettono dalla pagina del piano (76.1).
const riallineamento = computed(() => props.riallineamento_crediti ?? null);
const rateDaScrivere = computed(() => (riallineamento.value?.rate ?? []).filter((r) => r.azione === 'scrivi'));
const adPersonam = computed(() => riallineamento.value?.ad_personam ?? []);
const adPersonamDaScrivere = computed(() => adPersonam.value.filter((v) => v.azione === 'scrivi'));
const scrittureDaFare = computed(() => (riallineamento.value?.compensazioni.length ?? 0) + rateDaScrivere.value.length + adPersonamDaScrivere.value.length);
const soloLettura = computed(() => scrittureDaFare.value === 0 && (riallineamento.value?.da_emettere.length ?? 0) === 0);
const adPersonamNonCalcolabili = computed(() => riallineamento.value?.ad_personam_non_calcolabili ?? []);
// In sola lettura il paragrafo «Niente da scrivere…» parla delle voci che restano come sono; la spesa ad personam ha il suo.
const restanoDiPrima = computed(() => (riallineamento.value?.restano.length ?? 0) > 0);

/**
 * Le parti della quota rimasta fuori: la spesa, le entrate dell'anno (una spesa negativa, rilievo K2), il credito riportato, e la spesa
 * ad personam che la scrittura chiude sull'unità (l'unica cifra di una quota a zero, Coda 426).
 */
function partiDellaQuota(p: { spesa: number; credito: number; ad_personam?: number }): string {
  const parti: string[] = [];
  if (p.spesa > 0) parti.push(`spesa ${euro(p.spesa)}`);
  if (p.spesa < 0) parti.push(`entrate dell'anno ${euro(-p.spesa)}`);
  if (p.credito > 0) parti.push(`credito riportato ${euro(p.credito)}`);
  if ((p.ad_personam ?? 0) > 0) parti.push(`spesa ad personam ${euro(p.ad_personam ?? 0)} da chiudere sull'unità`);
  return parti.join(' e ');
}

// Rilievo LDA-6: il numero con il singolare e il plurale giusti, e solo i tipi di scrittura che ci sono davvero. Le date
// (1.11.0-beta.50): la competenza è quella della scrittura corretta, la registrazione è il giorno in cui si scrive, ed è quella
// che il libro giornale mostra: chi cerca la rettifica alla data della compensazione non la trova.
const testoConferma = computed(() => {
  const compensazioni = riallineamento.value?.compensazioni.length ?? 0;
  const rate = rateDaScrivere.value.length;
  const chiusure = adPersonamDaScrivere.value.length;
  const tipi: string[] = [];
  if (compensazioni > 0) tipi.push(compensazioni === 1 ? 'la rettifica di una compensazione' : `le rettifiche di ${compensazioni} compensazioni`);
  if (rate > 0) tipi.push(rate === 1 ? 'la quota rimasta fuori da una rata' : `le quote rimaste fuori da ${rate} rate`);
  if (chiusure > 0) tipi.push(chiusure === 1 ? 'la chiusura di una spesa ad personam addebitata due volte' : `la chiusura di ${chiusure} spese ad personam addebitate due volte`);
  const una = scrittureDaFare.value === 1;
  return (una ? 'Verrà scritta nel libro giornale 1 scrittura: ' : `Verranno scritte nel libro giornale ${scrittureDaFare.value} scritture: `)
    + tipi.join(' e ')
    + `. ${una ? 'Prende' : 'Prendono'} la data di competenza e l'esercizio della scrittura che ${una ? 'corregge' : 'correggono'}; `
    + 'la registrazione è di oggi, ed è la data che il libro giornale mostra. Le scritture esistenti non si modificano.'
    + (compensazioni > 0 ? ' La rettifica di una compensazione segue la compensazione: se l\'incasso si storna, si storna con lei.' : '')
    + (adPersonamDaScrivere.value.some((v) => !v.esercizio_aperto)
      ? ' Una spesa ad personam emessa in un esercizio chiuso si chiude nell\'esercizio aperto, con la data di oggi: l\'esercizio chiuso resta com\'è.'
      : '')
    + (chiusure > 0 ? ' La chiusura della spesa ad personam non cambia il debito di nessun condòmino.' : '');
});
/**
 * Decisione 538 (1): le due righe sotto il titolo, al posto del testo lungo (che sta nel dettaglio): che cosa c'è da fare, in parole dell'amministratore.
 */
const sintesiRiallineamento = computed(() => {
  const n = scrittureDaFare.value;
  const daEmettere = riallineamento.value?.da_emettere.length ?? 0;
  const frasi: string[] = [];
  if (n > 0) {
    frasi.push(`${n === 1 ? 'Una scrittura da aggiungere' : `${n} scritture da aggiungere`} nel libro giornale: crediti riportati dagli esercizi precedenti presi dal conto sbagliato o rimasti fuori dall'emissione della loro rata.`);
  }
  if (daEmettere > 0) {
    frasi.push(daEmettere === 1 ? 'Una rata è segnata «emessa» ma non ha scritture.' : `${daEmettere} rate sono segnate «emessa» ma non hanno scritture.`);
  }
  if (n > 0) {
    frasi.push('Le scritture già registrate non si toccano.');
  } else if (daEmettere === 0) {
    frasi.push('Niente da scrivere: nel dettaglio, per ogni voce, il perché e, dove c\'è, la strada.');
  }
  return frasi.join(' ');
});
// In sola lettura il riquadro si può chiudere (Coda 285): per l'utente, finché le voci non cambiano. Chiuso, resta una riga con «Mostra», che lo
// riapre per questa visita: le voci non spariscono (rilievo LDA-8).
const mostratoDiNuovo = ref(false);
const riquadroChiuso = computed(() => soloLettura.value && props.riquadro_crediti?.chiuso === true && !mostratoDiNuovo.value);
const chiudendo = ref(false);
const vociCheRestano = computed(() => (riallineamento.value?.restano.length ?? 0) + adPersonam.value.length + adPersonamNonCalcolabili.value.length);
const chiudiRiquadro = () => {
  router.post(
    route(generateRoute('gestionale.riallinea-crediti.chiudi'), { condominio: props.condominio.id }),
    { impronta: props.riquadro_crediti?.impronta },
    {
      preserveScroll: true,
      onStart: () => { chiudendo.value = true; },
      onSuccess: () => { mostratoDiNuovo.value = false; },
      onFinish: () => { chiudendo.value = false; },
    }
  );
};

// In sola lettura le voci sono tutto ciò che la card ha da dire: l'elenco parte aperto.
const isRiallineamentoListOpen = ref(soloLettura.value);
const isRiallineaModalOpen = ref(false);
const isRiallineaProcessing = ref(false);

const confermaRiallineamento = () => {
  router.post(
    route(generateRoute('gestionale.riallinea-crediti'), { condominio: props.condominio.id }),
    {},
    {
      preserveScroll: true,
      onStart: () => { isRiallineaProcessing.value = true; },
      onFinish: () => {
        isRiallineaProcessing.value = false;
        isRiallineaModalOpen.value = false;
      },
    }
  );
};

// ── Versamenti fuori dall'ordine delle date (Coda 1092, decisione 1377 (4), bozza del 13/12/2026, sezione 4) ─────────────────────────────
// Il riquadro legge e non scrive; si rimette in ordine una persona alla volta, con la finestra, che rilegge la proposta quando si apre (con la cifra degli
// interessi) e la manda con la sua impronta. Chiuso, torna quando i casi cambiano; per questa visita «Mostra» lo riapre.
const fuoriOrdine = computed(() => props.fuori_ordine ?? null);
const ordineMostratoDiNuovo = ref(false);
const ordineChiuso = computed(() => fuoriOrdine.value?.chiuso === true && !ordineMostratoDiNuovo.value);
const chiudendoOrdine = ref(false);
const chiudiOrdine = () => {
  router.post(route(generateRoute('gestionale.movimenti-rate.rimetti-in-ordine.chiudi'), { condominio: props.condominio.id }), { impronta: fuoriOrdine.value?.impronta }, {
    preserveScroll: true,
    onStart: () => { chiudendoOrdine.value = true; },
    onSuccess: () => { ordineMostratoDiNuovo.value = false; },
    onFinish: () => { chiudendoOrdine.value = false; },
  });
};
const finestraOrdine = ref(false);
const propostaOrdine = ref<PropostaOrdine | null>(null);
const ordineInLettura = ref(false);
const erroreOrdine = ref<string | null>(null);
const inviandoOrdine = ref(false);
let letturaOrdine = 0;
const apriOrdine = async (personaId: number) => {
  const mia = ++letturaOrdine;
  finestraOrdine.value = true;
  propostaOrdine.value = null;
  erroreOrdine.value = null;
  ordineInLettura.value = true;
  try {
    const r = await axios.get(route(generateRoute('gestionale.movimenti-rate.rimetti-in-ordine.anteprima'), { condominio: props.condominio.id, anagrafica_id: personaId }), { timeout: 30000 });
    if (mia === letturaOrdine) propostaOrdine.value = r.data as PropostaOrdine;
  } catch {
    if (mia === letturaOrdine) erroreOrdine.value = 'Non riesco a leggere che cosa si rimette in ordine: chiudi la finestra e riprova.';
  } finally {
    if (mia === letturaOrdine) ordineInLettura.value = false;
  }
};
const confermaOrdine = () => {
  const p = propostaOrdine.value;
  if (!p || inviandoOrdine.value) return;
  router.post(route(generateRoute('gestionale.movimenti-rate.rimetti-in-ordine'), { condominio: props.condominio.id }), { anagrafica_id: p.persona.id, impronta: p.impronta }, {
    preserveScroll: true,
    onStart: () => { inviandoOrdine.value = true; erroreOrdine.value = null; },
    onSuccess: () => {
      // Il rifiuto (la proposta cambiata nel frattempo) arriva come messaggio della pagina: la finestra si chiude e il messaggio resta sopra l'elenco.
      finestraOrdine.value = false;
    },
    onError: (errori: Record<string, string>) => { erroreOrdine.value = Object.values(errori)[0] ?? 'Niente è stato rimesso in ordine.'; },
    onFinish: () => { inviandoOrdine.value = false; },
  });
};

const headerBreadcrumbs = computed(() => [
  { title: 'Gestionale', href: generatePath('gestionale/:condominio', { condominio: props.condominio.id }) },
  { title: 'Movimenti' },
  { title: 'Incassi Rate' }
]);

const pageGuides = [
  {
    title: 'Registrazione Rapida',
    description: 'Registra gli incassi delle rate ordinarie e straordinarie. Il sistema calcola in automatico il residuo da saldare per ogni condòmino.',
    icon: Wallet,
    colorVariant: 'blue' as const
  },
  {
    title: 'Pagamenti Parziali',
    description: 'Puoi registrare tranquillamente incassi parziali. Il residuo resta aperto: lo ritrovi fra le rate in scadenza e, dopo la scadenza, fra le rate scadute.',
    icon: Coins,
    colorVariant: 'amber' as const
  },
  {
    title: 'Saldare i Pregressi',
    description: 'Utilizza l\'interfaccia per intercettare e saldare velocemente la quota relativa al "Saldo Iniziale" (il debito dell\'anno precedente).',
    icon: CheckCircle,
    colorVariant: 'emerald' as const
  }
];
</script>

<template>
  <Head title="Elenco Incassi" />

  <GestionaleLayout>
    <div class="px-6 py-8 space-y-3">

      <PageHeaderGuide
        page-title="Incassi pagamenti rate"
        page-subtitle="Registra i pagamenti dei condòmini. Tieni traccia delle rate versate, gestisci i pagamenti parziali e monitora la liquidità in entrata."
        :guides="pageGuides"
        :breadcrumbs="(headerBreadcrumbs as any)"
        :condominio="(props.condominio as any)"
        :condomini="(props.condomini as any)"
        :esercizio="props.esercizio"
        :esercizi="props.esercizi"
      />

      <div class="w-full">
        <section class="w-full space-y-4">
          <MovimentiLayout>

            <!-- ─── STATS ──────────────────────────────────────────── -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">

              <!-- Card: Totale Incassi (statica) -->
              <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl p-4 shadow-sm flex items-center gap-4">
                <div class="bg-blue-100 dark:bg-blue-900/40 p-2.5 rounded-lg border border-blue-200 dark:border-blue-900/60">
                  <Wallet class="w-5 h-5 text-blue-600 dark:text-blue-400" />
                </div>
                <div>
                  <p class="text-xs text-slate-500 dark:text-slate-400 font-medium uppercase tracking-wider">Totale Incassi</p>
                  <p class="text-2xl font-black text-slate-900 dark:text-slate-100">{{ stats.totale_incassi }}</p>
                </div>
              </div>

              <!-- Card: Incassi Questo Mese (statica) -->
              <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl p-4 shadow-sm flex items-center gap-4">
                <div class="bg-emerald-100 dark:bg-emerald-900/40 p-2.5 rounded-lg border border-emerald-200 dark:border-emerald-900/60">
                  <CheckCircle class="w-5 h-5 text-emerald-600 dark:text-emerald-400" />
                </div>
                <div>
                  <p class="text-xs text-slate-500 dark:text-slate-400 font-medium uppercase tracking-wider">Incassi Questo Mese</p>
                  <p class="text-2xl font-black text-slate-900 dark:text-slate-100">{{ stats.incassi_mese }}</p>
                </div>
              </div>

              <!-- Card: Stornati (toggle filtro) -->
              <button
                @click="router.visit(route(generateRoute('gestionale.movimenti-rate.index'), { condominio: props.condominio.id, stato: filters.stato === 'annullata' ? undefined : 'annullata' }), { preserveState: true })"
                class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl p-4 shadow-sm flex items-center gap-4 transition-all text-left outline-none hover:opacity-100 hover:border-rose-300 hover:ring-2 hover:ring-rose-100 cursor-pointer"
                :class="filters.stato === 'annullata' ? 'ring-2 ring-rose-500 border-rose-500 opacity-100' : 'opacity-80'"
              >
                <div class="bg-slate-100 dark:bg-slate-800 p-2.5 rounded-lg border border-slate-200 dark:border-slate-700" :class="stats.stornati > 0 || filters.stato === 'annullata' ? 'bg-rose-50 dark:bg-rose-950/30 border-rose-100 dark:border-rose-900/60' : ''">
                  <RotateCcw class="w-5 h-5 text-slate-500 dark:text-slate-400" :class="stats.stornati > 0 || filters.stato === 'annullata' ? 'text-rose-600 dark:text-rose-400' : ''" />
                </div>
                <div class="flex-1 min-w-0">
                  <div class="flex items-center gap-2 flex-wrap">
                    <p class="text-xs text-slate-500 dark:text-slate-400 font-medium uppercase tracking-wider">Stornati</p>
                  </div>
                  <p class="text-2xl font-black text-slate-900 dark:text-slate-100" :class="stats.stornati > 0 || filters.stato === 'annullata' ? 'text-rose-700 dark:text-rose-300' : ''">
                    {{ stats.stornati }}
                  </p>
                </div>
              </button>

            </div>
            <!-- ─────────────────────────────────────────────────────── -->

            <div v-if="flashMessage" class="mb-3">
              <Alert :message="flashMessage.message" :type="flashMessage.type" />
            </div>
            <!-- Il ritorno dopo l'apertura, da uno storno di questo elenco: la riga verde del riquadro comune (il flash `esercizio_aperto`). -->
            <RifiutoEsercizioDaAprire class="mb-3" :condominio-id="props.condominio.id" />

            <!-- Il riquadro «Crediti da riallineare» (1.11.0-beta.49), come nella bozza della decisione 538: l'icona piccola senza scatola, il titolo e due
                 righe; «Mostra il dettaglio» e «Scrivi le correzioni» insieme a destra; il testo lungo dentro il dettaglio. -->
            <div v-if="riallineamento && riquadroChiuso" data-testid="riquadro-riallineamento-chiuso"
              class="mb-6 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-amber-200 bg-amber-50 px-4 py-2.5 text-xs text-amber-900 dark:border-amber-800/60 dark:bg-amber-950/30 dark:text-amber-100">
              <p class="flex min-w-0 items-start gap-1.5">
                <AlertTriangle class="mt-px h-3.5 w-3.5 shrink-0 text-amber-600 dark:text-amber-400" />
                <span>Crediti da riallineare: {{ vociCheRestano === 1 ? '1 voce che resta com\'è' : `${vociCheRestano} voci che restano come sono` }}. Chiuso da te.</span>
              </p>
              <button type="button" class="font-semibold underline underline-offset-2" @click="mostratoDiNuovo = true">Mostra</button>
            </div>

            <Collapsible v-else-if="riallineamento" v-model:open="isRiallineamentoListOpen" data-testid="riquadro-riallineamento"
              class="mb-6 rounded-xl border border-amber-200 bg-amber-50 p-4 dark:border-amber-800/60 dark:bg-amber-950/30">
              <!-- Su un telefono i pulsanti vanno sotto il testo, insieme: accanto lo schiacciavano in una colonna di poche parole. -->
              <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                <div class="flex min-w-0 items-start gap-2">
                  <AlertTriangle class="mt-0.5 h-4 w-4 shrink-0 text-amber-600 dark:text-amber-400" />
                  <div class="min-w-0">
                    <h3 class="text-sm font-semibold text-amber-900 dark:text-amber-100">Crediti da riallineare</h3>
                    <p data-testid="riallineamento-sintesi" class="mt-0.5 text-sm leading-snug text-amber-800 dark:text-amber-200">{{ sintesiRiallineamento }}</p>
                  </div>
                </div>
                <div class="flex shrink-0 flex-wrap items-center gap-2">
                  <Button
                    v-if="soloLettura && riquadro_crediti?.impronta"
                    type="button" variant="outline" size="sm"
                    :disabled="chiudendo"
                    @click="chiudiRiquadro"
                    title="Si chiude solo per te, e torna da solo quando le voci cambiano."
                    class="h-8 border-amber-300 bg-white text-xs text-amber-900 hover:bg-amber-100 dark:border-amber-700 dark:bg-transparent dark:text-amber-100 dark:hover:bg-amber-900/40"
                  >
                    <X class="mr-1 h-3.5 w-3.5" />
                    Chiudi
                  </Button>
                  <CollapsibleTrigger as-child>
                    <Button type="button" variant="outline" size="sm"
                      class="h-8 border-amber-300 bg-white text-xs text-amber-900 hover:bg-amber-100 dark:border-amber-700 dark:bg-transparent dark:text-amber-100 dark:hover:bg-amber-900/40">
                      <ChevronDown class="mr-1 h-3.5 w-3.5 transition-transform" :class="{ 'rotate-180': isRiallineamentoListOpen }" />
                      {{ isRiallineamentoListOpen ? 'Nascondi il dettaglio' : 'Mostra il dettaglio' }}
                    </Button>
                  </CollapsibleTrigger>
                  <Button
                    v-if="scrittureDaFare > 0"
                    type="button"
                    size="sm"
                    @click="isRiallineaModalOpen = true"
                    class="h-8 text-xs bg-amber-600 hover:bg-amber-700 text-white"
                  >
                    Scrivi le correzioni
                  </Button>
                </div>
              </div>

              <CollapsibleContent>
                <div class="mt-3 space-y-2 border-t border-amber-200 pt-3 dark:border-amber-800/60">
                  <p v-if="!soloLettura" class="text-xs text-amber-800 leading-relaxed dark:text-amber-200">
                    Alcuni crediti riportati da esercizi precedenti sono stati prelevati da «Crediti verso condomini» invece che da
                    «Passate gestioni», o sono rimasti fuori dall'emissione della loro rata (lo facevano le versioni fino alla 1.10).
                    Il riallineamento aggiunge le scritture che mancano: quelle già registrate non si toccano.
                  </p>
                  <p v-else-if="restanoDiPrima" class="text-xs text-amber-800 leading-relaxed dark:text-amber-200">
                    Niente da scrivere: il riallineamento lascia queste voci come sono. Qui sotto, per ognuna, il perché e,
                    dove c'è, la strada.
                  </p>
                  <!-- Coda 313: le emissioni con la spesa ad personam addebitata due volte; la conferma le chiude, salvo quelle che restano
                       (un esercizio chiuso senza un esercizio aperto alla data di oggi). La frase del doppio solo dove c'è una cifra: per i
                       piani da controllare a mano il programma il doppio non l'ha misurato. -->
                  <p v-if="adPersonam.length > 0" data-testid="riallineamento-ad-personam" class="text-xs text-amber-800 leading-relaxed dark:text-amber-200">
                    Spesa ad personam addebitata due volte: la fattura l'ha già scritta su «Crediti verso condomini» con l'unità, e
                    l'emissione della rata l'ha scritta di nuovo, contandola anche fra le entrate di «Gestione rate». Le rate dei
                    condòmini sono giuste: nessuno deve pagare di più. Sono più alti, della stessa cifra, i crediti verso condomini e il
                    risultato di gestione dell'esercizio dell'emissione. Il riallineamento la corregge con una scrittura in aggiunta:
                    toglie la cifra da «Gestione rate» e chiude l'anticipazione sull'unità, senza cambiare il debito di nessuno.
                  </p>
                  <p v-else-if="adPersonamNonCalcolabili.length > 0" data-testid="riallineamento-ad-personam-da-controllare" class="text-xs text-amber-800 leading-relaxed dark:text-amber-200">
                    Spesa ad personam da controllare: per i piani elencati nel dettaglio il programma non sa calcolare se le emissioni
                    delle rate l'hanno addebitata due volte. Il riallineamento non li tocca: qui sono solo elencati, con il perché.
                  </p>

                  <ul class="space-y-1">
                    <li
                      v-for="c in riallineamento.compensazioni"
                      :key="`c-${c.scrittura_id}-${c.quota_id}`"
                      class="bg-white/60 border border-amber-100 rounded-md px-3 py-1.5 text-xs text-amber-800 dark:bg-slate-900/40 dark:border-amber-900/40 dark:text-amber-200"
                    >
                      Compensazione prot. {{ c.protocollo ?? '—' }} del {{ c.data ?? '—' }}, {{ c.persona }}, rata {{ c.numero_rata }}:
                      <strong>{{ euro(c.importo) }}</strong> si spostano da «Crediti verso condomini» a «Passate gestioni».
                    </li>
                    <li
                      v-for="r in rateDaScrivere"
                      :key="`r-${r.rata_id}`"
                      class="bg-white/60 border border-amber-100 rounded-md px-3 py-1.5 text-xs text-amber-800 dark:bg-slate-900/40 dark:border-amber-900/40 dark:text-amber-200"
                    >
                      Rata {{ r.numero_rata }} ({{ r.piano }}), quota rimasta fuori dall'emissione:
                      <span v-for="(p, i) in r.persone" :key="i">
                        {{ i > 0 ? '; ' : '' }}{{ p.nome }}, {{ partiDellaQuota(p) }}
                      </span>.
                    </li>
                    <li
                      v-for="r in riallineamento.da_emettere"
                      :key="`e-${r.rata_id}`"
                      class="bg-white/60 border border-amber-100 rounded-md px-3 py-1.5 text-xs text-amber-800 dark:bg-slate-900/40 dark:border-amber-900/40 dark:text-amber-200"
                    >
                      Rata {{ r.numero_rata }} ({{ r.piano }}): è segnata «emessa» ma non ha scritture. Si emette dalla pagina del piano,
                      con la data e l'avviso che scegli tu:
                      <a :href="r.url" class="inline-flex items-center gap-1 font-semibold underline underline-offset-2">apri il piano <ExternalLink class="w-3 h-3" /></a>
                    </li>
                    <li
                      v-for="(r, i) in riallineamento.restano"
                      :key="`x-${i}`"
                      class="bg-white/40 border border-amber-100 rounded-md px-3 py-1.5 text-xs text-amber-700 dark:bg-slate-900/40 dark:border-amber-900/40 dark:text-amber-200"
                    >
                      Resta com'è: {{ r.motivo }}.
                    </li>
                    <li
                      v-for="v in adPersonam"
                      :key="`p-${v.rata_id}-${v.immobile_id}`"
                      class="bg-white/40 border border-amber-100 rounded-md px-3 py-1.5 text-xs text-amber-700 dark:bg-slate-900/40 dark:border-amber-900/40 dark:text-amber-200"
                    >
                      Rata {{ v.numero_rata }} ({{ v.piano }}), {{ v.unita }}, emessa il {{ v.data ?? '—' }}:
                      <strong>{{ euro(v.importo) }}</strong> di spesa ad personam addebitati due volte<template v-if="!v.esercizio_aperto"> (esercizio «{{ v.esercizio }}», chiuso)</template>.
                      <template v-if="v.azione === 'scrivi'"> Si chiude nell'esercizio «{{ v.nell_esercizio }}» il {{ v.data_rettifica }}: DARE «Gestione rate», AVERE «Crediti verso condomini» di {{ v.unita }}.</template>
                      <template v-else-if="v.motivo"> Resta com'è: {{ v.motivo }}.</template>
                    </li>
                    <li
                      v-for="p in adPersonamNonCalcolabili"
                      :key="`n-${p.piano_id}`"
                      class="bg-white/40 border border-amber-100 rounded-md px-3 py-1.5 text-xs text-amber-700 dark:bg-slate-900/40 dark:border-amber-900/40 dark:text-amber-200"
                    >
                      Da controllare a mano: {{ p.motivo }}.
                    </li>
                  </ul>
                </div>
              </CollapsibleContent>
            </Collapsible>

            <!-- Coda 1092: «Versamenti fuori dall'ordine delle date», come «Crediti da riallineare» (bozza del 13/12/2026, sezione 4). -->
            <div v-if="fuoriOrdine && ordineChiuso" data-testid="riquadro-ordine-date-chiuso"
              class="mb-6 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-amber-200 bg-amber-50 px-4 py-2.5 text-xs text-amber-900 dark:border-amber-800/60 dark:bg-amber-950/30 dark:text-amber-100">
              <p class="flex min-w-0 items-start gap-1.5">
                <AlertTriangle class="mt-px h-3.5 w-3.5 shrink-0 text-amber-600 dark:text-amber-400" />
                <span>Versamenti fuori dall'ordine delle date: {{ quantePersone(fuoriOrdine.casi.length) }}. Chiuso da te.</span>
              </p>
              <button type="button" class="font-semibold underline underline-offset-2" @click="ordineMostratoDiNuovo = true">Mostra</button>
            </div>
            <div v-else-if="fuoriOrdine" data-testid="riquadro-ordine-date" class="mb-6 rounded-xl border border-amber-200 bg-amber-50 dark:border-amber-800/60 dark:bg-amber-950/30">
              <div class="flex items-start gap-2 p-4">
                <AlertTriangle class="mt-0.5 h-4 w-4 shrink-0 text-amber-600 dark:text-amber-400" />
                <div class="min-w-0">
                  <h3 class="flex flex-wrap items-center gap-2 text-sm font-semibold text-amber-900 dark:text-amber-100">
                    Versamenti fuori dall'ordine delle date
                    <span class="rounded-md border border-amber-300 bg-white px-1.5 py-0.5 text-[11px] font-medium text-amber-900 dark:border-amber-700 dark:bg-transparent dark:text-amber-100">{{ quantePersone(fuoriOrdine.casi.length) }}</span>
                  </h3>
                  <p class="mt-0.5 text-sm leading-snug text-amber-800 dark:text-amber-200">Versamenti registrati dopo altri con una data più tarda: stanno su rate più nuove di quelle che pagavano il giorno del versamento. Gli interessi di mora li contano così.</p>
                </div>
              </div>
              <div v-for="caso in fuoriOrdine.casi" :key="caso.persona.id" class="flex flex-col gap-2 border-t border-amber-200 px-4 py-2.5 sm:flex-row sm:items-center sm:justify-between dark:border-amber-800/60" data-testid="ordine-date-persona">
                <p class="min-w-0 text-xs">
                  <span class="block font-semibold text-amber-900 dark:text-amber-100">{{ caso.persona.nome }}</span>
                  <span class="block text-amber-800 dark:text-amber-200">{{ rigaDelControllo(caso, euro) }}</span>
                </p>
                <Button type="button" variant="outline" size="sm" class="h-[30px] shrink-0 border-amber-300 bg-white text-xs text-amber-900 hover:bg-amber-100 dark:border-amber-700 dark:bg-transparent dark:text-amber-100 dark:hover:bg-amber-900/40"
                  :data-testid="`rimetti-in-ordine-${caso.persona.id}`" @click="apriOrdine(caso.persona.id)">Rimetti in ordine</Button>
              </div>
              <div class="flex flex-wrap items-center gap-2 border-t border-amber-200 px-4 py-2.5 text-xs text-amber-800 dark:border-amber-800/60 dark:text-amber-200">
                <Button type="button" variant="outline" size="sm" :disabled="chiudendoOrdine" data-testid="chiudi-ordine-date" @click="chiudiOrdine"
                  class="h-[30px] border-amber-300 bg-white text-xs text-amber-900 hover:bg-amber-100 dark:border-amber-700 dark:bg-transparent dark:text-amber-100 dark:hover:bg-amber-900/40">
                  <X class="mr-1 h-3.5 w-3.5" />Chiudi
                </Button>
                <span>Torna se i casi cambiano.</span>
              </div>
            </div>

            <div>
              <DataTable
                :columns="createColumns(props.condominio.id)"
                :data="props.movimenti.data"
                :meta="props.movimenti.meta || props.movimenti"
                :condominio="props.condominio"
              />
            </div>

          </MovimentiLayout>
        </section>
      </div>

    </div>

    <!-- Conferma del riallineamento dei crediti -->
    <Dialog v-model:open="isRiallineaModalOpen">
      <DialogContent class="sm:max-w-[460px]">
        <DialogHeader>
          <DialogTitle class="flex items-center gap-2 text-amber-600 dark:text-amber-400">
            <AlertTriangle class="w-5 h-5" />
            Riallinea i crediti
          </DialogTitle>
          <DialogDescription>
            {{ testoConferma }}
          </DialogDescription>
        </DialogHeader>

        <DialogFooter>
          <Button variant="outline" @click="isRiallineaModalOpen = false" :disabled="isRiallineaProcessing">
            Annulla
          </Button>
          <Button
            class="bg-amber-600 hover:bg-amber-700 text-white"
            @click="confermaRiallineamento"
            :disabled="isRiallineaProcessing"
          >
            <Loader2 v-if="isRiallineaProcessing" class="w-4 h-4 mr-2 animate-spin" />
            Conferma
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>

    <FinestraRimettiInOrdine v-model:open="finestraOrdine" :proposta="propostaOrdine" :in-lettura="ordineInLettura" :errore="erroreOrdine" :inviando="inviandoOrdine" @conferma="confermaOrdine" />
  </GestionaleLayout>
</template>
