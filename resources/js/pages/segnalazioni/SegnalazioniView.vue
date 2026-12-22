<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, reactive, ref } from 'vue';
import { Head, Link, router, usePage, useRemember } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import {
    BookOpen,
    CalendarPlus,
    Check,
    ChevronDown,
    ChevronLeft,
    ChevronUp,
    ClipboardList,
    Clock,
    Files,
    Globe,
    Lock,
    LockOpen,
    MapPin,
    MessageSquare,
    MoreHorizontal,
    Settings2,
    Upload,
} from 'lucide-vue-next';
import BadgeElenco from '@/components/BadgeElenco.vue';
import AllegatiRiquadro from '@/components/allegati/AllegatiRiquadro.vue';
import PulsanteDaPortareInAssemblea from '@/components/assemblee/PulsanteDaPortareInAssemblea.vue';
import { TESTO_DEL_VERBALE } from '@/components/assemblee/verbale/stili';
import ListaCommenti from '@/components/commenti/ListaCommenti.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import type { StatoDelPortale } from '@/components/portale/RigaDelPortaleSpento.vue';
import StoriaDellaScheda from '@/components/registroModifiche/StoriaDellaScheda.vue';
import AssegnazioneSegnalazione from '@/components/segnalazioni/AssegnazioneSegnalazione.vue';
import GuidaDellaSchedaSegnalazione from '@/components/segnalazioni/GuidaDellaSchedaSegnalazione.vue';
import ParametroVeloce from '@/components/segnalazioni/ParametroVeloce.vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { usePermission } from '@/composables/permissions';
import { Permission } from '@/enums/Permission';
import AppLayout from '@/layouts/AppLayout.vue';
import { colorePubblicazione, etichettaPrivacy, etichettaStatoPubblicazione, statoPubblicazione } from '@/lib/pubblicazione';
import { priorityConstants, statoConstants } from '@/lib/segnalazioni/constants';
import {
    argomentiConfermaRendiPubblica,
    chiaveAutorePerdeLaScheda,
    chiaveConfermaRendiPubblica,
    offreRendiPubblica,
} from '@/lib/segnalazioni/privacy';
import { contieneHtmlFormattato, sanificaHtmlTesto, testoPuroDaHtml } from '@/lib/testoFormattato';
import type { BreadcrumbItem } from '@/types';
import type { AllegatiConfig, AllegatoItem } from '@/types/allegati';
import type { Segnalazione } from '@/types/segnalazioni';

const props = defineProps<{
    segnalazione: Segnalazione | any;
    assegnazione?: {
        puo_assegnare: boolean;
        io: number;
        assegnabili: Array<{ id: number; name: string }>;
    } | any;
    commenti_config: {
        can_comment: boolean;
        can_create: boolean;
        can_moderate: boolean;
        can_publish: boolean;
        commenti_moderati?: boolean;
        puo_impostare?: boolean;
        puo_impostare_moderazione?: boolean;
    };
    allegati?: AllegatoItem[];
    allegati_config?: AllegatiConfig;
    /** Coda 671: chi può cambiare lo stato e la priorità dalla scheda, con lo stesso permesso di «Modifica» (lo calcola il server). */
    puo_modificare?: boolean;
    /** Coda 304: se con «Rendi pubblica» l'autore non la vedrà più dal portale (lo calcola il server). */
    rendi_pubblica?: {
        autore_perde_la_scheda: boolean;
    };
    /** Decisione 1555 (1): col portale dei condòmini spento «Approva» non pubblica, e la finestra lo dice prima, come sulla card. */
    portale?: StatoDelPortale | null;
}>();

const { hasPermission, generateRoute } = usePermission();
const page = usePage();
const currentUserId = computed(() => (page.props.auth as any).user.id);

const guidaAperta = ref(false);
const statoSchede = useRemember(
    reactive<{ scheda: 'commenti' | 'allegati'; mobile: 'scheda' | 'commenti' | 'allegati' }>({
        scheda: 'commenti',
        mobile: 'scheda',
    }),
    `segnalazione:${props.segnalazione.id}:schede`,
) as { scheda: 'commenti' | 'allegati'; mobile: 'scheda' | 'commenti' | 'allegati' };

const schedaAttiva = computed<'commenti' | 'allegati'>({
    get: () => statoSchede.scheda,
    set: (valore) => {
        statoSchede.scheda = valore;
    },
});
const sezioneMobile = computed<'scheda' | 'commenti' | 'allegati'>({
    get: () => statoSchede.mobile,
    set: (valore) => {
        statoSchede.mobile = valore;
    },
});

const RICARICA_SCHEDE = {
    commenti: ['segnalazione', 'commenti_config'],
    allegati: ['allegati', 'allegati_config'],
} as const;

function ricaricaScheda(quale: 'commenti' | 'allegati') {
    router.reload({
        only: [...RICARICA_SCHEDE[quale]],
        showProgress: false,
    });
}

function apriScheda(quale: 'commenti' | 'allegati') {
    if (schedaAttiva.value === quale) {
        return;
    }
    schedaAttiva.value = quale;
    ricaricaScheda(quale);
}

function apriSezioneMobile(quale: 'scheda' | 'commenti' | 'allegati') {
    if (sezioneMobile.value === quale) {
        return;
    }
    sezioneMobile.value = quale;
    if (quale !== 'scheda') {
        schedaAttiva.value = quale;
        ricaricaScheda(quale);
    }
}

const pulsanteAssembleaRef = ref<InstanceType<typeof PulsanteDaPortareInAssemblea> | null>(null);
const listaCommentiRef = ref<InstanceType<typeof ListaCommenti> | null>(null);
const allegatiRef = ref<InstanceType<typeof AllegatiRiquadro> | null>(null);

/** Maiuscola solo a inizio frase per le etichette tradotte (lascia intatte le chiavi nei test). */
function fraseSemplice(testo: string): string {
    if (!testo || testo.includes('.')) {
        return testo;
    }
    return testo.charAt(0).toUpperCase() + testo.slice(1).toLowerCase();
}

function inMinuscolo(testo: string): string {
    if (!testo || testo.includes('.')) {
        return testo;
    }
    return testo.toLowerCase();
}

const hashIniziale = typeof window !== 'undefined' ? window.location.hash : '';
if (hashIniziale === '#commenti') {
    schedaAttiva.value = 'commenti';
    sezioneMobile.value = 'commenti';
} else if (hashIniziale === '#allegati') {
    schedaAttiva.value = 'allegati';
    sezioneMobile.value = 'allegati';
}

