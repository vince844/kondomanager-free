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
    ChevronDown,
    Clock,
    Eye,
    FilePenLine,
    FileText,
    Lock,
    LockOpen,
    MapPin,
    MessageSquare,
    MoreHorizontal,
    ShieldCheck,
    Star,
    Trash2,
    UserX,
} from 'lucide-vue-next';
import BadgeElenco from '@/components/BadgeElenco.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import CasellaScelta from '@/components/moderazione/CasellaScelta.vue';
import type { StatoDelPortale } from '@/components/portale/RigaDelPortaleSpento.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import { usePermission } from '@/composables/permissions';
import { Permission } from '@/enums/Permission';
import {
    estrattoSegnalazione,
    giornoEMeseCalendarioSegnalazione,
    nomeAutoreSegnalazione,
    nomeCondominioSegnalazione,
    nomiPersoneCoinvolte,
} from '@/lib/segnalazioni/elencoStudio';
import { CLASSE_MENU_CARD, TONI_PRIORITA_DEL_LAVORO, TONI_STATO_DEL_LAVORO, TONO_IN_EVIDENZA } from '@/lib/cardElenco';
import { fuoriDallaVisibilita, rigaSubito, spostaNelConteggio } from '@/lib/rigaSubito';
import type { PriorityValue, Segnalazione, StatoValue } from '@/types/segnalazioni';

const props = defineProps<{
    segnalazione: Segnalazione;
    // Le azioni in blocco dell'elenco (decisione 943): la casella c'è solo dove la pagina sceglie.
    sceglibile?: boolean;
    scelto?: boolean;
    // Decisione 1555 (1): con il portale dei condòmini spento «Approva» non pubblica, e la finestra lo dice prima.
    portale?: StatoDelPortale | null;
}>();

const emit = defineEmits<{
    (e: 'persone', segnalazione: Segnalazione): void;
    (e: 'scegli', segnalazione: Segnalazione): void;
}>();

const { generateRoute, hasPermission } = usePermission();

const cassettoMobileAperto = ref(false);
const confermaEliminaAperta = ref(false);
const eliminazioneInCorso = ref(false);
const confermaApprovazioneAperta = ref(false);

const portaleSpento = computed(() => props.portale?.acceso === false);
// La voce del menu: «Approva e pubblica» promette la pubblicazione, che a portale spento non c'è.
const voceApprovazione = computed(() =>
    props.segnalazione.is_approved ? 'Togli approvazione' : portaleSpento.value ? 'Approva' : 'Approva e pubblica',
);

const urlScheda = computed(() => route(generateRoute('segnalazioni.show'), { id: props.segnalazione.id }));
const urlModifica = computed(() => route(generateRoute('segnalazioni.edit'), { id: props.segnalazione.id }));

const puoModificare = computed(() =>
    hasPermission([Permission.EDIT_SEGNALAZIONI, Permission.EDIT_OWN_SEGNALAZIONI]),
);
const puoBloccare = computed(() => hasPermission([Permission.EDIT_SEGNALAZIONI]));
const puoApprovare = computed(() => hasPermission([Permission.APPROVE_SEGNALAZIONI]));
const puoEliminare = computed(() => hasPermission([Permission.DELETE_SEGNALAZIONI]));

const dataCalendario = computed(() =>
    giornoEMeseCalendarioSegnalazione(props.segnalazione.data_riferimento, props.segnalazione.creata_il),
);
const estratto = computed(() => estrattoSegnalazione(props.segnalazione.description));
const condominio = computed(() => nomeCondominioSegnalazione(props.segnalazione));
const doveParola = computed(() => props.segnalazione.dove_parola || null);
const persone = computed(() => nomiPersoneCoinvolte(props.segnalazione));
const autore = computed(() => nomeAutoreSegnalazione(props.segnalazione));

