<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * «Apri il 2027»: l'apertura guidata del nuovo esercizio (1.13.0-beta.2, decisioni 1081, 1088–1091, 1094, 1145, 1147), come la bozza approvata
 * (`docs/design/apertura_esercizio_wizard_bozza.html`).
 *
 * - **La grafica nuova** (decisione 1087): le classi della grafica nuova scritte qui in testa, come nelle impostazioni generali della grafica nuova;
 *   nessun file condiviso cambia. Il titolo c'è solo per chi legge lo schermo, niente briciole; in alto «‹ Torna agli esercizi» (o «‹ Torna» alla
 *   pagina da cui si è arrivati, `ritorno`), il condominio e «Guida» nera, ultima a destra. Dalla fila di «Apri gli esercizi» (Coda 990, `fila`):
 *   «‹ Torna alla fila», accanto al condominio quanti ne sono aperti oggi, «aperti oggi: 1 di 6», come la fila (decisione 1200), e nella conferma dove
 *   si torna dopo il clic.
 * - **La strada dei cinque passi** (decisione 1090): Controlli, Le date, Le gestioni, Il preventivo, Conferma. Il comportamento è quello della strada
 *   dell'assemblea, riscritto qui senza toccarla: il cerchio nero è il passo di adesso, verde con la spunta un passo fatto, la linea verde fino all'ultimo
 *   passo raggiunto; un passo raggiunto si riapre dalla strada, uno dopo no; al telefono «Passo 1 di 5» con la barra e l'elenco. In fondo la barra che
 *   resta visibile: «‹ Il passo prima», la frase del passo, «Avanti»; all'ultimo passo «Apri il 2027» con la spunta.
 * - **La pagina non chiama il server fino alla conferma** (standard 16): i controlli, la proposta e le conseguenze arrivano con la pagina; le date si
 *   controllano qui (`lib/gestionale/esercizi/dateDellApertura.ts`); il modulo e il passo restano con «indietro» del browser (`useForm` con la chiave,
 *   `useRemember`). Il clic manda `{ nome, data_inizio, data_fine, gestioni, piani, preventivo, ritorno }`; un errore riapre il passo del suo campo.
 * - **Le registrazioni datate nel nuovo periodo passano al clic** (decisione 1126): il passo «Conferma» le conta per tipo, con le gestioni spuntate
 *   al passo 3, e dice quali restano nel vecchio e perché (prop `spostamento`).
 * - **I piani rate con tutte le rate nel nuovo passano con le loro emissioni** (decisione 1126): una riga per piano al passo «Conferma», con la casella
 *   (spenta e senza spunta se un motivo lo tiene nel vecchio); `form.piani` tiene solo i piani che la pagina mostra come passanti e va nel modulo che il clic manda, accanto a `gestioni`.
 * - **Nessuna scrittura nel giornale** all'apertura (decisione 1082): lo dice il passo «Conferma».
 *
 * Il denaro arriva in centesimi e si scrive con `euro()`, come `MoneyHelper::format`.
 */
import { computed, ref, watch } from 'vue';
import { Head, Link, useForm, usePage, useRemember } from '@inertiajs/vue3';
import { BookOpen, Check, ChevronDown, ChevronLeft, ChevronRight, LoaderCircle } from 'lucide-vue-next';
import GestionaleLayout from '@/layouts/GestionaleLayout.vue';
import CampoGiorno from '@/components/CampoGiorno.vue';
import InputError from '@/components/InputError.vue';
import Alert from '@/components/Alert.vue';
import SuggerimentoDellaI from '@/components/assemblee/convocazione/SuggerimentoDellaI.vue';
import RigheDelControllo, { type GruppoDelControllo, type RigaDelControllo } from '@/components/gestionale/esercizi/RigheDelControllo.vue';
import { conIlRitorno } from '@/lib/gestionale/esercizi/ritornoAllApertura';
import AperturaEsercizioGuide from '@/components/guides/AperturaEsercizioGuide.vue';
import { usePermission } from '@/composables/permissions';
import { giornoItaliano } from '@/lib/giorno';
import { euro } from '@/lib/gestionale/fatture/fatturaRettificata';
import { avvisoDelBuco, controlloDelleDate, esempioDiDieciMesi, etichettaDelPeriodo } from '@/lib/gestionale/esercizi/dateDellApertura';
import { MOMENTI_DELL_ESERCIZIO } from '@/lib/gestionale/esercizi/constants';
import type { Building } from '@/types/buildings';
import type { Flash } from '@/types/flash';

type Livello = 'a_posto' | 'da_guardare' | 'per_sapere';
/** `stato` per l'uscente: senza un esercizio in corso si parte dall'ultimo, che resta com'è (decisione 1219). */
interface Periodo { id: number; nome: string; data_inizio: string; data_fine: string; stato?: string }
interface Controllo {
  chiave: string;
  livello: Livello;
  frase: string;
  dettaglio: string | null;
  collegamento: { etichetta: string; href: string } | null;
  /** Le righe divise (1228): la descrizione e, quando ci sono, la data, l'importo e la nota. */
  righe: RigaDelControllo[];
  /** Le righe oltre quelle mandate (il server ne manda al più 8, tutte per un controllo senza la pagina che le elenca): 0 se non ne resta nessuna. */
  altre: number;
  /** Le registrazioni per tipo (1228), o null per un controllo senza registrazioni. */
  gruppi?: GruppoDelControllo[] | null;
  /** Il perché detto una volta, quando è lo stesso per tutte le registrazioni (1228). */
  motivo?: string | null;
}
/** Una voce del preventivo dell'uscente che nessun suo piano chiede tutta (decisioni 1159 (b) e 1160): le tre cifre in centesimi. */
interface VoceNonARate {
  id: number; nome: string; gestione: string;
  preventivo_cents: number; chiesto_cents: number; speso_cents: number; non_a_rate_cents: number; da_recuperare_cents: number;
  ceduti: Array<{ a: string; importo_cents: number }>;
}
interface NonARate {
  voci: VoceNonARate[]; non_a_rate_cents: number; da_recuperare_cents: number; piani: { etichetta: string; href: string } | null;
}
/** Il preventivo di una gestione (`AperturaDellEsercizio::preventivo`): il totale delle voci di spesa, quante e le prime per importo, in centesimi. */
interface Preventivo { totale_cents: number; voci: number; prime: Array<{ nome: string; importo_cents: number }> }
interface GestioneProposta {
  id: number; nome: string; tipo: 'ordinaria' | 'straordinaria'; sempre: boolean; spuntata: boolean; badge: 'Sempre' | 'Continua' | 'Finita' | 'Da scegliere'; motivo: string;
  /** Le date della gestione, aaaa-mm-gg (null: un confine aperto), e il suo preventivo (Coda 985); mancano in una risposta di prima. */
  dal?: string | null; al?: string | null; preventivo?: Preventivo;
}
/** Le rate degli esercizi di prima, emesse e non pagate (Coda 985, R7): `esercizio` con la preposizione, «del 2024». */
interface RatePrima { esercizio: string; numero: number; totale_cents: number }
/** Le cifre di un tipo di registrazione che passa nel nuovo (1126), in centesimi: quante, l'importo e ciò che cambiano nel rendiconto del vecchio. */
interface TipoSpostato { numero: number; importo: number; costi: number; quote: number; entrate: number; cassa: number }
/** Una riga di un gruppo: le registrazioni di un tipo con una data (`TipoSpostato` con la data e il tipo); `casse`, le cifre di cassa per l'id della cassa. */
interface RigaSpostata extends TipoSpostato { data: string; tipo: string; casse?: Record<string, number> | number[] }
/**
 * Le catene che hanno le stesse gestioni e gli stessi motivi per cui restano, con le date più vecchia e più nuova delle loro registrazioni (`dal`, `al`) e
 * le righe di ciò che è datato dopo l'inizio del nuovo: la pagina conta quelle dentro il periodo scritto al passo 2. `prima` è il motivo fisso o null;
 * `storno` e `piano` sono motivi che restano comunque; `maturato` è la fine del costo maturato più vecchio (resta se è prima dell'inizio del nuovo).
 */
interface GruppoSpostato {
  gestioni: number[]; prima: string | null; storno: boolean; piano?: boolean; maturato: string | null; dal: string; al: string; righe: RigaSpostata[];
  /** I piani non già nel nuovo le cui emissioni o fatture sono nella catena (0: un'emissione senza piano, non passa mai) e se c'è un'emissione; mancano in una risposta di prima, che ha `piano`. */
  piani?: number[]; emissione?: boolean;
}
/** Un piano rate dell'uscente con tutte le scadenze dopo la sua fine (`PianiDelNuovoPeriodo::perLaPagina`): le cifre in centesimi, le date aaaa-mm-gg. */
interface PianoCandidato {
  id: number; nome: string; gestione_id: number; stato: string; href: string;
  /** Lo stato in parole («In bozza», «Approvato»); manca in una risposta di prima. */
  stato_etichetta?: string;
  rate: { numero: number; dal: string; al: string; emesse: number; totale_cents: number };
  non_pagate: { numero: number; totale_cents: number };
  /** Il motivo fisso che lo tiene nel vecchio, o null. */
  prima: string | null;
  /** La frase di questo piano per il suo motivo fisso (una voce, un altro piano): se c'è, vale al posto di quella fissa. */
  frase_prima?: string | null;
  /** «Parti vuoto» azzererebbe voci del piano che non hanno una cifra scritta; manca in una risposta di prima. */
  vuoto_lo_azzera?: boolean;
  /** Le rate emesse prima del nuovo si possono annullare (nessun incasso): la frase delle date miste lo consiglia; manca in una risposta di prima. */
  annullabile?: boolean;
  catena: { dal: string | null; al: string | null; storno: boolean; maturato: string | null; gestioni: number[] };
  insieme: number[];
  ricalcolo: { dal: string; al: string; uguali: boolean; frase: string | null };
}

