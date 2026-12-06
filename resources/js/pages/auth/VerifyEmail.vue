<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">

import CampoTrappola from '@/components/accesso/CampoTrappola.vue';
import InputError from '@/components/InputError.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { campiDellaTrappola, type CampoTrappola as Trappola } from '@/lib/accesso/campoTrappola';
import { Head, useForm } from '@inertiajs/vue3';
import { LoaderCircle } from 'lucide-vue-next';
import { trans } from 'laravel-vue-i18n';

// Il campo trappola (Coda 944): i suoi due campi vanno nel modulo, il server ferma l'invio senza.
const props = defineProps<{
    status?: string;
    trappola?: Trappola | null;
}>();

const form = useForm<Record<string, string>>({ ...campiDellaTrappola(props.trappola) });

const submit = () => {
    form.post(route('verification.send'));
};
</script>

<template>
    <AuthLayout 
        :title="trans('auth.header.verification_notice.title')" 
        :description="trans('auth.header.verification_notice.description')"
    >
        <Head :title="trans('auth.header.verification_notice.head')" />

        <div v-if="status === 'verification-link-sent'" class="mb-4 text-center text-sm font-medium text-green-600">
            {{ trans('auth.status.verification_link_sent') }}
        </div>

        <form @submit.prevent="submit" class="relative space-y-6 text-center">
            <CampoTrappola v-if="trappola" v-model="form[trappola.nome]" :nome="trappola.nome" />
            <InputError :message="form.errors.modulo" />
            <Button :disabled="form.processing" variant="secondary">
                <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" />
                {{ trans('auth.button.verification_notice') }}
            </Button>

            <TextLink :href="route('logout')" method="post" as="button" class="mx-auto block text-sm"> {{ trans('auth.button.logout') }} </TextLink>
        </form>

    </AuthLayout>
</template>
