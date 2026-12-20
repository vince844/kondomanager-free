<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La card di una persona nell'elenco delle anagrafiche.
 *
 * Sul telefono il codice fiscale e i contatti stanno in un cassetto chiuso che si apre con «Dettagli», e il condominio va in
 * fondo alla card accanto a «Dettagli», come nelle card di comunicazioni, segnalazioni e documenti (11/12/2026, chiesto da
 * Vincenzo); sul computer la striscia resta sempre aperta.
 *
 * A destra nel piede «N unità» apre il cassetto delle unità della persona (decisione 1544): sul computer in fondo alla striscia, sul telefono
 * accanto a «Dettagli». Senza unità c'è «Nessuna unità», senza collegamento; senza il numero (`numeroUnita` non dato) non c'è niente.
 */
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import {
    ChevronDown,
    ChevronRight,
    FilePenLine,
    MapPin,
    MoreHorizontal,
    Trash2,
} from 'lucide-vue-next';
import BadgeElenco from '@/components/BadgeElenco.vue';
import CasellaScelta from '@/components/moderazione/CasellaScelta.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { usePermission } from '@/composables/permissions';
import { Permission } from '@/enums/Permission';
import { quanteUnita } from '@/lib/anagrafiche/unitaDellaPersona';
import { CLASSE_MENU_CARD } from '@/lib/cardElenco';
import { inizialiPersona } from '@/lib/inizialiPersona';
import type { Anagrafica } from '@/types/anagrafiche';
import type { Building } from '@/types/buildings';

interface VoceContatto {
    chiave: 'email' | 'telefono' | 'cellulare';
    etichetta: string;
    valore: string;
    numerico: boolean;
}

const props = defineProps<{
    anagrafica: Anagrafica;
    // Le azioni in blocco dell'elenco (decisione 943): la casella c'è solo dove la pagina sceglie.
    sceglibile?: boolean;
    scelto?: boolean;
    // Quante unità ha la persona (decisione 1544): con il numero c'è «N unità» nel piede, che apre il cassetto.
    numeroUnita?: number | null;
}>();

const emit = defineEmits<{
    (e: 'elimina', anagrafica: Anagrafica): void;
    (e: 'condomini', anagrafica: Anagrafica): void;
    (e: 'scegli', anagrafica: Anagrafica): void;
    (e: 'unita', anagrafica: Anagrafica): void;
}>();

const { generateRoute, hasPermission } = usePermission();

const puoModificare = computed(() => hasPermission([Permission.EDIT_ANAGRAFICHE]));
const puoEliminare = computed(() => hasPermission([Permission.DELETE_ANAGRAFICHE]));
const mostraMenuAzioni = computed(() => puoModificare.value || puoEliminare.value);

const urlScheda = computed(() =>
    route(generateRoute('anagrafiche.show'), { anagrafica: props.anagrafica.id }),
);
const urlModifica = computed(() =>
    route(generateRoute('anagrafiche.edit'), { anagrafica: props.anagrafica.id }),
);

function urlGestionale(condominio: Building): string {
    return route(generateRoute('gestionale.index'), { condominio: condominio.id });
}

const iniziali = computed(() => inizialiPersona(props.anagrafica.nome));

const contatti = computed<VoceContatto[]>(() => {
    const lista: VoceContatto[] = [];
    const emailPrincipale = props.anagrafica.email || props.anagrafica.pec;
    if (emailPrincipale) {
        lista.push({ chiave: 'email', etichetta: 'Email', valore: emailPrincipale, numerico: false });
    }
    if (props.anagrafica.telefono) {
        lista.push({ chiave: 'telefono', etichetta: 'Telefono', valore: props.anagrafica.telefono, numerico: true });
    }
    if (props.anagrafica.cellulare) {
        lista.push({ chiave: 'cellulare', etichetta: 'Cellulare', valore: props.anagrafica.cellulare, numerico: true });
    }
    return lista;
});

const condomini = computed<Building[]>(() => props.anagrafica.condomini ?? []);

const haDettagli = computed(() => Boolean(props.anagrafica.codice_fiscale) || contatti.value.length > 0);
const cassettoMobileAperto = ref(false);
</script>

