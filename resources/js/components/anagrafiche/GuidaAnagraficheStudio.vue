<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed } from 'vue';
import { trans } from 'laravel-vue-i18n';
import {
    Building2,
    CalendarClock,
    CheckCheck,
    ChevronRight,
    Contact,
    FileText,
    Gavel,
    IdCard,
    Inbox,
    Mail,
    Search,
    ShieldCheck,
    UploadCloud,
    User,
} from 'lucide-vue-next';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';

const props = defineProps<{
    open: boolean;
    variante: 'elenco' | 'nuova' | 'modifica' | 'scheda' | 'documenti' | 'assemblee';
    limiteFile?: string;
}>();

defineEmits<{
    (e: 'update:open', valore: boolean): void;
}>();

const dataGuida = computed(() => {
    if (props.variante === 'nuova') return 'nuova-anagrafica-studio';
    if (props.variante === 'modifica') return 'modifica-anagrafica-studio';
    if (props.variante === 'scheda') return 'scheda-anagrafica-studio';
    if (props.variante === 'documenti') return 'documenti-anagrafica-studio';
    if (props.variante === 'assemblee') return 'assemblee-anagrafica-studio';
    return 'elenco-anagrafiche-studio';
});

const titolo = computed(() => {
    if (props.variante === 'nuova') return 'Guida: nuova anagrafica';
    if (props.variante === 'modifica') return 'Guida: modifica anagrafica';
    if (props.variante === 'scheda') return 'Guida: la scheda della persona';
    if (props.variante === 'documenti') return 'Guida: i documenti della persona';
    if (props.variante === 'assemblee') return 'Guida: le assemblee della persona';
    return 'Guida: le anagrafiche';
});

