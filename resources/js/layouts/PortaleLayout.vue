<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, ref, type Component } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import {
    CalendarDays,
    Ellipsis,
    FileText,
    Gavel,
    Home,
    Megaphone,
    PanelLeftClose,
    PanelLeftOpen,
    Tags,
    Wallet,
} from 'lucide-vue-next';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import FinestraAspetto from '@/components/portale/telaio/FinestraAspetto.vue';
import FoglioAltro from '@/components/portale/telaio/FoglioAltro.vue';
import MenuDelProfilo from '@/components/portale/telaio/MenuDelProfilo.vue';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { useMenuDelPortale } from '@/composables/useMenuDelPortale';
import { CLASSE_FORMA_DEL_NUMERO, classiDelNumero, classiDelNumeroPieno } from '@/lib/portale/casa';
import { altrePagineDellaVoce, vociDellaBarra, vociDelMenu, vociDiAltro, type ChiaveVoceMenu } from '@/lib/portale/menu';
import type { ConteggiDelMenu } from '@/types/portale';

const props = withDefaults(
    defineProps<{
        conteggi?: ConteggiDelMenu;
        nomePalazzo?: string | null;
    }>(),
    {
        conteggi: () => ({ assemblee: 0, documenti: 0 }),
        nomePalazzo: null,
    },
);

const page = usePage();
const { menu, ridotta, alternaRidotta } = useMenuDelPortale();

const altroAperto = ref(false);
const aspettoAperto = ref(false);

const ICONE: Record<ChiaveVoceMenu, Component> = {
    casa: Home,
    posizione: Wallet,
    assemblee: Gavel,
    bacheca: Megaphone,
    segnalazioni: Tags,
    documenti: FileText,
    agenda: CalendarDays,
};

function iconaDellaVoce(chiave: ChiaveVoceMenu): Component {
    return ICONE[chiave];
}

const permessi = computed<string[]>(() => {
    const auth = page.props.auth as { user?: { permissions?: string[] } } | undefined;
    return auth?.user?.permissions ?? [];
});

function puo(permesso: string): boolean {
    return permessi.value.includes(permesso);
}

function esiste(nomeRotta: string): boolean {
    try {
        return Boolean(route().has(nomeRotta));
    } catch {
        return false;
    }
}

function inCorso(nomeRotta: string | null): boolean {
    if (!nomeRotta) {
        return false;
    }
    try {
        if (route().current(nomeRotta)) {
            return true;
        }
        if (nomeRotta.endsWith('.index') && route().current(`${nomeRotta.slice(0, -'.index'.length)}.*`)) {
            return true;
        }
        return altrePagineDellaVoce(nomeRotta).some((modello) => Boolean(route().current(modello)));
    } catch {
        return false;
    }
}

/** Le voci con un numero accanto: le assemblee in arrivo e i documenti nuovi, come nella Casa e nel foglio «Altro» (decisione 1543). */
function haNumero(voce: { chiave: string; conteggio: number }): boolean {
    return (voce.chiave === 'assemblee' || voce.chiave === 'documenti') && voce.conteggio > 0;
}

const voci = computed(() => vociDelMenu(puo, esiste, props.conteggi));
const vociTu = computed(() => voci.value.filter((voce) => voce.gruppo === 'tu'));
const vociPalazzo = computed(() => voci.value.filter((voce) => voce.gruppo === 'palazzo'));
const barra = computed(() => vociDellaBarra(voci.value));
const altroVoci = computed(() => vociDiAltro(voci.value));
</script>

