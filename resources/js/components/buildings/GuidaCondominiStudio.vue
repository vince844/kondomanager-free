<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed } from 'vue';
import { ArrowRight, Building2, CheckCheck, ChevronRight, FileText, MapPin, Search, Sparkles } from 'lucide-vue-next';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';

const props = defineProps<{
    open: boolean;
    variante: 'elenco' | 'nuovo' | 'modifica';
}>();

defineEmits<{
    (e: 'update:open', valore: boolean): void;
}>();

const dataGuida = computed(() => {
    if (props.variante === 'nuovo') return 'nuovo-condominio-studio';
    if (props.variante === 'modifica') return 'modifica-condominio-studio';
    return 'elenco-condomini-studio';
});

const titolo = computed(() => {
    if (props.variante === 'nuovo') return 'Guida: nuovo condominio';
    if (props.variante === 'modifica') return 'Guida: modifica condominio';
    return 'Guida: i condomini';
});

const descrizione = computed(() => {
    if (props.variante === 'nuovo') {
        return 'Riferimento rapido per registrare un nuovo stabile e avviarlo nel gestionale.';
    }
    if (props.variante === 'modifica') {
        return 'Riferimento rapido per aggiornare anagrafica, indirizzo ed estremi catastali del condominio.';
    }
    return 'Riferimento rapido per aprire i gestionali, cercare gli stabili e consultare le persone associate.';
});
</script>

