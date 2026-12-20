<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Le azioni della barra della selezione nell'elenco degli utenti (decisione 952): «Sospendi», «Riattiva», «Invia l'accesso»
 * ed «Esporta CSV». «Elimina» in blocco non c'è (decisione 952 (2)). La richiesta, e la conferma prima di «Sospendi» e di
 * «Invia l'accesso», le fa la pagina.
 *
 * Ogni pulsante c'è solo se fra gli scelti ce n'è almeno uno su cui il server direbbe sì, con le regole della card
 * (`utentiPerAzione`): il permesso, la portata, mai il proprio account né l'ultimo amministratore attivo, e l'accesso solo
 * a chi non è mai entrato.
 */
import { computed } from 'vue';
import { Download, PauseCircle, PlayCircle, Send } from 'lucide-vue-next';
import { usePermission } from '@/composables/permissions';
import { CLASSE_AZIONE_BLOCCO } from '@/composables/useSceltaElenco';
import { Permission } from '@/enums/Permission';
import { utentiPerAzione } from '@/lib/utenti/utentiInBlocco';
import type { UtenteElenco } from '@/components/utenti/CardUtente.vue';

const props = defineProps<{
    scelte: UtenteElenco[];
    urlEsporta: string;
    inCorso: boolean;
}>();

const emit = defineEmits<{
    (e: 'sospendi'): void;
    (e: 'riattiva'): void;
    (e: 'accesso'): void;
}>();

const { hasPermission } = usePermission();

const puoSospendere = computed(() => hasPermission([Permission.SUSPEND_USERS]));
const puoModificare = computed(() => hasPermission([Permission.EDIT_USERS]));

const daSospendere = computed(() => (puoSospendere.value ? utentiPerAzione(props.scelte, 'sospendi').length : 0));
const daRiattivare = computed(() => (puoSospendere.value ? utentiPerAzione(props.scelte, 'riattiva').length : 0));
const daInvitare = computed(() => (puoModificare.value ? utentiPerAzione(props.scelte, 'accesso').length : 0));
</script>

<template>
    <button v-if="daSospendere > 0" type="button" data-azione-blocco="sospendi" :disabled="inCorso" :class="CLASSE_AZIONE_BLOCCO" @click="emit('sospendi')">
        <PauseCircle class="size-3.5 shrink-0" aria-hidden="true" />
        <span>Sospendi</span>
    </button>

    <button v-if="daRiattivare > 0" type="button" data-azione-blocco="riattiva" :disabled="inCorso" :class="CLASSE_AZIONE_BLOCCO" @click="emit('riattiva')">
        <PlayCircle class="size-3.5 shrink-0" aria-hidden="true" />
        <span>Riattiva</span>
    </button>

    <button v-if="daInvitare > 0" type="button" data-azione-blocco="accesso" :disabled="inCorso" :class="CLASSE_AZIONE_BLOCCO" @click="emit('accesso')">
        <Send class="size-3.5 shrink-0" aria-hidden="true" />
        <span>Invia l’accesso</span>
    </button>

    <a :href="urlEsporta" data-azione-blocco="esporta" :class="CLASSE_AZIONE_BLOCCO">
        <Download class="size-3.5 shrink-0" aria-hidden="true" />
        <span>Esporta CSV</span>
    </a>
</template>
