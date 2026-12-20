<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La barra sotto le caselle negli elenchi del portale (tappa 14): la ricerca, un menu se la pagina ne ha uno (la priorità della bacheca) e
 * l'ordine. Sul telefono l'ordine sta accanto al menu, sotto la ricerca; sul computer a destra.
 */
import { trans } from 'laravel-vue-i18n';
import { Search } from 'lucide-vue-next';
import MenuFiltroSelect from '@/components/MenuFiltroSelect.vue';

interface Opzione {
    value: string;
    label: string;
    dot?: string;
}

defineProps<{
    cerca: string;
    segnaposto: string;
    ordine: string;
    opzioniOrdine: Opzione[];
    /** Un menu in più, accanto alla ricerca. */
    menu?: { valore: string | null; opzioni: Opzione[]; segnaposto: string; ariaLabel: string } | null;
    /** Dentro una scheda, sotto la sua testata (la cartella dei documenti, decisione 1535): senza cornice, con la riga sopra. */
    dentro?: boolean;
}>();

const emit = defineEmits<{
    (e: 'update:cerca', valore: string): void;
    (e: 'update:ordine', valore: string): void;
    (e: 'update:menu', valore: string | null): void;
}>();

function scegliOrdine(valore: string | number | null): void {
    if (valore !== null) emit('update:ordine', String(valore));
}

function scegliMenu(valore: string | number | null): void {
    emit('update:menu', valore === null ? null : String(valore));
}
</script>

<template>
    <div data-barra :class="dentro ? 'border-t border-border/60 px-5 py-2.5' : 'rounded-xl border border-border bg-card px-3.5 py-2.5 shadow-2xs'">
        <div class="flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between">
            <div class="flex flex-1 flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center">
                <div class="relative w-full min-w-0 sm:max-w-[290px] sm:flex-1">
                    <Search class="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
                    <input
                        :value="cerca"
                        type="search"
                        data-campo="cerca"
                        autocomplete="off"
                        :placeholder="segnaposto"
                        :aria-label="segnaposto"
                        class="h-8 w-full rounded-md border border-border bg-card pr-2.5 pl-8 text-[13px] text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
                        @input="emit('update:cerca', ($event.target as HTMLInputElement).value)"
                    />
                </div>
                <div class="flex items-center gap-2">
                    <div v-if="menu" data-menu="filtro" class="flex-1 sm:w-[230px] sm:flex-none">
                        <MenuFiltroSelect
                            :model-value="menu.valore"
                            :options="menu.opzioni"
                            :placeholder="menu.segnaposto"
                            :aria-label="menu.ariaLabel"
                            :searchable="false"
                            @update:model-value="scegliMenu"
                        />
                    </div>
                    <div data-menu="ordine-telefono" class="flex-1 sm:hidden">
                        <MenuFiltroSelect
                            :model-value="ordine"
                            :options="opzioniOrdine"
                            :placeholder="trans('portale.elenco.ordina')"
                            :aria-label="trans('portale.elenco.ordina')"
                            :searchable="false"
                            :clearable="false"
                            compatto
                            @update:model-value="scegliOrdine"
                        />
                    </div>
                </div>
            </div>
            <div data-menu="ordine" class="hidden w-[185px] sm:block">
                <MenuFiltroSelect
                    :model-value="ordine"
                    :options="opzioniOrdine"
                    :placeholder="trans('portale.elenco.ordina')"
                    :aria-label="trans('portale.elenco.ordina')"
                    :searchable="false"
                    :clearable="false"
                    compatto
                    @update:model-value="scegliOrdine"
                />
            </div>
        </div>
    </div>
</template>
