<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La «Guida» della pagina «Automazione cloud», nel cassetto: che cosa fa il pianificatore, chi lo fa girare, le tre card, come si usa la pagina e come si
 * imposta, hosting per hosting. In bianco e nero, come le altre guide delle impostazioni nella grafica nuova; i comandi da incollare con «Copia» accanto.
 */
import { Sheet, SheetContent, SheetHeader, SheetTitle, SheetDescription } from '@/components/ui/sheet';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { AlertTriangle, ChevronRight, Info, Laptop, LayoutGrid, ListChecks, MousePointerClick, Server, Terminal, Users } from 'lucide-vue-next';
import { computed } from 'vue';
import { trans } from 'laravel-vue-i18n';
import ComandoDaCopiare from '@/components/guides/ComandoDaCopiare.vue';

/** Che cosa fa il pianificatore: una voce per riga, dal file di lingua dove sono separate dal punto e virgola. */
const cheCosaFa = computed(() => trans('impostazioni.dialogs.cron_guide_1_desc')
    .split(';')
    .map((voce) => voce.trim())
    .filter(Boolean)
    .map((voce) => voce.charAt(0).toUpperCase() + voce.slice(1)));

/** I comandi da incollare, uguali a quelli di prima. */
const COMANDI = {
    cpanelPianificatore: '/usr/local/bin/php /home/tuosito/public_html/artisan schedule:run >> /dev/null 2>&1',
    cpanelLavori: '/usr/local/bin/php /home/tuosito/public_html/artisan queue:work --stop-when-empty --max-time=55 --tries=3 >> /dev/null 2>&1',
    env: 'SCHEDULE_QUEUE_WORKER=false',
    svuotaCache: 'cd /var/www/vhosts/tuodominio.it/httpdocs && /opt/plesk/php/8.4/bin/php artisan optimize:clear',
    pleskPianificatore: 'cd /var/www/vhosts/tuodominio.it/httpdocs && /opt/plesk/php/8.4/bin/php artisan schedule:run >> /dev/null 2>&1',
    pleskLavori: 'cd /var/www/vhosts/tuodominio.it/httpdocs && /opt/plesk/php/8.4/bin/php artisan queue:work --stop-when-empty --max-time=55 --tries=3 >> /var/www/vhosts/tuodominio.it/httpdocs/storage/logs/worker.log 2>&1',
};

/** Il nome dell'interruttore della pagina, come è scritto a video: dal file di lingua, come nella pagina. */
const INTERRUTTORE = computed(() => `«${trans('impostazioni.dialogs.enable_external_scheduler_title')}»`);

defineProps<{
    open: boolean;
}>();

defineEmits(['update:open']);
</script>

