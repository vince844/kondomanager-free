<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">

import { ref, reactive, computed, watch } from "vue";
import AccontiDaScalare from '@/components/gestionale/pianiRate/AccontiDaScalare.vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import GestionaleLayout from '@/layouts/GestionaleLayout.vue';
import { usePermission } from "@/composables/permissions";
import { useDateConverter } from '@/composables/useDateConverter';
import { useCurrencyFormatter } from '@/composables/useCurrencyFormatter';
import { Tabs, TabsList, TabsTrigger, TabsContent } from "@/components/ui/tabs";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import PageHeaderGuide from '@/components/PageHeaderGuide.vue';
import NuovoAddebitoDialog, { type OrigineAddebito } from '@/components/gestionale/addebiti/NuovoAddebitoDialog.vue';
import PianoRateDettaglioGuide from '@/components/guides/PianoRateDettaglioGuide.vue';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import SuggerimentoDellaI from '@/components/assemblee/convocazione/SuggerimentoDellaI.vue';
import { Checkbox } from '@/components/ui/checkbox';
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import ModalSpostaSpesa from '@/components/gestionale/pianiRate/ModalSpostaSpesa.vue';
import BudgetHistoryPopover from '@/components/gestionale/pianiRate/BudgetHistoryPopover.vue';
import PianoRateSpaccatoSheet from '@/components/gestionale/pianiRate/PianoRateSpaccatoSheet.vue';
import { MoreVertical, Mail, ReceiptText, BellRing, Layers, CheckCircle2, AlertCircle, Clock, History, AlertTriangle, Ban, PieChart, Coins, RotateCw, Info, Wallet, Lock, RotateCcw, XCircle, Trash2, ChevronDown, ChevronUp, ArrowRightLeft, Gavel, Printer, ShieldCheck, CalendarDays, TableProperties, FileText } from "lucide-vue-next";
import { Label } from '@/components/ui/label';
import { Input } from '@/components/ui/input';
import Alert from "@/components/Alert.vue";
import RiquadroRidivisione from '@/components/gestionale/pianiRate/RiquadroRidivisione.vue';
import type { Ridivisione } from '@/lib/gestionale/pianiRate/ridivisione';
import ScopertoWarning, { type ScopertoCents } from '@/components/gestionale/pianiRate/ScopertoWarning.vue';
import DestinatariWarning, { type DestinatarioCambiato } from '@/components/gestionale/pianiRate/DestinatariWarning.vue';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
// Le due scelte dello scadenziario senza il pallino del menu: un interruttore a due posizioni, con il suo «menuitemradio» per la tastiera.
import { DropdownMenuRadioGroup, DropdownMenuRadioItem } from 'reka-ui';
import { Button } from "@/components/ui/button";
import { Badge } from "@/components/ui/badge";
import ScegliLaDelibera from '@/components/assemblee/ScegliLaDelibera.vue';
import PulsanteDaPortareInAssemblea from '@/components/assemblee/PulsanteDaPortareInAssemblea.vue';
import EsitiDellaScheda from '@/components/assemblee/seguito/EsitiDellaScheda.vue';
import type { DeliberaDelMenu, RuoloCollegamento } from '@/types/assemblee';
import type { BreadcrumbItem } from '@/types';
import type { Building } from "@/types/buildings";
import type { Esercizio } from "@/types/gestionale/esercizi";
import type { Flash } from '@/types/flash';
import { creditoDisponibileCents, denaroDellaRataCents, haCreditoDisponibile, pagatoPerIlSaldoCents, riportatoRataCents, versatoRataCents } from '@/lib/gestionale/pianiRate/credito';
import { rataScaduta, scadutoDaIncassare } from '@/lib/gestionale/pianiRate/scaduto';
import { oggiDiRoma } from '@/lib/giorno';
import vSelect from 'vue-select';
import { saldoNettoMovimenti } from '@/lib/gestionale/pianiRate/budgetMovements';
import TestaDelPianoStraordinario from '@/components/gestionale/pianiRate/TestaDelPianoStraordinario.vue';
import RifiutoEsercizioDaAprire from '@/components/gestionale/esercizi/RifiutoEsercizioDaAprire.vue';
import { fraseDaAprire } from '@/lib/gestionale/esercizi/esercizioDaAprire';
import type { FondoSpecialeDelPiano, UrgenzaDelPiano } from '@/lib/gestionale/pianiRate/testaDelPiano';
import { blocchiMessaggio, messaggioArticolato } from '@/lib/gestionale/pianiRate/blocchiMessaggio';
import { RIGHE_VISIBILI, etichettaBadge, fraseUnitaSenzaMillesimo, gruppiPerCausa, quoteConCifra as conCifra, rigaDellaVoce, totaleConSegno, type GruppoPerCausa, type QuotaNonAssegnata, type VoceConQuote } from '@/lib/gestionale/pianiRate/quoteNonAssegnate';

const props = defineProps<{
  condominio: Building;
  esercizio: Esercizio;
  pianoRate: any,
  quotePerAnagrafica: any[],
  /** Verdetto sull'allineamento, calcolato dal server. Vedi `isDisallineato`. */
  disallineato?: boolean,
  /**
   * Coda 414: lo stato a tre valori del piano (`PianoRateQuoteService::statoAllineamento`) e le cifre che lo spiegano, in centesimi. `disallineato`
   * qui sopra vuol dire il terzo. `scarto_registrato_cents` è null se il piano non ha quote non assegnate registrate.
   */
  allineamento?: { stato: 'allineato' | 'quota_aperta' | 'disallineato'; atteso_cents: number; generato_cents: number; scarto_cents: number; scarto_registrato_cents: number | null } | null,
  quotePerImmobile: any[],
  ratePure: any[],
  needsMigration: boolean;
  sources: Array<any>;      
  destinations: Array<any>; 
  // Da quale menu di «Sposta spesa» il server ha tolto delle voci di spesa scritte con il meno (`BudgetMovementService::speseNegativeFuoriDaiMenu`).
  spese_negative_fuori_dai_menu?: { sorgenti: boolean; destinazioni: boolean } | null;
  has_unpublished_rates?: boolean;
  /**
   * Perché il piano non si riscrive più e come si riapre, una voce per riga (`PianoRate::ragioniInParole()`, `rimediDelFermo()`);
   * `passaggi` sono quelli del conguaglio, che va sotto l'ultima ragione. Null se il piano si riscrive.
   */
  fermo_del_piano?: { ragioni: string[]; passaggi: string[]; rimedi: string[] } | null;
  /** Il piano di un anno che non è in corso (decisione 1117): la frase del rifiuto, «Il piano è dell'esercizio «…», terminato: …». Null nell'in corso. */
  piano_dell_anno_fermo?: string | null;
  /**
   * Il piano contiene una voce di spesa con un importo negativo, che il motore addebita in positivo: nomina la voce con la cifra e dice le
   * strade, tutte (nessuna è già scelta). C'è in ogni stato del piano e non spegne niente: il cestino dipende da `fermo_del_piano`.
   */
  avviso_spesa_negativa?: { titolo: string; voci: string[]; situazione: string; strade: string[] } | null;
  /**
   * Un capitolo ha la sua riga nel piano insieme a quelle dei suoi sottoconti: il motore passa la quota del capitolo ai sottoconti e salta la loro riga, quindi
   * il piano chiede più di quanto ripartisce. Nomina il capitolo e i sottoconti e dice come uscirne. Fisso finché le righe sono sovrapposte, senza pulsanti.
   */
  avviso_righe_sovrapposte?: { titolo: string; voci: string[]; situazione: string; strade: string[] } | null;
  /**
   * Le unità in usufrutto con delle voci dell'ordinaria sul «Proprietario», che in questo piano vanno al nudo proprietario (`UsufruttiConLOrdinariaAlNudo`): una
   * riga per unità, da leggere, senza blocco.
   */
  usufrutti_con_l_ordinaria_al_nudo?: Array<{ immobile_id: number; frase: string }>;
  /**
   * Un capitolo che i piani attivi dell'esercizio, questo compreso, chiedono più di quanto vale (la sua parte e le sue sottovoci): quanto vale, quanto
   * chiedono insieme, e i piani con il loro stato. Il programma non cambia niente.
   */
  capitoli_oltre_il_valore?: Array<{ capitolo: string; vale: number; chiesto: number; piani: Array<{ nome: string; stato: string; chiede: number; questo: boolean }> }> | null;
  /**
   * Il già versato di una voce tolto da più piani più di una volta: chi ha la parte che nessun piano chiede, e i piani con il già versato tolto e quello che
   * toglierebbe questo piano ricalcolato. «Ricalcola» solo in bozza.
   */
  gia_versato_tolto_piu_volte?: {
    stato: 'bozza' | 'emesso' | 'con_incassi';
    voci: Array<{ voce: string; totale: number; persone: Array<{ nome: string; importo: number }>; piani: Array<{ id: number; nome: string; tolto: number; dopo: number; questo: boolean }> }>;
  } | null;
  /** Il piano deve seguire un passaggio di proprietà registrato o annullato dopo il calcolo delle sue quote: la frase, e le unità per lo storico. */
  passaggio_da_seguire?: { frase: string; unita: Array<{ id: number; nome: string }> } | null;
  /**
   * La riga «Esercizio: 2026 · Cambia»: l'esercizio del piano, gli esercizi aperti della sua gestione fra cui spostarlo e, se non si sposta (rate emesse,
   * incassi, conguaglio, esercizio chiuso), la frase con la strada (`PianoRateController::cambioDellEsercizio`).
   */
  /** Coda 1009: il piano rimasto nell'anno vecchio con le rate nel nuovo, che con il preventivo del nuovo si dividerebbe in altro modo (`RidivisioneDelPiano::lettura`). */
  ridivisione?: Ridivisione | null;
  cambio_esercizio?: { attuale: { id: number; nome: string } | null; scelte: Array<{ id: number; nome: string; perche?: string | null }>; fermo: string | null };
  copertura: {
      scoperto_count: number;
      orfani: Array<{ id: number; nome: string; importo: number; da_sposta_spesa?: boolean }>;
  } | null; 
  /** Il piano degli addebiti a singole persone: la frase che dice perché la pagina non offre le azioni del riparto. Null per i piani del riparto. */
  degli_addebiti?: { frase: string } | null;
  /** Il fondo speciale dei lavori (decisione 622 (2)): la riga arancio in testa al piano, null quando i piani arrivano ai lavori. */
  fondo_speciale?: FondoSpecialeDelPiano | null;
  /** I lavori urgenti (Coda 688): il giorno, il motivo, la prima assemblea; null senza «Urgenza». */
  urgenza_del_piano?: UrgenzaDelPiano | null;
  /**
   * La delibera del piano (§1.4 del progetto delle assemblee, R1): quella collegata nella forma del menu di «Scegli la delibera», la differenza fra la sua
   * data e quella del piano emesso, e per il piano d'urgenza il riferimento all'assemblea. Senza «Vede le assemblee» solo `vede: false`.
   */
  delibera_del_piano?: {
    vede: boolean; gestisce: boolean; emesso: boolean;
    delibera: (DeliberaDelMenu & { nota: string | null }) | null;
    differenza: string | null;
    riferimento: (DeliberaDelMenu & { nota: string | null }) | null;
  } | null;
  /** Le quote non assegnate con quanto è già addebitato a una persona e quanto resta; `addebitabile` solo per quelle di un'unità. */
  addebiti_delle_quote?: Array<{ chiave: string; immobile_id: number | null; immobile_nome: string | null; conto_nome: string | null; addebitabile: boolean; addebitato_cents: number; resta_cents: number }>;
}>()

const { generatePath, generateRoute } = usePermission();

// «Esercizio: 2026 · Cambia»: l'esercizio di un piano senza rate emesse né incassi si sceglie da un menu, e la pagina si riapre nell'esercizio nuovo.
const cambioEsercizioAperto = ref(false);
const esercizioScelto = ref<number | null>(null);
const cambioEsercizioInCorso = ref(false);
function spostaInUnAltroEsercizio() {
    if (esercizioScelto.value === null) return;
    cambioEsercizioInCorso.value = true;
    router.put(route(generateRoute('gestionale.esercizi.piani-rate.update-esercizio'), {
        condominio: props.condominio.id, esercizio: props.esercizio.id, pianoRate: props.pianoRate.id,
    }), { esercizio_id: esercizioScelto.value }, {
        preserveScroll: true,
        onFinish: () => { cambioEsercizioInCorso.value = false; cambioEsercizioAperto.value = false; },
    });
}
const { toItalian } = useDateConverter();
const { euro } = useCurrencyFormatter();

// 3. Aggiungo queste 3 righe per gestire il pannello laterale
const isSpaccatoOpen = ref(false);
const selectedSpaccatoData = ref<any>(null);

const openSpaccato = (item: any) => {
    selectedSpaccatoData.value = item;
    isSpaccatoOpen.value = true;
};

const switchState = ref(props.pianoRate.stato === 'approvato');
const isProcessingStatus = ref(false);
const page = usePage<{ flash: { message?: Flash, scoperti_warning?: ScopertoCents[], destinatari_warning?: DestinatarioCambiato[] } }>();
const flashMessage = computed(() => page.props.flash.message);
const scopertiWarning = computed<ScopertoCents[] | null>(() => page.props.flash?.scoperti_warning ?? null);
// B2, cancello (2): la risoluzione per periodo ha cambiato dei destinatari (decisione 14).
const destinatariWarning = computed<DestinatarioCambiato[] | null>(() => page.props.flash?.destinatari_warning ?? null);
// Se il cancello (2) è scattato rimuovendo una voce, la presa d'atto fa ripartire la rimozione, non la rigenerazione.
const detachInAttesa = computed<number | null>(() => (page.props.flash as any)?.destinatari_warning_detach ?? null);
// Qui non c'è `useForm`: la spunta del primo cancello non sopravvive da sola al giro del secondo, e senza
// questa memoria il pannello degli scoperti si ripresenterebbe dopo aver accettato i destinatari.
const scopertiAccettati = ref<{ nota: string } | null>(null);

const showApprovazioneModal = ref(false);

// B2 (decisione 12): **nessun default «oggi»** sulla data della delibera. La misura in produzione diceva che la
// colonna coincideva col giorno del clic: una data che nessuno ha scelto non è un fatto dell'assemblea. Se il
// piano la ricorda già (creata con lui, o da un'approvazione precedente), si ripropone quella.
const formApprovazione = ref({
    data_delibera_assemblea: (props.pianoRate as any).data_delibera_assemblea ? String((props.pianoRate as any).data_delibera_assemblea).slice(0, 10) : '',
    numero_verbale: '',
    nota_approvazione: '',
    delibera_id: null as number | null,
});

/**
 * «Scegli la delibera» nell'approvazione e nel riquadro della delibera (R1; scene 2 e 3 della bozza approvata con la decisione 502). Nell'approvazione la
 * delibera scelta dà «Deliberata il» e il numero del verbale (li scrive il server dalla riunione). Sul piano già emesso, e per il riferimento del piano
 * d'urgenza all'assemblea, il collegamento passa da una rotta sua: la data del piano emesso non cambia da sola.
 */
const deliberaApprovazione = ref<DeliberaDelMenu | null>(null);
watch(deliberaApprovazione, (d) => {
    formApprovazione.value.delibera_id = d?.id ?? null;
    formApprovazione.value.data_delibera_assemblea = d?.deliberata_il ?? '';
});
const giornoItaliano = (d: string | null | undefined) => (d ? d.slice(0, 10).split('-').reverse().join('/') : '');
const deliberaDelPiano = computed(() => props.delibera_del_piano ?? null);
// Senza «Gestisce le assemblee» l'approvazione resta quella di prima: la data della delibera e il numero del verbale scritti a mano (il server li accetta).
const conLaDelibera = computed(() => deliberaDelPiano.value?.gestisce === true);

const finestraCollega = ref(false);
const ruoloCollega = ref<RuoloCollegamento>('delibera');
const deliberaCollega = ref<DeliberaDelMenu | null>(null);
const notaCollega = ref('');
const inCollegamento = ref(false);
const erroreCollega = ref<string | null>(null);
function apriCollega(ruolo: RuoloCollegamento, soloLaNota = false) {
    ruoloCollega.value = ruolo;
    const attuale = ruolo === 'riferimento' ? deliberaDelPiano.value?.riferimento : deliberaDelPiano.value?.delibera;
    deliberaCollega.value = soloLaNota || attuale ? (attuale ?? null) : null;
    notaCollega.value = attuale?.nota ?? '';
    erroreCollega.value = null;
    finestraCollega.value = true;
}
function collega() {
    if (!deliberaCollega.value) return;
    inCollegamento.value = true;
    router.post(route(generateRoute('gestionale.piani-rate.delibera'), {
        condominio: props.condominio.id, esercizio: props.esercizio.id, pianoRate: props.pianoRate.id,
    }), { delibera_id: deliberaCollega.value.id, ruolo: ruoloCollega.value, nota: notaCollega.value || null }, {
        preserveScroll: true,
        onSuccess: () => { finestraCollega.value = false; },
        onError: (e: Record<string, string>) => { erroreCollega.value = Object.values(e)[0] ?? 'La delibera non è stata collegata. Riprova.'; },
        onFinish: () => { inCollegamento.value = false; },
    });
}
const indirizzoDellAssemblea = (d: DeliberaDelMenu) => route(generateRoute('gestionale.assemblee.show'), {
    condominio: props.condominio.id, assemblea: d.assemblea_id, punto: d.punto?.id ?? undefined,
});

const orphanCheckboxes = reactive<Record<number, boolean>>({});

// `tipo` è quello che il server manda per ogni voce (`PianoRateResource`, dal segno della voce alla data del piano): con un'entrata la conferma
// dice che il totale da ripartire aumenta.
const itemToDelete = ref<{ id: number, nome: string, is_parent: boolean, importo: number, tipo?: string } | null>(null);
const isDeleteItemModalOpen = ref(false);
const isCapitoliExpanded = ref(false);
const isReloadingCapitoli = ref(false);
const isSpostaSpesaOpen = ref(false); 

/**
 * Il badge «Disallineato: ricalcola!».
 *
 * **Non si calcola più qui.** Il verdetto arriva dal server (`PianoRateQuoteService::eDisallineato`),
 * lo stesso metodo che alimenta il cruscotto in dashboard.
 *
 * Fino all'11/08/2026 le due schermate rispondevano alla stessa domanda in due modi: il cruscotto
 * sommava la componente pura dello snapshot con tolleranza **zero**, questa pagina ricavava lo
 * stesso numero sottraendo i saldi con tolleranza **€ 2,00**. Un piano scostato di € 1,00 era
 * verde qui e «URGENTE» di là.
 *
 * E la sottrazione era anche la strada più fragile: un saldo **solidale** ha `anagrafica_id`
 * nullo, non compare in un'aggregazione per persona, e il badge restava acceso per sempre —
 * difetto trovato a video il 10/08/2026 sul piano 207 di Demo KM, € 1.200,00 di solidale.
 * Leggere la componente pura non ha quel problema **per costruzione**, tanto che la correzione
 * del giorno prima è stata cancellata da questa.
 */
const isDisallineato = computed(() => props.disallineato === true);

// ── Coda 414: le quote non assegnate accettate ─────────────────────────────────────────────────────────────────────────────
// Coda 433: le frasi del badge, della riga sotto la voce e dei gruppi del riquadro le fa `lib/gestionale/pianiRate/quoteNonAssegnate.ts`.

/** «Quota aperta»: il piano ha una quota non assegnata accettata e non si è mosso da allora. Il server lo dice, la pagina non lo ricalcola. */
const isQuotaAperta = computed(() => props.allineamento?.stato === 'quota_aperta');

const quoteNonAssegnate = computed<QuotaNonAssegnata[]>(() => props.pianoRate?.quote_non_assegnate?.voci ?? []);
/** Le quote con una cifra: il millesimo non compilato non ne ha, perché la sua parte è andata alle altre unità. */
const quoteConCifra = computed(() => conCifra(quoteNonAssegnate.value));
const quoteSenzaMillesimo = computed(() => quoteNonAssegnate.value.filter((q) => q.motivo === 'millesimo_non_compilato'));
/** Che fine fanno le quote lasciate fuori: la spesa non è addebitata a nessuno, l'entrata è un credito che nessuno riceve. */
const fraseLasciateFuori = computed(() => {
    const spese = quoteConCifra.value.some((q) => (q.segno ?? 1) >= 0);
    const entrate = quoteConCifra.value.some((q) => (q.segno ?? 1) < 0);
    if (spese && entrate) {
        return 'le spese non sono addebitate a nessuno e le entrate nessuno le riceve come credito';
    }

    return entrate ? 'nessuno le riceve come credito' : 'non sono addebitate a nessuno';
});
/** Una cifra dopo un «−»: se è negativa sta fra parentesi, per non scrivere due meni di fila. */
const dopoIlMeno = (cents: number) => (cents < 0 ? `(${euro(cents)})` : euro(cents));
/**
 * Le quote con il segno della loro voce, come le conta lo scarto: quella di una voce di entrata con il meno. È la cifra del badge e del
 * riquadro (decisione 163: una spesa da € 75,00 e un'entrata da € 30,00 dicono € 45,00).
 */
const nonAssegnatoConSegno = computed(() => totaleConSegno(quoteNonAssegnate.value));
/** La nota c'è e l'elenco no: il piano è stato accettato prima che il programma registrasse cifra e unità. */
const notaSenzaElenco = computed(() => !!props.pianoRate?.nota_scoperti && props.pianoRate?.quote_non_assegnate == null);
const mostraRiquadroQuote = computed(() => !!props.pianoRate?.nota_scoperti || quoteNonAssegnate.value.length > 0);
/** C'è una causa da sistemare: una quota registrata, o una nota di prima su un piano che le rate non coprono. */
const haQualcosaDaSistemare = computed(() => quoteNonAssegnate.value.length > 0 || (notaSenzaElenco.value && isDisallineato.value));

/**
 * I gruppi del riquadro, uno per causa, con le prime `RIGHE_VISIBILI` righe; «Mostra tutte (N)» apre le altre di quel gruppo (il modello è la
 * tabella delle quote di `AnteprimaPassaggio.vue`).
 */
const gruppiDelRiquadro = computed(() => gruppiPerCausa(quoteNonAssegnate.value, euro));

/**
 * Le quote di un'unità da addebitare a una persona, unità per unità: quanto resta e le chiavi, per la finestra dell'addebito. Le quote senza un'unità
 * (la voce senza tabella, la tabella senza millesimi) non ci sono: non sono la quota di nessuno, si sistema la tabella e si ricalcola.
 */
