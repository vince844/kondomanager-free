<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Il nome di un pulsante che sotto i 640 pixel mostra solo l'icona (decisione 1482: «Esporta» e «Guida» in testa agli elenchi di condomini,
 * anagrafiche e fornitori). Il pulsante è lo slot e resta com'è: il suo nome sta in un testo `sr-only` sotto i 640 pixel, quindi il lettore di
 * schermo lo legge sempre. Qui c'è il suggerimento con lo stesso nome, che si apre solo sotto i 640 pixel: da lì in su il nome si legge già
 * sul pulsante, e dal computer non cambia niente.
 */
import { useMediaQuery } from '@vueuse/core';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';

defineProps<{
    /** Il nome del pulsante: «Esporta», «Guida». */
    testo: string;
}>();

const iconaSola = useMediaQuery('(max-width: 639px)');
</script>

<template>
    <TooltipProvider :delay-duration="150">
        <Tooltip :disabled="!iconaSola">
            <TooltipTrigger as-child>
                <slot />
            </TooltipTrigger>
            <TooltipContent data-suggerimento-icona-sola>{{ testo }}</TooltipContent>
        </Tooltip>
    </TooltipProvider>
</template>
