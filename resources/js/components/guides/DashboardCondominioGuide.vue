<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La guida della dashboard del condominio, nel cassetto che si apre da «Guida» nell'intestazione: che cosa raccoglie la pagina e, riquadro per
 * riquadro, che cosa fa davvero: «Sei mesi per agire», la tesoreria a 30 giorni, il saldo previsto con i tre scenari, le azioni consigliate con la simulazione,
 * la copertura del bilancio, l'Inbox operativa, gli altri riquadri. Accanto a ogni frase, nel sorgente, la riga di codice che la prova
 * (`prova: file:riga «testo»`): la prova della guida controlla che ci sia.
 */
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { ChartLine, ChevronRight, Hourglass, Inbox, LayoutDashboard, LayoutGrid, Scale, Sparkles, Wallet } from 'lucide-vue-next';

defineProps<{ open: boolean }>();
defineEmits(['update:open']);
</script>

<template>
    <Sheet :open="open" @update:open="$emit('update:open', $event)">
        <SheetContent class="sm:max-w-2xl overflow-y-auto w-full sm:w-[600px] p-0" data-testid="guida-dashboard-condominio">
            <div class="px-6 py-8">
                <SheetHeader class="mb-8">
                    <div class="flex items-center gap-3 mb-2">
                        <div class="p-2 bg-indigo-100 text-indigo-700 rounded-lg dark:bg-indigo-900 dark:text-indigo-300">
                            <LayoutDashboard class="w-6 h-6" />
                        </div>
                        <SheetTitle class="text-2xl font-extrabold tracking-tight">Guida: dashboard del condominio</SheetTitle>
                    </div>
                    <SheetDescription class="text-base text-slate-600 dark:text-slate-400">
                        Lo stato del condominio in una pagina: le scadenze della legge, il denaro dei prossimi 30 giorni, la copertura del bilancio e i compiti, con la
                        prossima azione di ognuno.
                    </SheetDescription>
                </SheetHeader>

                <div class="space-y-8 text-sm text-slate-700 dark:text-slate-300">
                    <section>
                        <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2"><LayoutDashboard class="w-4 h-4" /> A che cosa serve</h3>
                        <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800">
                            <ul class="space-y-2">
                                <li class="flex gap-2"><!-- prova: resources/js/pages/gestionale/dashboard/Dashboard.vue:420 «:condominio="props.condominio"» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>La pagina guarda il condominio scelto in alto, nell'esercizio scelto accanto: cambiando condominio cambia tutta la pagina.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Services/Gestionale/Debiti/SeiMesiPerAgire.php:23 «calcolati a ogni» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>Le date e le cifre si calcolano a ogni apertura. Niente parte da solo: ogni pulsante apre una pagina o una finestra, dove guardi e decidi tu.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/pages/gestionale/dashboard/Dashboard.vue:247 «const pageGuides = [» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>Le tre card in alto riassumono la pagina; qui sotto ogni riquadro è spiegato per intero.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/components/assemblee/AzioniDellaDashboard.vue:44 «data-testid="menu-azioni"» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>In alto, accanto a «Guida», il menu «Azioni» raccoglie le azioni veloci del condominio. Oggi c'è «Da portare in assemblea»: scrivi un punto per la prossima assemblea, e lo ritrovi quando la prepari. Lo vede chi gestisce le assemblee.</span></li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2"><Hourglass class="w-4 h-4" /> Sei mesi per agire</h3>
                        <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800">
                            <ul class="space-y-2">
                                <li class="flex gap-2"><!-- prova: app/Services/Gestionale/Debiti/SeiMesiPerAgire.php:24 «Una riga per ogni esercizio da cui viene la data dei sei mesi» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>La legge chiede di agire contro chi non paga entro sei mesi dalla chiusura dell'esercizio (art. 1129 c. 9 c.c.). Il riquadro ha una riga per ogni esercizio con rate scadute e non versate, in ordine di data: la data, i giorni che mancano, le persone e la cifra di quell'esercizio.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Services/Gestionale/Debiti/SeiMesiPerAgire.php:87 «return $giorni < 0 ? 'passata' : ($giorni <= self::GIORNI_COMPITO ? 'vicina' : 'lontana');» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>Il colore dice quanto manca: rosso se la data è passata, ambra se mancano 60 giorni o meno, grigio se è più lontana.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/lib/gestionale/debiti/seiMesiPerAgire.ts:138 «export const COLONNE_PERSONE = ['Persona', 'Non versato', 'A che punto è', 'Prossima azione', 'Registra che hai agito'] as const;» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>Aperta con la freccia, la riga mostra le persone con quanto non hanno versato, a che punto sono, la prossima azione e «Registra che hai agito». Fino a 8 persone tutte; oltre, le 5 con la cifra più alta e quante mancano.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/lib/gestionale/debiti/seiMesiPerAgire.ts:131 «export const FRASE_PIEDE_SCELGO_IO» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>La prossima azione la suggerisce il programma: un sollecito, la diffida, la spedizione da registrare, il fascicolo per il legale. Se spegni «Il programma suggerisce la prossima azione» nelle impostazioni del condominio, vedi le azioni possibili nel menu di ogni persona, e scegli tu.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Services/Gestionale/Debiti/SeiMesiPerAgire.php:29 «smette di valere» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>Dopo «Registra che hai agito» la persona esce dalla riga; torna se nella riga compare una rata nuova o se la cifra sale, e la frase lo dice con il giorno della registrazione.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Services/Gestionale/Debiti/SeiMesiPerAgire.php:28 «tranne chi ha la dispensa in vigore su tutte le sue rate della riga» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>Chi ha la dispensa dell'assemblea su tutte le sue rate della riga non c'è: la dispensa si registra da «Dispense dell'assemblea».</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/components/gestionale/seiMesi/SeiMesiPerAgireWidget.vue:358 «origine-tipo="sei_mesi"» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>In fondo alla riga aperta, «Da portare in assemblea» scrive per la prossima assemblea il punto della dispensa per i crediti di quell'esercizio, senza nomi; con la data entro 60 giorni il programma lo propone da sé fra i punti dell'ordine del giorno.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Services/Gestionale/Debiti/SeiMesiPerAgire.php:36 «per una riga con almeno una persona aperta e la data entro 60 giorni o passata» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>Una riga con la data passata o entro 60 giorni è anche un compito di «Da fare», con le risposte del menu «⋯».</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/components/gestionale/seiMesi/SeiMesiPerAgireWidget.vue:164 «return rotta('esercizi.apertura');» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>Sotto le righe, le rate senza la data dei sei mesi: aperte con la freccia, dicono per ogni persona perché manca e la prossima azione. Se manca l'esercizio dopo quello in corso, l'azione apre il nuovo esercizio, come nell'elenco degli esercizi; dopo l'apertura la data si calcola. Senza un esercizio prima da cui aprirlo, apre il piano rate.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Services/Gestionale/Debiti/SeiMesiPerAgire.php:59 «public const GIORNI_RENDICONTO = 180;» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>«Rendiconto in assemblea»: la legge chiede di convocare l'assemblea che approva il rendiconto entro 180 giorni dalla fine dell'esercizio (art. 1130 n. 10 c.c.). Il programma conta dal giorno dopo la fine; il pulsante è «Apri il rendiconto» o «Registra l'approvazione».</span></li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2"><Wallet class="w-4 h-4" /> Tesoreria a 30 giorni</h3>
                        <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800">
                            <ul class="space-y-2">
                                <li class="flex gap-2"><!-- prova: app/Services/Treasury/DisponibilitaDiOggi.php:27 «liquidità meno i conti dei fondi che non si possono usare» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>«Disponibile oggi» è il denaro che si può usare oggi: le casse e i conti di liquidità del condominio, meno i fondi vincolati.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Services/Treasury/DisponibilitaDiOggi.php:29 «Le righe di» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>«Da dove viene», accanto al titolo, apre il conto della cifra: ogni cassa e conto con il suo saldo, «Tutto il denaro», i fondi vincolati tolti, e «Vedi i movimenti» per ognuno.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Services/Treasury/TreasuryGuardianService.php:151 «$incassiAttesiCents = $attesi['scaduti'] + $attesi['in_scadenza'];» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>«Entrate attese» sono le rate dei condòmini già scadute e quelle che scadono nei 30 giorni, al netto del credito di ognuno nella stessa gestione: arrivano solo se pagano.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Services/Treasury/TreasuryGuardianService.php:133 «$uscitePredittiveCents += $residuo;» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>«Uscite previste» sono le fatture da pagare che scadono nei 30 giorni, comprese quelle già scadute, che contano da oggi.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/pages/gestionale/dashboard/components/TreasuryGuardianWidget.vue:134 «const fra30 = computed(» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>«Fra 30 giorni» è il saldo dell'ultimo giorno nello scenario scelto nel grafico accanto, e la riga sotto dice quale.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Services/Treasury/TreasuryGuardianService.php:161 «$livello = 'rosso';» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>Lo stato accanto al titolo è il semaforo: verde se il disponibile copre le uscite giorno per giorno, giallo se il saldo va sotto zero senza le entrate attese, rosso se ci va anche con le entrate attese. Guarda il giorno più basso dei 30, non solo l'ultimo.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/lib/gestionale/tesoreria/tesoreria.ts:80 «? `Fatture in scadenza ·» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>Due cassetti con la freccia: «Fatture in scadenza», quando il semaforo non è verde, con «Paga» su ogni fattura; e «Rate scadute dei condòmini», con la prossima azione di ogni persona: «Registra l'incasso», «Compensa» quando il suo credito copre la rata, «Manda un sollecito» quando la regola lo suggerisce.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Services/Treasury/TreasuryGuardianService.php:45 «public const TUTTE_FINO_A = 8;» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>In ogni cassetto fino a 8 righe tutte; oltre, le prime 5, e la riga di fondo dice quante mancano e la loro cifra.</span></li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2"><ChartLine class="w-4 h-4" /> Saldo previsto: i tre scenari</h3>
                        <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800">
                            <ul class="space-y-2">
                                <li class="flex gap-2"><!-- prova: resources/js/lib/gestionale/tesoreria/saldoPrevisto.ts:155 «return indiceSottoZero === 0 ? 'sotto zero da oggi'» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>Il grafico è il saldo a fine giornata dei prossimi 30 giorni, a gradini: la zona sotto zero è rossa, e un punto segna il primo giorno sotto zero, lo stesso della scritta in testa.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/lib/gestionale/tesoreria/saldoPrevisto.ts:63 «export const SCENARI» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>Sopra il grafico scegli lo scenario. «Senza le rate» conta solo le fatture e i movimenti già registrati: è quello all'apertura, il più prudente. «Con le rate in scadenza» aggiunge le rate dei condòmini che scadono nei 30 giorni, ognuna al suo giorno. «Se pagano tutti» aggiunge anche le rate già scadute, oggi.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/lib/gestionale/tesoreria/saldoPrevisto.test.ts:83 «expect(con[15]).toBe(3123);» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>Un esempio: oggi hai € 1.462,03; il 20/11 scadono fatture per € 3.830,80; il 30/11 scadono € 2.400,00 di rate; le rate già scadute sono € 6.592,97. Senza le rate il saldo va sotto zero il 20/11, a −€ 2.368,77, e ci resta. Con le rate in scadenza torna sopra il 30/11, a € 31,23. Se pagano tutti parte da € 8.055,00 e non va mai sotto zero.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/pages/gestionale/dashboard/components/TreasuryGuardianWidget.vue:15 «il semaforo (lo stato e l'avviso) no» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>Lo scenario cambia la linea, la scritta in testa e «Fra 30 giorni» della tesoreria; il semaforo no: resta quello calcolato sui 30 giorni, così non diventa verde perché hai scelto lo scenario migliore.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/pages/gestionale/dashboard/components/SaldoPrevistoCard.vue:101 «data-testid="vedi-i-giorni"» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>«Vedi i giorni» apre la tabella dei giorni in cui succede qualcosa, nello scenario scelto; al passaggio del mouse sul grafico il riquadro dice il saldo del giorno e che cosa scade.</span></li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2"><Sparkles class="w-4 h-4" /> Le azioni consigliate</h3>
                        <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800">
                            <ul class="space-y-2">
                                <li class="flex gap-2"><!-- prova: resources/js/lib/gestionale/tesoreria/azioniConsigliate.ts:233 «if (!suggerisce) return 'Simula il saldo';» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>Sotto il grafico il pulsante delle azioni consigliate apre il cassetto «Tesoreria: che cosa puoi fare»; senza azioni il pulsante non c'è. Se spegni «Il programma suggerisce la prossima azione» nelle impostazioni del condominio, il pulsante dice «Simula il saldo» e il cassetto non ha le azioni.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/lib/gestionale/tesoreria/azioniConsigliate.ts:249 «export function situazione(» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>In testa la situazione in una frase: quando e di quanto il saldo con le rate in scadenza va sotto zero e perché, che cosa entra e quando, quanto c'è di rate già scadute.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/lib/gestionale/tesoreria/azioniConsigliate.ts:708 «linea('Simulazione'» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>Il grafico del cassetto ha tre linee: la simulazione piena, rossa sotto zero, e «Se pagano tutti» e «Senza le rate» tratteggiate, come limiti. Sul grafico sono scritte le fatture e le rate del giorno, e il recupero.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/lib/gestionale/tesoreria/azioniConsigliate.ts:205 «export function simulazione(» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>Con il cursore scegli quanto recuperi delle rate già scadute prima del primo giorno sotto zero, da niente a tutte: le tre cifre sotto (il punto più basso, i giorni sotto zero, fra 30 giorni) e il grafico lo seguono. Non si scrive niente.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/lib/gestionale/tesoreria/azioniConsigliate.ts:185 «return Math.max(0, -Math.min(0, ...conRate(sp)));» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>La tacca «quanto basta» è la cifra che, entrata il giorno prima del primo giorno sotto zero, tiene il saldo con le rate in scadenza a zero o sopra per tutti i 30 giorni: nell'esempio € 2.368,77. Un clic sulla scritta porta lì il cursore. Se è più delle rate scadute la tacca sta in fondo: il recupero da solo non basta.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Services/Treasury/TreasuryGuardianService.php:243 «$daCoprire = min($basta, $cifra);» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span><strong>Recupera almeno</strong> la cifra che basta delle rate scadute, entro il giorno prima: c'è quando il saldo con le rate in scadenza va sotto zero e ci sono rate scadute.</span></li>
                            </ul>
                            <ul class="my-1.5 list-disc space-y-1 pl-12">
                                <li>Le persone sono quelle con le rate scadute più alte, prese finché la somma copre la cifra, in una tabella sotto la frase: chi, le unità, le rate scadute e l'ultima lettera.</li>
                                <li>Al telefono una card per persona.</li>
                                <li>«Manda un sollecito» apre la lettera su di loro.</li>
                            </ul>
                            <ul class="space-y-2">
                                <li class="flex gap-2"><!-- prova: resources/js/lib/gestionale/tesoreria/azioniConsigliate.ts:394 «function azioneDelleFatture(» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span><strong>Chiedi di pagare le fatture</strong> dopo un'entrata di rate: c'è quando il saldo torna sopra zero con le rate che scadono e ci resta fino alla fine. Le fatture sono quelle che scadono nei giorni sotto zero; pagate dopo quell'entrata, il saldo resta sopra zero ogni giorno. «Apri le fatture» porta alle fatture da pagare.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/lib/gestionale/tesoreria/azioniConsigliate.ts:642 «azioneDelleRitenute(sp, dati), azioneDeiBonifici(dati)» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>Le azioni sono in quest'ordine:</span></li>
                            </ul>
                            <ol class="my-1.5 list-decimal space-y-1 pl-12">
                                <li>Prima ciò che la legge impone (le ritenute).</li>
                                <li>Poi il denaro già arrivato o annunciato (i bonifici segnalati).</li>
                                <li>Le rate non ancora emesse.</li>
                                <li>Il recupero.</li>
                                <li>Le fatture.</li>
                                <li>Gli spostamenti fra i conti.</li>
                                <li>Le decisioni dell'assemblea (il fondo, il piano straordinario).</li>
                            </ol>
                            <p class="my-1.5 pl-6">Ognuna c'è solo quando la sua regola è vera, e il pulsante sotto il grafico le conta tutte.</p>
                            <ul class="space-y-2">
                                <li class="flex gap-2"><!-- prova: app/Services/Treasury/DatiDelleAzioni.php:182 «DelegaF24::delCondominio((int) $condominio->id)->aperte()» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span><strong>Paga per prime le ritenute</strong>: le ritenute d'acconto da versare con l'F24 nei 30 giorni, o già scadute, con la loro scadenza di legge.</span></li>
                            </ul>
                            <ul class="my-1.5 list-disc space-y-1 pl-12">
                                <li>Le deleghe da versare e le ritenute non ancora in una delega, come nella pagina «Ritenute e F24».</li>
                                <li>Non sono nel saldo previsto.</li>
                                <li>«Prepara l'F24» apre la delega della scadenza quando per quel giorno ce n'è una sola e nessuna ritenuta ne è ancora fuori; altrimenti porta a quella pagina, dove le deleghe si generano.</li>
                            </ul>
                            <ul class="space-y-2">
                                <li class="flex gap-2"><!-- prova: app/Services/Treasury/DatiDelleAzioni.php:68 «'bonifici' => $this->compiti((int) $condominio->id, 'verifica_pagamento', 'importo_dichiarato', conIRimandati: true),» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span><strong>Bonifici segnalati</strong> dal portale e ancora da verificare: quanti e quanto.</span></li>
                            </ul>
                            <ul class="my-1.5 list-disc space-y-1 pl-12">
                                <li>Se sono arrivati sul conto si registra l'incasso, e quelle rate non vanno sollecitate.</li>
                                <li>Conta anche i bonifici che hai rimandato con «Ricordamelo», e la frase dice quanti e a quando (per esempio: di cui 1 rimandato al 27/05; con più giorni, il primo): in «Da fare» restano nascosti fino al giorno scelto.</li>
                                <li>La richiesta di saldare una rata con tutto il credito non è un bonifico, e qui non conta.</li>
                                <li>«Verifica i bonifici» apre «Da fare» di questo condominio sui bonifici segnalati: lì ci sono anche le richieste di pagare con il credito, che qui non contano.</li>
                            </ul>
                            <ul class="space-y-2">
                                <li class="flex gap-2"><!-- prova: app/Services/Treasury/DatiDelleAzioni.php:270 «->whereNotExists(Rata::aGiornale('r.id'))» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span><strong>Rate non ancora emesse</strong> dei piani approvati che scadono nei 30 giorni, o già scadute, un'azione per piano: la rata, la cifra e la scadenza. La cifra è, per ogni persona, la sua parte da pagare, mai sotto zero. Il saldo previsto conta solo le rate emesse: questa cifra è in più, e la frase lo dice. «Emetti la rata» apre la finestra «Emetti le rate».</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/lib/gestionale/tesoreria/emissioneRapida.ts:56 «export function spuntateDiSerie(» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span><strong>La finestra «Emetti le rate»</strong>: il piano dell'azione in un menu, da dove si scelgono anche gli altri piani con rate da emettere.</span></li>
                            </ul>
                            <ul class="my-1.5 list-disc space-y-1 pl-12">
                                <li>Le rate non ancora emesse del piano, spuntate quelle già scadute e quelle dei prossimi 30 giorni che hanno una cifra da chiedere (una rata già versata da tutti resta nell'elenco, e si spunta a mano).</li>
                                <li>La data di emissione (oggi).</li>
                                <li>La descrizione facoltativa.</li>
                                <li>«Rendi visibili ai condòmini», acceso come nella pagina del piano.</li>
                                <li>Sotto, quante rate, quanti condòmini e la cifra. Per esempio: 3 rate, 4 condòmini, € 3.588,94.</li>
                            </ul>
                            <p class="my-1.5 pl-6">L'emissione è quella della pagina del piano, con gli stessi controlli: se il piano non si può emettere, il motivo si legge nella finestra e nessuna rata va a giornale.</p>
                            <p class="my-1.5 pl-6">Dopo l'emissione si aggiornano la tesoreria, «Da fare» e i sei mesi, senza ricaricare la pagina; l'esito si legge in testa alle azioni e l'azione sparisce se il piano non ha più rate da emettere.</p>
                            <p class="my-1.5 pl-6">«Apri il piano» porta alla pagina del piano.</p>
                            <ul class="space-y-2">
                                <li class="flex gap-2"><!-- prova: resources/js/lib/gestionale/tesoreria/azioniConsigliate.ts:528 «function azioneDelGiroconto(» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span><strong>Sposta</strong> denaro fra i conti: quando oggi una banca o i contanti sono sotto zero e un altro conto ha denaro, la cifra che lo riporta a zero, o tutto quello che l'altro può dare, e allora la frase dice quanto resta sotto zero.</span></li>
                            </ul>
                            <ul class="my-1.5 list-disc space-y-1 pl-12">
                                <li>La banca è sotto zero quando lo dice la banca, con i fondi del suo conto dentro, come nella scheda «Cassa»: un fondo vincolato più grande della parte libera non si ripara con un giroconto.</li>
                                <li>Un conto dà a un altro solo la sua parte libera, mai il denaro dei fondi.</li>
                                <li>«Fai un giroconto» apre il giroconto con i due conti e la cifra già scelti: si registra solo con «Registra giroconto», dopo la causale.</li>
                            </ul>
                            <ul class="space-y-2">
                                <li class="flex gap-2"><!-- prova: resources/js/lib/gestionale/tesoreria/azioniConsigliate.ts:550 «export const FONDI_DA_SBLOCCARE» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span><strong>Un fondo vincolato</strong> (ai lavori, o senza un tipo) che coprirebbe il punto più basso del saldo senza le rate: l'assemblea può deliberarne lo sblocco, e la scelta resta sua. Mai il TFR, e non il fondo morosità. «Registra lo sblocco» apre la pagina del fondo, dove lo sblocco si registra con la motivazione.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/lib/gestionale/tesoreria/azioniConsigliate.ts:609 «function azioneDelloStraordinario(» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span><strong>Manca anche con tutte le rate</strong>: se il saldo va sotto zero anche se pagano tutti, quanto manca al punto più basso.</span></li>
                            </ul>
                            <ul class="my-1.5 list-disc space-y-1 pl-12">
                                <li>Contano anche le rate non ancora emesse, al loro giorno: se coprono il buco basta emetterle, e il piano straordinario non c'è; se ne coprono una parte, il titolo lo dice («comprese quelle da emettere»).</li>
                                <li>«Prepara un piano straordinario» apre la creazione di un piano rate straordinario, che l'assemblea delibera; un debito ereditato da ripianare, se c'è, lo ricorda la frase.</li>
                            </ul>
                            <ul class="space-y-2">
                                <li class="flex gap-2"><!-- prova: resources/js/lib/gestionale/tesoreria/azioniConsigliate.ts:167 «export const RIGA_DELLE_SCADENZE» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>Spostare le scadenze delle rate non è fra le azioni: le approva l'assemblea con il piano rate.</span></li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2"><Scale class="w-4 h-4" /> Copertura bilancio</h3>
                        <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800">
                            <ul class="space-y-2">
                                <li class="flex gap-2"><!-- prova: resources/js/pages/gestionale/dashboard/Dashboard.vue:346 «Fabbisogno reale condominiale (preventivo + sfori autorizzati)» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>Confronta il fabbisogno del condominio (il preventivo e gli sfori autorizzati, al netto delle entrate, senza le spese di una persona sola) con le coperture: le rate emesse e i fondi o il conguaglio deliberati.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/pages/gestionale/dashboard/Dashboard.vue:483 «<span v-if="statoCopertura === 'misaligned'">Disallineato</span>» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>Lo stato accanto al titolo: «Allineato», «Fabbisogno scoperto», «Disallineato» (un piano rate non corrisponde più a quello che chiede), «Scoperto documentato», «Eccedenza», «Integrato».</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/pages/gestionale/dashboard/Dashboard.vue:694 «Analizza voci <ArrowRight» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>In fondo, con le voci scoperte, «Analizza voci» apre le fatture in sospeso e le «Voci non coperte»; altrimenti il pulsante porta ai piani rate.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/pages/gestionale/dashboard/Dashboard.vue:1028 «{{ orfano.in_parte ? 'In parte senza piano rate' : 'Senza piano rate' }}» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>Fra le «Voci non coperte», «Senza piano rate» è una voce del preventivo che nessun piano rate chiede; con «In parte senza piano rate» la cifra è quella che manca. «Sforo aperto» è una spesa registrata oltre il preventivo.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/pages/gestionale/dashboard/Dashboard.vue:1084 «{{ senzaPianoRate(orfano) ? 'Crea il piano rate' : 'Gestisci sforo' }}» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>Per la voce senza un piano rate, «Crea il piano rate» apre la creazione con la voce già scelta; per lo sforo c'è «Gestisci sforo».</span></li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2"><Inbox class="w-4 h-4" /> Da fare</h3>
                        <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800">
                            <ul class="space-y-2">
                                <li class="flex gap-2"><!-- prova: app/Http/Controllers/Gestionale/Dashboard/DashboardController.php:410 «$elenco = new \App\Services\Gestionale\Inbox\ElencoDellInbox» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>I compiti aperti di questo condominio, gli stessi di «Da fare» dello studio: le rate da emettere e da incassare, le fatture da pagare, i bonifici segnalati dal portale, le segnalazioni, le scadenze. Sopra, i compiti dei sei mesi e del rendiconto.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Services/Gestionale/Inbox/FasceDeiCompiti.php:100 «public const GRUPPI = ['da_decidere', 'scaduti', 'segnalazioni', 'bonifici', 'da_moderare', 'avanti'];» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>L'ordine: prima le email ferme da decidere, poi gli scaduti, le segnalazioni aperte, i bonifici da verificare, ciò che è da moderare, gli altri; dentro ogni gruppo i più vecchi prima.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/lib/inbox/inboxDelCondominio.ts:41 «{ chiave: 'scaduti', etichetta: 'Scadute' }» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>Nella testata, accanto al titolo, le schede «Tutte», «Scadute» e «In arrivo» con il loro numero, come in «Da fare» dello studio: il numero delle scadute è rosso quando ce n'è, grigio a zero. Al telefono le schede vanno sotto il titolo. Le email ferme, le segnalazioni e i bonifici segnalati, che non scadono, sono in «Tutte».</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/pages/gestionale/dashboard/Dashboard.vue:208 «onStart: () => { schedaInArrivo.value = scheda; },» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>Un clic su una scheda cambia solo l'elenco della card: la pagina resta dov'è, e accanto al titolo gira un segno finché l'elenco non arriva.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/lib/inbox/inboxDelCondominio.ts:20 «return `aperta il ${data}» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>Un compito di oggi non è scaduto. Le email ferme, le segnalazioni, i bonifici segnalati e ciò che aspetta una moderazione non hanno una scadenza e non scadono: la riga dice «aperta il», «segnalato il» o «dal» con i giorni, in grigio; la priorità di una segnalazione è il cartellino «urgente» o «alta».</span></li>
                                <li class="flex gap-2"><!-- prova: app/Services/Gestionale/Inbox/TipiDeiCompiti.php:31 «public const FATTO = 'Segna come fatto';» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>Ogni compito ha il pulsante della sua prossima azione, come in «Da fare» dello studio: «Emetti la rata», «Registra gli incassi», «Paga la fattura», «Registra l'incasso», «Apri la segnalazione» e gli altri. Per ciò che si fa fuori dal programma (una scadenza, una convocazione) c'è «Segna come fatto», che apre la risposta «Fatto».</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/lib/inbox/risposteDelCompito.ts:66 «? [{ tipo: 'ricordamelo', etichetta: 'Ricordamelo il…' }]» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>Il menu «⋯» ha «Fatto, con una nota», «Non serve, con il motivo» (sul bonifico segnalato «Non serve» rifiuta la segnalazione) e «Ricordamelo il…». La segnalazione ha solo «Ricordamelo il…», perché il suo compito si chiude con la segnalazione. Serve il permesso «Modifica scadenza in agenda».</span></li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2"><LayoutGrid class="w-4 h-4" /> Gli altri riquadri</h3>
                        <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800">
                            <ul class="space-y-2">
                                <li class="flex gap-2"><!-- prova: resources/js/pages/gestionale/dashboard/components/CreditiDaCompensareWidget.vue:49 «Chi ha un credito:» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>«Crediti da compensare», sotto il saldo previsto: chi ha un credito, con la rata che copre. «Compensa» apre «Nuovo incasso» già puntato sulla rata, «Rimborsa» l'estratto conto della persona. Fino a 8 persone tutte; oltre, le prime 5, e «Mostra tutte» apre l'elenco intero in una finestra.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/pages/gestionale/dashboard/components/RigaCreditoDaCompensare.vue:67 «data-testid="senza-quote"» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>In «Crediti da compensare» c'è anche chi ha versato un acconto senza avere ancora una rata: ha il segno «Acconto» accanto alla cifra, e il nome porta al suo estratto conto. Se la persona non ha quote nella gestione dell'acconto, sotto il nome c'è la frase «Senza quote nella gestione Facciata 2025: spostalo o rimborsalo.»</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/pages/gestionale/dashboard/components/RigaCreditoDaCompensare.vue:70 «data-testid="sposta-acconto"» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>Per quell'acconto i pulsanti sono due, «Sposta…» e «Rimborsa…», e aprono una finestra senza lasciare la dashboard.</span></li>
                            </ul>
                            <ul class="my-1.5 list-disc space-y-1 pl-12">
                                <li>«Sposta…» porta l'acconto in un'altra gestione aperta, dove la persona ha quote. Se lì ha rate emesse da pagare, l'acconto le paga dalla più vecchia, non oltre quanto resta da pagare: il resto rimane dov'era.</li>
                                <li>Se la persona non ha rate in quella gestione, l'acconto resta un acconto lì, e la prima emissione propone di scalarlo. Se ha rate non ancora emesse, prima si emettono.</li>
                                <li>La parte versata per le rate dell'anno dopo non si sposta: si può solo rimborsare.</li>
                                <li>«Rimborsa…» registra il denaro che esce da una cassa del condominio verso la persona, fino al saldo dell'acconto. Il bonifico si fa dalla banca.</li>
                            </ul>
                            <ul class="space-y-2">
                                <li class="flex gap-2"><!-- prova: resources/js/pages/gestionale/dashboard/components/ControlliPostImportWidget.vue:50 «Da controllare dopo l'importazione</h3>» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>«Da controllare dopo l'importazione», in cima quando il condominio arriva da un'importazione: le voci da controllare e, quando sono tutte chiuse, la ricevuta dell'importazione.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/components/assemblee/PerLaProssimaAssemblea.vue:116 «data-testid="menu-punto"» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>«Per la prossima assemblea»: i punti che aspettano un'assemblea, scritti da te o proposti dal programma.</span></li>
                            </ul>
                            <ul class="my-1.5 list-disc space-y-1 pl-12">
                                <li>Il menu «⋯» di ogni punto apre la scheda da cui nasce (la fattura, il piano, il rendiconto…).</li>
                                <li>Su un punto scritto da te il menu offre anche «Modifica» e «Non serve più», con il motivo: così lo sistemi anche quando non hai scelto «Ricordamelo», e il punto non è un compito di «Da fare».</li>
                            </ul>
                            <ul class="space-y-2">
                                <li class="flex gap-2"><!-- prova: resources/js/components/assemblee/PerLaProssimaAssemblea.vue:143 «data-testid="aggiungi-un-punto"» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>Sotto i punti, «Aggiungi un punto» ne scrive uno nuovo, accanto a «Prepara l'assemblea». La card non rifà i conti della nota sintetica: quando la nota può aggiungere altri punti lo dice, e li vedi in «Prepara l'assemblea».</span></li>
                            </ul>
                        </div>
                    </section>
                </div>
            </div>
        </SheetContent>
    </Sheet>
</template>
