<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { Sheet, SheetContent, SheetHeader, SheetTitle, SheetDescription } from '@/components/ui/sheet';
import { Settings2, BookOpen, ChevronRight, FolderTree, Calculator, Printer, Layers, Receipt, ArrowUpDown, AlertTriangle, Wallet, Gauge, TrendingUp } from 'lucide-vue-next';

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
              <Layers class="w-6 h-6" />
            </div>
            <SheetTitle class="text-2xl font-extrabold tracking-tight">Guida: operazioni e struttura</SheetTitle>
          </div>
          <SheetDescription class="text-base text-slate-600 dark:text-slate-400">
            Come strutturare il piano dei conti, leggere i tre numeri di ogni voce — preventivo, coperto e speso — e associare le tabelle millesimali.
          </SheetDescription>
        </SheetHeader>

        <div class="space-y-8 text-sm text-slate-700 dark:text-slate-300">

          <!-- Struttura ad Albero -->
          <section>
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2">
              <FolderTree class="w-5 h-5 text-indigo-500" /> Struttura ad albero
            </h3>
            <p class="mb-3">
              Le spese si organizzano gerarchicamente: un <strong>capitolo</strong> raccoglie più <strong>sottoconti</strong>. Questo dà precisione ai bilanci e ai riparti.
            </p>
            <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800">
              <ul class="space-y-3">
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span><strong>Creare le voci:</strong> clicca su "Aggiungi voce". Per creare un sottoconto dipendente da una voce principale, seleziona quella voce nel campo <em>Capitolo padre</em>. L'importo si scrive senza il segno, anche per un affitto o un canone: lo decide il <em>Tipo di movimento</em>, «Spesa (uscita)» o «Entrata», e le entrate si sottraggono alle spese.</span>
                </li>
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span><strong>Codice:</strong> facoltativo, unico nel piano.</span>
                </li>
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span><strong>La gestione:</strong> ogni gestione ha un solo piano dei conti. Dalla modifica del piano dei conti puoi spostarlo su una gestione che non ne ha, finché nessun piano rate chiede le sue voci: se uno le chiede, il messaggio dice quale e che cosa fare prima.</span>
                </li>
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span><strong>Due livelli, non tre:</strong> il capitolo raggruppa, il sottoconto porta l'importo e la tabella millesimale. Come <em>capitolo padre</em> si può scegliere solo una voce di primo livello — un sottoconto non può averne altri sotto di sé.</span>
                </li>
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span>Se aggiornando da una versione precedente trovi una voce con un <strong>triangolo ambra</strong>, è finita al terzo livello quando era ancora possibile: finché resta lì, un piano rate generato includendo tutte le voci <strong>non la addebita</strong>.</span>
                </li>
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span>Spostala sotto un capitolo di primo livello. Per trovarle tutte: <code class="break-all text-xs">php artisan kondomanager:verifica-struttura-conti</code>.</span>
                </li>
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span><strong>Due blocchi distinti:</strong> in alto (icona lucchetto) le spese del <em>preventivo deliberato</em>; sotto (icona arancione) le <em>sopravvenienze e imprevisti</em>, cioè le spese nate fuori preventivo durante la gestione. Le seconde non hanno un preventivo per definizione: nella colonna Preventivo mostrano un trattino, non zero.</span>
                </li>
              </ul>
            </div>
          </section>

          <!-- Il tipo del capitolo -->
          <section data-testid="guida-tipo-del-capitolo">
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2">
              <FolderTree class="w-5 h-5 text-amber-500" /> Il tipo del capitolo
            </h3>
            <ul class="space-y-2 text-[13px] text-slate-600 dark:text-slate-400">
              <li class="flex gap-2">
                <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                <span><strong>La regola</strong>: un capitolo non cambia tipo finché ha sotto voci del suo tipo; spostale prima fuori dal capitolo.</span>
              </li>
              <li class="flex gap-2">
                <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                <span><strong>Esempio</strong>: «Manutenzione» con Ascensore e Caldaia di spesa non diventa «Entrata».</span>
              </li>
              <li class="flex gap-2">
                <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                <span><strong>Già al contrario</strong>: il piano dei conti li nomina in un riquadro; «correggi» apre il capitolo, si sceglie «Spesa (uscita)» e si salva.</span>
              </li>
              <li class="flex gap-2">
                <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                <span><strong>Con un piano approvato</strong> che lo tiene, prima il piano torna in bozza.</span>
              </li>
            </ul>
          </section>

          <!-- I TRE NUMERI -->
          <section>
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2">
              <Calculator class="w-5 h-5 text-amber-500" /> I tre numeri di ogni voce
            </h3>
            <p class="mb-4 text-[13px] leading-relaxed">
              Su ogni riga trovi tre grandezze che rispondono a tre domande diverse. Confonderle è l'errore più comune, perché possono divergere fra loro pur essendo tutte corrette.
            </p>

            <div class="space-y-3">
              <div class="p-4 bg-white dark:bg-slate-900 rounded-lg border shadow-sm">
                <h4 class="font-bold text-slate-800 dark:text-slate-200 mb-1">Preventivo — «quanto avevo previsto»</h4>
                <p class="text-[13px] text-slate-600 dark:text-slate-400">L'importo deliberato per quella voce, <strong>IVA inclusa</strong>: il consuntivo con cui viene confrontato somma il lordo delle fatture, quindi un preventivo scritto al netto risulterebbe sforato appena registrata la prima spesa.</p>
                <p class="mt-2 text-[13px] text-slate-600 dark:text-slate-400">Il budget inserito nei sottoconti risale e si somma sul capitolo padre. Si modifica selezionando la voce e usando "Modifica" nel pannello di destra.</p>
                <p class="mt-3 text-[13px] text-slate-600 dark:text-slate-400">Il capitolo padre, il tipo, la tabella e le percentuali non si cambiano finché il piano non torna in bozza dalla sua pagina, in questi casi:</p>
                <ul class="mt-1 list-disc space-y-1 pl-5 text-[13px] text-slate-600 dark:text-slate-400">
                  <li>la voce, o un capitolo sopra di lei, è in un piano rate approvato;</li>
                  <li>un piano straordinario approvato finanzia una spesa fuori preventivo registrata sulla voce o su un capitolo sopra di lei;</li>
                  <li>un piano straordinario approvato finanzia la copertura di una spesa pregressa sulla voce.</li>
                </ul>
                <p class="mt-2 text-[13px] text-slate-600 dark:text-slate-400">Lo stesso vale per un capitolo che un piano approvato tiene: non torna voce, e sotto di lui non si aggiungono né si spostano voci. La scheda lo dice.</p>
                <p class="mt-2 text-[13px] text-slate-600 dark:text-slate-400" data-testid="guida-importo-sale"><!-- prova: resources/js/components/gestionale/pianiDeiConti/conti/ModalModificaConto.vue «data-testid="importo-sale"» -->L'importo, invece, <strong>può salire</strong> se il piano tiene la voce con la sua cifra (vedi «La voce sale»). Se la tiene attraverso un capitolo, o è un piano straordinario, l'importo resta fermo come il resto.</p>

                <!-- «Da quando valgono?» (Coda 956): a schema, ogni riga con il codice che la prova. -->
                <p class="mt-3 text-[13px] text-slate-600 dark:text-slate-400" data-testid="guida-da-quando">Se la voce ha già spese in un esercizio fatto:</p>
                <ul class="mt-1 list-disc space-y-1 pl-5 text-[13px] text-slate-600 dark:text-slate-400">
                  <li><!-- prova: app/Services/Gestionale/MillesimiConIlTerminato.php:825 «Da quando vale la nuova divisione di» -->Se cambi le tabelle o le percentuali di una voce e un esercizio già fatto ha spese su quella voce, la finestra chiede da quando vale la nuova divisione: «Dal 2027» o «Anche per il 2026».</li>
                  <li><!-- prova: app/Http/Controllers/Gestionale/PianiConti/Conti/ContoController.php:215 «MillesimiConIlTerminato::apri» -->Vale per le quattro strade: aggiungere, cambiare e togliere una tabella dalla voce, e la scheda «Modifica».</li>
                  <li><!-- prova: app/Services/Subentro/AnteprimaPassaggio.php:2959 «Gli anni già fatti non cambiano» -->Lo spostamento di una voce sull'usufruttuario vale per i piani che verranno: gli anni già fatti si dividono come prima.</li>
                  <li><!-- prova: resources/js/pages/gestionale/pianiDeiConti/conti/ContiNew.vue:794 «conti.usa-anche» -->Sopra la scheda della voce una frase dice la divisione di prima e quella di adesso, e «Usa questi anche per il 2026» la estende all'anno fatto.</li>
                </ul>
                <!-- Decisioni 1138 e 1140 (1.13.0-beta.2). -->
                <p class="mt-3 text-[13px] text-slate-600 dark:text-slate-400" data-testid="guida-importo-fermo">Nella pagina di un esercizio terminato il preventivo è fermato all'apertura dell'esercizio dopo:</p>
                <ul class="mt-1 list-disc space-y-1 pl-5 text-[13px] text-slate-600 dark:text-slate-400">
                  <li><!-- prova: resources/js/components/gestionale/pianiDeiConti/conti/ModalModificaConto.vue:625 «data-testid="importo-fermo"» -->in «Modifica» l'importo è spento, con la ragione sotto; per esempio Pulizie a € 1.200,00 nel 2026 terminato non passa a € 1.300,00 da lì: si cambia dalla pagina dell'esercizio in corso;</li>
                  <li>una voce non diventa capitolo, perché porterebbe a € 0,00 il preventivo dell'esercizio in corso; un capitolo può tornare voce;</li>
                  <li><!-- prova: resources/js/components/gestionale/pianiDeiConti/conti/ModalNuovoConto.vue:343 «La voce nasce a € 0,00.» -->una voce nuova nasce a € 0,00.</li>
                </ul>
              </div>

              <div class="p-4 bg-white dark:bg-slate-900 rounded-lg border shadow-sm">
                <h4 class="font-bold text-slate-800 dark:text-slate-200 mb-1">Coperto da piano rate — «quanto ho chiesto ai condòmini»</h4>
                <p class="text-[13px] text-slate-600 dark:text-slate-400">
                  È la barra colorata sotto la voce. Indica la quota di preventivo già inserita in un piano rate (in bozza o approvato). <strong>Non è la spesa sostenuta</strong>: una voce può essere coperta al 100% senza che sia uscito un euro, e viceversa.
                </p>
              </div>

              <div class="p-4 bg-white dark:bg-slate-900 rounded-lg border shadow-sm">
                <h4 class="font-bold text-slate-800 dark:text-slate-200 mb-1">Consuntivo — «quanto ho speso davvero»</h4>
                <div class="overflow-hidden rounded-xl border border-slate-200 dark:border-slate-800 text-[13px] text-slate-600 dark:text-slate-400">
                    <div class="border-b border-slate-100 p-3 last:border-b-0 dark:border-slate-800">
                      <p class="font-semibold text-slate-900 dark:text-white">Dentro il consuntivo</p>
                      <p class="mt-1">Comprende le <strong>fatture registrate</strong> — anche quelle non ancora pagate, perché il costo è di competenza dal momento della registrazione — e le <strong>regolazioni immediate</strong>.</p>
                      <p class="mt-1">Le note di credito scomputano, gli storni azzerano.</p>
                      <p class="mt-1">Ci sono anche le commissioni dei pagamenti, sulla voce scelta.</p>
                    </div>
                    <div class="border-b border-slate-100 p-3 last:border-b-0 dark:border-slate-800">
                      <p class="font-semibold text-slate-900 dark:text-white">Fuori dal consuntivo</p>
                      <p class="mt-1">Restano fuori le fatture contestate, le spese addebitate a singole unità e le commissioni registrate senza voce.</p>
                    </div>
                    <div class="border-b border-slate-100 p-3 last:border-b-0 dark:border-slate-800">
                      <p class="font-semibold text-slate-900 dark:text-white">Su una voce di entrata</p>
                      <p class="mt-1">La colonna dice l'incassato: l'affitto dell'antenna, gli interessi, registrati con «Altro incasso», nella pagina degli incassi.</p>
                      <p class="mt-1">Se sulla voce ci sono spese registrate prima, la colonna dice il consuntivo, come prima.</p>
                    </div>
                </div>
                <p class="mt-2 text-[13px] text-slate-600 dark:text-slate-400">Un trattino significa che su quella voce non è ancora stato speso nulla.</p>
              </div>
            </div>

            <div class="mt-4 p-4 rounded-lg bg-amber-50 dark:bg-amber-900/20 border border-amber-100 dark:border-amber-800 text-[13px]">
              <p class="font-bold text-amber-900 dark:text-amber-200 mb-2">Cosa significa quando divergono</p>
              <ul class="space-y-1.5 text-amber-900/90 dark:text-amber-200/90">
                <li><strong>Consuntivo maggiore del Preventivo</strong> → sforo. L'importo compare in rosso con un triangolo di allarme; passando il mouse leggi di quanto.</li>
                <li><strong>Coperto minore del Preventivo</strong> → una parte del budget non è ancora stata chiesta ai condòmini. Va emesso un piano rate, o quella spesa resterà senza copertura.</li>
                <li><strong>Consuntivo maggiore del Coperto</strong> → hai speso più di quanto hai richiesto: è la situazione che mette sotto pressione la cassa, anche quando il preventivo formalmente regge.</li>
              </ul>
            </div>

            <div class="mt-3 p-4 rounded-lg bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-800 text-[13px]">
              <p class="font-bold text-slate-800 dark:text-slate-200 mb-1">In testata, gli stessi tre numeri per l'intero piano</p>
              <p class="text-slate-600 dark:text-slate-400">
                <strong>Preventivo</strong> è il totale deliberato delle voci di spesa e non cresce quando si sfora; con voci di entrata accanto compare <strong>Entrate</strong>, il loro totale, e passandoci sopra il mouse leggi quanto resta da ripartire; <strong>Consuntivo</strong> è la spesa complessiva; <strong>Sopravvenienze</strong> raccoglie a parte le voci nate fuori preventivo.
              </p>
            </div>
          </section>

          <!-- DRILL-DOWN -->
          <section>
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2">
              <Receipt class="w-5 h-5 text-emerald-500" /> Da dove arriva il consuntivo
            </h3>
            <p class="mb-3 text-[13px] leading-relaxed">
              Il totale dice <em>quanto</em>; cliccandolo scopri <em>per colpa di cosa</em>. Si apre l'elenco dei movimenti che lo compongono — data, causale, tipo e importo — e da ogni riga raggiungi la scrittura corrispondente nel Libro Giornale.
            </p>
            <div class="p-4 bg-white dark:bg-slate-900 rounded-lg border shadow-sm text-[13px] text-slate-600 dark:text-slate-400 space-y-2">
              <p>
                Gli <strong>storni compaiono con importo negativo</strong> invece di essere nascosti: fanno parte della storia che spiega il totale, e senza di loro il conto non tornerebbe.
              </p>
              <p>
                Su voci con moltissimi movimenti l'elenco mostra i più recenti e lo dichiara: il totale in alto resta comunque quello completo della voce. Per l'elenco integrale usa il Libro Giornale.
              </p>
            </div>
          </section>

          <!-- Coda 962 (decisioni 1351 e 1352): la voce sale, e il preventivo del nuovo anno si riprende dalle spese. -->
          <section data-testid="guida-la-voce-sale">
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2">
              <TrendingUp class="w-5 h-5 text-emerald-500" /> La voce sale
            </h3>
            <p class="mb-3 text-[13px] leading-relaxed">
              L'assemblea alza un preventivo quando le rate sono già state emesse. Il programma non ti chiede di disfare il piano: la voce sale e il piano resta com'è.
            </p>
            <ul class="list-disc list-inside space-y-1.5 text-[13px] text-slate-600 dark:text-slate-400 pl-2">
              <li><!-- prova: tests/Feature/Gestionale/Beta3_113LaVoceSaleEDifferenzaTest.php «La voce sale»: dalla scheda -->Pulizie da € 1.230,00 a € 1.336,20: l'importo si scrive anche con le rate emesse, e nessuna rata cambia.</li>
              <li>Non scende sotto quanto chiedono le rate: Luce resta a € 1.200,00 anche se le spese dell'anno prima sono state € 1.150,00.</li>
              <li>I € 106,20 in più si chiedono dopo, con «Prepara il piano della differenza» (qui sotto).</li>
              <li>Una voce che il piano tiene attraverso un capitolo, o in un piano straordinario, non sale: resta ferma come prima.</li>
            </ul>
          </section>

          <section data-testid="guida-riprendi-dalle-spese">
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2">
              <TrendingUp class="w-5 h-5 text-indigo-500" /> Riprendi dalle spese e piano della differenza
            </h3>
            <p class="mb-3 text-[13px] leading-relaxed">
              Nell'esercizio in corso, se quello prima ha delle spese, sopra l'elenco compare «Riprendi dalle spese del 2025»: il preventivo parte da ciò che si è speso.
            </p>
            <ul class="list-disc list-inside space-y-1.5 text-[13px] text-slate-600 dark:text-slate-400 pl-2">
              <li><!-- prova: resources/js/lib/gestionale/esercizi/riprendiDalleSpese.test.ts «+2 %» -->Scrivi un aumento per tutte le voci, per esempio 2 %: una voce con € 1.310,00 di spese passa a € 1.336,20. Ogni cifra si può cambiare a mano.</li>
              <li>Una voce senza spese resta com'è. Le voci tecniche, le entrate e le straordinarie non ci sono.</li>
              <li>Le voci con le rate già emesse hanno un lucchetto: salgono, non scendono sotto quanto chiedono le rate.</li>
              <li>Salvi una volta sola: nel registro delle modifiche c'è un gesto, con il prima e il dopo di ogni voce e la nota che scrivi.</li>
              <li><!-- prova: tests/Feature/Gestionale/Beta3_113LaVoceSaleEDifferenzaTest.php «il piano della differenza: € 215,60» -->Se il preventivo sale su voci con le rate emesse, sopra l'elenco compare «Prepara il piano della differenza»: crea un piano sulle rate non ancora emesse, alle stesse scadenze, per esempio € 215,60 in 9 rate. Nasce da approvare, come gli altri.</li>
            </ul>
          </section>

          <!-- ORDINAMENTO -->
          <section>
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2">
              <ArrowUpDown class="w-5 h-5 text-indigo-500" /> Ordinare l'elenco
            </h3>
            <p class="mb-3 text-[13px] leading-relaxed">
              Sopra l'elenco, accanto a "Voce di spesa", puoi scegliere se ordinare per <strong>Nome</strong> o per <strong>Codice</strong>. Il selettore compare solo se hai assegnato un codice ad almeno una voce.
            </p>
            <ul class="list-disc list-inside space-y-1.5 text-[13px] text-slate-600 dark:text-slate-400 pl-2">
              <li>L'ordinamento per codice è <strong>naturale</strong>: <code>A.2</code> viene prima di <code>A.10</code>, e <code>999</code> prima di <code>1020</code>.</li>
              <li>Le voci <strong>senza codice finiscono in fondo</strong>, raggruppate e ordinate per nome fra loro.</li>
              <li>I capitoli restano in cima al proprio livello: è la struttura dell'albero, non una preferenza.</li>
              <li>La scelta viene ricordata, ed <strong>è la stessa che userà la stampa</strong> "Distinta base".</li>
            </ul>
          </section>

          <!-- Tabelle Millesimali -->
          <section>
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2">
              <Settings2 class="w-5 h-5 text-emerald-500" /> Associazione tabelle
            </h3>
            <p class="mb-3 text-[13px] leading-relaxed">
              L'associazione della tabella millesimale alla voce di spesa è il motore di tutto il gestionale. Senza, il sistema non sa come ripartire la spesa.
            </p>
            <div class="space-y-4">
              <div class="p-4 bg-white dark:bg-slate-900 rounded-lg border shadow-sm">
                <h4 class="font-bold text-slate-800 dark:text-slate-200 mb-1">Come si associa</h4>
                <p class="text-[13px] text-slate-600 dark:text-slate-400">
                  Seleziona la voce foglia dall'albero di sinistra, poi "Aggiungi" nel pannello di destra. Scegli la tabella e assegnale un coefficiente, anche con due decimali: «33,33» o «33.33». «Associa» si accende quando c'è la tabella e i conti tornano.
                </p>
              </div>

              <div class="p-4 bg-white dark:bg-slate-900 rounded-lg border shadow-sm">
                <h4 class="font-bold text-slate-800 dark:text-slate-200 mb-1">La regola del residuo (100%)</h4>
                <p class="text-[13px] text-slate-600 dark:text-slate-400">
                  Una spesa non deve essere coperta da una sola tabella: puoi associare "Manutenzione" alla Tabella Scala A al 50% e alla Scala B al restante 50%. Il sistema mostra sempre il residuo disponibile.
                </p>
              </div>

              <!-- Coda 1016 (decisioni 1275 e 1276). -->
              <div class="p-4 bg-white dark:bg-slate-900 rounded-lg border shadow-sm" data-testid="guida-tabella-con-alcune-unita">
                <h4 class="font-bold text-slate-800 dark:text-slate-200 mb-1">Una spesa che serve solo ad alcune unità</h4>
                <ul class="list-disc space-y-1 pl-5 text-[13px] text-slate-600 dark:text-slate-400">
                  <li>Nel menu «Tabella millesimale» della voce, ultima riga: «Una tabella con alcune unità».</li>
                  <li>Scegli le unità (con le scorciatoie «Tutte», «Palazzina …», «Scala …»), poi i loro millesimi o «In parti uguali».</li>
                  <li>Vedi subito quanto paga ognuno; «Riporta a 1000» fa tornare il totale a 1000.</li>
                  <li>«Crea e usa»: la tabella nasce e la voce la usa, senza perdere ciò che avevi scritto.</li>
                  <li>Se esiste già una tabella uguale, ti propone di usare quella.</li>
                </ul>
              </div>

              <div class="p-4 bg-white dark:bg-slate-900 rounded-lg border shadow-sm">
                <h4 class="font-bold text-slate-800 dark:text-slate-200 mb-1 flex items-center gap-1.5">
                  <AlertTriangle class="w-4 h-4 text-amber-500" /> Quando la ripartizione è bloccata
                </h4>
                <p class="text-[13px] text-slate-600 dark:text-slate-400">Le tabelle e le percentuali non si possono più modificare in questi casi:</p>
                <ul class="mt-1 list-disc space-y-1 pl-5 text-[13px] text-slate-600 dark:text-slate-400">
                  <li>la voce, o un capitolo sopra di lei, è in un piano rate approvato;</li>
                  <li>un piano straordinario approvato finanzia una spesa fuori preventivo registrata sulla voce o su un capitolo sopra di lei;</li>
                  <li>un piano straordinario approvato finanzia la copertura di una spesa pregressa sulla voce.</li>
                </ul>
                <p class="mt-2 text-[13px] text-slate-600 dark:text-slate-400">Cambiarle renderebbe i riparti del piano diversi da quelli approvati.</p>
                <p class="mt-2 text-[13px] text-slate-600 dark:text-slate-400">Per intervenire occorre prima riportare il piano in bozza dalla sua pagina; con delle rate emesse, prima vanno annullate le emissioni.</p>
              </div>
            </div>

            <div class="mt-4 p-4 rounded-lg bg-blue-50 dark:bg-blue-900/20 border border-blue-100 dark:border-blue-800 flex gap-3 text-[13px]">
              <BookOpen class="w-5 h-5 text-blue-500 shrink-0" />
              <div>
                <strong>Ripartizione ruoli (cascata):</strong> durante l'associazione ti verrà chiesto quali quote assegnare a inquilino, usufruttuario o proprietario.
                Per chi paga quando il ruolo della voce manca (la catena dei ruoli) consulta la guida <em>Ruoli e usufrutto</em> nel menu Guide.
              </div>
            </div>
          </section>

          <!-- Letture di fine anno -->
          <section>
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2">
              <Gauge class="w-5 h-5 text-indigo-500" /> Le letture di fine anno
            </h3>
            <p class="mb-3 text-[13px] leading-relaxed">
              Per una voce divisa fra più tabelle con i sottocontatori (l'energia elettrica fra ascensore, impianto termico e luci delle scale).
            </p>
            <ul class="list-disc list-inside space-y-1.5 text-[13px] text-slate-600 dark:text-slate-400 pl-2">
              <li><strong>Dove:</strong> nel dettaglio della voce, il riquadro «Le letture di fine anno».</li>
              <li><strong>Che cosa si scrive:</strong> per il contatore generale e per ogni tabella, la lettura iniziale e quella finale. In alternativa, per una tabella, la percentuale; al più una tabella «per differenza».</li>
              <li><strong>Il consumo:</strong> lo calcola il programma, finale meno iniziale. La spesa si divide sui consumi.</li>
              <li><strong>Hai già il consumo?</strong> Scrivi 0 come iniziale e il consumo come finale. Lo stesso se il contatore è stato sostituito durante l'anno: il consumo lo sommi tu.</li>
              <li><strong>L'anno dopo:</strong> per la stessa voce e tabella, come iniziale trovi già la finale salvata nell'esercizio di prima; la puoi cambiare. Non compare se allora l'iniziale era 0 o mancava.</li>
              <li><strong>Esempio:</strong> generale da 40.000 a 50.000 kWh (consumo 10.000), ascensore da 12.000 a 17.000 (5.000), impianto termico da 3.000 a 5.000 (2.000), luci per differenza (3.000): 50 %, 20 %, 30 %.</li>
              <li><strong>Letture senza iniziale:</strong> quelle salvate prima si calcolano come prima, il numero scritto vale come consumo. Il riquadro lo dice.</li>
              <li><strong>Che cosa cambia:</strong> il conguaglio divide la spesa con queste percentuali; le rate del preventivo restano.</li>
              <li><!-- prova: app/Http/Controllers/Gestionale/PianiConti/Conti/LettureDiFineAnnoController.php:37 «statoChiusoAllaScrittura» --><strong>Con il piano approvato:</strong> si scrivono lo stesso, anche nell'esercizio terminato. In un esercizio approvato o bloccato no: si leggono soltanto.</li>
              <li><strong>Dove si vede:</strong> nella scheda «Controlli» del conguaglio, con quanto si sposta fra le tabelle.</li>
            </ul>
          </section>

          <!-- SFORI -->
          <section>
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2">
              <Wallet class="w-5 h-5 text-amber-500" /> Quando una voce va in sforo
            </h3>
            <p class="mb-3 text-[13px] leading-relaxed">
              Selezionando la voce, il riquadro "Gestione sfori budget" mostra come hai deciso di rientrare. Ogni strategia porta un'etichetta esplicita:
            </p>
            <ul class="list-disc list-inside space-y-1.5 text-[13px] text-slate-600 dark:text-slate-400 pl-2">
              <li><strong>Coperto da fondo</strong> — l'eccedenza attinge al fondo di riserva.</li>
              <li><strong>A consuntivo</strong> — la differenza entra nel conguaglio per persona, calcolato nel rendiconto come proposta per l'assemblea.</li>
              <li><strong>Da coprire con rata integrativa</strong> — serve una nuova emissione. Solo in questo caso compare il collegamento <em>"Crea il piano rate"</em>, che apre la creazione con gestione e tipo già impostati: negli altri due una rata non sarebbe la risposta.</li>
              <li><!-- prova: resources/js/components/gestionale/pianiDeiConti/conti/DettaglioConto.vue:593 «sforo-piano-spento» --><strong>Nella pagina di un esercizio terminato, approvato o bloccato</strong> il collegamento non c'è: i piani rate si creano nell'anno in corso, e la riga lo dice.</li>
            </ul>
          </section>

          <!-- Stampe -->
          <section>
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2">
              <Printer class="w-5 h-5 text-indigo-500" /> Stampe disponibili
            </h3>
            <p class="text-[13px] leading-relaxed mb-2">
              Dal menu "Stampe" in alto a destra:
            </p>
            <ul class="list-disc list-inside space-y-1 text-[13px] text-slate-600 dark:text-slate-400 pl-2">
              <li><strong>Distinta base:</strong> il riepilogo delle voci con i relativi preventivi. Rispetta l'ordinamento scelto a schermo, nome o codice. Se il piano ha voci di entrata, le mette sotto il loro titolo, senza il meno, e chiude con il totale delle spese, le entrate e la somma da ripartire.</li>
              <li><strong>Ripartizione spese:</strong> proietta come i preventivi verranno suddivisi per singola unità, con una riga per ogni persona dell'unità e il totale dell'unità accanto — il documento da portare in assemblea per la delibera. Si stampa anche con il piano in bozza.</li>
            </ul>
          </section>

        </div>
      </div>
    </SheetContent>
  </Sheet>
</template>
