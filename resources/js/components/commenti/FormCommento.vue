<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { ref, computed, nextTick } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { usePermission } from '@/composables/permissions';
import { Permission } from '@/enums/Permission';
import { MessageSquarePlus, Send, Lock, X } from 'lucide-vue-next';
import { trans } from 'laravel-vue-i18n';

// Per una segnalazione basta `segnalazioneId`. Per la discussione di una comunicazione si passano `url` (la rotta
// che riceve il commento), `dati` (i campi in più, per esempio `{ discussione }`) e `chiave` (che finisce nell'attributo
// `data-discussione` del modulo); `apertoDiSerie` lo apre già aperto, con il fuoco nel campo.
const props = withDefaults(defineProps<{
  segnalazioneId?: number;
  canComment: boolean;
  canCreate: boolean;
  url?: string;
  dati?: Record<string, unknown>;
  chiave?: string;
  apertoDiSerie?: boolean;
  // Le proprietà che il server rimanda dopo l'invio (una visita parziale di Inertia): senza, rimanda la pagina intera.
  ricarica?: string[];
  stile?: 'classico' | 'studio';
}>(), {
  stile: 'classico',
});

// `inviato` a invio riuscito e `annullato` a «Annulla»: chi mette il modulo in una finestra (la pagina «Commenti») la chiude.
const emit = defineEmits<{
  (e: 'inviato'): void;
  (e: 'annullato'): void;
}>();

const { generateRoute } = usePermission();

const isExpanded = ref(props.apertoDiSerie ?? false);
const campo = ref<HTMLTextAreaElement | null>(null);

function espandi() {
  isExpanded.value = true;
  nextTick(() => campo.value?.focus());
}

const form = useForm({
  corpo: '',
});

const charCount = computed(() => form.corpo.length);
const MAX_CHARS = 5000;
const isOverLimit = computed(() => charCount.value > MAX_CHARS);

function submit() {
  if (!form.corpo.trim() || isOverLimit.value) return;

  const indirizzo = props.url ?? route(generateRoute('segnalazioni.commenti.store'), { segnalazione: props.segnalazioneId });

  form.transform((dati) => ({ ...dati, ...(props.dati ?? {}) })).post(indirizzo, {
    preserveScroll: true,
    ...(props.ricarica ? { preserveState: true, only: props.ricarica, showProgress: false } : {}),
    onSuccess: () => {
      form.reset('corpo');
      isExpanded.value = false;
      emit('inviato');
    },
  });
}
</script>

