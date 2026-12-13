<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La scheda «Controlli» del rendiconto: i controlli, con i numeri veri, e le registrazioni oltre il confine dell'esercizio nei due versi, con l'effetto
 * sul riepilogo, la tabella per tipo e l'elenco (a pagine, con i filtri). Nessun pulsante «correggi»: il programma non sposta le registrazioni da un
 * esercizio all'altro. Ogni numero arriva dal server (`ControlliDelRendiconto`, `AnnoACavallo`).
 *
 * Il controllo della banca, quando l'estratto e la contabilità non coincidono, ha sotto ogni conto le possibili cause che il programma trova nei movimenti
 * (`PisteDellaBanca`): ognuna con la correzione consigliata, che apre l'azione che il programma ha già, e «Ignora» con una nota, che resta nel registro.
 */
import { computed, ref } from 'vue';
import { Deferred, Head, Link, router, usePage } from '@inertiajs/vue3';
import vSelect from 'vue-select';
import GestionaleLayout from '@/layouts/GestionaleLayout.vue';
import MovimentiLayout from '@/layouts/gestionale/MovimentiLayout.vue';
import PageHeaderGuide from '@/components/PageHeaderGuide.vue';
import RendicontoControlliGuide from '@/components/guides/RendicontoControlliGuide.vue';
import ProspettoChiusuraApertura from '@/components/gestionale/esercizi/ProspettoChiusuraApertura.vue';
import RendicontoSchede from '@/components/gestionale/movimenti/rendiconto/RendicontoSchede.vue';
import FinestraChiudiILavori from '@/components/gestionale/gestioni/FinestraChiudiILavori.vue';
import Alert from '@/components/Alert.vue';
import type { Flash } from '@/types/flash';
import { usePermission } from '@/composables/permissions';
import { useCurrencyFormatter } from '@/composables/useCurrencyFormatter';
import { euroFermo } from '@/lib/euroFermo';
import { Button } from '@/components/ui/button';
import { CheckCircle2, XCircle, AlertTriangle, CircleDashed, Info, ArrowRight, ListChecks, CalendarRange, Printer, Landmark, EyeOff, RotateCcw } from 'lucide-vue-next';
import type { Building } from '@/types/buildings';
import type { Esercizio } from '@/types/gestionale/esercizi';

// «non_calcolato»: un controllo del conguaglio che la richiesta non ha calcolato (senza la sua lettura), o la banca senza l'estratto scritto.
type Esito = 'quadra' | 'non_quadra' | 'segnalazione' | 'non_calcolato' | 'per_sapere';
interface Correzione { etichetta: string; rotta: string; parametri: Record<string, number | string>; query: Record<string, number | string> }
interface Pista { chiave: string; tipo: string; frase: string; correzione: Correzione | null; ignorata: { quando: string; utente: string; nota: string } | null }
interface ContoBanca { cassa_id: number; cassa: string; data: string; estratto: number | null; contabilita: number; sul_conto?: number; nei_fondi?: number; differenza: number | null; piste?: Pista[] }
interface Controllo {
    id: string; nome: string; titolo: string; sinistra: number; destra: number; segno?: string; cifra_testo?: string; esito: Esito; nota: string; rimedio: string | null; azione: string | null;
    azione_parametro?: string | null; non_letto?: boolean;
    /** Il controllo della banca: quanti conti, di quanti è scritto l'estratto, e i conti con le possibili cause di una differenza. */
    conti?: number; scritti?: number; banche?: ContoBanca[];
    /** «Casse reali sotto zero»: quante parti libere di un conto sono andate sotto zero con il conto (i fondi dentro) sopra zero. */
    liberi?: number;
}
interface RigaConfine { scrittura_id: number; verso: 'A' | 'B'; data: string; esercizio_id: number; esercizio: string; protocollo: string | null; tipo: string; categoria: string; etichetta: string; causale: string | null; importo: number; rossa: boolean; senza_esercizio: boolean; nota: string | null }
interface AnnoACavallo {
    dal: string; al: string; numero: number; rosse: number; da_leggere: number;
    versi: Record<'A' | 'B', { numero: number; rosse: number; da_leggere: number }>;
    effetto: Record<'A' | 'B', { quote: number; costi: number; entrate: number; pregresse: number; frase: string | null }>;
    per_tipo: { verso: 'A' | 'B'; tipo: string; etichetta: string; numero: number; importo: number; rosse: number }[];
    filtri: { verso: string | null; tipo: string | null; colore: string | null };
    righe_filtrate: number; righe: RigaConfine[];
    pagine: { current_page: number; last_page: number; per_page: number; total: number; from: number | null; to: number | null; nome: string };
    fuori_da_ogni_esercizio: { fuori: number; nel_periodo: number; prevale: boolean }; frase_norma: string; rimedi: string[];
}

