<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import { trans } from 'laravel-vue-i18n';
import { scorriAlPrimoErrore } from '@/lib/scorrimentoAlPrimoErrore';
import AvvisoNonSalvato from '@/components/AvvisoNonSalvato.vue';
import { AlertCircle, AlertTriangle, BookOpen, Check, ChevronLeft, Info, LoaderCircle, X } from 'lucide-vue-next';
import AllegatiCampoModuli from '@/components/allegati/AllegatiCampoModuli.vue';
import GuidaNuovaComunicazioneStudio from '@/components/comunicazioni/GuidaNuovaComunicazioneStudio.vue';
import EditorTestoSemplice from '@/components/EditorTestoSemplice.vue';
import InputError from '@/components/InputError.vue';
import MenuFiltroMultiSelect, { type OpzioneMultiSelect } from '@/components/MenuFiltroMultiSelect.vue';
import MenuFiltroSelect, { type OpzioneFiltroSelect } from '@/components/MenuFiltroSelect.vue';
import RigaDelPortaleSpento, { type StatoDelPortale } from '@/components/portale/RigaDelPortaleSpento.vue';
import SelettoreDataOra from '@/components/SelettoreDataOra.vue';
import { Switch } from '@/components/ui/switch';
import { usePermission } from '@/composables/permissions';
import { Permission } from '@/enums/Permission';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import type { Anagrafica } from '@/types/anagrafiche';
import type { Building } from '@/types/buildings';

interface ProgrammazioneProp {
    puo_programmare: boolean;
    fuso: string;
    pianificatore_attivo: boolean;
    adesso: string;
}

type ModalitaPubblicazione = 'published' | 'draft' | 'scheduled';

const props = defineProps<{
    condomini: Building[];
    anagrafiche: Anagrafica[];
    allegati_massimo?: number;
    // Coda 683 (1): il limite vero di un file e i formati, dal server.
    allegati_limite_file?: string;
    allegati_formati?: string[];
    commenti_moderati_di_serie?: boolean;
    // «Commenti in moderazione» la sceglie solo chi può approvare i commenti: per gli altri vale il di serie, e la casella non c'è.
    puo_scegliere_moderazione?: boolean;
    programmazione?: ProgrammazioneProp | null;
    // Il portale dei condòmini spento: la comunicazione si salva come bozza, senza programmazione né avvisi, e la riga dice perché (decisione 332).
    portale?: StatoDelPortale | null;
    // «Avviso anche in bacheca» dalla convocazione di un'assemblea / «Avvisa i condòmini» dal seguito di una delibera.
    precompilata?: {
        subject: string;
        description: string;
        condomini_ids: number[];
        assemblea_id?: number;
        cosa_da_fare_id?: number;
        priority?: string;
        manca_la_frase?: string | null;
        // «Scrivi una comunicazione» dall'elenco delle anagrafiche (decisione 943): le persone scelte, già fra i destinatari.
        anagrafiche?: number[];
    } | null;
    // Aperta da un'assemblea o da una cosa da fare (decisione 646): «Torna all'assemblea», che il server dice dove porta; «Salva» e «Annulla» riportano lì.
    ritorno?: { url: string; testo: string } | null;
}>();

const { generatePath, generateRoute, hasPermission } = usePermission();
const puoCaricareAllegati = computed(() => hasPermission([Permission.CREATE_ATTACHMENTS_COMUNICAZIONI]));
/** Col portale dei condòmini spento la comunicazione nasce bozza: niente «Pubblicata» né programmazione, e la riga dice perché. */
const portaleSpento = computed(() => props.portale?.acceso === false);
const puoProgrammare = computed(() => Boolean(props.programmazione?.puo_programmare) && !portaleSpento.value);
const breadcrumbs: BreadcrumbItem[] = [];
const guidaAperta = ref(false);
const anagraficheOptions = ref<Anagrafica[]>([]);

