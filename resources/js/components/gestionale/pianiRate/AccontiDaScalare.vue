<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Il riquadro dello scalo dell'acconto, nella finestra dell'emissione della pagina del piano e in quella della dashboard (decisione 1311, Coda 1042, bozza 6 C):
 * «N persone hanno un acconto, € X in tutto: lo scalo dalle loro rate?», una riga per persona con l'acconto, la data del versamento, quanto chiedono le rate e
 * quanto resta, e la casella nera già spuntata. Le persone arrivano dal server per le rate scelte; chi non ha acconti non vede niente. Le caselle spuntate
 * sono il v-model: l'emissione le manda come `acconti_da_scalare`. Sotto la casella tolta una riga dice che la rata resta intera, e, con la casella tolta, la riga di sopra non dice più lo scalo
 * (Coda 1193, decisione 1603 (2)).
 */
import { computed, ref, watch } from 'vue';
import axios from 'axios';
import { Checkbox } from '@/components/ui/checkbox';
import { fraseDiTesta, fraseSenzaLoScalo, spuntateDiSerie, type PersonaConAcconto } from '@/lib/gestionale/pianiRate/accontiDaScalare';

const props = defineProps<{
    /** L'indirizzo che dice le persone con un acconto; senza, il riquadro non c'è. */
    indirizzo: string | null;
    rateIds: number[];
    modelValue: number[];
}>();
const emit = defineEmits<{ (e: 'update:modelValue', scelte: number[]): void }>();

const persone = ref<PersonaConAcconto[]>([]);
const euro = (centesimi: number) => `€ ${(centesimi / 100).toLocaleString('it-IT', { minimumFractionDigits: 2, maximumFractionDigits: 2, useGrouping: 'always' } as Intl.NumberFormatOptions)}`;
const frase = computed(() => fraseDiTesta(persone.value, euro));
let richiesta = 0;

async function leggi() {
    const questa = ++richiesta;
    if (!props.indirizzo || props.rateIds.length === 0) {
        persone.value = [];
        emit('update:modelValue', []);

        return;
    }
    try {
        const { data } = await axios.get(props.indirizzo, { params: { rate_ids: props.rateIds } });
        if (questa !== richiesta) return;
        persone.value = (data?.persone ?? []) as PersonaConAcconto[];
    } catch {
        if (questa !== richiesta) return;
        persone.value = [];
    }
    emit('update:modelValue', spuntateDiSerie(persone.value));
}

watch(() => [props.indirizzo, [...props.rateIds].sort().join(',')], leggi, { immediate: true });

function alterna(id: number, si: boolean) {
    emit('update:modelValue', si ? [...new Set([...props.modelValue, id])] : props.modelValue.filter((x) => x !== id));
}
</script>

<template>
    <div v-if="persone.length" data-testid="acconti-da-scalare" class="grid gap-2 rounded-lg border border-slate-300 p-3 dark:border-slate-600">
        <div class="flex items-center justify-between gap-2">
            <p data-testid="frase-acconti" class="text-sm font-medium text-slate-900 dark:text-slate-100">{{ frase }}</p>
            <span class="shrink-0 rounded-md bg-amber-100 px-1.5 py-0.5 text-xs font-medium text-amber-800 dark:bg-amber-950/60 dark:text-amber-200">Acconto</span>
        </div>
        <!-- Con molte persone l'elenco scorre dentro il riquadro: con 25 condòmini con l'acconto la finestra «Conferma emissione» del piano usciva dallo
             schermo, e «Emetti ora» non si raggiungeva più. -->
        <ul data-testid="elenco-acconti" class="grid max-h-64 gap-1.5 overflow-y-auto pr-1">
            <li v-for="p in persone" :key="p.anagrafica_id" data-testid="riga-acconto" class="flex items-start gap-2.5">
                <Checkbox :id="`acconto-${p.anagrafica_id}`" :model-value="modelValue.includes(p.anagrafica_id)" class="mt-0.5" :data-testid="`casella-acconto-${p.anagrafica_id}`"
                    @update:model-value="(v: boolean | 'indeterminate') => alterna(p.anagrafica_id, v === true)" />
                <label :for="`acconto-${p.anagrafica_id}`" class="grid cursor-pointer gap-0.5 text-xs leading-snug text-slate-600 dark:text-slate-300">
                    <span class="text-sm font-medium text-slate-900 dark:text-slate-100">{{ p.nome }}</span>
                    <span>Acconto {{ p.acconto_formattato }}<template v-if="p.data_formattata">, versato il {{ p.data_formattata }}</template></span>
                    <span v-if="modelValue.includes(p.anagrafica_id)" data-testid="riga-scalo">La rata chiede {{ p.chiede_formattato }}: scalo {{ euro(p.scalato) }}, restano {{ p.resta_formattato }}.</span>
                    <span v-else data-testid="riga-scalo">La rata chiede {{ p.chiede_formattato }}.</span>
                    <span v-if="!modelValue.includes(p.anagrafica_id)" :data-testid="`rata-intera-${p.anagrafica_id}`">{{ fraseSenzaLoScalo(p) }}</span>
                </label>
            </li>
        </ul>
    </div>
</template>
