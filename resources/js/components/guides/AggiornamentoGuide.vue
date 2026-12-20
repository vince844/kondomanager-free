<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La guida delle pagine dell'aggiornamento, nel cassetto che si apre di lato: come si usa la pagina «Aggiornamenti» delle impostazioni
 * (`system/upgrade/Index.vue` e `Disabled.vue`), i cinque modi in cui si aggiorna un'installazione, poi la pagina che chiude un aggiornamento
 * (`Changelog.vue`): i passi, che cosa vuol dire un passo saltato, «Riprova i passi saltati» e il terminale. In bianco e nero, come le altre
 * guide delle impostazioni nella grafica nuova.
 */
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { ChevronRight, ListChecks, MousePointerClick, RefreshCw, Terminal, TriangleAlert } from 'lucide-vue-next';

defineProps<{ open: boolean }>();
defineEmits(['update:open']);

const punti = 'flex gap-2';
</script>

<template>
    <Sheet :open="open" @update:open="$emit('update:open', $event)">
        <!-- Si apre dall'inizio: senza `.prevent` il cassetto mette il cursore sul primo elemento e scende fin lì. -->
        <SheetContent class="w-full overflow-y-auto p-0 sm:w-[600px] sm:max-w-2xl" data-testid="guida-aggiornamento" @open-auto-focus.prevent>
            <div class="px-6 py-8">
                <SheetHeader class="mb-7">
                    <div class="mb-2 flex items-center gap-3">
                        <div class="rounded-lg bg-neutral-950 p-2 text-white dark:bg-white dark:text-neutral-950"><RefreshCw class="size-5" aria-hidden="true" /></div>
                        <SheetTitle class="text-xl font-bold tracking-tight">Guida: l'aggiornamento</SheetTitle>
                    </div>
                    <SheetDescription class="text-sm text-muted-foreground">
                        Come si aggiorna il programma, che cosa ha fatto l'aggiornamento e che cosa fare se un passo non è riuscito.
                    </SheetDescription>
                </SheetHeader>

                <div class="space-y-8 text-sm text-slate-700 dark:text-slate-300">
                    <section data-testid="guida-usare-la-pagina">
                        <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white"><MousePointerClick class="h-4 w-4" /> Usare la pagina</h3>
                        <ul class="space-y-2 rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                            <li :class="punti"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500" /><span><b>Le card:</b> la versione installata, quella nuova quando il programma la conosce, e come si aggiorna questa installazione.</span></li>
                            <li :class="punti"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500" /><span><b>«Scarica e installa»:</b> c'è quando è uscita una versione nuova. È spento se al server manca qualcosa: il riquadro giallo dice che cosa, la versione di PHP o le estensioni.</span></li>
                            <li :class="punti"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500" /><span><b>La finestra di conferma:</b> il sito va offline per qualche minuto. Dice i tre passi: scarica il pacchetto, aggiorna i file, ti porta alla conferma del database.</span></li>
                            <li :class="punti"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500" /><span><b>Il database:</b> dopo i file, una pagina a sé aggiorna il database. «Copia del database prima di aggiornare» parte acceso; se lo spegni, devi confermare di aggiornare senza copia.</span></li>
                            <li :class="punti"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500" /><span><b>Alla fine:</b> la pagina delle novità, con l'esito dei passi qui sotto.</span></li>
                        </ul>
                    </section>

                    <section data-testid="guida-come-si-aggiorna">
                        <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white"><RefreshCw class="h-4 w-4" /> Come si aggiorna</h3>
                        <ul class="space-y-2 rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                            <li :class="punti"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500" /><span><b>Dal pannello:</b> con «Scarica e installa», da questa pagina.</span></li>
                            <li :class="punti"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500" /><span><b>A mano:</b> con il file di setup <b>index.php</b> caricato nella cartella del sito; la pagina dice i passi.</span></li>
                            <li :class="punti"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500" /><span><b>Dal terminale:</b> è una copia presa con git; «Copia il comando» copia il comando del README.</span></li>
                            <li :class="punti"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500" /><span><b>Cambiando l'immagine:</b> con Docker. Una volta al giorno il programma controlla se è uscita una versione nuova.</span></li>
                            <li :class="punti"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500" /><span><b>Da chi la gestisce:</b> gli aggiornamenti li fa chi gestisce l'installazione; non devi fare niente.</span></li>
                        </ul>
                    </section>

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
                            <li :class="punti"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500" /><span>Premi una riga per leggerla: un testo lungo si apre diviso, l'argomento a sinistra e una frase per riga. I filtri e «Cerca una parola» trovano anche nel testo.</span></li>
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
