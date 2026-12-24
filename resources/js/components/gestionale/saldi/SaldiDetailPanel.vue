<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">

import { computed, ref } from "vue";
import { router, usePage } from "@inertiajs/vue3";
import { useCurrencyFormatter } from "@/composables/useCurrencyFormatter";
import { euroConSegno } from "@/lib/gestionale/euroConMeno";
import { Pencil, Trash2, Lock, Plus, Users, Coins, TrendingUp, TrendingDown, ChevronDown, Building2, User, AlertTriangle } from "lucide-vue-next";
import MoneyInput from '@/components/MoneyInput.vue';
// Coda 1115: la scritta del riporto porta al conguaglio dell'anno approvato, sulla persona.
import ScrittaDelRiporto from '@/components/gestionale/ScrittaDelRiporto.vue';
import { unformat } from 'v-money3';
import vSelect from "vue-select";
import type { ImmobileConSaldi, PassaggioLegabile } from "@/types/gestionale/saldi";
import type { Building } from "@/types/buildings";
import { etichettaRuolo } from "@/lib/gestionale/ruoli-immobile";
import { daScelta, etichettaOrigine, opzioniOrigine, type EsercizioDellOrigine } from "@/lib/gestionale/debiti/originePregresso";

const props = defineProps<{
  immobile: ImmobileConSaldi;
  gestioni: any[];
  esercizio: any;
  condominio: Building;
  valoriInCentesimi?: boolean;
  /** Gli esercizi del condominio, per l'origine del pregresso; la frase accanto al campo. */
  esercizi?: EsercizioDellOrigine[];
  fraseOrigine?: string;
  /** La pagina mostra un esercizio terminato (decisione 1105): i saldi si correggono, ma non se ne aggiungono. */
  terminato?: boolean;
}>();
// «Dichiara l'origine» di un saldo: la finestra sta nella pagina, che la usa anche in blocco.
const emit = defineEmits<{ (e: 'dichiara-origine', saldoId: number): void }>();

// Opzioni per l'input valuta (Standard Italiano)
const moneyOptions = ref({
  prefix: '',              
  suffix: '',              
  thousands: '.',          
  decimal: ',',          
  precision: 2, 
  disableNegative: true, 
  allowBlank: false,
  masked: true 
});

// Opzioni per l'editing inline.
// `disableNegative` resta true come nell'inserimento: in questo pannello il segno
// non si digita MAI, lo decide la colonna (Crediti / Debiti). Prima qui era false,
// quindi il meno si poteva scrivere — ma saveEdit() applicava comunque Math.abs()
// e riapplicava il segno della colonna: chi modificava un debito digitando "-100"
// per trasformarlo in credito otteneva un debito di 100, senza alcun avviso.
const moneyOptionsInline = ref({
  ...moneyOptions.value,
  disableNegative: true
});

const { euro } = useCurrencyFormatter({ 
  fromCents: props.valoriInCentesimi ?? false,
  showSpaceAfterSign: true 
});

const openGestioni = ref<Set<number>>(new Set());
const showLockedInfoModal = ref(false); // Flag per la modale di spiegazione lucchetto

// Il saldo su cui è stato cliccato il lucchetto: serve a dire QUALE piano rate lo
// tiene, invece di mostrare una spiegazione generica che l'utente deve indovinare.
const saldoBloccatoSelezionato = ref<any>(null);

const pianoCheTieneIlLucchetto = computed(() => saldoBloccatoSelezionato.value?.piano_rate ?? null);

/** Un lucchetto senza titolare: nessun piano lo rivendica, si può riaprire a mano. */
const lucchettoSenzaTitolare = computed(() =>
  !!saldoBloccatoSelezionato.value && !saldoBloccatoSelezionato.value.piano_rate_id
);

/** Una gamba del conguaglio di un passaggio (B2): la modale spiega, senza «Sblocca» e senza «annulla l'emissione». */
const lucchettoDiConguaglio = computed(() => !!saldoBloccatoSelezionato.value?.e_conguaglio);
/** 1.11.0-beta.44: fra le righe di un passaggio, quelle dell'arretrato di una successione, che si tolgono solo annullando il passaggio. */
const lucchettoDellArretrato = computed(() => !!saldoBloccatoSelezionato.value?.e_arretrato);
/** Giro sulle correzioni (GC8): una gamba della coppia di una successione con l'arretrato agli eredi, che non si annulla da sola. */
const lucchettoDelConguaglioConArretrato = computed(() => !!saldoBloccatoSelezionato.value?.e_conguaglio_con_arretrato);
/** Ultima revisione (UE7): una riga di un passaggio precedente fra le fonti dell'arretrato di una successione. */
const lucchettoDiUnaFonte = computed(() => !!saldoBloccatoSelezionato.value?.e_fonte_arretrato && !!saldoBloccatoSelezionato.value?.e_conguaglio);
const dataPassaggio = (iso?: string | null) => (iso ? String(iso).slice(0, 10).split('-').reverse().join('/') : '—');
// La rete sotto le azioni: il 422 di «Modifica»/«Elimina» (chiave `saldo`) non aveva nessun lettore qui (verifica S5, R4).
// `usePage()` è indefinito fuori da un'app Inertia (i test montano il componente da solo): si legge con prudenza.
const page = usePage<{ errors?: Record<string, string> }>() as { props?: { errors?: Record<string, string> } } | undefined;
const erroreSaldo = computed(() => page?.props?.errors?.saldo ?? null);

/**
 * Nel terminato (decisione 1105) il saldo che un piano ha preso si corregge dal piano, non da qui: niente matita né cestino, e il lucchetto dice quale piano.
 * Lo stesso predicato del server (`Saldo::fraseDellEsercizio`).
 */
function presoNelTerminato(saldo: any): boolean {
  return !!props.terminato && !saldo.fornitore_id && (saldo.piano_rate_id != null || !!saldo.is_applicato);
}
function fraseDelPreso(saldo: any): string {
  return `${saldo.piano_rate?.nome ? `Il piano rate «${saldo.piano_rate.nome}»` : 'Un piano rate'} ha già preso questo saldo: si corregge dal piano.`;
}

function apriModaleLucchetto(saldo: any) {
  saldoBloccatoSelezionato.value = saldo;
  showLockedInfoModal.value = true;
}

function sbloccaSaldo() {
  const saldo = saldoBloccatoSelezionato.value;
  if (!saldo) return;
  if (!confirm('Nessun piano rate risulta contenere questo saldo. Vuoi riaprirlo?')) return;

  router.post(
    route('admin.gestionale.saldi.sblocca', { condominio: props.condominio.id, saldo: saldo.id }),
    {},
    { preserveScroll: true, onSuccess: () => { showLockedInfoModal.value = false; } }
  );
}

function toggleGestione(id: number) {
  if (openGestioni.value.has(id)) openGestioni.value.delete(id);
  else                             openGestioni.value.add(id);
}

const editingSaldoId = ref<number | null>(null);
const editingAmount  = ref<string>('');

// Helper sicuro per le iniziali
function initials(nome?: string, cognome?: string): string {
  const n = nome ? nome.charAt(0) : '';
  const c = cognome ? cognome.charAt(0) : '';
  return (n + c).toUpperCase() || '?';
}

interface SaldoItem { saldo: any; anagrafica: any; isSolidale: boolean; }
interface GestioneGroup {
  gestione: any;
  crediti: SaldoItem[];
  debiti:  SaldoItem[];
  totaleCrediti: number;
  totaleDebiti:  number;
  netto: number;
  /** Contiene saldi assorbiti da un piano non ancora emesso: correggibili, ma da ricalcolare. */
  daRicalcolare: boolean;
}

