<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Il modulo «Modifica ruolo» nella grafica nuova (decisioni 949 e 950), sul modello dei moduli del fornitore e con le
 * stesse parti di «Nuovo ruolo».
 *
 * - In alto «‹ Ruoli»; a destra «Storia» e «Guida», ultima; «Salva» e «Annulla» solo in basso.
 * - A destra «Permessi scelti»: i permessi salvati sul ruolo e quelli aggiunti adesso, che portano «Da salvare».
 * - La X di un permesso già salvato lo revoca subito, come prima (`ruoli.permissions.destroy`,
 *   `RevokePermissionFromRoleController`); la X di uno aggiunto adesso lo toglie dal modulo. La revoca tiene la pagina
 *   com'è: il nome, la descrizione e i permessi aggiunti e non ancora salvati restano nel modulo.
 *
 * ⚠️ Aperta e salvata senza toccare niente, la pagina manda ciò che ha ricevuto: il nome, la descrizione, gli id dei
 * permessi del ruolo senza l'accesso al pannello, e l'interruttore acceso se il ruolo ce l'ha
 * (`AccessoAlPannello.test.ts`). Il salvataggio chiede la password ridigitata da poco (Coda 261): la finestra la apre
 * il client HTTP (`lib/clientHttpConConferma.ts`), che rifà la stessa richiesta.
 */
