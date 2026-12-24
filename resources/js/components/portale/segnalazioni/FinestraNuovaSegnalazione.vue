<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Camera, Check, FileText, Upload, X } from 'lucide-vue-next';
import { trans, transChoice } from 'laravel-vue-i18n';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { FILA_PULSANTI, ICONA, PULSANTE_CHIARO, PULSANTE_SCURO } from '@/lib/finestre/pulsanti';
import { preparaImmagine } from '@/lib/allegati/preparaImmagine';
import { mandaLaSegnalazione } from '@/lib/portale/segnalazioni';
import { classeDelSegmento, CORNICE_DEI_SEGMENTI, SEGMENTO } from '@/lib/portale/segmenti';
import type {
    DoveDellaSegnalazione,
    NuovaSegnalazione,
    SegnalazioneDaMandare,
    SegnalazioneGiaScritta,
} from '@/types/portale';

defineOptions({
    name: 'FinestraNuovaSegnalazione',
});

interface FotoScelta {
    id: number;
    file: File;
    anteprima: string | null;
}

const DOVE_ELENCO: DoveDellaSegnalazione[] = [
    'ingresso',
    'scale',
    'ascensore',
    'cortile',
    'tetto_facciata',
    'box_cantine',
    'casa_mia',
    'altro',
];

const props = withDefaults(
    defineProps<{
        open: boolean;
        nuova: NuovaSegnalazione;
        giaScritta?: SegnalazioneGiaScritta | null;
    }>(),
    {
        giaScritta: null,
    },
);

const emit = defineEmits<{
    (e: 'update:open', valore: boolean): void;
}>();

let prossimoIdFoto = 1;

const titolo = ref('');
const descrizione = ref('');
const dove = ref<DoveDellaSegnalazione | null>(null);
const doveAltro = ref('');
const LIMITE_DOVE_ALTRO = 60;
const fotoScelte = ref<FotoScelta[]>([]);
const troppeFoto = ref(false);
// Le foto scelte si stanno rimpicciolendo: intanto non se ne scelgono altre e «Manda» aspetta.
const inPreparazione = ref(false);
let turnoDelleFoto = 0;
const urgente = ref(false);
const pubblica = ref(false);
const inCorso = ref(false);
const errori = ref<Record<string, string>>({});

function rilasciaAnteprime(): void {
    for (const voce of fotoScelte.value) {
        if (voce.anteprima) {
            URL.revokeObjectURL(voce.anteprima);
        }
    }
}

function ripartiVuota(): void {
    rilasciaAnteprime();
    turnoDelleFoto++;
    inPreparazione.value = false;
    titolo.value = props.giaScritta?.titolo ?? '';
    descrizione.value = props.giaScritta?.descrizione ?? '';
    dove.value = props.giaScritta?.dove ?? null;
    doveAltro.value = props.giaScritta?.dove_altro ?? '';
    fotoScelte.value = [];
    troppeFoto.value = false;
    urgente.value = false;
    pubblica.value = props.giaScritta ? props.giaScritta.pubblica : false;
    inCorso.value = false;
    errori.value = {};
}

watch(
    () => [props.open, props.giaScritta],
    () => {
        ripartiVuota();
    },
    { immediate: true },
);

onBeforeUnmount(() => {
    turnoDelleFoto++;
    rilasciaAnteprime();
});

const sottotitolo = computed(() =>
    trans('portale.segnalazioni.finestra.sottotitolo', {
        palazzo: props.nuova.palazzo,
    }),
);

const chiLaVedeNelRiepilogo = computed(() =>
    pubblica.value
        ? trans('portale.segnalazioni.finestra.riepilogo_chi.palazzo')
        : trans('portale.segnalazioni.finestra.riepilogo_chi.studio'),
);

const erroreAllegati = computed<string | null>(() => {
    if (errori.value.allegati) {
        return errori.value.allegati;
    }

    const annidato = Object.entries(errori.value).find(([chiave]) => chiave.startsWith('allegati.'));

    return annidato ? annidato[1] : null;
});

const puoMandare = computed<boolean>(
    () =>
        !inCorso.value &&
        !inPreparazione.value &&
        titolo.value.trim() !== '' &&
        descrizione.value.trim() !== '' &&
        dove.value !== null &&
        (dove.value !== 'altro' || doveAltro.value.trim() !== ''),
);

