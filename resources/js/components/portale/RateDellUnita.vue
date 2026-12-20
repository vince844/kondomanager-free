<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { trans, transChoice } from 'laravel-vue-i18n';
import { ChevronDown } from 'lucide-vue-next';
import ImportoEuro from '@/components/portale/ImportoEuro.vue';
import { Badge } from '@/components/ui/badge';
import { useCurrencyFormatter } from '@/composables/useCurrencyFormatter';
import { type TonoDellaCasa, classiDelBadge } from '@/lib/portale/casa';
import {
    type RataConQuote,
    chiaveDellAzione,
    chiaveDellaSegnalazione,
    chiaveDelloStato,
    classiDelTono,
    giornoInItaliano,
    tonoDelloStato,
} from '@/lib/portale/posizione';
import type { DifferenzaDelVersato, RataDellaPersona, UnitaDellaPersona } from '@/types/portale';

defineOptions({
    name: 'RateDellUnita',
});

interface Props {
    unita: UnitaDellaPersona & { rate: RataConQuote[] };
    accorpata?: boolean;
    /** L'unica scheda delle rate della pagina: si chiama «Tutte le rate», come quella accorpata. */
    sola?: boolean;
    /** La riga sotto «Totale» (scelta D9): il versato dell'anno non è il versato sulle rate. */
    differenza?: DifferenzaDelVersato | null;
    /** L'anno della gestione, per la riga sotto «Totale». */
    anno?: string;
}

const props = defineProps<Props>();

const emit = defineEmits<{
    promemoria: [id: number];
}>();

const { euro } = useCurrencyFormatter();

function rateDellaGestione(chiave: string): RataConQuote[] {
    return props.unita.rate.filter((rata) => rata.gestione_chiave === chiave);
}

// Un piano per riga, chiuso (tappa 14, scelta D7): si apre da solo quello che ha una rata scaduta.
const aperti = ref<Set<string>>(
    new Set(props.unita.gestioni.filter((g) => rateDellaGestione(g.chiave).some((rata) => rata.stato === 'scaduta')).map((g) => g.chiave)),
);
const qualcunoAperto = computed(() => aperti.value.size > 0);

function aperto(chiave: string): boolean {
    return aperti.value.has(chiave);
}

function apriOChiudi(chiave: string): void {
    const nuovi = new Set(aperti.value);
    if (nuovi.has(chiave)) {
        nuovi.delete(chiave);
    } else {
        nuovi.add(chiave);
    }
    aperti.value = nuovi;
}

const titolo = computed(() =>
    props.accorpata || props.sola ? trans('portale.rate.tutte_titolo') : trans('portale.rate.titolo_unita', { unita: props.unita.nome }),
);
const descrizione = computed(() => trans(props.accorpata || props.sola ? 'portale.rate.tutte_descrizione' : 'portale.rate.descrizione'));

const fraseDellaDifferenza = computed(() => {
    const d = props.differenza;
    if (!d || d.differenza <= 0) {
        return null;
    }
    const valori = { importo: euro(d.differenza), anno: props.anno ?? '' };
    if (d.rate_non_emesse > 0) {
        return transChoice('portale.rate.differenza_non_emesse', d.rate_non_emesse, valori);
    }

    return trans(d.verso === 'anno' ? 'portale.rate.differenza_anno' : 'portale.rate.differenza_rate', valori);
});

function tonoDelBadgeRata(rata: RataDellaPersona): TonoDellaCasa | 'critico' {
    if (rata.segnalazione === 'in_verifica') {
        return 'informazione';
    }
    if (rata.segnalazione === 'rifiutata') {
        return 'avviso';
    }

    return tonoDelloStato(rata.stato);
}

function testoDelBadgeRata(rata: RataDellaPersona): string {
    if (rata.segnalazione) {
        return trans(chiaveDellaSegnalazione(rata.segnalazione));
    }

    return trans(chiaveDelloStato(rata.stato));
}

function testoSegnalazioneInVerifica(rata: RataDellaPersona): string {
    const data = rata.promemoria?.meta?.reported_at?.slice(0, 10);
    if (!data) {
        return trans('portale.rate.segnalato');
    }
    const italiano = giornoInItaliano(data);
    const giorno = italiano.length >= 5 ? italiano.slice(0, 5) : italiano;

    return trans('portale.rate.segnalato_il', { giorno });
}
</script>

