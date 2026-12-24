<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { trans, transChoice } from 'laravel-vue-i18n';
import { Check, Copy, X } from 'lucide-vue-next';
import BadgeElenco from '@/components/BadgeElenco.vue';
import ImportoEuro from '@/components/portale/ImportoEuro.vue';
import RataDaSpuntare from '@/components/portale/RataDaSpuntare.vue';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useCurrencyFormatter } from '@/composables/useCurrencyFormatter';
import { FILA_PULSANTI, ICONA, PULSANTE_CHIARO, PULSANTE_SCURO } from '@/lib/finestre/pulsanti';

// I «Copia» con la sola icona, piccoli (decisione 1622): il nome resta nell'aiuto, per chi legge con lo schermo.
const PULSANTE_COPIA =
    'inline-flex size-[26px] shrink-0 cursor-pointer items-center justify-center rounded-md border border-neutral-300 bg-card text-foreground shadow-2xs transition-colors hover:bg-muted/60 disabled:cursor-not-allowed disabled:opacity-50 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700';
import {
    causaleDelleScelte,
    copiaNegliAppunti,
    gruppiDelBonifico,
    importoDaCopiare,
    pagaIlCredito,
    rateScelte,
    rateSpuntabili,
    sceltaIniziale,
    sommaDaVersare,
    testoDellaCopia,
    unisciAllItaliana,
    type CampoDaCopiare,
} from '@/lib/portale/bonifico';
import { classiDelTono, giornoInItaliano } from '@/lib/portale/posizione';
import type { Bonifico, RataDelBonifico } from '@/types/portale';

// La finestra della segnalazione del bonifico (1.13.0-beta.6, Coda 1054, decisioni 1316, 1318 e 1611): una sola per tutto il portale. Dalla cifra di «Da pagare
// adesso» si apre con le rate di serie spuntate; da una rata (la riga di «Tutte le rate», la finestra di una rata, la Casa) con quella rata sola. La
// persona può togliere una rata o aggiungere quelle che scadono dopo: «Hai versato» e la causale cambiano con la scelta, e il bonifico si segnala una volta
// sola. Le cifre sono del server, in centesimi; qui si sommano soltanto i `da_versare` delle rate scelte, e all'invio il server rifà il conto.
//
// Quando il credito paga tutte le rate scelte (decisione 1614, rilievo U1) non c'è un bonifico: la finestra dice «Non devi versare niente: il tuo credito
// paga la rata 1.», non mostra IBAN, importo e causale, e il pulsante è «Chiedi allo studio di usare il credito». Se la persona aggiunge una rata che il
// credito non paga, la finestra torna quella del bonifico.
defineOptions({
    name: 'FinestraDelBonifico',
});

const props = withDefaults(defineProps<{
    open: boolean;
    /** Il bonifico da mostrare: quello del palazzo o di una gestione a parte (`bonifici` della pagina della posizione). */
    bonifico: Bonifico | null;
    /** Il palazzo, per la rotta della segnalazione. */
    condominio: number;
    /** Se la finestra si apre da una rata: il suo promemoria, spuntato da solo. */
    promemoria?: number | null;
    /**
     * «I condòmini possono segnalare i bonifici» (decisione 1615): spento, la pagina non apre la finestra; se si apre lo stesso, non ha il pulsante
     * dell'invio. Di serie acceso.
     */
    segnalazioni?: boolean;
}>(), { segnalazioni: true });

const emit = defineEmits<{
    (e: 'update:open', value: boolean): void;
}>();

const { euro } = useCurrencyFormatter();

const scelte = ref<number[]>([]);
const inCorso = ref(false);
const rifiuto = ref<string | null>(null);
const esito = ref<{ campo: CampoDaCopiare; riuscita: boolean } | null>(null);

function riparti(): void {
    scelte.value = props.bonifico ? sceltaIniziale(props.bonifico, props.promemoria ?? null) : [];
    inCorso.value = false;
    rifiuto.value = null;
    esito.value = null;
}

watch(
    () => [props.open, props.bonifico?.chiave, props.promemoria ?? null],
    () => {
        if (props.open) {
            riparti();
        }
    },
    { immediate: true },
);

const rate = computed<RataDelBonifico[]>(() => props.bonifico?.rate ?? []);
const gruppi = computed(() => (props.bonifico ? gruppiDelBonifico(props.bonifico) : { scadute: [], giorni: [], da_aggiungere: [] }));

