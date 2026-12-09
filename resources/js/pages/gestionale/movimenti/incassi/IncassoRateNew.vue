<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { ref, watch, computed, onMounted, onBeforeUnmount, nextTick } from 'vue';
import axios from 'axios';
import { useForm, Head } from '@inertiajs/vue3';
import GestionaleLayout from '@/layouts/GestionaleLayout.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Badge } from '@/components/ui/badge';
import MoneyInput from '@/components/MoneyInput.vue';
import InputError from '@/components/InputError.vue';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { AlertCircle, AlertTriangle, CheckCircle2, RotateCcw,  User, Building, ArrowRight, FileText, Receipt, ArrowRightLeft, Info, Lock, Wallet } from 'lucide-vue-next';
import { useCurrencyFormatter } from '@/composables/useCurrencyFormatter';
import { usePermission } from "@/composables/permissions";
import RifiutoEsercizioDaAprire from '@/components/gestionale/esercizi/RifiutoEsercizioDaAprire.vue';
import { fraseDaAprire, senzaDaAprire } from '@/lib/gestionale/esercizi/esercizioDaAprire';
import { usePaymentDistribution } from '@/composables/usePaymentDistribution';
import PageHeaderGuide from '@/components/PageHeaderGuide.vue';
import PulsanteGuida from '@/components/PulsanteGuida.vue';
import IncassoRateGuide from '@/components/guides/IncassoRateGuide.vue';
import { useDebitiLoader } from '@/composables/useDebitiLoader';
import vSelect from 'vue-select';
import 'vue-select/dist/vue-select.css';
import type { Rata } from '@/types/gestionale/rata';
import { pianificaCoperture } from '@/lib/gestionale/incassi/pianoCreditoIncasso';
import { FRASE_VERSAMENTO_ACCORDO, firmaOrdine, fraseFuoriOrdine, imputazioneMancante, schedaFuoriOrdine, SCELTE_IMPUTAZIONE, testoAccordoIncasso, type RispostaOrdine, type SceltaImputazione } from '@/lib/gestionale/incassi/imputazione';
import { oggiLocale } from '@/lib/giorno';
import { centesimiAlDebitoEreditato, chiaveEreditato, debitoEreditatoDaMandare, fraseDelDebitoPassato, intestatariDellaRicevuta, perchéNonVaIlDebitoEreditato, scelteAgliEredi,
    spaccatoDellAllocato, tuttoNellaRiga, type DebitoEreditatoDellIncasso, type IntestatarioDellaRicevuta, type SuccessioneDelDefunto } from '@/lib/gestionale/addebiti/debitoEreditatoNellIncasso';
import { avvisoRataNonEmessa } from '@/lib/gestionale/incassi/rataNonEmessa';
import PercheNonEmessa from '@/components/gestionale/incassi/PercheNonEmessa.vue';
import type { Breadcrumb } from '@/components/PageHeaderGuide.vue';

const props = defineProps<{
    condominio: any;
    risorse: any[];
    condomini: any[];
    /** Coda 167: le persone del condominio fra cui scegliere «Versato da», con `ha_rate`. */
    persone?: Array<{ id: number; nome: string; indirizzo: string | null; codice_fiscale: string | null; ha_rate: boolean }>;
    immobili: any[];
    gestioni: any[];
    /** Decisione 529: il debito ereditato di ogni erede non ancora in un piano, per persona: l'erede pagante lo copre da qui, anche senza altre rate. */
    debiti_ereditati?: Record<number, DebitoEreditatoDellIncasso[]>;
    /** Decisione 529: le successioni in cui una persona è il defunto, con l'arretrato agli eredi: sulla sua rata il versamento chiede a chi va. */
    successioni_dei_defunti?: Record<number, SuccessioneDelDefunto[]>;
}>();

const { euro } = useCurrencyFormatter({ fromCents: false });
// I centesimi interi del server (la rata che resta aperta, `OrdineImputazione`): formattati come sono, senza dividerli a mano.
const { euro: euroDaCentesimi } = useCurrencyFormatter();
const { generateRoute } = usePermission();

const breadcrumbs = computed<Breadcrumb[]>(() => [
    { title: 'Dashboard', href: route('admin.gestionale.index', { condominio: props.condominio.id }) },
    { title: 'Incassi', href: route(generateRoute('gestionale.movimenti-rate.index'), { condominio: props.condominio.id }) },
    { title: 'Nuovo incasso' },
]);

const mostraGuida = ref(false);

/**
 * Le tre schede in testata, riscritte corte nella beta.49.
 *
 * Prima erano il blocco più lungo di tutto il gestionale — 624 caratteri contro una mediana di
 * 93 — e da sole occupavano **240 px sempre aperti** sopra la griglia: più della card che elenca
 * le rate, che ne aveva 286. Su un portatile si vedevano due rate.
 *
 * Ora sono 308 caratteri in tutto, allineati a `FatturaRegisterNew` (290), e la banda scende a
 * ~134 px. Il testo che è stato tolto non è andato perso: sta in `IncassoRateGuide`, che si apre
 * dal pulsante «Guida completa» e non costa un pixel.
 *
 * **La divisione del lavoro fra i due**, che è la regola per aggiornarli: la scheda dice *dove
 * sta una cosa* e *una sola sorpresa*, in una riga; la guida dice il perché e le conseguenze. Se
 * una scheda cresce oltre le due righe, quel testo appartiene alla guida.
 */
const pageGuides = [
    {
        title: 'Persona o immobile',
        description: 'Per immobile la riga somma tutti gli intestatari: il pagante lo scegli in «Intestatario della ricevuta».',
        icon: User,
        colorVariant: 'blue' as const
    },
    {
        title: 'Automatico o manuale',
        description: 'In automatico l\'importo parte dalla rata più vecchia; in manuale «Importo versato» segue le righe.',
        icon: ArrowRightLeft,
        colorVariant: 'amber' as const
    },
    {
        title: 'Il credito si applica a mano',
        description: 'Nessun credito viene usato finché non premi «Usa credito», salvo i due casi spiegati nella guida.',
        icon: Wallet,
        colorVariant: 'emerald' as const
    },
];

const moneyOptions = ref({
    prefix: '€ ',
    suffix: '',
    thousands: '.',
    decimal: ',',
    precision: 2,
    allowBlank: false,
    masked: true
});

const {
    rawRateList,
    loadingRate,
    mode,
    priorityRataId,
    setPriorityRataId,
    getRateListByGestione,
    getTotaleDebito,
    getBilancioFinale,
    distributeGreedy,
    calculateExcess,
    creditoNecessario,
    onManualChange,
    resetAllocation: resetAllocationComposable,
    pagaTutto: pagaTuttoComposable,
    pagaScadute: pagaScaduteComposable
} = usePaymentDistribution();

const { fetchDebiti: fetchDebitiAPI, noteSolidarieta, accordo: accordoDellaPersona } = useDebitiLoader();

const searchMode = ref<'persona' | 'immobile'>('persona');
const selectedImmobileId = ref<number | null>(null);

const form = useForm({
    pagante_id: null as number | null,
    /** Coda 167, beta.40: chi ha versato davvero, se non è la posizione. Vuoto = la stessa persona. */
    versato_da_id: null as number | null,
    cassa_id: null as number | null,
    gestione_id: null as number | null,
    // Oggi nel calendario di chi usa la pagina: alle 00:30 del 01/01 `toISOString()` dava ancora il 31/12 (1.12.0-beta.3).
    data_pagamento: oggiLocale(),
    importo_totale: '' as string | number,
    descrizione: '',
    dettaglio_pagamenti: [] as any[],
    eccedenza: 0,
    related_task_id: null as number | null,
    /**
     * Coda 167, decisione 30.7: con «Versato da» e un credito della posizione, il credito si usa adesso (`true`, prima dei
     * soldi versati) o resta suo (`false`). `null` finché l'amministratore non sceglie: niente è già scelto.
     */
    credito_prima: null as boolean | null,
    /** Coda 167, decisione 30.8: la rata di chi ha versato su cui va la parte in più. */
    quota_parte_in_piu_id: null as number | null,
    /**
     * Decisione 30.11: il credito di una gestione può coprire rate di un'altra? `null` finché l'amministratore non sceglie,
     * e la domanda compare solo quando la risposta cambia qualcosa (`serveSceltaGestioni`).
     */
    credito_fra_gestioni: null as boolean | null,
    /** Decisione 30.12: la gestione dell'incasso, quando le rate pagate sono di più gestioni e il filtro è vuoto. */
    gestione_incasso_id: null as number | null,
    /**
     * L'imputazione dichiarata (decisioni 217 e 218): quando la distribuzione non segue l'ordine delle scadenze, chi ha scelto a che cosa va
     * il versamento. `null` finché l'amministratore non sceglie; dal collegamento del portale è già «indicata da chi ha versato».
     */
    imputazione_scelta: null as SceltaImputazione | null,
    imputazione_nota: '',
    /**
     * «Versamento dell'accordo»: con un accordo di rientro in corso il versamento va alle rate che l'accordo copre (prima gli interessi e le spese,
     * poi il capitale più vecchio); senza, alle rate fuori dall'accordo. Non è già scelto.
     */
    versamento_accordo: false,
    /**
     * Decisione 529: sulla rata del defunto, dopo la successione, il versamento copre il debito degli eredi (`true`) o resta al defunto (`false`). `null`
     * finché l'amministratore non sceglie: niente è già scelto.
     */
    agli_eredi: null as boolean | null,
    /**
     * Decisione 539: a chi è intestata la ricevuta del versamento dell'erede sul debito ereditato. Di serie l'erede che ha pagato; «Eredi di …» o il defunto
     * li sceglie l'amministratore. Parte al server solo quando il menu c'è (`intestatarioDaMandare`).
     */
    intestatario_ricevuta: 'erede' as IntestatarioDellaRicevuta,
});

/**
 * Decisione 529: il debito ereditato dell'erede pagante, «Debito ereditato da Ettore Fabbri». L'amministratore scrive quanto del versamento va lì (in euro,
 * come nel campo dell'importo); il resto va alle sue rate, come sempre. Solo cercando per persona: cercando per unità la riga è dell'unità, non di un erede.
 */
const ereditatoScritto = ref<Record<string, string>>({});
const debitiEreditatiDelPagante = computed<DebitoEreditatoDellIncasso[]>(() =>
    searchMode.value === 'persona' && form.pagante_id ? (props.debiti_ereditati?.[form.pagante_id] ?? []) : []);
const centesimiEreditato = computed(() => centesimiAlDebitoEreditato(debitiEreditatiDelPagante.value, ereditatoScritto.value));
/** L'importo versato, in centesimi, come lo scrive l'amministratore. */
const versatoInCentesimi = computed(() => Math.round(parseResiduoQuota(form.importo_totale) * 100));
const erroreEreditato = computed(() => debitiEreditatiDelPagante.value.length === 0 ? null
    : perchéNonVaIlDebitoEreditato(debitiEreditatiDelPagante.value, ereditatoScritto.value, versatoInCentesimi.value));
const riempiEreditato = (d: DebitoEreditatoDellIncasso) => {
    ereditatoScritto.value = { ...ereditatoScritto.value, [chiaveEreditato(d)]: tuttoNellaRiga(d, debitiEreditatiDelPagante.value, ereditatoScritto.value, versatoInCentesimi.value) };
    // Senza un importo scritto, la riga lo porta: il versamento è il debito ereditato.
    if (versatoInCentesimi.value === 0) form.importo_totale = (centesimiEreditato.value / 100).toFixed(2).replace('.', ',');
};

/** Decisione 529: il pagante è il defunto di una successione con l'arretrato agli eredi, e il versamento va sulle sue rate. */
const successioneDelPagante = computed<SuccessioneDelDefunto | null>(() => form.pagante_id ? (props.successioni_dei_defunti?.[form.pagante_id]?.[0] ?? null) : null);

const rateList = ref<Rata[]>([]);

/**
 * Coda 167, beta.40 (decisione 30): «Versato da». La persona scelta sopra resta la **posizione**, cioè il debitore: il
 * denaro chiude le sue rate, come sempre. Qui si dice chi ha versato davvero, se è un'altra persona — il compratore
 * che salda l'arretrato del venditore, il figlio che paga per la madre —, e le note dell'incasso e il suo estratto
 * conto lo scrivono. Si sceglie fra le persone del condominio, con la stessa regola del pagante.
 */
const personeVersatoDa = computed(() => (props.persone ?? []).filter(p => p.id !== form.pagante_id));
const versatoDa = computed(() => form.versato_da_id ? (props.persone ?? []).find(p => p.id === form.versato_da_id) ?? null : null);
const nomePosizione = computed(() =>
    (props.persone ?? []).find(p => p.id === form.pagante_id)?.nome
    ?? props.condomini.find((c: any) => c.id === form.pagante_id)?.nome
    ?? ''
);
// Se la posizione diventa la stessa persona scelta come «Versato da», il campo non ha più niente da dire. E cambiando
// posizione la scelta sul suo credito (30.7) va rifatta: era sul credito di un altro.
watch(() => form.pagante_id, (v) => {
    if (v !== null && v === form.versato_da_id) form.versato_da_id = null;
    form.credito_prima = null;
    form.credito_fra_gestioni = null;
    form.gestione_incasso_id = null;
    form.quota_parte_in_piu_id = null;
    sceltaParteInPiuAMano.value = false;
    creditiCliccati.clear();
    // La dichiarazione dell'imputazione è un fatto di quel versamento: non passa a un'altra persona. Per chi ha segnalato il pagamento dal
    // portale è già «indicata da chi ha versato».
    sceltaDalPortale = v !== null && v === paganteDelPortale;
    form.imputazione_scelta = sceltaDalPortale ? 'indicata_dal_versante' : null;
    form.imputazione_nota = '';
    form.versamento_accordo = false;
    // Decisione 529: il debito ereditato scritto e la scelta sulla rata del defunto sono di quella persona; la ricevuta torna all'erede (539).
    ereditatoScritto.value = {};
    form.agli_eredi = null;
    form.intestatario_ricevuta = 'erede';
});

/**
 * Decisione 539: «Intestatario della ricevuta» per il versamento dell'erede sul debito ereditato: già sull'erede, con gli eredi del defunto e il defunto.
 * Solo con una cifra sul debito ereditato di un defunto solo, senza la catena (`intestatariDellaRicevuta`).
 */
const opzioniIntestatario = computed(() => intestatariDellaRicevuta(nomePosizione.value, debitiEreditatiDelPagante.value, ereditatoScritto.value));
const intestatarioDaMandare = computed<IntestatarioDellaRicevuta | null>(() => opzioniIntestatario.value ? form.intestatario_ricevuta : null);

/**
 * «Indicata da chi ha versato», già scelta arrivando dal portale, vale finché la rata segnalata riceve denaro: spostato il versamento su
 * un'altra rata, la segnalazione non dice più niente e la scelta torna vuota (torna se il denaro torna lì). Una scelta fatta a mano non
 * si tocca.
 */
let sceltaDalPortale = false;
watch(() => form.dettaglio_pagamenti, (righe) => {
    if (!sceltaDalPortale || priorityRataId.value === null) return;
    const padri = new Map(rateList.value.map((r) => [r.id, r.rata_padre_id]));
    const riceve = righe.some((p) => Number(p.importo) > 0 && padri.get(p.rata_id) === priorityRataId.value);
    form.imputazione_scelta = riceve ? 'indicata_dal_versante' : null;
}, { deep: true });

/** Cambiata la scelta, la nota di prima non passa all'altra: quella di «Scelta da te» resta interna, l'altra va sulla ricevuta. */
const cambiaSceltaImputazione = () => {
    sceltaDalPortale = false;
    form.clearErrors('imputazione_nota');
    form.imputazione_nota = '';
};

/** La persona del pagamento segnalato dal portale (il collegamento porta `related_task_id`): per lei l'imputazione è già indicata. */
let paganteDelPortale: number | null = null;

const parseResiduoQuota = (value: string | number) => {
    if (typeof value === 'number') return value;
    if (!value) return 0;
    let str = String(value).replace('€', '').trim();
    if (str.includes(',')) {
        str = str.replace(/\./g, '');
        str = str.replace(',', '.');
    }
    return parseFloat(str.replace(/[^\d.-]/g, '')) || 0;
};

const hasSaldoMisto = (r: any) => {
    if (Math.abs(parseResiduoQuota(r.residuo)) < 0.01 && r.dettaglio_quote && r.dettaglio_quote.length > 1) {
        const hasDebito = r.dettaglio_quote.some((q: any) => parseResiduoQuota(q.residuo) > 0);
        const hasCredito = r.dettaglio_quote.some((q: any) => parseResiduoQuota(q.residuo) < 0);
        return hasDebito && hasCredito;
    }
    return false;
};

/** Il pregresso è la rata 0: lo dice il server (`pregresso`), non la descrizione della rata. */
const isPregresso = (r: any) => r.pregresso === true;

