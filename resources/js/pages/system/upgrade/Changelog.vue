<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La pagina che chiude un aggiornamento, con la grafica delle assemblee: la barra con la versione e l'esito dei passi, il riquadro ambra dei
 * passi saltati («Riprova i passi saltati», «Apri il registro degli errori»), a parte la voce che dice che la versione tocca il database, e le
 * novità per tipo (prima ciò che cambia), con filtri, ricerca e righe che si aprono, senza riquadri che scorrono. Un testo scritto a gruppi
 * («Successioni: …. Ritenute: ….») si apre diviso, l'etichetta a sinistra e una frase per riga (`GruppiDellaNovita`); gli altri restano un
 * paragrafo. I passi saltati arrivano dal server (`esito_aggiornamento`, `null` se sono riusciti tutti).
 *
 * In alto, come le pagine delle impostazioni nella grafica nuova: «‹ Impostazioni» a sinistra, «Torna alla dashboard» e «Guida» nera, per ultima,
 * a destra; i pulsanti piccoli, da 30 px.
 */
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import NotaDiLicenza from '@/components/NotaDiLicenza.vue';
import { trans } from 'laravel-vue-i18n';
import AggiornamentoGuide from '@/components/guides/AggiornamentoGuide.vue';
import { PULSANTE_CHIARO, PULSANTE_NERO } from '@/components/impostazioni/caselle/classi';
import { gruppiDelTesto, leggiNovita, senzaAccenti, type TipoNovita } from '@/lib/novita';
import GruppiDellaNovita from '@/components/aggiornamento/GruppiDellaNovita.vue';
import { ArrowRight, BookOpen, ChevronDown, ChevronLeft, ChevronUp, Loader2, TriangleAlert } from 'lucide-vue-next';

interface PassoSaltato {
    chiave: string;
    nome: string;
    conseguenza: string;
}

const props = defineProps<{
    log: { version: string; date: string; features: string[] };
    esito_aggiornamento?: { saltati: PassoSaltato[]; migrazioni_applicate: number | null; fatto_il: string | null } | null;
}>();

const saltati = computed<PassoSaltato[]>(() => props.esito_aggiornamento?.saltati ?? []);
const saltato = (chiave: string) => saltati.value.some((p) => p.chiave === chiave);
const guidaAperta = ref(false);
const riprovando = ref(false);

const NUMERI = ['', 'Un passo', 'Due passi', 'Tre passi'];

const titoloSaltati = computed(() => {
    const n = saltati.value.length;
    // Il nome del passo dentro la frase: la prima lettera minuscola («ruoli e permessi», «classificazione ATECO»).
    const nomi = saltati.value.map((p) => p.nome.charAt(0).toLowerCase() + p.nome.slice(1)).join(', ');
    return n === 1 ? `Un passo non è riuscito: ${nomi}` : `${NUMERI[n] ?? `${n} passi`} non sono riusciti: ${nomi}`;
});

const migrazioni = computed(() => props.esito_aggiornamento?.migrazioni_applicate ?? null);

/** I tre passi, in una riga sola sotto la versione. */
const passi = computed(() => [
    {
        chiave: 'database',
        testo: migrazioni.value === null ? 'database aggiornato' : migrazioni.value === 1 ? 'database: 1 modifica applicata' : `database: ${migrazioni.value} modifiche applicate`,
        ok: true,
    },
    { chiave: 'ruoli_e_permessi', testo: saltato('ruoli_e_permessi') ? 'ruoli e permessi: Saltato' : 'ruoli e permessi', ok: !saltato('ruoli_e_permessi') },
    {
        chiave: 'elenchi',
        testo: saltato('comuni') || saltato('ateco') ? 'comuni e codici ATECO: Saltati' : 'comuni e codici ATECO',
        ok: !(saltato('comuni') || saltato('ateco')),
    },
]);

function riprova() {
    riprovando.value = true;
    router.post(route('system.upgrade.run'), { riprova_saltati: true }, { preserveScroll: true, onFinish: () => (riprovando.value = false) });
}

