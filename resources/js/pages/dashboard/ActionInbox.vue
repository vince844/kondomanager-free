<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * L'Action inbox: i compiti aperti dello studio, di tutti i condomini o di quello scelto (tutta la pagina segue il condominio scelto). Nella grafica nuova
 * (la 976 del registro delle decisioni), come l'agenda e i documenti.
 *
 * In alto le linguette «Tutti / Scaduti / In arrivo» con il loro numero e «Le mie» (le segnalazioni assegnate a chi guarda, la 487 del registro delle
 * decisioni), che vale insieme alle altre; a destra «Statistiche» (il cassetto con i numeri degli ultimi 3 o 12 mesi), «Dashboard» e «Guida» (ultima).
 * Sotto, quattro card filtro: «Prossimi 7 giorni»,
 * «Segnalazioni» (con quante sono urgenti), «Bonifici segnalati», «Da moderare». Poi la ricerca, il condominio, l'ordine e i filtri accesi.
 *
 * A due terzi l'elenco: con «Tutti» ogni gruppo nella sua card, fino a 5 righe e «E altri N», che apre la scheda; nelle schede 15 alla volta con «Mostra
 * altri 15» e «Mostrati N di M». Gli scaduti non hanno il titolo: lo dice la linguetta. A destra, dall'alto: «Sei mesi per agire» (con il cassetto),
 * «Da quanto aspettano», «Per tipo», «Dove si accumulano»; quando il primo gruppo ha il titolo, la colonna scende della sua altezza, e le due prime card
 * partono alla stessa altezza.
 *
 * Tutti i numeri arrivano dal server (`ActionInboxController`): le card, i grafici, le schede e i gruppi, con la regola di «scaduto» di `FasceDeiCompiti`.
 * Ogni filtro (una card, una barra, una linguetta, la ricerca, l'ordine, il condominio) è nell'indirizzo. Un filtro dell'elenco rilegge solo l'elenco (le
 * schede, i gruppi, l'anteprima), con la pagina dov'è e un segno di caricamento accanto al numero dei compiti; il condominio rilegge la pagina. La casella si
 * legge con «Visualizza scadenze in agenda»; le risposte a un compito chiedono «Modifica scadenza in agenda»: senza, né il menu «⋯» né «Segna come fatto».
 *
 * Con Inertia (la 976 del registro delle decisioni): una risposta a un compito lo toglie subito dall'elenco, e se il server rifiuta l'elenco si rilegge;
 * passando su una linguetta, una card o «E altri N» la scheda si precarica; le card, le linguette e «Le mie» si rileggono da sole ogni minuto, e un filtro
 * annulla la lettura del minuto ancora in viaggio; i sei mesi passano dal client di Inertia. I riquadri arrivano con la pagina (la 983).
 */
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, InfiniteScroll, Link, router, usePage, usePoll } from '@inertiajs/vue3';
import { computed, defineAsyncComponent, nextTick, onMounted, reactive, ref, watch } from 'vue';
import { portaInVista } from '@/lib/scorrimento';
import { Banknote, BookOpen, CalendarClock, ChartColumn, ChevronDown, ChevronLeft, ClipboardCheck, Inbox, Loader, Search, Wrench, X } from 'lucide-vue-next';
import { usePermission } from '@/composables/permissions';
import { Permission } from '@/enums/Permission';
import { useGiroFlashDelleVisiteIntere } from '@/composables/useGiroFlash';
import { useSeiMesiDelloStudio } from '@/composables/useSeiMesiDelloStudio';
import Alert from '@/components/Alert.vue';
import MenuFiltroSelect from '@/components/MenuFiltroSelect.vue';
import LinguetteStatoElenco, { type Linguetta } from '@/components/LinguetteStatoElenco.vue';
import CardNumeriElenco, { type CardNumero } from '@/components/moderazione/CardNumeriElenco.vue';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import SceltaCondominio from '@/components/SceltaCondominio.vue';
import ActionInboxGuide from '@/components/guides/ActionInboxGuide.vue';
import GruppoDellInbox from '@/components/inbox/GruppoDellInbox.vue';
import RisposteDelCompito from '@/components/inbox/RisposteDelCompito.vue';
import SeiMesiCassetto from '@/components/gestionale/seiMesi/SeiMesiCassetto.vue';
import SeiMesiColonna from '@/components/gestionale/seiMesi/SeiMesiColonna.vue';
import type { VoceDelCompito } from '@/lib/inbox/risposteDelCompito';
import {
    DESCRIZIONE_ETA, ETICHETTA_PRECARICAMENTI, ETICHETTA_RICERCA, FASCE_IN_ARRIVO_DEL_GRAFICO, FASCE_SCADUTE_DEL_GRAFICO, LE_MIE, ORDINI, RIGHE_SENZA_SCADENZA,
    SCALA_DELLE_FASCE, SCHEDE, SEGNAPOSTO_RICERCA, TITOLO, conLUltimoClic, descrizioneEta, descrizioneTipi, filtriAttivi, parametri, righeConIGruppi,
    numero, schedaDellaFascia, senzaIlCompito, testoAltriTipi, testoSottoIlGrafico, testoMostraAltri, testoMostrati, titoloDelGruppo,
    type Conteggi, type Dove, type ElencoDellaPagina, type Filtri, type FiltroAttivo, type Grafici, type Gruppi, type Gruppo, type GruppoInAnteprima, type RigaCompito, type Schede,
} from '@/lib/inbox/actionInbox';
import type { CondominioBreve } from '@/lib/gestionale/debiti/seiMesiDelloStudio';
import type { Periodo, StatisticheDellInbox as Statistiche } from '@/lib/inbox/statisticheDellInbox';
import type { CancelToken } from '@inertiajs/core';
import type { Flash } from '@/types/flash';
import EmailFermeDialog from '@/components/coda/EmailFermeDialog.vue';
import { richiestaDalCompito, richiestaDallIndirizzo, type RichiestaFerme } from '@/lib/coda/emailFerme';
import { CROCETTA } from '@/lib/finestre/pulsanti';

// I grafici con Chart.js si caricano solo qui, a parte; il cassetto «Statistiche» pure, e solo quando lo si apre.
const GraficoDellInbox = defineAsyncComponent(() => import('@/components/inbox/GraficoDellInbox.vue'));
const StatisticheDellInbox = defineAsyncComponent(() => import('@/components/inbox/StatisticheDellInbox.vue'));

const props = defineProps<{
    tasks: { data: RigaCompito[]; total?: number };
    counts: Conteggi & { segnalazioni_urgenti?: number };
    /** I riquadri «Da quanto aspettano», «Per tipo» e «Dove si accumulano»: arrivano con la pagina (la 983 del registro delle decisioni). */
    grafici?: Grafici;
    dove?: Dove[];
    schede: Schede;
    gruppi: Gruppi;
    modo: 'anteprima' | 'elenco';
    anteprima: GruppoInAnteprima[];
    filtri: Filtri;
    condomini: CondominioBreve[];
    seiMesiCondomini: CondominioBreve[];
    /** Il numero di «Le mie» (la 487 del registro delle decisioni), dal server: come le card, segue solo il condominio. */
    le_mie?: number;
    /** Il giorno dell'amministratore, per «Ricordamelo» (da domani). */
    oggi?: string;
    /** I numeri del cassetto «Statistiche»: il server li manda solo quando li si chiede (`only: ['statistiche']`). */
    statistiche?: Statistiche | null;
}>();

const { hasPermission } = usePermission();
const puoChiudere = computed(() => hasPermission([Permission.EDIT_EVENTS]));
// Le finestre delle risposte, una sola per la pagina: le aprono il menu «⋯» e «Segna come fatto» di ogni riga.
const risposte = ref<InstanceType<typeof RisposteDelCompito> | null>(null);
const rispondi = (voce: VoceDelCompito, riga: RigaCompito) => risposte.value?.apri(voce, riga);
/** Mentre una risposta va al server, il compito non è più nell'elenco (l'aggiornamento ottimistico): se il server rifiuta, torna. */
const toglieIlCompito = (id: number) => (p: Record<string, unknown>) => senzaIlCompito(p as ElencoDellaPagina, id) as Record<string, unknown>;
/**
 * Se il server rifiuta la risposta, l'elenco si rilegge (la 983 del registro delle decisioni): Inertia rimette le prop di prima della risposta, ma una lettura
 * arrivata nel frattempo (i numeri del minuto) le ha già prese senza il compito, che resterebbe sparito.
 */
const rileggiLElenco = () => router.reload({ only: PROP_DELL_ELENCO, reset: ['tasks'] });
// Il messaggio dopo una risposta, in alto, una volta: «Mostra altri 15» non lo rimette.
const page = usePage<{ flash: { message?: Flash } }>();
const flashMessage = computed(() => page.props.flash?.message);
const giroFlash = useGiroFlashDelleVisiteIntere();

const mostraGuida = ref(false);
const cassettoAperto = ref(false);

/**
 * Il cassetto «Statistiche» (la 976 del registro delle decisioni). I numeri sono una prop facoltativa del server: si chiedono solo loro (`only`), per il
 * periodo, e l'indirizzo resta quello della pagina (`preserveUrl`). Passando sul pulsante si precaricano (30 secondi); all'apertura si rileggono sempre,
 * perché una risposta a un compito li cambia; aperto il cassetto, si precarica anche l'altro periodo, così la linguetta risponde subito.
 */
const statisticheAperte = ref(false);
const statisticheMontate = ref(false);
const periodo = ref<Periodo>('3m');
const altroPeriodo = (p: Periodo): Periodo => (p === '3m' ? '12m' : '3m');
const richiestaStatistiche = (p: Periodo) => ({ method: 'get' as const, data: { periodo: p }, only: ['statistiche'], preserveUrl: true });
function precaricaStatistiche(p: Periodo) {
    router.prefetch?.(window.location.href, richiestaStatistiche(p), { cacheFor: '30s', cacheTags: [ETICHETTA_PRECARICAMENTI] });
}
/**
 * Le letture che una nuova rende vecchie (la 983 del registro delle decisioni): il cassetto di un altro periodo, e i numeri del minuto partiti prima di un
 * filtro. Inertia annulla da sé le letture in viaggio solo quando cambia il percorso, e un filtro cambia solo l'indirizzo.
 */
function annullabile(prendi: (t: CancelToken | null) => void, attuale: () => CancelToken | null) {
    let questa: CancelToken | null = null;

    return {
        onCancelToken: (t: CancelToken) => { questa = t; prendi(t); },
        onFinish: () => { if (attuale() === questa) prendi(null); },
    };
}
let statisticheInViaggio: CancelToken | null = null;
let minutoInViaggio: CancelToken | null = null;
function leggiStatistiche(p: Periodo) {
    statisticheInViaggio?.cancel();
    router.visit(window.location.href, { ...richiestaStatistiche(p), preserveState: true, preserveScroll: true, showProgress: false, async: true,
        ...annullabile((t) => { statisticheInViaggio = t; }, () => statisticheInViaggio) });
}
function apriStatistiche() {
    statisticheMontate.value = true;
    statisticheAperte.value = true;
    leggiStatistiche(periodo.value);
    precaricaStatistiche(altroPeriodo(periodo.value));
}
function scegliPeriodo(p: Periodo) {
    periodo.value = p;
    leggiStatistiche(p);
}
// «Per tipo»: al più 8 barre nel riquadro (la regola delle 8); oltre, «e altri N tipi» apre una finestra con tutti i tipi, e un clic su un tipo filtra.
const BARRE_DEI_TIPI = 8;
const graficiNelRiquadro = computed<Grafici | null>(() => (!props.grafici ? null : props.grafici.tipi.length > BARRE_DEI_TIPI
    ? { ...props.grafici, tipi: props.grafici.tipi.slice(0, BARRE_DEI_TIPI) } : props.grafici));
const altriTipi = computed(() => Math.max(0, (props.grafici?.tipi.length ?? 0) - BARRE_DEI_TIPI));
// I compiti senza scadenza nel grafico per età, a righe (la 982 e la 984 del registro delle decisioni): la chiave lo dice solo se ce ne sono.
const conSenzaScadenza = computed(() => (props.grafici?.eta ?? []).some((b) => (b.senza_scadenza ?? 0) > 0));
// La chiave del grafico per età con la sua scala (la 984): un quadratino per fascia, con gli angoli appena tondi come nel riquadro del mouse, nel colore
// della barra, in chiaro e in scuro; le righe del pezzo senza scadenza come nel grafico. I colori sono quelli del grafico, da `actionInbox.ts`.
const quadratino = (fascia: string) => ({ '--chiaro': SCALA_DELLE_FASCE.chiaro[fascia], '--scuro': SCALA_DELLE_FASCE.scuro[fascia] });
const QUADRATINO_A_RIGHE = {
    '--riga-chiaro': RIGHE_SENZA_SCADENZA.chiaro.riga, '--fondo-chiaro': RIGHE_SENZA_SCADENZA.chiaro.fondo,
    '--riga-scuro': RIGHE_SENZA_SCADENZA.scuro.riga, '--fondo-scuro': RIGHE_SENZA_SCADENZA.scuro.fondo,
    backgroundImage: 'repeating-linear-gradient(135deg, var(--riga) 0 1.5px, var(--fondo) 1.5px 3.5px)',
};
const finestraTipi = ref(false);
function scegliTipo(tipo: string) {
    finestraTipi.value = false;
    alterna('tipo', tipo);
}

// I sei mesi per agire: una fila sola per la colonna e il cassetto.
const seiMesi = reactive(useSeiMesiDelloStudio(() => props.seiMesiCondomini));

const nomeDelCondominio = computed(() => (props.filtri.condominio_id ? props.condomini.find((c) => c.id === props.filtri.condominio_id)?.nome ?? null : null));
const scheda = computed(() => props.filtri.scheda ?? 'tutti');
const attivi = computed(() => filtriAttivi(props.filtri, props.grafici));
const aperti = computed(() => props.schede?.tutti ?? props.counts.all);

/**
 * Le prop dell'elenco. Le card, i grafici, «Dove si accumulano» e i sei mesi seguono solo il condominio: una linguetta, una barra, una card filtro, la
 * ricerca o l'ordine rileggono solo queste, e l'elenco da capo.
 */
const PROP_DELL_ELENCO = ['tasks', 'schede', 'gruppi', 'modo', 'anteprima', 'filtri'];
/** L'elenco che si sta rileggendo: il segno di caricamento accanto al numero dei compiti. */
const elencoInArrivo = ref(false);
/**
 * La visita di un filtro cambiato: i filtri nell'indirizzo; se il condominio non cambia, solo le prop dell'elenco, da capo. Un filtro che non può stare con
 * quello acceso lo spegne (la 985 del registro delle decisioni): vale per le linguette, le card, le barre dei due grafici e «E altri N», e per i precaricamenti.
 */
function visita(cambia: Partial<Filtri>) {
    const nuovi = { ...props.filtri, ...conLUltimoClic(props.filtri, cambia) };
    const soloLElenco = (nuovi.condominio_id ?? null) === (props.filtri.condominio_id ?? null);

    return { dati: parametri(nuovi), soloLElenco, parti: soloLElenco ? { only: PROP_DELL_ELENCO, reset: ['tasks'] } : {} };
}
/**
 * Rilegge con i filtri cambiati: tutti i filtri sono nell'indirizzo. La pagina resta dov'è (`preserveScroll`, `preserveState`), senza la barra di avanzamento in
 * cima; se il condominio non cambia, solo l'elenco.
 */
function vai(cambia: Partial<Filtri>, dopo?: () => void) {
    const { dati, parti } = visita(cambia);
    minutoInViaggio?.cancel();
    router.get(route('admin.inbox'), dati, {
        preserveState: true,
        preserveScroll: true,
        showProgress: false,
        ...parti,
        onStart: () => { elencoInArrivo.value = true; },
        onSuccess: () => { if (dopo) nextTick(dopo); },
        onFinish: () => { elencoInArrivo.value = false; },
    });
}
/**
 * Precarica la visita che un clic farebbe (30 secondi, svuotati da ogni risposta a un compito): il clic trova la scheda già pronta. Solo l'elenco: un
 * altro condominio rilegge la pagina, e non si precarica; la scheda che si sta guardando nemmeno.
 */
let precaricata = '';
watch(() => props.filtri, () => { precaricata = ''; });
function precarica(cambia: Partial<Filtri>) {
    const { dati, soloLElenco, parti } = visita(cambia);
    const chiave = JSON.stringify(dati);
    if (!soloLElenco || chiave === precaricata || chiave === JSON.stringify(parametri(props.filtri))) return;
    precaricata = chiave;
    router.prefetch?.(route('admin.inbox'), { method: 'get', data: dati, ...parti }, { cacheFor: '30s', cacheTags: [ETICHETTA_PRECARICAMENTI] });
}
const cambioAlterno = <K extends 'quando' | 'tipo'>(chiave: K, valore: string) => ({ [chiave]: props.filtri[chiave] === valore ? null : valore }) as Partial<Filtri>;
const alterna = <K extends 'quando' | 'tipo'>(chiave: K, valore: string) => vai(cambioAlterno(chiave, valore));
/** Una barra del grafico per età: scelta, restringe la sua scheda; scelta di nuovo, torna alla scheda. */
const scegliFascia = (fascia: string) => vai({ quando: props.filtri.quando === fascia ? schedaDellaFascia(fascia) : fascia });
const togliFiltro = (chiave: FiltroAttivo) => vai(chiave === 'quando' ? { quando: schedaDellaFascia(props.filtri.quando ?? '') } : chiave === 'mie' ? { mie: false } : { tipo: null });

// Le linguette: le tre schede, e «Le mie», che si accende e si spegne da sé e vale con la scheda scelta.
const linguette = computed<Linguetta[]>(() => [
    ...SCHEDE.map((s) => ({ chiave: s.chiave, etichetta: s.etichetta, numero: props.schede[s.chiave], evidenzia: s.chiave === 'scaduti' && props.schede.scaduti > 0 })),
    { chiave: 'mie', etichetta: LE_MIE, numero: props.le_mie ?? 0, separata: true, alterna: true, accesa: !!props.filtri.mie, titolo: 'Le segnalazioni assegnate a te' },
]);
/** «Le mie» (la 487 del registro delle decisioni): un clic lascia solo i compiti delle segnalazioni assegnate a chi guarda, un altro lo toglie. */
const cambioDellaLinguetta = (chiave: string): Partial<Filtri> => (chiave === 'mie' ? { mie: !props.filtri.mie }
    : { quando: SCHEDE.find((s) => s.chiave === chiave)?.quando ?? null });
const scegliLinguetta = (chiave: string) => vai(cambioDellaLinguetta(chiave));

// Le quattro card: un clic filtra l'elenco, un altro toglie il filtro. Gli scaduti sono nella linguetta, i sei mesi nel loro riquadro.
const TIPO_DELLA_CARD: Record<string, string> = { segnalazioni: 'segnalazione_guasto', bonifici: 'verifica_pagamento', da_moderare: 'da_moderare' };
const card = computed<CardNumero[]>(() => {
    const urgenti = props.counts.segnalazioni_urgenti ?? 0;

    return [
        { chiave: 'settimana', etichetta: 'Prossimi 7 giorni', numero: props.counts.settimana, attiva: props.filtri.quando === 'prossimi_7', icona: CalendarClock },
        { chiave: 'segnalazioni', etichetta: 'Segnalazioni', numero: props.counts.segnalazioni, attiva: props.filtri.tipo === 'segnalazione_guasto', icona: Wrench,
            nota: urgenti > 0 ? `${numero(urgenti)} ${urgenti === 1 ? 'urgente' : 'urgenti'}` : undefined },
        { chiave: 'bonifici', etichetta: 'Bonifici segnalati', numero: props.counts.bonifici, attiva: props.filtri.tipo === 'verifica_pagamento', icona: Banknote },
        { chiave: 'da_moderare', etichetta: 'Da moderare', numero: props.counts.da_moderare ?? 0, attiva: props.filtri.tipo === 'da_moderare', icona: ClipboardCheck },
    ];
});
const cambioDellaCard = (chiave: string) => (chiave === 'settimana' ? cambioAlterno('quando', 'prossimi_7') : cambioAlterno('tipo', TIPO_DELLA_CARD[chiave]));
const scegliCard = (chiave: string) => vai(cambioDellaCard(chiave));

// La ricerca: si manda dopo una pausa nella scrittura, o subito con Invio.
const cerca = ref(props.filtri.cerca ?? '');
watch(() => props.filtri.cerca, (c) => { if ((c ?? '') !== cerca.value.trim()) cerca.value = c ?? ''; });
let attesa: ReturnType<typeof setTimeout> | null = null;
function cercaSubito() {
    if (attesa) clearTimeout(attesa);
    attesa = null;
    if ((props.filtri.cerca ?? '') !== cerca.value.trim()) vai({ cerca: cerca.value.trim() || null });
}
function cercaDopo() {
    if (attesa) clearTimeout(attesa);
    attesa = setTimeout(cercaSubito, 400);
}
function azzeraRicerca() {
    cerca.value = '';
    cercaSubito();
}

/** «E altri N»: la scheda del gruppo; i gruppi senza una scheda (da decidere, le segnalazioni, i bonifici, da moderare) il loro tipo. */
const cambioDelGruppo = (g: Gruppo): Partial<Filtri> => (g === 'scaduti' ? { quando: 'scaduti' } : g === 'avanti' ? { quando: 'in_arrivo' }
    : { tipo: g === 'da_decidere' ? 'email_ferme' : g === 'segnalazioni' ? 'segnalazione_guasto' : g === 'da_moderare' ? 'da_moderare' : 'verifica_pagamento' });
/**
 * «E altri N» sta in fondo alla card del gruppo, spesso molto sotto: quando la scheda arriva, la pagina torna alla riga delle linguette, dove l'elenco
 * comincia (scelta 1463), ma solo se si era più in basso. Le linguette, le card e gli altri filtri restano dove sono.
 */
const rigaDelleLinguette = ref<HTMLElement | null>(null);
const apriGruppo = (g: Gruppo) => vai(cambioDelGruppo(g), () => portaInVista(rigaDelleLinguette.value));

/** Il precaricamento al passaggio del puntatore o della tastiera: la linguetta, la card filtro o «E altri N» sotto di esso. */
const sotto = (e: Event, selettore: string) => (e.target instanceof Element ? e.target.closest<HTMLElement>(selettore) : null);
function precaricaLinguetta(e: Event) {
    const chiave = sotto(e, '[data-stato]')?.dataset.stato;
    if (chiave) precarica(cambioDellaLinguetta(chiave));
}
function precaricaCard(e: Event) {
    const chiave = sotto(e, '[data-card-filtro]')?.dataset.cardFiltro;
    if (chiave) precarica(cambioDellaCard(chiave));
}
function precaricaGruppo(e: Event) {
    const gruppo = sotto(e, '[data-testid="e-altri"]')?.closest<HTMLElement>('[data-gruppo]')?.dataset.gruppo as Gruppo | undefined;
    if (gruppo) precarica(cambioDelGruppo(gruppo));
}

/**
 * Le card, le linguette e «Le mie» si rileggono da sole ogni minuto: un compito chiuso da un collega, una segnalazione arrivata dal portale. Solo i numeri:
 * l'elenco resta com'è finché non lo si tocca. Con la scheda del browser nascosta Inertia le rilegge più di rado.
 */
usePoll(60_000, () => ({ only: ['counts', 'schede', 'le_mie'], showProgress: false, ...annullabile((t) => { minutoInViaggio = t; }, () => minutoInViaggio) }));

/** Nelle schede, le righe caricate divise nei loro gruppi: ogni gruppo nella sua card, con il numero del server. */
const gruppiDellElenco = computed(() => {
    const gruppi: Array<{ gruppo: Gruppo; titolo: string; numero: number; righe: RigaCompito[] }> = [];
    for (const v of righeConIGruppi(props.tasks?.data ?? [], props.gruppi)) {
        if (v.tipo === 'gruppo') gruppi.push({ gruppo: v.gruppo, titolo: v.titolo, numero: v.numero, righe: [] });
        else gruppi.at(-1)?.righe.push(v.riga);
    }

    return gruppi;
});
const mostrateInAnteprima = computed(() => props.anteprima.reduce((n, g) => n + g.righe.length, 0));
const totaleElenco = computed(() => props.tasks?.total ?? (props.gruppi.da_decidere ?? 0) + props.gruppi.scaduti + (props.gruppi.segnalazioni ?? 0) + props.gruppi.bonifici + (props.gruppi.da_moderare ?? 0) + props.gruppi.avanti);
const vuoto = computed(() => (props.modo === 'anteprima' ? props.anteprima.length === 0 : (props.tasks?.data ?? []).length === 0));
/** Il primo gruppo a video: quando ha il titolo (non è degli scaduti), la colonna di destra scende della sua altezza. */
const primoGruppo = computed<Gruppo | null>(() => (vuoto.value ? null : props.modo === 'anteprima' ? props.anteprima[0]?.gruppo ?? null : gruppiDellElenco.value[0]?.gruppo ?? null));
const massimoDove = computed(() => Math.max(1, ...(props.dove ?? []).map((d) => d.valore)));

/** Le voci del menu dell'ordine: il valore nell'indirizzo e il nome. */
const OPZIONI_ORDINE = ORDINI.map((o) => ({ value: o.valore, label: o.etichetta }));

/** I pulsanti con il bordo della prima riga, come nei documenti; «Guida» è nera, ultima. Nel tema scuro grigi, come quelli delle righe. */
const BORDO = 'inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg border border-neutral-300 bg-card px-3 text-xs font-semibold whitespace-nowrap text-foreground shadow-2xs transition-colors hover:bg-muted/70 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700';
/** Un riquadro della colonna di destra: il titolo e la descrizione in una fascia, sotto il contenuto. */
const RIQUADRO = 'overflow-hidden rounded-xl border border-border bg-card shadow-2xs';

/**
 * Le email ferme: «Scegli quali mandare» del compito apre la finestra con l'elenco del suo condominio (o dello studio); la apre anche l'indirizzo con
 * `email_ferme` (il collegamento «decidi nell'Action inbox» del registro degli invii). Chiusa, l'indirizzo torna senza; scelto, l'elenco si rilegge.
 */
const ferme = ref<RichiestaFerme>({ condominio: null });
const fermeAperta = ref(false);
const esitoFerme = ref<string | null>(null);
function apriLeFerme(r: RigaCompito) {
    ferme.value = richiestaDalCompito(r.azione.url ?? r.context?.action_url, r.condominio_id);
    fermeAperta.value = true;
}
onMounted(() => {
    const dallIndirizzo = typeof window === 'undefined' ? null : richiestaDallIndirizzo(window.location.search);
    if (dallIndirizzo) {
        ferme.value = dallIndirizzo;
        fermeAperta.value = true;
    }
});
watch(fermeAperta, (aperta) => {
    if (aperta || typeof window === 'undefined') return;
    const indirizzo = new URL(window.location.href);
    if (!indirizzo.searchParams.has('email_ferme')) return;
    indirizzo.searchParams.delete('email_ferme');
    window.history.replaceState(window.history.state, '', indirizzo.toString());
});
function decisoSulleFerme(frase: string) {
    esitoFerme.value = frase;
    router.reload({ preserveScroll: true });
}
</script>

<template>
    <Head :title="TITOLO" />

    <AppLayout sfondo="grigio">
        <div class="mx-auto w-full max-w-7xl space-y-5 px-4 py-6 sm:px-6">
            <h1 class="sr-only">{{ TITOLO }}</h1>

            <div v-if="flashMessage">
                <Alert :key="giroFlash" :message="flashMessage.message" :type="flashMessage.type" />
            </div>
            <div v-if="esitoFerme" data-testid="esito-email-ferme">
                <Alert :message="esitoFerme" type="success" />
            </div>

            <!-- RIGA 1: «‹ Dashboard» a sinistra, come nelle altre pagine, con le linguette; a destra «Statistiche» e la Guida (ultima). Al telefono le linguette sotto.
                 Alta almeno 38 pixel come nelle altre pagine dello studio: «Guida» sta alla stessa altezza. -->
            <div ref="rigaDelleLinguette" data-riga-linguette class="flex flex-wrap items-center gap-2.5 sm:min-h-[38px]">
                <Link :href="route('admin.dashboard')" data-testid="torna-dashboard" :class="BORDO">
                    <ChevronLeft class="size-3.5 shrink-0" aria-hidden="true" /><span>Dashboard</span>
                </Link>
                <LinguetteStatoElenco class="order-last basis-full md:order-none md:basis-auto" :linguette="linguette" :attiva="scheda"
                    aria-label="Le schede dell'elenco" @scegli="scegliLinguetta" @mouseover="precaricaLinguetta" @focusin="precaricaLinguetta" />
                <div class="ml-auto flex shrink-0 items-center gap-2">
                    <button type="button" data-testid="apri-statistiche" :class="BORDO" aria-haspopup="dialog" :aria-expanded="statisticheAperte ? 'true' : 'false'"
                        @click="apriStatistiche" @mouseenter="precaricaStatistiche(periodo)" @focus="precaricaStatistiche(periodo)">
                        <ChartColumn class="size-3.5 shrink-0" aria-hidden="true" /><span>Statistiche</span>
                    </button>
                    <button type="button" data-testid="pulsante-guida"
                        class="inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-2.5 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
                        @click="mostraGuida = true">
                        <BookOpen class="size-3.5 shrink-0" aria-hidden="true" /><span>Guida</span>
                    </button>
                </div>
            </div>

            <!-- RIGA 2: le quattro card filtro. -->
            <CardNumeriElenco :card="card" nome="action-inbox" aria-label="I compiti da guardare" @scegli="scegliCard" @mouseover="precaricaCard" @focusin="precaricaCard" />

            <!-- RIGA 3: la ricerca, il condominio, l'ordine, il numero dei compiti; sotto, i filtri accesi. -->
            <div data-card-ricerca class="space-y-2.5 rounded-xl border border-border bg-card px-3.5 py-2.5 shadow-2xs">
                <div class="flex flex-col gap-2.5 lg:flex-row lg:items-center lg:justify-between">
                    <div class="flex flex-1 flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center">
                        <div class="relative w-full min-w-0 sm:max-w-[290px] sm:flex-1">
                            <Search class="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
                            <input v-model="cerca" type="text" autocomplete="off" data-testid="cerca" :placeholder="SEGNAPOSTO_RICERCA" :aria-label="ETICHETTA_RICERCA"
                                class="h-8 w-full rounded-md border border-border bg-card pr-8 pl-8 text-[13px] text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
                                @input="cercaDopo" @keydown.enter.prevent="cercaSubito" />
                            <button v-if="cerca" type="button" data-testid="azzera-ricerca" title="Azzera ricerca" aria-label="Azzera ricerca"
                                class="absolute top-1/2 right-1.5 inline-flex size-5 -translate-y-1/2 cursor-pointer items-center justify-center rounded text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                                @click="azzeraRicerca">
                                <X class="size-3.5" aria-hidden="true" />
                            </button>
                        </div>
                        <SceltaCondominio :condomini="condomini" :scelto="filtri.condominio_id" tutti="Tutti i condomini"
                            @scegli="(id) => vai({ condominio_id: id === null ? null : Number(id) })">
                            <template #default>
                                <button type="button" data-testid="filtro-condominio"
                                    class="flex h-8 w-full cursor-pointer items-center justify-between gap-1.5 rounded-md border border-border bg-card px-2.5 text-left text-[13px] transition-colors hover:border-foreground/40 focus:border-foreground focus:outline-none sm:w-[190px]">
                                    <span class="min-w-0 truncate" :class="nomeDelCondominio ? 'font-medium text-foreground' : 'text-muted-foreground'">{{ nomeDelCondominio ?? 'Tutti i condomini' }}</span>
                                    <ChevronDown class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                                </button>
                            </template>
                        </SceltaCondominio>
                        <div class="w-full sm:w-[190px]" data-testid="ordine">
                            <MenuFiltroSelect :model-value="filtri.ordine" :options="OPZIONI_ORDINE" aria-label="L'ordine dell'elenco" :searchable="false" :clearable="false"
                                @update:model-value="(v) => v && vai({ ordine: v })" />
                        </div>
                    </div>
                    <span data-testid="aperti-elenco" class="inline-flex items-center gap-1.5 text-xs font-medium whitespace-nowrap text-muted-foreground tabular-nums">
                        <Loader v-if="elencoInArrivo" class="size-3.5 animate-spin" data-testid="elenco-in-caricamento" aria-label="Carico l'elenco" />
                        {{ numero(aperti) }} {{ aperti === 1 ? 'compito' : 'compiti' }}
                    </span>
                </div>

                <!-- I filtri accesi: la barra scelta, il tipo, «Le mie»; ognuno si toglie da sé, o tutti insieme. -->
                <div v-if="attivi.length" data-chip-filtri class="flex flex-wrap items-center gap-1.5 border-t border-border/70 pt-2">
                    <button v-for="f in attivi" :key="f.chiave" type="button" data-testid="filtro-attivo" :aria-label="`Togli il filtro ${f.testo}`"
                        class="inline-flex cursor-pointer items-center gap-1 rounded-md border border-border bg-muted/60 px-2 py-0.5 text-xs font-medium text-foreground transition-colors hover:bg-muted"
                        @click="togliFiltro(f.chiave)">
                        <span>{{ f.testo }}</span><X class="size-3 text-muted-foreground" aria-hidden="true" />
                    </button>
                    <button type="button" data-testid="togli-filtri" class="cursor-pointer px-1 text-xs font-medium text-muted-foreground hover:text-foreground hover:underline"
                        @click="vai({ quando: null, tipo: null, cerca: null, mie: false })">Azzera filtri</button>
                </div>
            </div>

            <!-- RIGA 4: l'elenco a due terzi, i riquadri a destra. -->
            <div class="grid grid-cols-1 items-start gap-5 lg:grid-cols-3">
                <section class="min-w-0 space-y-5 transition-opacity lg:col-span-2" :class="elencoInArrivo ? 'opacity-60' : ''"
                    :aria-busy="elencoInArrivo ? 'true' : 'false'" data-testid="sezione-elenco" @mouseover="precaricaGruppo" @focusin="precaricaGruppo">
                    <h2 class="sr-only">Compiti</h2>

                    <div v-if="vuoto" class="flex flex-col items-center rounded-xl border border-border bg-card px-8 py-14 text-center shadow-2xs">
                        <Inbox class="mb-3 size-8 text-muted-foreground" aria-hidden="true" />
                        <p class="text-sm font-semibold text-foreground">Nessun compito qui.</p>
                        <p class="mt-1 text-xs text-muted-foreground">{{ attivi.length || filtri.cerca ? 'Togli un filtro o cambia la ricerca.' : 'Niente da fare, per adesso.' }}</p>
                    </div>

                    <!-- «Tutti» con più gruppi: l'anteprima di ogni gruppo, con «E altri N» che apre la sua scheda. -->
                    <template v-else-if="modo === 'anteprima'">
                        <GruppoDellInbox v-for="g in anteprima" :key="g.gruppo" :gruppo="g.gruppo" :titolo="titoloDelGruppo(g.gruppo)" :totale="g.numero" :righe="g.righe"
                            :altri="g.numero - g.righe.length" :puo-chiudere="puoChiudere" :senza-condominio="filtri.condominio_id != null" @rispondi="rispondi" @apri="apriGruppo(g.gruppo)"
                            @apri-finestra="apriLeFerme" />
                        <p class="px-1 text-xs text-muted-foreground tabular-nums" data-testid="mostrati">{{ testoMostrati(mostrateInAnteprima, totaleElenco) }}</p>
                    </template>

                    <!-- Le schede, e «Tutti» con un gruppo solo: 15 alla volta, con «Mostra altri 15». Il contenitore serve all'allineamento con la
                         colonna di destra: lo scorrimento infinito mette davanti un elemento vuoto, che dentro la sezione prenderebbe il suo margine. -->
                    <div v-else>
                    <InfiniteScroll data="tasks" manual preserve-url class="space-y-5">
                        <GruppoDellInbox v-for="g in gruppiDellElenco" :key="g.gruppo" :gruppo="g.gruppo" :titolo="g.titolo" :totale="g.numero" :righe="g.righe"
                            :altri="0" :puo-chiudere="puoChiudere" :senza-condominio="filtri.condominio_id != null" @rispondi="rispondi" @apri-finestra="apriLeFerme" />
                        <template #next="{ fetch, hasMore, loading }">
                            <div class="mt-5 flex flex-wrap items-center justify-between gap-3 px-1">
                                <span class="text-xs text-muted-foreground tabular-nums" data-testid="mostrati">{{ testoMostrati(tasks.data.length, totaleElenco) }}</span>
                                <button v-if="hasMore" type="button" data-testid="mostra-altri" :disabled="loading"
                                    class="inline-flex h-8 cursor-pointer items-center justify-center rounded-lg border border-border bg-card px-4 text-xs font-semibold text-foreground shadow-2xs transition-colors hover:bg-muted/70 disabled:cursor-wait disabled:opacity-60 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700"
                                    @click="fetch">
                                    {{ loading ? 'Arrivano…' : testoMostraAltri(tasks.data.length, totaleElenco) }}
                                </button>
                            </div>
                        </template>
                    </InfiniteScroll>
                    </div>
                </section>

                <!-- La colonna di destra: i sei mesi, i due grafici, dove si accumulano. Scende quanto il titolo del primo gruppo. -->
                <div class="min-w-0 space-y-3" :class="primoGruppo && primoGruppo !== 'scaduti' ? 'lg:mt-[1.875rem]' : ''" data-testid="colonna-destra">
                    <SeiMesiColonna :stato="seiMesi" :condominio="nomeDelCondominio" @apri-elenco="cassettoAperto = true" />

                    <section :class="RIQUADRO">
                        <div class="border-b border-border/60 px-5 py-3.5">
                            <h2 class="text-sm font-semibold text-foreground">Da quanto aspettano</h2>
                            <p class="mt-0.5 truncate text-xs text-muted-foreground" data-testid="descrizione-eta" :title="DESCRIZIONE_ETA">{{ DESCRIZIONE_ETA }}</p>
                        </div>
                        <!-- I riquadri arrivano con la pagina; se mancassero, il titolo e un segnaposto della loro altezza. -->
                        <div v-if="!grafici" class="px-5 py-4" data-testid="riquadro-in-arrivo" aria-busy="true">
                            <div class="h-[15.5rem] animate-pulse rounded-lg bg-muted/60"></div>
                        </div>
                        <div v-else class="px-5 py-4">
                            <!-- La chiave su una riga (la 984 del registro delle decisioni): la scala dei rossi e degli azzurri, dal più urgente, e le righe. -->
                            <div data-testid="chiave-eta" class="mb-3 flex items-center gap-3 whitespace-nowrap text-xs text-muted-foreground">
                                <span class="inline-flex items-center gap-1.5"><span class="inline-flex gap-0.5"><span v-for="f in FASCE_SCADUTE_DEL_GRAFICO" :key="f"
                                    data-testid="quadratino-scaduti" :style="quadratino(f)" class="size-2.5 rounded-[2px] bg-(--chiaro) dark:bg-(--scuro)"></span></span>scaduti</span> <span
                                    class="inline-flex items-center gap-1.5"><span class="inline-flex gap-0.5"><span v-for="f in FASCE_IN_ARRIVO_DEL_GRAFICO" :key="f"
                                    data-testid="quadratino-in-arrivo" :style="quadratino(f)" class="size-2.5 rounded-[2px] bg-(--chiaro) dark:bg-(--scuro)"></span></span>in arrivo</span> <span
                                    v-if="conSenzaScadenza" class="inline-flex items-center gap-1.5"><span data-testid="quadratino-a-righe" :style="QUADRATINO_A_RIGHE"
                                    class="size-2.5 rounded-[2px] [--fondo:var(--fondo-chiaro)] [--riga:var(--riga-chiaro)] dark:[--fondo:var(--fondo-scuro)] dark:[--riga:var(--riga-scuro)]"></span>senza scadenza</span>
                            </div>
                            <div class="relative h-44" role="img" :aria-label="descrizioneEta(grafici)" data-testid="grafico-eta">
                                <GraficoDellInbox grafico="eta" :grafici="grafici" :scelta="filtri.quando" @scegli="scegliFascia" />
                            </div>
                            <!-- Che cosa è a righe, su una riga sola (la 982 e la 984 del registro delle decisioni); intera nel suggerimento. -->
                            <p v-if="testoSottoIlGrafico(grafici.fuori)" data-testid="sotto-il-grafico" class="mt-3 truncate max-md:whitespace-normal text-xs text-muted-foreground"
                                :title="testoSottoIlGrafico(grafici.fuori)">{{ testoSottoIlGrafico(grafici.fuori) }}</p>
                        </div>
                    </section>

                    <section :class="RIQUADRO">
                        <div class="border-b border-border/60 px-5 py-3.5">
                            <h2 class="text-sm font-semibold text-foreground">Per tipo</h2>
                            <p class="mt-0.5 text-xs text-muted-foreground">Un clic su un tipo filtra.</p>
                        </div>
                        <div v-if="!grafici || !graficiNelRiquadro" class="px-5 py-4" data-testid="riquadro-in-arrivo" aria-busy="true">
                            <div class="h-24 animate-pulse rounded-lg bg-muted/60"></div>
                        </div>
                        <div v-else class="px-5 py-4">
                            <div class="relative" :style="{ height: `${Math.max(3, graficiNelRiquadro.tipi.length) * 1.75 + 1}rem` }" role="img"
                                :aria-label="descrizioneTipi(grafici)" data-testid="grafico-tipi">
                                <GraficoDellInbox grafico="tipi" :grafici="graficiNelRiquadro" :scelta="filtri.tipo" @scegli="(t) => alterna('tipo', t)" />
                            </div>
                            <button v-if="altriTipi" type="button" data-testid="altri-tipi" class="mt-2 cursor-pointer text-xs font-semibold text-foreground underline-offset-4 hover:underline"
                                @click="finestraTipi = true">{{ testoAltriTipi(altriTipi) }}</button>
                        </div>
                    </section>

                    <section :class="RIQUADRO">
                        <div class="border-b border-border/60 px-5 py-3.5">
                            <h2 class="text-sm font-semibold text-foreground">Dove si accumulano</h2>
                            <p class="mt-0.5 text-xs text-muted-foreground">I condomini con più compiti aperti. Un clic filtra.</p>
                        </div>
                        <div v-if="!dove" class="space-y-2 px-5 py-4" data-testid="riquadro-in-arrivo" aria-busy="true">
                            <div v-for="n in 3" :key="n" class="h-5 animate-pulse rounded-md bg-muted/60"></div>
                        </div>
                        <div v-else class="space-y-0.5 px-3.5 py-3">
                            <component :is="d.condominio_id ? 'button' : 'div'" v-for="d in dove" :key="d.condominio_id ?? 'generale'" data-testid="dove"
                                :type="d.condominio_id ? 'button' : undefined"
                                class="grid w-full grid-cols-[minmax(0,1fr)_6rem_2rem] items-center gap-3 rounded-md px-1.5 py-1 text-left text-[13px]"
                                :class="d.condominio_id ? 'cursor-pointer hover:bg-muted/50' : ''"
                                :title="d.condominio_id ? undefined : 'I compiti senza un condominio'"
                                @click="d.condominio_id && vai({ condominio_id: d.condominio_id })">
                                <span class="min-w-0 truncate text-foreground">{{ d.nome }}</span> <span class="h-1.5 overflow-hidden rounded-sm bg-muted">
                                    <span class="block h-full rounded-sm bg-foreground/70" :style="{ width: `${Math.round((d.valore / massimoDove) * 100)}%` }"></span>
                                </span> <span class="text-right text-xs font-semibold tabular-nums text-foreground">{{ numero(d.valore) }}</span>
                            </component>
                            <p v-if="!dove.length" class="px-1.5 text-xs text-muted-foreground">Nessun compito aperto.</p>
                            <button v-if="filtri.condominio_id" type="button" class="cursor-pointer px-1.5 pt-1 text-xs font-semibold text-foreground underline-offset-4 hover:underline"
                                @click="vai({ condominio_id: null })">Tutti i condomini</button>
                        </div>
                    </section>
                </div>
            </div>
        </div>

        <SeiMesiCassetto v-model:open="cassettoAperto" :stato="seiMesi" :condominio="nomeDelCondominio" @riprova="seiMesi.riprova" />
        <!-- Il cassetto «Statistiche» si monta la prima volta che lo si apre: Chart.js e i suoi grafici arrivano solo allora. -->
        <StatisticheDellInbox v-if="statisticheMontate" v-model:open="statisticheAperte" :statistiche="statistiche ?? null" :periodo="periodo"
            :condominio="nomeDelCondominio" @periodo="scegliPeriodo" />
        <ActionInboxGuide v-model:open="mostraGuida" />

        <!-- Tutti i tipi aperti, quando sono più delle 8 barre del riquadro «Per tipo»: un clic su un tipo filtra l'elenco, come una barra. -->
        <Dialog v-model:open="finestraTipi">
            <DialogContent :show-close-button="false" class="max-h-[92dvh] gap-0 overflow-y-auto p-0 sm:max-w-[480px]" data-testid="finestra-tipi">
                <DialogHeader class="space-y-0 border-b border-border/60 px-5 py-4 text-left">
                    <div class="flex items-start justify-between gap-3">
                        <DialogTitle>Per tipo</DialogTitle>
                        <DialogClose :class="CROCETTA"><X class="size-4" aria-hidden="true" /><span class="sr-only">Chiudi</span></DialogClose>
                    </div>
                    <DialogDescription class="mt-1 text-xs text-muted-foreground">Tutti i tipi dei compiti aperti, dal più numeroso. Un clic su un tipo filtra l'elenco.</DialogDescription>
                </DialogHeader>
                <div class="grid gap-0.5 px-3 py-3">
                    <button v-for="t in grafici?.tipi ?? []" :key="t.tipo" type="button" data-testid="voce-tipo" :aria-pressed="filtri.tipo === t.tipo"
                        class="grid cursor-pointer grid-cols-[minmax(0,1fr)_5rem] items-center gap-3 rounded-md px-2 py-1.5 text-left text-[13px] text-foreground hover:bg-muted/50"
                        :class="filtri.tipo === t.tipo ? 'bg-muted font-semibold' : ''"
                        @click="scegliTipo(t.tipo)">
                        <span class="truncate">{{ t.etichetta }}</span> <span class="text-right text-xs font-semibold tabular-nums">{{ numero(t.valore) }}</span>
                    </button>
                </div>
            </DialogContent>
        </Dialog>
        <RisposteDelCompito ref="risposte" :oggi="oggi ?? ''" :ottimista="toglieIlCompito" :se-rifiutata="rileggiLElenco" />
        <EmailFermeDialog v-model:open="fermeAperta" :richiesta="ferme" @deciso="decisoSulleFerme" />
    </AppLayout>
</template>
