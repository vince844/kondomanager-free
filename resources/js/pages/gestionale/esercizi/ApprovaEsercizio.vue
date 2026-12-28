<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * «Approva il 2026»: l'approvazione dell'esercizio a passi (1.13.0-beta.3, tappa 5), come la bozza approvata (`docs/design/approva_esercizio_bozza_tappa5.html`).
 *
 * - **I passi** sono quelli che il server manda (`passi`): La delibera, Controlli, Da decidere, Rate non pagate, Conferma. Un passo che non ha niente da dire non
 *   c'è, e la strada si numera sui passi che ci sono. Con l'esercizio già approvato, «Riporta il conguaglio» ha solo Da decidere, Rate non pagate e Conferma.
 * - **La pagina non chiama il server fino al clic**, salvo la conferma: arrivando a «Conferma», o cambiando una scelta mentre ci si è, si rilegge solo `conferma`
 *   (e `passi`) con le scelte di adesso, in una visita parziale (`only`, `preserveState`, `preserveScroll`).
 * - **«Avanti» resta spento** finché le scelte del passo non sono fatte; un rifiuto del clic riapre il passo dove si risolve, con la sua frase.
 * - Nel passo «Controlli» stanno anche le fatture attese per voce (Coda 960, righe «Da guardare» con i fornitori in grigio) e il prospetto di chiusura e apertura
 *   (Coda 1046, in un cassetto aperto, differito: legge il giornale due volte). Il conteggio «N da guardare» li somma ai controlli.
 *
 * Il denaro arriva in centesimi e si scrive con `euro()`.
 */
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import { Deferred, Head, Link, router, usePage, useRemember } from '@inertiajs/vue3';
import { ArrowRight, ArrowUpRight, BookOpen, Check, ChevronDown, ChevronLeft, ChevronRight, LoaderCircle } from 'lucide-vue-next';
import { PULSANTE_DELLA_RIGA } from '@/components/gestionale/esercizi/approvazione/pulsanteDellaRiga';
import GestionaleLayout from '@/layouts/GestionaleLayout.vue';
import Alert from '@/components/Alert.vue';
import ProspettoChiusuraApertura from '@/components/gestionale/esercizi/ProspettoChiusuraApertura.vue';
import CassettoDellApprovazione from '@/components/gestionale/esercizi/approvazione/CassettoDellApprovazione.vue';
import PassoDellaDelibera from '@/components/gestionale/esercizi/approvazione/PassoDellaDelibera.vue';
import PassoDellaConferma from '@/components/gestionale/esercizi/approvazione/PassoDellaConferma.vue';
import SchedaDellaScelta from '@/components/gestionale/esercizi/approvazione/SchedaDellaScelta.vue';
import CarteDaDecidere from '@/components/gestionale/esercizi/approvazione/CarteDaDecidere.vue';
import FinestraEmettiRate from '@/components/gestionale/esercizi/approvazione/FinestraEmettiRate.vue';
import ApprovaEsercizioGuide from '@/components/guides/ApprovaEsercizioGuide.vue';
import { euro as euroIntero } from '@/lib/gestionale/fatture/fatturaRettificata';
import { euroConMeno } from '@/lib/gestionale/euroConMeno';
import {
  daScegliere, divisioneCheNonTorna, eDellaPagina, passoDopo, rigaDelleRate, risultanoPortate, scelteDaMandare, scelteIniziali, type Carta, type Cassetto, type Conferma, type RataMaiEmessa, type FattureAttese, type Delibera, type Passo, type RateNonPagate, type RigaDelControllo, type Livello, type VoceDellaPila,
} from '@/lib/gestionale/esercizi/approvazione';
import { annoDetto } from '@/lib/gestionale/esercizi/nomeDellEsercizio';
import { usePermission } from '@/composables/permissions';
import type { Building } from '@/types/buildings';
import type { Flash } from '@/types/flash';
import { PULSANTE_CHIARO } from '@/components/impostazioni/caselle/classi';

const props = defineProps<{
  condominio: Building;
  /** Le prop di ogni pagina del gestionale, per il layout: la pagina non le legge. */
  esercizio?: unknown;
  condomini?: Building[];
  modo: 'approva' | 'riporta';
  oggetto: { id: number; nome: string; il: string; anno: string };
  nuovo: { id: number; nome: string; anno: string; anni?: string };
  passi: Passo[];
  riparto: 'si' | 'no' | 'non_detto';
  scelte: Record<string, unknown>;
  delibera?: Delibera;
  controlli?: RigaDelControllo[];
  /** Le fatture attese per voce (Coda 960); `null` quando la pagina non ha il passo «Controlli». */
  fatture_attese?: FattureAttese | null;
  /** Il prospetto (Coda 1046): differito, arriva dopo la prima pagina; `null` senza il passo «Controlli» o senza un esercizio dopo. */
  prospetto?: InstanceType<typeof ProspettoChiusuraApertura>['$props']['prospetto'] | null;
  decidere?: { carte: Carta[]; da_scegliere: number; indirizzo_emissione: string };
  rate_non_pagate?: RateNonPagate | null;
  conferma?: Conferma;
  /** Il cassetto che la pagina ha chiesto (`tipo:id`): una prop facoltativa, arriva solo quando si chiede; `null` se il server non lo apre. */
  cassetto?: Cassetto | null;
  indirizzi: { pagina: string; approva: string; elenco: string; riallinea_fondi: string; piani_del_nuovo: string };
}>();