/**
 * Il credito che una riga mette a disposizione **di chi sta incassando**, in euro.
 *
 * La regola è una sola e vale per ogni riga, mista o pura, e ricalca esattamente quella del
 * server (`CreditoService::compensabile`), applicata però alla sola fetta del pagante:
 *
 *   netto del pagante < 0  →  si può usare |netto|
 *   netto del pagante = 0  →  se dentro c'è del credito, si può usare quello (riga «mista»)
 *   netto del pagante > 0  →  niente: il credito interno è già assorbito dal suo debito
 *
 * **Perché si guarda sempre l'intestatario.** Cercando per unità immobiliare il server
 * aggrega le quote di tutti i comproprietari (`SituazioneDebitoriaController:39-45`): una riga
 * può portare il credito di una persona e il debito di un'altra. Offrire quel credito a chi
 * sta incassando porta, a seconda di quale quota il database ha inserito per prima, o a una
 * `RuntimeException` non catturata — pagina 500, distribuzione persa — o al credito di uno
 * speso sulla ricevuta di un altro senza che lo schermo lo dichiari.
 *
 * Prima questa guardia copriva le sole righe a saldo misto, e la riga a **credito puro** —
 * il percorso più comune — restava scoperta perché si usciva su `Math.abs(netto)` prima
 * ancora di guardare il pagante.
 *
 * Senza `dettaglio_quote` o senza pagante non si può attribuire niente, e allora non si
 * offre: sul denaro altrui il ripiego prudente è non fare, non indovinare. Il payload reale
 * porta sempre il dettaglio (`SituazioneDebitoriaController:235`).
 */
const creditoRiga = (r: any): number => {
    if (!form.pagante_id || !Array.isArray(r.dettaglio_quote) || r.dettaglio_quote.length === 0) {
        return 0;
    }

    const mie = r.dettaglio_quote.filter((q: any) => q.anagrafica_id === form.pagante_id);
    if (mie.length === 0) return 0;

    const nettoPagante = mie.reduce((s: number, q: any) => s + parseResiduoQuota(q.residuo), 0);

    if (nettoPagante < -0.001) return Math.abs(nettoPagante);

    if (Math.abs(nettoPagante) < 0.001) {
        return mie
            .filter((q: any) => parseResiduoQuota(q.residuo) < 0)
            .reduce((s: number, q: any) => s + Math.abs(parseResiduoQuota(q.residuo)), 0);
    }

    return 0;
};

// Decisione 529: la parte del versamento sul debito ereditato non va alle rate: la distribuzione lavora su quello che resta.
const importoNumerico = computed(() => Math.max(0, parseResiduoQuota(form.importo_totale) - centesimiEreditato.value / 100));
/** Decisione 529: la domanda sulla rata del defunto, quando il versamento in denaro va alle sue rate. */
const mostraSceltaAgliEredi = computed(() => successioneDelPagante.value !== null && importoNumerico.value > 0
    && form.dettaglio_pagamenti.some((p: any) => Number(p.importo) > 0));
const opzioniAgliEredi = computed(() => successioneDelPagante.value === null ? []
    : scelteAgliEredi(nomePosizione.value, successioneDelPagante.value, versatoDa.value ? { id: versatoDa.value.id, nome: versatoDa.value.nome } : null));

/**
 * Coda 167, decisioni 30.7 e 30.8: le due scelte che con «Versato da» toccano all'amministratore, perché dipendono da
 * un accordo fra le persone che il programma non conosce. Senza denaro versato non c'è chi ha versato (R13): una
 * compensazione a solo credito non lascia traccia di «Versato da», e il modulo non la promette.
 */
const conVersatoDa = computed(() => !!versatoDa.value && importoNumerico.value > 0);

/** Il credito della posizione fra le righe a schermo: con «Versato da», è lì che nasce la domanda della 30.7. */
const creditoPosizione = computed(() => rateList.value.reduce((s, r) => s + creditoRiga(r), 0));
/**
 * Il credito che «Si usa adesso» include da sé: quello delle gestioni con rate da pagare a schermo (S5). Quando è meno di
 * tutto il credito, la domanda lo dice: annunciare il totale prometteva credito che non entra (reperto T8 del terzo giro).
 */
const creditoDelleGestioniConRate = computed(() => {
    const gestioni = new Set(rateList.value.filter(r => parseResiduoQuota(r.residuo) > 0).map(r => r.gestione_id));
    return rateList.value.filter(r => gestioni.has(r.gestione_id)).reduce((s, r) => s + creditoRiga(r), 0);
});
const mostraSceltaCredito = computed(() => conVersatoDa.value && creditoPosizione.value > 0);
/** «Si usa adesso»: il credito della posizione prima dei soldi versati. */
const creditoPrimaScelto = computed(() => conVersatoDa.value && form.credito_prima === true);

/** Le rate emesse di chi ha versato, fra cui va la parte in più (30.8). Arrivano dal server quando si sceglie la persona. */
const rateDiChiHaVersato = ref<Array<{ id: number; numero_rata: number | string; gestione_id: number; gestione: string | null; gestione_frase: string; scadenza: string | null; residuo: number; pagata: boolean }>>([]);
let caricamentoRateDiChiHaVersato = 0;
const caricaRateDiChiHaVersato = async (anagraficaId: number | null) => {
    const mio = ++caricamentoRateDiChiHaVersato;
    // Subito vuoto: finché il server non risponde, le rate della persona di prima non devono restare scegliibili per
    // quella nuova (S11).
    rateDiChiHaVersato.value = [];
    if (!anagraficaId) return;
    try {
        const res = await axios.get(route(generateRoute('gestionale.rate-di-chi-ha-versato'), {
            condominio: props.condominio.id,
            anagrafica_id: anagraficaId,
        }));
        // Una risposta per una persona che non è più quella scelta non deve riscrivere l'elenco.
        if (mio === caricamentoRateDiChiHaVersato) rateDiChiHaVersato.value = res.data.rate ?? [];
    } catch {
        if (mio === caricamentoRateDiChiHaVersato) rateDiChiHaVersato.value = [];
    }
};

const mostraParteInPiu = computed(() => conVersatoDa.value && form.eccedenza > 0);

/**
 * Le gestioni delle rate che l'incasso paga, col denaro o coperte dal credito: le righe a importo positivo, come le legge
 * il server (`StoreIncassoRateAction`, 30.12). Contano anche quelle del credito, perché la gestione dell'incasso intesta
 * anche la compensazione (reperto T4 del terzo giro).
 */
const gestioniPagate = computed(() => {
    const mappa = new Map<number, string>();
    form.dettaglio_pagamenti.forEach((p: any) => {
        if (p.importo <= 0) return;
        const r = rateList.value.find(rata => rata.id === p.rata_id);
        if (r && r.gestione_id != null) mappa.set(r.gestione_id, r.gestione ?? `Gestione ${r.gestione_id}`);
    });
    return Array.from(mappa, ([id, nome]) => ({ id, nome }));
});

/** Decisione 30.12: con rate di più gestioni e il filtro vuoto, la gestione dell'incasso la sceglie l'amministratore. */
const mostraSceltaGestioneIncasso = computed(() => !form.gestione_id && gestioniPagate.value.length > 1);
/** La gestione che parte al server: il filtro, o la scelta dell'amministratore quando serve. */
const gestioneDaMandare = computed(() => form.gestione_id ?? (mostraSceltaGestioneIncasso.value ? form.gestione_incasso_id : null));
watch(gestioniPagate, (g) => {
    if (form.gestione_incasso_id !== null && !g.some(x => x.id === form.gestione_incasso_id)) form.gestione_incasso_id = null;
});

/**
 * La gestione dell'incasso, come la stabilisce il server: il filtro, la scelta dell'amministratore, o la gestione unica
 * delle rate pagate, col denaro o col credito (`StoreIncassoRateAction`, 30.12). È lì che la parte in più resta senza
 * chiedere.
 */
const gestioneIncasso = computed<number | null>(() => {
    if (form.gestione_id) return form.gestione_id;
    if (form.gestione_incasso_id) return form.gestione_incasso_id;
    return gestioniPagate.value.length === 1 ? gestioniPagate.value[0].id : null;
});

/**
 * La proposta della 30.8, la stessa del server: la prima rata ancora da pagare nella gestione dell'incasso, altrimenti
 * l'ultima di quella gestione. Mai una rata di un'altra gestione: quella si sceglie a mano, ed è la conferma.
 */
const propostaParteInPiu = computed<number | null>(() => {
    const nellaGestione = rateDiChiHaVersato.value.filter(q => q.gestione_id === gestioneIncasso.value);
    return nellaGestione.find(q => !q.pagata)?.id ?? nellaGestione[nellaGestione.length - 1]?.id ?? null;
});
const sceltaParteInPiuAMano = ref(false);

/**
 * Le righe di credito che l'amministratore ha cliccato con «Usa credito». Con «Versato da» sono le sole che entrano,
 * insieme a quelle che include «Si usa adesso»: il credito che il link includeva da sé, o che «si usa adesso» aveva
 * incluso, esce appena la scelta cambia — «Resta a X» deve dire il vero anche se la posizione ha altro debito
 * (trovato a video il 01/10/2026; decisione 30.13 per il link). Esce anche quando «Versato da» cambia o si toglie
 * (il watcher di `versato_da_id`): una riga cliccata a mano invece resta, perché l'ha decisa una persona.
 */
const creditiCliccati = new Set<number>();

/** Decisione 30.11: la risposta del pianificatore — il credito impegnato coprirebbe rate di un'altra gestione. */
const serveSceltaGestioni = ref(false);
/**
 * La domanda si fa solo in automatico: lì il pianificatore impegna il credito. In manuale (e dopo «Paga tutto», «Paga
 * scadute», «Resetta», che passano in manuale) nessun credito resta impegnato da solo, e la risposta del ramo automatico
 * restava appesa: fascia a schermo e conferma spenta, anche su un'altra persona (reperto T6 del terzo giro). Un punto
 * solo, invece di azzerare `serveSceltaGestioni` in ogni strada che porta in manuale.
 */
const domandaFraGestioni = computed(() => mode.value === 'auto' && serveSceltaGestioni.value);
const gestioniDelCredito = ref<string[]>([]);
const altreGestioni = ref<string[]>([]);
watch(domandaFraGestioni, (serve) => { if (!serve) form.credito_fra_gestioni = null; });
const rataParteInPiu = computed(() => rateDiChiHaVersato.value.find(q => q.id === form.quota_parte_in_piu_id) ?? null);
const parteInPiuFuoriGestione = computed(() => !!rataParteInPiu.value && rataParteInPiu.value.gestione_id !== gestioneIncasso.value);
const opzioniParteInPiu = computed(() => rateDiChiHaVersato.value.map(q => ({
    id: q.id,
    etichetta: `Rata ${q.numero_rata} · ${q.gestione ?? ''} · ${q.scadenza ?? ''} · ${q.pagata ? 'pagata' : `da pagare ${euro(q.residuo)}`}`,
})));

/**
 * Perché «Conferma incasso» è spento, quando lo è per una scelta che manca. `null` se non manca niente. Il server
 * rifiuterebbe comunque: qui si evita il giro, e si dice cosa fare.
 */
const sceltaMancante = computed<string | null>(() => {
    if (erroreEreditato.value) {
        return erroreEreditato.value;
    }
    if (mostraSceltaAgliEredi.value && form.agli_eredi === null) {
        return fraseDelDebitoPassato(nomePosizione.value, successioneDelPagante.value!);
    }
    if (domandaFraGestioni.value && form.credito_fra_gestioni === null) {
        return 'Scegli se il credito resta sulla sua gestione o passa anche alle altre.';
    }
    if (mostraSceltaGestioneIncasso.value && !form.gestione_incasso_id) {
        return 'Questo incasso paga rate di più gestioni: scegli a quale gestione va.';
    }
    if (mostraSceltaCredito.value && form.credito_prima === null) {
        return `Scegli cosa fare del credito di ${nomePosizione.value}: resta suo, o si usa adesso.`;
    }
    if (mostraParteInPiu.value && versatoDa.value && !versatoDa.value.ha_rate) {
        return `Registra solo il debito: ${versatoDa.value.nome} non ha rate qui su cui mettere la parte in più.`;
    }
    if (mostraParteInPiu.value && !form.quota_parte_in_piu_id) {
        return `Scegli su quale rata di ${versatoDa.value?.nome ?? ''} va la parte in più.`;
    }
    return imputazioneMancante(esitoOrdine.value, form.imputazione_scelta, form.imputazione_nota);
});

/**
 * L'ordine delle scadenze (decisioni 217 e 218). Il server lo calcola, una volta: qui si chiede se la distribuzione a schermo lo segue, poco
 * dopo che cambia e comunque prima di salvare. La risposta vale solo per la distribuzione per cui è stata chiesta (la firma): una risposta
 * per una distribuzione cambiata nel frattempo, o arrivata dopo una più recente, non si usa.
 */
const datiOrdine = () => ({
    pagante_id: form.pagante_id,
    versato_da_id: form.versato_da_id,
    gestione_id: gestioneDaMandare.value,
    importo_totale: parseFloat(Number(importoNumerico.value).toFixed(2)),
    eccedenza: form.eccedenza,
    credito_prima: form.credito_prima,
    credito_fra_gestioni: form.credito_fra_gestioni,
    dettaglio_pagamenti: form.dettaglio_pagamenti,
    versamento_accordo: form.versamento_accordo,
});
const firmaCorrente = computed(() => firmaOrdine(datiOrdine()));
const rispostaOrdine = ref<{ firma: string; risposta: RispostaOrdine | null; fallita: boolean } | null>(null);
const verificandoOrdine = ref(false);
let richiestaOrdine = 0;
let attesaOrdine: ReturnType<typeof setTimeout> | null = null;

/** La risposta che vale per la distribuzione a schermo, o null. */
const ordineCorrente = computed(() => rispostaOrdine.value?.firma === firmaCorrente.value ? rispostaOrdine.value : null);
const esitoOrdine = computed<RispostaOrdine | null>(() => ordineCorrente.value?.risposta ?? null);
const verificaOrdineFallita = computed(() => ordineCorrente.value?.fallita === true);
// Con la verifica fallita la scelta si mostra lo stesso, facoltativa: chi sa a che cosa va il versamento lo può dire, e il server la usa se
// la distribuzione si discosta.
const mostraSceltaImputazione = computed(() => esitoOrdine.value?.esito === 'fuori_ordine' || verificaOrdineFallita.value);
// La D della 1230: lo schema della rata più vecchia lasciata aperta; con un accordo di rientro resta la frase.
const schedaOrdine = computed(() => schedaFuoriOrdine(esitoOrdine.value, euroDaCentesimi, (rataId) => rateList.value.some((r) => r.rata_padre_id === rataId), versatoDa.value?.nome ?? null));
/** «Mostrala nell'elenco»: toglie il filtro della gestione, e la rata torna fra le righe. */
const mostraLaRataAperta = () => { form.gestione_id = null; };
/** Il motivo del pulsante spento detto una volta: quando è la domanda dell'ordine, lo dice già il riquadro sopra (1230 (2)). */
const sceltaMancanteDaDire = computed(() => (mostraSceltaImputazione.value && sceltaMancante.value !== null
    && sceltaMancante.value === imputazioneMancante(esitoOrdine.value, form.imputazione_scelta, form.imputazione_nota) ? null : sceltaMancante.value));
const testoFuoriOrdine = computed(() => fraseFuoriOrdine(esitoOrdine.value, euroDaCentesimi, (rataId) => rateList.value.some((r) => r.rata_padre_id === rataId), versatoDa.value?.nome ?? null,
    !!accordoDellaPersona.value));

const verificaOrdine = async (): Promise<RispostaOrdine | null> => {
    if (attesaOrdine) { clearTimeout(attesaOrdine); attesaOrdine = null; }
    const firma = firmaCorrente.value;
    if (!form.pagante_id || form.dettaglio_pagamenti.length === 0) {
        rispostaOrdine.value = null;
        return null;
    }
    const mia = ++richiestaOrdine;
    verificandoOrdine.value = true;
    try {
        // Con un limite di attesa: una risposta che non arriva diventa «non verificata», e il pulsante non resta spento.
        const r = await axios.post(route(generateRoute('gestionale.movimenti-rate.ordine'), props.condominio.id), datiOrdine(), { timeout: 15000 });
        // Solo l'ultima richiesta, e solo se la distribuzione è ancora quella per cui è partita.
        if (mia === richiestaOrdine && firma === firmaCorrente.value) rispostaOrdine.value = { firma, risposta: r.data as RispostaOrdine, fallita: false };
    } catch {
        if (mia === richiestaOrdine && firma === firmaCorrente.value) rispostaOrdine.value = { firma, risposta: null, fallita: true };
    } finally {
        if (mia === richiestaOrdine) verificandoOrdine.value = false;
    }

    return firma === firmaCorrente.value ? (rispostaOrdine.value?.risposta ?? null) : null;
};

watch(firmaCorrente, () => {
    if (attesaOrdine) clearTimeout(attesaOrdine);
    attesaOrdine = setTimeout(() => { attesaOrdine = null; verificaOrdine(); }, 400);
});
onBeforeUnmount(() => { if (attesaOrdine) clearTimeout(attesaOrdine); });

const totalAllocato = computed(() => {
    return form.dettaglio_pagamenti.reduce((sum, p) => sum + p.importo, 0);
});
/** Decisione 538: con una parte sul debito ereditato, lo spaccato e il totale che li somma (in centesimi); null senza, e resta il totale delle rate. */
const spaccatoAllocato = computed(() => spaccatoDellAllocato(totalAllocato.value, centesimiEreditato.value));

const totaleDebito = computed(() => getTotaleDebito(rateList.value));
const bilancioFinale = computed(() => getBilancioFinale(totaleDebito.value, importoNumerico.value));
const showOnlyOverdue = ref(false);
const intentUsaCredito = ref(false);

/** Acceso quando si clicca «Usa credito» ma il contante copre già tutto: un click che non fa
 *  niente va spiegato, o sembra che il programma si sia bloccato. */
const creditoSenzaScoperto = ref(false);

/** Le righe il cui credito l'amministratore ha esplicitamente tolto, per id. Vedi `toggleCredito`. */
const creditiRifiutati = ref(new Set<number>());

