<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import Alert from '@/components/Alert.vue';
import type { Flash } from '@/types/flash';

defineOptions({
    name: 'AvvisoDelPortale',
});

// L'avviso in cima alla pagina dopo un salvataggio o un'azione: legge `flash.message` dai dati condivisi, come le pagine di prima.
// Il verde si chiude da solo; l'errore e l'avvertenza restano finché non li chiudi (`Alert.vue`). Senza messaggio, niente.
const page = usePage<{ flash?: { message?: Flash | null } }>();
const messaggio = computed(() => page.props?.flash?.message ?? null);

// Ogni risposta del server che chiede `flash` porta un messaggio nuovo, anche con lo stesso testo di prima («Commento pubblicato.» per due
// commenti di fila): la chiave cambia e l'avviso si riaccende, anche se il primo si era già chiuso da solo o con la X. Le ricariche che non
// chiedono `flash` (filtri, ricerca, «Mostra altri») lasciano il messaggio di prima, e l'avviso resta com'è.
const giro = ref(0);
watch(messaggio, () => {
    giro.value += 1;
});
</script>

<template>
    <!-- Il margine sta sull'avviso, non sull'involucro: chiuso l'avviso, in cima alla pagina non resta uno spazio vuoto. -->
    <div v-if="messaggio" data-avviso-portale>
        <Alert :key="giro" class="mb-4" :message="messaggio.message" :type="messaggio.type" />
    </div>
</template>
