<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La card di un fornitore nell'elenco (decisioni 925 e 926), sul modello di `CardAnagraficaStudio`.
 *
 * Tiene tutto ciò che la tabella di prima mostrava (`columns.ts`): la ragione sociale che apre la scheda, la partita IVA
 * (o il codice fiscale), l'indirizzo con CAP, comune e provincia, la categoria, i referenti e il menu «Modifica» /
 * «Elimina» con i permessi delle anagrafiche (Coda 402). In più: i contatti a parole nella striscia, la scritta
 * «N fatture da pagare» e il ruolo del referente.
 *
 * Decisione 997: la partita IVA (o il codice fiscale) apre il piede, come una voce dei contatti; «fatture da pagare» e
 * la categoria stanno in alto a destra, accanto a «⋯», come lo stato e la priorità delle segnalazioni.
 *
 * ⚠️ Il nome di un referente porta alla sua scheda solo con «Visualizza anagrafiche» (decisione 138): senza, resta un nome.
 *
 * Sul telefono la partita IVA, i contatti e i referenti stanno in un cassetto chiuso che si apre con «Dettagli», e «fatture da
 * pagare» e la categoria vanno in fondo alla card accanto a «Dettagli», come nelle card di comunicazioni, segnalazioni e
 * documenti (11/12/2026, chiesto da Vincenzo); sul computer la striscia resta sempre aperta.
 */
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { ChevronDown, FilePenLine, MapPin, MoreHorizontal, Tags, Trash2, User, Users } from 'lucide-vue-next';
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
import { CLASSE_MENU_CARD } from '@/lib/cardElenco';
import { inizialiFornitore } from '@/lib/inizialiFornitore';
import type { Fornitore } from '@/types/fornitori';

interface VoceContatto {
    chiave: 'email' | 'pec' | 'telefono' | 'cellulare';
    etichetta: string;
    valore: string;
    numerico: boolean;
}

export interface ReferenteDellaCard {
    id: number | string;
    nome: string;
    ruolo: string | null;
    url?: string;
}

const props = defineProps<{
    fornitore: Fornitore;
    // Le azioni in blocco dell'elenco (decisione 946): la casella c'è solo dove la pagina sceglie.
    sceglibile?: boolean;
    scelto?: boolean;
}>();

const emit = defineEmits<{
    (e: 'scegli', fornitore: Fornitore): void;
    (e: 'elimina', fornitore: Fornitore): void;
    (e: 'referenti', fornitore: Fornitore): void;
}>();

const { generateRoute, hasPermission } = usePermission();

const puoModificare = computed(() => hasPermission([Permission.EDIT_ANAGRAFICHE]));
const puoEliminare = computed(() => hasPermission([Permission.DELETE_ANAGRAFICHE]));
const mostraMenuAzioni = computed(() => puoModificare.value || puoEliminare.value);

const urlScheda = computed(() => route(generateRoute('fornitori.show'), { fornitore: props.fornitore.id }));
const urlModifica = computed(() => route(generateRoute('fornitori.edit'), { fornitore: props.fornitore.id }));

// Le iniziali senza la forma societaria: «Mario Rossi Impianti s.r.l» → «MR» (`inizialiFornitore`).
const iniziali = computed(() => inizialiFornitore(props.fornitore.ragione_sociale));

const identificativo = computed<{ etichetta: string; valore: string } | null>(() => {
    if (props.fornitore.partita_iva) return { etichetta: 'Partita IVA', valore: props.fornitore.partita_iva };
    if (props.fornitore.codice_fiscale) return { etichetta: 'Codice fiscale', valore: props.fornitore.codice_fiscale };
    return null;
});

const indirizzo = computed(() => {
    const f = props.fornitore;
    const via = f.indirizzo?.trim() || '';
    const localita = [f.cap, f.comune].filter(Boolean).join(' ');
    const provincia = f.provincia ? `(${f.provincia})` : '';
    return [via, [localita, provincia].filter(Boolean).join(' ')].filter(Boolean).join(', ');
});

const daPagare = computed(() => Number(props.fornitore.fatture_da_pagare ?? 0));

const contatti = computed<VoceContatto[]>(() => {
    const f = props.fornitore;
    const voci: VoceContatto[] = [];
    if (f.email) voci.push({ chiave: 'email', etichetta: 'Email', valore: f.email, numerico: false });
    if (f.pec) voci.push({ chiave: 'pec', etichetta: 'PEC', valore: f.pec, numerico: false });
    if (f.telefono) voci.push({ chiave: 'telefono', etichetta: 'Telefono', valore: f.telefono, numerico: true });
    if (f.cellulare) voci.push({ chiave: 'cellulare', etichetta: 'Cellulare', valore: f.cellulare, numerico: true });
    return voci;
});

