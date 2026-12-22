<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Il modulo dell'evento del condòmino con i permessi in più, nuovo e in modifica (`pages/eventi/user/EventiNew.vue` e `EventiEdit.vue`),
 * nella forma del modulo dell'agenda dello studio (`components/eventi/ModuloEventoStudio.vue`, decisione 1547 (3)): in alto «‹ Agenda» e
 * «Guida», a sinistra l'evento e quando, a destra la categoria e i condomini, «Salva» e «Annulla» in fondo.
 *
 * I campi sono quelli che il condòmino ha sempre avuto (`Evento/Utenti/CreateEventoRequest` e `EditEventoRequest`). Niente «Chi lo vede» né
 * persone a cui indirizzarlo: chi lo vede lo decide il server dai permessi (`visibility`), e in modifica il valore ricevuto torna com'era.
 *
 * - «Si ripete» (`#recurrenceToggle`) apre la ripetizione dello studio: «Ogni» con il numero e l'unità, i giorni della settimana (solo per
 *   «settimana», pulsanti `#MO`…`#SU`) e «Fino al». Spento, al server arrivano una frequenza vuota, ogni 1, nessun giorno e nessuna fine.
 * - «Fino al» è un giorno intero: arriva al server con la fine della giornata. In modifica, se non è cambiato, resta l'ora che la serie aveva.
 */
