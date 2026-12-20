<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<!--
  La pagina «Registri» delle impostazioni (fino alla 1.12.0-beta.13 «Audit & Logs»): la scheda «Email», il registro delle email inviate, e la scheda
  «Errori» (1.12.0-beta.14, decisione 698; bozza approvata docs/design/beta14_pagine_errore_grafica_bozza.html, scene 7–9), con il dettaglio di un errore
  nella sua finestra e «Guida» nel cassetto. La scheda si cambia senza ricaricare la pagina: una visita parziale che chiede solo le sue props.
  Nella grafica nuova come le altre impostazioni: «‹ Impostazioni» e «Guida» in alto, tre card, le schede sottolineate; la scheda «Email» fatta come
  la scheda «Errori», con lo stato scritto in un badge e i menu vSelect. Il server è quello di prima.
-->
<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { useDebounceFn } from '@vueuse/core';
import MenuFiltroSelect from '@/components/MenuFiltroSelect.vue';
import CampoGiorno from '@/components/CampoGiorno.vue';
import { BookOpen, Bug, ChevronLeft, ChevronRight, Clock, Mail, Search } from 'lucide-vue-next';
import SchedaErrori from '@/components/impostazioni/errori/SchedaErrori.vue';
import FinestraDellErrore from '@/components/impostazioni/errori/FinestraDellErrore.vue';
import RegistriGuide from '@/components/guides/RegistriGuide.vue';
import BarraPaginazioneElenco from '@/components/BarraPaginazioneElenco.vue';
import { PULSANTE_CHIARO, PULSANTE_NERO, RIQUADRO } from '@/components/impostazioni/caselle/classi';
import { RIGHE_PER_PAGINA, etichettaNuovi, type DettaglioErrore, type FiltriErrori, type RigaErrore } from '@/lib/impostazioni/errori';
import { Input } from '@/components/ui/input';
import { trans } from 'laravel-vue-i18n';
import { vSfumaAiBordi } from '@/lib/sfumaAiBordi';

// Props
const props = withDefaults(defineProps<{
    mailLogs: any;
    filters?: {
        search?: string;
        status?: string;
        mailer?: string;
        date_from?: string;
        date_to?: string;
        per_page?: number;
    };
    availableMailers?: string[];
    scheda?: 'email' | 'errori';
    erroriNuovi?: number;
    errori?: { data: RigaErrore[]; total: number; current_page: number; last_page: number; links: Array<{ url: string | null; label: string; active: boolean }> };
    erroriFiltri?: FiltriErrori;
    dettaglio?: DettaglioErrore | null;
    codiceNonTrovato?: string | null;
}>(), {
    filters: () => ({ search: '', status: 'tutti', mailer: 'tutti', date_from: '', date_to: '', per_page: 10 }),
    availableMailers: () => [],
    scheda: 'email',
    erroriNuovi: 0,
    errori: undefined,
    erroriFiltri: () => ({ cerca: '', stato: 'tutti', dal: '', al: '', per_page: 10 }),
    dettaglio: null,
    codiceNonTrovato: null,
});

// La scheda aperta e la finestra del dettaglio di un errore. «Apri» chiede solo il dettaglio (e il numero dei nuovi, che aprendolo cala); l'indirizzo
// tiene l'errore aperto, così un collegamento (il compito della Action inbox, l'email) porta dritto alla finestra.
const mostraGuida = ref(false);
const finestraAperta = ref(props.scheda === 'errori' && props.dettaglio !== null);
const cartellinoNuovi = computed(() => etichettaNuovi(props.erroriNuovi ?? 0));

function vaiAllaScheda(scheda: 'email' | 'errori') {
    if (scheda === props.scheda) return;
    router.get(route('logs.index'), scheda === 'errori' ? { scheda: 'errori' } : {}, {
        only: scheda === 'errori' ? ['scheda', 'errori', 'erroriFiltri', 'codiceNonTrovato', 'erroriNuovi'] : ['scheda', 'mailLogs', 'filters', 'availableMailers'],
        preserveScroll: true,
        replace: true,
    });
}

