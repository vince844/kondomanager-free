<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useSlots, watch } from 'vue';
import { Building2, PlayCircle, Calendar, ChevronRight, ChevronDown, CornerLeftUp, ArrowLeft, BookOpen, Menu } from 'lucide-vue-next';
import { Link, router, usePage } from '@inertiajs/vue3';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuSeparator, DropdownMenuTrigger, DropdownMenuPortal } from '@/components/ui/dropdown-menu';
import { usePermission } from "@/composables/permissions";
import { indirizzoNellAltroCondominio } from "@/composables/useCondominioDropdown";
import SceltaCondominio from '@/components/SceltaCondominio.vue';
import PulsanteGuida from '@/components/PulsanteGuida.vue';
import StoriaDellaScheda from '@/components/registroModifiche/StoriaDellaScheda.vue';
import type { Building } from '@/types/buildings';
import type { Esercizio } from '@/types/gestionale/esercizi';

export interface Breadcrumb {
  title: string;
  href?: string;
}

export interface GuideItem {
  title: string;
  description: string;
  icon: any;
  colorVariant: 'blue' | 'amber' | 'emerald' | 'slate';
  /** Facoltativo: un rimando cliccabile sotto la descrizione, verso una pagina correlata. */
  link?: { label: string; href: string };
}

const props = defineProps<{
  pageTitle: string;
  pageSubtitle?: string;
  videoUrl?: string | null;
  hasTextGuide?: boolean;
  textGuideTitle?: string;
  textGuides?: { id: string, title: string, icon?: string }[];
  guides: GuideItem[];
  breadcrumbs?: Breadcrumb[];

  condominio?: Building;
  condomini?: (Building & { esercizio_aperto?: { id: number } | null })[];

  esercizio?: Esercizio | null;
  esercizi?: Esercizio[];

  // Props opzionali per il pulsante indietro custom
  backUrl?: string | null;
  backText?: string;

  /**
   * I pulsanti su una fila che non va a capo (da `xl`), con il nome del condominio troncato con i puntini: la pagina che lo chiede ha i pulsanti alti uguali
   * in una riga sola. Senza, la fila va a capo quando non ci sta, come prima.
   */
  unaFila?: boolean;

  /**
   * I riquadri bassi, di due righe: titolo in minuscolo e una frase breve accanto all'icona. Li chiedono le schede del rendiconto, dove sopra ai riquadri ci sono
   * già i pulsanti e sotto le schede: il resto lo dice la guida. Le altre pagine non li chiedono e restano come sono.
   */
  riquadriBrevi?: boolean;

  /**
   * Con `unaFila`, la fila non va a capo già da `md` e il nome del condominio si accorcia di più sotto `xl` (decisione 574): la dashboard del condominio,
   * dove il nome lungo e i pulsanti stanno su un portatile di 1.000 pixel. Le altre pagine non lo chiedono e restano come sono.
   */
  unaFilaSempre?: boolean;

  /** «Esercizio anno 2026» si legge «Esercizio 2026» (decisione 574, la dashboard). Il nome dell'esercizio nei dati non cambia. */
  esercizioBreve?: boolean;

  /**
   * Con `unaFila`, la fila comprende anche il percorso, per la pagina del piano rate, la modifica dell'esercizio e le schede del rendiconto: da `xl` non va a capo, nel percorso un nome lungo (oltre 20 caratteri)
   * si accorcia, ma non sotto 9rem, con il nome intero nel `title`, e «indietro» ha il testo solo se la fila ci sta per intero (si misura: il contenitore
   * delle pagine è largo al massimo 80rem, quindi la larghezza dello schermo non basta a saperlo); altrimenti è la sola freccia, con il testo nel `title`.
   * Sotto `xl` i pulsanti vanno a capo. Le altre pagine, la dashboard del condominio compresa, non la chiedono e restano come sono.
   */
  unaFilaColPercorso?: boolean;

  /**
   * La «Storia» della scheda (1.12.0-beta.13, §8 del progetto della tappa 1): con il tipo e l'id, accanto a «Guida» compare «Storia», alto come «Guida»,
   * che apre il cassetto con le modifiche della scheda. La pagina non deve fare altro. Il tipo è uno dell'elenco chiuso del server
   * (`SchedeDellaStoria::tipi()`); senza id per le «Storie» dello studio («impostazioni_stampe», «documenti»).
   */
  storia?: { tipo: string; id?: number | null } | null;

  /**
   * Il condominio non si cambia da qui (decisione 660): la pagina è di una scheda sola (un'assemblea, la sua sala, il suo verbale) e l'indirizzo con un altro
   * condominio darebbe 404. Il condominio si mostra come con uno solo: il riquadro con l'icona e il nome, senza menu.
   */
  condominioFisso?: boolean;
}>();

