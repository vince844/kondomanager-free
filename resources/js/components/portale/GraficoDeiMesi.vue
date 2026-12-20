<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed } from 'vue';
import { trans } from 'laravel-vue-i18n';
import { Bar } from 'vue-chartjs';
import { BarController, BarElement, CategoryScale, Chart, LinearScale, Tooltip } from 'chart.js';
import { useTemaDelGrafico } from '@/lib/gestionale/tesoreria/temaDelGrafico';
import { coloriDelGraficoDelPortale, datiDeiMesi, opzioniDelGrafico } from '@/lib/portale/grafici';
import type { VersatoNelMese } from '@/types/portale';

Chart.register(BarController, BarElement, CategoryScale, LinearScale, Tooltip);

const props = defineProps<{
    mesi: VersatoNelMese[];
}>();

const tema = useTemaDelGrafico();
const tavolozza = computed(() => {
    void tema.value;

    return coloriDelGraficoDelPortale();
});
const dati = computed(() => datiDeiMesi(props.mesi, tavolozza.value));
const opzioni = computed(() => opzioniDelGrafico(tavolozza.value, { compatto: false, impilato: false }));
const etichetta = computed(() => trans('portale.grafici.mesi'));
</script>

<template>
    <div data-grafico="mesi" role="img" :aria-label="etichetta" class="relative h-[220px] w-full">
        <Bar :key="tema" :data="dati as any" :options="opzioni as any" />
    </div>
</template>
