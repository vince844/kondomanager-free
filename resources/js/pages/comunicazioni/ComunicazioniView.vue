<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { trans, transChoice } from 'laravel-vue-i18n';
import {
    BookOpen,
    CalendarClock,
    Check,
    ChevronDown,
    ChevronLeft,
    ChevronUp,
    Clock,
    Eye,
    FileText,
    Files,
    Lock,
    MessageSquare,
    Pencil,
    RefreshCw,
    Settings2,
    Star,
    Upload,
    X,
} from 'lucide-vue-next';
import BadgeElenco from '@/components/BadgeElenco.vue';
import AllegatiRiquadro from '@/components/allegati/AllegatiRiquadro.vue';
import { TESTO_DEL_VERBALE } from '@/components/assemblee/verbale/stili';
import DiscussioniComunicazione, { type CommentiConfig, type DiscussioneItem } from '@/components/commenti/DiscussioniComunicazione.vue';
import CassettoDestinatariComunicazione from '@/components/comunicazioni/CassettoDestinatariComunicazione.vue';
import GuidaSchedaComunicazioneStudio from '@/components/comunicazioni/GuidaSchedaComunicazioneStudio.vue';
import LettureComunicazione from '@/components/comunicazioni/LettureComunicazione.vue';
import PresaVisione from '@/components/comunicazioni/PresaVisione.vue';
import StoriaDellaScheda from '@/components/registroModifiche/StoriaDellaScheda.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Switch } from '@/components/ui/switch';
import { usePermission } from '@/composables/permissions';
import { Permission } from '@/enums/Permission';
import TelaioSecondoIlRuolo from '@/layouts/TelaioSecondoIlRuolo.vue';
import { priorityConstants } from '@/lib/comunicazioni/constants';
import {
    colorePubblicazione,
    etichettaPrivacy,
    etichettaStatoPubblicazione,
    giornoEOraProgrammati,
    statoPubblicazione,
} from '@/lib/pubblicazione';
import { contieneHtmlFormattato, sanificaHtmlTesto, testoPuroDaHtml } from '@/lib/testoFormattato';
import type { BreadcrumbItem } from '@/types';
import type { AllegatiConfig, AllegatoItem } from '@/types/allegati';
import type { Comunicazione, LetturaPortale, LetturePannello } from '@/types/comunicazioni';
import { FILA_PULSANTI, ICONA, PULSANTE_CHIARO, PULSANTE_SCURO } from '@/lib/finestre/pulsanti';

type SchedaTab = 'commenti' | 'allegati' | 'letture';
type SezioneMobile = 'scheda' | SchedaTab;

const { generateRoute, getRolePrefix, hasPermission } = usePermission();
const portaCorrente = computed(() => getRolePrefix());
const inPannello = computed(() => portaCorrente.value === 'admin');

const props = defineProps<{
    comunicazione: Comunicazione;
    allegati?: AllegatoItem[];
    allegati_config?: AllegatiConfig;
    commenti_config?: CommentiConfig;
    discussioni?: DiscussioneItem[];
    // Decisione 467: solo nel pannello.
    destinatari?: { tipo: 'condomini' | 'persone' | 'privata'; totale: number; nomi: string[] };
    letture?: LetturePannello;
    lettura?: LetturaPortale;
}>();

const breadcrumbs: BreadcrumbItem[] = [];

const urlElenco = computed(() => route(generateRoute('comunicazioni.index')));
const urlModifica = computed(() => route(generateRoute('comunicazioni.edit'), { id: props.comunicazione.id }));

const puoModificare = computed(
    () => inPannello.value && hasPermission([Permission.EDIT_COMUNICAZIONI]),
);
const mostraApprova = computed(
    () => inPannello.value && !props.comunicazione.is_approved && hasPermission([Permission.APPROVE_COMUNICAZIONI]),
);

const currentPriority = computed(() =>
    priorityConstants.find((p) => p.value === props.comunicazione.priority),
);

function pallinoPriorita(valore?: string | null): string {
    if (valore === 'urgente') return 'bg-red-500';
    if (valore === 'alta') return 'bg-orange-500';
    if (valore === 'media') return 'bg-sky-500';
    if (valore === 'bassa') return 'bg-emerald-500';
    return 'bg-slate-400 dark:bg-zinc-500';
}

const statoCorrente = computed(() =>
    statoPubblicazione(
        props.comunicazione.is_published,
        props.comunicazione.is_approved,
        props.comunicazione.data_programmata,
    ),
);

const infoProgrammata = computed(() => {
    if (statoCorrente.value === 'scheduled' && props.comunicazione.data_programmata) {
        return giornoEOraProgrammati(props.comunicazione.data_programmata);
    }
    return null;
});

const dataInvio = computed(() => props.comunicazione.pubblicata_il || props.comunicazione.created_at);
const nomeMittente = computed(
    () => props.comunicazione.created_by?.user?.name || trans('comunicazioni.label.administrator'),
);
const etichettaPrivata = computed(() => etichettaPrivacy('comunicazioni', props.comunicazione.is_private));

// Testo lungo: chiuso a ~4 righe con «Leggi tutto» (decisione 467)
const espanso = ref(false);
const descrizioneFormattata = computed(() => contieneHtmlFormattato(props.comunicazione.description));
const descrizioneHtmlSicura = computed(() =>
    descrizioneFormattata.value ? sanificaHtmlTesto(props.comunicazione.description) : '',
);
const testoLungo = computed(() => testoPuroDaHtml(props.comunicazione.description).length > 280);

