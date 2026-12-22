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
import { AlertCircle, Bell, BookOpen, Check, ChevronLeft, LoaderCircle, X } from 'lucide-vue-next';
import GuidaNuovaComunicazioneStudio from '@/components/comunicazioni/GuidaNuovaComunicazioneStudio.vue';
import EditorTestoSemplice from '@/components/EditorTestoSemplice.vue';
import InputError from '@/components/InputError.vue';
import MenuFiltroMultiSelect, { type OpzioneMultiSelect } from '@/components/MenuFiltroMultiSelect.vue';
import MenuFiltroSelect, { type OpzioneFiltroSelect } from '@/components/MenuFiltroSelect.vue';
import RigaDelPortaleSpento, { type StatoDelPortale } from '@/components/portale/RigaDelPortaleSpento.vue';
import StoriaDellaScheda from '@/components/registroModifiche/StoriaDellaScheda.vue';
import SelettoreDataOra from '@/components/SelettoreDataOra.vue';
import { Switch } from '@/components/ui/switch';
import { usePermission } from '@/composables/permissions';
import { Permission } from '@/enums/Permission';
import AppLayout from '@/layouts/AppLayout.vue';
import { rigaServeApprovazione } from '@/lib/pubblicazione';
import type { BreadcrumbItem } from '@/types';
import type { Anagrafica } from '@/types/anagrafiche';
import type { Building } from '@/types/buildings';
import type { Comunicazione } from '@/types/comunicazioni';

interface ProgrammazioneProp {
    puo_programmare: boolean;
    fuso: string;
    pianificatore_attivo: boolean;
    adesso: string;
}

type ModalitaPubblicazione = 'published' | 'draft' | 'scheduled';

const { generatePath, generateRoute, hasPermission } = usePermission();

const props = defineProps<{
    comunicazione: Comunicazione;
    condomini: Building[];
    anagrafiche: Anagrafica[];
    // «Commenti in moderazione» la cambia solo chi può approvare i commenti: per gli altri resta com'è, e la casella non c'è.
    puo_scegliere_moderazione?: boolean;
    programmazione?: ProgrammazioneProp | null;
    // Il portale dei condòmini spento: la comunicazione si salva come bozza, senza programmazione né avvisi, e la riga dice perché (decisione 332).
    portale?: StatoDelPortale | null;
    // Chi non può togliere la bozza a una comunicazione approvata non ha «Pubblicata» fra le scelte; la frase la manda il server (Coda 695).
    pubblicazione?: { puo_pubblicare: boolean; nota: string | null } | null;
}>();

const breadcrumbs: BreadcrumbItem[] = [];
const guidaAperta = ref(false);
const anagraficheOptions = ref<Anagrafica[]>(props.anagrafiche);

/**
 * Col portale dei condòmini spento: una bozza (o una programmata) resta bozza, senza «Pubblicata» né programmazione, e la riga dice perché; una già
 * pubblicata resta pubblicata, ma senza programmazione e senza «Avvisa i destinatari», perché non parte nessuna email.
 */
const portaleSpento = computed(() => props.portale?.acceso === false);
const bozzaColPortaleSpento = computed(() => portaleSpento.value && !props.comunicazione?.is_published);

/**
 * Coda 1251 (decisione 1719): chiesta adesso la conferma di lettura di una comunicazione già in bacheca, al salvataggio parte l'email «Comunicazione da
 * confermare» a chi la vede già. Si dice qui, prima di «Salva». Rimessa in bozza nella stessa modifica, o col portale spento, non parte niente.
 */
const parteLaConferma = computed(
    () =>
        Boolean((form as any).chiedi_presa_visione) &&
        !props.comunicazione?.chiedi_presa_visione &&
        Boolean(props.comunicazione?.is_published) &&
        Boolean(props.comunicazione?.is_approved) &&
        statoSelezionato.value === 'published' &&
        !portaleSpento.value,
);

const puoPubblicare = computed(() => props.pubblicazione?.puo_pubblicare !== false);
const puoProgrammare = computed(() => Boolean(props.programmazione?.puo_programmare) && !portaleSpento.value);

