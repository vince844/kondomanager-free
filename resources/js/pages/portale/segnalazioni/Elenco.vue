<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Le segnalazioni del portale (tappa 14, bozza C): le linguette «Le tue · Del condominio» con «Nuova segnalazione», le caselle «Tutte · Aperte ·
 * In lavorazione · Risolte» (la pagina si apre su «Tutte»), la barra con la ricerca e l'ordine, poi le schede con i tre passi nel piede.
 * I numeri li conta il server, con la ricerca. «Blocca» (Coda 1122) e la finestra della nuova restano come prima.
 */
import { Head, router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { BookOpen, Plus } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import LinguetteStatoElenco from '@/components/LinguetteStatoElenco.vue';
import CardNumeriElenco from '@/components/moderazione/CardNumeriElenco.vue';
import MenuDelPalazzo from '@/components/portale/casa/MenuDelPalazzo.vue';
import BarraDellElenco from '@/components/portale/elenco/BarraDellElenco.vue';
import FinestraNuovaSegnalazione from '@/components/portale/segnalazioni/FinestraNuovaSegnalazione.vue';
import GuidaDelleSegnalazioni from '@/components/portale/segnalazioni/GuidaDelleSegnalazioni.vue';
import SchedaDellaSegnalazione from '@/components/portale/segnalazioni/SchedaDellaSegnalazione.vue';
import VuotoDelleSegnalazioni from '@/components/portale/segnalazioni/VuotoDelleSegnalazioni.vue';
import AvvisoDelPortale from '@/components/portale/telaio/AvvisoDelPortale.vue';
import PortaleLayout from '@/layouts/PortaleLayout.vue';
import { CLASSE_PULSANTE_CHIARO, CLASSE_PULSANTE_NERO, caselleDellElenco, opzioniDelMenu, ricercaDellElenco } from '@/lib/portale/elenco';
import { parametriDelFiltro } from '@/lib/portale/segnalazioni';
import type { FiltriDelleSegnalazioni, FiltroDelloStato, OrdineDelleSegnalazioni, PaginaSegnalazioni, SchedaDelleSegnalazioni } from '@/types/portale';
import { pallinoDelTono } from '@/lib/portale/posizione';
import { useSceltaDelPalazzo } from '@/composables/useSceltaDelPalazzo';

const props = defineProps<PaginaSegnalazioni>();

const VISITA_FILTRI = { preserveScroll: true, preserveState: true, replace: true, only: ['segnalazioni', 'filtri', 'numeri'] };

const guidaAperta = ref(false);
const nuovaAperta = ref(Boolean(props.apri_la_nuova && props.nuova));

watch(
    () => props.apri_la_nuova,
    (valore) => {
        if (valore && props.nuova) {
            nuovaAperta.value = true;
        }
    },
);

const ordine = computed<OrdineDelleSegnalazioni>(() => props.filtri.ordine ?? 'recenti');

function visita(cambi: Partial<FiltriDelleSegnalazioni>): void {
    const filtri: FiltriDelleSegnalazioni = { ...props.filtri, cerca: ricerca.testo.value, ordine: ordine.value, ...cambi };
    router.get(route('user.segnalazioni.index'), parametriDelFiltro(props.scelto, filtri) as Record<string, string | number>, VISITA_FILTRI);
}

const ricerca = ricercaDellElenco(
    () => props.filtri.cerca,
    (cerca) => visita({ cerca }),
);

const linguette = computed(() =>
    (['tue', 'palazzo'] as SchedaDelleSegnalazioni[]).map((scheda) => ({
        chiave: scheda,
        etichetta: trans(`portale.segnalazioni.schede.${scheda}`),
        numero: props.numeri[scheda],
    })),
);

const PALLINI: Record<FiltroDelloStato, string> = {
    tutte: pallinoDelTono('tutte'),
    aperte: pallinoDelTono('positivo'),
    in_lavorazione: pallinoDelTono('attenzione'),
    risolte: pallinoDelTono('neutro'),
};

const caselle = computed(() =>
    caselleDellElenco(
        (['tutte', 'aperte', 'in_lavorazione', 'risolte'] as FiltroDelloStato[]).map((stato) => ({
            chiave: stato,
            etichetta: trans(`portale.segnalazioni.caselle.${stato}`),
            numero: props.numeri[stato] ?? 0,
            pallino: PALLINI[stato],
            attiva: props.filtri.stato === stato,
        })),
        'tutte',
    ),
);

const opzioniOrdine = computed(() => opzioniDelMenu(['recenti', 'vecchie'], 'portale.segnalazioni.ordine'));

function scegliScheda(scheda: string): void {
    ricerca.ferma();
    visita({ scheda: scheda as SchedaDelleSegnalazioni });
}

function scegliCasella(stato: string): void {
    ricerca.ferma();
    // Un clic sulla casella accesa la spegne: si torna a «Tutte».
    visita({ stato: props.filtri.stato === stato ? 'tutte' : (stato as FiltroDelloStato) });
}

function scegliOrdine(valore: string): void {
    ricerca.ferma();
    visita({ ordine: valore as OrdineDelleSegnalazioni });
}

function mostraTutte(): void {
    ricerca.ferma();
    ricerca.testo.value = '';
    visita({ stato: 'tutte', cerca: '' });
}

// Il cambio di palazzo dal menu, col precaricamento di Inertia, come nella Casa, nella posizione e nei documenti (`useSceltaDelPalazzo`).
const { cambiaPalazzo, preparaPalazzo } = useSceltaDelPalazzo('user.segnalazioni.index');

function scegliPalazzo(id: number): void {
    ricerca.ferma();
    cambiaPalazzo(id);
}
</script>

<template>
    <Head :title="trans('portale.segnalazioni.titolo')" />

    <PortaleLayout :conteggi="conteggi" :nome-palazzo="palazzo">
        <AvvisoDelPortale />

        <div class="space-y-5">
            <div data-riga="intestazione" class="sr-only">
                <h1>{{ trans('portale.segnalazioni.titolo') }}</h1>
                <p>{{ trans('portale.segnalazioni.sottotitolo') }}</p>
            </div>

            <div data-riga="testa" class="flex flex-col-reverse gap-2.5 sm:flex-row sm:items-start sm:justify-between">
                <LinguetteStatoElenco
                    data-schede
                    :linguette="linguette"
                    :attiva="filtri.scheda"
                    :aria-label="trans('portale.segnalazioni.titolo')"
                    @scegli="scegliScheda"
                />
                <div class="flex shrink-0 flex-wrap items-center gap-2 sm:justify-end">
                    <div v-if="palazzi.length > 1" class="w-full min-w-0 sm:w-auto">
                        <MenuDelPalazzo :palazzi="palazzi" :scelto="scelto" @scelto="scegliPalazzo" @prepara="preparaPalazzo" />
                    </div>
                    <button v-if="nuova" type="button" data-azione="nuova" :class="[CLASSE_PULSANTE_NERO, 'flex-1 px-3 sm:flex-none']" @click="nuovaAperta = true">
                        <Plus class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>{{ trans('portale.segnalazioni.nuova') }}</span>
                    </button>
                    <button type="button" data-azione="guida" :class="CLASSE_PULSANTE_NERO" @click="guidaAperta = true">
                        <BookOpen class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>{{ trans('portale.guida.pulsante') }}</span>
                    </button>
                </div>
            </div>

            <CardNumeriElenco
                data-riga="filtri"
                nome="segnalazioni"
                :aria-label="trans('portale.elenco.caselle')"
                :card="caselle"
                @scegli="scegliCasella"
            />

            <BarraDellElenco
                :cerca="ricerca.testo.value"
                :segnaposto="trans('portale.segnalazioni.cerca_elenco')"
                :ordine="ordine"
                :opzioni-ordine="opzioniOrdine"
                @update:cerca="ricerca.scrivi"
                @update:ordine="scegliOrdine"
            />

            <section data-riga="elenco">
                <div v-if="segnalazioni.length > 0" class="space-y-3">
                    <SchedaDellaSegnalazione v-for="segnalazione in segnalazioni" :key="segnalazione.id" :segnalazione="segnalazione" :oggi="oggi" />
                </div>
                <VuotoDelleSegnalazioni v-else :scheda="filtri.scheda" :stato="filtri.stato" :cerca="filtri.cerca">
                    <button v-if="filtri.stato !== 'tutte' || filtri.cerca.trim() !== ''" type="button" data-azione="mostra-tutte" :class="CLASSE_PULSANTE_CHIARO" @click="mostraTutte">
                        {{ trans('portale.segnalazioni.vuoto.mostra_tutte') }}
                    </button>
                </VuotoDelleSegnalazioni>
            </section>
        </div>

        <GuidaDelleSegnalazioni :open="guidaAperta" @update:open="guidaAperta = $event" />

        <FinestraNuovaSegnalazione
            v-if="nuova"
            :open="nuovaAperta"
            :nuova="nuova"
            :gia-scritta="gia_scritta ?? null"
            @update:open="nuovaAperta = $event"
        />
    </PortaleLayout>
</template>
