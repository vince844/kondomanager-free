<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La pagina «Commenti» dello studio a card (decisione 940), sul modello della pagina «Allegati».
 *
 * - In alto le linguette dello stato, come nei documenti (decisione 971): «Tutti», «Pubblicati», «In attesa», «Nascosti»
 *   (solo a chi modera) (parametro `stato`, una alla volta); a destra la Guida.
 * - Le card: «Nelle segnalazioni» e «Nelle comunicazioni» (la voce del gruppo «Dove» del menu, scelta da sola) e «Questo
 *   mese» (parametro `card`). Valgono insieme alla linguetta.
 * - La barra: ricerca, «Tutti i condomini», il menu «Filtri» con le date, il conteggio; sotto, le etichette.
 * - La selezione: un'azione in blocco c'è se vale per almeno uno dei scelti; il server la applica a ognuno con le regole
 *   della scheda e dice quanti ne ha fatti.
 * - Ogni commento è una `CardCommentoStudio`, con la risposta dentro la card.
 *
 * Le regole delle card e dei filtri sono nel server (`App\Services\Commenti\CardElencoCommenti`). Ogni cambio è una visita
 * parziale (standard 16): i filtri chiedono l'elenco, le azioni anche i numeri.
 */
import { computed, onMounted, ref, watch } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { BookOpen, Check, CircleCheck, Eye, EyeOff, Megaphone, MessageSquare, Search, Trash2, Wrench, X } from 'lucide-vue-next';
import Alert from '@/components/Alert.vue';
import ElencoInCaricamento from '@/components/ElencoInCaricamento.vue';
import BarraPaginazioneElenco from '@/components/BarraPaginazioneElenco.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import LinguetteStatoElenco, { type Linguetta } from '@/components/LinguetteStatoElenco.vue';
import type { GruppoFiltri } from '@/components/MenuFiltriAGruppi.vue';
import CardCommentoStudio from '@/components/commenti/CardCommentoStudio.vue';
import BarraFiltriModerazione from '@/components/moderazione/BarraFiltriModerazione.vue';
import BarraSceltaElenco from '@/components/moderazione/BarraSceltaElenco.vue';
import CasellaTuttiElenco from '@/components/moderazione/CasellaTuttiElenco.vue';
import CardNumeriElenco, { type CardNumero } from '@/components/moderazione/CardNumeriElenco.vue';
import GuidaModerazioneStudio from '@/components/moderazione/GuidaModerazioneStudio.vue';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useConfermaEliminazione } from '@/composables/useConfermaEliminazione';
import { useElencoModerazione } from '@/composables/useElencoModerazione';
import AppLayout from '@/layouts/AppLayout.vue';
import { doveDaSola, vociDopoLaCard, type VoceDove } from '@/lib/moderazione/cardDove';
import { rigaSubito, spostaNelConteggio } from '@/lib/rigaSubito';
import type { CommentiFiltri, CommentoRigaPagina, CommentoStatoPagina } from '@/types/commentiPagina';
import type { Flash } from '@/types/flash';

