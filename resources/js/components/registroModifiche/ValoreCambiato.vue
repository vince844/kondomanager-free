<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Un dato cambiato, nella «Storia» e nel registro delle modifiche (decisione 1008): su due righe, «Prima» con il valore in grigio e «Dopo» con il
 * valore in nero. Prima il valore di una volta era barrato, e una lista lunga barrata non si leggeva.
 *
 * - Sopra, «Dato cambiato:» e il nome del dato (decisione 1009): il nome da solo («Condomini») non diceva che era il nome del dato.
 * - Il vuoto si scrive «vuoto», in corsivo grigio.
 * - Un dato segreto (la password della posta) dice solo «cambiata», su una riga.
 * - La grandezza del testo è quella di chi lo usa; le parole «Prima» e «Dopo» sono piccole.
 * - Con `taglia` (la tabella del registro, decisione 1452) «Prima» e «Dopo» hanno due righe ciascuno, con «…»; quello davvero tagliato è sottolineato
 *   a puntini e apre il cassetto a destra con «Dato cambiato: …» in testa e «Prima» e «Dopo» interi. Senza (la «Storia», dove si leggono) i testi
 *   restano interi: per questo è spento di serie.
 */
import { computed, ref } from 'vue';
import CassettoTestoIntero from '@/components/CassettoTestoIntero.vue';
import { useTestoTagliato } from '@/composables/useTestoTagliato';
import { valore } from '@/lib/registroModifiche/registro';

const props = defineProps<{
    etichetta?: string | null;
    prima: string | null;
    dopo: string | null;
    segreto?: boolean;
    /** Due righe per valore, con il cassetto quando sono tagliati. */
    taglia?: boolean;
    /** Sotto la testa del cassetto: su che cosa (l'anagrafica, il documento). */
    sottotitolo?: string | null;
}>();

const vuoto = (v: string | null) => v === null || v === '';

const rigaPrima = ref<HTMLElement | null>(null);
const rigaDopo = ref<HTMLElement | null>(null);
const tagliati = useTestoTagliato([rigaPrima, rigaDopo], () => [props.taglia, props.segreto, props.prima, props.dopo]);
const primaTagliato = computed(() => Boolean(props.taglia) && tagliati.value[0] === true);
const dopoTagliato = computed(() => Boolean(props.taglia) && tagliati.value[1] === true);

const aperto = ref(false);
/** Il cassetto si monta al primo clic e poi resta, come quello della descrizione (`DescrizioneTagliata`). */
const montato = ref(false);
function apri(): void {
    montato.value = true;
    aperto.value = true;
}
const titoloCassetto = computed(() => (props.etichetta ? `Dato cambiato: ${props.etichetta}` : 'Dato cambiato'));
const testi = computed(() => [
    { chiave: 'prima', etichetta: 'Prima', testo: valore(props.prima), vuoto: vuoto(props.prima) },
    { chiave: 'dopo', etichetta: 'Dopo', testo: valore(props.dopo), vuoto: vuoto(props.dopo) },
]);
const PULSANTE = 'w-full min-w-0 cursor-pointer text-left';
const SOTTOLINEATO = 'underline decoration-dotted underline-offset-2';
</script>

<template>
    <span v-if="etichetta" class="block text-xs text-slate-500 dark:text-slate-400" data-testid="dato-cambiato">
        Dato cambiato: <span class="font-medium text-slate-700 dark:text-slate-300" data-testid="etichetta-dato">{{ etichetta }}</span>
    </span>
    <span v-if="segreto" class="block break-words" data-testid="valore-dato">{{ valore(dopo) }}</span>
    <span v-else-if="!taglia" class="grid grid-cols-[2.75rem_minmax(0,1fr)] items-baseline gap-x-2 gap-y-0.5" data-testid="valore-dato">
        <span class="text-xs text-slate-500 dark:text-slate-400">Prima</span>
        <span
            class="min-w-0 break-words"
            :class="vuoto(prima) ? 'italic text-slate-500 dark:text-slate-400' : 'text-slate-500 dark:text-slate-400'"
            data-testid="valore-prima"
        >{{ valore(prima) }}</span>
        <span class="text-xs text-slate-500 dark:text-slate-400">Dopo</span>
        <span
            class="min-w-0 break-words"
            :class="vuoto(dopo) ? 'italic text-slate-500 dark:text-slate-400' : 'font-medium text-slate-900 dark:text-slate-100'"
            data-testid="valore-dopo"
        >{{ valore(dopo) }}</span>
    </span>
    <!-- Nel registro: due righe per valore; quello tagliato è un pulsante che apre il cassetto con i due testi interi (decisione 1452). -->
    <span v-else class="grid grid-cols-[2.75rem_minmax(0,1fr)] items-baseline gap-x-2 gap-y-0.5" data-testid="valore-dato">
        <span class="text-xs text-slate-500 dark:text-slate-400">Prima</span>
        <component
            :is="primaTagliato ? 'button' : 'span'"
            :type="primaTagliato ? 'button' : undefined"
            :class="[primaTagliato ? PULSANTE : 'min-w-0', vuoto(prima) ? 'italic text-slate-500 dark:text-slate-400' : 'text-slate-500 dark:text-slate-400']"
            :aria-label="primaTagliato ? 'Prima: apri il testo intero' : undefined"
            :data-apri-dato-cambiato="primaTagliato ? 'prima' : undefined"
            data-testid="valore-prima"
            @click="primaTagliato && apri()"
        ><span ref="rigaPrima" class="line-clamp-2 break-words" :class="primaTagliato ? SOTTOLINEATO : ''">{{ valore(prima) }}</span></component>
        <span class="text-xs text-slate-500 dark:text-slate-400">Dopo</span>
        <component
            :is="dopoTagliato ? 'button' : 'span'"
            :type="dopoTagliato ? 'button' : undefined"
            :class="[dopoTagliato ? PULSANTE : 'min-w-0', vuoto(dopo) ? 'italic text-slate-500 dark:text-slate-400' : 'font-medium text-slate-900 dark:text-slate-100']"
            :aria-label="dopoTagliato ? 'Dopo: apri il testo intero' : undefined"
            :data-apri-dato-cambiato="dopoTagliato ? 'dopo' : undefined"
            data-testid="valore-dopo"
            @click="dopoTagliato && apri()"
        ><span ref="rigaDopo" class="line-clamp-2 break-words" :class="dopoTagliato ? SOTTOLINEATO : ''">{{ valore(dopo) }}</span></component>
        <CassettoTestoIntero v-if="montato" v-model:open="aperto" :titolo="titoloCassetto" :sottotitolo="sottotitolo" :testi="testi" />
    </span>
</template>
