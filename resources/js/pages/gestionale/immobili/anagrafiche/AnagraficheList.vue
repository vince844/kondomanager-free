<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * I titolari di un'unità: **solo quelli di oggi** in tabella, lo storico in un pannello a parte
 * (§6.5 di `docs/pertinenze_vendita_locazione.md`, livello 1 e 2).
 *
 * Fino alla 1.11.0-beta.30 la tabella mostrava tutte le righe, chiuse comprese, con la data di fine
 * in ambra. Un periodo chiuso nella stessa tabella degli attivi è il modo più veloce per intestare una
 * rata a chi ha venduto: da qui in poi la riga «Oggi, 18 settembre 2026 · 1 proprietario · 1 inquilino»
 * dice a quale data si sta guardando — ed è il posto che, quando il riparto avrà una data di
 * riferimento, servirà a cambiarla — e «Storico (N passaggi)» apre «Chi ha avuto questa unità».
 *
 * Il pulsante primario è **«Registra passaggio»**, con le quattro voci (§6.3): è il verbo che
 * conserva la storia. «Associa soggetto» resta, secondario, per la prima associazione di un'unità
 * vuota o per un comproprietario che si aggiunge.
 */
import { computed, ref } from "vue";
import { Head, usePage, Link } from '@inertiajs/vue3';
import { useGiroFlash } from '@/composables/useGiroFlash';
import GestionaleLayout from '@/layouts/GestionaleLayout.vue';
import ImmobileLayout from '@/layouts/gestionale/ImmobileLayout.vue';
import DataTable from '@/components/gestionale/immobili/anagrafiche/DataTable.vue';
import { createColumns } from '@/components/gestionale/immobili/anagrafiche/columns'
import TitolaritaSheet from '@/components/gestionale/immobili/TitolaritaSheet.vue';
import NuovoAddebitoDialog, { type OrigineAddebito } from '@/components/gestionale/addebiti/NuovoAddebitoDialog.vue';
import { euroTesto, giorno } from '@/lib/gestionale/debiti/rateScadute';
import Alert from "@/components/Alert.vue";
import PageHeaderGuide from '@/components/PageHeaderGuide.vue';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { usePermission } from "@/composables/permissions";
import { UsersRound, ArrowRightLeft, PieChart, UserPlus, List, History, CalendarCheck, ChevronDown, Home, KeyRound, KeySquare, Landmark, CheckCircle2, Scale, ContactRound, Printer, ScrollText, TriangleAlert } from 'lucide-vue-next';
import type { BreadcrumbItem } from '@/types';
import type { Flash } from '@/types/flash';
import type { Building } from '@/types/buildings';
import type { Immobile } from '@/types/gestionale/immobili';
import type { StoricoTitolaritaDati, TipoPassaggio } from '@/types/gestionale/passaggi';

const props = defineProps<{
  condominio: Building;
  immobile: Immobile;
  storico: StoricoTitolaritaDati;
  /** `Y-m-d`: il giorno a cui la tabella si riferisce. Oggi, finché il riparto non avrà una data sua. */
  oggi: string;
  /** B3a: il prospetto degli oneri accessori, solo se l'unità ha o ha avuto un inquilino; `null` altrimenti. */
  prospettoOneri?: { url: string; esercizi: { id: number; nome: string; con_spesa?: boolean }[]; corrente: number | null } | null;
  /** Dopo un salvataggio sulla titolarità: i piani che chiederebbero cifre diverse con la titolarità di oggi (`PianiCheCambiano`); `null` altrimenti. */
  piani_che_cambiano?: PianiCheCambianoDati | null;
  /** Chi conta dalla sua data al posto di chi è uscito senza un passaggio, quando le righe entrate dopo valgono più della sua quota. */
  avvisi_buco?: { nome: string; dal: string; al_posto_di: string }[];
}>();

// --- I piani che cambiano dopo una quota corretta: un elenco in sola lettura, con la strada per ogni piano ---------------------------------------------

