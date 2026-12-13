<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La sintesi del rendiconto dell'esercizio: lo stato, l'esito dei controlli con la riga fissa, i quattro riquadri, le fasce delle spese che non stanno in
 * nessun capitolo, il prospetto della gestione e il fascicolo per l'assemblea. Ogni numero arriva dal server (`SintesiDelRendiconto`): la pagina formatta
 * le date, gli importi e la percentuale, e non somma niente.
 */
import { computed, ref, watch } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import GestionaleLayout from '@/layouts/GestionaleLayout.vue';
import MovimentiLayout from '@/layouts/gestionale/MovimentiLayout.vue';
import PageHeaderGuide from '@/components/PageHeaderGuide.vue';
import RendicontoSintesiGuide from '@/components/guides/RendicontoSintesiGuide.vue';
import Alert from '@/components/Alert.vue';
import RendicontoSchede from '@/components/gestionale/movimenti/rendiconto/RendicontoSchede.vue';
import RendicontoPerLAssemblea, { type Confronto, type Versione } from '@/components/gestionale/movimenti/rendiconto/RendicontoPerLAssemblea.vue';
import { usePermission } from '@/composables/permissions';
import { useCurrencyFormatter } from '@/composables/useCurrencyFormatter';
import { comeRisultato } from '@/lib/gestionale/rendiconto/risultato';
import { Button } from '@/components/ui/button';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { CheckCircle2, XCircle, AlertTriangle, CircleDashed, Info, FileDown, ListChecks, Scale, Landmark, Receipt, Users } from 'lucide-vue-next';
import type { Building } from '@/types/buildings';
import type { Esercizio } from '@/types/gestionale/esercizi';
import type { Flash } from '@/types/flash';

// «non_calcolato»: un controllo del conguaglio che la richiesta non ha calcolato (senza la sua lettura), o la banca senza l'estratto scritto.
type Esito = 'quadra' | 'non_quadra' | 'segnalazione' | 'non_calcolato' | 'per_sapere';
interface Sintesi {
    esercizio: { id: number; nome: string; dal: string; al: string };
    /** `frase_stampa`: la stessa cosa in breve, come nel frontespizio del fascicolo; quella lunga la spiega la guida. */
    stato: { finito: boolean; alla: string; frase: string; frase_stampa: string };
    esito: { tornano: number; non_tornano: number; da_leggere: number; frase: string; riga_fissa: string; righe: { id: string; nome: string; esito: Esito }[] };
    riquadri: {
        deliberato: { deliberato: number | null; preventivo: number | null; solo_ordinarie: boolean; ricostruito?: boolean };
        costi: { costi: number; per_capitolo: number; permille: number | null; base: 'deliberato' | 'deliberato_voci' | 'preventivo' | null; base_importo?: number | null };
        quote: { pagate: number; emesse: number };
        liquidita: { liquidita: number; alla: string; frase: string };
        /** Le cifre del condominio della scheda «Conguaglio», dalla stessa lettura; null sopra la soglia: la frase dice di aprire la scheda. */
        conguaglio?: {
            cifre: { a: number; personali: number; b: number; conguaglio: number; saldo: number; non_disponibili: number; non_attribuite?: number } | null;
            frase: string; data?: { frase: string };
            /** Le gestioni in corso, che il conguaglio non conta, e quelle finite qui che contano anche gli anni prima: dicono perché le spese non sono i costi. */
            in_corso?: string | null;
            anni_prima?: string | null;
            /** Le spese che nessuno paga, con la loro cifra: costi = spese divise + non attribuite + fuori dai capitoli. */
            non_attribuite?: string | null;
            non_disponibili?: string | null;
        };
    };
    /**
     * `da_assegnare`: le commissioni (o gli storni senza voce di registrazioni di un esercizio chiuso) a cui la voce si può dare, con la regola dell'elenco;
     * senza nessuna la fascia non invita ad assegnarla.
     */
    fasce: { tipo: 'commissioni' | 'storni' | 'contestate'; importo: number; numero: number; da_assegnare?: number; frase: string }[];
    prospetto: {
        preventivo: number | null; preventivo_solo_ordinarie?: boolean; deliberato: number | null; avvertenza_deliberato: string | null; avvertenza_deliberato_piani?: string[]; avvertenza_deliberato_ricostruito?: string | null; quote_piani: number; quote_pagate: number; quote_non_pagate: number; costi: number;
        quote_giornale: number; risultato: number; in_fondi: number;
        /** La rettifica di esercizi precedenti: fuori dalle quote registrate in questo esercizio, dentro il risultato. */
        rettifica_esercizi_precedenti?: number;
        raccordo_quote: { quote_piani: number; contributi_addebitati?: number; quote_giornale: number; piani_emesse_altrove: number; altri_emesse_qui: number; altre_differenze: number };
        /** I contributi addebitati a singole persone registrati nell'esercizio: fra le quote registrate, non fra le quote dei piani. */
        contributi_addebitati?: number;
    };
}