interface PaginatedCommenti {
    data: CommentoRigaPagina[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
}

const props = withDefaults(
    defineProps<{
        commenti: PaginatedCommenti;
        filtri: CommentiFiltri;
        condomini: Array<{ id: number; nome: string }>;
        conteggi_card?: { tutti: number; pubblicati?: number; in_attesa: number; nascosti: number; questo_mese: number } | null;
        conteggi_filtri?: Record<string, number> | null;
        puo_moderare?: boolean;
        commenti_per_condominio?: Record<string, number> | null;
    }>(),
    {
        conteggi_card: null,
        conteggi_filtri: null,
        puo_moderare: false,
        commenti_per_condominio: null,
    },
);

const page = usePage<{ flash?: { message?: Flash } }>();
const flashMessage = computed(() => page.props.flash?.message);
const guidaAperta = ref(false);

// Standard 16: i filtri chiedono l'elenco; le azioni anche i numeri, che un'approvazione o una risposta cambiano.
const PROPS_DOPO_AZIONE = ['commenti', 'flash', 'conteggi_card', 'conteggi_filtri', 'commenti_per_condominio', 'commenti_in_attesa', 'inbox_count'];

const scelti = ref<number[]>([]);
const rispostaAperta = ref<number | null>(null);

const { inCorso, caricamentoVisibile, precarica, filtroMostrato, vai, vaiAPagina, cambiaRighe } = useElencoModerazione({
    rotta: 'admin.commenti.index',
    filtri: () => props.filtri,
    perPage: () => props.commenti.per_page,
    only: ['commenti', 'filtri', 'flash'],
    primaDiAndare: () => {
        scelti.value = [];
        rispostaAperta.value = null;
    },
});

const tutti = computed(() => props.conteggi_card?.tutti ?? props.commenti.total);

// ── Le linguette dello stato (decisione 971) ─────────────────────────────────────────────────────────────────────────
// I valori sono quelli del commento: `pubblicato`, `in_attesa`, `nascosto`. Si escludono, quindi niente riga. I nascosti
// li vede solo chi modera: agli altri la linguetta direbbe sempre zero.
// La linguetta e le card si accendono al clic, prima che il server risponda (`filtroMostrato`).
const statoAttivo = computed(() => filtroMostrato('stato') || 'tutti');

const linguette = computed<Linguetta[]>(() => {
    const inAttesa = props.conteggi_card?.in_attesa ?? 0;
    return [
        { chiave: 'tutti', etichetta: 'Tutti', numero: tutti.value },
        { chiave: 'pubblicato', etichetta: 'Pubblicati', numero: props.conteggi_card?.pubblicati ?? 0 },
        { chiave: 'in_attesa', etichetta: 'In attesa', numero: inAttesa, evidenzia: inAttesa > 0 },
        ...(props.puo_moderare ? [{ chiave: 'nascosto', etichetta: 'Nascosti', numero: props.conteggi_card?.nascosti ?? 0 }] : []),
    ];
});

function scegliStato(chiave: string): void {
    vai({ stato: chiave === 'tutti' ? null : chiave });
}

/** Passando sopra una linguetta la risposta del server si prepara: al clic l'elenco cambia senza attesa. */
function preparaStato(chiave: string): void {
    precarica({ stato: chiave === 'tutti' ? null : chiave });
}

// ── Le card: dove sono e «Questo mese» ───────────────────────────────────────────────────────────────────────────────
const questoMese = computed(() => filtroMostrato('card') === 'questo_mese');

const card = computed<CardNumero[]>(() => {
    const dove = doveDaSola(filtroMostrato('filtri'));
    return [
        { chiave: 'segnalazioni', etichetta: 'Nelle segnalazioni', icona: Wrench, numero: props.conteggi_filtri?.segnalazioni ?? 0, attiva: dove === 'segnalazioni' },
        { chiave: 'comunicazioni', etichetta: 'Nelle comunicazioni', icona: Megaphone, numero: props.conteggi_filtri?.comunicazioni ?? 0, attiva: dove === 'comunicazioni' },
        { chiave: 'questo_mese', etichetta: 'Questo mese', pallino: 'bg-sky-500', numero: props.conteggi_card?.questo_mese ?? 0, attiva: questoMese.value },
    ];
});

/** Il cambio di un clic su una card: «Questo mese» si accende e si spegne, le altre tolgono o mettono la loro voce. */
function cambioDellaCard(chiave: string): { card: string | null } | { filtri: string[] } {
    if (chiave === 'questo_mese') return { card: questoMese.value ? null : 'questo_mese' };
    return { filtri: vociDopoLaCard(filtroMostrato('filtri'), chiave as VoceDove) };
}

function scegliCard(chiave: string): void {
    vai(cambioDellaCard(chiave));
}

/** Passando sopra una card (o toccandola) si prepara la stessa richiesta che farà il clic. */
function preparaCard(chiave: string): void {
    precarica(cambioDellaCard(chiave));
}

// ── Il menu «Filtri» ─────────────────────────────────────────────────────────────────────────────────────────────────
const gruppiFiltri = computed<GruppoFiltri[]>(() => {
    const n = (voce: string) => props.conteggi_filtri?.[voce] ?? null;
    return [
        {
            chiave: 'dove',
            titolo: 'Dove',
            voci: [
                { valore: 'segnalazioni', etichetta: 'Nelle segnalazioni', numero: n('segnalazioni') },
                { valore: 'comunicazioni', etichetta: 'Nelle comunicazioni', numero: n('comunicazioni') },
            ],
        },
        { chiave: 'discussione', titolo: 'Discussione', voci: [{ valore: 'discussioni', etichetta: 'Con una persona', numero: n('discussioni') }] },
        {
            chiave: 'chi',
            titolo: 'Scritti da',
            voci: [
                { valore: 'studio', etichetta: 'Lo studio', numero: n('studio') },
                { valore: 'portale', etichetta: 'I condòmini, dal portale', numero: n('portale') },
            ],
        },
        { chiave: 'testo', titolo: 'Testo', voci: [{ valore: 'modificati', etichetta: 'Modificati', numero: n('modificati') }] },
    ];
});

const elemento = computed(() => {
    if (!props.filtri.elemento) return null;
    const tipo = props.filtri.tipo === 'comunicazioni' ? 'Comunicazione' : 'Segnalazione';
    return `${tipo}: ${props.filtri.elemento_nome || `n. ${props.filtri.elemento}`}`;
});

const haFiltri = computed(
    () =>
        props.filtri.cerca !== '' ||
        statoAttivo.value !== 'tutti' ||
        questoMese.value ||
        props.filtri.filtri.length > 0 ||
        props.filtri.condominio_id !== null ||
        !!props.filtri.elemento ||
        props.filtri.dal !== '' ||
        props.filtri.al !== '',
);

function azzera(): void {
    vai({ cerca: null, stato: null, card: null, filtri: null, condominio_id: null, elemento: null, tipo: null, dal: null, al: null });
}

const conteggio = computed(() => (props.commenti.total === 1 ? '1 commento' : `${props.commenti.total} commenti`));

// ── La selezione ─────────────────────────────────────────────────────────────────────────────────────────────────────
const righeScelte = computed(() => props.commenti.data.filter((r) => scelti.value.includes(r.id)));
// Come prima: un'azione in blocco c'è se vale per almeno uno dei scelti; il server dice quanti ne ha fatti e quanti no.
const approvaScelti = computed(() => righeScelte.value.some((r) => r.puo_approvare));
const nascondiScelti = computed(() => righeScelte.value.some((r) => r.puo_nascondere));
const mostraScelti = computed(() => righeScelte.value.some((r) => r.puo_mostrare));
const eliminaScelti = computed(() => righeScelte.value.some((r) => r.puo_eliminare));

function alternaScelta(riga: CommentoRigaPagina): void {
    scelti.value = scelti.value.includes(riga.id) ? scelti.value.filter((id) => id !== riga.id) : [...scelti.value, riga.id];
}

// ── Le azioni sulla riga: le rotte della scheda, così le notifiche sono le stesse ────────────────────────────────────
// La riga cambia subito (`rigaSubito`), prima che il server risponda: esce dalla linguetta che non la mostrerebbe più, e
// con lei cambiano i numeri delle linguette e quello accanto a «Commenti» nel menu in alto. La risposta porta quelli veri.
const azioneInCorso = ref(false);

const NUMERO_DELLO_STATO: Record<CommentoStatoPagina, string> = { pubblicato: 'pubblicati', in_attesa: 'in_attesa', nascosto: 'nascosti' };

function suRiga(nomeRotta: string, riga: CommentoRigaPagina, cambia: Partial<CommentoRigaPagina>, fine?: () => void): void {
    azioneInCorso.value = true;
    router.post(route(nomeRotta, riga.id), {}, {
        ...rigaSubito<CommentoRigaPagina>({
            prop: 'commenti',
            id: riga.id,
            cambia: () => cambia,
            esce: (dopo, pagina) => {
                const stato = (pagina.filtri as CommentiFiltri | undefined)?.stato;
                return Boolean(stato) && stato !== dopo.stato;
            },
            altro: (prima, dopo, pagina) => ({
                conteggi_card: spostaNelConteggio(pagina.conteggi_card, NUMERO_DELLO_STATO[prima.stato], NUMERO_DELLO_STATO[dopo.stato]),
                ...(prima.stato === 'in_attesa' && dopo.stato !== 'in_attesa' && typeof pagina.commenti_in_attesa === 'number'
                    ? { commenti_in_attesa: Math.max(0, pagina.commenti_in_attesa - 1) }
                    : {}),
            }),
        }),
        only: PROPS_DOPO_AZIONE,
        onFinish: () => {
            azioneInCorso.value = false;
            fine?.();
        },
    });
}

const approva = (riga: CommentoRigaPagina) => suRiga('admin.commenti.approva', riga, { stato: 'pubblicato', puo_approvare: false });
const mostra = (riga: CommentoRigaPagina) => suRiga('admin.commenti.mostra', riga, { stato: 'pubblicato', puo_mostrare: false });

const occultamento = useConfermaEliminazione<CommentoRigaPagina>();
const eliminazione = useConfermaEliminazione<CommentoRigaPagina>();

function confermaNascondi(): void {
    occultamento.conferma((riga) =>
        suRiga('admin.commenti.modera', riga, { stato: 'nascosto', puo_nascondere: false }, () => occultamento.conclusa()),
    );
}

function confermaElimina(): void {
    eliminazione.conferma((riga) => {
        router.delete(route('admin.commenti.destroy', riga.id), {
            preserveScroll: true,
            only: PROPS_DOPO_AZIONE,
            onSuccess: () => {
                scelti.value = scelti.value.filter((id) => id !== riga.id);
            },
            onFinish: () => eliminazione.conclusa(),
        });
    });
}

function apriRisposta(riga: CommentoRigaPagina): void {
    rispostaAperta.value = riga.id;
}

// ── «Modifica»: il testo del commento ────────────────────────────────────────────────────────────────────────────────
const MAX_CARATTERI = 5000;
const rigaModifica = ref<CommentoRigaPagina | null>(null);
const apertaModifica = ref(false);
const formModifica = useForm({ corpo: '' });

function apriModifica(riga: CommentoRigaPagina): void {
    rigaModifica.value = riga;
    formModifica.reset();
    formModifica.clearErrors();
    formModifica.corpo = riga.testo;
    apertaModifica.value = true;
}

function salvaModifica(): void {
    const riga = rigaModifica.value;
    if (!riga || !formModifica.corpo.trim() || formModifica.corpo.length > MAX_CARATTERI) return;
    formModifica.patch(route('admin.commenti.update', riga.id), {
        preserveScroll: true,
        only: PROPS_DOPO_AZIONE,
        onSuccess: () => {
            // La finestra è una sola per tutte le righe: la risposta chiude quella della sua riga, non una riaperta su un'altra.
            if (rigaModifica.value?.id === riga.id) apertaModifica.value = false;
        },
    });
}

watch(
    () => formModifica.corpo,
    () => {
        if (formModifica.errors.corpo) formModifica.clearErrors('corpo');
    },
);

// ── Le azioni in blocco: una rotta per azione, che applica la regola commento per commento ──────────────────────────
// L'azione scelta e la finestra aperta sono due cose: il pulsante della finestra prima la chiude e poi conferma, e se la
// chiusura cancellasse l'azione la conferma non saprebbe più che cosa fare (non partiva niente).
const confermaBlocco = ref<'elimina' | 'nascondi' | null>(null);
const bloccoAperto = ref(false);

function chiediBlocco(azione: 'elimina' | 'nascondi'): void {
    confermaBlocco.value = azione;
    bloccoAperto.value = true;
}

function inBlocco(nomeRotta: string): void {
    azioneInCorso.value = true;
    router.post(route(nomeRotta), { ids: scelti.value }, {
        preserveScroll: true,
        only: PROPS_DOPO_AZIONE,
        onSuccess: () => {
            scelti.value = [];
        },
        onFinish: () => {
            azioneInCorso.value = false;
            bloccoAperto.value = false;
        },
    });
}

function confermaInBlocco(): void {
    if (confermaBlocco.value === 'elimina' && eliminaScelti.value) inBlocco('admin.commenti.elimina-in-blocco');
    else if (confermaBlocco.value === 'nascondi' && nascondiScelti.value) inBlocco('admin.commenti.nascondi-in-blocco');
}

const scrollToTop = () => window.scrollTo({ top: 0, behavior: 'smooth' });

onMounted(() => {
    if (flashMessage.value) scrollToTop();
});

watch(flashMessage, (nuovo) => {
    if (nuovo) scrollToTop();
});

defineExpose({ vai, scelti, rispostaAperta, approva, inBlocco });

const pulsanteBlocco =
    'inline-flex h-[30px] shrink-0 cursor-pointer items-center gap-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-2.5 text-xs font-semibold whitespace-nowrap text-foreground shadow-2xs transition-colors hover:bg-muted/70 disabled:opacity-60';
</script>

<template>
    <Head title="Commenti" />

