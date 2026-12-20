<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, onMounted, reactive, ref, toRef, watch, type Component, type Ref } from 'vue';
import { Head, InfiniteScroll, Link, router, usePage, useProp, useRemember } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import {
    AlertCircle,
    ArrowRight,
    Bell,
    CalendarClock,
    Check,
    HardDrive,
    Heart,
    House,
    LayoutGrid,
    Loader2,
    Mail,
    ShieldAlert,
    Timer,
    TriangleAlert,
    Wallet,
    X,
} from 'lucide-vue-next';
import Alert from '@/components/Alert.vue';
import BuildingsDropdown from '@/components/BuildingsDropdown.vue';
import ComunicazioniList from '@/components/comunicazioni/ComunicazioniList.vue';
import AttivitaRecentiStudio from '@/components/dashboard/AttivitaRecentiStudio.vue';
import AzioniDelloStudio from '@/components/dashboard/AzioniDelloStudio.vue';
import AvvisoPianificatore from '@/components/dashboard/AvvisoPianificatore.vue';
import AttesaDellaScheda from '@/components/dashboard/AttesaDellaScheda.vue';
import SchedaMonitoraggioStudio from '@/components/dashboard/SchedaMonitoraggioStudio.vue';
import SchedaPianificatoreStudio from '@/components/dashboard/SchedaPianificatoreStudio.vue';
import SchedaScadenzeStudio from '@/components/dashboard/SchedaScadenzeStudio.vue';
import SchedaStatisticheStudio from '@/components/dashboard/SchedaStatisticheStudio.vue';
import DocumentiList from '@/components/documenti/DocumentiList.vue';
import EventiList from '@/components/eventi/EventiList.vue';
import SegnalazioniList from '@/components/segnalazioni/SegnalazioniList.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { usePermission } from '@/composables/permissions';
import { useMenuAmministratore, type VistaDashboardPredefinita } from '@/composables/useMenuAmministratore';
import { Permission } from '@/enums/Permission';
import AppLayout from '@/layouts/AppLayout.vue';
import BarraSchedeInBasso, { type VoceBarraInBasso } from '@/components/BarraSchedeInBasso.vue';
import { scorriInCima } from '@/lib/scorrimento';
import type { DatiMonitoraggioStudio, DatiScadenzeStudio } from '@/lib/dashboard/scadenzeMonitoraggio';
import {
    classiStatoSalute,
    etichettaStatoSalute,
    type ProssimaF24Studio,
    type SaluteCondominio,
    type StatisticheStudio,
} from '@/lib/dashboard/statisticheStudio';
import { oggiDiRoma, piuGiorni } from '@/lib/giorno';
import type { AvvisoPianificatore as DatiAvvisoPianificatore } from '@/lib/pianificatore/avvisoDelPianificatore';
import type { DatiSchedaPianificatore } from '@/lib/pianificatore/schedaDelPianificatore';
import type { BreadcrumbItem } from '@/types';
import type { Comunicazione } from '@/types/comunicazioni';
import type { Documento } from '@/types/documenti';
import type { Evento } from '@/types/eventi';
import type { Flash } from '@/types/flash';
import type { Segnalazione } from '@/types/segnalazioni';
import { vSfumaAiBordi } from '@/lib/sfumaAiBordi';

const { generateRoute, hasPermission } = usePermission();
const page = usePage();

const inboxCount = computed(() => (page.props as any).inbox_count || 0);

// Chi apre una pagina del portale senza un'anagrafica collegata all'account, e ha il pannello, arriva
// qui con la frase che dice perché (decisione 134.4, `CheckHasAnagrafica`): la pagina la mostra.
const flashMessage = computed(() => (page.props as { flash?: { message?: Flash | null } }).flash?.message ?? null);

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Dashboard', href: '/dashboard' }];

interface DashboardStats {
    total_condomini: number;
    total_unita?: number;
    segnalazioni_aperte: number;
    scadenze_imminenti: number;
    storage: {
        used_bytes: number;
        used_formatted: string;
        total_files: number;
        total_bytes?: number;
    };
}

interface CondominioBreve {
    id: number;
    nome: string;
}

// I quattro blocchi arrivano solo a chi può aprire il loro elenco nel pannello (decisione 137, `DashboardController`):
// un blocco che manca si mostra come un riquadro che non si può vedere.
const props = withDefaults(
    defineProps<{
        stats: DashboardStats;
        condomini?: CondominioBreve[];
        condominio_scelto?: number | null;
        // La barra delle schede: arriva con la pagina a chi vede i condomini. Le cifre arrivano dopo: «Statistiche» è differita, nello stesso
        // gruppo di «Monitoraggio» (`DashboardController`).
        vede_le_schede?: boolean;
        statistiche?: StatisticheStudio;
        scadenze?: DatiScadenzeStudio;
        monitoraggio?: DatiMonitoraggioStudio;
        f24_aperti?: {
            data: ProssimaF24Studio[];
        };
        segnalazioni?: Segnalazione[];
        comunicazioni?: Comunicazione[];
        documenti?: Documento[];
        eventi?: {
            total: number;
            data: Evento[];
        };
        // Il pianificatore fermo o i lavori in attesa che non partono (`AvvisoDelPianificatore`): null quando tutto gira.
        pianificatore?: DatiAvvisoPianificatore | null;
        // La scheda «Pianificatore» (`SchedaDelPianificatore`, decisione 1053): prop differita, solo a chi vede la barra delle schede.
        pianificatore_scheda?: DatiSchedaPianificatore;
    }>(),
    {
        condomini: () => [],
        condominio_scelto: null,
        statistiche: undefined,
        scadenze: undefined,
        monitoraggio: undefined,
    },
);

const { vistaDashboard, impostaVistaDashboard } = useMenuAmministratore();

// La quinta voce, «Pianificatore» (decisione 1053), non è una vista predefinita: è la scheda in cui si guarda se il
// pianificatore gira, e quando è fermo la sua voce lo dice con il pallino sull'icona al posto dell'avviso in cima alla pagina.
type SchedaDashboard = VistaDashboardPredefinita | 'pianificatore';

const vociDellaBarra: Array<{ chiave: SchedaDashboard; etichetta: string; icona: Component }> = [
    { chiave: 'panoramica', etichetta: 'Panoramica', icona: LayoutGrid },
    { chiave: 'finanze', etichetta: 'Finanze', icona: Wallet },
    { chiave: 'scadenze', etichetta: 'Scadenze', icona: CalendarClock },
    { chiave: 'monitoraggio', etichetta: 'Monitoraggio', icona: ShieldAlert },
    { chiave: 'pianificatore', etichetta: 'Pianificatore', icona: Timer },
];

