<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La scritta di un saldo riportato da una chiusura («Dal 2026: conguaglio € 100,00») o di una riga «Rata 4, riportata nel 2027» (Coda 1115). Con
 * l'indirizzo che dà il server è il collegamento alla scheda «Conguaglio» dell'anno approvato, filtrata sulla persona: sottolineata a puntini, piena al
 * passaggio del mouse, con una piccola freccia. Senza indirizzo (un saldo senza persona, il portale) resta testo.
 */
import { Link } from '@inertiajs/vue3';
import { ArrowRight } from 'lucide-vue-next';

defineProps<{
  testo: string;
  href?: string | null;
}>();
</script>

<template>
  <Link v-if="href" :href="href" data-testid="scritta-del-riporto" title="Il conguaglio da cui viene, sulla persona"
        class="underline decoration-dotted underline-offset-2 hover:decoration-solid">{{ testo }}<ArrowRight class="ml-0.5 inline size-3 align-[-1px]" aria-hidden="true" /></Link>
  <template v-else>{{ testo }}</template>
</template>
