<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Il testo della comunicazione o della segnalazione, come nello studio (decisione 1533): i paragrafi separati da una riga vuota; un testo
 * lungo si ferma all'altezza di qualche riga, sfuma, e «Leggi tutto» lo apre (poi «Leggi meno»). Mai `v-html`: è testo semplice.
 */
import { trans } from 'laravel-vue-i18n';
import { ChevronDown, ChevronUp } from 'lucide-vue-next';
import { computed, ref } from 'vue';

defineOptions({ name: 'TestoCheSiApre' });

const props = withDefaults(
    defineProps<{
        testo: string;
        /** Oltre questi caratteri il testo si ferma e c'è «Leggi tutto». */
        soglia?: number;
    }>(),
    { soglia: 280 },
);

const aperto = ref(false);

const paragrafi = computed(() =>
    props.testo
        .split(/\r?\n\s*\r?\n/)
        .map((paragrafo) => paragrafo.trim())
        .filter((paragrafo) => paragrafo !== ''),
);

const lungo = computed(() => props.testo.trim().length > props.soglia);
const fermo = computed(() => lungo.value && !aperto.value);
</script>

<template>
    <div>
        <div class="relative" :class="fermo ? 'max-h-[124px] overflow-hidden md:max-h-[176px]' : ''">
            <div data-testo class="space-y-3 text-sm leading-relaxed text-foreground">
                <p v-for="(paragrafo, indice) in paragrafi" :key="indice" class="whitespace-pre-line">{{ paragrafo }}</p>
            </div>
            <div
                v-if="fermo"
                data-sfumatura
                aria-hidden="true"
                class="pointer-events-none absolute inset-x-0 bottom-0 h-11 bg-gradient-to-b from-transparent to-card"
            />
        </div>

        <button
            v-if="lungo"
            type="button"
            data-azione="leggi-tutto"
            :aria-expanded="aperto ? 'true' : 'false'"
            class="mt-3 inline-flex cursor-pointer items-center gap-1 text-xs font-semibold text-muted-foreground transition-colors hover:text-foreground"
            @click="aperto = !aperto"
        >
            <span>{{ aperto ? trans('portale.dettaglio.leggi_meno') : trans('portale.dettaglio.leggi_tutto') }}</span>
            <component :is="aperto ? ChevronUp : ChevronDown" class="size-3.5" aria-hidden="true" />
        </button>
    </div>
</template>
