<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La barra dei filtri della scheda «Conguaglio»: una o più persone o unità, la gestione, il verso del conguaglio. Le voci e le righe le dà il server: qui si
 * sceglie, e la pagina si richiede con le scelte nell'indirizzo. Le scelte si vedono subito, prima della risposta.
 */
import { ref, watch } from 'vue';
import vSelect from 'vue-select';
import { Home, UserRound } from 'lucide-vue-next';
import type { Filtri, VoceDelFiltro } from '@/lib/gestionale/rendiconto/righeDelConguaglio';

const props = defineProps<{ filtri: Filtri }>();
const emit = defineEmits<{ cambia: [Record<string, string>] }>();

const solo = ref<string[]>([]);
const gestione = ref<number | null>(null);
const verso = ref<string | null>(null);
watch(() => props.filtri, (f) => {
    solo.value = [...f.solo];
    gestione.value = f.gestione;
    verso.value = f.verso;
}, { immediate: true });

const VERSI = [{ id: 'debito', nome: 'Solo da versare' }, { id: 'credito', nome: 'Solo a credito' }];

const perId = (v: { id: string | number }) => v.id;

function manda() {
    const q: Record<string, string> = {};
    if (solo.value.length) q.solo = solo.value.join(',');
    if (gestione.value !== null) q.gestione = String(gestione.value);
    if (verso.value !== null) q.verso = verso.value;
    emit('cambia', q);
}
const scegli = (v: string[] | null) => { solo.value = v ?? []; manda(); };
const scegliGestione = (v: number | null) => { gestione.value = v; manda(); };
const scegliVerso = (v: string | null) => { verso.value = v; manda(); };
const togli = () => { solo.value = []; gestione.value = null; verso.value = null; manda(); };

/** Si cerca nel nome e in ciò che gli sta accanto: «Bianchi» trova la persona e le sue unità, «Int. 2» l'unità e chi l'ha. */
const trova = (v: VoceDelFiltro, _: string, cerca: string) => `${v.nome} ${v.con}`.toLocaleLowerCase('it').includes(cerca.trim().toLocaleLowerCase('it'));
</script>

<template>
    <div class="menu-campo flex flex-wrap items-start gap-2 text-[13px]" data-test="filtri">
        <v-select :options="props.filtri.voci" label="nome" multiple :model-value="solo" :reduce="perId" :filter-by="trova" placeholder="Persona o unità…"
            class="w-full sm:w-auto sm:min-w-[220px] sm:max-w-[340px] sm:flex-1" data-filtro="solo" aria-label="Persona o unità" @update:model-value="scegli">
            <template #option="{ id, nome, con }">
                <span class="flex items-baseline gap-2"><component :is="String(id).startsWith('u') ? Home : UserRound" class="h-3.5 w-3.5 shrink-0 self-center opacity-60" />{{ nome }}
                    <span class="min-w-0 truncate text-[11px] opacity-70">{{ con }}</span></span>
            </template>
            <template #no-options>Nessuna persona né unità con questo nome</template>
        </v-select>
        <v-select v-if="props.filtri.gestioni.length > 1" :options="props.filtri.gestioni" label="nome" :model-value="gestione" :reduce="perId" placeholder="Tutte le gestioni" :searchable="false"
            class="w-full sm:w-[205px]" data-filtro="gestione" aria-label="Gestione" @update:model-value="scegliGestione" />
        <v-select :options="VERSI" label="nome" :model-value="verso" :reduce="perId" placeholder="Da versare e a credito" :searchable="false"
            class="w-full sm:w-[205px]" data-filtro="verso" aria-label="Verso del conguaglio" @update:model-value="scegliVerso" />
        <button v-if="solo.length || gestione !== null || verso !== null" type="button" class="inline-flex h-8 items-center px-1.5 text-xs font-medium text-slate-600 underline underline-offset-2 hover:text-slate-900 dark:text-slate-300 dark:hover:text-white"
            data-test="togli-filtri" @click="togli">Togli i filtri</button>
    </div>
</template>

<style src="vue-select/dist/vue-select.css"></style>
