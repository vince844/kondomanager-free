<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Una data di «Inizio» o «Fine» dell'elenco delle gestioni (Coda 967): il periodo della gestione nell'esercizio della pagina. Con `suggerimento` la riga
 * non ha date nell'esercizio, e si vedono quelle della gestione: in grigio, con la «i» grigia dei suggerimenti del programma accanto. Il suggerimento si
 * apre al passaggio del mouse, con il tasto Tab e al tocco (un clic lo apre e lo chiude).
 */
import { ref } from 'vue';
import { Info } from 'lucide-vue-next';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { useDateConverter } from '@/composables/useDateConverter';

defineProps<{ data: string | null | undefined; suggerimento?: string | null }>();

const { toItalian } = useDateConverter();
const aperto = ref(false);
</script>

<template>
  <div v-if="!suggerimento" data-testid="data-del-periodo">{{ toItalian(data) }}</div>
  <div v-else class="flex items-center gap-1.5 text-slate-500 dark:text-slate-400" data-testid="data-della-gestione">
    <span>{{ toItalian(data) }}</span>
    <TooltipProvider :delay-duration="200">
      <Tooltip :open="aperto" @update:open="aperto = $event">
        <TooltipTrigger as-child>
          <span tabindex="0" role="img" :aria-label="suggerimento" data-testid="info-data-della-gestione" @click.prevent="aperto = !aperto"
                class="inline-flex cursor-help items-center rounded text-slate-400 hover:text-slate-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-slate-400 dark:text-slate-500 dark:hover:text-slate-300">
            <Info class="h-3.5 w-3.5" />
          </span>
        </TooltipTrigger>
        <TooltipContent class="max-w-80 text-xs leading-snug"><p>{{ suggerimento }}</p></TooltipContent>
      </Tooltip>
    </TooltipProvider>
  </div>
</template>