/** `versioni`: il rendiconto fermato per l'assemblea, la più recente prima, senza le cifre; `nomi_parti`: i nomi delle parti del fascicolo. */
/** `nota`: se la nota sintetica è vuota e che cosa le manca, per le finestre del fascicolo e di «Ferma per l'assemblea» (si dice, non si ferma niente). */
/** `confronto`: le cifre di oggi contro la versione approvata e contro l'ultima fermata (`ConfrontoDelRendiconto`); null senza versioni. */
const props = defineProps<{ condominio: Building; condomini: Building[]; esercizio: Esercizio; esercizi: Esercizio[]; sintesi: Sintesi; parti: string[];
    versioni?: Versione[]; nomi_parti?: Record<string, string>; oggi?: string; nota?: { vuota: boolean; mancanze: string[] }; confronto?: Confronto | null }>();

const { generatePath, generateRoute } = usePermission();
/** Il messaggio che il server lascia in sessione: il fascicolo che non parte torna a questa pagina con la frase che dice quale parte togliere. */
const page = usePage<{ flash?: { message?: Flash } }>();
const flashMessage = computed(() => page.props.flash?.message);
const { euro } = useCurrencyFormatter();
const s = computed(() => props.sintesi);
const base = { condominio: props.condominio.id, esercizio: props.esercizio.id };

const formatData = (iso: string) => { const [a, m, g] = iso.slice(0, 10).split('-'); return `${g}/${m}/${a}`; };
const importo = (v: number | null) => (v === null ? 'nel verbale dell\'assemblea' : euro(v));
/** Il deliberato con le rate che il programma non ha: la frase sotto il prospetto dice perché. */
const deliberatoTesto = (v: number | null) => (v === null ? 'non disponibile' : euro(v));
// La base della percentuale con il suo nome; il deliberato delle voci con la cifra: è diverso dal deliberato con le rate del riquadro accanto.
const fraseBase = (c: Sintesi['riquadri']['costi']) => c.base === 'deliberato_voci'
    ? `la percentuale è sul deliberato delle voci, ${euro(c.base_importo ?? 0)} (senza le spese personali chieste con le rate)`
    : `la percentuale è sul ${c.base === 'deliberato' ? 'deliberato con le rate' : 'preventivo'}`;
/** La percentuale dai millesimi, con il segno a parte: −5 ‰ è «-0,5 %», non «0,5 %». */
const percentuale = (permille: number | null) => (permille === null ? null : `${permille < 0 ? '-' : ''}${Math.trunc(Math.abs(permille) / 10)},${Math.abs(permille) % 10} %`);

const coloreEsito = (e: Esito) => ({ quadra: 'text-emerald-700 dark:text-emerald-400', non_quadra: 'text-rose-700 dark:text-rose-400', segnalazione: 'text-amber-700 dark:text-amber-400', per_sapere: 'text-sky-700 dark:text-sky-400', non_calcolato: 'text-slate-500 dark:text-slate-400' }[e]);
const iconaEsito = (e: Esito) => ({ quadra: CheckCircle2, non_quadra: XCircle, segnalazione: AlertTriangle, per_sapere: Info, non_calcolato: CircleDashed }[e]);
const testoEsito = (e: Esito) => ({ quadra: 'torna', non_quadra: 'non torna', segnalazione: 'da leggere', per_sapere: 'per sapere', non_calcolato: 'non calcolato' }[e]);
const hrefControllo = (id: string) => `${generatePath('gestionale/:condominio/esercizi/:esercizio/rendiconto/controlli', base)}#controllo-${id}`;
const hrefCommissioni = generatePath('gestionale/:condominio/esercizi/:esercizio/commissioni-senza-voce', base);
const hrefRiepilogo = generatePath('gestionale/:condominio/esercizi/:esercizio/rendiconto/riepilogo-finanziario', base);
const hrefConguaglio = generatePath('gestionale/:condominio/esercizi/:esercizio/rendiconto/conguaglio', base);
const hrefNota = generatePath('gestionale/:condominio/esercizi/:esercizio/rendiconto/nota', base);
/** Il conguaglio con il più quando è a debito. */
const conSegno = (v: number) => (v > 0 ? euro(v).replace(/^€(\s*)/, '€$1+') : euro(v));

