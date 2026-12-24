<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { ref } from 'vue';
import { Camera, Upload } from 'lucide-vue-next';
import { trans } from 'laravel-vue-i18n';
import { preparaImmagine } from '@/lib/allegati/preparaImmagine';
import { pesoDelFile } from '@/lib/portale/bacheca';
import { aggiungiLeFoto, divideIFile, type FileRifiutato } from '@/lib/portale/segnalazioni';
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

// Le foto si rimpiccioliscono prima di partire, come nello studio (Coda 1269): il peso si guarda dopo, una foto da 22 MB ridotta si può mandare. Una alla volta,
// in fila (decisione 296, F1): una foto da 12 megapixel aperta occupa circa 48 MB. Un file di un altro tipo si scarta prima di aprirlo.
async function preparaIFile(selezionati: File[], scattata: boolean): Promise<{ buoni: File[]; rifiutati: FileRifiutato[]; troppe: boolean }> {
    const buoni: File[] = [];
    const rifiutati: FileRifiutato[] = [];
    let troppe = false;
    for (const voce of selezionati) {
        const formato = divideIFile([voce], { formati: props.aggiungiFoto.formati });
        rifiutati.push(...formato.rifiutati);
        if (formato.buoni.length === 0) {
            continue;
        }
        // Oltre i posti rimasti la foto non parte: si conta senza aprirla, e il suo peso non c'entra.
        if (buoni.length >= props.aggiungiFoto.rimaste) {
            troppe = true;
            continue;
        }
        const peso = divideIFile([await preparaImmagine(voce, { scattata })], props.aggiungiFoto);
        buoni.push(...peso.buoni);
        rifiutati.push(...peso.rifiutati);
    }

    return { buoni, rifiutati, troppe };
}

async function onSceglieFile(evento: Event, scattata = false): Promise<void> {
    const bersaglio = evento.target as HTMLInputElement | null;
    const selezionati = Array.from(bersaglio?.files ?? []);
    if (bersaglio) {
        bersaglio.value = '';
    }

    if (selezionati.length === 0 || props.aggiungiFoto.rimaste <= 0 || inCorso.value) {
        return;
    }

    inCorso.value = true;
    const { buoni, rifiutati, troppe } = await preparaIFile(selezionati, scattata);
    const frasi = rifiutati.map((voce) =>
        voce.motivo === 'peso'
            ? trans('portale.segnalazioni.scheda.file_troppo_grande', { nome: voce.nome, peso: pesoDelFile(voce.peso, true), limite: props.aggiungiFoto.limite })
            : trans('portale.segnalazioni.scheda.file_di_un_altro_tipo', { nome: voce.nome }),
    );
    if (troppe) {
        frasi.push(trans('portale.segnalazioni.finestra.troppe', { massimo: props.aggiungiFoto.rimaste }));
    }
    emit('rifiutati', frasi);
    if (buoni.length === 0) {
        inCorso.value = false;
        return;
    }

    const file = buoni.slice(0, props.aggiungiFoto.rimaste);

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
                @change="onSceglieFile($event, true)"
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
                @change="onSceglieFile($event)"
            />
        </label>

        <span data-campo="ancora" role="status" class="text-xs text-muted-foreground tabular-nums sm:ml-auto">
            {{
                inCorso ? trans('portale.segnalazioni.finestra.un_momento') : trans('portale.segnalazioni.scheda.ancora', {
                    rimaste: aggiungiFoto.rimaste,
                    limite: aggiungiFoto.limite,
                })
            }}
        </span>
    </div>
</template>
