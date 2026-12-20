<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import FinestraAspettoPannello from '@/components/FinestraAspettoPannello.vue';
import { Toaster } from '@/components/ui/toast';
import { useMenuAmministratore } from '@/composables/useMenuAmministratore';
import { Permission } from '@/enums/Permission';
import AppHeaderLayout from '@/layouts/app/AppHeaderLayout.vue';
import AppSidebarLayout from '@/layouts/app/AppSidebarLayout.vue';
import type { BreadcrumbItemType } from '@/types';

interface Props {
    breadcrumbs?: BreadcrumbItemType[];
    sfondo?: 'grigio';
}

withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
});

const { menu } = useMenuAmministratore();
const page = usePage();

/**
 * Il condòmino resta con il menu in alto: la barra di lato è quella dello studio. Il suo telaio arriva con la tappa 11 della 1.13.0-beta.5
 * (`TelaioSecondoIlRuolo` e `PortaleLayout`); fino ad allora la scelta «Di lato», che vive nel browser, per lui non vale.
 */
const delloStudio = computed(() => {
    // Lo stesso criterio di `getRolePrefix()` e della finestra «Aspetto»: amministratore, collaboratore o chi ha il pannello.
    const utente = (page.props as { auth?: { user?: { roles?: string[]; permissions?: string[] } } } | undefined)?.auth?.user;
    const ruoli = utente?.roles ?? [];

    return ruoli.includes('amministratore') || ruoli.includes('collaboratore') || (utente?.permissions ?? []).includes(Permission.ACCESS_ADMIN_PANEL);
});
const diLato = computed(() => menu.value === 'lato' && delloStudio.value);
</script>

<template>
    <AppSidebarLayout v-if="diLato" :breadcrumbs="breadcrumbs" :sfondo="sfondo">
        <slot />
        <Toaster />
    </AppSidebarLayout>
    <AppHeaderLayout v-else :breadcrumbs="breadcrumbs" :sfondo="sfondo">
        <slot />
        <Toaster />
    </AppHeaderLayout>
    <FinestraAspettoPannello />
</template>
