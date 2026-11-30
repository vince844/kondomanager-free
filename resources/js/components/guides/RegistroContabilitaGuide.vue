<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La guida del registro di contabilità, nella finestra che si apre di lato, a schede come le guide dei movimenti: che cosa c'è e che cosa no, come si
 * arriva al saldo e perché può non coincidere con la banca, le due date, le due stampe. Le tre schede della pagina restano brevi: il resto sta qui, a
 * schema. Ogni frase dice ciò che la pagina e il server fanno oggi.
 */
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { AlertTriangle, ArrowRight, BookOpenCheck, CalendarDays, Check, Info, Landmark, Printer, ShieldCheck, Users, X } from 'lucide-vue-next';

defineProps<{ open: boolean }>();
defineEmits(['update:open']);
</script>

<template>
    <Sheet :open="open" @update:open="$emit('update:open', $event)">
        <SheetContent class="w-full overflow-y-auto p-0 sm:w-[600px] sm:max-w-2xl" data-testid="guida-registro-contabilita">
            <div class="px-6 py-8">
                <SheetHeader class="mb-8">
                    <div class="mb-2 flex items-center gap-3">
                        <div class="rounded-lg bg-blue-100 p-2 text-blue-700 dark:bg-blue-900 dark:text-blue-300">
                            <BookOpenCheck class="h-6 w-6" />
                        </div>
                        <SheetTitle class="text-2xl font-extrabold tracking-tight">Guida: il registro di contabilità</SheetTitle>
                    </div>
                    <SheetDescription class="text-base text-slate-600 dark:text-slate-400">
                        Il denaro entrato e uscito nell'esercizio, riga per riga.
                    </SheetDescription>
                </SheetHeader>

                <Tabs default-value="cosa" class="w-full">
                    <TabsList class="mb-6 grid w-full grid-cols-4">
                        <TabsTrigger value="cosa">Cosa c'è</TabsTrigger>
                        <TabsTrigger value="saldo">Il saldo</TabsTrigger>
                        <TabsTrigger value="date">Le date</TabsTrigger>
                        <TabsTrigger value="stampe">Le stampe</TabsTrigger>
                    </TabsList>

                    <!-- ── COSA C'È ──────────────────────────────────────────── -->
                    <TabsContent value="cosa" class="space-y-6 text-sm text-slate-700 dark:text-slate-300">
                        <section>
                            <h3 class="mb-3 flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100">
                                <Landmark class="h-4 w-4 text-emerald-600" /> Solo denaro che si muove davvero
                            </h3>
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div class="rounded-lg border border-emerald-200 bg-emerald-50/60 p-3 dark:border-emerald-900 dark:bg-emerald-950/30">
                                    <p class="mb-2 text-xs font-semibold text-emerald-800 dark:text-emerald-300">Compare</p>
                                    <ul class="space-y-1.5">
                                        <li class="flex gap-2"><Check class="mt-0.5 h-4 w-4 shrink-0 text-emerald-600" /><span>Incassi e pagamenti di banca e contanti</span></li>
                                        <li class="flex gap-2"><Check class="mt-0.5 h-4 w-4 shrink-0 text-emerald-600" /><span>Spese bancarie e versamenti F24</span></li>
                                        <li class="flex gap-2"><Check class="mt-0.5 h-4 w-4 shrink-0 text-emerald-600" /><span>Un prelievo in contanti: due volte, uscita e entrata</span></li>
                                    </ul>
                                </div>
                                <div class="rounded-lg border border-slate-200 bg-slate-50 p-3 dark:border-slate-800 dark:bg-slate-900/40">
                                    <p class="mb-2 text-xs font-semibold text-slate-600 dark:text-slate-400">Non compare</p>
                                    <ul class="space-y-1.5">
                                        <li class="flex gap-2"><X class="mt-0.5 h-4 w-4 shrink-0 text-slate-400" /><span>L'accantonamento in un fondo: il denaro resta sul conto</span></li>
                                        <li class="flex gap-2"><X class="mt-0.5 h-4 w-4 shrink-0 text-slate-400" /><span>Le fatture non ancora pagate</span></li>
                                        <li class="flex gap-2"><X class="mt-0.5 h-4 w-4 shrink-0 text-slate-400" /><span>Le scritture in partita doppia</span></li>
                                    </ul>
                                </div>
                            </div>
                        </section>

                        <div class="flex items-start gap-3 rounded-lg bg-blue-50 p-4 dark:bg-blue-900/20">
                            <Info class="mt-0.5 h-5 w-5 shrink-0 text-blue-600" />
                            <div class="space-y-1 text-xs text-blue-900 dark:text-blue-200">
                                <p><strong>È il registro che chiede la legge</strong> (art. 1130, comma 1, n. 7 c.c.).</p>
                                <p>La partita doppia, con tutte le scritture, è nel <strong>Libro Giornale</strong>.</p>
                            </div>
                        </div>
                    </TabsContent>

                    <!-- ── IL SALDO ─────────────────────────────────────────── -->
                    <TabsContent value="saldo" class="space-y-6 text-sm text-slate-700 dark:text-slate-300">
                        <section>
                            <h3 class="mb-3 flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100">
                                <Landmark class="h-4 w-4 text-blue-600" /> Come si arriva al saldo
                            </h3>
                            <div class="flex flex-wrap items-center gap-2 text-center text-xs font-semibold" data-testid="formula-saldo">
                                <span class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 dark:border-slate-700 dark:bg-slate-800">Riporto</span>
                                <span class="text-slate-400">+</span>
                                <span class="rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/30 dark:text-emerald-300">Entrate</span>
                                <span class="text-slate-400">−</span>
                                <span class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-rose-800 dark:border-rose-900 dark:bg-rose-950/30 dark:text-rose-300">Uscite</span>
                                <span class="text-slate-400">=</span>
                                <span class="rounded-lg border border-slate-900 px-3 py-2 text-slate-900 dark:border-slate-300 dark:text-slate-100">Saldo</span>
                            </div>
                            <ul class="mt-3 list-disc space-y-1.5 pl-5">
                                <li><strong>Riporto</strong>: la cassa all'inizio dell'esercizio, come la lasciano i registri degli anni prima.</li>
                                <li>Nel primo esercizio è il <strong>saldo di apertura</strong>: non è un'entrata.</li>
                                <li>Sono sommate tutte le casse vere; con il filtro, <strong>solo quella scelta</strong>.</li>
                            </ul>
                        </section>

                        <div class="flex items-start gap-3 rounded-lg bg-amber-50 p-4 dark:bg-amber-900/20">
                            <AlertTriangle class="mt-0.5 h-5 w-5 shrink-0 text-amber-600" />
                            <div class="space-y-1.5 text-xs text-amber-900 dark:text-amber-200">
                                <p><strong>Se non coincide con la banca</strong></p>
                                <p>Un movimento con la data di un altro anno conta nel registro dell'esercizio in cui è scritto, una volta sola.</p>
                                <p>Per l'estratto conto a una data vale il saldo della cassa nella <strong>situazione patrimoniale</strong>, che taglia per data.</p>
                            </div>
                        </div>
                    </TabsContent>

                    <!-- ── LE DATE ──────────────────────────────────────────── -->
                    <TabsContent value="date" class="space-y-6 text-sm text-slate-700 dark:text-slate-300">
                        <section>
                            <h3 class="mb-3 flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100">
                                <CalendarDays class="h-4 w-4 text-amber-600" /> Due date per ogni riga
                            </h3>
                            <div class="flex flex-wrap items-center gap-2">
                                <div class="rounded-lg border border-slate-200 px-3 py-2 dark:border-slate-700">
                                    <p class="text-xs font-semibold">Data del movimento</p>
                                    <p class="text-xs text-slate-500">ordina il registro</p>
                                </div>
                                <ArrowRight class="h-4 w-4 text-slate-400" />
                                <span class="rounded-md border border-slate-200 bg-slate-50 px-2 py-0.5 text-xs dark:border-slate-700 dark:bg-slate-800">entro 30 giorni</span>
                                <ArrowRight class="h-4 w-4 text-slate-400" />
                                <div class="rounded-lg border border-slate-200 px-3 py-2 dark:border-slate-700">
                                    <p class="text-xs font-semibold">Data di annotazione</p>
                                    <p class="text-xs text-slate-500">quando l'hai scritto</p>
                                </div>
                            </div>
                        </section>

                        <div class="flex items-start gap-3 rounded-lg bg-amber-50 p-4 dark:bg-amber-900/20">
                            <AlertTriangle class="mt-0.5 h-5 w-5 shrink-0 text-amber-600" />
                            <p class="text-xs text-amber-900 dark:text-amber-200">
                                <strong>Un ritardo oltre i trenta giorni è segnalato</strong> sulla riga: la norma dà trenta giorni.
                            </p>
                        </div>
                    </TabsContent>

                    <!-- ── LE STAMPE ────────────────────────────────────────── -->
                    <TabsContent value="stampe" class="space-y-3 text-sm text-slate-700 dark:text-slate-300">
                        <h3 class="mb-3 flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100">
                            <Printer class="h-4 w-4 text-indigo-600" /> Si sceglie ogni volta
                        </h3>
                        <div class="rounded-lg border border-slate-200 p-4 dark:border-slate-800">
                            <p class="flex items-center gap-2 font-semibold text-slate-900 dark:text-slate-100">
                                <Users class="h-4 w-4 text-slate-500" /> «Stampa per l'assemblea»
                                <span class="ml-auto rounded-md border border-emerald-200 bg-emerald-50 px-2 py-0.5 text-xs font-medium text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/30 dark:text-emerald-300">Per i condòmini</span>
                            </p>
                            <p class="mt-1 text-xs text-slate-500">Le date dei movimenti, come chiede la norma.</p>
                        </div>
                        <div class="rounded-lg border border-slate-200 p-4 dark:border-slate-800">
                            <p class="flex items-center gap-2 font-semibold text-slate-900 dark:text-slate-100">
                                <ShieldCheck class="h-4 w-4 text-slate-500" /> «Copia di controllo»
                                <span class="ml-auto rounded-md border border-amber-200 bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-800 dark:border-amber-900 dark:bg-amber-950/30 dark:text-amber-200">Solo per te</span>
                            </p>
                            <p class="mt-1 text-xs text-slate-500">Aggiunge le date di annotazione e i ritardi oltre i trenta giorni.</p>
                        </div>
                    </TabsContent>
                </Tabs>
            </div>
        </SheetContent>
    </Sheet>
</template>
