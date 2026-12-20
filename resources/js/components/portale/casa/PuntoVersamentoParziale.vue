<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Il tratto verde del versato sul cerchio di una rata con un versamento parziale. Da quando un clic sul punto apre il cassetto del giorno
 * (decisione 1533 (5)) il cerchio non ha più un suo riquadro: versato e resto li dice il cassetto, rata per rata.
 */
import { classiArcoVersamentoParziale } from '@/lib/portale/casa';

defineProps<{
    importo: number;
    tratto: string;
}>();
</script>

<template>
    <span data-porzione-versata aria-hidden="true" class="pointer-events-none absolute inset-0 flex items-center justify-center rounded-full">
        <svg :class="['size-[18px] shrink-0 sm:size-5', classiArcoVersamentoParziale()]" viewBox="0 0 20 20">
            <circle
                cx="10"
                cy="10"
                r="9"
                fill="none"
                stroke-width="2"
                transform="rotate(-90 10 10)"
                :pathLength="importo"
                :stroke-dasharray="tratto"
            />
        </svg>
    </span>
</template>