interface PianoCheCambia {
  piano_rate_id: number; nome: string; esercizio_id: number; stato: 'bozza' | 'emesso' | 'con_incassi';
  righe: { anagrafica_id: number; nome: string; prima: number; dopo: number; differenza: number }[];
  totale: { prima: number; dopo: number; differenza: number };
  addebiti: { anagrafica_id: number; nome: string; importo: number }[];
  /** La frase che ferma «Ricalcola» (la spesa data a una persona che non è più titolare dell'unità); `null` se il ricalcolo va. */
  fermo?: string | null;
}
interface PianiCheCambianoDati {
  riga: { unita: string; persona: string; tipologia: string; dal: string | null; al: string | null; quota_prima: number | null; quota_dopo: number | null };
  piani: PianoCheCambia[];
}
const STATO_DEL_PIANO: Record<PianoCheCambia['stato'], { etichetta: string; classe: string }> = {
  bozza: { etichetta: 'In bozza', classe: 'bg-slate-100 border-slate-300 text-slate-700 dark:bg-slate-800 dark:border-slate-600 dark:text-slate-300' },
  emesso: { etichetta: 'Emesso, senza incassi', classe: 'bg-blue-50 border-blue-200 text-blue-800 dark:bg-blue-900/20 dark:border-blue-800 dark:text-blue-300' },
  con_incassi: { etichetta: 'Con incassi', classe: 'bg-amber-50 border-amber-200 text-amber-800 dark:bg-amber-900/20 dark:border-amber-800 dark:text-amber-300' },
};
const RUOLO_DELLA_RIGA: Record<string, string> = { proprietario: 'proprietà', nuda_proprietario: 'nuda proprietà', usufruttuario: 'usufrutto', inquilino: 'locazione' };
const pianiCheCambiano = computed(() => (props.piani_che_cambiano?.piani?.length ? props.piani_che_cambiano : null));
const quota = (q: number | null) => (q === null ? null : `${new Intl.NumberFormat('it-IT', { maximumFractionDigits: 2 }).format(q)} %`);
/** «Rossi Costruzioni, proprietà fino al 15/09/2026: da 0 % a 100 %». */
const fraseDellaRiga = computed(() => {
  const r = pianiCheCambiano.value?.riga;
  if (!r) return '';
  const periodo = r.al ? ` fino al ${giorno(r.al)}` : r.dal ? ` dal ${giorno(r.dal)}` : '';
  const prima = quota(r.quota_prima);
  const dopo = quota(r.quota_dopo);
  const quote = prima !== null && dopo !== null ? `da ${prima} a ${dopo}` : dopo !== null ? `quota ${dopo}` : prima !== null ? `tolta, era ${prima}` : '';
  return `${r.persona}, ${RUOLO_DELLA_RIGA[r.tipologia] ?? r.tipologia}${periodo}${quote ? `: ${quote}` : ''}`;
});
const differenza = (c: number) => (c === 0 ? euroTesto(0) : `${c > 0 ? '+' : '−'} ${euroTesto(Math.abs(c))}`);
const strada = (p: PianoCheCambia) => {
  // «Ricalcola» si fermerebbe: la frase del server dice perché e la via, al posto della strada di sempre.
  if (p.fermo) return `«Ricalcola» si ferma. ${p.fermo}`;
  if (p.stato === 'bozza') return 'Strada: «Ricalcola» dalla pagina del piano.';
  if (p.stato === 'emesso') return 'Strada: annulla l\'emissione delle rate, poi «Ricalcola», poi emetti di nuovo.';
  const a = p.addebiti.map((x) => `di ${euroTesto(x.importo)} a ${x.nome}`).join(', ');
  return `Gli incassi registrati non si toccano. Strada: ${a ? `un addebito individuale ${a}` : 'nessun addebito, nessuno paga di più'}.`;
};
const urlDelPiano = (p: PianoCheCambia) => route(generateRoute('gestionale.esercizi.piani-rate.show'), { condominio: props.condominio.id, esercizio: p.esercizio_id, pianoRate: p.piano_rate_id });
const guidaQuotaAperta = ref(false);
const addebito = ref<OrigineAddebito | null>(null);

// Il prospetto si apre in una scheda nuova, come le altre stampe; l'esercizio e la base vanno in query.
const apriProspetto = (esercizioId: number, base: 'preventivo' | 'consuntivo') => {
  if (!props.prospettoOneri) return;
  window.open(`${props.prospettoOneri.url}?esercizio=${esercizioId}&base=${base}`, '_blank');
};

// Due voci per esercizio: sul consuntivo (di serie, per prima, quando c'è la spesa registrata) e sul preventivo.
const vociDelProspetto = computed(() =>
  (props.prospettoOneri?.esercizi ?? []).flatMap((e) => {
    const consuntivo = { chiave: `${e.id}-c`, id: e.id, nome: e.nome, base: 'consuntivo' as const, sotto: 'La spesa registrata, divisa per i giorni' };
    const preventivo = { chiave: `${e.id}-p`, id: e.id, nome: e.nome, base: 'preventivo' as const, sotto: 'Le cifre del piano rate approvato' };
    return e.con_spesa === false ? [preventivo, consuntivo] : [consuntivo, preventivo];
  }),
);

const { generatePath, generateRoute } = usePermission();

