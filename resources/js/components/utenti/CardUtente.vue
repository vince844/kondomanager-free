<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La card di un utente nell'elenco della grafica nuova (decisioni 949 e 950), al posto della riga della tabella.
 *
 * In alto le iniziali, il nome e l'email; a destra, come nelle card di segnalazioni e comunicazioni, i badge e il menu
 * «…»: prima lo stato con il pallino («Sospeso», «Email da verificare»), poi «Tu» e il ruolo. Nella striscia sotto l'ultimo accesso, il giorno della registrazione e il numero dei permessi, che apre la
 * finestra dei permessi; a destra l'anagrafica associata. Sul telefono la striscia sta in un cassetto che si apre con «Dettagli», in
 * fondo alla riga dei badge, come nelle card di comunicazioni e segnalazioni (11/12/2026).
 *
 * ## Il menu offre solo ciò che il server accetterebbe
 *
 * Sono le regole della riga della tabella di prima (`DataTableRowActions.vue` e lo scudo di `columns.ts`), portate qui
 * una per una:
 *
 * - ogni comando vale solo per un account nella portata di chi guarda (Coda 258, decisione 134.1): `gestibile` lo
 *   calcola il server con la stessa regola che usa per rifiutare. Fuori portata il menu non c'è;
 * - ogni comando chiede il permesso della sua rotta (decisione 136.3): «Modifica», «Invia di nuovo l'accesso» e la
 *   verifica dell'email «Modifica utenti», sospendere e riattivare «Sospendi utenti», eliminare «Elimina utenti»;
 * - sospendere, eliminare, rimandare l'accesso e togliere la verifica non valgono sulla propria riga né sull'ultimo
 *   amministratore attivo (Coda 399); rimettere la verifica si può sempre;
 * - senza nessun comando il menu non compare.
 *
 * La verifica dell'email, che prima era il clic sullo scudo accanto al nome, ora è una voce del menu: chiede anche le
 * card (`stats`), perché il numero dei «da verificare» cambia (Coda 416). Sospendere e riattivare fanno lo stesso.
 *
 * La casella a sinistra delle iniziali sceglie la card per le azioni in blocco (decisione 952); c'è solo dove la pagina
 * sceglie (`sceglibile`).
 */
