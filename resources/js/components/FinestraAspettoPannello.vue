<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useAppearance } from '@/composables/useAppearance';
import { useMenuAmministratore } from '@/composables/useMenuAmministratore';
import { Permission } from '@/enums/Permission';

type TemaScelto = 'light' | 'dark' | 'system';

const page = usePage();
const { appearance, updateAppearance } = useAppearance();
const {
    menu,
    ridotta,
    vistaDashboard,
    aspettoAperto,
    impostaMenu,
    impostaRidotta,
    impostaVistaDashboard,
} = useMenuAmministratore();

const haPannelloAmministrazione = computed(() => {
    const auth = (page.props as { auth?: { user?: { roles?: string[]; permissions?: string[] } } }).auth;
    const roles = auth?.user?.roles ?? [];
    const permissions = auth?.user?.permissions ?? [];
    return (
        roles.includes('amministratore') ||
        roles.includes('collaboratore') ||
        permissions.includes(Permission.ACCESS_ADMIN_PANEL)
    );
});

const temaCorrente = computed<TemaScelto>(() => {
    const valore = appearance.value;
    return valore === 'light' || valore === 'dark' || valore === 'system' ? valore : 'system';
});

const riepilogoMenu = computed(() => {
    if (menu.value === 'alto') {
        return 'in alto';
    }
    return ridotta.value ? 'di lato (compatta)' : 'di lato (estesa)';
});

const riepilogoTema = computed(() => {
    if (temaCorrente.value === 'light') {
        return 'chiaro';
    }
    if (temaCorrente.value === 'dark') {
        return 'scuro';
    }
    return 'di sistema';
});

function classeScelta(attiva: boolean): string {
    return attiva
        ? 'border-foreground ring-1 ring-foreground text-foreground font-semibold'
        : 'border-border text-slate-600 hover:border-slate-300 dark:text-slate-300 dark:hover:border-slate-700';
}
</script>