// Chi vede la barra delle schede: lo dice la prop piccola che arriva con la pagina; le statistiche già arrivate lo dicono anche loro.
const vedeLeSchede = computed(() => props.vede_le_schede === true || props.statistiche !== undefined);

// Il pallino sull'angolo dell'orologio, come quello sulla campanella di «Action inbox» (decisione 1455): rosso se il pianificatore è fermo,
// giallo se un lavoro è in attesa. La parola intera è dentro la scheda.
const badgeDelPianificatore = computed(() => {
    if (!props.pianificatore) {
        return null;
    }

    return props.pianificatore.tipo === 'fermo'
        ? { stato: 'fermo', etichetta: 'Il pianificatore è fermo', pallino: 'bg-rose-500' }
        : { stato: 'in_attesa', etichetta: 'Il pianificatore è in attesa', pallino: 'bg-amber-500' };
});

// La scheda aperta sta nella cronologia del browser (`useRemember` di Inertia): tornando indietro da una fattura, da un compito o da un condominio
// si ritrova la stessa scheda, e non quella predefinita. Le schede differite già lette tornano con la pagina, senza rileggerle.
const statoDellaBarra = useRemember(
    reactive<{ scheda: SchedaDashboard }>({ scheda: vedeLeSchede.value ? vistaDashboard.value : 'panoramica' }),
    'dashboard:scheda',
) as { scheda: SchedaDashboard };
if (!vedeLeSchede.value) {
    statoDellaBarra.scheda = 'panoramica';
}
const schedaAttiva = toRef(statoDellaBarra, 'scheda');

// Sul telefono le schede stanno nella barra in basso (decisione 1464): un tocco cambia scheda e porta la pagina in cima, come nel gestionale (1420).
const vociInBasso = computed<VoceBarraInBasso[]>(() =>
    vociDellaBarra.map((tab) => ({ chiave: tab.chiave, titolo: tab.etichetta, icona: tab.icona, attiva: schedaAttiva.value === tab.chiave })),
);
function scegliDalBasso(chiave: string): void {
    schedaAttiva.value = chiave as SchedaDashboard;
    scorriInCima();
}

// Le quattro schede differite arrivano da sole: subito dopo la pagina Inertia chiede i gruppi di `Inertia::defer` del controller, anche dopo il
// filtro del condominio e, se mancano, tornando indietro. `useProp` dice se una è già in viaggio: aprendo la scheda la si chiede solo se non è
// arrivata e nessuna richiesta la sta portando (una finita male, per esempio). Prima ogni apertura ne mandava una seconda, uguale (decisione 1058).
const schedeDifferite = {
    finanze: { nome: 'statistiche', inViaggio: useProp('statistiche').loading, arrivata: () => props.statistiche !== undefined },
    scadenze: { nome: 'scadenze', inViaggio: useProp('scadenze').loading, arrivata: () => props.scadenze !== undefined },
    monitoraggio: { nome: 'monitoraggio', inViaggio: useProp('monitoraggio').loading, arrivata: () => props.monitoraggio !== undefined },
    pianificatore: {
        nome: 'pianificatore_scheda',
        inViaggio: useProp('pianificatore_scheda').loading,
        arrivata: () => props.pianificatore_scheda !== undefined,
    },
} satisfies Partial<Record<SchedaDashboard, { nome: string; inViaggio: Readonly<Ref<boolean>>; arrivata: () => boolean }>>;
type SchedaDifferita = keyof typeof schedeDifferite;

// «Statistiche» e «Monitoraggio» sono nello stesso gruppo del controller: mancando tutte e due, si chiedono insieme, con una lettura sola.
const stessoGruppo: Partial<Record<SchedaDifferita, SchedaDifferita[]>> = { finanze: ['monitoraggio'], monitoraggio: ['finanze'] };

function caricaSchedaDifferita(scheda: SchedaDashboard): void {
    if (!vedeLeSchede.value || !(scheda in schedeDifferite)) {
        return;
    }
    const differita = schedeDifferite[scheda as SchedaDifferita];
    if (differita.arrivata() || differita.inViaggio.value) {
        return;
    }
    const daChiedere = [scheda as SchedaDifferita, ...(stessoGruppo[scheda as SchedaDifferita] ?? [])]
        .map((chiave) => schedeDifferite[chiave])
        .filter((d) => !d.arrivata() && !d.inViaggio.value)
        .map((d) => d.nome);
    router.reload({ only: daChiedere, preserveScroll: true, preserveState: true });
}

// Sul telefono la barra si scorre: la voce aperta si porta in vista, anche quando la pagina si apre su un'altra vista predefinita.
const barraDelleVoci = ref<HTMLElement | null>(null);
function mostraLaVoceAperta(): void {
    const barra = barraDelleVoci.value;
    const voce = barra?.querySelector<HTMLElement>(`[data-voce-dashboard="${schedaAttiva.value}"]`);
    if (!barra || !voce || barra.scrollWidth <= barra.clientWidth) return;
    barra.scrollLeft = voce.offsetLeft - (barra.clientWidth - voce.offsetWidth) / 2;
}
onMounted(mostraLaVoceAperta);
watch(schedaAttiva, mostraLaVoceAperta, { flush: 'post' });

watch(vistaDashboard, (prossima) => {
    if (prossima === 'panoramica' || vedeLeSchede.value) {
        schedaAttiva.value = prossima;
    }
});

watch(
    schedaAttiva,
    (corrente) => {
        caricaSchedaDifferita(corrente);
    },
    { immediate: true },
);

const condominioAttivo = computed<CondominioBreve | null>(() => {
    if (props.condominio_scelto === null || props.condominio_scelto === undefined) {
        return null;
    }

    return props.condomini.find((c) => c.id === props.condominio_scelto) ?? null;
});

function filtraCondominio(id: number | null): void {
    const query = id !== null ? { condominio: id } : {};
    // Le schede differite del condominio scelto le porta Inertia con la pagina nuova: qui non si chiede niente.
    router.get(route('admin.dashboard'), query, {
        preserveScroll: true,
        preserveState: true,
    });
}

// ─── CONDOMINI RECENTI IN PANORAMICA ───
const condominiRecenti = computed<SaluteCondominio[]>(() => {
    const lista = props.statistiche?.condomini_salute ?? [];
    if (props.condominio_scelto !== null && props.condominio_scelto !== undefined) {
        return lista.filter((c) => c.id === props.condominio_scelto);
    }

    return lista.slice(0, 5);
});

