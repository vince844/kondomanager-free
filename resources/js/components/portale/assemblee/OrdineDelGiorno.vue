<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * L'ordine del giorno di un'assemblea (tappa 15): i punti numerati, in due colonne sul computer (i primi a sinistra, gli altri a destra) e in una
 * sul telefono. Il punto `riservato` ha il badge «riservato» e, accanto, il perché: con `conFrase` (la pagina) la frase sta sotto il punto, senza
 * (l'elenco) resta nel `title` del badge e per chi legge lo schermo. Le frasi sono quelle pubbliche: mai il testo interno del punto.
 */
import { trans } from 'laravel-vue-i18n';
import BadgeElenco from '@/components/BadgeElenco.vue';
import { BADGE_DEL_PORTALE } from '@/lib/portale/elenco';
import type { PuntoDellOrdineDelGiorno } from '@/types/portale';

defineOptions({ name: 'OrdineDelGiorno' });

withDefaults(
    defineProps<{
        punti: PuntoDellOrdineDelGiorno[];
        /** Due colonne dal tablet in su. */
        colonne?: boolean;
        /** La frase del punto riservato scritta sotto, e non solo nel badge. */
        conFrase?: boolean;
    }>(),
    { colonne: true, conFrase: false },
);
</script>

<template>
    <ol data-ordine-del-giorno class="text-[13px] text-foreground md:text-sm" :class="colonne ? 'md:columns-2 md:gap-x-10' : ''">
        <li
            v-for="punto in punti"
            :key="punto.numero"
            :data-punto="punto.numero"
            class="mb-1.5 flex break-inside-avoid items-baseline gap-2.5 last:mb-0"
        >
            <span data-campo="numero" class="w-4 shrink-0 text-right font-semibold text-muted-foreground tabular-nums">{{ punto.numero }}.</span>
            <div class="min-w-0">
                <span data-campo="titolo">{{ punto.titolo }}</span>
                <template v-if="punto.riservato">
                    <BadgeElenco data-campo="riservato" :title="trans('portale.assemblee.riservato')" :class="[BADGE_DEL_PORTALE.etichetta.classi, 'ml-1.5 align-middle']">
                        {{ trans('portale.assemblee.riservato_badge') }}
                    </BadgeElenco>
                    <span v-if="!conFrase" class="sr-only">{{ trans('portale.assemblee.riservato') }}</span>
                </template>
                <p v-if="punto.riservato && conFrase" data-campo="frase-riservato" class="mt-0.5 text-xs text-muted-foreground">
                    {{ trans('portale.assemblee.riservato') }}
                </p>
            </div>
        </li>
    </ol>
</template>
