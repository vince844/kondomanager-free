<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">

import { computed, nextTick, onMounted, ref } from "vue";
import { Head, Link } from '@inertiajs/vue3';
import GestionaleLayout from '@/layouts/GestionaleLayout.vue';
import StrutturaLayout from '@/layouts/gestionale/StrutturaLayout.vue';
import { usePermission } from "@/composables/permissions";
import PageHeaderGuide from '@/components/PageHeaderGuide.vue';
import SaldiGuide from '@/components/guides/SaldiGuide.vue';
import SaldiDetailPanel from '@/components/gestionale/saldi/SaldiDetailPanel.vue';
import DichiaraOrigineDialog, { type SaldoDaDichiarare } from '@/components/gestionale/saldi/DichiaraOrigineDialog.vue';
import { saldiDellaPersonaSenzaData } from '@/lib/gestionale/saldi/origineDaDichiarare';
import { Coins, Lock, Search, Building2, Users, ChevronLeft, FileSearch } from 'lucide-vue-next';
import type { Building } from '@/types/buildings';
import type { ImmobileConSaldi } from '@/types/gestionale/saldi';
import { fraseDeiSaldiLiberi } from '@/lib/gestionale/saldi/saldiLiberi';
import { riquadroDelleGestioni } from '@/lib/gestionale/saldi/riquadroDelleGestioni';
import SaldiDaIncassareCassetto from '@/components/gestionale/saldi/SaldiDaIncassareCassetto.vue';

const props = defineProps<{
  condominio: Building;
  condomini: Building[];
  esercizio: any;
  immobili: ImmobileConSaldi[];
  gestioni: any[];
  esercizi?: Array<{ id: number; nome: string }>;
  frase_origine?: string;
  // Per gestione, i saldi non a zero che nessun piano tiene (`SaldoInizialeController::saldiIncassabili`), in centesimi. Quelli di un esercizio
  // diverso da quello della pagina stanno anche in `altri_esercizi`.
  saldi_incassabili?: Array<{
    gestione_id: number; gestione: string; numero: number; totale: number;
    altri_esercizi?: Array<{ esercizio: string; numero: number; totale: number }>;
  }>;
  // Coda 1045: gli stessi saldi liberi divisi in debiti (da incassare) e crediti (li scala il prossimo piano della gestione che applica i saldi), in centesimi.
  saldi_incassabili_per_segno?: Array<{ gestione_id: number; numero_debiti: number; totale_debiti: number; numero_crediti: number; totale_crediti: number }>;
  // Per gestione, i saldi col lucchetto che nessun piano rate tiene (`SaldoInizialeController::saldiColLucchettoSenzaPiano`), con le unità.
  saldi_col_lucchetto_senza_piano?: Array<{
    gestione_id: number; gestione: string; numero: number; totale: number; unita: Array<{ immobile_id: number; nome: string }>;
  }>;
  // Decisione 1105 (S02): l'in corso e i terminati, se ce n'è uno; la pagina mostra quello scelto. Nel terminato i saldi si correggono e non si aggiungono.
  esercizi_della_pagina?: Array<{ id: number; nome: string; stato: string; scelto: boolean }>;
  terminato?: boolean;
  frase_del_terminato?: string | null;
}>();

// Dall'in corso al terminato e ritorno: la stessa pagina con l'esercizio nell'indirizzo (l'in corso senza).
const versoLEsercizio = (e: { id: number; stato: string }) => route(generateRoute('gestionale.saldi.index'), {
  condominio: props.condominio.id, ...(e.stato === 'in corso' ? {} : { esercizio: e.id }),
});

