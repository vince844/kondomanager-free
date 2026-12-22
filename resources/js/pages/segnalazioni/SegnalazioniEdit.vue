<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { scorriAlPrimoErrore } from '@/lib/scorrimentoAlPrimoErrore';
import AvvisoNonSalvato from '@/components/AvvisoNonSalvato.vue';
import { Bell, BookOpen, Check, ChevronLeft, LoaderCircle, X } from 'lucide-vue-next';
import EditorTestoSemplice from '@/components/EditorTestoSemplice.vue';
import InputError from '@/components/InputError.vue';
import MenuFiltroMultiSelect, { type OpzioneMultiSelect } from '@/components/MenuFiltroMultiSelect.vue';
import MenuFiltroSelect, { type OpzioneFiltroSelect } from '@/components/MenuFiltroSelect.vue';
import RigaDelPortaleSpento, { type StatoDelPortale } from '@/components/portale/RigaDelPortaleSpento.vue';
import StoriaDellaScheda from '@/components/registroModifiche/StoriaDellaScheda.vue';
import GuidaNuovaSegnalazioneStudio from '@/components/segnalazioni/GuidaNuovaSegnalazioneStudio.vue';
import { Switch } from '@/components/ui/switch';
import { usePermission } from '@/composables/permissions';
import { Permission } from '@/enums/Permission';
import AppLayout from '@/layouts/AppLayout.vue';
import { rigaAssegnazione } from '@/lib/segnalazioni/assegnazione';
import type { BreadcrumbItem } from '@/types';
import type { Anagrafica } from '@/types/anagrafiche';
import type { Building } from '@/types/buildings';
import type { Segnalazione } from '@/types/segnalazioni';

const props = defineProps<{
    condomini: Building[];
    segnalazione: Segnalazione | any;
    anagrafiche: Anagrafica[];
    // «Commenti in moderazione» solo per chi può moderare: per gli altri il server ignora il campo.
    puo_scegliere_moderazione?: boolean;
    assegnazione?: any;
    // Decisione 1555 (1): col portale dei condòmini spento approvare o «Pubblicata» non pubblica e non manda l'email; la riga lo dice prima.
    portale?: StatoDelPortale | null;
    /** «Dove» (Coda 1179): le otto parti del palazzo con le parole dello studio, dal server. */
    dove_opzioni?: OpzioneFiltroSelect[];
}>();

const { generateRoute, hasPermission } = usePermission();
const urlElenco = computed(() => route(generateRoute('segnalazioni.index')));
const breadcrumbs: BreadcrumbItem[] = [];
const guidaAperta = ref(false);

// Gestione sicura del popolamento del condominio_id
const getInitialCondominioId = () => {
    if (props.segnalazione?.condominio?.option?.value) return props.segnalazione.condominio.option.value;
    if (props.segnalazione?.condominio?.id) return props.segnalazione.condominio.id;
    if (props.segnalazione?.condominio_id) return props.segnalazione.condominio_id;
    return '';
};

const form = useForm({
    subject: props.segnalazione?.subject ?? '',
    description: props.segnalazione?.description ?? '',
    priority: props.segnalazione?.priority ?? '',
    stato: props.segnalazione?.stato ?? '',
    assigned_to: props.segnalazione?.assegnata_a?.id ?? null,
    condominio_id: getInitialCondominioId(),
    dove: (props.segnalazione?.dove ?? null) as string | null,
    dove_altro: (props.segnalazione?.dove_altro ?? '') as string,
    can_comment: !!props.segnalazione?.can_comment,
    ...(props.segnalazione?.commenti_moderati !== undefined ? { commenti_moderati: Boolean(props.segnalazione.commenti_moderati) } : {}),
    is_featured: !!props.segnalazione?.is_featured,
    is_published: props.segnalazione?.is_published !== undefined ? Boolean(props.segnalazione.is_published) : true,
    is_approved: Boolean(props.segnalazione?.is_approved),
    anagrafiche: props.segnalazione?.anagrafiche?.map((a: Anagrafica) => a.id) || [],
    // Parte sempre spenta — vedi la nota gemella in `comunicazioni/ComunicazioniEdit.vue`.
    avvisa_destinatari: false,
});

onMounted(() => {
    form.anagrafiche = props.segnalazione?.anagrafiche?.map((a: Anagrafica) => a.id) || [];
});

