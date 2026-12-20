<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * «Nuovo evento» nell'agenda dello studio (decisione 935): il modulo è `ModuloEventoStudio`, comune con «Modifica evento».
 */
import { Head } from '@inertiajs/vue3';
import ModuloEventoStudio from '@/components/eventi/ModuloEventoStudio.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import type { Anagrafica } from '@/types/anagrafiche';
import type { Building } from '@/types/buildings';
import type { CategoriaEvento } from '@/types/categorie-eventi';

defineProps<{
    condomini: Building[];
    categorie: CategoriaEvento[];
    /** Arriva vuoto: le persone si leggono dopo aver scelto i condomini. */
    anagrafiche?: Anagrafica[];
    /** Dal calendario (Coda 1055): il giorno o le ore su cui si è fatto clic. */
    inizio?: string | null;
    fine?: string | null;
    /** Da «Azioni» della dashboard dello studio (decisione 1469): il condominio scelto in alto, già controllato dal server. */
    condominio_gia_scelto?: number | null;
}>();

const breadcrumbs: BreadcrumbItem[] = [];
</script>

<template>
    <Head title="Nuovo evento" />

    <AppLayout :breadcrumbs="breadcrumbs" sfondo="grigio">
        <div class="min-h-full">
            <ModuloEventoStudio
                :condomini="condomini"
                :categorie="categorie"
                :inizio="inizio"
                :fine="fine"
                :condominio-gia-scelto="condominio_gia_scelto"
            />
        </div>
    </AppLayout>
</template>
