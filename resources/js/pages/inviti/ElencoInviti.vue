<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">

import { computed } from "vue";
import DataTable from '@/components/inviti/DataTable.vue';
import { columns } from '@/components/inviti/columns';
import { Head, usePage } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import Alert from "@/components/Alert.vue";
import UtentiLayout from '@/layouts/utenti/Layout.vue';
import { trans } from 'laravel-vue-i18n';
import type { Invito } from '@/types/inviti';
import type { Flash } from '@/types/flash';
import type { BreadcrumbItem } from '@/types';
import RigaDelPortaleSpento, { type StatoDelPortale } from '@/components/portale/RigaDelPortaleSpento.vue';

// Col portale dei condòmini spento, al posto di «Nuovo invito» la riga che dice perché, con il collegamento all'interruttore.
const props = defineProps<{ 
    inviti: Invito[]
    portale?: StatoDelPortale | null
}>();

const portaleSpento = computed(() => props.portale?.acceso === false);

// Extract `$page` props with proper typing
const page = usePage<{ flash: { message?: Flash } }>();

// Computed property to safely access flash messages
const flashMessage = computed(() => page.props.flash.message);

const breadcrumbs: BreadcrumbItem[] = [
  { title: 'Impostazioni', href: '/impostazioni' },
  { title: 'utenti', href: '/utenti' },
  { title: 'inviti', href: '#' },
];

</script>

<template>
    
    <AppLayout :breadcrumbs="[]">
        <Head :title="trans('users.header.list_invites_head')" />

        <UtentiLayout
            :page-title="trans('users.header.list_invites_head')"
            :page-subtitle="trans('users.header.list_invites_description')"
            :breadcrumbs="breadcrumbs"
        >

            <div v-if="flashMessage" class="py-4">
                <Alert :message="flashMessage.message" :type="flashMessage.type" />
            </div>

            <RigaDelPortaleSpento v-if="portaleSpento && props.portale" :portale="props.portale" class="mb-4" />

            <div class="container mx-auto">
                <DataTable :columns="columns" :data="inviti" :puo-invitare="!portaleSpento" />
            </div>

        </UtentiLayout>
    </AppLayout>
</template>
