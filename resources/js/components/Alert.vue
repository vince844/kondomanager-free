<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { Alert, AlertDescription } from '@/components/ui/alert'
import { ref, onMounted, onBeforeUnmount, watch } from 'vue';
import { X } from 'lucide-vue-next';
import type { Flash } from '@/types/flash';

const props = defineProps<Flash>()

const showNotification = ref(false);
let timer: ReturnType<typeof setTimeout> | null = null;

/**
 * Gli avvisi di ERRORE non scompaiono più da soli.
 *
 * Un errore spiega perché un'operazione è stata rifiutata e cosa fare invece:
 * farlo svanire dopo tre secondi equivale a negare senza spiegare — chi distoglie
 * lo sguardo un istante vede solo che "non è successo niente". Successi e note
 * informative possono invece autochiudersi, perché comunicano che è andato tutto bene.
 */
const autoChiude = () => props.type !== 'error' && props.type !== 'warning';

const hideFlash = () => {
  showNotification.value = false;
};

/** Accende l'avviso e, per un successo o una nota, riparte il tempo della chiusura. */
const mostra = () => {
  showNotification.value = true;
  if (timer) clearTimeout(timer);
  timer = null;

  // NB: qui in precedenza si azzerava anche `usePage().props.flash`, mutando lo
  // stato globale condiviso da tutte le pagine. Oltre a essere un effetto
  // collaterale fuori posto, lasciava il canale sporco per i messaggi successivi.
  if (autoChiude()) {
    timer = setTimeout(hideFlash, 6000);
  }
};

onMounted(mostra);

// Un messaggio nuovo con la pagina ancora montata (Inertia riusa il componente fra due salvataggi): l'avviso si riaccende, anche se il primo si era
// già chiuso da solo o con la X.
watch(() => [props.message, props.type], mostra);

onBeforeUnmount(() => {
  if (timer) clearTimeout(timer);
});
</script>

<template>
  <!-- Le varianti hanno `pl-4`, non `px-4`: la fusione delle classi tiene l'ultima, e un `px-4` dopo `pr-10` toglieva lo spazio della X, che finiva sopra il testo. -->
  <Alert
    v-if="showNotification"
    class="relative pr-10"
    :class="{'bg-green-100 border border-green-400 text-green-700 pl-4 py-3 rounded': type === 'success',
            'bg-red-100 border border-red-400 text-red-700 pl-4 py-3 rounded': type === 'error',
            'bg-yellow-100 border border-yellow-400 text-yellow-700 pl-4 py-3 rounded': type === 'warning',
            'bg-blue-100 border border-blue-400 text-blue-700 pl-4 py-3 rounded': type === 'info'
            }"
    >
    <AlertDescription class="font-medium">
      {{ message }}
    </AlertDescription>

    <button
      type="button"
      class="absolute right-2 top-2 rounded p-1 opacity-60 transition hover:opacity-100"
      aria-label="Chiudi avviso"
      @click="hideFlash"
    >
      <X class="h-4 w-4" />
    </button>
  </Alert>
</template>
