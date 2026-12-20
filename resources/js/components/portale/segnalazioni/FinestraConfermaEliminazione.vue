<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { Trash2, X } from 'lucide-vue-next';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { FILA_PULSANTI, ICONA, PULSANTE_CHIARO, PULSANTE_ROSSO } from '@/lib/finestre/pulsanti';

defineOptions({
    name: 'FinestraConfermaEliminazione',
});

const props = withDefaults(
    defineProps<{
        open: boolean;
        finestra: string;
        tipo: 'file' | 'commento';
        titolo: string;
        testo?: string | null;
        confermaTesto: string;
        annullaTesto: string;
        azioneConferma: string;
        azioneAnnulla: string;
        inCorso?: boolean;
    }>(),
    {
        testo: null,
        inCorso: false,
    },
);

const emit = defineEmits<{
    (e: 'update:open', valore: boolean): void;
    (e: 'conferma'): void;
}>();

function onAggiornaApertura(valore: boolean): void {
    if (!valore && props.inCorso) {
        return;
    }
    emit('update:open', valore);
}

function annulla(): void {
    if (props.inCorso) {
        return;
    }
    emit('update:open', false);
}
</script>

<template>
    <Dialog :open="open" @update:open="onAggiornaApertura">
        <DialogContent
            :data-finestra="finestra"
            :data-conferma-file="tipo === 'file' ? '' : undefined"
            :data-conferma="tipo === 'commento' ? '' : undefined"
            class="top-[8vh] flex max-h-[85vh] translate-y-0 flex-col gap-0 overflow-hidden p-0 sm:max-w-[440px]"
            @open-auto-focus.prevent
        >
            <DialogHeader class="border-b border-slate-100 px-5 pt-4 pr-12 pb-3.5 text-left dark:border-neutral-800">
                <DialogTitle>
                    {{ titolo }}
                </DialogTitle>
                <DialogDescription
                    v-if="testo"
                    class="mt-1 line-clamp-4 text-[13px] whitespace-pre-line text-muted-foreground"
                >
                    {{ testo }}
                </DialogDescription>
            </DialogHeader>

            <div :class="[FILA_PULSANTI, 'bg-card px-5 py-3.5']">
                <button type="button" :data-azione="azioneConferma" :disabled="inCorso" :class="PULSANTE_ROSSO" @click="emit('conferma')">
                    <Trash2 :class="ICONA" aria-hidden="true" />
                    <span>{{ confermaTesto }}</span>
                </button>
                <button type="button" :data-azione="azioneAnnulla" :disabled="inCorso" :class="PULSANTE_CHIARO" @click="annulla">
                    <X :class="ICONA" aria-hidden="true" />
                    <span>{{ annullaTesto }}</span>
                </button>
            </div>
        </DialogContent>
    </Dialog>
</template>
