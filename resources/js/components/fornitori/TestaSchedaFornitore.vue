<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La testa della scheda del fornitore (decisione 947), gemella di `TestaSchedaAnagrafica.vue`: la barra con «‹ Fornitori»,
 * «Modifica dati», la storia e la Guida; sotto, la card del nome con lo stato, la categoria, la partita IVA e il codice
 * fiscale. Lo stato era un selettore a tre bottoni che non si poteva toccare: ora è un badge.
 */
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { BookOpen, ChevronLeft, Pencil, Tag } from 'lucide-vue-next';
import BadgeElenco from '@/components/BadgeElenco.vue';
import StoriaDellaScheda from '@/components/registroModifiche/StoriaDellaScheda.vue';
import { usePermission } from '@/composables/permissions';
import { Permission } from '@/enums/Permission';
import type { TestaFornitore } from '@/types/fornitori';

const props = defineProps<{
    testa: Pick<TestaFornitore, 'id' | 'ragione_sociale' | 'stato' | 'categoria' | 'partita_iva' | 'codice_fiscale'>;
    /** Di chi è la storia del pulsante «Storia»: il fornitore, se la pagina non dice altro. */
    storia?: { tipo: string; id?: number | null };
}>();

const emit = defineEmits<{
    (e: 'apri-guida'): void;
}>();

const { generateRoute, hasPermission } = usePermission();

// Il modulo di modifica chiede «Modifica anagrafiche» (`FornitorePolicy::update`, Coda 402): senza, il comando non compare.
const puoModificare = computed(() => hasPermission([Permission.EDIT_ANAGRAFICHE]));
const urlElenco = computed(() => route(generateRoute('fornitori.index')));
const urlModifica = computed(() => route(generateRoute('fornitori.edit'), { fornitore: props.testa.id }));
const storiaEffettiva = computed(() => ({
    tipo: props.storia?.tipo ?? 'fornitore',
    id: props.storia?.id ?? props.testa.id,
}));

const STATI: Record<string, { etichetta: string; classi: string; pallino: string }> = {
    attivo: {
        etichetta: 'Attivo',
        classi: 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-800/60 dark:bg-emerald-950/40 dark:text-emerald-300',
        pallino: 'bg-emerald-500',
    },
    sospeso: {
        etichetta: 'Sospeso',
        classi: 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-800/60 dark:bg-amber-950/40 dark:text-amber-300',
        pallino: 'bg-amber-500',
    },
    cessato: {
        etichetta: 'Cessato',
        classi: 'border-border bg-muted text-muted-foreground',
        pallino: 'bg-muted-foreground',
    },
};
const stato = computed(() => STATI[props.testa.stato] ?? STATI.attivo);

/** I pezzi della riga sotto il nome, nell'ordine: categoria, partita IVA, codice fiscale. Il codice fiscale uguale alla partita IVA non si ripete. */
const codiceFiscaleDaMostrare = computed(() =>
    props.testa.codice_fiscale && props.testa.codice_fiscale !== props.testa.partita_iva ? props.testa.codice_fiscale : null,
);
const haRiga = computed(() => Boolean(props.testa.categoria || props.testa.partita_iva || codiceFiscaleDaMostrare.value));
</script>

<template>
    <!--
        Sul telefono la fila resta su una riga sola, come nella scheda della persona e nella segnalazione: «Modifica dati» diventa la sola
        matita (il nome resta per chi usa un lettore di schermo e al passaggio del mouse).
    -->
    <div class="flex items-center justify-between gap-2 md:flex-wrap">
        <Link
            :href="urlElenco"
            prefetch
            data-azione="torna-elenco"
            class="inline-flex h-[30px] shrink-0 items-center gap-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-2.5 text-xs font-medium text-foreground shadow-2xs transition-colors hover:bg-muted/60"
        >
            <ChevronLeft class="size-3.5 shrink-0" aria-hidden="true" />
            <span>Fornitori</span>
        </Link>

        <header
            class="flex items-center gap-1.5 sm:gap-2 md:flex-wrap [&_button[data-testid='pulsante-storia']]:h-[30px] [&_button[data-testid='pulsante-storia']]:rounded-lg [&_button[data-testid='pulsante-storia']]:border-neutral-300 [&_button[data-testid='pulsante-storia']]:dark:border-neutral-700 [&_button[data-testid='pulsante-storia']]:dark:bg-neutral-800 [&_button[data-testid='pulsante-storia']]:dark:hover:bg-neutral-700 [&_button[data-testid='pulsante-storia']]:bg-card [&_button[data-testid='pulsante-storia']]:px-2.5 [&_button[data-testid='pulsante-storia']]:text-xs [&_button[data-testid='pulsante-storia']]:font-medium [&_button[data-testid='pulsante-storia']]:text-foreground [&_button[data-testid='pulsante-storia']]:shadow-2xs [&_button[data-testid='pulsante-storia']]:hover:bg-muted/60"
        >
            <Link
                v-if="puoModificare"
                :href="urlModifica"
                prefetch
                data-azione="modifica-fornitore"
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

    <section data-card-fornitore class="rounded-xl border border-border bg-card px-4 py-3.5 shadow-2xs sm:px-5 sm:py-4">
        <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1">
            <h1 class="min-w-0 text-lg leading-snug font-semibold tracking-tight break-words text-foreground md:text-[19px]">
                {{ testa.ragione_sociale }}
            </h1>
            <BadgeElenco
                data-stato-fornitore
                :class="stato.classi"
            >
                <span class="size-1.5 rounded-full" :class="stato.pallino" aria-hidden="true" />
                <span>{{ stato.etichetta }}</span>
            </BadgeElenco>
        </div>

        <!--
            Sul telefono i dati vanno a capo senza «·», che restava da solo in fondo alla riga (11/12): li separa lo spazio, e ognuno
            tiene insieme etichetta e numero. Da md in su su una riga con i «·».
        -->
        <div v-if="haRiga" data-riga-fiscale class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs leading-relaxed text-muted-foreground md:gap-x-2 md:text-[13px]">
            <span v-if="testa.categoria" class="inline-flex items-center gap-1 font-medium text-foreground">
                <Tag class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                <span>{{ testa.categoria }}</span>
            </span>
            <span v-if="testa.categoria && testa.partita_iva" class="hidden md:inline" aria-hidden="true">·</span>
            <span v-if="testa.partita_iva" class="whitespace-nowrap">
                P. IVA <span class="font-medium text-foreground tabular-nums">{{ testa.partita_iva }}</span>
            </span>
            <span v-if="codiceFiscaleDaMostrare && (testa.categoria || testa.partita_iva)" class="hidden md:inline" aria-hidden="true">·</span>
            <span v-if="codiceFiscaleDaMostrare" class="whitespace-nowrap">
                Codice fiscale <span class="font-medium text-foreground tabular-nums">{{ codiceFiscaleDaMostrare }}</span>
            </span>
        </div>
    </section>
</template>