const puoAprireLeSchede = computed(() => hasPermission([Permission.VIEW_ANAGRAFICHE]));
const referenti = computed<ReferenteDellaCard[]>(() =>
    (props.fornitore.referenti ?? []).map((r) => ({
        id: r.id,
        nome: r.nome,
        ruolo: (props.fornitore.referenti_ruoli ?? []).find((x) => String(x.id) === String(r.id))?.ruolo ?? null,
        url: puoAprireLeSchede.value ? route(generateRoute('anagrafiche.show'), { anagrafica: r.id }) : undefined,
    })),
);

const haDettagli = computed(() => Boolean(identificativo.value) || contatti.value.length > 0 || referenti.value.length > 0);
const cassettoMobileAperto = ref(false);
</script>

<template>
    <article
        :data-fornitore-card="fornitore.id"
        class="rounded-xl border bg-card shadow-2xs transition-colors"
        :class="scelto ? 'border-foreground/40' : 'border-border hover:border-border/80'"
    >
        <!-- DESKTOP (md+) -->
        <div class="hidden md:block">
            <div class="flex items-center gap-4 rounded-t-xl px-5 py-3.5 transition-colors hover:bg-muted/35">
                <CasellaScelta
                    v-if="sceglibile"
                    :scelto="Boolean(scelto)"
                    :etichetta="fornitore.ragione_sociale"
                    @scegli="emit('scegli', fornitore)"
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
                            data-azione="apri-fornitore"
                            class="text-sm font-semibold text-foreground underline-offset-2 hover:underline"
                        >
                            {{ fornitore.ragione_sociale }}
                        </Link>
                    </div>

                    <p class="mt-1 flex items-center gap-1.5 text-[13px] text-muted-foreground">
                        <MapPin class="size-3.5 shrink-0" aria-hidden="true" />
                        <span class="truncate" :class="indirizzo ? '' : 'italic'">
                            {{ indirizzo || 'Indirizzo non indicato' }}
                        </span>
                    </p>
                </div>

                <div class="flex shrink-0 items-center gap-2">
                    <BadgeElenco v-if="daPagare > 0" data-da-pagare tono="ambra" class="tabular-nums">
                        {{ daPagare }} {{ daPagare === 1 ? 'fattura' : 'fatture' }} da pagare
                    </BadgeElenco>
                    <BadgeElenco v-if="fornitore.categoria?.name" data-categoria tono="bianco">
                        <Tags class="size-3 shrink-0 text-muted-foreground" aria-hidden="true" />
                        {{ fornitore.categoria.name }}
                    </BadgeElenco>
                    <DropdownMenu v-if="mostraMenuAzioni">
                        <DropdownMenuTrigger as-child>
                            <Button
                                variant="outline"
                                size="icon"
                                data-azione="menu-fornitore"
                                :class="CLASSE_MENU_CARD"
                                :aria-label="`Azioni per ${fornitore.ragione_sociale}`"
                            >
                                <MoreHorizontal class="size-4" />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end" class="w-[185px] rounded-[10px] border-border bg-card p-1 shadow-sm">
                            <DropdownMenuItem
                                v-if="puoModificare"
                                as-child
                                class="cursor-pointer gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium [&>svg]:size-3.5"
                            >
                                <Link :href="urlModifica" data-azione-menu="modifica" class="flex items-center gap-2">
                                    <FilePenLine class="size-3.5 shrink-0" />
                                    <span>Modifica fornitore</span>
                                </Link>
                            </DropdownMenuItem>
                            <template v-if="puoEliminare">
                                <DropdownMenuSeparator v-if="puoModificare" class="my-1" />
                                <DropdownMenuItem
                                    data-azione-menu="elimina"
                                    class="flex cursor-pointer items-center gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium text-destructive focus:text-destructive [&>svg]:size-3.5"
                                    @click="emit('elimina', fornitore)"
                                >
                                    <Trash2 class="size-3.5 shrink-0" />
                                    <span>Elimina fornitore</span>
                                </DropdownMenuItem>
                            </template>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1.5 rounded-b-xl border-t border-border/60 bg-slate-50/70 px-5 py-2 text-xs text-muted-foreground dark:bg-zinc-900/50">
                <div data-contatti-desktop class="flex flex-wrap items-center gap-x-2.5 gap-y-1">
                    <template v-if="identificativo">
                        <span data-identificativo-fiscale class="inline-flex items-center gap-1.5">
                            <span>{{ identificativo.etichetta }}</span>
                            <strong class="font-medium text-foreground/90 tabular-nums">{{ identificativo.valore }}</strong>
                        </span>
                        <span aria-hidden="true">·</span>
                    </template>
                    <template v-if="contatti.length > 0">
                        <template v-for="(voce, indice) in contatti" :key="voce.chiave">
                            <span v-if="indice > 0" aria-hidden="true">·</span>
                            <span class="inline-flex items-center gap-1.5">
                                <span>{{ voce.etichetta }}</span>
                                <strong class="font-medium text-foreground/90" :class="voce.numerico ? 'tabular-nums' : ''">{{ voce.valore }}</strong>
                            </span>
                        </template>
                    </template>
                    <span v-else>Nessun contatto</span>
                </div>
                <div data-referenti class="shrink-0">
                    <template v-if="referenti.length === 1">
                        <Link
                            v-if="referenti[0].url"
                            :href="referenti[0].url"
                            data-referente-link
                            class="inline-flex items-center gap-1.5 font-medium text-foreground/90 underline-offset-2 hover:text-foreground hover:underline"
                        >
                            <User class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                            <span>{{ referenti[0].nome }}</span>
                            <span v-if="referenti[0].ruolo" class="font-normal text-muted-foreground">· {{ referenti[0].ruolo }}</span>
                        </Link>
                        <span v-else data-referente-nome class="inline-flex items-center gap-1.5 font-medium text-foreground/90">
                            <User class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                            <span>{{ referenti[0].nome }}</span>
                            <span v-if="referenti[0].ruolo" class="font-normal text-muted-foreground">· {{ referenti[0].ruolo }}</span>
                        </span>
                    </template>
                    <button
                        v-else-if="referenti.length >= 2"
                        type="button"
                        data-apri-referenti
                        class="inline-flex cursor-pointer items-center gap-1.5 font-medium text-foreground/90 underline decoration-dotted underline-offset-2 tabular-nums hover:text-foreground"
                        @click="emit('referenti', fornitore)"
                    >
                        <Users class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                        <span>{{ referenti.length }} referenti</span>
                    </button>
                    <span v-else>Nessun referente</span>
                </div>
            </div>
        </div>

        <!-- MOBILE (< md) -->
        <div class="md:hidden">
            <div :class="cassettoMobileAperto && haDettagli ? 'rounded-t-xl' : 'rounded-xl'" class="px-3.5 py-3">
                <div class="flex items-start gap-2.5">
                    <div v-if="sceglibile" class="pt-2.5">
                        <CasellaScelta :scelto="Boolean(scelto)" :etichetta="fornitore.ragione_sociale" @scegli="emit('scegli', fornitore)" />
                    </div>
                    <div
                        class="flex size-9 shrink-0 items-center justify-center rounded-lg border border-border bg-background text-xs font-bold tracking-tight text-foreground"
                        aria-hidden="true"
                    >
                        {{ iniziali }}
                    </div>
                    <!-- Sotto il nome l'indirizzo, accanto alle iniziali, come nell'elenco delle persone (11/12). -->
                    <div class="min-w-0 flex-1">
                        <Link :href="urlScheda" class="block text-sm leading-snug font-semibold text-foreground underline-offset-2 hover:underline">
                            {{ fornitore.ragione_sociale }}
                        </Link>
                        <p data-indirizzo-telefono class="mt-1 flex items-start gap-1 text-xs leading-snug text-muted-foreground">
                            <MapPin class="mt-px size-3 shrink-0" aria-hidden="true" />
                            <span class="min-w-0 break-words" :class="indirizzo ? '' : 'italic'">{{ indirizzo || 'Indirizzo non indicato' }}</span>
                        </p>
                    </div>
                    <div v-if="mostraMenuAzioni" class="shrink-0">
                        <DropdownMenu>
                            <DropdownMenuTrigger as-child>
                                <Button variant="outline" size="icon" :class="CLASSE_MENU_CARD" :aria-label="`Azioni per ${fornitore.ragione_sociale}`">
                                    <MoreHorizontal class="size-4" />
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end" class="w-[185px] rounded-[10px] border-border bg-card p-1 shadow-sm">
                                <DropdownMenuItem
                                    v-if="puoModificare"
                                    as-child
                                    class="cursor-pointer gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium [&>svg]:size-3.5"
                                >
                                    <Link :href="urlModifica" class="flex items-center gap-2">
                                        <FilePenLine class="size-3.5 shrink-0" />
                                        <span>Modifica fornitore</span>
                                    </Link>
                                </DropdownMenuItem>
                                <template v-if="puoEliminare">
                                    <DropdownMenuSeparator v-if="puoModificare" class="my-1" />
                                    <DropdownMenuItem
                                        class="flex cursor-pointer items-center gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium text-destructive focus:text-destructive [&>svg]:size-3.5"
                                        @click="emit('elimina', fornitore)"
                                    >
                                        <Trash2 class="size-3.5 shrink-0" />
                                        <span>Elimina fornitore</span>
                                    </DropdownMenuItem>
                                </template>
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </div>
                </div>
                <div v-if="fornitore.categoria?.name || daPagare > 0 || haDettagli" data-riga-telefono class="mt-2.5 flex items-center justify-between gap-2">
                    <div class="flex flex-wrap items-center gap-1.5">
                        <BadgeElenco v-if="daPagare > 0" tono="ambra" class="tabular-nums">
                            {{ daPagare }} {{ daPagare === 1 ? 'fattura' : 'fatture' }} da pagare
                        </BadgeElenco>
                        <BadgeElenco v-if="fornitore.categoria?.name" tono="bianco">
                            <Tags class="size-3 shrink-0 text-muted-foreground" aria-hidden="true" />
                            {{ fornitore.categoria.name }}
                        </BadgeElenco>
                    </div>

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

            <!-- Cassetto mobile aperto, come nelle card di comunicazioni e segnalazioni -->
            <div
                v-if="cassettoMobileAperto && haDettagli"
                data-striscia-mobile
                data-cassetto-mobile-contenuto
                class="rounded-b-xl border-t border-border/60 bg-slate-50/70 px-3.5 py-3 text-xs text-muted-foreground dark:bg-zinc-900/50"
            >
                <dl class="space-y-1.5">
                    <div v-if="identificativo" class="flex items-center justify-between gap-3" data-cassetto-voce="identificativo">
                        <dt class="shrink-0 text-muted-foreground">{{ identificativo.etichetta === 'Partita IVA' ? 'P. IVA' : 'Cod. fiscale' }}</dt>
                        <dd class="min-w-0 text-right break-words"><strong class="font-medium text-foreground/90 tabular-nums">{{ identificativo.valore }}</strong></dd>
                    </div>
                    <div v-for="voce in contatti" :key="voce.chiave" class="flex items-center justify-between gap-3" :data-cassetto-voce="voce.chiave">
                        <dt class="shrink-0 text-muted-foreground">{{ voce.etichetta }}</dt>
                        <dd class="min-w-0 text-right break-all">
                            <strong class="font-medium text-foreground/90" :class="voce.numerico ? 'tabular-nums' : ''">{{ voce.valore }}</strong>
                        </dd>
                    </div>
                    <div v-if="referenti.length > 0" class="flex items-center justify-between gap-3" data-cassetto-voce="referenti">
                        <dt class="shrink-0 text-muted-foreground">{{ referenti.length === 1 ? 'Referente' : 'Referenti' }}</dt>
                        <dd class="min-w-0 text-right">
                            <template v-if="referenti.length === 1">
                                <Link
                                    v-if="referenti[0].url"
                                    :href="referenti[0].url"
                                    class="inline-flex items-center gap-1.5 font-medium text-foreground/90 underline-offset-2 hover:text-foreground hover:underline"
                                >
                                    <User class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span>{{ referenti[0].nome }}</span>
                                    <span v-if="referenti[0].ruolo" class="font-normal text-muted-foreground">· {{ referenti[0].ruolo }}</span>
                                </Link>
                                <span v-else class="inline-flex items-center gap-1.5 font-medium text-foreground/90">
                                    <User class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span>{{ referenti[0].nome }}</span>
                                    <span v-if="referenti[0].ruolo" class="font-normal text-muted-foreground">· {{ referenti[0].ruolo }}</span>
                                </span>
                            </template>
                            <button
                                v-else
                                type="button"
                                class="inline-flex cursor-pointer items-center gap-1.5 font-medium text-foreground/90 underline decoration-dotted underline-offset-2 tabular-nums hover:text-foreground"
                                @click="emit('referenti', fornitore)"
                            >
                                <Users class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                                <span>{{ referenti.length }} referenti</span>
                            </button>
                        </dd>
                    </div>
                </dl>
            </div>
        </div>
    </article>
</template>
