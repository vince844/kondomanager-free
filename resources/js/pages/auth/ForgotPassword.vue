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
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { campiDellaTrappola, type CampoTrappola as Trappola } from '@/lib/accesso/campoTrappola';
import { trans } from 'laravel-vue-i18n';
import { Head, useForm } from '@inertiajs/vue3';
import { LoaderCircle } from 'lucide-vue-next';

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

    <AuthLayout 
        :title="trans('auth.header.forgot_password.title')" 
        :description="trans('auth.header.forgot_password.description')"
    >
       
        <div v-if="status" class="mb-4 text-center text-sm font-medium text-green-600">
            {{ status }}
        </div>

        <div class="space-y-6">
            <form @submit.prevent="submit" class="relative">
                <CampoTrappola v-if="trappola" v-model="form[trappola.nome]" :nome="trappola.nome" />
                <div class="grid gap-2">
                    <Label for="email">{{ trans('auth.label.login.email') }}</Label>
                    <Input 
                        id="email" 
                        type="email" 
                        name="email" 
                        autocomplete="off" 
                        v-model="form.email" 
                        autofocus 
                        :placeholder="trans('auth.placeholder.login.email')"
                    />
                    <InputError :message="form.errors.email" />
                    <InputError :message="form.errors.modulo" />
                </div>

                <div class="my-6 flex items-center justify-start">
                    <Button class="w-full" :disabled="form.processing">
                        <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" />
                        {{ trans('auth.button.forgot_password') }}
                    </Button>
                </div>
            </form>

            <div class="space-x-1 text-center text-sm text-muted-foreground">
                <span>{{ trans('auth.link.or_back_to_login') }}</span>
                <TextLink :href="route('login')">{{ trans('auth.link.back_to_login') }}</TextLink>
            </div>
        </div>

    </AuthLayout>
</template>
