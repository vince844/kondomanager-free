<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { ref, computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import MoneyInput from '@/components/MoneyInput.vue';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { AlertTriangle, ArrowRightLeft, Wallet, Lightbulb, Info } from 'lucide-vue-next';
import { useCurrencyFormatter } from '@/composables/useCurrencyFormatter';
import { destinazioniAmmesse, TIPO_MISTO } from '@/lib/gestionale/pianiRate/budgetMovements';
import { centesimiDaImporto } from '@/lib/gestionale/pianiRate/totaliPerTipo';

const props = defineProps<{
  show: boolean;
  pianoRateId: number;
  condominioId: number;
  // Sources deve avere importo_residuo (int) per la logica e formatted_residuo (string) per la UI
  // `tipo` manca sulle sorgenti dei piani straordinari (sono fatture): lì il filtro delle destinazioni lascia passare tutto. Altrimenti è «spesa», «entrata» o «misto».
  sources: Array<{ id: number; nome: string; importo_residuo: number; formatted_residuo: string; tipo?: string | null }>;
  destinations: Array<{ id: number; nome: string; tipo?: string | null }>;
  // Se il server ha tolto dai menu delle voci per un importo negativo (`BudgetMovementService::speseNegativeFuoriDaiMenu`): le sorgenti, se l'avviso della pagina
  // nomina una voce del piano; le destinazioni, anche per una voce di spesa scritta con il meno. Il modale lo dice solo sotto il menu che le ha perse.
  speseNegativeFuori?: { sorgenti: boolean; destinazioni: boolean } | null;
}>();

const emit = defineEmits(['update:show', 'success']);
const { euro } = useCurrencyFormatter();

const form = useForm({
  source_id: '',
  destination_id: '',
  amount: '',
  reason: '',
});

// Computed per ottenere il saldo della sorgente selezionata
const selectedSource = computed(() => {
  return props.sources.find(s => s.id === Number(form.source_id));
});

// Si sposta fra voci dello stesso tipo, quello del segno con cui il motore le distribuisce: il totale del piano è la somma delle voci con quel segno, e fra una spesa e un'entrata cambierebbe.
const destinazioniOfferte = computed(() => destinazioniAmmesse(props.destinations, selectedSource.value));

// Le frasi sul tipo valgono dove le sorgenti hanno il tipo (le voci di un piano ordinario). Nei piani straordinari le sorgenti sono fatture, senza tipo: il filtro lascia passare tutto.
const sorgentiConTipo = computed(() => props.sources.some(s => !!s.tipo));

// Cambiando la sorgente, una destinazione che non è più offerta si svuota: non resterebbe scelta una voce che il menu non mostra.
watch(() => form.source_id, () => {
  if (form.destination_id && !destinazioniOfferte.value.some(d => String(d.id) === form.destination_id)) {
    form.destination_id = '';
  }
});

// L'importo con la virgola, come nelle altre finestre del denaro (1.13.0-beta.2): il campo manda «1.200,00», e il server lo accetta così.
const moneyOptions = { prefix: '', suffix: '', thousands: '.', decimal: ',', precision: 2, allowBlank: true, masked: true, disableNegative: true };

// L'importo in centesimi, letto dalla cifra italiana: prima `parseFloat` leggeva «1.300,00» come € 1,30.
const importoCents = computed(() => centesimiDaImporto(form.amount));

// Validazione Importo: Confrontiamo Centesimi con Centesimi per evitare errori di virgola mobile
const isAmountValid = computed(() => {
  if (!form.amount || !selectedSource.value) return true;

  // Il residuo arriva dal backend GIÀ in centesimi
  return importoCents.value <= selectedSource.value.importo_residuo;
});

const submit = () => {
  if (!isAmountValid.value) return;

  // Usa la rotta corretta col prefisso admin
  form.post(route('admin.gestionale.piani-rate.move-budget', { 
      condominio: props.condominioId,
      pianoRate: props.pianoRateId 
  }), {
    onSuccess: () => {
      form.reset();
      emit('update:show', false);
      emit('success');
    },
  });
};

// Reset form quando si apre la modale
watch(() => props.show, (val) => {
    if (val) form.reset();
});
</script>

<template>
  <Dialog :open="show" @update:open="$emit('update:show', $event)">
    <DialogContent class="sm:max-w-[600px]">
      <DialogHeader>
        <DialogTitle class="flex items-center gap-2 text-indigo-700 dark:text-indigo-300">
          <ArrowRightLeft class="w-5 h-5" /> Sposta Budget (Bilancio Liquido)
        </DialogTitle>
        <DialogDescription>
          Rialloca fondi da una voce all'altra senza modificare il totale del piano rate.
        </DialogDescription>
      </DialogHeader>

      <div class="grid gap-4 py-4">

        <div class="bg-blue-50/80 border border-blue-200 rounded-lg p-4 space-y-3 dark:bg-blue-950/30 dark:border-blue-800">
            <div class="flex items-start gap-3">
                <div class="bg-blue-100 p-1.5 rounded-full shrink-0 dark:bg-blue-900/40">
                    <Info class="w-4 h-4 text-blue-700 dark:text-blue-300" />
                </div>
                <div class="text-sm text-blue-900 dark:text-blue-300">
                    <strong>Come funziona:</strong>
                    Stai modificando la destinazione d'uso interna dei fondi.
                    <span class="block mt-1 text-blue-800/80 dark:text-blue-300/80">
                        Le rate già emesse ai condomini <strong>NON VERRANNO RICALCOLATE</strong>.
                        La voce che cede i fondi resta scoperta di quell'importo, e il recupero <strong>non è automatico</strong>.
                        Finché l'esercizio è in corso comparirà come voce da finanziare la prossima volta che ricalcoli o crei un piano rate
                        dello stesso esercizio, con l'indicazione che il residuo viene da uno spostamento.
                        <!-- Decisione 1159 (c): dopo l'apertura il residuo lo recupera il conguaglio, al futuro (1157). -->
                        Dopo l'apertura del nuovo esercizio non si mette più a rate: lo recupererà il conguaglio, quando si approverà il rendiconto.
                    </span>
                </div>
            </div>
            
            <div class="flex items-start gap-3 border-t border-blue-200/60 pt-3">
                <div class="bg-amber-100 p-1.5 rounded-full shrink-0 dark:bg-amber-900/40">
                    <Lightbulb class="w-4 h-4 text-amber-700 dark:text-amber-300" />
                </div>
                <div class="text-xs text-slate-700 dark:text-neutral-300">
                    <strong>Esempio pratico:</strong>
                    Hai avanzato € 200 dalle "Pulizie" e si rompe il cancello?
                    Sposta € 200 su "Manutenzione Cancello".
                    Il totale del piano non cambia, ma ora hai la copertura contabile corretta per pagare il fabbro.
                </div>
            </div>
        </div>
        
        <div class="grid gap-2">
          <Label>Preleva da (Sorgente)</Label>
          <Select v-model="form.source_id">
            <SelectTrigger :class="{'border-red-500': form.errors.source_id}">
              <SelectValue placeholder="Seleziona voce..." />
            </SelectTrigger>
            
            <SelectContent 
                position="popper" 
                :style="{ width: 'var(--reka-select-trigger-width)' }" 
                class="max-h-[200px]"
            >
         
              <SelectItem 
                v-for="source in sources" 
                :key="source.id" 
                :value="String(source.id)"
                :disabled="source.importo_residuo <= 0 || source.tipo === TIPO_MISTO"
              >
                <template v-if="source.tipo === TIPO_MISTO">{{ source.nome }} (capitolo con spese ed entrate: non si sposta)</template>
                <template v-else>{{ source.nome }} (Disp: € {{ source.formatted_residuo }})</template>
              </SelectItem>
            </SelectContent>
          </Select>
          <p v-if="selectedSource" class="text-xs text-emerald-600 font-medium flex items-center gap-1 dark:text-emerald-400">
              <Wallet class="w-3 h-3" /> Disponibili: {{ euro(selectedSource.importo_residuo) }}
          </p>
          <!-- Le sorgenti arrivano dal server senza le voci che l'avviso della spesa negativa nomina (`BudgetMovementService::sorgentiPerLaPagina`). -->
          <p v-if="sorgentiConTipo && speseNegativeFuori?.sorgenti" class="text-xs text-muted-foreground">
            Non si offrono le voci che il piano conta con un importo negativo, né i capitoli che le ripartiscono: l'avviso in cima alla pagina le nomina.
          </p>
          <span v-if="form.errors.source_id" class="text-xs text-red-500">{{ form.errors.source_id }}</span>
        </div>

        <div class="grid gap-2">
          <Label>Sposta su (Destinazione)</Label>
          <Select v-model="form.destination_id">
            <SelectTrigger :class="{'border-red-500': form.errors.destination_id}">
              <SelectValue placeholder="Seleziona destinazione..." />
            </SelectTrigger>
            
            <SelectContent 
                position="popper" 
                :style="{ width: 'var(--reka-select-trigger-width)' }"
                class="max-h-[200px]"
            >
              <SelectItem 
                v-for="dest in destinazioniOfferte" 
                :key="dest.id" 
                :value="String(dest.id)"
                :disabled="dest.id === Number(form.source_id)"
              >
                {{ dest.nome }}
              </SelectItem>
            </SelectContent>
          </Select>
          <p v-if="sorgentiConTipo" class="text-xs text-muted-foreground">
            Si sposta fra voci dello stesso tipo: spese con spese, entrate con entrate. Non si offrono i capitoli con spese ed entrate insieme, né le voci che si
            sovrapporrebbero a un capitolo o ai sottoconti già nel piano: sposta il budget sulla voce che c'è.<template v-if="speseNegativeFuori?.destinazioni"> Non si
            offrono neanche le voci di spesa scritte con il meno, che il piano addebiterebbe in positivo, né i capitoli che le
            ripartiscono<template v-if="speseNegativeFuori?.sorgenti">, né le voci che l'avviso della pagina nomina</template>.</template>
          </p>
          <span v-if="form.errors.destination_id" class="text-xs text-red-500">{{ form.errors.destination_id }}</span>
        </div>

        <div class="grid grid-cols-2 gap-4">
            <div class="grid gap-2">
              <Label>Importo (€)</Label>
              <div class="relative">
                  <MoneyInput
                    v-model="form.amount"
                    :money-options="moneyOptions"
                    :class="['h-9', { 'border-red-500': !isAmountValid || form.errors.amount }]"
                    placeholder="0,00"
                    data-testid="importo-sposta-spesa"
                  />
                  <div v-if="!isAmountValid && form.amount" class="absolute right-2 top-2.5 text-red-500">
                      <AlertTriangle class="w-4 h-4" />
                  </div>
              </div>
              <span v-if="!isAmountValid" class="text-xs text-red-500 font-bold">Importo superiore alla disponibilità!</span>
              <span v-if="form.errors.amount" class="text-xs text-red-500">{{ form.errors.amount }}</span>
            </div>

            <div class="grid gap-2">
              <Label>Motivazione</Label>
              <Input v-model="form.reason" placeholder="Es. Rottura Cancello" :class="{'border-red-500': form.errors.reason}" />
              <span v-if="form.errors.reason" class="text-xs text-red-500">{{ form.errors.reason }}</span>
            </div>
        </div>

      </div>

      <DialogFooter>
        <Button variant="outline" @click="$emit('update:show', false)">Annulla</Button>
        <Button 
            class="bg-indigo-600 hover:bg-indigo-700 whitespace-nowrap" 
            :disabled="form.processing || !isAmountValid || importoCents <= 0 || !form.source_id || !form.destination_id"
            @click="submit"
        >
            <ArrowRightLeft class="w-4 h-4 mr-2" /> Esegui spostamento
        </Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>