defineEmits(['open-text-guide']);

const colorStyles = {
  blue: 'bg-blue-100/50 text-blue-600 dark:bg-blue-900/30 dark:text-blue-400 border-blue-200/50 dark:border-blue-800/50',
  amber: 'bg-amber-100/50 text-amber-600 dark:bg-amber-900/30 dark:text-amber-400 border-amber-200/50 dark:border-amber-800/50',
  emerald: 'bg-emerald-100/50 text-emerald-600 dark:bg-emerald-900/30 dark:text-emerald-400 border-emerald-200/50 dark:border-emerald-800/50',
  slate: 'bg-slate-100/50 text-slate-600 dark:bg-slate-900/30 dark:text-slate-400 border-slate-200/50 dark:border-slate-800/50',
};

const showCondominioDropdown = computed(() => !props.condominioFisso && (props.condomini?.length ?? 0) > 1);
/** Il nome del condominio: con `unaFila` si tronca con i puntini (il nome intero nel `title`); con `unaFilaSempre` più corto sotto `xl`. */
const classiDelNome = computed(() => {
  if (!props.unaFila) return '';
  // Con il percorso nella stessa fila, 11rem a ogni larghezza: sopra 1280 px la riga non si allarga.
  if (props.unaFilaColPercorso) return 'max-w-[11rem] truncate';

  return props.unaFilaSempre ? 'max-w-[11rem] xl:max-w-[16rem] truncate' : 'max-w-[16rem] truncate';
});
/** Con `unaFilaColPercorso`, le classi di una voce del percorso: un nome lungo che non è l'ultima voce (collegamento o no: nella modifica dell'esercizio il
 * condominio non lo è) si accorcia ma non sotto 9rem, le altre non si stringono. */
const classiNelPercorso = (voce: Breadcrumb, nonUltima: boolean): string => {
  if (!props.unaFilaColPercorso) return '';

  // Oltre 20 caratteri il nome è più largo di 9rem: il minimo non lo allarga mai.
  return nonUltima && voce.title.length > 20 ? 'min-w-[9rem] truncate' : 'shrink-0';
};

// --- «Indietro» col testo solo se la fila ci sta per intero (con `unaFilaColPercorso`) ---
const rigaDellIntestazione = ref<HTMLElement | null>(null);
const navDelPercorso = ref<HTMLElement | null>(null);
const contenitoreDeiPulsanti = ref<HTMLElement | null>(null);
const testoIndietro = ref<HTMLElement | null>(null);
const indietroColTesto = ref(false);

const px = (valore: string) => parseFloat(valore) || 0;
/** La larghezza che serve a un elemento per leggersi intero: se è accorciato, quella del suo testo. */
const intera = (e: Element) => Math.max(e.getBoundingClientRect().width, e.scrollWidth);
/** La larghezza di una fila di elementi su una riga sola, con gli spazi fra loro, il margine interno e il bordo. */
const larghezzaDellaFila = (contenitore: HTMLElement, larghezzaDi: (e: Element) => number = intera): number => {
  const figli = [...contenitore.children].filter((f) => f.getBoundingClientRect().width > 0);
  const stile = getComputedStyle(contenitore);

  return figli.reduce((somma, f) => somma + larghezzaDi(f), 0) + px(stile.columnGap) * Math.max(0, figli.length - 1)
    + px(stile.paddingLeft) + px(stile.paddingRight) + px(stile.borderLeftWidth) + px(stile.borderRightWidth);
};