const props = defineProps<{
  condominio: Building;
  /** Le prop di ogni pagina del gestionale, per il layout: la pagina non le legge. */
  esercizio?: unknown;
  condomini?: Building[];
  ritorno: string | null;
  /** Aperto dalla fila di «Apri gli esercizi» (Coda 990): gli aperti oggi su tutta la fila, il prossimo da aprire (null se non ne resta nessuno) e oggi, aaaa-mm-gg. */
  fila?: { aperti: number; totale: number; prossimo: string | null; oggi?: string } | null;
  uscente: Periodo;
  esistente: Periodo | null;
  controlli: Controllo[];
  proposta: {
    nome: string; data_inizio: string; data_fine: string;
    /** I giorni senza esercizio fra l'uscente e il nuovo, se ci sono (con l'esistente che comincia dopo): aaaa-mm-gg. */
    buco?: { dal: string; al: string } | null;
    gestioni: GestioneProposta[];
    preventivo: Preventivo & {
      /** Le voci che nessun piano dell'uscente chiede tutta (1160); manca in una risposta di prima della 1.13.0-beta.2. */
      non_a_rate?: NonARate;
    };
  };
  /** Ciò che al clic passa nel nuovo, per gruppi di gestioni; manca nelle risposte di prima dello spostamento al clic (1126). */
  spostamento?: {
    sigillato: boolean; gruppi: GruppoSpostato[]; gestioni: Record<string, string>; agganciate: number[]; motivi: Record<string, string>;
    /** I piani candidati e le frasi dei loro motivi fissi; mancano in una risposta di prima dello spostamento dei piani. */
    piani?: PianoCandidato[]; motivi_dei_piani?: Record<string, string>;
  };
  conseguenze: {
    rate_non_pagate: { numero: number; totale_cents: number };
    /** Manca in una risposta di prima della Coda 985. */
    rate_prima?: RatePrima[];
    /** Il riporto di oggi di ogni cassa reale; `cassa_id` e `da_apertura` mancano in una risposta di prima dello spostamento al clic. */
    casse: Array<{ cassa_id?: number; nome: string; saldo_cents: number; da_apertura?: boolean }>;
  };
}>();

/* -------------------------------------------------
 * Le classi della grafica nuova (decisione 1087), da `impostazioni/caselle/classi.ts` della grafica nuova: all'unione diventano un import.
 * ------------------------------------------------- */
/** I pulsanti chiari di 30 px: «‹ Torna agli esercizi», «‹ Il passo prima». */
const PULSANTE_CHIARO = 'inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg border border-neutral-300 bg-card px-2.5 text-xs font-semibold whitespace-nowrap text-foreground shadow-2xs transition-colors hover:bg-muted/70 disabled:cursor-not-allowed disabled:opacity-50 dark:border-border';
/** Il pulsante nero: «Guida» in alto, «Avanti» e «Apri il 2027» in basso. */
const PULSANTE_NERO = 'inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-2.5 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200';
/** Il riquadro della pagina. */
const RIQUADRO = 'rounded-xl border border-border bg-card shadow-2xs';
/** Un avviso che non è un errore: grigio. */
const AVVISO = 'flex items-start gap-1.5 rounded-md border border-border bg-muted/50 px-3 py-2 text-xs leading-snug text-foreground';
/** Un avviso da guardare: ambra. */
const AVVISO_DA_FARE = 'flex items-start gap-1.5 rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-xs leading-snug text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200';
/** Gli stessi avvisi su più righe, senza la riga flessibile: le voci che nessun piano chiede (1160), ambra con qualcosa da recuperare, grigie senza. */
const RIQUADRO_DA_FARE = 'block rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-xs leading-snug text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200';
const RIQUADRO_GRIGIO = 'block rounded-md border border-border bg-muted/50 px-3 py-2 text-xs leading-snug text-foreground';
/** Ciò che ferma «Avanti» e gli errori del server: rosso. */
const AVVISO_CHE_FERMA = 'flex items-start gap-1.5 rounded-md border border-rose-200 bg-rose-50 px-3 py-2 text-xs leading-snug text-rose-800 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-200';
/** La barra in fondo: resta visibile mentre si scorre (dal tablet in su; al telefono è la barra fissa in basso). */
const BARRA = 'z-10 hidden items-center justify-between gap-3 rounded-b-xl border-t border-border bg-card px-4 py-2.5 sm:sticky sm:bottom-0 sm:flex sm:shadow-[0_-6px_12px_-10px_rgba(15,23,42,0.25)]';
/** Un campo del modulo, alto 36 px. */
const CAMPO = 'h-9 w-full rounded-lg border border-border bg-card px-2.5 text-sm text-foreground shadow-none focus:border-foreground focus:outline-none disabled:cursor-not-allowed disabled:opacity-60';
const ETICHETTA = 'mb-1 flex items-center gap-1.5 text-xs text-muted-foreground';
/** I badge: `rounded-md`, mai pillole (decisione 399). Verde fatto, ambra da guardare, grigio da sapere. */
const BADGE = 'inline-flex items-center whitespace-nowrap rounded-md px-1.5 py-px text-xs font-medium';
const VERDE = 'bg-emerald-50 text-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300';
const AMBRA = 'bg-amber-50 text-amber-800 dark:bg-amber-950/50 dark:text-amber-300';
const GRIGIO = 'bg-muted text-muted-foreground';
const COLLEGAMENTO = 'text-xs font-medium whitespace-nowrap text-foreground underline underline-offset-2 hover:text-muted-foreground';

const LIVELLI: Record<Livello, { testo: string; classi: string }> = {
  a_posto: { testo: 'A posto', classi: VERDE },
  da_guardare: { testo: 'Da guardare', classi: AMBRA },
  per_sapere: { testo: 'Per sapere', classi: GRIGIO },
};
const BADGE_DELLA_GESTIONE: Record<GestioneProposta['badge'], string> = { Sempre: GRIGIO, Continua: VERDE, Finita: GRIGIO, 'Da scegliere': AMBRA };

const { generatePath } = usePermission();
const page = usePage<{ flash?: { message?: Flash } }>();
const flashMessage = computed(() => page.props.flash?.message);

const mostraGuida = ref(false);

/* -------------------------------------------------
 * Il modulo: resta con «indietro» del browser
 * ------------------------------------------------- */
const chiave = `apertura-esercizio-${props.condominio.id}`;
const daAprire = props.esistente ?? props.proposta;
const form = useForm(chiave, {
  nome: props.esistente?.nome ?? props.proposta.nome,
  data_inizio: daAprire.data_inizio.slice(0, 10),
  data_fine: daAprire.data_fine.slice(0, 10),
  gestioni: props.proposta.gestioni.filter((g) => !g.sempre && g.spuntata).map((g) => g.id),
  /** I piani che il clic manda: solo quelli che la pagina mostra come passanti (`pianiDelNuovo`), sempre allineati; la scelta delle caselle sta in `pianiScelti`. */
  piani: [] as number[],
  preventivo: 'importi' as 'importi' | 'vuoto',
  ritorno: props.ritorno,
});

/** Il passo aperto e l'ultimo raggiunto: un passo raggiunto si riapre dalla strada, uno dopo no. */
const strada = useRemember({ passo: 0, raggiunto: 0 }, `${chiave}-passo`);

/* -------------------------------------------------
 * Le etichette: «il 2026», «il 2027»
 * ------------------------------------------------- */
const vecchio = computed(() => etichettaDelPeriodo(props.uscente.data_inizio, props.uscente.data_fine) || props.uscente.nome);
const nuovo = computed(() => etichettaDelPeriodo(form.data_inizio, form.data_fine) || etichettaDelPeriodo(daAprire.data_inizio, daAprire.data_fine));
const fineUscente = computed(() => giornoItaliano(props.uscente.data_fine));
/** Senza un esercizio in corso (1219): l'etichetta dello stato in cui il vecchio resta, «Bloccato» o «Approvato»; null se è in corso e diventa terminato. */
const statoCheResta = computed(() => (props.uscente.stato && props.uscente.stato !== 'aperto'
  ? (MOMENTI_DELL_ESERCIZIO[props.uscente.stato as keyof typeof MOMENTI_DELL_ESERCIZIO]?.label ?? props.uscente.stato) : null));
/** Bloccato o approvato: chiuso alla scrittura, le scritture di chiusura non arriveranno da un'approvazione. */
const vecchioChiuso = computed(() => props.uscente.stato === 'bloccato' || props.uscente.stato === 'approvato');

/* -------------------------------------------------
 * I passi
 * ------------------------------------------------- */
const PASSI = computed(() => [
  { nome: 'Controlli', sotto: `Che cosa guardare prima di aprire il ${nuovo.value}. Nessun controllo ferma l'apertura.` },
  { nome: 'Le date', sotto: 'Il nome e il periodo del nuovo esercizio.' },
  { nome: 'Le gestioni', sotto: `Quali gestioni continuano nel ${nuovo.value}.` },
  { nome: 'Il preventivo', sotto: `Da dove parte il preventivo del ${nuovo.value}.` },
  { nome: 'Conferma', sotto: `Rileggi e apri. Il ${vecchio.value} non perde niente.` },
]);
const ULTIMO = 4;
const passo = computed(() => PASSI.value[strada.value.passo]);

const elencoAperto = ref(false);
function apri(i: number) {
  if (i > strada.value.raggiunto) return;
  strada.value.passo = i;
  elencoAperto.value = false;
}

/* Il passo 1: i controlli */
const daGuardare = computed(() => props.controlli.filter((c) => c.livello === 'da_guardare').length);

/* Il passo 2: le date */
// Il buco lo dice il server quando c'è (decisione 1150), con la sua frase: allora il controllo delle date non lo ripete.
const date = computed(() => controlloDelleDate(props.uscente.data_fine, form.data_inizio, form.data_fine, props.uscente.data_inizio,
  { conIlBuco: !props.proposta.buco }));
const buco = computed(() => (props.proposta.buco ? avvisoDelBuco(props.proposta.buco, nuovo.value) : null));
const esempioDelleDate = computed(() => {
  const esempio = esempioDiDieciMesi(form.data_inizio);
  if (!esempio) return '';
  const giornoEMese = (d: string) => giornoItaliano(d).slice(0, 5);

  return `Per esempio, un condominio che passa all'anno dal ${giornoEMese(esempio.prossimo)} al ${giornoEMese(esempio.fine)} scrive `
    + `${giornoItaliano(esempio.fine)} in «Al»: il ${etichettaDelPeriodo(form.data_inizio, esempio.fine)} dura dieci mesi e il prossimo comincia il `
    + `${giornoItaliano(esempio.prossimo)}.`;
});

/* Il passo 3: le gestioni */
const ordinarie = computed(() => props.proposta.gestioni.filter((g) => g.sempre));
const straordinarie = computed(() => props.proposta.gestioni.filter((g) => !g.sempre));
const spuntate = computed(() => straordinarie.value.filter((g) => form.gestioni.includes(g.id)));
/** Un condominio senza gestione ordinaria (decisione 1149): il nuovo si apre senza preventivo, e le frasi non dicono «l'ordinaria». */
const senzaOrdinaria = computed(() => ordinarie.value.length === 0);
function cambia(id: number, si: boolean) {
  form.gestioni = si ? [...new Set([...form.gestioni, id])] : form.gestioni.filter((g) => g !== id);
  form.clearErrors('gestioni');
}
/**
 * Il periodo della gestione nel nuovo, come lo scrive il clic (`CreazioneDellaGestione::periodoNellEsercizio`, Coda 985 R1): l'intersezione con le date
 * del passo «Le date», una data che manca è un confine aperto; null se non hanno un giorno in comune. L'ordinaria di sempre ha le date dell'esercizio.
 */
