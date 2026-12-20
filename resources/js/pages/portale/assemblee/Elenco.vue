<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Le assemblee del portale (tappa 15, bozza approvata, decisione 1521): in alto a destra il menu del palazzo e «Guida», le caselle «In arrivo · Chiuse ·
 * Tutte» (la pagina si apre su «Tutte»), la barra con la ricerca per argomento e l'ordine, poi le assemblee in arrivo, aperte, e le altre divise per
 * anno come i mesi dell'agenda. I numeri li conta il server, con la ricerca; un'assemblea compare solo se lo studio l'ha messa nel portale.
 */
import { Head, router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { BookOpen, CalendarDays, Search } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import CardNumeriElenco from '@/components/moderazione/CardNumeriElenco.vue';
import GuidaDelleAssemblee from '@/components/portale/assemblee/GuidaDelleAssemblee.vue';
import SchedaDellAssemblea from '@/components/portale/assemblee/SchedaDellAssemblea.vue';
import SchedaInArrivo from '@/components/portale/assemblee/SchedaInArrivo.vue';
import MenuDelPalazzo from '@/components/portale/casa/MenuDelPalazzo.vue';
import BarraDellElenco from '@/components/portale/elenco/BarraDellElenco.vue';
import AvvisoDelPortale from '@/components/portale/telaio/AvvisoDelPortale.vue';
import VuotoDelPortale from '@/components/portale/VuotoDelPortale.vue';
import { useSceltaDelPalazzo } from '@/composables/useSceltaDelPalazzo';
import PortaleLayout from '@/layouts/PortaleLayout.vue';
import { parametriDelleAssemblee } from '@/lib/portale/assemblee';
import { CLASSE_PULSANTE_NERO, caselleDellElenco, opzioniDelMenu, ricercaDellElenco } from '@/lib/portale/elenco';
import { pallinoDelTono } from '@/lib/portale/posizione';
import type { FiltriDelleAssemblee, FiltroDelleAssemblee, OrdineDelleAssemblee, PaginaAssemblee } from '@/types/portale';

const props = defineProps<PaginaAssemblee>();

const VISITA_FILTRI = { preserveScroll: true, preserveState: true, replace: true, only: ['filtri', 'numeri', 'in_arrivo', 'anni'] };

const guidaAperta = ref(false);

const ordine = computed<OrdineDelleAssemblee>(() => props.filtri.ordine ?? 'recenti');

function visita(cambi: Partial<FiltriDelleAssemblee>): void {
    const filtri: FiltriDelleAssemblee = { ...props.filtri, cerca: ricerca.testo.value, ordine: ordine.value, ...cambi };
    router.get(route('user.assemblee.index'), parametriDelleAssemblee(props.scelto, filtri), VISITA_FILTRI);
}

const ricerca = ricercaDellElenco(
    () => props.filtri.cerca,
    (cerca) => visita({ cerca }),
);

const PALLINI: Record<FiltroDelleAssemblee, string> = {
    in_arrivo: pallinoDelTono('positivo'),
    chiuse: pallinoDelTono('neutro'),
    tutte: pallinoDelTono('tutte'),
};

const caselle = computed(() =>
    caselleDellElenco(
        (['in_arrivo', 'chiuse', 'tutte'] as FiltroDelleAssemblee[]).map((filtro) => ({
            chiave: filtro,
            etichetta: trans(`portale.assemblee.caselle.${filtro}`),
            numero: props.numeri[filtro] ?? 0,
            pallino: PALLINI[filtro],
            attiva: props.filtri.filtro === filtro,
        })),
        'tutte',
    ),
);

const opzioniOrdine = computed(() => opzioniDelMenu(['recenti', 'vecchie'], 'portale.assemblee.ordine'));

function scegliCasella(filtro: string): void {
    ricerca.ferma();
    // Un clic sulla casella accesa la spegne: si torna a «Tutte».
    visita({ filtro: props.filtri.filtro === filtro ? 'tutte' : (filtro as FiltroDelleAssemblee) });
}

function scegliOrdine(valore: string): void {
    ricerca.ferma();
    visita({ ordine: valore as OrdineDelleAssemblee });
}

function mostraTutte(): void {
    ricerca.ferma();
    ricerca.testo.value = '';
    visita({ filtro: 'tutte', cerca: '' });
}

// Il cambio di palazzo dal menu, col precaricamento di Inertia, come nelle altre pagine del portale (`useSceltaDelPalazzo`).
const { cambiaPalazzo, preparaPalazzo } = useSceltaDelPalazzo('user.assemblee.index');

function scegliPalazzo(id: number): void {
    ricerca.ferma();
    cambiaPalazzo(id);
}

const haRighe = computed(() => props.in_arrivo.length > 0 || props.anni.some((anno) => anno.assemblee.length > 0));

const vuoto = computed(() => {
    const cerca = props.filtri.cerca.trim();
    if (cerca !== '') {
        return {
            icona: Search,
            titolo: trans('portale.assemblee.vuoti.cerca_titolo', { cerca }),
            testo: trans('portale.assemblee.vuoti.cerca_testo'),
            azione: { etichetta: trans('portale.assemblee.vuoti.togli_ricerca') },
        };
    }
    if (props.filtri.filtro !== 'tutte') {
        return {
            icona: CalendarDays,
            titolo: trans(`portale.assemblee.vuoti.${props.filtri.filtro}_titolo`),
            testo: trans(`portale.assemblee.vuoti.${props.filtri.filtro}_testo`),
            azione: props.numeri.tutte > 0 ? { etichetta: trans('portale.assemblee.vuoti.mostra_tutte') } : null,
        };
    }

    return {
        icona: CalendarDays,
        titolo: trans('portale.assemblee.vuoto_titolo'),
        // «Il tuo condominio», come la bacheca, l'agenda e i documenti: senza palazzo il nome vuoto lasciava «Le assemblee del che…» (tappa 16).
        testo: trans('portale.assemblee.vuoti.tutte_testo'),
        azione: null,
    };
});
</script>

<template>
    <Head :title="trans('portale.assemblee.titolo')" />

    <PortaleLayout :conteggi="conteggi" :nome-palazzo="palazzo">
        <AvvisoDelPortale />

        <div class="space-y-5">
            <div data-riga="intestazione" class="flex flex-wrap items-center justify-end gap-2">
                <div class="sr-only">
                    <h1 data-campo="titolo">{{ trans('portale.assemblee.titolo') }}</h1>
                    <p v-if="palazzo">{{ trans('portale.assemblee.sottotitolo', { palazzo }) }}</p>
                </div>
                <div v-if="palazzi.length > 1" class="w-full min-w-0 sm:w-auto">
                    <MenuDelPalazzo :palazzi="palazzi" :scelto="scelto" @scelto="scegliPalazzo" @prepara="preparaPalazzo" />
                </div>
                <button type="button" data-azione="guida" :class="CLASSE_PULSANTE_NERO" @click="guidaAperta = true">
                    <BookOpen class="size-3.5 shrink-0" aria-hidden="true" />
                    <span>{{ trans('portale.guida.pulsante') }}</span>
                </button>
            </div>

            <CardNumeriElenco
                data-riga="filtri"
                nome="assemblee"
                :aria-label="trans('portale.elenco.caselle')"
                :card="caselle"
                @scegli="scegliCasella"
            />

            <BarraDellElenco
                :cerca="ricerca.testo.value"
                :segnaposto="trans('portale.assemblee.cerca_elenco')"
                :ordine="ordine"
                :opzioni-ordine="opzioniOrdine"
                @update:cerca="ricerca.scrivi"
                @update:ordine="scegliOrdine"
            />

            <section data-riga="elenco">
                <div v-if="haRighe" class="space-y-3">
                    <SchedaInArrivo v-for="assemblea in in_arrivo" :key="assemblea.id" :assemblea="assemblea" :oggi="oggi" />

                    <template v-for="gruppo in anni" :key="gruppo.anno">
                        <template v-if="gruppo.assemblee.length > 0">
                            <p :data-anno="gruppo.anno" class="px-1 pt-1 text-xs font-semibold text-muted-foreground">{{ gruppo.anno }}</p>
                            <SchedaDellAssemblea v-for="assemblea in gruppo.assemblee" :key="assemblea.id" :assemblea="assemblea" :oggi="oggi" />
                        </template>
                    </template>
                </div>

                <VuotoDelPortale v-else tono="neutro" :titolo="vuoto.titolo" :testo="vuoto.testo" :azione="vuoto.azione" @azione="mostraTutte">
                    <template #icona>
                        <component :is="vuoto.icona" />
                    </template>
                </VuotoDelPortale>
            </section>
        </div>

        <GuidaDelleAssemblee :open="guidaAperta" @update:open="guidaAperta = $event" />
    </PortaleLayout>
</template>
