<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Il caricamento di un documento sulla scheda di un'anagrafica.
 *
 * Modulo a pagina intera allineato ai nuovi moduli dello studio (decisioni 916 e 922):
 * barra in alto (`‹ Documenti`, `Guida`), card persona, griglia a due colonne
 * («Contenuto documento» e «Impostazioni» con `MenuFiltroSelect`), area PDF con trascinamento e
 * rimozione, barra azioni in basso sticky (computer) e fissa al telefono, e cassetto guida.
 */
import { computed, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { inizialiPersona } from '@/lib/inizialiPersona';
import { scorriAlPrimoErrore } from '@/lib/scorrimentoAlPrimoErrore';
import AvvisoNonSalvato from '@/components/AvvisoNonSalvato.vue';
import {
  BookOpen,
  Check,
  ChevronLeft,
  ChevronRight,
  Eye,
  FileText,
  FileUp,
  LoaderCircle,
  X,
} from 'lucide-vue-next';
import InputError from '@/components/InputError.vue';
import FileScelto from '@/components/file/FileScelto.vue';
import RiquadroDiCaricamento from '@/components/file/RiquadroDiCaricamento.vue';
import MenuFiltroSelect, { type OpzioneFiltroSelect } from '@/components/MenuFiltroSelect.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { Textarea } from '@/components/ui/textarea';
import { usePermission } from '@/composables/permissions';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';

const props = defineProps<{
  /** Limite di caricamento già scritto per l'utente («20 MB»), calcolato dal server: non è un numero nostro. */
  limiteFile: string;
  anagrafica: { id: number; nome: string };
}>();

const { generateRoute } = usePermission();

const breadcrumbs: BreadcrumbItem[] = [];
const guidaAperta = ref(false);
const file = ref<File | null>(null);
const riquadroRef = ref<InstanceType<typeof RiquadroDiCaricamento> | null>(null);

const ritorno = computed(() =>
  route(generateRoute('anagrafiche.documenti.index'), { anagrafica: props.anagrafica.id }),
);

const form = useForm<{
  name: string;
  description: string;
  is_published: boolean;
  is_approved: boolean;
  file: File | null;
}>({
  name: '',
  description: '',
  is_published: true,
  is_approved: true,
  file: null,
});

// Coda 306: la visibilità dice pubblicazione («Pubblicato» / «Bozza»), mai «Privato».
const opzioniVisibilita = computed<OpzioneFiltroSelect[]>(() => [
  {
    value: 'true',
    label: trans('documenti.publication.published'),
    dot: 'bg-emerald-500 dark:bg-emerald-400',
  },
  {
    value: 'false',
    label: trans('documenti.publication.draft'),
    dot: 'bg-neutral-400 dark:bg-zinc-500',
  },
]);

const visibilitaSelezionata = computed(() => (form.is_published ? 'true' : 'false'));

function impostaVisibilita(valore: string | null): void {
  form.is_published = valore !== 'false';
  form.clearErrors('is_published');
}

/** Il file scelto o trascinato nel riquadro (decisione 1462 (2)). Trascinare non riempie il campo nascosto: se la pagina accetta il file, lo si
 * allinea a mano, come prima. */
function sceltoNelRiquadro(scelti: File[], origine: 'campo' | 'trascinamento'): void {
  const scelto = scelti[0];
  if (!scelto) return;
  registraFile(scelto);
  if (origine === 'trascinamento' && form.file === scelto) riquadroRef.value?.allinea(scelto);
}

function registraFile(scelto: File): void {
  file.value = scelto;
  form.file = scelto;
  form.clearErrors('file');

  // Il nome si propone dal file **solo finché nessuno l'ha scritto a mano**: riempirlo sempre
  // sovrascriverebbe quello che uno ha appena battuto.
  if (form.name.trim() === '') {
    form.name = scelto.name.replace(/\.pdf$/i, '');
  }
}

function togliFile(): void {
  file.value = null;
  form.file = null;

  riquadroRef.value?.svuota();

  form.clearErrors('file');
}

function salva(): void {
  form.post(route(generateRoute('anagrafiche.documenti.store'), { anagrafica: props.anagrafica.id }), {
    preserveScroll: true,
    onError: (errors) => {
      scorriAlPrimoErrore(errors, { mappaCampi: { file: '#file-upload' } });
    },
  });
}
</script>

<template>
  <Head :title="`Carica documento — ${anagrafica.nome}`" />

  <AppLayout :breadcrumbs="breadcrumbs" sfondo="grigio">
    <div class="min-h-full">
      <form
        class="mx-auto w-full max-w-7xl space-y-5 px-4 pt-4 pb-24 sm:px-6 md:pt-6 md:pb-0"
        @submit.prevent="salva"
      >
        <!-- Barra superiore (decisione 924: ‹ Documenti | Guida; Salva e Annulla solo in basso) -->
        <div class="flex flex-wrap items-center justify-between gap-3">
          <Link
            :href="ritorno"
            data-azione="torna-documenti"
            class="inline-flex h-[30px] shrink-0 items-center gap-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-2.5 text-xs font-semibold text-foreground shadow-2xs transition-colors hover:bg-muted/70"
          >
            <ChevronLeft class="size-3.5 shrink-0" aria-hidden="true" />
            <span>Documenti</span>
          </Link>

          <div class="flex flex-wrap items-center gap-2">
            <button
              type="button"
              data-azione="guida"
              class="inline-flex h-[30px] cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-2.5 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
              @click="guidaAperta = true"
            >
              <BookOpen class="size-3.5 shrink-0" aria-hidden="true" />
              <span>Guida</span>
            </button>
          </div>
        </div>

        <!-- Intestazione persona -->
        <section
          data-intestazione-persona
          aria-label="Persona del documento"
          class="flex min-w-0 items-center gap-3 rounded-xl border border-border bg-card px-4 py-3 shadow-2xs md:px-5"
        >
          <div
            data-iniziali-persona
            class="flex size-9 shrink-0 items-center justify-center rounded-lg border border-border bg-background text-xs font-bold tracking-tight text-foreground"
            aria-hidden="true"
          >
            {{ inizialiPersona(anagrafica.nome) }}
          </div>
          <div class="min-w-0">
            <p class="text-xs font-medium text-muted-foreground">Carica documento per</p>
            <h1 class="break-words text-base leading-snug font-semibold tracking-tight text-foreground">
              <span class="sr-only">Carica documento — </span>{{ anagrafica.nome }}
            </h1>
          </div>
        </section>

        <!-- Griglia a 2 colonne -->
        <div class="grid grid-cols-1 items-start gap-5 lg:grid-cols-[minmax(0,1fr)_380px]">
          <!-- Colonna sinistra: Contenuto documento -->
          <div class="min-w-0 space-y-4">
            <section class="rounded-xl border border-border bg-card shadow-2xs">
              <div class="flex flex-wrap items-center justify-between gap-2 border-b border-border/70 px-4 py-3 md:px-5">
                <h2 class="text-sm font-semibold text-foreground">Contenuto documento</h2>
                <span class="text-xs text-muted-foreground">Campi obbligatori *</span>
              </div>

              <div class="space-y-4 p-4 md:p-5">
                <div class="space-y-1.5">
                  <Label for="name" class="text-xs font-semibold text-foreground">
                    Nome documento
                    <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                  </Label>
                  <Input
                    id="name"
                    v-model="form.name"
                    class="h-9 rounded-lg border-border bg-card shadow-none"
                    :class="form.errors.name ? 'border-red-500 dark:border-red-400' : ''"
                    placeholder="Es. carta d'identità"
                    @input="form.clearErrors('name')"
                  />
                  <InputError :message="form.errors.name" />
                </div>

                <div class="space-y-1.5">
                  <div class="flex items-center justify-between gap-2">
                    <Label for="description" class="text-xs font-semibold text-foreground">Descrizione</Label>
                    <span class="text-xs text-muted-foreground">Facoltativa</span>
                  </div>
                  <Textarea
                    id="description"
                    v-model="form.description"
                    class="min-h-[120px] rounded-lg border-border bg-card shadow-none"
                    :class="form.errors.description ? 'border-red-500 dark:border-red-400' : ''"
                    placeholder="Descrizione facoltativa del documento"
                    @input="form.clearErrors('description')"
                  />
                  <InputError :message="form.errors.description" />
                </div>

                <div class="space-y-2">
                  <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-semibold text-foreground">
                      File PDF
                      <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                    </span>
                  </div>

                  <RiquadroDiCaricamento
                    ref="riquadroRef"
                    id="file-upload"
                    titolo="Seleziona un documento"
                    frase="Trascina qui il file oppure clicca per selezionarlo."
                    :riga="`Solo PDF (max ${limiteFile})`"
                    accept="application/pdf"
                    :errore="Boolean(form.errors.file)"
                    @scegli="sceltoNelRiquadro"
                  />

                  <FileScelto
                    v-if="file"
                    data-file-selezionato
                    :file="file"
                    azione="rimuovi-file"
                    togli="Rimuovi"
                    @togli="togliFile"
                  />

                  <InputError :message="form.errors.file" />
                </div>
              </div>
            </section>
          </div>

          <!-- Colonna destra: Impostazioni -->
          <div data-colonna-destra class="min-w-0 space-y-4">
            <section data-card-impostazioni class="rounded-xl border border-border bg-card shadow-2xs">
              <div class="border-b border-border/70 px-4 py-3 md:px-5">
                <h2 class="text-sm font-semibold text-foreground">Impostazioni</h2>
              </div>

              <div class="space-y-3 p-4 md:p-5">
                <div class="space-y-1.5">
                  <Label for="is_published" class="text-xs font-semibold text-foreground">Visibilità</Label>
                  <MenuFiltroSelect
                    id="is_published"
                    :model-value="visibilitaSelezionata"
                    :options="opzioniVisibilita"
                    :searchable="false"
                    :clearable="false"
                    altezza-media
                    :errore="Boolean(form.errors.is_published)"
                    aria-label="Visibilità"
                    @update:model-value="impostaVisibilita"
                  />
                  <p class="text-xs leading-relaxed text-muted-foreground">
                    Scegli se la persona vede il documento nella sua area riservata, oppure se resta a uso interno dell'amministratore.
                  </p>
                  <InputError :message="form.errors.is_published" />
                </div>
              </div>
            </section>
          </div>
        </div>

        <!-- Azioni in basso (desktop: sticky, Salva poi Annulla) -->
        <div class="sticky bottom-0 z-20 hidden items-center justify-end gap-2 border-t border-border bg-slate-50 py-3 md:flex dark:bg-zinc-950">
            <AvvisoNonSalvato :visibile="form.hasErrors" class="mr-1" />
          <button
            type="submit"
            :disabled="form.processing"
            data-azione="salva-basso"
            class="inline-flex h-[30px] cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-3 text-xs font-semibold text-white shadow-2xs transition-colors hover:bg-neutral-800 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
          >
            <LoaderCircle v-if="form.processing" class="size-3.5 shrink-0 animate-spin" aria-hidden="true" />
            <Check v-else class="size-3.5 shrink-0" aria-hidden="true" />
            <span>Salva</span>
          </button>

          <Link
            :href="ritorno"
            data-azione="annulla-basso"
            class="inline-flex h-[30px] items-center justify-center gap-1.5 rounded-lg border border-neutral-300 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700 bg-card px-3 text-xs font-semibold text-foreground shadow-2xs transition-colors hover:bg-muted/70"
          >
            <X class="size-3.5 shrink-0" aria-hidden="true" />
            <span>Annulla</span>
          </Link>
        </div>

        <!-- Barra fissa al telefono (Salva poi Annulla) -->
        <div class="fixed inset-x-0 bottom-0 z-40 flex flex-wrap items-center gap-2 border-t border-border bg-card/95 px-4 pt-2.5 pb-[max(0.625rem,env(safe-area-inset-bottom))] backdrop-blur md:hidden">
            <AvvisoNonSalvato :visibile="form.hasErrors" class="w-full" />
          <button
            type="submit"
            :disabled="form.processing"
            data-azione="salva-mobile"
            class="inline-flex h-[34px] flex-[1.6] cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-3 text-xs font-semibold text-white transition-colors hover:bg-neutral-800 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
          >
            <LoaderCircle v-if="form.processing" class="size-3.5 shrink-0 animate-spin" aria-hidden="true" />
            <Check v-else class="size-3.5 shrink-0" aria-hidden="true" />
            <span>Salva</span>
          </button>

          <Link
            :href="ritorno"
            class="inline-flex h-[34px] flex-1 items-center justify-center gap-1.5 rounded-lg border border-border bg-card px-3 text-xs font-semibold text-foreground transition-colors hover:bg-muted/70"
          >
            <X class="size-3.5 shrink-0" aria-hidden="true" />
            <span>Annulla</span>
          </Link>
        </div>
      </form>
    </div>

    <!-- Cassetto Guida -->
    <Sheet :open="guidaAperta" @update:open="guidaAperta = $event">
      <SheetContent class="w-full overflow-y-auto p-0 sm:w-[600px] sm:max-w-2xl" data-guida="nuovo-documento-anagrafica">
        <div class="px-6 py-8">
          <SheetHeader class="mb-7">
            <div class="mb-2 flex items-center gap-3">
              <div class="rounded-lg bg-neutral-950 p-2 text-white dark:bg-white dark:text-neutral-950">
                <FileText class="size-5" aria-hidden="true" />
              </div>
              <SheetTitle class="text-xl font-bold tracking-tight">Guida: carica documento</SheetTitle>
            </div>
            <SheetDescription class="text-sm text-muted-foreground">
              Archivia un documento sulla scheda di {{ anagrafica.nome }}.
            </SheetDescription>
          </SheetHeader>

          <div class="space-y-6 text-sm text-foreground/85">
            <section>
              <h3 class="mb-2.5 flex items-center gap-2 text-base font-semibold text-foreground">
                <FileUp class="size-4" aria-hidden="true" />
                Caricamento
              </h3>
              <div class="rounded-xl border border-border bg-muted/40 p-4">
                <ul class="space-y-2.5 text-[13px] leading-relaxed">
                  <li class="flex gap-2">
                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                    <span>Il documento va caricato in PDF, fino a {{ limiteFile }}.</span>
                  </li>
                </ul>
              </div>
            </section>

            <section>
              <h3 class="mb-2.5 flex items-center gap-2 text-base font-semibold text-foreground">
                <FileText class="size-4" aria-hidden="true" />
                Dettagli
              </h3>
              <div class="rounded-xl border border-border bg-muted/40 p-4">
                <ul class="space-y-2.5 text-[13px] leading-relaxed">
                  <li class="flex gap-2">
                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                    <span>Inserisci un nome chiaro e una descrizione facoltativa.</span>
                  </li>
                </ul>
              </div>
            </section>

            <section>
              <h3 class="mb-2.5 flex items-center gap-2 text-base font-semibold text-foreground">
                <Eye class="size-4" aria-hidden="true" />
                Visibilità
              </h3>
              <div class="rounded-xl border border-border bg-muted/40 p-4">
                <ul class="space-y-2.5 text-[13px] leading-relaxed">
                  <li class="flex gap-2">
                    <ChevronRight class="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                    <span>Scegli se la persona lo vede nella sua area riservata o se resta a uso interno.</span>
                  </li>
                </ul>
              </div>
            </section>
          </div>
        </div>
      </SheetContent>
    </Sheet>
  </AppLayout>
</template>
