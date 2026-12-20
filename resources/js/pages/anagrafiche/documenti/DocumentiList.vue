<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La scheda «Documenti» di un'anagrafica.
 *
 * Qui stanno i documenti **della persona** — la copia del documento d'identità, una delega per
 * l'assemblea, un contratto d'affitto — cioè quelli che l'amministratore archivia sulla sua scheda.
 *
 * La ricerca filtra sul server con il parametro `name` di `AnagraficaDocumentoIndexRequest`, torna
 * alla prima pagina e mantiene le righe per pagina.
 */
import { computed, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { watchDebounced } from '@vueuse/core';
import { Inbox, Search, UploadCloud, X } from 'lucide-vue-next';
import Alert from '@/components/Alert.vue';
import CardDocumentoPersona from '@/components/anagrafiche/CardDocumentoPersona.vue';
import AzioniInBloccoDocumentiScheda from '@/components/documenti/AzioniInBloccoDocumentiScheda.vue';
import GuidaAnagraficheStudio from '@/components/anagrafiche/GuidaAnagraficheStudio.vue';
import TestaSchedaAnagrafica from '@/components/anagrafiche/TestaSchedaAnagrafica.vue';
import BarraPaginazioneElenco from '@/components/BarraPaginazioneElenco.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import BarraSceltaElenco from '@/components/moderazione/BarraSceltaElenco.vue';
import CasellaTuttiElenco from '@/components/moderazione/CasellaTuttiElenco.vue';
import { usePermission } from '@/composables/permissions';
import { useSceltaElenco } from '@/composables/useSceltaElenco';
import { useConfermaEliminazione } from '@/composables/useConfermaEliminazione';
import { Permission } from '@/enums/Permission';
import AnagraficaLayout from '@/layouts/anagrafiche/AnagraficaLayout.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import type { Documento } from '@/types/documenti';
import type { Flash } from '@/types/flash';
import type { PaginationMeta } from '@/types/pagination';

interface FiltriDocumenti {
  name?: string | null;
}

const props = withDefaults(
  defineProps<{
    anagrafica: {
      id: number;
      nome: string;
      codice_fiscale?: string | null;
      condomini?: Array<{ id: number; nome: string }> | null;
    };
    documenti: Documento[];
    meta: PaginationMeta;
    limiteFile: string;
    filters?: FiltriDocumenti;
  }>(),
  {
    filters: () => ({}),
  },
);

const { generateRoute, hasPermission } = usePermission();

// L'elenco si legge con la scheda della persona («Visualizza anagrafiche»); caricare, modificare ed eliminare un suo
// documento chiedono «Modifica anagrafiche», come il modulo della persona (`AnagraficaPolicy::update`, Coda 402): senza
// il permesso i comandi non compaiono.
const puoModificare = computed(() => hasPermission([Permission.EDIT_ANAGRAFICHE]));

const page = usePage<{ flash: { message?: Flash }; filters?: FiltriDocumenti }>();
const flashMessage = computed(() => page.props.flash.message);

const breadcrumbs: BreadcrumbItem[] = [];
const guidaAperta = ref(false);

function leggiFiltroNome(): string {
  const daProp = props.filters?.name;
  if (typeof daProp === 'string') return daProp;
  const daPagina = page.props.filters?.name;
  return typeof daPagina === 'string' ? daPagina : '';
}

const ricerca = ref(leggiFiltroNome());
const ultimoNomeInviato = ref(ricerca.value.trim());

watch(
  () => props.filters?.name,
  (valore) => {
    const pulito = typeof valore === 'string' ? valore : '';
    if (pulito !== ricerca.value && pulito.trim() !== ultimoNomeInviato.value) {
      ricerca.value = pulito;
      ultimoNomeInviato.value = pulito.trim();
    }
  },
);

const ricercaAttiva = computed(() => leggiFiltroNome().trim() !== '' || ultimoNomeInviato.value !== '');

const etichettaConteggio = computed(() => {
  const totale = props.meta?.total ?? props.documenti.length;
  return totale === 1 ? '1 documento' : `${totale} documenti`;
});

function visita(extra: { page?: number; per_page?: number; name?: string | null }): void {
  const perPage = extra.per_page ?? props.meta.per_page;
  const pagina = extra.page ?? 1;
  const nome = extra.name !== undefined ? (extra.name ?? '').trim() : ricerca.value.trim();

  const parametri: Record<string, string | number> = {
    page: pagina,
    per_page: perPage,
  };
  if (nome !== '') {
    parametri.name = nome;
  }

  router.get(
    route(generateRoute('anagrafiche.documenti.index'), { anagrafica: props.anagrafica.id }),
    parametri,
    {
      only: ['documenti', 'meta', 'filters'],
      preserveState: true,
      preserveScroll: true,
      replace: true,
    },
  );
}

watchDebounced(
  ricerca,
  (nuovo) => {
    const pulito = nuovo.trim();
    if (pulito === ultimoNomeInviato.value) {
      return;
    }
    ultimoNomeInviato.value = pulito;
    visita({ page: 1, name: pulito || null });
  },
  { debounce: 300 },
);

function azzeraRicerca(): void {
  ricerca.value = '';
  if (ultimoNomeInviato.value !== '') {
    ultimoNomeInviato.value = '';
    visita({ page: 1, name: null });
  }
}

const cambiaPagina = (pagina: number) => visita({ page: pagina });
const cambiaRighe = (perPage: number) => visita({ page: 1, per_page: perPage });

/* ---------------------------------------------------------------- eliminazione */

const eliminazione = useConfermaEliminazione<Documento>();

function eliminaDocumento() {
  eliminazione.conferma((documento) => {
    router.delete(
      route(generateRoute('anagrafiche.documenti.destroy'), {
        anagrafica: props.anagrafica.id,
        documento: documento.id,
      }),
      {
        preserveScroll: true,
        onFinish: () => eliminazione.conclusa(),
      },
    );
  });
}

/* ---------------------------------------------------------------- azioni in blocco (decisione 1006) */

// Come nell'archivio (decisione 946): la casella di ogni card e quella di tutti accanto alla ricerca; con qualcosa di
// scelto la barra delle azioni prende il posto della ricerca. Quali documenti si toccano lo dice il server.
const RICARICO = ['documenti', 'meta', 'flash'];
const TAG_CACHE = 'documenti-anagrafica';
const { scelti, scelte, inCorso: azioneInCorso, scelto, alterna, tutti, nessuno, invia } = useSceltaElenco(() => props.documenti);
const confermaEliminaAperta = ref(false);

const urlZip = computed(() => route(generateRoute('anagrafiche.documenti.zip-in-blocco'), { anagrafica: props.anagrafica.id, ids: scelti.value }));

function pubblicazioneInBlocco(pubblica: boolean): void {
  invia(
    route(generateRoute(pubblica ? 'anagrafiche.documenti.pubblica-in-blocco' : 'anagrafiche.documenti.nascondi-in-blocco'), { anagrafica: props.anagrafica.id }),
    {},
    { only: RICARICO, tag: TAG_CACHE, ottimista: { prop: 'documenti', cambia: () => ({ is_published: pubblica }) } },
  );
}

function eliminaInBlocco(): void {
  invia(route(generateRoute('anagrafiche.documenti.elimina-in-blocco'), { anagrafica: props.anagrafica.id }), {}, {
    only: RICARICO,
    tag: TAG_CACHE,
    svuota: true,
    allaFine: () => {
      confermaEliminaAperta.value = false;
    },
  });
}

const titoloEliminaInBlocco = computed(() => (scelti.value.length === 1 ? 'Eliminare 1 documento?' : `Eliminare ${scelti.value.length} documenti?`));
const testoEliminaInBlocco = computed(() =>
  scelti.value.length === 1
    ? 'Il file sparisce dalla scheda, con le sue versioni di prima. Non si annulla.'
    : 'I file spariscono dalla scheda, con le loro versioni di prima. Non si annulla.',
);
</script>

<template>
  <Head :title="`Documenti — ${anagrafica.nome}`" />

  <AppLayout :breadcrumbs="breadcrumbs" sfondo="grigio">
    <div class="min-h-full">
      <div class="mx-auto w-full max-w-7xl space-y-4 px-4 pt-4 pb-16 sm:px-6 md:space-y-5 md:py-6">
        <TestaSchedaAnagrafica
          :anagrafica="anagrafica"
          :storia="{ tipo: 'anagrafica', id: anagrafica.id }"
          @apri-guida="guidaAperta = true"
        >
          <template v-if="flashMessage" #avviso>
            <div>
              <Alert :message="flashMessage.message" :type="flashMessage.type" />
            </div>
          </template>
        </TestaSchedaAnagrafica>

        <AnagraficaLayout>
          <div class="space-y-4">
            <!-- Barra ricerca, conteggio e pulsante Carica documento -->
            <div class="rounded-xl border border-border bg-card px-3.5 py-2.5 shadow-2xs">
              <!-- La selezione (decisione 1006): con qualcosa di scelto le azioni prendono il posto della ricerca -->
              <BarraSceltaElenco v-if="scelti.length > 0" :scelti="scelti.length" :righe="documenti.length" @tutti="tutti" @nessuno="nessuno">
                <AzioniInBloccoDocumentiScheda
                  :scelte="scelte"
                  :url-zip="urlZip"
                  :in-corso="azioneInCorso"
                  :puo-modificare="puoModificare"
                  con-pubblicazione
                  @pubblica="pubblicazioneInBlocco(true)"
                  @nascondi="pubblicazioneInBlocco(false)"
                  @elimina="confermaEliminaAperta = true"
                />
              </BarraSceltaElenco>
              <div v-else class="flex flex-col gap-2.5 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex w-full items-center gap-2 sm:max-w-[340px] sm:flex-1">
                  <CasellaTuttiElenco :scelti="scelti.length" :righe="documenti.length" @tutti="tutti" @nessuno="nessuno" />
                  <div class="relative min-w-0 flex-1">
                    <Search
                      class="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground"
                      aria-hidden="true"
                    />
                    <input
                      v-model="ricerca"
                      type="text"
                      autocomplete="off"
                      data-campo="cerca-documenti"
                      placeholder="Cerca documento…"
                      aria-label="Cerca documento"
                      class="h-8 w-full rounded-md border border-border bg-card pr-8 pl-8 text-[13px] text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
                    />
                    <button
                      v-if="ricerca"
                      type="button"
                      data-azione="azzera-ricerca"
                      title="Azzera ricerca"
                      aria-label="Azzera ricerca"
                      class="absolute top-1/2 right-1.5 inline-flex size-5 -translate-y-1/2 cursor-pointer items-center justify-center rounded text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                      @click="azzeraRicerca"
                    >
                      <X class="size-3.5" aria-hidden="true" />
                    </button>
                  </div>
                </div>

                <div class="flex min-h-[30px] items-center justify-between gap-3 sm:justify-end">
                  <span
                    data-conteggio-documenti
                    class="text-xs font-medium whitespace-nowrap text-muted-foreground tabular-nums"
                  >
                    {{ etichettaConteggio }}
                  </span>

                  <Link
                    v-if="puoModificare"
                    :href="route(generateRoute('anagrafiche.documenti.create'), { anagrafica: anagrafica.id })"
                    data-azione="carica-documento"
                    class="inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-3 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
                  >
                    <UploadCloud class="size-3.5 shrink-0" aria-hidden="true" />
                    <span>Carica documento</span>
                  </Link>
                </div>
              </div>
            </div>

            <div v-if="documenti.length > 0" class="space-y-3">
              <CardDocumentoPersona
                v-for="documento in documenti"
                :key="documento.id"
                :documento="documento"
                :anagrafica-id="anagrafica.id"
                :scelto="scelto(documento)"
                @scegli="alterna"
                @elimina="eliminazione.chiedi"
              />
            </div>

            <div
              v-else
              data-stato-vuoto
              :data-stato-vuoto-filtrato="ricercaAttiva ? 'true' : undefined"
              class="rounded-xl border border-border bg-card px-6 py-11 text-center shadow-2xs"
            >
              <div class="mx-auto mb-3 flex size-11 items-center justify-center rounded-xl bg-muted text-muted-foreground">
                <Search v-if="ricercaAttiva" class="size-5" aria-hidden="true" />
                <Inbox v-else class="size-5" aria-hidden="true" />
              </div>
              <p class="text-sm font-semibold text-foreground">
                {{
                  ricercaAttiva
                    ? 'Nessun documento trovato per questa ricerca.'
                    : 'Nessun documento archiviato su questa persona.'
                }}
              </p>
              <p
                v-if="ricercaAttiva || puoModificare"
                class="mx-auto mt-1 max-w-md text-[13px] text-muted-foreground"
              >
                {{
                  ricercaAttiva
                    ? 'Prova con un altro nome oppure svuota la ricerca per vederli tutti.'
                    : 'Il pulsante «Carica documento» qui sopra ne aggiunge uno.'
                }}
              </p>
            </div>

            <BarraPaginazioneElenco
              :meta="meta"
              aria-label="Paginazione documenti"
              @cambia-pagina="cambiaPagina"
              @cambia-righe="cambiaRighe"
            />
          </div>
        </AnagraficaLayout>
      </div>
    </div>

    <GuidaAnagraficheStudio
      :open="guidaAperta"
      variante="documenti"
      :limite-file="limiteFile"
      @update:open="guidaAperta = $event"
    />

    <ConfirmDialog
      :model-value="eliminazione.confermaAperta.value"
      :title="eliminazione.daEliminare.value ? `Eliminare «${eliminazione.daEliminare.value.name}»?` : 'Eliminare il documento?'"
      confirm-text="Elimina"
      description="Il file viene rimosso dal disco e la riga sparisce dall'archivio: non si può annullare."
      variant="destructive"
      :loading="eliminazione.inCorso.value"
      @update:model-value="eliminazione.suCambioApertura"
      @confirm="eliminaDocumento"
    />

    <ConfirmDialog
      v-model="confermaEliminaAperta"
      :title="titoloEliminaInBlocco"
      :description="testoEliminaInBlocco"
      :confirm-text="`Elimina ${scelti.length}`"
      cancel-text="Annulla"
      variant="destructive"
      :loading="azioneInCorso"
      @confirm="eliminaInBlocco"
    />
  </AppLayout>
</template>