import { computed, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { format, parseISO } from 'date-fns';
import { BadgeCheck, BadgeX, ChevronDown, FilePenLine, KeyRound, Mail, MoreHorizontal, PauseCircle, PlayCircle, Send, Trash2, User } from 'lucide-vue-next';
import BadgeElenco from '@/components/BadgeElenco.vue';
import { CLASSE_BADGE_CARD, CLASSE_MENU_CARD, CLASSE_RIGA_CARD, ROSSO_DELLO_STATO } from '@/lib/cardElenco';
import { giornoItaliano } from '@/lib/giorno';
import { rigaSubito, spostaNelConteggio, unicoValore } from '@/lib/rigaSubito';
import CasellaScelta from '@/components/moderazione/CasellaScelta.vue';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { usePermission } from '@/composables/permissions';
import { Permission } from '@/enums/Permission';

/** Un utente come lo manda l'elenco (`IndexUserResource`): i ruoli sono nomi, non oggetti. */
export interface UtenteElenco {
    id: number | string;
    name: string;
    email: string;
    suspended_at: string | null;
    email_verified_at: string | null;
    last_login_at?: string | null;
    /** Il giorno in cui l'account è nato, `aaaa-mm-gg`, contato con l'ora dello studio: lo stesso che usa il filtro. */
    registrato_il?: string | null;
    roles: Array<string | { name: string }>;
    permissions: Array<{ id?: number; name: string; description?: string | null }>;
    anagrafica?: { id: number; nome: string; indirizzo?: string | null } | null;
    is_self?: boolean;
    is_ultimo_amministratore?: boolean;
    gestibile?: boolean;
}

const props = defineProps<{
    utente: UtenteElenco;
    // Le azioni in blocco dell'elenco (decisione 952): la casella c'è solo dove la pagina sceglie.
    sceglibile?: boolean;
    scelto?: boolean;
}>();

const emit = defineEmits<{
    (e: 'permessi', utente: UtenteElenco): void;
    (e: 'reinvita', utente: UtenteElenco): void;
    (e: 'elimina', utente: UtenteElenco): void;
    (e: 'scegli', utente: UtenteElenco): void;
}>();

const { hasPermission, generateRoute } = usePermission();

/** Il nome del ruolo con la maiuscola, solo a video: nel database resta com'è scritto. */
const maiuscola = (testo: string) => (testo ? testo.charAt(0).toUpperCase() + testo.slice(1) : testo);

const ruoli = computed(() => (props.utente.roles ?? []).map((ruolo) => maiuscola(typeof ruolo === 'string' ? ruolo : ruolo.name)));

const iniziali = computed(() => {
    const parole = props.utente.name.trim().split(/\s+/);
    const prima = parole[0]?.charAt(0) ?? '';
    const ultima = parole.length > 1 ? parole[parole.length - 1].charAt(0) : '';

    return (prima + ultima).toUpperCase();
});

const ultimoAccesso = computed(() => (props.utente.last_login_at ? format(parseISO(props.utente.last_login_at), 'dd/MM/yyyy HH:mm') : null));

const numeroPermessi = computed(() => props.utente.permissions?.length ?? 0);

/** Sul telefono la striscia è chiusa: si apre con «Dettagli» in fondo alla riga dei badge. */
const cassettoMobileAperto = ref(false);

const sospeso = computed(() => Boolean(props.utente.suspended_at));
const verificato = computed(() => Boolean(props.utente.email_verified_at));

const gestibile = computed(() => props.utente.gestibile === true);
const intoccabile = computed(() => props.utente.is_self === true || props.utente.is_ultimo_amministratore === true);

const puoModificare = computed(() => gestibile.value && hasPermission([Permission.EDIT_USERS]));
const puoSospendere = computed(() => gestibile.value && hasPermission([Permission.SUSPEND_USERS]) && !intoccabile.value);
const puoRiattivare = computed(() => gestibile.value && hasPermission([Permission.SUSPEND_USERS]));
const puoReinvitare = computed(() => gestibile.value && hasPermission([Permission.EDIT_USERS]) && !intoccabile.value);
const puoEliminare = computed(() => gestibile.value && hasPermission([Permission.DELETE_USERS]) && !intoccabile.value);
const puoCambiareVerifica = computed(
    () => gestibile.value && hasPermission([Permission.EDIT_USERS]) && (!verificato.value || !intoccabile.value),
);

const puoSospendereORiattivare = computed(() => (sospeso.value ? puoRiattivare.value : puoSospendere.value));

const haComandi = computed(
    () => puoModificare.value || puoSospendereORiattivare.value || puoReinvitare.value || puoCambiareVerifica.value || puoEliminare.value,
);

const puoVedereAnagrafica = computed(() => hasPermission(['Visualizza anagrafiche']));

/**
 * Le richieste che cambiano lo stato chiedono la riga e le card: i numeri sopra l'elenco cambiano con loro. E `meta`: con la card «Sospesi»
 * accesa, la riga riattivata esce dall'elenco, e il totale e le pagine devono seguirla.
 */
const soloElencoECard = { preserveScroll: true, only: ['users', 'stats', 'meta', 'flash'] };

/**
 * La card cambia subito (`rigaSubito`) ed esce dall'elenco se la card in alto («Sospesi», «Email da verificare») non la mostrerebbe
 * più; il numero di quella card cambia con lei. L'ora vera la scrive il server: qui basta che il campo non sia vuoto.
 */
const filtroDelServer = (pagina: Record<string, unknown>, chiave: 'stato' | 'verifica') =>
    unicoValore((pagina.filters as Record<string, unknown> | undefined)?.[chiave]);

function sospendiORiattiva(): void {
    router.put(route(sospeso.value ? 'utenti.unsuspend' : 'utenti.suspend', props.utente.id), {}, {
        ...soloElencoECard,
        ...rigaSubito<UtenteElenco>({
            prop: 'users',
            id: props.utente.id,
            cambia: (riga) => ({ suspended_at: riga.suspended_at ? null : new Date().toISOString() }),
            esce: (dopo, pagina) => {
                const stato = filtroDelServer(pagina, 'stato');
                return stato !== null && (stato === 'sospeso') !== Boolean(dopo.suspended_at);
            },
            altro: (prima, dopo, pagina) => ({
                stats: spostaNelConteggio(pagina.stats, prima.suspended_at ? 'sospesi' : null, dopo.suspended_at ? 'sospesi' : null),
            }),
        }),
    });
}

function cambiaVerifica(): void {
    router.put(route('utenti.toggle-verification', props.utente.id), {}, {
        ...soloElencoECard,
        ...rigaSubito<UtenteElenco>({
            prop: 'users',
            id: props.utente.id,
            cambia: (riga) => ({ email_verified_at: riga.email_verified_at ? null : new Date().toISOString() }),
            esce: (dopo, pagina) => {
                const verifica = filtroDelServer(pagina, 'verifica');
                return verifica !== null && (verifica === 'verificato') !== Boolean(dopo.email_verified_at);
            },
            altro: (prima, dopo, pagina) => ({
                stats: spostaNelConteggio(pagina.stats, prima.email_verified_at ? null : 'da_verificare', dopo.email_verified_at ? null : 'da_verificare'),
            }),
        }),
    });
}
</script>

<template>
    <article
        :data-utente-card="utente.id"
        class="rounded-xl border bg-card shadow-2xs transition-colors"
        :class="scelto ? 'border-foreground/40' : 'border-border'"
    >
        <div :class="CLASSE_RIGA_CARD">
            <div v-if="sceglibile" class="flex pt-2.5 md:pt-0">
                <CasellaScelta :scelto="Boolean(scelto)" :etichetta="utente.name" @scegli="emit('scegli', utente)" />
            </div>
            <div
                class="flex size-9 shrink-0 items-center justify-center rounded-lg border border-border bg-background text-[13px] font-bold tracking-tight text-foreground md:size-11"
                aria-hidden="true"
            >
                {{ iniziali }}
            </div>

            <div class="min-w-0 flex-1">
                <Link
                    v-if="puoModificare"
                    :href="route('utenti.edit', utente.id)"
                    data-azione="apri-utente"
                    class="text-sm font-semibold break-words text-foreground underline-offset-2 hover:underline"
                >
                    {{ utente.name }}
                </Link>
                <span v-else class="text-sm font-semibold break-words text-foreground">{{ utente.name }}</span>
                <p class="mt-1 flex items-center gap-1.5 text-[13px] text-muted-foreground">
                    <Mail class="size-3.5 shrink-0" aria-hidden="true" />
                    <span class="truncate">{{ utente.email.toLowerCase() }}</span>
                </p>
            </div>

            <div data-badge-utente :class="CLASSE_BADGE_CARD">
                <BadgeElenco v-if="sospeso" data-stato-utente="sospeso" :class="ROSSO_DELLO_STATO">
                    <span class="size-1.5 shrink-0 rounded-full bg-red-500" aria-hidden="true" />
                    <span>Sospeso</span>
                </BadgeElenco>
                <BadgeElenco v-if="!verificato" data-email-da-verificare tono="ambra">
                    <span class="size-1.5 shrink-0 rounded-full bg-amber-500" aria-hidden="true" />
                    <span>Email da verificare</span>
                </BadgeElenco>
                <BadgeElenco v-if="utente.is_self" data-tu tono="neutro">Tu</BadgeElenco>
                <BadgeElenco v-for="ruolo in ruoli" :key="ruolo" data-ruolo tono="bianco">{{ ruolo }}</BadgeElenco>
                <BadgeElenco v-if="ruoli.length === 0" data-ruolo-assente tono="neutro">Nessun ruolo</BadgeElenco>
                <button
                    type="button"
                    data-cassetto-mobile-toggle
                    :aria-expanded="cassettoMobileAperto ? 'true' : 'false'"
                    class="inline-flex h-7 shrink-0 cursor-pointer items-center gap-1 rounded-md px-2 text-xs font-medium text-muted-foreground transition-colors hover:bg-muted/60 hover:text-foreground ml-auto md:hidden"
                    @click="cassettoMobileAperto = !cassettoMobileAperto"
                >
                    <span>{{ cassettoMobileAperto ? 'Nascondi' : 'Dettagli' }}</span>
                    <ChevronDown class="size-3.5 transition-transform" :class="cassettoMobileAperto ? 'rotate-180' : ''" aria-hidden="true" />
                </button>
            </div>

            <div v-if="haComandi" class="shrink-0">
                <DropdownMenu>
                    <DropdownMenuTrigger as-child>
                        <Button
                            variant="outline"
                            size="icon"
                            data-azione="menu-utente"
                            :class="CLASSE_MENU_CARD"
                            :aria-label="`Azioni per ${utente.name}`"
                        >
                            <MoreHorizontal class="size-4" />
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end" class="w-[240px] rounded-[10px] border-border bg-card p-1 shadow-sm">
                        <DropdownMenuItem
                            v-if="puoModificare"
                            as-child
                            class="cursor-pointer gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium [&>svg]:size-3.5"
                        >
                            <Link :href="route('utenti.edit', utente.id)" data-azione-menu="modifica" class="flex items-center gap-2">
                                <FilePenLine class="size-3.5 shrink-0" />
                                <span>Modifica</span>
                            </Link>
                        </DropdownMenuItem>
                        <DropdownMenuItem
                            v-if="puoSospendereORiattivare"
                            :data-azione-menu="sospeso ? 'riattiva' : 'sospendi'"
                            class="flex cursor-pointer items-center gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium [&>svg]:size-3.5"
                            @select="sospendiORiattiva"
                        >
                            <PlayCircle v-if="sospeso" class="size-3.5 shrink-0" />
                            <PauseCircle v-else class="size-3.5 shrink-0" />
                            <span>{{ sospeso ? 'Riattiva' : 'Sospendi' }}</span>
                        </DropdownMenuItem>
                        <DropdownMenuItem
                            v-if="puoReinvitare"
                            data-azione-menu="reinvita"
                            class="flex cursor-pointer items-center gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium [&>svg]:size-3.5"
                            @select="emit('reinvita', utente)"
                        >
                            <Send class="size-3.5 shrink-0" />
                            <span>Invia di nuovo l’accesso</span>
                        </DropdownMenuItem>
                        <DropdownMenuItem
                            v-if="puoCambiareVerifica"
                            data-azione-menu="verifica"
                            class="flex cursor-pointer items-center gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium [&>svg]:size-3.5"
                            @select="cambiaVerifica"
                        >
                            <BadgeX v-if="verificato" class="size-3.5 shrink-0" />
                            <BadgeCheck v-else class="size-3.5 shrink-0" />
                            <span>{{ verificato ? 'Togli la verifica dell’email' : 'Segna l’email come verificata' }}</span>
                        </DropdownMenuItem>
                        <template v-if="puoEliminare">
                            <DropdownMenuSeparator class="my-1" />
                            <DropdownMenuItem
                                data-azione-menu="elimina"
                                class="flex cursor-pointer items-center gap-2 rounded-md px-2.5 py-[7px] text-[13px] font-medium text-destructive focus:text-destructive [&>svg]:size-3.5"
                                @select="emit('elimina', utente)"
                            >
                                <Trash2 class="size-3.5 shrink-0" />
                                <span>Elimina</span>
                            </DropdownMenuItem>
                        </template>
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>
        </div>

        <!-- La striscia: sul computer sempre aperta, sul telefono nel cassetto qui sotto -->
        <div
            data-striscia
            class="hidden flex-wrap items-center justify-between gap-x-4 gap-y-1.5 rounded-b-xl border-t border-border/60 bg-slate-50/70 px-3.5 py-2 text-xs text-muted-foreground md:flex md:px-5 dark:bg-zinc-900/50"
        >
            <!-- Sul telefono le voci vanno a capo: senza i puntini, che resterebbero da soli in fondo alla riga. -->
            <div class="flex flex-wrap items-center gap-x-3.5 gap-y-1 sm:gap-x-2.5">
                <span v-if="ultimoAccesso" data-ultimo-accesso class="inline-flex items-center gap-1.5">
                    <span>Ultimo accesso</span>
                    <strong class="font-medium text-foreground/90 tabular-nums">{{ ultimoAccesso }}</strong>
                </span>
                <span v-else data-ultimo-accesso>Mai entrato</span>
                <template v-if="utente.registrato_il">
                    <span aria-hidden="true" class="max-sm:hidden">·</span>
                    <span data-registrazione class="inline-flex items-center gap-1.5">
                        <span>Registrazione</span>
                        <strong class="font-medium text-foreground/90 tabular-nums">{{ giornoItaliano(utente.registrato_il) }}</strong>
                    </span>
                </template>
                <span aria-hidden="true" class="max-sm:hidden">·</span>
                <button
                    v-if="numeroPermessi > 0"
                    type="button"
                    data-azione="permessi-utente"
                    class="inline-flex cursor-pointer items-center gap-1.5 font-medium text-foreground/90 underline decoration-dotted underline-offset-2 tabular-nums hover:text-foreground"
                    @click="emit('permessi', utente)"
                >
                    <KeyRound class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                    <span>{{ numeroPermessi === 1 ? '1 permesso' : `${numeroPermessi} permessi` }}</span>
                </button>
                <span v-else data-azione="permessi-utente">Nessun permesso</span>
            </div>
            <div class="shrink-0" data-anagrafica-utente>
                <template v-if="utente.anagrafica">
                    <Link
                        v-if="puoVedereAnagrafica"
                        :href="route(generateRoute('anagrafiche.show'), { anagrafica: utente.anagrafica.id })"
                        class="inline-flex items-center gap-1.5 font-medium text-foreground/90 underline-offset-2 hover:text-foreground hover:underline"
                    >
                        <User class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                        <span>{{ utente.anagrafica.nome }}</span>
                    </Link>
                    <span v-else class="inline-flex items-center gap-1.5 font-medium text-foreground/90">
                        <User class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                        <span>{{ utente.anagrafica.nome }}</span>
                    </span>
                </template>
                <span v-else class="italic">Nessuna anagrafica</span>
            </div>
        </div>

        <!-- Cassetto mobile aperto -->
        <div v-if="cassettoMobileAperto" data-cassetto-mobile-contenuto class="md:hidden rounded-b-xl border-t border-border/60 bg-slate-50/70 px-3.5 py-3 text-xs text-muted-foreground dark:bg-zinc-900/50">
            <dl class="space-y-1.5">
                <div class="flex items-center justify-between gap-3" data-cassetto-voce="ultimo-accesso">
                    <dt class="shrink-0">Ultimo accesso</dt>
                    <dd class="min-w-0 text-right font-medium text-foreground/90 tabular-nums">{{ ultimoAccesso ?? 'Mai entrato' }}</dd>
                </div>
                <div v-if="utente.registrato_il" class="flex items-center justify-between gap-3" data-cassetto-voce="registrazione">
                    <dt class="shrink-0">Registrazione</dt>
                    <dd class="min-w-0 text-right font-medium text-foreground/90 tabular-nums">{{ giornoItaliano(utente.registrato_il) }}</dd>
                </div>
                <div class="flex items-center justify-between gap-3" data-cassetto-voce="permessi">
                    <dt class="shrink-0">Permessi</dt>
                    <dd class="min-w-0 text-right">
                        <button
                            v-if="numeroPermessi > 0"
                            type="button"
                            class="inline-flex cursor-pointer items-center gap-1.5 font-medium text-foreground/90 underline decoration-dotted underline-offset-2 tabular-nums hover:text-foreground"
                            @click="emit('permessi', utente)"
                        >
                            <KeyRound class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                            <span>{{ numeroPermessi === 1 ? '1 permesso' : `${numeroPermessi} permessi` }}</span>
                        </button>
                        <span v-else>Nessun permesso</span>
                    </dd>
                </div>
                <div class="flex items-center justify-between gap-3" data-cassetto-voce="anagrafica">
                    <dt class="shrink-0">Anagrafica</dt>
                    <dd class="min-w-0 text-right">
                        <template v-if="utente.anagrafica">
                            <Link
                                v-if="puoVedereAnagrafica"
                                :href="route(generateRoute('anagrafiche.show'), { anagrafica: utente.anagrafica.id })"
                                class="font-medium text-foreground/90 underline-offset-2 hover:text-foreground hover:underline"
                            >
                                {{ utente.anagrafica.nome }}
                            </Link>
                            <span v-else class="font-medium text-foreground/90">{{ utente.anagrafica.nome }}</span>
                        </template>
                        <span v-else class="italic">Nessuna</span>
                    </dd>
                </div>
            </dl>
        </div>
    </article>
</template>
