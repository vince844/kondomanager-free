<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Una riga della card «Il logo online» di Impostazioni › Generali (decisione 1341): il «Logo» delle pagine di accesso o l'«Icona» del menu.
 *
 * - Si salva da sola: scelto il file parte subito, e «Togli» lo toglie subito, senza il «Salva impostazioni» della pagina.
 * - Vuota è il riquadro tratteggiato delle stampe, che si tocca per caricare; caricata è l'anteprima su chiaro e su scuro, com'è nelle pagine, con
 *   «Cambia» e «Togli» sotto. L'icona si vede nel riquadro del menu; il logo come sopra la card delle pagine di accesso.
 * - L'errore del server (formato, peso, misura) sta sotto la spiegazione, come nelle stampe.
 */
import { router, usePage } from '@inertiajs/vue3';
import { ImageOff, ImageUp, LoaderCircle, Trash2, Upload } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

const props = defineProps<{
    campo: 'logo_online' | 'icona_online';
    titolo: string;
    spiegazione: string;
    url: string | null;
    limite: string;
}>();

const page = usePage();
const errore = computed(() => (page.props.errors as Record<string, string> | undefined)?.[props.campo] ?? null);
const eIcona = computed(() => props.campo === 'icona_online');
const idCampo = computed(() => `${props.campo.replace('_', '-')}-upload`);
const inCorso = ref(false);
const nonSiApre = ref(false);
watch(
    () => props.url,
    () => {
        nonSiApre.value = false;
    },
);

const input = ref<HTMLInputElement | null>(null);
const svuotaIlCampo = () => {
    if (input.value) input.value.value = '';
};

function carica(evento: Event) {
    const file = (evento.target as HTMLInputElement).files?.[0];
    if (!file) return;
    inCorso.value = true;
    router.post(route('impostazioni.generali.logo-online'), { [props.campo]: file }, {
        forceFormData: true,
        preserveScroll: true,
        onFinish: () => {
            inCorso.value = false;
            svuotaIlCampo();
        },
    });
}

function togli() {
    inCorso.value = true;
    router.post(route('impostazioni.generali.logo-online'), { togli: props.campo }, {
        preserveScroll: true,
        onFinish: () => {
            inCorso.value = false;
        },
    });
}

const DA_CARICARE =
    'group flex h-[118px] w-full cursor-pointer flex-col items-center justify-center gap-1 rounded-lg border border-dashed border-neutral-300 bg-muted/30 px-3 text-center transition-colors hover:border-neutral-500 hover:bg-muted/60 dark:border-border dark:hover:border-neutral-500';
const ICONA_DA_CARICARE =
    'mb-0.5 flex size-8 items-center justify-center rounded-md bg-card text-muted-foreground shadow-2xs ring-1 ring-border transition-colors group-hover:text-foreground';
const AZIONE = 'inline-flex h-[26px] cursor-pointer items-center gap-1 rounded-md px-2 text-xs font-semibold text-foreground transition-colors hover:bg-muted';
const AZIONE_TOGLI = 'text-muted-foreground hover:bg-red-50 hover:text-red-600 dark:hover:bg-red-950/40 dark:hover:text-red-400';
</script>

<template>
    <div class="flex flex-col gap-3 border-t border-border px-4 py-3.5 sm:flex-row sm:items-center sm:justify-between sm:gap-6 md:px-5" :data-impostazione="campo">
        <div class="min-w-0 flex-1">
            <span class="mb-1 block text-sm font-semibold text-foreground">{{ titolo }}</span>
            <p class="text-[13px] leading-snug text-muted-foreground">{{ spiegazione }}</p>
            <p v-if="errore" class="mt-1 text-xs text-red-600 dark:text-red-400" data-errore-immagine>{{ errore }}</p>
        </div>

        <div class="w-full shrink-0 sm:w-[260px]" :data-casella="campo">
            <input :id="idCampo" ref="input" type="file" accept="image/jpeg,image/png" class="hidden" :disabled="inCorso" @change="carica" />

            <div v-if="url" class="overflow-hidden rounded-lg border border-border bg-card shadow-2xs">
                <!-- L'anteprima: a sinistra com'è nel tema chiaro, a destra nel tema scuro. -->
                <div class="grid h-[84px] grid-cols-2" data-anteprima>
                    <div class="flex items-center justify-center bg-slate-50 p-2" data-anteprima-chiara>
                        <template v-if="!nonSiApre">
                            <img
                                v-if="eIcona"
                                :src="url"
                                alt=""
                                class="size-8 rounded-lg bg-white object-contain p-0.5 ring-1 ring-black/10"
                                @error="nonSiApre = true"
                            />
                            <img v-else :src="url" alt="" class="max-h-12 max-w-full object-contain" @error="nonSiApre = true" />
                        </template>
                        <span v-else class="flex flex-col items-center gap-0.5 text-center text-[11px] leading-snug text-neutral-500">
                            <ImageOff class="size-4" aria-hidden="true" />
                            <span class="font-semibold text-neutral-700">L'anteprima non si apre</span>
                        </span>
                    </div>
                    <div class="flex items-center justify-center bg-zinc-950 p-2" data-anteprima-scura>
                        <template v-if="!nonSiApre">
                            <img
                                v-if="eIcona"
                                :src="url"
                                alt=""
                                class="size-8 rounded-lg bg-white object-contain p-0.5 ring-1 ring-white/15"
                            />
                            <img v-else :src="url" alt="" class="max-h-12 max-w-full rounded-lg bg-white object-contain px-2 py-1.5" />
                        </template>
                        <span v-else class="text-[11px] text-zinc-400">Carica di nuovo il file</span>
                    </div>
                </div>
                <div class="flex items-center justify-between gap-2 border-t border-border py-1 pr-1 pl-2.5">
                    <span class="flex min-w-0 items-center gap-1 truncate text-[11px] text-muted-foreground">
                        <LoaderCircle v-if="inCorso" class="size-3 shrink-0 animate-spin" aria-hidden="true" />
                        {{ inCorso ? 'Un momento…' : 'Salvato' }}
                    </span>
                    <span class="flex shrink-0 items-center gap-0.5">
                        <label :for="idCampo" :class="AZIONE" data-azione="cambia"><Upload class="size-3 shrink-0" aria-hidden="true" /> Cambia</label>
                        <button type="button" :class="[AZIONE, AZIONE_TOGLI]" data-azione="togli" :disabled="inCorso" @click="togli">
                            <Trash2 class="size-3 shrink-0" aria-hidden="true" /> Togli
                        </button>
                    </span>
                </div>
            </div>

            <label v-else :for="idCampo" :class="DA_CARICARE" data-azione="carica">
                <span :class="ICONA_DA_CARICARE">
                    <LoaderCircle v-if="inCorso" class="size-4 animate-spin" aria-hidden="true" />
                    <ImageUp v-else class="size-4" aria-hidden="true" />
                </span>
                <span class="text-xs font-semibold text-foreground">{{ inCorso ? 'Un momento…' : eIcona ? 'Carica l’icona' : 'Carica il logo' }}</span>
                <span class="text-[11px] text-muted-foreground">PNG o JPG, fino a {{ limite }}</span>
            </label>
        </div>
    </div>
</template>