<template>
    <article
        :data-anagrafica-card="anagrafica.id"
        class="rounded-xl border bg-card shadow-2xs transition-colors"
        :class="scelto ? 'border-foreground/40' : 'border-border hover:border-border/80'"
    >
        <!-- DESKTOP (md+) -->
        <div class="hidden md:block">
            <div class="flex items-center gap-4 rounded-t-xl px-5 py-3.5 transition-colors hover:bg-muted/35">
                <CasellaScelta
                    v-if="sceglibile"
                    :scelto="Boolean(scelto)"
                    :etichetta="anagrafica.nome"
                    @scegli="emit('scegli', anagrafica)"
                />
                <div
                    class="flex size-11 shrink-0 items-center justify-center rounded-lg border border-border bg-background text-[13px] font-bold tracking-tight text-foreground"
                    aria-hidden="true"
                >
                    {{ iniziali }}
                </div>

                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <Link
                            :href="urlScheda"
                            data-azione="apri-anagrafica"
                            class="text-sm font-semibold text-foreground underline-offset-2 hover:underline"
                        >
                            {{ anagrafica.nome }}
                        </Link>
                    </div>

                    <p class="mt-1 flex items-center gap-1.5 text-[13px] text-muted-foreground">
                        <MapPin class="size-3.5 shrink-0" aria-hidden="true" />
                        <span class="truncate" :class="anagrafica.indirizzo ? '' : 'italic'">
                            {{ anagrafica.indirizzo || 'Indirizzo non indicato' }}
                        </span>
                    </p>
                </div>

                <div v-if="mostraMenuAzioni" class="shrink-0">
                    <DropdownMenu>
                        <DropdownMenuTrigger as-child>
                            <Button
                                variant="outline"
                                size="icon"
                                data-azione="menu-anagrafica"
                                :class="CLASSE_MENU_CARD"
                                :aria-label="`Azioni per ${anagrafica.nome}`"
                            >
                                <MoreHorizontal class="size-4" />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent
                            align="end"
                            class="w-[185px] rounded-[10px] border-border bg-card p-1 shadow-sm"
                        >
                            <DropdownMenuItem
                                v-if="puoModificare"
                                as-child
                                class="cursor-pointer gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium [&>svg]:size-3.5"
                            >
                                <Link
                                    :href="urlModifica"
                                    data-azione-menu="modifica"
                                    class="flex items-center gap-2"
                                >
                                    <FilePenLine class="size-3.5 shrink-0" />
                                    <span>{{ trans('anagrafiche.actions.edit_resident') }}</span>
                                </Link>
                            </DropdownMenuItem>

                            <template v-if="puoEliminare">
                                <DropdownMenuSeparator v-if="puoModificare" class="my-1" />
                                <DropdownMenuItem
                                    data-azione-menu="elimina"
                                    class="flex cursor-pointer items-center gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium text-destructive focus:text-destructive [&>svg]:size-3.5"
                                    @click="emit('elimina', anagrafica)"
                                >
                                    <Trash2 class="size-3.5 shrink-0" />
                                    <span>{{ trans('anagrafiche.actions.delete_resident') }}</span>
                                </DropdownMenuItem>
                            </template>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>
            </div>

            <!-- Striscia grigia in fondo alla card (allineata a CardCondominioStudio.vue) -->
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5 rounded-b-xl border-t border-border/60 bg-slate-50/70 px-5 py-2 text-xs text-muted-foreground dark:bg-zinc-900/50">
                <div class="shrink-0">
                    <BadgeElenco
                        v-if="condomini.length === 1"
                        :as="Link"
                        :href="urlGestionale(condomini[0])"
                        data-condominio-link
                        tono="bianco"
                        class="hover:bg-muted"
                    >
                        {{ condomini[0].nome }}
                    </BadgeElenco>

                    <BadgeElenco
                        v-else-if="condomini.length >= 2"
                        as="button"
                        type="button"
                        data-apri-condomini
                        tono="bianco"
                        class="cursor-pointer tabular-nums hover:bg-muted"
                        @click="emit('condomini', anagrafica)"
                    >
                        {{ condomini.length }} condomini
                    </BadgeElenco>

                    <span v-else class="text-muted-foreground">Nessun condominio</span>
                </div>

                <div data-contatti-desktop class="flex flex-wrap items-center gap-x-2.5 gap-y-1">
                    <template v-if="anagrafica.codice_fiscale">
                        <span class="inline-flex items-center gap-1.5">
                            <span>Codice fiscale</span>
                            <strong data-codice-fiscale class="font-medium text-foreground/90 tabular-nums">{{ anagrafica.codice_fiscale }}</strong>
                        </span>
                        <span aria-hidden="true">·</span>
                    </template>
                    <template v-if="contatti.length > 0">
                        <template v-for="(voce, indice) in contatti" :key="voce.chiave">
                            <span v-if="indice > 0" aria-hidden="true">·</span>
                            <span class="inline-flex items-center gap-1.5">
                                <span>{{ voce.etichetta }}</span>
                                <strong
                                    class="font-medium text-foreground/90"
                                    :class="voce.numerico ? 'tabular-nums' : ''"
                                >
                                    {{ voce.valore }}
                                </strong>
                            </span>
                        </template>
                    </template>
                    <span v-else class="text-muted-foreground">
                        {{ trans('anagrafiche.table.no_contacts') }}
                    </span>
                </div>

                <button
                    v-if="numeroUnita"
                    type="button"
                    data-apri-unita
                    aria-haspopup="dialog"
                    class="ml-auto inline-flex shrink-0 cursor-pointer items-center gap-0.5 font-medium text-foreground underline decoration-border underline-offset-[3px] transition-colors hover:decoration-foreground"
                    @click="emit('unita', anagrafica)"
                >
                    <span class="tabular-nums">{{ quanteUnita(numeroUnita) }}</span>
                    <ChevronRight class="size-3.5" aria-hidden="true" />
                </button>
                <span v-else-if="numeroUnita === 0" data-nessuna-unita class="ml-auto shrink-0">Nessuna unità</span>
            </div>
        </div>

        <!-- MOBILE (< md): in fondo il condominio e «Dettagli»; codice fiscale e contatti nel cassetto -->
        <div class="md:hidden">
            <div :class="cassettoMobileAperto && haDettagli ? 'rounded-t-xl' : 'rounded-xl'" class="px-3.5 py-3">
                <div class="flex items-start gap-2.5">
                    <div v-if="sceglibile" class="pt-2.5">
                        <CasellaScelta :scelto="Boolean(scelto)" :etichetta="anagrafica.nome" @scegli="emit('scegli', anagrafica)" />
                    </div>
                    <div
                        class="flex size-9 shrink-0 items-center justify-center rounded-lg border border-border bg-background text-xs font-bold tracking-tight text-foreground"
                        aria-hidden="true"
                    >
                        {{ iniziali }}
                    </div>

                    <!-- Sotto il nome l'indirizzo, accanto alle iniziali: il codice fiscale che stava qui è nel cassetto (11/12). -->
                    <div class="min-w-0 flex-1">
                        <Link
                            :href="urlScheda"
                            class="block text-sm leading-snug font-semibold text-foreground underline-offset-2 hover:underline"
                        >
                            {{ anagrafica.nome }}
                        </Link>
                        <p data-indirizzo-telefono class="mt-1 flex items-start gap-1 text-xs leading-snug text-muted-foreground">
                            <MapPin class="mt-px size-3 shrink-0" aria-hidden="true" />
                            <span class="min-w-0 break-words" :class="anagrafica.indirizzo ? '' : 'italic'">
                                {{ anagrafica.indirizzo || 'Indirizzo non indicato' }}
                            </span>
                        </p>
                    </div>

                    <div v-if="mostraMenuAzioni" class="shrink-0">
                        <DropdownMenu>
                            <DropdownMenuTrigger as-child>
                                <Button
                                    variant="outline"
                                    size="icon"
                                    :class="CLASSE_MENU_CARD"
                                    :aria-label="`Azioni per ${anagrafica.nome}`"
                                >
                                    <MoreHorizontal class="size-4" />
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent
                                align="end"
                                class="w-[185px] rounded-[10px] border-border bg-card p-1 shadow-sm"
                            >
                                <DropdownMenuItem
                                    v-if="puoModificare"
                                    as-child
                                    class="cursor-pointer gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium [&>svg]:size-3.5"
                                >
                                    <Link :href="urlModifica" class="flex items-center gap-2">
                                        <FilePenLine class="size-3.5 shrink-0" />
                                        <span>{{ trans('anagrafiche.actions.edit_resident') }}</span>
                                    </Link>
                                </DropdownMenuItem>

                                <template v-if="puoEliminare">
                                    <DropdownMenuSeparator v-if="puoModificare" class="my-1" />
                                    <DropdownMenuItem
                                        class="flex cursor-pointer items-center gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium text-destructive focus:text-destructive [&>svg]:size-3.5"
                                        @click="emit('elimina', anagrafica)"
                                    >
                                        <Trash2 class="size-3.5 shrink-0" />
                                        <span>{{ trans('anagrafiche.actions.delete_resident') }}</span>
                                    </DropdownMenuItem>
                                </template>
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </div>
                </div>

                <div data-riga-telefono class="mt-2.5 flex items-center justify-between gap-2">
                    <div class="min-w-0">
                        <BadgeElenco v-if="condomini.length === 1" :as="Link" :href="urlGestionale(condomini[0])" tono="bianco" class="hover:bg-muted">
                            {{ condomini[0].nome }}
                        </BadgeElenco>

                        <BadgeElenco
                            v-else-if="condomini.length >= 2"
                            as="button"
                            type="button"
                            tono="bianco"
                            class="cursor-pointer tabular-nums hover:bg-muted"
                            @click="emit('condomini', anagrafica)"
                        >
                            {{ condomini.length }} condomini
                        </BadgeElenco>

                        <span v-else class="text-xs text-muted-foreground">Nessun condominio</span>
                    </div>

                    <div class="flex shrink-0 items-center">
                        <button
                            v-if="numeroUnita"
                            type="button"
                            data-apri-unita-telefono
                            aria-haspopup="dialog"
                            class="inline-flex h-7 shrink-0 cursor-pointer items-center gap-0.5 rounded-md px-2 text-xs font-medium text-foreground transition-colors hover:bg-muted/60"
                            @click="emit('unita', anagrafica)"
                        >
                            <span class="tabular-nums">{{ quanteUnita(numeroUnita) }}</span>
                            <ChevronRight class="size-3.5" aria-hidden="true" />
                        </button>
                        <button
                            v-if="haDettagli"
                            type="button"
                            data-cassetto-mobile-toggle
                            :aria-expanded="cassettoMobileAperto ? 'true' : 'false'"
                            class="inline-flex h-7 shrink-0 cursor-pointer items-center gap-1 rounded-md px-2 text-xs font-medium text-muted-foreground transition-colors hover:bg-muted/60 hover:text-foreground"
                            @click="cassettoMobileAperto = !cassettoMobileAperto"
                        >
                            <span>{{ cassettoMobileAperto ? 'Nascondi' : 'Dettagli' }}</span>
                            <ChevronDown class="size-3.5 transition-transform" :class="cassettoMobileAperto ? 'rotate-180' : ''" aria-hidden="true" />
                        </button>
                    </div>
                </div>
            </div>

            <!-- Cassetto mobile aperto, come nelle card di comunicazioni e segnalazioni -->
            <div
                v-if="cassettoMobileAperto && haDettagli"
                data-striscia-mobile
                data-cassetto-mobile-contenuto
                class="rounded-b-xl border-t border-border/60 bg-slate-50/70 px-3.5 py-3 text-xs text-muted-foreground dark:bg-zinc-900/50"
            >
                <dl class="space-y-1.5">
                    <div v-if="anagrafica.codice_fiscale" class="flex items-center justify-between gap-3" data-cassetto-voce="codice-fiscale">
                        <dt class="shrink-0 text-muted-foreground">Cod. fiscale</dt>
                        <dd class="min-w-0 text-right break-words"><strong class="font-medium text-foreground/90 tabular-nums">{{ anagrafica.codice_fiscale }}</strong></dd>
                    </div>
                    <div v-for="voce in contatti" :key="voce.chiave" class="flex items-center justify-between gap-3" :data-cassetto-voce="voce.chiave">
                        <dt class="shrink-0 text-muted-foreground">{{ voce.etichetta }}</dt>
                        <dd class="min-w-0 text-right break-all">
                            <strong class="font-medium text-foreground/90" :class="voce.numerico ? 'tabular-nums' : ''">{{ voce.valore }}</strong>
                        </dd>
                    </div>
                </dl>
                <p v-if="contatti.length === 0" class="mt-1.5">{{ trans('anagrafiche.table.no_contacts') }}</p>
            </div>
        </div>
    </article>
</template>
