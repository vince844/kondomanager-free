<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed } from 'vue';
import { trans } from 'laravel-vue-i18n';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useAppearance } from '@/composables/useAppearance';
import { useMenuDelPortale } from '@/composables/useMenuDelPortale';
import { PULSANTE_SCURO } from '@/lib/finestre/pulsanti';
import { riepilogoDellAspetto, type PosizioneDelMenu, type TemaDellAspetto } from '@/lib/portale/aspetto';

defineProps<{
    open: boolean;
}>();

const emit = defineEmits<{
    (e: 'update:open', valore: boolean): void;
}>();

const { menu, imposta, ridotta, impostaRidotta } = useMenuDelPortale();
const { appearance, updateAppearance } = useAppearance();

const temaCorrente = computed<TemaDellAspetto>(() => {
    const valore = appearance.value;
    return valore === 'light' || valore === 'dark' || valore === 'system' ? valore : 'system';
});

const chiaviRiepilogo = computed(() => riepilogoDellAspetto(menu.value, temaCorrente.value));

function dividiRiepilogo(testo: string): { prefisso: string; valore: string } {
    const indice = testo.indexOf(' ');
    if (indice === -1) {
        return { prefisso: '', valore: testo };
    }

    return {
        prefisso: testo.slice(0, indice + 1),
        valore: testo.slice(indice + 1),
    };
}

const riepilogoMenu = computed(() => dividiRiepilogo(trans(chiaviRiepilogo.value[0])));
const riepilogoTema = computed(() => dividiRiepilogo(trans(chiaviRiepilogo.value[1])));

function scegliMenu(posizione: PosizioneDelMenu): void {
    imposta(posizione);
}

function scegliBarra(compatta: boolean): void {
    impostaRidotta(compatta);
}

function scegliTema(tema: TemaDellAspetto): void {
    updateAppearance(tema);
}

function classeScelta(attiva: boolean): string {
    return attiva
        ? 'border-foreground ring-1 ring-foreground text-foreground font-semibold'
        : 'border-border text-slate-600 hover:border-slate-300 dark:text-neutral-300 dark:hover:border-neutral-700';
}
</script>

