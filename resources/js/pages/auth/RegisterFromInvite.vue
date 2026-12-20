<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthBase from '@/layouts/AuthLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { LoaderCircle } from 'lucide-vue-next';
import { trans } from 'laravel-vue-i18n';
import { AIUTO, CAMPO, CAMPO_FISSO, COLLEGAMENTO, ETICHETTA, PULSANTE } from '@/lib/accesso/stile';

interface Props {
    email: string;
    // L'URL firmato da cui è stata aperta la pagina: il salvataggio va lì, firma compresa.
    azione: string;
}

const props = defineProps<Props>();

const form = useForm({
    name: '',
    email: props.email,
    password: '',
    password_confirmation: '',
});

const submit = () => {
    form.post(props.azione, {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
};
</script>

<template>
    <Head :title="trans('auth.header.invitation_register.head')" />

    <AuthBase :title="trans('auth.header.invitation_register.title')" :description="trans('auth.header.invitation_register.description')">
        <form class="flex flex-col gap-3.5" @submit.prevent="submit">
            <div class="flex flex-col gap-1.5">
                <Label for="name" :class="ETICHETTA">{{ trans('auth.label.invitation_register.name') }}</Label>
                <Input
                    id="name"
                    v-model="form.name"
                    type="text"
                    required
                    autofocus
                    autocomplete="name"
                    :placeholder="trans('auth.placeholder.invitation_register.name')"
                    :class="CAMPO"
                />
                <p v-if="form.errors.name" data-errore="name" class="text-[13px] text-destructive">{{ form.errors.name }}</p>
            </div>
            <div class="flex flex-col gap-1.5">
                <Label for="email" :class="ETICHETTA">{{ trans('auth.label.invitation_register.email') }}</Label>
                <Input id="email" v-model="form.email" type="email" name="email" autocomplete="email" readonly :class="CAMPO_FISSO" />
                <p v-if="form.errors.email" data-errore="email" class="text-[13px] text-destructive">{{ form.errors.email }}</p>
            </div>
            <div class="flex flex-col gap-1.5">
                <Label for="password" :class="ETICHETTA">{{ trans('auth.label.invitation_register.password') }}</Label>
                <Input
                    id="password"
                    v-model="form.password"
                    type="password"
                    required
                    autocomplete="new-password"
                    :placeholder="trans('auth.placeholder.invitation_register.password')"
                    :class="CAMPO"
                />
                <p :class="AIUTO">{{ trans('auth.hint.password_min') }}</p>
                <p v-if="form.errors.password" data-errore="password" class="text-[13px] text-destructive">{{ form.errors.password }}</p>
            </div>
            <div class="flex flex-col gap-1.5">
                <Label for="password_confirmation" :class="ETICHETTA">{{ trans('auth.label.invitation_register.password_confirmation') }}</Label>
                <Input
                    id="password_confirmation"
                    v-model="form.password_confirmation"
                    type="password"
                    required
                    autocomplete="new-password"
                    :placeholder="trans('auth.placeholder.invitation_register.password_confirmation')"
                    :class="CAMPO"
                />
                <p v-if="form.errors.password_confirmation" data-errore="password_confirmation" class="text-[13px] text-destructive">{{ form.errors.password_confirmation }}</p>
            </div>

            <button type="submit" data-azione="crea-account" :class="PULSANTE" :disabled="form.processing">
                <LoaderCircle v-if="form.processing" class="size-3.5 animate-spin" />
                {{ trans('auth.button.invitation_register') }}
            </button>
        </form>

        <template #piede>
            <span>{{ trans('auth.link.have_account') }}</span>
            <Link :href="route('login')" data-azione="accedi" :class="COLLEGAMENTO">{{ trans('auth.link.login') }}</Link>
        </template>
    </AuthBase>
</template>
