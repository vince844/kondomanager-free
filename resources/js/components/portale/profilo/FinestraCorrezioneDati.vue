<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { trans, transChoice } from 'laravel-vue-i18n';
import { Check, Info, X } from 'lucide-vue-next';
import vSelect from 'vue-select';
import 'vue-select/dist/vue-select.css';
import { menuFuoriDallaFinestra, restaSeNelMenu } from '@/components/assemblee/verbale/finestra';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { FILA_PULSANTI, ICONA, PULSANTE_CHIARO, PULSANTE_SCURO } from '@/lib/finestre/pulsanti';
import { classiDelBadge } from '@/lib/portale/casa';
import { CAMPI_CORREZIONE_DATI, correzioneCompilata, mandaLaCorrezione } from '@/lib/portale/correzioneDati';
import { badgeDelMezzo } from '@/lib/portale/profilo';
import type { CampoDaCorreggere, ComeTiRaggiunge, PalazzoDelPortale } from '@/types/portale';

defineOptions({
    name: 'FinestraCorrezioneDati',
});

interface OpzioneAmbito {
    id: number | null;
    nome: string;
}

const props = withDefaults(
    defineProps<{
        open: boolean;
        mandaUrl: string;
        raggiunge: ComeTiRaggiunge;
        palazzi?: PalazzoDelPortale[];
        simulazione?: boolean;
    }>(),
    {
        palazzi: () => [],
        simulazione: false,
    },
);

const emit = defineEmits<{
    (e: 'update:open', value: boolean): void;
}>();

const campi = ref<CampoDaCorreggere[]>([]);
const condominioId = ref<number | null>(null);
const nuovaPec = ref('');
const nuovaEmailRate = ref('');
const nuovoTelefono = ref('');
const nota = ref('');
const inCorso = ref(false);
const errori = ref<Record<string, string>>({});

watch(
    () => props.open,
    (aperta) => {
        if (aperta) {
            campi.value = [];
            condominioId.value = null;
            nuovaPec.value = '';
            nuovaEmailRate.value = '';
            nuovoTelefono.value = '';
            nota.value = '';
            inCorso.value = false;
            errori.value = {};
        }
    },
    { immediate: true },
);

const badgeConvocazioni = computed(() => badgeDelMezzo(props.raggiunge.convocazioni.mezzo));

const opzioniAmbito = computed<OpzioneAmbito[]>(() => [
    { id: null, nome: trans('portale.persona.correzione.tutti_i_palazzi') },
    ...props.palazzi.map((p) => ({ id: p.id, nome: p.nome })),
]);

const mostraConvocazioni = computed(() => campi.value.includes('convocazioni'));
const mostraRate = computed(() => campi.value.includes('rate'));
const mostraTelefono = computed(() => campi.value.includes('telefono'));

const puoInviare = computed(
    () =>
        !inCorso.value &&
        correzioneCompilata({
            campi: campi.value,
            condominio_id: condominioId.value,
            nuova_pec: nuovaPec.value,
            nuova_email_rate: nuovaEmailRate.value,
            nuovo_telefono: nuovoTelefono.value,
            nota: nota.value,
        }),
);

const testoRiepilogo = computed(() => {
    if (campi.value.length === 0) {
        return trans('portale.persona.correzione.riepilogo_vuoto');
    }

    return transChoice('portale.persona.correzione.riepilogo_quanti', campi.value.length, {
        count: campi.value.length,
    });
});

function toggleCampo(campo: CampoDaCorreggere): void {
    if (campi.value.includes(campo)) {
        campi.value = campi.value.filter((voce) => voce !== campo);
    } else {
        campi.value = [...campi.value, campo];
    }

    if (errori.value.campi) {
        const resto = { ...errori.value };
        delete resto.campi;
        errori.value = resto;
    }
}

function chiudi(): void {
    if (!inCorso.value) {
        emit('update:open', false);
    }
}

