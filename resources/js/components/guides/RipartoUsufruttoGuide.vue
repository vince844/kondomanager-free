<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { Sheet, SheetContent, SheetHeader, SheetTitle, SheetDescription } from '@/components/ui/sheet';
import { AlertTriangle, BookOpen, ChevronRight, Info } from 'lucide-vue-next';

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
            <div class="p-2 bg-indigo-100 text-indigo-700 rounded-lg dark:bg-indigo-900 dark:text-indigo-300">
              <BookOpen class="w-6 h-6" />
            </div>
            <SheetTitle class="text-2xl font-extrabold tracking-tight">Guida: ruoli e usufrutto</SheetTitle>
          </div>
          <SheetDescription class="text-base text-slate-600 dark:text-slate-400">
            Chi paga una voce quando sull'unità ci sono un usufruttuario, un nudo proprietario o un inquilino: come il programma sceglie la persona, e come impostare le voci.
          </SheetDescription>
        </SheetHeader>

        <div class="space-y-8 text-sm text-slate-700 dark:text-slate-300">

          <!-- Sezione 1 -->
          <section>
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">I quattro ruoli</h3>
            <p class="mb-3">
              I ruoli che puoi assegnare a un'anagrafica su un'unità sono quattro: <strong class="text-indigo-600 dark:text-indigo-400">Proprietario, Nudo proprietario, Usufruttuario, Inquilino</strong>.
              Quando su un appartamento esiste un usufrutto, inserisci due anagrafiche: una come <strong>Nudo proprietario</strong> e una come <strong>Usufruttuario</strong>.
            </p>
            <p class="mb-2 text-[13px] text-slate-500 dark:text-slate-400">Prima della 1.10.0 il ruolo «Nudo proprietario» non esisteva, e la strada era registrarlo come «Proprietario».</p>
            <p class="mb-3 text-[13px] text-slate-500 dark:text-slate-400">Le unità già inserite così <strong>continuano a funzionare esattamente come prima</strong> — non c'è niente da rifare. Con il ruolo giusto il programma sa chi è usufruttuario e chi nudo proprietario: lo usano le voci (qui sotto), i saldi pregressi e i passaggi di proprietà.</p>
            <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800">
              <ul class="space-y-2">
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span>Fra loro, l'<strong>usufruttuario</strong> deve le spese <strong>ordinarie</strong> (art. 1004 c.c.) e il <strong>nudo proprietario</strong> le <strong>straordinarie</strong> (art. 1005 c.c.).</span>
                </li>
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span>Un <strong>affitto</strong> o un <strong>canone</strong> che il condominio incassa è un frutto civile e spetta all'usufruttuario (<strong>art. 984 c.c.</strong>); se il titolo dell'usufrutto dice altro, vale fra le parti.</span>
                </li>
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span>Verso il condominio rispondono <strong>in solido</strong> (art. 67 disp. att. c.c.): il condominio può chiedere a ciascuno dei due.</span>
                </li>
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span>L'<strong>inquilino</strong> non ha un diritto sull'unità: gli oneri accessori li deve al locatore, secondo il contratto e la legge (art. 9 L. 392/1978).</span>
                </li>
              </ul>
            </div>
          </section>

          <!-- Sezione 2 -->
          <section>
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">Due percentuali diverse: non confonderle</h3>
            <p class="mb-4">
              Nel sistema entrano in gioco due tipi di percentuale con scopi completamente diversi. Tenere questa distinzione chiara è la chiave per capire tutto il resto.
            </p>
            <div class="grid gap-4 md:grid-cols-2">
              <div class="bg-blue-50 dark:bg-blue-900/20 p-4 rounded-xl border border-blue-100 dark:border-blue-900/50">
                <h4 class="font-bold text-blue-900 dark:text-blue-300 mb-2">1. Quota di competenza %</h4>
                <p class="text-blue-800 dark:text-blue-200/80 leading-relaxed text-[13px]">
                  La imposti quando associ l'anagrafica all'immobile. Dice quanta parte dell'unità ha la persona in quel ruolo: due comproprietari al 50 % ciascuno. Non decide quale ruolo paga una voce: quello lo dice il coefficiente.
                </p>
              </div>
              <div class="bg-amber-50 dark:bg-amber-900/20 p-4 rounded-xl border border-amber-100 dark:border-amber-900/50">
                <h4 class="font-bold text-amber-900 dark:text-amber-300 mb-2">2. Coefficiente della voce</h4>
                <p class="text-amber-800 dark:text-amber-200/80 leading-relaxed text-[13px]">
                  Lo imposti associando la voce di spesa o di entrata alla tabella millesimale. Dice quale ruolo sostiene la spesa o riceve l'entrata: «Usufruttuario 100 %» manda all'usufruttuario la quota dell'unità; sull'unità divisa fra piena proprietà e usufrutto, solo la sua parte. Vale per tutte le unità della tabella. È qui che opera la catena.
                </p>
              </div>
            </div>
          </section>

          <!-- Sezione 3 -->
          <section>
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">Chi paga: la catena</h3>
            <p class="mb-4">
              Se sull'unità il ruolo della voce non c'è, il programma passa al ruolo successivo della catena. Le catene sono tre, una per ruolo che puoi mettere su una voce.
            </p>
            <div class="space-y-4">
              <div class="p-4 bg-white dark:bg-slate-900 rounded-lg border shadow-sm">
                <h4 class="font-bold text-slate-800 dark:text-slate-200 mb-1">Voce sul «Proprietario»</h4>
                <div class="flex flex-wrap items-center gap-2 text-emerald-600 dark:text-emerald-400 font-semibold mb-2 bg-emerald-50 dark:bg-emerald-900/30 w-fit px-3 py-1 rounded-md">
                  <span>Proprietario</span><span>→</span><span>Nudo proprietario</span>
                </div>
                <p class="text-[13px] text-slate-600 dark:text-slate-400">
                  Sull'unità in usufrutto la voce va al nudo proprietario, mai all'usufruttuario o all'inquilino. È l'impostazione per le spese straordinarie. Per una voce di entrata è l'impostazione che dà l'entrata al nudo proprietario.
                </p>
              </div>

              <div class="p-4 bg-white dark:bg-slate-900 rounded-lg border shadow-sm">
                <h4 class="font-bold text-slate-800 dark:text-slate-200 mb-1">Voce sull'«Usufruttuario»</h4>
                <div class="flex flex-wrap items-center gap-2 text-indigo-600 dark:text-indigo-400 font-semibold mb-2 bg-indigo-50 dark:bg-indigo-900/30 w-fit px-3 py-1 rounded-md">
                  <span>Usufruttuario</span><span>→</span><span>Proprietario</span><span>→</span><span>Nudo proprietario</span>
                </div>
                <p class="text-[13px] text-slate-600 dark:text-slate-400">
                  Sull'unità in usufrutto la voce va all'usufruttuario; dove non c'è usufrutto, al proprietario, come una voce sul «Proprietario». Mai all'inquilino. È l'impostazione per le spese ordinarie che restano alla proprietà, non all'inquilino. Per una voce di entrata è l'impostazione dell'art. 984 c.c.: l'affitto o il canone va all'usufruttuario.
                </p>
              </div>

              <div class="p-4 bg-white dark:bg-slate-900 rounded-lg border shadow-sm">
                <h4 class="font-bold text-slate-800 dark:text-slate-200 mb-1">Voce sull'«Inquilino»</h4>
                <div class="flex flex-wrap items-center gap-2 text-sky-600 dark:text-sky-400 font-semibold mb-2 bg-sky-50 dark:bg-sky-900/30 w-fit px-3 py-1 rounded-md">
                  <span>Inquilino</span><span>→</span><span>Usufruttuario</span><span>→</span><span>Proprietario</span><span>→</span><span>Nudo proprietario</span>
                </div>
                <p class="text-[13px] text-slate-600 dark:text-slate-400">
                  Su un'unità affittata la voce va all'inquilino, tutta: anche la parte che sarebbe del locatore. Usala solo per gli oneri che il contratto mette a carico di chi è in affitto.
                </p>
              </div>
            </div>

            <div class="mt-4 p-4 rounded-lg bg-slate-100 dark:bg-slate-800 flex gap-3 text-[13px]">
              <Info class="w-5 h-5 text-slate-500 shrink-0" />
              <div>
                <p>Un ruolo registrato con quota zero non paga: la voce passa al ruolo successivo della catena.</p>
                <p class="mt-1">La sua riga conta solo come riga chiusa il giorno prima di un'altra dello stesso ruolo, che allora vale dalla sua data d'inizio.</p>
                <p class="mt-1">E se un ruolo copre solo una parte dell'anno — un inquilino che lascia l'appartamento a giugno — i giorni scoperti passano al ruolo successivo della catena.</p>
              </div>
            </div>
          </section>

          <!-- Le entrate -->
          <section>
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">Le entrate: un affitto, un canone</h3>
            <p class="mb-2">Una voce di entrata si imposta come una spesa: la associ a una tabella e scegli i coefficienti. Cambia chi la riceve.</p>
            <p class="mb-2">L'<strong>art. 984 c.c.</strong> dà gli affitti e i canoni all'usufruttuario; il programma non lo applica da solo, decide la voce, come per le spese.</p>
            <p class="mb-3">Una nuova voce di entrata parte dal «Proprietario»: per darla all'usufruttuario metti «Usufruttuario 100 %». Dove non c'è usufrutto l'entrata va al proprietario.</p>
            <p class="mb-2">Un esempio, su un'unità con Elsa nuda proprietaria e Ugo usufruttuario, con una spesa di € 1.200,00 sul «Proprietario» e un affitto di € 240,00:</p>
              <div class="mb-3 overflow-hidden rounded-xl border border-slate-200 dark:border-slate-800">
                <div class="border-b border-slate-100 p-3 last:border-b-0 dark:border-slate-800">
                  <p class="font-semibold text-slate-900 dark:text-white">Con l'affitto sul «Proprietario»</p>
                  <p class="mt-1 text-[13px]">Elsa paga € 960,00 e Ugo niente.</p>
                </div>
                <div class="border-b border-slate-100 p-3 last:border-b-0 dark:border-slate-800">
                  <p class="font-semibold text-slate-900 dark:text-white">Con l'affitto sull'«Usufruttuario»</p>
                  <p class="mt-1 text-[13px]">Elsa paga € 1.200,00 e a Ugo vanno € 240,00 a credito.</p>
                </div>
              </div>
            <p class="mb-2">«Registra passaggio» divide l'entrata giorno per giorno fra chi è usufruttuario prima e dopo la data dell'atto.</p>
            <ul class="mb-3 list-disc space-y-1.5 pl-5">
              <li>Con l'usufrutto inserito a mano nella scheda dell'unità, una data di inizio a metà anno non divide l'entrata giorno per giorno, salvo una riga di usufrutto chiusa il giorno prima: l'usufruttuario la riceve dall'inizio dell'anno, come paga le spese dall'inizio dell'anno.</li>
              <li>Una data di fine invece la divide: dopo quel giorno l'entrata non è più sua.</li>
            </ul>
            <p class="text-[13px] text-slate-500 dark:text-slate-400">
              Se il titolo di un usufrutto dice altro, vale fra le parti: scrivilo nelle note interne della riga del titolare (qui sotto, «Gli accordi fra le parti»).
            </p>
          </section>

          <!-- Sezione 4 -->
          <section>
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">L'unità divisa fra piena proprietà e usufrutto</h3>
            <p class="mb-3">
              Capita con una vendita con riserva d'usufrutto su una sola quota, o quando muore uno dei due genitori usufruttuari: Bice è proprietaria piena della sua metà; dell'altra metà Ugo è usufruttuario ed Elsa nuda proprietaria.
            </p>
            <p class="mb-2">Il programma divide la spesa dell'unità secondo le quote registrate.</p>
              <div class="mb-3 overflow-hidden rounded-xl border border-slate-200 dark:border-slate-800">
                <div class="border-b border-slate-100 p-3 last:border-b-0 dark:border-slate-800">
                  <p class="font-semibold text-slate-900 dark:text-white">La metà di Bice</p>
                  <p class="mt-1 text-[13px]">Resta di Bice con ogni voce, salvo quella sull'«Inquilino» quando l'unità è affittata: lì paga l'inquilino, tutta.</p>
                </div>
                <div class="border-b border-slate-100 p-3 last:border-b-0 dark:border-slate-800">
                  <p class="font-semibold text-slate-900 dark:text-white">L'altra metà, con «Proprietario»</p>
                  <p class="mt-1 text-[13px]">Va a chi dice la voce: a Elsa, nuda proprietaria.</p>
                </div>
                <div class="border-b border-slate-100 p-3 last:border-b-0 dark:border-slate-800">
                  <p class="font-semibold text-slate-900 dark:text-white">L'altra metà, con «Usufruttuario»</p>
                  <p class="mt-1 text-[13px]">Va a chi dice la voce: a Ugo, usufruttuario.</p>
                </div>
                <div class="border-b border-slate-100 p-3 last:border-b-0 dark:border-slate-800">
                  <p class="font-semibold text-slate-900 dark:text-white">Voce sull'«Inquilino»</p>
                  <p class="mt-1 text-[13px]">Nei giorni in cui l'unità non ha un inquilino, va a chi gode l'unità: per metà a Bice, proprietaria piena, e per metà a Ugo, usufruttuario; Elsa, nuda proprietaria, non la paga.</p>
                </div>
              </div>
            <p class="mb-2">Quando finisce uno dei due usufrutti, «Registra passaggio» fa tornare proprietario pieno solo il nudo proprietario di quell'usufrutto: l'altro resta nudo proprietario, sotto l'usufrutto che continua.</p>
            <div class="mb-3 rounded-xl border border-slate-200 p-4 dark:border-slate-800">
              <p class="font-semibold text-slate-900 dark:text-white">Se la nuda proprietà è una sola</p>
              <p class="mt-1">Due genitori donano con riserva al figlio, poi muore uno dei due: la riga del figlio si divide in due.</p>
              <ul class="mt-1 list-disc space-y-1 pl-5">
                <li>Proprietario pieno per la parte su cui l'usufrutto finisce (il 50 %).</li>
                <li>Nudo proprietario del resto (l'altro 50 %).</li>
              </ul>
              <p class="mt-2">Sono due righe della stessa persona con ruoli diversi, e il riparto le legge ciascuna come sopra: la metà piena con ogni voce, quella nuda a chi dice la voce.</p>
            </div>
            <p class="mb-3">Dove i dati non dicono quale nuda proprietà torna piena, il programma chiede di scegliere, o rifiuta e l'estinzione si registra a mano: lo spiega la guida di «Registra passaggio».</p>
            <div class="p-4 rounded-lg bg-slate-100 dark:bg-slate-800 flex gap-3 text-[13px]">
              <Info class="w-5 h-5 text-slate-500 shrink-0" />
              <div>
                <p>Le quote devono tornare in ogni periodo: Bice 50 % ed Elsa 50 % fanno l'unità intera, e così Bice 50 % e Ugo 50 %.</p>
                <p class="mt-1">Se non tornano, il programma non indovina: divide ogni ruolo fra le sue sole persone, come prima.</p>
                <p class="mt-1">Succede, per esempio, dopo un'estinzione registrata da una versione più vecchia, con un altro usufrutto ancora in corso: tutti i nudi proprietari tornavano proprietari pieni e la somma superava il 100 %.</p>
                <p class="mt-1">Correggi le quote nella scheda dell'unità.</p>
                <p class="mt-2">I saldi pregressi intestati all'unità si dividono come l'unità era il primo giorno del loro esercizio: se è diventata così con un passaggio dopo, quel giorno non lo era.</p>
                <p class="mt-1">Controllali nell'anteprima del piano e, se serve, usa il riparto manuale.</p>
              </div>
            </div>
          </section>

          <!-- Sezione 5 -->
          <section>
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">Al passaggio: chi paga l'ordinaria dal giorno dell'atto</h3>
            <p class="mb-3">
              Quando registri la costituzione di un usufrutto, o una vendita con riserva d'usufrutto, il programma chiede chi paga le spese ordinarie dal giorno dell'atto, e propone la legge: <strong>l'usufruttuario</strong> (art. 1004 c.c.).
            </p>
            <div class="mb-3 rounded-xl border border-indigo-200 p-4 dark:border-indigo-900/60">
              <p class="font-semibold text-slate-900 dark:text-white">Con la legge</p>
              <p class="mt-1">Il conguaglio delle rate già emesse dà l'ordinaria all'usufruttuario, e le voci ordinarie sul «Proprietario» passano sull'«Usufruttuario», così anche i piani generati o ricalcolati dopo fanno lo stesso.</p>
              <h4 class="mb-2 mt-4 font-semibold text-slate-900 dark:text-white">La spesa addebitata a una sola unità</h4>
              <div class=" overflow-hidden rounded-xl border border-slate-200 dark:border-slate-800">
                <div class="border-b border-slate-100 p-3 last:border-b-0 dark:border-slate-800">
                  <p class="font-semibold text-slate-900 dark:text-white">Con una voce sulla riga della fattura</p>
                  <p class="mt-1 text-[13px]">La spesa addebitata direttamente a una sola unità segue la voce scelta sulla sua riga della fattura: su una voce tenuta sul «Proprietario» va al nudo proprietario, su una voce sull'«Usufruttuario» all'usufruttuario.</p>
                </div>
                <div class="border-b border-slate-100 p-3 last:border-b-0 dark:border-slate-800">
                  <p class="font-semibold text-slate-900 dark:text-white">Senza voce (una riga «Fuori preventivo», o una fattura registrata prima di questo aggiornamento)</p>
                  <p class="mt-1 text-[13px]">Su una gestione ordinaria un piano la dà all'usufruttuario dal giorno dell'atto; su una straordinaria resta al nudo proprietario.</p>
                </div>
              </div>
              <h4 class="mb-2 mt-4 font-semibold text-slate-900 dark:text-white">Le voci che passano</h4>
              <p>Le voci sono elencate tutte spuntate: togli la spunta a quelle che devono restare al nudo proprietario.</p>
              <h4 class="mb-2 mt-4 font-semibold text-slate-900 dark:text-white">Con un piano approvato</h4>
              <p class="mb-2">Non si spostano le voci di una gestione che ha un piano approvato: quelle che il piano elenca hanno la ripartizione bloccata, e un piano senza capitoli le comprende tutte.</p>
              <div class=" overflow-hidden rounded-xl border border-slate-200 dark:border-slate-800">
                <div class="border-b border-slate-100 p-3 last:border-b-0 dark:border-slate-800">
                  <p class="font-semibold text-slate-900 dark:text-white">Quel piano non si ricalcola più</p>
                  <p class="mt-1 text-[13px]">Ha una quota a giornale, un incasso, un credito usato o un rimborso su una sua quota, o è già stato preso nel conguaglio di un passaggio.</p>
                  <p class="mt-1 text-[13px]">Per quel piano non serve spostarle: l'ordinaria è già dell'usufruttuario anche sulle quote ancora in bozza (nella costituzione gliela dà il conguaglio, nella riserva resta a chi vende e non si conguaglia).</p>
                </div>
                <div class="border-b border-slate-100 p-3 last:border-b-0 dark:border-slate-800">
                  <p class="font-semibold text-slate-900 dark:text-white">Quel piano si ricalcola ancora</p>
                  <p class="mt-1 text-[13px]">La scelta non lo raggiunge: non c'è conguaglio, e il piano generato o ricalcolato dà l'ordinaria di quelle voci al nudo proprietario.</p>
                  <p class="mt-1 text-[13px]">Per applicarla, riporta il piano in bozza dalla sua pagina prima di registrare il passaggio, poi riapprovalo e ricalcolalo.</p>
                </div>
              </div>
              <p class="mt-2">Il pannello dice quale caso è, con il nome del piano; una voce bloccata da più piani di casi diversi ha una frase sua, senza rimedio.</p>
              <h4 class="mb-2 mt-4 font-semibold text-slate-900 dark:text-white">Le voci nuove</h4>
              <p>Le voci create dopo, come quelle delle gestioni che si apriranno, partono dal «Proprietario»: per l'ordinaria mettile su «Usufruttuario».</p>
              <p class="mt-1">La pagina del piano generato lo ricorda, unità per unità, dove una voce dell'ordinaria sul «Proprietario» va al nudo proprietario.</p>
            </div>
            <div class="mb-3 rounded-xl border border-slate-200 p-4 dark:border-slate-800">
              <p class="font-semibold text-slate-900 dark:text-white">Con «come dice ogni voce»</p>
              <p class="mt-1">Le voci restano come sono e il conguaglio le segue una per una: quelle sul «Proprietario» al nudo proprietario, le altre all'usufruttuario.</p>
            </div>
            <p class="mb-3">
              Anche le voci di entrata sul «Proprietario» passano sull'«Usufruttuario»: nell'elenco hanno l'etichetta «Entrata»; per un affitto o un canone la ragione è l'art. 984 c.c., non l'art. 1004 c.c., che riguarda le spese. Togli la spunta a un'entrata che deve restare al nudo proprietario.
            </p>
            <p class="mb-3">
              Una voce vale per tutta la tabella: spostarla cambia chi paga anche sulle altre unità in usufrutto, e il pannello le elenca, con l'importo dell'ultimo piano. Dove non c'è usufrutto paga il proprietario, come prima.
            </p>
            <p class="text-[13px] text-slate-500 dark:text-slate-400">
              Se annulli il passaggio, le voci spostate restano dove sono: l'annullamento lo dice, con i coefficienti che avevano prima, e se vanno riportate com'erano si cambiano dalla pagina della voce. La scelta fatta al passaggio, e le voci spostate, si leggono nello storico del passaggio.
            </p>
          </section>

          <!-- Sezione 6 -->
          <section>
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">Gli accordi fra le parti</h3>
            <p class="mb-3">
              Un accordo fra usufruttuario e nudo proprietario — per esempio che l'usufruttuario paghi anche una parte delle straordinarie — vale fra loro, non verso il condominio. Scrivilo nelle <strong>note interne</strong> della riga del titolare, dalla scheda dell'unità.
            </p>
            <p class="text-[13px] text-slate-500 dark:text-slate-400">
              Non impostarlo sui coefficienti della voce: una voce vale per tutte le unità della tabella, e l'accordo riguarda una sola unità.
            </p>
          </section>

          <!-- Sezione 7 -->
          <section>
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">Unità senza anagrafiche (scoperti)</h3>
            <p class="mb-3">
              Se la catena si esaurisce senza trovare nessun soggetto valido a cui addebitare, quella quota <strong>non viene spalmata in silenzio sugli altri condòmini</strong>.
            </p>
            <p class="mb-3">
              Il sistema intercetta le quote come <em>"scoperti"</em> e mostra un riquadro di allerta. Se decidi di procedere forzatamente, l'importo della quota orfana rimane fuori dal totale del riparto, garantendo che gli altri condòmini paghino solo i propri millesimi reali.
            </p>
            <div class="p-4 rounded-lg border border-red-200 bg-red-50 dark:bg-red-900/20 dark:border-red-800/50 flex gap-3">
              <AlertTriangle class="w-5 h-5 text-red-600 dark:text-red-400 shrink-0 mt-0.5" />
              <div class="text-[13px] text-red-800 dark:text-red-200/90 leading-relaxed">
                <p><strong>Nota operativa:</strong> la motivazione viene salvata sul piano rate ed è visibile nel dettaglio, con la cifra e l'unità di ogni quota non assegnata se il piano è stato generato o ricalcolato da questo aggiornamento in poi.</p>
                <p class="mt-2">L'importo scoperto non viene però registrato come quota contabile — non avendo un soggetto a cui intestarlo, il sistema lo documenta ma non lo contabilizza.</p>
                <p class="mt-2">Se in seguito l'anagrafica viene censita, non servono fatture finte: se il piano si ricalcola ancora, ricalcolalo;</p> <p class="mt-1">altrimenti (rate emesse, un movimento su una quota o il conguaglio di un passaggio: il motivo è sul pulsante «Ricalcola») va prima riaperto con i passi che il pulsante elenca — annullare le emissioni, e prima ancora stornare gli incassi — e poi ricalcolato.</p> <p class="mt-2">La quota di un'unità si può anche addebitare a una persona, senza riaprire il piano: «Addebita a una persona» nel riquadro delle quote non assegnate.</p>
              </div>
            </div>
          </section>

        </div>
      </div>
    </SheetContent>
  </Sheet>
</template>