const props = defineProps<{
    condominio: Building; condomini: Building[]; esercizio: Esercizio; esercizi: Esercizio[];
    controlli: Controllo[]; esito: { frase: string; riga_fissa: string }; anno_a_cavallo: AnnoACavallo;
    /** Il prospetto «chiusura e apertura» (decisione 1304): c'è finché l'esercizio è terminato o approvato e il nuovo esiste; arriva differito. */
    con_il_prospetto?: boolean; prospetto?: InstanceType<typeof ProspettoChiusuraApertura>['$props']['prospetto'] | null;
}>();

const { generatePath, generateRoute } = usePermission();
const { euro } = useCurrencyFormatter();
const a = computed(() => props.anno_a_cavallo);
const base = { condominio: props.condominio.id, esercizio: props.esercizio.id };
// «Chiudi i lavori» dal promemoria dei lavori in corso (Coda 1037): la finestra con le cifre, e dopo il clic il messaggio in cima.
const chiudiLavori = ref<number | null>(null);
const pagina = usePage<{ flash?: { message?: Flash } }>();
const messaggio = computed(() => pagina.props.flash?.message);
const formatData = (iso: string) => { const [y, m, g] = iso.slice(0, 10).split('-'); return `${g}/${m}/${y}`; };

const coloreEsito = (e: Esito) => ({ quadra: 'text-emerald-700 dark:text-emerald-400', non_quadra: 'text-rose-700 dark:text-rose-400', segnalazione: 'text-amber-700 dark:text-amber-400', per_sapere: 'text-sky-700 dark:text-sky-400', non_calcolato: 'text-slate-500 dark:text-slate-400' }[e]);
const iconaEsito = (e: Esito) => ({ quadra: CheckCircle2, non_quadra: XCircle, segnalazione: AlertTriangle, per_sapere: Info, non_calcolato: CircleDashed }[e]);
const testoEsito = (e: Esito) => ({ quadra: 'torna', non_quadra: 'non torna', segnalazione: 'da leggere', per_sapere: 'per sapere', non_calcolato: 'non calcolato' }[e]);
const conteggio = (c: Controllo): string | null => {
    // Una frase al posto delle due cifre, quando le cifre non dicono che cosa non torna (le righe di cassa senza la loro cassa).
    if (c.cifra_testo) return c.cifra_testo;
    if (c.id === 'CN') return `${c.sinistra} ${c.sinistra === 1 ? 'cassa' : 'casse'} sotto zero` + (c.liberi ? `; ${c.liberi} ${c.liberi === 1 ? 'parte libera' : 'parti libere'} sotto zero` : '');
    if (c.id === 'AC') return `${c.sinistra} ${c.sinistra === 1 ? 'registrazione' : 'registrazioni'} oltre il confine`;
    if (c.id === 'GE') return `${c.sinistra} ${c.sinistra === 1 ? 'fattura' : 'fatture'} con voci di un'altra gestione`;
    // I quattro controlli del conguaglio senza la lettura non hanno cifre; i due per unità dicono quante non tornano su quante.
    if (c.non_letto) return '—';
    // La banca senza un conto, o senza l'estratto scritto: non due cifre a zero, ma che cosa manca.
    if (c.id === 'BC' && c.conti === 0) return 'nessun conto in banca';
    if (c.id === 'BC' && c.esito === 'non_calcolato') return c.scritti ? `saldo della banca scritto per ${c.scritti} ${c.scritti === 1 ? 'conto' : 'conti'} su ${c.conti}` : 'saldo della banca non scritto';
    if (c.id === 'CU' || c.id === 'CB') return `${c.sinistra} unità su ${c.destra} non ${c.sinistra === 1 ? 'torna' : 'tornano'}`;
    return null;
};