function periodoNelNuovo(g: GestioneProposta): { dal: string; al: string } | null {
  if (g.sempre) return { dal: form.data_inizio, al: form.data_fine };
  const dal = g.dal && g.dal > form.data_inizio ? g.dal : form.data_inizio;
  const al = g.al && g.al < form.data_fine ? g.al : form.data_fine;

  return dal > al ? null : { dal, al };
}
/** La riga sotto il motivo: «Nel 2027: dal 01/01/2027 al 30/09/2027». Per l'ordinaria di sempre il motivo stesso, con le date del passo 2. */
const fraseDelPeriodo = (g: GestioneProposta) => {
  const p = periodoNelNuovo(g);
  // Un'ordinaria senza un periodo il clic la tratta come tutto l'anno (la azzera «Parti vuoto»): la frase lo dice (scettico della Coda 985).
  if (p === null && g.tipo === 'ordinaria') {
    return `Nel ${nuovo.value}: nessun giorno in comune; senza un periodo vale tutto l'anno, dal ${giornoItaliano(form.data_inizio)} al ${giornoItaliano(form.data_fine)}`;
  }
  if (p === null) return `Nel ${nuovo.value}: nessun giorno in comune, resta senza un periodo`;

  return `Nel ${nuovo.value}: dal ${giornoItaliano(p.dal)} al ${giornoItaliano(p.al)}`;
};
const motivo = (g: GestioneProposta) => (g.sempre ? `Sempre, dal ${giornoItaliano(form.data_inizio)} al ${giornoItaliano(form.data_fine)}` : g.motivo);
const elencoDeiNomi = (nomi: string[]) => {
  const tra = nomi.map((n) => `«${n}»`);

  return tra.length < 2 ? tra.join('') : `${tra.slice(0, -1).join(', ')} e ${tra[tra.length - 1]}`;
};

/* Il passo 4: il preventivo */
const preventivo = computed(() => props.proposta.preventivo);
const NESSUN_PREVENTIVO: Preventivo = { totale_cents: 0, voci: 0, prime: [] };
/** Il preventivo di una gestione; l'ordinaria di sempre, in una risposta di prima, ha quello del passo. */
const preventivoDi = (g: GestioneProposta): Preventivo => g.preventivo ?? (g.sempre ? preventivo.value : NESSUN_PREVENTIVO);
/**
 * Le gestioni che seguono la scelta del passo (Coda 985, R3), come le azzera il clic con «Parti vuoto» (1147, 1188): l'ordinaria di sempre e le altre
 * ordinarie spuntate che nel nuovo valgono tutto l'anno (il periodo dell'esercizio, o nessun periodo: il clic le tratta come tutto l'anno).
 */
const tuttoLAnno = (g: GestioneProposta) => {
  if (g.sempre) return true;
  const p = periodoNelNuovo(g);

  return g.tipo === 'ordinaria' && (p === null || (p.dal === form.data_inizio && p.al === form.data_fine));
};
const seguonoLaScelta = computed(() => [...ordinarie.value, ...spuntate.value.filter(tuttoLAnno)]);
/** Le altre portate, straordinarie e ordinarie per una parte dell'anno (un riscaldamento a cavallo): tengono il loro preventivo (1169, 1180). */
const tengonoIlLoro = computed(() => spuntate.value.filter((g) => !tuttoLAnno(g)));
/** Il totale e le voci di «Parti dagli importi»: tutte le ordinarie di tutto l'anno, non solo la prima. */
const totaleDellaScelta = computed(() => seguonoLaScelta.value.reduce((t, g) => t + preventivoDi(g).totale_cents, 0));
const vociDellaScelta = computed(() => seguonoLaScelta.value.reduce((t, g) => t + preventivoDi(g).voci, 0));
/** Le gestioni della tabella del passo: chi segue la scelta, poi chi tiene il suo; senza il preventivo (una risposta di prima) una gestione non si mostra. */
const nellaTabella = computed(() => [...seguonoLaScelta.value, ...tengonoIlLoro.value].filter((g) => g.sempre || g.preventivo));
const altreVoci = (g: GestioneProposta) => Math.max(preventivoDi(g).voci - preventivoDi(g).prime.length, 0);
/** La cifra di partenza nel nuovo: € 0,00 per chi segue «Parti vuoto». */
const partenza = (g: GestioneProposta, cents: number) => (form.preventivo === 'vuoto' && tuttoLAnno(g) ? 0 : cents);
const sottoDellaGestione = (g: GestioneProposta) => {
  if (tuttoLAnno(g)) return form.preventivo === 'vuoto' ? 'Tutto l\'anno: parte da € 0,00' : `Tutto l'anno: parte dagli importi del ${vecchio.value}`;
  const p = periodoNelNuovo(g);

  // La cifra è il preventivo di tutta la gestione, non la parte del nuovo esercizio (scettico della Coda 985).
  return p === null ? 'Tiene il suo preventivo, di tutta la gestione'
    : `Tiene il suo preventivo, di tutta la gestione; nel ${nuovo.value} dal ${giornoItaliano(p.dal)} al ${giornoItaliano(p.al)}`;
};
/** Le voci che nessun piano del vecchio chiede tutta (1159 (b), 1160): si dicono qui, nessun pulsante le porta nel preventivo del nuovo. */
const nonARate = computed<NonARate>(() => preventivo.value.non_a_rate ?? { voci: [], non_a_rate_cents: 0, da_recuperare_cents: 0, piani: null });
/** Sotto «Parti dagli importi»: il totale e quante voci, o che non ce n'è nessuna con un importo (mai «€ 0,00 in 0 voci»). */
const importiDelPreventivo = computed(() => {
  const n = vociDellaScelta.value;
  if (n === 0) return 'Nessuna voce con un importo';

  return `${euro(totaleDellaScelta.value)} in ${n} ${n === 1 ? 'voce' : 'voci'}`;
});

/* Il passo 5: che cosa succede */
/** Le rate non pagate del vecchio: senza quelle dei piani che passano (si incassano nel nuovo, con il loro piano). */
const rate = computed(() => {
  const r = props.conseguenze.rate_non_pagate;
  const passate = pianiDelNuovo.value.passano.reduce((t, p) => ({ numero: t.numero + p.non_pagate.numero, totale: t.totale + p.non_pagate.totale_cents }), { numero: 0, totale: 0 });

  return { numero: Math.max(r.numero - passate.numero, 0), totale_cents: Math.max(r.totale_cents - passate.totale, 0) };
});
/** L'ultima riga di «Che cosa succede»: il piano del nuovo si crea dopo, a meno che passi quello della prima ordinaria. */
const fraseDelPianoDelNuovo = computed(() => {
  const prima = ordinarie.value[0];
  const nomi = pianiDelNuovo.value.passano.filter((p) => prima && p.gestione_id === prima.id).map((p) => p.nome);
  if (nomi.length === 0) return `Il piano rate del ${nuovo.value} lo crei dopo, dal preventivo`;

  return nomi.length === 1 ? `Il piano rate «${nomi[0]}» passa nel ${nuovo.value} con le sue rate`
    : `I piani rate ${elencoDeiNomi(nomi)} passano nel ${nuovo.value} con le loro rate`;
});
const fraseDelleRate = computed(() => {
  if (rate.value.numero === 0) return `Nessuna rata del ${vecchio.value} da incassare`;
  if (rate.value.numero === 1) return `La rata del ${vecchio.value} non pagata (${euro(rate.value.totale_cents)}) resta incassabile sul suo piano`;

  return `Le ${rate.value.numero} rate del ${vecchio.value} non pagate (${euro(rate.value.totale_cents)}) restano incassabili sui loro piani`;
});
/** Le rate degli esercizi di prima che restano da incassare (Coda 985, R7): prima la riga del vecchio taceva i debiti più vecchi. */
const ratePrima = computed(() => (props.conseguenze.rate_prima ?? []).map((r) => (r.numero === 1
  ? `La rata ${r.esercizio} non pagata (${euro(r.totale_cents)}) resta incassabile sul suo piano`
  : `Le ${r.numero} rate ${r.esercizio} non pagate (${euro(r.totale_cents)}) restano incassabili sui loro piani`)));
