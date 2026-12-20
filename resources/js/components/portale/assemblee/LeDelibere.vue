<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Le delibere dopo la riunione (tappa 15): per ogni punto l'esito e, sotto, come ha votato la persona o il suo delegato, dal verbale registrato.
 * Un punto non votato non ha la riga del voto.
 */
import { trans } from 'laravel-vue-i18n';
import BadgeElenco from '@/components/BadgeElenco.vue';
import { badgeDellEsito, rigaDellaDelibera } from '@/lib/portale/assemblee';
import type { DeliberaDelPunto } from '@/types/portale';

defineOptions({ name: 'LeDelibere' });

defineProps<{
    delibere: DeliberaDelPunto[];
}>();
</script>

<template>
    <div data-riquadro="le-delibere">
        <p class="text-sm font-semibold text-foreground">{{ trans('portale.assemblee.delibere.titolo') }}</p>
        <p class="mt-0.5 text-xs text-muted-foreground">{{ trans('portale.assemblee.delibere.testo') }}</p>

        <ul class="mt-2.5 divide-y divide-border/60 border-t border-border/60">
            <li v-for="delibera in delibere" :key="delibera.numero" :data-delibera="delibera.numero" class="flex items-start justify-between gap-3 py-2.5">
                <div class="flex min-w-0 items-baseline gap-2.5">
                    <span class="w-4 shrink-0 text-right text-sm font-semibold text-muted-foreground tabular-nums">{{ delibera.numero }}.</span>
                    <div class="min-w-0">
                        <p data-campo="titolo" class="text-sm text-foreground">{{ delibera.titolo }}</p>
                        <p v-if="rigaDellaDelibera(delibera)" data-campo="voto" class="mt-0.5 text-[13px] text-muted-foreground">{{ rigaDellaDelibera(delibera) }}</p>
                    </div>
                </div>
                <BadgeElenco data-campo="esito" :data-esito="delibera.esito" :class="badgeDellEsito(delibera.esito).classi">
                    {{ badgeDellEsito(delibera.esito).testo }}
                </BadgeElenco>
            </li>
        </ul>
    </div>
</template>
