<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, watch } from 'vue';
import { ChevronLeft, ChevronRight, Download, ExternalLink, X } from 'lucide-vue-next';
import { trans } from 'laravel-vue-i18n';
import { DialogClose, DialogContent, DialogDescription, DialogOverlay, DialogPortal, DialogRoot, DialogTitle } from 'reka-ui';
import { CLASSE_ATTESA_SUL_NERO, chiEPesoDelFile } from '@/lib/portale/commenti';
import type { FotoDellaSegnalazione } from '@/types/portale';

/*
 * Il visore delle foto della segnalazione, come quello degli allegati dello studio (`AllegatiRiquadro.vue`; Vincenzo, 19/12, decisione 1534):
 * la foto grande sul fondo scuro, in alto il nome, chi l'ha caricata e il peso, «Scarica», la scheda nuova e la X; le frecce ai lati e le
 * miniature in basso quando le foto sono più d'una. Le frecce della tastiera passano da una all'altra, Esc chiude. È una finestra della
 * libreria (`reka-ui`): il fuoco resta dentro e la pagina sotto non scorre.
 */
defineOptions({
    name: 'VisoreDelleFoto',
});

const props = defineProps<{
    /** Solo le immagini, nell'ordine della griglia. */
    foto: FotoDellaSegnalazione[];
}>();

/** La foto aperta, per posizione; `null` a visore chiuso. */
const indice = defineModel<number | null>('indice', { required: true });

const totale = computed(() => props.foto.length);
const voce = computed(() => (indice.value === null ? null : (props.foto[indice.value] ?? null)));
const sotto = computed(() => (voce.value ? chiEPesoDelFile(voce.value) : ''));

function vai(passo: number): void {
    if (indice.value === null || totale.value <= 1) {
        return;
    }
    indice.value = (indice.value + passo + totale.value) % totale.value;
}

function chiudi(): void {
    indice.value = null;
}

// Una foto eliminata mentre il visore è aperto: si resta sull'ultima, o si chiude se non ce ne sono più.
watch(totale, (quante) => {
    if (indice.value === null) {
        return;
    }
    if (quante === 0) {
        indice.value = null;
    } else if (indice.value >= quante) {
        indice.value = quante - 1;
    }
});

const CLASSE_TASTO =
    'inline-flex h-[30px] cursor-pointer items-center justify-center gap-1.5 rounded-lg border border-white/15 bg-white/10 text-xs font-medium text-white transition-colors hover:bg-white/20';
const CLASSE_FRECCIA =
    'absolute z-10 inline-flex size-9 cursor-pointer items-center justify-center rounded-full border border-white/15 bg-black/55 text-white transition-colors hover:bg-black/80';
</script>