const gestioniGroups = computed<GestioneGroup[]>(() =>
  props.gestioni.map(g => {
    const crediti: SaldoItem[] = [];
    const debiti:  SaldoItem[] = [];

    if (props.immobile && props.immobile.saldi) {
      props.immobile.saldi
        .filter((s: any) => s.gestione_id == g.id)
        .forEach((saldo: any) => {
          
          const isSolidale = saldo.anagrafica_id == null;
          const anagrafica = saldo.anagrafica || { nome: 'Intero Immobile' };
          const importo = saldo.saldo_iniziale ?? 0;
          
          if (importo > 0) {
            debiti.push({ saldo, anagrafica, isSolidale });
          } else {
            crediti.push({ saldo, anagrafica, isSolidale });
          }
        });
    }

    const totaleCrediti = Math.abs(crediti.reduce((s, c) => s + (c.saldo.saldo_iniziale ?? 0), 0));
    const totaleDebiti  = debiti.reduce( (s, d) => s + (d.saldo.saldo_iniziale ?? 0), 0);
    const netto = totaleDebiti - totaleCrediti;


    // Saldi che un piano ha già assorbito ma che restano correggibili, perché quel piano
    // non è ancora stato emesso. Sono il caso che la beta.44 rende di nuovo raggiungibile,
    // e vanno accompagnati da un avviso: correggerli non aggiorna da solo le quote già
    // generate — serve «Ricalcola» sul piano.
    // Le righe del conguaglio di un passaggio (B2) non sono correggibili a mano: l'avviso non le riguarda.
    const daRicalcolare = [...crediti, ...debiti]
      .some(r => !r.saldo.e_bloccato && !r.saldo.e_conguaglio && r.saldo.piano_rate_id !== null);

    return { gestione: g, crediti, debiti, totaleCrediti, totaleDebiti, netto, daRicalcolare }; 
  })
);

const totaleCrediti = computed(() => gestioniGroups.value.reduce((s, g) => s + g.totaleCrediti, 0));
const totaleDebiti  = computed(() => gestioniGroups.value.reduce((s, g) => s + g.totaleDebiti,  0));
const netto         = computed(() => totaleDebiti.value - totaleCrediti.value);

// ── Actions Modifica Inline ────────────────────────────────────────────────
function startEdit(saldo: any) {
  editingSaldoId.value = saldo.id;
  const importoInEuro = Math.abs(saldo.saldo_iniziale ?? 0) / 100;
  editingAmount.value  = importoInEuro.toFixed(2);
}

function saveEdit(saldo: any, tipo: 'credito' | 'debito') {
  const rawValue = unformat(editingAmount.value, moneyOptionsInline.value);
  // Math.abs resta come difesa: il campo non accetta il meno, ma se un domani
  // un valore negativo arrivasse comunque qui, il segno deve continuare a essere
  // quello della colonna e non quello digitato.
  let cents = Math.round(Math.abs(Number(rawValue)) * 100);

  if (tipo === 'credito') {
    cents = -cents; 
  }

  router.patch(
    route('admin.gestionale.saldi.update', { condominio: props.condominio.id, saldo: saldo.id }),
    { saldo_iniziale: cents, gestione_id: saldo.gestione_id },
    { preserveScroll: true, onSuccess: () => { editingSaldoId.value = null; } }
  );
}

function cancelEdit() { editingSaldoId.value = null; }

function deleteSaldo(saldo: any) {
  if (!confirm('Eliminare questo saldo?')) return;
  router.delete(
    route('admin.gestionale.saldi.destroy', { condominio: props.condominio.id, saldo: saldo.id }),
    { preserveScroll: true }
  );
}

const showAddModal = ref(false);
const modalForm = ref({
  gestioneId: null as number | null,
  tipo: 'debito' as 'credito' | 'debito',
  targetType: 'solidale' as 'solidale' | 'personale',
  anagraficaId: null as number | null,
  importo: '',
  // 1.11.0-beta.53: «Legato a un passaggio», spento di partenza; il passaggio lo sceglie l'amministratore, senza preselezioni.
  legato: false,
  passaggioId: null as number | null,
  // L'origine del pregresso (1.12.0-beta.4): facoltativa, senza una risposta già scelta.
  origine: '',
  // La nota, facoltativa (1231 (2), 1234): perché c'è questo saldo; si legge accanto all'importo.
  nota: '',
});

// Chi ha già un saldo sulla gestione. Il server (`CreateSaldoRequest`) non conta né le righe che un passaggio ha scritto
// (`subentro_id`) né quelle legate a un passaggio (`passaggio_id`) né il riporto di una chiusura (`chiusura_id`): chi ha solo righe così può avere accanto il suo saldo manuale.
function idConUnSaldo(gestioneId: number | null): number[] {
  return props.immobile.saldi
    .filter((s: any) => s.gestione_id == gestioneId && s.anagrafica_id != null && s.subentro_id == null && s.passaggio_id == null && !s.chiusura_id)
    .map((s: any) => s.anagrafica_id);
}

// Un saldo per l'intero immobile (senza persona) sulla gestione: il server (`CreateSaldoRequest`) ne ammette uno solo, e non conta né le
// righe che un passaggio ha scritto né quelle legate a un passaggio.
function haUnSaldoSolidale(gestioneId: number | null): boolean {
  return props.immobile.saldi.some((s: any) => s.gestione_id == gestioneId && s.anagrafica_id == null && s.subentro_id == null && s.passaggio_id == null && !s.chiusura_id);
}

/** I passaggi a cui legare una riga di questa unità, come li manda il server (dal più recente registrato). */
const passaggiLegabili = computed<PassaggioLegabile[]>(() => props.immobile.passaggi_legabili ?? []);

/** Una riga legata è di una persona: l'interruttore conta solo con «Soggetto specifico». */
const legato = computed(() => modalForm.value.targetType === 'personale' && modalForm.value.legato);

/** La voce del selettore: «la vendita del 1 ottobre 2026 (Ugo, Elsa) · c'è una parte da regolare a mano». */
function vocePassaggio(p: PassaggioLegabile): string {
  return `${p.parole}${p.persone.length > 0 ? ` (${p.persone.join(', ')})` : ''}${p.con_parte_a_mano ? ' · c\'è una parte da regolare a mano' : ''}`;
}

/** Acceso o spento, la scelta riparte da capo: nessun passaggio e nessuna persona già scelti. */
function cambiaLegato() {
  modalForm.value.passaggioId = null;
  modalForm.value.anagraficaId = null;
  erroreModale.value = null;
}

// Il rifiuto del server alla richiesta del modale (un secondo saldo per l'intero immobile o per la stessa persona, un importo non valido):
// si legge qui, nel modale, che resta aperto.
const erroreModale = ref<string | null>(null);
/** Un invio è in corso: il pulsante «Salva» è spento e un secondo clic non parte (Coda 323). */
const inviando = ref(false);

function openAddModal(gestioneId: number, tipo: 'credito' | 'debito') {
  const idAssegnati = idConUnSaldo(gestioneId);

  const liberi = props.immobile.anagrafiche?.filter(a => !idAssegnati.includes(a.id)) || [];

  erroreModale.value = null;
  modalForm.value = {
    gestioneId,
    tipo,
    // Dove l'intero immobile ha già il suo saldo la scelta di partenza è la persona.
    targetType: haUnSaldoSolidale(gestioneId) ? 'personale' : 'solidale',
    anagraficaId: liberi.length === 1 ? liberi[0].id : null,
    importo: '',
    legato: false,
    passaggioId: null,
    origine: '',
    nota: '',
  };
  showAddModal.value = true;
}

const saldoSolidaleEsiste = computed(() => haUnSaldoSolidale(modalForm.value.gestioneId));

const anagraficheDisponibili = computed(() => {
  if (!modalForm.value.gestioneId || !props.immobile.anagrafiche) return [];
  // Una riga legata non occupa il posto: si offrono tutte le persone dell'unità, anche chi ha già un saldo.
  if (legato.value) return props.immobile.anagrafiche;

  const idAssegnati = idConUnSaldo(modalForm.value.gestioneId);

  return props.immobile.anagrafiche.filter(a => !idAssegnati.includes(a.id));
});

function closeAddModal() {
  showAddModal.value = false;
}

