<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * L'interruttore «In anticipo, per le rate del 2027» di «Nuovo incasso» (tappa 7, decisione 1352 (2), bozza 5): sotto «Gestione (filtro)», spento di partenza.
 * Acceso, il versamento non va sulle rate dell'esercizio in corso: è un acconto della persona sull'ordinaria. Con più ordinarie la gestione si sceglie.
 */
import vSelect from 'vue-select';
import 'vue-select/dist/vue-select.css';
import { Switch } from '@/components/ui/switch';
import type { GestioneDellAcconto } from '@/lib/gestionale/incassi/acconto';

defineProps<{
    modelValue: boolean;
    nome: string;
    anno: string;
    annoDopo: string;
    ordinarie: GestioneDellAcconto[];
    gestione: number | null;
}>();
const emit = defineEmits<{ (e: 'update:modelValue', v: boolean): void; (e: 'scegli', id: number): void }>();
</script>

<template>
    <div data-testid="in-anticipo" class="mt-3 rounded-lg border border-slate-200 p-3 dark:border-slate-700">
        <div class="flex items-start gap-3">
            <Switch
                id="interruttore-in-anticipo"
                :model-value="modelValue"
                data-testid="interruttore-in-anticipo"
                class="mt-px h-4 w-7 shrink-0 *:size-3! *:data-[state=checked]:translate-x-3!"
                @update:model-value="(v: boolean) => emit('update:modelValue', v)"
            />
            <label for="interruttore-in-anticipo" class="min-w-0 cursor-pointer">
                <span class="block text-xs font-semibold text-slate-900 dark:text-slate-100">In anticipo, per le rate del {{ annoDopo }}</span>
                <span data-testid="in-anticipo-frase" class="block text-xs leading-snug text-slate-500 dark:text-slate-400">
                    Non va sulle rate del {{ anno }}: diventa un acconto di {{ nome }} sull'ordinaria.
                </span>
            </label>
        </div>
        <div v-if="modelValue && ordinarie.length > 1" data-testid="scelta-ordinaria-anticipo" class="mt-2 flex items-center gap-2 text-xs text-slate-600 dark:text-slate-300">
            <span class="shrink-0">Gestione</span>
            <v-select
                :options="ordinarie"
                :model-value="gestione"
                label="nome"
                :reduce="(g: GestioneDellAcconto) => g.id"
                :clearable="false"
                class="w-full max-w-xs bg-white text-sm dark:bg-slate-900"
                @update:model-value="(id: number) => emit('scegli', id)"
            />
        </div>
    </div>
</template>
