<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La guida delle tabelle millesimali, a schede: la stessa per l'elenco, «Nuova tabella» e «Modifica», che la aprono ognuna sulla scheda che serve lì.
 *
 * - «L'elenco»: quale strada scegliere per una tabella nuova, il menu della riga, che cosa dicono le colonne;
 * - «Crearne una»: «Duplica», «Con alcune unità», «Riporta a 1000» e «Nuova tabella», ognuna con che cosa fa e un caso con le cifre;
 * - «Tipi e misure»: le unità di misura e le tipologie;
 * - «Assemblee»: la tabella di un gruppo.
 *
 * Ogni voce porta la riga di codice che la prova (`prova: file:riga «testo»`): `TabelleGuideConAlcuneUnita.test.ts` controlla che la riga la contenga ancora.
 */
import { Sheet, SheetContent, SheetHeader, SheetTitle, SheetDescription } from '@/components/ui/sheet';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Check, ChevronRight, Copy, Info, ListChecks, MoreHorizontal, Plus, Scale, Table, TableProperties, UsersRound, X } from 'lucide-vue-next';

withDefaults(defineProps<{
    open: boolean;
    /** La scheda su cui si apre: quella che serve alla pagina. */
    scheda?: 'elenco' | 'crearne' | 'tipi' | 'assemblee';
}>(), { scheda: 'elenco' });

defineEmits(['update:open']);
</script>

