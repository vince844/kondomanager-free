<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import {
    ArrowRight,
    Building2,
    Mail,
    MapPin,
    MoreHorizontal,
    Pencil,
    Phone,
    PhoneOff,
    Smartphone,
    Trash2,
} from 'lucide-vue-next';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { usePermission } from '@/composables/permissions';
import { Permission } from '@/enums/Permission';
import type { Anagrafica } from '@/types/anagrafiche';

const props = defineProps<{
    anagrafica: Anagrafica;
}>();

const emit = defineEmits<{
    (e: 'elimina', anagrafica: Anagrafica): void;
}>();

const { hasPermission, generateRoute } = usePermission();

const puoModificare = computed(() => hasPermission([Permission.EDIT_ANAGRAFICHE]));
const puoEliminare = computed(() => hasPermission([Permission.DELETE_ANAGRAFICHE]));
const mostraAzioni = computed(() => puoModificare.value || puoEliminare.value);

const urlScheda = computed(() =>
    route(generateRoute('anagrafiche.show'), { anagrafica: props.anagrafica.id }),
);
const urlModifica = computed(() =>
    route(generateRoute('anagrafiche.edit'), { anagrafica: props.anagrafica.id }),
);

const iniziali = computed(() => {
    const parti = (props.anagrafica.nome || '').trim().split(/\s+/).filter(Boolean);
    if (parti.length === 0) return '?';
    return parti
        .slice(0, 2)
        .map((p) => p[0])
        .join('')
        .toUpperCase();
});

// Contatti come oggi nell'elenco (nessun badge PEC: la PEC sta nella scheda).
const emailPrincipale = computed(() => props.anagrafica.email || props.anagrafica.pec || null);
const recapitoTelefonico = computed(() => props.anagrafica.cellulare || props.anagrafica.telefono || null);
const usaIconaCellulare = computed(() => Boolean(props.anagrafica.cellulare));

const condomini = computed(() => props.anagrafica.condomini ?? []);
const condominiVisibili = computed(() => condomini.value.slice(0, 2));
const condominiExtra = computed(() => Math.max(0, condomini.value.length - 2));

function urlGestionale(condominioId: number | string): string {
    return route(generateRoute('gestionale.index'), { condominio: condominioId });
}
</script>

