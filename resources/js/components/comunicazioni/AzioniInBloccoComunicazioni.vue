<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Le azioni della barra della selezione nell'elenco delle comunicazioni (decisione 946, la bozza approvata): «Approva» se
 * almeno una è da approvare, «Metti in evidenza» o «Togli l'evidenza», «Elimina». Il pulsante c'è se chi guarda ha il
 * permesso; quali si possono toccare lo dice il server, comunicazione per comunicazione. Le richieste e le conferme le fa
 * la pagina.
 */
import { computed } from 'vue';
import { CircleCheck, Star, Trash2 } from 'lucide-vue-next';
import { usePermission } from '@/composables/permissions';
import { CLASSE_AZIONE_BLOCCO, CLASSE_AZIONE_BLOCCO_ELIMINA } from '@/composables/useSceltaElenco';
import { Permission } from '@/enums/Permission';
import type { Comunicazione } from '@/types/comunicazioni';

const props = defineProps<{
    scelte: Comunicazione[];
    inCorso: boolean;
}>();

const emit = defineEmits<{
    (e: 'approva'): void;
    (e: 'evidenza', inEvidenza: boolean): void;
    (e: 'elimina'): void;
}>();

const { hasPermission } = usePermission();
const puoModificare = computed(() => hasPermission([Permission.EDIT_COMUNICAZIONI, Permission.EDIT_OWN_COMUNICAZIONI]));
const puoApprovare = computed(() => hasPermission([Permission.APPROVE_COMUNICAZIONI]));
const puoEliminare = computed(() => hasPermission([Permission.DELETE_COMUNICAZIONI]));

const qualcunaDaApprovare = computed(() => props.scelte.some((c) => !c.is_approved));
const tutteInEvidenza = computed(() => props.scelte.length > 0 && props.scelte.every((c) => c.is_featured));
</script>

<template>
    <button
        v-if="puoApprovare && qualcunaDaApprovare"
        type="button"
        data-azione-blocco="approva"
        :disabled="inCorso"
        :class="CLASSE_AZIONE_BLOCCO"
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
        :class="CLASSE_AZIONE_BLOCCO"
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
        :class="CLASSE_AZIONE_BLOCCO_ELIMINA"
        @click="emit('elimina')"
    >
        <Trash2 class="size-3.5 shrink-0" aria-hidden="true" />
        <span>Elimina</span>
    </button>
</template>
