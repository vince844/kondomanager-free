<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { trans } from 'laravel-vue-i18n';
import { salvaPerEntrare } from '@/lib/portale/profilo';
import type { PerEntrare } from '@/types/portale';

defineOptions({
    name: 'PerEntrare',
});

const props = defineProps<{
    perEntrare: PerEntrare;
}>();

const nome = ref(props.perEntrare.nome);
const email = ref(props.perEntrare.email);
const password = ref('');
const inCorso = ref(false);
const salvato = ref(false);
const errori = ref<Record<string, string>>({});

watch(
    () => [props.perEntrare.nome, props.perEntrare.email],
    ([nuovoNome, nuovaEmail]) => {
        nome.value = nuovoNome;
        email.value = nuovaEmail;
        password.value = '';
    },
);

const emailCambiata = computed(() => email.value.trim() !== props.perEntrare.email.trim());
const cambiato = computed(
    () => nome.value.trim() !== props.perEntrare.nome.trim() || emailCambiata.value,
);

const puoSalvare = computed(() => {
    if (inCorso.value || !cambiato.value) {
        return false;
    }
    if (nome.value.trim() === '' || email.value.trim() === '') {
        return false;
    }
    if (emailCambiata.value && password.value === '') {
        return false;
    }

    return true;
});

function onModifica(): void {
    salvato.value = false;
}

function invia(): void {
    if (!puoSalvare.value) {
        return;
    }

    inCorso.value = true;
    salvato.value = false;
    errori.value = {};

    salvaPerEntrare(
        props.perEntrare.salva_url,
        {
            name: nome.value,
            email: email.value,
            ...(emailCambiata.value ? { current_password: password.value } : {}),
        },
        {
            onSuccess: () => {
                errori.value = {};
                password.value = '';
                salvato.value = true;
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
    <section data-riquadro="entrare" class="min-w-0 rounded-xl border border-border bg-card">
        <div class="border-b border-slate-100 px-[18px] py-3.5 dark:border-neutral-800">
            <h3 class="text-[15px] font-semibold text-foreground">
                {{ trans('portale.persona.entrare.titolo') }}
            </h3>
            <p class="mt-0.5 text-[13px] text-muted-foreground">
                {{ trans('portale.persona.entrare.testo') }}
            </p>
        </div>

        <form data-modulo="entrare" @submit.prevent="invia">
            <div class="flex flex-col gap-2.5 px-[18px] py-3.5">
                <div>
                    <label
                        for="profilo-entrare-nome"
                        class="mb-1 block text-[13px] font-medium text-slate-700 dark:text-neutral-300"
                    >
                        {{ trans('portale.persona.entrare.nome') }}
                    </label>
                    <input
                        id="profilo-entrare-nome"
                        v-model="nome"
                        type="text"
                        autocomplete="name"
                        data-campo="nome"
                        class="h-9 w-full rounded-lg border border-border bg-card px-2.5 text-[13px] text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
                        @input="onModifica"
                    />
                    <p v-if="errori.name" data-errore="name" class="mt-1 text-xs text-destructive">
                        {{ errori.name }}
                    </p>
                </div>

                <div>
                    <label
                        for="profilo-entrare-email"
                        class="mb-1 block text-[13px] font-medium text-slate-700 dark:text-neutral-300"
                    >
                        {{ trans('portale.persona.entrare.email') }}
                    </label>
                    <input
                        id="profilo-entrare-email"
                        v-model="email"
                        type="email"
                        autocomplete="email"
                        data-campo="email"
                        class="h-9 w-full rounded-lg border border-border bg-card px-2.5 text-[13px] text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
                        @input="onModifica"
                    />
                    <p v-if="errori.email" data-errore="email" class="mt-1 text-xs text-destructive">
                        {{ errori.email }}
                    </p>
                </div>

                <div v-if="emailCambiata">
                    <label
                        for="profilo-entrare-password"
                        class="mb-1 block text-[13px] font-medium text-slate-700 dark:text-neutral-300"
                    >
                        {{ trans('portale.persona.entrare.password') }}
                    </label>
                    <input
                        id="profilo-entrare-password"
                        v-model="password"
                        type="password"
                        autocomplete="current-password"
                        data-campo="password"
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
            </div>

            <div
                class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 px-[18px] py-2.5 dark:border-neutral-800"
            >
                <span data-campo="nota" class="text-xs text-muted-foreground">
                    {{ salvato ? trans('portale.persona.entrare.salvati') : trans('portale.persona.entrare.nota') }}
                </span>

                <button
                    type="submit"
                    data-azione="salva"
                    :disabled="!puoSalvare"
                    class="inline-flex h-[30px] cursor-pointer items-center justify-center rounded-lg bg-primary px-2.5 text-xs font-semibold whitespace-nowrap text-primary-foreground shadow-2xs transition-colors hover:bg-primary/90 disabled:cursor-not-allowed disabled:opacity-50"
                >
                    {{ trans('portale.persona.entrare.salva') }}
                </button>
            </div>
        </form>
    </section>
</template>
