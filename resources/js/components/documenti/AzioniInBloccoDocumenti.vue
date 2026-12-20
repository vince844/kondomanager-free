<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Le azioni della barra della selezione nell'archivio dei documenti (decisione 946, la bozza approvata): «Approva» se
 * almeno uno è da approvare, «Aggiungi una categoria» (si aggiunge, le altre restano), «Sposta in» (restano solo in
 * quella scelta, decisione 1357), «Scarica ZIP» dei file scelti, «Elimina». Il pulsante c'è se chi guarda ha il permesso; quali si possono toccare lo dice il server, documento per
 * documento. Le richieste e la conferma le fa la pagina.
 */
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { Check, ChevronDown, CircleCheck, Download, FolderInput, Tags, Trash2 } from 'lucide-vue-next';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { usePermission } from '@/composables/permissions';
import { CLASSE_AZIONE_BLOCCO, CLASSE_AZIONE_BLOCCO_ELIMINA, CLASSE_VOCE_BLOCCO } from '@/composables/useSceltaElenco';
import { Permission } from '@/enums/Permission';
import type { Documento } from '@/types/documenti';

const props = defineProps<{
    scelte: Documento[];
    categorie: Array<{ id: number; name: string }>;
    urlZip: string;
    inCorso: boolean;
}>();

const emit = defineEmits<{
    (e: 'approva'): void;
    (e: 'categoria', categoriaId: number): void;
    (e: 'sposta', categoriaId: number): void;
    (e: 'elimina'): void;
}>();

const page = usePage<{ auth?: { user?: { id?: number } } }>();
const { hasPermission } = usePermission();
const puoApprovare = computed(() => hasPermission([Permission.APPROVE_ARCHIVE_DOCUMENTS]));
const puoModificare = computed(() => hasPermission([Permission.EDIT_ARCHIVE_DOCUMENTS, Permission.EDIT_OWN_ARCHIVE_DOCUMENTS]));
// Come la card: chi può eliminare solo i suoi vede il pulsante se fra gli scelti ce n'è almeno uno suo.
const puoEliminare = computed(() => {
    if (hasPermission([Permission.DELETE_ARCHIVE_DOCUMENTS])) return true;
    const io = page.props.auth?.user?.id;
    return hasPermission([Permission.DELETE_OWN_ARCHIVE_DOCUMENTS]) && props.scelte.some((d) => io !== undefined && d.created_by?.user?.id === io);
});

const intestazione = computed(() => (props.scelte.length === 1 ? 'Per il documento scelto' : `Per i ${props.scelte.length} documenti scelti`));
const qualcunoDaApprovare = computed(() => props.scelte.some((d) => !d.is_approved));
// «Sposta in»: la spunta se tutti gli scelti stanno già solo lì.
const tuttiSoloLi = (id: number) =>
    props.scelte.length > 0 && props.scelte.every((d) => (d.categorie ?? []).length === 1 && Number(d.categorie[0].id) === id);
const tuttiHanno = (id: number) => props.scelte.length > 0 && props.scelte.every((d) => (d.categorie ?? []).some((c) => Number(c.id) === id));
</script>

<template>
    <button
        v-if="puoApprovare && qualcunoDaApprovare"
        type="button"
        data-azione-blocco="approva"
        :disabled="inCorso"
        :class="CLASSE_AZIONE_BLOCCO"
        @click="emit('approva')"
    >
        <CircleCheck class="size-3.5 shrink-0" aria-hidden="true" />
        <span>Approva</span>
    </button>

    <DropdownMenu v-if="puoModificare && categorie.length > 0">
        <DropdownMenuTrigger as-child>
            <button type="button" data-azione-blocco="categoria" :disabled="inCorso" :class="CLASSE_AZIONE_BLOCCO">
                <Tags class="size-3.5 shrink-0" aria-hidden="true" />
                <span>Aggiungi una categoria</span>
                <ChevronDown class="size-3 shrink-0 text-muted-foreground" aria-hidden="true" />
            </button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="start" class="max-h-80 w-64 overflow-y-auto p-1" data-menu-blocco="categoria">
            <p class="px-2 pt-1 pb-1.5 text-xs font-medium text-muted-foreground">{{ intestazione }}</p>
            <DropdownMenuItem v-for="c in categorie" :key="c.id" :data-voce="c.id" :class="CLASSE_VOCE_BLOCCO" @select="emit('categoria', c.id)">
                <span class="flex-1 truncate">{{ c.name }}</span>
                <Check v-if="tuttiHanno(c.id)" class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
            </DropdownMenuItem>
            <p class="mt-1 border-t border-border px-2 pt-1.5 pb-1 text-xs leading-snug text-muted-foreground">
                Si aggiunge alle categorie che hanno già: nessuna si toglie.
            </p>
        </DropdownMenuContent>
    </DropdownMenu>

    <DropdownMenu v-if="puoModificare && categorie.length > 0">
        <DropdownMenuTrigger as-child>
            <button type="button" data-azione-blocco="sposta" :disabled="inCorso" :class="CLASSE_AZIONE_BLOCCO">
                <FolderInput class="size-3.5 shrink-0" aria-hidden="true" />
                <span>Sposta in</span>
                <ChevronDown class="size-3 shrink-0 text-muted-foreground" aria-hidden="true" />
            </button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="start" class="max-h-80 w-64 overflow-y-auto p-1" data-menu-blocco="sposta">
            <p class="px-2 pt-1 pb-1.5 text-xs font-medium text-muted-foreground">{{ intestazione }}</p>
            <DropdownMenuItem v-for="c in categorie" :key="c.id" :data-voce="c.id" :class="CLASSE_VOCE_BLOCCO" @select="emit('sposta', c.id)">
                <span class="flex-1 truncate">{{ c.name }}</span>
                <Check v-if="tuttiSoloLi(c.id)" class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
            </DropdownMenuItem>
            <p class="mt-1 border-t border-border px-2 pt-1.5 pb-1 text-xs leading-snug text-muted-foreground">
                Restano solo in quella scelta: le altre categorie si tolgono.
            </p>
        </DropdownMenuContent>
    </DropdownMenu>

    <a :href="urlZip" data-azione-blocco="zip" :class="CLASSE_AZIONE_BLOCCO">
        <Download class="size-3.5 shrink-0" aria-hidden="true" />
        <span>Scarica ZIP</span>
    </a>

    <button
        v-if="puoEliminare"
        type="button"
        data-azione-blocco="elimina"
        :disabled="inCorso"
        :class="CLASSE_AZIONE_BLOCCO_ELIMINA"
        @click="emit('elimina')"
    >
        <Trash2 class="size-3.5 shrink-0" aria-hidden="true" />
        <span>Elimina</span>
    </button>
</template>