function misuraIlPosto() {
  const riga = rigaDellIntestazione.value;
  const nav = navDelPercorso.value;
  const pulsanti = contenitoreDeiPulsanti.value;
  const testo = testoIndietro.value;
  if (!riga || !nav || !pulsanti || !testo) return;
  // Il pulsante «indietro» con il testo: la freccia, lo spazio, il testo per intero, il margine interno e il bordo.
  const link = testo.parentElement!;
  const stile = getComputedStyle(link);
  const soloFreccia = px(stile.paddingLeft) + px(stile.paddingRight) + px(stile.borderLeftWidth) + px(stile.borderRightWidth)
    + (link.firstElementChild?.getBoundingClientRect().width ?? 0);
  const conTesto = soloFreccia + px(stile.columnGap) + testo.scrollWidth;
  const pulsantiCon = (indietro: number) => larghezzaDellaFila(pulsanti, (f) => f === link ? indietro : intera(f));
  const primaDeiPulsanti = larghezzaDellaFila(nav) + px(getComputedStyle(riga).columnGap);

  if (primaDeiPulsanti + pulsantiCon(conTesto) <= riga.clientWidth) {
    indietroColTesto.value = true;
    return;
  }
  // Sotto `xl` la fila va a capo: se va a capo comunque, il testo ci può stare se i pulsanti ci stanno sulla loro riga.
  indietroColTesto.value = getComputedStyle(riga).flexWrap === 'wrap' && primaDeiPulsanti + pulsantiCon(soloFreccia) > riga.clientWidth
    && pulsantiCon(conTesto) <= riga.clientWidth;
}

let osservatore: ResizeObserver | null = null;
let attesa = 0;
const rimisura = () => {
  cancelAnimationFrame(attesa);
  attesa = requestAnimationFrame(misuraIlPosto);
};

onMounted(() => {
  if (!props.unaFilaColPercorso) return;
  misuraIlPosto();
  if (typeof ResizeObserver !== 'undefined') {
    osservatore = new ResizeObserver(rimisura);
    for (const elemento of [rigaDellIntestazione.value, navDelPercorso.value, contenitoreDeiPulsanti.value]) {
      if (elemento) osservatore.observe(elemento);
    }
  }
  // Con il carattere del programma arrivato dopo, le parole cambiano larghezza.
  document.fonts?.ready.then(rimisura);
});
onBeforeUnmount(() => {
  osservatore?.disconnect();
  cancelAnimationFrame(attesa);
});
/**
 * «Torna all'apertura del 2027» (decisione 1229 (1)): arrivati da un collegamento del passo 1 del wizard, il pulsante per tornarci prende il posto di
 * «Indietro» (`torna_all_apertura`, condiviso dal server quando l'indirizzo ha `dall_apertura=1`).
 */
const paginaPerIlRitorno = usePage();
const tornaAllApertura = computed(() => (paginaPerIlRitorno?.props as { torna_all_apertura?: { href: string; etichetta: string } | null } | undefined)?.torna_all_apertura ?? null);
const indietro = computed(() => tornaAllApertura.value?.href ?? props.backUrl ?? null);
const testoIndietroScritto = computed(() => tornaAllApertura.value?.etichetta ?? props.backText);
watch(() => [props.condominio?.nome, props.esercizio?.nome, testoIndietroScritto.value, props.breadcrumbs?.map((b) => b.title).join('/')], () => {
  if (props.unaFilaColPercorso) nextTick(rimisura);
});
/** Il nome dell'esercizio come si legge nell'intestazione: con `esercizioBreve` senza «anno». */
const nomeDellEsercizio = (nome: string | null | undefined, comeOggi: string): string => {
  if (!props.esercizioBreve || !nome) return comeOggi;
  const breve = nome.replace(/\banno\s+/iu, '').replace(/\s+/g, ' ').trim();
  return breve.charAt(0).toUpperCase() + breve.slice(1);
};
const showEsercizioDropdown = computed(() => (props.esercizi?.length ?? 0) > 1);
const hasBreadcrumbs = computed(() => props.breadcrumbs && props.breadcrumbs.length > 0);
/**
 * Con `unaFilaSempre` e il titolo nella riga, senza percorso (la dashboard del condominio): da `xl` il titolo e i pulsanti stanno sulla stessa riga, e quando
 * non ci stanno va a capo il sottotitolo, non la fila dei pulsanti (12/12/2026: con «Azioni» la fila scendeva sotto il titolo per 30 pixel). Sotto `xl`
 * la riga va a capo come prima. Le pagine con il percorso restano come sono.
 */
