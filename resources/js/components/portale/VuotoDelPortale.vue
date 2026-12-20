<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { CLASSE_PULSANTE_CHIARO } from '@/lib/portale/elenco';

defineOptions({
    name: 'VuotoDelPortale',
});

interface AzioneDelVuoto {
    etichetta: string;
    href?: string | null;
}

interface Props {
    tono?: 'neutro' | 'positivo';
    titolo: string;
    testo: string;
    azione?: AzioneDelVuoto | null;
}

withDefaults(defineProps<Props>(), {
    tono: 'neutro',
    azione: null,
});

const emit = defineEmits<{
    (e: 'azione'): void;
}>();


// I pulsanti come quelli del vuoto delle segnalazioni (`CLASSE_PULSANTE_CHIARO`, decisione 1538): stesso bordo, stesso peso, stessa altezza.
const classiPulsante = CLASSE_PULSANTE_CHIARO;
</script>

<template>
    <!-- Lo stesso vuoto delle schede dello studio, della Casa e delle segnalazioni (decisioni 1532 e 1538): la cornice bianca della scheda e dentro il riquadro
         tratteggiato, l'icona in un quadrato bianco, il titolo, la frase e i pulsanti. Il tono resta in `data-tono`, l'icona è grigia. -->
    <div data-vuoto :data-tono="tono" class="flex min-w-0 rounded-xl border border-border bg-card p-4 sm:p-5">
        <div class="flex flex-1 flex-col items-center justify-center rounded-xl border border-dashed border-border bg-muted/20 px-6 py-9 text-center">
            <div
                v-if="$slots.icona"
                data-icona
                aria-hidden="true"
                class="flex size-11 shrink-0 items-center justify-center rounded-xl border border-border/80 bg-card text-muted-foreground shadow-2xs [&_svg]:size-5"
            >
                <slot name="icona" />
            </div>

            <h3 data-campo="titolo" class="mt-3.5 text-sm font-semibold text-foreground">
                {{ titolo }}
            </h3>

            <p data-campo="testo" class="mt-1 max-w-[420px] text-xs leading-relaxed text-muted-foreground">
                {{ testo }}
            </p>

            <div v-if="azione" class="mt-4 flex flex-wrap justify-center gap-2">
                <Link v-if="azione.href" :href="azione.href" data-azione="vuoto" :class="classiPulsante">
                    {{ azione.etichetta }}
                </Link>
                <button v-else type="button" data-azione="vuoto" :class="classiPulsante" @click="emit('azione')">
                    {{ azione.etichetta }}
                </button>
            </div>
        </div>
    </div>
</template>
