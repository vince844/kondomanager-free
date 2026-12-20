<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La cornice del campo numerico: «−» a sinistra, il numero al centro (con l'unità, se c'è), «+» a destra. Alta 36 pixel come i campi e i menu dei moduli
 * accanto, con gli angoli, il bordo e il fondo dei campi (`rounded-lg`, `border-border`, `bg-card`, niente ombra: la decisione 962 (2)).
 */
import type { HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';

const props = defineProps<{ class?: HTMLAttributes['class'] }>();
</script>

<template>
    <div
        data-slot="number-field-content"
        :class="
            cn(
                'flex h-9 w-full min-w-0 items-stretch overflow-hidden rounded-lg border border-border bg-card shadow-none transition-[color,box-shadow]',
                'focus-within:border-ring focus-within:ring-[3px] focus-within:ring-ring/50',
                props.class,
            )
        "
    >
        <slot />
    </div>
</template>
