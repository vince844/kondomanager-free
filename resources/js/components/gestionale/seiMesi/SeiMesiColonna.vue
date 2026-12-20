<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * «Sei mesi per agire» nella colonna di destra dell'Action inbox, per tutti i condomini o per quello scelto: le righe da seguire adesso (la data passata o
 * entro 60 giorni), o la frase quando non ce ne sono; i rendiconti da portare in assemblea; in fondo «N condomini più avanti, il primo il …» e «Apri
 * l'elenco», che apre il cassetto con la lista intera. Niente scorrimento dentro il riquadro, e la regola delle 8 vale per la card intera: fino a 8 righe in
 * tutto (le righe da seguire e i rendiconti), oltre 5 in tutto e «E altre N», che apre il cassetto.
 *
 * Nella grafica nuova (la 975 e la 976 del registro delle decisioni): niente icone e niente richiamo alla legge (lo spiega la Guida); ogni riga è un
 * collegamento intero, all'azione del caso: le persone del condominio, o il rendiconto. L'azione si legge al passaggio del mouse e dal lettore dello schermo.
 *
 * Lo stato arriva dalla pagina, che chiede i condomini uno alla volta (`useSeiMesiDelloStudio`): mentre la fila va avanti, «Calcolo i condomini: 12 su 40…»
 * con la barra, e le righe compaiono man mano.
 */
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { usePermission } from '@/composables/permissions';
import { classiDelColore, testoGiorni, type Colore } from '@/lib/gestionale/debiti/seiMesiPerAgire';
import {
    FRASE_NIENTE_ADESSO, SEZIONE_ADESSO, SOTTOTITOLO_RENDICONTI, TITOLO_COLONNA, descrizioneDellaColonna, euroTesto, finoAOttoInDue, giorno,
    rendicontiDelloStudio, righeAdesso, righeAvanti, righeDelloStudio, testoAzioneRendiconto, testoCaricamento, testoEsercizio, testoNonCalcolati, testoPersone,
    testoPiuAvanti, testoRendiconto, type CondominioBreve, type StatoDelloStudio,
} from '@/lib/gestionale/debiti/seiMesiDelloStudio';

const props = defineProps<{ stato: StatoDelloStudio; condominio: string | null }>();
defineEmits<{ (e: 'apri-elenco'): void }>();

const { generateRoute } = usePermission();

const righe = computed(() => righeDelloStudio(props.stato.esiti));
// La regola delle 8 per la card intera: le righe da seguire e i rendiconti insieme.
const dueListe = computed(() => finoAOttoInDue(righeAdesso(righe.value), rendicontiDelloStudio(props.stato.esiti)));
const adesso = computed(() => dueListe.value[0]);
const avanti = computed(() => righeAvanti(righe.value));
const rendiconti = computed(() => dueListe.value[1]);
const nonCalcolati = computed(() => [...props.stato.esiti.filter((e) => e.troppe).map((e) => e.condominio.nome), ...props.stato.daRiprovare.map((c) => c.nome)]);
const niente = computed(() => !props.stato.inCorso && !adesso.value.mostrate.length);
const percento = computed(() => (props.stato.totale ? Math.round((props.stato.fatti / props.stato.totale) * 100) : 0));

const AZIONE_PERSONE = 'Apri le persone';
const alRiquadro = (r: { condominio: CondominioBreve; chiave: string }) => `${route(generateRoute('gestionale.index'), { condominio: r.condominio.id })}#${r.chiave}`;
const maiuscola = (t: string) => (t ? t.charAt(0).toUpperCase() + t.slice(1) : t);
const altre = (n: number, una: string, tante: string) => (n === 1 ? `E un'altra ${una}` : `E altre ${n} ${tante}`);
// La data passata in rosso, quella vicina in ambra, quella approvata in verde; le altre nel colore del testo.
const COLORATE: Colore[] = ['passata', 'vicina', 'approvato'];
const coloreData = (c: Colore) => (COLORATE.includes(c) ? classiDelColore(c).testo : 'text-foreground');
const coloreGiorni = (c: Colore) => (COLORATE.includes(c) ? classiDelColore(c).testo : 'text-muted-foreground');
const RIGA = 'block cursor-pointer px-5 py-3 transition-colors hover:bg-muted/50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-ring';
const ALTRE = 'w-full cursor-pointer border-t border-border/60 px-5 py-2.5 text-xs font-semibold text-foreground transition-colors hover:bg-muted/70';
</script>