const badgeStato = computed(() => {
    // I colori sono quelli comuni (`lib/cardElenco.ts`), gli stessi delle schede del portale; qui le parole dello studio.
    const mappa: Record<StatoValue, { etichetta: string; classi: string; pallino: string }> = {
        aperta: { etichetta: 'Aperta', ...TONI_STATO_DEL_LAVORO.aperta },
        'in lavorazione': { etichetta: 'In lavorazione', ...TONI_STATO_DEL_LAVORO.in_lavorazione },
        chiusa: { etichetta: 'Chiusa', ...TONI_STATO_DEL_LAVORO.chiusa },
    };

    return mappa[props.segnalazione.stato] ?? mappa.aperta;
});

const badgePriorita = computed(() => {
    const mappa: Record<PriorityValue, { etichetta: string; classi: string }> = {
        urgente: { etichetta: 'Urgente', classi: TONI_PRIORITA_DEL_LAVORO.urgente },
        alta: { etichetta: 'Alta', classi: TONI_PRIORITA_DEL_LAVORO.alta },
        media: { etichetta: 'Media', classi: TONI_PRIORITA_DEL_LAVORO.media },
        bassa: { etichetta: 'Bassa', classi: TONI_PRIORITA_DEL_LAVORO.bassa },
    };

    return mappa[props.segnalazione.priority] ?? mappa.media;
});

const commenti = computed(() => props.segnalazione.contatori?.commenti ?? 0);
const allegati = computed(() => props.segnalazione.contatori?.allegati ?? 0);
const inAttesa = computed(() => props.segnalazione.contatori?.in_attesa ?? 0);
const haMetriche = computed(() => commenti.value > 0 || allegati.value > 0 || inAttesa.value > 0);

const PROPS_MUTAZIONE = ['segnalazioni', 'meta', 'stats', 'conteggi_stato', 'flash', 'inbox_count'];
const TAG_CACHE_ELENCO = ['segnalazioni-elenco'];

// La riga cambia subito (`rigaSubito`), come fa il server: approvata vuol dire pubblicata. Esce dalla linguetta «Da approvare»
// se ora è approvata, e il numero della linguetta cambia con lei; gli altri numeri arrivano con la risposta.
const linguettaDellApprovazione = (riga: Segnalazione): string | null =>
    !riga.is_approved ? 'da_approvare' : riga.is_published ? null : 'bozze';

// A portale spento «Approva» chiede prima, con la riga del server; «Togli approvazione» e il portale acceso vanno subito, come prima.
function clicApprovazione(): void {
    if (portaleSpento.value && !props.segnalazione.is_approved) {
        confermaApprovazioneAperta.value = true;
        return;
    }

    alternaApprovazione();
}

function alternaApprovazione(): void {
    confermaApprovazioneAperta.value = false;
    router.put(
        route(generateRoute('segnalazioni.toggle-approval'), { id: props.segnalazione.id }),
        {},
        {
            ...rigaSubito<Segnalazione>({
                prop: 'segnalazioni',
                id: props.segnalazione.id,
                cambia: (riga) => ({ is_approved: !riga.is_approved, is_published: !riga.is_approved && !portaleSpento.value }),
                esce: (dopo, pagina) => fuoriDallaVisibilita(dopo, (pagina.filters as { visibility?: unknown } | undefined)?.visibility),
                altro: (prima, dopo, pagina) => ({
                    conteggi_stato: spostaNelConteggio(pagina.conteggi_stato, linguettaDellApprovazione(prima), linguettaDellApprovazione(dopo)),
                }),
            }),
            only: PROPS_MUTAZIONE,
            invalidateCacheTags: TAG_CACHE_ELENCO,
        },
    );
}

function alternaBlocco(): void {
    router.post(
        route(generateRoute('segnalazioni.toggleResolve'), { id: props.segnalazione.id }),
        {},
        {
            ...rigaSubito<Segnalazione>({ prop: 'segnalazioni', id: props.segnalazione.id, cambia: (riga) => ({ is_locked: !riga.is_locked }) }),
            only: PROPS_MUTAZIONE,
            invalidateCacheTags: TAG_CACHE_ELENCO,
        },
    );
}

