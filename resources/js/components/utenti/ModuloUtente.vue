<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Il modulo dell'utente nella grafica nuova (decisione 950), comune a «Nuovo utente» e «Modifica utente».
 *
 * In alto «‹ Utenti» a sinistra, a destra «Storia» (lo slot `storia`, solo in modifica) e «Guida»; poi due colonne: a
 * sinistra «Dati dell'utente», «Ruolo e permessi» e «Anagrafica associata», a destra i permessi che il ruolo scelto dà
 * (`PermessiDelRuolo`); in basso «Salva» e «Annulla» (decisione 924). Le regole stanno nelle due pagine: qui arrivano il
 * modulo, le opzioni già calcolate e i permessi in sola lettura.
 *
 * Un account fuori dalla portata di chi apre la scheda (Coda 258, decisione 134.1) mostra email, ruolo e permessi
 * aggiuntivi senza farli cambiare: è la difesa del ramo che dalla decisione 136.1 il server non manda più.
 */
import { computed, ref } from 'vue';
import { Link, usePage, type InertiaForm } from '@inertiajs/vue3';
import { BookOpen, Check, ChevronLeft, LoaderCircle, X } from 'lucide-vue-next';
import { trans } from 'laravel-vue-i18n';
import Alert from '@/components/Alert.vue';
import AvvisoNonSalvato from '@/components/AvvisoNonSalvato.vue';
import UtentiGuide from '@/components/guides/UtentiGuide.vue';
import InputError from '@/components/InputError.vue';
import MenuFiltroMultiSelect, { type OpzioneMultiSelect } from '@/components/MenuFiltroMultiSelect.vue';
import MenuFiltroSelect, { type OpzioneFiltroSelect } from '@/components/MenuFiltroSelect.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import PermessiDelRuolo from '@/components/utenti/PermessiDelRuolo.vue';
import { usePermission } from '@/composables/permissions';
import { useGiroFlash } from '@/composables/useGiroFlash';
import { Permission as PermissionEnum } from '@/enums/Permission';
import type { Anagrafica } from '@/types/anagrafiche';
import type { Flash } from '@/types/flash';
import type { Permission } from '@/types/permissions';
import type { Role } from '@/types/roles';
import { CAMPO, CAMPO_ERRATO } from '@/lib/moduli/campi';

export interface DatiModuloUtente {
    name: string;
    email: string;
    roles: number | null;
    /** Gli id dei permessi aggiuntivi. */
    permissions: number[];
    anagrafica: number | null;
}

const props = withDefaults(
    defineProps<{
        form: InertiaForm<DatiModuloUtente>;
        titolo: string;
        ruoli: Role[];
        /** I permessi che la tendina «Permessi in più» propone, compresi quelli già scelti. */
        permessiProposti: Permission[];
        anagrafiche: Anagrafica[];
        /** In modifica: l'id dell'utente (cambia il testo sotto l'email). */
        idUtente?: number | string | null;
        fuoriPortata?: boolean;
        /** I permessi aggiuntivi che chi apre la scheda non ha: si vedono, non si tolgono. */
        permessiSoloInLettura?: Permission[];
    }>(),
    { idUtente: null, fuoriPortata: false, permessiSoloInLettura: () => [] },
);

const emit = defineEmits<{ (e: 'salva'): void }>();

const modifica = computed(() => props.idUtente !== null && props.idUtente !== undefined);

const { generateRoute, hasPermission } = usePermission();

// Il modulo chiede «Crea utenti» o «Modifica utenti», l'elenco «Visualizza utenti»: chi ha il modulo senza l'elenco torna
// alla dashboard, come nei moduli delle anagrafiche.
const consultaElenco = computed(() => hasPermission([PermissionEnum.VIEW_USERS]));
const ritorno = computed(() => (consultaElenco.value ? route('utenti.index') : route(generateRoute('dashboard'))));
const testoRitorno = computed(() => (consultaElenco.value ? 'Utenti' : 'Dashboard'));

