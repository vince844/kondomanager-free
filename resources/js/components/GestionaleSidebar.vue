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
    ArrowLeft,
    ArrowUpDown,
    BookText,
    Building as BuildingIcon,
    Gavel,
    HandCoins,
    HousePlus,
    LayoutGrid,
    Library,
    ListPlus,
    PanelLeftClose,
    PanelLeftOpen,
    Settings,
    Table2,
    Wallet,
} from 'lucide-vue-next';
import IconaDelloStudio from '@/components/IconaDelloStudio.vue';
import UserMenuContent from '@/components/UserMenuContent.vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { DropdownMenu, DropdownMenuContent, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { usePermission } from '@/composables/permissions';
import { getInitials } from '@/composables/useInitials';
import { useMenuAmministratore } from '@/composables/useMenuAmministratore';
import { Permission } from '@/enums/Permission';
import type { Auth } from '@/types';
import type { Building } from '@/types/buildings';
import type { Esercizio } from '@/types/gestionale/esercizi';

interface VoceGestionale {
    chiave: string;
    titolo: string;
    href: string;
    icona: Component;
    esterno?: boolean;
    puntoAvviso?: boolean;
}

interface GruppoGestionale {
    chiave: string;
    titolo: string;
    voci: VoceGestionale[];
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
const { generatePath, canAccess, hasPermission } = usePermission();
const { ridotta, alternaRidotta } = useMenuAmministratore();

const compatta = computed(() => !props.mobile && ridotta.value);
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
const condominio = computed<Building | undefined>(() => page.props.condominio as Building | undefined);
const esercizio = computed<Esercizio | undefined>(() => page.props.esercizio as Esercizio | undefined);
// `null` è «nessun esercizio in corso» (la pagina lo manda così, come per la barra in alto); una pagina che non manda `esercizio` non dice niente.
const nessunEsercizioInCorso = computed(() => page.props.esercizio === null);
const VOCI_DELL_ESERCIZIO = ['gestioni', 'piani-conti', 'piani-rate'];
const updateAvailable = computed(() =>
    Boolean((page.props as { system_update?: { available?: boolean } }).system_update?.available),
);

const baseCondominio = computed(() =>
    condominio.value?.id !== undefined
        ? generatePath('gestionale/:condominio', { condominio: condominio.value.id })
        : '',
);

const linkStudio = computed(() =>
    hasPermission([Permission.VIEW_CONDOMINI]) ? '/condomini' : generatePath('dashboard'),
);

const SOTTOPERCORSI_STRUTTURA = [
    'struttura',
    'palazzine',
    'scale',
    'casse',
    'saldi',
    'contributi',
    'recupero-crediti',
    'impostazioni',
    'registro-modifiche',
] as const;

const SOTTOPERCORSI_MOVIMENTI = [
    'movimenti',
    'movimenti-rate',
    'rate-scadute',
    'fatture',
    'pagamenti-fornitori',
    'giroconti',
    'f24',
] as const;

const SOTTOPERCORSI_ESERCIZIO_MOVIMENTI = [
    'scritture',
    'registro-contabilita',
    'rendiconto',
    'stato-patrimoniale',
] as const;

function corrispondePrefisso(attuale: string, prefisso: string): boolean {
    return attuale === prefisso || attuale.startsWith(`${prefisso}/`);
}

function attiva(voce: VoceGestionale): boolean {
    if (voce.esterno) {
        return false;
    }

    const attuale = page.url.split('?')[0].replace(/\/+$/, '') || '/';
    const base = baseCondominio.value.replace(/\/+$/, '');

    if (voce.chiave === 'dashboard') {
        return base !== '' && attuale === base;
    }

    if (voce.chiave === 'struttura' && base !== '') {
        return SOTTOPERCORSI_STRUTTURA.some((seg) => corrispondePrefisso(attuale, `${base}/${seg}`));
    }

    if (voce.chiave === 'movimenti' && base !== '') {
        if (SOTTOPERCORSI_MOVIMENTI.some((seg) => corrispondePrefisso(attuale, `${base}/${seg}`))) {
            return true;
        }
        return SOTTOPERCORSI_ESERCIZIO_MOVIMENTI.some((seg) =>
            new RegExp(`^${base}/esercizi/[^/]+/${seg}(?:/|$)`).test(attuale),
        );
    }

    if (voce.chiave === 'gestioni' && base !== '') {
        return new RegExp(`^${base}/esercizi/[^/]+/gestioni(?:/|$)`).test(attuale);
    }

    if (voce.chiave === 'piani-conti' && base !== '') {
        return new RegExp(`^${base}/esercizi/[^/]+/piani-conti(?:/|$)`).test(attuale);
    }

    if (voce.chiave === 'piani-rate' && base !== '') {
        return new RegExp(`^${base}/esercizi/[^/]+/piani-rate(?:/|$)`).test(attuale);
    }

    if (voce.chiave === 'esercizi' && base !== '') {
        if (!corrispondePrefisso(attuale, `${base}/esercizi`)) {
            return false;
        }
        const figliSeparati = [
            'gestioni',
            'piani-conti',
            'piani-rate',
            ...SOTTOPERCORSI_ESERCIZIO_MOVIMENTI,
        ];
        return !figliSeparati.some((seg) => new RegExp(`^${base}/esercizi/[^/]+/${seg}(?:/|$)`).test(attuale));
    }

    const destinazione = voce.href.split('?')[0].replace(/\/+$/, '') || '/';
    return corrispondePrefisso(attuale, destinazione);
}

const gruppi = computed<GruppoGestionale[]>(() => {
    const condominioId = condominio.value?.id;
    const esercizioId = esercizio.value?.id;
    const hrefEsercizi =
        condominioId !== undefined
            ? generatePath('gestionale/:condominio/esercizi', { condominio: condominioId })
            : generatePath('dashboard');

    const vociCondominio: VoceGestionale[] = [];
    const vociContabilita: VoceGestionale[] = [];

    if (condominioId !== undefined) {
        vociCondominio.push(
            {
                chiave: 'dashboard',
                titolo: 'Dashboard',
                href: generatePath('gestionale/:condominio', { condominio: condominioId }),
                icona: LayoutGrid,
            },
            {
                chiave: 'struttura',
                titolo: 'Condominio',
                href: generatePath('gestionale/:condominio/struttura', { condominio: condominioId }),
                icona: BuildingIcon,
            },
            {
                chiave: 'immobili',
                titolo: 'Immobili',
                href: generatePath('gestionale/:condominio/immobili', { condominio: condominioId }),
                icona: HousePlus,
            },
            {
                chiave: 'tabelle',
                titolo: 'Tabelle',
                href: generatePath('gestionale/:condominio/tabelle', { condominio: condominioId }),
                icona: Table2,
            },
        );

        if (canAccess({ permissions: [Permission.VIEW_ASSEMBLEE, Permission.MANAGE_ASSEMBLEE] })) {
            vociCondominio.push({
                chiave: 'assemblee',
                titolo: 'Assemblee',
                href: generatePath('gestionale/:condominio/assemblee', { condominio: condominioId }),
                icona: Gavel,
            });
        }

        vociContabilita.push(
            {
                chiave: 'esercizi',
                titolo: 'Esercizi',
                href: hrefEsercizi,
                icona: Library,
            },
            {
                chiave: 'gestioni',
                titolo: 'Gestioni',
                href:
                    esercizioId !== undefined
                        ? generatePath('gestionale/:condominio/esercizi/:esercizio/gestioni', {
                              condominio: condominioId,
                              esercizio: esercizioId,
                          })
                        : hrefEsercizi,
                icona: ListPlus,
            },
            {
                chiave: 'piani-conti',
                titolo: 'Piani conti',
                href:
                    esercizioId !== undefined
                        ? generatePath('gestionale/:condominio/esercizi/:esercizio/piani-conti', {
                              condominio: condominioId,
                              esercizio: esercizioId,
                          })
                        : hrefEsercizi,
                icona: HandCoins,
            },
            {
                chiave: 'piani-rate',
                titolo: 'Piani rate',
                href:
                    esercizioId !== undefined
                        ? generatePath('gestionale/:condominio/esercizi/:esercizio/piani-rate', {
                              condominio: condominioId,
                              esercizio: esercizioId,
                          })
                        : hrefEsercizi,
                icona: Wallet,
            },
            {
                chiave: 'movimenti',
                titolo: 'Movimenti',
                href: generatePath('gestionale/:condominio/movimenti', { condominio: condominioId }),
                icona: ArrowUpDown,
            },
        );
    }

    const supporto: VoceGestionale[] = [
        {
            chiave: 'docs',
            titolo: trans('appHeader.documentation'),
            href: 'https://kondomanager.com/docs/index.html',
            icona: BookText,
            esterno: true,
        },
    ];

    // «Impostazioni» c'è per tutti, come nella barra in alto del gestionale (`GestionaleHeader.vue`): la pagina apre le schede secondo i permessi.
    supporto.push({
        chiave: 'impostazioni',
        titolo: trans('appHeader.settings'),
        href: '/impostazioni',
        icona: Settings,
        puntoAvviso: updateAvailable.value,
    });

    return [
        { chiave: 'condominio', titolo: 'Condominio', voci: vociCondominio },
        { chiave: 'contabilita', titolo: 'Contabilità', voci: vociContabilita },
        { chiave: 'supporto', titolo: 'Supporto', voci: supporto },
    ].filter((g) => g.voci.length > 0);
});
</script>

<template>
    <aside
        data-sidebar-gestionale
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
                :title="compatta ? 'Torna alla dashboard dello studio' : undefined"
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

