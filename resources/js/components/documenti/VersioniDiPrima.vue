<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * «Versioni di prima» nella pagina di modifica di un documento (1.12.0-beta.13, §9 del registro delle modifiche, decisioni 518 (4) e 559: l'archivio e le
 * schede della persona, del fornitore e dell'unità): i file
 * sostituiti, dal più recente, in sola lettura, con il giorno, chi l'ha sostituito, la grandezza, l'impronta e «Scarica». Le versioni arrivano con la pagina
 * (`versioni`, senza il percorso).
 *
 * **Eliminare** (Coda 921, decisioni 922 (1) e 933): l'amministratore, e solo lui come per l'oscuramento, toglie una versione («Elimina» sulla riga) o tutte
 * («Elimina tutte», quando sono più d'una), dopo una conferma che dice che non si torna indietro. La rotta è una sola per le quattro pagine
 * (`documenti.versioni.destroy` e `.destroy-tutte`): il server controlla di nuovo il ruolo e che la versione sia di quel documento.
 *
 * ⚠️ **L'esito si scrive qui dentro**, non nel messaggio in cima alla pagina: le pagine di modifica della persona, del fornitore e dell'unità non
 * mostrano i messaggi, e la richiesta ricarica solo `versioni` e `flash`, così il modulo intorno resta com'è anche con modifiche non salvate.
 */
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { Download, FileClock, Trash2 } from 'lucide-vue-next';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { usePermission } from '@/composables/permissions';
import { useConfermaEliminazione } from '@/composables/useConfermaEliminazione';
import {
    DESCRIZIONE_VERSIONI, TITOLO_VERSIONI, VUOTO_VERSIONI, grandezza, improntaBreve, rigaDellaVersione, type VersioneDiPrima,
} from '@/lib/documenti/versioniDiPrima';
import type { Flash } from '@/types/flash';

const props = withDefaults(defineProps<{
    versioni: VersioneDiPrima[];
    documentoId: number;
    /** La rotta dello scaricamento, senza il prefisso del ruolo: di serie quella dell'archivio; nelle schede della persona, del fornitore e dell'unità la loro. */
    rotta?: string;
    /** I parametri della rotta oltre al documento e alla versione: `{ anagrafica }`, `{ fornitore }`, `{ condominio, immobile }`. */
    parametri?: Record<string, number>;
    /** Aspetto della card: `classico` (di serie, per le altre pagine invariate) oppure `scheda` (card del tema dei nuovi moduli). */
    aspetto?: 'classico' | 'scheda';
}>(), { rotta: 'documenti.versioni.download', parametri: () => ({}), aspetto: 'classico' });

const { generateRoute, hasRole } = usePermission();

const indirizzo = (v: VersioneDiPrima) => route(generateRoute(props.rotta), { ...props.parametri, documento: props.documentoId, versione: v.id });

// ── Lo spazio, in testa ──────────────────────────────────────────────────────────────────────────────────────────
const spazio = computed(() => {
    const n = props.versioni.length;
    if (n === 0) return null;
    const totale = props.versioni.reduce((somma, v) => somma + (Number(v.grandezza) || 0), 0);
    return `${n === 1 ? '1 file' : `${n} file`} · ${grandezza(totale)}`;
});

// ── Eliminare: solo l'amministratore ─────────────────────────────────────────────────────────────────────────────
const puoEliminare = computed(() => hasRole(['amministratore']));

type DaEliminare = { tutte: false; versione: VersioneDiPrima } | { tutte: true };

const eliminazione = useConfermaEliminazione<DaEliminare>();
const esito = ref<Flash | null>(null);

function eliminaUna(versione: VersioneDiPrima): void {
    esito.value = null;
    eliminazione.chiedi({ tutte: false, versione });
}

function eliminaTutte(): void {
    esito.value = null;
    eliminazione.chiedi({ tutte: true });
}

const titoloConferma = computed(() =>
    eliminazione.daEliminare.value?.tutte ? 'Eliminare tutte le versioni di prima?' : 'Eliminare questa versione di prima?',
);

const testoConferma = computed(() => {
    const scelta = eliminazione.daEliminare.value;
    if (!scelta) return '';
    if (scelta.tutte) {
        const n = props.versioni.length;
        const totale = grandezza(props.versioni.reduce((somma, v) => somma + (Number(v.grandezza) || 0), 0));
        return `I ${n} file sostituiti (${totale}) spariscono dal disco e non si potranno più scaricare. Il file attuale resta. Non si può annullare.`;
    }
    const v = scelta.versione;
    return `Il file sostituito il ${v.sostituita_il} (${grandezza(v.grandezza)}) sparisce dal disco e non si potrà più scaricare. Il file attuale resta. Non si può annullare.`;
});

function conferma(): void {
    eliminazione.conferma((scelta) => {
        const indirizzo = scelta.tutte
            ? route(generateRoute('documenti.versioni.destroy-tutte'), { documento: props.documentoId })
            : route(generateRoute('documenti.versioni.destroy'), { documento: props.documentoId, versione: scelta.versione.id });

        router.delete(indirizzo, {
            preserveScroll: true,
            preserveState: true,
            only: ['versioni', 'flash'],
            onSuccess: (pagina) => {
                esito.value = (pagina.props as { flash?: { message?: Flash | null } }).flash?.message ?? null;
            },
            onFinish: () => eliminazione.conclusa(),
        });
    });
}
</script>

<template>
    <Card
        v-if="aspetto === 'classico'"
        class="border-dashed shadow-sm bg-slate-50/50 dark:bg-slate-900/20"
        data-testid="versioni-di-prima"
        data-aspetto="classico"
    >
        <CardHeader class="pb-3 border-b border-dashed mb-4">
            <div class="flex items-start justify-between gap-2">
                <CardTitle class="text-base font-semibold">{{ TITOLO_VERSIONI }}</CardTitle>
                <span v-if="spazio" data-spazio-versioni class="text-xs whitespace-nowrap text-muted-foreground tabular-nums">{{ spazio }}</span>
            </div>
            <CardDescription>{{ DESCRIZIONE_VERSIONI }}</CardDescription>
        </CardHeader>
        <CardContent>
            <p v-if="!versioni.length" class="text-sm text-muted-foreground" data-testid="versioni-vuoto">{{ VUOTO_VERSIONI }}</p>
            <ul v-else class="divide-y divide-border rounded-lg border bg-white dark:bg-slate-950">
                <li v-for="v in versioni" :key="v.id" class="flex flex-wrap items-center gap-3 p-3 sm:flex-nowrap" data-testid="versione">
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-accent/20">
                        <FileClock class="h-5 w-5 text-muted-foreground" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="truncate text-sm font-medium" :title="v.nome">{{ v.nome }}</div>
                        <div class="text-xs text-muted-foreground">{{ rigaDellaVersione(v) }}</div>
                        <div class="text-xs text-muted-foreground break-all" :title="v.impronta">Impronta {{ improntaBreve(v.impronta) }}</div>
                    </div>
                    <a
                        :href="indirizzo(v)"
                        class="inline-flex h-8 shrink-0 items-center justify-center gap-2 rounded-md border border-input bg-background px-3 text-xs font-semibold shadow-sm transition-colors hover:bg-accent hover:text-accent-foreground"
                    >
                        <Download class="h-4 w-4" />
                        Scarica
                    </a>
                    <button
                        v-if="puoEliminare"
                        type="button"
                        data-azione="elimina-versione"
                        class="inline-flex h-8 shrink-0 cursor-pointer items-center justify-center gap-2 rounded-md border border-input bg-background px-3 text-xs font-semibold text-destructive shadow-sm transition-colors hover:bg-destructive/10"
                        :aria-label="`Elimina la versione sostituita il ${v.sostituita_il}`"
                        @click="eliminaUna(v)"
                    >
                        <Trash2 class="h-4 w-4" aria-hidden="true" />
                        Elimina
                    </button>
                </li>
            </ul>
            <div v-if="puoEliminare && versioni.length > 1" class="mt-3 flex justify-end">
                <button
                    type="button"
                    data-azione="elimina-tutte-versioni"
                    class="inline-flex h-8 cursor-pointer items-center justify-center gap-2 rounded-md border border-input bg-background px-3 text-xs font-semibold text-destructive shadow-sm transition-colors hover:bg-destructive/10"
                    @click="eliminaTutte"
                >
                    <Trash2 class="h-4 w-4" aria-hidden="true" />
                    Elimina tutte
                </button>
            </div>
            <p
                v-if="esito"
                data-esito-versioni
                role="status"
                class="mt-3 text-xs leading-relaxed"
                :class="esito.type === 'success' ? 'text-emerald-700 dark:text-emerald-400' : esito.type === 'error' ? 'text-red-600 dark:text-red-500' : 'text-muted-foreground'"
            >
                {{ esito.message }}
            </p>
            <ConfirmDialog
                :model-value="eliminazione.confermaAperta.value"
                :title="titoloConferma"
                :description="testoConferma"
                confirm-text="Elimina"
                cancel-text="Annulla"
                variant="destructive"
                :loading="eliminazione.inCorso.value"
                @update:model-value="eliminazione.suCambioApertura"
                @confirm="conferma"
            />
        </CardContent>
    </Card>

    <section
        v-else
        class="rounded-xl border border-border bg-card shadow-2xs"
        data-testid="versioni-di-prima"
        data-aspetto="scheda"
    >
        <div class="border-b border-border/70 px-4 py-3 md:px-5">
            <div class="flex items-start justify-between gap-2">
                <h2 class="text-sm font-semibold text-foreground">{{ TITOLO_VERSIONI }}</h2>
                <span v-if="spazio" data-spazio-versioni class="text-xs whitespace-nowrap text-muted-foreground tabular-nums">{{ spazio }}</span>
            </div>
            <p class="mt-0.5 text-xs leading-relaxed text-muted-foreground">{{ DESCRIZIONE_VERSIONI }}</p>
        </div>
        <div class="p-4 md:p-5">
            <p v-if="!versioni.length" class="text-[13px] text-muted-foreground" data-testid="versioni-vuoto">{{ VUOTO_VERSIONI }}</p>
            <ul v-else class="divide-y divide-border/70 overflow-hidden rounded-lg border border-border bg-muted/35">
                <li v-for="v in versioni" :key="v.id" class="flex flex-col gap-2.5 p-3" data-testid="versione">
                    <div class="flex items-start gap-2.5">
                        <div
                            class="flex size-9 shrink-0 items-center justify-center rounded-lg border border-border bg-card text-foreground"
                            aria-hidden="true"
                        >
                            <FileClock class="size-4" />
                        </div>
                        <div class="min-w-0 flex-1 space-y-0.5">
                            <div class="break-words text-[13px] leading-snug font-semibold text-foreground" :title="v.nome">
                                {{ v.nome }}
                            </div>
                            <div class="text-xs leading-relaxed text-muted-foreground tabular-nums">
                                {{ rigaDellaVersione(v) }}
                            </div>
                            <div class="break-all text-xs text-muted-foreground tabular-nums" :title="v.impronta">
                                Impronta {{ improntaBreve(v.impronta) }}
                            </div>
                        </div>
                    </div>
                    <div class="grid gap-2" :class="puoEliminare ? 'grid-cols-2' : 'grid-cols-1'">
                        <a
                            :href="indirizzo(v)"
                            class="inline-flex h-8 w-full items-center justify-center gap-1.5 rounded-lg border border-border bg-card px-3 text-xs font-semibold whitespace-nowrap text-foreground shadow-2xs transition-colors hover:bg-muted/70"
                        >
                            <Download class="size-3.5 shrink-0" aria-hidden="true" />
                            <span>Scarica</span>
                        </a>
                        <button
                            v-if="puoEliminare"
                            type="button"
                            data-azione="elimina-versione"
                            class="inline-flex h-8 w-full cursor-pointer items-center justify-center gap-1.5 rounded-lg border border-border bg-card px-3 text-xs font-semibold whitespace-nowrap text-destructive shadow-2xs transition-colors hover:bg-destructive/10"
                            :aria-label="`Elimina la versione sostituita il ${v.sostituita_il}`"
                            @click="eliminaUna(v)"
                        >
                            <Trash2 class="size-3.5 shrink-0" aria-hidden="true" />
                            <span>Elimina</span>
                        </button>
                    </div>
                </li>
            </ul>
            <button
                v-if="puoEliminare && versioni.length > 1"
                type="button"
                data-azione="elimina-tutte-versioni"
                class="mt-3 inline-flex h-8 w-full cursor-pointer items-center justify-center gap-1.5 rounded-lg border border-border bg-card px-3 text-xs font-semibold whitespace-nowrap text-destructive shadow-2xs transition-colors hover:bg-destructive/10"
                @click="eliminaTutte"
            >
                <Trash2 class="size-3.5 shrink-0" aria-hidden="true" />
                <span>Elimina tutte</span>
            </button>
            <p
                v-if="esito"
                data-esito-versioni
                role="status"
                class="mt-3 text-xs leading-relaxed"
                :class="esito.type === 'success' ? 'text-emerald-700 dark:text-emerald-400' : esito.type === 'error' ? 'text-red-600 dark:text-red-500' : 'text-muted-foreground'"
            >
                {{ esito.message }}
            </p>
            <ConfirmDialog
                :model-value="eliminazione.confermaAperta.value"
                :title="titoloConferma"
                :description="testoConferma"
                confirm-text="Elimina"
                cancel-text="Annulla"
                variant="destructive"
                :loading="eliminazione.inCorso.value"
                @update:model-value="eliminazione.suCambioApertura"
                @confirm="conferma"
            />
        </div>
    </section>
</template>
