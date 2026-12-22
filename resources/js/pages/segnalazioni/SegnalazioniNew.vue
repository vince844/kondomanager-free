<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { scorriAlPrimoErrore } from '@/lib/scorrimentoAlPrimoErrore';
import AvvisoNonSalvato from '@/components/AvvisoNonSalvato.vue';
import { BookOpen, Check, ChevronLeft, LoaderCircle, X } from 'lucide-vue-next';
import AllegatiCampoModuli from '@/components/allegati/AllegatiCampoModuli.vue';
import EditorTestoSemplice from '@/components/EditorTestoSemplice.vue';
import InputError from '@/components/InputError.vue';
import MenuFiltroMultiSelect, { type OpzioneMultiSelect } from '@/components/MenuFiltroMultiSelect.vue';
import MenuFiltroSelect, { type OpzioneFiltroSelect } from '@/components/MenuFiltroSelect.vue';
import GuidaNuovaSegnalazioneStudio from '@/components/segnalazioni/GuidaNuovaSegnalazioneStudio.vue';
import { Switch } from '@/components/ui/switch';
import { usePermission } from '@/composables/permissions';
import { Permission } from '@/enums/Permission';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import type { Anagrafica } from '@/types/anagrafiche';
import type { Building } from '@/types/buildings';

const props = defineProps<{
    condomini: Building[];
    anagrafiche: Anagrafica[];
    allegati_massimo?: number;
    // Coda 683 (1): il limite vero di un file e i formati, dal server.
    allegati_limite_file?: string;
    allegati_formati?: string[];
    commenti_segnalazioni_moderati_di_serie?: boolean;
    // «Commenti in moderazione» solo per chi può moderare: per gli altri il server ignora il campo.
    puo_scegliere_moderazione?: boolean;
    assegnazione?: {
        puo_assegnare: boolean;
        io: number;
        assegnabili: { id: number; name: string }[];
    };
    /** Da «Azioni» della dashboard dello studio (decisione 1469): il condominio scelto in alto, già controllato dal server. */
    condominio_gia_scelto?: number | null;
    /** «Dove» (Coda 1179): le otto parti del palazzo con le parole dello studio, dal server. */
    dove_opzioni?: OpzioneFiltroSelect[];
}>();

const { generateRoute, hasPermission } = usePermission();
const puoCaricareAllegati = computed(() => hasPermission([Permission.CREATE_ATTACHMENTS_SEGNALAZIONI]));
const urlElenco = computed(() => route(generateRoute('segnalazioni.index')));
const breadcrumbs: BreadcrumbItem[] = [];
const guidaAperta = ref(false);

const form = useForm({
    subject: '',
    description: '',
    priority: 'media',
    stato: 'aperta',
    assigned_to: null as number | null,
    condominio_id: (props.condominio_gia_scelto ?? '') as string | number,
    dove: null as string | null,
    dove_altro: '',
    can_comment: true as boolean,
    commenti_moderati: Boolean(props.commenti_segnalazioni_moderati_di_serie),
    is_featured: false as boolean,
    is_published: true as boolean,
    anagrafiche: [] as Array<string | number>,
    allegati: [] as File[],
});

const opzioniCondomini = computed<OpzioneFiltroSelect[]>(() =>
    (props.condomini ?? []).map((c) => ({
        value: String(c.id),
        label: c.nome,
    })),
);

const opzioniAnagrafiche = computed<OpzioneMultiSelect[]>(() =>
    (props.anagrafiche ?? []).map((a) => ({
        value: a.id,
        label: a.nome,
    })),
);

const opzioniStato = computed<OpzioneFiltroSelect[]>(() => [
    { value: 'aperta', label: 'Aperta', dot: 'bg-emerald-500' },
    { value: 'in lavorazione', label: 'In lavorazione', dot: 'bg-amber-500' },
    { value: 'chiusa', label: 'Chiusa', dot: 'bg-slate-400 dark:bg-zinc-500' },
]);

const opzioniPriorita = computed<OpzioneFiltroSelect[]>(() => [
    { value: 'bassa', label: 'Bassa', dot: 'bg-emerald-500' },
    { value: 'media', label: 'Media', dot: 'bg-sky-500' },
    { value: 'alta', label: 'Alta', dot: 'bg-amber-500' },
    { value: 'urgente', label: 'Urgente', dot: 'bg-red-500' },
]);