const daAddebitare = computed(() => {
    const perUnita = new Map<number, { immobile_id: number; nome: string; resta: number; addebitato: number; chiavi: string[] }>();
    (props.addebiti_delle_quote ?? []).filter((q) => q.addebitabile && q.immobile_id !== null).forEach((q) => {
        const u = perUnita.get(q.immobile_id!) ?? { immobile_id: q.immobile_id!, nome: q.immobile_nome ?? `Unità ${q.immobile_id}`, resta: 0, addebitato: 0, chiavi: [] };
        u.resta += q.resta_cents;
        u.addebitato += q.addebitato_cents;
        u.chiavi.push(q.chiave);
        perUnita.set(q.immobile_id!, u);
    });

    return [...perUnita.values()];
});
const addebitoDelPiano = ref<OrigineAddebito | null>(null);
const apriAddebito = (u: { chiavi: string[] }) => { addebitoDelPiano.value = { tipo: 'piano', pianoRateId: props.pianoRate.id, chiavi: u.chiavi }; };
const gruppiAperti = reactive<Record<string, boolean>>({});
const righeVisibili = (g: GruppoPerCausa) => (gruppiAperti[g.chiave] ? g.righe : g.righe.slice(0, RIGHE_VISIBILI));

/** Che cosa si sistema prima di «Ricalcola», una volta per ogni causa: [all'imperativo, all'infinito]. */
const RIMEDI: Record<string, [string, string]> = {
    conto_senza_tabella: ['collega una tabella millesimale alla voce', 'collegare una tabella millesimale alla voce'],
    tabella_senza_millesimi: ['inserisci i millesimi della tabella', 'inserire i millesimi della tabella'],
    coefficienti_sotto_il_cento: ['porta al 100 % le tabelle della voce', 'portare al 100 % le tabelle della voce'],
    ripartizioni_sotto_il_cento: ['porta al 100 % le percentuali della voce', 'portare al 100 % le percentuali della voce'],
    millesimo_non_compilato: ['compila il millesimo che manca', 'compilare il millesimo che manca'],
    giorni_senza_titolare: [
        'registra il passaggio a chi è entrato (se qualcuno è entrato) o, se il nuovo proprietario lo è dalla vendita, correggi la sua data di inizio',
        'registrare il passaggio a chi è entrato (se qualcuno è entrato) o, se il nuovo proprietario lo è dalla vendita, correggere la sua data di inizio',
    ],
    titolari_fuori_competenza: ['controlla le date dei titolari', 'controllare le date dei titolari'],
};
const RIMEDIO_TITOLARE: [string, string] = ['censisci il titolare che manca', 'censire il titolare che manca'];
const RIMEDIO_SCONOSCIUTO: [string, string] = ['sistema ciò che manca (il titolare, la tabella o i millesimi)', 'sistemare ciò che manca (il titolare, la tabella o i millesimi)'];

const elenco = (parti: string[]) => (parti.length === 1 ? parti[0] : `${parti.slice(0, -1).join(', ')} e ${parti[parti.length - 1]}`);
const rimedi = computed<[string, string][]>(() => {
    const visti = new Map<string, [string, string]>();
    quoteNonAssegnate.value.forEach((q) => {
        const r = (q.motivo && RIMEDI[q.motivo]) || RIMEDIO_TITOLARE;
        visti.set(r[0], r);
    });
    return visti.size ? [...visti.values()] : [RIMEDIO_SCONOSCIUTO];
});
/** «Censisci il titolare che manca», con la maiuscola: apre la frase. */
const rimedioImperativo = computed(() => {
    const frase = elenco(rimedi.value.map((r) => r[0]));
    return frase.charAt(0).toUpperCase() + frase.slice(1);
});
/** «censire il titolare che manca»: sta in mezzo alla frase. */
const rimedioInfinito = computed(() => elenco(rimedi.value.map((r) => r[1])));

/** Il badge della quota aperta: la cifra con il segno e l'unità, o quante sono le unità (e le voci intere). */
const etichettaQuotaAperta = computed(() => etichettaBadge(quoteNonAssegnate.value, euro));

/** «1 voce inclusa», «2 voci incluse». */
const vociIncluse = computed(() => {
    const n = props.pianoRate?.capitoli?.length ?? 0;
    return n === 1 ? '1 voce inclusa' : `${n} voci incluse`;
});

/** Quanto una voce ha ceduto ad altre con «Sposta spesa», in questo piano (centesimi, zero se nulla). */
const cedutoConSpostaSpesa = (capitoloId: number) => Math.max(0, -saldoNettoMovimenti(props.pianoRate?.budget_movements || [], Number(capitoloId)));

/**
 * La riga sotto una voce «Parziale»: il preventivo, la parte che non è in questo piano e la parte che c'è (`importo_originale` e `importo` del
 * server). La parte ceduta con «Sposta spesa» si dice a parte; il resto può essere l'acconto scelto alla creazione o un preventivo cambiato dopo, e
 * la pagina non sa quale dei due: non lo dice.
 */
const rigaParziale = (capitolo: { id: number; importo: number; importo_originale: number }) => {
    const fuori = capitolo.importo_originale - capitolo.importo;
    if (fuori < 0) {
        return `Preventivo ${euro(capitolo.importo_originale)}, nel piano ${euro(capitolo.importo)}: il piano chiede ${euro(-fuori)} più del preventivo.`;
    }
    const ceduto = cedutoConSpostaSpesa(capitolo.id);
    const diCui = ceduto > 0 ? ` (di cui ${euro(Math.min(ceduto, fuori))} ceduti ad altre voci con «Sposta spesa»)` : '';
    return `Preventivo ${euro(capitolo.importo_originale)} − non in questo piano ${euro(fuori)}${diCui} = nel piano ${euro(capitolo.importo)}.`;
};

/**
 * La riga sotto una voce con quote non assegnate: la cifra, le prime due unità e «altre N», e la causa se è la stessa per tutte. Le quote della
 * voce sono quelle delle chiavi che il server manda per lei (`non_assegnati_chiavi`), anche dei suoi sottoconti.
 */
const rigaNonAssegnati = (capitolo: VoceConQuote) => rigaDellaVoce(quoteNonAssegnate.value, capitolo, euro);

const confirmDetachItem = (capitolo: any) => {
    if (aggregates.value.totaleVersatoLordo > 0) {
        showFeedback('Azione bloccata', 'Non puoi rimuovere voci se ci sono incassi registrati.', true);
        return;
    }
    // Coda 73: il saldo NETTO di questo piano, non la semplice esistenza di righe storiche —
    // uno storno completo (icona dell'orologio, «Storna») lo riporta a zero e sblocca la voce.
    const movimenti = props.pianoRate.budget_movements || [];
    const capId = Number(capitolo.id);
    const saldo = saldoNettoMovimenti(movimenti, capId);
    if (saldo !== 0) {
        const importo = euro(Math.abs(saldo));
        let msg = `Il capitolo "${capitolo.nome}" ha un saldo netto di ${importo} rispetto ad altre voci, con Sposta Spesa su questo piano. `;
        msg += saldo > 0 ? `Ha ricevuto fondi extra. ` : `Ha ceduto fondi ad altre voci. `;
        msg += `Storna i movimenti dallo storico (icona dell'orologio, accanto all'importo) prima di rimuoverla.`;
        showFeedback('Voce bloccata da movimenti', msg, true);
        return;
    }
    itemToDelete.value = capitolo;
    isDeleteItemModalOpen.value = true;
};

const toggleCapitoli = () => {
    if (!isCapitoliExpanded.value) {
        isReloadingCapitoli.value = true;
        router.reload({ 
            only: ['pianoRate'], 
            onFinish: () => {
                isReloadingCapitoli.value = true; 
                setTimeout(() => {
                    isCapitoliExpanded.value = true;
                    isReloadingCapitoli.value = false;
                }, 100);
            }
        });
    } else {
        isCapitoliExpanded.value = false;
    }
};

const executeDetachItem = (presaDAtto?: { nota: string }) => {
    const capitoloId = itemToDelete.value?.id ?? detachInAttesa.value;
    if (!capitoloId) return;
    router.delete(route('admin.gestionale.piani-rate.capitoli.detach', {
        condominio: props.condominio.id,
        esercizio: props.esercizio.id,
        pianoRate: props.pianoRate.id,
        capitolo: capitoloId
    }), {
        data: presaDAtto ? { accetta_destinatari: true, nota_destinatari: presaDAtto.nota } : {},
        preserveScroll: true,
        onSuccess: (page) => {
            isDeleteItemModalOpen.value = false;
            itemToDelete.value = null;
            // Il cancello (2): il controller torna indietro con il pannello, e la voce è ancora nel piano.
            if ((page.props as any).flash?.destinatari_warning) return;
            // Un rifiuto del server (incassi, emissioni, il conguaglio di un passaggio) arriva come redirect con un errore nel
            // flash, quindi passa da qui: prima diceva «Voce rimossa» e cancellava il motivo (revisione della verifica a video
            // della .42), come faceva l'emissione.
            const rifiuto = (page.props as any).flash?.message;
            if (rifiuto?.type === 'error') {
                showFeedback('Impossibile rimuovere', rifiuto.message, true);
                return;
            }
            showFeedback('Voce rimossa', 'Il piano è stato ricalcolato senza la voce selezionata.', false);
        },
        onError: (errors) => {
            isDeleteItemModalOpen.value = false;
            const msg = page.props.flash.message?.message || Object.values(errors)[0] || "Errore durante la rimozione.";
            showFeedback('Impossibile rimuovere', msg, true);
        }
    });
};

const selectedOrphanIds = computed(() => {
    return Object.entries(orphanCheckboxes)
        .filter(([_, isChecked]) => isChecked)
        .map(([id, _]) => Number(id));
});

watch(() => props.pianoRate.stato, (newVal) => {
    switchState.value = newVal === 'approvato';
});

const feedbackDialog = ref({
    open: false,
    title: '',
    message: '',
    isError: false,
    /** Né successo né errore: l'operazione non ha fatto niente (es. «Nessuna rata emessa»). Icona e pulsante d'avviso. */
    isAvviso: false
});

// Verifica a video della .42: i rifiuti dell'emissione e del suo annullamento arrivano in capoversi, con i passaggi in elenco e i
// passi numerati; la modale li mostra così, a sinistra e più larga. Un messaggio di una riga resta centrato come prima.
const feedbackCapoversi = computed(() => blocchiMessaggio(feedbackDialog.value.message));
const feedbackArticolato = computed(() => messaggioArticolato(feedbackCapoversi.value));

const showFeedback = (title: string, message: string, isError: boolean = false, isAvviso: boolean = false) => {
    feedbackDialog.value = { open: true, title, message, isError, isAvviso: isAvviso && !isError };
    if (page.props.flash) {
        (page.props.flash as any).message = undefined;
    }
};

const isMigrationDialogOpen = ref(props.needsMigration);

const executeMigration = () => {
    router.post(route(generateRoute('gestionale.esercizi.piani-rate.regenerate'), { 
        condominio: props.condominio.id, 
        esercizio: props.esercizio.id,
        pianoRate: props.pianoRate.id 
    }), {}, { 
        preserveScroll: true,
        onSuccess: () => {
            isMigrationDialogOpen.value = false;
            showFeedback('Aggiornamento completato', 'Il piano rate è stato aggiornato alla nuova versione contabile (v1.8).', false);
        },
        onError: () => {
             isMigrationDialogOpen.value = false; 
             showFeedback('Attenzione', 'Impossibile aggiornare automaticamente il piano rate (probabilmente ci sono rate emesse). Il piano resterà nella versione precedente.', true);
        }
    });
};

const isAlertOpen = ref(false);
const rataToAnnullareId = ref<number | null>(null);
const isRecalculateAlertOpen = ref(false);

// Con «Urgenza» (art. 1135 co. 2 c.c.) non c'è una delibera da registrare: il modale non chiede la data e il
// server non la scrive (S8-32); la competenza dello straordinario d'urgenza è il giorno dei lavori del piano (Coda 688), o il periodo della fattura.
const isUrgenza = computed(() => (props.pianoRate as any).tipo_autorizzazione === 'urgenza');

// Tornare in bozza toglie dal piano il numero del verbale e la nota (restano nel registro delle modifiche): la conferma li scrive, così chi vuole li copia prima.
const confermaBozzaAperta = ref(false);
const verbaleDellApprovazione = computed(() => String((props.pianoRate as any).numero_verbale ?? '').trim());
const notaDellApprovazione = computed(() => String((props.pianoRate as any).nota_approvazione ?? '').trim());

const toggleStatoPiano = (newValue: boolean) => {
    if (isProcessingStatus.value) return;
    if (!newValue) {
        confermaBozzaAperta.value = true;
        return;
    }
    formApprovazione.value = {
        data_delibera_assemblea: (props.pianoRate as any).data_delibera_assemblea ? String((props.pianoRate as any).data_delibera_assemblea).slice(0, 10) : '',
        numero_verbale: '',
        nota_approvazione: '',
        delibera_id: props.delibera_del_piano?.delibera?.id ?? null,
    };
    // La delibera già collegata è la proposta dell'approvazione; senza, si sceglie.
    deliberaApprovazione.value = props.delibera_del_piano?.delibera ?? null;
    if (deliberaApprovazione.value) formApprovazione.value.data_delibera_assemblea = deliberaApprovazione.value.deliberata_il;
    showApprovazioneModal.value = true;
};

const approvazionePronta = computed(() => isUrgenza.value
    || (conLaDelibera.value ? !!formApprovazione.value.delibera_id : !!formApprovazione.value.data_delibera_assemblea));
const confermaApprovazione = () => {
    if (!approvazionePronta.value) return;
    showApprovazioneModal.value = false;
    eseguiCambioStato(true, formApprovazione.value);
};

const annullaApprovazione = () => {
    showApprovazioneModal.value = false;
    switchState.value = props.pianoRate.stato === 'approvato'; 
};

const eseguiCambioStato = (newValue: boolean, extra: object) => {
    isProcessingStatus.value = true;
    router.put(
        route('admin.gestionale.piani-rate.update-stato', {
            condominio: props.condominio.id,
            esercizio: props.esercizio.id, 
            pianoRate: props.pianoRate.id,
        }),
        { approvato: newValue, ...extra },
        {
            preserveScroll: true,
            replace: true,
            onSuccess: () => {
                // Inertia v2: invalida la cache della pagina piano dei conti
                // in modo che il back button non serva dati stantii
                router.flushAll()
            },
            onError: (err) => {
                console.error("Errore cambio stato:", err);
                switchState.value = !newValue;
                showFeedback('Errore', 'Impossibile cambiare lo stato del piano.', true);
            },
            onFinish: () => { isProcessingStatus.value = false; }
        }
    );
};

const tab = ref<"anagrafica" | "immobile">("anagrafica");

const selectedRateIds = ref<number[]>([]);
const isEmissionModalOpen = ref(false);

const emettibili = computed(() => props.ratePure?.filter(r => !r.is_emessa) || []);
const isAllSelected = computed(() => emettibili.value.length > 0 && selectedRateIds.value.length === emettibili.value.length);

const toggleSelectAll = (checked: boolean) => {
    if (checked) selectedRateIds.value = emettibili.value.map(r => r.id);
    else selectedRateIds.value = [];
};

const toggleSelection = (id: number, checked: boolean) => {
  if (checked) {
      if (!selectedRateIds.value.includes(id)) selectedRateIds.value.push(id);
  } else {
      selectedRateIds.value = selectedRateIds.value.filter(itemId => itemId !== id);
  }
};

const formEmissione = useForm({
    rate_ids: [] as number[],
    // Il giorno di chi emette, non quello di Greenwich: la data di emissione fa nascere il dovuto della rata.
    data_emissione: oggiDiRoma(),
    descrizione_personalizzata: '',
    invia_notifiche: true,
    // Decisione 1311: le persone di cui si scala l'acconto dalle rate emesse (le caselle del riquadro nella finestra).
    acconti_da_scalare: [] as number[],
});
const indirizzoAcconti = computed(() => route('admin.gestionale.piani-rate.acconti-da-scalare', { condominio: props.condominio.id, pianoRate: props.pianoRate.id }));

const openEmissionModal = () => {
    if (selectedRateIds.value.length === 0) return;
    formEmissione.rate_ids = selectedRateIds.value;
    formEmissione.clearErrors();
    isEmissionModalOpen.value = true;
};

const submitEmissione = () => {
    formEmissione.post(route('admin.gestionale.piani-rate.emetti', { 
        condominio: props.condominio.id, 
        pianoRate: props.pianoRate.id 
    }), {
        onSuccess: () => {
            isEmissionModalOpen.value = false;
            selectedRateIds.value = [];

            // Il suggerimento di compensazione arriva in una chiave flash sua e finisce qui
            // dentro, non nel banner: il banner viene dipinto e poi cancellato da questo
            // stesso modale, quindi lì nessuno faceva in tempo a leggerlo.
            // Un rifiuto del server (piano non approvato, quote da ricalcolare) arriva come redirect con un errore nel
            // flash, quindi passa da qui: prima si dicevano emesse tutte le rate scelte.
            const flash = page.props.flash as any;
            if (flash?.message?.type === 'error') {
                showFeedback('Errore emissione', flash.message.message, true);
                return;
            }
            const suggerimento = flash?.suggerimento_crediti;
            // L'esito conta le rate andate a giornale, non quelle scelte (decisione 34, 1.11.0-beta.42): dalla 1.11.0-beta.49 anche
            // una rata di soli crediti va a giornale (decisione 71), e resta in bozza solo quella che non ha niente da portare (anche
            // perché fatta solo di quote ferme: a credito, o a zero, senza il dettaglio del calcolo, 76.3 ritoccata l'11/10/2026).
            const esito = flash?.esito_emissione;
            const base = esito?.testo ?? `Sono state emesse ${formEmissione.rate_ids.length} rate.`;

            // Nessuna rata andata a giornale (rate senza niente da portare, ferme o già emesse): il server risponde con un
            // avviso, e la modale non lo veste da successo.
            showFeedback(esito?.titolo ?? 'Emissione completata', suggerimento ? `${base}\n\n${suggerimento}` : base, false, flash?.message?.type === 'warning');
        },
        onError: (errors) => {
            // Il rifiuto «apri il 2027» (decisione 1125): la data di registrazione è oltre la fine dell'esercizio in corso. La finestra dell'emissione
            // si riapre con il riquadro comune sotto la data: si cambia la data o si apre il nuovo esercizio.
            if (fraseDaAprire(errors)) {
                isEmissionModalOpen.value = true;
                return;
            }
            console.error("Errore emissione:", errors);
            const flashError = page.props.flash.message?.type === 'error' ? page.props.flash.message.message : null;
            const msg = flashError || Object.values(errors)[0] || "Si è verificato un errore imprevisto.";
            showFeedback('Errore emissione', msg, true); 
        },
    });
};

const confirmAnnullamento = (rataId: number) => {
    rataToAnnullareId.value = rataId;
    isAlertOpen.value = true;
};

const executeAnnullamento = () => {
    if (!rataToAnnullareId.value) return;
    router.delete(route('admin.gestionale.piani-rate.annulla-emissione', {
        condominio: props.condominio.id,
        pianoRate: props.pianoRate.id,
        rata: rataToAnnullareId.value
    }), { 
        preserveScroll: true,
        onSuccess: (page) => {
            isAlertOpen.value = false;
            rataToAnnullareId.value = null;
            const flash = (page.props.flash as any).message;
            if (flash && flash.type === 'error') {
                showFeedback('Impossibile annullare', flash.message, true);
                return; 
            }
            showFeedback('Emissione annullata', 'La rata è tornata in stato di bozza.', false);
        },
        onError: (errors) => {
            isAlertOpen.value = false;
            const msg = Object.values(errors)[0] || 'Si è verificato un errore tecnico.';
            showFeedback('Errore di sistema', msg, true);
        }
    });
};

const confirmRecalculate = () => {
    const haRateEmesse = props.ratePure?.some(r => r.is_emessa);
    if (haRateEmesse) {
        showFeedback('Impossibile ricalcolare', 'Ci sono rate già emesse in contabilità. Per sicurezza, devi prima annullare le emissioni usando il tasto "Annulla" nella tabella.', true);
        return; 
    }
    for (const key in orphanCheckboxes) delete orphanCheckboxes[key];
    if (props.copertura?.orfani) {
        props.copertura.orfani.forEach(o => { orphanCheckboxes[Number(o.id)] = true; });
    }
    isRecalculateAlertOpen.value = true;
};

const isProcessingRecalculate = ref(false);
const distribuzionePreventivo = computed(() => {
    const regole = props.pianoRate.regole_rate;
    if (!regole?.rate?.length) return '';

    return regole.rate.map(({ peso }: { peso: number }) => regole.modalita === 'importi'
        ? euro(peso, { fromCents: true })
        : `${(peso / 100).toLocaleString('it-IT', { maximumFractionDigits: 2 })} %`).join(' · ');
});

const mostraErroreRicalcolo = (errors: Record<string, string>) => {
    isRecalculateAlertOpen.value = false;
    showFeedback('Impossibile ricalcolare', errors.pesi_rate ?? Object.values(errors)[0], true);
};

/**
 * Il ricalcolo è tornato indietro senza aver fatto niente?
 *
 * Serve perché `PianoRateGenerationController` risponde con `back()` in **due** casi di
 * fallimento — gli scoperti non accettati, e qualunque altro guasto intercettato dal
 * `catch (\Throwable)`, fra cui la guardia del sovra-finanziamento — e per Inertia un `back()`
 * è una risposta **riuscita**. Senza questo controllo `onSuccess` scatta lo stesso e la finestra
 * annuncia «Operazione Completata» sopra il pannello degli scoperti o sopra un banner d'errore.
 *
 * È il difetto segnalato da Vincenzo — *«diciamo che è completata e non è successo niente»* —
 * che era sopravvissuto alla correzione del motore: il blocco era diventato vero e il messaggio
 * continuava a smentirlo. Trovato a video il 10/08/2026 per la via degli scoperti, e la sua
 * seconda via dalla revisione avversariale il giorno dopo: la prima versione di questa guardia
 * guardava **solo** `scoperti_warning` e lasciava passare l'errore generico.
 */
/** Ciò che il server aggiunge alla riuscita (la voce tolta, il pregresso passato ad altri, le voci incluse) sta nel suo messaggio, che la finestra copre. */
const fraseDelRicalcolo = (page: any, breve: string): string => page?.props?.flash?.message?.message || breve;

const ricalcoloNonRiuscito = (page: any): boolean => {
    const flash = page?.props?.flash ?? {};

    const scoperti = flash.scoperti_warning;
    if (Array.isArray(scoperti) && scoperti.length > 0) return true;

    // Il cancello (2) torna con lo stesso `back()`: senza questa riga «Operazione Completata» comparirebbe
    // sopra il pannello che dice chi cambia — lo stesso difetto del 10/08/2026, su una terza via.
    const destinatari = flash.destinatari_warning;
    if (Array.isArray(destinatari) && destinatari.length > 0) return true;

    return flash.message?.type === 'error';
};

