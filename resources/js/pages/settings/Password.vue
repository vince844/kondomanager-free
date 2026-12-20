<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { TransitionRoot } from '@headlessui/vue';
import { Head, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { trans } from 'laravel-vue-i18n';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import TelaioSecondoIlRuolo from '@/layouts/TelaioSecondoIlRuolo.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { type BreadcrumbItem } from '@/types';
import { ICONA, PULSANTE_SCURO } from '@/lib/finestre/pulsanti';
import { CAMPO } from '@/lib/moduli/campi';
import { Check } from 'lucide-vue-next';

interface Props {
    className?: string;
}

defineProps<Props>();

const breadcrumbItems: BreadcrumbItem[] = [
    {
        title: 'Password',
        href: '/settings/password',
    },
];

const passwordInput = ref<HTMLInputElement | null>(null);
const currentPasswordInput = ref<HTMLInputElement | null>(null);

const form = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
});

const lunghezzaOk = computed(() => form.password.length >= 10);
const confermaCoincide = computed(() => form.password.length > 0 && form.password === form.password_confirmation);

const passiSicurezza = [
    {
        numero: 1,
        titolo: 'Questa sessione resta aperta',
        testo: 'Continui a lavorare qui senza dover rifare l’accesso.',
    },
    {
        numero: 2,
        titolo: 'Gli altri dispositivi si disconnettono',
        testo: 'Le altre sessioni aperte e i token «ricordami» smettono di valere.',
    },
    {
        numero: 3,
        titolo: 'Ricevi un’email di avviso',
        testo: 'Così sai sempre quando la password del tuo account viene modificata.',
    },
];

const updatePassword = () => {
    form.put(route('password.update'), {
        preserveScroll: true,
        onSuccess: () => form.reset(),
        onError: (errors: Record<string, string>) => {
            if (errors.password) {
                form.reset('password', 'password_confirmation');
                if (passwordInput.value instanceof HTMLInputElement) {
                    passwordInput.value.focus();
                }
            }

            if (errors.current_password) {
                form.reset('current_password');
                if (currentPasswordInput.value instanceof HTMLInputElement) {
                    currentPasswordInput.value.focus();
                }
            }
        },
    });
};
</script>

