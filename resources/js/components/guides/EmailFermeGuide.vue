<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La guida delle email ferme, nel cassetto che si apre con «Guida» dalla finestra «Email ferme»: come funziona, chi decide, i casi, che cosa dice il registro
 * degli invii. A schema, una cosa per riga, con accanto nel sorgente la riga di codice che la prova (`prova: file:riga «testo»`).
 */
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { ChevronRight, ListChecks, Mail, ShieldCheck, Shapes, FileText } from 'lucide-vue-next';

defineProps<{ open: boolean }>();
defineEmits(['update:open']);
</script>

<template>
    <Sheet :open="open" @update:open="$emit('update:open', $event)">
        <SheetContent class="w-full overflow-y-auto p-0 sm:w-[560px] sm:max-w-xl" data-testid="guida-email-ferme-cassetto">
            <div class="px-6 py-8">
                <SheetHeader class="mb-8">
                    <div class="mb-2 flex items-center gap-3">
                        <div class="rounded-lg bg-amber-100 p-2 text-amber-700 dark:bg-amber-900/60 dark:text-amber-300"><Mail class="h-6 w-6" /></div>
                        <SheetTitle class="text-2xl font-extrabold tracking-tight">Guida: le email ferme</SheetTitle>
                    </div>
                    <SheetDescription class="text-base text-slate-600 dark:text-slate-400">
                        Che cosa succede alle email quando il programma resta chiuso per giorni.
                    </SheetDescription>
                </SheetHeader>

                <div class="space-y-8 text-sm text-slate-700 dark:text-slate-300">
                    <section>
                        <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white"><ListChecks class="h-4 w-4" /> Come funziona</h3>
                        <ol class="space-y-2 rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                            <li class="flex gap-2"><!-- prova: app/Services/Coda/EmailFerme.php:113 «ClassiInCoda::ORE * 3600» --><span class="w-4 shrink-0 font-bold text-amber-600 dark:text-amber-400">1</span><span>Un'email in attesa da più di 3 giorni non parte e non si cancella: si ferma.</span></li>
                            <li class="flex gap-2"><!-- prova: app/Services/Coda/EmailFerme.php:819 «email ferme dal {$giorno}» --><span class="w-4 shrink-0 font-bold text-amber-600 dark:text-amber-400">2</span><span>Nell'Action inbox compare un compito per condominio, in cima in «Da decidere»: «4 email ferme dal 30/11».</span></li>
                            <li class="flex gap-2"><!-- prova: resources/js/lib/coda/emailFerme.ts:138 «righe.filter((r) => r.si_puo_mandare)» --><span class="w-4 shrink-0 font-bold text-amber-600 dark:text-amber-400">3</span><span>«Scegli quali mandare» apre l'elenco, tutte spuntate: togli quelle da non mandare.</span></li>
                            <li class="flex gap-2"><!-- prova: resources/js/lib/coda/emailFerme.ts:144 «export function corpoDiManda» --><span class="w-4 shrink-0 font-bold text-amber-600 dark:text-amber-400">4</span><span>«Manda le spuntate» le manda adesso; le non spuntate non partono.</span></li>
                            <li class="flex gap-2"><!-- prova: app/Services/Coda/EmailFerme.php:716 «'Non mandata: deciso da '» --><span class="w-4 shrink-0 font-bold text-amber-600 dark:text-amber-400">5</span><span>«Non mandare» non ne manda nessuna: nel registro degli invii la riga dice chi l'ha deciso e quando.</span></li>
                            <li class="flex gap-2"><span class="w-4 shrink-0 font-bold text-amber-600 dark:text-amber-400">6</span><span>Finché nessuno decide, non parte niente.</span></li>
                            <li class="flex gap-2"><!-- prova: resources/js/lib/inbox/risposteDelCompito.ts:65 «c.type === 'email_ferme'» --><span class="w-4 shrink-0 font-bold text-amber-600 dark:text-amber-400">7</span><span>Il compito si chiude da solo quando sono tutte decise: dal menu «⋯» puoi solo fartelo ricordare.</span></li>
                        </ol>
                    </section>
                    <section>
                        <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white"><ShieldCheck class="h-4 w-4" /> Chi decide</h3>
                        <ul class="space-y-2 rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                            <li class="flex gap-2"><!-- prova: app/Services/Coda/EmailFerme.php:422 «'gestionale' => $ha(Permission::ACCESS_ADMIN_PANEL)» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-amber-500" /><span>Ricevute, lettere, fogli di conguaglio e promemoria delle assemblee: chi accede al gestionale.</span></li>
                            <li class="flex gap-2"><!-- prova: app/Services/Coda/EmailFerme.php:423 «'comunicazioni' => $ha(Permission::PUBLISH_COMUNICAZIONI)» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-amber-500" /><span>Gli avvisi del portale: chi può pubblicare quel contenuto, o moderarlo.</span></li>
                            <li class="flex gap-2"><!-- prova: app/Services/Coda/EmailFerme.php:498 «'chi_decide' => $puo ? null» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-amber-500" /><span>Gli altri vedono la riga senza casella, con scritto chi decide.</span></li>
                            <li class="flex gap-2"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-amber-500" /><span>L'amministratore decide su tutte.</span></li>
                        </ul>
                    </section>
                    <section>
                        <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white"><Shapes class="h-4 w-4" /> Casi</h3>
                        <dl class="divide-y divide-slate-100 rounded-xl border border-slate-200 p-4 dark:divide-slate-800 dark:border-slate-800">
                            <div class="grid grid-cols-[8.5rem_minmax(0,1fr)] gap-3 py-2"><!-- prova: app/Services/Coda/EmailFerme.php:87 «se le cifre sono cambiate o il termine è passato, non parte e la riga lo dice» --><dt class="font-semibold text-slate-900 dark:text-white">Sollecito</dt><dd>Se le cifre sono cambiate nei giorni di fermo, o il termine «entro il …» è passato, non parte e la riga lo dice.</dd></div>
                            <div class="grid grid-cols-[8.5rem_minmax(0,1fr)] gap-3 py-2"><!-- prova: app/Support/Coda/ClassiInCoda.php:89 «parte comunque, con la data dell\'accesso» --><dt class="font-semibold text-slate-900 dark:text-white">Avviso di accesso</dt><dd>«Accesso da un dispositivo nuovo» parte sempre, con la data dell'accesso.</dd></div>
                            <div class="grid grid-cols-[8.5rem_minmax(0,1fr)] gap-3 py-2"><!-- prova: app/Support/Coda/ClassiInCoda.php:85 «lo scadenziario: gira sempre, in ordine» --><dt class="font-semibold text-slate-900 dark:text-white">Scadenze e F24</dt><dd>Si aggiornano da sé: non aspettano niente.</dd></div>
                            <div class="grid grid-cols-[8.5rem_minmax(0,1fr)] gap-3 py-2"><!-- prova: app/Services/Coda/EmailFerme.php:93 «Non c\'è più: non parte» --><dt class="font-semibold text-slate-900 dark:text-white">Già cancellata</dt><dd>Una comunicazione tolta nel frattempo: «Non c'è più: non parte», senza casella.</dd></div>
                        </dl>
                    </section>
                    <section>
                        <h3 class="mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white"><FileText class="h-4 w-4" /> Nel registro degli invii</h3>
                        <ul class="space-y-2 rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                            <li class="flex gap-2"><!-- prova: resources/js/lib/coda/emailFerme.ts:47 «export const DECIDI» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-amber-500" /><span>Mentre aspetta, la riga resta «in coda» e dice «Ferma dal 30/11: decidi nell'Action inbox».</span></li>
                            <li class="flex gap-2"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-amber-500" /><span>Lo dicono le ricevute, la pagina dell'incasso, «Rate scadute», la corrispondenza della persona, i fogli di conguaglio.</span></li>
                            <li class="flex gap-2"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-amber-500" /><span>Il collegamento apre l'Action inbox con l'elenco già aperto.</span></li>
                        </ul>
                    </section>
                    <section>
                        <h3 class="mb-3 text-lg font-bold text-slate-900 dark:text-white">Un caso</h3>
                        <p class="rounded-xl border border-slate-200 p-4 dark:border-slate-800">Lunedì registri tre incassi con la ricevuta per email e chiudi il portatile. Lo riapri
                            dopo una settimana: le tre ricevute sono ferme. Le lasci spuntate e premi «Manda le spuntate».</p>
                    </section>
                </div>
            </div>
        </SheetContent>
    </Sheet>
</template>
