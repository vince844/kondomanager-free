<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La guida di «Questa installazione», nella finestra che si apre di lato. Nella grafica nuova (decisione 1048) in bianco e nero, a schema: «Usare la
 * pagina» in cima, poi dove si accendono le funzioni, con le variabili (la pagina non le scrive), poi l'ultimo avvio del contenitore.
 * Accanto a ogni frase, nel sorgente, la riga di codice che la prova (`prova: file:riga «testo»`): la prova della guida controlla che ci sia.
 */
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { ChevronRight, MousePointerClick, Power, Server, ToggleLeft } from 'lucide-vue-next';

defineProps<{ open: boolean }>();
defineEmits(['update:open']);
</script>

<template>
    <Sheet :open="open" @update:open="$emit('update:open', $event)">
        <!-- Si apre dall'inizio: senza `.prevent` il cassetto mette il cursore sul primo pulsante e scende fin lì. -->
        <SheetContent class="w-full overflow-y-auto p-0 sm:w-[600px] sm:max-w-2xl" data-testid="guida-installazione" @open-auto-focus.prevent>
            <div class="px-6 py-8">
                <SheetHeader class="mb-7">
                    <div class="mb-2 flex items-center gap-3">
                        <div class="rounded-lg bg-neutral-950 p-2 text-white dark:bg-white dark:text-neutral-950"><Server class="size-5" aria-hidden="true" /></div>
                        <SheetTitle class="text-xl font-bold tracking-tight">Guida: questa installazione</SheetTitle>
                    </div>
                    <SheetDescription class="text-sm text-muted-foreground">I fatti di questa installazione, e dove si accendono le sue funzioni.</SheetDescription>
                </SheetHeader>

                <div class="space-y-8 text-sm text-slate-700 dark:text-slate-300">
                    <section data-testid="guida-usare-la-pagina">
                        <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white"><MousePointerClick class="h-4 w-4" /> Usare la pagina</h3>
                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                            <ul class="space-y-2">
                                <li class="flex gap-2"><!-- prova: resources/js/pages/impostazioni/impostazioniInstallazione.vue:147 «<div v-if="spazio" :class="CARD" data-card="spazio">» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Le card:</strong> i fatti dell'installazione, solo il dato. «Spazio dei documenti» c'è solo con un tetto, «L'ultimo avvio» solo nel contenitore.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Services/CondominioService.php:88 «if ($limite > 0 && Condominio::count() >= $limite)» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>«Condomini»:</strong> con un tetto, per esempio 26 di 30. I dimostrativi sono accanto e contano nel tetto: con 26 e 3 dimostrativi se ne aggiunge uno solo.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Services/Documenti/SpazioDocumenti.php:34 «$firma = app(PrintSettings::class)->firma_stampe_path;» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>«Spazio dei documenti»:</strong> i documenti caricati, le loro versioni di prima e la firma delle stampe, sommati.</span></li>
                                <li class="flex gap-2"><!-- prova: config/kondomanager.php:35 «e non blocca i caricamenti: chi ospita» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span>Lo spazio si mostra e basta: passato il tetto, i caricamenti non si fermano.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/pages/impostazioni/impostazioniInstallazione.vue:80 «effimeri: 'Sul disco locale',» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>«Dove stanno i documenti»:</strong> «Sul disco locale», «Su un volume separato» o «Su un disco esterno (S3)».</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/pages/impostazioni/impostazioniInstallazione.vue:193 «{{ f.accesa ? 'Accesa' : 'Spenta' }}» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Le funzioni:</strong> «Accesa» in verde, «Spenta» in grigio. Da questa pagina non si cambiano: qui sotto c'è dove.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Http/Controllers/Impostazioni/InstallazioneController.php:48 «'gestione_piano_url' => config('kondomanager.gestione_piano_url') ?: null,» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>«Gestisci il tuo piano»</strong> c'è solo se chi ospita l'installazione ha dato l'indirizzo della sua area clienti.</span></li>
                            </ul>
                        </div>
                    </section>

                    <section data-testid="guida-dove-si-accendono">
                        <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white"><ToggleLeft class="h-4 w-4" /> Dove si accendono le funzioni</h3>
                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                            <p class="mb-3">Quasi tutte con una variabile del file <strong>.env</strong>, o dell'ambiente del contenitore. Le cambia chi gestisce il server.</p>
                            <ul class="space-y-2">
                                <li class="flex gap-2"><!-- prova: config/installer.php:202 «$installerEnabled = env('INSTALLER_ENABLED');» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>«Aggiornamenti dal pannello»:</strong> <strong>INSTALLER_ENABLED=true</strong>.</span></li>
                                <li class="flex gap-2"><!-- prova: config/installer.php:193 «costruisce lo zip pubblicato lo porta a `true`» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span>Lo zip pubblicato li ha già accesi; chi installa dai sorgenti li ha spenti.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Services/UpdateService.php:143 «return ! $this->isAutoUpdateEnabled() && (bool) config('kondomanager.controllo_versione_nuova', false);» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>«Avviso della versione nuova»:</strong> <strong>CONTROLLO_VERSIONE_NUOVA=true</strong>, dove gli aggiornamenti dal pannello sono spenti (l'immagine Docker).</span></li>
                                <li class="flex gap-2"><!-- prova: app/Support/FunzioniInstallazione.php:34 «'pianificatore_esterno' => ! self::pianificatoreDellInstallazione() && self::pianificatoreEsterno(),» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>«Lavori da cron-job.org»:</strong> l'interruttore in «Automazione cloud». Con il pianificatore di chi gestisce l'installazione non si usa.</span></li>
                                <li class="flex gap-2"><!-- prova: config/kondomanager.php:116 «'pianificatore_dell_installazione' => filter_var(env('PIANIFICATORE_DELL_INSTALLAZIONE', false)» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>«Pianificatore di chi gestisce l'installazione»:</strong> <strong>PIANIFICATORE_DELL_INSTALLAZIONE=1</strong>. «Automazione cloud» sparisce dalle impostazioni.</span></li>
                                <li class="flex gap-2"><!-- prova: config/backup.php:21 «'enabled' => (bool) env('BACKUP_ENABLED', true),» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>«Backup interni»:</strong> accesi di serie. <strong>BACKUP_ENABLED=false</strong> li spegne, dove i backup li fa chi gestisce il server.</span></li>
                                <li class="flex gap-2"><!-- prova: config/kondomanager.php:56 «'disco_documenti' => env('DOCUMENTI_DISK', 'local') === 's3'» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>«Archiviazione esterna»:</strong> <strong>DOCUMENTI_DISK=s3</strong>, con i dati del disco nelle variabili <strong>AWS_</strong>.</span></li>
                                <li class="flex gap-2"><!-- prova: config/kondomanager.php:104 «'posta_dell_installazione' => filter_var(env('POSTA_DELL_INSTALLAZIONE', false)» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>«Posta di chi gestisce l'installazione»:</strong> <strong>POSTA_DELL_INSTALLAZIONE=1</strong>. In «Configurazione email» la posta si legge e basta.</span></li>
                                <li class="flex gap-2"><!-- prova: config/kondomanager.php:27 «'limite_condomini' => (int) env('LIMITE_CONDOMINI', 0),» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>I tetti:</strong> <strong>LIMITE_CONDOMINI</strong> e <strong>LIMITE_SPAZIO_MB</strong>, in megabyte. Senza, o con 0, nessun tetto.</span></li>
                                <li class="flex gap-2"><!-- prova: config/kondomanager.php:69 «'gestione_piano_url' => env('GESTIONE_PIANO_URL'),» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>«Gestisci il tuo piano»:</strong> l'indirizzo in <strong>GESTIONE_PIANO_URL</strong>.</span></li>
                            </ul>
                        </div>
                    </section>

                    <section data-testid="guida-ultimo-avvio">
                        <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white"><Power class="h-4 w-4" /> L'ultimo avvio</h3>
                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                            <ul class="space-y-2">
                                <li class="flex gap-2"><!-- prova: app/Http/Controllers/Impostazioni/InstallazioneController.php:69 «'secondi' => $avvio['secondi']» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Che cosa dice:</strong> com'è andato l'ultimo avvio del contenitore, quando, e in quanti secondi.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/pages/impostazioni/impostazioniInstallazione.vue:89 «const alPasso =» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span>«Non riuscito» o «Non concluso» dicono anche il passo. Il dettaglio è nel registro del contenitore.</span></li>
                                <li class="flex gap-2"><!-- prova: docker/production/avvio.sh:67 «AVVIO FERMO al passo» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Se non riesce:</strong> il registro dice «AVVIO FERMO al passo …» e perché.</span></li>
                                <li class="flex gap-2"><!-- prova: docker/production/nginx-avvio-fermo.conf:30 «return 503» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span>Il contenitore resta acceso e risponde 503. Corretto il problema, riavvialo; se cambi le variabili, ricrealo.</span></li>
                                <li class="flex gap-2"><!-- prova: docker/production/diario-avvio.php:17 «AVVII_TENUTI = 10» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span><strong>Dove sta il diario:</strong> in <strong>storage/logs/avvio.json</strong>, con gli ultimi 10 avvii.</span></li>
                                <li class="flex gap-2"><!-- prova: config/backup.php:66 «storage/logs» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400" /><span>Il diario non entra nei backup.</span></li>
                            </ul>
                        </div>
                    </section>
                </div>
            </div>
        </SheetContent>
    </Sheet>
</template>
