<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Una gestione nella scheda «Conguaglio»: in testa il nome, la stagione o l'opera con il suo stato, e i totali; sotto, una riga per persona e unità, con le sole
 * colonne che hanno cifre. Una stagione in corso non ha il conguaglio: al suo posto la cifra a oggi, solo per sapere. Le somme arrivano dal server.
 * Sotto `lg` le colonne diventano righe con il loro nome, senza scorrere di lato.
 */
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { CalendarRange, FileText, Flag, Flame, Hammer, MoreHorizontal, ReceiptText, Scale } from 'lucide-vue-next';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import UltimoInvioDelFoglio from '@/components/gestionale/rendiconto/UltimoInvioDelFoglio.vue';
import FinestraChiudiILavori from '@/components/gestionale/gestioni/FinestraChiudiILavori.vue';
import { usePermission } from '@/composables/permissions';
import { useCurrencyFormatter } from '@/composables/useCurrencyFormatter';
import { colonneInCorso, giorniDellaRiga, versoDellaCifra, type Colonna, type GestioneDelConguaglio, type Riga } from '@/lib/gestionale/rendiconto/righeDelConguaglio';
import type { SenzaRate } from '@/lib/gestionale/rendiconto/inquilinoSenzaRate';

const props = defineProps<{
    nome: string; gestione?: GestioneDelConguaglio | null; righe: Riga[]; colonne: Colonna[]; condominioId: number; esercizioId: number;
    /** Con i filtri per persona, unità o verso: quante persone si vedono su quante. I totali della gestione allora non ci sono: non sono la somma delle righe. */
    persone?: { mostrate: number; tutte: number } | null;
}>();
const emit = defineEmits<{ cambia: [{ riga: SenzaRate; unita: string | null }] }>();

const { generatePath } = usePermission();
const { euro } = useCurrencyFormatter();
const base = { condominio: props.condominioId, esercizio: props.esercizioId };

const aOggi = computed(() => props.gestione?.stagione?.a_oggi ?? null);
const inCorso = computed(() => props.gestione?.in_corso ?? null);
/** «Chiudi i lavori» dalla scheda (Coda 1037): la stessa finestra dell'elenco delle gestioni, con le cifre prima del clic. */
const chiudiLavori = ref(false);
/** La frase della stagione finita comincia con il titolo, che qui è già accanto al nome; le stampe la dicono intera. */
const finita = computed(() => {
    const titolo = props.gestione?.stagione?.titolo;
    const frase = props.gestione?.opera_finita ?? '';

    return titolo && frase.startsWith(`${titolo}. `) ? frase.slice(titolo.length + 2) : frase;
});
/** Con le sole righe di alcune persone gli importi della frase restano quelli di tutta la gestione, e la scheda lo dice: accanto a un nome si leggerebbero come suoi. */
const diTutta = computed(() => (props.persone && `${inCorso.value?.frase ?? ''}${finita.value}`.includes('€') ? ' Le cifre di questa frase sono di tutta la gestione.' : ''));
/** Un'opera o una stagione in corso non ha conguaglio: le sue colonne sono la posizione e, per la stagione, la cifra a oggi. */
const senzaConguaglio = computed(() => inCorso.value !== null && props.righe.every((r) => r.conguaglio === 0 && r.a === 0 && r.personali === 0 && r.b === 0));
const colonne = computed<Colonna[]>(() => (senzaConguaglio.value ? colonneInCorso(props.righe) : props.colonne));
const NOMI = computed<Record<Colonna, string>>(() => ({
    a: 'Spese', personali: 'Personali non chieste', b: 'Quote dei piani', conguaglio: 'Conguaglio', posizione: aOggi.value ? 'Rate da pagare' : 'Posizione sulle rate', fuori: 'Fuori dalle rate', saldo: 'Saldo finale',
}));
/** Le colonne della griglia: la persona, una per cifra, il menu. */
const griglia = computed(() => `minmax(0,1.6fr) repeat(${colonne.value.length + (aOggi.value ? 3 : 0)}, minmax(0,1fr)) 2rem`);

