<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La guida in-app del dettaglio piano rate — la pagina che un amministratore apre più spesso di
 * qualunque altra, e che fino alla beta.73 non aveva **nessuna** spiegazione oltre le tre card
 * riassuntive in testa (Verifica dati / Approvazione / Stato incassi).
 *
 * ⚠️ **Ogni comportamento descritto qui è stato letto nel codice**, non ricordato:
 * `PianiRateShow.vue`, i controller in `app/Http/Controllers/Gestionale/PianiRate/` e
 * `CalcoloQuoteService`/`RataQuote` per la parte sul credito. Dove il componente aveva già scritto
 * la spiegazione in un `HoverCard` (lo switch, i pulsanti, l'emissione), questa guida la riprende
 * — è la fonte più affidabile perché l'ha scritta chi ha costruito la funzione.
 *
 * Il colore del credito (blu) qui dentro copre **due casi**, ed è il punto toccato dalla Coda 69:
 * il saldo iniziale a importo negativo e lo strapagamento — chi ha versato più della sua quota.
 * Prima della beta.73 la pagina riconosceva solo il primo caso.
 */
import { Sheet, SheetContent, SheetHeader, SheetTitle, SheetDescription } from '@/components/ui/sheet';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Accordion, AccordionContent, AccordionItem, AccordionTrigger } from '@/components/ui/accordion';
import {
  AlertTriangle, Wallet, Gavel, RotateCw, ArrowRightLeft, Printer, Coins,
  CheckCircle2, PieChart, Clock, Ban, ReceiptText, Trash2, Info, Lock,
} from 'lucide-vue-next';

defineProps<{ open: boolean }>();
defineEmits(['update:open']);
</script>

