<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Il modulo «Nuovo fornitore» (decisione 925), sul modello dei moduli delle anagrafiche.
 *
 * - Barra in alto (decisione 924): «‹ Fornitori» a sinistra, «Guida» a destra; «Salva» e «Annulla» solo in
 *   basso, con la riga «Non salvato» accanto.
 * - La forma A della decisione 1461 (1): a sinistra «Dati principali» (ragione sociale, partita IVA, codice fiscale, categoria) e «Recapiti»
 *   (telefono ed email); sotto, «Altri dati», chiuso, con la sede, gli altri recapiti, il rappresentante, i dati societari, la residenza fiscale
 *   con il regime forfetario e le note. A destra «Pagamenti» (l'IBAN e la frase «Si paga con … a … giorni», con «Cambia» che apre la modalità e la
 *   scadenza) e «Ritenuta» (l'interruttore apre i suoi campi). Al telefono «Altri dati» viene per ultimo.
 * - Tutti i campi restano nel modulo (`v-show`): chiusi, si nascondono e basta. Un errore in un campo chiuso apre il suo riquadro prima di scorrere
 *   al primo errore (`apriDoveSbagliato`).
 * - I campi, le regole e il corpo del salvataggio sono quelli di prima: cambia il disegno, non che cosa si manda.
 *
 * ⚠️ Il flash qui non si disegna: `FornitoreController::store()` rimanda sempre all'elenco, anche nel `catch`.
 */
import { computed, nextTick, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { BookOpen, Check, ChevronDown, ChevronLeft, LoaderCircle, X } from 'lucide-vue-next';
import CercaAteco from '@/components/ateco/CercaAteco.vue';
import AvvisoNonSalvato from '@/components/AvvisoNonSalvato.vue';
import CampoGiorno from '@/components/CampoGiorno.vue';
import CercaComune from '@/components/comuni/CercaComune.vue';
import GuidaFornitoriStudio from '@/components/fornitori/GuidaFornitoriStudio.vue';
import NuovaCategoriaFornitore from '@/components/fornitori/NuovaCategoriaFornitore.vue';
import InputError from '@/components/InputError.vue';
import MenuFiltroSelect, { type OpzioneFiltroSelect } from '@/components/MenuFiltroSelect.vue';
import MoneyInput from '@/components/MoneyInput.vue';
import { Input } from '@/components/ui/input';
import { NumberField, NumberFieldContent, NumberFieldDecrement, NumberFieldIncrement, NumberFieldInput } from '@/components/ui/number-field';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { usePermission } from '@/composables/permissions';
import { usePuliziaErrori } from '@/composables/usePuliziaErrori';
import { Permission } from '@/enums/Permission';
import AppLayout from '@/layouts/AppLayout.vue';
import { scorriAlPrimoErrore } from '@/lib/scorrimentoAlPrimoErrore';
import type { BreadcrumbItem } from '@/types';
import type { Anagrafica } from '@/types/anagrafiche';
import type { Categoria } from '@/types/categorie';
import SuggerimentoDellaI from '@/components/assemblee/convocazione/SuggerimentoDellaI.vue';

type RegimeOption = { value: string; label: string };
type RuoloOption = { id: string; label: string };

const props = defineProps<{
    anagrafiche: Anagrafica[];
    ruoliRappresentante: RuoloOption[];
    categorie: Categoria[];
    tipiRitenuta: RegimeOption[];
    natureRecipiente: RegimeOption[];
}>();

const regimiProvvigioni = ['provvigioni_base_50', 'provvigioni_base_20'];

const { generateRoute, hasPermission } = usePermission();

// L'elenco chiede «Visualizza anagrafiche», questo modulo «Crea anagrafiche» (`FornitorePolicy`, Coda 402): un ruolo su
// misura può avere il modulo senza l'elenco. «Fornitori» e «Annulla» portano all'elenco solo a chi lo può consultare.
const consultaElenco = computed(() => hasPermission([Permission.VIEW_ANAGRAFICHE]));
const ritorno = computed(() => route(generateRoute(consultaElenco.value ? 'fornitori.index' : 'dashboard')));
const testoRitorno = computed(() => (consultaElenco.value ? 'Fornitori' : 'Dashboard'));

const breadcrumbs: BreadcrumbItem[] = [];
const guidaAperta = ref(false);

/** Le risorse arrivano come elenco o, in qualche risposta, dentro `data`. */
function comeElenco<T>(valore: T[] | { data?: T[] } | null | undefined): T[] {
    if (Array.isArray(valore)) return valore;
    return valore?.data ?? [];
}

const opzioniCategorie = computed<OpzioneFiltroSelect[]>(() =>
    comeElenco<Categoria>(props.categorie).map((c) => ({ value: String(c.id), label: c.name })),
);
const opzioniRappresentanti = computed<OpzioneFiltroSelect[]>(() =>
    comeElenco<Anagrafica>(props.anagrafiche).map((a) => ({ value: String(a.id), label: a.nome })),
);
const opzioniRuoli = computed<OpzioneFiltroSelect[]>(() => props.ruoliRappresentante.map((r) => ({ value: r.id, label: r.label })));
const opzioniModalita: OpzioneFiltroSelect[] = [
    { value: 'bonifico', label: 'Bonifico bancario' },
    { value: 'mav', label: 'MAV' },
    { value: 'ri.ba', label: 'Ri.Ba.' },
    { value: 'contanti', label: 'Contanti' },
];
const opzioniRegimi = computed<OpzioneFiltroSelect[]>(() => props.tipiRitenuta.map((r) => ({ value: r.value, label: r.label })));
const opzioniNature = computed<OpzioneFiltroSelect[]>(() => props.natureRecipiente.map((n) => ({ value: n.value, label: n.label })));

const form = useForm({
    ragione_sociale: '',
    codice_fiscale: '',
    partita_iva: '',
    nazione: 'Italia',
    indirizzo: '',
    comune: '',
    provincia: '',
    cap: '',
    iscrizione_cciaa: '',
    data_iscrizione_cciaa: '',
    capitale_sociale: '',
    categoria_id: '' as string | number,
    codice_ateco: '',
    certificazione_iso: false,
    numero_iscrizione_ordine: '',
    note: '',
    telefono: '',
    cellulare: '',
    fax: '',
    email: '',
    pec: '',
    sito_web: '',
    anagrafica_id: '' as string | number,
    ruolo: '',
    soggetto_ritenuta: false,
    perc_ritenuta: '',
    perc_imponibile_ritenuta: '100',
    codice_tributo: '',
    giorni_scadenza: 30 as number | null,
    modalita_pagamento_default: 'bonifico',
    iban_principale: '',

    // --- Regime fiscale ritenuta (v1.10, Fase 1) ---
    tipo_ritenuta: '',
    natura_percipiente: '',
    residente_fiscale: true,
    regime_forfetario: false,
    forfetario_dichiarato_il: '',
    forfetario_riferimento: '',
    provvigioni_base_ridotta: false,
    provvigioni_dichiarazione_il: '',
});

const moneyOptions = ref({
    prefix: '',
    suffix: '',
    thousands: '.',
    decimal: ',',
    precision: 2,
    disableNegative: false,
    allowBlank: false,
    masked: true,
});

/**
 * Il codice scelto dall'elenco ISTAT riempie il campo con il **solo codice**, non con il titolo: «43.22.01 impianti
 * idraulici» incollato dentro un campo che accetta solo il codice è l'errore da cui è nata la beta.7.
 */
const atecoScelto = (c: { codice: string }) => {
    form.codice_ateco = c.codice;
};

/**
 * Il Comune scelto dall'elenco ISTAT riempie il nome e la sigla della provincia. Il CAP no: un comune può averne decine,
 * e la tabella `comuni` non ha quella colonna. Il campo resta scrivibile: i comuni si fondono e cambiano nome.
 */
const comuneScelto = (c: { nome: string; sigla: string }) => {
    form.comune = c.nome;
    form.provincia = c.sigla;
};

// La riga rossa sparisce appena il campo viene corretto, invece di restare finché non si salva di nuovo.
usePuliziaErrori(form);

const submit = () => {
    form.post(route(generateRoute('fornitori.store')), {
        preserveScroll: 'errors',
        onSuccess: () => {
            form.reset();
        },
        onError: (errors) => {
            apriDoveSbagliato(errors);
            scorriAlPrimoErrore(errors);
        },
    });
};

/** «Altri dati» e i campi della modalità e della scadenza: chiusi all'inizio. «Cambia» li apre e restano aperti. */
const altriAperti = ref(false);
const cambiaAperto = ref(false);
function apriCambia(): void {
    cambiaAperto.value = true;
    // Chi ha premuto «Cambia» con la tastiera continua dalla modalità.
    nextTick(() => document.querySelector<HTMLElement>('#modalita_pagamento_default')?.focus?.());
}

/** I campi che stanno in «Altri dati» e quelli che apre «Cambia»: un errore lì apre il riquadro, così il primo errore si vede. */
const CAMPI_DI_ALTRI_DATI = [
    'indirizzo', 'cap', 'comune', 'provincia', 'nazione', 'cellulare', 'pec', 'fax', 'sito_web', 'anagrafica_id', 'ruolo', 'iscrizione_cciaa',
    'data_iscrizione_cciaa', 'capitale_sociale', 'codice_ateco', 'certificazione_iso', 'numero_iscrizione_ordine', 'residente_fiscale',
    'regime_forfetario', 'forfetario_dichiarato_il', 'forfetario_riferimento', 'note',
];
const CAMPI_DI_CAMBIA = ['modalita_pagamento_default', 'giorni_scadenza'];
function apriDoveSbagliato(errori: Record<string, string | undefined>): void {
    const sbagliati = Object.keys(errori).filter((chiave) => errori[chiave]);
    if (sbagliati.some((chiave) => CAMPI_DI_ALTRI_DATI.includes(chiave))) altriAperti.value = true;
    if (sbagliati.some((chiave) => CAMPI_DI_CAMBIA.includes(chiave))) cambiaAperto.value = true;
}

/** La frase dei pagamenti segue i valori scelti: «Si paga con bonifico bancario a 30 giorni dalla fattura.» */
const MODALITA_NELLA_FRASE: Record<string, string> = { bonifico: 'bonifico bancario', mav: 'MAV', 'ri.ba': 'Ri.Ba.', contanti: 'contanti' };
const modalitaNellaFrase = computed(() => MODALITA_NELLA_FRASE[form.modalita_pagamento_default] ?? form.modalita_pagamento_default);
const giorniNellaFrase = computed<string | null>(() => {
    const giorni = form.giorni_scadenza as number | string | null;
    if (giorni === null || giorni === '') return null;
    const n = Number(giorni);
    if (!Number.isFinite(n)) return null;
    if (n === 0) return 'alla data';

    return n === 1 ? '1 giorno' : `${n} giorni`;
});

/**
 * «Nuova» accanto alla categoria ne ha appena creata una: qui la si sceglie. Si cerca per nome, non per id: la richiesta
 * del componente ricarica solo `categorie`, l'id non torna indietro e il nome è unico a database.
 */
function categoriaCreata(nome: string) {
    const creata = comeElenco<Categoria>(props.categorie).find((c) => c.name === nome);
    if (creata) {
        form.categoria_id = creata.id;
    }
}

function scegli<K extends 'categoria_id' | 'anagrafica_id'>(campo: K, valore: string | null): void {
    form[campo] = valore ? Number(valore) : '';
    form.clearErrors(campo);
}

const classeCampo = 'h-9 rounded-lg border-border bg-card shadow-none';
const classeErrore = 'border-red-500 dark:border-red-400';
</script>

<template>
    <Head :title="trans('fornitori.header.new_fornitore_title')" />

    <AppLayout :breadcrumbs="breadcrumbs" sfondo="grigio">
        <div class="min-h-full">
            <!-- `novalidate`: l'email e la PEC le controlla il server. Con «Altri dati» chiuso il browser non potrebbe mostrare il suo avviso su una PEC
                 nascosta e fermerebbe il salvataggio senza dire niente; l'errore del server invece apre il riquadro e porta al campo. -->
            <form novalidate class="mx-auto w-full max-w-7xl space-y-5 px-4 pt-4 pb-24 sm:px-6 md:pt-6 md:pb-0" @submit.prevent="submit">
                <!-- Barra superiore (decisione 924: ‹ Fornitori a sinistra, Guida a destra; Salva e Annulla solo in basso) -->
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex min-w-0 items-center gap-2 text-xs text-muted-foreground">
                        <h1 class="sr-only">{{ trans('fornitori.header.new_fornitore_title') }}</h1>
                        <Link
                            :href="ritorno"
                            data-azione="torna-elenco"
                            class="inline-flex h-[30px] shrink-0 items-center gap-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-2.5 text-xs font-semibold text-foreground shadow-2xs transition-colors hover:bg-muted/70"
                        >
                            <ChevronLeft class="size-3.5 shrink-0" aria-hidden="true" />
                            <span>{{ testoRitorno }}</span>
                        </Link>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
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

                <!-- La forma A della decisione 1461 (1): a sinistra «Dati principali» e «Recapiti», sotto «Altri dati», chiuso; a destra «Pagamenti» e
                     «Ritenuta». Al telefono, nell'ordine: «Altri dati» per ultimo, dopo «Ritenuta». Tutti i campi restano nel modulo: chiusi, si nascondono soltanto. -->
                <div class="grid grid-cols-1 items-start gap-4 lg:grid-cols-[minmax(0,1fr)_410px] lg:grid-rows-[auto_1fr] lg:gap-x-5">
                    <!-- A sinistra, in alto -->
                    <div class="min-w-0 space-y-4 lg:col-start-1 lg:row-start-1">
                        <!-- Dati principali -->
                        <section class="rounded-xl border border-border bg-card shadow-2xs">
                            <div class="flex items-center justify-between gap-2 border-b border-border/70 px-4 py-3 md:px-5">
                                <h2 class="text-sm font-semibold text-foreground">Dati principali</h2>
                                <span class="text-xs text-muted-foreground">Campi obbligatori *</span>
                            </div>
                            <div class="space-y-4 p-4 md:p-5">
                                <div class="space-y-1.5">
                                    <Label for="ragione_sociale" class="text-xs font-semibold text-foreground">
                                        Ragione sociale
                                        <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                                    </Label>
                                    <Input
                                        id="ragione_sociale"
                                        v-model="form.ragione_sociale"
                                        placeholder="Es. Idraulica Rossi s.r.l."
                                        :class="[classeCampo, form.errors.ragione_sociale ? classeErrore : '']"
                                    />
                                    <InputError data-errore="ragione_sociale" :message="form.errors.ragione_sociale" />
                                </div>

                                <div class="grid grid-cols-1 gap-x-3.5 gap-y-2.5 sm:grid-cols-2">
                                    <div class="space-y-1.5">
                                        <Label for="partita_iva" class="text-xs font-semibold text-foreground">Partita IVA</Label>
                                        <Input
                                            id="partita_iva"
                                            v-model="form.partita_iva"
                                            placeholder="11 cifre"
                                            :class="[classeCampo, 'tabular-nums', form.errors.partita_iva ? classeErrore : '']"
                                        />
                                        <InputError data-errore="partita_iva" :message="form.errors.partita_iva" />
                                    </div>
                                    <div class="space-y-1.5">
                                        <Label for="codice_fiscale" class="text-xs font-semibold text-foreground">Codice fiscale</Label>
                                        <Input
                                            id="codice_fiscale"
                                            v-model="form.codice_fiscale"
                                            placeholder="Della ditta o della persona"
                                            :class="[classeCampo, 'tabular-nums', form.errors.codice_fiscale ? classeErrore : '']"
                                        />
                                        <InputError data-errore="codice_fiscale" :message="form.errors.codice_fiscale" />
                                    </div>
                                </div>

                                <!-- La categoria che manca ci si accorge che manca qui, con mezzo modulo scritto: «Nuova» la crea al volo. -->
                                <div class="space-y-1.5">
                                    <Label for="categoria_id" class="text-xs font-semibold text-foreground">Categoria</Label>
                                    <div class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-2">
                                        <MenuFiltroSelect
                                            id="categoria_id"
                                            :model-value="form.categoria_id ? String(form.categoria_id) : null"
                                            :options="opzioniCategorie"
                                            placeholder="Scegli una categoria"
                                            placeholder-ricerca="Cerca categoria…"
                                            altezza-media
                                            :errore="!!form.errors.categoria_id"
                                            @update:model-value="(v: string | null) => scegli('categoria_id', v)"
                                        />
                                        <NuovaCategoriaFornitore @creata="categoriaCreata" />
                                    </div>
                                    <InputError data-errore="categoria_id" :message="form.errors.categoria_id" />
                                </div>
                            </div>
                        </section>

                        <!-- Recapiti: il telefono e l'email; gli altri recapiti sono in «Altri dati» -->
                        <section class="rounded-xl border border-border bg-card shadow-2xs">
                            <div class="flex items-center justify-between gap-2 border-b border-border/70 px-4 py-3 md:px-5">
                                <h2 class="text-sm font-semibold text-foreground">Recapiti</h2>
                                <span class="text-xs text-muted-foreground">Per contattarlo</span>
                            </div>
                            <div class="p-4 md:p-5">
                                <div class="grid grid-cols-1 gap-x-3.5 gap-y-2.5 sm:grid-cols-2">
                                    <div class="space-y-1.5">
                                        <Label for="telefono" class="text-xs font-semibold text-foreground">Telefono</Label>
                                        <Input id="telefono" v-model="form.telefono" :class="[classeCampo, 'tabular-nums', form.errors.telefono ? classeErrore : '']" />
                                        <InputError data-errore="telefono" :message="form.errors.telefono" />
                                    </div>
                                    <div class="space-y-1.5">
                                        <Label for="email" class="text-xs font-semibold text-foreground">Email</Label>
                                        <Input id="email" v-model="form.email" type="email" placeholder="nome@ditta.it" :class="[classeCampo, form.errors.email ? classeErrore : '']" />
                                        <InputError data-errore="email" :message="form.errors.email" />
                                    </div>
                                </div>
                            </div>
                        </section>
                    </div>

                    <!-- A destra -->
                    <div class="min-w-0 space-y-4 lg:col-start-2 lg:row-start-1 lg:row-span-2">
                        <!-- Pagamenti -->
                        <section class="rounded-xl border border-border bg-card shadow-2xs">
                            <div class="flex items-center justify-between gap-2 border-b border-border/70 px-4 py-3 md:px-5">
                                <h2 class="text-sm font-semibold text-foreground">Pagamenti</h2>
                                <span class="text-xs text-muted-foreground">Per le fatture</span>
                            </div>
                            <div class="space-y-4 p-4 md:p-5">
                                <div class="space-y-1.5">
                                    <div class="flex min-h-[20px] items-center gap-1.5">
                                        <Label for="iban_principale" class="text-xs font-semibold text-foreground">IBAN principale</Label>
                                        <SuggerimentoDellaI testo="Si propone da solo nei pagamenti con bonifico." />
                                    </div>
                                    <Input
                                        id="iban_principale"
                                        v-model="form.iban_principale"
                                        maxlength="27"
                                        placeholder="IT00 0000 0000 0000 0000 0000 000"
                                        :class="[classeCampo, 'uppercase tabular-nums placeholder:normal-case', form.errors.iban_principale ? classeErrore : '']"
                                    />
                                    <InputError data-errore="iban_principale" :message="form.errors.iban_principale" />
                                </div>
                                <!-- La modalità e la scadenza in una frase; «Cambia» apre i due campi, che poi restano aperti, e la frase li segue. -->
                                <div data-riga-pagamento class="flex items-center justify-between gap-3 rounded-lg bg-muted/50 px-3 py-2.5">
                                    <p class="text-xs text-foreground" aria-live="polite">
                                        Si paga con <span class="font-semibold">{{ modalitaNellaFrase }}</span><template v-if="giorniNellaFrase === 'alla data'">
                                        alla data della fattura.</template><template v-else-if="giorniNellaFrase"> a <span class="font-semibold">{{ giorniNellaFrase }}</span>
                                        dalla fattura.</template><template v-else>; la scadenza è da scrivere.</template>
                                    </p>
                                    <button
                                        v-if="!cambiaAperto"
                                        type="button"
                                        data-azione="cambia-pagamento"
                                        aria-controls="campi-pagamento"
                                        :aria-expanded="cambiaAperto"
                                        class="inline-flex h-[30px] shrink-0 cursor-pointer items-center rounded-lg border border-neutral-300 bg-card px-2.5 text-xs font-semibold text-foreground shadow-2xs transition-colors hover:bg-muted/70 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700"
                                        @click="apriCambia"
                                    >
                                        Cambia
                                    </button>
                                </div>
                                <div v-show="cambiaAperto" id="campi-pagamento" data-campi-pagamento class="grid grid-cols-1 gap-x-3.5 gap-y-2.5 sm:grid-cols-2">
                                    <div class="space-y-1.5">
                                        <!-- La riga del nome alta 20 pixel come quella di «Scadenza», che ha la «i»: i due campi stanno alla stessa altezza. -->
                                        <div class="flex min-h-[20px] items-center">
                                            <Label for="modalita_pagamento_default" class="text-xs font-semibold text-foreground">Modalità di pagamento</Label>
                                        </div>
                                        <MenuFiltroSelect
                                            id="modalita_pagamento_default"
                                            :model-value="form.modalita_pagamento_default || null"
                                            :options="opzioniModalita"
                                            placeholder="Scegli"
                                            :searchable="false"
                                            :clearable="false"
                                            altezza-media
                                            :errore="!!form.errors.modalita_pagamento_default"
                                            @update:model-value="(v: string | null) => { form.modalita_pagamento_default = v ?? 'bonifico'; form.clearErrors('modalita_pagamento_default'); }"
                                        />
                                        <InputError data-errore="modalita_pagamento_default" :message="form.errors.modalita_pagamento_default" />
                                    </div>
                                    <div class="space-y-1.5">
                                        <div class="flex min-h-[20px] items-center gap-1.5">
                                            <Label for="giorni_scadenza" class="text-xs font-semibold text-foreground">Scadenza</Label>
                                            <SuggerimentoDellaI testo="Giorni dalla data della fattura. Con 30: fattura del 01/03 → scadenza il 31/03." />
                                        </div>
                                        <NumberField id="giorni_scadenza" v-model="form.giorni_scadenza" :min="0" :step="1" interi @update:model-value="form.clearErrors('giorni_scadenza')">
                                            <NumberFieldContent :class="form.errors.giorni_scadenza ? classeErrore : ''">
                                                <NumberFieldDecrement />
                                                <NumberFieldInput unita="giorni" />
                                                <NumberFieldIncrement />
                                            </NumberFieldContent>
                                        </NumberField>
                                        <InputError data-errore="giorni_scadenza" :message="form.errors.giorni_scadenza" />
                                    </div>
                                </div>
                            </div>
                        </section>

                        <!-- Ritenuta: l'interruttore apre i suoi campi, come prima -->
                        <section class="rounded-xl border border-border bg-card shadow-2xs">
                            <div class="flex items-center justify-between gap-2 border-b border-border/70 px-4 py-3 md:px-5">
                                <h2 class="text-sm font-semibold text-foreground">Ritenuta</h2>
                                <span class="text-xs text-muted-foreground">Per ritenute e F24</span>
                            </div>
                            <div class="px-4 md:px-5">
                                <div>
                                    <div class="flex items-start justify-between gap-3 py-3.5">
                                        <label for="soggetto_ritenuta" class="cursor-pointer">
                                            <span class="block text-[13px] font-medium text-foreground">Soggetto a ritenuta d'acconto</span>
                                            <span class="mt-0.5 block text-xs leading-snug text-muted-foreground">
                                                Alla registrazione della fattura calcola il netto da pagare e la ritenuta, che va nello scadenzario e nell'F24.
                                            </span>
                                        </label>
                                        <Switch id="soggetto_ritenuta" v-model="form.soggetto_ritenuta" size="sm" class="mt-0.5" />
                                    </div>
                                    <div v-if="form.soggetto_ritenuta" data-blocco-ritenuta class="space-y-4 pb-3.5">
                                        <div
                                            v-if="form.regime_forfetario"
                                            class="rounded-lg border border-border/80 bg-muted/40 px-3 py-2.5 text-xs leading-relaxed text-muted-foreground"
                                        >
                                            <span class="font-semibold text-foreground">Con il regime forfetario la ritenuta non si applica.</span>
                                            Le scelte qui sotto restano salvate e valgono se il regime cambia.
                                        </div>

                                        <div class="space-y-1.5">
                                            <h4 class="text-xs font-semibold text-foreground">Ritenuta e delega F24</h4>
                                            <p class="rounded-lg border border-border/80 bg-muted/40 px-3 py-2.5 text-xs leading-relaxed text-muted-foreground">
                                                Questi parametri permettono al sistema di <strong>calcolare automaticamente la trattenuta</strong> in fase di registrazione fattura. Il software scorporerà in automatico il <em>netto da pagare</em> per il fornitore e alimenterà lo scadenzario delle ritenute, da cui prepara la <strong>delega F24</strong> per versarle.
                                            </p>
                                        </div>

                                        <div class="space-y-1.5">
                                            <Label for="tipo_ritenuta" class="text-xs font-semibold text-foreground">Regime di ritenuta</Label>
                                            <MenuFiltroSelect
                                                id="tipo_ritenuta"
                                                :model-value="form.tipo_ritenuta || null"
                                                :options="opzioniRegimi"
                                                placeholder="Scegli il regime"
                                                :searchable="false"
                                                altezza-media
                                                :errore="!!form.errors.tipo_ritenuta"
                                                @update:model-value="(v: string | null) => { form.tipo_ritenuta = v ?? ''; form.clearErrors('tipo_ritenuta'); }"
                                            />
                                            <InputError data-errore="tipo_ritenuta" :message="form.errors.tipo_ritenuta" />
                                        </div>

                                        <div class="space-y-1.5">
                                            <div class="flex min-h-[20px] items-center gap-1.5">
                                                <Label for="natura_percipiente" class="text-xs font-semibold text-foreground">Natura del percipiente</Label>
                                                <SuggerimentoDellaI testo="Decide il codice tributo dell'appalto: 1019 per IRPEF, 1020 per IRES." />
                                            </div>
                                            <MenuFiltroSelect
                                                id="natura_percipiente"
                                                :model-value="form.natura_percipiente || null"
                                                :options="opzioniNature"
                                                placeholder="IRPEF o IRES: decide il codice 1019 o 1020"
                                                :searchable="false"
                                                altezza-media
                                                :errore="!!form.errors.natura_percipiente"
                                                @update:model-value="(v: string | null) => { form.natura_percipiente = v ?? ''; form.clearErrors('natura_percipiente'); }"
                                            />
                                            <InputError data-errore="natura_percipiente" :message="form.errors.natura_percipiente" />
                                        </div>

                                        <div
                                            v-if="regimiProvvigioni.includes(form.tipo_ritenuta)"
                                            data-blocco-provvigioni
                                            class="rounded-lg border border-border/80 bg-muted/40 px-3"
                                        >
                                            <div class="flex items-start justify-between gap-3 py-3">
                                                <div>
                                                    <span class="block text-[13px] font-medium text-foreground">Dichiarazione del percipiente</span>
                                                    <Label for="provvigioni_base_ridotta" class="mt-0.5 block cursor-pointer text-xs leading-snug font-normal text-muted-foreground">
                                                        Il percipiente ha dichiarato di avvalersi in via continuativa dell'opera di dipendenti o di terzi.
                                                        È un'annotazione: la ritenuta la calcola il regime, e con la dichiarazione il regime è «Provvigioni — base ridotta al 20% con la dichiarazione del percipiente, 4,6%».
                                                    </Label>
                                                </div>
                                                <Switch id="provvigioni_base_ridotta" v-model="form.provvigioni_base_ridotta" size="sm" class="mt-0.5" />
                                            </div>
                                            <div class="space-y-1.5 pb-3">
                                                <Label for="provvigioni_dichiarazione_il" class="text-xs font-semibold text-foreground">Data della dichiarazione</Label>
                                                <CampoGiorno
                                                    id="provvigioni_dichiarazione_il"
                                                    class="h-9 text-sm"
                                                    svuotabile
                                                    :model-value="form.provvigioni_dichiarazione_il"
                                                    @update:model-value="(v: string) => { form.provvigioni_dichiarazione_il = v || ''; form.clearErrors('provvigioni_dichiarazione_il'); }"
                                                />
                                                <InputError data-errore="provvigioni_dichiarazione_il" :message="form.errors.provvigioni_dichiarazione_il" />
                                            </div>
                                        </div>

                                        <div class="space-y-2.5 border-t border-border/70 pt-4">
                                            <div class="flex items-center gap-1.5">
                                                <h3 class="text-xs font-semibold text-foreground">Valori a mano</h3>
                                                <span class="text-xs text-muted-foreground">facoltativi</span>
                                                <SuggerimentoDellaI testo="Con un regime scelto, aliquota e codice tributo si calcolano da soli. Si scrivono qui solo per un caso che il regime non copre." />
                                            </div>
                                            <div class="grid grid-cols-3 gap-x-3 gap-y-2.5">
                                                <div class="space-y-1.5">
                                                    <Label for="perc_ritenuta" class="text-xs font-semibold text-foreground">Ritenuta</Label>
                                                    <div class="relative">
                                                        <Input id="perc_ritenuta" v-model="form.perc_ritenuta" :class="[classeCampo, 'pr-7 tabular-nums', form.errors.perc_ritenuta ? classeErrore : '']" />
                                                        <span class="pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-xs text-muted-foreground" aria-hidden="true">%</span>
                                                    </div>
                                                </div>
                                                <div class="space-y-1.5">
                                                    <Label for="perc_imponibile_ritenuta" class="text-xs font-semibold text-foreground">Base</Label>
                                                    <div class="relative">
                                                        <Input
                                                            id="perc_imponibile_ritenuta"
                                                            v-model="form.perc_imponibile_ritenuta"
                                                            :class="[classeCampo, 'pr-7 tabular-nums', form.errors.perc_imponibile_ritenuta ? classeErrore : '']"
                                                        />
                                                        <span class="pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-xs text-muted-foreground" aria-hidden="true">%</span>
                                                    </div>
                                                </div>
                                                <div class="space-y-1.5">
                                                    <Label for="codice_tributo" class="text-xs font-semibold text-foreground">Tributo</Label>
                                                    <Input id="codice_tributo" v-model="form.codice_tributo" :class="[classeCampo, 'uppercase tabular-nums', form.errors.codice_tributo ? classeErrore : '']" />
                                                </div>
                                            </div>
                                            <InputError data-errore="perc_ritenuta" :message="form.errors.perc_ritenuta" />
                                            <InputError data-errore="perc_imponibile_ritenuta" :message="form.errors.perc_imponibile_ritenuta" />
                                            <InputError data-errore="codice_tributo" :message="form.errors.codice_tributo" />
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </section>
                    </div>

                    <!-- Altri dati: chiuso, sotto la colonna di sinistra; al telefono in fondo. Un errore in un campo chiuso lo apre (`apriDoveSbagliato`). -->
                    <section id="altri-dati" data-altri-dati class="min-w-0 rounded-xl border border-border bg-card shadow-2xs lg:col-start-1 lg:row-start-2">
                        <div class="flex items-center justify-between gap-2 px-4 py-3 md:px-5" :class="altriAperti ? 'border-b border-border/70' : ''">
                            <div class="min-w-0">
                                <h2 class="text-sm font-semibold text-foreground">Altri dati</h2>
                                <p class="mt-0.5 text-xs text-muted-foreground">Sede, cellulare e PEC, rappresentante, dati societari, residenza fiscale e regime forfetario, note</p>
                            </div>
                            <button
                                type="button"
                                data-azione="apri-altri-dati"
                                aria-controls="corpo-altri-dati"
                                :aria-expanded="altriAperti"
                                class="inline-flex h-[30px] shrink-0 cursor-pointer items-center gap-1.5 rounded-lg border border-neutral-300 bg-card px-2.5 text-xs font-semibold text-foreground shadow-2xs transition-colors hover:bg-muted/70 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700"
                                @click="altriAperti = !altriAperti"
                            >
                                <span>{{ altriAperti ? 'Chiudi' : 'Apri' }}</span>
                                <ChevronDown class="size-3.5 shrink-0 transition-transform" :class="altriAperti ? 'rotate-180' : ''" aria-hidden="true" />
                            </button>
                        </div>
                        <div v-show="altriAperti" id="corpo-altri-dati" class="space-y-5 p-4 md:p-5">
                            <div class="space-y-4" data-parte-altri="sede">
                                <h3 class="text-xs font-semibold text-muted-foreground">Sede</h3>
                                <div class="space-y-1.5">
                                    <Label for="indirizzo" class="text-xs font-semibold text-foreground">Indirizzo e civico</Label>
                                    <Input id="indirizzo" v-model="form.indirizzo" placeholder="Es. Via Roma 12" :class="[classeCampo, form.errors.indirizzo ? classeErrore : '']" />
                                    <InputError data-errore="indirizzo" :message="form.errors.indirizzo" />
                                </div>
                                <div class="grid grid-cols-1 gap-x-3.5 gap-y-2.5 sm:grid-cols-6">
                                    <div class="space-y-1.5 sm:col-span-2">
                                        <Label for="cap" class="text-xs font-semibold text-foreground">CAP</Label>
                                        <Input id="cap" v-model="form.cap" maxlength="5" :class="[classeCampo, 'tabular-nums', form.errors.cap ? classeErrore : '']" />
                                        <InputError data-errore="cap" :message="form.errors.cap" />
                                    </div>
                                    <div class="space-y-1.5 sm:col-span-3">
                                        <Label for="comune" class="text-xs font-semibold text-foreground">Comune</Label>
                                        <div class="flex items-center gap-2">
                                            <Input id="comune" v-model="form.comune" :class="[classeCampo, form.errors.comune ? classeErrore : '']" />
                                            <CercaComune @scelto="comuneScelto" />
                                        </div>
                                        <InputError data-errore="comune" :message="form.errors.comune" />
                                    </div>
                                    <div class="space-y-1.5 sm:col-span-1">
                                        <Label for="provincia" class="text-xs font-semibold text-foreground">Prov.</Label>
                                        <Input id="provincia" v-model="form.provincia" maxlength="2" :class="[classeCampo, 'uppercase', form.errors.provincia ? classeErrore : '']" />
                                        <InputError data-errore="provincia" :message="form.errors.provincia" />
                                    </div>
                                </div>
                            </div>
                            <div class="space-y-4" data-parte-altri="recapiti">
                                <h3 class="text-xs font-semibold text-muted-foreground">Altri recapiti</h3>
                                <div class="grid grid-cols-1 gap-x-3.5 gap-y-2.5 sm:grid-cols-2">
                                    <div class="space-y-1.5">
                                        <Label for="cellulare" class="text-xs font-semibold text-foreground">Cellulare</Label>
                                        <Input id="cellulare" v-model="form.cellulare" :class="[classeCampo, 'tabular-nums', form.errors.cellulare ? classeErrore : '']" />
                                        <InputError data-errore="cellulare" :message="form.errors.cellulare" />
                                    </div>
                                    <div class="space-y-1.5">
                                        <Label for="pec" class="text-xs font-semibold text-foreground">PEC</Label>
                                        <Input id="pec" v-model="form.pec" type="email" placeholder="nome@pec.ditta.it" :class="[classeCampo, form.errors.pec ? classeErrore : '']" />
                                        <InputError data-errore="pec" :message="form.errors.pec" />
                                    </div>
                                </div>
                                <div class="grid grid-cols-1 gap-x-3.5 gap-y-2.5 sm:grid-cols-2">
                                    <div class="space-y-1.5">
                                        <Label for="fax" class="text-xs font-semibold text-foreground">Fax</Label>
                                        <Input id="fax" v-model="form.fax" :class="[classeCampo, 'tabular-nums', form.errors.fax ? classeErrore : '']" />
                                        <InputError data-errore="fax" :message="form.errors.fax" />
                                    </div>
                                    <div class="space-y-1.5">
                                        <Label for="sito_web" class="text-xs font-semibold text-foreground">Sito internet</Label>
                                        <Input id="sito_web" v-model="form.sito_web" placeholder="https://" :class="[classeCampo, form.errors.sito_web ? classeErrore : '']" />
                                        <InputError data-errore="sito_web" :message="form.errors.sito_web" />
                                    </div>
                                </div>
                            </div>
                            <div class="space-y-4" data-parte-altri="rappresentante">
                                <h3 class="text-xs font-semibold text-muted-foreground">Rappresentante</h3>
                                <div class="grid grid-cols-1 gap-x-3.5 gap-y-2.5 sm:grid-cols-2">
                                    <div class="space-y-1.5">
                                        <div class="flex min-h-[20px] items-center gap-1.5">
                                            <Label for="anagrafica_id" class="text-xs font-semibold text-foreground">Rappresentante</Label>
                                            <SuggerimentoDellaI testo="Facoltativo. Un fornitore può avere più rappresentanti, ognuno col suo ruolo: qui se ne indica il primo, gli altri si aggiungono dalla scheda, linguetta «Rappresentanti»." />
                                        </div>
                                        <MenuFiltroSelect
                                            id="anagrafica_id"
                                            :model-value="form.anagrafica_id ? String(form.anagrafica_id) : null"
                                            :options="opzioniRappresentanti"
                                            placeholder="Scegli dalla rubrica"
                                            placeholder-ricerca="Cerca nella rubrica…"
                                            altezza-media
                                            :errore="!!form.errors.anagrafica_id"
                                            @update:model-value="(v: string | null) => scegli('anagrafica_id', v)"
                                        />
                                        <InputError data-errore="anagrafica_id" :message="form.errors.anagrafica_id" />
                                    </div>
                                    <div class="space-y-1.5">
                                        <div class="flex min-h-[20px] items-center gap-1.5">
                                            <Label for="ruolo" class="text-xs font-semibold text-foreground">Ruolo del rappresentante</Label>
                                            <SuggerimentoDellaI testo="Dice che cosa fa la persona per il fornitore: a chi chiedere un preventivo, a chi mandare un sollecito." />
                                        </div>
                                        <MenuFiltroSelect
                                            id="ruolo"
                                            :model-value="form.ruolo || null"
                                            :options="opzioniRuoli"
                                            placeholder="Scegli il ruolo"
                                            :searchable="false"
                                            altezza-media
                                            :errore="!!form.errors.ruolo"
                                            @update:model-value="(v: string | null) => { form.ruolo = v ?? ''; form.clearErrors('ruolo'); }"
                                        />
                                        <InputError data-errore="ruolo" :message="form.errors.ruolo" />
                                    </div>
                                </div>
                            </div>
                            <div class="space-y-4" data-parte-altri="societari">
                                <h3 class="text-xs font-semibold text-muted-foreground">Dati societari</h3>
                                <div class="grid grid-cols-1 gap-x-3.5 gap-y-2.5 sm:grid-cols-2">
                                    <div class="space-y-1.5">
                                        <Label for="iscrizione_cciaa" class="text-xs font-semibold text-foreground">Iscrizione CCIAA</Label>
                                        <Input id="iscrizione_cciaa" v-model="form.iscrizione_cciaa" :class="[classeCampo, form.errors.iscrizione_cciaa ? classeErrore : '']" />
                                        <InputError data-errore="iscrizione_cciaa" :message="form.errors.iscrizione_cciaa" />
                                    </div>
                                    <div class="space-y-1.5">
                                        <Label for="data_iscrizione_cciaa" class="text-xs font-semibold text-foreground">Data di iscrizione CCIAA</Label>
                                        <CampoGiorno
                                            id="data_iscrizione_cciaa"
                                            class="h-9 text-sm"
                                            svuotabile
                                            :model-value="form.data_iscrizione_cciaa"
                                            @update:model-value="(v: string) => { form.data_iscrizione_cciaa = v || ''; form.clearErrors('data_iscrizione_cciaa'); }"
                                        />
                                        <InputError data-errore="data_iscrizione_cciaa" :message="form.errors.data_iscrizione_cciaa" />
                                    </div>
                                </div>
                                <div class="grid grid-cols-1 gap-x-3.5 gap-y-2.5 sm:grid-cols-2">
                                    <div class="space-y-1.5">
                                        <Label for="capitale_sociale" class="text-xs font-semibold text-foreground">Capitale sociale</Label>
                                        <div class="relative">
                                            <span class="pointer-events-none absolute top-1/2 left-3 z-10 -translate-y-1/2 text-sm text-muted-foreground" aria-hidden="true">€</span>
                                            <MoneyInput
                                                id="capitale_sociale"
                                                v-model="form.capitale_sociale"
                                                :money-options="moneyOptions"
                                                :lazy="true"
                                                placeholder="0,00"
                                                :class="[classeCampo, 'pl-7 tabular-nums', form.errors.capitale_sociale ? classeErrore : '']"
                                            />
                                        </div>
                                        <InputError data-errore="capitale_sociale" :message="form.errors.capitale_sociale" />
                                    </div>
                                    <div class="space-y-1.5">
                                        <Label for="codice_ateco" class="text-xs font-semibold text-foreground">Codice ATECO</Label>
                                        <div class="flex items-center gap-2">
                                            <Input id="codice_ateco" v-model="form.codice_ateco" :class="[classeCampo, form.errors.codice_ateco ? classeErrore : '']" />
                                            <CercaAteco @scelto="atecoScelto" />
                                        </div>
                                        <InputError data-errore="codice_ateco" :message="form.errors.codice_ateco" />
                                    </div>
                                </div>
                                <div class="space-y-1.5">
                                    <Label for="numero_iscrizione_ordine" class="text-xs font-semibold text-foreground">Iscrizione ad albo o ordine</Label>
                                    <Input
                                        id="numero_iscrizione_ordine"
                                        v-model="form.numero_iscrizione_ordine"
                                        placeholder="Solo per i professionisti"
                                        :class="[classeCampo, form.errors.numero_iscrizione_ordine ? classeErrore : '']"
                                    />
                                    <InputError data-errore="numero_iscrizione_ordine" :message="form.errors.numero_iscrizione_ordine" />
                                </div>
                                <div class="border-t border-border/70">
                                    <div class="flex items-start justify-between gap-3 pt-3.5">
                                        <label for="certificazione_iso" class="cursor-pointer">
                                            <span class="block text-[13px] font-medium text-foreground">Certificazione ISO</span>
                                            <span class="mt-0.5 block text-xs leading-snug text-muted-foreground">Il fornitore ha una certificazione di qualità ISO.</span>
                                        </label>
                                        <Switch id="certificazione_iso" v-model="form.certificazione_iso" size="sm" class="mt-0.5" />
                                    </div>
                                </div>
                            </div>
                            <!-- Senza titoletto (decisione 1473): i due interruttori continuano la fila di «Certificazione ISO», con la riga sopra ognuno e
                                 nessuno spazio sotto l'ultimo, così fra un blocco e l'altro restano i 20 pixel di «Altri dati». -->
                            <div class="space-y-3.5" data-parte-altri="fisco">
                                <div class="border-t border-border/70">
                                    <div class="flex items-start justify-between gap-3 pt-3.5">
                                        <label for="residente_fiscale" class="cursor-pointer">
                                            <span class="block text-[13px] font-medium text-foreground">Residente in Italia</span>
                                            <span class="mt-0.5 block text-xs leading-snug text-muted-foreground">Fiscalmente residente in Italia.</span>
                                        </label>
                                        <Switch id="residente_fiscale" v-model="form.residente_fiscale" size="sm" class="mt-0.5" />
                                    </div>
                                </div>
                                <div class="border-t border-border/70">
                                    <div class="flex items-start justify-between gap-3 pt-3.5">
                                        <label for="regime_forfetario" class="cursor-pointer">
                                            <span class="block text-[13px] font-medium text-foreground">Regime forfetario</span>
                                            <span class="mt-0.5 block text-xs leading-snug text-muted-foreground">
                                                Per legge niente ritenuta d'acconto, qualunque cosa sia scelta sotto.
                                            </span>
                                        </label>
                                        <Switch id="regime_forfetario" v-model="form.regime_forfetario" size="sm" class="mt-0.5" />
                                    </div>
                                    <div v-if="form.regime_forfetario" data-blocco-forfetario class="grid grid-cols-1 gap-x-3.5 gap-y-2.5 pt-3.5 sm:grid-cols-2">
                                        <div class="space-y-1.5">
                                            <Label for="forfetario_dichiarato_il" class="text-xs font-semibold text-foreground">Data della dichiarazione</Label>
                                            <CampoGiorno
                                                id="forfetario_dichiarato_il"
                                                class="h-9 text-sm"
                                                svuotabile
                                                :model-value="form.forfetario_dichiarato_il"
                                                @update:model-value="(v: string) => { form.forfetario_dichiarato_il = v || ''; form.clearErrors('forfetario_dichiarato_il'); }"
                                            />
                                            <InputError data-errore="forfetario_dichiarato_il" :message="form.errors.forfetario_dichiarato_il" />
                                        </div>
                                        <div class="space-y-1.5">
                                            <Label for="forfetario_riferimento" class="text-xs font-semibold text-foreground">Riferimento del documento</Label>
                                            <Input
                                                id="forfetario_riferimento"
                                                v-model="form.forfetario_riferimento"
                                                placeholder="Es. dichiarazione agli atti"
                                                :class="[classeCampo, form.errors.forfetario_riferimento ? classeErrore : '']"
                                            />
                                            <InputError data-errore="forfetario_riferimento" :message="form.errors.forfetario_riferimento" />
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <!-- Senza il titoletto «Note», che ripeteva «Note interne» (decisione 1473). -->
                            <div data-parte-altri="note">
                                <div class="space-y-1.5">
                                    <Label for="note" class="text-xs font-semibold text-foreground">Note interne</Label>
                                    <Textarea
                                        id="note"
                                        v-model="form.note"
                                        rows="4"
                                        placeholder="Es. preferisce essere chiamato al mattino"
                                        :class="['min-h-[96px] rounded-lg border-border bg-card shadow-none', form.errors.note ? classeErrore : '']"
                                    />
                                    <InputError data-errore="note" :message="form.errors.note" />
                                </div>
                            </div>
                        </div>
                    </section>
                </div>

                <!-- Barra azioni in basso (desktop: Salva poi Annulla) -->
                <div class="sticky bottom-0 z-20 hidden items-center justify-end gap-2 border-t border-border bg-slate-50 py-3 md:flex dark:bg-zinc-950">
                    <AvvisoNonSalvato :visibile="form.hasErrors" class="mr-1" />
                    <button
                        type="submit"
                        :disabled="form.processing"
                        data-azione="salva-basso"
                        class="inline-flex h-[30px] cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-3 text-xs font-semibold text-white shadow-2xs transition-colors hover:bg-neutral-800 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
                    >
                        <LoaderCircle v-if="form.processing" class="size-3.5 shrink-0 animate-spin" aria-hidden="true" />
                        <Check v-else class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>Salva</span>
                    </button>
                    <Link
                        :href="ritorno"
                        data-azione="annulla-basso"
                        class="inline-flex h-[30px] items-center justify-center gap-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-3 text-xs font-semibold text-foreground shadow-2xs transition-colors hover:bg-muted/70"
                    >
                        <X class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>Annulla</span>
                    </Link>
                </div>

                <!-- Barra fissa al telefono (Salva poi Annulla) -->
                <div class="fixed inset-x-0 bottom-0 z-40 flex flex-wrap items-center gap-2 border-t border-border bg-card/95 px-4 pt-2.5 pb-[max(0.625rem,env(safe-area-inset-bottom))] backdrop-blur md:hidden">
                    <AvvisoNonSalvato :visibile="form.hasErrors" class="w-full" />
                    <button
                        type="submit"
                        :disabled="form.processing"
                        data-azione="salva-mobile"
                        class="inline-flex h-[34px] flex-[1.6] cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-3 text-xs font-semibold text-white transition-colors hover:bg-neutral-800 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
                    >
                        <LoaderCircle v-if="form.processing" class="size-3.5 shrink-0 animate-spin" aria-hidden="true" />
                        <Check v-else class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>Salva</span>
                    </button>
                    <Link
                        :href="ritorno"
                        class="inline-flex h-[34px] flex-1 items-center justify-center gap-1.5 rounded-lg border border-border bg-card px-3 text-xs font-semibold text-foreground transition-colors hover:bg-muted/70"
                    >
                        <X class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>Annulla</span>
                    </Link>
                </div>
            </form>
        </div>

        <GuidaFornitoriStudio :open="guidaAperta" variante="nuovo" @update:open="guidaAperta = $event" />
    </AppLayout>
</template>