function submitAddModal() {
  if (inviando.value) return;
  if (!modalForm.value.importo || !modalForm.value.gestioneId) return;
  
  if (modalForm.value.targetType === 'personale' && !modalForm.value.anagraficaId) {
      alert('Seleziona un soggetto per il debito/credito personale.');
      return;
  }
  if (legato.value && !modalForm.value.passaggioId) return;

  const rawValue = unformat(modalForm.value.importo, moneyOptions.value);
  
  let cents = Math.round(Number(rawValue) * 100);
  if (isNaN(cents)) cents = 0;
  
  const finalCents = modalForm.value.tipo === 'credito' ? -cents : cents;

  erroreModale.value = null;
  inviando.value = true;
  router.post(
    route('admin.gestionale.saldi.store', { condominio: props.condominio.id }),
    {
      anagrafica_id:  modalForm.value.targetType === 'solidale' ? null : modalForm.value.anagraficaId,
      immobile_id:    props.immobile.id,
      gestione_id:    modalForm.value.gestioneId,
      saldo_iniziale: finalCents,
      ...(modalForm.value.nota.trim() ? { descrizione: modalForm.value.nota.trim() } : {}),
      ...(legato.value ? { passaggio_id: modalForm.value.passaggioId } : {}),
      ...(modalForm.value.tipo === 'debito' && daScelta(modalForm.value.origine).origine
        ? { origine_dichiarata: daScelta(modalForm.value.origine).origine, esercizio_origine_id: daScelta(modalForm.value.origine).esercizio_origine_id }
        : {}),
    },
    {
      preserveScroll: true,
      onFinish: () => { inviando.value = false; },
      onSuccess: () => closeAddModal(),
      // Qualunque campo dia il rifiuto, il modale lo mostra: `anagrafica_id` (un saldo c'è già), `saldo_iniziale`, `passaggio_id`, `error`.
      onError: (errors: Record<string, string>) => {
        erroreModale.value = Array.from(new Set(Object.values(errors).filter(Boolean))).join(' ') || null;
      },
    }
  );
}

</script>

