<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La pagina delle quote di una tabella in due passaggi (issue #75): **in sola lettura**.
 *
 * I millesimi delle unità li scrive il programma, da quelli degli edifici e delle tabelle interne:
 * qui si leggono, con il calcolo accanto a ogni unità («Edificio D 161 × 94,91 / 1.000»). Non ci
 * sono «Aggiungi immobile», «Associa in blocco», «Incolla da un foglio» né «Salva quote»: per
 * cambiare un valore si cambia ciò da cui viene, nella pagina «Edifici» o nella tabella interna.
 *
 * I valori si mostrano per intero, con i cinque decimali del conto quando servono: sono quelli su
 * cui gira il riparto, e arrotondarli a video farebbe sembrare che gli edifici non quadrano.
 */
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableFooter, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { AlertTriangle, Building2, Lock } from 'lucide-vue-next';
import type { Millesimo } from '@/types/gestionale/millesimi';

const props = defineProps<{
  condominioId: number;
  tabella: { id: number; nome: string; numero_decimali?: number | null };
  millesimi: Millesimo[];
  calcolo: Record<number, string>;
  nonPronti: { palazzina_id: number; edificio: string; motivo: string }[];
}>();

const decimaliDelTotale = computed(() => Math.max(0, props.tabella.numero_decimali ?? 2));

/** Il valore di un'unità per intero, con i cinque decimali del conto: una colonna allineata, e gli edifici che si vedono quadrare. */
const scrivi = (v: unknown): string => Number(v ?? 0).toLocaleString('it-IT', { minimumFractionDigits: 5, maximumFractionDigits: 5 });

/** Il totale: i decimali della tabella come minimo, di più solo se servono. */
const scriviTotale = (n: number): string => n.toLocaleString('it-IT', { minimumFractionDigits: decimaliDelTotale.value, maximumFractionDigits: 5 });

const righe = computed(() => [...props.millesimi].sort((a: any, b: any) =>
  String(a.immobile?.palazzina?.name ?? '').localeCompare(String(b.immobile?.palazzina?.name ?? ''), 'it')
  || String(a.immobile?.nome ?? '').localeCompare(String(b.immobile?.nome ?? ''), 'it', { numeric: true })));

const totale = computed(() => props.millesimi.reduce((s, q: any) => s + Number(q.valore ?? 0), 0));

const urlEdifici = computed(() => route('admin.gestionale.tabelle.edifici.index', { condominio: props.condominioId, tabella: props.tabella.id }));
</script>

<template>
  <div class="space-y-6" data-test="quote-in-due-passaggi">
    <div class="flex flex-col gap-3 rounded-lg border border-sky-200 bg-sky-50 p-4 sm:flex-row sm:items-center sm:justify-between dark:border-sky-900/60 dark:bg-sky-950/30">
      <p class="flex items-start gap-2 text-sm text-slate-800 dark:text-slate-200">
        <Lock class="mt-0.5 h-4 w-4 shrink-0" />
        <span>
          Questa tabella si forma <strong>in due passaggi</strong>: i millesimi delle unità li calcola il programma, dal valore
          dell'edificio e dalla sua tabella interna. Per cambiarli cambia gli edifici, o i millesimi delle tabelle interne.
        </span>
      </p>
      <Button as-child variant="outline" class="h-9 shrink-0 gap-2 text-sm" data-test="vai-agli-edifici">
        <Link :href="urlEdifici"><Building2 class="h-4 w-4" /> Edifici</Link>
      </Button>
    </div>

    <div v-if="nonPronti.length > 0" class="rounded-lg border border-amber-200 bg-amber-50 p-4 dark:border-amber-900/60 dark:bg-amber-950/30" data-test="quote-non-pronti">
      <p class="mb-1.5 flex items-center gap-2 text-sm font-medium text-amber-900 dark:text-amber-200">
        <AlertTriangle class="h-4 w-4 shrink-0" />
        {{ nonPronti.length === 1 ? 'Un edificio non è pronto' : `${nonPronti.length} edifici non sono pronti` }}: le sue unità qui sotto non ci sono, e il piano rate non si genera.
      </p>
      <ul class="space-y-1 text-xs text-amber-900 dark:text-amber-100/90">
        <li v-for="e in nonPronti" :key="e.palazzina_id"><strong>{{ e.edificio }}</strong> {{ e.motivo }}.</li>
      </ul>
    </div>

    <Card class="border-dashed shadow-sm bg-slate-50/50 dark:bg-slate-900/20">
      <CardHeader>
        <CardTitle class="text-lg">Millesimi delle unità</CardTitle>
        <CardDescription>Calcolati dal programma, con il conto accanto a ogni unità: valore dell'edificio × millesimo interno / totale della tabella interna.</CardDescription>
      </CardHeader>
      <CardContent class="p-0">
        <div class="overflow-x-auto">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Immobile</TableHead>
                <TableHead class="hidden sm:table-cell">Il calcolo</TableHead>
                <TableHead class="text-right">Millesimi</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              <TableRow v-for="q in righe" :key="(q as any).id" :data-test="`quota-${(q as any).immobile?.id}`">
                <TableCell>
                  <div class="font-medium text-slate-900 dark:text-slate-100">{{ (q as any).immobile?.nome }}</div>
                  <div class="text-xs text-slate-500 dark:text-slate-400">{{ (q as any).immobile?.palazzina?.name ?? '—' }}</div>
                  <!-- Su uno schermo stretto il calcolo sta sotto l'unità, invece di andare a capo in una colonna sottile. -->
                  <div class="mt-1 text-xs tabular-nums text-slate-600 dark:text-slate-300 sm:hidden" aria-hidden="true">{{ calcolo[(q as any).immobile?.id] ?? '—' }}</div>
                </TableCell>
                <TableCell class="hidden text-sm tabular-nums sm:table-cell text-slate-600 dark:text-slate-300">{{ calcolo[(q as any).immobile?.id] ?? '—' }}</TableCell>
                <TableCell class="text-right font-medium tabular-nums text-slate-900 dark:text-slate-100">{{ scrivi((q as any).valore) }}</TableCell>
              </TableRow>
              <TableRow v-if="righe.length === 0">
                <TableCell colspan="3" class="py-6 text-center text-sm text-slate-500 dark:text-slate-400">Nessuna unità: nessun edificio è pronto.</TableCell>
              </TableRow>
            </TableBody>
            <TableFooter>
              <TableRow>
                <TableCell colspan="2">
                  <div class="text-xs font-bold uppercase tracking-widest text-slate-600 dark:text-slate-300">Totale</div>
                  <div class="text-xs text-slate-500 dark:text-slate-400">{{ righe.length }} unità</div>
                </TableCell>
                <TableCell class="text-right font-bold tabular-nums" data-test="quote-totale">{{ scriviTotale(Number(totale.toFixed(5))) }}</TableCell>
              </TableRow>
            </TableFooter>
          </Table>
        </div>
      </CardContent>
    </Card>
  </div>
</template>
