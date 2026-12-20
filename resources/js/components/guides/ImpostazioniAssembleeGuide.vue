<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La guida della pagina delle impostazioni delle assemblee, nella finestra che si apre di lato: per chi valgono, le tre scelte con acceso e spento e
 * il loro «di serie», da quando valgono, e come si usa la pagina. In bianco e nero, come le guide delle impostazioni generali e delle stampe.
 */
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet'
import { ChevronRight, Clock, Gavel, MousePointerClick, Settings2 } from 'lucide-vue-next'

defineProps<{ open: boolean }>()
defineEmits(['update:open'])
</script>

<template>
  <Sheet :open="open" @update:open="$emit('update:open', $event)">
    <SheetContent class="w-full overflow-y-auto p-0 sm:w-[600px] sm:max-w-2xl" data-testid="guida-impostazioni-assemblee">
      <div class="px-6 py-8">
        <SheetHeader class="mb-7">
          <div class="mb-2 flex items-center gap-3">
            <div class="rounded-lg bg-neutral-950 p-2 text-white dark:bg-white dark:text-neutral-950"><Gavel class="size-5" aria-hidden="true" /></div>
            <SheetTitle class="text-xl font-bold tracking-tight">Guida: le assemblee</SheetTitle>
          </div>
          <SheetDescription class="text-sm text-muted-foreground">
            Valgono per tutti i condomini dello studio. Le cambia solo l'amministratore, e ogni cambio resta nel registro delle modifiche.
          </SheetDescription>
        </SheetHeader>

        <div class="space-y-8 text-sm text-slate-700 dark:text-slate-300">
          <section>
            <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white"><Settings2 class="h-4 w-4" /> Le tre scelte</h3>
            <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
              <ul class="space-y-2">
                <li class="flex gap-2"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Giorni di posta</strong>: da 1 a 10 giorni lavorativi, di serie 3. Con questi il programma propone entro quando spedire le raccomandate della convocazione. Sabato, domenica e feste non contano: con tre giorni, spedita giovedì arriva il martedì dopo.</span></li>
                <li class="flex gap-2"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>La delega oltre il quinto</strong>: di serie si rifiuta. Con più di venti condòmini, la delega che porta il delegato oltre un quinto dei condòmini o del valore si registra rifiutata, con l'art. 67 c. 1 disp. att.</span></li>
                <li class="flex gap-2"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span>Spento, il programma avvisa e decide il presidente: in sala la accetta con il suo motivo, e una delega ricevuta prima la decide all'apertura.</span></li>
                <li class="flex gap-2"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Il voto discorde dei comproprietari</strong>: di serie conta astenuto. Se i comproprietari presenti di un'unità votano in modo diverso, l'unità conta astenuta, con i suoi millesimi.</span></li>
                <li class="flex gap-2"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span>Spento, il presidente sceglie come conta il voto dell'unità, con il motivo, e il verbale lo scrive.</span></li>
              </ul>
            </div>
          </section>

          <section>
            <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white"><Clock class="h-4 w-4" /> Da quando valgono</h3>
            <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
              <ul class="space-y-2">
                <li class="flex gap-2"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Da quando salvi</strong>, per tutti i condomini dello studio.</span></li>
                <li class="flex gap-2"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Una sala già aperta</strong> tiene le scelte della sua apertura, fino alla chiusura.</span></li>
                <li class="flex gap-2"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Il conto delle teste</strong> nel caso misto (una testa o due teste) non è qui: si sceglie in ogni condominio, nelle sue impostazioni.</span></li>
              </ul>
            </div>
          </section>

          <section>
            <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white"><MousePointerClick class="h-4 w-4" /> Usare la pagina</h3>
            <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
              <ul class="space-y-2">
                <li class="flex gap-2"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Le card in alto</strong> dicono le scelte salvate; la riga «Adesso: …» sotto ogni scelta cambia appena muovi il menu o l'interruttore.</span></li>
                <li class="flex gap-2"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>«Salva impostazioni»</strong>, in basso, si accende quando cambi qualcosa e manda le tre scelte insieme. Dopo il salvataggio la barra dice a che ora.</span></li>
                <li class="flex gap-2"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>«Annulla»</strong> torna all'elenco delle impostazioni senza salvare.</span></li>
                <li class="flex gap-2"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>«Storia»</strong>, in alto, dice chi ha cambiato che cosa e quando.</span></li>
              </ul>
            </div>
          </section>
        </div>
      </div>
    </SheetContent>
  </Sheet>
</template>