<template>
    <Sheet :open="open" @update:open="$emit('update:open', $event)">
        <SheetContent class="w-full overflow-y-auto p-0 sm:w-[640px] sm:max-w-2xl">
            <div class="px-6 py-8">
                <SheetHeader class="mb-8">
                    <div class="mb-2 flex items-center gap-3">
                        <div class="rounded-lg bg-indigo-100 p-2 text-indigo-700 dark:bg-indigo-900 dark:text-indigo-300">
                            <Wallet class="h-6 w-6" />
                        </div>
                        <SheetTitle class="text-2xl font-extrabold tracking-tight">Guida: dettaglio piano rate</SheetTitle>
                    </div>
                    <SheetDescription class="text-base text-slate-600 dark:text-slate-400">
                        Cosa fa ogni pulsante, cosa significa ogni colore, e cosa succede davvero
                        quando emetti, ricalcoli o rimuovi qualcosa.
                    </SheetDescription>
                </SheetHeader>

                <Tabs default-value="stato" class="w-full">
                    <TabsList class="mb-6 grid w-full grid-cols-4">
                        <TabsTrigger value="stato">Stato e voci</TabsTrigger>
                        <TabsTrigger value="emissione">Emissione</TabsTrigger>
                        <TabsTrigger value="crediti">Colori e crediti</TabsTrigger>
                        <TabsTrigger value="stampe">Stampe e altro</TabsTrigger>
                    </TabsList>

                    <!-- ══════════════════════ STATO E VOCI ══════════════════════ -->
                    <TabsContent value="stato" class="space-y-6 text-sm text-slate-700 dark:text-slate-300">
                        <section>
                            <h3 class="mb-2 flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100">
                                <Gavel class="h-4 w-4 text-emerald-600" /> Bozza e Approvato
                            </h3>
                            <p>
                                L'interruttore in alto ha due stati, e la differenza non è estetica:
                            </p>
                            <div class="mt-2 overflow-hidden rounded-xl border border-slate-200 dark:border-slate-800">
                                <div class="grid gap-1 border-b border-slate-100 p-3 sm:grid-cols-4 sm:gap-3 dark:border-slate-800">
                                    <p class="font-bold text-slate-900 dark:text-slate-100">Bozza</p>
                                    <div class="space-y-1 sm:col-span-3">
                                        <p><strong>Nessuna rata è ancora a giornale</strong> e di solito il piano si corregge: capitoli, ricalcolo, voci da aggiungere o togliere.</p>
                                        <p>Se però su una sua quota c'è un movimento (un incasso, un credito usato o rimborsato) o se il conguaglio di un passaggio
                                        lo ha preso, non si ricalcola, non si elimina e non si toglie una voce: il motivo e come riaprirlo sono sul pulsante <strong>Ricalcola</strong>.</p>
                                    </div>
                                </div>
                                <div class="grid gap-1 border-b border-slate-100 p-3 sm:grid-cols-4 sm:gap-3 dark:border-slate-800">
                                    <p class="font-bold text-slate-900 dark:text-slate-100">Approvato</p>
                                    <p class="sm:col-span-3">Passa da qui solo dopo aver registrato i dati della delibera assembleare (data, numero di verbale opzionale, note).
                                    Il piano si "congela" e diventa possibile emettere le rate in contabilità.</p>
                                </div>
                                <div class="grid gap-1 p-3 sm:grid-cols-4 sm:gap-3">
                                    <p class="font-bold text-slate-900 dark:text-slate-100">Respinto, rinviato</p>
                                    <p class="sm:col-span-3">Se un'assemblea ha respinto, rinviato, revocato o annullato una delibera che riguarda il piano, la scheda lo dice in testa
                                    con la frase della delibera e il collegamento all'assemblea. Sono frasi: nessun conto cambia da solo.</p>
                                </div>
                            </div>
                            <p class="mt-2 text-xs text-slate-500">
                                Tornare in Bozza dopo l'approvazione è possibile solo se <strong>nessuna
                                rata è stata ancora emessa</strong>. Se lo è, l'interruttore si blocca: prima
                                vanno annullate le emissioni con la freccia circolare che compare passando
                                sull'intestazione della colonna.
                            </p>
                            <p class="mt-2 text-xs text-slate-500">
                                Prima di tornare in Bozza una finestra chiede conferma e dice che cosa si perde: il numero del verbale e la nota
                                dell'approvazione, i compiti di emissione e le scadenze nell'agenda dei condòmini. La data della delibera resta.
                            </p>
                        </section>

                        <div class="flex items-start gap-3 rounded-lg bg-amber-50 p-4 dark:bg-amber-900/20">
                            <AlertTriangle class="mt-0.5 h-5 w-5 shrink-0 text-amber-600" />
                            <div class="space-y-2 text-xs text-amber-900 dark:text-amber-200">
                                <p><strong>«Copertura spese»</strong> confronta quanto il piano chiede — le sue voci, meno il
                                già versato che toglie — con quanto c'è nelle rate. Ci sono tre casi:</p>
                                <ul class="ml-4 list-disc space-y-1">
                                    <li><strong>nessun badge</strong>: le due cifre coincidono;</li>
                                    <li><strong>«Quota aperta»</strong>, in ambra, con la cifra (le entrate con il segno meno) e dove
                                    sta: l'unità, se è una sola, o quante sono le unità; la voce, o quante sono le voci, quando la quota
                                    non è di un'unità.</li>
                                    <li><strong>«Disallineato: ricalcola!»</strong>, in rosso: la differenza è un'altra, per esempio un
                                    già versato registrato dopo la generazione o una voce che ha cambiato tipo.</li>
                                </ul>
                                <p class="font-bold">Con «Quota aperta»</p>
                                <ul class="ml-4 list-disc space-y-1">
                                    <li>La differenza sono le quote non assegnate che hai accettato con «Procedi comunque» (un'unità
                                    senza titolare, una voce senza tabella, una tabella senza millesimi), e il piano non è cambiato da
                                    allora.</li>
                                    <li><strong>Ricalcola</strong> da solo non le assegna a nessuno: prima va sistemata la causa, che il
                                    riquadro in cima alla pagina dice causa per causa, con le unità e le voci.</li>
                                </ul>
                                <p class="font-bold">Con «Disallineato»</p>
                                <ul class="ml-4 list-disc space-y-1">
                                    <li><strong>Ricalcola</strong> rifà le rate con i dati di adesso.</li>
                                    <li>Se il piano non si ricalcola più (rate emesse, incassi, il conguaglio di un passaggio) il badge
                                    dice solo «Disallineato», e il pulsante dice perché e come riaprirlo.</li>
                                </ul>
                                <p class="font-bold">Da sapere sul confronto</p>
                                <ul class="ml-4 list-disc space-y-1">
                                    <li>Un piano con quote non assegnate accettate prima di questo aggiornamento resta «Disallineato»: la
                                    cifra non era registrata. Al primo <strong>Ricalcola</strong>, se qualcosa resta senza destinatario, il
                                    programma chiede di nuovo la presa d'atto e la registra.</li>
                                    <li>Il confronto è fra i totali: un cambio di millesimi o di titolari a totale uguale non accende il
                                    badge, e di solito nemmeno il preventivo della voce cambiato dopo, perché il piano chiede l'importo che
                                    ha scritto quando è stato creato.</li>
                                    <li>Fa eccezione una voce con del già versato: la parte del già versato che il piano toglie dipende dal
                                    preventivo della voce, e un preventivo cambiato dopo può accendere «Disallineato»;
                                    <strong>Ricalcola</strong> rifà le rate.</li>
                                    <li>Le voci di entrata si contano con il segno meno, come fa il calcolo delle quote.</li>
                                </ul>
                            </div>
                        </div>

                        <section>
                            <h3 class="mb-2 flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100">
                                <RotateCw class="h-4 w-4 text-slate-500" /> Ricalcola / Sincronizza
                            </h3>
                            <p>
                                Rigenera le quote di ogni condòmino in base ai millesimi e ai preventivi
                                <strong>attuali</strong>. Il pulsante cambia nome in <strong>Sincronizza e ricalcola</strong>
                                quando esistono voci di spesa "orfane" (scoperte da un'altra pagina) che questo
                                piano può includere: in quel caso ti viene chiesto quali aggiungere.
                            </p>
                            <p class="mt-2">
                                In un <strong>piano straordinario</strong> resta <strong>Ricalcola</strong>: quel piano chiede le fatture
                                collegate, e una voce scoperta si mette a rate con un piano «Dalle voci del preventivo». Se una versione
                                precedente ne aveva aggiunta una, il ricalcolo la toglie e lo dice.
                            </p>

                            <h4 class="mb-1 mt-4 font-semibold text-slate-900 dark:text-slate-100">Quando è bloccato</h4>
                            <p>È <strong>bloccato</strong> in questi casi:</p>
                            <ul class="ml-5 mt-1 list-disc space-y-1">
                                <li>se qualche rata è già a giornale;</li>
                                <li>se su una sua quota c'è un incasso, un credito usato o un rimborso, anche su una rata in bozza;</li>
                                <li>se un <strong>passaggio di titolarità</strong> ha preso il piano nel suo conguaglio o lo tiene fermo
                                (una successione o una fine locazione con il conguaglio non scritto), perché ricalcolarlo rifarebbe per
                                giorni ciò che il conguaglio ha già regolato, o la posizione che il passaggio ha lasciato com'era;</li>
                                <li>se la <strong>chiusura dell'esercizio</strong> ha portato una sua quota nel nuovo esercizio: si riapre con «Annulla l'approvazione» o «Rifai le scelte», finché l'esercizio non è bloccato;</li>
                                <li>se il piano è nel conguaglio di un'<strong>opera</strong> già portato nel nuovo esercizio: le sue quote non cambiano più, ma il piano si emette e si incassa.</li>
                            </ul>
                            <p class="mt-3">Il messaggio dice quale, e la strada. Per un passaggio:</p>
                            <ol class="mt-2 space-y-2">
                                <li v-for="(passo, n) in [
                                        'togliere prima le quote a giornale e i movimenti, se ce ne sono;',
                                        'poi annullarlo dallo storico della sua unità;',
                                        'registrarlo di nuovo;',
                                        'ricalcolare.',
                                    ]" :key="n" class="flex gap-3">
                                    <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-md bg-emerald-100 text-xs font-bold text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300">{{ n + 1 }}</span>
                                    <span class="pt-0.5">{{ passo }}</span>
                                </li>
                            </ol>
                            <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">Con un passaggio registrato da una versione più vecchia l'ordine è un altro, e lo dice il messaggio.</p>

                            <h4 class="mb-2 mt-4 font-semibold text-slate-900 dark:text-slate-100">Al contrario: quando va ricalcolato</h4>
                            <div class="overflow-hidden rounded-xl border border-slate-200 dark:border-slate-800">
                                <div class="grid gap-1 border-b border-slate-100 p-3 sm:grid-cols-5 sm:gap-3 dark:border-slate-800">
                                    <p class="font-medium text-slate-900 sm:col-span-2 dark:text-slate-100">Dopo una vendita o un usufrutto registrati quando il piano si ricalcolava ancora</p>
                                    <p class="sm:col-span-3">Emissioni, incassi e rimborsi si rifiutano finché non lo ricalcoli.</p>
                                </div>
                                <div class="grid gap-1 border-b border-slate-100 p-3 sm:grid-cols-5 sm:gap-3 dark:border-slate-800">
                                    <p class="font-medium text-slate-900 sm:col-span-2 dark:text-slate-100">Dopo un cambio d'inquilino</p>
                                    <p class="sm:col-span-3">Non si rifiutano, e un piano emesso senza ricalcolo lascia le quote all'inquilino di prima.</p>
                                </div>
                                <div class="grid gap-1 p-3 sm:grid-cols-5 sm:gap-3">
                                    <p class="font-medium text-slate-900 sm:col-span-2 dark:text-slate-100">Se il passaggio è stato annullato dopo il ricalcolo del piano</p>
                                    <p class="sm:col-span-3">Lo stesso vale: le quote hanno ancora la titolarità di un passaggio che non c'è più, e il messaggio dice quale
                                    passaggio e di chi andrebbero a giornale le quote.</p>
                                </div>
                            </div>

                            <h4 class="mb-2 mt-4 font-semibold text-slate-900 dark:text-slate-100">Casi particolari</h4>
                            <Accordion type="multiple" :unmount-on-hide="false" class="rounded-lg border border-slate-200 px-3 dark:border-slate-700">
                                <AccordionItem value="piu-esercizi" class="border-slate-200 last:border-b-0 dark:border-slate-700">
                                    <AccordionTrigger class="py-3 text-left text-[13px] font-semibold text-slate-800 dark:text-slate-200">La gestione usata in più esercizi</AccordionTrigger>
                                    <AccordionContent class="space-y-3 text-[13px] text-slate-700 dark:text-slate-300">
                                        <p>
                                            Sulla gestione usata in più esercizi il pulsante non è bloccato, ma si rifiuta per due forme di piano che vengono di
                                            solito dalle versioni più vecchie:
                                        </p>
                                        <ul class="ml-5 list-disc space-y-1">
                                            <li>il piano <strong>senza il suo esercizio salvato</strong> (anche dal cestino delle voci);</li>
                                            <li>il piano <strong>ordinario senza voci associate</strong> quando la gestione ha, in un altro esercizio, un piano che
                                            prende le voci del preventivo: uno straordinario o il piano degli addebiti non contano, perché non prendono voci.</li>
                                        </ul>
                                        <p>
                                            Il programma non sa a quale esercizio appartiene, o quali voci gli spettano, e ricalcolandolo potrebbe spostare il già
                                            versato da un esercizio all'altro o chiedere due volte le stesse voci.
                                        </p>
                                        <p>Il messaggio nomina il piano, la gestione e gli esercizi, e dice la strada:</p>
                                        <ol class="ml-5 list-decimal space-y-1">
                                            <li>eliminarlo dall'elenco dei piani rate (un piano approvato si riporta prima in bozza);</li>
                                            <li>crearlo di nuovo dalla pagina dei piani rate del suo esercizio, scegliendo le voci.</li>
                                        </ol>
                                        <p>
                                            È la strada anche quando un altro messaggio chiede di ricalcolare quel piano, per esempio prima di emetterlo dopo una
                                            vendita.
                                        </p>
                                    </AccordionContent>
                                </AccordionItem>
                                <AccordionItem value="un-esercizio" class="border-slate-200 last:border-b-0 dark:border-slate-700">
                                    <AccordionTrigger class="py-3 text-left text-[13px] font-semibold text-slate-800 dark:text-slate-200">La gestione con un esercizio solo</AccordionTrigger>
                                    <AccordionContent class="space-y-3 text-[13px] text-slate-700 dark:text-slate-300">
                                        <p>
                                            Sulla gestione con un esercizio solo il piano ordinario <strong>senza voci associate</strong> si ricalcola:
                                        </p>
                                        <ul class="ml-5 list-disc space-y-1">
                                            <li>il ricalcolo <strong>gli scrive le voci che chiede</strong>, senza importo e con gli stessi importi, e da lì gli altri piani le vedono;
                                                applica le regole di oggi, anche a chi va il pregresso dell'unità, e se lo dà a un'altra persona l'esito del ricalcolo lo dice;</li>
                                            <li>finché un piano così c'è nella gestione, in qualunque esercizio, un piano nuovo creato senza scegliere le voci si ferma: il messaggio
                                                dice di ricalcolarlo prima o, dove il suo ricalcolo si rifiuta (vedi sopra), di eliminarlo e crearlo di nuovo scegliendo le voci;</li>
                                            <li>finché un piano così si ricalcola, si ferma anche il piano nuovo con le voci scelte: il messaggio dice di ricalcolarlo prima, perché si
                                                scriva le voci con le sue cifre;</li>
                                            <li>non lo ferma un piano così di un altro esercizio con quote a giornale, un incasso o il conguaglio di un passaggio: non si ricalcola né
                                                si elimina, e il piano nuovo non prende le sue voci.</li>
                                        </ul>
                                    </AccordionContent>
                                </AccordionItem>
                            </Accordion>
                        </section>

                        <div class="flex items-start gap-3 rounded-lg bg-amber-50 p-4 dark:bg-amber-900/20">
                            <AlertTriangle class="mt-0.5 h-5 w-5 shrink-0 text-amber-600" />
                            <div class="space-y-2 text-xs text-amber-900 dark:text-amber-200">
                                <p><strong>Se «Ricalcola» trova qualcosa che non sa gestire da solo</strong>,
                                si ferma prima di scrivere niente e apre un pannello con l'elenco esatto dei
                                problemi. Sono di due tipi, e le conseguenze sono diverse se procedi comunque:</p>
                                <p>— <strong>importo non ripartibile</strong> (manca il soggetto o la tabella
                                millesimale su una voce): quell'importo <strong>non entra</strong> nel piano;</p>
                                <p>— <strong>unità senza millesimo</strong> in una tabella: quell'unità
                                <strong>sparisce</strong> dal piano e la sua quota viene ridistribuita sugli
                                altri condòmini.</p>
                                <p>Il pannello propone un link diretto a dove si corregge ciascun problema
                                (Anagrafiche o Millesimi). Per procedere comunque devi scrivere una nota di
                                almeno 10 caratteri su cosa hai deciso — resta registrata sul piano ed è quella
                                che vedi nel box «Questo piano rate contiene quote non assegnate» in cima alla
                                pagina.</p>
                            </div>
                        </div>

                        <section>
                            <h3 class="mb-2 flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100">
                                <ArrowRightLeft class="h-4 w-4 text-indigo-600" /> Sposta spesa
                            </h3>
                            <p>
                                Sposta quanto <strong>questo piano</strong> finanzia di un capitolo verso un
                                altro — non il preventivo della voce, che resta quello che era. Serve per
                                un'emergenza: il fabbro va pagato oggi, e sposti la copertura da una voce che
                                aveva margine (es. «Pulizie») a quella nuova («Cancello»), senza ricalcolare
                                tutto il piano o aspettare la prossima emissione.
                            </p>
                            <p class="mt-2">
                                Non puoi spostare più di quanto la voce sorgente ha <strong>davvero
                                disponibile</strong>: se ha già fatture registrate, il margine si riduce di
                                quell'importo, e il messaggio d'errore te lo dice in euro — non solo quanto
                                questo piano ha previsto per la voce, anche lo speso reale del libro giornale.
                            </p>
                            <h4 class="mb-1 mt-4 font-semibold text-slate-900 dark:text-slate-100">Quali voci si spostano</h4>
                            <ul class="ml-5 list-disc space-y-1.5">
                                <li>Si sposta fra voci dello stesso tipo: spese con spese, entrate con entrate, come il piano le conta (un capitolo di spesa che passa l'importo ai soli sottoconti di entrata conta come un'entrata).</li>
                                <li>Fra una spesa e un'entrata il totale del piano cambierebbe, e il programma lo rifiuta: il menu della destinazione offre solo le voci del tipo della sorgente.</li>
                                <li>Un capitolo che il piano divide fra spese ed entrate non si sposta e non riceve budget, e il menu non offre le voci che si sovrapporrebbero a un capitolo o a dei sottoconti già nel piano, perché di due righe sovrapposte il piano conta solo quella del capitolo.</li>
                                <li>Se nel piano un capitolo ha la sua riga insieme a quelle dei suoi sottoconti e il piano conta solo quella del capitolo, un riquadro in cima alla pagina lo dice e indica come uscirne.</li>
                                <li>Nei piani straordinari «Sposta spesa» non c'è: le voci del piano sono le fatture.</li>
                            </ul>
                            <h4 class="mb-1 mt-4 font-semibold text-slate-900 dark:text-slate-100">Le voci a € 0 e le voci negative</h4>
                            <ul class="ml-5 list-disc space-y-1.5">
                                <li>Una voce che nel preventivo vale € 0 e la cui spesa è già a rate con «Spese fuori preventivo» non riceve budget, e nemmeno il capitolo sopra di lei: il
                                menu della destinazione non li offre, perché con una cifra in questo piano la spesa si chiederebbe due volte. Per darle budget, togli prima la
                                fattura dal suo piano.</li>
                                <li>Una voce di spesa che il piano conta con un importo negativo, il suo o quello della copia, non cede e non riceve budget, e nemmeno il capitolo
                                del piano che la ripartisce: il piano la addebita in positivo, e lo spostamento cambierebbe il totale. È la voce che nomina l'avviso in cima alla
                                pagina.</li>
                                <li>Non riceve budget neanche una voce di spesa scritta con il meno che il piano non conta così, né un capitolo fuori dal piano che la
                                ripartirebbe: il piano la addebiterebbe in positivo.</li>
                                <li>I menu non offrono queste voci dove il programma le rifiuterebbe.</li>
                            </ul>
                            <ul class="ml-5 mt-2 list-disc space-y-1.5 text-xs">
                                <li><strong>Entrata scritta con il meno</strong> — vale la stessa regola: non cede e non riceve budget, né il capitolo del piano che la ripartisce. Correggi l'importo, senza il segno, poi sposta.</li>
                                <li><strong>Capitolo senza cifra</strong> — vale il suo importo più i sottoconti, come nelle rate. Non cede e non riceve budget finché non ha una cifra nel piano, salvo che ogni sottoconto abbia la sua riga. Il piano non ha un campo per scriverla: togli il capitolo con «Rimuovi voce e ricalcola» e rimettilo con «Sincronizza», che gli scrive la somma dei sottoconti.</li>
                                <li><strong>Lo storno</strong> — non rimette budget su una voce che nel frattempo è scritta con il meno: correggi prima la voce, poi annulla lo spostamento.</li>
                            </ul>
                        </section>

                        <div class="flex items-start gap-3 rounded-lg bg-amber-50 p-4 dark:bg-amber-900/20">
                            <AlertTriangle class="mt-0.5 h-5 w-5 shrink-0 text-amber-600" />
                            <div class="space-y-1 text-xs text-amber-900 dark:text-amber-200">
                                <p><strong>Il recupero non è automatico.</strong> La voce che ha ceduto fondi resta scoperta di quell'importo.</p>
                                <!-- Decisione 1159 (c) (1.13.0-beta.2): dopo l'apertura il residuo lo recupera il conguaglio (al futuro, 1157). -->
                                <ul class="ml-4 list-disc space-y-1">
                                    <li>Finché l'esercizio è in corso, il residuo compare come voce da finanziare la prossima volta che ricalcoli questo piano o ne crei
                                    uno nuovo nello stesso esercizio, con l'etichetta <strong>«Da Sposta Spesa»</strong> che ricorda da dove viene.</li>
                                    <li>Prima del clic, «Apri il nuovo esercizio» dice per ogni voce la parte del preventivo che nessun piano chiede.</li>
                                    <li>Dopo l'apertura del nuovo esercizio il residuo non si mette più a rate: lo recupererà il conguaglio, quando si approverà il
                                    rendiconto, da chi era condòmino in quell'anno.</li>
                                    <li>Non entra nel preventivo del nuovo esercizio: lo pagherebbero i condòmini dell'anno dopo.</li>
                                </ul>
                            </div>
                        </div>

                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">La sezione «Copertura spese»</h3>
                            <p>Ogni voce inclusa nel piano porta un'etichetta che ne descrive lo stato:</p>
                            <ul class="ml-5 mt-2 list-disc space-y-1.5 text-xs">
                                <li><strong>Gruppo</strong> — è un capitolo che raggruppa più sottoconti.</li>
                                <li><strong>Integra</strong> — ha ricevuto fondi da un'altra voce con «Sposta
                                    spesa», e li ha ancora: uno storno completo spegne questa etichetta.</li>
                                <li><strong>Parziale</strong> — l'importo incluso è diverso dal preventivo della voce: una
                                    riga sotto la voce dice il preventivo, la parte che non è in questo piano (e quanta ne ha
                                    ceduta con «Sposta spesa», se ne ha ceduta) e la parte che c'è.</li>
                                <li><strong>Non assegnati</strong> — una riga sotto la voce dice la cifra delle quote non
                                    assegnate accettate su quella voce, e dove stanno: restano fuori dalle rate.</li>
                                <li><strong>Standard</strong> — nessuna delle precedenti: la voce entra per
                                    l'intero preventivo.</li> <li><strong>Entrata</strong> — si aggiunge alle altre su una voce che il piano conta con il segno meno, come un affitto o un canone: l'importo compare con il meno e si sottrae alle spese. Con delle entrate la riga sotto il titolo della sezione dice quanto resta da ripartire, con le spese e le entrate fra parentesi, al posto del totale preventivo.</li>
                            </ul>
                            <h4 class="mb-1 mt-4 font-semibold text-slate-900 dark:text-slate-100">Il cestino accanto a ogni voce</h4>
                            <p>
                                Il cestino accanto a ogni voce la rimuove dal piano — e <strong>ricalcola
                                immediatamente</strong> le rate di tutti i condòmini.
                            </p>
                            <ul class="ml-5 mt-2 list-disc space-y-1.5">
                                <li>È disabilitato se il piano è approvato o, anche in bozza, se il piano non si ricalcola più — un incasso, un
                                credito usato o rimborsato, il conguaglio di un passaggio (l'avviso sul pulsante
                                «Ricalcola» dice quale e come riaprirlo).</li>
                                <li>Se la voce ha un <strong>saldo netto</strong> diverso da zero verso altre voci di questo piano
                                (ha ceduto o ricevuto con «Sposta spesa» più di quanto le sia poi tornato
                                indietro), va prima riportata a zero con lo <strong>«Storna»</strong>.</li>
                                <li>L'icona dell'orologio accanto all'importo apre lo storico dei movimenti, e
                                ognuno ha il proprio pulsante per restituire esattamente quella cifra.</li>
                                <li>La voce rimossa torna disponibile fra le «orfane» e si può reintrodurre in seguito con
                                «Sincronizza».</li>
                            </ul>
                            <div class="mt-3 overflow-hidden rounded-xl border border-slate-200 dark:border-slate-800">
                                <div class="grid gap-1 border-b border-slate-100 p-3 sm:grid-cols-4 sm:gap-3 dark:border-slate-800">
                                    <p class="font-medium text-slate-900 dark:text-slate-100">Piano straordinario</p>
                                    <p class="sm:col-span-3">Nei piani straordinari il cestino non c'è: una fattura non si toglie da qui, si elimina il piano e lo si ricrea con le fatture giuste.</p>
                                </div>
                                <div class="grid gap-1 border-b border-slate-100 p-3 sm:grid-cols-4 sm:gap-3 dark:border-slate-800">
                                    <p class="font-medium text-slate-900 dark:text-slate-100">Piano senza esercizio</p>
                                    <p class="sm:col-span-3">Sul piano senza il suo esercizio salvato, che «Ricalcola» rifiuta sulla gestione usata in più
                                    esercizi (vedi sopra), il cestino non è disabilitato ma si rifiuta, con lo stesso fatto e la stessa strada.</p>
                                </div>
                                <div class="grid gap-1 p-3 sm:grid-cols-4 sm:gap-3">
                                    <p class="font-medium text-slate-900 dark:text-slate-100">L'ultima voce</p>
                                    <div class="space-y-1 sm:col-span-3">
                                        <p>L'ultima voce di un piano ordinario non si toglie: un piano senza voci, al ricalcolo, prende tutte le voci della gestione
                                        che nessun altro piano del suo esercizio ha già, quindi anche quella appena tolta se nessun altro piano l'ha.</p>
                                        <p>Se il piano deve chiedere un'altra voce, si aggiunge prima con «Sincronizza», se è libera, e poi si toglie questa; se non
                                        serve più, si elimina dall'elenco dei piani rate.</p>
                                        <p>Per la stessa ragione l'ultima voce di un piano, anche in bozza, non si elimina dal piano dei conti.</p>
                                    </div>
                                </div>
                            </div>
                            <h4 class="mb-1 mt-4 font-semibold text-slate-900 dark:text-slate-100">Una voce di spesa con un importo negativo</h4>
                            <ul class="ml-5 list-disc space-y-1.5">
                                <li>Le versioni precedenti permettevano una voce di spesa con un importo
                                <strong>negativo</strong>, e il calcolo delle quote la addebita in positivo.</li>
                                <li>«Ricalcola» si ferma dove il calcolo la addebiterebbe in positivo, la nomina e dice che cosa fare, e
                                un riquadro in cima alla pagina la segnala in ogni stato del piano.</li>
                            </ul>
                            <p class="mt-3 font-medium text-slate-900 dark:text-slate-100">Se il piano tiene una copia dell'importo della voce, correggere la voce non basta:</p>
                            <ul class="ml-5 mt-1 list-disc space-y-1.5">
                                <li>si toglie la voce con il cestino e si riaggiunge con «Sincronizza» (un sottoconto, o un capitolo che divide la copia fra i sottoconti, no: si elimina il
                                piano e si ricrea);</li>
                                <li>togliendola si perdono i suoi tratti di competenza, da annotare prima e da riscrivere ricreando il piano.</li>
                            </ul>
                            <p class="mt-2">Se le voci con la copia negativa sono più d'una, si elimina il piano e si ricrea.</p>
                            <p class="mt-2">«Ricalcola» si ferma anche per un capitolo che nel piano ha una copia a zero o negativa da dividere fra i sottoconti, se uno di questi ha un importo negativo, anche di entrata: corretto il sottoconto, «Ricalcola» passa, ma la copia del capitolo resta com'era, e per cambiarla si elimina il piano e si ricrea.</p>
                            <p class="mt-2">Un piano approvato va prima riportato in bozza, e questo azzera il numero del verbale e la nota
                                dell'approvazione. La finestra di conferma li scrive, così puoi copiarli prima, e restano nel registro delle modifiche.</p>
                        </section>

                        <p class="text-xs italic text-slate-400">
                            Se apri un piano molto vecchio può comparire da solo un avviso «Aggiornamento
                            necessario»: è stato generato con una versione precedente del motore e va
                            rigenerato per abilitare l'emissione. Non cambia nessun importo, aggiunge solo i
                            dettagli di calcolo che le versioni più recenti registrano per trasparenza.
                        </p>
                    </TabsContent>

                    <!-- ══════════════════════ EMISSIONE ══════════════════════ -->
                    <TabsContent value="emissione" class="space-y-6 text-sm text-slate-700 dark:text-slate-300">
                        <section>
                            <h3 class="mb-3 flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100">
                                <Wallet class="h-4 w-4 text-emerald-600" /> Selezionare ed emettere
                            </h3>
                            <ol class="space-y-2">
                                <li v-for="(passo, n) in [
                                        'Il piano dev\'essere «Approvato».',
                                        'Spunta le rate (le caselle in testa a ogni colonna) o usa «Seleziona tutte»: si scelgono solo quelle non ancora emesse.',
                                        'Premi «Emetti» e scegli la data di registrazione, la causale (facoltativa: senza, il programma usa una dicitura standard) e se mostrarle subito ai condòmini.',
                                    ]" :key="n" class="flex gap-3">
                                    <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-md bg-emerald-100 text-xs font-bold text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300">{{ n + 1 }}</span>
                                    <span class="pt-0.5">{{ passo }}</span>
                                </li>
                            </ol>
                            <!-- Coda 1106 (decisione 1411): la data dell'emissione ha due limiti, e l'errore li dice sotto la data. -->
                            <ul class="mt-3 ml-5 list-disc space-y-1" data-testid="guida-data-dell-emissione">
                                <li>La data di registrazione sta nell'esercizio in corso.</li>
                                <li>Una rata con i saldi portati dalla chiusura dell'anno prima si emette con una data dal giorno del riporto: prima di quel giorno quei saldi erano ancora nell'anno chiuso, e una data di prima li conterebbe in tutti e due gli anni. La data di oggi, quella che la finestra propone, va sempre bene.</li>
                            </ul>
                        </section>

                        <section>
                            <h3 class="mb-3 font-bold text-slate-900 dark:text-slate-100">Che cosa va a giornale</h3>
                            <div class="overflow-hidden rounded-xl border border-slate-200 dark:border-slate-800">
                                <div v-for="r in [
                                        { si: true, rata: 'Rata normale', come: 'Come sempre.' },
                                        { si: true, rata: 'Rata di soli crediti', come: 'Per ogni quota a credito: la spesa della rata in dare e il credito riportato che la paga in avere, a nome del condòmino.' },
                                        { si: true, rata: 'Quota a zero (spesa e credito uguali)', come: 'Con tutte e due le righe.' },
                                        { si: false, rata: 'Rata vuota, o con il credito già usato o rimborsato per intero', come: 'Non ha niente da portare.' },
                                        { si: false, rata: 'Solo quote a credito o a zero senza il dettaglio del calcolo', come: 'Piani di prima della 1.8.0: vedi sotto.' },
                                        { si: false, rata: 'Rata «emessa» senza scritture', come: 'L\'ha presa così un passaggio registrato con una versione di prima.' },
                                        { si: false, rata: 'Quota riportata dalla chiusura dell\'esercizio', come: 'Il suo importo è già nel conguaglio o nel saldo del nuovo esercizio. Una rata fatta solo di quote riportate non si emette e resta com\'è.' },
                                    ]" :key="r.rata" class="flex gap-3 border-b border-slate-100 p-3 last:border-b-0 dark:border-slate-800">
                                    <span class="mt-0.5 inline-flex h-5 w-9 shrink-0 items-center justify-center rounded-md text-xs font-bold"
                                          :class="r.si ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300' : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300'">{{ r.si ? 'Sì' : 'No' }}</span>
                                    <div><p class="font-medium text-slate-900 dark:text-slate-100">{{ r.rata }}</p><p class="text-xs text-slate-600 dark:text-slate-400">{{ r.come }}</p></div>
                                </div>
                            </div>
                            <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">Non vanno a giornale le rate e le quote dei casi con «No», e l'esito dell'emissione dice perché.</p>
                        </section>

                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">L'acconto, scalato all'emissione</h3>
                            <ul class="ml-5 list-disc space-y-1.5">
                                <li><strong>Che cosa mostra:</strong> se fra le persone delle rate scelte qualcuno ha un acconto, la finestra «Emetti» lo dice: «2 persone hanno un acconto, € 270,00 in tutto: lo scalo dalle loro rate?», con una riga per persona.</li>
                                <li><strong>Di serie è spuntato:</strong> chi ha versato in anticipo si aspetta di trovarlo scalato. Togli la casella di chi non deve.</li>
                                <li><strong>Se togli la spunta:</strong> la rata resta intera, e la finestra lo dice nella riga della persona. Rossi ha € 100,00 di acconto e la 3ª chiede € 250,00: tolta la spunta, la 3ª resta € 250,00. Se lo scadenziario «Solo quanto resta» che hai dato toglieva l'acconto da quella rata, quella cifra non vale più.</li>
                                <li><strong>L'acconto che resta:</strong> va alla prossima rata che chiede qualcosa alla persona, anche di un altro piano della gestione. Se non ce n'è, resta a suo credito: la finestra lo dice nella riga.</li>
                                <li><strong>Che cosa scrive:</strong> una compensazione con la data dell'emissione. Rossi ha € 120,00 di acconto e la rata chiede € 400,00: restano € 280,00 da pagare.</li>
                                <li><strong>Come si annulla:</strong> annullando l'emissione; lo scalo non la blocca, e l'acconto torna alla persona.</li>
                            </ul>
                        </section>

                        <div class="flex items-start gap-3 rounded-lg bg-amber-50 p-4 dark:bg-amber-900/20">
                            <AlertTriangle class="mt-0.5 h-5 w-5 shrink-0 text-amber-600" />
                            <p class="text-sm text-amber-900 dark:text-amber-200"><strong>Una rata emessa, anche di soli crediti, ferma il ricalcolo del piano</strong> (vedi «Ricalcola»). Per ricalcolare: storna gli incassi, le compensazioni o i rimborsi che la toccano, poi annulla l'emissione.</p>
                        </div>

                        <details class="rounded-xl border border-slate-200 p-4 dark:border-slate-800">
                            <summary class="cursor-pointer font-bold text-slate-900 dark:text-slate-100">Piani di prima della 1.8.0: quote senza il dettaglio del calcolo</summary>
                            <ul class="mt-3 list-disc space-y-1.5 pl-5">
                                <li>Una quota a credito, o a zero, senza il dettaglio resta fuori da sola: il programma non separa la spesa dal credito riportato. L'esito nomina la persona e la rata.</li>
                                <li><strong>A credito</strong>: il condòmino tiene il credito, da usare o rimborsare.</li>
                                <li><strong>A zero</strong>: la spesa della rata e il credito riportato che la paga si pareggiano e restano fuori tutti e due; non c'è niente da usare né da rimborsare, anche se l'estratto conto può mostrare a credito il saldo pregresso.</li>
                                <li>Se le altre quote della rata vanno a giornale, la card «Crediti da riallineare» degli incassi tiene la quota ferma fra le voci che restano come sono, anche dopo lo storno di un incasso o di un rimborso che ne ha usato il credito.</li>
                                <li>Una rata fatta solo di quote ferme resta in bozza, e così la mostra la pagina del piano; il perché lo dice l'esito dell'emissione.</li>
                            </ul>
                            <p class="mt-3 font-medium text-slate-900 dark:text-slate-100">Per portare la quota a giornale:</p>
                            <ol class="mt-1 list-decimal space-y-1 pl-5">
                                <li>controlla il saldo pregresso della persona (prima della 1.8.0 si sottraeva invece di sommare);</li>
                                <li>storna incassi, compensazioni e rimborsi;</li>
                                <li>annulla le emissioni;</li>
                                <li>ricalcola il piano.</li>
                            </ol>
                        </details>

                        <div class="flex items-start gap-3 rounded-lg bg-slate-50 p-4 dark:bg-slate-900/40">
                            <Info class="mt-0.5 h-5 w-5 shrink-0 text-indigo-500" />
                            <div class="space-y-1 text-xs text-slate-600 dark:text-slate-300">
                                <p><strong>Emissione «silenziosa».</strong></p>
                                <ul class="ml-4 list-disc space-y-1">
                                    <li>Disattiva «Rendi visibili ai condòmini» se prima devi caricare a mano dei pagamenti pregressi (es. un
                                    allineamento da un vecchio Excel).</li>
                                    <li>Le rate vengono generate in contabilità ma restano nascoste ai condòmini finché non premi
                                    <strong>«Pubblica nascoste»</strong>: non sono in nessuna pagina del portale, e nemmeno nell'estratto conto che
                                    si scarica da lì. Un pagamento che carichi intanto il condòmino lo vede, come versato su una rata non ancora
                                    emessa.</li>
                                    <li><strong>«Pubblica nascoste»</strong> compare in toolbar quando ce n'è almeno una in questo stato e le rende visibili a
                                    quel punto.</li>
                                    <li>Gli importi nel portale ci sono solo con «I condòmini vedono la loro posizione» acceso nelle impostazioni del
                                    condominio. Con l'interruttore spento, com'è di serie, i condòmini di una rata visibile vedono la scadenza senza la
                                    cifra: dopo l'emissione il messaggio te lo dice.</li>
                                </ul>
                            </div>
                        </div>

                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Annullare un'emissione</h3>
                            <p>
                                Passa il mouse sull'intestazione di una rata già emessa: compare una freccia
                                circolare. Annulla la scrittura contabile e riporta la rata in Bozza — ma
                                <strong>si blocca se su quella rata ci sono incassi</strong>, o un credito già usato in
                                compensazione (anche per pagare un'altra rata) o rimborsato: va prima stornato quel movimento.
                            </p>
                            <ul class="mt-2 ml-5 list-disc space-y-1">
                                <li>Senza un esercizio in corso l'emissione non si annulla, come non si emette.</li>
                                <li>Una rata con una quota riportata dalla chiusura dell'esercizio non si annulla: si annulla prima l'approvazione dell'esercizio.</li>
                                <li>Un acconto scalato all'emissione non blocca: annullata l'emissione, torna alla persona.</li>
                            </ul>
                            <div class="mt-3 overflow-hidden rounded-xl border border-slate-200 dark:border-slate-800">
                                <div class="grid gap-1 border-b border-slate-100 p-3 sm:grid-cols-5 sm:gap-3 dark:border-slate-800">
                                    <p class="font-medium text-slate-900 sm:col-span-2 dark:text-slate-100">Un <strong>passaggio di titolarità</strong>, registrato da una versione più vecchia, che ha preso il piano nel conguaglio dopo l'emissione</p>
                                    <p class="sm:col-span-3">Si blocca anche per quello: il messaggio dice quale passaggio annullare prima, dallo storico della sua unità; poi si annulla
                                    l'emissione, e solo dopo si registra di nuovo il passaggio.</p>
                                </div>
                                <div class="grid gap-1 p-3 sm:grid-cols-5 sm:gap-3">
                                    <p class="font-medium text-slate-900 sm:col-span-2 dark:text-slate-100">I passaggi registrati dalla 1.11 in poi</p>
                                    <p class="sm:col-span-3">L'annullamento non si blocca: il piano preso resta fermo comunque, e la rata riemessa ha le stesse quote.</p>
                                </div>
                            </div>
                        </section>

                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Il conguaglio di un passaggio</h3>
                            <ul class="ml-5 list-disc space-y-1.5">
                                <li>Le rate già emesse non si toccano quando un'unità cambia titolare: a sistemare i conti è una
                                <strong>coppia di saldi a somma zero per ogni persona che entra</strong> (alla fine di una locazione senza un nuovo
                                inquilino, per ogni persona che paga al posto dell'inquilino).</li>
                                <li>Di solito è credito a chi esce e debito a chi entra, per la parte di quota che spetta a chi entra in proporzione ai
                                giorni, o il contrario.</li>
                                <li>Le coppie stanno nei saldi della gestione con un lucchetto viola, e il prossimo piano le assorbe nella Rata 0 come
                                qualunque saldo.</li>
                                <li>Si annullano solo tutte insieme, dallo storico dell'unità, finché nessun piano le ha assorbite.</li>
                            </ul>
                        </section>

                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Le cinque card in alto</h3>
                            <ul class="ml-5 list-disc space-y-1.5 text-xs">
                                <li><strong>Totale Piano</strong> — la somma di tutte le rate, a valore
                                    teorico.</li>
                                <li><strong>Scaduto da incassare</strong> — le rate emesse con la scadenza passata, meno quanto già versato, anche il pregresso della rata 0 se è emessa. Non sottrae i crediti di altre rate.</li>
                                <li>Nello «Scaduto da incassare», dentro una rata il credito di una persona toglie solo dal suo debito, anche su un'altra sua unità; mai da quello di un'altra persona della stessa unità. La cifra è la stessa nella scheda per persona e in quella per unità.</li>
                                <li><strong>Incassato</strong> — il denaro davvero entrato in cassa, incluso
                                    quanto versato in eccedenza.</li>
                                <li><strong>Crediti (Anticipi)</strong> — vedi la scheda «Colori e crediti»:
                                    somma sia i saldi iniziali negativi sia gli strapagamenti.</li>
                                <li><strong>Saldo Netto</strong> — quanto resta dovuto (rosso) o quanto il
                                    condominio deve ai condòmini nel complesso (blu), al netto di tutto. Toglie anche ciò che la chiusura ha portato nel nuovo esercizio, e lo dice sotto: «€ 300,00 portati nel nuovo esercizio».</li>
                            </ul>
                        </section>
                    </TabsContent>

                    <!-- ══════════════════════ COLORI E CREDITI ══════════════════════ -->
                    <TabsContent value="crediti" class="space-y-6 text-sm text-slate-700 dark:text-slate-300">
                        <section>
                            <h3 class="mb-3 font-bold text-slate-900 dark:text-slate-100">Cosa significa il colore di ogni rata</h3>
                            <ul class="space-y-2.5">
                                <li class="flex items-start gap-2.5">
                                    <span class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded border border-gray-200 bg-white text-gray-400"><Clock class="h-3 w-3" /></span>
                                    <span><strong class="text-slate-800 dark:text-slate-100">In attesa</strong> — non ancora scaduta, nulla versato.</span>
                                </li>
                                <li class="flex items-start gap-2.5">
                                    <span class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded border border-red-300 bg-white text-red-600"><AlertTriangle class="h-3 w-3" /></span>
                                    <span><strong class="text-slate-800 dark:text-slate-100">Scaduta</strong> — la data è passata e non risulta pagata.</span>
                                </li>
                                <li class="flex items-start gap-2.5">
                                    <span class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded border border-amber-300 bg-amber-50 text-amber-700"><PieChart class="h-3 w-3" /></span>
                                    <span><strong class="text-slate-800 dark:text-slate-100">Parziale</strong> — è stato versato qualcosa, ma meno del dovuto.</span>
                                </li>
                                <li class="flex items-start gap-2.5">
                                    <span class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded border border-emerald-300 bg-emerald-50 text-emerald-700"><CheckCircle2 class="h-3 w-3" /></span>
                                    <span><strong class="text-slate-800 dark:text-slate-100">Saldata</strong> — pagata per l'esatto importo dovuto.</span>
                                </li>
                                <li class="flex items-start gap-2.5">
                                    <span class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded border border-blue-300 bg-blue-50 text-blue-700"><Coins class="h-3 w-3" /></span>
                                    <span><strong class="text-slate-800 dark:text-slate-100">Credito</strong> — vedi sotto: sono <strong>due casi diversi</strong> con lo stesso colore.</span>
                                </li>
                                <li class="flex items-start gap-2.5">
                                    <span class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded border border-gray-200 bg-gray-50 text-gray-400"><Ban class="h-3 w-3" /></span>
                                    <span><strong class="text-slate-800 dark:text-slate-100">Annullata</strong> — l'emissione è stata annullata, la rata non conta più.</span>
                                </li>
                                <li class="flex items-start gap-2.5">
                                    <span class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded border border-sky-200 bg-sky-50 text-sky-700"><ArrowRightLeft class="h-3 w-3" /></span>
                                    <span><strong class="text-slate-800 dark:text-slate-100">Riportata</strong> — la chiusura dell'esercizio l'ha portata nel nuovo: «riportata nel 2027», o «€ 100,00 pagati, € 200,00 riportati nel 2027». Nella riga della persona, «Riportato» al posto di «Ok».</span>
                                </li>
                            </ul>
                        </section>

                        <div class="flex items-start gap-3 rounded-lg bg-blue-50 p-4 dark:bg-blue-900/20">
                            <Coins class="mt-0.5 h-5 w-5 shrink-0 text-blue-600" />
                            <div class="space-y-2 text-xs text-blue-900 dark:text-blue-200">
                                <p><strong>Il credito ha due origini, non una.</strong></p>
                                <p><strong>1. Saldo iniziale o anticipo</strong> — una quota registrata a
                                importo negativo fin dall'origine: un pregresso a favore del condòmino.</p>
                                <p><strong>2. Strapagamento</strong> — un condòmino che ha versato <strong>più
                                della sua quota</strong>: la rata risulta comunque «pagata» (il dovuto è
                                coperto), ma l'eccedenza resta a suo credito e compare qui, nella card
                                «Crediti (Anticipi)» e nel totale di riga.</p>
                                <p class="text-blue-700/80 dark:text-blue-300/80">In entrambi i casi il credito
                                si spende con «Usa credito» al prossimo incasso di quel condòmino.</p>
                            </div>
                        </div>

                        <section>
                            <h3 class="mb-2 flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100">
                                <ReceiptText class="h-4 w-4 text-indigo-500" /> Spaccato finanziario
                            </h3>
                            <p>
                                Dal menu con i tre puntini a fine riga, apre un pannello con il dettaglio
                                completo di quel condòmino: la quota ordinaria e, se presenti, i debiti o
                                crediti pregressi che compongono ogni singola rata — gli stessi numeri che
                                vedi al passaggio del mouse su ogni rata, qui riuniti in una vista sola.
                            </p>
                        </section>

                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">I due puntini colorati sull'angolo di una rata</h3>
                            <p class="text-xs">
                                Quando una rata combina più componenti (una quota ordinaria e un pregresso),
                                un puntino <span class="font-semibold text-red-600">rosso</span> segnala un
                                debito residuo, uno <span class="font-semibold text-blue-600">blu</span> un
                                credito residuo, ed entrambi insieme una compensazione parziale fra i due — il
                                dettaglio esatto è nel tooltip della rata.
                            </p>
                        </section>
                    </TabsContent>

                    <!-- ══════════════════════ STAMPE E ALTRO ══════════════════════ -->
                    <TabsContent value="stampe" class="space-y-6 text-sm text-slate-700 dark:text-slate-300">
                        <section>
                            <h3 class="mb-2 flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100">
                                <Printer class="h-4 w-4 text-slate-600" /> Stampe PDF
                            </h3>
                            <p class="mb-2">Il menu «Stampe PDF» produce cinque documenti diversi:</p>
                            <ul class="ml-5 list-disc space-y-1.5 text-xs">
                                <li><strong>Scadenziario per condòmino</strong> — una riga per intestatario,
                                    con tutte le sue rate.</li>
                                <li><strong>Scadenziario per unità</strong> — le unità con i loro soggetti: una riga per ogni persona, con il suo ruolo e la sua parte, e il totale dell'unità accanto.</li>
                                <li><strong>Entrambi</strong> — i due prospetti in un unico PDF.</li>
                                <li><strong>Riparto per Tabella</strong> — le spese raggruppate per tabella
                                    millesimale, con i coefficienti usati.</li>
                                <li><strong>Riparto per Capitolo</strong> — le spese calcolate capitolo per
                                    capitolo, con l'importo esatto imputato a ciascuno.</li>
                            </ul>
                            <p class="mt-3">
                                Nel «Riparto per Capitolo» puoi trovare due colonne che compaiono
                                <strong>solo se servono</strong>, cioè solo nei condomìni che hanno saldi di
                                apertura o contributi già versati:
                            </p>
                            <ul class="ml-5 mt-1.5 list-disc space-y-1.5 text-xs">
                                <li><strong>Già versato</strong> — quanto l'unità aveva già corrisposto verso
                                    quelle voci, che viene scomputato dal dovuto. È in negativo, e segue
                                    l'unità e non la persona (art. 63 disp. att. c.c.). Le colonne dei
                                    capitoli restano al <strong>deliberato</strong>: la facciata continua a
                                    valere quanto ha approvato l'assemblea, e lo sconto si legge a parte.</li>
                                <li><strong>Saldi precedenti</strong> — i saldi delle gestioni chiuse, che non
                                    appartengono a nessuna voce del preventivo corrente.</li>
                            </ul>
                            <p class="mt-2">
                                Può comparire anche <strong>«Fuori riparto»</strong>: è denaro addebitato a un
                                soggetto che i millesimi non spiegano più — tipicamente un condòmino staccato
                                dall'unità dopo aver generato le rate. Se la vedi, quella riga merita un
                                controllo.
                            </p>
                        </section>

                        <!-- Le due scelte dello scadenziario (`PianoRatePrintController::scadenziario`, `importi=resta`); il calcolo è di `QuantoRestaDaPagare`. -->
                        <section data-testid="guida-solo-quanto-resta">
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">«Tutto il piano» o «Solo quanto resta»</h3>
                            <ul class="list-disc space-y-1 pl-5">
                                <li>In testa allo scadenziario, nel menu «Stampe PDF», scegli prima che cosa stampare, poi la forma. «Tutto il piano», di serie, stampa le rate come sono nel piano.</li>
                                <li>«Solo quanto resta» stampa ogni rata al netto di quanto è già pagato e degli acconti non ancora scalati, al giorno della stampa.</li>
                                <li>L'acconto è della gestione e si toglie una volta sola, dalla rata da cui lo scalerà l'emissione: la prossima da emettere, anche di un altro piano della gestione. Una rata emessa e non pagata resta intera, come nell'estratto conto.</li>
                                <li>Sotto il nome la stampa dice l'acconto e la rata da cui è tolto, sotto la cifra cambiata «di € 300,00». L'ultima colonna dice quanto resta, con il piano, i pagati e l'acconto.</li>
                                <li>Una rata pagata tutta dice «pagata» e conta zero. Un credito resta col segno meno e si toglie dal totale della riga.</li>
                                <li>Un caso: Bianchi ha versato un acconto di € 150,00 e la 1ª rata è di € 300,00. Con «Solo quanto resta» la stampa dice € 150,00 «di € 300,00»; il piano resta di € 300,00: l'emissione della 1ª, con la casella spuntata, scalerà l'acconto e la rata sarà pagata per € 150,00.</li>
                                <li>La stampa non cambia niente nel piano né nei conti. La convocazione dell'assemblea allega sempre «Tutto il piano», le rate intere che l'assemblea approva.</li>
                            </ul>
                        </section>

                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">«Per anagrafica» e «Per immobile»</h3>
                            <p>
                                Le due schede in alto raggruppano la stessa tabella in due modi: per
                                <strong>persona</strong> (utile quando un condòmino possiede più unità, o più
                                persone comproprietari di una) o per <strong>immobile</strong>. I totali di
                                riepilogo non cambiano, cambia solo come sono sommati per riga.
                            </p>
                        </section>

                        <section>
                            <h3 class="mb-2 flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100">
                                <Lock class="h-4 w-4 text-slate-500" /> Il nome sottolineato di un condòmino
                            </h3>
                            <p>
                                È un collegamento diretto al suo <strong>estratto conto</strong>: storico
                                completo dei pagamenti e della situazione debitoria, non solo di questo piano.
                            </p>
                        </section>

                        <div class="flex items-start gap-3 rounded-lg bg-amber-50 p-4 dark:bg-amber-900/20">
                            <Trash2 class="mt-0.5 h-5 w-5 shrink-0 text-amber-600" />
                            <div class="space-y-1 text-xs text-amber-900 dark:text-amber-200">
                                <p><strong>Rimuovere una voce dal piano non è reversibile con un clic.</strong>
                                Il totale del piano diminuisce subito e <strong>tutte</strong> le rate di
                                <strong>tutti</strong> i condòmini vengono ricalcolate — anche se il difetto
                                riguardava una sola unità. Se la voce era un gruppo, tutti i suoi sottoconti
                                vengono rimossi insieme a lei.</p>
                            </div>
                        </div>

                        <!-- La riga dell'esercizio (`PianoRateController::updateEsercizio`) e la riga dell'usufrutto, a schema. -->
                        <section data-testid="guida-esercizio-del-piano">
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">L'esercizio del piano</h3>
                            <ul class="list-disc space-y-1 pl-5">
                                <li>In alto il riquadro «Esercizio del piano» dice di quale anno è il piano: il suo elenco, lo speso e il già versato sono di quell'anno.</li>
                                <li>Un piano nato nell'esercizio sbagliato si sposta con «Cambia», fra gli esercizi aperti della sua gestione.</li>
                                <li>Solo senza rate emesse, incassi o il conguaglio di un passaggio: gli altri si rifanno, e il riquadro lo dice.</li>
                                <li>Non si sposta in un esercizio dove un altro piano chiede già le stesse voci per intero: il menu lo dice accanto all'esercizio, con la voce e quanto resta.</li>
                                <li>Dopo lo spostamento ricalcola il piano: il ricalcolo toglie il già versato dell'esercizio nuovo.</li>
                                <li>Con una «Prima scadenza» scelta le scadenze restano quelle del piano: se servono altre date, rifallo. Senza, il ricalcolo le fa ripartire dall'inizio dell'esercizio nuovo.</li>
                            </ul>
                        </section>

                        <section data-testid="guida-ridividi-con-il-preventivo">
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">«Ridividi con il preventivo 2026»</h3>
                            <ul class="list-disc space-y-1 pl-5">
                                <li>Compare sotto «Esercizio del piano» quando le rate sono tutte nel nuovo anno, ma il piano è rimasto in quello vecchio e un capitolo si divide in modo diverso con il preventivo del nuovo.</li>
                                <li>Il riquadro dice le cifre di oggi e quelle del preventivo; la finestra mostra le sottovoci e, per condòmino, il piano intero prima e dopo.</li>
                                <li>Un solo gesto, «Ridividi e porta nel 2026»: il piano passa nel nuovo esercizio e le rate si ricalcolano. Il totale del piano non cambia, cambia chi paga quanto.</li>
                                <li>Solo senza rate emesse e senza incassi: il server rifiuta altrimenti. Il perché, se lo scrivi, resta nella storia del piano con le cifre di prima e di dopo.</li>
                                <li>Un acconto versato «in anticipo, per il 2027» non si scala da questo piano finché è nell'anno vecchio: si propone allo scalo dopo la ridivisione, quando il piano è del 2027.</li>
                                <li>Il piano che ha saldi senza il suo nome, passaggi, crediti residui o voci tecniche non si ridivide, e nemmeno quello di una stagione del riscaldamento che continua nel nuovo anno o il conguaglio di un'opera già portato: il riquadro non compare e, come all'apertura, il piano resta dov'è.</li>
                                <li>Un caso: «Manutenzione» di € 1.000,00 è diviso fra Ascensorino € 600,00 e Cancello € 400,00. Con il preventivo 2026 sono € 500,00 e € 500,00: Rossi passa da € 440,00 a € 400,00 e Verdi da € 560,00 a € 600,00.</li>
                            </ul>
                        </section>

                        <section data-testid="guida-riquadri-del-piano">
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">I riquadri in testa alla pagina</h3>
                            <ul class="list-disc space-y-1 pl-5">
                                <li><strong>«Il capitolo … è chiesto più di quanto vale»:</strong> i piani dell'esercizio chiedono il capitolo, con la sua parte e le sue sottovoci, più di quanto vale. Il programma non cambia niente: correggi tu il piano che serve.</li>
                                <li><strong>«Il già versato è stato tolto due volte»:</strong> due piani della stessa voce hanno tolto lo stesso già versato. La tabella dice quanto ne ha tolto ogni piano e quanto ne toglierebbe questo piano ricalcolato. In bozza «Ricalcola»; con le rate emesse, prima annulla le emissioni; con gli incassi, un addebito.</li>
                                <li><strong>«Il piano deve seguire un passaggio di proprietà»:</strong> le quote sono state calcolate prima di un passaggio, o con un passaggio poi annullato. Ricalcola il piano prima di registrare un incasso o un rimborso; il pulsante apre lo storico dell'unità.</li>
                                <li><strong>«Nessuna quota calcolata»:</strong> se il piano non ha nessuna quota, il messaggio dice quale voce non ha una tabella, quale tabella non ha millesimi o quale unità non ha un condòmino, e dove si corregge.</li>
                            </ul>
                        </section>

                        <section data-testid="guida-usufrutto-del-piano">
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">L'unità in usufrutto</h3>
                            <ul class="list-disc space-y-1 pl-5">
                                <li>Se un'unità è in usufrutto e delle voci dell'ordinaria sono sul «Proprietario», in alto una riga dice che vanno al nudo proprietario.</li>
                                <li>Per darle all'usufruttuario, mettile su «Usufruttuario» nella tabella della voce e ricalcola; se il piano non si ricalcola più, vale per i piani che verranno. La riga non blocca niente.</li>
                                <li>Per una voce che al passaggio hai tenuto sul «Proprietario», la riga dice che è la scelta di allora.</li>
                            </ul>
                        </section>
                    </TabsContent>
                </Tabs>
            </div>
        </SheetContent>
    </Sheet>
</template>
