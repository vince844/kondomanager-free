<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import {
    ArrowRight,
    ChevronDown,
    FilePenLine,
    MapPin,
    MoreHorizontal,
    Trash2,
    Users,
} from 'lucide-vue-next';
import BadgeElenco from '@/components/BadgeElenco.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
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
import { CLASSE_AZIONE_PIEDE, CLASSE_MENU_CARD } from '@/lib/cardElenco';
import { inizialiCondominio } from '@/lib/inizialiCondominio';
import type { Building } from '@/types/buildings';

const props = defineProps<{
    building: Building;
    // Le azioni in blocco dell'elenco (decisione 946): la casella c'è solo dove la pagina sceglie.
    sceglibile?: boolean;
    scelto?: boolean;
    isDemo?: boolean;
}>();

const emit = defineEmits<{
    (e: 'scegli', building: Building): void;
    (e: 'persone', building: Building): void;
}>();

const { generateRoute, hasPermission } = usePermission();

const cassettoMobileAperto = ref(false);
const confermaEliminaAperta = ref(false);
const eliminazioneInCorso = ref(false);

// Le iniziali nel quadrato, come le persone nelle anagrafiche, senza «Condominio» (decisione 1000).
const iniziali = computed(() => inizialiCondominio(props.building.nome));

const urlGestionale = computed(() =>
    route(generateRoute('gestionale.index'), { condominio: props.building.id }),
);
const urlModifica = computed(() =>
    route('condomini.edit', { id: props.building.id }),
);

const puoModificare = computed(() => hasPermission([Permission.EDIT_CONDOMINI]));
const puoEliminare = computed(() => hasPermission([Permission.DELETE_CONDOMINI]));
const mostraMenuAzioni = computed(() => puoModificare.value || puoEliminare.value);

const indirizzoCompleto = computed(() => {
    const parti: string[] = [];
    if (props.building.indirizzo) {
        parti.push(props.building.indirizzo);
    }
    const localita = [
        props.building.cap,
        props.building.comune,
        props.building.provincia ? `(${props.building.provincia})` : '',
    ]
        .filter(Boolean)
        .join(' ');
    if (localita) {
        parti.push(localita);
    }

    return parti.join(' · ') || 'Indirizzo non indicato';
});

const numeroPersone = computed(() => props.building.anagrafiche?.length ?? 0);
const etichettaPersone = computed(() =>
    numeroPersone.value === 1 ? '1 persona' : `${numeroPersone.value} persone`,
);

const dettagliFabbricato = computed(() => {
    const parti: string[] = [];
    if (props.building.numero_piani) {
        parti.push(
            props.building.numero_piani === 1
                ? '1 piano'
                : `${props.building.numero_piani} piani`,
        );
    }
    if (props.building.anno_costruzione) {
        parti.push(`costruito nel ${props.building.anno_costruzione}`);
    }

    return parti.join(' · ');
});

function eliminaCondominio(): void {
    if (eliminazioneInCorso.value) {
        return;
    }

    eliminazioneInCorso.value = true;
    router.delete(route('condomini.destroy', { id: props.building.id }), {
        preserveScroll: true,
        onFinish: () => {
            eliminazioneInCorso.value = false;
            confermaEliminaAperta.value = false;
        },
    });
}
</script>