// Destinatari: primi 3 nomi + «+N»; se multipli apre il cassetto con ricerca
const nomiVisibili = computed(() => (props.destinatari?.nomi ?? []).slice(0, 3));
const nomiAltri = computed(() => Math.max(0, (props.destinatari?.nomi.length ?? 0) - 3));
const destinatariMultipli = computed(() => {
    if (!props.destinatari) return false;
    if (props.destinatari.tipo === 'privata') return false;
    return props.destinatari.tipo === 'persone' || props.destinatari.totale > 1;
});
const destinatariEtichettaBreve = computed(() => {
    if (!props.destinatari) return '';
    if (props.destinatari.tipo === 'privata') {
        return trans('comunicazioni.label.destinatari_privata');
    }
    if (props.destinatari.tipo === 'condomini' && props.destinatari.totale === 1) {
        return props.destinatari.nomi[0] ?? '';
    }
    return transChoice(
        props.destinatari.tipo === 'persone'
            ? 'comunicazioni.label.destinatari_persone'
            : 'comunicazioni.label.destinatari_condomini',
        props.destinatari.totale,
        { count: String(props.destinatari.totale) },
    );
});

const destinatariAperti = ref(false);
const guidaAperta = ref(false);

// Commenti, allegati e letture
const mostraCommenti = computed(
    () => inPannello.value || (props.discussioni && props.discussioni.length > 0),
);
const mostraLetture = computed(() => Boolean(props.letture));

// I numeri della testata contano le discussioni di adesso, come l'elenco: non quelle di prima del cambio dei destinatari, in sola lettura.
const discussioniDiAdesso = computed(() => (props.discussioni ?? []).filter((d) => d.tipo !== 'prima'));

// I pubblicati e gli in attesa, come il contatore dell'elenco; non i nascosti che chi modera legge in grigio (decisione 457).
const totaleCommenti = computed(() =>
    discussioniDiAdesso.value.reduce(
        (acc, d) => acc + (d.commenti ?? []).filter((c) => c.stato !== 'nascosto').length,
        0,
    ),
);

// Decisione 441: per chi modera, quanti commenti aspettano l'approvazione (come l'intestazione dei commenti delle segnalazioni).
const commentiInAttesa = computed(() => {
    if (!props.commenti_config?.puo_moderare) return 0;
    return discussioniDiAdesso.value.reduce(
        (acc, d) => acc + (d.commenti ?? []).filter((c) => c.stato === 'in_attesa').length,
        0,
    );
});

function inMinuscolo(testo: string): string {
    return testo ? testo.charAt(0).toLowerCase() + testo.slice(1) : testo;
}

const totaleAllegati = computed(() => (props.allegati ?? []).length);
const massimoAllegati = computed(() => props.allegati_config?.massimo ?? 5);
const allegatiInAttesa = computed(() => {
    if (!inPannello.value) return 0;
    return (props.allegati ?? []).filter((a) => a.stato === 'in_attesa').length;
});
const totaleDaModerare = computed(() => commentiInAttesa.value + allegatiInAttesa.value);

const contatoreLettureTab = computed(() => {
    const r = props.letture?.riassunto;
    if (!props.letture?.attive || !r || r.destinatari <= 0) return '';
    if (props.letture.chiedi_presa_visione) {
        return `${r.prese_visione}/${r.destinatari}`;
    }
    if (props.letture.registra_aperture || r.aperte > 0) {
        return `${r.aperte}/${r.destinatari}`;
    }
    return '';
});

const puoCaricareAllegati = computed(
    () => Boolean(props.allegati_config?.puo_caricare) && (props.allegati_config?.rimasti ?? 1) > 0,
);
const puoImpostareAllegati = computed(() => Boolean(props.allegati_config?.puo_impostare));
const puoImpostareCommenti = computed(() => Boolean(props.commenti_config?.puo_impostare));
const commentiAperti = computed(() =>
    Boolean(props.comunicazione.can_comment ?? props.commenti_config?.can_comment),
);
const commentiModerati = computed(() =>
    Boolean(props.comunicazione.commenti_moderati ?? props.commenti_config?.commenti_moderati),
);

// Tabs A2 + navigazione mobile senza reload della pagina (con aggiornamento parziale Inertia)
const schedaAttiva = ref<SchedaTab>(mostraCommenti.value ? 'commenti' : 'allegati');
const sezioneMobile = ref<SezioneMobile>('scheda');
const aggiornamentoTab = ref<SchedaTab | null>(null);
const ultimoAggiornamentoTab: Partial<Record<SchedaTab, number>> = {};

function sincronizzaUrlScheda(scheda: SchedaTab) {
    if (typeof window === 'undefined' || !window.history?.replaceState) return;
    try {
        const url = new URL(window.location.href);
        url.searchParams.set('scheda', scheda);
        window.history.replaceState(window.history.state, '', url.toString());
    } catch {
        // Ambiente di test o URL non modificabile.
    }
}

function ricaricaParzialeTab(scheda: SchedaTab, forza = false) {
    if (typeof router?.reload !== 'function') return;
    const ora = Date.now();
    if (!forza && ultimoAggiornamentoTab[scheda] && ora - ultimoAggiornamentoTab[scheda]! < 3000) {
        return;
    }
    ultimoAggiornamentoTab[scheda] = ora;

    const chiavi: string[] =
        scheda === 'commenti'
            ? ['discussioni', 'commenti_config', 'inbox_count']
            : scheda === 'allegati'
              ? ['allegati', 'allegati_config', 'inbox_count']
              : ['letture'];

    aggiornamentoTab.value = scheda;
    router.reload({
        only: chiavi,
        preserveState: true,
        preserveScroll: true,
        showProgress: false,
        onFinish: () => {
            if (aggiornamentoTab.value === scheda) {
                aggiornamentoTab.value = null;
            }
        },
    });
}

function apriScheda(scheda: SchedaTab) {
    if (scheda === 'commenti' && !mostraCommenti.value) return;
    if (scheda === 'letture' && !mostraLetture.value) return;
    schedaAttiva.value = scheda;
    sincronizzaUrlScheda(scheda);
    ricaricaParzialeTab(scheda);
}

function apriSezioneMobile(sezione: SezioneMobile) {
    sezioneMobile.value = sezione;
    if (sezione !== 'scheda') {
        schedaAttiva.value = sezione;
        sincronizzaUrlScheda(sezione);
        ricaricaParzialeTab(sezione);
    }
}

function vaiALetture() {
    if (!mostraLetture.value) return;
    schedaAttiva.value = 'letture';
    sezioneMobile.value = 'letture';
    sincronizzaUrlScheda('letture');
    ricaricaParzialeTab('letture');
}