const hasSaldoPregressoInLista = computed(() => {
    // Stesso criterio del pulsante: la fascia verde «Situazione pregressa regolare» non deve
    // accendersi proprio dove c'è del credito da compensare.
    return rateList.value.some(r => isPregresso(r) || creditoRiga(r) > 0);
});

/**
 * C'è, fra i debiti caricati, almeno una riga da cui il credito si possa davvero prendere.
 * Attenzione: qui NON si può leggere `selezionata` — quella vive sui cloni prodotti da
 * `getRateListByGestione`, non su queste righe grezze. Vedi `creditoSelezionato`.
 * È la domanda a cui il banner della richiesta di compensazione deve rispondere prima di
 * dire all'amministratore cosa fare.
 *
 * Si legge `rawRateList` e non `rateList`: la seconda è **filtrata** per gestione e per
 * «mostra scadute». Bastava un filtro perché il banner dichiarasse «non risulta alcun credito
 * disponibile: la richiesta non può essere soddisfatta» mentre il credito c'era ed era solo
 * nascosto — e su quella frase una segnalazione legittima si chiude per errore.
 */
const creditoInLista = computed(() => rawRateList.value.some(r => creditoRiga(r) > 0));

/**
 * C'è del credito **effettivamente selezionato** in questo momento.
 *
 * Il banner deve leggere questo, non un flag che ricorda di aver fatto la selezione una
 * volta: la lista si ricostruisce a ogni cambio di gestione, filtro o modalità di ricerca —
 * `getRateListByGestione` clona le righe e `useDebitiLoader` le rimette tutte a
 * `selezionata: false` — e il credito resta in elenco mentre la selezione sparisce. Dedurre
 * l'azione dalla sola presenza del credito faceva dire al banner «è già stato selezionato»
 * davanti a zero importi da verificare.
 */
const creditoSelezionato = computed(() =>
    rateList.value.some(r => creditoRiga(r) > 0 && r.selezionata)
);

/**
 * Il credito è fra le righe che si vedono **adesso**. Diverso da `creditoInLista`, che guarda
 * tutto quello che è stato caricato: fra i due c'è il filtro per gestione e «mostra scadute».
 * Tenerli distinti serve a dire all'amministratore la cosa giusta — «cliccalo» quando la riga
 * c'è, «togli il filtro» quando esiste ma è nascosta, «non ne ha» solo quando è vero.
 */
const creditoVisibile = computed(() => rateList.value.some(r => creditoRiga(r) > 0));

/**
 * L'auto-selezione si fa **una volta sola per condòmino**, altrimenti riselezionerebbe da
 * sé una riga che l'amministratore ha appena deselezionato. Si azzera insieme alla
 * richiesta: vedi `dimenticaRichiestaCompensazione()`.
 */
const creditoAutoApplicato = ref(false);

/**
 * La richiesta di compensazione appartiene a **un** condòmino e a **una** schermata. Quando
 * si cambia persona, si cambia modo di ricerca o si è finito di registrare, quella richiesta
 * non descrive più ciò che si ha davanti — e un avviso che racconta la richiesta di Rossi
 * sopra la posizione contabile di Bianchi è peggio di nessun avviso.
 */
const dimenticaRichiestaCompensazione = () => {
    intentUsaCredito.value = false;
    creditoAutoApplicato.value = false;
};

// --- Spaccato del credito per gestione -----------------------------------
// Il credito di una gestione copre da sé solo le rate della sua; su un'altra solo con la scelta
// dell'amministratore (decisione 30.11): può esserci un accordo condominiale che lo autorizza, e
// il server la pretende quando cambierebbe il risultato. Lo spaccato serve a vederlo.

const spaccatoCreditoDisponibile = computed(() => {
    const mappa = new Map<number, { nome: string; importo: number }>();
    rateList.value.forEach(r => {
        // `creditoRiga` e non il residuo netto: altrimenti la striscia del credito non
        // elenca quello delle righe a saldo misto, e tre righe più sotto c'è un pulsante che
        // offre di spenderlo.
        const disponibile = creditoRiga(r);
        if (disponibile <= 0 || r.gestione_id == null) return;
        const prev = mappa.get(r.gestione_id);
        mappa.set(r.gestione_id, {
            nome: r.gestione,
            importo: (prev?.importo ?? 0) + disponibile,
        });
    });
    return Array.from(mappa.values());
});

// La conferma fra gestioni non è più una casella misurata sugli insiemi: è la scelta della decisione 30.11, che il
// pianificatore chiede quando cambierebbe gli importi (`serveSceltaGestioni`, più sotto). La casella guardava solo se una
// rata della gestione del credito era fra quelle pagate, e bastava quella perché il credito passasse di gestione senza
// chiedere niente (reperto S1 del rigiro della Fase 1-bis della 1.11.0-beta.40).

const previewContabile = computed(() => {
    const pagamenti = form.dettaglio_pagamenti;
    const importo = importoNumerico.value;
    const eccedenza = form.eccedenza;

    if (pagamenti.length === 0 && importo <= 0) {
        return { hasData: false, righe: [], anticipo: 0, allocato_rate: 0, totale_versato: 0 };
    }

    const righePagate = pagamenti.map(p => {
        const r = rateList.value.find(rate => rate.id === p.rata_id);
        if (!r) return null;

        // Il verso lo dice l'IMPORTO, non il residuo della riga: un importo negativo è un
        // prelievo di credito, sempre. Dedurlo dal residuo sbagliava proprio sulle righe a
        // saldo misto, dove il netto vale zero: si prendeva il ramo debito e l'ultima
        // schermata prima della conferma scriveva «Resta da pagare» su una rata che sarebbe
        // stata lasciata a saldo zero. È l'unico punto in cui l'amministratore verifica
        // prima di scrivere in partita doppia.
        const isCredito = p.importo < 0;
        const baseRata = isCredito ? -creditoRiga(r) : parseResiduoQuota(r.residuo);

        let residuoDopoPagamento = 0;
        let status = '';

        if (isCredito) {
            residuoDopoPagamento = baseRata - p.importo;
            status = (residuoDopoPagamento >= -0.01) ? 'ESAURITO' : 'CREDITO_USATO';
        } else {
            residuoDopoPagamento = Math.max(0, baseRata - p.importo);
            status = (residuoDopoPagamento <= 0.01) ? 'SALDATA' : 'PARZIALE';
        }

        return {
            id: r.id,
            descrizione: r.descrizione,
            pagato: p.importo,
            status: status,
            residuo_futuro: residuoDopoPagamento,
            isCredito: isCredito,
            nonEmessa: nonEmessa(r),
        };
    }).filter(Boolean) as any[];

    return {
        // Solo con almeno una rata spuntata, anche a credito: con il solo importo scritto non c'è niente da registrare, e il server rifiuta.
        hasData: righePagate.length > 0,
        totale_versato: importo,
        allocato_rate: totalAllocato.value,
        anticipo: eccedenza,
        righe: righePagate
    };
});

/**
 * «Conferma incasso» resta spento finché non c'è niente da registrare: nessuna rata spuntata e nessuna cifra sul debito ereditato. Il motivo,
 * con le parole del server (`StoreIncassoRateRequest`), sta sotto il pulsante.
 */
const senzaRighe = computed(() => !previewContabile.value.hasData && centesimiEreditato.value === 0);

/**
 * Le rate non ancora emesse scelte nel modulo: quelle che ricevono il versamento (importo positivo) e quelle da cui si preleva il credito (importo
 * negativo). L'incasso resta permesso, e sotto le rate l'avviso dice che cosa ne segue.
 */
const nonEmesseScelte = (verso: (importo: number) => boolean) => form.dettaglio_pagamenti
    .filter((p: any) => verso(Number(p.importo)))
    .map((p: any) => rateList.value.find((r) => r.id === p.rata_id))
    .filter((r: any) => r && (!r.is_emitted || Number(r.is_emitted) === 0)) as Array<{ descrizione: string; pregresso?: boolean }>;
const rateNonEmesseSpuntate = computed(() => nonEmesseScelte((importo) => importo > 0));
const rateNonEmesseDaCuiSiPreleva = computed(() => nonEmesseScelte((importo) => importo < 0));
const avvisoNonEmessa = computed(() => avvisoRataNonEmessa(rateNonEmesseSpuntate.value, rateNonEmesseDaCuiSiPreleva.value));
/** La 1230 (1): la riga «Non ancora emessa» sta sotto ogni rata non emessa che l'incasso tocca, e l'anteprima ne ripete solo l'etichetta. */
const nonEmessa = (r: any) => !!r && (!r.is_emitted || Number(r.is_emitted) === 0);
const nonEmessaScelta = (r: any) => nonEmessa(r) && form.dettaglio_pagamenti.some((p: any) => p.rata_id === r.id && Number(p.importo) !== 0);

/**
 * Numero di serie della ricerca in corso.
 *
 * Serve perché `svuotaRicerca()` da sola non basta: azzera `rawRateList`, ma una richiesta
 * partita un istante prima per la persona precedente **non è annullata**, e quando risponde
 * riscrive l'elenco appena svuotato. Senza questo contatore la correzione trasformerebbe un
 * difetto permanente — l'elenco che non si svuota mai — in uno **intermittente**, che è la
 * versione peggiore: dipende dalla latenza, non si riproduce a comando, e chi lo segnala non
 * viene creduto.
 */
let ricercaCorrente = 0;

const fetchDebiti = async (params: { anagrafica_id?: number | null; immobile_id?: number | null }) => {
    const mia = ++ricercaCorrente;
    loadingRate.value = true;
    try {
        const result = await fetchDebitiAPI(
            (name: string, params: any) => route(generateRoute(name), params),
            props.condominio.id,
            params,
        );

        // Una ricerca più recente ha già vinto: questa risposta descrive una persona o un'unità
        // che non è più a schermo, e assegnarla farebbe ricomparire da sola la lista svuotata.
        if (mia !== ricercaCorrente) return;

        rawRateList.value = result as Rata[];
    } finally {
        if (mia === ricercaCorrente) loadingRate.value = false;
    }
};

/**
 * Riporta la ricerca allo stato «nessuno selezionato».
 *
 * Nasce nella beta.49 dalla segnalazione «se cancelli l'anagrafica con la x, la card di destra
 * non si resetta». La causa: l'unica riga che sa svuotare l'elenco è `fetchDebiti`, e i due
 * watcher che la chiamano hanno una guardia sul valore non nullo (`&& newVal`). Con la x il
 * watcher parte, azzera l'allocazione e **ridistribuisce l'importo ancora digitato sulle righe
 * dell'ex pagante** — ma non ricarica niente, e `rawRateList` resta quella di prima.
 *
 * I casi rotti erano quattro, non uno, e il segnalato non era il peggiore:
 *
 * - **x sull'unità immobiliare**: il watcher era un no-op assoluto. `pagante_id` resta
 *   valorizzato, quindi «Conferma incasso» **resta acceso** e si può inviare un payload con le
 *   rate di un'unità che non è più a schermo.
 * - **x sull'intestatario** (modalità immobile): l'elenco deve restare — è dell'unità, non della
 *   persona — ma `creditiRifiutati` sopravviveva al cambio di intestatario, contro quanto
 *   dichiara il commento di `toggleCredito`.
 * - **x sul filtro gestione**: la lista viene riclonata e l'allocazione a schermo torna a zero,
 *   ma `syncForm()` vive dentro `runDistribution()`, che parte solo con importo maggiore di zero.
 *   Su una compensazione a solo credito il payload conservava le righe della lista precedente.
 *
 * ⚠️ Non azzera `pagante_id` né `selectedImmobileId`: la scelta di quale dei due togliere resta a
 * chi chiama, ed è ciò che permette di svuotare l'intestatario **senza** perdere l'elenco
 * dell'unità. Restano fuori anche cassa, data, causale, `related_task_id`, il filtro gestione,
 * «Mostra scadute» e `mode`: descrivono il movimento o una preferenza dell'operatore, non la
 * persona, e perderli a ogni x sarebbe un fastidio quotidiano.
 */
const svuotaRicerca = () => {
    ricercaCorrente++;
    dimenticaRichiestaCompensazione();
    setPriorityRataId(null);
    creditoSenzaScoperto.value = false;
    creditiRifiutati.value.clear();
    rawRateList.value = [];

    // L'importo si azzera per **sicurezza**, non per pulizia: era di quella ricerca. Lasciandolo, in modalità immobile
    // togliere l'unità lascerebbe `pagante_id` valorizzato e un anticipo scritto sopra un elenco vuoto.
    // Il prezzo è che si perde anche `prefill_importo` arrivato dal link della segnalazione —
    // riselezionando la stessa persona l'elenco torna, l'importo no.
    form.importo_totale = '';
    form.dettaglio_pagamenti = [];
    form.eccedenza = 0;

    // Coda 167: le scelte fatte per la persona di prima non valgono per quella dopo (S11).
    form.credito_fra_gestioni = null;
    form.gestione_incasso_id = null;
    form.quota_parte_in_piu_id = null;
    sceltaParteInPiuAMano.value = false;
    creditiCliccati.clear();
};

/**
 * «Usa credito» su una riga.
 *
 * La distribuzione del credito vive in **un posto solo**, il ramo automatico di
 * `runDistribution` (`pianificaCoperture`): quando si clicca in modalità manuale la pagina passa
 * in automatica e lascia fare a quello.
 *
 * Perché non si applica il credito a mano qui. Ci abbiamo provato, e quel ciclo ha prodotto
 * difetti per tre revisioni di fila — sempre nuovi, sempre nati dall'interazione con l'altra
 * metà della pagina: impegnava il credito senza pagare nessun debito (il motore lo prelevava e
 * lo riaccreditava, giro a vuoto); impegnava più del dovuto con due click; lasciava i debiti
 * coperti quando lo si toglieva; e faceva registrare come contante, alla prima modifica a mano,
 * denaro che in cassa non era mai entrato. Il difetto non era in nessuna di quelle righe: era
 * nel fatto che la stessa logica esistesse in due posti, di cui uno dentro un gestore di click,
 * in una modalità il cui modello è «i numeri li scrive l'amministratore».
 *
 * Il totale versato non si perde — è `form.importo_totale` e resta dov'è. Cambia la
 * ripartizione fra le righe, che l'automatico rifà per urgenza; e il passaggio si vede, perché
 * l'indicatore auto/manuale è a schermo e si può tornare indietro.
 */
const toggleCredito = (rata: Rata) => {
    const attivo = !rata.selezionata;

    // Se il contante copre già tutti i debiti, quel credito non ha niente da fare. Commutare
    // in automatica cancellerebbe la ripartizione decisa a mano — per esempio dopo «Paga
    // scadute» — senza applicare un centesimo: si dice, e non si tocca niente.
    if (attivo && mode.value === 'manual' && !creditoPrimaScelto.value
        && creditoNecessario(rateList.value, importoNumerico.value, creditoRiga(rata)) <= 0) {
        creditoSenzaScoperto.value = true;
        return;
    }

    rata.selezionata = attivo;

    // Il rifiuto vive FUORI dalle righe.
    //
    // `getRateListByGestione` riclona da `rawRateList` a ogni cambio di gestione o del filtro
    // «mostra scadute»: un flag scritto sul clone sparirebbe lì, riaprendo l'auto-inclusione e
    // riapplicando da sé un credito che l'amministratore aveva tolto. Scriverlo sulla riga
    // grezza è peggio: `rawRateList` è osservata in profondità, e mutarla fa ricostruire la
    // lista e perdere ogni selezione.
    //
    // Un insieme di id a parte non ha nessuno dei due problemi. Si svuota al cambio di pagante,
    // dove è giusto che si svuoti: il rifiuto di un condòmino non riguarda un altro.
    if (attivo) creditiRifiutati.value.delete(rata.id);
    else creditiRifiutati.value.add(rata.id);
    if (attivo) creditiCliccati.add(rata.id);
    else creditiCliccati.delete(rata.id);
    if (!attivo) rata.da_pagare = 0;

    if (mode.value === 'manual') mode.value = 'auto';

    runDistribution();
};

