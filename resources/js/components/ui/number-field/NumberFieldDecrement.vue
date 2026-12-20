<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/** «−» del campo numerico: a sinistra, quadrato e alto quanto il campo; spento sul minimo. Il nome per chi legge lo schermo è «Uno in meno». */
import type { HTMLAttributes } from 'vue';
import { Minus } from 'lucide-vue-next';
import { NumberFieldDecrement } from 'reka-ui';
import { cn } from '@/lib/utils';

const props = withDefaults(defineProps<{ class?: HTMLAttributes['class']; disabled?: boolean; etichetta?: string }>(), {
    class: undefined,
    disabled: false,
    etichetta: 'Uno in meno',
});
</script>

<template>
    <NumberFieldDecrement
        data-slot="decrement"
        :disabled="disabled"
        :aria-label="etichetta"
        :class="
            cn(
                'flex w-9 shrink-0 cursor-pointer items-center justify-center border-r border-border text-muted-foreground transition-colors outline-none',
                'hover:bg-muted hover:text-foreground focus-visible:bg-muted focus-visible:text-foreground disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:bg-transparent',
                'pointer-coarse:w-10',
                props.class,
            )
        "
    >
        <slot><Minus class="size-4" aria-hidden="true" /></slot>
    </NumberFieldDecrement>
</template>
