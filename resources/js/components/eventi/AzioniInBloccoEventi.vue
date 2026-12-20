<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Le azioni della barra della selezione nell'agenda dello studio (decisione 946, la bozza approvata): «Approva» se almeno
 * uno scelto è da approvare ed «Elimina». Si scelgono solo gli eventi singoli; che cosa può farne chi guarda lo dice la
 * riga (`puo`, con la policy), come il menu «…» della card. Le richieste e la conferma le fa la pagina.
 */
import { computed } from 'vue';
import { CircleCheck, Trash2 } from 'lucide-vue-next';
import { CLASSE_AZIONE_BLOCCO, CLASSE_AZIONE_BLOCCO_ELIMINA } from '@/composables/useSceltaElenco';
import type { RigaAgendaStudio } from '@/types/eventi';

const props = defineProps<{
    scelte: RigaAgendaStudio[];
    inCorso: boolean;
}>();

const emit = defineEmits<{
    (e: 'approva'): void;
    (e: 'elimina'): void;
}>();

const qualcunoDaApprovare = computed(() => props.scelte.some((e) => e.puo.approvare && !e.is_approved));
const qualcunoDaEliminare = computed(() => props.scelte.some((e) => e.puo.eliminare));
</script>

<template>
    <button
        v-if="qualcunoDaApprovare"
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
        v-if="qualcunoDaEliminare"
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