const isProgrammataIniziale = Boolean(!props.comunicazione?.is_published && props.comunicazione?.data_programmata);

const statoSelezionato = ref<ModalitaPubblicazione>(
    bozzaColPortaleSpento.value
        ? 'draft'
        : isProgrammataIniziale
          ? 'scheduled'
          : props.comunicazione?.is_published !== undefined && !Boolean(props.comunicazione.is_published)
            ? 'draft'
            : 'published',
);

const form = useForm({
    subject: props.comunicazione?.subject ?? '',
    description: props.comunicazione?.description ?? '',
    priority: props.comunicazione?.priority ?? '',
    stato: '',
    condomini_ids: props.comunicazione?.condomini?.options?.map((c) => c.value) ?? [],
    can_comment: !!props.comunicazione?.can_comment,
    ...(props.comunicazione?.commenti_moderati !== undefined ? { commenti_moderati: Boolean(props.comunicazione.commenti_moderati) } : {}),
    ...(props.comunicazione?.chiedi_presa_visione !== undefined ? { chiedi_presa_visione: Boolean(props.comunicazione.chiedi_presa_visione) } : {}),
    is_featured: !!props.comunicazione?.is_featured,
    is_published: props.comunicazione?.is_published !== undefined ? Boolean(props.comunicazione.is_published) : true,
    anagrafiche: (props.comunicazione?.anagrafiche ?? []).map((anagrafica) => anagrafica.id),
    // ⚠️ Parte **sempre spenta**, a ogni apertura del modulo. Un avviso a tutto il condominio
    // non deve essere il comportamento predefinito di un salvataggio: chi corregge un refuso
    // non se lo aspetta, e se ne accorge solo quando gli rispondono in venti.
    avvisa_destinatari: false,
    data_programmata: (isProgrammataIniziale && props.portale?.acceso !== false ? props.comunicazione.data_programmata : null) as string | null,
});

const opzioniCondomini = computed<OpzioneMultiSelect[]>(() =>
    (props.condomini ?? []).map((c: any) => ({
        value: Number(c.value ?? c.id),
        label: String(c.label ?? c.nome ?? ''),
    })),
);

