<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Il prospetto «chiusura e apertura» (decisioni 1304 e 1314): le voci una accanto all'altra, il 31/12 dell'esercizio chiuso e il 01/01 del nuovo, con la
 * differenza; le righe che non tornano sono in giallo, con la frase e il collegamento. Sotto, i condòmini che non tornano, con «Mostra tutti» che non chiama
 * il server: i dati ci sono già. Avvisa, non ferma. Lo calcola `ProspettoChiusuraApertura` (PHP), la forma della prop è quella del suo docblock.
 *
 * Sta nella scheda «Controlli» del rendiconto e nella pagina «Approva». Con `stampa` (l'indirizzo del PDF del solo prospetto) accanto al badge c'è «Stampa»: apre il
 * foglio in una scheda nuova e non apre né chiude il prospetto.
 *
 * Coda 1116: con i condòmini, «Stampa» è un menu con le righe da stampare: solo chi non torna, tutti, solo chi deve, solo chi è a credito (`?righe=…`); i
 * totali del foglio restano di tutti. Una voce che stamperebbe zero righe non c'è; con una voce sola resta il pulsante di prima. La spunta è su ciò che si
 * vede: chi non torna, o tutti con «Mostra tutti» aperto. I numeri (`chi_deve`, `a_credito`) li conta il server con la regola della stampa.
 */
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Check, ChevronDown, Printer } from 'lucide-vue-next';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { euroConMeno } from '@/lib/gestionale/euroConMeno';
import { useCurrencyFormatter } from '@/composables/useCurrencyFormatter';

interface VoceDelProspetto {
    chiave: 'banca_cassa' | 'fondi' | 'fornitori' | 'condomini_debito' | 'condomini_credito' | 'condomini_netto';
    etichetta: string;
    /** I centesimi del 31/12, dal giornale dell'esercizio chiuso; null se non c'è da dire. */
    prima: number | null;
    /** I centesimi del 01/01, dalle registrazioni per data; null se il riporto è rinviato. */
    dopo: number | null;
    differenza: number | null;
    torna: boolean;
    frase: string | null;
    href: string | null;
    /** `fattura:{id}`: dove oggi «Aprila» porta a una fattura, la pagina che ospita il prospetto può aprirla in un cassetto (evento `apri-cassetto`). */
    cassetto?: string | null;
}
interface CondominoDelProspetto {
    anagrafica_id: number; nome: string; unita: string; approvato: number; portato: number | null; oggi: number; torna: boolean; causa: string | null;
    /** L'approvata con ciò che le scelte del clic spostano all'inquilino senza rate: la cifra con cui «Nel …» e «Oggi» si confrontano. */
    attesa?: number;
}
interface Prospetto {
    da: { id: number; nome: string; anno: string; al: string };
    a: { id: number; nome: string; anno: string; dal: string };
    portato: boolean;
    da_guardare: number;
    voci: VoceDelProspetto[];
    /** `chi_deve` e `a_credito` (Coda 1116): quante persone stampa ognuna delle due voci del menu «Stampa». */
    condomini: { totale: number; non_tornano: number; frase: string | null; righe: CondominoDelProspetto[]; chi_deve?: number; a_credito?: number } | null;
}

const props = defineProps<{ prospetto: Prospetto; stampa?: string | null }>();
const emit = defineEmits<{ (e: 'apri-cassetto', chiave: string): void }>();

const { euro: euroIntero } = useCurrencyFormatter();
/** Le cifre negative si scrivono «− € 78,00», mai «€ -78,00». */
const euro = (c: number) => euroConMeno(c, euroIntero);
const aperto = ref(true);
const tutti = ref(false);

const formatData = (iso: string) => { const [y, m, g] = iso.slice(0, 10).split('-'); return `${g}/${m}/${y}`; };
const dal31 = computed(() => formatData(props.prospetto.da.al));
const dal01 = computed(() => formatData(props.prospetto.a.dal));
const differenza = (v: VoceDelProspetto) => (v.differenza === null ? '—' : v.differenza === 0 ? euro(0) : `${v.differenza > 0 ? '+' : '−'} ${euroIntero(Math.abs(v.differenza))}`);
const cifra = (c: number | null) => (c === null ? '—' : euro(c));
const conCondomini = computed(() => props.prospetto.condomini);
const righe = computed(() => {
    const c = conCondomini.value;
    if (c === null) return [];

    return tutti.value ? c.righe : c.righe.filter((r) => !r.torna);
});
const vociConFrase = computed(() => props.prospetto.voci.filter((v) => v.frase));

