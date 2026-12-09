<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">

import AppLogo from '@/components/AppLogo.vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { HoverCard, HoverCardContent, HoverCardTrigger } from '@/components/ui/hover-card';
import { Sheet, SheetContent, SheetHeader, SheetTitle, SheetTrigger } from '@/components/ui/sheet';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import UserMenuContent from '@/components/UserMenuContent.vue';
import { getInitials } from '@/composables/useInitials';
import { Link, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { usePermission } from "@/composables/permissions";
import { 
    ListPlus, 
    Library, 
    Settings, 
    HousePlus, 
    Building as BuildingIcon, 
    BookText,
    LayoutGrid, 
    Menu, 
    Table2, 
    HandCoins, 
    Wallet, 
    ChevronRight, 
    ArrowUpDown,
    Gavel
} from 'lucide-vue-next';
import type { Building } from '@/types/buildings';
import type { Esercizio } from '@/types/gestionale/esercizi';
import type { BreadcrumbItem, NavItem, LinkItem, Auth} from '@/types';
import { Permission } from '@/enums/Permission';

const { generatePath, canAccess, hasPermission } = usePermission();

interface Props {
    breadcrumbs?: BreadcrumbItem[];
}

const props = withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
});

const page = usePage();
const auth = computed<Auth>(() => page.props.auth as Auth);
const condominio = computed<Building>(() => page.props.condominio as Building);
// `esercizio` è opzionale: non tutte le pagine del gestionale lo espongono.
// Senza optional chaining il setup del componente andava in errore e SPARIVA
// l'intera barra di navigazione — un prop dimenticato in un controller rendeva
// la pagina inutilizzabile invece di degradare su qualche link in meno.
const esercizio = computed<Esercizio | undefined>(() => page.props.esercizio as Esercizio | undefined);
// `null` è «nessun esercizio aperto» (la pagina lo manda così); una pagina che non manda `esercizio` non dice niente in un senso o nell'altro.
const nessunEsercizioAperto = computed(() => page.props.esercizio === null);
const indirizzoEsercizi = generatePath('gestionale/:condominio/esercizi', { condominio: condominio.value.id });

const isCurrentRoute = (url?: string) => {
    if (!url) return false;
    return page.url === url;
};

const isParentActive = (item: NavItem) => {
    if (item.type !== 'parent') return false;
    return item.children.some(child => 
        canAccess(child) && isCurrentRoute(child.href)
    );
};

const getAccessibleChildren = (item: NavItem): LinkItem[] => {
    if (item.type !== 'parent') return [];
    return item.children.filter(child => canAccess(child));
};

const mainNavItems: NavItem[] = [
    {
        type: 'link',
        title: 'Dashboard',
        href: generatePath('gestionale/:condominio', { condominio: condominio.value.id }),
        icon: LayoutGrid
    },
    {
        type: 'link',
        title: 'Condominio',
        href: generatePath('gestionale/:condominio/struttura', { condominio: condominio.value.id }),
        icon: BuildingIcon
    },
    {
        type: 'link',
        title: 'Immobili',
        href: generatePath('gestionale/:condominio/immobili', { condominio: condominio.value.id }),
        icon: HousePlus,
       
    },
    {
        type: 'link',
        title: 'Tabelle',
        href: generatePath('gestionale/:condominio/tabelle', { condominio: condominio.value.id }),
        icon: Table2,
       
    },
    {
        type: 'link',
        title: 'Esercizi',
        href: generatePath('gestionale/:condominio/esercizi', { condominio: condominio.value.id }),
        icon: Library,
       
    }, 
    // Le tre voci di un esercizio: senza, non c'è un indirizzo da costruire (puntavano a `esercizi/undefined/…`, una pagina 404).
    ...(esercizio.value?.id ? [
    {
        type: 'link',
        title: 'Gestioni',
        href: generatePath('gestionale/:condominio/esercizi/:esercizio/gestioni', { condominio: condominio.value.id, esercizio: esercizio.value.id }),
        icon: ListPlus,
    }, 
    {
        type: 'link',
        title: 'Piani conti',
        href: generatePath('gestionale/:condominio/esercizi/:esercizio/piani-conti', { condominio: condominio.value.id, esercizio: esercizio.value.id }),
        icon: HandCoins,
    },
    {
        type: 'link',
        title: 'Piani rate',
        href: generatePath('gestionale/:condominio/esercizi/:esercizio/piani-rate', { condominio: condominio.value.id, esercizio: esercizio.value.id }),
        icon: Wallet,
    },
    ] as NavItem[] : []),
    {
        type: 'link',
        title: 'Movimenti',
        href: generatePath('gestionale/:condominio/movimenti', { condominio: condominio.value.id }),
        icon: ArrowUpDown,
    },
    // Le assemblee (1.12.0-beta.13): l'archivio del condominio, per chi vede le assemblee. Con dieci voci la barra si riprova a 1.280 pixel e nel cassetto
    // del telefono.
    {
        type: 'link',
        title: 'Assemblee',
        href: generatePath('gestionale/:condominio/assemblee', { condominio: condominio.value.id }),
        icon: Gavel,
        permissions: [Permission.VIEW_ASSEMBLEE, Permission.MANAGE_ASSEMBLEE],
    }
]; 

