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
    CheckCheck,
    ChevronDown,
    Clock,
    Eye,
    FilePenLine,
    FileText,
    Lock,
    MessageSquare,
    MoreHorizontal,
    ShieldCheck,
    Star,
    Trash2,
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
import {
    estrattoComunicazione,
    etichettaDestinatari,
    giornoEMeseCalendario,
    nomeAutore,
    nomiCondomini,
} from '@/lib/comunicazioni/bachecaStudio';
import {
    colorePubblicazione,
    etichettaPrivacy,
    etichettaStatoPubblicazione,
    giornoEOraProgrammati,
    statoPubblicazione,
} from '@/lib/pubblicazione';
import { CLASSE_MENU_CARD } from '@/lib/cardElenco';
import { fuoriDallaVisibilita, rigaSubito, spostaNelConteggio } from '@/lib/rigaSubito';
import type { Comunicazione, PriorityValue } from '@/types/comunicazioni';

const props = defineProps<{
    comunicazione: Comunicazione;
    // Le azioni in blocco dell'elenco (decisione 946): la casella c'è solo dove la pagina sceglie.
    sceglibile?: boolean;
    scelto?: boolean;
}>();

const emit = defineEmits<{
    (e: 'scegli', comunicazione: Comunicazione): void;
    (e: 'destinatari', comunicazione: Comunicazione): void;
}>();

const { generateRoute, hasPermission } = usePermission();

const cassettoMobileAperto = ref(false);
const confermaEliminaAperta = ref(false);
const eliminazioneInCorso = ref(false);
const confermaApprovazioneAperta = ref(false);

const dataCalendario = computed(() =>
    giornoEMeseCalendario(props.comunicazione.data_riferimento, props.comunicazione.data_programmata),
);
const estratto = computed(() => estrattoComunicazione(props.comunicazione.description));
const condomini = computed(() => nomiCondomini(props.comunicazione));
const testoDestinatari = computed(() => etichettaDestinatari(props.comunicazione));
const autore = computed(() => nomeAutore(props.comunicazione));

const haPersoneSpecifiche = computed(() => (props.comunicazione.anagrafiche?.length ?? 0) > 0);
const haPiuCondomini = computed(() => condomini.value.length > 1);

const stato = computed(() =>
    statoPubblicazione(
        props.comunicazione.is_published,
        props.comunicazione.is_approved,
        props.comunicazione.data_programmata,
    ),
);
const etichettaStato = computed(() => {
    if (stato.value === 'pending') {
        return 'Da approvare';
    }

    return trans(
        etichettaStatoPubblicazione(
            'comunicazioni',
            props.comunicazione.is_published,
            props.comunicazione.is_approved,
            props.comunicazione.data_programmata,
        ),
    );
});
const classeStato = computed(() => {
    switch (stato.value) {
        case 'published':
            return 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-800/70 dark:bg-emerald-950/35 dark:text-emerald-300';
        case 'scheduled':
            return 'border-sky-200 bg-sky-50 text-sky-800 dark:border-sky-800/70 dark:bg-sky-950/35 dark:text-sky-300';
        case 'pending':
            return 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-800/70 dark:bg-amber-950/35 dark:text-amber-300';
        case 'draft':
        default:
            return 'border-border bg-muted/60 text-muted-foreground';
    }
});

const programmata = computed(() =>
    stato.value === 'scheduled' ? giornoEOraProgrammati(props.comunicazione.data_programmata) : null,
);
const chiavePrivata = computed(() => etichettaPrivacy('comunicazioni', props.comunicazione.is_private));

const badgePriorita = computed<{ etichetta: string; classi: string }>(() => {
    const mappa: Record<PriorityValue, { etichetta: string; classi: string }> = {
        urgente: {
            etichetta: trans('comunicazioni.priority.urgent'),
            classi: 'border-red-200 bg-red-50 text-red-800 dark:border-red-900/70 dark:bg-red-950/35 dark:text-red-300',
        },
        alta: {
            etichetta: trans('comunicazioni.priority.high'),
            classi: 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-900/70 dark:bg-amber-950/35 dark:text-amber-300',
        },
        media: {
            etichetta: trans('comunicazioni.priority.medium'),
            classi: 'border-sky-200 bg-sky-50 text-sky-800 dark:border-sky-900/70 dark:bg-sky-950/35 dark:text-sky-300',
        },
        bassa: {
            etichetta: trans('comunicazioni.priority.low'),
            classi: 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-900/70 dark:bg-emerald-950/35 dark:text-emerald-300',
        },
    };

    return mappa[props.comunicazione.priority] ?? mappa.media;
});

