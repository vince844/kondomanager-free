<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * L'agenda del portale (tappa 14, bozza A): le caselle «Questo mese · Prossimi · Le mie rate · Del palazzo» (si apre su «Prossimi», da oggi e
 * senza le rate scadute), la barra con la ricerca e l'ordine, poi le schede divise per mese, senza la colonna a destra. I numeri li conta il
 * server, con la ricerca. Restano il mese di oggi e il prossimo (1492): gli altri dietro un pulsante che dice quante voci nasconde (scelta 9).
 */
import { Head, Link, router } from '@inertiajs/vue3';
import { trans, transChoice } from 'laravel-vue-i18n';
import { BookOpen, CalendarDays, CalendarPlus, Check, Plus, Search } from 'lucide-vue-next';
import { type Component, computed, ref } from 'vue';
import EventDetailsDialog from '@/components/eventi/EventDetailsDialog.vue';
import CardNumeriElenco from '@/components/moderazione/CardNumeriElenco.vue';
import MenuDelPalazzo from '@/components/portale/casa/MenuDelPalazzo.vue';
import VuotoDelPortale from '@/components/portale/VuotoDelPortale.vue';
import GuidaDellAgenda from '@/components/portale/agenda/GuidaDellAgenda.vue';
import SchedaDellaVoce from '@/components/portale/agenda/SchedaDellaVoce.vue';
import BarraDellElenco from '@/components/portale/elenco/BarraDellElenco.vue';
import AvvisoDelPortale from '@/components/portale/telaio/AvvisoDelPortale.vue';
import PortaleLayout from '@/layouts/PortaleLayout.vue';
import { gruppiDellAgenda, parametriDellAgenda } from '@/lib/portale/agenda';
import { CLASSE_PULSANTE_CHIARO, CLASSE_PULSANTE_NERO, caselleDellElenco, opzioniDelMenu, ricercaDellElenco } from '@/lib/portale/elenco';
import type { FiltroDellAgenda, OrdineDellAgenda, PaginaAgenda, PromemoriaDellaRata } from '@/types/portale';
import { pallinoDelTono } from '@/lib/portale/posizione';
import { useSceltaDelPalazzo } from '@/composables/useSceltaDelPalazzo';

const props = defineProps<PaginaAgenda>();

const VISITA_AGENDA = {
    preserveScroll: true,
    preserveState: true,
    replace: true,
    only: ['filtro', 'cerca', 'ordine', 'conteggi', 'voci', 'ha_mesi_dopo', 'mesi_dopo', 'mostra_tutti_mesi', 'calendario_url'],
};

const guidaAperta = ref(false);
const promemoriaIdAperto = ref<number | null>(null);
const finestraRataAperta = ref(false);

const nomePalazzoScelto = computed<string | null>(() => {
    if (props.palazzo) {
        return props.palazzo;
    }

    const trovato = props.palazzi.find((palazzo) => palazzo.id === props.scelto);

    return trovato?.nome ?? props.palazzi[0]?.nome ?? null;
});

const sottotitolo = computed<string | null>(() =>
    nomePalazzoScelto.value ? trans('portale.agenda.descrizione', { palazzo: nomePalazzoScelto.value }) : null,
);

const ordine = computed<OrdineDellAgenda>(() => props.ordine ?? 'vicina');

interface Scelte {
    filtro: FiltroDellAgenda;
    cerca: string;
    ordine: OrdineDellAgenda;
    mostraTuttiMesi: boolean;
}

function visita(cambi: Partial<Scelte>): void {
    const scelte: Scelte = { filtro: props.filtro, cerca: ricerca.testo.value, ordine: ordine.value, mostraTuttiMesi: props.mostra_tutti_mesi, ...cambi };
    router.get(route('user.eventi.index'), parametriDellAgenda({ condominio: props.scelto, ...scelte }), VISITA_AGENDA);
}

const ricerca = ricercaDellElenco(
    () => props.cerca ?? '',
    // Una ricerca nuova riparte dai due mesi.
    (cerca) => visita({ cerca, mostraTuttiMesi: false }),
);

// Le caselle e la barra ci sono appena c'è qualcosa in agenda, o una scelta da togliere.
// Le caselle e la ricerca ci sono sempre, anche con l'agenda vuota, come nelle segnalazioni (decisione 1538 (8)).
const mostraFiltri = computed(() => true);

const PALLINI: Record<FiltroDellAgenda, string> = {
    mese: pallinoDelTono('tutte'),
    prossimi: pallinoDelTono('informazione'),
    rate: pallinoDelTono('attenzione'),
    palazzo: pallinoDelTono('neutro'),
};

