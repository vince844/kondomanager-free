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
import AppSidebar from '@/components/AppSidebar.vue';
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import NotaDiLicenza from '@/components/NotaDiLicenza.vue';
import UserMenuContent from '@/components/UserMenuContent.vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Sheet, SheetContent, SheetTrigger } from '@/components/ui/sheet';
import { usePermission } from '@/composables/permissions';
import { getInitials } from '@/composables/useInitials';
import type { Auth, BreadcrumbItemType } from '@/types';

interface Props {
    breadcrumbs?: BreadcrumbItemType[];
    sfondo?: 'grigio';
}

withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
});

const page = usePage();
const auth = computed<Auth>(() => page.props.auth as Auth);
const { generatePath } = usePermission();
const mobileAperto = ref(false);
</script>

<template>
    <div class="relative flex min-h-screen w-full bg-background lg:h-screen lg:overflow-hidden">
        <!-- Sidebar fissa a tutta altezza da lg in su -->
        <div class="hidden h-full shrink-0 lg:block">
            <AppSidebar />
        </div>

        <!-- Colonna contenuto principale -->
        <div scroll-region class="relative flex min-h-screen min-w-0 flex-1 flex-col overscroll-y-contain lg:min-h-0 lg:overflow-y-auto">
            <!-- Barra mobile (< lg) -->
            <header class="flex h-14 items-center justify-between border-b border-border bg-card px-4 lg:hidden">
                <div class="flex items-center gap-2.5">
                    <Sheet v-model:open="mobileAperto">
                        <SheetTrigger as-child>
                            <Button variant="ghost" size="icon" class="size-9" aria-label="Apri menu">
                                <Menu class="size-5" />
                            </Button>
                        </SheetTrigger>
                        <SheetContent side="left" class="w-[264px] p-0">
                            <AppSidebar mobile @naviga="mobileAperto = false" />
                        </SheetContent>
                    </Sheet>

                    <Link :href="generatePath('dashboard')" class="flex items-center gap-2">
                        <IconaDelloStudio
                            classe="flex size-7 shrink-0 items-center justify-center rounded-lg bg-slate-900 text-white dark:bg-slate-100 dark:text-slate-900"
                            classe-km="size-4 fill-current"
                        />
                        <span class="text-sm font-semibold tracking-tight text-foreground">KondoManager</span>
                    </Link>
                </div>

                <DropdownMenu>
                    <DropdownMenuTrigger as-child>
                        <Button variant="ghost" size="icon" class="rounded-full p-1">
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

            <!-- Breadcrumbs quando presenti -->
            <div
                v-if="breadcrumbs.length > 1"
                class="w-full border-b border-sidebar-border/70 bg-background/50 backdrop-blur-sm"
            >
                <div class="mx-auto flex h-12 max-w-7xl items-center px-4 text-neutral-500 sm:px-6">
                    <Breadcrumbs :breadcrumbs="breadcrumbs" />
                </div>
            </div>

            <main data-area-contenuto class="flex-1" :class="sfondo === 'grigio' ? 'bg-slate-50 dark:bg-zinc-950' : ''">
                <slot />
            </main>

            <footer class="border-t border-sidebar-border/70 bg-white dark:border-sidebar-border dark:bg-neutral-950">
                <div class="container mx-auto flex flex-col items-center justify-between px-4 py-3 md:flex-row">
                    <NotaDiLicenza con-versione class="mb-4 md:mb-0" />
                    <div class="flex space-x-6">
                        <a href="https://x.com/kondomanager" class="text-neutral-500 transition hover:text-neutral-700 dark:text-neutral-400 dark:hover:text-neutral-200">
                            <span class="sr-only">Twitter</span>
                            <svg class="h-5 w-5" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path d="M8.29 20.251c7.547 0 11.675-6.253 11.675-11.675 0-.178 0-.355-.012-.53A8.348 8.348 0 0022 5.92a8.19 8.19 0 01-2.357.646 4.118 4.118 0 001.804-2.27 8.224 8.224 0 01-2.605.996 4.107 4.107 0 00-6.993 3.743 11.65 11.65 0 01-8.457-4.287 4.106 4.106 0 001.27 5.477A4.072 4.072 0 012.8 9.713v.052a4.105 4.105 0 003.292 4.022 4.095 4.095 0 01-1.853.07 4.108 4.108 0 003.834 2.85A8.233 8.233 0 012 18.407a11.616 11.616 0 006.29 1.84" />
                            </svg>
                        </a>
                        <a href="https://github.com/vince844/kondomanager-free" class="text-neutral-500 transition hover:text-neutral-700 dark:text-neutral-400 dark:hover:text-neutral-200">
                            <span class="sr-only">GitHub</span>
                            <svg class="h-5 w-5" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path fill-rule="evenodd" d="M12 2C6.477 2 2 6.484 2 12.017c0 4.425 2.865 8.18 6.839 9.504.5.092.682-.217.682-.483 0-.237-.008-.868-.013-1.703-2.782.605-3.369-1.343-3.369-1.343-.454-1.158-1.11-1.466-1.11-1.466-.908-.62.069-.608.069-.608 1.003.07 1.531 1.032 1.531 1.032.892 1.53 2.341 1.088 2.91.832.092-.647.35-1.088.636-1.338-2.22-.253-4.555-1.113-4.555-4.951 0-1.093.39-1.988 1.029-2.688-.103-.253-.446-1.272.098-2.65 0 0 .84-.27 2.75 1.026A9.564 9.564 0 0112 6.844c.85.004 1.705.115 2.504.337 1.909-1.296 2.747-1.027 2.747-1.027.546 1.379.202 2.398.1 2.651.64.7 1.028 1.595 1.028 2.688 0 3.848-2.339 4.695-4.566 4.943.359.309.678.92.678 1.855 0 1.338-.012 2.419-.012 2.747 0 .268.18.58.688.482A10.019 10.019 0 0022 12.017C22 6.484 17.522 2 12 2z" clip-rule="evenodd" />
                            </svg>
                        </a>
                    </div>
                </div>
            </footer>
        </div>
    </div>
</template>
