<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import CampoTrappola from '@/components/accesso/CampoTrappola.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { trans } from 'laravel-vue-i18n';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { LoaderCircle } from 'lucide-vue-next';
import { campiDellaTrappola, type CampoTrappola as Trappola } from '@/lib/accesso/campoTrappola';
import { AVVISO_FATTO, CAMPO, COLLEGAMENTO, ETICHETTA, PULSANTE } from '@/lib/accesso/stile';

// Il campo trappola (Coda 944): i suoi due campi vanno nel modulo, il server ferma l'invio senza.
const props = defineProps<{
    status?: string;
    trappola?: Trappola | null;
}>();

const form = useForm({
    email: '',
    ...campiDellaTrappola(props.trappola),
});

const submit = () => {
    form.post(route('password.email'));
};
</script>

<template>
    <Head :title="trans('auth.header.forgot_password.head')" />

    <AuthLayout :title="trans('auth.header.forgot_password.title')" :description="trans('auth.header.forgot_password.description')">
        <div v-if="status" data-avviso="stato" class="mb-3.5" :class="AVVISO_FATTO">{{ status }}</div>

        <form class="relative flex flex-col gap-3.5" @submit.prevent="submit">
            <CampoTrappola v-if="trappola" v-model="form[trappola.nome]" :nome="trappola.nome" />
            <div class="flex flex-col gap-1.5">
                <Label for="email" :class="ETICHETTA">{{ trans('auth.label.login.email') }}</Label>
                <Input
                    id="email"
                    v-model="form.email"
                    type="email"
                    name="email"
                    autocomplete="off"
                    autofocus
                    :placeholder="trans('auth.placeholder.login.email')"
                    :class="CAMPO"
                />
                <p v-if="form.errors.email" data-errore="email" class="text-[13px] text-destructive">{{ form.errors.email }}</p>
                <p v-if="form.errors.modulo" data-errore="modulo" class="text-[13px] text-destructive">{{ form.errors.modulo }}</p>
            </div>

            <button type="submit" data-azione="invia-link" :class="PULSANTE" :disabled="form.processing">
                <LoaderCircle v-if="form.processing" class="size-3.5 animate-spin" />
                {{ trans('auth.button.forgot_password') }}
            </button>
        </form>

        <template #piede>
            <span>{{ trans('auth.link.or_back_to_login') }}</span>
            <Link :href="route('login')" data-azione="torna-accesso" :class="COLLEGAMENTO">{{ trans('auth.link.back_to_login') }}</Link>
        </template>
    </AuthLayout>
</template>
