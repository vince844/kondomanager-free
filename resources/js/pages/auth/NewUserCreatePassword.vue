<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { LoaderCircle } from 'lucide-vue-next';
import { trans } from 'laravel-vue-i18n';
import { AIUTO, CAMPO, CAMPO_FISSO, ETICHETTA, PULSANTE } from '@/lib/accesso/stile';
import { scorriAlPrimoErrore } from '@/lib/scorrimentoAlPrimoErrore';

interface Props {
    email: string;
    // L'URL firmato da cui è stata aperta la pagina: il salvataggio va lì, firma compresa.
    azione: string;
}

const props = defineProps<Props>();

const form = useForm({
    email: props.email,
    password: '',
    password_confirmation: '',
});

const submit = () => {
    form.post(props.azione, {
        preserveScroll: 'errors',
        onError: (errori) => scorriAlPrimoErrore(errori),
        onFinish: () => {
            form.reset('password', 'password_confirmation');
        },
    });
};
</script>

<template>
    <Head :title="trans('auth.header.set_password.head')" />

    <AuthLayout :title="trans('auth.header.set_password.title')" :description="trans('auth.header.set_password.description')">
        <form class="flex flex-col gap-3.5" @submit.prevent="submit">
            <div class="flex flex-col gap-1.5">
                <Label for="email" :class="ETICHETTA">{{ trans('auth.label.set_password.email') }}</Label>
                <Input id="email" v-model="form.email" type="email" name="email" autocomplete="email" readonly :class="CAMPO_FISSO" />
                <p v-if="form.errors.email" data-errore="email" class="text-[13px] text-destructive">{{ form.errors.email }}</p>
            </div>
            <div class="flex flex-col gap-1.5">
                <Label for="password" :class="ETICHETTA">{{ trans('auth.label.set_password.password') }}</Label>
                <Input
                    id="password"
                    v-model="form.password"
                    type="password"
                    name="password"
                    autocomplete="new-password"
                    autofocus
                    :placeholder="trans('auth.placeholder.set_password.password')"
                    :class="CAMPO"
                />
                <p :class="AIUTO">{{ trans('auth.hint.password_min') }}</p>
                <p v-if="form.errors.password" data-errore="password" class="text-[13px] text-destructive">{{ form.errors.password }}</p>
            </div>
            <div class="flex flex-col gap-1.5">
                <Label for="password_confirmation" :class="ETICHETTA">{{ trans('auth.label.set_password.password_confirmation') }}</Label>
                <Input
                    id="password_confirmation"
                    v-model="form.password_confirmation"
                    type="password"
                    name="password_confirmation"
                    autocomplete="new-password"
                    :placeholder="trans('auth.placeholder.set_password.password_confirmation')"
                    :class="CAMPO"
                />
                <p v-if="form.errors.password_confirmation" data-errore="password_confirmation" class="text-[13px] text-destructive">{{ form.errors.password_confirmation }}</p>
            </div>

            <button type="submit" data-azione="salva-password" :class="PULSANTE" :disabled="form.processing">
                <LoaderCircle v-if="form.processing" class="size-3.5 animate-spin" />
                {{ trans('auth.button.set_password') }}
            </button>
        </form>
    </AuthLayout>
</template>
