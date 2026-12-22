<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { CheckCheck, ChevronRight, Clock, ShieldCheck, Wrench } from 'lucide-vue-next';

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
            data-guida="elenco-segnalazioni-studio"
        >
            <div class="px-6 py-8">
                <SheetHeader class="mb-7">
                    <div class="mb-2 flex items-center gap-3">
                        <div class="rounded-lg bg-neutral-950 p-2 text-white dark:bg-white dark:text-neutral-950">
                            <Wrench class="size-5" aria-hidden="true" />
                        </div>
                        <SheetTitle class="text-xl font-bold tracking-tight">
                            Guida: le segnalazioni
                        </SheetTitle>
                    </div>
                    <SheetDescription class="text-sm text-muted-foreground">
                        Riferimento rapido per seguire guasti, richieste dei condòmini, assegnazioni e moderazione dallo studio.
                    </SheetDescription>
                </SheetHeader>

                <div class="space-y-6 text-sm text-foreground/85">
                    <section>
                        <h3 class="mb-2.5 flex items-center gap-2 text-base font-semibold text-foreground">
                            <ShieldCheck class="size-4" aria-hidden="true" />
                            Barra degli stati e priorità
                        </h3>
                        <div class="rounded-xl border border-border bg-muted/40 p-4">
                            <ul class="space-y-2.5 text-[13px] leading-relaxed">
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Stati di lavorazione:</strong> filtra subito tra <em>Aperte</em>, <em>In lavorazione</em> e <em>Chiuse</em>, oppure passa alle schede <em>Da approvare</em> e <em>Bozze</em>.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Riquadri priorità cliccabili:</strong> clicca su <em>Urgenti</em>, <em>Priorità alta</em>, <em>media</em> o <em>bassa</em> per isolare le urgenze. Riclicca sul riquadro attivo per togliere il filtro.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Dove:</strong> nel piede di ogni riga, dopo il condominio, c’è la parte del palazzo scelta da chi l’ha mandata: «Il portone non chiude» di Lucia Bianchi dice «Ingresso». Con «Altro» c’è anche il posto scritto a parole, come «Altro: locale caldaia». Senza «Dove» non compare niente.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Seguita da e Solo private:</strong> la tendina «Seguita da» filtra le pratiche assegnate a te, quelle senza referente o quelle di un collaboratore; «Solo private» si combina con gli altri filtri.</span>
                                </li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h3 class="mb-2.5 flex items-center gap-2 text-base font-semibold text-foreground">
                            <Clock class="size-4" aria-hidden="true" />
                            Moderazione e azioni rapide
                        </h3>
                        <div class="rounded-xl border border-border bg-muted/40 p-4">
                            <ul class="space-y-2.5 text-[13px] leading-relaxed">
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Da moderare:</strong> il contatore ambra in fondo alla card segnala commenti o allegati dei condòmini in attesa di approvazione.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Menu azioni («···»):</strong> permette di aprire o modificare la scheda, approvare e pubblicare, bloccare/sbloccare o eliminare la segnalazione senza perdere i filtri attivi.</span>
                                </li>
                            </ul>
                        </div>
                    </section>

                    <!-- Le azioni in blocco (decisione 943): il blocco nuovo, in fondo. -->
                    <section data-guida-blocco>
                        <h3 class="mb-2.5 flex items-center gap-2 text-base font-semibold text-foreground">
                            <CheckCheck class="size-4" aria-hidden="true" />
                            Più segnalazioni insieme
                        </h3>
                        <div class="rounded-xl border border-border bg-muted/40 p-4">
                            <ul class="space-y-2.5 text-[13px] leading-relaxed">
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Seleziona:</strong> dalla casella di ogni card, o tutte quelle della pagina con la casella accanto alla ricerca. Al posto dei filtri compaiono le azioni.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Stato e priorità:</strong> come le azioni veloci della scheda; non parte nessuna email.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Assegna a:</strong> chi le riceve ha un avviso per ognuna, come dalla scheda.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Approva:</strong> c'è se almeno una è da approvare; chi l'ha mandata riceve l'email, se ha acceso l'avviso, come dalla scheda.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>In evidenza:</strong> mette o toglie il segno a tutte le scelte.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Elimina:</strong> con la conferma; si eliminano anche gli allegati.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Dopo un'azione:</strong> la selezione resta, per farne un'altra sulle stesse segnalazioni.</span>
                                </li>
                            </ul>
                        </div>
                    </section>
                </div>
            </div>
        </SheetContent>
    </Sheet>
</template>