<template>
    <section class="overflow-hidden rounded-xl border border-border bg-card shadow-2xs" data-testid="sei-mesi-colonna">
        <div class="border-b border-border/60 px-5 py-3.5">
            <h2 class="text-sm font-semibold text-foreground">{{ TITOLO_COLONNA }}</h2>
            <p class="mt-0.5 text-xs text-muted-foreground">{{ descrizioneDellaColonna(condominio) }}</p>
        </div>

        <!-- Mentre la fila va avanti: la frase, la barra e, finché non c'è una riga, due righe grigie. -->
        <div v-if="stato.inCorso" class="space-y-2.5 px-5 pt-4" :class="adesso.mostrate.length || rendiconti.mostrate.length ? 'pb-1' : 'pb-4'" aria-live="polite">
            <div class="flex items-center justify-between gap-3 text-xs text-muted-foreground">
                <span>{{ testoCaricamento(stato.fatti, stato.totale) }}</span> <span class="tabular-nums">{{ percento }}%</span>
            </div>
            <div class="h-1 overflow-hidden rounded-sm bg-muted">
                <div class="h-full rounded-sm bg-foreground/60 transition-[width]" :style="{ width: `${percento}%` }"></div>
            </div>
            <template v-if="!adesso.mostrate.length && !rendiconti.mostrate.length">
                <div class="h-11 animate-pulse rounded-lg bg-muted/60"></div>
                <div class="h-11 animate-pulse rounded-lg bg-muted/60"></div>
            </template>
        </div>

        <!-- Da seguire adesso: ogni riga porta alle persone del condominio. -->
        <template v-if="!stato.inCorso || adesso.mostrate.length">
            <div class="flex items-baseline justify-between gap-3 px-5 pt-3.5 pb-1">
                <h3 class="text-xs font-medium text-muted-foreground">{{ SEZIONE_ADESSO }}</h3> <span v-if="adesso.mostrate.length" class="text-xs font-medium tabular-nums text-muted-foreground">{{ adesso.mostrate.length + adesso.mancano.length }}</span>
            </div>
            <p v-if="niente" class="mx-5 mt-1 mb-4 rounded-lg bg-muted/50 px-3 py-2.5 text-[13px] text-muted-foreground">{{ FRASE_NIENTE_ADESSO }}</p>
            <ul v-if="adesso.mostrate.length" class="divide-y divide-border/60">
                <li v-for="r in adesso.mostrate" :key="`${r.condominio.id}-${r.chiave}`" data-testid="riga-colonna">
                    <Link :href="alRiquadro(r)" :title="AZIONE_PERSONE" :aria-label="`${r.condominio.nome}: ${AZIONE_PERSONE}`" :class="RIGA">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="truncate text-sm font-semibold text-foreground">{{ r.condominio.nome }}</p>
                                <p class="mt-0.5 text-xs text-muted-foreground">{{ maiuscola(`${testoEsercizio(r)} · ${testoPersone(r.quante)} · ${euroTesto(r.cifra)}`) }}</p>
                            </div>
                            <div class="shrink-0 text-right">
                                <p class="text-[13px] font-semibold tabular-nums" :class="coloreData(r.colore)">{{ giorno(r.data) }}</p>
                                <p class="mt-0.5 text-xs" :class="coloreGiorni(r.colore)">{{ testoGiorni(r.giorni) }}</p>
                            </div>
                        </div>
                    </Link>
                </li>
            </ul>
            <button v-if="adesso.mancano.length" type="button" :class="ALTRE" @click="$emit('apri-elenco')">
                {{ altre(adesso.mancano.length, 'riga da seguire', 'righe da seguire') }}
            </button>
        </template>

        <!-- Il rendiconto in assemblea: ogni riga porta al rendiconto, con l'azione del caso. -->
        <template v-if="rendiconti.mostrate.length">
            <div class="flex items-baseline justify-between gap-3 border-t border-border/60 px-5 pt-3.5 pb-1">
                <h3 class="text-xs font-medium text-muted-foreground">{{ SOTTOTITOLO_RENDICONTI }}</h3> <span class="text-xs font-medium tabular-nums text-muted-foreground">{{ rendiconti.mostrate.length + rendiconti.mancano.length }}</span>
            </div>
            <ul class="divide-y divide-border/60">
                <li v-for="r in rendiconti.mostrate" :key="`${r.condominio.id}-${r.chiave}`" data-testid="rendiconto-colonna">
                    <Link :href="r.url" data-testid="azione-rendiconto" :title="testoAzioneRendiconto(r)" :aria-label="`${r.condominio.nome}: ${testoAzioneRendiconto(r)}`" :class="RIGA">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="truncate text-sm font-semibold text-foreground">{{ r.condominio.nome }}</p>
                                <p class="mt-0.5 text-xs text-muted-foreground">{{ maiuscola(`${testoRendiconto(r)} · ${r.breve.toLowerCase()}`) }}</p>
                            </div>
                            <div class="shrink-0 text-right">
                                <p class="text-[13px] font-semibold tabular-nums" :class="coloreData(r.colore)">{{ giorno(r.data) }}</p>
                                <p class="mt-0.5 text-xs" :class="coloreGiorni(r.colore)">{{ testoGiorni(r.giorni) }}</p>
                            </div>
                        </div>
                    </Link>
                </li>
            </ul>
            <button v-if="rendiconti.mancano.length" type="button" :class="ALTRE" @click="$emit('apri-elenco')">
                {{ rendiconti.mancano.length === 1 ? 'E un altro rendiconto' : `E altri ${rendiconti.mancano.length} rendiconti` }}
            </button>
        </template>

        <p v-if="!stato.inCorso && nonCalcolati.length" class="border-t border-border/60 px-5 py-3 text-xs text-amber-700 dark:text-amber-300">{{ testoNonCalcolati(nonCalcolati) }}</p>

        <div class="flex items-center justify-between gap-3 border-t border-border/60 px-5 py-3">
            <p class="min-w-0 text-xs text-muted-foreground" data-testid="piu-avanti">
                {{ testoPiuAvanti(avanti) || (stato.inCorso ? '' : 'Nessuna data più avanti.') }}
            </p>
            <button type="button" data-testid="apri-elenco" class="shrink-0 cursor-pointer text-xs font-semibold whitespace-nowrap text-foreground underline-offset-4 hover:underline"
                @click="$emit('apri-elenco')">
                Apri l'elenco
            </button>
        </div>
    </section>
</template>
