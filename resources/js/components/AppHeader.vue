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
import { Sheet, SheetContent, SheetHeader, SheetTrigger } from '@/components/ui/sheet';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import UserMenuContent from '@/components/UserMenuContent.vue';
import TendinaDelMenu from '@/components/menu/TendinaDelMenu.vue';
import { getInitials } from '@/composables/useInitials';
import { Link, usePage } from '@inertiajs/vue3';
import { Settings, BookText, Folders, Megaphone, LayoutGrid, Menu, CalendarClock, House, SquareLibrary, Tags, ChevronRight, BriefcaseBusiness, UsersRound, List, DownloadCloud, Files, MessageSquare } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { usePermission } from "@/composables/permissions";
import { Permission } from '@/enums/Permission';
import { trans } from 'laravel-vue-i18n';
import { voceAccesa } from '@/lib/menu/voceAccesa';
import type { GruppoDellaTendina } from '@/lib/menu/tendinaDelMenu';
import type { BreadcrumbItem, NavItem, LinkItem, Auth } from '@/types';

const { generatePath, canAccess, hasPermission, hasRole } = usePermission();

/**
 * «Impostazioni» c'è per chi può aprire almeno una scheda della pagina: gli stessi permessi dell'elenco delle schede del server
 * (`ImpostazioniController::SCHEDE`, una prova li confronta), più il ruolo amministratore. Il registro delle modifiche non vale per i
 * ruoli del portale, come nella sua pagina.
 */
const permessiDelleImpostazioni = [Permission.MANAGE_GENERAL_SETTINGS, Permission.VIEW_USERS, Permission.VIEW_REGISTRO_MODIFICHE];
const apreLeImpostazioni = computed(() =>
    hasRole(['amministratore']) ||
    hasPermission(permessiDelleImpostazioni.filter(p => p !== Permission.VIEW_REGISTRO_MODIFICHE)) ||
    (hasPermission([Permission.VIEW_REGISTRO_MODIFICHE]) && !hasRole(['utente', 'fornitore']))
);

interface Props { breadcrumbs?: BreadcrumbItem[]; }

const props = withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
});

const page = usePage();
const auth = computed<Auth>(() => page.props.auth as Auth);

// AGGIUNTO: Recupera stato update
const updateAvailable = computed(() => page.props.system_update?.available || false)
const allegatiInAttesa = computed(() => Number(page.props.allegati_in_attesa ?? 0))
// Quanti commenti aspettano una decisione: solo di ciò che chi guarda può approvare (lo decide il server, come per gli allegati).
const commentiInAttesa = computed(() => Number(page.props.commenti_in_attesa ?? 0))
/** Il numero accanto alla voce: gli allegati e i commenti da approvare. Zero, niente numero. */
const numeroInAttesa = (url?: string): number =>
    url === '/admin/allegati' ? allegatiInAttesa.value : url === '/admin/commenti' ? commentiInAttesa.value : 0
const puoAprireAllegati = computed(() =>
    hasPermission([Permission.ACCESS_ADMIN_PANEL]) &&
    hasPermission([
        Permission.VIEW_ATTACHMENTS_SEGNALAZIONI,
        Permission.VIEW_ATTACHMENTS_COMUNICAZIONI,
    ])
)

// La pagina «Commenti» (Coda 657): lo stesso permesso con cui la apre `RegoleCommenti::puoAprirePagina`.
const puoAprireCommenti = computed(() =>
    hasPermission([Permission.ACCESS_ADMIN_PANEL]) &&
    hasPermission([
        Permission.VIEW_COMMENTS_SEGNALAZIONI,
        Permission.VIEW_COMMENTS_COMUNICAZIONI,
    ])
)

// La voce resta accesa anche dentro la sua pagina (Coda 1069). L'Action inbox qui non ha una voce sua: è una pagina della dashboard.
const isCurrentRoute = (url?: string) => voceAccesa(page.url, url, url === '/admin/dashboard' ? ['/admin/inbox'] : []);