const slots = useSlots();
const titoloInFila = computed(() => !!props.unaFilaSempre && !props.unaFilaColPercorso && !hasBreadcrumbs.value && !slots.breadcrumb);
const { generatePath } = usePermission();
const isMobileMenuOpen = ref(false);

// --- Logica Navigazione ---
const page = usePage<{ condominio: Building; condomini: (Building & { esercizio_aperto?: { id: number } | null })[] }>();

function selectCondominio(id: string | number) {
  if (!props.condomini || !props.condominio) return;
  const selected = props.condomini.find((c) => String(c.id) === String(id)) ?? { id };

  // La regola sta nel composable, una sola per tutti i menu dei condomìni (Coda 747).
  router.visit(indirizzoNellAltroCondominio(page.url, props.condominio.id, selected), { preserveState: false, preserveScroll: true });
}

// --- Logica Esercizio ---
const selectedEsercizio = ref<Esercizio | null>(props.esercizio ?? null);

watch(() => props.condominio?.id, () => {
  if (props.condominio && !props.esercizi?.find(e => e.id === selectedEsercizio.value?.id)) {
    selectedEsercizio.value = props.esercizi?.[0] ?? null;
  }
});

function selectEsercizio(esercizioId: number | string) {
  const currentUrl = page.url;
  const newUrl = currentUrl.replace(/\/esercizi\/\d+/, `/esercizi/${esercizioId}`);
  router.visit(newUrl, { preserveState: false, preserveScroll: true });
}
</script>

