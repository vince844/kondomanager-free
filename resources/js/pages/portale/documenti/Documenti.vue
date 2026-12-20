<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { trans, transChoice } from 'laravel-vue-i18n';
import { ArrowRight, BookOpen, FileText, Folder, Plus, Search } from 'lucide-vue-next';
import VuotoNellaScheda from '@/components/portale/VuotoNellaScheda.vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import RigaDellaScheda from '@/components/portale/casa/RigaDellaScheda.vue';
import MenuDelPalazzo from '@/components/portale/casa/MenuDelPalazzo.vue';
import GuidaDeiDocumenti from '@/components/portale/documenti/GuidaDeiDocumenti.vue';
import SchedaDelDocumento from '@/components/portale/documenti/SchedaDelDocumento.vue';
import AvvisoDelPortale from '@/components/portale/telaio/AvvisoDelPortale.vue';
import PortaleLayout from '@/layouts/PortaleLayout.vue';
import { useSceltaDelPalazzo } from '@/composables/useSceltaDelPalazzo';
import { pesoDelFile } from '@/lib/portale/bacheca';
import { classiDelBadge } from '@/lib/portale/casa';
import { etichettaStatoDocumento, etichettaTipoDocumento, parametriDeiDocumenti } from '@/lib/portale/documenti';
import { CLASSE_PULSANTE_CHIARO, CLASSE_PULSANTE_NERO } from '@/lib/portale/elenco';
import { giornoInItaliano } from '@/lib/portale/posizione';
import type { DocumentoDelPortale, PaginaDocumenti } from '@/types/portale';

const props = defineProps<PaginaDocumenti>();

const VISITA_RICERCA = {
    preserveScroll: true,
    preserveState: true,
    replace: true,
    only: ['cerca', 'risultati', 'nuovi', 'cartelle', 'totale_documenti'],
};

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
    () => props.scelto,
    () => {
        annullaTimer();
        testoCerca.value = props.cerca;
    },
);

watch(
    () => props.cerca,
    (valore) => {
        if (timerRicerca === null && valore !== testoCerca.value.trim()) {
            testoCerca.value = valore;
        }
    },
);

const nomePalazzoScelto = computed<string | null>(() => {
    if (props.palazzo) {
        return props.palazzo;
    }

    const trovato = props.palazzi.find((palazzo) => palazzo.id === props.scelto);

    return trovato?.nome ?? props.palazzi[0]?.nome ?? null;
});

const sottotitolo = computed<string | null>(() =>
    nomePalazzoScelto.value ? trans('portale.documenti.descrizione', { palazzo: nomePalazzoScelto.value }) : null,
);

const ricercaAttiva = computed(() => props.cerca.trim() !== '');
const mostraRicerca = computed(() => props.totale_documenti > 0 || ricercaAttiva.value);

// Il cambio di palazzo dal menu, col precaricamento di Inertia, come nella Casa e nella posizione (`useSceltaDelPalazzo`).
const { cambiaPalazzo, preparaPalazzo } = useSceltaDelPalazzo('user.categorie-documenti.index');

function scegliPalazzo(id: number): void {
    annullaTimer();
    cambiaPalazzo(id);
}

/**
 * «PDF · 23 KB» nel badge della riga; senza il peso solo «PDF». Un tuo documento non ancora uscito dice invece «Da approvare» o «Bozza», come il segno
 * della Coda 389 (19/12/2026): la riga ha un badge solo, e lo stato conta più del tipo.
 */
function badgeDelDocumento(documento: DocumentoDelPortale): string {
    const stato = etichettaStatoDocumento(documento.stato);
    if (stato) {
        return stato;
    }
    const tipo = etichettaTipoDocumento(documento.tipo);

    return documento.peso ? `${tipo} · ${pesoDelFile(documento.peso)}` : tipo;
}

function inviaRicerca(testo: string): void {
    router.get(
        route('user.categorie-documenti.index'),
        parametriDeiDocumenti({ condominio: props.scelto, cerca: testo }),
        VISITA_RICERCA,
    );
}

