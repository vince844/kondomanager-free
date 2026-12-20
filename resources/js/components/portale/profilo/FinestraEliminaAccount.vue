<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { trans } from 'laravel-vue-i18n';
import { Check, X } from 'lucide-vue-next';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { FILA_PULSANTI, ICONA, PULSANTE_CHIARO, PULSANTE_SCURO } from '@/lib/finestre/pulsanti';
import { chiediDiEliminare } from '@/lib/portale/profilo';

defineOptions({
    name: 'FinestraEliminaAccount',
});

const props = defineProps<{
    open: boolean;
    mandaUrl: string;
}>();

const emit = defineEmits<{
    (e: 'update:open', value: boolean): void;
}>();

const password = ref('');
const inCorso = ref(false);
const errori = ref<Record<string, string>>({});

watch(
    () => props.open,
    () => {
        password.value = '';
        inCorso.value = false;
        errori.value = {};
    },
    { immediate: true },
);

const puoEliminare = computed(() => !inCorso.value && password.value !== '');

function chiudi(): void {
    emit('update:open', false);
}

function confermaEliminazione(): void {
    if (!puoEliminare.value) {
        return;
    }

    inCorso.value = true;
    errori.value = {};

    chiediDiEliminare(props.mandaUrl, password.value, {
        onSuccess: () => {
            emit('update:open', false);
        },
        onError: (err) => {
            errori.value = { ...(err as Record<string, string>) };
        },
        onFinish: () => {
            inCorso.value = false;
        },
    });
}
</script>

<template>
    <Dialog :open="open" @update:open="(v) => emit('update:open', v)">
        <DialogContent
            data-finestra="elimina-account"
            class="top-[8vh] flex max-h-[85vh] translate-y-0 flex-col gap-0 overflow-hidden p-0 sm:max-w-[480px]"
            @open-auto-focus.prevent
        >
            <DialogHeader class="border-b border-slate-100 px-5 pt-4 pr-12 pb-3 text-left dark:border-neutral-800">
                <DialogTitle>
                    {{ trans('portale.persona.elimina.titolo') }}
                </DialogTitle>
                <DialogDescription class="text-[13px] text-muted-foreground">
                    {{ trans('portale.persona.elimina.sottotitolo') }}
                </DialogDescription>
            </DialogHeader>

            <form class="flex min-h-0 flex-1 flex-col" @submit.prevent="confermaEliminazione">
                <div class="min-h-0 flex-1 overflow-y-auto px-5 pb-3.5 text-sm">
                    <section data-gruppo="password" class="py-3.5">
                        <label
                            for="elimina-account-password"
                            class="mb-1 block text-[13px] font-medium text-slate-700 dark:text-neutral-300"
                        >
                            {{ trans('portale.persona.elimina.password') }}
                        </label>

                        <input
                            id="elimina-account-password"
                            v-model="password"
                            type="password"
                            autocomplete="current-password"
                            data-campo="password"
                            class="h-9 w-full rounded-lg border border-border bg-card px-3 text-[13px] text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
                        />

                        <p v-if="errori.password" data-errore="password" class="mt-1.5 text-xs text-destructive">
                            {{ errori.password }}
                        </p>
                    </section>
                </div>

                <div
                    data-riepilogo
                    class="flex flex-wrap items-center justify-between gap-3 border-t border-border bg-card px-5 pt-3 pb-4"
                >
                    <p class="min-w-0 flex-1 basis-full text-[13px] text-slate-700 sm:basis-0 dark:text-neutral-300">
                        {{ trans('portale.persona.elimina.riepilogo') }}
                    </p>

                    <div :class="[FILA_PULSANTI, 'w-full sm:w-auto']">
                        <!-- Una richiesta allo studio, non un'eliminazione (decisione 709): l'azione nera, non rossa. -->
                        <button type="submit" data-azione="elimina" :disabled="!puoEliminare" :class="PULSANTE_SCURO">
                            <Check :class="ICONA" aria-hidden="true" />
                            <span>{{ trans('portale.persona.elimina.conferma') }}</span>
                        </button>
                        <button type="button" data-azione="annulla" :class="PULSANTE_CHIARO" @click="chiudi">
                            <X :class="ICONA" aria-hidden="true" />
                            <span>{{ trans('portale.persona.elimina.annulla') }}</span>
                        </button>
                    </div>
                </div>
            </form>
        </DialogContent>
    </Dialog>
</template>