const nomeMittente = computed(
    () =>
        props.segnalazione.created_by?.anagrafica?.nome ||
        props.segnalazione.created_by?.user?.name ||
        trans('segnalazioni.details.admin_sender'),
);

const nomeCondominio = computed(
    () => props.segnalazione.condominio?.full?.nome || props.segnalazione.condominio?.nome || '',
);

const condominioId = computed<number | null>(() => {
    const c = props.segnalazione.condominio;
    const raw = c?.full?.id ?? c?.option?.value ?? c?.id ?? null;
    return raw !== null && raw !== undefined ? Number(raw) : null;
});

const doveParola = computed(() => props.segnalazione.dove_parola || null);
const dataCreazione = computed(() => props.segnalazione.creata_il || props.segnalazione.created_at || '');

const descrizioneFormattata = computed(() => contieneHtmlFormattato(props.segnalazione.description));
const descrizioneHtmlSicura = computed(() =>
    descrizioneFormattata.value ? sanificaHtmlTesto(props.segnalazione.description) : '',
);
const paragrafiDescrizione = computed(() =>
    String(props.segnalazione.description ?? '')
        .split(/\n{2,}/)
        .filter((p) => p.trim().length > 0),
);

const espanso = ref(false);
const testoLungo = computed(() => testoPuroDaHtml(props.segnalazione.description).length > 280);

// Coda 306: lo stato di pubblicazione e la privacy sono due indicazioni distinte.
const statoPubblicazioneCorrente = computed(() =>
    statoPubblicazione(props.segnalazione.is_published, props.segnalazione.is_approved),
);
const etichettaPrivata = computed(() => etichettaPrivacy('segnalazioni', props.segnalazione.is_private));

// Coda 671 (decisioni 466 (2) e 487): lo stato lavorazione e la priorità si cambiano dalla card dei parametri e si salvano subito,
// con una visita parziale. «Chiusa» chiede prima conferma.
const confermaChiusura = ref(false);
const invioParametro = ref(false);
const erroreParametro = ref<{ campo: 'stato' | 'priority'; testo: string } | null>(null);

function inviaParametro(campo: 'stato' | 'priority', valore: string) {
    erroreParametro.value = null;
    router.patch(
        route(generateRoute('segnalazioni.parametro'), { segnalazione: props.segnalazione.id }),
        { [campo]: valore },
        {
            only: ['segnalazione', 'puo_modificare', 'inbox_count'],
            preserveState: true,
            preserveScroll: true,
            onStart: () => {
                invioParametro.value = true;
            },
            onError: (errori: Record<string, string>) => {
                erroreParametro.value = { campo, testo: errori[campo] ?? Object.values(errori)[0] ?? '' };
            },
            onFinish: () => {
                invioParametro.value = false;
                confermaChiusura.value = false;
            },
        },
    );
}

function scegliParametro(campo: 'stato' | 'priority', valore: string) {
    if (props.segnalazione[campo] === valore) {
        return;
    }
    if (campo === 'stato' && valore === 'chiusa') {
        confermaChiusura.value = true;
        return;
    }
    inviaParametro(campo, valore);
}

// Coda 591 (giro 2): «Approva» chiama lo stesso comando dello scudo dell'elenco con `is_approved: true`.
const mostraApprova = computed(
    () => !props.segnalazione.is_approved && hasPermission([Permission.APPROVE_SEGNALAZIONI]),
);

// Decisione 1555 (1): a portale spento «Approva» chiede prima, con la riga del server e la finestra della card; acceso va subito, come prima.
const confermaApprovazione = ref(false);
const clicApprova = () => {
    if (props.portale?.acceso === false) {
        confermaApprovazione.value = true;
        return;
    }

    approva();
};

const approva = () => {
    confermaApprovazione.value = false;
    router.put(
        route(generateRoute('segnalazioni.toggle-approval'), { id: props.segnalazione.id }),
        { is_approved: true },
        {
            only: ['segnalazione', 'commenti_config', 'allegati', 'allegati_config', 'rendi_pubblica', 'inbox_count', 'flash'],
            preserveState: true,
            preserveScroll: true,
        },
    );
};

// Coda 304: «Rendi pubblica» con conferma.
const mostraRendiPubblica = computed(() =>
    offreRendiPubblica(props.segnalazione, hasPermission([Permission.APPROVE_SEGNALAZIONI])),
);
const confermaRendiPubblica = ref(false);
const invioRendiPubblica = ref(false);

const descrizioneRendiPubblica = computed(() => {
    const argomenti = argomentiConfermaRendiPubblica(props.segnalazione, {
        condominio: trans('segnalazioni.label.building'),
        autore: trans('segnalazioni.details.admin_sender'),
    });
    const frasi = [trans(chiaveConfermaRendiPubblica(props.segnalazione), argomenti)];
    const autoreFuori = chiaveAutorePerdeLaScheda(props.rendi_pubblica?.autore_perde_la_scheda);

    if (autoreFuori) {
        frasi.push(trans(autoreFuori, argomenti));
    }

    return frasi.join(' ');
});

const rendiPubblica = () => {
    router.put(
        route(generateRoute('segnalazioni.rendi-pubblica'), { segnalazione: props.segnalazione.id }),
        {},
        {
            only: ['segnalazione', 'commenti_config', 'allegati', 'allegati_config', 'rendi_pubblica', 'inbox_count', 'flash'],
            preserveState: true,
            preserveScroll: true,
            showProgress: false,
            onStart: () => {
                invioRendiPubblica.value = true;
            },
            onFinish: () => {
                invioRendiPubblica.value = false;
                confermaRendiPubblica.value = false;
            },
        },
    );
};

const puoBloccare = computed(() => hasPermission([Permission.EDIT_SEGNALAZIONI]));
const puoGestireAssemblee = computed(
    () => Boolean(condominioId.value) && hasPermission([Permission.MANAGE_ASSEMBLEE]),
);
const puoImpostareCommenti = computed(
    () => Boolean(props.commenti_config.puo_impostare ?? props.commenti_config.can_moderate),
);
const puoImpostareAllegati = computed(() => Boolean(props.allegati_config?.puo_impostare));
const puoCaricareAllegati = computed(
    () => Boolean(props.allegati_config?.puo_caricare) && (props.allegati_config?.rimasti ?? 0) > 0,
);
const mostraMenuAzioniDesktop = computed(() => puoBloccare.value || mostraRendiPubblica.value);
const mostraMenuAzioniMobile = computed(
    () => puoGestireAssemblee.value || puoBloccare.value || mostraRendiPubblica.value,
);

