<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * L'assemblea in arrivo nell'elenco (tappa 15, bozza approvata, decisione 1521): la scheda comune degli elenchi con un corpo. Sotto il titolo i
 * punti e la convocazione; nel corpo il riquadro grigio con la prima convocazione, la seconda e il luogo, l'ordine del giorno in due colonne,
 * e a destra «Apri» e «Dai la delega» (o «Cambia la delega»), alti 28 px come le azioni delle altre schede (decisione 1538). Nel piede i passi
 * e «Tu: …». Sul telefono i pulsanti stanno uno sopra l'altro, «Dai la delega» per primo.
 */
import { Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';
import PassiDelPiede from '@/components/portale/elenco/PassiDelPiede.vue';
import SchedaDellElenco from '@/components/portale/elenco/SchedaDellElenco.vue';
import ConvocazioniDellAssemblea from '@/components/portale/assemblee/ConvocazioniDellAssemblea.vue';
import OrdineDelGiorno from '@/components/portale/assemblee/OrdineDelGiorno.vue';
import PiedeDelTu from '@/components/portale/assemblee/PiedeDelTu.vue';
import {
    badgeDelTipoDellAssemblea,
    badgeDelloStatoDellAssemblea,
    passiDelPiedeDellAssemblea,
    rigaDellInArrivo,
} from '@/lib/portale/assemblee';
import { CLASSE_AZIONE_DEL_PIEDE, CLASSE_AZIONE_DEL_PIEDE_PIENA, quadratinoDelGiorno } from '@/lib/portale/elenco';
import type { AssembleaInArrivo } from '@/types/portale';

defineOptions({ name: 'SchedaInArrivo' });

const props = defineProps<{
    assemblea: AssembleaInArrivo;
    oggi: string;
}>();

const giorno = computed(() => quadratinoDelGiorno(props.assemblea.giorno));
const badge = computed(() => [badgeDelloStatoDellAssemblea(props.assemblea.stato), badgeDelTipoDellAssemblea(props.assemblea.tipo)]);
const passi = computed(() => passiDelPiedeDellAssemblea(props.assemblea.passi, props.oggi));
const delegaGiaData = computed(() => props.assemblea.tu?.come === 'delega');
</script>

<template>
    <SchedaDellElenco
        :data-assemblea="assemblea.id"
        data-in-arrivo
        :numero="giorno.numero"
        :mese="giorno.mese"
        :titolo="trans(`portale.assemblee.tipi.${assemblea.tipo}`)"
        :href="assemblea.href"
        :testo="rigaDellInArrivo(assemblea.punti.length, assemblea.convocazione)"
        :badge="badge"
    >
        <template #corpo>
            <ConvocazioniDellAssemblea :prima="assemblea.prima" :seconda="assemblea.seconda" :luogo="assemblea.luogo" />

            <div v-if="assemblea.punti.length > 0" data-riga="ordine-del-giorno" :class="assemblea.prima || assemblea.seconda || assemblea.luogo ? 'mt-3.5' : ''">
                <p class="mb-1.5 text-xs font-medium text-muted-foreground">{{ trans('portale.assemblee.ordine_del_giorno') }}</p>
                <OrdineDelGiorno :punti="assemblea.punti" />
            </div>

            <div data-azioni class="mt-4 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <Link :href="assemblea.href" prefetch data-azione="apri" :class="[CLASSE_AZIONE_DEL_PIEDE, 'w-full justify-center sm:w-auto']">
                    {{ trans('portale.assemblee.apri') }}
                </Link>
                <Link
                    v-if="assemblea.puo_delegare && assemblea.delega_href"
                    :href="assemblea.delega_href"
                    data-azione="delega"
                    :class="[CLASSE_AZIONE_DEL_PIEDE_PIENA, 'w-full justify-center sm:w-auto']"
                >
                    {{ trans(delegaGiaData ? 'portale.delega.cambia' : 'portale.assemblee.dai_la_delega') }}
                </Link>
            </div>
        </template>

        <template #piede>
            <PassiDelPiede :passi="passi" />
        </template>
        <template v-if="assemblea.tu" #piede-destra>
            <PiedeDelTu :tu="assemblea.tu" />
        </template>
    </SchedaDellElenco>
</template>