<template>
    <div
        :data-unita="unita.id"
        class="@container min-w-0 rounded-xl border border-border bg-card"
    >
        <div class="border-b border-border/60 px-[18px] py-3.5">
            <h3 class="text-[15px] font-semibold text-foreground">
                {{ titolo }}
            </h3>
            <p class="mt-0.5 text-[13px] text-muted-foreground">
                {{ descrizione }}
            </p>
        </div>

        <div class="w-full text-[13px]">
            <div
                v-show="qualcunoAperto"
                data-campo="colonne"
                class="hidden items-center border-b border-border/60 px-[18px] py-2.5 text-xs font-semibold text-muted-foreground @4xl:grid @4xl:grid-cols-[minmax(0,1.7fr)_136px_112px_112px_112px_138px_172px]"
            >
                <span>{{ trans('portale.rate.rata') }}</span>
                <span>{{ trans('portale.rate.scadenza') }}</span>
                <span class="pr-3 text-right">{{ trans('portale.rate.importo') }}</span>
                <span class="pr-3 text-right">{{ trans('portale.rate.versato') }}</span>
                <span class="pr-3 text-right">{{ trans('portale.rate.resta') }}</span>
                <span>{{ trans('portale.rate.stato') }}</span>
                <span />
            </div>

            <div data-piani class="divide-y divide-border/60">
                <div v-for="gestione in unita.gestioni" :key="gestione.chiave" :data-piano="gestione.chiave">
                    <div
                        :data-gestione="gestione.chiave"
                        :data-aperto="aperto(gestione.chiave) ? 'si' : 'no'"
                        class="flex cursor-pointer flex-wrap items-center gap-x-2.5 gap-y-1 bg-muted/30 px-[18px] py-2.5 text-[13px] transition-colors hover:bg-muted/50"
                        @click="apriOChiudi(gestione.chiave)"
                    >
                        <button
                            type="button"
                            data-azione="apri-piano"
                            :aria-expanded="aperto(gestione.chiave)"
                            :aria-controls="`rate-${unita.id}-${gestione.chiave}`"
                            :aria-label="trans(aperto(gestione.chiave) ? 'portale.rate.chiudi_piano' : 'portale.rate.apri_piano', { piano: gestione.nome })"
                            class="mr-auto flex min-w-0 cursor-pointer items-center gap-2 text-left"
                        >
                            <ChevronDown
                                aria-hidden="true"
                                :class="['size-4 shrink-0 text-muted-foreground transition-transform', aperto(gestione.chiave) ? '' : '-rotate-90']"
                            />
                            <b class="font-semibold text-foreground">{{ gestione.nome }}</b>
                        </button>
                        <span class="text-muted-foreground">
                            <template v-if="gestione.nota">{{ gestione.nota }} · </template>
                            <span>{{ transChoice('portale.rate.numero_rate', gestione.numero_rate) }}</span>
                            <span> · </span>
                            <ImportoEuro :centesimi="gestione.totale" />
                            <template v-if="gestione.assemblea_href">
                                <span> · </span>
                                <Link
                                    :href="gestione.assemblea_href"
                                    class="font-medium text-foreground underline underline-offset-[3px]"
                                    @click.stop
                                >
                                    {{ trans('portale.rate.l_assemblea') }}
                                </Link>
                            </template>
                        </span>
                    </div>

                    <div v-show="aperto(gestione.chiave)" :id="`rate-${unita.id}-${gestione.chiave}`" class="flex flex-col border-t border-border/60">
                        <div
                            v-for="rata in rateDellaGestione(gestione.chiave)"
                            :key="rata.id"
                            :data-rata="rata.id"
                            :data-stato="rata.stato"
                            class="grid grid-cols-3 gap-x-2 gap-y-2 border-t border-border/60 px-3.5 py-3 first:border-t-0 @4xl:grid-cols-[minmax(0,1.7fr)_136px_112px_112px_112px_138px_172px] @4xl:items-center @4xl:gap-0 @4xl:px-[18px] @4xl:py-3"
                        >
                            <div class="col-span-2 min-w-0 @4xl:col-span-1 @4xl:pr-3">
                                <p data-campo="titolo" class="text-sm font-medium text-foreground">{{ rata.titolo }}</p>
                                <ul v-if="rata.quote?.length" data-quote class="mt-1 space-y-0.5 text-xs text-muted-foreground">
                                    <li v-for="(quota, indice) in rata.quote" :key="indice">
                                        {{ quota.unita }}
                                        <template v-if="rata.quote.length > 1">
                                            <span aria-hidden="true"> · </span>
                                            <ImportoEuro :centesimi="quota.dovuto" />
                                        </template>
                                    </li>
                                </ul>
                                <p v-if="rata.nota" data-campo="nota" class="mt-0.5 text-[13px] text-muted-foreground">
                                    {{ rata.nota }}
                                </p>
                                <p
                                    v-if="rata.segnalazione === 'in_verifica'"
                                    data-segnalazione="in_verifica"
                                    class="mt-0.5 text-[13px] text-muted-foreground"
                                >
                                    {{ testoSegnalazioneInVerifica(rata) }}
                                </p>
                            </div>

                            <div class="col-span-2 text-xs text-muted-foreground @4xl:col-span-1 @4xl:text-[13px]">
                                <span class="@4xl:hidden">{{ trans('portale.rate.scadenza') }}: </span>
                                <span data-campo="scadenza" class="text-foreground tabular-nums">
                                    {{ giornoInItaliano(rata.scadenza) || '—' }}
                                </span>
                                <p
                                    v-if="rata.stato === 'scaduta' && rata.giorni_ritardo !== null"
                                    data-campo="ritardo"
                                    data-tono="critico"
                                    :class="['mt-0.5 text-xs leading-snug', classiDelTono('critico')]"
                                >
                                    {{ transChoice('portale.rate.ritardo', rata.giorni_ritardo, { giorni: rata.giorni_ritardo }) }}
                                </p>
                            </div>

                            <div class="col-span-3 grid grid-cols-3 gap-1.5 @4xl:contents">
                                <div class="min-w-0 tabular-nums @4xl:pr-3 @4xl:text-right">
                                    <span class="block text-xs text-muted-foreground @4xl:hidden">
                                        {{ trans('portale.rate.importo') }}
                                    </span>
                                    <span data-campo="dovuto" class="text-foreground">
                                        <ImportoEuro :centesimi="rata.dovuto" />
                                    </span>
                                </div>

                                <div class="min-w-0 tabular-nums @4xl:pr-3 @4xl:text-right">
                                    <span class="block text-xs text-muted-foreground @4xl:hidden">
                                        {{ trans('portale.rate.versato') }}
                                    </span>
                                    <span
                                        v-if="rata.stato === 'non_emessa' && rata.versato === 0"
                                        data-campo="versato"
                                        class="text-muted-foreground"
                                    >—</span>
                                    <span
                                        v-else
                                        data-campo="versato"
                                        :class="rata.versato === 0 ? 'text-muted-foreground' : 'text-foreground'"
                                    >
                                        <ImportoEuro :centesimi="rata.versato" />
                                    </span>
                                </div>

                                <div class="min-w-0 tabular-nums @4xl:pr-3 @4xl:text-right">
                                    <template v-if="rata.stato !== 'non_emessa' && rata.stato !== 'credito'">
                                        <span class="block text-xs text-muted-foreground @4xl:hidden">
                                            {{ trans('portale.rate.resta') }}
                                        </span>
                                        <span
                                            data-campo="residuo"
                                            :class="
                                                rata.residuo === 0
                                                    ? 'text-muted-foreground'
                                                    : 'font-semibold text-foreground'
                                            "
                                        >
                                            <ImportoEuro :centesimi="rata.residuo" />
                                        </span>
                                    </template>
                                    <template v-else-if="rata.stato === 'non_emessa'">
                                        <span class="block text-xs text-muted-foreground @4xl:hidden">
                                            {{ trans('portale.rate.resta') }}
                                        </span>
                                        <span class="text-muted-foreground">—</span>
                                    </template>

                                    <div
                                        v-if="rata.credito > 0"
                                        class="flex flex-col @4xl:flex-row @4xl:items-center @4xl:justify-end @4xl:gap-1"
                                    >
                                        <span class="sr-only">
                                            {{ trans('portale.rate.credito') }}
                                        </span>
                                        <span data-campo="credito" class="font-semibold text-foreground">
                                            <ImportoEuro :centesimi="rata.credito" />
                                        </span>
                                    </div>
                                </div>
                            </div>

                            <div class="col-start-3 row-start-1 justify-self-end @4xl:col-start-auto @4xl:row-start-auto @4xl:justify-self-start">
                                <Badge
                                    variant="outline"
                                    data-stato-rata
                                    :data-tono="tonoDelBadgeRata(rata)"
                                    :class="['rounded-md px-2 font-medium whitespace-nowrap', classiDelBadge(tonoDelBadgeRata(rata))]"
                                >
                                    {{ testoDelBadgeRata(rata) }}
                                </Badge>
                            </div>

                            <div
                                data-campo="azione"
                                :class="[
                                    'col-span-3 @4xl:col-span-1 @4xl:flex @4xl:justify-end',
                                    rata.promemoria ? 'flex' : 'hidden',
                                ]"
                            >
                                <button
                                    v-if="rata.segnalabile && rata.promemoria"
                                    type="button"
                                    data-azione="ho-fatto-il-bonifico"
                                    :class="[
                                        'inline-flex h-8 w-full items-center justify-center rounded-lg border px-2.5 text-xs whitespace-nowrap shadow-2xs transition-colors cursor-pointer @4xl:h-7 @4xl:w-auto',
                                        rata.segnalazione === 'rifiutata'
                                            ? 'border-neutral-300 bg-card font-medium text-foreground hover:bg-muted/60 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700'
                                            : 'border-primary bg-primary font-semibold text-primary-foreground hover:bg-primary/90',
                                    ]"
                                    @click="emit('promemoria', rata.promemoria.id)"
                                >
                                    {{
                                        rata.segnalazione === 'rifiutata'
                                            ? trans('portale.rate.correggi_segnalazione')
                                            : trans(chiaveDellAzione(true))
                                    }}
                                </button>
                                <button
                                    v-else-if="rata.promemoria"
                                    type="button"
                                    data-azione="dettaglio"
                                    class="inline-flex h-8 w-full cursor-pointer items-center justify-center rounded-lg border border-neutral-300 bg-card px-2.5 text-xs font-medium text-foreground shadow-2xs transition-colors hover:bg-muted/60 @4xl:h-7 @4xl:w-auto dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700"
                                    @click="emit('promemoria', rata.promemoria.id)"
                                >
                                    {{ rata.segnalazione === 'rifiutata' ? trans('portale.rate.correggi_segnalazione') : trans(chiaveDellAzione(false)) }}
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div
                data-campo="totali"
                class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 border-t border-border px-[18px] py-2.5 text-[13px]"
            >
                <span class="font-semibold text-foreground">{{ trans('portale.rate.totale') }}</span>
                <span class="text-muted-foreground tabular-nums">
                    {{ trans('portale.rate.totale_importo') }}
                    <b data-totale="dovuto" class="font-semibold text-foreground"><ImportoEuro :centesimi="unita.totali.dovuto" /></b>
                    <span aria-hidden="true"> · </span>{{ trans('portale.rate.totale_versato') }}
                    <b data-totale="versato" class="font-semibold text-foreground"><ImportoEuro :centesimi="unita.totali.versato" /></b>
                    <span aria-hidden="true"> · </span>{{ trans('portale.rate.totale_resta') }}
                    <b data-totale="residuo" class="font-semibold text-foreground"><ImportoEuro :centesimi="unita.totali.residuo" /></b>
                </span>
            </div>
            <p v-if="fraseDellaDifferenza" data-campo="differenza" class="border-t border-border/60 px-[18px] py-2.5 text-[13px] text-muted-foreground">
                {{ fraseDellaDifferenza }}
            </p>
        </div>
    </div>
</template>
