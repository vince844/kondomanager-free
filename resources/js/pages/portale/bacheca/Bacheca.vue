<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La bacheca del portale (tappa 14, bozza D): le caselle «Tutte · Da leggere · Da confermare · Urgenti», la barra con la ricerca, la priorità
 * e l'ordine, poi le schede in un elenco solo, con quelle in evidenza in testa (scelta 1). La casella «Urgenti» e «Urgenti» del menu della
 * priorità sono la stessa scelta (scelta 2). I numeri delle caselle li conta il server: l'elenco arriva dieci alla volta.
 */
import { Head, Link, router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { BookOpen, Check, Megaphone, Plus, Search } from 'lucide-vue-next';
import { type Component, computed, ref } from 'vue';
import CardNumeriElenco from '@/components/moderazione/CardNumeriElenco.vue';
import MenuDelPalazzo from '@/components/portale/casa/MenuDelPalazzo.vue';
import VuotoDelPortale from '@/components/portale/VuotoDelPortale.vue';
import GuidaDellaBacheca from '@/components/portale/bacheca/GuidaDellaBacheca.vue';
import SchedaDellaComunicazione from '@/components/portale/bacheca/SchedaDellaComunicazione.vue';
import BarraDellElenco from '@/components/portale/elenco/BarraDellElenco.vue';
import AvvisoDelPortale from '@/components/portale/telaio/AvvisoDelPortale.vue';
import PortaleLayout from '@/layouts/PortaleLayout.vue';
import { parametriDellaBacheca } from '@/lib/portale/bacheca';
import {
    CLASSE_PULSANTE_CHIARO,
    CLASSE_PULSANTE_NERO,
    caselleDellElenco,
    opzioniDelMenu,
    ricercaDellElenco,
} from '@/lib/portale/elenco';
import type { FiltroDellaBacheca, OrdineDellaBacheca, PaginaBacheca, PrioritaDellaBacheca } from '@/types/portale';
import { pallinoDelTono } from '@/lib/portale/posizione';
import { useSceltaDelPalazzo } from '@/composables/useSceltaDelPalazzo';

const props = defineProps<PaginaBacheca>();

const VISITA_FILTRI = {
    preserveScroll: true,
    preserveState: true,
    replace: true,
    only: ['comunicazioni', 'filtro', 'cerca', 'priorita', 'ordine', 'conteggi', 'precedenti_url'],
};

const guidaAperta = ref(false);

interface Scelte {
    filtro: FiltroDellaBacheca;
    cerca: string;
    priorita: PrioritaDellaBacheca | null;
    ordine: OrdineDellaBacheca;
}

function visita(cambi: Partial<Scelte>): void {
    const scelte: Scelte = {
        filtro: props.filtro,
        cerca: ricerca.testo.value,
        priorita: props.priorita ?? null,
        ordine: props.ordine ?? 'recenti',
        ...cambi,
    };
    router.get(
        route('user.comunicazioni.index'),
        parametriDellaBacheca(props.scelto, scelte.filtro, scelte.cerca, scelte.priorita, scelte.ordine) as unknown as Record<string, string | number>,
        VISITA_FILTRI,
    );
}

const ricerca = ricercaDellElenco(
    () => props.cerca,
    (cerca) => visita({ cerca }),
);

const nomePalazzoScelto = computed<string | null>(() => {
    const trovato = props.palazzi.find((palazzo) => palazzo.id === props.scelto);

    return trovato?.nome ?? props.palazzi[0]?.nome ?? null;
});

const sottotitolo = computed<string | null>(() =>
    nomePalazzoScelto.value ? trans('portale.bacheca.descrizione', { palazzo: nomePalazzoScelto.value }) : null,
);

const priorita = computed<PrioritaDellaBacheca | null>(() => props.priorita ?? null);

// Le caselle e la ricerca ci sono sempre, anche con la bacheca vuota, come nelle segnalazioni (decisione 1538 (8)).
const mostraFiltri = computed(() => true);

const caselle = computed(() =>
    caselleDellElenco(
        [
            { chiave: 'tutte', etichetta: trans('portale.bacheca.caselle.tutte'), numero: props.conteggi.tutte, pallino: pallinoDelTono('tutte'), attiva: props.filtro === 'tutte' && priorita.value === null },
            ...(props.conteggi.nuove !== null
                ? [{ chiave: 'nuove', etichetta: trans('portale.bacheca.caselle.da_leggere'), numero: props.conteggi.nuove, pallino: pallinoDelTono('informazione'), attiva: props.filtro === 'nuove' }]
                : []),
            { chiave: 'da_confermare', etichetta: trans('portale.bacheca.caselle.da_confermare'), numero: props.conteggi.da_confermare, pallino: pallinoDelTono('neutro'), attiva: props.filtro === 'da_confermare' },
            { chiave: 'urgenti', etichetta: trans('portale.bacheca.caselle.urgenti'), numero: props.conteggi.urgenti ?? 0, pallino: pallinoDelTono('critico'), attiva: priorita.value === 'urgente' },
        ],
        'tutte',
    ),
);

function scegliCasella(chiave: string): void {
    ricerca.ferma();
    if (chiave === 'tutte') {
        visita({ filtro: 'tutte', priorita: null });
    } else if (chiave === 'urgenti') {
        visita({ priorita: priorita.value === 'urgente' ? null : 'urgente' });
    } else {
        visita({ filtro: props.filtro === chiave ? 'tutte' : (chiave as FiltroDellaBacheca) });
    }
}

const menuPriorita = computed(() => ({
    valore: priorita.value,
    opzioni: [
        { value: 'urgente', label: trans('portale.bacheca.menu_priorita.urgente'), dot: pallinoDelTono('critico') },
        { value: 'importante', label: trans('portale.bacheca.menu_priorita.importante'), dot: pallinoDelTono('attenzione') },
    ],
    segnaposto: trans('portale.bacheca.menu_priorita.tutte'),
    ariaLabel: trans('portale.bacheca.menu_priorita.aria'),
}));

const opzioniOrdine = computed(() => opzioniDelMenu(['recenti', 'vecchie'], 'portale.bacheca.ordine'));

function scegliPriorita(valore: string | null): void {
    ricerca.ferma();
    visita({ priorita: (valore as PrioritaDellaBacheca | null) ?? null });
}

function scegliOrdine(valore: string): void {
    ricerca.ferma();
    visita({ ordine: valore as OrdineDellaBacheca });
}

interface ConfigurazioneVuoto {
    tono: 'neutro' | 'positivo';
    icona: Component;
    titolo: string;
    testo: string;
    azione: { etichetta: string; href?: string | null } | null;
}

const vuoto = computed<ConfigurazioneVuoto>(() => {
    const cercata = props.cerca.trim();
    if (cercata !== '') {
        return {
            tono: 'neutro',
            icona: Search,
            titolo: trans('portale.bacheca.vuoti.ricerca_titolo', { cerca: cercata }),
            testo: trans('portale.bacheca.vuoti.ricerca_testo'),
            azione: { etichetta: trans('portale.bacheca.vuoti.togli_ricerca') },
        };
    }

    if (props.filtro === 'da_confermare' || props.filtro === 'nuove') {
        const chiave = props.filtro === 'da_confermare' ? 'da_confermare' : 'nuove';
        return {
            tono: 'positivo',
            icona: Check,
            titolo: trans(`portale.bacheca.vuoti.${chiave}_titolo`),
            testo: trans(`portale.bacheca.vuoti.${chiave}_testo`),
            azione: { etichetta: trans('portale.bacheca.vuoti.mostra_tutte') },
        };
    }

    if (priorita.value !== null) {
        const chiave = priorita.value === 'urgente' ? 'urgenti' : 'importanti';
        return {
            tono: 'positivo',
            icona: Check,
            titolo: trans(`portale.bacheca.vuoti.${chiave}_titolo`),
            testo: trans(`portale.bacheca.vuoti.${chiave}_testo`),
            azione: { etichetta: trans('portale.bacheca.vuoti.mostra_tutte') },
        };
    }

    return {
        tono: 'neutro',
        icona: Megaphone,
        titolo: trans('portale.bacheca.vuoti.nessuna_titolo'),
        testo: trans('portale.bacheca.vuoti.nessuna_testo', { palazzo: nomePalazzoScelto.value ?? '' }),
        // Come il vuoto delle segnalazioni (decisione 1538 (8)): solo icona, titolo e frase, senza «Scegli gli avvisi per email» e senza
        // la riga dell'altro palazzo.
        azione: null,
    };
});

// Il cambio di palazzo dal menu, col precaricamento di Inertia, come nella Casa, nella posizione e nei documenti (`useSceltaDelPalazzo`).
const { cambiaPalazzo, preparaPalazzo } = useSceltaDelPalazzo('user.comunicazioni.index');

function scegliPalazzo(id: number): void {
    ricerca.ferma();
    cambiaPalazzo(id);
}

function mostraTutte(): void {
    ricerca.ferma();
    ricerca.testo.value = '';
    visita({ filtro: 'tutte', priorita: null, cerca: '' });
}

function caricaPrecedenti(): void {
    if (!props.precedenti_url) {
        return;
    }

    router.get(props.precedenti_url, {}, { preserveScroll: true, preserveState: true, only: ['comunicazioni', 'precedenti_url'] });
}
</script>

<template>
    <Head :title="trans('portale.bacheca.titolo')" />

    <PortaleLayout :conteggi="conteggi_menu" :nome-palazzo="nomePalazzoScelto">
        <AvvisoDelPortale />

        <div class="space-y-5">
            <div data-riga="intestazione" class="flex flex-wrap items-center justify-end gap-2">
                <div class="sr-only">
                    <h1 data-campo="titolo">{{ trans('portale.bacheca.titolo') }}</h1>
                    <p v-if="sottotitolo">{{ sottotitolo }}</p>
                </div>
                <div v-if="palazzi.length > 1" class="w-full min-w-0 sm:w-auto">
                    <MenuDelPalazzo :palazzi="palazzi" :scelto="scelto" @scelto="scegliPalazzo" @prepara="preparaPalazzo" />
                </div>
                <Link v-if="nuova_href" :href="nuova_href" data-azione="nuova" :class="[CLASSE_PULSANTE_NERO, 'flex-1 px-3 sm:flex-none']">
                    <Plus class="size-3.5 shrink-0" aria-hidden="true" />
                    <span>{{ trans('portale.bacheca.azioni.nuova') }}</span>
                </Link>
                <button type="button" data-azione="guida" :class="CLASSE_PULSANTE_NERO" @click="guidaAperta = true">
                    <BookOpen class="size-3.5 shrink-0" aria-hidden="true" />
                    <span>{{ trans('portale.guida.pulsante') }}</span>
                </button>
            </div>

            <template v-if="mostraFiltri">
                <CardNumeriElenco
                    data-riga="filtri"
                    nome="bacheca"
                    :aria-label="trans('portale.elenco.caselle')"
                    :card="caselle"
                    @scegli="scegliCasella"
                />

                <BarraDellElenco
                    :cerca="ricerca.testo.value"
                    :segnaposto="trans('portale.bacheca.cerca_elenco')"
                    :ordine="ordine ?? 'recenti'"
                    :opzioni-ordine="opzioniOrdine"
                    :menu="menuPriorita"
                    @update:cerca="ricerca.scrivi"
                    @update:ordine="scegliOrdine"
                    @update:menu="scegliPriorita"
                />
            </template>

            <section data-riga="elenco">
                <div v-if="comunicazioni.length > 0" class="space-y-3">
                    <SchedaDellaComunicazione
                        v-for="comunicazione in comunicazioni"
                        :key="comunicazione.id"
                        :comunicazione="comunicazione"
                        :oggi="oggi ?? ''"
                    />

                    <div v-if="precedenti_url" class="flex justify-center pt-1">
                        <button type="button" data-azione="precedenti" :class="CLASSE_PULSANTE_CHIARO" @click="caricaPrecedenti">
                            {{ trans('portale.bacheca.azioni.precedenti') }}
                        </button>
                    </div>
                </div>

                <VuotoDelPortale
                    v-else
                    :tono="vuoto.tono"
                    :titolo="vuoto.titolo"
                    :testo="vuoto.testo"
                    :azione="vuoto.azione"
                    @azione="mostraTutte"
                >
                    <template #icona>
                        <component :is="vuoto.icona" />
                    </template>
                </VuotoDelPortale>
            </section>
        </div>

        <GuidaDellaBacheca :open="guidaAperta" @update:open="guidaAperta = $event" />
    </PortaleLayout>
</template>