<template>
  <Sheet :open="open" @update:open="$emit('update:open', $event)">
    <SheetContent class="sm:max-w-2xl overflow-y-auto w-full sm:w-[600px] p-0">
      <div class="px-6 py-8">
        <SheetHeader class="mb-6">
          <div class="flex items-center gap-3 mb-2">
            <div class="p-2 bg-indigo-100 text-indigo-700 rounded-lg dark:bg-indigo-900 dark:text-indigo-300">
              <Table class="w-6 h-6" />
            </div>
            <SheetTitle class="text-2xl font-extrabold tracking-tight">Guida: tabelle millesimali</SheetTitle>
          </div>
          <SheetDescription class="text-base text-slate-600 dark:text-slate-400">
            Una tabella dice quanto pesa ogni unità. Ogni voce di spesa ne usa una o più, e da lì esce quanto paga ognuno.
          </SheetDescription>
        </SheetHeader>

        <Tabs :default-value="scheda" class="w-full">
          <TabsList class="mb-6 grid h-auto w-full grid-cols-2 sm:grid-cols-4">
            <TabsTrigger value="elenco">L'elenco</TabsTrigger>
            <TabsTrigger value="crearne">Crearne una</TabsTrigger>
            <TabsTrigger value="tipi">Tipi e misure</TabsTrigger>
            <TabsTrigger value="assemblee">Assemblee</TabsTrigger>
          </TabsList>

          <!-- ── L'ELENCO ─────────────────────────────────────────────── -->
          <TabsContent value="elenco" class="space-y-7 text-sm text-slate-700 dark:text-slate-300">
            <section data-testid="guida-quale-strada">
              <h3 class="mb-3 flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100"><ListChecks class="h-4 w-4 text-indigo-600 dark:text-indigo-400" /> Ti serve una tabella: quale strada?</h3>
              <div class="space-y-3">
              <div class="rounded-xl border border-slate-200 p-4 dark:border-slate-800">
                <!-- prova: resources/js/components/gestionale/tabelle/DataTableToolbar.vue:91 «<span>Nuova tabella</span>» -->
                <h4 class="flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100"><Plus class="h-4 w-4 text-indigo-600 dark:text-indigo-400" /> Nuova tabella</h4>
                <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">Il pulsante nero, in alto a destra</p>
                <dl class="mt-2 grid grid-cols-[auto_minmax(0,1fr)] gap-x-3 gap-y-1">
                  <dt class="font-medium text-slate-900 dark:text-slate-100">Quando</dt><dd>parti da zero</dd>
                  <dt class="font-medium text-slate-900 dark:text-slate-100">Nasce</dt><dd>vuota: i valori li scrivi o li incolli tu</dd>
                  <dt class="font-medium text-slate-900 dark:text-slate-100">Per esempio</dt><dd>la tabella dell'ascensore che il tecnico ti ha appena consegnato</dd>
                </dl>
              </div>
              <div class="rounded-xl border border-slate-200 p-4 dark:border-slate-800">
                <!-- prova: resources/js/components/gestionale/tabelle/DataTableRowActions.vue:119 «data-test="duplica-voce"» -->
                <h4 class="flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100"><Copy class="h-4 w-4 text-indigo-600 dark:text-indigo-400" /> Duplica</h4>
                <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">Nel menu della riga, i tre puntini</p>
                <dl class="mt-2 grid grid-cols-[auto_minmax(0,1fr)] gap-x-3 gap-y-1">
                  <dt class="font-medium text-slate-900 dark:text-slate-100">Quando</dt><dd>te ne serve una quasi uguale a una che c'è già</dd>
                  <dt class="font-medium text-slate-900 dark:text-slate-100">Nasce</dt><dd>con tutte le unità e tutti i valori di quella, da ritoccare</dd>
                  <dt class="font-medium text-slate-900 dark:text-slate-100">Per esempio</dt><dd>il riscaldamento va come «Proprietà generale», ma il negozio non ha i radiatori</dd>
                </dl>
              </div>
              <div class="rounded-xl border border-slate-200 p-4 dark:border-slate-800">
                <!-- prova: resources/js/components/gestionale/tabelle/DataTableToolbar.vue:82 «<span>Con alcune unità</span>» -->
                <h4 class="flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100"><UsersRound class="h-4 w-4 text-indigo-600 dark:text-indigo-400" /> Con alcune unità</h4>
                <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">Il pulsante accanto a «Nuova tabella»</p>
                <dl class="mt-2 grid grid-cols-[auto_minmax(0,1fr)] gap-x-3 gap-y-1">
                  <dt class="font-medium text-slate-900 dark:text-slate-100">Quando</dt><dd>la spesa serve solo ad alcune unità</dd>
                  <dt class="font-medium text-slate-900 dark:text-slate-100">Nasce</dt><dd>con le sole unità che spunti, e i valori già calcolati</dd>
                  <dt class="font-medium text-slate-900 dark:text-slate-100">Per esempio</dt><dd>si rifà il tetto dei box, e pagano solo Box A e Box C</dd>
                </dl>
              </div>
              </div>
            </section>

            <section data-testid="guida-menu-della-riga">
              <h3 class="mb-3 flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100"><MoreHorizontal class="h-4 w-4 text-indigo-600 dark:text-indigo-400" /> Il menu della riga</h3>
              <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                <ul class="space-y-2">
                  <li class="flex gap-2"><!-- prova: resources/js/components/gestionale/tabelle/DataTableRowActions.vue:98 «gestionale.tabelle.quote.index» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-indigo-500" /><span><strong>Millesimi:</strong> apre i valori di ogni unità. Ci arrivi anche cliccando il nome della tabella.</span></li>
                  <li class="flex gap-2"><!-- prova: resources/js/components/gestionale/tabelle/DataTableRowActions.vue:110 «gestionale.tabelle.edit» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-indigo-500" /><span><strong>Modifica:</strong> cambia nome, tipo, unità di misura, decimali e descrizione. I valori si cambiano da «Millesimi».</span></li>
                  <li class="flex gap-2"><!-- prova: resources/js/components/gestionale/tabelle/DataTableRowActions.vue:31 «handleDuplica» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-indigo-500" /><span><strong>Duplica:</strong> fa una copia con un altro nome. I particolari sono in «Crearne una».</span></li>
                  <li class="flex gap-2"><!-- prova: app/Http/Controllers/Gestionale/Tabelle/TabellaController.php:292 «la tabella è associata ad una o più voci di spesa» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-indigo-500" /><span><strong>Elimina:</strong> si ferma se una voce di spesa la usa, se l'ha usata un'assemblea, o se un anno già finito è stato diviso con lei.</span></li>
                  <li class="flex gap-2"><!-- prova: resources/js/components/gestionale/tabelle/DataTableRowActions.vue:38 «Permission.EDIT_CONDOMINI» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-indigo-500" /><span>Senza il permesso «Modifica condomini» vedi l'elenco e i millesimi, ma non i pulsanti per cambiarli.</span></li>
                </ul>
              </div>
            </section>

            <section data-testid="guida-colonne">
              <h3 class="mb-3 flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100"><TableProperties class="h-4 w-4 text-indigo-600 dark:text-indigo-400" /> Che cosa dicono le colonne</h3>
              <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                <ul class="space-y-2">
                  <li class="flex gap-2"><!-- prova: resources/js/components/gestionale/tabelle/columns.ts:147 «isInUso ? 'In uso' : 'Orfana'» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-indigo-500" /><span><strong>In uso:</strong> almeno una voce di spesa divide con questa tabella.</span></li>
                  <li class="flex gap-2"><!-- prova: resources/js/components/gestionale/tabelle/columns.ts:136 «const isInUso = contiCount > 0» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-indigo-500" /><span><strong>Orfana:</strong> nessuna voce la usa. Una copia appena fatta nasce così: per usarla, la scegli in una voce del piano dei conti.</span></li>
                  <li class="flex gap-2"><!-- prova: resources/js/components/gestionale/tabelle/columns.ts:120 «title: 'Unità Associate'» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-indigo-500" /><span><strong>Unità associate:</strong> quante unità ci sono dentro. Chi non c'è non paga niente di quella spesa.</span></li>
                  <li class="flex gap-2"><!-- prova: resources/js/pages/gestionale/tabelle/TabelleList.vue:40 «'Di un gruppo'» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-indigo-500" /><span><strong>Di un gruppo:</strong> serve alle assemblee. È spiegato nella scheda «Assemblee».</span></li>
                </ul>
              </div>
            </section>

            <div class="flex gap-3 rounded-lg bg-blue-50 p-4 text-blue-900 dark:bg-blue-900/20 dark:text-blue-200">
              <Info class="mt-0.5 h-5 w-5 shrink-0 text-blue-600" />
              <p><strong>Il totale non deve fare per forza 1000.</strong> La spesa si divide sempre tutta, sul totale vero della tabella: con due unità da 25 e 35, la prima paga 25 parti su 60.</p>
            </div>
          </TabsContent>

          <!-- ── CREARNE UNA ──────────────────────────────────────────── -->
          <TabsContent value="crearne" class="space-y-7 text-sm text-slate-700 dark:text-slate-300">
            <section data-testid="guida-duplica">
              <h3 class="mb-3 flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100"><Copy class="h-4 w-4 text-indigo-600 dark:text-indigo-400" /> Duplica</h3>
              <p class="mb-3">Dal menu della riga. Scegli il nome (proposto «Riscaldamento (copia)») e si apre la pagina dei millesimi della copia, pronta da ritoccare.</p>
              <div class="grid gap-3 sm:grid-cols-2">
                <div class="rounded-xl border border-emerald-200 bg-emerald-50/50 p-4 dark:border-emerald-900 dark:bg-emerald-950/20">
                  <h4 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Che cosa copia</h4>
                  <ul class="space-y-1.5">
                    <li class="flex gap-2"><!-- prova: app/Services/Gestionale/Tabelle/DuplicaTabella.php:57 «public const QUOTE_COPIATE» --><Check class="mt-0.5 h-4 w-4 shrink-0 text-emerald-600" /><span>le unità e il valore di ognuna</span></li>
                    <li class="flex gap-2"><!-- prova: app/Services/Gestionale/Tabelle/DuplicaTabella.php:36 «'numero_decimali',» --><Check class="mt-0.5 h-4 w-4 shrink-0 text-emerald-600" /><span>il tipo, l'unità di misura e i decimali</span></li>
                    <li class="flex gap-2"><!-- prova: app/Services/Gestionale/Tabelle/DuplicaTabella.php:33 «'scala_id',» --><Check class="mt-0.5 h-4 w-4 shrink-0 text-emerald-600" /><span>la palazzina e la scala, se le ha</span></li>
                    <li class="flex gap-2"><!-- prova: app/Services/Gestionale/Tabelle/DuplicaTabella.php:37 «'regole_calcolo',» --><Check class="mt-0.5 h-4 w-4 shrink-0 text-emerald-600" /><span>la descrizione e le regole di calcolo</span></li>
                  </ul>
                </div>
                <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                  <h4 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Che cosa resta fuori</h4>
                  <ul class="space-y-1.5">
                    <li class="flex gap-2"><!-- prova: resources/js/components/gestionale/tabelle/DuplicaTabellaDialog.vue:70 «Nessuna voce di spesa usa la copia» --><X class="mt-0.5 h-4 w-4 shrink-0 text-slate-400" /><span>le voci di spesa: nessuna usa la copia finché non la scegli</span></li>
                    <li class="flex gap-2"><!-- prova: app/Services/Gestionale/Tabelle/DuplicaTabella.php:46 «'note' =>» --><X class="mt-0.5 h-4 w-4 shrink-0 text-slate-400" /><span>le note: raccontano la tabella di partenza</span></li>
                    <li class="flex gap-2"><!-- prova: app/Services/Gestionale/Tabelle/DuplicaTabella.php:49 «'di_un_gruppo' =>» --><X class="mt-0.5 h-4 w-4 shrink-0 text-slate-400" /><span>il segno «È la tabella di un gruppo»</span></li>
                  </ul>
                </div>
              </div>
              <p class="mt-3">La copia e la tabella di partenza sono indipendenti: cambi l'una e l'altra resta com'è.</p>
              <div class="mt-3 rounded-lg bg-indigo-50 p-4 text-indigo-950 dark:bg-indigo-950/30 dark:text-indigo-200">
                <strong>Un caso.</strong> Il riscaldamento si divide come «Proprietà generale», ma il negozio al piano terra non ha i radiatori. Duplichi «Proprietà generale», la chiami «Riscaldamento», metti 0 al negozio e la scegli nella voce del riscaldamento.
              </div>
            </section>

            <section data-testid="guida-con-alcune-unita">
              <h3 class="mb-3 flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100"><UsersRound class="h-4 w-4 text-indigo-600 dark:text-indigo-400" /> Con alcune unità</h3>
              <p class="mb-3">Per una spesa che serve solo ad alcuni: il tetto dei box, la colonna di una scala.</p>
              <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                <ol class="space-y-3">
                  <li class="flex gap-3"><!-- prova: resources/js/components/gestionale/tabelle/TabellaConAlcuneUnitaDialog.vue:116 «Una scorciatoia spunta il gruppo» --><span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-indigo-600 text-xs font-bold text-white">1</span><span><strong class="text-slate-900 dark:text-slate-100">Spunta le unità.</strong> Le scorciatoie ne spuntano un gruppo intero: tutte, una palazzina, una scala.</span></li>
                  <li class="flex gap-3"><!-- prova: resources/js/components/gestionale/tabelle/TabellaConAlcuneUnitaDialog.vue:322 «Il valore di ognuna» --><span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-indigo-600 text-xs font-bold text-white">2</span><span><strong class="text-slate-900 dark:text-slate-100">Scegli il valore di ognuna.</strong> «I loro millesimi» di una tabella che c'è già, oppure «In parti uguali».</span></li>
                  <li class="flex gap-3"><!-- prova: resources/js/components/gestionale/tabelle/TabellaConAlcuneUnitaDialog.vue:155 «Quanto paga ognuno, su» --><span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-indigo-600 text-xs font-bold text-white">3</span><span><strong class="text-slate-900 dark:text-slate-100">Guarda quanto paga ognuno.</strong> La finestra lo mostra prima di creare, sull'importo della voce o su € 100,00 di prova.</span></li>
                  <li class="flex gap-3"><!-- prova: resources/js/components/gestionale/tabelle/TabellaConAlcuneUnitaDialog.vue:422 «contesto === 'voce' ? 'Crea e usa' : 'Crea'» --><span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-indigo-600 text-xs font-bold text-white">4</span><span><strong class="text-slate-900 dark:text-slate-100">Crea.</strong> Dall'elenco si apre la pagina dei millesimi. Dalla voce di spesa il pulsante è «Crea e usa», e la voce prende subito la tabella nuova.</span></li>
                </ol>
              </div>
              <div class="mt-3 rounded-lg bg-indigo-50 p-4 text-indigo-950 dark:bg-indigo-950/30 dark:text-indigo-200">
                <p class="mb-2"><strong>Un caso.</strong> Il tetto dei box costa € 600,00. Box A ha 25 millesimi, Box C ne ha 35.</p>
                <table class="w-full tabular-nums" data-testid="guida-caso-dei-box">
                  <thead><tr class="text-left text-xs"><th class="py-1 font-medium">&nbsp;</th><th class="py-1 text-right font-medium">Box A</th><th class="py-1 text-right font-medium">Box C</th></tr></thead>
                  <tbody>
                    <tr class="border-t border-indigo-200/70 dark:border-indigo-900"><td class="py-1">I loro millesimi</td><td class="py-1 text-right">€ 250,00</td><td class="py-1 text-right">€ 350,00</td></tr>
                    <tr class="border-t border-indigo-200/70 dark:border-indigo-900"><td class="py-1">In parti uguali</td><td class="py-1 text-right">€ 300,00</td><td class="py-1 text-right">€ 300,00</td></tr>
                  </tbody>
                </table>
              </div>
              <p class="mb-2 mt-4 font-semibold text-slate-900 dark:text-slate-100">Quando ti avvisa</p>
              <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                <ul class="space-y-2">
                  <li class="flex gap-2"><!-- prova: resources/js/components/gestionale/tabelle/TabellaConAlcuneUnitaDialog.vue:351 «In parti uguali solo se lo prevede il regolamento» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-indigo-500" /><span><strong>In parti uguali</strong> si può solo se lo prevede il regolamento o un accordo di tutti i condòmini (art. 1123 c.c.).</span></li>
                  <li class="flex gap-2"><!-- prova: app/Services/Gestionale/Tabelle/TabellaConAlcuneUnita.php:190 «non ha millesimi in «» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-indigo-500" /><span><strong>Un'unità senza millesimi</strong> nella tabella di partenza ferma la creazione, e la finestra dice quale: con zero non pagherebbe niente.</span></li>
                  <li class="flex gap-2"><!-- prova: resources/js/components/gestionale/tabelle/TabellaConAlcuneUnitaDialog.vue:380 «C'è già la tabella» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-indigo-500" /><span><strong>C'è già una tabella uguale,</strong> con le stesse unità e gli stessi valori: la finestra propone di usare quella. «Crea lo stesso» ne fa un'altra.</span></li>
                </ul>
              </div>
            </section>

            <section data-testid="guida-riporta-a-1000">
              <h3 class="mb-3 flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100"><Scale class="h-4 w-4 text-indigo-600 dark:text-indigo-400" /> Riporta a 1000</h3>
              <p class="mb-3">Serve a chi legge: nelle stampe i millesimi sommano 1000. Con due decimali quanto paga ognuno non cambia, se non di qualche centesimo; in una tabella senza decimali i valori si arrotondano a interi, e le quote possono cambiare di più.</p>
              <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                <ul class="space-y-2">
                  <li class="flex gap-2"><!-- prova: resources/js/components/gestionale/tabelle/TabellaConAlcuneUnitaDialog.vue:15 «Riporta a 1000» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-indigo-500" /><span>Nel caso dei box, 25 e 35 diventano 416.67 e 583.33: il totale fa 1000.</span></li>
                  <li class="flex gap-2"><!-- prova: app/Services/Gestionale/Tabelle/TabellaConAlcuneUnita.php:97 «max(2, $decimali)» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-indigo-500" /><span>La tabella nuova ha almeno due decimali, anche se quella di partenza non ne ha.</span></li>
                  <li class="flex gap-2"><!-- prova: resources/js/lib/gestionale/tabelle/tabellaConAlcuneUnita.ts:325 «andrebbe a 0 e non pagherebbe niente: togli «Riporta a 1000»» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-indigo-500" /><span>Un valore molto piccolo che finirebbe a zero ferma la creazione, e la finestra dice quale unità è.</span></li>
                  <li class="flex gap-2"><!-- prova: resources/js/pages/gestionale/tabelle/quote/QuoteList.vue:839 ««Riporta a 1000» (Coda 1016» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-indigo-500" /><span>Per una tabella che c'è già, lo stesso pulsante sta nella pagina dei suoi millesimi.</span></li>
                </ul>
              </div>
            </section>

            <section>
              <h3 class="mb-3 flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100"><Plus class="h-4 w-4 text-indigo-600 dark:text-indigo-400" /> Nuova tabella</h3>
              <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                <!--
                  ⚠️ **Tolta nella beta.63: prometteva una cosa che il programma non faceva.**
                  Diceva «Puoi delimitare l'uso di una tabella (es. Tabella Scale Scala B) solo agli
                  immobili che fanno fisicamente parte di quella scala». Le colonne esistevano e
                  nessun filtro le leggeva: chi seguiva l'istruzione e spuntava «associa tutti gli
                  immobili esistenti» otteneva l'intero condominio. La scheda che raccoglieva quei
                  due campi è sparita insieme alla frase; il filtro vero è in Iniziativa A (v1.11).
                -->
                <p><strong>Associa tutti gli immobili esistenti:</strong> con questa spunta, dopo il salvataggio si apre l'elenco di tutte le unità e scrivi i valori in una volta sola. Se li hai in un foglio di calcolo, nella pagina dei millesimi c'è «Incolla da un foglio».</p>
              </div>
            </section>
          </TabsContent>

          <!-- ── TIPI E MISURE ────────────────────────────────────────── -->
          <TabsContent value="tipi" class="space-y-7 text-sm text-slate-700 dark:text-slate-300">
            <section>
              <h3 class="mb-3 flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100"><Info class="h-4 w-4 text-indigo-600 dark:text-indigo-400" /> Il programma suggerisce, scegli tu</h3>
              <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800">
                <ul class="space-y-2">
                  <li class="flex gap-2"><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-indigo-500" /><span>Per le tabelle generiche non c'è un criterio obbligato: tipo e unità di misura li decidi tu.</span></li>
                  <li class="flex gap-2"><!-- prova: resources/js/pages/gestionale/tabelle/TabelleNew.vue:107 «newVal === 'ascensore'» --><ChevronRight class="mt-0.5 h-4 w-4 shrink-0 text-indigo-500" /><span>L'unico suggerimento è per l'ascensore, dove propone «Quote» (art. 1124 c.c.).</span></li>
                </ul>
              </div>
            </section>

            <section>
              <h3 class="font-bold text-slate-900 dark:text-slate-100 mb-3">Scegliere l'unità di misura</h3>
              <p class="mb-4">
                La flessibilità del motore di KondoManager ti permette di usare varie unità di misura, ognuna con un significato matematico preciso:
              </p>
              <div class="grid gap-4 md:grid-cols-2">
                <div class="bg-blue-50 dark:bg-blue-900/20 p-4 rounded-xl border border-blue-100 dark:border-blue-900/50">
                  <h4 class="font-bold text-blue-900 dark:text-blue-300 mb-2">Millesimi (‰)</h4>
                  <p class="text-blue-800 dark:text-blue-200/80 leading-relaxed text-sm">
                    Il classico calcolo proporzionale normativo, generalmente con un totale che somma a 1.000. Ideale per le tabelle Generali, Proprietà, Scale e Riscaldamento Termico.
                  </p>
                </div>
                <div class="bg-emerald-50 dark:bg-emerald-900/20 p-4 rounded-xl border border-emerald-100 dark:border-emerald-900/50">
                  <h4 class="font-bold text-emerald-900 dark:text-emerald-300 mb-2">Quote (q.)</h4>
                  <p class="text-emerald-800 dark:text-emerald-200/80 leading-relaxed text-sm">
                    Le quote vengono riproporzionate sul totale, qualunque esso sia. Perfetto per la tabella Ascensore a frazioni (es. 1 al PT, 2 al piano 1, totale 12) o ripartizioni in parti uguali (es. 1 per ogni appartamento).
                  </p>
                </div>
              </div>
            
              <div class="mt-4 bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800">
                 <h4 class="font-bold text-slate-800 dark:text-slate-200 mb-2">Unità di misura per consumo</h4>
                 <ul class="space-y-1 text-sm text-slate-600 dark:text-slate-400">
                    <li><strong class="text-slate-700 dark:text-slate-300">Metri cubi (mc):</strong> Da utilizzare solitamente per il servizio Acqua, basandosi sulle letture individuali.</li>
                    <li><strong class="text-slate-700 dark:text-slate-300">Kilowatt (kw):</strong> Necessario solo per il Riscaldamento se si possiedono fisicamente i contabilizzatori di calore individuali installati sui radiatori.</li>
                    <li><strong class="text-slate-700 dark:text-slate-300">Persone:</strong> Un'alternativa per Acqua o Ascensore (es. calcolo a forfait per testa).</li>
                 </ul>
              </div>
            </section>

            <section>
              <h3 class="font-bold text-slate-900 dark:text-slate-100 mb-3 flex items-center gap-2">
                Le tipologie di tabella
              </h3>
            
              <div class="space-y-4">
                <div class="p-4 bg-white dark:bg-slate-900 rounded-lg border shadow-sm">
                  <h4 class="font-bold text-slate-800 dark:text-slate-200 mb-1">Standard</h4>
                  <p class="text-sm text-slate-600 dark:text-slate-400">
                    La tipologia principale per le ripartizioni classiche, come la Proprietà Generale. Non ha comportamenti speciali.
                  </p>
                </div>

                <div class="p-4 bg-white dark:bg-slate-900 rounded-lg border shadow-sm">
                  <h4 class="font-bold text-slate-800 dark:text-slate-200 mb-1">Ascensore e Scale (Art. 1124)</h4>
                  <div class="space-y-2 text-sm text-slate-600 dark:text-slate-400">
                    <p>La legge prevede che l'ascensore sia ripartito per il 50% in base ai millesimi di proprietà e per il 50% in base all'altezza del piano. In KondoManager <strong>non applichiamo questa complessa miscelazione automaticamente</strong>.</p>
                    <ul class="list-disc space-y-1 pl-4">
                      <li>Devi calcolare le frazioni risultanti (es. col tuo geometra) ed inserirle come "Quote" proporzionali.</li>
                      <li>Ecco perché selezionando "Ascensore", il sistema preseleziona la voce Quote per comodità.</li>
                      <li>Lo stesso articolo governa le <strong>scale</strong>, che hanno un tipo dedicato: sceglilo per tenerle distinte dalla tabella generale di proprietà.</li>
                    </ul>
                  </div>
                </div>

                <div class="p-4 bg-white dark:bg-slate-900 rounded-lg border shadow-sm">
                  <h4 class="font-bold text-slate-800 dark:text-slate-200 mb-1">Acqua e Riscaldamento</h4>
                  <p class="text-sm text-slate-600 dark:text-slate-400">
                    Non esiste un default automatico per queste tipologie perché le casistiche in Italia sono eterogenee (metri cubi per l'acqua; millesimi o kwatt per il riscaldamento). Sta all'amministratore selezionare l'unità corretta in base al regolamento contrattuale o assembleare del condominio.
                  </p>
                </div>

                <div class="p-4 bg-white dark:bg-slate-900 rounded-lg border shadow-sm">
                  <h4 class="font-bold text-slate-800 dark:text-slate-200 mb-1">Lastrico Solare / Speciale / Altro</h4>
                  <p class="text-sm text-slate-600 dark:text-slate-400">
                    Ideali per ripartizioni come tetti, corselli box o il classico 1/3 e 2/3. Ti aiutano a mantenere in ordine il piano dei conti e a rendere i preventivi più chiari.
                  </p>
                </div>
              </div>
            </section>
          </TabsContent>

          <!-- ── ASSEMBLEE ────────────────────────────────────────────── -->
          <TabsContent value="assemblee" class="space-y-7 text-sm text-slate-700 dark:text-slate-300">
            <!-- La tabella di un gruppo (Coda 734): quando sì, quando no, a schema. -->
            <section data-testid="guida-tabella-di-un-gruppo">
              <h3 class="font-bold text-slate-900 dark:text-slate-100 mb-3">Per le assemblee: la tabella di un gruppo</h3>
              <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800">
                <ul class="space-y-2">
                  <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>Nella pagina della tabella, «È la tabella di un gruppo»: su un punto votato con lei votano solo i condòmini delle sue unità (art. 1123 c. 3 c.c.).</span></li>
                  <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>Teste, millesimi e costituzione del punto si contano fra loro; la convocazione va comunque a tutti.</span></li>
                  <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>Sì per ciò che serve solo alcune unità: i box, la scala B, l'ascensore di una palazzina.</span></li>
                  <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>No per una tabella d'uso con degli zeri: il piano terra che non usa l'ascensore ne è proprietario, e vota.</span></li>
                  <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>Il programma non lo deduce dagli zeri: il segno lo metti tu, e l'elenco delle tabelle lo dice con «Di un gruppo».</span></li>
                  <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>Il segno della tabella di un'assemblea dei suoi condòmini non ancora chiusa non si toglie: sotto l'interruttore la pagina dice perché.</span></li>
                  <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>Messo o tolto con un'assemblea già convocata, cambia chi vota sui punti con questa tabella: il controllo dell'apertura lo dice.</span></li>
                </ul>
              </div>
            </section>
          </TabsContent>
        </Tabs>
      </div>
    </SheetContent>
  </Sheet>
</template>