onMounted(() => {
    if (typeof window === 'undefined') return;
    const params = new URLSearchParams(window.location.search);
    const paramScheda = params.get('scheda');
    const hash = window.location.hash;

    if ((paramScheda === 'letture' || hash === '#letture') && mostraLetture.value) {
        schedaAttiva.value = 'letture';
    } else if (paramScheda === 'allegati' || hash === '#allegati') {
        schedaAttiva.value = 'allegati';
    } else if ((paramScheda === 'commenti' || hash === '#commenti') && mostraCommenti.value) {
        schedaAttiva.value = 'commenti';
    }
});

// Ref per aprire il selettore file o le impostazioni allegati dal pulsante nella barra Tabs A2
const allegatiRef = ref<{
    apriSelettoreFile?: () => void;
    apriImpostazioni?: () => void;
} | null>(null);

function toggleCaricaAllegati() {
    allegatiRef.value?.apriSelettoreFile?.();
}

function apriImpostazioniScheda(scheda: SchedaTab) {
    if (scheda === 'commenti') {
        apriModaleImpostazioniCommenti();
    } else if (scheda === 'allegati') {
        allegatiRef.value?.apriImpostazioni?.();
    }
}

// Approvazione rapida comunicazione (visita parziale Inertia senza reload)
const approvazioneInCorso = ref(false);
function approvaComunicazione() {
    if (approvazioneInCorso.value) return;
    approvazioneInCorso.value = true;
    router.put(
        route('admin.comunicazioni.toggle-approval', { comunicazione: props.comunicazione.id }),
        {},
        {
            only: ['comunicazione', 'commenti_config', 'allegati', 'allegati_config', 'letture', 'inbox_count', 'flash'],
            preserveState: true,
            preserveScroll: true,
            invalidateCacheTags: ['comunicazioni-elenco'],
            onFinish: () => {
                approvazioneInCorso.value = false;
            },
        },
    );
}

// Modale impostazioni commenti (visita parziale Inertia senza reload)
const mostraModaleImpostazioniCommenti = ref(false);
const commentiSettingsForm = useForm({
    can_comment: Boolean(props.comunicazione.can_comment ?? props.commenti_config?.can_comment),
    commenti_moderati: Boolean(props.comunicazione.commenti_moderati ?? props.commenti_config?.commenti_moderati),
});

function apriModaleImpostazioniCommenti() {
    commentiSettingsForm.can_comment = Boolean(props.comunicazione.can_comment ?? props.commenti_config?.can_comment);
    commentiSettingsForm.commenti_moderati = Boolean(
        props.comunicazione.commenti_moderati ?? props.commenti_config?.commenti_moderati,
    );
    mostraModaleImpostazioniCommenti.value = true;
}

function salvaImpostazioniCommenti() {
    commentiSettingsForm.patch(
        route('admin.comunicazioni.commenti.impostazioni', { comunicazione: props.comunicazione.id }),
        {
            preserveScroll: true,
            preserveState: true,
            only: ['comunicazione', 'discussioni', 'commenti_config', 'flash'],
            showProgress: false,
            onSuccess: () => {
                mostraModaleImpostazioniCommenti.value = false;
            },
        },
    );
}

const colMobileNav = computed(() => {
    let n = 2; // Scheda + Allegati
    if (mostraCommenti.value) n += 1;
    if (mostraLetture.value) n += 1;
    if (n === 4) return 'grid-cols-4';
    if (n === 3) return 'grid-cols-3';
    return 'grid-cols-2';
});
</script>