        <!-- Contesto condominio corrente (estesa / mobile) -->
        <div
            v-if="!compatta && condominio?.nome"
            data-contesto-condominio
            class="shrink-0 border-b border-slate-100 px-3 py-2 dark:border-slate-800/70"
        >
            <div class="flex items-center justify-between gap-2">
                <span class="truncate text-xs font-semibold text-slate-900 dark:text-slate-100" :title="condominio.nome">
                    {{ condominio.nome }}
                </span>
                <Link
                    :href="linkStudio"
                    class="inline-flex shrink-0 items-center gap-1 rounded-md px-1.5 py-0.5 text-xs font-medium text-slate-500 transition-colors hover:bg-slate-100 hover:text-slate-900 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-slate-100"
                    title="Torna allo studio"
                    @click="emit('naviga')"
                >
                    <ArrowLeft class="size-3" aria-hidden="true" />
                    <span>Studio</span>
                </Link>
            </div>
            <div v-if="esercizio?.nome" class="mt-0.5 truncate text-xs text-slate-500 dark:text-slate-400">
                {{ esercizio.nome }}
            </div>
            <!-- Senza esercizio in corso: la riga dell'esercizio porta agli esercizi, come la scritta della barra in alto. -->
            <Link
                v-else-if="nessunEsercizioInCorso"
                :href="generatePath('gestionale/:condominio/esercizi', { condominio: condominio.id })"
                data-nessun-esercizio
                class="mt-0.5 block truncate text-xs text-slate-500 underline-offset-2 hover:text-slate-900 hover:underline dark:text-slate-400 dark:hover:text-slate-100"
                title="Vai agli esercizi"
                @click="emit('naviga')"
            >
                Nessun esercizio in corso
            </Link>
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
                                    <div class="relative flex justify-center">
                                        <span
                                            v-if="!voce.esterno && attiva(voce)"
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
                                            :aria-current="attiva(voce) ? 'page' : undefined"
                                            class="relative flex size-8 items-center justify-center rounded-lg transition-colors"
                                            :class="
                                                attiva(voce)
                                                    ? 'border border-slate-200 bg-slate-100 text-slate-900 dark:border-slate-700 dark:bg-slate-800 dark:text-white'
                                                    : 'text-slate-500 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-400 dark:hover:bg-slate-800/70 dark:hover:text-slate-100'
                                            "
                                            @click="emit('naviga')"
                                        >
                                            <component :is="voce.icona" class="size-4" />
                                            <span
                                                v-if="voce.puntoAvviso"
                                                class="absolute top-1 right-1 size-2 rounded-full bg-orange-500 ring-2 ring-white dark:ring-[#0d111a]"
                                            />
                                        </Link>
                                    </div>
                                </TooltipTrigger>
                                <TooltipContent side="right" :side-offset="10">
                                    <p>{{ voce.titolo }}</p>
                                    <!-- Senza esercizio in corso le tre voci dell'esercizio portano agli esercizi: il suggerimento dice perché, come la scritta della barra larga. -->
                                    <p v-if="nessunEsercizioInCorso && VOCI_DELL_ESERCIZIO.includes(voce.chiave)" data-nessun-esercizio-suggerimento>Nessun esercizio in corso</p>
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
                                    :aria-current="attiva(voce) ? 'page' : undefined"
                                    class="flex items-center gap-2.5 rounded-lg border px-2.5 py-[5px] text-[13px] transition-colors"
                                    :class="
                                        attiva(voce)
                                            ? 'border-slate-200 bg-slate-100 font-semibold text-slate-900 dark:border-slate-700/80 dark:bg-slate-800/90 dark:text-white'
                                            : 'border-transparent font-medium text-slate-600 hover:bg-slate-100/80 hover:text-slate-900 dark:text-slate-400 dark:hover:bg-slate-800/60 dark:hover:text-slate-100'
                                    "
                                    @click="emit('naviga')"
                                >
                                    <component
                                        :is="voce.icona"
                                        class="size-4 shrink-0"
                                        :class="attiva(voce) ? 'text-slate-900 dark:text-white' : 'opacity-80'"
                                    />
                                    <span class="min-w-0 flex-1 truncate">{{ voce.titolo }}</span>
                                    <span
                                        v-if="voce.puntoAvviso"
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