<template>
    <Sheet :open="open" @update:open="$emit('update:open', $event)">
        <SheetContent
            class="w-full overflow-y-auto p-0 sm:w-[600px] sm:max-w-2xl"
            :data-guida="dataGuida"
        >
            <div class="px-6 py-8">
                <SheetHeader class="mb-7">
                    <div class="mb-2 flex items-center gap-3">
                        <div class="rounded-lg bg-neutral-950 p-2 text-white dark:bg-white dark:text-neutral-950">
                            <Building2 class="size-5" aria-hidden="true" />
                        </div>
                        <SheetTitle class="text-xl font-bold tracking-tight">
                            {{ titolo }}
                        </SheetTitle>
                    </div>
                    <SheetDescription class="text-sm text-muted-foreground">
                        {{ descrizione }}
                    </SheetDescription>
                </SheetHeader>

                <!-- Guida Elenco -->
                <div v-if="variante === 'elenco'" class="space-y-6 text-sm text-foreground/85">
                    <section>
                        <h3 class="mb-2.5 flex items-center gap-2 text-base font-semibold text-foreground">
                            <ArrowRight class="size-4" aria-hidden="true" />
                            Accesso rapido al gestionale
                        </h3>
                        <div class="rounded-xl border border-border bg-muted/40 p-4">
                            <ul class="space-y-2.5 text-[13px] leading-relaxed">
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Aprire un palazzo:</strong> clicca sul nome del condominio oppure su «Apri gestionale» per entrare in contabilità, rate, unità e bilanci.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Codice ed esercizio:</strong> accanto al nome trovi il codice identificativo; a destra vedi l’esercizio aperto in corso.</span>
                                </li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h3 class="mb-2.5 flex items-center gap-2 text-base font-semibold text-foreground">
                            <Search class="size-4" aria-hidden="true" />
                            Ricerca, persone e azioni
                        </h3>
                        <div class="rounded-xl border border-border bg-muted/40 p-4">
                            <ul class="space-y-2.5 text-[13px] leading-relaxed">
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Filtra e ordina:</strong> cerca per denominazione e scegli l’ordine per nome o per indirizzo.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Persone del palazzo:</strong> clicca sul conteggio in fondo alla card per aprire l’elenco con nomi e indirizzi.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Menu «···»:</strong> modifica i dati del condominio oppure eliminalo (se non ha movimenti contabili o rendiconti conservati).</span>
                                </li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h3 class="mb-2.5 flex items-center gap-2 text-base font-semibold text-foreground">
                            <Sparkles class="size-4" aria-hidden="true" />
                            Condominio di esempio
                        </h3>
                        <div class="rounded-xl border border-border bg-muted/40 p-4">
                            <ul class="space-y-2.5 text-[13px] leading-relaxed">
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Prova completa:</strong> crea un condominio dimostrativo già popolato con unità, tabelle, rate, incassi e fatture.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Rimozione sicura:</strong> puoi toglierlo in qualsiasi momento con doppia conferma, senza toccare gli altri condomini.</span>
                                </li>
                            </ul>
                        </div>
                    </section>

                    <!-- Le azioni in blocco (decisione 946): il blocco nuovo, in fondo. -->
                    <section data-guida-blocco>
                        <h3 class="mb-2.5 flex items-center gap-2 text-base font-semibold text-foreground">
                            <CheckCheck class="size-4" aria-hidden="true" />
                            Più condomini insieme
                        </h3>
                        <div class="rounded-xl border border-border bg-muted/40 p-4">
                            <ul class="space-y-2.5 text-[13px] leading-relaxed">
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Seleziona:</strong> dalla casella di ogni card, o tutti quelli della pagina con la casella accanto alla ricerca. Al posto dei filtri compaiono le azioni.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Scrivi una comunicazione:</strong> «Nuova comunicazione» si apre con i condomini scelti già fra i destinatari.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Excel, CSV e Stampa:</strong> nome, codice, codice fiscale, indirizzo, email e quante persone ha ognuno; nella stampa scegli le colonne e il foglio. Per tutto l'elenco, con i filtri di ora, c'è «Esporta» in alto.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Elimina:</strong> non c’è per più condomini insieme: ognuno porta la sua contabilità.</span>
                                </li>
                            </ul>
                        </div>
                    </section>
                </div>

                <!-- Guida Nuovo / Modifica -->
                <div v-else class="space-y-6 text-sm text-foreground/85">
                    <section>
                        <h3 class="mb-2.5 flex items-center gap-2 text-base font-semibold text-foreground">
                            <FileText class="size-4" aria-hidden="true" />
                            Dati obbligatori
                        </h3>
                        <div class="rounded-xl border border-border bg-muted/40 p-4">
                            <ul class="space-y-2.5 text-[13px] leading-relaxed">
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span>
                                        <strong>Campi con asterisco:</strong>
                                        {{
                                            variante === 'modifica'
                                                ? ' in modifica sono obbligatori denominazione e codice fiscale.'
                                                : ' in creazione sono obbligatori denominazione, codice fiscale e indirizzo.'
                                        }}
                                    </span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Codice fiscale univoco:</strong> identifica il palazzo nei documenti fiscali; se correggi un codice segnalato come già registrato, l’errore sparisce appena lo ritocchi.</span>
                                </li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h3 class="mb-2.5 flex items-center gap-2 text-base font-semibold text-foreground">
                            <MapPin class="size-4" aria-hidden="true" />
                            Estremi catastali e ricerca ISTAT
                        </h3>
                        <div class="rounded-xl border border-border bg-muted/40 p-4">
                            <ul class="space-y-2.5 text-[13px] leading-relaxed">
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Ricerca comune:</strong> la lente accanto a «Comune catasto» compila insieme il nome del comune e il relativo codice catastale.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Compilazione libera:</strong> puoi comunque scrivere o correggere comune e codice catastale a mano.</span>
                                </li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h3 class="mb-2.5 flex items-center gap-2 text-base font-semibold text-foreground">
                            <Building2 class="size-4" aria-hidden="true" />
                            Note interne e cronologia
                        </h3>
                        <div class="rounded-xl border border-border bg-muted/40 p-4">
                            <ul class="space-y-2.5 text-[13px] leading-relaxed">
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Solo studio:</strong> le note interne non compaiono nel portale dei condòmini e restano visibili solo ai collaboratori.</span>
                                </li>
                                <li v-if="variante === 'modifica'" class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Storia della scheda:</strong> il pulsante «Storia» in alto apre il registro delle modifiche fatte sul condominio.</span>
                                </li>
                            </ul>
                        </div>
                    </section>
                </div>
            </div>
        </SheetContent>
    </Sheet>
</template>
