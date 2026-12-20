<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * L'elenco delle segnalazioni vuoto (tappa 14): lo stesso vuoto delle altre pagine (`VuotoNellaScheda` nella cornice della scheda,
 * decisione 1532), con le parole della casella scelta («Nessuna segnalazione aperta.») e, sotto, il pulsante che la pagina passa
 * (per esempio «Mostra tutte»). Una ricerca senza risultati dice tutto nel titolo.
 */
import { trans } from 'laravel-vue-i18n';
import { ClipboardList, Search } from 'lucide-vue-next';
import { computed } from 'vue';
import VuotoNellaScheda from '@/components/portale/VuotoNellaScheda.vue';
import type { FiltroDelloStato, SchedaDelleSegnalazioni } from '@/types/portale';

const props = defineProps<{
    scheda: SchedaDelleSegnalazioni;
    stato: FiltroDelloStato;
    cerca: string;
}>();

const messaggio = computed(() => {
    const cercata = props.cerca.trim();
    if (cercata !== '') {
        return trans('portale.segnalazioni.vuoto.cerca', { cerca: cercata });
    }
    if (props.stato !== 'tutte') {
        return trans(`portale.segnalazioni.vuoto.${props.stato}`);
    }

    return trans(`portale.segnalazioni.vuoto.${props.scheda}`);
});
</script>

<template>
    <!-- Lo stesso vuoto delle altre pagine del portale e delle schede dello studio (decisione 1532). -->
    <div data-stato-vuoto class="flex rounded-xl border border-border bg-card">
        <VuotoNellaScheda
            :icona="cerca.trim() ? Search : ClipboardList"
            :titolo="
                cerca.trim()
                    ? messaggio
                    : trans(scheda === 'palazzo' ? 'portale.segnalazioni.vuoto.titolo_palazzo' : 'portale.segnalazioni.vuoto.titolo_tue')
            "
            :testo="cerca.trim() ? null : messaggio"
        >
            <slot v-if="$slots.default" />
        </VuotoNellaScheda>
    </div>
</template>
