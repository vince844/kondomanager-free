<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { Building2, CalendarDays } from 'lucide-vue-next';
import CampoGiorno from '@/components/CampoGiorno.vue';
import GuidaDelBenvenuto from '@/components/portale/profilo/GuidaDelBenvenuto.vue';
import IntestazionePortale from '@/components/portale/telaio/IntestazionePortale.vue';
import AvvisoDelPortale from '@/components/portale/telaio/AvvisoDelPortale.vue';
import PortaleLayout from '@/layouts/PortaleLayout.vue';
import { oggiDiRoma, piuGiorni } from '@/lib/giorno';
import { giornoInItaliano } from '@/lib/portale/posizione';
import { salvaIMieiDati } from '@/lib/portale/profilo';
import { scorriAlPrimoErrore } from '@/lib/scorrimentoAlPrimoErrore';
import type { DatiDellaPersona, PaginaBenvenuto, TipoDiDocumento } from '@/types/portale';

const props = defineProps<PaginaBenvenuto>();

function haDocumento(dati: DatiDellaPersona): boolean {
    return Boolean(dati.tipologia_documento || dati.numero_documento || dati.scadenza_documento);
}

const guidaAperta = ref(false);
const nome = ref(props.dati.nome);
const indirizzo = ref(props.dati.indirizzo ?? '');
const codiceFiscale = ref(props.dati.codice_fiscale ?? '');
const cellulare = ref(props.dati.cellulare ?? '');
const pec = ref(props.dati.pec ?? '');
const tipologiaDocumento = ref<TipoDiDocumento | null>(props.dati.tipologia_documento);
const numeroDocumento = ref(props.dati.numero_documento ?? '');
const scadenzaDocumento = ref(props.dati.scadenza_documento ?? '');
const documentoAperto = ref(haDocumento(props.dati));
/** La scadenza del documento viene dopo oggi (`after:today` nella regola): il calendario parte da domani. */
const domani = piuGiorni(oggiDiRoma(), 1);
const inCorso = ref(false);
const errori = ref<Record<string, string>>({});
const modulo = ref<HTMLFormElement | null>(null);

// I campi hanno l'id con «benvenuto-» davanti: la chiave dell'errore porta al suo campo (punto 33 della tappa 16).
const CAMPI_DEGLI_ERRORI: Record<string, string> = {
    nome: '#benvenuto-nome',
    codice_fiscale: '#benvenuto-codice-fiscale',
    indirizzo: '#benvenuto-indirizzo',
    cellulare: '#benvenuto-cellulare',
    pec: '#benvenuto-pec',
    tipologia_documento: '[data-tipo-documento="id_card"]',
    numero_documento: '#benvenuto-numero-documento',
    scadenza_documento: '#benvenuto-scadenza-documento',
};

watch(
    () => props.dati,
    (nuovi) => {
        nome.value = nuovi.nome;
        indirizzo.value = nuovi.indirizzo ?? '';
        codiceFiscale.value = nuovi.codice_fiscale ?? '';
        cellulare.value = nuovi.cellulare ?? '';
        pec.value = nuovi.pec ?? '';
        tipologiaDocumento.value = nuovi.tipologia_documento;
        numeroDocumento.value = nuovi.numero_documento ?? '';
        scadenzaDocumento.value = nuovi.scadenza_documento ?? '';
        if (haDocumento(nuovi)) {
            documentoAperto.value = true;
        }
    },
);

const titolo = computed(() => trans('portale.benvenuto.titolo', { nome: props.nome_breve }));

// Chi arriva da un invito è già atteso dallo studio: niente tre passi, e il salvataggio lo porta nel portale (la 987 del registro delle decisioni).
const conInvito = computed(() => (props.invito_per ?? []).length > 0);
// Chi è stato scollegato da un palazzo non aspetta un invito: legge i palazzi di prima e che cosa gli resta (la 988 del registro delle decisioni).
const scollegato = computed(() => !conInvito.value && (props.scollegato_da ?? []).length > 0);
const sottotitolo = computed(() => {
    if (conInvito.value) {
        return trans('portale.benvenuto.sottotitolo_invito', { palazzi: (props.invito_per ?? []).join(', ') });
    }

    return scollegato.value
        ? trans('portale.benvenuto.sottotitolo_scollegato', { palazzi: (props.scollegato_da ?? []).join(', ') })
        : trans('portale.benvenuto.sottotitolo');
});

