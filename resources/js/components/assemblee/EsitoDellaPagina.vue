<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { computed, onUnmounted, ref, watch } from 'vue';
import Alert from '@/components/Alert.vue';
import type { Flash } from '@/types/flash';

defineOptions({
    name: 'EsitoDellaPagina',
});

/**
 * L'esito del server nelle pagine delle assemblee («Salvato.», «Delega di Rossi a Neri segnata.», il motivo di una delega rifiutata). Le visite lo chiedevano
 * già (`only: [… 'flash']`), ma nessuna pagina lo mostrava. Resta in vista anche a metà pagina, perché i gesti stanno sotto e la pagina non torna in cima.
 * Il verde si chiude da solo; l'errore resta finché non lo chiudi (`Alert.vue`).
 */
const page = usePage<{ flash?: { message?: Flash | null } }>();
const messaggio = computed(() => page.props?.flash?.message ?? null);

// Un messaggio nuovo riaccende l'avviso. Inertia tiene l'oggetto di prima quando quello nuovo è uguale («Salvato.» due volte di fila): lo dice allora la
// visita, se ha chiesto `flash`. Una ricarica che non lo chiede lascia il messaggio di prima, e l'avviso resta com'è.
const giro = ref(0);
watch(messaggio, () => { giro.value += 1; });
let loChiede = false;
const viaInizio = router.on('start', (evento) => {
    const solo = (evento as CustomEvent<{ visit?: { only?: string[] } }>).detail?.visit?.only ?? [];
    loChiede = solo.length === 0 || solo.includes('flash');
});
const viaRiuscita = router.on('success', () => {
    if (loChiede) giro.value += 1;
    loChiede = false;
});
onUnmounted(() => {
    viaInizio();
    viaRiuscita();
});
</script>

<template>
    <Alert v-if="messaggio" :key="giro" :message="messaggio.message" :type="messaggio.type" class="sticky top-2 z-40" data-testid="esito-del-server" />
</template>