const aperture = computed(() => props.comunicazione.letture?.aperte ?? 0);
const preseVisione = computed(() => props.comunicazione.letture?.prese_visione ?? 0);
const mostraPreseVisione = computed(
    () => Boolean(props.comunicazione.chiedi_presa_visione) || preseVisione.value > 0,
);
const commenti = computed(() => props.comunicazione.contatori?.commenti ?? 0);
const allegati = computed(() => props.comunicazione.contatori?.allegati ?? 0);
const inAttesa = computed(() => props.comunicazione.contatori?.in_attesa ?? 0);
const haMetriche = computed(
    () =>
        aperture.value > 0 ||
        mostraPreseVisione.value ||
        commenti.value > 0 ||
        allegati.value > 0 ||
        inAttesa.value > 0,
);

const urlScheda = computed(() => route(generateRoute('comunicazioni.show'), { id: props.comunicazione.id }));
const urlModifica = computed(() => route(generateRoute('comunicazioni.edit'), { id: props.comunicazione.id }));

const puoModificare = computed(() =>
    hasPermission([Permission.EDIT_COMUNICAZIONI, Permission.EDIT_OWN_COMUNICAZIONI]),
);
const puoApprovare = computed(() => hasPermission([Permission.APPROVE_COMUNICAZIONI]));
const puoEliminare = computed(() => hasPermission([Permission.DELETE_COMUNICAZIONI]));

const daPubblicare = computed(() => !props.comunicazione.is_approved);
const conDestinatari = computed(
    () => (props.comunicazione.condomini?.options?.length ?? 0) > 0 || (props.comunicazione.anagrafiche?.length ?? 0) > 0,
);

const titoloConfermaApprovazione = computed(() =>
    trans(stato.value === 'scheduled' ? 'comunicazioni.shield.unschedule_title' : 'comunicazioni.shield.publish_title'),
);
const testoConfermaApprovazione = computed(() => {
    if (stato.value === 'scheduled' && programmata.value) {
        return trans('comunicazioni.shield.unschedule_description', {
            date: programmata.value.date,
            time: programmata.value.time,
        });
    }

    return [
        trans('comunicazioni.shield.publish_description'),
        conDestinatari.value ? trans('comunicazioni.shield.publish_emails') : null,
    ]
        .filter(Boolean)
        .join(' ');
});
const pulsanteConfermaApprovazione = computed(() =>
    trans(
        stato.value === 'scheduled' ? 'comunicazioni.shield.unschedule_confirm' : 'comunicazioni.shield.publish_confirm',
    ),
);

// La riga cambia subito (`rigaSubito`), come fa il server: approvata vuol dire pubblicata (con il portale spento resta bozza,
// e lo dice la risposta). Una programmata no: approvarla o toglierla cambia la programmazione, e la riga aspetta il server.
const linguettaDellApprovazione = (riga: Comunicazione): string =>
    !riga.is_approved ? 'da_approvare' : riga.is_published ? 'pubblicate' : 'bozze';

