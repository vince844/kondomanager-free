<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { type Component, computed } from 'vue';
import { trans } from 'laravel-vue-i18n';
import { CreditCard, FileCheck, Gavel, Megaphone } from 'lucide-vue-next';
import ImportoEuro from '@/components/portale/ImportoEuro.vue';
import AzioniDaFare from '@/components/portale/casa/AzioniDaFare.vue';
import { Badge } from '@/components/ui/badge';
import { useCurrencyFormatter } from '@/composables/useCurrencyFormatter';
import { classiDelBadge, classiDelTonoDelDaFare, fraseDelloSpaccato, statoDellaCosa, tonoDellaCosa } from '@/lib/portale/casa';
import type { CosaDaFare, TipoDaFare } from '@/types/portale';

/**
 * Una cosa da fare come riga (decisione 1658): l'icona, il titolo con il suo badge, la frase con il palazzo davanti quando la persona ne ha più d'uno, i
 * pulsanti a destra. Se i pulsanti non ci stanno accanto al testo vanno a capo; sul telefono stanno sotto, larghi quanto la riga.
 *
 * Un bonifico con una parte già scaduta e una no scrive lo spaccato come la parte scura (Coda 1232): «Da versare, € 460,00» e sotto «€ 230,00 già scaduti,
 * € 230,00 entro il 15/12». Il caso: Verdi ha due condomìni, e il secondo bonifico diceva «Da versare entro il 15/12, € 460,00».
 */
const props = withDefaults(
    defineProps<{
        cosa: CosaDaFare;
        /** Vero accanto alla parte scura del biglietto: il nero è del bonifico, qui i pulsanti sono bianchi. */
        accantoAlBonifico?: boolean;
    }>(),
    { accantoAlBonifico: false },
);

const emit = defineEmits<{
    (e: 'promemoria', id: number): void;
}>();

const ICONE: Record<TipoDaFare, Component> = {
    rata: CreditCard,
    delega: Gavel,
    conferma: Megaphone,
    verbale: FileCheck,
};

const { euro } = useCurrencyFormatter();
const spaccato = computed(() => fraseDelloSpaccato(props.cosa, euro));
const badgeStato = computed(() => statoDellaCosa(props.cosa));
const classiIcona = computed(() => classiDelTonoDelDaFare(tonoDellaCosa(props.cosa)));
const icona = computed(() => ICONE[props.cosa.tipo]);
</script>

<template>
    <div
        :data-da-fare="cosa.id"
        :data-tipo="cosa.tipo"
        class="flex min-w-0 flex-1 flex-col justify-center gap-2.5 border-border/60 px-4 py-3.5 not-first:border-t sm:flex-row sm:flex-wrap sm:content-center sm:items-center sm:justify-start sm:gap-x-4 sm:px-[18px]"
    >
        <div class="flex min-w-0 items-center gap-3 sm:flex-[1_1_220px]">
            <div :class="['flex size-[34px] shrink-0 items-center justify-center rounded-[9px] border', classiIcona]">
                <component :is="icona" class="size-4" aria-hidden="true" />
            </div>
            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                    <h3 class="text-sm font-semibold wrap-anywhere text-foreground">
                        <span data-campo="titolo">{{ spaccato ? trans('portale.casa.da_fare.da_versare') : cosa.titolo }}</span>
                        <template v-if="cosa.importo !== null">
                            <span>, </span>
                            <span data-campo="importo" class="whitespace-nowrap"><ImportoEuro :centesimi="cosa.importo" /></span>
                        </template>
                    </h3>
                    <Badge
                        v-if="badgeStato"
                        data-campo="stato"
                        variant="outline"
                        :class="['shrink-0 rounded-md px-2 font-medium whitespace-nowrap tabular-nums', classiDelBadge(badgeStato.tono)]"
                    >
                        {{ badgeStato.testo }}
                    </Badge>
                </div>
                <p v-if="spaccato" data-campo="spaccato" class="mt-0.5 text-[13px] font-medium text-foreground tabular-nums">{{ spaccato }}</p>
                <p class="mt-0.5 text-[13px] text-muted-foreground">
                    <template v-if="cosa.palazzo"
                        ><span data-campo="palazzo" class="font-medium text-slate-700 dark:text-neutral-300">{{ cosa.palazzo }}</span
                        ><span aria-hidden="true"> · </span></template
                    ><span data-campo="testo">{{ cosa.testo }}</span>
                </p>
            </div>
        </div>
        <AzioniDaFare
            :azioni="cosa.azioni"
            :sfondo="accantoAlBonifico ? 'quieto' : 'chiaro'"
            class="sm:ml-auto sm:shrink-0"
            @promemoria="emit('promemoria', $event)"
        />
    </div>
</template>
