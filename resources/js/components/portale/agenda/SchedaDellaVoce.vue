<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Una voce dell'agenda (tappa 14, bozza A): la scheda comune degli elenchi. A destra «La tua rata» con il suo stato, o «Il condominio»; nel piede,
 * a sinistra l'orario della data o l'importo e le unità della rata, a destra il pulsante del bonifico, «Dettaglio» per una rata coperta dal credito
 * (1538) o «Come pagare» (scelta 7), il `.ics`
 * della sola voce e «Modifica» per una data che la persona può cambiare (`modifica_href`, tappa 16). Su una data che si ripete «Modifica»
 * chiede prima «Solo quella di … / Tutta la serie», come nello studio (`FinestraSerieDellaVoce.vue`, scelta di Vincenzo del 19/12/2026). Al
 * telefono il piede è chiuso dietro «Dettagli» (scelta 10).
 */
import { Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { CalendarPlus, Pencil } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import ImportoEuro from '@/components/portale/ImportoEuro.vue';
import FinestraSerieDellaVoce from '@/components/portale/agenda/FinestraSerieDellaVoce.vue';
import SchedaDellElenco from '@/components/portale/elenco/SchedaDellElenco.vue';
import { azioneDellaRata, badgeDellaVoce, testoDellaVoce } from '@/lib/portale/agenda';
import { CLASSE_AZIONE_DEL_PIEDE, CLASSE_AZIONE_DEL_PIEDE_PIENA, quadratinoDelGiorno } from '@/lib/portale/elenco';
import type { VoceDellAgenda } from '@/types/portale';

const props = defineProps<{
    voce: VoceDellAgenda;
}>();

const emit = defineEmits<{
    (e: 'apri-rata', promemoriaId: number): void;
}>();

const giorno = computed(() => quadratinoDelGiorno(props.voce.giorno));
const azione = computed(() => azioneDellaRata(props.voce));
const serieAperta = ref(false);
</script>

<template>
    <SchedaDellElenco
        :data-voce-agenda="voce.id"
        :data-tipo="voce.tipo"
        :numero="giorno.numero"
        :mese="giorno.mese"
        :titolo="voce.titolo"
        :href="voce.href"
        :testo="testoDellaVoce(voce) || null"
        :badge="badgeDellaVoce(voce)"
        piede-al-telefono="chiuso"
    >
        <template #piede>
            <span v-if="voce.tipo === 'rata'" data-campo="importo" class="tabular-nums">
                <ImportoEuro v-if="voce.importo !== null" :centesimi="voce.importo" />
                <template v-if="voce.importo !== null && voce.unita"> · </template>
                <template v-if="voce.unita">{{ voce.unita }}</template>
            </span>
            <span v-else-if="voce.orario" data-campo="orario">{{ voce.orario }}</span>
        </template>
        <template #piede-destra>
            <button
                v-if="(azione === 'bonifico' || azione === 'segnala_di_nuovo') && voce.promemoria"
                type="button"
                data-azione="segnala-bonifico"
                :class="CLASSE_AZIONE_DEL_PIEDE_PIENA"
                @click="emit('apri-rata', voce.promemoria.id)"
            >
                <!-- Il credito paga tutta la rata (rilievo V3 della tappa 5): la finestra della rata chiede allo studio di usarlo, e la voce lo dice. -->
                {{ voce.paga_il_credito ? trans('portale.bonifico.chiedi_il_credito') : trans(`portale.agenda.azioni.${azione}`) }}
            </button>
            <button
                v-else-if="azione === 'dettaglio' && voce.promemoria"
                type="button"
                data-azione="dettaglio"
                :class="CLASSE_AZIONE_DEL_PIEDE"
                @click="emit('apri-rata', voce.promemoria.id)"
            >
                {{ trans('portale.agenda.azioni.dettaglio') }}
            </button>
            <Link v-else-if="azione === 'come_pagare' && voce.posizione_href" :href="voce.posizione_href" data-azione="come-pagare" :class="CLASSE_AZIONE_DEL_PIEDE">
                {{ trans('portale.agenda.come_pagare') }}
            </Link>
            <a v-if="voce.calendario_url" :href="voce.calendario_url" download data-azione="aggiungi-al-calendario" :class="CLASSE_AZIONE_DEL_PIEDE">
                <CalendarPlus class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                <span>{{ trans('portale.agenda.aggiungi') }}</span>
            </a>
            <template v-if="voce.modifica_href && voce.modifica_serie_href">
                <button type="button" data-azione="modifica" :class="CLASSE_AZIONE_DEL_PIEDE" @click="serieAperta = true">
                    <Pencil class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                    <span>{{ trans('portale.agenda.azioni.modifica') }}</span>
                </button>
                <FinestraSerieDellaVoce
                    v-model:open="serieAperta"
                    :titolo="voce.titolo"
                    :giorno="voce.giorno"
                    :solo-quella-href="voce.modifica_href"
                    :tutta-href="voce.modifica_serie_href"
                />
            </template>
            <Link v-else-if="voce.modifica_href" :href="voce.modifica_href" data-azione="modifica" :class="CLASSE_AZIONE_DEL_PIEDE">
                <Pencil class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                <span>{{ trans('portale.agenda.azioni.modifica') }}</span>
            </Link>
        </template>
    </SchedaDellElenco>
</template>