const executeRecalculate = () => {
    isProcessingRecalculate.value = true;
    router.post(route(generateRoute('gestionale.esercizi.piani-rate.regenerate'), { 
        condominio: props.condominio.id, 
        esercizio: props.esercizio.id,
        pianoRate: props.pianoRate.id 
    }), { orphan_ids: selectedOrphanIds.value }, { 
        preserveScroll: true,
        onSuccess: (page) => {
            isRecalculateAlertOpen.value = false;

            // Il ricalcolo bloccato dagli scoperti torna con `back()`, che per Inertia è una
            // risposta riuscita: `onSuccess` scattava lo stesso e la finestra annunciava
            // «Operazione Completata» **sopra** il pannello che elenca cosa manca.
            //
            // È letteralmente il difetto segnalato — «diciamo che è completata e non è
            // successo niente» — sopravvissuto alla correzione del motore, che aveva reso il
            // blocco vero lasciando intatto il messaggio che lo smentiva. Trovato a video il
            // 10/08/2026, non dai test: la suite verifica cosa risponde il server, non quale
            // finestra si apre sopra la risposta.
            if (ricalcoloNonRiuscito(page)) return;

            showFeedback('Operazione Completata', fraseDelRicalcolo(page, 'Il piano rate è stato aggiornato.'), false);
        },
        onError: mostraErroreRicalcolo,
        onFinish: () => {
            isProcessingRecalculate.value = false;
        }
    });
};

const handleProcedi = (nota: string) => {
    isProcessingRecalculate.value = true;
    scopertiAccettati.value = { nota };
    router.post(route(generateRoute('gestionale.esercizi.piani-rate.regenerate'), { 
        condominio: props.condominio.id, 
        esercizio: props.esercizio.id,
        pianoRate: props.pianoRate.id 
    }), { 
        orphan_ids: selectedOrphanIds.value,
        accetta_scoperti: true,
        nota_scoperti: nota
    }, { 
        preserveScroll: true,
        preserveState: true,
        onSuccess: (page) => {
            isRecalculateAlertOpen.value = false;

            // Anche la strada della forzatura può tornare indietro senza aver fatto niente: la
            // guardia del sovra-finanziamento e gli altri guasti passano dal `catch (\Throwable)`
            // del controller, che risponde `back()` con un flash d'errore. Annunciare «completata»
            // sopra quel banner è lo stesso difetto, su un percorso diverso.
            if (ricalcoloNonRiuscito(page)) return;

            showFeedback('Operazione Completata', fraseDelRicalcolo(page, 'Il piano rate è stato aggiornato con motivazione per le quote scoperte.'), false);
        },
        onError: mostraErroreRicalcolo,
        onFinish: () => {
            isProcessingRecalculate.value = false;
        }
    });
};

// Il cancello (2): si rigenera con la presa d'atto sui destinatari, e con quella sugli scoperti se c'era già stata.
// Se il cancello era scattato rimuovendo una voce, riparte quella rimozione.
const handleProcediDestinatari = (nota: string) => {
    if (detachInAttesa.value) {
        executeDetachItem({ nota });
        return;
    }
    isProcessingRecalculate.value = true;
    router.post(route(generateRoute('gestionale.esercizi.piani-rate.regenerate'), {
        condominio: props.condominio.id,
        esercizio: props.esercizio.id,
        pianoRate: props.pianoRate.id
    }), {
        orphan_ids: selectedOrphanIds.value,
        accetta_destinatari: true,
        nota_destinatari: nota,
        ...(scopertiAccettati.value ? { accetta_scoperti: true, nota_scoperti: scopertiAccettati.value.nota } : {}),
    }, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: (page) => {
            isRecalculateAlertOpen.value = false;
            if (ricalcoloNonRiuscito(page)) return;
            showFeedback('Operazione Completata', fraseDelRicalcolo(page, 'Il piano rate è stato aggiornato con la tua nota.'), false);
        },
        onError: mostraErroreRicalcolo,
        onFinish: () => {
            isProcessingRecalculate.value = false;
        }
    });
};

const getRataStyle = (rata: any) => {
  // `emessa` e `scaduta` li manda il server (il giorno della scadenza non è scaduto, nel giorno dell'amministratore).
  const scaduta = rataScaduta(rata);
  if (rata.stato === 'annullata') return { container: 'bg-gray-50 border-gray-200 text-gray-400 opacity-60 dark:bg-neutral-900 dark:border-neutral-800', text: 'line-through decoration-gray-400', icon: Ban, label: 'Annullata' };
  // Coda 69: anche una rata 'pagata' in eccedenza porta credito, non solo il saldo negativo.
  if (rata.stato === 'credito' || haCreditoDisponibile(rata)) return { container: 'bg-blue-50 border-blue-200 text-blue-700 dark:bg-blue-950/40 dark:border-blue-800 dark:text-blue-300', text: 'font-bold', icon: Coins, label: 'Credito' };
  // 1.13.0-beta.3: la rata che la chiusura dell'esercizio ha portato nel nuovo non è «saldata»: è stata riportata, e il server dice dove.
  if (rata.stato === 'riportata') return { container: 'bg-sky-50 border-sky-200 text-sky-700 dark:bg-sky-950/40 dark:border-sky-800 dark:text-sky-300', text: 'font-bold', icon: ArrowRightLeft, label: 'Riportata' };
  if (rata.stato === 'pagata') return { container: 'bg-emerald-50 border-emerald-200 text-emerald-700 dark:bg-emerald-950/40 dark:border-emerald-800 dark:text-emerald-300', text: 'font-bold', icon: CheckCircle2, label: 'Saldata' };
  if (rata.stato === 'parzialmente_pagata') return { container: 'bg-amber-50 border-amber-300 text-amber-800 ring-1 ring-amber-100/50 dark:ring-amber-900/40 dark:bg-amber-950/40 dark:border-amber-800 dark:text-amber-300', text: 'font-bold', icon: PieChart, label: 'Parziale' };
  if (scaduta) return { container: 'bg-white border-red-300 text-red-700 shadow-sm dark:bg-card dark:border-red-800 dark:text-red-300', text: 'font-bold', icon: AlertCircle, label: 'Scaduta' };
  return { container: 'bg-white border-gray-200 text-gray-500 hover:border-gray-300 dark:bg-card dark:border-neutral-800 dark:hover:border-neutral-700', text: '', icon: Clock, label: 'In attesa' };
};

const getResiduoTooltip = (rata: any) => {
    // La frase la scrive il server: «riportata nel 2027», o «€ 100,00 pagati, € 200,00 riportati nel 2027».
    if(rata.stato === 'riportata' && rata.riportata) return rata.riportata.charAt(0).toUpperCase() + rata.riportata.slice(1);
    if(rata.stato === 'pagata') return `Pagato il ${rata.data_pagamento ? toItalian(rata.data_pagamento) : '-'}`;
    if(rata.stato === 'parzialmente_pagata') {
        const pagato = rata.importo_pagato ?? 0; 
        const riportato = riportatoRataCents(rata);
        const residuo = (rata.importo ?? 0) - pagato - riportato;
        return `Versati: ${euro(pagato)} |${riportato !== 0 ? ` Riportati: ${euro(riportato)} |` : ''} Restano: ${euro(residuo)}`;
    }
    return null;
}

const immobileDettagli = (immobile: any) => {
  if (!immobile) return "";
  // Solo le parti presenti: senza interno o piano non si scrive «Int. -» / «Piano -» (#69). Il piano 0 resta.
  return [immobile.interno && `Int. ${immobile.interno}`, immobile.piano != null && `Piano ${immobile.piano}`]
    .filter(Boolean).join(" • ");
};

const isVoceRicevente = (capitoloId: number) => {
    // Coda 73: saldo netto positivo, non «è mai comparsa come destinazione» — uno storno
    // completo non deve lasciare il badge «Integra» acceso su fondi che non ci sono più.
    if (!props.pianoRate.budget_movements) return false;
    return saldoNettoMovimenti(props.pianoRate.budget_movements, Number(capitoloId)) > 0;
};

const isReady = computed(() => props.pianoRate?.numero_rate > 0 && (Array.isArray(props.quotePerAnagrafica) || Array.isArray(props.quotePerImmobile)));

const rateColumns = computed(() => {
  if (!isReady.value || !props.ratePure) return [];
  const src = tab.value === "anagrafica" ? props.quotePerAnagrafica : props.quotePerImmobile;
  return props.ratePure.map(rataPura => {
    const numero = rataPura.numero_rata;
    const sample = Array.isArray(src) ? src.find((item: any) => item.rate?.some((r: any) => r.numero === numero)) : null;
    const scadenza = sample?.rate?.find((r: any) => r.numero === numero)?.scadenza;
    return { 
        numero, 
        scadenza: scadenza ? new Date(scadenza) : null,
        is_emessa: rataPura.is_emessa ?? false, 
        is_published: rataPura.is_published ?? true, 
        id: rataPura.id 
    };
  });
});

const dataWithMap = computed(() => {
  if (!isReady.value) return [];
  const src = tab.value === "anagrafica" ? props.quotePerAnagrafica : props.quotePerImmobile;
  if (!Array.isArray(src)) return [];
  return src.map((item: any) => {
    const rate = item.rate || [];
    const rateMap = Object.fromEntries(rate.map((r: any) => [r.numero, r]));
    let versato = 0;
    let denaro = 0;
    rate.forEach((r: any) => {
      // Coda 69: importo_pagato, non l'importo teorico — una rata strapagata risulta 'pagata'
      // ma ha versato più del dovuto, e la differenza va contata.
      // Coda 1044: il saldo conta tutto il pagato, anche il credito usato con il suo segno; «Versato» (versatoRiga) dice solo il denaro.
      versato += pagatoPerIlSaldoCents(r);
      denaro += denaroDellaRataCents(r);
    });
    // Lo scaduto: le rate emesse che il server dice scadute, al netto di quanto versato; non le bozze, non il giorno stesso.
    const scadute = scadutoDaIncassare(rate);
    // Coda 69: il credito ha due forme (RataQuote::credito_disponibile) — il saldo iniziale
    // negativo e lo strapagamento — non solo la prima.
    const creditiRiga = rate.reduce((sum: number, r: any) => sum + creditoDisponibileCents(r.importo ?? 0, (r.importo_pagato ?? 0) + riportatoRataCents(r)), 0);
    const totaleRate = rate.reduce((sum: number, r: any) => sum + (r.importo ?? 0), 0);
    // 1.13.0-beta.3: ciò che la chiusura ha portato nel nuovo esercizio qui non si deve più. Contarlo lo chiederebbe due volte: qui e nel saldo di là.
    const riportato = rate.reduce((sum: number, r: any) => sum + riportatoRataCents(r), 0);
    const saldoNetto = totaleRate - versato - riportato;
    return { ...item, rateMap, scaduteRiga: scadute, versatoRiga: denaro, creditiRiga, totaleRate, totale: saldoNetto, riportatoRiga: riportato };
  });
});

const currentData = computed(() => dataWithMap.value);

const aggregates = computed(() => {
  if (!isReady.value) return { totaleGenerale: 0, totaliPerRata: {}, totaleRateScadute: 0, totaleVersato: 0, totaleVersatoLordo: 0, creditiTotali: 0, totaleTeorico: 0, daIncassareTotale: 0, totaleRiportato: 0 };
  const src = tab.value === "anagrafica" ? props.quotePerAnagrafica : props.quotePerImmobile;
  const perRata: Record<number, number> = {};
  let scadute = 0; let versato = 0; let denaro = 0; let versatoLordo = 0; let crediti = 0; let totaleTeorico = 0; let riportato = 0;
  // Lo scaduto si legge sempre per persona, in tutte e due le schede: il credito è netto per la persona (anche su un'altra sua unità), e la scheda per
  // unità non lo può nettare fra le unità della stessa persona. La card dice la stessa cifra qualunque scheda sia aperta.
  (props.quotePerAnagrafica || []).forEach((item: any) => {
    scadute += scadutoDaIncassare(item.rate || []);
  });
  (src || []).forEach((item: any) => {
    (item.rate || []).forEach((r: any) => {
      const importo = r.importo ?? 0;
      perRata[r.numero] = (perRata[r.numero] || 0) + importo;
      totaleTeorico += importo;
      // Coda 69: stessa correzione di dataWithMap — importo_pagato, non l'importo teorico.
      // Coda 1044: il saldo conta tutto il pagato; «Incassato» è il solo denaro, e la somma della colonna «Versato».
      versato += pagatoPerIlSaldoCents(r);
      denaro += denaroDellaRataCents(r);
      versatoLordo += versatoRataCents(r);
      riportato += riportatoRataCents(r);
      crediti += creditoDisponibileCents(importo, (r.importo_pagato ?? 0) + riportatoRataCents(r));
    });
  });
  const daIncassareTotale = totaleTeorico - versato - riportato;
  return { totaleGenerale: daIncassareTotale, totaliPerRata: perRata, totaleRateScadute: scadute, totaleVersato: denaro, totaleVersatoLordo: versatoLordo, creditiTotali: crediti, totaleTeorico, daIncassareTotale, totaleRiportato: riportato };
});

// Nel piano straordinario le voci sono le fatture: «Sposta spesa» e il cestino della voce lavorano sulle righe dei capitoli e lì non si offrono (il server li rifiuta).
const pianoStraordinario = computed(() => props.pianoRate.tipo === 'straordinario');

const isRecalculateBlocked = computed(() => {
    const haIncassi = aggregates.value.totaleVersatoLordo > 0;
    const haEmissioni = props.ratePure?.some(r => r.is_emessa);
    return haIncassi || haEmissioni || !!props.fermo_del_piano;
});

// Verifica a video della .42 (punto 8): la ragione vera e il rimedio arrivano dal server e l'avviso li mette in elenco
// (`fermo_del_piano`); questa frase resta per i due casi di prima, che la pagina vede da sola.
const recalculateBlockReason = computed(() => {
    if (aggregates.value.totaleVersatoLordo > 0) return "Disabilitato: annulla prima gli incassi registrati.";
    if (props.ratePure?.some(r => r.is_emessa)) return "Disabilitato: annulla prima le emissioni in contabilità.";
    return "";
});

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
  { title: 'Gestionale', href: generatePath('gestionale/:condominio', { condominio: props.condominio.id }) },
  { title: props.condominio.nome, href: '#' },
  { title: 'Piani Rate', href: generatePath('gestionale/:condominio/esercizi/:esercizio/piani-rate', { condominio: props.condominio.id, esercizio: props.esercizio.id }) },
  { title: 'Dettaglio', href: '#' },
]);

/**
 * Le schede in testa. Sul piano di un anno che non è in corso (decisione 1117) le prime due non suggeriscono «Ricalcola» e l'approvazione, che il server
 * rifiuta: dicono perché il piano non si cambia e che cosa resta (la (n) della prova insieme della 1.13.0-beta.2).
 */
const schedaDegliIncassi = {
    title: 'Stato Incassi',
    description: 'Monitora costantemente il saldo netto. Le rate emesse si incassano da «Incassi», nei movimenti.',
    icon: PieChart,
    colorVariant: 'amber' as const,
    // La voce del menu dei movimenti dove si registrano gli incassi delle rate (Coda 464): il registro di contabilità ha solo l'elenco e la stampa.
    link: { label: 'Vai agli incassi rate', href: generatePath('gestionale/:condominio/movimenti-rate', { condominio: props.condominio.id }) }
};
// Calcolate a ogni pagina: dopo «Ridividi e porta nel …» o «Cambia» la pagina resta la stessa e l'anno del piano cambia.
const pageGuides = computed(() => props.piano_dell_anno_fermo ? [
  { title: 'Il suo anno', description: props.piano_dell_anno_fermo, icon: Lock, colorVariant: 'slate' as const },
  {
    title: 'Che cosa resta',
    description: props.piano_dell_anno_fermo.includes('terminato')
      ? 'Gli incassi, le emissioni delle rate, i solleciti e gli accordi di rientro, che recuperano le rate non pagate. «Ricalcola», lo stato e l\'eliminazione no.'
      : 'Niente si cambia più: lo stato, i capitoli e le rate restano come sono.',
    icon: ShieldCheck,
    colorVariant: 'emerald' as const,
  },
  schedaDegliIncassi,
] : [
  {
    title: 'Verifica Dati',
    description: 'Controlla che i capitoli di spesa siano allineati ai preventivi prima di procedere. Se noti discrepanze, usa la funzione "Ricalcola".',
    icon: CalendarDays,
    colorVariant: 'blue' as const
  },
  {
    title: 'Approvazione',
    description: 'Passa il piano in stato Approvato registrando i dati della delibera. Questa operazione "congela" le quote e ti permette di emettere le rate in contabilità.',
    icon: ShieldCheck,
    colorVariant: 'emerald' as const
  },
  schedaDegliIncassi,
]);

const showGuideDettaglio = ref(false);
const textGuidesList = [
  { id: 'dettaglio', title: 'Guida: dettaglio piano rate' },
];
const openGuide = (id: string) => {
  if (id === 'dettaglio') showGuideDettaglio.value = true;
};

interface DettaglioStats {
    spesa: number;
    saldo: number;
    totale_debiti: number;
    totale_crediti: number;
    saldo_netto: number;
    hasDebito: boolean;
    hasCredito: boolean;
}

const getRateStats = (dettaglioQuote: any[]): DettaglioStats => {
    if (!dettaglioQuote || !Array.isArray(dettaglioQuote)) {
        return { spesa: 0, saldo: 0, totale_debiti: 0, totale_crediti: 0, saldo_netto: 0, hasDebito: false, hasCredito: false };
    }
    return dettaglioQuote.reduce((acc: DettaglioStats, q: any) => {
        const s = q.componente_saldo || 0;
        const spesa = q.componente_spesa || 0;
        acc.spesa += spesa;
        acc.saldo += s;
        acc.totale_debiti += (s > 0 ? s : 0);
        acc.totale_crediti += (s < 0 ? s : 0);
        acc.saldo_netto += s;
        if (s > 0) acc.hasDebito = true;
        if (s < 0) acc.hasCredito = true;
        return acc;
    }, { spesa: 0, saldo: 0, totale_debiti: 0, totale_crediti: 0, saldo_netto: 0, hasDebito: false, hasCredito: false });
};

const executePublishSilent = () => {
    router.post(route(generateRoute('gestionale.piani-rate.publish-silent'), {
        condominio: props.condominio.id,
        esercizio: props.esercizio.id,
        pianoRate: props.pianoRate.id
    }), {}, {
        preserveScroll: true,
        onSuccess: () => {
            // La frase è quella del server: con «I condòmini vedono la loro posizione» spento dice che si vede la scadenza, non l'importo (Coda 1302).
            const esito = (page.props.flash as any)?.message;
            if (esito?.type === 'error') {
                showFeedback('Pubblicazione non riuscita', esito.message, true);
                return;
            }
            if (esito?.type === 'warning') {
                showFeedback('Nessuna rata da pubblicare', esito.message, false, true);
                return;
            }
            showFeedback('Pubblicazione completata', esito?.message ?? 'Le rate sono ora visibili ai condòmini nel portale.', false);
        }
    });
};

// «Tutto il piano» o «Solo quanto resta» (Coda 1126, decisione 1598): di serie, all'apertura della pagina, le rate come sono nel piano.
const importiScadenziario = ref<'tutto' | 'resta'>('tutto');
// Il clic sull'interruttore sceglie e lascia il menu aperto: la stampa parte dal clic su una delle tre forme.
const scegliImportiScadenziario = (evento: Event) => evento.preventDefault();

const printScadenziario = (modalita: 'anagrafica' | 'immobile' | 'entrambi') => {
    const url = route('admin.gestionale.esercizi.piani-rate.print-scadenziario', {
        condominio: props.condominio.id,
        esercizio: props.esercizio.id,
        pianoRate: props.pianoRate.id
    }) + '?modalita=' + modalita + (importiScadenziario.value === 'resta' ? '&importi=resta' : '');
    window.open(url, '_blank');
}

const printRipartoTabelle = () => {
    const url = route('admin.gestionale.esercizi.piani-rate.print-riparto-tabelle', {
        condominio: props.condominio.id,
        esercizio: props.esercizio.id,
        pianoRate: props.pianoRate.id
    });
    window.open(url, '_blank');
}

const printRipartoCapitoli = () => {
    const url = route('admin.gestionale.esercizi.piani-rate.print-riparto-capitoli', {
        condominio: props.condominio.id,
        esercizio: props.esercizio.id,
        pianoRate: props.pianoRate.id
    });
    window.open(url, '_blank');
}

</script>

