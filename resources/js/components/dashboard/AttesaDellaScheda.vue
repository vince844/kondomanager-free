<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Una scheda della dashboard dello studio mentre i suoi dati arrivano (le prop differite): l'icona degli elenchi (`ElencoInCaricamento`,
 * decisione 1345), non i riquadri grigi (decisione 1446).
 *
 * Il contenuto del posto (`slot`) non si vede: tiene lo spazio che la scheda avrà, così la pagina non salta quando i dati arrivano. Se l'attesa
 * supera il ritardo degli elenchi (`useCaricamentoVisibile`) compare il cerchio che gira, con la frase; una risposta veloce non mostra niente.
 * `compatta` è per un riquadro basso, come «Condomini recenti» con una riga sola: il cerchio e la frase stanno su una riga, in mezzo.
 */
import { onMounted, ref } from 'vue';
import { useCaricamentoVisibile } from '@/composables/useTabellaServer';

withDefaults(
    defineProps<{
        frase: string;
        compatta?: boolean;
    }>(),
    { compatta: false },
);

// L'attesa comincia quando il posto compare: il conto del ritardo parte da lì. Finisce quando la pagina lo toglie, con i dati arrivati.
const inAttesa = ref(false);
const visibile = useCaricamentoVisibile(inAttesa);
onMounted(() => {
    inAttesa.value = true;
});
</script>

<template>
    <div class="relative" aria-busy="true">
        <div class="invisible" aria-hidden="true">
            <slot />
        </div>
        <div v-if="visibile" data-icona-caricamento class="pointer-events-none absolute inset-0 z-10" role="status">
            <div v-if="compatta" class="flex h-full items-center justify-center gap-2.5 text-muted-foreground">
                <span class="size-5 animate-spin rounded-full border-2 border-muted-foreground/20 border-t-foreground/70" aria-hidden="true" />
                <span class="text-sm">{{ frase }}</span>
            </div>
            <div v-else class="sticky top-[40vh] flex flex-col items-center gap-3 py-12 text-muted-foreground">
                <span class="size-7 animate-spin rounded-full border-2 border-muted-foreground/20 border-t-foreground/70" aria-hidden="true" />
                <span class="text-sm">{{ frase }}</span>
            </div>
        </div>
    </div>
</template>