<template>
  <Sheet :open="open" @update:open="$emit('update:open', $event)">
    <!-- Si apre dall'inizio: senza `.prevent` il cassetto mette il cursore sulle schede di «Come si imposta» e scende fin lì. -->
    <SheetContent class="sm:max-w-2xl overflow-y-auto w-full sm:w-[600px] p-0" data-testid="guida-automazione" @open-auto-focus.prevent>
      <div class="px-6 py-8">
        <SheetHeader class="mb-7">
          <div class="flex items-center gap-3 mb-2">
            <div class="rounded-lg bg-neutral-950 p-2 text-white dark:bg-white dark:text-neutral-950">
              <Server class="size-5" aria-hidden="true" />
            </div>
            <SheetTitle class="text-xl font-bold tracking-tight">Guida: automazione cloud</SheetTitle>
          </div>
          <!-- prova: routes/console.php:23 «->name('system-heartbeat')->everyMinute();» -->
          <SheetDescription class="text-sm text-muted-foreground">
            Il pianificatore è l'orologio del programma: fa partire a orario i lavori automatici.
          </SheetDescription>
        </SheetHeader>

        <div class="mb-8 space-y-8 text-sm text-slate-700 dark:text-slate-300">
          <section>
            <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white"><ListChecks class="h-5 w-5" /> {{ trans('impostazioni.dialogs.cron_guide_1_title') }}</h3>
            <!-- prova: routes/console.php:30 «->name('system-prune')» -->
            <!-- prova: routes/console.php:87 «->name('pubblica-comunicazioni-programmate')» -->
            <!-- prova: routes/console.php:115 «->name('promemoria-convocazioni')» -->
            <!-- prova: routes/console.php:51 «->name('check-updates')» -->
            <!-- prova: routes/console.php:76 «->name('sync-queue-worker')» -->
            <ul class="space-y-2 rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50" data-testid="che-cosa-fa">
              <li v-for="voce in cheCosaFa" :key="voce" class="flex gap-2"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span>{{ voce }}</span></li>
            </ul>
          </section>

          <section>
            <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white"><Users class="h-5 w-5" /> Chi lo fa girare</h3>
            <dl class="divide-y divide-slate-100 rounded-xl border border-slate-200 px-4 dark:divide-slate-800 dark:border-slate-800">
              <div class="py-3">
                <!-- prova: app/Support/Pianificatore/StatoDelPianificatore.php:92 «PHP_SAPI === 'cli' ? 'system' : 'webhook'» -->
                <dt class="font-semibold text-slate-900 dark:text-white">Il cron del server</dt>
                <dd>Il «cron» è la sveglia del server: lancia un comando a orario. Nella card: «con il cron del server».</dd>
              </div>
              <div class="py-3">
                <!-- prova: routes/web.php:386 «unGiroAlMinuto('webhook')» -->
                <!-- prova: routes/web.php:390 «SvuotaLaCoda::class)->svuota» -->
                <dt class="font-semibold text-slate-900 dark:text-white">cron-job.org</dt>
                <dd>Un sito gratuito chiama un indirizzo segreto del programma: partono anche i lavori in attesa. Nella card: «con cron-job.org».</dd>
              </div>
              <div class="py-3">
                <!-- prova: app/Settings/GeneralSettings.php:36 «mentre si usa il programma, dove non c'è un cron» -->
                <dt class="font-semibold text-slate-900 dark:text-white">Il pianificatore interno</dt>
                <dd>Nessuna sveglia: i lavori partono mentre usi il programma. Nella card: «con il pianificatore interno».</dd>
              </div>
            </dl>
          </section>

          <section>
            <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white"><LayoutGrid class="h-5 w-5" /> Le tre card in alto</h3>
            <dl class="divide-y divide-slate-100 rounded-xl border border-slate-200 px-4 dark:divide-slate-800 dark:border-slate-800">
              <div class="py-3">
                <!-- prova: app/Support/Pianificatore/StatoDelPianificatore.php:26 «MINUTI_PER_VIVO = 10» -->
                <!-- prova: app/Support/Pianificatore/StatoDelPianificatore.php:173 «! self::vivo() && ! self::pianificatoreInternoAcceso()» -->
                <dt class="font-semibold text-slate-900 dark:text-white">Pianificatore</dt>
                <dd>«Fermo»: pianificatore interno spento e nessun cron negli ultimi 10 minuti. Altrimenti «Attivo».</dd>
              </div>
              <div class="py-3">
                <!-- prova: app/Support/Pianificatore/StatoDelPianificatore.php:28 «MINUTI_PER_ARRETRATO = 15» -->
                <dt class="font-semibold text-slate-900 dark:text-white">Lavori in attesa</dt>
                <dd>Email, scadenze e promemoria non ancora partiti. Oltre 15 minuti di attesa, la card dice che non partono.</dd>
              </div>
              <div class="py-3">
                <!-- prova: app/Support/Coda/ClassiInCoda.php:99 «ORE = 72» -->
                <!-- prova: app/Services/Coda/EmailFerme.php:117 «ClassiInCoda::ORE * 3600» -->
                <dt class="font-semibold text-slate-900 dark:text-white">Email ferme</dt>
                <dd>In attesa da più di 3 giorni: non partono da sole. Decidi in «Da fare» se mandarle.</dd>
              </div>
            </dl>
          </section>

          <section data-testid="guida-usare-la-pagina">
            <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white"><MousePointerClick class="h-5 w-5" /> Usare la pagina</h3>
            <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
              <ul class="space-y-2">
                <!-- prova: resources/js/pages/impostazioni/impostazioniCron.vue:109 «}, 15000);» -->
                <li class="flex gap-2"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Le card:</strong> si rileggono da sole ogni 15 secondi; non serve ricaricare la pagina.</span></li>
                <!-- prova: resources/js/pages/impostazioni/impostazioniCron.vue:208 «Si salva da solo, al clic.» -->
                <li class="flex gap-2"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>L'interruttore:</strong> si salva da solo, al clic; non c'è un «Salva». La riga «Adesso» sotto dice com'è.</span></li>
                <!-- prova: app/Http/Middleware/CheckExternalCron.php:36 «abort(404);» -->
                <!-- prova: app/Http/Controllers/Impostazioni/CronSettingsController.php:83 «if ($settings->external_cron_enabled && empty($settings->external_cron_token))» -->
                <li class="flex gap-2"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Spento:</strong> l'indirizzo segreto non risponde, e sparisce dalla pagina. Riaccendendo torna lo stesso.</span></li>
                <!-- prova: resources/js/pages/impostazioni/impostazioniCron.vue:243 «copiato ? 'Copiato' : 'Copia'» -->
                <li class="flex gap-2"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>«Copia»:</strong> copia l'indirizzo segreto, da incollare in cron-job.org; per un momento il pulsante dice «Copiato».</span></li>
                <!-- prova: app/Http/Controllers/Impostazioni/CronSettingsController.php:100 «$settings->external_cron_token = Str::uuid()->toString();» -->
                <!-- prova: app/Http/Middleware/CheckExternalCron.php:78 «abort(401, 'Token di sicurezza non valido.');» -->
                <li class="flex gap-2"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>«Nuova chiave»:</strong> dopo la conferma crea un indirizzo nuovo, e quello di prima smette di funzionare. Serve se l'indirizzo è finito a qualcun altro; poi in cron-job.org metti quello nuovo.</span></li>
                <!-- prova: app/Http/Middleware/CheckExternalCron.php:133 «abort(403, 'Indirizzo IP non autorizzato.');» -->
                <li class="flex gap-2"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Solo cron-job.org:</strong> un altro sito che chiama l'indirizzo segreto viene rifiutato, anche con la chiave giusta.</span></li>
                <!-- prova: resources/js/pages/impostazioni/impostazioniCron.vue:271 «href="/impostazioni/generali#pianificatore-interno"» -->
                <li class="flex gap-2"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Pianificatore interno:</strong> il riquadro in fondo dice se è acceso; si accende e si spegne nelle impostazioni generali, con «Cambialo nelle impostazioni generali».</span></li>
                <!-- prova: app/Services/RegistroModifiche/ImpostazioniNelRegistro.php:40 «'external_cron_enabled' => ['Automazione cloud (cron esterno)'» -->
                <!-- prova: app/Services/RegistroModifiche/ImpostazioniNelRegistro.php:41 «'external_cron_token' => ['Chiave del cron esterno'» -->
                <li class="flex gap-2"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Chi l'ha cambiato:</strong> nella «Storia» delle impostazioni generali, alle righe «Automazione cloud (cron esterno)» e «Chiave del cron esterno».</span></li>
              </ul>
            </div>
          </section>

          <h3 class="flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white"><Terminal class="h-5 w-5" /> Come si imposta</h3>
        </div>

        <Tabs defaultValue="cronjob" class="w-full">
          <TabsList class="grid h-auto w-full grid-cols-2 sm:grid-cols-4 mb-6">
            <TabsTrigger value="locale">Su questo computer</TabsTrigger>
            <TabsTrigger value="cronjob">cron-job.org</TabsTrigger>
            <TabsTrigger value="cpanel">cPanel</TabsTrigger>
            <TabsTrigger value="plesk">Plesk / VPS</TabsTrigger>
          </TabsList>

          <!-- Su questo computer -->
          <TabsContent value="locale" class="space-y-6 text-sm text-slate-700 dark:text-slate-300">
            <section>
              <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2"><Laptop class="w-5 h-5" /> Non serve un cron</h3>
              <ul class="mb-3 list-disc space-y-1.5 pl-5">
                <li>Accendi <strong>«Pianificatore interno»</strong> in Impostazioni generali.</li>
                <li>I lavori in programma e quelli in attesa partono mentre usi il programma.</li>
                <li>Controllo degli aggiornamenti e promemoria saltati a computer spento: alla prima pagina del pannello che apri.</li>
              </ul>
              <a href="/impostazioni/generali#pianificatore-interno" class="inline-flex h-[30px] items-center rounded-lg border border-slate-300 bg-white px-2.5 text-xs font-semibold text-slate-900 shadow-2xs hover:bg-slate-100 dark:border-slate-700 dark:bg-slate-900 dark:text-white dark:hover:bg-slate-800">Apri «Pianificatore interno»</a>
            </section>
          </TabsContent>

          <!-- cron-job.org -->
          <TabsContent value="cronjob" class="space-y-6 text-sm text-slate-700 dark:text-slate-300">
            <section>
              <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">Per gli hosting condivisi (senza terminale)</h3>
              <ul class="list-disc space-y-1.5 pl-5">
                <li>Serve se il tuo hosting non permette di impostare il cron (per esempio Altervista).</li>
                <li><strong>cron-job.org</strong> è gratuito: ogni minuto visita l'indirizzo segreto del tuo programma.</li>
              </ul>
            </section>
            <section>
              <h3 class="font-bold text-slate-900 dark:text-white mb-2">Passo 1: accendi cron-job.org in questa pagina</h3>
              <p class="mb-3">Accendi {{ INTERRUTTORE }} e copia l'indirizzo segreto con <strong>«Copia»</strong>.</p>
            </section>
            <section>
              <h3 class="font-bold text-slate-900 dark:text-white mb-2">Passo 2: imposta cron-job.org</h3>
              <ul class="space-y-2 list-disc pl-5">
                <li>Crea un account gratuito su <a href="https://cron-job.org" target="_blank" rel="noopener noreferrer" class="font-medium text-slate-900 underline underline-offset-2 hover:no-underline dark:text-white">cron-job.org</a>.</li>
                <li>Clicca su <strong>«Create cronjob»</strong>.</li>
                <li>Nel campo URL incolla l'indirizzo copiato al passo 1.</li>
                <li>In <strong>«Execution schedule»</strong> scegli <strong>ogni minuto</strong> («Every 1 minute»).</li>
                <li>Salva.</li>
              </ul>
              <div class="mt-4 flex gap-3 rounded-lg border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                <Info class="mt-0.5 h-5 w-5 shrink-0 text-slate-900 dark:text-white" />
                <p class="text-[13px] leading-relaxed text-slate-700 dark:text-slate-300">
                  Dopo un paio di minuti la card «Pianificatore» dice <strong class="text-slate-900 dark:text-white">Attivo</strong>, «con cron-job.org».
                </p>
              </div>
              <p class="mt-3">Con la stessa chiamata partono anche i <strong>lavori in attesa</strong> (le scadenze in «Da fare», i promemoria F24, le email): non serve un secondo cron.</p>
            </section>
          </TabsContent>

          <!-- cPanel -->
          <TabsContent value="cpanel" class="space-y-6 text-sm text-slate-700 dark:text-slate-300">
            <section>
              <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">Su cPanel</h3>
              <p class="mb-3">Il cron del server è più stabile di cron-job.org.</p>
            </section>
            <section>
              <h3 class="font-bold text-slate-900 dark:text-white mb-2">Istruzioni operative</h3>
              <ul class="space-y-3 list-decimal pl-5 mb-4">
                <li>In questa pagina spegni {{ INTERRUTTORE }}: non serve più.</li>
                <li>In cPanel cerca il menu dei lavori a orario: <strong>«Cron jobs»</strong> o <strong>«Processi cron»</strong>.</li>
                <li>Lì aggiungi <strong>due righe</strong>, tutte e due <strong>ogni minuto (* * * * *)</strong>, adattando il percorso:</li>
              </ul>
              <h4 class="font-bold text-slate-900 dark:text-white mb-1 flex items-center gap-2 text-[13px]"><Terminal class="w-3.5 h-3.5" /> Riga 1 — Pianificatore</h4>
              <ComandoDaCopiare :comando="COMANDI.cpanelPianificatore" class="mb-3" />
              <h4 class="font-bold text-slate-900 dark:text-white mb-1 flex items-center gap-2 text-[13px]"><Terminal class="w-3.5 h-3.5" /> Riga 2 — Lavori in attesa</h4>
              <ComandoDaCopiare :comando="COMANDI.cpanelLavori" class="mb-2" />
              <p class="text-xs text-slate-500 dark:text-slate-400 mb-2">Se il programma non è in <span class="font-semibold text-slate-900 dark:text-white">public_html</span> o usi un'altra versione di PHP, cambia il percorso.</p>

              <div class="mt-4 flex gap-3 rounded-lg border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                <AlertTriangle class="mt-0.5 h-5 w-5 shrink-0 text-slate-900 dark:text-white" />
                <p class="text-[13px] leading-relaxed text-slate-700 dark:text-slate-300">
                  <strong class="text-slate-900 dark:text-white">Senza la seconda riga</strong> scadenze, promemoria F24 ed email restano in attesa. Se hai già la prima, aggiungi solo la seconda: il file <span class="font-semibold text-slate-900 dark:text-white">.env</span> non si cambia.
                </p>
              </div>
            </section>
          </TabsContent>

          <!-- Plesk -->
          <TabsContent value="plesk" class="space-y-6 text-sm text-slate-700 dark:text-slate-300">
            <section>
              <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">Su Plesk o un server privato</h3>
              <ul class="list-disc space-y-1.5 pl-5">
                <li>Servono <strong>due comandi separati</strong>.</li>
                <li>Con una sola chiamata dal web il server può fermarsi per tempo scaduto (errore 500).</li>
              </ul>
            </section>

            <section>
              <h3 class="font-bold text-slate-900 dark:text-white mb-2">1. Cambia il file .env</h3>
              <p class="mb-2">Apri il file <span class="font-semibold text-slate-900 dark:text-white">.env</span> nella cartella principale del programma e scrivi:</p>
              <ComandoDaCopiare :comando="COMANDI.env" class="mb-1" />
              <p class="text-xs text-slate-500 dark:text-slate-400 mb-2">Con «false» il primo comando non fa partire i lavori in attesa: li fa partire il secondo.</p>
              <div class="mb-4 flex gap-2 rounded-md border border-slate-200 bg-slate-50 p-3 dark:border-slate-800 dark:bg-slate-800/50">
                <AlertTriangle class="mt-0.5 h-4 w-4 shrink-0 text-slate-900 dark:text-white" />
                <p class="text-xs leading-relaxed text-slate-700 dark:text-slate-300">
                  <strong class="text-slate-900 dark:text-white">Importante:</strong> cambia solo il file <span class="font-semibold text-slate-900 dark:text-white">.env</span>, mai <span class="font-semibold text-slate-900 dark:text-white">config/app.php</span>.
                </p>
              </div>
            </section>

            <section>
              <h3 class="font-bold text-slate-900 dark:text-white mb-2">2. Svuota la cache (obbligatorio)</h3>
              <p class="mb-2 text-[13px]">Il programma deve rileggere il <span class="font-semibold text-slate-900 dark:text-white">.env</span>: svuota la cache (la sua memoria temporanea). Scegli:</p>

              <div class="space-y-3 mb-4">
                <div class="rounded-lg border border-slate-200 p-3 dark:border-slate-800">
                  <h4 class="font-bold text-slate-900 dark:text-white text-[13px] mb-1">Strada A: con un aggiornamento</h4>
                  <p class="text-xs text-slate-600 dark:text-slate-400">Se il pannello propone un aggiornamento, installalo: svuota la cache da sé.</p>
                </div>

                <div class="rounded-lg border border-slate-200 p-3 dark:border-slate-800">
                  <h4 class="font-bold text-slate-900 dark:text-white text-[13px] mb-1">Strada B: con un comando</h4>
                  <p class="text-xs text-slate-600 dark:text-slate-400 mb-2">Se non devi aggiornare, lancia questo comando dal terminale (SSH):</p>
                  <ComandoDaCopiare :comando="COMANDI.svuotaCache" />
                </div>
              </div>
            </section>

            <section>
              <h3 class="font-bold text-slate-900 dark:text-white mb-2">3. Imposta i due cron in Plesk</h3>
              <p class="mb-3">Spegni {{ INTERRUTTORE }}, poi in Plesk crea <strong>due attività pianificate</strong>, ogni minuto (* * * * *).</p>
              <div class="grid gap-3 mb-3">
                <div>
                  <h4 class="font-bold text-slate-900 dark:text-white mb-1 flex items-center gap-2 text-[13px]">
                    <Terminal class="w-3.5 h-3.5" /> Cron 1 — Pianificatore (manutenzione)
                  </h4>
                  <ComandoDaCopiare :comando="COMANDI.pleskPianificatore" />
                </div>
                <div>
                  <h4 class="font-bold text-slate-900 dark:text-white mb-1 flex items-center gap-2 text-[13px]">
                    <Terminal class="w-3.5 h-3.5" /> Cron 2 — Lavori in attesa (email, scadenze, F24)
                  </h4>
                  <ComandoDaCopiare :comando="COMANDI.pleskLavori" />
                </div>
              </div>
              <div class="flex gap-2 rounded-md border border-slate-200 bg-slate-50 p-3 dark:border-slate-800 dark:bg-slate-800/50">
                <AlertTriangle class="mt-0.5 h-4 w-4 shrink-0 text-slate-900 dark:text-white" />
                <p class="text-xs leading-relaxed text-slate-700 dark:text-slate-300">
                  Cambia <span class="font-semibold text-slate-900 dark:text-white">tuodominio.it</span> e la versione di PHP (per esempio <span class="font-semibold text-slate-900 dark:text-white">8.4</span>). Nel <span class="font-semibold text-slate-900 dark:text-white">.env</span> ci deve essere <span class="font-semibold text-slate-900 dark:text-white">QUEUE_CONNECTION=database</span>.
                </p>
              </div>
            </section>

            <section>
              <h3 class="font-bold text-slate-900 dark:text-white mb-2 mt-4">4. Controlla</h3>
              <p class="text-[13px] mb-2">Dopo 2-3 minuti guarda la card «Pianificatore» in alto:</p>
              <ul class="space-y-1.5 list-disc pl-5 text-[13px]">
                <li><strong class="text-slate-900 dark:text-white">Attivo, «con il cron del server»</strong>: a posto.</li>
                <li><strong class="text-slate-900 dark:text-white">Attivo, «con cron-job.org»</strong>: cron-job.org sta ancora chiamando, spegnilo.</li>
                <li><strong class="text-slate-900 dark:text-white">Fermo</strong>: i comandi di Plesk non partono. Leggi gli errori nel pannello di Plesk.</li>
              </ul>
            </section>
          </TabsContent>
        </Tabs>

      </div>
    </SheetContent>
  </Sheet>
</template>
