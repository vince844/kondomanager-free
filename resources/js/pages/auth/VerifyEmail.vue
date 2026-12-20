<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import CampoTrappola from '@/components/accesso/CampoTrappola.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { LoaderCircle } from 'lucide-vue-next';
import { trans } from 'laravel-vue-i18n';
import { campiDellaTrappola, type CampoTrappola as Trappola } from '@/lib/accesso/campoTrappola';
import { AVVISO_FATTO, COLLEGAMENTO, PULSANTE } from '@/lib/accesso/stile';

// Il campo trappola (Coda 944): i suoi due campi vanno nel modulo, il server ferma l'invio senza.
const props = defineProps<{
    status?: string;
    trappola?: Trappola | null;
}>();

const form = useForm<Record<string, string>>({ ...campiDellaTrappola(props.trappola) });

const submit = () => {
    form.post(route('verification.send'));
};
</script>

<template>
    <Head :title="trans('auth.header.verification_notice.head')" />

    <AuthLayout :title="trans('auth.header.verification_notice.title')" :description="trans('auth.header.verification_notice.description')">
        <div v-if="status === 'verification-link-sent'" data-avviso="stato" class="mb-3.5" :class="AVVISO_FATTO">
            {{ trans('auth.status.verification_link_sent') }}
        </div>

        <form class="relative flex flex-col gap-3.5" @submit.prevent="submit">
            <CampoTrappola v-if="trappola" v-model="form[trappola.nome]" :nome="trappola.nome" />
            <p v-if="form.errors.modulo" data-errore="modulo" class="text-[13px] text-destructive">{{ form.errors.modulo }}</p>
            <button type="submit" data-azione="rimanda-email" :class="PULSANTE" :disabled="form.processing">
                <LoaderCircle v-if="form.processing" class="size-3.5 animate-spin" />
                {{ trans('auth.button.verification_notice') }}
            </button>
        </form>

        <template #piede>
            <Link :href="route('logout')" method="post" as="button" data-azione="esci" :class="COLLEGAMENTO">{{ trans('auth.button.logout') }}</Link>
        </template>
    </AuthLayout>
</template>
