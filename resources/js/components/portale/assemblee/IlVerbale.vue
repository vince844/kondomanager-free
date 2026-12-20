<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * «Il verbale» (tappa 15): la copia registrata, pubblicata dallo studio nel portale, con il giorno, il numero del registro e l'impronta. «Apri» la
 * legge in una scheda nuova, «Scarica il verbale» la salva. Il file è sempre quello registrato. Chi è convocato solo per alcuni punti non ha i pulsanti:
 * il verbale intero parla anche degli altri punti, e lo chiede allo studio.
 */
import { trans } from 'laravel-vue-i18n';
import { Download, ExternalLink } from 'lucide-vue-next';
import RiquadroLaterale from '@/components/portale/dettaglio/RiquadroLaterale.vue';
import { CLASSE_AZIONE_DEL_PIEDE } from '@/lib/portale/elenco';
import { giornoInItaliano } from '@/lib/portale/posizione';
import type { VerbaleNelPortale } from '@/types/portale';

defineOptions({ name: 'IlVerbale' });

defineProps<{
    verbale: VerbaleNelPortale;
}>();
</script>

<template>
    <RiquadroLaterale :titolo="trans('portale.assemblee.verbale.titolo')" riquadro="il-verbale">
        <template v-if="verbale.per_alcuni_punti">
            <p data-campo="copia" class="text-[13px] text-muted-foreground tabular-nums">
                {{ trans('portale.assemblee.verbale.breve', { giorno: giornoInItaliano(verbale.registrato_il), numero: verbale.numero }) }}
            </p>
            <p data-campo="per-alcuni-punti" class="text-[13px] text-foreground">{{ trans('portale.assemblee.verbale.per_alcuni_punti') }}</p>
        </template>
        <p v-else data-campo="copia" class="text-[13px] text-muted-foreground tabular-nums">
            {{ trans('portale.assemblee.verbale.copia', { giorno: giornoInItaliano(verbale.registrato_il), numero: verbale.numero, impronta: verbale.impronta }) }}
        </p>
        <div v-if="verbale.apri_url || verbale.scarica_url" class="flex flex-wrap items-center gap-1.5">
            <a v-if="verbale.apri_url" :href="verbale.apri_url" target="_blank" rel="noopener" data-azione="apri-verbale" :class="CLASSE_AZIONE_DEL_PIEDE">
                <ExternalLink class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                <span>{{ trans('portale.assemblee.verbale.apri') }}</span>
            </a>
            <a v-if="verbale.scarica_url" :href="verbale.scarica_url" data-azione="scarica-verbale" :class="CLASSE_AZIONE_DEL_PIEDE">
                <Download class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                <span>{{ trans('portale.assemblee.verbale.scarica') }}</span>
            </a>
        </div>
    </RiquadroLaterale>
</template>
