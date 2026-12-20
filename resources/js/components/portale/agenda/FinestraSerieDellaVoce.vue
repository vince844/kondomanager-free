<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * «Modifica» su una data dell'agenda che si ripete (scelta di Vincenzo del 19/12/2026): prima del modulo, la domanda dello studio
 * (`components/eventi/FinestraSerieEvento.vue`, decisione 935) nelle quattro lingue del portale. «Solo quella di …» apre il modulo su quel giorno,
 * «Tutta la serie» su tutte le date. I due indirizzi li manda il server (`modifica_href` e `modifica_serie_href` della voce, con le regole del
 * controller): qui si sceglie e si apre la pagina, niente cifre e niente scritture.
 */
import { router } from '@inertiajs/vue3';
import { getActiveLanguage, trans } from 'laravel-vue-i18n';
import { FilePenLine, X } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { FILA_PULSANTI, ICONA, PULSANTE_CHIARO, PULSANTE_SCURO } from '@/lib/finestre/pulsanti';
import { giornoNellaFrase } from '@/lib/portale/agenda';

type Scelta = 'solo_quella' | 'tutta';

const props = defineProps<{
    open: boolean;
    /** Il titolo della data, per la domanda. */
    titolo: string;
    /** Il giorno della ripetizione su cui si è premuto «Modifica», `AAAA-MM-GG`. */
    giorno: string;
    soloQuellaHref: string;
    tuttaHref: string;
}>();

const emit = defineEmits<{
    (e: 'update:open', aperta: boolean): void;
}>();

// Ogni volta che si apre parte da «Solo quella», come nello studio: la scelta che cambia meno.
const scelta = ref<Scelta>('solo_quella');
watch(
    () => props.open,
    (aperta) => {
        if (aperta) scelta.value = 'solo_quella';
    },
);

const lingua = computed(() => (getActiveLanguage() ?? 'it').slice(0, 2));

const scelte = computed<Array<{ valore: Scelta; testo: string; sotto: string }>>(() => [
    {
        valore: 'solo_quella',
        testo: trans('portale.agenda.serie.solo_quella', { giorno: giornoNellaFrase(props.giorno, lingua.value) }),
        sotto: trans('portale.agenda.serie.solo_sotto'),
    },
    { valore: 'tutta', testo: trans('portale.agenda.serie.tutta'), sotto: trans('portale.agenda.serie.tutta_sotto') },
]);

function continua(): void {
    const href = scelta.value === 'tutta' ? props.tuttaHref : props.soloQuellaHref;
    emit('update:open', false);
    router.visit(href);
}
</script>

<template>
    <Dialog :open="open" @update:open="(v: boolean) => emit('update:open', v)">
        <DialogContent
            data-finestra="serie-della-voce"
            class="top-[8vh] flex max-h-[85vh] translate-y-0 flex-col gap-0 overflow-hidden p-0 sm:max-w-[440px]"
            @open-auto-focus.prevent
        >
            <DialogHeader class="border-b border-slate-100 px-5 pt-4 pr-12 pb-3.5 text-left dark:border-neutral-800">
                <DialogTitle>{{ trans('portale.agenda.serie.titolo') }}</DialogTitle>
                <DialogDescription class="mt-1 text-[13px] text-muted-foreground">
                    {{ trans('portale.agenda.serie.testo', { titolo }) }}
                </DialogDescription>
            </DialogHeader>

            <div role="radiogroup" :aria-label="trans('portale.agenda.serie.titolo')" class="space-y-2 px-5 py-4">
                <label
                    v-for="voce in scelte"
                    :key="voce.valore"
                    :data-scelta-serie="voce.valore"
                    class="flex cursor-pointer items-start gap-2.5 rounded-lg border px-3 py-2.5"
                    :class="scelta === voce.valore ? 'border-foreground ring-1 ring-foreground' : 'border-border'"
                >
                    <input v-model="scelta" type="radio" name="serie-della-voce" :value="voce.valore" class="mt-0.5 accent-foreground" />
                    <span>
                        <span class="block text-[13px] font-medium text-foreground">{{ voce.testo }}</span>
                        <span class="block text-xs text-muted-foreground">{{ voce.sotto }}</span>
                    </span>
                </label>
            </div>

            <div :class="[FILA_PULSANTI, 'bg-card px-5 py-3.5']">
                <button type="button" data-azione="continua-serie" :class="PULSANTE_SCURO" @click="continua">
                    <FilePenLine :class="ICONA" aria-hidden="true" />
                    <span>{{ trans('portale.agenda.serie.continua') }}</span>
                </button>
                <button type="button" data-azione="annulla-serie" :class="PULSANTE_CHIARO" @click="emit('update:open', false)">
                    <X :class="ICONA" aria-hidden="true" />
                    <span>{{ trans('portale.agenda.serie.annulla') }}</span>
                </button>
            </div>
        </DialogContent>
    </Dialog>
</template>