    <AppLayout :breadcrumbs="[]" sfondo="grigio">
        <div class="min-h-full">
            <div class="mx-auto w-full max-w-7xl space-y-5 px-4 py-6 sm:px-6">
                <h1 class="sr-only">Commenti</h1>

                <!-- RIGA 1: le linguette dello stato; a destra la Guida. Al telefono la Guida sopra e le linguette sotto, come nei
                     documenti -->
                <div class="flex flex-col-reverse gap-2.5 sm:flex-row sm:items-center sm:justify-between">
                    <LinguetteStatoElenco :linguette="linguette" :attiva="statoAttivo" aria-label="Stato dei commenti" @scegli="scegliStato" @prepara="preparaStato" />

                    <div class="flex shrink-0 items-center justify-end gap-2">
                        <button
                            type="button"
                            data-azione="guida"
                            class="inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-2.5 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
                            @click="guidaAperta = true"
                        >
                            <BookOpen class="size-3.5 shrink-0" aria-hidden="true" />
                            <span>Guida</span>
                        </button>
                    </div>
                </div>

                <!-- RIGA 2: le card, dove sono e «Questo mese» -->
                <CardNumeriElenco v-if="tutti > 0" :card="card" nome="commenti" aria-label="Dove sono e commenti di questo mese" @scegli="scegliCard" @prepara="preparaCard" />

