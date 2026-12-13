<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">

import { computed, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import GestionaleLayout from '@/layouts/GestionaleLayout.vue';
import RifiutoEsercizioDaAprire from '@/components/gestionale/esercizi/RifiutoEsercizioDaAprire.vue';
import MovimentiLayout from '@/layouts/gestionale/MovimentiLayout.vue';
import PageHeaderGuide from '@/components/PageHeaderGuide.vue';
import FattureGuide from '@/components/guides/FattureGuide.vue';
import DataTable from '@/components/gestionale/movimenti/fatture/DataTable.vue'; 
import { createColumns } from '@/components/gestionale/movimenti/fatture/columns';
import { usePermission } from '@/composables/permissions';
import { useCurrencyFormatter } from '@/composables/useCurrencyFormatter';
import { FileText, Clock, AlertTriangle, Euro, BookOpen, X, ArrowRight } from 'lucide-vue-next';
import Alert from "@/components/Alert.vue";
import type { Building } from '@/types/buildings';
import type { Flash } from '@/types/flash';

/** Una regolazione immediata non stornata scritta su una voce che oggi non è di spesa (Coda 287): l'importo è in centesimi. */
interface RegolazioneSuVoceDiEntrata {
    id: number;
    numero_protocollo: string | null;
    data: string | null;
    importo: number;
    voce: string;
    /** La voce si distingue per id: due voci possono avere lo stesso nome. */
    voce_id: number;
}

/**
 * Coda 687 (decisione 507): una fattura che una modifica, fino alla 1.12.0-beta.11, ha spostato su un'altra gestione o spogliato di «Fuori preventivo».
 * Il controllo è in sola lettura (`FattureToccateDallaModifica`): la correzione proposta la fa l'amministratore, fattura per fattura.
 */
interface FatturaToccata {
    id: number;
    numero_documento: string | null;
    data_documento: string | null;
    fornitore: string;
    totale_testo: string;
    voci: string[];
    gestione_attuale?: string;
    gestione_delle_voci?: string | null;
    proposta: string | null;
    correggibile: boolean;
    motivo: string | null;
}

const props = defineProps<{
    condominio: Building;
    condomini:  Building[];
    fatture:    { data: any[]; meta: any };
    stats:      { totale_aperte: number; totale_sfori: number; importo_da_pagare: number; importo_parziali?: number; numero_parziali?: number };
    filters:    { stato_pagamento?: string; stato_approvazione?: string; search?: string; con_unita?: string };
    regolazioniImmediate?: number;
    regolazioniSuVoceDiEntrata?: RegolazioneSuVoceDiEntrata[];
    fattureToccateDallaModifica?: { spostate: FatturaToccata[]; spogliate: FatturaToccata[] };
    esercizio?: { id: number } | null;
}>();

const { generatePath, generateRoute } = usePermission();
const { euro } = useCurrencyFormatter();
const page = usePage<{ flash: { message?: Flash } }>();
const flashMessage = computed(() => page.props.flash.message);

const headerBreadcrumbs = computed(() => [
    { title: 'Gestionale', href: generatePath('gestionale/:condominio', { condominio: props.condominio.id }) },
    { title: 'Movimenti' },
    { title: 'Fatture Passive' },
]);

const showGuide = ref(false);

const pageGuides = [
    { title: 'Ciclo Passivo', description: 'Registra le fatture con controllo automatico del budget.', icon: FileText, colorVariant: 'blue' as const },
    { title: 'Oltre il preventivo', description: 'I lavori urgenti si portano in assemblea per la ratifica; una spesa ordinaria si approva con il rendiconto e il badge diventa «Approvata con il rendiconto».', icon: AlertTriangle, colorVariant: 'amber' as const },
    { title: 'Scadenzario', description: 'Ogni fattura genera scadenze di pagamento.', icon: Clock, colorVariant: 'emerald' as const },
];

const sforiFilterActive = computed(() => props.filters.stato_approvazione === 'sforo_motivato');
/** L'elenco senza il filtro delle fatture con una riga su un'unità. */
const hrefTutteLeFatture = computed(() => route(generateRoute('gestionale.fatture.index'), { condominio: props.condominio.id }));

// Ponte verso il Libro Giornale: le Regolazioni Immediate si creano dalla toolbar di
// questa pagina ma non vi compaiono mai, perché non generano righe in fatture_passive.
// Il link arriva già filtrato per tipo movimento, così non si atterra su un registro
// pieno di tutto il resto.
const regolazioniImmediate = computed(() => props.regolazioniImmediate ?? 0);

const linkRegolazioni = computed(() => {
    if (!props.esercizio) return null;

    return route(generateRoute('gestionale.esercizi.scritture.index'), {
        condominio: props.condominio.id,
        esercizio: props.esercizio.id,
        tipo_movimento: 'regolazione_immediata',
    });
});

// Coda 287: le regolazioni immediate scritte su una voce di entrata (il menu le offriva fino alla 1.11.0-beta.51). Sono dati da correggere, non
// un promemoria: il blocco non si nasconde, vale per tutto il condominio (anche gli esercizi chiusi) e sparisce quando l'ultima è stornata.
// Lo storno di una scrittura di un esercizio chiuso si registra in un esercizio aperto (con più esercizi aperti il programma non dice quale):
// senza un esercizio aperto la pagina non indica lo storno.
const regolazioniSuEntrata = computed(() => props.regolazioniSuVoceDiEntrata ?? []);
const unaSola = computed(() => regolazioniSuEntrata.value.length === 1);
// Le regolazioni stanno su una voce sola (anche più d'una) o su più voci: le voci si contano per id, non per nome.
const suUnaVoce = computed(() => new Set(regolazioniSuEntrata.value.map((r) => r.voce_id)).size === 1);

// Coda 687: le fatture toccate da una modifica, con la correzione proposta. Una fattura sola per volta, su comando: mai una correzione automatica.
const fattureToccate = computed(() => [
    ...(props.fattureToccateDallaModifica?.spostate ?? []).map((f) => ({ ...f, caso: 'spostata' as const })),
    ...(props.fattureToccateDallaModifica?.spogliate ?? []).map((f) => ({ ...f, caso: 'spogliata' as const })),
]);
const inCorrezione = ref<number | null>(null);
const riportaComeEra = (id: number) => {
    inCorrezione.value = id;
    router.post(route(generateRoute('gestionale.fatture.riporta-come-era'), { condominio: props.condominio.id, fattura: id }), {}, {
        preserveScroll: true,
        preserveState: true,
        only: ['fattureToccateDallaModifica', 'fatture', 'flash'],
        onFinish: () => { inCorrezione.value = null; },
    });
};
const linkFattura = (id: number) => route(generateRoute('gestionale.fatture.show'), { condominio: props.condominio.id, fattura: id });

const linkScrittura = (id: number) =>
    route(generateRoute('gestionale.scritture.show'), { condominio: props.condominio.id, scrittura: id });

// Dopo lo storno della regolazione scritta a rovescio, l'incasso vero si registra con «Altro incasso»; dopo si torna qui.
const linkIncassoDaTerzi = computed(() =>
    route(generateRoute('gestionale.incassi-da-terzi.create'), { condominio: props.condominio.id, da: 'fatture' }));

// L'avviso è già silenzioso per chi non usa le regolazioni immediate (compare solo
// se ce ne sono). Ma chi le usa come strumento abituale lo vedrebbe a ogni visita,
// e per lui non è un aiuto: è un promemoria di una cosa che sa già. Chiuderlo è una
// preferenza di visualizzazione, quindi sta nel browser — non serve un giro in
// database né una voce nelle impostazioni. Per condominio, perché l'abitudine può
// cambiare da un fabbricato all'altro.
//
// La chiusura NON è definitiva: scade dopo sei mesi. Un nascondimento per sempre
// vale finché l'amministratore ricorda dove vivono le regolazioni; passata una
// stagione contabile intera è più probabile che il promemoria torni utile che
// fastidioso. Salviamo quindi la data, non un flag.
const MESI_PRIMA_DI_RIMOSTRARE = 6;
const chiavePonte = `km.ponte-regolazioni-nascosto.${props.condominio.id}`;

const nascondimentoAncoraValido = (): boolean => {
    if (typeof window === 'undefined') return false;

    const salvato = window.localStorage.getItem(chiavePonte);
    if (!salvato) return false;

    const quando = Number(salvato);
    if (!Number.isFinite(quando)) {
        // Valore vecchio o corrotto (le prime versioni salvavano "1"): lo trattiamo
        // come scaduto, così l'avviso torna una volta e poi riparte col nuovo schema.
        window.localStorage.removeItem(chiavePonte);
        return false;
    }

    const scadenza = new Date(quando);
    scadenza.setMonth(scadenza.getMonth() + MESI_PRIMA_DI_RIMOSTRARE);

    return Date.now() < scadenza.getTime();
};

const ponteNascosto = ref(nascondimentoAncoraValido());

const mostraPonte = computed(() => regolazioniImmediate.value > 0 && !ponteNascosto.value);

const nascondiPonte = () => {
    ponteNascosto.value = true;
    if (typeof window !== 'undefined') {
        window.localStorage.setItem(chiavePonte, String(Date.now()));
    }
};

// Toggle filtro sfori — click attiva, secondo click rimuove
const filterSfori = () => {

    router.get(
        route(generateRoute('gestionale.fatture.index'), { condominio: props.condominio.id }),
        sforiFilterActive.value ? {} : { stato_approvazione: 'sforo_motivato' },
        {
            preserveScroll: true,
            preserveState: true,
        }
    );
};

</script>

<template>
    <Head title="Fatture passive" />
    <GestionaleLayout>
        <div class="px-6 py-8 space-y-3">
            <PageHeaderGuide
                page-title="Fatture passive"
                page-subtitle="Gestisci il ciclo passivo del condominio. Registra le fatture dei fornitori con controllo budget integrato e scadenzario automatico."
                :guides="pageGuides"
                :breadcrumbs="(headerBreadcrumbs as any)"
                :condominio="(props.condominio as any)"
                :condomini="(props.condomini as any)"
                has-text-guide
                text-guide-title="Guida"
                @open-text-guide="showGuide = true"
            />

            <div class="w-full">
                <section class="w-full space-y-4">
                    <MovimentiLayout>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">

                            <!-- Card: Fatture Aperte -->
                            <button 
                                @click="router.visit(route(generateRoute('gestionale.fatture.index'), { condominio: props.condominio.id, stato_pagamento: filters.stato_pagamento === 'aperta' ? undefined : 'aperta' }), { preserveState: true })"
                                class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-4 shadow-sm flex items-center gap-4 hover:border-amber-300 dark:hover:border-amber-700 hover:ring-2 hover:ring-amber-100 dark:hover:ring-amber-900 transition-all text-left outline-none"
                                :class="filters.stato_pagamento === 'aperta' ? 'ring-2 ring-amber-500 border-amber-500 dark:border-amber-500' : ''"
                            >
                                <div class="bg-amber-50 dark:bg-amber-950/40 p-2.5 rounded-lg border border-amber-100 dark:border-amber-900">
                                    <Clock class="w-5 h-5 text-amber-600 dark:text-amber-400" />
                                </div>
                                <div class="flex-1">
                                    <p class="text-xs text-slate-500 dark:text-slate-400 font-medium uppercase tracking-wider">Fatture Aperte</p>
                                    <p class="text-2xl font-black text-slate-900 dark:text-slate-50">{{ stats.totale_aperte }}</p>
                                </div>
                            </button>

                            <!-- Card: Importo da Pagare (solo visivo) -->
                            <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-4 shadow-sm flex items-center gap-4">
                                <div class="bg-red-50 dark:bg-red-950/40 p-2.5 rounded-lg border border-red-100 dark:border-red-900">
                                    <Euro class="w-5 h-5 text-red-600 dark:text-red-400" />
                                </div>
                                <div>
                                    <p class="text-xs text-slate-500 dark:text-slate-400 font-medium uppercase tracking-wider">Importo da Pagare</p>
                                    <p class="text-2xl font-black text-slate-900 dark:text-slate-50">{{ euro(stats.importo_da_pagare) }}</p>
                                    <p v-if="stats.numero_parziali" class="text-xs text-slate-400 dark:text-slate-500" data-testid="di-cui-parziali">
                                        di cui {{ euro(stats.importo_parziali ?? 0) }} su {{ stats.numero_parziali }} {{ stats.numero_parziali === 1 ? 'fattura pagata' : 'fatture pagate' }} in parte
                                    </p>
                                </div>
                            </div>

                            <!-- Card: Da Ratificare (toggle filtro) -->
                            <button 
                                @click="filterSfori"
                                class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-4 shadow-sm flex items-center gap-4 transition-all text-left outline-none hover:opacity-100 hover:border-orange-300 dark:hover:border-orange-700 hover:ring-2 hover:ring-orange-100 dark:hover:ring-orange-900 cursor-pointer"
                                :class="sforiFilterActive ? 'ring-2 ring-orange-500 border-orange-500 dark:border-orange-500 opacity-100' : 'opacity-80'"
                            >
                                <div class="p-2.5 rounded-lg border" :class="stats.totale_sfori > 0 || sforiFilterActive ? 'bg-orange-50 dark:bg-orange-950/40 border-orange-100 dark:border-orange-900' : 'bg-slate-100 dark:bg-slate-800 border-slate-200 dark:border-slate-800'">
                                    <AlertTriangle class="w-5 h-5" :class="stats.totale_sfori > 0 || sforiFilterActive ? 'text-orange-600 dark:text-orange-400' : 'text-slate-500 dark:text-slate-400'" />
                                </div>
                                <div class="flex-1 min-w-0">
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <p class="text-xs text-slate-500 dark:text-slate-400 font-medium uppercase tracking-wider">Da Ratificare</p>
                                    </div>
                                    <p class="text-2xl font-black" :class="stats.totale_sfori > 0 || sforiFilterActive ? 'text-orange-700 dark:text-orange-400' : 'text-slate-900 dark:text-slate-50'">
                                        {{ stats.totale_sfori }}
                                    </p>
                                </div>
                            </button>

                        </div>

                        <div v-if="flashMessage" class="mb-3">
                            <Alert :message="flashMessage.message" :type="flashMessage.type" />
                        </div>
                        <!-- Il ritorno dopo l'apertura, da uno storno di questo elenco: la riga verde del riquadro comune (il flash `esercizio_aperto`). -->
                        <RifiutoEsercizioDaAprire class="mb-3" :condominio-id="props.condominio.id" />

                        <div
                            v-if="regolazioniSuEntrata.length > 0"
                            data-blocco="regolazioni-su-entrata"
                            class="mb-3 rounded-xl border border-amber-300 dark:border-amber-700 bg-amber-50 dark:bg-amber-950/40 px-4 py-3"
                        >
                            <div class="flex items-start gap-3">
                                <AlertTriangle class="w-4 h-4 mt-0.5 text-amber-600 dark:text-amber-400 shrink-0" />
                                <div class="flex-1 min-w-0 space-y-1.5 text-sm text-amber-900 dark:text-amber-100">
                                    <p class="font-semibold" data-testo="titolo">
                                        {{ regolazioniSuEntrata.length }}
                                        {{ unaSola ? 'regolazione immediata è registrata su una voce di entrata' : (suUnaVoce ? 'regolazioni immediate sono registrate su una voce di entrata' : 'regolazioni immediate sono registrate su voci di entrata') }}
                                    </p>
                                    <p data-testo="fatto">
                                        La regolazione immediata registra un'uscita di cassa:
                                        {{ unaSola ? 'questa è stata scritta come una spesa' : 'queste sono state scritte come spese' }},
                                        e la banca o la cassa è scesa dell'importo invece di salire.
                                    </p>
                                    <p v-if="props.esercizio" data-testo="strada">
                                        Per correggere, apri {{ unaSola ? 'la regolazione' : 'ognuna' }} e premi «Storna»: lo storno scrive la scrittura inversa
                                        e la banca o la cassa torna com'era. Se l'esercizio della regolazione è chiuso, lo storno si registra in un esercizio aperto.
                                    </p>
                                    <p v-else data-testo="strada">
                                        Per correggere serve lo storno, che per una regolazione di un esercizio chiuso si registra in un esercizio aperto:
                                        oggi il condominio non ha un esercizio aperto, e lo storno si rifiuta.
                                    </p>
                                    <p v-if="props.esercizio" data-testo="entrata">
                                        Poi registra l'incasso vero da qui:
                                        <Link :href="linkIncassoDaTerzi" class="font-semibold underline underline-offset-2 hover:text-amber-950 dark:hover:text-amber-100">«Incasso da terzi»</Link>,
                                        che va sulla voce di entrata ed entra in banca.
                                    </p>
                                    <p v-else data-testo="entrata">
                                        L'incasso vero, per esempio l'affitto dell'antenna, si registra con «Altro incasso», nella pagina degli incassi, quando il condominio ha un esercizio aperto.
                                    </p>
                                    <ul class="divide-y divide-amber-200 dark:divide-amber-800 rounded-lg border border-amber-200 dark:border-amber-800 bg-white/70 dark:bg-slate-950/40">
                                        <li
                                            v-for="r in regolazioniSuEntrata"
                                            :key="r.id"
                                            data-riga="regolazione-su-entrata"
                                            class="flex flex-wrap items-center gap-x-3 gap-y-1 px-3 py-1.5"
                                        >
                                            <span class="font-medium">{{ r.numero_protocollo ?? `Scrittura #${r.id}` }}</span>
                                            <span v-if="r.data">{{ r.data }}</span>
                                            <span class="min-w-0 truncate">«{{ r.voce }}»</span>
                                            <span class="tabular-nums font-semibold">{{ euro(r.importo) }}</span>
                                            <Link
                                                :href="linkScrittura(r.id)"
                                                class="ml-auto flex h-8 items-center gap-1.5 rounded-lg px-3 font-medium text-amber-800 dark:text-amber-200 transition-colors hover:bg-amber-100 dark:hover:bg-amber-900/30"
                                            >
                                                Apri
                                                <ArrowRight class="w-3.5 h-3.5" />
                                            </Link>
                                        </li>
                                    </ul>
                                </div>
                            </div>
                        </div>

                        <!-- Coda 687 (decisione 507): le fatture che una modifica ha già toccato. Restano finché non sono corrette: sono dati da correggere. -->
                        <div
                            v-if="fattureToccate.length > 0"
                            data-blocco="fatture-toccate"
                            class="mb-3 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 dark:border-amber-700 dark:bg-amber-950/40"
                        >
                            <div class="flex items-start gap-3">
                                <AlertTriangle class="w-4 h-4 mt-0.5 text-amber-600 dark:text-amber-300 shrink-0" />
                                <div class="flex-1 min-w-0 space-y-1.5 text-sm text-amber-900 dark:text-amber-100">
                                    <p class="font-semibold" data-testo="titolo">
                                        {{ fattureToccate.length === 1 ? 'Una fattura è stata cambiata da una modifica' : `${fattureToccate.length} fatture sono state cambiate da una modifica` }}
                                    </p>
                                    <p data-testo="fatto">
                                        Fino alla versione di prima, «Modifica» di una fattura non pagata la portava sulla gestione ordinaria, o toglieva il segno «Fuori preventivo»
                                        dalle sue righe, anche se si cambiava solo la scadenza. Per ognuna c'è la correzione proposta: la fai tu, con «Riporta com'era».
                                    </p>
                                    <ul class="divide-y divide-amber-200 dark:divide-amber-800 rounded-lg border border-amber-200 dark:border-amber-800 bg-white/70 dark:bg-slate-950/40">
                                        <li v-for="f in fattureToccate" :key="`${f.caso}-${f.id}`" data-riga="fattura-toccata" class="flex flex-col gap-1.5 px-3 py-2 sm:flex-row sm:items-start sm:gap-3">
                                            <div class="min-w-0 flex-1 space-y-0.5">
                                                <p class="font-medium">
                                                    {{ f.fornitore }}, n. {{ f.numero_documento ?? '—' }}<template v-if="f.data_documento"> del {{ f.data_documento }}</template>, {{ f.totale_testo }}
                                                </p>
                                                <p v-if="f.caso === 'spostata'" class="text-[12px]">
                                                    È sulla gestione «{{ f.gestione_attuale }}», con le righe sulla voce «{{ f.voci.join('», «') }}»<template v-if="f.gestione_delle_voci"> di «{{ f.gestione_delle_voci }}»</template>.
                                                </p>
                                                <p v-else class="text-[12px]">
                                                    La riga sulla voce «{{ f.voci.join('», «') }}» ha perso il segno «Fuori preventivo», e la fattura non si mette più a rate.
                                                </p>
                                                <p class="text-[12px] text-amber-800 dark:text-amber-200">{{ f.correggibile ? f.proposta : f.motivo }}</p>
                                            </div>
                                            <div class="flex shrink-0 items-center gap-2">
                                                <Link :href="linkFattura(f.id)" class="flex h-8 items-center gap-1.5 rounded-lg px-3 font-medium text-amber-800 dark:text-amber-200 transition-colors hover:bg-amber-100 dark:hover:bg-amber-900/40">
                                                    Apri <ArrowRight class="w-3.5 h-3.5" />
                                                </Link>
                                                <button
                                                    v-if="f.correggibile"
                                                    type="button"
                                                    data-azione="riporta-come-era"
                                                    class="flex h-8 items-center rounded-lg border border-amber-300 dark:border-amber-700 bg-white dark:bg-slate-950 px-3 text-[12px] font-semibold text-amber-900 dark:text-amber-100 transition-colors hover:bg-amber-100 dark:hover:bg-amber-900/40 disabled:opacity-60"
                                                    :disabled="inCorrezione !== null"
                                                    @click="riportaComeEra(f.id)"
                                                >
                                                    Riporta com'era
                                                </button>
                                            </div>
                                        </li>
                                    </ul>
                                </div>
                            </div>
                        </div>

                        <div
                            v-if="mostraPonte && linkRegolazioni"
                            class="mb-3 flex items-center gap-3 rounded-xl border border-indigo-200 dark:border-indigo-900 bg-indigo-50/60 dark:bg-indigo-900/10 px-4 py-3"
                        >
                            <BookOpen class="w-4 h-4 text-indigo-600 dark:text-indigo-400 shrink-0" />
                            <p class="flex-1 text-sm text-indigo-900 dark:text-indigo-100 min-w-0">
                                <span class="font-semibold">{{ regolazioniImmediate }}</span>
                                {{ regolazioniImmediate === 1 ? 'regolazione immediata registrata' : 'regolazioni immediate registrate' }}
                                in questo esercizio. Non compaiono qui perché non generano una fattura: le trovi nel Libro Giornale.
                            </p>
                            <!-- Azione e chiusura come coppia: stessa altezza, stesso raggio,
                                 separate da un filo. Prima erano un testo e un'icona nuda,
                                 di peso visivo diverso. -->
                            <div class="flex shrink-0 items-center divide-x divide-indigo-200 dark:divide-indigo-900 rounded-lg border border-indigo-200 dark:border-indigo-900 bg-white/70 dark:bg-slate-950/40 overflow-hidden">
                                <Link
                                    :href="linkRegolazioni"
                                    class="flex h-8 items-center gap-1.5 px-3 text-sm font-medium text-indigo-700 dark:text-indigo-300 transition-colors hover:bg-indigo-50 dark:hover:bg-indigo-950/40"
                                >
                                    Apri
                                    <ArrowRight class="w-3.5 h-3.5" />
                                </Link>
                                <button
                                    type="button"
                                    class="flex h-8 w-8 items-center justify-center text-indigo-400 transition-colors hover:bg-indigo-50 dark:hover:bg-indigo-950/40 hover:text-indigo-700 dark:hover:text-indigo-300"
                                    title="Nascondi questo avviso (riapparirà tra sei mesi)"
                                    aria-label="Nascondi avviso"
                                    @click="nascondiPonte"
                                >
                                    <X class="w-4 h-4" />
                                </button>
                            </div>
                        </div>

 
                        <!-- Arrivati dalla riga delle spese personali del riepilogo: l'elenco è filtrato, e lo dice. Il filtro resta cambiando pagina o
                             ordine (lo rimanda il server con gli altri), e si toglie da qui. -->
                        <div v-if="filters.con_unita" class="mb-3 rounded-lg border border-sky-200 dark:border-sky-900 bg-sky-50 dark:bg-sky-900/20 p-3 text-[12.5px] text-sky-900 dark:text-sky-200 flex flex-wrap items-center justify-between gap-2" data-test="filtro-con-unita">
                            <span>Solo le fatture con una riga su un'unità, cioè le spese per singole unità, di tutti gli esercizi.</span>
                            <Link :href="hrefTutteLeFatture" class="font-semibold underline whitespace-nowrap">Tutte le fatture</Link>
                        </div>

                        <div>
                            <DataTable 
                                :columns="createColumns(props.condominio.id)"
                                :data="props.fatture.data"
                                :meta="props.fatture.meta || props.fatture" 
                                :condominio="props.condominio"
                            />
                        </div>

                    </MovimentiLayout>
                </section>
            </div>
        </div>

        <FattureGuide v-model:open="showGuide" />
    </GestionaleLayout>
</template>