function apriErrore(id: number) {
    router.get(route('logs.index'), { ...(props.erroriFiltri?.cerca ? { cerca: props.erroriFiltri.cerca } : {}), scheda: 'errori', errore: id }, {
        only: ['dettaglio', 'erroriNuovi', 'errori'],
        preserveState: true,
        preserveScroll: true,
        replace: true,
        onSuccess: () => (finestraAperta.value = true),
    });
}

function cambiaFinestra(aperta: boolean) {
    finestraAperta.value = aperta;
}

// Stato filtri
const search = ref(props.filters.search || '');
const status = ref(props.filters.status || 'tutti');
const mailer = ref(props.filters.mailer || 'tutti');
const dateFrom = ref(props.filters.date_from || '');
const dateTo = ref(props.filters.date_to || '');
const perPage = ref(Number(props.filters.per_page || 10));


function applyFilters(paginaDelleEmail = 1) {
    router.get(route('logs.index'), {
        search: search.value || undefined,
        status: status.value !== 'tutti' ? status.value : undefined,
        mailer: mailer.value !== 'tutti' ? mailer.value : undefined,
        date_from: dateFrom.value || undefined,
        date_to: dateTo.value || undefined,
        per_page: perPage.value !== 10 ? perPage.value : undefined,
        mail_page: paginaDelleEmail > 1 ? paginaDelleEmail : undefined,
    }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

const handleSearch = useDebounceFn(() => {
    applyFilters();
}, 300);

watch(search, () => {
    handleSearch();
});

// Il giorno arriva dal campo del giorno del programma (`CampoGiorno`, decisione 1050 (5)) come `aaaa-mm-gg`, o vuoto con la «×».
function selezionaDal(giorno: string) {
    dateFrom.value = giorno;
    applyFilters();
}

function selezionaAl(giorno: string) {
    dateTo.value = giorno;
    applyFilters();
}

// Nei menu dell'elenco delle segnalazioni «tutti» non è una voce: è il menu vuoto, e la «×» ci torna.
function cambioStato(val: string | null) {
    status.value = val ?? 'tutti';
    applyFilters();
}

function cambioMailer(val: string | null) {
    mailer.value = val ?? 'tutti';
    applyFilters();
}

function cambioPerPage(val: number) {
    perPage.value = val;
    applyFilters();
}

/** I filtri che cambiano quante email ci sono: le righe per pagina no. */
const filtriSulleEmail = computed(() => search.value.trim() !== '' || status.value !== 'tutti' || mailer.value !== 'tutti' || dateFrom.value !== '' || dateTo.value !== '');
const haFiltriAttivi = computed(() => filtriSulleEmail.value || perPage.value !== 10);

function azzeraFiltri() {
    search.value = '';
    status.value = 'tutti';
    mailer.value = 'tutti';
    dateFrom.value = '';
    dateTo.value = '';
    perPage.value = 10;
    applyFilters();
}


/** Gli stati di un'email nel menu «Stato», con le parole del badge della riga. */
const STATI_EMAIL = [
    { value: 'sent', label: 'Inviata' },
    { value: 'logged', label: 'Non partita' },
    { value: 'failed', label: 'Fallita' },
];

/** Come è partita un'email: il nome del modo di invio, con le parole della pagina della posta. Un modo che non conosciamo resta com'è scritto. */
const NOMI_DEGLI_INVII: Record<string, string> = { smtp: 'Server SMTP', log: 'Nessun server', sendmail: 'Sendmail', phpmail: 'Posta dell\'hosting' };
const nomeDellInvio = (m: string | null | undefined) => (m ? NOMI_DEGLI_INVII[m.toLowerCase()] ?? m.toUpperCase() : '—');

/** Il menu «Invio con»: i quattro modi di sempre, più quelli che il registro ha e che non conosciamo. */
const INVII = computed(() => [
    ...['smtp', 'log', 'sendmail', 'phpmail'].map((m) => ({ value: m, label: nomeDellInvio(m) })),
    ...(props.availableMailers ?? []).filter((m) => !['smtp', 'log', 'sendmail', 'phpmail'].includes(m.toLowerCase())).map((m) => ({ value: m, label: m.toUpperCase() })),
]);

/** Lo stato di un'email, scritto in un badge (lo stato si dice con la parola, non solo con il colore). */
function statoDellEmail(log: { status: string; mailer: string | null }): { testo: string; classi: string; spiegazione: string | null } {
    const verde = 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300';
    // La posta dell'hosting (Coda 720): l'hosting dice solo se ha preso l'email, non se è arrivata.
    if (log.status === 'sent' && log.mailer === 'phpmail') return { testo: 'Presa dall\'hosting', classi: verde, spiegazione: 'L\'hosting ha preso l\'email: non si sa se è arrivata.' };
    if (log.status === 'sent') return { testo: 'Inviata', classi: verde, spiegazione: null };
    // Senza un server di posta (trasporto log) il messaggio non è partito: lo dice il registro, come la guida della posta.
    if (log.status === 'logged') return { testo: 'Non partita', classi: 'border-slate-200 bg-slate-50 text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300', spiegazione: 'Nessun server di posta configurato: il messaggio è stato solo registrato, non è partito.' };

    return { testo: 'Fallita', classi: 'border-rose-200 bg-rose-50 text-rose-700 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-300', spiegazione: null };
}

// Helper Formattazione Data
/** L'ora di Roma, la stessa con cui il server conta i giorni di «Dal» e «Al»: con l'ora del computer, fuori dall'Italia la riga diceva un altro giorno. */
const formatDate = (dateString: string) => {
    if (!dateString) return '-';
    return new Date(dateString).toLocaleString('it-IT', {
        timeZone: 'Europe/Rome',
        day: '2-digit', month: '2-digit', year: 'numeric',
        hour: '2-digit', minute: '2-digit'
    });
};

/** Le schede sottolineate, come nella pagina della posta. */
const linguetta = (attiva: boolean) => ['inline-flex h-[42px] shrink-0 items-center gap-1.5 border-b-2 px-2.5 text-[13px] whitespace-nowrap transition-colors sm:h-11 sm:gap-2 sm:px-3', attiva
    ? 'border-foreground font-semibold text-foreground' : 'border-transparent font-medium text-muted-foreground hover:text-foreground'];
/** Le due card delle schede aprono la loro scheda. */
const cardCliccabile = [RIQUADRO, 'group min-w-0 cursor-pointer px-4 py-3.5 text-left transition-colors hover:bg-muted/40 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none'];
const COLONNE_EMAIL = 'md:grid-cols-[8.5rem_minmax(0,1.25fr)_minmax(0,1fr)_8.5rem_8.5rem]';
const quanteEmail = computed(() => Number(props.mailLogs?.total ?? 0));
/** Il piede dell'elenco è la barra delle altre pagine (le segnalazioni, gli inviti); le righe sono quelle che il server dei registri accetta. */
const metaEmail = computed(() => ({
    current_page: Number(props.mailLogs?.current_page ?? 1),
    last_page: Number(props.mailLogs?.last_page ?? 1),
    total: quanteEmail.value,
    per_page: perPage.value,
}));
const RIGHE_DEI_REGISTRI = RIGHE_PER_PAGINA.map((r) => r.valore);
/** Il valore di un'opzione dei menu: nel sorgente, non nel modello, perché il modello non legge i tipi. */
</script>

<template>
    <AppLayout :breadcrumbs="[]" sfondo="grigio">
        <Head title="Registri" />

        <div class="mx-auto w-full max-w-7xl space-y-5 px-4 pt-4 pb-8 sm:px-6 md:pt-6">
            <h1 class="sr-only">Registri</h1>

            <!-- In alto: «‹ Impostazioni» a sinistra, «Guida» nera a destra. Niente «Storia»: la pagina non cambia niente. -->
            <div class="flex flex-wrap items-center justify-between gap-2">
                <Link href="/impostazioni" data-azione="impostazioni" :class="PULSANTE_CHIARO">
                    <ChevronLeft class="size-3.5 shrink-0" aria-hidden="true" />
                    <span>{{ trans('impostazioni.label.settings') }}</span>
                </Link>
                <button type="button" data-azione="guida" :class="PULSANTE_NERO" @click="mostraGuida = true">
                    <BookOpen class="size-3.5 shrink-0" aria-hidden="true" />
                    <span>Guida</span>
                </button>
            </div>
            <RegistriGuide v-model:open="mostraGuida" />

            <!-- Le tre card: le email, gli errori da guardare, quanto restano gli errori. Le prime due aprono la loro scheda. -->
            <div class="grid grid-cols-1 gap-3 md:grid-cols-3" data-testid="card-dei-registri">
                <button type="button" :class="cardCliccabile" data-card="email" @click="vaiAllaScheda('email')">
                    <span class="flex items-center gap-1.5 text-xs font-medium text-muted-foreground">
                        <Mail class="size-3.5 shrink-0" aria-hidden="true" /> Le email nel registro
                        <ChevronRight class="ml-auto size-3.5 shrink-0 opacity-0 transition-opacity group-hover:opacity-100 pointer-coarse:opacity-100" aria-hidden="true" />
                    </span>
                    <span class="mt-1 block text-lg font-semibold tabular-nums" :class="quanteEmail === 0 ? 'text-muted-foreground' : 'text-foreground'" data-valore>{{ quanteEmail.toLocaleString('it-IT') }}</span>
                    <span class="block text-[13px] leading-snug text-muted-foreground">{{ scheda === 'email' && filtriSulleEmail ? 'Con i filtri di adesso.' : 'Quelle che il programma ha provato a mandare.' }}</span>
                </button>
                <button type="button" :class="cardCliccabile" data-card="errori" @click="vaiAllaScheda('errori')">
                    <span class="flex items-center gap-1.5 text-xs font-medium text-muted-foreground">
                        <Bug class="size-3.5 shrink-0" aria-hidden="true" /> Gli errori da guardare
                        <ChevronRight class="ml-auto size-3.5 shrink-0 opacity-0 transition-opacity group-hover:opacity-100 pointer-coarse:opacity-100" aria-hidden="true" />
                    </span>
                    <span class="mt-1 block text-lg font-semibold" :class="cartellinoNuovi ? 'text-rose-700 dark:text-rose-400' : 'text-muted-foreground'" data-valore>{{ cartellinoNuovi ?? 'Nessuno' }}</span>
                    <span class="block text-[13px] leading-snug text-muted-foreground">Quelli che nessuno ha ancora aperto.</span>
                </button>
                <div :class="[RIQUADRO, 'min-w-0 px-4 py-3.5']" data-card="restano">
                    <p class="flex items-center gap-1.5 text-xs font-medium text-muted-foreground"><Clock class="size-3.5 shrink-0" aria-hidden="true" /> Gli errori restano</p>
                    <p class="mt-1 text-lg font-semibold text-foreground" data-valore>90 giorni</p>
                    <p class="text-[13px] leading-snug text-muted-foreground">Ogni notte il programma toglie le volte più vecchie.</p>
                </div>
            </div>

            <!-- Le due schede, sottolineate. «Attività Sistema» non c'è finché non ha dati (Coda 465). -->
            <section :class="RIQUADRO" data-testid="schede-dei-registri">
                <div class="border-b border-border px-2 sm:px-3">
                    <div v-sfuma-ai-bordi class="flex flex-nowrap items-stretch gap-1 overflow-x-auto" role="tablist" aria-label="I registri">
                        <button id="scheda-email" type="button" role="tab" :aria-selected="scheda === 'email'" :class="linguetta(scheda === 'email')"
                            data-testid="scheda-email" @click="vaiAllaScheda('email')">
                            <Mail class="size-4 shrink-0" aria-hidden="true" /> Email
                            <span class="inline-flex h-5 items-center rounded-md bg-muted px-1.5 text-xs font-medium tabular-nums text-muted-foreground">{{ quanteEmail.toLocaleString('it-IT') }}</span>
                        </button>
                        <button id="scheda-errori" type="button" role="tab" :aria-selected="scheda === 'errori'" :class="linguetta(scheda === 'errori')"
                            data-testid="scheda-errori" @click="vaiAllaScheda('errori')">
                            <Bug class="size-4 shrink-0" aria-hidden="true" /> Errori
                            <span v-if="cartellinoNuovi" data-testid="errori-nuovi"
                                class="inline-flex h-5 items-center rounded-md border border-rose-200 bg-rose-50 px-1.5 text-xs font-medium tabular-nums text-rose-700 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-300">
                                {{ cartellinoNuovi }}
                            </span>
                        </button>
                    </div>
                </div>

                <div v-if="scheda === 'errori' && props.errori" class="px-4 pb-4 md:px-5" role="tabpanel" aria-labelledby="scheda-errori">
                    <SchedaErrori :errori="props.errori" :filtri="props.erroriFiltri"
                        :codice-non-trovato="props.codiceNonTrovato ?? null" @apri="apriErrore" @mostra="finestraAperta = props.dettaglio !== null" />
                </div>

                <!-- La scheda «Email», fatta come la scheda «Errori»: i filtri, l'elenco, le pagine. -->
                <div v-if="scheda === 'email'" class="space-y-4 px-4 py-4 md:px-5" role="tabpanel" aria-labelledby="scheda-email" data-testid="scheda-email-pannello">
                    <div class="grid grid-cols-1 items-end gap-2.5 sm:grid-cols-2 lg:grid-cols-[minmax(0,1.6fr)_repeat(4,minmax(0,1fr))]">
                        <div class="space-y-1">
                            <label for="email-cerca" class="text-xs font-medium text-muted-foreground">Destinatario o oggetto</label>
                            <div class="relative w-full">
                                <Search class="absolute left-2.5 top-2 h-4 w-4 text-muted-foreground" />
                                <Input id="email-cerca" v-model="search" data-testid="email-cerca" placeholder="Per esempio rossi o convocazione" class="h-8 bg-white pl-8 text-xs dark:bg-gray-950" />
                            </div>
                        </div>
                        <div class="space-y-1" data-testid="email-stato">
                            <label for="email-stato" class="text-xs font-medium text-muted-foreground">Stato</label>
                            <MenuFiltroSelect id="email-stato" :options="STATI_EMAIL" :searchable="false" compatto placeholder="Tutti gli stati"
                                :model-value="status === 'tutti' ? null : status" @update:model-value="cambioStato" />
                        </div>
                        <div class="space-y-1" data-testid="email-invio">
                            <label for="email-invio" class="text-xs font-medium text-muted-foreground">Invio con</label>
                            <MenuFiltroSelect id="email-invio" :options="INVII" :searchable="false" compatto placeholder="Tutti"
                                :model-value="mailer === 'tutti' ? null : mailer" @update:model-value="cambioMailer" />
                        </div>
                        <div class="space-y-1">
                            <label for="email-dal" class="text-xs font-medium text-muted-foreground">Dal</label>
                            <CampoGiorno id="email-dal" :model-value="dateFrom" :max="dateTo || undefined" svuotabile data-testid="email-dal" @update:model-value="selezionaDal" />
                        </div>
                        <div class="space-y-1">
                            <label for="email-al" class="text-xs font-medium text-muted-foreground">Al</label>
                            <CampoGiorno id="email-al" :model-value="dateTo" :min="dateFrom || undefined" svuotabile data-testid="email-al" @update:model-value="selezionaAl" />
                        </div>
                    </div>
                    <div v-if="haFiltriAttivi" class="flex justify-end">
                        <button type="button" class="text-xs font-medium text-slate-500 underline-offset-2 hover:underline" data-testid="email-azzera" @click="azzeraFiltri">Azzera i filtri</button>
                    </div>

                    <!-- L'elenco: la tabella dal computer, una scheda per email al telefono -->
                    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-950">
                        <div class="hidden h-10 items-center gap-3.5 border-b border-slate-200 bg-slate-50 px-4 text-xs font-semibold text-slate-500 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-400 md:grid" :class="COLONNE_EMAIL">
                            <span>Stato</span><span>Destinatario</span><span>Oggetto</span><span>Invio con</span><span class="text-right">Data</span>
                        </div>
                        <div v-for="log in mailLogs.data" :key="log.id" data-testid="riga-email"
                            class="grid grid-cols-1 gap-1.5 border-b border-slate-100 px-4 py-3 last:border-b-0 dark:border-slate-800 md:items-center md:gap-3.5" :class="COLONNE_EMAIL">
                            <div class="flex items-center justify-between gap-2 md:block">
                                <span data-testid="stato-email" class="inline-flex items-center rounded-md border px-1.5 py-px text-xs font-medium whitespace-nowrap" :class="statoDellEmail(log).classi"
                                    :title="statoDellEmail(log).spiegazione ?? undefined"
                                    v-bind="log.status === 'sent' && log.mailer === 'phpmail' ? { 'data-presa-dall-hosting': '' } : log.status === 'logged' ? { 'data-non-partita': '' } : {}">
                                    {{ statoDellEmail(log).testo }}
                                </span>
                                <span class="text-xs tabular-nums text-slate-500 md:hidden">{{ formatDate(log.sent_at) }}</span>
                            </div>
                            <div class="min-w-0">
                                <p class="truncate text-sm font-medium text-slate-900 dark:text-white" :title="log.recipient">{{ log.recipient }}</p>
                                <p class="truncate text-xs text-slate-500 dark:text-slate-400 md:hidden" :title="log.subject">{{ log.subject }}</p>
                                <!-- Coda 121: il motivo di un invio fallito, sotto il destinatario (si legge anche al telefono). -->
                                <p v-if="log.error_message" data-motivo-invio :title="log.error_message" class="mt-0.5 break-words text-xs text-red-600 dark:text-red-400">
                                    {{ log.error_message }}
                                </p>
                            </div>
                            <p class="hidden min-w-0 truncate text-sm text-slate-700 dark:text-slate-300 md:block" :title="log.subject">{{ log.subject }}</p>
                            <p class="hidden truncate text-xs text-slate-600 dark:text-slate-300 md:block">{{ nomeDellInvio(log.mailer) }}</p>
                            <p class="hidden text-right text-xs tabular-nums text-slate-500 md:block">{{ formatDate(log.sent_at) }}</p>
                        </div>
                        <div v-if="mailLogs.data.length === 0" class="flex flex-col items-center gap-2 px-4 py-10 text-center text-sm text-muted-foreground" data-testid="nessuna-email">
                            <Mail class="h-8 w-8 opacity-20" />
                            <span>{{ filtriSulleEmail ? 'Nessuna email con questi filtri.' : 'Nessuna email nel registro: il programma non ne ha ancora mandate.' }}</span>
                        </div>
                    </div>

                    <!-- Il piede, come nelle altre pagine: le righe per pagina e le frecce. -->
                    <BarraPaginazioneElenco :meta="metaEmail" :righe="RIGHE_DEI_REGISTRI" aria-label="Pagine delle email" data-testid="pagine-email"
                        @cambia-pagina="applyFilters" @cambia-righe="cambioPerPage" />
                </div>
            </section>

            <FinestraDellErrore :dettaglio="props.dettaglio ?? null" :open="finestraAperta" @update:open="cambiaFinestra" />
        </div>
    </AppLayout>
</template>