// Il collegamento al codice sta nel piede della pagina (decisione 573): qui lascerebbe meno posto alle voci del gestionale.
const rightNavItems: LinkItem[] = [
    {
        type: 'link',
        title: 'Documentazione',
        href: 'https://kondomanager.com/docs/index.html',
        icon: BookText,
        external: true,
    },
    {
        type: 'link',
        title: 'Impostazioni',
        href: '/impostazioni',
        icon: Settings,
        external: false,
    },
];

 // Filtered items
const accessibleMainItems = computed(() => 
    mainNavItems
        .filter(item => canAccess(item))
        .filter(item => item.type === 'link' || getAccessibleChildren(item).length > 0)
);

const accessibleRightItems = computed(() => 
    rightNavItems.filter(item => canAccess(item))
);

// Mobile menu state
const expandedMobileItems = ref<Set<string>>(new Set());

const toggleMobileItem = (title: string) => {
    if (expandedMobileItems.value.has(title)) {
        expandedMobileItems.value.delete(title);
    } else {
        expandedMobileItems.value.add(title);
    }
};

const isMobileItemExpanded = (title: string) => expandedMobileItems.value.has(title);

</script>

<template>
    <div>
        <!-- HEADER -->
        <!-- `no-print`: su carta la barra dell'applicazione non serve, e nella prima
             stampa del prospetto F24 lasciava in cima l'hamburger e l'avatar. -->
        <div class="no-print border-b border-sidebar-border/80 bg-background/95 backdrop-blur">
            <div class="mx-auto flex h-16 items-center px-4 md:max-w-7xl">

                <!-- MOBILE MENU: anche sul tablet e sui portatili piccoli, fino a 1.280 pixel; con il menu intero a 1.024 pixel la barra usciva dallo schermo -->
                <div class="min-[1240px]:hidden">
                    <Sheet>
                        <SheetTrigger as-child>
                            <Button
                                variant="ghost"
                                size="icon"
                                class="mr-2 h-9 w-9"
                            >
                                <Menu class="h-5 w-5" />
                            </Button>
                        </SheetTrigger>

                        <!-- MOBILE DRAWER: alto quanto la finestra, scorre (Coda 733): sotto i 700 pixel di altezza «Impostazioni» restava sotto il bordo -->
                        <SheetContent side="left" class="w-[300px] overflow-y-auto p-6">
                            <SheetHeader>
                                <AppLogoIcon class="size-6 text-black dark:text-white" />
                            </SheetHeader>

                            <div class="flex flex-col gap-3 py-6">
                                <!-- MOBILE: MAIN LINKS -->
                                <template v-for="item in accessibleMainItems" :key="item.title">
                                    <nav v-if="item.type === 'parent'">
                                        <button
                                            @click="toggleMobileItem(item.title)"
                                            class="w-full flex items-center justify-between rounded-lg px-3 py-2 text-sm font-medium hover:bg-accent"
                                            :class="isParentActive(item) ? 'bg-accent text-accent-foreground' : ''"
                                        >
                                            <div class="flex items-center gap-3">
                                                <component v-if="item.icon" :is="item.icon" class="h-5 w-5" />
                                                {{ item.title }}
                                            </div>
                                            <ChevronRight :class="isMobileItemExpanded(item.title) ? 'rotate-90' : ''" class="transition-transform" />
                                        </button>

                                        <div v-show="isMobileItemExpanded(item.title)" class="mt-1 space-y-1 pl-6">
                                            <Link
                                                v-for="child in getAccessibleChildren(item)"
                                                :key="child.title"
                                                :href="child.href"
                                                class="block rounded-lg px-3 py-2 text-sm hover:bg-accent"
                                                :class="isCurrentRoute(child.href) ? 'bg-accent text-accent-foreground' : ''"
                                            >
                                                {{ child.title }}
                                            </Link>
                                        </div>
                                    </nav>

                                    <Link
                                        v-else
                                        :href="item.href"
                                        class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm hover:bg-accent"
                                        :class="isCurrentRoute(item.href) ? 'bg-accent text-accent-foreground' : ''"
                                    >
                                        <component v-if="item.icon" :is="item.icon" class="h-5 w-5" />
                                        {{ item.title }}
                                    </Link>
                                </template>

                                <!-- Senza esercizio aperto: al posto delle tre voci -->
                                <Link
                                    v-if="nessunEsercizioAperto"
                                    :href="indirizzoEsercizi"
                                    class="self-start rounded-md border border-amber-200 bg-amber-50 px-3 py-1.5 text-xs font-medium text-amber-800 hover:bg-amber-100 dark:border-amber-900/60 dark:bg-amber-950/40 dark:text-amber-200"
                                >
                                    Nessun esercizio in corso
                                </Link>

                                <!-- MOBILE RIGHT NAV -->
                                <div class="my-4 h-px bg-border" />

                                <template v-for="item in rightNavItems" :key="item.title">
                                    <a
                                        v-if="item.external"
                                        :href="item.href"
                                        target="_blank"
                                        rel="noopener"
                                        class="flex items-center gap-3 px-3 py-2 text-sm hover:bg-accent rounded-lg"
                                    >
                                        <component :is="item.icon" class="h-5 w-5" />
                                        {{ item.title }}
                                    </a>

                                    <Link
                                        v-else
                                        :href="item.href"
                                        class="flex items-center gap-3 px-3 py-2 text-sm hover:bg-accent rounded-lg"
                                    >
                                        <component :is="item.icon" class="h-5 w-5" />
                                        {{ item.title }}
                                    </Link>
                                </template>
                            </div>
                        </SheetContent>
                    </Sheet>
                </div>

                <!-- LOGO -->
                <Link :href="generatePath('dashboard')" class="flex items-center gap-2 hover:opacity-80">
                    <AppLogo class="hidden h-6 min-[1240px]:block" />
                </Link>

                <!-- DESKTOP MENU -->
                <div class="hidden min-[1240px]:flex min-[1240px]:flex-1 h-full">
                    <!-- Le voci mai su due righe, e strette quanto basta perché da 1.240 pixel ci stiano tutte, «Assemblee» compresa (decisione 573). -->
                    <nav class="ml-2 flex items-center gap-0.5 h-full">
                        <template v-for="item in accessibleMainItems" :key="item.title">

                            <!-- DESKTOP PARENT -->
                            <HoverCard v-if="item.type === 'parent'" :open-delay="120" :close-delay="120">
                                <HoverCardTrigger as-child>
                                    <Button
                                        variant="ghost"
                                        class="h-9 px-2 gap-0 flex shrink-0 items-center whitespace-nowrap text-sm font-medium"
                                        :class="isParentActive(item) ? 'bg-accent text-accent-foreground' : 'hover:bg-accent'"
                                    >
                                        <component v-if="item.icon" :is="item.icon" class="mr-1.5 h-4 w-4" />
                                        {{ item.title }}
                                    </Button>
                                </HoverCardTrigger>

                                <HoverCardContent align="start" class="w-48 p-2">
                                    <nav class="space-y-1">
                                        <Link
                                            v-for="child in getAccessibleChildren(item)"
                                            :key="child.title"
                                            :href="child.href"
                                            class="block px-3 py-2 rounded-md text-sm hover:bg-accent"
                                            :class="isCurrentRoute(child.href) ? 'bg-accent text-accent-foreground' : ''"
                                        >
                                            {{ child.title }}
                                        </Link>
                                    </nav>
                                </HoverCardContent>
                            </HoverCard>

                            <!-- DESKTOP DIRECT LINK -->
                            <Link
                                v-else
                                :href="item.href"
                                class="h-9 px-2 flex shrink-0 items-center whitespace-nowrap text-sm font-medium rounded-md"
                                :class="isCurrentRoute(item.href) ? 'bg-accent text-accent-foreground' : 'hover:bg-accent'"
                            >
                                <component v-if="item.icon" :is="item.icon" class="mr-1.5 h-4 w-4" />
                                {{ item.title }}
                            </Link>
                        </template>

                        <!-- Senza esercizio aperto: al posto delle tre voci -->
                        <Link
                            v-if="nessunEsercizioAperto"
                            :href="indirizzoEsercizi"
                            title="Vai agli esercizi"
                            class="ml-1 flex h-6 shrink-0 items-center whitespace-nowrap rounded-md border border-amber-200 bg-amber-50 px-2 text-xs font-medium text-amber-800 hover:bg-amber-100 dark:border-amber-900/60 dark:bg-amber-950/40 dark:text-amber-200"
                        >
                            Nessun esercizio in corso
                        </Link>
                    </nav>
                </div>

                <!-- RIGHT SECTION -->
                <div class="ml-auto flex items-center gap-2">
                    <div class="hidden min-[1240px]:flex gap-1">
                        <TooltipProvider>
                            <template v-for="item in rightNavItems" :key="item.title">
                                <Tooltip>
                                    <TooltipTrigger>
                                        <Button variant="ghost" size="icon" class="h-9 w-9">
                                            <a
                                                v-if="item.external"
                                                :href="item.href"
                                                target="_blank"
                                                rel="noopener"
                                            >
                                                <component :is="item.icon" class="size-5 opacity-80" />
                                            </a>
                                            <Link v-else :href="item.href">
                                                <component :is="item.icon" class="size-5 opacity-80" />
                                            </Link>
                                        </Button>
                                    </TooltipTrigger>
                                    <TooltipContent><p>{{ item.title }}</p></TooltipContent>
                                </Tooltip>
                            </template>
                        </TooltipProvider>
                    </div>

                    <!-- USER MENU -->
                    <DropdownMenu>
                        <DropdownMenuTrigger as-child>
                            <Button
                                variant="ghost"
                                size="icon"
                                class="relative rounded-full p-1"
                            >
                                <Avatar class="size-8 rounded-full ring-1 ring-transparent">
                                    <AvatarImage v-if="auth.user.avatar" :src="auth.user.avatar" />
                                    <AvatarFallback class="bg-neutral-200 dark:bg-neutral-700">
                                        {{ getInitials(auth.user.name) }}
                                    </AvatarFallback>
                                </Avatar>
                            </Button>
                        </DropdownMenuTrigger>

                        <DropdownMenuContent align="end" class="w-56">
                            <UserMenuContent :user="auth.user" />
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>
            </div>
        </div>

        <!-- BREADCRUMBS -->
        <div v-if="props.breadcrumbs.length > 1" class="flex w-full border-b border-sidebar-border/70">
            <div class="mx-auto flex h-12 w-full items-center justify-start px-4 text-neutral-500 md:max-w-7xl">
                <Breadcrumbs :breadcrumbs="breadcrumbs">
                    <!-- Forward dello slot condominio -->
                    <template #breadcrumb-condominio>
                        <slot name="breadcrumb-condominio" />
                    </template>
                    <template #breadcrumb-esercizio>
                        <slot name="breadcrumb-esercizio" />
                    </template>
                </Breadcrumbs>
            </div>
        </div>
    </div>
</template>