// «Rendi incassabili questi saldi»: un saldo si incassa solo dentro una rata. Il pulsante apre la creazione del piano già compilata.
const euro = (cents: number) => `€ ${(cents / 100).toLocaleString('it-IT', { minimumFractionDigits: 2, maximumFractionDigits: 2, useGrouping: 'always' } as Intl.NumberFormatOptions)}`;
// Coda 1045: i debiti e i crediti separati. Senza la divisione dal server (una pagina di prima) il totale conta come debito se è a debito, e come credito
// se è a credito: mai «€ -20,00 da incassare», e nel riquadro che somma le gestioni un credito non si scala dal debito di un'altra (scettico della Coda 1104).
const segnoDelLibero = (libero: { gestione_id: number; numero: number; totale: number }) => props.saldi_incassabili_per_segno?.find((x) => x.gestione_id === libero.gestione_id)
  ?? (libero.totale < 0
    ? { gestione_id: libero.gestione_id, numero_debiti: 0, totale_debiti: 0, numero_crediti: libero.numero, totale_crediti: -libero.totale }
    : { gestione_id: libero.gestione_id, numero_debiti: libero.numero, totale_debiti: libero.totale, numero_crediti: 0, totale_crediti: 0 });
const fraseDelLibero = (libero: { gestione_id: number; numero: number; totale: number }) => fraseDeiSaldiLiberi(segnoDelLibero(libero), euro);
const versoIlPiano = (gestioneId: number) => route(generateRoute('gestionale.esercizi.piani-rate.create'), {
  condominio: props.condominio.id, esercizio: props.esercizio?.id, origine: 'saldi', gestione_id: gestioneId,
});
// Un totale a credito si scrive «€ 12,00 a credito», senza il meno (Coda 1045).
const euroConSegno = (cents: number) => (cents < 0 ? `${euro(-cents)} a credito` : euro(cents));
// «Esercizio 2027» si legge «2027»: «dell'esercizio 2027», non «dell'esercizio Esercizio 2027».
const nomeEsercizio = (nome: string) => nome.replace(/^esercizio\s+/i, '');
// «di cui 1 saldo, € 50,00, dell'esercizio 2027: …»: la riga dei saldi di un altro esercizio, nel riquadro di una gestione e nel cassetto.
const fraseAltroEsercizio = (altro: { esercizio: string; numero: number; totale: number }) => ({
  prima: `di cui ${altro.numero === 1 ? '1 saldo' : `${altro.numero} saldi`},`,
  cifra: euroConSegno(altro.totale),
  dopo: `, dell'esercizio ${nomeEsercizio(altro.esercizio)}: nella creazione del piano ${altro.numero === 1 ? 'è a parte, e il piano lo prende se resta spuntato' : 'sono a parte, e il piano li prende se restano spuntati'}.`,
});
// Un credito si scrive «a credito», senza il meno: nessuna rata lo chiede, lo scala.
const lucchetto = (s: { numero: number; totale: number; unita: unknown[] }) => {
  const uno = s.numero === 1;
  return {
    testata: `${uno ? '1 saldo' : `${s.numero} saldi`} col lucchetto, ${s.totale < 0 ? `${euro(-s.totale)} a credito` : euro(s.totale)}, che nessun piano rate tiene`,
    nessunaRata: `Nessuna rata ${uno ? 'lo' : 'li'} ${s.totale < 0 ? 'scala' : 'chiede'}.`,
    comeSiRiapre: `${uno ? 'Si riapre' : 'Si riaprono'} ${s.unita.length === 1 ? 'dall\'unità' : 'dalle unità'}, dal lucchetto:`,
  };
};

