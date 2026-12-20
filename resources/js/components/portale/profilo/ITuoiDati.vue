<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, ref } from 'vue';
import { trans } from 'laravel-vue-i18n';
import { classiDelBadge } from '@/lib/portale/casa';
import { annullaLaRichiesta, CLASSE_ELIMINA_ACCOUNT } from '@/lib/portale/profilo';
import { giornoCorto } from '@/lib/portale/segnalazioni';
import type { RichiestaDiEliminazione } from '@/types/portale';

defineOptions({
    name: 'ITuoiDati',
});

const props = defineProps<{
    eliminazione: RichiestaDiEliminazione;
    oggi: string;
}>();

const emit = defineEmits<{
    (e: 'elimina'): void;
}>();

const inCorso = ref(false);

const testoRichiesta = computed(() =>
    props.eliminazione.chiesta_il
        ? trans('portale.persona.dati.richiesta', {
              giorno: giornoCorto(props.eliminazione.chiesta_il, props.oggi),
          })
        : '',
);

function annullaRichiesta(): void {
    if (inCorso.value || !props.eliminazione.annulla_url) {
        return;
    }

    inCorso.value = true;

    annullaLaRichiesta(props.eliminazione.annulla_url, {
        onFinish: () => {
            inCorso.value = false;
        },
    });
}
</script>

<template>
    <section data-riquadro="dati" class="min-w-0 rounded-xl border border-border bg-card">
        <div class="border-b border-slate-100 px-[18px] py-3.5 dark:border-neutral-800">
            <h3 class="text-[15px] font-semibold text-foreground">
                {{ trans('portale.persona.dati.titolo') }}
            </h3>
            <p class="mt-0.5 text-[13px] text-muted-foreground">
                {{ trans('portale.persona.dati.testo') }}
            </p>
        </div>

        <div class="px-[18px] py-3.5 text-[13px] text-slate-700 dark:text-neutral-300">
            <p>{{ trans('portale.persona.dati.chi') }}</p>

            <div
                v-if="eliminazione.chiesta_il"
                data-campo="richiesta"
                :class="['mt-3 rounded-[10px] border px-3.5 py-2.5 text-[13px]', classiDelBadge('attenzione')]"
            >
                {{ testoRichiesta }}
            </div>
        </div>

        <div
            class="flex items-center justify-between gap-2 border-t border-slate-100 px-[18px] py-2.5 dark:border-neutral-800"
        >
            <button
                v-if="eliminazione.chiesta_il"
                type="button"
                data-azione="annulla-richiesta"
                :disabled="inCorso"
                class="ml-auto inline-flex min-h-8 cursor-pointer items-center justify-center rounded-lg border border-neutral-300 bg-card px-3 text-[13px] font-medium whitespace-nowrap text-foreground shadow-2xs transition-colors hover:bg-muted/60 disabled:cursor-not-allowed disabled:opacity-50 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700"
                @click="annullaRichiesta"
            >
                {{ trans('portale.persona.dati.annulla') }}
            </button>

            <button
                v-else
                type="button"
                data-azione="elimina-account"
                :class="CLASSE_ELIMINA_ACCOUNT"
                @click="emit('elimina')"
            >
                {{ trans('portale.persona.dati.elimina') }}
            </button>
        </div>
    </section>
</template>
