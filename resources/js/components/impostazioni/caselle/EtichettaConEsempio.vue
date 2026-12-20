<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * L'etichetta di un campo delle caselle con la «i» accanto, che mostra un esempio: gli standard delle pagine, una «i» con un esempio accanto alle scelte.
 * Nella grafica nuova l'etichetta è piccola e grigia, come nei campi dello studio delle stampe, e la «i» è quella di tutte le pagine dello studio
 * (`SuggerimentoDellaI`), che si apre anche al tocco. Senza esempio, l'etichetta da sola.
 */
import SuggerimentoDellaI from '@/components/assemblee/convocazione/SuggerimentoDellaI.vue';

defineProps<{ per?: string; testo: string; esempio?: string }>();
</script>

<template>
    <div class="mb-1 flex items-center gap-1.5">
        <label :for="per" class="text-xs font-medium text-muted-foreground">{{ testo }}</label>
        <SuggerimentoDellaI v-if="esempio" :testo="esempio" :testid="per ? `info-${per}` : undefined" />
    </div>
</template>
