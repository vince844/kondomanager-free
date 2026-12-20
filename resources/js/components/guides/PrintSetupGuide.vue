<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { Sheet, SheetContent, SheetHeader, SheetTitle, SheetDescription } from '@/components/ui/sheet';
import { Printer, Info, CheckCircle, Image as ImageIcon, Building2, LayoutTemplate, FileImage } from 'lucide-vue-next';

defineProps<{
    open: boolean;
}>();

defineEmits(['update:open']);
</script>

<template>
  <Sheet :open="open" @update:open="$emit('update:open', $event)">
    <SheetContent class="sm:max-w-2xl overflow-y-auto w-full sm:w-[600px] p-0">
      <div class="px-6 py-8">
        <SheetHeader class="mb-7">
          <div class="flex items-center gap-3 mb-2">
            <div class="rounded-lg bg-neutral-950 p-2 text-white dark:bg-white dark:text-neutral-950">
              <Printer class="size-5" aria-hidden="true" />
            </div>
            <SheetTitle class="text-xl font-bold tracking-tight">Guida: le stampe dello studio</SheetTitle>
          </div>
          <SheetDescription class="text-sm text-muted-foreground">
            Lo studio in testa alle stampe, le carte dello studio e la carta intestata, la nota legale in fondo alle pagine e la firma.
          </SheetDescription>
        </SheetHeader>

        <div class="space-y-8 text-sm text-slate-700 dark:text-slate-300">

          <section>
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2">
              <Building2 class="w-5 h-5 text-slate-900 dark:text-white" /> Lo studio, in testa alle stampe
            </h3>
            <p class="mb-3">
              Se scrivi il nome dello studio, lo studio va in testa a tutte le stampe del programma, tranne il modello F24, che è dell'Agenzia delle Entrate.
            </p>
            <div class="mb-4 overflow-hidden rounded-xl border border-slate-200 dark:border-slate-800">
              <div class="grid gap-1 border-b border-slate-100 p-3 sm:grid-cols-4 sm:gap-3 dark:border-slate-800">
                <p class="font-medium text-slate-900 dark:text-white">Sulla prima pagina</p>
                <p class="sm:col-span-3">
                  A sinistra ci sono il logo e lo studio con i suoi dati; a destra il condominio con il nome, l'indirizzo e il codice fiscale: chi riceve il
                  foglio legge chi lo scrive e di quale condominio è.
                </p>
              </div>
              <div class="grid gap-1 border-b border-slate-100 p-3 sm:grid-cols-4 sm:gap-3 dark:border-slate-800">
                <p class="font-medium text-slate-900 dark:text-white">Dalla seconda pagina</p>
                <p class="sm:col-span-3">C'è una riga sola, con lo studio e il condominio.</p>
              </div>
              <div class="grid gap-1 p-3 sm:grid-cols-4 sm:gap-3">
                <p class="font-medium text-slate-900 dark:text-white">Nelle lettere, nelle ricevute e negli avvisi di compensazione</p>
                <div class="space-y-2 sm:col-span-3">
                  <p>
                    Lo studio sta in alto a sinistra e sotto c'è «Amministratore del Condominio …», con la via, la città e il codice fiscale: a destra c'è il
                    destinatario (nelle ricevute, solo quando vanno per posta), con le righe allineate al margine destro.
                  </p>
                  <p>Senza il nome dello studio la testata è quella del solo condominio, con il nome alla misura di quello del destinatario.</p>
                </div>
              </div>
            </div>
            <ul class="space-y-3 list-disc pl-5 mb-4">
              <li>
                <strong>I dati che scrivi</strong> vanno tutti in testa: l'indirizzo con il comune, la partita IVA e il codice fiscale, il telefono, l'email, la
                PEC e il sito. Un dato vuoto non si stampa.
              </li>
              <li>
                <strong>Il comune</strong> sta accanto all'indirizzo, e non si ripete se l'indirizzo lo dice già. È anche il luogo in testa alle lettere
                («Milano, 20/03/2026»): senza, il luogo è il comune del condominio.
              </li>
              <li>
                <strong>La partita IVA</strong> ha 11 cifre; <strong>il codice fiscale</strong> 11 cifre, o 16 lettere e cifre, e si salva in maiuscolo e
                senza spazi; <strong>il sito</strong> si scrive senza spazi.
              </li>
              <li>
                <strong>Il logo</strong>, in PNG o JPG, si stampa accanto al nome dello studio, alto al massimo 14 mm e largo al massimo 40 mm. Il programma lo
                salva riscritto, con il lato lungo al massimo di 1.000 pixel e con la sua trasparenza. Un'immagine di più di 4 milioni di pixel (più di
                2.000 × 2.000, per esempio) non si carica: riducila prima.
              </li>
            </ul>
            <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-lg border border-slate-200 dark:border-slate-800 flex items-start gap-3">
              <CheckCircle class="w-5 h-5 text-slate-500 mt-0.5 shrink-0 dark:text-slate-400" />
              <div>
                <h4 class="font-bold text-slate-900 dark:text-white mb-1">Lo spazio sulla prima pagina</h4>
                <p class="text-[13px] text-slate-600 dark:text-slate-400">
                  Con tutti i dati dello studio la prima pagina ha meno spazio per il testo: nelle lettere circa 27 mm. Se ti serve più spazio, lascia vuoti i
                  dati che non vuoi in testa.
                </p>
              </div>
            </div>
          </section>

          <section>
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2 mt-6">
              <LayoutTemplate class="w-5 h-5 text-slate-900 dark:text-white" /> Le carte dello studio
            </h3>
            <p class="mb-2">Una carta dice come esce la testata delle stampe:</p>
            <ul class="mb-3 list-disc space-y-1 pl-5">
              <li><strong>a campi</strong>, con lo studio e il condominio scritti dal programma;</li>
              <li>con la <strong>carta intestata</strong> dello studio sotto le stampe verticali.</li>
            </ul>
            <p class="mb-2">
              In ogni carta scegli se c'è il logo e un colore per i titoli, i loro filetti e la testata; senza colore, ogni stampa ha i colori di sempre.
            </p>
            <p class="mb-3">
              Il testo e le cifre restano del colore di sempre, un colore troppo chiaro sul bianco si rifiuta, e il carattere resta quello di sempre.
            </p>
            <p class="mb-3">
              La «Carta dello studio» è la <strong>predefinita</strong>: la usano i documenti per cui non scegli un'altra carta. La predefinita non si elimina
              (per eliminarla, segna prima come predefinita un'altra carta), e nemmeno una carta che un gruppo di documenti usa.
            </p>
            <ol class="mb-2 space-y-2">
              <li class="flex gap-3">
                <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-md bg-slate-900 text-xs font-bold text-white dark:bg-white dark:text-slate-900">1</span>
                <span class="pt-0.5">In <strong>«Quale carta per quale documento»</strong> scegli la carta per ognuno dei cinque gruppi, o «La stessa per tutti».</span>
              </li>
              <li class="flex gap-3">
                <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-md bg-slate-900 text-xs font-bold text-white dark:bg-white dark:text-slate-900">2</span>
                <span class="pt-0.5">Poi «Salva la scelta delle carte».</span>
              </li>
            </ol>
            <p class="mb-1">I cinque gruppi (sotto ognuno ci sono le sue stampe):</p>
            <ul class="mb-3 list-disc space-y-1 pl-5">
              <li>le lettere ai condòmini;</li>
              <li>le ricevute e gli avvisi di compensazione;</li>
              <li>il rendiconto e l'assemblea;</li>
              <li>gli estratti conto e i prospetti per la persona;</li>
              <li>i registri e gli elenchi dello studio.</li>
            </ul>
            <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-lg border border-slate-200 dark:border-slate-800 flex items-start gap-3">
              <CheckCircle class="w-5 h-5 text-slate-500 mt-0.5 shrink-0 dark:text-slate-400" />
              <div>
                <h4 class="font-bold text-slate-900 dark:text-white mb-1">Prova la carta</h4>
                <p class="text-[13px] text-slate-600 dark:text-slate-400">
                  Apre in una scheda nuova un PDF con dati d'esempio: una lettera e una pagina orizzontale con la testata della carta. Prova la carta salvata:
                  per vedere una modifica, salvala e poi aprila di nuovo.
                </p>
              </div>
            </div>
          </section>

          <section>
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2 mt-6">
              <FileImage class="w-5 h-5 text-slate-900 dark:text-white" /> La carta intestata
            </h3>
            <p class="mb-2">Carichi la carta intestata dello studio come:</p>
            <ul class="mb-3 list-disc space-y-1 pl-5">
              <li><strong>PDF</strong> di una o due pagine A4 verticali (la prima pagina, e quella delle pagine seguenti);</li>
              <li><strong>immagine A4 verticale in JPG</strong>, larga almeno 1.240 pixel.</li>
            </ul>
            <h4 class="mb-1 font-semibold text-slate-900 dark:text-white">Il PDF</h4>
            <ul class="mb-3 list-disc space-y-1 pl-5">
              <li>Il programma prova il PDF quando lo carichi, come se stampasse, e lo salva rifatto, con le sole pagine.</li>
              <li>
                Una carta della tipografia con l'abbondanza va bene se il PDF segna il formato finito (lo fanno di solito i PDF per la tipografia): si taglia sul
                foglio A4.
              </li>
              <li>Un PDF protetto, o salvato in un formato che il programma non legge, si rifiuta: in quel caso carica la carta come immagine JPG.</li>
            </ul>
            <h4 class="mb-1 font-semibold text-slate-900 dark:text-white">L'immagine</h4>
            <ul class="mb-3 list-disc space-y-1 pl-5">
              <li>L'immagine si salva com'è, ma senza i dati della foto (il modello, la data, il luogo), che così non arrivano ai condòmini.</li>
              <li>Una foto girata si rifiuta, se il server ha l'estensione «exif» di PHP: ruotala e salvala di nuovo.</li>
            </ul>
            <p class="mb-1"><strong>I margini</strong> dicono dove la carta lascia lo spazio al testo.</p>
            <ul class="mb-3 list-disc space-y-1 pl-5">
              <li>Per una carta nuova il programma propone 45 mm in alto, 25 in basso, 20 a sinistra e a destra.</li>
              <li>I lati arrivano a 50 mm, l'alto e il basso insieme a 150.</li>
            </ul>
            <h4 class="mb-1 font-semibold text-slate-900 dark:text-white">Sulla carta intestata</h4>
            <ul class="mb-3 list-disc space-y-1 pl-5">
              <li>
                Il programma non scrive lo studio, che è stampato sulla carta: scrive il condominio in cima allo spazio libero e il piede subito sopra il margine basso.
              </li>
              <li>
                Nelle lettere, nelle ricevute e negli avvisi, in alto a sinistra, c'è «Amministratore del Condominio …» con la via, la città e il codice
                fiscale, e il destinatario sta a destra (nelle ricevute, solo quando vanno per posta), allineato al margine destro della carta.
              </li>
            </ul>
            <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-lg border border-slate-200 dark:border-slate-800 flex items-start gap-3 mb-4">
              <CheckCircle class="w-5 h-5 text-slate-500 mt-0.5 shrink-0 dark:text-slate-400" />
              <div>
                <h4 class="font-bold text-slate-900 dark:text-white mb-1">Dopo il caricamento, prova la carta</h4>
                <p class="text-[13px] text-slate-600 dark:text-slate-400">
                  Apri la carta con «Prova la carta» e guarda dove cadono il condominio, il testo e il piede; se serve, cambia i margini. Se un gruppo usa già la
                  carta, le sue stampe escono già così.
                </p>
              </div>
            </div>
            <ul class="space-y-3 list-disc pl-5">
              <li>
                <strong>Le stampe orizzontali</strong> (i riparti, i registri, il riepilogo, gli elenchi) non hanno la carta intestata, che è verticale: hanno la
                testata a campi della stessa carta, con lo studio scritto dal programma (quindi con il nome dello studio) e con il logo se la carta dice «Con il
                logo».
              </li>
              <li>
                <strong>Nel fascicolo per l'assemblea</strong> la prima pagina della carta va al frontespizio; le parti verticali hanno la seconda.
              </li>
              <li>
                <strong>Se la carta non si legge più</strong> (il file manca, o il disco non risponde), le stampe escono a campi, e la pagina lo dice accanto
                alla carta.
              </li>
              <li>
                <strong>I collegamenti</strong> del PDF (il sito, l'email) non restano cliccabili; il sito e l'email stampati sulla carta restano scritti, ma non sono collegamenti.
              </li>
              <li>
                <strong>Tornare a campi</strong>: la carta tiene il file, per tornare alla carta intestata senza caricarlo di nuovo; con «Togli la carta
                intestata» il file si cancella quando salvi.
              </li>
            </ul>
          </section>

          <section>
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2 mt-6">
              <Info class="w-5 h-5 text-slate-900 dark:text-white" /> La nota legale, in fondo alle pagine
            </h3>
            <p class="mb-2">
              Il testo del campo «Nota legale» va in fondo alle pagine delle stampe, sotto la data di emissione (le lettere, le ricevute e gli avvisi
              l'hanno in testa) e con il numero di pagina; è lo stesso con ogni carta.
            </p>
            <p class="mb-3">
              Anche il frontespizio del fascicolo ha il piede, con il numero di pagina del fascicolo; il modello F24 non ha né la nota legale né il numero di
              pagina.
            </p>
            <ul class="space-y-3 list-disc pl-5 mb-4">
              <li>
                <strong>Andare a capo:</strong> premi Invio; la stampa tiene gli a capo.
              </li>
              <li>
                <strong>Più spazi di seguito:</strong> per distanziare due dati sulla stessa riga (la professione e la polizza, per esempio) puoi scrivere più
                spazi, e la stampa li tiene.
              </li>
            </ul>
            <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-lg border border-slate-200 dark:border-slate-800 text-[13px] text-slate-700 dark:text-slate-300 mb-2 leading-relaxed">
              Professione esercitata ai sensi della legge 14 gennaio 2013, n. 4<br>
              Polizza RC n. 987654321
            </div>
            <p class="text-[13px] text-slate-600 dark:text-slate-400">
              La partita IVA e il codice fiscale dello studio hanno i loro campi e vanno in testa: non serve ripeterli qui.
            </p>
          </section>

          <section>
            <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2 mt-6">
              <ImageIcon class="w-5 h-5 text-slate-900 dark:text-white" /> La firma
            </h3>
            <h4 class="mb-1 font-semibold text-slate-900 dark:text-white">Dove esce l'immagine della firma</h4>
            <ul class="mb-3 list-disc space-y-1 pl-5">
              <li>
                In fondo ai riparti e alla distinta delle spese, al prospetto delle rate, all'estratto conto, al foglio del conguaglio della persona e al
                prospetto degli oneri accessori, alla distinta del pagamento e al rapporto dell'importazione.
              </li>
              <li>Nelle lettere di promemoria e di sollecito (nella diffida e nella messa in mora c'è lo spazio per firmare a mano).</li>
              <li>Su ogni ricevuta e su ogni avviso di compensazione.</li>
            </ul>
            <h4 class="mb-1 font-semibold text-slate-900 dark:text-white">Dove la firma non c'è</h4>
            <ul class="mb-3 list-disc space-y-1 pl-5">
              <li>
                I registri, gli elenchi e le parti del fascicolo del rendiconto (lo stato patrimoniale, il riepilogo per competenza, le posizioni dei condòmini,
                il consuntivo per tabella, il conguaglio per persona) non hanno la firma.
              </li>
              <li>Il frontespizio del fascicolo ha lo spazio per firmare.</li>
            </ul>
            <p class="mb-3">
              Si carica in PNG o JPG; il programma la salva riscritta, con il lato lungo al massimo di 1.000 pixel e con la sua trasparenza.
            </p>
            <h4 class="mb-1 font-semibold text-slate-900 dark:text-white">Disegnarla con il dito</h4>
            <ul class="mb-3 list-disc space-y-1 pl-5" data-testid="guida-firma-disegnata">
              <li>«Disegna la firma», sotto la casella, apre un riquadro bianco: si firma con il dito, al computer con il mouse o il trackpad.</li>
              <li>«Ricomincia» cancella. «Usa questa firma» la mette nella casella, in blu scuro, ritagliata attorno al tratto e senza sfondo; poi «Salva impostazioni».</li>
              <li>Resta un'immagine della firma, come quella caricata: non è una firma digitale.</li>
            </ul>
            <div class="grid gap-3 mb-4">
              <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-lg border border-slate-200 dark:border-slate-800 flex items-start gap-3">
                <CheckCircle class="w-5 h-5 text-slate-500 mt-0.5 shrink-0 dark:text-slate-400" />
                <div>
                  <h4 class="font-bold text-slate-900 dark:text-white mb-1">Una firma rettangolare (circa 400 × 150 pixel)</h4>
                  <p class="text-[13px] text-slate-600 dark:text-slate-400">
                    Una foto quadrata e non ritagliata esce piccola: la stampa tiene la firma dentro la sua cornice, larga al massimo 180 pixel e alta 80 (nei riparti 120 e 42).
                  </p>
                </div>
              </div>
              <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-lg border border-slate-200 dark:border-slate-800 flex items-start gap-3">
                <CheckCircle class="w-5 h-5 text-slate-500 mt-0.5 shrink-0 dark:text-slate-400" />
                <div>
                  <h4 class="font-bold text-slate-900 dark:text-white mb-1">Lo sfondo trasparente resta</h4>
                  <p class="text-[13px] text-slate-600 dark:text-slate-400">
                    Una firma in PNG senza sfondo resta senza sfondo: su una carta intestata colorata non ha un riquadro bianco intorno.
                  </p>
                </div>
              </div>
              <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-lg border border-slate-200 dark:border-slate-800 flex items-start gap-3">
                <CheckCircle class="w-5 h-5 text-slate-500 mt-0.5 shrink-0 dark:text-slate-400" />
                <div>
                  <h4 class="font-bold text-slate-900 dark:text-white mb-1">Ritaglia i margini morti</h4>
                  <p class="text-[13px] text-slate-600 dark:text-slate-400">
                    Assicurati di ritagliare l'immagine in modo che l'inchiostro della firma tocchi quasi i bordi del file. Margini bianchi eccessivi intorno al
                    tratto faranno sembrare la firma molto piccola nel documento stampato.
                  </p>
                </div>
              </div>
              <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-lg border border-slate-200 dark:border-slate-800 flex items-start gap-3">
                <CheckCircle class="w-5 h-5 text-slate-500 mt-0.5 shrink-0 dark:text-slate-400" />
                <div>
                  <h4 class="font-bold text-slate-900 dark:text-white mb-1">Una firma caricata con una versione più vecchia</h4>
                  <p class="text-[13px] text-slate-600 dark:text-slate-400">
                    Resta com'era: se è più grande di 1.000 pixel pesa su ogni PDF, e la pagina lo dice sotto la firma. Caricala di nuovo.
                  </p>
                </div>
              </div>
            </div>
          </section>

        </div>
      </div>
    </SheetContent>
  </Sheet>
</template>