<template>
  <div class="p-6 space-y-6 relative">
    <div v-if="erroreSaldo" role="alert" class="mb-3 rounded-lg border border-rose-200 bg-rose-50 dark:border-rose-900/40 dark:bg-rose-900/10 px-4 py-3 text-sm text-rose-900 dark:text-rose-200 flex items-start gap-2">
      <AlertTriangle class="w-4 h-4 mt-0.5 shrink-0" /><span>{{ erroreSaldo }}</span>
    </div>

    <div class="flex items-start justify-between gap-4 flex-wrap">
      <div>
        <h2 class="text-xl font-bold text-slate-900 dark:text-white tracking-tight">
          {{ immobile.nome }}
          <span v-if="immobile.interno" class="font-normal text-slate-400 dark:text-slate-500 text-base"> · Int. {{ immobile.interno }}</span>
        </h2>
        <p class="text-xs text-slate-400 mt-0.5">
          <span v-if="immobile.palazzina">Palazzina {{ immobile.palazzina.name }}</span>
          <span v-if="immobile.scala"> · Scala {{ immobile.scala.name }}</span>
        </p>
      </div>

      <div class="flex items-center gap-2 flex-wrap">
        <div class="flex flex-col items-end px-3 py-2 rounded-lg border border-emerald-100 bg-emerald-50 dark:bg-emerald-900/20 dark:border-emerald-800/40 min-w-[100px]">
          <span class="text-[10px] font-bold uppercase tracking-widest text-emerald-600 dark:text-emerald-400 flex items-center gap-1">
            <TrendingUp class="w-3 h-3" /> Crediti
          </span>
          <span class="text-sm font-semibold text-emerald-700 dark:text-emerald-300 mt-0.5">
            {{ euro(totaleCrediti) }}
          </span>
        </div>

        <div class="flex flex-col items-end px-3 py-2 rounded-lg border border-red-100 bg-red-50 dark:bg-red-900/20 dark:border-red-800/40 min-w-[100px]">
          <span class="text-[10px] font-bold uppercase tracking-widest text-red-500 dark:text-red-400 flex items-center gap-1">
            <TrendingDown class="w-3 h-3" /> Debiti
          </span>
          <span class="text-sm font-semibold text-red-700 dark:text-red-300 mt-0.5">
            {{ euro(totaleDebiti) }}
          </span>
        </div>

        <div class="flex flex-col items-end px-3 py-2 rounded-lg border min-w-[100px]"
          :class="{
            'bg-red-50 border-red-200 dark:bg-red-900/20 dark:border-red-800/40': netto > 0,
            'bg-emerald-50 border-emerald-200 dark:bg-emerald-900/20 dark:border-emerald-800/40': netto < 0,
            'bg-slate-50 border-slate-200 dark:bg-slate-800 dark:border-slate-700': netto === 0,
          }">
          <span class="text-[10px] font-bold uppercase tracking-widest text-slate-500 dark:text-slate-400">Saldo netto</span>
          <span class="text-sm font-semibold mt-0.5"
            :class="{
              'text-red-700 dark:text-red-300': netto > 0,
              'text-emerald-700 dark:text-emerald-300': netto < 0,
              'text-slate-500': netto === 0,
            }">
            {{ euroConSegno(netto, euro) }}
          </span>
        </div>
      </div>
    </div>

    <div>
      <div class="flex items-center gap-2 mb-3">
        <Users class="w-3.5 h-3.5 text-slate-400" />
        <span class="text-[11px] font-bold uppercase tracking-widest text-slate-400">Soggetti associati</span>
        <div class="flex-1 h-px bg-slate-100 dark:bg-slate-800" />
      </div>
      <div class="flex flex-wrap gap-2">
        <!-- B2: una riga chiusa (chi ha venduto) resta qui perché i suoi saldi sono ancora dell'unità, ma si vede che è chiusa. -->
        <div v-for="a in immobile.anagrafiche" :key="a.pivot?.id ?? a.id" class="flex items-center gap-2 px-3 py-1.5 rounded-lg border shadow-sm"
             :class="a.pivot?.data_fine ? 'border-dashed border-slate-200 dark:border-slate-700 bg-slate-50/60 dark:bg-slate-800/30 opacity-80' : 'border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800/60'">
          <div class="w-7 h-7 rounded-full bg-indigo-50 dark:bg-indigo-900/40 flex items-center justify-center text-[11px] font-bold text-indigo-600 dark:text-indigo-300 shrink-0">
            {{ initials(a.nome, a.cognome) }}
          </div>
          <div>
            <p class="text-sm font-semibold text-slate-800 dark:text-slate-200 leading-tight">{{ a.nome }}</p>
            <p class="text-[10px] uppercase tracking-wider text-slate-400 leading-tight">{{ etichettaRuolo(a.pivot?.tipologia) }}<template v-if="a.pivot?.data_fine"> · fino al {{ String(a.pivot.data_fine).slice(0, 10).split('-').reverse().join('/') }}</template></p>
          </div>
        </div>
        <p v-if="!immobile.anagrafiche?.length" class="text-sm text-slate-400 italic">Nessun soggetto associato</p>
      </div>
    </div>

    <div>
      <div class="flex items-center gap-2 mb-3">
        <Coins class="w-3.5 h-3.5 text-slate-400" />
        <span class="text-[11px] font-bold uppercase tracking-widest text-slate-400">Saldi per gestione</span>
        <div class="flex-1 h-px bg-slate-100 dark:bg-slate-800" />
      </div>

      <div class="space-y-3">
        <div v-for="group in gestioniGroups" :key="group.gestione.id" class="rounded-xl border border-slate-200 dark:border-slate-700 overflow-hidden shadow-sm">

          <button type="button" @click="toggleGestione(group.gestione.id)"
            class="w-full flex items-center justify-between px-4 py-3 bg-slate-50 dark:bg-slate-800/60 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors"
            :class="{ 'border-b border-slate-200 dark:border-slate-700': openGestioni.has(group.gestione.id) }">
            <div class="flex items-center gap-2.5 min-w-0">
              <ChevronDown class="w-3.5 h-3.5 text-slate-400 shrink-0 transition-transform duration-200" :class="{ '-rotate-90': !openGestioni.has(group.gestione.id) }" />
              <span class="w-2 h-2 rounded-full shrink-0" :class="group.gestione.tipo === 'straordinaria' ? 'bg-amber-400' : 'bg-indigo-500'" />
              <span class="text-sm font-semibold text-slate-800 dark:text-slate-200 truncate">{{ group.gestione.nome }}</span>
              <span class="text-[10px] font-bold uppercase tracking-widest px-1.5 py-0.5 rounded shrink-0" :class="group.gestione.tipo === 'straordinaria' ? 'bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300' : 'bg-indigo-100 text-indigo-700 dark:bg-indigo-900/30 dark:text-indigo-300'">
                {{ group.gestione.tipo }}
              </span>
              <span class="text-[11px] text-slate-400 shrink-0 hidden sm:inline">{{ group.crediti.length + group.debiti.length }} {{ group.crediti.length + group.debiti.length === 1 ? 'voce' : 'voci' }}</span>
            </div>
            <span class="text-sm font-semibold shrink-0 ml-3"
              :class="{
                'text-red-600 dark:text-red-400': group.netto > 0,
                'text-emerald-600 dark:text-emerald-400': group.netto < 0,
                'text-slate-400': group.netto === 0,
              }">
              {{ euroConSegno(group.netto, euro) }}
            </span>
          </button>

            <div v-if="openGestioni.has(group.gestione.id) && group.daRicalcolare && !terminato"
                 class="flex items-start gap-2 px-3 py-2 text-[11px] leading-snug text-amber-800 dark:text-amber-300 bg-amber-50 dark:bg-amber-900/20 border-b border-amber-100 dark:border-amber-900/40">
              <AlertTriangle class="w-3.5 h-3.5 shrink-0 mt-px" />
              <span>
                Un piano rate ha già assorbito questi saldi ma <strong>non è ancora stato emesso</strong>, quindi sono ancora correggibili.
                Se li modifichi, ricordati di premere <strong>«Ricalcola»</strong> sul piano: le quote già generate restano quelle vecchie finché non lo fai.
              </span>
            </div>

          <Transition enter-active-class="transition-all duration-200 ease-out" enter-from-class="opacity-0 -translate-y-1" enter-to-class="opacity-100 translate-y-0" leave-active-class="transition-all duration-150 ease-in" leave-from-class="opacity-100 translate-y-0" leave-to-class="opacity-0 -translate-y-1">
            <div v-show="openGestioni.has(group.gestione.id)" data-testid="crediti-e-debiti" class="grid grid-cols-1 sm:grid-cols-2">

              <div class="p-4 border-b sm:border-b-0 sm:border-r border-slate-200 dark:border-slate-700">
                <p class="text-[10px] font-bold uppercase tracking-widest text-emerald-600 dark:text-emerald-400 mb-3 flex items-center gap-1.5">
                  <TrendingUp class="w-3 h-3" /> Crediti
                </p>

                <div class="space-y-1.5">
                  <div v-for="item in group.crediti" :key="item.saldo.id" class="flex items-center gap-2 px-2.5 py-2 rounded-md border transition-colors" :class="[item.saldo.e_riporto && 'flex-wrap', item.saldo.e_bloccato ? 'border-slate-100 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-800/30' : 'border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800/40 hover:border-slate-300']">
                    
                    <span class="flex-1 text-xs text-slate-600 dark:text-slate-400 truncate flex items-center gap-1.5">
                      <Building2 v-if="item.isSolidale" class="w-3 h-3 text-indigo-500 shrink-0" />
                      {{ item.anagrafica.nome }} {{ item.anagrafica.cognome }}
                      <span v-if="item.isSolidale" class="text-[9px] bg-indigo-100 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300 px-1 rounded uppercase tracking-widest font-bold ml-1">Art. 63</span>
                      <span v-if="item.saldo.e_riporto" data-testid="badge-riporto" class="text-[11px] bg-sky-100 text-sky-800 dark:bg-sky-900/40 dark:text-sky-300 px-1 rounded-md uppercase tracking-widest font-bold ml-1"
                            :title="item.saldo.frase_del_riporto">dal {{ item.saldo.riporto_anno }}</span>
                      <span v-if="item.saldo.e_legata" class="text-[9px] bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300 px-1 rounded uppercase tracking-widest font-bold ml-1"
                            :title="`Legato al passaggio: ${item.saldo.passaggio_in_parole}. Si toglie se annulli il passaggio; se un piano lo ha già assorbito, il passaggio non si annulla finché quel piano non è eliminato (il lucchetto si riapre).`">Passaggio</span>
                    </span>

                    <template v-if="editingSaldoId === item.saldo.id">
                      <MoneyInput
                        v-model="editingAmount"
                        :money-options="moneyOptionsInline"
                        class="w-20 text-xs text-right rounded border border-indigo-300 dark:border-indigo-600 bg-white dark:bg-slate-800 px-1 py-0.5 outline-none focus:ring-1 focus:ring-indigo-400"
                        @keyup.enter="saveEdit(item.saldo, 'credito')" 
                        @keyup.escape="cancelEdit"
                      />
                      <button 
                        @click="saveEdit(item.saldo, 'credito')" 
                        class="text-emerald-600 hover:text-emerald-700 transition-colors">
                        <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                          <path d="M20 6 9 17l-5-5"/>
                        </svg>
                      </button>
                      <button 
                        @click="cancelEdit" 
                        class="text-slate-400 hover:text-slate-600 transition-colors">
                        <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                          <path d="M18 6 6 18M6 6l12 12"/>
                        </svg>
                      </button>
                    </template>

                    <template v-else>
                      <span class="text-xs font-semibold text-emerald-700 dark:text-emerald-400 shrink-0">
                        {{ euro(Math.abs(item.saldo.saldo_iniziale)) }}
                      </span>
                      <span v-if="(item.saldo.origine === 'manuale' || item.saldo.e_riporto) && item.saldo.descrizione" data-testid="nota-del-saldo" class="min-w-0 text-xs text-slate-500 dark:text-slate-400" :class="item.saldo.e_riporto ? 'order-last basis-full' : 'truncate'" :title="item.saldo.descrizione"><ScrittaDelRiporto :testo="item.saldo.descrizione" :href="item.saldo.riporto_href" /></span>
                      <!-- 1.13.0-beta.3: il conguaglio riportato da una chiusura si toglie solo annullando l'approvazione: niente Modifica, Sblocca, Elimina. -->
                      <span v-if="item.saldo.e_riporto"
                            class="text-slate-400 shrink-0" data-testid="lucchetto-riporto"
                            :title="item.saldo.frase_del_riporto" :aria-label="item.saldo.frase_del_riporto">
                        <Lock class="w-3 h-3" />
                      </span>
                      <button v-else-if="item.saldo.e_conguaglio"
                              @click.prevent="apriModaleLucchetto(item.saldo)"
                              class="text-indigo-400 hover:text-indigo-600 transition-colors shrink-0"
                              :title="item.saldo.e_arretrato ? `Arretrato della successione del ${dataPassaggio(item.saldo.subentro?.decorrenza)}: si toglie annullando il passaggio` : `Conguaglio del passaggio del ${dataPassaggio(item.saldo.subentro?.decorrenza)}: le sue righe si tolgono insieme`">
                        <Lock class="w-3 h-3" />
                      </button>
                      <!-- Decisione 529: la coppia del versamento di un erede sul debito ereditato si toglie stornando l'incasso, non da qui. -->
                      <span v-else-if="item.saldo.e_versamento_erede"
                            class="text-slate-400 shrink-0" data-testid="lucchetto-versamento-erede"
                            title="Versamento di un erede sul debito ereditato, scritto con l'incasso: si toglie stornando l'incasso">
                        <Lock class="w-3 h-3" />
                      </span>
                      <button v-else-if="item.saldo.e_bloccato" 
                              @click.prevent="apriModaleLucchetto(item.saldo)" 
                              class="text-slate-400 hover:text-amber-500 transition-colors shrink-0" 
                              title="Saldo Bloccato">
                        <Lock class="w-3 h-3" />
                      </button>
                      <span v-else-if="presoNelTerminato(item.saldo)" class="text-slate-400 shrink-0" data-testid="preso-nel-terminato"
                            :title="fraseDelPreso(item.saldo)" :aria-label="fraseDelPreso(item.saldo)">
                        <Lock class="w-3 h-3" />
                      </span>
                      <template v-else>
                        <button @click="startEdit(item.saldo)" class="text-slate-300 hover:text-indigo-500 transition-colors shrink-0"><Pencil class="w-3 h-3" /></button>
                        <button @click="deleteSaldo(item.saldo)" class="text-slate-300 hover:text-red-500 transition-colors shrink-0"><Trash2 class="w-3 h-3" /></button>
                      </template>
                    </template>
                  </div>

                  <p v-if="group.crediti.length === 0" class="text-[11px] text-slate-400 italic px-2">Nessun credito registrato</p>

                  <button v-if="!terminato" @click="openAddModal(group.gestione.id, 'credito')" class="w-full mt-1 py-1.5 border border-dashed border-slate-200 dark:border-slate-700 rounded-md text-[11px] text-slate-400 flex items-center justify-center gap-1.5 hover:border-emerald-400 hover:text-emerald-600 hover:bg-emerald-50/50 dark:hover:bg-emerald-900/10 transition-all">
                    <Plus class="w-3 h-3" /> Aggiungi credito
                  </button>
                </div>

                <div class="mt-3 pt-2.5 border-t border-slate-100 dark:border-slate-800 text-right">
                  <span class="text-xs font-semibold text-emerald-700 dark:text-emerald-400">
                    Totale: {{ euro(group.totaleCrediti) }}
                  </span>
                </div>
              </div>

              <div class="p-4">
                <p class="text-[10px] font-bold uppercase tracking-widest text-red-500 dark:text-red-400 mb-3 flex items-center gap-1.5">
                  <TrendingDown class="w-3 h-3" /> Debiti
                </p>

                <div class="space-y-1.5">
                  <div v-for="item in group.debiti" :key="item.saldo.id" class="flex items-center gap-2 px-2.5 py-2 rounded-md border transition-colors" :class="[item.saldo.e_riporto && 'flex-wrap', item.saldo.e_bloccato ? 'border-slate-100 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-800/30' : 'border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800/40 hover:border-slate-300']">
                    
                    <span class="flex-1 text-xs text-slate-600 dark:text-slate-400 truncate flex items-center gap-1.5">
                      <Building2 v-if="item.isSolidale" class="w-3 h-3 text-indigo-500 shrink-0" />
                      {{ item.anagrafica.nome }} {{ item.anagrafica.cognome }}
                      <span v-if="item.isSolidale" class="text-[9px] bg-indigo-100 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300 px-1 rounded uppercase tracking-widest font-bold ml-1">Art. 63</span>
                      <span v-if="item.saldo.e_riporto" data-testid="badge-riporto" class="text-[11px] bg-sky-100 text-sky-800 dark:bg-sky-900/40 dark:text-sky-300 px-1 rounded-md uppercase tracking-widest font-bold ml-1"
                            :title="item.saldo.frase_del_riporto">dal {{ item.saldo.riporto_anno }}</span>
                      <span v-if="item.saldo.e_legata" class="text-[9px] bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300 px-1 rounded uppercase tracking-widest font-bold ml-1"
                            :title="`Legato al passaggio: ${item.saldo.passaggio_in_parole}. Si toglie se annulli il passaggio; se un piano lo ha già assorbito, il passaggio non si annulla finché quel piano non è eliminato (il lucchetto si riapre).`">Passaggio</span>
                    </span>

                    <template v-if="editingSaldoId === item.saldo.id">
                      <MoneyInput
                        v-model="editingAmount"
                        :money-options="moneyOptionsInline"
                        class="w-20 text-xs text-right rounded border border-indigo-300 dark:border-indigo-600 bg-white dark:bg-slate-800 px-1 py-0.5 outline-none focus:ring-1 focus:ring-indigo-400"
                        @keyup.enter="saveEdit(item.saldo, 'debito')" 
                        @keyup.escape="cancelEdit"
                      />
                      <button 
                        @click="saveEdit(item.saldo, 'debito')" 
                        class="text-emerald-600 hover:text-emerald-700 transition-colors">
                        <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                          <path d="M20 6 9 17l-5-5"/>
                        </svg>
                      </button>
                      <button 
                        @click="cancelEdit" 
                        class="text-slate-400 hover:text-slate-600 transition-colors">
                        <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                          <path d="M18 6 6 18M6 6l12 12"/>
                        </svg>
                      </button>
                    </template>

                    <template v-else>
                      <span class="text-xs font-semibold text-red-600 dark:text-red-400 shrink-0">
                        {{ euro(item.saldo.saldo_iniziale) }}
                      </span>
                      <!-- Decisione 1311: l'acconto versato prima che la gestione avesse una rata, accanto al debito. -->
                      <span v-if="item.saldo.frase_acconto" data-testid="acconto-del-saldo" class="shrink-0 rounded-md bg-amber-100 px-1.5 py-0.5 text-xs font-medium text-amber-800 dark:bg-amber-950/60 dark:text-amber-200">{{ item.saldo.frase_acconto }}</span>
                      <span v-if="(item.saldo.origine === 'manuale' || item.saldo.e_riporto) && item.saldo.descrizione" data-testid="nota-del-saldo" class="min-w-0 text-xs text-slate-500 dark:text-slate-400" :class="item.saldo.e_riporto ? 'order-last basis-full' : 'truncate'" :title="item.saldo.descrizione"><ScrittaDelRiporto :testo="item.saldo.descrizione" :href="item.saldo.riporto_href" /></span>
                      <!-- L'origine del pregresso: si dichiara anche su un saldo fermo, perché non tocca l'importo. -->
                      <button v-if="!item.saldo.e_riporto" type="button" data-testid="dichiara-origine" @click="emit('dichiara-origine', item.saldo.id)"
                              class="text-[10px] text-slate-400 hover:text-indigo-600 underline decoration-dotted shrink-0">
                        {{ etichettaOrigine(item.saldo, esercizi ?? []) }}
                      </button>
                      <!-- 1.13.0-beta.3: il conguaglio riportato da una chiusura si toglie solo annullando l'approvazione: niente Modifica, Sblocca, Elimina. -->
                      <span v-if="item.saldo.e_riporto"
                            class="text-slate-400 shrink-0" data-testid="lucchetto-riporto"
                            :title="item.saldo.frase_del_riporto" :aria-label="item.saldo.frase_del_riporto">
                        <Lock class="w-3 h-3" />
                      </span>
                      <button v-else-if="item.saldo.e_conguaglio"
                              @click.prevent="apriModaleLucchetto(item.saldo)"
                              class="text-indigo-400 hover:text-indigo-600 transition-colors shrink-0"
                              :title="item.saldo.e_arretrato ? `Arretrato della successione del ${dataPassaggio(item.saldo.subentro?.decorrenza)}: si toglie annullando il passaggio` : `Conguaglio del passaggio del ${dataPassaggio(item.saldo.subentro?.decorrenza)}: le sue righe si tolgono insieme`">
                        <Lock class="w-3 h-3" />
                      </button>
                      <!-- Decisione 529: la coppia del versamento di un erede sul debito ereditato si toglie stornando l'incasso, non da qui. -->
                      <span v-else-if="item.saldo.e_versamento_erede"
                            class="text-slate-400 shrink-0" data-testid="lucchetto-versamento-erede"
                            title="Versamento di un erede sul debito ereditato, scritto con l'incasso: si toglie stornando l'incasso">
                        <Lock class="w-3 h-3" />
                      </span>
                      <button v-else-if="item.saldo.e_bloccato" 
                              @click.prevent="apriModaleLucchetto(item.saldo)" 
                              class="text-slate-400 hover:text-amber-500 transition-colors shrink-0" 
                              title="Saldo Bloccato">
                        <Lock class="w-3 h-3" />
                      </button>
                      <span v-else-if="presoNelTerminato(item.saldo)" class="text-slate-400 shrink-0" data-testid="preso-nel-terminato"
                            :title="fraseDelPreso(item.saldo)" :aria-label="fraseDelPreso(item.saldo)">
                        <Lock class="w-3 h-3" />
                      </span>
                      <template v-else>
                        <button @click="startEdit(item.saldo)" class="text-slate-300 hover:text-indigo-500 transition-colors shrink-0"><Pencil class="w-3 h-3" /></button>
                        <button @click="deleteSaldo(item.saldo)" class="text-slate-300 hover:text-red-500 transition-colors shrink-0"><Trash2 class="w-3 h-3" /></button>
                      </template>
                    </template>
                  </div>

                  <p v-if="group.debiti.length === 0" class="text-[11px] text-slate-400 italic px-2">Nessun debito registrato</p>

                  <button v-if="!terminato" @click="openAddModal(group.gestione.id, 'debito')" class="w-full mt-1 py-1.5 border border-dashed border-slate-200 dark:border-slate-700 rounded-md text-[11px] text-slate-400 flex items-center justify-center gap-1.5 hover:border-red-400 hover:text-red-500 hover:bg-red-50/50 dark:hover:bg-red-900/10 transition-all">
                    <Plus class="w-3 h-3" /> Aggiungi debito
                  </button>
                </div>

                <div class="mt-3 pt-2.5 border-t border-slate-100 dark:border-slate-800 text-right">
                  <span class="text-xs font-semibold text-red-600 dark:text-red-400">
                    Totale: {{ euro(group.totaleDebiti) }}
                  </span>
                </div>
              </div>

            </div>
          </Transition>

        </div>

        <p v-if="!gestioniGroups.length" class="text-center py-8 text-sm text-slate-400 italic">
          Nessuna gestione attiva disponibile
        </p>
      </div>
    </div>

    <Transition
      enter-active-class="transition duration-200 ease-out"
      enter-from-class="opacity-0" enter-to-class="opacity-100"
      leave-active-class="transition duration-150 ease-in"
      leave-from-class="opacity-100" leave-to-class="opacity-0"
    >
      <div v-if="showAddModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 sm:p-0">
        <div class="fixed inset-0 bg-slate-900/60 dark:bg-black/60 backdrop-blur-sm" @click="closeAddModal"></div>
        
        <!-- Coda 308: il modale non taglia ciò che esce (il menu delle persone sta nel corpo della pagina); il contenuto scorre se il modale
             è più alto dello schermo, e testata e piede hanno gli angoli arrotondati loro. -->
        <div class="relative bg-white dark:bg-slate-900 rounded-2xl shadow-xl w-full max-w-lg max-h-[calc(100dvh-2rem)] flex flex-col border dark:border-slate-700">
          
          <div class="px-6 py-4 border-b rounded-t-2xl flex items-center justify-between shrink-0"
               :class="modalForm.tipo === 'credito' ? 'bg-emerald-50 border-emerald-100 dark:bg-emerald-900/20 dark:border-emerald-800' : 'bg-red-50 border-red-100 dark:bg-red-900/20 dark:border-red-800'">
            <div>
              <h3 class="text-lg font-bold" :class="modalForm.tipo === 'credito' ? 'text-emerald-900 dark:text-emerald-300' : 'text-red-900 dark:text-red-300'">
                Aggiungi {{ modalForm.tipo === 'credito' ? 'Credito' : 'Debito' }}
              </h3>
              <p class="text-xs font-medium opacity-80" :class="modalForm.tipo === 'credito' ? 'text-emerald-700 dark:text-emerald-400' : 'text-red-700 dark:text-red-400'">
                {{ immobile.interno ? `Int. ${immobile.interno}` : (immobile.nome || 'Unità') }}
              </p>
            </div>
            <button @click="closeAddModal" class="text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 bg-white/50 dark:bg-slate-800/50 p-1.5 rounded-full"><svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>
          </div>

          <div class="p-6 space-y-6 overflow-y-auto min-h-0">
            <div class="space-y-3">
              <label class="text-xs font-bold uppercase tracking-widest text-slate-500 dark:text-slate-400">A chi è assegnato?</label>
              <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                
                <label class="order-1" :class="saldoSolidaleEsiste ? 'cursor-not-allowed' : 'cursor-pointer'">
                  <input type="radio" v-model="modalForm.targetType" value="solidale" :disabled="saldoSolidaleEsiste" class="peer sr-only" />
                  <div class="h-full rounded-xl border-2 dark:border-slate-700 p-4 transition-all peer-checked:border-indigo-500 peer-checked:bg-indigo-50 dark:peer-checked:bg-indigo-900/20 hover:bg-slate-50 dark:hover:bg-slate-800 peer-disabled:opacity-50 peer-disabled:hover:bg-transparent relative">
                    <div class="flex items-center gap-2 mb-2 text-indigo-700 dark:text-indigo-400">
                      <Building2 class="w-5 h-5" />
                      <span class="font-bold text-sm">Intero immobile</span>
                    </div>
                    <p class="text-xs text-slate-500 dark:text-slate-400 leading-relaxed">
                      Solidale. Il piano rate lo divide fra chi aveva un diritto reale sull'unità il primo giorno dell'esercizio del saldo, mai l'inquilino; prima di generarlo vedi chi pagherà (Art. 63).
                    </p>
                  </div>
                </label>

                <!-- Coda 308: la frase in una riga sua della griglia, sotto la prima scelta su una colonna e sotto le due su due colonne. -->
                <p v-if="saldoSolidaleEsiste" class="order-2 sm:order-3 sm:col-span-2 -mt-1.5 text-xs leading-snug text-amber-700 dark:text-amber-400">
                  Questa gestione ha già un saldo per l'intero immobile: modifica quello esistente.
                </p>

                <label class="order-3 sm:order-2 cursor-pointer">
                  <input type="radio" v-model="modalForm.targetType" value="personale" class="peer sr-only" />
                  <div class="h-full rounded-xl border-2 dark:border-slate-700 p-4 transition-all peer-checked:border-indigo-500 peer-checked:bg-indigo-50 dark:peer-checked:bg-indigo-900/20 hover:bg-slate-50 dark:hover:bg-slate-800 relative">
                    <div class="flex items-center gap-2 mb-2 text-slate-700 dark:text-slate-300">
                      <User class="w-5 h-5" />
                      <span class="font-bold text-sm">Soggetto specifico</span>
                    </div>
                    <p class="text-xs text-slate-500 dark:text-slate-400 leading-relaxed">
                      Personale. La Rata Zero sarà intestata esclusivamente a lui.
                    </p>
                  </div>
                </label>
              </div>

              <div v-if="modalForm.targetType === 'personale'" class="mt-3 space-y-3">

                <!-- 1.11.0-beta.53: «Legato a un passaggio», fuori dal selettore delle persone: c'è anche quando tutti hanno già un saldo. -->
                <label v-if="passaggiLegabili.length > 0" class="flex items-start gap-2.5 cursor-pointer rounded-lg border border-slate-200 dark:border-slate-700 px-3 py-2.5">
                  <input type="checkbox" v-model="modalForm.legato" @change="cambiaLegato" class="mt-0.5 h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" />
                  <span class="text-sm">
                    <span class="font-semibold text-slate-700 dark:text-slate-200">Legato a un passaggio</span>
                    <span class="block text-xs text-slate-500 dark:text-slate-400 leading-relaxed">Per la parte di un passaggio che il programma non sposta: il saldo non occupa il posto di un riporto, e si toglie se annulli il passaggio.</span>
                  </span>
                </label>
                <p v-else class="text-xs text-slate-500 dark:text-slate-400">Su questa unità non ci sono passaggi a cui legare un saldo.</p>

                <select v-if="legato" v-model="modalForm.passaggioId"
                        class="w-full text-sm bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-700 dark:text-white rounded-lg px-3 py-2 outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20">
                  <option :value="null" disabled>Scegli il passaggio</option>
                  <option v-for="p in passaggiLegabili" :key="p.id" :value="p.id">{{ vocePassaggio(p) }}</option>
                </select>
  
                <div v-if="anagraficheDisponibili.length > 0">
                  <v-select 
                    class="w-full bg-white dark:bg-slate-800 text-sm rounded-lg"
                    :options="anagraficheDisponibili" 
                    v-model="modalForm.anagraficaId"
                    :reduce="(a: any) => a.id"
                    :placeholder="legato ? 'Scegli la persona' : 'Cerca o seleziona l\'anagrafica...'"
                    append-to-body
                  >
                    <template #option="{ nome, cognome, pivot }">
                      <div class="flex flex-col py-1">
                        <span class="font-medium text-sm">{{ nome }} {{ cognome }}</span>
                        <span class="block text-xs text-slate-400 first-letter:uppercase">{{ etichettaRuolo(pivot?.tipologia) }}</span>
                      </div>
                    </template>

                    <template #selected-option="{ nome, cognome, pivot }">
                      <div class="flex items-center gap-1.5 text-sm">
                        <span class="font-medium">{{ nome }} {{ cognome }}</span>
                        <span class="text-xs text-slate-400">({{ etichettaRuolo(pivot?.tipologia) }})</span>
                      </div>
                    </template>
                  </v-select>
                </div>

                <div v-else class="p-3 bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-800 rounded-lg text-xs text-amber-700 dark:text-amber-400">
                  Tutti i soggetti associati hanno già un saldo per questa gestione. <br>
                  <strong>Suggerimento:</strong> modifica l'importo della riga già esistente.
                  <span v-if="passaggiLegabili.length > 0" class="block mt-1">Per la parte di un passaggio, attiva «Legato a un passaggio»: un saldo legato non occupa il posto e si toglie se annulli il passaggio.</span>
                </div>

              </div>
            </div>

            <div v-if="erroreModale" role="alert" class="rounded-lg border border-rose-200 bg-rose-50 dark:border-rose-900/40 dark:bg-rose-900/10 px-4 py-3 text-sm text-rose-900 dark:text-rose-200 flex items-start gap-2">
              <AlertTriangle class="w-4 h-4 mt-0.5 shrink-0" /><span>{{ erroreModale }}</span>
            </div>

            <div v-if="modalForm.tipo === 'debito'" class="space-y-1.5">
              <label class="text-xs font-bold uppercase tracking-widest text-slate-500 dark:text-slate-400" for="origine-del-saldo">Origine del pregresso (facoltativa)</label>
              <select id="origine-del-saldo" v-model="modalForm.origine" data-testid="campo-origine"
                      class="w-full text-sm bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-700 dark:text-white rounded-lg px-3 py-2">
                <option value="">Non dichiarata</option>
                <option v-for="o in opzioniOrigine(esercizi ?? [])" :key="o.value" :value="o.value">{{ o.text }}</option>
              </select>
              <p class="text-[11px] text-slate-500 dark:text-slate-400" data-testid="frase-origine">{{ fraseOrigine }}</p>
            </div>

            <div class="space-y-1.5">
              <label class="text-xs font-bold uppercase tracking-widest text-slate-500 dark:text-slate-400">Inserisci l'importo</label>
              <div class="relative">
                <span class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 font-bold text-sm z-10">€</span>
                
                <MoneyInput
                  v-model="modalForm.importo"
                  :money-options="moneyOptions"
                  placeholder="0,00"
                  class="w-full text-sm font-semibold bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-700 dark:text-white rounded-lg pl-8 pr-3 py-2 outline-none transition-all focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20"
                  @keyup.enter="submitAddModal"
                />
              </div>
            </div>

            <div class="space-y-1.5">
              <label for="nota-del-saldo" class="text-xs font-bold uppercase tracking-widest text-slate-500 dark:text-slate-400">Nota (facoltativa)</label>
              <input id="nota-del-saldo" v-model="modalForm.nota" data-testid="campo-nota-del-saldo" maxlength="255"
                placeholder="Perché c'è questo saldo, per esempio: pareggio della quota del 2026"
                class="w-full text-sm bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-700 dark:text-white rounded-lg px-3 py-2 outline-none transition-all focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20" />
            </div>

          </div>

          <div class="px-6 py-4 bg-slate-50 dark:bg-slate-800/50 border-t dark:border-slate-700 rounded-b-2xl flex justify-end gap-3 shrink-0">
            <button @click="closeAddModal" class="px-5 py-2.5 rounded-lg text-sm font-semibold text-slate-600 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-slate-700 transition-colors">
              Annulla
            </button>
            <button @click="submitAddModal" 
                    class="px-5 py-2.5 rounded-lg text-sm font-bold text-white transition-all shadow-sm flex items-center gap-2"
                    :class="modalForm.tipo === 'credito' ? 'bg-emerald-600 hover:bg-emerald-700' : 'bg-red-600 hover:bg-red-700'"
                    :disabled="inviando || !modalForm.importo || (modalForm.targetType === 'personale' && !modalForm.anagraficaId) || (legato && !modalForm.passaggioId)">
              <svg v-if="modalForm.tipo === 'credito'" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
              <TrendingDown v-else class="w-4 h-4" />
              Salva {{ modalForm.tipo === 'credito' ? 'Credito' : 'Debito' }}
            </button>
          </div>

        </div>
      </div>
    </Transition>

      <Transition
        enter-active-class="transition duration-200 ease-out"
        enter-from-class="opacity-0" enter-to-class="opacity-100"
        leave-active-class="transition duration-150 ease-in"
        leave-from-class="opacity-100" leave-to-class="opacity-0"
      >
      <div v-if="showLockedInfoModal" class="fixed inset-0 z-[60] flex items-center justify-center p-4 sm:p-6">
        <div class="fixed inset-0 bg-slate-900/60 dark:bg-black/60 backdrop-blur-sm" @click="showLockedInfoModal = false"></div>
        
        <div class="relative bg-white dark:bg-slate-900 rounded-2xl shadow-xl w-full max-w-2xl overflow-hidden flex flex-col border dark:border-slate-700">
          <div class="px-6 py-5 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between bg-amber-50 dark:bg-amber-900/20">
            <div class="flex items-center gap-3">
              <div class="w-10 h-10 rounded-xl bg-amber-100 dark:bg-amber-900/50 flex items-center justify-center">
                <Lock class="w-5 h-5 text-amber-600 dark:text-amber-400" />
              </div>
              <div>
                <h3 class="text-lg font-bold text-amber-900 dark:text-amber-300">{{ lucchettoDellArretrato ? 'Arretrato di una successione' : lucchettoDelConguaglioConArretrato ? 'Conguaglio di una successione' : lucchettoDiConguaglio ? 'Conguaglio di un passaggio' : 'Saldo bloccato dal sistema' }}</h3>
                <p class="text-xs text-amber-700/70 dark:text-amber-400/60 font-medium">{{ lucchettoDellArretrato || lucchettoDelConguaglioConArretrato ? 'Righe a somma zero, si tolgono con il passaggio' : lucchettoDiConguaglio ? 'Righe a somma zero, si tolgono insieme' : 'Integrazione piano rate attiva' }}</p>
              </div>
            </div>
            <button @click="showLockedInfoModal = false" class="text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 bg-white/50 dark:bg-slate-800/50 p-1.5 rounded-full transition-colors">
              <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
          </div>
          
          <div class="p-8 space-y-6 text-sm text-slate-600 dark:text-slate-300 leading-relaxed">

            <!-- 1.11.0-beta.44, decisione 65: una gamba dell'arretrato del defunto passato a un erede. -->
            <template v-if="lucchettoDellArretrato">
              <p class="text-base">
                Questa riga fa parte dell'<strong>arretrato della successione del {{ dataPassaggio(saldoBloccatoSelezionato?.subentro?.decorrenza) }}</strong>:
                la posizione del defunto passata agli eredi, con due righe di segno opposto per ogni erede, una al defunto e una all'erede, che sommano esattamente zero.
              </p>
              <div class="bg-slate-50 dark:bg-slate-800/40 rounded-xl p-6 border border-slate-100 dark:border-slate-700 space-y-2 text-xs leading-normal">
                <p>Il prossimo piano rate della gestione le assorbe come qualunque saldo. Con il conguaglio fanno un conto solo: non si tolgono da sole, e nemmeno annullando il solo conguaglio. Per cambiare la scelta <strong>annulla il passaggio dallo storico dell'unità</strong> (Titolari → Storico → «Passaggi registrati») e registralo di nuovo.</p>
                <p class="text-slate-500">Se un piano le ha già assorbite e non si riscrive più, la correzione passa da un saldo manuale di segno opposto sulla stessa gestione, legato a quel passaggio con «Aggiungi credito» o «Aggiungi debito»: non occupa il posto di un riporto.</p>
              </div>
            </template>

            <!-- Giro sulle correzioni (GC8): la coppia di una successione con l'arretrato agli eredi fa un conto solo con l'arretrato. -->
            <template v-else-if="lucchettoDelConguaglioConArretrato">
              <p class="text-base">
                Questa riga è una di quelle del <strong>conguaglio della successione del {{ dataPassaggio(saldoBloccatoSelezionato?.subentro?.decorrenza) }}</strong>,
                con l'arretrato agli eredi: conguaglio e arretrato fanno un conto solo, e la riga non si toglie da sola né annullando il solo conguaglio.
              </p>
              <div class="bg-slate-50 dark:bg-slate-800/40 rounded-xl p-6 border border-slate-100 dark:border-slate-700 space-y-2 text-xs leading-normal">
                <p>Il prossimo piano rate della gestione assorbe queste righe come qualunque saldo. Per cambiarle <strong>annulla la successione dallo storico dell'unità</strong> (Titolari → Storico → «Passaggi registrati») e registrala di nuovo.</p>
                <p class="text-slate-500">Se un piano le ha già assorbite e non si riscrive più, la correzione passa da un saldo manuale di segno opposto sulla stessa gestione, legato a quel passaggio con «Aggiungi credito» o «Aggiungi debito»: non occupa il posto di un riporto.</p>
              </div>
            </template>

            <!-- Ultima revisione (UE7): la gamba di un passaggio precedente fra le fonti dell'arretrato di una successione. -->
            <template v-else-if="lucchettoDiUnaFonte">
              <p class="text-base">
                Questa riga è del <strong>conguaglio del passaggio del {{ dataPassaggio(saldoBloccatoSelezionato?.subentro?.decorrenza) }}</strong>,
                ed è fra le cifre da cui una successione dopo ha calcolato l'arretrato passato agli eredi.
              </p>
              <div class="bg-slate-50 dark:bg-slate-800/40 rounded-xl p-6 border border-slate-100 dark:border-slate-700 space-y-2 text-xs leading-normal">
                <p>Annullare questo conguaglio lascerebbe sbagliate le righe degli eredi. Per farlo <strong>annulla prima la successione dallo storico dell'unità</strong> (Titolari → Storico → «Passaggi registrati»), poi questo conguaglio, e registra di nuovo la successione.</p>
                <p class="text-slate-500">Se la successione non si può più annullare, il conguaglio resta, e un accordo diverso fra le parti si scrive con un saldo manuale sulla stessa gestione, legato al passaggio di questo conguaglio con «Aggiungi credito» o «Aggiungi debito»: non occupa il posto di un riporto.</p>
              </div>
            </template>

            <!-- B2: una gamba del conguaglio di un passaggio di titolarità (inv. 19) -->
            <template v-else-if="lucchettoDiConguaglio">
              <p class="text-base">
                Questa riga fa parte del <strong>conguaglio del passaggio del {{ dataPassaggio(saldoBloccatoSelezionato?.subentro?.decorrenza) }}</strong>:
                righe di segno opposto, una coppia per ogni persona che entra (alla fine di una locazione senza un nuovo inquilino, per ogni persona che paga al posto dell'inquilino), che sommano esattamente zero. Le righe si tolgono <strong>insieme</strong>,
                mai una sola — altrimenti il conguaglio non farebbe più zero.
              </p>
              <div class="bg-slate-50 dark:bg-slate-800/40 rounded-xl p-6 border border-slate-100 dark:border-slate-700 space-y-2 text-xs leading-normal">
                <p>Il prossimo piano rate della gestione le assorbe come qualunque saldo. Se le parti hanno regolato il conguaglio in un altro modo, <strong>annullalo dallo storico dell'unità</strong> (Titolari → Storico → «Passaggi registrati»): toglie tutte le sue righe insieme, con la tua nota, finché nessun piano le ha assorbite. Nella successione, se gli eredi non vogliono il conguaglio, non annullare il conguaglio: annulla la successione dallo storico dell'unità e registrala di nuovo con l'arretrato a nome del defunto e «Non scriverlo». Lo stesso alla fine di una locazione: se il conguaglio non andava scritto, annulla il passaggio dallo storico dell'unità e registralo di nuovo con «Non scriverlo».</p>
                <p class="text-slate-500">Se un piano le ha già assorbite e quel piano si riscrive ancora, riportalo in bozza ed eliminalo (il lucchetto si riapre), poi annulla il conguaglio dallo storico (nella successione, la successione stessa, come detto sopra). Se quel piano non si riscrive più — quote a giornale, un incasso, o il conguaglio di un altro passaggio —, la correzione passa da un saldo manuale di segno opposto sulla stessa gestione, legato a quel passaggio con «Aggiungi credito» o «Aggiungi debito»: non occupa il posto di un riporto.</p>
              </div>
            </template>

            <!-- Caso normale: il lucchetto ha un titolare, e adesso lo diciamo -->
            <template v-else-if="!lucchettoSenzaTitolare">
              <p class="text-base">
                Questo saldo è stato assorbito dal piano rate
                <strong>«{{ pianoCheTieneIlLucchetto?.nome ?? 'collegato a questa gestione' }}»</strong>,
                che <strong>{{ saldoBloccatoSelezionato?.fermo_del_piano?.perche ?? 'risulta già emesso in contabilità o con incassi registrati' }}</strong>.
                Da quel momento il saldo che lo alimenta non si riscrive più.
              </p>
              <!-- Rilievo V9 del giro di verifica della .42: il rimedio della ragione vera, prima delle due opzioni generali. -->
              <p v-if="saldoBloccatoSelezionato?.fermo_del_piano?.rimedi?.length" class="text-sm">
                Per correggere il saldo: {{ saldoBloccatoSelezionato.fermo_del_piano.rimedi.join('; ') }}. Il saldo torna modificabile appena il
                piano non è più fermo. Altrimenti resta la rettifica qui sotto (opzione B).
              </p>

              <div class="bg-slate-50 dark:bg-slate-800/40 rounded-xl p-6 border border-slate-100 dark:border-slate-700 space-y-4">
                <h4 class="font-bold text-slate-800 dark:text-slate-100 flex items-center gap-2">
                  <div class="w-1 h-4 bg-amber-400 rounded-full"></div>
                  Come procedere per la correzione?
                </h4>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                  <!-- Rilievi V9, T6 e T-I: l'opzione A solo se il piano ha davvero emissioni a giornale e nient'altro lo tiene fermo
                       (un passaggio, un incasso o un credito lo terrebbero fermo lo stesso); o se la ragione non è nota, dati di prima. -->
                  <div v-if="!saldoBloccatoSelezionato?.fermo_del_piano || (saldoBloccatoSelezionato.fermo_del_piano.ragioni?.includes('scrittura') && !saldoBloccatoSelezionato.fermo_del_piano.ragioni?.some((r: string) => ['conguaglio', 'incasso', 'credito'].includes(r)))" class="space-y-2">
                    <p class="font-bold text-xs uppercase tracking-wider text-indigo-400">Opzione A: annullare l'emissione</p>
                    <p class="text-xs leading-normal">
                      <strong>Nessun incasso registrato?</strong> <br>
                      Apri il piano rate «{{ pianoCheTieneIlLucchetto?.nome ?? '' }}» e annulla le emissioni: il saldo torna
                      modificabile senza bisogno di eliminare il piano. Se poi elimini il piano, il lucchetto si riapre da sé.
                    </p>
                  </div>

                  <div class="space-y-2">
                    <p class="font-bold text-xs uppercase tracking-wider text-indigo-400">Opzione B: rettifica</p>
                    <p class="text-xs leading-normal">
                      <strong>Se il piano resta com'è</strong> <br>
                      Per garantire l'integrità del Libro Giornale il passato non si riscrive. Registra un
                      <strong>Movimento di Storno</strong> manuale per compensare l'errore (nuovo debito o credito).
                    </p>
                  </div>
                </div>
              </div>
            </template>

            <!-- Lucchetto orfano: nessun piano lo rivendica, si riapre a mano -->
            <template v-else>
              <p class="text-base">
                Questo saldo risulta bloccato, ma <strong>nessun piano rate lo rivendica</strong>.
                Succede sui dati caricati prima della versione 1.10, quando il lucchetto non registrava
                da chi era stato chiuso, e nei rari casi in cui due piani della stessa gestione contengono
                entrambi delle quote di saldo: lì il sistema preferisce non indovinare.
              </p>

              <div class="bg-emerald-50 dark:bg-emerald-900/20 rounded-xl p-6 border border-emerald-100 dark:border-emerald-800 space-y-3">
                <h4 class="font-bold text-emerald-900 dark:text-emerald-300">Puoi riaprirlo tu</h4>
                <p class="text-xs leading-normal text-emerald-800 dark:text-emerald-200">
                  Prima di farlo, controlla che nessun piano rate in corso stia già addebitando questo importo:
                  sbloccarlo lo rende di nuovo disponibile per un piano futuro, e se fosse già addebitato altrove
                  il condòmino se lo vedrebbe due volte.
                </p>
                <button @click="sbloccaSaldo"
                        class="inline-flex items-center gap-2 px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold transition-colors">
                  <Lock class="w-3.5 h-3.5" />
                  Sblocca questo saldo
                </button>
              </div>
            </template>
          </div>
          
          <div class="px-6 py-4 bg-slate-50 dark:bg-slate-800/50 border-t dark:border-slate-700 flex justify-end gap-3">
             <button @click="showLockedInfoModal = false" class="px-6 py-2.5 rounded-lg text-sm font-bold bg-indigo-600 hover:bg-indigo-700 text-white shadow-md transition-all active:scale-95">
              Ho capito
            </button>
          </div>
        </div>
      </div>
    </Transition>

  </div>
</template>

<style src="vue-select/dist/vue-select.css"></style>