<template>
    <DialogRoot :open="voce !== null" @update:open="(aperto: boolean) => { if (!aperto) chiudi(); }">
        <DialogPortal>
            <DialogOverlay class="fixed inset-0 z-50 bg-black/90 backdrop-blur-xs" />
            <DialogContent
                v-if="voce"
                data-finestra="foto"
                class="fixed inset-0 z-50 flex flex-col text-white outline-none"
                @keydown.left.prevent="vai(-1)"
                @keydown.right.prevent="vai(1)"
            >
                <div class="flex items-center justify-between gap-3 border-b border-white/10 px-4 py-3">
                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <DialogTitle data-campo="nome" class="truncate text-sm font-semibold text-white" :title="voce.nome">
                                {{ voce.nome }}
                            </DialogTitle>
                            <span
                                v-if="voce.in_attesa"
                                data-foto-in-attesa
                                :class="['shrink-0 rounded-md border px-2 py-0.5 text-xs font-medium', CLASSE_ATTESA_SUL_NERO]"
                            >
                                {{ trans('portale.segnalazioni.scheda.in_attesa') }}
                            </span>
                        </div>
                        <p data-campo="chi" class="mt-0.5 truncate text-xs text-white/70 tabular-nums">
                            <span v-if="totale > 1" data-campo="posizione">{{ (indice ?? 0) + 1 }} / {{ totale }}</span>
                            <template v-if="totale > 1 && sotto"> · </template>{{ sotto }}
                        </p>
                        <DialogDescription class="sr-only">{{ trans('portale.segnalazioni.visore.descrizione') }}</DialogDescription>
                    </div>

                    <div class="flex shrink-0 items-center gap-1.5">
                        <a
                            v-if="voce.scarica_url"
                            :href="voce.scarica_url"
                            data-azione="scarica-foto"
                            :title="trans('portale.segnalazioni.visore.scarica')"
                            :class="[CLASSE_TASTO, 'px-2.5']"
                        >
                            <Download class="size-3.5 shrink-0" aria-hidden="true" />
                            <span class="sr-only sm:not-sr-only">{{ trans('portale.segnalazioni.visore.scarica') }}</span>
                        </a>
                        <a
                            :href="voce.apri_url"
                            target="_blank"
                            rel="noopener"
                            data-azione="apri-in-una-scheda"
                            :title="trans('portale.segnalazioni.visore.apri_scheda')"
                            :aria-label="trans('portale.segnalazioni.visore.apri_scheda')"
                            :class="[CLASSE_TASTO, 'w-[30px]']"
                        >
                            <ExternalLink class="size-3.5 shrink-0" aria-hidden="true" />
                        </a>
                        <DialogClose
                            data-azione="chiudi-foto"
                            :title="trans('portale.segnalazioni.visore.chiudi')"
                            :aria-label="trans('portale.segnalazioni.visore.chiudi')"
                            :class="[CLASSE_TASTO, 'w-[30px]']"
                        >
                            <X class="size-4 shrink-0" aria-hidden="true" />
                        </DialogClose>
                    </div>
                </div>

                <!-- Un clic sul fondo, fuori dalla foto, chiude come nello studio. -->
                <div data-fondo class="relative flex min-h-0 flex-1 items-center justify-center p-4 sm:p-8" @click.self="chiudi">
                    <button
                        v-if="totale > 1"
                        type="button"
                        data-azione="foto-precedente"
                        :aria-label="trans('portale.segnalazioni.visore.precedente')"
                        :class="[CLASSE_FRECCIA, 'left-3 sm:left-5']"
                        @click="vai(-1)"
                    >
                        <ChevronLeft class="size-5" aria-hidden="true" />
                    </button>

                    <img
                        :key="voce.id"
                        data-foto-grande
                        :src="voce.apri_url"
                        :alt="voce.nome"
                        class="max-h-full max-w-full rounded-lg object-contain shadow-2xl select-none"
                    />

                    <button
                        v-if="totale > 1"
                        type="button"
                        data-azione="foto-successiva"
                        :aria-label="trans('portale.segnalazioni.visore.successiva')"
                        :class="[CLASSE_FRECCIA, 'right-3 sm:right-5']"
                        @click="vai(1)"
                    >
                        <ChevronRight class="size-5" aria-hidden="true" />
                    </button>
                </div>

                <div v-if="totale > 1" data-miniature class="flex items-center justify-center gap-2 overflow-x-auto border-t border-white/10 px-4 py-2.5">
                    <button
                        v-for="(foto, posto) in props.foto"
                        :key="foto.id"
                        type="button"
                        :data-miniatura="foto.id"
                        :aria-label="foto.nome"
                        :aria-current="posto === indice ? 'true' : undefined"
                        :class="[
                            'relative h-10 w-14 shrink-0 cursor-pointer overflow-hidden rounded-md border transition-all',
                            posto === indice ? 'border-white ring-2 ring-white/80' : 'border-white/20 opacity-60 hover:opacity-100',
                        ]"
                        @click="indice = posto"
                    >
                        <img :src="foto.anteprima_url ?? foto.apri_url" alt="" class="size-full object-cover" />
                    </button>
                </div>
            </DialogContent>
        </DialogPortal>
    </DialogRoot>
</template>