// Parent active check
const isParentActive = (item: NavItem) =>
    item.type === 'parent' &&
    item.children.some(child => canAccess(child) && isCurrentRoute(child.href));

// Children filter based on permissions
const getAccessibleChildren = (item: NavItem): LinkItem[] =>
    item.type === 'parent' ? item.children.filter(child => canAccess(child)) : [];

/** Le voci della tendina di un raggruppamento: solo quelle che chi guarda può aprire, in un gruppo solo (la tendina non mostra i titoli dei gruppi). */
const gruppiDellaTendina = (item: NavItem): GruppoDellaTendina[] => [
    { titolo: item.title, voci: getAccessibleChildren(item).map((child) => ({ titolo: child.title, href: child.href, frase: child.frase, icona: child.icon })) },
];

// --- MENU ITEMS (Computed for Reactivity & TS Safety) ---

const mainNavItems = computed<NavItem[]>(() => [
    { type: 'link', title: trans('appHeader.dashboard'), href: generatePath('dashboard'), icon: LayoutGrid },
    {
        // «Condomini» diventa un raggruppamento invece di un link secco: l'importazione dati è
        // il modo in cui un condominio **entra** in Kondomanager, e va cercata dove si cercano i
        // condomìni. Finché non era in nessun menu, all'importatore non ci si arrivava affatto.
        type: 'parent',
        title: trans('appHeader.condomini'),
        icon: House,
        children: [
            { type: 'link', title: trans('appHeader.elencoCondomini'), frase: trans('appHeader.elencoCondominiFrase'), icon: List, href: '/condomini', permissions: [Permission.VIEW_CONDOMINI] },
            { type: 'link', title: trans('appHeader.importaDati'), frase: trans('appHeader.importaDatiFrase'), icon: DownloadCloud, href: '/importa-dati', permissions: [Permission.IMPORTA_DATI] },
        ],
    },
    {
        type: 'parent',
        title: trans('appHeader.rubrica'),
        icon: SquareLibrary,
        children: [
            { type: 'link', title: trans('appHeader.anagrafiche'), frase: trans('appHeader.anagraficheFrase'), icon: UsersRound, href: generatePath('anagrafiche'), permissions: [Permission.VIEW_ANAGRAFICHE] },
            { type: 'link', title: trans('appHeader.fornitori'), frase: trans('appHeader.fornitoriFrase'), icon: BriefcaseBusiness, href: generatePath('fornitori'), permissions: [Permission.VIEW_ANAGRAFICHE] },
        ]
    },
    { type: 'link', title: trans('appHeader.bacheca'), href: generatePath('comunicazioni'), icon: Megaphone, permissions: [Permission.VIEW_COMUNICAZIONI] },
    { type: 'link', title: trans('appHeader.segnalazioni'), href: generatePath('segnalazioni'), icon: Tags, permissions: [Permission.VIEW_SEGNALAZIONI] },
    {
        type: 'link',
        title: trans('appHeader.documenti'),
        href: hasPermission([Permission.ACCESS_ADMIN_PANEL]) ? generatePath('documenti') : generatePath('categorie-documenti'),
        icon: Folders,
        permissions: [Permission.VIEW_ARCHIVE_DOCUMENTS],
    },
    ...(puoAprireAllegati.value
        ? [{
            type: 'link' as const,
            title: trans('appHeader.allegati'),
            href: '/admin/allegati',
            icon: Files,
        }]
        : []),
    ...(puoAprireCommenti.value
        ? [{
            type: 'link' as const,
            title: trans('appHeader.commenti'),
            href: '/admin/commenti',
            icon: MessageSquare,
        }]
        : []),
    { type: 'link', title: trans('appHeader.agenda'), href: generatePath('eventi'), icon: CalendarClock, permissions: [Permission.VIEW_EVENTS] },
]);

