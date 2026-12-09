<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Le righe di un controllo del passo 1 del wizard (1.13.0-beta.2, decisione 1228, bozza B). Con le registrazioni, il riquadro «Per tipo»: una riga per tipo
 * con quante sono, il periodo e il totale; la freccia apre le prime righe e «e altre N · vedile nell'elenco»; in fondo il totale. Con un tipo solo e tutte
 * le righe mandate, le righe si vedono subito. Le altre righe (i piani, le voci, le rate da emettere) in colonna: descrizione, data, importo. Ogni
 * collegamento porta il segno del ritorno all'apertura (1229 (1)).
 */
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { ChevronRight } from 'lucide-vue-next';
import { euro } from '@/lib/gestionale/fatture/fatturaRettificata';
import { giornoItaliano } from '@/lib/giorno';
import { conIlRitorno } from '@/lib/gestionale/esercizi/ritornoAllApertura';

export interface RigaDelControllo { descrizione: string; href?: string; data?: string | null; importo?: number | null; nota?: string | null }
export interface GruppoDelControllo { tipo: string; etichetta: string; numero: number; dal: string; al: string; importo: number; righe: RigaDelControllo[]; altre: number }

const props = defineProps<{
  chiave: string;
  righe: RigaDelControllo[];
  altre: number;
  gruppi: GruppoDelControllo[] | null;
  elenco: { etichetta: string; href: string } | null;
}>();

const aperti = ref<Record<string, boolean>>({});
const giorno = (d: string) => giornoItaliano(d);
/** «dal 05/01 al 25/01/2025»; con due anni, le due date intere. */
const periodo = (g: GruppoDelControllo) => {
  if (g.dal === g.al) return giorno(g.dal);
  const dal = g.dal.slice(0, 4) === g.al.slice(0, 4) ? giorno(g.dal).slice(0, 5) : giorno(g.dal);
  return `dal ${dal} al ${giorno(g.al)}`;
};
/** Un tipo solo, con tutte le sue righe mandate: si vedono subito, senza la riga del tipo. */
const subito = computed(() => props.gruppi !== null && props.gruppi.length === 1 && props.gruppi[0].altre === 0);
const totale = computed(() => (props.gruppi ?? []).reduce((t, g) => ({ numero: t.numero + g.numero, importo: t.importo + g.importo }), { numero: 0, importo: 0 }));
const conDate = computed(() => props.righe.some((r) => r.data));
const conImporti = computed(() => props.righe.some((r) => r.importo !== null && r.importo !== undefined));

const RIQUADRO = 'mt-2 max-w-[780px] overflow-hidden rounded-lg border border-border text-xs';
const COLLEGAMENTO_RIGA = 'break-words text-foreground underline-offset-2 hover:underline';
</script>