// Coda 1104, decisione 1409: da due gestioni in su un riquadro solo, che somma, e le gestioni nel cassetto; con una gestione sola i riquadri di oggi.
const riquadro = computed(() => riquadroDelleGestioni(
  (props.saldi_incassabili ?? []).map(segnoDelLibero),
  props.saldi_col_lucchetto_senza_piano ?? [],
  euro,
));
const cassettoAperto = ref(false);
// Le gestioni con soli crediti, che non hanno niente da rendere incassabile né il pulsante, in fondo al gruppo (scettico della Coda 1104).
const righeDelCassetto = computed(() => (props.saldi_incassabili ?? []).map((libero) => {
  const frase = fraseDelLibero(libero);
  return {
    gestione_id: libero.gestione_id, gestione: libero.gestione, principale: frase.principale, crediti: frase.crediti,
    altri: (libero.altri_esercizi ?? []).map(fraseAltroEsercizio), href: frase.conPulsante ? versoIlPiano(libero.gestione_id) : null,
  };
}).sort((a, b) => Number(a.href === null) - Number(b.href === null)));
const lucchettiDelCassetto = computed(() => (props.saldi_col_lucchetto_senza_piano ?? []).map((chiuso) => ({
  gestione_id: chiuso.gestione_id, gestione: chiuso.gestione, testata: lucchetto(chiuso).testata,
  resto: `${lucchetto(chiuso).nessunaRata} ${lucchetto(chiuso).comeSiRiapre}`, unita: chiuso.unita,
})));
const rimandoDelCassetto = computed(() => ((props.saldi_incassabili ?? []).some((l) => fraseDelLibero(l).conPulsante) ? 'Un saldo si incassa solo dentro una rata.' : null));
const sottotitoloDelCassetto = computed(() => `${props.esercizio?.nome ?? 'Esercizio'} · ${riquadro.value.gestioni} gestioni`);

// «Dichiara l'origine» del pregresso, per un saldo o in blocco: i saldi a debito dei condòmini, di tutte le unità.
const origineAperta = ref(false);
const originePartenza = ref<number[]>([]);
const saldiDaDichiarare = computed<SaldoDaDichiarare[]>(() => props.immobili.flatMap((i) => (i.saldi ?? [])
  .filter((s: any) => (s.saldo_iniziale ?? 0) > 0 && !s.fornitore_id && !s.chiusura_id)
  .map((s: any) => ({
    id: s.id,
    etichetta: [i.nome, s.anagrafica?.nome ?? 'intera unità', s.gestione?.nome].filter(Boolean).join(' · '),
    importo: s.saldo_iniziale,
    origine_dichiarata: s.origine_dichiarata ?? null,
    esercizio_origine_id: s.esercizio_origine_id ?? null,
  }))));
const apriOrigine = (partenza: number[] = []) => { originePartenza.value = partenza; origineAperta.value = true; };
// Dall'elenco delle rate scadute («dichiarala dai saldi») e dal riquadro dei sei mesi («Dichiara l'origine»), `origine_di` nell'indirizzo: la finestra si
// apre con i saldi di quella persona che non danno la data dei sei mesi (senza l'origine, o con l'origine «prima del primo esercizio»).
onMounted(() => {
  const persona = Number(new URLSearchParams(window.location.search).get('origine_di'));
  const suoi = saldiDellaPersonaSenzaData(props.immobili, persona);
  if (suoi.length) {
    apriOrigine(suoi);
  }
});

const { generatePath, generateRoute } = usePermission();

// ── State ──────────────────────────────────────────────────────────────────
const selectedId = ref<number | null>(null);
const search = ref('');
const showGuide = ref(false);

// Sotto i 768 px la lista si nasconde quando si apre un'unità: al ritorno riparte dove era, non dall'inizio (con decine di unità
// andava riscorsa ogni volta).
const lista = ref<HTMLElement | null>(null);
let posizioneLista = 0;
const apri = (id: number) => {
  posizioneLista = lista.value?.scrollTop ?? 0;
  selectedId.value = id;
};
// Dal riquadro dei lucchetti l'unità si apre nel pannello, che sta sotto: la pagina ci scende.
const pannello = ref<HTMLElement | null>(null);
const apriDalRiquadro = async (id: number) => {
  apri(id);
  await nextTick();
  pannello.value?.scrollIntoView?.({ behavior: 'smooth', block: 'nearest' });
};
// Dal cassetto il nome di un'unità chiude il cassetto e apre l'unità nella pagina.
const apriDalCassetto = async (id: number) => {
  cassettoAperto.value = false;
  await nextTick();
  await apriDalRiquadro(id);
};
const tornaAllElenco = async () => {
  selectedId.value = null;
  await nextTick();
  if (lista.value) lista.value.scrollTop = posizioneLista;
};