/* ─── Il fascicolo: le parti a spunta, l'ordine resta quello fisso; la scelta si ricorda in questo browser, per chi lavora ─── */
const nomiParti: Record<string, string> = {
    nota: 'Nota sintetica esplicativa', riepilogo: 'Riepilogo finanziario', situazione: 'Situazione patrimoniale', cassa: 'Entrate e uscite per cassa',
    condomini: 'Condòmini: posizioni e crediti per anzianità', conguaglio: 'Riparto del consuntivo e conguaglio', registro: 'Registro di contabilità', controlli: 'Controlli',
};
const utente = (usePage().props as { auth?: { user?: { id?: number } } }).auth?.user?.id ?? 0;
const chiaveScelta = `rendiconto-fascicolo-${utente}`;
const leggiScelta = (): { parti: string[]; dettaglio: boolean } | null => {
    try { const v = JSON.parse(window.localStorage.getItem(chiaveScelta) ?? 'null'); return v && Array.isArray(v.parti) ? v : null; } catch { return null; }
};
const ricordata = leggiScelta();
const scelte = ref<string[]>((ricordata?.parti ?? props.parti).filter((p) => props.parti.includes(p)));
const dettaglio = ref<boolean>(ricordata?.dettaglio ?? false);
watch([scelte, dettaglio], () => {
    try { window.localStorage.setItem(chiaveScelta, JSON.stringify({ parti: scelte.value, dettaglio: dettaglio.value })); } catch { /* il browser non la tiene: pazienza */ }
}, { deep: true });
// L'ultima lettera di sollecito di ogni persona nei crediti per anzianità: il fascicolo va a tutti i condòmini, e la casella è spenta ogni volta che la
// pagina si apre (a differenza delle parti, non si ricorda).
const lettere = ref(false);
const cambia = (p: string, on: boolean) => { scelte.value = on ? [...scelte.value, p] : scelte.value.filter((x) => x !== p); };
const hrefFascicolo = computed(() => {
    const q = new URLSearchParams();
    props.parti.filter((p) => scelte.value.includes(p)).forEach((p) => q.append('parti[]', p));
    if (dettaglio.value) q.set('dettaglio', '1');
    if (lettere.value && scelte.value.includes('condomini')) q.set('lettere', '1');
    return `${route(generateRoute('gestionale.esercizi.rendiconto.fascicolo'), base)}?${q.toString()}`;
});
/** Il fascicolo con molti condòmini può volerci un minuto: intanto il pulsante non lo chiede una seconda volta. */
const inPreparazione = ref(false);
const scaricaFascicolo = () => {
    if (inPreparazione.value) return;
    inPreparazione.value = true;
    window.open(hrefFascicolo.value, '_blank');
    window.setTimeout(() => { inPreparazione.value = false; }, 60_000);
};

// La guida della scheda, che si apre di lato dal pulsante «Guida» dell'intestazione, come nelle altre pagine.
const mostraGuida = ref(false);
const headerBreadcrumbs = computed(() => [
    { title: 'Gestionale', href: generatePath('gestionale/:condominio', { condominio: props.condominio.id }) },
    { title: 'Movimenti' },
    { title: 'Rendiconto' },
]);

