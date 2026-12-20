<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La barra fissa in basso del telefono, sotto `md` (768 pixel): una colonna per voce, l'icona sopra e il nome sotto, la voce in cui sei su fondo grigio.
 * È quella della segnalazione, della scheda della persona e del fornitore (`NavSezione` con `inBassoSulTelefono`); dalla tappa 9 della 1.13.0-beta.5 la
 * usa anche la dashboard dello studio (decisione 1464), come quella del gestionale (1420). Da `md` in su non c'è.
 *
 * - **Le voci sono collegamenti** (`href`): ogni voce è una pagina, e quella aperta ha `aria-current="page"`.
 * - **Le voci sono schede** (`schede`, senza `href`): la pagina resta la stessa e cambia la vista; la barra è un `tablist`, ogni voce un `tab` con
 *   `aria-selected`, e un tocco manda `scegli`.
 * - **Cinque voci** stanno strette: il nome scende a 11 pixel e le lettere si stringono, così «Monitoraggio» e «Pianificatore» si leggono interi a 390
 *   pixel. Con meno voci il nome resta di 12.
 * - **Chi la usa lascia lo spazio della barra** sotto l'ultima riga della pagina, che altrimenti resta coperta; la barra tiene conto del bordo del
 *   telefono (`env(safe-area-inset-bottom)`).
 * - Lo slot `icona` aggiunge qualcosa sull'icona di una voce (il pallino del pianificatore).
 */
import { Link } from '@inertiajs/vue3';
import type { Component } from 'vue';
import { computed } from 'vue';

export interface VoceBarraInBasso {
    chiave: string;
    titolo: string;
    /** Il nome corto nella barra: il nome intero resta al passaggio del mouse. */
    breve?: string;
    icona?: Component;
    /** Con l'indirizzo la voce è un collegamento; senza, una scheda della pagina. */
    href?: string;
    badge?: string;
    attiva: boolean;
}

const props = withDefaults(defineProps<{ voci: VoceBarraInBasso[]; etichetta: string; schede?: boolean }>(), { schede: false });
const emit = defineEmits<{ (e: 'scegli', chiave: string): void }>();

/** Le colonne della barra: una per voce (classi scritte per intero, perché Tailwind le trovi). */
const COLONNE: Record<number, string> = { 1: 'grid-cols-1', 2: 'grid-cols-2', 3: 'grid-cols-3', 4: 'grid-cols-4', 5: 'grid-cols-5' };
const colonne = computed(() => COLONNE[props.voci.length] ?? 'grid-cols-5');
const stretta = computed(() => props.voci.length >= 5);

const classeVoce = (voce: VoceBarraInBasso) => [
    'flex min-w-0 cursor-pointer flex-col items-center justify-center gap-1 rounded-xl py-1.5 transition-colors outline-none focus-visible:ring-2 focus-visible:ring-ring/50',
    stretta.value ? 'px-0.5' : 'px-1',
    voce.attiva ? 'bg-muted text-foreground' : 'text-muted-foreground',
];
const classeNome = (voce: VoceBarraInBasso) => [
    'max-w-full truncate leading-none tabular-nums',
    stretta.value ? 'text-[11px] tracking-tight' : 'text-xs',
    voce.attiva ? 'font-semibold' : 'font-medium',
];
</script>

<template>
    <component
        :is="schede ? 'div' : 'nav'"
        data-barra-mobile
        :role="schede ? 'tablist' : undefined"
        :aria-label="etichetta"
        class="fixed inset-x-0 bottom-0 z-40 grid gap-1 border-t border-border bg-card/95 px-2 pt-1.5 pb-[max(0.5rem,env(safe-area-inset-bottom))] backdrop-blur md:hidden"
        :class="colonne"
    >
        <template v-for="voce in voci" :key="voce.chiave">
            <Link
                v-if="voce.href"
                :href="voce.href"
                :data-mobile-tab="voce.titolo"
                :title="voce.breve ? voce.titolo : undefined"
                :aria-current="voce.attiva ? 'page' : undefined"
                :class="classeVoce(voce)"
            >
                <component v-if="voce.icona" :is="voce.icona" class="size-[18px] shrink-0" aria-hidden="true" />
                <span :class="classeNome(voce)">{{ voce.breve ?? voce.titolo }}<template v-if="voce.badge"> ({{ voce.badge }})</template></span>
            </Link>
            <button
                v-else
                type="button"
                role="tab"
                :data-scheda-in-basso="voce.chiave"
                :aria-selected="voce.attiva ? 'true' : 'false'"
                :title="voce.breve ? voce.titolo : undefined"
                :class="classeVoce(voce)"
                @click="emit('scegli', voce.chiave)"
            >
                <span class="relative inline-flex shrink-0">
                    <component v-if="voce.icona" :is="voce.icona" class="size-[18px] shrink-0" aria-hidden="true" />
                    <slot name="icona" :voce="voce" />
                </span>
                <span :class="classeNome(voce)">{{ voce.breve ?? voce.titolo }}<template v-if="voce.badge"> ({{ voce.badge }})</template></span>
            </button>
        </template>
    </component>
</template>