const runDistribution = async () => {
    // Qualunque ridistribuzione rimette in discussione «non c'è nulla da compensare»: il banner
    // descrive uno stato, non un evento, e lasciarlo acceso dopo che l'amministratore ha
    // abbassato l'importo — cioè dopo aver fatto quello che il banner stesso suggerisce —
    // significa contraddirlo.
    creditoSenzaScoperto.value = false;

    await nextTick();

    // 1. Troviamo la rata bersaglio
    const targetRataId = priorityRataId.value;
    const rataTarget = rateList.value.find(r =>
        // Solo `rata_padre_id`: `prefill_rata_id` è una chiave di `rate`, mentre `r.id` è
        // l'id di una `rate_quote`. Confrontarli entrambi faceva sì che, nei condomini dove
        // i due intervalli di id si sovrappongono, il credito venisse puntato su una rata
        // diversa da quella promessa dal widget.
        (r.rata_padre_id === targetRataId) &&
        parseResiduoQuota(r.residuo) > 0
    );

    // 2. Individuiamo le righe di credito attive: qualsiasi riga con residuo
    //    negativo (saldo iniziale a credito, anticipo o strapagamento emerso).
    const isInboxMode = priorityRataId.value !== null && rataTarget !== undefined;

    // Coda 167, decisione 30.7: con «Versato da» il credito della posizione non entra da solo — né dal link, né in
    // automatico — finché l'amministratore non ha scelto. Con «si usa adesso» entra da sé il credito di ogni gestione che
    // ha debiti a schermo (S5): poi il pianificatore lo usa solo sulle rate della sua gestione, salvo la scelta (30.11).
    // Con «Versato da» non vale nemmeno il ramo del link: si paga dalla rata più vecchia, come chiede la 30.7 b (S4).
    const gestioniConDebiti = new Set(rateList.value.filter(r => parseResiduoQuota(r.residuo) > 0).map(r => r.gestione_id));
    const ramoDelLink = isInboxMode && !conVersatoDa.value;
    // L'auto-inclusione della modalità «arrivo da un link» si ferma alla gestione della rata
    // bersaglio. Il credito di un'altra gestione lo decide l'amministratore (30.11).
    // Una riga scelta a mano resta sempre inclusa: lì la decisione l'ha presa una persona.
    const righeCredito = rateList.value.filter(r => {
        if (creditoRiga(r) <= 0) return false;
        if (creditiCliccati.has(r.id)) return true;

        // L'auto-inclusione serve a precompilare quando si arriva da un link, non a
        // sovrascrivere una decisione presa. Senza `creditoRifiutato` il click che toglie il
        // credito veniva annullato e il pulsante tornava verde da solo:
        // nella pagina non c'era modo di non usarlo.
        if (creditiRifiutati.value.has(r.id)) return false;
        if (conVersatoDa.value) return form.credito_prima === true && gestioniConDebiti.has(r.gestione_id);
        if (r.selezionata) return true;
        return ramoDelLink && r.gestione_id === rataTarget!.gestione_id;
    });

    if (mode.value === 'auto') {
        // Le coperture le calcola il pianificatore (`pianoCreditoIncasso.ts`), lo specchio di quello del server: le
        // rate dalla più vecchia, il credito di una gestione solo sulla sua salvo scelta, centesimi interi. Dal link,
        // senza «Versato da», si copre la sola rata della segnalazione e il resto è parte in più, come sempre.
        const centesimi = (euro: number) => Math.round(euro * 100);
        const soloRataDelLink = ramoDelLink && righeCredito.length > 0;
        // L'ordine con un accordo di rientro in corso, come il server (`OrdineImputazione::esito`): senza la scelta la parte di ogni rata fuori
        // dall'accordo; con «Versamento dell'accordo» prima la parte dentro, nell'ordine dell'accordo (prima gli interessi e le spese), poi la parte
        // fuori nell'ordine di sempre. Una rata coperta in parte ha due posti: la seconda chiave è il suo id con il segno meno.
        const parti = (r: Rata) => {
            const residuo = centesimi(parseResiduoQuota(r.residuo));
            const dentro = Math.min(residuo, centesimi(r.in_accordo ?? 0));
            return { dentro, fuori: residuo - dentro };
        };
        const conDebito = rateList.value.filter(r => parseResiduoQuota(r.residuo) > 0);
        const fila: Array<{ chiave: number; residuo: number; gestione: number | null }> = [
            ...(form.versamento_accordo
                ? conDebito.filter(r => parti(r).dentro > 0).sort((a, b) => (a.ordine_accordo ?? 0) - (b.ordine_accordo ?? 0))
                    .map(r => ({ chiave: r.id, residuo: parti(r).dentro, gestione: r.gestione_id ?? null }))
                : []),
            ...conDebito.filter(r => parti(r).fuori > 0)
                .map(r => ({ chiave: form.versamento_accordo ? -r.id : r.id, residuo: parti(r).fuori, gestione: r.gestione_id ?? null })),
        ];
        const esito = pianificaCoperture(
            soloRataDelLink ? [{ chiave: rataTarget!.id, residuo: centesimi(parseResiduoQuota(rataTarget!.residuo)), gestione: rataTarget!.gestione_id ?? null }] : fila,
            righeCredito.map(r => ({ chiave: r.id, disponibile: centesimi(creditoRiga(r)), gestione: r.gestione_id ?? null })),
            centesimi(importoNumerico.value),
            soloRataDelLink ? true : creditoPrimaScelto.value,
            form.credito_fra_gestioni,
        );

        rateList.value.forEach(r => {
            if (parseResiduoQuota(r.residuo) > 0) {
                const coperto = (esito.copertura[r.id] ?? 0) + (esito.copertura[-r.id] ?? 0);
                r.da_pagare = coperto / 100;
                r.selezionata = coperto > 0;
            } else if (creditoRiga(r) > 0) {
                // Selezionata solo se qualcosa è stato davvero impegnato: il pulsante verde «Credito applicato» su
                // un'allocazione di zero dichiarerebbe un'operazione che non avviene.
                const usato = esito.creditoUsato[r.id] ?? 0;
                r.da_pagare = usato > 0 ? -(usato / 100) : 0;
                r.selezionata = usato > 0;
            }
        });

        form.eccedenza = esito.eccedenza / 100;
        serveSceltaGestioni.value = esito.serveScelta;
        const nomeGestione = (id: number | null | undefined) => rateList.value.find(r => r.gestione_id === id)?.gestione ?? 'un\'altra gestione';
        const idCredito = new Set(righeCredito.map(r => r.gestione_id));
        gestioniDelCredito.value = [...idCredito].map(nomeGestione);
        altreGestioni.value = [...gestioniConDebiti].filter(g => !idCredito.has(g)).map(nomeGestione);
    } else {
        // Il **solo** contante: le righe di credito portano un `da_pagare` negativo e sono
        // quindi già scontate dentro l'allocato che `calculateExcess` sottrae. Qui prima si
        // sommava anche il credito, e l'eccedenza usciva `contante + 2·credito − allocato`.
        // Non era un numero storto e basta: la guardia del server rifiutava, il controller
        // non catturava, e l'amministratore si prendeva un 500 perdendo la compilazione.
        form.eccedenza = calculateExcess(rateList.value, importoNumerico.value);
    }

    rateList.value = [...rateList.value];
    syncForm();
};

const distributeAuto = () => {
    runDistribution();
};

/** «Versamento dell'accordo» scelto o tolto: la distribuzione torna automatica sul perimetro nuovo. */
const cambiaVersamentoAccordo = (v: boolean) => {
    form.versamento_accordo = v;
    mode.value = 'auto';
    if (rateList.value.length > 0) runDistribution();
};

const handleManualChange = (rata: any, val: string | number) => {
    // 🟢 FIX: Ignoriamo l'evento se siamo in auto per evitare race conditions al mount
    if (mode.value === 'auto') return;

    onManualChange(rata, val.toString());

    // TUTTE le righe, comprese quelle a credito, che portano un `da_pagare` negativo.
    //
    // `importo_totale` è il CONTANTE che entra in cassa. Sommando le sole righe a residuo
    // positivo ci finiva dentro anche la parte coperta dal credito, che in cassa non è mai
    // entrata: dopo aver applicato un credito bastava ritoccare a mano una riga per registrare
    // un incasso di denaro mai ricevuto. E il controllo del server non lo intercettava — la
    // riga a credito è negativa, la differenza usciva come anticipo, l'identità
    // `importo_totale = somma righe + eccedenza` tornava. Quadrava, ed era falso.
    //
    // Sommando anche i negativi resta il netto: quanto l'amministratore ha davvero in mano.
    // In manuale non esistono righe a credito impegnate — `toggleMode` le rilascia entrando —
    // quindi questa somma è già il contante e non serve nessuna correzione di segno. Ci era
    // stato un ciclo che riduceva il credito quando il netto scendeva sotto zero: è stato tolto
    // insieme alla causa, perché girando a ogni tasto consumava il credito in modo irreversibile.
    const nuovoTotaleVersato = rateList.value.reduce(
        (sum, r) => sum + (parseResiduoQuota(r.da_pagare) || 0),
        0,
    );

    form.importo_totale = nuovoTotaleVersato;
    calculateExcessOnly();
    syncForm();
};

const calculateExcessOnly = () => { form.eccedenza = calculateExcess(rateList.value, importoNumerico.value); };
const toggleMode = () => {
    mode.value = mode.value === 'auto' ? 'manual' : 'auto';

    if (mode.value === 'auto') {
        distributeAuto();
        return;
    }

    // Passando in MANUALE il credito impegnato viene rilasciato.
    //
    // I due meccanismi di allocazione — automatico con il credito, manuale riga per riga — non
    // compongono: finché una riga a credito resta impegnata mentre si edita a mano, ogni
    // combinazione produce un numero sbagliato. Il campo importo è `:lazy="false"`, quindi
    // `handleManualChange` gira a OGNI TASTO: un valore transitorio più basso del credito
    // impegnato lo consumava per sempre, e ridigitando la cifra giusta il credito non tornava —
    // il contante dichiarato finiva per includere denaro mai ricevuto, con l'identità del
    // server che tornava lo stesso.
    //
    // Chi vuole il credito torna in automatica e lo riapplica: una strada sola, come per la
    // sua distribuzione.
    rateList.value.forEach(r => {
        if ((parseResiduoQuota(r.da_pagare) || 0) < 0) {
            r.da_pagare = 0;
            r.selezionata = false;
        }
    });

    // E si ridistribuisce il SOLO contante. Rilasciare il credito senza rilasciare ciò che
    // copriva era mezzo lavoro: l'importo restava scritto sulla riga a debito, e con zero
    // contante la pagina mostrava «Allocato: 150,00» con «Conferma incasso» attivo su un
    // payload che il server rifiuta — l'identità `importo_totale = somma righe + eccedenza`
    // non torna. Quello che resta allocato dev'essere solo quello che il contante copre.
    form.eccedenza = distributeGreedy(rateList.value, importoNumerico.value);
    syncForm();
};

const resetAllocation = () => {
    form.importo_totale = '';
    resetAllocationComposable(rateList.value);
    rateList.value = [...rateList.value];
    calculateExcessOnly();
    syncForm();
};

const pagaTutto = () => {
    const somma = pagaTuttoComposable(rateList.value);
    form.importo_totale = somma;
    calculateExcessOnly();
    syncForm();
};

const pagaScadute = async () => {
    mode.value = 'manual';
    const somma = pagaScaduteComposable(rateList.value, form.versamento_accordo);
    form.importo_totale = somma;
    rateList.value = [...rateList.value];
    await nextTick();
    calculateExcessOnly();
    syncForm();
};

const syncForm = () => {
    // 🟢 FIX: Formattazione perfetta a 2 decimali per evitare errori 500
    form.dettaglio_pagamenti = rateList.value
        .filter(r => typeof r.da_pagare === 'number' && r.da_pagare !== 0)
        .map(r => ({
            rata_id: r.id,
            importo: parseFloat(Number(r.da_pagare).toFixed(2))
        }));
};

const toggleSearchMode = (newMode: 'persona' | 'immobile') => {
    if (searchMode.value !== newMode) {
        searchMode.value = newMode;

        // Passa per `svuotaRicerca()` invece di ripetere l'elenco a mano: questo blocco aveva
        // già lo stesso buco parziale — azzerava l'importo ma **non** `dettaglio_pagamenti`,
        // quindi il payload sopravviveva al cambio di modalità.
        svuotaRicerca();
        selectedImmobileId.value = null;
        form.pagante_id = null;
    }
};

/**
 * Tutti i motivi per cui l'incasso è stato rifiutato, per la fascia sopra «Conferma incasso».
 *
 * ## Perché serve una fascia, e non bastano gli errori accanto ai campi
 *
 * Questa schermata mostrava `InputError` **solo** per `cassa_id` e `data_pagamento`. Tutto il
 * resto — la guardia di quadratura della beta.43, quella sul debito altrui della beta.48, le tre
 * sulle compensazioni a credito — tornava dal server, finiva in `form.errors` e **non compariva
 * da nessuna parte**: il pulsante sembrava semplicemente non funzionare.
 *
 * È costato mezz'ora di diagnosi con gli strumenti di sviluppo aperti, l'11/08/2026, a chi aveva
 * scritto la guardia il giorno prima. Un amministratore non ha quegli strumenti: per lui il
 * gestionale è rotto e l'incasso non si registra, senza una riga di spiegazione.
 *
 * ⚠️ Si mostra **tutto** `form.errors`, non un elenco scelto di chiavi. Un elenco scelto è
 * esattamente il meccanismo che ha prodotto il silenzio: era giusto quando è stato scritto e ha
 * smesso di esserlo alla prima guardia nuova. Qui una guardia nuova è visibile da subito, senza
 * che nessuno si ricordi di aggiungerla. Il prezzo è che i due campi con errore in linea lo
 * mostrano anche nel riepilogo: una ripetizione, contro il rischio di un rifiuto muto.
 *
 * L'unica chiave che il riepilogo non ripete è il rifiuto «apri il 2027» (decisione 1125): ha il suo riquadro, con il pulsante, sopra il riepilogo.
 */
const erroriIncasso = computed<string[]>(() =>
    Object.values(senzaDaAprire(form.errors)).filter((m): m is string => typeof m === 'string' && m.length > 0)
);

const submit = async () => {
    // L'ordine delle scadenze, prima di salvare: se il modulo non ha ancora la risposta per questa distribuzione, la chiede adesso. Se la
    // distribuzione si discosta e la scelta manca, non si invia: la scelta compare sopra il pulsante. Se la verifica non riesce si invia lo
    // stesso: il server rifà il calcolo e lo segna.
    if (!ordineCorrente.value) {
        const firma = firmaCorrente.value;
        await verificaOrdine();
        if (firma !== firmaCorrente.value) return;
    }
    if (imputazioneMancante(esitoOrdine.value, form.imputazione_scelta, form.imputazione_nota)) return;
    // La dichiarazione parte solo quando la distribuzione si discosta, o quando non si è potuto saperlo: con l'ordine rispettato una scelta
    // rimasta indietro non deve arrivare al server.
    const dichiarare = esitoOrdine.value?.esito === 'fuori_ordine' || verificaOrdineFallita.value;

    // 🟢 FIX: Clean total prima dell'invio
    const cleanTotal = parseFloat(Number(importoNumerico.value).toFixed(2));

    const payload = form.transform((data) => ({
        ...data,
        // Decisione 529: l'importo versato è intero; il debito ereditato ne è una parte, e parte a parte.
        importo_totale: parseFloat((cleanTotal + centesimiEreditato.value / 100).toFixed(2)),
        debito_ereditato: debitoEreditatoDaMandare(debitiEreditatiDelPagante.value, ereditatoScritto.value),
        agli_eredi: mostraSceltaAgliEredi.value ? data.agli_eredi : null,
        intestatario_ricevuta: intestatarioDaMandare.value,
        // Decisione 30.12: la gestione scelta dall'amministratore, quando il filtro è vuoto e le rate sono di più gestioni.
        gestione_id: gestioneDaMandare.value,
        imputazione_scelta: dichiarare ? data.imputazione_scelta : null,
        imputazione_nota: dichiarare && data.imputazione_scelta ? (data.imputazione_nota.trim() || null) : null,
    }));

    payload.post(route(generateRoute('gestionale.movimenti-rate.store'), props.condominio.id), {
        preserveScroll: true,
        onSuccess: () => {
            // `svuotaRicerca()` anche qui: i crediti rifiutati del condòmino appena incassato
            // restavano validi per il successivo, se gli id delle righe coincidevano.
            svuotaRicerca();
            ereditatoScritto.value = {};
            form.reset();
            mode.value = 'auto';
            searchMode.value = 'persona';
            selectedImmobileId.value = null;
        }
    });
};

let paganteIniziale: number | null = null;
watch(() => form.pagante_id, (newVal) => {
    if (paganteIniziale !== null && newVal !== paganteIniziale) {
        // La richiesta arrivata dal portale vale per il condòmino di quella segnalazione: se
        // l'amministratore cambia persona, l'avviso deve spegnersi invece di seguirlo.
        dimenticaRichiestaCompensazione();

        // E con l'avviso va spenta anche la **rata bersaglio**, che è l'altra metà di quella
        // segnalazione. `prefill_rata_id` è l'id della rata PADRE, condominiale: la lista di un
        // altro condòmino contiene quasi sempre una quota della stessa rata, quindi senza questa
        // riga `isInboxMode` resterebbe acceso e includerebbe da sé il credito del **nuovo**
        // intestatario su quella gestione, senza un clic — proprio mentre il banner che lo
        // avrebbe spiegato è appena stato spento.
        setPriorityRataId(null);

        // E soprattutto va buttata via l'allocazione: era costruita per un'altra persona.
        // Senza questo, cercando per immobile, restava una riga a importo negativo dentro
        // `form.dettaglio_pagamenti` che l'interfaccia non mostrava più — il pulsante per
        // deselezionarla sparisce insieme al credito dell'intestatario precedente — e alla
        // conferma il server o rispondeva 500 o spendeva il credito di uno per la ricevuta
        // di un altro. Ripulire è l'unica lettura onesta: la distribuzione era di qualcun altro.
        // Azzerate le righe a mano e NON con `resetAllocation` del composable: quella, come
        // prima istruzione, commuta `mode` in 'manual'. Cambiare condòmino avrebbe quindi
        // spento la distribuzione automatica senza dirlo, e da lì digitare un importo non
        // avrebbe più allocato niente.
        rateList.value.forEach(r => { r.da_pagare = 0; r.selezionata = false; });
        rateList.value = [...rateList.value];

        // E si ridistribuisce: azzerare e basta lasciava la pagina con l'importo digitato, le
        // rate in elenco e nessuna riga allocata, con «Conferma incasso» spento e nessun
        // messaggio. In ricerca per persona non si vedeva perché `fetchDebiti` ricarica la
        // lista e il watcher ridistribuisce da sé; in ricerca per immobile quel caricamento non
        // avviene, e la distribuzione restava spenta in silenzio.
        runDistribution();
    }

    // Solo i valori veri aggiornano il riferimento. Prima ci finiva anche `null`, e questo
    // **disarmava il blocco qui sopra per la selezione successiva**: dopo una x, il nominativo
    // scelto dopo veniva trattato come il primo della schermata — quello che arriva dal link
    // precompilato — e saltava del tutto il reset dell'allocazione.
    if (newVal !== null && newVal !== undefined) paganteIniziale = newVal;

    if (searchMode.value !== 'persona') return;

    if (newVal) {
        fetchDebiti({ anagrafica_id: newVal });
    } else {
        // Il caso segnalato: la x sull'anagrafica. Cercando per persona l'elenco È della
        // persona, quindi togliendola non resta niente da mostrare.
        svuotaRicerca();
    }
});

