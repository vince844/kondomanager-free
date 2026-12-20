<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Un valore della card dei parametri della scheda della segnalazione (lo stato lavorazione, la priorità) che si cambia con un clic (Coda 671,
 * decisioni 466 (2) e 487). Per chi può modificare la segnalazione il valore è un pulsante che apre un menu con i valori; la scelta la manda
 * fuori (`scegli`), e la pagina la salva. Per gli altri resta testo, com'era. La freccia accanto al valore si vede sempre, non solo al
 * passaggio del mouse; al telefono il pulsante e le voci sono alti 40 px.
 */
import { computed, type Component } from 'vue';
import { trans } from 'laravel-vue-i18n';
import { Check, ChevronDown } from 'lucide-vue-next';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';

interface Opzione {
    value: string;
    label: string;
    icon: Component;
    colorClass: string;
}

const props = defineProps<{
    /** Il nome del campo per le prove e per chi legge la pagina: `stato` o `priority`. */
    campo: string;
    opzioni: Opzione[];
    valore: string | null | undefined;
    /** Il nome del comando per chi non vede: «Cambia lo stato lavorazione». */
    comando: string;
    /** Che cosa si legge quando il valore manca. */
    vuoto: string;
    puoModificare: boolean;
    inCorso?: boolean;
    /** Mostra un pallino colorato pulito (stile scheda studio) al posto dell’icona cerchiata. */
    conPallino?: boolean;
}>();

const emit = defineEmits<{ (e: 'scegli', valore: string): void }>();

const scelta = computed(() => props.opzioni.find((o) => o.value === props.valore) ?? null);
const testo = computed(() => (scelta.value ? trans(scelta.value.label) : props.vuoto));

const PALLINO_PER_VALORE: Record<string, string> = {
    aperta: 'bg-emerald-500',
    'in lavorazione': 'bg-amber-500',
    chiusa: 'bg-slate-400',
    bassa: 'bg-emerald-500',
    media: 'bg-blue-500',
    alta: 'bg-orange-500',
    urgente: 'bg-red-500',
};

function classePallino(valore: string): string {
    return PALLINO_PER_VALORE[valore] ?? 'bg-slate-400';
}
</script>

<template>
    <DropdownMenu v-if="puoModificare">
        <DropdownMenuTrigger as-child>
            <button
                type="button"
                :data-parametro-veloce="campo"
                :aria-label="`${comando}: ${testo}`"
                :disabled="inCorso"
                class="flex h-9 w-full min-w-0 cursor-pointer items-center gap-2 rounded-lg border border-border bg-card px-3 text-left text-[13px] transition-colors hover:border-slate-300 hover:bg-muted/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-60 pointer-coarse:min-h-10 dark:hover:border-slate-700"
            >
                <span
                    v-if="conPallino && scelta"
                    aria-hidden="true"
                    class="size-2 shrink-0 rounded-full"
                    :class="classePallino(scelta.value)"
                />
                <component :is="scelta.icon" v-else-if="scelta" class="h-4 w-4 shrink-0" :class="scelta.colorClass" />
                <span class="truncate font-medium" :class="scelta ? 'text-foreground' : 'text-muted-foreground'" :title="testo">{{ testo }}</span>
                <ChevronDown class="ml-auto h-3.5 w-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
            </button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="start" class="min-w-48">
            <DropdownMenuItem
                v-for="o in opzioni"
                :key="o.value"
                :data-voce="o.value"
                role="menuitemradio"
                :aria-checked="o.value === valore ? 'true' : 'false'"
                class="gap-2 pointer-coarse:min-h-10"
                @select="emit('scegli', o.value)"
            >
                <span
                    v-if="conPallino"
                    aria-hidden="true"
                    class="size-2 shrink-0 rounded-full"
                    :class="classePallino(o.value)"
                />
                <component :is="o.icon" v-else class="h-4 w-4 shrink-0" :class="o.colorClass" />
                <span>{{ trans(o.label) }}</span>
                <Check v-if="o.value === valore" class="ml-auto h-4 w-4 text-foreground" aria-hidden="true" />
            </DropdownMenuItem>
        </DropdownMenuContent>
    </DropdownMenu>

    <template v-else>
        <div v-if="scelta" class="flex min-h-9 items-center gap-2 rounded-lg border border-border/70 bg-muted/30 px-3" :data-parametro="campo">
            <span
                v-if="conPallino"
                aria-hidden="true"
                class="size-2 shrink-0 rounded-full"
                :class="classePallino(scelta.value)"
            />
            <component :is="scelta.icon" v-else class="h-4 w-4 shrink-0" :class="scelta.colorClass" />
            <span class="truncate text-[13px] font-medium text-foreground" :title="testo">{{ testo }}</span>
        </div>
        <div v-else class="flex min-h-9 items-center rounded-lg border border-border/70 bg-muted/30 px-3 text-[13px] font-medium text-muted-foreground" :data-parametro="campo">{{ vuoto }}</div>
    </template>
</template>
