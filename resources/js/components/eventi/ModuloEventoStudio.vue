<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Il modulo di un evento dell'agenda dello studio (decisione 935), per «Nuovo evento» e «Modifica evento».
 *
 * - In alto: «‹ Agenda» a sinistra, «Guida» a destra. «Salva» e «Annulla» solo in basso (decisione 924).
 * - A sinistra: l'evento (titolo, descrizione, note), quando (inizio, fine, «Si ripete»), i destinatari.
 * - Inizio e fine hanno il campo della comunicazione programmata (`SelettoreDataOra`). La fine viene dopo l'inizio: il suo calendario si apre sul giorno
 *   dell'inizio, e ciò che viene prima è spento.
 * - A destra: «Chi lo vede» e la categoria, con «+ Nuova» per aggiungerne una senza uscire dal modulo (Coda 936).
 * - Una serie in modifica dice in testa se si cambia una data sola o tutta la serie. Una data sola non si ripete, e inizio e
 *   fine sono quelli di quella data, non della prima della serie.
 * - «Chi lo vede» si sceglie solo con «Pubblica scadenze in agenda»: senza, il server tiene allo studio un evento nuovo
 *   (`CreateEventoRequest`) e lascia com'è uno che si modifica (`EditEventoRequest`, come il core dalla Coda 396). Un
 *   promemoria privato, come la scadenza di una rata, resta privato.
 */
import { computed, onMounted, ref } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import { BookOpen, Check, ChevronLeft, LoaderCircle, Plus, Repeat, X } from 'lucide-vue-next';
import AvvisoNonSalvato from '@/components/AvvisoNonSalvato.vue';
import CampoGiorno from '@/components/CampoGiorno.vue';
import InputError from '@/components/InputError.vue';
import MenuFiltroMultiSelect, { type OpzioneMultiSelect } from '@/components/MenuFiltroMultiSelect.vue';
import MenuFiltroSelect, { type OpzioneFiltroSelect } from '@/components/MenuFiltroSelect.vue';
import SelettoreDataOra from '@/components/SelettoreDataOra.vue';
import FinestraCategoriaEvento from '@/components/eventi/FinestraCategoriaEvento.vue';
import GuidaAgendaStudio from '@/components/eventi/GuidaAgendaStudio.vue';
import { Input } from '@/components/ui/input';
import { NumberField, NumberFieldContent, NumberFieldDecrement, NumberFieldIncrement, NumberFieldInput } from '@/components/ui/number-field';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { usePermission } from '@/composables/permissions';
import { Permission } from '@/enums/Permission';
import { chiLoVede, comeSiRipete, fineDelGiorno, fraseDellaRicorrenza, giornoInFrase, ORDINE_GIORNI, piuMinuti, spostaAlGiorno } from '@/lib/eventi/agenda';
import { coloreDellaCategoria } from '@/lib/eventi/coloriCategorie';
import { scorriAlPrimoErrore } from '@/lib/scorrimentoAlPrimoErrore';
import type { Building } from '@/types/buildings';
import type { CategoriaEvento } from '@/types/categorie-eventi';
import type { EventoDaModificare } from '@/types/eventi';

const props = defineProps<{
    condomini: Building[];
    categorie: CategoriaEvento[];
    evento?: EventoDaModificare | null;
    mode?: string | null;
    occurrenceDate?: string | null;
    /** Un evento nuovo dal calendario (Coda 1055): inizio e fine già scritti. */
    inizio?: string | null;
    fine?: string | null;
    /** Un evento nuovo da «Azioni» della dashboard dello studio (decisione 1469): il condominio scelto in alto, già controllato dal server. */
    condominioGiaScelto?: number | null;
}>();

const { generatePath, generateRoute, hasPermission } = usePermission();

const guidaAperta = ref(false);
const ritorno = computed(() => route(generateRoute('eventi.index')));

// ── La serie ─────────────────────────────────────────────────────────────────────────────────────────────────────
const modifica = Boolean(props.evento);
const serie = Boolean(props.evento?.recurrence_id);
/** Una data sola di una serie: la chiede l'elenco con `mode=only_this` e la data. Senza la data si cambia tutta la serie. */
const soloQuesta = serie && props.mode === 'only_this' && Boolean(props.occurrenceDate);
const modo = serie && !soloQuesta ? 'all' : 'only_this';

const date = soloQuesta && props.evento
    ? spostaAlGiorno(props.evento.start_time, props.evento.end_time, String(props.occurrenceDate))
    : { inizio: props.evento?.start_time ?? props.inizio ?? '', fine: props.evento?.end_time ?? props.fine ?? '' };

