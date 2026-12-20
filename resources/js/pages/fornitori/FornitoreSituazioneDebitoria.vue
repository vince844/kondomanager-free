<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La scheda del fornitore, linguetta «Situazione debitoria» (decisione 947): i debiti pregressi in una tabella con il
 * totale, la finestra «Aggiungi un debito pregresso» e la conferma prima di togliere un debito. Che cosa sono e come si
 * leggono lo dice la Guida (`GuidaSchedaFornitore.vue`, variante `debiti`), compreso dove stanno le rate dei condòmini: si apre
 * dal pulsante «Guida» della testa, e la barra non ha più il suo «Come si legge» (decisione 1004).
 */
import { computed, ref } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { MoreHorizontal, Plus, Trash2 } from 'lucide-vue-next';
import BadgeElenco from '@/components/BadgeElenco.vue';
import Alert from '@/components/Alert.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import FinestraDebitoPregresso, { type CondominioDellaFinestra } from '@/components/fornitori/FinestraDebitoPregresso.vue';
import GuidaSchedaFornitore from '@/components/fornitori/GuidaSchedaFornitore.vue';
import TestaSchedaFornitore from '@/components/fornitori/TestaSchedaFornitore.vue';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { usePermission } from '@/composables/permissions';
import { useCurrencyFormatter } from '@/composables/useCurrencyFormatter';
import { Permission } from '@/enums/Permission';
import AppLayout from '@/layouts/AppLayout.vue';
import FornitoreLayout from '@/layouts/fornitori/FornitoreLayout.vue';
import type { Flash } from '@/types/flash';
import type { Fornitore, TestaFornitore } from '@/types/fornitori';

interface Debito {
    id: number;
    condominio: string;
    esercizio: string;
    descrizione: string;
    /** In centesimi, positivo: il server toglie il segno della passività. */
    importo: number;
    data_inserimento: string;
}

const props = defineProps<{
    fornitore: Fornitore;
    testa?: TestaFornitore;
    debiti: Debito[];
    /** Arrivano quando si apre la finestra (`Inertia::optional`). */
    condomini?: CondominioDellaFinestra[];
}>();

const { euro } = useCurrencyFormatter();
const { hasPermission } = usePermission();

// Registrare e togliere un debito pregresso sono scritture sul fornitore: le rotte chiedono «Modifica anagrafiche»
// (`FornitorePolicy::update`, Coda 402), e senza il permesso i comandi non compaiono.
const puoModificare = computed(() => hasPermission([Permission.EDIT_ANAGRAFICHE]));
const page = usePage<{ flash?: { message?: Flash } }>();
const flashMessage = computed(() => page.props.flash?.message);

const testa = computed(() => ({
    id: Number(props.testa?.id ?? props.fornitore.id),
    ragione_sociale: props.testa?.ragione_sociale ?? props.fornitore.ragione_sociale,
    stato: props.testa?.stato ?? props.fornitore.stato ?? 'attivo',
    categoria: props.testa?.categoria ?? null,
    partita_iva: props.testa?.partita_iva ?? props.fornitore.partita_iva ?? null,
    codice_fiscale: props.testa?.codice_fiscale ?? props.fornitore.codice_fiscale ?? null,
}));

const guidaAperta = ref(false);
const finestraAperta = ref(false);
const totale = computed(() => props.debiti.reduce((somma, d) => somma + d.importo, 0));
const quantiDebiti = computed(() => (props.debiti.length === 1 ? '1 debito' : `${props.debiti.length} debiti`));

function apriFinestra(): void {
    finestraAperta.value = true;
    // I condomini con l'esercizio aperto si chiedono una volta, alla prima apertura.
    if (props.condomini === undefined) {
        router.reload({ only: ['condomini'] });
    }
}

// ⚠️ Il debito scelto resta anche a finestra chiusa: «Togli il debito» della conferma chiude la finestra **prima** di
// chiamare `togli()` (è un `AlertDialogAction`), e svuotarlo alla chiusura faceva partire `togli()` a vuoto.
const daTogliere = ref<Debito | null>(null);
const conferma = ref(false);

function chiediDiTogliere(debito: Debito): void {
    daTogliere.value = debito;
    conferma.value = true;
}

function togli(): void {
    const debito = daTogliere.value;
    conferma.value = false;
    if (!debito) return;
    // ⚠️ La risorsa chiama il debito `saldo` (`routes/admin.php`): la rotta vuole il fornitore e il debito per nome.
    router.delete(route('admin.fornitori.situazione-debitoria.destroy', { fornitore: props.fornitore.id, saldo: debito.id }), {
        preserveScroll: true,
    });
}
</script>

