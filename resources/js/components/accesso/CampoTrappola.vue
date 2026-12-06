<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
// Il campo trappola (Coda 944): nascosto (`display: none`) come nella vista del pacchetto, fuori dal tasto Tab e dai lettori di schermo; un programma che
// riempie ogni campo lo riempie, e il server ferma l'invio. Un campo nascosto il riempimento automatico del browser e dei gestori di password non lo tocca,
// e `autocomplete="nope"` perché Chrome ignora `off` sui dati dei profili (Fase 1-bis, RB-3): una persona vera non resta ferma. Il valore va nei dati del
// modulo con `v-model`.
defineProps<{ nome: string }>();
const valore = defineModel<string>({ default: '' });
</script>

<template>
    <div aria-hidden="true" style="display: none">
        <label :for="nome">Lascia vuoto questo campo</label>
        <input :id="nome" v-model="valore" type="text" :name="nome" tabindex="-1" autocomplete="nope" />
    </div>
</template>