const form = useForm({
    title: props.evento?.title ?? '',
    description: props.evento?.description ?? '',
    note: props.evento?.note ?? '',
    start_time: date.inizio,
    end_time: date.fine,
    category_id: (props.evento?.category_id ?? null) as number | null,
    condomini_ids: [...(props.evento?.condomini_ids ?? (props.condominioGiaScelto ? [props.condominioGiaScelto] : []))] as number[],
    anagrafiche: (props.evento?.anagrafiche ?? []).map((a) => a.id) as number[],
    visibility: props.evento?.visibility ?? 'public',
    recurrence_frequency: props.evento?.recurrence?.frequency ?? 'weekly',
    recurrence_interval: (props.evento?.recurrence?.interval ?? 1) as number | null,
    recurrence_by_day: [...(props.evento?.recurrence?.by_day ?? [])] as string[],
    recurrence_until: props.evento?.recurrence?.until ? String(props.evento.recurrence.until).slice(0, 10) : '',
});

const siRipete = ref(Boolean(props.evento?.recurrence?.frequency) && !soloQuesta);

const avvisoSerie = computed(() => {
    if (!serie || !props.evento) return null;
    if (soloQuesta) return { forte: `solo la data di ${giornoInFrase(String(props.occurrenceDate).slice(0, 10))}`, resto: ': le altre date della serie restano come sono.' };
    const come = comeSiRipete(props.evento.recurrence ?? null);
    const dal = props.evento.start_time.slice(0, 10).split('-').reverse().join('/');
    return { forte: 'tutta la serie', resto: come ? `: ${come.charAt(0).toLowerCase()}${come.slice(1)}, dal ${dal}.` : `, dal ${dal}.` };
});

// ── Inizio e fine ────────────────────────────────────────────────────────────────────────────────────────────────
/** Il server vuole la fine dopo l'inizio: il primo momento che si sceglie è cinque minuti dopo, il passo del campo. */
const fineNonPrimaDi = computed(() => piuMinuti(form.start_time, 5) || undefined);
/** Il campo vuoto della fine parte da un'ora dopo l'inizio: lo stesso giorno, quasi sempre. */
const fineDaCuiPartire = computed(() => piuMinuti(form.start_time, 60) || undefined);

// ── La ripetizione ───────────────────────────────────────────────────────────────────────────────────────────────
const UNITA: [string, string, string][] = [
    ['daily', 'giorno', 'giorni'],
    ['weekly', 'settimana', 'settimane'],
    ['monthly', 'mese', 'mesi'],
    ['yearly', 'anno', 'anni'],
];
const GIORNI: Record<string, string> = { MO: 'Lun', TU: 'Mar', WE: 'Mer', TH: 'Gio', FR: 'Ven', SA: 'Sab', SU: 'Dom' };

const opzioniUnita = computed<OpzioneFiltroSelect[]>(() =>
    UNITA.map(([value, uno, tanti]) => ({ value, label: Number(form.recurrence_interval) === 1 ? uno : tanti })),
);

const frase = computed(() =>
    fraseDellaRicorrenza({
        frequency: form.recurrence_frequency,
        interval: Number(form.recurrence_interval) || 1,
        by_day: form.recurrence_by_day,
        until: form.recurrence_until || null,
    }),
);

function cambiaUnita(valore: string | null): void {
    if (valore) form.recurrence_frequency = valore;
    form.clearErrors('recurrence_frequency');
}

function cambiaGiorno(giorno: string): void {
    form.recurrence_by_day = form.recurrence_by_day.includes(giorno)
        ? form.recurrence_by_day.filter((g) => g !== giorno)
        : ORDINE_GIORNI.filter((g) => g === giorno || form.recurrence_by_day.includes(g));
    form.clearErrors('recurrence_by_day');
}

// ── Chi lo vede ──────────────────────────────────────────────────────────────────────────────────────────────────
const puoPubblicare = computed(() => hasPermission([Permission.PUBLISH_EVENTS]));
const sceltaVede = ref<'portale' | 'studio'>(props.evento?.visibility === 'hidden' ? 'studio' : 'portale');

const opzioniVede: OpzioneFiltroSelect[] = [
    { value: 'portale', label: 'Nel portale', dot: 'bg-emerald-500 dark:bg-emerald-400' },
    { value: 'studio', label: 'Solo lo studio', dot: 'bg-neutral-400 dark:bg-zinc-500' },
];

