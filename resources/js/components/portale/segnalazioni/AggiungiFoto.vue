<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { ref } from 'vue';
import { Camera, Upload } from 'lucide-vue-next';
import { trans } from 'laravel-vue-i18n';
import { pesoDelFile } from '@/lib/portale/bacheca';
import { aggiungiLeFoto, divideIFile } from '@/lib/portale/segnalazioni';
import type { AggiungiFoto } from '@/types/portale';

defineOptions({
    name: 'AggiungiFoto',
});

const props = defineProps<{
    aggiungiFoto: AggiungiFoto;
}>();

const emit = defineEmits<{
    /** Le frasi sui file che non sono stati aggiunti, una per file (Coda 1238); vuoto quando si sceglie di nuovo. */
    (e: 'rifiutati', frasi: string[]): void;
}>();

const inCorso = ref(false);

function onSceglieFile(evento: Event): void {
    const bersaglio = evento.target as HTMLInputElement | null;
    const selezionati = Array.from(bersaglio?.files ?? []);
    if (bersaglio) {
        bersaglio.value = '';
    }

    if (selezionati.length === 0 || props.aggiungiFoto.rimaste <= 0 || inCorso.value) {
        return;
    }

    const { buoni, rifiutati } = divideIFile(selezionati, props.aggiungiFoto);
    const frasi = rifiutati.map((voce) =>
        voce.motivo === 'peso'
            ? trans('portale.segnalazioni.scheda.file_troppo_grande', { nome: voce.nome, peso: pesoDelFile(voce.peso, true), limite: props.aggiungiFoto.limite })
            : trans('portale.segnalazioni.scheda.file_di_un_altro_tipo', { nome: voce.nome }),
    );
    if (buoni.length > props.aggiungiFoto.rimaste) {
        frasi.push(trans('portale.segnalazioni.finestra.troppe', { massimo: props.aggiungiFoto.rimaste }));
    }
    emit('rifiutati', frasi);
    if (buoni.length === 0) {
        return;
    }

    const file = buoni.slice(0, props.aggiungiFoto.rimaste);
    inCorso.value = true;

    aggiungiLeFoto(props.aggiungiFoto.carica_url, file, {
        // Ciò che decide solo il server: un file che non è quello che dice il suo nome, lo spazio dello studio finito.
        onError: (errori) => emit('rifiutati', [...frasi, ...new Set(Object.values(errori) as string[])]),
        onFinish: () => {
            inCorso.value = false;
        },
    });
}
</script>

<template>
    <div data-aggiungi class="flex w-full flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center">
        <label
            data-azione="scatta"
            :class="[
                'hidden h-8 w-full cursor-pointer items-center justify-center gap-1.5 rounded-lg border border-neutral-300 bg-card px-3 text-[13px] font-medium whitespace-nowrap text-slate-700 shadow-2xs transition-colors hover:bg-muted/60 pointer-coarse:inline-flex sm:h-[30px] sm:w-auto sm:px-2.5 sm:text-xs dark:text-neutral-200 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700',
                inCorso ? 'pointer-events-none opacity-50' : '',
            ]"
        >
            <Camera class="size-3.5 shrink-0" aria-hidden="true" />
            <span>{{ trans('portale.segnalazioni.scheda.scatta') }}</span>
            <input
                type="file"
                accept="image/*"
                capture="environment"
                :disabled="inCorso"
                class="sr-only"
                @change="onSceglieFile"
            />
        </label>

        <label
            data-azione="aggiungi-file"
            :class="[
                'inline-flex h-8 w-full cursor-pointer items-center justify-center gap-1.5 rounded-lg border border-neutral-300 bg-card px-3 text-[13px] font-medium whitespace-nowrap text-slate-700 shadow-2xs transition-colors hover:bg-muted/60 sm:h-[30px] sm:w-auto sm:px-2.5 sm:text-xs dark:text-neutral-200 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700',
                inCorso ? 'pointer-events-none opacity-50' : '',
            ]"
        >
            <Upload class="size-3.5 shrink-0" aria-hidden="true" />
            <span>{{ trans('portale.segnalazioni.scheda.aggiungi_file') }}</span>
            <input
                type="file"
                accept="image/*,application/pdf"
                multiple
                :disabled="inCorso"
                class="sr-only"
                @change="onSceglieFile"
            />
        </label>

        <span data-campo="ancora" class="text-xs text-muted-foreground tabular-nums sm:ml-auto">
            {{
                trans('portale.segnalazioni.scheda.ancora', {
                    rimaste: aggiungiFoto.rimaste,
                    limite: aggiungiFoto.limite,
                })
            }}
        </span>
    </div>
</template>
