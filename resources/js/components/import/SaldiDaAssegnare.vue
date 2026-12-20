<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * I saldi del riparto il cui numero corrisponde a più unità, nella schermata di conferma dell'importazione: una riga per saldo.
 *
 * Il menu di ogni saldo parte vuoto: l'unità consigliata (l'unica in cui compare la persona del saldo) è scritta sotto, e si prende solo
 * scegliendola, o con «Usa i consigli» della pagina, che sceglie tutte le consigliate dei saldi ancora senza unità. Le scelte le salva il
 * server (`ImportController::decidi`); finché un saldo non ha la sua unità «Importa» resta spento.
 */
import BadgeElenco from '@/components/BadgeElenco.vue';
import MenuFiltroSelect from '@/components/MenuFiltroSelect.vue';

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

defineProps<{ saldi: SaldoDaAssegnare[] }>();

const emit = defineEmits<{ (e: 'scegli', chiave: string, unita: string): void }>();

function opzioni(s: SaldoDaAssegnare) {
  return s.candidate.map((c) => ({
    value: c.chiave,
    label: `${c.descrizione}, ${c.persone.length ? c.persone.join(', ') : 'nessuna persona'}`,
  }));
}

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

function etichettaMenu(s: SaldoDaAssegnare): string {
  const chi = s.persona ?? (s.cessato ? 'titolare cessato' : 'senza persona');
  return `Unità per il saldo di ${chi}, unità ${numero(s)}`;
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
  <div
    v-for="s in saldi"
    :key="s.chiave"
    class="flex flex-col gap-2 px-3.5 py-2.5 sm:flex-row sm:items-center sm:gap-4"
    data-saldo
  >
    <div class="min-w-0 flex-1 text-[13px] leading-snug break-words">
      <p class="flex flex-wrap items-center gap-x-2 gap-y-0.5">
        <span class="font-semibold text-foreground">{{ s.persona ?? (s.cessato ? 'Titolare cessato' : 'Senza persona') }}</span>
        <span class="text-muted-foreground tabular-nums">
          <span class="whitespace-nowrap" data-importo>{{ s.importo }}{{ verso(s) }}</span> · unità {{ numero(s) }} del riparto<template v-if="s.riga">, riga {{ s.riga }}</template>
        </span>
      </p>
      <p v-if="s.consigliata" class="mt-0.5 flex flex-wrap items-center gap-1.5 text-xs text-muted-foreground" data-consiglio>
        <BadgeElenco tono="azzurro">consigliata</BadgeElenco>
        <span>{{ descrizione(s, s.consigliata) }}: è l'unica in cui compare {{ s.persona }}.</span>
      </p>
      <p v-else class="mt-0.5 text-xs text-muted-foreground" data-consiglio>{{ nessunConsiglio(s) }}</p>
    </div>
    <div class="w-full min-w-0 shrink-0 sm:w-64 xl:w-72" data-menu-unita>
      <MenuFiltroSelect
        :model-value="s.scelta"
        :options="opzioni(s)"
        :clearable="false"
        :aria-label="etichettaMenu(s)"
        placeholder="Scegli l'unità…"
        @update:model-value="scegli(s, $event)"
      />
    </div>
  </div>
</template>
