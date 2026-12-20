<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La barra di navigazione di una sezione: orizzontale da `md` in su, tendina sotto.
 *
 * ## Perché è un componente e non sei copie
 *
 * Lo stesso pezzo di markup viveva in **sei** layout — utenti, impostazioni personali, struttura,
 * immobile, fornitore, movimenti — e aveva già cominciato a divergere: tre usavano
 * `inline-flex space-x-2` senza `flex-wrap`, quindi su un telefono la barra **sforava** invece di
 * andare a capo; uno era una colonna a sinistra; solo quello dei movimenti aveva imparato il
 * `flex-wrap`, e l'aveva imparato il giorno in cui la sesta voce ha rotto la pagina.
 *
 * È la seconda lezione della beta.54 applicata al frontend: la correzione va nel punto condiviso,
 * o il layout successivo nasce già sbagliato.
 *
 * ## La tendina sotto `md`
 *
 * Stesso schema del pulsante «Opzioni» dell'intestazione — un comando `md:hidden` che apre un
 * contenitore `hidden md:flex` — così le due si leggono come la stessa cosa invece che come due
 * invenzioni diverse. Chiusa occupa una riga e dice comunque **dove sei**, perché porta il nome
 * della sezione corrente.
 *
 * ## Su una riga (`unaRiga`)
 *
 * Il menu dei Movimenti ha nove voci con le icone: andando a capo occupava due righe. Con `unaRiga`, da `md` in su la barra non va a capo e, se
 * non ci sta, scorre di lato; le voci hanno meno spazio fra loro, e una voce può avere un nome corto (`breve`) per la riga, con il nome intero al
 * passaggio del mouse e nella tendina. Le altre barre non usano l'opzione e restano come sono.
 *
 * ## In basso sul telefono (`inBassoSulTelefono`, con `schede`)
 *
 * Sotto `md` le linguette diventano la barra fissa in basso della segnalazione e della comunicazione: icona sopra, nome sotto, il numero fra
 * parentesi, la voce in cui sei su fondo grigio. Da `md` in su resta la barra in card. Chi la usa lascia sotto al contenuto lo spazio della
 * barra, che altrimenti copre l'ultima riga della pagina (con il `pb-16` delle pagine fa i 96 px della segnalazione). La usano le schede della persona e del fornitore (11/12); nella barra in basso una voce usa il suo nome corto (`breve`), se ce l'ha.
 */
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { ChevronDown } from 'lucide-vue-next';
import type { Component } from 'vue';
import { vSfumaAiBordi } from '@/lib/sfumaAiBordi';
import BarraSchedeInBasso, { type VoceBarraInBasso } from '@/components/BarraSchedeInBasso.vue';

export interface VoceSezione {
    icon?: Component;
    title: string;
    href: string;
    badge?: string;
    /** Una voce senza destinazione: si mostra, non si clicca. Nei movimenti è `href: '#'`. */
    disabled?: boolean;
    /** Il nome corto nella riga, da `md` in su: il nome intero (`title`) resta nella tendina e al passaggio del mouse. */
    breve?: string;
    /**
     * Si accende **solo** sul percorso esatto. Serve alla voce di base di una scheda — «Fornitore»
     * sta a `/fornitori/5` e le sue sorelle a `/fornitori/5/documenti`: con il confronto per
     * prefisso resterebbe accesa ovunque, e la barra direbbe che sei in due posti insieme.
     */
    exact?: boolean;
    /** Altri percorsi che accendono la voce: una sezione con una pagina che sta su un indirizzo suo da prima (la situazione patrimoniale del rendiconto). */
    anche?: string[];
}

const props = defineProps<{
    items: VoceSezione[];
    /**
     * Tutte le voci si accendono solo sul percorso esatto. Le impostazioni personali facevano già
     * così — `currentPath === item.href` — e sono cinque percorsi fratelli senza figli: marcarle
     * una per una sarebbe stato ripetere cinque volte la stessa cosa.
     */
    esatte?: boolean;
    /** Da `md` in su una riga che non va a capo: se le voci non ci stanno, scorre di lato. */
    unaRiga?: boolean;
    /** Stile linguette in card con sottolineatura: una sola riga che scorre di lato anche al telefono. */
    schede?: boolean;
    /** Con `schede`: sotto `md` le linguette sono la barra fissa in basso, come nella segnalazione. */
    inBassoSulTelefono?: boolean;
}>();

/** Le voci della barra in basso del telefono (`BarraSchedeInBasso`): la stessa voce accesa della card. */
const vociInBasso = computed<VoceBarraInBasso[]>(() =>
    props.items.map((voce) => ({ chiave: voce.title, titolo: voce.title, breve: voce.breve, icona: voce.icon, href: voce.href, badge: voce.badge, attiva: attiva(voce) })),
);

const aperta = ref(false);

const currentPath = window.location.pathname;