const PULSANTE_NERO = 'inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-2.5 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200';
const RIQUADRO = 'rounded-xl border border-border bg-card shadow-2xs';
const AVVISO_CHE_FERMA = 'flex items-start gap-1.5 rounded-md border border-rose-200 bg-rose-50 px-3 py-2 text-xs leading-snug text-rose-800 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-200';
const BARRA = 'z-10 hidden items-center justify-between gap-3 rounded-b-xl border-t border-border bg-card px-4 py-2.5 sm:sticky sm:bottom-0 sm:flex sm:shadow-[0_-6px_12px_-10px_rgba(15,23,42,0.25)]';
const { generateRoute } = usePermission();
/** Il PDF del solo prospetto «chiusura e apertura» dell'esercizio che si approva: l'indirizzo si costruisce qui, come quello delle altre stampe. */
const indirizzoDellaStampaDelProspetto = computed(() => route(generateRoute('gestionale.esercizi.rendiconto.prospetto.stampa'), { condominio: props.condominio.id, esercizio: props.oggetto.id }));
const BADGE = 'inline-flex items-center whitespace-nowrap rounded-md px-1.5 py-px text-xs font-medium';
const VERDE = 'bg-emerald-50 text-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300';
const AMBRA = 'bg-amber-50 text-amber-800 dark:bg-amber-950/50 dark:text-amber-300';
const GRIGIO = 'bg-muted text-muted-foreground';
const LIVELLI: Record<Livello, { testo: string; classi: string }> = {
  a_posto: { testo: 'A posto', classi: VERDE },
  da_guardare: { testo: 'Da guardare', classi: AMBRA },
  per_sapere: { testo: 'Per sapere', classi: GRIGIO },
};

/** Le cifre negative si scrivono «− € 78,00», mai «€ -78,00». */
const euro = (c: number) => euroConMeno(c, euroIntero);

const page = usePage<{ flash?: { message?: Flash }; errors?: Record<string, string> }>();
const flashMessage = computed(() => page.props.flash?.message);
const mostraGuida = ref(false);
/** La guida si apre sulla scheda «I passi», o da «Come funziona» di una carta su «Le scelte», alla sezione di quella carta. */
const schedaDellaGuida = ref<'passi' | 'scelte'>('passi');
const sezioneDellaGuida = ref<string | null>(null);
function apriLaGuida(sezione: string | null = null) {
  schedaDellaGuida.value = sezione ? 'scelte' : 'passi';
  sezioneDellaGuida.value = sezione;
  mostraGuida.value = true;
}

/* -------------------------------------------------
 * I cassetti: una pila, e una prop facoltativa sola che il server manda quando la si chiede
 * ------------------------------------------------- */
const pila = ref<VoceDellaPila[]>([]);
/** Ciò che il server ha mandato per ogni cassetto chiesto: `null` se non lo apre. Si svuota alla chiusura, così non resta niente di vecchio. */
const arrivati = reactive<Record<string, Cassetto | null>>({});
const mostraCassetto = computed({
  get: () => pila.value.length > 0,
  set: (aperto: boolean) => { if (!aperto) { pila.value = []; for (const k of Object.keys(arrivati)) delete arrivati[k]; } },
});
const inCima = computed(() => pila.value[pila.value.length - 1]);
const delCassetto = (voce: VoceDellaPila | undefined) => (voce && !eDellaPagina(voce.chiave) ? (voce.chiave in arrivati ? arrivati[voce.chiave] : undefined) : null);
const cassettoInCima = computed(() => delCassetto(inCima.value));
const cassettoSotto = computed(() => delCassetto(pila.value[pila.value.length - 2]));

/** Si chiede al server solo ciò che la pagina non sa già; le scelte restano nell'indirizzo come oggi. */
function chiediIlCassetto(chiaveDelCassetto: string) {
  router.reload({
    only: ['cassetto'], data: { cassetto: chiaveDelCassetto }, preserveState: true, preserveScroll: true, replace: true,
    onSuccess: (pagina) => { arrivati[chiaveDelCassetto] = ((pagina.props as { cassetto?: Cassetto | null }).cassetto ?? null); },
    onError: () => { arrivati[chiaveDelCassetto] = null; },
  });
}
/** Dalla pagina si apre da capo; da dentro un cassetto si aggiunge alla pila e «‹ Torna a …» scende di uno. */
function apriCassetto(chiaveDelCassetto: string, titolo: string, dentro = false) {
  pila.value = dentro ? [...pila.value, { chiave: chiaveDelCassetto, titolo }] : [{ chiave: chiaveDelCassetto, titolo }];
  if (!eDellaPagina(chiaveDelCassetto) && !(chiaveDelCassetto in arrivati)) chiediIlCassetto(chiaveDelCassetto);
}
const tornaIndietro = () => { pila.value = pila.value.slice(0, -1); };
/** Come si chiama, nella pila, il cassetto di una riga dei controlli, e il pulsante che lo apre. */
const titoloDelCassetto = (chiaveDelCassetto: string, frase: string): string => ({ controlli: 'I controlli', fatture_da_pagare: 'Le fatture da pagare', sforo: 'Le voci oltre il preventivo' } as Record<string, string>)[chiaveDelCassetto] ?? frase;
const parolaDelPulsante = (chiaveDelCassetto: string): string => ({ controlli: 'I controlli', fatture_da_pagare: 'Quali', sforo: 'Quale' } as Record<string, string>)[chiaveDelCassetto] ?? 'Apri';

/* -------------------------------------------------
 * Le scelte e il passo: restano con «indietro» del browser
 * ------------------------------------------------- */
const chiave = `approva-esercizio-${props.oggetto.id}`;
/** Le carte di «Da decidere», e quelle dell'accordo di rientro, che stanno nel passo «Rate non pagate» e nascono dopo «Vanno nel saldo». */
const carteDaDecidere = computed<Carta[]>(() => props.decidere?.carte ?? []);
const carteDelleRate = computed<Carta[]>(() => props.rate_non_pagate?.carte ?? []);
const carte = computed<Carta[]>(() => [...carteDaDecidere.value, ...carteDelleRate.value]);
const scelte = reactive(scelteIniziali(props.scelte, carte.value));
const strada = useRemember({ passo: props.passi[0]?.chiave ?? 'conferma', raggiunto: 0 }, `${chiave}-passo`);
const elencoAperto = ref(false);
const inCorso = ref(false);