const icona = computed(() => (props.gestione?.stagione ? (/riscald/iu.test(props.nome) ? Flame : CalendarRange) : props.gestione?.tipo === 'straordinaria' ? Hammer : Scale));
const coloreIcona = computed(() => (inCorso.value
    ? 'bg-amber-100/60 text-amber-700 border-amber-200/60 dark:bg-amber-900/30 dark:text-amber-300 dark:border-amber-800/50'
    : 'bg-blue-100/60 text-blue-700 border-blue-200/60 dark:bg-blue-900/30 dark:text-blue-300 dark:border-blue-800/50'));

/** I totali della testata: per una stagione in corso lo speso e le rate emesse a oggi; per le altre le spese e le quote dei piani. */
const fatti = computed<{ nome: string; cifra: string; accanto?: string }[]>(() => {
    const g = props.gestione;
    if (props.persone) return [];
    if (aOggi.value) {
        const chiesti = inCorso.value?.chiesti ?? null;
        return [{ nome: 'Spesi finora', cifra: euro(aOggi.value.speso) },
            { nome: 'Rate emesse', cifra: euro(aOggi.value.emesse), accanto: chiesti !== null && chiesti !== aOggi.value.emesse ? `su ${euro(chiesti)}` : undefined }];
    }
    if (!g?.totali || senzaConguaglio.value) return [];

    return [{ nome: 'Spese', cifra: euro(g.totali.a) }, { nome: 'Quote dei piani', cifra: euro(g.totali.b) }];
});

const CON_IL_VERSO: Colonna[] = ['conguaglio', 'posizione', 'fuori', 'saldo'];
const valore = (r: Riga, c: Colonna) => r[c];
const cifra = (r: Riga, c: Colonna) => {
    const v = valore(r, c);
    if (v === null) return 'non disponibile';
    if (v === 0) return c === 'conguaglio' || c === 'saldo' ? euro(0) : '—';
    return euro(CON_IL_VERSO.includes(c) ? Math.abs(v) : v);
};
/** La parola sotto la cifra, al posto del segno: «a credito» o «da versare». Sotto «Rate da pagare» solo il credito: il resto lo dice la colonna. */
const verso = (r: Riga, c: Colonna) => {
    if (!CON_IL_VERSO.includes(c)) return null;
    const v = versoDellaCifra(valore(r, c));
    return v === 'da versare' && c === 'posizione' && aOggi.value ? null : v;
};
const coloreVerso = (v: string | null) => (v === 'a credito' ? 'text-emerald-700 dark:text-emerald-400' : 'text-rose-700 dark:text-rose-400');
const spento = (r: Riga, c: Colonna) => valore(r, c) === 0 || valore(r, c) === null;

const hrefGestione = (id: number) => generatePath('gestionale/:condominio/esercizi/:esercizio/gestioni/:gestione/edit', { ...base, gestione: id });
const hrefEstratto = (id: number) => generatePath('gestionale/:condominio/anagrafiche/:anagrafica/estratto-conto', { condominio: props.condominioId, anagrafica: id });
const hrefFoglio = (id: number) => `${generatePath('gestionale/:condominio/esercizi/:esercizio/rendiconto/conguaglio/fogli', base)}/${id}`;
</script>