function eseguiCambioApprovazione(): void {
    confermaApprovazioneAperta.value = false;
    router.put(
        route(generateRoute('comunicazioni.toggle-approval'), { id: props.comunicazione.id }),
        {},
        {
            preserveState: true,
            preserveScroll: true,
            showProgress: false,
            ...(props.comunicazione.data_programmata
                ? {}
                : rigaSubito<Comunicazione>({
                      prop: 'comunicazioni',
                      id: props.comunicazione.id,
                      cambia: (riga) => ({ is_approved: !riga.is_approved, is_published: !riga.is_approved }),
                      esce: (dopo, pagina) => fuoriDallaVisibilita(dopo, (pagina.filters as { visibility?: unknown } | undefined)?.visibility),
                      altro: (prima, dopo, pagina) => ({
                          conteggi_stato: spostaNelConteggio(pagina.conteggi_stato, linguettaDellApprovazione(prima), linguettaDellApprovazione(dopo)),
                      }),
                  })),
            only: ['stats', 'conteggi_stato', 'comunicazioni', 'meta', 'flash', 'inbox_count'],
            invalidateCacheTags: ['comunicazioni-elenco'],
        },
    );
}

function clicApprovazione(): void {
    if (stato.value === 'scheduled' || daPubblicare.value) {
        confermaApprovazioneAperta.value = true;
        return;
    }

    eseguiCambioApprovazione();
}

function eliminaComunicazione(): void {
    if (eliminazioneInCorso.value) {
        return;
    }

    eliminazioneInCorso.value = true;
    router.delete(route(generateRoute('comunicazioni.destroy'), { id: String(props.comunicazione.id) }), {
        preserveState: true,
        preserveScroll: true,
        showProgress: false,
        only: ['flash', 'stats', 'conteggi_stato', 'comunicazioni', 'meta', 'inbox_count'],
        invalidateCacheTags: ['comunicazioni-elenco'],
        onFinish: () => {
            eliminazioneInCorso.value = false;
            confermaEliminaAperta.value = false;
        },
    });
}
</script>

