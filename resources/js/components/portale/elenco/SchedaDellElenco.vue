<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La scheda di una voce negli elenchi del portale (tappa 14): la bacheca, le segnalazioni e l'agenda hanno la stessa forma.
 *
 * - **Sul computer** una riga: il quadratino della data, il titolo con una riga di testo, i badge a destra; sotto, il piede grigio con i passi
 *   a sinistra e i numeri o le azioni a destra.
 * - **Sul telefono** il titolo accanto alla data, il testo su due righe, poi i badge. Il piede è aperto, o chiuso dietro «Dettagli»
 *   (`piedeAlTelefono`, scelta 10: chiuso nella bacheca e nell'agenda, aperto nelle segnalazioni).
 * - «In evidenza» sta accanto al titolo, con la stella ambra, come nella card dello studio.
 * - `#corpo` (facoltativo, tappa 15): un corpo fra la riga e il piede, per le schede che mostrano più di una riga di testo (l'assemblea in arrivo,
 *   con le convocazioni e l'ordine del giorno). Chi non lo usa non vede niente di diverso.
 * - Con `scarica` il titolo è un collegamento normale, che scarica il file (i documenti, decisione 1533), e non una visita di Inertia.
 */
import { Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { ChevronDown, Star } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import BadgeElenco from '@/components/BadgeElenco.vue';
import { TONO_IN_EVIDENZA } from '@/lib/cardElenco';
import type { BadgeDellaScheda } from '@/lib/portale/elenco';
import { classiDellaStella } from '@/lib/portale/posizione';

const props = withDefaults(
    defineProps<{
        numero: string;
        mese: string;
        titolo: string;
        href?: string | null;
        testo?: string | null;
        badge?: BadgeDellaScheda[];
        inEvidenza?: boolean;
        piedeAlTelefono?: 'aperto' | 'chiuso';
        scarica?: boolean;
    }>(),
    { href: null, testo: null, badge: () => [], inEvidenza: false, piedeAlTelefono: 'aperto', scarica: false },
);

const aperto = ref(false);
const chiuso = computed(() => props.piedeAlTelefono === 'chiuso');
</script>

<template>
    <article data-scheda class="rounded-xl border border-border bg-card shadow-2xs">
        <div
            class="flex flex-wrap items-start gap-x-2.5 rounded-t-xl px-3.5 py-3 transition-colors md:flex-nowrap md:items-center md:gap-x-4 md:px-5 md:py-3.5 md:hover:bg-muted/35"
        >
            <div
                data-giorno
                class="flex w-10 shrink-0 flex-col items-center justify-center rounded-lg border border-border bg-background py-1 text-center leading-tight tabular-nums md:w-11"
            >
                <span data-campo="numero" class="text-sm font-bold text-foreground">{{ numero }}</span>
                <span data-campo="mese" class="text-xs text-muted-foreground">{{ mese }}</span>
            </div>

            <div class="min-w-0 flex-1">
                <div class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1">
                    <component
                        :is="scarica ? 'a' : Link"
                        v-if="href"
                        :href="href"
                        data-campo="titolo"
                        class="text-sm leading-snug font-semibold text-foreground underline-offset-2 hover:underline"
                    >
                        {{ titolo }}
                    </component>
                    <p v-else data-campo="titolo" class="text-sm leading-snug font-semibold text-foreground">{{ titolo }}</p>
                    <BadgeElenco v-if="inEvidenza" data-in-evidenza :class="TONO_IN_EVIDENZA">
                        <Star :class="['size-3 shrink-0 fill-current', classiDellaStella()]" aria-hidden="true" />
                        <span>{{ trans('portale.elenco.in_evidenza') }}</span>
                    </BadgeElenco>
                </div>
                <slot name="sotto-titolo" />
                <p v-if="testo" data-campo="testo" class="mt-0.5 hidden text-[13px] text-muted-foreground md:line-clamp-1">{{ testo }}</p>
            </div>

            <p v-if="testo" aria-hidden="true" class="mt-2 line-clamp-2 basis-full text-[13px] leading-snug text-muted-foreground md:hidden">
                {{ testo }}
            </p>

            <div
                v-if="badge.length > 0 || chiuso"
                class="mt-2.5 flex basis-full items-center justify-between gap-2 md:mt-0 md:shrink-0 md:basis-auto"
            >
                <div class="flex flex-wrap items-center gap-1.5 md:flex-nowrap">
                    <BadgeElenco v-for="voce in badge" :key="voce.chiave" :data-badge="voce.chiave" :class="voce.classi" :title="voce.titolo">
                        <span v-if="voce.pallino" class="size-1.5 shrink-0 rounded-full" :class="voce.pallino" aria-hidden="true" />
                        <span :class="voce.titolo ? 'truncate' : ''">{{ voce.testo }}</span>
                    </BadgeElenco>
                </div>
                <button
                    v-if="chiuso"
                    type="button"
                    data-azione="dettagli"
                    :aria-expanded="aperto ? 'true' : 'false'"
                    class="inline-flex h-7 shrink-0 cursor-pointer items-center gap-1 rounded-md px-2 text-xs font-medium text-muted-foreground hover:bg-muted/60 hover:text-foreground md:hidden"
                    @click="aperto = !aperto"
                >
                    <span>{{ aperto ? trans('portale.elenco.nascondi') : trans('portale.elenco.dettagli') }}</span>
                    <ChevronDown class="size-3.5 transition-transform" :class="aperto ? 'rotate-180' : ''" aria-hidden="true" />
                </button>
            </div>
        </div>

        <div v-if="$slots.corpo" data-corpo class="px-3.5 pb-3.5 md:px-5 md:pb-4">
            <slot name="corpo" />
        </div>

        <div
            data-piede
            class="flex-wrap items-center justify-between gap-x-4 gap-y-1.5 rounded-b-xl border-t border-border/60 bg-slate-50/70 px-3.5 py-2 text-xs text-muted-foreground md:flex md:px-5 dark:bg-neutral-900/50"
            :class="chiuso && !aperto ? 'hidden' : 'flex'"
        >
            <div class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1">
                <slot name="piede" />
            </div>
            <div class="flex flex-wrap items-center gap-x-3.5 gap-y-1 tabular-nums">
                <slot name="piede-destra" />
            </div>
        </div>
    </article>
</template>
