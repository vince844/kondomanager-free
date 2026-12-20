<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/** Il logo delle intestazioni in alto: l'icona dello studio se c'è, altrimenti il «Km» (decisione 1341). */
import IconaDelloStudio from '@/components/IconaDelloStudio.vue';

// La classe che passano le intestazioni resta una proprietà, come prima: non arriva al logo, che si vede a ogni larghezza.
defineProps<{ class?: string }>();
</script>

<template>
    <IconaDelloStudio
        classe="flex aspect-square size-8 items-center justify-center rounded-md bg-sidebar-primary text-sidebar-primary-foreground"
        classe-km="size-5 fill-current text-white dark:text-black"
    />
</template>