/** Il preventivo nella conferma (Coda 985, R4): la scelta del passo 4, con il totale, e chi tiene il suo. */
const fraseDelPreventivo = computed(() => {
  const tengono = tengonoIlLoro.value.map((g) => g.nome);
  const loro = tengono.length === 0 ? '' : `; ${elencoDeiNomi(tengono)} ${tengono.length === 1 ? 'tiene il suo' : 'tengono il loro'}`;
  if (senzaOrdinaria.value) return tengono.length === 0 ? null : `Il ${nuovo.value} si apre senza preventivo da cui partire${loro}`;
  const scelta = form.preventivo === 'vuoto'
    ? `Il preventivo del ${nuovo.value} parte vuoto: le voci delle ordinarie di tutto l'anno a € 0,00`
    : vociDellaScelta.value === 0
      ? `Il preventivo del ${nuovo.value} parte dagli importi del ${vecchio.value}: nessuna voce con un importo`
      : `Il preventivo del ${nuovo.value} parte dagli importi del ${vecchio.value}: ${euro(totaleDellaScelta.value)} per le ordinarie di tutto l'anno`;

  return scelta + loro;
});
/** I periodi delle gestioni portate nel nuovo, se ce n'è qualcuna oltre l'ordinaria (Coda 985, R4). */
const fraseDeiPeriodi = computed(() => {
  if (spuntate.value.length === 0) return null;
  const periodo = (g: GestioneProposta) => {
    const p = periodoNelNuovo(g);

    if (p === null) return g.tipo === 'ordinaria' ? 'senza un periodo, cioè tutto l\'anno' : 'senza un periodo';

    return `dal ${giornoItaliano(p.dal)} al ${giornoItaliano(p.al)}`;
  };
  const parti = [...ordinarie.value.map((g) => `l'ordinaria ${periodo(g)}`), ...spuntate.value.map((g) => `«${g.nome}» ${periodo(g)}`)];

  return `Le gestioni nel ${nuovo.value}: ${parti.slice(0, -1).join(', ')}${parti.length > 1 ? ' e ' : ''}${parti[parti.length - 1]}`;
});
/* Le registrazioni che passano nel nuovo (1126): la pagina conta quante passano con le gestioni spuntate al passo 3, e il clic rifà il conto sul server. */
const ETICHETTE_DEI_TIPI: Record<string, string> = {
  fattura: 'Fatture', fattura_pregressa: 'Fatture registrate come pregresse', nota_credito: 'Note di credito', emissione: 'Emissioni delle rate',
  regolazione: 'Regolazioni immediate', incasso_da_terzi: 'Incassi da terzi', incasso: 'Incassi delle rate', pagamento: 'Pagamenti ai fornitori',
  f24: 'Versamenti F24', giroconto: 'Giroconti e accantonamenti', rimborso: 'Rimborsi ai condòmini', storno: 'Storni', altro: 'Altre registrazioni',
};
const ORDINE_DEI_TIPI = Object.keys(ETICHETTE_DEI_TIPI);
/** Le gestioni che il nuovo avrà: l'ordinaria di sempre, le spuntate e quelle che un nuovo già creato ha già. */
const gestioniChePassano = computed(() => new Set<number>([...ordinarie.value.map((g) => g.id), ...form.gestioni, ...(props.spostamento?.agganciate ?? [])]));
const registrazioni = (n: number) => `${n} ${n === 1 ? 'registrazione' : 'registrazioni'}`;
const giornoValido = (g: string | null | undefined) => typeof g === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(g);
/** Il periodo che il clic scrive: quello del passo 2 (fermo se il nuovo esiste già). */
const periodoScritto = computed(() => ({
  dal: props.esistente ? props.esistente.data_inizio : (giornoValido(form.data_inizio) ? form.data_inizio : props.proposta.data_inizio),
  al: props.esistente ? props.esistente.data_fine : (giornoValido(form.data_fine) ? form.data_fine : props.proposta.data_fine),
}));
const giorno10 = (g: string) => g.slice(0, 10);
/** Le gestioni di un piano che il nuovo non avrà: la sua e quelle della sua catena. */
const gestioniMancanti = (p: PianoCandidato) => [...new Set([p.gestione_id, ...p.catena.gestioni])].filter((id) => !gestioniChePassano.value.has(id));
/** La frase del motivo di un piano di una gestione che il nuovo non ha: con il passo 3 solo se la gestione si può spuntare. */
function fraseDellaGestione(ids: number[], nomiDelle: Record<string, string>, spuntabili: Set<number>): string {
  const nomi = ids.map((id) => nomiDelle[String(id)] ?? String(id));
  const base = `è di una gestione che il ${nuovo.value} non ha`;

  return ids.every((id) => spuntabili.has(id)) ? `${base}: spunta ${elencoDeiNomi(nomi)} al passo 3 per portarlo` : base;
}
/**
 * Il motivo che tiene un piano nel vecchio con le date del passo 2 e le gestioni del passo 3 (le stesse regole di `PianiDelNuovoPeriodo::motivo`), nell'ordine:
 * il motivo fisso, le date miste, lo storno, il costo maturato, la gestione, «Parti vuoto», le quote. `null` se niente lo tiene; `fuori` se una sua rata non è nel periodo
 * scritto: allora il piano non si mostra. Le quote le giudica il server con le sue date: con date diverse il confronto lo rifà il clic.
 */
function motivoDelPiano(p: PianoCandidato, dal: string, al: string, nomiDelle: Record<string, string>, spuntabili: Set<number>, fisse: Record<string, string>, parteVuoto: boolean): { chiave: string; frase: string } | 'fuori' | null {
  if (giorno10(p.rate.dal) < dal || giorno10(p.rate.al) > al) return 'fuori';
  if (p.prima !== null) return { chiave: p.prima, frase: p.frase_prima || (fisse[p.prima] ?? '') };
  const c = p.catena;
  if ((c.dal !== null && giorno10(c.dal) < dal) || (c.al !== null && giorno10(c.al) > al)) {
    const quando = c.dal !== null && giorno10(c.dal) < dal ? `la prima il ${giornoItaliano(c.dal)}` : `l'ultima il ${giornoItaliano(c.al ?? al)}`;

    const annulla = p.annullabile === true
      ? `. Se le rate non sono incassate, annullane l'emissione prima di aprire: allora passa nel ${nuovo.value}, e le riemetti lì` : '';

    return { chiave: 'date_miste', frase: `ha registrazioni datate fuori dal periodo del ${nuovo.value}: ${quando}${annulla}` };
  }
  if (c.storno) return { chiave: 'storno_incasso', frase: 'uno storno ha scritto sulle sue rate: resta con lo storno' };
  if (c.maturato !== null && giorno10(c.maturato) < dal) return { chiave: 'costo_maturato', frase: `una sua fattura ha il costo maturato nel ${vecchio.value}` };
  const mancanti = gestioniMancanti(p);
  if (mancanti.length > 0) return { chiave: 'gestione', frase: fraseDellaGestione(mancanti, nomiDelle, spuntabili) };
  if (parteVuoto && p.vuoto_lo_azzera === true) {
    return { chiave: 'preventivo_vuoto', frase: fisse.preventivo_vuoto
      || 'con «Parti vuoto» le sue voci ripartirebbero da € 0,00: scegli «Parti dagli importi» al passo 4 per portarlo' };
  }
  if (!p.ricalcolo.uguali && p.ricalcolo.dal === dal && p.ricalcolo.al === al) {
    return { chiave: 'quote', frase: p.ricalcolo.frase ?? 'il ricalcolo in prova non riesce' };
  }

  return null;
}
interface RigaDelPiano {
  id: number; nome: string; href: string; stato: string; cifre: string; scelto: boolean; passa: boolean; motivo: string | null; frase: string | null; nota: boolean;
}
/**
 * I piani della conferma: chi si mostra (tutte le rate nel periodo scritto), chi passa (scelto, senza motivo, e con tutti i piani «insieme» che passano) e
 * perché resta chi resta. `siSpostano` è l'insieme di chi passa: lo usano il conto per tipo, le rate non pagate e la frase del piano del nuovo.
 */
/** Le caselle dei piani: l'intenzione dell'amministratore, che parte con tutti i candidati. Chi passa davvero lo decide il motivo. */
const pianiScelti = ref<number[]>((props.spostamento?.piani ?? []).map((p) => p.id));
const pianiDelNuovo = computed(() => {
  const sp = props.spostamento;
  const candidati = sp?.piani ?? [];
  if (!sp || candidati.length === 0) return { righe: [] as RigaDelPiano[], siSpostano: new Set<number>(), passano: [] as PianoCandidato[] };
  const { dal, al } = periodoScritto.value;
  const spuntabili = new Set(straordinarie.value.map((g) => g.id));
  const motivi = new Map(candidati.map((p) => [p.id, motivoDelPiano(p, dal, al, sp.gestioni, spuntabili, sp.motivi_dei_piani ?? {}, form.preventivo === 'vuoto')]));
  const scelti = new Set(pianiScelti.value);
  const passano = new Set(candidati.filter((p) => scelti.has(p.id) && motivi.get(p.id) === null).map((p) => p.id));
  // «Insieme»: se uno dei piani legati resta (o non c'è), resta anche questo; si ripete finché il conto non cambia.
  const restaPerChi = new Map<number, string>();
  for (let cambiato = true; cambiato;) {
    cambiato = false;
    for (const p of candidati) {
      if (!passano.has(p.id)) continue;
      const lui = p.insieme.find((id) => !passano.has(id));
      if (lui === undefined) continue;
      passano.delete(p.id);
      restaPerChi.set(p.id, candidati.find((q) => q.id === lui)?.nome ?? String(lui));
      cambiato = true;
    }
  }
  const righe: RigaDelPiano[] = [];
  for (const p of candidati) {
    const m = motivi.get(p.id);
    if (m === 'fuori') continue;
    const n = p.rate.numero;
    const emesse = p.rate.emesse;
    const frase = m ? m.frase
      : restaPerChi.has(p.id) ? `è legato al piano «${restaPerChi.get(p.id)}», che resta`
        : !scelti.has(p.id) ? `l'hai lasciato nel ${vecchio.value} al passo 5` : null;
    righe.push({
      id: p.id, nome: p.nome, href: p.href, stato: p.stato_etichetta ?? p.stato,
      cifre: `${n} ${n === 1 ? 'rata' : 'rate'} dal ${giornoItaliano(p.rate.dal)} al ${giornoItaliano(p.rate.al)}, ${euro(p.rate.totale_cents)}, ${emesse === 0 ? 'nessuna emessa' : `${emesse} ${emesse === 1 ? 'emessa' : 'emesse'}`}`,
      scelto: scelti.has(p.id), passa: passano.has(p.id), motivo: m ? m.chiave : (restaPerChi.has(p.id) ? 'insieme' : (scelti.has(p.id) ? null : 'non_scelto')), frase,
      // Con date diverse da quelle del ricalcolo il confronto delle quote lo rifà il clic.
      nota: passano.has(p.id) && (p.ricalcolo.dal !== dal || p.ricalcolo.al !== al),
    });
  }

  return { righe, siSpostano: passano, passano: candidati.filter((p) => passano.has(p.id)) };
});
function cambiaPiano(id: number, si: boolean) {
  pianiScelti.value = si ? [...new Set([...pianiScelti.value, id])] : pianiScelti.value.filter((p) => p !== id);
  form.clearErrors('piani');
}
// Il clic manda solo ciò che la pagina mostra come passante, con le date, le gestioni, il preventivo e le spunte di adesso.
watch(() => [...pianiDelNuovo.value.siSpostano].sort((a, b) => a - b), (ids) => { form.piani = ids; }, { immediate: true, flush: 'sync' });
/** Il motivo per cui una catena resta nel vecchio con il periodo scritto: le stesse regole del server (`RegistrazioniDelNuovoPeriodo::motivo`). */
function motivoDelGruppo(g: GruppoSpostato, dal: string, al: string, siSpostano: Set<number>): string | null {
  if (g.prima !== null) return g.prima;
  // Con `piani` (la risposta che porta i piani rate) conta chi non passa; senza, il vecchio `piano`.
  const restaUnPiano = g.piani !== undefined ? g.piani.some((id) => !siSpostano.has(id)) : g.piano === true;
  if (g.piani !== undefined && g.emissione && restaUnPiano) return 'emissione';
  if (g.dal < dal || g.al > al) return 'date_miste';
  if (g.storno) return 'storno_incasso';
  if (g.maturato !== null && g.maturato < dal) return 'costo_maturato';

  return restaUnPiano ? 'piano' : null;
}
const spostamento = computed(() => {
  const sp = props.spostamento;
  if (!sp) return null;
  const { dal, al } = periodoScritto.value;
  const siSpostano = pianiDelNuovo.value.siSpostano;
  const spuntabili = new Set(straordinarie.value.map((g) => g.id));
  const tipi: Record<string, TipoSpostato> = {};
  const restano: Record<string, { numero: number; importo: number; gestioni: Set<number> }> = {};
  let passano = 0;
  let importo = 0;
  const perCassa: Record<string, number> = {};
  for (const g of sp.gruppi) {
    const righe = g.righe.filter((r) => r.data >= dal && r.data <= al);
    if (righe.length === 0) continue;
    const mancanti = g.gestioni.filter((id) => !gestioniChePassano.value.has(id));
    const motivo = motivoDelGruppo(g, dal, al, siSpostano) ?? (mancanti.length > 0 ? 'gestione' : null);
    for (const t of righe) {
      if (motivo === null) {
        const dentro = (tipi[t.tipo] ??= { numero: 0, importo: 0, costi: 0, quote: 0, entrate: 0, cassa: 0 });
        for (const k of ['numero', 'importo', 'costi', 'quote', 'entrate', 'cassa'] as const) dentro[k] += t[k];
        for (const [cassa, netto] of Object.entries(t.casse ?? {})) perCassa[cassa] = (perCassa[cassa] ?? 0) + netto;
        passano += t.numero;
        importo += t.importo;
      } else {
        const fuori = (restano[motivo] ??= { numero: 0, importo: 0, gestioni: new Set<number>() });
        fuori.numero += t.numero;
        fuori.importo += t.importo;
        mancanti.forEach((id) => fuori.gestioni.add(id));
      }
    }
  }
  const frasiDeiRestano = Object.entries(restano).map(([motivo, r]) => {
    const nomi = [...r.gestioni].map((id) => sp.gestioni[String(id)] ?? String(id));
    const perche = motivo === 'gestione'
      ? (nomi.length > 0 && [...r.gestioni].every((id) => spuntabili.has(id))
        ? `sono di una gestione che il ${nuovo.value} non ha: spunta ${elencoDeiNomi(nomi)} al passo 3 per portarle`
        : `sono di una gestione che il ${nuovo.value} non ha`)
      : (sp.motivi[motivo] ?? '');

    return { motivo, frase: `${registrazioni(r.numero)} (${euro(r.importo)}): ${perche}` };
  });

  return {
    passano, importo, perCassa,
    tipi: ORDINE_DEI_TIPI.filter((t) => tipi[t]).map((t) => ({ tipo: t, etichetta: ETICHETTE_DEI_TIPI[t], ...tipi[t] })),
    restano: frasiDeiRestano,
  };
});
/** Che cosa cambia nel rendiconto del vecchio per un tipo: la voce che pesa di più, nell'ordine spese, entrate da terzi, quote, cassa. */
function effettoSulVecchio(t: TipoSpostato & { tipo?: string }): string {
  const anno = vecchio.value;
  const scende = (cents: number) => (cents > 0 ? 'scendono' : 'salgono');
  // La (q) della prova insieme della 1.13.0-beta.2: nell'emissione le righe in dare sono le rate intere, e quello che non va alla gestione delle rate torna
  // sui crediti dei condòmini, cioè è il loro credito che la rata usa (sul 259: € 6.600,00 di rate, € 3.600,00 di credito, quote giù di € 3.000,00).
  if (t.tipo === 'emissione' && t.costi === 0 && t.quote > 0 && t.importo > t.quote) {
    return `le quote del ${anno} scendono di ${euro(t.quote)}: le rate valgono ${euro(t.importo)}, e ${euro(t.importo - t.quote)} li copre il credito dei condòmini`;
  }
  if (t.costi !== 0) return `le spese del ${anno} ${scende(t.costi)} di ${euro(Math.abs(t.costi))}`;
  if (t.entrate !== 0) return `le entrate da terzi del ${anno} ${scende(t.entrate)} di ${euro(Math.abs(t.entrate))}`;
  if (t.quote !== 0) return `le quote del ${anno} ${scende(t.quote)} di ${euro(Math.abs(t.quote))}`;
  if (t.cassa > 0) return `gli incassi del ${anno} scendono di ${euro(t.cassa)}`;
  if (t.cassa < 0) return `le uscite del ${anno} scendono di ${euro(-t.cassa)}`;

  return `nessun effetto sulle cifre del ${anno}`;
}
/**
 * Le casse con il saldo da cui ripartono: il riporto di oggi meno ciò che al clic passa nel nuovo, cassa per cassa (con le date del passo 2 e le gestioni
 * del passo 3). Una cassa con l'apertura già scritta nel nuovo riparte da quella; una cassa a zero non si dice.
 */
