<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Il campo per scrivere un commento, come nel pannello dello studio (`components/commenti/FormCommento.vue`): chiuso è una riga tratteggiata con
 * l'icona e «Scrivi un commento…»; un clic lo apre con il cursore nel campo, sotto la nota di chi lo legge, «Annulla» e «Manda». Sta dentro il
 * `<form>` di chi lo usa: «Manda» lo invia, e chi lo usa lo richiude quando il server ha risposto bene.
 */
import { nextTick, ref } from 'vue';
import { trans } from 'laravel-vue-i18n';
import { MessageSquarePlus } from 'lucide-vue-next';

defineOptions({
    name: 'ScriviUnCommento',
});

const testo = defineModel<string>({ required: true });
const aperto = defineModel<boolean>('aperto', { required: true });

defineProps<{
    segnaposto: string;
    testoManda: string;
    /** «Manda» si può premere: il testo non è vuoto e nessun invio è in corso. */
    puoMandare: boolean;
    errore: string | null;
}>();

const emit = defineEmits<{
    scrive: [];
}>();

const campo = ref<HTMLTextAreaElement | null>(null);

function apri(): void {
    aperto.value = true;
    nextTick(() => campo.value?.focus());
}

function annulla(): void {
    testo.value = '';
    aperto.value = false;
}

// Ctrl+Invio (Cmd+Invio sul Mac) manda, come nello studio; Invio da solo va a capo.
function mandaConIlComando(evento: KeyboardEvent): void {
    if (!evento.ctrlKey && !evento.metaKey) {
        return;
    }

    evento.preventDefault();
    campo.value?.form?.requestSubmit();
}
</script>

<template>
    <div data-scrivi-commento>
        <button
            v-if="!aperto"
            type="button"
            data-azione="scrivi-commento"
            class="flex w-full cursor-text items-center gap-3 rounded-lg border border-dashed border-border bg-card px-4 py-3 text-left text-sm text-muted-foreground transition-colors hover:border-foreground/30 hover:text-foreground"
            @click="apri"
        >
            <MessageSquarePlus class="size-4 shrink-0" aria-hidden="true" />
            <span>{{ segnaposto }}</span>
        </button>

        <div v-else class="overflow-hidden rounded-lg border border-border bg-card shadow-sm transition-colors focus-within:border-foreground/40">
            <textarea
                ref="campo"
                v-model="testo"
                rows="3"
                data-campo="commento"
                :placeholder="segnaposto"
                :aria-label="segnaposto"
                class="block w-full resize-none border-0 bg-transparent px-4 pt-3 pb-2 text-sm text-foreground outline-none placeholder:text-muted-foreground"
                @input="emit('scrive')"
                @keydown.enter="mandaConIlComando"
                @keydown.esc="annulla"
            />
            <div class="flex flex-col gap-2 border-t border-border/70 bg-muted/30 px-4 py-2 sm:flex-row sm:items-center sm:justify-between">
                <div class="min-w-0 text-xs text-muted-foreground"><slot name="nota" /></div>
                <div class="flex shrink-0 justify-end gap-2">
                    <button
                        type="button"
                        data-azione="annulla-commento"
                        class="inline-flex h-[30px] cursor-pointer items-center justify-center rounded-lg border border-neutral-300 bg-card px-2.5 text-xs font-medium whitespace-nowrap text-foreground shadow-2xs transition-colors hover:bg-muted/60 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700"
                        @click="annulla"
                    >
                        {{ trans('portale.segnalazioni.scheda.annulla') }}
                    </button>
                    <button
                        type="submit"
                        data-azione="manda"
                        :disabled="!puoMandare"
                        class="inline-flex h-[30px] cursor-pointer items-center justify-center rounded-lg bg-primary px-3 text-xs font-semibold whitespace-nowrap text-primary-foreground shadow-2xs transition-colors hover:bg-primary/90 disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        {{ testoManda }}
                    </button>
                </div>
            </div>
        </div>

        <p v-if="errore" data-errore="corpo" class="mt-1.5 text-xs text-destructive">{{ errore }}</p>
    </div>
</template>
