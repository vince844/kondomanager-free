<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La domanda di un evento che si ripete, prima di modificarlo o eliminarlo (decisione 935): quale data, con il giorno
 * detto. Le scelte sono quelle che il server conosce (`EventoController::update` e `eliminaEvento`): per modificare
 * «solo questa data» o «tutta la serie»; per eliminare anche «questa e quelle dopo», che c'era già e resta. Dal calendario anche
 * per spostare (Coda 1055): le stesse due scelte del modificare, con `quando` che dice dove è stato lasciato l'evento.
 */
import { computed, ref, watch } from 'vue';
import { CalendarCheck, FilePenLine, Trash2, X } from 'lucide-vue-next';
import {
    AlertDialog,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { comeSiRipete, giornoInFrase } from '@/lib/eventi/agenda';
import type { RigaAgendaStudio } from '@/types/eventi';
import { FILA_PULSANTI, ICONA, PULSANTE_CHIARO, PULSANTE_ROSSO, PULSANTE_SCURO } from '@/lib/finestre/pulsanti';

export type ModoSerie = 'only_this' | 'this_and_future' | 'all';

const props = defineProps<{
    open: boolean;
    evento: RigaAgendaStudio | null;
    azione: 'modifica' | 'elimina' | 'sposta';
    /** Spostando: il momento nuovo, già scritto («Martedì 12 gennaio, 15:30 – 17:30»). */
    quando?: string | null;
}>();

const emit = defineEmits<{
    (e: 'update:open', aperta: boolean): void;
    (e: 'conferma', modo: ModoSerie): void;
}>();

const modo = ref<ModoSerie>('only_this');
watch(
    () => props.open,
    (aperta) => {
        if (aperta) modo.value = 'only_this';
    },
);

const elimina = computed(() => props.azione === 'elimina');
const sposta = computed(() => props.azione === 'sposta');
const giorno = computed(() => (props.evento ? giornoInFrase(props.evento.giorno) : ''));
const serie = computed(() => comeSiRipete(props.evento?.ricorrenza) ?? 'Si ripete');

const titolo = computed(() => {
    if (elimina.value) return `Eliminare «${props.evento?.title ?? ''}»?`;
    return sposta.value ? `Spostare «${props.evento?.title ?? ''}»?` : 'Modifica evento che si ripete';
});

const domanda = computed(() => {
    if (elimina.value) return 'Che cosa si elimina';
    return sposta.value ? 'Che cosa si sposta' : 'Che cosa cambi';
});

const scelte = computed<Array<{ valore: ModoSerie; testo: string; sotto: string }>>(() => {
    const voci: Array<{ valore: ModoSerie; testo: string; sotto: string }> = [
        { valore: 'only_this', testo: `Solo quello di ${giorno.value}`, sotto: 'Le altre date restano come sono.' },
    ];
    if (elimina.value) {
        voci.push({ valore: 'this_and_future', testo: 'Questo e quelli dopo', sotto: 'Restano solo le date prima di questa.' });
        voci.push({ valore: 'all', testo: 'Tutta la serie', sotto: 'Spariscono tutte le date, anche quelle passate.' });
    } else {
        voci.push({
            valore: 'all',
            testo: 'Tutta la serie',
            sotto: sposta.value ? 'Si spostano dello stesso tanto tutte le date, anche quelle passate.' : 'Cambiano tutte le date della serie.',
        });
    }
    return voci;
});
</script>

<template>
    <AlertDialog :open="open" @update:open="(v: boolean) => emit('update:open', v)">
        <AlertDialogContent class="w-[calc(100%-2rem)] max-w-md rounded-lg" data-finestra-serie>
            <AlertDialogHeader class="text-left">
                <AlertDialogTitle>{{ titolo }}</AlertDialogTitle>
                <AlertDialogDescription>
                    {{ serie }}.<template v-if="quando"> Nuova data: {{ quando.charAt(0).toLowerCase() + quando.slice(1) }}.</template> {{ domanda }}?
                </AlertDialogDescription>
            </AlertDialogHeader>

            <div role="radiogroup" :aria-label="domanda" class="space-y-2">
                <label
                    v-for="scelta in scelte"
                    :key="scelta.valore"
                    :data-scelta-serie="scelta.valore"
                    class="flex cursor-pointer items-start gap-2.5 rounded-lg border px-3 py-2.5"
                    :class="modo === scelta.valore ? 'border-foreground ring-1 ring-foreground' : 'border-border'"
                >
                    <input v-model="modo" type="radio" name="serie-evento" :value="scelta.valore" class="mt-0.5 accent-foreground" />
                    <span>
                        <span class="block text-[13px] font-medium text-foreground">{{ scelta.testo }}</span>
                        <span class="block text-xs text-muted-foreground">{{ scelta.sotto }}</span>
                    </span>
                </label>
            </div>

            <div :class="FILA_PULSANTI">
                <button
                    type="button"
                    data-conferma-serie
                    :class="elimina ? PULSANTE_ROSSO : PULSANTE_SCURO"
                    @click="emit('conferma', modo)"
                >
                    <Trash2 v-if="elimina" class="size-3.5 shrink-0" />
                    <CalendarCheck v-else-if="sposta" class="size-3.5 shrink-0" />
                    <FilePenLine v-else class="size-3.5 shrink-0" />
                    <span v-if="elimina">Elimina</span>
                    <span v-else-if="sposta">Sposta</span>
                    <span v-else>Continua</span>
                </button>
                <button
                    type="button"
                    data-annulla-serie
                    :class="PULSANTE_CHIARO"
                    @click="emit('update:open', false)"
                >
                    <X :class="ICONA" aria-hidden="true" />
                    <span>Annulla</span>
                </button>
            </div>
        </AlertDialogContent>
    </AlertDialog>
</template>
