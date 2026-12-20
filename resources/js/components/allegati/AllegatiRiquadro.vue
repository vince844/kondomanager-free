<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    Empty,
    EmptyDescription,
    EmptyHeader,
    EmptyMedia,
    EmptyTitle,
} from '@/components/ui/empty';
import AllegatiCampoModuli from '@/components/allegati/AllegatiCampoModuli.vue';
import { preparaImmagine } from '@/lib/allegati/preparaImmagine';
import {
    Check,
    ChevronLeft,
    ChevronRight,
    Download,
    ExternalLink,
    Files,
    FileText,
    Image as ImageIcon,
    Loader2,
    Maximize2,
    Pencil,
    Settings2,
    Trash2,
    X,
} from 'lucide-vue-next';
import { trans, transChoice, wTrans } from 'laravel-vue-i18n';
import type { AllegatiConfig, AllegatoAccesso, AllegatoItem, AllegatoTipoElemento } from '@/types/allegati';
import SuggerimentoDellaI from '@/components/assemblee/convocazione/SuggerimentoDellaI.vue';
import { FILA_PULSANTI, ICONA, PULSANTE_CHIARO, PULSANTE_ROSSO, PULSANTE_SCURO } from '@/lib/finestre/pulsanti';

interface Props {
    tipo: AllegatoTipoElemento;
    elementoId: number;
    porta: 'admin' | 'user';
    allegati?: AllegatoItem[];
    config?: AllegatiConfig;
    /** Quando il riquadro sta dentro una card con schede (tabs), toglie la doppia cornice e il titolo ripetuto. */
    senzaCard?: boolean;
}

const props = withDefaults(defineProps<Props>(), {
    allegati: () => [],
    senzaCard: false,
    config: () => ({
        accesso: 'aperti',
        moderati: true,
        puo_caricare: false,
        puo_impostare: false,
        massimo: 5,
        rimasti: 5,
        limite_file: '10 MB',
        formati: ['jpg', 'jpeg', 'png', 'webp', 'pdf'],
    }),
});

// Coda 683 (4): «N / massimo» conta tutti i file dell'elemento, come i posti rimasti (un server di prima non manda `totale`: allora i file che
// si vedono). Chi ne vede meno legge una riga che lo dice; il numero arriva dal server, i file che non vede no.
const totaleAllegati = computed(() => Math.max(props.config.totale ?? props.allegati.length, props.allegati.length));
const nonVisibili = computed(() => totaleAllegati.value - props.allegati.length);
const immaginiStudio = computed(() => props.allegati.filter((a) => a.mime_type.startsWith('image/')));
const documentiStudio = computed(() => props.allegati.filter((a) => !a.mime_type.startsWith('image/')));
const inputFileDirettoRef = ref<HTMLInputElement | null>(null);
const inPreparazioneDiretta = ref(false);
const acceptAttr = computed(() =>
    (props.config.formati ?? ['jpg', 'jpeg', 'png', 'webp', 'pdf'])
        .map((ext) => `.${ext.toLowerCase()}`)
        .join(',')
);

// Standard 16, la potenza di Inertia: ogni azione chiede indietro solo gli allegati, le loro impostazioni, il messaggio e i numeri del menu,
// e la pagina tiene il suo stato (le tre schede che usano il riquadro chiamano così queste proprietà).
const VISITA_PARZIALE = {
    preserveScroll: true,
    preserveState: true,
    only: ['allegati', 'allegati_config', 'flash', 'allegati_in_attesa', 'inbox_count'],
};
// Le azioni brevi senza la barra in cima alla pagina: i pulsanti hanno già il loro stato. Il caricamento dei file la tiene, perché con un
// file grande dice che sta caricando.
const VISITA_BREVE = { ...VISITA_PARZIALE, showProgress: false };

const uploadForm = useForm<{ allegati: File[] }>({
    allegati: [],
});

const erroreCaricamento = computed(() => {
    const errs = uploadForm.errors as Record<string, string>;
    for (const [k, v] of Object.entries(errs)) {
        if (k === 'allegati' || k.startsWith('allegati.')) {
            return v;
        }
    }
    return undefined;
});

const settingsForm = useForm<{
    allegati_accesso: AllegatoAccesso;
    allegati_moderati: boolean;
}>({
    allegati_accesso: props.config.accesso,
    allegati_moderati: props.config.moderati,
});

const etichettaAccessoConfig = computed(() => {
    if (props.config.accesso === 'aperti') return wTrans('allegati.settings.access_aperti').value;
    if (props.config.accesso === 'consultazione') return wTrans('allegati.settings.access_consultazione').value;
    if (props.config.accesso === 'riservati') return wTrans('allegati.settings.access_riservati').value;
    return '';
});

const etichettaAccessoSelezionato = computed(() => {
    if (settingsForm.allegati_accesso === 'aperti') return wTrans('allegati.settings.access_aperti').value;
    if (settingsForm.allegati_accesso === 'consultazione') return wTrans('allegati.settings.access_consultazione').value;
    if (settingsForm.allegati_accesso === 'riservati') return wTrans('allegati.settings.access_riservati').value;
    return '';
});

function ripristinaImpostazioni() {
    settingsForm.allegati_accesso = props.config.accesso;
    settingsForm.allegati_moderati = props.config.moderati;
}

watch(
    () => props.config,
    (nuova) => {
        if (nuova) {
            settingsForm.allegati_accesso = nuova.accesso;
            settingsForm.allegati_moderati = nuova.moderati;
        }
    },
    { deep: true }
);

