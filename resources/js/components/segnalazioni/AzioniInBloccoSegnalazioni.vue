<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Le azioni della barra della selezione nell'elenco delle segnalazioni (decisione 943, la bozza approvata): «Stato»,
 * «Priorità» e «Assegna a» con un valore per tutte le scelte, «Approva» se almeno una è da approvare, «Metti in evidenza» o
 * «Togli l'evidenza», «Elimina». Il pulsante c'è se chi guarda ha il permesso; quali si possono toccare lo dice il server,
 * segnalazione per segnalazione, con la regola della scheda. Le richieste le fa la pagina.
 */
import { computed } from 'vue';
import { Check, ChevronDown, CircleCheck, CircleDot, Flag, Star, Trash2, UserCheck, X } from 'lucide-vue-next';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { usePermission } from '@/composables/permissions';
import { Permission } from '@/enums/Permission';
import type { AssegnatarioFiltro } from '@/lib/segnalazioni/assegnazione';
import type { PriorityValue, Segnalazione, StatoValue } from '@/types/segnalazioni';

const props = defineProps<{
    scelte: Segnalazione[];
    assegnatari: AssegnatarioFiltro[];
    inCorso: boolean;
}>();

const emit = defineEmits<{
    (e: 'stato', valore: StatoValue): void;
    (e: 'priorita', valore: PriorityValue): void;
    (e: 'assegna', userId: number | null): void;
    (e: 'approva'): void;
    (e: 'evidenza', inEvidenza: boolean): void;
    (e: 'elimina'): void;
}>();

const { hasPermission } = usePermission();
const puoModificare = computed(() => hasPermission([Permission.EDIT_SEGNALAZIONI, Permission.EDIT_OWN_SEGNALAZIONI]));
const puoAssegnare = computed(() => hasPermission([Permission.ASSIGN_SEGNALAZIONI]));
const puoApprovare = computed(() => hasPermission([Permission.APPROVE_SEGNALAZIONI]));
const puoEliminare = computed(() => hasPermission([Permission.DELETE_SEGNALAZIONI, Permission.DELETE_OWN_SEGNALAZIONI]));

// I pallini delle azioni veloci della scheda (`ParametroVeloce.vue`).
const STATI: Array<{ valore: StatoValue; etichetta: string; pallino: string }> = [
    { valore: 'aperta', etichetta: 'Aperta', pallino: 'bg-emerald-500' },
    { valore: 'in lavorazione', etichetta: 'In lavorazione', pallino: 'bg-amber-500' },
    { valore: 'chiusa', etichetta: 'Chiusa', pallino: 'bg-slate-400' },
];
const PRIORITA: Array<{ valore: PriorityValue; etichetta: string; pallino: string }> = [
    { valore: 'bassa', etichetta: 'Bassa', pallino: 'bg-emerald-500' },
    { valore: 'media', etichetta: 'Media', pallino: 'bg-blue-500' },
    { valore: 'alta', etichetta: 'Alta', pallino: 'bg-orange-500' },
    { valore: 'urgente', etichetta: 'Urgente', pallino: 'bg-red-500' },
];

const intestazione = computed(() => (props.scelte.length === 1 ? 'Per la segnalazione scelta' : `Per le ${props.scelte.length} segnalazioni scelte`));
const tutteStato = (valore: StatoValue) => props.scelte.length > 0 && props.scelte.every((s) => s.stato === valore);
const tuttePriorita = (valore: PriorityValue) => props.scelte.length > 0 && props.scelte.every((s) => s.priority === valore);
const tutteA = (id: number | null) => props.scelte.length > 0 && props.scelte.every((s) => (s.assegnata_a?.id ?? null) === id);

// Si assegna solo a chi può ricevere oggi; chi è sospeso resta nel filtro, non qui.
const assegnabili = computed(() => props.assegnatari.filter((a) => a.attivo !== false));
const iniziali = (nome: string) =>
    nome
        .split(/\s+/)
        .filter(Boolean)
        .map((p) => p[0]?.toUpperCase() ?? '')
        .join('')
        .slice(0, 2);

const qualcunaDaApprovare = computed(() => props.scelte.some((s) => !s.is_approved));
const tutteInEvidenza = computed(() => props.scelte.length > 0 && props.scelte.every((s) => s.is_featured));

const CLASSE =
    'inline-flex h-[30px] shrink-0 cursor-pointer items-center gap-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-2.5 text-xs font-semibold whitespace-nowrap text-foreground shadow-2xs transition-colors hover:bg-muted/70 disabled:opacity-60';
const CLASSE_VOCE = 'flex cursor-pointer items-center gap-2 rounded-sm px-2 py-1.5 text-[13px]';
</script>

