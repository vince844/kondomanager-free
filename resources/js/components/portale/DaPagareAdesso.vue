<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, ref } from 'vue';
import { trans, transChoice } from 'laravel-vue-i18n';
import { CheckCircle2, ChevronDown, ChevronUp, PiggyBank } from 'lucide-vue-next';
import BadgeElenco from '@/components/BadgeElenco.vue';
import ImportoEuro from '@/components/portale/ImportoEuro.vue';
import VuotoNellaScheda from '@/components/portale/VuotoNellaScheda.vue';
import { useCurrencyFormatter } from '@/composables/useCurrencyFormatter';
import { chiaveDellAzione, classiDelTono, giornoInItaliano } from '@/lib/portale/posizione';
import type { DaPagareAdesso, RataDaPagareAdesso } from '@/types/portale';

// Le rate da pagare adesso, nella pagina della posizione (tappa 14, scelta D10): le rate scadute e la prossima, come «Da fare per te» della Casa; ma qui restano
// anche quando il credito copre lo scaduto (decisione 1525 (2)), con la frase del credito nel piede, e la scaduta col bonifico in verifica, con la
// sua segnalazione. Le somme sono del server.
const props = defineProps<{
    elenco: DaPagareAdesso;
    /** Il credito della persona nel palazzo, per la frase del piede quando il server non manda quello delle gestioni dell'elenco. */
    credito: number;
}>();

const emit = defineEmits<{
    promemoria: [id: number];
}>();

const { euro } = useCurrencyFormatter();

// Le prime cinque, le più vecchie, e «Mostra le altre» nella scheda (decisione 1533 (5)): nel cantiere il massimo è 12. Niente scorrimento infinito, perché
// il server le manda già tutte per il badge e per «In tutto», e il piede resterebbe nascosto fino all'ultima.
const PRIME = 5;
const aperte = ref(false);
const altre = computed(() => Math.max(0, props.elenco.rate.length - PRIME));
const visibili = computed(() => (aperte.value || altre.value === 0 ? props.elenco.rate : props.elenco.rate.slice(0, PRIME)));

const badge = computed(() =>
    props.elenco.scadute > 0
        ? transChoice('portale.posizione.da_pagare_adesso.scadute', props.elenco.scadute, { importo: euro(props.elenco.scaduto) })
        : trans('portale.posizione.da_pagare_adesso.nessuna_scaduta'),
);

// Il credito della frase è quello delle gestioni che hanno rate nell'elenco (decisione 1554 (4)): il credito di una gestione copre solo le sue rate. Se è
// di una gestione sola e la persona ne ha più d'una nel palazzo, la frase la nomina: «Il tuo credito di € 200,00 sulla gestione «Ordinaria 2026» ne copre
// una parte…». Con una gestione sola la frase è quella di prima.
const fraseDelCredito = computed(() => {
    const credito = props.elenco.credito ?? props.credito;
    if (props.elenco.copre === null || credito <= 0) {
        return null;
    }
    const tutto = props.elenco.copre === 'tutto';
    if (props.elenco.gestione) {
        return trans(
            tutto ? 'portale.posizione.da_pagare_adesso.credito_copre_gestione' : 'portale.posizione.da_pagare_adesso.credito_in_parte_gestione',
            { importo: euro(credito), gestione: props.elenco.gestione },
        );
    }

    return trans(tutto ? 'portale.posizione.da_pagare_adesso.credito_copre' : 'portale.posizione.da_pagare_adesso.credito_in_parte', {
        importo: euro(credito),
    });
});

function quando(rata: RataDaPagareAdesso): string {
    const giorno = giornoInItaliano(rata.scadenza);
    if (rata.scaduta) {
        return rata.giorni_ritardo !== null && rata.giorni_ritardo > 0
            ? transChoice('portale.posizione.da_pagare_adesso.scaduta_il', rata.giorni_ritardo, { giorno })
            : trans('portale.posizione.da_pagare_adesso.scaduta_il_solo', { giorno });
    }

    return giorno ? trans('portale.posizione.da_pagare_adesso.entro_il', { giorno }) : trans('portale.posizione.da_pagare_adesso.da_pagare');
}
</script>

