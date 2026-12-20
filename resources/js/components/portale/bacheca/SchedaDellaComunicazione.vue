<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Una comunicazione nella bacheca del portale (tappa 14, bozza D): la scheda comune degli elenchi. Nel piede «Inviata da <studio> il 23/11» e lo
 * stato della lettura come passo (decisione 1490), a destra i commenti e gli allegati; «Leggi e conferma» piccolo, solo per le da confermare
 * (scelta 3). Al telefono il piede è chiuso dietro «Dettagli» (scelta 10).
 */
import { Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';
import PassiDelPiede from '@/components/portale/elenco/PassiDelPiede.vue';
import SchedaDellElenco from '@/components/portale/elenco/SchedaDellElenco.vue';
import { CLASSE_AZIONE_PIEDE_PIENA } from '@/lib/cardElenco';
import { badgeDellaScheda, numeriDellaComunicazione, passiDellaComunicazione } from '@/lib/portale/bacheca';
import { quadratinoDelGiorno } from '@/lib/portale/elenco';
import type { ComunicazioneNellaBacheca } from '@/types/portale';

const props = defineProps<{
    comunicazione: ComunicazioneNellaBacheca;
    oggi: string;
}>();

const giorno = computed(() => quadratinoDelGiorno(props.comunicazione.giorno));
const passi = computed(() => passiDellaComunicazione(props.comunicazione, props.oggi));
const numeri = computed(() => numeriDellaComunicazione(props.comunicazione));
</script>

<template>
    <SchedaDellElenco
        :data-comunicazione="comunicazione.id"
        :numero="giorno.numero"
        :mese="giorno.mese"
        :titolo="comunicazione.titolo"
        :href="comunicazione.href"
        :testo="comunicazione.incipit"
        :badge="badgeDellaScheda(comunicazione)"
        :in-evidenza="comunicazione.in_evidenza"
        piede-al-telefono="chiuso"
    >
        <template #piede>
            <PassiDelPiede :passi="passi" />
        </template>
        <template #piede-destra>
            <span v-for="testo in numeri" :key="testo" data-campo="numeri">{{ testo }}</span>
            <Link v-if="comunicazione.da_confermare" :href="comunicazione.href" data-azione="leggi-e-conferma" :class="CLASSE_AZIONE_PIEDE_PIENA">
                {{ trans('portale.bacheca.azioni.leggi_e_conferma') }}
            </Link>
        </template>
    </SchedaDellElenco>
</template>
