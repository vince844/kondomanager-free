<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Le azioni della barra della selezione nell'elenco degli inviti (decisione 994): «Rinnova», solo se fra gli scelti c'è
 * almeno un invito scaduto, ed «Elimina». La conferma e la richiesta le fa la pagina.
 */
import { computed } from 'vue';
import { RotateCw, Trash2 } from 'lucide-vue-next';
import { CLASSE_AZIONE_BLOCCO, CLASSE_AZIONE_BLOCCO_ELIMINA } from '@/composables/useSceltaElenco';
import { invitiDaRinnovare } from '@/lib/inviti/invitiInBlocco';
import type { InvitoDellElenco } from '@/lib/inviti/elencoInviti';

const props = defineProps<{
    scelte: InvitoDellElenco[];
    inCorso: boolean;
    /** Il momento con cui si decide lo stato; di solito adesso. */
    adesso?: Date;
}>();

const emit = defineEmits<{
    (e: 'rinnova'): void;
    (e: 'elimina'): void;
}>();

const daRinnovare = computed(() => invitiDaRinnovare(props.scelte, props.adesso ?? new Date()).length);
</script>

<template>
    <button v-if="daRinnovare > 0" type="button" data-azione-blocco="rinnova" :disabled="inCorso" :class="CLASSE_AZIONE_BLOCCO" @click="emit('rinnova')">
        <RotateCw class="size-3.5 shrink-0" aria-hidden="true" />
        <span>Rinnova</span>
    </button>

    <button type="button" data-azione-blocco="elimina" :disabled="inCorso" :class="CLASSE_AZIONE_BLOCCO_ELIMINA" @click="emit('elimina')">
        <Trash2 class="size-3.5 shrink-0" aria-hidden="true" />
        <span>Elimina</span>
    </button>
</template>
