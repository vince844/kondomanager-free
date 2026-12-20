<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Lo stato della segnalazione nella colonna di destra, come «Gestione segnalazione» dello studio (decisione 1533): lo stato e la priorità
 * come i badge dell'elenco, chi la segue, il prossimo passo; il valore accanto all'etichetta (decisione 908). Sotto, chi decide lo stato.
 */
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';
import BadgeElenco from '@/components/BadgeElenco.vue';
import RiquadroLaterale from '@/components/portale/dettaglio/RiquadroLaterale.vue';
import { badgeDellaPriorita, badgeDelloStato, testoDelProssimo } from '@/lib/portale/segnalazioni';
import type { PrioritaDellaSegnalazione, ProssimoPasso, StatoDellaSegnalazione } from '@/types/portale';

defineOptions({
    name: 'AChePuntoE',
});

const props = defineProps<{
    stato: StatoDellaSegnalazione;
    priorita?: PrioritaDellaSegnalazione | null;
    seguitaDa: string | null;
    prossimo: ProssimoPasso | null;
    oggi: string;
}>();

const badgeStato = computed(() => badgeDelloStato(props.stato));
const badgePriorita = computed(() => (props.priorita ? badgeDellaPriorita(props.priorita) : null));
</script>

<template>
    <RiquadroLaterale :titolo="trans('portale.segnalazioni.scheda.a_che_punto')" riquadro="a-che-punto">
        <div class="grid grid-cols-[auto_minmax(0,1fr)] items-start gap-x-3.5 gap-y-2.5 text-[13px]">
            <span class="pt-0.5 text-muted-foreground">{{ trans('portale.segnalazioni.scheda.stato') }}</span>
            <span data-campo="stato" class="flex flex-wrap items-center">
                <BadgeElenco data-stato-segnalazione :class="badgeStato.classi">
                    <span class="size-1.5 shrink-0 rounded-full" :class="badgeStato.pallino" aria-hidden="true" />
                    <span>{{ badgeStato.testo }}</span>
                </BadgeElenco>
            </span>

            <template v-if="badgePriorita">
                <span class="pt-0.5 text-muted-foreground">{{ trans('portale.segnalazioni.scheda.priorita') }}</span>
                <span data-campo="priorita" class="flex flex-wrap items-center">
                    <BadgeElenco data-priorita-segnalazione :class="badgePriorita.classi">
                        <span class="size-1.5 shrink-0 rounded-full" :class="badgePriorita.pallino" aria-hidden="true" />
                        <span>{{ badgePriorita.testo }}</span>
                    </BadgeElenco>
                </span>
            </template>

            <template v-if="seguitaDa">
                <span class="text-muted-foreground">{{ trans('portale.segnalazioni.scheda.seguita_da') }}</span>
                <span data-campo="seguita-da" class="font-medium text-foreground">
                    {{ trans('portale.segnalazioni.scheda.seguita_valore', { nome: seguitaDa }) }}
                </span>
            </template>

            <template v-if="prossimo">
                <span class="text-muted-foreground">{{ trans('portale.segnalazioni.scheda.prossimo') }}</span>
                <span data-campo="prossimo" class="font-medium text-foreground tabular-nums">
                    {{ testoDelProssimo(prossimo, oggi) }}
                </span>
            </template>
        </div>
        <p data-campo="chi-decide" class="text-xs text-muted-foreground">{{ trans('portale.segnalazioni.scheda.a_che_punto_testo') }}</p>
    </RiquadroLaterale>
</template>
