<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { FileText, Home, Mail } from 'lucide-vue-next';
import { trans } from 'laravel-vue-i18n';
import { Badge } from '@/components/ui/badge';
import { classiDelBadge, classiDelTonoDelDaFare } from '@/lib/portale/casa';
import { annullaLaCorrezione } from '@/lib/portale/correzioneDati';
import { badgeDelMezzo } from '@/lib/portale/profilo';
import { giornoCorto } from '@/lib/portale/segnalazioni';
import type { ComeTiRaggiunge, RichiestaDiCorrezioneDati } from '@/types/portale';

defineOptions({
    name: 'ComeTiRaggiunge',
});

const props = withDefaults(
    defineProps<{
        raggiunge: ComeTiRaggiunge;
        correzione?: RichiestaDiCorrezioneDati | null;
        oggi?: string;
    }>(),
    {
        correzione: undefined,
        oggi: '',
    },
);

const emit = defineEmits<{
    (e: 'correzione'): void;
}>();

const inCorso = ref(false);

const badgeConvocazioni = computed(() => badgeDelMezzo(props.raggiunge.convocazioni.mezzo));

const richiestaAperta = computed(() => props.correzione?.aperta ?? null);

/**
 * «Chiedi una correzione» c'è nel piede: per il condòmino senza una richiesta aperta, o come collegamento. Chi ha il pannello non l'ha (cant. 10),
 * e con una richiesta aperta il piede ha «Annulla la richiesta»: allora la frase senza mezzo non lo nomina (tappa 16).
 */
const pulsanteCorrezione = computed(() => (props.correzione ? !richiestaAperta.value : Boolean(props.raggiunge.correzione_href)));

const testoRichiestaAperta = computed(() => {
    if (!richiestaAperta.value) {
        return '';
    }

    const giorno = props.oggi
        ? giornoCorto(richiestaAperta.value.chiesta_il, props.oggi)
        : richiestaAperta.value.chiesta_il;

    return trans('portale.persona.correzione.in_attesa', { giorno });
});

function annullaRichiesta(): void {
    const url = richiestaAperta.value?.annulla_url;
    if (inCorso.value || !url) {
        return;
    }

    inCorso.value = true;

    annullaLaCorrezione(url, {
        onFinish: () => {
            inCorso.value = false;
        },
    });
}
</script>

