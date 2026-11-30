<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La guida di «Questa installazione», nella finestra che si apre di lato: l'ultimo avvio del contenitore. Accanto a ogni frase,
 * nel sorgente, la riga di codice che la prova (`prova: file:riga «testo»`): la prova della guida controlla che ci sia.
 */
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet'
import { Power, Server } from 'lucide-vue-next'

defineProps<{ open: boolean }>()
defineEmits(['update:open'])
</script>

<template>
  <Sheet :open="open" @update:open="$emit('update:open', $event)">
    <SheetContent class="w-full overflow-y-auto p-0 sm:w-[600px] sm:max-w-2xl" data-testid="guida-installazione">
      <div class="px-6 py-8">
        <SheetHeader class="mb-8">
          <div class="mb-2 flex items-center gap-3">
            <div class="rounded-lg bg-blue-100 p-2 text-blue-700 dark:bg-blue-900 dark:text-blue-300"><Server class="h-6 w-6" /></div>
            <SheetTitle class="text-2xl font-extrabold tracking-tight">Guida: questa installazione</SheetTitle>
          </div>
          <SheetDescription class="text-base text-slate-600 dark:text-slate-400">I fatti di questa installazione, in numeri.</SheetDescription>
        </SheetHeader>

        <section class="text-sm text-slate-700 dark:text-slate-300">
          <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white"><Power class="h-4 w-4" /> L'ultimo avvio</h3>
          <dl class="divide-y divide-slate-100 rounded-xl border border-slate-200 px-4 dark:divide-slate-800 dark:border-slate-800">
            <div class="py-3">
              <dt class="font-semibold text-slate-900 dark:text-white">Che cosa dice</dt>
              <dd><!-- prova: app/Http/Controllers/Impostazioni/InstallazioneController.php:69 «'secondi' => $avvio['secondi']» -->Com'è andato l'ultimo avvio del contenitore: quando, e in quanti secondi.</dd>
            </div>
            <div class="py-3">
              <dt class="font-semibold text-slate-900 dark:text-white">Se non riesce</dt>
              <dd><!-- prova: docker/production/avvio.sh:67 «AVVIO FERMO al passo» --><!-- prova: docker/production/nginx-avvio-fermo.conf:30 «return 503» -->Il contenitore resta acceso e risponde 503. Il registro dice «AVVIO FERMO al passo …» e perché. Corretto il problema, riavvialo; se cambi le variabili, ricrealo.</dd>
            </div>
            <div class="py-3">
              <dt class="font-semibold text-slate-900 dark:text-white">Dove sta il diario</dt>
              <dd><!-- prova: docker/production/diario-avvio.php:17 «AVVII_TENUTI = 10» --><!-- prova: config/backup.php:66 «storage/logs» -->In <code>storage/logs/avvio.json</code>, con gli ultimi 10 avvii. Non entra nei backup.</dd>
            </div>
          </dl>
        </section>
      </div>
    </SheetContent>
  </Sheet>
</template>
