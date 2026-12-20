<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, type Component } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import {
    Bell,
    BookText,
    BriefcaseBusiness,
    CalendarClock,
    DownloadCloud,
    Files,
    Folders,
    House,
    LayoutGrid,
    Megaphone,
    MessageSquare,
    PanelLeftClose,
    PanelLeftOpen,
    Settings,
    Tags,
    UsersRound,
} from 'lucide-vue-next';
import IconaDelloStudio from '@/components/IconaDelloStudio.vue';
import UserMenuContent from '@/components/UserMenuContent.vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { DropdownMenu, DropdownMenuContent, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { voceAccesa } from '@/lib/menu/voceAccesa';
import { usePermission } from '@/composables/permissions';
import { getInitials } from '@/composables/useInitials';
import { useMenuAmministratore } from '@/composables/useMenuAmministratore';
import { Permission } from '@/enums/Permission';
import type { Auth } from '@/types';

interface VoceSidebar {
    chiave: string;
    titolo: string;
    href: string;
    icona: Component;
    esterno?: boolean;
    badge?: number;
    puntoAvviso?: boolean;
}

interface GruppoSidebar {
    chiave: string;
    titolo: string;
    voci: VoceSidebar[];
}

const props = withDefaults(
    defineProps<{
        /** Modalità cassetto mobile: sempre espansa, senza pulsante comprimi. */
        mobile?: boolean;
    }>(),
    {
        mobile: false,
    },
);

const emit = defineEmits<{
    (e: 'naviga'): void;
}>();

const page = usePage();
const { generatePath, hasPermission, hasRole } = usePermission();
const { ridotta, alternaRidotta } = useMenuAmministratore();

const compatta = computed(() => !props.mobile && ridotta.value);

/**
 * «Impostazioni» c'è per chi può aprire almeno una scheda della pagina, come nel menu in alto (`AppHeader.vue`): gli stessi permessi
 * dell'elenco delle schede del server (`ImpostazioniController::SCHEDE`, una prova li confronta), più il ruolo amministratore. Il registro
 * delle modifiche non vale per i ruoli del portale. Il collaboratore, che vede gli utenti, trova la voce anche con il menu di lato.
 */
const permessiDelleImpostazioni = [Permission.MANAGE_GENERAL_SETTINGS, Permission.VIEW_USERS, Permission.VIEW_REGISTRO_MODIFICHE];
const apreLeImpostazioni = computed(() =>
    hasRole(['amministratore']) ||
    hasPermission(permessiDelleImpostazioni.filter(p => p !== Permission.VIEW_REGISTRO_MODIFICHE)) ||
    (hasPermission([Permission.VIEW_REGISTRO_MODIFICHE]) && !hasRole(['utente', 'fornitore']))
);
const auth = computed<Auth>(() => page.props.auth as Auth);
const nomeStudio = computed<string | null>(() => {
    const studio = String((page.props as { studio_nome?: string | null }).studio_nome ?? '').trim();
    if (studio !== '') {
        return studio;
    }
    const nomeApp = String((page.props as { name?: string | null }).name ?? '').trim();
    if (nomeApp !== '' && nomeApp.toLowerCase() !== 'kondomanager') {
        return nomeApp;
    }
    return null;
});
const inboxCount = computed(() => Number((page.props as Record<string, unknown>).inbox_count ?? 0));
const updateAvailable = computed(() => Boolean((page.props as { system_update?: { available?: boolean } }).system_update?.available));
const allegatiInAttesa = computed(() => Number((page.props as Record<string, unknown>).allegati_in_attesa ?? 0));
const commentiInAttesa = computed(() => Number((page.props as Record<string, unknown>).commenti_in_attesa ?? 0));

const puoAprireAllegati = computed(
    () =>
        hasPermission([Permission.ACCESS_ADMIN_PANEL]) &&
        hasPermission([Permission.VIEW_ATTACHMENTS_SEGNALAZIONI, Permission.VIEW_ATTACHMENTS_COMUNICAZIONI]),
);

const puoAprireCommenti = computed(
    () =>
        hasPermission([Permission.ACCESS_ADMIN_PANEL]) &&
        hasPermission([Permission.VIEW_COMMENTS_SEGNALAZIONI, Permission.VIEW_COMMENTS_COMUNICAZIONI]),
);

const attiva = (href: string): boolean => voceAccesa(page.url, href);