<template>
    <TelaioSecondoIlRuolo :breadcrumbs="breadcrumbItems" sfondo="grigio">
        <Head :title="trans('settings.password.title')" />

        <SettingsLayout>
            <div class="grid gap-4 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)] lg:items-start">
                <section data-riquadro="password" class="min-w-0 rounded-xl border border-border bg-card">
                    <div class="border-b border-slate-100 px-[18px] py-3.5 dark:border-slate-800">
                        <h2 class="text-[15px] font-semibold text-foreground">
                            {{ trans('settings.password.heading') }}
                        </h2>
                        <p class="mt-0.5 text-[13px] text-muted-foreground">
                            {{ trans('settings.password.description') }}
                        </p>
                    </div>

                    <form @submit.prevent="updatePassword">
                        <div class="space-y-4 px-[18px] py-4">
                            <div class="grid gap-1.5">
                                <Label for="current_password" class="text-xs font-semibold text-foreground">{{ trans('settings.password.current_password') }}</Label>
                                <Input
                                    id="current_password"
                                    ref="currentPasswordInput"
                                    v-model="form.current_password"
                                    type="password"
                                    :class="CAMPO"
                                    autocomplete="current-password"
                                    :placeholder="trans('settings.password.current_password_placeholder')"
                                />
                                <InputError :message="form.errors.current_password" />
                            </div>

                            <div class="grid gap-1.5">
                                <Label for="password" class="text-xs font-semibold text-foreground">{{ trans('settings.password.new_password') }}</Label>
                                <Input
                                    id="password"
                                    ref="passwordInput"
                                    v-model="form.password"
                                    type="password"
                                    :class="CAMPO"
                                    autocomplete="new-password"
                                    :placeholder="trans('settings.password.new_password_placeholder')"
                                />
                                <div class="flex flex-wrap items-center gap-1.5 pt-0.5">
                                    <Badge
                                        variant="outline"
                                        class="rounded-md px-2 py-0.5 text-xs font-medium"
                                        :class="
                                            lunghezzaOk
                                                ? 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-900/60 dark:bg-emerald-950/30 dark:text-emerald-300'
                                                : 'border-border bg-muted/50 text-muted-foreground'
                                        "
                                    >
                                        {{ trans('auth.hint.password_min') }}
                                    </Badge>
                                    <Badge
                                        variant="outline"
                                        class="rounded-md px-2 py-0.5 text-xs font-medium"
                                        :class="
                                            confermaCoincide
                                                ? 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-900/60 dark:bg-emerald-950/30 dark:text-emerald-300'
                                                : 'border-border bg-muted/50 text-muted-foreground'
                                        "
                                    >
                                        Conferma coincidente
                                    </Badge>
                                </div>
                                <InputError :message="form.errors.password" />
                            </div>

                            <div class="grid gap-1.5">
                                <Label for="password_confirmation" class="text-xs font-semibold text-foreground">{{ trans('settings.password.confirm_password') }}</Label>
                                <Input
                                    id="password_confirmation"
                                    v-model="form.password_confirmation"
                                    type="password"
                                    :class="CAMPO"
                                    autocomplete="new-password"
                                    :placeholder="trans('settings.password.confirm_password_placeholder')"
                                />
                                <InputError :message="form.errors.password_confirmation" />
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 px-[18px] py-2.5 dark:border-slate-800">
                            <div class="flex items-center gap-3">
                                <span v-if="!form.recentlySuccessful" class="text-xs text-muted-foreground">
                                    Quando cambia ti avvisiamo per email.
                                </span>
                                <TransitionRoot
                                    :show="form.recentlySuccessful"
                                    enter="transition ease-in-out"
                                    enter-from="opacity-0"
                                    leave="transition ease-in-out"
                                    leave-to="opacity-0"
                                >
                                    <p class="text-xs font-medium text-emerald-700 dark:text-emerald-300">
                                        {{ trans('settings.password.saved') }}
                                    </p>
                                </TransitionRoot>
                            </div>

                            <button type="submit" data-azione="salva-password" :class="PULSANTE_SCURO" :disabled="form.processing">
                                <Check :class="ICONA" aria-hidden="true" />
                                <span>{{ trans('settings.password.save') }}</span>
                            </button>
                        </div>
                    </form>
                </section>

                <section data-riquadro="info-password" class="min-w-0 rounded-xl border border-border bg-card">
                    <div class="border-b border-slate-100 px-[18px] py-3.5 dark:border-slate-800">
                        <h2 class="text-[15px] font-semibold text-foreground">
                            Cosa succede quando la cambi
                        </h2>
                        <p class="mt-0.5 text-[13px] text-muted-foreground">
                            Protezione automatica della sessione dello studio.
                        </p>
                    </div>

                    <div class="px-[18px] py-3.5">
                        <div class="flex flex-col">
                            <div
                                v-for="passo in passiSicurezza"
                                :key="passo.numero"
                                class="flex items-start gap-3 py-2.5 first:pt-0 last:pb-0"
                            >
                                <span
                                    aria-hidden="true"
                                    class="flex size-6 shrink-0 items-center justify-center rounded-full border-2 border-border text-xs font-bold text-muted-foreground tabular-nums"
                                >
                                    {{ passo.numero }}
                                </span>
                                <div class="min-w-0">
                                    <p class="text-[13.5px] font-semibold text-foreground">
                                        {{ passo.titolo }}
                                    </p>
                                    <p class="mt-0.5 text-[13px] text-muted-foreground">
                                        {{ passo.testo }}
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>
            </div>
        </SettingsLayout>
    </TelaioSecondoIlRuolo>
</template>
