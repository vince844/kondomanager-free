<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { ArrowLeft, ArrowRight, Check, X } from 'lucide-vue-next';
import { trans } from 'laravel-vue-i18n';
import CifreDelCodice from '@/components/accesso/CifreDelCodice.vue';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { FILA_PULSANTI, ICONA, PULSANTE_CHIARO, PULSANTE_SCURO } from '@/lib/finestre/pulsanti';
import { classiDelPasso } from '@/lib/portale/assemblee';
import { classiDelBadge } from '@/lib/portale/casa';
import {
    aggiornaIDuePassaggi,
    confermaIlCodice,
    confermaLaPassword,
    chiaveIntera,
    nuoviCodiciDiRecupero,
    preparaIDuePassaggi,
    scaricaICodici,
    soloCifre,
} from '@/lib/portale/duePassaggi';
import type { DuePassaggi, PreparazioneDeiDuePassaggi } from '@/types/portale';

defineOptions({
    name: 'FinestraDuePassaggi',
});

type Passo = 'password' | 'inquadra' | 'codice' | 'fatto';
type StatoDelPasso = 'fatto' | 'ora' | 'dopo';

const props = withDefaults(
    defineProps<{
        open: boolean;
        duePassaggi: DuePassaggi;
        modo?: 'attiva' | 'codici';
    }>(),
    {
        modo: 'attiva',
    },
);

const emit = defineEmits<{
    (e: 'update:open', value: boolean): void;
}>();

const passo = ref<Passo>('password');
const password = ref('');
const errorePassword = ref<string | null>(null);
const preparazione = ref<PreparazioneDeiDuePassaggi | null>(null);
const errorePreparazione = ref<string | null>(null);
const codice = ref('');
const erroreCodice = ref<string | null>(null);
const codici = ref<string[]>([]);
const alSicuro = ref(false);
const chiaveCopiata = ref(false);
const codiciCopiati = ref(false);
const inCorso = ref(false);

let generazione = 0;
let aggiornatoDopoFatto = false;

const modoEffettivo = computed<'attiva' | 'codici'>(() => props.modo ?? 'attiva');

function svuotaStato(): void {
    passo.value = 'password';
    password.value = '';
    errorePassword.value = null;
    preparazione.value = null;
    errorePreparazione.value = null;
    codice.value = '';
    erroreCodice.value = null;
    codici.value = [];
    alSicuro.value = false;
    chiaveCopiata.value = false;
    codiciCopiati.value = false;
    inCorso.value = false;
    aggiornatoDopoFatto = false;
}

function tornaAllaPasswordScaduta(): void {
    passo.value = 'password';
    password.value = '';
    errorePassword.value = trans('portale.due_passaggi.password_scaduta');
    errorePreparazione.value = null;
    erroreCodice.value = null;
}

async function caricaPreparazione(turno: number): Promise<void> {
    inCorso.value = true;
    errorePreparazione.value = null;
    const esito = await preparaIDuePassaggi(props.duePassaggi.prepara_url);
    if (turno !== generazione) {
        return;
    }

    inCorso.value = false;
    if (!esito.ok) {
        if (esito.motivo === 'password') {
            tornaAllaPasswordScaduta();
            return;
        }
        errorePreparazione.value = esito.messaggio ?? trans('portale.due_passaggi.errore');
        return;
    }

    preparazione.value = esito.dati;
    passo.value = 'inquadra';
}

async function caricaNuoviCodici(turno: number): Promise<void> {
    inCorso.value = true;
    errorePassword.value = null;
    const esito = await nuoviCodiciDiRecupero(props.duePassaggi.codici_url);
    if (turno !== generazione) {
        return;
    }

    inCorso.value = false;
    if (!esito.ok) {
        if (esito.motivo === 'password') {
            tornaAllaPasswordScaduta();
            return;
        }
        passo.value = 'password';
        errorePassword.value = esito.messaggio ?? trans('portale.due_passaggi.errore');
        return;
    }

    codici.value = esito.dati;
    alSicuro.value = false;
    codiciCopiati.value = false;
    passo.value = 'fatto';
}

