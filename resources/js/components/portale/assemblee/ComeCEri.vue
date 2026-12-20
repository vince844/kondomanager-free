<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * «Com'eri» (tappa 15): dal verbale registrato, la presenza della persona (o del suo delegato), l'ora d'ingresso e a quanti punti votati c'era.
 * Se il delegante è entrato in sala vale la sua presenza, non la delega: lo decide il server.
 */
import { trans } from 'laravel-vue-i18n';
import BadgeElenco from '@/components/BadgeElenco.vue';
import RiquadroLaterale from '@/components/portale/dettaglio/RiquadroLaterale.vue';
import { testoDellaPresenza } from '@/lib/portale/assemblee';
import { badge } from '@/lib/portale/elenco';
import type { ComeCEri } from '@/types/portale';
import { computed } from 'vue';

defineOptions({ name: 'ComeCEri' });

const props = defineProps<{
    comeCEri: ComeCEri;
}>();

const testo = computed(() => testoDellaPresenza(props.comeCEri));
const voce = computed(() => badge('presenza', testo.value.badge, props.comeCEri.presenza === 'assente' ? 'grigio' : 'verde', true));
</script>

<template>
    <RiquadroLaterale :titolo="trans('portale.assemblee.come_c_eri.titolo')" riquadro="come-c-eri">
        <template #accanto>
            <BadgeElenco data-campo="presenza" :class="voce.classi">
                <span class="size-1.5 shrink-0 rounded-full" :class="voce.pallino" aria-hidden="true" />
                <span>{{ voce.testo }}</span>
            </BadgeElenco>
        </template>
        <p class="text-xs text-muted-foreground">{{ trans('portale.assemblee.come_c_eri.testo') }}</p>
        <div class="grid grid-cols-[auto_minmax(0,1fr)] items-start gap-x-3.5 gap-y-2.5 text-[13px]">
            <span class="text-muted-foreground">{{ trans('portale.assemblee.come_c_eri.in_sala') }}</span>
            <span data-campo="in-sala" class="font-medium text-foreground">{{ testo.inSala }}</span>
            <span class="text-muted-foreground">{{ trans('portale.assemblee.come_c_eri.ai_voti') }}</span>
            <span data-campo="ai-voti" class="font-medium text-foreground">{{ testo.aiVoti }}</span>
        </div>
    </RiquadroLaterale>
</template>
