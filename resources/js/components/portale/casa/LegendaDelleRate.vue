<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed } from 'vue';
import { trans } from 'laravel-vue-i18n';
import { Check } from 'lucide-vue-next';
import { classiArcoVersamentoParziale, classiDelCerchioLegenda } from '@/lib/portale/casa';
import { statoDelVersamentoParziale } from '@/lib/portale/legendaDelleRate';
import type { RataNelGrafico } from '@/types/portale';

// La legenda della linea del tempo delle rate, una sola per la Casa e per la pagina della posizione (scelta D8 della tappa 14).
const props = defineProps<{
    rate: RataNelGrafico[];
}>();

const parziale = computed(() => statoDelVersamentoParziale(props.rate));
</script>

<template>
    <div
        v-if="rate.length > 0"
        data-legenda="rate"
        class="flex flex-wrap items-center gap-x-3.5 gap-y-1.5 text-xs text-muted-foreground"
    >
        <span data-voce="pagata" class="inline-flex items-center gap-1.5">
            <span
                aria-hidden="true"
                :class="['flex size-3.5 shrink-0 items-center justify-center rounded-full border-2', classiDelCerchioLegenda('pagata')]"
            >
                <Check class="size-2" :stroke-width="3.25" />
            </span>
            <span>{{ trans('portale.casa.situazione.legenda_pagata') }}</span>
        </span>

        <span v-if="parziale !== null" data-voce="parziale" class="inline-flex items-center gap-1.5">
            <span
                aria-hidden="true"
                :class="[
                    'relative flex size-3.5 shrink-0 items-center justify-center rounded-full border-2',
                    classiDelCerchioLegenda(parziale),
                ]"
            >
                <svg class="pointer-events-none absolute -inset-[2px] size-3.5" :class="classiArcoVersamentoParziale()" viewBox="0 0 20 20">
                    <circle
                        cx="10"
                        cy="10"
                        r="8.5"
                        fill="none"
                        stroke-width="2.8"
                        transform="rotate(-90 10 10)"
                        pathLength="100"
                        stroke-dasharray="35 65"
                    />
                </svg>
            </span>
            <span>{{ trans('portale.casa.situazione.legenda_parziale') }}</span>
        </span>

        <span data-voce="scaduta" class="inline-flex items-center gap-1.5">
            <span aria-hidden="true" :class="['size-3.5 shrink-0 rounded-full border-2', classiDelCerchioLegenda('scaduta')]" />
            <span>{{ trans('portale.casa.situazione.legenda_scaduta') }}</span>
        </span>

        <span data-voce="da_pagare" class="inline-flex items-center gap-1.5">
            <span aria-hidden="true" :class="['size-3.5 shrink-0 rounded-full border-2', classiDelCerchioLegenda('da_pagare')]" />
            <span>{{ trans('portale.casa.situazione.legenda_da_pagare') }}</span>
        </span>

        <span data-voce="non_emessa" class="inline-flex items-center gap-1.5">
            <span aria-hidden="true" :class="['size-3.5 shrink-0 rounded-full border-2', classiDelCerchioLegenda('non_emessa')]" />
            <span>{{ trans('portale.casa.situazione.legenda_non_richiesta') }}</span>
        </span>
    </div>
</template>
