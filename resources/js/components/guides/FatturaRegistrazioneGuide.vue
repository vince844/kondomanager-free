<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { Sheet, SheetContent, SheetHeader, SheetTitle, SheetDescription } from '@/components/ui/sheet';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { FileText, Info, AlertTriangle, Zap, Home, History, Copy, CalendarRange } from 'lucide-vue-next';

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
            <div class="p-2 bg-emerald-100 text-emerald-700 rounded-lg dark:bg-emerald-900 dark:text-emerald-300">
              <FileText class="w-6 h-6" />
            </div>
            <SheetTitle class="text-2xl font-extrabold tracking-tight">Guida: Registrazione fattura</SheetTitle>
          </div>
          <SheetDescription class="text-base text-slate-600 dark:text-slate-400">
            Questo modulo fa molto più della fattura ordinaria: debiti degli esercizi passati, spese sul
            singolo immobile, imprevisti fuori preventivo e sforamenti coperti dal fondo. Ecco tutte le strade.
          </SheetDescription>
        </SheetHeader>

        <Tabs default-value="base" class="w-full">
          <TabsList class="grid w-full grid-cols-4 mb-6">
            <TabsTrigger value="base">Percorso base</TabsTrigger>
            <TabsTrigger value="speciali">Casi speciali</TabsTrigger>
            <TabsTrigger value="sforo">Sforo budget</TabsTrigger>
            <TabsTrigger value="consigli">Consigli</TabsTrigger>
          </TabsList>

          <!-- TAB: Percorso base -->
          <TabsContent value="base" class="space-y-6 text-sm text-slate-700 dark:text-slate-300">
            <!-- Le tre spiegazioni dell'importazione XML vivono qui dalla beta.14
                 (03/09/2026): stavano in testa alla pagina come tre schede, ma occupavano
                 la prima schermata anche a chi stava solo registrando una fattura a mano.
                 Deciso con Vincenzo: «lo scriviamo nella guida dell'header». -->
            <section>
              <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">Partire dal file XML invece che dai campi</h3>
              <p class="mb-3">
                Se hai il file che il fornitore ha mandato allo SdI, non c'è niente da ricopiare: il pulsante
                <strong>«Importa XML»</strong> in testa al modulo apre il lettore, e i campi si riempiono da soli.
                Puoi caricarne <strong>molti insieme</strong> — li leggo tutti e ti presento l'elenco, poi scegli
                quale registrare per primo. Dopo ogni registrazione ti ricordo quali restano.
              </p>
              <ul class="space-y-2 list-disc pl-5">
                <li><strong>Lettura automatica</strong>: numero, data, importi, scadenza, IBAN, righe di dettaglio
                    e ritenuta d'acconto arrivano dal file così come il fornitore li ha dichiarati.</li>
                <li><strong>Righe lunghe</strong>: la causale di una riga può avere fino a 1.000 caratteri, come nella fattura
                    elettronica, e arriva intera. Oltre i 1.000, scritta a mano o dal file, sotto il campo una frase dice quanti
                    caratteri ha, e la fattura non si registra finché non la accorci.</li>
                <li><strong>Fornitore riconosciuto</strong>: agganciato per partita IVA o codice fiscale. Se non
                    è ancora in anagrafica lo crei da lì, senza lasciare la pagina e senza ricaricare il file.</li>
                <li><strong>Capitolo proposto</strong>: suggerito dall'ultima fattura registrata per quello stesso
                    fornitore, invece di sceglierlo ogni volta da zero. Resta sempre modificabile.</li>
                <li>Il file letto diventa anche l'<strong>allegato</strong> della fattura: non serve caricarlo
                    una seconda volta. Il PDF, se lo vuoi accanto all'XML, si allega dal Dettaglio fattura.</li>
              </ul>
              <p class="mt-3">
                Una fattura intestata a un <strong>altro condominio</strong> viene rifiutata dicendotelo, invece di
                entrare per sbaglio nei conti di questo: il confronto è sul codice fiscale del destinatario
                dichiarato nel file. Se il file è già stato letto e nel modulo hai scritto qualcosa a mano, ti
                chiedo conferma prima di sostituirlo.
              </p>
            </section>

            <!-- ⚠️ Aggiunta chiudendo la beta.14: le tre cose che riguardano il DENARO.
                 Stanno nella guida e non a schermo perché a schermo compaiono solo quando
                 servono — un avviso che c'è sempre smette di essere letto in una settimana. -->
            <section>
              <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">Ritenuta e cassa previdenziale: cosa faccio e cosa chiedo a te</h3>
              <p class="mb-3">
                Sono le tre cose del file che spostano davvero dei soldi, e su tutte e tre l'ultima parola resta a te.
              </p>
              <div class="overflow-hidden rounded-xl border border-slate-200 dark:border-slate-800">
                <div class="border-b border-slate-100 p-3 last:border-b-0 dark:border-slate-800">
                  <p class="font-semibold text-slate-900 dark:text-white">Ogni riga ha una casella «Concorre alla base ritenuta», spuntata di default</p>
                  <p class="mt-1">Decide se quell'importo entra nel calcolo.</p>
                  <p class="mt-1"><strong>Lascia spuntata</strong> la riga del compenso vero e proprio.</p>
                  <p class="mt-1"><strong>Togli la spunta</strong> a ciò che non è reddito del professionista — un contributo di cassa previdenziale, un rimborso spese documentato (art. 15 TUIR).</p>
                  <p class="mt-1">Vale anche se stai scrivendo la fattura a mano, non solo quando arriva dal file.</p>
                </div>
                <div class="border-b border-slate-100 p-3 last:border-b-0 dark:border-slate-800">
                  <p class="font-semibold text-slate-900 dark:text-white">Il contributo di cassa previdenziale</p>
                  <p class="mt-1">È il 4 o 5% che un geometra, un ingegnere o un avvocato addebita in parcella: entra come riga di spesa con la sua IVA, perché è parte del corrispettivo.</p>
                  <p class="mt-1">E se quel contributo concorre alla base della ritenuta lo dice il documento stesso: leggo quello, invece di deciderlo io.</p>
                </div>
                <div class="border-b border-slate-100 p-3 last:border-b-0 dark:border-slate-800">
                  <p class="font-semibold text-slate-900 dark:text-white">Se il file dichiara una ritenuta e il fornitore in anagrafica non è segnato come soggetto</p>
                  <p class="mt-1">Te lo dico e ti mostro i due importi uno sotto l'altro.</p>
                  <p class="mt-1">Non blocco e non correggo niente: l'anagrafica descrive il fornitore <em>oggi</em>, il file descrive <em>quel</em> documento, e la differenza può essere una casella dimenticata come una fattura di soli materiali. Decidi tu.</p>
                </div>
                <div class="border-b border-slate-100 p-3 last:border-b-0 dark:border-slate-800">
                  <p class="font-semibold text-slate-900 dark:text-white">Vale anche al contrario</p>
                  <p class="mt-1">Se io tratterrei una ritenuta e il file non ne dichiara nessuna, te lo dico ugualmente.</p>
                  <p class="mt-1">Che il fornitore non la scriva non vuol dire che non sia dovuta — l'obbligo di versarla è del condominio, non suo.</p>
                </div>
                <div class="border-b border-slate-100 p-3 last:border-b-0 dark:border-slate-800">
                  <p class="font-semibold text-slate-900 dark:text-white">Un contributo previdenziale non è una ritenuta d'acconto.</p>
                  <p class="mt-1">Se il file ne dichiara uno (INPS, ENASARCO, ENPAM) te lo nomino a parte: quello lo versa il fornitore al proprio ente, non tu con l'F24.</p>
                </div>
              </div>
              <p class="mt-3">
                Creando un fornitore dal file, se l'aliquota dichiarata è chiara e i conti tornano ti propongo già
                spuntata la casella della ritenuta e il regime giusto — <strong>proposti</strong>: li togli o li
                cambi prima di salvare. Quando l'aliquota non basta a stabilire il regime lascio la scelta a te e ti
                dico perché.
              </p>
              <p class="mt-3">
                Se il file non dichiara nessuna ritenuta, e il fornitore non è forfetario, te lo chiedo appena è creato, qui
                nella pagina: un geometra a volte non la scrive, e può essere dovuta lo stesso.
              </p>
            </section>

            <section>
              <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">Panel + Ledger: dati a sinistra, voci a destra</h3>
              <div class="mb-3 grid gap-3 sm:grid-cols-2">
                <div class="rounded-lg border border-slate-200 p-3 dark:border-slate-800">
                  <p class="font-semibold text-slate-900 dark:text-white">A sinistra</p>
                  <p class="mt-1">I dati del documento (fornitore, numero, date, conto di addebito, allegato PDF/XML/P7M).</p>
                </div>
                <div class="rounded-lg border border-slate-200 p-3 dark:border-slate-800">
                  <p class="font-semibold text-slate-900 dark:text-white">A destra</p>
                  <p class="mt-1">Il <strong>registro voci di spesa</strong>: una o più righe, ognuna agganciata a un capitolo di spesa, con il proprio imponibile e la propria aliquota IVA. L'aliquota si scrive con la virgola o con il punto: «10,5» o «10.5».</p>
                </div>
              </div>
              <p class="mb-3">Alla registrazione nasce la scrittura in partita doppia con protocollo <strong>FTP</strong> e il debito verso il fornitore entra nello scadenziario.</p>
              <ul class="space-y-2 list-disc pl-5">
                <li><strong>Fattura / Nota credito</strong>: il selettore in alto a sinistra. La nota di credito
                    inverte i segni contabili — la usi per stornare importi a favore del condominio.</li>
              </ul>
              <div class="my-3 rounded-xl border border-slate-200 p-4 dark:border-slate-800">
                <p class="font-semibold text-slate-900 dark:text-white">Fattura che la nota rettifica</p>
                <p class="mt-1">Per la nota di credito del fornitore, sotto il fornitore scegli la fattura che corregge (di qualunque esercizio); dall'XML la propone il programma quando numero e data la trovano senza dubbi.</p>
                <p class="mt-1">Collegata, la fattura vale al netto della nota nel carrello dei piani rate e nel cruscotto.</p>
                <div class="mt-2 overflow-hidden rounded-xl border border-slate-200 dark:border-slate-800">
                  <div class="border-b border-slate-100 p-3 last:border-b-0 dark:border-slate-800">
                    <p class="font-semibold text-slate-900 dark:text-white">La fattura sta in un piano rate che non ha ancora incassato</p>
                    <p class="mt-1">La nota non si registra finché il piano non è tolto, e il riquadro dice come.</p>
                  </div>
                  <div class="border-b border-slate-100 p-3 last:border-b-0 dark:border-slate-800">
                    <p class="font-semibold text-slate-900 dark:text-white">Il piano ha incassato</p>
                    <p class="mt-1">La nota si registra, dopo una conferma: le rate restano e la differenza si sistema con una delibera, di solito nel conguaglio del consuntivo.</p>
                  </div>
                </div>
              </div>
              <ul class="space-y-2 list-disc pl-5">
                <li><strong>Ritenuta d'acconto</strong>: se il fornitore è soggetto a ritenuta (dalla sua
                    anagrafica), il modulo separa da solo il netto da pagare dalla quota per l'Erario.</li>
              </ul>
              <div class="my-3 rounded-xl border border-slate-200 p-4 dark:border-slate-800">
                <p class="font-semibold text-slate-900 dark:text-white">Nota di credito di un fornitore con la ritenuta</p>
                <div class="mt-2 overflow-hidden rounded-xl border border-slate-200 dark:border-slate-800">
                  <div class="border-b border-slate-100 p-3 last:border-b-0 dark:border-slate-800">
                    <p class="font-semibold text-slate-900 dark:text-white"><em>Di serie</em></p>
                    <p class="mt-1">La ritenuta è accesa, come sulla fattura.</p>
                  </div>
                  <div class="border-b border-slate-100 p-3 last:border-b-0 dark:border-slate-800">
                    <p class="font-semibold text-slate-900 dark:text-white"><em>Quando toglierla</em></p>
                    <p class="mt-1">Solo se la nota non tocca la base della ritenuta, per esempio corregge soltanto l'IVA. Per toglierla scegli il motivo.</p>
                  </div>
                  <div class="border-b border-slate-100 p-3 last:border-b-0 dark:border-slate-800">
                    <p class="font-semibold text-slate-900 dark:text-white"><em>Che cosa succede se la togli</em></p>
                    <p class="mt-1">Compensando la nota con la fattura il fornitore riceve meno del dovuto (con una fattura di € 1.000,00 al 4 % e una nota di € 200,00, € 8,00 in meno) e una parte della ritenuta resta sui debiti verso l'Erario senza un F24.</p>
                  </div>
                </div>
              </div>
              <ul class="space-y-2 list-disc pl-5">
                <li><strong>IVA a zero</strong>: perfettamente ammessa — professionisti in regime forfetario,
                    commissioni bancarie, bolli. Scrivi 0 nella colonna %. Senza un documento, una commissione o un bollo si
                    registra con la regolazione immediata, dal pulsante sopra l'elenco delle fatture.</li>
                <li>Ogni capitolo mostra il <strong>residuo di budget</strong> nel menu di scelta: il confronto
                    è sempre sul lordo (imponibile + IVA), la stessa base del preventivo.</li>
                <li>Le <strong>voci di entrata non compaiono</strong> nel menu e il programma le rifiuta: una
                    fattura è un costo, e su un'entrata creerebbe uno sforo che il piano integrativo
                    accrediterebbe ai condòmini invece di chiedere. In modifica, una riga che sta già su
                    un'entrata resta visibile e si porta su una voce di spesa per salvare.</li>
              </ul>
            </section>
            <div class="p-4 rounded-lg border border-blue-200 bg-blue-50 dark:bg-blue-900/20 dark:border-blue-800/50 flex gap-3">
              <Info class="w-5 h-5 text-blue-600 dark:text-blue-400 shrink-0 mt-0.5" />
              <div class="text-[13px] text-blue-800 dark:text-blue-200/90 leading-relaxed">
                <p>Il pannello scuro <strong>"Simulazione impatto finanziario"</strong> si aggiorna a ogni tasto:</p>
                <ul class="mt-1 list-disc space-y-1 pl-5">
                  <li>a sinistra l'effetto sul budget di ogni capitolo toccato;</li>
                  <li>a destra la previsione di cassa sul conto scelto.</li>
                </ul>
                <p class="mt-1">Se qualcosa non torna, lo vedi <em>prima</em> di registrare, non dopo.</p>
                <p class="mt-1">I totali sono calcolati al centesimo con le stesse regole della registrazione, ritenuta compresa: il <strong>netto da pagare</strong> che leggi qui è quello che troverai nell'elenco fatture dopo il salvataggio.</p>
              </div>
            </div>
            <div class="p-4 rounded-lg border border-amber-200 bg-amber-50 dark:bg-amber-900/20 dark:border-amber-800/50 flex gap-3">
              <Copy class="w-5 h-5 text-amber-600 dark:text-amber-400 shrink-0 mt-0.5" />
              <div class="text-[13px] text-amber-800 dark:text-amber-200/90 leading-relaxed">
                <p>Mentre compili, il sistema controlla da solo se una fattura simile esiste già:</p>
                <ul class="mt-1 list-disc space-y-1 pl-5">
                  <li>stesso fornitore e stesso numero nello stesso esercizio;</li>
                  <li>oppure stesso importo al centesimo entro una settimana.</li>
                </ul>
                <p class="mt-1">Se trova qualcosa te lo dice con un avviso sotto le date, ma <strong>non ti blocca mai</strong>: decidi tu se è davvero un doppione o una coincidenza (una manutenzione ricorrente allo stesso importo, per esempio).</p>
                <p class="mt-1">Lo stesso avviso compare anche riaprendo una fattura in Modifica.</p>
              </div>
            </div>
          </TabsContent>

          <!-- TAB: Casi speciali -->
          <TabsContent value="speciali" class="space-y-6 text-sm text-slate-700 dark:text-slate-300">
            <section>
              <div class="flex items-center gap-2 mb-2">
                <CalendarRange class="w-4 h-4 text-slate-500" />
                <h3 class="font-bold text-slate-900 dark:text-white">La competenza: a chi tocca la spesa dopo una vendita</h3>
              </div>
              <p class="mb-2">Il riquadro «Competenza» dice a chi tocca la spesa se l'unità cambia proprietario. Si sceglie fra tre:</p>
              <ul class="mb-2 list-disc space-y-1 pl-5">
                <li><strong>Nessuna</strong>: il caso normale, ed è di serie. La spesa segue il periodo della sua voce, o della gestione.</li>
                <li><strong>Costo maturato dal … al …</strong>: un costo di un periodo, per esempio il riscaldamento da ottobre a marzo. Paga chi era proprietario in quel periodo.</li>
                <li><strong>Spesa deliberata il …</strong>: una spesa decisa dall'assemblea, per esempio i lavori del portone. Paga chi era proprietario il giorno della delibera; con le assemblee nel programma si sceglie la delibera.</li>
              </ul>
              <p>Conta quando la fattura va in un piano rate straordinario, anche su una gestione ordinaria, e nel conguaglio del rendiconto: dice chi era titolare quando il costo è maturato. Si sceglie prima: in un piano approvato non si cambia più.</p>
            </section>
            <section>
              <div class="flex items-center gap-2 mb-2">
                <History class="w-4 h-4 text-slate-500" />
                <h3 class="font-bold text-slate-900 dark:text-white">Debito di un esercizio precedente (pregresso)</h3>
              </div>
              <p class="mb-2">La spunta <strong>"Debito esercizio precedente"</strong> (si attiva anche da sola se la data documento è anteriore all'inizio della gestione scelta; senza gestione scelta no) cambia natura alla registrazione.</p>
              <p>La fattura <strong>non tocca il budget dell'anno in corso</strong> e va coperta con le risorse di allora:</p>
              <ul class="my-1 list-disc space-y-1 pl-5">
                <li>il debito patrimoniale dei saldi iniziali;</li>
                <li>la capienza della rata zero;</li>
                <li>o altri fondi.</li>
              </ul>
              <p class="mb-2">Il radar anti-duplicati ti avvisa se una fattura simile risulta già registrata.</p>
              <ul class="space-y-1.5 list-disc pl-5 mb-2">
                <li><strong>«Imponibile (senza IVA)»</strong>: scrivi la cifra senza IVA, il programma aggiunge l'IVA con la
                    percentuale accanto. Sotto, il totale del documento che registrerà.</li>
                <li>La parte <strong>non coperta</strong> dai saldi iniziali apre la finestra della nuova voce di spesa.
                    <strong>Origine dell'incarico</strong> parte vuota e la scegli tu: con l'urgenza la fattura resta da
                    ratificare in assemblea; con la delibera no.</li>
                <li><strong>Usa fondo riserva</strong>: il programma prepara la copertura dal fondo, da confermare con il
                    giroconto, come per una spesa fuori preventivo dell'anno. La voce nasce a € 0,00 e nessun piano rate la
                    chiede ai condòmini.</li>
              </ul>
              <p class="mb-2">Se una parte <strong>non è coperta</strong> dai saldi iniziali, il pannello «Competenza» chiede il <strong>periodo in cui il costo è maturato</strong>, obbligatorio e chiuso prima di questo esercizio.</p>
              <p class="mb-2">Se quella parte va in un piano rate straordinario, decide chi paga dopo una vendita: senza, la pagherebbe chi è entrato.</p>
              <p class="mb-2">Una pregressa non si modifica dopo: si storna e si registra di nuovo.</p>
            </section>
            <section>
              <div class="flex items-center gap-2 mb-2">
                <Home class="w-4 h-4 text-slate-500" />
                <h3 class="font-bold text-slate-900 dark:text-white">Spesa sul singolo immobile (Art. 63)</h3>
              </div>
              <p class="mb-2">
                La colonna <strong>"Unità"</strong> della riga, di solito su "Tutti (Spesa Comune)", permette di
                addebitare la voce a <strong>un solo immobile</strong>: è l'anticipazione ad personam — la spesa
                non pesa sui capitoli comuni né sul loro budget, ma diventa un credito del condominio verso quel
                condòmino, che la ritroverà nel suo estratto conto.
              </p>
              <p class="mb-2">
                La voce scelta resta scritta sulla riga, fuori dal preventivo comune: se l'unità è in usufrutto, la spesa va a chi dice la
                voce (sul «Proprietario» al proprietario o al nudo proprietario, sull'«Usufruttuario» all'usufruttuario). In modifica la
                riga la mostra com'è stata scelta.
              </p>
            </section>
            <section>
              <div class="flex items-center gap-2 mb-2">
                <Zap class="w-4 h-4 text-amber-500" />
                <h3 class="font-bold text-slate-900 dark:text-white">Fuori preventivo (spesa imprevista)</h3>
              </div>
              <p class="mb-2">Il pulsante <strong>"Fuori Preventivo"</strong> sulla riga serve quando la spesa <strong>non ha alcun capitolo</strong> a preventivo — la tubazione che esplode di notte.</p>
              <p class="mb-2">Il sistema crea al volo la voce fra le sopravvenienze e ti chiede la motivazione d'urgenza (Art. 1135 c.c.): quella motivazione è lo <strong>scudo legale</strong> che resta agli atti per l'assemblea.</p>
              <p>Non confonderlo con lo sforo: se il capitolo esiste ma è incapiente, lascia la riga sul capitolo e gestisci lo sforamento (scheda successiva).</p>
            </section>
          </TabsContent>

          <!-- TAB: Sforo budget -->
          <TabsContent value="sforo" class="space-y-6 text-sm text-slate-700 dark:text-slate-300">
            <section>
              <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">Quando il capitolo non basta</h3>
              <p class="mb-3">
                Se il lordo delle righe supera il residuo del capitolo, il pulsante diventa
                <strong>"Autorizza e Registra"</strong> e si apre la finestra di sforamento. Prima scegli la
                <strong>strada</strong>: nessuna è già scelta, e senza una scelta non si conferma.
              </p>
              <ul class="space-y-2 list-disc pl-5 mb-3">
                <li><strong>Lavori urgenti (art. 1135 c.c.)</strong> — la motivazione dell'urgenza è obbligatoria
                    (minimo 10 caratteri, resta agli atti). L'assemblea ratifica la spesa: nello scadenzario nascono
                    «Convocare Assemblea - Sforo Urgente» a 7 giorni e «Ratifica Assemblea - Sforo budget» a 30.</li>
                <li><strong>Spesa ordinaria oltre il preventivo: si approva con il rendiconto</strong> — per
                    un'utenza o una pulizia che costa più del previsto. La nota è facoltativa, la fattura si paga
                    come ogni spesa ordinaria, non nasce nessun compito per l'assemblea e non entra fra le proposte di ratifica.
                    Nell'elenco delle fatture ha il badge «Oltre il preventivo».</li>
                <li><strong>Dopo l'approvazione del rendiconto</strong> — il badge diventa «Approvata con il rendiconto» e la pagina della fattura
                    dice il giorno della delibera. Se annulli l'approvazione, torna «Oltre il preventivo».</li>
                <li><strong>Spesa urgente fuori preventivo e parte oltre il preventivo nella stessa fattura</strong> —
                    le due strade restano. «Lavori urgenti» ha il segno «Consigliata», ma non è già scelta: decidi tu.</li>
                <li>Con i lavori urgenti si ratifica tutta la fattura. Con la spesa ordinaria si ratifica comunque
                    la sola spesa urgente (nascono la convocazione e la ratifica) e la parte oltre il preventivo
                    si approva con il rendiconto. Nell'elenco la fattura ha tutti e due i badge.</li>
              </ul>
              <p class="mb-3">
                Con i lavori urgenti scegli anche la <strong>strategia di rientro</strong>; la spesa ordinaria
                aspetta il conguaglio del rendiconto:
              </p>
              <ol class="space-y-2 list-decimal pl-5 mb-3">
                <li><strong>Attesa conguaglio</strong> — registri lo sforo senza una rata: la differenza entra nel
                    conguaglio per persona, calcolato nel rendiconto come proposta per l'assemblea. Il programma non la chiede da solo.</li>
                <li><strong>Rata Integrativa</strong> — resta un avviso in Dashboard: emetterai in seguito un piano
                    rate «Dalle voci del preventivo» (la rata integrativa) per coprire l'eccesso.</li>
                <li><strong>Fondo di riserva</strong> — pianifichi la copertura dal fondo. Attenzione alla
                    parola: <em>pianifichi</em>. Il fondo non viene toccato alla registrazione.</li>
              </ol>
              <p class="mb-2">Con la strategia fondo, la copertura si conferma così:</p>
              <ol class="mb-2 space-y-2">
                <li class="flex gap-3">
                  <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-md bg-emerald-100 text-xs font-bold text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300">1</span>
                  <span class="pt-0.5">La fattura mostra un banner viola <strong>"Copertura in attesa di conferma"</strong>.</span>
                </li>
                <li class="flex gap-3">
                  <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-md bg-emerald-100 text-xs font-bold text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300">2</span>
                  <span class="pt-0.5">La conferma è un <strong>giroconto</strong> dal fondo alla banca, proposto già precompilato. Solo quel giroconto decurta il fondo.</span>
                </li>
                <li class="flex gap-3">
                  <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-md bg-emerald-100 text-xs font-bold text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300">3</span>
                  <span class="pt-0.5">A conferma avvenuta il banner diventa verde con il protocollo GIR e il collegamento al pagamento.</span>
                </li>
              </ol>
              <p>I dettagli sono nella guida della pagina Giroconti.</p>
            </section>
            <div class="p-4 rounded-lg border border-amber-200 bg-amber-50 dark:bg-amber-900/20 dark:border-amber-800/50 flex gap-3">
              <AlertTriangle class="w-5 h-5 text-amber-600 dark:text-amber-400 shrink-0 mt-0.5" />
              <div class="text-[13px] text-amber-800 dark:text-amber-200/90 leading-relaxed">
                Il saldo del fondo mostrato nella finestra è già <strong>al netto delle coperture promesse</strong>
                ad altre fatture e non ancora confermate: non puoi impegnare due volte gli stessi soldi.
                E se le righe contengono spese ad personam, il fondo comune non è selezionabile per costruzione.
              </div>
            </div>
          </TabsContent>

          <!-- TAB: Consigli -->
          <TabsContent value="consigli" class="space-y-6 text-sm text-slate-700 dark:text-slate-300">
            <section>
              <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">Abitudini che ti salvano in assemblea</h3>
              <ul class="space-y-3 list-disc pl-5">
                <li><strong>Causali leggibili</strong>: scrivi la causale come la leggeresti ad alta voce in
                    assemblea — è ciò che rende il libro giornale difendibile.</li>
                <li><strong>Più righe, capitoli giusti</strong>: se il documento copre lavori diversi, spezzalo
                    in righe sui rispettivi capitoli invece di caricare tutto sul più capiente. Il budget ringrazia
                    e il consuntivo pure.</li>
                <li><strong>Niente eliminazioni</strong>: una fattura registrata si corregge con lo
                    <strong>storno</strong> (nota di credito automatica) e una nuova registrazione. Se la fattura
                    ha pagamenti, una copertura confermata o sta in un piano rate che non ha ancora incassato, il
                    sistema ti indica cosa fare prima.</li>
                <li><strong>La data documento conta</strong>: anteriore all'inizio della gestione, la fattura diventa
                    pregressa da sola, e la pagina lo dice sotto la spunta. Con l'anno a cavallo (gestione dal 01/11)
                    la fattura di novembre è una spesa della gestione, non un debito di prima.</li>
                <li><strong>Una data prima dell'esercizio</strong>: la fattura si registra nell'esercizio scelto, al suo primo giorno, e il
                    documento tiene la sua data. La pagina lo dice sotto la data, con la spunta e senza: con l'ordinaria che continua dall'anno
                    prima la spunta non si mette.</li>
                <li><strong>La gestione proposta</strong>: con due gestioni ordinarie nello stesso esercizio il programma propone quella che contiene la data del documento; se la contengono tutte e due, la scegli tu.</li>
                <li><strong>L'esercizio della fattura</strong>: con l'esercizio in corso e quello terminato aperti, la riga sotto la data dice dove va la fattura.
                    <ul class="mt-1 space-y-1 list-[circle] pl-5">
                      <li>il programma propone l'esercizio della data; «Mettila nell'…» la porta nell'altro;</li>
                      <li>anche nella <strong>modifica</strong>: la fattura del 20/10/2026 messa per errore nel 2026/2027 si riporta nel 2025/2026, e le sue scritture passano lì, alla sua data;</li>
                      <li>con un pagamento registrato o dentro un piano rate non si sposta: la riga dice che cosa fare prima (stornare il pagamento, toglierla dal piano).</li>
                    </ul>
                </li>
                <li><strong>Fornitore prima di tutto</strong>: scegliendolo, scadenza, IBAN e modalità di
                    pagamento si compilano dalla sua anagrafica — correggili lì se sbagliati, non a ogni fattura.</li>
              </ul>
            </section>
          </TabsContent>
        </Tabs>
      </div>
    </SheetContent>
  </Sheet>
</template>