<template>
    <section data-riquadro="raggiunge" class="min-w-0 rounded-xl border border-border bg-card">
        <div class="border-b border-slate-100 px-[18px] py-3.5 dark:border-neutral-800">
            <h3 class="text-[15px] font-semibold text-foreground">
                {{ trans('portale.persona.raggiunge.titolo') }}
            </h3>
            <p class="mt-0.5 text-[13px] text-muted-foreground">
                {{ trans('portale.persona.raggiunge.testo') }}
            </p>
        </div>

        <div>
            <div
                data-canale="convocazioni"
                class="grid grid-cols-[34px_minmax(0,1fr)] items-start gap-x-3 gap-y-2 px-[18px] py-3.5 sm:grid-cols-[34px_minmax(0,260px)_minmax(0,1fr)] sm:items-center sm:gap-x-4"
            >
                <span
                    data-icona
                    aria-hidden="true"
                    :class="[
                        'flex size-[34px] shrink-0 items-center justify-center rounded-[9px] border',
                        classiDelTonoDelDaFare('assemblea'),
                    ]"
                >
                    <Mail class="size-4" />
                </span>

                <div class="min-w-0">
                    <h4 class="text-sm font-semibold text-foreground">
                        {{ trans('portale.persona.raggiunge.convocazioni.titolo') }}
                    </h4>
                    <p class="mt-0.5 text-[13px] text-muted-foreground">
                        {{ trans('portale.persona.raggiunge.convocazioni.testo') }}
                    </p>
                </div>

                <div
                    data-destra
                    class="col-start-2 flex min-w-0 flex-col items-start gap-1 sm:col-start-auto"
                >
                    <div
                        v-if="raggiunge.convocazioni.indirizzo"
                        data-campo="indirizzo"
                        class="text-[13px] font-medium break-words text-foreground"
                    >
                        {{ raggiunge.convocazioni.indirizzo }}
                    </div>
                    <Badge
                        variant="outline"
                        data-campo="mezzo"
                        :class="[
                            'rounded-md px-2 py-0.5 text-xs font-medium whitespace-nowrap',
                            classiDelBadge(badgeConvocazioni.tono),
                        ]"
                    >
                        {{ badgeConvocazioni.testo }}
                    </Badge>
                    <p
                        v-if="raggiunge.convocazioni.mezzo === null"
                        data-campo="senza-mezzo"
                        class="text-xs text-muted-foreground"
                    >
                        {{ trans(pulsanteCorrezione ? 'portale.persona.raggiunge.senza_mezzo' : 'portale.persona.raggiunge.senza_mezzo_senza_pulsante') }}
                    </p>
                </div>
            </div>

            <div
                data-canale="rate"
                class="grid grid-cols-[34px_minmax(0,1fr)] items-start gap-x-3 gap-y-2 border-t border-slate-100 px-[18px] py-3.5 sm:grid-cols-[34px_minmax(0,260px)_minmax(0,1fr)] sm:items-center sm:gap-x-4 dark:border-neutral-800"
            >
                <span
                    data-icona
                    aria-hidden="true"
                    :class="[
                        'flex size-[34px] shrink-0 items-center justify-center rounded-[9px] border',
                        classiDelTonoDelDaFare('attenzione'),
                    ]"
                >
                    <FileText class="size-4" />
                </span>

                <div class="min-w-0">
                    <h4 class="text-sm font-semibold text-foreground">
                        {{ trans('portale.persona.raggiunge.rate.titolo') }}
                    </h4>
                    <p class="mt-0.5 text-[13px] text-muted-foreground">
                        {{ trans('portale.persona.raggiunge.rate.testo') }}
                    </p>
                </div>

                <div
                    data-destra
                    class="col-start-2 flex min-w-0 flex-col items-start gap-1 sm:col-start-auto"
                >
                    <template v-if="raggiunge.rate">
                        <div data-campo="indirizzo" class="text-[13px] font-medium break-words text-foreground">
                            {{ raggiunge.rate }}
                        </div>
                        <Badge
                            variant="outline"
                            data-campo="mezzo"
                            :class="[
                                'rounded-md px-2 py-0.5 text-xs font-medium whitespace-nowrap',
                                classiDelBadge('neutro'),
                            ]"
                        >
                            {{ trans('portale.persona.raggiunge.email') }}
                        </Badge>
                    </template>
                    <div v-else data-campo="indirizzo" class="text-[13px] text-muted-foreground">
                        {{ trans('portale.persona.raggiunge.nessuna_email') }}
                    </div>
                </div>
            </div>

            <div
                data-canale="portale"
                class="grid grid-cols-[34px_minmax(0,1fr)] items-start gap-x-3 gap-y-2 border-t border-slate-100 px-[18px] py-3.5 sm:grid-cols-[34px_minmax(0,260px)_minmax(0,1fr)] sm:items-center sm:gap-x-4 dark:border-neutral-800"
            >
                <span
                    data-icona
                    aria-hidden="true"
                    :class="[
                        'flex size-[34px] shrink-0 items-center justify-center rounded-[9px] border',
                        classiDelTonoDelDaFare('informazione'),
                    ]"
                >
                    <Home class="size-4" />
                </span>

                <div class="min-w-0">
                    <h4 class="text-sm font-semibold text-foreground">
                        {{ trans('portale.persona.raggiunge.portale.titolo') }}
                    </h4>
                    <p class="mt-0.5 text-[13px] text-muted-foreground">
                        {{ trans('portale.persona.raggiunge.portale.testo') }}
                    </p>
                </div>

                <div
                    data-destra
                    class="col-start-2 flex min-w-0 flex-col items-start gap-1 sm:col-start-auto"
                >
                    <div data-campo="indirizzo" class="text-[13px] font-medium break-words text-foreground">
                        {{ raggiunge.portale }}
                    </div>
                    <Badge
                        variant="outline"
                        data-campo="mezzo"
                        :class="[
                            'rounded-md px-2 py-0.5 text-xs font-medium whitespace-nowrap',
                            classiDelBadge('neutro'),
                        ]"
                    >
                        {{ trans('portale.persona.raggiunge.email_accesso') }}
                    </Badge>
                </div>
            </div>
        </div>

        <div
            v-if="richiestaAperta"
            data-campo="richiesta-correzione"
            class="border-t border-slate-100 px-[18px] py-3 dark:border-neutral-800"
        >
            <div :class="['rounded-[10px] border px-3.5 py-2.5 text-[13px]', classiDelBadge('attenzione')]">
                {{ testoRichiestaAperta }}
            </div>
        </div>

        <div
            data-piede
            class="flex flex-col gap-2 border-t border-slate-100 px-[18px] py-2.5 sm:flex-row sm:items-center sm:justify-between dark:border-neutral-800"
        >
            <span class="text-xs text-muted-foreground">
                {{ trans('portale.persona.raggiunge.nota') }}
            </span>

            <template v-if="correzione">
                <button
                    v-if="richiestaAperta && richiestaAperta.annulla_url"
                    type="button"
                    data-azione="annulla-correzione"
                    :disabled="inCorso"
                    class="inline-flex h-[30px] w-full shrink-0 cursor-pointer items-center justify-center rounded-lg border border-neutral-300 bg-card px-2.5 text-xs font-medium whitespace-nowrap text-foreground shadow-2xs transition-colors hover:bg-muted/60 disabled:cursor-not-allowed disabled:opacity-50 sm:w-auto dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700"
                    @click="annullaRichiesta"
                >
                    {{ trans('portale.persona.correzione.annulla_richiesta') }}
                </button>

                <button
                    v-else-if="!richiestaAperta"
                    type="button"
                    data-azione="correzione"
                    class="inline-flex h-[30px] w-full shrink-0 cursor-pointer items-center justify-center rounded-lg border border-neutral-300 bg-card px-2.5 text-xs font-medium whitespace-nowrap text-slate-700 shadow-2xs transition-colors hover:bg-muted/60 sm:w-auto dark:text-neutral-200 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700"
                    @click="emit('correzione')"
                >
                    {{ trans('portale.persona.raggiunge.correzione') }}
                </button>
            </template>

            <Link
                v-else-if="raggiunge.correzione_href"
                :href="raggiunge.correzione_href"
                data-azione="correzione"
                class="inline-flex h-[30px] w-full shrink-0 items-center justify-center rounded-lg border border-neutral-300 bg-card px-2.5 text-xs font-medium whitespace-nowrap text-slate-700 shadow-2xs transition-colors hover:bg-muted/60 sm:w-auto dark:text-neutral-200 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700"
            >
                {{ trans('portale.persona.raggiunge.correzione') }}
            </Link>
        </div>
    </section>
</template>