<template>
    <Dialog v-model:open="aspettoAperto">
        <DialogContent
            data-finestra="aspetto"
            class="top-[8vh] flex max-h-[85vh] translate-y-0 flex-col gap-0 overflow-hidden p-0 sm:max-w-[680px]"
            @open-auto-focus.prevent
        >
            <DialogHeader class="border-b border-slate-100 px-6 pt-5 pr-12 pb-4 text-left dark:border-slate-800">
                <DialogTitle>Aspetto</DialogTitle>
                <DialogDescription>
                    Come vuoi vedere KondoManager su questo computer.
                </DialogDescription>
            </DialogHeader>

            <div class="min-h-0 flex-1 overflow-y-auto px-6 pb-4 text-sm">
                <!-- Il menu: solo per lo studio. Il condòmino resta in alto finché la tappa 11 non porta il suo telaio (`AppLayout.vue`). -->
                <section v-if="haPannelloAmministrazione" data-sezione-menu class="border-b border-slate-100 py-4 dark:border-slate-800">
                    <h3 class="mb-3 text-xs font-semibold text-muted-foreground">
                        Il menu
                    </h3>
                    <div class="grid grid-cols-2 gap-3.5">
                        <button
                            type="button"
                            data-scelta-menu="alto"
                            :aria-pressed="menu === 'alto' ? 'true' : 'false'"
                            class="cursor-pointer rounded-xl border p-2.5 text-center text-[13px] transition-colors"
                            :class="classeScelta(menu === 'alto')"
                            @click="impostaMenu('alto')"
                        >
                            <div class="mb-2 flex h-[78px] flex-col overflow-hidden rounded-md border bg-slate-50 dark:bg-slate-950">
                                <div class="h-3 border-b bg-card" />
                                <div class="flex flex-1 flex-col gap-1.5 p-2">
                                    <i class="block h-1.5 w-[70%] rounded-xs bg-slate-200 dark:bg-slate-800" />
                                    <i class="block h-1.5 w-full rounded-xs bg-slate-200 dark:bg-slate-800" />
                                    <i class="block h-1.5 w-1/2 rounded-xs bg-slate-200 dark:bg-slate-800" />
                                </div>
                            </div>
                            <span>In alto</span>
                        </button>

                        <button
                            type="button"
                            data-scelta-menu="lato"
                            :aria-pressed="menu === 'lato' ? 'true' : 'false'"
                            class="cursor-pointer rounded-xl border p-2.5 text-center text-[13px] transition-colors"
                            :class="classeScelta(menu === 'lato')"
                            @click="impostaMenu('lato')"
                        >
                            <div class="mb-2 flex h-[78px] overflow-hidden rounded-md border bg-slate-50 dark:bg-slate-950">
                                <div class="w-6 border-r bg-card" />
                                <div class="flex flex-1 flex-col gap-1.5 p-2">
                                    <i class="block h-1.5 w-[70%] rounded-xs bg-slate-200 dark:bg-slate-800" />
                                    <i class="block h-1.5 w-full rounded-xs bg-slate-200 dark:bg-slate-800" />
                                    <i class="block h-1.5 w-1/2 rounded-xs bg-slate-200 dark:bg-slate-800" />
                                </div>
                            </div>
                            <span>Di lato</span>
                        </button>
                    </div>
                    <p class="mt-2.5 text-xs text-muted-foreground">
                        Di lato lascia più spazio in altezza alle pagine; al telefono il menu si apre dal pulsante in alto a sinistra.
                    </p>
                </section>

                <!-- Stile barra laterale -->
                <section
                    v-if="haPannelloAmministrazione && menu === 'lato'"
                    data-sezione-stile-barra
                    class="border-b border-slate-100 py-4 dark:border-slate-800"
                >
                    <h3 class="mb-3 text-xs font-semibold text-muted-foreground">
                        Stile barra laterale
                    </h3>
                    <div class="grid grid-cols-2 gap-3.5">
                        <button
                            type="button"
                            data-scelta-barra="estesa"
                            :aria-pressed="!ridotta ? 'true' : 'false'"
                            class="cursor-pointer rounded-xl border p-2.5 text-center text-[13px] transition-colors"
                            :class="classeScelta(!ridotta)"
                            @click="impostaRidotta(false)"
                        >
                            <div class="mb-2 flex h-[78px] overflow-hidden rounded-md border bg-slate-50 dark:bg-slate-950">
                                <div class="flex w-16 shrink-0 flex-col gap-1.5 border-r bg-card p-2">
                                    <div class="flex items-center gap-1">
                                        <i class="block size-1.5 shrink-0 rounded-[2px] bg-foreground/70" />
                                        <i class="block h-1.5 flex-1 rounded-xs bg-slate-300 dark:bg-slate-700" />
                                    </div>
                                    <div class="flex items-center gap-1">
                                        <i class="block size-1.5 shrink-0 rounded-[2px] bg-slate-300 dark:bg-slate-700" />
                                        <i class="block h-1.5 w-4/5 rounded-xs bg-slate-200 dark:bg-slate-800" />
                                    </div>
                                    <div class="flex items-center gap-1">
                                        <i class="block size-1.5 shrink-0 rounded-[2px] bg-slate-300 dark:bg-slate-700" />
                                        <i class="block h-1.5 w-3/5 rounded-xs bg-slate-200 dark:bg-slate-800" />
                                    </div>
                                </div>
                                <div class="flex flex-1 flex-col gap-1.5 p-2">
                                    <i class="block h-1.5 w-[70%] rounded-xs bg-slate-200 dark:bg-slate-800" />
                                    <i class="block h-1.5 w-full rounded-xs bg-slate-200 dark:bg-slate-800" />
                                    <i class="block h-1.5 w-1/2 rounded-xs bg-slate-200 dark:bg-slate-800" />
                                </div>
                            </div>
                            <span>Estesa con etichette</span>
                        </button>

                        <button
                            type="button"
                            data-scelta-barra="compatta"
                            :aria-pressed="ridotta ? 'true' : 'false'"
                            class="cursor-pointer rounded-xl border p-2.5 text-center text-[13px] transition-colors"
                            :class="classeScelta(ridotta)"
                            @click="impostaRidotta(true)"
                        >
                            <div class="mb-2 flex h-[78px] overflow-hidden rounded-md border bg-slate-50 dark:bg-slate-950">
                                <div class="flex w-6 shrink-0 flex-col items-center gap-2 border-r bg-card py-2">
                                    <i class="block size-2 rounded-[2px] bg-foreground/70" />
                                    <i class="block size-2 rounded-[2px] bg-slate-300 dark:bg-slate-700" />
                                    <i class="block size-2 rounded-[2px] bg-slate-300 dark:bg-slate-700" />
                                </div>
                                <div class="flex flex-1 flex-col gap-1.5 p-2">
                                    <i class="block h-1.5 w-[70%] rounded-xs bg-slate-200 dark:bg-slate-800" />
                                    <i class="block h-1.5 w-full rounded-xs bg-slate-200 dark:bg-slate-800" />
                                    <i class="block h-1.5 w-1/2 rounded-xs bg-slate-200 dark:bg-slate-800" />
                                </div>
                            </div>
                            <span>Compatta (solo icone)</span>
                        </button>
                    </div>
                    <p class="mt-2.5 text-xs text-muted-foreground">
                        Compatta mostra solo le icone con il nome al passaggio del mouse e lascia più larghezza alle pagine; puoi cambiarla anche dalla barra.
                    </p>
                </section>

                <!-- Vista predefinita della dashboard (solo pannello amministrazione) -->
                <section
                    v-if="haPannelloAmministrazione"
                    data-sezione-vista-dashboard
                    class="border-b border-slate-100 py-4 dark:border-slate-800"
                >
                    <h3 class="mb-3 text-xs font-semibold text-muted-foreground">
                        Vista predefinita della dashboard
                    </h3>
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                        <button
                            type="button"
                            data-scelta-vista-dashboard="panoramica"
                            :aria-pressed="vistaDashboard === 'panoramica' ? 'true' : 'false'"
                            class="cursor-pointer rounded-xl border p-2 text-center text-[12.5px] transition-colors"
                            :class="classeScelta(vistaDashboard === 'panoramica')"
                            @click="impostaVistaDashboard('panoramica')"
                        >
                            <div class="mb-2 flex h-[64px] flex-col gap-1.5 overflow-hidden rounded-md border bg-slate-50 p-1.5 dark:bg-slate-950">
                                <div class="grid grid-cols-4 gap-1">
                                    <i class="block h-2.5 rounded-xs bg-slate-300 dark:bg-slate-700" />
                                    <i class="block h-2.5 rounded-xs bg-slate-300 dark:bg-slate-700" />
                                    <i class="block h-2.5 rounded-xs bg-slate-300 dark:bg-slate-700" />
                                    <i class="block h-2.5 rounded-xs bg-slate-300 dark:bg-slate-700" />
                                </div>
                                <div class="grid flex-1 grid-cols-[1.4fr_1fr] gap-1">
                                    <i class="block h-full rounded-xs bg-slate-200 dark:bg-slate-800" />
                                    <i class="block h-full rounded-xs bg-slate-200 dark:bg-slate-800" />
                                </div>
                            </div>
                            <span>Panoramica</span>
                        </button>

                        <button
                            type="button"
                            data-scelta-vista-dashboard="finanze"
                            :aria-pressed="vistaDashboard === 'finanze' ? 'true' : 'false'"
                            class="cursor-pointer rounded-xl border p-2 text-center text-[12.5px] transition-colors"
                            :class="classeScelta(vistaDashboard === 'finanze')"
                            @click="impostaVistaDashboard('finanze')"
                        >
                            <div class="mb-2 flex h-[64px] flex-col gap-1.5 overflow-hidden rounded-md border bg-slate-50 p-1.5 dark:bg-slate-950">
                                <div class="grid grid-cols-3 gap-1">
                                    <i class="block h-2 rounded-xs bg-slate-300 dark:bg-slate-700" />
                                    <i class="block h-2 rounded-xs bg-slate-300 dark:bg-slate-700" />
                                    <i class="block h-2 rounded-xs bg-slate-300 dark:bg-slate-700" />
                                </div>
                                <div class="flex flex-1 items-end gap-1 rounded-xs bg-card px-1.5 py-1">
                                    <i class="block h-3.5 flex-1 rounded-xs bg-slate-800 dark:bg-slate-200" />
                                    <i class="block h-2 flex-1 rounded-xs bg-slate-300 dark:bg-slate-700" />
                                    <i class="block h-5 flex-1 rounded-xs bg-slate-800 dark:bg-slate-200" />
                                    <i class="block h-3 flex-1 rounded-xs bg-slate-300 dark:bg-slate-700" />
                                </div>
                            </div>
                            <span>Finanze</span>
                        </button>

                        <button
                            type="button"
                            data-scelta-vista-dashboard="scadenze"
                            :aria-pressed="vistaDashboard === 'scadenze' ? 'true' : 'false'"
                            class="cursor-pointer rounded-xl border p-2 text-center text-[12.5px] transition-colors"
                            :class="classeScelta(vistaDashboard === 'scadenze')"
                            @click="impostaVistaDashboard('scadenze')"
                        >
                            <div class="mb-2 flex h-[64px] flex-col gap-1 overflow-hidden rounded-md border bg-slate-50 p-1.5 dark:bg-slate-950">
                                <div class="flex items-center gap-1">
                                    <i class="block h-2 w-6 rounded-xs bg-slate-800 dark:bg-slate-200" />
                                    <i class="block h-2 w-5 rounded-xs bg-slate-300 dark:bg-slate-700" />
                                    <i class="block h-2 w-5 rounded-xs bg-slate-300 dark:bg-slate-700" />
                                </div>
                                <div class="flex flex-1 flex-col justify-center gap-1 rounded-xs bg-card p-1">
                                    <div class="flex items-center gap-1">
                                        <i class="block size-2 shrink-0 rounded-xs bg-slate-400 dark:bg-slate-600" />
                                        <i class="block h-1.5 flex-1 rounded-xs bg-slate-200 dark:bg-slate-800" />
                                    </div>
                                    <div class="flex items-center gap-1">
                                        <i class="block size-2 shrink-0 rounded-xs bg-slate-400 dark:bg-slate-600" />
                                        <i class="block h-1.5 w-3/4 rounded-xs bg-slate-200 dark:bg-slate-800" />
                                    </div>
                                    <div class="flex items-center gap-1">
                                        <i class="block size-2 shrink-0 rounded-xs bg-slate-400 dark:bg-slate-600" />
                                        <i class="block h-1.5 w-4/5 rounded-xs bg-slate-200 dark:bg-slate-800" />
                                    </div>
                                </div>
                            </div>
                            <span>Scadenze</span>
                        </button>

                        <button
                            type="button"
                            data-scelta-vista-dashboard="monitoraggio"
                            :aria-pressed="vistaDashboard === 'monitoraggio' ? 'true' : 'false'"
                            class="cursor-pointer rounded-xl border p-2 text-center text-[12.5px] transition-colors"
                            :class="classeScelta(vistaDashboard === 'monitoraggio')"
                            @click="impostaVistaDashboard('monitoraggio')"
                        >
                            <div class="mb-2 flex h-[64px] flex-col gap-1.5 overflow-hidden rounded-md border bg-slate-50 p-1.5 dark:bg-slate-950">
                                <div class="flex flex-1 items-center gap-1.5">
                                    <div class="flex flex-1 flex-col gap-1">
                                        <i class="block h-1.5 w-full rounded-xs bg-slate-300 dark:bg-slate-700" />
                                        <i class="block h-1.5 w-4/5 rounded-xs bg-slate-200 dark:bg-slate-800" />
                                        <i class="block h-1.5 w-3/5 rounded-xs bg-slate-200 dark:bg-slate-800" />
                                    </div>
                                    <i class="block size-6 shrink-0 rounded-full border-[3px] border-slate-700 dark:border-slate-300" />
                                </div>
                                <i class="block h-2.5 w-full rounded-xs bg-slate-200 dark:bg-slate-800" />
                            </div>
                            <span>Monitoraggio</span>
                        </button>
                    </div>
                    <p class="mt-2.5 text-xs text-muted-foreground">
                        Scegli quale pagina aprire subito quando entri nella dashboard dello studio; puoi comunque passare alle altre in qualsiasi momento.
                    </p>
                </section>

                <!-- Il tema -->
                <section class="py-4">
                    <h3 class="mb-3 text-xs font-semibold text-muted-foreground">
                        Il tema
                    </h3>
                    <div class="grid grid-cols-3 gap-3.5">
                        <button
                            type="button"
                            data-scelta-tema="light"
                            :aria-pressed="temaCorrente === 'light' ? 'true' : 'false'"
                            class="cursor-pointer rounded-xl border p-2.5 text-center text-[13px] transition-colors"
                            :class="classeScelta(temaCorrente === 'light')"
                            @click="updateAppearance('light')"
                        >
                            <div class="mb-2 flex h-[78px] overflow-hidden rounded-md border border-slate-200 bg-slate-50">
                                <div class="flex flex-1 flex-col gap-1.5 p-2">
                                    <i class="block h-1.5 w-[70%] rounded-xs bg-slate-200" />
                                    <i class="block h-1.5 w-full rounded-xs bg-slate-200" />
                                    <i class="block h-1.5 w-1/2 rounded-xs bg-slate-200" />
                                </div>
                            </div>
                            <span>Chiaro</span>
                        </button>

                        <button
                            type="button"
                            data-scelta-tema="dark"
                            :aria-pressed="temaCorrente === 'dark' ? 'true' : 'false'"
                            class="cursor-pointer rounded-xl border p-2.5 text-center text-[13px] transition-colors"
                            :class="classeScelta(temaCorrente === 'dark')"
                            @click="updateAppearance('dark')"
                        >
                            <div class="mb-2 flex h-[78px] overflow-hidden rounded-md border border-slate-800 bg-slate-950">
                                <div class="flex flex-1 flex-col gap-1.5 p-2">
                                    <i class="block h-1.5 w-[70%] rounded-xs bg-slate-800" />
                                    <i class="block h-1.5 w-full rounded-xs bg-slate-800" />
                                    <i class="block h-1.5 w-1/2 rounded-xs bg-slate-800" />
                                </div>
                            </div>
                            <span>Scuro</span>
                        </button>

                        <button
                            type="button"
                            data-scelta-tema="system"
                            :aria-pressed="temaCorrente === 'system' ? 'true' : 'false'"
                            class="cursor-pointer rounded-xl border p-2.5 text-center text-[13px] transition-colors"
                            :class="classeScelta(temaCorrente === 'system')"
                            @click="updateAppearance('system')"
                        >
                            <div class="mb-2 flex h-[78px] overflow-hidden rounded-md border bg-linear-to-r from-slate-50 from-50% to-slate-950 to-50%">
                                <div class="flex flex-1 flex-col gap-1.5 p-2">
                                    <i class="block h-1.5 w-[70%] rounded-xs bg-slate-400" />
                                    <i class="block h-1.5 w-full rounded-xs bg-slate-400" />
                                    <i class="block h-1.5 w-1/2 rounded-xs bg-slate-400" />
                                </div>
                            </div>
                            <span>Di sistema</span>
                        </button>
                    </div>
                    <p class="mt-2.5 text-xs text-muted-foreground">
                        «Di sistema» segue il telefono o il computer: chiaro di giorno, scuro di sera, se l'hai impostato così.
                    </p>
                </section>
            </div>

            <div class="flex items-center justify-between gap-3 border-t bg-slate-50/70 px-6 py-3.5 dark:bg-slate-900/60">
                <p data-riepilogo class="flex-1 text-[13px] text-slate-600 dark:text-slate-300">
                    <template v-if="haPannelloAmministrazione">Menu <b class="font-semibold text-foreground">{{ riepilogoMenu }}</b> · tema </template><template v-else>Tema </template><b class="font-semibold text-foreground">{{ riepilogoTema }}</b>. Vale subito.
                </p>
                <button
                    type="button"
                    data-azione="fatto"
                    class="inline-flex h-8 cursor-pointer items-center justify-center rounded-lg bg-primary px-3 text-[13px] font-semibold text-primary-foreground shadow-xs transition-colors hover:bg-primary/90"
                    @click="aspettoAperto = false"
                >
                    Fatto
                </button>
            </div>
        </DialogContent>
    </Dialog>
</template>
