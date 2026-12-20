<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { useCurrencyFormatter } from '@/composables/useCurrencyFormatter';

defineOptions({
    name: 'ImportoEuro',
});

interface Props {
    centesimi: number;
}

defineProps<Props>();

const { euro } = useCurrencyFormatter();
</script>

<template>
    <span data-importo class="tabular-nums">{{ euro(centesimi) }}</span>
</template>