const hrefAzione = (c: Controllo): string | null => {
    switch (c.azione) {
        case 'libro-giornale': return generatePath('gestionale/:condominio/esercizi/:esercizio/scritture', base);
        case 'prima-nota': return generatePath('gestionale/:condominio/esercizi/:esercizio/registro-contabilita', base) + (c.azione_parametro ? `?search=${encodeURIComponent(c.azione_parametro)}` : '');
        case 'giroconti': return generatePath('gestionale/:condominio/giroconti', { condominio: props.condominio.id });
        case 'casse': return generatePath('gestionale/:condominio/casse', { condominio: props.condominio.id });
        case 'esercizio': return generatePath('gestionale/:condominio/esercizi/:esercizio/edit', base);
        case 'cassa': return generatePath('gestionale/:condominio/casse/:cassa/edit', { condominio: props.condominio.id, cassa: c.azione_parametro ?? '' });
        case 'riepilogo': return generatePath('gestionale/:condominio/esercizi/:esercizio/rendiconto/riepilogo-finanziario', base);
        case 'condomini': return generatePath('gestionale/:condominio/esercizi/:esercizio/rendiconto/condomini', base);
        case 'conguaglio': return generatePath('gestionale/:condominio/esercizi/:esercizio/rendiconto/conguaglio', base);
        case 'titolari': return generatePath('gestionale/:condominio/immobili/:immobile/anagrafiche', { condominio: props.condominio.id, immobile: c.azione_parametro ?? '' });
        case 'piano': return generatePath('gestionale/:condominio/esercizi/:esercizio/piani-rate/:pianoRate', { ...base, pianoRate: c.azione_parametro ?? '' });
        case 'anno-a-cavallo': return '#anno-a-cavallo';
        case 'nota': return generatePath('gestionale/:condominio/esercizi/:esercizio/rendiconto/nota', base);
        case 'gestione': return generatePath('gestionale/:condominio/esercizi/:esercizio/gestioni/:gestione/edit', { ...base, gestione: c.azione_parametro ?? '' });
        case 'gestione-nuova': return generatePath('gestionale/:condominio/esercizi/:esercizio/gestioni/create', base);
        case 'tabella': return generatePath('gestionale/:condominio/tabelle/:tabella/quote', { condominio: props.condominio.id, tabella: c.azione_parametro ?? '' });
        default: return null;
    }
};
const etichettaAzione = (az: string | null) => ({
    'libro-giornale': 'Apri il Libro Giornale', 'prima-nota': 'Apri il registro di contabilità', giroconti: 'Vai ai giroconti', casse: 'Vai alle casse',
    esercizio: 'Modifica l\'esercizio', cassa: 'Registra il saldo iniziale', riepilogo: 'Apri il riepilogo finanziario', condomini: 'Apri i condòmini',
    conguaglio: 'Apri il conguaglio', titolari: 'Apri i titolari dell\'unità', piano: 'Apri il piano rate',
    'anno-a-cavallo': 'Vedi l\'elenco', nota: 'Apri la nota sintetica', gestione: 'Correggi le date della gestione', 'gestione-nuova': 'Crea la gestione della stagione', tabella: 'Apri i millesimi della tabella',
}[az ?? ''] ?? 'Vai');

/* ─── Il controllo della banca: le possibili cause di una differenza, la correzione consigliata, «Ignora» con la nota ─── */
const contiConDifferenza = (c: Controllo) => (c.banche ?? []).filter((b) => b.differenza !== null && b.differenza !== 0);
const aperte = (b: ContoBanca) => (b.piste ?? []).filter((p) => p.ignorata === null);
const ignorate = (b: ContoBanca) => (b.piste ?? []).filter((p) => p.ignorata !== null);
const hrefCorrezione = (k: Correzione) => {
    const q = new URLSearchParams(Object.entries(k.query).map(([a, v]) => [a, String(v)])).toString();
    return route(generateRoute(k.rotta), k.parametri) + (q ? `?${q}` : '');
};
// Con i fondi, che stanno sullo stesso conto corrente, la contabilità dice le sue due parti.
const contabilitaDi = (b: ContoBanca) => (b.nei_fondi ? `${euro(b.contabilita)} (${euro(b.sul_conto ?? 0)} sul conto e ${euro(b.nei_fondi)} nei fondi)` : euro(b.contabilita));
const versoDi = (d: number) => (d > 0 ? 'in più secondo la banca' : 'in più nella contabilità');
// Accanto a «non calcolato»: per ogni conto senza il saldo della banca, la nota sintetica aperta sul campo del saldo di quel conto.
const senzaSaldo = (c: Controllo) => (c.id === 'BC' && c.esito === 'non_calcolato' ? (c.banche ?? []).filter((b) => b.estratto === null) : []);
const hrefScriviSaldo = (b: ContoBanca) => `${generatePath('gestionale/:condominio/esercizi/:esercizio/rendiconto/nota', base)}?banca=${b.cassa_id}`;
const inIgnora = ref<string | null>(null);
const notaIgnora = ref('');
const erroreIgnora = ref<string | null>(null);
const apriIgnora = (b: ContoBanca, p: Pista) => { inIgnora.value = `${b.cassa_id}:${p.chiave}`; notaIgnora.value = ''; erroreIgnora.value = null; };
const inviaIgnora = (b: ContoBanca, p: Pista) => {
    if (notaIgnora.value.trim().length < 3) { erroreIgnora.value = 'Scrivi perché la ignori: la nota resta nel registro, accanto al controllo.'; return; }
    router.post(route(generateRoute('gestionale.esercizi.rendiconto.controlli.banca.ignora'), base), { cassa_id: b.cassa_id, chiave: p.chiave, nota: notaIgnora.value.trim() }, {
        preserveScroll: true,
        onSuccess: () => { inIgnora.value = null; },
        onError: (e: Record<string, string>) => { erroreIgnora.value = e.nota ?? Object.values(e)[0] ?? 'La causa non è stata ignorata.'; },
    });
};
const riapri = (b: ContoBanca, p: Pista) => router.post(route(generateRoute('gestionale.esercizi.rendiconto.controlli.banca.riapri'), base),
    { cassa_id: b.cassa_id, chiave: p.chiave }, { preserveScroll: true });

