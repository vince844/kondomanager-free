<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * «Modifica documento» del condòmino con i permessi in più, nella forma di «Modifica documento» dello studio (decisione 1547 (3)):
 * in alto «‹ Documenti» e «Guida», i campi in riquadri, «Salva» e «Annulla» in fondo. I campi sono quelli di prima
 * (`Documento/Utenti/UpdateDocumentoRequest`): il nome, la descrizione, il PDF che prende il posto di quello di adesso e le cartelle.
 * Il file di adesso si vede e si scarica, come nello studio.
 */
import { computed, ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { Download, FileText } from 'lucide-vue-next';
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
import { Textarea } from '@/components/ui/textarea';
import { usePermission } from '@/composables/permissions';
import { useFormat } from '@/composables/useFormat';
import { usePuliziaErrori } from '@/composables/usePuliziaErrori';
import { CAMPO, CAMPO_ERRATO, CAMPO_LUNGO } from '@/lib/moduli/campi';
import { scorriAlPrimoErrore } from '@/lib/scorrimentoAlPrimoErrore';
import type { Categoria } from '@/types/categorie';
import type { Documento } from '@/types/documenti';

defineOptions({ name: 'DocumentiEditDelCondomino' });

const props = defineProps<{
    /** Limite di caricamento già scritto per l'utente («2 MB»), calcolato dal server: non è un numero nostro. */
    limiteFile: string;
    documento: Documento;
    categories: Categoria[];
}>();

const { generateRoute } = usePermission();
const { formatFileSize } = useFormat();

const riquadroRef = ref<InstanceType<typeof RiquadroDiCaricamento> | null>(null);
const file = ref<File | null>(null);
const progress = ref<number | null>(null);
const guidaAperta = ref(false);

const form = useForm({
    name: props.documento?.name ?? '',
    description: props.documento?.description ?? '',
    is_published: !!props.documento?.is_published,
    // ⚠️ **Le categorie che il documento ha già, tutte.** Questo modulo si apre dalla categoria che
    // il condòmino stava sfogliando: mandandone una sola, correggere il nome di un documento che ne
    // ha tre **ne cancellerebbe due**, senza errore e senza messaggio.
    categorie: (props.documento?.categorie ?? []).map((c: Categoria) => c.id),
    file: null as File | null,
    // ⚠️ Il segno che questo modulo ha il campo delle categorie (Coda 307). Con un file nuovo il modulo
    // parte come FormData, e lì un elenco vuoto non si scrive affatto: senza questo segno il server non
    // distinguerebbe «tolte tutte» da «campo non mandato», e terrebbe le categorie senza dirlo.
    categorie_nel_modulo: true,
});

/*
 * ⚠️ **Il pannello «crea nuova categoria» è stato tolto da questa pagina nella beta.62, e non
 * per scelta di prodotto: non ha mai potuto funzionare.**
 *
 * Chiamava `route(generateRoute('categorie.store'))`, e `generateRoute` antepone il prefisso del
 * ruolo di chi guarda. Questa schermata la vede **solo il condòmino**, quindi il nome risolto era
 * `user.categorie.store` — che non esiste: le categorie dell'archivio si gestiscono dall'area
 * amministratore, e il controller dell'area utente implementa soltanto `index` e `show`. Ziggy
 * sollevava, l'eccezione finiva nel `catch` e diventava un `console.error`: il condòmino apriva il
 * pannello, scriveva nome e descrizione, premeva «Salva» e **non succedeva niente**, senza un
 * messaggio.
 *
 * Tolto invece che riparato, perché la regola del progetto è quella della beta.54: *quando una
 * funzione non è applicabile a una schermata, la si rimuove da quella schermata* — lasciarla
 * inerte insegna che i comandi del prodotto non sono affidabili. Il segnale che era di troppo era
 * già in casa: la pagina di **creazione** di un documento, per lo stesso condòmino, il pannello
 * non ce l'ha. Per lo stesso motivo nel menu delle cartelle non c'è «+ Nuova» del modulo dello studio.
 *
 * Trovato dalla guardia `NomiDiRottaCheNonEsistonoTest` nella sua seconda regola — quella che sui
 * file dell'area utente pretende che il nome esista col prefisso `user.`.
 */

const elenco = computed(() => route(generateRoute('categorie-documenti.index')));
const urlScarica = computed(() => route(generateRoute('documenti.download'), { documento: props.documento.id }));

const opzioniCategorie = computed<OpzioneMultiSelect[]>(() => (props.categories ?? []).map((c) => ({ value: Number(c.id), label: c.name })));

function cambiaCategorie(valori: Array<string | number>): void {
    form.categorie = valori.map((v) => Number(v));
}

function sceltoNelRiquadro(scelti: File[], origine: 'campo' | 'trascinamento'): void {
    const scelto = scelti[0];
    if (!scelto) return;
    if (scelto.type !== 'application/pdf') {
        form.setError('file', trans('portale.moduli.documento.solo_pdf'));
        return;
    }
    file.value = scelto;
    form.file = scelto;
    form.clearErrors('file');
    if (origine === 'trascinamento') riquadroRef.value?.allinea(scelto);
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
    form.post(route(generateRoute('documenti.update'), { id: props.documento.id }), {
        preserveScroll: true,
        method: 'put',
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
    <Head :title="trans('documenti.header.edit_document_head')" />

    <PortaleLayout>
        <AvvisoDelPortale />

        <form class="space-y-5 pb-24 lg:pb-0" novalidate @submit.prevent="submit">
            <h1 class="sr-only">{{ trans('documenti.header.edit_document_title') }}</h1>

            <BarraDelDettaglio :torna-href="elenco" :torna-testo="trans('portale.documenti.azioni.torna')" torna-azione="documenti" @guida="guidaAperta = true" />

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
                            <label for="description" class="text-xs font-semibold text-foreground">{{ trans('documenti.label.description') }}</label>
                            <Textarea
                                id="description"
                                v-model="form.description"
                                :class="[CAMPO_LUNGO, 'min-h-[7rem]', form.errors.description ? CAMPO_ERRATO : '']"
                                :placeholder="trans('documenti.placeholder.description')"
                            />
                            <InputError :message="form.errors.description" />
                        </div>

                        <div class="space-y-2">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-xs font-semibold text-foreground">{{ trans('portale.moduli.documento.file') }}</span>
                                <span class="text-xs text-muted-foreground">{{ trans('portale.moduli.facoltativo') }}</span>
                            </div>

                            <div data-file-attuale class="flex items-center justify-between gap-3 rounded-[10px] border border-border bg-muted/35 px-3 py-2.5">
                                <div class="flex min-w-0 items-center gap-2.5">
                                    <div class="flex size-9 shrink-0 items-center justify-center rounded-lg border border-border bg-card text-foreground" aria-hidden="true">
                                        <FileText class="size-4" />
                                    </div>
                                    <div class="min-w-0">
                                        <p class="truncate text-[13px] font-semibold text-foreground">{{ documento.name }}</p>
                                        <p class="text-xs text-muted-foreground tabular-nums">
                                            {{ trans('portale.moduli.documento.attuale') }}<template v-if="documento.file_size"> · {{ formatFileSize(Number(documento.file_size)) }}</template><template v-if="documento.created_at_data"> · {{ trans('portale.moduli.documento.caricato_il', { giorno: String(documento.created_at_data) }) }}</template>
                                        </p>
                                    </div>
                                </div>
                                <a
                                    :href="urlScarica"
                                    data-azione="scarica-file-attuale"
                                    class="inline-flex h-8 shrink-0 items-center gap-1.5 rounded-md border border-border bg-card px-2.5 text-xs font-semibold text-foreground shadow-2xs transition-colors hover:bg-muted/70"
                                >
                                    <Download class="size-3.5 shrink-0" aria-hidden="true" />
                                    <span>{{ trans('portale.moduli.documento.scarica') }}</span>
                                </a>
                            </div>

                            <RiquadroDiCaricamento
                                id="file-upload"
                                ref="riquadroRef"
                                :titolo="trans('portale.moduli.documento.sostituisci')"
                                :frase="trans('portale.moduli.documento.sostituisci_frase')"
                                :frase-al-tocco="trans('portale.moduli.documento.scegli_tocco')"
                                :riga="trans('portale.moduli.documento.sostituisci_riga', { limite: limiteFile })"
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
                                :dettaglio="trans('portale.moduli.documento.al_posto')"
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
                    <SezioneDelModulo :titolo="trans('documenti.label.category')">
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
                    </SezioneDelModulo>
                </div>
            </div>

            <BarreDelModulo
                :in-corso="form.processing"
                :errori="form.hasErrors"
                :annulla-href="elenco"
                :salva="trans('portale.moduli.salva')"
                :annulla="trans('portale.moduli.annulla')"
            />
        </form>

        <GuidaDelModulo :open="guidaAperta" famiglia="documento" modifica @update:open="guidaAperta = $event" />
    </PortaleLayout>
</template>
