<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { trans } from 'laravel-vue-i18n';
import { Head, useForm } from '@inertiajs/vue3';
import { LoaderCircle } from 'lucide-vue-next';
import { CAMPO, ETICHETTA, PULSANTE } from '@/lib/accesso/stile';

const form = useForm({
    password: '',
});

const submit = () => {
    form.post(route('password.confirm'), {
        onFinish: () => {
            form.reset();
        },
    });
};
</script>

<template>
    <Head :title="trans('auth.header.confirm_password.head')" />

    <AuthLayout :title="trans('auth.header.confirm_password.title')" :description="trans('auth.header.confirm_password.description')">
        <form class="flex flex-col gap-3.5" @submit.prevent="submit">
            <div class="flex flex-col gap-1.5">
                <Label for="password" :class="ETICHETTA">{{ trans('auth.label.confirm_password.password') }}</Label>
                <Input
                    id="password"
                    v-model="form.password"
                    type="password"
                    required
                    autocomplete="current-password"
                    autofocus
                    :placeholder="trans('auth.placeholder.confirm_password.password')"
                    :class="CAMPO"
                />
                <p v-if="form.errors.password" data-errore="password" class="text-[13px] text-destructive">{{ form.errors.password }}</p>
            </div>

            <button type="submit" data-azione="conferma-password" :class="PULSANTE" :disabled="form.processing">
                <LoaderCircle v-if="form.processing" class="size-3.5 animate-spin" />
                {{ trans('auth.button.confirm_password') }}
            </button>
        </form>
    </AuthLayout>
</template>