const form = useForm({
    subject: props.precompilata?.subject ?? '',
    description: props.precompilata?.description ?? '',
    priority: props.precompilata?.priority ?? 'media',
    stato: '',
    condomini_ids: (props.precompilata?.condomini_ids ?? []) as number[],
    assemblea_id: props.precompilata?.assemblea_id ?? null,
    cosa_da_fare_id: props.precompilata?.cosa_da_fare_id ?? null,
    can_comment: false as boolean,
    commenti_moderati: (props.commenti_moderati_di_serie ?? true) as boolean,
    chiedi_presa_visione: false as boolean,
    is_featured: false as boolean,
    is_published: !props.precompilata?.cosa_da_fare_id,
    data_programmata: null as string | null,
    anagrafiche: (props.precompilata?.anagrafiche ?? []) as number[],
    allegati: [] as File[],
});

const statoSelezionato = ref<ModalitaPubblicazione>(
    portaleSpento.value || props.precompilata?.cosa_da_fare_id ? 'draft' : 'published',
);
if (portaleSpento.value) {
    form.is_published = false;
}

const opzioniCondomini = computed<OpzioneMultiSelect[]>(() =>
    (props.condomini ?? []).map((c) => ({
        value: Number(c.id),
        label: c.nome,
    })),
);

const opzioniAnagrafiche = computed<OpzioneMultiSelect[]>(() =>
    anagraficheOptions.value.map((a) => ({
        value: Number(a.id),
        label: a.nome,
    })),
);

const opzioniPriorita = computed<OpzioneFiltroSelect[]>(() => [
    { value: 'urgente', label: 'Urgente', dot: 'bg-red-500' },
    { value: 'alta', label: 'Alta', dot: 'bg-orange-500' },
    { value: 'media', label: 'Media', dot: 'bg-sky-500' },
    { value: 'bassa', label: 'Bassa', dot: 'bg-slate-400 dark:bg-zinc-500' },
]);

const descrizionePubblicazione = computed(() => {
    if (statoSelezionato.value === 'scheduled') {
        return 'Verrà pubblicata automaticamente alla data e ora scelte.';
    }
    if (statoSelezionato.value === 'draft') {
        return 'Resta salvata come bozza visibile solo allo studio.';
    }

    return 'Subito visibile in bacheca e notificata ai destinatari.';
});

const erroreAllegati = computed(() => {
    const errs = form.errors as Record<string, string>;
    for (const [k, v] of Object.entries(errs)) {
        if (k === 'allegati' || k.startsWith('allegati.')) {
            return v;
        }
    }

    return undefined;
});

function scegliPubblicazione(nuovo: ModalitaPubblicazione): void {
    if ((nuovo === 'scheduled' && !puoProgrammare.value) || (nuovo !== 'draft' && portaleSpento.value)) {
        return;
    }

    statoSelezionato.value = nuovo;
    form.clearErrors('is_published');
    form.clearErrors('data_programmata');

    if (nuovo === 'scheduled') {
        form.is_published = false;
    } else {
        form.is_published = nuovo === 'published';
        form.data_programmata = null;
    }
}

function cambiaPriorita(valore: string | null): void {
    if (valore) {
        form.priority = valore;
        form.clearErrors('priority');
    }
}

function cambiaCondomini(valori: Array<string | number>): void {
    form.condomini_ids = valori.map((v) => Number(v));
    form.clearErrors('condomini_ids');
}

function cambiaAnagrafiche(valori: Array<string | number>): void {
    form.anagrafiche = valori.map((v) => Number(v));
    form.clearErrors('anagrafiche');
}

const fetchAnagrafiche = async (condominiIds: number[]): Promise<void> => {
    if (condominiIds.length === 0) {
        anagraficheOptions.value = [];
        form.anagrafiche = [];
        return;
    }

    try {
        const response = await axios.get(generatePath('fetch-anagrafiche'), {
            params: { condomini_ids: condominiIds },
        });

        const ricevute: Anagrafica[] = (response.data ?? []).map((item: { id: number; nome: string }) => ({
            id: item.id,
            nome: item.nome,
        }));
        anagraficheOptions.value = ricevute;
        const validi = new Set(ricevute.map((r) => Number(r.id)));
        form.anagrafiche = form.anagrafiche.filter((id) => validi.has(Number(id)));
    } catch (error) {
        console.error('Error fetching anagrafiche:', error);
    }
};

watch(
    () => form.condomini_ids,
    (ids) => {
        void fetchAnagrafiche(ids);
    },
);