const opzioniAssegnazione = computed<OpzioneFiltroSelect[]>(() =>
    (props.assegnazione?.assegnabili ?? []).map((item) => ({
        value: String(item.id),
        label: item.name,
    })),
);

const condominioValore = computed<string | null>(() =>
    form.condominio_id === '' || form.condominio_id === null || form.condominio_id === undefined
        ? null
        : String(form.condominio_id),
);

const assegnatoValore = computed<string | null>(() =>
    form.assigned_to === null || form.assigned_to === undefined ? null : String(form.assigned_to),
);

const mostraAssegnaAMe = computed(
    () =>
        Boolean(props.assegnazione?.puo_assegnare) &&
        props.assegnazione?.io !== undefined &&
        form.assigned_to !== props.assegnazione.io &&
        (props.assegnazione.assegnabili ?? []).some((item) => item.id === props.assegnazione?.io),
);

const erroreAllegati = computed(() => {
    const errs = form.errors as Record<string, string>;
    for (const [k, v] of Object.entries(errs)) {
        if (k === 'allegati' || k.startsWith('allegati.')) {
            return v;
        }
    }
    return undefined;
});

function cambiaDove(valore: string | null): void {
    form.dove = valore;
    if (valore !== 'altro') {
        form.dove_altro = '';
    }
    form.clearErrors('dove');
}

function cambiaCondominio(valore: string | null): void {
    form.condominio_id = valore ? Number(valore) : '';
    form.clearErrors('condominio_id');
}

function cambiaStato(valore: string | null): void {
    if (valore) {
        form.stato = valore;
        form.clearErrors('stato');
    }
}

function cambiaPriorita(valore: string | null): void {
    if (valore) {
        form.priority = valore;
        form.clearErrors('priority');
    }
}

function cambiaAssegnatario(valore: string | null): void {
    form.assigned_to = valore ? Number(valore) : null;
    form.clearErrors('assigned_to');
}

function assegnaAMe(): void {
    if (props.assegnazione?.io !== undefined) {
        form.assigned_to = props.assegnazione.io;
        form.clearErrors('assigned_to');
    }
}

const submit = () => {
    form.transform((data) => {
        const payload = { ...data };
        if (!props.assegnazione?.puo_assegnare || payload.assigned_to === null || payload.assigned_to === undefined) {
            delete payload.assigned_to;
        }
        return payload;
    }).post(route(generateRoute('segnalazioni.store')), {
        forceFormData: true,
        preserveScroll: true,
        invalidateCacheTags: ['segnalazioni-elenco'],
        onSuccess: () => {
            form.reset();
        },
        onError: (errors) => {
            scorriAlPrimoErrore(errors, { mappaCampi: { is_published: '#visibility' } });
        },
    });
};
</script>

