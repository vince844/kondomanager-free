<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * «Modifica esercizio» nella grafica delle pagine vicine (decisione 1218): la testata con il percorso, il condominio, «Storia», «Guida» e le tre schede,
 * come «Modifica gestione»; i campi in due riquadri; «Annulla» e «Salva» nella barra in fondo, che resta visibile mentre si scorre.
 *
 * - Nome, descrizione e note si cambiano sempre; le date solo dell'esercizio in corso (decisioni 1123, 1217). Il server le rifiuta comunque; la pagina le
 *   tiene ferme e dice perché.
 * - Le date dell'in corso che lasciano fuori dal suo periodo delle registrazioni (1123 (1)): la prima volta il server non salva e risponde sotto
 *   `conferma_registrazioni_fuori` con la frase e la cifra; la pagina la mostra in una finestra e, con «Salva lo stesso», manda di nuovo con la conferma.
 * - La prima ordinaria con le stesse date dell'esercizio le segue (Coda 986): lo dice il messaggio dopo il salvataggio.
 */
import { computed, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import GestionaleLayout from '@/layouts/GestionaleLayout.vue';
import PageHeaderGuide from '@/components/PageHeaderGuide.vue';
import CondominioDropdown from '@/components/CondominioDropdown.vue';
import CampoGiorno from '@/components/CampoGiorno.vue';
import EserciziGuide from '@/components/guides/EserciziGuide.vue';
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { usePermission } from '@/composables/permissions';
import { AVVISO, BARRA_IN_FONDO, PULSANTE_CHIARO, PULSANTE_NERO, RIQUADRO } from '@/lib/gestionale/esercizi/graficaNuova';
import { CalendarRange, Check, FileText, GitBranch, LoaderCircle } from 'lucide-vue-next';
import type { Building } from '@/types/buildings';
import type { Esercizio } from '@/types/gestionale/esercizi';
import type { BreadcrumbItem } from '@/types';

const props = defineProps<{
  condominio: Building;
  condomini?: Building[];
  esercizio: Esercizio;
  /** Lo stato del rendiconto dell'esercizio: in bozza, fermato per l'assemblea, approvato. */
  stato_rendiconto?: { stato: 'bozza' | 'presentata' | 'approvata' | 'annullata'; frase: string };
}>();

const { generatePath, generateRoute } = usePermission();
const mostraGuida = ref(false);
const elenco = computed(() => generatePath('gestionale/:condominio/esercizi', { condominio: props.condominio.id }));

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
  { title: 'Gestionale', href: generatePath('gestionale/:condominio', { condominio: props.condominio.id }) },
  { title: props.condominio.nome, component: 'condominio-dropdown' } as any,
  { title: 'Esercizi', href: elenco.value },
  { title: props.esercizio.nome, href: '#' },
  { title: 'Modifica', href: '#' },
]);

/** Le date di un esercizio che non è in corso non si cambiano (1123): le registrazioni stanno nell'esercizio della loro data. */
const dateFerme = computed(() => props.esercizio.stato !== 'aperto');
const giorno = (d: unknown) => (typeof d === 'string' ? d.slice(0, 10) : '');

const pageGuides = computed(() => [
  {
    title: 'Le date',
    description: dateFerme.value
      ? `L'esercizio è ${props.esercizio.stato}: le date sono ferme. Le registrazioni stanno nell'esercizio della loro data.`
      : 'Si cambiano solo nell\'esercizio in corso. Se lasciano fuori delle registrazioni, il programma te lo dice prima di salvare.',
    icon: CalendarRange,
    colorVariant: 'blue' as const,
  },
  {
    title: 'L\'ordinaria',
    description: 'L\'ordinaria con le stesse date dell\'esercizio segue le date nuove; le altre gestioni restano come sono.',
    icon: GitBranch,
    colorVariant: 'emerald' as const,
  },
  {
    title: 'Il rendiconto',
    description: props.stato_rendiconto ? props.stato_rendiconto.frase : 'Il rendiconto dell\'esercizio non c\'è ancora.',
    icon: FileText,
    colorVariant: 'amber' as const,
  },
]);

