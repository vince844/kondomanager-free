<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La scheda del fornitore, linguetta «Referenti» (decisione 947): le persone che lavorano per il fornitore, una card
 * ciascuna con il ruolo, i recapiti e se hanno un accesso. «Aggiungi referente» apre una finestra (decisione 947 (2)), e
 * l'indirizzo vecchio della pagina di aggiunta apre questa stessa pagina con la finestra già aperta (`apriAggiunta`).
 */
import { computed, onMounted, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { MoreHorizontal, Search, SquareArrowOutUpRight, UserMinus, UserPlus, X } from 'lucide-vue-next';
import BadgeElenco from '@/components/BadgeElenco.vue';
import Alert from '@/components/Alert.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import FinestraReferenteFornitore, { type PersonaDellaFinestra, type RuoloDellaFinestra } from '@/components/fornitori/FinestraReferenteFornitore.vue';
import GuidaSchedaFornitore from '@/components/fornitori/GuidaSchedaFornitore.vue';
import TestaSchedaFornitore from '@/components/fornitori/TestaSchedaFornitore.vue';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { usePermission } from '@/composables/permissions';
import { Permission } from '@/enums/Permission';
import AppLayout from '@/layouts/AppLayout.vue';
import FornitoreLayout from '@/layouts/fornitori/FornitoreLayout.vue';
import type { Flash } from '@/types/flash';
import type { TestaFornitore } from '@/types/fornitori';

interface Referente {
    id: number;
    nome: string;
    ruolo: string | null;
    email: string | null;
    telefono: string | null;
    cellulare: string | null;
    ha_accesso: boolean;
}

const props = withDefaults(
    defineProps<{
        fornitore: { id: number; ragione_sociale: string };
        testa?: TestaFornitore;
        referenti: Referente[];
        ruoli: RuoloDellaFinestra[];
        /** Arrivano quando si apre la finestra (`Inertia::optional`). */
        anagrafiche?: PersonaDellaFinestra[];
        apriAggiunta?: boolean;
    }>(),
    { apriAggiunta: false },
);

const { generatePath, generateRoute, hasPermission } = usePermission();

// Aggiungere e togliere un referente modificano il fornitore: le rotte chiedono «Modifica anagrafiche»
// (`FornitorePolicy::update`, Coda 402), e senza il permesso i comandi non compaiono.
const puoModificare = computed(() => hasPermission([Permission.EDIT_ANAGRAFICHE]));
const page = usePage<{ flash?: { message?: Flash } }>();
const flashMessage = computed(() => page.props.flash?.message);

const testa = computed(() => ({
    id: Number(props.testa?.id ?? props.fornitore.id),
    ragione_sociale: props.testa?.ragione_sociale ?? props.fornitore.ragione_sociale,
    stato: props.testa?.stato ?? 'attivo',
    categoria: props.testa?.categoria ?? null,
    partita_iva: props.testa?.partita_iva ?? null,
    codice_fiscale: props.testa?.codice_fiscale ?? null,
}));

const guidaAperta = ref(false);
const finestraAperta = ref(false);
const cerca = ref('');

const visibili = computed(() => {
    const testo = cerca.value.trim().toLowerCase();
    if (!testo) return props.referenti;
    return props.referenti.filter((r) =>
        [r.nome, r.ruolo, r.email, r.telefono, r.cellulare].some((campo) => campo && campo.toLowerCase().includes(testo)),
    );
});
// Il numero segue la ricerca, come nelle categorie.
const quanti = computed(() => (visibili.value.length === 1 ? '1 referente' : `${visibili.value.length} referenti`));

function iniziali(nome: string): string {
    const parole = nome.trim().split(/\s+/).filter(Boolean);
    return ((parole[0]?.[0] ?? '') + (parole.length > 1 ? parole[parole.length - 1][0] : '')).toUpperCase();
}

function recapiti(r: Referente): string[] {
    return [r.email, r.cellulare, r.telefono].filter((v): v is string => Boolean(v));
}

function apriFinestra(): void {
    finestraAperta.value = true;
    // Le persone della rubrica si chiedono quando servono, una volta.
    if (props.anagrafiche === undefined) {
        router.reload({ only: ['anagrafiche'] });
    }
}

onMounted(() => {
    if (props.apriAggiunta && puoModificare.value) finestraAperta.value = true;
});

// ⚠️ Il referente scelto resta anche a finestra chiusa: «Togli dai referenti» della conferma chiude la finestra **prima**
// di chiamare `togli()` (è un `AlertDialogAction`), e svuotarlo alla chiusura faceva partire `togli()` a vuoto.
const daTogliere = ref<Referente | null>(null);
const conferma = ref(false);

function chiediDiTogliere(referente: Referente): void {
    daTogliere.value = referente;
    conferma.value = true;
}

function togli(): void {
    const referente = daTogliere.value;
    conferma.value = false;
    if (!referente) return;
    router.delete(route(generateRoute('fornitori.anagrafiche.destroy'), { fornitore: props.fornitore.id, anagrafica: referente.id }), {
        preserveScroll: true,
    });
}
</script>

<template>
    <Head :title="`${testa.ragione_sociale} — referenti`" />

    <AppLayout sfondo="grigio">
        <div class="min-h-full">
            <div class="mx-auto w-full max-w-7xl space-y-4 px-4 pt-4 pb-16 sm:px-6 md:space-y-5 md:py-6">
                <TestaSchedaFornitore :testa="testa" @apri-guida="guidaAperta = true">
                    <template v-if="flashMessage" #avviso>
                        <div>
                            <Alert :message="flashMessage.message" :type="flashMessage.type" />
                        </div>
                    </template>
                </TestaSchedaFornitore>

                <FornitoreLayout>
                    <div class="space-y-4">
                        <!-- Barra ricerca, conteggio e pulsante, come quella dei documenti (decisione 1004) -->
                        <div data-barra-referenti class="rounded-xl border border-border bg-card px-3.5 py-2.5 shadow-2xs">
                            <div class="flex flex-col gap-2.5 sm:flex-row sm:items-center sm:justify-between">
                                <div class="relative w-full sm:max-w-[300px] sm:flex-1">
                                    <Search class="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
                                    <input
                                        v-model="cerca"
                                        type="text"
                                        autocomplete="off"
                                        data-campo="cerca-referente"
                                        placeholder="Cerca referente…"
                                        aria-label="Cerca referente"
                                        class="h-8 w-full rounded-md border border-border bg-card pr-8 pl-8 text-[13px] text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
                                    />
                                    <button
                                        v-if="cerca"
                                        type="button"
                                        data-azione="azzera-ricerca"
                                        title="Azzera ricerca"
                                        aria-label="Azzera ricerca"
                                        class="absolute top-1/2 right-1.5 inline-flex size-5 -translate-y-1/2 cursor-pointer items-center justify-center rounded text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                                        @click="cerca = ''"
                                    >
                                        <X class="size-3.5" aria-hidden="true" />
                                    </button>
                                </div>

                                <div class="flex min-h-[30px] items-center justify-between gap-3 sm:justify-end">
                                    <span data-conteggio-referenti class="text-xs font-medium whitespace-nowrap text-muted-foreground tabular-nums">{{ quanti }}</span>
                                    <button
                                        v-if="puoModificare"
                                        type="button"
                                        data-azione="aggiungi-referente"
                                        class="inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-3 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
                                        @click="apriFinestra"
                                    >
                                        <UserPlus class="size-3.5 shrink-0" aria-hidden="true" />
                                        <span>Aggiungi referente</span>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <ul v-if="visibili.length > 0" class="grid grid-cols-1 gap-3 md:grid-cols-2">
                            <li
                                v-for="referente in visibili"
                                :key="referente.id"
                                data-card-referente
                                class="flex min-w-0 items-start gap-3 rounded-xl border border-border bg-card p-4 shadow-2xs"
                            >
                                <span
                                    data-iniziali-referente
                                    class="inline-flex size-9 shrink-0 items-center justify-center rounded-lg border border-border bg-background text-xs font-bold tracking-tight text-foreground"
                                    aria-hidden="true"
                                >
                                    {{ iniziali(referente.nome) }}
                                </span>

                                <div class="min-w-0 flex-1 space-y-1.5">
                                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                        <Link
                                            :href="generatePath('anagrafiche/:anagrafica', { anagrafica: referente.id })"
                                            prefetch
                                            class="min-w-0 text-sm font-semibold break-words text-foreground hover:underline hover:underline-offset-2"
                                        >
                                            {{ referente.nome }}
                                        </Link>
                                        <BadgeElenco
                                            v-if="referente.ruolo"
                                            class="border-border bg-muted text-muted-foreground"
                                        >
                                            {{ referente.ruolo }}
                                        </BadgeElenco>
                                    </div>

                                    <p v-if="recapiti(referente).length > 0" class="flex flex-wrap gap-x-2 gap-y-0.5 text-xs text-muted-foreground">
                                        <template v-for="(recapito, i) in recapiti(referente)" :key="recapito">
                                            <span v-if="i > 0" aria-hidden="true">·</span>
                                            <span class="break-all tabular-nums">{{ recapito }}</span>
                                        </template>
                                    </p>
                                    <p v-else class="text-xs text-muted-foreground">Nessun recapito nella rubrica.</p>

                                    <BadgeElenco
                                        v-if="referente.ha_accesso"
                                        class="border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-800/60 dark:bg-emerald-950/40 dark:text-emerald-300"
                                    >
                                        <span class="size-1.5 rounded-full bg-emerald-500" aria-hidden="true" />
                                        <span>Ha un accesso</span>
                                    </BadgeElenco>
                                    <BadgeElenco
                                        v-else
                                        class="border-border bg-muted text-muted-foreground"
                                    >
                                        <span class="size-1.5 rounded-full bg-muted-foreground" aria-hidden="true" />
                                        <span>Nessun accesso</span>
                                    </BadgeElenco>
                                </div>

                                <DropdownMenu>
                                    <DropdownMenuTrigger as-child>
                                        <button
                                            type="button"
                                            data-menu-referente
                                            :aria-label="`Azioni su ${referente.nome}`"
                                            class="inline-flex size-[30px] shrink-0 cursor-pointer items-center justify-center rounded-lg text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                                        >
                                            <MoreHorizontal class="size-4" aria-hidden="true" />
                                        </button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end" class="w-64">
                                        <DropdownMenuItem as-child class="cursor-pointer">
                                            <Link :href="generatePath('anagrafiche/:anagrafica', { anagrafica: referente.id })" data-azione="apri-persona">
                                                <SquareArrowOutUpRight class="size-4" aria-hidden="true" />
                                                <span>Apri la scheda della persona</span>
                                            </Link>
                                        </DropdownMenuItem>
                                        <DropdownMenuItem
                                            v-if="puoModificare"
                                            data-azione="togli-referente"
                                            class="cursor-pointer text-red-600 focus:text-red-600 dark:text-red-400"
                                            @select="chiediDiTogliere(referente)"
                                        >
                                            <UserMinus class="size-4" aria-hidden="true" />
                                            <span>Togli dai referenti</span>
                                        </DropdownMenuItem>
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            </li>
                        </ul>

                        <div
                            v-else-if="referenti.length > 0"
                            class="rounded-xl border border-border bg-card px-4 py-8 text-center text-sm text-muted-foreground shadow-2xs"
                        >
                            Nessun referente con «{{ cerca.trim() }}».
                        </div>
                        <div v-else class="rounded-xl border border-border bg-card px-4 py-8 text-center text-sm text-muted-foreground shadow-2xs">
                            Nessun referente per questo fornitore.
                        </div>
                    </div>
                </FornitoreLayout>
            </div>
        </div>

        <FinestraReferenteFornitore
            v-if="puoModificare"
            v-model:open="finestraAperta"
            :fornitore-id="fornitore.id"
            :ragione-sociale="testa.ragione_sociale"
            :anagrafiche="anagrafiche"
            :ruoli="ruoli"
        />

        <ConfirmDialog
            v-model="conferma"
            title="Togliere questo referente?"
            :description="daTogliere ? `${daTogliere.nome} non sarà più referente di ${testa.ragione_sociale}. La persona resta nella rubrica.` : ''"
            confirm-text="Togli dai referenti"
            variant="destructive"
            @confirm="togli"
        />

        <GuidaSchedaFornitore :open="guidaAperta" variante="referenti" @update:open="guidaAperta = $event" />
    </AppLayout>
</template>