interface PassaggioRegistrato {
  subentro_id: number; frase: string; coppie: number; conguaglio: string | null; rinuncia: boolean; non_scritto?: boolean;
  /** Decisione 25 (B3a): la coppia rovesciata (le bozze passate coprono più dei giorni di chi entra) e le bozze passate. */
  conguaglio_rovesciato?: boolean; riassegnate?: number; riassegnate_frase?: string | null;
  documento: string | null; promemoria: string | null; avvisi: string[]; entrante: string | null;
  azioni: { estratto_conto: string | null; anagrafe: string | null };
  /** 1.11.0-beta.44: nella successione tutti gli eredi, ciascuno con il suo estratto conto. */
  eredi?: { nome: string; estratto_conto: string }[];
  /** Fase 1-bis della .50 (R11): alla fine senza un nuovo inquilino, chi ha la riga della coppia, con la cifra e il suo estratto conto. */
  al_posto?: { nome: string; frase: string; estratto_conto: string }[];
  /** Rilievo L2: con più eredi, o con l'arretrato, il netto per erede di conguaglio e arretrato («€ 80,00 a credito di Anna Erede»), e la testa. */
  per_erede?: string[];
  per_erede_testa?: string | null;
  /**
   * Tappa 7 della 1.12.0-beta.14 (decisione 705): più persone che escono registrate insieme, una voce per persona con la frase del suo conguaglio
   * («€ 20,49 a credito di Cecilia Angeli», `null` se per lei non si scrive niente); `null` o assente per un passaggio da solo.
   */
  insieme?: { nome: string; quota: number | string; frase_conguaglio: string | null; estratto_conto: string | null }[] | null;
}
const page = usePage<{ flash: { message?: Flash; passaggio_registrato?: PassaggioRegistrato | null } }>();
// Dopo «Registra passaggio» l'avviso verde è quello dedicato (§6.4), con le due azioni: il flash generico tace.
const passaggioRegistrato = computed(() => page.props.flash.passaggio_registrato ?? null);
const flashMessage = computed(() => (passaggioRegistrato.value ? undefined : page.props.flash.message));
// La scheda dello storico fa più azioni nella stessa visita: l'Alert si rimonta a ogni visita riuscita (L-R4).
const giroFlash = useGiroFlash();
/** Il flash di un insieme: i conguagli scritti, persona per persona (senza quelli per cui non si scrive niente). */
const insiemeRegistrato = computed(() => (passaggioRegistrato.value?.insieme?.length ? passaggioRegistrato.value.insieme : null));
const conguagliDellInsieme = computed(() => (insiemeRegistrato.value ?? []).map((i) => i.frase_conguaglio).filter((f): f is string => !!f));
const promemoriaAParole = computed(() => passaggioRegistrato.value?.promemoria
  ? new Date(passaggioRegistrato.value.promemoria + 'T00:00:00').toLocaleDateString('it-IT', { day: 'numeric', month: 'long', year: 'numeric' })
  : null);
// «Apri lo storico» da un'altra pagina (il riquadro delle righe chiuse a quota zero) arriva con `?storico=1`: il pannello si apre da solo.
const storicoAperto = ref(typeof window !== 'undefined' && new URLSearchParams(window.location.search).has('storico'));

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
  { title: 'Gestionale', href: generatePath('gestionale/:condominio', { condominio: props.condominio.id }) },
  { title: props.condominio.nome, href: '#' },
  { title: 'Immobili', href: generatePath('gestionale/:condominio/immobili', { condominio: props.condominio.id }) },
  { title: props.immobile.nome, href: generatePath('gestionale/:condominio/immobili/:immobile', { condominio: props.condominio.id, immobile: props.immobile.id }) },
  { title: 'Anagrafiche', href: '#' },
]);

const pageGuides = computed(() => [
  {
    title: 'Chi risponde verso il condominio',
    description: "Proprietari, nudi proprietari e usufruttuari: i titolari di un diritto reale sull'unità, a cui il riparto intesta le quote.",
    icon: UsersRound,
    colorVariant: 'blue' as const
  },
  {
    title: 'Quote di competenza',
    description: "La parte dell'unità che la persona ha nel suo ruolo: due coniugi al 50 %. Su un'unità in parte in piena proprietà e in parte in usufrutto dicono anche come si divide l'unità. Non sono millesimi.",
    icon: PieChart,
    colorVariant: 'emerald' as const
  },
  {
    title: 'Passaggi e storico',
    description: "Vendita, locazione, usufrutto e successione si registrano con «Registra passaggio»: il periodo di chi esce si chiude, la storia resta.",
    icon: ArrowRightLeft,
    colorVariant: 'amber' as const
  }
]);

// --- «Oggi, 18 settembre 2026 · 1 proprietario · 1 inquilino» ------------------------------------

const oggiAParole = computed(() =>
  new Date(props.oggi + 'T00:00:00').toLocaleDateString('it-IT', { day: 'numeric', month: 'long', year: 'numeric' }),
);

const dataAParole = (d: string) => new Date(d + 'T00:00:00').toLocaleDateString('it-IT', { day: 'numeric', month: 'long', year: 'numeric' });

const ETICHETTE: Record<string, [string, string]> = {
  proprietario: ['proprietario', 'proprietari'],
  nuda_proprietario: ['nudo proprietario', 'nudi proprietari'],
  usufruttuario: ['usufruttuario', 'usufruttuari'],
  inquilino: ['inquilino', 'inquilini'],
};
const ORDINE = ['proprietario', 'nuda_proprietario', 'usufruttuario', 'inquilino'];