// Il campo «Stato» non c'è più (decisioni 1082, 1123): lo stato lo cambiano l'apertura e, poi, approvazione e blocco, non la modifica.
const form = useForm({
  nome: props.esercizio.nome,
  descrizione: props.esercizio.descrizione,
  note: props.esercizio.note,
  data_inizio: giorno(props.esercizio.data_inizio),
  data_fine: giorno(props.esercizio.data_fine),
});

const fraseFuori = ref<string | null>(null);
const confermatoFuori = ref(false);

form.transform((dati) => ({
  ...dati,
  ...(confermatoFuori.value ? { conferma_registrazioni_fuori: true } : {}),
}));

const invia = () => {
  form.put(route(...generateRoute('gestionale.esercizi.update', { condominio: props.condominio.id, esercizio: props.esercizio.id })), {
    preserveScroll: true,
    onError: (errori: Record<string, string>) => {
      if (errori.conferma_registrazioni_fuori) fraseFuori.value = errori.conferma_registrazioni_fuori;
    },
  });
};

const submit = () => {
  confermatoFuori.value = false;
  invia();
};

const salvaLoStesso = () => {
  fraseFuori.value = null;
  confermatoFuori.value = true;
  invia();
};
</script>

<template>
  <Head title="Modifica esercizio" />

  <GestionaleLayout>
    <template #breadcrumb-condominio>
      <CondominioDropdown :condominio="props.condominio" :condomini="props.condomini ?? []" />
    </template>

    <div class="space-y-4 px-6 py-8">
      <PageHeaderGuide
        :storia="{ tipo: 'esercizio', id: props.esercizio.id }"
        :page-title="`Modifica esercizio — ${props.esercizio.nome}`"
        page-subtitle="Il nome, la descrizione e le note si cambiano sempre; le date solo nell'esercizio in corso."
        :guides="pageGuides"
        :breadcrumbs="(breadcrumbs as any)"
        :condominio="props.condominio"
        :condomini="props.condomini"
        :back-url="elenco"
        back-text="Torna agli esercizi"
        una-fila
        una-fila-sempre
        una-fila-col-percorso
        has-text-guide
        text-guide-title="Guida"
        @open-text-guide="mostraGuida = true"
      />
      <EserciziGuide v-model:open="mostraGuida" />

      <form class="space-y-4" @submit.prevent="submit">
        <section :class="RIQUADRO" data-testid="riquadro-esercizio">
          <div class="px-4 pt-3.5 pb-2.5">
            <h2 class="text-[15px] font-semibold text-foreground">L'esercizio</h2>
            <p class="mt-0.5 text-xs text-muted-foreground">Come lo trovi negli elenchi e nelle stampe.</p>
          </div>
          <div class="grid grid-cols-1 gap-x-6 gap-y-4 border-t border-border px-4 py-4 sm:grid-cols-6">
            <div class="sm:col-span-3">
              <Label for="nome">Nome</Label>
              <Input id="nome" v-model="form.nome" class="mt-1 block w-full" placeholder="Es. Esercizio 2026" @focus="form.clearErrors('nome')" />
              <InputError :message="form.errors.nome" />
            </div>
            <div class="sm:col-span-6">
              <Label for="descrizione">Descrizione</Label>
              <Input id="descrizione" v-model="form.descrizione" class="mt-1 block w-full" placeholder="Descrizione" @focus="form.clearErrors('descrizione')" />
              <InputError :message="form.errors.descrizione" />
            </div>
            <div class="sm:col-span-6">
              <Label for="note">Note</Label>
              <Textarea id="note" v-model="form.note" class="mt-1 resize-none" rows="3" placeholder="Annotazioni per lo studio" @focus="form.clearErrors('note')" />
              <InputError :message="form.errors.note" />
            </div>
          </div>
        </section>

        <section :class="RIQUADRO" data-testid="riquadro-periodo">
          <div class="px-4 pt-3.5 pb-2.5">
            <h2 class="text-[15px] font-semibold text-foreground">Il periodo</h2>
            <p class="mt-0.5 text-xs text-muted-foreground">Le registrazioni stanno nell'esercizio della loro data.</p>
          </div>
          <div class="grid grid-cols-1 gap-x-6 gap-y-4 border-t border-border px-4 py-4 sm:grid-cols-6">
            <div class="sm:col-span-2">
              <Label for="data_inizio">Dal</Label>
              <CampoGiorno id="data_inizio" v-model="form.data_inizio" class="mt-1 h-9 text-sm" :disabled="dateFerme" aria-label="Dal"
                @update:model-value="form.clearErrors('data_inizio')" />
              <InputError :message="form.errors.data_inizio" />
            </div>
            <div class="sm:col-span-2">
              <Label for="data_fine">Al</Label>
              <CampoGiorno id="data_fine" v-model="form.data_fine" class="mt-1 h-9 text-sm" :disabled="dateFerme" aria-label="Al"
                @update:model-value="form.clearErrors('data_fine')" />
              <InputError :message="form.errors.data_fine" />
            </div>
            <p v-if="dateFerme" :class="[AVVISO, 'sm:col-span-6']" data-testid="date-ferme">
              L'esercizio è {{ props.esercizio.stato }}: le date non si cambiano più. Le registrazioni stanno nell'esercizio della loro data, e cambiarle le
              sposterebbe da un anno all'altro. Il nome, la descrizione e le note sì.
            </p>
            <p v-else :class="[AVVISO, 'sm:col-span-6']" data-testid="date-in-corso">
              Se le date nuove lasciano fuori delle registrazioni, prima di salvare il programma ti dice quante sono. L'ordinaria con le stesse date le segue.
            </p>
          </div>
          <div :class="BARRA_IN_FONDO" data-testid="barra-in-fondo">
            <Link v-if="props.stato_rendiconto" :href="generatePath('gestionale/:condominio/esercizi/:esercizio/rendiconto', { condominio: props.condominio.id, esercizio: props.esercizio.id })"
              class="text-xs font-medium text-foreground underline underline-offset-2 hover:text-muted-foreground" data-test="stato-rendiconto">Apri il rendiconto</Link>
            <span v-else />
            <div class="flex items-center gap-2">
              <Link :href="elenco" :class="PULSANTE_CHIARO" data-azione="annulla">Annulla</Link>
              <button type="submit" :class="PULSANTE_NERO" :disabled="form.processing" data-azione="salva">
                <LoaderCircle v-if="form.processing" class="size-3.5 shrink-0 animate-spin" aria-hidden="true" />
                <Check v-else class="size-3.5 shrink-0" aria-hidden="true" />Salva
              </button>
            </div>
          </div>
        </section>
      </form>
    </div>

    <AlertDialog :open="fraseFuori !== null" @update:open="(aperta: boolean) => { if (!aperta) fraseFuori = null }">
      <AlertDialogContent class="max-w-lg">
        <AlertDialogHeader>
          <AlertDialogTitle class="text-base">Alcune registrazioni restano fuori dal periodo</AlertDialogTitle>
          <AlertDialogDescription class="text-sm text-slate-600 dark:text-slate-300">{{ fraseFuori }}</AlertDialogDescription>
        </AlertDialogHeader>
        <AlertDialogFooter>
          <AlertDialogCancel class="h-[30px] px-2.5 text-xs" @click="fraseFuori = null">Annulla</AlertDialogCancel>
          <AlertDialogAction class="h-[30px] px-2.5 text-xs" :disabled="form.processing" @click="salvaLoStesso">Salva lo stesso</AlertDialogAction>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>
  </GestionaleLayout>
</template>
