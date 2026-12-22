<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Il campo numerico con «−» e «+» (decisioni 1461 (3) e 1462 (1)), sulla forma del Number Field di shadcn-vue: sotto c'è `NumberFieldRoot` di reka-ui.
 *
 * - **I numeri all'italiana:** `it-IT`, cioè la virgola nei decimali («20,5»), senza il punto delle migliaia. Il punto battuto o incollato diventa la
 *   virgola in ogni campo: «12.5» è 12,5, non 125. Vedi `puntoDecimale.ts`.
 * - **Il valore si scrive quando si esce dal campo** (o con Invio), come fa reka-ui: mentre si batte, il numero resta quello di prima. Le frecce, «−», «+»,
 *   Pagina su e giù, Inizio e Fine lo cambiano subito.
 * - **Il campo vuoto vale `null`**, mai una stringa né `NaN`: il server riceve un valore nullo e dice lui se serve (reka-ui darebbe `undefined`, che nella
 *   richiesta sparisce). Un valore che arriva come stringa («30») si legge come numero.
 * - **Il valore scritto a mano resta quello scritto**, tenuto dentro `min` e `max`: «−» e «+» si muovono di `step` (con 0,5 per i margini).
 * - **Con `interi`** il valore scritto si arrotonda al numero intero più vicino quando si esce dal campo (lo «step snapping» di reka-ui, con `step` 1):
 *   «12.5» battuto nei giorni di scadenza del fornitore diventa 13, nel campo e nel riepilogo, invece di arrivare al server che lo rifiuta (Coda 1154).
 *   Il separatore non si rifiuta mentre si batte: «30.5» darebbe 305.
 */
import type { HTMLAttributes } from 'vue';
import { computed } from 'vue';
import { NumberFieldRoot } from 'reka-ui';
import { cn } from '@/lib/utils';

const props = withDefaults(
    defineProps<{
        modelValue?: number | string | null;
        min?: number;
        max?: number;
        step?: number;
        interi?: boolean;
        locale?: string;
        formatOptions?: Intl.NumberFormatOptions;
        disabled?: boolean;
        required?: boolean;
        id?: string;
        name?: string;
        class?: HTMLAttributes['class'];
    }>(),
    {
        modelValue: null,
        min: undefined,
        max: undefined,
        step: 1,
        interi: false,
        locale: 'it-IT',
        formatOptions: () => ({ useGrouping: false }),
        disabled: false,
        required: false,
        id: undefined,
        name: undefined,
        class: undefined,
    },
);

const emit = defineEmits<{ (e: 'update:modelValue', valore: number | null): void }>();

/** Il valore come numero: una stringa vuota o che non è un numero vale «vuoto». */
const numero = computed<number | null>(() => {
    const v = props.modelValue;
    if (v === null || v === undefined || v === '') return null;
    const n = typeof v === 'number' ? v : Number(String(v).replace(',', '.'));

    return Number.isFinite(n) ? n : null;
});

function aggiorna(valore: number | undefined): void {
    emit('update:modelValue', valore === undefined || Number.isNaN(valore) ? null : valore);
}
</script>

<template>
    <NumberFieldRoot
        data-slot="number-field"
        :model-value="numero"
        :min="min"
        :max="max"
        :step="step"
        :step-snapping="interi"
        :locale="locale"
        :format-options="formatOptions"
        :disabled="disabled"
        :required="required"
        :id="id"
        :name="name"
        :class="cn('min-w-0', props.class)"
        @update:model-value="aggiorna"
    >
        <slot />
    </NumberFieldRoot>
</template>
