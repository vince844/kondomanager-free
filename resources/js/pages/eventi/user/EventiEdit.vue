<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * «Modifica evento» del condòmino con i permessi in più, nella forma del modulo dell'agenda dello studio (decisione 1547 (3)): il modulo è
 * `components/portale/moduli/ModuloEventoDelCondomino.vue`, lo stesso del nuovo. La data di una serie da cambiare la sceglie il server
 * (`EventoController::edit`): qui arrivano già l'inizio e la fine giusti, `mode` e `occurrenceDate`, che tornano al server come sono.
 */
import { Head } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import PortaleLayout from '@/layouts/PortaleLayout.vue';
import ModuloEventoDelCondomino from '@/components/portale/moduli/ModuloEventoDelCondomino.vue';
import type { CategoriaEvento } from '@/types/categorie-eventi';
import type { Evento } from '@/types/eventi';

defineOptions({ name: 'EventiEditDelCondomino' });

defineProps<{
    evento: Evento;
    /** `{ value, label }` (`CondominioOptionsResource`). */
    condomini: Array<{ value?: number | string; label?: string }>;
    categorie: CategoriaEvento[];
    mode?: string;
    occurrenceDate?: string;
}>();
</script>

<template>
    <Head :title="trans('portale.moduli.evento.modifica')" />

    <PortaleLayout>
        <ModuloEventoDelCondomino :evento="evento" :condomini="condomini" :categorie="categorie" :mode="mode" :occurrence-date="occurrenceDate" />
    </PortaleLayout>
</template>