<template>
    <Dialog :open="open" @update:open="(v) => emit('update:open', v)">
        <DialogContent
            data-finestra="aspetto"
            class="top-[8vh] flex max-h-[85vh] translate-y-0 flex-col gap-0 overflow-hidden p-0 sm:max-w-[680px]"
            @open-auto-focus.prevent
        >
            <DialogHeader class="border-b border-slate-100 px-6 pt-5 pr-12 pb-4 text-left dark:border-neutral-800">
                <DialogTitle>{{ trans('portale.aspetto.titolo') }}</DialogTitle>
                <DialogDescription>{{ trans('portale.aspetto.descrizione') }}</DialogDescription>
            </DialogHeader>

            <div class="min-h-0 flex-1 overflow-y-auto px-6 pb-4 text-sm">
                <section class="border-b border-slate-100 py-4 dark:border-neutral-800">
                    <h3 class="mb-3 text-xs font-semibold text-muted-foreground">
                        {{ trans('portale.aspetto.gruppo_menu') }}
                    </h3>
                    <div class="grid grid-cols-2 gap-3.5">
                        <button
                            type="button"
                            data-scelta-menu="alto"
                            :aria-pressed="menu === 'alto' ? 'true' : 'false'"
                            class="cursor-pointer rounded-xl border p-2.5 text-center text-[13px] transition-colors"
                            :class="classeScelta(menu === 'alto')"
                            @click="scegliMenu('alto')"
                        >
                            <div class="mb-2 flex h-[78px] flex-col overflow-hidden rounded-md border bg-slate-50 dark:bg-neutral-950">
                                <div class="h-3 border-b bg-card" />
                                <div class="flex flex-1 flex-col gap-1.5 p-2">
                                    <i class="block h-1.5 w-[70%] rounded-xs bg-slate-200 dark:bg-neutral-800" />
                                    <i class="block h-1.5 w-full rounded-xs bg-slate-200 dark:bg-neutral-800" />
                                    <i class="block h-1.5 w-1/2 rounded-xs bg-slate-200 dark:bg-neutral-800" />
                                </div>
                            </div>
                            <span>{{ trans('portale.aspetto.menu_alto') }}</span>
                        </button>

                        <button
                            type="button"
                            data-scelta-menu="lato"
                            :aria-pressed="menu === 'lato' ? 'true' : 'false'"
                            class="cursor-pointer rounded-xl border p-2.5 text-center text-[13px] transition-colors"
                            :class="classeScelta(menu === 'lato')"
                            @click="scegliMenu('lato')"
                        >
                            <div class="mb-2 flex h-[78px] overflow-hidden rounded-md border bg-slate-50 dark:bg-neutral-950">
                                <div class="w-6 border-r bg-card" />
                                <div class="flex flex-1 flex-col gap-1.5 p-2">
                                    <i class="block h-1.5 w-[70%] rounded-xs bg-slate-200 dark:bg-neutral-800" />
                                    <i class="block h-1.5 w-full rounded-xs bg-slate-200 dark:bg-neutral-800" />
                                    <i class="block h-1.5 w-1/2 rounded-xs bg-slate-200 dark:bg-neutral-800" />
                                </div>
                            </div>
                            <span>{{ trans('portale.aspetto.menu_lato') }}</span>
                        </button>
                    </div>
                    <p class="mt-2.5 text-xs text-muted-foreground">
                        {{ trans('portale.aspetto.aiuto_menu') }}
                    </p>
                </section>

                <section
                    v-if="menu === 'lato'"
                    data-sezione-stile-barra
                    class="border-b border-slate-100 py-4 dark:border-neutral-800"
                >
                    <h3 class="mb-3 text-xs font-semibold text-muted-foreground">
                        {{ trans('portale.aspetto.gruppo_barra') }}
                    </h3>
                    <div class="grid grid-cols-2 gap-3.5">
                        <button
                            type="button"
                            data-scelta-barra="estesa"
                            :aria-pressed="!ridotta ? 'true' : 'false'"
                            class="cursor-pointer rounded-xl border p-2.5 text-center text-[13px] transition-colors"
                            :class="classeScelta(!ridotta)"
                            @click="scegliBarra(false)"
                        >
                            <div class="mb-2 flex h-[78px] overflow-hidden rounded-md border bg-slate-50 dark:bg-neutral-950">
                                <div class="flex w-16 shrink-0 flex-col gap-1.5 border-r bg-card p-2">
                                    <div class="flex items-center gap-1">
                                        <i class="block size-1.5 shrink-0 rounded-[2px] bg-foreground/70" />
                                        <i class="block h-1.5 flex-1 rounded-xs bg-slate-300 dark:bg-neutral-700" />
                                    </div>
                                    <div class="flex items-center gap-1">
                                        <i class="block size-1.5 shrink-0 rounded-[2px] bg-slate-300 dark:bg-neutral-700" />
                                        <i class="block h-1.5 w-4/5 rounded-xs bg-slate-200 dark:bg-neutral-800" />
                                    </div>
                                    <div class="flex items-center gap-1">
                                        <i class="block size-1.5 shrink-0 rounded-[2px] bg-slate-300 dark:bg-neutral-700" />
                                        <i class="block h-1.5 w-3/5 rounded-xs bg-slate-200 dark:bg-neutral-800" />
                                    </div>
                                </div>
                                <div class="flex flex-1 flex-col gap-1.5 p-2">
                                    <i class="block h-1.5 w-[70%] rounded-xs bg-slate-200 dark:bg-neutral-800" />
                                    <i class="block h-1.5 w-full rounded-xs bg-slate-200 dark:bg-neutral-800" />
                                    <i class="block h-1.5 w-1/2 rounded-xs bg-slate-200 dark:bg-neutral-800" />
                                </div>
                            </div>
                            <span>{{ trans('portale.aspetto.barra_estesa') }}</span>
                        </button>

                        <button
                            type="button"
                            data-scelta-barra="compatta"
                            :aria-pressed="ridotta ? 'true' : 'false'"
                            class="cursor-pointer rounded-xl border p-2.5 text-center text-[13px] transition-colors"
                            :class="classeScelta(ridotta)"
                            @click="scegliBarra(true)"
                        >
                            <div class="mb-2 flex h-[78px] overflow-hidden rounded-md border bg-slate-50 dark:bg-neutral-950">
                                <div class="flex w-6 shrink-0 flex-col items-center gap-2 border-r bg-card py-2">
                                    <i class="block size-2 rounded-[2px] bg-foreground/70" />
                                    <i class="block size-2 rounded-[2px] bg-slate-300 dark:bg-neutral-700" />
                                    <i class="block size-2 rounded-[2px] bg-slate-300 dark:bg-neutral-700" />
                                </div>
                                <div class="flex flex-1 flex-col gap-1.5 p-2">
                                    <i class="block h-1.5 w-[70%] rounded-xs bg-slate-200 dark:bg-neutral-800" />
                                    <i class="block h-1.5 w-full rounded-xs bg-slate-200 dark:bg-neutral-800" />
                                    <i class="block h-1.5 w-1/2 rounded-xs bg-slate-200 dark:bg-neutral-800" />
                                </div>
                            </div>
                            <span>{{ trans('portale.aspetto.barra_compatta') }}</span>
                        </button>
                    </div>
                    <p class="mt-2.5 text-xs text-muted-foreground">
                        {{ trans('portale.aspetto.aiuto_barra') }}
                    </p>
                </section>

                <section class="py-4">
                    <h3 class="mb-3 text-xs font-semibold text-muted-foreground">
                        {{ trans('portale.aspetto.gruppo_tema') }}
                    </h3>
                    <div class="grid grid-cols-3 gap-3.5">
                        <button
                            type="button"
                            data-scelta-tema="light"
                            :aria-pressed="temaCorrente === 'light' ? 'true' : 'false'"
                            class="cursor-pointer rounded-xl border p-2.5 text-center text-[13px] transition-colors"
                            :class="classeScelta(temaCorrente === 'light')"
                            @click="scegliTema('light')"
                        >
                            <div class="mb-2 flex h-[78px] overflow-hidden rounded-md border border-slate-200 bg-slate-50">
                                <div class="flex flex-1 flex-col gap-1.5 p-2">
                                    <i class="block h-1.5 w-[70%] rounded-xs bg-slate-200" />
                                    <i class="block h-1.5 w-full rounded-xs bg-slate-200" />
                                    <i class="block h-1.5 w-1/2 rounded-xs bg-slate-200" />
                                </div>
                            </div>
                            <span>{{ trans('portale.aspetto.tema_light') }}</span>
                        </button>

                        <button
                            type="button"
                            data-scelta-tema="dark"
                            :aria-pressed="temaCorrente === 'dark' ? 'true' : 'false'"
                            class="cursor-pointer rounded-xl border p-2.5 text-center text-[13px] transition-colors"
                            :class="classeScelta(temaCorrente === 'dark')"
                            @click="scegliTema('dark')"
                        >
                            <div class="mb-2 flex h-[78px] overflow-hidden rounded-md border border-neutral-800 bg-neutral-950">
                                <div class="flex flex-1 flex-col gap-1.5 p-2">
                                    <i class="block h-1.5 w-[70%] rounded-xs bg-neutral-800" />
                                    <i class="block h-1.5 w-full rounded-xs bg-neutral-800" />
                                    <i class="block h-1.5 w-1/2 rounded-xs bg-neutral-800" />
                                </div>
                            </div>
                            <span>{{ trans('portale.aspetto.tema_dark') }}</span>
                        </button>

                        <button
                            type="button"
                            data-scelta-tema="system"
                            :aria-pressed="temaCorrente === 'system' ? 'true' : 'false'"
                            class="cursor-pointer rounded-xl border p-2.5 text-center text-[13px] transition-colors"
                            :class="classeScelta(temaCorrente === 'system')"
                            @click="scegliTema('system')"
                        >
                            <div class="mb-2 flex h-[78px] overflow-hidden rounded-md border bg-linear-to-r from-slate-50 from-50% to-neutral-950 to-50%">
                                <div class="flex flex-1 flex-col gap-1.5 p-2">
                                    <i class="block h-1.5 w-[70%] rounded-xs bg-neutral-400" />
                                    <i class="block h-1.5 w-full rounded-xs bg-neutral-400" />
                                    <i class="block h-1.5 w-1/2 rounded-xs bg-neutral-400" />
                                </div>
                            </div>
                            <span>{{ trans('portale.aspetto.tema_system') }}</span>
                        </button>
                    </div>
                    <p class="mt-2.5 text-xs text-muted-foreground">
                        {{ trans('portale.aspetto.aiuto_tema') }}
                    </p>
                </section>
            </div>

            <div class="flex items-center justify-between gap-3 border-t bg-slate-50/70 px-6 py-3.5 dark:bg-neutral-900/60">
                <p data-riepilogo class="flex-1 text-[13px] text-slate-600 dark:text-neutral-300">
                    <span>{{ riepilogoMenu.prefisso }}</span><b class="font-semibold text-foreground">{{ riepilogoMenu.valore }}<template v-if="menu === 'lato' && ridotta"> ({{ trans('portale.aspetto.riepilogo_barra_compatta') }})</template></b> · <span>{{ riepilogoTema.prefisso }}</span><b class="font-semibold text-foreground">{{ riepilogoTema.valore }}</b>. {{ trans('portale.aspetto.vale_subito') }}
                </p>
                <button type="button" data-azione="fatto" :class="PULSANTE_SCURO" @click="emit('update:open', false)">
                    {{ trans('portale.aspetto.fatto') }}
                </button>
            </div>
        </DialogContent>
    </Dialog>
</template>
