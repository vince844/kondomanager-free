<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Guida della tabella in due passaggi (issue #75): la pagina «Edifici» e la pagina delle quote in sola lettura.
 *
 * Dice le tre cose che non si indovinano guardando la pagina: che i millesimi delle unità li scrive il programma (e quindi a mano non si
 * cambiano), che un edificio non pronto ferma il piano rate invece di passare la sua parte agli altri, e che le parti uguali provvisorie sono
 * una tabella normale da sostituire quando arriva quella vera.
 */
import { Sheet, SheetContent, SheetHeader, SheetTitle, SheetDescription } from '@/components/ui/sheet';
import { AlertTriangle, Building2, Equal, Percent, Undo2 } from 'lucide-vue-next';

defineProps<{
    open: boolean;
}>();

defineEmits(['update:open']);
</script>

<template>
  <Sheet :open="open" @update:open="$emit('update:open', $event)">
    <SheetContent class="sm:max-w-2xl overflow-y-auto w-full sm:w-[600px] p-0">
      <div class="px-6 py-8">
        <SheetHeader class="mb-8">
          <div class="flex items-center gap-3 mb-2">
            <div class="p-2 bg-indigo-100 text-indigo-700 rounded-lg dark:bg-indigo-900 dark:text-indigo-300">
              <Building2 class="w-6 h-6" />
            </div>
            <SheetTitle class="text-2xl font-extrabold tracking-tight">Guida: la tabella in due passaggi</SheetTitle>
          </div>
          <SheetDescription class="text-base text-slate-600 dark:text-slate-400">
            Per le spese di un complesso di più edifici: la spesa si divide prima fra gli edifici, poi dentro ogni edificio con la sua tabella.
          </SheetDescription>
        </SheetHeader>

        <div class="space-y-8 text-sm text-slate-700 dark:text-slate-300">
          <section>
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">Come si forma</h3>
            <div class="grid gap-4 md:grid-cols-2">
              <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800">
                <h4 class="font-bold text-slate-900 dark:text-white mb-2 flex items-center gap-2">
                  <Building2 class="w-4 h-4" /> Primo passaggio: gli edifici
                </h4>
                <p class="leading-relaxed text-[13px]">
                  Nella pagina «Edifici» scrivi il valore di ogni edificio, come sul regolamento del complesso, e scegli la tabella interna con cui
                  la sua parte scende sulle unità. Di serie è la tabella di proprietà della palazzina.
                </p>
              </div>
              <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800">
                <h4 class="font-bold text-slate-900 dark:text-white mb-2 flex items-center gap-2">
                  <Percent class="w-4 h-4" /> Secondo passaggio: le unità
                </h4>
                <p class="leading-relaxed text-[13px]">
                  Ogni unità riceve il valore dell'edificio per il suo millesimo interno, diviso il totale della tabella interna. Il conto è scritto
                  accanto a ogni unità, per esempio «Edificio D 161 × 94,91 / 1.000».
                </p>
              </div>
            </div>
          </section>

          <section>
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">I millesimi li scrive il programma</h3>
            <p class="leading-relaxed">
              I valori delle unità si salvano come in una tabella normale, quindi il riparto, il preventivo e l'assemblea li leggono come tutti gli
              altri. Si rifanno da soli ogni volta che salvi gli edifici o cambi i millesimi di una tabella interna, e il registro delle modifiche dice
              quali unità sono cambiate e perché. Per questo nella pagina delle quote non si possono scrivere a mano.
            </p>
          </section>

          <section>
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2">
              <AlertTriangle class="w-5 h-5 text-amber-600" /> Un edificio non pronto
            </h3>
            <p class="leading-relaxed">
              Un edificio senza tabella interna, o con un millesimo non compilato, non scrive le sue unità, e finché c'è il piano rate di una gestione
              che usa questa tabella non si genera: il programma dice quale edificio manca. Così la sua parte non finisce addosso agli altri edifici.
            </p>
          </section>

          <section>
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2">
              <Equal class="w-5 h-5" /> Le parti uguali, in via provvisoria
            </h3>
            <p class="leading-relaxed">
              Se la tabella di un edificio non è ancora arrivata, «Usa parti uguali fra le unità dell'edificio, in via provvisoria» crea una tabella
              interna con 1000 millesimi divisi in parti uguali e la segna come provvisoria. Le pertinenze di un'unità del condominio restano fuori,
              perché pagano con la loro unità principale; una pertinenza di un'unità di un altro condominio prende la sua parte. Quando arriva la
              tabella vera, sceglila nella riga dell'edificio.
            </p>
          </section>

          <section>
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2">
              <Undo2 class="w-5 h-5" /> Tornare a mano
            </h3>
            <p class="leading-relaxed">
              «Torna a mano» toglie le righe degli edifici. I millesimi delle unità restano quelli calcolati l'ultima volta, e da quel momento si
              cambiano a mano nella pagina delle quote; il programma non li rifà più.
            </p>
          </section>
        </div>
      </div>
    </SheetContent>
  </Sheet>
</template>