const rightNavItems = computed(() =>
    [
        // Il collegamento al codice sta nel piede della pagina (decisione 573).
        { type: 'link', title: trans('appHeader.documentation'), href: 'https://kondomanager.com/docs/index.html', icon: BookText, external: true },
        ...(apreLeImpostazioni.value ? [{
            type: 'link',
            title: trans('appHeader.settings'),
            href: '/impostazioni',
            icon: Settings,
            hasBadge: updateAvailable.value
        }] : []),
    ].filter(item => canAccess(item))
);

const accessibleMainItems = computed(() =>
    mainNavItems.value.filter(item =>
        canAccess(item) &&
        (item.type === 'link' || getAccessibleChildren(item).length > 0)
    )
);

// Mobile expand logic
const expandedMobileItems = ref<Set<string>>(new Set());
const toggleMobileItem = (title: string) =>
    expandedMobileItems.value.has(title)
        ? expandedMobileItems.value.delete(title)
        : expandedMobileItems.value.add(title);
const isMobileItemExpanded = (title: string) =>
    expandedMobileItems.value.has(title);
</script>

<template>
    <div>
        <!-- `relative z-40`: `backdrop-blur` fa dell'intestazione un contesto di sovrapposizione suo, e senza un suo `z-index` la riga che la segue nella
             pagina (il menu dei condomini, «Gestione», «Da fare») passava sopra le tendine del menu, il cui `z-50` vale solo qui dentro. Sotto i `z-50` delle
             finestre e dei menu, che si aprono in fondo alla pagina. -->
        <div class="relative z-40 border-b border-sidebar-border/80 bg-background/95 backdrop-blur">
            <div class="mx-auto flex h-16 items-center px-4 md:max-w-7xl">

                <!-- Il menu compatto fino a 1.280 pixel, come nel gestionale: con il menu intero a 1.024 pixel la barra usciva dallo schermo -->
                <div class="xl:hidden">
                    <Sheet>
                        <SheetTrigger as-child>
                            <Button variant="ghost" size="icon" class="mr-2 h-9 w-9" aria-label="Apri il menu">
                                <Menu class="h-5 w-5" aria-hidden="true" />
                            </Button>
                        </SheetTrigger>

                        <!-- Alto quanto la finestra, scorre (Coda 733): sotto i 700 pixel di altezza «Impostazioni» restava sotto il bordo -->
                        <SheetContent side="left" class="w-[300px] overflow-y-auto p-6">
                            <SheetHeader>
                                <AppLogoIcon class="size-6 text-black dark:text-white" />
                            </SheetHeader>

                            <div class="flex flex-col gap-3 py-6">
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
                                        <span
                                            v-if="numeroInAttesa(item.href) > 0"
                                            data-badge-menu-alto class="ml-auto inline-flex h-[18px] min-w-[18px] shrink-0 items-center justify-center rounded-md bg-slate-900 px-1.5 text-[11px] font-bold text-white tabular-nums dark:bg-slate-100 dark:text-slate-950"
                                        >
                                            {{ numeroInAttesa(item.href) }}
                                        </span>
                                    </Link>
                                </template>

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
                                        :class="isCurrentRoute(item.href) ? 'bg-accent text-accent-foreground' : ''"
                                    >
                                        <component :is="item.icon" class="h-5 w-5" />
                                        {{ item.title }}
                                    </Link>
                                </template>
                            </div>
                        </SheetContent>
                    </Sheet>
                </div>

                <Link :href="generatePath('dashboard')" class="flex items-center gap-2 hover:opacity-80">
                    <AppLogo class="hidden h-6 xl:block" />
                </Link>

                <div class="hidden xl:flex xl:flex-1 h-full">
                    <nav class="ml-6 flex items-center gap-1 h-full">
                        <template v-for="item in accessibleMainItems" :key="item.title">
                            <!-- «Condomini» e «Rubrica»: la tendina comune del menu in alto, con l'icona, la freccia e la frase di ogni voce (decisioni 1444
                                 e 1472). Tutte le voci hanno `px-2`, perché la riga stia nei 1.280 pixel con le due frecce (`TendinaDelMenuMisura.test.ts`). -->
                            <TendinaDelMenu
                                v-if="item.type === 'parent'"
                                aspetto="studio"
                                :titolo="item.title"
                                :icona="item.icon"
                                :gruppi="gruppiDellaTendina(item)"
                                :accesa="isParentActive(item)"
                                :url="page.url"
                                :accende="isCurrentRoute"
                            />

                            <Link
                                v-else
                                :href="item.href"
                                class="h-9 px-2 flex items-center text-sm font-medium rounded-md"
                                :class="isCurrentRoute(item.href) ? 'bg-accent text-accent-foreground' : 'hover:bg-accent'"
                            >
                                <component v-if="item.icon" :is="item.icon" class="mr-2 h-4 w-4" />
                                {{ item.title }}
                                <span
                                    v-if="numeroInAttesa(item.href) > 0"
                                    data-badge-menu-alto class="ml-1.5 inline-flex h-[18px] min-w-[18px] shrink-0 items-center justify-center rounded-md bg-slate-900 px-1.5 text-[11px] font-bold text-white tabular-nums dark:bg-slate-100 dark:text-slate-950"
                                >
                                    {{ numeroInAttesa(item.href) }}
                                </span>
                            </Link>
                        </template>
                    </nav>
                </div>

                <div class="ml-auto flex items-center gap-2">
                    <div class="hidden xl:flex gap-1">
                        <TooltipProvider>
                            <template v-for="item in rightNavItems" :key="item.title">
                                <Tooltip :delay-duration="300">
                                    <!-- Un collegamento solo, con il suo nome: prima era un collegamento dentro un pulsante, e chi usa un lettore di schermo non sapeva dove porta. -->
                                    <TooltipTrigger as-child>
                                        <Button as-child variant="ghost" size="icon" class="h-9 w-9 relative overflow-visible" :class="!item.external && isCurrentRoute(item.href) ? 'bg-accent text-accent-foreground' : ''">
                                            <a v-if="item.external" :href="item.href" target="_blank" rel="noopener" :aria-label="item.title">
                                                <component :is="item.icon" class="size-5 opacity-80" aria-hidden="true" />
                                            </a>
                                            <Link v-else :href="item.href" :aria-label="item.hasBadge ? `${item.title}, aggiornamento disponibile` : item.title">
                                                <span
                                                    v-if="item.hasBadge"
                                                    class="absolute top-1.5 right-1.5 h-2 w-2 rounded-full bg-orange-500 ring-2 ring-white dark:ring-neutral-950 pointer-events-none"
                                                ></span>
                                                <component :is="item.icon" class="size-5 opacity-80" aria-hidden="true" />
                                            </Link>
                                        </Button>
                                    </TooltipTrigger>
                                    <TooltipContent side="bottom" :side-offset="5"> <p>
                                            {{ item.title }}
                                            <span v-if="item.hasBadge" class="ml-1 text-xs text-orange-400 font-medium">
                                                (aggiornamento disponibile)
                                            </span>
                                        </p>
                                    </TooltipContent>
                                </Tooltip>
                            </template>
                        </TooltipProvider>
                    </div>

                    <DropdownMenu>
                        <DropdownMenuTrigger as-child>
                            <Button variant="ghost" size="icon" class="relative rounded-full p-1" aria-label="Il tuo profilo">
                                <Avatar class="size-8 rounded-full ring-1 ring-transparent">
                                    <AvatarImage v-if="auth.user.avatar" :src="auth.user.avatar" />
                                    <AvatarFallback class="bg-neutral-200 dark:bg-neutral-700 font-bold">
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

        <div v-if="props.breadcrumbs.length > 1" class="w-full border-b border-sidebar-border/70 bg-background/50 backdrop-blur-sm">
            <div class="mx-auto h-12 flex items-center px-4 md:max-w-7xl text-neutral-500">
                <Breadcrumbs :breadcrumbs="props.breadcrumbs" />
            </div>
        </div>
    </div>
</template>