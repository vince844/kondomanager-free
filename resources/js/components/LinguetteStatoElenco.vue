<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Le linguette in cima a un elenco dello studio, come in comunicazioni, segnalazioni e documenti (decisioni 965 e 971):
 * una alla volta, ognuna con il suo numero. Quella scelta è nera; il numero di una linguetta da guardare (`evidenzia`,
 * per esempio «Da approvare» con qualcosa dentro) è giallo. Una linguetta `separata` ha una riga prima, quando non si
 * esclude con le altre o è di un'altra specie.
 *
 * La pagina decide che cosa vuol dire ogni linguetta: qui arriva solo la chiave scelta. Un clic su quella già scelta non
 * fa niente. Una linguetta `alterna` si accende e si spegne da sé, insieme alle altre (per esempio «Le mie» dell'Action
 * inbox, che vale con «Scaduti» o «In arrivo»): la pagina dice se è accesa (`accesa`), e ogni clic arriva.
 *
 * Sul telefono la barra è una riga sola: un'etichetta lunga può avere la sua forma `corta`, e ciò che non ci sta si scorre, sfumato al bordo.
 */
import { vSfumaAiBordi } from '@/lib/sfumaAiBordi';

export interface Linguetta {
    chiave: string;
    etichetta: string;
    /** L'etichetta sul telefono, quando quella intera non ci sta. */
    corta?: string;
    numero: number;
    evidenzia?: boolean;
    separata?: boolean;
    /** Il testo che compare passandoci sopra, se l'etichetta da sola non basta. */
    titolo?: string;
    /** Si accende e si spegne da sé, insieme alla linguetta scelta: ogni clic arriva alla pagina. */
    alterna?: boolean;
    /** Accesa, per una linguetta `alterna`. */
    accesa?: boolean;
}

const props = defineProps<{
    linguette: Linguetta[];
    attiva: string;
    ariaLabel: string;
}>();

const emit = defineEmits<{
    (e: 'scegli', chiave: string): void;
    /** Il mouse sopra una linguetta, o il tocco, o il tasto Tab: la pagina può preparare la risposta del clic (12/12/2026). */
    (e: 'prepara', chiave: string): void;
}>();

const cambia = (linguetta: Linguetta): boolean => !!linguetta.alterna || linguetta.chiave !== props.attiva;

function scegli(linguetta: Linguetta): void {
    if (cambia(linguetta)) emit('scegli', linguetta.chiave);
}

function prepara(linguetta: Linguetta): void {
    if (cambia(linguetta)) emit('prepara', linguetta.chiave);
}

const accesa = (linguetta: Linguetta): boolean => (linguetta.alterna ? !!linguetta.accesa : props.attiva === linguetta.chiave);

// Le cifre all'italiana, con il punto anche nelle quattro cifre («1.250»).
const cifra = new Intl.NumberFormat('it-IT', { useGrouping: 'always' } as Intl.NumberFormatOptions);
</script>

<template>
    <nav
        v-sfuma-ai-bordi
        data-nav-stati
        :aria-label="ariaLabel"
        class="flex w-full items-center gap-0.5 overflow-x-auto rounded-[10px] border border-border bg-card p-1 shadow-2xs sm:inline-flex sm:w-auto sm:flex-wrap sm:gap-1"
    >
        <template v-for="linguetta in linguette" :key="linguetta.chiave">
            <span v-if="linguetta.separata" data-separatore-stati class="h-4 w-px shrink-0 bg-border sm:mx-0.5" aria-hidden="true" />
            <button
                type="button"
                :data-stato="linguetta.chiave"
                :title="linguetta.titolo ?? (linguetta.corta ? linguetta.etichetta : undefined)"
                :aria-pressed="accesa(linguetta) ? 'true' : 'false'"
                class="inline-flex h-7 shrink-0 cursor-pointer items-center gap-1.5 rounded-[7px] px-2 text-[13px] whitespace-nowrap transition-colors sm:px-2.5"
                :class="
                    accesa(linguetta)
                        ? 'bg-neutral-950 font-semibold text-white shadow-2xs dark:bg-white dark:text-neutral-950'
                        : 'font-medium text-slate-600 hover:bg-muted/70 hover:text-foreground dark:text-slate-400 dark:hover:text-slate-100'
                "
                @click="scegli(linguetta)"
                @pointerenter="prepara(linguetta)"
                @focus="prepara(linguetta)"
            >
                <span :class="linguetta.corta ? 'max-sm:hidden' : ''">{{ linguetta.etichetta }}</span>
                <span v-if="linguetta.corta" data-corta class="sm:hidden">{{ linguetta.corta }}</span>
                <span
                    class="text-xs tabular-nums"
                    :class="
                        accesa(linguetta)
                            ? 'opacity-85'
                            : linguetta.evidenzia
                              ? 'rounded border border-amber-200 bg-amber-50 px-1.5 text-amber-800 dark:border-amber-800/70 dark:bg-amber-950/35 dark:text-amber-300'
                              : 'opacity-70'
                    "
                >
                    {{ cifra.format(linguetta.numero) }}
                </span>
            </button>
        </template>
    </nav>
</template>