                <!-- RIGA 3: ricerca, condomini, «Filtri», conteggio; sotto le etichette -->
                <BarraFiltriModerazione
                    :in-selezione="scelti.length > 0"
                    :cerca="filtri.cerca"
                    segnaposto-ricerca="Cerca nei commenti…"
                    etichetta-ricerca="Cerca nei commenti"
                    :condomini="condomini"
                    :per-condominio="commenti_per_condominio"
                    :condominio="filtri.condominio_id"
                    :gruppi="gruppiFiltri"
                    :voci="filtri.filtri"
                    titolo-date="Scritti"
                    :dal="filtri.dal"
                    :al="filtri.al"
                    :elemento="elemento"
                    :conteggio="conteggio"
                    :con-card="statoAttivo !== 'tutti' || questoMese"
                    @cerca="vai({ cerca: $event || null })"
                    @condominio="vai({ condominio_id: $event })"
                    @voci="vai({ filtri: $event.length > 0 ? $event : null })"
                    @date="vai({ dal: $event.dal || null, al: $event.al || null })"
                    @togli-elemento="vai({ elemento: null, tipo: null })"
                    @azzera="azzera"
                >
                    <!-- La selezione (decisione 944): la casella accanto alla ricerca; con qualcosa di scelto le azioni al posto dei filtri -->
                    <template #casella>
                        <CasellaTuttiElenco
                            :scelti="scelti.length"
                            :righe="commenti.data.length"
                            @tutti="scelti = commenti.data.map((r) => r.id)"
                            @nessuno="scelti = []"
                        />
                    </template>
                    <template #selezione>
                        <BarraSceltaElenco
                            :scelti="scelti.length"
                            :righe="commenti.data.length"
                            @tutti="scelti = commenti.data.map((r) => r.id)"
                            @nessuno="scelti = []"
                        >
                            <button v-if="approvaScelti" type="button" data-azione-blocco="approva" :disabled="azioneInCorso" :class="pulsanteBlocco" @click="inBlocco('admin.commenti.approva-in-blocco')">
                                <CircleCheck class="size-3.5 shrink-0" aria-hidden="true" />
                                <span>Approva</span>
                            </button>
                            <button v-if="nascondiScelti" type="button" data-azione-blocco="nascondi" :disabled="azioneInCorso" :class="pulsanteBlocco" @click="chiediBlocco('nascondi')">
                                <EyeOff class="size-3.5 shrink-0" aria-hidden="true" />
                                <span>Nascondi</span>
                            </button>
                            <button v-if="mostraScelti" type="button" data-azione-blocco="mostra" :disabled="azioneInCorso" :class="pulsanteBlocco" @click="inBlocco('admin.commenti.mostra-in-blocco')">
                                <Eye class="size-3.5 shrink-0" aria-hidden="true" />
                                <span>Mostra di nuovo</span>
                            </button>
                            <button
                                v-if="eliminaScelti"
                                type="button"
                                data-azione-blocco="elimina"
                                :disabled="azioneInCorso"
                                class="inline-flex h-[30px] shrink-0 cursor-pointer items-center gap-1.5 rounded-lg border border-destructive/30 bg-card px-2.5 text-xs font-semibold whitespace-nowrap text-destructive shadow-2xs transition-colors hover:bg-destructive/10 disabled:opacity-60"
                                @click="chiediBlocco('elimina')"
                            >
                                <Trash2 class="size-3.5 shrink-0" aria-hidden="true" />
                                <span>Elimina</span>
                            </button>
                        </BarraSceltaElenco>
                    </template>
                </BarraFiltriModerazione>