function avvia(): void {
    const turno = ++generazione;
    svuotaStato();

    if (!props.open) {
        return;
    }

    if (!props.duePassaggi.password_recente) {
        passo.value = 'password';
        return;
    }

    if (modoEffettivo.value === 'codici') {
        void caricaNuoviCodici(turno);
        return;
    }

    passo.value = 'inquadra';
    void caricaPreparazione(turno);
}

watch(
    () => props.open,
    () => {
        avvia();
    },
    { immediate: true },
);

// La Coda 1196: lasciando la pagina e tornandoci dalla memoria del browser i codici di recupero, la chiave e il QR non ricompaiono (come nella pagina
// «Sicurezza 2FA» dello studio): si svuota tutto, si scarta la richiesta ancora in corso e la finestra si chiude. Contano solo la pagina che entra nella
// memoria del browser (`pagehide` con `persisted`) e quella che ne torna (`pageshow` con `persisted`): una pagina nuova non cancella niente, e al telefono
// chi copia la chiave e passa all'app dell'autenticatore ritrova la finestra com'era (sul telefono `pagehide` può arrivare anche senza che la pagina entri
// nella memoria). Una pagina che si scarica davvero non torna: il server la manda con `no-store`.
function dimentica(): void {
    generazione++;
    svuotaStato();
    if (props.open) {
        emit('update:open', false);
    }
}

function allaPaginaInMemoria(evento: Event): void {
    if ((evento as PageTransitionEvent).persisted) {
        dimentica();
    }
}

onMounted(() => {
    window.addEventListener('pagehide', allaPaginaInMemoria);
    window.addEventListener('pageshow', allaPaginaInMemoria);
});

onBeforeUnmount(() => {
    window.removeEventListener('pagehide', allaPaginaInMemoria);
    window.removeEventListener('pageshow', allaPaginaInMemoria);
});

const titoloFinestra = computed(() => {
    if (modoEffettivo.value === 'codici') {
        return trans('portale.due_passaggi.codici_titolo');
    }
    if (passo.value === 'fatto') {
        return trans('portale.due_passaggi.fatto.titolo');
    }
    return trans('portale.due_passaggi.titolo');
});

const sottotitoloFinestra = computed(() => {
    if (modoEffettivo.value === 'codici') {
        return trans('portale.due_passaggi.codici_sottotitolo');
    }
    if (passo.value === 'fatto') {
        return trans('portale.due_passaggi.fatto.sottotitolo');
    }
    return trans('portale.due_passaggi.sottotitolo');
});

const mostraPassi = computed(() => modoEffettivo.value === 'attiva' && passo.value !== 'fatto');

const statoPassi = computed<Array<{ chiave: 'password' | 'inquadra' | 'codice'; stato: StatoDelPasso; titolo: string; testo: string }>>(() => {
    const ordine: Record<'password' | 'inquadra' | 'codice', number> = { password: 0, inquadra: 1, codice: 2 };
    const corrente = passo.value === 'fatto' ? 3 : ordine[passo.value];
    const statoDi = (indice: number): StatoDelPasso => {
        if (indice < corrente) {
            return 'fatto';
        }
        return indice === corrente ? 'ora' : 'dopo';
    };

    return [
        {
            chiave: 'password',
            stato: statoDi(0),
            titolo: trans('portale.due_passaggi.passi.password.titolo'),
            testo: trans('portale.due_passaggi.passi.password.testo'),
        },
        {
            chiave: 'inquadra',
            stato: statoDi(1),
            titolo: trans('portale.due_passaggi.passi.inquadra.titolo'),
            testo: trans('portale.due_passaggi.passi.inquadra.testo'),
        },
        {
            chiave: 'codice',
            stato: statoDi(2),
            titolo: trans('portale.due_passaggi.passi.codice.titolo'),
            testo: trans('portale.due_passaggi.passi.codice.testo'),
        },
    ];
});