const conteggio = computed(() => {
  const n: Record<string, number> = {};
  for (const a of props.immobile.anagrafiche ?? []) n[a.pivot.tipologia] = (n[a.pivot.tipologia] ?? 0) + 1;
  return ORDINE.filter(r => n[r]).map(r => `${n[r]} ${ETICHETTE[r][n[r] === 1 ? 0 : 1]}`);
});

// --- «Registra passaggio»: le quattro voci -------------------------------------------------------

const VOCI: { id: TipoPassaggio; titolo: string; sotto: string; icona: any }[] = [
  { id: 'vendita', titolo: 'Vendita o donazione', sotto: 'cambia il proprietario', icona: Home },
  { id: 'inizio_locazione', titolo: 'Inizio locazione', sotto: 'entra un inquilino', icona: KeyRound },
  { id: 'fine_locazione', titolo: 'Fine locazione', sotto: "esce l'inquilino", icona: KeySquare },
  { id: 'usufrutto', titolo: 'Usufrutto', sotto: 'costituzione o estinzione', icona: Landmark },
  { id: 'successione', titolo: 'Successione', sotto: 'muore un proprietario', icona: ScrollText },
];
function urlPassaggio(tipo: TipoPassaggio) {
  return route(generateRoute('gestionale.immobili.passaggi.create'), { condominio: props.condominio.id, immobile: props.immobile.id, tipo });
}
</script>