<template>
    <Head :title="trans('segnalazioni.header.new_ticket_head')" />

    <AppLayout :breadcrumbs="breadcrumbs" sfondo="grigio">
        <div class="min-h-full">
            <form
                class="mx-auto w-full max-w-7xl space-y-5 px-4 pt-4 pb-24 sm:px-6 md:pt-6 md:pb-0"
                @submit.prevent="submit"
            >
                <!-- Barra superiore allineata a SegnalazioniView.vue -->
                <div class="flex items-center justify-between gap-3">
                    <div class="flex min-w-0 items-center gap-2 text-xs text-muted-foreground">
                        <h1 class="sr-only">Nuova segnalazione</h1>
                        <Link
                            :href="urlElenco"
                            prefetch
                            data-azione="torna-elenco"
                            class="inline-flex h-[30px] shrink-0 items-center gap-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-2.5 text-xs font-semibold text-foreground shadow-2xs transition-colors hover:bg-muted/70"
                        >
                            <ChevronLeft class="size-3.5 shrink-0" aria-hidden="true" />
                            <span>Segnalazioni</span>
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

                <!-- Griglia 2 colonne: scrittura e allegati a sinistra, gestione a destra -->
                <div class="grid grid-cols-1 items-start gap-5 md:grid-cols-[minmax(0,2fr)_minmax(0,340px)]">
                    <!-- COLONNA SINISTRA -->
                    <div class="min-w-0 space-y-4">
                        <!-- Card 1: Contenuto con editor del modulo Assemblee -->
                        <section class="rounded-xl border border-border bg-card shadow-2xs">
                            <div class="flex items-center justify-between gap-2 border-b border-border/70 px-4 py-3 md:px-5">
                                <h2 class="text-sm font-semibold text-foreground">Contenuto della segnalazione</h2>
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
                                        placeholder="Es. Infiltrazione dal soffitto nel corsello box scala B"
                                        class="h-9 w-full rounded-lg border bg-card px-3 text-sm text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
                                        :class="form.errors.subject ? 'border-red-500 dark:border-red-400' : 'border-border'"
                                        @input="form.clearErrors('subject')"
                                    />
                                    <InputError :message="form.errors.subject" />
                                </div>

                                <div class="space-y-1.5">
                                    <label for="description" class="inline-flex items-center gap-1 text-xs font-semibold text-foreground">
                                        <span>Descrizione</span>
                                        <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                                    </label>

                                    <EditorTestoSemplice
                                        id="description"
                                        v-model="form.description"
                                        etichetta="Descrizione della segnalazione"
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
                        <!-- Card A: Condominio e destinatari -->
                        <section class="rounded-xl border border-border bg-card shadow-2xs">
                            <div class="border-b border-border/70 px-4 py-3 md:px-5">
                                <h2 class="text-sm font-semibold text-foreground">Condominio e destinatari</h2>
                            </div>

                            <div class="space-y-4 p-4 md:p-5">
                                <div class="space-y-1.5">
                                    <label for="condominio_id" class="inline-flex items-center gap-1 text-xs font-semibold text-foreground">
                                        <span>Condominio</span>
                                        <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                                    </label>
                                    <MenuFiltroSelect
                                        id="condominio_id"
                                        :model-value="condominioValore"
                                        :options="opzioniCondomini"
                                        placeholder="Scegli un condominio"
                                        testo-vuoto="Nessun condominio trovato"
                                        searchable
                                        clearable
                                        altezza-media
                                        :errore="Boolean(form.errors.condominio_id)"
                                        @update:model-value="cambiaCondominio"
                                    />
                                    <InputError :message="form.errors.condominio_id" />
                                </div>

                                <div class="space-y-1.5">
                                    <div class="flex items-center justify-between gap-2">
                                        <label for="dove" class="text-xs font-semibold text-foreground">
                                            Dove
                                        </label>
                                        <span class="text-xs text-muted-foreground">Facoltativo</span>
                                    </div>
                                    <MenuFiltroSelect
                                        id="dove"
                                        :model-value="form.dove"
                                        :options="props.dove_opzioni ?? []"
                                        placeholder="Nessuna parte del palazzo"
                                        :searchable="false"
                                        clearable
                                        :errore="Boolean(form.errors.dove)"
                                        @update:model-value="cambiaDove"
                                    />
                                    <p class="text-xs leading-relaxed text-muted-foreground">
                                        La parte del palazzo dove si vede il problema. Nel portale la sceglie chi la manda.
                                    </p>
                                    <InputError :message="form.errors.dove" />

                                    <!-- Solo con «Altro» (decisione 1601): il posto a parole, facoltativo, al massimo 60 caratteri -->
                                    <div v-if="form.dove === 'altro'" data-dove-altro class="space-y-1.5 pt-1">
                                        <div class="flex items-center justify-between gap-2">
                                            <label for="dove_altro" class="text-xs font-semibold text-foreground">
                                                Dove, a parole
                                            </label>
                                            <span class="text-xs text-muted-foreground">Facoltativo</span>
                                        </div>
                                        <input
                                            id="dove_altro"
                                            v-model="form.dove_altro"
                                            type="text"
                                            maxlength="60"
                                            placeholder="Per esempio: locale caldaia"
                                            class="h-9 w-full rounded-lg border border-border bg-card px-2.5 text-[13px] text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
                                            @input="form.clearErrors('dove_altro')"
                                        />
                                        <InputError :message="form.errors.dove_altro" />
                                    </div>
                                </div>

                                <div class="space-y-1.5">
                                    <div class="flex items-center justify-between gap-2">
                                        <label for="anagrafiche" class="text-xs font-semibold text-foreground">
                                            Persone coinvolte
                                        </label>
                                        <span class="text-xs text-muted-foreground">Facoltativo</span>
                                    </div>
                                    <MenuFiltroMultiSelect
                                        id="anagrafiche"
                                        :model-value="form.anagrafiche"
                                        :options="opzioniAnagrafiche"
                                        placeholder="Scegli uno o più residenti"
                                        placeholder-ricerca="Cerca tra i residenti…"
                                        testo-vuoto="Nessun residente trovato"
                                        :errore="Boolean(form.errors.anagrafiche)"
                                        @update:model-value="
                                            (valori) => {
                                                form.anagrafiche = valori;
                                                form.clearErrors('anagrafiche');
                                            }
                                        "
                                    />
                                    <p class="text-xs leading-relaxed text-muted-foreground">
                                        {{
                                            form.anagrafiche.length > 0
                                                ? 'La segnalazione sarà riservata allo studio e alle persone selezionate.'
                                                : 'Se non scegli nessuno, la segnalazione sarà visibile a tutti i condòmini del palazzo.'
                                        }}
                                    </p>
                                    <InputError :message="form.errors.anagrafiche" />
                                </div>
                            </div>
                        </section>

                        <!-- Card B: Gestione operativa -->
                        <section class="rounded-xl border border-border bg-card shadow-2xs">
                            <div class="border-b border-border/70 px-4 py-3 md:px-5">
                                <h2 class="text-sm font-semibold text-foreground">Gestione operativa</h2>
                            </div>

                            <div class="grid grid-cols-1 gap-3.5 p-4 sm:grid-cols-2 md:p-5">
                                <div class="space-y-1.5 sm:col-span-1">
                                    <label for="stato" class="inline-flex items-center gap-1 text-xs font-semibold text-foreground">
                                        <span>Stato</span>
                                        <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                                    </label>
                                    <MenuFiltroSelect
                                        id="stato"
                                        :model-value="form.stato"
                                        :options="opzioniStato"
                                        placeholder="Stato"
                                        :searchable="false"
                                        :clearable="false"
                                        altezza-media
                                        :errore="Boolean(form.errors.stato)"
                                        @update:model-value="cambiaStato"
                                    />
                                    <InputError :message="form.errors.stato" />
                                </div>

                                <div class="space-y-1.5 sm:col-span-1">
                                    <label for="priority" class="inline-flex items-center gap-1 text-xs font-semibold text-foreground">
                                        <span>Priorità</span>
                                        <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                                    </label>
                                    <MenuFiltroSelect
                                        id="priority"
                                        :model-value="form.priority"
                                        :options="opzioniPriorita"
                                        placeholder="Priorità"
                                        :searchable="false"
                                        :clearable="false"
                                        altezza-media
                                        :errore="Boolean(form.errors.priority)"
                                        @update:model-value="cambiaPriorita"
                                    />
                                    <InputError :message="form.errors.priority" />
                                </div>

                                <div
                                    v-if="props.assegnazione?.puo_assegnare"
                                    data-campo="assegnata-a"
                                    class="space-y-1.5 sm:col-span-2"
                                >
                                    <div class="flex items-center justify-between gap-2">
                                        <label for="assigned_to" class="text-xs font-semibold text-foreground">
                                            {{ trans('segnalazioni.assignment.label') }}
                                        </label>
                                        <button
                                            v-if="mostraAssegnaAMe"
                                            type="button"
                                            data-azione="assegna-a-me"
                                            class="cursor-pointer text-xs font-medium text-foreground underline underline-offset-2 hover:opacity-75"
                                            @click="assegnaAMe"
                                        >
                                            Assegna a me
                                        </button>
                                    </div>
                                    <MenuFiltroSelect
                                        id="assigned_to"
                                        :model-value="assegnatoValore"
                                        :options="opzioniAssegnazione"
                                        placeholder="Nessun referente"
                                        testo-vuoto="Nessun operatore trovato"
                                        searchable
                                        clearable
                                        altezza-media
                                        :errore="Boolean(form.errors.assigned_to)"
                                        @update:model-value="cambiaAssegnatario"
                                    />
                                    <InputError :message="form.errors.assigned_to" />
                                </div>

                                <div id="visibility" class="space-y-1.5 sm:col-span-2">
                                    <span class="block text-xs font-semibold text-foreground">Visibilità iniziale</span>
                                    <div
                                        role="radiogroup"
                                        aria-label="Visibilità iniziale"
                                        class="grid grid-cols-2 gap-1 rounded-lg border border-border bg-muted/40 p-1"
                                    >
                                        <button
                                            type="button"
                                            role="radio"
                                            data-visibilita="pubblicata"
                                            :aria-checked="form.is_published ? 'true' : 'false'"
                                            class="inline-flex h-[30px] cursor-pointer items-center justify-center gap-1.5 rounded-md text-xs transition-colors"
                                            :class="
                                                form.is_published
                                                    ? 'border border-border bg-card font-semibold text-foreground shadow-2xs'
                                                    : 'font-medium text-muted-foreground hover:text-foreground'
                                            "
                                            @click="
                                                form.is_published = true;
                                                form.clearErrors('is_published');
                                            "
                                        >
                                            <span class="size-2 shrink-0 rounded-full bg-emerald-500" aria-hidden="true" />
                                            <span>Pubblicata</span>
                                        </button>
                                        <button
                                            type="button"
                                            role="radio"
                                            data-visibilita="bozza"
                                            :aria-checked="!form.is_published ? 'true' : 'false'"
                                            class="inline-flex h-[30px] cursor-pointer items-center justify-center gap-1.5 rounded-md text-xs transition-colors"
                                            :class="
                                                !form.is_published
                                                    ? 'border border-border bg-card font-semibold text-foreground shadow-2xs'
                                                    : 'font-medium text-muted-foreground hover:text-foreground'
                                            "
                                            @click="
                                                form.is_published = false;
                                                form.clearErrors('is_published');
                                            "
                                        >
                                            <span class="size-2 shrink-0 rounded-full bg-slate-400 dark:bg-zinc-500" aria-hidden="true" />
                                            <span>Bozza</span>
                                        </button>
                                    </div>
                                    <p class="text-xs leading-relaxed text-muted-foreground">
                                        {{
                                            form.is_published
                                                ? 'Subito visibile sul portale e notificata ai destinatari.'
                                                : 'Resta salvata come bozza visibile solo allo studio.'
                                        }}
                                    </p>
                                    <InputError :message="form.errors.is_published" />
                                </div>
                            </div>
                        </section>

                        <!-- Card C: Discussione e opzioni -->
                        <section class="rounded-xl border border-border bg-card shadow-2xs">
                            <div class="border-b border-border/70 px-4 py-3 md:px-5">
                                <h2 class="text-sm font-semibold text-foreground">Discussione e opzioni</h2>
                            </div>

                            <div class="divide-y divide-border/60 p-4 md:p-5">
                                <div class="flex items-start justify-between gap-3 pb-3.5">
                                    <label for="can_comment" class="cursor-pointer">
                                        <span class="block text-[13px] font-medium text-foreground">Consenti commenti</span>
                                        <span class="mt-0.5 block text-xs leading-snug text-muted-foreground">
                                            Permette ai condòmini e allo studio di scrivere aggiornamenti.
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
                                    v-if="props.puo_scegliere_moderazione"
                                    data-testid="scelta-moderazione"
                                    class="flex items-start justify-between gap-3 py-3.5 transition-opacity"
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

                                <div class="flex items-start justify-between gap-3 pt-3.5">
                                    <label for="is_featured" class="cursor-pointer">
                                        <span class="block text-[13px] font-medium text-foreground">In evidenza</span>
                                        <span class="mt-0.5 block text-xs leading-snug text-muted-foreground">
                                            La tiene in cima all'elenco delle segnalazioni dello studio.
                                        </span>
                                    </label>
                                    <Switch
                                        id="is_featured"
                                        v-model="form.is_featured"
                                        size="sm"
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
                        <span>{{ trans('segnalazioni.actions.save_ticket') }}</span>
                    </button>

                    <Link
                        :href="urlElenco"
                        prefetch
                        data-azione="annulla-basso"
                        class="inline-flex h-[30px] items-center justify-center gap-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-3 text-xs font-semibold text-foreground shadow-2xs transition-colors hover:bg-muted/70"
                    >
                        <X class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>{{ trans('segnalazioni.actions.cancel') }}</span>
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
                        <span>{{ trans('segnalazioni.actions.save_ticket') }}</span>
                    </button>

                    <Link
                        :href="urlElenco"
                        prefetch
                        class="inline-flex h-[34px] flex-1 items-center justify-center gap-1.5 rounded-lg border border-border bg-card px-3 text-xs font-semibold text-foreground transition-colors hover:bg-muted/70"
                    >
                        <X class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>{{ trans('segnalazioni.actions.cancel') }}</span>
                    </Link>
                </div>
            </form>
        </div>

        <GuidaNuovaSegnalazioneStudio :open="guidaAperta" @update:open="guidaAperta = $event" />
    </AppLayout>
</template>