<template>
    <article
        :data-condominio-card="building.id"
        class="rounded-xl border bg-card shadow-2xs transition-colors"
        :class="scelto ? 'border-foreground/40' : 'border-border hover:border-border/80'"
    >
        <!-- DESKTOP (md+) -->
        <div class="hidden md:block">
            <div class="flex items-center gap-4 rounded-t-xl px-5 py-3.5 transition-colors hover:bg-muted/35">
                <CasellaScelta
                    v-if="sceglibile"
                    :scelto="Boolean(scelto)"
                    :etichetta="building.nome"
                    @scegli="emit('scegli', building)"
                />
                <div
                    data-iniziali-condominio
                    class="flex size-11 shrink-0 items-center justify-center rounded-lg border border-border bg-background text-[13px] font-bold tracking-tight text-foreground"
                    aria-hidden="true"
                >
                    {{ iniziali }}
                </div>

                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <Link
                            :href="urlGestionale"
                            data-azione="apri-condominio"
                            class="text-sm font-semibold text-foreground underline-offset-2 hover:underline"
                        >
                            {{ building.nome }}
                        </Link>
                    </div>

                    <p class="mt-1 flex items-center gap-1.5 text-[13px] text-muted-foreground">
                        <MapPin class="size-3.5 shrink-0" aria-hidden="true" />
                        <span class="truncate">{{ indirizzoCompleto }}</span>
                    </p>
                </div>

                <div class="flex shrink-0 items-center gap-2">
                    <BadgeElenco
                        v-if="isDemo"
                        data-badge-esempio
                        tono="neutro"
                    >
                        Di esempio
                    </BadgeElenco>
                    <BadgeElenco
                        v-if="building.esercizio_aperto?.nome"
                        data-badge-esercizio
                        tono="verde"
                    >
                        <span class="size-1.5 shrink-0 rounded-full bg-emerald-500" aria-hidden="true" />
                        <span>{{ building.esercizio_aperto.nome }}</span>
                    </BadgeElenco>
                    <BadgeElenco
                        v-else
                        data-badge-esercizio
                        tono="grigio"
                    >
                        Nessun esercizio aperto
                    </BadgeElenco>

                    <div v-if="mostraMenuAzioni" class="shrink-0">
                        <DropdownMenu>
                            <DropdownMenuTrigger as-child>
                                <Button
                                    variant="outline"
                                    size="icon"
                                    data-azione="menu-condominio"
                                    :class="CLASSE_MENU_CARD"
                                    :aria-label="`Azioni per ${building.nome}`"
                                >
                                    <MoreHorizontal class="size-4" />
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent
                                align="end"
                                class="w-[200px] rounded-[10px] border-border bg-card p-1 shadow-sm"
                            >
                                <DropdownMenuItem
                                    as-child
                                    class="cursor-pointer gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium [&>svg]:size-3.5"
                                >
                                    <Link :href="urlGestionale" class="flex items-center gap-2">
                                        <ArrowRight class="size-3.5 shrink-0" />
                                        <span>Apri gestionale</span>
                                    </Link>
                                </DropdownMenuItem>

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
                                        <span>{{ trans('condomini.actions.edit_building') }}</span>
                                    </Link>
                                </DropdownMenuItem>

                                <template v-if="puoEliminare">
                                    <DropdownMenuSeparator class="my-1" />
                                    <DropdownMenuItem
                                        data-azione-menu="elimina"
                                        class="flex cursor-pointer items-center gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium text-destructive focus:text-destructive [&>svg]:size-3.5"
                                        @click="confermaEliminaAperta = true"
                                    >
                                        <Trash2 class="size-3.5 shrink-0" />
                                        <span>{{ trans('condomini.actions.delete_building') }}</span>
                                    </DropdownMenuItem>
                                </template>
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </div>
                </div>
            </div>

            <!-- Fascia piede a tutta larghezza -->
            <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1.5 rounded-b-xl border-t border-border/60 bg-slate-50/70 px-5 py-2 text-xs text-muted-foreground dark:bg-zinc-900/50">
                <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1">
                    <template v-if="building.codice_identificativo">
                        <span class="inline-flex items-center gap-1.5">
                            <span>Codice</span>
                            <strong data-codice-condominio class="font-medium text-foreground/90 tabular-nums">{{ building.codice_identificativo }}</strong>
                        </span>
                        <span aria-hidden="true">·</span>
                    </template>
                    <span class="inline-flex items-center gap-1.5">
                        <span>Codice fiscale</span>
                        <strong class="font-medium text-foreground/90 tabular-nums">
                            {{ building.codice_fiscale || 'Non indicato' }}
                        </strong>
                    </span>

                    <template v-if="building.email">
                        <span aria-hidden="true">·</span>
                        <span class="inline-flex items-center gap-1.5">
                            <span>Email</span>
                            <strong class="font-medium text-foreground/90">{{ building.email }}</strong>
                        </span>
                    </template>

                    <template v-if="building.numero_piani">
                        <span aria-hidden="true">·</span>
                        <span class="inline-flex items-center gap-1.5">
                            <span>Piani</span>
                            <strong class="font-medium text-foreground/90 tabular-nums">{{ building.numero_piani }}</strong>
                        </span>
                    </template>
                </div>

                <div class="flex items-center gap-3">
                    <button
                        v-if="numeroPersone > 0"
                        type="button"
                        data-apri-persone
                        class="inline-flex cursor-pointer items-center gap-1.5 font-medium text-foreground/90 underline decoration-dotted underline-offset-2 tabular-nums hover:text-foreground"
                        @click="emit('persone', building)"
                    >
                        <Users class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>{{ etichettaPersone }}</span>
                    </button>
                    <span v-else class="text-muted-foreground">Nessuna persona associata</span>
                    <Link :href="urlGestionale" data-azione="apri-gestionale-card" :class="CLASSE_AZIONE_PIEDE">
                        <span>Apri gestionale</span>
                        <ArrowRight class="size-3.5 shrink-0" aria-hidden="true" />
                    </Link>
                </div>
            </div>
        </div>

        <!-- MOBILE (< md) -->
        <div class="md:hidden">
            <div :class="cassettoMobileAperto ? 'rounded-t-xl' : 'rounded-xl'" class="px-3.5 py-3">
                <div class="flex items-start gap-2.5">
                    <div v-if="sceglibile" class="pt-2.5">
                        <CasellaScelta :scelto="Boolean(scelto)" :etichetta="building.nome" @scegli="emit('scegli', building)" />
                    </div>
                    <div
                        class="flex size-9 shrink-0 items-center justify-center rounded-lg border border-border bg-background text-xs font-bold tracking-tight text-foreground"
                        aria-hidden="true"
                    >
                        {{ iniziali }}
                    </div>
                    <div class="min-w-0 flex-1">
                        <Link
                            :href="urlGestionale"
                            class="block text-sm leading-snug font-semibold text-foreground underline-offset-2 hover:underline"
                        >
                            {{ building.nome }}
                        </Link>
                        <div v-if="isDemo" class="mt-1 flex flex-wrap items-center gap-1.5">
                            <BadgeElenco tono="neutro">
                                Di esempio
                            </BadgeElenco>
                        </div>
                    </div>

                    <div v-if="mostraMenuAzioni" class="shrink-0">
                        <DropdownMenu>
                            <DropdownMenuTrigger as-child>
                                <Button
                                    variant="outline"
                                    size="icon"
                                    :class="CLASSE_MENU_CARD"
                                    :aria-label="`Azioni per ${building.nome}`"
                                >
                                    <MoreHorizontal class="size-4" />
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent
                                align="end"
                                class="w-[200px] rounded-[10px] border-border bg-card p-1 shadow-sm"
                            >
                                <DropdownMenuItem
                                    as-child
                                    class="cursor-pointer gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium [&>svg]:size-3.5"
                                >
                                    <Link :href="urlGestionale" class="flex items-center gap-2">
                                        <ArrowRight class="size-3.5 shrink-0" />
                                        <span>Apri gestionale</span>
                                    </Link>
                                </DropdownMenuItem>
                                <DropdownMenuItem
                                    v-if="puoModificare"
                                    as-child
                                    class="cursor-pointer gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium [&>svg]:size-3.5"
                                >
                                    <Link :href="urlModifica" class="flex items-center gap-2">
                                        <FilePenLine class="size-3.5 shrink-0" />
                                        <span>{{ trans('condomini.actions.edit_building') }}</span>
                                    </Link>
                                </DropdownMenuItem>
                                <template v-if="puoEliminare">
                                    <DropdownMenuSeparator class="my-1" />
                                    <DropdownMenuItem
                                        class="flex cursor-pointer items-center gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium text-destructive focus:text-destructive [&>svg]:size-3.5"
                                        @click="confermaEliminaAperta = true"
                                    >
                                        <Trash2 class="size-3.5 shrink-0" />
                                        <span>{{ trans('condomini.actions.delete_building') }}</span>
                                    </DropdownMenuItem>
                                </template>
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </div>
                </div>

                <p class="mt-2 flex items-start gap-1.5 text-[13px] leading-snug text-muted-foreground">
                    <MapPin class="mt-0.5 size-3.5 shrink-0" aria-hidden="true" />
                    <span class="min-w-0 break-words">{{ indirizzoCompleto }}</span>
                </p>

                <div class="mt-2.5 flex items-center justify-between gap-2">
                    <div class="flex min-w-0 flex-wrap items-center gap-1.5">
                        <BadgeElenco
                            v-if="building.esercizio_aperto?.nome"
                            tono="verde"
                        >
                            <span class="size-1.5 shrink-0 rounded-full bg-emerald-500" aria-hidden="true" />
                            <span>{{ building.esercizio_aperto.nome }}</span>
                        </BadgeElenco>
                        <BadgeElenco
                            v-else
                            tono="grigio"
                        >
                            Nessun esercizio aperto
                        </BadgeElenco>
                    </div>

                    <button
                        type="button"
                        data-cassetto-mobile-toggle
                        :aria-expanded="cassettoMobileAperto ? 'true' : 'false'"
                        class="inline-flex h-7 shrink-0 cursor-pointer items-center gap-1 rounded-md px-2 text-xs font-medium text-muted-foreground transition-colors hover:bg-muted/60 hover:text-foreground"
                        @click="cassettoMobileAperto = !cassettoMobileAperto"
                    >
                        <span>{{ cassettoMobileAperto ? 'Nascondi' : 'Dettagli' }}</span>
                        <ChevronDown
                            class="size-3.5 transition-transform"
                            :class="cassettoMobileAperto ? 'rotate-180' : ''"
                            aria-hidden="true"
                        />
                    </button>
                </div>
            </div>

            <!-- Cassetto mobile aperto: valore accanto all'etichetta -->
            <div
                v-if="cassettoMobileAperto"
                data-cassetto-mobile-contenuto
                class="space-y-2.5 rounded-b-xl border-t border-border/60 bg-slate-50/70 px-3.5 py-3 text-xs text-muted-foreground dark:bg-zinc-900/50"
            >
                <dl class="grid grid-cols-[104px_minmax(0,1fr)] items-baseline gap-x-2.5 gap-y-1.5 text-left">
                    <template v-if="building.codice_identificativo">
                        <dt class="font-medium text-muted-foreground">Codice</dt>
                        <dd class="min-w-0 font-medium text-foreground tabular-nums">{{ building.codice_identificativo }}</dd>
                    </template>
                    <dt class="font-medium text-muted-foreground">Codice fiscale</dt>
                    <dd class="min-w-0 font-medium text-foreground tabular-nums">
                        {{ building.codice_fiscale || 'Non indicato' }}
                    </dd>

                    <dt class="font-medium text-muted-foreground">Email</dt>
                    <dd class="min-w-0 font-medium break-words text-foreground">
                        {{ building.email || 'Non indicata' }}
                    </dd>

                    <dt class="font-medium text-muted-foreground">Persone</dt>
                    <dd class="min-w-0 font-medium text-foreground">
                        <button
                            v-if="numeroPersone > 0"
                            type="button"
                            class="cursor-pointer font-medium text-foreground underline decoration-dotted underline-offset-2 tabular-nums"
                            @click="emit('persone', building)"
                        >
                            {{ etichettaPersone }}
                        </button>
                        <span v-else class="font-normal text-muted-foreground">Nessuna persona associata</span>
                    </dd>

                    <template v-if="dettagliFabbricato">
                        <dt class="font-medium text-muted-foreground">Fabbricato</dt>
                        <dd class="min-w-0 font-medium text-foreground tabular-nums">{{ dettagliFabbricato }}</dd>
                    </template>
                </dl>

                <div class="border-t border-border/60 pt-2.5">
                    <Link
                        :href="urlGestionale"
                        class="inline-flex h-8 w-full items-center justify-center gap-1.5 rounded-lg border border-border bg-card px-3 text-xs font-semibold text-foreground shadow-2xs transition-colors hover:bg-muted/70"
                    >
                        <span>Apri gestionale</span>
                        <ArrowRight class="size-3.5 shrink-0" aria-hidden="true" />
                    </Link>
                </div>
            </div>
        </div>

        <ConfirmDialog
            v-model:modelValue="confermaEliminaAperta"
            :title="`Eliminare «${building.nome}»?`"
            confirm-text="Elimina"
            variant="destructive"
            description="Questa azione non è reversibile. Eliminerà il condominio e tutti i dati ad esso associati."
            :loading="eliminazioneInCorso"
            @confirm="eliminaCondominio"
        />
    </article>
</template>
