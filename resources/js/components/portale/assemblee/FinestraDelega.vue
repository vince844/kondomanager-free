<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * «Dai la delega» (tappa 15, standard delle finestre, decisione 608): la finestra a gruppi come «Nuova segnalazione». «A chi»: un altro condòmino,
 * cercato dopo tre lettere (si vede solo il nome e la scala), o un'altra persona con nome e cognome; «Per quali punti»; «Come la firmi»: con
 * l'accesso, o a mano (si scarica la delega già intestata e si carica il file firmato); «Prima di mandarla» con il riepilogo e a chi va l'email
 * (decisione 1541): «Mandiamo la delega per email a … e allo studio» quando parte anche al delegato, cioè al condòmino che la ricerca dà con `email`
 * (lo studio ha il suo indirizzo e, se ha l'accesso, la sua voce «Aggiornamento delega» è accesa: decisione 1554 (2)) o all'altra persona di cui si
 * scrive l'email; altrimenti «La mandiamo allo studio» e «avvisa tu …». In fondo l'azione e poi «Annulla». Gli errori del server stanno sotto i campi;
 * quelli generali in testa.
 */
import { Camera, Check, Loader2, Upload, X } from 'lucide-vue-next';
import { trans, transChoice } from 'laravel-vue-i18n';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { FILA_PULSANTI, ICONA, PULSANTE_CHIARO, PULSANTE_SCURO } from '@/lib/finestre/pulsanti';
import { puntiDellaDelega, titoloDellAssemblea } from '@/lib/portale/assemblee';
import { abbastanzaLettere, cercaDelegabili, fileDellaDelegaValido, mandaLaDelega } from '@/lib/portale/delega';
import { classeDelSegmento, CORNICE_DEI_SEGMENTI, SEGMENTO } from '@/lib/portale/segmenti';
import type { AssembleaNelPortale, CondominoDelegabile, DelegaDaMandare, FirmaDellaDelega } from '@/types/portale';

defineOptions({ name: 'FinestraDelega' });

const props = defineProps<{
    open: boolean;
    assemblea: AssembleaNelPortale;
    palazzo: string;
}>();

const emit = defineEmits<{
    (e: 'update:open', valore: boolean): void;
}>();

const PAUSA_DELLA_RICERCA = 250;

const aChi = ref<'condomino' | 'altra'>('condomino');
const testoRicerca = ref('');
const trovati = ref<CondominoDelegabile[]>([]);
const cercando = ref(false);
const condominoScelto = ref<CondominoDelegabile | null>(null);
const nomeAltra = ref('');
const cognomeAltra = ref('');
const emailAltra = ref('');
const sceltaPunti = ref<'tutti' | 'alcuni'>('tutti');
const puntiScelti = ref<number[]>([]);
const firmaScelta = ref<FirmaDellaDelega>('accesso');
const fileScelto = ref<File | null>(null);
const inputFile = ref<HTMLInputElement | null>(null);
const inCorso = ref(false);
const errori = ref<Record<string, string>>({});

let timer: ReturnType<typeof setTimeout> | null = null;
let numeroRichiesta = 0;

const delega = computed(() => props.assemblea.delega);
const punti = computed(() => props.assemblea.punti);

const firmeDisponibili = computed<FirmaDellaDelega[]>(() => {
    const elenco = delega.value?.firme;

    return elenco && elenco.length > 0 ? elenco : ['accesso'];
});

function fermaLaRicerca(): void {
    if (timer !== null) {
        clearTimeout(timer);
        timer = null;
    }
    numeroRichiesta += 1;
}

function ripartiVuota(): void {
    fermaLaRicerca();
    aChi.value = 'condomino';
    testoRicerca.value = '';
    trovati.value = [];
    cercando.value = false;
    condominoScelto.value = null;
    nomeAltra.value = '';
    cognomeAltra.value = '';
    emailAltra.value = '';
    sceltaPunti.value = 'tutti';
    puntiScelti.value = [];
    firmaScelta.value = firmeDisponibili.value[0] ?? 'accesso';
    fileScelto.value = null;
    inCorso.value = false;
    errori.value = {};
}

watch(() => props.open, ripartiVuota, { immediate: true });

onBeforeUnmount(fermaLaRicerca);

const sottotitolo = computed(() =>
    trans('portale.delega.finestra.sottotitolo', {
        assemblea: titoloDellAssemblea(props.assemblea.tipo, props.assemblea.giorno),
        palazzo: props.palazzo,
    }),
);

function scegliAChi(valore: 'condomino' | 'altra'): void {
    aChi.value = valore;
    delete errori.value.a_chi;
    delete errori.value.condomino_id;
    delete errori.value.nome;
    delete errori.value.cognome;
    delete errori.value.email;
}

/** La ricerca non trova nessuno (un inquilino, un parente): si passa a «Un'altra persona». */
function passaAUnAltraPersona(): void {
    fermaLaRicerca();
    testoRicerca.value = '';
    trovati.value = [];
    cercando.value = false;
    scegliAChi('altra');
}

/** La ricerca parte dopo una pausa e solo con tre lettere; una risposta vecchia non copre una più nuova. */
function scriviLaRicerca(valore: string): void {
    testoRicerca.value = valore;
    delete errori.value.condomino_id;
    fermaLaRicerca();
    const url = delega.value?.cerca_url;
    if (!url || !abbastanzaLettere(valore)) {
        trovati.value = [];
        cercando.value = false;

        return;
    }
    cercando.value = true;
    const mia = numeroRichiesta;
    timer = setTimeout(async () => {
        timer = null;
        try {
            const elenco = await cercaDelegabili(url, valore);
            if (mia === numeroRichiesta) {
                trovati.value = elenco;
            }
        } catch {
            if (mia === numeroRichiesta) {
                trovati.value = [];
            }
        } finally {
            if (mia === numeroRichiesta) {
                cercando.value = false;
            }
        }
    }, PAUSA_DELLA_RICERCA);
}

function scegliCondomino(condomino: CondominoDelegabile): void {
    condominoScelto.value = condomino;
    testoRicerca.value = '';
    trovati.value = [];
    fermaLaRicerca();
    cercando.value = false;
    delete errori.value.condomino_id;
}

function cambiaCondomino(): void {
    condominoScelto.value = null;
}

const nessunTrovato = computed(
    () => condominoScelto.value === null && abbastanzaLettere(testoRicerca.value) && !cercando.value && trovati.value.length === 0,
);

function alternaPunto(numero: number): void {
    puntiScelti.value = puntiScelti.value.includes(numero) ? puntiScelti.value.filter((n) => n !== numero) : [...puntiScelti.value, numero];
    delete errori.value.punti;
}

const puntiOrdinati = computed<number[]>(() => [...puntiScelti.value].sort((a, b) => a - b));

function impostaFile(file: File | null): void {
    delete errori.value.file;
    if (file && !fileDellaDelegaValido(file)) {
        fileScelto.value = null;
        errori.value = { ...errori.value, file: trans('portale.delega.errori.file') };

        return;
    }
    fileScelto.value = file;
}

function onFileChange(evento: Event): void {
    const bersaglio = evento.target as HTMLInputElement | null;
    impostaFile(bersaglio?.files?.[0] ?? null);
}

function onFileDrop(evento: DragEvent): void {
    impostaFile(evento.dataTransfer?.files?.[0] ?? null);
}

function scegliFirma(firma: FirmaDellaDelega): void {
    firmaScelta.value = firma;
    delete errori.value.firma;
    delete errori.value.file;
}

const nomeDelegato = computed<string>(() => {
    if (aChi.value === 'condomino') {
        return condominoScelto.value?.nome ?? '';
    }
    const nome = nomeAltra.value.trim();
    const cognome = cognomeAltra.value.trim();

    return nome !== '' && cognome !== '' ? `${nome} ${cognome}` : '';
});

/** Al delegato si può scrivere: il condòmino scelto con l'email presso lo studio, o l'altra persona con l'email scritta. */
const conEmail = computed<boolean>(() =>
    aChi.value === 'condomino' ? condominoScelto.value?.email === true : /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailAltra.value.trim()),
);