function scegliDove(parte: DoveDellaSegnalazione): void {
    dove.value = parte;
    delete errori.value.dove;
    delete errori.value.dove_altro;
}

// Le foto si rimpiccioliscono prima di partire, come nello studio (Coda 1269): quattro foto da 6 MB dal telefono facevano 24 MB. Una alla volta, in fila
// (decisione 296, F1): una foto da 12 megapixel aperta occupa circa 48 MB. Se la finestra si chiude intanto, ciò che resta si lascia perdere.
async function onAggiungiFile(evento: Event, scattata = false): Promise<void> {
    const bersaglio = evento.target as HTMLInputElement | null;
    const selezionati = Array.from(bersaglio?.files ?? []);
    if (selezionati.length === 0 || inPreparazione.value) {
        return;
    }

    const rimasti = Math.max(0, props.nuova.massimo_foto - fotoScelte.value.length);
    troppeFoto.value = selezionati.length > rimasti;

    delete errori.value.allegati;
    if (bersaglio) {
        bersaglio.value = '';
    }

    const turno = turnoDelleFoto;
    inPreparazione.value = true;
    for (const scelto of selezionati.slice(0, rimasti)) {
        const file = await preparaImmagine(scelto, { scattata });
        if (turno !== turnoDelleFoto) {
            return;
        }
        fotoScelte.value = [
            ...fotoScelte.value,
            { id: prossimoIdFoto++, file, anteprima: file.type.startsWith('image/') ? URL.createObjectURL(file) : null },
        ];
    }
    inPreparazione.value = false;
}

function togliFoto(indice: number): void {
    const voce = fotoScelte.value[indice];
    if (!voce) {
        return;
    }

    if (voce.anteprima) {
        URL.revokeObjectURL(voce.anteprima);
    }

    fotoScelte.value = fotoScelte.value.filter((_, i) => i !== indice);
    if (fotoScelte.value.length < props.nuova.massimo_foto) {
        troppeFoto.value = false;
    }
}

function annulla(): void {
    emit('update:open', false);
}

