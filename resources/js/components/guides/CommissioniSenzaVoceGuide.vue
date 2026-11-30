<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La guida della pagina delle commissioni e degli storni senza voce, nella finestra che si apre di lato, a schede: che cos'è «Assegnate da qui», come si
 * cambia e come si toglie la voce, fino a quando, che cosa resta scritto. A schema, frasi corte; ogni frase dice ciò che la pagina e il server fanno oggi
 * (`CommissioniSenzaVoce::assegnateDaQui()`, `cambia()`, `togli()`).
 */
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { AlertTriangle, ArrowRight, Check, FileText, Info, Landmark, ListChecks, Lock, Repeat, Tags, Undo2, X } from 'lucide-vue-next';

defineProps<{ open: boolean }>();
defineEmits(['update:open']);
</script>

<template>
    <Sheet :open="open" @update:open="$emit('update:open', $event)">
        <SheetContent class="w-full overflow-y-auto p-0 sm:w-[600px] sm:max-w-2xl" data-testid="guida-commissioni-senza-voce">
            <div class="px-6 py-8">
                <SheetHeader class="mb-8">
                    <div class="mb-2 flex items-center gap-3">
                        <div class="rounded-lg bg-blue-100 p-2 text-blue-700 dark:bg-blue-900 dark:text-blue-300">
                            <Tags class="h-6 w-6" />
                        </div>
                        <SheetTitle class="text-2xl font-extrabold tracking-tight">Guida: la voce delle commissioni</SheetTitle>
                    </div>
                    <SheetDescription class="text-base text-slate-600 dark:text-slate-400">
                        Dare, cambiare o togliere la voce a commissioni e storni rimasti senza.
                    </SheetDescription>
                </SheetHeader>

                <Tabs default-value="cosa" class="w-full">
                    <TabsList class="mb-6 grid h-auto w-full grid-cols-3 sm:grid-cols-5">
                        <TabsTrigger value="cosa">Che cos'è</TabsTrigger>
                        <TabsTrigger value="cambia">Cambia</TabsTrigger>
                        <TabsTrigger value="togli">Togli</TabsTrigger>
                        <TabsTrigger value="quando">Fino a quando</TabsTrigger>
                        <TabsTrigger value="resta">Che cosa resta</TabsTrigger>
                    </TabsList>

                    <!-- ── CHE COS'È ──────────────────────────────────────────── -->
                    <TabsContent value="cosa" class="space-y-6 text-sm text-slate-700 dark:text-slate-300">
                        <section>
                            <h3 class="mb-3 flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100">
                                <ListChecks class="h-4 w-4 text-blue-600" /> Due elenchi nella pagina
                            </h3>
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div class="rounded-lg border border-slate-200 bg-slate-50 p-3 dark:border-slate-800 dark:bg-slate-900/40">
                                    <p class="mb-2 text-xs font-semibold text-slate-600 dark:text-slate-400">Sopra: senza voce</p>
                                    <ul class="space-y-1.5">
                                        <li class="flex gap-2"><X class="mt-0.5 h-4 w-4 shrink-0 text-slate-400" /><span>Fuori dal consuntivo delle voci</span></li>
                                        <li class="flex gap-2"><X class="mt-0.5 h-4 w-4 shrink-0 text-slate-400" /><span>Fuori dal riparto</span></li>
                                    </ul>
                                </div>
                                <div class="rounded-lg border border-emerald-200 bg-emerald-50/60 p-3 dark:border-emerald-900 dark:bg-emerald-950/30">
                                    <p class="mb-2 text-xs font-semibold text-emerald-800 dark:text-emerald-300">Sotto: assegnate da qui</p>
                                    <ul class="space-y-1.5">
                                        <li class="flex gap-2"><Check class="mt-0.5 h-4 w-4 shrink-0 text-emerald-600" /><span>Le righe a cui hai dato la voce da questa pagina</span></li>
                                        <li class="flex gap-2"><Check class="mt-0.5 h-4 w-4 shrink-0 text-emerald-600" /><span>Con la voce di oggi, il giorno e chi</span></li>
                                    </ul>
                                </div>
                            </div>
                        </section>

                        <div class="flex items-start gap-3 rounded-lg bg-blue-50 p-4 dark:bg-blue-900/20">
                            <Info class="mt-0.5 h-5 w-5 shrink-0 text-blue-600" />
                            <div class="space-y-1 text-xs text-blue-900 dark:text-blue-200">
                                <p><strong>Una commissione e il suo storno vanno insieme</strong>, nello stesso esercizio.</p>
                                <p>Le commissioni nuove hanno la voce dal pagamento: non stanno qui.</p>
                            </div>
                        </div>
                    </TabsContent>

                    <!-- ── CAMBIA LA VOCE ─────────────────────────────────────── -->
                    <TabsContent value="cambia" class="space-y-6 text-sm text-slate-700 dark:text-slate-300">
                        <section>
                            <h3 class="mb-3 flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100">
                                <Repeat class="h-4 w-4 text-blue-600" /> La spesa passa da una voce all'altra
                            </h3>
                            <div class="flex flex-wrap items-center gap-2 text-xs font-semibold" data-testid="schema-cambia">
                                <span class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 dark:border-slate-700 dark:bg-slate-800">«Pulizie»</span>
                                <ArrowRight class="h-4 w-4 text-slate-400" />
                                <span class="rounded-lg border border-slate-900 px-3 py-2 text-slate-900 dark:border-slate-300 dark:text-slate-100">«Spese generali»</span>
                            </div>
                            <ol class="mt-3 list-decimal space-y-1.5 pl-5">
                                <li>Spunta le righe.</li>
                                <li>Scegli la «Nuova voce».</li>
                                <li>«Cambia la voce», poi «Conferma».</li>
                            </ol>
                            <ul class="mt-3 list-disc space-y-1.5 pl-5">
                                <li>Con la spesa si sposta il <strong>riparto</strong> fra i condòmini.</li>
                                <li>Le voci ammesse sono quelle dell'assegnazione.</li>
                                <li>Una gestione alla volta.</li>
                            </ul>
                        </section>
                    </TabsContent>

                    <!-- ── TOGLI LA VOCE ──────────────────────────────────────── -->
                    <TabsContent value="togli" class="space-y-6 text-sm text-slate-700 dark:text-slate-300">
                        <section>
                            <h3 class="mb-3 flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100">
                                <Undo2 class="h-4 w-4 text-amber-600" /> La riga torna senza voce
                            </h3>
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div class="rounded-lg border border-slate-200 p-3 dark:border-slate-800">
                                    <p class="mb-1 text-xs font-semibold text-slate-600 dark:text-slate-400">Una commissione</p>
                                    <p class="flex items-center gap-2"><Landmark class="h-4 w-4 shrink-0 text-slate-400" /><span>Sulle «Spese bancarie» di sistema</span></p>
                                </div>
                                <div class="rounded-lg border border-slate-200 p-3 dark:border-slate-800">
                                    <p class="mb-1 text-xs font-semibold text-slate-600 dark:text-slate-400">Uno storno</p>
                                    <p class="flex items-center gap-2"><Landmark class="h-4 w-4 shrink-0 text-slate-400" /><span>Sul conto della registrazione stornata</span></p>
                                </div>
                            </div>
                            <ul class="mt-3 list-disc space-y-1.5 pl-5">
                                <li>Torna nell'elenco di sopra.</li>
                                <li>Esce dal riparto.</li>
                            </ul>
                        </section>
                    </TabsContent>

                    <!-- ── FINO A QUANDO ──────────────────────────────────────── -->
                    <TabsContent value="quando" class="space-y-6 text-sm text-slate-700 dark:text-slate-300">
                        <section>
                            <h3 class="mb-3 flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100">
                                <Lock class="h-4 w-4 text-slate-600" /> Finché l'esercizio è aperto
                            </h3>
                            <ul class="space-y-1.5">
                                <li class="flex gap-2"><Check class="mt-0.5 h-4 w-4 shrink-0 text-emerald-600" /><span>Aperto: si cambia e si toglie</span></li>
                                <li class="flex gap-2"><X class="mt-0.5 h-4 w-4 shrink-0 text-slate-400" /><span>Chiuso: la voce resta com'è</span></li>
                            </ul>
                        </section>

                        <div class="flex items-start gap-3 rounded-lg bg-amber-50 p-4 dark:bg-amber-900/20">
                            <AlertTriangle class="mt-0.5 h-5 w-5 shrink-0 text-amber-600" />
                            <div class="space-y-1.5 text-xs text-amber-900 dark:text-amber-200">
                                <p><strong>Con il rendiconto già approvato</strong> si cambia lo stesso, e la conferma lo dice.</p>
                                <p>Il documento approvato non cambia: i conti del programma non coincidono più con lui.</p>
                                <p>Se sposta soldi fra i condòmini, va riportato in assemblea.</p>
                            </div>
                        </div>
                    </TabsContent>

                    <!-- ── CHE COSA RESTA ─────────────────────────────────────── -->
                    <TabsContent value="resta" class="space-y-6 text-sm text-slate-700 dark:text-slate-300">
                        <section>
                            <h3 class="mb-3 flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100">
                                <FileText class="h-4 w-4 text-indigo-600" /> La nota della riga
                            </h3>
                            <ul class="space-y-2">
                                <li class="rounded-lg border border-slate-200 px-3 py-2 text-xs dark:border-slate-800">«Voce cambiata il 14/11/2026 da Mario: era «Pulizie»»</li>
                                <li class="rounded-lg border border-slate-200 px-3 py-2 text-xs dark:border-slate-800">«Voce tolta il 14/11/2026 da Mario: era «Pulizie»»</li>
                            </ul>
                            <ul class="mt-3 list-disc space-y-1.5 pl-5">
                                <li>Si legge nella scheda della registrazione.</li>
                                <li>Stesso importo, stesso lato: la partita doppia non cambia.</li>
                            </ul>
                        </section>
                    </TabsContent>
                </Tabs>
            </div>
        </SheetContent>
    </Sheet>
</template>
