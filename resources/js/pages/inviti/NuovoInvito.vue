<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Il modulo «Nuovo invito» (decisioni 949 e 950), sul modello del modulo del fornitore.
 *
 * - In alto «‹ Inviti» e «Guida»; «Invia» e «Annulla» solo in basso, piccoli (decisione 924).
 * - A sinistra «Chi inviti»: gli indirizzi come etichette (Invio o l'uscita dal campo aggiungono, i doppioni non entrano) e i
 *   condomini. A destra «L'invito»: quanto vale, a quanti indirizzi arriva, quanti condomini.
 * - Si manda quello di prima: `emails` e `buildings` (i `codice_identificativo` dei condomini) a `inviti.store`. Gli errori
 *   arrivano su `emails`, sui singoli indirizzi (`emails.0`, `emails.1`…) e su `buildings`.
 *
 * ⚠️ Il flash qui non si disegna: `InvitoController::store()` rimanda sempre all'elenco, e lì il cassetto dell'esito dice
 * indirizzo per indirizzo com'è andata, o una riga sopra i numeri se sono partiti tutti (Coda 945, decisioni 991 e 992). Qui restano solo gli errori del modulo: un indirizzo
 * scritto male, la lista vuota, nessun condominio.
 */
import { computed, ref, watch } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { BookOpen, ChevronLeft, LoaderCircle, Send, X } from 'lucide-vue-next';
import UtentiGuide from '@/components/guides/UtentiGuide.vue';
import InputError from '@/components/InputError.vue';
import MenuFiltroMultiSelect, { type OpzioneMultiSelect } from '@/components/MenuFiltroMultiSelect.vue';
import RigaDelPortaleSpento, { type StatoDelPortale } from '@/components/portale/RigaDelPortaleSpento.vue';
import { TagsInput, TagsInputInput, TagsInputItem, TagsInputItemDelete, TagsInputItemText } from '@/components/ui/tags-input';
import AppLayout from '@/layouts/AppLayout.vue';
import { erroriDegliIndirizzi } from '@/lib/inviti/erroriDegliIndirizzi';
import { scorriAlPrimoErrore } from '@/lib/scorrimentoAlPrimoErrore';

/** Un condominio come lo manda `InvitoController::create` (`Condominio::all()`): servono il nome e il codice. */
interface CondominioDaInvitare {
    nome: string | null;
    codice_identificativo: string;
}

// Col portale dei condòmini spento, al posto di «Invia invito» la riga che dice perché, con il collegamento all'interruttore.
const props = defineProps<{
    buildings: CondominioDaInvitare[];
    portale?: StatoDelPortale | null;
}>();

const portaleSpento = computed(() => props.portale?.acceso === false);

const guidaAperta = ref(false);

const form = useForm({
    emails: [] as string[],
    buildings: [] as string[],
});

// Un errore resta finché il campo non cambia: tolto o aggiunto un indirizzo, gli errori degli
// indirizzi (`emails`, `emails.0`…) non descrivono più l'elenco che si vede.
watch(() => form.emails, () => {
    const chiavi = Object.keys(form.errors).filter((chiave) => chiave === 'emails' || chiave.startsWith('emails.'));
    if (chiavi.length) {
        form.clearErrors(...(chiavi as Array<keyof typeof form.errors>));
    }
});

watch(() => form.buildings, () => form.clearErrors('buildings'));

const opzioniCondomini = computed<OpzioneMultiSelect[]>(() =>
    [...(props.buildings ?? [])]
        .map((c) => ({ value: c.codice_identificativo, label: c.nome || c.codice_identificativo }))
        .sort((a, b) => a.label.localeCompare(b.label, 'it', { sensitivity: 'base' })),
);

// Gli errori dei singoli indirizzi arrivano su `emails.0`, `emails.1`…: senza queste righe un indirizzo scritto male non
// compariva da nessuna parte (1.11.0-beta.45).
const erroriIndirizzi = computed(() => erroriDegliIndirizzi(form.errors as Record<string, string | undefined>));
const erroreIndirizzi = computed(() => Boolean(form.errors.emails) || erroriIndirizzi.value.length > 0);

const quantiIndirizzi = computed(() => form.emails.length);
const etichettaPulsante = computed(() => (quantiIndirizzi.value > 1 ? `Invia ${quantiIndirizzi.value} inviti` : 'Invia invito'));
const arrivaA = computed(() => (quantiIndirizzi.value === 1 ? '1 indirizzo' : `${quantiIndirizzi.value} indirizzi`));

function cambiaCondomini(valori: Array<string | number>): void {
    form.buildings = valori.map((v) => String(v));
}

const submit = () => {
    if (portaleSpento.value) return;
    form.post(route('inviti.store'), {
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
        },
        onError: (errori) => scorriAlPrimoErrore(errori),
    });
};