function eliminaSegnalazione(): void {
    if (eliminazioneInCorso.value) {
        return;
    }

    eliminazioneInCorso.value = true;
    router.delete(route(generateRoute('segnalazioni.destroy'), { id: String(props.segnalazione.id) }), {
        only: PROPS_MUTAZIONE,
        preserveState: true,
        preserveScroll: true,
        showProgress: false,
        invalidateCacheTags: TAG_CACHE_ELENCO,
        onFinish: () => {
            eliminazioneInCorso.value = false;
            confermaEliminaAperta.value = false;
        },
    });
}
</script>

<template>
    <article
        :data-segnalazione-card="segnalazione.id"
        class="rounded-xl border bg-card shadow-2xs transition-colors"
        :class="scelto ? 'border-foreground/40' : 'border-border hover:border-border/80'"
    >
        <!-- DESKTOP (md+) -->
        <div class="hidden md:block">
            <div class="flex items-center gap-4 rounded-t-xl px-5 py-3.5 transition-colors hover:bg-muted/35">
                <CasellaScelta
                    v-if="sceglibile"
                    :scelto="Boolean(scelto)"
                    :etichetta="segnalazione.subject"
                    @scegli="emit('scegli', segnalazione)"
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
                            {{ segnalazione.subject }}
                        </Link>
                        <BadgeElenco
                            v-if="segnalazione.is_featured"
                            data-in-evidenza
                            :class="TONO_IN_EVIDENZA"
                        >
                            <Star class="size-3 shrink-0 fill-current text-amber-500 dark:text-amber-400" aria-hidden="true" />
                            <span>In evidenza</span>
                        </BadgeElenco>
                    </div>
                    <p v-if="estratto" class="mt-0.5 line-clamp-1 text-[13px] text-muted-foreground">
                        {{ estratto }}
                    </p>
                </div>

                <!-- Badge stato lavorazione + eventuali moderazione/privata/bloccata + priorità -->
                <div class="flex shrink-0 flex-nowrap items-center gap-1.5">
                    <BadgeElenco
                        data-badge-stato
                        :class="badgeStato.classi"
                    >
                        <span class="size-1.5 shrink-0 rounded-full" :class="badgeStato.pallino" aria-hidden="true" />
                        <span>{{ badgeStato.etichetta }}</span>
                    </BadgeElenco>

                    <BadgeElenco
                        v-if="!segnalazione.is_approved"
                        data-badge-moderazione
                        class="border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-800/70 dark:bg-amber-950/35 dark:text-amber-300"
                    >
                        <span class="size-1.5 shrink-0 rounded-full bg-amber-500" aria-hidden="true" />
                        <span>Da approvare</span>
                    </BadgeElenco>
                    <BadgeElenco
                        v-else-if="!segnalazione.is_published"
                        data-badge-moderazione
                        tono="grigio"
                    >
                        Bozza
                    </BadgeElenco>

                    <Tooltip v-if="segnalazione.is_private">
                        <TooltipTrigger as-child>
                            <BadgeElenco
                                data-badge-privata
                                tabindex="0"
                                tono="neutro" class="cursor-help"
                            >
                                <Lock class="size-3 shrink-0" aria-hidden="true" />
                                <span>Privata</span>
                            </BadgeElenco>
                        </TooltipTrigger>
                        <TooltipContent>Visibile solo all’autore e allo studio</TooltipContent>
                    </Tooltip>

                    <Tooltip v-if="segnalazione.is_locked">
                        <TooltipTrigger as-child>
                            <BadgeElenco
                                data-badge-bloccata
                                tabindex="0"
                                tono="neutro" class="cursor-help"
                            >
                                <Lock class="size-3 shrink-0" aria-hidden="true" />
                                <span>Bloccata</span>
                            </BadgeElenco>
                        </TooltipTrigger>
                        <TooltipContent>Segnalazione bloccata</TooltipContent>
                    </Tooltip>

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
                                <Link :href="urlModifica" prefetch preserve-state class="flex items-center gap-2">
                                    <FilePenLine class="size-3.5 shrink-0" />
                                    <span>Modifica segnalazione</span>
                                </Link>
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                v-if="puoApprovare"
                                data-azione-menu="approvazione"
                                class="flex cursor-pointer items-center gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium [&>svg]:size-3.5"
                                @click="clicApprovazione"
                            >
                                <ShieldCheck class="size-3.5 shrink-0" />
                                <span>{{ voceApprovazione }}</span>
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                v-if="puoBloccare"
                                data-azione-menu="blocco"
                                class="flex cursor-pointer items-center gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium [&>svg]:size-3.5"
                                @click="alternaBlocco"
                            >
                                <LockOpen v-if="segnalazione.is_locked" class="size-3.5 shrink-0" />
                                <Lock v-else class="size-3.5 shrink-0" />
                                <span>{{ segnalazione.is_locked ? 'Sblocca segnalazione' : 'Blocca segnalazione' }}</span>
                            </DropdownMenuItem>
                            <template v-if="puoEliminare">
                                <DropdownMenuSeparator class="my-1" />
                                <DropdownMenuItem
                                    data-azione-menu="elimina"
                                    class="flex cursor-pointer items-center gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium text-destructive focus:text-destructive [&>svg]:size-3.5"
                                    @click="confermaEliminaAperta = true"
                                >
                                    <Trash2 class="size-3.5 shrink-0" />
                                    <span>Elimina</span>
                                </DropdownMenuItem>
                            </template>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>
            </div>

            <!-- Fascia piede a tutta larghezza -->
            <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1.5 rounded-b-xl border-t border-border/60 bg-slate-50/70 px-5 py-2 text-xs text-muted-foreground dark:bg-zinc-900/50">
                <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                    <BadgeElenco
                        v-if="condominio"
                        tono="bianco"
                    >
                        <span class="max-w-[195px] truncate">{{ condominio }}</span>
                    </BadgeElenco>

                    <!-- «Dove» (Coda 1179): la parte del palazzo scelta da chi l'ha mandata, subito dopo il condominio; senza «Dove» non c'è niente -->
                    <span v-if="doveParola" data-dove class="inline-flex min-w-0 items-center gap-1">
                        <MapPin class="size-3 shrink-0" aria-hidden="true" />
                        <!-- Decisione 1608: un testo lungo di «Altro» si taglia come il badge del condominio, intero passandoci sopra -->
                        <span data-dove-testo class="max-w-[220px] truncate" :title="doveParola">{{ doveParola }}</span>
                    </span>
                    <span v-if="doveParola && persone.length > 0" data-dopo-dove aria-hidden="true">·</span>

                    <button
                        v-if="persone.length > 0"
                        type="button"
                        data-apri-persone
                        class="cursor-pointer font-medium text-foreground/85 underline decoration-dotted underline-offset-2 hover:text-foreground"
                        @click="emit('persone', segnalazione)"
                    >
                        {{ persone.length }} {{ persone.length === 1 ? 'residente coinvolto' : 'residenti coinvolti' }}
                    </button>

                    <template v-if="autore">
                        <span aria-hidden="true">·</span>
                        <span>Inviata da <strong class="font-medium text-foreground/90">{{ autore }}</strong></span>
                    </template>

                    <span aria-hidden="true">·</span>
                    <span v-if="segnalazione.assegnata_a" class="inline-flex items-center gap-1">
                        <span>Seguita da <strong class="font-medium text-foreground/90">{{ segnalazione.assegnata_a.name }}</strong></span>
                        <Tooltip v-if="segnalazione.assegnata_a.attivo === false">
                            <TooltipTrigger as-child>
                                <span
                                    data-assegnatario-non-attivo
                                    tabindex="0"
                                    aria-label="Collaboratore non più attivo sulle segnalazioni"
                                    class="inline-flex cursor-help items-center text-amber-700 dark:text-amber-400"
                                >
                                    <UserX class="size-3.5 shrink-0" aria-hidden="true" />
                                </span>
                            </TooltipTrigger>
                            <TooltipContent>Collaboratore non più attivo sulle segnalazioni</TooltipContent>
                        </Tooltip>
                    </span>
                    <span v-else>Non assegnata</span>
                </div>

                <div class="flex flex-wrap items-center gap-x-3.5 gap-y-1 tabular-nums">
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
                        class="inline-flex items-center gap-1 font-semibold text-amber-700 dark:text-amber-400"
                    >
                        <Clock class="size-3.5 shrink-0" aria-hidden="true" />
                        <span><strong>{{ inAttesa }}</strong> da moderare</span>
                    </span>
                    <span v-if="!haMetriche" class="text-muted-foreground">
                        Nessun commento o allegato
                    </span>
                </div>
            </div>
        </div>

        <!-- MOBILE (< md): card essenziale con cassetto Dettagli a scomparsa -->
        <div class="md:hidden">
            <div :class="cassettoMobileAperto ? 'rounded-t-xl' : 'rounded-xl'" class="px-3.5 py-3">
                <div class="flex items-start gap-2.5">
                    <div v-if="sceglibile" class="pt-2.5">
                        <CasellaScelta :scelto="Boolean(scelto)" :etichetta="segnalazione.subject" @scegli="emit('scegli', segnalazione)" />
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
                                {{ segnalazione.subject }}
                            </Link>
                            <BadgeElenco
                                v-if="segnalazione.is_featured"
                                data-in-evidenza
                                :class="TONO_IN_EVIDENZA"
                            >
                                <Star class="size-3 shrink-0 fill-current text-amber-500 dark:text-amber-400" aria-hidden="true" />
                                <span>In evidenza</span>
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
                                    <Link :href="urlModifica" prefetch preserve-state class="flex items-center gap-2">
                                        <FilePenLine class="size-3.5 shrink-0" />
                                        <span>Modifica segnalazione</span>
                                    </Link>
                                </DropdownMenuItem>
                                <DropdownMenuItem
                                    v-if="puoApprovare"
                                    class="flex cursor-pointer items-center gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium [&>svg]:size-3.5"
                                    @click="clicApprovazione"
                                >
                                    <ShieldCheck class="size-3.5 shrink-0" />
                                    <span>{{ voceApprovazione }}</span>
                                </DropdownMenuItem>
                                <DropdownMenuItem
                                    v-if="puoBloccare"
                                    class="flex cursor-pointer items-center gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium [&>svg]:size-3.5"
                                    @click="alternaBlocco"
                                >
                                    <LockOpen v-if="segnalazione.is_locked" class="size-3.5 shrink-0" />
                                    <Lock v-else class="size-3.5 shrink-0" />
                                    <span>{{ segnalazione.is_locked ? 'Sblocca segnalazione' : 'Blocca segnalazione' }}</span>
                                </DropdownMenuItem>
                                <template v-if="puoEliminare">
                                    <DropdownMenuSeparator class="my-1" />
                                    <DropdownMenuItem
                                        class="flex cursor-pointer items-center gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium text-destructive focus:text-destructive [&>svg]:size-3.5"
                                        @click="confermaEliminaAperta = true"
                                    >
                                        <Trash2 class="size-3.5 shrink-0" />
                                        <span>Elimina</span>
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
                            :class="badgeStato.classi"
                        >
                            <span class="size-1.5 shrink-0 rounded-full" :class="badgeStato.pallino" aria-hidden="true" />
                            <span>{{ badgeStato.etichetta }}</span>
                        </BadgeElenco>
                        <BadgeElenco
                            v-if="!segnalazione.is_approved"
                            class="border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-800/70 dark:bg-amber-950/35 dark:text-amber-300"
                        >
                            <span class="size-1.5 shrink-0 rounded-full bg-amber-500" aria-hidden="true" />
                            <span>Da approvare</span>
                        </BadgeElenco>
                        <BadgeElenco
                            v-else-if="!segnalazione.is_published"
                            tono="grigio"
                        >
                            Bozza
                        </BadgeElenco>
                        <BadgeElenco
                            v-if="segnalazione.is_private"
                            tono="neutro"
                        >
                            <Lock class="size-3 shrink-0" aria-hidden="true" />
                            <span>Privata</span>
                        </BadgeElenco>
                        <BadgeElenco
                            v-if="segnalazione.is_locked"
                            tono="neutro"
                        >
                            <Lock class="size-3 shrink-0" aria-hidden="true" />
                            <span>Bloccata</span>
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
                class="space-y-2.5 rounded-b-xl border-t border-border/60 bg-slate-50/70 px-3.5 py-3 text-xs text-muted-foreground dark:bg-zinc-900/50"
            >
                <dl class="space-y-1.5">
                    <div v-if="condominio" class="flex items-center justify-between gap-3">
                        <dt class="shrink-0 text-muted-foreground">Condominio</dt>
                        <dd class="min-w-0 text-right">
                            <BadgeElenco tono="bianco">
                                <span class="max-w-[175px] truncate">{{ condominio }}</span>
                            </BadgeElenco>
                        </dd>
                    </div>

                    <div v-if="doveParola" data-dove-mobile class="flex items-center justify-between gap-3">
                        <dt class="shrink-0 text-muted-foreground">Dove</dt>
                        <dd class="truncate font-medium text-foreground/85" :title="doveParola">{{ doveParola }}</dd>
                    </div>

                    <div v-if="persone.length > 0" class="flex items-center justify-between gap-3">
                        <dt class="shrink-0 text-muted-foreground">Persone coinvolte</dt>
                        <dd class="truncate font-medium text-foreground/85">
                            <button
                                type="button"
                                class="cursor-pointer underline decoration-dotted underline-offset-2"
                                @click="emit('persone', segnalazione)"
                            >
                                {{ persone.length }} {{ persone.length === 1 ? 'residente coinvolto' : 'residenti coinvolti' }}
                            </button>
                        </dd>
                    </div>

                    <div v-if="autore" class="flex items-center justify-between gap-3">
                        <dt class="shrink-0 text-muted-foreground">Inviata da</dt>
                        <dd class="truncate font-medium text-foreground/85">{{ autore }}</dd>
                    </div>

                    <div class="flex items-center justify-between gap-3">
                        <dt class="shrink-0 text-muted-foreground">Seguita da</dt>
                        <dd class="truncate font-medium text-foreground/85">
                            <template v-if="segnalazione.assegnata_a">
                                {{ segnalazione.assegnata_a.name }}
                                <span
                                    v-if="segnalazione.assegnata_a.attivo === false"
                                    class="text-amber-700 dark:text-amber-400"
                                >
                                    (non attivo)
                                </span>
                            </template>
                            <template v-else>Non assegnata</template>
                        </dd>
                    </div>
                </dl>

                <div class="border-t border-border/60 pt-2.5">
                    <div v-if="haMetriche" class="grid grid-cols-2 gap-x-3 gap-y-2 tabular-nums">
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
                            class="flex items-center gap-1.5 font-semibold text-amber-700 dark:text-amber-400"
                        >
                            <Clock class="size-3.5 shrink-0" aria-hidden="true" />
                            <span><strong>{{ inAttesa }}</strong> da moderare</span>
                        </div>
                    </div>
                    <p v-else class="text-xs text-muted-foreground">
                        Nessun commento o allegato
                    </p>
                </div>
            </div>
        </div>

        <ConfirmDialog
            v-model:modelValue="confermaEliminaAperta"
            :title="`Eliminare «${segnalazione.subject}»?`"
            :description="trans('segnalazioni.dialogs.delete_ticket_description')"
            confirm-text="Elimina"
            variant="destructive"
            :loading="eliminazioneInCorso"
            @confirm="eliminaSegnalazione"
        />

        <ConfirmDialog
            v-model:modelValue="confermaApprovazioneAperta"
            :title="`Approvare «${segnalazione.subject}»?`"
            :description="portale?.riga ?? ''"
            confirm-text="Approva"
            cancel-text="Annulla"
            @confirm="alternaApprovazione"
        />
    </article>
</template>
