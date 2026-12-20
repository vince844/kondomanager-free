<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Il cassetto dell'esito dell'invio (Coda 945, decisioni 991 e 992; bozza approvata il 04/12/2026,
 * `docs/design/inviti_esito_cassetto_bozza.jpg`). Si apre da solo a destra, sopra l'elenco, quando qualcuno è rimasto fuori,
 * come «Sei mesi per agire»; «Chiudi» lo chiude e l'elenco resta pulito.
 *
 * - In alto quanti inviti sono partiti e quanti indirizzi sono rimasti fuori, e la riga che dice dove guardare.
 * - «Rimasti fuori»: per ogni indirizzo il badge, il perché e, per chi ha già un account con la scheda in Rubrica, «Apri la
 *   scheda». Niente rosso: non è un errore di chi ha scritto, è com'è andata.
 * - «Partiti»: per ogni indirizzo quando scade l'invito, e se si è rinnovato.
 *
 * Le parole sono in `lib/inviti/esitoInvio.ts`.
 */
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { ChevronRight, Send, X } from 'lucide-vue-next';
import BadgeElenco from '@/components/BadgeElenco.vue';
import { Sheet, SheetClose, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { descrizioneDellEsito, titoloDellEsito, voceFuori, vocePartito, type EsitoInvio } from '@/lib/inviti/esitoInvio';
import { CROCETTA } from '@/lib/finestre/pulsanti';

const props = defineProps<{ open: boolean; esito: EsitoInvio }>();
defineEmits<{ (e: 'update:open', aperto: boolean): void }>();

const TONI = {
    ambra: 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-800/60 dark:bg-amber-950/40 dark:text-amber-300',
    neutro: 'border-border bg-muted/60 text-foreground/80',
    verde: 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-800/60 dark:bg-emerald-950/40 dark:text-emerald-300',
} as const;

const fuori = computed(() => props.esito.fuori.map((voce) => ({ email: voce.email, motivo: voce.motivo, ...voceFuori(voce) })));
const partiti = computed(() => props.esito.partiti.map((voce) => ({ email: voce.email, ...vocePartito(voce) })));
</script>

<template>
    <Sheet :open="open" @update:open="$emit('update:open', $event)">
        <!-- Il pulsante di serie del cassetto (la sola «X») lascia il posto a «Chiudi» scritto per intero. -->
        <SheetContent class="w-full gap-0 overflow-y-auto p-0 sm:w-[600px] sm:max-w-2xl [&>button:last-child]:hidden" data-cassetto-esito-invio>
            <SheetHeader class="space-y-0 border-b border-slate-100 px-6 py-5 text-left dark:border-slate-800">
                <div class="flex items-start justify-between gap-3">
                    <div class="flex min-w-0 items-center gap-2">
                        <div class="shrink-0 rounded-lg bg-amber-100 p-1.5 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300">
                            <Send class="h-4 w-4" aria-hidden="true" />
                        </div>
                        <SheetTitle data-esito-titolo class="text-lg font-bold text-slate-900 dark:text-white">{{ titoloDellEsito(esito) }}</SheetTitle>
                    </div>
                    <SheetClose data-azione="chiudi-esito" :class="CROCETTA"><X class="size-4" aria-hidden="true" /><span class="sr-only">Chiudi</span></SheetClose>
                </div>
                <SheetDescription class="mt-1.5 text-sm text-slate-500 dark:text-slate-400">{{ descrizioneDellEsito(esito) }}</SheetDescription>
            </SheetHeader>

            <div class="space-y-6 px-6 py-5">
                <section v-if="fuori.length > 0" data-sezione-esito="fuori" class="space-y-2.5">
                    <h3 class="flex items-center gap-2 text-xs font-semibold text-muted-foreground">
                        <span>Rimasti fuori</span>
                        <span class="tabular-nums">{{ fuori.length }}</span>
                    </h3>
                    <div
                        v-for="riga in fuori"
                        :key="riga.email"
                        :data-indirizzo-fuori="riga.motivo"
                        class="flex flex-col gap-2 rounded-xl border border-border bg-card px-4 py-3 shadow-2xs sm:flex-row sm:items-center sm:gap-3"
                    >
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                <span class="min-w-0 text-sm font-semibold break-words text-foreground">{{ riga.email }}</span>
                                <BadgeElenco
                                    data-badge-esito
                                    :class="TONI[riga.tono]"
                                >
                                    {{ riga.badge }}
                                </BadgeElenco>
                            </div>
                            <p class="mt-1 text-[13px] text-muted-foreground">{{ riga.testo }}</p>
                        </div>
                        <Link
                            v-if="riga.azione"
                            :href="riga.azione.href"
                            data-azione="apri-scheda"
                            class="inline-flex h-[30px] shrink-0 items-center gap-1.5 self-start rounded-lg border border-neutral-300 bg-card px-2.5 text-xs font-semibold text-foreground shadow-2xs transition-colors hover:bg-muted/70 sm:self-auto dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700"
                        >
                            <span>{{ riga.azione.etichetta }}</span>
                            <ChevronRight class="size-3.5 shrink-0" aria-hidden="true" />
                        </Link>
                    </div>
                </section>

                <section v-if="partiti.length > 0" data-sezione-esito="partiti" class="space-y-2.5">
                    <h3 class="flex items-center gap-2 text-xs font-semibold text-muted-foreground">
                        <span>Partiti</span>
                        <span class="tabular-nums">{{ partiti.length }}</span>
                    </h3>
                    <div
                        v-for="riga in partiti"
                        :key="riga.email"
                        data-indirizzo-partito
                        class="rounded-xl border border-border bg-card px-4 py-3 shadow-2xs"
                    >
                        <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                            <span class="min-w-0 text-sm font-semibold break-words text-foreground">{{ riga.email }}</span>
                            <BadgeElenco
                                data-badge-esito
                                :class="TONI.verde"
                            >
                                {{ riga.badge }}
                            </BadgeElenco>
                        </div>
                        <p class="mt-1 text-[13px] text-muted-foreground">{{ riga.testo }}</p>
                    </div>
                </section>
            </div>
        </SheetContent>
    </Sheet>
</template>
