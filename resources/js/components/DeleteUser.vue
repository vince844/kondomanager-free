<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, ref } from 'vue';
import { useForm, usePage } from '@inertiajs/vue3';
import { ShieldAlert, Trash2, X } from 'lucide-vue-next';
import { trans } from 'laravel-vue-i18n';
import InputError from '@/components/InputError.vue';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { ICONA, PULSANTE_CHIARO, PULSANTE_ROSSO } from '@/lib/finestre/pulsanti';
import { CAMPO } from '@/lib/moduli/campi';

const page = usePage();
const aperta = ref(false);
const passwordInput = ref<HTMLInputElement | null>(null);

const eAmministratore = computed(() => {
    const auth = (page.props as { auth?: { user?: { roles?: string[] } } }).auth;
    return (auth?.user?.roles ?? []).includes('amministratore');
});

const form = useForm({
    password: '',
});

const deleteUser = (e: Event) => {
    e.preventDefault();

    form.delete(route('profile.destroy'), {
        preserveScroll: true,
        onSuccess: () => closeModal(),
        onError: () => passwordInput.value?.focus(),
        onFinish: () => form.reset(),
    });
};

const closeModal = () => {
    aperta.value = false;
    form.clearErrors();
    form.reset();
};

const onOpenChange = (valore: boolean) => {
    aperta.value = valore;
    if (!valore) {
        form.clearErrors();
        form.reset();
    }
};
</script>

<template>
    <section data-riquadro="elimina-account" class="min-w-0 rounded-xl border border-border bg-card">
        <div class="border-b border-slate-100 px-[18px] py-3.5 dark:border-slate-800">
            <h2 class="text-[15px] font-semibold text-foreground">
                {{ trans('settings.delete_user.title') }}
            </h2>
            <p class="mt-0.5 text-[13px] text-muted-foreground">
                {{ trans('settings.delete_user.description') }}
            </p>
        </div>

        <div class="space-y-3 px-[18px] py-3.5 text-[13px] text-slate-700 dark:text-slate-300">
            <p>{{ trans('settings.delete_user.warning_description') }}</p>

            <div
                v-if="eAmministratore"
                class="flex items-start gap-2.5 rounded-[10px] border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-[13px] text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/30 dark:text-amber-200"
            >
                <ShieldAlert class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                <p>
                    Se sei l'unico amministratore attivo dell'installazione, l'eliminazione viene bloccata per non lasciare lo studio senza accesso.
                </p>
            </div>
        </div>

        <div class="flex items-center justify-between gap-2 border-t border-slate-100 px-[18px] py-2.5 dark:border-slate-800">
            <Dialog :open="aperta" @update:open="onOpenChange">
                <DialogTrigger as-child>
                    <button
                        type="button"
                        data-azione="elimina-account"
                        class="inline-flex min-h-8 cursor-pointer items-center rounded-lg border border-destructive/40 px-3 text-[13px] font-medium whitespace-nowrap text-destructive transition-colors hover:bg-destructive/10"
                    >
                        {{ trans('settings.delete_user.button') }}
                    </button>
                </DialogTrigger>
                <DialogContent
                    data-finestra="elimina-account"
                    class="top-[8vh] flex max-h-[85vh] translate-y-0 flex-col gap-0 overflow-hidden p-0 sm:max-w-[480px]"
                >
                    <DialogHeader class="border-b border-slate-100 px-5 pt-4 pr-12 pb-3 text-left dark:border-slate-800">
                        <DialogTitle>
                            {{ trans('settings.delete_user.confirm_title') }}
                        </DialogTitle>
                        <DialogDescription class="text-[13px] text-muted-foreground">
                            {{ trans('settings.delete_user.confirm_description') }}
                        </DialogDescription>
                    </DialogHeader>

                    <form class="flex min-h-0 flex-1 flex-col" @submit="deleteUser">
                        <div class="min-h-0 flex-1 overflow-y-auto px-5 py-4">
                            <div class="grid gap-2">
                                <Label for="password">{{ trans('settings.delete_user.password') }}</Label>
                                <Input
                                    id="password"
                                    ref="passwordInput"
                                    v-model="form.password"
                                :class="CAMPO"
                                    type="password"
                                    name="password"
                                    autocomplete="current-password"
                                    :placeholder="trans('settings.delete_user.password_placeholder')"
                                />
                                <InputError :message="form.errors.password" />
                            </div>
                        </div>

                        <div
                            data-riepilogo
                            class="flex flex-wrap items-center justify-between gap-3 border-t border-border bg-slate-50/70 px-5 py-3 dark:bg-slate-900/60"
                        >
                            <p class="min-w-0 flex-1 basis-full text-xs text-muted-foreground sm:basis-0">
                                La sessione viene chiusa immediatamente.
                            </p>
                            <div class="flex items-center justify-end gap-2">
                                <button type="submit" :class="PULSANTE_ROSSO" :disabled="form.processing">
                                    <Trash2 :class="ICONA" aria-hidden="true" />
                                    <span>{{ trans('settings.delete_user.button') }}</span>
                                </button>
                                <DialogClose as-child>
                                    <button type="button" :class="PULSANTE_CHIARO" @click="closeModal">
                                        <X :class="ICONA" aria-hidden="true" />
                                        <span>{{ trans('settings.delete_user.cancel') }}</span>
                                    </button>
                                </DialogClose>
                            </div>
                        </div>
                    </form>
                </DialogContent>
            </Dialog>
        </div>
    </section>
</template>
