<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, ref } from 'vue';
import { trans } from 'laravel-vue-i18n';
import { cambiaLaPassword } from '@/lib/portale/profilo';

defineOptions({
    name: 'LaPassword',
});

const props = defineProps<{
    passwordUrl: string;
    minimo: number;
}>();

const attuale = ref('');
const nuova = ref('');
const ripeti = ref('');
const inCorso = ref(false);
const cambiata = ref(false);
const errori = ref<Record<string, string>>({});

const puoCambiare = computed(
    () => !inCorso.value && attuale.value !== '' && nuova.value !== '' && ripeti.value !== '',
);

function onModifica(): void {
    cambiata.value = false;
}

function invia(): void {
    if (!puoCambiare.value) {
        return;
    }

    inCorso.value = true;
    cambiata.value = false;
    errori.value = {};

    cambiaLaPassword(
        props.passwordUrl,
        {
            current_password: attuale.value,
            password: nuova.value,
            password_confirmation: ripeti.value,
        },
        {
            onSuccess: () => {
                attuale.value = '';
                nuova.value = '';
                ripeti.value = '';
                errori.value = {};
                cambiata.value = true;
            },
            onError: (err) => {
                errori.value = { ...(err as Record<string, string>) };
            },
            onFinish: () => {
                inCorso.value = false;
            },
        },
    );
}
</script>

<template>
    <section data-riquadro="password" class="min-w-0 rounded-xl border border-border bg-card">
        <div class="border-b border-slate-100 px-[18px] py-3.5 dark:border-neutral-800">
            <h3 class="text-[15px] font-semibold text-foreground">
                {{ trans('portale.accesso.password.titolo') }}
            </h3>
            <p class="mt-0.5 text-[13px] text-muted-foreground">
                {{ trans('portale.accesso.password.regola', { minimo }) }}
            </p>
        </div>

        <form data-modulo="password" @submit.prevent="invia">
            <div class="flex flex-col gap-2.5 px-[18px] py-3.5">
                <div>
                    <label
                        for="profilo-password-attuale"
                        class="mb-1 block text-[13px] font-medium text-slate-700 dark:text-neutral-300"
                    >
                        {{ trans('portale.accesso.password.attuale') }}
                    </label>
                    <input
                        id="profilo-password-attuale"
                        v-model="attuale"
                        type="password"
                        autocomplete="current-password"
                        data-campo="attuale"
                        class="h-9 w-full rounded-lg border border-border bg-card px-2.5 text-[13px] text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
                        @input="onModifica"
                    />
                    <p
                        v-if="errori.current_password"
                        data-errore="current_password"
                        class="mt-1 text-xs text-destructive"
                    >
                        {{ errori.current_password }}
                    </p>
                </div>

                <div>
                    <label
                        for="profilo-password-nuova"
                        class="mb-1 block text-[13px] font-medium text-slate-700 dark:text-neutral-300"
                    >
                        {{ trans('portale.accesso.password.nuova') }}
                    </label>
                    <input
                        id="profilo-password-nuova"
                        v-model="nuova"
                        type="password"
                        autocomplete="new-password"
                        :placeholder="trans('portale.accesso.password.nuova_segnaposto', { minimo })"
                        data-campo="nuova"
                        class="h-9 w-full rounded-lg border border-border bg-card px-2.5 text-[13px] text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
                        @input="onModifica"
                    />
                    <p v-if="errori.password" data-errore="password" class="mt-1 text-xs text-destructive">
                        {{ errori.password }}
                    </p>
                </div>

                <div>
                    <label
                        for="profilo-password-ripeti"
                        class="mb-1 block text-[13px] font-medium text-slate-700 dark:text-neutral-300"
                    >
                        {{ trans('portale.accesso.password.ripeti') }}
                    </label>
                    <input
                        id="profilo-password-ripeti"
                        v-model="ripeti"
                        type="password"
                        autocomplete="new-password"
                        :placeholder="trans('portale.accesso.password.ripeti_segnaposto')"
                        data-campo="ripeti"
                        class="h-9 w-full rounded-lg border border-border bg-card px-2.5 text-[13px] text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
                        @input="onModifica"
                    />
                    <p
                        v-if="errori.password_confirmation"
                        data-errore="password_confirmation"
                        class="mt-1 text-xs text-destructive"
                    >
                        {{ errori.password_confirmation }}
                    </p>
                </div>
            </div>

            <div
                class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 px-[18px] py-2.5 dark:border-neutral-800"
            >
                <span data-campo="nota" class="text-xs text-muted-foreground">
                    {{ cambiata ? trans('portale.accesso.password.cambiata') : trans('portale.accesso.password.nota') }}
                </span>

                <button
                    type="submit"
                    data-azione="cambia"
                    :disabled="!puoCambiare"
                    class="inline-flex h-[30px] cursor-pointer items-center justify-center rounded-lg bg-primary px-2.5 text-xs font-semibold whitespace-nowrap text-primary-foreground shadow-2xs transition-colors hover:bg-primary/90 disabled:cursor-not-allowed disabled:opacity-50"
                >
                    {{ trans('portale.accesso.password.cambia') }}
                </button>
            </div>
        </form>
    </section>
</template>
