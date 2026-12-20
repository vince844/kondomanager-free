<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * «La tua convocazione» (tappa 15): come le è arrivato l'avviso, quando è stato spedito e consegnato, e «Scarica il tuo avviso» (il suo, mai il
 * fascicolo con gli indirizzi degli altri, decisione 640 (3)). Senza l'invio registrato lo dice.
 */
import { trans } from 'laravel-vue-i18n';
import { Download } from 'lucide-vue-next';
import { computed } from 'vue';
import RiquadroLaterale from '@/components/portale/dettaglio/RiquadroLaterale.vue';
import { CLASSE_AZIONE_DEL_PIEDE } from '@/lib/portale/elenco';
import { giornoInItaliano } from '@/lib/portale/posizione';
import type { ConvocazioneDellaPersona } from '@/types/portale';

defineOptions({ name: 'LaTuaConvocazione' });

const props = defineProps<{
    convocazione: ConvocazioneDellaPersona | null;
}>();

const spedita = computed(() =>
    props.convocazione
        ? trans('portale.assemblee.convocazione.spedita_valore', {
              mezzo: trans(`portale.assemblee.mezzi.${props.convocazione.mezzo}`),
              giorno: giornoInItaliano(props.convocazione.spedita),
          })
        : '',
);

const consegnata = computed(() => {
    const c = props.convocazione;
    if (!c || !c.consegnata_il) {
        return trans('portale.assemblee.convocazione.non_consegnata');
    }
    const giorno = giornoInItaliano(c.consegnata_il);

    return c.consegnata_alle
        ? trans('portale.assemblee.convocazione.consegnata_alle', { giorno, ora: c.consegnata_alle })
        : trans('portale.assemblee.convocazione.consegnata_il', { giorno });
});
</script>

<template>
    <RiquadroLaterale :titolo="trans('portale.assemblee.convocazione.titolo')" riquadro="la-tua-convocazione">
        <template v-if="convocazione">
            <p class="text-xs text-muted-foreground">{{ trans('portale.assemblee.convocazione.testo') }}</p>
            <div class="grid grid-cols-[auto_minmax(0,1fr)] items-start gap-x-3.5 gap-y-2.5 text-[13px]">
                <span class="text-muted-foreground">{{ trans('portale.assemblee.convocazione.spedita') }}</span>
                <span data-campo="spedita" class="font-medium text-foreground tabular-nums">{{ spedita }}</span>
                <span class="text-muted-foreground">{{ trans('portale.assemblee.convocazione.consegnata') }}</span>
                <span data-campo="consegnata" class="font-medium text-foreground tabular-nums">{{ consegnata }}</span>
            </div>
            <div v-if="convocazione.avviso_url">
                <a :href="convocazione.avviso_url" data-azione="scarica-avviso" :class="CLASSE_AZIONE_DEL_PIEDE">
                    <Download class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                    <span>{{ trans('portale.assemblee.convocazione.scarica') }}</span>
                </a>
            </div>
        </template>
        <p v-else data-campo="non-registrata" class="text-[13px] text-muted-foreground">{{ trans('portale.assemblee.convocazione.non_registrata') }}</p>
    </RiquadroLaterale>
</template>