/* ─── Coda 1116: «Stampa» con la scelta delle righe ─── */
type SceltaDelleRighe = 'non_tornano' | 'tutti' | 'chi_deve' | 'a_credito';
const hrefDellaStampa = (scelta: SceltaDelleRighe) => (scelta === 'tutti' ? props.stampa! : `${props.stampa}${props.stampa!.includes('?') ? '&' : '?'}righe=${scelta}`);
/** Le voci del menu che stampano almeno una riga, nell'ordine fisso; vuoto senza i condòmini. */
const vociDellaStampa = computed(() => {
    const c = conCondomini.value;
    if (!props.stampa || c === null) return [];
    const parte = (n: number) => `${n === 1 ? '1 riga' : `${n} righe`}${c.totale > 1 ? `, con i totali di tutti i ${c.totale}` : ''}`;
    const voci: { scelta: SceltaDelleRighe; nome: string; n: number; sotto: string }[] = [
        { scelta: 'non_tornano', nome: 'Solo chi non torna', n: c.non_tornano, sotto: parte(c.non_tornano) },
        { scelta: 'tutti', nome: 'Tutti i condòmini', n: c.totale, sotto: c.totale === 1 ? 'la riga' : `le ${c.totale} righe` },
        { scelta: 'chi_deve', nome: 'Solo chi deve', n: c.chi_deve ?? 0, sotto: parte(c.chi_deve ?? 0) },
        { scelta: 'a_credito', nome: 'Solo chi è a credito', n: c.a_credito ?? 0, sotto: parte(c.a_credito ?? 0) },
    ];

    return voci.filter((v) => v.n > 0).map((v) => ({ ...v, href: hrefDellaStampa(v.scelta) }));
});
/** Ciò che si vede sotto: chi non torna, o tutti con «Mostra tutti» aperto (o quando tornano tutti). */
const sceltaSulloSchermo = computed<SceltaDelleRighe>(() => (tutti.value || (conCondomini.value?.non_tornano ?? 0) === 0 ? 'tutti' : 'non_tornano'));
/** Il pulsante di prima, quando il menu avrebbe una voce sola: l'indirizzo di quella voce. */
const hrefDelPulsante = computed(() => (vociDellaStampa.value.length === 1 ? vociDellaStampa.value[0].href : props.stampa));
</script>

