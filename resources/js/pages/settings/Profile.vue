<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { TransitionRoot } from '@headlessui/vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { trans } from 'laravel-vue-i18n';
import DeleteUser from '@/components/DeleteUser.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Permission } from '@/enums/Permission';
import TelaioSecondoIlRuolo from '@/layouts/TelaioSecondoIlRuolo.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { campiDellaTrappola, type CampoTrappola as Trappola } from '@/lib/accesso/campoTrappola';
import { etichettaRuolo } from '@/lib/settings/profilo';
import { type BreadcrumbItem, type SharedData, type User } from '@/types';
import { ICONA, PULSANTE_SCURO } from '@/lib/finestre/pulsanti';
import { CAMPO } from '@/lib/moduli/campi';
import { Check } from 'lucide-vue-next';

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
        title: 'Profilo',
        href: '/settings/profile',
    },
];

type UtenteConRuoli = User & {
    roles?: string[];
    permissions?: string[];
};

const page = usePage<SharedData>();
const user = page.props.auth.user as UtenteConRuoli;

const form = useForm({
    name: user.name,
    email: user.email,
    current_password: '',
});

// Coda 261: cambiare l'email chiede la password attuale, nello stesso modulo; il solo nome no.
// Il server la chiede alla stessa condizione (`ProfileUpdateRequest`).
const emailCambiata = computed(() => form.email !== user.email);

const ruoli = computed(() => user.roles ?? []);
const permessi = computed(() => user.permissions ?? []);

const ruoloPrincipale = computed(() => {
    if (ruoli.value.length === 0) {
        return 'Utente';
    }
    return ruoli.value.map(etichettaRuolo).join(', ');
});

const ambitoPannello = computed(() => {
    if (ruoli.value.includes('amministratore')) {
        return 'Accesso completo';
    }
    if (ruoli.value.includes('collaboratore') || permessi.value.includes(Permission.ACCESS_ADMIN_PANEL)) {
        return 'Secondo permessi assegnati';
    }
    return 'Area personale';
});

const puoGestireImpostazioniStudio = computed(() =>
    permessi.value.includes(Permission.MANAGE_GENERAL_SETTINGS),
);

const urlImpostazioni = computed(() => route('impostazioni'));
const urlDuePassaggi = computed(() => route('two-factor.show'));
const urlVerificaEmail = computed(() => route('verification.send'));

const submit = () => {
    form.patch(route('profile.update'), {
        preserveScroll: true,
        onFinish: () => form.reset('current_password'),
    });
};
</script>

