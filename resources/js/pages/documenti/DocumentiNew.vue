<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Il caricamento di un documento nell'archivio dello studio (decisioni 927 e 933), sul modello del caricamento dalla scheda della persona.
 *
 * - In alto: «‹ Documenti» a sinistra, «Guida» a destra. «Salva» e «Annulla» solo in basso (decisione 924).
 * - A sinistra: il contenuto (nome, descrizione, il file) e i destinatari (condomini, persone).
 * - A destra: le impostazioni (visibilità, categorie con «+ Nuova», che crea una categoria senza perdere il modulo).
 * - Il nome si propone dal nome del file, finché nessuno l'ha scritto a mano.
 */
import { computed, onMounted, ref, watch } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import { trans } from 'laravel-vue-i18n';
import { BookOpen, Check, ChevronLeft, LoaderCircle, Plus, X } from 'lucide-vue-next';
import AvvisoNonSalvato from '@/components/AvvisoNonSalvato.vue';
import InputError from '@/components/InputError.vue';
import FileScelto from '@/components/file/FileScelto.vue';
import RiquadroDiCaricamento from '@/components/file/RiquadroDiCaricamento.vue';
import MenuFiltroMultiSelect, { type OpzioneMultiSelect } from '@/components/MenuFiltroMultiSelect.vue';
import MenuFiltroSelect, { type OpzioneFiltroSelect } from '@/components/MenuFiltroSelect.vue';
import FinestraCategoriaDocumento from '@/components/documenti/FinestraCategoriaDocumento.vue';
import GuidaDocumentiStudio from '@/components/documenti/GuidaDocumentiStudio.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { usePermission } from '@/composables/permissions';
import AppLayout from '@/layouts/AppLayout.vue';
import { scorriAlPrimoErrore } from '@/lib/scorrimentoAlPrimoErrore';
import type { BreadcrumbItem } from '@/types';
import type { Anagrafica } from '@/types/anagrafiche';
import type { Building } from '@/types/buildings';
import type { Categoria } from '@/types/categorie';
import type { AdminDocumentForm } from '@/types/documenti';

const props = defineProps<{
    /** Limite di caricamento già scritto per l'utente («20 MB»), calcolato dal server: non è un numero nostro. */
    limiteFile: string;
    condomini: Building[];
    categories: Categoria[];
    anagrafiche: Anagrafica[];
    /** Da «Azioni» della dashboard dello studio (decisione 1469): il condominio scelto in alto, già controllato dal server. */
    condominio_gia_scelto?: number | null;
}>();

const { generatePath, generateRoute } = usePermission();

const breadcrumbs: BreadcrumbItem[] = [];
const guidaAperta = ref(false);
const nuovaCategoriaAperta = ref(false);
const file = ref<File | null>(null);
const riquadroRef = ref<InstanceType<typeof RiquadroDiCaricamento> | null>(null);
const anagraficheOptions = ref<Anagrafica[]>([]);

const ritorno = computed(() => route(generateRoute('documenti.index')));

const form = useForm<AdminDocumentForm>({
    name: '',
    description: '',
    is_published: true,
    condomini_ids: props.condominio_gia_scelto ? [props.condominio_gia_scelto] : [],
    // ⚠️ Un **array** dalla 1.11.0-beta.10: un documento può stare in più categorie.
    categorie: [] as number[],
    file: null,
    anagrafiche: [],
});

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
 * «+ Nuova» ha appena creato una categoria: la tendina è già stata ricaricata (`only: ['categories', 'errors']`), qui la si **aggiunge** a quelle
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
// La regola a server è `mimes:pdf`: un altro formato si ferma qui, prima del caricamento. La dimensione no: il limite è uno solo, quello del server.
/** Il file scelto o trascinato nel riquadro (decisione 1462 (2)). Trascinare non riempie il campo nascosto: se la pagina accetta il file, lo si
 * allinea a mano, come prima. */
function sceltoNelRiquadro(scelti: File[], origine: 'campo' | 'trascinamento'): void {
    const scelto = scelti[0];
    if (!scelto) return;
    registraFile(scelto);
    if (origine === 'trascinamento' && form.file === scelto) riquadroRef.value?.allinea(scelto);
}

function registraFile(scelto: File): void {
    if (scelto.type !== 'application/pdf') {
        form.setError('file', trans('documenti.dialogs.document_supported_types'));
        return;
    }
    file.value = scelto;
    form.file = scelto;
    form.clearErrors('file');

    // Il nome si propone dal file **solo finché nessuno l'ha scritto a mano**: riempirlo sempre sovrascriverebbe quello che uno ha appena battuto.
    if (form.name.trim() === '') {
        form.name = scelto.name.replace(/\.pdf$/i, '');
        form.clearErrors('name');
    }
}

function togliFile(): void {
    file.value = null;
    form.file = null;
    riquadroRef.value?.svuota();
    form.clearErrors('file');
}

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

// Il condominio già scelto da «Azioni» della dashboard: le sue persone si leggono subito, come quando lo si sceglie a mano.
onMounted(() => {
    if (form.condomini_ids.length > 0) {
        fetchAnagrafiche(form.condomini_ids);
    }
});

const submit = (): void => {
    form.post(route(generateRoute('documenti.store')), {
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
    <Head :title="trans('documenti.header.new_document_head')" />

    <AppLayout :breadcrumbs="breadcrumbs" sfondo="grigio">
        <div class="min-h-full">
            <form class="mx-auto w-full max-w-7xl space-y-5 px-4 pt-4 pb-24 sm:px-6 md:pt-6 md:pb-0" novalidate @submit.prevent="submit">
                <h1 class="sr-only">{{ trans('documenti.header.new_document_title') }}</h1>

                <!-- Barra superiore (decisione 924: ‹ Documenti | Guida; Salva e Annulla solo in basso) -->
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <Link
                        :href="ritorno"
                        data-azione="torna-documenti"
                        class="inline-flex h-[30px] shrink-0 items-center gap-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-2.5 text-xs font-semibold text-foreground shadow-2xs transition-colors hover:bg-muted/70"
                    >
                        <ChevronLeft class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>Documenti</span>
                    </Link>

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
                                    <span class="text-xs font-semibold text-foreground">
                                        File PDF <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                                    </span>

                                    <RiquadroDiCaricamento
                                        ref="riquadroRef"
                                        id="file-upload"
                                        titolo="Trascina qui il tuo documento"
                                        frase="Oppure clicca per selezionarlo dal tuo dispositivo. Il nome del documento si propone dal nome del file."
                                        :riga="`È ammesso solo il formato PDF (max ${limiteFile})`"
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
                                        @togli="togliFile"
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
                            </div>
                        </section>
                    </div>

                    <!-- COLONNA DESTRA: impostazioni -->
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
                                        <button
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

        <GuidaDocumentiStudio v-model:open="guidaAperta" variante="nuovo" :limite-file="limiteFile" />
    </AppLayout>
</template>
