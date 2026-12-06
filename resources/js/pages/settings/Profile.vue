<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">

import { TransitionRoot } from '@headlessui/vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import DeleteUser from '@/components/DeleteUser.vue';
import HeadingSmall from '@/components/HeadingSmall.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { trans } from 'laravel-vue-i18n';
import { campiDellaTrappola, type CampoTrappola as Trappola } from '@/lib/accesso/campoTrappola';
import { type BreadcrumbItem, type SharedData, type User } from '@/types';

interface Props {
    mustVerifyEmail: boolean;
    status?: string;
    className?: string;
    // Il campo trappola (Coda 944): il collegamento «Clicca qui per ricevere una nuova email di verifica» manda i suoi due campi, il server ferma l'invio senza.
    trappola?: Trappola | null;
}

defineProps<Props>();

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Impostazioni profilo',
        href: '/settings/profile',
    },
];

const page = usePage<SharedData>();
const user = page.props.auth.user as User;

const form = useForm({
    name: user.name,
    email: user.email,
    current_password: '',
});

// Coda 261: cambiare l'email chiede la password attuale, nello stesso modulo; il solo nome no.
// Il server la chiede alla stessa condizione (`ProfileUpdateRequest`).
const emailCambiata = computed(() => form.email !== user.email);

const submit = () => {
    form.patch(route('profile.update'), {
        preserveScroll: true,
        onFinish: () => form.reset('current_password'),
    });
};
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbs">
        <Head :title="trans('settings.profile.title')" />

        <SettingsLayout>
            <div class="flex flex-col space-y-6 mb-5">
                <HeadingSmall :title="trans('settings.profile.heading')" :description="trans('settings.profile.description')" />

                <form @submit.prevent="submit" class="space-y-6">
                    <div class="grid gap-2">
                        <Label for="name">{{ trans('settings.profile.name') }}</Label>
                        <Input
                            id="name"
                            class="mt-1 block w-full"
                            v-model="form.name"
                            required
                            autocomplete="name"
                            :placeholder="trans('settings.profile.name_placeholder')"
                        />
                        <InputError class="mt-2" :message="form.errors.name" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="email">{{ trans('settings.profile.email') }}</Label>
                        <Input
                            id="email"
                            type="email"
                            class="mt-1 block w-full"
                            v-model="form.email"
                            required
                            autocomplete="username"
                            :placeholder="trans('settings.profile.email_placeholder')"
                        />
                        <InputError class="mt-2" :message="form.errors.email" />
                    </div>

                    <div v-if="emailCambiata" class="grid gap-2">
                        <Label for="current_password">{{ trans('settings.profile.current_password') }}</Label>
                        <Input
                            id="current_password"
                            type="password"
                            class="mt-1 block w-full"
                            v-model="form.current_password"
                            autocomplete="current-password"
                            :placeholder="trans('settings.profile.current_password_placeholder')"
                        />
                        <p class="text-xs text-muted-foreground">{{ trans('settings.profile.current_password_hint') }}</p>
                        <InputError class="mt-2" :message="form.errors.current_password" />
                    </div>

                    <div v-if="mustVerifyEmail && !user.email_verified_at">
                        <p class="-mt-4 text-sm text-muted-foreground">
                            {{ trans('settings.profile.email_unverified') }}
                            <Link
                                :href="route('verification.send')"
                                method="post"
                                :data="campiDellaTrappola(trappola)"
                                as="button"
                                class="hover:decoration-current! text-foreground underline decoration-neutral-300 underline-offset-4 transition-colors duration-300 ease-out dark:decoration-neutral-500"
                            >
                                {{ trans('settings.profile.resend_verification') }}
                            </Link>
                        </p>
                        <InputError class="mt-2" :message="page.props.errors?.modulo" />

                        <div v-if="status === 'verification-link-sent'" class="mt-2 text-sm font-medium text-green-600">
                            {{ trans('settings.profile.verification_sent') }}
                        </div>
                    </div>

                    <div class="flex items-center gap-4">
                        <Button :disabled="form.processing">{{ trans('settings.profile.save') }}</Button>

                        <TransitionRoot
                            :show="form.recentlySuccessful"
                            enter="transition ease-in-out"
                            enter-from="opacity-0"
                            leave="transition ease-in-out"
                            leave-to="opacity-0"
                        >
                            <p class="text-sm text-neutral-600">{{ trans('settings.profile.saved') }}</p>
                        </TransitionRoot>
                    </div>
                </form>
            </div>

            <DeleteUser />
        </SettingsLayout>
    </AppLayout>
</template>