                <!-- Il messaggio dell'ultima azione: sotto i filtri, subito sopra l'elenco, vicino a ciò che è cambiato -->
                <div v-if="flashMessage">
                    <Alert :message="flashMessage.message" :type="flashMessage.type" />
                </div>

                <!-- RIGA 5: le card dei commenti, oppure lo stato vuoto -->
                <ElencoInCaricamento :in-corso="inCorso" :visibile="caricamentoVisibile">
                    <div v-if="commenti.data.length > 0" class="space-y-3">
                        <CardCommentoStudio
                            v-for="riga in commenti.data"
                            :key="riga.id"
                            :commento="riga"
                            :scelto="scelti.includes(riga.id)"
                            :risposta-aperta="rispostaAperta === riga.id"
                            :ricarica="PROPS_DOPO_AZIONE"
                            @scegli="alternaScelta"
                            @rispondi="apriRisposta"
                            @chiudi-risposta="rispostaAperta = null"
                            @approva="approva"
                            @modifica="apriModifica"
                            @nascondi="occultamento.chiedi"
                            @mostra="mostra"
                            @elimina="eliminazione.chiedi"
                        />
                    </div>

                    <div v-else data-stato-vuoto class="rounded-xl border border-dashed border-border bg-card px-6 py-12 text-center shadow-2xs">
                        <div class="mx-auto mb-3 flex size-11 items-center justify-center rounded-xl bg-muted text-muted-foreground">
                            <Search v-if="haFiltri" class="size-5" aria-hidden="true" />
                            <MessageSquare v-else class="size-5" aria-hidden="true" />
                        </div>
                        <h2 class="text-sm font-semibold text-foreground">
                            {{ haFiltri ? 'Nessun commento con questi filtri' : 'Nessun commento ancora' }}
                        </h2>
                        <p class="mx-auto mt-1 max-w-xl text-[13px] text-muted-foreground">
                            {{
                                haFiltri
                                    ? 'Prova a cambiare la ricerca oppure togli i filtri dalla barra qui sopra.'
                                    : 'Qui arrivano i commenti scritti sotto le segnalazioni e le comunicazioni, dallo studio e dal portale.'
                            }}
                        </p>
                    </div>
                </ElencoInCaricamento>

