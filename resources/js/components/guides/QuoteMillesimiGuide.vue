<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Guida della pagina «Associazione millesimi».
 *
 * Scritta nella beta.61, che a quella pagina ha aggiunto parecchio: l'associazione in blocco con
 * anteprima, la ricerca e l'ordinamento, il «+» sull'ultima riga, e soprattutto il millesimo che
 * si può lasciare vuoto.
 *
 * ⚠️ **Metà di questa guida spiega tre distinzioni che non si indovinano**, e che il programma
 * tratta in modo diverso pur mostrandole quasi uguali: riga assente, valore zero e valore vuoto.
 * Prima della beta.61 le prime due erano indistinguibili e la terza non esisteva. È il genere di
 * cosa che, non detta, si scopre al primo riparto sbagliato.
 *
 * La voce «Incolla da un foglio» racconta un caso, e dice le due cose che la finestra chiede
 * invece di indovinare: quale colonna sono i valori, e che cosa vuol dire il punto.
 */
import { Sheet, SheetContent, SheetHeader, SheetTitle, SheetDescription } from '@/components/ui/sheet';
import { ChevronRight, ClipboardPaste, Hash, Layers, Plus, Search, AlertTriangle, Check } from 'lucide-vue-next';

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
              <Hash class="w-6 h-6" />
            </div>
            <SheetTitle class="text-2xl font-extrabold tracking-tight">Guida: assegnare i millesimi</SheetTitle>
          </div>
          <SheetDescription class="text-base text-slate-600 dark:text-slate-400">
            Come associare le unità a una tabella, cosa succede se un millesimo manca, e perché
            una riga vuota e uno zero non sono la stessa cosa.
          </SheetDescription>
        </SheetHeader>

        <div class="space-y-8 text-sm text-slate-700 dark:text-slate-300">

          <section>
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">Associare le unità</h3>
            <p class="mb-3">
              Questa pagina non crea le unità immobiliari: le <strong>associa</strong>. Il tetto è
              quindi il numero di unità presenti in anagrafica, e il contatore in alto dice sempre
              quante ne restano da associare.
            </p>
            <div class="grid gap-4 md:grid-cols-2">
              <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800">
                <h4 class="font-bold text-slate-900 dark:text-white mb-2 flex items-center gap-2">
                  <Layers class="w-4 h-4" /> Associa in blocco
                </h4>
                <p class="leading-relaxed text-[13px]">
                  Aggiunge molte unità insieme. Puoi prenderle <strong>tutte</strong> o
                  raggrupparle per palazzina, scala o tipologia — compaiono solo i criteri che in
                  questo condominio hanno davvero dei dati. Prima di confermare vedi
                  <strong>l'elenco delle unità</strong>, con le caselle già spuntate: togli quelle
                  che non vuoi e il pulsante ti dice quante ne entreranno.
                </p>
              </div>
              <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800">
                <h4 class="font-bold text-slate-900 dark:text-white mb-2 flex items-center gap-2">
                  <Plus class="w-4 h-4" /> Aggiungi immobile
                </h4>
                <p class="leading-relaxed text-[13px]">
                  Aggiunge <strong>una</strong> riga per volta, da scegliere nella tendina. Lo
                  stesso pulsante lo trovi anche accanto al cestino dell'<strong>ultima riga</strong>:
                  serve a non dover risalire in cima ogni volta che ne aggiungi un'altra.
                </p>
              </div>
            </div>
          </section>

          <section data-guida="incolla-da-un-foglio">
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2">
              <ClipboardPaste class="w-5 h-5 text-slate-500" />
              Incolla da un foglio
            </h3>
            <p class="mb-3">
              I millesimi arrivano quasi sempre in un foglio di calcolo, dal tecnico che ha redatto
              la tabella o dall'amministratore di prima. Invece di batterli uno a uno, seleziona nel
              foglio <strong>la colonna delle unità e quella dei valori</strong>, copia, e incolla
              nella finestra di «Incolla da un foglio».
            </p>
            <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800 mb-3">
              <h4 class="font-bold text-slate-900 dark:text-white mb-2">Un caso</h4>
              <p class="leading-relaxed text-[13px] mb-2">
                Il tecnico ti manda la tabella di proprietà della palazzina B: quindici righe, con
                «Appartamento 1 — 94,91», «Appartamento 2 — 95,97» e così via. Associ in blocco le
                unità della palazzina B, apri «Incolla da un foglio» e incolli le due colonne.
              </p>
              <p class="leading-relaxed text-[13px] mb-0">
                La finestra ti mostra, riga per riga, l'unità che ha riconosciuto, il valore che ha
                <strong>adesso</strong> e quello <strong>letto dal foglio</strong>. Quattordici
                righe sono riconosciute; una, «Apartamento 15» con un refuso, è nel riquadro delle
                righe da guardare. Premi «Applica 14 valori», correggi a mano la quindicesima e
                salvi.
              </p>
            </div>
            <ul class="space-y-2 mb-3">
              <li class="flex gap-2">
                <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                <span><strong>L'unità</strong> si riconosce dal nome, oppure dai dati catastali scritti <em>particella/subalterno</em> (658/10). Si cerca prima fra le unità già nell'elenco: se più palazzine hanno un «Appartamento 1», associa prima quelle della palazzina giusta.</span>
              </li>
              <li class="flex gap-2">
                <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                <span><strong>Più colonne di valori</strong> (proprietà, scale, ascensore): la finestra ti chiede quale è quella di questa tabella. Non prende l'ultima da sola.</span>
              </li>
              <li class="flex gap-2">
                <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                <span><strong>Il punto e la virgola</strong>: «94,91» e «94.91» si leggono allo stesso modo. Se nel foglio c'è solo «1.250», che può essere milleduecentocinquanta o uno virgola venticinque, la finestra ti mostra le due letture e scegli tu.</span>
              </li>
            </ul>
            <div class="bg-blue-50 dark:bg-blue-900/20 p-4 rounded-xl border border-blue-100 dark:border-blue-900/50">
              <p class="text-blue-800 dark:text-blue-200/80 leading-relaxed text-[13px] mb-0">
                <strong>«Applica» non salva.</strong> I valori entrano nell'elenco, dove li vedi e
                li puoi correggere, e il totale in fondo li conta subito. Le righe che il foglio non
                nomina restano come sono. Si salva tutto con «Salva quote», come sempre.
              </p>
            </div>
          </section>

          <section>
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">
              Vuoto, zero, riga assente: tre cose diverse
            </h3>
            <p class="mb-4">
              Sono la distinzione più importante di questa pagina, e il programma le tratta in modo
              diverso anche se a schermo si somigliano.
            </p>
            <div class="space-y-3">
              <div class="bg-amber-50 dark:bg-amber-900/20 p-4 rounded-xl border border-amber-100 dark:border-amber-900/50">
                <h4 class="font-bold text-amber-900 dark:text-amber-300 mb-1">Casella vuota — «non l'ho ancora compilato»</h4>
                <p class="text-amber-800 dark:text-amber-200/80 leading-relaxed text-[13px]">
                  Si salva senza problemi: puoi associare le unità oggi e scrivere i millesimi
                  quando arrivano dal tecnico, anche in più sedute. Il contatore in alto ti ricorda
                  quante righe restano da compilare, e <strong>alla generazione del piano rate il
                  programma si ferma</strong> per avvisarti.
                </p>
              </div>
              <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800">
                <h4 class="font-bold text-slate-900 dark:text-white mb-1">Zero — «questa unità non partecipa»</h4>
                <div class="space-y-2 leading-relaxed text-[13px]">
                  <!--
                    ⚠️ **L'esempio è cambiato nella beta.63, e la ragione va scritta.** Prima diceva
                    «l'ascensore che i piani terra non pagano, le scale che non riguardano il negozio
                    con ingresso su strada». Non è una spiegazione del campo: è una **qualificazione
                    giuridica**, ed è sbagliata. L'art. 1124 c.c. divide la spesa metà per valore e
                    metà per altezza di piano: il piano terra non paga la metà per altezza, ma paga
                    quella per valore, e l'esonero totale richiede un titolo. Cass. civ. sez. II
                    4 dicembre 2025 n. 31675 ha annullato una delibera che ripartiva la sostituzione
                    degli ascensori solo per altezza, escludendo i locali terranei.

                    Il principio del prodotto è che **il gestionale applica la tabella, non la
                    redige** — la guida delle tabelle lo dichiara già per l'art. 1124. Questa frase
                    entrava nello stesso territorio dalla porta di servizio. L'esempio nuovo descrive
                    cosa fa il campo senza qualificare nessun caso.
                  -->
                  <ul class="list-disc space-y-1 pl-4">
                    <li>
                      È una scelta dichiarata, ed è legittima: è la forma delle tabelle parziali, quelle
                      di un impianto o di una scala che servono solo una parte del fabbricato, dove chi
                      resta fuori non concorre alla spesa.
                    </li>
                    <li>
                      L'unità resta fuori dal riparto e
                      <strong>non compare nessun avviso</strong>, perché non c'è niente da segnalare.
                    </li>
                  </ul>
                  <p>
                    <em>Quali unità restino fuori lo decide il titolo — il regolamento, la delibera,
                    la tabella redatta dal tecnico —, non il programma: qui si scrive il risultato di
                    quella decisione.</em>
                  </p>
                </div>
              </div>
              <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800">
                <h4 class="font-bold text-slate-900 dark:text-white mb-1">Riga assente — «non partecipa», detto togliendo la riga</h4>
                <p class="leading-relaxed text-[13px]">
                  Ha lo stesso identico effetto dello zero. È il modo in cui le tabelle parziali
                  arrivano dall'importazione, ed è quello che consigliamo: una tabella con meno
                  righe si legge meglio di una piena di zeri.
                </p>
              </div>
            </div>
          </section>

          <!-- «Riporta a 1000» (Coda 1016): a schema, ogni voce con la riga di codice che la prova. -->
          <section data-guida="riporta-a-1000">
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">Riporta a 1000</h3>
            <ul class="space-y-2">
              <li class="flex gap-2"><!-- prova: resources/js/pages/gestionale/tabelle/quote/QuoteList.vue:853 «Porta i valori a 1000 in proporzione, con i decimali della tabella.» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>«Riporta a 1000», accanto a «Incolla da un foglio», porta i valori della griglia a 1000 in proporzione, con i decimali della tabella.</span></li>
              <li class="flex gap-2"><!-- prova: resources/js/pages/gestionale/tabelle/quote/QuoteList.vue:852 «si salvano con «Salva quote»» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>Non salva: i valori cambiano nella griglia e si salvano con «Salva quote».</span></li>
              <li class="flex gap-2"><!-- prova: resources/js/lib/gestionale/tabelle/tabellaConAlcuneUnita.ts:99 «Il totale è già 1000.» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>Il pulsante è spento se il totale è zero o è già 1000, e il suggerimento dice quale dei due.</span></li>
              <li class="flex gap-2"><!-- prova: resources/js/pages/gestionale/tabelle/quote/QuoteList.vue:852 «arrotondati a interi» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>Se la tabella non ha decimali i valori diventano interi, e le quote possono cambiare.</span></li>
              <li class="flex gap-2"><!-- prova: resources/js/lib/gestionale/tabelle/tabellaConAlcuneUnita.ts:332 «andrebbe a 0 e non pagherebbe niente» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>Se un valore maggiore di zero andrebbe a zero, la griglia non cambia e la pagina dice quale unità: aumenta i decimali della tabella o lascia i valori.</span></li>
            </ul>
          </section>

          <!-- «Da quando valgono?» (Coda 956): a schema, ogni voce con la riga di codice che la prova. -->
          <section data-guida="da-quando-valgono">
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">Da quando valgono i nuovi millesimi</h3>
            <ul class="space-y-2">
              <li class="flex gap-2"><!-- prova: app/Services/Gestionale/MillesimiConIlTerminato.php:827 «Da quando valgono i nuovi millesimi?» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>Se un esercizio già fatto ha spese su questa tabella, «Salva quote» chiede da quando valgono i nuovi millesimi.</span></li>
              <li class="flex gap-2"><!-- prova: app/Services/Gestionale/MillesimiConIlTerminato.php:780 «si divide ancora» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>«Dal 2027» lascia il 2026 con i millesimi di prima. Le rate già chieste non cambiano.</span></li>
              <li class="flex gap-2"><!-- prova: app/Services/Gestionale/MillesimiConIlTerminato.php:799 «È la correzione di un errore» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>«Anche per il 2026» è la correzione di un errore: il 2026 si ricalcola con i millesimi nuovi, e la finestra dice di quanto cambia il conguaglio di ogni persona.</span></li>
              <li class="flex gap-2"><!-- prova: app/Services/Gestionale/MillesimiConIlTerminato.php:804 «$segnata = $consumi ||» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>Per i consumi (metri cubi, kilowatt, persone) «Anche per il 2026» è già segnata, e la finestra compare anche se nessuna cifra cambia.</span></li>
              <li class="flex gap-2"><!-- prova: resources/js/components/gestionale/DaQuandoValgonoDialog.vue:34 «emit('annulla')» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>«Annulla» lascia tutto com'era, anche la griglia.</span></li>
              <li class="flex gap-2"><!-- prova: app/Services/Gestionale/MillesimiConIlTerminato.php:835 «Un anno approvato non cambia mai.» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>Un anno approvato non cambia mai.</span></li>
              <li class="flex gap-2"><!-- prova: app/Services/Gestionale/MillesimiDellEsercizio.php:194 «public function valori» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>Ogni spesa si divide con i millesimi dell'anno in cui è scritta, anche una nota di credito: scritta nel 2027 per una fattura del 2026, si divide con quelli del 2027.</span></li>
              <li class="flex gap-2"><!-- prova: app/Services/Gestionale/MillesimiConIlTerminato.php:888 «dell\'anno della delibera, il » --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>Un'opera straordinaria si divide tutta con i millesimi dell'anno della delibera. Finché non è conguagliata la finestra la nomina: «Dal 2027» la lascia com'è, «Anche per il 2026» la divide tutta con quelli nuovi.</span></li>
              <li class="flex gap-2"><!-- prova: app/Services/Gestionale/MillesimiConIlTerminato.php:819 « ancora spese né rate.» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>Se l'opera non ha ancora spese né rate, «Anche per il 2026» è già segnata.</span></li>
              <li class="flex gap-2"><!-- prova: app/Services/Gestionale/MillesimiConIlTerminato.php:885 «ancora la data della delibera: » --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>Se l'opera non ha ancora un piano con la delibera, la scelta vale per quando la scrivi: con la delibera nel 2026 si dividerà come hai scelto.</span></li>
              <li class="flex gap-2"><!-- prova: app/Services/Gestionale/MillesimiConIlTerminato.php:869 «: è già conguagliata nel » --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>Un riscaldamento a cavallo di due anni, già conguagliato in un anno approvato, resta con i millesimi di prima anche con «Anche per il 2026». La finestra lo dice.</span></li>
              <li class="flex gap-2"><!-- prova: resources/js/components/gestionale/DaQuandoRiga.vue:76 «Usa questi anche per il» --><ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" /><span>Dopo «Dal 2027» la griglia ha una colonna «2026», in sola lettura, con i millesimi di prima; le unità diverse hanno il fondo segnato. «Nascondi il 2026» toglie la colonna e lascia la frase. «Usa questi anche per il 2026» calcola le cifre al clic e le conferma nella finestra.</span></li>
            </ul>
          </section>

          <section>
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2">
              <AlertTriangle class="w-5 h-5 text-amber-500" />
              Cosa succede se un millesimo manca
            </h3>
            <p class="mb-3">
              Il motore ripartisce sempre <strong>il 100% della spesa</strong>, dividendola sulla
              somma effettiva della tabella — non su 1000. Quindi un'unità senza millesimo non paga
              zero: <strong>sparisce dal piano</strong>, e la sua quota la pagano le altre.
            </p>
            <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800">
              <p class="text-[13px] leading-relaxed">
                Con dieci unità, nove compilate e una dimenticata, ciascuno dei nove si vede
                addebitare <strong>€ 1.111,11 invece di € 1.000,00</strong> — e il totale del piano
                resta identico al preventivo, quindi nessun controllo contabile ha nulla da dire.
              </p>
            </div>
            <p class="mt-3">
              Per questo, se generi un piano rate con dei millesimi ancora vuoti, il programma si
              ferma, ti dice <strong>quale unità e in quale tabella</strong>, e ti porta qui a
              sistemare. Puoi procedere lo stesso — la decisione resta tua — ma scrivendo il
              perché, che resta agli atti del piano.
            </p>
            <div class="bg-amber-50 dark:bg-amber-900/20 p-4 rounded-xl border border-amber-100 dark:border-amber-900/50 mt-3">
              <p class="text-amber-800 dark:text-amber-200/80 leading-relaxed text-[13px] mb-0">
                <strong>Ma la finestra per rimediare si chiude.</strong> Finché non emetti le rate e non
                arriva il primo incasso puoi compilare i millesimi e rigenerare il piano. Dopo, il
                ricalcolo si blocca: per correggerlo dovresti prima annullare gli incassi o le emissioni.
                Se i millesimi ti mancano ancora, spesso conviene aspettare a emettere.
              </p>
            </div>
          </section>

          <section>
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2">
              <Search class="w-5 h-5 text-slate-500" />
              Cercare e ordinare
            </h3>
            <p class="mb-3">
              <strong>Da nove righe in su</strong> compare una casella di ricerca — cerca per nome,
              interno, piano o palazzina. Sotto quella soglia l'elenco si legge a colpo d'occhio e
              la casella non serve. Le intestazioni «Immobile» e «Millesimi» ordinano invece
              l'elenco sempre: un clic crescente, due decrescente, tre torna all'ordine originale.
            </p>
            <div class="bg-blue-50 dark:bg-blue-900/20 p-4 rounded-xl border border-blue-100 dark:border-blue-900/50">
              <p class="text-blue-800 dark:text-blue-200/80 leading-relaxed text-[13px]">
                <strong>La ricerca nasconde, non toglie.</strong> Le righe filtrate restano nel
                salvataggio — la pagina te lo scrive accanto alla casella — e se una riga nascosta
                ha un errore che blocca il salvataggio, un avviso accanto al pulsante «Salva quote»
                ti dice di mostrarle tutte.
              </p>
            </div>
          </section>

          <section>
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3">I decimali</h3>
            <p class="mb-3">
              Il numero di decimali dichiarato dalla tabella governa <strong>come il valore si
              mostra</strong>, non cosa viene conservato. Un valore più preciso — per esempio
              importato da un altro gestionale con quattro decimali — resta intatto e si vede per
              intero, anche su una tabella che ne dichiara due.
            </p>
            <p>
              Da tastiera invece il limite è quello che hai dichiarato tu: se la tabella è a tre
              decimali, il quarto non entra. Se ti serve scriverne di più fini, alza i decimali
              nelle impostazioni della tabella.
            </p>
          </section>

          <section>
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2">
              <Check class="w-5 h-5 text-emerald-600" />
              Il totale non giudica
            </h3>
            <p class="mb-3">
              In fondo all'elenco trovi la somma dei valori, che si muove mentre digiti. Non viene
              confrontata con 1000 e non ti dice se è giusta, <strong>di proposito</strong>.
            </p>
            <ul class="space-y-2">
              <li class="flex gap-2">
                <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                <span>Sulle tabelle vere il 1000 spesso non è il numero atteso: le parziali, quelle a parti uguali, quelle arrotondate dal tecnico e approvate così in assemblea.</span>
              </li>
              <li class="flex gap-2">
                <ChevronRight class="w-4 h-4 text-indigo-500 shrink-0 mt-0.5" />
                <span>Il numero che deve venire lo sai tu, perché è scritto sul documento approvato. Il gestionale te lo mostra e tace.</span>
              </li>
            </ul>
          </section>

        </div>
      </div>
    </SheetContent>
  </Sheet>
</template>
