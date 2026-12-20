<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import { Info } from 'lucide-vue-next';
import { trans, transChoice } from 'laravel-vue-i18n';
import GruppoDiAvvisi from '@/components/portale/profilo/GruppoDiAvvisi.vue';
import GuidaDelProfilo from '@/components/portale/profilo/GuidaDelProfilo.vue';
import TestaDelProfilo from '@/components/portale/profilo/TestaDelProfilo.vue';
import AvvisoDelPortale from '@/components/portale/telaio/AvvisoDelPortale.vue';
import PortaleLayout from '@/layouts/PortaleLayout.vue';
import { classiDelBadge } from '@/lib/portale/casa';
import { cambiaGliAvvisi, quantiAccesi } from '@/lib/portale/profilo';
import { classeDelSegmento, CORNICE_DEI_SEGMENTI, SEGMENTO } from '@/lib/portale/segmenti';
import type { PaginaAvvisi, SceltaDegliAvvisi, VoceDegliAvvisi } from '@/types/portale';

const props = defineProps<PaginaAvvisi>();

const guidaAperta = ref(false);
const inCorso = ref(false);

const nomePalazzo = computed(() => props.persona.palazzi[0]?.palazzo ?? null);

const conteggio = computed(() => quantiAccesi(props.avvisi.gruppi));

const testoRicevi = computed(() =>
    transChoice('portale.avvisi_email.ricevi', conteggio.value.accese, {
        accese: conteggio.value.accese,
        totale: conteggio.value.totale,
    }),
);

type PresetAvvisi = Exclude<SceltaDegliAvvisi, 'su_misura'>;

function classeScelta(scelta: PresetAvvisi): string {
    const attiva = props.avvisi.scelta === scelta;

    return `${attiva ? 'cursor-default' : 'cursor-pointer'} ${classeDelSegmento(attiva)}`;
}

function scegliScelta(scelta: PresetAvvisi): void {
    if (inCorso.value || scelta === props.avvisi.scelta) {
        return;
    }

    inCorso.value = true;
    cambiaGliAvvisi(
        props.avvisi.cambia_url,
        { scelta },
        {
            onFinish: () => {
                inCorso.value = false;
            },
        },
    );
}

function cambiaVoce(voce: VoceDegliAvvisi, acceso: boolean): void {
    if (inCorso.value) {
        return;
    }

    inCorso.value = true;
    cambiaGliAvvisi(
        props.avvisi.cambia_url,
        { voce, acceso },
        {
            onFinish: () => {
                inCorso.value = false;
            },
        },
    );
}
</script>

<template>
    <Head :title="trans('portale.persona.schede.avvisi')" />

    <PortaleLayout :conteggi="conteggi" :nome-palazzo="nomePalazzo">

        <AvvisoDelPortale />

        <div class="space-y-6">
            <TestaDelProfilo
                :persona="persona"
                :schede="schede"
                scheda="avvisi"
                @guida="guidaAperta = true"
            />

            <section
                data-riga="scelte"
                class="flex flex-col gap-2.5 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between"
            >
                <div
                    data-scelte
                    :class="[CORNICE_DEI_SEGMENTI, 'w-full sm:inline-flex sm:w-auto']"
                >
                    <button
                        type="button"
                        data-scelta="tutti"
                        :aria-pressed="avvisi.scelta === 'tutti' ? 'true' : 'false'"
                        :disabled="inCorso"
                        class="px-2.5 disabled:cursor-not-allowed disabled:opacity-60"
                        :class="[SEGMENTO, classeScelta('tutti')]"
                        @click="scegliScelta('tutti')"
                    >
                        {{ trans('portale.avvisi_email.scelte.tutti') }}
                    </button>

                    <button
                        type="button"
                        data-scelta="essenziale"
                        :aria-pressed="avvisi.scelta === 'essenziale' ? 'true' : 'false'"
                        :disabled="inCorso"
                        class="px-2.5 disabled:cursor-not-allowed disabled:opacity-60"
                        :class="[SEGMENTO, classeScelta('essenziale')]"
                        @click="scegliScelta('essenziale')"
                    >
                        <span class="sm:hidden">{{ trans('portale.avvisi_email.scelte_breve.essenziale') }}</span>
                        <span class="hidden sm:inline">{{ trans('portale.avvisi_email.scelte.essenziale') }}</span>
                    </button>

                    <button
                        type="button"
                        data-scelta="nessuno"
                        :aria-pressed="avvisi.scelta === 'nessuno' ? 'true' : 'false'"
                        :disabled="inCorso"
                        class="px-2.5 disabled:cursor-not-allowed disabled:opacity-60"
                        :class="[SEGMENTO, classeScelta('nessuno')]"
                        @click="scegliScelta('nessuno')"
                    >
                        {{ trans('portale.avvisi_email.scelte.nessuno') }}
                    </button>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <p data-campo="adesso" class="text-[13px] text-slate-700 dark:text-neutral-300">
                        {{ trans('portale.avvisi_email.adesso') }}
                        <b class="font-semibold text-foreground">{{ testoRicevi }}</b>{{ trans('portale.avvisi_email.a_email', { email: avvisi.email }) }}
                    </p>
                    <span
                        v-if="avvisi.scelta === 'su_misura'"
                        data-stato="su_misura"
                        class="inline-flex shrink-0 items-center rounded-md border border-border bg-muted/60 px-2 py-0.5 text-xs font-medium text-foreground"
                    >
                        {{ trans('portale.avvisi_email.scelte.su_misura') }}
                    </span>
                </div>
            </section>

            <section data-riga="corpo" class="flex flex-col gap-4">
                <GruppoDiAvvisi
                    v-for="gruppo in avvisi.gruppi"
                    :key="gruppo.gruppo"
                    :gruppo="gruppo"
                    :in-corso="inCorso"
                    @cambia="cambiaVoce"
                />

                <div
                    data-campo="nota"
                    :class="[
                        'flex items-start gap-2.5 rounded-xl border px-4 py-3 text-[13px]',
                        classiDelBadge('informazione'),
                    ]"
                >
                    <Info class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                    <div class="min-w-0">
                        {{ trans('portale.avvisi_email.nota_prima') }}
                        <b class="font-semibold">{{ trans('portale.avvisi_email.nota_grassetto_vale') }}</b>{{ trans('portale.avvisi_email.nota_dopo') }}
                    </div>
                </div>
            </section>
        </div>

        <GuidaDelProfilo :open="guidaAperta" @update:open="guidaAperta = $event" />
    </PortaleLayout>
</template>