const page = usePage<{ flash?: { message?: Flash } }>();
const messaggio = computed(() => page.props.flash?.message);
const giroFlash = useGiroFlash();

const guidaAperta = ref(false);

/** Il nome del ruolo com'è scritto, con l'iniziale maiuscola solo a video. */
const nomeDelRuolo = (nome: string | null | undefined) => {
    const testo = nome ?? '';
    return testo.charAt(0).toUpperCase() + testo.slice(1);
};

const ruoloScelto = computed(() => props.ruoli.find((r) => r.id === props.form.roles) ?? null);

const idDelRuolo = computed(() => new Set((ruoloScelto.value?.permissions ?? []).map((p) => p.id)));

const opzioniRuolo = computed<OpzioneFiltroSelect[]>(() =>
    props.ruoli.map((r) => ({ value: String(r.id), label: nomeDelRuolo(r.name) })),
);

const opzioniAnagrafica = computed<OpzioneFiltroSelect[]>(() =>
    props.anagrafiche.map((a) => ({ value: String(a.id), label: a.nome, nota: a.indirizzo || undefined })),
);

/** Un permesso aggiuntivo che il ruolo dà già resta aggiuntivo, e la sua etichetta lo dice. */
const opzioniPermessi = computed<OpzioneMultiSelect[]>(() =>
    props.permessiProposti.map((p) => ({
        value: p.id,
        label: idDelRuolo.value.has(p.id) ? `${p.name} · anche dal ruolo` : p.name,
    })),
);

function scegliRuolo(valore: string | null): void {
    props.form.roles = valore ? Number(valore) : null;
    props.form.clearErrors('roles');
}

function scegliAnagrafica(valore: string | null): void {
    props.form.anagrafica = valore ? Number(valore) : null;
    props.form.clearErrors('anagrafica');
}

function scegliPermessi(valori: Array<string | number>): void {
    props.form.permissions = valori.map(Number);
    props.form.clearErrors('permissions');
}
</script>

