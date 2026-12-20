<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight, ChevronsLeft, ChevronsRight } from 'lucide-vue-next';
import { Button } from '@/components/ui/button';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';

export interface MetaPaginazioneElenco {
    current_page: number;
    per_page: number;
    last_page: number;
    total: number;
}

const props = withDefaults(
    defineProps<{
        meta: MetaPaginazioneElenco;
        ariaLabel?: string;
        /** Le righe per pagina che l'elenco accetta, quando non sono quelle del server (i registri: 10, 25, 50, 100). Senza, quelle del server. */
        righe?: number[];
    }>(),
    {
        ariaLabel: 'Paginazione',
        righe: undefined,
    },
);

const emit = defineEmits<{
    (e: 'cambia-pagina', pagina: number): void;
    (e: 'cambia-righe', righe: number): void;
    (e: 'precarica-pagina', pagina: number): void;
}>();

const pagina = usePage<{ paginazione?: { consentite?: number[] } }>();

/**
 * Stessa garanzia di `DataTablePagination.vue`: i valori arrivano dal server
 * (`paginazione.consentite`) e il valore in uso resta sempre selezionabile.
 */
const opzioni = computed<number[]>(() => {
    const consentite = props.righe ?? pagina.props.paginazione?.consentite ?? [10, 15, 20, 30, 40, 50, 100];
    const inUso = props.meta.per_page;

    return consentite.includes(inUso) ? consentite : [...consentite, inUso].sort((a, b) => a - b);
});

const primaDisabilitata = computed(() => props.meta.current_page <= 1);
const ultimaDisabilitata = computed(() => props.meta.current_page >= props.meta.last_page);

function vaiAPagina(nuovaPagina: number): void {
    if (nuovaPagina === props.meta.current_page || nuovaPagina < 1 || nuovaPagina > props.meta.last_page) {
        return;
    }
    emit('cambia-pagina', nuovaPagina);
}

function cambiaRighe(valore: unknown): void {
    const numero = Number(valore);
    if (!Number.isFinite(numero) || numero <= 0 || numero === props.meta.per_page) {
        return;
    }
    emit('cambia-righe', numero);
}
</script>

<template>
    <nav
        v-if="meta.total > 0"
        :aria-label="ariaLabel"
        class="relative flex items-center justify-center pt-1 sm:justify-end"
    >
        <div class="flex items-center space-x-2">
            <Select :model-value="String(meta.per_page)" @update:model-value="cambiaRighe">
                <SelectTrigger data-selettore-righe aria-label="Righe per pagina" class="h-8 w-[70px] bg-card tabular-nums">
                    <SelectValue :placeholder="`${meta.per_page}`" />
                </SelectTrigger>
                <SelectContent side="top">
                    <SelectItem v-for="pageSize in opzioni" :key="pageSize" :value="String(pageSize)" class="tabular-nums">
                        {{ pageSize }}
                    </SelectItem>
                </SelectContent>
            </Select>

            <div class="flex items-center space-x-2">
                <Button
                    type="button"
                    variant="outline"
                    data-paginazione="prima"
                    class="hidden h-8 w-8 cursor-pointer bg-card p-0 lg:flex"
                    :disabled="primaDisabilitata"
                    @mouseenter="!primaDisabilitata && emit('precarica-pagina', 1)"
                    @click="vaiAPagina(1)"
                >
                    <span class="sr-only">Vai alla prima pagina</span>
                    <ChevronsLeft class="h-4 w-4" aria-hidden="true" />
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    data-paginazione="precedente"
                    class="h-8 w-8 cursor-pointer bg-card p-0"
                    :disabled="primaDisabilitata"
                    @mouseenter="!primaDisabilitata && emit('precarica-pagina', meta.current_page - 1)"
                    @click="vaiAPagina(meta.current_page - 1)"
                >
                    <span class="sr-only">Vai alla pagina precedente</span>
                    <ChevronLeft class="h-4 w-4" aria-hidden="true" />
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    data-paginazione="successiva"
                    class="h-8 w-8 cursor-pointer bg-card p-0"
                    :disabled="ultimaDisabilitata"
                    @mouseenter="!ultimaDisabilitata && emit('precarica-pagina', meta.current_page + 1)"
                    @click="vaiAPagina(meta.current_page + 1)"
                >
                    <span class="sr-only">Vai alla prossima pagina</span>
                    <ChevronRight class="h-4 w-4" aria-hidden="true" />
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    data-paginazione="ultima"
                    class="hidden h-8 w-8 cursor-pointer bg-card p-0 lg:flex"
                    :disabled="ultimaDisabilitata"
                    @mouseenter="!ultimaDisabilitata && emit('precarica-pagina', meta.last_page)"
                    @click="vaiAPagina(meta.last_page)"
                >
                    <span class="sr-only">Vai all'ultima pagina</span>
                    <ChevronsRight class="h-4 w-4" aria-hidden="true" />
                </Button>
            </div>
        </div>
    </nav>
</template>