const casseDaCuiRipartono = computed(() => props.conseguenze.casse
  .map((c) => ({ nome: c.nome, saldo: c.saldo_cents - (c.cassa_id === undefined || c.da_apertura ? 0 : (spostamento.value?.perCassa[String(c.cassa_id)] ?? 0)) }))
  .filter((c) => c.saldo !== 0));
const fraseDelleCasse = computed(() => casseDaCuiRipartono.value.map((c) => `${c.nome} ${euro(c.saldo)}`).join(', '));
const conLeGestioni = computed(() => {
  const nomi = elencoDeiNomi(spuntate.value.map((g) => g.nome));
  if (senzaOrdinaria.value) return spuntate.value.length ? `con ${nomi}` : 'senza gestioni';

  return spuntate.value.length ? `con l'ordinaria e ${nomi}` : 'con l\'ordinaria';
});

/* -------------------------------------------------
 * La barra in fondo
 * ------------------------------------------------- */
const fraseDelPasso = computed(() => {
  switch (strada.value.passo) {
    case 0:
      return daGuardare.value === 0 ? 'Niente da guardare: nessun controllo ferma l\'apertura' : `${daGuardare.value} da guardare, nessuno ferma l'apertura`;
    case 1:
      if (date.value.ferma) return date.value.ferma;
      if (form.nome.trim() === '') return 'Scrivi il nome del nuovo esercizio.';

      return `${form.nome}, dal ${giornoItaliano(form.data_inizio)} al ${giornoItaliano(form.data_fine)}`;
    case 2: {
      const n = spuntate.value.length;
      if (senzaOrdinaria.value) {
        if (n === 0) return 'Nessuna gestione';

        return n <= 2 ? `Solo ${elencoDeiNomi(spuntate.value.map((g) => g.nome))}` : `Solo ${n} straordinarie`;
      }
      if (n === 0) return 'Solo l\'ordinaria';

      // Un'altra ordinaria spuntata (1180) non è una «straordinaria»: la frase dice «altra gestione» se ce n'è almeno una.
      if (spuntate.value.some((g) => g.tipo === 'ordinaria')) return `L'ordinaria e ${n} ${n === 1 ? 'altra gestione' : 'altre gestioni'}`;

      return `L'ordinaria e ${n} ${n === 1 ? 'straordinaria' : 'straordinarie'}`;
    }
    case 3:
      if (senzaOrdinaria.value) return 'Nessun preventivo da cui partire';
      if (form.preventivo === 'vuoto') return 'Le voci delle ordinarie di tutto l\'anno a € 0,00';

      return vociDellaScelta.value === 0
        ? `Dagli importi del ${vecchio.value}: nessuna voce con un importo`
        : `Dagli importi del ${vecchio.value}, ${euro(totaleDellaScelta.value)}`;
    default:
      return `Pronto per aprire il ${nuovo.value}`;
  }
});

/** «Avanti» è spento solo quando le date non si possono mandare: il perché è la frase della barra. */
const avantiSpento = computed(() => strada.value.passo === 1 && (date.value.ferma !== null || form.nome.trim() === ''));

function avanti() {
  if (avantiSpento.value) return;
  if (strada.value.passo < ULTIMO) {
    strada.value.passo++;
    strada.value.raggiunto = Math.max(strada.value.raggiunto, strada.value.passo);

    return;
  }
  conferma();
}

function indietro() {
  if (strada.value.passo > 0) strada.value.passo--;
}

/** Il passo di ogni campo: un errore del server riapre il passo dove si corregge. */
const PASSO_DEL_CAMPO: Record<string, number> = { nome: 1, data_inizio: 1, data_fine: 1, gestioni: 2, preventivo: 3, piani: ULTIMO, apertura: ULTIMO };

function conferma() {
  form.post(generatePath('gestionale/:condominio/esercizi/apertura', { condominio: props.condominio.id }), {
    preserveScroll: true,
    onError: (errori) => {
      const passi = Object.keys(errori).map((k) => PASSO_DEL_CAMPO[k.split('.')[0]] ?? ULTIMO);
      strada.value.passo = Math.min(...passi, ULTIMO);
    },
  });
}

/** Gli errori che non hanno un campo sotto cui stare: nell'ultimo passo. */
const erroriSenzaCampo = computed(() => Object.entries(form.errors as Record<string, string | undefined>)
  .filter(([k, m]) => m && !['nome', 'data_inizio', 'data_fine', 'gestioni', 'preventivo'].includes(k.split('.')[0]))
  .map(([, m]) => m as string));

watch(() => [form.data_inizio, form.data_fine], () => form.clearErrors('data_inizio', 'data_fine'));

/* -------------------------------------------------
 * In alto
 * ------------------------------------------------- */
const elencoEsercizi = computed(() => generatePath('gestionale/:condominio/esercizi', { condominio: props.condominio.id }));
const tornaA = computed(() => props.ritorno || elencoEsercizi.value);
const tornaTesto = computed(() => (props.fila ? 'Torna alla fila' : props.ritorno ? 'Torna' : 'Torna agli esercizi'));
/** Dalla fila, nella conferma: dove si torna dopo il clic. Un anno di prima aperto in ritardo, già finito, lascia il condominio da aprire. */
const dopoNellaFila = computed(() => {
  if (!props.fila) return null;
  if (props.fila.oggi && form.data_fine && form.data_fine < props.fila.oggi) {
    return `Dopo il clic torni alla fila: il ${nuovo.value} è già finito, e ${props.condominio.nome} resta da aprire.`;
  }

  return `Dopo il clic torni alla fila${props.fila.prossimo ? `: il prossimo è ${props.fila.prossimo}` : ', dove non resta nessuno da aprire'}.`;
});