const caselle = computed(() =>
    caselleDellElenco(
        (['mese', 'prossimi', 'rate', 'palazzo'] as FiltroDellAgenda[]).map((filtro) => ({
            chiave: filtro,
            etichetta: trans(`portale.agenda.caselle.${filtro}`),
            numero: props.conteggi[filtro] ?? 0,
            pallino: PALLINI[filtro],
            attiva: props.filtro === filtro,
        })),
        'prossimi',
    ),
);

const opzioniOrdine = computed(() => opzioniDelMenu(['vicina', 'lontana'], 'portale.agenda.ordine'));

const gruppi = computed(() => gruppiDellAgenda(props.voci));

const promemoriaAperto = computed<PromemoriaDellaRata | null>(() => {
    if (promemoriaIdAperto.value === null) {
        return null;
    }

    return props.voci.find((voce) => voce.promemoria?.id === promemoriaIdAperto.value)?.promemoria ?? null;
});

interface ConfigurazioneVuoto {
    tono: 'neutro' | 'positivo';
    icona: Component;
    titolo: string;
    testo: string;
    azione: { etichetta: string } | null;
}

const vuoto = computed<ConfigurazioneVuoto>(() => {
    const cerca = (props.cerca ?? '').trim();
    if (cerca !== '') {
        return {
            tono: 'neutro',
            icona: Search,
            titolo: trans('portale.agenda.vuoti.cerca_titolo', { cerca }),
            testo: trans('portale.agenda.vuoti.cerca_testo'),
            azione: { etichetta: trans('portale.agenda.vuoti.togli_ricerca') },
        };
    }

    const totale = props.conteggi.rate + props.conteggi.palazzo;
    const tornaAiProssimi = totale > 0 ? { etichetta: trans('portale.agenda.vuoti.mostra_tutto') } : null;
    switch (props.filtro) {
        case 'rate':
            return { tono: 'positivo', icona: Check, titolo: trans('portale.agenda.vuoti.rate_titolo'), testo: trans('portale.agenda.vuoti.rate_testo'), azione: tornaAiProssimi };
        case 'palazzo':
            return {
                tono: 'neutro',
                icona: CalendarDays,
                titolo: trans('portale.agenda.vuoti.condominio_titolo'),
                testo: trans('portale.agenda.vuoti.condominio_testo'),
                azione: tornaAiProssimi,
            };
        case 'mese':
            return { tono: 'neutro', icona: CalendarDays, titolo: trans('portale.agenda.vuoti.mese_titolo'), testo: trans('portale.agenda.vuoti.mese_testo'), azione: tornaAiProssimi };
    }

    // «Prossimi» vuoto con qualcosa altrove (una rata scaduta): il pulsante porta a «Le mie rate».
    if (totale > 0) {
        return {
            tono: 'neutro',
            icona: CalendarDays,
            titolo: trans('portale.agenda.vuoti.prossimi_titolo'),
            testo: trans('portale.agenda.vuoti.prossimi_testo'),
            azione: props.conteggi.rate > 0 ? { etichetta: trans('portale.agenda.caselle.rate') } : null,
        };
    }

    return {
        tono: 'neutro',
        icona: CalendarDays,
        titolo: trans('portale.agenda.vuoti.tutto_titolo'),
        testo: trans('portale.agenda.vuoti.tutto_testo', { palazzo: nomePalazzoScelto.value ?? '' }),
        // Come il vuoto delle segnalazioni (decisione 1538 (8)): senza la riga dell'altro palazzo.
        azione: null,
    };
});

// Il cambio di palazzo dal menu, col precaricamento di Inertia, come nella Casa, nella posizione e nei documenti (`useSceltaDelPalazzo`).
const { cambiaPalazzo, preparaPalazzo } = useSceltaDelPalazzo('user.eventi.index');

function scegliPalazzo(id: number): void {
    ricerca.ferma();
    cambiaPalazzo(id);
}

function scegliCasella(chiave: string): void {
    ricerca.ferma();
    // Un clic sulla casella accesa la spegne: si torna a «Prossimi».
    visita({ filtro: props.filtro === chiave ? 'prossimi' : (chiave as FiltroDellAgenda), mostraTuttiMesi: false });
}

function scegliOrdine(valore: string): void {
    ricerca.ferma();
    visita({ ordine: valore as OrdineDellAgenda });
}

function mostraIMesiDopo(tutti: boolean): void {
    ricerca.ferma();
    visita({ mostraTuttiMesi: tutti });
}

function azioneDalVuoto(): void {
    ricerca.ferma();
    if ((props.cerca ?? '').trim() !== '') {
        ricerca.testo.value = '';
        visita({ cerca: '', mostraTuttiMesi: false });

        return;
    }

    visita({ filtro: props.filtro === 'prossimi' ? 'rate' : 'prossimi', mostraTuttiMesi: false });
}