<template>
    <Head :title="comunicazione.subject || trans('comunicazioni.header.view_communication_head')" />

    <TelaioSecondoIlRuolo :breadcrumbs="breadcrumbs" sfondo="grigio">
        <div class="min-h-full">
            <div class="mx-auto w-full max-w-7xl space-y-5 px-4 pt-4 pb-24 sm:px-6 md:py-6">
                <!-- Barra superiore compatta (allineata a SegnalazioniView, senza / Comunicazione #…) -->
                <div class="flex items-center justify-between gap-3">
                    <Link
                        :href="urlElenco"
                        prefetch
                        data-azione="torna-elenco"
                        class="inline-flex h-[30px] shrink-0 items-center gap-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-2.5 text-xs font-medium text-foreground shadow-2xs transition-colors hover:bg-muted/60"
                    >
                        <ChevronLeft class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>{{ trans('comunicazioni.breadcrumbs.list') }}</span>
                    </Link>

                    <div
                        v-if="inPannello"
                        class="flex flex-wrap items-center gap-2 [&_button[data-testid='pulsante-storia']]:h-[30px] [&_button[data-testid='pulsante-storia']]:rounded-lg [&_button[data-testid='pulsante-storia']]:border-neutral-300 [&_button[data-testid='pulsante-storia']]:dark:border-neutral-700 [&_button[data-testid='pulsante-storia']]:dark:bg-neutral-800 [&_button[data-testid='pulsante-storia']]:dark:hover:bg-neutral-700 [&_button[data-testid='pulsante-storia']]:bg-card [&_button[data-testid='pulsante-storia']]:px-2.5 [&_button[data-testid='pulsante-storia']]:text-xs [&_button[data-testid='pulsante-storia']]:font-medium [&_button[data-testid='pulsante-storia']]:text-foreground [&_button[data-testid='pulsante-storia']]:shadow-none [&_button[data-testid='pulsante-storia']]:hover:bg-muted/60"
                    >
                        <Link
                            v-if="puoModificare"
                            :href="urlModifica"
                            prefetch
                            data-azione="modifica-comunicazione"
                            class="hidden h-[30px] items-center justify-center gap-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-2.5 text-xs font-medium text-foreground transition-colors hover:bg-muted/60 md:inline-flex"
                        >
                            <Pencil class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                            <span>Modifica</span>
                        </Link>

                        <StoriaDellaScheda tipo="comunicazione" :id="props.comunicazione.id" />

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

                <!-- Banner contestuali di stato (approvazione / programmata / bozza) -->
                <div
                    v-if="inPannello && (mostraApprova || statoCorrente === 'scheduled' || statoCorrente === 'draft')"
                    :class="sezioneMobile === 'scheda' ? 'space-y-2.5' : 'hidden md:block md:space-y-2.5'"
                >
                    <div
                        v-if="mostraApprova"
                        data-banner-approvazione
                        class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-200 bg-amber-50/90 px-3.5 py-2.5 text-xs text-amber-900 dark:border-amber-800/70 dark:bg-amber-950/35 dark:text-amber-200"
                    >
                        <div class="flex items-center gap-2">
                            <Clock class="size-3.5 shrink-0 text-amber-600 dark:text-amber-400" aria-hidden="true" />
                            <span>
                                <strong>In attesa di approvazione.</strong>
                                La comunicazione è visibile solo allo studio finché non la approvi.
                            </span>
                        </div>
                        <button
                            type="button"
                            data-azione="approva"
                            :disabled="approvazioneInCorso"
                            class="inline-flex h-7 cursor-pointer items-center gap-1.5 rounded-md bg-neutral-950 px-3 text-xs font-medium text-white transition-colors hover:bg-neutral-800 disabled:opacity-50 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
                            @click="approvaComunicazione"
                        >
                            <Check class="size-3.5 shrink-0" aria-hidden="true" />
                            <span>Approva</span>
                        </button>
                    </div>

                    <div
                        v-else-if="statoCorrente === 'scheduled' && infoProgrammata"
                        data-banner-programmata
                        class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-sky-200 bg-sky-50/90 px-3.5 py-2.5 text-xs text-sky-900 dark:border-sky-800/70 dark:bg-sky-950/35 dark:text-sky-200"
                    >
                        <div class="flex items-center gap-2 tabular-nums">
                            <Clock class="size-3.5 shrink-0 text-sky-600 dark:text-sky-400" aria-hidden="true" />
                            <span>
                                {{
                                    trans('comunicazioni.scheduling.scheduled_for', {
                                        date: infoProgrammata.date,
                                        time: infoProgrammata.time,
                                    })
                                }}
                            </span>
                        </div>
                        <Link
                            v-if="puoModificare"
                            :href="urlModifica"
                            prefetch
                            class="inline-flex h-7 items-center gap-1.5 rounded-md border border-border bg-card px-2.5 text-xs font-medium text-foreground transition-colors hover:bg-muted/60"
                        >
                            <CalendarClock class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                            <span>Modifica data</span>
                        </Link>
                    </div>

                    <div
                        v-else-if="statoCorrente === 'draft'"
                        data-banner-bozza
                        class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-border bg-muted/60 px-3.5 py-2.5 text-xs text-foreground"
                    >
                        <div class="flex items-center gap-2">
                            <Pencil class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                            <span>
                                <strong>Salvata in bozza.</strong>
                                Non è ancora visibile ai condòmini.
                            </span>
                        </div>
                        <Link
                            v-if="puoModificare"
                            :href="urlModifica"
                            prefetch
                            class="inline-flex h-7 items-center gap-1.5 rounded-md bg-neutral-950 px-3 text-xs font-medium text-white transition-colors hover:bg-neutral-800 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
                        >
                            <Pencil class="size-3.5 shrink-0" aria-hidden="true" />
                            <span>Modifica e pubblica</span>
                        </Link>
                    </div>
                </div>

                <!-- Intestazione mobile compatta per le viste Commenti / Allegati / Letture -->
                <div v-if="sezioneMobile !== 'scheda'" class="flex items-center justify-between gap-2 md:hidden">
                    <div class="min-w-0">
                        <p class="truncate text-xs text-muted-foreground">{{ comunicazione.subject }}</p>
                        <h2 class="mt-0.5 text-base font-semibold text-foreground tabular-nums">
                            {{
                                sezioneMobile === 'commenti'
                                    ? `${trans('commenti.titolo')} (${totaleCommenti})`
                                    : sezioneMobile === 'allegati'
                                      ? `${trans('allegati.title')} (${totaleAllegati}/${massimoAllegati})`
                                      : trans('comunicazioni.readings.title')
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
                            v-if="
                                (sezioneMobile === 'commenti' && puoImpostareCommenti) ||
                                (sezioneMobile === 'allegati' && puoImpostareAllegati)
                            "
                            type="button"
                            data-azione="impostazioni-sezione-mobile"
                            :aria-label="
                                sezioneMobile === 'commenti'
                                    ? trans('comunicazioni.settings.comments_title')
                                    : trans('allegati.settings.title')
                            "
                            class="inline-flex h-8 w-8 shrink-0 cursor-pointer items-center justify-center rounded-lg border border-border bg-card text-foreground transition-colors hover:bg-muted/60"
                            @click="apriImpostazioniScheda(sezioneMobile)"
                        >
                            <Settings2 class="size-3.5" aria-hidden="true" />
                        </button>
                    </div>
                </div>

                <!-- Due colonne indipendenti (nessuno spazio vuoto sulla destra, anche espandendo «Leggi tutto») -->
                <div
                    data-riga="scheda"
                    class="grid grid-cols-1 items-start gap-4 md:grid-cols-[minmax(0,2fr)_minmax(0,310px)] md:gap-5"
                >
                    <!-- COLONNA SINISTRA: Titolo + Testo e subito sotto Tabs A2 (Commenti | Allegati | Letture) -->
                    <div class="min-w-0 space-y-5">
                        <!-- Card 1: Titolo integrato + meta + testo comunicazione + presa visione portale -->
                        <section
                            data-card-testo
                            class="rounded-xl border border-border bg-card p-4 shadow-2xs md:p-5"
                            :class="sezioneMobile === 'scheda' ? 'block' : 'hidden md:block'"
                        >
                            <div class="mb-4 border-b border-border/70 pb-4">
                                <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between sm:gap-3">
                                    <div class="min-w-0 flex-1">
                                        <h1 class="text-lg leading-snug font-semibold tracking-tight text-foreground md:text-[19px]">
                                            {{ comunicazione.subject }}
                                        </h1>

                                        <div class="mt-1.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs leading-relaxed text-muted-foreground md:text-[13px]">
                                            <span v-if="infoProgrammata" class="tabular-nums">
                                                {{
                                                    trans('comunicazioni.scheduling.scheduled_for', {
                                                        date: infoProgrammata.date,
                                                        time: infoProgrammata.time,
                                                    })
                                                }}
                                            </span>
                                            <span v-else class="tabular-nums">
                                                {{
                                                    trans('comunicazioni.visibility.sent_on_by', {
                                                        date: dataInvio,
                                                        name: nomeMittente,
                                                    })
                                                }}
                                            </span>

                                            <template v-if="destinatari && destinatariEtichettaBreve">
                                                <span aria-hidden="true">·</span>
                                                <BadgeElenco
                                                    v-if="destinatariMultipli"
                                                    as="button"
                                                    type="button"
                                                    data-azione="apri-destinatari-testata"
                                                    tono="bianco"
                                                    class="cursor-pointer transition-colors hover:bg-muted"
                                                    @click="destinatariAperti = true"
                                                >
                                                    {{ destinatariEtichettaBreve }}
                                                </BadgeElenco>
                                                <BadgeElenco v-else tono="bianco">{{ destinatariEtichettaBreve }}</BadgeElenco>
                                            </template>
                                        </div>
                                    </div>

                                    <!-- Pillole morbide a destra del titolo (con titoli lunghi restano ancorate in alto a destra senza collisioni) -->
                                    <div
                                        v-if="comunicazione.is_featured || etichettaPrivata"
                                        class="flex shrink-0 flex-wrap items-center gap-1.5 sm:pt-0.5"
                                    >
                                        <BadgeElenco
                                            v-if="comunicazione.is_featured"
                                            data-in-evidenza
                                            class="border-amber-200/80 bg-amber-50/80 text-amber-800 dark:border-amber-800/60 dark:bg-amber-950/40 dark:text-amber-300"
                                        >
                                            <Star class="size-3 shrink-0 fill-current text-amber-500 dark:text-amber-400" aria-hidden="true" />
                                            <span>{{ trans('comunicazioni.label.in_evidenza') }}</span>
                                        </BadgeElenco>

                                        <BadgeElenco
                                            v-if="etichettaPrivata"
                                            class="border-border bg-muted/50 text-muted-foreground"
                                            :title="trans('comunicazioni.privacy.private_hint')"
                                        >
                                            <Lock class="size-3 shrink-0" aria-hidden="true" />
                                            <span>{{ trans(etichettaPrivata) }}</span>
                                        </BadgeElenco>
                                    </div>
                                </div>
                            </div>

                            <!-- Corpo del testo (formattato HTML sanificato oppure semplice) -->
                            <div
                                class="relative"
                                :class="testoLungo && !espanso ? 'max-h-[124px] overflow-hidden md:max-h-[176px]' : ''"
                            >
                                <div
                                    v-if="descrizioneFormattata"
                                    data-testo-comunicazione
                                    data-descrizione-formattata
                                    :class="TESTO_DEL_VERBALE"
                                    v-html="descrizioneHtmlSicura"
                                />
                                <div
                                    v-else
                                    data-testo-comunicazione
                                    class="max-w-none text-sm leading-relaxed whitespace-pre-wrap text-foreground"
                                    :class="{ 'line-clamp-4': testoLungo && !espanso }"
                                >
                                    {{ comunicazione.description }}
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
                                data-leggi-tutto
                                class="mt-3 inline-flex cursor-pointer items-center gap-1 text-xs font-semibold text-muted-foreground transition-colors hover:text-foreground"
                                @click="espanso = !espanso"
                            >
                                <span>{{ espanso ? trans('comunicazioni.label.read_less') : trans('comunicazioni.label.read_more') }}</span>
                                <component :is="espanso ? ChevronUp : ChevronDown" class="size-3.5" aria-hidden="true" />
                            </button>

                            <!-- Conferma di lettura lato portale condòmino (solo quando il server manda `lettura`) -->
                            <PresaVisione
                                v-if="props.lettura"
                                :comunicazione-id="comunicazione.id"
                                :lettura="props.lettura"
                                class="mt-5 border-t border-border/70 pt-5"
                            />
                        </section>

                        <!-- Card 2: Tabs A2 (Commenti | Allegati | Letture) — zero reload con Inertia -->
                        <section
                            data-riga="commenti-allegati"
                            data-card-discussione
                            class="rounded-xl border border-border bg-card shadow-2xs"
                            :class="sezioneMobile === 'scheda' ? 'hidden md:block' : 'block'"
                        >
                            <!-- Barra Tabs A2 desktop -->
                            <div
                                data-intestazione-commenti-card
                                class="hidden flex-wrap items-center justify-between gap-2.5 border-b border-border/70 px-5 py-3.5 md:flex"
                            >
                                <div
                                    role="tablist"
                                    aria-label="Sezioni della comunicazione"
                                    class="inline-flex items-center gap-0.5 rounded-[10px] border border-border bg-muted/40 p-1"
                                >
                                    <button
                                        v-if="mostraCommenti"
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
                                        <span data-totale-commenti class="text-xs tabular-nums opacity-75">
                                            {{ totaleCommenti }}
                                        </span>
                                        <span
                                            v-if="commentiInAttesa > 0"
                                            class="size-2 shrink-0 rounded-full bg-amber-500"
                                            :title="`${commentiInAttesa} ${trans('commenti.in_attesa')}`"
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
                                        <span class="text-xs tabular-nums opacity-75">
                                            {{ totaleAllegati }}/{{ massimoAllegati }}
                                        </span>
                                        <span
                                            v-if="allegatiInAttesa > 0"
                                            class="size-2 shrink-0 rounded-full bg-amber-500"
                                            :title="`${allegatiInAttesa} in attesa`"
                                        />
                                    </button>

                                    <button
                                        v-if="mostraLetture"
                                        type="button"
                                        role="tab"
                                        data-scheda="letture"
                                        :aria-selected="schedaAttiva === 'letture' ? 'true' : 'false'"
                                        class="inline-flex h-[30px] cursor-pointer items-center gap-1.5 rounded-[7px] px-3 text-[13px] whitespace-nowrap transition-colors"
                                        :class="
                                            schedaAttiva === 'letture'
                                                ? 'bg-neutral-950 font-semibold text-white shadow-2xs dark:bg-white dark:text-neutral-950'
                                                : 'font-medium text-muted-foreground hover:text-foreground'
                                        "
                                        @click="apriScheda('letture')"
                                    >
                                        <Eye class="size-3.5 shrink-0" aria-hidden="true" />
                                        <span>{{ trans('comunicazioni.readings.title') }}</span>
                                        <span v-if="contatoreLettureTab" class="text-xs tabular-nums opacity-75">
                                            {{ contatoreLettureTab }}
                                        </span>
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
                                        v-if="
                                            (schedaAttiva === 'commenti' && puoImpostareCommenti) ||
                                            (schedaAttiva === 'allegati' && puoImpostareAllegati)
                                        "
                                        type="button"
                                        data-azione="impostazioni-sezione"
                                        class="inline-flex h-[30px] cursor-pointer items-center gap-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-2.5 text-xs font-medium text-foreground transition-colors hover:bg-muted/60"
                                        @click="apriImpostazioniScheda(schedaAttiva)"
                                    >
                                        <Settings2 class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                                        <span>Impostazioni</span>
                                    </button>

                                    <button
                                        v-if="schedaAttiva === 'letture' && mostraLetture"
                                        type="button"
                                        data-azione="aggiorna-letture"
                                        aria-label="Aggiorna letture"
                                        title="Aggiorna letture"
                                        class="inline-flex h-[30px] cursor-pointer items-center gap-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-2.5 text-xs font-medium text-foreground transition-colors hover:bg-muted/60"
                                        @click="ricaricaParzialeTab('letture', true)"
                                    >
                                        <RefreshCw
                                            class="size-3.5 shrink-0 text-muted-foreground"
                                            :class="aggiornamentoTab === 'letture' ? 'animate-spin' : ''"
                                            aria-hidden="true"
                                        />
                                        <span>Aggiorna</span>
                                    </button>
                                </div>
                            </div>

                            <!-- Pannello Commenti (sempre montato per ancora #commenti e bozze in corso) -->
                            <div
                                v-if="mostraCommenti"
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
                                    v-if="!commentiAperti && totaleCommenti > 0"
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
                                    <span v-if="commentiModerati" class="text-xs font-medium opacity-85">
                                        {{ trans('commenti.in_moderazione') }}
                                    </span>
                                </div>
                                <p
                                    v-if="portaCorrente === 'user' && props.discussioni?.some((d) => d.tipo === 'persona')"
                                    class="mb-3 text-xs text-muted-foreground"
                                >
                                    {{ trans('commenti.discussione_privata_portale') }}
                                </p>
                                <DiscussioniComunicazione
                                    :comunicazione-id="comunicazione.id"
                                    :porta="portaCorrente"
                                    :discussioni="props.discussioni || []"
                                    :config="
                                        props.commenti_config || {
                                            can_comment: false,
                                            commenti_moderati: false,
                                            puo_impostare: false,
                                            puo_moderare: false,
                                        }
                                    "
                                    :ricarica="['discussioni', 'flash', 'inbox_count']"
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
                                    tipo="comunicazioni"
                                    :elemento-id="comunicazione.id"
                                    :porta="portaCorrente"
                                    :allegati="props.allegati || []"
                                    :config="props.allegati_config"
                                    senza-card
                                />
                            </div>

                            <!-- Pannello Letture (solo quando il server manda `letture`) -->
                            <div
                                v-if="props.letture"
                                id="letture"
                                data-riga="letture"
                                data-pannello="letture"
                                class="p-4 md:p-5"
                                :class="[
                                    sezioneMobile === 'letture' ? 'block' : 'hidden',
                                    schedaAttiva === 'letture' ? 'md:block' : 'md:hidden',
                                ]"
                            >
                                <LettureComunicazione :letture="props.letture" senza-card />
                            </div>
                        </section>
                    </div>

                    <!-- COLONNA DESTRA: Stato e destinatari + Dettagli e interazione impilati puliti -->
                    <div
                        class="min-w-0 space-y-4"
                        :class="sezioneMobile === 'scheda' ? 'block' : 'hidden md:block'"
                    >
                        <!-- Card A: Stato e destinatari -->
                        <section data-card-stato class="space-y-3.5 rounded-xl border border-border bg-card p-4 shadow-2xs">
                            <div class="flex items-center justify-between gap-2 border-b border-border/70 pb-2.5">
                                <h2 class="text-sm font-semibold text-foreground">Stato e destinatari</h2>
                                <span
                                    v-if="totaleDaModerare > 0"
                                    class="inline-flex items-center gap-1 text-xs font-medium text-amber-700 tabular-nums dark:text-amber-400"
                                >
                                    <Clock class="size-3.5 shrink-0" aria-hidden="true" />
                                    <span>{{ totaleDaModerare }} da moderare</span>
                                </span>
                            </div>

                            <div class="space-y-1.5">
                                <p class="text-xs font-medium text-muted-foreground">
                                    {{ trans('comunicazioni.label.visibility') }}
                                </p>
                                <div class="flex items-center gap-2 rounded-lg border border-border bg-muted/25 px-2.5 py-2 text-[13px] font-semibold text-foreground">
                                    <span
                                        class="size-2 shrink-0 rounded-full"
                                        :class="colorePubblicazione(statoCorrente)"
                                        aria-hidden="true"
                                    />
                                    <span>
                                        {{
                                            trans(
                                                etichettaStatoPubblicazione(
                                                    'comunicazioni',
                                                    comunicazione.is_published,
                                                    comunicazione.is_approved,
                                                    comunicazione.data_programmata,
                                                ),
                                            )
                                        }}
                                    </span>
                                </div>
                            </div>

                            <div class="space-y-1.5">
                                <p class="text-xs font-medium text-muted-foreground">
                                    {{ trans('comunicazioni.label.priority') }}
                                </p>
                                <div class="flex items-center gap-2 rounded-lg border border-border bg-muted/25 px-2.5 py-2 text-[13px] font-semibold text-foreground">
                                    <span
                                        class="size-2 shrink-0 rounded-full"
                                        :class="pallinoPriorita(comunicazione.priority)"
                                        aria-hidden="true"
                                    />
                                    <span class="capitalize">
                                        {{ currentPriority ? trans(currentPriority.label) : trans('comunicazioni.label.none') }}
                                    </span>
                                </div>
                            </div>

                            <!-- Destinatari (solo nel pannello; cliccabile con cassetto e ricerca se multipli) -->
                            <div v-if="destinatari" data-destinatari class="border-t border-border/70 pt-3">
                                <template v-if="destinatari.tipo === 'privata'">
                                    <p class="mb-1 text-xs font-medium text-muted-foreground">
                                        {{ trans('comunicazioni.label.recipients') }}
                                    </p>
                                    <p class="text-[13px] font-semibold text-foreground">
                                        {{ trans('comunicazioni.label.destinatari_privata') }}
                                    </p>
                                </template>

                                <template v-else-if="destinatari.tipo === 'condomini' && destinatari.totale === 1">
                                    <p class="mb-1 text-xs font-medium text-muted-foreground">
                                        {{ trans('comunicazioni.label.recipients') }}
                                    </p>
                                    <p class="truncate text-[13px] font-semibold text-foreground">
                                        {{ destinatari.nomi[0] }}
                                    </p>
                                </template>

                                <button
                                    v-else
                                    type="button"
                                    data-azione="apri-destinatari"
                                    class="-mx-2 -my-1.5 block w-[calc(100%+1rem)] cursor-pointer rounded-lg border border-transparent px-2 py-1.5 text-left transition-colors hover:border-border hover:bg-muted/50"
                                    @click="destinatariAperti = true"
                                >
                                    <p class="mb-0.5 text-xs font-medium text-muted-foreground">
                                        {{ trans('comunicazioni.label.recipients') }}
                                    </p>
                                    <span class="block text-[13px] font-semibold text-foreground tabular-nums">
                                        {{ destinatariEtichettaBreve }}
                                    </span>
                                    <p class="mt-0.5 flex min-w-0 items-baseline gap-1 text-xs text-muted-foreground">
                                        <span
                                            data-destinatari-nomi
                                            class="min-w-0 truncate"
                                            :title="destinatari.nomi.join(', ')"
                                        >
                                            {{ nomiVisibili.join(', ') }}
                                        </span>
                                        <span
                                            v-if="nomiAltri > 0"
                                            data-destinatari-altri
                                            class="shrink-0 rounded bg-muted px-1.5 py-0.5 text-xs font-semibold text-foreground tabular-nums"
                                        >
                                            +{{ nomiAltri }}
                                        </span>
                                    </p>
                                </button>
                            </div>
                        </section>

                        <!-- Card B: Dettagli e interazione -->
                        <section data-card-dettagli class="space-y-3 rounded-xl border border-border bg-card p-4 shadow-2xs">
                            <h2 class="border-b border-border/70 pb-2.5 text-sm font-semibold text-foreground">
                                Dettagli e interazione
                            </h2>

                            <div class="space-y-2.5 text-[13px]">
                                <div v-if="!infoProgrammata" class="flex items-start justify-between gap-3">
                                    <span class="shrink-0 text-muted-foreground">
                                        {{ statoCorrente === 'published' ? 'Pubblicata il' : 'Creata il' }}
                                    </span>
                                    <span class="text-right font-medium text-foreground tabular-nums">
                                        {{ dataInvio }}
                                    </span>
                                </div>

                                <div v-if="infoProgrammata" class="flex items-start justify-between gap-3">
                                    <span class="shrink-0 text-muted-foreground">Programmata per</span>
                                    <span class="text-right font-medium text-foreground tabular-nums">
                                        {{ infoProgrammata.date }}, {{ infoProgrammata.time }}
                                    </span>
                                </div>

                                <div class="flex items-start justify-between gap-3">
                                    <span class="shrink-0 text-muted-foreground">Inviata da</span>
                                    <span class="min-w-0 truncate text-right font-medium text-foreground">
                                        {{ nomeMittente }}
                                    </span>
                                </div>

                                <div v-if="props.letture" class="flex items-start justify-between gap-3">
                                    <span class="shrink-0 text-muted-foreground">{{ trans('comunicazioni.readings.title') }}</span>
                                    <button
                                        type="button"
                                        data-azione="vai-letture"
                                        class="cursor-pointer text-right font-semibold text-foreground underline decoration-border underline-offset-2 tabular-nums transition-colors hover:decoration-foreground"
                                        @click="vaiALetture"
                                    >
                                        {{
                                            !props.letture.attive
                                                ? 'Disattivate'
                                                : contatoreLettureTab || 'Attive'
                                        }}
                                    </button>
                                </div>

                                <div v-if="mostraCommenti" class="flex items-start justify-between gap-3">
                                    <span class="shrink-0 text-muted-foreground">{{ trans('commenti.titolo') }}</span>
                                    <span class="text-right font-medium text-foreground">
                                        {{
                                            !commentiAperti
                                                ? trans('commenti.chiusi')
                                                : commentiModerati
                                                  ? trans('commenti.in_moderazione')
                                                  : 'Aperti'
                                        }}
                                    </span>
                                </div>

                                <div class="flex items-start justify-between gap-3">
                                    <span class="shrink-0 text-muted-foreground">{{ trans('allegati.title') }}</span>
                                    <span class="text-right font-medium text-foreground tabular-nums">
                                        {{ totaleAllegati }}/{{ massimoAllegati }}
                                    </span>
                                </div>
                            </div>
                        </section>
                    </div>
                </div>
            </div>
        </div>

        <!-- Barra inferiore mobile (identica a SegnalazioniView, senza reload) -->
        <nav
            aria-label="Sezioni della comunicazione"
            class="fixed inset-x-0 bottom-0 z-40 grid border-t border-border bg-card/95 px-2 pt-1.5 pb-[max(0.5rem,env(safe-area-inset-bottom))] backdrop-blur md:hidden"
            :class="colMobileNav"
        >
            <button
                type="button"
                data-mobile-tab="scheda"
                class="flex cursor-pointer flex-col items-center justify-center gap-0.5 rounded-lg py-1.5 text-xs transition-colors"
                :class="sezioneMobile === 'scheda' ? 'bg-muted font-semibold text-foreground' : 'font-medium text-muted-foreground'"
                @click="apriSezioneMobile('scheda')"
            >
                <FileText class="size-4" aria-hidden="true" />
                <span>Scheda</span>
            </button>

            <button
                v-if="mostraCommenti"
                type="button"
                data-mobile-tab="commenti"
                class="relative flex cursor-pointer flex-col items-center justify-center gap-0.5 rounded-lg py-1.5 text-xs transition-colors"
                :class="sezioneMobile === 'commenti' ? 'bg-muted font-semibold text-foreground' : 'font-medium text-muted-foreground'"
                @click="apriSezioneMobile('commenti')"
            >
                <MessageSquare class="size-4" aria-hidden="true" />
                <span class="tabular-nums">{{ trans('commenti.titolo') }} ({{ totaleCommenti }})</span>
            </button>

            <button
                type="button"
                data-mobile-tab="allegati"
                class="relative flex cursor-pointer flex-col items-center justify-center gap-0.5 rounded-lg py-1.5 text-xs transition-colors"
                :class="sezioneMobile === 'allegati' ? 'bg-muted font-semibold text-foreground' : 'font-medium text-muted-foreground'"
                @click="apriSezioneMobile('allegati')"
            >
                <Files class="size-4" aria-hidden="true" />
                <span class="tabular-nums">{{ trans('allegati.title') }} ({{ totaleAllegati }})</span>
            </button>

            <button
                v-if="mostraLetture"
                type="button"
                data-mobile-tab="letture"
                class="relative flex cursor-pointer flex-col items-center justify-center gap-0.5 rounded-lg py-1.5 text-xs transition-colors"
                :class="sezioneMobile === 'letture' ? 'bg-muted font-semibold text-foreground' : 'font-medium text-muted-foreground'"
                @click="apriSezioneMobile('letture')"
            >
                <Eye class="size-4" aria-hidden="true" />
                <span>{{ trans('comunicazioni.readings.title') }}</span>
            </button>
        </nav>

        <!-- Modale Impostazioni commenti (con switch compatti size="sm") -->
        <Dialog v-if="commenti_config?.puo_impostare" v-model:open="mostraModaleImpostazioniCommenti">
            <DialogContent class="sm:max-w-md">
                <DialogHeader class="text-left">
                    <DialogTitle class="flex items-center gap-2">
                        <Settings2 class="h-4 w-4 text-muted-foreground" />
                        <span>{{ trans('comunicazioni.settings.comments_title') }}</span>
                    </DialogTitle>
                    <DialogDescription>
                        {{ trans('comunicazioni.settings.comments_dialog_description') }}
                    </DialogDescription>
                </DialogHeader>

                <form class="space-y-4 py-2" @submit.prevent="salvaImpostazioniCommenti">
                    <div class="space-y-1">
                        <div class="flex items-center justify-between gap-3">
                            <label for="modal_can_comment" class="cursor-pointer text-sm font-medium text-foreground">
                                {{ trans('comunicazioni.settings.can_comment') }}
                            </label>
                            <Switch
                                id="modal_can_comment"
                                v-model="commentiSettingsForm.can_comment"
                                size="sm"
                                :checked="commentiSettingsForm.can_comment"
                                @update:checked="(val: boolean) => (commentiSettingsForm.can_comment = val)"
                            />
                        </div>
                        <p class="text-xs text-muted-foreground">
                            {{ trans('commenti.consenti_hint') }}
                        </p>
                    </div>

                    <!-- «Commenti in moderazione» la cambia solo chi modera: per gli altri il server la ignora, e qui non c'è. -->
                    <div v-if="commenti_config?.puo_impostare_moderazione" class="space-y-1 border-t border-border/70 pt-3.5" data-testid="scelta-moderazione">
                        <div class="flex items-center justify-between gap-3">
                            <label for="modal_commenti_moderati" class="cursor-pointer text-sm font-medium text-foreground">
                                {{ trans('comunicazioni.settings.commenti_moderati') }}
                            </label>
                            <Switch
                                id="modal_commenti_moderati"
                                v-model="commentiSettingsForm.commenti_moderati"
                                size="sm"
                                :checked="commentiSettingsForm.commenti_moderati"
                                @update:checked="(val: boolean) => (commentiSettingsForm.commenti_moderati = val)"
                            />
                        </div>
                        <p class="text-xs text-muted-foreground">
                            {{ trans('commenti.moderazione_hint') }}
                        </p>
                    </div>

                    <div :class="[FILA_PULSANTI, 'pt-3']">
                        <button type="submit" :class="PULSANTE_SCURO" :disabled="commentiSettingsForm.processing">
                            <Check :class="ICONA" aria-hidden="true" />
                            <span>{{ trans('comunicazioni.actions.save') }}</span>
                        </button>
                        <button type="button" :class="PULSANTE_CHIARO" @click="mostraModaleImpostazioniCommenti = false">
                            <X :class="ICONA" aria-hidden="true" />
                            <span>{{ trans('comunicazioni.actions.cancel') }}</span>
                        </button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>

        <!-- Cassetto Destinatari con elenco completo e ricerca -->
        <CassettoDestinatariComunicazione
            v-if="destinatari"
            :open="destinatariAperti"
            :comunicazione="comunicazione"
            :destinatari-scheda="destinatari"
            @update:open="destinatariAperti = $event"
        />

        <!-- Cassetto Guida dello studio -->
        <GuidaSchedaComunicazioneStudio
            v-if="inPannello"
            :open="guidaAperta"
            @update:open="guidaAperta = $event"
        />
    </TelaioSecondoIlRuolo>
</template>
