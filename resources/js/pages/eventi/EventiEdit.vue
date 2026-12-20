<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * «Modifica evento» nell'agenda dello studio (decisione 935): il modulo è `ModuloEventoStudio`, comune con «Nuovo evento».
 * Di una serie, `mode` e `occurrenceDate` dicono se si cambia una data sola o tutta la serie (li manda l'elenco).
 */
import { Head } from '@inertiajs/vue3';
import ModuloEventoStudio from '@/components/eventi/ModuloEventoStudio.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import type { Anagrafica } from '@/types/anagrafiche';
import type { Building } from '@/types/buildings';
import type { CategoriaEvento } from '@/types/categorie-eventi';
import type { EventoDaModificare } from '@/types/eventi';

defineProps<{
    evento: EventoDaModificare;
    condomini: Building[];
    categorie: CategoriaEvento[];
    /** Non serve più: le persone si leggono per i condomini dell'evento (`ModuloEventoStudio`). */
    anagrafiche?: Anagrafica[];
    mode?: string | null;
    occurrenceDate?: string | null;
}>();

const breadcrumbs: BreadcrumbItem[] = [];
</script>

<template>
    <Head title="Modifica evento" />

    <AppLayout :breadcrumbs="breadcrumbs" sfondo="grigio">
        <div class="min-h-full">
            <ModuloEventoStudio :evento="evento" :condomini="condomini" :categorie="categorie" :mode="mode" :occurrence-date="occurrenceDate" />
        </div>
    </AppLayout>
</template>
