<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed } from 'vue';
import { usePermission } from '@/composables/permissions';
import AppLayout from '@/layouts/AppLayout.vue';
import PortaleLayout from '@/layouts/PortaleLayout.vue';
import type { BreadcrumbItem } from '@/types';

withDefaults(
    defineProps<{
        breadcrumbs?: BreadcrumbItem[];
        /** Il fondo grigio delle pagine dello studio: passa solo ad `AppLayout`, il portale ha il suo. */
        sfondo?: 'grigio';
    }>(),
    {
        breadcrumbs: () => [],
    },
);

const { getRolePrefix } = usePermission();
const isCondomino = computed(() => getRolePrefix() === 'user');
</script>

<template>
    <PortaleLayout v-if="isCondomino">
        <slot />
    </PortaleLayout>
    <AppLayout v-else :breadcrumbs="breadcrumbs" :sfondo="sfondo">
        <slot />
    </AppLayout>
</template>