watch(
    () => props.segnalazione,
    (newSegnalazione) => {
        // Anche dopo un errore la pagina torna dal server, e un «creata 5 minuti fa» cambiato basta a far scattare questa copia: chi ha
        // già scritto qualcosa tiene tutto com'è, condominio e destinatari compresi.
        if (form.isDirty) return;
        if (newSegnalazione) {
            form.subject = newSegnalazione.subject;
            form.description = newSegnalazione.description;
            form.priority = newSegnalazione.priority;
            form.stato = newSegnalazione.stato;
            form.assigned_to = newSegnalazione.assegnata_a?.id ?? null;
            form.condominio_id = getInitialCondominioId();
            form.dove = newSegnalazione.dove ?? null;
            form.dove_altro = newSegnalazione.dove_altro ?? '';
            form.can_comment = !!newSegnalazione.can_comment;
            if (newSegnalazione.commenti_moderati !== undefined) {
                (form as any).commenti_moderati = Boolean(newSegnalazione.commenti_moderati);
            }
            form.is_featured = !!newSegnalazione.is_featured;
            form.is_published = Boolean(newSegnalazione.is_published);
            form.is_approved = Boolean(newSegnalazione.is_approved);
            form.anagrafiche = newSegnalazione.anagrafiche?.map((a: Anagrafica) => a.id) || [];
            form.defaults();
        }
    },
    { deep: true },
);

const opzioniCondomini = computed<OpzioneFiltroSelect[]>(() =>
    (props.condomini ?? []).map((c: any) => ({
        value: String(c.value ?? c.id),
        label: String(c.label ?? c.nome ?? ''),
    })),
);

const opzioniAnagrafiche = computed<OpzioneMultiSelect[]>(() => {
    const lista = (props.anagrafiche ?? []).map((a) => ({
        value: a.id,
        label: a.nome,
    }));
    const presenti = new Set(lista.map((item) => item.value));
    for (const salvata of (props.segnalazione?.anagrafiche ?? []) as Anagrafica[]) {
        if (!presenti.has(salvata.id)) {
            lista.push({ value: salvata.id, label: salvata.nome });
        }
    }
    return lista;
});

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

const opzioniAssegnabili = computed(() => {
    const lista = [...(props.assegnazione?.assegnabili ?? [])];
    const corrente = props.segnalazione?.assegnata_a;
    if (corrente && corrente.id) {
        if (!lista.some((item) => item.id === corrente.id)) {
            lista.push({ id: corrente.id, name: corrente.name });
        }
    }
    return lista;
});

const opzioniAssegnazione = computed<OpzioneFiltroSelect[]>(() =>
    opzioniAssegnabili.value.map((item: { id: number; name: string }) => ({
        value: String(item.id),
        label: item.name,
    })),
);

const opzioniApprovazione = computed<OpzioneFiltroSelect[]>(() => [
    { value: 'true', label: trans('segnalazioni.approval.approved'), dot: 'bg-emerald-500' },
    { value: 'false', label: trans('segnalazioni.approval.pending'), dot: 'bg-amber-500' },
]);

const condominioValore = computed<string | null>(() =>
    form.condominio_id === '' || form.condominio_id === null || form.condominio_id === undefined
        ? null
        : String(form.condominio_id),
);

const assegnatoValore = computed<string | null>(() =>
    form.assigned_to === null || form.assigned_to === undefined ? null : String(form.assigned_to),
);

const approvazioneValore = computed<string>(() => (form.is_approved ? 'true' : 'false'));

const mostraAssegnaAMe = computed(
    () =>
        Boolean(props.assegnazione?.puo_assegnare) &&
        props.assegnazione?.io !== undefined &&
        form.assigned_to !== props.assegnazione.io &&
        (props.assegnazione.assegnabili ?? []).some((item: { id: number }) => item.id === props.assegnazione?.io),
);

const rigaAssegnata = computed(() => rigaAssegnazione(props.segnalazione?.assegnata_a));
const puoApprovare = computed(() => hasPermission([Permission.APPROVE_SEGNALAZIONI]));

// A portale spento una segnalazione che i condòmini non vedono resta così anche approvata o con «Pubblicata» (il server, `update()`): la riga
// del server compare appena il modulo la approverebbe. Una già pubblicata resta com'è, e la riga non serve.
const portaleSpento = computed(() => props.portale?.acceso === false);
const eraNelPortale = computed(() => Boolean(props.segnalazione?.is_approved) && Boolean(props.segnalazione?.is_published));
const rigaPortaleSpento = computed(() => portaleSpento.value && !eraNelPortale.value && Boolean(form.is_approved));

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

