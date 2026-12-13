<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * «Duplica tabella» (Coda 1015, decisione 1266): dal menu della riga dell'elenco delle tabelle. Chiede solo il nome della copia, proposto dal server
 * («Riscaldamento (copia)», o «(copia 2)» se c'è già); il testo dice che cosa si copia e che cosa no. Dopo la copia il server apre la pagina dei
 * millesimi della copia.
 */
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { Copy } from 'lucide-vue-next';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { usePermission } from '@/composables/permissions';
import type { Tabella } from '@/types/gestionale/tabelle';

const props = defineProps<{ open: boolean; tabella: Tabella; condominioId: number }>();
const emit = defineEmits<{ 'update:open': [boolean] }>();

const { generateRoute } = usePermission();

const form = useForm({ nome: '' });

// Ogni volta che la finestra si apre il nome è quello proposto dal server, e gli errori di prima non restano.
watch(() => props.open, (aperta) => {
  if (!aperta) return;
  form.reset();
  form.clearErrors();
  form.nome = props.tabella.nome_copia ?? `${props.tabella.nome} (copia)`;
});

const unita = computed(() => props.tabella.immobili_count ?? 0);
const frase = computed(() => (unita.value === 1 ? 'dell\'unità' : `delle ${unita.value} unità`));
// Rilievo B7 dello scettico della tappa 2: una tabella senza unità non ha millesimi da copiare, e «delle 0 unità» non è una frase.
const cosaCopio = computed(() => unita.value === 0
  ? 'Copio la tabella, che non ha ancora unità, con il tipo, la palazzina o la scala, i decimali, la descrizione e le regole di calcolo.'
  : `Copio i millesimi ${frase.value} con i coefficienti, il tipo, la palazzina o la scala, i decimali, la descrizione e le regole di calcolo.`);

function duplica() {
  if (form.processing || form.nome.trim() === '') return;
  form.post(route(generateRoute('gestionale.tabelle.duplica'), { condominio: props.condominioId, tabella: props.tabella.id }), {
    preserveScroll: true,
    onSuccess: () => emit('update:open', false),
  });
}
</script>

<template>
  <Dialog :open="open" @update:open="emit('update:open', $event)">
    <DialogContent class="sm:max-w-[520px]" data-test="duplica-finestra">
      <DialogHeader>
        <DialogTitle>Duplica «{{ tabella.nome }}»</DialogTitle>
        <DialogDescription class="sr-only">Crea una copia della tabella millesimale con un altro nome.</DialogDescription>
      </DialogHeader>

      <div class="grid gap-3">
        <div class="grid gap-1.5">
          <Label for="nome-della-copia" class="text-sm font-medium text-slate-900 dark:text-slate-100">Nome della copia</Label>
          <Input id="nome-della-copia" v-model="form.nome" maxlength="255" data-test="duplica-nome" @keydown.enter.prevent="duplica" />
          <p v-if="form.errors.nome" class="text-xs font-medium text-red-600" data-test="duplica-errore">{{ form.errors.nome }}</p>
        </div>

        <p class="text-sm text-slate-500 dark:text-slate-400" data-test="duplica-testo">
          {{ cosaCopio }}
          Nessuna voce di spesa usa la copia finché non la scegli; «{{ tabella.nome }}» resta com'è. Dopo apro la pagina dei millesimi della copia.
        </p>
      </div>

      <DialogFooter>
        <Button type="button" variant="outline" class="h-[30px]" :disabled="form.processing" @click="emit('update:open', false)">Annulla</Button>
        <Button type="button" class="h-[30px] gap-1.5 bg-neutral-950 text-white hover:bg-neutral-800 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
                :disabled="form.processing || form.nome.trim() === ''" data-test="duplica-conferma" @click="duplica">
          <Copy class="h-4 w-4" />
          Duplica
        </Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