const indice = computed(() => Math.max(0, props.passi.findIndex((p) => p.chiave === strada.value.passo)));
const passo = computed(() => props.passi[indice.value] ?? props.passi[0]);
const ultimo = computed(() => indice.value === props.passi.length - 1);
const raggiunto = computed(() => Math.max(strada.value.raggiunto, indice.value));
/** Un passo già visto con una scelta ancora da fare non è fatto: niente spunta finché c'è qualcosa da scegliere. */
const incompleto = (i: number) => {
  const k = props.passi[i]?.chiave;

  return (k === 'decidere' && daScegliere(carteDaDecidere.value, scelte) > 0) || (k === 'rate' && (scelte.rate_non_pagate === null || daScegliere(carteDelleRate.value, scelte) > 0));
};
/** Dalla strada in alto si va indietro e al passo dove si è; avanti solo se nessun passo prima ha scelte che mancano. */
const siPuoAprire = (i: number) => i <= raggiunto.value && (i <= indice.value || !props.passi.slice(0, i).some((_, j) => incompleto(j)));
const fatto = (i: number) => i < raggiunto.value && i !== indice.value && !incompleto(i);
const lineaVerde = (i: number) => i <= raggiunto.value;
const avanzamento = computed(() => `${Math.round(((indice.value + 1) / props.passi.length) * 100)}%`);
const classiDelCerchio = (i: number) => {
  if (i === indice.value) return 'border-neutral-950 bg-neutral-950 text-white dark:border-white dark:bg-white dark:text-neutral-950';
  if (i < raggiunto.value && !incompleto(i)) return 'border-emerald-600 bg-card text-emerald-700 dark:border-emerald-400 dark:text-emerald-300';

  return 'border-neutral-300 bg-card text-foreground dark:border-neutral-600';
};
function apri(i: number) {
  if (!siPuoAprire(i)) return;
  vai(props.passi[i].chiave);
}
function vai(chiavePasso: Passo['chiave']) {
  strada.value.passo = chiavePasso;
  strada.value.raggiunto = Math.max(strada.value.raggiunto, props.passi.findIndex((p) => p.chiave === chiavePasso));
  elencoAperto.value = false;
  if (chiavePasso === 'conferma') rileggiLaConferma();
}

/** Ciò che cambia con le scelte si rilegge con le scelte di adesso, in una visita parziale, senza perdere il punto. */
function rileggi(parti: string[]) {
  router.get(props.indirizzi.pagina, { scelte: JSON.stringify(scelteDaMandare(carte.value, scelte)) }, {
    only: parti, preserveState: true, preserveScroll: true, replace: true,
  });
}
const rileggiLaConferma = () => rileggi(['conferma', 'passi', 'rate_non_pagate']);
watch(() => JSON.stringify(scelte), () => { if (passo.value?.chiave === 'conferma') rileggiLaConferma(); });
/** Scegliere il riparto cambia le schede, i passi e le rate non pagate: con «Riporta» le altre schede compaiono, con «Aspetta» spariscono (decisione 1313). */
watch(() => scelte.riparto, () => rileggi(['decidere', 'passi', 'rate_non_pagate', 'conferma']));
/** Scegliere «Vanno nel saldo» fa nascere la carta dell'accordo di rientro (e «Restano» la toglie): si rilegge, perché la carta, i passi e la conferma sono quelli di adesso. */
watch(() => scelte.rate_non_pagate, () => rileggi(['decidere', 'passi', 'rate_non_pagate', 'conferma']));
/** Le schede che arrivano dopo una rilettura portano le loro scelte già fatte (quelle rifatte con «Rifai le scelte»): si aggiungono senza toccare le altre. */
/**
 * La carta delle unità della stessa persona (Coda 1057) dipende da dove vanno le gestioni finite, dagli acconti e dagli inquilini, e le sue parole dalle cifre scritte:
 * cambiando una di queste scelte, fuori dalla conferma, si rilegge il passo «Da decidere», dopo un attimo (le cifre si scrivono una lettera alla volta).
 */
let attesaDecidere: ReturnType<typeof setTimeout> | null = null;
watch(() => JSON.stringify([scelte.gestioni, scelte.acconti, scelte.inquilini, scelte.compensa]), () => {
  if (attesaDecidere) clearTimeout(attesaDecidere);
  attesaDecidere = setTimeout(() => { attesaDecidere = null; if (passo.value?.chiave !== 'conferma') rileggi(['decidere', 'passi']); }, 400);
});
onBeforeUnmount(() => { if (attesaDecidere) clearTimeout(attesaDecidere); });
watch(carte, (nuove) => {
  const iniziali = scelteIniziali(props.scelte, nuove);
  // Le unità compensate no: la carta rimanda la scelta che ha letto, e una rilettura arrivata tardi rimetterebbe una scelta appena cambiata.
  for (const k of ['gestioni', 'accordi', 'saldi', 'acconti', 'inquilini'] as const) {
    for (const [chiaveScelta, valore] of Object.entries(iniziali[k])) {
      if ((scelte[k] as Record<string, unknown>)[chiaveScelta] === undefined || (k === 'inquilini' && (scelte.inquilini[chiaveScelta]?.scelta ?? null) === null)) (scelte[k] as Record<string, unknown>)[chiaveScelta] = valore;
    }
  }
  if (scelte.rate_mai_emesse === null) scelte.rate_mai_emesse = iniziali.rate_mai_emesse;
  // Le cifre scritte per righe che non ci sono più (è cambiata la gestione di arrivo, o è entrato un debito), o senza più un gruppo con i campi: tornano
  // la proposta, come fa il server.
  for (const p of nuove.flatMap((c) => (c.chiave === 'compensa' ? c.persone : []))) {
    const scritta = scelte.compensa[p.anagrafica_id];
    if (!scritta?.importi) continue;
    const adesso = Object.keys(p.proposte.compensa?.importi ?? {}).sort();
    const lette = Object.keys(scritta.importi).sort();
    const conCampi = (p.proposte.compensa?.gruppi ?? []).some((g) => g.campi);
    if (!conCampi || adesso.length !== lette.length || adesso.some((k, i) => k !== lette[i])) scritta.importi = null;
  }
});

