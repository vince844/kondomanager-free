<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import ComeTiRaggiunge from '@/components/portale/profilo/ComeTiRaggiunge.vue';
import FinestraCorrezioneDati from '@/components/portale/profilo/FinestraCorrezioneDati.vue';
import FinestraEliminaAccount from '@/components/portale/profilo/FinestraEliminaAccount.vue';
import GuidaDelProfilo from '@/components/portale/profilo/GuidaDelProfilo.vue';
import ITuoiDati from '@/components/portale/profilo/ITuoiDati.vue';
import LaSicurezza from '@/components/portale/profilo/LaSicurezza.vue';
import LaTuaCasa from '@/components/portale/profilo/LaTuaCasa.vue';
import PerEntrare from '@/components/portale/profilo/PerEntrare.vue';
import TestaDelProfilo from '@/components/portale/profilo/TestaDelProfilo.vue';
import AvvisoDelPortale from '@/components/portale/telaio/AvvisoDelPortale.vue';
import PortaleLayout from '@/layouts/PortaleLayout.vue';
import type { PaginaProfilo } from '@/types/portale';

const props = defineProps<PaginaProfilo>();

const guidaAperta = ref(false);
const eliminaAperta = ref(false);
const correzioneAperta = ref(false);

const nomePalazzo = computed(() => props.persona.palazzi[0]?.palazzo ?? null);
const palazziDellaCasa = computed(() => props.casa.map((voce) => voce.palazzo));
</script>

<template>
    <Head :title="trans('portale.persona.titolo')" />

    <PortaleLayout :conteggi="conteggi" :nome-palazzo="nomePalazzo">

        <AvvisoDelPortale />

        <div class="space-y-6">
            <TestaDelProfilo
                :persona="persona"
                :schede="schede"
                scheda="profilo"
                @guida="guidaAperta = true"
            />

            <section
                data-riga="corpo"
                class="grid gap-4 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)] lg:items-start"
            >
                <div data-colonna="sinistra" class="flex min-w-0 flex-col gap-4">
                    <ComeTiRaggiunge
                        :raggiunge="raggiunge"
                        :correzione="correzione"
                        :oggi="oggi"
                        @correzione="correzioneAperta = true"
                    />
                    <LaTuaCasa v-if="casa.length > 0" :casa="casa" :oggi="oggi" />
                </div>

                <div data-colonna="destra" class="flex min-w-0 flex-col gap-4">
                    <PerEntrare :per-entrare="per_entrare" />
                    <LaSicurezza
                        :sicurezza="sicurezza"
                        :oggi="oggi"
                        :accesso-href="schede.accesso"
                    />
                    <ITuoiDati
                        v-if="eliminazione"
                        :eliminazione="eliminazione"
                        :oggi="oggi"
                        @elimina="eliminaAperta = true"
                    />
                </div>
            </section>
        </div>

        <GuidaDelProfilo :open="guidaAperta" @update:open="guidaAperta = $event" />
        <FinestraCorrezioneDati
            v-if="correzione"
            :open="correzioneAperta"
            :manda-url="correzione.manda_url"
            :raggiunge="raggiunge"
            :palazzi="palazziDellaCasa"
            :simulazione="Boolean(correzione.simulazione)"
            @update:open="correzioneAperta = $event"
        />
        <FinestraEliminaAccount
            v-if="eliminazione"
            :open="eliminaAperta"
            :manda-url="eliminazione.manda_url"
            @update:open="eliminaAperta = $event"
        />
    </PortaleLayout>
</template>
