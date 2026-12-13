<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Il cassetto di «Approva il …» (1.13.0-beta.3, tappa 5, ritocchi): un cassetto a destra, come le guide, per guardare e tornare senza uscire dalla pagina.
 *
 * - **Una pila:** un cassetto ne apre un altro dentro di sé (le fatture di una voce → una fattura; «Chi sono» → l'estratto conto) e in alto c'è «‹ Torna a …».
 * - **Tre viste le sa la pagina** e non le chiede al server: l'elenco di «Chi sono», «Il verbale» (i dati della versione e l'anteprima del documento) e
 *   l'elenco intero delle registrazioni dopo l'approvazione («e altre N» del passo «La delibera»).
 * - **Le altre arrivano dalla prop `cassetto`**, nella forma del contratto con il server: controlli, fatture da pagare, sforo, fatture di una voce, fattura,
 *   registrazione, estratto conto. Un cassetto che il server rifiuta arriva `null` e dice che non si apre.
 * - In fondo, il collegamento alla pagina vera con la freccia ↗: è l'unico che esce dalla pagina.
 *
 * Il cassetto non scrive niente: legge e rimanda.
 */
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { ChevronLeft, FileText, Download, LoaderCircle, ArrowRight, ArrowUpRight } from 'lucide-vue-next';
import { PULSANTE_DELLA_RIGA } from '@/components/gestionale/esercizi/approvazione/pulsanteDellaRiga';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { euroConMeno } from '@/lib/gestionale/euroConMeno';
import { euro as euroIntero } from '@/lib/gestionale/fatture/fatturaRettificata';
import { giornoItaliano } from '@/lib/giorno';
import RigheDelleRegistrazioni from '@/components/gestionale/esercizi/approvazione/RigheDelleRegistrazioni.vue';
import { quanteRegistrazioni, registrazioniDopoLAssemblea, tornaA, type Cassetto, type ChiHaRateNonPagate, type Delibera, type VoceDellaPila } from '@/lib/gestionale/esercizi/approvazione';

const props = defineProps<{
    open: boolean;
    /** I cassetti aperti, quello che si vede è l'ultimo. */
    pila: VoceDellaPila[];
    /** Ciò che il server ha mandato per quello in cima: `undefined` mentre arriva, `null` se non si apre. */
    cassetto?: Cassetto | null;
    /** Il cassetto sotto quello in cima, già arrivato: serve per scrivere «Torna a …». */
    sotto?: Cassetto | null;
    chi: ChiHaRateNonPagate[];
    anno: string;
    delibera?: Delibera;
}>();
const emit = defineEmits<{ (e: 'update:open', aperto: boolean): void; (e: 'apri', chiave: string, titolo: string): void; (e: 'indietro'): void }>();

const euro = (c: number) => euroConMeno(c, euroIntero);
const PULSANTE_CHIARO = 'inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg border border-neutral-300 bg-card px-2.5 text-xs font-semibold whitespace-nowrap text-foreground shadow-2xs transition-colors hover:bg-muted/70 dark:border-border';
const BADGE = 'inline-flex items-center whitespace-nowrap rounded-md px-1.5 py-px text-xs font-medium';
const VERDE = 'bg-emerald-50 text-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300';
const AMBRA = 'bg-amber-50 text-amber-800 dark:bg-amber-950/50 dark:text-amber-300';
const ROSA = 'bg-rose-50 text-rose-800 dark:bg-rose-950/50 dark:text-rose-300';
const GRIGIO = 'bg-muted text-muted-foreground';
const NOTA = 'rounded-lg bg-muted/60 px-2.5 py-2 text-xs leading-snug text-foreground';
const AVVISO = 'rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-xs leading-snug text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200';
const TITOLETTO = 'text-xs font-semibold text-slate-500 dark:text-slate-400';

