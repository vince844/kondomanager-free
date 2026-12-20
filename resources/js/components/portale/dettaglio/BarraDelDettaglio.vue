<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La riga in alto delle pagine di dettaglio del portale (la comunicazione, la segnalazione), come nello studio (decisione 1533): a sinistra
 * il ritorno all'elenco, piccolo e chiaro, a destra i pulsanti della pagina e «Guida» nero. Il titolo non sta qui ma nella scheda del testo.
 */
import { Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { BookOpen, ChevronLeft } from 'lucide-vue-next';
import { CLASSE_PULSANTE_CHIARO, CLASSE_PULSANTE_NERO } from '@/lib/portale/elenco';

defineOptions({ name: 'BarraDelDettaglio' });

defineProps<{
    tornaHref: string;
    tornaTesto: string;
    /** Il `data-azione` del ritorno: `bacheca`, `elenco`. */
    tornaAzione: string;
}>();

defineEmits<{ guida: [] }>();
</script>

<template>
    <div data-riga="intestazione" class="flex items-center justify-between gap-3">
        <Link :href="tornaHref" prefetch :data-azione="tornaAzione" :class="CLASSE_PULSANTE_CHIARO">
            <ChevronLeft class="size-3.5 shrink-0" aria-hidden="true" />
            <span>{{ tornaTesto }}</span>
        </Link>

        <div class="flex flex-wrap items-center justify-end gap-2">
            <slot />
            <button type="button" data-azione="guida" :class="CLASSE_PULSANTE_NERO" @click="$emit('guida')">
                <BookOpen class="size-3.5 shrink-0" aria-hidden="true" />
                <span>{{ trans('portale.guida.pulsante') }}</span>
            </button>
        </div>
    </div>
</template>
