<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Un comando da incollare nel pannello dell'hosting o nel terminale, in una guida: in un riquadro grigio, con il carattere del programma, e «Copia»
 * accanto, perché ricopiandolo a mano non si sbagli un carattere. Per un momento il pulsante dice «Copiato».
 */
import { ref } from 'vue';
import { Check, Copy } from 'lucide-vue-next';

const props = defineProps<{ comando: string }>();

const copiato = ref(false);

function copia() {
    navigator.clipboard?.writeText(props.comando);
    copiato.value = true;
    setTimeout(() => (copiato.value = false), 2000);
}
</script>

<template>
  <div class="flex items-start gap-2 rounded-lg border border-slate-200 bg-slate-50 p-2.5 dark:border-slate-800 dark:bg-slate-800/50" data-comando>
    <p class="min-w-0 flex-1 text-[13px] leading-snug [overflow-wrap:anywhere] text-slate-900 dark:text-white">{{ comando }}</p>
    <button
      type="button"
      class="inline-flex h-[26px] shrink-0 cursor-pointer items-center gap-1 rounded-md border border-slate-300 bg-white px-2 text-xs font-semibold text-slate-900 shadow-2xs transition-colors hover:bg-slate-100 dark:border-slate-700 dark:bg-slate-900 dark:text-white dark:hover:bg-slate-800"
      :aria-label="copiato ? 'Copiato' : 'Copia il comando'"
      data-azione="copia-comando"
      @click="copia"
    >
      <Check v-if="copiato" class="size-3.5 shrink-0" aria-hidden="true" />
      <Copy v-else class="size-3.5 shrink-0" aria-hidden="true" />
      <span>{{ copiato ? 'Copiato' : 'Copia' }}</span>
    </button>
  </div>
</template>