<template>
    <article
        :data-comunicazione-card="comunicazione.id"
        class="rounded-xl border bg-card shadow-2xs transition-colors"
        :class="scelto ? 'border-foreground/40' : 'border-border'"
    >
        <!-- DESKTOP (md+) -->
        <div class="hidden md:block">
            <div class="flex items-center gap-4 rounded-t-xl px-5 py-3.5 transition-colors hover:bg-muted/35">
                <CasellaScelta
                    v-if="sceglibile"
                    :scelto="Boolean(scelto)"
                    :etichetta="comunicazione.subject"
                    @scegli="emit('scegli', comunicazione)"
                />

                <!-- Data calendario -->
                <div
                    data-calendario
                    class="flex w-11 shrink-0 flex-col items-center justify-center rounded-lg border border-border bg-background py-1 text-center leading-tight tabular-nums"
                >
                    <span class="text-sm font-bold text-foreground">{{ dataCalendario.giorno }}</span>
                    <span v-if="dataCalendario.mese" class="text-xs text-muted-foreground">{{ dataCalendario.mese }}</span>
                </div>

                <!-- Titolo + Estratto -->
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <Link
                            :href="urlScheda"
                            class="text-sm font-semibold text-foreground underline-offset-2 hover:underline"
                        >
                            {{ comunicazione.subject }}
                        </Link>
                        <BadgeElenco
                            v-if="comunicazione.is_featured"
                            data-in-evidenza
                            class="border-amber-200/80 bg-amber-50/80 text-amber-800 dark:border-amber-800/60 dark:bg-amber-950/40 dark:text-amber-300"
                        >
                            <Star class="size-3 shrink-0 fill-current text-amber-500 dark:text-amber-400" aria-hidden="true" />
                            <span>{{ trans('comunicazioni.label.in_evidenza') }}</span>
                        </BadgeElenco>
                    </div>
                    <p v-if="estratto" class="mt-0.5 line-clamp-1 text-[13px] text-muted-foreground">
                        {{ estratto }}
                    </p>
                </div>

                <!-- Badge stato + privata + priorità su una sola riga -->
                <div class="flex shrink-0 flex-nowrap items-center gap-1.5">
                    <BadgeElenco
                        data-badge-stato
                        :class="classeStato"
                    >
                        <span class="size-1.5 shrink-0 rounded-full" :class="colorePubblicazione(stato)" aria-hidden="true" />
                        <span>{{ etichettaStato }}</span>
                        <span v-if="programmata" data-programmata-per class="tabular-nums">
                            · {{ programmata.date.slice(0, 5) }} {{ programmata.time }}
                        </span>
                    </BadgeElenco>

                    <BadgeElenco
                        v-if="chiavePrivata"
                        tono="neutro"
                        :title="trans('comunicazioni.privacy.private_hint')"
                    >
                        <Lock class="size-3 shrink-0" aria-hidden="true" />
                        <span>{{ trans(chiavePrivata) }}</span>
                    </BadgeElenco>

                    <BadgeElenco
                        data-badge-priorita
                        :class="badgePriorita.classi"
                    >
                        {{ badgePriorita.etichetta }}
                    </BadgeElenco>
                </div>

                <!-- Menu azioni ··· -->
                <div class="shrink-0">
                    <DropdownMenu>
                        <DropdownMenuTrigger as-child>
                            <Button
                                variant="outline"
                                size="icon"
                                :class="CLASSE_MENU_CARD"
                                aria-label="Apri menu azioni"
                            >
                                <MoreHorizontal class="size-4" />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end" class="w-[210px] rounded-[10px] border-border bg-card p-1 shadow-sm">
                            <DropdownMenuItem as-child class="cursor-pointer gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium [&>svg]:size-3.5">
                                <Link :href="urlScheda" class="flex items-center gap-2">
                                    <Eye class="size-3.5 shrink-0" />
                                    <span>Apri scheda</span>
                                </Link>
                            </DropdownMenuItem>
                            <DropdownMenuItem v-if="puoModificare" as-child class="cursor-pointer gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium [&>svg]:size-3.5">
                                <Link :href="urlModifica" preserve-state class="flex items-center gap-2">
                                    <FilePenLine class="size-3.5 shrink-0" />
                                    <span>{{ trans('comunicazioni.actions.edit_communication') }}</span>
                                </Link>
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                v-if="puoApprovare"
                                data-azione-menu="approvazione"
                                class="flex cursor-pointer items-center gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium [&>svg]:size-3.5"
                                @click="clicApprovazione"
                            >
                                <ShieldCheck class="size-3.5 shrink-0" />
                                <span>{{ comunicazione.is_approved ? 'Togli approvazione' : 'Approva e pubblica' }}</span>
                            </DropdownMenuItem>
                            <template v-if="puoEliminare">
                                <DropdownMenuSeparator class="my-1" />
                                <DropdownMenuItem
                                    data-azione-menu="elimina"
                                    class="flex cursor-pointer items-center gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium text-destructive focus:text-destructive [&>svg]:size-3.5"
                                    @click="confermaEliminaAperta = true"
                                >
                                    <Trash2 class="size-3.5 shrink-0" />
                                    <span>{{ trans('comunicazioni.actions.delete_communication') }}</span>
                                </DropdownMenuItem>
                            </template>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>
            </div>

            <!-- Fascia piede a tutta larghezza: condomini/destinatari/autore a sinistra | metriche a destra -->
            <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1.5 rounded-b-xl border-t border-border/60 bg-slate-50/70 px-5 py-2 text-xs text-muted-foreground dark:bg-slate-900/50">
                <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                    <BadgeElenco
                        v-if="haPiuCondomini"
                        as="button"
                        type="button"
                        data-apri-destinatari
                        tono="bianco"
                        class="cursor-pointer transition-colors hover:border-foreground"
                        @click="emit('destinatari', comunicazione)"
                    >
                        <span class="max-w-[160px] truncate">{{ condomini[0] }}</span>
                        <span class="font-semibold tabular-nums">+{{ condomini.length - 1 }}</span>
                    </BadgeElenco>
                    <BadgeElenco
                        v-else-if="condomini.length === 1"
                        tono="bianco"
                    >
                        <span class="max-w-[180px] truncate">{{ condomini[0] }}</span>
                    </BadgeElenco>

                    <button
                        v-if="haPersoneSpecifiche"
                        type="button"
                        data-apri-destinatari-persone
                        class="cursor-pointer font-medium text-foreground/80 underline decoration-dotted underline-offset-2 hover:text-foreground"
                        @click="emit('destinatari', comunicazione)"
                    >
                        {{ testoDestinatari }}
                    </button>
                    <span v-else>{{ testoDestinatari }}</span>

                    <template v-if="autore">
                        <span aria-hidden="true">·</span>
                        <span>Inviata da <strong class="font-medium text-foreground/85">{{ autore }}</strong></span>
                    </template>
                </div>

                <div class="flex flex-wrap items-center gap-x-3.5 gap-y-1 tabular-nums">
                    <span v-if="aperture > 0" class="inline-flex items-center gap-1">
                        <Eye class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>Aperture <strong class="text-foreground">{{ aperture }}</strong></span>
                    </span>
                    <span v-if="mostraPreseVisione" class="inline-flex items-center gap-1">
                        <CheckCheck class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>Conferme <strong class="text-foreground">{{ preseVisione }}</strong></span>
                    </span>
                    <span v-if="commenti > 0" class="inline-flex items-center gap-1">
                        <MessageSquare class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>{{ commenti }} {{ commenti === 1 ? 'commento' : 'commenti' }}</span>
                    </span>
                    <span v-if="allegati > 0" class="inline-flex items-center gap-1">
                        <FileText class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>{{ allegati }} {{ allegati === 1 ? 'allegato' : 'allegati' }}</span>
                    </span>
                    <span
                        v-if="inAttesa > 0"
                        data-da-moderare
                        class="inline-flex items-center gap-1 font-medium text-amber-700 dark:text-amber-400"
                    >
                        <Clock class="size-3.5 shrink-0" aria-hidden="true" />
                        <span><strong>{{ inAttesa }}</strong> da moderare</span>
                    </span>
                    <span v-if="!haMetriche" class="text-muted-foreground">
                        Nessuna lettura o allegato
                    </span>
                </div>
            </div>
        </div>

        <!-- MOBILE (< md): card essenziale con cassetto Dettagli a scomparsa col tap -->
        <div class="md:hidden">
            <div :class="cassettoMobileAperto ? 'rounded-t-xl' : 'rounded-xl'" class="px-3.5 py-3">
                <div class="flex items-start gap-2.5">
                    <div v-if="sceglibile" class="pt-2.5">
                        <CasellaScelta :scelto="Boolean(scelto)" :etichetta="comunicazione.subject" @scegli="emit('scegli', comunicazione)" />
                    </div>
                    <div class="flex w-10 shrink-0 flex-col items-center justify-center rounded-lg border border-border bg-background py-1 text-center leading-tight tabular-nums">
                        <span class="text-sm font-bold text-foreground">{{ dataCalendario.giorno }}</span>
                        <span v-if="dataCalendario.mese" class="text-xs text-muted-foreground">{{ dataCalendario.mese }}</span>
                    </div>

                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <Link
                                :href="urlScheda"
                                class="text-sm leading-snug font-semibold text-foreground underline-offset-2 hover:underline"
                            >
                                {{ comunicazione.subject }}
                            </Link>
                            <BadgeElenco
                                v-if="comunicazione.is_featured"
                                data-in-evidenza
                                class="border-amber-200/80 bg-amber-50/80 text-amber-800 dark:border-amber-800/60 dark:bg-amber-950/40 dark:text-amber-300"
                            >
                                <Star class="size-3 shrink-0 fill-current text-amber-500 dark:text-amber-400" aria-hidden="true" />
                                <span>{{ trans('comunicazioni.label.in_evidenza') }}</span>
                            </BadgeElenco>
                        </div>
                    </div>

                    <div class="shrink-0">
                        <DropdownMenu>
                            <DropdownMenuTrigger as-child>
                                <Button
                                    variant="outline"
                                    size="icon"
                                    :class="CLASSE_MENU_CARD"
                                    aria-label="Apri menu azioni"
                                >
                                    <MoreHorizontal class="size-4" />
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end" class="w-[210px] rounded-[10px] border-border bg-card p-1 shadow-sm">
                                <DropdownMenuItem as-child class="cursor-pointer gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium [&>svg]:size-3.5">
                                    <Link :href="urlScheda" class="flex items-center gap-2">
                                        <Eye class="size-3.5 shrink-0" />
                                        <span>Apri scheda</span>
                                    </Link>
                                </DropdownMenuItem>
                                <DropdownMenuItem v-if="puoModificare" as-child class="cursor-pointer gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium [&>svg]:size-3.5">
                                    <Link :href="urlModifica" preserve-state class="flex items-center gap-2">
                                        <FilePenLine class="size-3.5 shrink-0" />
                                        <span>{{ trans('comunicazioni.actions.edit_communication') }}</span>
                                    </Link>
                                </DropdownMenuItem>
                                <DropdownMenuItem
                                    v-if="puoApprovare"
                                    class="flex cursor-pointer items-center gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium [&>svg]:size-3.5"
                                    @click="clicApprovazione"
                                >
                                    <ShieldCheck class="size-3.5 shrink-0" />
                                    <span>{{ comunicazione.is_approved ? 'Togli approvazione' : 'Approva e pubblica' }}</span>
                                </DropdownMenuItem>
                                <template v-if="puoEliminare">
                                    <DropdownMenuSeparator class="my-1" />
                                    <DropdownMenuItem
                                        class="flex cursor-pointer items-center gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium text-destructive focus:text-destructive [&>svg]:size-3.5"
                                        @click="confermaEliminaAperta = true"
                                    >
                                        <Trash2 class="size-3.5 shrink-0" />
                                        <span>{{ trans('comunicazioni.actions.delete_communication') }}</span>
                                    </DropdownMenuItem>
                                </template>
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </div>
                </div>

                <p v-if="estratto" class="mt-2 line-clamp-2 text-[13px] leading-snug text-muted-foreground">
                    {{ estratto }}
                </p>

                <div class="mt-2.5 flex items-center justify-between gap-2">
                    <div class="flex flex-wrap items-center gap-1.5">
                        <BadgeElenco
                            :class="classeStato"
                        >
                            <span class="size-1.5 shrink-0 rounded-full" :class="colorePubblicazione(stato)" aria-hidden="true" />
                            <span>{{ etichettaStato }}</span>
                            <span v-if="programmata" class="tabular-nums">
                                · {{ programmata.date.slice(0, 5) }} {{ programmata.time }}
                            </span>
                        </BadgeElenco>
                        <BadgeElenco
                            v-if="chiavePrivata"
                            tono="neutro"
                        >
                            <Lock class="size-3 shrink-0" aria-hidden="true" />
                            <span>{{ trans(chiavePrivata) }}</span>
                        </BadgeElenco>
                        <BadgeElenco
                            :class="badgePriorita.classi"
                        >
                            {{ badgePriorita.etichetta }}
                        </BadgeElenco>
                    </div>

                    <button
                        type="button"
                        data-cassetto-mobile-toggle
                        :aria-expanded="cassettoMobileAperto ? 'true' : 'false'"
                        class="inline-flex h-7 shrink-0 cursor-pointer items-center gap-1 rounded-md px-2 text-xs font-medium text-muted-foreground transition-colors hover:bg-muted/60 hover:text-foreground"
                        @click="cassettoMobileAperto = !cassettoMobileAperto"
                    >
                        <span
                            v-if="inAttesa > 0 && !cassettoMobileAperto"
                            class="size-1.5 rounded-full bg-amber-500"
                            aria-hidden="true"
                        />
                        <span>{{ cassettoMobileAperto ? 'Nascondi' : 'Dettagli' }}</span>
                        <ChevronDown
                            class="size-3.5 transition-transform"
                            :class="cassettoMobileAperto ? 'rotate-180' : ''"
                            aria-hidden="true"
                        />
                    </button>
                </div>
            </div>

            <!-- Cassetto mobile aperto -->
            <div
                v-if="cassettoMobileAperto"
                data-cassetto-mobile-contenuto
                class="space-y-2.5 rounded-b-xl border-t border-border/60 bg-slate-50/70 px-3.5 py-3 text-xs text-muted-foreground dark:bg-slate-900/50"
            >
                <dl class="space-y-1.5">
                    <div v-if="condomini.length > 0" class="flex items-center justify-between gap-3">
                        <dt class="shrink-0 text-muted-foreground">Condomini</dt>
                        <dd class="min-w-0 text-right">
                            <BadgeElenco
                                v-if="haPiuCondomini"
                                as="button"
                                type="button"
                                tono="bianco"
                                class="cursor-pointer"
                                @click="emit('destinatari', comunicazione)"
                            >
                                <span class="max-w-[150px] truncate">{{ condomini[0] }}</span>
                                <span class="font-semibold tabular-nums">+{{ condomini.length - 1 }}</span>
                            </BadgeElenco>
                            <BadgeElenco
                                v-else
                                tono="bianco"
                            >
                                <span class="max-w-[170px] truncate">{{ condomini[0] }}</span>
                            </BadgeElenco>
                        </dd>
                    </div>

                    <div class="flex items-center justify-between gap-3">
                        <dt class="shrink-0 text-muted-foreground">Destinatari</dt>
                        <dd class="truncate font-medium text-foreground/85">
                            <button
                                v-if="haPersoneSpecifiche"
                                type="button"
                                class="cursor-pointer underline decoration-dotted underline-offset-2"
                                @click="emit('destinatari', comunicazione)"
                            >
                                {{ testoDestinatari }}
                            </button>
                            <span v-else>{{ testoDestinatari }}</span>
                        </dd>
                    </div>

                    <div v-if="autore" class="flex items-center justify-between gap-3">
                        <dt class="shrink-0 text-muted-foreground">Inviata da</dt>
                        <dd class="truncate font-medium text-foreground/85">{{ autore }}</dd>
                    </div>
                </dl>

                <div class="border-t border-border/60 pt-2.5">
                    <div v-if="haMetriche" class="grid grid-cols-2 gap-x-3 gap-y-2 tabular-nums">
                        <div v-if="aperture > 0" class="flex items-center gap-1.5">
                            <Eye class="size-3.5 shrink-0" aria-hidden="true" />
                            <span>Aperture <strong class="text-foreground">{{ aperture }}</strong></span>
                        </div>
                        <div v-if="mostraPreseVisione" class="flex items-center gap-1.5">
                            <CheckCheck class="size-3.5 shrink-0" aria-hidden="true" />
                            <span>Conferme <strong class="text-foreground">{{ preseVisione }}</strong></span>
                        </div>
                        <div v-if="commenti > 0" class="flex items-center gap-1.5">
                            <MessageSquare class="size-3.5 shrink-0" aria-hidden="true" />
                            <span>{{ commenti }} {{ commenti === 1 ? 'commento' : 'commenti' }}</span>
                        </div>
                        <div v-if="allegati > 0" class="flex items-center gap-1.5">
                            <FileText class="size-3.5 shrink-0" aria-hidden="true" />
                            <span>{{ allegati }} {{ allegati === 1 ? 'allegato' : 'allegati' }}</span>
                        </div>
                        <div
                            v-if="inAttesa > 0"
                            class="flex items-center gap-1.5 font-medium text-amber-700 dark:text-amber-400"
                        >
                            <Clock class="size-3.5 shrink-0" aria-hidden="true" />
                            <span><strong>{{ inAttesa }}</strong> da moderare</span>
                        </div>
                    </div>
                    <p v-else class="text-xs text-muted-foreground">
                        Nessuna lettura o allegato
                    </p>
                </div>
            </div>
        </div>

        <!-- Modali di conferma -->
        <ConfirmDialog
            v-model="confermaApprovazioneAperta"
            :title="titoloConfermaApprovazione"
            :description="testoConfermaApprovazione"
            :confirm-text="pulsanteConfermaApprovazione"
            :variant="stato === 'scheduled' ? 'warning' : 'default'"
            @confirm="eseguiCambioApprovazione"
        />

        <ConfirmDialog
            v-model:modelValue="confermaEliminaAperta"
            :title="`Eliminare «${comunicazione.subject}»?`"
            :description="trans('comunicazioni.dialogs.delete_communication_description')"
            confirm-text="Elimina"
            variant="destructive"
            @confirm="eliminaComunicazione"
        />
    </article>
</template>
