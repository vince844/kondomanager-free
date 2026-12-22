<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { Building2, ChevronRight, FileText, SlidersHorizontal, Wrench } from 'lucide-vue-next';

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
            data-guida="nuova-segnalazione-studio"
        >
            <div class="px-6 py-8">
                <SheetHeader class="mb-7">
                    <div class="mb-2 flex items-center gap-3">
                        <div class="rounded-lg bg-neutral-950 p-2 text-white dark:bg-white dark:text-neutral-950">
                            <Wrench class="size-5" aria-hidden="true" />
                        </div>
                        <SheetTitle class="text-xl font-bold tracking-tight">
                            Guida: nuova segnalazione
                        </SheetTitle>
                    </div>
                    <SheetDescription class="text-sm text-muted-foreground">
                        Come compilare una segnalazione chiara per condòmini, collaboratori e ditte incaricate.
                    </SheetDescription>
                </SheetHeader>

                <div class="space-y-6 text-sm text-foreground/85">
                    <section>
                        <h3 class="mb-2.5 flex items-center gap-2 text-base font-semibold text-foreground">
                            <FileText class="size-4" aria-hidden="true" />
                            Testo formattato e allegati
                        </h3>
                        <div class="rounded-xl border border-border bg-muted/40 p-4">
                            <ul class="space-y-2.5 text-[13px] leading-relaxed">
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Testo strutturato:</strong> usa grassetto, elenchi puntati o titoli per dividere l’esito del sopralluogo dalle indicazioni pratiche per i condòmini.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Allegati:</strong> puoi caricare foto del guasto o preventivi in PDF direttamente in creazione.</span>
                                </li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h3 class="mb-2.5 flex items-center gap-2 text-base font-semibold text-foreground">
                            <Building2 class="size-4" aria-hidden="true" />
                            Condominio e persone coinvolte
                        </h3>
                        <div class="rounded-xl border border-border bg-muted/40 p-4">
                            <ul class="space-y-2.5 text-[13px] leading-relaxed">
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span>Ogni segnalazione riguarda un solo condominio. Se lasci vuoto «Persone coinvolte», la scheda pubblicata sarà visibile a tutto il palazzo.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span>Se scegli una o più persone specifiche, la segnalazione resta riservata allo studio e ai destinatari indicati.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Dove:</strong> la parte del palazzo, facoltativa. Nel portale la sceglie chi la manda: Lucia aveva scelto «Appartamento» (nel portale «Casa mia») per una macchia che viene dal tetto: scegli «Tetto e facciata», e il portale di Lucia lo dice sotto il titolo.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Altro:</strong> con «Altro» compare «Dove, a parole», facoltativo. Paolo segnala il tubo della caldaia, sceglie «Altro» e scrive «locale caldaia»: lo studio legge «Altro: locale caldaia».</span>
                                </li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h3 class="mb-2.5 flex items-center gap-2 text-base font-semibold text-foreground">
                            <SlidersHorizontal class="size-4" aria-hidden="true" />
                            Gestione operativa e visibilità
                        </h3>
                        <div class="rounded-xl border border-border bg-muted/40 p-4">
                            <ul class="space-y-2.5 text-[13px] leading-relaxed">
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Pubblicata o Bozza:</strong> in «Bozza» resta interna allo studio finché non decidi di pubblicarla; in «Pubblicata» compare subito nel portale, e l'avviso parte per email ai destinatari che lo ricevono.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Commenti in moderazione:</strong> se attivo, le risposte dei condòmini restano in attesa di approvazione prima di diventare visibili.</span>
                                </li>
                            </ul>
                        </div>
                    </section>
                </div>
            </div>
        </SheetContent>
    </Sheet>
</template>
