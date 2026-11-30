<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La frase di un'email ferma nelle schermate del registro degli invii: «Ferma dal 30/11: decidi nell'Action inbox», o il conto («2 ricevute sono ferme dal
 * 30/11: …»), con il collegamento all'Action inbox del condominio che apre da sola la finestra delle email ferme. Un collegamento normale: l'Action inbox
 * si apre per intero e legge `email_ferme` dall'indirizzo.
 */
import { DECIDI } from '@/lib/coda/emailFerme';

defineProps<{ prima: string; url: string }>();
</script>

<template>
    <span>{{ prima }}: <a :href="url" class="font-semibold underline underline-offset-2 hover:no-underline">{{ DECIDI }}</a></span>
</template>