function invia(): void {
    if (!puoInviare.value) {
        return;
    }

    inCorso.value = true;
    errori.value = {};

    mandaLaCorrezione(
        props.mandaUrl,
        {
            campi: campi.value,
            condominio_id: props.palazzi.length > 1 ? condominioId.value : null,
            nuova_pec: mostraConvocazioni.value ? nuovaPec.value : null,
            nuova_email_rate: mostraRate.value ? nuovaEmailRate.value : null,
            nuovo_telefono: mostraTelefono.value ? nuovoTelefono.value : null,
            nota: nota.value,
        },
        {
            onSuccess: () => {
                emit('update:open', false);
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
    <Dialog :open="open" @update:open="(v) => emit('update:open', v)">
        <DialogContent
            data-finestra="correzione-dati"
            class="top-[8vh] flex max-h-[85vh] translate-y-0 flex-col gap-0 overflow-hidden p-0 sm:max-w-[560px]"
            @open-auto-focus.prevent
            @interact-outside="restaSeNelMenu"
        >
            <DialogHeader class="border-b border-slate-100 px-5 pt-4 pr-12 pb-3 text-left dark:border-neutral-800">
                <DialogTitle>
                    {{ trans('portale.persona.correzione.titolo') }}
                </DialogTitle>
                <DialogDescription class="text-[13px] text-muted-foreground">
                    {{ trans('portale.persona.correzione.sottotitolo') }}
                </DialogDescription>
            </DialogHeader>

            <form class="flex min-h-0 flex-1 flex-col" @submit.prevent="invia">
                <div class="min-h-0 flex-1 overflow-y-auto px-5 pb-4 text-sm">
                    <div
                        v-if="simulazione"
                        data-avviso="simulazione"
                        :class="[
                            'mt-3.5 flex items-start gap-2.5 rounded-[10px] border px-3.5 py-2.5 text-xs leading-relaxed',
                            classiDelBadge('informazione'),
                        ]"
                    >
                        <Info class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                        <div class="min-w-0">
                            <p class="font-semibold">
                                {{ trans('portale.persona.correzione.simulazione_titolo') }}
                            </p>
                            <p class="mt-0.5">
                                {{ trans('portale.persona.correzione.simulazione_testo') }}
                            </p>
                        </div>
                    </div>

                    <div
                        v-if="errori.richiesta"
                        data-errore="richiesta"
                        :class="[
                            'mt-3.5 rounded-[10px] border px-3.5 py-2.5 text-[13px]',
                            classiDelBadge('critico'),
                        ]"
                    >
                        {{ errori.richiesta }}
                    </div>

                    <section data-gruppo="attuali" class="py-3.5">
                        <h4 class="text-xs font-semibold text-muted-foreground">
                            {{ trans('portale.persona.correzione.attuali_titolo') }}
                        </h4>
                        <div class="mt-2 grid grid-cols-1 gap-2 rounded-lg border border-border bg-muted/40 p-3 sm:grid-cols-2">
                            <div class="min-w-0">
                                <p class="text-xs text-muted-foreground">
                                    {{ trans('portale.persona.correzione.attuali_convocazioni') }}
                                </p>
                                <p class="mt-0.5 text-[13px] font-medium break-words text-foreground">
                                    {{ raggiunge.convocazioni.indirizzo || badgeConvocazioni.testo }}
                                </p>
                            </div>
                            <div class="min-w-0">
                                <p class="text-xs text-muted-foreground">
                                    {{ trans('portale.persona.correzione.attuali_rate') }}
                                </p>
                                <p class="mt-0.5 text-[13px] font-medium break-words text-foreground">
                                    {{ raggiunge.rate || trans('portale.persona.raggiunge.nessuna_email') }}
                                </p>
                            </div>
                        </div>
                    </section>

                    <section data-gruppo="campi" class="border-t border-slate-100 py-3.5 dark:border-neutral-800">
                        <h4 class="text-xs font-semibold text-muted-foreground">
                            {{ trans('portale.persona.correzione.cosa_titolo') }}
                        </h4>
                        <p class="mt-0.5 text-xs text-muted-foreground">
                            {{ trans('portale.persona.correzione.cosa_aiuto') }}
                        </p>

                        <div class="mt-2.5 grid grid-cols-1 gap-2 sm:grid-cols-2">
                            <button
                                v-for="voce in CAMPI_CORREZIONE_DATI"
                                :key="voce"
                                type="button"
                                :data-campo-correzione="voce"
                                :aria-pressed="campi.includes(voce) ? 'true' : 'false'"
                                :class="[
                                    'flex cursor-pointer items-center gap-2.5 rounded-lg border px-3 py-2 text-left text-[13px] transition-colors',
                                    campi.includes(voce)
                                        ? 'border-foreground bg-muted/50 font-medium text-foreground'
                                        : 'border-border bg-card text-foreground hover:bg-muted/30',
                                ]"
                                @click="toggleCampo(voce)"
                            >
                                <span
                                    aria-hidden="true"
                                    :class="[
                                        'flex size-4 shrink-0 items-center justify-center rounded border transition-colors',
                                        campi.includes(voce)
                                            ? 'border-foreground bg-foreground text-background'
                                            : 'border-muted-foreground/50 bg-card',
                                    ]"
                                >
                                    <Check v-if="campi.includes(voce)" class="size-3" />
                                </span>
                                <span class="min-w-0 leading-snug">
                                    {{ trans(`portale.persona.correzione.campi.${voce}`) }}
                                </span>
                            </button>
                        </div>

                        <p v-if="errori.campi" data-errore="campi" class="mt-1.5 text-xs text-destructive">
                            {{ errori.campi }}
                        </p>
                    </section>

                    <section
                        v-if="palazzi.length > 1"
                        data-gruppo="ambito"
                        class="border-t border-slate-100 py-3.5 dark:border-neutral-800"
                    >
                        <h4 class="text-xs font-semibold text-muted-foreground">
                            {{ trans('portale.persona.correzione.ambito_titolo') }}
                        </h4>
                        <p class="mt-0.5 text-xs text-muted-foreground">
                            {{ trans('portale.persona.correzione.ambito_aiuto') }}
                        </p>

                        <div class="menu-campo mt-2.5 text-[13px]">
                            <v-select
                                v-model="condominioId"
                                :options="opzioniAmbito"
                                label="nome"
                                :reduce="(voce: OpzioneAmbito) => voce.id"
                                :searchable="palazzi.length > 5"
                                :clearable="false"
                                :append-to-body="true"
                                :calculate-position="menuFuoriDallaFinestra"
                            />
                        </div>

                        <p v-if="errori.condominio_id" data-errore="condominio_id" class="mt-1.5 text-xs text-destructive">
                            {{ errori.condominio_id }}
                        </p>
                    </section>

                    <section data-gruppo="dettagli" class="border-t border-slate-100 py-3.5 dark:border-neutral-800">
                        <h4 class="text-xs font-semibold text-muted-foreground">
                            {{ trans('portale.persona.correzione.dettagli_titolo') }}
                        </h4>

                        <div class="mt-2.5 space-y-3">
                            <div v-if="mostraConvocazioni">
                                <label
                                    for="correzione-nuova-pec"
                                    class="mb-1 block text-[13px] font-medium text-slate-700 dark:text-neutral-300"
                                >
                                    {{ trans('portale.persona.correzione.nuova_pec') }}
                                </label>
                                <input
                                    id="correzione-nuova-pec"
                                    v-model="nuovaPec"
                                    type="text"
                                    maxlength="255"
                                    data-campo="nuova-pec"
                                    :placeholder="trans('portale.persona.correzione.nuova_pec_esempio')"
                                    class="h-9 w-full rounded-lg border border-border bg-card px-3 text-[13px] text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
                                />
                                <p v-if="errori.nuova_pec" data-errore="nuova_pec" class="mt-1 text-xs text-destructive">
                                    {{ errori.nuova_pec }}
                                </p>
                            </div>

                            <div v-if="mostraRate">
                                <label
                                    for="correzione-nuova-email-rate"
                                    class="mb-1 block text-[13px] font-medium text-slate-700 dark:text-neutral-300"
                                >
                                    {{ trans('portale.persona.correzione.nuova_email_rate') }}
                                </label>
                                <input
                                    id="correzione-nuova-email-rate"
                                    v-model="nuovaEmailRate"
                                    type="email"
                                    maxlength="255"
                                    data-campo="nuova-email-rate"
                                    :placeholder="trans('portale.persona.correzione.nuova_email_esempio')"
                                    class="h-9 w-full rounded-lg border border-border bg-card px-3 text-[13px] text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
                                />
                                <p
                                    v-if="errori.nuova_email_rate"
                                    data-errore="nuova_email_rate"
                                    class="mt-1 text-xs text-destructive"
                                >
                                    {{ errori.nuova_email_rate }}
                                </p>
                            </div>

                            <div v-if="mostraTelefono">
                                <label
                                    for="correzione-nuovo-telefono"
                                    class="mb-1 block text-[13px] font-medium text-slate-700 dark:text-neutral-300"
                                >
                                    {{ trans('portale.persona.correzione.nuovo_telefono') }}
                                </label>
                                <input
                                    id="correzione-nuovo-telefono"
                                    v-model="nuovoTelefono"
                                    type="tel"
                                    maxlength="40"
                                    data-campo="nuovo-telefono"
                                    :placeholder="trans('portale.persona.correzione.nuovo_telefono_esempio')"
                                    class="h-9 w-full rounded-lg border border-border bg-card px-3 text-[13px] text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
                                />
                                <p
                                    v-if="errori.nuovo_telefono"
                                    data-errore="nuovo_telefono"
                                    class="mt-1 text-xs text-destructive"
                                >
                                    {{ errori.nuovo_telefono }}
                                </p>
                            </div>

                            <div>
                                <label
                                    for="correzione-nota"
                                    class="mb-1 block text-[13px] font-medium text-slate-700 dark:text-neutral-300"
                                >
                                    {{ trans('portale.persona.correzione.nota') }}
                                </label>
                                <textarea
                                    id="correzione-nota"
                                    v-model="nota"
                                    rows="3"
                                    maxlength="1000"
                                    data-campo="nota"
                                    :placeholder="trans('portale.persona.correzione.nota_segnaposto')"
                                    class="w-full resize-y rounded-lg border border-border bg-card px-3 py-2 text-[13px] text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
                                />
                                <div class="mt-1 flex items-center justify-between gap-2 text-xs text-muted-foreground">
                                    <span>{{ trans('portale.persona.correzione.nota_aiuto') }}</span>
                                    <span class="shrink-0 tabular-nums">{{ nota.length }}/1000</span>
                                </div>
                                <p v-if="errori.nota" data-errore="nota" class="mt-1 text-xs text-destructive">
                                    {{ errori.nota }}
                                </p>
                            </div>
                        </div>
                    </section>
                </div>

                <div
                    data-riepilogo
                    class="flex flex-wrap items-center justify-between gap-3 border-t border-border bg-card px-5 pt-3 pb-4"
                >
                    <p class="min-w-0 flex-1 basis-full text-[13px] text-slate-700 sm:basis-0 dark:text-neutral-300">
                        {{ testoRiepilogo }}
                    </p>

                    <div :class="[FILA_PULSANTI, 'w-full sm:w-auto']">
                        <button type="submit" data-azione="invia-correzione" :disabled="!puoInviare" :class="PULSANTE_SCURO">
                            <Check :class="ICONA" aria-hidden="true" />
                            <span>{{ trans('portale.persona.correzione.invia') }}</span>
                        </button>
                        <button type="button" data-azione="annulla" :disabled="inCorso" :class="PULSANTE_CHIARO" @click="chiudi">
                            <X :class="ICONA" aria-hidden="true" />
                            <span>{{ trans('portale.persona.correzione.annulla') }}</span>
                        </button>
                    </div>
                </div>
            </form>
        </DialogContent>
    </Dialog>
</template>