<template>
    <div data-riquadro="da-pagare-adesso" class="@container flex min-w-0 flex-col rounded-xl border border-border bg-card">
        <div class="flex items-start justify-between gap-3 border-b border-border/60 px-[18px] py-3.5">
            <div class="min-w-0">
                <h3 class="text-[15px] font-semibold text-foreground">
                    {{ trans('portale.posizione.da_pagare_adesso.titolo') }}
                </h3>
                <p class="mt-0.5 text-[13px] text-muted-foreground">
                    {{ trans('portale.posizione.da_pagare_adesso.descrizione') }}
                </p>
            </div>
            <BadgeElenco
                v-if="elenco.rate.length > 0"
                data-badge="scadute"
                :tono="elenco.scadute > 0 ? 'rosso' : 'verde'"
                class="tabular-nums"
            >
                {{ badge }}
            </BadgeElenco>
        </div>

        <VuotoNellaScheda
            v-if="elenco.rate.length === 0"
            data-vuoto
            :icona="CheckCircle2"
            :titolo="trans('portale.posizione.da_pagare_adesso.vuoto_titolo')"
            :testo="trans('portale.posizione.da_pagare_adesso.vuoto_testo')"
        />

        <div v-else class="flex flex-col">
            <div
                v-for="rata in visibili"
                :key="rata.id"
                :data-da-pagare="rata.id"
                :data-scaduta="rata.scaduta ? 'si' : 'no'"
                class="flex flex-wrap items-center gap-x-3 gap-y-2 border-t border-border/60 px-[18px] py-3 first:border-t-0"
            >
                <div class="min-w-0 basis-full @lg:flex-1 @lg:basis-0">
                    <p class="text-sm font-medium text-foreground">
                        {{ rata.titolo }}<template v-if="rata.unita"> · {{ rata.unita }}</template>
                    </p>
                    <p
                        data-campo="quando"
                        :class="['mt-0.5 text-[13px]', rata.scaduta ? classiDelTono('critico') : 'text-muted-foreground']"
                    >
                        {{ quando(rata) }}
                    </p>
                    <p v-if="rata.gestione" class="text-xs text-muted-foreground">{{ rata.gestione }}</p>
                </div>
                <span data-campo="residuo" class="mr-auto shrink-0 text-sm font-semibold text-foreground tabular-nums @lg:mr-0 @lg:w-24 @lg:text-right">
                    <ImportoEuro :centesimi="rata.residuo" />
                </span>
                <!-- Il bonifico già segnalato: per lo studio la rata non è ancora pagata, e resta qui finché non lo registra. -->
                <BadgeElenco v-if="rata.segnalazione === 'in_verifica'" tono="azzurro" data-segnalazione="in_verifica" class="shrink-0">
                    {{ trans('portale.segnalazione.in_verifica') }}
                </BadgeElenco>
                <button
                    v-if="rata.segnalabile && rata.promemoria"
                    type="button"
                    data-azione="ho-fatto-il-bonifico"
                    :class="[
                        'inline-flex h-7 shrink-0 cursor-pointer items-center justify-center rounded-lg border px-2.5 text-xs whitespace-nowrap shadow-2xs transition-colors',
                        rata.segnalazione === 'rifiutata'
                            ? 'border-neutral-300 bg-card font-medium text-foreground hover:bg-muted/60 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700'
                            : 'border-primary bg-primary font-semibold text-primary-foreground hover:bg-primary/90',
                    ]"
                    @click="emit('promemoria', rata.promemoria.id)"
                >
                    {{ rata.segnalazione === 'rifiutata' ? trans('portale.rate.correggi_segnalazione') : trans(chiaveDellAzione(true)) }}
                </button>
                <button
                    v-else-if="rata.promemoria"
                    type="button"
                    data-azione="dettaglio"
                    class="inline-flex h-7 shrink-0 cursor-pointer items-center justify-center rounded-lg border border-neutral-300 bg-card px-2.5 text-xs font-medium text-foreground shadow-2xs transition-colors hover:bg-muted/60 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700"
                    @click="emit('promemoria', rata.promemoria.id)"
                >
                    {{ rata.segnalazione === 'rifiutata' ? trans('portale.rate.correggi_segnalazione') : trans(chiaveDellAzione(false)) }}
                </button>
            </div>
            <button
                v-if="altre > 0"
                type="button"
                data-azione="mostra-altre-rate"
                :aria-expanded="aperte ? 'true' : 'false'"
                class="flex w-full cursor-pointer items-center justify-center gap-1.5 border-t border-border/60 px-[18px] py-2.5 text-[13px] font-medium text-muted-foreground transition-colors hover:bg-muted/40 hover:text-foreground"
                @click="aperte = !aperte"
            >
                {{ aperte ? trans('portale.posizione.da_pagare_adesso.mostra_meno') : transChoice('portale.posizione.da_pagare_adesso.mostra_altre', altre) }}
                <component :is="aperte ? ChevronUp : ChevronDown" class="size-3.5" aria-hidden="true" />
            </button>
        </div>

        <div
            v-if="elenco.rate.length > 0"
            data-campo="piede"
            class="mt-auto flex flex-wrap items-center justify-between gap-2 border-t border-border/60 bg-muted/30 px-[18px] py-2.5 text-[13px]"
        >
            <span v-if="fraseDelCredito" data-campo="credito" :class="['inline-flex items-start gap-1.5', classiDelTono('positivo')]">
                <PiggyBank class="mt-0.5 size-3.5 shrink-0" aria-hidden="true" />
                <span>{{ fraseDelCredito }}</span>
            </span>
            <span data-campo="in-tutto" class="ml-auto font-semibold whitespace-nowrap text-foreground tabular-nums">
                {{ trans('portale.posizione.da_pagare_adesso.in_tutto') }} <ImportoEuro :centesimi="elenco.totale" />
            </span>
        </div>
    </div>
</template>