/** «Nel portale» resta privato per un promemoria che lo era già: ogni condòmino vede solo il suo. */
const visibilitaDaMandare = computed(() => (sceltaVede.value === 'studio' ? 'hidden' : props.evento?.visibility === 'private' ? 'private' : 'public'));

const notaChiLoVede = computed(() => {
    if (!puoPubblicare.value) {
        if (!modifica) return 'Resta nell’agenda dello studio: nel portale lo mette chi può pubblicare.';
        return `Resta «${sceltaVede.value === 'studio' ? 'Solo lo studio' : 'Nel portale'}»: lo cambia chi può pubblicare.`;
    }
    switch (chiLoVede(visibilitaDaMandare.value, form.anagrafiche.length)) {
        case 'studio':
            return 'Resta nell’agenda dello studio: nel portale non si vede.';
        case 'persone':
            return 'Nel portale lo vedono solo le persone scelte.';
        case 'nessuno':
            return 'Nel portale lo vede solo chi scegli fra le persone.';
        default:
            return 'Nel portale lo vedono i condòmini dei condomini scelti; se scegli delle persone, solo loro.';
    }
});

function cambiaVede(valore: string | null): void {
    sceltaVede.value = valore === 'studio' ? 'studio' : 'portale';
    form.clearErrors('visibility');
}

// ── Categoria e destinatari ──────────────────────────────────────────────────────────────────────────────────────
const opzioniCategorie = computed<OpzioneFiltroSelect[]>(() =>
    (props.categorie ?? []).map((c) => ({ value: String(c.id), label: c.name, dot: coloreDellaCategoria(c).punto })),
);

function cambiaCategoria(valore: string | null): void {
    form.category_id = valore === null ? null : Number(valore);
    form.clearErrors('category_id');
}

// «+ Nuova» ricarica solo le categorie e gli errori: ciò che si è già scritto nell'evento resta. Quella appena aggiunta è già scelta.
const puoAggiungereCategorie = computed(() => hasPermission([Permission.CREATE_EVENTS]));
const nuovaCategoriaAperta = ref(false);

function categoriaAggiunta(nome: string): void {
    const trovata = (props.categorie ?? []).find((c) => c.name === nome);
    if (trovata) cambiaCategoria(String(trovata.id));
}

const opzioniCondomini = computed<OpzioneMultiSelect[]>(() =>
    (props.condomini ?? []).map((c: any) => ({ value: Number(c.value ?? c.id), label: String(c.label ?? c.nome ?? '') })),
);

const persone = ref<{ id: number; nome: string }[]>([...(props.evento?.anagrafiche ?? [])]);
const opzioniPersone = computed<OpzioneMultiSelect[]>(() => persone.value.map((p) => ({ value: p.id, label: p.nome })));

/** Le persone dei condomini scelti. Aprendo «Modifica» le scelte restano; cambiando i condomini si azzerano. */
async function caricaPersone(condomini: number[], azzera: boolean): Promise<void> {
    if (azzera) form.anagrafiche = [];
    if (condomini.length === 0) {
        persone.value = [];
        return;
    }
    try {
        const risposta = await axios.get(generatePath('fetch-anagrafiche'), { params: { condomini_ids: condomini } });
        const trovate = (risposta.data as { id: number; nome: string }[]).map((p) => ({ id: p.id, nome: p.nome }));
        const scelteFuori = azzera ? [] : (props.evento?.anagrafiche ?? []).filter((a) => !trovate.some((t) => t.id === a.id));
        persone.value = [...trovate, ...scelteFuori];
    } catch (errore) {
        console.error('Error fetching anagrafiche:', errore);
    }
}

onMounted(() => {
    if (form.condomini_ids.length > 0) caricaPersone(form.condomini_ids, false);
});

function cambiaCondomini(valori: Array<string | number>): void {
    form.condomini_ids = valori.map((v) => Number(v));
    form.clearErrors('condomini_ids');
    caricaPersone(form.condomini_ids, true);
}

function cambiaPersone(valori: Array<string | number>): void {
    form.anagrafiche = valori.map((v) => Number(v));
    form.clearErrors('anagrafiche');
}

// ── Salva ────────────────────────────────────────────────────────────────────────────────────────────────────────
const CAMPI = {
    title: '#title',
    start_time: '#start_time',
    end_time: '#end_time',
    recurrence_interval: '#recurrence_interval',
    recurrence_until: '#recurrence_until',
    condomini_ids: '#condomini_ids',
    anagrafiche: '#anagrafiche',
    visibility: '#visibility',
    category_id: '#category_id',
};

