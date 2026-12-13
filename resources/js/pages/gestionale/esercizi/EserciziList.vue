<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">

import { computed, ref } from "vue";
import { Head, Link, usePage } from '@inertiajs/vue3';
import GestionaleLayout from '@/layouts/GestionaleLayout.vue';
import DataTable from '@/components/gestionale/esercizi/DataTable.vue';
import { getColumns, type StatoRendicontoBreve } from '@/components/gestionale/esercizi/columns';
import type { GruppoDelleStampe } from '@/components/gestionale/esercizi/MenuStampeDellaChiusura.vue';
import Alert from "@/components/Alert.vue";
import { usePermission } from "@/composables/permissions";
import PageHeaderGuide from '@/components/PageHeaderGuide.vue';
import EserciziGuide from '@/components/guides/EserciziGuide.vue';
import { CalendarRange, ArrowRightLeft, CalendarPlus, Check, Gavel } from 'lucide-vue-next';
import StradaDellaChiusura from '@/components/gestionale/esercizi/approvazione/StradaDellaChiusura.vue';
import type { StradaDellaChiusura as StradaDellaChiusuraDati } from '@/lib/gestionale/esercizi/stradaDellaChiusura';
import { giornoItaliano } from '@/lib/giorno';
import { PULSANTE_CHIARO } from '@/lib/gestionale/esercizi/graficaNuova';
import type { Flash } from '@/types/flash';
import type { Esercizio, EsercizioAperto } from '@/types/gestionale/esercizi';
import type { Building } from '@/types/buildings';
import type { PaginationMeta } from '@/types/pagination';

const props = defineProps<{
  condominio: Building;
  condomini: Building[];
  esercizi: Esercizio[];
  meta: PaginationMeta;
  /** Lo stato del rendiconto di ogni esercizio della pagina. */
  stati_rendiconto?: Record<number, StatoRendicontoBreve>;
  /** Gli esercizi con le date sovrapposte: per ognuno, i nomi di quelli che tocca. */
  sovrapposizioni?: Record<number, string[]>;
  /**
   * L'ingresso dell'apertura del nuovo esercizio (decisioni 1094, 1110): l'etichetta («2027», o «2027/2028»), il giorno da cui si apre (il giorno dopo la
   * fine dell'in corso), se si apre già, l'indirizzo. `null` senza un esercizio in corso.
   */
  apertura?: { etichetta: string; si_apre_dal: string; attiva: boolean; href: string } | null;
  /** Il riepilogo dell'apertura in PDF (decisione 1154): gli esercizi della pagina che lo hanno, con l'indirizzo per scaricarlo. */
  riepiloghi?: Record<number, string>;
  /** La decisione 1309: per esercizio, la riga «Conguaglio portato nel 2027 il 15/04/2027». */
  conguagli_portati?: Record<number, { frase: string }>;
  /** Le stampe conservate con l'approvazione (decisione 1185): per esercizio, un gruppo per ogni approvazione, la più recente prima. */
  stampe_chiusura?: Record<number, GruppoDelleStampe[]>;
  /** La strada della chiusura (tappa 5): dove è arrivato l'esercizio da chiudere; null se non ce n'è uno. */
  strada_chiusura?: StradaDellaChiusuraDati | null;
  /** Subito dopo il clic di «Approva il 2026»: la riga verde. */
  esercizio_approvato?: { esercizio_id: number; nome: string; anno: string; frase: string; rinviato: boolean } | null;
}>()

/** Il pulsante nero di 30 px della bozza approvata (decisione 1145), come nelle pagine della grafica nuova. */
const PULSANTE_NERO = 'inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-2.5 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200';

const { generatePath } = usePermission();

const columns = computed(() => getColumns(props.condominio, props.stati_rendiconto ?? {}, props.sovrapposizioni ?? {}, props.riepiloghi ?? {}, props.conguagli_portati ?? {}, props.stampe_chiusura ?? {}));

const page = usePage<{ flash: { message?: Flash; esercizio_aperto?: EsercizioAperto | null } }>();
const flashMessage = computed(() => page.props.flash.message);

/**
 * Subito dopo il clic di «Apri il 2027», dal flash `esercizio_aperto`: «Crea il piano rate del 2027» (1170) nella fila dei pulsanti. Il riepilogo
 * dell'apertura resta sotto il nome del nuovo esercizio, senza una barra che lo ripeta (decisione 1194 (3)).
 */
const appenaAperto = computed(() => {
  const flash = page.props.flash.esercizio_aperto;

  return flash?.aperto && flash.piano_rate ? { pianoRate: flash.piano_rate, anni: flash.anni ?? '' } : null;
});

/** La guida a cassetto «Guida: gli esercizi» (decisione 1194 (2)). */
const mostraGuida = ref(false);

// Breadcrumbs testuali per il componente Header
const headerBreadcrumbs = computed(() => [
  { title: 'Gestionale', href: generatePath('gestionale/:condominio', { condominio: props.condominio.id }) },
  { title: 'Elenco Esercizi' }
]);

// Il pulsante della scheda «Fine anno» con l'anno vero dell'apertura (in un anno a cavallo «Apri il 2026/2027»); senza un esercizio in corso il pulsante
// non c'è, e la frase non dice un anno.
const pulsanteDellaScheda = computed(() => (props.apertura ? `«Apri il ${props.apertura.etichetta}»` : 'il pulsante dell\'apertura'));

/** L'anno del pulsante «Approva il 2026» della scheda: quello che finisce, un anno prima di quello che il pulsante apre. */
const annoDaApprovare = computed(() => {
  const etichetta = props.apertura?.etichetta ?? '';
  // L'anno che si apre meno uno: «2027» → «2026», «2027/2028» → «2026/2027».
  return etichetta.replace(/\d{4}/g, (a) => String(Number(a) - 1)) || props.strada_chiusura?.esercizio.anno || '…';
});

