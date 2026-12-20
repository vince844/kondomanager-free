<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, ref } from 'vue';
import { router } from '@inertiajs/core';
import { trans } from 'laravel-vue-i18n';
import { ChevronDown } from 'lucide-vue-next';
import vSelect from 'vue-select';
import { rigaAssegnazione } from '@/lib/segnalazioni/assegnazione';

interface AssegnatarioItem {
  id: number;
  name: string;
}

interface AssegnataAProps {
  id: number;
  name: string;
  attivo: boolean;
  da?: string | null;
  il?: string | null;
  alle?: string | null;
}

interface AssegnazioneProps {
  puo_assegnare: boolean;
  io: number;
  assegnabili: AssegnatarioItem[];
}

const props = defineProps<{
  segnalazioneId: number;
  assegnataA: AssegnataAProps | null;
  assegnazione: AssegnazioneProps;
  etichetta?: string;
}>();

const errore = ref<string | null>(null);

const opzioni = computed(() => {
  const lista = [...(props.assegnazione?.assegnabili ?? [])];
  if (props.assegnataA && props.assegnataA.id) {
    const presente = lista.some((item) => item.id === props.assegnataA!.id);
    if (!presente) {
      lista.push({
        id: props.assegnataA.id,
        name: props.assegnataA.name,
      });
    }
  }
  return lista;
});

const riga = computed(() => rigaAssegnazione(props.assegnataA));

function assegna(nuovoId: number | null | undefined): void {
  const targetId = nuovoId ?? null;
  const correnteId = props.assegnataA?.id ?? null;
  if (targetId === correnteId) {
    return;
  }
  errore.value = null;
  router.patch(
    route('admin.segnalazioni.assegna', { segnalazione: props.segnalazioneId }),
    { assigned_to: targetId },
    {
      // P7 della lente P (Fase 1-bis della beta.12): una visita parziale (standard 16). L'assegnazione cambia la segnalazione (anche lo stato, con
      // «Porta in lavorazione»), il numero di «Le mie» e il messaggio; il resto della scheda resta com'è.
      only: ['segnalazione', 'inbox_count', 'flash'],
      preserveState: true,
      preserveScroll: true,
      onError: (errs) => {
        if (errs.assigned_to) {
          errore.value = errs.assigned_to;
        }
      },
    }
  );
}

function assegnaAMe(): void {
  const targetId = props.assegnazione.io;
  const correnteId = props.assegnataA?.id ?? null;
  if (targetId === correnteId) {
    return;
  }
  errore.value = null;
  router.patch(
    route('admin.segnalazioni.assegna', { segnalazione: props.segnalazioneId }),
    { assigned_to: targetId },
    {
      // P7 della lente P (Fase 1-bis della beta.12): una visita parziale (standard 16). L'assegnazione cambia la segnalazione (anche lo stato, con
      // «Porta in lavorazione»), il numero di «Le mie» e il messaggio; il resto della scheda resta com'è.
      only: ['segnalazione', 'inbox_count', 'flash'],
      preserveState: true,
      preserveScroll: true,
      onError: (errs) => {
        if (errs.assigned_to) {
          errore.value = errs.assigned_to;
        }
      },
    }
  );
}
</script>

<template>
  <div data-campo="assegnata-a" class="min-w-0">
    <!-- L'etichetta come le altre della card dei parametri (decisione 464 (2), Coda 671): 12 px. -->
    <div class="mb-1.5 flex items-center justify-between gap-2">
      <p class="text-xs font-medium text-muted-foreground">
        {{ props.etichetta || trans('segnalazioni.assignment.label') }}
      </p>

      <button
        v-if="assegnazione.puo_assegnare && props.assegnataA?.id !== props.assegnazione.io"
        type="button"
        data-azione="assegna-a-me"
        class="shrink-0 cursor-pointer text-xs font-medium text-foreground underline underline-offset-2 transition-opacity hover:opacity-75 disabled:cursor-not-allowed disabled:opacity-50"
        @click="assegnaAMe"
      >
        {{ trans('segnalazioni.assignment.assign_to_me') }}
      </button>
    </div>

    <template v-if="assegnazione.puo_assegnare">
      <div class="menu-campo assegnazione-select w-full">
        <v-select
          id="assegnatario"
          input-id="assegnatario-input"
          class="w-full"
          :options="opzioni"
          label="name"
          :reduce="(item: any) => item.id"
          :placeholder="trans('segnalazioni.assignment.placeholder')"
          :model-value="props.assegnataA?.id ?? null"
          @update:model-value="assegna"
        >
          <template #open-indicator="{ attributes }">
            <ChevronDown v-bind="attributes" class="size-3.5 text-muted-foreground" aria-hidden="true" />
          </template>
        </v-select>
      </div>
    </template>

    <template v-else>
      <div class="flex min-h-9 items-center rounded-lg border border-border/70 bg-muted/30 px-3 text-[13px] font-medium text-foreground">
        {{ props.assegnataA?.name ?? trans('segnalazioni.assignment.none') }}
      </div>
    </template>

    <p
      v-if="errore"
      data-errore="assegnazione"
      class="mt-1.5 text-xs font-medium text-red-600 dark:text-red-400"
    >
      {{ errore }}
    </p>

    <p
      v-if="props.assegnataA && props.assegnataA.attivo === false"
      data-avviso="assegnatario-non-attivo"
      class="mt-1.5 text-xs font-medium text-amber-700 dark:text-amber-400"
    >
      {{ trans('segnalazioni.assignment.inactive', { name: props.assegnataA.name }) }}
    </p>

    <p
      v-if="riga"
      data-campo="assegnata-da"
      class="mt-1.5 text-xs text-muted-foreground tabular-nums"
    >
      {{ trans(riga.chiave, riga.argomenti) }}
    </p>
  </div>
</template>

<style src="vue-select/dist/vue-select.css"></style>
<style scoped>
.assegnazione-select :deep(.v-select) {
  --vs-border-radius: 0.5rem;
  --vs-border-color: var(--border);
  --vs-font-size: 13px;
}
.assegnazione-select :deep(.vs__dropdown-toggle) {
  min-height: 2.25rem;
  background: var(--card);
  padding: 0 8px 0 6px;
  box-shadow: none;
}
.assegnazione-select :deep(.vs__selected-options) {
  padding-left: 6px;
}
.assegnazione-select :deep(.vs__selected) {
  color: var(--foreground);
  font-size: 13px;
  font-weight: 500;
}
.assegnazione-select :deep(.vs__search),
.assegnazione-select :deep(.vs__search::placeholder) {
  font-size: 13px !important;
  color: var(--muted-foreground) !important;
  font-weight: 400;
}
.assegnazione-select :deep(.vs__actions) {
  padding: 0 4px 0 3px;
}
</style>