/** «Apri nel Libro Giornale»: il giornale dell'esercizio in cui la registrazione sta, cercato sul suo protocollo. */
const hrefGiornale = (r: RigaConfine) => {
    const giornale = generatePath('gestionale/:condominio/esercizi/:esercizio/scritture', { condominio: props.condominio.id, esercizio: r.esercizio_id });
    return r.protocollo ? `${giornale}?search=${encodeURIComponent(r.protocollo)}` : generatePath('gestionale/:condominio/scritture/:scrittura', { condominio: props.condominio.id, scrittura: r.scrittura_id });
};

interface Voce { id: string; nome: string }
const VERSI: Voce[] = [{ id: 'A', nome: 'Scritte qui, con la data fuori' }, { id: 'B', nome: 'Di quest\'anno, scritte in un altro' }];
const COLORI: Voce[] = [{ id: 'rosso', nome: 'In rosso' }, { id: 'da_leggere', nome: 'Da leggere' }];
const filtra = (chiave: 'verso' | 'tipo' | 'colore', valore: string | null) => {
    const filtri = { ...a.value.filtri, [chiave]: valore };
    const q = Object.fromEntries(Object.entries(filtri).filter(([, v]) => v !== null && v !== ''));
    router.get(generatePath('gestionale/:condominio/esercizi/:esercizio/rendiconto/controlli', base), q, { preserveScroll: true, preserveState: true, only: ['anno_a_cavallo'] });
};
/** Una pagina dell'elenco, con i filtri scelti e le righe per pagina di questa: senza, la pagina dopo si aprirebbe con le righe per pagina di prima. */
const hrefPagina = (n: number) => {
    const q = new URLSearchParams();
    Object.entries(a.value.filtri).forEach(([k, v]) => { if (v) q.set(k, v); });
    q.set('per_page', String(a.value.pagine.per_page));
    q.set('pagina_confine', String(n));
    return `${generatePath('gestionale/:condominio/esercizi/:esercizio/rendiconto/controlli', base)}?${q.toString()}`;
};
/** Una pagina scritta a mano nell'indirizzo, oltre l'ultima: non è un elenco vuoto per i filtri. */
const dopoLUltima = computed(() => a.value.righe.length === 0 && a.value.pagine.current_page > a.value.pagine.last_page);
/**
 * Il segno della riga: una fattura registrata come pregressa lo ha in tutti e due i versi (in rosso nella pagina dell'esercizio della sua data, da leggere in
 * quella dell'esercizio in cui sta); le altre righe in rosso dicono che cambiano la competenza, le righe da leggere non hanno segno.
 */
const segnoRiga = (r: RigaConfine) => (r.categoria === 'fattura_pregressa' ? 'pregressa' : r.rossa ? 'cambia la competenza' : null);
const versoTesto = (v: 'A' | 'B', n: number) => (v === 'A' ? `${n === 1 ? 'scritta' : 'scritte'} qui, con la data fuori` : `con la data di questo esercizio, ${n === 1 ? 'scritta' : 'scritte'} in un altro`);
/** Il PDF del solo prospetto «chiusura e apertura» di questo esercizio. */
const indirizzoDellaStampaDelProspetto = route(generateRoute('gestionale.esercizi.rendiconto.prospetto.stampa'), base);
const stampa = () => window.open(`${route(generateRoute('gestionale.esercizi.stato-patrimoniale.print'), base)}?parte=controlli`, '_blank');

// La guida della scheda, che si apre di lato dal pulsante «Guida» dell'intestazione, come nelle altre pagine.
const mostraGuida = ref(false);
const headerBreadcrumbs = computed(() => [
    { title: 'Gestionale', href: generatePath('gestionale/:condominio', { condominio: props.condominio.id }) },
    { title: 'Movimenti' },
    { title: 'Rendiconto' },
    { title: 'Controlli' },
]);
/** «13 tornano, 1 non torna, 1 non calcolato»: l'esito del server senza gli zeri («0 da leggere»), che nel sottotitolo non dicono niente. */
const esitoBreve = computed(() => props.esito.frase.split(', ').filter((x) => !/^0 /.test(x)).join(', '));
const pageGuides = [
    { title: 'I controlli', description: 'Ogni riga confronta due cifre. Se non torna, dice che cosa fare.', icon: ListChecks, colorVariant: 'amber' as const },
    { title: 'Oltre il confine', description: 'Le registrazioni con la data in un anno e scritte in un altro.', icon: CalendarRange, colorVariant: 'blue' as const },
    { title: 'Resta a te', description: 'L\'estratto conto della banca e le fatture non registrate.', icon: Landmark, colorVariant: 'emerald' as const },
];
</script>