<template>
    <TelaioSecondoIlRuolo :breadcrumbs="breadcrumbs" sfondo="grigio">
        <Head :title="trans('settings.profile.title')" />

        <SettingsLayout>
            <div class="grid gap-4 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)] lg:items-start">
                <!-- Colonna sinistra: dati di accesso + ruolo nello studio -->
                <div class="flex min-w-0 flex-col gap-4">
                    <section data-riquadro="dati-accesso" class="min-w-0 rounded-xl border border-border bg-card">
                        <div class="flex items-start justify-between gap-3 border-b border-slate-100 px-[18px] py-3.5 dark:border-slate-800">
                            <div class="min-w-0">
                                <h2 class="text-[15px] font-semibold text-foreground">
                                    {{ trans('settings.profile.heading') }}
                                </h2>
                                <p class="mt-0.5 text-[13px] text-muted-foreground">
                                    {{ trans('settings.profile.description') }}
                                </p>
                            </div>

                            <Badge
                                v-if="user.email_verified_at"
                                variant="outline"
                                class="shrink-0 rounded-md border-emerald-200 bg-emerald-50 px-2 py-0.5 text-xs font-medium whitespace-nowrap text-emerald-700 dark:border-emerald-900/60 dark:bg-emerald-950/30 dark:text-emerald-300"
                            >
                                Email verificata
                            </Badge>
                            <Badge
                                v-else-if="mustVerifyEmail"
                                variant="outline"
                                class="shrink-0 rounded-md border-amber-200 bg-amber-50 px-2 py-0.5 text-xs font-medium whitespace-nowrap text-amber-800 dark:border-amber-900/60 dark:bg-amber-950/30 dark:text-amber-300"
                            >
                                Da verificare
                            </Badge>
                        </div>

                        <form @submit.prevent="submit">
                            <div class="space-y-4 px-[18px] py-4">
                                <div class="grid gap-1.5">
                                    <Label for="name" class="text-xs font-semibold text-foreground">{{ trans('settings.profile.name') }}</Label>
                                    <Input
                                        id="name"
                                        :class="CAMPO"
                                        v-model="form.name"
                                        required
                                        autocomplete="name"
                                        :placeholder="trans('settings.profile.name_placeholder')"
                                    />
                                    <InputError :message="form.errors.name" />
                                </div>

                                <div class="grid gap-1.5">
                                    <Label for="email" class="text-xs font-semibold text-foreground">{{ trans('settings.profile.email') }}</Label>
                                    <Input
                                        id="email"
                                        type="email"
                                        :class="CAMPO"
                                        v-model="form.email"
                                        required
                                        autocomplete="username"
                                        :placeholder="trans('settings.profile.email_placeholder')"
                                    />
                                    <InputError :message="form.errors.email" />
                                </div>

                                <div
                                    v-if="emailCambiata"
                                    class="grid gap-1.5 rounded-[10px] border border-amber-200 bg-amber-50/80 p-3.5 dark:border-amber-900/60 dark:bg-amber-950/25"
                                >
                                    <Label for="current_password" class="text-xs font-semibold text-foreground">{{ trans('settings.profile.current_password') }}</Label>
                                    <Input
                                        id="current_password"
                                        type="password"
                                        :class="CAMPO"
                                        v-model="form.current_password"
                                        autocomplete="current-password"
                                        :placeholder="trans('settings.profile.current_password_placeholder')"
                                    />
                                    <p class="text-xs text-amber-900 dark:text-amber-200">
                                        {{ trans('settings.profile.current_password_hint') }}
                                    </p>
                                    <InputError :message="form.errors.current_password" />
                                </div>

                                <div
                                    v-if="mustVerifyEmail && !user.email_verified_at"
                                    class="rounded-[10px] border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-[13px] text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/30 dark:text-amber-200"
                                >
                                    <p>
                                        {{ trans('settings.profile.email_unverified') }}.
                                        <Link
                                            :href="urlVerificaEmail"
                                            method="post"
                                            :data="campiDellaTrappola(trappola)"
                                            as="button"
                                            class="ml-1 cursor-pointer font-medium text-foreground underline underline-offset-4 transition-opacity hover:opacity-80"
                                        >
                                            {{ trans('settings.profile.resend_verification') }}
                                        </Link>
                                    </p>
                                    <InputError class="mt-1.5" :message="page.props.errors?.modulo" />

                                    <div
                                        v-if="status === 'verification-link-sent'"
                                        class="mt-1.5 text-xs font-semibold text-emerald-700 dark:text-emerald-300"
                                    >
                                        {{ trans('settings.profile.verification_sent') }}
                                    </div>
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 px-[18px] py-2.5 dark:border-slate-800">
                                <div class="flex items-center gap-3">
                                    <span v-if="!form.recentlySuccessful" class="text-xs text-muted-foreground">
                                        {{ emailCambiata ? trans('settings.profile.current_password_hint') : 'Se cambi solo il nome, la password non serve.' }}
                                    </span>
                                    <TransitionRoot
                                        :show="form.recentlySuccessful"
                                        enter="transition ease-in-out"
                                        enter-from="opacity-0"
                                        leave="transition ease-in-out"
                                        leave-to="opacity-0"
                                    >
                                        <p class="text-xs font-medium text-emerald-700 dark:text-emerald-300">
                                            {{ trans('settings.profile.saved') }}
                                        </p>
                                    </TransitionRoot>
                                </div>

                                <button type="submit" data-azione="salva-profilo" :class="PULSANTE_SCURO" :disabled="form.processing">
                                    <Check :class="ICONA" aria-hidden="true" />
                                    <span>{{ trans('settings.profile.save') }}</span>
                                </button>
                            </div>
                        </form>
                    </section>

                    <section data-riquadro="ruolo-studio" class="min-w-0 rounded-xl border border-border bg-card">
                        <div class="border-b border-slate-100 px-[18px] py-3.5 dark:border-slate-800">
                            <h2 class="text-[15px] font-semibold text-foreground">
                                Ruolo e accesso nello studio
                            </h2>
                            <p class="mt-0.5 text-[13px] text-muted-foreground">
                                Che cosa identifica il tuo account nel gestionale.
                            </p>
                        </div>

                        <div class="px-[18px] py-3.5">
                            <div data-fatti class="grid grid-cols-1 gap-y-3 sm:grid-cols-3 sm:gap-y-0">
                                <div class="min-w-0 sm:py-0.5 sm:pr-4">
                                    <div class="text-xs text-muted-foreground">Ruolo assegnato</div>
                                    <div class="mt-[3px] text-sm font-semibold text-foreground">
                                        {{ ruoloPrincipale }}
                                    </div>
                                </div>

                                <div class="min-w-0 sm:border-l sm:border-slate-100 sm:px-4 sm:py-0.5 dark:sm:border-slate-800">
                                    <div class="text-xs text-muted-foreground">Pannello studio</div>
                                    <div class="mt-[3px] text-sm font-semibold text-foreground">
                                        {{ ambitoPannello }}
                                    </div>
                                </div>

                                <div class="min-w-0 sm:border-l sm:border-slate-100 sm:pl-4 sm:py-0.5 dark:sm:border-slate-800">
                                    <div class="text-xs text-muted-foreground">Indirizzo email</div>
                                    <div class="mt-[3px] text-sm font-semibold text-foreground">
                                        {{ user.email_verified_at ? 'Verificato' : 'In attesa di verifica' }}
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 px-[18px] py-2.5 dark:border-slate-800">
                            <span class="text-xs text-muted-foreground">
                                {{
                                    puoGestireImpostazioniStudio
                                        ? 'Ruoli e permessi dei collaboratori si gestiscono dalle impostazioni dello studio.'
                                        : 'I permessi del tuo account sono configurati dall’amministratore dello studio.'
                                }}
                            </span>
                            <Link
                                v-if="puoGestireImpostazioniStudio"
                                :href="urlImpostazioni"
                                class="inline-flex h-[30px] items-center justify-center rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-2.5 text-xs font-medium whitespace-nowrap text-slate-700 shadow-2xs transition-colors hover:bg-muted/60 dark:text-slate-200"
                            >
                                Impostazioni studio
                            </Link>
                        </div>
                    </section>
                </div>

                <!-- Colonna destra: sicurezza in sintesi + elimina account -->
                <div class="flex min-w-0 flex-col gap-4">
                    <section data-riquadro="sicurezza" class="min-w-0 rounded-xl border border-border bg-card">
                        <div class="border-b border-slate-100 px-[18px] py-3.5 dark:border-slate-800">
                            <h2 class="text-[15px] font-semibold text-foreground">
                                La sicurezza
                            </h2>
                            <p class="mt-0.5 text-[13px] text-muted-foreground">
                                Come è protetto il tuo accesso.
                            </p>
                        </div>

                        <div class="divide-y divide-slate-100 dark:divide-slate-800">
                            <div class="px-[18px] py-3">
                                <div class="text-[13.5px] font-semibold text-foreground">
                                    Verifica in due passaggi
                                </div>
                                <p class="mt-0.5 text-xs text-muted-foreground">
                                    Codice a 6 cifre dall’app oltre alla password. L’apertura richiede la conferma recente della password.
                                </p>
                            </div>
                            <div class="px-[18px] py-3">
                                <div class="text-[13.5px] font-semibold text-foreground">
                                    Password di accesso
                                </div>
                                <p class="mt-0.5 text-xs text-muted-foreground">
                                    Minimo 10 caratteri. Alla modifica disconnette gli altri dispositivi e invia un’email di avviso.
                                </p>
                            </div>
                        </div>

                        <div class="flex items-center justify-end gap-2 border-t border-slate-100 px-[18px] py-2.5 dark:border-slate-800">
                            <Link
                                :href="urlDuePassaggi"
                                data-azione="apri-due-passaggi"
                                class="inline-flex h-[30px] items-center justify-center rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-2.5 text-xs font-medium whitespace-nowrap text-slate-700 shadow-2xs transition-colors hover:bg-muted/60 dark:text-slate-200"
                            >
                                Gestisci verifica 2FA
                            </Link>
                        </div>
                    </section>

                    <DeleteUser />
                </div>
            </div>
        </SettingsLayout>
    </TelaioSecondoIlRuolo>
</template>
