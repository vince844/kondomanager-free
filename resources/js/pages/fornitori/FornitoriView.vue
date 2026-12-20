<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La scheda del fornitore, linguetta «Dettagli» (decisione 947): il modello è la scheda della persona. A sinistra i
 * recapiti e i dati societari, a destra i pagamenti, la ritenuta d'acconto e le note interne. I tre riquadri colorati
 * di prima sono nella Guida.
 */
import { computed, ref } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';
import BadgeElenco from '@/components/BadgeElenco.vue';
import Alert from '@/components/Alert.vue';
import GuidaSchedaFornitore from '@/components/fornitori/GuidaSchedaFornitore.vue';
import TestaSchedaFornitore from '@/components/fornitori/TestaSchedaFornitore.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import FornitoreLayout from '@/layouts/fornitori/FornitoreLayout.vue';
import type { Flash } from '@/types/flash';
import type { Fornitore, TestaFornitore } from '@/types/fornitori';

/**
 * La ritenuta che le fatture applicano oggi, letta dal motore (`FornitoreResource::ritenutaApplicata`): null per un
 * fornitore non soggetto. Dove il server non la manda, la pagina la ricava dai campi della scheda (`ritenuta` qui sotto).
 */
interface RitenutaApplicata {
    regime: string;
    aliquota: number | null;
    base: number | null;
    codice_tributo: string | null;
    mancante: string | null;
    esclusa: string | null;
}

const props = defineProps<{
    fornitore: Fornitore & { ritenuta_applicata?: RitenutaApplicata | null };
    testa?: TestaFornitore;
    /** Il nome del regime della ritenuta, dove il server non manda `ritenuta_applicata`. */
    regimeRitenuta?: string | null;
}>();

const page = usePage<{ flash?: { message?: Flash } }>();
const flashMessage = computed(() => page.props.flash?.message);
const guidaAperta = ref(false);

const testa = computed(() => ({
    id: Number(props.testa?.id ?? props.fornitore.id),
    ragione_sociale: props.testa?.ragione_sociale ?? props.fornitore.ragione_sociale,
    stato: props.testa?.stato ?? props.fornitore.stato ?? 'attivo',
    categoria: props.testa?.categoria ?? props.fornitore.categoria?.name ?? null,
    partita_iva: props.testa?.partita_iva ?? props.fornitore.partita_iva ?? null,
    codice_fiscale: props.testa?.codice_fiscale ?? props.fornitore.codice_fiscale ?? null,
}));

const RIGA = 'grid grid-cols-1 gap-0.5 px-4 py-3 sm:grid-cols-[185px_minmax(0,1fr)] sm:gap-3 sm:px-5';
const RIGA_DESTRA = 'grid grid-cols-1 gap-0.5 px-4 py-2.5 sm:grid-cols-[95px_minmax(0,1fr)] sm:gap-2.5';

/** «via Roma, 11, 95100 Catania (CT)»: i pezzi che ci sono, nell'ordine di una busta. */
const indirizzo = computed(() => {
    const f = props.fornitore;
    const localita = [f.cap, f.comune].filter(Boolean).join(' ') + (f.provincia ? ` (${f.provincia})` : '');
    const pezzi = [f.indirizzo, localita.trim()].filter((p) => p && p.length > 0);
    return pezzi.length > 0 ? pezzi.join(', ') : null;
});

const senzaRecapiti = computed(
    () =>
        !indirizzo.value &&
        !props.fornitore.telefono &&
        !props.fornitore.cellulare &&
        !props.fornitore.email &&
        !props.fornitore.pec &&
        !props.fornitore.sito_web,
);

const sitoWeb = computed(() => {
    const sito = props.fornitore.sito_web;
    if (!sito) return null;
    return /^https?:\/\//i.test(sito) ? sito : `https://${sito}`;
});

const cameraDiCommercio = computed(() => {
    const numero = props.fornitore.iscrizione_cciaa;
    const dal = props.fornitore.data_iscrizione_cciaa;
    if (!numero && !dal) return null;
    if (numero && dal) return `${numero} · iscritta dal ${dal}`;
    return numero ?? `iscritta dal ${dal}`;
});

/** Il capitale arriva già scritto dal server («€ 12.340,00»); zero vuol dire che nessuno l'ha scritto. */
const capitaleSociale = computed(() => {
    const c = props.fornitore.capitale_sociale;
    return c && c !== '€ 0,00' ? c : null;
});

