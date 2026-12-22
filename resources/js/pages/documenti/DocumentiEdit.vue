<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La modifica di un documento dell'archivio dello studio (decisioni 927 e 933), sul modello della modifica dalla scheda della persona.
 *
 * - In alto: «‹ Documenti» a sinistra; «Storia» e «Guida», ultima, a destra. «Salva» e «Annulla» solo in basso (decisione 924).
 *   Su un documento non approvato, prima di «Storia», «Da approvare» e, a chi approva, «Approva» (Coda 593 della 1.12.0).
 * - A sinistra: il contenuto (nome, descrizione, il file attuale e quello nuovo) e i destinatari (condomini, persone, l'avviso via mail).
 * - A destra: le impostazioni (visibilità con la riga dell'approvazione, categorie con «+ Nuova») e le versioni di prima, che l'amministratore
 *   può eliminare (Coda 921).
 *
 * ⚠️ Il modulo è quello di prima, campo per campo: `DocumentiEdit.test.ts` guarda il corpo che parte (Coda 307, `anagrafiche_nel_modulo`) e che
 * la pagina non lo riscriva quando il server la rimanda.
 */
import { computed, ref, watch } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import { trans } from 'laravel-vue-i18n';
import { BookOpen, Check, ChevronLeft, Clock, Download, FileText, LoaderCircle, Plus, X } from 'lucide-vue-next';
import Alert from '@/components/Alert.vue';
import AvvisoNonSalvato from '@/components/AvvisoNonSalvato.vue';
import BadgeElenco from '@/components/BadgeElenco.vue';
import InputError from '@/components/InputError.vue';
import FileScelto from '@/components/file/FileScelto.vue';
import RiquadroDiCaricamento from '@/components/file/RiquadroDiCaricamento.vue';
import MenuFiltroMultiSelect, { type OpzioneMultiSelect } from '@/components/MenuFiltroMultiSelect.vue';
import MenuFiltroSelect, { type OpzioneFiltroSelect } from '@/components/MenuFiltroSelect.vue';
import FinestraCategoriaDocumento from '@/components/documenti/FinestraCategoriaDocumento.vue';
import GuidaDocumentiStudio from '@/components/documenti/GuidaDocumentiStudio.vue';
import VersioniDiPrima from '@/components/documenti/VersioniDiPrima.vue';
import StoriaDellaScheda from '@/components/registroModifiche/StoriaDellaScheda.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { usePermission } from '@/composables/permissions';
import { useFormat } from '@/composables/useFormat';
import { Permission } from '@/enums/Permission';
import AppLayout from '@/layouts/AppLayout.vue';
import type { VersioneDiPrima } from '@/lib/documenti/versioniDiPrima';
import { rigaServeApprovazione } from '@/lib/pubblicazione';
import { scorriAlPrimoErrore } from '@/lib/scorrimentoAlPrimoErrore';
import type { BreadcrumbItem } from '@/types';
import type { Anagrafica } from '@/types/anagrafiche';
import type { Building } from '@/types/buildings';
import type { Categoria } from '@/types/categorie';
import type { Documento } from '@/types/documenti';
import type { Flash } from '@/types/flash';

const props = defineProps<{
    /** Limite di caricamento già scritto per l'utente («20 MB»), calcolato dal server: non è un numero nostro. */
    limiteFile: string;
    documento: Documento | any;
    condomini: Building[];
    categories: Categoria[];
    anagrafiche: Anagrafica[];
    /** Le versioni di prima del file (1.12.0-beta.13, §9 del registro delle modifiche). */
    versioni?: VersioneDiPrima[];
}>();

const { generatePath, generateRoute, hasPermission } = usePermission();
const { formatFileSize } = useFormat();

const breadcrumbs: BreadcrumbItem[] = [];
const guidaAperta = ref(false);
const nuovaCategoriaAperta = ref(false);
const file = ref<File | null>(null);
const riquadroRef = ref<InstanceType<typeof RiquadroDiCaricamento> | null>(null);
const anagraficheOptions = ref<Anagrafica[]>(props.anagrafiche);

const ritorno = computed(() => route(generateRoute('documenti.index')));
const urlScarica = computed(() => route(generateRoute('documenti.download'), { documento: props.documento.id }));

const form = useForm({
    name: props.documento?.name ?? '',
    description: props.documento?.description ?? '',
    condomini_ids: props.documento?.condomini?.options?.map((c: any) => c.value) ?? [],
    is_published: props.documento?.is_published !== undefined ? Boolean(props.documento.is_published) : true,
    anagrafiche: (props.documento?.anagrafiche ?? []).map((anagrafica: Anagrafica) => anagrafica.id),
    // ⚠️ Le categorie **che il documento ha già**: mandarne una sola cancellerebbe le altre.
    categorie: (props.documento?.categorie ?? []).map((c: Categoria) => c.id),
    file: null as File | null,
    // Parte sempre spenta — vedi la nota gemella in `comunicazioni/ComunicazioniEdit.vue`.
    avvisa_destinatari: false,
    // ⚠️ Il segno che questo modulo ha il campo dei destinatari (Coda 307). Con un file nuovo il
    // modulo parte come FormData, e lì un elenco vuoto non si scrive affatto: senza questo segno il
    // server non distinguerebbe «tolti tutti» da «campo non mandato», e terrebbe i destinatari.
    anagrafiche_nel_modulo: true,
});

// Salvare il modulo non approva (decisione 127.2): su un documento non approvato la riga sotto la visibilità dice che «Pubblicato» da solo non
// lo mostra ai condòmini; a chi approva i documenti dice dove si approva («Approva» in alto), agli altri chi lo approva.
const rigaApprovazione = computed(() =>
    rigaServeApprovazione('documenti', props.documento?.is_approved, hasPermission([Permission.APPROVE_ARCHIVE_DOCUMENTS])),
);

// «Da approvare» e «Approva» in alto (Coda 593): la stessa approvazione di «Approva» nell'elenco, che qui approva soltanto.
const page = usePage<{ flash?: { message?: Flash } }>();
const flashMessage = computed(() => page.props.flash?.message);
const daApprovare = computed(() => !props.documento?.is_approved);
const puoApprovare = computed(() => hasPermission([Permission.APPROVE_ARCHIVE_DOCUMENTS]));
const inApprovazione = ref(false);

function approva(): void {
    router.put(route(generateRoute('documenti.toggle-approval'), { id: props.documento.id }), { solo_approva: true }, {
        preserveScroll: true,
        onStart: () => {
            inApprovazione.value = true;
        },
        onFinish: () => {
            inApprovazione.value = false;
        },
        // Il modulo resta aperto: senza questo, «Salva» rimanderebbe «Bozza» e toglierebbe ai condòmini il documento appena approvato.
        onSuccess: (pagina) => {
            const approvato = (pagina.props as { documento?: { is_approved?: unknown; is_published?: unknown } }).documento;
            if (approvato?.is_approved) form.is_published = Boolean(approvato.is_published);
        },
    });
}

// ── Le scelte dei menu ───────────────────────────────────────────────────────────────────────────────────────────
// Coda 306: la visibilità dice pubblicazione («Pubblicato» / «Bozza»), mai «Privato».
const opzioniVisibilita = computed<OpzioneFiltroSelect[]>(() => [
    { value: 'true', label: trans('documenti.publication.published'), dot: 'bg-emerald-500 dark:bg-emerald-400' },
    { value: 'false', label: trans('documenti.publication.draft'), dot: 'bg-neutral-400 dark:bg-zinc-500' },
]);

const visibilitaSelezionata = computed(() => (form.is_published ? 'true' : 'false'));

function impostaVisibilita(valore: string | null): void {
    form.is_published = valore !== 'false';
    form.clearErrors('is_published');
}

const opzioniCondomini = computed<OpzioneMultiSelect[]>(() =>
    (props.condomini ?? []).map((c: any) => ({ value: Number(c.value ?? c.id), label: String(c.label ?? c.nome ?? '') })),
);

const opzioniAnagrafiche = computed<OpzioneMultiSelect[]>(() => anagraficheOptions.value.map((a) => ({ value: a.id, label: a.nome })));

const opzioniCategorie = computed<OpzioneMultiSelect[]>(() => (props.categories ?? []).map((c) => ({ value: c.id, label: c.name })));

function cambiaCondomini(valori: Array<string | number>): void {
    form.condomini_ids = valori.map((v) => Number(v));
    form.clearErrors('condomini_ids');
}

function cambiaAnagrafiche(valori: Array<string | number>): void {
    form.anagrafiche = valori.map((v) => Number(v));
    form.clearErrors('anagrafiche');
}

function cambiaCategorie(valori: Array<string | number>): void {
    form.categorie = valori.map((v) => Number(v));
    form.clearErrors('categorie');
}

/**
 * «+ Nuova» ha appena creato una categoria: la tendina è già stata ricaricata (`only: ['categories', 'errors']`), qui la si aggiunge a quelle
 * scelte. Si cerca per nome, che il server non tiene unico: fra due uguali, la più recente.
 */
function categoriaCreata(nome: string): void {
    const trovata = [...(props.categories ?? [])].filter((c) => c.name === nome).sort((a, b) => b.id - a.id)[0];
    if (trovata && !form.categorie.includes(trovata.id)) {
        form.categorie = [...form.categorie, trovata.id];
        form.clearErrors('categorie');
    }
}

// ── Il file ──────────────────────────────────────────────────────────────────────────────────────────────────────
// ⚠️ Il controllo sulla **dimensione** non si fa qui: il limite è uno solo ed è quello del server. E i formati: la regola a server è
// `mimes:pdf`, quindi offrire JPEG e PNG voleva dire far scegliere un file e respingerlo dopo il caricamento.
const validateFile = (selectedFile: File): boolean => {
    if (selectedFile.type !== 'application/pdf') {
        form.setError('file', trans('documenti.dialogs.document_supported_types'));
        return false;
    }
    return true;
};

/** Il file scelto o trascinato nel riquadro (decisione 1462 (2)). Trascinare non riempie il campo nascosto: se la pagina accetta il file, lo si
 * allinea a mano, come prima. */
function sceltoNelRiquadro(scelti: File[], origine: 'campo' | 'trascinamento'): void {
    const scelto = scelti[0];
    if (!scelto) return;
    registraFile(scelto);
    if (origine === 'trascinamento' && form.file === scelto) riquadroRef.value?.allinea(scelto);
}

function registraFile(scelto: File): void {
    if (!validateFile(scelto)) return;
    file.value = scelto;
    form.file = scelto;
    form.clearErrors('file');
    // ⚠️ Qui il nome **non** si propone dal file: in modifica c'è già, e sovrascriverlo cancellerebbe una scelta fatta apposta.
}

const removeFile = (): void => {
    file.value = null;
    form.file = null;
    riquadroRef.value?.svuota();
    form.clearErrors('file');
};

// ── Le persone dei condomini scelti ──────────────────────────────────────────────────────────────────────────────
const fetchAnagrafiche = async (condomini_ids: number[]): Promise<void> => {
    try {
        const response = await axios.get(generatePath('fetch-anagrafiche'), { params: { condomini_ids } });
        form.anagrafiche = [];
        anagraficheOptions.value = response.data.map((item: { id: number; nome: string }) => ({ id: item.id, nome: item.nome }));
    } catch (error) {
        console.error('Error fetching anagrafiche:', error);
    }
};

watch(
    () => form.condomini_ids,
    (newIds: number[]) => {
        if (newIds.length > 0) {
            fetchAnagrafiche(newIds);
        } else {
            anagraficheOptions.value = [];
            form.anagrafiche = [];
        }
    },
);

const submit = (): void => {
    form.put(route(generateRoute('documenti.update'), { id: props.documento.id }), {
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            file.value = null;
        },
        onError: (errors) => {
            scorriAlPrimoErrore(errors, {
                mappaCampi: { file: '#file-upload', condomini_ids: '#condomini_ids', categorie: '#categorie', is_published: '#is_published' },
            });
        },
    });
};
</script>

<template>
    <Head :title="trans('documenti.header.edit_document_head')" />

    <AppLayout :breadcrumbs="breadcrumbs" sfondo="grigio">
        <div class="min-h-full">
            <form class="mx-auto w-full max-w-7xl space-y-5 px-4 pt-4 pb-24 sm:px-6 md:pt-6 md:pb-0" novalidate @submit.prevent="submit">
                <h1 class="sr-only">{{ trans('documenti.header.edit_document_title') }}</h1>

                <!-- L'esito di «Approva» (Coda 593): il modulo resta aperto. -->
                <div v-if="flashMessage">
                    <Alert :message="flashMessage.message" :type="flashMessage.type" />
                </div>

                <!-- Barra superiore (decisione 924: ‹ Documenti | Storia, Guida; Salva e Annulla solo in basso) -->
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <Link
                        :href="ritorno"
                        data-azione="torna-documenti"
                        class="inline-flex h-[30px] shrink-0 items-center gap-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-2.5 text-xs font-semibold text-foreground shadow-2xs transition-colors hover:bg-muted/70"
                    >
                        <ChevronLeft class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>Documenti</span>
                    </Link>

                    <div
                        class="flex flex-wrap items-center gap-2 [&_button[data-testid='pulsante-storia']]:h-[30px] [&_button[data-testid='pulsante-storia']]:rounded-lg [&_button[data-testid='pulsante-storia']]:border-neutral-300 [&_button[data-testid='pulsante-storia']]:dark:border-neutral-700 [&_button[data-testid='pulsante-storia']]:dark:bg-neutral-800 [&_button[data-testid='pulsante-storia']]:dark:hover:bg-neutral-700 [&_button[data-testid='pulsante-storia']]:bg-card [&_button[data-testid='pulsante-storia']]:px-2.5 [&_button[data-testid='pulsante-storia']]:text-xs [&_button[data-testid='pulsante-storia']]:font-medium [&_button[data-testid='pulsante-storia']]:text-foreground [&_button[data-testid='pulsante-storia']]:shadow-2xs [&_button[data-testid='pulsante-storia']]:hover:bg-muted/70"
                    >
                        <!-- «Da approvare» e «Approva» solo finché il documento non è approvato; «Approva» solo a chi approva (Coda 593).
                             Sul telefono stanno nel riquadro ambra qui sotto: nella barra andava a capo (11/12/2026). -->
                        <BadgeElenco v-if="daApprovare" tono="ambra" class="max-md:hidden" data-badge-da-approvare>
                            {{ trans('documenti.publication.pending') }}
                        </BadgeElenco>

                        <button
                            v-if="daApprovare && puoApprovare"
                            type="button"
                            data-approva
                            data-azione="approva"
                            :disabled="inApprovazione"
                            class="inline-flex h-[30px] cursor-pointer max-md:hidden items-center justify-center gap-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-2.5 text-xs font-semibold whitespace-nowrap text-foreground shadow-2xs transition-colors hover:bg-muted/70 disabled:cursor-not-allowed disabled:opacity-50"
                            @click="approva"
                        >
                            <LoaderCircle v-if="inApprovazione" class="size-3.5 shrink-0 animate-spin" aria-hidden="true" />
                            <Check v-else class="size-3.5 shrink-0" aria-hidden="true" />
                            <span>{{ trans('documenti.actions.approve') }}</span>
                        </button>

                        <StoriaDellaScheda tipo="documento" :id="props.documento.id" />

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

                <!-- Sul telefono «Da approvare» e «Approva» qui, come nelle schede di segnalazioni e comunicazioni: la barra in alto resta su una riga -->
                <div
                    v-if="daApprovare"
                    data-banner-approvazione
                    class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-200 bg-amber-50/90 px-3.5 py-2.5 text-xs text-amber-900 md:hidden dark:border-amber-800/70 dark:bg-amber-950/35 dark:text-amber-200"
                >
                    <div class="flex items-center gap-2">
                        <Clock class="size-3.5 shrink-0 text-amber-600 dark:text-amber-400" aria-hidden="true" />
                        <span>
                            <strong>In attesa di approvazione.</strong>
                            I condòmini lo vedranno quando sarà approvato.
                        </span>
                    </div>
                    <button
                        v-if="puoApprovare"
                        type="button"
                        data-approva-telefono
                        :disabled="inApprovazione"
                        class="inline-flex h-[30px] cursor-pointer items-center gap-1.5 rounded-lg bg-neutral-950 px-2.5 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 disabled:opacity-50 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
                        @click="approva"
                    >
                        <LoaderCircle v-if="inApprovazione" class="size-3.5 shrink-0 animate-spin" aria-hidden="true" />
                        <Check v-else class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>{{ trans('documenti.actions.approve') }}</span>
                    </button>
                </div>

                <div class="grid grid-cols-1 items-start gap-5 lg:grid-cols-[minmax(0,1fr)_380px]">
                    <!-- COLONNA SINISTRA: contenuto e destinatari -->
                    <div class="min-w-0 space-y-4">
                        <section class="rounded-xl border border-border bg-card shadow-2xs">
                            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-border/70 px-4 py-3 md:px-5">
                                <h2 class="text-sm font-semibold text-foreground">Contenuto documento</h2>
                                <span class="text-xs text-muted-foreground">Campi obbligatori *</span>
                            </div>

                            <div class="space-y-4 p-4 md:p-5">
                                <div class="space-y-1.5">
                                    <Label for="name" class="text-xs font-semibold text-foreground">
                                        Nome documento <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                                    </Label>
                                    <Input
                                        id="name"
                                        v-model="form.name"
                                        class="h-9 rounded-lg border-border bg-card shadow-none"
                                        :class="form.errors.name ? 'border-red-500 dark:border-red-400' : ''"
                                        placeholder="Es. verbale dell'assemblea del 14/05/2026"
                                        @input="form.clearErrors('name')"
                                    />
                                    <InputError :message="form.errors.name" />
                                </div>

                                <div class="space-y-1.5">
                                    <Label for="description" class="text-xs font-semibold text-foreground">
                                        Descrizione <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                                    </Label>
                                    <Textarea
                                        id="description"
                                        v-model="form.description"
                                        class="min-h-[7rem] rounded-lg border-border bg-card shadow-none"
                                        :class="form.errors.description ? 'border-red-500 dark:border-red-400' : ''"
                                        placeholder="Che cosa contiene, in una riga: la leggono anche i condòmini nel portale"
                                        @input="form.clearErrors('description')"
                                    />
                                    <InputError :message="form.errors.description" />
                                </div>

                                <div class="space-y-2">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-xs font-semibold text-foreground">File PDF</span>
                                        <span class="text-xs text-muted-foreground">Facoltativo</span>
                                    </div>

                                    <!-- Il file di adesso: resta finché non se ne sceglie un altro. -->
                                    <div
                                        data-file-attuale
                                        class="flex items-center justify-between gap-3 rounded-[10px] border border-border bg-muted/35 px-3 py-2.5"
                                    >
                                        <div class="flex min-w-0 items-center gap-2.5">
                                            <div
                                                class="flex size-9 shrink-0 items-center justify-center rounded-lg border border-border bg-card text-foreground"
                                                aria-hidden="true"
                                            >
                                                <FileText class="size-4" />
                                            </div>
                                            <div class="min-w-0">
                                                <p class="truncate text-[13px] font-semibold text-foreground">{{ documento.name }}</p>
                                                <p class="text-xs text-muted-foreground tabular-nums">
                                                    File attuale<template v-if="documento.file_size"> · {{ formatFileSize(Number(documento.file_size)) }}</template><template v-if="documento.created_at_data"> · caricato il {{ documento.created_at_data }}</template>
                                                </p>
                                            </div>
                                        </div>
                                        <a
                                            :href="urlScarica"
                                            data-azione="scarica-file-attuale"
                                            class="inline-flex h-8 shrink-0 items-center gap-1.5 rounded-md border border-border bg-card px-2.5 text-xs font-semibold text-foreground shadow-2xs transition-colors hover:bg-muted/70"
                                        >
                                            <Download class="size-3.5 shrink-0" aria-hidden="true" />
                                            <span>Scarica</span>
                                        </a>
                                    </div>

                                    <RiquadroDiCaricamento
                                        ref="riquadroRef"
                                        id="file-upload"
                                        titolo="Sostituisci il file"
                                        frase="Trascina qui il file nuovo oppure clicca per selezionarlo: quello di adesso passa fra le «Versioni di prima»."
                                        :riga="`Lascia vuoto per tenere quello attuale · solo PDF (max ${limiteFile})`"
                                        accept="application/pdf"
                                        :errore="Boolean(form.errors.file)"
                                        @scegli="sceltoNelRiquadro"
                                    />

                                    <FileScelto
                                        v-if="file"
                                        data-file-selezionato
                                        :file="file"
                                        azione="rimuovi-file"
                                        togli="Togli"
                                        dettaglio="prende il posto del file attuale quando salvi"
                                        @togli="removeFile"
                                    />

                                    <InputError :message="form.errors.file" />
                                </div>
                            </div>
                        </section>

                        <section class="rounded-xl border border-border bg-card shadow-2xs">
                            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-border/70 px-4 py-3 md:px-5">
                                <h2 class="text-sm font-semibold text-foreground">Destinatari</h2>
                                <span class="text-xs text-muted-foreground">Chi lo vede nel portale</span>
                            </div>

                            <div class="space-y-4 p-4 md:p-5">
                                <div class="space-y-1.5">
                                    <Label for="condomini_ids" class="text-xs font-semibold text-foreground">
                                        Condomini <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                                    </Label>
                                    <MenuFiltroMultiSelect
                                        id="condomini_ids"
                                        :model-value="form.condomini_ids"
                                        :options="opzioniCondomini"
                                        placeholder="Scegli uno o più condomini"
                                        placeholder-ricerca="Cerca condominio…"
                                        testo-vuoto="Nessun condominio trovato"
                                        etichetta-singolare="condominio scelto"
                                        etichetta-plurale="condomini scelti"
                                        :errore="Boolean(form.errors.condomini_ids)"
                                        @update:model-value="cambiaCondomini"
                                    />
                                    <InputError :message="form.errors.condomini_ids" />
                                </div>

                                <div class="space-y-1.5">
                                    <div class="flex items-center justify-between gap-2">
                                        <Label for="anagrafiche" class="text-xs font-semibold text-foreground">Persone</Label>
                                        <span class="text-xs text-muted-foreground">Facoltativo</span>
                                    </div>
                                    <MenuFiltroMultiSelect
                                        id="anagrafiche"
                                        :model-value="form.anagrafiche"
                                        :options="opzioniAnagrafiche"
                                        :disabled="form.condomini_ids.length === 0"
                                        :placeholder="form.condomini_ids.length === 0 ? 'Scegli prima un condominio' : 'Tutti i condòmini dei condomini scelti'"
                                        placeholder-ricerca="Cerca persona…"
                                        testo-vuoto="Nessuna persona trovata"
                                        etichetta-singolare="persona scelta"
                                        etichetta-plurale="persone scelte"
                                        :errore="Boolean(form.errors.anagrafiche)"
                                        @update:model-value="cambiaAnagrafiche"
                                    />
                                    <p class="text-xs leading-relaxed text-muted-foreground">
                                        Solo se il documento è soltanto per loro. Cambiando i condomini, la scelta si azzera.
                                    </p>
                                    <InputError :message="form.errors.anagrafiche" />
                                </div>

                                <!--
                                  L'avviso sta in fondo ai destinatari, e non fra le impostazioni del documento, perché è di questa scheda che parla:
                                  decide chi riceve una mail fra quelli elencati qui sopra (nota per esteso in `comunicazioni/ComunicazioniEdit.vue`).
                                -->
                                <div class="flex items-start justify-between gap-3 border-t border-border/70 pt-4">
                                    <label for="avvisa_destinatari" class="cursor-pointer">
                                        <span class="block text-[13px] font-medium text-foreground">Avvisa via mail chi ha già ricevuto questo documento</span>
                                        <span class="mt-0.5 block text-xs leading-snug text-muted-foreground">
                                            Lasciala spenta se correggi un refuso. Chi aggiungi adesso lo riceve comunque, perché per lui è nuovo. Ogni mail arriva solo a chi ha acceso quell'avviso.
                                        </span>
                                    </label>
                                    <Switch id="avvisa_destinatari" v-model="form.avvisa_destinatari" size="sm" class="mt-0.5 shrink-0" />
                                </div>
                            </div>
                        </section>
                    </div>

                    <!-- COLONNA DESTRA: impostazioni e versioni di prima -->
                    <div data-colonna-destra class="min-w-0 space-y-4">
                        <section data-card-impostazioni class="rounded-xl border border-border bg-card shadow-2xs">
                            <div class="border-b border-border/70 px-4 py-3 md:px-5">
                                <h2 class="text-sm font-semibold text-foreground">Impostazioni</h2>
                            </div>

                            <div class="space-y-4 p-4 md:p-5">
                                <div class="space-y-1.5">
                                    <Label for="is_published" class="text-xs font-semibold text-foreground">
                                        Visibilità <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                                    </Label>
                                    <MenuFiltroSelect
                                        id="is_published"
                                        :model-value="visibilitaSelezionata"
                                        :options="opzioniVisibilita"
                                        :searchable="false"
                                        :clearable="false"
                                        altezza-media
                                        :errore="Boolean(form.errors.is_published)"
                                        aria-label="Visibilità"
                                        @update:model-value="impostaVisibilita"
                                    />
                                    <p class="text-xs leading-relaxed text-muted-foreground">
                                        «Pubblicato»: lo vedono nel portale i condòmini dei condomini scelti. «Bozza»: resta allo studio.
                                    </p>
                                    <p
                                        v-if="rigaApprovazione"
                                        data-riga-approvazione
                                        class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs leading-relaxed text-amber-900 dark:border-amber-800/50 dark:bg-amber-500/15 dark:text-amber-200"
                                    >
                                        {{ trans(rigaApprovazione) }}
                                    </p>
                                    <InputError :message="form.errors.is_published" />
                                </div>

                                <div class="space-y-1.5">
                                    <Label for="categorie" class="text-xs font-semibold text-foreground">
                                        Categorie <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                                    </Label>
                                    <div class="grid grid-cols-[minmax(0,1fr)_auto] items-start gap-2">
                                        <MenuFiltroMultiSelect
                                            id="categorie"
                                            :model-value="form.categorie"
                                            :options="opzioniCategorie"
                                            placeholder="Scegli una o più categorie"
                                            placeholder-ricerca="Cerca categoria…"
                                            testo-vuoto="Nessuna categoria trovata"
                                            etichetta-singolare="categoria scelta"
                                            etichetta-plurale="categorie scelte"
                                            :errore="Boolean(form.errors.categorie)"
                                            @update:model-value="cambiaCategorie"
                                        />
                                        <!-- «+ Nuova» crea una categoria: chiede «Crea documenti archivio» (CategoriaDocumentoPolicy). -->
                                        <button
                                            v-if="hasPermission([Permission.CREATE_ARCHIVE_DOCUMENTS])"
                                            type="button"
                                            data-azione="nuova-categoria"
                                            class="inline-flex h-9 shrink-0 cursor-pointer items-center gap-1.5 rounded-lg border border-border bg-card px-3 text-xs font-semibold text-foreground shadow-2xs transition-colors hover:bg-muted/70"
                                            @click="nuovaCategoriaAperta = true"
                                        >
                                            <Plus class="size-3.5 shrink-0" aria-hidden="true" />
                                            <span>Nuova</span>
                                        </button>
                                    </div>
                                    <p class="text-xs leading-relaxed text-muted-foreground">Sono le cartelle dell’archivio, anche nel portale.</p>
                                    <InputError :message="form.errors.categorie" />
                                </div>
                            </div>
                        </section>

                        <!-- Le versioni di prima del file (decisioni 559 e 922; l'amministratore le elimina, Coda 921). -->
                        <VersioniDiPrima :versioni="props.versioni ?? []" :documento-id="props.documento.id" aspetto="scheda" />
                    </div>
                </div>

                <!-- Azioni in basso (desktop: sticky, Salva poi Annulla) -->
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
                <div
                    class="fixed inset-x-0 bottom-0 z-40 flex flex-wrap items-center gap-2 border-t border-border bg-card/95 px-4 pt-2.5 pb-[max(0.625rem,env(safe-area-inset-bottom))] backdrop-blur md:hidden"
                >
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

        <FinestraCategoriaDocumento v-model:open="nuovaCategoriaAperta" :ricarica="['categories', 'errors']" @salvata="categoriaCreata" />

        <GuidaDocumentiStudio v-model:open="guidaAperta" variante="modifica" :limite-file="limiteFile" />
    </AppLayout>
</template>
