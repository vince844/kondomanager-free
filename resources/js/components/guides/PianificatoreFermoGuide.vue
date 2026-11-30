<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La guida dell'avviso del pianificatore in cima alla dashboard, nel cassetto che si apre di lato: che cos'è il pianificatore, che cosa
 * resta indietro quando è fermo, i rimedi secondo l'installazione e, con la riga sola sul server, la seconda riga da copiare.
 */
import { ref } from 'vue';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { Button } from '@/components/ui/button';
import { Check, ChevronRight, Clock, Copy, ListChecks, Terminal, Wrench } from 'lucide-vue-next';

const props = defineProps<{ open: boolean; comando?: string | null }>();
defineEmits(['update:open']);

const punti = 'flex gap-2';
const copiato = ref(false);

function copia() {
    if (!props.comando) return;
    navigator.clipboard?.writeText(props.comando).then(() => {
        copiato.value = true;
        setTimeout(() => (copiato.value = false), 2000);
    }).catch(() => {});
}
</script>

<template>
    <Sheet :open="open" @update:open="$emit('update:open', $event)">
        <SheetContent class="w-full overflow-y-auto p-0 sm:w-[600px] sm:max-w-2xl" data-testid="guida-pianificatore-fermo">
            <div class="px-6 py-8">
                <SheetHeader class="mb-8">
                    <div class="mb-2 flex items-center gap-3">
                        <div class="rounded-lg bg-amber-100 p-2 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300"><Clock class="h-6 w-6" /></div>
                        <SheetTitle class="text-2xl font-extrabold tracking-tight">Guida: il pianificatore</SheetTitle>
                    </div>
                    <SheetDescription class="text-base text-slate-600 dark:text-slate-400">
                        Fa partire, a orario e in fila, i lavori che il programma non fa mentre rispondi a una pagina.
                    </SheetDescription>
                </SheetHeader>

                <div class="space-y-8 text-sm text-slate-700 dark:text-slate-300">
                    <section v-if="comando" data-testid="seconda-riga">
                        <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white"><Terminal class="h-4 w-4" /> La seconda riga</h3>
                        <ul class="space-y-2 rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                            <li :class="punti"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500" /><span>Nel pannello del server (in cPanel: «Cron Jobs») aggiungi un secondo lavoro, ogni minuto.</span></li>
                            <li :class="punti"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500" /><span>Incolla questa riga. Se il server ha php in un'altra cartella, cambia «php» con il percorso (per esempio /usr/local/bin/php).</span></li>
                            <li :class="punti"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500" /><span>La prima riga, quella con «schedule:run», resta com'è.</span></li>
                        </ul>
                        <div class="mt-3 rounded-lg bg-slate-900 p-3 text-xs leading-relaxed break-all text-slate-100" data-testid="comando">{{ comando }}</div>
                        <Button variant="outline" size="sm" class="mt-2 gap-2" @click="copia">
                            <component :is="copiato ? Check : Copy" class="h-4 w-4" />
                            {{ copiato ? 'Copiata' : 'Copia la riga' }}
                        </Button>
                    </section>

                    <section>
                        <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white"><ListChecks class="h-4 w-4" /> Che cosa resta indietro</h3>
                        <ul class="space-y-2 rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                            <li :class="punti"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500" /><span>Le scadenze delle fatture e i promemoria F24 non arrivano nell'Action inbox.</span></li>
                            <li :class="punti"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500" /><span>Le comunicazioni programmate non escono all'ora scelta.</span></li>
                            <li :class="punti"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500" /><span>Le email in coda (ricevute, lettere, avvisi del portale) non partono.</span></li>
                            <li :class="punti"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500" /><span>Il controllo della versione nuova non gira.</span></li>
                        </ul>
                    </section>

                    <section>
                        <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white"><Wrench class="h-4 w-4" /> Il rimedio, secondo dove gira il programma</h3>
                        <ul class="space-y-2 rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                            <li :class="punti"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500" /><span><b>Sul tuo computer:</b> accendi «Pianificatore interno» in Impostazioni generali. I lavori partono mentre usi il programma.</span></li>
                            <li :class="punti"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500" /><span><b>Con cron-job.org:</b> apri «Automazione cloud» e controlla che il lavoro su cron-job.org sia acceso, con l'indirizzo giusto.</span></li>
                            <li :class="punti"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500" /><span><b>Con il cron del server e una riga sola:</b> aggiungi la seconda riga, che fa partire i lavori in attesa.</span></li>
                            <li :class="punti"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500" /><span><b>Con Docker:</b> lo fanno girare i processi del contenitore. Riavvia il contenitore.</span></li>
                            <li :class="punti"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500" /><span><b>Se l'installazione la gestisce qualcun altro:</b> avvisalo.</span></li>
                        </ul>
                    </section>

                    <section>
                        <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white"><Clock class="h-4 w-4" /> Quando compare l'avviso</h3>
                        <ul class="space-y-2 rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                            <li :class="punti"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500" /><span>Il pianificatore non ha girato negli ultimi 10 minuti, e «Pianificatore interno» è spento.</span></li>
                            <li :class="punti"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500" /><span>Oppure gira, ma un lavoro aspetta da più di 15 minuti.</span></li>
                            <li :class="punti"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500" /><span>Lo vede chi usa il pannello; il pulsante solo chi gestisce le impostazioni generali.</span></li>
                            <li :class="punti"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500" /><span>Sparisce da solo appena il pianificatore riparte.</span></li>
                        </ul>
                    </section>
                </div>
            </div>
        </SheetContent>
    </Sheet>
</template>