<template>
    <div data-telaio :data-menu="menu" class="min-h-screen bg-slate-50 text-foreground dark:bg-background">
        <!-- Testata al telefono -->
        <header data-telaio-telefono class="flex h-[52px] items-center gap-2.5 border-b bg-card px-4 lg:hidden">
            <div class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-foreground text-card">
                <AppLogoIcon class="size-5 fill-current" />
            </div>
            <span v-if="nomePalazzo" class="truncate text-[13px] font-semibold text-foreground">
                {{ nomePalazzo }}
            </span>
            <div class="ml-auto flex items-center">
                <MenuDelProfilo @aspetto="aspettoAperto = true" />
            </div>
        </header>

        <!-- Barra in alto al computer -->
        <header
            v-if="menu === 'alto'"
            data-telaio-alto
            class="hidden h-16 items-center border-b bg-card lg:flex"
        >
            <div class="mx-auto flex w-full max-w-7xl items-center gap-5 px-4 md:px-6">
                <div class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-foreground text-card">
                    <AppLogoIcon class="size-5 fill-current" />
                </div>

                <nav class="flex items-center gap-1">
                    <Link
                        v-for="voce in voci"
                        :key="voce.chiave"
                        :href="route(voce.rotta)"
                        prefetch
                        :aria-current="inCorso(voce.rotta) ? 'page' : undefined"
                        class="inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-[13px] font-medium whitespace-nowrap transition-colors"
                        :class="
                            inCorso(voce.rotta)
                                ? 'bg-slate-100 text-foreground dark:bg-neutral-800'
                                : 'text-slate-600 hover:bg-slate-100/70 hover:text-foreground dark:text-neutral-300 dark:hover:bg-neutral-800/60'
                        "
                    >
                        <component :is="iconaDellaVoce(voce.chiave)" class="size-3.5 shrink-0" />
                        <span>{{ trans(voce.etichetta) }}</span>
                        <span
                            v-if="haNumero(voce)"
                            data-numero-della-voce
                            :class="['ml-0.5', CLASSE_FORMA_DEL_NUMERO, classiDelNumero(voce.conteggio)]"
                        >
                            {{ voce.conteggio }}
                        </span>
                    </Link>
                </nav>

                <div class="ml-auto flex items-center">
                    <MenuDelProfilo @aspetto="aspettoAperto = true" />
                </div>
            </div>
        </header>

        <!-- Contenitore principale (con eventuale colonna di lato da lg in su) -->
        <div
            :class="
                menu === 'lato'
                    ? ridotta
                        ? 'lg:grid lg:min-h-screen lg:grid-cols-[76px_minmax(0,1fr)]'
                        : 'lg:grid lg:min-h-screen lg:grid-cols-[248px_minmax(0,1fr)]'
                    : ''
            "
        >
            <!--
                La barra laterale è quella dello studio (`AppSidebar.vue`, decisione 1559): le stesse misure (248 px, 76 da compatta), le stesse voci da
                32 px da compatta, le stesse distanze e le stesse scritte; nel tema scuro il fondo `#0d111a` e i colori slate (scelta di Vincenzo del
                19/12/2026), mentre il resto del portale resta neutro. Restano del portale le voci, il numero nero della decisione 1543 (con le scritte
                da almeno 11 px della Coda 647, che nello studio non ci sono ancora) e il palazzo sotto il nome.
            -->
            <aside
                v-if="menu === 'lato'"
                data-telaio-lato
                :data-compatta="ridotta ? 'si' : 'no'"
                class="hidden shrink-0 flex-col border-r border-slate-200/80 bg-white text-slate-700 transition-[width] duration-200 lg:sticky lg:top-0 lg:flex lg:h-screen dark:border-slate-800/80 dark:bg-[#0d111a] dark:text-slate-300"
                :class="ridotta ? 'w-[76px]' : 'w-[248px]'"
            >
                <!-- Brand + pulsante comprimi -->
                <div
                    class="flex h-14 shrink-0 items-center border-b border-slate-100 px-3.5 dark:border-slate-800/70"
                    :class="ridotta ? 'justify-center' : 'justify-between gap-2'"
                >
                    <Link
                        v-if="esiste('user.dashboard')"
                        :href="route('user.dashboard')"
                        class="flex min-w-0 items-center gap-2.5 transition-opacity hover:opacity-85"
                    >
                        <div class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-slate-900 text-white dark:bg-slate-100 dark:text-slate-900">
                            <AppLogoIcon class="size-5 fill-current" />
                        </div>
                        <span v-if="!ridotta" class="truncate text-sm leading-tight font-semibold tracking-tight text-slate-900 dark:text-white">
                            KondoManager
                        </span>
                    </Link>
                    <div v-else class="flex min-w-0 items-center gap-2.5">
                        <div class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-slate-900 text-white dark:bg-slate-100 dark:text-slate-900">
                            <AppLogoIcon class="size-5 fill-current" />
                        </div>
                        <span v-if="!ridotta" class="truncate text-sm leading-tight font-semibold tracking-tight text-slate-900 dark:text-white">
                            KondoManager
                        </span>
                    </div>

                    <button
                        v-if="!ridotta"
                        type="button"
                        data-azione="comprimi-sidebar"
                        class="flex size-7 shrink-0 cursor-pointer items-center justify-center rounded-lg text-slate-400 transition-colors hover:bg-slate-100 hover:text-slate-700 dark:text-slate-500 dark:hover:bg-slate-800/70 dark:hover:text-slate-200"
                        :title="trans('portale.aspetto.barra_comprimi')"
                        :aria-label="trans('portale.aspetto.barra_comprimi')"
                        @click="alternaRidotta"
                    >
                        <PanelLeftClose class="size-4" />
                    </button>
                </div>

                <!-- Pulsante espandi in modalità compatta -->
                <div
                    v-if="ridotta"
                    class="flex shrink-0 justify-center border-b border-slate-100 py-1 dark:border-slate-800/70"
                >
                    <button
                        type="button"
                        data-azione="espandi-sidebar"
                        class="flex size-7 cursor-pointer items-center justify-center rounded-lg text-slate-400 transition-colors hover:bg-slate-100 hover:text-slate-700 dark:text-slate-500 dark:hover:bg-slate-800/70 dark:hover:text-slate-200"
                        :title="trans('portale.aspetto.barra_espandi')"
                        :aria-label="trans('portale.aspetto.barra_espandi')"
                        @click="alternaRidotta"
                    >
                        <PanelLeftOpen class="size-4" />
                    </button>
                </div>

                <!-- Gruppi di navigazione -->
                <nav
                    class="custom-scrollbar min-h-0 flex-1 overflow-y-auto py-2"
                    :class="ridotta ? 'space-y-2 px-1.5' : 'space-y-2.5 px-2.5'"
                >
                    <TooltipProvider v-if="ridotta" :delay-duration="150">
                        <div>
                            <div data-lista-voci class="space-y-1.5">
                                <Tooltip v-for="voce in vociTu" :key="voce.chiave">
                                    <TooltipTrigger as-child>
                                        <div class="relative flex justify-center" :class="haNumero(voce) ? 'pt-0.5' : ''">
                                            <span
                                                v-if="inCorso(voce.rotta)"
                                                aria-hidden="true"
                                                class="absolute top-1/2 -left-1.5 h-4 w-[3px] -translate-y-1/2 rounded-r-full bg-slate-900 dark:bg-slate-100"
                                            />
                                            <Link
                                                :href="route(voce.rotta)"
                                                prefetch
                                                :aria-current="inCorso(voce.rotta) ? 'page' : undefined"
                                                :aria-label="trans(voce.etichetta)"
                                                class="relative flex size-8 items-center justify-center rounded-lg transition-colors"
                                                :class="
                                                    inCorso(voce.rotta)
                                                        ? 'border border-slate-200 bg-slate-100 text-slate-900 dark:border-slate-700 dark:bg-slate-800 dark:text-white'
                                                        : 'text-slate-500 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-400 dark:hover:bg-slate-800/70 dark:hover:text-slate-100'
                                                "
                                            >
                                                <component :is="iconaDellaVoce(voce.chiave)" class="size-4" />
                                                <span
                                                    v-if="haNumero(voce)"
                                                    data-badge-sidebar
                                                    :class="['pointer-events-none absolute -top-1.5 left-[18px] ring-2 ring-white dark:ring-[#0d111a]', CLASSE_FORMA_DEL_NUMERO, classiDelNumero(voce.conteggio)]"
                                                >
                                                    {{ voce.conteggio }}
                                                </span>
                                            </Link>
                                        </div>
                                    </TooltipTrigger>
                                    <TooltipContent side="right" :side-offset="10">
                                        <p>
                                            {{ trans(voce.etichetta) }}<span v-if="haNumero(voce)" class="ml-1.5 font-semibold tabular-nums">({{ voce.conteggio }})</span>
                                        </p>
                                    </TooltipContent>
                                </Tooltip>
                            </div>
                        </div>

                        <div v-if="vociPalazzo.length > 0">
                            <div class="mx-auto mb-2 h-px w-7 bg-slate-200/80 dark:bg-slate-800" />

                            <div data-lista-voci class="space-y-1.5">
                                <Tooltip v-for="voce in vociPalazzo" :key="voce.chiave">
                                    <TooltipTrigger as-child>
                                        <div class="relative flex justify-center">
                                            <span
                                                v-if="inCorso(voce.rotta)"
                                                aria-hidden="true"
                                                class="absolute top-1/2 -left-1.5 h-4 w-[3px] -translate-y-1/2 rounded-r-full bg-slate-900 dark:bg-slate-100"
                                            />
                                            <Link
                                                :href="route(voce.rotta)"
                                                prefetch
                                                :aria-current="inCorso(voce.rotta) ? 'page' : undefined"
                                                :aria-label="trans(voce.etichetta)"
                                                class="relative flex size-8 items-center justify-center rounded-lg transition-colors"
                                                :class="
                                                    inCorso(voce.rotta)
                                                        ? 'border border-slate-200 bg-slate-100 text-slate-900 dark:border-slate-700 dark:bg-slate-800 dark:text-white'
                                                        : 'text-slate-500 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-400 dark:hover:bg-slate-800/70 dark:hover:text-slate-100'
                                                "
                                            >
                                                <component :is="iconaDellaVoce(voce.chiave)" class="size-4" />
                                            </Link>
                                        </div>
                                    </TooltipTrigger>
                                    <TooltipContent side="right" :side-offset="10">
                                        <p>{{ trans(voce.etichetta) }}</p>
                                    </TooltipContent>
                                </Tooltip>
                            </div>
                        </div>
                    </TooltipProvider>

                    <template v-else>
                        <div class="space-y-0.5">
                            <Link
                                v-for="voce in vociTu"
                                :key="voce.chiave"
                                :href="route(voce.rotta)"
                                prefetch
                                :aria-current="inCorso(voce.rotta) ? 'page' : undefined"
                                class="flex items-center gap-2.5 rounded-lg border px-2.5 py-[5px] text-[13px] transition-colors"
                                :class="
                                    inCorso(voce.rotta)
                                        ? 'border-slate-200 bg-slate-100 font-semibold text-slate-900 dark:border-slate-700/80 dark:bg-slate-800/90 dark:text-white'
                                        : 'border-transparent font-medium text-slate-600 hover:bg-slate-100/80 hover:text-slate-900 dark:text-slate-400 dark:hover:bg-slate-800/60 dark:hover:text-slate-100'
                                "
                            >
                                <component
                                    :is="iconaDellaVoce(voce.chiave)"
                                    class="size-4 shrink-0"
                                    :class="inCorso(voce.rotta) ? 'text-slate-900 dark:text-white' : 'opacity-80'"
                                />
                                <span class="min-w-0 flex-1 truncate">{{ trans(voce.etichetta) }}</span>
                                <span
                                    v-if="haNumero(voce)"
                                    :class="[CLASSE_FORMA_DEL_NUMERO, classiDelNumero(voce.conteggio)]"
                                >
                                    {{ voce.conteggio }}
                                </span>
                            </Link>
                        </div>

                        <div v-if="vociPalazzo.length > 0">
                            <div class="mb-1 px-2.5 text-xs font-semibold text-slate-500 dark:text-slate-400">
                                {{ trans('portale.menu.il_palazzo') }}
                            </div>

                            <div class="space-y-0.5">
                                <Link
                                    v-for="voce in vociPalazzo"
                                    :key="voce.chiave"
                                    :href="route(voce.rotta)"
                                    prefetch
                                    :aria-current="inCorso(voce.rotta) ? 'page' : undefined"
                                    class="flex items-center gap-2.5 rounded-lg border px-2.5 py-[5px] text-[13px] transition-colors"
                                    :class="
                                        inCorso(voce.rotta)
                                            ? 'border-slate-200 bg-slate-100 font-semibold text-slate-900 dark:border-slate-700/80 dark:bg-slate-800/90 dark:text-white'
                                            : 'border-transparent font-medium text-slate-600 hover:bg-slate-100/80 hover:text-slate-900 dark:text-slate-400 dark:hover:bg-slate-800/60 dark:hover:text-slate-100'
                                    "
                                >
                                    <component
                                        :is="iconaDellaVoce(voce.chiave)"
                                        class="size-4 shrink-0"
                                        :class="inCorso(voce.rotta) ? 'text-slate-900 dark:text-white' : 'opacity-80'"
                                    />
                                    <span class="min-w-0 flex-1 truncate">{{ trans(voce.etichetta) }}</span>
                                </Link>
                            </div>
                        </div>
                    </template>
                </nav>

                <!-- Account in fondo alla sidebar -->
                <div class="mt-auto shrink-0 border-t border-slate-100 p-2 dark:border-slate-800/80">
                    <MenuDelProfilo
                        :dettagli="!ridotta"
                        :nome-palazzo="nomePalazzo"
                        :lato="ridotta ? 'right' : 'top'"
                        @aspetto="aspettoAperto = true"
                    />
                </div>
            </aside>

            <main class="mx-auto w-full max-w-7xl min-w-0 px-4 pt-5 pb-[calc(6rem+env(safe-area-inset-bottom))] md:px-6 md:pt-7 lg:pb-10">
                <slot />
            </main>
        </div>

        <!-- Barra fissa in basso al telefono -->
        <nav
            data-barra
            class="fixed inset-x-0 bottom-0 z-40 flex min-h-[72px] items-center justify-around border-t bg-card px-1.5 pt-1.5 pb-[calc(1rem+env(safe-area-inset-bottom))] lg:hidden"
        >
            <template v-for="voce in barra" :key="voce.chiave">
                <Link
                    v-if="voce.chiave !== 'altro' && voce.rotta"
                    :href="route(voce.rotta)"
                    prefetch
                    :data-voce-barra="voce.chiave"
                    :aria-current="inCorso(voce.rotta) ? 'page' : undefined"
                    class="relative flex flex-1 flex-col items-center justify-center gap-1 text-xs font-medium"
                    :class="inCorso(voce.rotta) ? 'text-foreground' : 'text-muted-foreground'"
                >
                    <component :is="iconaDellaVoce(voce.chiave)" class="size-4 shrink-0" />
                    <span class="text-xs">{{ trans(voce.etichetta) }}</span>
                </Link>

                <button
                    v-else
                    type="button"
                    data-voce-barra="altro"
                    class="relative flex flex-1 cursor-pointer flex-col items-center justify-center gap-1 text-xs font-medium text-muted-foreground"
                    @click="altroAperto = true"
                >
                    <Ellipsis class="size-4 shrink-0" />
                    <span class="text-xs">{{ trans(voce.etichetta) }}</span>
                    <span
                        v-if="voce.conteggio > 0"
                        :class="['absolute top-0 left-[calc(50%+6px)] inline-flex h-4 min-w-4 items-center justify-center rounded-md px-1 text-xs font-semibold tabular-nums', classiDelNumeroPieno()]"
                    >
                        {{ voce.conteggio }}
                    </span>
                </button>
            </template>
        </nav>

        <FoglioAltro v-model:open="altroAperto" :voci="altroVoci" @aspetto="aspettoAperto = true" />
        <FinestraAspetto v-model:open="aspettoAperto" />
    </div>
</template>

<style>
.dark [data-telaio] {
    --card: hsl(0 0% 9%);
}
</style>