watch(selectedImmobileId, (newVal) => {
    if (searchMode.value !== 'immobile') return;

    if (newVal) {
        fetchDebiti({ immobile_id: newVal });
    } else {
        // Simmetrico, ed era il caso più grave: qui il watcher non faceva assolutamente nulla,
        // e siccome l'intestatario è un altro campo `pagante_id` restava valorizzato — con
        // «Conferma incasso» acceso sopra le rate di un'unità non più selezionata.
        svuotaRicerca();
        form.pagante_id = null;
    }
});
watch(importoNumerico, () => { if (rateList.value.length > 0) runDistribution(); });

// Coda 167: cambiando chi ha versato le due scelte vanno rifatte, e la distribuzione rifatta — il credito incluso dal
// link per la posizione esce finché non si sceglie (30.7). Esce anche il credito che aveva incluso «si usa adesso»:
// senza «Versato da» una riga selezionata resta dentro da sola, e il credito si sarebbe usato su una scelta che non
// c'è più (reperto T5 del terzo giro). Si spegne la selezione di ogni riga di credito: quelle cliccate a mano rientrano
// da `creditiCliccati`, il link rimette da sé la sua. In manuale non c'è niente da togliere: passando in manuale il
// credito impegnato esce già.
watch(() => form.versato_da_id, (id) => {
    form.credito_prima = null;
    form.credito_fra_gestioni = null;
    form.quota_parte_in_piu_id = null;
    sceltaParteInPiuAMano.value = false;
    caricaRateDiChiHaVersato(id);
    rateList.value.forEach(r => { if (creditoRiga(r) > 0) r.selezionata = false; });
    if (rateList.value.length > 0) runDistribution();
});

/** Decisione 30.11: il credito resta sulla sua gestione o passa anche alle altre. */
const scegliFraGestioni = (fra: boolean) => {
    form.credito_fra_gestioni = fra;
    form.clearErrors('credito_fra_gestioni');
    runDistribution();
};

/** «Resta» o «si usa adesso»: la scelta dell'amministratore, e subito la distribuzione che la esegue. */
const scegliCredito = (prima: boolean) => {
    form.credito_prima = prima;
    form.clearErrors('credito_prima');
    // Il credito si distribuisce in un posto solo, il ramo automatico: vedi `toggleCredito`.
    if (prima && mode.value === 'manual') mode.value = 'auto';
    runDistribution();
};

// La proposta della 30.8 segue la parte in più e la gestione dell'incasso, finché l'amministratore non sceglie a mano.
watch([propostaParteInPiu, mostraParteInPiu], () => {
    if (sceltaParteInPiuAMano.value) return;
    form.quota_parte_in_piu_id = mostraParteInPiu.value ? propostaParteInPiu.value : null;
});

watch([rawRateList, () => form.gestione_id, showOnlyOverdue], async () => {
    let list = getRateListByGestione(form.gestione_id);

    if (showOnlyOverdue.value) {
        // Le righe che il server dice scadute: la testa dell'ordine proposto, che va per scadenza (emesse o no).
        list = list.filter(r => r.scaduta === true);
    }

    if (intentUsaCredito.value && !creditoAutoApplicato.value) {
        const rataCredito = list.find(r => creditoRiga(r) > 0);
        if (rataCredito) {
            rataCredito.selezionata = true;
            creditoAutoApplicato.value = true;
        }
    }

    rateList.value = list;

    await nextTick();
    await nextTick();
    // 🟢 FIX: Triggeriamo solo se c'è un motivo valido per evitare reset non voluti
    if (importoNumerico.value > 0 || priorityRataId.value) {
        runDistribution();
    } else {
        // La lista è appena stata riclonata da `rawRateList`, quindi a schermo ogni allocazione
        // è tornata a zero: il payload deve dire la stessa cosa. `syncForm()` viveva solo dentro
        // `runDistribution()`, che qui non parte — così cambiare il filtro «Gestione» durante una
        // compensazione a solo credito (importo versato zero) lasciava dentro
        // `dettaglio_pagamenti` le righe della lista precedente, mentre la tabella le negava.
        syncForm();
    }
}, { deep: true, immediate: true });

onMounted(async () => {
    const params = new URLSearchParams(window.location.search);
    const taskId = params.get('related_task_id');
    const prefillAnagrafica = params.get('prefill_anagrafica_id');
    const prefillImporto = params.get('prefill_importo');
    const prefillDesc = params.get('prefill_descrizione');
    const prefillRataId = params.get('prefill_rata_id');

    if (params.get('intent_usa_credito') === 'true') {
        intentUsaCredito.value = true;
    }

    if (taskId) form.related_task_id = parseInt(taskId);
    // Il pagamento segnalato dal portale: chi ha versato ha detto a che cosa va (decisione 218). Prima di `pagante_id`, che lo legge.
    if (taskId && prefillAnagrafica) paganteDelPortale = parseInt(prefillAnagrafica);
    if (prefillDesc) form.descrizione = prefillDesc;
    if (prefillRataId) setPriorityRataId(parseInt(prefillRataId)); else setPriorityRataId(null);
    if (prefillImporto) form.importo_totale = parseFloat(prefillImporto);
    if (prefillAnagrafica) form.pagante_id = parseInt(prefillAnagrafica);
});
</script>

