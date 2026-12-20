<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, ref, type Component } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { BellRing, BookOpen, KeyRound, Lock, ShieldCheck, UserRound } from 'lucide-vue-next';
import { trans } from 'laravel-vue-i18n';
import GuidaDelProfiloStudio from '@/components/settings/GuidaDelProfiloStudio.vue';
import { usePermission } from '@/composables/permissions';

interface VoceProfilo {
    chiave: string;
    titolo: string;
    href: string;
    icona: Component;
    protetta?: boolean;
}

const props = withDefaults(
    defineProps<{
        contentClass?: string;
    }>(),
    {
        contentClass: 'w-full',
    },
);

const page = usePage();
const { generatePath, getRolePrefix } = usePermission();

const guidaAperta = ref(false);

// La guida del profilo è scritta per lo studio («Ruolo e accesso nello studio»): il condòmino, che per ora vede il profilo nel telaio di oggi, non la
// vede. La sua guida arriva con il portale, nella tappa 11 della 1.13.0-beta.5.
const guidaDelloStudio = computed(() => getRolePrefix() !== 'user');

const nomeUtente = computed(() => {
    const auth = (page.props as { auth?: { user?: { name?: string } } }).auth;
    return auth?.user?.name || trans('settings.layout.title');
});

const percorsoAttuale = computed(() => {
    const url = typeof page.url === 'string' && page.url !== '' ? page.url : window.location.pathname;
    return url.split('?')[0].replace(/\/+$/, '') || '/';
});

const schede = computed<VoceProfilo[]>(() => [
    {
        chiave: 'profile',
        titolo: trans('settings.layout.nav.profile'),
        href: '/settings/profile',
        icona: UserRound,
    },
    {
        chiave: 'password',
        titolo: trans('settings.layout.nav.password'),
        href: '/settings/password',
        icona: KeyRound,
    },
    {
        chiave: 'two-factor',
        titolo: trans('settings.layout.nav.two_factor'),
        href: '/settings/two-factor',
        icona: ShieldCheck,
        protetta: true,
    },
    {
        chiave: 'notifications',
        titolo: trans('settings.layout.nav.notifications'),
        href: generatePath('settings/notifications'),
        icona: BellRing,
    },
]);

function schedaAttiva(href: string): boolean {
    const normalizzato = href.split('?')[0].replace(/\/+$/, '') || '/';
    return percorsoAttuale.value === normalizzato;
}
</script>

<template>
    <div class="mx-auto w-full max-w-7xl space-y-6 px-4 py-6 sm:px-6">
        <h1 class="sr-only">{{ nomeUtente }}</h1>

        <!-- Riga unica in testa (variante A2): barra bianca compatta con scheda attiva nera + Guida nera -->
        <div
            data-riga="intestazione"
            class="flex flex-col gap-2.5 sm:flex-row sm:items-center sm:justify-between"
        >
            <nav
                data-nav-profilo
                :aria-label="trans('settings.layout.title')"
                class="grid w-full grid-cols-2 gap-1 rounded-[10px] border border-border bg-card p-1 shadow-2xs sm:inline-flex sm:w-auto sm:flex-wrap sm:items-center"
            >
                <Link
                    v-for="voce in schede"
                    :key="voce.chiave"
                    :href="voce.href"
                    :data-scheda="voce.chiave"
                    :aria-current="schedaAttiva(voce.href) ? 'page' : undefined"
                    class="inline-flex h-8 items-center justify-center gap-1.5 rounded-[7px] px-3.5 text-[13px] whitespace-nowrap transition-colors sm:h-7"
                    :class="
                        schedaAttiva(voce.href)
                            ? 'bg-neutral-950 font-semibold text-white shadow-2xs dark:bg-white dark:text-neutral-950'
                            : 'font-medium text-slate-600 hover:bg-muted/70 hover:text-foreground dark:text-slate-400 dark:hover:text-slate-100'
                    "
                >
                    <component :is="voce.icona" class="size-3.5 shrink-0" />
                    <span>{{ voce.titolo }}</span>
                    <Lock
                        v-if="voce.protetta"
                        class="size-3 shrink-0 opacity-60"
                        aria-hidden="true"
                    />
                </Link>
            </nav>

            <div data-pulsanti class="ml-auto flex shrink-0 items-center">
                <button
                    v-if="guidaDelloStudio"
                    type="button"
                    data-azione="guida"
                    class="inline-flex h-[30px] cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-2.5 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
                    @click="guidaAperta = true"
                >
                    <BookOpen class="size-3.5" aria-hidden="true" />
                    <span>Guida</span>
                </button>
            </div>
        </div>

        <section :class="props.contentClass">
            <slot />
        </section>

        <GuidaDelProfiloStudio v-if="guidaDelloStudio" :open="guidaAperta" @update:open="guidaAperta = $event" />
    </div>
</template>
