<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La pagina del codice all'accesso, quella del portale (compito 8, scena 5) nella cornice nuova delle pagine d'ingresso
 * (decisione 961 (2)). La richiesta non cambia: `code`, `recovery_code` e `recovery` a `route('two-factor.challenge')`.
 *
 * - Con l'app dei codici: sei caselle che con l'ultima cifra mandano da sole.
 * - Con uno dei codici di recupero: un campo solo, senza etichetta visibile (il nome per chi legge con lo schermo).
 */
import { computed, nextTick, onMounted, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import CifreDelCodice from '@/components/accesso/CifreDelCodice.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { CAMPO, COLLEGAMENTO, PULSANTE } from '@/lib/accesso/stile';

const recovery = ref(false);
const cifreRef = ref<InstanceType<typeof CifreDelCodice> | null>(null);
const recuperoInputRef = ref<HTMLInputElement | null>(null);

const form = useForm<{
    code: string;
    recovery_code: string;
    recovery: boolean;
}>({
    code: '',
    recovery_code: '',
    recovery: false,
});

const titolo = computed(() => (recovery.value ? trans('auth.codice.recupero_titolo') : trans('auth.codice.titolo')));

const testo = computed(() => (recovery.value ? trans('auth.codice.recupero_testo') : trans('auth.codice.testo')));

const disabilitato = computed(() => {
    if (form.processing) {
        return true;
    }

    return recovery.value ? form.recovery_code.trim() === '' : form.code.length !== 6;
});

function invia(): void {
    if (disabilitato.value) {
        return;
    }

    form.recovery = recovery.value;
    form.post(route('two-factor.challenge'));
}

function suCodiceCompleto(codice: string): void {
    form.code = codice;
    invia();
}

function cambiaModo(usaRecupero: boolean): void {
    recovery.value = usaRecupero;
    form.code = '';
    form.recovery_code = '';
    form.clearErrors?.();

    nextTick(() => {
        if (usaRecupero) {
            recuperoInputRef.value?.focus();
        } else {
            cifreRef.value?.mettiFuoco();
        }
    });
}

onMounted(() => {
    cifreRef.value?.mettiFuoco();
});
</script>

<template>
    <Head :title="trans('auth.header.two_factor_challenge.head')" />

    <AuthLayout :title="titolo" :description="testo">
        <form v-if="!recovery" data-modo="app" class="flex flex-col items-center gap-3.5" @submit.prevent="invia">
            <div class="flex w-full flex-col items-center gap-2">
                <CifreDelCodice ref="cifreRef" v-model="form.code" :disabled="form.processing" @completo="suCodiceCompleto" />
                <p v-if="form.errors.code" data-errore="code" class="text-center text-[13px] text-destructive">
                    {{ form.errors.code }}
                </p>
            </div>

            <button type="submit" data-azione="entra" :disabled="disabilitato" :class="PULSANTE">
                {{ trans('auth.codice.entra') }}
            </button>

            <button type="button" data-azione="usa-recupero" class="text-center text-[13px]" :class="COLLEGAMENTO" @click="cambiaModo(true)">
                {{ trans('auth.codice.usa_recupero') }}
            </button>
        </form>

        <form v-else data-modo="recupero" class="flex flex-col gap-3" @submit.prevent="invia">
            <div class="flex flex-col gap-1.5">
                <input
                    ref="recuperoInputRef"
                    v-model="form.recovery_code"
                    type="text"
                    autocomplete="one-time-code"
                    data-campo="codice-di-recupero"
                    :aria-label="trans('auth.codice.recupero_campo')"
                    :placeholder="trans('auth.codice.recupero_segnaposto')"
                    class="w-full border text-foreground outline-none"
                    :class="CAMPO"
                />
                <p v-if="form.errors.recovery_code" data-errore="recovery_code" class="text-[13px] text-destructive">
                    {{ form.errors.recovery_code }}
                </p>
            </div>

            <button type="submit" data-azione="entra" :disabled="disabilitato" :class="PULSANTE">
                {{ trans('auth.codice.entra') }}
            </button>

            <button type="button" data-azione="usa-app" class="self-center text-center text-[13px]" :class="COLLEGAMENTO" @click="cambiaModo(false)">
                {{ trans('auth.codice.usa_app') }}
            </button>
        </form>

        <template #piede>
            <template v-if="!recovery">
                <span>{{ trans('auth.codice.sbagliato') }}</span>
                <Link :href="route('login')" data-azione="torna" :class="COLLEGAMENTO">{{ trans('auth.codice.torna') }}</Link>
            </template>
            <span v-else>{{ trans('auth.codice.recupero_dopo') }}</span>
        </template>
    </AuthLayout>
</template>
