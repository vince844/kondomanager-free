<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * «N saldi: scegli l'unità» nella schermata di conferma dell'importazione: i saldi del riparto il cui numero corrisponde a più unità.
 *
 * Il menu di ogni saldo parte vuoto: l'unità consigliata (l'unica in cui compare la persona del saldo) è scritta sotto, e si prende solo
 * scegliendola, o con «Usa i consigli», che sceglie tutte le consigliate dei saldi ancora senza unità. Le scelte le salva il server
 * (`ImportController::decidi`); finché un saldo non ha la sua unità «Importa» resta spento.
 */
import { computed } from 'vue';
import vSelect from 'vue-select';
import 'vue-select/dist/vue-select.css';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import { Info } from 'lucide-vue-next';

export type SaldoDaAssegnare = {
  chiave: string;
  /** `null`: il saldo non è intestato a una persona (titolari cessati, saldo sull'unità). */
  persona: string | null;
  /** Il saldo di un titolare cessato, portato sull'unità senza persona. */
  cessato?: boolean;
  /** La riga del file da cui viene il saldo. */
  riga?: number | null;
  unita_del_riparto: string;
  importo: string;
  verso: 'debito' | 'credito' | 'zero';
  candidate: { chiave: string; descrizione: string; persone: string[] }[];
  consigliata: string | null;
  /** In quante candidate compare la persona del saldo. */
  compare_in: number;
  scelta: string | null;
};

const props = defineProps<{ saldi: SaldoDaAssegnare[]; inviando?: boolean }>();

const emit = defineEmits<{
  (e: 'scegli', chiave: string, unita: string): void;
  (e: 'usa-consigli'): void;
}>();

const titolo = computed(() => (props.saldi.length === 1 ? '1 saldo: scegli l\'unità' : `${props.saldi.length} saldi: scegli l'unità`));

/** I consigli che «Usa i consigli» prenderebbe: i saldi con una consigliata e ancora senza unità. */
const consigliDaUsare = computed(() => props.saldi.filter((s) => s.consigliata && !s.scelta).length);

function opzioni(s: SaldoDaAssegnare) {
  return s.candidate.map((c) => ({
    chiave: c.chiave,
    etichetta: `${c.descrizione} — ${c.persone.length ? c.persone.join(', ') : 'nessuna persona'}`,
  }));
}

const chiaveDi = (o: { chiave: string }) => o.chiave;

function scegli(s: SaldoDaAssegnare, unita: string | null) {
  if (unita && unita !== s.scelta) emit('scegli', s.chiave, unita);
}

/** Il numero come lo stampa il riparto, senza gli zeri davanti: «01» → «1». */
function numero(s: SaldoDaAssegnare): string {
  return s.unita_del_riparto.replace(/^0+(?=.)/, '');
}

function verso(s: SaldoDaAssegnare): string {
  return s.verso === 'debito' ? ' a debito' : s.verso === 'credito' ? ' a credito' : '';
}

function descrizione(s: SaldoDaAssegnare, chiave: string | null): string {
  return s.candidate.find((c) => c.chiave === chiave)?.descrizione ?? chiave ?? '';
}

const PAROLE: Record<number, string> = { 2: 'due', 3: 'tre', 4: 'quattro', 5: 'cinque' };

function nessunConsiglio(s: SaldoDaAssegnare): string {
  if (!s.persona && s.cessato) return 'Nessun consiglio: è il saldo di un titolare cessato. La riga del riparto dice di chi era.';
  if (!s.persona) return 'Nessun consiglio: il saldo non è intestato a una persona.';
  if (s.compare_in > 1) return `Nessun consiglio: ${s.persona} compare in più d'una.`;
  const quante = s.candidate.length;
  return `Nessun consiglio: ${s.persona} non compare in nessuna ${quante === 2 ? 'delle due' : `delle ${PAROLE[quante] ?? quante}`}.`;
}
</script>

<template>
  <Card class="border-amber-300 bg-amber-50/60 dark:border-amber-900/60 dark:bg-amber-950/20" data-saldi-da-assegnare>
    <CardHeader class="flex-row items-start justify-between gap-4 space-y-0">
      <div class="space-y-1.5">
        <CardTitle class="flex items-center gap-2 text-base">
          <Info class="h-4 w-4 text-amber-600 dark:text-amber-400" />
          {{ titolo }}
        </CardTitle>
        <CardDescription>
          Il riparto porta solo il numero dell'unità, e con quel numero ce ne sono più d'una. Dove la persona del saldo compare in una sola, te
          la consiglio.
        </CardDescription>
      </div>
      <Button
        v-if="consigliDaUsare > 0"
        size="sm"
        variant="outline"
        class="shrink-0 bg-background"
        :disabled="inviando"
        data-azione="usa-consigli"
        @click="emit('usa-consigli')"
      >
        Usa i consigli ({{ consigliDaUsare }})
      </Button>
    </CardHeader>

    <CardContent class="space-y-2">
      <div
        v-for="s in props.saldi"
        :key="s.chiave"
        class="rounded-md border bg-background p-3 text-sm"
        :class="s.scelta ? 'border-emerald-300 dark:border-emerald-900/60' : ''"
        data-saldo
      >
        <div class="flex flex-col gap-2 md:flex-row md:items-center md:justify-between">
          <div class="flex flex-wrap items-center gap-2">
            <Badge variant="outline">saldo</Badge>
            <span v-if="s.persona" class="font-medium">{{ s.persona }}</span>
            <span v-else class="font-medium">{{ s.cessato ? 'titolare cessato' : 'senza persona' }}</span>
            <span class="text-muted-foreground">— unità «{{ numero(s) }}» del riparto<template v-if="s.riga">, riga {{ s.riga }}</template> · {{ s.importo }}{{ verso(s) }}</span>
          </div>
          <div class="menu-campo w-full md:w-96 md:shrink-0" data-menu-unita>
            <v-select
              :options="opzioni(s)"
              label="etichetta"
              :reduce="chiaveDi"
              :model-value="s.scelta"
              :clearable="false"
              :disabled="inviando"
              placeholder="Scegli l'unità…"
              class="bg-background text-sm"
              @update:model-value="scegli(s, $event)"
            />
          </div>
        </div>

        <p v-if="s.consigliata" class="mt-2 flex flex-wrap items-center gap-2 text-xs text-muted-foreground" data-consiglio>
          <Badge variant="outline" class="border-emerald-300 text-emerald-700 dark:border-emerald-900/60 dark:text-emerald-400">consigliata</Badge>
          <span>{{ descrizione(s, s.consigliata) }}: è l'unica in cui compare {{ s.persona }}.</span>
        </p>
        <p v-else class="mt-2 text-xs text-muted-foreground" data-consiglio>{{ nessunConsiglio(s) }}</p>
      </div>

      <p class="pt-1 text-xs text-muted-foreground">
        «Importa» resta spento finché non scegli. In alternativa «Importa senza i saldi» e li scrivi a mano.
      </p>
    </CardContent>
  </Card>
</template>