<template>
  <Head title="Elenco anagrafiche immobile" />

  <GestionaleLayout>
    <div class="px-6 py-8 space-y-4">

      <PageHeaderGuide
        page-title="Titolari dell'unità"
        :page-subtitle="`Chi risponde e chi occupa: ${props.immobile.nome}${props.immobile.interno ? ` (Int. ${props.immobile.interno})` : ''}`"
        :guides="pageGuides"
        :breadcrumbs="breadcrumbs"
      >
        <template #actions>
          <div class="flex items-center gap-2">
            <Link
              as="button"
              :href="generatePath('gestionale/:condominio/immobili', { condominio: props.condominio.id })"
              class="inline-flex h-8 items-center justify-center gap-2 rounded-md bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 px-4 text-sm font-medium text-slate-700 dark:text-slate-300 shadow-sm hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors"
            >
              <List class="w-3.5 h-3.5" />
              <span>Immobili</span>
            </Link>

            <Link
              :href="route(generateRoute('gestionale.immobili.anagrafiche.create'), { condominio: props.condominio.id, immobile: props.immobile.id })"
              class="inline-flex h-8 items-center justify-center gap-2 rounded-md bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 px-4 text-sm font-medium text-slate-700 dark:text-slate-300 shadow-sm hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors"
              title="Prima associazione di un'unità vuota, o un comproprietario che si aggiunge"
            >
              <UserPlus class="w-3.5 h-3.5" />
              <span>Associa soggetto</span>
            </Link>

            <!-- B3a: il prospetto degli oneri accessori — per unità, per esercizio; solo se c'è stato un inquilino.
                 L'etichetta si vede da 2xl in su, come «Stampe PDF» nei piani rate: con quattro pulsanti e un nome di
                 condominio lungo la riga usciva dal bordo destro già a 1280 px (Fase 5 della beta.34). Sotto, il
                 titolo del menu dice che cosa si sta aprendo. -->
            <DropdownMenu v-if="props.prospettoOneri && props.prospettoOneri.esercizi.length">
              <DropdownMenuTrigger as-child>
                <button
                  type="button"
                  class="inline-flex h-8 items-center justify-center gap-2 rounded-md bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 px-3 2xl:px-4 text-sm font-medium text-slate-700 dark:text-slate-300 shadow-sm hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors"
                  title="Prospetto oneri accessori: le spese che il riparto pone a carico dell'inquilino, per conduttore e per giorni di conduzione"
                  aria-label="Prospetto oneri accessori"
                >
                  <Printer class="w-3.5 h-3.5" />
                  <span class="hidden 2xl:inline">Prospetto oneri accessori</span>
                  <ChevronDown class="w-3 h-3 opacity-70" />
                </button>
              </DropdownMenuTrigger>
              <DropdownMenuContent align="end" class="w-72">
                <DropdownMenuLabel class="text-xs uppercase tracking-widest text-slate-400">Oneri accessori: quale esercizio?</DropdownMenuLabel>
                <DropdownMenuSeparator />
                <DropdownMenuItem v-for="v in vociDelProspetto" :key="v.chiave" class="cursor-pointer" @click="apriProspetto(v.id, v.base)">
                  <span class="flex min-w-0 flex-col">
                    <span class="text-sm">{{ v.nome }} · sul {{ v.base }}</span>
                    <span class="text-xs text-slate-400">{{ v.sotto }}</span>
                  </span>
                  <span v-if="v.id === props.prospettoOneri.corrente" class="ml-auto text-xs text-slate-400">corrente</span>
                </DropdownMenuItem>
              </DropdownMenuContent>
            </DropdownMenu>

            <!-- Il verbo che conserva: primario, con la prima domanda già dentro. -->
            <DropdownMenu>
              <DropdownMenuTrigger as-child>
                <button
                  type="button"
                  class="inline-flex h-8 items-center justify-center gap-2 rounded-md shadow px-4 bg-primary text-[10px] font-bold uppercase tracking-widest text-primary-foreground hover:bg-primary/90 transition-colors"
                >
                  <ArrowRightLeft class="w-3.5 h-3.5" />
                  <span>Registra passaggio</span>
                  <ChevronDown class="w-3 h-3 opacity-70" />
                </button>
              </DropdownMenuTrigger>
              <DropdownMenuContent align="end" class="w-72">
                <DropdownMenuLabel class="text-[10px] uppercase tracking-widest text-slate-400">Che cosa è successo?</DropdownMenuLabel>
                <DropdownMenuSeparator />
                <DropdownMenuItem v-for="v in VOCI" :key="v.id" as-child>
                  <Link :href="urlPassaggio(v.id)" class="flex items-start gap-3 py-2 cursor-pointer">
                    <component :is="v.icona" class="w-4 h-4 mt-0.5 text-slate-400 shrink-0" />
                    <span class="flex flex-col">
                      <span class="text-sm font-medium">{{ v.titolo }}</span>
                      <span class="text-[11px] text-slate-500">{{ v.sotto }}</span>
                    </span>
                  </Link>
                </DropdownMenuItem>
              </DropdownMenuContent>
            </DropdownMenu>
          </div>
        </template>
      </PageHeaderGuide>

      <ImmobileLayout>

        <div v-if="flashMessage" class="py-3">
            <Alert :key="giroFlash" :message="flashMessage.message" :type="flashMessage.type" />
        </div>

        <!-- §6.4: l'avviso verde dopo la registrazione, con due azioni al posto del ritorno all'elenco.
             Niente «Scarica l'attestazione» (stampa della v1.16) e niente «situazione debitoria dell'unità»
             (oggi è un endpoint JSON, non una pagina): l'estratto conto di chi entra mostra il conguaglio. -->
        <div v-if="passaggioRegistrato" class="py-3">
          <div data-testid="passaggio-registrato" class="rounded-lg border border-emerald-200 bg-emerald-50 dark:border-emerald-800/60 dark:bg-emerald-900/10 p-4 space-y-3">
            <div class="flex items-start gap-3">
              <CheckCircle2 class="w-5 h-5 text-emerald-600 dark:text-emerald-400 shrink-0 mt-0.5" />
              <div class="min-w-0 space-y-1">
                <p class="text-sm font-semibold text-emerald-900 dark:text-emerald-200">{{ insiemeRegistrato ? `${insiemeRegistrato.length} passaggi registrati insieme.` : 'Passaggio registrato.' }}</p>
                <p class="text-sm text-emerald-900/90 dark:text-emerald-200/90">{{ passaggioRegistrato.frase }}</p>
                <!-- Tappa 7: i conguagli persona per persona e quello che arriva a chi entra (la somma, che il flash porta come negli altri passaggi). -->
                <p v-if="insiemeRegistrato && passaggioRegistrato.coppie > 0 && conguagliDellInsieme.length" class="text-[13px] text-emerald-900/80 dark:text-emerald-200/80">
                  Conguaglio scritto in saldi: {{ conguagliDellInsieme.join(', ') }}, {{ passaggioRegistrato.conguaglio }} a {{ passaggioRegistrato.conguaglio_rovesciato ? 'credito' : 'debito' }} di {{ passaggioRegistrato.entrante ?? 'chi entra' }}. Il prossimo piano rate le assorbe.
                </p>
                <p v-else-if="passaggioRegistrato.per_erede_testa && passaggioRegistrato.per_erede?.length" class="text-[13px] text-emerald-900/80 dark:text-emerald-200/80">
                  {{ passaggioRegistrato.per_erede_testa }}: {{ passaggioRegistrato.per_erede.join(', ') }}. Il prossimo piano rate della gestione assorbe queste righe.
                </p>
                <!-- Fase 1-bis della .50 (R11): alla fine senza un nuovo inquilino nessuno entra; la coppia è di chi paga al posto dell'inquilino. -->
                <p v-else-if="passaggioRegistrato.coppie > 0 && passaggioRegistrato.al_posto?.length" class="text-[13px] text-emerald-900/80 dark:text-emerald-200/80">
                  Conguaglio scritto in saldi: {{ passaggioRegistrato.coppie }} {{ passaggioRegistrato.coppie === 1 ? 'coppia' : 'coppie' }} a somma zero, {{ passaggioRegistrato.al_posto.map((a) => a.frase).join(', ') }}, {{ passaggioRegistrato.al_posto.length === 1 ? 'che paga' : 'che pagano' }} al posto dell'inquilino nei giorni dopo l'uscita. Il prossimo piano rate le assorbe.
                </p>
                <p v-else-if="passaggioRegistrato.coppie > 0" class="text-[13px] text-emerald-900/80 dark:text-emerald-200/80">
                  Conguaglio scritto in saldi: {{ passaggioRegistrato.coppie }} {{ passaggioRegistrato.coppie === 1 ? 'coppia' : 'coppie' }} a somma zero, {{ passaggioRegistrato.conguaglio }} a {{ passaggioRegistrato.conguaglio_rovesciato ? 'credito' : 'debito' }} di chi entra. Il prossimo piano rate le assorbe.
                </p>
                <!-- Decisione 72 (1.11.0-beta.48): il conguaglio della successione non scritto non è un accordo fra le parti. -->
                <p v-else-if="passaggioRegistrato.non_scritto" class="text-[13px] text-emerald-900/80 dark:text-emerald-200/80">Nessuna riga in saldi: il conguaglio non è stato scritto, e la posizione resta com'è.</p>
                <p v-else-if="passaggioRegistrato.rinuncia" class="text-[13px] text-emerald-900/80 dark:text-emerald-200/80">Nessuna riga in saldi: hai indicato che il conguaglio è regolato fra le parti. La ragione è nel passaggio.</p>
                <!-- Dopo la catena coppie/rinuncia, non in mezzo: un v-if fra i due legava il v-else-if a sé (Fase 1-bis, R7). -->
                <p v-if="passaggioRegistrato.riassegnate_frase" class="text-[13px] text-emerald-900/80 dark:text-emerald-200/80">{{ passaggioRegistrato.riassegnate_frase }}</p>
                <p v-if="passaggioRegistrato.documento" class="text-[13px] text-emerald-900/80 dark:text-emerald-200/80">Allegato fra i documenti dell'unità: «{{ passaggioRegistrato.documento }}» (solo per l'amministratore).</p>
                <p v-if="promemoriaAParole" class="text-[13px] text-emerald-900/80 dark:text-emerald-200/80">Promemoria in agenda per il {{ promemoriaAParole }}.</p>
                <p v-for="(a, i) in passaggioRegistrato.avvisi" :key="i" class="text-[13px] text-amber-800 dark:text-amber-300">{{ a }}</p>
              </div>
            </div>
            <!-- 1.11.0-beta.44: con più eredi, un estratto conto per ciascuno; i dati per l'anagrafe stanno nella scheda di ognuno. -->
            <div v-if="passaggioRegistrato.al_posto?.length" class="flex flex-wrap items-center gap-2 pl-8">
              <a v-for="a in passaggioRegistrato.al_posto" :key="a.estratto_conto" :href="a.estratto_conto" class="inline-flex h-8 items-center gap-2 rounded-md bg-white dark:bg-slate-900 border border-emerald-300 dark:border-emerald-700 px-3 text-sm font-medium text-emerald-900 dark:text-emerald-200 shadow-sm hover:bg-emerald-100/60 dark:hover:bg-emerald-900/30">
                <Scale class="w-3.5 h-3.5" /> Estratto conto di {{ a.nome }}
              </a>
            </div>
            <div v-else-if="passaggioRegistrato.eredi?.length" class="flex flex-wrap items-center gap-2 pl-8">
              <a v-for="e in passaggioRegistrato.eredi" :key="e.estratto_conto" :href="e.estratto_conto" class="inline-flex h-8 items-center gap-2 rounded-md bg-white dark:bg-slate-900 border border-emerald-300 dark:border-emerald-700 px-3 text-sm font-medium text-emerald-900 dark:text-emerald-200 shadow-sm hover:bg-emerald-100/60 dark:hover:bg-emerald-900/30">
                <Scale class="w-3.5 h-3.5" /> Estratto conto di {{ e.nome }}
              </a>
              <span class="text-[12px] text-emerald-900/70 dark:text-emerald-200/70">Il registro dell'anagrafe condominiale chiede anche il codice fiscale e la residenza o il domicilio di ogni erede (art. 1130 n. 6 c.c.): si controllano dalla scheda di ciascuno.</span>
            </div>
            <!-- 1.11.0-beta.47: il pulsante diceva «Aggiorna l'anagrafe condominiale», come se il passaggio non l'avesse già fatto.
                 Il passaggio aggiorna chi ha l'unità e da quando; il registro chiede anche i dati della persona, che stanno nella sua scheda. -->
            <div v-else class="space-y-2 pl-8">
              <div class="flex flex-wrap gap-2">
                <a v-if="passaggioRegistrato.azioni.estratto_conto" :href="passaggioRegistrato.azioni.estratto_conto" class="inline-flex h-8 items-center gap-2 rounded-md bg-white dark:bg-slate-900 border border-emerald-300 dark:border-emerald-700 px-3 text-sm font-medium text-emerald-900 dark:text-emerald-200 shadow-sm hover:bg-emerald-100/60 dark:hover:bg-emerald-900/30">
                  <Scale class="w-3.5 h-3.5" /> Estratto conto di {{ passaggioRegistrato.entrante ?? 'chi entra' }}
                </a>
                <a v-if="passaggioRegistrato.azioni.anagrafe" :href="passaggioRegistrato.azioni.anagrafe" class="inline-flex h-8 items-center gap-2 rounded-md bg-white dark:bg-slate-900 border border-emerald-300 dark:border-emerald-700 px-3 text-sm font-medium text-emerald-900 dark:text-emerald-200 shadow-sm hover:bg-emerald-100/60 dark:hover:bg-emerald-900/30">
                  <ContactRound class="w-3.5 h-3.5" /> Scheda di {{ passaggioRegistrato.entrante ?? 'chi entra' }}
                </a>
              </div>
              <p v-if="passaggioRegistrato.azioni.anagrafe" class="text-[12px] text-emerald-900/70 dark:text-emerald-200/70">
                Il passaggio ha già aggiornato chi ha l'unità e da quando. Il registro dell'anagrafe condominiale chiede anche il codice fiscale e la residenza o il domicilio di ogni titolare, inquilini compresi (art. 1130 n. 6 c.c.): quelli di chi entra si controllano dalla sua scheda.
              </p>
            </div>
          </div>
        </div>

        <!-- Dopo «Salva» sulla titolarità: i piani che, ricalcolati con i dati di oggi, chiederebbero cifre diverse. Il programma non cambia niente da solo. -->
        <div v-if="pianiCheCambiano" data-testid="piani-che-cambiano" class="py-3 space-y-3">
          <div class="rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 p-4 space-y-3">
            <div>
              <p class="text-base font-semibold text-slate-900 dark:text-slate-100">Quota salvata: {{ pianiCheCambiano.riga.unita }}</p>
              <p class="text-[13px] text-slate-500 dark:text-slate-400">{{ fraseDellaRiga }}</p>
            </div>
            <div class="rounded-md border border-sky-200 bg-sky-50 dark:border-sky-800/60 dark:bg-sky-900/10 px-3 py-2 text-[13px] text-sky-900 dark:text-sky-200">
              <strong>{{ pianiCheCambiano.piani.length }} {{ pianiCheCambiano.piani.length === 1 ? 'piano chiederebbe cifre diverse se si ricalcolasse oggi.' : 'piani chiederebbero cifre diverse se si ricalcolassero oggi.' }}</strong>
              Il confronto rifà il calcolo con i dati di oggi: oltre alla quota salvata conta ogni altra cosa cambiata dopo la generazione del piano, come le voci, i millesimi o i saldi.
              Il programma non cambia niente da solo: per ogni piano c'è la strada.
            </div>
          </div>
          <div v-for="p in pianiCheCambiano.piani" :key="p.piano_rate_id" data-testid="piano-che-cambia" class="rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 p-4 space-y-3">
            <p class="flex flex-wrap items-center gap-2 text-sm font-semibold text-slate-900 dark:text-slate-100">
              {{ p.nome }}
              <span class="inline-flex items-center rounded-md border px-2 py-0.5 text-xs font-medium" :class="STATO_DEL_PIANO[p.stato].classe">{{ STATO_DEL_PIANO[p.stato].etichetta }}</span>
            </p>
            <div class="overflow-x-auto">
              <table class="w-full text-[13px]">
                <thead>
                  <tr class="text-left text-slate-500 dark:text-slate-400">
                    <th class="py-1.5 pr-3 font-medium">Chi</th>
                    <th class="py-1.5 pr-3 font-medium text-right">Oggi nel piano</th>
                    <th class="py-1.5 pr-3 font-medium text-right">Ricalcolato oggi</th>
                    <th class="py-1.5 font-medium text-right">Differenza</th>
                  </tr>
                </thead>
                <tbody class="tabular-nums">
                  <tr v-for="r in p.righe" :key="r.anagrafica_id" class="border-t border-slate-100 dark:border-slate-800">
                    <td class="py-1.5 pr-3 text-slate-800 dark:text-slate-200">{{ r.nome }}</td>
                    <td class="py-1.5 pr-3 text-right">{{ euroTesto(r.prima) }}</td>
                    <td class="py-1.5 pr-3 text-right">{{ euroTesto(r.dopo) }}</td>
                    <td class="py-1.5 text-right">{{ differenza(r.differenza) }}</td>
                  </tr>
                  <tr class="border-t border-slate-200 dark:border-slate-700 font-semibold">
                    <td class="py-1.5 pr-3">Totale del piano</td>
                    <td class="py-1.5 pr-3 text-right">{{ euroTesto(p.totale.prima) }}</td>
                    <td class="py-1.5 pr-3 text-right">{{ euroTesto(p.totale.dopo) }}</td>
                    <td class="py-1.5 text-right">{{ differenza(p.totale.differenza) }}</td>
                  </tr>
                </tbody>
              </table>
            </div>
            <p v-if="p.fermo" data-testid="strada-ferma" class="rounded-md border border-amber-200 bg-amber-50 dark:border-amber-800/60 dark:bg-amber-900/10 px-3 py-2 text-[13px] text-amber-900 dark:text-amber-200">{{ strada(p) }}</p>
            <p v-else class="rounded-md border border-sky-200 bg-sky-50 dark:border-sky-800/60 dark:bg-sky-900/10 px-3 py-2 text-[13px] text-sky-900 dark:text-sky-200">{{ strada(p) }}</p>
            <div class="flex flex-wrap gap-2">
              <a :href="urlDelPiano(p)" class="inline-flex h-8 items-center gap-2 rounded-md bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 px-3 text-sm font-medium text-slate-700 dark:text-slate-300 shadow-sm hover:bg-slate-50 dark:hover:bg-slate-800">Apri il piano</a>
              <button v-for="a in p.addebiti" :key="a.anagrafica_id" type="button" data-testid="crea-addebito" @click="addebito = { tipo: 'persona', anagraficaId: a.anagrafica_id }"
                class="inline-flex h-8 items-center gap-2 rounded-md bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 px-3 text-sm font-medium text-slate-700 dark:text-slate-300 shadow-sm hover:bg-slate-50 dark:hover:bg-slate-800">
                Crea l'addebito{{ p.addebiti.length > 1 ? ` a ${a.nome}` : '' }}
              </button>
            </div>
          </div>
          <div class="rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900">
            <button type="button" class="w-full px-4 py-2 text-left text-sm font-medium text-slate-700 dark:text-slate-300" :aria-expanded="guidaQuotaAperta" @click="guidaQuotaAperta = !guidaQuotaAperta">
              Guida · Una quota corretta
            </button>
            <ul v-if="guidaQuotaAperta" data-testid="guida-quota-corretta" class="px-4 pb-3 space-y-1 text-[13px] text-slate-600 dark:text-slate-400">
              <li><strong>Che cosa confronta</strong>: le quote scritte nel piano e il ricalcolo con i dati di oggi, la quota salvata e tutto il resto.</li>
              <li><strong>In bozza</strong>: «Ricalcola».</li>
              <li><strong>Emesso senza incassi</strong>: annulla l'emissione, ricalcola, emetti.</li>
              <li><strong>Con incassi</strong>: un addebito individuale per la differenza.</li>
            </ul>
          </div>
        </div>

        <div class="container mx-auto p-0 space-y-3 mt-2">

          <!-- La data a cui la tabella si riferisce, e lo storico -->
          <div class="flex flex-wrap items-center justify-between gap-3 px-1">
            <p class="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
              <CalendarCheck class="w-4 h-4 text-slate-400" />
              <span><span class="font-semibold">Oggi, {{ oggiAParole }}</span>
                <template v-if="conteggio.length"> · {{ conteggio.join(' · ') }}</template>
                <template v-else> · <span class="italic text-slate-500">nessun titolare in corso</span></template>
              </span>
            </p>
            <!-- Un pulsante vero, come «Associa soggetto»: un testo grigio in un angolo non lo vedeva nessuno
                 (Checkpoint 1, 19/09/2026). -->
            <button
              v-if="storico.passaggi > 0 || (storico.subentri?.length ?? 0) > 0 || storico.righe.length > (immobile.anagrafiche?.length ?? 0)"
              type="button"
              @click="storicoAperto = true"
              class="inline-flex h-8 items-center justify-center gap-2 rounded-md bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 px-3 text-sm font-medium text-slate-700 dark:text-slate-300 shadow-sm hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors"
              title="Chi ha avuto questa unità"
            >
              <History class="w-3.5 h-3.5 text-indigo-600 dark:text-indigo-400" />
              <span>Storico<template v-if="storico.passaggi"> · {{ storico.passaggi }} {{ storico.passaggi === 1 ? 'passaggio' : 'passaggi' }}</template></span>
            </button>
          </div>

          <p v-for="(a, i) in props.avvisi_buco ?? []" :key="i" data-testid="avviso-buco"
            class="flex items-start gap-2 rounded-md border border-amber-200 bg-amber-50 dark:border-amber-800/60 dark:bg-amber-900/10 px-3 py-2 text-[13px] text-amber-900 dark:text-amber-200">
            <TriangleAlert class="w-3.5 h-3.5 mt-0.5 shrink-0 text-amber-600 dark:text-amber-400" />
            <span><span class="font-semibold">{{ a.nome }} conta dal {{ dataAParole(a.dal) }}</span>, al posto di {{ a.al_posto_di }}. Se è comproprietario da prima, correggi la sua data.</span>
          </p>

          <DataTable
            :columns="createColumns(props.condominio, props.immobile)"
            :data="props.immobile.anagrafiche"
          />
        </div>

      </ImmobileLayout>

    </div>
  </GestionaleLayout>

  <NuovoAddebitoDialog :open="addebito !== null" :condominio-id="props.condominio.id" :origine="addebito" @update:open="(v: boolean) => { if (!v) addebito = null; }" />

  <TitolaritaSheet v-model:open="storicoAperto" :storico="storico" :unita="`${immobile.nome}${immobile.interno ? ` (Int. ${immobile.interno})` : ''}`" :condominio-id="props.condominio.id" :immobile-id="props.immobile.id" />
</template>
