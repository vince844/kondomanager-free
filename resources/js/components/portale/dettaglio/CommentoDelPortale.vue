<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Un commento del portale, disegnato come nel pannello dello studio (`components/commenti/Commento.vue`): la sigla in un cerchio, il nome, il giorno e,
 * per un tuo commento ancora da approvare, «In attesa»; sotto, il testo in una nuvoletta con la punta verso il nome, azzurra se pubblicato e ambra
 * tratteggiata se in attesa. Le icone per modificare ed eliminare stanno a destra del nome e compaiono al passaggio (sempre al tocco).
 * Lo usano i commenti della comunicazione e quelli della segnalazione; il campo per correggere il testo lo passa chi lo usa (`#modifica`).
 */
import { Clock, Pencil, Trash2 } from 'lucide-vue-next';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { classiDelBadge } from '@/lib/portale/casa';
import { classiDellaCodina, classiDellaNuvoletta } from '@/lib/portale/commenti';

defineOptions({
    name: 'CommentoDelPortale',
});

withDefaults(
    defineProps<{
        id: number;
        sigla: string;
        autore: string;
        quando: string;
        testo: string;
        inAttesa?: boolean;
        etichettaAttesa?: string;
        tuo?: boolean;
        /** Le parole del pulsante a matita; senza, la matita non c'è. */
        etichettaModifica?: string | null;
        /** Le parole del pulsante del cestino; senza, il cestino non c'è. */
        etichettaElimina?: string | null;
        /** Il testo è diventato un campo: al posto della nuvoletta c'è `#modifica`. */
        inModifica?: boolean;
    }>(),
    { inAttesa: false, etichettaAttesa: '', tuo: false, etichettaModifica: null, etichettaElimina: null, inModifica: false },
);

const emit = defineEmits<{
    modifica: [];
    elimina: [];
}>();

const CLASSE_ICONA =
    'inline-flex size-7 cursor-pointer items-center justify-center rounded-md text-muted-foreground transition-colors focus-visible:outline-2 focus-visible:outline-ring';
</script>

<template>
    <li
        :data-commento="id"
        :data-tuo="tuo ? '' : undefined"
        :data-stato-commento="inAttesa ? 'in_attesa' : 'pubblicato'"
        class="group flex gap-3"
    >
        <span
            data-sigla
            aria-hidden="true"
            class="flex size-8 shrink-0 items-center justify-center rounded-full border border-slate-200 bg-slate-100 text-[11px] font-bold text-slate-600 shadow-sm dark:border-neutral-700 dark:bg-neutral-800 dark:text-neutral-300"
        >
            {{ sigla }}
        </span>

        <div class="min-w-0 flex-1">
            <div data-intestazione-commento class="mb-3 flex min-h-8 items-start gap-2">
                <div class="flex min-w-0 flex-1 flex-wrap items-center gap-x-2 gap-y-0.5 pt-1.5">
                    <b data-campo="autore" class="text-sm font-semibold text-foreground">{{ autore }}</b>
                    <span data-campo="quando" class="text-xs text-muted-foreground tabular-nums">{{ quando }}</span>
                    <span
                        v-if="inAttesa"
                        data-commento-in-attesa
                        :class="['inline-flex items-center gap-1 rounded-md border px-2 py-0.5 text-xs font-semibold whitespace-nowrap', classiDelBadge('attenzione')]"
                    >
                        <Clock class="size-3 shrink-0" aria-hidden="true" />
                        {{ etichettaAttesa }}
                    </span>
                </div>

                <TooltipProvider v-if="!inModifica && (etichettaModifica || etichettaElimina)">
                    <div
                        data-azioni-commento
                        class="ml-auto flex shrink-0 items-center gap-0.5 opacity-0 transition-opacity group-hover:opacity-100 focus-within:opacity-100 pointer-coarse:opacity-100"
                    >
                        <Tooltip v-if="etichettaModifica" :delay-duration="300">
                            <TooltipTrigger as-child>
                                <button
                                    type="button"
                                    data-azione="modifica-commento"
                                    :class="[CLASSE_ICONA, 'hover:bg-muted hover:text-foreground']"
                                    @click="emit('modifica')"
                                >
                                    <Pencil class="size-3.5" aria-hidden="true" />
                                    <span class="sr-only">{{ etichettaModifica }}</span>
                                </button>
                            </TooltipTrigger>
                            <TooltipContent side="top" :side-offset="5">
                                <p class="text-xs">{{ etichettaModifica }}</p>
                            </TooltipContent>
                        </Tooltip>
                        <Tooltip v-if="etichettaElimina" :delay-duration="300">
                            <TooltipTrigger as-child>
                                <button
                                    type="button"
                                    data-azione="elimina"
                                    :class="[CLASSE_ICONA, 'hover:bg-destructive/10 hover:text-destructive']"
                                    @click="emit('elimina')"
                                >
                                    <Trash2 class="size-3.5" aria-hidden="true" />
                                    <span class="sr-only">{{ etichettaElimina }}</span>
                                </button>
                            </TooltipTrigger>
                            <TooltipContent side="top" :side-offset="5">
                                <p class="text-xs">{{ etichettaElimina }}</p>
                            </TooltipContent>
                        </Tooltip>
                    </div>
                </TooltipProvider>
            </div>

            <slot v-if="inModifica" name="modifica" />
            <div v-else data-corpo-commento :class="['relative w-full rounded-lg p-3', classiDellaNuvoletta(inAttesa)]">
                <span aria-hidden="true" data-codina class="pointer-events-none absolute -top-[8px] left-4 h-[9px] w-5 overflow-hidden">
                    <span :class="['absolute top-[4px] left-[4px] size-3 rotate-45 border-t border-l', classiDellaCodina(inAttesa)]" />
                </span>
                <p data-campo="testo" class="text-sm leading-relaxed break-words whitespace-pre-wrap text-slate-700 dark:text-neutral-300">{{ testo }}</p>
                <slot name="nota" />
            </div>
        </div>
    </li>
</template>
