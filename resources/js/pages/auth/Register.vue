<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import CampoTrappola from '@/components/accesso/CampoTrappola.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthBase from '@/layouts/AuthLayout.vue';
import { trans } from 'laravel-vue-i18n';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { LoaderCircle } from 'lucide-vue-next';
import { campiDellaTrappola, type CampoTrappola as Trappola } from '@/lib/accesso/campoTrappola';
import { AIUTO, CAMPO, COLLEGAMENTO, ETICHETTA, PULSANTE } from '@/lib/accesso/stile';

// Il campo trappola (Coda 944): i suoi due campi vanno nel modulo, il server ferma l'invio senza.
const props = defineProps<{ trappola?: Trappola | null }>();

const form = useForm({
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
    ...campiDellaTrappola(props.trappola),
});

const submit = () => {
    form.post(route('register'), {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
};
</script>

<template>
    <Head :title="trans('auth.header.register.head')" />

    <AuthBase :title="trans('auth.header.register.title')" :description="trans('auth.header.register.description')">
        <form class="relative flex flex-col gap-3.5" @submit.prevent="submit">
            <CampoTrappola v-if="trappola" v-model="form[trappola.nome]" :nome="trappola.nome" />
            <p v-if="form.errors.modulo" data-errore="modulo" class="text-[13px] text-destructive">{{ form.errors.modulo }}</p>
            <div class="flex flex-col gap-1.5">
                <Label for="name" :class="ETICHETTA">{{ trans('auth.label.register.name') }}</Label>
                <Input
                    id="name"
                    v-model="form.name"
                    type="text"
                    required
                    autofocus
                    autocomplete="name"
                    :placeholder="trans('auth.placeholder.register.name')"
                    :class="CAMPO"
                />
                <p v-if="form.errors.name" data-errore="name" class="text-[13px] text-destructive">{{ form.errors.name }}</p>
            </div>
            <div class="flex flex-col gap-1.5">
                <Label for="email" :class="ETICHETTA">{{ trans('auth.label.register.email') }}</Label>
                <Input
                    id="email"
                    v-model="form.email"
                    type="email"
                    required
                    autocomplete="email"
                    :placeholder="trans('auth.placeholder.register.email')"
                    :class="CAMPO"
                />
                <p v-if="form.errors.email" data-errore="email" class="text-[13px] text-destructive">{{ form.errors.email }}</p>
            </div>
            <div class="flex flex-col gap-1.5">
                <Label for="password" :class="ETICHETTA">{{ trans('auth.label.register.password') }}</Label>
                <Input
                    id="password"
                    v-model="form.password"
                    type="password"
                    required
                    autocomplete="new-password"
                    :placeholder="trans('auth.placeholder.register.password')"
                    :class="CAMPO"
                />
                <p :class="AIUTO">{{ trans('auth.hint.password_min') }}</p>
                <p v-if="form.errors.password" data-errore="password" class="text-[13px] text-destructive">{{ form.errors.password }}</p>
            </div>
            <div class="flex flex-col gap-1.5">
                <Label for="password_confirmation" :class="ETICHETTA">{{ trans('auth.label.register.password_confirmation') }}</Label>
                <Input
                    id="password_confirmation"
                    v-model="form.password_confirmation"
                    type="password"
                    required
                    autocomplete="new-password"
                    :placeholder="trans('auth.placeholder.register.password_confirmation')"
                    :class="CAMPO"
                />
                <p v-if="form.errors.password_confirmation" data-errore="password_confirmation" class="text-[13px] text-destructive">{{ form.errors.password_confirmation }}</p>
            </div>

            <button type="submit" data-azione="crea-account" :class="PULSANTE" :disabled="form.processing">
                <LoaderCircle v-if="form.processing" class="size-3.5 animate-spin" />
                {{ trans('auth.button.register') }}
            </button>
        </form>

        <template #piede>
            <span>{{ trans('auth.link.have_account') }}</span>
            <Link :href="route('login')" data-azione="accedi" :class="COLLEGAMENTO">{{ trans('auth.link.login') }}</Link>
        </template>
    </AuthBase>
</template>