/** La strada: cerchi e linee come la bozza. */
const classiDelCerchio = (i: number) => {
  if (i === strada.value.passo) return 'border-neutral-950 bg-neutral-950 text-white dark:border-white dark:bg-white dark:text-neutral-950';
  if (i < strada.value.raggiunto) return 'border-emerald-600 bg-card text-emerald-700 dark:border-emerald-400 dark:text-emerald-300';

  return 'border-neutral-300 bg-card text-foreground dark:border-neutral-600';
};
const fatto = (i: number) => i < strada.value.raggiunto && i !== strada.value.passo;
const lineaVerde = (i: number) => i <= strada.value.raggiunto;
/** La barra sotto «Passo N di 5», al telefono: piena fino al passo in cui sei, un quinto al primo, tutta al quinto. */
const avanzamento = computed(() => `${Math.round(((strada.value.passo + 1) / PASSI.value.length) * 100)}%`);
</script>

<template>
  <Head :title="`Apri il ${nuovo}`" />

  <GestionaleLayout>
    <!-- La larghezza delle altre pagine (come «Prepara l'assemblea»): i campi e le note dentro la scheda restano a una misura leggibile, a sinistra. -->
    <div class="space-y-3 px-4 pt-4 pb-32 sm:space-y-4 sm:px-6 sm:pt-8 sm:pb-8" data-testid="pagina-apertura">
      <h1 class="sr-only">Apri il {{ nuovo }}</h1>

      <!-- In alto: «‹ Torna agli esercizi» a sinistra; il condominio e «Guida» nera, per ultima, a destra. -->
      <div class="flex flex-wrap items-center justify-between gap-2" data-testid="riga-in-alto">
        <!-- Verso la fila niente precaricamento: la fila rilegge i controlli di ogni condominio da aprire, e al passaggio del mouse costerebbe. -->
        <Link :href="tornaA" :prefetch="!fila" data-azione="torna" :class="PULSANTE_CHIARO">
          <ChevronLeft class="size-3.5 shrink-0" aria-hidden="true" />
          <span>{{ tornaTesto }}</span>
        </Link>
        <div class="flex min-w-0 items-center gap-2">
          <span class="truncate text-xs text-muted-foreground" data-testid="nome-condominio">{{ condominio.nome }}<template v-if="fila"> · <span data-testid="posto-nella-fila">aperti oggi: {{ fila.aperti }} di {{ fila.totale }}</span></template></span>
          <button type="button" data-azione="guida" :class="PULSANTE_NERO" @click="mostraGuida = true">
            <BookOpen class="size-3.5 shrink-0" aria-hidden="true" />
            <span>Guida</span>
          </button>
        </div>
      </div>

      <div v-if="flashMessage">
        <Alert :message="flashMessage.message" :type="flashMessage.type" />
      </div>

      <section :class="RIQUADRO" data-testid="apertura">
        <!-- La strada, dal tablet in su -->
        <ol class="relative hidden grid-cols-5 px-1.5 pt-3.5 pb-2.5 sm:grid" aria-label="I passi dell'apertura" data-testid="strada">
          <li v-for="(p, i) in PASSI" :key="p.nome" class="relative min-w-0" :data-passo="i" :data-stato="i === strada.passo ? 'adesso' : fatto(i) ? 'fatto' : i <= strada.raggiunto ? 'raggiunto' : 'dopo'">
            <span v-if="i > 0" class="absolute top-[15px] -left-1/2 right-1/2 h-0.5" :class="lineaVerde(i) ? 'bg-emerald-600 dark:bg-emerald-400' : 'bg-neutral-300 dark:bg-neutral-700'"
              data-testid="linea" :data-verde="lineaVerde(i) ? 'si' : 'no'" aria-hidden="true" />
            <component :is="i <= strada.raggiunto ? 'button' : 'div'" :type="i <= strada.raggiunto ? 'button' : undefined"
              class="relative flex w-full flex-col items-center rounded-lg px-1 text-center focus-visible:outline-2 focus-visible:outline-neutral-400"
              :class="i <= strada.raggiunto ? 'cursor-pointer' : 'cursor-default'" :aria-current="i === strada.passo ? 'step' : undefined" @click="apri(i)">
              <span class="relative z-10 flex size-[30px] items-center justify-center rounded-full border-2 text-xs font-medium" :class="classiDelCerchio(i)" data-testid="cerchio">
                <Check v-if="fatto(i)" class="size-3.5" data-testid="spunta" aria-hidden="true" />
                <template v-else>{{ i + 1 }}</template>
              </span>
              <span class="mt-1.5 block max-w-full text-xs break-words" :class="i === strada.passo ? 'font-semibold text-foreground' : 'text-muted-foreground'">{{ p.nome }}</span>
              <span v-if="i === strada.passo" class="sr-only"> (il passo di adesso)</span>
              <span v-else-if="i > strada.raggiunto" class="sr-only"> (si apre dopo i passi prima)</span>
            </component>
          </li>
        </ol>

        <!-- La strada, al telefono: «Passo 1 di 5», la barra, l'elenco con un tocco -->
        <div class="px-4 pt-3.5 sm:hidden" data-testid="strada-telefono">
          <button type="button" class="flex w-full items-center justify-between gap-3 text-left" :aria-expanded="elencoAperto ? 'true' : 'false'"
            data-testid="apri-elenco" @click="elencoAperto = !elencoAperto">
            <span class="min-w-0">
              <span class="block text-xs text-muted-foreground">Passo {{ strada.passo + 1 }} di {{ PASSI.length }}</span>
              <span class="block text-[15px] font-semibold break-words text-foreground">{{ passo.nome }}</span>
            </span>
            <ChevronDown class="size-4 shrink-0 text-muted-foreground transition-transform" :class="{ 'rotate-180': elencoAperto }" aria-hidden="true" />
          </button>
          <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-muted" role="progressbar" :aria-valuenow="strada.passo + 1" aria-valuemin="1" :aria-valuemax="PASSI.length"
            :aria-label="`Passo ${strada.passo + 1} di ${PASSI.length}`">
            <span class="block h-full bg-emerald-600 transition-[width] dark:bg-emerald-400" :style="{ width: avanzamento }" data-testid="riempimento" />
          </div>
          <ol v-if="elencoAperto" class="mt-3 divide-y divide-border overflow-hidden rounded-lg border border-border" data-testid="elenco-dei-passi">
            <li v-for="(p, i) in PASSI" :key="p.nome">
              <component :is="i <= strada.raggiunto ? 'button' : 'div'" :type="i <= strada.raggiunto ? 'button' : undefined"
                class="flex w-full items-center gap-2.5 px-3 py-2 text-left" @click="apri(i)">
                <span class="flex size-6 shrink-0 items-center justify-center rounded-full border-2 text-xs font-medium" :class="classiDelCerchio(i)">
                  <Check v-if="fatto(i)" class="size-3" aria-hidden="true" />
                  <template v-else>{{ i + 1 }}</template>
                </span>
                <span class="text-[13px]" :class="i === strada.passo ? 'font-semibold text-foreground' : i <= strada.raggiunto ? 'text-foreground' : 'text-muted-foreground'">{{ p.nome }}</span>
              </component>
            </li>
          </ol>
        </div>

        <!-- Il titolo del passo -->
        <div class="mt-2.5 border-t border-border px-4 pt-3 pb-1 sm:mt-0">
          <h2 class="hidden text-[15px] font-semibold text-foreground sm:block" data-testid="titolo-del-passo">{{ passo.nome }}</h2>
          <p class="mt-0.5 max-w-3xl text-xs text-muted-foreground" data-testid="sotto-del-passo">{{ passo.sotto }}</p>
        </div>

        <!-- ── 1 · Controlli ───────────────────────────────────────────── -->
        <div v-if="strada.passo === 0" class="py-2" data-testid="passo-controlli">
          <p v-if="controlli.length === 0" class="px-4 py-2 text-[13px] text-muted-foreground">Nessun controllo da mostrare.</p>
          <div v-for="(c, i) in controlli" :key="c.chiave" :data-controllo="c.chiave"
            class="grid grid-cols-[92px_minmax(0,1fr)] items-start gap-x-2.5 gap-y-1 px-4 py-2.5 sm:grid-cols-[92px_minmax(0,1fr)_auto]" :class="i > 0 ? 'border-t border-border' : ''">
            <span><span :class="[BADGE, LIVELLI[c.livello].classi]" data-testid="badge-del-controllo">{{ LIVELLI[c.livello].testo }}</span></span>
            <div class="min-w-0 text-[13px] leading-snug text-foreground">
              <p class="break-words" data-testid="frase-del-controllo">{{ c.frase }}</p>
              <p v-if="c.dettaglio" class="mt-0.5 text-xs break-words text-muted-foreground">{{ c.dettaglio }}</p>
              <!-- Il perché, detto una volta (1228). -->
              <p v-if="c.motivo" class="mt-0.5 text-xs break-words text-muted-foreground" data-testid="motivo-del-controllo">{{ c.motivo.charAt(0).toUpperCase() + c.motivo.slice(1) }}</p>
              <RigheDelControllo :chiave="c.chiave" :righe="c.righe" :altre="c.altre ?? 0" :gruppi="c.gruppi ?? null" :elenco="c.collegamento" />
            </div>
            <div class="col-start-2 sm:col-start-3 sm:text-right">
              <!-- Un collegamento solo, a destra; dalla pagina dove porta si torna qui (1229 (1)). -->
              <Link v-if="c.collegamento" :href="conIlRitorno(c.collegamento.href)" prefetch :class="COLLEGAMENTO" data-testid="collegamento-del-controllo">{{ c.collegamento.etichetta }}</Link>
            </div>
          </div>
        </div>

        <!-- ── 2 · Le date ─────────────────────────────────────────────── -->
        <div v-else-if="strada.passo === 1" class="max-w-3xl space-y-2.5 px-4 py-3" data-testid="passo-date">
          <div class="grid gap-2.5 sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)]">
            <div>
              <label for="apertura-nome" :class="ETICHETTA">Nome</label>
              <input id="apertura-nome" v-model="form.nome" type="text" :class="CAMPO" data-testid="campo-nome" @input="form.clearErrors('nome')" />
              <InputError :message="form.errors.nome" />
            </div>
            <div>
              <label for="apertura-dal" :class="ETICHETTA">Dal</label>
              <CampoGiorno id="apertura-dal" v-model="form.data_inizio" class="h-9 text-sm" :disabled="!!esistente" data-testid="campo-dal" aria-label="Dal" />
              <InputError :message="form.errors.data_inizio" />
            </div>
            <div>
              <span :class="ETICHETTA"><label for="apertura-al">Al</label><SuggerimentoDellaI v-if="!esistente && esempioDelleDate" :testo="esempioDelleDate" testid="i-delle-date" /></span>
              <CampoGiorno id="apertura-al" v-model="form.data_fine" class="h-9 text-sm" :disabled="!!esistente" data-testid="campo-al" aria-label="Al" />
              <InputError :message="form.errors.data_fine" />
            </div>
          </div>
          <p v-if="esistente" :class="AVVISO" data-testid="date-ferme">
            L'«{{ esistente.nome }}» c'è già, dal {{ giornoItaliano(esistente.data_inizio) }} al {{ giornoItaliano(esistente.data_fine) }}: si apre quello, con le
            sue date. Dopo l'apertura, se serve, le date si correggono dalla modifica dell'esercizio.
          </p>
          <p v-else class="text-xs text-muted-foreground">Proposte dal giorno dopo la fine del {{ vecchio }}, per dodici mesi. Le puoi cambiare.</p>
          <p v-if="date.ferma" :class="AVVISO_CHE_FERMA" data-testid="date-che-fermano">{{ date.ferma }}</p>
          <p v-if="buco" :class="AVVISO_DA_FARE" data-testid="avviso-del-buco">{{ buco }}</p>
          <p v-for="a in date.avvisi" :key="a" :class="AVVISO_DA_FARE" data-testid="avviso-delle-date">{{ a }}</p>
        </div>

        <!-- ── 3 · Le gestioni ─────────────────────────────────────────── -->
        <div v-else-if="strada.passo === 2" class="py-1.5" data-testid="passo-gestioni">
          <label v-for="(g, i) in [...ordinarie, ...straordinarie]" :key="g.id" :data-gestione="g.id"
            class="grid grid-cols-[24px_minmax(0,1fr)_auto] items-start gap-2.5 px-4 py-2.5" :class="[i > 0 ? 'border-t border-border' : '', g.sempre ? '' : 'cursor-pointer']">
            <input type="checkbox" class="mt-0.5 size-4 accent-neutral-900 dark:accent-white" :checked="g.sempre || form.gestioni.includes(g.id)" :disabled="g.sempre"
              data-testid="casella-della-gestione" @change="cambia(g.id, ($event.target as HTMLInputElement).checked)" />
            <span class="min-w-0 text-[13px] leading-snug">
              <span class="block font-medium break-words text-foreground">{{ g.nome }}</span>
              <span class="block text-xs break-words text-muted-foreground" data-testid="motivo-della-gestione">{{ motivo(g) }}</span>
              <!-- Coda 985 (R1): il periodo nel nuovo di una gestione spuntata, con le date del passo «Le date». -->
              <span v-if="!g.sempre && form.gestioni.includes(g.id)" class="block text-xs break-words text-foreground" data-testid="periodo-nel-nuovo">{{ fraseDelPeriodo(g) }}</span>
            </span>
            <span :class="[BADGE, BADGE_DELLA_GESTIONE[g.badge]]" data-testid="badge-della-gestione">{{ g.badge }}</span>
          </label>
          <!-- Dove si aggancia dopo (decisione 1161): la frase non promette una strada che non c'è. -->
          <p class="max-w-3xl px-4 pt-1.5 text-xs text-muted-foreground" data-testid="nota-delle-gestioni">Le gestioni non spuntate restano nel {{ vecchio }} e restano
            attive. Per portarne una nel {{ nuovo }} dopo il clic: «Gestioni» del {{ vecchio }}, e nel menu della sua riga «Aggancia al {{ nuovo }}».</p>
          <div v-if="form.errors.gestioni" class="px-4 pt-1.5"><InputError :message="form.errors.gestioni" /></div>
        </div>

        <!-- ── 4 · Il preventivo ───────────────────────────────────────── -->
        <div v-else-if="strada.passo === 3" class="max-w-3xl space-y-2.5 px-4 py-3" data-testid="passo-preventivo">
          <!-- Senza ordinaria non c'è un preventivo da cui partire (1149): una riga sola, come il controllo del passo 1. -->
          <p v-if="senzaOrdinaria" :class="AVVISO" data-testid="senza-preventivo">
            Il condominio non ha una gestione ordinaria: il {{ nuovo }} si apre senza preventivo. Le straordinarie tengono il loro.
          </p>
          <template v-else>
          <!-- In cima, le voci che nessun piano del vecchio chiede (1159 (b), 1160): il totale, la strada del conguaglio al futuro (1157), una riga per voce. -->
          <!-- Da un esercizio bloccato o approvato non si mette più niente a rate e il suo conguaglio non si fa più: il riquadro non c'è (la (v) della prova insieme). -->
          <div v-if="nonARate.voci.length && !vecchioChiuso" class="space-y-1.5" data-testid="non-a-rate">
            <p :class="RIQUADRO_DA_FARE" data-testid="frase-non-a-rate">
              {{ euro(nonARate.non_a_rate_cents) }} del preventivo del {{ vecchio }} non sono a rate: nessun piano del {{ vecchio }} li chiede.
              Dopo l'apertura non si mettono più a rate: li recupererà il conguaglio, quando si approverà il rendiconto del {{ vecchio }}.
              Per chiederli subito a chi è condòmino nel {{ vecchio }}, mettili a rate prima di aprire.
              <Link v-if="nonARate.piani" :href="conIlRitorno(nonARate.piani.href)" prefetch class="font-medium whitespace-nowrap underline underline-offset-2"
                data-testid="collegamento-non-a-rate">{{ nonARate.piani.etichetta }}</Link>
            </p>
            <ul class="space-y-1.5">
              <li v-for="v in nonARate.voci" :key="v.id" :class="v.da_recuperare_cents > 0 ? RIQUADRO_DA_FARE : RIQUADRO_GRIGIO"
                data-testid="voce-non-a-rate" :data-colore="v.da_recuperare_cents > 0 ? 'ambra' : 'grigia'">
                <span class="block font-medium break-words">{{ v.nome }}: {{ euro(v.non_a_rate_cents) }} non a rate</span>
                <span class="block break-words tabular-nums">Preventivo {{ euro(v.preventivo_cents) }} · chiesti dai piani {{ euro(v.chiesto_cents) }} · speso {{ euro(v.speso_cents) }}</span>
                <span v-for="c in v.ceduti" :key="c.a" class="block break-words">{{ euro(c.importo_cents) }} ceduti a «{{ c.a }}» con «Sposta spesa»</span>
                <span v-if="v.da_recuperare_cents > 0" class="block break-words">{{ euro(v.da_recuperare_cents) }} da recuperare: lo chiederà il conguaglio a chi era condòmino nel {{ vecchio }}</span>
                <span v-else class="block break-words">Per ora niente da recuperare: una fattura del {{ vecchio }} che arriva dopo la conterà il conguaglio.</span>
              </li>
            </ul>
            <!-- Decisione 1200 (4): la frase di prima si leggeva contro la riga della stessa voce nella tabella sotto, che riparte dall'importo del vecchio. -->
            <p class="text-xs text-muted-foreground" data-testid="non-si-aggiungono">I {{ euro(nonARate.non_a_rate_cents) }} del {{ vecchio }} non si aggiungono al {{ nuovo }}: li recupera il conguaglio del {{ vecchio }}.</p>
          </div>
          <div class="flex items-center gap-1.5 text-xs text-muted-foreground">
            <span>Da dove parte</span>
            <SuggerimentoDellaI testid="i-del-preventivo"
              :testo="`Per esempio, «Pulizie scale» dell'ordinaria costa € 1.230,00 nel ${vecchio}. Con «Parti dagli importi del ${vecchio}» nel ${nuovo} parte da € 1.230,00; con «Parti vuoto» da € 0,00, e l'importo lo scrivi tu. Una straordinaria che continua tiene il suo preventivo.`" />
          </div>
          <div class="grid gap-2.5 sm:grid-cols-2" role="radiogroup" aria-label="Da dove parte il preventivo">
            <label class="flex cursor-pointer items-start gap-2.5 rounded-lg border px-3 py-2.5" :class="form.preventivo === 'importi' ? 'border-foreground' : 'border-border'" data-scelta="importi">
              <input v-model="form.preventivo" type="radio" name="preventivo" value="importi" class="mt-0.5 size-4 accent-neutral-900 dark:accent-white" @change="form.clearErrors('preventivo')" />
              <span class="text-[13px] leading-snug">
                <span class="block font-medium text-foreground">Parti dagli importi del {{ vecchio }}</span>
                <span class="block text-xs text-muted-foreground tabular-nums" data-testid="importi-del-preventivo">{{ importiDelPreventivo }}</span>
              </span>
            </label>
            <label class="flex cursor-pointer items-start gap-2.5 rounded-lg border px-3 py-2.5" :class="form.preventivo === 'vuoto' ? 'border-foreground' : 'border-border'" data-scelta="vuoto">
              <input v-model="form.preventivo" type="radio" name="preventivo" value="vuoto" class="mt-0.5 size-4 accent-neutral-900 dark:accent-white" @change="form.clearErrors('preventivo')" />
              <span class="text-[13px] leading-snug">
                <span class="block font-medium text-foreground">Parti vuoto</span>
                <span class="block text-xs text-muted-foreground">Le voci delle ordinarie di tutto l'anno a € 0,00</span>
              </span>
            </label>
          </div>
          <!-- Il preventivo della pagina è quello della sola ordinaria (1147); la nota vale per l'una e per l'altra scelta (decisione 1148). -->
          <p class="text-xs text-muted-foreground" data-testid="nota-del-preventivo">
            Le ordinarie di tutto l'anno ripartono da € 0,00; un riscaldamento che continua e le straordinarie tengono il loro preventivo. Le voci tecniche (sopravvenienze, ripianamento del deficit) ripartono da € 0,00.
          </p>
          <InputError :message="form.errors.preventivo" />
          <!-- Coda 985 (R3): una tabella per ogni gestione portata, con l'una e con l'altra scelta. Le ordinarie di tutto l'anno seguono la scelta; le
               altre tengono il loro preventivo. -->
          <div v-if="nellaTabella.some((g) => preventivoDi(g).voci > 0)" class="grid grid-cols-[minmax(0,1fr)_110px] gap-y-1 text-xs" data-testid="preventivo-per-gestione">
            <span class="text-muted-foreground">Voce</span><span class="text-right text-muted-foreground">Preventivo</span>
            <template v-for="g in nellaTabella" :key="g.id">
              <span class="mt-1.5 min-w-0 border-t border-border pt-1.5" :data-gestione-preventivo="g.id">
                <span class="block font-medium break-words text-foreground">{{ g.nome }}</span>
                <span class="block break-words text-muted-foreground" data-testid="sotto-della-gestione">{{ sottoDellaGestione(g) }}</span>
              </span>
              <span class="mt-1.5 border-t border-border pt-1.5 text-right font-medium text-foreground tabular-nums" data-testid="totale-della-gestione">{{ euro(partenza(g, preventivoDi(g).totale_cents)) }}</span>
              <template v-for="v in preventivoDi(g).prime" :key="`${g.id}-${v.nome}`">
                <span class="break-words pl-3 text-foreground">{{ v.nome }}</span>
                <span class="text-right text-foreground tabular-nums">{{ euro(partenza(g, v.importo_cents)) }}</span>
              </template>
              <template v-if="altreVoci(g) > 0">
                <span class="pl-3 text-muted-foreground">e {{ altreVoci(g) === 1 ? 'un\'altra voce' : `altre ${altreVoci(g)} voci` }}</span><span />
              </template>
            </template>
          </div>
          <p :class="AVVISO">
            Il preventivo del {{ vecchio }} resta com'è: lo conservo prima di scrivere quello del {{ nuovo }}. Gli importi del {{ nuovo }} li cambi poi dal piano dei
            conti del {{ nuovo }}.
          </p>
          </template>
        </div>

        <!-- ── 5 · Conferma ────────────────────────────────────────────── -->
        <div v-else class="max-w-3xl space-y-2.5 px-4 py-3" data-testid="passo-conferma">
          <p v-for="e in erroriSenzaCampo" :key="e" :class="AVVISO_CHE_FERMA" role="alert" data-testid="errore-apertura">{{ e }}</p>
          <p class="text-[13px] font-medium text-foreground">Che cosa succede</p>
          <ul class="grid list-disc gap-1.5 pl-[18px] text-[13px] leading-snug text-foreground" data-testid="che-cosa-succede">
            <li v-if="statoCheResta" data-testid="vecchio-resta">Il {{ vecchio }} resta <span :class="[BADGE, GRIGIO]">{{ statoCheResta }}</span>: l'apertura non lo cambia, e ciò che c'è scritto resta lì</li>
            <li v-else>Il {{ vecchio }} diventa <span :class="[BADGE, GRIGIO]">Terminato</span>: riceve ancora ciò che è datato fino al {{ fineUscente }}, fino alla chiusura dell'esercizio</li>
            <li>Il {{ nuovo }} è <span :class="[BADGE, VERDE]">In corso</span> dal {{ giornoItaliano(form.data_inizio) }} al {{ giornoItaliano(form.data_fine) }}, {{ conLeGestioni }}</li>
            <li v-if="fraseDeiPeriodi" data-testid="periodi-della-conferma">{{ fraseDeiPeriodi }}</li>
            <li v-if="fraseDelPreventivo" class="tabular-nums" data-testid="preventivo-della-conferma">{{ fraseDelPreventivo }}</li>
            <li :class="rate.numero === 0 ? 'text-muted-foreground' : ''" data-testid="rate-non-pagate">{{ fraseDelleRate }}</li>
            <li v-for="r in ratePrima" :key="r" class="tabular-nums" data-testid="rate-prima">{{ r }}</li>
            <li v-if="casseDaCuiRipartono.length" class="tabular-nums" data-testid="casse">Le casse ripartono dal saldo al {{ fineUscente }}: {{ fraseDelleCasse }}</li>
            <!-- Ciò che farà l'approvazione si dice al futuro (decisione 1157). -->
            <li v-if="vecchioChiuso">Nessuna scrittura nel giornale</li>
            <li v-else>Nessuna scrittura nel giornale: quelle di chiusura arriveranno con l'approvazione del {{ vecchio }}</li>
            <li data-testid="piano-del-nuovo">{{ fraseDelPianoDelNuovo }}</li>
          </ul>
          <!-- Le registrazioni datate nel periodo del nuovo che al clic passano (1126), per tipo; con le gestioni del passo 3 il conto cambia. -->
          <section v-if="spostamento && (spostamento.passano > 0 || spostamento.restano.length > 0)" class="space-y-1.5 pt-1" data-testid="spostamento">
            <p v-if="spostamento.passano > 0" class="text-[13px] font-medium text-foreground tabular-nums" data-testid="spostamento-titolo">
              Al clic {{ spostamento.passano === 1 ? 'passa' : 'passano' }} nel {{ nuovo }}: {{ registrazioni(spostamento.passano) }} ({{ euro(spostamento.importo) }})
            </p>
            <ul v-if="spostamento.passano > 0" class="grid gap-1.5" data-testid="spostamento-per-tipo">
              <li v-for="t in spostamento.tipi" :key="t.tipo" :data-tipo="t.tipo"
                class="grid grid-cols-[minmax(0,1fr)_auto] gap-x-3 gap-y-0.5 rounded-md border border-border bg-muted/30 px-3 py-1.5 text-xs leading-snug sm:grid-cols-[11rem_9.5rem_minmax(0,1fr)]">
                <span class="font-medium text-foreground">{{ t.etichetta }}</span>
                <span class="text-right text-foreground tabular-nums sm:text-left" data-campo="numero-e-importo">{{ t.numero }}, {{ euro(t.importo) }}</span>
                <span class="col-span-2 text-muted-foreground sm:col-span-1" data-campo="effetto">{{ effettoSulVecchio(t) }}</span>
              </li>
            </ul>
            <div v-if="spostamento.restano.length > 0" :class="AVVISO" data-testid="restano-nel-vecchio">
              <span>
                Restano nel {{ vecchio }}:
                <span v-for="r in spostamento.restano" :key="r.motivo" class="block tabular-nums" :data-motivo="r.motivo">{{ r.frase }}</span>
              </span>
            </div>
          </section>
          <!-- I piani rate con tutte le rate nel nuovo (1126): la casella di ognuno, e perché resta chi resta. -->
          <section v-if="pianiDelNuovo.righe.length > 0" class="space-y-1.5 pt-1" data-testid="piani-del-nuovo">
            <h3 class="text-[13px] font-medium text-foreground">I piani rate con tutte le rate nel {{ nuovo }}</h3>
            <ul class="grid gap-1.5">
              <li v-for="r in pianiDelNuovo.righe" :key="r.id" :data-piano="r.id" :data-passa="r.passa ? 'si' : 'no'"
                class="grid grid-cols-[24px_minmax(0,1fr)] items-start gap-x-2.5 gap-y-0.5 rounded-md border border-border bg-muted/30 px-3 py-2 text-xs leading-snug">
                <input :id="`piano-${r.id}`" type="checkbox" class="mt-0.5 size-4 accent-neutral-900 dark:accent-white" :checked="r.passa"
                  :disabled="r.motivo !== null && r.motivo !== 'non_scelto'" data-testid="casella-del-piano" @change="cambiaPiano(r.id, ($event.target as HTMLInputElement).checked)" />
                <div class="min-w-0 space-y-0.5">
                  <p class="flex flex-wrap items-center gap-1.5">
                    <label :for="`piano-${r.id}`" class="cursor-pointer text-[13px] font-medium break-words text-foreground">{{ r.nome }}</label>
                    <span :class="[BADGE, GRIGIO]" data-testid="stato-del-piano">{{ r.stato }}</span>
                    <Link :href="r.href" prefetch :class="COLLEGAMENTO">Apri il piano</Link>
                  </p>
                  <p class="break-words text-muted-foreground tabular-nums" data-testid="cifre-del-piano">{{ r.cifre }}</p>
                  <p v-if="r.frase" class="break-words text-foreground" data-testid="resta-del-piano">Resta nel {{ vecchio }}: {{ r.frase }}</p>
                  <p v-if="r.nota" class="break-words text-muted-foreground" data-testid="nota-del-piano">Con le date del passo 2 il confronto delle quote lo rifà il clic</p>
                </div>
              </li>
            </ul>
          </section>
          <p v-if="dopoNellaFila" :class="AVVISO" data-testid="dopo-nella-fila">{{ dopoNellaFila }}</p>
        </div>

        <!-- In fondo, dal tablet in su: la barra che resta visibile -->
        <div :class="BARRA" data-testid="barra">
          <button type="button" :class="PULSANTE_CHIARO" :style="{ visibility: strada.passo === 0 ? 'hidden' : 'visible' }" data-azione="passo-prima" @click="indietro">
            <ChevronLeft class="size-3.5 shrink-0" aria-hidden="true" />Il passo prima
          </button>
          <p class="min-w-0 flex-1 text-center text-xs" :class="avantiSpento ? 'text-rose-700 dark:text-rose-300' : 'text-muted-foreground'" data-testid="frase-del-passo">{{ fraseDelPasso }}</p>
          <button type="button" :class="PULSANTE_NERO" :disabled="avantiSpento || form.processing" data-azione="avanti" @click="avanti">
            <template v-if="strada.passo < ULTIMO">Avanti<ChevronRight class="size-3.5 shrink-0" aria-hidden="true" /></template>
            <template v-else>
              <LoaderCircle v-if="form.processing" class="size-3.5 shrink-0 animate-spin" aria-hidden="true" />
              <Check v-else class="size-3.5 shrink-0" aria-hidden="true" />Apri il {{ nuovo }}
            </template>
          </button>
        </div>
      </section>

      <!-- Al telefono: la barra fissa in basso, con i pulsanti di 34 px -->
      <div class="fixed inset-x-0 bottom-0 z-40 flex flex-wrap items-center gap-2 border-t border-border bg-card/95 px-4 pt-2 pb-[max(0.625rem,env(safe-area-inset-bottom))] backdrop-blur sm:hidden" data-testid="barra-telefono">
        <p class="w-full text-center text-xs" :class="avantiSpento ? 'text-rose-700 dark:text-rose-300' : 'text-muted-foreground'">{{ fraseDelPasso }}</p>
        <button v-if="strada.passo > 0" type="button" data-azione="passo-prima-telefono" @click="indietro"
          class="inline-flex h-[34px] flex-1 items-center justify-center gap-1.5 rounded-lg border border-border bg-card px-3 text-xs font-semibold text-foreground transition-colors hover:bg-muted/70">
          <ChevronLeft class="size-3.5 shrink-0" aria-hidden="true" />Il passo prima
        </button>
        <button type="button" :disabled="avantiSpento || form.processing" data-azione="avanti-telefono" @click="avanti"
          class="inline-flex h-[34px] flex-[1.6] items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-3 text-xs font-semibold text-white transition-colors hover:bg-neutral-800 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200">
          <template v-if="strada.passo < ULTIMO">Avanti<ChevronRight class="size-3.5 shrink-0" aria-hidden="true" /></template>
          <template v-else>
            <LoaderCircle v-if="form.processing" class="size-3.5 shrink-0 animate-spin" aria-hidden="true" />
            <Check v-else class="size-3.5 shrink-0" aria-hidden="true" />Apri il {{ nuovo }}
          </template>
        </button>
      </div>
    </div>

    <AperturaEsercizioGuide v-model:open="mostraGuida" />
  </GestionaleLayout>
</template>
