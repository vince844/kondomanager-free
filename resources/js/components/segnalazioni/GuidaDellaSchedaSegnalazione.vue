<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { ChevronRight, ClipboardList, MessageSquare, ShieldCheck, SlidersHorizontal } from 'lucide-vue-next';

defineProps<{
    open: boolean;
}>();

defineEmits<{
    (e: 'update:open', valore: boolean): void;
}>();
</script>

<template>
    <Sheet :open="open" @update:open="$emit('update:open', $event)">
        <SheetContent
            class="w-full overflow-y-auto p-0 sm:w-[600px] sm:max-w-2xl"
            data-guida="scheda-segnalazione"
        >
            <div class="px-6 py-8">
                <SheetHeader class="mb-7">
                    <div class="mb-2 flex items-center gap-3">
                        <div class="rounded-lg bg-neutral-950 p-2 text-white dark:bg-white dark:text-neutral-950">
                            <ClipboardList class="size-5" aria-hidden="true" />
                        </div>
                        <SheetTitle class="text-xl font-bold tracking-tight">
                            Guida: la segnalazione
                        </SheetTitle>
                    </div>
                    <SheetDescription class="text-sm text-muted-foreground">
                        Come gestire stato, priorità, assegnazione, visibilità, commenti e allegati della pratica.
                    </SheetDescription>
                </SheetHeader>

                <div class="space-y-8 text-sm text-slate-700 dark:text-slate-300">
                    <section>
                        <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white">
                            <SlidersHorizontal class="h-4 w-4" aria-hidden="true" />
                            Aggiornamento rapido di stato, priorità e incarico
                        </h3>
                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                            <ul class="space-y-2.5">
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" aria-hidden="true" />
                                    <span><strong>Stato e priorità:</strong> si aggiornano direttamente dalla scheda senza aprire la pagina di modifica. Scegliendo «Chiusa», il gestionale chiede conferma prima di togliere la pratica dalle attività aperte.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" aria-hidden="true" />
                                    <span><strong>Dove:</strong> sotto il titolo, dopo la data, c’è la parte del palazzo scelta da chi l’ha mandata: Lucia Bianchi segnala «Il portone non chiude» e sceglie «Ingresso». Con «Altro» si legge anche il posto scritto a parole, per esempio «Altro: locale caldaia». Si corregge da «Modifica».</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" aria-hidden="true" />
                                    <span><strong>Assegnazione:</strong> indica chi nello studio segue la segnalazione. Con «Assegna a me» la prendi subito in carico.</span>
                                </li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white">
                            <ShieldCheck class="h-4 w-4" aria-hidden="true" />
                            Pubblicazione, riservatezza e blocco
                        </h3>
                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                            <ul class="space-y-2.5">
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" aria-hidden="true" />
                                    <span><strong>Approvazione:</strong> una segnalazione in attesa di approvazione resta visibile solo allo studio finché non la approvi dal banner in testa alla scheda.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" aria-hidden="true" />
                                    <span><strong>Privata:</strong> visibile solo allo studio e all’autore. Con «Rendi pubblica» la condividi con tutto il condominio dopo conferma.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" aria-hidden="true" />
                                    <span><strong>Blocco:</strong> dal menu azioni («···») puoi bloccare o sbloccare la segnalazione per impedire modifiche da parte dei condòmini.</span>
                                </li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white">
                            <MessageSquare class="h-4 w-4" aria-hidden="true" />
                            Commenti, allegati e assemblea
                        </h3>
                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                            <ul class="space-y-2.5">
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" aria-hidden="true" />
                                    <span><strong>Moderazione:</strong> quando la moderazione è attiva, un pallino ambra sulle schede Commenti o Allegati indica elementi dei condòmini in attesa di via libera.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" aria-hidden="true" />
                                    <span><strong>Da portare in assemblea:</strong> salva un promemoria collegato a questa segnalazione per il prossimo ordine del giorno del condominio.</span>
                                </li>
                            </ul>
                        </div>
                    </section>
                </div>
            </div>
        </SheetContent>
    </Sheet>
</template>
