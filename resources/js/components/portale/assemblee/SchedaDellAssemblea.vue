<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Un'assemblea che non è in arrivo, nell'elenco (tappa 15): la scheda comune con il titolo «Assemblea ordinaria», sotto «3 punti all'ordine del giorno ·
 * tenuta in seconda convocazione», i badge dello stato (con il pallino) e del tipo (etichetta), nel piede i passi con i giorni e a destra «Tu: …»
 * solo quando il server lo manda. Niente indigo, viola o porpora (decisione 1515). Sul telefono il piede è chiuso dietro «Dettagli», come la bacheca.
 */
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';
import PassiDelPiede from '@/components/portale/elenco/PassiDelPiede.vue';
import SchedaDellElenco from '@/components/portale/elenco/SchedaDellElenco.vue';
import PiedeDelTu from '@/components/portale/assemblee/PiedeDelTu.vue';
import {
    badgeDelTipoDellAssemblea,
    badgeDelloStatoDellAssemblea,
    passiDelPiedeDellAssemblea,
    rigaDellAltra,
} from '@/lib/portale/assemblee';
import { quadratinoDelGiorno } from '@/lib/portale/elenco';
import type { AssembleaNellElenco } from '@/types/portale';

defineOptions({ name: 'SchedaDellAssemblea' });

const props = defineProps<{
    assemblea: AssembleaNellElenco;
    oggi: string;
}>();

const giorno = computed(() => quadratinoDelGiorno(props.assemblea.giorno));
const badge = computed(() => [badgeDelloStatoDellAssemblea(props.assemblea.stato), badgeDelTipoDellAssemblea(props.assemblea.tipo)]);
const passi = computed(() => passiDelPiedeDellAssemblea(props.assemblea.passi, props.oggi));
</script>

<template>
    <SchedaDellElenco
        :data-assemblea="assemblea.id"
        :data-stato-assemblea="assemblea.stato"
        :numero="giorno.numero"
        :mese="giorno.mese"
        :titolo="trans(`portale.assemblee.tipi.${assemblea.tipo}`)"
        :href="assemblea.href"
        :testo="rigaDellAltra(assemblea)"
        :badge="badge"
        piede-al-telefono="chiuso"
    >
        <template #piede>
            <PassiDelPiede :passi="passi" />
        </template>
        <template v-if="assemblea.tu" #piede-destra>
            <PiedeDelTu :tu="assemblea.tu" />
        </template>
    </SchedaDellElenco>
</template>
