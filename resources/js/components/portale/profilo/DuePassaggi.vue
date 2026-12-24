<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { trans, transChoice } from 'laravel-vue-i18n';
import FinestraDisattiva from '@/components/portale/profilo/FinestraDisattiva.vue';
import FinestraDuePassaggi from '@/components/portale/profilo/FinestraDuePassaggi.vue';
import { Badge } from '@/components/ui/badge';
import { classiDelBadge } from '@/lib/portale/casa';
import { giornoInItaliano } from '@/lib/portale/posizione';
import type { DuePassaggi } from '@/types/portale';

defineOptions({
    name: 'DuePassaggi',
});

const props = withDefaults(
    defineProps<{
        duePassaggi: DuePassaggi;
        apriAttivazione?: boolean;
    }>(),
    {
        apriAttivazione: false,
    },
);

const finestraDueAperta = ref(false);
const modoFinestra = ref<'attiva' | 'codici'>('attiva');
const finestraDisattivaAperta = ref(false);

watch(
    () => props.apriAttivazione,
    (daAprire) => {
        if (daAprire && !props.duePassaggi.attiva) {
            modoFinestra.value = 'attiva';
            finestraDueAperta.value = true;
        }
    },
    { immediate: true },
);

const attivaDal = computed(() =>
    props.duePassaggi.attiva_dal ? giornoInItaliano(props.duePassaggi.attiva_dal) : null,
);

const passi = computed(() => [
    {
        chiave: 'app',
        numero: 1,
        titolo: trans('portale.accesso.due_passaggi.passi.app.titolo'),
        testo: trans('portale.accesso.due_passaggi.passi.app.testo'),
    },
    {
        chiave: 'inquadra',
        numero: 2,
        titolo: trans('portale.accesso.due_passaggi.passi.inquadra.titolo'),
        testo: trans('portale.accesso.due_passaggi.passi.inquadra.testo'),
    },
    {
        chiave: 'scrivi',
        numero: 3,
        titolo: trans('portale.accesso.due_passaggi.passi.scrivi.titolo'),
        testo: trans('portale.accesso.due_passaggi.passi.scrivi.testo'),
    },
]);

function apriAttiva(): void {
    modoFinestra.value = 'attiva';
    finestraDueAperta.value = true;
}

function apriNuoviCodici(): void {
    modoFinestra.value = 'codici';
    finestraDueAperta.value = true;
}

function apriDisattiva(): void {
    finestraDisattivaAperta.value = true;
}
</script>

