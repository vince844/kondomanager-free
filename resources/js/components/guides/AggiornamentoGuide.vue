<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La guida della pagina che chiude un aggiornamento, nel cassetto che si apre di lato: i passi dell'aggiornamento, che cosa vuol dire un
 * passo saltato, «Riprova i passi saltati» e il terminale.
 */
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { ChevronRight, ListChecks, RefreshCw, Terminal, TriangleAlert } from 'lucide-vue-next';

defineProps<{ open: boolean }>();
defineEmits(['update:open']);

const punti = 'flex gap-2';
</script>

<template>
    <Sheet :open="open" @update:open="$emit('update:open', $event)">
        <SheetContent class="w-full overflow-y-auto p-0 sm:w-[600px] sm:max-w-2xl" data-testid="guida-aggiornamento">
            <div class="px-6 py-8">
                <SheetHeader class="mb-8">
                    <div class="mb-2 flex items-center gap-3">
                        <div class="rounded-lg bg-slate-100 p-2 text-slate-700 dark:bg-slate-800 dark:text-slate-200"><RefreshCw class="h-6 w-6" /></div>
                        <SheetTitle class="text-2xl font-extrabold tracking-tight">Guida: l'aggiornamento</SheetTitle>
                    </div>
                    <SheetDescription class="text-base text-slate-600 dark:text-slate-400">
                        Che cosa ha fatto l'aggiornamento, e che cosa fare se un passo non è riuscito.
                    </SheetDescription>
                </SheetHeader>

                <div class="space-y-8 text-sm text-slate-700 dark:text-slate-300">
                    <section>
                        <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white"><ListChecks class="h-4 w-4" /> I passi</h3>
                        <ul class="space-y-2 rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                            <li :class="punti"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500" /><span><b>Database:</b> le modifiche della versione nuova. Se non riesce, l'aggiornamento si ferma e non arriva qui.</span></li>
                            <li :class="punti"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500" /><span><b>Ruoli e permessi:</b> i permessi nuovi per chi lavora con te.</span></li>
                            <li :class="punti"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500" /><span><b>Comuni e codici ATECO:</b> gli elenchi che si cercano accanto ai campi.</span></li>
                        </ul>
                    </section>

                    <section>
                        <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white"><ListChecks class="h-4 w-4" /> Le novità</h3>
                        <ul class="space-y-2 rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                            <li :class="punti"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500" /><span><b>Cambia:</b> ciò che ora va diversamente nel tuo lavoro; per questo è in cima.</span></li>
                            <li :class="punti"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500" /><span><b>Nuovo</b> e <b>Corretto:</b> le cose che prima non c'erano e i difetti sistemati.</span></li>
                            <li :class="punti"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500" /><span>Premi una riga per leggerla; i filtri e «Cerca una parola» trovano anche nel testo.</span></li>
                        </ul>
                    </section>

                    <section>
                        <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white"><TriangleAlert class="h-4 w-4" /> Un passo saltato</h3>
                        <ul class="space-y-2 rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                            <li :class="punti"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500" /><span>Il programma funziona lo stesso: manca solo ciò che il riquadro ambra dice.</span></li>
                            <li :class="punti"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500" /><span>«Riprova i passi saltati» rilancia solo quei passi. Se riescono, il riquadro sparisce.</span></li>
                            <li :class="punti"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500" /><span>«Apri il registro degli errori» mostra il motivo, da mandare a chi ti aiuta.</span></li>
                        </ul>
                    </section>

                    <section>
                        <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white"><Terminal class="h-4 w-4" /> Dal terminale e con Docker</h3>
                        <ul class="space-y-2 rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                            <li :class="punti"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500" /><span>Il passo saltato si legge «SALTATO» invece di «DONE», con il rimedio in fondo.</span></li>
                            <li :class="punti"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500" /><span>Si rilancia con «php artisan kondomanager:aggiorna»; il contenitore lo rilancia a ogni avvio.</span></li>
                        </ul>
                    </section>
                </div>
            </div>
        </SheetContent>
    </Sheet>
</template>