import { computed, ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { getActiveLanguage, trans } from 'laravel-vue-i18n';
import { Repeat } from 'lucide-vue-next';
import CampoGiorno from '@/components/CampoGiorno.vue';
import SuggerimentoDellaI from '@/components/assemblee/convocazione/SuggerimentoDellaI.vue';
import InputError from '@/components/InputError.vue';
import MenuFiltroSelect, { type OpzioneFiltroSelect } from '@/components/MenuFiltroSelect.vue';
import MenuFiltroMultiSelect, { type OpzioneMultiSelect } from '@/components/MenuFiltroMultiSelect.vue';
import SelettoreDataOra from '@/components/SelettoreDataOra.vue';
import AvvisoDelPortale from '@/components/portale/telaio/AvvisoDelPortale.vue';
import BarraDelDettaglio from '@/components/portale/dettaglio/BarraDelDettaglio.vue';
import BarreDelModulo from '@/components/portale/moduli/BarreDelModulo.vue';
import GuidaDelModulo from '@/components/portale/moduli/GuidaDelModulo.vue';
import SezioneDelModulo from '@/components/portale/moduli/SezioneDelModulo.vue';
import { Input } from '@/components/ui/input';
import { NumberField, NumberFieldContent, NumberFieldDecrement, NumberFieldIncrement, NumberFieldInput } from '@/components/ui/number-field';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { usePermission } from '@/composables/permissions';
import { usePuliziaErrori } from '@/composables/usePuliziaErrori';
import { fineDelGiorno, ORDINE_GIORNI, piuMinuti } from '@/lib/eventi/agenda';
import { coloreDellaCategoria } from '@/lib/eventi/coloriCategorie';
import { CAMPO, CAMPO_ERRATO, CAMPO_LUNGO } from '@/lib/moduli/campi';
import { giornoNellaFrase } from '@/lib/portale/agenda';
import { CLASSE_ASTERISCO } from '@/lib/portale/moduli';
import { scorriAlPrimoErrore } from '@/lib/scorrimentoAlPrimoErrore';
import type { CategoriaEvento } from '@/types/categorie-eventi';
import type { Evento } from '@/types/eventi';

defineOptions({ name: 'ModuloEventoDelCondomino' });

/** Un condominio del menu: `{ id, nome }` nel nuovo (`CondominioPortaleResource`), `{ value, label }` in modifica (`CondominioOptionsResource`). */
type CondominioDelMenu = { id?: number; nome?: string | null; value?: number | string; label?: string };

const props = defineProps<{
    /** In modifica: l'evento com'è (`EditEventoResource`). */
    evento?: Evento | null;
    condomini: CondominioDelMenu[];
    categorie: CategoriaEvento[];
    mode?: string;
    occurrenceDate?: string | null;
}>();

const modifica = Boolean(props.evento);
const { generateRoute } = usePermission();
const guidaAperta = ref(false);
const elenco = computed(() => route(generateRoute('eventi.index')));

// ── La serie (19/12/2026) ────────────────────────────────────────────────────────────────────────────────────────
// Dall'agenda del portale una data che si ripete si apre con «Solo quella di …» (`mode=only_this` e la data, `FinestraSerieDellaVoce.vue`) o
// «Tutta la serie» (`mode=all`). Con «Solo quella», come nel modulo dello studio (`ModuloEventoStudio.vue`), «Si ripete» non c'è e la ripetizione non
// parte: si cambia quella data e basta. Il server ha già messo nel modulo l'inizio e la fine di quel giorno (`EventoService::apriSullaDataScelta()`).
const serie = Boolean(props.evento?.recurrence_id);
const soloQuesta = serie && props.mode === 'only_this' && Boolean(props.occurrenceDate);
const lingua = (getActiveLanguage() ?? 'it').slice(0, 2);
const avvisoSerie = !serie
    ? null
    : soloQuesta
      ? trans('portale.moduli.evento.serie_solo', { giorno: giornoNellaFrase(String(props.evento?.start_time ?? props.occurrenceDate).slice(0, 10), lingua) })
      : trans('portale.moduli.evento.serie_tutta');

const siRipete = ref(Boolean(props.evento?.recurrence) && !soloQuesta);

const form = useForm({
    title: props.evento?.title ?? '',
    description: props.evento?.description ?? '',
    start_time: props.evento?.start_time ?? '',
    end_time: props.evento?.end_time ?? '',
    note: props.evento?.note ?? '',
    recurrence_frequency: (props.evento?.recurrence?.frequency ?? null) as string | null,
    recurrence_interval: (props.evento?.recurrence?.interval ?? 1) as number | null,
    // Una copia: i giorni che si accendono e si spengono non cambiano i dati della pagina.
    recurrence_by_day: [...(props.evento?.recurrence?.by_day ?? [])] as string[],
    recurrence_until: String(props.evento?.recurrence?.until ?? '').slice(0, 10),
    category_id: (props.evento?.category_id ?? '') as number | string | null,
    condomini_ids: [...(props.evento?.condomini_ids ?? [])] as number[],
    ...(modifica
        ? { visibility: props.evento?.visibility, mode: props.mode ?? 'only_this', occurrence_date: props.occurrenceDate ?? null }
        : {}),
});

// ── Quando ───────────────────────────────────────────────────────────────────────────────────────────────────────
/** La fine viene dopo l'inizio: ciò che viene prima è spento, e il campo vuoto si apre un'ora più tardi. */
const fineNonPrimaDi = computed(() => piuMinuti(form.start_time, 5) || undefined);
const fineDaCuiPartire = computed(() => piuMinuti(form.start_time, 60) || undefined);

// ── La ripetizione ───────────────────────────────────────────────────────────────────────────────────────────────
const UNITA = ['daily', 'weekly', 'monthly', 'yearly'];

const opzioniUnita = computed<OpzioneFiltroSelect[]>(() =>
    UNITA.map((value) => ({ value, label: trans(`portale.moduli.evento.unita.${value}.${Number(form.recurrence_interval) > 1 ? 'tanti' : 'uno'}`) })),
);

function cambiaRipete(acceso: boolean): void {
    siRipete.value = acceso;
    // Come nello studio: una ripetizione nuova parte da «ogni settimana».
    if (acceso && !form.recurrence_frequency) form.recurrence_frequency = 'weekly';
}

function cambiaUnita(valore: string | null): void {
    if (valore) form.recurrence_frequency = valore;
}

function cambiaGiorno(giorno: string): void {
    form.recurrence_by_day = form.recurrence_by_day.includes(giorno)
        ? form.recurrence_by_day.filter((g) => g !== giorno)
        : ORDINE_GIORNI.filter((g) => g === giorno || form.recurrence_by_day.includes(g));
}

// ── La categoria e i condomini ───────────────────────────────────────────────────────────────────────────────────
const opzioniCategorie = computed<OpzioneFiltroSelect[]>(() =>
    (props.categorie ?? []).map((c) => ({ value: String(c.id), label: c.name, dot: coloreDellaCategoria(c).punto })),
);

const opzioniCondomini = computed<OpzioneMultiSelect[]>(() =>
    (props.condomini ?? []).map((c) => ({ value: Number(c.id ?? c.value), label: String(c.nome ?? c.label ?? '') })),
);

function cambiaCategoria(valore: string | null): void {
    form.category_id = valore === null ? null : Number(valore);
}

function cambiaCondomini(valori: Array<string | number>): void {
    form.condomini_ids = valori.map((v) => Number(v));
}

// Il messaggio se ne va quando il campo cambia, non quando riceve il cursore: il salto al primo errore ce lo porta, e lo avrebbe cancellato.
usePuliziaErrori(form);

// ── Salva ────────────────────────────────────────────────────────────────────────────────────────────────────────
const CAMPI = {
    title: '#title',
    start_time: '#start_time',
    end_time: '#end_time',
    recurrence_frequency: '#recurrence_frequency',
    recurrence_interval: '#recurrence_interval',
    recurrence_by_day: '#MO',
    recurrence_until: '#recurrence_until',
    category_id: '#category_id',
    condomini_ids: '#condomini_ids',
};

/** «Fino al» per il server: la fine del giorno scelto; in modifica, lo stesso giorno di prima tiene l'ora che la serie aveva. */
function fineDaMandare(giorno: string): string {
    const prima = String(props.evento?.recurrence?.until ?? '');
    if (modifica && giorno && giorno === prima.slice(0, 10)) return prima;

    return fineDelGiorno(giorno);
}

function submit(): void {
    const ripete = siRipete.value && !soloQuesta;
    const richiesta = form.transform((d) => ({
        ...d,
        recurrence_frequency: ripete ? d.recurrence_frequency : null,
        recurrence_interval: ripete ? Math.max(1, Number(d.recurrence_interval) || 1) : 1,
        recurrence_by_day: ripete && d.recurrence_frequency === 'weekly' ? d.recurrence_by_day : [],
        recurrence_until: ripete ? fineDaMandare(d.recurrence_until) : '',
    }));
    const opzioni = {
        preserveScroll: true,
        onSuccess: () => {
            if (!modifica) form.reset();
        },
        onError: (errori: Record<string, string>) => scorriAlPrimoErrore(errori, { mappaCampi: CAMPI }),
    };

    if (modifica && props.evento) {
        richiesta.put(route(generateRoute('eventi.update'), { id: props.evento.id }), opzioni);
    } else {
        richiesta.post(route(generateRoute('eventi.store')), opzioni);
    }
}
</script>

<template>
    <AvvisoDelPortale />

    <form class="space-y-5 pb-24 lg:pb-0" novalidate @submit.prevent="submit">
        <h1 class="sr-only">{{ modifica ? trans('portale.moduli.evento.modifica') : trans('portale.moduli.evento.nuovo') }}</h1>

        <BarraDelDettaglio :torna-href="elenco" :torna-testo="trans('portale.agenda.titolo')" torna-azione="agenda" @guida="guidaAperta = true" />

        <div
            v-if="avvisoSerie"
            data-avviso-serie
            :data-serie="soloQuesta ? 'solo_questa' : 'tutta'"
            class="flex items-start gap-2.5 rounded-xl border border-border bg-card px-4 py-3 text-[13px] leading-relaxed text-foreground shadow-2xs"
        >
            <Repeat class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
            <span>{{ avvisoSerie }}</span>
        </div>

        <div class="grid grid-cols-1 items-start gap-5 md:grid-cols-[minmax(0,2fr)_minmax(0,340px)]">
            <div class="min-w-0 space-y-4">
                <SezioneDelModulo :titolo="trans('portale.moduli.evento.sezione')" :nota="trans('portale.moduli.obbligatori')">
                    <div class="space-y-1.5">
                        <label for="title" class="inline-flex items-center gap-1 text-xs font-semibold text-foreground">
                            <span>{{ trans('portale.moduli.evento.titolo') }}</span>
                            <span :class="CLASSE_ASTERISCO" aria-hidden="true">*</span>
                        </label>
                        <Input
                            id="title"
                            v-model="form.title"
                            :class="[CAMPO, form.errors.title ? CAMPO_ERRATO : '']"
                            :placeholder="trans('portale.moduli.evento.titolo_esempio')"
                        />
                        <InputError :message="form.errors.title" />
                    </div>

                    <div class="space-y-1.5">
                        <div class="flex items-center justify-between gap-2">
                            <label for="description" class="text-xs font-semibold text-foreground">{{ trans('portale.moduli.evento.descrizione') }}</label>
                            <span class="text-xs text-muted-foreground">{{ trans('portale.moduli.facoltativo') }}</span>
                        </div>
                        <Textarea
                            id="description"
                            v-model="form.description"
                            :class="[CAMPO_LUNGO, 'min-h-[5.5rem]', form.errors.description ? CAMPO_ERRATO : '']"
                            :placeholder="trans('portale.moduli.evento.descrizione_esempio')"
                        />
                        <InputError :message="form.errors.description" />
                    </div>

                    <div class="space-y-1.5">
                        <div class="flex items-center justify-between gap-2">
                            <label for="note" class="text-xs font-semibold text-foreground">{{ trans('portale.moduli.evento.note') }}</label>
                            <span class="text-xs text-muted-foreground">{{ trans('portale.moduli.facoltativo') }}</span>
                        </div>
                        <Textarea
                            id="note"
                            v-model="form.note"
                            :class="[CAMPO_LUNGO, 'min-h-[4rem]', form.errors.note ? CAMPO_ERRATO : '']"
                            :placeholder="trans('portale.moduli.evento.note_esempio')"
                        />
                        <InputError :message="form.errors.note" />
                    </div>
                </SezioneDelModulo>

                <SezioneDelModulo :titolo="trans('portale.moduli.evento.quando')">
                    <!-- Il calendario dello studio e della comunicazione programmata, mai i campi del browser (decisione 1297). -->
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div class="space-y-1.5">
                            <label for="start_time" class="inline-flex items-center gap-1 text-xs font-semibold text-foreground">
                                <span>{{ trans('portale.moduli.evento.inizio') }}</span>
                                <span :class="CLASSE_ASTERISCO" aria-hidden="true">*</span>
                            </label>
                            <SelettoreDataOra id="start_time" v-model="form.start_time" allinea="start" :errore="Boolean(form.errors.start_time)" />
                            <InputError :message="form.errors.start_time" />
                        </div>

                        <div class="space-y-1.5">
                            <label for="end_time" class="inline-flex items-center gap-1 text-xs font-semibold text-foreground">
                                <span>{{ trans('portale.moduli.evento.fine') }}</span>
                                <span :class="CLASSE_ASTERISCO" aria-hidden="true">*</span>
                            </label>
                            <SelettoreDataOra
                                id="end_time"
                                v-model="form.end_time"
                                :min="fineNonPrimaDi"
                                :proposta="fineDaCuiPartire"
                                :errore="Boolean(form.errors.end_time)"
                            />
                            <InputError :message="form.errors.end_time" />
                        </div>
                    </div>

                    <template v-if="!soloQuesta">
                    <div class="flex items-start justify-between gap-3 border-t border-border/70 pt-4">
                        <label for="recurrenceToggle" class="cursor-pointer">
                            <span class="block text-[13px] font-medium text-foreground">{{ trans('portale.moduli.evento.si_ripete') }}</span>
                            <span class="mt-0.5 block text-xs leading-snug text-muted-foreground">{{ trans('portale.moduli.evento.si_ripete_testo') }}</span>
                        </label>
                        <Switch id="recurrenceToggle" :model-value="siRipete" size="sm" class="mt-1 shrink-0" @update:model-value="cambiaRipete" />
                    </div>

                    <div v-if="siRipete" data-ricorrenza class="space-y-4">
                        <div class="space-y-1.5">
                            <label for="recurrence_interval" class="text-xs font-semibold text-foreground">{{ trans('portale.moduli.evento.ogni') }}</label>
                            <div class="grid grid-cols-[128px_minmax(0,1fr)] gap-2">
                                <NumberField id="recurrence_interval" v-model="form.recurrence_interval" :min="1" :step="1" interi>
                                    <NumberFieldContent :class="form.errors.recurrence_interval ? CAMPO_ERRATO : ''">
                                        <NumberFieldDecrement />
                                        <NumberFieldInput />
                                        <NumberFieldIncrement />
                                    </NumberFieldContent>
                                </NumberField>
                                <MenuFiltroSelect
                                    id="recurrence_frequency"
                                    :model-value="form.recurrence_frequency"
                                    :options="opzioniUnita"
                                    :searchable="false"
                                    :clearable="false"
                                    altezza-media
                                    :errore="Boolean(form.errors.recurrence_frequency)"
                                    :aria-label="trans('portale.moduli.evento.ogni_quanto')"
                                    @update:model-value="cambiaUnita"
                                />
                            </div>
                            <InputError :message="form.errors.recurrence_interval || form.errors.recurrence_frequency" />
                        </div>

                        <div v-if="form.recurrence_frequency === 'weekly'" class="space-y-1.5">
                            <span class="text-xs font-semibold text-foreground">{{ trans('portale.moduli.evento.nei_giorni') }}</span>
                            <div class="flex flex-wrap gap-1.5">
                                <button
                                    v-for="giorno in ORDINE_GIORNI"
                                    :id="giorno"
                                    :key="giorno"
                                    type="button"
                                    :data-giorno-settimana="giorno"
                                    :aria-pressed="form.recurrence_by_day.includes(giorno)"
                                    class="inline-flex h-8 min-w-11 cursor-pointer items-center justify-center rounded-md border px-2 text-xs font-semibold transition-colors"
                                    :class="
                                        form.recurrence_by_day.includes(giorno)
                                            ? 'border-foreground bg-foreground text-background'
                                            : 'border-border bg-card text-foreground hover:bg-muted/70'
                                    "
                                    @click="cambiaGiorno(giorno)"
                                >
                                    {{ trans(`portale.moduli.evento.giorni.${giorno.toLowerCase()}`) }}
                                </button>
                            </div>
                            <InputError :message="form.errors.recurrence_by_day" />
                        </div>

                        <div class="space-y-1.5">
                            <div class="flex items-center justify-between gap-2">
                                <div class="flex min-h-[20px] items-center gap-1.5">
                                    <label for="recurrence_until" class="text-xs font-semibold text-foreground">{{ trans('portale.moduli.evento.fino_al') }}</label>
                                    <SuggerimentoDellaI :testo="trans('portale.moduli.evento.fino_al_testo')" />
                                </div>
                                <span class="text-xs text-muted-foreground">{{ trans('portale.moduli.facoltativo') }}</span>
                            </div>
                            <CampoGiorno
                                id="recurrence_until"
                                v-model="form.recurrence_until"
                                :min="form.start_time.slice(0, 10) || undefined"
                                svuotabile
                                class="h-9 text-sm"
                            />
                            <InputError :message="form.errors.recurrence_until" />
                        </div>
                    </div>
                    </template>
                </SezioneDelModulo>
            </div>

            <div class="min-w-0 space-y-4">
                <SezioneDelModulo :titolo="trans('portale.moduli.evento.dove')">
                    <div class="space-y-1.5">
                        <label for="category_id" class="inline-flex items-center gap-1 text-xs font-semibold text-foreground">
                            <span>{{ trans('portale.moduli.evento.categoria') }}</span>
                            <span :class="CLASSE_ASTERISCO" aria-hidden="true">*</span>
                        </label>
                        <MenuFiltroSelect
                            id="category_id"
                            :model-value="form.category_id ? String(form.category_id) : null"
                            :options="opzioniCategorie"
                            :searchable="opzioniCategorie.length > 10"
                            :clearable="false"
                            altezza-media
                            :placeholder="trans('portale.moduli.evento.categoria_scegli')"
                            :placeholder-ricerca="trans('portale.moduli.cerca')"
                            :testo-vuoto="trans('portale.moduli.nessun_risultato')"
                            :errore="Boolean(form.errors.category_id)"
                            @update:model-value="cambiaCategoria"
                        />
                        <InputError :message="form.errors.category_id" />
                    </div>

                    <div class="space-y-1.5">
                        <label for="condomini_ids" class="inline-flex items-center gap-1 text-xs font-semibold text-foreground">
                            <span>{{ trans('portale.moduli.evento.condomini') }}</span>
                            <span :class="CLASSE_ASTERISCO" aria-hidden="true">*</span>
                        </label>
                        <MenuFiltroMultiSelect
                            id="condomini_ids"
                            :model-value="form.condomini_ids"
                            :options="opzioniCondomini"
                            :placeholder="trans('portale.moduli.evento.condomini_scegli')"
                            :placeholder-ricerca="trans('portale.moduli.cerca')"
                            :testo-vuoto="trans('portale.moduli.nessun_risultato')"
                            :etichetta-singolare="trans('portale.moduli.condominio_scelto')"
                            :etichetta-plurale="trans('portale.moduli.condomini_scelti')"
                            :errore="Boolean(form.errors.condomini_ids)"
                            @update:model-value="cambiaCondomini"
                        />
                        <InputError :message="form.errors.condomini_ids" />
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

    <GuidaDelModulo :open="guidaAperta" famiglia="evento" @update:open="guidaAperta = $event" />
</template>