                <!-- RIGA 6: la paginazione -->
                <BarraPaginazioneElenco
                    :meta="commenti"
                    aria-label="Paginazione dei commenti"
                    @cambia-pagina="vaiAPagina"
                    @cambia-righe="cambiaRighe"
                />
            </div>
        </div>

        <!-- «Modifica»: il testo del commento -->
        <Dialog v-model:open="apertaModifica">
            <DialogContent class="sm:max-w-lg">
                <form data-modulo-modifica class="space-y-4" @submit.prevent="salvaModifica">
                    <DialogHeader class="text-left">
                        <DialogTitle>Modifica il commento</DialogTitle>
                        <DialogDescription>Il testo del commento in «{{ rigaModifica?.elemento ?? '' }}».</DialogDescription>
                    </DialogHeader>
                    <div>
                        <label for="testo-commento" class="mb-1.5 block text-xs font-semibold text-foreground">Testo del commento</label>
                        <textarea
                            id="testo-commento"
                            v-model="formModifica.corpo"
                            name="corpo"
                            rows="5"
                            class="w-full resize-y rounded-md border border-border bg-card px-3 py-2 text-sm text-foreground focus:border-foreground focus:outline-none"
                        />
                        <div class="mt-1 flex items-center justify-between gap-2">
                            <p v-if="formModifica.errors.corpo" class="text-xs text-red-600 dark:text-red-400">{{ formModifica.errors.corpo }}</p>
                            <span
                                class="ml-auto text-xs tabular-nums"
                                :class="formModifica.corpo.length > MAX_CARATTERI ? 'font-semibold text-red-600 dark:text-red-400' : 'text-muted-foreground'"
                            >
                                {{ formModifica.corpo.length }}/{{ MAX_CARATTERI }}
                            </span>
                        </div>
                    </div>
                    <div class="flex justify-end gap-2">
                        <button
                            type="submit"
                            data-salva-modifica
                            :disabled="formModifica.processing || !formModifica.corpo.trim() || formModifica.corpo.length > MAX_CARATTERI"
                            class="inline-flex h-[30px] cursor-pointer items-center gap-1.5 rounded-lg bg-neutral-950 px-3 text-xs font-semibold text-white shadow-2xs transition-colors hover:bg-neutral-800 disabled:cursor-not-allowed disabled:opacity-60 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
                        >
                            <Check class="size-3.5 shrink-0" aria-hidden="true" />
                            <span>Salva</span>
                        </button>
                        <button
                            type="button"
                            class="inline-flex h-[30px] cursor-pointer items-center gap-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-3 text-xs font-semibold text-foreground shadow-2xs transition-colors hover:bg-muted/70"
                            @click="apertaModifica = false"
                        >
                            <X class="size-3.5 shrink-0" aria-hidden="true" />
                            <span>Annulla</span>
                        </button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>

