<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { Sheet, SheetContent, SheetHeader, SheetTitle, SheetDescription } from '@/components/ui/sheet';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { AlertTriangle, ChevronRight, Info, Laptop, LayoutGrid, ListChecks, Server, Terminal, Users } from 'lucide-vue-next';
import { computed } from 'vue';
import { trans } from 'laravel-vue-i18n';

/** Che cosa fa il pianificatore: una voce per riga, dal file di lingua dove sono separate dal punto e virgola. */
const cheCosaFa = computed(() => trans('impostazioni.dialogs.cron_guide_1_desc')
    .split(';')
    .map((voce) => voce.trim())
    .filter(Boolean)
    .map((voce) => voce.charAt(0).toUpperCase() + voce.slice(1)));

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
              <Server class="w-6 h-6" />
            </div>
            <SheetTitle class="text-2xl font-extrabold tracking-tight">Guida: automazione cloud</SheetTitle>
          </div>
          <!-- prova: routes/console.php:22 «->name('system-heartbeat')->everyMinute();» -->
          <SheetDescription class="text-base text-slate-600 dark:text-slate-400">
            Il pianificatore è l'orologio del programma: fa partire a orario i lavori automatici.
          </SheetDescription>
        </SheetHeader>

        <div class="mb-8 space-y-8 text-sm text-slate-700 dark:text-slate-300">
          <section>
            <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white"><ListChecks class="h-4 w-4" /> {{ trans('impostazioni.dialogs.cron_guide_1_title') }}</h3>
            <!-- prova: routes/console.php:29 «->name('system-prune')» -->
            <!-- prova: routes/console.php:81 «->name('pubblica-comunicazioni-programmate')» -->
            <!-- prova: routes/console.php:109 «->name('promemoria-convocazioni')» -->
            <!-- prova: routes/console.php:50 «->name('check-updates')» -->
            <!-- prova: routes/console.php:70 «->name('sync-queue-worker')» -->
            <ul class="space-y-2 rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50" data-testid="che-cosa-fa">
              <li v-for="voce in cheCosaFa" :key="voce" class="flex gap-2"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-indigo-500" /><span>{{ voce }}</span></li>
            </ul>
          </section>

          <section>
            <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white"><Users class="h-4 w-4" /> Chi lo fa girare</h3>
            <dl class="divide-y divide-slate-100 rounded-xl border border-slate-200 px-4 dark:divide-slate-800 dark:border-slate-800">
              <div class="py-3">
                <!-- prova: app/Support/Pianificatore/StatoDelPianificatore.php:89 «PHP_SAPI === 'cli' ? 'system' : 'webhook'» -->
                <dt class="font-semibold text-slate-900 dark:text-white">Il cron del server</dt>
                <dd>Il «cron» è la sveglia del server: lancia un comando a orario. Nella card: «con il cron del server».</dd>
              </div>
              <div class="py-3">
                <!-- prova: routes/web.php:377 «unGiroAlMinuto('webhook')» -->
                <!-- prova: routes/web.php:381 «SvuotaLaCoda::class)->svuota» -->
                <dt class="font-semibold text-slate-900 dark:text-white">cron-job.org</dt>
                <dd>Un sito gratuito chiama un indirizzo segreto del programma (il «webhook»): partono anche i lavori in attesa. Nella card: «con cron-job.org».</dd>
              </div>
              <div class="py-3">
                <!-- prova: app/Settings/GeneralSettings.php:36 «mentre si usa il programma, dove non c'è un cron» -->
                <dt class="font-semibold text-slate-900 dark:text-white">Il pianificatore interno</dt>
                <dd>Nessuna sveglia: i lavori partono mentre usi il programma. Nella card: «con il pianificatore interno».</dd>
              </div>
            </dl>
          </section>

          <section>
            <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white"><LayoutGrid class="h-4 w-4" /> Le tre card in alto</h3>
            <dl class="divide-y divide-slate-100 rounded-xl border border-slate-200 px-4 dark:divide-slate-800 dark:border-slate-800">
              <div class="py-3">
                <!-- prova: app/Support/Pianificatore/StatoDelPianificatore.php:26 «MINUTI_PER_VIVO = 10» -->
                <!-- prova: app/Support/Pianificatore/StatoDelPianificatore.php:159 «! self::vivo() && ! self::pianificatoreInternoAcceso()» -->
                <dt class="font-semibold text-slate-900 dark:text-white">Pianificatore</dt>
                <dd>«Fermo»: pianificatore interno spento e nessun cron negli ultimi 10 minuti. Altrimenti «Attivo».</dd>
              </div>
              <div class="py-3">
                <!-- prova: app/Support/Pianificatore/StatoDelPianificatore.php:28 «MINUTI_PER_ARRETRATO = 15» -->
                <dt class="font-semibold text-slate-900 dark:text-white">Lavori in attesa</dt>
                <dd>Email, scadenze e promemoria non ancora partiti. Oltre 15 minuti di attesa, la card dice che non partono.</dd>
              </div>
              <div class="py-3">
                <!-- prova: app/Support/Coda/ClassiInCoda.php:93 «ORE = 72» -->
                <!-- prova: app/Services/Coda/EmailFerme.php:113 «ClassiInCoda::ORE * 3600» -->
                <dt class="font-semibold text-slate-900 dark:text-white">Email ferme</dt>
                <dd>In attesa da più di 3 giorni: non partono da sole. Decidi nell'Action inbox se mandarle.</dd>
              </div>
            </dl>
          </section>

          <h3 class="flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white"><Terminal class="h-4 w-4" /> Come si imposta</h3>
        </div>

        <Tabs defaultValue="cronjob" class="w-full">
          <TabsList class="grid h-auto w-full grid-cols-2 sm:grid-cols-4 mb-6">
            <TabsTrigger value="locale">Su questo computer</TabsTrigger>
            <TabsTrigger value="cronjob">cron-job.org</TabsTrigger>
            <TabsTrigger value="cpanel">cPanel</TabsTrigger>
            <TabsTrigger value="plesk">Plesk / VPS</TabsTrigger>
          </TabsList>

          <!-- TAB: su questo computer -->
          <TabsContent value="locale" class="space-y-6 text-sm text-slate-700 dark:text-slate-300">
            <section>
              <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2"><Laptop class="w-5 h-5" /> Non serve un cron</h3>
              <ul class="mb-3 list-disc space-y-1.5 pl-5">
                <li>Accendi <strong>«Pianificatore interno»</strong> in Impostazioni generali.</li>
                <li>I lavori in programma e quelli in attesa partono mentre usi il programma.</li>
                <li>Controllo degli aggiornamenti e promemoria saltati a computer spento: alla prima pagina del pannello che apri.</li>
              </ul>
              <a href="/impostazioni/generali#pianificatore-interno" class="inline-flex h-8 items-center rounded-md border border-slate-200 bg-white px-3 text-xs font-medium text-slate-700 shadow-sm hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800">Apri «Pianificatore interno»</a>
            </section>
          </TabsContent>

          <!-- TAB: cron-job.org -->
          <TabsContent value="cronjob" class="space-y-6 text-sm text-slate-700 dark:text-slate-300">
            <section>
              <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">Per gli hosting condivisi (senza terminale)</h3>
              <ul class="list-disc space-y-1.5 pl-5">
                <li>Serve se il tuo hosting non permette di impostare il cron (per esempio Altervista).</li>
                <li><strong>cron-job.org</strong> è gratuito: ogni minuto visita l'indirizzo segreto del tuo programma.</li>
              </ul>
            </section>
            <section>
              <h3 class="font-bold text-slate-900 dark:text-white mb-2">Passo 1: Abilita il webhook</h3>
              <p class="mb-3">In questa pagina accendi «Abilita scheduler esterno» e copia il <strong>Webhook URL</strong>: è l'indirizzo segreto.</p>
            </section>
            <section>
              <h3 class="font-bold text-slate-900 dark:text-white mb-2">Passo 2: Configura cron-job.org</h3>
              <ul class="space-y-2 list-disc pl-5">
                <li>Crea un account gratuito su <a href="https://cron-job.org" target="_blank" class="text-indigo-600 underline">cron-job.org</a></li>
                <li>Clicca su <strong>Create Cronjob</strong>.</li>
                <li>Nel campo URL, incolla il Webhook copiato al Passo 1.</li>
                <li>Nella sezione <strong>Execution Schedule</strong>, imposta l'esecuzione su <strong>Ogni minuto</strong> (Every 1 minute).</li>
                <li>Salva.</li>
              </ul>
              <div class="mt-4 p-4 rounded-lg border border-blue-200 bg-blue-50 dark:bg-blue-900/20 dark:border-blue-800/50 flex gap-3">
                <Info class="w-5 h-5 text-blue-600 dark:text-blue-400 shrink-0 mt-0.5" />
                <div class="text-[13px] text-blue-800 dark:text-blue-200/90 leading-relaxed">
                  Dopo un paio di minuti la card «Pianificatore» dice <strong class="text-green-600">Attivo</strong>, «con cron-job.org».
                </div>
              </div>
              <p class="mt-3">Con la stessa chiamata partono anche i <strong>lavori in attesa</strong> (le scadenze nella Action inbox, i promemoria F24, le email): non serve un secondo cron.</p>
            </section>
          </TabsContent>

          <!-- TAB: cPanel -->
          <TabsContent value="cpanel" class="space-y-6 text-sm text-slate-700 dark:text-slate-300">
            <section>
              <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">Su cPanel</h3>
              <p class="mb-3">Il cron del server è più stabile di cron-job.org.</p>
            </section>
            <section>
              <h3 class="font-bold text-slate-900 dark:text-white mb-2">Istruzioni operative</h3>
              <ul class="space-y-3 list-decimal pl-5 mb-4">
                <li>In questa pagina spegni <strong>«Abilita scheduler esterno»</strong>: non serve più.</li>
                <li>In cPanel cerca il menu dei lavori a orario: <strong>«Cron jobs»</strong> o <strong>«Processi cron»</strong>.</li>
                <li>Lì aggiungi <strong>due righe</strong>, tutte e due <strong>Ogni minuto (* * * * *)</strong>, adattando il percorso:</li>
              </ul>
              <h4 class="font-bold text-slate-900 dark:text-white mb-1 flex items-center gap-2 text-[13px]"><Terminal class="w-3.5 h-3.5 text-emerald-600" /> Riga 1 — Pianificatore</h4>
              <div class="bg-slate-900 text-emerald-400 p-3 rounded-xl font-mono text-xs overflow-x-auto shadow-inner mb-3">
                /usr/local/bin/php /home/tuosito/public_html/artisan schedule:run >> /dev/null 2>&1
              </div>
              <h4 class="font-bold text-slate-900 dark:text-white mb-1 flex items-center gap-2 text-[13px]"><Terminal class="w-3.5 h-3.5 text-indigo-600" /> Riga 2 — Lavori in attesa</h4>
              <div class="bg-slate-900 text-emerald-400 p-3 rounded-xl font-mono text-xs overflow-x-auto shadow-inner mb-2">
                /usr/local/bin/php /home/tuosito/public_html/artisan queue:work --stop-when-empty --max-time=55 --tries=3 >> /dev/null 2>&1
              </div>
              <p class="text-xs text-slate-500 mb-2">Attenzione: se usi un percorso diverso per <code>public_html</code> o una diversa versione PHP, modificalo di conseguenza.</p>

              <div class="mt-4 p-4 rounded-lg border border-amber-200 bg-amber-50 dark:bg-amber-900/20 dark:border-amber-800/50 flex gap-3">
                <AlertTriangle class="w-5 h-5 text-amber-600 dark:text-amber-400 shrink-0 mt-0.5" />
                <div class="text-[13px] text-amber-800 dark:text-amber-200/90 leading-relaxed">
                  <strong>Senza la seconda riga</strong> le scadenze nella Action inbox, i promemoria F24 e le email restano in attesa. Se hai già la prima, aggiungi solo la seconda: il file <code>.env</code> non va cambiato.
                </div>
              </div>
            </section>
          </TabsContent>

          <!-- TAB: Plesk -->
          <TabsContent value="plesk" class="space-y-6 text-sm text-slate-700 dark:text-slate-300">
            <section>
              <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">Su Plesk o un server privato</h3>
              <ul class="list-disc space-y-1.5 pl-5">
                <li>Servono <strong>due comandi separati</strong>.</li>
                <li>Con una sola chiamata dal web il server può fermarsi per tempo scaduto (errore 500).</li>
              </ul>
            </section>

            <section>
              <h3 class="font-bold text-slate-900 dark:text-white mb-2">1. Modifica del file .env</h3>
              <p class="mb-2">Apri il file <code>.env</code> nella cartella principale del programma e scrivi:</p>
              <div class="bg-slate-900 text-emerald-400 p-3 rounded-lg font-mono text-xs overflow-x-auto mb-1 shadow-inner">
                SCHEDULE_QUEUE_WORKER=false
              </div>
              <p class="text-xs text-slate-500 mb-2">Con «false» il primo comando non fa partire i lavori in attesa: li fa partire il secondo.</p>
              <div class="p-3 rounded-md border border-amber-200 bg-amber-50 dark:bg-amber-900/20 dark:border-amber-800/50 flex gap-2 mb-4">
                <AlertTriangle class="w-4 h-4 text-amber-600 dark:text-amber-400 shrink-0 mt-0.5" />
                <div class="text-xs text-amber-800 dark:text-amber-200/90 leading-relaxed">
                  <strong>Importante:</strong> cambia solo il file <code>.env</code>, mai <code>config/app.php</code>.
                </div>
              </div>
            </section>

            <section>
              <h3 class="font-bold text-slate-900 dark:text-white mb-2">2. Svuota la cache (Obbligatorio)</h3>
              <p class="mb-2 text-[13px]">Il programma deve rileggere il <code>.env</code>: svuota la cache (la sua memoria temporanea). Scegli:</p>
              
              <div class="space-y-3 mb-4">
                <div class="bg-slate-50 dark:bg-slate-800/50 p-3 rounded-lg border border-slate-200 dark:border-slate-800">
                  <h4 class="font-bold text-slate-800 dark:text-slate-200 text-[13px] mb-1">Percorso A: tramite aggiornamento automatico</h4>
                  <p class="text-xs text-slate-600 dark:text-slate-400">Se il pannello propone un aggiornamento, installalo: svuota la cache da sé.</p>
                </div>
                
                <div class="bg-slate-50 dark:bg-slate-800/50 p-3 rounded-lg border border-slate-200 dark:border-slate-800">
                  <h4 class="font-bold text-slate-800 dark:text-slate-200 text-[13px] mb-1">Percorso B: comando manuale</h4>
                  <p class="text-xs text-slate-600 dark:text-slate-400 mb-2">Se non devi aggiornare, esegui questo comando da terminale SSH:</p>
                  <div class="bg-slate-900 text-emerald-400 p-2.5 rounded-md font-mono text-xs overflow-x-auto shadow-inner">
                    cd /var/www/vhosts/tuodominio.it/httpdocs && \<br>
                    /opt/plesk/php/8.4/bin/php artisan optimize:clear
                  </div>
                </div>
              </div>
            </section>

            <section>
              <h3 class="font-bold text-slate-900 dark:text-white mb-2">3. Configura i due cron in Plesk</h3>
              <p class="mb-3">Spegni «Abilita scheduler esterno», poi in Plesk crea <strong>due attività pianificate</strong>, ogni minuto (<code>* * * * *</code>).</p>
              <div class="grid gap-3 mb-3">
                <div class="bg-slate-50 dark:bg-slate-800/50 p-3 rounded-lg border border-slate-200 dark:border-slate-800">
                  <h4 class="font-bold text-slate-900 dark:text-white mb-1 flex items-center gap-2 text-[13px]">
                    <Terminal class="w-3.5 h-3.5 text-emerald-600" /> Cron 1 — Pianificatore (manutenzione)
                  </h4>
                  <div class="bg-slate-900 text-emerald-400 p-2.5 rounded-md font-mono text-xs overflow-x-auto shadow-inner">
                    cd /var/www/vhosts/tuodominio.it/httpdocs && /opt/plesk/php/8.4/bin/php artisan schedule:run >> /dev/null 2>&1
                  </div>
                </div>
                <div class="bg-slate-50 dark:bg-slate-800/50 p-3 rounded-lg border border-slate-200 dark:border-slate-800">
                  <h4 class="font-bold text-slate-900 dark:text-white mb-1 flex items-center gap-2 text-[13px]">
                    <Terminal class="w-3.5 h-3.5 text-indigo-600" /> Cron 2 — Lavori in attesa (email, scadenze, F24)
                  </h4>
                  <div class="bg-slate-900 text-emerald-400 p-2.5 rounded-md font-mono text-xs overflow-x-auto shadow-inner">
                    cd /var/www/vhosts/tuodominio.it/httpdocs && /opt/plesk/php/8.4/bin/php artisan queue:work --stop-when-empty --max-time=55 --tries=3 >> /var/www/vhosts/tuodominio.it/httpdocs/storage/logs/worker.log 2>&1
                  </div>
                </div>
              </div>
              <div class="p-3 rounded-md border border-red-200 bg-red-50 dark:bg-red-900/20 dark:border-red-800/50 flex gap-2">
                <AlertTriangle class="w-4 h-4 text-red-600 dark:text-red-400 shrink-0 mt-0.5" />
                <div class="text-xs text-red-800 dark:text-red-200/90 leading-relaxed">
                  Adatta <code>tuodominio.it</code> e la versione di PHP (per esempio <code>8.4</code>). Nel <code>.env</code> ci deve essere <code>QUEUE_CONNECTION=database</code>.
                </div>
              </div>
            </section>
            
            <section>
              <h3 class="font-bold text-slate-900 dark:text-white mb-2 mt-4">4. Verifica finale</h3>
              <p class="text-[13px] mb-2">Dopo 2-3 minuti guarda la card «Pianificatore» in alto:</p>
              <ul class="space-y-1.5 list-disc pl-5 text-[13px]">
                <li><strong class="text-green-600">Attivo, «con il cron del server»</strong>: a posto.</li>
                <li><strong class="text-green-600">Attivo, «con cron-job.org»</strong>: cron-job.org sta ancora chiamando, spegnilo.</li>
                <li><strong class="text-amber-600">Fermo</strong>: i comandi di Plesk non partono. Leggi gli errori nel pannello di Plesk.</li>
              </ul>
            </section>
          </TabsContent>
        </Tabs>

      </div>
    </SheetContent>
  </Sheet>
</template>
