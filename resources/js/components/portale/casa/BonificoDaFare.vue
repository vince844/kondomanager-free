<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed } from 'vue';
import { trans } from 'laravel-vue-i18n';
import ImportoEuro from '@/components/portale/ImportoEuro.vue';
import AzioniDaFare from '@/components/portale/casa/AzioniDaFare.vue';
import { useCurrencyFormatter } from '@/composables/useCurrencyFormatter';
import { classiDelloStatoSulNero, fraseDelloSpaccato, statoDelBonifico } from '@/lib/portale/casa';
import type { CosaDaFare } from '@/types/portale';

/**
 * Il bonifico da fare, nella parte scura del biglietto (decisione 1658): lo stesso nero della matrice del bollettino
 * (`ModuloDelBonifico.vue`), scura nel tema chiaro e chiara nel tema scuro, con la cifra grande e i due pulsanti. Da solo prende tutta la riga, con i
 * pulsanti a destra. Il caso: Tobia Cecchino, «Da versare», € 96,25, «Scaduta · 05/01», «Rate 1, A1, A2 e A5, in un bonifico solo.».
 *
 * Con una parte già scaduta e una no, sotto la cifra c'è lo spaccato al posto di «Da versare entro il 05/01» (decisione 1672): Cecilia, € 300,00,
 * «€ 240,00 già scaduti, € 60,00 entro il 05/01».
 */
const props = defineProps<{
    cosa: CosaDaFare;
    /** Non c'è altro da fare: la parte scura prende tutta la riga. */
    daSolo?: boolean;
}>();

const emit = defineEmits<{
    (e: 'promemoria', id: number): void;
}>();

const { euro } = useCurrencyFormatter();
const stato = computed(() => statoDelBonifico(props.cosa));
const spaccato = computed(() => fraseDelloSpaccato(props.cosa, euro));
</script>

<template>
    <div
        :data-da-fare="cosa.id"
        :data-tipo="cosa.tipo"
        data-parte="bonifico"
        :class="[
            'flex min-w-0 flex-col gap-3 bg-neutral-900 px-5 py-[18px] text-white dark:bg-neutral-100 dark:text-neutral-950',
            daSolo ? '@min-[600px]:flex-row @min-[600px]:items-center @min-[600px]:justify-between @min-[600px]:gap-6' : 'justify-between',
        ]"
    >
        <div class="min-w-0">
            <div :class="['flex items-baseline gap-3 text-xs', daSolo ? 'justify-between @min-[600px]:justify-start' : 'justify-between']">
                <span
                    v-if="cosa.palazzo"
                    data-campo="palazzo"
                    class="min-w-0 truncate font-medium text-neutral-400 dark:text-neutral-500"
                    >{{ cosa.palazzo }}</span
                >
                <h3 v-else data-campo="titolo" class="min-w-0 font-medium text-neutral-400 dark:text-neutral-500">
                    {{ spaccato ? trans('portale.casa.da_fare.da_versare') : cosa.titolo }}
                </h3>
                <span
                    v-if="stato"
                    data-campo="stato"
                    :class="['shrink-0 font-semibold whitespace-nowrap tabular-nums', classiDelloStatoSulNero(stato.tono)]"
                    >{{ stato.testo }}</span
                >
            </div>
            <div data-campo="importo" class="mt-1.5 text-[32px] leading-[1.1] font-bold tracking-tight tabular-nums">
                <ImportoEuro :centesimi="cosa.importo ?? 0" />
            </div>
            <h3 v-if="cosa.palazzo && !spaccato" data-campo="titolo" class="mt-1.5 text-[13px] font-medium">{{ cosa.titolo }}</h3>
            <component :is="cosa.palazzo ? 'h3' : 'p'" v-if="spaccato" data-campo="spaccato" class="mt-1.5 text-[13px] font-medium tabular-nums">{{ spaccato }}</component>
            <p data-campo="testo" :class="['text-[13px] text-neutral-300 dark:text-neutral-600', cosa.palazzo || spaccato ? 'mt-0.5' : 'mt-1.5']">
                {{ cosa.testo }}
            </p>
        </div>
        <AzioniDaFare
            :azioni="cosa.azioni"
            sfondo="nero"
            :class="daSolo ? '@min-[600px]:shrink-0' : ''"
            @promemoria="emit('promemoria', $event)"
        />
    </div>
</template>
