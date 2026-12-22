<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { Sheet, SheetContent, SheetHeader, SheetTitle, SheetDescription } from '@/components/ui/sheet';
import {
  Coins, ChevronRight, Info, Lock, LockKeyholeOpen, TriangleAlert,
  Building2, User, TrendingUp, TrendingDown,
} from 'lucide-vue-next';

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
              <Coins class="w-6 h-6" />
            </div>
            <SheetTitle class="text-2xl font-extrabold tracking-tight">Guida: saldi iniziali</SheetTitle>
          </div>
          <SheetDescription class="text-base text-slate-600 dark:text-slate-400">
            Come si registra il pregresso di ogni unità, a chi si intesta, e — soprattutto — cosa succede quando un piano rate se lo prende e compare il lucchetto.
          </SheetDescription>
        </SheetHeader>

        <div class="space-y-8 text-sm text-slate-700 dark:text-slate-300">

          <!-- 1 — Cosa sono -->
          <section>
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">Che cosa registri qui</h3>
            <p class="mb-3">
              I saldi iniziali sono il <strong>punto di partenza</strong> di ogni unità immobiliare: i debiti e i crediti che si porta dietro da prima, perché arriva da un altro gestionale o dall'esercizio precedente. Non sono spese di quest'anno: sono la fotografia del "dovuto" e del "già versato" al momento in cui la contabilità comincia.
            </p>
            <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800">
              <ul class="space-y-2">
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span>Ogni saldo appartiene a <strong>una gestione</strong> (ordinaria, straordinaria, riscaldamento…). Le gestioni restano separate: un credito maturato sull'ordinaria non copre da solo un debito sulla straordinaria.</span>
                </li>
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span>Un'unità può avere <strong>più righe nella stessa gestione</strong>: per esempio un debito del venditore e un credito dell'acquirente. Non c'è bisogno di comprimerli in un unico numero.</span>
                </li>
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span>Il saldo <em>finale</em> non si scrive mai qui: è sempre calcolato al volo come <em>iniziale + rate emesse − incassi</em>.</span>
                </li>
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span>Se il debito ereditato verso un fornitore è già a rate con un piano di ripianamento, un pregresso scritto dopo può farlo chiedere due volte: il messaggio lo dice con i numeri, e il compito «Deficit da recuperare» torna aperto. Il piano non cambia da solo.</span>
                </li>
              </ul>
            </div>
          </section>

          <!-- 2 — Il segno -->
          <section>
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">Il segno lo scegli col pulsante, non col meno</h3>
            <p class="mb-3">
              Gli importi si inseriscono sempre <strong>positivi</strong>. A dire se è un dare o un avere è il pulsante da cui parti, non un segno digitato nel campo.
            </p>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <div class="p-4 bg-white dark:bg-slate-900 rounded-lg border shadow-sm">
                <div class="flex items-center gap-2 mb-1 text-rose-600 dark:text-rose-400">
                  <TrendingDown class="w-4 h-4" />
                  <h4 class="font-bold">Aggiungi debito</h4>
                </div>
                <p class="text-[13px] text-slate-600 dark:text-slate-400">
                  Il condòmino <strong>deve</strong> al condominio. Verrà richiesto insieme alle rate.
                </p>
              </div>
              <div class="p-4 bg-white dark:bg-slate-900 rounded-lg border shadow-sm">
                <div class="flex items-center gap-2 mb-1 text-emerald-600 dark:text-emerald-400">
                  <TrendingUp class="w-4 h-4" />
                  <h4 class="font-bold">Aggiungi credito</h4>
                </div>
                <p class="text-[13px] text-slate-600 dark:text-slate-400">
                  Il condominio <strong>deve</strong> al condòmino. Verrà scalato da quanto gli si chiede.
                </p>
              </div>
            </div>
            <div class="mt-4 p-4 rounded-lg bg-slate-100 dark:bg-slate-800 flex gap-3 text-[13px]">
              <Info class="w-5 h-5 text-slate-500 shrink-0" />
              <div>
                <p><strong>Il campo non accetta il segno meno, ed è voluto.</strong></p>
                <p class="mt-1">Prima lo accettava e poi lo ignorava: scrivere <code>-100</code> mentre si modificava un debito non lo trasformava in credito, restava un debito di 100.</p>
                <p class="mt-1">Un valore rifiutato subito è meglio di uno accettato e cambiato in silenzio.</p>
                <p class="mt-1">Per invertire il senso di una riga si elimina e si reinserisce dal pulsante giusto.</p>
              </div>
            </div>
          </section>

          <!-- 3 — A chi è intestato -->
          <section>
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">A chi è intestato</h3>
            <p class="mb-2">Alla creazione scegli se il saldo appartiene all'unità nel suo insieme o a una persona precisa. La scelta cambia chi se lo vedrà addebitato quando le rate vengono emesse.</p>
            <p class="mb-1">Per ogni gestione ed esercizio l'unità può avere un solo saldo per l'intero immobile e uno per persona, senza contare quelli scritti da un passaggio, quelli legati a un passaggio e le righe «dal 2026» di una chiusura:</p>
            <ul class="mb-3 list-disc space-y-1 pl-5">
              <li>dove l'intero immobile ha già il suo, la scelta è spenta e il modulo chiede di modificare quello esistente; il menu della persona offre solo chi non ha già il suo.</li>
              <li>Con «Legato a un passaggio» il menu offre tutte le persone dell'unità, anche chi ha già il suo.</li>
            </ul>
            <div class="space-y-3">
              <div class="p-4 bg-white dark:bg-slate-900 rounded-lg border shadow-sm">
                <div class="flex items-center gap-2 mb-1 text-indigo-700 dark:text-indigo-400">
                  <Building2 class="w-4 h-4" />
                  <h4 class="font-bold">Intero immobile (solidale)</h4>
                </div>
                <p class="text-[13px] text-slate-600 dark:text-slate-400">Il saldo resta dell'unità. Quando il piano rate lo applica viene ripartito <strong>in automatico fra chi ha un diritto reale sull'unità il primo giorno del suo esercizio</strong>, in proporzione alla quota di ciascuno.</p>
                <p class="mt-2 text-[13px] text-slate-600 dark:text-slate-400">È la scelta giusta quando il pregresso è dell'appartamento e non di una persona in particolare — ed è il modo in cui il sistema regge la solidarietà del subentro (<strong>art. 63 disp. att. c.c.</strong>).</p>
                <ul class="mt-2 list-disc space-y-1 pl-5 text-[13px] text-slate-600 dark:text-slate-400">
                  <li>Se l'unità è stata venduta dopo, il saldo resta a chi era titolare quel giorno: chi compra ne risponde in solido verso il condominio, ma il programma non glielo addebita da sé.</li>
                  <li>Se il passaggio è proprio del primo giorno, conta chi era titolare il giorno prima.</li>
                  <li>Con una successione: con l'arretrato agli eredi va agli eredi, per le loro quote; con l'arretrato a nome del defunto resta al defunto.</li>
                  <li>Al defunto solo se è morto dall'inizio dell'esercizio prima di quello del saldo: con una morte di prima, o con una successione registrata senza la scelta sull'arretrato, va agli eredi.</li>
                  <li>Dove un passaggio tocca il saldo, il nuovo piano lo dice e ti lascia scegliere a chi va: la regola, chi era titolare prima o dopo il passaggio, o un riparto a mano.</li>
                </ul>
                <p class="mt-3 text-[13px] text-slate-600 dark:text-slate-400"><strong>L'inquilino non partecipa mai</strong>: verso il condominio non è debitore, il suo rapporto è con il locatore.</p>
                <p class="mt-2 text-[13px] text-slate-600 dark:text-slate-400">Fra i titolari decide la natura della gestione:</p>
                  <div class="mt-2 overflow-hidden rounded-xl border border-slate-200 dark:border-slate-800">
                    <div class="border-b border-slate-100 p-3 last:border-b-0 dark:border-slate-800">
                      <p class="font-semibold text-slate-900 dark:text-white">Gestione ordinaria</p>
                      <p class="mt-1 text-[13px] text-slate-600 dark:text-slate-400">È dell'usufruttuario (art. 1004 c.c.).</p>
                    </div>
                    <div class="border-b border-slate-100 p-3 last:border-b-0 dark:border-slate-800">
                      <p class="font-semibold text-slate-900 dark:text-white">Gestione straordinaria</p>
                      <p class="mt-1 text-[13px] text-slate-600 dark:text-slate-400">È del nudo proprietario (art. 1005 c.c.).</p>
                    </div>
                    <div class="border-b border-slate-100 p-3 last:border-b-0 dark:border-slate-800">
                      <p class="font-semibold text-slate-900 dark:text-white">Unità in parte in piena proprietà</p>
                      <p class="mt-1 text-[13px] text-slate-600 dark:text-slate-400">Il proprietario pieno paga la sua quota sia dell'ordinaria sia della straordinaria.</p>
                    </div>
                  </div>
                <p class="mt-2 text-[13px] text-slate-600 dark:text-slate-400">Prima di generare il piano vedi l'anteprima di chi pagherà, e se fra le parti vale un accordo diverso puoi forzare un riparto manuale.</p>
              </div>
              <div class="p-4 bg-white dark:bg-slate-900 rounded-lg border shadow-sm">
                <div class="flex items-center gap-2 mb-1 text-slate-700 dark:text-slate-300">
                  <User class="w-4 h-4" />
                  <h4 class="font-bold">Soggetto specifico (personale)</h4>
                </div>
                <p class="text-[13px] text-slate-600 dark:text-slate-400">
                  Il saldo è intestato a una persona sola, e solo a lei verrà chiesto. È la scelta per le compravendite e i cambi di inquilino, quando sai <em>chi</em> ha lasciato scoperto quel numero.
                </p>
              </div>
            </div>
          </section>

          <!-- 4 — Come entrano nel piano rate -->
          <section>
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">Come finiscono nel piano rate</h3>
            <p class="mb-3">
              I saldi non si riscuotono da soli: entrano nel prossimo piano rate che li assorbe. Al momento di crearlo scegli <strong>come</strong> distribuirli, con due menu, «Debiti pregressi» e «Crediti pregressi»:
            </p>
            <p class="mb-3">Il piano di «Rendi incassabili questi saldi» ha un menu solo, «Metodo di distribuzione», con i nomi di prima: «Crea rata separata (Rata 0)», «Somma alla prima rata» e «Spalma su tutte le rate».</p>
            <p class="mb-3">Se la persona ha versato un acconto prima che la gestione avesse una rata, accanto al suo debito c'è «acconto di € 200,00 versato il 20/04/2027»: la prima emissione propone di scalarlo.</p>
            <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800">
              <ul class="space-y-2">
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span><strong>Rata 0 separata (consigliata)</strong> — il pregresso resta leggibile e distinto dalle quote dell'anno.</span>
                </li>
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span><strong>Prima rata</strong> o <strong>Una rata a scelta</strong> — il debito si aggiunge a quella rata, il credito la riduce: meno righe, ma il pregresso si confonde con la competenza dell'anno.</span>
                </li>
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span><strong>Tutte le rate in parti uguali</strong> — più leggero per il condòmino, più difficile da spiegare in assemblea.</span>
                </li>
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span><strong>A esaurimento</strong>, solo per i crediti — il credito scala le rate della stessa unità dalla prima, finché basta: €&nbsp;400,00 di credito e tre rate da €&nbsp;300,00 danno €&nbsp;0,00 · €&nbsp;200,00 · €&nbsp;300,00.</span>
                </li>
              </ul>
            </div>
          </section>

          <section data-testid="guida-saldi-incassabili">
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">Saldi da un altro gestionale</h3>
            <p class="mb-3">
              La pagina dice quanti saldi non sono ancora in un piano rate: quelli a debito, da incassare, e quelli a credito. Il pulsante <strong>«Rendi incassabili questi saldi»</strong> c'è solo se c'è almeno un debito.
            </p>
            <ul class="space-y-2">
              <li class="flex gap-2">
                <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                <span><strong>Quando</strong>: una gestione ha dei saldi iniziali che nessun piano tiene, anche se ha delle voci.</span>
              </li>
              <li class="flex gap-2">
                <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                <span><strong>Perché</strong>: un incasso si registra solo su una rata.</span>
              </li>
              <li class="flex gap-2">
                <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                <span><strong>Che cosa fa</strong>: crea un piano con i soli saldi; le voci della gestione restano libere per il piano del preventivo.</span>
              </li>
              <li class="flex gap-2" data-testid="guida-saldi-crediti">
                <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                <span><strong>I crediti</strong>: li scala il piano della gestione che applica i saldi, quando lo crei o al prossimo «Ricalcola», nelle rate che sceglie per i crediti (il menu «Crediti pregressi» nel nuovo piano rate, il «Metodo di distribuzione» in quello di «Rendi incassabili questi saldi»).</span>
              </li>
              <li class="flex gap-2">
                <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                <span><strong>Altri esercizi</strong>: il totale conta anche i saldi di altri esercizi della gestione: la riga sotto li dice, o, con più gestioni, la riga nel cassetto. Nella creazione del piano sono a parte, e il piano li prende se restano spuntati.</span>
              </li>
              <li class="flex gap-2">
                <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                <span><strong>Stato patrimoniale</strong>: i saldi entrano quando la rata si emette.</span>
              </li>
              <li class="flex gap-2" data-testid="guida-saldi-cassetto">
                <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                <span><strong>Con più gestioni</strong>: da due in su la pagina mostra un riquadro solo, che somma. Il suo pulsante apre il cassetto: una riga per gestione, con il suo «Rendi incassabili questi saldi» se ha un debito; i saldi col lucchetto a parte, in fondo.</span>
              </li>
            </ul>
          </section>

          <!-- 4 bis — L'esercizio terminato (decisione 1105) -->
          <section data-testid="guida-saldi-del-terminato">
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">I saldi dell'esercizio terminato</h3>
            <p class="mb-3"><!-- prova: app/Http/Controllers/Gestionale/Saldi/SaldoInizialeController.php:115 «si correggono finché nessun piano li ha presi» -->Dopo
              l'apertura del nuovo esercizio, in alto ci sono i due esercizi: quello in corso e quello terminato. Nel terminato i saldi si leggono e si correggono.</p>
            <ul class="space-y-2">
              <li class="flex gap-2">
                <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                <span><strong>Si corregge</strong>: il saldo che nessun piano ha preso, con la matita. Il saldo iniziale 2026 di Rossi era € 320,00 e doveva essere € 230,00: si corregge dalla pagina del 2026.</span>
              </li>
              <li class="flex gap-2">
                <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                <span><strong>Si corregge dal piano</strong>: il saldo che un piano ha già preso. Ha il lucchetto, che dice quale piano.</span>
              </li>
              <li class="flex gap-2">
                <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                <span><strong>Non si aggiunge</strong>: un saldo nuovo si scrive nell'esercizio in corso.</span>
              </li>
              <li class="flex gap-2">
                <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                <span><strong>Approvato o bloccato</strong>: non si sceglie, e i suoi saldi non cambiano più.</span>
              </li>
            </ul>
          </section>

          <!-- 5 — Il lucchetto -->
          <section>
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">Il lucchetto: chi lo chiude e quando</h3>
            <p class="mb-3">
              Quando una riga di saldo mostra il lucchetto <Lock class="w-3.5 h-3.5 inline-block -mt-0.5 text-amber-600" /> significa che <strong>un piano rate se l'è presa e l'ha già portata fuori</strong>. Non è un blocco generico: ha un proprietario preciso, e la modale te ne dice il nome.
            </p>
            <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800">
              <ul class="space-y-2">
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span><strong>Non scatta alla creazione del piano.</strong> Finché il piano è solo generato, i saldi restano modificabili ed eliminabili: a quel punto il sistema è ancora disposto a buttare via tutte le quote e a riscriverle, ed è quello che fa «Ricalcola».</span>
                </li>
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span><strong>Scatta all'emissione, al primo incasso, o quando un passaggio di titolarità prende il piano nel suo conguaglio.</strong> Da lì il numero è uscito dallo studio — è a giornale, qualcuno l'ha pagato, o un conguaglio l'ha già diviso fra chi esce e chi entra — e non si riscrive più: si rettifica.</span>
                </li>
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span><strong>Vale per la singola riga</strong>, non per l'intera gestione. Se un saldo è finito in un piano emesso, gli altri della stessa gestione restano liberi: puoi ancora aggiungere, correggere ed eliminare.</span>
                </li>
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span><strong>Si riapre da solo.</strong> Quando il piano rate che lo teneva torna a potersi riscrivere, il lucchetto cade e il saldo torna correggibile, ma resta di quel piano: dopo averlo corretto premi «Ricalcola» sul piano, perché le quote già generate non si aggiornano da sole. Se invece il piano viene eliminato, il saldo torna libero per il piano successivo.</span>
                </li>
              </ul>
            </div>
          </section>

          <!-- 6 — Correggere dopo -->
          <section>
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">Ho sbagliato un saldo già bloccato</h3>
            <p class="mb-3">
              Dipende da perché il piano che l'ha assorbito non si riscrive più: il riquadro del lucchetto lo dice, con il rimedio.
            </p>
            <div class="space-y-3">
              <div class="p-4 bg-white dark:bg-slate-900 rounded-lg border shadow-sm">
                <h4 class="font-bold text-slate-800 dark:text-slate-200 mb-1">Rate emesse, nessun incasso</h4>
                <p class="text-[13px] text-slate-600 dark:text-slate-400">
                  Apri il piano rate e <strong>annulla le emissioni</strong>: il saldo torna modificabile senza bisogno di eliminare il piano. Un piano con rate emesse, del resto, non si elimina finché le emissioni non sono annullate.
                </p>
              </div>
              <div class="p-4 bg-white dark:bg-slate-900 rounded-lg border shadow-sm">
                <h4 class="font-bold text-slate-800 dark:text-slate-200 mb-1">Il piano è preso da un passaggio di titolarità</h4>
                <p class="text-[13px] text-slate-600 dark:text-slate-400">
                  Il riquadro nomina il passaggio e la sua unità. Annullare le emissioni non basta: il piano si riapre annullando il passaggio dallo storico della sua unità (e le emissioni, se ne ha); corretto il saldo, il passaggio si registra di nuovo. Se il piano non va riaperto, resta la rettifica qui sotto.
                </p>
              </div>
              <div class="p-4 bg-white dark:bg-slate-900 rounded-lg border shadow-sm">
                <h4 class="font-bold text-slate-800 dark:text-slate-200 mb-1">Incassi già registrati</h4>
                <p class="text-[13px] text-slate-600 dark:text-slate-400">
                  Il passato non si riscrive: registra un <strong>Movimento di Storno</strong> che compensa l'errore, cioè un nuovo debito o un nuovo credito che porta il netto al valore giusto. Il Libro Giornale resta integro e la correzione resta visibile a chi la rileggerà.
                </p>
              </div>
            </div>
            <div class="mt-4 p-4 rounded-lg bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-900 flex gap-3 text-[13px]">
              <TriangleAlert class="w-5 h-5 text-amber-600 shrink-0" />
              <div>
                <strong>Non serve eliminare il piano per correggere un saldo.</strong> È la strada più drastica e quasi mai la più breve: quando il piano è fermo solo per le emissioni, annullarle basta, e ti lascia il piano con tutte le sue impostazioni.
              </div>
            </div>
          </section>

          <!-- 7 — Lucchetto orfano -->
          <section>
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">Un lucchetto che nessuno rivendica</h3>
            <ul class="mb-3 space-y-2" data-testid="guida-saldi-lucchetti-senza-piano">
              <li class="flex gap-2">
                <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                <span>La pagina li conta sopra l'elenco delle unità e dice quali sono.</span>
              </li>
              <li class="flex gap-2">
                <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                <span><strong>Che cosa comporta</strong>: finché il lucchetto resta chiuso, nessuna rata li chiede.</span>
              </li>
              <li class="flex gap-2">
                <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                <span><strong>Come si riaprono</strong>: il nome dell'unità nel riquadro la apre, o nel cassetto con più gestioni; poi il lucchetto della riga.</span>
              </li>
            </ul>
            <p class="mb-3">
              Su contabilità create con versioni precedenti può capitare di trovare una riga bloccata senza che nessun piano rate la reclami: il piano che l'aveva presa è stato cancellato o ricalcolato, e il lucchetto è rimasto chiuso da solo.
            </p>
            <div class="p-4 rounded-lg bg-emerald-50 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-900 flex gap-3 text-[13px]">
              <LockKeyholeOpen class="w-5 h-5 text-emerald-600 shrink-0" />
              <div>
                In quel caso la modale mostra un pulsante di <strong>sblocco</strong>: il saldo torna libero e la gestione si riallinea da sé. È sicuro, perché nessun piano lo sta usando.
              </div>
            </div>
            <p class="mt-3 mb-2">Lo sblocco manuale viene invece rifiutato in due casi, ed entrambi sono corretti:</p>
            <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800">
              <ul class="space-y-2">
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span><strong>Se un piano lo rivendica davvero</strong>, la strada resta agire su quel piano come dice il riquadro del lucchetto: annullare, nell'ordine che indica, ciò che lo tiene fermo (i movimenti sulle sue quote, le emissioni, il passaggio di titolarità che l'ha preso nel conguaglio), non forzare la riga.</span>
                </li>
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span><strong>Se è un debito verso un fornitore</strong> e non di un condòmino: vive in questa tabella ma sta volutamente fuori dai piani rate, quindi non è un lucchetto da aprire.</span>
                </li>
              </ul>
            </div>
          </section>

          <!-- 8 — B2: la coppia del conguaglio di un passaggio -->
          <section>
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">La coppia di un passaggio di titolarità</h3>
            <p class="mb-2">Quando registri un passaggio (vendita, successione, locazione, usufrutto) e su quell'unità ci sono rate già emesse a chi esce, il programma scrive qui <strong>righe di segno opposto che sommano zero, una coppia per ogni persona che entra</strong>:</p>
            <ul class="mb-2 list-disc space-y-1 pl-5">
              <li>di solito un credito a chi esce e un debito uguale a chi entra (alla fine di una locazione senza un nuovo inquilino, a chi paga al posto dell'inquilino);</li>
              <li>per la parte di quota che spetta a chi entra in proporzione ai giorni, o il contrario se le rate in bozza che riceve valgono più dei suoi giorni.</li>
            </ul>
            <p class="mb-3">Portano un lucchetto viola e la dicitura «conguaglio di un passaggio».</p>
            <div class="mb-3 rounded-xl border border-slate-200 p-4 text-[13px] dark:border-slate-800">
              <p class="font-semibold text-slate-900 dark:text-white">Se il piano ha emesso a giornale solo alcune rate</p>
              <p class="mt-1">Quel piano non si ricalcola più: nella vendita e nella successione le sue bozze che scadono dal giorno del passaggio passano a chi entra con lo stesso importo (restano a chi esce le altre, per esempio quelle già pagate), e la coppia regola la differenza.</p>
            </div>
            <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800">
              <ul class="space-y-2">
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span><strong>Non si modificano e non si cancellano una alla volta</strong>: la somma non farebbe più zero. Il prossimo piano rate della gestione le assorbe nella Rata 0 come qualunque saldo.</span>
                </li>
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span><strong>Chi esce con un credito</strong> lo vede nel suo estratto conto quando un piano ha assorbito la coppia: da lì si compensa su altre rate o si rimborsa dalla cassa.</span>
                </li>
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span><strong>Una parte che il programma non sposta</strong> (un passaggio che si ferma su una parte, il defunto che un piano calcola ancora) si passa a mano con saldi legati al passaggio: vedi «Il saldo legato a un passaggio», qui sotto.</span>
                </li>
              </ul>
            </div>
            <div class="mt-3 rounded-xl border border-slate-200 p-4 dark:border-slate-800">
              <p class="font-semibold text-slate-900 dark:text-white">Se le parti hanno regolato il conguaglio in un altro modo</p>
              <p class="mt-1 text-[13px] text-slate-600 dark:text-slate-400">Per esempio nel prezzo, con un accordo scritto:</p>
              <p class="mt-1 text-[13px] text-slate-600 dark:text-slate-400">si annulla dallo storico dell'unità — Titolari → Storico → «Passaggi registrati» — con una nota: le sue righe spariscono insieme.</p>
              <p class="mt-2 text-[13px] text-slate-600 dark:text-slate-400">Solo finché nessun piano le ha assorbite; dopo, se il piano non ha emesso nulla, si riporta in bozza e si elimina, altrimenti resta un saldo manuale di segno opposto, legato a quel passaggio.</p>
              <p class="mt-2 text-[13px] text-slate-600 dark:text-slate-400">Nella successione con l'arretrato a nome del defunto e alla fine di una locazione, con un nuovo inquilino o senza, quando il conguaglio ha righe da proporre, si sceglie alla registrazione se scriverlo: con «Non scriverlo» le righe non nascono affatto.</p>
            </div>
          </section>

          <!-- 9 — Il saldo legato a un passaggio -->
          <section>
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">Il saldo legato a un passaggio</h3>
            <p class="mb-3">
              A volte un passaggio di titolarità lascia una parte che il programma <strong>non sposta da sé</strong>: lo dice con la cifra il pannello «Cosa cambierà» prima di registrarlo, e poi lo storico dell'unità. Quella parte la passi tu, da qui, con <strong>due saldi legati al passaggio</strong>: un credito a chi la deve avere e un debito della stessa cifra a chi la deve pagare.
            </p>
            <div class="p-4 rounded-lg bg-indigo-50 dark:bg-indigo-950/30 border border-indigo-200 dark:border-indigo-900 text-[13px] mb-3">
              <p class="font-semibold">Un esempio.</p>
              <p class="mt-1">Ines, inquilina di Ugo, lascia l'appartamento il 1 luglio: con «Scrivi il conguaglio» i giorni dopo la sua uscita passano a Ugo, € 181,48.</p>
              <p class="mt-2">Il 1 novembre Ugo vende a Elsa.</p>
              <p class="mt-2">I giorni dal 1 novembre ora sono di Elsa, ma il programma non sposta la coppia della fine della locazione: € 60,16 restano a carico di Ugo, e il pannello della vendita lo dice.</p> <p class="mt-2">Se toccano a Elsa, da qui apri «Aggiungi credito», scegli «Soggetto specifico» e spunta «Legato a un passaggio»: la vendita del 1 novembre, Ugo, € 60,16. Poi «Aggiungi debito»: la stessa vendita, Elsa, € 60,16.</p>
              <p class="mt-2">Il prossimo piano rate della gestione che applica i saldi li assorbe: a Ugo toglie € 60,16, a Elsa li chiede.</p>
            </div>
            <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800">
              <ul class="space-y-2">
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span><strong>Una riga per persona</strong>, sulla stessa gestione e sulla stessa unità della parte. Il menu del passaggio offre quelli dell'unità e segnala quelli che hanno una parte da regolare a mano.</span>
                </li>
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span><strong>Non occupa il posto del riporto.</strong> C'è un solo saldo per persona, gestione, unità ed esercizio, senza contare quelli scritti da un passaggio né quelli legati a un passaggio: lo scrivi anche a chi ha già il suo. Per la stessa persona e lo stesso passaggio, finché il primo si modifica, ce n'è uno solo: si corregge quello.</span>
                </li>
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span><strong>Se annulli il passaggio, si tolgono con lui.</strong> Se un piano rate li ha già assorbiti, il passaggio non si annulla finché quel piano non è eliminato (il lucchetto si riapre).</span>
                </li>
              </ul>
            </div>
            <div class="mt-3 rounded-xl border border-slate-200 p-4 dark:border-slate-800">
              <p class="font-semibold text-slate-900 dark:text-white">Se la parte poi cambia</p>
              <p class="mt-1 text-[13px] text-slate-600 dark:text-slate-400">La parte può cambiare per un inizio di locazione che la riduce o la azzera, per la fine del conduttore che la fa risalire, o per l'annullamento di un altro passaggio o del conguaglio.</p>
              <p class="mt-2 text-[13px] text-slate-600 dark:text-slate-400">In questi casi il programma non tocca i saldi: la frase del passaggio dice, per ogni persona, quanto sommano oggi i suoi saldi legati e quanto vale la sua parte, e quali non si modificano più (in un piano che non si riscrive più, o in un esercizio che non è quello aperto).</p> <p class="mt-2 text-[13px] text-slate-600 dark:text-slate-400">Chi ha un saldo legato che si modifica lo corregge qui; chi non ne ha uno registra qui la differenza con un saldo legato in più.</p>
              <p class="mt-3 font-semibold text-slate-900 dark:text-white">Quando la frase non può dirlo</p>
              <ul class="mt-1 list-disc space-y-1.5 pl-5 text-[13px] text-slate-600 dark:text-slate-400">
                <li>Se la frase non sa a chi spetta la parte (una seconda vendita dopo una fermata: a chi ha le righe della coppia, o a chi esce se la fermata di prima è già stata regolata) li nomina tutti e due;</li> <li>se la parte non si legge da sola (per esempio una seconda vendita dopo una fermata insieme a una fermata normale sulle stesse persone), non la dice e indica che cosa correggere se i saldi non sono la parte.</li>
              </ul>
            </div>
          </section>

          <!-- 10 — L'origine del pregresso -->
          <section data-testid="guida-origine-del-pregresso">
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">Dichiara l'origine del pregresso</h3>
            <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800">
              <ul class="space-y-2">
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span><strong>A che cosa serve.</strong> Dice di quando è il debito riportato da prima. L'elenco delle rate scadute ne conta la fascia di ritardo e le date dei sei mesi per agire. L'importo del saldo non cambia, nemmeno per un saldo che un piano rate ha già preso, né il lucchetto.</span>
                </li>
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span><strong>Quando si usa.</strong> Accanto a ogni saldo a debito c'è la sua origine, salvo le righe portate da una chiusura, che hanno già la loro.</span>
                </li>
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span>«origine non dichiarata» vuol dire che nessuno l'ha detta: un saldo scritto lasciando «Non dichiarata» nel campo «Origine del pregresso (facoltativa)», o arrivato da un'importazione che non diceva il suo esercizio, o ne diceva uno che il condominio non ha.</span>
                </li>
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span>Senza origine il debito conta come il più vecchio: «oltre 90 giorni», senza un numero di giorni e senza le date dei sei mesi.</span>
                </li>
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span><strong>Per un saldo</strong>: un clic sulla sua origine, accanto alla cifra, apre la finestra con quel saldo già scelto.</span>
                </li>
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span><strong>Per tanti</strong>: il pulsante «Dichiara l'origine», nella testata della pagina, apre la finestra con tutti i saldi a debito dei condòmini, di tutte le unità, senza nessuno già scelto; le righe portate da una chiusura non ci sono.</span>
                </li>
              </ul>
              <div class="my-3">
                  <p class="mb-2 font-semibold text-slate-900 dark:text-white">Le voci del menu «Origine»</p>
                  <div class=" overflow-hidden rounded-xl border border-slate-200 dark:border-slate-800">
                    <div class="border-b border-slate-100 p-3 last:border-b-0 dark:border-slate-800">
                      <p class="font-semibold text-slate-900 dark:text-white">Un esercizio del condominio</p>
                      <p class="mt-1 text-[13px] text-slate-600 dark:text-slate-400">Il debito è di quell'esercizio.</p>
                    </div>
                    <div class="border-b border-slate-100 p-3 last:border-b-0 dark:border-slate-800">
                      <p class="font-semibold text-slate-900 dark:text-white">«Dovuto con questo piano»</p>
                      <p class="mt-1 text-[13px] text-slate-600 dark:text-slate-400">Il debito si chiede adesso, con questo piano (per esempio un conguaglio), e i giorni si contano dalla scadenza della rata.</p>
                    </div>
                    <div class="border-b border-slate-100 p-3 last:border-b-0 dark:border-slate-800">
                      <p class="font-semibold text-slate-900 dark:text-white">«Prima del primo esercizio»</p>
                      <p class="mt-1 text-[13px] text-slate-600 dark:text-slate-400">Più vecchio del primo esercizio che il programma conosce.</p>
                    </div>
                    <div class="border-b border-slate-100 p-3 last:border-b-0 dark:border-slate-800">
                      <p class="font-semibold text-slate-900 dark:text-white">«Togli l'origine (non dichiarata)»</p>
                      <p class="mt-1 text-[13px] text-slate-600 dark:text-slate-400">Il saldo torna senza origine.</p>
                    </div>
                  </div>
                  <p class="mt-2">Nessuna voce è già scelta.</p>
              </div>
              <ul class="space-y-2">
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span>Se il saldo contiene debiti di più esercizi, dichiara il più vecchio: l'elenco conta da quello.</span>
                </li>
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span>«Solo quelli senza origine» mostra solo i saldi che non l'hanno; «Scegli tutti i N» sceglie i saldi che vedi, e «Togli tutti» li toglie. Il pulsante in fondo dice quanti saldi riceve la voce, e resta spento finché mancano la voce o un saldo.</span>
                </li>
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span><strong>Da «Rate scadute».</strong> Nella riga di una persona con un pregresso di origine non dichiarata c'è «dichiarala dai saldi»: apre questa pagina con la finestra, e con i saldi a debito di quella persona senza origine già scelti, di tutte le sue unità. Prima di confermare puoi togliere quelli che non vuoi: niente si dichiara senza la tua scelta.</span>
                </li>
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span>Resta chi ha dichiarato l'origine e quando, perché l'origine cambia la fascia e le date dei sei mesi anche di rate già emesse. Il messaggio dopo la conferma dice che l'importo non cambia.</span>
                </li>
              </ul>
            </div>
          </section>

          <!-- 11 — Un errore in un anno chiuso (1.13.0-beta.2, decisione 1231 (2)) -->
          <section data-testid="guida-errore-anno-chiuso">
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">Un errore in un anno chiuso</h3>
            <p class="mb-3">
              In un esercizio approvato o bloccato la quota di un'unità non cambia più: il rendiconto è quello. Se era sbagliata, i conti si pareggiano
              <strong>nell'anno in corso</strong>, con due saldi da qui; la quota giusta si scrive dal primo giorno dell'anno in corso.
            </p>
            <div class="p-4 rounded-lg bg-indigo-50 dark:bg-indigo-950/30 border border-indigo-200 dark:border-indigo-900 text-[13px] mb-3">
              <p class="font-semibold">Un esempio.</p>
              <p class="mt-1">Nel 2026, bloccato, Rossi risultava al 100 % dell'unità invece del 50 % con Verdi: ha pagato € 1.200,00 invece di € 600,00.</p>
              <p class="mt-2">Nel 2027, in corso, da qui apri «Aggiungi credito», scegli «Soggetto specifico», Rossi, € 600,00, e nella «Nota (facoltativa)» scrivi perché, per esempio «quota del 2026 al 50 %».</p>
              <p class="mt-2">Poi «Aggiungi debito»: Verdi, € 600,00, con la stessa nota.</p>
              <p class="mt-2">Il prossimo piano rate della gestione li prende: a Rossi toglie € 600,00, a Verdi li chiede. Dal 01/01/2027 la quota è al 50 % per tutti e due.</p>
            </div>
          </section>

          <!-- 12 — Le righe che vengono dalla chiusura (1.13.0-beta.3, tappa 4a) -->
          <section data-testid="guida-riporto-della-chiusura">
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">Le righe «dal 2026»</h3>
            <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800">
              <ul class="space-y-2">
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span>Sono il conguaglio che la chiusura dell'esercizio ha portato nel nuovo: una riga per persona, unità e gestione.</span>
                </li>
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span>Hanno il lucchetto e non si modificano, non si sbloccano e non si eliminano da qui: si tolgono con «Annulla l'approvazione» o «Rifai le scelte». Dopo «Blocca» non si tolgono più: una correzione si fa con un saldo scritto a mano nell'esercizio in corso.</span>
                </li>
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span>Quel saldo non cambia le rate già emesse, e un piano che ne ha non lo prende: lo prende il prossimo piano della gestione che applica i saldi. Il messaggio dopo il saldo, o dopo una sua modifica, lo dice, con il nome del piano.</span>
                </li>
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span>Non occupano il posto di un saldo scritto a mano: la persona può avere anche il suo, e le due righe si sommano.</span>
                </li>
                <li class="flex gap-2">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span>Il piano rate del nuovo esercizio le prende come ogni saldo libero.</span>
                </li>
                <!-- Coda 1115: la scritta della riga porta al conguaglio da cui viene. -->
                <li class="flex gap-2" data-testid="guida-da-dove-viene-il-riporto">
                  <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                  <span>La scritta sotto la riga porta al conguaglio da cui viene. Per esempio, sotto i € 100,00 di Rossi c'è Dal 2026: conguaglio € 100,00; un clic apre la scheda «Conguaglio» del 2026 con le sole righe di Rossi, e sopra la cifra riportata.</span>
                </li>
              </ul>
            </div>
          </section>

        </div>
      </div>
    </SheetContent>
  </Sheet>
</template>
