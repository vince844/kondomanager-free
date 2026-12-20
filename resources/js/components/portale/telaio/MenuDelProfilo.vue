<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { Lock, LogOut, Mail, Palette, UserRound } from 'lucide-vue-next';
import UserInfo from '@/components/UserInfo.vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useInitials } from '@/composables/useInitials';
import { esciDalPortale } from '@/lib/portale/esci';
import type { User } from '@/types';

withDefaults(
    defineProps<{
        dettagli?: boolean;
        nomePalazzo?: string | null;
        lato?: 'right' | 'top' | 'bottom';
    }>(),
    {
        dettagli: false,
        nomePalazzo: null,
        lato: undefined,
    },
);

const emit = defineEmits<{
    (e: 'aspetto'): void;
}>();

const page = usePage();
const { getInitials } = useInitials();
const aperto = ref(false);

interface UtenteAutenticato {
    name?: string;
    email?: string;
    avatar?: string;
}

const utente = computed<UtenteAutenticato | undefined>(() => {
    const auth = page.props.auth as { user?: UtenteAutenticato } | undefined;
    return auth?.user;
});

const iniziali = computed(() => getInitials(utente.value?.name) || 'U');

function apriAspetto(): void {
    aperto.value = false;
    emit('aspetto');
}

function esci(): void {
    aperto.value = false;
    void esciDalPortale();
}
</script>

<!--
    Il menu dell'avatar è quello dello studio (`UserMenuContent.vue`, decisione 1559): in testa `UserInfo.vue` con l'avatar, il nome e l'email, poi le
    voci di `DropdownMenuItem` con le icone da 16 px, una riga e «Esci». Nella colonna di lato l'avatar e le scritte sono quelli di `AppSidebar.vue`;
    sotto il nome, al posto dell'email, il palazzo quando c'è.
-->
<template>
    <DropdownMenu v-model:open="aperto">
        <DropdownMenuTrigger as-child>
            <button
                v-if="dettagli || lato === 'right'"
                type="button"
                data-profilo-sidebar
                class="flex w-full cursor-pointer items-center rounded-xl p-1 text-left transition-colors hover:bg-slate-100/80 dark:hover:bg-slate-800/60"
                :class="dettagli ? 'gap-2.5' : 'justify-center'"
            >
                <Avatar class="size-8 shrink-0 rounded-full">
                    <AvatarImage v-if="utente?.avatar" :src="utente.avatar" />
                    <AvatarFallback class="bg-slate-200 text-xs font-bold text-slate-700 dark:bg-slate-800 dark:text-slate-200">
                        {{ iniziali }}
                    </AvatarFallback>
                </Avatar>
                <div v-if="dettagli" class="min-w-0 flex-1">
                    <div class="truncate text-[13px] font-semibold text-slate-900 dark:text-slate-100">
                        {{ utente?.name }}
                    </div>
                    <div class="truncate text-xs text-slate-500 dark:text-slate-400">
                        {{ nomePalazzo || utente?.email }}
                    </div>
                </div>
            </button>
            <button
                v-else
                type="button"
                class="flex size-8 shrink-0 cursor-pointer items-center justify-center rounded-full border bg-slate-100 text-xs font-semibold text-slate-700 transition-colors hover:bg-slate-200/70 dark:bg-neutral-800 dark:text-neutral-200 dark:hover:bg-neutral-700"
            >
                <span>{{ iniziali }}</span>
            </button>
        </DropdownMenuTrigger>

        <DropdownMenuContent :side="lato" :align="lato ? 'start' : 'end'" class="w-56">
            <div data-menu-profilo>
                <DropdownMenuLabel class="p-0 font-normal">
                    <div class="flex items-center gap-2 px-1 py-1.5 text-left text-sm">
                        <UserInfo v-if="utente" :user="utente as User" :show-email="true" />
                    </div>
                </DropdownMenuLabel>
                <DropdownMenuSeparator />
                <DropdownMenuGroup>
                    <DropdownMenuItem :as-child="true">
                        <Link class="block w-full" :href="route('user.profilo')">
                            <UserRound class="mr-2 h-4 w-4" />
                            {{ trans('portale.profilo.il_mio_profilo') }}
                        </Link>
                    </DropdownMenuItem>
                    <DropdownMenuItem :as-child="true">
                        <button type="button" data-azione="aspetto" class="flex w-full cursor-pointer items-center" @click="apriAspetto">
                            <Palette class="mr-2 h-4 w-4" />
                            {{ trans('portale.profilo.aspetto') }}
                        </button>
                    </DropdownMenuItem>
                    <DropdownMenuItem :as-child="true">
                        <Link class="block w-full" :href="route('user.profilo.avvisi')">
                            <Mail class="mr-2 h-4 w-4" />
                            {{ trans('portale.profilo.avvisi') }}
                        </Link>
                    </DropdownMenuItem>
                    <DropdownMenuItem :as-child="true">
                        <Link class="block w-full" :href="route('user.profilo.accesso')">
                            <Lock class="mr-2 h-4 w-4" />
                            {{ trans('portale.profilo.password') }}
                        </Link>
                    </DropdownMenuItem>
                </DropdownMenuGroup>
                <DropdownMenuSeparator />
                <DropdownMenuItem :as-child="true">
                    <button type="button" data-azione="esci" class="block w-full" @click="esci">
                        <LogOut class="mr-2 h-4 w-4" />
                        {{ trans('portale.profilo.esci') }}
                    </button>
                </DropdownMenuItem>
            </div>
        </DropdownMenuContent>
    </DropdownMenu>
</template>