function apriImpostazioniScheda(quale: 'commenti' | 'allegati') {
    if (quale === 'commenti') {
        listaCommentiRef.value?.apriImpostazioni();
    } else {
        allegatiRef.value?.apriImpostazioni();
    }
}

function toggleCaricaAllegati() {
    allegatiRef.value?.apriSelettoreFile();
}

function toggleBlocco() {
    router.post(
        route(generateRoute('segnalazioni.toggleResolve'), { id: props.segnalazione.id }),
        {},
        {
            only: ['segnalazione', 'flash', 'inbox_count'],
            preserveState: true,
            preserveScroll: true,
            showProgress: false,
        },
    );
}

// Contatori per tabs desktop, barra mobile e riepilogo moderazione
const commentiInAttesa = computed(() =>
    props.commenti_config.can_moderate ? (props.segnalazione.commentiInAttesa?.length ?? 0) : 0,
);
const totaleCommenti = computed(
    () => (props.segnalazione.commenti?.length ?? 0) + (props.segnalazione.commentiInAttesa?.length ?? 0),
);
const allegatiElenco = computed(() => props.allegati ?? []);
const totaleAllegati = computed(() =>
    Math.max(props.allegati_config?.totale ?? allegatiElenco.value.length, allegatiElenco.value.length),
);
const massimoAllegati = computed(() => props.allegati_config?.massimo ?? 5);
const allegatiInAttesa = computed(
    () => allegatiElenco.value.filter((a) => a.stato === 'in_attesa' && a.puo_approvare).length,
);
const totaleDaModerare = computed(() => commentiInAttesa.value + allegatiInAttesa.value);

// Niente breadcrumb duplicati sopra la barra della pagina (come nella Bacheca dello studio).
const breadcrumbs: BreadcrumbItem[] = [];
</script>