// Le righe del segnaposto: quante ne mostrerà il riquadro, per non far saltare la pagina quando arrivano.
const righeInArrivo = computed(() => (props.condominio_scelto !== null && props.condominio_scelto !== undefined ? 1 : Math.max(1, Math.min(5, props.stats.total_condomini))));

const condominiDaAttenzionare = computed(() => {
    const lista = props.statistiche?.condomini_salute ?? [];

    return lista.filter((c) => c.stato === 'critico' || c.stato === 'attenzione').length;
});

function apriGestionale(url: string): void {
    router.visit(url);
}

// ─── LOGICA NEWSLETTER AVANZATA ───
const showNewsletterBanner = ref(false);
const isSubscribing = ref(false);
const isSuccess = ref(false);

// ─── LOGICA PATREON BANNER ───
const showPatreonBanner = ref(false);

const userEmail = computed(() => (page.props.auth as any).user?.email);
const isDemo = computed(() => (page.props as any).is_demo || false);

onMounted(() => {
    localStorage.removeItem('hide_kondomanager_newsletter');

    const hideUntil = localStorage.getItem('hide_kondomanager_newsletter_until');
    const shouldHide = hideUntil && Date.now() < parseInt(hideUntil, 10);

    if (!isDemo.value && !shouldHide) {
        showNewsletterBanner.value = true;
    }

    const patreonHideUntil = localStorage.getItem('hide_kondomanager_patreon_until');
    const shouldHidePatreon = patreonHideUntil && Date.now() < parseInt(patreonHideUntil, 10);

    if (!isDemo.value && !shouldHidePatreon) {
        showPatreonBanner.value = true;
    }
});

const closeBanner = () => {
    showNewsletterBanner.value = false;
    const thirtyDaysInMs = 30 * 24 * 60 * 60 * 1000;
    localStorage.setItem('hide_kondomanager_newsletter_until', (Date.now() + thirtyDaysInMs).toString());
};

const closePatreonBanner = () => {
    showPatreonBanner.value = false;
    const thirtyDaysInMs = 30 * 24 * 60 * 60 * 1000;
    localStorage.setItem('hide_kondomanager_patreon_until', (Date.now() + thirtyDaysInMs).toString());
};

const subscribe = () => {
    isSubscribing.value = true;

    router.post(
        route('admin.newsletter.subscribe'),
        {},
        {
            onSuccess: () => {
                isSuccess.value = true;
                const tenYearsInMs = 10 * 365 * 24 * 60 * 60 * 1000;
                localStorage.setItem('hide_kondomanager_newsletter_until', (Date.now() + tenYearsInMs).toString());

                setTimeout(() => {
                    showNewsletterBanner.value = false;
                }, 2500);
            },
            onFinish: () => {
                isSubscribing.value = false;
            },
            preserveScroll: true,
        },
    );
};

const storagePercent = computed(() => {
    if (!props.stats.storage.total_bytes) {
        return null;
    }

    return Math.min(Math.round((props.stats.storage.used_bytes / props.stats.storage.total_bytes) * 100), 100);
});

const navigateToOpenSegnalazioni = () => {
    if (hasPermission([Permission.VIEW_SEGNALAZIONI])) {
        router.visit(route(generateRoute('segnalazioni.index'), { stato: ['aperta', 'in lavorazione'] }));
    }
};

const navigateToUpcomingEventi = () => {
    if (hasPermission([Permission.VIEW_EVENTS])) {
        const oggi = oggiDiRoma();
        router.visit(
            route(generateRoute('eventi.index'), {
                date_from: oggi,
                date_to: piuGiorni(oggi, 7),
            }),
        );
    }
};

const navigateToCondomini = () => router.visit(route('condomini.index'));

const navigateToDocumenti = () => {
    if (hasPermission([Permission.VIEW_ARCHIVE_DOCUMENTS])) {
        router.visit(route(generateRoute('documenti.index')));
    }
};
</script>