<template>
  <div class="space-y-6">

    <!-- La riga del percorso e dei pulsanti va a capo quando non ci sta (un tablet con «Indietro», il condominio, «Guida» e la dashboard):
         prima i pulsanti uscivano dallo schermo e la pagina scorreva di lato. Quando ci sta, resta com'era. -->
    <div ref="rigaDellIntestazione" class="flex flex-col md:flex-row md:flex-wrap md:items-center justify-between gap-4" :class="unaFilaColPercorso || titoloInFila ? 'xl:flex-nowrap' : ''">

      <div class="min-w-0 max-w-full">
        <slot name="breadcrumb">
          <nav
            v-if="hasBreadcrumbs"
            ref="navDelPercorso"
            class="flex flex-wrap gap-y-1 sm:flex-nowrap items-center py-2 rounded-lg bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 shadow-sm max-w-full sm:overflow-x-auto"
            data-testid="percorso"
            :class="unaFilaColPercorso ? 'px-2 gap-1' : 'px-4 gap-2'"
          >
            <template v-for="(item, index) in breadcrumbs" :key="index">
              <Link v-if="item.href && index < breadcrumbs!.length - 1" :href="item.href" :title="unaFilaColPercorso ? item.title : undefined" :class="classiNelPercorso(item, true)" class="text-[11px] font-bold uppercase tracking-[0.1em] text-slate-500 hover:text-primary transition-colors whitespace-nowrap">
                {{ item.title }}
              </Link>
              <span v-else :title="unaFilaColPercorso ? item.title : undefined" :class="classiNelPercorso(item, index < breadcrumbs!.length - 1)" class="text-[11px] font-bold uppercase tracking-[0.1em] text-slate-400 dark:text-slate-500 whitespace-nowrap">
                {{ item.title }}
              </span>
              <ChevronRight v-if="index < breadcrumbs!.length - 1" class="w-3 h-3 shrink-0 text-slate-300 dark:text-slate-700" />
            </template>
          </nav>
        </slot>

        <div v-if="!hasBreadcrumbs && !$slots.breadcrumb" class="pl-5 border-l-2 border-primary py-1">
          <!-- Accanto al titolo, se la pagina lo chiede, ciò che descrive la scheda (lo stato, in un badge): i pulsanti restano per le azioni. -->
          <div v-if="$slots['accanto-al-titolo']" data-testid="riga-del-titolo" class="flex flex-wrap items-center gap-x-3 gap-y-2">
            <h1 class="text-2xl font-extrabold text-slate-900 dark:text-white tracking-tight leading-none break-words">
                {{ pageTitle }}
            </h1>
            <slot name="accanto-al-titolo" />
          </div>
          <h1 v-else class="text-2xl font-extrabold text-slate-900 dark:text-white tracking-tight leading-none break-words">
              {{ pageTitle }}
          </h1>
          <p v-if="pageSubtitle" class="text-sm text-slate-500 dark:text-slate-400 mt-2 leading-relaxed max-w-2xl" :class="titoloInFila ? 'text-balance' : ''">
              {{ pageSubtitle }}
          </p>
        </div>
      </div>

      <!-- La colonna non è mai più larga della riga, così i pulsanti vanno a capo dentro la pagina (Coda 339: a 1024 px l'ultimo usciva dallo schermo).
           Con `una-fila` resta com'era: quelle pagine scelgono da sé quando andare a capo. -->
      <div class="flex flex-col md:items-end gap-2 shrink-0 w-full md:w-auto mt-2 md:mt-0" :class="unaFilaColPercorso ? 'md:max-w-full' : (unaFila ? '' : 'md:max-w-full min-w-0')">
        <!-- Pulsante Menu Mobile -->
        <button
          @click="isMobileMenuOpen = !isMobileMenuOpen"
          class="md:hidden inline-flex h-8 items-center justify-between gap-2 px-3 w-full rounded-lg bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 shadow-sm text-xs font-medium text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors"
        >
          <span class="flex items-center gap-2"><Menu class="w-3.5 h-3.5" /> Opzioni</span>
          <ChevronDown class="w-3.5 h-3.5 transition-transform" :class="{'rotate-180': isMobileMenuOpen}" />
        </button>

        <!-- Contenitore Pulsanti -->
        <div ref="contenitoreDeiPulsanti" data-testid="pulsanti-intestazione" :class="[
          'w-full md:w-auto flex-col md:flex-row flex-wrap items-stretch md:items-center gap-2',
          unaFila ? (unaFilaSempre && !unaFilaColPercorso ? 'md:flex-nowrap' : 'xl:flex-nowrap') : '',
          isMobileMenuOpen ? 'flex' : 'hidden md:flex'
        ]">

        <Link
            v-if="indietro"
            :href="indietro"
            :data-testid="tornaAllApertura ? 'torna-all-apertura' : undefined"
            :title="unaFilaColPercorso ? (testoIndietroScritto || 'Indietro') : undefined"
            class="inline-flex h-8 items-center justify-center gap-2 px-3 rounded-lg bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 shadow-sm text-xs font-medium text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors cursor-pointer"
        >
            <ArrowLeft class="w-3.5 h-3.5 text-slate-500" />
            <span ref="testoIndietro" :class="unaFilaColPercorso && !indietroColTesto ? 'md:sr-only' : ''">{{ testoIndietroScritto || 'Indietro' }}</span>
        </Link>

        <template v-if="condominio">
          <!-- Con tanti condomini un menu con una voce per ognuno era lungo quanto la pagina: il riquadro con la ricerca, come nella dashboard social. -->
          <SceltaCondominio v-if="showCondominioDropdown" :condomini="condomini!" :scelto="condominio.id" @scegli="(id) => id !== null && selectCondominio(id)">
            <button
              type="button"
              data-testid="scegli-condominio"
              class="inline-flex h-8 items-center justify-center gap-2 px-3 rounded-lg bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 shadow-sm text-xs font-medium text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors"
            >
              <Building2 class="w-3.5 h-3.5 shrink-0 text-slate-400" />
              <span data-testid="nome-condominio" :class="classiDelNome" :title="unaFila ? condominio.nome : undefined">{{ condominio.nome }}</span>
              <ChevronDown class="w-3.5 h-3.5 shrink-0 text-slate-400" />
            </button>
          </SceltaCondominio>
          <div v-else class="inline-flex h-8 items-center justify-center gap-2 px-3 rounded-lg bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 shadow-sm text-xs font-medium">
            <Building2 class="w-3.5 h-3.5 shrink-0 text-slate-400" />
            <span data-testid="nome-condominio" class="text-slate-700 dark:text-slate-300" :class="classiDelNome" :title="unaFila ? condominio.nome : undefined">{{ condominio.nome }}</span>
          </div>

          <!-- Una pagina che sceglie l'esercizio da sé mette il suo menu qui, al posto di quello di serie. -->
          <slot name="esercizio">
          <template v-if="esercizio">
            <DropdownMenu v-if="showEsercizioDropdown">
              <DropdownMenuTrigger
                class="inline-flex h-8 items-center justify-center gap-2 px-3 rounded-lg bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 shadow-sm text-xs font-medium text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors"
              >
                <Calendar class="w-3.5 h-3.5 text-slate-400" />
                <span data-testid="nome-esercizio">{{ nomeDellEsercizio(selectedEsercizio?.nome, selectedEsercizio?.nome ?? 'Seleziona esercizio') }}</span>
                <ChevronDown class="w-3.5 h-3.5 text-slate-400" />
              </DropdownMenuTrigger>
              <DropdownMenuPortal>
                <DropdownMenuContent align="end" class="min-w-[180px]">
                  <DropdownMenuItem v-for="e in esercizi" :key="e.id" class="cursor-pointer" :class="{ 'font-semibold text-primary': e.id === esercizio?.id }" @click="selectEsercizio(e.id)">
                    {{ e.nome }}
                  </DropdownMenuItem>
                </DropdownMenuContent>
              </DropdownMenuPortal>
            </DropdownMenu>
            <div v-else class="inline-flex h-8 items-center justify-center gap-2 px-3 rounded-lg bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 shadow-sm text-xs font-medium">
              <Calendar class="w-3.5 h-3.5 text-slate-400" />
              <span data-testid="nome-esercizio" class="text-slate-700 dark:text-slate-300">{{ nomeDellEsercizio(esercizio.nome, esercizio.nome) }}</span>
            </div>
          </template>
          </slot>
        </template>

        <a v-if="videoUrl" :href="videoUrl" target="_blank" class="inline-flex h-8 items-center gap-2 text-xs font-bold px-3 py-2 rounded-lg bg-red-50 text-red-600 hover:bg-red-100 border border-red-100 transition-colors dark:bg-red-950/30 dark:text-red-400">
          <PlayCircle class="w-3.5 h-3.5" />
          Video guida
        </a>

        <!-- Menu Guide Multiple -->
        <DropdownMenu v-if="textGuides && textGuides.length > 0">
          <DropdownMenuTrigger class="inline-flex h-8 items-center gap-2 text-xs font-bold px-3 py-2 rounded-lg bg-indigo-50 text-indigo-600 hover:bg-indigo-100 border border-indigo-100 transition-colors dark:bg-indigo-950/30 dark:text-indigo-400 outline-none">
            <BookOpen class="w-3.5 h-3.5" />
            Guide
            <ChevronDown class="w-3.5 h-3.5 opacity-70" />
          </DropdownMenuTrigger>
          <DropdownMenuPortal>
            <DropdownMenuContent align="end" class="min-w-[200px]">
              <DropdownMenuLabel class="text-xs font-bold text-slate-500 uppercase tracking-wider">Guide disponibili</DropdownMenuLabel>
              <DropdownMenuSeparator />
              <DropdownMenuItem
                v-for="guide in textGuides"
                :key="guide.id"
                @click="$emit('open-text-guide', guide.id)"
                class="cursor-pointer text-sm font-medium"
              >
                {{ guide.title }}
              </DropdownMenuItem>
            </DropdownMenuContent>
          </DropdownMenuPortal>
        </DropdownMenu>

        <!-- Bottone singola guida (legacy support) -->
        <PulsanteGuida v-else-if="hasTextGuide" :testo="textGuideTitle || 'Guida'" @click="$emit('open-text-guide')" />

        <StoriaDellaScheda v-if="storia" :tipo="storia.tipo" :id="storia.id ?? null" />

        <slot name="actions"></slot>

        <template v-if="condominio">
          <Link
            :href="generatePath('dashboard')"
            class="inline-flex h-8 items-center justify-center gap-2 px-3 rounded-lg bg-slate-900 dark:bg-slate-700 border border-slate-800 shadow-sm text-xs font-medium text-white hover:bg-slate-800 dark:hover:bg-slate-600 transition-colors"
          >
            <CornerLeftUp class="w-3.5 h-3.5 text-green-500" />
            Dashboard social
          </Link>
        </template>

        </div>
      </div>
    </div>

    <div v-if="hasBreadcrumbs || $slots.breadcrumb" class="pl-5 border-l-2 border-primary py-1">
        <div v-if="$slots['accanto-al-titolo']" data-testid="riga-del-titolo" class="flex flex-wrap items-center gap-x-3 gap-y-2">
          <h1 class="text-2xl font-extrabold text-slate-900 dark:text-white tracking-tight leading-none">
              {{ pageTitle }}
          </h1>
          <slot name="accanto-al-titolo" />
        </div>
        <h1 v-else class="text-2xl font-extrabold text-slate-900 dark:text-white tracking-tight leading-none">
            {{ pageTitle }}
        </h1>
        <p v-if="pageSubtitle" class="text-sm text-slate-500 dark:text-slate-400 mt-2 leading-relaxed max-w-4xl">
            {{ pageSubtitle }}
        </p>
    </div>

    <div
      v-if="guides.length > 0 && riquadriBrevi"
      data-testid="riquadri-brevi"
      class="grid grid-cols-1 md:grid-cols-3 gap-x-6 gap-y-3 px-4 py-3 rounded-xl border border-slate-200/60 bg-slate-50/50 dark:border-slate-800/50 dark:bg-slate-900/20"
    >
      <div v-for="(guide, index) in guides" :key="index" class="flex items-start gap-2.5">
        <div class="p-1 rounded-md border shrink-0" :class="colorStyles[guide.colorVariant] || colorStyles.slate">
          <component :is="guide.icon" class="w-3.5 h-3.5" />
        </div>
        <div class="min-w-0">
          <div class="text-[13px] font-semibold leading-5 text-slate-900 dark:text-white">{{ guide.title }}</div>
          <p class="text-xs leading-[1.45] text-slate-600 dark:text-slate-400">{{ guide.description }}</p>
          <Link v-if="guide.link" :href="guide.link.href" class="text-xs font-semibold text-primary hover:underline">{{ guide.link.label }}</Link>
        </div>
      </div>
    </div>

    <div
      v-else-if="guides.length > 0"
      class="grid grid-cols-1 md:grid-cols-3 gap-6 p-6 rounded-2xl border border-slate-200/60 bg-slate-50/50 dark:border-slate-800/50 dark:bg-slate-900/20"
    >
      <div v-for="(guide, index) in guides" :key="index" class="space-y-3 relative" :class="{ 'md:px-6 md:border-l border-slate-200 dark:border-slate-800': index > 0 }">
        <div class="flex items-center gap-3">
          <div class="p-1.5 rounded-md border" :class="colorStyles[guide.colorVariant] || colorStyles.slate">
            <component :is="guide.icon" class="w-4 h-4" />
          </div>
          <span class="font-bold text-slate-900 dark:text-white text-sm tracking-tight uppercase">{{ guide.title }}</span>
        </div>
        <p class="text-[13px] text-slate-500 dark:text-slate-400 leading-relaxed">
          {{ guide.description }}
        </p>
        <Link
          v-if="guide.link"
          :href="guide.link.href"
          class="inline-flex items-center gap-1 text-[13px] font-semibold text-primary hover:underline"
        >
          {{ guide.link.label }}
          <ChevronRight class="w-3 h-3" />
        </Link>
      </div>
    </div>

  </div>
</template>