/* -------------------------------------------------
 * «Avanti»
 * ------------------------------------------------- */
const mancanoLeScelte = computed(() => (passo.value?.chiave === 'decidere' ? daScegliere(carteDaDecidere.value, scelte) : passo.value?.chiave === 'rate' && scelte.rate_non_pagate !== null ? daScegliere(carteDelleRate.value, scelte) : 0));
const rateDaScegliere = computed(() => passo.value?.chiave === 'rate' && scelte.rate_non_pagate === null);
const confermaSpenta = computed(() => passo.value?.chiave === 'conferma' && (!props.conferma || !props.conferma.si_puo));
const avantiSpento = computed(() => mancanoLeScelte.value > 0 || rateDaScegliere.value || confermaSpenta.value || inCorso.value);
/** Le righe «Da guardare» del passo «Controlli»: i controlli, le fatture attese e le voci del prospetto (quando è arrivato). */
const daGuardare = computed(() => (props.controlli ?? []).filter((c) => c.livello === 'da_guardare').length
  + (props.fatture_attese?.righe.length ?? 0) + (props.prospetto?.da_guardare ?? 0));
const fraseDeiControlli = computed(() => (daGuardare.value === 0 ? 'Niente da guardare' : `${daGuardare.value} da guardare, nessuno ferma`));

const fraseDelPasso = computed(() => {
  // Al passo «Rate non pagate» le scelte che mancano sono quelle delle carte nate da «Vanno nel saldo»: la frase dice dove sono, perché la scelta delle rate è già fatta.
  if (mancanoLeScelte.value > 0 && passo.value?.chiave === 'rate') return mancanoLeScelte.value === 1 ? 'Manca 1 scelta: l\'accordo di rientro qui sotto' : `Mancano ${mancanoLeScelte.value} scelte: gli accordi di rientro qui sotto`;
  // La carta delle unità compensate è facoltativa: se ferma «Avanti», è perché le cifre scritte a mano non tornano, e la frase lo dice.
  const nonTorna = passo.value?.chiave === 'decidere' && mancanoLeScelte.value === 1 ? divisioneCheNonTorna(carteDaDecidere.value, scelte) : null;
  if (nonTorna) return `«Avanti» è spento: ${nonTorna.charAt(0).toLowerCase()}${nonTorna.slice(1)}`;
  if (mancanoLeScelte.value > 0) return mancanoLeScelte.value === 1 ? 'Manca 1 scelta' : `Mancano ${mancanoLeScelte.value} scelte`;
  if (rateDaScegliere.value) return 'Scegli che cosa fare delle rate non pagate';
  if (confermaSpenta.value) return props.conferma?.mancano[0]?.frase ?? 'Manca ancora una scelta';

  if (passo.value?.chiave === 'controlli') return fraseDeiControlli.value;

  return passo.value?.sotto ?? '';
});

function indietro() {
  const p = passoDopo(props.passi, passo.value.chiave, -1);
  if (p) vai(p.chiave);
}
function avanti() {
  if (avantiSpento.value) return;
  if (!ultimo.value) {
    const p = passoDopo(props.passi, passo.value.chiave, 1);
    if (p) vai(p.chiave);

    return;
  }
  inCorso.value = true;
  router.post(props.indirizzi.approva, { scelte: scelteDaMandare(carte.value, scelte) }, {
    preserveScroll: true,
    onError: (e) => {
      // Il rifiuto riapre il passo dove si risolve.
      const dove = (e as Record<string, string>).passo_del_rifiuto as Passo['chiave'] | undefined;
      if (dove && props.passi.some((p) => p.chiave === dove)) vai(dove);
    },
    onFinish: () => { inCorso.value = false; },
  });
}

const rifiuto = computed(() => page.props.errors?.rifiuto ?? page.props.errors?.approvazione ?? null);
const tornaTesto = 'Torna agli esercizi';

/* -------------------------------------------------
 * Le frasi dei passi
 * ------------------------------------------------- */
/** Rate non pagate: «Ci sono rate emesse e non pagate per € 270,00, di 1 persona.» */
const fraseDelleRateNonPagate = computed(() => {
  const r = props.rate_non_pagate;
  if (!r) return '';
  const n = r.persone ?? (r.chi?.length || undefined);
  if (n === undefined) return r.frase;

  return `Ci sono rate emesse e non pagate per ${euro(r.totale)}, di ${n === 1 ? '1 persona' : `${n} persone`}.`;
});
/** Le due schede delle rate non pagate: il «prima e dopo» della persona dell'esempio, con le cifre che il server ha calcolato (la pagina non somma). */
const esempio = computed(() => {
  const e = props.rate_non_pagate?.esempio;
  if (!e) return null;
  const rate = e.rate ?? null;
  const gestione = e.gestione ?? null;

  return {
    // «La rata 4 …» o «Le rate 2, 3 e 4 …»: il server manda già la frase, e da lei viene il numero dei verbi.
    quante: rate?.startsWith('Le ') ? 2 : 1,
    nome: e.nome, rate, riga: rate ? rigaDelleRate(rate) : null, gestione, nonPagate: e.non_pagate, restano: e.restano, nelSaldo: e.nel_saldo,
    saldo: (e.saldo_gestione ?? gestione) ? `Saldo ${annoDetto(props.nuovo.anno, 'del')}, ${e.saldo_gestione ?? gestione}` : `Saldo ${annoDetto(props.nuovo.anno, 'del')}`,
    minuscola: rate ? rate.charAt(0).toLowerCase() + rate.slice(1) : null,
  };
});
/** Dopo l'emissione delle rate mai emesse la pagina rilegge le sue parti senza uscire, e i cassetti già letti non valgono più. */
const finestraDelleRate = ref(false);
/** Le rate della finestra si copiano all'apertura: la carta sparisce appena l'ultima è emessa, e la finestra deve restare a dire l'esito. */
const rateDellaFinestra = ref<RataMaiEmessa[]>([]);
const apriLaFinestraDelleRate = (rate: RataMaiEmessa[]) => { rateDellaFinestra.value = rate; finestraDelleRate.value = true; };
const dopoLEmissione = () => { for (const k of Object.keys(arrivati)) delete arrivati[k]; rileggi(['decidere', 'passi', 'rate_non_pagate', 'conferma']); };
</script>