const chiave = computed(() => props.pila[props.pila.length - 1]?.chiave ?? '');
/** L'anteprima solo per un PDF o un'immagine: un `.p7m` o un `.docx` nell'`iframe` si scaricherebbe appena si apre il cassetto. */
const verbaleSiVede = computed(() => {
    const v = props.delibera?.versione;
    const mime = (v?.verbale_mime ?? '').toLowerCase();

    return !!v?.verbale_href && (mime === 'application/pdf' || mime.startsWith('image/'));
});
const vista = computed<'chi' | 'verbale' | 'registrazioni' | 'server'>(() => (chiave.value === 'chi' || chiave.value === 'verbale' || chiave.value === 'registrazioni' ? chiave.value : 'server'));
/** Quante registrazioni dopo l'approvazione non stanno nell'elenco (il server ne manda le prime 50). */
const quanteDopo = computed(() => (props.delibera ? quanteRegistrazioni(props.delibera.confronto.scritture, props.delibera.confronto.scritture_quante) : null));
const registrazioniFuori = computed(() => (quanteDopo.value && props.delibera
    ? Math.max(0, quanteDopo.value.nuova + quanteDopo.value.cambiata + quanteDopo.value.tolta - props.delibera.confronto.scritture.length) : 0));
const ritorno = computed(() => (props.pila.length > 1 ? tornaA(props.pila[props.pila.length - 2], props.sotto) : null));
const apri = (c: string, titolo: string) => emit('apri', c, titolo);

const totaleChi = computed(() => props.chi.reduce((somma, p) => somma + p.totale, 0));
const nomeUnita = (p: ChiHaRateNonPagate) => (p.unita.length ? `${p.nome}, ${p.unita.join(' e ')}` : p.nome);

const titolo = computed(() => {
    if (vista.value === 'chi') return `Chi ha rate non pagate del ${props.anno}`;
    if (vista.value === 'verbale') return props.delibera?.versione.verbale ? `Il verbale ${props.delibera.versione.verbale}` : 'Il verbale';
    if (vista.value === 'registrazioni') return 'Le registrazioni dopo l\'approvazione';

    return props.cassetto?.titolo ?? props.pila[props.pila.length - 1]?.titolo ?? '';
});
const sottotitolo = computed(() => {
    if (vista.value === 'chi') return `${props.chi.length === 1 ? '1 persona' : `${props.chi.length} persone`}, ${euro(totaleChi.value)}`;
    if (vista.value === 'verbale') return props.delibera ? `Assemblea del ${giornoItaliano(props.delibera.versione.data)}` : '';
    if (vista.value === 'registrazioni') return props.delibera && quanteDopo.value ? registrazioniDopoLAssemblea(quanteDopo.value, giornoItaliano(props.delibera.versione.data)) : '';

    return props.cassetto?.sotto ?? '';
});

const ESITI_DEL_CONTROLLO: Record<string, { testo: string; classi: string }> = {
    quadra: { testo: 'Torna', classi: VERDE }, non_quadra: { testo: 'Non torna', classi: ROSA }, segnalazione: { testo: 'Da leggere', classi: AMBRA },
    per_sapere: { testo: 'Per sapere', classi: GRIGIO }, non_calcolato: { testo: 'Non calcolato', classi: GRIGIO },
};
const esito = (e: string) => ESITI_DEL_CONTROLLO[e] ?? { testo: e, classi: GRIGIO };

const MESI = ['G', 'F', 'M', 'A', 'M', 'G', 'L', 'A', 'S', 'O', 'N', 'D'];
/** Un mese del tratteggio giallo: c'era una fattura l'anno prima e quest'anno no. */
const manca = (anni: Array<{ mesi: number[] }>, i: number, m: number) => i > 0 && (anni[i - 1].mesi[m] ?? 0) > 0 && (anni[i].mesi[m] ?? 0) === 0;
const ultimaDellElenco = computed(() => (props.cassetto?.tipo === 'fatture_voce' ? props.cassetto.anni[props.cassetto.anni.length - 1]?.anno : ''));

const ESITO_DEL_RIPARTO: Record<string, { testo: string; classi: string }> = {
    si: { testo: 'Approvato', classi: VERDE }, no: { testo: 'Non approvato', classi: AMBRA }, non_detto: { testo: 'Il verbale non lo dice', classi: AMBRA },
};