const selectedImmobile = computed(() =>
  props.immobili.find(i => i.id === selectedId.value) ?? null
);

const filteredImmobili = computed(() => {
  const q = search.value.toLowerCase().trim();
  if (!q) return props.immobili;
  return props.immobili.filter(i =>
    i.nome?.toLowerCase().includes(q) ||
    i.interno?.toLowerCase().includes(q)
  );
});

// ── Breadcrumbs ────────────────────────────────────────────────────────────
const headerBreadcrumbs = computed(() => [
  { title: 'Gestionale', href: generatePath('gestionale/:condominio', { condominio: props.condominio.id }) },
  { title: 'Struttura', href: '#' },
  { title: 'Saldi iniziali' }
]);

const pageGuides = [
  {
    title: 'Separazione dei Fondi',
    description: "Inserisci i debiti e i crediti dell'anno precedente separandoli per gestione (es. Ordinaria, Straordinaria).",
    icon: Coins,
    colorVariant: 'emerald' as const
  },
  {
    title: 'Dati Blindati',
    description: 'Un saldo assorbito da un piano rate si modifica finché il piano si può ricalcolare. Quando il piano non si riscrive più (quote a giornale, un incasso, un credito usato o rimborsato, un passaggio che l\'ha preso nel conguaglio), il saldo mostra un lucchetto: aprilo per sapere perché e come correggerlo.',
    icon: Lock,
    colorVariant: 'blue' as const
  },
  {
    title: 'Subentri e Art. 63',
    description: "Assegna i saldi all'intera unità (riparto automatico pro-quota) o a un singolo soggetto per gestire facilmente compravendite e cambi inquilino.",
    icon: Users,
    colorVariant: 'amber' as const
  }
];
</script>