// Le tre schede in alto, brevi e della stessa altezza (decisione 1194 (1)): il resto è nella guida a cassetto.
const pageGuides = computed(() => [
  {
    title: 'Ciclo contabile',
    description: 'L\'esercizio è l\'anno contabile (es. 2024): raggruppa le gestioni ordinarie e straordinarie del periodo.',
    icon: CalendarRange,
    colorVariant: 'blue' as const
  },
  {
    title: 'Transizione fluida',
    description: 'Il sistema ti permette di gestire i mesi a cavallo d\'anno senza interruzioni operative sui pagamenti e sulle fatture.',
    icon: ArrowRightLeft,
    colorVariant: 'emerald' as const
  },
  {
    title: 'Fine anno',
    description: `Finito l'anno, ${pulsanteDellaScheda.value} apre il nuovo in cinque passi. Il vecchio resta terminato finché l'assemblea non approva il rendiconto: poi «Approva il ${annoDaApprovare.value}».`,
    icon: CalendarPlus, // il calendario con il «più» del pulsante dell'apertura
    colorVariant: 'amber' as const
  }
]);
</script>

<template>
  <Head title="Elenco esercizi" />

  <GestionaleLayout>

    <div class="px-6 py-8 space-y-4"> 

      <PageHeaderGuide
        page-title="Esercizi contabili"
        page-subtitle="Gli anni contabili del condominio."
        :guides="pageGuides"
        :breadcrumbs="headerBreadcrumbs"
        :video-url="null /* TODO: Inserire URL YouTube 'Come gestire gli anni contabili' */"
        :condominio="props.condominio"
        :condomini="props.condomini"
        has-text-guide
        text-guide-title="Guida"
        @open-text-guide="mostraGuida = true"
      />
      <EserciziGuide v-model:open="mostraGuida" :anno="props.apertura?.etichetta ?? null" :anno-del-piano="appenaAperto?.anni || null" />
        
      <div class="w-full">
        <section class="w-full">
          <!-- Dopo «Approva il …» la riga verde qui sotto dice già la stessa frase, e resta: la fascia che si chiude da sola la ripeteva. -->
          <div v-if="flashMessage && flashMessage.message !== props.esercizio_approvato?.frase" class="py-3">
              <Alert :message="flashMessage.message" :type="flashMessage.type" />
          </div>
          <!-- La riga verde dopo il clic di «Approva il 2026» (bozza 4 A). -->
          <div v-if="props.esercizio_approvato" class="mb-3 flex items-start gap-2 rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs leading-snug text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200"
            data-testid="riga-esercizio-approvato">
            <Check class="mt-0.5 size-3.5 shrink-0" aria-hidden="true" /><span>{{ props.esercizio_approvato.frase }}</span>
          </div>
          <!-- La strada della chiusura, sopra la tabella (tappa 5): non c'è prima di «Apri». -->
          <StradaDellaChiusura v-if="props.strada_chiusura" :strada="props.strada_chiusura" class="mb-3" data-testid="strada-sopra-la-tabella" />
          <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 pb-2">
            <!-- La dispensa dell'assemblea dall'agire entro sei mesi: per esercizio, e per alcune persone se la delibera lo dice. Un pulsante chiaro, a sinistra
                 (decisione 1194 (4)). -->
            <Link :href="generatePath('gestionale/:condominio/dispense-sei-mesi', { condominio: props.condominio.id })" :class="PULSANTE_CHIARO" data-testid="dispense-sei-mesi">
              <Gavel class="size-3.5 shrink-0" aria-hidden="true" />Dispense dei sei mesi
            </Link>
            <div class="flex flex-wrap items-center gap-2">
              <!-- «Crea il piano rate del 2027» (1170), solo subito dopo il clic: apre «Nuovo piano rate» già compilato; il piano nasce con «Salva il piano». -->
              <Link v-if="appenaAperto" :href="appenaAperto.pianoRate" :class="PULSANTE_NERO" data-testid="crea-piano-rate">
                <CalendarPlus class="size-3.5 shrink-0" aria-hidden="true" />Crea il piano rate {{ appenaAperto.anni ? `del ${appenaAperto.anni}` : 'del nuovo esercizio' }}
              </Link>
              <!-- L'apertura del nuovo esercizio (decisioni 1094, 1110): dal giorno dopo la fine dell'in corso; prima il pulsante è spento e dice da quando. -->
              <template v-if="props.apertura">
                <Link v-if="props.apertura.attiva" :href="props.apertura.href" prefetch :class="PULSANTE_NERO" data-testid="apri-esercizio">
                  <CalendarPlus class="size-3.5 shrink-0" aria-hidden="true" />Apri il {{ props.apertura.etichetta }}
                </Link>
                <button v-else type="button" disabled :class="PULSANTE_NERO" data-testid="apri-esercizio">
                  <CalendarPlus class="size-3.5 shrink-0" aria-hidden="true" />Apri il {{ props.apertura.etichetta }} dal {{ giornoItaliano(props.apertura.si_apre_dal) }}
                </button>
              </template>
            </div>
          </div>
          <div class="border border-slate-200 dark:border-slate-800 rounded-2xl bg-white dark:bg-slate-950 overflow-hidden shadow-sm p-4">
            <DataTable 
              :columns="columns" 
              :data="props.esercizi" 
              :meta="props.meta" 
              :condominio="props.condominio"
            />
          </div>

        </section>
      </div>

    </div>
  </GestionaleLayout>
</template>