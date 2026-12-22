<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import DuePassaggi from '@/components/portale/profilo/DuePassaggi.vue';
import GuidaDelProfilo from '@/components/portale/profilo/GuidaDelProfilo.vue';
import LaPassword from '@/components/portale/profilo/LaPassword.vue';
import TestaDelProfilo from '@/components/portale/profilo/TestaDelProfilo.vue';
import AvvisoDelPortale from '@/components/portale/telaio/AvvisoDelPortale.vue';
import PortaleLayout from '@/layouts/PortaleLayout.vue';
import type { PaginaAccesso } from '@/types/portale';

const props = defineProps<PaginaAccesso>();

const guidaAperta = ref(false);

const nomePalazzo = computed(() => props.persona.palazzi[0]?.palazzo ?? null);

// Aperta la finestra da `?attiva=1`, l'indirizzo perde `attiva` (Coda 1196). Il caso: Tobia lascia l'attivazione a metà, con il QR a video, e apre un altro
// sito; «indietro» ricaricava `?attiva=1`, e con la password scritta da poco la finestra tornava da sola sul QR e sulla chiave.
onMounted(() => {
    if (!props.apri_attivazione) {
        return;
    }
    const pulito = new URL(window.location.href);
    pulito.searchParams.delete('attiva');
    router.replace({
        url: pulito.pathname + pulito.search,
        preserveScroll: true,
        preserveState: true,
        props: (pagina: Record<string, unknown>) => ({ ...pagina, apri_attivazione: false }),
    } as never);
});
</script>

<template>
    <Head :title="trans('portale.persona.schede.accesso')" />

    <PortaleLayout :conteggi="conteggi" :nome-palazzo="nomePalazzo">

        <AvvisoDelPortale />

        <div class="space-y-6">
            <TestaDelProfilo
                :persona="persona"
                :schede="schede"
                scheda="accesso"
                @guida="guidaAperta = true"
            />

            <section data-riga="corpo" class="grid gap-4 lg:grid-cols-2 lg:items-start">
                <LaPassword :password-url="password_url" :minimo="minimo" />
                <DuePassaggi :due-passaggi="due_passaggi" :apri-attivazione="apri_attivazione" />
            </section>
        </div>

        <GuidaDelProfilo :open="guidaAperta" @update:open="guidaAperta = $event" />
    </PortaleLayout>
</template>
