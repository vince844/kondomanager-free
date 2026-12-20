<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * L'elenco dei ruoli nella grafica nuova (decisioni 949 e 950), dentro la cornice della sezione «Utenti e accessi»
 * (`layouts/utenti/Layout.vue`: «‹ Impostazioni», le schede con i numeri, il messaggio dell'ultima azione e «Guida»).
 *
 * - In alto «Nuovo ruolo». La barra cerca per nome qui nella pagina: i ruoli sono pochi e arrivano tutti.
 * - Una card per ruolo: il nome e la descrizione; a destra, come nelle card di segnalazioni e comunicazioni, i badge
 *   «Per chi si registra» (il ruolo dei nuovi iscritti) e «Di serie» (i ruoli di sistema) e il menu «…»; nella striscia, gli utenti, i permessi (il numero apre la finestra che li mostra divisi
 *   per area) e se il ruolo entra nel pannello amministratore.
 * - Sotto la descrizione del ruolo dei nuovi iscritti, qualunque sia, una riga dice chi lo riceve e dove si cambia
 *   (Impostazioni › Generali). La descrizione dei ruoli di serie è scritta nel database ed è la stessa per tutti, quindi
 *   non può dirlo lei: il ruolo dei nuovi iscritti si sceglie nelle impostazioni. Lo cambia solo un amministratore
 *   (Coda 258, decisione 134.1): agli altri la riga lo dice, senza il collegamento.
 * - Decisione 950 (2): i ruoli di serie non hanno il menu «…». Il server non li modifica né li elimina, e prima le due
 *   voci aprivano soltanto la finestra che lo diceva.
 * - «Elimina» sul ruolo dei nuovi iscritti apre la finestra che dice di sceglierne prima un altro (Coda 258), senza
 *   mandare niente; sugli altri la conferma dice che cosa succede ai loro utenti, come fa il server
 *   (`RoleController::destroy`, `EliminareUnRuoloTest.php`).
 *
 * ⚠️ Le card hanno per chiave l'id del ruolo, e la finestra dei permessi rilegge il ruolo dall'elenco a ogni disegno
 * (decisione 135.1): quando l'elenco cambia sotto la pagina (un ruolo eliminato o creato) ogni card segue il suo ruolo,
 * e la finestra non mostra i permessi di un ruolo di prima.
 */
import { computed, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { Check, FilePenLine, Key, Lock, MoreHorizontal, Plus, Search, Shield, Trash2, X } from 'lucide-vue-next';
import Alert from '@/components/Alert.vue';
import BadgeElenco from '@/components/BadgeElenco.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import FinestraPermessi from '@/components/utenti/FinestraPermessi.vue';
import {
    AlertDialog,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { usePermission } from '@/composables/permissions';
import { useConfermaEliminazione } from '@/composables/useConfermaEliminazione';
import { Permission } from '@/enums/Permission';
import { CLASSE_BADGE_CARD, CLASSE_MENU_CARD, CLASSE_RIGA_CARD } from '@/lib/cardElenco';
import AppLayout from '@/layouts/AppLayout.vue';
import UtentiLayout from '@/layouts/utenti/Layout.vue';
import type { Flash } from '@/types/flash';
import type { Role } from '@/types/roles';
import { AlertDialogCancel } from 'reka-ui';
import { FILA_PULSANTI, PULSANTE_CHIARO } from '@/lib/finestre/pulsanti';

const props = defineProps<{ roles: Role[] }>();

// Il messaggio dell'ultima azione si mostra qui, sopra l'elenco, e non in cima al layout delle schede.
const paginaInertia = usePage<{ flash?: { message?: Flash } }>();
const flashMessage = computed(() => paginaInertia.props.flash?.message);

// Il ruolo dei nuovi iscritti lo cambia solo un amministratore (`ImpostazioniGeneraliController`).
const { hasRole } = usePermission();
const puoCambiareRuoloDeiNuovi = computed(() => hasRole(['amministratore']));

// ── Ricerca, locale ──────────────────────────────────────────────────────────────────────────────────────────────
const ricerca = ref('');
const cercaAttiva = computed(() => ricerca.value.trim() !== '');

const elenco = computed(() => {
    const cercato = ricerca.value.trim().toLowerCase();
    return cercato ? props.roles.filter((ruolo) => ruolo.name.toLowerCase().includes(cercato)) : props.roles;
});

// Il numero segue la ricerca: con «segre» dice «1 ruolo», non tutti.
const etichettaConteggio = computed(() => (elenco.value.length === 1 ? '1 ruolo' : `${elenco.value.length} ruoli`));

function contoPermessi(n: number): string {
    return n === 1 ? '1 permesso' : `${n} permessi`;
}

function contoUtenti(n: number): string {
    if (n === 0) return 'Nessun utente';
    return n === 1 ? '1 utente' : `${n} utenti`;
}

function entraNelPannello(ruolo: Role): boolean {
    return (ruolo.permissions ?? []).some((permesso) => permesso.name === Permission.ACCESS_ADMIN_PANEL);
}

function urlModifica(ruolo: Role): string {
    return route('ruoli.edit', { id: ruolo.id });
}

// ── La finestra dei permessi ─────────────────────────────────────────────────────────────────────────────────────
// Si tiene l'id, non il ruolo: la finestra rilegge il ruolo dall'elenco, anche dopo un ricarico (decisione 135.1).
const finestraPermessiAperta = ref(false);
const idDeiPermessi = ref<number | null>(null);
const ruoloDeiPermessi = computed(() => props.roles.find((ruolo) => ruolo.id === idDeiPermessi.value) ?? null);

function apriPermessi(ruolo: Role): void {
    idDeiPermessi.value = ruolo.id;
    finestraPermessiAperta.value = true;
}

// ── Eliminazione ─────────────────────────────────────────────────────────────────────────────────────────────────
/**
 * Il ciclo della conferma vive in `useConfermaEliminazione`. Il ruolo dei nuovi iscritti non arriva alla conferma: il
 * server lo rifiuterebbe (Coda 258), e si apre la finestra che dice di sceglierne prima un altro nelle impostazioni
 * generali, con un solo pulsante che la chiude.
 */
const eliminazione = useConfermaEliminazione<Role>();
const bloccoAperto = ref(false);
const ruoloBloccato = ref<Role | null>(null);

function chiediEliminazione(ruolo: Role): void {
    if (ruolo.is_registration_role) {
        ruoloBloccato.value = ruolo;
        bloccoAperto.value = true;
        return;
    }
    eliminazione.chiedi(ruolo);
}

const nomeDaEliminare = computed(() => eliminazione.daEliminare.value?.name ?? '');
const titoloEliminazione = computed(() => `Eliminare il ruolo «${nomeDaEliminare.value}»?`);
// Come fa il server: il ruolo si toglie a tutti i suoi utenti, e «utente» lo riceve solo chi resta senza ruoli.
// `users_count` conta tutti gli utenti del ruolo, anche chi ne ha due.
const utentiDaEliminare = computed(() => eliminazione.daEliminare.value?.users_count || 0);

function confermaEliminazione(): void {
    eliminazione.conferma((ruolo) => {
        router.delete(route('ruoli.destroy', { id: ruolo.id }), {
            preserveScroll: true,
            onFinish: () => eliminazione.conclusa(),
        });
    });
}
</script>

<template>
    <Head :title="trans('users.header.list_roles_head')" />

    <AppLayout :breadcrumbs="[]" sfondo="grigio">
        <UtentiLayout titolo="Ruoli">
            <template #azioni>
                <Link
                    :href="route('ruoli.create')"
                    data-azione="nuovo-ruolo"
                    class="inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-2.5 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
                >
                    <Plus class="size-3.5 shrink-0" aria-hidden="true" />
                    <span>Nuovo ruolo</span>
                </Link>
            </template>

            <!-- La barra: ricerca per nome e conteggio -->
            <div data-card-ricerca class="space-y-2.5 rounded-xl border border-border bg-card px-3.5 py-2.5 shadow-2xs">
                <div class="flex flex-col gap-2.5 lg:flex-row lg:items-center lg:justify-between">
                    <div class="relative w-full sm:max-w-[290px] sm:flex-1">
                        <Search class="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
                        <input
                            v-model="ricerca"
                            type="text"
                            autocomplete="off"
                            data-campo="cerca-ruoli"
                            placeholder="Cerca un ruolo…"
                            aria-label="Cerca un ruolo per nome"
                            class="h-8 w-full rounded-md border border-border bg-card pr-8 pl-8 text-[13px] text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
                        />
                        <button
                            v-if="ricerca"
                            type="button"
                            data-azione="azzera-ricerca"
                            aria-label="Svuota la ricerca"
                            class="absolute top-1/2 right-1.5 inline-flex size-5 -translate-y-1/2 cursor-pointer items-center justify-center rounded text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                            @click="ricerca = ''"
                        >
                            <X class="size-3.5" aria-hidden="true" />
                        </button>
                    </div>

                    <div class="flex items-center justify-between gap-2 lg:justify-end">
                        <span data-conteggio-ruoli class="text-xs font-medium whitespace-nowrap text-muted-foreground tabular-nums">
                            {{ etichettaConteggio }}
                        </span>
                    </div>
                </div>
            </div>

            <!-- Il messaggio dell'ultima azione: sotto i filtri, subito sopra l'elenco, vicino a ciò che è cambiato -->
            <div v-if="flashMessage">
                <Alert :message="flashMessage.message" :type="flashMessage.type" />
            </div>

            <!-- I ruoli, oppure lo stato vuoto -->
            <div v-if="elenco.length > 0" class="space-y-3">
                <article
                    v-for="ruolo in elenco"
                    :key="ruolo.id"
                    :data-ruolo-card="ruolo.id"
                    class="rounded-xl border border-border bg-card shadow-2xs"
                >
                    <div :class="CLASSE_RIGA_CARD">
                        <div
                            class="flex size-9 shrink-0 items-center justify-center rounded-lg border border-border bg-background text-foreground md:size-11"
                            aria-hidden="true"
                        >
                            <Shield class="size-4 text-muted-foreground" />
                        </div>

                        <div class="min-w-0 flex-1">
                            <span data-nome-ruolo class="block text-sm font-semibold break-words text-foreground">{{ ruolo.name }}</span>
                            <p class="mt-1 text-[13px] text-muted-foreground">
                                <span v-if="ruolo.description" class="line-clamp-1">{{ ruolo.description }}</span>
                                <span v-else class="italic">Senza descrizione</span>
                            </p>
                            <p v-if="ruolo.is_registration_role" data-ruolo-dei-nuovi class="mt-1 text-[13px] text-muted-foreground">
                                Lo ricevono i nuovi utenti che si registrano dal sito.
                                <template v-if="puoCambiareRuoloDeiNuovi">
                                    Si cambia in
                                    <Link
                                        :href="route('impostazioni.generali')"
                                        data-azione="cambia-ruolo-dei-nuovi"
                                        class="font-medium text-foreground underline underline-offset-2 hover:no-underline"
                                    >Impostazioni › Generali</Link>, alla voce «Ruolo predefinito nuovi utenti».
                                </template>
                                <template v-else>Lo cambia solo un amministratore, nelle impostazioni generali.</template>
                            </p>
                        </div>

                        <div v-if="ruolo.is_registration_role || ruolo.is_protected" data-badge-ruolo :class="CLASSE_BADGE_CARD">
                            <BadgeElenco v-if="ruolo.is_registration_role" data-per-chi-si-registra tono="verde">
                                <span class="size-1.5 shrink-0 rounded-full bg-emerald-500" aria-hidden="true" />
                                <span>Per chi si registra</span>
                            </BadgeElenco>
                            <BadgeElenco v-if="ruolo.is_protected" data-di-serie tono="neutro">
                                <Lock class="size-3 shrink-0" aria-hidden="true" />
                                <span>Di serie</span>
                            </BadgeElenco>
                        </div>

                        <!-- I ruoli di serie non hanno il menu (decisione 950 (2)): il server non li tocca. -->
                        <DropdownMenu v-if="!ruolo.is_protected">
                            <DropdownMenuTrigger as-child>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="icon"
                                    data-azione="menu-ruolo"
                                    :aria-label="`Azioni per ${ruolo.name}`"
                                    :class="CLASSE_MENU_CARD"
                                >
                                    <MoreHorizontal class="size-4" aria-hidden="true" />
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end" class="w-[175px] rounded-[10px] border-border bg-card p-1 shadow-sm">
                                <DropdownMenuItem as-child class="cursor-pointer gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium [&>svg]:size-3.5">
                                    <Link :href="urlModifica(ruolo)" data-azione-menu="modifica" class="flex items-center gap-2">
                                        <FilePenLine class="size-3.5 shrink-0" aria-hidden="true" />
                                        <span>Modifica</span>
                                    </Link>
                                </DropdownMenuItem>
                                <DropdownMenuSeparator class="my-1" />
                                <DropdownMenuItem
                                    data-azione-menu="elimina"
                                    class="flex cursor-pointer items-center gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium text-destructive focus:text-destructive [&>svg]:size-3.5"
                                    @select="chiediEliminazione(ruolo)"
                                >
                                    <Trash2 class="size-3.5 shrink-0" aria-hidden="true" />
                                    <span>Elimina</span>
                                </DropdownMenuItem>
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </div>

                    <div
                        class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1.5 rounded-b-xl border-t border-border/60 bg-slate-50/70 px-3.5 py-2 text-xs text-muted-foreground md:px-5 dark:bg-zinc-900/50"
                    >
                        <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1">
                            <span class="inline-flex items-center gap-1.5">
                                <span>Utenti</span>
                                <strong data-utenti-ruolo class="font-medium text-foreground/90 tabular-nums">{{ ruolo.users_count ?? 0 }}</strong>
                            </span>
                            <span aria-hidden="true">·</span>
                            <button
                                v-if="(ruolo.permissions ?? []).length > 0"
                                type="button"
                                data-apri-permessi
                                class="inline-flex cursor-pointer items-center gap-1.5 font-medium text-foreground/90 underline decoration-dotted underline-offset-2 tabular-nums hover:text-foreground"
                                @click="apriPermessi(ruolo)"
                            >
                                <Key class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                                <span>{{ contoPermessi(ruolo.permissions.length) }}</span>
                            </button>
                            <span v-else data-nessun-permesso class="inline-flex items-center gap-1.5">
                                <Key class="size-3.5 shrink-0" aria-hidden="true" />
                                <span>Nessun permesso</span>
                            </span>
                        </div>
                        <div class="shrink-0">
                            <span
                                v-if="entraNelPannello(ruolo)"
                                data-pannello="si"
                                class="inline-flex items-center gap-1.5 font-medium text-foreground/90"
                            >
                                <Check class="size-3.5 shrink-0 text-emerald-600 dark:text-emerald-400" aria-hidden="true" />
                                Entra nel pannello amministratore
                            </span>
                            <span v-else data-pannello="no" class="italic">Solo l’area riservata</span>
                        </div>
                    </div>
                </article>
            </div>

            <div v-else data-stato-vuoto class="rounded-xl border border-dashed border-border bg-card px-6 py-12 text-center shadow-2xs">
                <div class="mx-auto mb-3 flex size-11 items-center justify-center rounded-xl bg-muted text-muted-foreground">
                    <Search v-if="cercaAttiva" class="size-5" aria-hidden="true" />
                    <Shield v-else class="size-5" aria-hidden="true" />
                </div>
                <h2 class="text-sm font-semibold text-foreground">
                    {{ cercaAttiva ? 'Nessun ruolo con questo nome' : 'Nessun ruolo ancora' }}
                </h2>
                <p v-if="cercaAttiva" class="mx-auto mt-1 max-w-xl text-[13px] text-muted-foreground">Prova con un’altra parola.</p>
                <p v-else class="mx-auto mt-1 max-w-xl text-[13px] text-muted-foreground">«Nuovo ruolo» in alto crea il primo.</p>
            </div>
        </UtentiLayout>

        <FinestraPermessi
            v-model:open="finestraPermessiAperta"
            :titolo="ruoloDeiPermessi ? `I permessi del ruolo «${ruoloDeiPermessi.name}»` : 'I permessi del ruolo'"
            :sottotitolo="ruoloDeiPermessi?.description || null"
            :permessi="ruoloDeiPermessi?.permissions ?? []"
            :etichette="ruoloDeiPermessi ? [contoUtenti(ruoloDeiPermessi.users_count ?? 0)] : []"
        />

        <!-- La conferma dell'eliminazione: dice che cosa succede agli utenti del ruolo, come fa il server. -->
        <ConfirmDialog
            :model-value="eliminazione.confermaAperta.value"
            :title="titoloEliminazione"
            confirm-text="Elimina"
            cancel-text="Annulla"
            variant="destructive"
            :loading="eliminazione.inCorso.value"
            @update:model-value="eliminazione.suCambioApertura"
            @confirm="confermaEliminazione"
        >
            <span v-if="utentiDaEliminare === 1" data-testo-conferma>
                Il ruolo <strong class="font-semibold">"{{ nomeDaEliminare }}"</strong> ha <strong class="font-semibold">1</strong> utente
                associato: lo perderà, e se non ha un altro ruolo riceverà il ruolo «utente».
            </span>
            <span v-else-if="utentiDaEliminare > 1" data-testo-conferma>
                Il ruolo <strong class="font-semibold">"{{ nomeDaEliminare }}"</strong> ha
                <strong class="font-semibold">{{ utentiDaEliminare }}</strong> utenti associati: lo perderanno, e chi non ha un altro ruolo
                riceverà il ruolo «utente».
            </span>
            <span v-else data-testo-conferma>
                Questa azione non è reversibile. Eliminerà il ruolo <strong class="font-semibold">"{{ nomeDaEliminare }}"</strong> e tutti i
                dati ad esso associati.
            </span>
        </ConfirmDialog>

        <!-- Il ruolo dei nuovi iscritti non si elimina (Coda 258): la finestra lo dice prima dell'invio. Il nome è testo, non HTML. -->
        <AlertDialog :open="bloccoAperto" @update:open="bloccoAperto = $event">
            <AlertDialogContent data-finestra-nuovi-iscritti>
                <AlertDialogHeader class="text-left">
                    <AlertDialogTitle>{{ trans('ruoli.registration_role_dialog_title') }}</AlertDialogTitle>
                    <AlertDialogDescription>
                        {{ trans('ruoli.cannot_delete_registration_role', { role: ruoloBloccato?.name ?? '' }) }}
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <div :class="FILA_PULSANTI">
                    <AlertDialogCancel :class="PULSANTE_CHIARO" @click="bloccoAperto = false">
                        <Check class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>{{ trans('ruoli.registration_role_dialog_close') }}</span>
                    </AlertDialogCancel>
                </div>
            </AlertDialogContent>
        </AlertDialog>
    </AppLayout>
</template>
