<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { Menu } from 'lucide-vue-next';
import IconaDelloStudio from '@/components/IconaDelloStudio.vue';
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import Footer from '@/components/Footer.vue';
import GestionaleSidebar from '@/components/GestionaleSidebar.vue';
import UserMenuContent from '@/components/UserMenuContent.vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Sheet, SheetContent, SheetTrigger } from '@/components/ui/sheet';
import { usePermission } from '@/composables/permissions';
import { getInitials } from '@/composables/useInitials';
import type { Auth, BreadcrumbItemType } from '@/types';
import type { Building } from '@/types/buildings';

interface Props {
    breadcrumbs?: BreadcrumbItemType[];
}

withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
});

const page = usePage();
const auth = computed<Auth>(() => page.props.auth as Auth);
const condominio = computed<Building | undefined>(() => page.props.condominio as Building | undefined);
const { generatePath } = usePermission();
const mobileAperto = ref(false);
</script>

<template>
    <div class="relative flex min-h-screen w-full bg-background lg:h-screen lg:overflow-hidden print:block print:h-auto print:overflow-visible">
        <!-- Sidebar fissa a tutta altezza da lg in su -->
        <div class="no-print hidden h-full shrink-0 lg:block">
            <GestionaleSidebar />
        </div>

        <!-- Colonna contenuto principale -->
        <div scroll-region class="relative flex min-h-screen min-w-0 flex-1 flex-col overscroll-y-contain lg:min-h-0 lg:overflow-y-auto print:block print:min-h-0 print:overflow-visible">
            <!-- Barra mobile (< lg) -->
            <header class="no-print flex h-14 items-center justify-between border-b border-border bg-card px-4 lg:hidden">
                <div class="flex min-w-0 items-center gap-2.5">
                    <Sheet v-model:open="mobileAperto">
                        <SheetTrigger as-child>
                            <Button variant="ghost" size="icon" class="size-9 shrink-0" aria-label="Apri menu">
                                <Menu class="size-5" />
                            </Button>
                        </SheetTrigger>
                        <SheetContent side="left" class="w-[264px] p-0">
                            <GestionaleSidebar mobile @naviga="mobileAperto = false" />
                        </SheetContent>
                    </Sheet>

                    <Link :href="generatePath('dashboard')" class="flex min-w-0 items-center gap-2">
                        <IconaDelloStudio
                            classe="flex size-7 shrink-0 items-center justify-center rounded-lg bg-slate-900 text-white dark:bg-slate-100 dark:text-slate-900"
                            classe-km="size-4 fill-current"
                        />
                        <span class="truncate text-sm font-semibold tracking-tight text-foreground">
                            {{ condominio?.nome || 'KondoManager' }}
                        </span>
                    </Link>
                </div>

                <DropdownMenu>
                    <DropdownMenuTrigger as-child>
                        <Button variant="ghost" size="icon" class="shrink-0 rounded-full p-1">
                            <Avatar class="size-8 rounded-full">
                                <AvatarImage v-if="auth.user.avatar" :src="auth.user.avatar" />
                                <AvatarFallback class="bg-muted text-xs font-bold">
                                    {{ getInitials(auth.user.name) }}
                                </AvatarFallback>
                            </Avatar>
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end" class="w-56">
                        <UserMenuContent :user="auth.user" />
                    </DropdownMenuContent>
                </DropdownMenu>
            </header>

            <!-- Breadcrumbs quando presenti (con slot condominio ed esercizio inoltrati) -->
            <div
                v-if="breadcrumbs.length > 1"
                class="no-print w-full border-b border-sidebar-border/70 bg-background/50 backdrop-blur-sm"
            >
                <div class="mx-auto flex h-12 max-w-7xl items-center px-4 text-neutral-500 sm:px-6">
                    <Breadcrumbs :breadcrumbs="breadcrumbs">
                        <template #breadcrumb-condominio>
                            <slot name="breadcrumb-condominio" />
                        </template>
                        <template #breadcrumb-esercizio>
                            <slot name="breadcrumb-esercizio" />
                        </template>
                    </Breadcrumbs>
                </div>
            </div>

            <main class="mx-auto flex w-full max-w-7xl flex-1 flex-col gap-4">
                <slot />
            </main>

            <Footer class="no-print" />
        </div>
    </div>
</template>