/** L'IBAN a gruppi di quattro, come sul modulo di un bonifico. */
const iban = computed(() => {
    const grezzo = props.fornitore.iban_principale;
    if (!grezzo) return null;
    return grezzo.replace(/\s+/g, '').replace(/(.{4})/g, '$1 ').trim();
});

const MODALITA: Record<string, string> = {
    bonifico: 'Bonifico bancario',
    mav: 'MAV',
    'ri.ba': 'Ri.Ba.',
    contanti: 'Contanti',
};
const modalita = computed(() => {
    const m = props.fornitore.modalita_pagamento_default ?? 'bonifico';
    return MODALITA[m] ?? m;
});
const scadenza = computed(() => {
    const giorni = Number(props.fornitore.giorni_scadenza ?? 0);
    if (!giorni) return 'Alla data della fattura';
    return giorni === 1 ? '1 giorno' : `${giorni} giorni`;
});

const numeroOppureNull = (v: unknown): number | null => {
    if (v === null || v === undefined || v === '') return null;
    const n = Number(String(v).replace(',', '.'));
    return Number.isFinite(n) ? n : null;
};

/**
 * La ritenuta: quella del server se c'è (`ritenuta_applicata`), altrimenti dai campi della scheda. Un fornitore non
 * soggetto non ha cifre da mostrare.
 */
const ritenuta = computed<RitenutaApplicata | null>(() => {
    const f = props.fornitore;
    if (f.ritenuta_applicata !== undefined) return f.ritenuta_applicata;
    if (!f.soggetto_ritenuta) return null;

    const aliquota = numeroOppureNull(f.perc_ritenuta);
    return {
        regime: props.regimeRitenuta ?? 'Percentuale scritta sulla scheda',
        aliquota,
        base: numeroOppureNull(f.perc_imponibile_ritenuta) ?? 100,
        codice_tributo: f.codice_tributo || null,
        mancante: aliquota === null ? 'Aliquota mancante' : null,
        esclusa: f.regime_forfetario ? 'Regime forfetario' : null,
    };
});
// Le cifre con la virgola, senza gli zeri in fondo: 20, 11,5, 4,6.
const percentuale = (v: number | null) => (v === null ? '—' : `${String(Number(v.toFixed(2))).replace('.', ',')}%`);
</script>