const pageGuides = [
    { title: 'Il rendiconto in una pagina', description: 'L\'esito dei controlli, quattro numeri e il prospetto della gestione. Ogni numero viene da una scheda.', icon: Scale, colorVariant: 'blue' as const },
    { title: 'I controlli, con i numeri veri', description: 'Dicono se i numeri tornano fra loro, non che ogni fattura e ogni entrata è stata registrata.', icon: ListChecks, colorVariant: 'amber' as const },
    { title: 'Il fascicolo per l\'assemblea', description: 'Le schede in un PDF solo, con il frontespizio e l\'indice. Le parti le scegli tu.', icon: FileDown, colorVariant: 'emerald' as const },
];
</script>

<template>
    <Head title="Rendiconto" />
    <GestionaleLayout>
        <div class="px-6 py-8 space-y-3">
            <PageHeaderGuide
                has-text-guide
                text-guide-title="Guida"
                @open-text-guide="mostraGuida = true"
                page-title="Rendiconto"
                :page-subtitle="`${s.esercizio.nome} · ${s.stato.frase_stampa}`"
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
                    <Popover>
                        <PopoverTrigger as-child>
                            <Button variant="outline" class="h-8 px-3 gap-2 rounded-lg text-xs shadow-sm" data-test="apri-fascicolo"><FileDown class="w-3.5 h-3.5" /> Scarica il fascicolo</Button>
                        </PopoverTrigger>
                        <PopoverContent align="end" class="w-80 text-[12px] space-y-2">
                            <div class="font-semibold text-slate-800 dark:text-slate-200">Le parti del fascicolo</div>
                            <label v-for="p in props.parti" :key="p" class="flex items-center gap-2">
                                <input type="checkbox" :checked="scelte.includes(p)" :data-parte="p" @change="cambia(p, ($event.target as HTMLInputElement).checked)" />
                                {{ nomiParti[p] ?? p }}
                            </label>
                            <label class="flex items-center gap-2 pt-1 border-t">
                                <input v-model="dettaglio" type="checkbox" data-test="dettaglio" /> Il riepilogo con il dettaglio per spesa
                            </label>
                            <template v-if="scelte.includes('condomini')">
                                <label class="flex items-center gap-2">
                                    <input v-model="lettere" type="checkbox" data-test="lettere" /> Mostra l'ultima lettera di sollecito
                                </label>
                                <p class="text-[11px] text-slate-500 dark:text-slate-400" data-test="lettere-nota">Nei crediti per anzianità, accanto a ogni persona. Il fascicolo va a tutti i condòmini: di serie la colonna non c'è. Nella scheda «Condòmini» resta.</p>
                            </template>
                            <div v-if="props.nota && (props.nota.vuota || props.nota.mancanze.length)" class="text-[11px] text-amber-800 dark:text-amber-300" data-test="fascicolo-nota-mancanze">
                                <p v-if="props.nota.vuota || !scelte.includes('nota')">Il fascicolo non conterrà la nota sintetica, e il frontespizio lo dirà ai condòmini.</p>
                                <template v-else><p v-for="m in props.nota.mancanze" :key="m">{{ m }}</p></template>
                                <Link :href="hrefNota" class="underline font-semibold">Scrivi la nota</Link>
                            </div>
                            <p v-if="props.confronto?.approvata?.cambiato" class="text-[11px] text-amber-800 dark:text-amber-300" data-test="fascicolo-dopo-approvazione">Il fascicolo ha le cifre di oggi, che non sono quelle approvate il {{ props.confronto.approvata.giorno }}: il rendiconto approvato è il PDF della versione {{ props.confronto.approvata.numero }}, nel riquadro «Il rendiconto per l'assemblea».</p>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400">Le parti escono sempre in quest'ordine, con un frontespizio che ha l'esito dei controlli e l'indice. Ognuna si stampa anche da sola dalla sua scheda.</p>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400">La scelta resta su questo computer.</p>
                            <Button size="sm" class="w-full" :disabled="scelte.length === 0 || inPreparazione" data-test="scarica-fascicolo" @click="scaricaFascicolo">Scarica il fascicolo</Button>
                            <p v-if="inPreparazione" class="text-[11px] text-amber-700 dark:text-amber-400" data-test="fascicolo-in-preparazione">Il fascicolo si apre nell'altra scheda; con molti condòmini può volerci più di un minuto. Se è troppo grande per il server, lì trovi quale parte togliere.</p>
                        </PopoverContent>
                    </Popover>
                </template>
            </PageHeaderGuide>

            <div class="w-full">
                <section class="w-full space-y-4">
                    <MovimentiLayout>
                        <RendicontoSchede :condominio-id="props.condominio.id" :esercizio-id="props.esercizio.id" attiva="sintesi" />

                        <div v-if="flashMessage" class="mb-3" data-test="avviso">
                            <Alert :message="flashMessage.message" :type="flashMessage.type" />
                        </div>

                        <!-- L'esito dei controlli, prima di tutto: ogni riga porta al suo controllo. -->
                        <div class="rounded-md border bg-white dark:bg-slate-900 mb-6" data-test="esito">
                            <div class="px-4 py-3 border-b bg-gray-50/50 dark:bg-slate-800/30 flex flex-wrap items-center justify-between gap-2">
                                <h3 class="font-semibold text-slate-800 dark:text-slate-200 flex items-center gap-2"><ListChecks class="w-4 h-4 text-slate-500 dark:text-slate-400" /> I controlli: {{ s.esito.frase }}</h3>
                            </div>
                            <ul class="px-4 py-2 grid grid-cols-1 md:grid-cols-2 gap-x-6">
                                <li v-for="r in s.esito.righe" :key="r.id" class="py-1 text-[12.5px] flex items-center justify-between gap-2" :data-controllo="r.id">
                                    <Link :href="hrefControllo(r.id)" class="text-slate-700 dark:text-slate-300 hover:underline">{{ r.nome }}</Link>
                                    <span class="inline-flex items-center gap-1 font-semibold text-[11px] whitespace-nowrap" :class="coloreEsito(r.esito)"><component :is="iconaEsito(r.esito)" class="w-3.5 h-3.5" /> {{ testoEsito(r.esito) }}</span>
                                </li>
                            </ul>
                            <p class="px-4 pb-3 text-[11.5px] text-slate-500 dark:text-slate-400" data-test="riga-fissa">{{ s.esito.riga_fissa }}</p>
                        </div>

                        <!-- I quattro riquadri -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4 mb-6">
                            <div class="border rounded-xl p-4 shadow-sm bg-slate-50/50 dark:bg-slate-800/30 border-slate-200 dark:border-slate-800" data-test="riquadro-deliberato">
                                <div class="text-[11px] uppercase tracking-wider text-slate-500 dark:text-slate-400 font-bold flex items-center gap-1.5"><Scale class="w-3.5 h-3.5" /> Deliberato con le rate</div>
                                <div class="text-lg font-bold tabular-nums">{{ deliberatoTesto(s.riquadri.deliberato.deliberato) }}<span v-if="s.riquadri.deliberato.ricostruito && s.riquadri.deliberato.deliberato !== null" class="ml-2 text-[12px] font-semibold text-slate-600 dark:text-slate-400" data-test="riquadro-deliberato-ricostruito">ricostruito</span></div>
                                <div class="text-[11px] text-slate-500 dark:text-slate-400">preventivo{{ s.riquadri.deliberato.solo_ordinarie ? ' delle gestioni ordinarie' : '' }} {{ importo(s.riquadri.deliberato.preventivo) }}</div>
                            </div>
                            <div class="border rounded-xl p-4 shadow-sm bg-rose-50/40 dark:bg-rose-900/10 border-rose-200 dark:border-rose-900" data-test="riquadro-costi">
                                <div class="text-[11px] uppercase tracking-wider text-slate-500 dark:text-slate-400 font-bold flex items-center gap-1.5"><Receipt class="w-3.5 h-3.5" /> Costi dell'esercizio</div>
                                <div class="text-lg font-bold tabular-nums">{{ euro(s.riquadri.costi.costi) }}<span v-if="percentuale(s.riquadri.costi.permille)" class="ml-2 text-[12px] font-semibold text-slate-600 dark:text-slate-400">{{ percentuale(s.riquadri.costi.permille) }}</span></div>
                                <div v-if="s.riquadri.costi.base" class="text-[11px] text-slate-500 dark:text-slate-400" data-test="base-percentuale">{{ fraseBase(s.riquadri.costi) }}</div>
                                <div class="text-[11px] text-slate-500 dark:text-slate-400">di cui per capitolo {{ euro(s.riquadri.costi.per_capitolo) }}</div>
                            </div>
                            <div class="border rounded-xl p-4 shadow-sm bg-sky-50/50 dark:bg-sky-900/20 border-sky-200 dark:border-sky-900" data-test="riquadro-quote">
                                <div class="text-[11px] uppercase tracking-wider text-slate-500 dark:text-slate-400 font-bold flex items-center gap-1.5"><Users class="w-3.5 h-3.5" /> Quote pagate</div>
                                <div class="text-lg font-bold tabular-nums">{{ euro(s.riquadri.quote.pagate) }}</div>
                                <div class="text-[11px] text-slate-500 dark:text-slate-400">su {{ euro(s.riquadri.quote.emesse) }} emesse</div>
                            </div>
                            <div class="border rounded-xl p-4 shadow-sm bg-emerald-50/40 dark:bg-emerald-900/10 border-emerald-200 dark:border-emerald-900" data-test="riquadro-liquidita">
                                <div class="text-[11px] uppercase tracking-wider text-slate-500 dark:text-slate-400 font-bold flex items-center gap-1.5"><Landmark class="w-3.5 h-3.5" /> Liquidità al {{ formatData(s.riquadri.liquidita.alla) }}</div>
                                <div class="text-lg font-bold tabular-nums">{{ euro(s.riquadri.liquidita.liquidita) }}</div>
                                <div class="text-[11px] text-slate-500 dark:text-slate-400">{{ s.riquadri.liquidita.frase }}</div>
                            </div>
                        </div>

                        <!-- Il riquadro del conguaglio: le cifre del condominio dalla stessa lettura della scheda, o il rimando alla scheda -->
                        <div v-if="s.riquadri.conguaglio" class="border rounded-xl p-4 shadow-sm bg-violet-50/40 dark:bg-violet-900/10 border-violet-200 dark:border-violet-900 mb-6" data-test="riquadro-conguaglio">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="text-[11px] uppercase tracking-wider text-slate-500 dark:text-slate-400 font-bold flex items-center gap-1.5"><Users class="w-3.5 h-3.5" /> Conguaglio</div>
                                <Link :href="hrefConguaglio" class="text-[12px] font-semibold underline">Apri la scheda</Link>
                            </div>
                            <template v-if="s.riquadri.conguaglio.cifre">
                                <div class="text-lg font-bold tabular-nums">{{ conSegno(s.riquadri.conguaglio.cifre.conguaglio) }}</div>
                                <div class="text-[11px] text-slate-500 dark:text-slate-400">{{ s.riquadri.conguaglio.in_corso || s.riquadri.conguaglio.anni_prima ? 'spese' : 'spese dell\'esercizio' }} {{ euro(s.riquadri.conguaglio.cifre.a) }} + spese personali non chieste {{ euro(s.riquadri.conguaglio.cifre.personali) }} − quote dei piani {{ euro(s.riquadri.conguaglio.cifre.b) }}</div>
                                <div v-if="s.riquadri.conguaglio.in_corso" class="text-[11px] text-slate-700 dark:text-slate-300" data-test="riquadro-conguaglio-in-corso">{{ s.riquadri.conguaglio.in_corso }}</div>
                                <div v-if="s.riquadri.conguaglio.anni_prima" class="text-[11px] text-slate-700 dark:text-slate-300" data-test="riquadro-conguaglio-anni-prima">{{ s.riquadri.conguaglio.anni_prima }}</div>
                                <div v-if="s.riquadri.conguaglio.non_disponibili" class="text-[11px] text-slate-500 dark:text-slate-400" data-test="riquadro-conguaglio-non-disponibili">{{ s.riquadri.conguaglio.non_disponibili }}</div>
                                <div v-if="s.riquadri.conguaglio.non_attribuite" class="text-[11px] text-amber-800 dark:text-amber-300" data-test="riquadro-conguaglio-non-attribuite">{{ s.riquadri.conguaglio.non_attribuite }}</div>
                                <div class="text-[11px] text-slate-500 dark:text-slate-400">{{ s.riquadri.conguaglio.frase }} {{ s.riquadri.conguaglio.data?.frase }}</div>
                            </template>
                            <div v-else class="text-[12.5px] text-slate-700 dark:text-slate-300" data-test="riquadro-conguaglio-rimanda">{{ s.riquadri.conguaglio.frase }}</div>
                        </div>

                        <!-- Le fasce: le spese che non stanno in nessun capitolo -->
                        <div v-for="f in s.fasce" :key="f.tipo" class="mb-3 rounded-lg border p-3 text-[12.5px] flex flex-wrap items-center justify-between gap-2"
                            :class="f.tipo !== 'contestate' ? 'bg-amber-50 dark:bg-amber-900/20 border-amber-200 dark:border-amber-900 text-amber-900 dark:text-amber-200' : 'bg-slate-50 dark:bg-slate-800/50 border-slate-200 dark:border-slate-800 text-slate-800 dark:text-slate-200'" :data-fascia="f.tipo">
                            <span>{{ f.frase }}</span>
                            <Link v-if="f.tipo !== 'contestate'" :href="hrefCommissioni" class="font-semibold underline whitespace-nowrap">{{ (f.da_assegnare ?? 0) > 0 ? 'Assegna la voce' : 'Vedi l\'elenco' }}</Link>
                            <Link v-else :href="hrefRiepilogo" class="font-semibold underline whitespace-nowrap">Apri il riepilogo</Link>
                        </div>

                        <!-- Il prospetto della gestione -->
                        <div class="rounded-md border bg-white dark:bg-slate-900 mb-6" data-test="prospetto">
                            <div class="px-4 py-3 border-b bg-gray-50/50 dark:bg-slate-800/30"><h3 class="font-semibold text-slate-800 dark:text-slate-200">Il prospetto della gestione</h3></div>
                            <table class="w-full text-[13px]">
                                <tbody>
                                    <tr class="border-b border-slate-100 dark:border-slate-800"><td class="py-2 px-4">Preventivo{{ s.prospetto.preventivo_solo_ordinarie ? ' delle gestioni ordinarie' : '' }}</td><td class="py-2 px-4 text-right tabular-nums">{{ importo(s.prospetto.preventivo) }}</td></tr>
                                    <tr class="border-b border-slate-100 dark:border-slate-800"><td class="py-2 px-4">Deliberato con le rate</td><td class="py-2 px-4 text-right tabular-nums">{{ deliberatoTesto(s.prospetto.deliberato) }}</td></tr>
                                    <tr class="border-b border-slate-100 dark:border-slate-800"><td class="py-2 px-4">Quote dei piani dell'esercizio</td><td class="py-2 px-4 text-right tabular-nums">{{ euro(s.prospetto.quote_piani) }}</td></tr>
                                    <tr v-if="s.prospetto.contributi_addebitati" class="border-b border-slate-100 dark:border-slate-800" data-test="contributi-addebitati"><td class="py-2 px-4">Contributi addebitati a singole persone</td><td class="py-2 px-4 text-right tabular-nums">{{ euro(s.prospetto.contributi_addebitati) }}</td></tr>
                                    <tr class="border-b border-slate-100 dark:border-slate-800"><td class="py-2 px-4">Quote pagate</td><td class="py-2 px-4 text-right tabular-nums">{{ euro(s.prospetto.quote_pagate) }}</td></tr>
                                    <tr class="border-b border-slate-100 dark:border-slate-800"><td class="py-2 px-4">Costi dell'esercizio</td><td class="py-2 px-4 text-right tabular-nums">{{ euro(s.prospetto.costi) }}</td></tr>
                                    <tr v-if="s.prospetto.rettifica_esercizi_precedenti" class="border-b border-slate-100 dark:border-slate-800" data-test="rettifica-esercizi-precedenti">
                                        <td class="py-2 px-4">Rettifica di esercizi precedenti<div class="text-xs text-slate-500 dark:text-slate-400">La spesa di una sola unità contata due volte nelle rate emesse in un esercizio chiuso, tolta in questo: non è una quota chiesta in questo esercizio.</div></td>
                                        <td class="py-2 px-4 text-right tabular-nums align-top">{{ euro(s.prospetto.rettifica_esercizi_precedenti) }}</td>
                                    </tr>
                                    <tr class="font-semibold" data-test="risultato">
                                        <td class="py-2 px-4">Risultato: quote registrate in questo esercizio {{ euro(s.prospetto.quote_giornale) }}<template v-if="s.prospetto.rettifica_esercizi_precedenti">{{ ` ${s.prospetto.rettifica_esercizi_precedenti < 0 ? '−' : '+'} rettifica di esercizi precedenti ${euro(Math.abs(s.prospetto.rettifica_esercizi_precedenti))}` }}</template> − costi {{ euro(s.prospetto.costi) }}</td>
                                        <td class="py-2 px-4 text-right tabular-nums" :class="s.prospetto.risultato < 0 ? 'text-rose-700 dark:text-rose-400' : 'text-emerald-700 dark:text-emerald-400'">{{ euro(s.prospetto.risultato) }} ({{ comeRisultato(s.prospetto.risultato) }})</td>
                                    </tr>
                                </tbody>
                            </table>
                            <p class="px-4 py-2 text-[11.5px] text-slate-500 dark:text-slate-400 border-t" data-test="preventivo-netto">Preventivo: le spese previste, meno le entrate da terzi.</p>
                            <p v-if="s.prospetto.avvertenza_deliberato" class="px-4 py-2 text-[11.5px] text-slate-500 dark:text-slate-400 border-t" data-test="deliberato-non-disponibile">{{ s.prospetto.avvertenza_deliberato }}</p>
                            <p v-for="(frase, i) in s.prospetto.avvertenza_deliberato_piani ?? []" :key="`piano-${i}`" class="px-4 pb-2 text-[11.5px] text-slate-500 dark:text-slate-400" data-test="deliberato-piani">{{ frase }}</p>
                            <p v-if="s.prospetto.avvertenza_deliberato_ricostruito" class="px-4 py-2 text-[11.5px] text-slate-500 dark:text-slate-400 border-t" data-test="deliberato-ricostruito">{{ s.prospetto.avvertenza_deliberato_ricostruito }}</p>
                            <p v-if="s.prospetto.quote_piani !== s.prospetto.quote_giornale" class="px-4 py-2 text-[11.5px] text-slate-500 dark:text-slate-400 border-t" data-test="raccordo-quote">
                                Quote dei piani dell'esercizio {{ euro(s.prospetto.raccordo_quote.quote_piani) }} = quote registrate in questo esercizio {{ euro(s.prospetto.raccordo_quote.quote_giornale) }}{{ s.prospetto.raccordo_quote.contributi_addebitati ? ` − contributi addebitati a singole persone ${euro(s.prospetto.raccordo_quote.contributi_addebitati)}` : '' }}
                                + rate di questi piani emesse in un altro esercizio {{ euro(s.prospetto.raccordo_quote.piani_emesse_altrove) }}
                                − rate di altri piani emesse in questo {{ euro(s.prospetto.raccordo_quote.altri_emesse_qui) }}<template v-if="s.prospetto.raccordo_quote.altre_differenze"> + {{ euro(s.prospetto.raccordo_quote.altre_differenze) }} di debiti riportati dentro le rate</template>.
                            </p>
                        </div>

                        <!-- Il rendiconto per l'assemblea: fermarlo con le parti scelte del fascicolo, le versioni con i loro PDF, l'approvazione -->
                        <RendicontoPerLAssemblea
                            :condominio-id="props.condominio.id"
                            :esercizio-id="props.esercizio.id"
                            :versioni="props.versioni ?? []"
                            :nomi-parti="props.nomi_parti ?? nomiParti"
                            :oggi="props.oggi ?? ''"
                            :scelte="props.parti.filter((p) => scelte.includes(p))"
                            :dettaglio="dettaglio"
                            :lettere="lettere"
                            :nota-mancanze="props.nota ? (props.nota.vuota || !scelte.includes('nota') ? ['Il fascicolo non conterrà la nota sintetica, e il frontespizio lo dirà ai condòmini.'] : props.nota.mancanze) : []"
                            :confronto="props.confronto ?? null"
                        />
                    </MovimentiLayout>
                </section>
            </div>
        </div>
        <RendicontoSintesiGuide v-model:open="mostraGuida" />
    </GestionaleLayout>
</template>
