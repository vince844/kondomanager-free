<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La scheda «Conguaglio» del rendiconto: la proposta di conguaglio per persona e unità di ogni gestione, alla data del rendiconto, con la sua
 * richiesta (la lettura non si somma a quella delle altre schede). Ogni numero arriva dal server (`ConguaglioDelRendiconto`): la pagina non somma
 * niente, formatta gli importi. Le righe sono a pagine; i totali sono di tutte. Le note dei passaggi e gli avvisi sono per l'amministratore, e
 * stanno solo qui: le stampe per i condòmini non li hanno.
 */
import { computed, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import GestionaleLayout from '@/layouts/GestionaleLayout.vue';
import MovimentiLayout from '@/layouts/gestionale/MovimentiLayout.vue';
import PageHeaderGuide from '@/components/PageHeaderGuide.vue';
import RendicontoConguaglioGuide from '@/components/guides/RendicontoConguaglioGuide.vue';
import Alert from '@/components/Alert.vue';
import RendicontoSchede from '@/components/gestionale/movimenti/rendiconto/RendicontoSchede.vue';
import InvioDeiFogli from '@/components/gestionale/rendiconto/InvioDeiFogli.vue';
import NuovoAddebitoDialog, { type OrigineAddebito } from '@/components/gestionale/addebiti/NuovoAddebitoDialog.vue';
import InquilinoSenzaRate from '@/components/gestionale/rendiconto/InquilinoSenzaRate.vue';
import type { SenzaRate } from '@/lib/gestionale/rendiconto/inquilinoSenzaRate';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { usePermission } from '@/composables/permissions';
import { useCurrencyFormatter } from '@/composables/useCurrencyFormatter';
import { colonneConCifre, iFogli, nomiInFila, versoDellaCifra, type Colonna, type Filtri, type GestioneDelConguaglio, type Riga, type Totali } from '@/lib/gestionale/rendiconto/righeDelConguaglio';
import FiltriDelConguaglio from '@/components/gestionale/rendiconto/FiltriDelConguaglio.vue';
import SchedaDellaGestione from '@/components/gestionale/rendiconto/SchedaDellaGestione.vue';
import { ChevronDown, FileDown, Mail, Printer, Scale, Table2, Users } from 'lucide-vue-next';
import type { Building } from '@/types/buildings';
import type { Esercizio } from '@/types/gestionale/esercizi';
import type { Flash } from '@/types/flash';

interface Gestione extends GestioneDelConguaglio {
    non_calcolabile: string | null;
    /** Coda 688: il giorno dei lavori urgenti che divide le spese senza periodo, detto in una frase. */
    giorno_dell_urgenza?: string | null;
    /** `coperti`: la parte coperta da addebiti a singole persone, per la voce (dal preventivo: può superare la cifra del consuntivo). */
    non_attribuite: { conto_id: number; voce: string; piano_conto_id: number | null; importo: number; motivo: string; coperti?: number }[];
    /** Gli addebiti a singole persone accanto alle spese non attribuite: quanto coprono, a chi, quanto resta da addebitare. */
    addebiti?: { coperti: number; non_attribuite: number; restano: number; per_persona: { anagrafica_id: number; nome: string; unita: string | null; importo: number }[]; frase: string } | null;
    /** Il già versato non usato di unità senza un titolare alla data: resta della gestione. */
    gia_versato_senza_titolare?: string | null;
}
interface Scheda {
    gestioni: Gestione[];
    da_altre_gestioni: { nome: string; totali: { posizione: number; personali: number; conguaglio: number; saldo: number } | null };
    fuori_dai_capitoli: { nome: string; importo: number; motivo: string }[];
    condominio: Totali & { non_attribuite: number };
    /** Le righe non disponibili con la loro spesa dell'esercizio, che i totali non contano; null se non ce ne sono. */
    non_disponibili?: string | null;
    data: { alla: string; finito: boolean; calcolato_il: string | null; frase: string };
    secondi: number | null;
    /** Il secondo momento, come righe: i crediti e i debiti verso i condòmini se l'assemblea approva e il conguaglio si registra. */
    secondo_momento?: { crediti_oggi: number; personali: number; a_debito: number; crediti_dopo: number; a_credito: number; frase: string } | null;
    righe: Riga[];
    pagine: { corrente: number; ultima: number; per_pagina: number; righe: number; dopo: number };
}
/** Quante persone, in tutto l'elenco (o fra quelle dei filtri) e nella pagina mostrata; `tetto`: quanti fogli stanno in un archivio. */
interface Fogli { tutto: number; pagina: number; tetto: number }

const props = defineProps<{
    condominio: Building; condomini: Building[]; esercizio: Esercizio; esercizi: Esercizio[]; conguaglio: Scheda;
    /** Lo stato del conguaglio (Coda 1050): `caso` è proposta, votato, portato o rinviato; le parole sono già in `frasi.proposta`. */
    stato_conguaglio?: { caso: 'proposta' | 'votato' | 'portato' | 'rinviato'; anno: string; anno_nuovo: string | null; data: string | null; persone: number | null; etichetta: string };
    frasi: { proposta: string; segno: string; competenza: string; giorni: string; centesimi: string; colonne: string; non_emesse?: string }; fogli: Fogli; filtri: Filtri;
    /** Coda 1115: filtrata su una persona sola, con il conguaglio riportato, la frase del server; `torna` è falso quando il conto di oggi è diverso. */
    testa_del_riporto?: { frase: string; torna: boolean } | null;
}>();

const { generatePath, generateRoute } = usePermission();
const { euro } = useCurrencyFormatter();
const page = usePage<{ flash?: { message?: Flash } }>();
const flashMessage = computed(() => page.props.flash?.message);
const k = computed(() => props.conguaglio);
const base = { condominio: props.condominio.id, esercizio: props.esercizio.id };

const nomeGestione = (id: number) => (id === 0 ? k.value.da_altre_gestioni.nome : (k.value.gestioni.find((g) => g.id === id)?.nome ?? ''));
const gestione = (id: number) => k.value.gestioni.find((g) => g.id === id);
/** Le righe della pagina, raggruppate per gestione nell'ordine in cui arrivano. */
const gruppi = computed(() => {
    const out: { gestione_id: number; righe: Riga[] }[] = [];
    for (const r of k.value.righe) {
        const ultimo = out[out.length - 1];
        if (ultimo && ultimo.gestione_id === r.gestione_id) ultimo.righe.push(r);
        else out.push({ gestione_id: r.gestione_id, righe: [r] });
    }
    return out;
});

/** Le stesse colonne in tutte le gestioni con il conguaglio: quelle con una cifra in almeno una riga. Le opere e le stagioni in corso hanno le loro. */
const colonne = computed<Colonna[]>(() => colonneConCifre(k.value.righe.filter((r) => !gestione(r.gestione_id)?.in_corso)));
const totaliDelCondominio = computed(() => {
    const c = k.value.condominio;
    const senzaSegno = (v: number) => ({ cifra: euro(Math.abs(v)), verso: versoDellaCifra(v) });

    return [
        { nome: 'Spese', cifra: euro(c.a), verso: null },
        ...(c.personali !== 0 ? [{ nome: 'Personali non chieste', cifra: euro(c.personali), verso: null }] : []),
        { nome: 'Quote dei piani', cifra: euro(c.b), verso: null },
        { nome: 'Conguaglio', ...senzaSegno(c.conguaglio) },
        { nome: 'Posizione sulle rate', ...senzaSegno(c.posizione) },
        ...(c.fuori_dalle_rate !== 0 ? [{ nome: 'Fuori dalle rate', ...senzaSegno(c.fuori_dalle_rate) }] : []),
        { nome: 'Saldo finale', ...senzaSegno(c.saldo) },
    ];
});

const hrefScheda = generatePath('gestionale/:condominio/esercizi/:esercizio/rendiconto/conguaglio', base);
const inCoda = (q: Record<string, string>) => (Object.keys(q).length ? `?${new URLSearchParams(q).toString()}` : '');
const hrefPagina = (n: number) => `${hrefScheda}${inCoda({ ...props.filtri.query, pagina: String(n) })}`;

/* ─── I filtri: nell'indirizzo, così la pagina si riapre com'era; le stampe, i fogli e l'invio seguono le persone che si vedono ─── */
const inCorso = ref(false);
const filtra = (q: Record<string, string>) => router.get(`${hrefScheda}${inCoda(q)}`, {}, {
    preserveState: true, preserveScroll: true, replace: true,
    onStart: () => { inCorso.value = true; }, onFinish: () => { inCorso.value = false; },
});
const suQuante = (id: number) => (props.filtri.per_righe ? (props.filtri.per_gestione[id] ?? null) : null);
/** Con la sola gestione le uscite che nessuno paga sono le sue; con le persone, le unità o il verso quelle del condominio non ci sono. */
const gestioniMostrate = computed(() => (props.filtri.per_righe ? [] : k.value.gestioni.filter((g) => props.filtri.gestione === null || g.id === props.filtri.gestione)));
const fuoriDaiCapitoli = computed(() => (props.filtri.attivi ? [] : k.value.fuori_dai_capitoli));
const hrefRiepilogo = generatePath('gestionale/:condominio/esercizi/:esercizio/rendiconto/riepilogo-finanziario', base);
/** «Non attribuite» apre il piano dei conti della voce, dove si collega una tabella. */
const hrefPianoConti = (pianoConto: number | null) => (pianoConto === null ? hrefRiepilogo
    : generatePath('gestionale/:condominio/esercizi/:esercizio/piani-conti/:pianoConto', { ...base, pianoConto }));
const stampaPerPersona = () => window.open(`${route(generateRoute('gestionale.esercizi.rendiconto.conguaglio.stampa'), base)}${inCoda(props.filtri.query)}`, '_blank');
/** Di ogni unità con i suoi millesimi: è sempre di tutto il condominio, anche con un filtro. */
const stampaPerTabella = () => window.open(route(generateRoute('gestionale.esercizi.rendiconto.conguaglio.per-tabella.stampa'), base), '_blank');

/* ─── «Addebita a una persona» sulle spese non attribuite: quello che resta, dalla stessa riga ─── */
const addebito = ref<OrigineAddebito | null>(null);
const apriAddebito = (g: Gestione) => { addebito.value = { tipo: 'conguaglio', gestioneId: g.id, esercizioId: props.esercizio.id, importo: g.addebiti?.restano ?? 0 }; };

/* ─── La riga sotto i filtri: di chi sono le cifre, e di quando ─── */
const tante = (n: number) => (n === 1 ? '1 persona' : `${n} persone`);
const fuoriDalVerso = computed(() => {
    const n = props.filtri.non_disponibili ?? 0;
    if (n === 0) return '';
    return n === 1 ? '1 persona ha il conguaglio non disponibile: non è fra queste' : `${n} persone hanno il conguaglio non disponibile: non sono fra queste`;
});
const quando = computed(() => {
    const d = k.value.data;
    if (!d.calcolato_il) return d.frase;
    return d.finito ? `al ${d.alla.split('-').reverse().join('/')}, calcolato il ${d.calcolato_il}` : `a oggi, ${d.calcolato_il}: cambia a ogni registrazione`;
});

/* ─── I fogli per le persone che si vedono: in un archivio, anche di una sola pagina dell'elenco, o per email. Con una persona il server dà il suo PDF (Coda 1094) ─── */
const quante = computed(() => props.fogli.tutto);
const troppe = computed(() => quante.value > props.fogli.tetto);
const hrefFogli = (pagina: number | null) => `${route(generateRoute('gestionale.esercizi.rendiconto.conguaglio.fogli'), base)}${inCoda({ ...props.filtri.query, ...(pagina !== null ? { pagina: String(pagina) } : {}) })}`;
const invio = ref<InstanceType<typeof InvioDeiFogli> | null>(null);

/* ─── L'inquilino senza rate: la riga sotto chi ha la cifra, e la finestra ─── */
const senzaRate = ref<{ riga: SenzaRate; unita: string | null } | null>(null);
const urlSenzaRate = computed(() => route(generateRoute('gestionale.esercizi.rendiconto.conguaglio.inquilino-senza-rate'), base));

// La guida della scheda, che si apre di lato dal pulsante «Guida» dell'intestazione, come nelle altre pagine.
const mostraGuida = ref(false);
const headerBreadcrumbs = computed(() => [
    { title: 'Gestionale', href: generatePath('gestionale/:condominio', { condominio: props.condominio.id }) },
    { title: 'Movimenti' },
    { title: 'Rendiconto' },
    { title: 'Conguaglio' },
]);
// La prima scheda dice che cosa è il conguaglio oggi: una proposta, approvato in assemblea o già nei saldi del nuovo esercizio (Coda 1050).
const primaGuida = computed(() => {
    const caso = props.stato_conguaglio?.caso ?? 'proposta';
    const anno = props.stato_conguaglio?.anno_nuovo ?? '';
    if (caso === 'votato') return { title: 'Approvato', description: `Le spese che toccano a ogni unità, meno le quote dei piani. Si registra con «Approva il ${props.stato_conguaglio?.anno ?? ''}»: passa nei saldi del ${anno}.` };
    if (caso === 'portato') return { title: `Nei saldi del ${anno}`, description: `Le spese che toccano a ogni unità, meno le quote dei piani. Si chiede con le rate del ${anno}.` };
    if (caso === 'rinviato') return { title: 'Resta una proposta', description: 'L\'assemblea ha approvato il rendiconto e non il riparto: il conguaglio si porta quando il riparto è approvato.' };

    return { title: 'Una proposta', description: 'Le spese che toccano a ogni unità, meno le quote dei piani. La approva l\'assemblea: si registra quando il rendiconto è approvato.' };
});
const pageGuides = computed(() => [
    { ...primaGuida.value, icon: Scale, colorVariant: 'blue' as const },
    { title: 'Il saldo finale', description: 'La posizione sulle rate, più i saldi fuori dalle rate, più il conguaglio.', icon: Users, colorVariant: 'amber' as const },
    { title: 'Il foglio di ogni persona', description: 'Le sue unità, voce per voce, con il saldo e la firma. In PDF, in un archivio o per email.', icon: Mail, colorVariant: 'emerald' as const },
]);
</script>

<template>
    <Head title="Conguaglio" />
    <GestionaleLayout>
        <div class="px-6 py-8 space-y-3">
            <PageHeaderGuide
                has-text-guide
                text-guide-title="Guida"
                @open-text-guide="mostraGuida = true"
                page-title="Conguaglio"
                :page-subtitle="`${props.esercizio.nome}. ${props.frasi.proposta}`"
                :guides="pageGuides"
                riquadri-brevi
                una-fila
                una-fila-col-percorso
                :breadcrumbs="(headerBreadcrumbs as any)"
                :condominio="(props.condominio as any)"
                :condomini="(props.condomini as any)"
                :esercizio="(props.esercizio as any)"
                :esercizi="(props.esercizi as any)"
            />

            <div class="w-full">
                <section class="w-full space-y-4">
                    <MovimentiLayout>
                        <RendicontoSchede :condominio-id="props.condominio.id" :esercizio-id="props.esercizio.id" attiva="conguaglio" />

                        <div v-if="flashMessage" class="mb-3" data-test="avviso"><Alert :message="flashMessage.message" :type="flashMessage.type" /></div>

                        <!-- Una riga: a sinistra chi si vede, a destra che cosa farne. Le stampe e i fogli sono per le persone che si vedono. -->
                        <div class="flex flex-wrap items-start justify-between gap-2" data-test="testata">
                            <FiltriDelConguaglio :filtri="props.filtri" class="min-w-0 flex-1" @cambia="filtra" />
                            <div class="flex flex-wrap items-center gap-2">
                                <DropdownMenu>
                                    <DropdownMenuTrigger as-child>
                                        <Button variant="outline" class="h-8 px-3 gap-2 text-[13px]" data-test="menu-stampa"><Printer class="w-3.5 h-3.5" /> Stampa <ChevronDown class="w-3.5 h-3.5 opacity-60" /></Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end" class="w-72">
                                        <DropdownMenuItem v-if="quante > 0" class="items-start" data-test="stampa-per-persona" @select="stampaPerPersona">
                                            <Users class="mt-0.5" />
                                            <span>Conguaglio per persona<span class="block text-xs text-slate-500 dark:text-slate-400">{{ props.filtri.attivi ? (quante === 1 ? 'della persona che vedi' : `delle ${quante} persone che vedi`) : 'tutte le persone in una stampa' }}</span></span>
                                        </DropdownMenuItem>
                                        <DropdownMenuItem class="items-start" data-test="stampa-per-tabella" @select="stampaPerTabella">
                                            <Table2 class="mt-0.5" />
                                            <span>Consuntivo per tabella<span class="block text-xs text-slate-500 dark:text-slate-400">di tutto il condominio: millesimi e spesa di ogni unità</span></span>
                                        </DropdownMenuItem>
                                    </DropdownMenuContent>
                                </DropdownMenu>
                                <DropdownMenu v-if="quante > 0">
                                    <DropdownMenuTrigger as-child>
                                        <Button class="h-8 px-3 gap-2 text-[13px]" data-test="menu-fogli"><FileDown class="w-3.5 h-3.5" /> Fogli per le persone <ChevronDown class="w-3.5 h-3.5 opacity-60" /></Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end" class="w-72">
                                        <DropdownMenuItem v-if="!troppe" as-child>
                                            <a :href="hrefFogli(null)" class="items-start" data-test="scarica-fogli"><FileDown class="mt-0.5" />
                                                <span>Scarica {{ iFogli(quante) }}<span class="block text-xs text-slate-500 dark:text-slate-400">{{ quante === 1 ? 'in PDF' : 'un PDF a testa, in un archivio' }}</span></span></a>
                                        </DropdownMenuItem>
                                        <DropdownMenuItem v-if="k.pagine.ultima > 1 && props.fogli.pagina > 0" as-child>
                                            <a :href="hrefFogli(k.pagine.corrente)" class="items-start" data-test="scarica-pagina"><FileDown class="mt-0.5" />
                                                <span>Scarica {{ iFogli(props.fogli.pagina) }} di questa pagina<span class="block text-xs text-slate-500 dark:text-slate-400">{{ props.fogli.pagina === 1 ? 'in PDF' : troppe ? `in un archivio ne stanno al massimo ${props.fogli.tetto}` : 'un PDF a testa, in un archivio' }}</span></span></a>
                                        </DropdownMenuItem>
                                        <DropdownMenuItem class="items-start" data-test="invia-per-email" @select="invio?.apri()">
                                            <Mail class="mt-0.5" />
                                            <span>Invia per email<span class="block text-xs text-slate-500 dark:text-slate-400">prima vedi chi lo riceve</span></span>
                                        </DropdownMenuItem>
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            </div>
                        </div>
                        <p class="mt-2 text-xs text-slate-500 dark:text-slate-400" data-test="di-chi" :title="k.secondi !== null ? `La lettura ha chiesto ${k.secondi.toLocaleString('it-IT')} secondi.` : undefined">
                            <strong class="font-semibold text-slate-800 dark:text-slate-200">{{ tante(quante) }}</strong><template v-if="props.filtri.attivi && props.filtri.nomi.length">: {{ nomiInFila(props.filtri.nomi) }}</template>
                            · <span data-test="data">{{ quando }}</span>
                            · <button type="button" class="font-semibold underline underline-offset-2" data-test="come-si-legge" @click="mostraGuida = true">Come si legge</button>
                            <span v-if="fuoriDalVerso" class="block" data-test="fuori-dal-verso">{{ fuoriDalVerso }}.</span>
                        </p>
                        <div class="mb-4 mt-1 space-y-1">
                            <!-- Coda 1115 (decisione 1530): la scheda su una persona sola, con il conguaglio riportato: la cifra riportata e, se è diverso, il conto di oggi. -->
                            <p v-if="props.testa_del_riporto" data-test="testa-del-riporto" class="rounded-md border px-3 py-2 text-[13px]"
                               :class="props.testa_del_riporto.torna ? 'border-slate-200 bg-slate-50 text-slate-700 dark:border-slate-800 dark:bg-slate-800/40 dark:text-slate-300' : 'border-amber-200 bg-amber-50 text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/40 dark:text-amber-200'">{{ props.testa_del_riporto.frase }}</p>
                            <InvioDeiFogli ref="invio" :condominio-id="props.condominio.id" :esercizio-id="props.esercizio.id" :filtri="props.filtri.query" :quante="quante" />
                        </div>

                        <div class="space-y-4 transition-opacity" :class="inCorso ? 'opacity-60' : ''" :aria-busy="inCorso" data-test="righe">
                            <SchedaDellaGestione v-for="gr in gruppi" :key="gr.gestione_id" :data-gestione="gr.gestione_id" :nome="nomeGestione(gr.gestione_id)" :gestione="gestione(gr.gestione_id)"
                                :righe="gr.righe" :colonne="colonne" :persone="suQuante(gr.gestione_id)" :condominio-id="props.condominio.id" :esercizio-id="props.esercizio.id" @cambia="(x) => (senzaRate = x)" />
                            <p v-if="k.righe.length === 0" class="rounded-xl border border-dashed border-slate-200 py-6 text-center text-[13px] text-slate-500 dark:border-slate-800 dark:text-slate-400" data-test="nessuna-riga">{{ props.filtri.attivi ? 'Nessuna persona con questi filtri' : 'Nessuna persona con una cifra in questo esercizio' }}</p>

                            <!-- I totali di tutte le gestioni e di tutte le pagine, come arrivano dal server. -->
                            <div v-if="!props.filtri.attivi" class="rounded-xl border border-slate-200 bg-slate-50/60 px-4 py-3.5 dark:border-slate-800 dark:bg-slate-800/30" data-test="condominio">
                                <h3 class="text-[15px] font-semibold text-slate-900 dark:text-white">Il condominio</h3>
                                <dl class="mt-2 grid grid-cols-2 gap-x-4 gap-y-3 sm:grid-cols-3 lg:flex lg:justify-between">
                                    <div v-for="t in totaliDelCondominio" :key="t.nome">
                                        <dt class="text-[11px] text-slate-500 dark:text-slate-400">{{ t.nome }}</dt>
                                        <dd class="text-[15px] font-semibold tabular-nums text-slate-900 dark:text-white">{{ t.cifra }}<span v-if="t.verso" class="ml-1 text-[11px] font-normal" :class="t.verso === 'a credito' ? 'text-emerald-700 dark:text-emerald-400' : 'text-rose-700 dark:text-rose-400'">{{ t.verso }}</span></dd>
                                    </div>
                                </dl>
                                <p v-if="k.condominio.non_emesse" class="mt-2 text-[12px] text-slate-600 dark:text-slate-400" data-test="non-emesse-condominio">Il saldo non comprende le rate non ancora emesse: {{ euro(k.condominio.non_emesse) }}.</p>
                            </div>
                        </div>
                        <div v-if="k.pagine.ultima > 1" class="flex gap-3 text-[12px] mt-2" data-test="pagine">
                            <span class="text-slate-500 dark:text-slate-400">Pagina {{ k.pagine.corrente }} di {{ k.pagine.ultima }}</span>
                            <Link v-if="k.pagine.corrente > 1" :href="hrefPagina(k.pagine.corrente - 1)" class="underline">le righe prima</Link>
                            <Link v-if="k.pagine.dopo > 0" :href="hrefPagina(k.pagine.corrente + 1)" class="underline" data-test="altre">altre {{ k.pagine.dopo }} righe</Link>
                        </div>
                        <p v-if="k.non_disponibili && !props.filtri.attivi" class="text-[12px] text-slate-500 dark:text-slate-400 mt-2" data-test="non-disponibili">{{ k.non_disponibili }}</p>
                        <p v-for="g in gestioniMostrate.filter((x) => x.gia_versato_senza_titolare)" :key="`senza-titolare-${g.id}`" class="text-[12px] text-slate-500 dark:text-slate-400 mt-2" data-test="senza-titolare">{{ g.nome }}: {{ g.gia_versato_senza_titolare }}</p>
                        <p v-if="k.secondo_momento && !props.filtri.attivi" class="text-[12.5px] text-slate-700 dark:text-slate-300 mt-3" data-test="secondo-momento">{{ k.secondo_momento.frase }}</p>

                        <!-- Le uscite che nessuno paga -->
                        <div v-if="gestioniMostrate.some((g) => g.non_attribuite.length || g.addebiti) || fuoriDaiCapitoli.length" class="mt-6" data-test="nessuno">
                            <h3 class="font-semibold text-slate-800 dark:text-slate-200 mb-1">Le uscite che nessuno paga</h3>
                            <ul class="text-[12.5px] space-y-1">
                                <template v-for="g in gestioniMostrate" :key="g.id">
                                    <li v-for="n in g.non_attribuite" :key="`${g.id}-${n.conto_id}`" data-test="non-attribuita">
                                        <Link :href="hrefPianoConti(n.piano_conto_id)" class="underline decoration-dotted underline-offset-4">{{ n.voce }}</Link> ({{ g.nome }}): {{ euro(n.importo) }} non attribuiti{{ n.coperti ? `; addebitati per questa voce ${euro(n.coperti)}` : '' }}.
                                        {{ n.motivo }}
                                        <Link :href="hrefRiepilogo" class="ml-2 text-[11px] font-semibold underline" data-test="apri-riepilogo">Apri il riepilogo</Link>
                                    </li>
                                    <li v-if="g.addebiti" :key="`addebiti-${g.id}`" class="text-slate-600 dark:text-slate-400" data-test="coperti-da-addebiti">
                                        {{ g.nome }}: {{ g.addebiti.frase }}
                                        <button v-if="g.addebiti.restano > 0" type="button" class="ml-2 text-[11px] font-semibold underline" data-test="addebita-non-attribuite" @click="apriAddebito(g)">Addebita a una persona</button>
                                    </li>
                                </template>
                                <li v-for="f in fuoriDaiCapitoli" :key="f.nome" data-test="fuori-capitoli">{{ f.nome }}, fuori dai capitoli: {{ euro(f.importo) }}. {{ f.motivo }}</li>
                            </ul>
                        </div>
                        <p v-for="g in gestioniMostrate.filter((x) => x.non_calcolabile)" :key="`nc-${g.id}`" class="mt-3 text-[12.5px] text-amber-800 dark:text-amber-300" data-test="non-calcolabile">
                            {{ g.nome }}: il conguaglio non si calcola. {{ g.non_calcolabile }}
                        </p>
                        <p v-for="g in gestioniMostrate.filter((x) => x.giorno_dell_urgenza && !x.non_calcolabile)" :key="`gu-${g.id}`" class="mt-3 text-[12.5px] text-slate-700 dark:text-slate-300"
                            data-test="giorno-dell-urgenza">{{ g.nome }}: {{ g.giorno_dell_urgenza }}</p>
                        <InquilinoSenzaRate :riga="senzaRate?.riga ?? null" :unita="senzaRate?.unita ?? null" :url="urlSenzaRate" @chiudi="senzaRate = null" />
                        <NuovoAddebitoDialog :open="addebito !== null" :condominio-id="props.condominio.id" :origine="addebito"
                            @update:open="(v: boolean) => { if (!v) addebito = null; }" @fatto="router.reload({ only: ['conguaglio', 'testa_del_riporto'] })" />
                    </MovimentiLayout>
                </section>
            </div>
        </div>
        <RendicontoConguaglioGuide v-model:open="mostraGuida" :caso="props.stato_conguaglio?.caso ?? 'proposta'" :anno-nuovo="props.stato_conguaglio?.anno_nuovo ?? null" />
    </GestionaleLayout>
</template>