<template>
    <Head :title="`${testa.ragione_sociale} — fornitore`" />

    <AppLayout sfondo="grigio">
        <div class="min-h-full">
            <div class="mx-auto w-full max-w-7xl space-y-4 px-4 pt-4 pb-16 sm:px-6 md:space-y-5 md:py-6">
                <TestaSchedaFornitore :testa="testa" :storia="{ tipo: 'fornitore', id: testa.id }" @apri-guida="guidaAperta = true">
                    <template v-if="flashMessage" #avviso>
                        <div>
                            <Alert :message="flashMessage.message" :type="flashMessage.type" />
                        </div>
                    </template>
                </TestaSchedaFornitore>

                <FornitoreLayout>
                    <div class="grid grid-cols-1 items-start gap-4 lg:grid-cols-[minmax(0,2fr)_minmax(0,340px)] lg:gap-5">
                        <!-- COLONNA SINISTRA -->
                        <div class="min-w-0 space-y-4">
                            <section data-card-recapiti class="overflow-hidden rounded-xl border border-border bg-card shadow-2xs">
                                <div class="border-b border-border/70 px-4 py-3 sm:px-5">
                                    <h2 class="text-sm font-semibold text-foreground">Recapiti e contatti</h2>
                                </div>

                                <div v-if="!senzaRecapiti" class="divide-y divide-border/70">
                                    <div v-if="indirizzo" :class="RIGA">
                                        <span class="text-xs font-medium text-muted-foreground sm:pt-0.5">Indirizzo</span>
                                        <span class="min-w-0 text-sm font-medium break-words text-foreground">{{ indirizzo }}</span>
                                    </div>
                                    <div v-if="fornitore.telefono" :class="RIGA">
                                        <span class="text-xs font-medium text-muted-foreground sm:pt-0.5">Telefono fisso</span>
                                        <span class="min-w-0 text-sm font-medium text-foreground tabular-nums">{{ fornitore.telefono }}</span>
                                    </div>
                                    <div v-if="fornitore.cellulare" :class="RIGA">
                                        <span class="text-xs font-medium text-muted-foreground sm:pt-0.5">Cellulare</span>
                                        <span class="min-w-0 text-sm font-medium text-foreground tabular-nums">{{ fornitore.cellulare }}</span>
                                    </div>
                                    <div v-if="fornitore.email" :class="RIGA">
                                        <span class="text-xs font-medium text-muted-foreground sm:pt-0.5">Email</span>
                                        <a
                                            :href="`mailto:${fornitore.email}`"
                                            class="min-w-0 text-sm font-medium break-words text-foreground hover:underline hover:underline-offset-2"
                                        >
                                            {{ fornitore.email }}
                                        </a>
                                    </div>
                                    <div v-if="fornitore.pec" :class="RIGA">
                                        <span class="text-xs font-medium text-muted-foreground sm:pt-0.5">PEC</span>
                                        <span class="min-w-0 text-sm font-medium break-words text-foreground">{{ fornitore.pec }}</span>
                                    </div>
                                    <div v-if="sitoWeb" :class="RIGA">
                                        <span class="text-xs font-medium text-muted-foreground sm:pt-0.5">Sito web</span>
                                        <a
                                            :href="sitoWeb"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="min-w-0 text-sm font-medium break-words text-foreground hover:underline hover:underline-offset-2"
                                        >
                                            {{ fornitore.sito_web }}
                                        </a>
                                    </div>
                                </div>
                                <div v-else class="px-4 py-4 text-sm text-muted-foreground sm:px-5">Nessun recapito registrato.</div>
                            </section>

                            <section data-card-societari class="overflow-hidden rounded-xl border border-border bg-card shadow-2xs">
                                <div class="border-b border-border/70 px-4 py-3 sm:px-5">
                                    <h2 class="text-sm font-semibold text-foreground">Dati societari e iscrizioni</h2>
                                </div>

                                <div class="divide-y divide-border/70">
                                    <div :class="RIGA">
                                        <span class="text-xs font-medium text-muted-foreground sm:pt-0.5">Codice ATECO</span>
                                        <span class="min-w-0 text-sm font-medium text-foreground tabular-nums">{{ fornitore.codice_ateco || '—' }}</span>
                                    </div>
                                    <div :class="RIGA">
                                        <span class="text-xs font-medium text-muted-foreground sm:pt-0.5">Camera di commercio</span>
                                        <span class="min-w-0 text-sm font-medium break-words text-foreground tabular-nums">{{ cameraDiCommercio ?? '—' }}</span>
                                    </div>
                                    <div :class="RIGA">
                                        <span class="text-xs font-medium text-muted-foreground sm:pt-0.5">Albo o ordine</span>
                                        <span class="min-w-0 text-sm font-medium break-words text-foreground">{{ fornitore.numero_iscrizione_ordine || '—' }}</span>
                                    </div>
                                    <div :class="RIGA">
                                        <span class="text-xs font-medium text-muted-foreground sm:pt-0.5">Capitale sociale</span>
                                        <span class="min-w-0 text-sm font-medium text-foreground tabular-nums">{{ capitaleSociale ?? '—' }}</span>
                                    </div>
                                    <div :class="RIGA">
                                        <span class="text-xs font-medium text-muted-foreground sm:pt-0.5">Certificazione ISO</span>
                                        <span>
                                            <BadgeElenco
                                                v-if="fornitore.certificazione_iso"
                                                class="border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-800/60 dark:bg-emerald-950/40 dark:text-emerald-300"
                                            >
                                                Sì
                                            </BadgeElenco>
                                            <BadgeElenco
                                                v-else
                                                class="border-border bg-muted text-muted-foreground"
                                            >
                                                No
                                            </BadgeElenco>
                                        </span>
                                    </div>
                                </div>
                            </section>
                        </div>

                        <!-- COLONNA DESTRA -->
                        <div class="min-w-0 space-y-4">
                            <section data-card-pagamenti class="overflow-hidden rounded-xl border border-border bg-card shadow-2xs">
                                <div class="border-b border-border/70 px-4 py-3">
                                    <h2 class="text-sm font-semibold text-foreground">Pagamenti</h2>
                                </div>
                                <div class="divide-y divide-border/70">
                                    <div :class="RIGA_DESTRA">
                                        <span class="text-xs font-medium text-muted-foreground">IBAN</span>
                                        <span v-if="iban" class="min-w-0 text-sm font-medium break-all text-foreground tabular-nums">{{ iban }}</span>
                                        <span v-else class="text-sm text-muted-foreground">Non registrato</span>
                                    </div>
                                    <div :class="RIGA_DESTRA">
                                        <span class="text-xs font-medium text-muted-foreground">Modalità</span>
                                        <span class="min-w-0 text-sm font-medium text-foreground">{{ modalita }}</span>
                                    </div>
                                    <div :class="RIGA_DESTRA">
                                        <span class="text-xs font-medium text-muted-foreground">Scadenza</span>
                                        <span class="min-w-0 text-sm font-medium text-foreground tabular-nums">{{ scadenza }}</span>
                                    </div>
                                </div>
                            </section>

                            <section data-card-ritenuta class="overflow-hidden rounded-xl border border-border bg-card shadow-2xs">
                                <div class="flex items-center justify-between gap-2 border-b border-border/70 px-4 py-3">
                                    <h2 class="text-sm font-semibold text-foreground">Ritenuta d'acconto</h2>
                                    <BadgeElenco
                                        v-if="ritenuta"
                                        tono="ambra"
                                    >
                                        Soggetto
                                    </BadgeElenco>
                                    <BadgeElenco
                                        v-else
                                        class="border-border bg-muted text-muted-foreground"
                                    >
                                        Non soggetto
                                    </BadgeElenco>
                                </div>

                                <div v-if="ritenuta" class="divide-y divide-border/70">
                                    <div :class="RIGA_DESTRA">
                                        <span class="text-xs font-medium text-muted-foreground">Regime</span>
                                        <span class="min-w-0 text-sm font-medium text-foreground" data-test="regime-ritenuta">{{ ritenuta.regime }}</span>
                                    </div>
                                    <div v-if="ritenuta.esclusa" :class="RIGA_DESTRA">
                                        <span class="text-xs font-medium text-muted-foreground">Ritenuta</span>
                                        <span class="min-w-0 text-sm font-medium text-foreground" data-test="ritenuta-esclusa">Esclusa: {{ ritenuta.esclusa }}</span>
                                    </div>
                                    <template v-else>
                                        <div :class="RIGA_DESTRA">
                                            <span class="text-xs font-medium text-muted-foreground">Aliquota</span>
                                            <span class="min-w-0 text-sm font-medium text-foreground tabular-nums" data-test="aliquota-ritenuta">{{
                                                ritenuta.mancante ?? percentuale(ritenuta.aliquota)
                                            }}</span>
                                        </div>
                                        <div :class="RIGA_DESTRA">
                                            <span class="text-xs font-medium text-muted-foreground">Base</span>
                                            <span class="min-w-0 text-sm font-medium text-foreground tabular-nums" data-test="base-ritenuta">{{
                                                percentuale(ritenuta.base)
                                            }}</span>
                                        </div>
                                        <div :class="RIGA_DESTRA">
                                            <span class="text-xs font-medium text-muted-foreground">Tributo</span>
                                            <span class="min-w-0 text-sm font-medium text-foreground tabular-nums" data-test="tributo-ritenuta">{{
                                                ritenuta.codice_tributo ?? 'Non indicato'
                                            }}</span>
                                        </div>
                                    </template>
                                </div>
                                <div v-else class="px-4 py-4 text-sm text-muted-foreground">Le sue fatture non hanno la ritenuta d'acconto.</div>
                            </section>

                            <section data-card-note class="overflow-hidden rounded-xl border border-border bg-card shadow-2xs">
                                <div class="border-b border-border/70 px-4 py-3">
                                    <h2 class="text-sm font-semibold text-foreground">Note interne</h2>
                                </div>
                                <p v-if="fornitore.note" class="px-4 py-3 text-sm leading-relaxed whitespace-pre-wrap text-foreground">{{ fornitore.note }}</p>
                                <p v-else class="px-4 py-4 text-sm text-muted-foreground">Nessuna nota.</p>
                            </section>
                        </div>
                    </div>
                </FornitoreLayout>
            </div>
        </div>

        <GuidaSchedaFornitore :open="guidaAperta" variante="dettagli" @update:open="guidaAperta = $event" />
    </AppLayout>
</template>
