<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { classiDelMeseDelCalendario } from '@/lib/portale/casa';

defineProps<{
    giorno: string;
    mese: string;
    settimana: string;
}>();
</script>

<template>
    <div data-data class="min-w-[56px] shrink-0 border-r border-border pr-3.5 text-center">
        <div :class="['text-xs font-bold tracking-wider uppercase', classiDelMeseDelCalendario()]">{{ mese }}</div>
        <div class="my-0.5 text-[30px] leading-none font-extrabold text-foreground tabular-nums">{{ giorno }}</div>
        <div class="text-xs text-muted-foreground">{{ settimana }}</div>
    </div>
</template>