<template>
    <DropdownMenu v-if="puoModificare">
        <DropdownMenuTrigger as-child>
            <button type="button" data-azione-blocco="stato" :disabled="inCorso" :class="CLASSE">
                <CircleDot class="size-3.5 shrink-0" aria-hidden="true" />
                <span>Stato</span>
                <ChevronDown class="size-3 shrink-0 text-muted-foreground" aria-hidden="true" />
            </button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="start" class="w-64 p-1" data-menu-blocco="stato">
            <p class="px-2 pt-1 pb-1.5 text-xs font-medium text-muted-foreground">{{ intestazione }}</p>
            <DropdownMenuItem v-for="v in STATI" :key="v.valore" :data-voce="v.valore" :class="CLASSE_VOCE" @select="emit('stato', v.valore)">
                <span class="size-2 shrink-0 rounded-full" :class="v.pallino" aria-hidden="true" />
                <span class="flex-1">{{ v.etichetta }}</span>
                <Check v-if="tutteStato(v.valore)" class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
            </DropdownMenuItem>
            <p class="mt-1 border-t border-border px-2 pt-1.5 pb-1 text-xs leading-snug text-muted-foreground">
                Come dalla scheda: nessuna email. «Chiusa» chiude il compito di «Da fare».
            </p>
        </DropdownMenuContent>
    </DropdownMenu>

    <DropdownMenu v-if="puoModificare">
        <DropdownMenuTrigger as-child>
            <button type="button" data-azione-blocco="priorita" :disabled="inCorso" :class="CLASSE">
                <Flag class="size-3.5 shrink-0" aria-hidden="true" />
                <span>Priorità</span>
                <ChevronDown class="size-3 shrink-0 text-muted-foreground" aria-hidden="true" />
            </button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="start" class="w-64 p-1" data-menu-blocco="priorita">
            <p class="px-2 pt-1 pb-1.5 text-xs font-medium text-muted-foreground">{{ intestazione }}</p>
            <DropdownMenuItem v-for="v in PRIORITA" :key="v.valore" :data-voce="v.valore" :class="CLASSE_VOCE" @select="emit('priorita', v.valore)">
                <span class="size-2 shrink-0 rounded-full" :class="v.pallino" aria-hidden="true" />
                <span class="flex-1">{{ v.etichetta }}</span>
                <Check v-if="tuttePriorita(v.valore)" class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
            </DropdownMenuItem>
            <p class="mt-1 border-t border-border px-2 pt-1.5 pb-1 text-xs leading-snug text-muted-foreground">Come dalla scheda: nessuna email.</p>
        </DropdownMenuContent>
    </DropdownMenu>

    <DropdownMenu v-if="puoAssegnare">
        <DropdownMenuTrigger as-child>
            <button type="button" data-azione-blocco="assegna" :disabled="inCorso" :class="CLASSE">
                <UserCheck class="size-3.5 shrink-0" aria-hidden="true" />
                <span>Assegna a</span>
                <ChevronDown class="size-3 shrink-0 text-muted-foreground" aria-hidden="true" />
            </button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="start" class="max-h-80 w-64 overflow-y-auto p-1" data-menu-blocco="assegna">
            <p class="px-2 pt-1 pb-1.5 text-xs font-medium text-muted-foreground">{{ intestazione }}</p>
            <DropdownMenuItem v-for="a in assegnabili" :key="a.id" :data-voce="a.id" :class="CLASSE_VOCE" @select="emit('assegna', a.id)">
                <span class="inline-flex size-5 shrink-0 items-center justify-center rounded-full bg-muted text-[10px] font-bold text-foreground" aria-hidden="true">
                    {{ iniziali(a.name) }}
                </span>
                <span class="flex-1 truncate">{{ a.name }}</span>
                <Check v-if="tutteA(a.id)" class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
            </DropdownMenuItem>
            <DropdownMenuSeparator class="my-1" />
            <DropdownMenuItem data-voce="nessuno" :class="CLASSE_VOCE" @select="emit('assegna', null)">
                <span class="inline-flex size-5 shrink-0 items-center justify-center text-muted-foreground" aria-hidden="true">
                    <X class="size-3.5" />
                </span>
                <span class="flex-1">Nessuno</span>
                <Check v-if="tutteA(null)" class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
            </DropdownMenuItem>
            <p class="mt-1 border-t border-border px-2 pt-1.5 pb-1 text-xs leading-snug text-muted-foreground">
                Chi le riceve ha un avviso per ognuna, come dalla scheda.
            </p>
        </DropdownMenuContent>
    </DropdownMenu>

    <button
        v-if="puoApprovare && qualcunaDaApprovare"
        type="button"
        data-azione-blocco="approva"
        :disabled="inCorso"
        :class="CLASSE"
        @click="emit('approva')"
    >
        <CircleCheck class="size-3.5 shrink-0" aria-hidden="true" />
        <span>Approva</span>
    </button>

    <button
        v-if="puoModificare"
        type="button"
        data-azione-blocco="evidenza"
        :disabled="inCorso"
        :class="CLASSE"
        @click="emit('evidenza', !tutteInEvidenza)"
    >
        <Star class="size-3.5 shrink-0" aria-hidden="true" />
        <span>{{ tutteInEvidenza ? "Togli l'evidenza" : 'Metti in evidenza' }}</span>
    </button>

    <button
        v-if="puoEliminare"
        type="button"
        data-azione-blocco="elimina"
        :disabled="inCorso"
        class="inline-flex h-[30px] shrink-0 cursor-pointer items-center gap-1.5 rounded-lg border border-destructive/30 bg-card px-2.5 text-xs font-semibold whitespace-nowrap text-destructive shadow-2xs transition-colors hover:bg-destructive/10 disabled:opacity-60"
        @click="emit('elimina')"
    >
        <Trash2 class="size-3.5 shrink-0" aria-hidden="true" />
        <span>Elimina</span>
    </button>
</template>