const istruzioniInquadra = computed(() => [
    {
        chiave: 'app',
        numero: 1,
        titolo: trans('portale.due_passaggi.inquadra.istruzioni.app.titolo'),
        testo: trans('portale.due_passaggi.inquadra.istruzioni.app.testo'),
    },
    {
        chiave: 'scansiona',
        numero: 2,
        titolo: trans('portale.due_passaggi.inquadra.istruzioni.scansiona.titolo'),
        testo: trans('portale.due_passaggi.inquadra.istruzioni.scansiona.testo'),
    },
    {
        chiave: 'avanti',
        numero: 3,
        titolo: trans('portale.due_passaggi.inquadra.istruzioni.avanti.titolo'),
        testo: trans('portale.due_passaggi.inquadra.istruzioni.avanti.testo'),
    },
]);

const chiaveDaScrivere = computed(() => chiaveIntera(preparazione.value?.chiave ?? ''));

const numeroDelPasso = computed(() => {
    if (passo.value === 'password') {
        return 1;
    }
    if (passo.value === 'inquadra') {
        return 2;
    }
    return 3;
});

const riepilogoPassoGrassetto = computed(() => {
    if (passo.value === 'password') {
        return trans('portale.due_passaggi.passi.password.riepilogo');
    }
    if (passo.value === 'inquadra') {
        return trans('portale.due_passaggi.passi.inquadra.riepilogo');
    }
    return trans('portale.due_passaggi.passi.codice.riepilogo');
});

const puoConfermarePassword = computed(() => !inCorso.value && password.value !== '');
const puoConfermareCodice = computed(() => !inCorso.value && soloCifre(codice.value).length === 6);
const bloccataSuiCodici = computed(() => passo.value === 'fatto' && !alSicuro.value);

async function inviaPassword(): Promise<void> {
    if (!puoConfermarePassword.value) {
        return;
    }

    const turno = generazione;
    inCorso.value = true;
    errorePassword.value = null;

    const esito = await confermaLaPassword(props.duePassaggi.password_url, password.value);
    if (turno !== generazione) {
        return;
    }

    if (!esito.ok) {
        inCorso.value = false;
        errorePassword.value =
            esito.motivo === 'password'
                ? trans('portale.due_passaggi.password_scaduta')
                : (esito.messaggio ?? trans('portale.due_passaggi.errore'));
        return;
    }

    if (modoEffettivo.value === 'codici') {
        await caricaNuoviCodici(turno);
        return;
    }

    await caricaPreparazione(turno);
}

function vaiAlCodice(): void {
    if (inCorso.value || !preparazione.value) {
        return;
    }
    erroreCodice.value = null;
    passo.value = 'codice';
}

function tornaAInquadra(): void {
    if (inCorso.value) {
        return;
    }
    erroreCodice.value = null;
    passo.value = 'inquadra';
}

async function inviaCodice(valore?: string): Promise<void> {
    const pulito = soloCifre(valore ?? codice.value);
    if (inCorso.value || pulito.length !== 6) {
        return;
    }

    const turno = generazione;
    inCorso.value = true;
    erroreCodice.value = null;

    const esito = await confermaIlCodice(props.duePassaggi.conferma_url, pulito);
    if (turno !== generazione) {
        return;
    }

    inCorso.value = false;
    if (!esito.ok) {
        if (esito.motivo === 'password') {
            tornaAllaPasswordScaduta();
            return;
        }
        erroreCodice.value = esito.messaggio ?? trans('portale.due_passaggi.errore');
        return;
    }

    codici.value = esito.dati;
    alSicuro.value = false;
    codiciCopiati.value = false;
    passo.value = 'fatto';
}

async function copiaLaChiave(): Promise<void> {
    if (!chiaveDaScrivere.value) {
        return;
    }
    try {
        await navigator.clipboard?.writeText(chiaveDaScrivere.value);
        chiaveCopiata.value = true;
    } catch {
        chiaveCopiata.value = false;
    }
}