        <ConfirmDialog
            :model-value="occultamento.confermaAperta.value"
            title="Nascondere il commento?"
            :description="`Il commento di ${occultamento.daEliminare.value?.autore ?? ''} non si vede più nel portale. Chi lo ha scritto riceve l’avviso previsto per i commenti nascosti. «Mostra di nuovo» lo rimette.`"
            confirm-text="Nascondi"
            cancel-text="Annulla"
            :loading="occultamento.inCorso.value"
            @update:model-value="occultamento.suCambioApertura"
            @confirm="confermaNascondi"
        />

        <ConfirmDialog
            :model-value="eliminazione.confermaAperta.value"
            title="Eliminare il commento?"
            :description="`Chi lo ha scritto (${eliminazione.daEliminare.value?.autore ?? ''}) riceve un’email che il suo commento è stato eliminato, salvo che abbia spento l’avviso «Commento eliminato». Non si può annullare.`"
            confirm-text="Elimina"
            cancel-text="Annulla"
            variant="destructive"
            :loading="eliminazione.inCorso.value"
            @update:model-value="eliminazione.suCambioApertura"
            @confirm="confermaElimina"
        />

        <ConfirmDialog
            :model-value="bloccoAperto"
            :title="confermaBlocco === 'nascondi' ? 'Nascondere i commenti scelti?' : 'Eliminare i commenti scelti?'"
            :description="
                confermaBlocco === 'nascondi'
                    ? 'Quelli che la scheda non ti consente di nascondere restano come sono.'
                    : 'Quelli che la scheda non ti consente di eliminare restano dove sono. Chi li ha scritti riceve un’email per ogni commento eliminato, salvo chi ha spento l’avviso «Commento eliminato». Non si può annullare.'
            "
            :confirm-text="confermaBlocco === 'nascondi' ? 'Nascondi' : 'Elimina'"
            cancel-text="Annulla"
            :variant="confermaBlocco === 'nascondi' ? 'default' : 'destructive'"
            :loading="azioneInCorso"
            data-conferma-blocco
            @update:model-value="(aperta: boolean) => (bloccoAperto = aperta)"
            @confirm="confermaInBlocco"
        />

        <GuidaModerazioneStudio :open="guidaAperta" variante="commenti" :modera="puo_moderare" @update:open="guidaAperta = $event" />
    </AppLayout>
</template>