function cambiaAnagrafiche(valori: Array<string | number>): void {
    form.anagrafiche = valori.map((v) => Number(v));
    form.clearErrors('anagrafiche');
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

function cambiaApprovazione(valore: string | null): void {
    if (valore === 'true' || valore === 'false') {
        form.is_approved = valore === 'true';
        form.clearErrors('is_approved');
    }
}

const submit = () => {
    form.transform((data) => {
        const payload = { ...data };
        if (!props.assegnazione?.puo_assegnare) {
            delete payload.assigned_to;
        }
        if (!puoApprovare.value) {
            delete payload.is_approved;
        }
        return payload;
    }).put(route(generateRoute('segnalazioni.update'), { id: props.segnalazione.id }), {
        preserveScroll: true,
        onError: (errors) => {
            scorriAlPrimoErrore(errors, { mappaCampi: { is_published: '#visibility' } });
        },
    });
};
</script>

<template>
    <Head :title="trans('segnalazioni.header.edit_ticket_head')" />

    <AppLayout :breadcrumbs="breadcrumbs" sfondo="grigio">
        <div class="min-h-full">
            <form
                class="mx-auto w-full max-w-7xl space-y-5 px-4 pt-4 pb-24 sm:px-6 md:pt-6 md:pb-0"
                @submit.prevent="submit"
            >
                <h1 class="sr-only">{{ trans('segnalazioni.header.edit_ticket_title') }}</h1>

                <!-- Barra superiore allineata a SegnalazioniNew.vue e ComunicazioniEdit.vue -->
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <Link
                        :href="urlElenco"
                        prefetch
                        data-azione="torna-elenco"
                        class="inline-flex h-[30px] shrink-0 items-center gap-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-2.5 text-xs font-semibold text-foreground shadow-2xs transition-colors hover:bg-muted/70"
                    >
                        <ChevronLeft class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>{{ trans('segnalazioni.breadcrumbs.list') }}</span>
                    </Link>

                    <div
                        class="flex flex-wrap items-center gap-2 [&_button[data-testid='pulsante-storia']]:h-[30px] [&_button[data-testid='pulsante-storia']]:rounded-lg [&_button[data-testid='pulsante-storia']]:border-neutral-300 [&_button[data-testid='pulsante-storia']]:dark:border-neutral-700 [&_button[data-testid='pulsante-storia']]:dark:bg-neutral-800 [&_button[data-testid='pulsante-storia']]:dark:hover:bg-neutral-700 [&_button[data-testid='pulsante-storia']]:bg-card [&_button[data-testid='pulsante-storia']]:px-2.5 [&_button[data-testid='pulsante-storia']]:text-xs [&_button[data-testid='pulsante-storia']]:font-medium [&_button[data-testid='pulsante-storia']]:text-foreground [&_button[data-testid='pulsante-storia']]:shadow-2xs [&_button[data-testid='pulsante-storia']]:hover:bg-muted/70"
                    >
                        <StoriaDellaScheda tipo="segnalazione" :id="props.segnalazione.id" />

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

                <!-- Griglia 2 colonne: contenuto e notifica modifica a sinistra, gestione a destra -->
                <div class="grid grid-cols-1 items-start gap-5 md:grid-cols-[minmax(0,2fr)_minmax(0,340px)]">
                    <!-- COLONNA SINISTRA -->
                    <div class="min-w-0 space-y-4">
                        <!-- Card 1: Contenuto della segnalazione -->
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

                        <!--
                          Non è una proprietà della segnalazione: è un'azione che si compie
                          salvando. Vedi la nota per esteso in `comunicazioni/ComunicazioniEdit.vue`.
                          ⚠️ Qui la platea è **tutto il condominio** della segnalazione, non una
                          lista scelta: accenderlo manda una mail a tutti quelli che hanno le
                          notifiche accese, non solo a chi è nominato nel campo «anagrafiche».
                          Col portale spento non parte nessuna email (decisione 1555 (1), come `ComunicazioniEdit.vue`): al posto della casella
                          la riga che lo dice, su una segnalazione già nel portale; su una che i condòmini non vedono non c'è niente da avvisare.
                        -->
                        <RigaDelPortaleSpento
                            v-if="portaleSpento && eraNelPortale && props.portale"
                            data-riga="portale-spento-avviso"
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
                                            {{ trans('segnalazioni.label.notify_update') }}
                                        </span>
                                        <span class="mt-0.5 block text-xs leading-relaxed text-amber-900/80 dark:text-amber-200/75">
                                            {{ trans('segnalazioni.tooltip.notify_update') }}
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
                                        @update:model-value="cambiaAnagrafiche"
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
                                        :model-value="form.stato || null"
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
                                        :model-value="form.priority || null"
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

                                    <template v-if="props.assegnazione?.puo_assegnare">
                                        <MenuFiltroSelect
                                            id="assigned_to"
                                            :model-value="assegnatoValore"
                                            :options="opzioniAssegnazione"
                                            :placeholder="trans('segnalazioni.assignment.placeholder')"
                                            testo-vuoto="Nessun operatore trovato"
                                            searchable
                                            clearable
                                            altezza-media
                                            :errore="Boolean(form.errors.assigned_to)"
                                            @update:model-value="cambiaAssegnatario"
                                        />
                                        <InputError :message="form.errors.assigned_to" />
                                    </template>
                                    <template v-else>
                                        <div class="rounded-lg border border-border bg-muted/35 px-3 py-2 text-sm font-medium text-foreground">
                                            {{ props.segnalazione?.assegnata_a?.name ?? trans('segnalazioni.assignment.none') }}
                                        </div>
                                    </template>

                                    <p
                                        v-if="rigaAssegnata"
                                        data-campo="assegnata-da"
                                        class="text-xs text-muted-foreground"
                                    >
                                        {{ trans(rigaAssegnata.chiave, rigaAssegnata.argomenti) }}
                                    </p>

                                    <p
                                        v-if="props.segnalazione?.assegnata_a && props.segnalazione.assegnata_a.attivo === false"
                                        data-avviso="assegnatario-non-attivo"
                                        class="text-xs font-medium text-amber-700 dark:text-amber-400"
                                    >
                                        {{ trans('segnalazioni.assignment.inactive', { name: props.segnalazione.assegnata_a.name }) }}
                                    </p>
                                </div>

                                <div id="visibility" class="space-y-1.5 sm:col-span-2">
                                    <span class="block text-xs font-semibold text-foreground">
                                        {{ trans('segnalazioni.label.visibility') }}
                                    </span>
                                    <div
                                        role="radiogroup"
                                        :aria-label="trans('segnalazioni.label.visibility')"
                                        class="grid grid-cols-2 gap-1 rounded-lg border border-border bg-muted/40 p-1"
                                    >
                                        <button
                                            type="button"
                                            role="radio"
                                            data-visibilita="pubblicata"
                                            :aria-checked="form.is_published ? 'true' : 'false'"
                                            class="inline-flex h-[30px] cursor-pointer items-center justify-center gap-1.5 rounded-md border text-xs transition-colors"
                                            :class="
                                                form.is_published
                                                    ? 'border-border bg-card font-semibold text-foreground shadow-2xs'
                                                    : 'border-transparent font-medium text-muted-foreground hover:text-foreground'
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
                                            class="inline-flex h-[30px] cursor-pointer items-center justify-center gap-1.5 rounded-md border text-xs transition-colors"
                                            :class="
                                                !form.is_published
                                                    ? 'border-border bg-card font-semibold text-foreground shadow-2xs'
                                                    : 'border-transparent font-medium text-muted-foreground hover:text-foreground'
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
                                                ? 'Visibile sul portale del condominio se approvata.'
                                                : 'Resta salvata come bozza visibile solo allo studio.'
                                        }}
                                    </p>
                                    <InputError :message="form.errors.is_published" />

                                    <div
                                        v-if="!puoApprovare && !props.segnalazione?.is_approved"
                                        data-avviso="da-approvare"
                                        class="mt-1.5 rounded-lg border border-amber-200 bg-amber-50/50 p-2.5 dark:border-amber-900/40 dark:bg-amber-950/20"
                                    >
                                        <p class="text-xs leading-relaxed text-amber-700 dark:text-amber-400">
                                            {{ trans('segnalazioni.publication.waiting_approver') }}
                                        </p>
                                    </div>
                                </div>

                                <div
                                    v-if="puoApprovare"
                                    data-campo="approvazione"
                                    class="space-y-1.5 sm:col-span-2"
                                >
                                    <label for="is_approved" class="block text-xs font-semibold text-foreground">
                                        {{ trans('segnalazioni.label.approval') }}
                                    </label>
                                    <MenuFiltroSelect
                                        id="is_approved"
                                        :model-value="approvazioneValore"
                                        :options="opzioniApprovazione"
                                        :searchable="false"
                                        :clearable="false"
                                        altezza-media
                                        :errore="Boolean(form.errors.is_approved)"
                                        @update:model-value="cambiaApprovazione"
                                    />
                                    <InputError :message="form.errors.is_approved" />
                                </div>

                                <div v-if="rigaPortaleSpento && props.portale" data-riga="portale-spento-approvazione" class="sm:col-span-2">
                                    <RigaDelPortaleSpento :portale="props.portale" />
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
                                    v-if="(form as any).commenti_moderati !== undefined && props.puo_scegliere_moderazione"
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
                                        v-model="(form as any).commenti_moderati"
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