<template>
  <Head :title="`Approva ${oggetto.il}`" />

  <GestionaleLayout>
    <div class="space-y-3 px-4 pt-4 pb-32 sm:space-y-4 sm:px-6 sm:pt-8 sm:pb-8" data-testid="pagina-approvazione">
      <h1 class="sr-only">{{ modo === 'riporta' ? 'Riporta il conguaglio' : `Approva ${oggetto.il}` }}</h1>

      <div class="flex flex-wrap items-center justify-between gap-2" data-testid="riga-in-alto">
        <Link :href="indirizzi.elenco" prefetch data-azione="torna" :class="PULSANTE_CHIARO">
          <ChevronLeft class="size-3.5 shrink-0" aria-hidden="true" />
          <span>{{ tornaTesto }}</span>
        </Link>
        <div class="flex min-w-0 items-center gap-2">
          <span class="truncate text-xs text-muted-foreground" data-testid="nome-condominio">{{ condominio.nome }}</span>
          <button type="button" data-azione="guida" :class="PULSANTE_NERO" @click="apriLaGuida()">
            <BookOpen class="size-3.5 shrink-0" aria-hidden="true" />
            <span>Guida</span>
          </button>
        </div>
      </div>

      <div v-if="flashMessage"><Alert :message="flashMessage.message" :type="flashMessage.type" /></div>

      <section :class="RIQUADRO" data-testid="approvazione">
        <!-- La strada, dal tablet in su -->
        <ol class="relative hidden px-1.5 pt-3.5 pb-2.5 sm:grid" :style="{ gridTemplateColumns: `repeat(${passi.length}, minmax(0, 1fr))` }" aria-label="I passi dell'approvazione" data-testid="strada">
          <li v-for="(p, i) in passi" :key="p.chiave" class="relative min-w-0" :data-passo="p.chiave" :data-stato="i === indice ? 'adesso' : fatto(i) ? 'fatto' : i <= raggiunto ? 'raggiunto' : 'dopo'">
            <span v-if="i > 0" class="absolute top-[15px] -left-1/2 right-1/2 h-0.5" :class="lineaVerde(i) ? 'bg-emerald-600 dark:bg-emerald-400' : 'bg-neutral-300 dark:bg-neutral-700'"
              data-testid="linea" :data-verde="lineaVerde(i) ? 'si' : 'no'" aria-hidden="true" />
            <component :is="siPuoAprire(i) ? 'button' : 'div'" :type="siPuoAprire(i) ? 'button' : undefined"
              class="relative flex w-full flex-col items-center rounded-lg px-1 text-center focus-visible:outline-2 focus-visible:outline-neutral-400"
              :class="siPuoAprire(i) ? 'cursor-pointer' : 'cursor-default'" :aria-current="i === indice ? 'step' : undefined" @click="apri(i)">
              <span class="relative z-10 flex size-[30px] items-center justify-center rounded-full border-2 text-xs font-medium" :class="classiDelCerchio(i)" data-testid="cerchio">
                <Check v-if="fatto(i)" class="size-3.5" data-testid="spunta" aria-hidden="true" />
                <template v-else>{{ i + 1 }}</template>
              </span>
              <span class="mt-1.5 block max-w-full text-xs break-words" :class="i === indice ? 'font-semibold text-foreground' : 'text-muted-foreground'">{{ p.nome }}</span>
            </component>
          </li>
        </ol>

        <!-- La strada, al telefono -->
        <div class="px-4 pt-3.5 sm:hidden" data-testid="strada-telefono">
          <button type="button" class="flex w-full items-center justify-between gap-3 text-left" :aria-expanded="elencoAperto ? 'true' : 'false'" data-testid="apri-elenco" @click="elencoAperto = !elencoAperto">
            <span class="min-w-0">
              <span class="block text-xs text-muted-foreground">Passo {{ indice + 1 }} di {{ passi.length }}</span>
              <span class="block text-[15px] font-semibold break-words text-foreground">{{ passo.nome }}</span>
            </span>
            <ChevronDown class="size-4 shrink-0 text-muted-foreground transition-transform" :class="{ 'rotate-180': elencoAperto }" aria-hidden="true" />
          </button>
          <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-muted" role="progressbar" :aria-valuenow="indice + 1" aria-valuemin="1" :aria-valuemax="passi.length" :aria-label="`Passo ${indice + 1} di ${passi.length}`">
            <span class="block h-full bg-emerald-600 transition-[width] dark:bg-emerald-400" :style="{ width: avanzamento }" data-testid="riempimento" />
          </div>
          <ol v-if="elencoAperto" class="mt-3 divide-y divide-border overflow-hidden rounded-lg border border-border" data-testid="elenco-dei-passi">
            <li v-for="(p, i) in passi" :key="p.chiave">
              <component :is="siPuoAprire(i) ? 'button' : 'div'" :type="siPuoAprire(i) ? 'button' : undefined" class="flex w-full items-center gap-2.5 px-3 py-2 text-left" @click="apri(i)">
                <span class="flex size-6 shrink-0 items-center justify-center rounded-full border-2 text-xs font-medium" :class="classiDelCerchio(i)">
                  <Check v-if="fatto(i)" class="size-3" aria-hidden="true" />
                  <template v-else>{{ i + 1 }}</template>
                </span>
                <span class="text-[13px]" :class="i === indice ? 'font-semibold text-foreground' : i <= raggiunto ? 'text-foreground' : 'text-muted-foreground'">{{ p.nome }}</span>
              </component>
            </li>
          </ol>
        </div>

        <div class="mt-2.5 border-t border-border px-4 pt-3 pb-1 sm:mt-0">
          <h2 class="hidden text-[15px] font-semibold text-foreground sm:block" data-testid="titolo-del-passo">{{ passo.nome }}</h2>
          <p class="mt-0.5 max-w-3xl text-xs text-muted-foreground" data-testid="sotto-del-passo">{{ passo.sotto }}</p>
          <p v-if="passo.chiave === 'controlli'" class="mt-0.5 text-xs font-medium text-foreground" data-testid="conteggio-da-guardare">{{ fraseDeiControlli }}</p>
        </div>

        <p v-if="rifiuto" :class="[AVVISO_CHE_FERMA, 'mx-4 mt-2']" role="alert" data-testid="rifiuto">{{ rifiuto }}</p>

        <!-- ── La delibera ──────────────────────────────────────────────── -->
        <PassoDellaDelibera v-if="passo.chiave === 'delibera' && delibera" :delibera="delibera" :nuovo="nuovo.anno" @apri="(k, t) => apriCassetto(k, t)" @guida="apriLaGuida" />

        <!-- ── Controlli ────────────────────────────────────────────────── -->
        <div v-else-if="passo.chiave === 'controlli' && controlli" class="py-2" data-testid="passo-controlli">
          <div v-for="(c, i) in controlli" :key="c.chiave" :data-controllo="c.chiave"
            class="grid grid-cols-[92px_minmax(0,1fr)] items-start gap-x-2.5 gap-y-1 px-4 py-2.5 sm:grid-cols-[92px_minmax(0,1fr)_auto]" :class="i > 0 ? 'border-t border-border' : ''">
            <span><span :class="[BADGE, LIVELLI[c.livello].classi]" data-testid="badge-del-controllo">{{ LIVELLI[c.livello].testo }}</span></span>
            <div class="min-w-0 text-[13px] leading-snug text-foreground">
              <p class="break-words" data-testid="frase-del-controllo">{{ c.frase }}</p>
              <p v-if="c.dettaglio" class="mt-0.5 text-xs break-words text-muted-foreground">{{ c.dettaglio }}</p>
            </div>
            <div class="col-start-2 sm:col-start-3 sm:text-right">
              <button v-if="c.cassetto" type="button" :class="PULSANTE_DELLA_RIGA" data-azione="apri-cassetto" :data-cassetto="c.cassetto" @click="apriCassetto(c.cassetto, titoloDelCassetto(c.cassetto, c.frase))">{{ parolaDelPulsante(c.cassetto) }}<ArrowRight class="size-3 shrink-0" aria-hidden="true" /></button>
              <Link v-else-if="c.collegamento" :href="c.collegamento.href" prefetch :class="PULSANTE_DELLA_RIGA" data-testid="collegamento-del-controllo">{{ c.collegamento.etichetta }}<ArrowUpRight class="size-3 shrink-0" aria-hidden="true" /></Link>
            </div>
          </div>
          <!-- Le fatture attese per voce (Coda 960): una riga per voce, i fornitori dei due anni in grigio sotto. -->
          <div v-for="f in fatture_attese?.righe ?? []" :key="f.voce_id" :data-fattura-attesa="f.voce_id"
            class="grid grid-cols-[92px_minmax(0,1fr)] items-start gap-x-2.5 gap-y-1 border-t border-border px-4 py-2.5 sm:grid-cols-[92px_minmax(0,1fr)_auto]">
            <span><span :class="[BADGE, AMBRA]">Da guardare</span></span>
            <div class="min-w-0 text-[13px] leading-snug text-foreground">
              <p class="break-words" data-testid="frase-fattura-attesa">{{ f.frase }}</p>
              <p v-if="f.fornitori.length" class="mt-0.5 text-xs break-words text-muted-foreground" data-testid="fornitori-fattura-attesa">{{ f.fornitori.map((x) => `${x.nome} ${x.prima} → ${x.adesso}`).join(' · ') }}</p>
            </div>
            <div class="col-start-2 sm:col-start-3 sm:text-right">
              <button v-if="f.cassetto" type="button" :class="PULSANTE_DELLA_RIGA" data-azione="apri-cassetto" :data-cassetto="f.cassetto" @click="apriCassetto(f.cassetto, `Le fatture di ${f.voce}`)">Le fatture<ArrowRight class="size-3 shrink-0" aria-hidden="true" /></button>
              <Link v-else-if="f.href" :href="f.href" prefetch :class="PULSANTE_DELLA_RIGA">Le fatture<ArrowUpRight class="size-3 shrink-0" aria-hidden="true" /></Link>
            </div>
          </div>
          <div v-if="fatture_attese?.confronto_non_fatto" class="grid grid-cols-[92px_minmax(0,1fr)] items-start gap-x-2.5 border-t border-border px-4 py-2.5" data-testid="fatture-attese-non-fatto">
            <span><span :class="[BADGE, GRIGIO]">Per sapere</span></span>
            <p class="min-w-0 text-[13px] leading-snug break-words text-foreground">{{ fatture_attese.confronto_non_fatto }}</p>
          </div>
          <!-- Il prospetto (Coda 1046): differito, in un cassetto aperto con il badge «N da guardare». -->
          <div v-if="prospetto !== null" class="px-4 pt-3" data-testid="prospetto">
            <Deferred data="prospetto">
              <template #fallback><p class="mb-3 text-xs text-muted-foreground" data-testid="prospetto-in-arrivo">Sto leggendo il giornale dei due anni…</p></template>
              <ProspettoChiusuraApertura v-if="prospetto" :prospetto="prospetto" :stampa="indirizzoDellaStampaDelProspetto" @apri-cassetto="(k: string) => apriCassetto(k, 'La fattura')" />
            </Deferred>
          </div>
        </div>

        <!-- ── Da decidere ──────────────────────────────────────────────── -->
        <CarteDaDecidere v-else-if="passo.chiave === 'decidere' && decidere" :carte="carteDaDecidere" :scelte="scelte" :emissione="decidere.indirizzo_emissione"
          :riallinea-fondi="indirizzi.riallinea_fondi" :nuovo="nuovo.anno" :nuovo-anni="nuovo.anni" :vecchio="oggetto.anno" :condominio-id="condominio.id" @guida="apriLaGuida" @emetti="apriLaFinestraDelleRate" />

        <!-- ── Rate non pagate ──────────────────────────────────────────── -->
        <div v-else-if="passo.chiave === 'rate' && rate_non_pagate" data-testid="passo-rate">
          <div class="space-y-3 px-4 py-3">
          <!-- La testa come quella delle carte di «Da decidere»: la frase, «Come funziona» (la guida alla sezione delle rate non pagate) e il badge della scelta -->
          <div class="flex flex-wrap items-start justify-between gap-x-3 gap-y-1.5" data-testid="testa-delle-rate">
            <h3 class="min-w-0 flex-1 basis-56 text-[13px] leading-snug font-semibold break-words text-foreground" data-testid="frase-delle-rate">{{ fraseDelleRateNonPagate }}
              <button v-if="rate_non_pagate.chi?.length" type="button" :class="PULSANTE_DELLA_RIGA" class="ml-1 align-middle" data-azione="chi-sono" @click="apriCassetto('chi', 'Chi sono')">Chi sono<ArrowRight class="size-3 shrink-0" aria-hidden="true" /></button>
            </h3>
            <span class="flex shrink-0 items-center gap-2">
              <button type="button" class="text-xs font-medium whitespace-nowrap text-muted-foreground underline underline-offset-2 hover:text-foreground" data-azione="come-funziona-rate" @click="apriLaGuida('rate_non_pagate')">Come funziona</button>
              <span :class="[BADGE, scelte.rate_non_pagate ? VERDE : AMBRA]" data-testid="badge-delle-rate">
                <Check v-if="scelte.rate_non_pagate" class="mr-0.5 size-3" aria-hidden="true" />{{ scelte.rate_non_pagate ? 'Scelto' : 'Da scegliere' }}
              </span>
            </span>
          </div>
          <div class="grid gap-2 sm:grid-cols-2" data-testid="esempio-delle-rate">
            <SchedaDellaScelta valore="restano" gruppo="rate-non-pagate" nome="Restano sulle loro rate" :attiva="scelte.rate_non_pagate === 'restano'"
              :frase="esempio?.minuscola ? `${esempio.nome} paga ${esempio.minuscola} ${esempio.quante === 1 ? 'dove è, con la sua scadenza' : 'dove sono, con le loro scadenze'}. Il saldo ${annoDetto(nuovo.anno, 'del')} è solo il conguaglio.` : 'Le rate non pagate si pagano dove sono; il saldo non le conta.'"
              @scegli="scelte.rate_non_pagate = 'restano'">
              <table v-if="esempio?.riga" class="mt-2 w-full text-xs tabular-nums" data-testid="prima-e-dopo-restano">
                <tbody>
                  <tr><td class="py-0.5 pr-2 text-muted-foreground">{{ esempio.riga }}</td><td class="py-0.5 text-right">{{ euro(esempio.nonPagate) }} da pagare</td></tr>
                  <tr><td class="py-0.5 pr-2 text-muted-foreground">{{ esempio.saldo }}</td><td class="py-0.5 text-right">{{ euro(esempio.restano) }}</td></tr>
                </tbody>
              </table>
              <span class="mt-1.5 block text-xs text-muted-foreground">Quando: c'è già un sollecito o un decreto ingiuntivo su quella rata, e vuoi che resti lei.</span>
            </SchedaDellaScelta>
            <SchedaDellaScelta valore="nel_saldo" gruppo="rate-non-pagate" nome="Vanno nel saldo" :attiva="scelte.rate_non_pagate === 'nel_saldo'"
              :frase="esempio?.rate ? `${esempio.rate} ${risultanoPortate(esempio.quante, nuovo.anni ?? nuovo.anno)}, e i ${euro(esempio.nonPagate)} entrano nel saldo ${annoDetto(nuovo.anno, 'del')}: un numero solo, chiesto con le rate ${annoDetto(nuovo.anno, 'del')}.` : 'Ognuno ha un solo saldo, con dentro ciò che non ha pagato.'"
              @scegli="scelte.rate_non_pagate = 'nel_saldo'">
              <table v-if="esempio?.riga" class="mt-2 w-full text-xs tabular-nums" data-testid="prima-e-dopo-nel-saldo">
                <tbody>
                  <tr><td class="py-0.5 pr-2 text-muted-foreground">{{ esempio.riga }}</td><td class="py-0.5 text-right">{{ esempio.quante === 1 ? 'portata' : 'portate' }} nel {{ nuovo.anni ?? nuovo.anno }}</td></tr>
                  <tr><td class="py-0.5 pr-2 text-muted-foreground">{{ esempio.saldo }}</td><td class="py-0.5 text-right">{{ euro(esempio.nelSaldo) }}</td></tr>
                </tbody>
              </table>
              <span v-for="frase in rate_non_pagate.inquilini ?? []" :key="frase" class="mt-1.5 block text-xs text-foreground" data-testid="rate-dell-inquilino">{{ frase }}</span>
              <span class="mt-1.5 block text-xs text-muted-foreground">Quando: vuoi ripartire con un conto solo per persona. Interessi e solleciti già addebitati restano sulla rata vecchia.</span>
            </SchedaDellaScelta>
          </div>
          <p v-if="rate_non_pagate.crediti" class="text-xs text-foreground" data-testid="crediti-che-restano">{{ rate_non_pagate.crediti }}</p>
          <p class="text-xs text-muted-foreground">La scelta vale per tutto il condominio e la prossima chiusura la propone uguale.</p>
          </div>
          <!-- L'accordo di rientro: nasce dopo «Vanno nel saldo», e si sceglie qui sotto le due schede -->
          <div v-if="carteDelleRate.length" class="border-t border-border" data-testid="carte-delle-rate">
            <CarteDaDecidere :carte="carteDelleRate" :scelte="scelte" :emissione="decidere?.indirizzo_emissione ?? indirizzi.piani_del_nuovo" :riallinea-fondi="indirizzi.riallinea_fondi"
              :nuovo="nuovo.anno" :nuovo-anni="nuovo.anni" :vecchio="oggetto.anno" :condominio-id="condominio.id" @guida="apriLaGuida" @emetti="apriLaFinestraDelleRate" />
          </div>
        </div>

        <!-- ── Conferma ─────────────────────────────────────────────────── -->
        <div v-else-if="passo.chiave === 'conferma' && !conferma" class="px-4 py-3" data-testid="passo-conferma">
          <p class="text-[13px] text-muted-foreground">Sto rileggendo le scelte…</p>
        </div>
        <PassoDellaConferma v-else-if="passo.chiave === 'conferma' && conferma" :conferma="conferma" :modo="modo" :oggetto="oggetto" :nuovo="nuovo.anno" :delibera="delibera" @vai="vai" />

        <!-- In fondo, dal tablet in su -->
        <div :class="BARRA" data-testid="barra">
          <button type="button" :class="PULSANTE_CHIARO" :style="{ visibility: indice === 0 ? 'hidden' : 'visible' }" data-azione="passo-prima" @click="indietro">
            <ChevronLeft class="size-3.5 shrink-0" aria-hidden="true" />Il passo prima
          </button>
          <p class="min-w-0 flex-1 text-center text-xs" :class="avantiSpento && !inCorso ? 'text-rose-700 dark:text-rose-300' : 'text-muted-foreground'" data-testid="frase-del-passo">{{ fraseDelPasso }}</p>
          <button type="button" :class="PULSANTE_NERO" :disabled="avantiSpento" data-azione="avanti" @click="avanti">
            <template v-if="!ultimo">Avanti<ChevronRight class="size-3.5 shrink-0" aria-hidden="true" /></template>
            <template v-else>
              <LoaderCircle v-if="inCorso" class="size-3.5 shrink-0 animate-spin" aria-hidden="true" />
              <Check v-else class="size-3.5 shrink-0" aria-hidden="true" />{{ conferma?.pulsante ?? `Approva ${oggetto.il}` }}
            </template>
          </button>
        </div>
      </section>

      <!-- Al telefono: la barra fissa in basso -->
      <div class="fixed inset-x-0 bottom-0 z-40 flex flex-wrap items-center gap-2 border-t border-border bg-card/95 px-4 pt-2 pb-[max(0.625rem,env(safe-area-inset-bottom))] backdrop-blur sm:hidden" data-testid="barra-telefono">
        <p class="w-full text-center text-xs" :class="avantiSpento && !inCorso ? 'text-rose-700 dark:text-rose-300' : 'text-muted-foreground'">{{ fraseDelPasso }}</p>
        <button v-if="indice > 0" type="button" data-azione="passo-prima-telefono" class="inline-flex h-[34px] flex-1 items-center justify-center gap-1.5 rounded-lg border border-border bg-card px-3 text-xs font-semibold text-foreground transition-colors hover:bg-muted/70" @click="indietro">
          <ChevronLeft class="size-3.5 shrink-0" aria-hidden="true" />Il passo prima
        </button>
        <button type="button" :disabled="avantiSpento" data-azione="avanti-telefono" class="inline-flex h-[34px] flex-[1.6] items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-3 text-xs font-semibold text-white transition-colors hover:bg-neutral-800 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-white dark:text-neutral-950" @click="avanti">
          <template v-if="!ultimo">Avanti<ChevronRight class="size-3.5 shrink-0" aria-hidden="true" /></template>
          <template v-else><Check class="size-3.5 shrink-0" aria-hidden="true" />{{ conferma?.pulsante ?? `Approva ${oggetto.il}` }}</template>
        </button>
      </div>
    </div>

    <FinestraEmettiRate v-model:open="finestraDelleRate" :anno="oggetto.anno" :nuovo="nuovo.anno" :condominio-id="condominio.id" :rate="rateDellaFinestra" @emesse="dopoLEmissione" />
    <ApprovaEsercizioGuide v-model:open="mostraGuida" :scheda="schedaDellaGuida" :sezione="sezioneDellaGuida" />
    <CassettoDellApprovazione v-model:open="mostraCassetto" :pila="pila" :cassetto="cassettoInCima" :sotto="cassettoSotto" :chi="rate_non_pagate?.chi ?? []" :anno="oggetto.anno" :delibera="delibera"
      @apri="(k, t) => apriCassetto(k, t, true)" @indietro="tornaIndietro" />
  </GestionaleLayout>
</template>