const idInModifica = ref<number | null>(null);
const nomeInModifica = ref<string>('');
const erroreRinomina = ref<string | null>(null);
const allegatoDaEliminare = ref<AllegatoItem | null>(null);
const mostraConfermaElimina = ref(false);
const mostraModaleImpostazioni = ref(false);
const invioAzioneInCorso = ref(false);
const indiceLightbox = ref<number | null>(null);
const immagineLightbox = computed<AllegatoItem | null>(() => {
    if (indiceLightbox.value === null) return null;
    return immaginiStudio.value[indiceLightbox.value] ?? null;
});
const lightboxAperto = computed(() => immagineLightbox.value !== null);

function apriLightbox(allegato: AllegatoItem) {
    const idx = immaginiStudio.value.findIndex((item) => item.id === allegato.id);
    if (idx >= 0) {
        indiceLightbox.value = idx;
    }
}

function chiudiLightbox() {
    indiceLightbox.value = null;
}

function immaginePrecedente() {
    const totale = immaginiStudio.value.length;
    if (indiceLightbox.value === null || totale <= 1) return;
    indiceLightbox.value = (indiceLightbox.value - 1 + totale) % totale;
}

function immagineSuccessiva() {
    const totale = immaginiStudio.value.length;
    if (indiceLightbox.value === null || totale <= 1) return;
    indiceLightbox.value = (indiceLightbox.value + 1) % totale;
}

function gestisciTastieraLightbox(event: KeyboardEvent) {
    if (!lightboxAperto.value) return;
    if (event.key === 'Escape') {
        event.preventDefault();
        chiudiLightbox();
    } else if (event.key === 'ArrowLeft') {
        event.preventDefault();
        immaginePrecedente();
    } else if (event.key === 'ArrowRight') {
        event.preventDefault();
        immagineSuccessiva();
    }
}

watch(
    () => immaginiStudio.value.length,
    (totale) => {
        if (indiceLightbox.value === null) return;
        if (totale === 0) {
            indiceLightbox.value = null;
        } else if (indiceLightbox.value >= totale) {
            indiceLightbox.value = totale - 1;
        }
    }
);

watch(lightboxAperto, (aperto) => {
    if (typeof window === 'undefined') return;
    if (aperto) {
        window.addEventListener('keydown', gestisciTastieraLightbox);
        document.body.style.overflow = 'hidden';
    } else {
        window.removeEventListener('keydown', gestisciTastieraLightbox);
        document.body.style.overflow = '';
    }
});

onBeforeUnmount(() => {
    if (typeof window === 'undefined') return;
    window.removeEventListener('keydown', gestisciTastieraLightbox);
    document.body.style.overflow = '';
});

function chiudiModaleImpostazioni() {
    ripristinaImpostazioni();
    mostraModaleImpostazioni.value = false;
}

watch(mostraModaleImpostazioni, (aperta) => {
    if (!aperta) {
        ripristinaImpostazioni();
    }
});

function etichettaMime(mime: string): string {
    if (mime === 'application/pdf') return 'PDF';
    if (mime === 'image/jpeg') return 'JPG';
    if (mime === 'image/png') return 'PNG';
    if (mime === 'image/webp') return 'WebP';
    return mime;
}

