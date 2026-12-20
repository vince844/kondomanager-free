<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Il colore di una categoria dell'agenda: dodici quadrati (Coda 936).
 *
 * Un colore già usato si può usare di nuovo: ha un puntino bianco, e sotto c'è scritto chi ce l'ha.
 */
import { computed, nextTick, ref } from 'vue';
import { Check } from 'lucide-vue-next';
import { colore, COLORI } from '@/lib/eventi/coloriCategorie';
import type { CategoriaEvento } from '@/types/categorie-eventi';

const props = defineProps<{
    modelValue: string;
    /** Le altre categorie, senza quella che si sta modificando. */
    altre: Pick<CategoriaEvento, 'name' | 'colore'>[];
    /** L'id del titolo del campo. */
    etichettaId: string;
}>();

const emit = defineEmits<{ (e: 'update:modelValue', valore: string): void }>();

const chiLoUsa = (chiave: string): string[] => props.altre.filter((c) => c.colore === chiave).map((c) => c.name);
const descrizione = (chiave: string): string => [colore(chiave).nome, chiLoUsa(chiave).join(', ')].filter(Boolean).join(': ');

const nota = computed(() => {
    const suoi = chiLoUsa(props.modelValue);
    const nome = colore(props.modelValue).nome;
    if (suoi.length > 0) return `${nome}: ce l’ha già «${suoi[0]}»${suoi.length > 1 ? ` e ${suoi.length === 2 ? 'un’altra' : `altre ${suoi.length - 1}`}` : ''}.`;
    return `${nome}. Con il puntino: lo usa già un’altra categoria.`;
});

// Le frecce scelgono, come in ogni gruppo di scelte; con Tab si entra sul colore scelto e si esce.
const gruppo = ref<HTMLElement | null>(null);
const PASSI: Record<string, number> = { ArrowRight: 1, ArrowDown: 1, ArrowLeft: -1, ArrowUp: -1 };

function conLeFrecce(evento: KeyboardEvent): void {
    const passo = PASSI[evento.key];
    if (!passo) return;
    evento.preventDefault();
    const adesso = COLORI.findIndex((c) => c.chiave === props.modelValue);
    const nuovo = COLORI[(adesso + passo + COLORI.length) % COLORI.length].chiave;
    emit('update:modelValue', nuovo);
    nextTick(() => gruppo.value?.querySelector<HTMLElement>(`[data-colore="${nuovo}"]`)?.focus());
}
</script>

<template>
    <div>
        <div ref="gruppo" role="radiogroup" :aria-labelledby="etichettaId" class="grid grid-cols-6 gap-2 sm:grid-cols-12 sm:gap-1.5" @keydown="conLeFrecce">
            <button
                v-for="c in COLORI"
                :key="c.chiave"
                type="button"
                role="radio"
                :aria-checked="modelValue === c.chiave"
                :aria-label="descrizione(c.chiave)"
                :tabindex="modelValue === c.chiave ? 0 : -1"
                :data-colore="c.chiave"
                :title="descrizione(c.chiave)"
                class="relative inline-flex aspect-square w-full cursor-pointer items-center justify-center rounded-md text-white outline-none focus-visible:ring-2 focus-visible:ring-foreground focus-visible:ring-offset-2 focus-visible:ring-offset-background"
                :class="[c.punto, modelValue === c.chiave ? 'ring-2 ring-foreground ring-offset-2 ring-offset-background' : 'hover:brightness-95']"
                @click="emit('update:modelValue', c.chiave)"
            >
                <Check v-if="modelValue === c.chiave" class="size-4 drop-shadow-[0_1px_1px_rgb(0_0_0/0.5)]" aria-hidden="true" />
                <span v-else-if="chiLoUsa(c.chiave).length > 0" data-gia-usato class="size-1.5 rounded-full bg-white shadow-[0_0_2px_rgb(0_0_0/0.45)]" aria-hidden="true" />
            </button>
        </div>
        <p data-nota-colore aria-live="polite" class="mt-1.5 text-xs text-muted-foreground">{{ nota }}</p>
    </div>
</template>