<template>
    <section class="rounded-md border bg-white dark:bg-slate-900 mb-6" data-test="prospetto-chiusura-apertura">
        <div class="flex items-center justify-between gap-2 px-4 py-3">
            <button type="button" class="flex min-w-0 flex-1 items-baseline text-left" :aria-expanded="aperto" data-test="prospetto-intestazione" @click="aperto = !aperto">
                <span class="flex items-center gap-1.5 text-sm font-semibold text-slate-800 dark:text-slate-200">
                    <ChevronDown class="h-3.5 w-3.5 shrink-0 transition-transform" :class="aperto ? '' : '-rotate-90'" /> Chiusura e apertura, una accanto all'altra
                </span>
            </button>
            <span class="flex shrink-0 items-center gap-2">
                <DropdownMenu v-if="stampa && vociDellaStampa.length > 1">
                    <DropdownMenuTrigger as-child>
                        <button type="button" data-test="prospetto-menu-stampa"
                            class="inline-flex h-[26px] items-center gap-1.5 rounded-lg border border-neutral-300 bg-white px-2.5 text-xs font-medium whitespace-nowrap text-neutral-900 transition-colors hover:bg-neutral-100 dark:border-neutral-700 dark:bg-neutral-950 dark:text-neutral-100 dark:hover:bg-neutral-900">
                            <Printer class="size-3.5 shrink-0" aria-hidden="true" />Stampa<ChevronDown class="size-3.5 shrink-0 opacity-60" aria-hidden="true" />
                        </button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end" class="w-72">
                        <DropdownMenuItem v-for="v in vociDellaStampa" :key="v.scelta" as-child>
                            <a :href="v.href" target="_blank" rel="noopener" class="items-start" :data-scelta="v.scelta"
                                :data-spunta="v.scelta === sceltaSulloSchermo ? '' : undefined" :aria-current="v.scelta === sceltaSulloSchermo ? 'true' : undefined">
                                <Check class="mt-0.5" :class="v.scelta === sceltaSulloSchermo ? '' : 'invisible'" aria-hidden="true" />
                                <span>{{ v.nome }}<span class="block text-xs text-slate-500 dark:text-slate-400">{{ v.sotto }}</span></span>
                            </a>
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
                <a v-else-if="stampa" :href="hrefDelPulsante ?? stampa" target="_blank" rel="noopener" data-test="prospetto-stampa"
                    class="inline-flex h-[26px] items-center gap-1.5 rounded-lg border border-neutral-300 bg-white px-2.5 text-xs font-medium whitespace-nowrap text-neutral-900 transition-colors hover:bg-neutral-100 dark:border-neutral-700 dark:bg-neutral-950 dark:text-neutral-100 dark:hover:bg-neutral-900">
                    <Printer class="size-3.5 shrink-0" aria-hidden="true" />Stampa
                </a>
                <span v-if="prospetto.da_guardare > 0" class="rounded-md border border-amber-200 bg-amber-50 px-2 py-0.5 text-xs font-semibold text-amber-800 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-300" data-test="prospetto-da-guardare">{{ prospetto.da_guardare }} da guardare</span>
                <span v-else class="rounded-md border border-emerald-200 bg-emerald-50 px-2 py-0.5 text-xs font-semibold text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300" data-test="prospetto-torna">Torna</span>
            </span>
        </div>

        <div v-if="aperto" class="space-y-3 border-t px-4 pb-4 pt-3">
            <p class="text-xs text-slate-600 dark:text-slate-400" data-test="prospetto-spiegazione">
                Il {{ dal31 }} letto dal {{ prospetto.da.anno }}, il {{ dal01 }} letto dal {{ prospetto.a.anno }}. Se un numero non torna, l'errore è in una registrazione datata in un anno e scritta nell'altro, o in un conguaglio. Non ferma.
            </p>

            <div class="overflow-x-auto">
                <div class="grid min-w-[30rem] grid-cols-[minmax(0,1fr)_7.5rem_7.5rem_7.5rem] gap-x-3 gap-y-1 text-[13px]" data-test="prospetto-tabella">
                    <span class="text-xs text-slate-500 dark:text-slate-400">Che cosa</span>
                    <span class="text-right text-xs tabular-nums text-slate-500 dark:text-slate-400">{{ dal31 }}</span>
                    <span class="text-right text-xs tabular-nums text-slate-500 dark:text-slate-400">{{ dal01 }}</span>
                    <span class="text-right text-xs text-slate-500 dark:text-slate-400">Differenza</span>
                    <template v-for="v in prospetto.voci" :key="v.chiave">
                        <span class="text-slate-800 dark:text-slate-200" :class="v.chiave === 'condomini_netto' ? 'font-semibold' : ''" :data-voce="v.chiave">{{ v.etichetta }}</span>
                        <span class="text-right tabular-nums text-slate-800 dark:text-slate-200" :class="v.chiave === 'condomini_netto' ? 'font-semibold' : ''">{{ cifra(v.prima) }}</span>
                        <span class="text-right tabular-nums text-slate-800 dark:text-slate-200" :class="v.chiave === 'condomini_netto' ? 'font-semibold' : ''">{{ cifra(v.dopo) }}</span>
                        <span class="text-right tabular-nums" :class="v.torna ? 'text-slate-500 dark:text-slate-400' : 'font-semibold text-amber-700 dark:text-amber-400'" :data-differenza="v.chiave">{{ differenza(v) }}</span>
                    </template>
                </div>
            </div>

            <p
                v-for="v in vociConFrase"
                :key="v.chiave"
                class="rounded-md border p-2 text-xs"
                :class="v.torna ? 'border-slate-200 bg-slate-50 text-slate-700 dark:border-slate-700 dark:bg-slate-900/40 dark:text-slate-300' : 'border-amber-200 bg-amber-50 text-amber-900 dark:border-amber-900 dark:bg-amber-950/30 dark:text-amber-200'"
                :data-frase="v.chiave"
            >
                <span class="font-semibold">{{ v.etichetta.split(',')[0] }}:</span> {{ v.frase }}
                <button v-if="v.cassetto" type="button" class="ml-1 cursor-pointer font-semibold underline" data-azione="apri-cassetto" @click="emit('apri-cassetto', v.cassetto)">Aprila</button>
                <Link v-else-if="v.href" :href="v.href" class="ml-1 font-semibold underline">Aprila</Link>
            </p>

            <template v-if="conCondomini">
                <p v-if="conCondomini.frase" class="text-xs text-slate-600 dark:text-slate-400" data-test="prospetto-frase-condomini">{{ conCondomini.frase }}</p>
                <p class="text-xs font-semibold text-slate-800 dark:text-slate-200" data-test="prospetto-conteggio">
                    <template v-if="conCondomini.non_tornano > 0">I condòmini che non tornano: {{ conCondomini.non_tornano }} su {{ conCondomini.totale }}</template>
                    <template v-else-if="conCondomini.totale === 1">Il condòmino torna</template>
                    <template v-else>Tutti i {{ conCondomini.totale }} condòmini tornano</template>
                </p>

                <div v-if="righe.length" class="overflow-x-auto">
                    <div class="grid min-w-[30rem] grid-cols-[minmax(0,1fr)_7.5rem_7.5rem_7.5rem] gap-x-3 gap-y-1 text-[13px]" data-test="prospetto-condomini">
                        <span class="text-xs text-slate-500 dark:text-slate-400">Persona</span>
                        <span class="text-right text-xs text-slate-500 dark:text-slate-400">Approvato</span>
                        <span class="text-right text-xs text-slate-500 dark:text-slate-400">Nel {{ prospetto.a.anno }}</span>
                        <span class="text-right text-xs text-slate-500 dark:text-slate-400">Oggi</span>
                        <template v-for="r in righe" :key="r.anagrafica_id">
                            <span class="text-slate-800 dark:text-slate-200" :data-condomino="r.anagrafica_id">{{ r.nome }}<template v-if="r.unita">, {{ r.unita }}</template></span>
                            <span class="text-right tabular-nums text-slate-800 dark:text-slate-200">{{ euro(r.approvato) }}</span>
                            <span class="text-right tabular-nums" :class="r.portato !== null && r.portato !== (r.attesa ?? r.approvato) ? 'font-semibold text-amber-700 dark:text-amber-400' : 'text-slate-800 dark:text-slate-200'">{{ cifra(r.portato) }}</span>
                            <span class="text-right tabular-nums" :class="r.oggi !== (r.attesa ?? r.approvato) ? 'font-semibold text-amber-700 dark:text-amber-400' : 'text-slate-800 dark:text-slate-200'">{{ euro(r.oggi) }}</span>
                            <span v-if="r.causa" class="col-span-4 -mt-0.5 mb-1 text-xs text-slate-500 dark:text-slate-400" :data-causa="r.anagrafica_id">{{ r.causa }}</span>
                        </template>
                    </div>
                </div>
                <!-- Coda 1102: la nota parla della colonna «Nel …», che c'è solo nella tabella dei condòmini: sta sotto quella, e solo quando si vede.
                     Non con la frase del server (riporto rinviato, anteprima che non si fa, rifiuto): lì la colonna è fatta di trattini, e la frase dice
                     già perché (scettico della tappa; il PDF fa lo stesso, `_prospetto_chiusura_apertura.blade.php`). -->
                <p v-if="righe.length && !conCondomini.frase" class="text-xs text-slate-500 dark:text-slate-400" data-test="prospetto-nota-colonna">
                    {{ prospetto.portato ? `La colonna «Nel ${prospetto.a.anno}» è ciò che il riporto ha scritto.` : `Prima del clic la colonna «Nel ${prospetto.a.anno}» è ciò che il riporto scriverà.` }}
                </p>
                <button v-if="conCondomini.totale > conCondomini.non_tornano" type="button" class="text-xs font-semibold underline underline-offset-2 text-slate-700 dark:text-slate-300" data-test="prospetto-mostra-tutti" @click="tutti = !tutti">
                    {{ tutti ? 'Mostra solo quelli che non tornano' : `Mostra tutti i ${conCondomini.totale} condòmini` }}
                </button>
            </template>

        </div>
    </section>
</template>