<template>
  <!-- Stile studio (scheda segnalazione): campo pronto subito sotto i commenti, coerente col mockup -->
  <div v-if="stile === 'studio'" :data-discussione="chiave">
    <p v-if="!canComment" class="pt-1 text-xs text-muted-foreground">
      {{ trans('commenti.thread_chiuso') }}
    </p>
    <p v-else-if="!canCreate" class="pt-1 text-xs text-muted-foreground">
      {{ trans('commenti.no_permesso_commentare') }}
    </p>
    <form v-else class="space-y-2 border-t border-border/70 pt-3" @submit.prevent="submit">
      <textarea
        ref="campo"
        v-model="form.corpo"
        name="corpo"
        rows="2"
        :placeholder="trans('commenti.placeholder')"
        class="w-full resize-none rounded-lg border border-border bg-card px-3 py-2 text-[13px] text-foreground placeholder:text-muted-foreground focus:border-foreground focus:outline-none"
        @keydown.ctrl.enter="submit"
        @keydown.meta.enter="submit"
      />
      <p v-if="form.errors.corpo" class="text-xs text-red-600 dark:text-red-400">
        {{ form.errors.corpo }}
      </p>
      <div class="flex items-center justify-between gap-2">
        <span class="text-xs text-muted-foreground">Pubblicazione immediata per lo studio.</span>
        <button
          type="submit"
          :disabled="form.processing || !form.corpo.trim() || isOverLimit"
          class="inline-flex h-[30px] cursor-pointer items-center gap-1.5 rounded-lg bg-neutral-950 px-3 text-xs font-medium text-white transition-colors hover:bg-neutral-800 disabled:cursor-not-allowed disabled:opacity-60 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
        >
          <Send class="size-3.5 shrink-0" aria-hidden="true" />
          <span>{{ trans('commenti.invia') }}</span>
        </button>
      </div>
    </form>
  </div>

  <!-- Il margine lo decide chi mette il modulo (la discussione, la scheda della segnalazione): qui nessuno, che si sommerebbe al suo. -->
  <div v-else :data-discussione="chiave">
    <!-- Thread chiuso -->
    <div
      v-if="!canComment"
      class="flex items-center gap-2 px-4 py-3 rounded-lg bg-slate-50 dark:bg-slate-900/40 border border-dashed border-slate-200 dark:border-slate-700 text-sm text-slate-500 dark:text-slate-400"
    >
      <Lock class="w-4 h-4 shrink-0" />
      <span>{{ trans('commenti.thread_chiuso') }}</span>
    </div>

    <!-- Nessun permesso -->
    <div
      v-else-if="!canCreate"
      class="flex items-center gap-2 px-4 py-3 rounded-lg bg-slate-50 dark:bg-slate-900/40 border border-dashed border-slate-200 dark:border-slate-700 text-sm text-slate-500 dark:text-slate-400"
    >
      <Lock class="w-4 h-4 shrink-0" />
      <span>{{ trans('commenti.no_permesso_commentare') }}</span>
    </div>

    <!-- Form commento -->
    <div v-else>
      <!-- Trigger collassato -->
      <button
        v-if="!isExpanded"
        @click="espandi"
        class="w-full flex items-center gap-3 px-4 py-3 rounded-lg border border-dashed border-neutral-300 dark:border-neutral-700 bg-card text-sm text-muted-foreground hover:border-neutral-400 dark:hover:border-neutral-600 hover:text-foreground transition-all cursor-text"
      >
        <MessageSquarePlus class="w-4 h-4 shrink-0" />
        <span>{{ trans('commenti.scrivi_commento') }}</span>
      </button>

      <!-- Form espanso -->
      <form
        v-else
        @submit.prevent="submit"
        class="rounded-lg border border-border bg-card shadow-sm overflow-hidden transition-all focus-within:border-neutral-400 dark:focus-within:border-neutral-600"
      >
        <textarea
          ref="campo"
          name="corpo"
          v-model="form.corpo"
          :placeholder="trans('commenti.placeholder')"
          rows="4"
          autofocus
          class="w-full resize-none px-4 pt-3 pb-2 text-sm text-foreground bg-transparent border-0 outline-none placeholder:text-muted-foreground"
          @keydown.ctrl.enter="submit"
          @keydown.meta.enter="submit"
        />

        <!-- Footer form -->
        <div class="flex items-center justify-between px-4 py-2 border-t border-border bg-muted/30">
          <span
            class="text-xs tabular-nums transition-colors"
            :class="isOverLimit ? 'text-red-500 font-semibold' : 'text-muted-foreground'"
          >
            {{ charCount }}/{{ MAX_CHARS }}
          </span>

          <div class="flex items-center gap-2">
            <button
              type="button"
              @click="isExpanded = false; form.reset('corpo'); emit('annullato')"
              class="inline-flex h-[30px] cursor-pointer items-center gap-1 rounded-lg px-2.5 text-xs font-medium text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
            >
              <X class="size-3.5 shrink-0" aria-hidden="true" />
              <span>{{ trans('commenti.cancel') }}</span>
            </button>
            <button
              type="submit"
              :disabled="form.processing || !form.corpo.trim() || isOverLimit"
              class="inline-flex h-[30px] cursor-pointer items-center gap-1.5 rounded-lg bg-slate-900 px-3 text-xs font-semibold text-white shadow-2xs transition-colors hover:bg-slate-800 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-slate-100 dark:text-slate-900 dark:hover:bg-slate-200"
            >
              <Send class="size-3.5 shrink-0" aria-hidden="true" />
              <span>{{ form.processing ? trans('commenti.invio_in_corso') : trans('commenti.invia') }}</span>
            </button>
          </div>
        </div>

        <p v-if="form.errors.corpo" class="px-4 pb-2 text-xs text-red-500">
          {{ form.errors.corpo }}
        </p>
      </form>
    </div>
  </div>
</template>