const gruppi = computed<GruppoSidebar[]>(() => {
    const panoramica: VoceSidebar[] = [
        {
            chiave: 'dashboard',
            titolo: trans('appHeader.dashboard'),
            href: generatePath('dashboard'),
            icona: LayoutGrid,
        },
    ];
    if (hasPermission([Permission.ACCESS_ADMIN_PANEL]) && hasPermission([Permission.VIEW_EVENTS])) {
        panoramica.push({
            chiave: 'inbox',
            titolo: 'Da fare',
            href: route('admin.inbox'),
            icona: Bell,
            badge: inboxCount.value > 0 ? inboxCount.value : undefined,
        });
    }

    const studio: VoceSidebar[] = [];
    if (hasPermission([Permission.VIEW_CONDOMINI])) {
        studio.push({
            chiave: 'condomini',
            titolo: trans('appHeader.condomini'),
            href: '/condomini',
            icona: House,
        });
    }
    if (hasPermission([Permission.IMPORTA_DATI])) {
        studio.push({
            chiave: 'importa',
            titolo: trans('appHeader.importaDati'),
            href: '/importa-dati',
            icona: DownloadCloud,
        });
    }
    if (hasPermission([Permission.VIEW_ANAGRAFICHE])) {
        studio.push(
            {
                chiave: 'anagrafiche',
                titolo: trans('appHeader.anagrafiche'),
                href: generatePath('anagrafiche'),
                icona: UsersRound,
            },
            {
                chiave: 'fornitori',
                titolo: trans('appHeader.fornitori'),
                href: generatePath('fornitori'),
                icona: BriefcaseBusiness,
            },
        );
    }

    const attivita: VoceSidebar[] = [];
    if (hasPermission([Permission.VIEW_COMUNICAZIONI])) {
        attivita.push({
            chiave: 'bacheca',
            titolo: trans('appHeader.bacheca'),
            href: generatePath('comunicazioni'),
            icona: Megaphone,
        });
    }
    if (hasPermission([Permission.VIEW_SEGNALAZIONI])) {
        attivita.push({
            chiave: 'segnalazioni',
            titolo: trans('appHeader.segnalazioni'),
            href: generatePath('segnalazioni'),
            icona: Tags,
        });
    }
    if (hasPermission([Permission.VIEW_ARCHIVE_DOCUMENTS])) {
        attivita.push({
            chiave: 'documenti',
            titolo: trans('appHeader.documenti'),
            href: hasPermission([Permission.ACCESS_ADMIN_PANEL])
                ? generatePath('documenti')
                : generatePath('categorie-documenti'),
            icona: Folders,
        });
    }
    if (hasPermission([Permission.VIEW_EVENTS])) {
        attivita.push({
            chiave: 'agenda',
            titolo: trans('appHeader.agenda'),
            href: generatePath('eventi'),
            icona: CalendarClock,
        });
    }
    if (puoAprireAllegati.value) {
        attivita.push({
            chiave: 'allegati',
            titolo: trans('appHeader.allegati'),
            href: '/admin/allegati',
            icona: Files,
            badge: allegatiInAttesa.value > 0 ? allegatiInAttesa.value : undefined,
        });
    }
    if (puoAprireCommenti.value) {
        attivita.push({
            chiave: 'commenti',
            titolo: trans('appHeader.commenti'),
            href: '/admin/commenti',
            icona: MessageSquare,
            badge: commentiInAttesa.value > 0 ? commentiInAttesa.value : undefined,
        });
    }

    const supporto: VoceSidebar[] = [
        {
            chiave: 'docs',
            titolo: trans('appHeader.documentation'),
            href: 'https://kondomanager.com/docs/index.html',
            icona: BookText,
            esterno: true,
        },
    ];
    if (apreLeImpostazioni.value) {
        supporto.push({
            chiave: 'impostazioni',
            titolo: trans('appHeader.settings'),
            href: '/impostazioni',
            icona: Settings,
            puntoAvviso: updateAvailable.value,
        });
    }

    return [
        { chiave: 'panoramica', titolo: 'Panoramica', voci: panoramica },
        { chiave: 'studio', titolo: 'Studio', voci: studio },
        { chiave: 'attivita', titolo: 'Attività', voci: attivita },
        { chiave: 'supporto', titolo: 'Supporto', voci: supporto },
    ].filter((g) => g.voci.length > 0);
});
</script>