function submit(): void {
    const ripete = siRipete.value && !soloQuesta;
    const richiesta = form.transform((d) => ({
        ...d,
        visibility: visibilitaDaMandare.value,
        recurrence_frequency: ripete ? d.recurrence_frequency : null,
        recurrence_interval: ripete ? Math.max(1, Number(d.recurrence_interval) || 1) : 1,
        recurrence_by_day: ripete && d.recurrence_frequency === 'weekly' ? d.recurrence_by_day : [],
        // «Fino al» è un giorno intero: alla mezzanotte la regola lascerebbe fuori la data di quel giorno.
        recurrence_until: ripete ? fineDelGiorno(d.recurrence_until) : '',
        ...(modifica ? { mode: modo, occurrence_date: props.occurrenceDate ?? null } : {}),
    }));
    const opzioni = {
        preserveScroll: true,
        onError: (errori: Record<string, string>) => scorriAlPrimoErrore(errori, { mappaCampi: CAMPI }),
    };
    if (modifica && props.evento) {
        richiesta.put(route(generateRoute('eventi.update'), { evento: props.evento.id }), opzioni);
    } else {
        richiesta.post(route(generateRoute('eventi.store')), opzioni);
    }
}
</script>

<template>
    <form class="mx-auto w-full max-w-7xl space-y-5 px-4 pt-4 pb-24 sm:px-6 md:pt-6 md:pb-0" novalidate @submit.prevent="submit">
        <h1 class="sr-only">{{ modifica ? 'Modifica evento' : 'Nuovo evento' }}</h1>

        <!-- Barra superiore (decisione 924: ‹ Agenda | Guida; Salva e Annulla solo in basso) -->
        <div class="flex flex-wrap items-center justify-between gap-3">
            <Link
                :href="ritorno"
                data-azione="torna-agenda"
                class="inline-flex h-[30px] shrink-0 items-center gap-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-2.5 text-xs font-semibold text-foreground shadow-2xs transition-colors hover:bg-muted/70"
            >
                <ChevronLeft class="size-3.5 shrink-0" aria-hidden="true" />
                <span>Agenda</span>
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

        <div
            v-if="avvisoSerie"
            data-avviso-serie
            class="flex items-start gap-2.5 rounded-xl border border-border bg-card px-4 py-3 text-[13px] leading-relaxed text-foreground shadow-2xs"
        >
            <Repeat class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
            <span>Stai cambiando <strong>{{ avvisoSerie.forte }}</strong>{{ avvisoSerie.resto }}</span>
        </div>

        <div class="grid grid-cols-1 items-start gap-5 lg:grid-cols-[minmax(0,1fr)_380px]">
            <!-- COLONNA SINISTRA: l'evento, quando, i destinatari -->
            <div class="min-w-0 space-y-4">
                <section class="rounded-xl border border-border bg-card shadow-2xs">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-border/70 px-4 py-3 md:px-5">
                        <h2 class="text-sm font-semibold text-foreground">L’evento</h2>
                        <span class="text-xs text-muted-foreground">Campi obbligatori *</span>
                    </div>

                    <div class="space-y-4 p-4 md:p-5">
                        <div class="space-y-1.5">
                            <Label for="title" class="text-xs font-semibold text-foreground">
                                Titolo <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                            </Label>
                            <Input
                                id="title"
                                v-model="form.title"
                                class="h-9 rounded-lg border-border bg-card shadow-none"
                                :class="form.errors.title ? 'border-red-500 dark:border-red-400' : ''"
                                placeholder="Es. verifica periodica dell'ascensore"
                                @input="form.clearErrors('title')"
                            />
                            <InputError :message="form.errors.title" />
                        </div>

                        <div class="space-y-1.5">
                            <div class="flex items-center justify-between gap-2">
                                <Label for="description" class="text-xs font-semibold text-foreground">Descrizione</Label>
                                <span class="text-xs text-muted-foreground">Facoltativa</span>
                            </div>
                            <Textarea
                                id="description"
                                v-model="form.description"
                                class="min-h-[5.5rem] rounded-lg border-border bg-card shadow-none"
                                :class="form.errors.description ? 'border-red-500 dark:border-red-400' : ''"
                                placeholder="Che cosa succede e che cosa serve sapere: la leggono anche i condòmini nel portale"
                                @input="form.clearErrors('description')"
                            />
                            <InputError :message="form.errors.description" />
                        </div>

                        <div class="space-y-1.5">
                            <div class="flex items-center justify-between gap-2">
                                <Label for="note" class="text-xs font-semibold text-foreground">Note</Label>
                                <span class="text-xs text-muted-foreground">Facoltative</span>
                            </div>
                            <Textarea
                                id="note"
                                v-model="form.note"
                                class="min-h-[4rem] rounded-lg border-border bg-card shadow-none"
                                :class="form.errors.note ? 'border-red-500 dark:border-red-400' : ''"
                                placeholder="Un appunto in più"
                                @input="form.clearErrors('note')"
                            />
                            <InputError :message="form.errors.note" />
                        </div>
                    </div>
                </section>

                <section data-sezione="quando" class="rounded-xl border border-border bg-card shadow-2xs">
                    <div class="border-b border-border/70 px-4 py-3 md:px-5">
                        <h2 class="text-sm font-semibold text-foreground">Quando</h2>
                    </div>

                    <div class="space-y-4 p-4 md:p-5">
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div class="space-y-1.5">
                                <Label for="start_time" class="text-xs font-semibold text-foreground">
                                    Inizio <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                                </Label>
                                <SelettoreDataOra
                                    id="start_time"
                                    v-model="form.start_time"
                                    allinea="start"
                                    :errore="Boolean(form.errors.start_time)"
                                    @update:model-value="form.clearErrors('start_time')"
                                />
                                <InputError :message="form.errors.start_time" />
                            </div>

                            <div class="space-y-1.5">
                                <Label for="end_time" class="text-xs font-semibold text-foreground">
                                    Fine <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                                </Label>
                                <SelettoreDataOra
                                    id="end_time"
                                    v-model="form.end_time"
                                    :min="fineNonPrimaDi"
                                    :proposta="fineDaCuiPartire"
                                    :errore="Boolean(form.errors.end_time)"
                                    @update:model-value="form.clearErrors('end_time')"
                                />
                                <InputError :message="form.errors.end_time" />
                            </div>
                        </div>

                        <template v-if="!soloQuesta">
                            <div class="flex items-start justify-between gap-3 border-t border-border/70 pt-4">
                                <label for="ripete" class="cursor-pointer">
                                    <span class="block text-[13px] font-medium text-foreground">Si ripete</span>
                                    <span class="mt-0.5 block text-xs leading-snug text-muted-foreground">
                                        Per ciò che torna: le pulizie, le letture dei contatori, i controlli.
                                    </span>
                                </label>
                                <Switch id="ripete" v-model="siRipete" size="sm" class="mt-1 shrink-0" />
                            </div>

                            <div v-if="siRipete" data-ricorrenza class="space-y-4">
                                <div class="space-y-1.5">
                                    <Label for="recurrence_interval" class="text-xs font-semibold text-foreground">Ogni</Label>
                                    <div class="grid grid-cols-[128px_minmax(0,1fr)] gap-2">
                                        <NumberField
                                            id="recurrence_interval"
                                            v-model="form.recurrence_interval"
                                            :min="1"
                                            :step="1"
                                            interi
                                            @update:model-value="form.clearErrors('recurrence_interval')"
                                        >
                                            <NumberFieldContent :class="form.errors.recurrence_interval ? 'border-red-500 dark:border-red-400' : ''">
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
                                            aria-label="Ogni quanto"
                                            @update:model-value="cambiaUnita"
                                        />
                                    </div>
                                    <InputError :message="form.errors.recurrence_interval || form.errors.recurrence_frequency" />
                                </div>

                                <div v-if="form.recurrence_frequency === 'weekly'" class="space-y-1.5">
                                    <span class="text-xs font-semibold text-foreground">Nei giorni</span>
                                    <div class="flex flex-wrap gap-1.5">
                                        <button
                                            v-for="giorno in ORDINE_GIORNI"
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
                                            {{ GIORNI[giorno] }}
                                        </button>
                                    </div>
                                    <InputError :message="form.errors.recurrence_by_day" />
                                </div>

                                <div class="space-y-1.5">
                                    <div class="flex items-center justify-between gap-2">
                                        <Label for="recurrence_until" class="text-xs font-semibold text-foreground">Fino al</Label>
                                        <span class="text-xs text-muted-foreground">Facoltativo</span>
                                    </div>
                                    <CampoGiorno
                                        id="recurrence_until"
                                        v-model="form.recurrence_until"
                                        :min="form.start_time.slice(0, 10) || undefined"
                                        svuotabile
                                        class="h-9 text-sm"
                                        @update:model-value="form.clearErrors('recurrence_until')"
                                    />
                                    <InputError :message="form.errors.recurrence_until" />
                                </div>

                                <p
                                    v-if="frase"
                                    data-frase-ricorrenza
                                    class="flex items-start gap-2 rounded-lg border border-border bg-muted/40 px-3 py-2 text-xs leading-relaxed text-foreground"
                                >
                                    <Repeat class="mt-0.5 size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span>{{ frase }}</span>
                                </p>
                            </div>
                        </template>
                    </div>
                </section>

                <section class="rounded-xl border border-border bg-card shadow-2xs">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-border/70 px-4 py-3 md:px-5">
                        <h2 class="text-sm font-semibold text-foreground">Destinatari</h2>
                        <span class="text-xs text-muted-foreground">Chi lo riceve</span>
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
                                :options="opzioniPersone"
                                :disabled="form.condomini_ids.length === 0"
                                :placeholder="form.condomini_ids.length === 0 ? 'Scegli prima un condominio' : 'Tutti i condòmini dei condomini scelti'"
                                placeholder-ricerca="Cerca persona…"
                                testo-vuoto="Nessuna persona trovata"
                                etichetta-singolare="persona scelta"
                                etichetta-plurale="persone scelte"
                                :errore="Boolean(form.errors.anagrafiche)"
                                @update:model-value="cambiaPersone"
                            />
                            <p class="text-xs leading-relaxed text-muted-foreground">
                                Solo se è per qualcuno in particolare. Cambiando i condomini, la scelta si azzera.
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
                        <div class="space-y-1.5" data-chi-lo-vede-modulo>
                            <template v-if="puoPubblicare">
                                <Label for="visibility" class="text-xs font-semibold text-foreground">
                                    Chi lo vede <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                                </Label>
                                <MenuFiltroSelect
                                    id="visibility"
                                    :model-value="sceltaVede"
                                    :options="opzioniVede"
                                    :searchable="false"
                                    :clearable="false"
                                    altezza-media
                                    :errore="Boolean(form.errors.visibility)"
                                    aria-label="Chi lo vede"
                                    @update:model-value="cambiaVede"
                                />
                            </template>
                            <p v-else class="text-xs font-semibold text-foreground">Chi lo vede</p>
                            <p data-nota-chi-lo-vede class="text-xs leading-relaxed text-muted-foreground">{{ notaChiLoVede }}</p>
                            <InputError :message="form.errors.visibility" />
                        </div>

                        <div class="space-y-1.5">
                            <Label for="category_id" class="text-xs font-semibold text-foreground">
                                Categoria <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                            </Label>
                            <div class="flex items-start gap-2">
                                <div class="min-w-0 flex-1">
                                    <MenuFiltroSelect
                                        id="category_id"
                                        :model-value="form.category_id === null ? null : String(form.category_id)"
                                        :options="opzioniCategorie"
                                        :searchable="opzioniCategorie.length > 10"
                                        :clearable="false"
                                        altezza-media
                                        placeholder="Scegli una categoria"
                                        placeholder-ricerca="Cerca categoria…"
                                        testo-vuoto="Nessuna categoria trovata"
                                        :errore="Boolean(form.errors.category_id)"
                                        aria-label="Categoria"
                                        @update:model-value="cambiaCategoria"
                                    />
                                </div>
                                <button
                                    v-if="puoAggiungereCategorie"
                                    type="button"
                                    data-azione="nuova-categoria"
                                    aria-label="Nuova categoria"
                                    class="inline-flex h-9 shrink-0 cursor-pointer items-center gap-1.5 rounded-lg border border-border bg-card px-3 text-xs font-semibold text-foreground shadow-2xs transition-colors hover:bg-muted/70"
                                    @click="nuovaCategoriaAperta = true"
                                >
                                    <Plus class="size-3.5 shrink-0" aria-hidden="true" />
                                    <span>Nuova</span>
                                </button>
                            </div>
                            <InputError :message="form.errors.category_id" />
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

        <FinestraCategoriaEvento v-model:open="nuovaCategoriaAperta" :categorie="categorie ?? []" :ricarica="['categorie', 'errors']" @salvata="categoriaAggiunta" />
        <GuidaAgendaStudio v-model:open="guidaAperta" :variante="modifica ? 'modifica' : 'nuovo'" />
    </form>
</template>