onMounted(() => {
    if (form.condomini_ids.length > 0) {
        void fetchAnagrafiche(form.condomini_ids);
    }
});

const submit = () => {
    if (statoSelezionato.value === 'scheduled') {
        if (!form.data_programmata) {
            const messaggio = trans('comunicazioni.scheduling.date_required');
            form.setError('data_programmata', messaggio);
            scorriAlPrimoErrore({ data_programmata: messaggio });
            return;
        }
        form.clearErrors('data_programmata');
        form.is_published = false;
    } else {
        form.is_published = statoSelezionato.value === 'published';
        form.data_programmata = null;
    }

    form.post(route(generateRoute('comunicazioni.store')), {
        forceFormData: true,
        preserveScroll: true,
        invalidateCacheTags: ['comunicazioni-elenco'],
        onSuccess: () => {
            form.reset();
            statoSelezionato.value = portaleSpento.value ? 'draft' : 'published';
        },
        onError: (errors) => {
            scorriAlPrimoErrore(errors, { mappaCampi: { is_published: '#stato' } });
        },
    });
};
</script>

<template>
    <Head :title="trans('comunicazioni.header.new_communication_head')" />

    <AppLayout :breadcrumbs="breadcrumbs" sfondo="grigio">
        <div class="min-h-full">
            <form
                class="mx-auto w-full max-w-7xl space-y-5 px-4 pt-4 pb-24 sm:px-6 md:pt-6 md:pb-0"
                @submit.prevent="submit"
            >
                <!-- Barra superiore compatta -->
                <div class="flex items-center justify-between gap-3">
                    <div class="flex min-w-0 items-center gap-2 text-xs text-muted-foreground">
                        <h1 class="sr-only">Nuova comunicazione</h1>
                        <Link
                            :href="ritorno?.url ?? route(generateRoute('comunicazioni.index'))"
                            prefetch
                            data-azione="torna-elenco"
                            class="inline-flex h-[30px] shrink-0 items-center gap-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-2.5 text-xs font-semibold text-foreground shadow-2xs transition-colors hover:bg-muted/70"
                        >
                            <ChevronLeft class="size-3.5 shrink-0" aria-hidden="true" />
                            <span>{{ ritorno?.testo ?? 'Bacheca' }}</span>
                        </Link>
                    </div>

                    <div class="flex shrink-0 items-center gap-2">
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

                <!-- Banner contestuali (precompilazione da assemblea / delibera) -->
                <div v-if="precompilata?.cosa_da_fare_id || precompilata?.manca_la_frase" class="space-y-2.5">
                    <p
                        v-if="precompilata?.cosa_da_fare_id"
                        data-testid="dalla-delibera"
                        class="flex items-start gap-2.5 rounded-xl border border-sky-200 bg-sky-50 px-3.5 py-2.5 text-[13px] leading-relaxed text-sky-900 dark:border-sky-900 dark:bg-sky-950/40 dark:text-sky-200"
                    >
                        <Info class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                        <span>Preparata dal seguito della delibera: la rileggi e la pubblichi tu. Pubblicata, la cosa da fare è fatta.</span>
                    </p>
                    <p
                        v-if="precompilata?.manca_la_frase"
                        data-testid="manca-la-frase"
                        class="flex items-start gap-2.5 rounded-xl border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-[13px] leading-relaxed text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200"
                    >
                        <AlertTriangle class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                        <span>{{ precompilata.manca_la_frase }} La frase si scrive nel punto, nella scheda dell'assemblea.</span>
                    </p>
                </div>

                <!-- Griglia 2 colonne: scrittura e allegati a sinistra, destinatari e pubblicazione a destra -->
                <div class="grid grid-cols-1 items-start gap-5 md:grid-cols-[minmax(0,2fr)_minmax(0,340px)]">
                    <!-- COLONNA SINISTRA -->
                    <div class="min-w-0 space-y-4">
                        <!-- Card 1: Contenuto della comunicazione -->
                        <section class="rounded-xl border border-border bg-card shadow-2xs">
                            <div class="flex items-center justify-between gap-2 border-b border-border/70 px-4 py-3 md:px-5">
                                <h2 class="text-sm font-semibold text-foreground">Contenuto della comunicazione</h2>
                                <span class="text-xs text-muted-foreground">Campi obbligatori *</span>
                            </div>

                            <div class="space-y-4 p-4 md:p-5">
                                <div class="space-y-1.5">
                                    <label for="subject" class="inline-flex items-center gap-1 text-xs font-semibold text-foreground">
                                        <span>Oggetto</span>
                                        <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                                    </label>
                                    <input
                                        id="subject"
                                        v-model="form.subject"
                                        type="text"
                                        placeholder="Es. Sospensione dell'acqua per manutenzione dell'autoclave"
                                        class="h-9 w-full rounded-lg border bg-card px-3 text-sm text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
                                        :class="form.errors.subject ? 'border-red-500 dark:border-red-400' : 'border-border'"
                                        @input="form.clearErrors('subject')"
                                    />
                                    <InputError :message="form.errors.subject" />
                                </div>

                                <div class="space-y-1.5">
                                    <label for="description" class="inline-flex items-center gap-1 text-xs font-semibold text-foreground">
                                        <span>Testo della comunicazione</span>
                                        <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                                    </label>

                                    <EditorTestoSemplice
                                        id="description"
                                        v-model="form.description"
                                        etichetta="Testo della comunicazione"
                                        placeholder="Scrivi il testo della comunicazione per i condòmini (date, orari, indicazioni utili)…"
                                        :errore="Boolean(form.errors.description)"
                                        @update:model-value="form.clearErrors('description')"
                                    />
                                    <InputError :message="form.errors.description" />
                                </div>
                            </div>
                        </section>

                        <!-- Card 2: Allegati -->
                        <section v-if="puoCaricareAllegati" class="rounded-xl border border-border bg-card shadow-2xs">
                            <div class="flex items-center justify-between gap-2 border-b border-border/70 px-4 py-3 md:px-5">
                                <h2 class="text-sm font-semibold text-foreground">Allegati</h2>
                                <span class="text-xs text-muted-foreground tabular-nums">
                                    {{ form.allegati.length }}/{{ props.allegati_massimo ?? 5 }} file
                                </span>
                            </div>

                            <div class="p-4 md:p-5">
                                <AllegatiCampoModuli
                                    v-model="form.allegati"
                                    aspetto="zona"
                                    :massimo="props.allegati_massimo ?? 5"
                                    :rimasti="props.allegati_massimo ?? 5"
                                    :limite-file="props.allegati_limite_file"
                                    :formati="props.allegati_formati"
                                    :error="erroreAllegati"
                                />
                            </div>
                        </section>
                    </div>

                    <!-- COLONNA DESTRA -->
                    <div class="min-w-0 space-y-4">
                        <!-- Card A: Destinatari -->
                        <section class="rounded-xl border border-border bg-card shadow-2xs">
                            <div class="border-b border-border/70 px-4 py-3 md:px-5">
                                <h2 class="text-sm font-semibold text-foreground">Destinatari</h2>
                            </div>

                            <div class="space-y-4 p-4 md:p-5">
                                <div class="space-y-1.5">
                                    <label for="condomini_ids" class="inline-flex items-center gap-1 text-xs font-semibold text-foreground">
                                        <span>Condomini</span>
                                        <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                                    </label>
                                    <MenuFiltroMultiSelect
                                        id="condomini_ids"
                                        :model-value="form.condomini_ids"
                                        :options="opzioniCondomini"
                                        placeholder="Scegli uno o più condomini"
                                        placeholder-ricerca="Cerca condominio…"
                                        testo-vuoto="Nessun condominio trovato"
                                        etichetta-singolare="condominio selezionato"
                                        etichetta-plurale="condomini selezionati"
                                        :errore="Boolean(form.errors.condomini_ids)"
                                        @update:model-value="cambiaCondomini"
                                    />
                                    <InputError :message="form.errors.condomini_ids" />
                                </div>

                                <div class="space-y-1.5">
                                    <div class="flex items-center justify-between gap-2">
                                        <label for="anagrafiche" class="text-xs font-semibold text-foreground">
                                            Residenti specifici
                                        </label>
                                        <span class="text-xs text-muted-foreground">Facoltativo</span>
                                    </div>
                                    <MenuFiltroMultiSelect
                                        id="anagrafiche"
                                        :model-value="form.anagrafiche"
                                        :options="opzioniAnagrafiche"
                                        :disabled="form.condomini_ids.length === 0"
                                        :placeholder="
                                            form.condomini_ids.length === 0
                                                ? 'Scegli prima un condominio'
                                                : 'Scegli uno o più residenti'
                                        "
                                        placeholder-ricerca="Cerca tra i residenti…"
                                        testo-vuoto="Nessun residente trovato"
                                        etichetta-singolare="residente selezionato"
                                        etichetta-plurale="residenti selezionati"
                                        :errore="Boolean(form.errors.anagrafiche)"
                                        @update:model-value="cambiaAnagrafiche"
                                    />
                                    <p class="text-xs leading-relaxed text-muted-foreground">
                                        {{
                                            form.anagrafiche.length > 0
                                                ? 'La comunicazione sarà riservata allo studio e ai residenti selezionati.'
                                                : 'Se non scegli nessuno, la comunicazione sarà visibile a tutti i condòmini dei palazzi selezionati.'
                                        }}
                                    </p>
                                    <InputError :message="form.errors.anagrafiche" />
                                </div>
                            </div>
                        </section>

                        <!-- Card B: Pubblicazione e priorità -->
                        <section class="rounded-xl border border-border bg-card shadow-2xs">
                            <div class="border-b border-border/70 px-4 py-3 md:px-5">
                                <h2 class="text-sm font-semibold text-foreground">Pubblicazione e priorità</h2>
                            </div>

                            <div class="space-y-4 p-4 md:p-5">
                                <div class="space-y-1.5">
                                    <label for="priority" class="inline-flex items-center gap-1 text-xs font-semibold text-foreground">
                                        <span>Priorità</span>
                                        <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                                    </label>
                                    <MenuFiltroSelect
                                        id="priority"
                                        :model-value="form.priority || null"
                                        :options="opzioniPriorita"
                                        placeholder="Scegli la priorità"
                                        :searchable="false"
                                        :clearable="false"
                                        altezza-media
                                        :errore="Boolean(form.errors.priority)"
                                        @update:model-value="cambiaPriorita"
                                    />
                                    <InputError :message="form.errors.priority" />
                                </div>

                                <RigaDelPortaleSpento v-if="portaleSpento && props.portale" :portale="props.portale" />

                                <div v-if="!portaleSpento" id="stato" class="space-y-1.5">
                                    <span class="block text-xs font-semibold text-foreground">Pubblicazione</span>
                                    <div
                                        role="radiogroup"
                                        aria-label="Pubblicazione"
                                        class="flex items-center gap-1 rounded-lg border border-border bg-muted/40 p-1"
                                    >
                                        <button
                                            type="button"
                                            role="radio"
                                            data-pub="published"
                                            :aria-checked="statoSelezionato === 'published' ? 'true' : 'false'"
                                            class="inline-flex h-[30px] flex-auto cursor-pointer items-center justify-center gap-1.5 rounded-md border px-2 text-[11.5px] whitespace-nowrap transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-ring/50"
                                            :class="
                                                statoSelezionato === 'published'
                                                    ? 'border-border bg-card font-semibold text-foreground shadow-2xs'
                                                    : 'border-transparent font-medium text-muted-foreground hover:text-foreground'
                                            "
                                            @click="scegliPubblicazione('published')"
                                        >
                                            <span class="size-2 shrink-0 rounded-full bg-emerald-500" aria-hidden="true" />
                                            <span>{{ trans('comunicazioni.publication.published') }}</span>
                                        </button>

                                        <button
                                            type="button"
                                            role="radio"
                                            data-pub="draft"
                                            :aria-checked="statoSelezionato === 'draft' ? 'true' : 'false'"
                                            class="inline-flex h-[30px] flex-auto cursor-pointer items-center justify-center gap-1.5 rounded-md border px-2 text-[11.5px] whitespace-nowrap transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-ring/50"
                                            :class="
                                                statoSelezionato === 'draft'
                                                    ? 'border-border bg-card font-semibold text-foreground shadow-2xs'
                                                    : 'border-transparent font-medium text-muted-foreground hover:text-foreground'
                                            "
                                            @click="scegliPubblicazione('draft')"
                                        >
                                            <span class="size-2 shrink-0 rounded-full bg-slate-400 dark:bg-zinc-500" aria-hidden="true" />
                                            <span>{{ trans('comunicazioni.publication.draft') }}</span>
                                        </button>

                                        <button
                                            v-if="puoProgrammare"
                                            type="button"
                                            role="radio"
                                            data-pub="scheduled"
                                            :aria-checked="statoSelezionato === 'scheduled' ? 'true' : 'false'"
                                            class="inline-flex h-[30px] flex-auto cursor-pointer items-center justify-center gap-1.5 rounded-md border px-2 text-[11.5px] whitespace-nowrap transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-ring/50"
                                            :class="
                                                statoSelezionato === 'scheduled'
                                                    ? 'border-border bg-card font-semibold text-foreground shadow-2xs'
                                                    : 'border-transparent font-medium text-muted-foreground hover:text-foreground'
                                            "
                                            @click="scegliPubblicazione('scheduled')"
                                        >
                                            <span class="size-2 shrink-0 rounded-full bg-sky-500" aria-hidden="true" />
                                            <span>{{ trans('comunicazioni.publication.scheduled') }}</span>
                                        </button>
                                    </div>
                                    <p class="text-xs leading-relaxed text-muted-foreground">
                                        {{ descrizionePubblicazione }}
                                    </p>
                                    <InputError :message="form.errors.is_published" />
                                </div>

                                <div
                                    v-if="statoSelezionato === 'scheduled'"
                                    class="space-y-2.5 border-t border-border/70 pt-3.5"
                                >
                                    <div class="space-y-1.5">
                                        <label for="data_programmata" class="inline-flex items-center gap-1 text-xs font-semibold text-foreground">
                                            <span>{{ trans('comunicazioni.scheduling.field_label') }}</span>
                                            <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                                        </label>
                                        <SelettoreDataOra
                                            id="data_programmata"
                                            v-model="form.data_programmata"
                                            data-campo="data-programmata"
                                            :min="props.programmazione?.adesso"
                                            :errore="Boolean(form.errors.data_programmata)"
                                            @update:model-value="form.clearErrors('data_programmata')"
                                        />
                                        <InputError :message="form.errors.data_programmata" />
                                    </div>

                                    <!-- Decisione 504: la riga sotto la data c'è solo con un fuso diverso da quello italiano, e dice solo il fuso. -->
                                    <p
                                        v-if="props.programmazione?.fuso && props.programmazione.fuso !== 'Europe/Rome'"
                                        data-nota="fuso"
                                        class="text-xs text-muted-foreground"
                                    >
                                        {{ trans('comunicazioni.scheduling.timezone_hint', { timezone: props.programmazione?.fuso }) }}
                                    </p>

                                    <div
                                        v-if="props.programmazione && !props.programmazione.pianificatore_attivo"
                                        data-avviso="pianificatore-fermo"
                                        class="flex items-start gap-2 rounded-lg border border-border bg-card px-2.5 py-2 text-[11.5px] leading-relaxed text-muted-foreground"
                                    >
                                        <span
                                            class="mt-0.5 inline-flex size-[18px] shrink-0 items-center justify-center rounded-full border border-amber-200 bg-amber-50 text-amber-600 dark:border-amber-900/60 dark:bg-amber-950/40 dark:text-amber-400"
                                            aria-hidden="true"
                                        >
                                            <AlertCircle class="size-3" />
                                        </span>
                                        <span class="min-w-0">
                                            <strong class="block text-[11.5px] font-semibold text-foreground">Pianificatore non attivo</strong>
                                            {{ trans('comunicazioni.scheduling.scheduler_down') }}
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </section>

                        <!-- Card C: Interazione e opzioni -->
                        <section class="rounded-xl border border-border bg-card shadow-2xs">
                            <div class="border-b border-border/70 px-4 py-3 md:px-5">
                                <h2 class="text-sm font-semibold text-foreground">Interazione e opzioni</h2>
                            </div>

                            <div class="divide-y divide-border/60 p-4 md:p-5">
                                <div class="flex items-start justify-between gap-3 pb-3.5">
                                    <label for="chiedi_presa_visione" class="cursor-pointer">
                                        <span class="block text-[13px] font-medium text-foreground">
                                            {{ trans('comunicazioni.label.ask_acknowledgement') }}
                                        </span>
                                        <span class="mt-0.5 block text-xs leading-snug text-muted-foreground">
                                            Aggiunge il tasto «{{ trans('comunicazioni.readings.confirm_button') }}» nel portale. Non ha valore legale.
                                        </span>
                                    </label>
                                    <Switch
                                        id="chiedi_presa_visione"
                                        v-model="form.chiedi_presa_visione"
                                        size="sm"
                                        class="mt-0.5 shrink-0"
                                    />
                                </div>

                                <div class="flex items-start justify-between gap-3 py-3.5">
                                    <label for="is_featured" class="cursor-pointer">
                                        <span class="block text-[13px] font-medium text-foreground">In evidenza</span>
                                        <span class="mt-0.5 block text-xs leading-snug text-muted-foreground">
                                            La tiene in cima alla bacheca del portale e all'elenco dello studio.
                                        </span>
                                    </label>
                                    <Switch
                                        id="is_featured"
                                        v-model="form.is_featured"
                                        size="sm"
                                        class="mt-0.5 shrink-0"
                                    />
                                </div>

                                <div
                                    class="flex items-start justify-between gap-3"
                                    :class="props.puo_scegliere_moderazione !== false ? 'py-3.5' : 'pt-3.5'"
                                >
                                    <label for="can_comment" class="cursor-pointer">
                                        <span class="block text-[13px] font-medium text-foreground">Consenti commenti</span>
                                        <span class="mt-0.5 block text-xs leading-snug text-muted-foreground">
                                            Permette ai condòmini e allo studio di scrivere risposte sotto l'avviso.
                                        </span>
                                    </label>
                                    <Switch
                                        id="can_comment"
                                        v-model="form.can_comment"
                                        size="sm"
                                        class="mt-0.5 shrink-0"
                                    />
                                </div>

                                <div
                                    v-if="props.puo_scegliere_moderazione !== false"
                                    data-testid="scelta-moderazione"
                                    class="flex items-start justify-between gap-3 pt-3.5 transition-opacity"
                                    :class="!form.can_comment ? 'pointer-events-none opacity-50' : ''"
                                >
                                    <label for="commenti_moderati" class="cursor-pointer">
                                        <span class="block text-[13px] font-medium text-foreground">Commenti in moderazione</span>
                                        <span class="mt-0.5 block text-xs leading-snug text-muted-foreground">
                                            I nuovi commenti dei condòmini restano in attesa finché non li approvi.
                                        </span>
                                    </label>
                                    <Switch
                                        id="commenti_moderati"
                                        v-model="form.commenti_moderati"
                                        size="sm"
                                        :disabled="!form.can_comment"
                                        class="mt-0.5 shrink-0"
                                    />
                                </div>
                            </div>
                        </section>
                    </div>
                </div>

                <!-- Barra azioni in fondo (desktop, sticky) -->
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
                        <span>{{ trans('comunicazioni.actions.save_communication') }}</span>
                    </button>

                    <Link
                        :href="ritorno?.url ?? route(generateRoute('comunicazioni.index'))"
                        prefetch
                        data-testid="annulla"
                        class="inline-flex h-[30px] items-center justify-center gap-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-3 text-xs font-semibold text-foreground shadow-2xs transition-colors hover:bg-muted/70"
                    >
                        <X class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>{{ trans('comunicazioni.actions.cancel') }}</span>
                    </Link>
                </div>

                <!-- Barra fissa mobile -->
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
                        <span>{{ trans('comunicazioni.actions.save_communication') }}</span>
                    </button>

                    <Link
                        :href="ritorno?.url ?? route(generateRoute('comunicazioni.index'))"
                        prefetch
                        class="inline-flex h-[34px] flex-1 items-center justify-center gap-1.5 rounded-lg border border-border bg-card px-3 text-xs font-semibold text-foreground transition-colors hover:bg-muted/70"
                    >
                        <X class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>{{ trans('comunicazioni.actions.cancel') }}</span>
                    </Link>
                </div>
            </form>
        </div>

        <GuidaNuovaComunicazioneStudio :open="guidaAperta" @update:open="guidaAperta = $event" />
    </AppLayout>
</template>