// Chi è senza invito lo collega lo studio dalla sua scheda: un invito mandato a un account che esiste già non lo collega (prova a video del 04/12/2026).
const passi = computed(() => [
    {
        chiave: 'studio',
        numero: 1,
        titolo: trans('portale.benvenuto.adesso.passi.studio.titolo'),
        testo: trans('portale.benvenuto.adesso.passi.studio.testo'),
    },
    {
        chiave: 'collega',
        numero: 2,
        titolo: trans('portale.benvenuto.adesso.passi.collega.titolo'),
        testo: trans('portale.benvenuto.adesso.passi.collega.testo'),
    },
    {
        chiave: 'pieno',
        numero: 3,
        titolo: trans('portale.benvenuto.adesso.passi.pieno.titolo'),
        testo: trans('portale.benvenuto.adesso.passi.pieno.testo'),
    },
]);

const puoSalvare = computed(() => !inCorso.value && nome.value.trim() !== '' && indirizzo.value.trim() !== '');

function scegliTipoDocumento(tipo: TipoDiDocumento): void {
    tipologiaDocumento.value = tipologiaDocumento.value === tipo ? null : tipo;
    delete errori.value.tipologia_documento;
}

function invia(): void {
    if (!puoSalvare.value) {
        return;
    }

    inCorso.value = true;
    errori.value = {};

    salvaIMieiDati(
        props.salva_url,
        {
            nome: nome.value,
            indirizzo: indirizzo.value,
            codice_fiscale: codiceFiscale.value,
            cellulare: cellulare.value,
            pec: pec.value,
            tipologia_documento: tipologiaDocumento.value,
            numero_documento: numeroDocumento.value,
            scadenza_documento: scadenzaDocumento.value,
        },
        {
            onSuccess: () => {
                errori.value = {};
            },
            onError: (err) => {
                errori.value = { ...(err as Record<string, string>) };
                // Come nei moduli dello studio: la pagina va al primo campo sbagliato e ci mette il cursore; il messaggio resta finché il campo cambia.
                void scorriAlPrimoErrore(errori.value, { contenitore: modulo.value, mappaCampi: CAMPI_DEGLI_ERRORI });
            },
            onFinish: () => {
                inCorso.value = false;
            },
        },
    );
}
</script>

