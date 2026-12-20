<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La descrizione di una card, tagliata con «…» (decisione 1449): nei documenti dello studio, della persona e del fornitore e nell'agenda, come
 * nelle comunicazioni e nelle segnalazioni.
 *
 * - Una riga al computer e due al telefono: la card del computer passa `righe` 1, quella del telefono 2; una card che è la stessa sui due schermi
 *   passa `righe` 1 e `righe-al-telefono` 2.
 * - **Solo quando è davvero tagliata** (`useTestoTagliato`: si misura, non si indovina) la riga è sottolineata a puntini, come «2 persone»
 *   nell'agenda, ed è un pulsante che apre il cassetto a destra (`CassettoTestoIntero`): in testa «Descrizione» e il nome del documento o il titolo
 *   dell'evento, sotto il testo intero. Una descrizione corta resta un paragrafo, senza pulsante e senza cassetto.
 * - Gli attributi passati da fuori (il margine, `data-descrizione-documento`) vanno sulla riga.
 */
import { computed, ref } from 'vue';
import CassettoTestoIntero from '@/components/CassettoTestoIntero.vue';
import { useTestoTagliato } from '@/composables/useTestoTagliato';

const props = withDefaults(
    defineProps<{
        testo: string;
        /** La testa del cassetto. */
        titolo?: string;
        /** Il nome del documento o il titolo dell'evento, sotto la testa del cassetto. */
        sottotitolo?: string | null;
        righe?: 1 | 2;
        /** Le righe sotto `md`, quando la stessa card serve al computer e al telefono. */
        righeAlTelefono?: 2;
    }>(),
    { titolo: 'Descrizione', sottotitolo: null, righe: 1, righeAlTelefono: undefined },
);

const riga = ref<HTMLElement | null>(null);
const tagliati = useTestoTagliato([riga], () => [props.testo, props.righe, props.righeAlTelefono]);
const tagliata = computed(() => tagliati.value[0] === true);
const aperto = ref(false);
/** Il cassetto si monta al primo clic e poi resta: aperto, non si chiude da solo se la finestra cambia larghezza e la riga non è più tagliata. */
const montato = ref(false);
function apri(): void {
    montato.value = true;
    aperto.value = true;
}

/** Le classi scritte per intero, perché il foglio di stile le trovi. */
const taglio = computed(() => {
    if (props.righeAlTelefono === 2 && props.righe === 1) return 'line-clamp-2 md:line-clamp-1';
    return props.righe === 2 ? 'line-clamp-2' : 'line-clamp-1';
});
const testi = computed(() => [{ chiave: 'descrizione', testo: props.testo }]);
</script>

<template>
    <div class="min-w-0" :data-descrizione-tagliata="tagliata ? 'si' : 'no'">
        <button
            v-if="tagliata"
            type="button"
            data-apri-descrizione
            class="block w-full min-w-0 cursor-pointer text-left text-[13px] leading-snug text-muted-foreground hover:text-foreground"
            :aria-label="`${titolo}: apri il testo intero`"
            @click="apri"
        >
            <span ref="riga" class="break-words underline decoration-dotted underline-offset-2" :class="taglio">{{ testo }}</span>
        </button>
        <p v-else class="text-[13px] leading-snug text-muted-foreground">
            <span ref="riga" class="break-words" :class="taglio">{{ testo }}</span>
        </p>
        <CassettoTestoIntero v-if="montato" v-model:open="aperto" :titolo="titolo" :sottotitolo="sottotitolo" :testi="testi" />
    </div>
</template>