<template>
    <Head :title="`${testa.ragione_sociale} — situazione debitoria`" />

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
                        <section class="flex flex-col gap-3 rounded-xl border border-border bg-card px-4 py-3 shadow-2xs sm:flex-row sm:items-center sm:justify-between sm:px-5">
                            <p class="text-[13px] leading-relaxed text-muted-foreground">
                                Debiti di prima dell’esercizio aperto: entrano nello stato patrimoniale di apertura del condominio. Una fattura di un anno passato si paga solo se il suo debito è scritto qui.
                            </p>
                            <button
                                v-if="puoModificare"
                                type="button"
                                data-azione="aggiungi-debito"
                                class="inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center gap-1.5 self-start rounded-lg bg-neutral-950 px-3 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 sm:self-auto dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
                                @click="apriFinestra"
                            >
                                <Plus class="size-3.5 shrink-0" aria-hidden="true" />
                                <span>Aggiungi debito</span>
                            </button>
                        </section>

                        <section data-card-debiti class="overflow-hidden rounded-xl border border-border bg-card shadow-2xs">
                            <div class="flex items-center justify-between gap-2 border-b border-border/70 px-4 py-3 sm:px-5">
                                <h2 class="text-sm font-semibold text-foreground">Debiti pregressi</h2>
                                <BadgeElenco
                                    v-if="debiti.length > 0"
                                    class="border-border bg-muted text-muted-foreground tabular-nums"
                                >
                                    {{ quantiDebiti }}
                                </BadgeElenco>
                            </div>

                            <div v-if="debiti.length > 0">
                                <!-- Le intestazioni: solo da tablet in su; sul telefono ogni debito è una card a righe. -->
                                <div
                                    class="hidden border-b border-border/70 bg-muted/30 px-5 py-2 text-xs font-semibold text-muted-foreground md:grid md:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)_minmax(0,2fr)_130px_36px] md:gap-3"
                                >
                                    <span>Condominio</span>
                                    <span>Esercizio</span>
                                    <span>Descrizione</span>
                                    <span class="text-right">Importo</span>
                                    <span class="sr-only">Azioni</span>
                                </div>

                                <ul class="divide-y divide-border/70">
                                    <li
                                        v-for="debito in debiti"
                                        :key="debito.id"
                                        data-riga-debito
                                        class="grid grid-cols-[minmax(0,1fr)_auto] gap-x-3 gap-y-1 px-4 py-3 sm:px-5 md:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)_minmax(0,2fr)_130px_36px] md:items-center"
                                    >
                                        <span class="flex min-w-0 items-center">
                                            <BadgeElenco tono="bianco" class="max-w-full min-w-0" :title="debito.condominio">
                                                <span class="truncate">{{ debito.condominio }}</span>
                                            </BadgeElenco>
                                        </span>
                                        <span class="col-start-1 text-xs text-muted-foreground md:col-start-auto md:text-sm md:text-foreground">{{ debito.esercizio }}</span>
                                        <span class="col-start-1 min-w-0 md:col-start-auto">
                                            <span class="block text-sm break-words text-foreground">{{ debito.descrizione }}</span>
                                            <span class="block text-xs text-muted-foreground">Scritto il {{ debito.data_inserimento }}</span>
                                        </span>
                                        <span
                                            class="col-start-2 row-start-1 text-right text-sm font-semibold text-foreground tabular-nums md:col-start-auto md:row-start-auto"
                                        >
                                            {{ euro(debito.importo) }}
                                        </span>
                                        <span class="col-start-2 row-start-2 flex justify-end md:col-start-auto md:row-start-auto">
                                            <DropdownMenu v-if="puoModificare">
                                                <DropdownMenuTrigger as-child>
                                                    <button
                                                        type="button"
                                                        data-menu-debito
                                                        :aria-label="`Azioni sul debito ${debito.descrizione}`"
                                                        class="inline-flex size-[30px] cursor-pointer items-center justify-center rounded-lg text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                                                    >
                                                        <MoreHorizontal class="size-4" aria-hidden="true" />
                                                    </button>
                                                </DropdownMenuTrigger>
                                                <DropdownMenuContent align="end" class="w-44">
                                                    <DropdownMenuItem
                                                        data-azione="togli-debito"
                                                        class="cursor-pointer text-red-600 focus:text-red-600 dark:text-red-400"
                                                        @select="chiediDiTogliere(debito)"
                                                    >
                                                        <Trash2 class="size-4" aria-hidden="true" />
                                                        <span>Togli il debito</span>
                                                    </DropdownMenuItem>
                                                </DropdownMenuContent>
                                            </DropdownMenu>
                                        </span>
                                    </li>
                                </ul>

                                <div class="flex items-center justify-between gap-3 border-t border-border/70 bg-muted/30 px-4 py-3 sm:px-5">
                                    <span class="text-[13px] font-semibold text-muted-foreground">Totale verso {{ testa.ragione_sociale }}</span>
                                    <span class="text-base font-semibold text-foreground tabular-nums" data-totale-debiti>{{ euro(totale) }}</span>
                                </div>
                            </div>

                            <div v-else class="px-4 py-8 text-center text-sm text-muted-foreground sm:px-5">
                                Nessun debito pregresso verso questo fornitore.
                            </div>
                        </section>
                    </div>
                </FornitoreLayout>
            </div>
        </div>

        <FinestraDebitoPregresso
            v-if="puoModificare"
            v-model:open="finestraAperta"
            :fornitore-id="fornitore.id"
            :ragione-sociale="testa.ragione_sociale"
            :condomini="condomini"
        />

        <ConfirmDialog
            v-model="conferma"
            title="Togliere questo debito?"
            :description="
                daTogliere
                    ? `«${daTogliere.descrizione}», ${euro(daTogliere.importo)} in ${daTogliere.condominio}: esce dallo stato patrimoniale di apertura. Se una fattura pregressa lo estingue, resta com’è.`
                    : ''
            "
            confirm-text="Togli il debito"
            variant="destructive"
            @confirm="togli"
        />

        <GuidaSchedaFornitore :open="guidaAperta" variante="debiti" @update:open="guidaAperta = $event" />
    </AppLayout>
</template>