<template>
    <section data-riquadro="due-passaggi" class="min-w-0 rounded-xl border border-border bg-card">
        <div
            class="flex items-start justify-between gap-3 border-b border-slate-100 px-[18px] py-3.5 dark:border-neutral-800"
        >
            <div class="min-w-0">
                <h3 class="text-[15px] font-semibold text-foreground">
                    {{ trans('portale.accesso.due_passaggi.titolo') }}
                </h3>
                <p class="mt-0.5 text-[13px] text-muted-foreground">
                    {{ trans('portale.accesso.due_passaggi.testo') }}
                </p>
            </div>

            <Badge
                variant="outline"
                data-campo="stato"
                :class="[
                    'shrink-0 rounded-md px-2 py-0.5 text-xs font-medium whitespace-nowrap',
                    classiDelBadge(duePassaggi.attiva ? 'positivo' : 'attenzione'),
                ]"
            >
                {{
                    duePassaggi.attiva
                        ? trans('portale.persona.sicurezza.attiva')
                        : trans('portale.persona.sicurezza.non_attiva')
                }}
            </Badge>
        </div>

        <div class="px-[18px] py-3.5">
            <div v-if="!duePassaggi.attiva" class="flex flex-col">
                <div
                    v-for="passo in passi"
                    :key="passo.chiave"
                    :data-passo="passo.chiave"
                    class="flex items-start gap-3 py-2.5"
                >
                    <span
                        aria-hidden="true"
                        class="flex size-6 shrink-0 items-center justify-center rounded-full border-2 border-border text-xs font-bold text-muted-foreground tabular-nums"
                    >
                        {{ passo.numero }}
                    </span>
                    <div class="min-w-0">
                        <p class="text-sm font-semibold text-foreground">
                            {{ passo.titolo }}
                        </p>
                        <p class="text-[13px] text-muted-foreground">
                            {{ passo.testo }}
                        </p>
                    </div>
                </div>
            </div>

            <div v-else data-fatti class="grid grid-cols-1 gap-y-2.5 sm:grid-cols-3 sm:gap-y-0">
                <div v-if="attivaDal" data-fatto="attiva-dal" class="min-w-0 sm:py-0.5 sm:pr-4">
                    <div class="text-xs text-muted-foreground">
                        {{ trans('portale.accesso.due_passaggi.attiva_dal') }}
                    </div>
                    <div data-campo="attiva-dal" class="mt-[3px] text-sm font-semibold text-foreground tabular-nums">
                        {{ attivaDal }}
                    </div>
                </div>

                <div
                    data-fatto="ogni-accesso"
                    :class="[
                        'min-w-0 sm:py-0.5',
                        attivaDal ? 'sm:border-l sm:border-slate-100 sm:px-4 dark:sm:border-neutral-800' : 'sm:pr-4',
                    ]"
                >
                    <div class="text-xs text-muted-foreground">
                        {{ trans('portale.accesso.due_passaggi.ogni_accesso') }}
                    </div>
                    <div class="mt-[3px] text-sm font-semibold text-foreground">
                        {{ trans('portale.accesso.due_passaggi.ogni_accesso_valore') }}
                    </div>
                </div>

                <div
                    data-fatto="codici"
                    class="min-w-0 sm:border-l sm:border-slate-100 sm:px-4 sm:py-0.5 dark:sm:border-neutral-800"
                >
                    <div class="text-xs text-muted-foreground">
                        {{ trans('portale.accesso.due_passaggi.codici') }}
                    </div>
                    <div class="mt-[3px] text-sm font-semibold text-foreground">
                        {{ transChoice('portale.accesso.due_passaggi.codici_valore', duePassaggi.codici_rimasti) }}
                    </div>
                </div>
            </div>
        </div>

        <div
            class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 px-[18px] py-2.5 dark:border-neutral-800"
        >
            <template v-if="!duePassaggi.attiva">
                <span data-campo="nota" class="text-xs text-muted-foreground">
                    {{ trans('portale.accesso.due_passaggi.nota') }}
                </span>

                <button
                    type="button"
                    data-azione="attiva"
                    class="inline-flex h-[30px] cursor-pointer items-center justify-center rounded-lg bg-primary px-2.5 text-xs font-semibold whitespace-nowrap text-primary-foreground shadow-2xs transition-colors hover:bg-primary/90"
                    @click="apriAttiva"
                >
                    {{ trans('portale.accesso.due_passaggi.attiva') }}
                </button>
            </template>

            <template v-else>
                <button
                    type="button"
                    data-azione="nuovi-codici"
                    class="inline-flex h-[30px] cursor-pointer items-center justify-center rounded-lg border border-neutral-300 bg-card px-2.5 text-xs font-medium whitespace-nowrap text-slate-700 shadow-2xs transition-colors hover:bg-muted/60 dark:text-neutral-200 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700"
                    @click="apriNuoviCodici"
                >
                    {{ trans('portale.accesso.due_passaggi.nuovi_codici') }}
                </button>

                <button
                    type="button"
                    data-azione="disattiva"
                    class="cursor-pointer text-[13px] font-medium whitespace-nowrap text-destructive underline-offset-3 hover:underline"
                    @click="apriDisattiva"
                >
                    {{ trans('portale.accesso.due_passaggi.disattiva') }}
                </button>
            </template>
        </div>

        <FinestraDuePassaggi
            :open="finestraDueAperta"
            :due-passaggi="duePassaggi"
            :modo="modoFinestra"
            @update:open="finestraDueAperta = $event"
        />

        <FinestraDisattiva
            :open="finestraDisattivaAperta"
            :due-passaggi="duePassaggi"
            @update:open="finestraDisattivaAperta = $event"
        />
    </section>
</template>