function scarica(): void {
    if (codici.value.length === 0) {
        return;
    }
    scaricaICodici(codici.value);
}

async function copiaICodici(): Promise<void> {
    if (codici.value.length === 0) {
        return;
    }
    try {
        await navigator.clipboard?.writeText(codici.value.join('\n'));
        codiciCopiati.value = true;
    } catch {
        codiciCopiati.value = false;
    }
}

function chiudi(): void {
    emit('update:open', false);
}

function chiudiDopoFatto(): void {
    if (!alSicuro.value) {
        return;
    }
    aggiornatoDopoFatto = true;
    emit('update:open', false);
    aggiornaIDuePassaggi();
}

function bloccaSeSuiCodici(evento: Event): void {
    if (bloccataSuiCodici.value) {
        evento.preventDefault();
    }
}

function onAggiornaApertura(valore: boolean): void {
    if (!valore && bloccataSuiCodici.value) {
        return;
    }
    emit('update:open', valore);
    if (!valore && passo.value === 'fatto' && !aggiornatoDopoFatto) {
        aggiornatoDopoFatto = true;
        aggiornaIDuePassaggi();
    }
}
</script>

<template>
    <Dialog :open="open" @update:open="onAggiornaApertura">
        <DialogContent
            data-finestra="due-passaggi"
            :data-passo-di-adesso="passo"
            :show-close-button="!bloccataSuiCodici"
            class="top-[8vh] flex max-h-[85vh] translate-y-0 flex-col gap-0 overflow-hidden p-0 sm:max-w-[560px]"
            @open-auto-focus.prevent
            @escape-key-down="bloccaSeSuiCodici"
            @interact-outside="bloccaSeSuiCodici"
        >
            <DialogHeader class="border-b border-slate-100 px-5 pt-4 pr-12 pb-3 text-left dark:border-neutral-800">
                <DialogTitle>
                    {{ titoloFinestra }}
                </DialogTitle>
                <DialogDescription class="text-[13px] text-muted-foreground">
                    {{ sottotitoloFinestra }}
                </DialogDescription>
            </DialogHeader>

            <div
                v-if="mostraPassi"
                data-passi
                class="flex px-2.5 pt-3.5 pb-1 sm:px-[18px] sm:pt-4"
            >
                <div
                    v-for="(elemento, indice) in statoPassi"
                    :key="elemento.chiave"
                    :data-passo="elemento.chiave"
                    :data-stato="elemento.stato"
                    class="relative flex-1 text-center text-xs text-muted-foreground"
                >
                    <span
                        v-if="indice > 0"
                        :class="['absolute top-[13px] -left-1/2 h-0.5 w-full', classiDelPasso(elemento.stato).linea]"
                    />
                    <div
                        :class="[
                            'relative z-10 mx-auto mb-1.5 flex size-[26px] items-center justify-center rounded-full border-2 text-xs font-bold tabular-nums',
                            classiDelPasso(elemento.stato).cerchio,
                        ]"
                    >
                        <Check v-if="elemento.stato === 'fatto'" class="size-3.5 stroke-[2.5]" />
                        <span v-else>{{ indice + 1 }}</span>
                    </div>
                    <b class="block text-xs font-semibold text-foreground sm:text-[13px]">{{ elemento.titolo }}</b>
                    <span class="hidden sm:inline">{{ elemento.testo }}</span>
                </div>
            </div>

            <form
                v-if="passo === 'password'"
                class="flex min-h-0 flex-1 flex-col"
                @submit.prevent="inviaPassword"
            >
                <div class="min-h-0 flex-1 overflow-y-auto px-5 pb-3.5 text-sm">
                    <section data-gruppo="password" class="py-3.5">
                        <label
                            for="due-passaggi-password"
                            class="mb-1 block text-[13px] font-medium text-slate-700 dark:text-neutral-300"
                        >
                            {{ trans('portale.due_passaggi.password') }}
                        </label>

                        <input
                            id="due-passaggi-password"
                            v-model="password"
                            type="password"
                            autocomplete="current-password"
                            data-campo="password"
                            class="h-9 w-full rounded-lg border border-border bg-card px-3 text-[13px] text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
                            @input="errorePassword = null"
                        />

                        <p v-if="errorePassword" data-errore="password" class="mt-2 text-[13px] text-destructive">
                            {{ errorePassword }}
                        </p>
                    </section>
                </div>

                <div
                    data-riepilogo
                    class="flex flex-wrap items-center justify-between gap-3 border-t border-border bg-card px-5 pt-3 pb-4"
                >
                    <p class="min-w-0 flex-1 basis-full text-[13px] text-slate-700 sm:basis-0 dark:text-neutral-300">
                        <template v-if="modoEffettivo === 'attiva'">
                            {{ trans('portale.due_passaggi.passo_di', { numero: numeroDelPasso }) }}
                            <b class="font-semibold text-foreground">{{ riepilogoPassoGrassetto }}</b>.
                        </template>
                        <template v-else>
                            {{ trans('portale.due_passaggi.password') }}
                        </template>
                    </p>

                    <div :class="[FILA_PULSANTI, 'w-full sm:w-auto']">
                        <button type="submit" data-azione="avanti" :disabled="!puoConfermarePassword" :class="PULSANTE_SCURO">
                            <span>{{ trans('portale.due_passaggi.avanti') }}</span>
                            <ArrowRight :class="ICONA" aria-hidden="true" />
                        </button>
                        <button type="button" data-azione="annulla" :class="PULSANTE_CHIARO" @click="chiudi">
                            <X :class="ICONA" aria-hidden="true" />
                            <span>{{ trans('portale.due_passaggi.annulla') }}</span>
                        </button>
                    </div>
                </div>
            </form>

            <div v-else-if="passo === 'inquadra'" class="flex min-h-0 flex-1 flex-col">
                <div class="min-h-0 flex-1 overflow-y-auto px-5 pb-3.5 text-sm">
                    <p v-if="errorePreparazione" data-errore="prepara" class="mt-3 text-[13px] text-destructive">
                        {{ errorePreparazione }}
                    </p>

                    <template v-if="preparazione">
                        <section
                            data-blocco="computer"
                            class="hidden py-3.5 sm:grid sm:grid-cols-1 sm:gap-2"
                        >
                            <h3 class="text-xs font-semibold text-muted-foreground">
                                {{ trans('portale.due_passaggi.inquadra.titolo') }}
                            </h3>

                            <div class="grid grid-cols-[auto_minmax(0,1fr)] items-start gap-[18px]">
                                <div class="inline-block rounded-xl border border-border bg-white p-2.5 leading-none">
                                    <img
                                        data-campo="qr"
                                        :src="preparazione.qr_immagine"
                                        :alt="trans('portale.due_passaggi.inquadra.qr_alt')"
                                        class="block size-[168px]"
                                    />
                                </div>

                                <div class="flex flex-col">
                                    <div
                                        v-for="istruzione in istruzioniInquadra"
                                        :key="istruzione.chiave"
                                        :data-istruzione="istruzione.chiave"
                                        class="flex items-start gap-3 py-2.5 first:pt-0 last:pb-0"
                                    >
                                        <span
                                            aria-hidden="true"
                                            class="flex size-6 shrink-0 items-center justify-center rounded-full border-2 border-border text-xs font-bold text-muted-foreground tabular-nums"
                                        >
                                            {{ istruzione.numero }}
                                        </span>
                                        <div class="min-w-0">
                                            <b class="block text-sm font-semibold text-foreground">
                                                {{ istruzione.titolo }}
                                            </b>
                                            <span class="text-[13px] text-muted-foreground">
                                                {{ istruzione.testo }}
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </section>

                        <section data-blocco="telefono" class="py-3.5 sm:hidden">
                            <h3 class="mb-2 text-xs font-semibold text-muted-foreground">
                                {{ trans('portale.due_passaggi.inquadra.telefono') }}
                            </h3>

                            <a
                                data-azione="aggiungi-all-app"
                                :href="preparazione.collegamento"
                                class="inline-flex h-10 w-full items-center justify-center rounded-lg bg-primary px-3 text-[13px] font-semibold text-primary-foreground shadow-2xs transition-colors hover:bg-primary/90"
                            >
                                {{ trans('portale.due_passaggi.inquadra.aggiungi') }}
                            </a>

                            <p class="mt-1.5 text-xs text-muted-foreground">
                                {{ trans('portale.due_passaggi.inquadra.aggiungi_aiuto') }}
                            </p>
                        </section>

                        <section
                            data-blocco="chiave"
                            class="border-t border-slate-100 py-3.5 dark:border-neutral-800"
                        >
                            <h3 class="mb-2 hidden text-xs font-semibold text-muted-foreground sm:block">
                                {{ trans('portale.due_passaggi.inquadra.a_mano_computer') }}
                            </h3>
                            <h3 class="mb-2 text-xs font-semibold text-muted-foreground sm:hidden">
                                {{ trans('portale.due_passaggi.inquadra.a_mano_telefono') }}
                            </h3>

                            <p class="mb-2 text-[13px] text-muted-foreground">
                                {{ trans('portale.due_passaggi.inquadra.chiave_aiuto') }}
                            </p>

                            <div class="flex flex-col items-start gap-2 sm:flex-row sm:flex-wrap sm:items-center sm:gap-2.5">
                                <!-- La chiave in un riquadro solo, come la si scrive nell'app: a pezzi sembrava più chiavi (Vincenzo, 19/12). Un clic la
                                     seleziona tutta; se non sta su una riga va a capo dove serve. -->
                                <div
                                    data-chiave
                                    class="max-w-full rounded-lg border border-border bg-slate-50 px-3 py-1.5 text-sm font-semibold tracking-[0.08em] break-all text-foreground tabular-nums select-all sm:text-[15px] dark:bg-neutral-900/70"
                                >{{ chiaveDaScrivere }}</div>

                                <button
                                    type="button"
                                    data-azione="copia-chiave"
                                    class="inline-flex h-[30px] cursor-pointer items-center justify-center rounded-lg border border-neutral-300 bg-card px-2.5 text-xs font-medium whitespace-nowrap text-slate-700 shadow-2xs transition-colors hover:bg-muted/60 dark:text-neutral-200 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700"
                                    @click="copiaLaChiave"
                                >
                                    {{
                                        chiaveCopiata
                                            ? trans('portale.due_passaggi.inquadra.copiata')
                                            : trans('portale.due_passaggi.inquadra.copia')
                                    }}
                                </button>
                            </div>
                        </section>

                        <section
                            data-blocco="altro-telefono"
                            class="flex flex-col items-center border-t border-slate-100 py-3.5 text-center sm:hidden dark:border-neutral-800"
                        >
                            <h3 class="mb-2 text-xs font-semibold text-muted-foreground">
                                {{ trans('portale.due_passaggi.inquadra.altro_telefono') }}
                            </h3>

                            <p class="mb-2.5 text-[13px] text-muted-foreground">
                                {{ trans('portale.due_passaggi.inquadra.altro_telefono_aiuto') }}
                            </p>

                            <div class="inline-block rounded-xl border border-border bg-white p-2.5 leading-none">
                                <img
                                    data-campo="qr-piccolo"
                                    :src="preparazione.qr_immagine"
                                    :alt="trans('portale.due_passaggi.inquadra.qr_alt')"
                                    class="block size-[140px]"
                                />
                            </div>
                        </section>
                    </template>
                </div>

                <div
                    data-riepilogo
                    class="flex flex-wrap items-center justify-between gap-3 border-t border-border bg-card px-5 pt-3 pb-4"
                >
                    <p class="min-w-0 flex-1 basis-full text-[13px] text-slate-700 sm:basis-0 dark:text-neutral-300">
                        {{ trans('portale.due_passaggi.passo_di', { numero: numeroDelPasso }) }}
                        <b class="font-semibold text-foreground">{{ riepilogoPassoGrassetto }}</b>.
                    </p>

                    <div :class="[FILA_PULSANTI, 'w-full sm:w-auto']">
                        <button type="button" data-azione="avanti" :disabled="inCorso || !preparazione" :class="PULSANTE_SCURO" @click="vaiAlCodice">
                            <span>{{ trans('portale.due_passaggi.avanti') }}</span>
                            <ArrowRight :class="ICONA" aria-hidden="true" />
                        </button>
                        <button type="button" data-azione="annulla" :class="PULSANTE_CHIARO" @click="chiudi">
                            <X :class="ICONA" aria-hidden="true" />
                            <span>{{ trans('portale.due_passaggi.annulla') }}</span>
                        </button>
                    </div>
                </div>
            </div>

            <form
                v-else-if="passo === 'codice'"
                class="flex min-h-0 flex-1 flex-col"
                @submit.prevent="inviaCodice()"
            >
                <div class="min-h-0 flex-1 overflow-y-auto px-5 pb-3.5 text-sm">
                    <section data-gruppo="codice" class="flex flex-col items-center py-3.5 text-center">
                        <h3 class="mb-2 text-xs font-semibold text-muted-foreground">
                            {{ trans('portale.due_passaggi.codice.titolo') }}
                        </h3>

                        <p class="mb-3 max-w-[420px] text-[13px] text-muted-foreground">
                            {{ trans('portale.due_passaggi.codice.testo') }}
                        </p>

                        <CifreDelCodice
                            v-model="codice"
                            :disabled="inCorso"
                            @update:model-value="erroreCodice = null"
                            @completo="inviaCodice"
                        />

                        <p v-if="erroreCodice" data-errore="codice" class="mt-2 text-[13px] text-destructive">
                            {{ erroreCodice }}
                        </p>

                        <p v-else class="mt-1.5 text-xs text-muted-foreground">
                            {{ trans('portale.due_passaggi.codice.aiuto') }}
                        </p>
                    </section>
                </div>

                <div
                    data-riepilogo
                    class="flex flex-wrap items-center justify-between gap-3 border-t border-border bg-card px-5 pt-3 pb-4"
                >
                    <p class="min-w-0 flex-1 basis-full text-[13px] text-slate-700 sm:basis-0 dark:text-neutral-300">
                        {{ trans('portale.due_passaggi.passo_di', { numero: numeroDelPasso }) }}
                        <b class="font-semibold text-foreground">{{ riepilogoPassoGrassetto }}</b>.
                    </p>

                    <div :class="[FILA_PULSANTI, 'w-full sm:w-auto']">
                        <button type="submit" data-azione="conferma" :disabled="!puoConfermareCodice" :class="PULSANTE_SCURO">
                            <Check :class="ICONA" aria-hidden="true" />
                            <span>{{ trans('portale.due_passaggi.conferma') }}</span>
                        </button>
                        <button type="button" data-azione="indietro" :class="PULSANTE_CHIARO" @click="tornaAInquadra">
                            <ArrowLeft :class="ICONA" aria-hidden="true" />
                            <span>{{ trans('portale.due_passaggi.indietro') }}</span>
                        </button>
                    </div>
                </div>
            </form>

            <div v-else class="flex min-h-0 flex-1 flex-col">
                <div class="min-h-0 flex-1 overflow-y-auto px-5 pb-3.5 text-sm">
                    <div
                        v-if="modoEffettivo === 'attiva'"
                        data-campo="fatto"
                        :class="[
                            'mt-3.5 mb-3.5 flex items-start gap-2.5 rounded-[10px] border px-3.5 py-2.5 text-[13px]',
                            classiDelBadge('positivo'),
                        ]"
                    >
                        <Check class="mt-0.5 size-4 shrink-0" />
                        <div>
                            <b class="font-semibold">{{ trans('portale.due_passaggi.fatto.avviso_grassetto') }}</b>
                            {{ trans('portale.due_passaggi.fatto.avviso') }}
                        </div>
                    </div>

                    <section :class="['pb-3.5', modoEffettivo === 'attiva' ? 'pt-0' : 'pt-3.5']">
                        <h3 class="mb-2 text-xs font-semibold text-muted-foreground">
                            {{ trans('portale.due_passaggi.fatto.codici') }}
                        </h3>

                        <p class="mb-2.5 text-[13px] text-muted-foreground">
                            {{ trans('portale.due_passaggi.fatto.codici_testo') }}
                        </p>

                        <div data-codici class="grid grid-cols-2 gap-1.5">
                            <span
                                v-for="(voce, indice) in codici"
                                :key="indice"
                                data-codice
                                class="rounded-lg border border-border bg-slate-50 px-2.5 py-[7px] text-center text-sm font-semibold tracking-[0.05em] text-foreground tabular-nums dark:bg-neutral-900/70"
                            >{{ voce }}</span>
                        </div>

                        <div class="mt-2.5 flex flex-wrap gap-2">
                            <button
                                type="button"
                                data-azione="scarica-codici"
                                class="inline-flex h-[30px] cursor-pointer items-center justify-center rounded-lg border border-neutral-300 bg-card px-2.5 text-xs font-medium whitespace-nowrap text-slate-700 shadow-2xs transition-colors hover:bg-muted/60 dark:text-neutral-200 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700"
                                @click="scarica"
                            >
                                {{ trans('portale.due_passaggi.fatto.scarica') }}
                            </button>

                            <button
                                type="button"
                                data-azione="copia-codici"
                                class="inline-flex h-[30px] cursor-pointer items-center justify-center rounded-lg border border-neutral-300 bg-card px-2.5 text-xs font-medium whitespace-nowrap text-slate-700 shadow-2xs transition-colors hover:bg-muted/60 dark:text-neutral-200 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700"
                                @click="copiaICodici"
                            >
                                {{
                                    codiciCopiati
                                        ? trans('portale.due_passaggi.fatto.copiati')
                                        : trans('portale.due_passaggi.fatto.copia')
                                }}
                            </button>
                        </div>
                    </section>

                    <section class="border-t border-slate-100 py-3.5 dark:border-neutral-800">
                        <label
                            for="due-passaggi-al-sicuro"
                            class="flex cursor-pointer items-start gap-2.5 text-[13px] text-slate-700 select-none dark:text-neutral-300"
                        >
                            <input
                                id="due-passaggi-al-sicuro"
                                v-model="alSicuro"
                                type="checkbox"
                                data-campo="al-sicuro"
                                class="sr-only"
                            />
                            <span
                                aria-hidden="true"
                                :class="[
                                    'mt-px flex size-[18px] shrink-0 items-center justify-center rounded-[5px] border-[1.5px] transition-colors',
                                    alSicuro
                                        ? 'border-primary bg-primary text-primary-foreground'
                                        : 'border-slate-400 bg-card dark:border-neutral-600',
                                ]"
                            >
                                <Check v-if="alSicuro" class="size-3.5 stroke-[2.5]" />
                            </span>
                            <span>{{ trans('portale.due_passaggi.fatto.al_sicuro') }}</span>
                        </label>
                    </section>
                </div>

                <div
                    data-riepilogo
                    class="flex flex-wrap items-center justify-between gap-3 border-t border-border bg-card px-5 pt-3 pb-4"
                >
                    <p class="min-w-0 flex-1 basis-full text-[13px] text-slate-700 sm:basis-0 dark:text-neutral-300">
                        {{ trans('portale.due_passaggi.fatto.riepilogo') }}
                    </p>

                    <div :class="[FILA_PULSANTI, 'w-full sm:w-auto']">
                        <button type="button" data-azione="chiudi" :disabled="!alSicuro" :class="PULSANTE_SCURO" @click="chiudiDopoFatto">
                            {{ trans('portale.due_passaggi.fatto.chiudi') }}
                        </button>
                    </div>
                </div>
            </div>
        </DialogContent>
    </Dialog>
</template>