<template>
    <aside
        data-sidebar-admin
        :data-compatta="compatta ? 'si' : 'no'"
        class="flex h-full flex-col border-r border-slate-200/80 bg-white text-slate-700 transition-[width] duration-200 dark:border-slate-800/80 dark:bg-[#0d111a] dark:text-slate-300"
        :class="mobile ? 'w-full border-r-0' : compatta ? 'w-[76px]' : 'w-[248px]'"
    >
        <!-- Brand + pulsante comprimi -->
        <div
            class="flex h-14 shrink-0 items-center border-b border-slate-100 px-3.5 dark:border-slate-800/70"
            :class="compatta ? 'justify-center' : 'justify-between gap-2'"
        >
            <Link
                :href="generatePath('dashboard')"
                class="flex min-w-0 items-center gap-2.5 transition-opacity hover:opacity-85"
                @click="emit('naviga')"
            >
                <IconaDelloStudio
                    data-logo-sidebar
                    classe="flex size-8 shrink-0 items-center justify-center rounded-lg bg-slate-900 text-white dark:bg-slate-100 dark:text-slate-900"
                />
                <div v-if="!compatta" class="min-w-0">
                    <div class="truncate text-sm leading-tight font-semibold tracking-tight text-slate-900 dark:text-white">
                        KondoManager
                    </div>
                    <div
                        v-if="nomeStudio"
                        data-nome-studio-sidebar
                        class="truncate text-xs leading-tight text-slate-500 dark:text-slate-400"
                    >
                        {{ nomeStudio }}
                    </div>
                </div>
            </Link>

            <button
                v-if="!mobile && !compatta"
                type="button"
                data-azione="comprimi-sidebar"
                class="flex size-7 shrink-0 cursor-pointer items-center justify-center rounded-lg text-slate-400 transition-colors hover:bg-slate-100 hover:text-slate-700 dark:text-slate-500 dark:hover:bg-slate-800/70 dark:hover:text-slate-200"
                title="Riduci a sole icone"
                aria-label="Riduci barra laterale"
                @click="alternaRidotta"
            >
                <PanelLeftClose class="size-4" />
            </button>
        </div>

        <!-- Pulsante espandi in modalità compatta -->
        <div v-if="!mobile && compatta" class="flex shrink-0 justify-center border-b border-slate-100 py-1 dark:border-slate-800/70">
            <button
                type="button"
                data-azione="espandi-sidebar"
                class="flex size-7 cursor-pointer items-center justify-center rounded-lg text-slate-400 transition-colors hover:bg-slate-100 hover:text-slate-700 dark:text-slate-500 dark:hover:bg-slate-800/70 dark:hover:text-slate-200"
                title="Espandi barra laterale"
                aria-label="Espandi barra laterale"
                @click="alternaRidotta"
            >
                <PanelLeftOpen class="size-4" />
            </button>
        </div>

        <!-- Gruppi di navigazione -->
        <nav
            class="custom-scrollbar min-h-0 flex-1 overflow-y-auto py-2"
            :class="compatta ? 'space-y-2 px-1.5' : 'space-y-2.5 px-2.5'"
        >
            <TooltipProvider :delay-duration="150">
                <div v-for="(gruppo, indiceGruppo) in gruppi" :key="gruppo.chiave">
                    <div
                        v-if="!compatta"
                        class="mb-1 px-2.5 text-xs font-semibold text-slate-500 dark:text-slate-400"
                    >
                        {{ gruppo.titolo }}
                    </div>
                    <div
                        v-else-if="indiceGruppo > 0"
                        class="mx-auto mb-2 h-px w-7 bg-slate-200/80 dark:bg-slate-800"
                    />

                    <div data-lista-voci :class="compatta ? 'space-y-1.5' : 'space-y-0.5'">
                        <template v-for="voce in gruppo.voci" :key="voce.chiave">
                            <Tooltip v-if="compatta">
                                <TooltipTrigger as-child>
                                    <div class="relative flex justify-center" :class="voce.badge ? 'pt-0.5' : ''">
                                        <span
                                            v-if="!voce.esterno && attiva(voce.href)"
                                            aria-hidden="true"
                                            class="absolute top-1/2 -left-1.5 h-4 w-[3px] -translate-y-1/2 rounded-r-full bg-slate-900 dark:bg-slate-100"
                                        />
                                        <a
                                            v-if="voce.esterno"
                                            :href="voce.href"
                                            target="_blank"
                                            rel="noopener"
                                            class="relative flex size-8 items-center justify-center rounded-lg text-slate-500 transition-colors hover:bg-slate-100 hover:text-slate-900 dark:text-slate-400 dark:hover:bg-slate-800/70 dark:hover:text-slate-100"
                                        >
                                            <component :is="voce.icona" class="size-4" />
                                        </a>
                                        <Link
                                            v-else
                                            :href="voce.href"
                                            class="relative flex size-8 items-center justify-center rounded-lg transition-colors"
                                            :class="
                                                attiva(voce.href)
                                                    ? 'border border-slate-200 bg-slate-100 text-slate-900 dark:border-slate-700 dark:bg-slate-800 dark:text-white'
                                                    : 'text-slate-500 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-400 dark:hover:bg-slate-800/70 dark:hover:text-slate-100'
                                            "
                                            @click="emit('naviga')"
                                        >
                                            <component :is="voce.icona" class="size-4" />
                                            <span
                                                v-if="voce.badge"
                                                data-badge-sidebar
                                                class="pointer-events-none absolute -top-1.5 left-[18px] inline-flex h-[16px] min-w-[16px] items-center justify-center rounded-md bg-slate-900 px-1 text-[10px] leading-none font-bold text-white tabular-nums ring-2 ring-white dark:bg-slate-100 dark:text-slate-950 dark:ring-[#0d111a]"
                                            >
                                                {{ voce.badge }}
                                            </span>
                                            <span
                                                v-else-if="voce.puntoAvviso"
                                                class="absolute top-1 right-1 size-2 rounded-full bg-orange-500 ring-2 ring-white dark:ring-[#0d111a]"
                                            />
                                        </Link>
                                    </div>
                                </TooltipTrigger>
                                <TooltipContent side="right" :side-offset="10">
                                    <p>
                                        {{ voce.titolo }}<span v-if="voce.badge" class="ml-1.5 font-semibold tabular-nums">({{ voce.badge }})</span>
                                    </p>
                                </TooltipContent>
                            </Tooltip>

                            <template v-else>
                                <a
                                    v-if="voce.esterno"
                                    :href="voce.href"
                                    target="_blank"
                                    rel="noopener"
                                    class="flex items-center gap-2.5 rounded-lg px-2.5 py-[5px] text-[13px] font-medium text-slate-600 transition-colors hover:bg-slate-100/80 hover:text-slate-900 dark:text-slate-400 dark:hover:bg-slate-800/60 dark:hover:text-slate-100"
                                >
                                    <component :is="voce.icona" class="size-4 shrink-0 opacity-80" />
                                    <span class="truncate">{{ voce.titolo }}</span>
                                </a>
                                <Link
                                    v-else
                                    :href="voce.href"
                                    :aria-current="attiva(voce.href) ? 'page' : undefined"
                                    class="flex items-center gap-2.5 rounded-lg border px-2.5 py-[5px] text-[13px] transition-colors"
                                    :class="
                                        attiva(voce.href)
                                            ? 'border-slate-200 bg-slate-100 font-semibold text-slate-900 dark:border-slate-700/80 dark:bg-slate-800/90 dark:text-white'
                                            : 'border-transparent font-medium text-slate-600 hover:bg-slate-100/80 hover:text-slate-900 dark:text-slate-400 dark:hover:bg-slate-800/60 dark:hover:text-slate-100'
                                    "
                                    @click="emit('naviga')"
                                >
                                    <component
                                        :is="voce.icona"
                                        class="size-4 shrink-0"
                                        :class="attiva(voce.href) ? 'text-slate-900 dark:text-white' : 'opacity-80'"
                                    />
                                    <span class="min-w-0 flex-1 truncate">{{ voce.titolo }}</span>
                                    <span
                                        v-if="voce.badge"
                                        class="inline-flex h-[18px] min-w-[18px] shrink-0 items-center justify-center rounded-md bg-slate-900 px-1.5 text-[11px] font-bold text-white tabular-nums dark:bg-slate-100 dark:text-slate-950"
                                    >
                                        {{ voce.badge }}
                                    </span>
                                    <span
                                        v-else-if="voce.puntoAvviso"
                                        class="size-2 shrink-0 rounded-full bg-orange-500"
                                    />
                                </Link>
                            </template>
                        </template>
                    </div>
                </div>
            </TooltipProvider>
        </nav>

        <!-- Account / stato in fondo alla sidebar -->
        <div class="mt-auto shrink-0 border-t border-slate-100 p-2 dark:border-slate-800/80">
            <DropdownMenu>
                <DropdownMenuTrigger as-child>
                    <button
                        type="button"
                        data-profilo-sidebar
                        class="flex w-full cursor-pointer items-center rounded-xl p-1 text-left transition-colors hover:bg-slate-100/80 dark:hover:bg-slate-800/60"
                        :class="compatta ? 'justify-center' : 'gap-2.5'"
                    >
                        <div class="relative shrink-0">
                            <Avatar class="size-8 rounded-full">
                                <AvatarImage v-if="auth.user.avatar" :src="auth.user.avatar" />
                                <AvatarFallback class="bg-slate-200 text-xs font-bold text-slate-700 dark:bg-slate-800 dark:text-slate-200">
                                    {{ getInitials(auth.user.name) }}
                                </AvatarFallback>
                            </Avatar>
                        </div>
                        <div v-if="!compatta" class="min-w-0 flex-1">
                            <div class="truncate text-[13px] font-semibold text-slate-900 dark:text-slate-100">
                                {{ auth.user.name }}
                            </div>
                            <div class="truncate text-xs text-slate-500 dark:text-slate-400">
                                {{ auth.user.email }}
                            </div>
                        </div>
                    </button>
                </DropdownMenuTrigger>
                <DropdownMenuContent :side="compatta ? 'right' : 'top'" align="start" class="w-56">
                    <UserMenuContent :user="auth.user" />
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    </aside>
</template>