// Le novità: la voce del database a parte; le altre filtrate per tipo o cercate, le prime otto finché non si chiede il resto.
const PRIME = 8;
const BADGE: Record<TipoNovita, { nome: string; classi: string }> = {
    database: { nome: 'Database', classi: 'border-slate-200 bg-slate-50 text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300' },
    cambia: { nome: 'Cambia', classi: 'border-amber-200 bg-amber-50 text-amber-700 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-300' },
    nuovo: { nome: 'Nuovo', classi: 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300' },
    corretto: { nome: 'Corretto', classi: 'border-slate-200 bg-slate-50 text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300' },
    altro: { nome: 'Nota', classi: 'border-slate-200 bg-white text-slate-500 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-400' },
};

const tutte = computed(() => leggiNovita(props.log.features));
const database = computed(() => tutte.value.find((v) => v.tipo === 'database') ?? null);
const voci = computed(() => tutte.value.filter((v) => v !== database.value));
/** I testi scritti a gruppi, divisi una volta sola; `null` per un testo che resta un paragrafo. */
const gruppi = computed(() => new Map(tutte.value.map((v) => [v.id, gruppiDelTesto(v.testo)])));
const filtri = computed(() => [
    { valore: 'tutte', testo: 'Tutte' },
    ...(['cambia', 'nuovo', 'corretto'] as const)
        .map((t) => ({ valore: t, testo: `${BADGE[t].nome} ${voci.value.filter((v) => v.tipo === t).length}`, n: voci.value.filter((v) => v.tipo === t).length }))
        .filter((f) => f.n > 0),
]);

const filtro = ref<string>('tutte');
const cerca = ref('');
const mostraTutte = ref(false);
const aperte = ref<number[]>([]);
const databaseAperto = ref(false);

const trovate = computed(() => {
    const parola = senzaAccenti(cerca.value.trim());

    return voci.value.filter((v) => (filtro.value === 'tutte' || v.tipo === filtro.value) && (parola === '' || senzaAccenti(`${v.titolo} ${v.testo}`).includes(parola)));
});
const accorciato = computed(() => filtro.value === 'tutte' && cerca.value.trim() === '' && !mostraTutte.value && trovate.value.length > PRIME);
const viste = computed(() => (accorciato.value ? trovate.value.slice(0, PRIME) : trovate.value));

function apri(id: number) {
    aperte.value = aperte.value.includes(id) ? aperte.value.filter((x) => x !== id) : [...aperte.value, id];
}
</script>

<template>
    <Head title="Aggiornamento fatto" />

    <div class="min-h-screen bg-slate-50 px-4 py-6 text-slate-900 dark:bg-slate-950 dark:text-slate-100">
        <div class="mx-auto w-full max-w-4xl">
            <div class="mb-3.5 flex flex-wrap items-center justify-between gap-2">
                <Link href="/impostazioni" data-azione="impostazioni" :class="PULSANTE_CHIARO">
                    <ChevronLeft class="size-3.5 shrink-0" aria-hidden="true" />
                    <span>{{ trans('impostazioni.label.settings') }}</span>
                </Link>
                <div class="flex items-center gap-2">
                    <Link :href="route('admin.dashboard')" data-azione="dashboard" :class="PULSANTE_CHIARO">
                        Torna alla dashboard <ArrowRight class="size-3.5 shrink-0" aria-hidden="true" />
                    </Link>
                    <button type="button" data-azione="guida" :class="PULSANTE_NERO" @click="guidaAperta = true">
                        <BookOpen class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>Guida</span>
                    </button>
                </div>
            </div>

            <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
                <div class="px-5 py-4" data-testid="barra-esito">
                    <div class="flex flex-wrap items-center gap-2.5">
                        <p class="text-[15px] font-bold">Aggiornato alla {{ log.version }}</p>
                        <span class="rounded-md border px-2 text-xs leading-5"
                            :class="saltati.length ? BADGE.cambia.classi : BADGE.nuovo.classi">{{ saltati.length === 0 ? 'Nessun errore' : saltati.length === 1 ? '1 passo saltato' : `${saltati.length} passi saltati` }}</span>
                    </div>
                    <p class="mt-0.5 text-[12.5px] text-slate-500 dark:text-slate-400">
                        Il {{ log.date }}<template v-for="p in passi" :key="p.chiave"> · <span :data-testid="'passo-' + p.chiave" :class="p.ok ? '' : 'font-semibold text-amber-700 dark:text-amber-400'">{{ p.testo }}</span></template>
                    </p>
                </div>

                <div class="space-y-3.5 border-t border-slate-100 bg-slate-50 px-3 py-3.5 sm:px-5 sm:py-4 dark:border-slate-800 dark:bg-slate-950/40">
                    <!-- I passi saltati: il programma funziona, ma qualcosa manca finché non riescono. -->
                    <div
                        v-if="saltati.length"
                        class="flex items-start gap-2.5 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-[13px] text-amber-900 dark:border-amber-900 dark:bg-amber-950/30 dark:text-amber-200"
                        data-testid="passi-saltati"
                    >
                        <TriangleAlert class="mt-0.5 h-4 w-4 shrink-0" />
                        <div class="min-w-0">
                            <p class="font-semibold">{{ titoloSaltati }}</p>
                            <ul class="mt-0.5 space-y-0.5">
                                <li v-for="p in saltati" :key="p.chiave">Il programma funziona, ma {{ p.conseguenza }}.</li>
                            </ul>
                            <div class="mt-2.5 flex flex-wrap gap-2">
                                <button type="button" :class="PULSANTE_NERO" :disabled="riprovando" data-testid="riprova-saltati" @click="riprova">
                                    <Loader2 v-if="riprovando" class="size-3.5 shrink-0 animate-spin" aria-hidden="true" />
                                    Riprova i passi saltati
                                </button>
                                <Link :href="route('logs.index', { scheda: 'errori' })" :class="PULSANTE_CHIARO" data-testid="registro-errori">Apri il registro degli errori</Link>
                            </div>
                        </div>
                    </div>

                    <div v-if="database" class="rounded-xl border border-dashed border-slate-300 bg-white px-4 py-3 dark:border-slate-700 dark:bg-slate-900" data-testid="avviso-database">
                        <div class="flex flex-wrap items-center justify-between gap-2.5">
                            <div class="min-w-0 basis-full sm:flex-1 sm:basis-0">
                                <div class="flex flex-wrap items-center gap-2.5">
                                    <p class="text-[13.5px] font-semibold">Questa versione cambia il database</p>
                                    <span class="rounded-md border px-2 text-xs leading-5" :class="BADGE.database.classi">Già fatto</span>
                                </div>
                                <p class="mt-0.5 text-[12.5px] text-slate-500 dark:text-slate-400">{{ database.titolo }}. Non devi fare niente.</p>
                            </div>
                            <button v-if="database.testo" type="button" :class="PULSANTE_CHIARO" :aria-expanded="databaseAperto"
                                data-testid="database-dettagli" @click="databaseAperto = !databaseAperto">{{ databaseAperto ? 'Chiudi' : 'Dettagli' }}</button>
                        </div>
                        <template v-if="databaseAperto">
                            <GruppiDellaNovita v-if="gruppi.get(database.id)" :gruppi="gruppi.get(database.id)!" class="mt-2.5" />
                            <p v-else class="mt-2 text-[12.5px] leading-relaxed text-slate-600 dark:text-slate-300">{{ database.testo }}</p>
                        </template>
                    </div>

                    <div class="rounded-xl border border-slate-200 bg-white px-4 pt-3.5 pb-1 dark:border-slate-800 dark:bg-slate-900">
                        <div class="flex flex-wrap items-center gap-2.5">
                            <h2 class="text-sm font-bold">Novità di questa versione</h2>
                            <span class="rounded-md border px-2 text-xs leading-5" :class="BADGE.database.classi">{{ voci.length === 1 ? '1 voce' : `${voci.length} voci` }}</span>
                        </div>
                        <p class="mt-0.5 text-[12.5px] text-slate-500 dark:text-slate-400">Prima ciò che cambia nel tuo lavoro. Premi una riga per leggerla.</p>

                        <div class="my-2.5 flex flex-wrap items-center gap-1.5">
                            <button v-for="f in filtri" :key="f.valore" type="button" :data-testid="'filtro-' + f.valore" :aria-pressed="filtro === f.valore"
                                class="h-7 rounded-md border px-2.5 text-xs font-medium"
                                :class="filtro === f.valore ? 'border-neutral-950 bg-neutral-950 text-white dark:border-white dark:bg-white dark:text-neutral-950' : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300'"
                                @click="filtro = f.valore">{{ f.testo }}</button>
                            <input v-model="cerca" type="search" aria-label="Cerca nelle novità" placeholder="Cerca una parola" data-testid="cerca-novita"
                                class="h-7 w-full rounded-md border border-slate-200 bg-white px-2.5 text-xs placeholder:text-slate-500 sm:ml-auto sm:w-48 dark:border-slate-700 dark:bg-slate-900" />
                        </div>

                        <div class="hidden grid-cols-[96px_1fr_24px] gap-x-2.5 pb-1.5 text-xs text-slate-500 sm:grid dark:text-slate-400">
                            <span>Tipo</span><span>Che cosa</span><span></span>
                        </div>
                        <ul>
                            <li v-for="v in viste" :key="v.id" class="border-t border-slate-100 dark:border-slate-800" data-testid="voce">
                                <button type="button" class="grid w-full grid-cols-[1fr_24px] items-center gap-x-2.5 gap-y-1 py-2 text-left sm:grid-cols-[96px_1fr_24px]"
                                    :aria-expanded="aperte.includes(v.id)" :disabled="!v.testo" @click="apri(v.id)">
                                    <span class="col-span-2 sm:col-span-1"><span class="rounded-md border px-2 py-0.5 text-xs" :class="BADGE[v.tipo].classi">{{ BADGE[v.tipo].nome }}</span></span>
                                    <span class="text-[13px]" :class="aperte.includes(v.id) ? 'font-semibold' : ''" data-testid="voce-titolo">{{ v.titolo }}</span>
                                    <component :is="aperte.includes(v.id) ? ChevronUp : ChevronDown" v-if="v.testo" class="h-4 w-4 justify-self-end text-slate-400" />
                                </button>
                                <template v-if="aperte.includes(v.id)">
                                    <GruppiDellaNovita v-if="gruppi.get(v.id)" :gruppi="gruppi.get(v.id)!" class="mb-2.5" />
                                    <p v-else class="pb-2.5 text-[12.5px] leading-relaxed text-slate-600 sm:pl-[106px] dark:text-slate-300">{{ v.testo }}</p>
                                </template>
                            </li>
                        </ul>
                        <p v-if="viste.length === 0" class="border-t border-slate-100 py-4 text-center text-[12.5px] text-slate-500 dark:border-slate-800">Nessuna voce con questa parola.</p>
                    </div>
                </div>

                <div v-if="voci.length > PRIME" class="flex items-center justify-between gap-2 border-t border-slate-200 px-5 py-3 dark:border-slate-800">
                    <span class="text-xs text-slate-500 dark:text-slate-400">{{ viste.length }} voci su {{ voci.length }}</span>
                    <button v-if="accorciato || mostraTutte" type="button" :class="PULSANTE_CHIARO" data-testid="mostra-tutte"
                        @click="mostraTutte = !mostraTutte">{{ mostraTutte ? 'Mostra solo le prime' : 'Mostra tutte' }}</button>
                </div>
            </div>

            <!-- La nota di licenza sotto il riquadro, piccola, come un piè di pagina. -->
            <NotaDiLicenza class="mt-4" />
        </div>
    </div>

    <AggiornamentoGuide v-model:open="guidaAperta" />
</template>