function apriRata(promemoriaId: number): void {
    promemoriaIdAperto.value = promemoriaId;
    finestraRataAperta.value = true;
}
</script>

<template>
    <Head :title="trans('portale.agenda.titolo')" />

    <PortaleLayout :conteggi="conteggi_menu" :nome-palazzo="nomePalazzoScelto">
        <AvvisoDelPortale />

        <div class="space-y-5">
            <div data-riga="intestazione" class="flex flex-wrap items-center justify-end gap-2">
                <div class="sr-only">
                    <h1 data-campo="titolo">{{ trans('portale.agenda.titolo') }}</h1>
                    <p v-if="sottotitolo">{{ sottotitolo }}</p>
                </div>
                <div v-if="palazzi.length > 1" class="w-full min-w-0 sm:w-auto">
                    <MenuDelPalazzo :palazzi="palazzi" :scelto="scelto" @scelto="scegliPalazzo" @prepara="preparaPalazzo" />
                </div>
                <a v-if="calendario_url" :href="calendario_url" download data-azione="esporta-calendario" :class="[CLASSE_PULSANTE_CHIARO, 'flex-1 px-3 sm:flex-none']">
                    <CalendarPlus class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                    <span>{{ trans('portale.agenda.nel_mio_calendario') }}</span>
                </a>
                <Link v-if="nuova_href" :href="nuova_href" data-azione="nuova-data" :class="[CLASSE_PULSANTE_NERO, 'flex-1 px-3 sm:flex-none']">
                    <Plus class="size-3.5 shrink-0" aria-hidden="true" />
                    <span>{{ trans('portale.agenda.nuova_data') }}</span>
                </Link>
                <button type="button" data-azione="guida" :class="CLASSE_PULSANTE_NERO" @click="guidaAperta = true">
                    <BookOpen class="size-3.5 shrink-0" aria-hidden="true" />
                    <span>{{ trans('portale.guida.pulsante') }}</span>
                </button>
            </div>

            <template v-if="mostraFiltri">
                <CardNumeriElenco
                    data-riga="filtri"
                    nome="agenda"
                    :aria-label="trans('portale.elenco.caselle')"
                    :card="caselle"
                    @scegli="scegliCasella"
                />

                <BarraDellElenco
                    :cerca="ricerca.testo.value"
                    :segnaposto="trans('portale.agenda.cerca')"
                    :ordine="ordine"
                    :opzioni-ordine="opzioniOrdine"
                    @update:cerca="ricerca.scrivi"
                    @update:ordine="scegliOrdine"
                />
            </template>

            <section data-riga="elenco">
                <div v-if="voci.length > 0" class="space-y-3">
                    <template v-for="gruppo in gruppi" :key="gruppo.chiave">
                        <p :data-mese="gruppo.chiave" class="px-1 pt-1 text-xs font-semibold text-muted-foreground">{{ gruppo.etichetta }}</p>
                        <SchedaDellaVoce v-for="voce in gruppo.voci" :key="voce.id" :voce="voce" @apri-rata="apriRata" />
                    </template>

                    <div v-if="ha_mesi_dopo || mostra_tutti_mesi" class="flex justify-center pt-1">
                        <button
                            type="button"
                            :data-azione="mostra_tutti_mesi ? 'mostra-meno' : 'mostra-dopo'"
                            :class="CLASSE_PULSANTE_CHIARO"
                            @click="mostraIMesiDopo(!mostra_tutti_mesi)"
                        >
                            {{
                                mostra_tutti_mesi
                                    ? trans('portale.agenda.azioni.mostra_meno')
                                    : transChoice('portale.agenda.mostra_dopo_quante', mesi_dopo ?? 0, { count: mesi_dopo ?? 0 })
                            }}
                        </button>
                    </div>
                </div>

                <VuotoDelPortale
                    v-else
                    :tono="vuoto.tono"
                    :titolo="vuoto.titolo"
                    :testo="vuoto.testo"
                    :azione="vuoto.azione"
                    @azione="azioneDalVuoto"
                >
                    <template #icona>
                        <component :is="vuoto.icona" />
                    </template>
                </VuotoDelPortale>
            </section>
        </div>

        <GuidaDellAgenda :open="guidaAperta" @update:open="guidaAperta = $event" />

        <EventDetailsDialog
            v-if="promemoriaAperto !== null"
            :is-open="finestraRataAperta"
            :evento="promemoriaAperto"
            portale
            @close="finestraRataAperta = false"
        />
    </PortaleLayout>
</template>