<template>
    <div class="min-h-full">
        <form
            class="mx-auto w-full max-w-7xl space-y-5 px-4 pt-4 pb-24 sm:px-6 md:pt-6 md:pb-0"
            novalidate
            @submit.prevent="emit('salva')"
        >
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h1 class="sr-only">{{ titolo }}</h1>
                <Link
                    :href="ritorno"
                    data-azione="torna-elenco"
                    class="inline-flex h-[30px] shrink-0 items-center gap-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-2.5 text-xs font-semibold text-foreground shadow-2xs transition-colors hover:bg-muted/70"
                >
                    <ChevronLeft class="size-3.5 shrink-0" aria-hidden="true" />
                    <span>{{ testoRitorno }}</span>
                </Link>

                <div
                    class="flex flex-wrap items-center gap-2 [&_button[data-testid='pulsante-storia']]:h-[30px] [&_button[data-testid='pulsante-storia']]:rounded-lg [&_button[data-testid='pulsante-storia']]:border-neutral-300 [&_button[data-testid='pulsante-storia']]:dark:border-neutral-700 [&_button[data-testid='pulsante-storia']]:dark:bg-neutral-800 [&_button[data-testid='pulsante-storia']]:dark:hover:bg-neutral-700 [&_button[data-testid='pulsante-storia']]:bg-card [&_button[data-testid='pulsante-storia']]:px-2.5 [&_button[data-testid='pulsante-storia']]:text-xs [&_button[data-testid='pulsante-storia']]:font-medium [&_button[data-testid='pulsante-storia']]:text-foreground [&_button[data-testid='pulsante-storia']]:shadow-2xs [&_button[data-testid='pulsante-storia']]:hover:bg-muted/70"
                >
                    <!-- La «Storia» la passa «Modifica utente» (slot `storia`), prima di «Guida». -->
                    <slot name="storia" />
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

            <div v-if="messaggio">
                <Alert :key="giroFlash" :message="messaggio.message" :type="messaggio.type" />
            </div>

            <p
                v-if="fuoriPortata"
                data-test="fuori-portata"
                class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800 dark:border-amber-800 dark:bg-amber-900/20 dark:text-amber-300"
            >
                {{ trans('users.label.fuori_portata') }}
            </p>

            <div class="grid grid-cols-1 items-start gap-5 lg:grid-cols-[minmax(0,1fr)_410px]">
                <div class="min-w-0 space-y-4">
                    <!-- Dati dell'utente -->
                    <section class="rounded-xl border border-border bg-card shadow-2xs">
                        <div class="flex items-center justify-between gap-2 border-b border-border/70 px-4 py-3 md:px-5">
                            <h2 class="text-sm font-semibold text-foreground">Dati dell’utente</h2>
                            <span class="text-xs text-muted-foreground">Campi obbligatori *</span>
                        </div>
                        <div class="grid grid-cols-1 gap-4 p-4 sm:grid-cols-2 md:p-5">
                            <div class="space-y-1.5">
                                <Label for="name" class="text-xs font-semibold text-foreground">
                                    {{ trans('users.label.name') }}
                                    <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                                </Label>
                                <Input
                                    id="name"
                                    v-model="form.name"
                                    autocomplete="name"
                                    placeholder="Es. Mario Rossi"
                                    :class="[CAMPO, form.errors.name ? CAMPO_ERRATO : '']"
                                    @input="form.clearErrors('name')"
                                />
                                <InputError data-errore="name" :message="form.errors.name" />
                            </div>
                            <div class="space-y-1.5">
                                <Label for="email" class="text-xs font-semibold text-foreground">
                                    {{ trans('users.label.email') }}
                                    <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                                </Label>
                                <Input
                                    id="email"
                                    v-model="form.email"
                                    type="email"
                                    autocomplete="email"
                                    placeholder="nome@esempio.it"
                                    :disabled="fuoriPortata"
                                    :class="[CAMPO, form.errors.email ? CAMPO_ERRATO : '']"
                                    @input="form.clearErrors('email')"
                                />
                                <InputError data-errore="email" :message="form.errors.email" />
                                <p class="text-xs text-muted-foreground">
                                    {{ modifica ? 'Se la cambi, il vecchio indirizzo riceve un avviso.' : 'Qui arriva il link per scegliere la password.' }}
                                </p>
                            </div>
                        </div>
                    </section>

                    <!-- Ruolo e permessi -->
                    <section class="rounded-xl border border-border bg-card shadow-2xs">
                        <div class="flex items-center justify-between gap-2 border-b border-border/70 px-4 py-3 md:px-5">
                            <h2 class="text-sm font-semibold text-foreground">Ruolo e permessi</h2>
                            <span class="text-xs text-muted-foreground">Che cosa può fare</span>
                        </div>
                        <div class="space-y-4 p-4 md:p-5">
                            <div class="space-y-1.5">
                                <Label for="ruolo" class="text-xs font-semibold text-foreground">
                                    Ruolo
                                    <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                                </Label>
                                <div
                                    v-if="fuoriPortata"
                                    id="ruolo"
                                    data-ruolo-bloccato
                                    class="flex h-9 w-full items-center rounded-lg border border-border bg-muted/40 px-2.5 text-[13px] text-muted-foreground"
                                >
                                    {{ ruoloScelto ? nomeDelRuolo(ruoloScelto.name) : '—' }}
                                </div>
                                <MenuFiltroSelect
                                    v-else
                                    id="ruolo"
                                    data-campo="ruolo"
                                    altezza-media
                                    :model-value="form.roles === null ? null : String(form.roles)"
                                    :options="opzioniRuolo"
                                    :clearable="false"
                                    :errore="!!form.errors.roles"
                                    placeholder="Scegli il ruolo"
                                    placeholder-ricerca="Cerca un ruolo…"
                                    @update:model-value="scegliRuolo"
                                />
                                <InputError data-errore="roles" :message="form.errors.roles" />
                                <p class="text-xs text-muted-foreground">I permessi del ruolo arrivano da soli: li vedi a destra.</p>
                            </div>

                            <div class="space-y-1.5">
                                <div class="flex items-center justify-between gap-2">
                                    <Label for="permessi" class="text-xs font-semibold text-foreground">Permessi in più</Label>
                                    <span class="text-xs text-muted-foreground">Facoltativi</span>
                                </div>
                                <MenuFiltroMultiSelect
                                    id="permessi"
                                    data-campo="permessi"
                                    :model-value="form.permissions"
                                    :options="opzioniPermessi"
                                    :disabled="fuoriPortata"
                                    :errore="!!form.errors.permissions"
                                    placeholder="Nessuno: bastano quelli del ruolo"
                                    placeholder-ricerca="Cerca un permesso…"
                                    testo-vuoto="Nessun permesso da aggiungere"
                                    etichetta-singolare="permesso in più"
                                    etichetta-plurale="permessi in più"
                                    @update:model-value="scegliPermessi"
                                />
                                <!-- Un rifiuto del server sui permessi aggiuntivi si vede qui sotto, come per gli altri campi. -->
                                <InputError data-errore="permissions" :message="form.errors.permissions" />
                                <p class="text-xs text-muted-foreground">Solo per questo utente, oltre a quelli del ruolo.</p>

                                <ul v-if="permessiSoloInLettura.length" class="space-y-1 pt-1">
                                    <li
                                        v-for="permesso in permessiSoloInLettura"
                                        :key="permesso.id"
                                        data-test="solo-in-lettura"
                                        class="flex flex-wrap items-baseline gap-x-1.5 text-[13px]"
                                    >
                                        <span class="font-medium text-foreground">{{ permesso.name }}</span>
                                        <span class="text-xs text-muted-foreground">Lo può togliere solo chi ha questo permesso.</span>
                                    </li>
                                </ul>
                            </div>
                        </div>
                    </section>

                    <!-- Anagrafica associata -->
                    <section class="rounded-xl border border-border bg-card shadow-2xs">
                        <div class="flex items-center justify-between gap-2 border-b border-border/70 px-4 py-3 md:px-5">
                            <h2 class="text-sm font-semibold text-foreground">Anagrafica associata</h2>
                            <span class="text-xs text-muted-foreground">Per l’area riservata</span>
                        </div>
                        <div class="space-y-1.5 p-4 md:p-5">
                            <div class="flex items-center justify-between gap-2">
                                <Label for="anagrafica" class="text-xs font-semibold text-foreground">Anagrafica</Label>
                                <span class="text-xs text-muted-foreground">Facoltativa</span>
                            </div>
                            <MenuFiltroSelect
                                id="anagrafica"
                                data-campo="anagrafica"
                                altezza-media
                                :model-value="form.anagrafica === null || form.anagrafica === undefined ? null : String(form.anagrafica)"
                                :options="opzioniAnagrafica"
                                :errore="!!form.errors.anagrafica"
                                placeholder="Scegli dalla rubrica"
                                placeholder-ricerca="Cerca un’anagrafica…"
                                testo-vuoto="Nessuna anagrafica trovata"
                                @update:model-value="scegliAnagrafica"
                            />
                            <InputError data-errore="anagrafica" :message="form.errors.anagrafica" />
                            <p class="text-xs text-muted-foreground">
                                Con l’anagrafica, l’utente vede nell’area riservata i suoi dati e quelli dei suoi condomini.
                            </p>
                        </div>
                    </section>
                </div>

                <div class="min-w-0 space-y-4">
                    <PermessiDelRuolo :ruolo="ruoloScelto" :aggiuntivi="form.permissions" />
                </div>
            </div>

            <!-- In basso: Salva poi Annulla (decisione 924) -->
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
        </form>

        <UtentiGuide :open="guidaAperta" @update:open="guidaAperta = $event" />
    </div>
</template>
