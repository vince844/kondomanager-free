<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * «Apri gli esercizi»: la fila dei condomini con l'esercizio in corso già finito, da aprire uno alla volta con il wizard (1.13.0-beta.2; tappa 4b,
 * decisioni 1109 e 1173; Coda 990, decisione 1195), come la bozza approvata (`docs/design/apri_gli_esercizi_fila_dei_wizard_bozza.html`), nella grafica
 * nuova del wizard «Apri il 2027».
 *
 * - **Niente apertura in blocco:** la pagina non apre niente. Ogni riga da aprire ha «Apri col wizard»; la barra in fondo «Apri il prossimo», il primo da
 *   aprire nell'ordine della pagina, con il suo posto («2 di 6»). Il wizard torna qui dopo il clic.
 * - **La tabella:** il condominio, l'esercizio da chiudere con il giorno in cui è finito, quanti controlli del passo 1 sono da guardare (nessuno ferma
 *   l'apertura), lo stato («Da aprire» o «Aperto oggi») e i collegamenti. Niente gestioni né preventivo: sono nel wizard.
 * - **Aperto oggi:** la riga tiene «Scarica il riepilogo» e «Crea il piano rate». Tornati dal wizard non c'è una riga verde in cima: i collegamenti sono
 *   nella tabella (Vincenzo, 07/12/2026, decisione 1199).
 * - **Una riga con l'avviso** (più d'un esercizio in corso, o i controlli che non si leggono) non è mai il prossimo.
 *
 * Chi è da aprire e chi è aperto oggi lo dice il server (`AperturaInBlocco::fila`); qui niente si ricalcola.
 */
