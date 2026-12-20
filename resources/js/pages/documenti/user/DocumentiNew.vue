<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * «Carica documento» del condòmino con i permessi in più, nella forma di «Carica documento» dello studio (decisione 1547 (3)):
 * in alto «‹ cartella» e «Guida», i campi in riquadri, «Salva» e «Annulla» in fondo. I campi sono quelli di prima
 * (`Documento/Utenti/CreateDocumentoRequest`): il nome, la descrizione, il PDF, i condomini, le cartelle e «Documento privato».
 * Niente persone a cui indirizzarlo né pubblicazione: l'approvazione la decide il server dai permessi.
 *
 * Si arriva da una cartella (`?categoria=`): la cartella è già scelta e «‹» e «Annulla» riportano lì. Dalla pagina dei documenti («Carica
 * documento», tappa 16) si arriva senza: la cartella si sceglie qui, e «‹» e «Annulla» tornano ai documenti.
 */
import { computed, ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import PortaleLayout from '@/layouts/PortaleLayout.vue';
import InputError from '@/components/InputError.vue';
import SuggerimentoDellaI from '@/components/assemblee/convocazione/SuggerimentoDellaI.vue';
import MenuFiltroMultiSelect, { type OpzioneMultiSelect } from '@/components/MenuFiltroMultiSelect.vue';
import FileScelto from '@/components/file/FileScelto.vue';
import RiquadroDiCaricamento from '@/components/file/RiquadroDiCaricamento.vue';
import AvvisoDelPortale from '@/components/portale/telaio/AvvisoDelPortale.vue';
import BarraDelDettaglio from '@/components/portale/dettaglio/BarraDelDettaglio.vue';
import BarreDelModulo from '@/components/portale/moduli/BarreDelModulo.vue';
import GuidaDelModulo from '@/components/portale/moduli/GuidaDelModulo.vue';
import SezioneDelModulo from '@/components/portale/moduli/SezioneDelModulo.vue';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { usePermission } from '@/composables/permissions';
import { usePuliziaErrori } from '@/composables/usePuliziaErrori';
import { CAMPO, CAMPO_ERRATO, CAMPO_LUNGO } from '@/lib/moduli/campi';
import { scorriAlPrimoErrore } from '@/lib/scorrimentoAlPrimoErrore';
import type { Categoria } from '@/types/categorie';

defineOptions({ name: 'DocumentiNewDelCondomino' });

/** Un condominio del menu: dal server arriva come `{ id, nome }` (`CondominioPortaleResource`). */
type CondominioDelMenu = { id?: number; nome?: string | null; value?: number | string; label?: string };

const props = defineProps<{
    /** Limite di caricamento già scritto per l'utente («2 MB»), calcolato dal server: non è un numero nostro. */
    limiteFile: string;
    /** La cartella da cui si arriva; `null` dalla pagina dei documenti. */
    categoria: number | null;
    condomini: CondominioDelMenu[];
    /** Tutte le categorie, per il campo qui sotto: dalla 1.11.0-beta.10 se ne può scegliere più d'una. */
    categories: Categoria[];
}>();

const { generateRoute } = usePermission();

const riquadroRef = ref<InstanceType<typeof RiquadroDiCaricamento> | null>(null);
const file = ref<File | null>(null);
const progress = ref<number | null>(null);
const guidaAperta = ref(false);

const form = useForm({
    name: '',
    description: '',
    is_published: true,
    condomini_ids: [] as number[],
    // ⚠️ Un array, con **preselezionata la categoria da cui il condòmino è arrivato**: per chi non
    // vuole pensarci non cambia niente, e chi vuole aggiungerne altre lo fa dal campo qui sotto.
    //
    // ⚠️ *Il campo è stato aggiunto verificando a video, chiudendo la beta.10: fino a quel momento
    // questo commento diceva «chi vuole aggiungerne altre può» e **non poteva**, perché il modulo del
    // condòmino non aveva alcun campo per le categorie — la sola arrivava dall'indirizzo, invisibile.
    // Il modulo di modifica ce l'aveva già, quindi si potevano aggiungere solo dopo aver salvato.*
    categorie: (props.categoria ? [props.categoria] : []) as number[],
    is_private: false as boolean,
    file: null as File | null,
});

/** La cartella da cui si è arrivati, o la pagina dei documenti: «‹» e «Annulla» riportano lì. */
const cartella = computed(() =>
    props.categoria
        ? route(generateRoute('categorie-documenti.show'), { categoriaDocumento: props.categoria })
        : route(generateRoute('categorie-documenti.index')),
);
const nomeCartella = computed(
    () => (props.categoria ? props.categories.find((c) => Number(c.id) === Number(props.categoria))?.name : null) ?? trans('portale.documenti.azioni.torna'),
);

const opzioniCondomini = computed<OpzioneMultiSelect[]>(() =>
    (props.condomini ?? []).map((c) => ({ value: Number(c.id ?? c.value), label: String(c.nome ?? c.label ?? '') })),
);

// Le categorie del documento. ⚠️ **Almeno una è obbligatoria**, e arrivando da una categoria quella è già dentro: chi non vuole pensarci
// salva e basta. Niente «+ Nuova» come sul modulo dello studio: il pannello per creare una categoria nuova è stato tolto dalle pagine del
// condòmino nella beta.62, e le categorie il condòmino le consulta, non le gestisce.
const opzioniCategorie = computed<OpzioneMultiSelect[]>(() => (props.categories ?? []).map((c) => ({ value: Number(c.id), label: c.name })));

function cambiaCondomini(valori: Array<string | number>): void {
    form.condomini_ids = valori.map((v) => Number(v));
}

function cambiaCategorie(valori: Array<string | number>): void {
    form.categorie = valori.map((v) => Number(v));
}

function sceltoNelRiquadro(scelti: File[], origine: 'campo' | 'trascinamento'): void {
    const scelto = scelti[0];
    if (!scelto) return;
    registraFile(scelto);
    if (origine === 'trascinamento' && form.file === scelto) riquadroRef.value?.allinea(scelto);
}

function registraFile(scelto: File): void {
    if (scelto.type !== 'application/pdf') {
        form.setError('file', trans('portale.moduli.documento.solo_pdf'));
        return;
    }
    file.value = scelto;
    form.file = scelto;
    form.clearErrors('file');

    // Il nome si propone dal file **solo finché nessuno l'ha scritto a mano**: riempirlo sempre sovrascriverebbe quello che uno ha appena battuto.
    if (form.name.trim() === '') {
        form.name = scelto.name.replace(/\.pdf$/i, '');
    }
}

function togliFile(): void {
    file.value = null;
    form.file = null;
    riquadroRef.value?.svuota();
    form.clearErrors('file');
}

// Il messaggio se ne va quando il campo cambia, non quando riceve il cursore: il salto al primo errore ce lo porta, e lo avrebbe cancellato.
usePuliziaErrori(form);

const submit = () => {
    form.post(route(generateRoute('documenti.store')), {
        preserveScroll: true,
        onStart: () => {
            progress.value = 0;
        },
        onProgress: (event) => {
            if (event?.percentage) {
                progress.value = Math.round(event.percentage);
            }
        },
        onSuccess: () => {
            progress.value = null;
            form.reset();
            file.value = null;
        },
        onError: (errori) => {
            scorriAlPrimoErrore(errori, { mappaCampi: { file: '#file-upload' } });
        },
        onFinish: () => {
            progress.value = null;
        },
    });
};
</script>

<template>
    <Head :title="trans('documenti.header.new_document_head')" />

    <PortaleLayout>
        <AvvisoDelPortale />

        <form class="space-y-5 pb-24 lg:pb-0" novalidate @submit.prevent="submit">
            <h1 class="sr-only">{{ trans('documenti.header.new_document_title') }}</h1>

            <BarraDelDettaglio :torna-href="cartella" :torna-testo="nomeCartella" torna-azione="cartella" @guida="guidaAperta = true" />

            <div class="grid grid-cols-1 items-start gap-5 md:grid-cols-[minmax(0,2fr)_minmax(0,340px)]">
                <div class="min-w-0 space-y-4">
                    <SezioneDelModulo :titolo="trans('portale.moduli.documento.sezione')" :nota="trans('portale.moduli.obbligatori')">
                        <div class="space-y-1.5">
                            <label for="name" class="inline-flex items-center gap-1 text-xs font-semibold text-foreground">
                                <span>{{ trans('documenti.label.name') }}</span>
                                <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                            </label>
                            <Input
                                id="name"
                                v-model="form.name"
                                :class="[CAMPO, form.errors.name ? CAMPO_ERRATO : '']"
                                :placeholder="trans('documenti.placeholder.name')"
                            />
                            <InputError :message="form.errors.name" />
                        </div>

                        <div class="space-y-1.5">
                            <label for="description" class="inline-flex items-center gap-1 text-xs font-semibold text-foreground">
                                <span>{{ trans('documenti.label.description') }}</span>
                                <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                            </label>
                            <Textarea
                                id="description"
                                v-model="form.description"
                                :class="[CAMPO_LUNGO, 'min-h-[7rem]', form.errors.description ? CAMPO_ERRATO : '']"
                                :placeholder="trans('documenti.placeholder.description')"
                            />
                            <InputError :message="form.errors.description" />
                        </div>

                        <div class="space-y-2">
                            <span class="inline-flex items-center gap-1 text-xs font-semibold text-foreground">
                                <span>{{ trans('portale.moduli.documento.file') }}</span>
                                <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                            </span>

                            <RiquadroDiCaricamento
                                id="file-upload"
                                ref="riquadroRef"
                                :titolo="trans('portale.moduli.documento.scegli')"
                                :frase="trans('portale.moduli.documento.scegli_frase')"
                                :frase-al-tocco="trans('portale.moduli.documento.scegli_tocco')"
                                :riga="trans('portale.moduli.documento.riga', { limite: limiteFile })"
                                accept="application/pdf"
                                :errore="Boolean(form.errors.file)"
                                @scegli="sceltoNelRiquadro"
                            />

                            <FileScelto
                                v-if="file"
                                data-file-selezionato
                                :file="file"
                                azione="rimuovi-file"
                                :togli="trans('portale.moduli.documento.togli')"
                                @togli="togliFile"
                            />

                            <div v-if="progress !== null" data-caricamento class="space-y-1">
                                <div class="h-1.5 w-full overflow-hidden rounded-full bg-muted">
                                    <div class="h-full rounded-full bg-foreground transition-all duration-300" :style="{ width: `${progress}%` }" />
                                </div>
                                <p class="text-xs text-muted-foreground tabular-nums">{{ trans('portale.moduli.documento.caricamento', { percento: String(progress) }) }}</p>
                            </div>

                            <InputError :message="form.errors.file" />
                        </div>
                    </SezioneDelModulo>
                </div>

                <div class="min-w-0 space-y-4">
                    <SezioneDelModulo :titolo="trans('portale.moduli.documento.dove')">
                        <div class="space-y-1.5">
                            <div class="flex min-h-[20px] items-center gap-1.5">
                                <label for="categorie" class="inline-flex items-center gap-1 text-xs font-semibold text-foreground">
                                    <span>{{ trans('documenti.label.category') }}</span>
                                    <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                                </label>
                                <SuggerimentoDellaI :testo="trans('portale.moduli.documento.cartelle_nota')" />
                            </div>
                            <MenuFiltroMultiSelect
                                id="categorie"
                                :model-value="form.categorie"
                                :options="opzioniCategorie"
                                :placeholder="trans('documenti.placeholder.category')"
                                :placeholder-ricerca="trans('portale.moduli.cerca')"
                                :testo-vuoto="trans('portale.moduli.nessun_risultato')"
                                :etichetta-singolare="trans('portale.moduli.cartella_scelta')"
                                :etichetta-plurale="trans('portale.moduli.cartelle_scelte')"
                                :errore="Boolean(form.errors.categorie)"
                                @update:model-value="cambiaCategorie"
                            />
                            <InputError :message="form.errors.categorie" />
                        </div>

                        <div class="space-y-1.5">
                            <label for="condomini_ids" class="inline-flex items-center gap-1 text-xs font-semibold text-foreground">
                                <span>{{ trans('documenti.label.buildings') }}</span>
                                <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                            </label>
                            <MenuFiltroMultiSelect
                                id="condomini_ids"
                                :model-value="form.condomini_ids"
                                :options="opzioniCondomini"
                                :placeholder="trans('documenti.placeholder.buildings')"
                                :placeholder-ricerca="trans('portale.moduli.cerca')"
                                :testo-vuoto="trans('portale.moduli.nessun_risultato')"
                                :etichetta-singolare="trans('portale.moduli.condominio_scelto')"
                                :etichetta-plurale="trans('portale.moduli.condomini_scelti')"
                                :errore="Boolean(form.errors.condomini_ids)"
                                @update:model-value="cambiaCondomini"
                            />
                            <InputError :message="form.errors.condomini_ids" />
                        </div>

                        <div class="flex items-start justify-between gap-3 border-t border-border/70 pt-3.5">
                            <label for="is_private" class="cursor-pointer">
                                <span class="block text-[13px] font-medium text-foreground">{{ trans('portale.moduli.documento.privato') }}</span>
                                <span class="mt-0.5 block text-xs leading-snug text-muted-foreground">{{ trans('portale.moduli.documento.privato_testo') }}</span>
                            </label>
                            <Switch id="is_private" v-model="form.is_private" size="sm" class="mt-0.5 shrink-0" />
                        </div>
                    </SezioneDelModulo>
                </div>
            </div>

            <BarreDelModulo
                :in-corso="form.processing"
                :errori="form.hasErrors"
                :annulla-href="cartella"
                :salva="trans('portale.moduli.salva')"
                :annulla="trans('portale.moduli.annulla')"
            />
        </form>

        <GuidaDelModulo :open="guidaAperta" famiglia="documento" @update:open="guidaAperta = $event" />
    </PortaleLayout>
</template>
