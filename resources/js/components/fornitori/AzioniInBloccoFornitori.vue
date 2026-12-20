<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Le azioni della barra della selezione nell'elenco dei fornitori (decisione 946, la bozza approvata): «Categoria», una per
 * fornitore, con «Nessuna» che la toglie, poi «Excel», «CSV» e «Stampa» delle righe scelte (decisione 1466: prima era «Esporta CSV»).
 * «Elimina» in blocco non c'è (decisione 941 (3)): un fornitore porta fatture e movimenti. La richiesta la fa la pagina, e la finestra
 * della stampa la apre la pagina.
 */
import { computed } from 'vue';
import { Check, ChevronDown, FileSpreadsheet, FileText, Printer, Tags, X } from 'lucide-vue-next';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { usePermission } from '@/composables/permissions';
import { CLASSE_AZIONE_BLOCCO, CLASSE_VOCE_BLOCCO } from '@/composables/useSceltaElenco';
import { Permission } from '@/enums/Permission';
import type { Fornitore } from '@/types/fornitori';

const props = defineProps<{
    scelte: Fornitore[];
    categorie: Array<{ id: number; name: string }>;
    urlExcel: string;
    urlCsv: string;
    inCorso: boolean;
}>();

const emit = defineEmits<{
    (e: 'categoria', categoriaId: number | null): void;
    (e: 'stampa'): void;
}>();

const { hasPermission } = usePermission();
const puoModificare = computed(() => hasPermission([Permission.EDIT_ANAGRAFICHE]));

const intestazione = computed(() => (props.scelte.length === 1 ? 'Per il fornitore scelto' : `Per i ${props.scelte.length} fornitori scelti`));
const categoriaDi = (f: Fornitore): number | null => {
    const id = f.categoria_id ?? f.categoria?.id ?? null;
    return id === null || id === '' ? null : Number(id);
};
const tuttiIn = (id: number | null) => props.scelte.length > 0 && props.scelte.every((f) => categoriaDi(f) === id);
</script>

<template>
    <DropdownMenu v-if="puoModificare">
        <DropdownMenuTrigger as-child>
            <button type="button" data-azione-blocco="categoria" :disabled="inCorso" :class="CLASSE_AZIONE_BLOCCO">
                <Tags class="size-3.5 shrink-0" aria-hidden="true" />
                <span>Categoria</span>
                <ChevronDown class="size-3 shrink-0 text-muted-foreground" aria-hidden="true" />
            </button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="start" class="max-h-80 w-64 overflow-y-auto p-1" data-menu-blocco="categoria">
            <p class="px-2 pt-1 pb-1.5 text-xs font-medium text-muted-foreground">{{ intestazione }}</p>
            <DropdownMenuItem v-for="c in categorie" :key="c.id" :data-voce="c.id" :class="CLASSE_VOCE_BLOCCO" @select="emit('categoria', c.id)">
                <span class="flex-1 truncate">{{ c.name }}</span>
                <Check v-if="tuttiIn(c.id)" class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
            </DropdownMenuItem>
            <DropdownMenuSeparator v-if="categorie.length > 0" class="my-1" />
            <DropdownMenuItem data-voce="nessuna" :class="CLASSE_VOCE_BLOCCO" @select="emit('categoria', null)">
                <X class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                <span class="flex-1">Nessuna</span>
                <Check v-if="tuttiIn(null)" class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
            </DropdownMenuItem>
            <p class="mt-1 border-t border-border px-2 pt-1.5 pb-1 text-xs leading-snug text-muted-foreground">
                Un fornitore ha una categoria sola: la scelta prende il posto di quella di prima.
            </p>
        </DropdownMenuContent>
    </DropdownMenu>

    <a :href="urlExcel" data-azione-blocco="excel" :class="CLASSE_AZIONE_BLOCCO">
        <FileSpreadsheet class="size-3.5 shrink-0" aria-hidden="true" />
        <span>Excel</span>
    </a>
    <a :href="urlCsv" data-azione-blocco="csv" :class="CLASSE_AZIONE_BLOCCO">
        <FileText class="size-3.5 shrink-0" aria-hidden="true" />
        <span>CSV</span>
    </a>
    <button type="button" data-azione-blocco="stampa" :class="CLASSE_AZIONE_BLOCCO" @click="emit('stampa')">
        <Printer class="size-3.5 shrink-0" aria-hidden="true" />
        <span>Stampa</span>
    </button>
</template>