/**
 * Il confronto è **per segmento**, non per prefisso di stringa: `/fatture` non deve accendersi su
 * `/fatture-passive-altro`. Per le voci di base c'è `exact`.
 */
const attiva = (voce: VoceSezione) => {
    if (voce.disabled || voce.href === '#') {
        return false;
    }

    const sotto = (href: string) => currentPath === href || currentPath.startsWith(href + '/');

    return (voce.exact || props.esatte)
        ? currentPath === voce.href
        : sotto(voce.href) || (voce.anche ?? []).some(sotto);
};

/** La voce in cui ci si trova: dà il nome al pulsante della tendina. */
const sezioneCorrente = computed(() => props.items.find(attiva) ?? props.items[0]);
</script>

<template>
    <div v-if="schede">
        <nav
            v-sfuma-ai-bordi
            aria-label="Sezioni della scheda"
            class="w-full flex-nowrap items-stretch gap-1 overflow-x-auto rounded-xl border border-border bg-card px-2 shadow-2xs sm:px-3"
            :class="inBassoSulTelefono ? 'hidden md:flex' : 'flex'"
        >
            <Link
                v-for="voce in items"
                :key="voce.title"
                :href="voce.href"
                :aria-current="attiva(voce) ? 'page' : undefined"
                class="inline-flex h-[42px] shrink-0 items-center gap-1.5 border-b-2 px-2.5 text-[13px] whitespace-nowrap transition-colors sm:h-11 sm:gap-2 sm:px-3"
                :class="
                    attiva(voce)
                        ? 'border-foreground font-semibold text-foreground'
                        : 'border-transparent font-medium text-muted-foreground hover:text-foreground'
                "
            >
                <component v-if="voce.icon" :is="voce.icon" class="size-4 shrink-0" aria-hidden="true" />
                <span>{{ voce.title }}</span>
                <span
                    v-if="voce.badge"
                    class="inline-flex items-center justify-center rounded-md px-1.5 py-0.5 text-xs leading-none font-semibold tabular-nums"
                    :class="
                        attiva(voce)
                            ? 'bg-neutral-950 text-white dark:bg-white dark:text-neutral-950'
                            : 'bg-muted text-muted-foreground'
                    "
                >
                    {{ voce.badge }}
                </span>
            </Link>
        </nav>

        <!-- Sotto md: la barra fissa in basso della segnalazione e della comunicazione, comune con la dashboard dello studio (decisione 1464). -->
        <BarraSchedeInBasso v-if="inBassoSulTelefono" :voci="vociInBasso" etichetta="Sezioni della scheda" />
    </div>

    <div v-else>
        <button
            type="button"
            @click="aperta = !aperta"
            class="md:hidden inline-flex h-9 w-full items-center justify-between gap-2 px-3 mb-2 rounded-lg bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 shadow-sm text-sm font-medium text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors"
        >
            <span class="flex items-center gap-2 truncate">
                <component v-if="sezioneCorrente?.icon" :is="sezioneCorrente.icon" class="h-4 w-4 shrink-0" />
                <span class="truncate">{{ sezioneCorrente?.title }}</span>
            </span>
            <ChevronDown class="h-4 w-4 shrink-0 transition-transform" :class="{ 'rotate-180': aperta }" />
        </button>

        <nav
            :class="[
                'flex-col md:flex-row items-stretch md:items-center w-full md:w-fit max-w-full shadow ring-1 ring-black/5 md:rounded-lg p-2',
                unaRiga ? 'gap-2 md:gap-1 md:flex-nowrap md:overflow-x-auto' : 'md:flex-wrap gap-2',
                aperta ? 'flex' : 'hidden md:flex',
            ]"
        >
            <Button
                v-for="voce in items"
                :key="voce.title"
                variant="ghost"
                :class="['justify-start', { 'bg-muted': attiva(voce), 'md:shrink-0 md:px-2 md:has-[>svg]:px-2': unaRiga }]"
                :disabled="voce.disabled || voce.href === '#'"
                as-child
            >
                <Link :href="voce.href" :title="voce.breve ? voce.title : undefined">
                    <!-- Su una riga l'icona sta alla distanza del pulsante (`gap-2`), senza il margine in più. -->
                    <component v-if="voce.icon" :is="voce.icon" :class="['h-4 w-4', { 'mr-1': !unaRiga }]" />
                    <template v-if="voce.breve">
                        <span class="md:hidden">{{ voce.title }}</span>
                        <span class="hidden md:inline">{{ voce.breve }}</span>
                    </template>
                    <template v-else>{{ voce.title }}</template>
                    <Badge
                        v-if="voce.badge"
                        class="ml-2 text-xs px-1.5 py-0 bg-blue-100 text-blue-700 rounded-md border-blue-200 hover:bg-blue-100"
                    >
                        {{ voce.badge }}
                    </Badge>
                </Link>
            </Button>
        </nav>
    </div>
</template>
