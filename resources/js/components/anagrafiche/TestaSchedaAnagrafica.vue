<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { BookOpen, ChevronLeft, Pencil } from 'lucide-vue-next';
import StoriaDellaScheda from '@/components/registroModifiche/StoriaDellaScheda.vue';
import { usePermission } from '@/composables/permissions';
import { Permission } from '@/enums/Permission';

export interface AnagraficaInTesta {
    id: number;
    nome: string;
    codice_fiscale?: string | null;
    condomini?: Array<{ id: number; nome: string }> | null;
}

const props = defineProps<{
    anagrafica: AnagraficaInTesta;
    storia?: { tipo: string; id?: number | null };
}>();

const emit = defineEmits<{
    (e: 'apri-guida'): void;
}>();

const { generateRoute, hasPermission } = usePermission();

const puoModificare = computed(() => hasPermission([Permission.EDIT_ANAGRAFICHE]));
const urlElenco = computed(() => route(generateRoute('anagrafiche.index')));
const urlModifica = computed(() =>
    route(generateRoute('anagrafiche.edit'), { anagrafica: props.anagrafica.id }),
);
const storiaEffettiva = computed(() => ({
    tipo: props.storia?.tipo ?? 'anagrafica',
    id: props.storia?.id ?? props.anagrafica.id,
}));
</script>

<template>
    <!--
        RIGA 1: Barra unica alta 30 px (modello SegnalazioniView). Sul telefono resta su una riga sola, come nella segnalazione
        e nella comunicazione: «Modifica dati» diventa la sola matita (il nome resta per chi usa un lettore di schermo e al passaggio del mouse).
    -->
    <div class="flex items-center justify-between gap-2 md:flex-wrap">
        <Link
            :href="urlElenco"
            prefetch
            data-azione="torna-elenco"
            class="inline-flex h-[30px] shrink-0 items-center gap-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-2.5 text-xs font-medium text-foreground shadow-2xs transition-colors hover:bg-muted/60"
        >
            <ChevronLeft class="size-3.5 shrink-0" aria-hidden="true" />
            <span>Anagrafiche</span>
        </Link>

        <!-- <header> raccoglie le azioni a destra con il solo collegamento «Modifica dati» (compatibile con AnagraficheView.test.ts) -->
        <header
            class="flex items-center gap-1.5 sm:gap-2 md:flex-wrap [&_button[data-testid='pulsante-storia']]:h-[30px] [&_button[data-testid='pulsante-storia']]:rounded-lg [&_button[data-testid='pulsante-storia']]:border-neutral-300 [&_button[data-testid='pulsante-storia']]:dark:border-neutral-700 [&_button[data-testid='pulsante-storia']]:dark:bg-neutral-800 [&_button[data-testid='pulsante-storia']]:dark:hover:bg-neutral-700 [&_button[data-testid='pulsante-storia']]:bg-card [&_button[data-testid='pulsante-storia']]:px-2.5 [&_button[data-testid='pulsante-storia']]:text-xs [&_button[data-testid='pulsante-storia']]:font-medium [&_button[data-testid='pulsante-storia']]:text-foreground [&_button[data-testid='pulsante-storia']]:shadow-2xs [&_button[data-testid='pulsante-storia']]:hover:bg-muted/60"
        >
            <Link
                v-if="puoModificare"
                :href="urlModifica"
                prefetch
                data-azione="modifica-anagrafica"
                title="Modifica dati"
                class="inline-flex h-[30px] items-center justify-center gap-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-2.5 text-xs font-medium text-foreground shadow-2xs transition-colors hover:bg-muted/60 max-md:w-[30px] max-md:px-0"
            >
                <Pencil class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                <span class="max-md:sr-only">Modifica dati</span>
            </Link>

            <StoriaDellaScheda :tipo="storiaEffettiva.tipo" :id="storiaEffettiva.id" />

            <button
                type="button"
                data-azione="guida"
                class="inline-flex h-[30px] cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-2.5 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
                @click="emit('apri-guida')"
            >
                <BookOpen class="size-3.5 shrink-0" aria-hidden="true" />
                <span>Guida</span>
            </button>
        </header>
    </div>

    <slot name="avviso" />

    <!--
        RIGA 2: Card del nome in cima (come l'oggetto in SegnalazioniView) con il codice fiscale. I condomìni non ci sono più (decisione 1448): con
        più condomini il badge rompeva la riga, e stanno già nella card «Condomini» di «Dettagli» e nel filtro di «Assemblee».
    -->
    <section
        data-card-persona
        class="rounded-xl border border-border bg-card px-4 py-3.5 shadow-2xs sm:px-5 sm:py-4"
    >
        <h1 class="text-lg leading-snug font-semibold tracking-tight text-foreground md:text-[19px]">
            {{ anagrafica.nome }}
        </h1>

        <template v-if="anagrafica.codice_fiscale">
            <!-- Desktop -->
            <div class="mt-1.5 hidden flex-wrap items-center gap-x-2 gap-y-1 text-[13px] leading-relaxed text-muted-foreground md:flex">
                <span>
                    Codice fiscale
                    <span class="font-medium text-foreground tabular-nums">{{ anagrafica.codice_fiscale }}</span>
                </span>
            </div>

            <!-- Mobile -->
            <p class="mt-1.5 text-xs leading-relaxed text-muted-foreground md:hidden">
                Codice fiscale <span class="font-medium text-foreground tabular-nums">{{ anagrafica.codice_fiscale }}</span>
            </p>
        </template>
    </section>
</template>