<template>
    <Head title="Dashboard" />

    <AppLayout :breadcrumbs="breadcrumbs" sfondo="grigio">
        <!-- In colonna, così sul telefono i due riquadri promozionali vanno in fondo, dopo il contenuto (Coda 1070). -->
        <div
            class="mx-auto flex w-full max-w-7xl flex-col gap-5 px-4 py-6 sm:px-6"
            :class="vedeLeSchede ? 'max-md:pb-[calc(6rem+env(safe-area-inset-bottom))]' : ''"
        >
            <Alert v-if="flashMessage" :message="flashMessage.message" :type="flashMessage.type" />

            <!-- Il titolo solo per chi legge con lo schermo, come nelle pagine della grafica nuova (decisione 924): il condominio scelto si
                 vede nel menu dei condomini e nel filtro della barra. -->
            <h1 class="sr-only">{{ condominioAttivo ? condominioAttivo.nome : 'Dashboard dello studio' }}</h1>

            <!-- ── TOP BAR ── La riga alta 38 pixel come nelle altre pagine dello studio: i pulsanti non si muovono passando dall'una all'altra.
                 Da xl la riga è larga quanto la card sotto, la metà destra della pagina (decisione 1470): la colonna destra delle due griglie
                 qui sotto, con il loro `gap-4`. Il menu dei condomini riempie lo spazio che resta. Fra 640 e 672 pixel le tre cose non ci
                 stanno su una riga: «Azioni» va sotto, a destra, invece di spingere il menu dei condomini fuori dal bordo sinistro. -->
            <div class="flex justify-end sm:min-h-[38px]">
                <div
                    data-riga-in-alto
                    class="flex w-full flex-col items-stretch gap-2 sm:flex-row sm:flex-wrap sm:items-center sm:justify-end md:w-auto xl:w-[calc(50%-0.5rem)]"
                >
                    <BuildingsDropdown
                        class="w-full sm:w-auto xl:min-w-0 xl:flex-1"
                        riempie-da-xl
                        :model-value="condominio_scelto"
                        :items="condomini.length > 0 ? condomini : undefined"
                        :placeholder="
                            condomini.length > 0
                                ? `Tutti i condomini (${condomini.length})`
                                : 'Scegli un condominio'
                        "
                        @select="filtraCondominio"
                    />
                    <!-- La casella delle attività si apre con «Visualizza scadenze in agenda», come il riquadro delle scadenze (Coda 402). -->
                    <Link
                        v-if="hasPermission([Permission.VIEW_EVENTS])"
                        :href="route('admin.inbox')"
                        class="w-full sm:w-auto xl:shrink-0"
                    >
                        <Button
                            variant="outline"
                            size="sm"
                            data-azione="apri-action-inbox"
                            class="h-[30px] w-full gap-2 rounded-lg text-[13px] font-semibold transition-all sm:w-auto"
                            :class="
                                inboxCount > 0
                                    ? 'border-rose-200 bg-rose-50 text-rose-700 hover:bg-rose-100 dark:border-rose-900 dark:bg-rose-950/30 dark:text-rose-300 dark:hover:bg-rose-950/50'
                                    : 'bg-card text-foreground hover:bg-muted/60'
                            "
                        >
                            <div class="relative">
                                <Bell class="size-3.5" :class="{ 'animate-pulse': inboxCount > 0 }" />
                                <span
                                    v-if="inboxCount > 0"
                                    class="absolute -top-0.5 -right-0.5 size-1.5 rounded-full bg-rose-500"
                                />
                            </div>
                            <span>Da fare</span>
                            <Badge
                                v-if="inboxCount > 0"
                                variant="destructive"
                                class="h-5 min-w-5 justify-center rounded-md px-1.5 text-[11px] font-bold tabular-nums"
                            >
                                {{ inboxCount }}
                            </Badge>
                        </Button>
                    </Link>
                    <!-- «Azioni» (decisione 1469): le azioni veloci del lato social; con il condominio scelto, la pagina nuova lo ha già. -->
                    <AzioniDelloStudio :condominio-id="condominio_scelto ?? null" />
                </div>
            </div>

            <!-- Il pianificatore fermo: in cima, prima di ogni altro riquadro, finché non riparte. Con la barra delle schede lo dicono il badge
                 della voce «Pianificatore» e il riquadro dentro la scheda (decisione 1053): l'avviso resta a chi non ha la barra. -->
            <AvvisoPianificatore v-if="pianificatore && !vedeLeSchede" :avviso="pianificatore" />

            <!-- ── BANNERS (simmetrici bianco/nero con linea separatrice e pulsanti compatti) ── -->
            <div
                v-if="showNewsletterBanner || showPatreonBanner"
                data-riquadri-promozionali
                class="order-last grid grid-cols-1 gap-4 sm:order-none"
                :class="showNewsletterBanner && showPatreonBanner ? 'lg:grid-cols-2' : ''"
            >
                <div
                    v-if="showNewsletterBanner"
                    class="relative flex flex-col justify-between gap-4 rounded-xl border border-border bg-card p-5 shadow-2xs"
                >
                    <button
                        type="button"
                        class="absolute top-3.5 right-3.5 cursor-pointer rounded-md p-1 text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                        aria-label="Chiudi avviso newsletter"
                        @click="closeBanner"
                    >
                        <X class="size-4" />
                    </button>

                    <div class="flex items-start gap-3.5 pr-7">
                        <div class="flex size-9 shrink-0 items-center justify-center rounded-lg border border-border bg-muted/50 text-foreground">
                            <Mail class="size-4" />
                        </div>
                        <div class="min-w-0">
                            <h3 class="text-sm font-semibold text-foreground">
                                Resta un passo avanti e tieniti aggiornato
                            </h3>
                            <p class="mt-1 text-xs leading-relaxed text-muted-foreground">
                                Iscriviti alla newsletter per ricevere in anteprima gli aggiornamenti tecnici, l'accesso ai nuovi moduli e tutte le novità sullo sviluppo futuro di KondoManager.
                            </p>
                        </div>
                    </div>

                    <div class="flex flex-col items-start justify-between gap-3 border-t border-border/60 pt-3.5 sm:flex-row sm:items-center">
                        <p class="max-w-sm text-[11.5px] leading-snug text-muted-foreground">
                            Gli aggiornamenti arrivano a
                            <strong class="font-medium text-foreground">{{ userEmail }}</strong>.
                            Puoi annullare l'iscrizione in qualsiasi momento.
                        </p>
                        <button
                            type="button"
                            :disabled="isSubscribing || isSuccess"
                            class="inline-flex h-7 shrink-0 cursor-pointer items-center justify-center rounded-md px-3 text-[11.5px] font-semibold whitespace-nowrap transition-colors disabled:opacity-65"
                            :class="
                                isSuccess
                                    ? 'bg-emerald-600 text-white'
                                    : 'bg-primary text-primary-foreground hover:bg-primary/90'
                            "
                            @click="subscribe"
                        >
                            <span v-if="isSubscribing" class="animate-pulse">Attivazione...</span>
                            <span v-else-if="isSuccess" class="inline-flex items-center gap-1.5">
                                <Check class="size-3.5" /> Fatto!
                            </span>
                            <span v-else>Attiva notifiche</span>
                        </button>
                    </div>
                </div>

                <div
                    v-if="showPatreonBanner"
                    class="relative flex flex-col justify-between gap-4 rounded-xl border border-border bg-card p-5 shadow-2xs"
                >
                    <button
                        type="button"
                        class="absolute top-3.5 right-3.5 cursor-pointer rounded-md p-1 text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                        aria-label="Chiudi avviso Patreon"
                        @click="closePatreonBanner"
                    >
                        <X class="size-4" />
                    </button>

                    <div class="flex items-start gap-3.5 pr-7">
                        <div class="flex size-9 shrink-0 items-center justify-center rounded-lg border border-border bg-muted/50 text-foreground">
                            <Heart class="size-4" />
                        </div>
                        <div class="min-w-0">
                            <h3 class="text-sm font-semibold text-foreground">
                                Unisciti a chi ha deciso di contribuire
                            </h3>
                            <p class="mt-1 text-xs leading-relaxed text-muted-foreground">
                                KondoManager cresce grazie alla sua community. Sostieni il software libero e open source.
                            </p>
                        </div>
                    </div>

                    <div class="flex flex-col items-start justify-between gap-3 border-t border-border/60 pt-3.5 sm:flex-row sm:items-center">
                        <p class="max-w-sm text-[11.5px] leading-snug text-muted-foreground">
                            Per una donazione una tantum, attiva l'abbonamento e cancellalo subito dopo l'iscrizione.
                        </p>
                        <a
                            href="https://www.patreon.com/KondoManager"
                            target="_blank"
                            rel="noopener"
                            class="inline-flex h-7 shrink-0 items-center justify-center rounded-md bg-primary px-3 text-[11.5px] font-semibold whitespace-nowrap text-primary-foreground transition-colors hover:bg-primary/90"
                        >
                            Supportaci su Patreon
                        </a>
                    </div>
                </div>
            </div>

            <!-- ── BARRA DELLE SCHEDE: una card con le voci sottolineate (Coda 834, decisione 1053) ── -->
            <!-- Sotto md le schede stanno nella barra fissa in basso (decisione 1464): qui resta, se c'è, solo il filtro del condominio. -->
            <div
                v-if="vedeLeSchede || condominioAttivo"
                data-nav-dashboard
                class="flex-wrap items-center gap-x-2 rounded-xl border border-border bg-card px-3 shadow-sm"
                :class="condominioAttivo ? 'flex' : 'hidden md:flex'"
            >
                <!-- Da md in su la riga delle schede, com'era; sotto, la barra in basso. -->
                <nav
                    v-if="vedeLeSchede"
                    ref="barraDelleVoci"
                    v-sfuma-ai-bordi
                    role="tablist"
                    class="relative -mb-px hidden max-w-full min-w-0 items-center gap-x-4 overflow-x-auto overflow-y-hidden [scrollbar-width:none] sm:flex-wrap sm:overflow-visible md:flex [&::-webkit-scrollbar]:hidden"
                >
                    <div
                        v-for="tab in vociDellaBarra"
                        :key="tab.chiave"
                        :data-voce-dashboard="tab.chiave"
                        class="inline-flex shrink-0 items-center gap-1.5 border-b-2 transition-colors"
                        :class="
                            schedaAttiva === tab.chiave
                                ? 'border-foreground font-semibold text-foreground'
                                : 'border-transparent font-medium text-muted-foreground hover:text-foreground'
                        "
                    >
                        <button
                            type="button"
                            role="tab"
                            :data-tab-dashboard="tab.chiave"
                            :aria-selected="schedaAttiva === tab.chiave"
                            class="inline-flex h-12 cursor-pointer items-center gap-2 text-[13.5px] transition-colors"
                            @click="schedaAttiva = tab.chiave"
                        >
                            <span class="relative inline-flex shrink-0" :title="tab.chiave === 'pianificatore' ? badgeDelPianificatore?.etichetta : undefined">
                                <component :is="tab.icona" class="size-4" />
                                <span
                                    v-if="tab.chiave === 'pianificatore' && badgeDelPianificatore"
                                    data-badge-pianificatore
                                    :data-stato-pianificatore="badgeDelPianificatore.stato"
                                    role="img"
                                    :title="badgeDelPianificatore.etichetta"
                                    :aria-label="badgeDelPianificatore.etichetta"
                                    class="absolute -top-0.5 -right-0.5 size-1.5 rounded-full"
                                    :class="badgeDelPianificatore.pallino"
                                />
                            </span>
                            <!-- La larghezza è sempre quella del grassetto: la voce aperta non spinge le altre. -->
                            <span
                                :data-testo="tab.etichetta"
                                class="inline-flex flex-col after:invisible after:h-0 after:font-semibold after:content-[attr(data-testo)] after:select-none"
                                >{{ tab.etichetta }}</span
                            >
                        </button>
                        <!-- Il pallino nero della vista predefinita si vede sempre (decisione 1054); sulla voce aperta, se non è la
                             predefinita, il cerchietto grigio per sceglierla. -->
                        <button
                            v-if="tab.chiave !== 'pianificatore' && (schedaAttiva === tab.chiave || vistaDashboard === tab.chiave)"
                            type="button"
                            data-azione="imposta-vista-predefinita"
                            :data-predefinita="vistaDashboard === tab.chiave ? 'si' : 'no'"
                            :aria-pressed="vistaDashboard === tab.chiave"
                            :aria-label="
                                vistaDashboard === tab.chiave
                                    ? `${tab.etichetta} è la vista predefinita`
                                    : `Imposta ${tab.etichetta} come vista predefinita`
                            "
                            class="inline-flex size-4 cursor-pointer items-center justify-center rounded-full focus-visible:ring-2 focus-visible:ring-neutral-400 focus-visible:outline-none"
                            @click.stop="impostaVistaDashboard(tab.chiave as VistaDashboardPredefinita)"
                        >
                            <span
                                data-pallino-predefinita
                                class="block size-2 rounded-full transition-colors"
                                :class="
                                    vistaDashboard === tab.chiave
                                        ? 'bg-neutral-950 dark:bg-white'
                                        : 'border-[1.5px] border-neutral-400 hover:border-neutral-950 dark:hover:border-white'
                                "
                            />
                        </button>
                        <!-- Il posto del pallino resta anche sulle voci chiuse: aprendo una voce le altre non si spostano. -->
                        <span v-else-if="tab.chiave !== 'pianificatore'" data-posto-pallino class="size-4 shrink-0" aria-hidden="true" />
                    </div>
                </nav>

                <div v-if="condominioAttivo" class="ml-auto flex items-center gap-2 py-2">
                    <button
                        type="button"
                        data-azione="rimuovi-filtro-condominio"
                        class="inline-flex h-[30px] cursor-pointer items-center gap-1.5 rounded-md border border-neutral-300 bg-card px-2.5 text-xs font-medium text-foreground transition-colors hover:bg-muted dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700"
                        @click="filtraCondominio(null)"
                    >
                        <span>Filtro attivo → Mostra tutti</span>
                        <X class="size-3.5" />
                    </button>
                </div>
            </div>

            <!-- ── SCHEDA 2: FINANZE ── -->
            <SchedaStatisticheStudio
                v-if="schedaAttiva === 'finanze' && statistiche"
                :statistiche="statistiche"
                :condominio-scelto="condominio_scelto"
                :f24-aperti="f24_aperti"
            />
            <!-- Le statistiche differite non ancora arrivate: l'icona degli elenchi, come le altre schede differite (decisione 1446). -->
            <AttesaDellaScheda v-else-if="schedaAttiva === 'finanze' && vedeLeSchede" data-caricamento-statistiche frase="Carico le cifre…">
                <div class="space-y-5">
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <div v-for="n in 4" :key="n" class="h-32" />
                    </div>
                    <div class="grid grid-cols-1 gap-4 lg:grid-cols-[minmax(0,1.65fr)_minmax(0,1fr)]">
                        <div class="h-80" />
                        <div class="h-80" />
                    </div>
                    <div class="h-64" />
                </div>
            </AttesaDellaScheda>

            <!-- ── SCHEDA 3: SCADENZE ── -->
            <SchedaScadenzeStudio
                v-else-if="schedaAttiva === 'scadenze' && vedeLeSchede"
                :scadenze="scadenze"
            />

            <!-- ── SCHEDA 4: MONITORAGGIO ── -->
            <SchedaMonitoraggioStudio
                v-else-if="schedaAttiva === 'monitoraggio' && vedeLeSchede"
                :monitoraggio="monitoraggio"
                :condominio-scelto="condominio_scelto"
            />

            <!-- ── SCHEDA 5: PIANIFICATORE (decisione 1053) ── -->
            <SchedaPianificatoreStudio
                v-else-if="schedaAttiva === 'pianificatore' && vedeLeSchede"
                :scheda="pianificatore_scheda"
                :avviso="pianificatore"
            />

            <!-- ── SCHEDA 1: PANORAMICA ── -->
            <template v-else>
                <!-- KPI CARDS -->
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div
                        class="group flex cursor-pointer flex-col justify-between overflow-hidden rounded-xl border border-border bg-card shadow-2xs transition-all hover:border-slate-300 hover:shadow-sm dark:hover:border-slate-700"
                        @click="navigateToCondomini"
                    >
                        <div class="p-4">
                            <div class="flex items-center justify-between gap-2 text-[12.5px] font-medium text-muted-foreground">
                                <span>{{ condominioAttivo ? 'Unità immobiliari' : 'Condomini registrati' }}</span>
                                <House class="size-4 shrink-0 text-muted-foreground" />
                            </div>
                            <div class="mt-2.5 flex items-baseline gap-2">
                                <span class="text-3xl font-bold tracking-tight text-foreground tabular-nums">
                                    {{ condominioAttivo ? (stats.total_unita ?? 0) : stats.total_condomini }}
                                </span>
                                <span
                                    v-if="!condominioAttivo && stats.total_unita !== undefined"
                                    class="text-xs text-muted-foreground tabular-nums"
                                >
                                    {{ stats.total_unita }} unità
                                </span>
                            </div>
                        </div>
                        <div class="flex items-center justify-between border-t border-border/60 bg-muted/30 px-4 py-2.5 text-xs font-medium text-foreground">
                            <span>Tutti i fabbricati</span>
                            <ArrowRight class="size-3.5 text-muted-foreground transition-transform group-hover:translate-x-0.5" />
                        </div>
                    </div>

                    <div
                        class="group flex cursor-pointer flex-col justify-between overflow-hidden rounded-xl border border-border bg-card shadow-2xs transition-all hover:border-slate-300 hover:shadow-sm dark:hover:border-slate-700"
                        @click="navigateToOpenSegnalazioni"
                    >
                        <div class="p-4">
                            <div class="flex items-center justify-between gap-2 text-[12.5px] font-medium text-muted-foreground">
                                <span>Segnalazioni aperte</span>
                                <TriangleAlert class="size-4 shrink-0 text-muted-foreground" />
                            </div>
                            <p class="mt-2.5 text-3xl font-bold tracking-tight text-foreground tabular-nums">
                                {{ stats.segnalazioni_aperte }}
                            </p>
                        </div>
                        <div class="flex items-center justify-between border-t border-border/60 bg-muted/30 px-4 py-2.5 text-xs font-medium text-foreground">
                            <span>{{ stats.segnalazioni_aperte > 0 ? 'Azione richiesta' : 'Nessuna segnalazione' }}</span>
                            <ArrowRight class="size-3.5 text-muted-foreground transition-transform group-hover:translate-x-0.5" />
                        </div>
                    </div>

                    <div
                        class="group flex cursor-pointer flex-col justify-between overflow-hidden rounded-xl border border-border bg-card shadow-2xs transition-all hover:border-slate-300 hover:shadow-sm dark:hover:border-slate-700"
                        @click="navigateToUpcomingEventi"
                    >
                        <div class="p-4">
                            <div class="flex items-center justify-between gap-2 text-[12.5px] font-medium text-muted-foreground">
                                <span>Scadenze imminenti</span>
                                <CalendarClock class="size-4 shrink-0 text-muted-foreground" />
                            </div>
                            <p class="mt-2.5 text-3xl font-bold tracking-tight text-foreground tabular-nums">
                                {{ stats.scadenze_imminenti }}
                            </p>
                        </div>
                        <div class="flex items-center justify-between border-t border-border/60 bg-muted/30 px-4 py-2.5 text-xs font-medium text-foreground">
                            <span>Prossimi 7 giorni</span>
                            <ArrowRight class="size-3.5 text-muted-foreground transition-transform group-hover:translate-x-0.5" />
                        </div>
                    </div>

                    <div
                        class="group flex cursor-pointer flex-col justify-between overflow-hidden rounded-xl border border-border bg-card shadow-2xs transition-all hover:border-slate-300 hover:shadow-sm dark:hover:border-slate-700"
                        @click="navigateToDocumenti"
                    >
                        <div class="space-y-2 p-4">
                            <div class="flex items-center justify-between gap-2 text-[12.5px] font-medium text-muted-foreground">
                                <span>Archiviazione</span>
                                <HardDrive class="size-4 shrink-0 text-muted-foreground" />
                            </div>
                            <div class="flex items-baseline gap-2">
                                <span class="text-3xl font-bold tracking-tight text-foreground tabular-nums">
                                    {{ stats.storage.used_formatted }}
                                </span>
                                <span class="text-xs text-muted-foreground tabular-nums">
                                    {{ stats.storage.total_files }} file archiviati
                                </span>
                            </div>
                            <div v-if="storagePercent !== null">
                                <div class="mb-1 flex items-center justify-between text-[11px] text-muted-foreground">
                                    <span>Utilizzo</span>
                                    <span class="font-semibold tabular-nums">{{ storagePercent }}%</span>
                                </div>
                                <div class="h-1.5 w-full overflow-hidden rounded-full bg-muted">
                                    <div
                                        class="h-full rounded-full transition-all duration-700"
                                        :class="{
                                            'bg-rose-500': storagePercent > 85,
                                            'bg-amber-500': storagePercent > 65 && storagePercent <= 85,
                                            'bg-emerald-500': storagePercent <= 65,
                                        }"
                                        :style="{ width: storagePercent + '%' }"
                                    />
                                </div>
                            </div>
                        </div>
                        <div class="flex items-center justify-between border-t border-border/60 bg-muted/30 px-4 py-2.5 text-xs font-medium text-foreground">
                            <span>Archivio documenti</span>
                            <ArrowRight class="size-3.5 text-muted-foreground transition-transform group-hover:translate-x-0.5" />
                        </div>
                    </div>
                </div>

                <!-- ── PANORAMICA DELLO STUDIO: ATTIVITÀ RECENTI A TAB + CONDOMINI RECENTI ── -->
                <div
                    v-if="vedeLeSchede"
                    class="grid grid-cols-1 gap-4 lg:grid-cols-[minmax(0,1.45fr)_minmax(0,1fr)]"
                >
                    <AttivitaRecentiStudio
                        :segnalazioni="segnalazioni"
                        :comunicazioni="comunicazioni"
                        :documenti="documenti"
                        :eventi="eventi"
                    />

                    <!-- Condomini recenti -->
                    <div
                        data-blocco-condomini-recenti
                        class="flex flex-col overflow-hidden rounded-xl border border-border bg-card shadow-2xs"
                    >
                        <div class="flex items-center justify-between gap-3 border-b border-border/60 px-5 py-4">
                            <div class="min-w-0">
                                <h2 class="text-[15px] font-semibold text-foreground">Condomini recenti</h2>
                                <p class="mt-0.5 text-xs text-muted-foreground">
                                    Accedi subito al gestionale operativo
                                </p>
                            </div>
                            <Link
                                :href="route('condomini.index')"
                                class="inline-flex h-7 shrink-0 items-center rounded-md border border-border bg-card px-2.5 text-[11.5px] font-medium text-foreground shadow-2xs transition-colors hover:bg-muted/60 tabular-nums"
                            >
                                Tutti ({{ stats.total_condomini }})
                            </Link>
                        </div>

                        <!-- I condomini arrivano con le statistiche, differite: intanto lo spazio delle righe che verranno, e se l'attesa si allunga
                             l'icona degli elenchi (decisione 1446). -->
                        <AttesaDellaScheda
                            v-if="!statistiche"
                            data-caricamento-condomini-recenti
                            class="flex-1"
                            compatta
                            frase="Carico i condomini…"
                        >
                            <div class="divide-y divide-border/60">
                                <div v-for="n in righeInArrivo" :key="n" data-riga-in-arrivo class="px-5 py-3"><div class="h-9" /></div>
                            </div>
                        </AttesaDellaScheda>

                        <div
                            v-else-if="condominiRecenti.length === 0"
                            class="flex flex-1 p-5"
                        >
                            <div class="flex flex-1 flex-col items-center justify-center rounded-xl border border-dashed border-border bg-muted/20 px-6 py-10 text-center">
                                <div class="flex size-11 items-center justify-center rounded-xl border border-border/80 bg-card text-muted-foreground shadow-2xs">
                                    <House class="size-5" />
                                </div>
                                <p class="mt-3.5 text-sm font-semibold text-foreground">
                                    Nessun condominio registrato
                                </p>
                                <p class="mt-1 text-xs leading-relaxed text-muted-foreground">
                                    I fabbricati dello studio appariranno qui con accesso rapido al gestionale.
                                </p>
                            </div>
                        </div>

                        <div v-else class="flex-1 divide-y divide-border/60">
                            <div
                                v-for="condominio in condominiRecenti"
                                :key="condominio.id"
                                class="flex items-center justify-between gap-3 px-5 py-3 transition-colors hover:bg-muted/35"
                            >
                                <div class="min-w-0">
                                    <div class="truncate text-[13px] font-semibold text-foreground max-md:whitespace-normal">
                                        {{ condominio.nome }}
                                    </div>
                                    <!-- Senza rate la riga dice solo le unità: «Nessuna rata» lo dice già il badge a destra. -->
                                    <div class="mt-0.5 text-xs text-muted-foreground tabular-nums">
                                        {{ condominio.unita }} unità<template v-if="condominio.stato !== 'senza_dati'">
                                            · Riscossione {{ String(condominio.tasso_riscossione).replace('.', ',') }}%</template
                                        >
                                    </div>
                                </div>
                                <div class="flex shrink-0 items-center gap-1.5">
                                    <!-- Le parole e i colori della scheda «Finanze»: lo stato qui è solo la riscossione (`condomini_salute`). -->
                                    <span
                                        data-stato-condominio
                                        class="rounded-md border px-1.5 py-[1px] text-[11px] leading-tight font-semibold"
                                        :class="classiStatoSalute(condominio.stato).badge"
                                    >
                                        {{ etichettaStatoSalute(condominio.stato) }}
                                    </span>
                                    <button
                                        type="button"
                                        :data-apri-condominio="condominio.id"
                                        class="inline-flex h-6 cursor-pointer items-center gap-1 rounded-md border border-border bg-muted px-2 text-[11px] font-medium text-foreground transition-colors hover:border-neutral-950 hover:bg-neutral-950 hover:text-white dark:hover:border-white dark:hover:bg-white dark:hover:text-neutral-950"
                                        @click="apriGestionale(condominio.gestionale_url)"
                                    >
                                        <span>Apri</span>
                                        <ArrowRight class="size-3" />
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div class="flex items-center justify-between gap-2 border-t border-border/60 bg-muted/30 px-5 py-2.5 text-xs">
                            <span v-if="!statistiche" class="h-3 w-40" aria-hidden="true" />
                            <span v-else class="text-muted-foreground tabular-nums">
                                <template v-if="condominiDaAttenzionare > 0">
                                    {{ condominiDaAttenzionare }}
                                    {{ condominiDaAttenzionare === 1 ? 'condominio richiede' : 'condomini richiedono' }}
                                    attenzione
                                </template>
                                <template v-else>Tutti i condomini regolari</template>
                            </span>
                            <button
                                type="button"
                                data-vai-monitoraggio
                                class="cursor-pointer font-semibold text-foreground underline underline-offset-2"
                                @click="schedaAttiva = 'monitoraggio'"
                            >
                                Vai a Monitoraggio →
                            </button>
                        </div>
                    </div>
                </div>

                <!-- ── WIDGET CLASSICI (profili del pannello senza vista condomini/statistiche, decisione 137) ── -->
                <div v-else class="grid gap-4 md:grid-cols-2">
                    <div class="flex flex-col overflow-hidden rounded-xl border border-border bg-card shadow-2xs">
                        <div class="flex items-center justify-between gap-3 border-b border-border/60 px-5 py-4">
                            <div class="min-w-0 flex-1">
                                <h2 class="truncate text-[15px] font-semibold text-foreground max-md:whitespace-normal">
                                    {{ trans('comunicazioni.header.widget_communications_title') }}
                                </h2>
                                <p class="mt-0.5 truncate text-xs text-muted-foreground max-md:whitespace-normal">
                                    {{ trans('comunicazioni.header.widget_communications_description') }}
                                </p>
                            </div>
                            <Link
                                v-if="hasPermission([Permission.VIEW_COMUNICAZIONI])"
                                :href="route(generateRoute('comunicazioni.index'))"
                                class="inline-flex h-8 shrink-0 items-center justify-center rounded-lg border border-border bg-card px-3 text-xs font-medium text-foreground shadow-2xs transition-colors hover:bg-muted/60"
                            >
                                {{ trans('comunicazioni.actions.view_all_communications') }}
                            </Link>
                        </div>
                        <div class="flex-1 p-2">
                            <ComunicazioniList
                                v-if="hasPermission([Permission.VIEW_COMUNICAZIONI]) && comunicazioni"
                                :comunicazioni="comunicazioni"
                                :routeName="'comunicazioni.show'"
                            />
                            <div v-else class="flex items-center gap-2 px-4 py-6 text-xs text-muted-foreground">
                                <AlertCircle class="size-4 shrink-0" />
                                {{ trans('comunicazioni.dialogs.no_view_permission') }}
                            </div>
                        </div>
                    </div>

                    <div class="flex flex-col overflow-hidden rounded-xl border border-border bg-card shadow-2xs">
                        <div class="flex items-center justify-between gap-3 border-b border-border/60 px-5 py-4">
                            <div class="min-w-0 flex-1">
                                <h2 class="truncate text-[15px] font-semibold text-foreground max-md:whitespace-normal">
                                    {{ trans('segnalazioni.header.widget_tickets_title') }}
                                </h2>
                                <p class="mt-0.5 truncate text-xs text-muted-foreground max-md:whitespace-normal">
                                    {{ trans('segnalazioni.header.widget_tickets_description') }}
                                </p>
                            </div>
                            <Link
                                v-if="hasPermission([Permission.VIEW_SEGNALAZIONI])"
                                :href="route(generateRoute('segnalazioni.index'))"
                                class="inline-flex h-8 shrink-0 items-center justify-center rounded-lg border border-border bg-card px-3 text-xs font-medium text-foreground shadow-2xs transition-colors hover:bg-muted/60"
                            >
                                {{ trans('segnalazioni.actions.view_all_tickets') }}
                            </Link>
                        </div>
                        <div class="flex-1 p-2">
                            <SegnalazioniList
                                v-if="hasPermission([Permission.VIEW_SEGNALAZIONI]) && segnalazioni"
                                :segnalazioni="segnalazioni"
                                :routeName="'segnalazioni.show'"
                            />
                            <div v-else class="flex items-center gap-2 px-4 py-6 text-xs text-muted-foreground">
                                <AlertCircle class="size-4 shrink-0" />
                                {{ trans('segnalazioni.dialogs.no_view_permission') }}
                            </div>
                        </div>
                    </div>

                    <div class="flex flex-col overflow-hidden rounded-xl border border-border bg-card shadow-2xs">
                        <div class="flex items-center justify-between gap-3 border-b border-border/60 px-5 py-4">
                            <div class="min-w-0 flex-1">
                                <h2 class="truncate text-[15px] font-semibold text-foreground max-md:whitespace-normal">Ultimi documenti</h2>
                                <p class="mt-0.5 truncate text-xs text-muted-foreground max-md:whitespace-normal">
                                    Elenco degli ultimi documenti in archivio caricati
                                </p>
                            </div>
                            <Link
                                v-if="hasPermission([Permission.VIEW_ARCHIVE_DOCUMENTS])"
                                :href="route(generateRoute('documenti.index'))"
                                class="inline-flex h-8 shrink-0 items-center justify-center rounded-lg border border-border bg-card px-3 text-xs font-medium text-foreground shadow-2xs transition-colors hover:bg-muted/60"
                            >
                                Visualizza tutti
                            </Link>
                        </div>
                        <div class="flex-1 p-2">
                            <DocumentiList
                                v-if="hasPermission([Permission.VIEW_ARCHIVE_DOCUMENTS]) && documenti"
                                :documenti="documenti"
                            />
                            <div v-else class="flex items-center gap-2 px-4 py-6 text-xs text-muted-foreground">
                                <AlertCircle class="size-4 shrink-0" />
                                Non hai permessi sufficienti per visualizzare documenti in archivio!
                            </div>
                        </div>
                    </div>

                    <div class="flex flex-col overflow-hidden rounded-xl border border-border bg-card shadow-2xs">
                        <div class="flex items-center justify-between gap-3 border-b border-border/60 px-5 py-4">
                            <div class="min-w-0 flex-1">
                                <h2 class="truncate text-[15px] font-semibold text-foreground max-md:whitespace-normal">
                                    Prossime scadenze in agenda
                                </h2>
                                <p class="mt-0.5 truncate text-xs text-muted-foreground max-md:whitespace-normal">
                                    Elenco delle scadenze nei prossimi giorni
                                </p>
                            </div>
                            <Link
                                v-if="hasPermission([Permission.VIEW_EVENTS])"
                                :href="route(generateRoute('eventi.index'))"
                                class="inline-flex h-8 shrink-0 items-center justify-center rounded-lg border border-border bg-card px-3 text-xs font-medium text-foreground shadow-2xs transition-colors hover:bg-muted/60"
                            >
                                Visualizza tutte
                            </Link>
                        </div>
                        <div class="custom-scrollbar max-h-[420px] flex-1 overflow-y-auto p-2">
                            <template v-if="hasPermission([Permission.VIEW_EVENTS]) && eventi">
                                <InfiniteScroll data="eventi" preserve-url>
                                    <EventiList :eventi="eventi.data" />
                                    <template #loading>
                                        <div class="flex items-center justify-center py-6 text-muted-foreground">
                                            <Loader2 class="size-5 animate-spin" />
                                        </div>
                                    </template>
                                </InfiniteScroll>
                            </template>
                            <div v-else class="flex items-center gap-2 px-4 py-6 text-xs text-muted-foreground">
                                <AlertCircle class="size-4 shrink-0" />
                                Non hai permessi sufficienti per visualizzare le scadenze in agenda!
                            </div>
                        </div>
                    </div>
                </div>
            </template>
        </div>

        <!-- Sul telefono le cinque schede nella barra fissa in basso, come nel gestionale (decisioni 1420 e 1464): un tocco cambia scheda e porta la
             pagina in cima. Il pallino del pianificatore resta sull'orologio. -->
        <BarraSchedeInBasso v-if="vedeLeSchede" schede :voci="vociInBasso" etichetta="Le schede della dashboard" @scegli="scegliDalBasso">
            <template #icona="{ voce }">
                <span
                    v-if="voce.chiave === 'pianificatore' && badgeDelPianificatore"
                    data-badge-pianificatore-in-basso
                    :data-stato-pianificatore="badgeDelPianificatore.stato"
                    role="img"
                    :title="badgeDelPianificatore.etichetta"
                    :aria-label="badgeDelPianificatore.etichetta"
                    class="absolute -top-0.5 -right-0.5 size-1.5 rounded-full"
                    :class="badgeDelPianificatore.pallino"
                />
            </template>
        </BarraSchedeInBasso>
    </AppLayout>
</template>