<template>
    <Head :title="titolo" />

    <PortaleLayout :conteggi="conteggi" :nome-palazzo="null">

        <AvvisoDelPortale />

        <div data-benvenuto class="mx-auto max-w-[760px]">
            <section data-riga="intestazione" class="mb-6">
                <IntestazionePortale
                    :titolo="titolo"
                    :sottotitolo="sottotitolo"
                    @guida="guidaAperta = true"
                />
            </section>

            <section v-if="!conInvito && !scollegato" data-riquadro="adesso" class="mb-4 min-w-0 rounded-xl border border-border bg-card">
                <div class="border-b border-slate-100 px-[18px] py-3.5 dark:border-neutral-800">
                    <h3 class="text-[15px] font-semibold text-foreground">
                        {{ trans('portale.benvenuto.adesso.titolo') }}
                    </h3>
                    <p class="mt-0.5 text-[13px] text-muted-foreground">
                        {{ trans('portale.benvenuto.adesso.testo') }}
                    </p>
                </div>

                <div class="px-[18px] py-3.5">
                    <div class="flex flex-col">
                        <div
                            v-for="passo in passi"
                            :key="passo.chiave"
                            :data-passo="passo.chiave"
                            class="flex items-start gap-3 py-2.5"
                        >
                            <span
                                aria-hidden="true"
                                class="flex size-6 shrink-0 items-center justify-center rounded-full border-2 border-border text-xs font-bold text-muted-foreground tabular-nums"
                            >
                                {{ passo.numero }}
                            </span>
                            <div class="min-w-0">
                                <p class="text-sm font-semibold text-foreground">
                                    {{ passo.titolo }}
                                </p>
                                <p class="text-[13px] text-muted-foreground">
                                    {{ passo.testo }}
                                </p>
                            </div>
                        </div>
                    </div>
                </div>

                <div
                    class="flex flex-col gap-2 border-t border-slate-100 px-[18px] py-2.5 sm:flex-row sm:items-center sm:justify-between dark:border-neutral-800"
                >
                    <span class="text-xs text-muted-foreground [overflow-wrap:anywhere]">
                        {{ trans('portale.benvenuto.adesso.nota', { email }) }}
                    </span>

                    <a
                        v-if="scrivi_url"
                        :href="scrivi_url"
                        data-azione="scrivi"
                        class="inline-flex h-[30px] w-full shrink-0 items-center justify-center rounded-lg border border-neutral-300 bg-card px-2.5 text-xs font-medium whitespace-nowrap text-slate-700 shadow-2xs transition-colors hover:bg-muted/60 sm:w-auto dark:text-neutral-200 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700"
                    >
                        {{ trans('portale.benvenuto.adesso.scrivi') }}
                    </a>
                </div>
            </section>

            <section v-if="scollegato" data-riquadro="resta" class="mb-4 min-w-0 rounded-xl border border-border bg-card">
                <div class="border-b border-slate-100 px-[18px] py-3.5 dark:border-neutral-800">
                    <h3 class="text-[15px] font-semibold text-foreground">
                        {{ trans('portale.benvenuto.resta.titolo') }}
                    </h3>
                    <p class="mt-0.5 text-[13px] text-muted-foreground">
                        {{ trans('portale.benvenuto.resta.testo') }}
                    </p>
                </div>

                <div class="flex flex-col px-[18px] py-3.5">
                    <div data-voce="agenda" class="flex items-start gap-3 py-2.5">
                        <span
                            aria-hidden="true"
                            class="flex size-6 shrink-0 items-center justify-center rounded-full border-2 border-border text-muted-foreground"
                        >
                            <CalendarDays class="size-3.5" />
                        </span>
                        <div class="min-w-0">
                            <p class="text-sm font-semibold text-foreground">
                                {{ trans('portale.benvenuto.resta.voci.agenda.titolo') }}
                            </p>
                            <p class="text-[13px] text-muted-foreground">
                                {{ trans('portale.benvenuto.resta.voci.agenda.testo') }}
                            </p>
                            <Link
                                :href="agenda_href"
                                data-azione="agenda"
                                class="mt-1 inline-block text-[13px] font-medium text-slate-700 underline underline-offset-[3px] transition-colors hover:text-foreground dark:text-neutral-300"
                            >
                                {{ trans('portale.benvenuto.resta.apri_agenda') }}
                            </Link>
                        </div>
                    </div>

                    <div data-voce="palazzo" class="flex items-start gap-3 py-2.5">
                        <span
                            aria-hidden="true"
                            class="flex size-6 shrink-0 items-center justify-center rounded-full border-2 border-border text-muted-foreground"
                        >
                            <Building2 class="size-3.5" />
                        </span>
                        <div class="min-w-0">
                            <p class="text-sm font-semibold text-foreground">
                                {{ trans('portale.benvenuto.resta.voci.palazzo.titolo') }}
                            </p>
                            <p class="text-[13px] text-muted-foreground">
                                {{ trans('portale.benvenuto.resta.voci.palazzo.testo') }}
                            </p>
                        </div>
                    </div>
                </div>

                <div
                    class="flex flex-col gap-2 border-t border-slate-100 px-[18px] py-2.5 sm:flex-row sm:items-center sm:justify-between dark:border-neutral-800"
                >
                    <span class="text-xs text-muted-foreground">
                        {{ trans('portale.benvenuto.resta.nota') }}
                    </span>

                    <a
                        v-if="scrivi_url"
                        :href="scrivi_url"
                        data-azione="scrivi"
                        class="inline-flex h-[30px] w-full shrink-0 items-center justify-center rounded-lg border border-neutral-300 bg-card px-2.5 text-xs font-medium whitespace-nowrap text-slate-700 shadow-2xs transition-colors hover:bg-muted/60 sm:w-auto dark:text-neutral-200 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700"
                    >
                        {{ trans('portale.benvenuto.adesso.scrivi') }}
                    </a>
                </div>
            </section>

            <section data-riquadro="dati" class="min-w-0 rounded-xl border border-border bg-card">
                <div class="border-b border-slate-100 px-[18px] py-3.5 dark:border-neutral-800">
                    <h3 class="text-[15px] font-semibold text-foreground">
                        {{ conInvito || scollegato ? trans('portale.benvenuto.dati.titolo_breve') : trans('portale.benvenuto.dati.titolo') }}
                    </h3>
                    <p class="mt-0.5 text-[13px] text-muted-foreground">
                        <template v-if="conInvito">{{ trans('portale.benvenuto.dati.testo_invito') }}</template>
                        <template v-else-if="scollegato">{{ trans('portale.benvenuto.dati.testo_scollegato') }}</template>
                        <template v-else>{{ trans('portale.benvenuto.dati.testo') }}</template>
                    </p>
                </div>

                <form ref="modulo" data-modulo="dati" @submit.prevent="invia">
                    <div class="px-[18px] py-3.5">
                        <div data-gruppo="chi" class="pb-3.5">
                            <h4
                                class="mb-2 flex items-center gap-1.5 text-xs font-semibold text-muted-foreground"
                            >
                                {{ trans('portale.benvenuto.dati.gruppi.chi') }}
                            </h4>

                            <div data-campi class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div>
                                    <label
                                        for="benvenuto-nome"
                                        class="mb-1 block text-[13px] font-medium text-slate-700 dark:text-neutral-300"
                                    >
                                        {{ trans('portale.benvenuto.dati.nome') }}
                                    </label>
                                    <input
                                        id="benvenuto-nome"
                                        v-model="nome"
                                        type="text"
                                        autocomplete="name"
                                        data-campo="nome"
                                        class="h-9 w-full rounded-lg border border-border bg-card px-2.5 text-[13px] text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
                                        @input="delete errori.nome"
                                    />
                                    <p v-if="errori.nome" data-errore="nome" class="mt-1 text-xs text-destructive">
                                        {{ errori.nome }}
                                    </p>
                                </div>

                                <div>
                                    <label
                                        for="benvenuto-codice-fiscale"
                                        class="mb-1 block text-[13px] font-medium text-slate-700 dark:text-neutral-300"
                                    >
                                        {{ trans('portale.benvenuto.dati.codice_fiscale') }}
                                    </label>
                                    <input
                                        id="benvenuto-codice-fiscale"
                                        v-model="codiceFiscale"
                                        type="text"
                                        data-campo="codice_fiscale"
                                        :placeholder="trans('portale.benvenuto.dati.segnaposto.codice_fiscale')"
                                        class="h-9 w-full rounded-lg border border-border bg-card px-2.5 text-[13px] text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
                                        @input="delete errori.codice_fiscale"
                                    />
                                    <p
                                        v-if="errori.codice_fiscale"
                                        data-errore="codice_fiscale"
                                        class="mt-1 text-xs text-destructive"
                                    >
                                        {{ errori.codice_fiscale }}
                                    </p>
                                </div>

                                <div class="sm:col-span-2">
                                    <label
                                        for="benvenuto-indirizzo"
                                        class="mb-1 block text-[13px] font-medium text-slate-700 dark:text-neutral-300"
                                    >
                                        {{ trans('portale.benvenuto.dati.indirizzo') }}
                                    </label>
                                    <input
                                        id="benvenuto-indirizzo"
                                        v-model="indirizzo"
                                        type="text"
                                        autocomplete="street-address"
                                        data-campo="indirizzo"
                                        :placeholder="trans('portale.benvenuto.dati.segnaposto.indirizzo')"
                                        class="h-9 w-full rounded-lg border border-border bg-card px-2.5 text-[13px] text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
                                        @input="delete errori.indirizzo"
                                    />
                                    <p
                                        v-if="errori.indirizzo"
                                        data-errore="indirizzo"
                                        class="mt-1 text-xs text-destructive"
                                    >
                                        {{ errori.indirizzo }}
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div data-gruppo="come" class="border-t border-slate-100 py-3.5 dark:border-neutral-800">
                            <h4
                                class="mb-2 flex items-center gap-1.5 text-xs font-semibold text-muted-foreground"
                            >
                                {{ trans('portale.benvenuto.dati.gruppi.come') }}
                            </h4>

                            <div data-campi class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div>
                                    <label
                                        for="benvenuto-cellulare"
                                        class="mb-1 block text-[13px] font-medium text-slate-700 dark:text-neutral-300"
                                    >
                                        {{ trans('portale.benvenuto.dati.cellulare') }}
                                    </label>
                                    <input
                                        id="benvenuto-cellulare"
                                        v-model="cellulare"
                                        type="tel"
                                        autocomplete="tel"
                                        data-campo="cellulare"
                                        :placeholder="trans('portale.benvenuto.dati.segnaposto.cellulare')"
                                        class="h-9 w-full rounded-lg border border-border bg-card px-2.5 text-[13px] text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
                                        @input="delete errori.cellulare"
                                    />
                                    <p
                                        v-if="errori.cellulare"
                                        data-errore="cellulare"
                                        class="mt-1 text-xs text-destructive"
                                    >
                                        {{ errori.cellulare }}
                                    </p>
                                </div>

                                <div>
                                    <label
                                        for="benvenuto-pec"
                                        class="mb-1 block text-[13px] font-medium text-slate-700 dark:text-neutral-300"
                                    >
                                        {{ trans('portale.benvenuto.dati.pec') }}
                                    </label>
                                    <input
                                        id="benvenuto-pec"
                                        v-model="pec"
                                        type="email"
                                        data-campo="pec"
                                        :placeholder="trans('portale.benvenuto.dati.segnaposto.pec')"
                                        class="h-9 w-full rounded-lg border border-border bg-card px-2.5 text-[13px] text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
                                        @input="delete errori.pec"
                                    />
                                    <p v-if="errori.pec" data-errore="pec" class="mt-1 text-xs text-destructive">
                                        {{ errori.pec }}
                                    </p>
                                </div>
                            </div>

                            <p class="mt-1.5 text-xs text-muted-foreground">
                                {{ trans('portale.benvenuto.dati.aiuto_pec') }}
                            </p>
                        </div>

                        <div data-gruppo="documento" class="border-t border-slate-100 pt-3.5 dark:border-neutral-800">
                            <h4
                                class="mb-2 flex flex-wrap items-center gap-1.5 text-xs font-semibold text-muted-foreground"
                            >
                                <span>{{ trans('portale.benvenuto.dati.gruppi.documento') }}</span>
                                <span class="font-medium tracking-normal text-muted-foreground normal-case">
                                    · {{ trans('portale.benvenuto.dati.facoltativo') }}
                                </span>
                            </h4>

                            <button
                                v-if="!documentoAperto"
                                type="button"
                                data-azione="documento"
                                class="cursor-pointer text-[13px] font-medium text-slate-700 underline underline-offset-[3px] transition-colors hover:text-foreground dark:text-neutral-300"
                                @click="documentoAperto = true"
                            >
                                {{ trans('portale.benvenuto.dati.aggiungi_documento') }}
                            </button>

                            <div v-else>
                                <div class="mb-3 flex flex-wrap gap-1.5">
                                    <button
                                        type="button"
                                        data-tipo-documento="id_card"
                                        :aria-pressed="tipologiaDocumento === 'id_card' ? 'true' : 'false'"
                                        class="inline-flex h-7 cursor-pointer items-center gap-1.5 rounded-lg border px-2.5 text-xs font-medium transition-colors"
                                        :class="
                                            tipologiaDocumento === 'id_card'
                                                ? 'border-foreground bg-slate-50 text-foreground dark:bg-neutral-900'
                                                : 'border-border bg-card text-slate-700 hover:border-slate-300 dark:text-neutral-300 dark:hover:border-neutral-700'
                                        "
                                        @click="scegliTipoDocumento('id_card')"
                                    >
                                        {{ trans('portale.benvenuto.dati.tipi.id_card') }}
                                    </button>

                                    <button
                                        type="button"
                                        data-tipo-documento="passport"
                                        :aria-pressed="tipologiaDocumento === 'passport' ? 'true' : 'false'"
                                        class="inline-flex h-7 cursor-pointer items-center gap-1.5 rounded-lg border px-2.5 text-xs font-medium transition-colors"
                                        :class="
                                            tipologiaDocumento === 'passport'
                                                ? 'border-foreground bg-slate-50 text-foreground dark:bg-neutral-900'
                                                : 'border-border bg-card text-slate-700 hover:border-slate-300 dark:text-neutral-300 dark:hover:border-neutral-700'
                                        "
                                        @click="scegliTipoDocumento('passport')"
                                    >
                                        {{ trans('portale.benvenuto.dati.tipi.passport') }}
                                    </button>
                                </div>

                                <p
                                    v-if="errori.tipologia_documento"
                                    data-errore="tipologia_documento"
                                    class="mb-2 text-xs text-destructive"
                                >
                                    {{ errori.tipologia_documento }}
                                </p>

                                <div data-campi class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                    <div>
                                        <label
                                            for="benvenuto-numero-documento"
                                            class="mb-1 block text-[13px] font-medium text-slate-700 dark:text-neutral-300"
                                        >
                                            {{ trans('portale.benvenuto.dati.numero') }}
                                        </label>
                                        <input
                                            id="benvenuto-numero-documento"
                                            v-model="numeroDocumento"
                                            type="text"
                                            data-campo="numero_documento"
                                            class="h-9 w-full rounded-lg border border-border bg-card px-2.5 text-[13px] text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
                                            @input="delete errori.numero_documento"
                                        />
                                        <p
                                            v-if="errori.numero_documento"
                                            data-errore="numero_documento"
                                            class="mt-1 text-xs text-destructive"
                                        >
                                            {{ errori.numero_documento }}
                                        </p>
                                    </div>

                                    <div>
                                        <label
                                            for="benvenuto-scadenza-documento"
                                            class="mb-1 block text-[13px] font-medium text-slate-700 dark:text-neutral-300"
                                        >
                                            {{ trans('portale.benvenuto.dati.scadenza') }}
                                        </label>
                                        <!-- Il campo del giorno del programma, come nella scheda della persona dello studio, al posto di quello del browser
                                             («dd/mm/yyyy»): il valore resta `aaaa-mm-gg`, quello che la regola `date|after:today` legge. -->
                                        <CampoGiorno
                                            id="benvenuto-scadenza-documento"
                                            class="h-9 text-[13px]"
                                            data-testid="scadenza_documento"
                                            svuotabile
                                            :min="domani"
                                            :model-value="scadenzaDocumento"
                                            @update:model-value="
                                                (giorno: string) => {
                                                    scadenzaDocumento = giorno || '';
                                                    delete errori.scadenza_documento;
                                                }
                                            "
                                        />
                                        <p
                                            v-if="errori.scadenza_documento"
                                            data-errore="scadenza_documento"
                                            class="mt-1 text-xs text-destructive"
                                        >
                                            {{ errori.scadenza_documento }}
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div
                        class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 px-[18px] py-2.5 dark:border-neutral-800"
                    >
                        <span v-if="salvati_il" data-campo="salvati" class="text-xs text-muted-foreground">
                            {{ trans('portale.benvenuto.dati.salvati', { giorno: giornoInItaliano(salvati_il) }) }}
                        </span>
                        <span v-else />

                        <button
                            type="submit"
                            data-azione="salva"
                            :disabled="!puoSalvare"
                            class="inline-flex h-[30px] cursor-pointer items-center justify-center rounded-lg bg-primary px-2.5 text-xs font-semibold whitespace-nowrap text-primary-foreground shadow-2xs transition-colors hover:bg-primary/90 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            {{ conInvito ? trans('portale.benvenuto.dati.salva_invito') : trans('portale.benvenuto.dati.salva') }}
                        </button>
                    </div>
                </form>
            </section>
        </div>

        <GuidaDelBenvenuto :open="guidaAperta" @update:open="guidaAperta = $event" />
    </PortaleLayout>
</template>