<template>
    <Head title="Controlli del rendiconto" />
    <GestionaleLayout>
        <div class="px-6 py-8 space-y-3">
            <PageHeaderGuide
                has-text-guide
                text-guide-title="Guida"
                @open-text-guide="mostraGuida = true"
                page-title="Controlli del rendiconto"
                :page-subtitle="`${props.esercizio.nome}: ${esitoBreve}.`"
                :guides="pageGuides"
                riquadri-brevi
                una-fila
                una-fila-col-percorso
                :breadcrumbs="(headerBreadcrumbs as any)"
                :condominio="(props.condominio as any)"
                :condomini="(props.condomini as any)"
                :esercizio="(props.esercizio as any)"
                :esercizi="(props.esercizi as any)"
            >
                <template #actions>
                    <Button variant="outline" class="h-8 px-3 gap-2 rounded-lg text-xs shadow-sm" @click="stampa"><Printer class="w-3.5 h-3.5" /> Stampa</Button>
                </template>
            </PageHeaderGuide>

            <div class="w-full">
                <section class="w-full space-y-4">
                    <MovimentiLayout>
                        <RendicontoSchede :condominio-id="props.condominio.id" :esercizio-id="props.esercizio.id" attiva="controlli" />

                        <div v-if="messaggio" class="mb-3" data-test="avviso"><Alert :message="messaggio.message" :type="messaggio.type" /></div>
                        <p class="mb-3 text-[12px] text-slate-600 dark:text-slate-400" data-test="riga-fissa">{{ props.esito.riga_fissa }}</p>

                        <div class="rounded-md border bg-white dark:bg-slate-900 divide-y mb-6">
                            <div v-for="c in props.controlli" :id="`controllo-${c.id}`" :key="c.id" class="px-4 py-2.5" :class="c.esito === 'quadra' || c.esito === 'non_calcolato' || c.esito === 'per_sapere' ? '' : (c.esito === 'non_quadra' ? 'bg-rose-50/60 dark:bg-rose-900/10' : 'bg-amber-50/60 dark:bg-amber-900/10')" :data-controllo="c.id">
                                <div class="grid grid-cols-1 lg:grid-cols-12 gap-x-4 gap-y-1 items-center">
                                    <div class="lg:col-span-3 flex items-center justify-between gap-2 min-w-0">
                                        <div class="font-semibold text-[13px] text-slate-800 dark:text-slate-200 leading-snug">{{ c.nome }}</div>
                                        <span class="inline-flex items-center gap-1 font-semibold text-[11px] shrink-0 whitespace-nowrap" :class="coloreEsito(c.esito)">
                                            <component :is="iconaEsito(c.esito)" class="w-3.5 h-3.5" /> {{ testoEsito(c.esito) }}
                                        </span>
                                    </div>
                                    <div class="lg:col-span-4 min-w-0">
                                        <div class="text-[13px] font-semibold tabular-nums text-slate-800 dark:text-slate-200">
                                            <template v-if="conteggio(c)">{{ conteggio(c) }}</template>
                                            <template v-else-if="c.esito === 'per_sapere'"><span class="font-normal text-[12px] text-slate-500 dark:text-slate-400">Solo per sapere</span></template>
                                            <template v-else>{{ euro(c.sinistra) }} <span class="text-slate-400 dark:text-slate-500 font-normal">{{ c.segno ?? (c.esito === 'non_quadra' ? '≠' : '=') }}</span> {{ euro(c.destra) }}</template>
                                            <span v-for="b in senzaSaldo(c)" :key="b.cassa_id" class="ml-2 whitespace-nowrap"><Link :href="hrefScriviSaldo(b)" class="inline-flex items-center gap-1 text-[11.5px] font-semibold text-primary hover:underline" :data-scrivi-saldo="b.cassa_id">{{ senzaSaldo(c).length > 1 ? `Scrivi il saldo della banca di «${b.cassa}»` : 'Scrivi il saldo della banca' }} <ArrowRight class="w-3 h-3" /></Link></span>
                                        </div>
                                        <div class="text-[11px] text-slate-500 dark:text-slate-400 leading-snug">{{ c.titolo }}</div>
                                    </div>
                                    <div class="lg:col-span-5 text-[11.5px] leading-snug text-slate-600 dark:text-slate-400">{{ euroFermo(c.nota) }}</div>
                                </div>
                                <div v-if="c.esito === 'per_sapere' && c.azione === 'chiudi-lavori'" class="mt-1.5 text-[11.5px]" data-test="per-sapere-azione">
                                    <button type="button" class="inline-flex items-center gap-1 font-semibold hover:underline whitespace-nowrap" :class="coloreEsito(c.esito)"
                                        data-test="chiudi-lavori" @click="chiudiLavori = Number(c.azione_parametro)">Chiudi i lavori <ArrowRight class="w-3 h-3" /></button>
                                </div>
                                <div v-else-if="c.esito === 'per_sapere' && hrefAzione(c)" class="mt-1.5 text-[11.5px]" data-test="per-sapere-azione">
                                    <Link :href="hrefAzione(c)!" class="inline-flex items-center gap-1 font-semibold hover:underline whitespace-nowrap" :class="coloreEsito(c.esito)">{{ etichettaAzione(c.azione) }} <ArrowRight class="w-3 h-3" /></Link>
                                </div>
                                <div v-if="c.rimedio" class="mt-2 pt-2 border-t border-dashed text-[11.5px] leading-snug flex flex-col sm:flex-row sm:items-center gap-x-4 gap-y-1" :class="coloreEsito(c.esito)">
                                    <div class="min-w-0"><span class="font-semibold">Come rimediare:</span> {{ euroFermo(c.rimedio) }}</div>
                                    <a v-if="c.azione === 'anno-a-cavallo'" href="#anno-a-cavallo" class="inline-flex items-center gap-1 font-semibold hover:underline shrink-0 whitespace-nowrap">{{ etichettaAzione(c.azione) }} <ArrowRight class="w-3 h-3" /></a>
                                    <Link v-else-if="hrefAzione(c) && senzaSaldo(c).length === 0" :href="hrefAzione(c)!" class="inline-flex items-center gap-1 font-semibold hover:underline shrink-0 whitespace-nowrap">{{ etichettaAzione(c.azione) }} <ArrowRight class="w-3 h-3" /></Link>
                                </div>
                                <!-- La banca: per ogni conto con una differenza, le possibili cause, la correzione consigliata e «Ignora» con la nota. -->
                                <div v-for="b in (c.id === 'BC' ? contiConDifferenza(c) : [])" :key="b.cassa_id" class="mt-2 pt-2 border-t border-dashed text-[11.5px] leading-snug space-y-1.5" :data-banca="b.cassa_id">
                                    <p class="text-slate-700 dark:text-slate-300"><b>{{ b.cassa }}</b> al {{ formatData(b.data) }}: secondo la banca {{ euro(b.estratto ?? 0) }}, registrato in KondoManager {{ contabilitaDi(b) }}; la differenza è {{ euro(Math.abs(b.differenza ?? 0)) }}, {{ versoDi(b.differenza ?? 0) }}.</p>
                                    <p v-if="aperte(b).length === 0 && ignorate(b).length === 0" class="text-slate-600 dark:text-slate-400" data-test="nessuna-causa">
                                        Nei movimenti del conto il programma non trova una causa con questo importo: confronta l'estratto conto della banca con il registro di contabilità, riga per riga.
                                        <Link :href="hrefAzione({ ...c, azione: 'prima-nota', azione_parametro: null })!" class="inline-flex items-center gap-1 font-semibold hover:underline whitespace-nowrap">Apri il registro di contabilità <ArrowRight class="w-3 h-3" /></Link>
                                    </p>
                                    <template v-if="aperte(b).length">
                                        <p class="font-semibold text-amber-800 dark:text-amber-300">Può dipendere da:</p>
                                        <div v-for="p in aperte(b)" :key="p.chiave" class="pl-3 border-l-2 border-amber-200 dark:border-amber-900 space-y-1" :data-pista="p.chiave">
                                            <p class="text-slate-700 dark:text-slate-300">{{ euroFermo(p.frase) }}</p>
                                            <div v-if="inIgnora !== `${b.cassa_id}:${p.chiave}`" class="flex flex-wrap items-center gap-2">
                                                <Link v-if="p.correzione" :href="hrefCorrezione(p.correzione)" class="inline-flex items-center gap-1 font-semibold text-amber-800 dark:text-amber-300 hover:underline" data-test="correzione">{{ p.correzione.etichetta }} <ArrowRight class="w-3 h-3" /></Link>
                                                <Button size="sm" variant="ghost" class="h-7 px-2 gap-1 text-[11.5px]" data-test="ignora" @click="apriIgnora(b, p)"><EyeOff class="w-3.5 h-3.5" /> Ignora</Button>
                                            </div>
                                            <div v-else class="flex flex-col sm:flex-row sm:items-center gap-2" data-test="finestra-ignora">
                                                <input v-model="notaIgnora" maxlength="500" placeholder="Perché la ignori, per esempio: assegno non ancora incassato" class="h-8 flex-1 rounded border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-2 text-[12px]" data-test="nota-ignora" />
                                                <div class="flex gap-2">
                                                    <Button size="sm" class="h-7" data-test="conferma-ignora" @click="inviaIgnora(b, p)">Ignora, con questa nota</Button>
                                                    <Button size="sm" variant="ghost" class="h-7" @click="inIgnora = null">Annulla</Button>
                                                </div>
                                                <p v-if="erroreIgnora" class="text-rose-600 dark:text-rose-400" data-test="errore-ignora">{{ erroreIgnora }}</p>
                                            </div>
                                        </div>
                                    </template>
                                    <div v-for="p in ignorate(b)" :key="p.chiave" class="pl-3 border-l-2 border-slate-200 dark:border-slate-700 text-slate-500 dark:text-slate-400" :data-ignorata="p.chiave">
                                        <p>{{ euroFermo(p.frase) }}</p>
                                        <p class="flex flex-wrap items-center gap-2"><span data-test="ignorata">Ignorata il {{ p.ignorata!.quando }}{{ p.ignorata!.utente ? ` da ${p.ignorata!.utente}` : '' }}: {{ p.ignorata!.nota }}</span>
                                            <Button size="sm" variant="ghost" class="h-7 px-2 gap-1 text-[11.5px]" data-test="riapri" @click="riapri(b, p)"><RotateCcw class="w-3.5 h-3.5" /> Riapri</Button></p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Chiusura e apertura, una accanto all'altra: il 31/12 dal giornale dell'esercizio, il 01/01 dalle registrazioni per data. Avvisa, non ferma. -->
                        <Deferred v-if="props.con_il_prospetto" data="prospetto">
                            <template #fallback><p class="mb-6 text-xs text-slate-500 dark:text-slate-400" data-test="prospetto-in-arrivo">Sto leggendo il giornale dei due anni…</p></template>
                            <ProspettoChiusuraApertura v-if="props.prospetto" :prospetto="props.prospetto" :stampa="indirizzoDellaStampaDelProspetto" />
                        </Deferred>

                        <!-- Le registrazioni oltre il confine: niente da correggere da qui. -->
                        <div id="anno-a-cavallo" class="rounded-md border bg-white dark:bg-slate-900 mb-6" data-test="anno-a-cavallo">
                            <div class="px-4 py-3 border-b bg-gray-50/50 dark:bg-slate-800/30">
                                <h3 class="font-semibold text-slate-800 dark:text-slate-200 flex items-center gap-2"><CalendarRange class="w-4 h-4 text-slate-500 dark:text-slate-400" /> Registrazioni oltre il confine dell'esercizio</h3>
                                <p class="text-[11.5px] text-slate-500 dark:text-slate-400 mt-0.5" data-test="norma">{{ a.frase_norma }}</p>
                            </div>
                            <div class="px-4 py-3 text-[12.5px] space-y-1">
                                <p v-for="v in (['A', 'B'] as const)" :key="v" :data-verso="v">
                                    <b>{{ a.versi[v].numero }}</b> {{ versoTesto(v, a.versi[v].numero) }}<template v-if="a.versi[v].numero">: {{ a.versi[v].rosse }} in rosso, {{ a.versi[v].da_leggere }} da leggere</template>.
                                    <span v-if="a.effetto[v].frase" class="text-slate-600 dark:text-slate-400"> {{ a.effetto[v].frase }}</span>
                                </p>
                                <p v-for="(r, i) in a.rimedi" :key="i" class="text-[12px] text-slate-600 dark:text-slate-400" data-test="rimedio">{{ euroFermo(r) }}</p>
                            </div>

                            <div v-if="a.per_tipo.length" class="px-4 pb-3">
                                <div class="rounded-md border overflow-x-auto"><table class="w-full text-[12.5px] min-w-[560px]" data-test="per-tipo">
                                    <thead>
                                        <tr class="bg-gray-50/50 dark:bg-slate-800/40 border-b text-[11px] uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                            <th class="text-left px-3 py-2 whitespace-nowrap">Dove stanno</th><th class="text-left px-3 py-2 whitespace-nowrap">Tipo</th><th class="text-right px-3 py-2 whitespace-nowrap">Registrazioni</th><th class="text-right px-3 py-2 whitespace-nowrap">In rosso</th><th class="text-right px-3 py-2 whitespace-nowrap">Importo</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="t in a.per_tipo" :key="t.verso + t.tipo" class="border-b last:border-0 border-slate-100 dark:border-slate-800">
                                            <td class="px-3 py-2 text-slate-500 dark:text-slate-400">{{ t.verso === 'A' ? 'Scritte qui' : 'In un altro esercizio' }}</td>
                                            <td class="px-3 py-2"><button type="button" class="hover:underline" @click="filtra('tipo', t.tipo)">{{ t.etichetta }}</button></td>
                                            <td class="px-3 py-2 text-right tabular-nums">{{ t.numero }}</td>
                                            <td class="px-3 py-2 text-right tabular-nums">{{ t.rosse }}</td>
                                            <td class="px-3 py-2 text-right tabular-nums">{{ euro(t.importo) }}</td>
                                        </tr>
                                    </tbody>
                                </table></div>
                            </div>

                            <div v-if="a.numero" class="px-4 pb-4">
                                <div class="menu-campo flex flex-wrap items-center gap-2 mb-2 text-xs" data-test="filtri">
                                    <v-select :options="VERSI" label="nome" :model-value="a.filtri.verso ?? null" :reduce="(v: Voce) => v.id" placeholder="Tutte le registrazioni" :searchable="false"
                                        class="w-[250px] max-w-full" data-filtro="verso" @update:model-value="(v: string | null) => filtra('verso', v)" />
                                    <v-select :options="COLORI" label="nome" :model-value="a.filtri.colore ?? null" :reduce="(v: Voce) => v.id" placeholder="In rosso e da leggere" :searchable="false"
                                        class="w-[190px] max-w-full" data-filtro="colore" @update:model-value="(v: string | null) => filtra('colore', v)" />
                                    <button v-if="a.filtri.tipo" type="button" class="inline-flex h-[30px] items-center rounded-md border border-slate-200 bg-white px-2.5 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800" data-filtro="tipo" @click="filtra('tipo', null)">Tutti i tipi</button>
                                </div>
                                <div class="rounded-md border overflow-x-auto"><table class="w-full text-[12.5px]" data-test="elenco">
                                    <thead>
                                        <tr class="bg-gray-50/50 dark:bg-slate-800/40 border-b text-[11px] uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                            <th class="text-left px-3 py-2 whitespace-nowrap">Data</th><th class="text-left px-3 py-2 whitespace-nowrap">Sta nell'esercizio</th><th class="text-left px-3 py-2 whitespace-nowrap">Protocollo</th><th class="text-left px-3 py-2 whitespace-nowrap">Tipo</th><th class="text-right px-3 py-2 whitespace-nowrap">Importo</th><th class="px-3 py-2"></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="r in a.righe" :key="r.scrittura_id" class="border-b last:border-0 border-slate-100 dark:border-slate-800 align-top" :class="r.rossa ? 'bg-rose-50/40 dark:bg-rose-900/10' : ''" :data-scrittura="r.scrittura_id">
                                            <td class="px-3 py-2 tabular-nums whitespace-nowrap">{{ formatData(r.data) }}</td>
                                            <td class="px-3 py-2">{{ r.esercizio }}</td>
                                            <td class="px-3 py-2 tabular-nums whitespace-nowrap">{{ r.protocollo ?? '—' }}</td>
                                            <td class="px-3 py-2">{{ r.etichetta }}<span v-if="segnoRiga(r)" class="ml-1 text-[11px]" data-test="segno" :class="r.rossa ? 'text-rose-700 dark:text-rose-400' : 'text-slate-500 dark:text-slate-400'">{{ segnoRiga(r) }}</span>
                                                <div v-if="r.nota" class="text-[11px] text-slate-500 dark:text-slate-400">{{ r.nota }}</div></td>
                                            <td class="px-3 py-2 text-right tabular-nums">{{ euro(r.importo) }}</td>
                                            <td class="px-3 py-2 text-right whitespace-nowrap"><Link :href="hrefGiornale(r)" class="text-[11px] font-semibold text-primary hover:underline" data-test="apri-giornale">Apri nel Libro Giornale</Link></td>
                                        </tr>
                                        <tr v-if="dopoLUltima"><td colspan="6" class="py-3 text-center text-slate-400 dark:text-slate-500 italic" data-test="dopo-l-ultima">Questa pagina è dopo l'ultima. <Link :href="hrefPagina(1)" preserve-scroll class="underline">Vai alla prima</Link></td></tr>
                                        <tr v-else-if="a.righe.length === 0"><td colspan="6" class="py-3 text-center text-slate-400 dark:text-slate-500 italic">Nessuna registrazione con questi filtri</td></tr>
                                    </tbody>
                                </table></div>
                                <div v-if="a.pagine.last_page > 1" class="flex gap-3 mt-2 text-[12px]" data-test="pagine-confine">
                                    <span v-if="!dopoLUltima" class="text-slate-500 dark:text-slate-400">Righe {{ a.pagine.from }}–{{ a.pagine.to }} di {{ a.pagine.total }}</span>
                                    <Link v-if="a.pagine.current_page > 1" :href="hrefPagina(a.pagine.current_page - 1)" preserve-scroll class="underline">Precedenti</Link>
                                    <Link v-if="a.pagine.current_page < a.pagine.last_page" :href="hrefPagina(a.pagine.current_page + 1)" preserve-scroll class="underline">Successive</Link>
                                </div>
                            </div>
                        </div>
                    </MovimentiLayout>
                </section>
            </div>
        </div>
        <RendicontoControlliGuide v-model:open="mostraGuida" />
        <FinestraChiudiILavori v-if="chiudiLavori !== null" :open="true" :condominio-id="props.condominio.id" :esercizio-id="props.esercizio.id" :gestione-id="chiudiLavori"
            @update:open="(v: boolean) => { if (!v) chiudiLavori = null; }" />
    </GestionaleLayout>
</template>

<style src="vue-select/dist/vue-select.css"></style>