// Le chiavi ancora valide: se la pagina si ricarica mentre la finestra è aperta, una rata non più segnalabile esce dalla scelta.
const chiaviScelte = computed<number[]>(() => {
    const valide = props.bonifico ? rateSpuntabili(props.bonifico).map((r) => r.chiave as number) : [];

    return rateScelte(rate.value, scelte.value)
        .map((r) => r.chiave as number)
        .filter((chiave) => valide.includes(chiave));
});

const somma = computed(() => sommaDaVersare(rate.value, chiaviScelte.value));
const causale = computed(() => (props.bonifico ? causaleDelleScelte(props.bonifico.causale, rate.value, chiaviScelte.value) : null));
const conScelta = computed(() => chiaviScelte.value.length > 0);
// Il credito paga tutte le rate scelte: niente bonifico, la richiesta di usare il credito.
const conIlCredito = computed(() => pagaIlCredito(rate.value, chiaviScelte.value));
const fraseDelCredito = computed(() => {
    const sigle = rateScelte(rate.value, chiaviScelte.value).map((r) => r.sigla);

    return transChoice('portale.bonifico.credito_paga', sigle.length, { rate: unisciAllItaliana(sigle) });
});
const puoInviare = computed(() => props.segnalazioni !== false);

function spuntata(rata: RataDelBonifico): boolean {
    return rata.chiave !== null && chiaviScelte.value.includes(rata.chiave);
}

function spunta(rata: RataDelBonifico): void {
    if (rata.chiave === null || inCorso.value) {
        return;
    }
    scelte.value = scelte.value.includes(rata.chiave) ? scelte.value.filter((c) => c !== rata.chiave) : [...scelte.value, rata.chiave];
    rifiuto.value = null;
}

async function copia(campo: CampoDaCopiare): Promise<void> {
    // L'importo è la cifra scelta, la stessa della causale e di «Hai versato» (rilievo U4).
    const testo = campo === 'iban' ? (props.bonifico?.conto?.iban ?? '') : campo === 'importo' ? (somma.value > 0 ? importoDaCopiare(somma.value) : '') : (causale.value ?? '');
    if (testo === '') {
        return;
    }
    esito.value = { campo, riuscita: await copiaNegliAppunti(testo) };
}

function chiudi(): void {
    if (!inCorso.value) {
        emit('update:open', false);
    }
}

function invia(): void {
    if (!conScelta.value || inCorso.value || !puoInviare.value) {
        return;
    }
    inCorso.value = true;
    rifiuto.value = null;
    router.post(
        route('user.posizione.bonifico'),
        { condominio: props.condominio, promemoria: chiaviScelte.value, importo: somma.value },
        {
            // Mandata, la pagina torna in cima: la conferma e «In verifica» sono lì, e su un telefono da una riga in fondo non si vedevano. Rifiutata, resta dov'è.
            preserveScroll: 'errors',
            onSuccess: () => {
                inCorso.value = false;
                emit('update:open', false);
            },
            onError: (errori: Record<string, string>) => {
                inCorso.value = false;
                rifiuto.value = errori.bonifico ?? Object.values(errori)[0] ?? trans('portale.bonifico.cifre_cambiate');
            },
        },
    );
}
</script>

