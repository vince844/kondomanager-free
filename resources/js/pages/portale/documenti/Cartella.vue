<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { trans, transChoice } from 'laravel-vue-i18n';
import { Folder, Plus, Search } from 'lucide-vue-next';
import VuotoNellaScheda from '@/components/portale/VuotoNellaScheda.vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import BarraDelDettaglio from '@/components/portale/dettaglio/BarraDelDettaglio.vue';
import GuidaDeiDocumenti from '@/components/portale/documenti/GuidaDeiDocumenti.vue';
import SchedaDelDocumento from '@/components/portale/documenti/SchedaDelDocumento.vue';
import BarraDellElenco from '@/components/portale/elenco/BarraDellElenco.vue';
import AvvisoDelPortale from '@/components/portale/telaio/AvvisoDelPortale.vue';
import PortaleLayout from '@/layouts/PortaleLayout.vue';
import { CLASSE_PULSANTE_CHIARO, CLASSE_PULSANTE_NERO, opzioniDelMenu } from '@/lib/portale/elenco';
import { documentiInOrdine as inOrdine } from '@/lib/portale/documenti';
import type { OrdineDeiDocumenti } from '@/lib/portale/documenti';
import type { PaginaCartellaDocumenti } from '@/types/portale';

const props = defineProps<PaginaCartellaDocumenti>();

const guidaAperta = ref(false);
const testoCerca = ref(props.cerca);
let timerRicerca: ReturnType<typeof setTimeout> | null = null;

function annullaTimer(): void {
    if (timerRicerca !== null) {
        clearTimeout(timerRicerca);
        timerRicerca = null;
    }
}

onBeforeUnmount(annullaTimer);

watch(
    () => props.cerca,
    (valore) => {
        if (timerRicerca === null && valore !== testoCerca.value.trim()) {
            testoCerca.value = valore;
        }
    },
);

const ricercaAttiva = computed(() => props.cerca.trim() !== '');

// L'ordine si sceglie nella pagina: la cartella ha già tutti i suoi documenti, non serve chiederli di nuovo al server.
const ordine = ref<OrdineDeiDocumenti>('recenti');
const opzioniOrdine = computed(() => opzioniDelMenu(['recenti', 'vecchi', 'nome'], 'portale.documenti.ordine'));
const documentiInOrdine = computed(() => inOrdine(props.documenti, ordine.value));
const mostraRicerca = computed(() => props.documenti.length > 0 || ricercaAttiva.value);

function inviaRicerca(testo: string): void {
    const cercata = testo.trim();
    router.get(
        route('user.categorie-documenti.show', props.cartella.id),
        cercata !== '' ? { cerca: cercata } : {},
        {
            preserveScroll: true,
            preserveState: true,
            replace: true,
            only: ['cerca', 'documenti'],
        },
    );
}

function scriviRicerca(testo: string): void {
    testoCerca.value = testo;
    annullaTimer();
    timerRicerca = setTimeout(() => {
        timerRicerca = null;
        inviaRicerca(testoCerca.value);
    }, 250);
}

function togliRicerca(): void {
    annullaTimer();
    testoCerca.value = '';
    inviaRicerca('');
}
</script>

<template>
    <Head :title="cartella.nome" />

    <PortaleLayout :conteggi="conteggi_menu" :nome-palazzo="palazzo">

        <AvvisoDelPortale />

        <!-- La cartella con la testata 2a, come la comunicazione e la segnalazione (Vincenzo, 19/12, decisione 1535): in alto il ritorno ai
             documenti e «Guida»; poi una scheda con il nome, la descrizione e il numero dei documenti su una riga (senza l'icona, come i dettagli: Vincenzo, 19/12), e sotto, nella stessa
             scheda, la ricerca e l'ordine; poi una scheda per documento. -->
        <div class="space-y-5">
            <!-- «Carica documento» con questa cartella già scelta nel modulo (tappa 16), solo a chi il server lo manda. -->
            <BarraDelDettaglio
                :torna-href="documenti_href"
                :torna-testo="trans('portale.documenti.azioni.torna')"
                torna-azione="torna-documenti"
                @guida="guidaAperta = true"
            >
                <Link v-if="carica_href" :href="carica_href" data-azione="carica" :class="CLASSE_PULSANTE_NERO">
                    <Plus class="size-3.5 shrink-0" aria-hidden="true" />
                    <span>{{ trans('portale.documenti.azioni.carica') }}</span>
                </Link>
            </BarraDelDettaglio>

            <section data-riga="testata" class="overflow-hidden rounded-xl border border-border bg-card shadow-2xs">
                <div class="flex items-baseline gap-3 px-5 py-4">
                    <div class="min-w-0 flex-1">
                        <h1 data-campo="titolo" class="truncate text-[17px] font-semibold text-foreground">{{ cartella.nome }}</h1>
                        <p v-if="cartella.descrizione" data-campo="descrizione" class="mt-0.5 text-[13px] text-muted-foreground">
                            {{ cartella.descrizione }}
                        </p>
                    </div>
                    <div data-campo="quanti" class="shrink-0 text-[13px] whitespace-nowrap text-muted-foreground">
                        <span aria-hidden="true" class="font-semibold text-foreground tabular-nums">{{ documenti.length }}</span>
                        <span aria-hidden="true">{{ ' ' + transChoice('portale.documenti.parola_documenti', documenti.length) }}</span>
                        <span class="sr-only">{{ transChoice('portale.documenti.quanti_documenti', documenti.length) }}</span>
                    </div>
                </div>

                <BarraDellElenco
                    v-if="mostraRicerca"
                    dentro
                    :cerca="testoCerca"
                    :segnaposto="trans('portale.documenti.cerca_cartella')"
                    :ordine="ordine"
                    :opzioni-ordine="opzioniOrdine"
                    @update:cerca="scriviRicerca"
                    @update:ordine="ordine = $event as OrdineDeiDocumenti"
                />
            </section>

            <section data-riga="elenco">
                <div v-if="documenti.length > 0" class="space-y-3">
                    <SchedaDelDocumento v-for="documento in documentiInOrdine" :key="documento.id" :documento="documento" />
                </div>

                <div v-else data-vuoto class="flex rounded-xl border border-border bg-card">
                    <VuotoNellaScheda
                        :icona="ricercaAttiva ? Search : Folder"
                        :titolo="
                            ricercaAttiva
                                ? trans('portale.documenti.vuoti.ricerca_titolo', { cerca: cerca.trim() })
                                : trans('portale.documenti.vuoti.cartella_titolo')
                        "
                        :testo="ricercaAttiva ? trans('portale.documenti.vuoti.ricerca_testo') : trans('portale.documenti.vuoti.cartella_testo')"
                    >
                        <button v-if="ricercaAttiva" type="button" data-azione="vuoto" :class="CLASSE_PULSANTE_CHIARO" @click="togliRicerca">
                            {{ trans('portale.documenti.azioni.togli_cerca') }}
                        </button>
                    </VuotoNellaScheda>
                </div>
            </section>
        </div>

        <GuidaDeiDocumenti :open="guidaAperta" @update:open="guidaAperta = $event" />
    </PortaleLayout>
</template>
