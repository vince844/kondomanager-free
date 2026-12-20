<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import FinestraAspettoPannello from '@/components/FinestraAspettoPannello.vue';
import { Toaster } from '@/components/ui/toast';
import { useMenuAmministratore } from '@/composables/useMenuAmministratore';
import GestionaleHeaderLayout from '@/layouts/gestionale/GestionaleHeaderLayout.vue';
import GestionaleSidebarLayout from '@/layouts/gestionale/GestionaleSidebarLayout.vue';
import type { BreadcrumbItemType } from '@/types';

interface Props {
    breadcrumbs?: BreadcrumbItemType[];
}

withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
});

const { menu } = useMenuAmministratore();
</script>

<template>
    <GestionaleSidebarLayout v-if="menu === 'lato'" :breadcrumbs="breadcrumbs">
        <template #breadcrumb-condominio>
            <slot name="breadcrumb-condominio" />
        </template>
        <template #breadcrumb-esercizio>
            <slot name="breadcrumb-esercizio" />
        </template>

        <slot />
        <Toaster />
    </GestionaleSidebarLayout>
    <GestionaleHeaderLayout v-else :breadcrumbs="breadcrumbs">
        <template #breadcrumb-condominio>
            <slot name="breadcrumb-condominio" />
        </template>
        <template #breadcrumb-esercizio>
            <slot name="breadcrumb-esercizio" />
        </template>

        <slot />
        <Toaster />
    </GestionaleHeaderLayout>
    <FinestraAspettoPannello />
</template>
