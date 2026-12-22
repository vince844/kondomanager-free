<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { CheckCheck, ChevronRight, Eye, Megaphone, ShieldAlert, ShieldCheck } from 'lucide-vue-next';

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
            data-guida="bacheca-studio"
        >
            <div class="px-6 py-8">
                <SheetHeader class="mb-7">
                    <div class="mb-2 flex items-center gap-3">
                        <div class="rounded-lg bg-neutral-950 p-2 text-white dark:bg-white dark:text-neutral-950">
                            <Megaphone class="size-5" aria-hidden="true" />
                        </div>
                        <SheetTitle class="text-xl font-bold tracking-tight">
                            Guida: bacheca e comunicazioni
                        </SheetTitle>
                    </div>
                    <SheetDescription class="text-sm text-muted-foreground">
                        Avvisi inviati ai condomini o a singoli destinatari, con approvazione, programmazione, prese visione e discussione controllata.
                    </SheetDescription>
                </SheetHeader>

                <div class="space-y-8 text-sm text-slate-700 dark:text-slate-300">
                    <section>
                        <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white">
                            <ShieldCheck class="h-4 w-4" aria-hidden="true" />
                            Stati e approvazione
                        </h3>
                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                            <ul class="space-y-2.5">
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" aria-hidden="true" />
                                    <span><strong>Pubblicata:</strong> visibile in bacheca ai destinatari; le email dell'avviso sono partite a chi lo riceve.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" aria-hidden="true" />
                                    <span><strong>Programmata:</strong> approvata con data e ora di uscita automatica. Dal menu azioni («···») puoi togliere l’approvazione: con conferma viene rimossa anche la data programmata.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" aria-hidden="true" />
                                    <span><strong>Da approvare:</strong> raccoglie le comunicazioni in attesa di via libera; dal menu azioni («···») o dalla scheda puoi approvarle e pubblicarle subito (con conferma).</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" aria-hidden="true" />
                                    <span><strong>Privata:</strong> visibile solo allo studio e ai destinatari esplicitamente selezionati.</span>
                                </li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white">
                            <Eye class="h-4 w-4" aria-hidden="true" />
                            Aperture, conferme e moderazione
                        </h3>
                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                            <ul class="space-y-2.5">
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" aria-hidden="true" />
                                    <span><strong>Aperture:</strong> indica quanti destinatari hanno aperto la comunicazione dal portale.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" aria-hidden="true" />
                                    <span><strong>Conferme:</strong> compare quando hai richiesto «Leggi e conferma», mostrando quanti condòmini hanno confermato la presa visione.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" aria-hidden="true" />
                                    <span><strong>Da moderare:</strong> segnala commenti o allegati in attesa della tua approvazione senza dover aprire ogni riga.</span>
                                </li>
                            </ul>
                        </div>
                    </section>

                    <!-- Le azioni in blocco (decisione 946): il blocco nuovo, in fondo. -->
                    <section data-guida-blocco>
                        <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white">
                            <CheckCheck class="h-4 w-4" aria-hidden="true" />
                            Più comunicazioni insieme
                        </h3>
                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                            <ul class="space-y-2.5">
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" aria-hidden="true" />
                                    <span><strong>Seleziona:</strong> dalla casella di ogni card, o tutte quelle della pagina con la casella accanto alla ricerca. Al posto dei filtri compaiono le azioni.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" aria-hidden="true" />
                                    <span><strong>Approva:</strong> c'è se almeno una è da approvare; prima la conferma dice quante escono, e partono le email dell'avviso come dalla card. Le altre scelte restano come sono.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" aria-hidden="true" />
                                    <span><strong>In evidenza:</strong> mette o toglie il segno a tutte le scelte.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" aria-hidden="true" />
                                    <span><strong>Elimina:</strong> con la conferma; si eliminano anche gli allegati.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" aria-hidden="true" />
                                    <span><strong>Dopo un'azione:</strong> la selezione resta, per farne un'altra sulle stesse comunicazioni.</span>
                                </li>
                            </ul>
                        </div>
                    </section>

                    <div class="flex gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 dark:border-amber-800 dark:bg-amber-900/20">
                        <ShieldAlert class="mt-0.5 h-5 w-5 shrink-0 text-amber-600 dark:text-amber-400" aria-hidden="true" />
                        <div class="text-[13px] leading-relaxed text-amber-900 dark:text-amber-200">
                            <strong>Nota sulle convocazioni:</strong> la bacheca affianca ma non sostituisce gli invii legali (PEC o raccomandata) delle convocazioni assembleari.
                        </div>
                    </div>
                </div>
            </div>
        </SheetContent>
    </Sheet>
</template>
