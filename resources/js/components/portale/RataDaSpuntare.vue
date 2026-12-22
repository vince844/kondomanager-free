<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed } from 'vue';
import { trans, transChoice } from 'laravel-vue-i18n';
import { Check } from 'lucide-vue-next';
import BadgeElenco from '@/components/BadgeElenco.vue';
import ImportoEuro from '@/components/portale/ImportoEuro.vue';
import { useCurrencyFormatter } from '@/composables/useCurrencyFormatter';
import { classiDelTono, giornoInItaliano } from '@/lib/portale/posizione';
import { fraseDelResto } from '@/lib/portale/vociDelBollettino';
import type { RataDelBonifico } from '@/types/portale';

// Una rata nella finestra della segnalazione del bonifico: la casella, il titolo («Rata 1 · Ordinaria 2027»), le unità con la loro cifra («Int. 8 € 100,00 · Box 12
// € 20,00»), il credito che la gestione toglie adesso (Coda 1063), il motivo di una segnalazione da rivedere e quanto va versato. Le cifre sono del server.
defineOptions({
    name: 'RataDaSpuntare',
});

const props = defineProps<{
    rata: RataDelBonifico;
    spuntata: boolean;
    bloccata?: boolean;
    /** `aggiungere`: una rata che scade dopo, con la sua data nella riga e il bordo tratteggiato da spenta. */
    variante?: 'scaduta' | 'giorno' | 'aggiungere';
}>();

const emit = defineEmits<{
    (e: 'scegli'): void;
}>();

const { euro } = useCurrencyFormatter();

/** «Int. 8 € 100,00 · Box 12 € 20,00» con più unità; «Int. 8» con una sola. */
const spaccato = computed(() =>
    props.rata.unita.length > 1 ? props.rata.unita.map((u) => `${u.nome} ${euro(u.residuo)}`).join(' · ') : props.rata.unita.map((u) => u.nome).join(' · '),
);

const dettaglio = computed(() =>
    [props.variante === 'aggiungere' && props.rata.scadenza ? trans('portale.bonifico.entro_il_minuscolo', { giorno: giornoInItaliano(props.rata.scadenza) }) : '', spaccato.value]
        .filter((parte) => parte !== '')
        .join(' · '),
);

// Il credito che paga una parte della rata, o la parte già in un bonifico segnalato (Coda 1219): «€ 255,61 già segnalati: da versare € 52,79».
const resto = computed(() => fraseDelResto(props.rata, euro));

const quandoScaduta = computed(() => {
    const giorno = giornoInItaliano(props.rata.scadenza);

    return props.rata.giorni_ritardo !== null && props.rata.giorni_ritardo > 0
        ? transChoice('portale.posizione.da_pagare_adesso.scaduta_il', props.rata.giorni_ritardo, { giorno })
        : trans('portale.posizione.da_pagare_adesso.scaduta_il_solo', { giorno });
});
</script>

<template>
    <label
        :data-rata-del-bonifico="rata.chiave"
        :data-spuntata="spuntata ? 'si' : 'no'"
        :class="[
            'flex cursor-pointer items-start gap-2.5 rounded-lg border px-3 py-2.5 select-none',
            spuntata ? 'border-primary/60 bg-muted/40' : variante === 'aggiungere' ? 'border-dashed border-border bg-card' : 'border-border bg-card',
        ]"
    >
        <input type="checkbox" class="sr-only" data-campo="scegli" :checked="spuntata" :disabled="bloccata" @change="emit('scegli')" />
        <span
            aria-hidden="true"
            :class="[
                'mt-px flex size-[18px] shrink-0 items-center justify-center rounded-[5px] border-[1.5px] transition-colors',
                spuntata ? 'border-primary bg-primary text-primary-foreground' : 'border-slate-400 bg-card dark:border-neutral-600',
            ]"
        >
            <Check v-if="spuntata" class="size-3.5 stroke-[2.5]" />
        </span>
        <span class="min-w-0 flex-1">
            <b data-campo="titolo" class="block text-[13px] font-semibold text-foreground">{{ rata.titolo }}</b>
            <span v-if="variante === 'scaduta'" data-campo="quando" :class="['block text-xs', classiDelTono('critico')]">{{ quandoScaduta }}</span>
            <span data-campo="dettaglio" class="block text-xs text-muted-foreground">{{ dettaglio }}</span>
            <span v-if="resto" :data-campo="(rata.gia_segnalato ?? 0) > 0 ? 'gia-segnalato' : 'dal-credito'" :class="['block text-xs', (rata.gia_segnalato ?? 0) > 0 ? 'text-muted-foreground' : classiDelTono('positivo')]">
                {{ resto }}
            </span>
            <span v-if="rata.segnalazione === 'rifiutata'" data-campo="da-rivedere" class="mt-0.5 block text-xs text-muted-foreground">
                <BadgeElenco tono="ambra" class="mr-1">{{ trans('portale.bonifico.da_rivedere') }}</BadgeElenco>
                {{ rata.motivo }}
            </span>
        </span>
        <span data-campo="da-versare" class="shrink-0 text-[13px] font-semibold text-foreground tabular-nums">
            <ImportoEuro :centesimi="rata.da_versare" />
        </span>
    </label>
</template>