function onCercaInput(evento: Event): void {
    testoCerca.value = (evento.target as HTMLInputElement).value;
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
    <Head :title="trans('portale.documenti.titolo')" />

    <PortaleLayout :conteggi="conteggi_menu" :nome-palazzo="nomePalazzoScelto">

        <AvvisoDelPortale />

        <!-- La pagina dei documenti (Vincenzo, 19/12, decisione 1535, dalla 1533): senza titolo visibile, come la Casa; in alto la ricerca a
             sinistra, il menu del palazzo e «Guida» a destra; poi le cartelle come piccole schede dentro un'unica scheda, accanto ai nuovi,
             perché non si confondano con loro. -->
        <div class="space-y-5">
            <div data-riga="intestazione" class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2.5">
                <div class="sr-only">
                    <h1 data-campo="titolo">{{ trans('portale.documenti.titolo') }}</h1>
                    <span v-if="totale_documenti > 0" data-campo="quanti">{{ transChoice('portale.documenti.quanti_documenti', totale_documenti) }}</span>
                    <p v-if="sottotitolo">{{ sottotitolo }}</p>
                </div>

                <div v-if="mostraRicerca" class="relative w-full min-w-0 sm:w-[260px]">
                    <Search class="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
                    <input
                        :value="testoCerca"
                        type="search"
                        data-campo="cerca"
                        autocomplete="off"
                        :placeholder="trans('portale.documenti.cerca')"
                        :aria-label="trans('portale.documenti.cerca')"
                        class="h-8 w-full rounded-lg border border-border bg-card pr-2.5 pl-8 text-[13px] text-foreground shadow-2xs placeholder:text-muted-foreground focus:border-foreground focus:outline-none sm:h-[30px]"
                        @input="onCercaInput"
                    />
                </div>

                <!-- Al telefono la fila dei pulsanti viene prima della ricerca, con il palazzo su una riga sua: «Guida» sta dove sta nelle
                     altre pagine (Vincenzo, 19/12: «i pulsanti alla stessa distanza dalla barra del menu»). -->
                <div class="order-first ml-auto flex w-full flex-wrap items-center justify-end gap-2 sm:order-none sm:w-auto sm:flex-nowrap">
                    <div v-if="palazzi.length > 1" class="w-full min-w-0 sm:w-auto">
                        <MenuDelPalazzo :palazzi="palazzi" :scelto="scelto" @scelto="scegliPalazzo" @prepara="preparaPalazzo" />
                    </div>
                    <!-- «Carica documento» come «Nuova» della bacheca (tappa 16): solo a chi il server lo manda, anche con la pagina vuota. -->
                    <Link v-if="carica_href" :href="carica_href" data-azione="carica" :class="[CLASSE_PULSANTE_NERO, 'flex-1 px-3 sm:flex-none']">
                        <Plus class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>{{ trans('portale.documenti.azioni.carica') }}</span>
                    </Link>
                    <button type="button" data-azione="guida" :class="CLASSE_PULSANTE_NERO" @click="guidaAperta = true">
                        <BookOpen class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>{{ trans('portale.guida.pulsante') }}</span>
                    </button>
                </div>
            </div>

            <!-- La ricerca in tutte le cartelle: le schede della cartella, con la cartella di ogni documento nel piede. -->
            <section v-if="ricercaAttiva" data-riga="risultati" class="space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2 px-0.5">
                    <p class="text-sm font-semibold text-foreground tabular-nums">
                        {{ transChoice('portale.documenti.risultati_ricerca', risultati.length, { cerca: cerca.trim() }) }}
                    </p>
                    <button v-if="risultati.length > 0" type="button" data-azione="togli-ricerca" :class="CLASSE_PULSANTE_CHIARO" @click="togliRicerca">
                        {{ trans('portale.documenti.azioni.togli_cerca') }}
                    </button>
                </div>

                <SchedaDelDocumento v-for="documento in risultati" :key="documento.id" :documento="documento" mostra-cartella />

                <div v-if="risultati.length === 0" data-vuoto class="flex rounded-xl border border-border bg-card">
                    <VuotoNellaScheda
                        :icona="Search"
                        :titolo="trans('portale.documenti.vuoti.ricerca_titolo', { cerca: cerca.trim() })"
                        :testo="trans('portale.documenti.vuoti.ricerca_testo')"
                    >
                        <button type="button" data-azione="vuoto" :class="CLASSE_PULSANTE_CHIARO" @click="togliRicerca">
                            {{ trans('portale.documenti.azioni.togli_cerca') }}
                        </button>
                    </VuotoNellaScheda>
                </div>
            </section>

            <div
                v-else-if="cartelle.length > 0"
                :class="['grid grid-cols-1 items-start gap-4', nuovi.length > 0 ? 'lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]' : '']"
            >
                <section data-riga="cartelle" class="min-w-0 overflow-hidden rounded-xl border border-border bg-card shadow-2xs">
                    <div class="flex items-start justify-between gap-3 border-b border-border/60 px-5 pt-4 pb-3">
                        <div class="min-w-0">
                            <h2 class="text-[15px] font-semibold text-foreground">{{ trans('portale.documenti.cartelle_titolo') }}</h2>
                            <p v-if="sottotitolo" class="mt-0.5 text-xs text-muted-foreground">{{ sottotitolo }}</p>
                        </div>
                        <span
                            data-campo="quante-cartelle"
                            class="inline-flex h-5 min-w-5 shrink-0 items-center justify-center rounded-md border border-border bg-muted/60 px-1.5 text-xs font-semibold text-foreground/80 tabular-nums"
                        >
                            <span aria-hidden="true">{{ cartelle.length }}</span>
                            <span class="sr-only">{{ transChoice('portale.documenti.quante_cartelle', cartelle.length) }}</span>
                        </span>
                    </div>

                    <!-- Una piccola scheda per cartella: in alto l'icona, il nome e i nuovi, sotto la descrizione, in fondo quanti documenti e la
                         freccia. Inertia precarica la cartella al passaggio del mouse. -->
                    <div
                        data-elenco="cartelle"
                        :class="['grid grid-cols-1 gap-2.5 p-4 min-[460px]:grid-cols-2 md:grid-cols-3', nuovi.length > 0 ? '' : 'xl:grid-cols-4']"
                    >
                        <Link
                            v-for="cartella in cartelle"
                            :key="cartella.id"
                            :href="cartella.href"
                            prefetch
                            :data-cartella="cartella.id"
                            :title="cartella.nome"
                            class="group flex min-w-0 flex-col overflow-hidden rounded-lg border border-border bg-card transition-colors hover:border-foreground/20 hover:bg-muted/30 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-foreground"
                        >
                            <!-- Forma A (decisione 1538): l'icona, il nome su una riga con i puntini (intero al passaggio del mouse) e il «nuovo» accanto;
                                 sotto la descrizione; nel piede, dopo una riga sottile, quanti documenti. -->
                            <div class="px-3 pt-3 pb-2.5">
                                <div class="flex min-w-0 items-center gap-2">
                                    <span aria-hidden="true" class="flex size-[26px] shrink-0 items-center justify-center rounded-[7px] bg-muted text-muted-foreground">
                                        <Folder class="size-3.5" />
                                    </span>
                                    <p data-campo="titolo" class="min-w-0 flex-1 truncate text-[13px] font-semibold text-foreground">{{ cartella.nome }}</p>
                                    <span
                                        v-if="cartella.nuovi > 0"
                                        data-campo="badge"
                                        :class="['inline-flex h-5 shrink-0 items-center rounded-md border px-1.5 text-xs font-medium whitespace-nowrap', classiDelBadge('informazione')]"
                                    >
                                        {{ transChoice('portale.documenti.quanti_nuovi', cartella.nuovi) }}
                                    </span>
                                </div>
                                <p v-if="cartella.descrizione" data-campo="descrizione" class="mt-1.5 line-clamp-2 text-xs leading-snug text-muted-foreground">
                                    {{ cartella.descrizione }}
                                </p>
                            </div>
                            <div class="mt-auto flex items-center justify-between gap-2 border-t border-border/60 px-3 py-2 text-xs text-muted-foreground tabular-nums">
                                <span data-campo="quanti">{{ transChoice('portale.documenti.quanti_documenti', cartella.documenti) }}</span>
                                <ArrowRight
                                    class="size-3.5 shrink-0 transition-transform group-hover:translate-x-0.5 group-hover:text-foreground"
                                    aria-hidden="true"
                                />
                            </div>
                        </Link>
                    </div>
                </section>

                <section v-if="nuovi.length > 0" data-riga="nuovi" class="min-w-0 overflow-hidden rounded-xl border border-border bg-card shadow-2xs">
                    <div class="border-b border-border/60 px-5 pt-4 pb-3">
                        <h2 class="text-[15px] font-semibold text-foreground">{{ trans('portale.documenti.nuovi_titolo') }}</h2>
                        <p class="mt-0.5 text-xs text-muted-foreground">{{ trans('portale.documenti.nuovi_sottotitolo') }}</p>
                    </div>
                    <div class="flex flex-col divide-y divide-border/60">
                        <RigaDellaScheda
                            v-for="documento in nuovi"
                            :key="documento.id"
                            :data-documento-nuovo="documento.id"
                            :icona="FileText"
                            :titolo="documento.nome"
                            :badge="badgeDelDocumento(documento)"
                            :dettagli="[documento.cartella_nome, giornoInItaliano(documento.caricato_il)]"
                            :href="documento.scarica_url"
                            scarica
                        />
                    </div>
                </section>
            </div>

            <section v-else data-vuoto class="flex rounded-xl border border-border bg-card">
                <VuotoNellaScheda
                    :icona="Folder"
                    :titolo="trans('portale.documenti.vuoti.nessuno_titolo')"
                    :testo="trans('portale.documenti.vuoti.nessuno_testo', { palazzo: nomePalazzoScelto ?? '' })"
                />
            </section>
        </div>

        <GuidaDeiDocumenti :open="guidaAperta" @update:open="guidaAperta = $event" />
    </PortaleLayout>
</template>