import { computed, ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { BookOpen, Check, ChevronLeft, LoaderCircle, X } from 'lucide-vue-next';
import AvvisoNonSalvato from '@/components/AvvisoNonSalvato.vue';
import UtentiGuide from '@/components/guides/UtentiGuide.vue';
import InputError from '@/components/InputError.vue';
import MenuFiltroMultiSelect, { type OpzioneMultiSelect } from '@/components/MenuFiltroMultiSelect.vue';
import StoriaDellaScheda from '@/components/registroModifiche/StoriaDellaScheda.vue';
import PermessiScelti from '@/components/ruoli/PermessiScelti.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { usePuliziaErrori } from '@/composables/usePuliziaErrori';
import { Permission as PermessoDelProgramma } from '@/enums/Permission';
import AppLayout from '@/layouts/AppLayout.vue';
import { scorriAlPrimoErrore } from '@/lib/scorrimentoAlPrimoErrore';
import type { Permission } from '@/types/permissions';
import type { Role } from '@/types/roles';

const props = defineProps<{
    role: Role;
    permissions: Permission[];
}>();

const ACCESSO = PermessoDelProgramma.ACCESS_ADMIN_PANEL as string;

const urlElenco = route('ruoli.index');
const guidaAperta = ref(false);

/** I permessi del ruolo senza l'accesso al pannello, che lo dà l'interruttore. */
function senzaAccesso(permessi: Permission[] | undefined): Permission[] {
    return (permessi ?? []).filter((permesso) => permesso.name !== ACCESSO);
}

const salvati = computed(() => senzaAccesso(props.role.permissions));
const idSalvati = computed(() => salvati.value.map((permesso) => permesso.id));

const form = useForm({
    name: props.role.name,
    description: props.role.description,
    permissions: [...salvati.value] as Permission[],
    accessAdmin: (props.role.permissions ?? []).some((permesso) => permesso.name === ACCESSO),
});

// La riga rossa sparisce appena il campo viene corretto, invece di restare finché non si salva di nuovo.
usePuliziaErrori(form);

/**
 * Dopo una revoca il server rimanda il ruolo senza quel permesso: il modulo prende i permessi salvati di adesso e tiene
 * quelli aggiunti e non ancora salvati, che non erano fra i salvati di prima.
 */
watch(
    () => props.role.permissions,
    (dopo, prima) => {
        const salvatiPrima = senzaAccesso(prima).map((permesso) => permesso.id);
        const salvatiAdesso = senzaAccesso(dopo);
        const aggiunti = form.permissions.filter(
            (permesso) => !salvatiPrima.includes(permesso.id) && !salvatiAdesso.some((salvato) => salvato.id === permesso.id),
        );
        form.permissions = [...salvatiAdesso, ...aggiunti];
    },
);

// I permessi scelti nell'ordine dell'elenco del programma, non in quello in cui sono stati aggiunti.
const posizione = computed(() => new Map(props.permissions.map((permesso, indice) => [permesso.id, indice])));
const scelti = computed(() =>
    [...form.permissions].sort(
        (a, b) => (posizione.value.get(a.id) ?? Number.MAX_SAFE_INTEGER) - (posizione.value.get(b.id) ?? Number.MAX_SAFE_INTEGER),
    ),
);

/**
 * Il campo «Permessi» aggiunge e basta: offre i permessi che il ruolo non ha, e quelli scelti si vedono (e si tolgono)
 * a destra. Per questo il menu non ha valori suoi: ogni scelta entra nel modulo e sparisce dal menu, che resta aperto
 * per la prossima.
 */
const opzioniPermessi = computed<OpzioneMultiSelect[]>(() =>
    props.permissions
        .filter((permesso) => !form.permissions.some((scelto) => scelto.id === permesso.id))
        .map((permesso) => ({ value: permesso.id, label: permesso.name })),
);

function aggiungi(valori: Array<string | number>): void {
    const nuovi = props.permissions.filter(
        (permesso) =>
            valori.some((valore) => String(valore) === String(permesso.id)) && !form.permissions.some((scelto) => scelto.id === permesso.id),
    );
    if (nuovi.length > 0) {
        form.permissions = [...form.permissions, ...nuovi];
        form.clearErrors('permissions');
    }
}

// ── La X ─────────────────────────────────────────────────────────────────────────────────────────────────────────
const inRevoca = ref<number[]>([]);

function togli(permesso: Permission): void {
    // Aggiunto adesso: esce dal modulo, e non parte niente.
    if (!idSalvati.value.includes(permesso.id)) {
        form.permissions = form.permissions.filter((scelto) => scelto.id !== permesso.id);
        return;
    }

    // Già salvato: si revoca subito sul server, come prima.
    if (inRevoca.value.includes(permesso.id)) return;
    inRevoca.value = [...inRevoca.value, permesso.id];

    router.delete(route('ruoli.permissions.destroy', [props.role.id, permesso.id]), {
        preserveScroll: true,
        preserveState: true,
        onFinish: () => {
            inRevoca.value = inRevoca.value.filter((id) => id !== permesso.id);
        },
    });
}

const submit = () => {
    form.transform((data) => ({
        ...data,
        permissions: data.permissions.map((p) => p.id),
    })).put(route('ruoli.update', { id: props.role.id }), {
        preserveScroll: true,
        onError: (errors) => {
            scorriAlPrimoErrore(errors);
        },
    });
};

const classeCampo = 'h-9 rounded-lg border-border bg-card shadow-none';
const classeErrore = 'border-red-500 dark:border-red-400';
</script>

<template>
    <Head title="Modifica ruolo" />

    <AppLayout :breadcrumbs="[]" sfondo="grigio">
        <div class="min-h-full">
            <form class="mx-auto w-full max-w-7xl space-y-5 px-4 pt-4 pb-24 sm:px-6 md:pt-6 md:pb-0" @submit.prevent="submit">
                <h1 class="sr-only">Modifica ruolo</h1>

                <!-- Barra superiore (decisione 924): ‹ Ruoli a sinistra; Storia e Guida (ultima) a destra; Salva e Annulla solo in basso -->
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <Link
                        :href="urlElenco"
                        data-azione="torna-elenco"
                        class="inline-flex h-[30px] shrink-0 items-center gap-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-2.5 text-xs font-semibold text-foreground shadow-2xs transition-colors hover:bg-muted/70"
                    >
                        <ChevronLeft class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>Ruoli</span>
                    </Link>

                    <div
                        class="flex flex-wrap items-center gap-2 [&_button[data-testid='pulsante-storia']]:h-[30px] [&_button[data-testid='pulsante-storia']]:rounded-lg [&_button[data-testid='pulsante-storia']]:border-neutral-300 [&_button[data-testid='pulsante-storia']]:dark:border-neutral-700 [&_button[data-testid='pulsante-storia']]:dark:bg-neutral-800 [&_button[data-testid='pulsante-storia']]:dark:hover:bg-neutral-700 [&_button[data-testid='pulsante-storia']]:bg-card [&_button[data-testid='pulsante-storia']]:px-2.5 [&_button[data-testid='pulsante-storia']]:text-xs [&_button[data-testid='pulsante-storia']]:font-medium [&_button[data-testid='pulsante-storia']]:text-foreground [&_button[data-testid='pulsante-storia']]:shadow-2xs [&_button[data-testid='pulsante-storia']]:hover:bg-muted/70"
                    >
                        <!-- La «Storia» del ruolo (1.12.0-beta.13, §8): i permessi cambiati. Solo l'amministratore la apre (P18). -->
                        <StoriaDellaScheda tipo="ruolo" :id="props.role.id" />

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

                <div class="grid grid-cols-1 items-start gap-5 lg:grid-cols-[minmax(0,1fr)_410px]">
                    <!-- COLONNA SINISTRA -->
                    <div class="min-w-0 space-y-4">
                        <section class="rounded-xl border border-border bg-card shadow-2xs">
                            <div class="flex items-center justify-between gap-2 border-b border-border/70 px-4 py-3 md:px-5">
                                <h2 class="text-sm font-semibold text-foreground">Dati del ruolo</h2>
                                <span class="text-xs text-muted-foreground">Campi obbligatori *</span>
                            </div>
                            <div class="space-y-4 p-4 md:p-5">
                                <div class="space-y-1.5">
                                    <Label for="name" class="text-xs font-semibold text-foreground">
                                        Nome
                                        <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                                    </Label>
                                    <Input
                                        id="name"
                                        v-model="form.name"
                                        autocomplete="off"
                                        placeholder="Es. Segreteria"
                                        :class="[classeCampo, form.errors.name ? classeErrore : '']"
                                    />
                                    <InputError data-errore="name" :message="form.errors.name" />
                                </div>

                                <div class="space-y-1.5">
                                    <Label for="description" class="text-xs font-semibold text-foreground">
                                        Descrizione
                                        <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                                    </Label>
                                    <Input
                                        id="description"
                                        v-model="form.description"
                                        autocomplete="off"
                                        placeholder="A chi serve questo ruolo"
                                        :class="[classeCampo, form.errors.description ? classeErrore : '']"
                                    />
                                    <InputError data-errore="description" :message="form.errors.description" />
                                </div>
                            </div>
                        </section>

                        <section class="rounded-xl border border-border bg-card shadow-2xs">
                            <div class="flex items-center justify-between gap-2 border-b border-border/70 px-4 py-3 md:px-5">
                                <h2 class="text-sm font-semibold text-foreground">Che cosa può fare</h2>
                                <span class="text-xs text-muted-foreground">Permessi</span>
                            </div>
                            <div class="space-y-4 p-4 md:p-5">
                                <div class="flex items-start justify-between gap-4">
                                    <label for="accessAdmin" class="min-w-0 cursor-pointer">
                                        <span class="block text-[13px] font-semibold text-foreground">Entra nel pannello amministratore</span>
                                        <!-- Che cosa apre davvero l'accesso al pannello (decisione 138.2): la frase la fissa dalla
                                             rotta AccessoAlPannelloDelRuoloTest.php, e va cambiata con le pagine che descrive. -->
                                        <span data-frase-pannello class="mt-0.5 block text-xs leading-snug text-muted-foreground">
                                            Se selezionata, chi ha questo ruolo entra nel pannello amministratore. Alcune pagine del pannello non hanno permessi propri e si aprono con il solo accesso: fra queste il gestionale di ogni condominio (contabilità, unità, titolari e i loro dati) e i fornitori delle fatture e dei pagamenti, con i loro dati. Nel gestionale, creare, modificare ed eliminare le unità e i loro documenti, le palazzine, le scale e le tabelle millesimali, e salvare i millesimi, chiede anche «Modifica condomini»; caricare un file nelle altre schede (fatture, lettere, dispense, accordi di rientro, rendiconto) chiede «Crea documenti archivio». Altre sezioni, come comunicazioni, segnalazioni, agenda, le anagrafiche e i fornitori, chiedono anche i loro permessi (per i fornitori quelli delle anagrafiche), da scegliere in «Permessi».
                                        </span>
                                    </label>
                                    <Switch id="accessAdmin" v-model="form.accessAdmin" size="sm" class="mt-0.5" data-interruttore-pannello />
                                </div>

                                <div class="space-y-1.5 border-t border-border/60 pt-4">
                                    <Label for="permissions" class="text-xs font-semibold text-foreground">Permessi</Label>
                                    <MenuFiltroMultiSelect
                                        id="permissions"
                                        :model-value="[]"
                                        :options="opzioniPermessi"
                                        placeholder="Aggiungi un permesso…"
                                        placeholder-ricerca="Cerca un permesso…"
                                        testo-vuoto="Nessun permesso da aggiungere"
                                        :errore="Boolean(form.errors.permissions)"
                                        @update:model-value="aggiungi"
                                    />
                                    <p class="text-xs text-muted-foreground">Puoi dare solo i permessi che hai tu.</p>
                                    <InputError data-errore="permissions" :message="form.errors.permissions" />
                                </div>
                            </div>
                        </section>
                    </div>

                    <!-- COLONNA DESTRA -->
                    <div class="min-w-0 space-y-4">
                        <PermessiScelti :permessi="scelti" :pannello="form.accessAdmin" :salvati="idSalvati" :in-revoca="inRevoca" @togli="togli" />
                    </div>
                </div>

                <!-- Barra azioni in basso (computer: Salva poi Annulla) -->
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
                        :href="urlElenco"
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
                        :href="urlElenco"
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
