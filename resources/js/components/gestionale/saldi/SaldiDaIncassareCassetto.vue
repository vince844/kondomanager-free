<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Coda 1104, decisione 1409: il cassetto dei saldi iniziali non ancora in un piano rate, da due gestioni in su. Si apre a destra, sopra la pagina, con «Vedi le N
 * gestioni» del riquadro che le somma. Sopra le gestioni da rendere incassabili, ognuna con la sua frase di oggi e «Rendi incassabili questi saldi», che porta
 * alla creazione del piano di quella gestione; sotto, a parte, quelle col lucchetto, con le unità da cui si riaprono: il nome di un'unità chiude il cassetto e
 * la pagina apre l'unità. Le frasi le scrive la pagina, con le stesse funzioni dei riquadri di una gestione sola.
 */
import { ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Sheet, SheetClose, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { Coins, Lock, X } from 'lucide-vue-next';

export interface GestioneDaRendereIncassabile {
    gestione_id: number;
    gestione: string;
    principale: string;
    crediti: string | null;
    /** «di cui 1 saldo, € 450,00, dell'esercizio 2025: …», con la cifra in grassetto. */
    altri: Array<{ prima: string; cifra: string; dopo: string }>;
    /** La creazione del piano di questa gestione; null quando ci sono solo crediti (niente da rendere incassabile). */
    href: string | null;
}

export interface GestioneColLucchetto {
    gestione_id: number;
    gestione: string;
    testata: string;
    resto: string;
    unita: Array<{ immobile_id: number; nome: string }>;
}

defineProps<{
    open: boolean;
    sottotitolo: string;
    gruppoIncassabili: string;
    liberi: GestioneDaRendereIncassabile[];
    lucchetti: GestioneColLucchetto[];
    rimando: string | null;
}>();
const emit = defineEmits<{ (e: 'update:open', aperto: boolean): void; (e: 'apri-unita', immobileId: number): void }>();

// Chiuso dal nome di un'unità, il cassetto non rimette il focus su «Vedi le N gestioni»: su un telefono basso riporterebbe la pagina in su, lontano
// dall'unità appena aperta (scettico della Coda 1104).
const chiusoDaUnUnita = ref(false);
const apriUnita = (immobileId: number) => {
    chiusoDaUnUnita.value = true;
    emit('apri-unita', immobileId);
};
const dopoLaChiusura = (evento: Event) => {
    if (chiusoDaUnUnita.value) {
        evento.preventDefault();
        chiusoDaUnUnita.value = false;
    }
};
</script>

<template>
    <Sheet :open="open" @update:open="emit('update:open', $event)">
        <SheetContent class="w-full gap-0 overflow-y-auto p-0 sm:max-w-md [&>button:last-child]:hidden" data-testid="cassetto-saldi" @close-auto-focus="dopoLaChiusura">
            <SheetHeader class="space-y-0 border-b border-slate-100 px-5 py-4 text-left dark:border-slate-800">
                <div class="flex items-start justify-between gap-3">
                    <div class="flex min-w-0 items-center gap-2">
                        <div class="shrink-0 rounded-lg bg-amber-100 p-1.5 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300"><Coins class="h-4 w-4" /></div>
                        <SheetTitle class="text-base font-bold text-slate-900 dark:text-white">Saldi iniziali non ancora in un piano rate</SheetTitle>
                    </div>
                    <SheetClose data-testid="chiudi-cassetto-saldi"
                        class="inline-flex shrink-0 items-center gap-1 rounded-md px-2 py-1 text-xs font-bold text-slate-500 hover:bg-slate-100 hover:text-slate-800 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-slate-200">
                        <X class="h-4 w-4" /> Chiudi
                    </SheetClose>
                </div>
                <SheetDescription class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ sottotitolo }}</SheetDescription>
            </SheetHeader>

            <div class="space-y-5 px-5 py-4">
                <section v-if="liberi.length" data-testid="cassetto-saldi-incassabili">
                    <p class="mb-2 text-[11px] font-bold uppercase tracking-wide text-slate-500 dark:text-slate-400">{{ gruppoIncassabili }}</p>
                    <div class="space-y-2.5">
                        <div v-for="g in liberi" :key="g.gestione_id" data-testid="cassetto-gestione-incassabile"
                             class="rounded-lg border border-amber-200 bg-amber-50 p-3 dark:border-amber-900/60 dark:bg-amber-950/30">
                            <p class="text-[13px] font-bold text-amber-900 dark:text-amber-200">{{ g.gestione }}</p>
                            <p class="mt-0.5 text-[13px] text-amber-900 dark:text-amber-200"><strong>{{ g.principale }}</strong> <template v-if="g.crediti">{{ g.crediti }}</template></p>
                            <p v-for="(a, i) in g.altri" :key="i" class="mt-1 text-xs text-amber-800 dark:text-amber-300">
                                {{ a.prima }} <strong>{{ a.cifra }}</strong>{{ a.dopo }}
                            </p>
                            <Link v-if="g.href" :href="g.href"
                                  class="mt-2.5 inline-flex h-[30px] items-center rounded-md bg-amber-600 px-3 text-xs font-semibold text-white hover:bg-amber-700 dark:bg-amber-700 dark:hover:bg-amber-600">
                                Rendi incassabili questi saldi
                            </Link>
                        </div>
                    </div>
                </section>

                <section v-if="lucchetti.length" data-testid="cassetto-saldi-col-lucchetto">
                    <p class="mb-2 text-[11px] font-bold uppercase tracking-wide text-slate-500 dark:text-slate-400">Col lucchetto</p>
                    <div class="space-y-2.5">
                        <div v-for="g in lucchetti" :key="g.gestione_id" data-testid="cassetto-gestione-col-lucchetto"
                             class="rounded-lg border border-slate-200 bg-slate-50 p-3 dark:border-slate-800 dark:bg-slate-900/60">
                            <p class="flex items-start gap-1.5 text-[13px] font-bold text-slate-800 dark:text-slate-200">
                                <Lock class="mt-0.5 h-3.5 w-3.5 shrink-0 text-amber-600 dark:text-amber-400" />
                                <span>{{ g.gestione }}</span>
                            </p>
                            <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                                {{ g.testata }}. {{ g.resto }}
                                <template v-for="(unita, i) in g.unita" :key="unita.immobile_id">
                                    <button type="button" :data-testid="`cassetto-unita-${unita.immobile_id}`"
                                            class="font-semibold text-blue-700 underline underline-offset-2 hover:text-blue-900 dark:text-blue-300 dark:hover:text-blue-100"
                                            @click="apriUnita(unita.immobile_id)">{{ unita.nome }}</button><span v-if="i < g.unita.length - 1">, </span>
                                </template>
                            </p>
                        </div>
                    </div>
                </section>
            </div>

            <p v-if="rimando || lucchetti.length" data-testid="piede-cassetto-saldi"
               class="border-t border-slate-100 px-5 py-3 text-xs text-slate-500 dark:border-slate-800 dark:text-slate-400">
                {{ [rimando, lucchetti.length ? 'Cliccando un\'unità, il cassetto si chiude e la pagina apre quell\'unità.' : null].filter(Boolean).join(' ') }}
            </p>
        </SheetContent>
    </Sheet>
</template>
