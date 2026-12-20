<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La «Guida» della pagina «Backup e ripristino», nel cassetto: come si usa la pagina, che cosa c'è nell'archivio, come si ripristina e come si custodisce.
 * In bianco e nero, come le altre guide delle impostazioni nella grafica nuova; i nomi dei file in grassetto, non nel carattere a spaziatura fissa.
 */
import { Sheet, SheetContent, SheetHeader, SheetTitle, SheetDescription } from '@/components/ui/sheet';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { AlertTriangle, ChevronRight, DatabaseBackup, Info, MousePointerClick } from 'lucide-vue-next';

defineProps<{
    open: boolean;
}>();

defineEmits(['update:open']);
</script>

<template>
  <Sheet :open="open" @update:open="$emit('update:open', $event)">
    <!-- Si apre dall'inizio: senza `.prevent` il cassetto mette il cursore sulle schede e scende fin lì. -->
    <SheetContent class="sm:max-w-2xl overflow-y-auto w-full sm:w-[600px] p-0" data-testid="guida-backup" @open-auto-focus.prevent>
      <div class="px-6 py-8">
        <SheetHeader class="mb-7">
          <div class="flex items-center gap-3 mb-2">
            <div class="rounded-lg bg-neutral-950 p-2 text-white dark:bg-white dark:text-neutral-950">
              <DatabaseBackup class="size-5" aria-hidden="true" />
            </div>
            <SheetTitle class="text-xl font-bold tracking-tight">Guida: backup e ripristino</SheetTitle>
          </div>
          <SheetDescription class="text-sm text-muted-foreground">
            Un backup è una copia del programma in un file zip: serve a tornare indietro o a spostarlo su un altro server.
          </SheetDescription>
        </SheetHeader>

        <div class="space-y-8 text-sm text-slate-700 dark:text-slate-300">
          <section data-testid="guida-usare-la-pagina">
            <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white"><MousePointerClick class="h-5 w-5" /> Usare la pagina</h3>
            <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
              <ul class="space-y-2">
                <!-- prova: resources/js/pages/impostazioni/impostazioniBackups.vue:709 «find((b: BackupItem) => b.status === 'completed')» -->
                <li class="flex gap-2"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Le card:</strong> l'ultimo backup riuscito, quanti ce ne sono sul server e se la password dei backup c'è.</span></li>
                <!-- prova: resources/js/pages/impostazioni/impostazioniBackups.vue:909 «preflight.ok_db_only : preflight.ok» -->
                <li class="flex gap-2"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>«Crea backup»:</strong> sta sotto le scelte. È spento se il server non può fare quel backup: accanto, in rosso, c'è che cosa manca.</span></li>
                <!-- prova: resources/js/pages/impostazioni/impostazioniBackups.vue:201 «if (isRunning(running.value)) pump()» -->
                <li class="flex gap-2"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Mentre gira:</strong> lascia la pagina aperta. Se si interrompe, riaprendo la pagina riprende da dove era rimasto.</span></li>
                <!-- prova: resources/js/pages/impostazioni/impostazioniBackups.vue:998 «:disabled="unBackupInCorso"» -->
                <li class="flex gap-2"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>«Ripristina»:</strong> è spento mentre un backup è in corso. Aspetta che finisca, o annullalo dalla sua riga.</span></li>
                <!-- prova: resources/js/pages/impostazioni/impostazioniBackups.vue:354 «else richiediConferma(vai)» -->
                <li class="flex gap-2"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>«Scarica»:</strong> se non hai ridigitato la password da poco, prima te la chiede; poi lo scarico parte da solo.</span></li>
                <!-- prova: resources/js/pages/impostazioni/impostazioniBackups.vue:1029 «@select="copyChecksum(backup.checksum)"» -->
                <li class="flex gap-2"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>«Altro»:</strong> cambia la descrizione, copia l'impronta SHA-256, elimina il backup (con la conferma).</span></li>
                <!-- prova: app/Services/Backup/BackupManager.php:503 «->slice($keepLast)» -->
                <li class="flex gap-2"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>«Backup da conservare»:</strong> alla fine di ogni backup nuovo, quelli riusciti oltre questo numero si cancellano da soli, dal più vecchio.</span></li>
                <!-- prova: resources/js/pages/impostazioni/impostazioniBackups.vue:749 «const impostazioniCambiate = computed(» -->
                <li class="flex gap-2"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>«Salva impostazioni»:</strong> si accende quando cambi il numero, e salva solo «Backup da conservare».</span></li>
                <!-- prova: resources/js/pages/impostazioni/impostazioniBackups.vue:601 «const salvaLaPassword = () => {» -->
                <li class="flex gap-2"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>«Imposta password»:</strong> in fondo alla pagina, nella riga «La password dei backup». Apre una finestra: «Salva la password» la salva subito.</span></li>
                <!-- prova: app/Services/RegistroModifiche/ImpostazioniNelRegistro.php:96 «'retention_keep_last' => ['Backup da conservare'» -->
                <!-- prova: app/Services/Restore/RegistroNelRipristino.php:621 «->scheda('impostazioni_backup', null)» -->
                <li class="flex gap-2"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>«Storia»:</strong> chi ha cambiato «Backup da conservare», e i ripristini fatti da questa pagina.</span></li>
              </ul>
            </div>
          </section>

          <Tabs defaultValue="contenuto" class="w-full">
            <TabsList class="grid w-full grid-cols-3 mb-6">
              <TabsTrigger value="contenuto">Contenuto</TabsTrigger>
              <TabsTrigger value="ripristino">Ripristino</TabsTrigger>
              <TabsTrigger value="sicurezza">Sicurezza</TabsTrigger>
            </TabsList>

            <!-- Contenuto -->
            <TabsContent value="contenuto" class="space-y-6">
              <section data-testid="guida-descrizione">
                <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">La descrizione</h3>
                <ul class="space-y-2 list-disc pl-5">
                  <li><strong>Quando la scrivi:</strong> sotto la scelta del tipo, prima di «Crea backup». È facoltativa, fino a 200 caratteri.</li>
                  <li><strong>Esempio:</strong> «Prima della chiusura del 2025».</li>
                  <li><strong>Dove la ritrovi:</strong> nell'elenco e nella finestra «Ripristina», anche dopo un ripristino.</li>
                  <li><strong>Per cambiarla:</strong> «Altro» sulla riga, poi «Cambia la descrizione».</li>
                  <li><strong>I backup che fa il programma</strong> se la scrivono da soli: prima di un aggiornamento e prima di un ripristino.</li>
                  <li><strong>Nel file dell'archivio</strong> resta quella di quando il backup è nato: le modifiche fatte dopo stanno nell'elenco.</li>
                </ul>
              </section>

              <section>
                <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">I due tipi</h3>
                <div class="divide-y divide-slate-200 overflow-hidden rounded-lg border border-slate-200 dark:divide-slate-800 dark:border-slate-800">
                  <div class="grid gap-1 p-3 sm:grid-cols-[9rem_1fr] sm:gap-3">
                    <p class="font-bold text-slate-900 dark:text-white">Completo</p>
                    <p>Database, documenti e configurazione: basta da solo per ripristinare o trasferire KondoManager su un altro server.</p>
                  </div>
                  <div class="grid gap-1 p-3 sm:grid-cols-[9rem_1fr] sm:gap-3">
                    <p class="font-bold text-slate-900 dark:text-white">Solo database</p>
                    <ul class="list-disc space-y-1 pl-5">
                      <li>Solo i dati, senza i documenti: più veloce e più leggero.</li>
                      <li>Utile prima di un'operazione delicata, come una chiusura d'esercizio.</li>
                      <li>Da solo non basta per un trasferimento.</li>
                    </ul>
                  </div>
                </div>
              </section>

              <section>
                <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">Che cosa c'è nello zip</h3>
                <ul class="space-y-2 list-disc pl-5">
                  <li><strong>db/database.sql:</strong> il database intero, da importare con phpMyAdmin o con MySQL.</li>
                  <li><strong>files/.env:</strong> la configurazione, con la APP_KEY (la chiave di cifratura, che non si ricostruisce) e le credenziali.</li>
                  <li><strong>files/storage/app:</strong> i documenti caricati: allegati dei condomini, firme, immagini.</li>
                  <li><strong>manifest.json:</strong> la carta d'identità del backup: versione, aggiornamenti del database, conteggi e impronte.</li>
                </ul>
                <div class="mt-4 flex gap-3 rounded-lg border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                  <Info class="mt-0.5 h-5 w-5 shrink-0 text-slate-500 dark:text-slate-400" />
                  <ul class="space-y-1 text-[13px] leading-relaxed">
                    <li>Il manifest.json lo scrive il programma: non va modificato né tolto dall'archivio.</li>
                    <li>«Ripristina» lo legge per controllare versione e integrità prima di toccare i dati.</li>
                  </ul>
                </div>
              </section>
            </TabsContent>

            <!-- Ripristino -->
            <TabsContent value="ripristino" class="space-y-6">
              <section>
                <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">Dalla pagina, con «Ripristina»</h3>
                <p class="mb-3">Riporta il programma a com'era nel backup, senza phpMyAdmin né terminale.</p>
                <ol class="space-y-2 list-decimal pl-5">
                  <li>«Ripristina» sulla riga del backup: la finestra mostra data, descrizione, tipo e dimensione.</li>
                  <li>Se il backup è protetto, scrivi la sua password.</li>
                  <li>Lascia acceso il backup di sicurezza: prima di sostituire i dati fa una copia di com'è adesso.</li>
                  <li>Conferma con la password del tuo account.</li>
                  <li>Il programma si ferma e mostra l'avanzamento. Alla fine tutti, tu compreso, rifanno l'accesso.</li>
                </ol>
                <div class="mt-4 flex gap-3 rounded-lg border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                  <Info class="mt-0.5 h-5 w-5 shrink-0 text-slate-500 dark:text-slate-400" />
                  <ul class="space-y-1 text-[13px] leading-relaxed">
                    <li><strong>Un backup di una versione più vecchia</strong> si ripristina lo stesso.</li>
                    <li>Il programma aggiorna da solo il database alla versione di adesso: non serve reinstallare quella vecchia.</li>
                  </ul>
                </div>
              </section>

              <section>
                <h3 class="text-base font-bold text-slate-900 dark:text-white mb-3">Installazioni con SQLite</h3>
                <p>Il backup non si ripristina dalla pagina: si mette il file db/database.sqlite dell'archivio al posto del database.</p>
              </section>

              <section>
                <h3 class="text-base font-bold text-slate-900 dark:text-white mb-3">Spostare su un altro server</h3>
                <p class="mb-3">La strada più semplice: un'installazione nuova, e lì «Ripristina». A mano, con phpMyAdmin e l'accesso ai file:</p>
                <ol class="space-y-2 list-decimal pl-5">
                  <li>Estrai lo zip e importa db/database.sql nel database nuovo (vuoto).</li>
                  <li>Copia il contenuto di files/storage/app dentro storage/app, sovrascrivendo.</li>
                  <li>Copia files/.env come .env e cambia <strong>solo</strong> le credenziali del database (DB_…) e l'indirizzo del sito (APP_URL).</li>
                </ol>
                <div class="mt-4 flex gap-3 rounded-lg border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                  <AlertTriangle class="mt-0.5 h-5 w-5 shrink-0 text-slate-900 dark:text-white" />
                  <ul class="space-y-1 text-[13px] leading-relaxed">
                    <li><strong>Non rigenerare mai la APP_KEY</strong> del .env del backup.</li>
                    <li>Con quella chiave sono cifrati alcuni dati (i due passaggi, la password della posta): con un'altra diventano illeggibili.</li>
                  </ul>
                </div>
              </section>
            </TabsContent>

            <!-- Sicurezza -->
            <TabsContent value="sicurezza" class="space-y-6">
              <section>
                <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">Come custodirlo</h3>
                <ul class="space-y-2 list-disc pl-5">
                  <li><strong>Scaricalo e tienilo fuori dal server</strong> (computer, disco esterno): un backup solo sul server non ti salva se si guasta il server.</li>
                  <li><strong>È un documento riservato:</strong> chi ha il file legge tutto, dati, documenti dei condomini e chiavi.</li>
                  <li><strong>L'impronta SHA-256</strong> («Altro», «Copia l'impronta SHA-256») serve a controllare che il file copiato altrove sia integro.</li>
                  <li><strong>Il momento giusto:</strong> quando nessuno sta registrando pagamenti o caricando documenti.</li>
                </ul>
              </section>

              <section>
                <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">La password dei backup (AES-256)</h3>
                <ul class="space-y-2 list-disc pl-5">
                  <li>Si imposta una volta sola, con «Imposta password» in fondo alla pagina.</li>
                  <li>Con la password impostata, «Cifra questo backup» parte acceso: lo spegni per un backup senza password.</li>
                  <li>È salvata cifrata sul server e non finisce mai dentro gli archivi.</li>
                  <li><strong>Password dimenticata = backup che non si apre più.</strong></li>
                  <li>Su Windows gli zip cifrati si aprono con 7-Zip (Esplora risorse non ci riesce); sul Mac con Keka.</li>
                  <li>Aprendo l'archivio i nomi dei file si vedono subito: la password la chiede al primo file che estrai. È normale.</li>
                </ul>
                <div class="mt-4 flex gap-3 rounded-lg border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                  <Info class="mt-0.5 h-5 w-5 shrink-0 text-slate-500 dark:text-slate-400" />
                  <ul class="space-y-1 text-[13px] leading-relaxed">
                    <li>I backup stanno in storage/app/backups, fuori dalla cartella pubblica del sito.</li>
                    <li>Non si raggiungono dal web: si scaricano solo da questa pagina, da amministratore.</li>
                  </ul>
                </div>
              </section>
            </TabsContent>
          </Tabs>
        </div>
      </div>
    </SheetContent>
  </Sheet>
</template>
