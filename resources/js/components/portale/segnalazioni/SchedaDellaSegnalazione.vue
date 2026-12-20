<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Una segnalazione nell'elenco del portale (tappa 14, bozza C): la scheda comune degli elenchi. A destra lo stato, la priorità e il luogo come
 * etichetta grigia (scelta 5); sotto il titolo «Approvata, punto 4» quando è passata dall'assemblea (scelta 4); nel piede i tre passi
 * «Inviata il … → Presa in carico → Risolta» con i loro giorni (decisione 1488). Al telefono il piede è aperto (scelta 10).
 */
import { computed } from 'vue';
import PassiDelPiede from '@/components/portale/elenco/PassiDelPiede.vue';
import SchedaDellElenco from '@/components/portale/elenco/SchedaDellElenco.vue';
import { quadratinoDelGiorno } from '@/lib/portale/elenco';
import { badgeDellaSegnalazione, numeriDellaSegnalazione, passiDellaSegnalazione, testoDellAssemblea } from '@/lib/portale/segnalazioni';
import type { SegnalazioneNellElenco } from '@/types/portale';

const props = defineProps<{
    segnalazione: SegnalazioneNellElenco;
    oggi: string;
}>();

const giorno = computed(() => quadratinoDelGiorno(props.segnalazione.giorno));
const passi = computed(() => passiDellaSegnalazione(props.segnalazione, props.oggi));
const assemblea = computed(() => testoDellAssemblea(props.segnalazione));
</script>

<template>
    <SchedaDellElenco
        :data-segnalazione="segnalazione.id"
        :numero="giorno.numero"
        :mese="giorno.mese"
        :titolo="segnalazione.titolo"
        :href="segnalazione.href"
        :testo="segnalazione.incipit ?? null"
        :badge="badgeDellaSegnalazione(segnalazione)"
    >
        <template v-if="assemblea" #sotto-titolo>
            <p data-campo="assemblea" class="mt-0.5 text-xs font-medium text-foreground">{{ assemblea }}</p>
        </template>
        <template #piede>
            <PassiDelPiede :passi="passi" />
        </template>
        <template #piede-destra>
            <span v-for="testo in numeriDellaSegnalazione(segnalazione)" :key="testo" data-campo="numeri">{{ testo }}</span>
        </template>
    </SchedaDellElenco>
</template>
