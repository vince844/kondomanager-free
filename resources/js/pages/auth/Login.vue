<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthBase from '@/layouts/AuthLayout.vue';
import { trans } from 'laravel-vue-i18n';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { LoaderCircle } from 'lucide-vue-next';
import { onMounted } from 'vue';
import { cancellaIlLavoroSenzaRete } from '@/lib/senzaRete/uscita';
import { AVVISO_ATTENZIONE, AVVISO_FATTO, CAMPO, COLLEGAMENTO, ETICHETTA, PULSANTE } from '@/lib/accesso/stile';

defineProps<{
    status?: string;
    avviso?: string;
    canResetPassword: boolean;
}>();

const form = useForm({
    email: '',
    password: '',
    remember: false,
});

// Alla pagina di accesso le copie della sala e il suo stato tenuti nel browser si cancellano: chi entra dopo non li trova. I gesti in coda restano a chi li
// ha segnati, e partono quando rientra lui (la sessione scaduta, «Rientra»).
onMounted(() => { void cancellaIlLavoroSenzaRete({ ancheLaCoda: false }); });

const submit = () => {
    form.post(route('login'), {
        onFinish: () => form.reset('password'),
    });
};
</script>

<template>
    <Head :title="trans('auth.header.login.head')" />

    <AuthBase :title="trans('auth.header.login.title')" :description="trans('auth.header.login.description')">
        <div v-if="status" data-avviso="stato" class="mb-3.5" :class="AVVISO_FATTO">{{ status }}</div>
        <div v-if="avviso" data-avviso="attenzione" class="mb-3.5" :class="AVVISO_ATTENZIONE">{{ avviso }}</div>

        <form class="flex flex-col gap-3.5" @submit.prevent="submit">
            <div class="flex flex-col gap-1.5">
                <Label for="email" :class="ETICHETTA">{{ trans('auth.label.login.email') }}</Label>
                <Input
                    id="email"
                    v-model="form.email"
                    type="email"
                    required
                    autofocus
                    autocomplete="email"
                    :placeholder="trans('auth.placeholder.login.email')"
                    :class="CAMPO"
                />
                <p v-if="form.errors.email" data-errore="email" class="text-[13px] text-destructive">{{ form.errors.email }}</p>
            </div>

            <div class="flex flex-col gap-1.5">
                <div class="flex items-center justify-between gap-2">
                    <Label for="password" :class="ETICHETTA">{{ trans('auth.label.login.password') }}</Label>
                    <Link v-if="canResetPassword" :href="route('password.request')" data-azione="password-dimenticata" class="text-xs" :class="COLLEGAMENTO">
                        {{ trans('auth.link.forgot_password') }}
                    </Link>
                </div>
                <Input
                    id="password"
                    v-model="form.password"
                    type="password"
                    required
                    autocomplete="current-password"
                    :placeholder="trans('auth.placeholder.login.password')"
                    :class="CAMPO"
                />
                <p v-if="form.errors.password" data-errore="password" class="text-[13px] text-destructive">{{ form.errors.password }}</p>
            </div>

            <Label for="remember" class="flex w-fit cursor-pointer items-center gap-2 text-[13px] font-normal text-foreground">
                <Checkbox id="remember" v-model="form.remember" />
                <span>{{ trans('auth.label.login.remember') }}</span>
            </Label>

            <button type="submit" data-azione="accedi" :class="PULSANTE" :disabled="form.processing">
                <LoaderCircle v-if="form.processing" class="size-3.5 animate-spin" />
                {{ trans('auth.button.login') }}
            </button>
        </form>

        <template v-if="$page.props.can_register" #piede>
            <span>{{ trans('auth.link.no_account') }}</span>
            <Link :href="route('register')" data-azione="registrati" :class="COLLEGAMENTO">{{ trans('auth.link.register') }}</Link>
        </template>
    </AuthBase>
</template>