<template>
    <Dialog :open="open" @update:open="(valore) => (valore ? emit('update:open', true) : chiudi())">
        <DialogContent
            data-finestra="bonifico"
            class="top-[8dvh] flex max-h-[85dvh] translate-y-0 flex-col gap-0 overflow-hidden p-0 sm:max-w-[600px]"
            @open-auto-focus.prevent
        >
            <DialogHeader class="border-b border-slate-100 px-5 pt-4 pr-12 pb-3 text-left dark:border-neutral-800">
                <DialogTitle>{{ conIlCredito ? trans('portale.bonifico.titolo_credito') : trans('portale.bonifico.titolo') }}</DialogTitle>
                <DialogDescription class="text-[13px] text-muted-foreground">
                    {{ conIlCredito ? trans('portale.bonifico.spiegazione_credito') : trans('portale.bonifico.spiegazione') }}
                </DialogDescription>
            </DialogHeader>

            <!-- Il corpo scorre, il titolo e i pulsanti restano a video (come la finestra «Conferma emissione» del piano rate): con 25 rate la finestra non esce dallo schermo. -->
            <div data-corpo class="max-h-[calc(100dvh-14rem)] min-h-0 flex-1 overflow-y-auto px-5 pb-4 text-sm">
                <p v-if="bonifico?.a_parte" data-campo="a-parte" class="pt-3.5 text-[13px] text-muted-foreground">
                    <BadgeElenco tono="grigio" class="mr-1.5">{{ trans('portale.bonifico.a_parte') }}</BadgeElenco>
                    {{ bonifico.gestione }} · {{ trans('portale.bonifico.a_parte_testo') }}
                </p>

                <section v-if="gruppi.scadute.length > 0" data-gruppo="scadute" class="pt-3.5">
                    <h4 class="text-xs font-semibold text-muted-foreground">{{ trans('portale.bonifico.scadute') }}</h4>
                    <div class="mt-1.5 flex flex-col gap-1.5">
                        <RataDaSpuntare
                            v-for="rata in gruppi.scadute"
                            :key="rata.chiave ?? rata.rata_id"
                            :rata="rata"
                            :spuntata="spuntata(rata)"
                            :bloccata="inCorso"
                            variante="scaduta"
                            @scegli="spunta(rata)"
                        />
                    </div>
                </section>

                <section v-for="gruppo in gruppi.giorni" :key="gruppo.giorno ?? 'senza-giorno'" data-gruppo="giorno" class="pt-3.5">
                    <h4 class="text-xs font-semibold text-muted-foreground">
                        {{ gruppo.giorno ? trans('portale.bonifico.entro', { giorno: giornoInItaliano(gruppo.giorno) }) : trans('portale.bonifico.puoi_aggiungere') }}
                    </h4>
                    <div class="mt-1.5 flex flex-col gap-1.5">
                        <RataDaSpuntare
                            v-for="rata in gruppo.rate"
                            :key="rata.chiave ?? rata.rata_id"
                            :rata="rata"
                            :spuntata="spuntata(rata)"
                            :bloccata="inCorso"
                            variante="giorno"
                            @scegli="spunta(rata)"
                        />
                    </div>
                </section>

                <section v-if="gruppi.da_aggiungere.length > 0" data-gruppo="puoi-aggiungere" class="pt-3.5">
                    <h4 class="text-xs font-semibold text-muted-foreground">{{ trans('portale.bonifico.puoi_aggiungere') }}</h4>
                    <div class="mt-1.5 flex flex-col gap-1.5">
                        <RataDaSpuntare
                            v-for="rata in gruppi.da_aggiungere"
                            :key="rata.chiave ?? rata.rata_id"
                            :rata="rata"
                            :spuntata="spuntata(rata)"
                            :bloccata="inCorso"
                            variante="aggiungere"
                            @scegli="spunta(rata)"
                        />
                    </div>
                </section>

                <p
                    v-if="conIlCredito"
                    data-campo="paga-il-credito"
                    :class="['mt-3.5 border-t border-border pt-3 text-[13px] font-medium', classiDelTono('positivo')]"
                >
                    {{ fraseDelCredito }}
                </p>
                <div
                    v-else
                    data-campo="totale"
                    class="mt-3.5 flex items-center justify-between gap-3 border-t border-border pt-3 text-[13px]"
                >
                    <span class="text-muted-foreground">{{ trans('portale.bonifico.hai_versato') }}</span>
                    <b class="text-base font-bold text-foreground tabular-nums"><ImportoEuro :centesimi="somma" /></b>
                </div>
                <p v-if="!conScelta" data-campo="nessuna-scelta" class="mt-1 text-xs text-muted-foreground">
                    {{ trans('portale.bonifico.nessuna_scelta') }}
                </p>

                <!-- Senza un bonifico da fare (il credito paga tutto) niente IBAN, importo e causale da copiare. -->
                <dl v-if="!conIlCredito && bonifico?.conto" data-gruppo="dati" class="mt-3.5 grid grid-cols-[auto_minmax(0,1fr)_auto] items-center gap-x-3 gap-y-2 rounded-lg border border-border bg-muted/30 p-3 text-[13px]">
                    <dt class="text-xs text-muted-foreground">{{ trans('portale.come_pagare.iban') }}</dt>
                    <dd data-campo="iban" class="font-semibold wrap-anywhere text-foreground tabular-nums">{{ bonifico.conto.iban }}</dd>
                    <button type="button" data-azione="copia-iban" :class="PULSANTE_COPIA" :aria-label="trans('portale.bonifico.copia')" :title="trans('portale.bonifico.copia')" @click="copia('iban')">
                        <Copy :class="ICONA" aria-hidden="true" />
                    </button>

                    <dt class="text-xs text-muted-foreground">{{ trans('portale.come_pagare.intestatario') }}</dt>
                    <dd data-campo="intestatario" class="font-medium wrap-anywhere text-foreground">{{ bonifico.conto.intestatario }}</dd>
                    <span />

                    <template v-if="somma > 0">
                        <dt class="text-xs text-muted-foreground">{{ trans('portale.bonifico.importo') }}</dt>
                        <dd data-campo="importo" class="font-semibold text-foreground tabular-nums"><ImportoEuro :centesimi="somma" /></dd>
                        <button type="button" data-azione="copia-importo" :class="PULSANTE_COPIA" :aria-label="trans('portale.bonifico.copia')" :title="trans('portale.bonifico.copia')" @click="copia('importo')">
                            <Copy :class="ICONA" aria-hidden="true" />
                        </button>
                    </template>

                    <dt class="text-xs text-muted-foreground">{{ trans('portale.come_pagare.causale') }}</dt>
                    <dd data-campo="causale" class="font-medium wrap-anywhere text-foreground">{{ causale ?? '—' }}</dd>
                    <button type="button" data-azione="copia-causale" :disabled="causale === null" :class="PULSANTE_COPIA" :aria-label="trans('portale.bonifico.copia')" :title="trans('portale.bonifico.copia')" @click="copia('causale')">
                        <Copy :class="ICONA" aria-hidden="true" />
                    </button>
                </dl>
                <p v-else-if="!conIlCredito" data-campo="conto-mancante" class="mt-3.5 text-[13px] text-muted-foreground">
                    {{ trans('portale.come_pagare.conto_mancante') }}
                </p>

                <p
                    v-if="esito?.riuscita && !conIlCredito"
                    data-esito="copiata"
                    role="status"
                    :class="['mt-2 text-xs font-medium', classiDelTono('positivo')]"
                >
                    {{ trans(testoDellaCopia(esito.campo, true)) }}
                </p>
                <p
                    v-else-if="esito && !conIlCredito"
                    data-esito="non-copiata"
                    role="status"
                    :class="['mt-2 text-xs font-medium', classiDelTono('critico')]"
                >
                    {{ trans(testoDellaCopia(esito.campo, false)) }}
                </p>

                <!-- Il posto per la ricevuta (Coda 1185, nella 1.14.0 con la riconciliazione): qui andrà «Allega la ricevuta del bonifico (facoltativo)». Nella
                     beta.6 non si vede niente: sta sotto i dati del bonifico, così aggiungerla non sposta il resto della finestra.
                <section data-gruppo="ricevuta" class="pt-3.5">…</section>
                -->
            </div>

            <div data-piede class="border-t border-border bg-card px-5 pt-3 pb-4">
                <p v-if="rifiuto" data-errore="bonifico" role="alert" class="mb-2.5 text-xs text-destructive">{{ rifiuto }}</p>
                <div :class="[FILA_PULSANTI, 'w-full']">
                    <button
                        v-if="puoInviare"
                        type="button"
                        :data-azione="conIlCredito ? 'chiedi-il-credito' : 'invia'"
                        :disabled="!conScelta || inCorso"
                        :class="PULSANTE_SCURO"
                        @click="invia"
                    >
                        <Check :class="ICONA" aria-hidden="true" />
                        <span>{{
                            conIlCredito
                                ? trans('portale.bonifico.chiedi_il_credito')
                                : somma > 0
                                  ? trans('portale.bonifico.invia', { importo: euro(somma) })
                                  : trans('portale.bonifico.invia_senza_cifra')
                        }}</span>
                    </button>
                    <button type="button" data-azione="annulla" :disabled="inCorso" :class="PULSANTE_CHIARO" @click="chiudi">
                        <X :class="ICONA" aria-hidden="true" />
                        <span>{{ trans('portale.bonifico.annulla') }}</span>
                    </button>
                </div>
            </div>
        </DialogContent>
    </Dialog>
</template>