const descrizione = computed(() => {
    if (props.variante === 'nuova') {
        return 'Riferimento rapido per registrare una nuova persona nella rubrica dello studio.';
    }
    if (props.variante === 'modifica') {
        return 'Riferimento rapido per aggiornare recapiti, convocazione assemblee, documento e condomini.';
    }
    if (props.variante === 'scheda') {
        return 'Riferimento rapido per recapiti, convocazioni, unità immobiliari, area riservata e linguette.';
    }
    if (props.variante === 'documenti') {
        return 'Documenti archiviati sulla scheda di questa persona.';
    }
    if (props.variante === 'assemblee') {
        return 'Le assemblee in cui è convocata.';
    }
    return 'Riferimento rapido per cercare persone, filtrare per condominio e gestire la rubrica dello studio.';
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
                            <User class="size-5" aria-hidden="true" />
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
                            <Search class="size-4" aria-hidden="true" />
                            Ricerca, filtri e ordinamento
                        </h3>
                        <div class="rounded-xl border border-border bg-muted/40 p-4">
                            <ul class="space-y-2.5 text-[13px] leading-relaxed">
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Filtra per nome o condominio:</strong> la ricerca per nome si applica automaticamente; dal menu «Tutti i condomini» puoi selezionare uno o più stabili insieme e rimuoverli dai chip sotto la barra.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Senza unità:</strong> le persone collegate a un condominio senza un’unità ricevono ancora ciò che va a tutti.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Ordinamento:</strong> dal menu a destra puoi ordinare l’elenco per nome o per indirizzo nei due versi.</span>
                                </li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h3 class="mb-2.5 flex items-center gap-2 text-base font-semibold text-foreground">
                            <Contact class="size-4" aria-hidden="true" />
                            Scheda persona, condomini e azioni
                        </h3>
                        <div class="rounded-xl border border-border bg-muted/40 p-4">
                            <ul class="space-y-2.5 text-[13px] leading-relaxed">
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Aprire la scheda:</strong> clicca sul nome per vedere recapiti, PEC, convocazioni, unità, documenti e assemblee della persona.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Condomini in fondo alla card:</strong> clicca sul nome del condominio per entrare nel gestionale, oppure su «N condomini» per aprire il cassetto laterale.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Menu «…»:</strong> apre la modifica oppure l’eliminazione (bloccata se la persona è collegata a stabili, passaggi o accordi).</span>
                                </li>
                            </ul>
                        </div>
                    </section>

                    <!-- Le azioni in blocco (decisione 943): il blocco nuovo, in fondo. -->
                    <section data-guida-blocco>
                        <h3 class="mb-2.5 flex items-center gap-2 text-base font-semibold text-foreground">
                            <CheckCheck class="size-4" aria-hidden="true" />
                            Più anagrafiche insieme
                        </h3>
                        <div class="rounded-xl border border-border bg-muted/40 p-4">
                            <ul class="space-y-2.5 text-[13px] leading-relaxed">
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Seleziona:</strong> dalla casella di ogni card, o tutte quelle della pagina con la casella accanto alla ricerca. Al posto dei filtri compaiono le azioni.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Aggiungi a un condominio:</strong> le persone tengono i condomini che hanno; chi c'è già resta com'è.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Togli da un condominio:</strong> solo per chi lì non ha unità, quote o saldi; le unità passano con un passaggio di proprietà.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Scrivi una comunicazione:</strong> apre «Nuova comunicazione» con le persone già fra i destinatari.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Excel, CSV e Stampa:</strong> nome, codice fiscale, contatti e condomini delle persone scelte; nella stampa scegli le colonne e il foglio. Per tutto l'elenco, con i filtri di ora, c'è «Esporta» in alto.</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Dopo un'azione:</strong> la selezione resta, per farne un'altra sulle stesse persone; il messaggio dice per chi non si è fatta e perché.</span>
                                </li>
                            </ul>
                        </div>
                    </section>
                </div>

                <!-- Guida Nuova / Modifica -->
                <div v-else-if="variante === 'nuova' || variante === 'modifica'" class="space-y-6 text-sm text-foreground/85">
                    <section>
                        <h3 class="mb-2.5 flex items-center gap-2 text-base font-semibold text-foreground">
                            <Contact class="size-4" aria-hidden="true" />
                            Rubrica e convocazione assemblee
                        </h3>
                        <div class="rounded-xl border border-border bg-muted/40 p-4">
                            <ul class="space-y-2.5 text-[13px] leading-relaxed">
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span>{{ trans('anagrafiche.guides.centralized_book_desc') }}</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span>{{ trans('anagrafiche.guides.come_si_convoca_desc') }}</span>
                                </li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h3 class="mb-2.5 flex items-center gap-2 text-base font-semibold text-foreground">
                            <Building2 class="size-4" aria-hidden="true" />
                            Condomini associati
                        </h3>
                        <div class="rounded-xl border border-border bg-muted/40 p-4">
                            <ul class="space-y-2.5 text-[13px] leading-relaxed">
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span>{{ trans('anagrafiche.guides.building_link_desc') }}</span>
                                </li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h3 class="mb-2.5 flex items-center gap-2 text-base font-semibold text-foreground">
                            <IdCard class="size-4" aria-hidden="true" />
                            Dati fiscali e documento
                        </h3>
                        <div class="rounded-xl border border-border bg-muted/40 p-4">
                            <ul class="space-y-2.5 text-[13px] leading-relaxed">
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span>{{ trans('anagrafiche.guides.fiscal_data_desc') }}</span>
                                </li>
                            </ul>
                        </div>
                    </section>
                </div>

                <!-- Guida Documenti -->
                <div v-else-if="variante === 'documenti'" class="space-y-6 text-sm text-foreground/85">
                    <section>
                        <h3 class="mb-2.5 flex items-center gap-2 text-base font-semibold text-foreground">
                            <FileText class="size-4" aria-hidden="true" />
                            Documenti della persona
                        </h3>
                        <div class="rounded-xl border border-border bg-muted/40 p-4">
                            <ul class="space-y-2.5 text-[13px] leading-relaxed">
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span>Copia del documento d'identità, deleghe, contratti: quello che riguarda questa persona e non il condominio.</span>
                                </li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h3 class="mb-2.5 flex items-center gap-2 text-base font-semibold text-foreground">
                            <UploadCloud class="size-4" aria-hidden="true" />
                            Solo PDF
                        </h3>
                        <div class="rounded-xl border border-border bg-muted/40 p-4">
                            <ul class="space-y-2.5 text-[13px] leading-relaxed">
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span>Il file deve essere un PDF e non superare {{ limiteFile }}: è il limite che accetta questo server, non una scelta della schermata.</span>
                                </li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h3 class="mb-2.5 flex items-center gap-2 text-base font-semibold text-foreground">
                            <Inbox class="size-4" aria-hidden="true" />
                            Pubblicato o no
                        </h3>
                        <div class="rounded-xl border border-border bg-muted/40 p-4">
                            <ul class="space-y-2.5 text-[13px] leading-relaxed">
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span>Un documento non pubblicato resta archiviato ma la persona non lo vede nella sua area riservata.</span>
                                </li>
                            </ul>
                        </div>
                    </section>
                </div>

                <!-- Guida Assemblee -->
                <div v-else-if="variante === 'assemblee'" class="space-y-6 text-sm text-foreground/85">
                    <section>
                        <h3 class="mb-2.5 flex items-center gap-2 text-base font-semibold text-foreground">
                            <Gavel class="size-4" aria-hidden="true" />
                            Le sue assemblee
                        </h3>
                        <div class="rounded-xl border border-border bg-muted/40 p-4">
                            <ul class="space-y-2.5 text-[13px] leading-relaxed">
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span>Tutte le assemblee in cui è convocata, di ogni condominio, con ciò che la riguarda.</span>
                                </li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h3 class="mb-2.5 flex items-center gap-2 text-base font-semibold text-foreground">
                            <CalendarClock class="size-4" aria-hidden="true" />
                            Può impugnare
                        </h3>
                        <div class="rounded-xl border border-border bg-muted/40 p-4">
                            <ul class="space-y-2.5 text-[13px] leading-relaxed">
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span>Finché corre il termine di trenta giorni, l'assemblea è segnata in ambra.</span>
                                </li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h3 class="mb-2.5 flex items-center gap-2 text-base font-semibold text-foreground">
                            <Mail class="size-4" aria-hidden="true" />
                            Solo lo studio
                        </h3>
                        <div class="rounded-xl border border-border bg-muted/40 p-4">
                            <ul class="space-y-2.5 text-[13px] leading-relaxed">
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span>La persona non la vede nel suo portale.</span>
                                </li>
                            </ul>
                        </div>
                    </section>
                </div>

                <!-- Guida Scheda -->
                <div v-else class="space-y-6 text-sm text-foreground/85">
                    <section>
                        <h3 class="mb-2.5 flex items-center gap-2 text-base font-semibold text-foreground">
                            <Contact class="size-4" aria-hidden="true" />
                            Recapiti e contatti
                        </h3>
                        <div class="rounded-xl border border-border bg-muted/40 p-4">
                            <ul class="space-y-2.5 text-[13px] leading-relaxed">
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span>Indirizzo, telefoni e caselle di posta della persona; «Come si convoca» dice il mezzo delle convocazioni e il giorno in cui ti ha comunicato la PEC. Il pulsante «Modifica dati» (sul telefono la matita in alto) apre il modulo per aggiornarli.</span>
                                </li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h3 class="mb-2.5 flex items-center gap-2 text-base font-semibold text-foreground">
                            <Building2 class="size-4" aria-hidden="true" />
                            Stabili, unità e linguette
                        </h3>
                        <div class="rounded-xl border border-border bg-muted/40 p-4">
                            <ul class="space-y-2.5 text-[13px] leading-relaxed">
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Unità immobiliari:</strong> elenca stabile, ruolo, quota e date; i legami chiusi restano visibili con il badge «non attivo».</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Linguette:</strong> in alto, sul telefono in fondo allo schermo; passa a «Documenti» per gli allegati della persona e ad «Assemblee» per convocazioni, voti e impugnazioni.</span>
                                </li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h3 class="mb-2.5 flex items-center gap-2 text-base font-semibold text-foreground">
                            <ShieldCheck class="size-4" aria-hidden="true" />
                            Area riservata e documento
                        </h3>
                        <div class="rounded-xl border border-border bg-muted/40 p-4">
                            <ul class="space-y-2.5 text-[13px] leading-relaxed">
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Area riservata:</strong> indica se la persona ha un accesso al portale; l’account si collega dalla sezione «Utenti».</span>
                                </li>
                                <li class="flex gap-2">
                                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span><strong>Documento d’identità:</strong> tipo, numero e scadenza del documento registrato.</span>
                                </li>
                            </ul>
                        </div>
                    </section>
                </div>
            </div>
        </SheetContent>
    </Sheet>
</template>