<template>
  <Head title="Saldi iniziali" />
  <GestionaleLayout>
    <div class="px-6 py-8 space-y-4">
      <PageHeaderGuide
        :storia="props.esercizio?.id ? { tipo: 'saldi', id: props.esercizio.id } : null"
        :page-title="`Saldi iniziali - ${esercizio?.nome || 'Esercizio'}`"
        page-subtitle="Registra i debiti e i crediti di partenza di ogni unità immobiliare."
        :guides="pageGuides"
        :breadcrumbs="headerBreadcrumbs"
        :condominio="condominio"
        :condomini="condomini"
        has-text-guide
        text-guide-title="Guida"
        @open-text-guide="showGuide = true"
      >
        <!-- Fra i pulsanti della testata, come «Storia»: da solo su una riga, sopra le voci della struttura, restava staccato da tutto. «In blocco» lo dice la finestra. -->
        <template #actions>
          <button type="button" data-testid="origine-in-blocco" aria-label="Dichiara l'origine del pregresso, in blocco" @click="apriOrigine()"
                  class="inline-flex h-8 items-center justify-center gap-2 whitespace-nowrap rounded-lg border border-slate-200 bg-white px-3 text-xs font-bold text-slate-700 shadow-sm transition-colors hover:bg-slate-50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800">
            <FileSearch class="h-3.5 w-3.5" />
            Dichiara l'origine
          </button>
        </template>
      </PageHeaderGuide>

      <div v-if="(esercizi_della_pagina ?? []).length" class="flex flex-wrap items-center gap-2" data-testid="esercizi-della-pagina">
        <Link v-for="e in esercizi_della_pagina" :key="e.id" :href="versoLEsercizio(e)" :data-testid="`esercizio-dei-saldi-${e.id}`"
              :aria-current="e.scelto ? 'page' : undefined"
              class="inline-flex h-[30px] items-center rounded-md border px-3 text-xs font-semibold"
              :class="e.scelto
                ? 'border-slate-900 bg-slate-900 text-white dark:border-slate-100 dark:bg-slate-100 dark:text-slate-900'
                : 'border-slate-200 text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800'">
          {{ e.nome }}, {{ e.stato }}
        </Link>
      </div>

      <p v-if="terminato && frase_del_terminato" data-testid="frase-del-terminato"
         class="rounded-lg border border-sky-200 bg-sky-50 p-3 text-sm text-sky-900 dark:border-sky-900/60 dark:bg-sky-950/30 dark:text-sky-200">
        {{ frase_del_terminato }}
      </p>

      <template v-if="!riquadro.conCassetto">
      <div v-for="libero in saldi_incassabili ?? []" :key="libero.gestione_id" data-testid="saldi-incassabili"
           class="flex flex-col gap-3 rounded-lg border border-amber-200 bg-amber-50 p-4 sm:flex-row sm:items-center sm:justify-between dark:border-amber-900/60 dark:bg-amber-950/30">
        <div class="space-y-1 text-sm text-amber-900 dark:text-amber-200">
          <p class="text-xs font-semibold text-amber-700 dark:text-amber-300">Saldi iniziali · {{ libero.gestione }}</p>
          <p data-testid="frase-saldi-liberi"><strong>{{ fraseDelLibero(libero).principale }}</strong> {{ [fraseDelLibero(libero).crediti, fraseDelLibero(libero).rimando].filter(Boolean).join(' ') }}</p>
          <p v-for="(altro, i) in libero.altri_esercizi ?? []" :key="i" data-testid="saldi-di-altri-esercizi"
             class="text-xs text-amber-800 dark:text-amber-300">
            {{ fraseAltroEsercizio(altro).prima }} <strong>{{ fraseAltroEsercizio(altro).cifra }}</strong>{{ fraseAltroEsercizio(altro).dopo }}
          </p>
        </div>
        <Link v-if="fraseDelLibero(libero).conPulsante" :href="versoIlPiano(libero.gestione_id)"
              class="shrink-0 rounded-md bg-amber-600 px-3 py-1.5 text-center text-xs font-semibold text-white hover:bg-amber-700 dark:bg-amber-700 dark:hover:bg-amber-600">
          Rendi incassabili questi saldi
        </Link>
      </div>

      <div v-for="chiuso in saldi_col_lucchetto_senza_piano ?? []" :key="chiuso.gestione_id" data-testid="saldi-col-lucchetto"
           class="space-y-1 rounded-lg border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-900/60">
        <p class="flex items-start gap-1.5 text-xs font-semibold text-slate-800 dark:text-slate-200">
          <Lock class="mt-0.5 h-3.5 w-3.5 shrink-0 text-amber-600 dark:text-amber-400" />
          <span>Saldi iniziali · {{ chiuso.gestione }}: {{ lucchetto(chiuso).testata }}</span>
        </p>
        <p class="text-xs text-slate-500 dark:text-slate-400">
          {{ lucchetto(chiuso).nessunaRata }} {{ lucchetto(chiuso).comeSiRiapre }}
          <template v-for="(unita, i) in chiuso.unita" :key="unita.immobile_id">
            <button type="button" class="font-semibold text-blue-700 underline underline-offset-2 hover:text-blue-900 dark:text-blue-300 dark:hover:text-blue-100"
                    @click="apriDalRiquadro(unita.immobile_id)">{{ unita.nome }}</button><span v-if="i < chiuso.unita.length - 1">, </span>
          </template>
        </p>
      </div>
      </template>

      <!-- Coda 1104, decisione 1409: da due gestioni in su un riquadro solo che somma; «Vedi le N gestioni» apre il cassetto con una riga per gestione. -->
      <div v-else data-testid="saldi-delle-gestioni"
           class="flex flex-col gap-3 rounded-lg border p-4 sm:flex-row sm:items-center sm:justify-between"
           :class="riquadro.principale ? 'border-amber-200 bg-amber-50 dark:border-amber-900/60 dark:bg-amber-950/30' : 'border-slate-200 bg-slate-50 dark:border-slate-800 dark:bg-slate-900/60'">
        <div class="space-y-1 text-sm" :class="riquadro.principale ? 'text-amber-900 dark:text-amber-200' : 'text-slate-800 dark:text-slate-200'">
          <p class="text-xs font-semibold" :class="riquadro.principale ? 'text-amber-700 dark:text-amber-300' : ''">{{ riquadro.titolo }}</p>
          <p v-if="riquadro.principale" data-testid="frase-delle-gestioni"><strong>{{ riquadro.principale }}</strong> <template v-if="riquadro.crediti">{{ riquadro.crediti }}</template></p>
          <p v-if="riquadro.lucchetto" data-testid="lucchetto-delle-gestioni" class="flex items-start gap-1.5 text-xs"
             :class="riquadro.principale ? 'text-amber-800 dark:text-amber-300' : 'text-slate-500 dark:text-slate-400'">
            <Lock class="mt-0.5 h-3.5 w-3.5 shrink-0 text-amber-600 dark:text-amber-400" />
            <span>{{ riquadro.lucchetto }}</span>
          </p>
        </div>
        <button type="button" data-testid="apri-cassetto-saldi" @click="cassettoAperto = true"
                class="inline-flex h-[30px] shrink-0 items-center justify-center rounded-md border border-amber-500 bg-white px-3 text-xs font-semibold text-amber-800 hover:bg-amber-50 dark:border-amber-700 dark:bg-transparent dark:text-amber-300 dark:hover:bg-amber-950/40">
          {{ riquadro.pulsante }}
        </button>
      </div>

      <SaldiDaIncassareCassetto v-if="riquadro.conCassetto" v-model:open="cassettoAperto" :sottotitolo="sottotitoloDelCassetto"
                                :gruppo-incassabili="riquadro.gruppoIncassabili" :liberi="righeDelCassetto" :lucchetti="lucchettiDelCassetto"
                                :rimando="rimandoDelCassetto" @apri-unita="apriDalCassetto" />

      <StrutturaLayout>
        <!-- Split layout container -->
        <div ref="pannello" class="flex h-[calc(100vh-280px)] min-h-[500px] rounded-xl border border-slate-200 dark:border-slate-800 overflow-hidden bg-white dark:bg-slate-900 shadow-sm">

          <!-- ── LEFT PANEL: lista immobili ────────────────────────────── -->
          <!-- Sotto i 768 px un pannello per volta (verifica a video della .42): accanto alla lista larga 300 px il dettaglio
               restava schiacciato in pochi pixel. Scelto un immobile, la lista lascia il posto al dettaglio. -->
          <div
            class="w-full md:w-[300px] xl:w-[340px] shrink-0 flex-col md:border-r border-slate-200 dark:border-slate-800"
            :class="selectedImmobile ? 'hidden md:flex' : 'flex'"
          >

            <!-- Search -->
            <div class="p-3 border-b border-slate-200 dark:border-slate-800">
              <div class="relative">
                <Search class="absolute left-2.5 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-slate-400 pointer-events-none" />
                <input
                  v-model="search"
                  type="text"
                  placeholder="Cerca immobile (es. int 1)…"
                  class="w-full pl-8 pr-3 py-1.5 text-sm rounded-md border border-slate-200 dark:border-slate-700
                         bg-slate-50 dark:bg-slate-800 text-slate-800 dark:text-slate-200
                         placeholder:text-slate-400 outline-none
                         focus:border-indigo-400 focus:ring-2 focus:ring-indigo-100 dark:focus:ring-indigo-900/40
                         transition-all"
                />
              </div>
            </div>

            <!-- List -->
            <div ref="lista" class="flex-1 overflow-y-auto p-2 space-y-0.5">
              <button
                v-for="imm in filteredImmobili"
                :key="imm.id"
                @click="apri(imm.id)"
                class="w-full text-left rounded-lg px-3 py-2.5 transition-all border flex items-center justify-between gap-2 group"
                :class="selectedId === imm.id
                  ? 'bg-indigo-50 dark:bg-indigo-950/40 border-indigo-200 dark:border-indigo-800'
                  : 'border-transparent hover:bg-slate-50 dark:hover:bg-slate-800/60 hover:border-slate-200 dark:hover:border-slate-700'"
              >
                <div class="min-w-0 flex-1">
                  <p
                    class="text-sm font-semibold truncate"
                    :class="selectedId === imm.id ? 'text-indigo-700 dark:text-indigo-300' : 'text-slate-800 dark:text-slate-200'"
                  >
                    {{ imm.nome }}
                    <span v-if="imm.interno" class="font-normal text-slate-400 dark:text-slate-500"> · Int. {{ imm.interno }}</span>
                  </p>
                  <p class="text-[11px] text-slate-400 dark:text-slate-500 mt-0.5 flex items-center gap-1">
                    <Building2 class="w-3 h-3 shrink-0" />
                    <span v-if="imm.palazzina">Pal. {{ imm.palazzina.name }}</span>
                    <span v-if="imm.scala"> · Sc. {{ imm.scala.name }}</span>
                    <span> · {{ imm.anagrafiche?.length ?? 0 }} soggett{{ imm.anagrafiche?.length === 1 ? 'o' : 'i' }}</span>
                  </p>
                </div>
              </button>

              <div v-if="filteredImmobili.length === 0" class="text-center py-10 text-slate-400 text-sm">
                Nessun immobile trovato
              </div>
            </div>
          </div>

          <!-- ── RIGHT PANEL: dettaglio ─────────────────────────────────── -->
          <div class="flex-1 min-w-0 overflow-y-auto" :class="selectedImmobile ? 'block' : 'hidden md:block'">
            <!-- Sempre in vista: il pannello è lui stesso il contenitore che scorre. -->
            <button
              v-if="selectedImmobile"
              type="button"
              class="md:hidden sticky top-0 z-10 w-full flex items-center gap-1 px-4 py-3 text-sm font-medium text-indigo-700 dark:text-indigo-300 bg-white dark:bg-slate-900 border-b border-slate-200 dark:border-slate-800"
              @click="tornaAllElenco"
            >
              <ChevronLeft class="w-4 h-4" /> Torna all'elenco
            </button>
            <!-- Empty state -->
            <div
              v-if="!selectedImmobile"
              class="h-full flex flex-col items-center justify-center text-slate-400 gap-3 p-8"
            >
              <Coins class="w-10 h-10 opacity-30" />
              <p class="text-sm">Seleziona un immobile per vedere i saldi</p>
            </div>

            <!-- Detail panel -->
            <SaldiDetailPanel
              v-else
              :immobile="selectedImmobile"
              :gestioni="gestioni"
              :esercizio="esercizio"
              :condominio="condominio"
              :valori-in-centesimi="true"
              :esercizi="esercizi ?? []"
              :frase-origine="frase_origine ?? ''"
              :terminato="!!terminato"
              @dichiara-origine="(id: number) => apriOrigine([id])"
            />
          </div>

        </div>
      </StrutturaLayout>
    </div>

    <SaldiGuide v-model:open="showGuide" />
    <DichiaraOrigineDialog v-model:open="origineAperta" :condominio-id="condominio.id" :saldi="saldiDaDichiarare" :esercizi="esercizi ?? []"
                           :frase-origine="frase_origine ?? ''" :partenza="originePartenza" />
  </GestionaleLayout>
</template>