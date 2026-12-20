<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import RiquadroLaterale from '@/components/portale/dettaglio/RiquadroLaterale.vue';
import { Badge } from '@/components/ui/badge';
import { testoDellaTappa, tonoDellEsito } from '@/lib/portale/assemblee';
import { classiDelBadge } from '@/lib/portale/casa';
import type { TappaDellaSegnalazione } from '@/types/portale';

/*
 * Le tappe della segnalazione, dalla più vecchia, nella colonna di destra come i riquadri dello studio (decisione 1533).
 */
defineOptions({
    name: 'ComEAndata',
});

defineProps<{
    tappe: TappaDellaSegnalazione[];
    tua: boolean;
}>();

function numeroDelGiorno(data: string): string {
    const soloGiorno = data.trim().split(' ')[0];
    const parti = soloGiorno.split('-');

    return parti.length === 3 ? parti[2] : soloGiorno;
}
</script>

<template>
    <RiquadroLaterale :titolo="trans('portale.com_e_andata.titolo')" riquadro="com-e-andata">
        <p data-campo="riga" class="text-xs text-muted-foreground">
            {{ trans(tua ? 'portale.com_e_andata.testo' : 'portale.com_e_andata.testo_altri') }}
        </p>
        <ul class="-mx-4 -mb-1.5 divide-y divide-border/60 border-t border-border/60">
            <li
                v-for="(tappa, indice) in tappe"
                :key="`${tappa.tipo}-${indice}`"
                :data-tappa="tappa.tipo"
                class="flex items-start gap-2.5 px-4 py-2.5"
            >
                <div
                    data-giorno
                    class="w-11 shrink-0 rounded-lg border border-border py-0.5 text-center leading-[1.15]"
                >
                    <b class="block text-base font-bold text-foreground tabular-nums">
                        {{ numeroDelGiorno(tappa.giorno) }}
                    </b>
                    <span class="text-xs text-muted-foreground">{{ tappa.mese }}</span>
                </div>

                <div class="min-w-0">
                    <p class="text-sm font-medium text-foreground">
                        {{ testoDellaTappa(tappa, tua).titolo }}
                    </p>
                    <p
                        v-if="testoDellaTappa(tappa, tua).testo"
                        class="mt-px text-[13px] text-muted-foreground"
                    >
                        {{ testoDellaTappa(tappa, tua).testo }}
                    </p>
                </div>

                <div
                    v-if="tappa.tipo === 'portata_in_assemblea' && tappa.assemblea"
                    class="ml-auto flex shrink-0 flex-col items-end gap-1"
                >
                    <Link
                        :href="tappa.assemblea.href"
                        data-azione="apri-assemblea"
                        class="text-[13px] font-medium text-foreground underline underline-offset-[3px] whitespace-nowrap"
                    >
                        {{ trans('portale.com_e_andata.apri_assemblea') }}
                    </Link>
                </div>
                <div
                    v-else-if="tappa.tipo === 'deliberata' && tappa.esito"
                    class="ml-auto flex shrink-0 flex-col items-end gap-1"
                >
                    <Badge
                        variant="outline"
                        data-esito
                        :class="[
                            'rounded-md px-2 font-medium whitespace-nowrap',
                            classiDelBadge(tonoDellEsito(tappa.esito)),
                        ]"
                    >
                        {{ trans(`portale.assemblee.esiti.${tappa.esito}`) }}
                    </Badge>
                </div>
            </li>
        </ul>
    </RiquadroLaterale>
</template>