<template>
  <!-- Le registrazioni per tipo -->
  <div v-if="gruppi && gruppi.length" :class="RIQUADRO" data-testid="per-tipo">
    <p class="border-b border-border bg-muted/40 px-3 py-1.5 text-[11px] font-semibold text-muted-foreground">Per tipo</p>
    <template v-if="subito">
      <div v-for="(r, i) in gruppi[0].righe" :key="i" class="grid grid-cols-[minmax(0,1fr)_auto_auto] items-baseline gap-x-4 px-3 py-1.5" :class="i > 0 ? 'border-t border-dashed border-border' : ''"
        data-testid="riga-per-tipo">
        <span class="min-w-0"><Link v-if="r.href" :href="conIlRitorno(r.href)" prefetch :class="COLLEGAMENTO_RIGA">{{ r.descrizione }}</Link><template v-else>{{ r.descrizione }}</template>
          <span v-if="r.nota" class="block text-[11px] text-muted-foreground">{{ r.nota }}</span></span>
        <span class="text-muted-foreground tabular-nums">{{ r.data ? giorno(r.data) : '' }}</span>
        <span class="text-right tabular-nums">{{ r.importo !== null && r.importo !== undefined ? euro(r.importo) : '' }}</span>
      </div>
    </template>
    <template v-else>
      <div v-for="(g, gi) in gruppi" :key="g.tipo" :class="gi > 0 ? 'border-t border-border' : ''" :data-gruppo="g.tipo">
        <button type="button" class="grid w-full grid-cols-[16px_32px_minmax(0,1fr)_auto] items-center gap-x-2 px-3 py-2 text-left hover:bg-muted/40 sm:grid-cols-[16px_32px_minmax(0,1fr)_auto_auto] sm:gap-x-4"
          :aria-expanded="aperti[g.tipo] ? 'true' : 'false'" data-testid="apri-il-tipo" @click="aperti[g.tipo] = !aperti[g.tipo]">
          <ChevronRight class="size-3.5 text-muted-foreground transition-transform" :class="{ 'rotate-90': aperti[g.tipo] }" aria-hidden="true" />
          <span class="text-right font-semibold tabular-nums">{{ g.numero }}</span>
          <span class="min-w-0 font-medium">{{ g.etichetta }}</span>
          <span class="hidden text-muted-foreground tabular-nums sm:inline">{{ periodo(g) }}</span>
          <span class="text-right font-semibold tabular-nums">{{ euro(g.importo) }}</span>
        </button>
        <div v-if="aperti[g.tipo]" class="border-t border-dashed border-border" data-testid="righe-del-tipo">
          <div v-for="(r, i) in g.righe" :key="i" class="grid grid-cols-[minmax(0,1fr)_auto_auto] items-baseline gap-x-4 py-1.5 pr-3 pl-[66px]" :class="i > 0 ? 'border-t border-dashed border-border' : ''">
            <span class="min-w-0"><Link v-if="r.href" :href="conIlRitorno(r.href)" prefetch :class="COLLEGAMENTO_RIGA">{{ r.descrizione }}</Link><template v-else>{{ r.descrizione }}</template>
              <span v-if="r.nota" class="block text-[11px] text-muted-foreground">{{ r.nota }}</span></span>
            <span class="text-muted-foreground tabular-nums">{{ r.data ? giorno(r.data) : '' }}</span>
            <span class="text-right text-muted-foreground tabular-nums">{{ r.importo !== null && r.importo !== undefined ? euro(r.importo) : '' }}</span>
          </div>
          <p v-if="g.altre > 0" class="border-t border-dashed border-border py-1.5 pr-3 pl-[66px] text-muted-foreground" data-testid="altre-del-tipo">
            e {{ g.altre === 1 ? 'un\'altra' : `altre ${g.altre}` }}<template v-if="elenco"> · <Link :href="conIlRitorno(elenco.href)" prefetch class="text-foreground underline underline-offset-2">vedile nell'elenco</Link></template>
          </p>
        </div>
      </div>
      <div v-if="gruppi.length > 1" class="grid grid-cols-[16px_32px_minmax(0,1fr)_auto] items-center gap-x-2 border-t border-border bg-muted/40 px-3 py-2 font-semibold sm:gap-x-4"
        data-testid="totale-per-tipo">
        <span /><span class="text-right tabular-nums">{{ totale.numero }}</span><span>Totale</span><span class="text-right tabular-nums">{{ euro(totale.importo) }}</span>
      </div>
    </template>
  </div>

  <!-- Le altre righe, in colonna -->
  <div v-else-if="righe.length" :class="RIQUADRO" data-testid="righe-del-controllo">
    <div v-for="(r, i) in righe" :key="i" class="grid items-baseline gap-x-4 px-3 py-1.5" :class="[i > 0 ? 'border-t border-dashed border-border' : '',
      conDate && conImporti ? 'grid-cols-[minmax(0,1fr)_auto_auto]' : conDate || conImporti ? 'grid-cols-[minmax(0,1fr)_auto]' : 'grid-cols-1']">
      <span class="min-w-0"><Link v-if="r.href" :href="conIlRitorno(r.href)" prefetch :class="COLLEGAMENTO_RIGA">{{ r.descrizione }}</Link><template v-else>{{ r.descrizione }}</template>
        <span v-if="r.nota" class="block text-[11px] text-muted-foreground">{{ r.nota }}</span></span>
      <span v-if="conDate" class="text-muted-foreground tabular-nums">{{ r.data ? giorno(r.data) : '' }}</span>
      <span v-if="conImporti" class="text-right tabular-nums">{{ r.importo !== null && r.importo !== undefined ? euro(r.importo) : '' }}</span>
    </div>
    <p v-if="altre > 0" class="border-t border-dashed border-border px-3 py-1.5 text-muted-foreground" data-testid="altre-righe">
      e {{ altre === 1 ? 'un\'altra' : `altre ${altre}` }}<template v-if="elenco"> · <Link :href="conIlRitorno(elenco.href)" prefetch class="text-foreground underline underline-offset-2">vedile nell'elenco</Link></template>
    </p>
  </div>
</template>