function formattaDimensione(bytes: number): string {
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1).replace('.', ',')} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(2).replace('.', ',')} MB`;
}

function formattaData(iso: string | null): string {
    if (!iso) return '';
    const d = new Date(iso);
    if (Number.isNaN(d.getTime())) return iso;
    return d.toLocaleDateString('it-IT', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
}

function inviaCaricamento() {
    if (uploadForm.allegati.length === 0) return;
    const url = route(`${props.porta}.${props.tipo}.allegati.store`, props.elementoId);
    uploadForm.post(url, {
        forceFormData: true,
        ...VISITA_PARZIALE,
        onSuccess: () => {
            uploadForm.reset('allegati');
        },
        onError: () => {
            if (props.senzaCard) {
                uploadForm.allegati = [];
            }
        },
    });
}

function apriSelettoreFile() {
    if (!props.config.puo_caricare || props.config.rimasti <= 0 || inPreparazioneDiretta.value || uploadForm.processing) {
        return;
    }
    inputFileDirettoRef.value?.click();
}

async function onSelezionaFileDiretti(event: Event) {
    const target = event.target as HTMLInputElement;
    const files = target.files;
    try {
        if (!files || files.length === 0 || props.config.rimasti <= 0) {
            return;
        }
        const daTrattare = Array.from(files).slice(0, props.config.rimasti);
        if (daTrattare.length === 0) {
            return;
        }

        uploadForm.clearErrors();
        inPreparazioneDiretta.value = true;
        const preparati: File[] = [];
        try {
            for (const f of daTrattare) {
                preparati.push(await preparaImmagine(f, { scattata: false }));
            }
        } finally {
            inPreparazioneDiretta.value = false;
        }

        uploadForm.allegati = preparati;
        inviaCaricamento();
    } finally {
        try {
            target.value = '';
        } catch {
            // ignora
        }
    }
}

function salvaImpostazioni() {
    const url = route(`admin.${props.tipo}.allegati.impostazioni`, props.elementoId);
    settingsForm.patch(url, {
        ...VISITA_BREVE,
        onSuccess: () => {
            mostraModaleImpostazioni.value = false;
        },
    });
}

function avviaRinomina(allegato: AllegatoItem) {
    idInModifica.value = allegato.id;
    nomeInModifica.value = allegato.nome;
    erroreRinomina.value = null;
}

function annullaRinomina() {
    idInModifica.value = null;
    nomeInModifica.value = '';
    erroreRinomina.value = null;
}

function salvaRinomina(allegato: AllegatoItem) {
    const pulito = nomeInModifica.value.trim();
    if (!pulito) return;
    erroreRinomina.value = null;
    invioAzioneInCorso.value = true;
    router.patch(
        route(`${props.porta}.allegati.update`, allegato.id),
        { nome: pulito },
        {
            ...VISITA_BREVE,
            onSuccess: () => {
                idInModifica.value = null;
                nomeInModifica.value = '';
                erroreRinomina.value = null;
            },
            onError: (errors: Record<string, string>) => {
                erroreRinomina.value = errors.nome ?? errors.name ?? Object.values(errors)[0] ?? null;
            },
            onFinish: () => {
                invioAzioneInCorso.value = false;
            },
        }
    );
}

function approvaAllegato(allegato: AllegatoItem) {
    invioAzioneInCorso.value = true;
    router.post(
        route('admin.allegati.approva', allegato.id),
        {},
        {
            ...VISITA_BREVE,
            onFinish: () => {
                invioAzioneInCorso.value = false;
            },
        }
    );
}

function chiediElimina(allegato: AllegatoItem) {
    allegatoDaEliminare.value = allegato;
    mostraConfermaElimina.value = true;
}

defineExpose({
    apriImpostazioni: () => {
        mostraModaleImpostazioni.value = true;
    },
    apriSelettoreFile,
    toggleCaricamento: apriSelettoreFile,
});

function confermaElimina() {
    if (!allegatoDaEliminare.value) return;
    const id = allegatoDaEliminare.value.id;
    invioAzioneInCorso.value = true;
    router.delete(route(`${props.porta}.allegati.destroy`, id), {
        ...VISITA_BREVE,
        onFinish: () => {
            invioAzioneInCorso.value = false;
            mostraConfermaElimina.value = false;
            allegatoDaEliminare.value = null;
        },
    });
}
</script>

<template>
    <component :is="senzaCard ? 'div' : Card" :class="senzaCard ? 'space-y-4' : 'shadow-none'">
        <!-- Una linea sottile sotto l'intestazione, come la card del testo, e 16 px sotto (decisione 469) -->
        <CardHeader
            v-if="!senzaCard"
            data-intestazione-allegati
            class="pb-4 border-b border-slate-100 dark:border-slate-800"
        >
            <div class="flex flex-wrap items-center justify-between gap-2">
                <CardTitle class="text-base font-semibold flex items-center gap-2">
                    <Files class="h-4 w-4 text-muted-foreground" />
                    <span>{{ trans('allegati.title') }}</span>
                    <Badge variant="secondary" class="tabular-nums">
                        {{ totaleAllegati }} / {{ config.massimo }}
                    </Badge>
                </CardTitle>

                <!-- Riepilogo impostazioni e pulsante modale (solo pannello se puo_impostare) -->
                <div v-if="porta === 'admin' && config.puo_impostare" class="flex flex-wrap items-center gap-1.5 sm:gap-2">
                    <!-- Badge accesso -->
                    <Badge variant="outline" class="text-xs font-normal">
                        {{ etichettaAccessoConfig }}
                    </Badge>

                    <!-- Badge moderazione -->
                    <Badge
                        v-if="config.moderati"
                        variant="secondary"
                        class="bg-amber-500/15 text-amber-700 dark:text-amber-300 border-amber-500/30 text-xs font-normal whitespace-nowrap"
                    >
                        {{ trans('allegati.settings.moderation_label') }}
                    </Badge>

                    <!-- Pulsante impostazioni -->
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        class="h-7 px-2 sm:px-2.5 text-xs gap-1.5 shrink-0"
                        :aria-label="trans('allegati.settings.title')"
                        :title="trans('allegati.settings.title')"
                        @click="mostraModaleImpostazioni = true"
                    >
                        <Settings2 class="h-3.5 w-3.5 text-muted-foreground" />
                        <span class="hidden sm:inline">{{ trans('allegati.settings.title') }}</span>
                    </Button>
                </div>
            </div>
        </CardHeader>

        <!-- Riga sintetica pulita in modalità integrata (senzaCard: Carica e Impostazioni stanno nella barra dei tab) -->
        <div v-else class="flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground">
            <input
                v-if="config.puo_caricare"
                ref="inputFileDirettoRef"
                type="file"
                multiple
                :accept="acceptAttr"
                data-input-caricamento-diretto
                class="hidden"
                :disabled="config.rimasti <= 0 || inPreparazioneDiretta || uploadForm.processing"
                @change="onSelezionaFileDiretti"
            />
            <span>
                Accesso:
                <strong class="font-medium text-foreground">{{ etichettaAccessoConfig }}</strong>
                <template v-if="config.moderati"> · Moderati</template>
            </span>
            <span class="tabular-nums">
                Max {{ config.limite_file }}<template v-if="config.formati?.length"> · {{ config.formati.map((f) => f.toUpperCase()).join(', ') }}</template>
            </span>
        </div>

        <component :is="senzaCard ? 'div' : CardContent" :class="senzaCard ? 'space-y-4' : 'space-y-4 pt-4'">
            <!-- Stato di caricamento diretto e relativi errori in modalità integrata -->
            <div
                v-if="senzaCard && (inPreparazioneDiretta || uploadForm.processing)"
                role="status"
                data-stato-caricamento-diretto
                class="flex items-center gap-2 rounded-lg border border-border bg-muted/40 px-3 py-2 text-xs text-muted-foreground"
            >
                <Loader2 class="size-3.5 shrink-0 animate-spin" aria-hidden="true" />
                <span>{{ inPreparazioneDiretta ? trans('allegati.upload.preparing') : trans('allegati.upload.uploading') }}</span>
            </div>

            <p
                v-if="senzaCard && erroreCaricamento"
                role="alert"
                data-errore-caricamento-diretto
                class="rounded-lg border border-destructive/30 bg-destructive/5 px-3 py-2 text-xs text-destructive"
            >
                {{ erroreCaricamento }}
            </p>

            <!-- Elenco allegati -->
            <div
                v-if="allegati.length === 0 && senzaCard"
                class="flex flex-col items-center justify-center rounded-xl border border-dashed border-border px-6 py-8 text-center"
            >
                <div class="mb-3 flex size-10 items-center justify-center rounded-xl border border-border bg-card text-muted-foreground shadow-2xs">
                    <FileText class="size-5" aria-hidden="true" />
                </div>
                <p class="text-sm font-semibold text-foreground">{{ trans('allegati.empty') }}</p>
                <p class="mt-1 max-w-md text-xs leading-relaxed text-muted-foreground">{{ trans('allegati.empty_element_description') }}</p>
            </div>

            <Empty v-else-if="allegati.length === 0" class="border border-dashed py-8">
                <EmptyHeader>
                    <EmptyMedia variant="icon" class="bg-slate-50/50 dark:bg-slate-800/50 text-slate-500">
                        <Files class="w-6 h-6" />
                    </EmptyMedia>
                    <EmptyTitle>{{ trans('allegati.empty') }}</EmptyTitle>
                    <EmptyDescription>{{ trans('allegati.empty_element_description') }}</EmptyDescription>
                </EmptyHeader>
            </Empty>

            <!-- Stile studio (senzaCard): griglia miniature foto 2/3 colonne + righe pulite documenti -->
            <div v-else-if="senzaCard" class="space-y-3.5">
                <div v-if="immaginiStudio.length > 0" class="grid grid-cols-2 gap-2.5 sm:grid-cols-3">
                    <article
                        v-for="allegato in immaginiStudio"
                        :key="allegato.id"
                        class="flex flex-col overflow-hidden rounded-xl border"
                        :class="
                            allegato.stato === 'in_attesa'
                                ? 'border-amber-200 bg-amber-50/50 dark:border-amber-800/60 dark:bg-amber-950/20'
                                : 'border-border bg-card'
                        "
                    >
                        <button
                            type="button"
                            data-apri-lightbox
                            :aria-label="`${trans('allegati.actions.open')} ${allegato.nome}`"
                            class="group relative block h-24 w-full cursor-zoom-in overflow-hidden bg-muted text-left"
                            @click="apriLightbox(allegato)"
                        >
                            <img
                                :src="allegato.url_apri"
                                :alt="allegato.nome"
                                class="h-full w-full object-cover transition-transform duration-200 group-hover:scale-[1.03]"
                                loading="lazy"
                            />
                            <span
                                v-if="allegato.stato === 'in_attesa'"
                                class="absolute top-1.5 left-1.5 rounded-md border border-amber-200 bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-800 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-300"
                            >
                                {{ trans('allegati.pending_badge') }}
                            </span>
                        </button>

                        <div class="flex flex-1 flex-col justify-between gap-2 p-2.5">
                            <div v-if="idInModifica === allegato.id" class="space-y-1.5" data-rinomina-immagine>
                                <Input
                                    v-model="nomeInModifica"
                                    type="text"
                                    maxlength="255"
                                    class="h-7 text-xs"
                                    :aria-label="trans('allegati.actions.rename')"
                                    @keyup.enter="salvaRinomina(allegato)"
                                    @keyup.esc="annullaRinomina"
                                />
                                <p v-if="erroreRinomina" class="text-xs text-destructive">
                                    {{ erroreRinomina }}
                                </p>
                                <div class="flex items-center justify-end gap-1">
                                    <button
                                        type="button"
                                        data-azione="annulla-rinomina"
                                        class="inline-flex h-6 cursor-pointer items-center gap-1 rounded-md border border-border bg-card px-2 text-xs font-medium text-foreground transition-colors hover:bg-muted/60"
                                        @click="annullaRinomina"
                                    >
                                        <X class="size-3 shrink-0" aria-hidden="true" />
                                        <span>{{ trans('allegati.actions.cancel') }}</span>
                                    </button>
                                    <button
                                        type="button"
                                        data-azione="salva-rinomina"
                                        :disabled="invioAzioneInCorso"
                                        class="inline-flex h-6 cursor-pointer items-center gap-1 rounded-md bg-neutral-950 px-2 text-xs font-medium text-white transition-colors hover:bg-neutral-800 disabled:opacity-50 dark:bg-white dark:text-neutral-950"
                                        @click="salvaRinomina(allegato)"
                                    >
                                        <Check class="size-3 shrink-0" aria-hidden="true" />
                                        <span>{{ trans('allegati.actions.save_name') }}</span>
                                    </button>
                                </div>
                            </div>

                            <template v-else>
                                <div class="min-w-0">
                                    <p class="truncate text-xs font-medium text-foreground" :title="allegato.nome">
                                        {{ allegato.nome }}
                                    </p>
                                    <p class="truncate text-xs text-muted-foreground tabular-nums">
                                        {{ allegato.autore }} · {{ formattaDimensione(allegato.dimensione) }}
                                    </p>
                                </div>
                                <div class="flex items-center justify-between gap-1">
                                    <button
                                        v-if="porta === 'admin' && allegato.puo_approvare && allegato.stato === 'in_attesa'"
                                        type="button"
                                        :disabled="invioAzioneInCorso"
                                        class="inline-flex h-6 cursor-pointer items-center gap-1 rounded-md bg-neutral-950 px-2 text-xs font-medium text-white transition-colors hover:bg-neutral-800 dark:bg-white dark:text-neutral-950"
                                        @click="approvaAllegato(allegato)"
                                    >
                                        <Check class="size-3" aria-hidden="true" />
                                        <span>{{ trans('allegati.actions.approve') }}</span>
                                    </button>
                                    <button
                                        v-else
                                        type="button"
                                        class="inline-flex h-6 cursor-pointer items-center gap-1 rounded-md border border-border bg-card px-2 text-xs font-medium text-foreground transition-colors hover:bg-muted/60"
                                        @click="apriLightbox(allegato)"
                                    >
                                        <Maximize2 class="size-3" aria-hidden="true" />
                                        <span>{{ trans('allegati.actions.open') }}</span>
                                    </button>

                                    <div class="flex items-center gap-1">
                                        <button
                                            v-if="allegato.puo_modificare"
                                            type="button"
                                            data-azione="rinomina-immagine"
                                            :title="trans('allegati.actions.rename')"
                                            :aria-label="trans('allegati.actions.rename')"
                                            class="inline-flex size-6 cursor-pointer items-center justify-center rounded-md border border-border bg-card text-muted-foreground transition-colors hover:bg-muted/60 hover:text-foreground"
                                            @click="avviaRinomina(allegato)"
                                        >
                                            <Pencil class="size-3" aria-hidden="true" />
                                        </button>

                                        <button
                                            v-if="allegato.puo_eliminare"
                                            type="button"
                                            :disabled="invioAzioneInCorso"
                                            :title="trans('allegati.actions.delete')"
                                            :aria-label="trans('allegati.actions.delete')"
                                            class="inline-flex size-6 cursor-pointer items-center justify-center rounded-md border border-border bg-card text-muted-foreground transition-colors hover:bg-muted/60 hover:text-foreground"
                                            @click="chiediElimina(allegato)"
                                        >
                                            <Trash2 class="size-3" aria-hidden="true" />
                                        </button>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </article>
                </div>

                <div v-if="documentiStudio.length > 0" class="space-y-2">
                    <div
                        v-for="allegato in documentiStudio"
                        :key="allegato.id"
                        class="flex items-center justify-between gap-2.5 rounded-xl border px-3 py-2"
                        :class="
                            allegato.stato === 'in_attesa'
                                ? 'border-amber-200 bg-amber-50/50 dark:border-amber-800/60 dark:bg-amber-950/20'
                                : 'border-border bg-card'
                        "
                    >
                        <div v-if="idInModifica === allegato.id" class="w-full space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <Input
                                    v-model="nomeInModifica"
                                    type="text"
                                    maxlength="255"
                                    class="h-8 min-w-[180px] flex-1 text-sm"
                                    @keyup.enter="salvaRinomina(allegato)"
                                />
                                <Button type="button" size="sm" class="h-8" :disabled="invioAzioneInCorso" @click="salvaRinomina(allegato)">
                                    <Check class="mr-1 h-3.5 w-3.5" />
                                    {{ trans('allegati.actions.save_name') }}
                                </Button>
                                <Button type="button" size="sm" variant="ghost" class="h-8" @click="annullaRinomina">
                                    <X class="mr-1 h-3.5 w-3.5" />
                                    {{ trans('allegati.actions.cancel') }}
                                </Button>
                            </div>
                            <p v-if="erroreRinomina" class="text-xs text-destructive">{{ erroreRinomina }}</p>
                        </div>

                        <template v-else>
                            <div class="flex min-w-0 items-center gap-2.5">
                                <div class="flex size-8 shrink-0 items-center justify-center rounded-lg border border-border bg-muted/40 text-muted-foreground">
                                    <FileText class="size-4" aria-hidden="true" />
                                </div>
                                <div class="min-w-0">
                                    <p class="truncate text-[13px] font-medium text-foreground" :title="allegato.nome">
                                        {{ allegato.nome }}
                                    </p>
                                    <p class="truncate text-xs text-muted-foreground tabular-nums">
                                        {{ formattaDimensione(allegato.dimensione) }} · {{ allegato.autore }}<template v-if="allegato.caricato_il"> · {{ formattaData(allegato.caricato_il) }}</template><template v-if="allegato.stato === 'in_attesa'"> · <span class="font-medium text-amber-700 dark:text-amber-400">{{ trans('allegati.pending_badge') }}</span></template>
                                    </p>
                                </div>
                            </div>

                            <div class="flex shrink-0 items-center gap-1.5">
                                <button
                                    v-if="porta === 'admin' && allegato.puo_approvare && allegato.stato === 'in_attesa'"
                                    type="button"
                                    :disabled="invioAzioneInCorso"
                                    class="inline-flex h-7 cursor-pointer items-center gap-1 rounded-md bg-neutral-950 px-2.5 text-xs font-medium text-white transition-colors hover:bg-neutral-800 dark:bg-white dark:text-neutral-950"
                                    @click="approvaAllegato(allegato)"
                                >
                                    <Check class="size-3.5" aria-hidden="true" />
                                    <span>{{ trans('allegati.actions.approve') }}</span>
                                </button>
                                <a
                                    v-else
                                    :href="allegato.url_scarica"
                                    :title="trans('allegati.actions.download')"
                                    :aria-label="trans('allegati.actions.download')"
                                    class="inline-flex size-7 items-center justify-center rounded-md border border-border bg-card text-foreground transition-colors hover:bg-muted/60"
                                >
                                    <Download class="size-3.5" aria-hidden="true" />
                                </a>
                                <button
                                    v-if="allegato.puo_modificare"
                                    type="button"
                                    :title="trans('allegati.actions.rename')"
                                    :aria-label="trans('allegati.actions.rename')"
                                    class="inline-flex size-7 cursor-pointer items-center justify-center rounded-md border border-border bg-card text-foreground transition-colors hover:bg-muted/60"
                                    @click="avviaRinomina(allegato)"
                                >
                                    <Pencil class="size-3.5" aria-hidden="true" />
                                </button>
                                <button
                                    v-if="allegato.puo_eliminare"
                                    type="button"
                                    :disabled="invioAzioneInCorso"
                                    :title="trans('allegati.actions.delete')"
                                    :aria-label="trans('allegati.actions.delete')"
                                    class="inline-flex size-7 cursor-pointer items-center justify-center rounded-md border border-border bg-card text-foreground transition-colors hover:bg-muted/60"
                                    @click="chiediElimina(allegato)"
                                >
                                    <Trash2 class="size-3.5" aria-hidden="true" />
                                </button>
                            </div>
                        </template>
                    </div>
                </div>
            </div>

            <ul v-else class="divide-y rounded-lg border max-h-96 overflow-y-auto">
                <li
                    v-for="allegato in allegati"
                    :key="allegato.id"
                    class="flex flex-col gap-2.5 p-3.5"
                >
                    <div class="min-w-0 w-full space-y-1">
                        <div v-if="idInModifica === allegato.id" class="space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <Input
                                    v-model="nomeInModifica"
                                    type="text"
                                    maxlength="255"
                                    class="h-8 text-sm flex-1 min-w-[200px]"
                                    @keyup.enter="salvaRinomina(allegato)"
                                />
                                <Button
                                    type="button"
                                    size="sm"
                                    class="h-8"
                                    :disabled="invioAzioneInCorso"
                                    @click="salvaRinomina(allegato)"
                                >
                                    <Check class="h-3.5 w-3.5 mr-1" />
                                    {{ trans('allegati.actions.save_name') }}
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="ghost"
                                    class="h-8"
                                    @click="annullaRinomina"
                                >
                                    <X class="h-3.5 w-3.5 mr-1" />
                                    {{ trans('allegati.actions.cancel') }}
                                </Button>
                            </div>
                            <p v-if="erroreRinomina" class="text-xs text-destructive">
                                {{ erroreRinomina }}
                            </p>
                        </div>

                        <div v-else class="flex flex-wrap items-center gap-2">
                            <FileText
                                v-if="allegato.mime_type === 'application/pdf'"
                                class="h-4 w-4 shrink-0 text-muted-foreground"
                            />
                            <ImageIcon
                                v-else
                                class="h-4 w-4 shrink-0 text-muted-foreground"
                            />
                            <span class="font-medium text-sm break-words">{{ allegato.nome }}</span>
                            <Badge variant="outline" class="text-xs">
                                {{ etichettaMime(allegato.mime_type) }}
                            </Badge>
                            <Badge
                                v-if="allegato.stato === 'in_attesa'"
                                variant="secondary"
                                class="bg-amber-500/15 text-amber-700 dark:text-amber-300 border-amber-500/30 text-xs"
                            >
                                {{ trans('allegati.pending_badge') }}
                            </Badge>
                        </div>

                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground tabular-nums">
                            <span>{{ formattaDimensione(allegato.dimensione) }}</span>
                            <span>•</span>
                            <span>{{ allegato.autore }}</span>
                            <template v-if="allegato.caricato_il">
                                <span>•</span>
                                <span>{{ formattaData(allegato.caricato_il) }}</span>
                            </template>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-1.5 pt-0.5">
                        <Button as-child variant="outline" size="sm" class="h-7 px-2 text-xs">
                            <a :href="allegato.url_apri" target="_blank" rel="noopener">
                                <ExternalLink class="h-3 w-3 mr-1" />
                                {{ trans('allegati.actions.open') }}
                            </a>
                        </Button>

                        <Button as-child variant="outline" size="sm" class="h-7 px-2 text-xs">
                            <a :href="allegato.url_scarica">
                                <Download class="h-3 w-3 mr-1" />
                                {{ trans('allegati.actions.download') }}
                            </a>
                        </Button>

                        <Button
                            v-if="porta === 'admin' && allegato.puo_approvare && allegato.stato === 'in_attesa'"
                            type="button"
                            variant="outline"
                            size="sm"
                            class="h-7 px-2 text-xs text-emerald-600 dark:text-emerald-400 hover:text-emerald-700 dark:hover:text-emerald-300 hover:bg-emerald-50 dark:hover:bg-emerald-950/30"
                            :disabled="invioAzioneInCorso"
                            @click="approvaAllegato(allegato)"
                        >
                            <Check class="h-3 w-3 mr-1" />
                            {{ trans('allegati.actions.approve') }}
                        </Button>

                        <Button
                            v-if="allegato.puo_modificare && idInModifica !== allegato.id"
                            type="button"
                            variant="outline"
                            size="sm"
                            class="h-7 px-2 text-xs"
                            @click="avviaRinomina(allegato)"
                        >
                            <Pencil class="h-3 w-3 mr-1" />
                            {{ trans('allegati.actions.rename') }}
                        </Button>

                        <Button
                            v-if="allegato.puo_eliminare"
                            type="button"
                            variant="outline"
                            size="sm"
                            class="h-7 px-2 text-xs text-destructive hover:text-destructive hover:bg-destructive/10"
                            :disabled="invioAzioneInCorso"
                            @click="chiediElimina(allegato)"
                        >
                            <Trash2 class="h-3 w-3 mr-1" />
                            {{ trans('allegati.actions.delete') }}
                        </Button>
                    </div>
                </li>
            </ul>

            <p v-if="nonVisibili > 0" data-allegati-non-visibili class="text-xs text-muted-foreground">
                {{ transChoice('allegati.counter.hidden', allegati.length, { visibili: String(allegati.length), totale: String(totaleAllegati) }) }}
            </p>

            <!-- Modulo di caricamento (solo nella vista classica; in modalità senzaCard il pulsante «Carica» apre direttamente il selettore file) -->
            <!-- Senza la linea sopra, come il fondo del riquadro dei commenti (decisione 464) -->
            <div v-if="config.puo_caricare && !senzaCard" data-caricamento>
                <p v-if="config.rimasti <= 0" class="text-xs text-muted-foreground tabular-nums">
                    {{ transChoice('allegati.upload.no_slots', config.massimo, { massimo: String(config.massimo) }) }}
                </p>

                <form v-else class="space-y-3" @submit.prevent="inviaCaricamento">
                    <AllegatiCampoModuli
                        v-model="uploadForm.allegati"
                        :massimo="config.massimo"
                        :rimasti="config.rimasti"
                        :limite-file="config.limite_file"
                        :formati="config.formati"
                        :error="erroreCaricamento"
                        aspetto="zona"
                    />

                    <div v-if="uploadForm.allegati.length > 0" class="flex justify-end">
                        <Button type="submit" size="sm" :disabled="uploadForm.processing">
                            {{
                                uploadForm.processing
                                    ? trans('allegati.upload.uploading')
                                    : trans('allegati.upload.button')
                            }}
                        </Button>
                    </div>
                </form>
            </div>
        </component>
    </component>

    <Dialog v-model:open="mostraConfermaElimina">
        <DialogContent>
            <DialogHeader class="text-left">
                <DialogTitle>{{ trans('allegati.confirm_delete.title') }}</DialogTitle>
                <DialogDescription>
                    {{
                        trans('allegati.confirm_delete.description', {
                            nome: allegatoDaEliminare?.nome ?? '',
                        })
                    }}
                </DialogDescription>
            </DialogHeader>
            <div :class="FILA_PULSANTI">
                <button type="button" :class="PULSANTE_ROSSO" :disabled="invioAzioneInCorso" @click="confermaElimina">
                    <Trash2 :class="ICONA" aria-hidden="true" />
                    <span>{{ trans('allegati.actions.delete') }}</span>
                </button>
                <button type="button" :class="PULSANTE_CHIARO" @click="mostraConfermaElimina = false">
                    <X :class="ICONA" aria-hidden="true" />
                    <span>{{ trans('allegati.actions.cancel') }}</span>
                </button>
            </div>
        </DialogContent>
    </Dialog>

    <!-- Modale Impostazioni allegati per l'elemento -->
    <Dialog v-model:open="mostraModaleImpostazioni">
        <DialogContent class="sm:max-w-md" @open-auto-focus.prevent>
            <DialogHeader class="text-left">
                <DialogTitle class="flex items-center gap-2">
                    <Settings2 class="h-4 w-4 text-muted-foreground" />
                    <span>{{ trans('allegati.settings.title') }}</span>
                </DialogTitle>
                <DialogDescription>
                    {{ trans('allegati.settings.dialog_description') }}
                </DialogDescription>
            </DialogHeader>

            <div class="space-y-4 py-2">
                <div class="space-y-1.5">
                    <div class="flex items-center gap-1.5">
                        <span class="inline-flex items-center gap-1.5">
                            <span class="text-xs font-medium text-slate-700 dark:text-slate-300">{{ trans('allegati.settings.access_label') }}</span>
                            <SuggerimentoDellaI
                                :titolo="trans('allegati.settings.access_label')"
                                :testo="`${trans('allegati.settings.access_aperti')}: ${trans('allegati.settings.hint_aperti')} ${trans('allegati.settings.access_consultazione')}: ${trans('allegati.settings.hint_consultazione')} ${trans('allegati.settings.access_riservati')}: ${trans('allegati.settings.hint_riservati')}`"
                                lato="bottom"
                            >
                                <ul class="space-y-1.5">
                                    <li><strong class="font-semibold">{{ trans('allegati.settings.access_aperti') }}:</strong> {{ trans('allegati.settings.hint_aperti') }}</li>
                                    <li><strong class="font-semibold">{{ trans('allegati.settings.access_consultazione') }}:</strong> {{ trans('allegati.settings.hint_consultazione') }}</li>
                                    <li><strong class="font-semibold">{{ trans('allegati.settings.access_riservati') }}:</strong> {{ trans('allegati.settings.hint_riservati') }}</li>
                                </ul>
                            </SuggerimentoDellaI>
                        </span>
                    </div>
                    <Select v-model="settingsForm.allegati_accesso">
                        <SelectTrigger class="w-full h-9 text-xs bg-background">
                            <SelectValue>{{ etichettaAccessoSelezionato }}</SelectValue>
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="aperti">
                                {{ trans('allegati.settings.access_aperti') }}
                            </SelectItem>
                            <SelectItem value="consultazione">
                                {{ trans('allegati.settings.access_consultazione') }}
                            </SelectItem>
                            <SelectItem value="riservati">
                                {{ trans('allegati.settings.access_riservati') }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </div>

                <div class="rounded-lg border bg-muted/20 p-3 space-y-2">
                    <div class="flex items-center justify-between gap-3">
                        <label for="switch-moderazione" class="text-xs font-medium text-slate-700 dark:text-slate-300 cursor-pointer">
                            {{ trans('allegati.settings.moderation_label') }}
                        </label>
                        <Switch id="switch-moderazione" v-model="settingsForm.allegati_moderati" size="sm" />
                    </div>
                    <p class="text-[11px] text-muted-foreground leading-relaxed">
                        {{ trans('allegati.settings.moderation_hint') }}
                    </p>
                </div>
            </div>

            <div :class="FILA_PULSANTI">
                <button type="button" :class="PULSANTE_SCURO" :disabled="settingsForm.processing" @click="salvaImpostazioni">
                    <Check :class="ICONA" aria-hidden="true" />
                    <span>{{ trans('allegati.actions.save_settings') }}</span>
                </button>
                <button type="button" :class="PULSANTE_CHIARO" @click="chiudiModaleImpostazioni">
                    <X :class="ICONA" aria-hidden="true" />
                    <span>{{ trans('allegati.actions.cancel') }}</span>
                </button>
            </div>
        </DialogContent>
    </Dialog>

    <!-- Lightbox a schermo intero per le immagini allegate -->
    <Teleport to="body">
        <div
            v-if="immagineLightbox"
            data-lightbox-immagini
            role="dialog"
            aria-modal="true"
            :aria-label="immagineLightbox.nome"
            class="fixed inset-0 z-50 flex flex-col bg-black/90 text-white backdrop-blur-xs"
            @click.self="chiudiLightbox"
        >
            <!-- Barra superiore con nome, contatore e azioni rapide -->
            <div class="flex items-center justify-between gap-3 border-b border-white/10 px-4 py-3">
                <div class="min-w-0">
                    <div class="flex items-center gap-2">
                        <p class="truncate text-sm font-semibold text-white" :title="immagineLightbox.nome">
                            {{ immagineLightbox.nome }}
                        </p>
                        <span
                            v-if="immagineLightbox.stato === 'in_attesa'"
                            class="shrink-0 rounded-md border border-amber-400/40 bg-amber-500/20 px-2 py-0.5 text-xs font-medium text-amber-200"
                        >
                            {{ trans('allegati.pending_badge') }}
                        </span>
                    </div>
                    <p class="mt-0.5 truncate text-xs text-white/70 tabular-nums">
                        <template v-if="immaginiStudio.length > 1">{{ (indiceLightbox ?? 0) + 1 }} / {{ immaginiStudio.length }} · </template>
                        {{ immagineLightbox.autore }} · {{ formattaDimensione(immagineLightbox.dimensione) }}
                    </p>
                </div>

                <div class="flex shrink-0 items-center gap-1.5">
                    <button
                        v-if="porta === 'admin' && immagineLightbox.puo_approvare && immagineLightbox.stato === 'in_attesa'"
                        type="button"
                        :disabled="invioAzioneInCorso"
                        class="inline-flex h-[30px] cursor-pointer items-center gap-1.5 rounded-lg bg-white px-2.5 text-xs font-semibold text-neutral-950 transition-colors hover:bg-neutral-200 disabled:opacity-50"
                        @click="approvaAllegato(immagineLightbox)"
                    >
                        <Check class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>{{ trans('allegati.actions.approve') }}</span>
                    </button>

                    <a
                        :href="immagineLightbox.url_scarica"
                        class="inline-flex h-[30px] items-center gap-1.5 rounded-lg border border-white/15 bg-white/10 px-2.5 text-xs font-medium text-white transition-colors hover:bg-white/20"
                        :title="trans('allegati.actions.download')"
                        :aria-label="trans('allegati.actions.download')"
                    >
                        <Download class="size-3.5 shrink-0" aria-hidden="true" />
                        <span class="hidden sm:inline">{{ trans('allegati.actions.download') }}</span>
                    </a>

                    <a
                        :href="immagineLightbox.url_apri"
                        target="_blank"
                        rel="noopener"
                        class="inline-flex size-[30px] items-center justify-center rounded-lg border border-white/15 bg-white/10 text-white transition-colors hover:bg-white/20"
                        :title="trans('allegati.actions.open')"
                        :aria-label="trans('allegati.actions.open')"
                    >
                        <ExternalLink class="size-3.5 shrink-0" aria-hidden="true" />
                    </a>

                    <button
                        type="button"
                        data-azione="chiudi-lightbox"
                        aria-label="Chiudi anteprima"
                        title="Chiudi (Esc)"
                        class="inline-flex size-[30px] cursor-pointer items-center justify-center rounded-lg border border-white/15 bg-white/10 text-white transition-colors hover:bg-white/20"
                        @click="chiudiLightbox"
                    >
                        <X class="size-4 shrink-0" aria-hidden="true" />
                    </button>
                </div>
            </div>

            <!-- Area centrale con immagine e frecce di navigazione -->
            <div
                class="relative flex min-h-0 flex-1 items-center justify-center p-4 sm:p-8"
                @click.self="chiudiLightbox"
            >
                <button
                    v-if="immaginiStudio.length > 1"
                    type="button"
                    data-azione="lightbox-precedente"
                    aria-label="Immagine precedente"
                    class="absolute left-3 z-10 inline-flex size-9 cursor-pointer items-center justify-center rounded-full border border-white/15 bg-black/55 text-white transition-colors hover:bg-black/80 sm:left-5"
                    @click="immaginePrecedente"
                >
                    <ChevronLeft class="size-5" aria-hidden="true" />
                </button>

                <img
                    :src="immagineLightbox.url_apri"
                    :alt="immagineLightbox.nome"
                    class="max-h-full max-w-full rounded-lg object-contain shadow-2xl select-none"
                />

                <button
                    v-if="immaginiStudio.length > 1"
                    type="button"
                    data-azione="lightbox-successiva"
                    aria-label="Immagine successiva"
                    class="absolute right-3 z-10 inline-flex size-9 cursor-pointer items-center justify-center rounded-full border border-white/15 bg-black/55 text-white transition-colors hover:bg-black/80 sm:right-5"
                    @click="immagineSuccessiva"
                >
                    <ChevronRight class="size-5" aria-hidden="true" />
                </button>
            </div>

            <!-- Barra miniature in basso quando ci sono più foto -->
            <div
                v-if="immaginiStudio.length > 1"
                class="flex items-center justify-center gap-2 overflow-x-auto border-t border-white/10 px-4 py-2.5"
            >
                <button
                    v-for="(foto, idx) in immaginiStudio"
                    :key="foto.id"
                    type="button"
                    :aria-label="foto.nome"
                    class="relative h-10 w-14 shrink-0 cursor-pointer overflow-hidden rounded-md border transition-all"
                    :class="
                        idx === indiceLightbox
                            ? 'border-white ring-2 ring-white/80'
                            : 'border-white/20 opacity-60 hover:opacity-100'
                    "
                    @click="indiceLightbox = idx"
                >
                    <img :src="foto.url_apri" :alt="foto.nome" class="h-full w-full object-cover" />
                </button>
            </div>
        </div>
    </Teleport>
</template>