/**
 * «Prima di mandarla»: a chi va l'email (al delegato e allo studio, o solo allo studio e «avvisa tu …»), poi la revoca. Le frasi si uniscono qui, con lo
 * spazio: nel modello lo spazio in fondo a un `<template>` si perde.
 */
const testoPrima = computed<string>(() => {
    const delegato = nomeDelegato.value;
    const chiave = !delegato
        ? null
        : conEmail.value
          ? 'portale.delega.finestra.prima_email'
          : aChi.value === 'condomino'
            ? 'portale.delega.finestra.prima_senza_email'
            : 'portale.delega.finestra.prima_altra';

    return [chiave ? trans(chiave, { delegato }) : null, trans('portale.delega.finestra.prima_revoca')]
        .filter((frase): frase is string => !!frase)
        .join(' ');
});

const testoRiepilogo = computed<string>(() =>
    trans('portale.delega.finestra.riepilogo', {
        punti: puntiDellaDelega(sceltaPunti.value === 'tutti' ? null : puntiOrdinati.value, punti.value.length),
        firma: trans(`portale.delega.firme.${firmaScelta.value}`),
    }),
);

const puoMandare = computed<boolean>(() => {
    if (inCorso.value || nomeDelegato.value === '' || !delega.value?.manda_url) {
        return false;
    }
    if (sceltaPunti.value === 'alcuni' && puntiOrdinati.value.length === 0) {
        return false;
    }
    if (firmaScelta.value === 'mano' && fileScelto.value === null) {
        return false;
    }

    return true;
});