function inviaSegnalazione(): void {
    if (!puoMandare.value || dove.value === null) {
        return;
    }

    const dati: SegnalazioneDaMandare = {
        titolo: titolo.value.trim(),
        descrizione: descrizione.value.trim(),
        dove: dove.value,
        // Il posto a parole solo con «Altro»: con un'altra parte il testo non si manda.
        ...(dove.value === 'altro' ? { dove_altro: doveAltro.value.trim() } : {}),
        urgente: urgente.value,
        pubblica: pubblica.value,
        allegati: fotoScelte.value.map((voce) => voce.file),
    };

    inCorso.value = true;
    errori.value = {};

    mandaLaSegnalazione(props.nuova.manda_url, dati, {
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
</script>

<template>
    <Dialog :open="open" @update:open="(v) => emit('update:open', v)">
        <DialogContent
            data-finestra="nuova-segnalazione"
            class="top-[8vh] flex max-h-[85vh] translate-y-0 flex-col gap-0 overflow-hidden p-0 sm:max-w-[600px]"
            @open-auto-focus.prevent
        >
            <DialogHeader class="border-b border-slate-100 px-5 pt-4 pr-12 pb-3 text-left dark:border-neutral-800">
                <DialogTitle>
                    {{ trans('portale.segnalazioni.finestra.titolo') }}
                </DialogTitle>
                <DialogDescription class="text-[13px] text-muted-foreground">
                    {{ sottotitolo }}
                </DialogDescription>
            </DialogHeader>

            <div class="min-h-0 flex-1 overflow-y-auto px-5 pb-3.5 text-sm">
                <section
                    data-gruppo="che-cosa"
                    class="border-t border-slate-100 py-3.5 first:border-t-0 dark:border-neutral-800"
                >
                    <h3 class="mb-2 text-xs font-semibold text-muted-foreground">
                        {{ trans('portale.segnalazioni.finestra.gruppi.che_cosa') }} <span class="text-destructive" aria-hidden="true">*</span>
                    </h3>

                    <input
                        v-model="titolo"
                        type="text"
                        maxlength="120"
                        data-campo="titolo"
                        :placeholder="trans('portale.segnalazioni.finestra.titolo_segnaposto')"
                        :aria-label="trans('portale.segnalazioni.finestra.titolo_segnaposto')"
                        class="mb-2 h-9 w-full rounded-lg border border-border bg-card px-2.5 text-[13px] text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
                        @input="delete errori.titolo"
                    />

                    <p v-if="errori.titolo" data-errore="titolo" class="mb-2 text-xs text-destructive">{{ errori.titolo }}</p>

                    <textarea
                        v-model="descrizione"
                        rows="3"
                        data-campo="descrizione"
                        :placeholder="trans('portale.segnalazioni.finestra.descrizione_segnaposto')"
                        :aria-label="trans('portale.segnalazioni.finestra.descrizione_segnaposto')"
                        class="min-h-[72px] w-full resize-y rounded-lg border border-border bg-card px-2.5 py-2 text-[13px] text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
                        @input="delete errori.descrizione"
                    />

                    <p v-if="errori.descrizione" data-errore="descrizione" class="mt-1.5 text-xs text-destructive">{{ errori.descrizione }}</p>

                    <p class="mt-1.5 text-xs text-muted-foreground">
                        {{ trans('portale.segnalazioni.finestra.aiuto_che_cosa') }}
                    </p>
                </section>

                <section
                    data-gruppo="dove"
                    class="border-t border-slate-100 py-3.5 first:border-t-0 dark:border-neutral-800"
                >
                    <h3 class="mb-2 text-xs font-semibold text-muted-foreground">
                        {{ trans('portale.segnalazioni.finestra.gruppi.dove') }} <span class="text-destructive" aria-hidden="true">*</span>
                    </h3>

                    <div class="flex flex-wrap gap-1.5">
                        <button
                            v-for="parte in DOVE_ELENCO"
                            :key="parte"
                            type="button"
                            :data-dove="parte"
                            :aria-pressed="dove === parte ? 'true' : 'false'"
                            class="inline-flex h-7 cursor-pointer items-center gap-1.5 rounded-lg border px-2.5 text-xs font-medium transition-colors"
                            :class="
                                dove === parte
                                    ? 'border-foreground bg-slate-50 text-foreground dark:bg-neutral-900'
                                    : 'border-border bg-card text-slate-700 hover:border-slate-300 dark:text-neutral-300 dark:hover:border-neutral-700'
                            "
                            @click="scegliDove(parte)"
                        >
                            {{ trans(`portale.segnalazioni.dove.${parte}`) }}
                        </button>
                    </div>

                    <p v-if="errori.dove" data-errore="dove" class="mt-1.5 text-xs text-destructive">{{ errori.dove }}</p>


                    <p class="mt-1.5 text-xs text-muted-foreground">
                        {{ trans('portale.segnalazioni.finestra.aiuto_dove') }}
                    </p>

                    <!-- Solo con `casa_mia` scelta (decisione 1360): il guasto che è soltanto dentro casa. Una riga in più, l'invio non si blocca. -->
                    <p v-if="dove === 'casa_mia'" data-aiuto="casa-mia" class="mt-1 text-xs text-muted-foreground">
                        {{ trans('portale.segnalazioni.finestra.aiuto_casa_mia') }}
                    </p>

                    <!-- Solo con «Altro» (decisione 1601): il posto a parole, obbligatorio, al massimo 60 caratteri. I campi obbligatori hanno l'asterisco rosso dei moduli dello studio (decisione 1607) -->
                    <div v-if="dove === 'altro'" data-gruppo="dove-altro" class="mt-2">
                        <label for="dove-altro" class="mb-1 block text-xs font-semibold text-muted-foreground">
                            {{ trans('portale.segnalazioni.finestra.dove_altro_etichetta') }} <span class="text-destructive" aria-hidden="true">*</span>
                        </label>
                        <input
                            id="dove-altro"
                            v-model="doveAltro"
                            type="text"
                            :maxlength="LIMITE_DOVE_ALTRO"
                            data-campo="dove-altro"
                            :placeholder="trans('portale.segnalazioni.finestra.dove_altro_segnaposto')"
                            class="h-9 w-full rounded-lg border border-border bg-card px-2.5 text-[13px] text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
                            @input="delete errori.dove_altro"
                        />
                        <p v-if="errori.dove_altro" data-errore="dove-altro" class="mt-1.5 text-xs text-destructive">{{ errori.dove_altro }}</p>
                    </div>
                </section>

                <section
                    data-gruppo="foto"
                    class="border-t border-slate-100 py-3.5 first:border-t-0 dark:border-neutral-800"
                >
                    <h3 class="mb-2 text-xs font-semibold text-muted-foreground">
                        {{ trans('portale.segnalazioni.finestra.gruppi.foto') }}
                    </h3>

                    <div class="flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center">
                        <label
                            data-azione="scatta"
                            class="hidden h-8 w-full cursor-pointer items-center justify-center gap-2 rounded-lg border border-neutral-300 bg-card px-3 text-[13px] font-medium whitespace-nowrap text-slate-700 shadow-2xs transition-colors hover:bg-muted/60 pointer-coarse:inline-flex sm:w-auto dark:text-neutral-200 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700"
                            :class="{ 'pointer-events-none opacity-50': inPreparazione }"
                        >
                            <Camera class="size-3.5 shrink-0" aria-hidden="true" />
                            <span>{{ trans('portale.segnalazioni.finestra.scatta') }}</span>
                            <input
                                type="file"
                                accept="image/*"
                                capture="environment"
                                :disabled="inPreparazione"
                                class="sr-only"
                                @change="onAggiungiFile($event, true)"
                            />
                        </label>

                        <label
                            data-azione="scegli"
                            class="inline-flex h-8 w-full cursor-pointer items-center justify-center gap-2 rounded-lg border border-neutral-300 bg-card px-3 text-[13px] font-medium whitespace-nowrap text-slate-700 shadow-2xs transition-colors hover:bg-muted/60 sm:w-auto dark:text-neutral-200 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700"
                            :class="{ 'pointer-events-none opacity-50': inPreparazione }"
                        >
                            <Upload class="size-3.5 shrink-0" aria-hidden="true" />
                            <span>{{ trans('portale.segnalazioni.finestra.scegli') }}</span>
                            <input
                                type="file"
                                accept="image/*,application/pdf"
                                multiple
                                :disabled="inPreparazione"
                                class="sr-only"
                                @change="onAggiungiFile($event)"
                            />
                        </label>

                        <span data-campo="limite" role="status" class="text-xs text-muted-foreground">{{ inPreparazione ? trans('portale.segnalazioni.finestra.un_momento') : trans('portale.segnalazioni.finestra.limite', { massimo: nuova.massimo_foto }) }}</span>
                    </div>

                    <div v-if="fotoScelte.length > 0" class="mt-2.5 grid grid-cols-3 gap-2 sm:grid-cols-5">
                        <div
                            v-for="(voce, indice) in fotoScelte"
                            :key="voce.id"
                            :data-foto-scelta="indice"
                            class="relative aspect-[4/3] overflow-hidden rounded-lg border border-border bg-slate-50 dark:bg-neutral-900"
                        >
                            <img
                                v-if="voce.anteprima"
                                :src="voce.anteprima"
                                :alt="voce.file.name"
                                class="size-full object-cover"
                            />
                            <div
                                v-else
                                class="flex size-full flex-col items-center justify-center gap-1 px-1.5 text-center text-muted-foreground"
                            >
                                <FileText class="size-4 shrink-0" aria-hidden="true" />
                                <span class="w-full truncate text-xs text-foreground">{{ voce.file.name }}</span>
                            </div>

                            <button
                                type="button"
                                data-azione="togli-foto"
                                :aria-label="trans('portale.segnalazioni.finestra.togli', { nome: voce.file.name })"
                                class="absolute top-1 right-1 inline-flex size-5 cursor-pointer items-center justify-center rounded-md bg-slate-900/80 text-white transition-colors hover:bg-slate-900 dark:bg-neutral-100/90 dark:text-neutral-900 dark:hover:bg-neutral-100"
                                @click="togliFoto(indice)"
                            >
                                <X class="size-3" aria-hidden="true" />
                            </button>
                        </div>
                    </div>

                    <p v-if="troppeFoto" data-campo="troppe" class="mt-1.5 text-xs text-muted-foreground">{{ trans('portale.segnalazioni.finestra.troppe', { massimo: nuova.massimo_foto }) }}</p>

                    <p v-if="erroreAllegati" data-errore="allegati" class="mt-1.5 text-xs text-destructive">{{ erroreAllegati }}</p>
                </section>

                <section
                    data-gruppo="urgente"
                    class="border-t border-slate-100 py-3.5 first:border-t-0 dark:border-neutral-800"
                >
                    <h3 class="mb-2 text-xs font-semibold text-muted-foreground">
                        {{ trans('portale.segnalazioni.finestra.gruppi.urgente') }}
                    </h3>

                    <div :class="CORNICE_DEI_SEGMENTI">
                        <button
                            type="button"
                            data-urgente="no"
                            :aria-pressed="!urgente ? 'true' : 'false'"
                            class="cursor-pointer px-2"
                            :class="[SEGMENTO, classeDelSegmento(!urgente)]"
                            @click="urgente = false"
                        >
                            {{ trans('portale.segnalazioni.finestra.urgente_no') }}
                        </button>

                        <button
                            type="button"
                            data-urgente="si"
                            :aria-pressed="urgente ? 'true' : 'false'"
                            class="cursor-pointer px-2"
                            :class="[SEGMENTO, classeDelSegmento(urgente)]"
                            @click="urgente = true"
                        >
                            {{ trans('portale.segnalazioni.finestra.urgente_si') }}
                        </button>
                    </div>

                    <p class="mt-1.5 text-xs text-muted-foreground">
                        {{ trans('portale.segnalazioni.finestra.aiuto_urgente') }}
                    </p>
                </section>

                <section
                    data-gruppo="chi"
                    class="border-t border-slate-100 py-3.5 first:border-t-0 dark:border-neutral-800"
                >
                    <h3 class="mb-2 text-xs font-semibold text-muted-foreground">
                        {{ trans('portale.segnalazioni.finestra.gruppi.chi') }}
                    </h3>

                    <div :class="CORNICE_DEI_SEGMENTI">
                        <button
                            type="button"
                            data-chi="palazzo"
                            :aria-pressed="pubblica ? 'true' : 'false'"
                            class="cursor-pointer px-2"
                            :class="[SEGMENTO, classeDelSegmento(pubblica)]"
                            @click="pubblica = true"
                        >
                            {{ trans('portale.segnalazioni.finestra.chi_palazzo') }}
                        </button>

                        <button
                            type="button"
                            data-chi="studio"
                            :aria-pressed="!pubblica ? 'true' : 'false'"
                            class="cursor-pointer px-2"
                            :class="[SEGMENTO, classeDelSegmento(!pubblica)]"
                            @click="pubblica = false"
                        >
                            {{ trans('portale.segnalazioni.finestra.chi_studio') }}
                        </button>
                    </div>

                    <p class="mt-1.5 text-xs text-muted-foreground">
                        {{ trans('portale.segnalazioni.finestra.aiuto_chi') }}
                    </p>
                </section>
            </div>

            <div
                data-riepilogo
                class="flex flex-wrap items-center justify-between gap-3 border-t border-border bg-card px-5 pt-3 pb-4"
            >
                <p class="min-w-0 flex-1 basis-full text-[13px] text-slate-700 sm:basis-0 dark:text-neutral-300">
                    <template v-if="fotoScelte.length > 0">{{ trans('portale.segnalazioni.finestra.riepilogo_con') }} <b class="font-semibold text-foreground">{{ transChoice('portale.segnalazioni.foto', fotoScelte.length) }}</b>.</template>
                    <template v-else>{{ trans('portale.segnalazioni.finestra.riepilogo_senza') }}</template>
                    {{ ' ' }}{{ trans('portale.segnalazioni.finestra.riepilogo_vede') }} <b class="font-semibold text-foreground">{{ chiLaVedeNelRiepilogo }}</b><template v-if="pubblica && nuova.approvazione">{{ trans('portale.segnalazioni.finestra.riepilogo_dopo') }}</template>.
                </p>

                <div :class="[FILA_PULSANTI, 'w-full sm:w-auto']">
                    <button type="button" data-azione="manda" :disabled="!puoMandare" :class="PULSANTE_SCURO" @click="inviaSegnalazione">
                        <Check :class="ICONA" aria-hidden="true" />
                        <span>{{ trans('portale.segnalazioni.finestra.manda') }}</span>
                    </button>
                    <button type="button" data-azione="annulla" :class="PULSANTE_CHIARO" @click="annulla">
                        <X :class="ICONA" aria-hidden="true" />
                        <span>{{ trans('portale.segnalazioni.finestra.annulla') }}</span>
                    </button>
                </div>
            </div>
        </DialogContent>
    </Dialog>
</template>
