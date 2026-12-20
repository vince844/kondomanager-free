<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * «Nuovo evento» del condòmino con i permessi in più, nella forma del modulo dell'agenda dello studio (decisione 1547 (3)): il modulo è
 * `components/portale/moduli/ModuloEventoDelCondomino.vue`, lo stesso della modifica.
 */
import { Head } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import PortaleLayout from '@/layouts/PortaleLayout.vue';
import ModuloEventoDelCondomino from '@/components/portale/moduli/ModuloEventoDelCondomino.vue';
import type { CategoriaEvento } from '@/types/categorie-eventi';

defineOptions({ name: 'EventiNewDelCondomino' });

defineProps<{
    /** `{ id, nome }`, i condomini di chi scrive (`CondominioPortaleResource`). */
    condomini: Array<{ id?: number; nome?: string | null }>;
    categorie: CategoriaEvento[];
}>();
</script>

<template>
    <Head :title="trans('portale.moduli.evento.nuovo')" />

    <PortaleLayout>
        <ModuloEventoDelCondomino :condomini="condomini" :categorie="categorie" />
    </PortaleLayout>
</template>
