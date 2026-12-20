<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { useAppearance } from '@/composables/useAppearance';
import { useMenuAmministratore } from '@/composables/useMenuAmministratore';
import { Permission } from '@/enums/Permission';
import TelaioSecondoIlRuolo from '@/layouts/TelaioSecondoIlRuolo.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { type BreadcrumbItem } from '@/types';

type TemaScelto = 'light' | 'dark' | 'system';

const page = usePage();
const { appearance, updateAppearance } = useAppearance();
const { menu, ridotta, vistaDashboard, impostaMenu, impostaRidotta, impostaVistaDashboard } = useMenuAmministratore();

const breadcrumbItems = computed<BreadcrumbItem[]>(() => [
    {
        title: trans('settings.appearance.title'),
        href: '/settings/appearance',
    },
]);

const temaCorrente = computed<TemaScelto>(() => {
    const valore = appearance.value;
    return valore === 'light' || valore === 'dark' || valore === 'system' ? valore : 'system';
});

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

function classeScelta(attiva: boolean): string {
    return attiva
        ? 'border-foreground ring-1 ring-foreground text-foreground font-semibold'
        : 'border-border text-slate-600 hover:border-slate-300 dark:text-slate-300 dark:hover:border-slate-700';
}
</script>

<template>
    <TelaioSecondoIlRuolo :breadcrumbs="breadcrumbItems" sfondo="grigio">
        <Head :title="trans('settings.appearance.title')" />

        <SettingsLayout>
            <div class="space-y-4">
                <div class="grid gap-4 lg:grid-cols-2 lg:items-start">
                    <!-- Il tema -->
                    <section class="min-w-0 rounded-xl border border-border bg-card">
                        <div class="border-b border-slate-100 px-[18px] py-3.5 dark:border-slate-800">
                            <h2 class="text-[15px] font-semibold text-foreground">
                                Il tema
                            </h2>
                            <p class="mt-0.5 text-[13px] text-muted-foreground">
                                {{ trans('settings.appearance.description') }}
                            </p>
                        </div>

                        <div class="px-[18px] py-4">
                            <div class="grid grid-cols-3 gap-3">
                                <button
                                    type="button"
                                    :aria-pressed="temaCorrente === 'light' ? 'true' : 'false'"
                                    class="cursor-pointer rounded-xl border p-2.5 text-center text-[13px] transition-colors"
                                    :class="classeScelta(temaCorrente === 'light')"
                                    @click="updateAppearance('light')"
                                >
                                    <div class="mb-2 flex h-[68px] overflow-hidden rounded-md border border-slate-200 bg-slate-50">
                                        <div class="flex flex-1 flex-col gap-1.5 p-2">
                                            <i class="block h-1.5 w-[70%] rounded-xs bg-slate-200" />
                                            <i class="block h-1.5 w-full rounded-xs bg-slate-200" />
                                            <i class="block h-1.5 w-1/2 rounded-xs bg-slate-200" />
                                        </div>
                                    </div>
                                    <span>{{ trans('settings.appearance.tabs.light') }}</span>
                                </button>

                                <button
                                    type="button"
                                    :aria-pressed="temaCorrente === 'dark' ? 'true' : 'false'"
                                    class="cursor-pointer rounded-xl border p-2.5 text-center text-[13px] transition-colors"
                                    :class="classeScelta(temaCorrente === 'dark')"
                                    @click="updateAppearance('dark')"
                                >
                                    <div class="mb-2 flex h-[68px] overflow-hidden rounded-md border border-slate-800 bg-slate-950">
                                        <div class="flex flex-1 flex-col gap-1.5 p-2">
                                            <i class="block h-1.5 w-[70%] rounded-xs bg-slate-800" />
                                            <i class="block h-1.5 w-full rounded-xs bg-slate-800" />
                                            <i class="block h-1.5 w-1/2 rounded-xs bg-slate-800" />
                                        </div>
                                    </div>
                                    <span>{{ trans('settings.appearance.tabs.dark') }}</span>
                                </button>

                                <button
                                    type="button"
                                    :aria-pressed="temaCorrente === 'system' ? 'true' : 'false'"
                                    class="cursor-pointer rounded-xl border p-2.5 text-center text-[13px] transition-colors"
                                    :class="classeScelta(temaCorrente === 'system')"
                                    @click="updateAppearance('system')"
                                >
                                    <div class="mb-2 flex h-[68px] overflow-hidden rounded-md border bg-linear-to-r from-slate-50 from-50% to-slate-950 to-50%">
                                        <div class="flex flex-1 flex-col gap-1.5 p-2">
                                            <i class="block h-1.5 w-[70%] rounded-xs bg-slate-400" />
                                            <i class="block h-1.5 w-full rounded-xs bg-slate-400" />
                                            <i class="block h-1.5 w-1/2 rounded-xs bg-slate-400" />
                                        </div>
                                    </div>
                                    <span>{{ trans('settings.appearance.tabs.system') }}</span>
                                </button>
                            </div>
                        </div>
                    </section>

                    <!-- Menu e barra laterale -->
                    <section class="min-w-0 rounded-xl border border-border bg-card">
                        <div class="border-b border-slate-100 px-[18px] py-3.5 dark:border-slate-800">
                            <h2 class="text-[15px] font-semibold text-foreground">
                                Navigazione
                            </h2>
                            <p class="mt-0.5 text-[13px] text-muted-foreground">
                                Posizione e stile del menu su questo dispositivo.
                            </p>
                        </div>

                        <div class="space-y-4 px-[18px] py-4">
                            <div class="grid grid-cols-2 gap-3">
                                <button
                                    type="button"
                                    :aria-pressed="menu === 'alto' ? 'true' : 'false'"
                                    class="cursor-pointer rounded-xl border p-2.5 text-center text-[13px] transition-colors"
                                    :class="classeScelta(menu === 'alto')"
                                    @click="impostaMenu('alto')"
                                >
                                    <div class="mb-2 flex h-[58px] flex-col overflow-hidden rounded-md border bg-slate-50 dark:bg-slate-950">
                                        <div class="h-2.5 border-b bg-card" />
                                        <div class="flex flex-1 flex-col gap-1.5 p-2">
                                            <i class="block h-1.5 w-[70%] rounded-xs bg-slate-200 dark:bg-slate-800" />
                                            <i class="block h-1.5 w-full rounded-xs bg-slate-200 dark:bg-slate-800" />
                                        </div>
                                    </div>
                                    <span>In alto</span>
                                </button>

                                <button
                                    type="button"
                                    :aria-pressed="menu === 'lato' ? 'true' : 'false'"
                                    class="cursor-pointer rounded-xl border p-2.5 text-center text-[13px] transition-colors"
                                    :class="classeScelta(menu === 'lato')"
                                    @click="impostaMenu('lato')"
                                >
                                    <div class="mb-2 flex h-[58px] overflow-hidden rounded-md border bg-slate-50 dark:bg-slate-950">
                                        <div class="w-5 border-r bg-card" />
                                        <div class="flex flex-1 flex-col gap-1.5 p-2">
                                            <i class="block h-1.5 w-[70%] rounded-xs bg-slate-200 dark:bg-slate-800" />
                                            <i class="block h-1.5 w-full rounded-xs bg-slate-200 dark:bg-slate-800" />
                                        </div>
                                    </div>
                                    <span>Di lato</span>
                                </button>
                            </div>

                            <div v-if="menu === 'lato'" class="grid grid-cols-2 gap-3 border-t border-slate-100 pt-3.5 dark:border-slate-800">
                                <button
                                    type="button"
                                    :aria-pressed="!ridotta ? 'true' : 'false'"
                                    class="cursor-pointer rounded-xl border px-3 py-2 text-center text-[13px] transition-colors"
                                    :class="classeScelta(!ridotta)"
                                    @click="impostaRidotta(false)"
                                >
                                    Estesa con etichette
                                </button>
                                <button
                                    type="button"
                                    :aria-pressed="ridotta ? 'true' : 'false'"
                                    class="cursor-pointer rounded-xl border px-3 py-2 text-center text-[13px] transition-colors"
                                    :class="classeScelta(ridotta)"
                                    @click="impostaRidotta(true)"
                                >
                                    Compatta (solo icone)
                                </button>
                            </div>
                        </div>
                    </section>
                </div>

                <!-- Vista predefinita della dashboard -->
                <section v-if="haPannelloAmministrazione" class="min-w-0 rounded-xl border border-border bg-card">
                    <div class="border-b border-slate-100 px-[18px] py-3.5 dark:border-slate-800">
                        <h2 class="text-[15px] font-semibold text-foreground">
                            Vista predefinita della dashboard
                        </h2>
                        <p class="mt-0.5 text-[13px] text-muted-foreground">
                            Quale scheda aprire subito quando entri nella dashboard dello studio.
                        </p>
                    </div>

                    <div class="px-[18px] py-4">
                        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                            <button
                                v-for="vista in (['panoramica', 'finanze', 'scadenze', 'monitoraggio'] as const)"
                                :key="vista"
                                type="button"
                                :aria-pressed="vistaDashboard === vista ? 'true' : 'false'"
                                class="cursor-pointer rounded-xl border px-3 py-2.5 text-center text-[13px] capitalize transition-colors"
                                :class="classeScelta(vistaDashboard === vista)"
                                @click="impostaVistaDashboard(vista)"
                            >
                                {{ vista }}
                            </button>
                        </div>
                    </div>

                    <div class="border-t border-slate-100 px-[18px] py-2.5 text-xs text-muted-foreground dark:border-slate-800">
                        Le preferenze valgono subito su questo dispositivo e sono sincronizzate con la voce «Aspetto» del menu account.
                    </div>
                </section>
            </div>
        </SettingsLayout>
    </TelaioSecondoIlRuolo>
</template>