const opzioniAnagrafiche = computed<OpzioneMultiSelect[]>(() =>
    anagraficheOptions.value.map((a) => ({
        value: a.id,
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

    return 'Visibile in bacheca per i destinatari della comunicazione.';
});

function scegliPubblicazione(nuovo: ModalitaPubblicazione): void {
    if ((nuovo === 'scheduled' && !puoProgrammare.value) || (nuovo === 'published' && !puoPubblicare.value)) {
        return;
    }

    statoSelezionato.value = nuovo;
    form.clearErrors('is_published');
    form.clearErrors('data_programmata');

    if (nuovo === 'scheduled') {
        form.is_published = false;
        if (!form.data_programmata && props.comunicazione?.data_programmata) {
            form.data_programmata = props.comunicazione.data_programmata;
        }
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

// All'apertura l'elenco dei destinatari si restringe alle anagrafiche dei palazzi della comunicazione,
// ma i destinatari salvati restano scelti, anche quelli che nel frattempo non sono più nel palazzo:
// aperta e salvata senza toccare niente, la comunicazione resta indirizzata a chi lo era. Il
// montaggio carica solo l'elenco, senza filtrare i destinatari scelti (`filtraScelti` falso).
onMounted(() => {
    void caricaAnagrafiche(form.condomini_ids, false);
});

watch(
    () => props.comunicazione,
    (newComunicazione) => {
        // Anche dopo un errore la pagina torna dal server, e un «creata 5 minuti fa» cambiato basta a far scattare questa copia: chi ha
        // già scritto qualcosa tiene tutto com'è, palazzi e destinatari compresi.
        if (form.isDirty) return;
        if (newComunicazione) {
            form.condomini_ids = newComunicazione.condomini?.options?.map((c) => c.value) ?? [];
            form.anagrafiche = newComunicazione.anagrafiche?.map((a) => a.id) ?? [];
            form.subject = newComunicazione.subject;
            form.description = newComunicazione.description;
            form.priority = newComunicazione.priority;
            form.is_published = Boolean(newComunicazione.is_published);
            form.can_comment = !!newComunicazione.can_comment;
            if (newComunicazione.commenti_moderati !== undefined) {
                (form as any).commenti_moderati = Boolean(newComunicazione.commenti_moderati);
            }
            if (newComunicazione.chiedi_presa_visione !== undefined) {
                (form as any).chiedi_presa_visione = Boolean(newComunicazione.chiedi_presa_visione);
            }
            form.is_featured = !!newComunicazione.is_featured;
            const isProg = Boolean(!newComunicazione.is_published && newComunicazione.data_programmata);
            const prog = isProg && !portaleSpento.value;
            statoSelezionato.value = prog ? 'scheduled' : newComunicazione.is_published ? 'published' : 'draft';
            form.data_programmata = prog ? (newComunicazione.data_programmata ?? null) : null;
            // Da qui si riparte: senza, questi dati sembrerebbero scritti a mano e l'aggiornamento dopo non passerebbe.
            form.defaults();
        }
    },
    { deep: true },
);

/** Gli stessi palazzi, in qualunque ordine: riassegnarli (il `watch` delle props, a chi non ha toccato niente) non è cambiarli. */
const stessiPalazzi = (nuovi: number[], vecchi: number[] | undefined): boolean =>
    vecchi !== undefined && nuovi.length === vecchi.length && nuovi.every((id) => vecchi.includes(id));

/** I palazzi e i destinatari che la comunicazione ha salvati (quelli che il server manda alla pagina). */
const palazziSalvati = (): number[] => props.comunicazione?.condomini?.options?.map((c) => c.value) ?? [];
const destinatariSalvati = () => (props.comunicazione?.anagrafiche ?? []).map((a) => a.id);

/**
 * Le anagrafiche dei palazzi scelti, per l'elenco dei destinatari. Con `filtraScelti` (i palazzi sono
 * cambiati) i destinatari che non sono fra quelle anagrafiche si tolgono, tranne, quando i palazzi sono
 * di nuovo quelli salvati, i destinatari salvati: tornare ai palazzi salvati non è sceglierne altri.
 * Senza `filtraScelti` (all'apertura) i destinatari restano. Un destinatario scelto che non è fra le anagrafiche dei palazzi resta
 * nell'elenco, con il nome che la comunicazione ha salvato, così si vede come scelto.
 */
const caricaAnagrafiche = async (condominiIds: number[], filtraScelti: boolean) => {
    let deiPalazzi: Anagrafica[] = [];

    if (condominiIds.length > 0) {
        try {
            const response = await axios.get(generatePath('fetch-anagrafiche'), {
                params: { condomini_ids: condominiIds },
            });

            deiPalazzi = (response.data ?? []).map((item: { id: number; nome: string }) => ({
                id: item.id,
                nome: item.nome,
            }));
        } catch (error) {
            console.error('Error fetching anagrafiche:', error);
            return;
        }
    }

    // La risposta vale solo per i palazzi di adesso: se nel frattempo sono cambiati (chi modifica ne ha
    // scelti altri), conta la risposta della richiesta che è partita dopo.
    if (!stessiPalazzi(condominiIds, form.condomini_ids)) {
        return;
    }

    const validIds = deiPalazzi.map((a) => a.id);

    if (filtraScelti) {
        const salvatiCheRestano = stessiPalazzi(condominiIds, palazziSalvati()) ? destinatariSalvati() : [];
        form.anagrafiche = form.anagrafiche.filter((id) => validIds.includes(id) || salvatiCheRestano.includes(id));
    }

    const sceltiFuori = (props.comunicazione?.anagrafiche ?? [])
        .filter((a) => form.anagrafiche.includes(a.id) && !validIds.includes(a.id))
        .map((a) => ({ id: a.id, nome: a.nome }) as Anagrafica);

    anagraficheOptions.value = [...deiPalazzi, ...sceltiFuori];
};

watch(
    () => form.condomini_ids,
    (nuovi: number[], vecchi: number[] | undefined) => {
        if (stessiPalazzi(nuovi, vecchi)) {
            return;
        }

        void caricaAnagrafiche(nuovi, true);
    },
);

// La modifica non approva (decisione 127.2): su una comunicazione non approvata la riga sotto la
// pubblicazione dice che «Pubblicata» da sola non la mostra ai condòmini; a chi approva le comunicazioni
// dice dove si approva (lo scudo nell'elenco, che vede solo lui), agli altri chi la approva.
const rigaApprovazione = computed(() =>
    rigaServeApprovazione('comunicazioni', props.comunicazione?.is_approved, hasPermission([Permission.APPROVE_COMUNICAZIONI])),
);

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

    form.put(route(generateRoute('comunicazioni.update'), { id: props.comunicazione.id }), {
        preserveScroll: true,
        onError: (errors) => {
            scorriAlPrimoErrore(errors, { mappaCampi: { is_published: '#stato' } });
        },
    });
};
</script>

<template>
    <Head :title="trans('comunicazioni.header.edit_communication_head')" />

    <AppLayout :breadcrumbs="breadcrumbs" sfondo="grigio">
        <div class="min-h-full">
            <form class="mx-auto w-full max-w-7xl space-y-5 px-4 pt-4 pb-24 sm:px-6 md:pt-6 md:pb-0" @submit.prevent="submit">
                <h1 class="sr-only">{{ trans('comunicazioni.header.edit_communication_title') }}</h1>

                <!-- Barra superiore compatta allineata a ComunicazioniNew e ComunicazioniView -->
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <Link
                        :href="route(generateRoute('comunicazioni.index'))"
                        prefetch
                        class="inline-flex h-[30px] items-center gap-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-2.5 text-xs font-medium text-foreground shadow-2xs transition-colors hover:bg-muted/70"
                    >
                        <ChevronLeft class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>{{ trans('comunicazioni.breadcrumbs.list') }}</span>
                    </Link>

                    <div
                        class="flex flex-wrap items-center gap-2 [&_button[data-testid='pulsante-storia']]:h-[30px] [&_button[data-testid='pulsante-storia']]:rounded-lg [&_button[data-testid='pulsante-storia']]:border-neutral-300 [&_button[data-testid='pulsante-storia']]:dark:border-neutral-700 [&_button[data-testid='pulsante-storia']]:dark:bg-neutral-800 [&_button[data-testid='pulsante-storia']]:dark:hover:bg-neutral-700 [&_button[data-testid='pulsante-storia']]:bg-card [&_button[data-testid='pulsante-storia']]:px-2.5 [&_button[data-testid='pulsante-storia']]:text-xs [&_button[data-testid='pulsante-storia']]:font-medium [&_button[data-testid='pulsante-storia']]:text-foreground [&_button[data-testid='pulsante-storia']]:shadow-2xs [&_button[data-testid='pulsante-storia']]:hover:bg-muted/70"
                    >
                        <StoriaDellaScheda tipo="comunicazione" :id="props.comunicazione.id" />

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

                <!-- Griglia 2 colonne: contenuto e notifica modifica a sinistra, destinatari e pubblicazione a destra -->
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

                        <!--
                          ⚠️ **Questa opzione non è una proprietà della comunicazione: è un'azione
                          che si compie salvando.** Per questo sta in un riquadro distinto e parte
                          sempre spenta: chi viene aggiunto alla platea riceve comunque l'avviso;
                          qui si decide solo per chi c'era già. Col portale spento non parte nessuna email: al suo posto la riga che lo dice
                          (su una comunicazione già pubblicata; su una bozza non c'è niente da avvisare).
                        -->
                        <RigaDelPortaleSpento
                            v-if="portaleSpento && !bozzaColPortaleSpento && props.portale"
                            :portale="props.portale"
                            testo="Il portale dei condòmini è spento: salvando non parte nessuna email ai destinatari."
                        />
                        <section
                            v-else-if="!portaleSpento"
                            data-riquadro="avvisa-destinatari"
                            class="rounded-xl border border-amber-200/80 bg-amber-50/45 p-4 shadow-2xs md:px-5 dark:border-amber-900/50 dark:bg-amber-950/20"
                        >
                            <div class="flex items-start justify-between gap-3">
                                <label for="avvisa_destinatari" class="flex min-w-0 cursor-pointer items-start gap-2.5">
                                    <span
                                        class="mt-0.5 inline-flex size-7 shrink-0 items-center justify-center rounded-lg border border-amber-200/90 bg-card text-amber-700 shadow-2xs dark:border-amber-900/60 dark:text-amber-300"
                                        aria-hidden="true"
                                    >
                                        <Bell class="size-3.5" />
                                    </span>
                                    <span class="min-w-0">
                                        <span class="block text-[13px] font-semibold text-amber-950 dark:text-amber-200">
                                            {{ trans('comunicazioni.label.notify_update') }}
                                        </span>
                                        <span class="mt-0.5 block text-xs leading-relaxed text-amber-900/80 dark:text-amber-200/75">
                                            {{ trans('comunicazioni.tooltip.notify_update') }}
                                        </span>
                                    </span>
                                </label>
                                <Switch
                                    id="avvisa_destinatari"
                                    v-model="form.avvisa_destinatari"
                                    size="sm"
                                    class="mt-1 shrink-0"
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

                                <RigaDelPortaleSpento v-if="bozzaColPortaleSpento && props.portale" :portale="props.portale" />

                                <div v-if="!bozzaColPortaleSpento" id="stato" class="space-y-1.5">
                                    <span class="block text-xs font-semibold text-foreground">Pubblicazione</span>
                                    <div
                                        role="radiogroup"
                                        aria-label="Pubblicazione"
                                        class="flex items-center gap-1 rounded-lg border border-border bg-muted/40 p-1"
                                    >
                                        <button
                                            v-if="puoPubblicare"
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
                                    <p
                                        v-if="!puoPubblicare && !form.errors.is_published"
                                        data-avviso="non-puoi-pubblicare"
                                        class="text-xs leading-relaxed text-muted-foreground"
                                    >
                                        {{ props.pubblicazione?.nota }}
                                    </p>
                                    <p
                                        v-if="rigaApprovazione"
                                        data-avviso="approvazione"
                                        class="text-xs leading-relaxed font-medium text-amber-700 dark:text-amber-400"
                                    >
                                        {{ trans(rigaApprovazione) }}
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
                                <div
                                    v-if="(form as any).chiedi_presa_visione !== undefined"
                                    class="flex items-start justify-between gap-3 pb-3.5"
                                >
                                    <label for="chiedi_presa_visione" class="cursor-pointer">
                                        <span class="block text-[13px] font-medium text-foreground">
                                            {{ trans('comunicazioni.label.ask_acknowledgement') }}
                                        </span>
                                        <span class="mt-0.5 block text-xs leading-snug text-muted-foreground">
                                            Aggiunge il tasto «{{ trans('comunicazioni.readings.confirm_button') }}» nel portale. Non ha valore legale.
                                        </span>
                                        <span
                                            v-if="parteLaConferma"
                                            data-avviso="parte-la-conferma"
                                            class="mt-1.5 block text-xs leading-snug text-amber-800 dark:text-amber-300"
                                        >
                                            {{ trans('comunicazioni.tooltip.ask_acknowledgement_email') }}
                                        </span>
                                    </label>
                                    <Switch
                                        id="chiedi_presa_visione"
                                        v-model="(form as any).chiedi_presa_visione"
                                        size="sm"
                                        class="mt-0.5 shrink-0"
                                    />
                                </div>

                                <div
                                    class="flex items-start justify-between gap-3"
                                    :class="(form as any).chiedi_presa_visione !== undefined ? 'py-3.5' : 'pb-3.5'"
                                >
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
                                    :class="
                                        (form as any).commenti_moderati !== undefined && props.puo_scegliere_moderazione !== false
                                            ? 'py-3.5'
                                            : 'pt-3.5'
                                    "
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
                                    v-if="(form as any).commenti_moderati !== undefined && props.puo_scegliere_moderazione !== false"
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
                                        v-model="(form as any).commenti_moderati"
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
                        :href="route(generateRoute('comunicazioni.index'))"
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
                        :href="route(generateRoute('comunicazioni.index'))"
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