<template>
    <Head :title="props.segnalazione.subject || trans('segnalazioni.header.view_ticket_head')" />

    <AppLayout :breadcrumbs="breadcrumbs" sfondo="grigio">
        <div class="min-h-full">
        <div class="mx-auto w-full max-w-7xl space-y-5 px-4 pt-4 pb-24 sm:px-6 md:py-6">
            <!-- Barra superiore desktop (1280 px): navigazione a sinistra, pulsanti uniformi h-[30px] a destra -->
            <div class="hidden items-center justify-between gap-3 md:flex">
                <div class="flex items-center gap-2 text-xs text-muted-foreground">
                    <Link
                        :href="route(generateRoute('segnalazioni.index'))"
                        prefetch
                        data-azione="torna-elenco"
                        class="inline-flex h-[30px] items-center gap-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-2.5 text-xs font-medium text-foreground transition-colors hover:bg-muted/60"
                    >
                        <ChevronLeft class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>{{ trans('segnalazioni.breadcrumbs.list') }}</span>
                    </Link>
                </div>

                <div class="flex flex-wrap items-center gap-2 [&_button:not([data-azione='guida'])]:h-[30px] [&_button:not([data-azione='guida'])]:rounded-lg [&_button:not([data-azione='guida'])]:border-neutral-300 [&_button:not([data-azione='guida'])]:dark:border-neutral-700 [&_button:not([data-azione='guida'])]:dark:bg-neutral-800 [&_button:not([data-azione='guida'])]:dark:hover:bg-neutral-700 [&_button:not([data-azione='guida'])]:bg-card [&_button:not([data-azione='guida'])]:px-2.5 [&_button:not([data-azione='guida'])]:text-xs [&_button:not([data-azione='guida'])]:font-medium [&_button:not([data-azione='guida'])]:text-foreground [&_button:not([data-azione='guida'])]:shadow-none [&_button:not([data-azione='guida'])]:hover:bg-muted/60">
                    <PulsanteDaPortareInAssemblea
                        ref="pulsanteAssembleaRef"
                        v-if="condominioId"
                        :condominio-id="condominioId"
                        origine-tipo="segnalazione"
                        :origine-id="props.segnalazione.id"
                        forma="riga"
                    />

                    <StoriaDellaScheda tipo="segnalazione" :id="props.segnalazione.id" />

                    <DropdownMenu v-if="mostraMenuAzioniDesktop">
                        <DropdownMenuTrigger as-child>
                            <button
                                type="button"
                                data-azione="menu-azioni"
                                aria-label="Altre azioni"
                                title="Altre azioni"
                                class="inline-flex h-[30px] w-[30px] cursor-pointer items-center justify-center rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card !px-0 text-foreground transition-colors hover:bg-muted/60"
                            >
                                <MoreHorizontal class="size-4" aria-hidden="true" />
                            </button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end" class="w-56">
                            <DropdownMenuItem
                                v-if="puoBloccare"
                                data-azione="blocca-segnalazione"
                                class="cursor-pointer gap-2"
                                @select="toggleBlocco"
                            >
                                <LockOpen v-if="props.segnalazione.is_locked" class="size-3.5 text-emerald-600 dark:text-emerald-400" />
                                <Lock v-else class="size-3.5 text-amber-600 dark:text-amber-400" />
                                <span>
                                    {{
                                        props.segnalazione.is_locked
                                            ? trans('segnalazioni.actions.unlock_ticket')
                                            : trans('segnalazioni.actions.lock_ticket')
                                    }}
                                </span>
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                v-if="mostraRendiPubblica"
                                data-azione="menu-rendi-pubblica"
                                class="cursor-pointer gap-2"
                                @select="confermaRendiPubblica = true"
                            >
                                <Globe class="size-3.5 text-sky-600 dark:text-sky-400" />
                                <span>{{ trans('segnalazioni.privacy.make_public') }}</span>
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>

                    <button
                        type="button"
                        data-azione="guida"
                        class="inline-flex h-[30px] cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-2.5 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
                        @click="guidaAperta = true"
                    >
                        <BookOpen class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>Guida</span>
                    </button>
                </div>
            </div>

            <!-- Barra superiore mobile (< md): torna indietro + Storia e Guida, pulsanti da 30 px come sul computer (era una scritta grigia senza bordo) -->
            <div class="flex items-center justify-between gap-2 md:hidden">
                <Link
                    :href="route(generateRoute('segnalazioni.index'))"
                    prefetch
                    data-azione="torna-elenco-telefono"
                    class="inline-flex h-[30px] shrink-0 items-center gap-1.5 rounded-lg border border-neutral-300 bg-card px-2.5 text-xs font-medium text-foreground transition-colors hover:bg-muted/60 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700"
                >
                    <ChevronLeft class="size-3.5 shrink-0" aria-hidden="true" />
                    <span>{{ trans('segnalazioni.breadcrumbs.list') }}</span>
                </Link>
                <div class="flex items-center gap-1.5 [&_button[data-testid='pulsante-storia']]:h-[30px] [&_button[data-testid='pulsante-storia']]:rounded-lg [&_button[data-testid='pulsante-storia']]:border-neutral-300 [&_button[data-testid='pulsante-storia']]:dark:border-neutral-700 [&_button[data-testid='pulsante-storia']]:dark:bg-neutral-800 [&_button[data-testid='pulsante-storia']]:dark:hover:bg-neutral-700 [&_button[data-testid='pulsante-storia']]:bg-card [&_button[data-testid='pulsante-storia']]:px-2.5 [&_button[data-testid='pulsante-storia']]:text-xs [&_button[data-testid='pulsante-storia']]:font-medium [&_button[data-testid='pulsante-storia']]:text-foreground [&_button[data-testid='pulsante-storia']]:shadow-none [&_button[data-testid='pulsante-storia']]:hover:bg-muted/60">
                    <StoriaDellaScheda tipo="segnalazione" :id="props.segnalazione.id" />
                    <button
                        type="button"
                        data-azione="guida-mobile"
                        class="inline-flex h-[30px] cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-2.5 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
                        @click="guidaAperta = true"
                    >
                        <BookOpen class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>Guida</span>
                    </button>
                </div>
            </div>

            <!-- Banner ambra di approvazione (unico pulsante «Approva», senza duplicato in alto) -->
            <div
                v-if="mostraApprova"
                data-banner-approvazione
                class="flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-200 bg-amber-50/90 px-3.5 py-2.5 text-xs text-amber-900 dark:border-amber-800/70 dark:bg-amber-950/35 dark:text-amber-200"
                :class="sezioneMobile === 'scheda' ? 'flex' : 'hidden md:flex'"
            >
                <div class="flex items-center gap-2">
                    <Clock class="size-3.5 shrink-0 text-amber-600 dark:text-amber-400" aria-hidden="true" />
                    <span>
                        <strong>In attesa di approvazione.</strong>
                        La segnalazione è visibile solo allo studio finché non la approvi.
                    </span>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <button
                        v-if="mostraRendiPubblica"
                        type="button"
                        class="inline-flex h-[30px] cursor-pointer items-center gap-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-2.5 text-xs font-medium text-foreground transition-colors hover:bg-muted/60"
                        @click="confermaRendiPubblica = true"
                    >
                        <Globe class="size-3.5 text-sky-600 dark:text-sky-400" aria-hidden="true" />
                        <span>{{ trans('segnalazioni.privacy.make_public') }}</span>
                    </button>
                    <button
                        type="button"
                        data-azione="approva"
                        class="inline-flex h-[30px] cursor-pointer items-center gap-1.5 rounded-lg bg-neutral-950 px-3 text-xs font-medium text-white transition-colors hover:bg-neutral-800 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
                        @click="clicApprova"
                    >
                        <Check class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>{{ trans('segnalazioni.actions.approve') }}</span>
                    </button>
                </div>
            </div>

            <!-- Intestazione compatta mobile per le viste Commenti e Allegati -->
            <div v-if="sezioneMobile !== 'scheda'" class="flex items-center justify-between gap-2 md:hidden">
                <div class="min-w-0">
                    <p class="truncate text-xs text-muted-foreground">{{ props.segnalazione.subject }}</p>
                    <h2 class="mt-0.5 text-base font-semibold text-foreground tabular-nums">
                        {{
                            sezioneMobile === 'commenti'
                                ? `${trans('commenti.titolo')} (${totaleCommenti})`
                                : `${trans('allegati.title')} (${totaleAllegati}/${massimoAllegati})`
                        }}
                    </h2>
                </div>
                <div class="flex shrink-0 items-center gap-1.5">
                    <button
                        v-if="sezioneMobile === 'allegati' && puoCaricareAllegati"
                        type="button"
                        data-azione="carica-allegati-mobile"
                        class="inline-flex h-8 cursor-pointer items-center gap-1 rounded-lg bg-neutral-950 px-2.5 text-xs font-medium text-white transition-colors hover:bg-neutral-800 dark:bg-white dark:text-neutral-950"
                        @click="toggleCaricaAllegati"
                    >
                        <Upload class="size-3.5" aria-hidden="true" />
                        <span>Carica</span>
                    </button>
                    <button
                        v-if="(sezioneMobile === 'commenti' && puoImpostareCommenti) || (sezioneMobile === 'allegati' && puoImpostareAllegati)"
                        type="button"
                        data-azione="impostazioni-sezione-mobile"
                        :aria-label="sezioneMobile === 'commenti' ? trans('segnalazioni.settings.comments_title', 'Impostazioni commenti') : trans('allegati.settings.title')"
                        class="inline-flex h-8 w-8 shrink-0 cursor-pointer items-center justify-center rounded-lg border border-border bg-card text-foreground transition-colors hover:bg-muted/60"
                        @click="apriImpostazioniScheda(sezioneMobile)"
                    >
                        <Settings2 class="size-3.5" aria-hidden="true" />
                    </button>
                </div>
            </div>

            <!-- Due colonne indipendenti (nessuno spazio vuoto sulla destra, anche espandendo «Leggi tutto») -->
            <div class="grid grid-cols-1 items-start gap-4 md:grid-cols-[minmax(0,2fr)_minmax(0,310px)] md:gap-5">
                <!-- COLONNA SINISTRA: Titolo + Descrizione e subito sotto Tabs A2 (Commenti | Allegati) -->
                <div class="min-w-0 space-y-5">
                    <!-- Card 1: Titolo integrato + meta + pillole stato + descrizione -->
                    <section
                        data-card-descrizione
                        class="rounded-xl border border-border bg-card p-4 shadow-2xs md:p-5"
                        :class="sezioneMobile === 'scheda' ? 'block' : 'hidden md:block'"
                    >
                        <div class="mb-4 border-b border-border/70 pb-4">
                            <div class="flex items-start justify-between gap-3">
                                <div class="flex min-w-0 flex-1 flex-col gap-2 sm:flex-row sm:items-start sm:justify-between sm:gap-3">
                                    <div class="min-w-0 flex-1">
                                        <h1 class="text-lg leading-snug font-semibold tracking-tight text-foreground md:text-[19px]">
                                            {{ props.segnalazione.subject }}
                                        </h1>

                                        <!-- Mobile: testo inline pulito senza puntino orfano a fine riga -->
                                        <p class="mt-1.5 text-xs leading-relaxed text-muted-foreground md:hidden">
                                            Inviata da <span class="font-medium text-foreground">{{ nomeMittente }}</span> · <span class="tabular-nums">{{ dataCreazione }}</span><template v-if="doveParola"> · <span data-dove-mobile>{{ doveParola }}</span></template><template v-if="nomeCondominio"> · {{ nomeCondominio }}</template>
                                        </p>
                                        <!-- Desktop: riga con icona edificio discreta -->
                                        <div class="mt-1.5 hidden flex-wrap items-center gap-x-2 gap-y-1 text-[13px] leading-relaxed text-muted-foreground md:flex">
                                            <span>
                                                Inviata da
                                                <span class="font-medium text-foreground">{{ nomeMittente }}</span>
                                            </span>
                                            <span aria-hidden="true">·</span>
                                            <span class="tabular-nums">{{ dataCreazione }}</span>
                                            <!-- «Dove» (Coda 1179): la parte del palazzo scelta da chi l'ha mandata; senza «Dove» né la parola né il puntino -->
                                            <template v-if="doveParola">
                                                <span aria-hidden="true">·</span>
                                                <span data-dove class="inline-flex min-w-0 items-center gap-1">
                                                    <MapPin class="size-3.5 shrink-0" aria-hidden="true" />
                                                    <!-- Decisione 1608: un testo lungo di «Altro» si taglia, così il condominio resta sulla riga; intero passandoci sopra e in «Dettagli e visibilità» -->
                                                    <span data-dove-testo class="max-w-[15rem] truncate" :title="doveParola">{{ doveParola }}</span>
                                                </span>
                                            </template>
                                            <template v-if="nomeCondominio">
                                                <span aria-hidden="true">·</span>
                                                <BadgeElenco tono="bianco">{{ nomeCondominio }}</BadgeElenco>
                                            </template>
                                        </div>
                                    </div>

                                    <!-- Pillole morbide a destra del titolo (con titoli lunghi restano ancorate in alto a destra senza collisioni) -->
                                    <div
                                        v-if="props.segnalazione.is_locked || etichettaPrivata"
                                        class="flex shrink-0 flex-wrap items-center gap-1.5 sm:pt-0.5"
                                    >
                                        <!-- «Bloccata» solo quando lo è (decisioni 466 e 470) -->
                                        <BadgeElenco
                                            v-if="props.segnalazione.is_locked"
                                            data-bloccata
                                            class="border-amber-200/80 bg-amber-50/80 text-amber-800 dark:border-amber-800/60 dark:bg-amber-950/40 dark:text-amber-300"
                                        >
                                            <Lock class="size-3 shrink-0" aria-hidden="true" />
                                            <span>{{ trans('segnalazioni.details.locked') }}</span>
                                        </BadgeElenco>

                                        <BadgeElenco
                                            v-if="etichettaPrivata"
                                            class="border-border bg-muted/50 text-muted-foreground"
                                            :title="trans('segnalazioni.privacy.private_hint')"
                                        >
                                            <Lock class="size-3 shrink-0" aria-hidden="true" />
                                            <span>{{ trans(etichettaPrivata) }}</span>
                                        </BadgeElenco>
                                    </div>
                                </div>

                                <!-- Menu azioni mobile (accanto al titolo nella vista Scheda) -->
                                <DropdownMenu v-if="mostraMenuAzioniMobile">
                                    <DropdownMenuTrigger as-child>
                                        <button
                                            type="button"
                                            aria-label="Azioni segnalazione"
                                            class="inline-flex h-8 w-8 shrink-0 cursor-pointer items-center justify-center rounded-lg border border-border bg-card text-foreground shadow-2xs transition-colors hover:bg-muted/60 md:hidden"
                                        >
                                            <MoreHorizontal class="size-4" aria-hidden="true" />
                                        </button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end" class="w-56">
                                        <DropdownMenuItem
                                            v-if="puoGestireAssemblee"
                                            class="cursor-pointer gap-2"
                                            @select="pulsanteAssembleaRef?.apri()"
                                        >
                                            <CalendarPlus class="size-3.5" />
                                            <span>Da portare in assemblea</span>
                                        </DropdownMenuItem>
                                        <DropdownMenuItem
                                            v-if="puoBloccare"
                                            class="cursor-pointer gap-2"
                                            @select="toggleBlocco"
                                        >
                                            <LockOpen v-if="props.segnalazione.is_locked" class="size-3.5 text-emerald-600 dark:text-emerald-400" />
                                            <Lock v-else class="size-3.5 text-amber-600 dark:text-amber-400" />
                                            <span>
                                                {{
                                                    props.segnalazione.is_locked
                                                        ? trans('segnalazioni.actions.unlock_ticket')
                                                        : trans('segnalazioni.actions.lock_ticket')
                                                }}
                                            </span>
                                        </DropdownMenuItem>
                                        <DropdownMenuItem
                                            v-if="mostraRendiPubblica"
                                            class="cursor-pointer gap-2"
                                            @select="confermaRendiPubblica = true"
                                        >
                                            <Globe class="size-3.5 text-sky-600 dark:text-sky-400" />
                                            <span>{{ trans('segnalazioni.privacy.make_public') }}</span>
                                        </DropdownMenuItem>
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            </div>
                        </div>

                        <div
                            class="relative"
                            :class="testoLungo && !espanso ? 'max-h-[124px] overflow-hidden md:max-h-[176px]' : ''"
                        >
                            <div
                                v-if="descrizioneFormattata"
                                data-descrizione-formattata
                                :class="TESTO_DEL_VERBALE"
                                v-html="descrizioneHtmlSicura"
                            />
                            <div v-else class="space-y-3 text-sm leading-relaxed text-foreground">
                                <p
                                    v-for="(paragrafo, idx) in paragrafiDescrizione"
                                    :key="idx"
                                    class="whitespace-pre-line"
                                >
                                    {{ paragrafo }}
                                </p>
                            </div>
                            <div
                                v-if="testoLungo && !espanso"
                                data-sfumatura-descrizione
                                aria-hidden="true"
                                class="pointer-events-none absolute inset-x-0 bottom-0 h-11 bg-gradient-to-b from-transparent to-card"
                            />
                        </div>

                        <button
                            v-if="testoLungo"
                            type="button"
                            data-azione="espandi-descrizione"
                            class="mt-3 inline-flex cursor-pointer items-center gap-1 text-xs font-semibold text-muted-foreground transition-colors hover:text-foreground"
                            @click="espanso = !espanso"
                        >
                            <span>{{ espanso ? 'Leggi meno' : 'Leggi tutto' }}</span>
                            <component :is="espanso ? ChevronUp : ChevronDown" class="size-3.5" aria-hidden="true" />
                        </button>
                    </section>

                    <!-- Card 2: Tabs A2 (Commenti | Allegati) su desktop; pannello attivo su mobile -->
                    <section
                        data-card-discussione
                        class="rounded-xl border border-border bg-card shadow-2xs"
                        :class="sezioneMobile === 'scheda' ? 'hidden md:block' : 'block'"
                    >
                        <!-- Intestazione Tabs A2 solo su desktop -->
                        <div class="hidden flex-wrap items-center justify-between gap-2.5 border-b border-border/70 px-5 py-3.5 md:flex">
                            <div
                                role="tablist"
                                aria-label="Commenti e allegati"
                                class="inline-flex items-center gap-0.5 rounded-[10px] border border-border bg-muted/40 p-1"
                            >
                                <button
                                    type="button"
                                    role="tab"
                                    data-scheda="commenti"
                                    :aria-selected="schedaAttiva === 'commenti' ? 'true' : 'false'"
                                    class="inline-flex h-[30px] cursor-pointer items-center gap-1.5 rounded-[7px] px-3 text-[13px] whitespace-nowrap transition-colors"
                                    :class="
                                        schedaAttiva === 'commenti'
                                            ? 'bg-neutral-950 font-semibold text-white shadow-2xs dark:bg-white dark:text-neutral-950'
                                            : 'font-medium text-muted-foreground hover:text-foreground'
                                    "
                                    @click="apriScheda('commenti')"
                                >
                                    <MessageSquare class="size-3.5 shrink-0" aria-hidden="true" />
                                    <span>{{ trans('commenti.titolo') }}</span>
                                    <span class="text-xs tabular-nums opacity-75">{{ totaleCommenti }}</span>
                                    <span
                                        v-if="commentiInAttesa > 0"
                                        class="size-2 shrink-0 rounded-full bg-amber-500"
                                        :title="`${commentiInAttesa} ${inMinuscolo(trans('commenti.in_attesa'))}`"
                                    />
                                </button>

                                <button
                                    type="button"
                                    role="tab"
                                    data-scheda="allegati"
                                    :aria-selected="schedaAttiva === 'allegati' ? 'true' : 'false'"
                                    class="inline-flex h-[30px] cursor-pointer items-center gap-1.5 rounded-[7px] px-3 text-[13px] whitespace-nowrap transition-colors"
                                    :class="
                                        schedaAttiva === 'allegati'
                                            ? 'bg-neutral-950 font-semibold text-white shadow-2xs dark:bg-white dark:text-neutral-950'
                                            : 'font-medium text-muted-foreground hover:text-foreground'
                                    "
                                    @click="apriScheda('allegati')"
                                >
                                    <Files class="size-3.5 shrink-0" aria-hidden="true" />
                                    <span>{{ trans('allegati.title') }}</span>
                                    <span class="text-xs tabular-nums opacity-75">{{ totaleAllegati }}/{{ massimoAllegati }}</span>
                                    <span
                                        v-if="allegatiInAttesa > 0"
                                        class="size-2 shrink-0 rounded-full bg-amber-500"
                                        :title="`${allegatiInAttesa} in attesa`"
                                    />
                                </button>
                            </div>

                            <!-- Azioni contestuali della scheda attiva (barra sempre pulita su una sola riga) -->
                            <div class="flex flex-wrap items-center gap-2">
                                <span
                                    v-if="schedaAttiva === 'allegati' && allegatiInAttesa > 0"
                                    class="inline-flex items-center gap-1 text-xs font-medium text-amber-700 tabular-nums dark:text-amber-400"
                                >
                                    <Clock class="size-3.5 shrink-0" aria-hidden="true" />
                                    <span>{{ allegatiInAttesa }} in attesa</span>
                                </span>

                                <button
                                    v-if="schedaAttiva === 'allegati' && puoCaricareAllegati"
                                    type="button"
                                    data-azione="carica-allegati"
                                    class="inline-flex h-[30px] cursor-pointer items-center gap-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-2.5 text-xs font-medium text-foreground transition-colors hover:bg-muted/60"
                                    @click="toggleCaricaAllegati"
                                >
                                    <Upload class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span>Carica</span>
                                </button>

                                <button
                                    v-if="(schedaAttiva === 'commenti' && puoImpostareCommenti) || (schedaAttiva === 'allegati' && puoImpostareAllegati)"
                                    type="button"
                                    data-azione="impostazioni-sezione"
                                    class="inline-flex h-[30px] cursor-pointer items-center gap-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-2.5 text-xs font-medium text-foreground transition-colors hover:bg-muted/60"
                                    @click="apriImpostazioniScheda(schedaAttiva)"
                                >
                                    <Settings2 class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span>Impostazioni</span>
                                </button>
                            </div>
                        </div>

                        <!-- Pannello Commenti (sempre montato per ancora #commenti e bozza) -->
                        <div
                            id="commenti"
                            data-pannello="commenti"
                            class="p-4 md:p-5"
                            :class="[
                                sezioneMobile === 'commenti' ? 'block' : 'hidden',
                                schedaAttiva === 'commenti' ? 'md:block' : 'md:hidden',
                            ]"
                        >
                            <!-- Striscia stato commenti (chiusi / in attesa / moderati) ordinata dentro il pannello -->
                            <div
                                v-if="!props.commenti_config.can_comment && totaleCommenti > 0"
                                class="mb-4 flex flex-wrap items-center justify-between gap-2 rounded-lg border border-border bg-muted/35 px-3 py-2 text-xs text-muted-foreground"
                            >
                                <span class="inline-flex items-center gap-1.5 font-medium">
                                    <Lock class="size-3.5 shrink-0" aria-hidden="true" />
                                    <span>{{ trans('commenti.chiusi') }}</span>
                                </span>
                                <span
                                    v-if="commentiInAttesa > 0"
                                    data-badge-attesa-commenti
                                    class="inline-flex items-center gap-1 font-medium text-amber-700 tabular-nums dark:text-amber-400"
                                >
                                    <Clock class="size-3.5 shrink-0" aria-hidden="true" />
                                    <span>{{ commentiInAttesa }} {{ inMinuscolo(trans('commenti.in_attesa')) }}</span>
                                </span>
                            </div>
                            <div
                                v-else-if="commentiInAttesa > 0"
                                data-badge-attesa-commenti
                                class="mb-4 flex flex-wrap items-center justify-between gap-2 rounded-lg border border-amber-200/80 bg-amber-50/75 px-3 py-2 text-xs text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/35 dark:text-amber-200"
                            >
                                <span class="inline-flex items-center gap-1.5 font-medium tabular-nums">
                                    <Clock class="size-3.5 shrink-0 text-amber-600 dark:text-amber-400" aria-hidden="true" />
                                    <span>{{ commentiInAttesa }} {{ inMinuscolo(trans('commenti.in_attesa')) }}</span>
                                </span>
                                <span v-if="props.commenti_config.commenti_moderati" class="text-xs font-medium opacity-85">
                                    {{ trans('commenti.in_moderazione') }}
                                </span>
                            </div>

                            <ListaCommenti
                                ref="listaCommentiRef"
                                :segnalazione-id="props.segnalazione.id"
                                :commenti="props.segnalazione.commenti || []"
                                :commenti-in-attesa="props.segnalazione.commentiInAttesa || []"
                                :commenti-nascosti="props.segnalazione.commentiNascosti || []"
                                :commenti-config="props.commenti_config"
                                :current-user-id="currentUserId"
                                :ricarica="['segnalazione', 'flash', 'inbox_count']"
                                senza-titolo
                                senza-intestazione
                            />
                        </div>

                        <!-- Pannello Allegati -->
                        <div
                            id="allegati"
                            data-pannello="allegati"
                            class="p-4 md:p-5"
                            :class="[
                                sezioneMobile === 'allegati' ? 'block' : 'hidden',
                                schedaAttiva === 'allegati' ? 'md:block' : 'md:hidden',
                            ]"
                        >
                            <AllegatiRiquadro
                                ref="allegatiRef"
                                tipo="segnalazioni"
                                :elemento-id="props.segnalazione.id"
                                porta="admin"
                                :allegati="props.allegati || []"
                                :config="props.allegati_config"
                                senza-card
                            />
                        </div>
                    </section>
                </div>

                <!-- COLONNA DESTRA: Gestione segnalazione + Dettagli e visibilità impilate senza spazi vuoti -->
                <div
                    class="min-w-0 space-y-4"
                    :class="sezioneMobile === 'scheda' ? 'block' : 'hidden md:block'"
                >
                    <section
                        data-card-parametri
                        class="space-y-3.5 rounded-xl border border-border bg-card p-4 shadow-2xs"
                    >
                        <div class="flex items-center justify-between gap-2 border-b border-border/70 pb-2.5">
                            <h2 class="text-sm font-semibold text-foreground">Gestione segnalazione</h2>
                            <span
                                v-if="totaleDaModerare > 0"
                                class="inline-flex items-center gap-1 text-xs font-medium text-amber-700 tabular-nums dark:text-amber-400"
                            >
                                <Clock class="size-3.5 shrink-0" aria-hidden="true" />
                                <span>{{ totaleDaModerare }} da moderare</span>
                            </span>
                        </div>

                        <div class="min-w-0">
                            <p class="mb-1 text-xs font-medium text-muted-foreground">
                                {{ fraseSemplice(trans('segnalazioni.details.current_status')) }}
                            </p>
                            <ParametroVeloce
                                campo="stato"
                                :opzioni="statoConstants"
                                :valore="props.segnalazione.stato"
                                :comando="trans('segnalazioni.quick.change_status')"
                                :vuoto="trans('segnalazioni.label.no_status')"
                                :puo-modificare="props.puo_modificare === true"
                                :in-corso="invioParametro"
                                con-pallino
                                @scegli="(v: string) => scegliParametro('stato', v)"
                            />
                            <p
                                v-if="erroreParametro?.campo === 'stato'"
                                data-errore="stato"
                                class="mt-1 text-xs font-medium text-red-600 dark:text-red-400"
                            >
                                {{ erroreParametro.testo }}
                            </p>
                        </div>

                        <div class="min-w-0">
                            <p class="mb-1 text-xs font-medium text-muted-foreground">
                                Priorità
                            </p>
                            <ParametroVeloce
                                campo="priority"
                                :opzioni="priorityConstants"
                                :valore="props.segnalazione.priority"
                                :comando="trans('segnalazioni.quick.change_priority')"
                                :vuoto="trans('segnalazioni.label.no_priority')"
                                :puo-modificare="props.puo_modificare === true"
                                :in-corso="invioParametro"
                                con-pallino
                                @scegli="(v: string) => scegliParametro('priority', v)"
                            />
                            <p
                                v-if="erroreParametro?.campo === 'priority'"
                                data-errore="priority"
                                class="mt-1 text-xs font-medium text-red-600 dark:text-red-400"
                            >
                                {{ erroreParametro.testo }}
                            </p>
                        </div>

                        <div v-if="props.assegnazione" class="border-t border-border/70 pt-3">
                            <AssegnazioneSegnalazione
                                :segnalazione-id="props.segnalazione.id"
                                :assegnata-a="props.segnalazione.assegnata_a ?? null"
                                :assegnazione="props.assegnazione"
                                etichetta="Seguita da"
                            />
                        </div>
                    </section>

                    <section
                        data-card-dettagli
                        class="space-y-3 rounded-xl border border-border bg-card p-4 shadow-2xs"
                    >
                        <h2 class="border-b border-border/70 pb-2.5 text-sm font-semibold text-foreground">
                            Dettagli e visibilità
                        </h2>

                        <div class="space-y-2.5 text-[13px]">
                            <div class="flex items-start justify-between gap-3">
                                <span class="shrink-0 text-muted-foreground">
                                    {{ trans('segnalazioni.label.building') }}
                                </span>
                                <div data-parametro="condominio" class="min-w-0 text-right">
                                    <span
                                        class="block truncate font-medium text-foreground"
                                        :title="nomeCondominio"
                                    >
                                        {{ nomeCondominio }}
                                    </span>
                                </div>
                            </div>

                            <!-- «Dove» intero (decisione 1608): nella riga sotto il titolo si taglia, qui va a capo -->
                            <div v-if="doveParola" class="flex items-start justify-between gap-3">
                                <span class="shrink-0 text-muted-foreground">Dove</span>
                                <span data-parametro="dove" class="min-w-0 break-words text-right font-medium text-foreground">{{ doveParola }}</span>
                            </div>

                            <div class="flex items-start justify-between gap-3">
                                <span class="shrink-0 text-muted-foreground">Pubblicazione</span>
                                <div class="inline-flex items-center gap-1.5 text-right font-medium text-foreground">
                                    <span
                                        class="size-2 shrink-0 rounded-full"
                                        :class="colorePubblicazione(statoPubblicazioneCorrente)"
                                    />
                                    <span>
                                        {{
                                            trans(
                                                etichettaStatoPubblicazione(
                                                    'segnalazioni',
                                                    props.segnalazione.is_published,
                                                    props.segnalazione.is_approved,
                                                ),
                                            )
                                        }}
                                    </span>
                                </div>
                            </div>

                            <div class="flex items-start justify-between gap-3">
                                <span class="shrink-0 text-muted-foreground">Riservatezza</span>
                                <div class="text-right">
                                    <template v-if="etichettaPrivata">
                                        <div
                                            class="inline-flex items-center gap-1 font-medium text-foreground"
                                            :title="trans('segnalazioni.privacy.private_hint')"
                                        >
                                            <Lock class="size-3 shrink-0 text-muted-foreground" aria-hidden="true" />
                                            <span>{{ trans(etichettaPrivata) }}</span>
                                        </div>
                                        <div v-if="mostraRendiPubblica" class="mt-0.5">
                                            <button
                                                type="button"
                                                data-azione="rendi-pubblica"
                                                class="cursor-pointer text-xs font-medium text-muted-foreground underline underline-offset-2 transition-colors hover:text-foreground"
                                                @click="confermaRendiPubblica = true"
                                            >
                                                {{ trans('segnalazioni.privacy.make_public') }}
                                            </button>
                                        </div>
                                    </template>
                                    <span v-else class="font-medium text-foreground">Visibile al condominio</span>
                                </div>
                            </div>
                        </div>
                    </section>
                </div>
            </div>
        </div>
        </div>

        <!-- Barra fissa in basso stile app su mobile (< md): Scheda · Commenti · Allegati -->
        <nav
            data-barra-mobile
            aria-label="Sezioni segnalazione"
            class="fixed inset-x-0 bottom-0 z-40 grid grid-cols-3 gap-1 border-t border-border bg-card/95 px-2 pt-1.5 pb-[max(0.5rem,env(safe-area-inset-bottom))] backdrop-blur md:hidden"
        >
            <button
                type="button"
                data-mobile-tab="scheda"
                :aria-current="sezioneMobile === 'scheda' ? 'page' : undefined"
                class="flex cursor-pointer flex-col items-center justify-center gap-1 rounded-xl px-1 py-1.5 transition-colors"
                :class="sezioneMobile === 'scheda' ? 'bg-muted text-foreground' : 'text-muted-foreground'"
                @click="apriSezioneMobile('scheda')"
            >
                <span class="relative inline-flex items-center justify-center">
                    <ClipboardList class="size-[18px]" aria-hidden="true" />
                    <span
                        v-if="mostraApprova"
                        class="absolute -top-1 -right-1.5 size-2.5 rounded-full bg-amber-500 ring-2"
                        :class="sezioneMobile === 'scheda' ? 'ring-muted' : 'ring-card'"
                    />
                </span>
                <span class="text-xs leading-none" :class="sezioneMobile === 'scheda' ? 'font-semibold' : 'font-medium'">
                    Scheda
                </span>
            </button>

            <button
                type="button"
                data-mobile-tab="commenti"
                :aria-current="sezioneMobile === 'commenti' ? 'page' : undefined"
                class="flex cursor-pointer flex-col items-center justify-center gap-1 rounded-xl px-1 py-1.5 transition-colors"
                :class="sezioneMobile === 'commenti' ? 'bg-muted text-foreground' : 'text-muted-foreground'"
                @click="apriSezioneMobile('commenti')"
            >
                <span class="relative inline-flex items-center justify-center">
                    <MessageSquare class="size-[18px]" aria-hidden="true" />
                    <span
                        v-if="commentiInAttesa > 0"
                        class="absolute -top-1 -right-1.5 size-2.5 rounded-full bg-amber-500 ring-2"
                        :class="sezioneMobile === 'commenti' ? 'ring-muted' : 'ring-card'"
                    />
                </span>
                <span
                    class="text-xs leading-none tabular-nums"
                    :class="sezioneMobile === 'commenti' ? 'font-semibold' : 'font-medium'"
                >
                    {{ trans('commenti.titolo') }} ({{ totaleCommenti }})
                </span>
            </button>

            <button
                type="button"
                data-mobile-tab="allegati"
                :aria-current="sezioneMobile === 'allegati' ? 'page' : undefined"
                class="flex cursor-pointer flex-col items-center justify-center gap-1 rounded-xl px-1 py-1.5 transition-colors"
                :class="sezioneMobile === 'allegati' ? 'bg-muted text-foreground' : 'text-muted-foreground'"
                @click="apriSezioneMobile('allegati')"
            >
                <span class="relative inline-flex items-center justify-center">
                    <Files class="size-[18px]" aria-hidden="true" />
                    <span
                        v-if="allegatiInAttesa > 0"
                        class="absolute -top-1 -right-1.5 size-2.5 rounded-full bg-amber-500 ring-2"
                        :class="sezioneMobile === 'allegati' ? 'ring-muted' : 'ring-card'"
                    />
                </span>
                <span
                    class="text-xs leading-none tabular-nums"
                    :class="sezioneMobile === 'allegati' ? 'font-semibold' : 'font-medium'"
                >
                    {{ trans('allegati.title') }} ({{ totaleAllegati }})
                </span>
            </button>
        </nav>

        <!-- Conferma «Rendi pubblica» (primo ConfirmDialog nella pagina, Coda 304) -->
        <ConfirmDialog
            v-model="confermaRendiPubblica"
            :title="trans('segnalazioni.privacy.make_public_title')"
            :description="descrizioneRendiPubblica"
            :confirm-text="trans('segnalazioni.privacy.make_public_confirm')"
            :loading="invioRendiPubblica"
            variant="warning"
            @confirm="rendiPubblica"
        />

        <!-- Conferma «Chiusa» (Coda 671, decisione 487) -->
        <ConfirmDialog
            v-model="confermaChiusura"
            :title="trans('segnalazioni.quick.close_title')"
            :description="trans('segnalazioni.quick.close_description')"
            :confirm-text="trans('segnalazioni.quick.close_confirm')"
            :loading="invioParametro"
            variant="warning"
            @confirm="inviaParametro('stato', 'chiusa')"
        />

        <!-- Conferma «Approva» col portale dei condòmini spento (decisione 1555 (1)): la stessa finestra della card; dopo le altre, perché «Rendi pubblica» resta la prima -->
        <ConfirmDialog
            v-model="confermaApprovazione"
            :title="`Approvare «${segnalazione.subject}»?`"
            :description="portale?.riga ?? ''"
            confirm-text="Approva"
            cancel-text="Annulla"
            @confirm="approva"
        />

        <GuidaDellaSchedaSegnalazione v-model:open="guidaAperta" />
    </AppLayout>
</template>