<template>   

  <Head title="Dettaglio piano rate" />

  <GestionaleLayout>
    <div class="px-6 py-8 space-y-3">
      
      <PageHeaderGuide
        :storia="{ tipo: 'piano_rate', id: props.pianoRate.id }"
        :page-title="`${props.pianoRate.nome}`"
        page-subtitle="Situazione aggiornata delle rate e dei pagamenti."
        :guides="pageGuides"
        :breadcrumbs="breadcrumbs"
        :condominio="props.condominio"
        :esercizio="props.esercizio"
        :backUrl="route(generateRoute('gestionale.esercizi.piani-rate.index'), { condominio: props.condominio.id, esercizio: props.esercizio.id })"
        backText="Torna alla lista"
        una-fila
        una-fila-sempre
        una-fila-col-percorso
        esercizio-breve
        :text-guides="textGuidesList"
        @open-text-guide="openGuide"
      >
      </PageHeaderGuide>

      <!-- Il ritorno dopo l'apertura «Apri il 2027»: la riga verde del riquadro comune (il flash `esercizio_aperto`). -->
      <RifiutoEsercizioDaAprire :condominio-id="props.condominio.id" />

      <p v-if="distribuzionePreventivo" class="mt-2 text-sm text-muted-foreground" data-testid="distribuzione-preventivo">
        Distribuzione del preventivo: <strong class="tabular-nums">{{ distribuzionePreventivo }}</strong>
        <span v-if="pianoRate.regole_rate.modalita === 'importi'">, in proporzione se il preventivo cambia</span>
      </p>
      <!-- Le due regole dei saldi degli anni prima (PR 86, Coda 782), con i nomi dei due menu del nuovo piano: dopo la creazione la scheda le dice. -->
      <p v-if="pianoRate.regole_pregresso" class="mt-1 text-sm text-muted-foreground" data-testid="regole-pregresso">
        Distribuzione dei saldi pregressi: <strong>{{ pianoRate.regole_pregresso }}</strong>
      </p>

      <div class="w-full">
        <section class="w-full space-y-6">



          <div v-if="flashMessage" class="animate-in fade-in slide-in-from-top-4 duration-300">
              <Alert :message="flashMessage.message" :type="flashMessage.type" />
          </div>

          <!-- L'esercizio del piano: «Cambia» per un piano nato nell'esercizio sbagliato, senza rate emesse né incassi; per gli altri la riga dice perché. -->
          <div v-if="cambio_esercizio?.attuale" class="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-lg border border-slate-200 bg-white px-4 py-3 text-sm text-slate-600 shadow-sm dark:border-slate-800 dark:bg-slate-950 dark:text-slate-400" data-testid="riga-esercizio">
              <span class="flex items-center gap-2"><CalendarDays class="h-4 w-4 text-slate-400" />Esercizio del piano: <span class="font-medium text-slate-900 dark:text-slate-100">{{ cambio_esercizio.attuale.nome }}</span></span>
              <template v-if="!cambio_esercizio.fermo && cambio_esercizio.scelte.length && !cambioEsercizioAperto">
                  <button type="button" class="font-medium text-blue-600 hover:underline dark:text-blue-400" @click="cambioEsercizioAperto = true">Cambia</button>
              </template>
              <span v-else-if="cambio_esercizio.fermo" class="w-full pl-6 text-xs text-slate-500 dark:text-slate-400">{{ cambio_esercizio.fermo }}</span>
              <div v-if="cambioEsercizioAperto" class="flex w-full flex-wrap items-center gap-2 sm:w-auto">
                  <v-select
                      :options="cambio_esercizio.scelte"
                      label="nome"
                      class="w-56 bg-white text-sm dark:bg-slate-950"
                      v-model="esercizioScelto"
                      :reduce="(e: { id: number }) => e.id"
                      :selectable="(e: { perche?: string | null }) => !e.perche"
                      :clearable="false"
                      placeholder="Scegli l'esercizio..."
                  />
                  <Button size="sm" :disabled="esercizioScelto === null || cambioEsercizioInCorso" @click="spostaInUnAltroEsercizio">Sposta il piano</Button>
                  <Button size="sm" variant="ghost" @click="cambioEsercizioAperto = false">Annulla</Button>
                  <!-- Gli esercizi dove il piano chiederebbe una voce oltre il tetto: il menu non li fa scegliere, e qui c'è il perché. -->
                  <ul v-if="cambio_esercizio.scelte.some((e) => e.perche)" class="w-full space-y-1 text-xs" data-testid="esercizi-non-scelti">
                      <li v-for="e in cambio_esercizio.scelte.filter((x) => x.perche)" :key="e.id">«{{ e.nome }}» non si può scegliere: {{ e.perche }}</li>
                  </ul>
              </div>
          </div>

          <!-- «Ridividi con il preventivo del nuovo anno» (Coda 1009): il riquadro compare solo se il piano ha qualcosa da ridividere; il gesto cambia l'esercizio e ricalcola. -->
          <RiquadroRidivisione v-if="ridivisione" :ridivisione="ridivisione" :euro="euro"
              :ridividi-href="route(generateRoute('gestionale.esercizi.piani-rate.ridividi'), { condominio: condominio.id, esercizio: esercizio.id, pianoRate: pianoRate.id })" />

          <!-- Il piano degli addebiti a singole persone: una rata per addebito, registrato e annullato dall'estratto conto della persona. -->
          <div v-if="degli_addebiti" data-riquadro="piano-degli-addebiti"
               class="rounded-md border border-slate-200 bg-slate-50 dark:border-slate-700 dark:bg-slate-900/30 px-4 py-3 text-sm text-slate-700 dark:text-slate-300">
              {{ degli_addebiti.frase }}
          </div>

          <ScopertoWarning
              v-if="scopertiWarning"
              :scoperti="scopertiWarning"
              :processing="isProcessingRecalculate"
              @procedi="handleProcedi"
              class="mb-4"
          />
          <DestinatariWarning
              v-if="destinatariWarning"
              :destinatari="destinatariWarning"
              :processing="isProcessingRecalculate"
              piano-esistente
              @procedi="handleProcediDestinatari"
              class="mb-4"
          />

          
          <div
              v-if="avviso_spesa_negativa"
              role="alert"
              class="rounded-md border border-red-200 bg-red-50 p-4 text-sm text-red-800 shadow-sm dark:border-red-900/60 dark:bg-red-950/40 dark:text-red-300"
          >
              <div class="flex gap-3">
                  <AlertTriangle class="mt-0.5 h-5 w-5 shrink-0 text-red-600 dark:text-red-400" aria-hidden="true" />
                  <div class="space-y-2">
                      <p class="font-semibold">{{ avviso_spesa_negativa.titolo }}</p>
                      <ul v-if="avviso_spesa_negativa.voci.length > 1" class="list-disc space-y-0.5 pl-4">
                          <li v-for="(voce, i) in avviso_spesa_negativa.voci" :key="i">{{ voce }}</li>
                      </ul>
                      <p v-else>{{ avviso_spesa_negativa.voci[0] }}</p>
                      <p>{{ avviso_spesa_negativa.situazione }}</p>
                      <div v-if="avviso_spesa_negativa.strade.length">
                          <p class="font-medium">Le strade possibili:</p>
                          <ul class="mt-0.5 list-disc space-y-0.5 pl-4">
                              <li v-for="(strada, i) in avviso_spesa_negativa.strade" :key="i">{{ strada }}</li>
                          </ul>
                      </div>
                  </div>
              </div>
          </div>

          <div
              v-if="avviso_righe_sovrapposte"
              role="alert"
              class="rounded-md border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 shadow-sm dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200"
          >
              <div class="flex gap-3">
                  <AlertTriangle class="mt-0.5 h-5 w-5 shrink-0 text-amber-600 dark:text-amber-400" aria-hidden="true" />
                  <div class="space-y-2">
                      <p class="font-semibold">{{ avviso_righe_sovrapposte.titolo }}</p>
                      <ul v-if="avviso_righe_sovrapposte.voci.length > 1" class="list-disc space-y-0.5 pl-4">
                          <li v-for="(voce, i) in avviso_righe_sovrapposte.voci" :key="i">{{ voce }}</li>
                      </ul>
                      <p v-else>{{ avviso_righe_sovrapposte.voci[0] }}</p>
                      <p>{{ avviso_righe_sovrapposte.situazione }}</p>
                      <div v-if="avviso_righe_sovrapposte.strade.length">
                          <p class="font-medium">Come uscirne:</p>
                          <ul class="mt-0.5 list-disc space-y-0.5 pl-4">
                              <li v-for="(strada, i) in avviso_righe_sovrapposte.strade" :key="i">{{ strada }}</li>
                          </ul>
                      </div>
                  </div>
              </div>
          </div>

          <!-- L'unità in usufrutto con le voci dell'ordinaria sul «Proprietario»: una riga informativa per unità, senza pulsanti né blocco. -->
          <div v-if="usufrutti_con_l_ordinaria_al_nudo?.length" class="space-y-2" data-testid="usufrutti-ordinaria-al-nudo">
              <div
                  v-for="riga in usufrutti_con_l_ordinaria_al_nudo"
                  :key="riga.immobile_id"
                  class="flex gap-3 rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200"
              >
                  <Info class="mt-0.5 h-4 w-4 shrink-0 text-amber-600 dark:text-amber-400" aria-hidden="true" />
                  <p>{{ riga.frase }}</p>
              </div>
          </div>

          <!--
            Coda 414: il riquadro dice la cifra e l'unità delle quote registrate alla generazione (`pianoRate.quote_non_assegnate`), non solo la
            motivazione. D143: le strade sono quelle che esistono — annullare le emissioni (prima gli incassi), sistemare la causa, «Ricalcola» — e, per
            la quota di un'unità, l'addebito a una persona dalla riga dell'unità (la quota senza unità non si addebita a nessuno): niente «addebito manuale»,
            niente «conguaglio di fine anno».
          -->
          <div
              v-if="mostraRiquadroQuote"
              data-riquadro="quote-non-assegnate"
              class="rounded-md border border-slate-200 bg-slate-50 dark:border-slate-700
                     dark:bg-slate-900/30 px-4 py-3 text-xs text-slate-600 dark:text-slate-400"
          >
              <template v-if="quoteConCifra.length">
                  <span class="font-medium">Questo piano rate contiene quote non assegnate: {{ euro(nonAssegnatoConSegno) }}.</span>
                  <span class="block mt-0.5">Le rate le hanno lasciate fuori: {{ fraseLasciateFuori }}.</span>
              </template>
              <span v-else-if="quoteSenzaMillesimo.length" class="font-medium">
                  Nessuna quota è rimasta senza destinatario, ma {{ fraseUnitaSenzaMillesimo(quoteSenzaMillesimo) }} l'hanno pagata le altre.
              </span>
              <span v-else-if="notaSenzaElenco && !isDisallineato" class="font-medium">Questo piano rate aveva quote non assegnate.</span>
              <span v-else class="font-medium">Questo piano rate contiene quote non assegnate.</span>
              <!-- Coda 433: un gruppo per causa («Nessun proprietario — 6 unità»), una riga per unità e voce, le prime cinque e «Mostra tutte (N)». -->
              <div v-if="gruppiDelRiquadro.length" class="mt-1 space-y-1.5 break-words">
                  <div v-for="g in gruppiDelRiquadro" :key="g.chiave" data-gruppo>
                      <p class="font-medium">{{ g.intestazione }}</p>
                      <ul class="mt-0.5 list-disc space-y-0.5 pl-4">
                          <li v-for="r in righeVisibili(g)" :key="r.chiave"><strong>{{ r.nome }}</strong>{{ r.resto }}</li>
                      </ul>
                      <button v-if="g.righe.length > RIGHE_VISIBILI && !gruppiAperti[g.chiave]" type="button" @click="gruppiAperti[g.chiave] = true"
                              class="inline-flex min-h-[32px] items-center text-xs font-medium text-indigo-600 hover:text-indigo-800 dark:text-indigo-400 dark:hover:text-indigo-300">
                          {{ g.mostraTutte }}
                      </button>
                  </div>
              </div>
              <!-- Le quote di un'unità si addebitano a una persona: una riga per unità, la finestra con una riga per voce. -->
              <div v-if="daAddebitare.length" class="mt-2 space-y-1" data-riquadro="da-addebitare">
                  <p class="font-medium">Da addebitare a una persona:</p>
                  <div v-for="u in daAddebitare" :key="u.immobile_id" class="flex flex-wrap items-center gap-2" data-unita-da-addebitare>
                      <span><strong>{{ u.nome }}</strong>: <template v-if="u.resta > 0">restano {{ euro(u.resta) }}</template><template v-else>tutto addebitato</template><template v-if="u.addebitato > 0"> (già addebitati {{ euro(u.addebitato) }})</template></span>
                      <button v-if="u.resta > 0" type="button" @click="apriAddebito(u)" data-addebita
                              class="inline-flex min-h-[32px] items-center text-xs font-medium text-indigo-600 hover:text-indigo-800 dark:text-indigo-400 dark:hover:text-indigo-300">
                          Addebita a una persona
                      </button>
                  </div>
              </div>
              <span v-if="pianoRate.nota_scoperti" class="block mt-1">Motivazione registrata: "{{ pianoRate.nota_scoperti }}"</span>
              <span v-if="notaSenzaElenco && isDisallineato" class="block mt-1">
                  La cifra e le unità non sono registrate: il piano è stato accettato prima che il programma le salvasse, e il riquadro
                  «Copertura spese» lo dice disallineato. «Ricalcola» non assegna queste quote a nessuno: se qualcosa resta senza destinatario
                  chiede di nuovo la presa d'atto, e questa volta registra cifra e unità.
              </span>
              <!-- La nota di una generazione di prima dell'aggiornamento, su un piano che oggi mette in rata tutto: la quota non c'è più. -->
              <span v-else-if="notaSenzaElenco" class="block mt-1">
                  La motivazione è di una generazione di prima di questo aggiornamento: oggi le rate mettono in conto tutto quello che il piano
                  chiede. Il riquadro si spegne al prossimo <strong>Ricalcola</strong>, se il piano si ricalcola ancora.
              </span>
              <template v-if="haQualcosaDaSistemare">
              <span v-if="!isRecalculateBlocked" class="block mt-1 text-blue-600 dark:text-blue-400">
                  → {{ rimedioImperativo }}, poi usa il tasto <strong>Ricalcola</strong> per includere la quota nel piano.
              </span>
              <span v-else-if="props.ratePure?.some(r => r.is_emessa)" class="block mt-1 text-amber-600 dark:text-amber-500">
                  → Le rate sono già emesse. Per includere la quota bisogna riaprire il piano con i passi elencati sul pulsante <strong>Ricalcola</strong>
                  (annullare le emissioni, e prima stornare gli incassi se ce ne sono), poi {{ rimedioInfinito }} e premere <strong>Ricalcola</strong>.
                  <template v-if="daAddebitare.length">Oppure addebita la quota di un'unità a una persona, dalla sua riga qui sopra.</template>
              </span>
              <!-- Fermo senza emissioni (un incasso, il conguaglio di un passaggio): «le rate sono già emesse» sarebbe falso. -->
              <span v-else class="block mt-1 text-amber-600 dark:text-amber-500">
                  → Il piano non si ricalcola più: il motivo e come riaprirlo sono sul pulsante <strong>Ricalcola</strong>. Finché resta così, la quota
                  non è addebitata a nessuno<template v-if="daAddebitare.length">: quella di un'unità puoi addebitarla a una persona, dalla sua riga qui sopra</template>.
              </span>
              </template>
          </div>

          <div v-if="!switchState && !degli_addebiti" class="rounded-md bg-amber-50 p-4 border border-amber-200 shadow-sm animate-in fade-in slide-in-from-top-2 duration-300 dark:bg-amber-950/40 dark:border-amber-800">
            <div class="flex">
              <div class="flex-shrink-0">
                <AlertTriangle class="h-5 w-5 text-amber-600 dark:text-amber-400" aria-hidden="true" />
              </div>
              <div class="ml-3 flex-1 md:flex md:justify-between">
                <p class="text-sm text-amber-800 dark:text-amber-300">
                  <!-- Revisione della Fase 2 della .42: un piano in bozza può essere fermo (un incasso, il conguaglio di un passaggio). -->
                  <template v-if="!fermo_del_piano"><strong>Stato Bozza:</strong> Il piano è modificabile e nessuna rata è ancora a giornale.</template>
                  <template v-else><strong>Stato Bozza:</strong> Nessuna rata è ancora a giornale, ma il piano non si ricalcola più: il motivo e come riaprirlo sono sul pulsante <strong>Ricalcola</strong>.</template>
                  {{ ' ' }}<span class="block sm:inline mt-1 sm:mt-0">Controlla i dati, poi passa allo stato <strong>Approvato</strong> per registrare la delibera ed emettere le rate.</span>
                </p>
              </div>
            </div>
          </div>

          <!-- La testa del piano straordinario: il fondo speciale dei lavori (decisione 622 (2)) e i lavori urgenti con il loro giorno (Coda 688). -->
          <TestaDelPianoStraordinario v-if="props.fondo_speciale || props.urgenza_del_piano" :fondo="props.fondo_speciale" :urgenza="props.urgenza_del_piano" />

          <!--
            La delibera del piano (§1.4 del progetto delle assemblee, R1; scena 3 della bozza approvata con la decisione 502): quella collegata con «Apri
            l'assemblea» e «Cambia»; sul piano emesso con una data diversa la differenza, che non cambia da sola, con «Scrivi una nota»; la data scritta a mano
            con «Collega la delibera»; il piano d'urgenza «Riferito all'assemblea»; «Da portare in assemblea» per il piano in bozza o d'urgenza.
          -->
          <!-- Gli esiti delle delibere sul piano: «Respinto dall'assemblea …», «Rinviato …», i segni; con «Apri l'assemblea». -->
          <EsitiDellaScheda :condominio-id="props.condominio.id" tipo="piano_rate" :id="props.pianoRate.id" />
          <section v-if="deliberaDelPiano?.vede && !degli_addebiti" class="rounded-xl border border-slate-200 bg-white px-4 py-3.5 dark:border-slate-800 dark:bg-slate-950"
            data-testid="delibera-del-piano">
            <template v-if="isUrgenza">
              <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                  <h3 class="flex items-center gap-1.5 text-sm font-semibold text-slate-900 dark:text-white"><Gavel class="h-4 w-4" /> Riferito all'assemblea</h3>
                  <p class="text-xs text-slate-500 dark:text-slate-400">Lavori urgenti (art. 1135 c. 2 c.c.): si riferiscono alla prima assemblea, anche con una comunicazione senza voto.</p>
                </div>
                <div class="flex flex-wrap gap-2">
                  <PulsanteDaPortareInAssemblea v-if="!deliberaDelPiano.riferimento" :condominio-id="props.condominio.id" origine-tipo="piano_rate" :origine-id="props.pianoRate.id" forma="riga" />
                  <button v-if="deliberaDelPiano.gestisce" type="button" class="inline-flex h-8 items-center rounded-md border border-slate-200 bg-white px-3 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200"
                    data-testid="riferito-all-assemblea" @click="apriCollega('riferimento')">{{ deliberaDelPiano.riferimento ? 'Cambia' : 'Riferito all\'assemblea' }}</button>
                </div>
              </div>
              <div v-if="deliberaDelPiano.riferimento" class="mt-2.5 rounded-lg border border-slate-200 p-3 dark:border-slate-700">
                <p class="break-words text-sm font-medium text-slate-900 dark:text-slate-100">{{ deliberaDelPiano.riferimento.testo }}</p>
                <p class="mt-0.5 break-words text-xs text-slate-500 dark:text-slate-400">{{ deliberaDelPiano.riferimento.frase }} · {{ deliberaDelPiano.riferimento.esito_parola.toLowerCase() }}</p>
                <Link :href="indirizzoDellAssemblea(deliberaDelPiano.riferimento)" class="mt-2 inline-flex h-8 items-center rounded-md border border-slate-200 px-3 text-xs font-medium dark:border-slate-700">Apri l'assemblea</Link>
              </div>
              <p v-else class="mt-2 text-sm text-amber-800 dark:text-amber-300" data-testid="da-riferire">Da riferire alla prima assemblea di {{ props.condominio.nome }}.</p>
            </template>

            <template v-else>
              <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                  <h3 class="flex items-center gap-1.5 text-sm font-semibold text-slate-900 dark:text-white"><Gavel class="h-4 w-4" /> La delibera</h3>
                  <p class="text-xs text-slate-500 dark:text-slate-400">La delibera dell'assemblea che approva questo piano. Il giorno della riunione decide chi paga.</p>
                </div>
                <div class="flex flex-wrap gap-2">
                  <PulsanteDaPortareInAssemblea v-if="!deliberaDelPiano.delibera && !switchState" :condominio-id="props.condominio.id" origine-tipo="piano_rate" :origine-id="props.pianoRate.id" forma="riga" />
                  <button v-if="deliberaDelPiano.gestisce && (switchState || deliberaDelPiano.delibera)" type="button"
                    class="inline-flex h-8 items-center rounded-md border border-slate-200 bg-white px-3 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200"
                    data-testid="collega-delibera" @click="apriCollega('delibera')">{{ deliberaDelPiano.delibera ? 'Cambia' : 'Collega la delibera' }}</button>
                </div>
              </div>
              <div v-if="deliberaDelPiano.delibera" class="mt-2.5 rounded-lg border border-slate-200 p-3 dark:border-slate-700" data-testid="delibera-collegata">
                <p class="break-words text-sm font-medium text-slate-900 dark:text-slate-100">{{ deliberaDelPiano.delibera.testo }}</p>
                <p class="mt-0.5 break-words text-xs text-slate-500 dark:text-slate-400">{{ deliberaDelPiano.delibera.frase }} · {{ deliberaDelPiano.delibera.esito_parola.toLowerCase() }}</p>
                <p v-if="deliberaDelPiano.delibera.revocata" class="mt-1 text-xs text-rose-700 dark:text-rose-300">{{ deliberaDelPiano.delibera.revocata }}</p>
                <p v-if="deliberaDelPiano.delibera.nota" class="mt-1 break-words text-xs text-slate-600 dark:text-slate-300">La nota: {{ deliberaDelPiano.delibera.nota }}</p>
                <div class="mt-2 flex flex-wrap gap-2">
                  <Link :href="indirizzoDellAssemblea(deliberaDelPiano.delibera)" class="inline-flex h-8 items-center rounded-md border border-slate-200 px-3 text-xs font-medium dark:border-slate-700">Apri l'assemblea</Link>
                </div>
              </div>
              <!-- Piano già emesso, data diversa (scena 3): la data non cambia da sola; la differenza resta segnata. -->
              <div v-if="deliberaDelPiano.differenza" class="mt-2.5 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200"
                data-testid="differenza-delibera">
                <p class="font-medium">{{ deliberaDelPiano.differenza }}.</p>
                <p v-if="deliberaDelPiano.emesso" class="mt-0.5 text-xs">Il piano è emesso: la data non cambia da sola, perché le rate sono state calcolate con quella del piano. La differenza resta segnata qui.</p>
                <p class="mt-1 text-xs">Se va corretta, si segue la strada che il programma ha già per un piano emesso; altrimenti si lascia la data del piano e si scrive perché nella nota.</p>
                <div class="mt-2 flex flex-wrap gap-2">
                  <Link v-if="deliberaDelPiano.delibera" :href="indirizzoDellAssemblea(deliberaDelPiano.delibera)" class="inline-flex h-8 items-center rounded-md border border-amber-300 bg-white px-3 text-xs font-medium text-amber-900 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-200">Apri l'assemblea</Link>
                  <button v-if="deliberaDelPiano.gestisce" type="button" class="inline-flex h-8 items-center rounded-md border border-amber-300 bg-white px-3 text-xs font-medium text-amber-900 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-200"
                    data-testid="scrivi-una-nota" @click="apriCollega('delibera', true)">Scrivi una nota</button>
                </div>
              </div>
              <p v-if="!deliberaDelPiano.delibera && props.pianoRate.data_delibera_assemblea" class="mt-2 text-sm text-slate-700 dark:text-slate-300" data-testid="scritta-a-mano">
                Scritta a mano: delibera del {{ toItalian(props.pianoRate.data_delibera_assemblea) }}{{ props.pianoRate.numero_verbale ? `, verbale n. ${props.pianoRate.numero_verbale}` : '' }}.
                <span class="text-xs text-slate-500 dark:text-slate-400">Con «Collega la delibera» la scegli fra quelle dell'assemblea, o la registri a mano.</span>
              </p>
              <p v-else-if="!deliberaDelPiano.delibera" class="mt-2 text-sm text-slate-600 dark:text-slate-300" data-testid="nessuna-delibera">
                Nessuna delibera ancora: la scegli quando approvi il piano. Se l'assemblea deve ancora decidere, portalo alla prossima.
              </p>
            </template>
          </section>

          <!-- Il piano deve seguire un passaggio di proprietà: la frase che i rifiuti dell'incasso e del rimborso già dicono, e lo storico dell'unità. -->
          <section v-if="passaggio_da_seguire" class="rounded-xl border border-amber-200 bg-white px-4 py-3.5 dark:border-amber-900/60 dark:bg-slate-950" data-testid="passaggio-da-seguire">
            <h3 class="flex items-center gap-1.5 text-sm font-semibold text-amber-800 dark:text-amber-300"><AlertTriangle class="h-4 w-4" /> Il piano deve seguire un passaggio di proprietà</h3>
            <p class="mt-1 text-sm text-slate-700 dark:text-slate-300">{{ passaggio_da_seguire.frase }}</p>
            <div v-if="passaggio_da_seguire.unita.length" class="mt-2 flex flex-wrap gap-2">
              <Link v-for="u in passaggio_da_seguire.unita" :key="u.id"
                :href="route(generateRoute('gestionale.immobili.anagrafiche.index'), { condominio: props.condominio.id, immobile: u.id })"
                class="inline-flex h-8 items-center rounded-md border border-slate-200 bg-white px-3 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200">Storico di {{ u.nome }}</Link>
            </div>
          </section>

          <!-- Un capitolo chiesto dai piani dell'esercizio più di quanto vale (i piani di prima del tetto sul capitolo intero). In sola lettura. -->
          <section v-for="cap in (capitoli_oltre_il_valore ?? [])" :key="`cap-${cap.capitolo}`"
            class="rounded-xl border border-amber-200 bg-white px-4 py-3.5 dark:border-amber-900/60 dark:bg-slate-950" data-testid="capitolo-oltre-il-valore">
            <h3 class="flex items-center gap-1.5 text-sm font-semibold text-amber-800 dark:text-amber-300"><AlertTriangle class="h-4 w-4" /> Il capitolo «{{ cap.capitolo }}» è chiesto più di quanto vale</h3>
            <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">Vale {{ euro(cap.vale) }}: {{ cap.piani.length > 1 ? 'i piani di questo esercizio ne chiedono' : 'questo piano ne chiede' }} {{ euro(cap.chiesto) }}. Il programma non cambia niente: correggi tu il piano che serve.</p>
            <div class="mt-2 overflow-x-auto">
              <table class="w-full text-sm">
                <thead>
                  <tr class="border-b border-slate-200 text-left text-xs uppercase tracking-wide text-slate-500 dark:border-slate-800 dark:text-slate-400">
                    <th class="py-1.5 pr-3 font-medium">Piano</th><th class="py-1.5 pr-3 font-medium">Stato</th><th class="py-1.5 text-right font-medium">Chiede</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="p in cap.piani" :key="p.nome" class="border-b border-slate-100 last:border-0 dark:border-slate-900">
                    <td class="py-1.5 pr-3 text-slate-800 dark:text-slate-200">{{ p.nome }}<span v-if="p.questo" class="text-xs text-slate-500 dark:text-slate-400"> (questo piano)</span></td>
                    <td class="py-1.5 pr-3"><span class="rounded-md px-1.5 py-0.5 text-xs font-medium"
                      :class="p.stato === 'Approvato' ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300' : 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300'">{{ p.stato }}</span></td>
                    <td class="py-1.5 text-right tabular-nums text-slate-800 dark:text-slate-200">{{ euro(p.chiede) }}</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </section>

          <!-- Il già versato tolto due volte (i piani generati prima che il motore togliesse solo quello che resta). «Ricalcola» solo in bozza. -->
          <section v-for="v in (gia_versato_tolto_piu_volte?.voci ?? [])" :key="`gv-${v.voce}`"
            class="rounded-xl border border-amber-200 bg-white px-4 py-3.5 dark:border-amber-900/60 dark:bg-slate-950" data-testid="gia-versato-tolto-due-volte">
            <div class="flex flex-wrap items-start justify-between gap-3">
              <div class="min-w-0">
                <h3 class="flex items-center gap-1.5 text-sm font-semibold text-amber-800 dark:text-amber-300"><AlertTriangle class="h-4 w-4" /> Il già versato è stato tolto due volte</h3>
                <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">«{{ v.voce }}»: {{ v.persone.map((p) => `${euro(p.importo)} di ${p.nome}`).join(', ') }} non li chiede nessun piano.
                  <template v-if="gia_versato_tolto_piu_volte?.stato === 'bozza'">Ricalcola il piano in bozza; se le rate sono emesse, prima annulla le emissioni.</template>
                  <template v-else-if="gia_versato_tolto_piu_volte?.stato === 'emesso'">Le rate sono emesse: prima annulla le emissioni, poi ricalcola il piano.</template>
                  <template v-else>Il piano ha degli incassi: gli incassi non si toccano; la differenza si chiede con un addebito.</template>
                </p>
              </div>
              <button v-if="gia_versato_tolto_piu_volte?.stato === 'bozza'" type="button" data-testid="ricalcola-gia-versato"
                class="inline-flex h-8 items-center rounded-md border border-slate-200 bg-white px-3 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200"
                @click="confirmRecalculate">Ricalcola</button>
            </div>
            <div class="mt-2 overflow-x-auto">
              <table class="w-full text-sm">
                <thead>
                  <tr class="border-b border-slate-200 text-left text-xs uppercase tracking-wide text-slate-500 dark:border-slate-800 dark:text-slate-400">
                    <th class="py-1.5 pr-3 font-medium">Piano</th><th class="py-1.5 pr-3 font-medium">Già versato tolto</th><th class="py-1.5 text-right font-medium">Dopo il ricalcolo</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="p in v.piani" :key="p.id" class="border-b border-slate-100 last:border-0 dark:border-slate-900">
                    <td class="py-1.5 pr-3 text-slate-800 dark:text-slate-200">{{ p.nome }}<span v-if="p.questo" class="text-xs text-slate-500 dark:text-slate-400"> (questo piano)</span></td>
                    <td class="py-1.5 pr-3 tabular-nums text-slate-700 dark:text-slate-300">{{ euro(p.tolto) }}</td>
                    <td class="py-1.5 text-right tabular-nums font-medium text-slate-900 dark:text-slate-100">{{ euro(p.dopo) }}</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </section>

          <Dialog v-model:open="finestraCollega">
            <DialogContent class="max-h-[100dvh] overflow-y-auto sm:max-w-[560px]" data-testid="finestra-collega-delibera" @open-auto-focus.prevent>
              <DialogHeader>
                <DialogTitle>{{ ruoloCollega === 'riferimento' ? 'Riferito all\'assemblea' : 'La delibera del piano' }}</DialogTitle>
                <DialogDescription>
                  {{ ruoloCollega === 'riferimento'
                    ? 'La delibera, o la comunicazione senza voto, della prima assemblea che ha parlato di questi lavori urgenti.'
                    : (deliberaDelPiano?.emesso ? 'Il piano è emesso: la delibera si collega e la data del piano non cambia da sola.' : 'La data della delibera entra nel piano.') }}
                </DialogDescription>
              </DialogHeader>
              <div class="space-y-3">
                <ScegliLaDelibera v-model="deliberaCollega" :condominio-id="props.condominio.id" :condominio-nome="props.condominio.nome" :ruolo="ruoloCollega"
                  oggetto-tipo="piano_rate" :oggetto-id="props.pianoRate.id" per-questo="questo piano" />
                <label class="block">
                  <span class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-400">Una nota (facoltativa)</span>
                  <Input v-model="notaCollega" type="text" placeholder="Per esempio: il piano tiene la data del verbale di carta" />
                </label>
                <p v-if="erroreCollega" class="text-sm text-rose-700 dark:text-rose-400">{{ erroreCollega }}</p>
              </div>
              <DialogFooter class="gap-2">
                <Button variant="outline" @click="finestraCollega = false">Annulla</Button>
                <Button :disabled="!deliberaCollega || inCollegamento" data-testid="conferma-collega" @click="collega">{{ inCollegamento ? 'Un momento…' : 'Salva' }}</Button>
              </DialogFooter>
            </DialogContent>
          </Dialog>

          <Tabs v-model="tab" class="space-y-6">

            <!-- ============================================================ -->
            <!-- ACTION BAR UNIFICATA                                         -->
            <!-- ============================================================ -->
            <div class="flex flex-col sm:flex-row items-start sm:items-center gap-2 p-2 bg-gray-50/50 border rounded-lg w-full dark:bg-neutral-900/50">

                <!-- TAB: Per anagrafica / Per immobile -->
                <TabsList class="grid w-full sm:w-[280px] grid-cols-2 bg-muted p-1 rounded-md shrink-0">
                    <TabsTrigger value="anagrafica">Per anagrafica</TabsTrigger>
                    <TabsTrigger value="immobile">Per immobile</TabsTrigger>
                </TabsList>

                <div class="w-px h-5 bg-gray-300 hidden sm:block shrink-0 dark:bg-neutral-700"></div>

                <!-- PULSANTI -->
                <!-- ⚠️ La riga scorre in orizzontale su schermo stretto — sono più pulsanti di quanti
                     ne stiano a 375px — e `.scrollbar-none` nasconde apposta la barra di scorrimento
                     nativa. Senza un indizio visivo, "Sposta spesa" (l'ultimo pulsante) resta
                     raggiungibile solo da chi prova a scorrere per caso: verificato scorrendo a mano
                     su un piano vero, il pulsante c'è ma nessun segnale lo annuncia. La sfumatura
                     sotto è quell'indizio, solo su mobile perché da `sm:` in su la riga sta tutta. -->
                <div v-if="!degli_addebiti" class="relative w-full min-w-0">
                    <div class="flex items-center gap-2 overflow-x-auto w-full scrollbar-none pb-0.5 whitespace-nowrap">

                    <!-- SWITCH APPROVATO/BOZZA -->
                    <TooltipProvider :delay-duration="200">
                        <Tooltip>
                            <TooltipTrigger as-child>
                                <div class="flex items-center space-x-2 px-1 h-8 shrink-0">
                                    <button 
                                        type="button" 
                                        class="relative inline-flex h-6 w-11 shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out focus:outline-none focus:ring-2 focus:ring-emerald-600 focus:ring-offset-2"
                                        :class="[
                                            switchState ? 'bg-emerald-600' : 'bg-gray-200 dark:bg-neutral-700',
                                            (isProcessingStatus || !!piano_dell_anno_fermo || (switchState && props.ratePure.some(r => r.is_emessa))) ? 'opacity-50 cursor-not-allowed' : ''
                                        ]"
                                        :disabled="isProcessingStatus || !!piano_dell_anno_fermo || (switchState && props.ratePure.some(r => r.is_emessa))"
                                        @click="toggleStatoPiano(!switchState)"
                                        role="switch"
                                        :aria-checked="switchState"
                                    >
                                        <span class="sr-only">Cambia stato piano</span>
                                        <span 
                                            aria-hidden="true" 
                                            class="pointer-events-none inline-block h-5 w-5 transform rounded-full bg-white shadow ring-0 transition duration-200 ease-in-out"
                                            :class="switchState ? 'translate-x-5' : 'translate-x-0'"
                                        >
                                            <span class="absolute inset-0 flex h-full w-full items-center justify-center transition-opacity"
                                                :class="switchState ? 'opacity-0 duration-100 ease-out' : 'opacity-100 duration-200 ease-in'"
                                            >
                                                <svg class="h-3 w-3 text-gray-400" fill="none" viewBox="0 0 12 12"><path d="M4 8l2-2m0 0l2-2M6 6L4 4m2 2l2 2" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" /></svg>
                                            </span>
                                            <span class="absolute inset-0 flex h-full w-full items-center justify-center transition-opacity"
                                                :class="switchState ? 'opacity-100 duration-200 ease-in' : 'opacity-0 duration-100 ease-out'"
                                            >
                                                <svg class="h-3 w-3 text-emerald-600" fill="currentColor" viewBox="0 0 12 12"><path d="M3.707 5.293a1 1 0 00-1.414 1.414l1.414-1.414zM5 8l-.707.707a1 1 0 001.414 0L5 8zm4.707-3.293a1 1 0 00-1.414-1.414l1.414 1.414zm-7.414 2l2 2 1.414-1.414-2-2-1.414 1.414zm3.414 2l4-4-1.414-1.414-4 4 1.414 1.414z" /></svg>
                                            </span>
                                        </span>
                                    </button>
                                    <Label 
                                        class="hidden 2xl:inline-block text-sm font-medium whitespace-nowrap cursor-pointer select-none"
                                        :class="{'opacity-50 cursor-not-allowed': isProcessingStatus || !!piano_dell_anno_fermo || (switchState && props.ratePure.some(r => r.is_emessa))}"
                                        @click="!(isProcessingStatus || !!piano_dell_anno_fermo || (switchState && props.ratePure.some(r => r.is_emessa))) && toggleStatoPiano(!switchState)"
                                    >
                                        {{ switchState ? 'Approvato' : 'Bozza' }}
                                    </Label>
                                </div>
                            </TooltipTrigger>
                            <TooltipContent class="w-80 z-50">
                                <!-- La (l) della prova insieme della 1.13.0-beta.2: sul piano di un anno che non è in corso il motivo è l'anno, non le emissioni. -->
                                <div v-if="piano_dell_anno_fermo" class="space-y-1.5" data-testid="interruttore-anno-fermo">
                                    <p class="font-semibold">Lo stato non cambia</p>
                                    <p>{{ piano_dell_anno_fermo }}</p>
                                </div>
                                <div v-else-if="switchState && props.ratePure.some(r => r.is_emessa)" class="space-y-1.5">
                                    <p class="font-semibold">Azione bloccata</p>
                                    <p>Non puoi tornare in stato <strong class="font-semibold">Bozza</strong> perché ci sono rate già emesse in contabilità.</p>
                                    <p class="text-neutral-300">Per sbloccare l'interruttore, annulla prima le emissioni usando il tasto con la freccia circolare nella tabella qui sotto.</p>
                                </div>
                                <div v-else-if="switchState" class="space-y-1.5">
                                    <p class="font-semibold">Stato: Approvato</p>
                                    <p>Il piano rate è protetto da modifiche e la delibera assembleare è stata registrata a sistema.</p>
                                    <p class="text-neutral-300">Puoi procedere con l'emissione delle rate, oppure tornare in Bozza se devi modificare i capitoli (la delibera andrà registrata nuovamente).</p>
                                </div>
                                <div v-else class="space-y-1.5">
                                    <p class="font-semibold">Stato: piano in bozza</p>
                                    <p>Il piano rate è in fase di costruzione. Le rate non sono ancora state generate nel libro giornale.</p>
                                    <p class="text-neutral-300">Clicca l'interruttore per inserire i dati della delibera e passare allo stato approvato.</p>
                                </div>
                            </TooltipContent>
                        </Tooltip>
                    </TooltipProvider>

                    <!-- BADGE DELIBERA -->
                    <TooltipProvider v-if="switchState && props.pianoRate.data_delibera_assemblea">
                        <Tooltip>
                            <TooltipTrigger as-child>
                                <div class="inline-flex items-center gap-2 px-2.5 h-8 bg-emerald-50 border border-emerald-200 text-emerald-700 rounded-md text-[11px] font-medium shadow-sm shrink-0 transition-all duration-300 cursor-help dark:bg-emerald-950/40 dark:border-emerald-800 dark:text-emerald-300">
                                    <Gavel class="w-3.5 h-3.5" />
                                    <span>Delibera <strong>{{ toItalian(props.pianoRate.data_delibera_assemblea) }}</strong></span>
                                </div>
                            </TooltipTrigger>
                            <TooltipContent class="w-80 z-50 space-y-1.5">
                                <p class="font-semibold">Dettagli approvazione</p>
                                <div v-if="props.pianoRate.numero_verbale" class="flex gap-1 border-b border-white/15 pb-1">
                                    <span class="text-neutral-400">N. verbale:</span>
                                    <span class="font-semibold">{{ props.pianoRate.numero_verbale }}</span>
                                </div>
                                <div class="flex gap-1 border-b border-white/15 pb-1">
                                    <span class="text-neutral-400">Data delibera:</span>
                                    <span class="font-semibold">{{ toItalian(props.pianoRate.data_delibera_assemblea) }}</span>
                                </div>
                                <div v-if="props.pianoRate.nota_approvazione">
                                    <span class="block text-neutral-400">Note o riferimenti:</span>
                                    <p class="text-neutral-300">{{ props.pianoRate.nota_approvazione }}</p>
                                </div>
                            </TooltipContent>
                        </Tooltip>
                    </TooltipProvider>

                    <div class="w-px h-5 bg-gray-300 shrink-0 dark:bg-neutral-700"></div>

                    <!-- SELEZIONA TUTTE -->
                    <TooltipProvider v-if="switchState">
                        <Tooltip>
                            <TooltipTrigger as-child>
                                <Button
                                    variant="outline"
                                    class="h-8 px-3 border-emerald-200 text-emerald-700 hover:bg-emerald-50 hover:text-emerald-800 bg-white shrink-0 dark:border-emerald-800 dark:text-emerald-300 dark:hover:bg-emerald-950/40 dark:hover:text-emerald-300 dark:bg-card"
                                    @click="toggleSelectAll(!isAllSelected)"
                                >
                                    <CheckCircle2 v-if="!isAllSelected" class="w-4 h-4 2xl:mr-2" />
                                    <XCircle v-else class="w-4 h-4 2xl:mr-2" />
                                    <span class="hidden 2xl:inline">{{ isAllSelected ? 'Deseleziona' : 'Seleziona tutte' }}</span>
                                </Button>
                            </TooltipTrigger>
                            <TooltipContent class="w-80 z-50 space-y-1.5">
                                <p class="font-semibold">Selezione rate</p>
                                <p v-if="!isAllSelected">Seleziona tutte le <strong class="font-semibold">{{ emettibili.length }}</strong> rate non ancora emesse per procedere all'emissione in blocco.</p>
                                <p v-else>Deseleziona tutte le rate selezionate.</p>
                            </TooltipContent>
                        </Tooltip>
                    </TooltipProvider>

                    <!-- EMETTI -->
                    <TooltipProvider v-if="switchState">
                        <Tooltip>
                            <TooltipTrigger as-child>
                                <span class="inline-block shrink-0" :tabindex="selectedRateIds.length === 0 ? 0 : -1">
                                    <Button 
                                        :disabled="selectedRateIds.length === 0" 
                                        variant="default" 
                                        class="bg-emerald-600 hover:bg-emerald-700 h-8 px-3 border shadow-sm"
                                        :class="{'pointer-events-none': selectedRateIds.length === 0}"
                                        @click="openEmissionModal"
                                    >
                                        <Wallet class="w-4 h-4 2xl:mr-2" />
                                        <span class="hidden 2xl:inline">Emetti ({{ selectedRateIds.length }})</span>
                                        <span class="2xl:hidden text-xs">{{ selectedRateIds.length }}</span>
                                    </Button>
                                </span>
                            </TooltipTrigger>
                            <TooltipContent class="w-80 z-50 space-y-1.5">
                                <p class="font-semibold">Emissione rate</p>
                                <p v-if="selectedRateIds.length === 0">Usa <strong class="font-semibold">Seleziona tutte</strong> o le spunte nella tabella per selezionare le rate da emettere.</p>
                                <p v-else>Stai per emettere <strong class="font-semibold">{{ selectedRateIds.length }}</strong> {{ selectedRateIds.length === 1 ? 'rata' : 'rate' }}. Per le rate che vanno a giornale vengono generate le scritture contabili in prima nota, anche per le quote a credito (la spesa della rata e il credito riportato che la paga); una rata che a giornale non ha niente da portare resta in bozza, e l'esito lo dice, come dice le quote che restano fuori. Una rata emessa ferma il ricalcolo del piano: per ricalcolarlo si annulla l'emissione, dopo aver stornato gli incassi, le compensazioni o i rimborsi che la toccano.</p>
                            </TooltipContent>
                        </Tooltip>
                    </TooltipProvider>

                    <TooltipProvider v-else>
                        <Tooltip>
                            <TooltipTrigger as-child>
                                <span class="inline-block shrink-0" tabindex="0">
                                    <Button disabled variant="secondary" class="h-8 px-3 opacity-70 pointer-events-none border shadow-sm">
                                        <Lock class="w-4 h-4 sm:mr-2" />
                                        <span class="hidden sm:inline">Approva per emettere</span>
                                    </Button>
                                </span>
                            </TooltipTrigger>
                            <TooltipContent class="w-80 z-50 space-y-1.5">
                                <p class="font-semibold">Emissione bloccata</p>
                                <p>Il piano rate è attualmente in stato <strong class="font-semibold">Bozza</strong>.</p>
                                <p>Usa l'interruttore a sinistra per passare allo stato <strong class="font-semibold">Approvato</strong> inserendo i dati dell'assemblea.</p>
                            </TooltipContent>
                        </Tooltip>
                    </TooltipProvider>

                    <!-- Coda 672: l'app e le notifiche push non ci sono, e la rotta del pulsante (`EmissioneRateController::publishSilent`) non manda email -->
                    <!-- PUBBLICA NASCOSTE -->
                    <TooltipProvider v-if="props.has_unpublished_rates">
                        <Tooltip>
                            <TooltipTrigger as-child>
                                <Button variant="outline" class="h-8 px-3 border-amber-300 text-amber-700 bg-amber-50 hover:bg-amber-100 hover:text-amber-800 shadow-sm transition-all shrink-0 dark:border-amber-800 dark:text-amber-300 dark:bg-amber-950/40 dark:hover:bg-amber-900/40 dark:hover:text-amber-300" @click="executePublishSilent">
                                    <BellRing class="w-4 h-4 2xl:mr-2" />
                                    <span class="hidden 2xl:inline">Pubblica nascoste</span>
                                </Button>
                            </TooltipTrigger>
                            <TooltipContent class="w-80 z-50 space-y-1.5">
                                <p class="font-semibold">Rate in sospeso</p>
                                <p>Ci sono rate emesse ma ancora <strong class="font-semibold">nascoste</strong> ai condòmini.</p>
                                <p>Il pulsante le rende visibili nel portale dei condòmini.</p>
                            </TooltipContent>
                        </Tooltip>
                    </TooltipProvider>

                    <div class="w-px h-5 bg-gray-300 shrink-0 dark:bg-neutral-700"></div>

                    <!-- STAMPE PDF -->
                    <DropdownMenu>
                        <DropdownMenuTrigger as-child>
                            <Button variant="outline" class="h-8 px-3 border-slate-200 text-slate-700 bg-white hover:bg-slate-50 shadow-sm shrink-0 gap-2 dark:border-neutral-800 dark:text-neutral-300 dark:bg-card dark:hover:bg-neutral-900">
                                <Printer class="w-4 h-4" />
                                <span class="hidden 2xl:inline">Stampe PDF</span>
                                <ChevronDown class="w-3 h-3 opacity-60" />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end" class="w-64 shadow-xl rounded-xl border-slate-100 p-1.5 dark:border-neutral-800">
                            <DropdownMenuLabel class="text-[10px] text-slate-400 uppercase tracking-widest px-2 py-1.5 font-bold">
                                Scadenziario Rate
                            </DropdownMenuLabel>
                            <DropdownMenuSeparator class="bg-slate-100 dark:bg-neutral-800" />
                            <DropdownMenuRadioGroup v-model="importiScadenziario" class="mx-1.5 mb-1 flex gap-1 rounded-lg bg-slate-100 p-[3px] dark:bg-neutral-800">
                                <DropdownMenuRadioItem
                                    value="tutto"
                                    @select="scegliImportiScadenziario"
                                    class="flex-1 cursor-pointer select-none rounded-md px-1 py-1 text-center text-[11.5px] font-medium text-slate-600 outline-none focus-visible:ring-2 focus-visible:ring-indigo-300 data-[state=checked]:bg-white data-[state=checked]:font-semibold data-[state=checked]:text-indigo-900 data-[state=checked]:shadow-sm dark:text-neutral-300 dark:data-[state=checked]:bg-neutral-950 dark:data-[state=checked]:text-indigo-200">
                                    Tutto il piano
                                </DropdownMenuRadioItem>
                                <DropdownMenuRadioItem
                                    value="resta"
                                    @select="scegliImportiScadenziario"
                                    class="flex-1 cursor-pointer select-none rounded-md px-1 py-1 text-center text-[11.5px] font-medium text-slate-600 outline-none focus-visible:ring-2 focus-visible:ring-indigo-300 data-[state=checked]:bg-white data-[state=checked]:font-semibold data-[state=checked]:text-indigo-900 data-[state=checked]:shadow-sm dark:text-neutral-300 dark:data-[state=checked]:bg-neutral-950 dark:data-[state=checked]:text-indigo-200">
                                    Solo quanto resta
                                </DropdownMenuRadioItem>
                            </DropdownMenuRadioGroup>
                            <p class="px-2.5 pb-1.5 text-[11px] leading-snug text-slate-500 dark:text-neutral-400">
                                <template v-if="importiScadenziario === 'resta'">Ogni rata al netto di quanto è già pagato e degli acconti non ancora scalati, al {{ giornoItaliano(oggiDiRoma()) }}.</template>
                                <template v-else>Le rate come sono nel piano.</template>
                            </p>
                            <DropdownMenuItem 
                                @click="printScadenziario('anagrafica')"
                                class="cursor-pointer flex items-center gap-2.5 px-2 py-2 rounded-lg hover:bg-indigo-50 focus:bg-indigo-50 text-slate-700 dark:hover:bg-indigo-950/40 dark:focus:bg-indigo-950/40 dark:text-neutral-300">
                                <Printer class="w-3.5 h-3.5 text-indigo-500" />
                                <div>
                                    <div class="text-xs font-medium">Per condòmino</div>
                                    <div class="text-[10px] text-slate-400">1 riga per intestatario</div>
                                </div>
                            </DropdownMenuItem>
                            <DropdownMenuItem 
                                @click="printScadenziario('immobile')"
                                class="cursor-pointer flex items-center gap-2.5 px-2 py-2 rounded-lg hover:bg-indigo-50 focus:bg-indigo-50 text-slate-700 dark:hover:bg-indigo-950/40 dark:focus:bg-indigo-950/40 dark:text-neutral-300">
                                <Printer class="w-3.5 h-3.5 text-indigo-500" />
                                <div>
                                    <div class="text-xs font-medium">Per unità immobiliare</div>
                                    <div class="text-xs text-slate-400">le unità con i loro soggetti</div>
                                </div>
                            </DropdownMenuItem>
                            <DropdownMenuItem 
                                @click="printScadenziario('entrambi')"
                                class="cursor-pointer flex items-center gap-2.5 px-2 py-2 rounded-lg hover:bg-indigo-50 focus:bg-indigo-50 text-slate-700 dark:hover:bg-indigo-950/40 dark:focus:bg-indigo-950/40 dark:text-neutral-300">
                                <Printer class="w-3.5 h-3.5 text-indigo-500" />
                                <div>
                                    <div class="text-xs font-medium">Entrambi i prospetti</div>
                                    <div class="text-[10px] text-slate-400">Condòmino + immobile in un PDF</div>
                                </div>
                            </DropdownMenuItem>

                            <DropdownMenuLabel class="text-[10px] text-slate-400 uppercase tracking-widest px-2 py-1.5 font-bold mt-1">
                                Riparti e Bilancio
                            </DropdownMenuLabel>
                            <DropdownMenuSeparator class="bg-slate-100 dark:bg-neutral-800" />
                            <DropdownMenuItem 
                                @click="printRipartoTabelle()"
                                class="cursor-pointer flex items-center gap-2.5 px-2 py-2 rounded-lg hover:bg-emerald-50 focus:bg-emerald-50 text-slate-700 dark:hover:bg-emerald-950/40 dark:focus:bg-emerald-950/40 dark:text-neutral-300">
                                <TableProperties class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400" />
                                <div>
                                    <div class="text-xs font-medium">Riparto per Tabella</div>
                                    <div class="text-[10px] text-slate-400">Spese raggruppate per tabella</div>
                                </div>
                            </DropdownMenuItem>

                            <DropdownMenuItem 
                                @click="printRipartoCapitoli()"
                                class="cursor-pointer flex items-center gap-2.5 px-2 py-2 rounded-lg hover:bg-amber-50 focus:bg-amber-50 text-slate-700 dark:hover:bg-amber-950/40 dark:focus:bg-amber-950/40 dark:text-neutral-300">
                                <FileText class="w-3.5 h-3.5 text-amber-600 dark:text-amber-400" />
                                <div>
                                    <div class="text-xs font-medium">Riparto per Capitolo</div>
                                    <div class="text-[10px] text-slate-400">Spese calcolate per capitolo esatto</div>
                                </div>
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>

                    <!-- RICALCOLA / SINCRONIZZA -->
                    <TooltipProvider>
                        <Tooltip>
                            <TooltipTrigger as-child>
                                <span class="inline-block shrink-0" :tabindex="isRecalculateBlocked ? 0 : -1">
                                    <Button 
                                        @click="confirmRecalculate"
                                        :disabled="isRecalculateBlocked"
                                        class="inline-flex items-center justify-center gap-2 rounded-md border bg-white h-8 px-3 text-sm font-medium transition-colors shadow-sm focus:outline-none focus:ring-2 focus:ring-primary/20 dark:bg-card"
                                        :class="isRecalculateBlocked 
                                            ? 'border-gray-200 opacity-60 cursor-not-allowed bg-gray-50 text-gray-500 dark:border-neutral-800 dark:bg-neutral-900' 
                                            : 'border-gray-200 text-gray-700 hover:bg-gray-50 hover:text-primary dark:border-neutral-800 dark:text-neutral-300 dark:hover:bg-neutral-900'"
                                    >
                                        <RotateCw class="w-4 h-4" :class="{'text-amber-600 dark:text-amber-400': (copertura?.scoperto_count ?? 0) > 0 && !isRecalculateBlocked}" />
                                        <span class="hidden 2xl:inline" :class="{'text-amber-700 font-bold dark:text-amber-300': (copertura?.scoperto_count ?? 0) > 0 && !isRecalculateBlocked}">
                                            {{ (copertura?.scoperto_count ?? 0) > 0 ? 'Sincronizza e ricalcola' : 'Ricalcola' }}
                                        </span>
                                    </Button>
                                </span>
                            </TooltipTrigger>
                            <TooltipContent class="w-80 z-50 space-y-1.5">
                                <p class="font-semibold">{{ (copertura?.scoperto_count ?? 0) > 0 ? 'Sincronizza e ricalcola' : 'Ricalcolo piano rate' }}</p>
                                <p v-if="(copertura?.scoperto_count ?? 0) > 0">Include le nuove voci di spesa scoperte e rigenera le quote in base ai preventivi aggiornati.</p>
                                <p v-else>Rigenera le quote del piano rate in base ai millesimi attuali e ai preventivi di spesa aggiornati.</p>
                                <p v-if="(copertura?.scoperto_count ?? 0) > 0 && !isRecalculateBlocked" class="text-amber-300">
                                    <strong class="font-semibold">Sincronizzazione necessaria:</strong> Ci sono voci di spesa scoperte che possono essere incluse in questo piano.
                                </p>
                                <div v-if="isRecalculateBlocked && fermo_del_piano?.ragioni?.length" class="space-y-1.5 text-red-300">
                                    <div v-if="fermo_del_piano.ragioni.length === 1">
                                        <p><span class="font-semibold">Disabilitato:</span> il piano {{ fermo_del_piano.ragioni[0] }}{{ fermo_del_piano.passaggi.length ? ':' : '.' }}</p>
                                        <ul v-if="fermo_del_piano.passaggi.length" class="list-disc pl-4 mt-1 space-y-0.5">
                                            <li v-for="(passaggio, k) in fermo_del_piano.passaggi" :key="k">{{ passaggio }}</li>
                                        </ul>
                                    </div>
                                    <div v-else>
                                        <p class="font-semibold">Disabilitato, perché il piano:</p>
                                        <ul class="list-disc pl-4 mt-1 space-y-0.5">
                                            <li v-for="(ragione, i) in fermo_del_piano.ragioni" :key="i">
                                                {{ ragione }}{{ i === fermo_del_piano.ragioni.length - 1 && fermo_del_piano.passaggi.length ? ':' : '' }}
                                                <ul v-if="i === fermo_del_piano.ragioni.length - 1 && fermo_del_piano.passaggi.length" class="list-[circle] pl-4 mt-0.5 space-y-0.5">
                                                    <li v-for="(passaggio, k) in fermo_del_piano.passaggi" :key="k">{{ passaggio }}</li>
                                                </ul>
                                            </li>
                                        </ul>
                                    </div>
                                    <div v-if="fermo_del_piano.rimedi.length">
                                        <p class="font-semibold">Per riaprirlo:</p>
                                        <ol class="list-decimal pl-4 mt-1 space-y-1">
                                            <li v-for="(rimedio, i) in fermo_del_piano.rimedi" :key="i">{{ rimedio.charAt(0).toUpperCase() + rimedio.slice(1) }}.</li>
                                        </ol>
                                    </div>
                                </div>
                                <p v-else-if="isRecalculateBlocked" class="text-red-300">{{ recalculateBlockReason }}</p>
                            </TooltipContent>
                        </Tooltip>
                    </TooltipProvider>

                    <!-- SPOSTA SPESA -->
                    <TooltipProvider v-if="!pianoStraordinario">
                        <Tooltip>
                            <TooltipTrigger as-child>
                                <Button variant="outline" class="h-8 px-3 border-indigo-200 text-indigo-700 hover:bg-indigo-50 hover:text-indigo-800 bg-white shrink-0 dark:border-indigo-800 dark:text-indigo-300 dark:hover:bg-indigo-950/40 dark:hover:text-indigo-300 dark:bg-card" @click="isSpostaSpesaOpen = true">
                                    <ArrowRightLeft class="w-4 h-4 2xl:mr-2" />
                                    <span class="hidden 2xl:inline">Sposta spesa</span>
                                </Button>
                            </TooltipTrigger>
                            <TooltipContent class="w-80 z-50 space-y-1.5">
                                <p class="font-semibold">Sposta spesa</p>
                                <p>Trasferisci fondi da un capitolo di spesa all'altro all'interno di questo piano rate, o verso altri capitoli della gestione.</p>
                                <p class="text-neutral-300">Utile per compensare spese impreviste senza dover ricalcolare l'intero piano o emettere nuove rate.</p>
                            </TooltipContent>
                        </Tooltip>
                    </TooltipProvider>


                </div>
                    <!-- Sfumatura d'indizio, solo sotto sm: da lì in su la riga sta tutta e non serve. -->
                    <div class="sm:hidden pointer-events-none absolute top-0 right-0 h-full w-8 bg-gradient-to-l from-gray-50 to-transparent dark:from-neutral-900"></div>
                </div>
            </div>
            <!-- ============================================================ -->

            <div v-if="isReady" class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-5 gap-3">
                <Card class="bg-white shadow-sm border dark:bg-card"><CardHeader class="p-4 pb-2"><CardTitle class="text-xs uppercase text-gray-400 tracking-wider">Totale Piano</CardTitle></CardHeader><CardContent class="p-4 pt-0 text-xl font-bold text-gray-900 dark:text-neutral-100">{{ euro(aggregates.totaleTeorico) }}</CardContent></Card>
                <Card class="bg-red-50/40 shadow-sm border-red-100 relative group dark:bg-red-950/30 dark:border-red-900/60"><CardHeader class="p-4 pb-2 flex flex-row items-center justify-between space-y-0"><CardTitle class="text-xs uppercase text-red-400 tracking-wider">Scaduto da incassare</CardTitle><TooltipProvider><Tooltip><TooltipTrigger><Info class="h-3.5 w-3.5 cursor-help text-muted-foreground transition-colors hover:text-foreground" /></TooltipTrigger><TooltipContent><p class="text-xs">Le rate emesse con la scadenza passata, meno quanto già versato: anche il <strong>pregresso</strong> della rata 0, se è emessa.</p><p class="text-xs text-neutral-400">Una rata è scaduta dal giorno dopo la sua scadenza. Le rate non ancora emesse restano fuori. Non sottrae i crediti di altre rate; dentro una rata, il credito di una persona toglie solo dal suo debito, anche su un'altra sua unità, mai da quello di un'altra persona.</p></TooltipContent></Tooltip></TooltipProvider></CardHeader><CardContent class="p-4 pt-0 text-xl font-bold text-red-600 dark:text-red-400">{{ euro(aggregates.totaleRateScadute) }}</CardContent></Card>
                <Card class="bg-emerald-50/40 shadow-sm border-emerald-100 dark:bg-emerald-950/30 dark:border-emerald-900/60"><CardHeader class="p-4 pb-2"><CardTitle class="text-xs uppercase text-emerald-400 tracking-wider">Incassato</CardTitle></CardHeader><CardContent class="p-4 pt-0 text-xl font-bold text-emerald-600 dark:text-emerald-400">{{ euro(aggregates.totaleVersato) }}</CardContent></Card>
                <Card class="bg-blue-50/40 shadow-sm border-blue-100 dark:bg-blue-950/30 dark:border-blue-900/60"><CardHeader class="p-4 pb-2"><CardTitle class="text-xs uppercase text-blue-400 tracking-wider">Crediti (Anticipi)</CardTitle></CardHeader><CardContent class="p-4 pt-0 text-xl font-bold text-blue-600 dark:text-blue-400">{{ aggregates.creditiTotali > 0 ? euro(aggregates.creditiTotali) : "—" }}</CardContent></Card>
                <Card class="bg-gray-50 shadow-sm border dark:bg-neutral-900"><CardHeader class="p-4 pb-2"><CardTitle class="text-xs uppercase text-gray-500 tracking-wider">Saldo Netto</CardTitle></CardHeader><CardContent class="p-4 pt-0 text-xl font-bold" :class="aggregates.totaleGenerale > 0.01 ? 'text-red-600 dark:text-red-400' : (aggregates.totaleGenerale < -0.01 ? 'text-blue-600 dark:text-blue-400' : 'text-emerald-600 dark:text-emerald-400')">{{ euro(aggregates.totaleGenerale) }}<p v-if="aggregates.totaleRiportato !== 0" data-testid="riportato-nel-nuovo" class="mt-0.5 text-[11px] font-normal text-sky-700 dark:text-sky-300">{{ euro(aggregates.totaleRiportato) }} portati nel nuovo esercizio</p></CardContent></Card>
            </div>

            <div v-if="isReady && !degli_addebiti" class="mt-6 border rounded-lg bg-white shadow-sm transition-all duration-200 dark:bg-card">
                <button 
                    @click="toggleCapitoli" 
                    class="w-full flex justify-between items-center px-4 py-3 bg-gray-50 hover:bg-gray-100 transition-colors rounded-t-lg dark:bg-neutral-900 dark:hover:bg-neutral-800"
                    :class="{'rounded-b-lg': !isCapitoliExpanded}"
                >
                    <div class="flex items-center gap-2">
                        <div class="bg-white p-1.5 rounded-md border shadow-sm dark:bg-card">
                            <Wallet class="w-4 h-4 text-emerald-600 dark:text-emerald-400" />
                        </div>
                        <div class="text-left">
                            <!-- Coda 433: su un telefono il badge va a capo sotto il titolo invece di stringersi accanto. -->
                            <h3 class="text-sm font-bold text-gray-700 flex flex-wrap items-center gap-2 dark:text-neutral-300">
                                Copertura spese
                                <!-- Coda 414: «ricalcola!» solo se il piano si ricalcola; fermo, il pulsante «Ricalcola» dice perché e come riaprirlo. -->
                                <Badge v-if="isDisallineato" variant="destructive" class="text-[10px] py-0 px-1.5" data-badge="allineamento">
                                    <AlertTriangle class="w-3 h-3 mr-1" /> {{ isRecalculateBlocked ? 'Disallineato' : 'Disallineato: ricalcola!' }}
                                </Badge>
                                <span v-else-if="isQuotaAperta" data-badge="allineamento"
                                      class="text-[10px] font-semibold bg-amber-50 text-amber-800 border border-amber-200 px-1.5 py-0 rounded-md flex items-center gap-1 dark:bg-amber-950/40 dark:text-amber-300 dark:border-amber-800">
                                    <AlertTriangle class="w-3 h-3" /> {{ etichettaQuotaAperta }}
                                </span>
                            </h3>
                            <p class="text-[11px] text-gray-500 dark:text-slate-400">
                                {{ vociIncluse }} •
                                <span :class="{'text-red-600 font-bold dark:text-red-400': isDisallineato}">
                                    <template v-if="(props.pianoRate.totale_entrate ?? 0) > 0">
                                        da ripartire: {{ euro(props.pianoRate.totale_da_ripartire) }} (spese {{ euro(props.pianoRate.totale_spese) }}, entrate {{ euro(props.pianoRate.totale_entrate) }})
                                    </template>
                                    <template v-else>
                                        totale preventivo: {{ euro(props.pianoRate.totale_da_ripartire) }}
                                    </template>
                                </span>
                            </p>
                            <!-- Coda 414: le sottrazioni in chiaro, con le cifre del server (`allineamento`): quanto il piano chiede, quanto c'è nelle rate, e perché. -->
                            <p v-if="props.allineamento && props.allineamento.stato !== 'allineato'" data-riga="scarto" class="text-[10px] mt-0.5"
                               :class="isQuotaAperta ? 'text-amber-700 dark:text-amber-400' : 'text-red-600 dark:text-red-400'">
                                Da mettere in rata {{ euro(props.allineamento.atteso_cents) }} − nelle rate {{ dopoIlMeno(props.allineamento.generato_cents) }} = {{ euro(props.allineamento.scarto_cents) }}<template v-if="isQuotaAperta">: le quote non assegnate accettate<template v-if="nonAssegnatoConSegno !== props.allineamento.scarto_cents"> ({{ euro(nonAssegnatoConSegno) }} le singole quote, la differenza è l'arrotondamento)</template>.</template><template v-else-if="notaSenzaElenco">: il piano ha quote non assegnate accettate prima che il programma ne registrasse la cifra, e altro non si sa.</template><template v-else-if="props.allineamento.scarto_registrato_cents !== null">: alla generazione erano {{ euro(props.allineamento.scarto_registrato_cents) }} di quote non assegnate accettate, e da allora qualcosa è cambiato.</template><template v-else>: le rate non corrispondono a quello che il piano chiede; «Ricalcola», se il piano si ricalcola ancora, le rifà con i dati di adesso e, se restano quote senza destinatario, ne chiede la presa d'atto.</template>
                            </p>
                        </div>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="text-xs text-primary font-medium" v-if="!isCapitoliExpanded">
                            {{ isReloadingCapitoli ? 'Aggiornamento...' : 'Mostra dettagli' }}
                        </span>
                        <component :is="isCapitoliExpanded ? ChevronUp : ChevronDown" class="w-4 h-4 text-gray-400" />
                    </div>
                </button>
                
                <div v-if="isCapitoliExpanded" class="border-t divide-y divide-gray-100 max-h-60 overflow-y-auto bg-white dark:divide-neutral-800 dark:bg-card">
                    <div v-if="props.pianoRate.capitoli?.length" class="divide-y divide-gray-100 dark:divide-neutral-800">
                        <div v-for="capitolo in props.pianoRate.capitoli" :key="capitolo.id" class="flex items-start justify-between px-4 py-3 hover:bg-slate-50 group transition-colors dark:hover:bg-neutral-900">
                            <div class="flex flex-col gap-1">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="text-sm font-semibold text-gray-800 dark:text-neutral-100">{{ capitolo.nome }}</span>
                                    <span v-if="capitolo.is_parent" class="text-[9px] bg-blue-50 text-blue-700 border border-blue-100 px-1.5 py-0.5 rounded-md font-bold uppercase tracking-wider flex items-center gap-1 dark:bg-blue-950/40 dark:text-blue-300 dark:border-blue-900/60">
                                        <Layers class="w-3 h-3" /> Gruppo
                                    </span>
                                    <span v-if="isVoceRicevente(capitolo.id)" class="text-[9px] bg-amber-50 text-amber-700 border border-amber-200 px-1.5 py-0.5 rounded-md font-bold uppercase tracking-wider flex items-center gap-1 dark:bg-amber-950/40 dark:text-amber-300 dark:border-amber-800" title="Questa voce ha ricevuto budget da un altro capitolo">
                                        <ArrowRightLeft class="w-3 h-3" /> Integra
                                    </span>
                                    <TooltipProvider v-if="capitolo.is_frazionato && !isVoceRicevente(capitolo.id)">
                                        <Tooltip :delayDuration="300">
                                            <TooltipTrigger as-child>
                                                <span class="text-[9px] bg-indigo-50 text-indigo-700 border border-indigo-200 px-1.5 py-0.5 rounded-md font-bold uppercase tracking-wider flex items-center gap-1 cursor-help dark:bg-indigo-950/40 dark:text-indigo-300 dark:border-indigo-800">
                                                    <PieChart class="w-3 h-3" /> Parziale
                                                </span>
                                            </TooltipTrigger>
                                            <TooltipContent>
                                                <p v-if="capitolo.is_parent">Questo gruppo è incluso parzialmente.</p>
                                                <p v-else>Importo ridotto rispetto al preventivo originale.</p>
                                                <p class="mt-1 opacity-80">Totale originale: {{ euro(capitolo.importo_originale) }}</p>
                                            </TooltipContent>
                                        </Tooltip>
                                    </TooltipProvider>
                                    <span v-if="!capitolo.is_parent && !capitolo.is_frazionato && !isVoceRicevente(capitolo.id)" class="text-[9px] bg-slate-100 text-slate-500 border border-slate-200 px-1.5 py-0.5 rounded-md font-bold uppercase tracking-wider flex items-center gap-1 dark:bg-neutral-800 dark:border-neutral-800">
                                        <CheckCircle2 class="w-3 h-3" /> Standard
                                    </span>
                                    <span v-if="capitolo.tipo === 'entrata'" class="text-[9px] bg-emerald-50 text-emerald-700 border border-emerald-200 px-1.5 py-0.5 rounded-md font-bold uppercase tracking-wider dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-900/60" title="Le entrate si sottraggono alle spese">
                                        Entrata
                                    </span>
                                </div>
                                <p v-if="capitolo.is_parent" class="text-[10px] text-gray-400 leading-tight max-w-md">Include: {{ capitolo.figli_names }}</p>
                                <!-- Coda 414: la riga di «Parziale» a vista, con la parte ceduta con «Sposta spesa» quando c'è. -->
                                <p v-if="capitolo.is_frazionato && !isVoceRicevente(capitolo.id)" data-riga="parziale" class="text-[10px] text-indigo-700 leading-tight max-w-md dark:text-indigo-300">
                                    {{ rigaParziale(capitolo) }}
                                </p>
                                <p v-if="(capitolo.non_assegnati_cents ?? 0) !== 0" data-riga="non-assegnati" class="text-[10px] text-amber-700 leading-tight max-w-md dark:text-amber-400">
                                    {{ rigaNonAssegnati(capitolo) }}
                                </p>
                                <p v-if="isVoceRicevente(capitolo.id)" class="text-[10px] text-amber-600 leading-tight flex items-center gap-1 dark:text-amber-400">
                                    Include fondi spostati da altre voci 
                                    <span class="inline-flex items-center gap-0.5 whitespace-nowrap opacity-80">(vedi storico <History class="w-2.5 h-2.5" />)</span>
                                </p>
                            </div>
                            <div class="flex items-center gap-4">
                                <BudgetHistoryPopover
                                    :capitolo-id="capitolo.id"
                                    :current-amount="capitolo.importo"
                                    :movements="props.pianoRate.budget_movements || []"
                                    :condominio-id="props.condominio.id"
                                    :piano-rate-id="props.pianoRate.id"
                                    @stornato="showFeedback('Movimento stornato', 'I fondi sono tornati alla voce di origine.', false)"
                                />
                                <span class="text-xs font-medium text-gray-700 dark:text-neutral-300">{{ capitolo.tipo === 'entrata' ? euro(-Math.abs(capitolo.importo)) : euro(capitolo.importo) }}</span>
                                <button
                                    v-if="!pianoStraordinario"
                                    @click="confirmDetachItem(capitolo)"
                                    :disabled="switchState || isRecalculateBlocked"
                                    class="p-1.5 rounded-md text-gray-300 hover:text-red-600 transition-colors dark:hover:text-red-400"
                                    :class="{ 'opacity-50 cursor-not-allowed': switchState || isRecalculateBlocked, 'hover:bg-red-50 dark:hover:bg-red-950/40': !(switchState || isRecalculateBlocked) }"
                                    title="Rimuovi voce e ricalcola"
                                >
                                    <Trash2 class="w-4 h-4" />
                                </button>
                            </div>
                        </div>
                    </div>
                    <div v-else class="p-6 text-center text-sm text-gray-400 italic">
                        {{ pianoStraordinario ? 'Nessuna fattura collegata a questo piano.' : 'Nessuna voce di spesa associata. Usa il tasto "Sincronizza" per aggiungerne.' }}
                    </div>
                </div>
            </div>

            <TabsContent :value="tab" class="mt-0 space-y-6">
              <template v-if="isReady">
                <div class="overflow-x-auto border rounded-lg shadow-sm">
                  <table class="w-full text-sm border-collapse bg-white whitespace-nowrap min-w-[1000px] dark:bg-card">
                    <thead class="sticky top-0 bg-white z-20 shadow-sm dark:bg-card">
                      <tr class="border-b bg-gray-50/80 text-gray-500 dark:bg-neutral-900/80">
                        <th class="text-left px-6 py-3 sticky left-0 bg-gray-50 z-50 min-w-[250px] font-semibold uppercase text-xs tracking-wider shadow-[2px_0_5px_-2px_rgba(0,0,0,0.1)] dark:bg-neutral-900">
                          {{ tab === "anagrafica" ? "Anagrafica" : "Immobile" }}
                        </th>
                        
                        <th v-for="col in rateColumns" :key="col.numero" class="text-center px-4 py-3 min-w-[100px] relative group/header">
                          <div class="flex items-center justify-center gap-2">
                              <div v-if="switchState && !col.is_emessa && col.id" class="z-10 cursor-pointer flex items-center justify-center">
                                <input 
                                    type="checkbox"
                                    :checked="selectedRateIds.includes(col.id)"
                                    @change="(e) => { 
                                        const checked = (e.target as HTMLInputElement).checked;
                                        toggleSelection(col.id, checked);
                                    }"
                                    class="h-4 w-4 cursor-pointer accent-emerald-600 z-50 relative"
                                />
                              </div>
                              <div class="flex flex-col items-center relative z-20 pointer-events-none">
                                  <div class="font-semibold text-gray-700 flex items-center gap-1 dark:text-neutral-300">
                                       {{ col.numero === 0 ? 'Saldi iniziali' : 'Rata ' + col.numero }}
                                       <TooltipProvider v-if="col.is_emessa" :delayDuration="100">
                                            <Tooltip>
                                                <TooltipTrigger class="pointer-events-auto cursor-help">
                                                    <Badge 
                                                        class="ml-1 h-2 w-2 p-0 rounded-full border border-white/50 shadow-sm"
                                                        :class="col.is_published ? 'bg-emerald-500' : 'bg-amber-400 animate-pulse'"
                                                    ></Badge>
                                                </TooltipTrigger>
                                                <TooltipContent class="pointer-events-none z-[100]">
                                                    <div v-if="col.is_published" class="flex flex-col">
                                                        <span class="font-bold text-emerald-400">Emessa e pubblicata</span>
                                                        <span class="text-neutral-400">Visibile ai condòmini.</span>
                                                    </div>
                                                    <div v-else class="flex flex-col">
                                                        <span class="font-bold text-amber-400">Emessa ma nascosta</span>
                                                        <span class="text-neutral-400">Non visibile ai condòmini. Usa il tasto "Pubblica".</span>
                                                    </div>
                                                </TooltipContent>
                                            </Tooltip>
                                       </TooltipProvider>
                                  </div>
                                  <div class="text-[10px] opacity-75 font-normal">{{ col.scadenza ? toItalian(col.scadenza) : "—" }}</div>
                              </div>
                              <TooltipProvider v-if="switchState && col.is_emessa" :delayDuration="150">
                                  <Tooltip>
                                      <TooltipTrigger as-child>
                                          <!-- P5 della Fase 1-bis della beta.12 (Coda 656): dove lo schermo si tocca, e dalla tastiera, il pulsante si vede. -->
                                          <button 
                                            class="absolute top-1 right-1 opacity-0 group-hover/header:opacity-100 pointer-coarse:opacity-100 focus-visible:opacity-100 text-gray-400 hover:text-red-500 transition-colors z-40 outline-none"
                                            @click.stop="confirmAnnullamento(col.id)"
                                          >
                                            <RotateCcw class="w-3 h-3" />
                                          </button>
                                      </TooltipTrigger>
                                      <TooltipContent side="top">
                                          Annulla emissione
                                      </TooltipContent>
                                  </Tooltip>
                              </TooltipProvider>
                          </div>
                        </th>

                        <th class="text-right px-4 py-3 bg-red-50/20 text-red-600 border-l border-red-100 min-w-[100px] dark:bg-red-950/20 dark:text-red-400 dark:border-red-900/60">Scaduto</th>
                        <th class="text-right px-4 py-3 bg-emerald-50/20 text-emerald-600 min-w-[100px] dark:bg-emerald-950/20 dark:text-emerald-400">Versato</th>
                        <th class="text-right px-4 py-3 min-w-[100px]">Crediti</th>
                        <th class="text-right px-4 py-3 min-w-[100px] text-xs">Tot. Rate</th>
                        <th class="text-right px-6 py-3 sticky right-0 bg-gray-50 z-40 text-xs shadow-[-2px_0_5px_-2px_rgba(0,0,0,0.1)] min-w-[140px] dark:bg-neutral-900">Saldo</th>
                      </tr>
                    </thead>

                    <tbody class="divide-y divide-gray-100 dark:divide-neutral-800">
                      <tr v-for="item in currentData" 
                          :key="tab === 'anagrafica' ? item.anagrafica.id : item.immobile.id"
                          class="hover:bg-gray-50 transition-colors group dark:hover:bg-neutral-900"
                      >
                        <td class="px-6 py-4 font-medium sticky left-0 bg-white group-hover:bg-gray-50 z-30 border-r border-gray-100 align-top shadow-[2px_0_5px_-2px_rgba(0,0,0,0.05)] dark:bg-card dark:group-hover:bg-neutral-900 dark:border-neutral-800">
                          <div v-if="tab === 'anagrafica'" class="flex items-center justify-between gap-2">
                            <div>
                                <Link 
                                  :href="route('admin.gestionale.anagrafiche.estratto-conto', { 
                                      condominio: props.condominio.id, 
                                      anagrafica: item.anagrafica.id 
                                  })"
                                  class="font-semibold text-primary hover:text-primary/80 hover:underline cursor-pointer transition-colors block"
                                  title="Vedi estratto conto e storico pagamenti"
                                >
                                  {{ item.anagrafica.nome }}
                                </Link>
                                <div class="text-xs text-muted-foreground mt-0.5">{{ item.anagrafica.indirizzo }}</div>
                            </div>
                          </div>
                          <div v-else>
                            <div class="font-semibold text-gray-900 dark:text-neutral-100">{{ item.immobile.nome }}</div>
                            <div class="text-xs text-muted-foreground mt-0.5">{{ immobileDettagli(item.immobile) }}</div>
                          </div>
                        </td>

                        <td v-for="col in rateColumns" :key="col.numero" class="px-3 py-2 text-center align-middle">
                          <template v-if="item.rateMap?.[col.numero]">
                            <TooltipProvider>
                                <Tooltip :delayDuration="200">
                                    <TooltipTrigger as-child>
                                        <div 
                                            :class="getRataStyle(item.rateMap[col.numero]).container"
                                            class="relative flex flex-col items-center justify-center rounded-lg border p-1.5 h-[56px] w-[80px] mx-auto transition-all cursor-help"
                                            :style="!col.is_emessa ? 'opacity: 0.75; border-style: dashed;' : ''" 
                                        >
                                            <div class="flex items-center gap-1" :class="getRataStyle(item.rateMap[col.numero]).text">
                                                <component :is="getRataStyle(item.rateMap[col.numero]).icon" v-if="getRataStyle(item.rateMap[col.numero]).icon" class="w-3 h-3 opacity-60" />
                                                <span class="text-xs">{{ euro(item.rateMap[col.numero].importo) }}</span>
                                            </div>
                                            <div class="mt-0.5 w-full flex justify-center">
                                                <div v-if="!col.is_emessa" class="text-[9px] font-bold text-gray-400 uppercase tracking-wide bg-gray-100 px-1.5 rounded-sm inline-block dark:bg-neutral-800">
                                                    BOZZA
                                                </div>
                                                <div v-else class="text-[10px] opacity-75">
                                                    {{ toItalian(item.rateMap[col.numero].scadenza) }}
                                                </div>
                                            </div>
                                            <div v-if="item.rateMap[col.numero].stato === 'parzialmente_pagata'" class="absolute -top-1.5 right-0 bg-amber-100 text-[8px] px-1 rounded-sm text-amber-700 font-bold border border-amber-200 shadow-sm z-20 dark:bg-amber-900/40 dark:text-amber-300 dark:border-amber-800">
                                                PARZ.
                                            </div>
                                            <div v-if="item.rateMap[col.numero].dettaglio_quote" 
                                                v-for="stats in [getRateStats(item.rateMap[col.numero].dettaglio_quote)]" 
                                                :key="'dots-' + col.numero" class="z-20"
                                            >
                                                <div v-if="stats.hasDebito && !stats.hasCredito" class="absolute -top-1 -right-1 rounded-full w-2.5 h-2.5 bg-red-500 shadow-sm ring-1 ring-white dark:ring-neutral-950"></div>
                                                <div v-if="stats.hasCredito && !stats.hasDebito" class="absolute -top-1 -right-1 rounded-full w-2.5 h-2.5 bg-blue-500 shadow-sm ring-1 ring-white dark:ring-neutral-950"></div>
                                                <div v-if="stats.hasDebito && stats.hasCredito" class="absolute -top-1 -right-1 flex gap-0.5">
                                                    <div class="rounded-full w-2.5 h-2.5 bg-blue-500 shadow-sm ring-1 ring-white dark:ring-neutral-950"></div>
                                                    <div class="rounded-full w-2.5 h-2.5 bg-red-500 shadow-sm ring-1 ring-white dark:ring-neutral-950"></div>
                                                </div>
                                            </div>
                                        </div>
                                    </TooltipTrigger>
                                    <TooltipContent side="top">
                                        <div class="text-xs text-center">
                                            <p class="font-bold mb-1">{{ getRataStyle(item.rateMap[col.numero]).label }}</p>
                                            <div v-if="item.rateMap[col.numero].dettaglio_quote && item.rateMap[col.numero].dettaglio_quote.length > 0" class="mb-2 pb-1.5 border-b border-white/20 text-left space-y-1">
                                                <div v-for="dettaglio in [getRateStats(item.rateMap[col.numero].dettaglio_quote)]" :key="'dettaglio-' + col.numero" class="space-y-1">
                                                    <div v-if="dettaglio.spesa !== 0" class="flex justify-between gap-4 text-slate-300">
                                                        <span>Quota ordinaria:</span>
                                                        <span>{{ euro(dettaglio.spesa) }}</span>
                                                    </div>
                                                    <template v-if="dettaglio.totale_debiti > 0 || dettaglio.totale_crediti < 0">
                                                        <div v-if="dettaglio.totale_debiti > 0" class="flex justify-between gap-4 text-red-300">
                                                            <span>Debiti pregressi:</span>
                                                            <span>{{ euro(dettaglio.totale_debiti) }}</span>
                                                        </div>
                                                        <div v-if="dettaglio.totale_crediti < 0" class="flex justify-between gap-4 text-blue-300">
                                                            <span>Crediti pregressi:</span>
                                                            <span>{{ euro(Math.abs(dettaglio.totale_crediti)) }}</span>
                                                        </div>
                                                        <div v-if="dettaglio.totale_debiti > 0 && dettaglio.totale_crediti < 0" class="text-[10px] opacity-80 mt-1 text-center font-medium pt-1">
                                                            <span v-if="dettaglio.saldo_netto === 0" class="text-emerald-300">Compensazione totale (€ 0)</span>
                                                            <span v-else-if="dettaglio.saldo_netto > 0" class="text-red-200">Residuo debito: {{ euro(dettaglio.saldo_netto) }}</span>
                                                            <span v-else class="text-blue-200">Residuo credito: {{ euro(Math.abs(dettaglio.saldo_netto)) }}</span>
                                                        </div>
                                                    </template>
                                                    <div v-if="dettaglio.spesa !== 0 && (dettaglio.totale_debiti > 0 || dettaglio.totale_crediti < 0)" class="flex justify-between gap-4 text-[10px] font-bold pt-1 border-t border-white/10 mt-1">
                                                        <span>Totale rata:</span>
                                                        <span>{{ euro(dettaglio.spesa + dettaglio.saldo_netto) }}</span>
                                                    </div>
                                                </div>
                                            </div>
                                            <p v-if="getResiduoTooltip(item.rateMap[col.numero])">{{ getResiduoTooltip(item.rateMap[col.numero]) }}</p>
                                            <p class="text-[10px] text-gray-400 mt-1">Scadenza: {{ toItalian(item.rateMap[col.numero].scadenza) }}</p>
                                        </div>
                                    </TooltipContent>
                                </Tooltip>
                            </TooltipProvider>
                          </template>
                          <span v-else class="text-gray-200 text-xs dark:text-neutral-700">—</span>
                        </td>

                        <td class="px-4 py-2 text-right text-amber-600 font-medium text-xs bg-red-50/10 border-l border-red-50 dark:text-amber-400 dark:bg-red-950/10 dark:border-red-900/60">{{ euro(item.scaduteRiga) }}</td>
                        <td class="px-4 py-2 text-right text-emerald-600 font-medium text-xs bg-emerald-50/10 border-l border-emerald-50 dark:text-emerald-400 dark:bg-emerald-950/10 dark:border-emerald-900/60">{{ euro(item.versatoRiga) }}</td>
                        <td class="px-4 py-2 text-right text-blue-600 font-medium text-xs dark:text-blue-400">{{ item.creditiRiga > 0 ? euro(item.creditiRiga) : "—" }}</td>
                        <td class="px-4 py-2 text-right font-medium text-xs text-gray-700 dark:text-neutral-300">{{ euro(item.totaleRate) }}</td>
                        <td class="px-4 py-3 sticky right-0 bg-white group-hover:bg-gray-50 z-30 border-l shadow-[-2px_0_5px_-2px_rgba(0,0,0,0.05)] dark:bg-card dark:group-hover:bg-neutral-900">
                            <div class="flex items-center justify-end gap-3">
                                
                                <div class="flex flex-col items-end"
                                    :class="{
                                        'text-red-600 dark:text-red-400': item.totale > 0.01,
                                        'text-blue-600 dark:text-blue-400': item.totale < -0.01,
                                        'text-emerald-600 dark:text-emerald-400': Math.abs(item.totale) <= 0.01
                                    }"
                                >
                                  <span class="font-bold">{{ euro(Math.abs(item.totale)) }}</span>
                                  <span v-if="item.totale > 0.01" class="text-[9px] uppercase font-bold opacity-70">Deve</span>
                                  <span v-else-if="item.totale < -0.01" class="text-[9px] uppercase font-bold opacity-70">Credito</span>
                                  <span v-else class="text-[9px] uppercase font-bold opacity-70">{{ item.riportatoRiga !== 0 ? 'Riportato' : 'Ok' }}</span>
                                </div>

                                <DropdownMenu v-if="tab === 'anagrafica'">
                                    <DropdownMenuTrigger as-child>
                                        <Button variant="ghost" class="h-8 w-8 p-0 text-slate-400 hover:text-indigo-600 hover:bg-indigo-50 data-[state=open]:bg-indigo-50 data-[state=open]:text-indigo-600 dark:hover:text-indigo-400 dark:hover:bg-indigo-950/40 dark:data-[state=open]:bg-indigo-950/40 dark:data-[state=open]:text-indigo-400">
                                            <span class="sr-only">Apri menu azioni</span>
                                            <MoreVertical class="h-4 w-4" />
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end" class="w-48 shadow-xl rounded-xl border-slate-100 p-1.5 dark:border-neutral-800">
                                        <DropdownMenuLabel class="text-[10px] text-slate-400 uppercase tracking-widest px-2 py-1.5 font-bold">
                                            Azioni condòmino
                                        </DropdownMenuLabel>
                                        <DropdownMenuSeparator class="bg-slate-100 dark:bg-neutral-800" />
                                        
                                        <DropdownMenuItem @click="openSpaccato(item)" class="cursor-pointer flex items-center gap-2.5 px-2 py-2 rounded-lg hover:bg-indigo-50 focus:bg-indigo-50 text-slate-700 dark:hover:bg-indigo-950/40 dark:focus:bg-indigo-950/40 dark:text-neutral-300">
                                            <ReceiptText class="h-4 w-4 text-indigo-500" />
                                            <span class="font-medium text-sm">Spaccato finanziario</span>
                                        </DropdownMenuItem>
                                        
                                       <!--  <DropdownMenuItem disabled class="flex items-center gap-2.5 px-2 py-2 rounded-lg opacity-50 mt-1">
                                            <Mail class="h-4 w-4 text-slate-400" />
                                            <span class="font-medium text-sm">Invia Promemoria</span>
                                        </DropdownMenuItem> -->
                                    </DropdownMenuContent>
                                </DropdownMenu>

                            </div>
                        </td>

                      </tr>
                    </tbody>

                    <tfoot class="sticky bottom-0 bg-white z-40 shadow-[0_-2px_5px_rgba(0,0,0,0.05)] dark:bg-card">
                      <tr class="border-t-2 border-muted bg-gray-50 font-bold text-gray-700 dark:bg-neutral-900 dark:text-neutral-300">
                        <td class="px-6 py-3 sticky left-0 bg-gray-50 z-40 border-r shadow-[2px_0_5px_-2px_rgba(0,0,0,0.05)] dark:bg-neutral-900">TOTALE</td>
                        <td v-for="col in rateColumns" :key="col.numero" class="text-center px-3 py-3">
                            {{ euro(aggregates.totaliPerRata[col.numero] ?? 0) }}
                        </td>
                        <td class="px-4 py-3 text-right text-amber-600 bg-red-50/20 border-l border-red-100 dark:text-amber-400 dark:bg-red-950/20 dark:border-red-900/60">{{ euro(aggregates.totaleRateScadute) }}</td>
                        <td class="px-4 py-3 text-right text-emerald-600 bg-emerald-50/20 border-l border-emerald-100 dark:text-emerald-400 dark:bg-emerald-950/20 dark:border-emerald-900/60">{{ euro(aggregates.totaleVersato) }}</td>
                        <td class="px-4 py-3 text-right text-blue-600 dark:text-blue-400">{{ euro(aggregates.creditiTotali) }}</td>
                        <td class="px-4 py-3 text-right text-gray-700 dark:text-neutral-300">{{ euro(aggregates.totaleTeorico) }}</td>
                        <td class="px-4 py-3 sticky right-0 bg-gray-50 z-40 border-l shadow-[-2px_0_5px_-2px_rgba(0,0,0,0.05)] dark:bg-neutral-900">
                            <div class="flex items-center justify-end gap-3">
                                <div class="flex flex-col items-end"
                                    :class="{
                                        'text-red-600 dark:text-red-400': aggregates.totaleGenerale > 0.01,
                                        'text-blue-600 dark:text-blue-400': aggregates.totaleGenerale < -0.01,
                                        'text-emerald-600 dark:text-emerald-400': Math.abs(aggregates.totaleGenerale) <= 0.01
                                    }"
                                >
                                  <span class="font-bold">{{ euro(Math.abs(aggregates.totaleGenerale)) }}</span>
                                  <div class="text-[9px] font-bold opacity-75">
                                      {{ aggregates.totaleGenerale > 0.01 ? 'DEBITO TOT.' : (aggregates.totaleGenerale < -0.01 ? 'CREDITO TOT.' : 'PAREGGIO') }}
                                  </div>
                                </div>
                                <div v-if="tab === 'anagrafica'" class="w-8"></div>
                            </div>
                        </td>
                      </tr>
                    </tfoot>
                  </table>
                </div>
              </template>

              <div v-else class="text-center py-12 text-muted-foreground bg-gray-50 rounded-lg border border-dashed dark:bg-neutral-900">
                <p v-if="!props.pianoRate">Caricamento dati...</p>
                <p v-else>Nessuna quota trovata.</p>
              </div>
            </TabsContent>

          </Tabs>

        </section>
      </div>
    </div>

    <!-- MODALE APPROVAZIONE -->
    <Teleport to="body">
        <div v-if="showApprovazioneModal" 
             class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4">
            <div class="bg-white dark:bg-slate-900 rounded-2xl shadow-2xl w-full max-w-xl overflow-hidden border border-slate-200 dark:border-slate-800">
                <div class="bg-emerald-50 p-6 border-b border-emerald-100 flex items-start gap-4 dark:bg-emerald-950/40 dark:border-emerald-900/60">
                    <div class="bg-emerald-100 p-2.5 rounded-xl shrink-0 dark:bg-emerald-900/40">
                        <Gavel class="w-6 h-6 text-emerald-600 dark:text-emerald-400" />
                    </div>
                    <div>
                        <h3 class="font-black text-emerald-900 text-lg dark:text-emerald-300">Approvazione piano rate</h3>
                        <p class="text-xs text-emerald-700/70 mt-1 dark:text-emerald-300/70">
                            <template v-if="isUrgenza && props.urgenza_del_piano?.giorno">Intervento d'urgenza (art. 1135 co. 2 c.c.): verbale e note sono facoltativi, la competenza è il giorno dei lavori del piano, il {{ props.urgenza_del_piano.giorno }}; la fattura con il suo periodo tiene il suo.</template>
                            <template v-else-if="isUrgenza">Intervento d'urgenza (art. 1135 co. 2 c.c.): verbale e note sono facoltativi, la competenza è dichiarata sulle fatture.</template>
                            <template v-else>Registra i dati della delibera assembleare prima di rendere esecutivo il piano (art.&nbsp;1135&nbsp;c.c.).</template>
                        </p>
                    </div>
                </div>
                <div class="p-6 space-y-4">
                    <div v-if="isUrgenza" class="p-3 bg-amber-50 border border-amber-200 rounded-lg text-xs text-amber-900 leading-relaxed dark:bg-amber-950/40 dark:border-amber-800 dark:text-amber-300">
                        Intervento d'urgenza: nessuna delibera da registrare, la competenza è dichiarata sulla fattura.
                    </div>
                    <!-- Senza «Gestisce le assemblee»: la data e il numero del verbale scritti a mano, come prima. -->
                    <div v-else-if="!conLaDelibera" class="space-y-3" data-testid="approvazione-a-mano">
                        <label class="block space-y-1.5">
                            <span class="block text-xs font-medium text-slate-600 dark:text-slate-400">Data della delibera assembleare *</span>
                            <Input v-model="formApprovazione.data_delibera_assemblea" type="date" class="h-10" data-testid="approvazione-data-a-mano" />
                            <span class="block text-xs text-slate-500 dark:text-slate-400">Data in cui l'assemblea ha approvato questo piano. Resta registrata nello storico di controllo.</span>
                        </label>
                        <label class="block space-y-1.5">
                            <span class="block text-xs font-medium text-slate-600 dark:text-slate-400">N. Verbale (opzionale)</span>
                            <Input v-model="formApprovazione.numero_verbale" type="text" placeholder="Es. Verbale n. 3/2026" class="h-10" />
                        </label>
                    </div>
                    <!-- «Scegli la delibera» al posto della data e del numero del verbale scritti a mano (decisione 502): vengono dalla riunione. -->
                    <div v-else class="space-y-3" data-testid="approvazione-delibera">
                        <ScegliLaDelibera v-model="deliberaApprovazione" :condominio-id="props.condominio.id" :condominio-nome="props.condominio.nome" ruolo="delibera"
                            oggetto-tipo="piano_rate" :oggetto-id="props.pianoRate.id" per-questo="questo piano"
                            info="Le delibere di questo condominio: in testa quelle che parlano di questo piano o della sua gestione, con il perché." />
                        <div class="space-y-0.5">
                            <span class="block text-xs font-medium text-slate-600 dark:text-slate-400">Deliberata il</span>
                            <p class="text-sm text-slate-900 dark:text-slate-100">
                                <template v-if="deliberaApprovazione"><strong class="tabular-nums">{{ giornoItaliano(deliberaApprovazione.deliberata_il) }}</strong> <span class="text-slate-500 dark:text-slate-400">dalla delibera</span></template>
                                <span v-else class="text-slate-500 dark:text-slate-400">arriva dalla delibera che scegli</span>
                            </p>
                            <p v-if="deliberaApprovazione && props.pianoRate.data_delibera_assemblea && String(props.pianoRate.data_delibera_assemblea).slice(0, 10) !== deliberaApprovazione.deliberata_il"
                                class="text-xs text-amber-800 dark:text-amber-300" data-testid="approvazione-data-diversa">
                                Il piano dice {{ toItalian(props.pianoRate.data_delibera_assemblea) }}: con la delibera diventa {{ giornoItaliano(deliberaApprovazione.deliberata_il) }}. Se le quote sono già generate, ricalcola il piano prima di emettere le rate.
                            </p>
                        </div>
                    </div>
                    <div class="space-y-1.5">
                        <Label class="text-[10px] font-black uppercase tracking-widest text-slate-500">Note o Riferimenti (opzionale)</Label>
                        <textarea 
                            v-model="formApprovazione.nota_approvazione"
                            rows="2"
                            placeholder="Es. Approvato con 8 voti favorevoli su 10 millesimi presenti..."
                            class="w-full border border-slate-200 rounded-xl p-3 text-sm bg-slate-50 outline-none resize-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-400 transition-all dark:border-neutral-800 dark:bg-neutral-900"
                        />
                    </div>
                    <div v-if="props.pianoRate.data_delibera_assemblea" class="p-3 bg-slate-50 border border-slate-200 rounded-lg text-xs text-slate-500 space-y-1 mt-2 dark:bg-neutral-900 dark:border-neutral-800">
                        <p class="font-bold text-slate-700 dark:text-neutral-300">Ultima delibera registrata:</p>
                        <p>Data: <span>{{ toItalian(props.pianoRate.data_delibera_assemblea) }}</span></p>
                        <p v-if="props.pianoRate.numero_verbale">Verbale: {{ props.pianoRate.numero_verbale }}</p>
                    </div>
                    <div class="flex gap-3 pt-2 mt-4">
                        <Button variant="outline" class="flex-1 h-11 rounded-xl font-bold" @click="annullaApprovazione">Annulla</Button>
                        <Button 
                            class="flex-1 h-11 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-black"
                            :disabled="!approvazionePronta || isProcessingStatus"
                            @click="confermaApprovazione"
                        >
                            <span v-if="isProcessingStatus" class="flex items-center gap-2">
                                <RotateCw class="w-4 h-4 animate-spin" /> Registrazione...
                            </span>
                            <span v-else>Approva e registra</span>
                        </Button>
                    </div>
                </div>
            </div>
        </div>
    </Teleport>

    <ConfirmDialog 
        v-model="isEmissionModalOpen"
        title="Conferma emissione"
        confirm-text="Emetti ora"
        variant="default"
        size="lg"
        :loading="formEmissione.processing"
        @confirm="submitEmissione"
    >
        <!-- Il corpo scorre e il titolo e «Emetti ora» restano a video: con 25 condòmini con l'acconto la finestra era alta 2.126 px su uno schermo di 767. -->
        <div data-testid="corpo-conferma-emissione" class="grid max-h-[calc(100dvh-11rem)] gap-4 overflow-y-auto py-4 pr-1">
            <DialogDescription>
                Stai per emettere <strong>{{ selectedRateIds.length }} {{ selectedRateIds.length === 1 ? 'rata' : 'rate' }}</strong>.
            </DialogDescription>
            <AccontiDaScalare v-model="formEmissione.acconti_da_scalare" :indirizzo="isEmissionModalOpen ? indirizzoAcconti : null" :rate-ids="selectedRateIds" />
            <div class="grid gap-2 mb-2">
                <Label>Data registrazione</Label>
                <Input type="date" v-model="formEmissione.data_emissione" />
                <RifiutoEsercizioDaAprire solo-rifiuto :errore="fraseDaAprire(formEmissione.errors)" :condominio-id="props.condominio.id" />
            </div>
            <div class="grid gap-2 mb-3">
                <Label>Causale contabile (Opzionale)</Label>
                <Input type="text" v-model="formEmissione.descrizione_personalizzata" placeholder="Es. Emissione rata conguaglio..." />
                <p class="text-[10px] text-slate-500 leading-tight">Se lasciato vuoto, il sistema userà la dicitura standard (es. "Emissione Rata 1").</p>
            </div>
            <div class="flex items-start space-x-3 p-3 rounded-lg border bg-slate-50/50 dark:bg-neutral-900/50">
                <Checkbox id="invia-notifiche" v-model="formEmissione.invia_notifiche" class="mt-1" />
                <div class="grid gap-1.5 leading-none flex-1">
                    <label for="invia-notifiche" class="text-sm font-semibold leading-none peer-disabled:cursor-not-allowed peer-disabled:opacity-70 cursor-pointer flex items-center gap-2">
                        Rendi visibili ai condòmini
                        <SuggerimentoDellaI titolo="Emissione silenziosa" testo="Disabilita questa opzione se devi prima caricare manualmente dei pagamenti pregressi (es. allineamento da Excel). Le rate verranno generate contabilmente, ma i condòmini non le vedranno nel portale finché non le pubblichi.">
                            <p>Disabilita questa opzione se devi prima <strong class="font-semibold">caricare manualmente dei pagamenti pregressi</strong> (es. allineamento da Excel).</p>
                            <p>Le rate verranno generate contabilmente, ma i condòmini <strong class="font-semibold">non le vedranno nel portale</strong> finché non le pubblichi.</p>
                            <p class="text-amber-300">Ricordati di pubblicarle successivamente usando il tasto "Pubblica" in tabella.</p>
                        </SuggerimentoDellaI>
                    </label>
                    <p class="text-xs text-muted-foreground">Se disattivato, i condòmini non vedranno la scadenza finché non la pubblichi manualmente.</p>
                </div>
            </div>
        </div>
    </ConfirmDialog>

    <ConfirmDialog
        v-model="confermaBozzaAperta"
        title="Riportare il piano in bozza?"
        confirm-text="Riporta in bozza"
        variant="warning"
        @confirm="eseguiCambioStato(false, {})"
    >
        <div class="space-y-2" data-testid="conferma-bozza">
            <template v-if="verbaleDellApprovazione || notaDellApprovazione">
                <p>Si tolgono dal piano, e restano nel registro delle modifiche:</p>
                <ul class="ml-5 list-disc space-y-1">
                    <li v-if="verbaleDellApprovazione">il numero del verbale: <strong class="break-words">{{ verbaleDellApprovazione }}</strong></li>
                    <li v-if="notaDellApprovazione">la nota dell'approvazione: <strong class="whitespace-pre-line break-words">{{ notaDellApprovazione }}</strong></li>
                </ul>
            </template>
            <p>I compiti «Emettere rata» e le scadenze delle rate nell'agenda dei condòmini si tolgono, e tornano con la nuova approvazione.</p>
            <p v-if="props.pianoRate.data_delibera_assemblea">La data della delibera, {{ toItalian(props.pianoRate.data_delibera_assemblea) }}, resta registrata.</p>
        </div>
    </ConfirmDialog>

    <ConfirmDialog 
        v-model="isAlertOpen"
        title="Sei assolutamente sicuro?"
        confirm-text="Sì, annulla emissione"
        cancel-text="Indietro"
        variant="destructive"
        @confirm="executeAnnullamento"
    >
        Stai per annullare l'emissione contabile di questa rata. Questa azione cancellerà la scrittura contabile associata.
        <br><br>
        <strong>Nota:</strong> se su questa rata ci sono incassi, o crediti già usati o rimborsati, l'operazione verrà bloccata: vanno prima stornati.
    </ConfirmDialog>

    <Dialog :open="feedbackDialog.open" @update:open="feedbackDialog.open = $event">
        <DialogContent :class="feedbackArticolato ? 'sm:max-w-[520px] max-h-[90dvh] overflow-y-auto' : 'sm:max-w-[400px]'">
            <div class="flex flex-col items-center justify-center text-center pt-4">
                <div v-if="feedbackDialog.isError" class="h-12 w-12 rounded-full bg-red-100 flex items-center justify-center mb-4 dark:bg-red-900/40">
                    <XCircle class="h-8 w-8 text-red-600 dark:text-red-400" />
                </div>
                <div v-else-if="feedbackDialog.isAvviso" class="h-12 w-12 rounded-full bg-amber-100 flex items-center justify-center mb-4 dark:bg-amber-900/40">
                    <AlertTriangle class="h-8 w-8 text-amber-600 dark:text-amber-400" />
                </div>
                <div v-else class="h-12 w-12 rounded-full bg-emerald-100 flex items-center justify-center mb-4 dark:bg-emerald-900/40">
                    <CheckCircle2 class="h-8 w-8 text-emerald-600 dark:text-emerald-400" />
                </div>
                <DialogHeader :class="feedbackArticolato ? 'w-full self-stretch' : ''">
                    <DialogTitle class="text-center w-full block" :class="feedbackDialog.isError ? 'text-red-700 dark:text-red-300' : feedbackDialog.isAvviso ? 'text-amber-700 dark:text-amber-300' : 'text-emerald-700 dark:text-emerald-300'">
                        {{ feedbackDialog.title }}
                    </DialogTitle>
                    <!-- Un messaggio di una riga resta centrato. Uno con più capoversi, un elenco dei passaggi o dei passi numerati
                         (i rifiuti dell'emissione e del suo annullamento, il suggerimento di compensazione dopo l'emissione) si
                         legge a sinistra, un blocco per volta: in fila e centrato era giusto ma non si seguiva. -->
                    <DialogDescription v-if="!feedbackArticolato" class="pt-2 text-center w-full block whitespace-pre-line">
                        {{ feedbackDialog.message }}
                    </DialogDescription>
                    <DialogDescription v-else as="div" class="pt-3 text-left w-full block space-y-3 text-sm leading-relaxed">
                        <div v-for="(capoverso, i) in feedbackCapoversi" :key="i" class="space-y-1.5">
                            <template v-for="(blocco, j) in capoverso" :key="j">
                                <p v-if="blocco.tipo === 'testo'">{{ blocco.testo }}</p>
                                <ul v-else-if="blocco.tipo === 'punti'" class="list-disc pl-5 space-y-0.5 text-foreground">
                                    <li v-for="(voce, k) in blocco.voci" :key="k">{{ voce }}</li>
                                </ul>
                                <ol v-else class="list-decimal pl-5 space-y-1.5">
                                    <li v-for="(voce, k) in blocco.voci" :key="k" class="pl-1">{{ voce }}</li>
                                </ol>
                            </template>
                        </div>
                    </DialogDescription>
                </DialogHeader>
            </div>
            <DialogFooter class="sm:justify-center mt-4">
                <Button type="button" class="w-full sm:w-auto min-w-[120px]" 
                    :class="feedbackDialog.isError ? 'bg-red-600 hover:bg-red-700' : feedbackDialog.isAvviso ? 'bg-amber-600 hover:bg-amber-700' : 'bg-emerald-600 hover:bg-emerald-700'"
                    @click="feedbackDialog.open = false">
                    {{ feedbackDialog.isError || feedbackDialog.isAvviso ? 'Chiudi' : 'Ottimo, prosegui' }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>

    <ConfirmDialog 
        v-model="isMigrationDialogOpen"
        title="Aggiornamento necessario"
        confirm-text="Aggiorna piano rate ora"
        variant="default"
        @confirm="executeMigration"
    >
        <div class="flex flex-col gap-3 text-base text-gray-700 dark:text-neutral-300">
            <div class="flex items-center gap-2 text-amber-600 font-bold dark:text-amber-400">
                <AlertTriangle class="h-5 w-5" /> Attenzione
            </div>
            <p>Abbiamo rilevato che questo Piano Rate è stato generato con una versione precedente. Per garantire la <strong>tracciabilità contabile</strong> e abilitare l'emissione, è necessario rigenerare i calcoli.</p>
            <span class="text-xs text-gray-500 bg-gray-100 p-2 rounded block dark:bg-neutral-800">Nessun importo verrà modificato, verranno solo aggiunti i dettagli per la trasparenza.</span>
        </div>
    </ConfirmDialog>
    
    <ConfirmDialog 
        v-model="isRecalculateAlertOpen"
        title="Manutenzione piano rate"
        :confirm-text="(selectedOrphanIds.length > 0) ? `Sincronizza (${selectedOrphanIds.length}) e ricalcola` : 'Ricalcola (Senza aggiunte)'"
        :variant="(selectedOrphanIds.length > 0) ? 'warning' : 'default'"
        @confirm="executeRecalculate"
    >
        <div v-if="(copertura?.scoperto_count ?? 0) > 0" class="space-y-4">
            <div class="bg-amber-50 p-3 border border-amber-200 rounded-lg text-amber-800 text-sm dark:bg-amber-950/40 dark:border-amber-800 dark:text-amber-300">
                <p class="font-bold flex items-center gap-2">
                    <AlertTriangle class="w-4 h-4" /> Attenzione: Voci scoperte rilevate
                </p>
                <p class="mt-1 mb-2">Seleziona le voci da includere in questo piano:</p>
                <div class="space-y-2 max-h-40 overflow-y-auto pr-1">
                    <div v-for="o in copertura?.orfani" :key="o.id" class="flex items-start space-x-2">
                        <Checkbox :id="`orphan-${o.id}`" v-model="orphanCheckboxes[o.id]" />
                        <label :for="`orphan-${o.id}`" class="text-xs font-medium leading-none cursor-pointer pt-0.5 select-none">
                            {{ o.nome }} <span class="text-amber-700 dark:text-amber-300">({{ euro(o.importo) }})</span>
                            <span v-if="o.da_sposta_spesa" class="ml-1 inline-flex items-center gap-1 text-[9px] font-bold uppercase tracking-wide text-indigo-600 bg-indigo-50 border border-indigo-200 px-1.5 py-0.5 rounded-md dark:text-indigo-400 dark:bg-indigo-950/40 dark:border-indigo-800">
                                <ArrowRightLeft class="w-2.5 h-2.5" /> Residuo da Sposta Spesa
                            </span>
                        </label>
                    </div>
                </div>
            </div>
            <p class="text-[11px] text-slate-500 italic">Se queste voci appartengono a un altro piano (es. Piano Scale), deseleziona la casella sopra.</p>
        </div>
        <div v-else>Il piano verrà ricalcolato in base ai millesimi attuali. Le rate non emesse saranno rigenerate.</div>
    </ConfirmDialog>

    <ConfirmDialog 
        v-model="isDeleteItemModalOpen"
        title="Rimuovere voce dal piano?"
        confirm-text="Sì, rimuovi e ricalcola"
        variant="destructive"
        @confirm="executeDetachItem"
    >
        <div v-if="itemToDelete?.is_parent" class="bg-amber-50 p-3 rounded-md border border-amber-200 text-amber-800 mb-3 mt-2 dark:bg-amber-950/40 dark:border-amber-800 dark:text-amber-300">
            <p class="font-bold flex items-center gap-2 mb-1 text-xs uppercase">
                <AlertTriangle class="w-3 h-3" /> Attenzione: voce raggruppata
            </p>
            <p class="text-xs">
                Stai rimuovendo il gruppo <strong>{{ itemToDelete.nome }}</strong>.<br>
                Questa azione <strong>eliminerà anche tutti i sottoconti</strong> collegati.
            </p>
        </div>
        <div v-else class="text-sm text-gray-700 dark:text-neutral-300">
            {{ itemToDelete?.tipo === 'entrata' ? 'Stai per eliminare la voce di entrata:' : 'Stai per eliminare la voce di spesa:' }}
            <div class="mt-2 p-2 bg-slate-50 border rounded font-medium flex justify-between items-center dark:bg-neutral-900">
                <span>{{ itemToDelete?.nome }}</span>
                <!-- «L'importo indicato» è una grandezza: una copia scritta col meno (dato di prima della 1.11.0-beta.52) si mostra senza il segno. -->
                <span class="font-bold text-slate-900 dark:text-neutral-100">{{ itemToDelete?.importo ? euro(Math.abs(itemToDelete.importo)) : '' }}</span>
            </div>
        </div>
        <div class="mt-4 space-y-3">
            <div class="flex items-start gap-2 text-xs text-slate-600 dark:text-neutral-300">
                <CheckCircle2 class="w-4 h-4 text-emerald-600 shrink-0 dark:text-emerald-400" />
                <span>La voce tornerà tra gli "Orfani" e potrà essere riaggiunta in futuro.</span>
            </div>
            <div class="flex items-start gap-2 text-xs text-slate-600 dark:text-neutral-300">
                <PieChart class="w-4 h-4 text-blue-600 shrink-0 dark:text-blue-400" />
                <!-- Per un gruppo la conferma non mostra un importo accanto al nome: la frase dice di quale importo si tratta. -->
                <span v-if="itemToDelete?.tipo === 'entrata'">Il <strong>totale da ripartire aumenterà</strong> {{ itemToDelete?.is_parent ? 'dell\'importo del gruppo' : 'dell\'importo indicato' }}.</span>
                <span v-else>Il <strong>totale del piano diminuirà</strong> {{ itemToDelete?.is_parent ? 'dell\'importo del gruppo' : 'dell\'importo indicato' }}.</span>
            </div>
            <div class="flex items-start gap-2 text-xs text-amber-700 bg-amber-50 p-2 rounded border border-amber-100 dark:text-amber-300 dark:bg-amber-950/40 dark:border-amber-900/60">
                <RotateCw class="w-4 h-4 shrink-0 mt-0.5" />
                <span><strong>Importante:</strong> Tutte le rate dei condomini verranno ricalcolate immediatamente.</span>
            </div>
            <div class="flex items-start gap-2 text-xs text-amber-700 bg-amber-50 p-2 rounded border border-amber-100 dark:text-amber-300 dark:bg-amber-950/40 dark:border-amber-900/60">
                <CalendarDays class="w-4 h-4 shrink-0 mt-0.5" />
                <span>Se la voce ha dei <strong>tratti di competenza</strong>, con la rimozione si perdono: annotali prima, perché si riscrivono solo ricreando il piano.</span>
            </div>
        </div>
    </ConfirmDialog>

    <ModalSpostaSpesa 
        v-model:show="isSpostaSpesaOpen"
        :piano-rate-id="props.pianoRate.id"
        :condominio-id="props.condominio.id"
        :sources="props.sources"
        :destinations="props.destinations"
        :spese-negative-fuori="props.spese_negative_fuori_dai_menu"
        @success="showFeedback('Budget Spostato', 'Operazione completata con successo. Il residuo è stato aggiornato.', false)"
    />

    <PianoRateSpaccatoSheet
        v-model:open="isSpaccatoOpen"
        :anagrafica-data="selectedSpaccatoData"
    />

    <PianoRateDettaglioGuide v-model:open="showGuideDettaglio" />

    <NuovoAddebitoDialog :open="addebitoDelPiano !== null" :condominio-id="props.condominio.id" :origine="addebitoDelPiano"
        @update:open="(v: boolean) => { if (!v) addebitoDelPiano = null; }" @fatto="router.reload({ only: ['addebiti_delle_quote'] })" />

  </GestionaleLayout>
</template>

<style scoped>
.overflow-x-auto::-webkit-scrollbar {
    height: 8px;
}
.overflow-x-auto::-webkit-scrollbar-track {
    background: #f1f5f9;
    border-radius: 4px;
}
.overflow-x-auto::-webkit-scrollbar-thumb {
    background: #cbd5e1;
    border-radius: 4px;
}
.overflow-x-auto::-webkit-scrollbar-thumb:hover {
    background: #94a3b8;
}
/* Tema scuro: la barra della tabella restava una striscia chiara sotto la tabella scura. */
.dark .overflow-x-auto::-webkit-scrollbar-track {
    background: #171717;
}
.dark .overflow-x-auto::-webkit-scrollbar-thumb {
    background: #404040;
}
.dark .overflow-x-auto::-webkit-scrollbar-thumb:hover {
    background: #525252;
}

/* Nasconde la scrollbar orizzontale della action bar su mobile */
.scrollbar-none {
    -ms-overflow-style: none;
    scrollbar-width: none;
}
.scrollbar-none::-webkit-scrollbar {
    display: none;
}

table {
  border-collapse: separate; 
  border-spacing: 0;
}

.sticky {
  background-clip: padding-box; 
}
</style>