/** L'etichetta del collegamento in fondo, per il cassetto che si vede. */
const collegamentoInFondo = computed<{ testo: string; href: string } | null>(() => {
    const c = props.cassetto;
    if (vista.value !== 'server' || !c || !c.href) return null;
    const testo = { controlli: 'Apri la scheda dei controlli', fatture_da_pagare: 'Apri l\'elenco delle fatture', fatture_voce: 'Apri l\'elenco delle fatture', sforo: 'Apri il riepilogo del rendiconto',
        fattura: 'Apri la fattura', scrittura: (c.tipo === 'scrittura' && c.apri) || 'Apri la registrazione', estratto: 'Apri l\'estratto conto intero' }[c.tipo];

    return { testo, href: c.href };
});
</script>

<template>
    <Sheet :open="open" @update:open="emit('update:open', $event)">
        <SheetContent side="right" class="flex w-full flex-col gap-0 overflow-y-auto sm:max-w-xl" data-testid="cassetto-dell-approvazione" :data-vista="vista === 'server' ? (cassetto?.tipo ?? 'in-arrivo') : vista">
            <SheetHeader class="border-b pb-3">
                <button v-if="ritorno" type="button" class="mb-1.5 inline-flex w-fit cursor-pointer items-center gap-1 text-xs font-medium text-foreground underline underline-offset-2 hover:text-muted-foreground" data-azione="torna-indietro" @click="emit('indietro')">
                    <ChevronLeft class="size-3.5 shrink-0" aria-hidden="true" />{{ ritorno }}
                </button>
                <SheetTitle data-testid="titolo-del-cassetto">{{ titolo }}</SheetTitle>
                <SheetDescription data-testid="sottotitolo-del-cassetto">{{ sottotitolo }}</SheetDescription>
            </SheetHeader>

            <div class="grid flex-1 content-start gap-3 p-4" data-testid="corpo-del-cassetto">
                <!-- «Chi sono» (la pagina lo sa già) -->
                <template v-if="vista === 'chi'">
                    <ul class="grid gap-2.5" data-testid="cassetto-chi-sono">
                        <li v-for="p in chi" :key="p.anagrafica_id" class="min-w-0 rounded-lg border border-border bg-card p-3" :data-persona="p.anagrafica_id">
                            <div class="flex flex-wrap items-start justify-between gap-x-3 gap-y-1">
                                <p class="min-w-0 text-[13px] font-semibold break-words text-foreground">{{ nomeUnita(p) }}</p>
                                <button v-if="p.estratto" type="button" :class="PULSANTE_DELLA_RIGA" data-azione="estratto-conto" @click="apri(p.estratto, `${p.nome}, estratto conto`)">Estratto conto<ArrowRight class="size-3 shrink-0" aria-hidden="true" /></button>
                                <Link v-else :href="p.href" prefetch :class="PULSANTE_DELLA_RIGA" data-azione="estratto-conto">Estratto conto<ArrowUpRight class="size-3 shrink-0" aria-hidden="true" /></Link>
                            </div>
                            <ul class="mt-1.5 grid gap-1 text-xs leading-snug text-foreground tabular-nums">
                                <li v-for="(r, i) in p.rate" :key="i" class="flex items-baseline justify-between gap-3" data-testid="rata-non-pagata">
                                    <span class="min-w-0 break-words text-muted-foreground">{{ r.gestione }}, rata {{ r.numero }}<template v-if="r.scadenza">, scade il {{ giornoItaliano(r.scadenza) }}</template></span>
                                    <span class="shrink-0">{{ euro(r.residuo) }}</span>
                                </li>
                            </ul>
                            <p class="mt-1.5 flex items-baseline justify-between gap-3 border-t border-border pt-1.5 text-xs font-semibold text-foreground tabular-nums">
                                <span>Totale</span><span data-testid="totale-della-persona">{{ euro(p.totale) }}</span>
                            </p>
                        </li>
                    </ul>
                </template>

                <!-- Le registrazioni dopo l'approvazione, tutte (la pagina le sa già) -->
                <template v-else-if="vista === 'registrazioni' && delibera">
                    <RigheDelleRegistrazioni :righe="delibera.confronto.scritture" @apri="apri" />
                    <p v-if="registrazioniFuori > 0" :class="NOTA" data-testid="registrazioni-fuori">Qui le prime {{ delibera.confronto.scritture.length }}: le altre {{ registrazioniFuori }} le trovi nel giornale.</p>
                </template>

                <!-- «Il verbale»: i dati della versione e il documento -->
                <template v-else-if="vista === 'verbale' && delibera">
                    <table class="w-full text-xs" data-testid="dati-del-verbale">
                        <tbody>
                            <tr class="border-b border-border"><td class="w-32 py-1.5 pr-2 text-muted-foreground">L'esito</td><td class="py-1.5"><span :class="[BADGE, VERDE]">Approvato</span></td></tr>
                            <tr class="border-b border-border"><td class="py-1.5 pr-2 text-muted-foreground">La versione</td>
                                <td class="py-1.5">Versione {{ delibera.versione.numero }}<template v-if="delibera.versione.presentata_il">, presentata il {{ giornoItaliano(delibera.versione.presentata_il) }}</template></td></tr>
                            <tr><td class="py-1.5 pr-2 text-muted-foreground">Il riparto</td><td class="py-1.5"><span :class="[BADGE, (ESITO_DEL_RIPARTO[delibera.riparto.esito] ?? ESITO_DEL_RIPARTO.non_detto).classi]">{{ (ESITO_DEL_RIPARTO[delibera.riparto.esito] ?? ESITO_DEL_RIPARTO.non_detto).testo }}</span></td></tr>
                        </tbody>
                    </table>
                    <iframe v-if="verbaleSiVede" :src="delibera.versione.verbale_href" title="Anteprima del verbale" class="h-80 w-full rounded-lg border border-border bg-muted/40" data-testid="anteprima-del-verbale" />
                    <p v-if="delibera.versione.verbale_href && !verbaleSiVede && delibera.versione.verbale_nome" class="text-xs break-words text-muted-foreground" data-testid="nome-del-verbale">Il documento è «{{ delibera.versione.verbale_nome }}»: non si guarda qui, si scarica.</p>
                    <div class="flex flex-wrap gap-2">
                        <a v-if="delibera.versione.verbale_href" :href="delibera.versione.verbale_href" :download="delibera.versione.verbale_nome ?? ''" :class="PULSANTE_CHIARO" data-azione="scarica-verbale"><Download class="size-3.5 shrink-0" aria-hidden="true" />Scarica il verbale</a>
                        <a v-if="delibera.versione.pdf_href" :href="delibera.versione.pdf_href" target="_blank" rel="noopener" :class="PULSANTE_CHIARO" data-azione="rendiconto-approvato"><FileText class="size-3.5 shrink-0" aria-hidden="true" />Il rendiconto approvato</a>
                    </div>
                    <p v-if="!delibera.versione.verbale_href" :class="NOTA" data-testid="verbale-non-allegato">Il verbale non è allegato. Lo alleghi dalla Sintesi del rendiconto.</p>
                </template>

                <!-- Quelli del server -->
                <template v-else>
                    <p v-if="cassetto === undefined" class="flex items-center gap-2 text-xs text-muted-foreground" data-testid="cassetto-in-arrivo"><LoaderCircle class="size-3.5 animate-spin" aria-hidden="true" />Lo sto leggendo…</p>
                    <p v-else-if="cassetto === null" :class="NOTA" data-testid="cassetto-non-si-apre">Questo non si apre da qui. Chiudi il cassetto e riprova dalla pagina.</p>

                    <ul v-else-if="cassetto.tipo === 'controlli'" class="grid gap-2" data-testid="cassetto-controlli">
                        <li v-for="c in cassetto.controlli" :key="c.id" class="rounded-lg border bg-card p-2.5 text-xs leading-snug" :class="c.id === cassetto.evidenzia ? 'border-neutral-950 dark:border-white' : 'border-border'" :data-controllo="c.id">
                            <div class="flex items-start justify-between gap-2">
                                <span class="min-w-0 text-[13px] font-semibold break-words text-foreground">{{ c.nome }}</span>
                                <span :class="[BADGE, esito(c.esito).classi]">{{ esito(c.esito).testo }}</span>
                            </div>
                            <p v-if="c.breve" class="mt-1 break-words text-foreground">{{ c.breve }}</p>
                            <p v-if="c.nota" class="mt-1 break-words text-muted-foreground">{{ c.nota }}</p>
                        </li>
                    </ul>

                    <ul v-else-if="cassetto.tipo === 'fatture_da_pagare'" class="grid gap-2" data-testid="cassetto-fatture-da-pagare">
                        <li v-for="f in cassetto.fatture" :key="f.fattura_id" class="rounded-lg border border-border bg-card p-2.5 text-xs leading-snug tabular-nums" :data-fattura="f.fattura_id">
                            <div class="flex items-start justify-between gap-2">
                                <span class="min-w-0 text-[13px] font-semibold break-words text-foreground">{{ f.fornitore }}</span>
                                <button type="button" :class="PULSANTE_DELLA_RIGA" data-azione="apri-fattura" @click="apri(f.cassetto, `Fattura ${f.numero}`)">Apri<ArrowRight class="size-3 shrink-0" aria-hidden="true" /></button>
                            </div>
                            <p class="mt-1 text-muted-foreground">{{ giornoItaliano(f.data) }} · Ft. {{ f.numero }}</p>
                            <p class="mt-1 flex items-baseline justify-between gap-3 text-foreground"><span>Importo {{ euro(f.importo) }}</span>
                                <span v-if="f.pagata_il" :class="[BADGE, VERDE]">Pagata il {{ giornoItaliano(f.pagata_il) }}</span><span v-else>Da pagare {{ euro(f.da_pagare) }}</span></p>
                        </li>
                    </ul>

                    <table v-else-if="cassetto.tipo === 'sforo'" class="w-full text-xs tabular-nums" data-testid="cassetto-sforo">
                        <thead><tr class="text-left text-muted-foreground"><th class="py-1 pr-2 font-medium">Voce</th><th class="py-1 pr-2 text-right font-medium">Preventivo</th><th class="py-1 pr-2 text-right font-medium">Speso</th><th class="py-1 text-right font-medium">Oltre</th></tr></thead>
                        <tbody>
                            <tr v-for="v in cassetto.voci" :key="v.voce" class="border-t border-border"><td class="py-1.5 pr-2 break-words">{{ v.voce }}</td><td class="py-1.5 pr-2 text-right">{{ euro(v.preventivo) }}</td><td class="py-1.5 pr-2 text-right">{{ euro(v.speso) }}</td>
                                <td class="py-1.5 text-right font-semibold text-amber-800 dark:text-amber-300">{{ euro(v.oltre) }}</td></tr>
                        </tbody>
                    </table>

                    <template v-else-if="cassetto.tipo === 'fatture_voce'">
                        <div class="grid items-center gap-[3px] text-xs" style="grid-template-columns: 56px repeat(12, minmax(0, 1fr))" data-testid="mesi-delle-fatture">
                            <span />
                            <span v-for="(m, i) in MESI" :key="i" class="text-center text-muted-foreground">{{ m }}</span>
                            <template v-for="(a, ia) in cassetto.anni" :key="a.anno">
                                <span class="text-muted-foreground">{{ a.anno }}</span>
                                <span v-for="(n, m) in a.mesi" :key="m" class="h-[18px] rounded-[4px] border" :data-mese="`${a.anno}-${m + 1}`"
                                    :data-stato="n > 0 ? 'si' : manca(cassetto.anni, ia, m) ? 'manca' : 'no'"
                                    :class="n > 0 ? 'border-neutral-950 bg-neutral-950 dark:border-white dark:bg-white' : manca(cassetto.anni, ia, m) ? 'border-dashed border-amber-700 bg-amber-50 dark:border-amber-400 dark:bg-amber-950/50' : 'border-border bg-muted/60'" />
                            </template>
                        </div>
                        <p class="text-xs text-muted-foreground">Nero: c'è una fattura. Tratteggio giallo: c'era l'anno prima, quest'anno no.</p>
                        <table class="w-full text-xs tabular-nums" data-testid="fatture-della-voce">
                            <thead><tr class="text-left text-muted-foreground"><th class="py-1 pr-2 font-medium">Le fatture del {{ ultimaDellElenco }}</th><th class="py-1 pr-2 text-right font-medium">Importo</th><th /></tr></thead>
                            <tbody>
                                <tr v-for="f in cassetto.fatture" :key="f.fattura_id" class="border-t border-border" :data-fattura="f.fattura_id">
                                    <td class="py-1.5 pr-2 break-words">{{ giornoItaliano(f.data) }} · Ft. {{ f.numero }}<span class="block text-muted-foreground">{{ f.fornitore }}</span></td>
                                    <td class="py-1.5 pr-2 text-right">{{ euro(f.importo) }}</td>
                                    <td class="py-1.5 text-right"><button type="button" :class="PULSANTE_DELLA_RIGA" data-azione="apri-fattura" @click="apri(f.cassetto, `Fattura ${f.numero}`)">Apri<ArrowRight class="size-3 shrink-0" aria-hidden="true" /></button></td>
                                </tr>
                            </tbody>
                        </table>
                        <p :class="NOTA">Se una fattura manca davvero, registrala prima di approvare: dopo il {{ ultimaDellElenco }} non si scrive più. Se il fornitore ha cambiato il modo di fatturare, non c'è niente da fare.</p>
                    </template>

                    <!-- Una fattura; dal passo «La delibera» anche quando è stata registrata, la registrazione e che cosa puoi fare -->
                    <template v-else-if="cassetto.tipo === 'fattura'">
                        <p v-if="cassetto.avviso" :class="AVVISO" data-testid="avviso-dopo-l-approvazione"><span class="font-semibold">{{ cassetto.avviso.titolo }}.</span> {{ cassetto.avviso.testo }}</p>
                        <table class="w-full text-xs" data-testid="cassetto-fattura">
                            <tbody><tr v-for="r in cassetto.righe" :key="r.etichetta" class="border-b border-border last:border-b-0"><td class="w-36 py-1.5 pr-2 text-muted-foreground">{{ r.etichetta }}</td>
                                <td class="py-1.5 break-words">{{ r.valore }}<span v-if="r.badge" :class="[BADGE, AMBRA, 'ml-2']" data-testid="badge-della-voce">{{ r.badge }}</span></td></tr></tbody>
                        </table>
                        <div v-if="cassetto.registrazione?.length" class="space-y-1 border-t border-border pt-3" data-testid="registrazione-della-fattura">
                            <p :class="TITOLETTO">La registrazione</p>
                            <table class="w-full text-xs tabular-nums">
                                <thead><tr class="text-left text-muted-foreground"><th class="py-1 pr-2 font-medium">Conto</th><th class="py-1 pr-2 text-right font-medium">Dare</th><th class="py-1 text-right font-medium">Avere</th></tr></thead>
                                <tbody>
                                    <tr v-for="(r, i) in cassetto.registrazione" :key="i" class="border-t border-border"><td class="py-1.5 pr-2 break-words">{{ r.conto }}</td><td class="py-1.5 pr-2 text-right">{{ r.dare ? euro(r.dare) : '—' }}</td><td class="py-1.5 text-right">{{ r.avere ? euro(r.avere) : '—' }}</td></tr>
                                </tbody>
                                <tfoot><tr class="border-t border-border font-semibold"><td class="py-1.5 pr-2">Totale</td><td class="py-1.5 pr-2 text-right">{{ euro(cassetto.registrazione.reduce((s, r) => s + r.dare, 0)) }}</td><td class="py-1.5 text-right">{{ euro(cassetto.registrazione.reduce((s, r) => s + r.avere, 0)) }}</td></tr></tfoot>
                            </table>
                        </div>
                        <div v-if="cassetto.che_fare?.length" class="space-y-1 border-t border-border pt-3 text-xs leading-snug" data-testid="che-cosa-puoi-fare">
                            <p :class="TITOLETTO">Che cosa puoi fare</p>
                            <p v-for="x in cassetto.che_fare" :key="x.titolo" class="text-foreground"><span class="font-semibold">{{ x.titolo }}:</span> {{ x.testo }}</p>
                            <p v-if="cassetto.nota" class="text-muted-foreground" data-testid="nota-dello-storno">{{ cassetto.nota }}</p>
                        </div>
                    </template>

                    <!-- Una registrazione; dal passo «La delibera» anche quando è cambiata e che cosa puoi fare -->
                    <template v-else-if="cassetto.tipo === 'scrittura'">
                        <p v-if="cassetto.avviso" :class="AVVISO" data-testid="avviso-dopo-l-approvazione"><span class="font-semibold">{{ cassetto.avviso.titolo }}.</span> {{ cassetto.avviso.testo }}</p>
                        <table class="w-full text-xs tabular-nums" data-testid="cassetto-scrittura">
                            <thead><tr class="text-left text-muted-foreground"><th class="py-1 pr-2 font-medium">Conto</th><th class="py-1 pr-2 text-right font-medium">Dare</th><th class="py-1 text-right font-medium">Avere</th></tr></thead>
                            <tbody>
                                <tr v-for="(r, i) in cassetto.righe" :key="i" class="border-t border-border"><td class="py-1.5 pr-2 break-words">{{ r.conto }}</td><td class="py-1.5 pr-2 text-right">{{ r.dare ? euro(r.dare) : '—' }}</td><td class="py-1.5 text-right">{{ r.avere ? euro(r.avere) : '—' }}</td></tr>
                            </tbody>
                            <tfoot><tr class="border-t border-border font-semibold"><td class="py-1.5 pr-2">Totale</td><td class="py-1.5 pr-2 text-right">{{ euro(cassetto.righe.reduce((s, r) => s + r.dare, 0)) }}</td><td class="py-1.5 text-right">{{ euro(cassetto.righe.reduce((s, r) => s + r.avere, 0)) }}</td></tr></tfoot>
                        </table>
                        <div v-if="cassetto.che_fare?.length" class="space-y-1 border-t border-border pt-3 text-xs leading-snug" data-testid="che-cosa-puoi-fare">
                            <p :class="TITOLETTO">Che cosa puoi fare</p>
                            <p v-for="x in cassetto.che_fare" :key="x.titolo" class="text-foreground"><span class="font-semibold">{{ x.titolo }}:</span> {{ x.testo }}</p>
                            <p v-if="cassetto.nota" class="text-muted-foreground" data-testid="nota-dello-storno">{{ cassetto.nota }}</p>
                        </div>
                    </template>

                    <table v-else-if="cassetto.tipo === 'estratto'" class="w-full text-xs tabular-nums" data-testid="cassetto-estratto">
                        <thead><tr class="text-left text-muted-foreground"><th class="py-1 pr-2 font-medium">Rata</th><th class="py-1 pr-2 text-right font-medium">Chiesto</th><th class="py-1 pr-2 text-right font-medium">Pagato</th><th class="py-1 text-right font-medium">Resta</th></tr></thead>
                        <tbody>
                            <tr v-for="(r, i) in cassetto.rate" :key="i" class="border-t border-border" data-testid="rata-dell-estratto">
                                <td class="py-1.5 pr-2 break-words">{{ r.numero }}<template v-if="r.scadenza"> · {{ giornoItaliano(r.scadenza) }}</template>
                                    <span class="block text-muted-foreground">{{ r.gestione }}<template v-if="r.piano">, {{ r.piano }}</template></span>
                                    <span v-if="r.portata" :class="[BADGE, GRIGIO, 'mt-0.5']">Portata nel nuovo esercizio</span></td>
                                <td class="py-1.5 pr-2 text-right">{{ euro(r.chiesto) }}</td><td class="py-1.5 pr-2 text-right">{{ r.pagato ? euro(r.pagato) : '—' }}</td><td class="py-1.5 text-right">{{ r.resta ? euro(r.resta) : '—' }}</td>
                            </tr>
                        </tbody>
                        <tfoot><tr class="border-t border-border font-semibold"><td class="py-1.5 pr-2">Totale</td><td class="py-1.5 pr-2 text-right">{{ euro(cassetto.totali.chiesto) }}</td><td class="py-1.5 pr-2 text-right">{{ euro(cassetto.totali.pagato) }}</td><td class="py-1.5 text-right">{{ euro(cassetto.totali.resta) }}</td></tr></tfoot>
                    </table>
                </template>
            </div>

            <div v-if="collegamentoInFondo" class="flex items-center justify-end border-t px-4 py-2.5" data-testid="piede-del-cassetto">
                <Link :href="collegamentoInFondo.href" prefetch :class="PULSANTE_DELLA_RIGA" data-azione="apri-la-pagina">{{ collegamentoInFondo.testo }}<ArrowUpRight class="size-3 shrink-0" aria-hidden="true" /></Link>
            </div>
        </SheetContent>
    </Sheet>
</template>