<template>
    <Head title="Nuovo incasso rate" />

    <GestionaleLayout>
        <!--
            Altezza agganciata al viewport, non a un numero fisso.

            Prima era `h-[calc(100vh-40px)] min-h-[950px]`, e quel pavimento era il difetto: sotto
            i 990 px di schermo vinceva lui, la pagina veniva inchiodata a 950 px e cominciava a
            scorrere. Su un portatile si finiva con **tre barre di scorrimento annidate** — il
            documento, la colonna sinistra e l'elenco rate — per ottenere meno spazio utile di
            quello disponibile. E un monitor da 1080p mostrava esattamente quanto un portatile,
            perché nessuno dei due poteva superare i 950 px.

            **`h` e non `min-h`, ed è un vincolo tecnico prima che estetico.** Le due colonne
            usano `lg:h-full`, cioè `height: 100%`: una percentuale contro un genitore ad altezza
            **indefinita** si risolve in `auto`. Con `min-h` le colonne smettevano quindi di
            essere limitate e crescevano a contenuto — misurato con 12 rate: la card delle rate
            arrivava a **1084 px**, la pagina a 1555, e l'elenco **non scorreva più**. Cioè
            l'opposto dell'obiettivo: invece di una finestra scorrevole sulle rate, un lenzuolo.

            Con l'altezza definita l'elenco torna a scorrere dentro la sua card, che è il
            comportamento voluto: si vedono le prime rate e si scorre lì dentro, senza muovere il
            resto della pagina. Il prezzo è che quando il **modulo** a sinistra non ci sta viene
            ritagliato e scorre lui — in ricerca per immobile, che ha un campo in più. È il male
            minore: un modulo si scorre, un elenco di rate lungo due schermi no.

            I 126 px sottratti sono misurati a video, non stimati: 64 di barra applicativa, 16 di
            spaziatura di `main`, 45 di piè di pagina, 1 di margine. Il prefisso `lg:` limita il
            vincolo al layout a due colonne;
            sotto, dove le colonne si impilano, la pagina torna a scorrere normalmente ed è giusto
            così.
        -->
        <div class="px-6 py-3 w-full flex flex-col gap-3 lg:min-h-[calc(100vh-126px)]">

            <div class="shrink-0">
                <!--
                    Senza `page-subtitle`. Diceva «registra il pagamento delle rate condominiali
                    con distribuzione automatica o manuale»: la prima metà la dice il titolo, la
                    seconda è il titolo della scheda accanto. Valeva 31 px — mezza riga di rata —
                    per ripetere due cose già scritte a dieci centimetri di distanza.
                -->
                <PageHeaderGuide
                    page-title="Nuovo incasso rate"
                    :guides="pageGuides"
                    :breadcrumbs="(breadcrumbs as any)"
                    :back-url="route(generateRoute('gestionale.movimenti-rate.index'), { condominio: props.condominio.id })"
                    back-text="Indietro"
                >
                    <template #actions>
                        <!--
                            «Guida completa» e non «Guida»: è il nome che usa
                            `FatturaRegisterNew`, la pagina di riferimento, e distingue questo
                            pannello dalle tre schede qui sotto — che sono anch'esse una guida,
                            ma di un'altra scala.
                        -->
                        <PulsanteGuida testo="Guida completa" @click="mostraGuida = true" />
                    </template>
                </PageHeaderGuide>
            </div>

            <IncassoRateGuide v-model:open="mostraGuida" />

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-3 flex-1 min-h-0">

                <!--
                    La colonna sinistra **detta l'altezza della riga**: niente `h-full`, niente
                    ritaglio. Il modulo è alto quanto serve e non scorre mai per conto suo.
                -->
                <div class="lg:col-span-4 flex flex-col bg-white rounded-xl border shadow-sm overflow-hidden">
                    <!--
                        `lg:overflow-y-auto` e non `overflow-y-auto`: da lg in su resta la valvola
                        Nessun `overflow` qui: il corpo del modulo è alto quanto il suo contenuto
                        e non ha una barra propria. L'obiettivo non era nascondere la barra —
                        era non averne bisogno.
                    -->
                    <div class="p-3 space-y-2">

                        <!--
                            L'etichetta «Cerca debiti per anagrafica o immobile» era ridondante due
                            volte: la dicono già il selettore Persona/Immobile qui sotto e
                            l'etichetta del campo successivo. Valeva 27 px, mezza riga di rata.
                        -->
                        <div>
                            <div class="grid grid-cols-2 gap-1 bg-slate-100 p-1 rounded-lg">
                                <button @click="toggleSearchMode('persona')" class="flex items-center justify-center py-1 text-xs font-medium rounded-md transition-all" :class="searchMode === 'persona' ? 'bg-white text-primary shadow-sm font-bold' : 'text-slate-500 hover:text-slate-700'">
                                    <User class="w-3.5 h-3.5 mr-1.5"/> Persona
                                </button>
                                <button @click="toggleSearchMode('immobile')" class="flex items-center justify-center py-1 text-xs font-medium rounded-md transition-all" :class="searchMode === 'immobile' ? 'bg-white text-primary shadow-sm font-bold' : 'text-slate-500 hover:text-slate-700'">
                                    <Building class="w-3.5 h-3.5 mr-1.5"/> Immobile
                                </button>
                            </div>

                            <div class="mt-2">
                                <Label class="text-[11px] uppercase text-slate-500 font-bold tracking-wider mb-1 block">
                                    {{ searchMode === 'persona' ? 'Seleziona anagrafica' : 'Seleziona unità immobiliare' }}
                                </Label>

                                <v-select
                                    v-if="searchMode === 'persona'"
                                    :options="condomini"
                                    v-model="form.pagante_id"
                                    label="nome"
                                    :reduce="(c: any) => c.id"
                                    class="w-full bg-white text-sm"
                                    placeholder="Cerca per nome o cognome..."
                                >
                                    <template #option="{ nome, indirizzo, codice_fiscale }">
                                        <div class="flex flex-col py-0.5">
                                            <span class="font-medium text-sm text-slate-800">{{ nome }}</span>
                                            <span class="text-[11px] text-slate-400 truncate">{{ indirizzo || codice_fiscale || 'Nessun dettaglio aggiuntivo' }}</span>
                                        </div>
                                    </template>
                                    <template #no-options>
                                        <span class="text-[12px] text-slate-500">Nessun condòmino corrisponde alla ricerca.</span>
                                    </template>
                                </v-select>

                                <div v-else class="space-y-2">
                                    <!-- Etichetta e ricerca: senza interno mostravano «Int. » e filtravano su quella
                                         stringa, quindi cercando il nome dell'unità la tendina rispondeva «nessun
                                         risultato». Ora ripiegano sul nome. Reperto della revisione della beta.58. -->
                                    <v-select
                                        :options="immobili"
                                        v-model="selectedImmobileId"
                                        :getOptionLabel="(i: any) => [i.interno ? `Int. ${i.interno}` : (i.nome || 'Unità'), i.descrizione].filter(Boolean).join(' - ')"
                                        :reduce="(i: any) => i.id"
                                        class="w-full bg-white text-sm"
                                        placeholder="Cerca per interno, nome o descrizione..."
                                    >
                                        <template #option="{ interno, descrizione, nome }">
                                            <div class="flex flex-col py-0.5">
                                                <span class="font-medium text-sm text-slate-800">
                                                    {{ interno ? `Interno ${interno}` : (nome || 'Unità') }}
                                                    <span v-if="descrizione" class="text-slate-500 font-normal">- {{ descrizione }}</span>
                                                </span>
                                                <span class="text-[11px] text-slate-400 truncate">{{ nome || 'Unità immobiliare' }}</span>
                                            </div>
                                        </template>
                                    
                                    <template #no-options>
                                        <span class="text-[12px] text-slate-500">Nessun risultato per questa ricerca.</span>
                                    </template>
                                </v-select>

                                    <div>
                                        <Label class="text-[11px] uppercase text-slate-500 font-bold tracking-wider mb-1 block">Intestatario della ricevuta</Label>
                                        <v-select
                                            :options="condomini"
                                            v-model="form.pagante_id"
                                            label="nome"
                                            :reduce="(c: any) => c.id"
                                            class="w-full bg-white text-sm"
                                            placeholder="A chi intesterai il pagamento?"
                                        >
                                            <template #option="{ nome, indirizzo, codice_fiscale }">
                                                <div class="flex flex-col py-0.5">
                                                    <span class="font-medium text-sm text-slate-800">{{ nome }}</span>
                                                    <span class="text-[11px] text-slate-400 truncate">{{ indirizzo || codice_fiscale || 'Nessun dettaglio aggiuntivo' }}</span>
                                                </div>
                                            </template>
                                        
                                    <template #no-options>
                                        <span class="text-[12px] text-slate-500">Nessun risultato per questa ricerca.</span>
                                    </template>
                                </v-select>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Coda 167, beta.40: chi ha versato, se non è la posizione scelta sopra. -->
                        <div v-if="form.pagante_id">
                            <Label class="text-[11px] uppercase text-slate-500 font-bold tracking-wider mb-1 block">Versato da</Label>
                            <v-select
                                :options="personeVersatoDa"
                                v-model="form.versato_da_id"
                                label="nome"
                                :reduce="(p: any) => p.id"
                                class="w-full bg-white text-sm"
                                placeholder="La stessa persona"
                            >
                                <template #option="{ nome, indirizzo, codice_fiscale }">
                                    <div class="flex flex-col py-0.5">
                                        <span class="font-medium text-sm text-slate-800">{{ nome }}</span>
                                        <span class="text-[11px] text-slate-400 truncate">{{ indirizzo || codice_fiscale || 'Nessun dettaglio aggiuntivo' }}</span>
                                    </div>
                                </template>
                                <template #no-options>
                                    <span class="text-[12px] text-slate-500">Nessuna persona del condominio corrisponde alla ricerca.</span>
                                </template>
                            </v-select>
                            <p v-if="versatoDa && conVersatoDa" class="mt-1 text-[11px] leading-snug text-sky-800">
                                Il debito resta di {{ nomePosizione }}: le note dell'incasso e l'estratto conto di {{ versatoDa.nome }} diranno chi ha versato.
                            </p>

                            <!-- Decisione 30.7: il credito della posizione. Niente è già scelto. -->
                            <div v-if="mostraSceltaCredito" class="mt-2 rounded-md border border-sky-200 bg-sky-50/60 dark:border-sky-900/50 dark:bg-sky-950/20 p-2">
                                <p class="text-[11px] leading-snug font-semibold text-sky-900 dark:text-sky-100">
                                    {{ nomePosizione }} ha {{ euro(creditoPosizione) }} di credito: si usa adesso o resta suo? Dipende da come si sono accordati.
                                </p>
                                <p v-if="creditoDelleGestioniConRate < creditoPosizione" class="mt-0.5 text-[11px] leading-snug text-sky-800 dark:text-sky-200">
                                    «Si usa adesso» include solo il credito delle gestioni che hanno rate in elenco: {{ euro(creditoDelleGestioniConRate) }}. Il resto resta suo.
                                </p>
                                <div class="mt-1.5 grid grid-cols-2 gap-1.5" role="radiogroup" :aria-label="`Il credito di ${nomePosizione}`">
                                    <button
                                        type="button"
                                        role="radio"
                                        :aria-checked="form.credito_prima === false"
                                        @click="scegliCredito(false)"
                                        class="rounded-md border px-2 py-1.5 text-left transition-colors"
                                        :class="form.credito_prima === false ? 'border-sky-600 bg-white ring-1 ring-sky-600 dark:bg-slate-900' : 'border-slate-200 bg-white hover:border-sky-300 dark:border-slate-700 dark:bg-slate-900'"
                                    >
                                        <span class="block text-xs font-semibold text-slate-800 dark:text-slate-100">Resta a {{ nomePosizione }}</span>
                                        <span class="block text-[10px] leading-snug text-slate-500">Il debito si paga prima con i soldi versati; il credito resta a {{ nomePosizione }}.</span>
                                    </button>
                                    <button
                                        type="button"
                                        role="radio"
                                        :aria-checked="form.credito_prima === true"
                                        @click="scegliCredito(true)"
                                        class="rounded-md border px-2 py-1.5 text-left transition-colors"
                                        :class="form.credito_prima === true ? 'border-sky-600 bg-white ring-1 ring-sky-600 dark:bg-slate-900' : 'border-slate-200 bg-white hover:border-sky-300 dark:border-slate-700 dark:bg-slate-900'"
                                    >
                                        <span class="block text-xs font-semibold text-slate-800 dark:text-slate-100">Si usa adesso</span>
                                        <span class="block text-[10px] leading-snug text-slate-500">Prima il credito, poi i soldi versati: la parte in più va a {{ versatoDa?.nome }}.</span>
                                    </button>
                                </div>
                                <InputError :message="form.errors.credito_prima" class="mt-1" />
                            </div>

                            <!-- Decisione 30.8: dove va la parte in più di chi ha versato. -->
                            <div v-if="versatoDa && mostraParteInPiu" class="mt-2">
                                <template v-if="versatoDa.ha_rate">
                                    <p class="text-[11px] leading-snug text-sky-800 dark:text-sky-200">
                                        La parte in più (eccedenza), {{ euro(form.eccedenza) }}, va su una rata di {{ versatoDa.nome }}: la riduce, o diventa un suo credito se è già pagata.
                                    </p>
                                    <v-select
                                        :options="opzioniParteInPiu"
                                        v-model="form.quota_parte_in_piu_id"
                                        label="etichetta"
                                        :reduce="(q: any) => q.id"
                                        :clearable="false"
                                        class="mt-1 w-full bg-white text-sm"
                                        placeholder="Scegli una sua rata"
                                        @update:modelValue="sceltaParteInPiuAMano = true; form.clearErrors('quota_parte_in_piu_id')"
                                    >
                                        <template #no-options>
                                            <span class="text-[12px] text-slate-500">Nessuna rata emessa di questa persona.</span>
                                        </template>
                                    </v-select>
                                    <p v-if="parteInPiuFuoriGestione && rataParteInPiu" class="mt-1 text-[11px] leading-snug text-amber-700 font-medium">
                                        È una rata della {{ rataParteInPiu.gestione_frase }}: la parte in più passa a quella gestione.
                                    </p>
                                    <InputError :message="form.errors.quota_parte_in_piu_id" class="mt-1" />
                                </template>
                                <p v-else class="text-[11px] leading-snug text-amber-700 font-medium">
                                    {{ versatoDa.nome }} non ha rate emesse in questo condominio: la parte in più (eccedenza), {{ euro(form.eccedenza) }}, non può diventare un suo credito. Registra solo il debito e restituisci la differenza.
                                </p>
                            </div>
                        </div>

                        <!--
                            Senza `space-y-3`: l'etichetta ha già il suo `mb-1`, come tutte le
                            altre della colonna. I 12 px in più qui erano un'eccezione non voluta,
                            non l'enfasi sul campo principale — quella la fanno `h-10` e
                            `text-lg`, che restano.
                        -->
                        <div>
                            <Label class="text-[11px] uppercase text-slate-500 font-bold tracking-wider mb-1 block">Importo versato</Label>
                            <MoneyInput
                                id="importo_totale"
                                v-model="form.importo_totale"
                                :money-options="moneyOptions"
                                :lazy="false"
                                class="h-9 text-base font-bold shadow-sm focus:ring-2 focus:ring-primary/20 border-slate-200 w-full rounded-md border bg-background px-3 py-2"
                                placeholder="0,00"
                            />
                        </div>

                        <div class="space-y-2">
                            <div>
                                <Label class="text-[11px] uppercase text-slate-500 font-bold tracking-wider mb-1 block">Risorsa finanziaria</Label>
                                <v-select
                                    :options="risorse"
                                    v-model="form.cassa_id"
                                    label="nome"
                                    :reduce="(c: any) => c.id"
                                    class="w-full bg-white text-sm shadow-sm"
                                    @update:modelValue="form.clearErrors('cassa_id')"
                                    placeholder="Dove versi i soldi?"
                                >
                                    <template #option="{ nome, tipo, conto_corrente }">
                                        <div class="flex flex-col py-0.5">
                                            <div class="flex items-center justify-between gap-2">
                                                <span class="font-bold text-sm text-slate-800">{{ nome }}</span>
                                                <span class="text-[9px] uppercase font-black px-1.5 py-0.5 rounded bg-slate-100 text-slate-500 border border-slate-200">{{ tipo }}</span>
                                            </div>
                                            <span v-if="conto_corrente?.iban" class="text-[10px] text-slate-400 mt-0.5">{{ conto_corrente.iban }}</span>
                                        </div>
                                    </template>
                                
                                    <template #no-options>
                                        <span class="text-[12px] text-slate-500">Nessun risultato per questa ricerca.</span>
                                    </template>
                                </v-select>
                                <InputError :message="form.errors.cassa_id" class="mt-1" />
                            </div>

                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <Label class="text-[11px] uppercase text-slate-500 font-bold tracking-wider mb-1 block">Data versamento</Label>
                                    <Input type="date" v-model="form.data_pagamento" class="h-9 text-sm border-slate-200 shadow-sm"/>
                                    <InputError :message="form.errors.data_pagamento" class="mt-1" />
                                </div>
                                <div>
                                    <Label class="text-[11px] uppercase text-slate-500 font-bold tracking-wider mb-1 block">Causale</Label>
                                    <div class="relative">
                                        <FileText class="w-3.5 h-3.5 absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400"/>
                                        <Input placeholder="Es. Bonifico" v-model="form.descrizione" class="pl-8 h-9 text-sm shadow-sm border-slate-200"/>
                                    </div>
                                </div>
                            </div>

                            <div>
                                <!-- Decisione 30.12: con rate di più gestioni e il filtro vuoto, la gestione dell'incasso la sceglie l'amministratore. -->
                                <div v-if="mostraSceltaGestioneIncasso" class="mb-2">
                                    <Label class="text-[11px] uppercase text-amber-700 font-bold tracking-wider mb-1 block">Gestione dell'incasso</Label>
                                    <v-select
                                        :options="gestioniPagate"
                                        v-model="form.gestione_incasso_id"
                                        label="nome"
                                        :reduce="(g: any) => g.id"
                                        class="w-full bg-white text-sm"
                                        placeholder="Scegli la gestione"
                                        @update:modelValue="form.clearErrors('gestione_id')"
                                    />
                                    <p class="mt-1 text-[11px] leading-snug text-amber-700">L'incasso paga rate di più gestioni: scegli a quale va. Con il filtro qui sotto paghi una gestione sola.</p>
                                    <InputError :message="form.errors.gestione_id" class="mt-1" />
                                </div>
                                <Label class="text-[11px] uppercase text-slate-500 font-bold tracking-wider mb-1 block">Gestione (filtro)</Label>
                                <v-select
                                    :options="gestioni"
                                    v-model="form.gestione_id"
                                    label="nome"
                                    :reduce="(g: any) => g.id"
                                    class="w-full bg-slate-50 text-sm focus-within:bg-white transition-colors"
                                    placeholder="Tutte"
                                >
                                    <template #option="{ nome, tipo }">
                                        <div class="flex items-center justify-between py-0.5">
                                            <span class="text-sm text-slate-700">{{ nome }}</span>
                                            <span v-if="tipo" class="text-[9px] uppercase font-bold px-1.5 py-0.5 rounded bg-slate-200 text-slate-500">{{ tipo }}</span>
                                        </div>
                                    </template>
                                
                                    <template #no-options>
                                        <span class="text-[12px] text-slate-500">Nessun risultato per questa ricerca.</span>
                                    </template>
                                </v-select>
                            </div>
                        </div>
                    </div>

                    <!-- Decisione 529: il debito ereditato dell'erede pagante. Si registra sulla rata del defunto, a nome dell'erede, e il prossimo piano non
                         glielo chiede di nuovo. -->
                    <div v-if="debitiEreditatiDelPagante.length" data-testid="debito-ereditato" class="mx-3 mb-3 rounded-lg border border-sky-200 bg-sky-50 p-3 dark:border-sky-800 dark:bg-sky-950/30">
                        <div class="flex items-center gap-1.5">
                            <p class="text-xs font-semibold text-sky-900 dark:text-sky-100">Debito ereditato</p>
                            <TooltipProvider>
                                <Tooltip>
                                    <TooltipTrigger as-child>
                                        <button type="button" class="text-sky-700 dark:text-sky-300" aria-label="Che cos'è il debito ereditato"><Info class="h-3.5 w-3.5" /></button>
                                    </TooltipTrigger>
                                    <TooltipContent class="max-w-xs text-xs">
                                        Per esempio: Elena ha ereditato da Ettore € 150,00 della rata di aprile e versa € 150,00. Scrivi qui € 150,00: il versamento chiude la
                                        sua parte della rata di Ettore, e il prossimo piano non glieli chiede di nuovo. Il resto dell'importo va alle sue rate.
                                    </TooltipContent>
                                </Tooltip>
                            </TooltipProvider>
                        </div>
                        <div v-for="d in debitiEreditatiDelPagante" :key="`${d.subentro_id}|${d.gestione_id}`" class="mt-2">
                            <p class="text-xs leading-snug text-slate-700 dark:text-slate-200">
                                Ereditato da {{ d.da }}, successione del {{ d.successione_del }}<span v-if="d.gestione"> · {{ d.gestione }}</span>: {{ d.aperto_formattato }} da versare
                            </p>
                            <div class="mt-1 flex items-center gap-2">
                                <Input
                                    :model-value="ereditatoScritto[`${d.subentro_id}|${d.gestione_id}`] ?? ''"
                                    @update:model-value="(v: string | number) => { ereditatoScritto = { ...ereditatoScritto, [`${d.subentro_id}|${d.gestione_id}`]: String(v) }; form.clearErrors('debito_ereditato'); }"
                                    inputmode="decimal"
                                    placeholder="0,00"
                                    class="h-8 w-28 bg-white text-sm dark:bg-slate-900"
                                    :aria-label="`Quanto del versamento va al debito ereditato da ${d.da}`"
                                />
                                <Button type="button" variant="outline" size="sm" class="h-8 text-xs" @click="riempiEreditato(d)">Tutto</Button>
                            </div>
                        </div>
                        <p class="mt-2 text-xs leading-snug text-slate-600 dark:text-slate-300">Il resto dell'importo va alle rate qui a destra, come sempre.</p>
                        <InputError :message="form.errors.debito_ereditato" class="mt-1" />

                        <!-- Decisione 539: a chi è intestata la ricevuta. Di serie l'erede che ha pagato; la scelta resta con l'incasso. -->
                        <div v-if="opzioniIntestatario" data-testid="intestatario-ricevuta" class="mt-3 border-t border-sky-200 pt-3 dark:border-sky-800">
                            <div class="mb-1 flex items-center gap-1.5">
                                <Label class="text-xs font-semibold text-sky-900 dark:text-sky-100">Intestatario della ricevuta</Label>
                                <TooltipProvider>
                                    <Tooltip>
                                        <TooltipTrigger as-child>
                                            <button type="button" class="text-sky-700 dark:text-sky-300" aria-label="A chi va intestata la ricevuta"><Info class="h-3.5 w-3.5" /></button>
                                        </TooltipTrigger>
                                        <TooltipContent class="max-w-xs text-xs">
                                            Per esempio: {{ nomePosizione }} versa la sua parte del debito ereditato da {{ opzioniIntestatario.defunto }}. Di serie la ricevuta è intestata a
                                            chi ha pagato e dice da chi viene il debito: serve a dimostrare che la sua parte è chiusa. «Eredi di {{ opzioniIntestatario.defunto }}» fa una
                                            ricevuta unica per gli eredi; il defunto si sceglie per un bonifico arrivato dal suo conto.
                                        </TooltipContent>
                                    </Tooltip>
                                </TooltipProvider>
                            </div>
                            <v-select
                                :options="opzioniIntestatario.voci"
                                v-model="form.intestatario_ricevuta"
                                label="etichetta"
                                :reduce="(o: any) => o.valore"
                                :clearable="false"
                                class="w-full bg-white text-sm dark:bg-slate-900"
                                @update:modelValue="form.clearErrors('intestatario_ricevuta')"
                            />
                            <InputError :message="form.errors.intestatario_ricevuta" class="mt-1" />
                        </div>
                    </div>

                    <!-- Decisione 529: il versamento sulla rata del defunto dopo la successione. Decide l'amministratore, con le conseguenze di ogni scelta. -->
                    <div v-if="mostraSceltaAgliEredi" data-testid="scelta-agli-eredi" class="mx-3 mb-3 rounded-lg border border-amber-200 bg-amber-50 p-3 dark:border-amber-800 dark:bg-amber-950/30">
                        <p class="text-xs leading-snug text-amber-900 dark:text-amber-100">{{ fraseDelDebitoPassato(nomePosizione, successioneDelPagante!) }}</p>
                        <div class="mt-2 space-y-1.5" role="radiogroup" aria-label="Che cosa copre il versamento">
                            <label v-for="o in opzioniAgliEredi" :key="String(o.valore)" class="flex cursor-pointer items-start gap-2 text-xs text-slate-800 dark:text-slate-100">
                                <input v-model="form.agli_eredi" type="radio" name="agli_eredi" :value="o.valore" class="mt-0.5" @change="form.clearErrors('agli_eredi')" />
                                <span><span class="font-semibold">{{ o.titolo }}</span>: {{ o.conseguenza }}</span>
                            </label>
                        </div>
                    </div>

                    <div class="p-3 bg-slate-50 border-t border-slate-200 shrink-0 dark:bg-slate-900 dark:border-slate-800">
                        <RifiutoEsercizioDaAprire class="mb-2" :errore="fraseDaAprire(form.errors)" :condominio-id="props.condominio.id" />
                        <div v-if="erroriIncasso.length" class="mb-2 rounded-lg border border-red-200 bg-red-50 p-3">
                            <div class="flex items-center gap-2 mb-1.5">
                                <AlertCircle class="w-4 h-4 text-red-600 shrink-0" />
                                <span class="text-xs font-bold text-red-800 uppercase tracking-wider">Incasso non registrato</span>
                            </div>
                            <ul class="space-y-1.5 pl-6">
                                <li v-for="(errore, i) in erroriIncasso" :key="i" class="text-xs text-red-700 leading-relaxed list-disc">
                                    {{ errore }}
                                </li>
                            </ul>
                        </div>
                        <!-- L'imputazione (decisioni 217 e 218): la distribuzione non segue l'ordine delle scadenze, e chi ha scelto lo dice
                             l'amministratore. Niente è già scelto, salvo il pagamento segnalato dal portale. -->
                        <div v-if="mostraSceltaImputazione" data-testid="scelta-imputazione" class="mb-2 rounded-lg border border-amber-200 bg-amber-50 p-3 dark:border-amber-800 dark:bg-amber-950/30">
                            <div v-if="schedaOrdine" data-testid="scheda-ordine">
                                <p class="text-xs font-semibold text-amber-900 dark:text-amber-100" data-testid="titolo-ordine">{{ schedaOrdine.titolo }}</p>
                                <p class="mt-0.5 text-xs text-amber-900 dark:text-amber-100">{{ schedaOrdine.riga }}</p>
                                <div class="mt-1.5 flex items-center justify-between gap-3 rounded-md border border-amber-200 bg-white px-2.5 py-1.5 dark:border-amber-800 dark:bg-slate-900">
                                    <span class="min-w-0 text-xs">
                                        <span class="block font-medium text-slate-900 dark:text-slate-100" data-testid="rata-ordine">{{ schedaOrdine.rata.nome }}</span>
                                        <span class="block text-[11px] text-slate-500">{{ schedaOrdine.rata.dettagli }}</span>
                                    </span>
                                    <span class="shrink-0 text-xs font-semibold tabular-nums text-slate-900 dark:text-slate-100">{{ schedaOrdine.rata.importo }}</span>
                                </div>
                                <Button v-if="schedaOrdine.nascosta" type="button" variant="outline" size="sm" class="mt-1.5 h-7 bg-white text-xs" data-testid="mostra-la-rata" @click="mostraLaRataAperta">Mostrala nell'elenco</Button>
                            </div>
                            <p v-else-if="testoFuoriOrdine" class="text-xs leading-snug text-amber-900 dark:text-amber-100">{{ testoFuoriOrdine }}</p>
                            <p class="mt-2 text-xs font-semibold text-amber-900 dark:text-amber-100">Chi ha scelto a che cosa va?</p>
                            <div class="mt-1 space-y-1" role="radiogroup" aria-label="Chi ha scelto a che cosa va il versamento">
                                <label v-for="s in SCELTE_IMPUTAZIONE" :key="s.valore" class="flex cursor-pointer items-center gap-2 text-xs text-slate-800 dark:text-slate-100">
                                    <input v-model="form.imputazione_scelta" type="radio" name="imputazione_scelta" :value="s.valore" @change="cambiaSceltaImputazione" />
                                    {{ s.titolo }}
                                </label>
                            </div>
                            <Input
                                v-if="form.imputazione_scelta"
                                v-model="form.imputazione_nota"
                                data-testid="nota-imputazione"
                                maxlength="255"
                                class="mt-2 h-8 bg-white text-xs dark:bg-slate-900"
                                :placeholder="SCELTE_IMPUTAZIONE.find(s => s.valore === form.imputazione_scelta)?.invito"
                            />
                            <p v-if="form.imputazione_scelta" class="mt-1 text-[11px] leading-snug text-amber-800 dark:text-amber-200">{{ SCELTE_IMPUTAZIONE.find(s => s.valore === form.imputazione_scelta)?.dove }}</p>
                        </div>
                        <p v-if="verificaOrdineFallita" class="mb-2 px-1 text-[11px] leading-snug text-slate-600 dark:text-slate-300">
                            Non è stato possibile verificare l'ordine delle scadenze: l'incasso si registra lo stesso. Se non lo segue e non rispondi alla domanda qui sopra, resta segnato «fuori ordine, non dichiarata».
                        </p>
                        <p v-if="sceltaMancanteDaDire" class="mb-2 px-1 text-[11px] leading-snug text-sky-800 dark:text-sky-200">{{ sceltaMancanteDaDire }}</p>
                        <!-- Decisione 538: la parte sul debito ereditato non è una rata del pagante, ma è allocata: lo spaccato, e il totale che li somma. -->
                        <dl v-if="spaccatoAllocato" data-testid="spaccato-allocato" class="mb-1 space-y-0.5 px-1 text-xs">
                            <div class="flex items-center justify-between gap-2">
                                <dt class="text-slate-600 dark:text-slate-300">Sul debito ereditato</dt>
                                <dd class="font-semibold text-slate-800 dark:text-slate-100">{{ euroDaCentesimi(spaccatoAllocato.ereditato) }}</dd>
                            </div>
                            <div class="flex items-center justify-between gap-2">
                                <dt class="text-slate-600 dark:text-slate-300">Sulle sue rate</dt>
                                <dd class="font-semibold text-slate-800 dark:text-slate-100">{{ euroDaCentesimi(spaccatoAllocato.rate) }}</dd>
                            </div>
                        </dl>
                        <div data-testid="totale-allocato" class="flex justify-between items-center text-xs mb-2 px-1">
                            <span class="text-slate-600 dark:text-slate-300 font-semibold">Totale allocato</span>
                            <span class="font-bold text-slate-800 dark:text-slate-100 text-sm">{{ spaccatoAllocato ? euroDaCentesimi(spaccatoAllocato.totale) : euro(totalAllocato) }}</span>
                        </div>
                        <Button
                            @click="submit"
                            :disabled="form.processing || verificandoOrdine || senzaRighe || !form.pagante_id || !!sceltaMancante"
                            class="w-full h-11 bg-emerald-600 hover:bg-emerald-500 text-white font-bold shadow-md transition-all text-sm"
                        >
                            <CheckCircle2 class="w-4 h-4 mr-2" /> Conferma incasso
                        </Button>
                        <p v-if="senzaRighe" data-testid="motivo-senza-righe" class="mt-2 px-1 text-center text-xs leading-snug text-amber-700 dark:text-amber-300">
                            Scegli almeno una rata da pagare, o il debito ereditato da coprire.
                        </p>
                    </div>
                </div>

                <!--
                    ## Come si ottengono insieme le due cose che sembravano escludersi
                    #
                    # Servono un modulo che non scorre **e** un elenco rate che scorre dentro la
                    # sua card. Con le regole normali del CSS sono incompatibili: se la riga ha
                    # altezza definita l'elenco scorre ma il modulo viene ritagliato; se ha
                    # altezza automatica il modulo respira ma `h-full` si risolve in `auto` e
                    # l'elenco diventa un lenzuolo da 1084 px (misurato, con 12 rate).
                    #
                    # La via d'uscita: la colonna sinistra **detta** l'altezza della riga, questa
                    # la **riempie senza contribuirvi**. `lg:absolute inset-0` la toglie dal
                    # calcolo dell'altezza e le dà come riferimento la cella `relative`, che è
                    # alta quanto il modulo. Da lì `flex-1 min-h-0` sulla card delle rate torna a
                    # funzionare e l'elenco scorre al suo interno.
                    #
                    # Sotto `lg` niente di tutto questo: le colonne si impilano e scorre la
                    # pagina, che è il comportamento giusto su uno schermo stretto.
                -->
                <div class="lg:col-span-8 lg:relative">
                    <div class="flex flex-col gap-3 lg:absolute lg:inset-0 lg:overflow-hidden">

                    <div class="bg-white rounded-xl border shadow-sm flex flex-col flex-1 min-h-0 overflow-hidden">
                        <div class="p-3 border-b bg-gray-50 flex justify-between items-center shrink-0">
                            <div class="flex items-center gap-3">
                                <h3 class="font-semibold text-gray-900 text-sm">Ripartizione debito</h3>
                                <Badge v-if="rateList.length" variant="secondary" class="bg-white border text-gray-600 text-[10px]">{{ rateList.length }} Rate</Badge>
                            </div>
                            <div v-if="rateList.length" class="flex items-center gap-2 text-xs">
                                <span class="text-gray-500">Debito Totale:</span>
                                <span class="font-bold text-gray-900 mr-2">{{ euro(totaleDebito) }}</span>
                                <ArrowRight class="w-3 h-3 text-gray-300" />
                                <div class="flex items-center gap-1 px-2 py-0.5 rounded border transition-colors shadow-sm" :class="bilancioFinale.class">
                                    <span class="font-medium">{{ bilancioFinale.label }}</span>
                                    <span class="font-bold">{{ euro(bilancioFinale.value) }}</span>
                                </div>
                            </div>
                        </div>

                        <div class="px-3 py-2 border-b bg-gray-50/50 flex justify-between items-center shrink-0">
                            <div class="flex items-center gap-4">
                                <div class="flex items-center bg-white border rounded-md px-1 py-0.5 h-7 shadow-sm cursor-pointer select-none" @click="toggleMode">
                                    <div class="px-2 py-0.5 rounded text-[11px] font-semibold transition-all" :class="mode === 'auto' ? 'bg-primary text-primary-foreground shadow-sm' : 'text-gray-400 hover:text-gray-600'">Automatico</div>
                                    <div class="px-2 py-0.5 rounded text-[11px] font-semibold transition-all" :class="mode === 'manual' ? 'bg-primary text-primary-foreground shadow-sm' : 'text-gray-400 hover:text-gray-600'">Manuale</div>
                                </div>

                                <div class="flex items-center gap-2 ml-2 border-l pl-4">
                                    <input
                                        type="checkbox"
                                        id="toggle-scadute"
                                        v-model="showOnlyOverdue"
                                        class="w-3.5 h-3.5 text-primary border-gray-300 rounded focus:ring-primary cursor-pointer"
                                    >
                                    <!-- Le scadute sono quelle con la scadenza passata, emesse o no (decisione 218): il badge «Scaduta» c'è solo sulle emesse,
                                         e il titolo lo dice. -->
                                    <label for="toggle-scadute" title="Le rate con la scadenza passata, anche quelle non ancora emesse" class="text-[11px] font-semibold text-slate-500 cursor-pointer select-none">
                                        Mostra scadute
                                    </label>
                                </div>
                            </div>
                            <div class="flex items-center gap-2" v-if="rateList.length">
                                <Button size="sm" variant="ghost" @click="resetAllocation" class="h-7 text-xs text-gray-500 hover:text-red-600 hover:bg-red-50 px-2"><RotateCcw class="w-3 h-3 mr-1"/> Resetta</Button>
                                <div class="h-3 w-px bg-gray-300 mx-1"></div>
                                <Button size="sm" variant="outline" @click="pagaScadute" title="Le rate con la scadenza passata, anche quelle non ancora emesse, e gli interessi e le spese addebitati già scaduti o che scadono oggi" class="h-7 text-xs bg-white border-gray-200 text-gray-600">Paga scadute</Button>
                                <Button size="sm" variant="outline" @click="pagaTutto" class="h-7 text-xs bg-white border-gray-200 text-gray-600">Paga tutto</Button>
                            </div>
                        </div>

                        <div class="flex-1 overflow-y-auto custom-scrollbar">

                            <div v-if="intentUsaCredito" class="bg-amber-50 border-b border-amber-200 px-4 py-3 flex items-start gap-3 text-amber-800 shrink-0">
                                <div class="p-1 bg-amber-100 rounded-full mt-0.5 shrink-0">
                                    <AlertCircle class="w-4 h-4 text-amber-600" />
                                </div>
                                <div>
                                    <span class="text-xs font-bold block mb-0.5">Richiesta di compensazione</span>

                                    <!-- Tre stati, letti dalla selezione VERA e non da un flag che
                                         ricorda di averla fatta una volta: la lista si ricostruisce
                                         a ogni cambio di filtro e la selezione si azzera. -->
                                    <span v-if="creditoSelezionato" class="text-[11px] leading-snug block opacity-90">
                                        Il condòmino ha chiesto di saldare questo importo con il suo credito pregresso.
                                        Il credito disponibile è già stato <strong>selezionato</strong> qui sotto: verifica gli
                                        importi e conferma l'operazione.
                                    </span>
                                    <span v-else-if="creditoVisibile" class="text-[11px] leading-snug block opacity-90">
                                        Il condòmino ha chiesto di saldare questo importo con il suo credito pregresso.
                                        Clicca <strong>«Usa credito»</strong> sulla riga che lo porta, poi verifica gli importi
                                        e conferma.
                                    </span>
                                    <span v-else-if="creditoInLista" class="text-[11px] leading-snug block opacity-90">
                                        Il condòmino ha chiesto di saldare questo importo con il suo credito pregresso.
                                        Il credito <strong>c'è</strong>, ma i filtri attivi ne nascondono la riga: togli il
                                        filtro per gestione o «Mostra scadute» per vederla.
                                    </span>
                                    <span v-else-if="!loadingRate" class="text-[11px] leading-snug block opacity-90">
                                        Il condòmino ha chiesto di saldare questo importo con il suo credito pregresso, ma
                                        <strong>non risulta alcun credito disponibile</strong> per lui: la richiesta non può
                                        essere soddisfatta così com'è.
                                    </span>
                                    <span v-else class="text-[11px] leading-snug block opacity-90">
                                        Il condòmino ha chiesto di saldare questo importo con il suo credito pregresso.
                                        Sto caricando la sua situazione…
                                    </span>
                                </div>
                            </div>

                            <div v-if="creditoSenzaScoperto" class="bg-slate-50 border-b border-slate-200 px-4 py-3 flex items-start gap-3 text-slate-700 shrink-0">
                                <div class="p-1 bg-slate-100 rounded-full mt-0.5 shrink-0">
                                    <Info class="w-4 h-4 text-slate-500" />
                                </div>
                                <div>
                                    <span class="text-xs font-bold block mb-0.5">Nulla da compensare</span>
                                    <span v-if="conVersatoDa" class="text-[11px] leading-snug block opacity-90">
                                        I soldi versati coprono già tutte le rate in elenco: il credito resta a
                                        {{ nomePosizione }}. Per usarlo prima dei soldi versati scegli «Si usa adesso».
                                    </span>
                                    <span v-else class="text-[11px] leading-snug block opacity-90">
                                        L'importo che stai incassando copre già tutte le rate in elenco: il credito
                                        resta dov'è. Abbassa l'importo versato se vuoi usarlo al suo posto.
                                    </span>
                                </div>
                            </div>

                            <!-- B2, S7: la solidarietà dell'art. 63 co. 4 — un fatto da sapere mentre si incassa, non una rata -->
                            <div v-for="(nota, i) in noteSolidarieta" :key="'sol' + i" class="bg-amber-50/80 border-b border-amber-100 px-4 py-2.5 flex items-start gap-3 text-amber-900 shrink-0">
                                <div class="p-1 bg-amber-100 rounded-full mt-0.5 shrink-0"><Info class="w-4 h-4 text-amber-600" /></div>
                                <div>
                                    <span class="text-xs font-bold block mb-0.5">Chi risponde in solido</span>
                                    <span class="text-[11px] leading-snug block opacity-90">{{ nota }}</span>
                                </div>
                            </div>

                            <!-- L'accordo di rientro in corso: la parte delle rate che copre esce dall'ordine proposto; «Versamento dell'accordo» la paga. -->
                            <div v-if="accordoDellaPersona && rateList.length > 0" data-testid="accordo-incasso" class="bg-sky-50/80 border-b border-sky-100 px-4 py-2.5 flex items-start gap-3 text-sky-900 shrink-0">
                                <div class="p-1 bg-sky-100 rounded-full mt-0.5 shrink-0"><Info class="w-4 h-4 text-sky-600" /></div>
                                <div class="flex-1">
                                    <span class="text-xs font-bold block mb-0.5">{{ testoAccordoIncasso(accordoDellaPersona) }}</span>
                                    <label class="mt-1 flex cursor-pointer items-center gap-2 text-xs font-semibold" data-testid="versamento-accordo">
                                        <input type="checkbox" :checked="form.versamento_accordo" class="w-3.5 h-3.5 rounded border-sky-300" @change="cambiaVersamentoAccordo(($event.target as HTMLInputElement).checked)" />
                                        Versamento dell'accordo
                                    </label>
                                    <span class="text-[11px] leading-snug block opacity-90 mt-0.5">{{ FRASE_VERSAMENTO_ACCORDO }}</span>
                                </div>
                            </div>

                            <!-- «Situazione pregressa regolare» non c'è più: la barra verde non diceva niente da fare (1230 (3)). -->

                            <div v-if="spaccatoCreditoDisponibile.length > 0" class="bg-blue-50/80 px-3 py-2 flex items-center gap-2 text-blue-700 shrink-0 flex-wrap" :class="domandaFraGestioni ? 'border-b border-blue-100/0' : 'border-b border-blue-100'">
                                <Wallet class="w-4 h-4 text-blue-500 shrink-0" />
                                <span class="text-[11px] font-medium">Credito disponibile:</span>
                                <span v-for="(g, idx) in spaccatoCreditoDisponibile" :key="idx" class="text-[11px] font-bold">
                                    {{ g.nome }}: {{ euro(g.importo) }}<span v-if="idx < spaccatoCreditoDisponibile.length - 1">,</span>
                                </span>
                            </div>

                            <!-- Decisione 30.11: il credito di una gestione su rate di un'altra lo decide l'amministratore. Niente è già scelto. -->
                            <div v-if="domandaFraGestioni" class="bg-amber-50 border-b border-amber-200 px-4 py-3 flex items-start gap-3 text-amber-800 shrink-0">
                                <div class="p-1 bg-amber-100 rounded-full mt-0.5 shrink-0">
                                    <AlertCircle class="w-4 h-4 text-amber-600" />
                                </div>
                                <div class="flex-1">
                                    <span class="text-xs font-bold block mb-1">Il credito passa di gestione?</span>
                                    <span class="text-[11px] leading-snug block opacity-90 mb-2">
                                        Il credito di {{ gestioniDelCredito.join(', ') }} potrebbe coprire anche rate di {{ altreGestioni.join(', ') || 'un\'altra gestione' }}. Decidi tu: dipende da come sono tenuti i conti e da cosa ha deliberato l'assemblea.
                                    </span>
                                    <div class="grid grid-cols-2 gap-1.5" role="radiogroup" aria-label="Il credito fra gestioni">
                                        <button type="button" role="radio" :aria-checked="form.credito_fra_gestioni === false" @click="scegliFraGestioni(false)"
                                            class="rounded-md border px-2 py-1.5 text-left transition-colors bg-white"
                                            :class="form.credito_fra_gestioni === false ? 'border-amber-600 ring-1 ring-amber-600' : 'border-amber-200 hover:border-amber-400'">
                                            <span class="block text-xs font-semibold text-slate-800">Solo sulla sua gestione</span>
                                            <span class="block text-[10px] leading-snug text-slate-500">Il credito che avanza resta a {{ nomePosizione }}.</span>
                                        </button>
                                        <button type="button" role="radio" :aria-checked="form.credito_fra_gestioni === true" @click="scegliFraGestioni(true)"
                                            class="rounded-md border px-2 py-1.5 text-left transition-colors bg-white"
                                            :class="form.credito_fra_gestioni === true ? 'border-amber-600 ring-1 ring-amber-600' : 'border-amber-200 hover:border-amber-400'">
                                            <span class="block text-xs font-semibold text-slate-800">Anche sulle altre gestioni</span>
                                            <span class="block text-[10px] leading-snug text-slate-500">La nota dell'incasso dirà che l'hai scelto tu.</span>
                                        </button>
                                    </div>
                                    <InputError :message="form.errors.credito_fra_gestioni" class="mt-1" />
                                </div>
                            </div>

                            <table v-if="rateList.length" class="w-full text-sm border-collapse">
                                <thead class="bg-white sticky top-0 z-10 shadow-sm text-[10px] uppercase text-gray-400 font-bold tracking-wider">
                                    <tr>
                                        <th class="p-3 pl-4 text-left bg-gray-50/95 backdrop-blur border-b border-gray-100">Scadenza</th>
                                        <th class="p-3 text-left bg-gray-50/95 backdrop-blur border-b border-gray-100">Rata / Intestatario</th>
                                        <th class="p-3 text-right bg-gray-50/95 backdrop-blur border-b border-gray-100">Residuo</th>
                                        <th class="p-3 pr-4 text-right bg-gray-50/95 backdrop-blur border-b border-gray-100 w-[140px]">Importo</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-50">
                                    <tr v-for="r in rateList" :key="r.id" class="transition-colors group" :class="[r.da_pagare > 0 ? 'bg-emerald-50/20' : 'hover:bg-gray-50', parseResiduoQuota(r.residuo) < 0 ? 'bg-blue-50/30' : '']">
                                       <td class="p-3 pl-4 align-top">
                                            <div class="flex flex-col">
                                                <span class="text-xs font-medium text-gray-600">{{ r.scadenza_human }}</span>

                                                <div class="mt-1 flex flex-col gap-1">

                                                    <span v-if="parseResiduoQuota(r.residuo) < 0"
                                                        class="inline-flex items-center text-[9px] font-bold text-blue-600 bg-blue-50 border border-blue-200 px-1.5 py-0.5 rounded w-fit uppercase tracking-tighter"
                                                        title="Su questa riga c'è un credito che puoi usare con «Usa credito».">
                                                        <CheckCircle2 class="w-2.5 h-2.5 mr-1" /> Credito Attivo
                                                    </span>

                                                    <template v-else>
                                                        <span v-if="!r.is_emitted || Number(r.is_emitted) === 0"
                                                            class="inline-flex items-center text-[9px] font-bold text-amber-600 bg-amber-50 border border-amber-200 px-1.5 py-0.5 rounded w-fit uppercase tracking-tighter"
                                                            title="Questa rata non ha ancora generato una scrittura contabile">
                                                            <AlertCircle class="w-2.5 h-2.5 mr-1" /> No emissione
                                                        </span>

                                                        <span v-else-if="!r.is_published || Number(r.is_published) === 0"
                                                            class="inline-flex items-center text-[9px] font-bold text-indigo-600 bg-indigo-50 border border-indigo-200 px-1.5 py-0.5 rounded w-fit uppercase tracking-tighter"
                                                            title="Rata emessa contabilmente ma attualmente nascosta ai condòmini">
                                                            <Lock class="w-2.5 h-2.5 mr-1" /> Silenziosa
                                                        </span>

                                                        <span v-else
                                                            class="inline-flex items-center text-[9px] font-bold text-emerald-600 bg-emerald-50 border border-emerald-100 px-1.5 py-0.5 rounded w-fit uppercase tracking-tighter">
                                                            <CheckCircle2 class="w-2.5 h-2.5 mr-1" /> Emessa
                                                        </span>
                                                    </template>

                                                    <span v-if="r.scaduta && r.is_emitted && parseResiduoQuota(r.residuo) > 0"
                                                        class="text-[9px] text-red-500 font-bold uppercase flex items-center bg-red-50 border border-red-100 w-fit px-1.5 py-0.5 rounded tracking-tighter">
                                                        <AlertCircle class="w-2.5 h-2.5 mr-1"/> Scaduta
                                                    </span>
                                                </div>

                                            </div>
                                        </td>
                                        <td class="p-3 align-top">
                                            <div class="text-xs font-bold text-gray-800 mb-0.5">{{ r.descrizione }}</div>
                                            <PercheNonEmessa v-if="avvisoNonEmessa && nonEmessaScelta(r)" :punti="avvisoNonEmessa.punti" />
                                            <div v-if="(r.in_accordo ?? 0) > 0" class="text-[10px] text-sky-700 font-medium" data-testid="parte-nell-accordo">nell'accordo di rientro: {{ euro(r.in_accordo ?? 0) }}</div>

                                            <div class="text-[11px] text-blue-600 font-medium flex items-center gap-1 max-w-[200px]" :title="r.intestatari_full || r.intestatario">
                                                <User class="w-3 h-3 opacity-70 shrink-0"/>
                                                <span class="truncate cursor-help">{{ r.intestatario }}</span>
                                            </div>

                                            <div class="text-[10px] text-gray-400 mt-0.5 flex flex-wrap items-center gap-1">
                                                <span>{{ r.gestione }}</span>
                                                <div v-if="r.dettaglio_quote && r.dettaglio_quote.length > 0">
                                                    <TooltipProvider :delayDuration="0">
                                                        <Tooltip>
                                                            <TooltipTrigger as-child>
                                                                <div class="ml-1 inline-flex items-center cursor-help"><Info class="w-3 h-3 text-blue-400" /></div>
                                                            </TooltipTrigger>

                                                            <TooltipContent side="bottom" class="bg-slate-900 border-slate-700 text-slate-200 p-4 w-80 shadow-2xl rounded-lg z-[100]">
                                                                <div class="text-[10px] font-bold text-slate-400 mb-3 uppercase tracking-wider border-b border-slate-700 pb-1 text-center">
                                                                    <span v-if="parseResiduoQuota(r.residuo) < 0">Dettaglio Credito</span>
                                                                    <span v-else>Analisi Debito</span>
                                                                </div>
                                                                <ul class="space-y-4">
                                                                    <li v-for="(dett, idx) in r.dettaglio_quote" :key="idx" class="text-[11px]">
                                                                        <div class="font-bold text-white mb-1.5 pb-0.5 border-b border-slate-700/50 flex items-center justify-between">
                                                                            <div class="flex items-center gap-1.5">
                                                                                <Building class="w-3 h-3 text-slate-500"/>
                                                                                <span>{{ dett.unita }}</span>
                                                                            </div>

                                                                            <div class="text-[10px] text-blue-300 flex items-center justify-end gap-1 max-w-[150px]" :title="dett.anagrafica">
                                                                                <User class="w-2.5 h-2.5 opacity-70 shrink-0"/>
                                                                                <span class="truncate">{{ dett.anagrafica }}</span>

                                                                                <span v-if="dett.ruolo" class="ml-0.5 bg-blue-950 text-blue-200 text-[8px] font-black px-1.5 py-0.5 rounded border border-blue-800 leading-none shrink-0" :title="dett.ruolo === 'P' ? 'Proprietario' : (dett.ruolo === 'I' ? 'Inquilino' : 'Usufruttuario')">
                                                                                    {{ dett.ruolo }}
                                                                                </span>
                                                                            </div>
                                                                        </div>

                                                                        <div>
                                                                            <div class="flex justify-between items-center pl-2 mb-1">
                                                                                <span class="text-slate-400">Quota rata:</span>
                                                                                <span class="font-medium text-slate-200">+ {{ euro(Math.abs(dett.componente_spesa)) }}</span>
                                                                            </div>
                                                                            <div class="flex justify-between items-center pl-2 pt-1 border-t border-slate-800">
                                                                                <span class="text-[10px] text-slate-500 font-bold uppercase">Totale:</span>
                                                                                <span class="font-bold" :class="parseResiduoQuota(dett.residuo) < 0 ? 'text-emerald-500' : 'text-orange-400'">{{ euro(parseResiduoQuota(dett.residuo)) }}</span>
                                                                            </div>
                                                                        </div>
                                                                    </li>
                                                                </ul>
                                                                <div class="border-t-2 border-slate-600 pt-2 mt-3 flex justify-between items-center bg-slate-800/50 p-2 rounded -mx-2">
                                                                    <span class="text-xs font-bold text-white uppercase tracking-wide">Netto Rata:</span>
                                                                    <div class="text-right">
                                                                        <span class="font-bold text-sm" :class="parseResiduoQuota(r.residuo) < 0 ? 'text-emerald-400' : 'text-white'">
                                                                            {{ euro(r.residuo) }}
                                                                        </span>
                                                                    </div>
                                                                </div>
                                                            </TooltipContent>
                                                        </Tooltip>
                                                    </TooltipProvider>
                                                </div>
                                                <span v-else>• {{ r.unita }}</span>
                                            </div>
                                        </td>

                                        <td class="p-3 text-right align-top">
                                            <template v-if="hasSaldoMisto(r)">
                                                <div class="flex flex-col items-end">
                                                    <span class="text-sm font-bold text-red-600">{{ euro(r.residuo) }}</span>
                                                    <div class="mt-1 flex flex-col items-end gap-1">
                                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[9px] font-bold bg-red-50 text-red-600 border border-red-200 shadow-sm" title="Attenzione: questa voce contiene un debito e un credito che si annullano a vicenda. Il credito non è perso: resta spendibile sulle altre rate.">
                                                            <AlertCircle class="w-3 h-3 mr-1" /> SALDO MISTO
                                                        </span>
                                                        <span class="text-[9px] text-slate-500 font-medium">Seleziona l'anagrafica</span>
                                                    </div>
                                                </div>
                                            </template>

                                            <template v-else>
                                                <div v-if="parseResiduoQuota(r.residuo) < 0" class="flex flex-col items-end pt-1">
                                                    <span class="text-sm font-bold text-emerald-600">{{ euro(r.residuo) }}</span>
                                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[9px] font-bold bg-emerald-50 text-emerald-600 border border-emerald-200 mt-1 uppercase">
                                                        {{ isPregresso(r) ? 'CREDITO PREGRESSO' : 'CREDITO' }}
                                                    </span>
                                                </div>

                                                <div v-else class="flex flex-col items-end pt-1">
                                                    <span class="text-sm" :class="isPregresso(r) ? 'font-bold text-red-600' : 'font-semibold text-slate-700'">
                                                        {{ euro(r.residuo) }}
                                                    </span>

                                                    <div v-if="isPregresso(r) && parseResiduoQuota(r.residuo) > 0" class="mt-1">
                                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[9px] font-bold bg-red-50 text-red-600 border border-red-200">
                                                            DEBITO PREGRESSO
                                                        </span>
                                                    </div>

                                                    <div v-if="parseResiduoQuota(r.residuo) > 0 && parseResiduoQuota(r.residuo) < r.importo_totale && !isPregresso(r)" class="mt-1">
                                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[9px] font-bold bg-amber-50 text-amber-600 border border-amber-200" :title="'Importo originale: ' + euro(r.importo_totale)">
                                                            <RotateCcw class="w-2.5 h-2.5 mr-1" /> PARZIALE
                                                        </span>
                                                    </div>
                                                </div>
                                            </template>
                                        </td>
                                        <td class="p-3 pr-4 text-right align-top w-[140px]">
                                            <MoneyInput
                                                v-if="parseResiduoQuota(r.residuo) > 0"
                                                :id="'rata_' + r.id"
                                                :key="'input_' + r.id + '_' + mode + '_' + r.da_pagare"
                                                v-model="r.da_pagare"
                                                @update:modelValue="handleManualChange(r, $event)"
                                                :disabled="mode === 'auto'"
                                                :money-options="moneyOptions"
                                                :lazy="false"
                                                class="text-right font-bold h-8 text-sm transition-all rounded-md border px-2 py-1 w-full outline-none focus:ring-2 focus:ring-primary/20"
                                                :class="[
                                                    r.da_pagare > 0 ? 'border-emerald-500 bg-white ring-1 ring-emerald-500/20 text-emerald-700' : 'border-slate-200 bg-transparent hover:border-slate-300 text-slate-800',
                                                    mode === 'auto' ? 'opacity-70 cursor-not-allowed bg-slate-50' : 'bg-white'
                                                ]"
                                                placeholder="0,00"
                                            />

                                            <div v-else-if="creditoRiga(r) > 0" class="flex justify-end h-8 items-center">
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    @click="toggleCredito(r)"
                                                    class="h-7 px-2 text-[10px] font-bold tracking-tight uppercase transition-all"
                                                    :class="r.selezionata ? 'bg-emerald-100 text-emerald-700 border-emerald-300 hover:bg-emerald-200' : 'bg-white text-blue-600 border-blue-200 hover:bg-blue-50'"
                                                >
                                                    <CheckCircle2 v-if="r.selezionata" class="w-3.5 h-3.5 mr-1" />
                                                    <ArrowRightLeft v-else class="w-3.5 h-3.5 mr-1" />
                                                    {{ r.selezionata ? 'Credito applicato' : 'Usa credito' }}
                                                </Button>
                                            </div>

                                            <div v-else class="text-xs text-slate-400 italic flex items-center justify-end h-8 opacity-80 pr-2">N/D</div>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                            <div v-else class="flex flex-col items-center justify-center h-full text-slate-400 space-y-4 py-12 bg-slate-50/30">
                                <div class="p-4 bg-white rounded-full shadow-sm border border-slate-100"><ArrowRightLeft class="w-8 h-8 opacity-20" /></div>
                                <div class="text-center">
                                    <p class="font-medium text-sm text-slate-500">Nessuna rata visualizzata</p>
                                    <p class="text-xs text-slate-400 mt-1">Seleziona un condomino o un immobile per iniziare</p>
                                </div>
                            </div>

                            <!-- L'incasso su una rata non ancora emessa resta permesso: la riga «Non ancora emessa» sta sotto la rata (1230 (1)). -->
                        </div>
                    </div>

                    <!--
                        L'anteprima occupa spazio solo quando ha qualcosa da dire.

                        Prima erano 200 px fissi, dovuti sempre — anche mentre il riquadro diceva
                        soltanto «inserisci un importo per vedere l'anteprima». Cioè per tutta la
                        prima metà del lavoro, quando l'unica cosa che conta è scorrere le rate,
                        il 40% della colonna destra era tenuto da un pannello vuoto.

                        Ora ha due stati. **Vuoto**: resta la sola barra del titolo, e i ~140 px
                        risparmiati vanno all'elenco rate proprio quando servono. **Con dati**:
                        `lg:h-[30%]` la fa crescere insieme alla colonna invece di ritagliarne una
                        fetta fissa — su un monitor grande arriva oltre i 200 px di prima, su un
                        portatile scende senza schiacciare le rate. Il pavimento a 140 px tiene
                        leggibili l'intestazione e le prime voci.
                    -->
                    <div
                        class="bg-slate-900 text-white rounded-xl border border-slate-700 shadow-sm flex flex-col shrink-0 overflow-hidden transition-all"
                        :class="previewContabile.hasData ? 'h-[200px] lg:h-[30%] lg:min-h-[140px]' : 'h-auto'"
                    >
                        <div class="p-3 border-b border-slate-700 flex justify-between items-center bg-slate-800/50 shrink-0">
                            <h3 class="font-semibold text-sm flex items-center">
                                <Receipt class="w-4 h-4 mr-2 text-emerald-400"/> Anteprima registrazione
                            </h3>
                            <div class="flex gap-4 text-xs">
                                <div class="flex items-center gap-1.5">
                                    <span class="text-slate-400">Allocato:</span>
                                    <span class="font-bold text-emerald-400">{{ spaccatoAllocato ? euroDaCentesimi(spaccatoAllocato.totale) : euro(totalAllocato) }}</span>
                                </div>
                                <div v-if="form.eccedenza > 0" class="flex items-center gap-1.5">
                                    <span class="text-slate-400">Eccedenza:</span>
                                    <span class="font-bold text-blue-400">{{ euro(form.eccedenza) }}</span>
                                </div>
                            </div>
                        </div>

                        <!--
                            `v-if` e non `v-show`: da vuoto il corpo non deve occupare nemmeno il
                            proprio padding. Il messaggio «inserisci un importo» scompare con lui —
                            non serviva: la barra del titolo resta, e dice già che quello è il
                            posto dove comparirà l'anteprima.
                        -->
                        <div v-if="previewContabile.hasData" class="flex-1 overflow-y-auto p-4 custom-scrollbar-dark">
                            <div class="space-y-2">
                                <div v-for="riga in previewContabile.righe" :key="riga.id" class="flex justify-between items-start text-xs border-b border-slate-800 pb-2 last:border-0 last:pb-0">
                                    <div class="flex-1 mr-4">
                                        <div class="font-medium text-slate-200">{{ riga.descrizione }}<span v-if="riga.nonEmessa" data-testid="anteprima-non-emessa" class="ml-1.5 inline-flex items-center rounded-md border border-amber-400/40 bg-amber-400/10 px-1.5 py-0.5 align-middle text-[10px] font-semibold text-amber-300">Non emessa</span></div>

                                        <div v-if="riga.status === 'PARZIALE'" class="mt-0.5 text-amber-500 text-[10px] font-bold">
                                            Resta da pagare: {{ euro(riga.residuo_futuro) }}
                                        </div>
                                        <div v-else-if="riga.status === 'CREDITO_USATO'" class="mt-0.5 text-blue-400 text-[10px] font-bold">
                                            Credito rimanente nel salvadanaio: {{ euro(riga.residuo_futuro) }}
                                        </div>
                                    </div>

                                    <div class="text-right shrink-0">
                                        <div class="font-bold" :class="riga.isCredito ? 'text-blue-400' : 'text-white'">
                                            {{ euro(riga.pagato) }}
                                        </div>

                                        <span v-if="riga.status === 'SALDATA'" class="text-[9px] text-emerald-500 uppercase font-bold tracking-wider">Saldata</span>
                                        <span v-else-if="riga.status === 'ESAURITO'" class="text-[9px] text-slate-400 uppercase font-bold tracking-wider">Esaurito</span>
                                        <span v-else-if="riga.status === 'CREDITO_USATO'" class="text-[9px] text-blue-400 uppercase font-bold tracking-wider">Usato parzialmente</span>
                                        <span v-else class="text-[9px] text-amber-500 uppercase font-bold tracking-wider">Parziale</span>
                                    </div>
                                </div>

                                <div v-if="previewContabile.anticipo > 0" class="flex justify-between items-center pt-2 text-xs border-t border-slate-700 mt-2">
                                    <div class="text-blue-400 font-medium">Anticipo / Eccedenza</div>
                                    <div class="font-bold text-blue-400">+ {{ euro(previewContabile.anticipo) }}</div>
                                </div>
                            </div>

                        </div>
                    </div>

                    </div>
                </div>
            </div>
        </div>
    </GestionaleLayout>
</template>

<style scoped>
:deep(.style-chooser .vs__dropdown-toggle) {
    border-color: #e2e8f0;
    padding: 2px 0;
    border-radius: 6px;
    background-color: white;
    min-height: 36px;
}
:deep(.style-chooser .vs__selected) { font-size: 0.8rem; }

.custom-scrollbar::-webkit-scrollbar { width: 5px; }
.custom-scrollbar::-webkit-scrollbar-track { background: transparent; }
.custom-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
.custom-scrollbar::-webkit-scrollbar-thumb:hover { background: #94a3b8; }

.custom-scrollbar-dark::-webkit-scrollbar { width: 5px; }
.custom-scrollbar-dark::-webkit-scrollbar-track { background: #1e293b; }
.custom-scrollbar-dark::-webkit-scrollbar-thumb { background: #475569; border-radius: 10px; }
.custom-scrollbar-dark::-webkit-scrollbar-thumb:hover { background: #64748b; }
</style>
