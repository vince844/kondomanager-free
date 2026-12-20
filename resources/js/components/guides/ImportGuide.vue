<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La guida in-app dell'importatore, nel cassetto: la promessa e i cinque passi in cima, il resto
 * in tre schede («I file», «Le scelte», «Dopo»), in bianco e nero come le altre guide della grafica nuova.
 */
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import {
  CalendarRange, ChevronRight, ClipboardCheck, DownloadCloud, FileSpreadsheet, FileX, ListChecks, Lock, MousePointerClick, PencilRuler, Route, Scale, TriangleAlert, Undo2, Users,
} from 'lucide-vue-next';

defineProps<{ open: boolean }>();

defineEmits(['update:open']);

const TITOLO = 'mb-3 flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white';
const RIQUADRO_GUIDA = 'rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50';
const CASELLA = 'rounded-lg border border-slate-200 p-3 dark:border-slate-800';
const NOTA = 'mt-3 text-slate-600 dark:text-slate-400';
const FRECCIA = 'mt-0.5 h-4 w-4 shrink-0 text-slate-500 dark:text-slate-400';
</script>

<template>
  <Sheet :open="open" @update:open="$emit('update:open', $event)">
    <!-- Si apre dall'inizio: senza `.prevent` il cassetto mette il cursore sulle schede e scende fin lì. -->
    <SheetContent class="w-full overflow-y-auto p-0 sm:w-[600px] sm:max-w-2xl" data-testid="guida-importazione" @open-auto-focus.prevent>
      <div class="px-6 py-8">
        <SheetHeader class="mb-7">
          <div class="mb-2 flex items-center gap-3">
            <div class="rounded-lg bg-neutral-950 p-2 text-white dark:bg-white dark:text-neutral-950"><DownloadCloud class="size-5" aria-hidden="true" /></div>
            <SheetTitle class="text-xl font-bold tracking-tight">Guida: importazione dati</SheetTitle>
          </div>
          <SheetDescription class="text-sm text-muted-foreground">Che cosa esportare dal vecchio gestionale, che cosa entra e in quale momento.</SheetDescription>
        </SheetHeader>

        <div class="space-y-8 text-sm text-slate-700 dark:text-slate-300">
          <section data-testid="guida-promessa">
            <h3 :class="TITOLO"><Lock class="h-5 w-5" aria-hidden="true" /> Niente viene scritto finché non confermi</h3>
            <p :class="RIQUADRO_GUIDA">Fino al pulsante <strong>«Importa»</strong> della schermata di conferma in archivio non entra niente. Puoi tornare indietro e ricaricare i file quante volte vuoi.</p>
          </section>

          <section data-testid="guida-usare-le-pagine">
            <h3 :class="TITOLO"><MousePointerClick class="h-5 w-5" aria-hidden="true" /> I cinque passi</h3>
            <ul :class="[RIQUADRO_GUIDA, 'space-y-2']">
              <li class="flex gap-2"><ChevronRight :class="FRECCIA" aria-hidden="true" /><span><strong>I file:</strong> trascinali tutti insieme. Il modello da compilare si scarica da «Compilo a mano».</span></li>
              <li class="flex gap-2"><ChevronRight :class="FRECCIA" aria-hidden="true" /><span><strong>Riconoscimento:</strong> che cosa ho capito di ogni file. Se ho sbagliato, cambia il tipo dal menu o premi «Escludi».</span></li>
              <li class="flex gap-2"><ChevronRight :class="FRECCIA" aria-hidden="true" /><span><strong>Verifica:</strong> ogni riga controllata. Con le card in alto vedi solo le righe valide, le cose da decidere o gli errori, che si correggono nel file e si ricarica.</span></li>
              <li class="flex gap-2"><ChevronRight :class="FRECCIA" aria-hidden="true" /><span><strong>Conferma:</strong> le cose da decidere e, sotto, che cosa entra. Anche qui le card in alto filtrano. Finché resta una domanda, «Importa» è spento.</span></li>
              <li class="flex gap-2"><ChevronRight :class="FRECCIA" aria-hidden="true" /><span><strong>Esito:</strong> che cosa è entrato e che cosa resta da controllare. Le card in alto scendono alla riga di cui parlano e la aprono: dentro c'è il pulsante per andare a sistemare. In fondo, il rapporto in PDF e «Annulla l'importazione».</span></li>
            </ul>
          </section>

          <Tabs default-value="file" class="w-full">
            <TabsList class="mb-6 grid w-full grid-cols-3">
              <TabsTrigger value="file">I file</TabsTrigger>
              <TabsTrigger value="scelte">Le scelte</TabsTrigger>
              <TabsTrigger value="dopo">Dopo</TabsTrigger>
            </TabsList>

            <!-- I file -->
            <TabsContent value="file" class="space-y-8">
              <section>
                <h3 :class="TITOLO"><Route class="h-5 w-5" aria-hidden="true" /> Da dove puoi arrivare</h3>
                <div class="grid gap-3 sm:grid-cols-2">
                  <div :class="CASELLA">
                    <p class="mb-1 font-semibold text-slate-900 dark:text-white">1 · Da Danea Domustudio</p>
                    <p>Quattro stampe esportate in Excel. È la strada più completa: porta anche i saldi, con il totale su cui verificarli, e i capitoli di spesa.</p>
                  </div>
                  <div :class="CASELLA">
                    <p class="mb-1 font-semibold text-slate-900 dark:text-white">2 · Con il modello Kondomanager</p>
                    <p>Un file da compilare a mano, per chi arriva da un gestionale diverso o da un foglio di calcolo.</p>
                  </div>
                </div>
                <p :class="NOTA"><strong>Altri gestionali:</strong> se il loro export somiglia a quello di Danea può funzionare, provalo. Altrimenti la strada è il modello.</p>
                <p :class="NOTA"><strong>Le due strade si possono mescolare:</strong> esporti quello che riesci e scrivi a mano il resto. Se lo stesso dato arriva da due file te lo dico, e scegli quale togliere.</p>
              </section>

              <section>
                <h3 :class="TITOLO"><FileSpreadsheet class="h-5 w-5" aria-hidden="true" /> Strada 1 · cosa esportare da Danea</h3>
                <p class="mb-3">Servono quattro stampe, in Excel. Caricale <strong>tutte insieme</strong>: al riconoscimento ci penso io.</p>
                <ul class="space-y-2">
                  <li :class="CASELLA">
                    <p><strong>Elenco unità</strong></p>
                    <p class="mt-1">Persone, unità, chi possiede cosa e i ruoli. Senza, i saldi del riparto non entrano: puoi importare il resto con «Importa senza i saldi» e aggiungerli dopo.</p>
                  </li>
                  <li :class="CASELLA">
                    <p><strong>Anagrafica + millesimi</strong></p>
                    <p class="mt-1">Le tabelle millesimali, con i decimali che hanno davvero.</p>
                  </li>
                  <li :class="CASELLA">
                    <p><strong>Consuntivo ripartizioni per unità / anagrafica</strong></p>
                    <p class="mt-1">Dell'ultimo esercizio chiuso: i saldi di apertura e il <strong>totale su cui verificarli</strong>.</p>
                  </li>
                  <li :class="CASELLA">
                    <p><strong>Bilancio consuntivo per conto</strong></p>
                    <p class="mt-1">I capitoli di spesa e le loro voci, con gli importi a zero. La spesa dell'anno scorso resta scritta nella descrizione di ogni voce.</p>
                  </li>
                </ul>
                <!-- Il limite non si scrive qui: dipende dal server, e la pagina lo dichiara. -->
                <p :class="NOTA"><strong>Formati:</strong> .xls, .xlsx e .csv. Il peso massimo è scritto nella pagina di caricamento. Un file in un altro formato aprilo in Excel e salvalo come .xls.</p>
              </section>

              <section>
                <h3 :class="TITOLO"><PencilRuler class="h-5 w-5" aria-hidden="true" /> Strada 2 · il modello da compilare a mano</h3>
                <p class="mb-3">Un file solo: una copertina e quattro fogli, <strong>le unità</strong>, <strong>le persone</strong>, <strong>le tabelle millesimali</strong> e <strong>i saldi di apertura</strong>. Le righe gialle in testa a ogni foglio dicono che cosa scrivere.</p>
                <ul class="space-y-2">
                  <li :class="CASELLA">
                    <p><strong>La sigla dell'unità la scegli tu</strong></p>
                    <p class="mt-1">«B1/1», «int. 3», «016»: ripetila uguale negli altri fogli, è ciò che li tiene insieme. Uno spazio di troppo non fa perdere la riga.</p>
                  </li>
                  <li :class="CASELLA">
                    <p><strong>Le persone</strong></p>
                    <p class="mt-1">Servono solo unità, nome e indirizzo. Le altre colonne (email, PEC, cellulare, nascita, documento, note) sono facoltative.</p>
                    <p class="mt-1">Un'email scritta male non entra e te lo dico. Se una persona ha contatti diversi su due righe, tengo i primi e te lo segnalo.</p>
                  </li>
                  <li :class="CASELLA">
                    <p><strong>Un foglio lasciato in bianco non blocca gli altri, tranne le persone</strong></p>
                    <p class="mt-1">Se i saldi sono intestati a persone che il foglio «2 persone» non ha, i saldi non entrano, e te lo dico prima di scrivere.</p>
                  </li>
                  <li :class="CASELLA">
                    <p><strong>Nei saldi il segno conta</strong></p>
                    <p class="mt-1">Positivo: l'unità deve al condominio. Negativo: è in credito.</p>
                    <p class="mt-1">Lascia vuota la colonna «persona» quando il debito segue la casa e non chi ci abitava (art. 63 disp. att. c.c.).</p>
                  </li>
                </ul>
              </section>

              <section>
                <h3 :class="TITOLO"><TriangleAlert class="h-5 w-5" aria-hidden="true" /> Quattro casi da sapere</h3>
                <ul class="space-y-2">
                  <li :class="CASELLA">
                    <p><strong>Due unità con lo stesso numero</strong></p>
                    <p class="mt-1">La scala A e la scala B, tutte e due col numero 1: entrano <strong>distinte</strong>, e te lo segnalo.</p>
                    <p class="mt-1">Puoi cambiare il nome dalla scheda dell'unità. L'interno e la descrizione lasciali: alla prossima importazione le riconosco da quelli.</p>
                  </li>
                  <li :class="CASELLA">
                    <p><strong>Un saldo sul numero di due unità</strong></p>
                    <p class="mt-1">Nella conferma scegli l'unità dal menu. Sotto c'è quella in cui compare la persona del saldo: «Usa i consigli» le prende tutte.</p>
                  </li>
                  <li :class="CASELLA">
                    <p><strong>Due colonne dei millesimi con lo stesso titolo</strong></p>
                    <p class="mt-1">Entrano tutte e due, come «Scale» e «Scale (2)»: le rinomini dalla pagina delle tabelle.</p>
                    <p class="mt-1">La stessa unità scritta due volte con valori diversi mi ferma: correggi il file.</p>
                  </li>
                  <li :class="CASELLA">
                    <p><strong>«1.000» in un CSV</strong></p>
                    <p class="mt-1">Negli importi è sempre mille euro. Nei millesimi è mille se il file scrive i decimali con la virgola («228,5»). Se non si capisce mi fermo: scrivi 1000.</p>
                  </li>
                </ul>
              </section>

              <!-- Le regole del core: l'anno passato (1.13.0-beta.2, AnnoImportato) e lo straordinario (Coda 1040 e 1103, LivelloEsercizi). -->
              <section data-testid="guida-anno-e-straordinario">
                <h3 :class="TITOLO"><CalendarRange class="h-5 w-5" aria-hidden="true" /> Un anno passato, uno straordinario</h3>
                <ul class="space-y-2">
                  <li :class="CASELLA" data-testid="guida-anno-passato">
                    <p><strong>Un anno che viene prima di quello in corso</strong></p>
                    <p class="mt-1">Il condominio Aurora ha il 2026 in corso, e carichi il riparto del 2025. Il 2025 entra già terminato: è un anno passato. Se dopo ce n'è uno approvato o bloccato, entra bloccato.</p>
                    <p class="mt-1">I saldi del file entrano nel 2026, con il 2025 come esercizio d'origine. Te lo dico nella verifica, prima di scrivere. Nell'esito resta una nota che dice dove sono finiti.</p>
                    <p class="mt-1">Entrano solo se il 2026 comincia il giorno dopo la fine del 2025. Se fra i due c'è un altro esercizio, o il 2025 è già in archivio con i suoi saldi, o ha già la sua chiusura, non entrano: si conterebbero due volte. La verifica lo dice, e nella conferma importi il resto senza i saldi.</p>
                    <p class="mt-1">Non entrano nemmeno se il condominio non ha un esercizio in corso: lo apri con l'apertura guidata da «Esercizi», e i saldi li scrivi dalla loro pagina.</p>
                    <p class="mt-1">Un anno dopo quello in corso, come il 2027, non lo creo: prima lo apri da «Esercizi», con «Apri il 2027».</p>
                  </li>
                  <li :class="CASELLA" data-testid="guida-straordinario">
                    <p><strong>Un esercizio straordinario</strong></p>
                    <p class="mt-1">Lo riconosco dalla testata della stampa, dove Danea scrive «straordinario». Da noi non è un secondo esercizio: è una gestione straordinaria dentro l'esercizio che copre le sue date, con il nome e le date del file.</p>
                    <p class="mt-1">Il tetto di Aurora, «TETTO 2026» dal 01/03/2026 al 30/09/2026, entra nella gestione «TETTO 2026» del 2026. Nella conferma, in «Dove entra», leggi «Esercizio straordinario TETTO 2026» con le date sotto. Se il file non ha un nome, leggi «Esercizio straordinario».</p>
                    <p class="mt-1">L'esercizio ordinario di quel periodo deve esserci già: se manca, importalo prima. Lo stesso straordinario caricato di nuovo torna nella sua gestione. Un secondo, con altre date e un altro nome, ne ha una sua.</p>
                    <p class="mt-1">Se ha lo stesso nome, come la facciata e il tetto scritti tutti e due «2026», mi fermo: due gestioni dello stesso condominio non possono avere lo stesso nome. Cambi il nome di quella in archivio e ricarichi il file.</p>
                  </li>
                </ul>
              </section>
            </TabsContent>

            <!-- Le scelte -->
            <TabsContent value="scelte" class="space-y-8">
              <section>
                <h3 :class="TITOLO"><ListChecks class="h-5 w-5" aria-hidden="true" /> Errori, decisioni, avvisi</h3>
                <ul class="space-y-2">
                  <li :class="CASELLA"><strong>Errore:</strong> la riga non può entrare così com'è. Si corregge nel file e si ricarica.</li>
                  <li :class="CASELLA"><strong>Da decidere:</strong> serve una tua scelta, nella schermata di conferma.</li>
                  <li :class="CASELLA"><strong>Avviso:</strong> la riga entra, ma c'è qualcosa da sapere, come un codice fiscale che manca.</li>
                </ul>
              </section>

              <section>
                <h3 :class="TITOLO"><Users class="h-5 w-5" aria-hidden="true" /> Le cose che non posso decidere io</h3>
                <ul class="space-y-2">
                  <li :class="CASELLA">
                    <p><strong>Chi esiste già in archivio</strong></p>
                    <p class="mt-1"><strong>«Unisci»</strong> aggiorna quello che hai con i dati del file.</p>
                    <p class="mt-1"><strong>«Lascia com'è»</strong> tiene il tuo e ci collega comunque unità, tabelle e saldi.</p>
                    <p class="mt-1"><strong>«Unisci i 5 con lo stesso codice fiscale»</strong> decide insieme le persone. Il condominio lo decidi sulla sua riga: «Unisci» gli dà il nome e l'indirizzo del file. Chi ha solo lo stesso nome lo guardi tu, uno per uno: due «Rossi Mario» esistono davvero.</p>
                  </li>
                  <li :class="CASELLA">
                    <p><strong>I permessi</strong></p>
                    <p class="mt-1">Importare dentro un condominio che c'è già chiede «Modifica condomini»; unire una persona che c'è già chiede «Modifica anagrafiche» (senza, la lasci com'è).</p>
                  </li>
                  <li :class="CASELLA">
                    <p><strong>I nomi doppi in una cella sola</strong></p>
                    <p class="mt-1">«ROSSI M. / BIANCHI L.»: puoi dividerli in due persone o lasciarli come sono. «Dividili tutti» li divide insieme.</p>
                    <p class="mt-1">Se dividi, il loro <strong>saldo resta in solido sull'unità</strong>: il file non dice in che proporzione spezzarlo.</p>
                  </li>
                </ul>
                <p :class="NOTA">Le decisioni prese restano: se chiudi e torni domani, le ritrovi. Le trovi in «Già decise», e puoi cambiarle finché non premi «Importa».</p>
              </section>

              <section>
                <h3 :class="TITOLO"><Scale class="h-5 w-5" aria-hidden="true" /> Perché i saldi non entrano se non quadrano</h3>
                <ul class="list-disc space-y-2 pl-5">
                  <li>Confronto la somma dei saldi con il <strong>totale scritto dentro il tuo riparto</strong>: l'ho letto nel file, non te l'ho chiesto.</li>
                  <li>Se c'è uno scarto, una riga manca, è doppia o è stata cambiata dopo l'esportazione. Un saldo sbagliato si trascina in ogni riparto.</li>
                  <li>In quel caso correggi il file e ricaricalo, oppure premi <strong>«Importa senza i saldi»</strong>: entra tutto il resto, e i saldi li scrivi tu dalla pagina «Saldi iniziali» del condominio, prima del primo piano rate.</li>
                </ul>
                <p :class="NOTA"><strong>Con il modello compilato a mano</strong> il controllo non c'è: il totale lo scriveresti tu. La pagina dice «niente da quadrare»: confronta la somma con l'ultimo rendiconto approvato.</p>
              </section>
            </TabsContent>

            <!-- Dopo -->
            <TabsContent value="dopo" class="space-y-8">
              <section>
                <h3 :class="TITOLO"><ClipboardCheck class="h-5 w-5" aria-hidden="true" /> Cosa succede dopo</h3>
                <ul class="list-disc space-y-2 pl-5">
                  <li>Gli avvisi diventano la lista <strong>«Da controllare dopo l'importazione»</strong>, dentro il condominio.</li>
                  <li>Quasi tutte le voci <strong>si chiudono da sole</strong> quando sistemi la cosa, e si riaprono se il problema torna.</li>
                  <li>Il rapporto si scarica in PDF: dice che cosa è entrato, quando, e con quale scarto sui saldi.</li>
                </ul>
              </section>

              <section>
                <h3 :class="TITOLO"><FileX class="h-5 w-5" aria-hidden="true" /> Cosa non entra</h3>
                <ul class="space-y-2">
                  <li :class="CASELLA">
                    <p><strong>La prima nota e le rate versate degli esercizi chiusi</strong></p>
                    <p class="mt-1">Di quei file leggo solo la testata, per riconoscere condominio ed esercizio.</p>
                  </li>
                  <li :class="CASELLA">
                    <p><strong>Le pratiche e le attività</strong></p>
                    <p class="mt-1">KondoManager non le gestisce: se carichi quel file te lo dico.</p>
                  </li>
                  <li :class="CASELLA">
                    <p><strong>Il collegamento fra tabelle e capitoli di spesa</strong></p>
                    <p class="mt-1">L'export non dice quale spesa va su quale tabella. Le tabelle entrano scollegate e te lo segnalo.</p>
                  </li>
                  <li :class="CASELLA">
                    <p><strong>Il preventivo di spesa</strong></p>
                    <p class="mt-1">Nel modello a mano non lo chiedo: lo crei dal piano dei conti. Da Danea i capitoli entrano, dal «Bilancio consuntivo per conto», con gli <strong>importi a zero</strong>.</p>
                  </li>
                </ul>
              </section>

              <section data-testid="guida-parole-dell-esito">
                <h3 :class="TITOLO"><ListChecks class="h-5 w-5" aria-hidden="true" /> Le parole dell'esito</h3>
                <ul :class="[RIQUADRO_GUIDA, 'space-y-2']">
                  <li class="flex gap-2"><ChevronRight :class="FRECCIA" aria-hidden="true" /><span><strong>Aggiornate:</strong> c'erano già, e hanno preso i dati del file, perché hai scelto «Unisci».</span></li>
                  <li class="flex gap-2"><ChevronRight :class="FRECCIA" aria-hidden="true" /><span><strong>C'erano già:</strong> erano in archivio prima di questa importazione, e non le ho toccate.</span></li>
                  <li class="flex gap-2"><ChevronRight :class="FRECCIA" aria-hidden="true" /><span><strong>Ripetute nei file:</strong> la stessa cosa era scritta in due file, e l'ho creata una volta sola.</span></li>
                  <li class="flex gap-2" data-testid="guida-cifre-diverse"><ChevronRight :class="FRECCIA" aria-hidden="true" /><span><strong>Cifre diverse, da controllare:</strong> un saldo del file non è entrato, perché in archivio quella posizione ha già un'altra cifra. Mario Rossi, interno 3, ha € 120,00 in archivio e € 150,00 nel file: quale sia giusta non lo scelgo io. Confronta le due cifre e, se serve, correggi dalla pagina dei saldi.</span></li>
                  <li class="flex gap-2"><ChevronRight :class="FRECCIA" aria-hidden="true" /><span><strong>Da controllare:</strong> le stesse cose che trovi in «Da controllare» dentro il condominio, dove ci sono quelle di tutte le sue importazioni. Quelle che sistemi spariscono da tutte e due le parti.</span></li>
                </ul>
              </section>

              <section>
                <h3 :class="TITOLO"><Undo2 class="h-5 w-5" aria-hidden="true" /> Se cambi idea</h3>
                <ul class="space-y-2">
                  <li :class="CASELLA">
                    <p><strong>Un'importazione lasciata a metà si scarta</strong></p>
                    <p class="mt-1">Dalla prima pagina: chiude la sessione e cancella i file caricati.</p>
                  </li>
                  <li :class="CASELLA">
                    <p><strong>Un'importazione entrata si annulla</strong></p>
                    <p class="mt-1">Con «Annulla l'importazione», in fondo alla pagina dell'esito: sul telefono è dentro «Altro». Ci torni dal cruscotto del condominio, alla voce «Esito, e se si può annullare».</p>
                    <p class="mt-1">Sparisce il condominio con unità, persone, tabelle e saldi. Se dopo hai importato altro nello stesso condominio, come uno straordinario, sparisce anche quello: la finestra di conferma dice quali importazioni, il giorno e i numeri. Le persone restano in rubrica se sono anche in un altro condominio o se hanno un accesso al programma.</p>
                  </li>
                  <li :class="CASELLA">
                    <p><strong>Non c'è una scadenza, c'è una condizione</strong></p>
                    <p class="mt-1">Si annulla finché nessuno ci ha lavorato sopra. Appena registri una cassa, una fattura o un piano rate, si ferma e ti dice che cosa lo impedisce.</p>
                  </li>
                  <li :class="CASELLA">
                    <p><strong>Se il condominio esisteva già</strong></p>
                    <p class="mt-1">Non si annulla: porterebbe via anche ciò che c'era prima. Le voci importate si tolgono una per una.</p>
                  </li>
                </ul>
              </section>
            </TabsContent>
          </Tabs>
        </div>
      </div>
    </SheetContent>
  </Sheet>
</template>
