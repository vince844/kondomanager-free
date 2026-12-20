<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { trans } from 'laravel-vue-i18n';
import { X } from 'lucide-vue-next';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { FILA_PULSANTI, ICONA, PULSANTE_CHIARO, PULSANTE_ROSSO } from '@/lib/finestre/pulsanti';
import { aggiornaIDuePassaggi, confermaLaPassword, disattivaIDuePassaggi } from '@/lib/portale/duePassaggi';
import type { DuePassaggi } from '@/types/portale';

defineOptions({
    name: 'FinestraDisattiva',
});

const props = defineProps<{
    open: boolean;
    duePassaggi: DuePassaggi;
}>();

const emit = defineEmits<{
    (e: 'update:open', value: boolean): void;
}>();

const password = ref('');
const inCorso = ref(false);
const errore = ref<string | null>(null);
let generazione = 0;

watch(
    () => props.open,
    () => {
        generazione += 1;
        password.value = '';
        inCorso.value = false;
        errore.value = null;
    },
    { immediate: true },
);

const puoDisattivare = computed(() => !inCorso.value && password.value !== '');

function chiudi(): void {
    emit('update:open', false);
}

async function confermaDisattivazione(): Promise<void> {
    if (!puoDisattivare.value) {
        return;
    }

    const turno = generazione;
    inCorso.value = true;
    errore.value = null;

    const esitoPassword = await confermaLaPassword(props.duePassaggi.password_url, password.value);
    if (turno !== generazione) {
        return;
    }

    if (!esitoPassword.ok) {
        errore.value = esitoPassword.messaggio ?? trans('portale.due_passaggi.errore');
        inCorso.value = false;
        return;
    }

    const esitoDisattiva = await disattivaIDuePassaggi(props.duePassaggi.disattiva_url);
    if (turno !== generazione) {
        return;
    }

    if (!esitoDisattiva.ok) {
        if (esitoDisattiva.motivo === 'password') {
            password.value = '';
            errore.value = trans('portale.due_passaggi.password_scaduta');
        } else {
            errore.value = esitoDisattiva.messaggio ?? trans('portale.due_passaggi.errore');
        }
        inCorso.value = false;
        return;
    }

    inCorso.value = false;
    aggiornaIDuePassaggi();
    emit('update:open', false);
}
</script>

<template>
    <Dialog :open="open" @update:open="(v) => emit('update:open', v)">
        <DialogContent
            data-finestra="disattiva"
            class="top-[8vh] flex max-h-[85vh] translate-y-0 flex-col gap-0 overflow-hidden p-0 sm:max-w-[480px]"
            @open-auto-focus.prevent
        >
            <DialogHeader class="border-b border-slate-100 px-5 pt-4 pr-12 pb-3 text-left dark:border-neutral-800">
                <DialogTitle>
                    {{ trans('portale.due_passaggi.disattiva.titolo') }}
                </DialogTitle>
                <DialogDescription class="text-[13px] text-muted-foreground">
                    {{ trans('portale.due_passaggi.disattiva.sottotitolo') }}
                </DialogDescription>
            </DialogHeader>

            <form class="flex min-h-0 flex-1 flex-col" @submit.prevent="confermaDisattivazione">
                <div class="min-h-0 flex-1 overflow-y-auto px-5 pb-3.5 text-sm">
                    <section data-gruppo="password" class="py-3.5">
                        <label
                            for="disattiva-due-passaggi-password"
                            class="mb-1 block text-[13px] font-medium text-slate-700 dark:text-neutral-300"
                        >
                            {{ trans('portale.due_passaggi.disattiva.password') }}
                        </label>

                        <input
                            id="disattiva-due-passaggi-password"
                            v-model="password"
                            type="password"
                            autocomplete="current-password"
                            data-campo="password"
                            class="h-9 w-full rounded-lg border border-border bg-card px-3 text-[13px] text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
                        />

                        <p v-if="errore" data-errore="password" class="mt-1.5 text-xs text-destructive">
                            {{ errore }}
                        </p>
                    </section>
                </div>

                <div
                    data-riepilogo
                    class="flex flex-wrap items-center justify-between gap-3 border-t border-border bg-card px-5 pt-3 pb-4"
                >
                    <p class="min-w-0 flex-1 basis-full text-[13px] text-slate-700 sm:basis-0 dark:text-neutral-300">
                        {{ trans('portale.due_passaggi.disattiva.riepilogo_prima') }}
                        <b class="font-semibold text-foreground">{{
                            trans('portale.due_passaggi.disattiva.riepilogo_grassetto')
                        }}</b
                        >{{ trans('portale.due_passaggi.disattiva.riepilogo_dopo') }}
                    </p>

                    <div :class="[FILA_PULSANTI, 'w-full sm:w-auto']">
                        <button type="submit" data-azione="disattiva" :disabled="!puoDisattivare" :class="PULSANTE_ROSSO">
                            <span>{{ trans('portale.due_passaggi.disattiva.conferma') }}</span>
                        </button>
                        <button type="button" data-azione="annulla" :class="PULSANTE_CHIARO" @click="chiudi">
                            <X :class="ICONA" aria-hidden="true" />
                            <span>{{ trans('portale.due_passaggi.disattiva.annulla') }}</span>
                        </button>
                    </div>
                </div>
            </form>
        </DialogContent>
    </Dialog>
</template>