<template>
    <section class="rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 overflow-hidden" :style="{ '--colonne': griglia }">
        <header class="flex flex-wrap items-center gap-x-4 gap-y-3 px-4 py-3.5">
            <span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border" :class="coloreIcona"><component :is="icona" class="h-[18px] w-[18px]" /></span>
            <div class="min-w-0 flex-1 basis-60">
                <h3 class="flex flex-wrap items-center gap-x-2 gap-y-1 text-[15px] font-semibold text-slate-900 dark:text-white">{{ nome }}
                    <span v-if="gestione?.stagione" class="rounded-md px-2 py-0.5 text-[11px] font-medium" data-test="titolo-stagione"
                        :class="gestione.stagione.stato === 'in_corso' ? 'bg-amber-100 text-amber-900 dark:bg-amber-900/40 dark:text-amber-200' : 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300'">{{ gestione.stagione.titolo }}</span>
                    <span v-if="inCorso?.lavori_in_corso" class="rounded-md bg-amber-100 px-2 py-0.5 text-[11px] font-medium text-amber-900 dark:bg-amber-900/40 dark:text-amber-200" data-test="lavori-in-corso">Lavori in corso</span>
                    <span v-if="persone" class="text-[12px] font-normal text-slate-500 dark:text-slate-400" data-test="su-quante">{{ persone.mostrate }} di {{ persone.tutte }} {{ persone.tutte === 1 ? 'persona' : 'persone' }}</span>
                </h3>
                <p v-if="inCorso" class="mt-0.5 text-[12.5px] text-slate-600 dark:text-slate-400" data-test="in-corso">
                    <template v-if="aOggi">{{ aOggi.dove }} {{ aOggi.nota }}</template><template v-else>{{ inCorso.frase }}{{ diTutta }}</template>
                    <button v-if="inCorso.senza_data_fine" type="button" class="ml-1 inline-flex items-center gap-1 font-semibold text-slate-900 underline underline-offset-2 dark:text-slate-100"
                        data-test="chiudi-lavori" @click="chiudiLavori = true"><Flag class="h-3.5 w-3.5" />Chiudi i lavori</button>
                    <Link v-else-if="inCorso.sposta_data_fine" :href="hrefGestione(gestione!.id)" class="ml-1 font-semibold text-slate-900 underline underline-offset-2 dark:text-slate-100" data-test="sposta-data-fine">Apri la gestione</Link>
                </p>
                <p v-if="gestione?.opera_finita" class="mt-0.5 text-[12.5px] text-slate-600 dark:text-slate-400" data-test="opera-finita">{{ finita }}{{ inCorso ? '' : diTutta }}</p>
                <p v-if="!persone && !senzaConguaglio && gestione?.totali?.non_emesse" class="mt-0.5 text-[12.5px] text-slate-600 dark:text-slate-400" data-test="non-emesse">
                    I saldi non comprendono le rate non ancora emesse: {{ euro(gestione.totali.non_emesse) }}.</p>
            </div>
            <dl v-if="fatti.length" class="flex gap-6">
                <div v-for="f in fatti" :key="f.nome" class="lg:text-right">
                    <dt class="text-[11px] text-slate-500 dark:text-slate-400">{{ f.nome }}</dt>
                    <dd class="text-[15px] font-semibold tabular-nums text-slate-900 dark:text-white">{{ f.cifra }}<span v-if="f.accanto" class="ml-1 text-[11px] font-normal text-slate-500 dark:text-slate-400">{{ f.accanto }}</span></dd>
                </div>
            </dl>
        </header>
        <div v-if="gestione?.coperture?.length || gestione?.avvisi?.length" class="space-y-1 border-t border-slate-100 dark:border-slate-800 bg-slate-50/60 dark:bg-slate-800/30 px-4 py-2 text-[12px] text-slate-600 dark:text-slate-400">
            <p v-for="(c, i) in (gestione.coperture ?? [])" :key="`cop-${i}`" data-test="copertura">{{ c }}</p>
            <p v-for="(a, i) in (gestione.avvisi ?? [])" :key="`avv-${i}`" data-test="avviso">{{ a }}</p>
        </div>

        <div role="table" :aria-label="nome">
            <div role="row" class="sr-only border-t border-slate-200 px-4 py-2 text-[11px] text-slate-500 lg:not-sr-only lg:grid lg:items-end lg:gap-3 lg:border-t lg:px-4 lg:py-2 lg:[grid-template-columns:var(--colonne)] dark:border-slate-800 dark:text-slate-400">
                <span role="columnheader">Persona</span>
                <template v-if="aOggi">
                    <span role="columnheader" class="lg:text-right">Spese</span><span role="columnheader" class="lg:text-right">Rate emesse</span><span role="columnheader" class="lg:text-right">Al {{ aOggi.giorno }}</span>
                </template>
                <span v-for="c in colonne" :key="c" role="columnheader" class="lg:text-right">{{ NOMI[c] }}</span>
                <span role="columnheader"><span class="sr-only">Foglio ed estratto conto</span></span>
            </div>
            <div v-for="r in righe" :key="`${r.anagrafica_id}-${r.immobile_id}-${r.subtotale}`" class="border-t border-slate-100 px-4 py-2.5 dark:border-slate-800" :class="r.subtotale ? 'bg-slate-50 font-semibold dark:bg-slate-800/40' : ''">
                <div role="row" class="grid grid-cols-2 items-start gap-x-3 gap-y-2 text-[13px] lg:items-center lg:gap-y-0 lg:[grid-template-columns:var(--colonne)]" data-test="riga">
                    <div role="cell" class="min-w-0 text-slate-900 dark:text-slate-100" :class="r.subtotale ? 'col-span-2 lg:col-span-1' : ''">
                        {{ r.nome }}
                        <span class="block text-[11px] font-normal text-slate-500 dark:text-slate-400">{{ r.unita ?? '—' }}<template v-if="giorniDellaRiga(r) !== null"> · <span data-test="giorni">{{ giorniDellaRiga(r) }}</span></template></span>
                        <UltimoInvioDelFoglio v-if="!r.subtotale" :condominio-id="condominioId" :esercizio-id="esercizioId" :persona="r.anagrafica_id" />
                    </div>
                    <template v-if="aOggi">
                        <div role="cell" class="tabular-nums lg:text-right" :class="r.a_oggi?.spese ? 'text-slate-900 dark:text-slate-100' : 'text-slate-400 dark:text-slate-500'"><span class="block text-[11px] font-normal text-slate-500 lg:hidden dark:text-slate-400">Spese</span>{{ r.a_oggi?.spese ? euro(r.a_oggi.spese) : '—' }}</div>
                        <div role="cell" class="tabular-nums lg:text-right" :class="r.a_oggi?.emesse ? 'text-slate-900 dark:text-slate-100' : 'text-slate-400 dark:text-slate-500'"><span class="block text-[11px] font-normal text-slate-500 lg:hidden dark:text-slate-400">Rate emesse</span>{{ r.a_oggi?.emesse ? euro(r.a_oggi.emesse) : '—' }}</div>
                        <div role="cell" class="font-semibold tabular-nums lg:text-right" data-test="a-oggi">
                            <span class="block text-[11px] font-normal text-slate-500 lg:hidden dark:text-slate-400">Al {{ aOggi.giorno }}</span>
                            <template v-if="r.a_oggi && r.a_oggi.differenza !== null">{{ euro(Math.abs(r.a_oggi.differenza)) }}
                                <span v-if="versoDellaCifra(r.a_oggi.differenza)" class="block text-[11px] font-normal" :class="coloreVerso(versoDellaCifra(r.a_oggi.differenza))">{{ versoDellaCifra(r.a_oggi.differenza) }}</span>
                            </template>
                            <span v-else-if="r.a_oggi" class="text-[11px] font-normal text-slate-500 dark:text-slate-400">non c'è: l'unità ha cambiato titolare</span>
                            <template v-else>—</template>
                        </div>
                    </template>
                    <div v-for="c in colonne" :key="c" role="cell" class="tabular-nums lg:text-right" :class="[c === 'saldo' ? 'font-semibold' : '', spento(r, c) ? 'text-slate-400 dark:text-slate-500' : 'text-slate-900 dark:text-slate-100']" :data-colonna="c">
                        <span class="block text-[11px] font-normal text-slate-500 lg:hidden dark:text-slate-400">{{ NOMI[c] }}</span>{{ cifra(r, c) }}
                        <span v-if="verso(r, c)" class="block text-[11px] font-normal" :class="coloreVerso(verso(r, c))">{{ verso(r, c) }}</span>
                        <span v-if="c === 'saldo' && r.saldo !== null && r.non_emesse && r.non_emesse !== r.b_non_emesse" class="block text-[11px] font-normal text-slate-500 dark:text-slate-400" data-test="non-emesse-riga">più {{ euro(r.non_emesse) }} da emettere</span>
                        <span v-if="c === 'b' && r.b_non_emesse" class="block text-[11px] font-normal text-slate-500 dark:text-slate-400">{{ euro(r.b_non_emesse) }} da emettere</span>
                    </div>
                    <div role="cell" class="flex justify-end gap-1 max-lg:order-first max-lg:col-start-2 max-lg:row-start-1" :class="r.subtotale ? 'max-lg:hidden' : ''">
                        <DropdownMenu v-if="!r.subtotale">
                            <DropdownMenuTrigger as-child>
                                <Button variant="ghost" class="h-8 w-8 p-0" :aria-label="`Azioni per ${r.nome}`" data-test="azioni"><MoreHorizontal class="h-4 w-4" /></Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end">
                                <DropdownMenuLabel>Azioni</DropdownMenuLabel>
                                <DropdownMenuItem as-child>
                                    <a :href="hrefFoglio(r.anagrafica_id)" target="_blank" class="flex items-center gap-2" data-test="foglio"><FileText class="h-4 w-4" /> Il suo foglio, in PDF</a>
                                </DropdownMenuItem>
                                <DropdownMenuItem as-child>
                                    <Link :href="hrefEstratto(r.anagrafica_id)" class="flex items-center gap-2" data-test="estratto"><ReceiptText class="h-4 w-4" /> Il suo estratto conto</Link>
                                </DropdownMenuItem>
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </div>
                </div>
                <p v-if="r.anni?.length" class="mt-1 text-[11px] text-slate-500 dark:text-slate-400" data-test="anni">{{ r.anni.map((x) => `${x.nome} ${euro(x.importo)}`).join(' · ') }}</p>
                <div v-for="x in (r.senza_rate ?? [])" :key="`sr-${x.gestione_id}-${x.immobile_id}-${x.inquilino_id}`" class="mt-1.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-slate-600 dark:text-slate-400" data-test="senza-rate">
                    <span>{{ x.frase }}</span>
                    <button type="button" class="inline-flex h-7 items-center rounded-md border border-slate-200 bg-white px-2.5 text-xs font-medium text-slate-700 shadow-sm hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800"
                        data-test="cambia-senza-rate" @click="emit('cambia', { riga: x, unita: r.unita })">Cambia</button>
                    <span v-if="x.nota" class="text-slate-500 dark:text-slate-400">Perché: «{{ x.nota }}»</span>
                </div>
                <div v-if="r.non_disponibile || r.note.length" class="mt-1 space-y-0.5 text-[11.5px] text-slate-500 dark:text-slate-400" data-test="note">
                    <p v-if="r.non_disponibile" class="text-amber-800 dark:text-amber-300">Non disponibile: {{ r.non_disponibile }}</p>
                    <p v-for="(n, i) in r.note" :key="i">{{ n }}</p>
                </div>
            </div>
        </div>
        <FinestraChiudiILavori v-if="chiudiLavori && inCorso?.senza_data_fine" :open="true" :condominio-id="condominioId" :esercizio-id="esercizioId"
            :gestione-id="inCorso.gestione_id" :nome="nome" @update:open="chiudiLavori = $event" />
    </section>
</template>