import { computed, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { BookOpen, CalendarPlus, ChevronLeft, Download, ListOrdered } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import AperturaInBloccoGuide from '@/components/guides/AperturaInBloccoGuide.vue';
import { AMBRA, BADGE, BARRA_IN_FONDO, COLLEGAMENTO, GRIGIO, PULSANTE_CHIARO, PULSANTE_NERO, RIQUADRO, VERDE } from '@/lib/gestionale/esercizi/graficaNuova';
import {
  fraseDeiControlli, fraseDeiNonFiniti, fraseDellaTesta, fraseDellEsercizio, fraseSenzaProssimo, posto, prossimo, type Riga,
} from '@/lib/gestionale/esercizi/aperturaInBlocco';

const props = defineProps<{
  /** Un condominio per riga, per nome: i da aprire e gli aperti oggi insieme, divisi da `stato`. */
  righe: Riga[];
  /** I condomini con l'esercizio in corso non ancora finito: non sono in elenco, e si dicono in una nota. */
  non_finiti: number;
  /** L'elenco dei condomini, dove si torna. */
  elenco: string;
}>();

const mostraGuida = ref(false);

const daAprire = computed(() => props.righe.filter((r) => r.stato === 'da_aprire').length);
const apertiOggi = computed(() => props.righe.length - daAprire.value);
const ilProssimo = computed(() => prossimo(props.righe));
const percentuale = computed(() => (props.righe.length ? Math.round((apertiOggi.value / props.righe.length) * 100) : 0));
/** La nota in fondo: i non finiti, se ce ne sono, e che cosa conta «Controlli». */
const nota = computed(() => [fraseDeiNonFiniti(props.non_finiti), '«Controlli» conta quelli da guardare nel primo passo del wizard: nessuno ferma l\'apertura.']
  .filter(Boolean).join(' '));
</script>

<template>
  <Head title="Apri gli esercizi" />

  <AppLayout :breadcrumbs="[]">
    <div class="space-y-3 px-4 pt-4 pb-8 sm:space-y-4 sm:px-6 sm:pt-8" data-testid="pagina-apri-gli-esercizi">
      <h1 class="sr-only">Apri gli esercizi</h1>

      <!-- In alto: «‹ Torna ai condomini» a sinistra, «Guida» nera a destra -->
      <div class="flex flex-wrap items-center justify-between gap-2" data-testid="riga-in-alto">
        <Link :href="elenco" data-azione="torna" :class="PULSANTE_CHIARO">
          <ChevronLeft class="size-3.5 shrink-0" aria-hidden="true" />
          <span>Torna ai condomini</span>
        </Link>
        <button type="button" data-azione="guida" :class="PULSANTE_NERO" @click="mostraGuida = true">
          <BookOpen class="size-3.5 shrink-0" aria-hidden="true" />
          <span>Guida</span>
        </button>
      </div>

      <section :class="RIQUADRO" data-testid="apri-gli-esercizi">
        <div class="px-4 pt-3.5 pb-2.5">
          <h2 class="text-[15px] font-semibold text-foreground">Apri gli esercizi</h2>
          <p class="mt-0.5 max-w-2xl text-xs text-muted-foreground" data-testid="testa">{{ fraseDellaTesta(daAprire, righe.length) }}</p>
        </div>

        <!-- Gli aperti oggi, con la barra -->
        <div v-if="righe.length" class="px-4 pb-3" data-testid="aperti-oggi">
          <b class="text-[13px] font-semibold text-foreground tabular-nums" data-testid="conta-aperti">Aperti oggi: {{ apertiOggi }} di {{ righe.length }}</b>
          <div class="mt-1.5 h-1.5 max-w-md overflow-hidden rounded-full bg-muted" role="progressbar" :aria-valuenow="apertiOggi" aria-valuemin="0"
            :aria-valuemax="righe.length" :aria-label="`Aperti oggi: ${apertiOggi} di ${righe.length}`">
            <span class="block h-full bg-emerald-600 dark:bg-emerald-400" :style="{ width: `${percentuale}%` }" data-testid="riempimento" />
          </div>
        </div>

        <!-- La tabella: l'intestazione dal tablet in su; al telefono ogni riga va a capo, con le etichette davanti ai valori. Ogni riga è una griglia a sé:
             le colonne hanno misure fisse, come la bozza, perché i due collegamenti di una riga «Aperto oggi» non la allarghino solo lì (prova a video, 08/12). -->
        <div v-if="righe.length" class="hidden grid-cols-[minmax(0,1.25fr)_minmax(0,1.35fr)_118px_132px_150px] gap-x-3.5 border-t border-border bg-muted/50 px-4 py-1.5 text-xs text-muted-foreground md:grid"
          data-testid="intestazione">
          <span>Condominio</span><span>L'esercizio da chiudere</span><span>Controlli</span><span>Stato</span><span />
        </div>
        <div v-for="r in righe" :key="r.condominio_id" :data-condominio="r.condominio_id" :data-stato="r.stato"
          class="grid grid-cols-[minmax(0,1fr)_auto] items-start gap-x-3 gap-y-1 border-t border-border px-4 py-2.5 md:grid-cols-[minmax(0,1.25fr)_minmax(0,1.35fr)_118px_132px_150px] md:items-center md:gap-x-3.5"
          :class="r.stato === 'aperto_oggi' ? 'bg-emerald-50/40 dark:bg-emerald-950/20' : ''">
          <span class="min-w-0 text-sm font-semibold break-words text-foreground" data-testid="nome">{{ r.nome }}</span>
          <span class="col-span-2 min-w-0 text-[13px] break-words text-foreground md:col-span-1" data-testid="esercizio">
            <span class="text-xs text-muted-foreground md:hidden">Da chiudere: </span>{{ r.uscente.nome }}
            <span class="text-xs text-muted-foreground"> · {{ fraseDellEsercizio(r) }}</span>
          </span>
          <span class="text-[13px]" data-testid="controlli">
            <template v-if="r.stato === 'da_aprire'">
              <span class="text-xs text-muted-foreground md:hidden">Controlli: </span>
              <span v-if="r.da_guardare" :class="[BADGE, AMBRA]">{{ fraseDeiControlli(r.da_guardare) }}</span>
              <span v-else-if="r.da_guardare === 0" class="text-xs text-muted-foreground">{{ fraseDeiControlli(0) }}</span>
            </template>
          </span>
          <span data-testid="stato">
            <span :class="[BADGE, r.stato === 'aperto_oggi' ? VERDE : GRIGIO]">{{ r.stato === 'aperto_oggi' ? 'Aperto oggi' : 'Da aprire' }}</span>
          </span>
          <div class="col-span-2 flex flex-wrap items-center gap-x-3 gap-y-1.5 md:col-span-1 md:gap-x-2 md:justify-end" data-testid="azioni">
            <template v-if="r.stato === 'aperto_oggi'">
              <a v-if="r.riepilogo" :href="r.riepilogo" target="_blank" rel="noopener" :class="[COLLEGAMENTO, 'inline-flex items-center gap-1']" data-azione="scarica-il-riepilogo">
                <Download class="size-3.5 shrink-0" aria-hidden="true" />Scarica il riepilogo
              </a>
              <Link v-if="r.piano_rate" :href="r.piano_rate" :class="[COLLEGAMENTO, 'inline-flex items-center gap-1']" data-azione="crea-il-piano-rate">
                <ListOrdered class="size-3.5 shrink-0" aria-hidden="true" />Crea il piano rate
              </Link>
            </template>
            <Link v-else-if="r.wizard" :href="r.wizard" :class="ilProssimo?.condominio_id === r.condominio_id ? PULSANTE_NERO : PULSANTE_CHIARO" data-azione="apri-col-wizard">
              <CalendarPlus class="size-3.5 shrink-0" aria-hidden="true" />Apri col wizard
            </Link>
          </div>
          <p v-if="r.avviso" class="col-span-2 text-xs break-words text-amber-800 md:col-span-5 dark:text-amber-300" data-testid="avviso-della-riga">{{ r.avviso }}</p>
        </div>

        <p class="border-t border-border px-4 pt-2.5 pb-3 text-xs text-muted-foreground" data-testid="nota">{{ nota }}</p>

        <!-- La barra in fondo: il prossimo della fila -->
        <div :class="BARRA_IN_FONDO" data-testid="barra">
          <template v-if="ilProssimo">
            <span class="min-w-0 flex-1 text-xs text-muted-foreground" data-testid="frase-della-barra">
              Prossimo: <b class="font-semibold text-foreground">{{ ilProssimo.nome }}</b> ({{ posto(righe) }})
            </span>
            <Link :href="ilProssimo.wizard ?? elenco" :class="PULSANTE_NERO" data-azione="apri-il-prossimo">
              <CalendarPlus class="size-3.5 shrink-0" aria-hidden="true" />Apri il prossimo
            </Link>
          </template>
          <template v-else>
            <span class="min-w-0 flex-1 text-xs text-muted-foreground" data-testid="frase-della-barra">{{ fraseSenzaProssimo(righe) }}</span>
            <Link :href="elenco" :class="PULSANTE_CHIARO" data-azione="torna-in-fondo">
              <ChevronLeft class="size-3.5 shrink-0" aria-hidden="true" />Torna ai condomini
            </Link>
          </template>
        </div>
      </section>
    </div>

    <AperturaInBloccoGuide v-model:open="mostraGuida" />
  </AppLayout>
</template>
