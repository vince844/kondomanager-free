<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Il riquadro grigio delle convocazioni (tappa 15): prima convocazione, seconda e luogo, come nella scheda in arrivo e nella pagina («lunedì 14/12/2026,
 * ore 8:00»). Solo le caselle che l'avviso porta; se non ce n'è nessuna il riquadro non c'è.
 */
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';
import { quandoDellaConvocazione } from '@/lib/portale/assemblee';
import type { Convocazione } from '@/types/portale';

defineOptions({ name: 'ConvocazioniDellAssemblea' });

const props = defineProps<{
    prima: Convocazione | null;
    seconda: Convocazione | null;
    luogo: string | null;
}>();

const voci = computed(() => {
    const elenco: { chiave: string; etichetta: string; valore: string }[] = [];
    if (props.prima) {
        elenco.push({ chiave: 'prima', etichetta: trans('portale.assemblee.convocazioni.prima'), valore: quandoDellaConvocazione(props.prima) });
    }
    if (props.seconda) {
        elenco.push({ chiave: 'seconda', etichetta: trans('portale.assemblee.convocazioni.seconda'), valore: quandoDellaConvocazione(props.seconda) });
    }
    if (props.luogo) {
        elenco.push({ chiave: 'luogo', etichetta: trans('portale.assemblee.convocazioni.luogo'), valore: props.luogo });
    }

    return elenco;
});
</script>

<template>
    <dl v-if="voci.length > 0" data-convocazioni class="grid grid-cols-1 gap-x-6 gap-y-2.5 rounded-lg border border-border/70 bg-muted/30 px-3.5 py-3 md:grid-cols-3">
        <div v-for="voce in voci" :key="voce.chiave" :data-convocazione="voce.chiave" class="min-w-0">
            <dt class="text-xs text-muted-foreground">{{ voce.etichetta }}</dt>
            <dd class="mt-0.5 text-[13px] font-medium text-foreground md:text-sm">{{ voce.valore }}</dd>
        </div>
    </dl>
</template>
