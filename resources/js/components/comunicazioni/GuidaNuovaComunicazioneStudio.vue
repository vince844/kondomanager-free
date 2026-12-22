<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { Building2, ChevronRight, FileText, Megaphone, SlidersHorizontal } from 'lucide-vue-next';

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
            data-guida="nuova-comunicazione-studio"
        >
            <div class="px-6 py-8">
                <SheetHeader class="mb-7">
                    <div class="mb-2 flex items-center gap-3">
                        <div class="rounded-lg bg-neutral-950 p-2 text-white dark:bg-white dark:text-neutral-950">
                            <Megaphone class="size-5" aria-hidden="true" />
                        </div>
                        <SheetTitle class="text-xl font-bold tracking-tight">
                            Guida: nuova comunicazione
                        </SheetTitle>
                    </div>
                    <SheetDescription class="text-sm text-muted-foreground">
                        Come preparare e inviare un avviso chiaro ai condòmini in bacheca.
                    </SheetDescription>
                </SheetHeader>

                <div class="space-y-6 text-sm text-foreground/85">
                    <section>
                        <h3 class="mb-2.5 flex items-center gap-2 text-base font-semibold text-foreground">
                            <FileText class="size-4" aria-hidden="true" />
                            Contenuto e allegati
                        </h3>
                        <div class="rounded-xl border border-border bg-muted/40 p-4">
                            <ul class="space-y-2.5 text-[13px] leading-relaxed">
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Testo strutturato:</strong> usa grassetto, titoli, elenchi o tabelle per mettere in evidenza date, fasce orarie e istruzioni operative.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Allegati:</strong> puoi unire avvisi in PDF, foto o documenti direttamente dalla sezione allegati.</span>
                                </li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h3 class="mb-2.5 flex items-center gap-2 text-base font-semibold text-foreground">
                            <Building2 class="size-4" aria-hidden="true" />
                            Destinatari (condomini e residenti)
                        </h3>
                        <div class="rounded-xl border border-border bg-muted/40 p-4">
                            <ul class="space-y-2.5 text-[13px] leading-relaxed">
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span>Puoi selezionare uno o più condomini. Lasciando vuoto «Residenti specifici», l’avviso pubblicato sarà visibile a tutti i condòmini dei palazzi scelti.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span>Se scegli uno o più residenti, la comunicazione resta riservata allo studio e alle persone selezionate.</span>
                                </li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h3 class="mb-2.5 flex items-center gap-2 text-base font-semibold text-foreground">
                            <SlidersHorizontal class="size-4" aria-hidden="true" />
                            Pubblicazione, programmazione e opzioni
                        </h3>
                        <div class="rounded-xl border border-border bg-muted/40 p-4">
                            <ul class="space-y-2.5 text-[13px] leading-relaxed">
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Pubblicata, Bozza o Programmata:</strong> pubblica subito in bacheca, salva in bozza per rileggere con calma, oppure imposta data e ora di uscita automatica.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Commenti e moderazione:</strong> se abiliti i commenti, la moderazione trattiene le risposte dei condòmini finché non le approvi.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Chiedi la presa visione:</strong> il condòmino trova «Ho letto» nel portale e riceve l’email «Comunicazione da confermare», se non ha spento quell’avviso. Se la accendi modificando una comunicazione già pubblicata, l’email parte quando salvi a chi la vede già e non ha ancora confermato.</span>
                                </li>
                            </ul>
                        </div>
                    </section>
                </div>
            </div>
        </SheetContent>
    </Sheet>
</template>