function annulla(): void {
    if (!inCorso.value) {
        emit('update:open', false);
    }
}

function inviaDelega(): void {
    const url = delega.value?.manda_url;
    if (!url || !puoMandare.value) {
        return;
    }

    const dati: DelegaDaMandare = {
        a_chi: aChi.value,
        condomino_id: aChi.value === 'condomino' ? (condominoScelto.value?.id ?? null) : null,
        nome: aChi.value === 'altra' ? nomeAltra.value.trim() : null,
        cognome: aChi.value === 'altra' ? cognomeAltra.value.trim() : null,
        email: aChi.value === 'altra' && emailAltra.value.trim() !== '' ? emailAltra.value.trim() : null,
        tutti_i_punti: sceltaPunti.value === 'tutti',
        punti: sceltaPunti.value === 'tutti' ? [] : puntiOrdinati.value,
        firma: firmaScelta.value,
        file: firmaScelta.value === 'mano' ? fileScelto.value : null,
    };

    inCorso.value = true;
    errori.value = {};

    mandaLaDelega(url, dati, {
        onSuccess: () => {
            inCorso.value = false;
            emit('update:open', false);
        },
        onError: (err) => {
            inCorso.value = false;
            errori.value = { ...(err as Record<string, string>) };
        },
        onFinish: () => {
            inCorso.value = false;
        },
    });
}

const erroreDiNome = computed(() => errori.value.nome ?? errori.value.cognome ?? null);
const erroreDiChi = computed(() => errori.value.a_chi ?? errori.value.condomino_id ?? null);
</script>