const addCurrentInput = (event: Event) => {
    const input = event.target as HTMLInputElement;
    const value = input.value.trim();

    if (value && !form.emails.includes(value)) {
        form.emails = [...form.emails, value];
        input.value = '';
    }
};
</script>

<template>
    <Head title="Nuovo invito" />

    <AppLayout :breadcrumbs="[]" sfondo="grigio">
        <div class="min-h-full">
            <form class="mx-auto w-full max-w-7xl space-y-5 px-4 pt-4 pb-24 sm:px-6 md:pt-6 md:pb-0" @submit.prevent="submit">
                <h1 class="sr-only">Nuovo invito</h1>

                <!-- Barra superiore: ‹ Inviti a sinistra, Guida a destra; Invia e Annulla solo in basso -->
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <Link
                        :href="route('inviti.index')"
                        data-azione="torna-elenco"
                        class="inline-flex h-[30px] shrink-0 items-center gap-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-2.5 text-xs font-semibold text-foreground shadow-2xs transition-colors hover:bg-muted/70"
                    >
                        <ChevronLeft class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>Inviti</span>
                    </Link>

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

                <div class="grid grid-cols-1 items-start gap-5 lg:grid-cols-[minmax(0,1fr)_410px]">
                    <!-- COLONNA SINISTRA -->
                    <div class="min-w-0 space-y-4">
                        <section class="rounded-xl border border-border bg-card shadow-2xs">
                            <div class="flex items-center justify-between gap-2 border-b border-border/70 px-4 py-3 md:px-5">
                                <h2 class="text-sm font-semibold text-foreground">Chi inviti</h2>
                                <span class="text-xs text-muted-foreground">Campi obbligatori *</span>
                            </div>
                            <div class="space-y-4 p-4 md:p-5">
                                <!-- Indirizzi email -->
                                <div class="space-y-1.5">
                                    <label for="emails" class="text-xs font-semibold text-foreground">
                                        Indirizzi email
                                        <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                                    </label>
                                    <TagsInput
                                        v-model="form.emails"
                                        data-campo="indirizzi"
                                        class="min-h-9 w-full gap-1.5 rounded-md bg-card px-2 py-1.5 shadow-xs transition-colors focus-within:border-foreground"
                                        :class="erroreIndirizzi ? 'border-red-500 dark:border-red-400' : 'border-input'"
                                    >
                                        <TagsInputItem
                                            v-for="item in form.emails"
                                            :key="item"
                                            :value="item"
                                            data-indirizzo
                                            class="h-6 gap-1 rounded-md border border-border bg-muted/60 pr-1 pl-2"
                                        >
                                            <TagsInputItemText class="p-0 text-xs font-semibold text-foreground/90" />
                                            <TagsInputItemDelete
                                                class="mr-0 inline-flex size-4 cursor-pointer items-center justify-center text-muted-foreground hover:text-foreground"
                                                :aria-label="`Togli ${item}`"
                                                @click="form.emails = form.emails.filter((email) => email !== item)"
                                            >
                                                <X class="size-3" aria-hidden="true" />
                                            </TagsInputItemDelete>
                                        </TagsInputItem>
                                        <!-- `.prevent`: Invio aggiunge l'indirizzo e basta. Senza, mandava anche il
                                             modulo, con un indirizzo solo e i condomini ancora da scegliere. -->
                                        <TagsInputInput
                                            id="emails"
                                            data-campo="nuovo-indirizzo"
                                            :placeholder="form.emails.length ? '' : 'nome@esempio.it'"
                                            class="min-w-[160px] text-sm placeholder:text-muted-foreground"
                                            @blur="addCurrentInput"
                                            @keydown.enter.prevent="addCurrentInput"
                                        />
                                    </TagsInput>
                                    <p class="text-xs text-muted-foreground">Scrivi un indirizzo e premi Invio: puoi invitarne più di uno insieme.</p>
                                    <InputError data-errore="emails" :message="form.errors.emails" />
                                    <InputError
                                        v-for="(errore, indice) in erroriIndirizzi"
                                        :key="indice"
                                        data-errore="indirizzo"
                                        :message="errore"
                                    />
                                </div>

                                <!-- Condomini -->
                                <div class="space-y-1.5">
                                    <label for="buildings" class="text-xs font-semibold text-foreground">
                                        Condomini
                                        <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                                    </label>
                                    <MenuFiltroMultiSelect
                                        id="buildings"
                                        :model-value="form.buildings"
                                        :options="opzioniCondomini"
                                        placeholder="Scegli i condomini"
                                        placeholder-ricerca="Cerca condominio…"
                                        testo-vuoto="Nessun condominio trovato"
                                        etichetta-singolare="condominio scelto"
                                        etichetta-plurale="condomini scelti"
                                        :errore="Boolean(form.errors.buildings)"
                                        @update:model-value="cambiaCondomini"
                                    />
                                    <p class="text-xs text-muted-foreground">Chi si registra dall'invito vede questi condomini nell'area riservata.</p>
                                    <InputError data-errore="buildings" :message="form.errors.buildings" />
                                </div>
                            </div>
                        </section>
                    </div>

                    <!-- COLONNA DESTRA -->
                    <div class="min-w-0 space-y-4">
                        <section data-riepilogo-invito class="rounded-xl border border-border bg-card shadow-2xs">
                            <div class="flex items-center justify-between gap-2 border-b border-border/70 px-4 py-3 md:px-5">
                                <h2 class="text-sm font-semibold text-foreground">L'invito</h2>
                            </div>
                            <div class="space-y-2.5 p-4 text-[13px] md:p-5">
                                <div class="flex items-center justify-between gap-3">
                                    <span class="text-muted-foreground">Vale</span>
                                    <span class="font-medium text-foreground">tre giorni</span>
                                </div>
                                <div class="flex items-center justify-between gap-3">
                                    <span class="text-muted-foreground">Arriva a</span>
                                    <span data-riepilogo="indirizzi" class="font-medium text-foreground tabular-nums">{{ arrivaA }}</span>
                                </div>
                                <div class="flex items-center justify-between gap-3">
                                    <span class="text-muted-foreground">Condomini</span>
                                    <span data-riepilogo="condomini" class="font-medium text-foreground tabular-nums">{{ form.buildings.length }}</span>
                                </div>
                            </div>
                        </section>
                    </div>
                </div>

                <!-- Col portale dei condòmini spento, al posto di «Invia» la riga che dice perché, con il collegamento all'interruttore -->
                <RigaDelPortaleSpento v-if="portaleSpento && props.portale" :portale="props.portale" />

                <!-- Barra azioni in basso (computer: Invia poi Annulla) -->
                <div class="sticky bottom-0 z-20 hidden items-center justify-end gap-2 border-t border-border bg-slate-50 py-3 md:flex dark:bg-zinc-950">
                    <button
                        v-if="!portaleSpento"
                        type="submit"
                        :disabled="form.processing"
                        data-azione="invia-basso"
                        class="inline-flex h-[30px] cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-3 text-xs font-semibold text-white shadow-2xs transition-colors hover:bg-neutral-800 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
                    >
                        <LoaderCircle v-if="form.processing" class="size-3.5 shrink-0 animate-spin" aria-hidden="true" />
                        <Send v-else class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>{{ etichettaPulsante }}</span>
                    </button>
                    <Link
                        :href="route('inviti.index')"
                        data-azione="annulla-basso"
                        class="inline-flex h-[30px] items-center justify-center gap-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-3 text-xs font-semibold text-foreground shadow-2xs transition-colors hover:bg-muted/70"
                    >
                        <X class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>Annulla</span>
                    </Link>
                </div>

                <!-- Barra fissa al telefono (Invia poi Annulla) -->
                <div class="fixed inset-x-0 bottom-0 z-40 flex items-center gap-2 border-t border-border bg-card/95 px-4 pt-2.5 pb-[max(0.625rem,env(safe-area-inset-bottom))] backdrop-blur md:hidden">
                    <button
                        v-if="!portaleSpento"
                        type="submit"
                        :disabled="form.processing"
                        data-azione="invia-mobile"
                        class="inline-flex h-[34px] flex-[1.6] cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-3 text-xs font-semibold text-white transition-colors hover:bg-neutral-800 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
                    >
                        <LoaderCircle v-if="form.processing" class="size-3.5 shrink-0 animate-spin" aria-hidden="true" />
                        <Send v-else class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>{{ etichettaPulsante }}</span>
                    </button>
                    <Link
                        :href="route('inviti.index')"
                        class="inline-flex h-[34px] flex-1 items-center justify-center gap-1.5 rounded-lg border border-border bg-card px-3 text-xs font-semibold text-foreground transition-colors hover:bg-muted/70"
                    >
                        <X class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>Annulla</span>
                    </Link>
                </div>
            </form>
        </div>

        <UtentiGuide v-model:open="guidaAperta" />
    </AppLayout>
</template>
