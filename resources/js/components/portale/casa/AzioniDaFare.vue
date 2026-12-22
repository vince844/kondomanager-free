<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import type { AzioneDaFare } from '@/types/portale';

/**
 * I pulsanti di una cosa da fare. L'ordine lo decide il server, ma la principale va per ultima: a destra sul computer, in cima sul telefono, dove i
 * pulsanti sono larghi quanto la riga. Lo sfondo cambia l'aspetto: `nero` è la parte scura del biglietto, `quieto` una riga accanto al nero (il nero è
 * già del bonifico, i pulsanti sono tutti bianchi), `chiaro` una riga da sola, con la principale nera.
 */
const props = withDefaults(defineProps<{ azioni: AzioneDaFare[]; sfondo?: 'chiaro' | 'quieto' | 'nero' }>(), { sfondo: 'chiaro' });

const emit = defineEmits<{
    (e: 'promemoria', id: number): void;
}>();

const ordinate = computed(() => [
    ...props.azioni.filter((azione) => !azione.principale),
    ...props.azioni.filter((azione) => azione.principale),
]);

const BASE =
    'inline-flex h-8 cursor-pointer items-center justify-center rounded-lg border px-2.5 text-xs whitespace-nowrap transition-colors sm:h-7';
const BIANCO =
    'border-neutral-300 bg-card font-medium text-foreground shadow-2xs hover:bg-muted/60 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700';

function classi(principale: boolean): string {
    if (props.sfondo === 'nero') {
        return principale
            ? `${BASE} border-white bg-white font-semibold text-neutral-950 hover:bg-neutral-200 dark:border-neutral-950 dark:bg-neutral-950 dark:text-white dark:hover:bg-neutral-800`
            : `${BASE} border-white/35 bg-transparent font-medium text-white hover:bg-white/10 dark:border-neutral-950/35 dark:text-neutral-950 dark:hover:bg-neutral-950/5`;
    }
    if (principale && props.sfondo === 'chiaro') {
        return `${BASE} w-full border-primary bg-primary font-semibold text-primary-foreground shadow-2xs hover:bg-primary/90 sm:w-auto`;
    }

    return `${BASE} w-full sm:w-auto ${BIANCO}`;
}
</script>

<template>
    <div v-if="ordinate.length > 0" data-azioni :class="sfondo === 'nero' ? 'flex flex-wrap gap-2' : 'flex flex-col-reverse gap-2 sm:flex-row'">
        <template v-for="(azione, indice) in ordinate" :key="indice">
            <Link v-if="azione.href" :href="azione.href" data-azione-da-fare :class="classi(azione.principale)">
                {{ trans(azione.etichetta) }}
            </Link>
            <button
                v-else-if="azione.promemoria"
                type="button"
                data-azione-da-fare
                :class="classi(azione.principale)"
                @click="emit('promemoria', azione.promemoria.id)"
            >
                {{ trans(azione.etichetta) }}
            </button>
        </template>
    </div>
</template>