<template>
    <div
        data-riga-anagrafica
        class="border-t border-border/70 first:border-t-0"
    >
        <!-- Desktop: riga compatta allineata alle intestazioni -->
        <div class="hidden grid-cols-[minmax(0,1.35fr)_minmax(0,1.15fr)_minmax(0,1.1fr)_minmax(0,1.15fr)_40px] items-center gap-3 px-4 py-3 transition-colors hover:bg-muted/35 lg:grid">
            <!-- Nome e codice fiscale -->
            <div class="flex min-w-0 items-center gap-2.5">
                <span
                    class="inline-flex size-8 shrink-0 items-center justify-center rounded-lg border border-border bg-muted/60 text-xs font-semibold text-foreground"
                    aria-hidden="true"
                >
                    {{ iniziali }}
                </span>
                <div class="min-w-0">
                    <Link
                        :href="urlScheda"
                        class="block truncate text-sm font-semibold text-foreground transition-colors hover:underline hover:underline-offset-2"
                    >
                        {{ anagrafica.nome }}
                    </Link>
                    <span
                        v-if="anagrafica.codice_fiscale"
                        class="mt-0.5 inline-flex items-center rounded-md border border-border bg-muted/60 px-1.5 py-0.5 text-xs font-medium text-muted-foreground tabular-nums"
                    >
                        {{ anagrafica.codice_fiscale }}
                    </span>
                </div>
            </div>

            <!-- Contatti: email e telefono come oggi, nessun badge PEC -->
            <div class="min-w-0 space-y-0.5">
                <template v-if="emailPrincipale || recapitoTelefonico">
                    <div v-if="emailPrincipale" class="flex min-w-0 items-center gap-1.5 text-[13px] text-foreground">
                        <Mail class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                        <span class="truncate" :title="emailPrincipale">{{ emailPrincipale }}</span>
                    </div>
                    <div v-if="recapitoTelefonico" class="flex min-w-0 items-center gap-1.5 text-xs text-muted-foreground tabular-nums">
                        <Smartphone v-if="usaIconaCellulare" class="size-3.5 shrink-0" aria-hidden="true" />
                        <Phone v-else class="size-3.5 shrink-0" aria-hidden="true" />
                        <span class="truncate">{{ recapitoTelefonico }}</span>
                    </div>
                </template>
                <span
                    v-else
                    class="inline-flex items-center gap-1 rounded-md border border-border bg-muted/40 px-2 py-0.5 text-xs text-muted-foreground"
                >
                    <PhoneOff class="size-3 shrink-0" aria-hidden="true" />
                    <span>{{ trans('anagrafiche.table.no_contacts') }}</span>
                </span>
            </div>

            <!-- Indirizzo -->
            <div class="flex min-w-0 items-start gap-1.5 text-[13px] text-muted-foreground">
                <MapPin class="mt-0.5 size-3.5 shrink-0" aria-hidden="true" />
                <span class="line-clamp-2 break-words" :title="anagrafica.indirizzo || undefined">
                    {{ anagrafica.indirizzo?.trim() || '—' }}
                </span>
            </div>

            <!-- Condomini -->
            <div class="flex min-w-0 flex-wrap items-center gap-1.5">
                <template v-if="condomini.length > 0">
                    <Link
                        v-for="condo in condominiVisibili"
                        :key="condo.id"
                        :href="urlGestionale(condo.id)"
                        class="inline-flex max-w-[155px] items-center gap-1 rounded-md border border-border bg-background px-2 py-0.5 text-xs font-medium text-foreground transition-colors hover:bg-muted"
                        :title="condo.nome"
                    >
                        <Building2 class="size-3 shrink-0 text-muted-foreground" aria-hidden="true" />
                        <span class="truncate">{{ condo.nome }}</span>
                    </Link>

                    <Popover v-if="condominiExtra > 0">
                        <PopoverTrigger as-child>
                            <button
                                type="button"
                                class="inline-flex h-6 cursor-pointer items-center rounded-md border border-border bg-muted/70 px-1.5 text-xs font-semibold text-foreground tabular-nums transition-colors hover:bg-muted"
                                :aria-label="`Mostra tutti i ${condomini.length} condomini`"
                            >
                                +{{ condominiExtra }}
                            </button>
                        </PopoverTrigger>
                        <PopoverContent align="start" class="w-60 p-1.5">
                            <p class="px-2 py-1 text-xs font-semibold text-muted-foreground">
                                Condomini ({{ condomini.length }})
                            </p>
                            <div class="space-y-0.5">
                                <Link
                                    v-for="condo in condomini"
                                    :key="condo.id"
                                    :href="urlGestionale(condo.id)"
                                    class="flex items-center justify-between gap-2 rounded-md px-2 py-1.5 text-xs font-medium text-foreground transition-colors hover:bg-muted"
                                >
                                    <span class="truncate">{{ condo.nome }}</span>
                                    <ArrowRight class="size-3 shrink-0 text-muted-foreground" aria-hidden="true" />
                                </Link>
                            </div>
                        </PopoverContent>
                    </Popover>
                </template>
                <span v-else class="text-xs text-muted-foreground">Nessun condominio</span>
            </div>

            <!-- Azioni -->
            <div class="flex justify-end">
                <DropdownMenu v-if="mostraAzioni">
                    <DropdownMenuTrigger as-child>
                        <button
                            type="button"
                            data-azione="menu-riga"
                            :aria-label="`Azioni per ${anagrafica.nome}`"
                            class="inline-flex size-7 cursor-pointer items-center justify-center rounded-lg border border-transparent text-muted-foreground transition-colors hover:border-border hover:bg-card hover:text-foreground"
                        >
                            <MoreHorizontal class="size-4" aria-hidden="true" />
                        </button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end" class="w-44">
                        <DropdownMenuLabel class="text-xs text-muted-foreground">
                            {{ trans('anagrafiche.table.actions') }}
                        </DropdownMenuLabel>
                        <DropdownMenuItem v-if="puoModificare" as-child class="cursor-pointer">
                            <Link :href="urlModifica" class="flex items-center gap-2">
                                <Pencil class="size-3.5 text-muted-foreground" aria-hidden="true" />
                                <span>{{ trans('anagrafiche.actions.edit_resident') }}</span>
                            </Link>
                        </DropdownMenuItem>
                        <DropdownMenuSeparator v-if="puoModificare && puoEliminare" />
                        <DropdownMenuItem
                            v-if="puoEliminare"
                            data-azione="elimina-anagrafica"
                            class="cursor-pointer gap-2 text-red-600 focus:text-red-600 dark:text-red-400 dark:focus:text-red-400"
                            @select="emit('elimina', anagrafica)"
                        >
                            <Trash2 class="size-3.5" aria-hidden="true" />
                            <span>{{ trans('anagrafiche.actions.delete_resident') }}</span>
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>
        </div>

        <!-- Mobile (< lg): card compatta leggibile -->
        <div class="flex flex-col gap-2.5 p-3.5 lg:hidden">
            <div class="flex items-start justify-between gap-2">
                <div class="flex min-w-0 items-center gap-2.5">
                    <span
                        class="inline-flex size-8 shrink-0 items-center justify-center rounded-lg border border-border bg-muted/60 text-xs font-semibold text-foreground"
                        aria-hidden="true"
                    >
                        {{ iniziali }}
                    </span>
                    <div class="min-w-0">
                        <Link
                            :href="urlScheda"
                            class="block truncate text-sm font-semibold text-foreground"
                        >
                            {{ anagrafica.nome }}
                        </Link>
                        <span
                            v-if="anagrafica.codice_fiscale"
                            class="mt-0.5 inline-flex items-center rounded-md border border-border bg-muted/60 px-1.5 py-0.5 text-xs font-medium text-muted-foreground tabular-nums"
                        >
                            {{ anagrafica.codice_fiscale }}
                        </span>
                    </div>
                </div>

                <DropdownMenu v-if="mostraAzioni">
                    <DropdownMenuTrigger as-child>
                        <button
                            type="button"
                            data-azione="menu-riga-mobile"
                            :aria-label="`Azioni per ${anagrafica.nome}`"
                            class="inline-flex size-7 shrink-0 cursor-pointer items-center justify-center rounded-lg border border-border bg-card text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                        >
                            <MoreHorizontal class="size-4" aria-hidden="true" />
                        </button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end" class="w-44">
                        <DropdownMenuItem v-if="puoModificare" as-child class="cursor-pointer">
                            <Link :href="urlModifica" class="flex items-center gap-2">
                                <Pencil class="size-3.5 text-muted-foreground" aria-hidden="true" />
                                <span>{{ trans('anagrafiche.actions.edit_resident') }}</span>
                            </Link>
                        </DropdownMenuItem>
                        <DropdownMenuSeparator v-if="puoModificare && puoEliminare" />
                        <DropdownMenuItem
                            v-if="puoEliminare"
                            class="cursor-pointer gap-2 text-red-600 focus:text-red-600 dark:text-red-400 dark:focus:text-red-400"
                            @select="emit('elimina', anagrafica)"
                        >
                            <Trash2 class="size-3.5" aria-hidden="true" />
                            <span>{{ trans('anagrafiche.actions.delete_resident') }}</span>
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>

            <div class="space-y-1 text-xs">
                <div v-if="emailPrincipale" class="flex items-center gap-1.5 text-foreground">
                    <Mail class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                    <span class="truncate">{{ emailPrincipale }}</span>
                </div>
                <div v-if="recapitoTelefonico" class="flex items-center gap-1.5 text-muted-foreground tabular-nums">
                    <Smartphone v-if="usaIconaCellulare" class="size-3.5 shrink-0" aria-hidden="true" />
                    <Phone v-else class="size-3.5 shrink-0" aria-hidden="true" />
                    <span>{{ recapitoTelefonico }}</span>
                </div>
                <div v-if="anagrafica.indirizzo?.trim()" class="flex items-start gap-1.5 text-muted-foreground">
                    <MapPin class="mt-0.5 size-3.5 shrink-0" aria-hidden="true" />
                    <span class="break-words">{{ anagrafica.indirizzo.trim() }}</span>
                </div>
            </div>

            <div v-if="condomini.length > 0" class="flex flex-wrap items-center gap-1.5">
                <Link
                    v-for="condo in condominiVisibili"
                    :key="condo.id"
                    :href="urlGestionale(condo.id)"
                    class="inline-flex max-w-full items-center gap-1 rounded-md border border-border bg-background px-2 py-0.5 text-xs font-medium text-foreground"
                >
                    <Building2 class="size-3 shrink-0 text-muted-foreground" aria-hidden="true" />
                    <span class="truncate">{{ condo.nome }}</span>
                </Link>
                <span
                    v-if="condominiExtra > 0"
                    class="inline-flex items-center rounded-md border border-border bg-muted/70 px-1.5 py-0.5 text-xs font-semibold text-foreground tabular-nums"
                >
                    +{{ condominiExtra }}
                </span>
            </div>
        </div>
    </div>
</template>
