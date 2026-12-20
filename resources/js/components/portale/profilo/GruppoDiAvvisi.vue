<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed } from 'vue';
import { trans } from 'laravel-vue-i18n';
import { classiDellInterruttore } from '@/lib/portale/profilo';
import type { GruppoDegliAvvisi, GruppoDiAvvisi, VoceDegliAvvisi } from '@/types/portale';

defineOptions({
    name: 'GruppoDiAvvisi',
});

const props = defineProps<{
    gruppo: GruppoDiAvvisi;
    inCorso: boolean;
}>();

const emit = defineEmits<{
    (e: 'cambia', voce: VoceDegliAvvisi, acceso: boolean): void;
}>();

function testiDelGruppo(gruppo: GruppoDegliAvvisi): { titolo: string; testo: string } {
    switch (gruppo) {
        case 'bacheca':
            return {
                titolo: trans('portale.avvisi_email.gruppi.bacheca.titolo'),
                testo: trans('portale.avvisi_email.gruppi.bacheca.testo'),
            };
        case 'segnalazioni':
            return {
                titolo: trans('portale.avvisi_email.gruppi.segnalazioni.titolo'),
                testo: trans('portale.avvisi_email.gruppi.segnalazioni.testo'),
            };
        case 'assemblee':
            return {
                titolo: trans('portale.avvisi_email.gruppi.assemblee.titolo'),
                testo: trans('portale.avvisi_email.gruppi.assemblee.testo'),
            };
        case 'rate':
            return {
                titolo: trans('portale.avvisi_email.gruppi.rate.titolo'),
                testo: trans('portale.avvisi_email.gruppi.rate.testo'),
            };
    }
}

function testiDellaVoce(voce: VoceDegliAvvisi): { titolo: string; testo: string } {
    switch (voce) {
        case 'comunicazione_nuova':
            return {
                titolo: trans('portale.avvisi_email.voci.comunicazione_nuova.titolo'),
                testo: trans('portale.avvisi_email.voci.comunicazione_nuova.testo'),
            };
        case 'comunicazione_da_confermare':
            return {
                titolo: trans('portale.avvisi_email.voci.comunicazione_da_confermare.titolo'),
                testo: trans('portale.avvisi_email.voci.comunicazione_da_confermare.testo'),
            };
        case 'commento_comunicazione':
            return {
                titolo: trans('portale.avvisi_email.voci.commento_comunicazione.titolo'),
                testo: trans('portale.avvisi_email.voci.commento_comunicazione.testo'),
            };
        case 'studio_risponde':
            return {
                titolo: trans('portale.avvisi_email.voci.studio_risponde.titolo'),
                testo: trans('portale.avvisi_email.voci.studio_risponde.testo'),
            };
        case 'a_che_punto':
            return {
                titolo: trans('portale.avvisi_email.voci.a_che_punto.titolo'),
                testo: trans('portale.avvisi_email.voci.a_che_punto.testo'),
            };
        case 'commento_vicino':
            return {
                titolo: trans('portale.avvisi_email.voci.commento_vicino.titolo'),
                testo: trans('portale.avvisi_email.voci.commento_vicino.testo'),
            };
        case 'assemblea_nel_portale':
            return {
                titolo: trans('portale.avvisi_email.voci.assemblea_nel_portale.titolo'),
                testo: trans('portale.avvisi_email.voci.assemblea_nel_portale.testo'),
            };
        case 'delega':
            return {
                titolo: trans('portale.avvisi_email.voci.delega.titolo'),
                testo: trans('portale.avvisi_email.voci.delega.testo'),
            };
        case 'verbale':
            return {
                titolo: trans('portale.avvisi_email.voci.verbale.titolo'),
                testo: trans('portale.avvisi_email.voci.verbale.testo'),
            };
        case 'bonifico':
            return {
                titolo: trans('portale.avvisi_email.voci.bonifico.titolo'),
                testo: trans('portale.avvisi_email.voci.bonifico.testo'),
            };
    }
}

const intestazione = computed(() => testiDelGruppo(props.gruppo.gruppo));

const accese = computed(() => props.gruppo.voci.filter((voce) => voce.acceso).length);

const vociConTesti = computed(() =>
    props.gruppo.voci.map((voce) => ({
        ...voce,
        idTitolo: `avviso-voce-${voce.voce}`,
        ...testiDellaVoce(voce.voce),
    })),
);
</script>

<template>
    <section
        :data-gruppo-avvisi="gruppo.gruppo"
        class="min-w-0 overflow-hidden rounded-xl border border-border bg-card"
    >
        <div class="flex items-start justify-between gap-3 border-b border-slate-100 px-[18px] py-3.5 dark:border-neutral-800">
            <div class="min-w-0">
                <h3 class="text-[15px] font-semibold text-foreground">
                    {{ intestazione.titolo }}
                </h3>
                <p class="mt-0.5 text-[13px] text-muted-foreground">
                    {{ intestazione.testo }}
                </p>
            </div>
            <span class="inline-flex shrink-0 items-center rounded-md border border-border bg-muted/50 px-2 py-0.5 text-xs font-medium text-muted-foreground tabular-nums">
                {{ accese }}/{{ gruppo.voci.length }}
            </span>
        </div>

        <div :class="['grid grid-cols-1', vociConTesti.length > 1 ? 'lg:grid-cols-2' : '']">
            <div
                v-for="(voce, indice) in vociConTesti"
                :key="voce.voce"
                :data-voce="voce.voce"
                class="flex items-center justify-between gap-4 border-slate-100 px-[18px] py-3.5 dark:border-neutral-800"
                :class="[
                    indice > 0 ? 'border-t' : '',
                    vociConTesti.length > 1 && indice === 1 ? 'lg:border-t-0' : '',
                    vociConTesti.length > 1 && indice % 2 === 0 ? 'lg:border-r' : '',
                ]"
            >
                <div class="min-w-0 flex-1">
                    <h4 :id="voce.idTitolo" class="text-sm font-medium leading-snug text-foreground">
                        {{ voce.titolo }}
                    </h4>
                    <p class="mt-0.5 text-[13px] text-muted-foreground">
                        {{ voce.testo }}
                    </p>
                </div>

                <button
                    type="button"
                    role="switch"
                    :aria-checked="voce.acceso ? 'true' : 'false'"
                    :aria-labelledby="voce.idTitolo"
                    :disabled="inCorso"
                    :class="[
                        'relative inline-flex h-5 w-9 shrink-0 cursor-pointer items-center rounded-full transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-60',
                        classiDellInterruttore(voce.acceso),
                    ]"
                    @click="emit('cambia', voce.voce, !voce.acceso)"
                >
                    <span
                        aria-hidden="true"
                        :class="[
                            'pointer-events-none block size-4 rounded-full bg-white shadow-xs transition-transform',
                            voce.acceso ? 'translate-x-[18px] dark:bg-neutral-900' : 'translate-x-0.5',
                        ]"
                    />
                </button>
            </div>
        </div>
    </section>
</template>