<template>
    <Dialog :open="open" @update:open="(v) => (v ? emit('update:open', true) : annulla())">
        <DialogContent
            data-finestra="delega"
            class="top-[8vh] flex max-h-[85vh] translate-y-0 flex-col gap-0 overflow-hidden p-0 sm:max-w-[560px]"
            @open-auto-focus.prevent
        >
            <DialogHeader class="border-b border-slate-100 px-5 pt-4 pr-12 pb-3 text-left dark:border-neutral-800">
                <DialogTitle>{{ trans('portale.delega.finestra.titolo') }}</DialogTitle>
                <DialogDescription class="text-[13px] text-muted-foreground">{{ sottotitolo }}</DialogDescription>
            </DialogHeader>

            <div class="min-h-0 flex-1 overflow-y-auto px-5 pb-3.5 text-sm">
                <p v-if="errori.delega" data-errore="delega" role="alert" class="mt-3.5 rounded-lg border border-destructive/30 bg-destructive/5 px-3 py-2 text-[13px] text-destructive">
                    {{ errori.delega }}
                </p>

                <section data-gruppo="a-chi" class="border-t border-slate-100 py-3.5 first:border-t-0 dark:border-neutral-800">
                    <h3 class="mb-2 text-xs font-semibold text-muted-foreground">
                        {{ trans('portale.delega.finestra.gruppo_a_chi') }}
                    </h3>

                    <div :class="CORNICE_DEI_SEGMENTI">
                        <button
                            type="button"
                            data-a-chi="condomino"
                            :aria-pressed="aChi === 'condomino' ? 'true' : 'false'"
                            class="cursor-pointer px-2"
                            :class="[SEGMENTO, classeDelSegmento(aChi === 'condomino')]"
                            @click="scegliAChi('condomino')"
                        >
                            <span class="hidden sm:inline">{{ trans('portale.delega.finestra.condomino') }}</span>
                            <span class="sm:hidden">{{ trans('portale.delega.finestra.condomino_breve') }}</span>
                        </button>
                        <button
                            type="button"
                            data-a-chi="altra"
                            :aria-pressed="aChi === 'altra' ? 'true' : 'false'"
                            class="cursor-pointer px-2"
                            :class="[SEGMENTO, classeDelSegmento(aChi === 'altra')]"
                            @click="scegliAChi('altra')"
                        >
                            <span class="hidden sm:inline">{{ trans('portale.delega.finestra.altra') }}</span>
                            <span class="sm:hidden">{{ trans('portale.delega.finestra.altra_breve') }}</span>
                        </button>
                    </div>

                    <div v-if="aChi === 'condomino'" data-scelta="condomino" class="mt-2.5">
                        <div
                            v-if="condominoScelto"
                            data-campo="condomino-scelto"
                            class="flex items-center justify-between gap-2 rounded-lg border border-foreground bg-slate-50 px-2.5 py-1.5 text-[13px] dark:bg-neutral-900"
                        >
                            <span class="min-w-0 truncate">
                                <span class="font-medium text-foreground">{{ condominoScelto.nome }}</span>
                                <span v-if="condominoScelto.scala" class="ml-1.5 text-xs text-muted-foreground">{{ condominoScelto.scala }}</span>
                            </span>
                            <button
                                type="button"
                                data-azione="cambia-condomino"
                                class="inline-flex size-6 shrink-0 cursor-pointer items-center justify-center rounded-md text-muted-foreground hover:bg-muted/60 hover:text-foreground"
                                :aria-label="trans('portale.delega.finestra.cambia')"
                                @click="cambiaCondomino"
                            >
                                <X class="size-3.5" aria-hidden="true" />
                            </button>
                        </div>

                        <template v-else>
                            <input
                                :value="testoRicerca"
                                type="text"
                                autocomplete="off"
                                data-campo="cerca"
                                :placeholder="trans('portale.delega.finestra.cerca')"
                                :aria-label="trans('portale.delega.finestra.cerca')"
                                class="h-9 w-full rounded-lg border border-border bg-card px-2.5 text-[13px] text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
                                @input="scriviLaRicerca(($event.target as HTMLInputElement).value)"
                            />
                            <ul v-if="trovati.length > 0" data-elenco="trovati" class="mt-1.5 divide-y divide-border/60 overflow-hidden rounded-lg border border-border bg-card">
                                <li v-for="condomino in trovati" :key="condomino.id">
                                    <button
                                        type="button"
                                        :data-condomino="condomino.id"
                                        class="flex w-full cursor-pointer items-center justify-between gap-2 px-2.5 py-1.5 text-left text-[13px] hover:bg-muted/50"
                                        @click="scegliCondomino(condomino)"
                                    >
                                        <span class="font-medium text-foreground">{{ condomino.nome }}</span>
                                        <span v-if="condomino.scala" class="text-xs text-muted-foreground">{{ condomino.scala }}</span>
                                    </button>
                                </li>
                            </ul>
                            <p v-if="nessunTrovato" data-campo="nessuno" class="mt-1.5 text-xs text-muted-foreground">
                                {{ trans('portale.delega.finestra.nessuno') }}
                                <button
                                    type="button"
                                    data-azione="passa-ad-altra"
                                    class="inline cursor-pointer font-medium text-foreground underline underline-offset-2"
                                    @click="passaAUnAltraPersona"
                                >
                                    <span class="hidden sm:inline">{{ trans('portale.delega.finestra.nessuno_azione', { altra: trans('portale.delega.finestra.altra') }) }}</span
                                    ><span class="sm:hidden">{{ trans('portale.delega.finestra.nessuno_azione', { altra: trans('portale.delega.finestra.altra_breve') }) }}</span></button
                                >.
                            </p>
                        </template>
                    </div>

                    <div v-else data-scelta="altra" class="mt-2.5 grid grid-cols-1 gap-2 sm:grid-cols-2">
                        <input
                            v-model="nomeAltra"
                            type="text"
                            data-campo="nome"
                            :placeholder="trans('portale.delega.finestra.nome')"
                            :aria-label="trans('portale.delega.finestra.nome')"
                            class="h-9 w-full rounded-lg border border-border bg-card px-2.5 text-[13px] text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
                            @input="delete errori.nome"
                        />
                        <input
                            v-model="cognomeAltra"
                            type="text"
                            data-campo="cognome"
                            :placeholder="trans('portale.delega.finestra.cognome')"
                            :aria-label="trans('portale.delega.finestra.cognome')"
                            class="h-9 w-full rounded-lg border border-border bg-card px-2.5 text-[13px] text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
                            @input="delete errori.cognome"
                        />
                        <div class="sm:col-span-2">
                            <input
                                v-model="emailAltra"
                                type="email"
                                inputmode="email"
                                autocomplete="off"
                                data-campo="email"
                                :placeholder="trans('portale.delega.finestra.email')"
                                :aria-label="trans('portale.delega.finestra.email')"
                                class="h-9 w-full rounded-lg border border-border bg-card px-2.5 text-[13px] text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
                                @input="delete errori.email"
                            />
                            <p class="mt-1 text-xs text-muted-foreground">{{ trans('portale.delega.finestra.email_aiuto') }}</p>
                            <p v-if="errori.email" data-errore="email" class="mt-1 text-xs text-destructive">{{ errori.email }}</p>
                        </div>
                    </div>

                    <p v-if="erroreDiChi" data-errore="a-chi" class="mt-1.5 text-xs text-destructive">{{ erroreDiChi }}</p>
                    <p v-if="erroreDiNome" data-errore="nome" class="mt-1.5 text-xs text-destructive">{{ erroreDiNome }}</p>

                    <!-- Il pulsante con le sue parole: al telefono «Altra persona», al computer «Un'altra persona» (tappa 16). -->
                    <p data-campo="aiuto-a-chi" class="mt-1.5 text-xs text-muted-foreground">
                        <span class="hidden sm:inline">{{ trans('portale.delega.finestra.aiuto_a_chi', { altra: trans('portale.delega.finestra.altra') }) }}</span>
                        <span class="sm:hidden">{{ trans('portale.delega.finestra.aiuto_a_chi', { altra: trans('portale.delega.finestra.altra_breve') }) }}</span>
                    </p>
                </section>

                <section data-gruppo="punti" class="border-t border-slate-100 py-3.5 first:border-t-0 dark:border-neutral-800">
                    <h3 class="mb-2 text-xs font-semibold text-muted-foreground">
                        {{ trans('portale.delega.finestra.gruppo_punti') }}
                    </h3>

                    <div :class="CORNICE_DEI_SEGMENTI">
                        <button
                            type="button"
                            data-punti="tutti"
                            :aria-pressed="sceltaPunti === 'tutti' ? 'true' : 'false'"
                            class="cursor-pointer px-2"
                            :class="[SEGMENTO, classeDelSegmento(sceltaPunti === 'tutti')]"
                            @click="sceltaPunti = 'tutti'"
                        >
                            <span class="hidden sm:inline">{{ transChoice('portale.delega.finestra.tutti', punti.length, { count: punti.length }) }}</span>
                            <span class="sm:hidden">{{ trans('portale.delega.finestra.tutti_breve') }}</span>
                        </button>
                        <button
                            type="button"
                            data-punti="alcuni"
                            :aria-pressed="sceltaPunti === 'alcuni' ? 'true' : 'false'"
                            class="cursor-pointer px-2"
                            :class="[SEGMENTO, classeDelSegmento(sceltaPunti === 'alcuni')]"
                            @click="sceltaPunti = 'alcuni'"
                        >
                            {{ trans('portale.delega.finestra.alcuni') }}
                        </button>
                    </div>

                    <div v-if="sceltaPunti === 'alcuni'" class="mt-2.5 grid grid-cols-1 gap-1.5 sm:grid-cols-2">
                        <button
                            v-for="punto in punti"
                            :key="punto.numero"
                            type="button"
                            role="checkbox"
                            :data-punto="punto.numero"
                            :aria-checked="puntiScelti.includes(punto.numero) ? 'true' : 'false'"
                            class="flex cursor-pointer items-center gap-2 rounded-lg border px-2.5 py-[7px] text-left text-[13px] transition-colors"
                            :class="
                                puntiScelti.includes(punto.numero)
                                    ? 'border-foreground bg-slate-50 text-foreground dark:bg-neutral-900'
                                    : 'border-border bg-card text-foreground hover:border-slate-300 dark:hover:border-neutral-700'
                            "
                            @click="alternaPunto(punto.numero)"
                        >
                            <span
                                class="flex size-4 shrink-0 items-center justify-center rounded-[4px] border text-xs leading-none"
                                :class="puntiScelti.includes(punto.numero) ? 'border-foreground bg-foreground text-background' : 'border-slate-400 dark:border-neutral-600'"
                            >
                                <Check v-if="puntiScelti.includes(punto.numero)" class="size-3" aria-hidden="true" />
                            </span>
                            <span class="min-w-0 truncate">
                                <span class="font-medium tabular-nums">{{ punto.numero }}</span> {{ punto.breve }}
                            </span>
                        </button>
                    </div>

                    <p v-if="errori.punti" data-errore="punti" class="mt-1.5 text-xs text-destructive">{{ errori.punti }}</p>
                    <p class="mt-1.5 text-xs text-muted-foreground">{{ trans('portale.delega.finestra.aiuto_punti') }}</p>
                </section>

                <section data-gruppo="firma" class="border-t border-slate-100 py-3.5 first:border-t-0 dark:border-neutral-800">
                    <h3 class="mb-2 text-xs font-semibold text-muted-foreground">
                        {{ trans('portale.delega.finestra.gruppo_firma') }}
                    </h3>

                    <template v-if="firmeDisponibili.length > 1">
                        <div :class="CORNICE_DEI_SEGMENTI">
                            <button
                                v-for="firma in firmeDisponibili"
                                :key="firma"
                                type="button"
                                :data-firma="firma"
                                :aria-pressed="firmaScelta === firma ? 'true' : 'false'"
                                class="cursor-pointer px-2"
                                :class="[SEGMENTO, classeDelSegmento(firmaScelta === firma)]"
                                @click="scegliFirma(firma)"
                            >
                                <span class="hidden sm:inline">{{ trans(`portale.delega.finestra.${firma}`) }}</span>
                                <span class="sm:hidden">{{ trans(`portale.delega.finestra.${firma}_breve`) }}</span>
                            </button>
                        </div>
                        <p class="mt-1.5 text-xs text-muted-foreground">{{ trans('portale.delega.finestra.aiuto_firma') }}</p>
                    </template>
                    <p v-else class="text-xs text-muted-foreground">
                        {{ trans(firmeDisponibili[0] === 'mano' ? 'portale.delega.finestra.solo_mano' : 'portale.delega.finestra.solo_accesso') }}
                    </p>

                    <!-- A mano (decisione 1541): 1. scarica la delega intestata, stampala e firmala; 2. caricala firmata. Al telefono «Scatta una foto», come
                         nelle segnalazioni; al computer anche il trascinamento. -->
                    <div
                        v-if="firmaScelta === 'mano'"
                        data-campo="file"
                        class="mt-2.5 rounded-lg border border-dashed border-slate-400 p-3 text-[13px] text-slate-700 dark:border-neutral-600 dark:text-neutral-300"
                        @dragover.prevent
                        @drop.prevent="onFileDrop"
                    >
                        <p v-if="delega?.modulo_url" data-passo="1">
                            1.
                            <a :href="delega.modulo_url" data-azione="scarica-modulo" class="font-semibold text-foreground underline underline-offset-2">{{
                                trans('portale.delega.finestra.scarica_modulo')
                            }}</a
                            >{{ trans('portale.delega.finestra.passo_1') }}
                        </p>
                        <p data-passo="2" class="mt-1.5">{{ delega?.modulo_url ? '2. ' : '' }}{{ trans('portale.delega.finestra.passo_2') }}</p>
                        <div class="mt-2 flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center">
                            <label
                                data-azione="scatta"
                                class="hidden h-8 w-full cursor-pointer items-center justify-center gap-2 rounded-lg border border-neutral-300 bg-card px-3 text-[13px] font-medium whitespace-nowrap text-slate-700 shadow-2xs transition-colors hover:bg-muted/60 pointer-coarse:inline-flex sm:w-auto dark:text-neutral-200 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700"
                            >
                                <Camera class="size-3.5 shrink-0" aria-hidden="true" />
                                <span>{{ trans('portale.delega.finestra.scatta') }}</span>
                                <input type="file" accept="image/*" capture="environment" class="sr-only" @change="onFileChange" />
                            </label>
                            <label
                                data-azione="scegli-file"
                                class="inline-flex h-8 w-full cursor-pointer items-center justify-center gap-2 rounded-lg border border-neutral-300 bg-card px-3 text-[13px] font-medium whitespace-nowrap text-slate-700 shadow-2xs transition-colors hover:bg-muted/60 sm:w-auto dark:text-neutral-200 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700"
                            >
                                <Upload class="size-3.5 shrink-0" aria-hidden="true" />
                                <span>{{ trans('portale.delega.finestra.scegli_file') }}</span>
                                <input
                                    ref="inputFile"
                                    type="file"
                                    accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"
                                    class="sr-only"
                                    @change="onFileChange"
                                />
                            </label>
                            <span class="hidden text-xs text-muted-foreground pointer-fine:inline">{{ trans('portale.delega.finestra.trascina') }}</span>
                        </div>
                        <p class="mt-1.5 text-xs text-muted-foreground">{{ trans('portale.delega.finestra.file_limite') }}</p>

                        <div v-if="fileScelto" data-campo="file-scelto" class="mt-1 flex flex-wrap items-center gap-2 text-xs text-foreground">
                            <span class="font-medium">{{ trans('portale.delega.finestra.scelto', { nome: fileScelto.name }) }}</span>
                            <button type="button" class="cursor-pointer underline underline-offset-2" @click="inputFile?.click()">
                                {{ trans('portale.delega.finestra.cambia') }}
                            </button>
                        </div>
                    </div>

                    <p v-if="errori.firma" data-errore="firma" class="mt-1.5 text-xs text-destructive">{{ errori.firma }}</p>
                    <p v-if="errori.file" data-errore="file" class="mt-1.5 text-xs text-destructive">{{ errori.file }}</p>
                </section>

                <section data-gruppo="prima" class="border-t border-slate-100 py-3.5 first:border-t-0 dark:border-neutral-800">
                    <h3 class="mb-2 text-xs font-semibold text-muted-foreground">
                        {{ trans('portale.delega.finestra.gruppo_prima') }}
                    </h3>
                    <p data-campo="prima" class="text-[13px] text-slate-700 dark:text-neutral-300">
                        {{ testoPrima }}
                    </p>
                </section>
            </div>

            <div data-riepilogo class="flex flex-wrap items-center justify-between gap-3 border-t border-border bg-card px-5 pt-3 pb-4">
                <p class="min-w-0 flex-1 basis-full text-[13px] text-slate-700 sm:basis-0 dark:text-neutral-300">
                    <template v-if="nomeDelegato">
                        <b class="font-semibold text-foreground">{{ nomeDelegato }}</b>
                        {{ testoRiepilogo }}
                    </template>
                    <template v-else>{{ trans('portale.delega.finestra.riepilogo_vuoto') }}</template>
                </p>

                <div :class="[FILA_PULSANTI, 'w-full sm:w-auto']">
                    <button type="button" data-azione="manda" :disabled="!puoMandare" :class="PULSANTE_SCURO" @click="inviaDelega">
                        <Loader2 v-if="inCorso" :class="[ICONA, 'animate-spin']" aria-hidden="true" />
                        <Check v-else :class="ICONA" aria-hidden="true" />
                        <span>{{ trans('portale.delega.finestra.manda') }}</span>
                    </button>
                    <button type="button" data-azione="annulla" :disabled="inCorso" :class="PULSANTE_CHIARO" @click="annulla">
                        <X :class="ICONA" aria-hidden="true" />
                        <span>{{ trans('portale.delega.finestra.annulla') }}</span>
                    </button>
                </div>
            </div>
        </DialogContent>
    </Dialog>
</template>
