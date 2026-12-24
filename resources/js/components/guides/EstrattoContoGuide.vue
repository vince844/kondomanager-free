<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La guida dell'estratto conto di una persona, nella finestra che si apre di lato dal pulsante «Guida» dell'intestazione: il menu «Azioni», gli esercizi, le sei card
 * e da dove viene ogni cifra, gli addebiti personali (che cosa sono, le tre porte, come entrano nel libro, quando non si annullano), il credito, gli
 * accordi di rientro, i versamenti per conto di altri, chi risponde in solido, le lettere e la corrispondenza, la tabella dei movimenti con la sua
 * legenda, la stampa. Ogni frase dice ciò che la pagina e il server fanno oggi.
 */
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { Ban, Banknote, Calendar, ChevronRight, Coins, Handshake, LayoutGrid, Mail, Printer, Receipt, ShieldCheck, Table2, Wallet, Zap } from 'lucide-vue-next';

defineProps<{ open: boolean }>();
defineEmits(['update:open']);
</script>

<template>
    <Sheet :open="open" @update:open="$emit('update:open', $event)">
        <SheetContent class="sm:max-w-2xl overflow-y-auto w-full sm:w-[600px] p-0" data-testid="guida-estratto-conto">
            <div class="px-6 py-8">
                <SheetHeader class="mb-8">
                    <div class="flex items-center gap-3 mb-2">
                        <div class="p-2 bg-blue-100 text-blue-700 rounded-lg dark:bg-blue-900 dark:text-blue-300">
                            <Wallet class="w-6 h-6" />
                        </div>
                        <SheetTitle class="text-2xl font-extrabold tracking-tight">Guida: estratto conto</SheetTitle>
                    </div>
                    <SheetDescription class="text-base text-slate-600 dark:text-slate-400">
                        La posizione di una persona in questo condominio: le cifre e da dove vengono, gli addebiti a lei sola, il credito, le lettere, i
                        movimenti e la stampa.
                    </SheetDescription>
                </SheetHeader>

                <div class="space-y-8 text-sm text-slate-700 dark:text-slate-300">
                    <section>
                        <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2"><Zap class="w-4 h-4" /> Il menu «Azioni»</h3>
                        <p class="mb-3">«Azioni», in alto, raccoglie quello che si fa da questa pagina, in tre gruppi.</p>
                        <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800">
                            <ul class="space-y-2">
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span><strong>Lettere.</strong> «Prepara una lettera» apre la finestra delle lettere per questa persona sola: promemoria, sollecito, diffida, messa in mora. «Rate scadute» apre l'elenco delle rate scadute con questa persona sola.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span><strong>Addebiti.</strong> «Nuovo addebito» apre la finestra per un contributo o per una spesa di una sola unità già fatturata; «Spese del ritardo» quella delle spese per un pagamento in ritardo. Le stesse due finestre si aprono dalla card «Addebiti personali», con «Nuovo» e «Spese del ritardo», e dall'elenco degli addebiti.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span><strong>Stampe.</strong> «Estratto conto» apre la finestra di stampa: è descritta in fondo, in «La stampa».</span></li>
                            </ul>
                        </div>
                    </section>

                    <section data-testid="guida-esercizi">
                        <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2"><Calendar class="w-4 h-4" /> Gli esercizi</h3>
                        <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800">
                            <ul class="space-y-2">
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span><strong>Il menu.</strong> In alto, il pulsante con gli anni: «Esercizi da leggere e stampare», a caselle. Di serie solo l'esercizio di oggi. Almeno uno resta spuntato.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span><strong>Un blocco per esercizio.</strong> Il più recente in alto. Dentro, le righe in ordine di data. Un movimento sta nell'esercizio in cui è registrato.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span><strong>Il riporto.</strong> Gli esercizi prima, nascosti, stanno nel «Saldo iniziale» del blocco più vecchio. «Mostra i movimenti» li apre; «Nascondi» li richiude.</span></li>
                                <!-- Coda 1115: le scritte del riporto portano al conguaglio dell'anno prima, sulla persona. -->
                                <li class="flex gap-2" data-testid="guida-da-dove-viene-il-riporto"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span><strong>Da dove viene un saldo riportato.</strong> Sotto il «Saldo iniziale» c'è la scritta di ogni saldo portato dalla chiusura dell'anno prima, per esempio Dal 2026: conguaglio € 100,00, rate non pagate € 200,00. La scritta, e la causale di una riga come Rata 4, riportata nel 2027, apre la scheda del conguaglio del 2026 sulle sole righe della persona.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span><strong>Le cifre di un blocco.</strong> Quelle dell'esercizio letto da solo: i movimenti degli esercizi dopo non entrano. Se fra due blocchi resta una differenza (un saldo iniziale scritto a mano, un saldo non riportato), una riga la dice.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span><strong>Un esercizio chiuso.</strong> Si legge com'era alla sua fine e non si modifica: niente addebiti nuovi, «Compensa» o «Rimborsa». La fascia dice quanto deve la persona oggi e porta all'esercizio di oggi.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>Sull'esercizio chiuso le rate hanno lo stato che avevano alla sua fine, e «Addebiti personali» conta quelli fino a quell'esercizio.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/components/gestionale/pianiRate/RigaRapidaAnniPrima.vue:52 «Dagli anni prima</span>» --><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span><strong>La riga «Dagli anni prima».</strong> Con l'esercizio in corso in testa, sopra le card dice quanto la persona deve ancora delle rate emesse negli esercizi finiti prima, anno per anno («Rate non pagate degli anni prima»: l'anno apre quell'esercizio).</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>Dice anche i saldi riportati con l'origine dichiarata («Saldo riportato»; se è a credito, «Credito riportato»; se è di un'unità senza persona, lo dice: «sull'unità»).</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>Dopo una successione con il debito passato agli eredi, il saldo di chi è morto lo legge ogni erede, per la sua parte: € 150,00 di € 300,00, con «ereditato da» e il nome. Se il debito resta a chi è morto, resta nella sua riga.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>Senza niente da dire non c'è, e non c'è con un esercizio chiuso in testa.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span><strong>Dopo l'esercizio di oggi.</strong> Se in un esercizio successivo, non scelto nel menu, ci sono movimenti della persona, una riga sotto il menu lo dice: le cifre di oggi non li contano.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span><strong>La stampa.</strong> Segue il menu: nella finestra di stampa sono già spuntati gli stessi, e lì li puoi cambiare. Con un esercizio chiuso in testa il saldo si chiama «Saldo al» con la sua data, nella stampa «A DEBITO» al posto di «DA VERSARE», e sotto l'intestazione c'è quanto deve oggi.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>Il rimborso del credito si registra solo nell'esercizio aperto. Senza un esercizio aperto, la pagina legge l'ultimo e lo dice.</span></li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2"><LayoutGrid class="w-4 h-4" /> Le sei card</h3>
                        <p class="mb-3">
                            Un saldo sopra zero è un debito della persona, sotto zero un credito. Le prime cinque cifre le calcola il programma; la sesta è la
                            somma dell'elenco degli addebiti personali, più sotto.
                        </p>
                        <div class="overflow-hidden rounded-xl border border-slate-200 bg-slate-50 dark:border-slate-800 dark:bg-slate-800/50">
                            <div class="space-y-2 border-b border-slate-200 p-4 dark:border-slate-700">
                                <p class="font-semibold text-slate-900 dark:text-white">Saldo iniziale.</p>
                                <p>Il debito («A DEBITO», in rosso) o il credito («A CREDITO», in verde) della persona all'inizio del blocco più vecchio:</p>
                                <ul class="list-disc space-y-1 pl-5">
                                    <li>i suoi saldi dell'esercizio che nessun piano rate ha ancora preso;</li>
                                    <li>più il riporto da esercizi precedenti che i piani rate dell'esercizio hanno messo nelle sue rate;</li>
                                    <li>più i movimenti degli esercizi nascosti (una riga dice quanto).</li>
                                </ul>
                                <p>È la riga «Saldo iniziale» di quel blocco.</p>
                            </div>
                            <div class="space-y-2 border-b border-slate-200 p-4 dark:border-slate-700">
                                <p class="font-semibold text-slate-900 dark:text-white">Totale addebiti.</p>
                                <p>La colonna «Addebiti» della tabella: le rate emesse, gli addebiti personali, i rimborsi del credito e il credito preso per pagare una rata.</p>
                                <ul class="list-disc space-y-1 pl-5">
                                    <li>Di una rata dei piani dell'esercizio conta la spesa: il riporto da esercizi precedenti sta già nel saldo iniziale.</li>
                                    <li>Le righe in avere di un'emissione (la quota delle entrate dell'anno, un credito riportato) riducono gli addebiti della loro rata.</li>
                                </ul>
                            </div>
                            <div class="space-y-2 border-b border-slate-200 p-4 dark:border-slate-700">
                                <p class="font-semibold text-slate-900 dark:text-white">Totale versato.</p>
                                <p>La colonna «Pagamenti» della tabella, senza le righe dell'emissione: gli incassi e i pagamenti con il credito.</p>
                            </div>
                            <div class="space-y-2 border-b border-slate-200 p-4 dark:border-slate-700">
                                <p class="font-semibold text-slate-900 dark:text-white">Le righe sotto i due totali.</p>
                                <p>Un pagamento con il credito sta da tutte e due le parti: il saldo non cambia. Un rimborso del credito sta fra gli addebiti. La riga sotto la cifra dice quanta parte è.</p>
                                <p>Un incasso stornato e il suo storno restano nella tabella, con il bollino «STORNATA», ma non nei due totali: sul saldo pesano zero.</p>
                            </div>
                            <div class="space-y-2 border-b border-slate-200 p-4 dark:border-slate-700">
                                <p class="font-semibold text-slate-900 dark:text-white">Saldo finale.</p>
                                <ul class="list-disc space-y-1 pl-5">
                                    <li>Il saldo iniziale più gli addebiti meno il versato: è la chiusura del blocco più recente.</li>
                                    <li>Su un esercizio chiuso si chiama «Saldo al» con la sua data, e il credito è quello di quella data.</li>
                                    <li>«DA VERSARE» in rosso, «A CREDITO» in verde, «PAREGGIO» a zero.</li>
                                    <li>Se la persona ha versato su una rata non ancora emessa, sotto una riga dice quanto ha versato su una rata non ancora emessa: il saldo conta il versamento, la rata no, finché non la emetti. La stessa riga è nel PDF.</li>
                                </ul>
                            </div>
                            <div class="space-y-2 border-b border-slate-200 p-4 dark:border-slate-700">
                                <p class="font-semibold text-slate-900 dark:text-white">Credito disponibile.</p>
                                <p>Il netto della persona sulle rate emesse (e sulla rata 0), e il riporto già nei conti di una rata non ancora emessa, in tutte le sue unità, gestione per gestione: il suo credito meno il suo debito.</p>
                                <ul class="list-disc space-y-1 pl-5">
                                    <li>Se resta credito, la cifra è il credito; se resta debito, la cifra dice quanto ha «da versare».</li>
                                    <li>Il credito di un'altra persona non toglie mai dal suo debito.</li>
                                    <li>Conta anche il conguaglio di un passaggio di proprietà ancora nei saldi della gestione, come il saldo: una riga lo dice, «compreso il conguaglio del passaggio».</li>
                                    <li>Sotto la cifra, in una riga, il credito sulle sue quote (anche di rate non ancora emesse) e quante rate copre; la «i» accanto dà le spiegazioni lunghe.</li>
                                    <li>Poi i pulsanti «Compensa» e «Rimborsa».</li>
                                </ul>
                            </div>
                            <div class="space-y-2 border-b border-slate-200 p-4 dark:border-slate-700">
                                <p class="font-semibold text-slate-900 dark:text-white">Credito e debito su gestioni diverse.</p>
                                <p>Una riga per gestione, separate: per esempio € 200,00 da versare sui lavori straordinari e € 120,00 di credito sull'ordinaria, non un solo «da versare» di € 80,00.</p>
                                <ul class="list-disc space-y-1 pl-5">
                                    <li>Le gestioni si leggono con «Per gestione», o con un clic sulla scheda: si apre una fascia sotto le schede; un altro clic la richiude.</li>
                                    <li>Con il conguaglio di un passaggio la scheda dice di quale, per esempio la vendita del 15/06/2025, e in quante gestioni, e si chiama «Conguaglio da versare» quando è un debito.</li>
                                    <li>Il credito di una gestione copre le rate della stessa gestione.</li>
                                    <li>Dentro la stessa gestione resta il netto.</li>
                                    <li>Il pregresso della rata 0 sta nella gestione del suo piano.</li>
                                </ul>
                            </div>
                            <div class="space-y-2 border-b border-slate-200 p-4 dark:border-slate-700">
                                <p class="font-semibold text-slate-900 dark:text-white">Addebiti personali.</p>
                                <p>La somma degli addebiti a questa persona sola in questo condominio, e quanti sono: la stessa lista dell'elenco «Addebiti personali» più sotto.</p>
                                <p>Sono già dentro «Totale addebiti», perché ogni addebito è emesso quando lo registri: per questo la card di «Totale addebiti» dice «Rate emesse e addebiti».</p>
                            </div>
                            <div class="space-y-2 p-4">
                                <p class="font-semibold text-slate-900 dark:text-white">Unità immobiliari.</p>
                                <p>Accanto alle card, le unità della persona in questo condominio, con la tipologia e la quota, e in testa quante sono. La card ne mostra al massimo due; con più unità, «e altre N unità» le apre tutte in una finestra.</p>
                            </div>
                        </div>
                    </section>

                    <section>
                        <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2"><Receipt class="w-4 h-4" /> Gli addebiti personali</h3>
                        <p class="mb-2">
                            Un addebito personale è una somma chiesta a una persona sola, fuori dal riparto: una sua scadenza, come una rata.
                        </p>
                        <ul class="mb-3 list-disc space-y-1 pl-5">
                            <li>Ogni addebito è una rata del piano «Addebiti individuali» della sua gestione e del suo esercizio.</li>
                            <li>Il piano nasce al primo addebito, approvato senza delibera, e ogni addebito è emesso subito.</li>
                            <li>Per questo «Rate scadute», le lettere, l'incasso e la ricevuta lo leggono come una rata.</li>
                        </ul>
                        <div class="overflow-hidden rounded-xl border border-slate-200 bg-slate-50 dark:border-slate-800 dark:bg-slate-800/50">
                            <div class="space-y-2 border-b border-slate-200 p-4 dark:border-slate-700">
                                <p class="font-semibold text-slate-900 dark:text-white">Il contributo.</p>
                                <p>In «Nuovo addebito», «Un contributo»: una cifra su una delle unità della persona, con la causale, la gestione, la data dell'addebito e la scadenza.</p>
                                <p>La data dell'addebito è quella della sua scrittura, dentro l'esercizio scelto; la scadenza è il giorno entro cui la persona lo versa.</p>
                            </div>
                            <div class="space-y-2 border-b border-slate-200 p-4 dark:border-slate-700">
                                <p class="font-semibold text-slate-900 dark:text-white">La spesa di una sola unità già fatturata.</p>
                                <ul class="list-disc space-y-1 pl-5">
                                    <li>In «Nuovo addebito», «Una spesa già fatturata»: scegli la riga della fattura con l'unità.</li>
                                    <li>L'addebito si scrive nella gestione e nell'esercizio della fattura. La spesa esce da quelle anticipate per l'unità: il conguaglio la conta chiesta, una volta sola.</li>
                                </ul>
                                <p>Se lo studio ha fatturato una spesa per il ritardo (un sollecito, un legale), scegli «Spesa per il ritardo».</p>
                            </div>
                            <div class="space-y-2 border-b border-slate-200 p-4 dark:border-slate-700">
                                <p class="font-semibold text-slate-900 dark:text-white">Le spese del ritardo.</p>
                                <p>«Spese del ritardo»: una spesa per il ritardo pagata dal condominio senza una riga sull'unità.</p>
                                <p>Scegli:</p>
                                <ul class="list-disc space-y-1 pl-5">
                                    <li>«La spesa» («Sollecito», «Legali prima», «Legali in causa», «Altra spesa») e «Su che cosa si fonda», con il riferimento;</li>
                                    <li>poi la cifra, la causale e la scadenza;</li>
                                    <li>in «Dove va il denaro» la gestione e la voce che riceve il denaro quando è versato.</li>
                                </ul>
                                <p>Gli avvisi dicono quando la base scelta va controllata (per esempio le spese legali prima della causa addebitate con una delibera, o le spese della causa senza un provvedimento del giudice): non bloccano niente.</p>
                                <p>In «Rate scadute» la stessa finestra chiede la spesa a più persone insieme.</p>
                            </div>
                            <div class="space-y-2 border-b border-slate-200 p-4 dark:border-slate-700">
                                <p class="font-semibold text-slate-900 dark:text-white">Gli interessi di mora.</p>
                                <p>Si propongono solo in «Rate scadute», con «Proponi gli interessi» nel riquadro dei suggerimenti, e il tasso viene dalle regole del recupero dei crediti.</p>
                                <p>Niente si registra senza il tuo clic. Registrati, sono un addebito come gli altri: nell'elenco la loro riga dice «Interessi di mora».</p>
                            </div>
                            <div class="space-y-2 p-4">
                                <p class="font-semibold text-slate-900 dark:text-white">Dopo la registrazione.</p>
                                <p>Nella finestra «Chiudi» prende il posto di «Annulla», e il pulsante che registra resta spento finché non cambi qualcosa: un secondo clic non addebita di nuovo.</p>
                            </div>
                        </div>

                        <h4 class="font-semibold text-slate-900 dark:text-white mt-5 mb-2">Le tre porte di «Nuovo addebito»</h4>
                        <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800">
                            <ul class="space-y-2">
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-amber-500 shrink-0 mt-0.5" /><span><strong>Questa pagina</strong>, per un contributo o una spesa già fatturata: il menu «Azioni», la card «Addebiti personali» e l'elenco.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-amber-500 shrink-0 mt-0.5" /><span><strong>Il piano rate</strong>, nel riquadro delle quote non assegnate: in «Da addebitare a una persona», «Addebita a una persona» apre la finestra con una riga per voce e quanto resta da addebitare.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-amber-500 shrink-0 mt-0.5" /><span><strong>La scheda «Conguaglio» del rendiconto</strong>, in «Le uscite che nessuno paga»: «Addebita a una persona» per quello che resta delle spese non attribuite.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-amber-500 shrink-0 mt-0.5" /><span>Dal piano e dal conguaglio il programma propone chi paga, con il perché: si propone chi è o è stato proprietario, nudo proprietario o usufruttuario dell'unità, mai l'inquilino. La scelta è tua.</span></li>
                            </ul>
                        </div>

                        <h4 class="font-semibold text-slate-900 dark:text-white mt-5 mb-2">Nel libro dei movimenti</h4>
                        <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800">
                            <ul class="space-y-2">
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-amber-500 shrink-0 mt-0.5" /><span>Registrato, l'addebito scrive un'emissione con la causale che comincia con «Addebito:». In dare «Crediti verso Condomini», con la persona, l'unità e la rata; in avere «Gestione Rate» per un contributo o una spesa già fatturata, come le rate.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-amber-500 shrink-0 mt-0.5" /><span>Gli interessi e le spese del ritardo senza fattura vanno in avere su «Accessori da incassare»: diventano del condominio quando la persona li versa, e allora l'incasso porta la parte versata sulla voce che hai scelto.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-amber-500 shrink-0 mt-0.5" /><span>Nella tabella qui sotto l'addebito è una riga con l'icona dell'emissione, e il saldo sale della sua cifra. Si incassa come una rata, dalla pagina degli incassi, anche in parte.</span></li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2"><Ban class="w-4 h-4" /> Quando un addebito non si annulla</h3>
                        <p class="mb-3">
                            Un addebito non si riscrive: si annulla, e se serve se ne registra un altro. «Annulla», nella sua riga dell'elenco, chiede conferma:
                            l'addebito si toglie dal giornale e la sua scadenza non c'è più. Senza addebiti l'elenco non c'è: le due finestre si aprono dalla card e dal menu.
                        </p>
                        <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800">
                            <ul class="space-y-2">
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-rose-500 shrink-0 mt-0.5" /><span><strong>Con un incasso, o un credito usato.</strong> Prima storni l'incasso dalla pagina degli incassi, poi annulli l'addebito. Un incasso già stornato non lo ferma più.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-rose-500 shrink-0 mt-0.5" /><span><strong>In un accordo di rientro</strong>, in corso o chiuso, che lo riconosce: annullarlo toglierebbe la sua riga dall'accordo, e un accordo non si cancella.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-rose-500 shrink-0 mt-0.5" /><span><strong>Con l'esercizio chiuso.</strong> L'addebito resta nei conti del suo esercizio, come le altre scritture di quell'anno.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-rose-500 shrink-0 mt-0.5" /><span><strong>Passato agli eredi</strong> con una successione: per annullarlo, prima annulli il passaggio.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-rose-500 shrink-0 mt-0.5" /><span>Al posto di «Annulla» la riga dice il perché, con le stesse parole.</span></li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2"><Coins class="w-4 h-4" /> Il credito: «Compensa» e «Rimborsa»</h3>
                        <div class="overflow-hidden rounded-xl border border-slate-200 bg-slate-50 dark:border-slate-800 dark:bg-slate-800/50">
                            <div class="space-y-2 border-b border-slate-200 p-4 dark:border-slate-700">
                                <p><strong>«Compensa»</strong>, accanto alla frase del credito, c'è quando il credito copre una rata aperta: apre la pagina dell'incasso con questa persona e quella rata già scelte: lì registri la compensazione.</p>
                            </div>
                            <div class="space-y-2 border-b border-slate-200 p-4 dark:border-slate-700">
                                <p><strong>«Rimborsa»</strong> c'è quando una quota della persona ha un credito che si può rimborsare oggi: è denaro che esce dalla cassa a fronte di quella quota, nella finestra «Rimborsa il credito».</p>
                                <p>Scegli:</p>
                                <ul class="list-disc space-y-1 pl-5">
                                    <li>il «Credito da rimborsare»;</li>
                                    <li>la «Cassa» (le banche e le casse contanti attive, con il loro saldo);</li>
                                    <li>la «Data del rimborso»;</li>
                                    <li>l'«Importo», al massimo quello che la finestra offre per quella quota.</li>
                                </ul>
                                <p>La nota è facoltativa. La quota si chiude per l'importo rimborsato; le rate emesse non cambiano.</p>
                                <p>Dopo «Registra il rimborso» l'esito si legge in testa alla pagina, come per lo storno.</p>
                                <p><strong>Mai oltre il credito netto della gestione.</strong></p>
                                <ul class="list-disc space-y-1 pl-5">
                                    <li>Il credito che copre una rata non pagata, o il conguaglio di un passaggio, della stessa gestione non si rimborsa.</li>
                                    <li>Se ne resta una parte, la finestra offre solo quella e lo dice.</li>
                                    <li>Con più quote a credito nella stessa gestione, quella parte si divide fra loro, dalla rata che scade prima: la somma di quello che la finestra offre non la supera.</li>
                                </ul>
                                <p>Se la persona ha ancora da versare in un'altra gestione, il programma chiede «Rimborsi lo stesso?», e decidi tu.</p>
                            </div>
                            <div class="space-y-2 border-b border-slate-200 p-4 dark:border-slate-700">
                                <p class="font-semibold text-slate-900 dark:text-white">Si rimborsa ciò che è già nei conti.</p>
                                <div class="grid gap-1 sm:grid-cols-5 sm:gap-3">
                                    <p class="font-medium sm:col-span-2">Il credito riportato da un esercizio passato, un versamento in più, il credito di una rata emessa</p>
                                    <p class="sm:col-span-3">Subito.</p>
                                </div>
                                <div class="grid gap-1 sm:grid-cols-5 sm:gap-3">
                                    <p class="font-medium sm:col-span-2">Le entrate dell'anno (per esempio l'affitto dell'antenna) su una rata non ancora emessa</p>
                                    <p class="sm:col-span-3">Quando la rata è emessa. Fino ad allora la finestra dice quanto aspetta, e quel credito si può usare per pagare una rata, con «Compensa».</p>
                                </div>
                            </div>
                            <div class="space-y-2 border-b border-slate-200 p-4 dark:border-slate-700">
                                <p>Il rimborso è una riga della tabella, con «Storna il rimborso»: lo storno rimette il denaro in cassa e il credito sulla quota, e il rimborso resta nel giornale come annullato. Se non si può fare, la finestra resta aperta e dice perché.</p>
                            </div>
                            <div class="space-y-2 p-4">
                                <p>Il credito di un passaggio di proprietà ancora nei saldi della gestione non è ancora una quota: la card lo dice, e diventa rimborsabile quando il prossimo piano rate lo assorbe.</p>
                            </div>
                        </div>
                    </section>

                    <section data-testid="guida-acconto-senza-quote">
                        <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2"><Coins class="w-4 h-4" /> L'acconto senza quote: «Sposta…» e «Rimborsa…»</h3>
                        <div class="overflow-hidden rounded-xl border border-slate-200 bg-slate-50 dark:border-slate-800 dark:bg-slate-800/50">
                            <div class="space-y-2 border-b border-slate-200 p-4 dark:border-slate-700">
                                <p>Un acconto è il versamento di chi non ha ancora una rata. Se la persona <strong>non ha quote</strong> nella gestione dell'acconto, nessuna rata lo scalerà mai: nella card del credito, sotto la cifra, c'è la frase <em>Senza quote nella gestione Cortile: spostalo o rimborsalo</em> e due pulsanti.</p>
                                <p>Gli stessi due gesti ci sono nella dashboard, in «Crediti da compensare», e nel menu «⋯» della riga dell'incasso. La finestra è la stessa.</p>
                            </div>
                            <div class="space-y-2 border-b border-slate-200 p-4 dark:border-slate-700">
                                <p><strong>«Sposta…»</strong> porta l'acconto in una gestione aperta dove la persona ha quote.</p>
                                <ul class="list-disc space-y-1 pl-5">
                                    <li>In «Dove va» scegli la gestione, con le sue rate emesse da pagare.</li>
                                    <li>In «Che cosa paga» vedi le rate che l'acconto paga, dalla più vecchia, come in «Nuovo incasso». Non va oltre quanto resta da pagare: il resto rimane dov'era.</li>
                                    <li>Se lì la persona non ha rate, l'acconto resta un acconto, e la prima emissione propone di scalarlo.</li>
                                    <li>Se ha rate non ancora emesse, il programma lo dice: prima le emetti, poi sposti.</li>
                                    <li>La parte versata per le rate dell'anno dopo non si sposta: si può solo rimborsare.</li>
                                </ul>
                                <p>In «Quanto e quando» scrivi l'importo, al massimo quello che la finestra offre, e la data, al più oggi. La nota è facoltativa.</p>
                            </div>
                            <div class="space-y-2 border-b border-slate-200 p-4 dark:border-slate-700">
                                <p><strong>«Rimborsa…»</strong> registra il denaro che esce da una cassa del condominio verso la persona, fino al saldo dell'acconto.</p>
                                <ul class="list-disc space-y-1 pl-5">
                                    <li>In «Da dove esce» scegli la cassa.</li>
                                    <li>L'importo parte dal saldo intero; la data è quella del bonifico.</li>
                                    <li>Se l'acconto ha anche una parte per le rate dell'anno dopo, in «Da quale acconto» la finestra propone prima l'acconto utile: la cifra la puoi cambiare.</li>
                                    <li>Il bonifico lo fai dalla banca: qui si registra l'uscita, nella gestione dell'acconto.</li>
                                </ul>
                            </div>
                            <div class="space-y-2 p-4">
                                <p>Lo spostamento e il rimborso restano nel libro dei movimenti, con «Storna»: lo storno rimette le cose com'erano. L'incasso dell'acconto, una volta spostato o rimborsato, non si storna finché non annulli prima lo spostamento o il rimborso.</p>
                            </div>
                        </div>
                    </section>

                    <section>
                        <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2"><Handshake class="w-4 h-4" /> Gli accordi di rientro</h3>
                        <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800">
                            <ul class="space-y-2">
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>Il riquadro «Accordi di rientro» c'è quando la persona ne ha almeno uno in questo condominio, anche chiuso, anche quando non ha più rate scadute.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>Per ogni accordo: la data e il «fino al», quanto è riconosciuto e quanto ne resta oggi, quanto è versato oltre il capitale riconosciuto (va a credito della persona), l'autorizzazione dell'assemblea, il calendario con le rate versate o no, la regola di decadenza e i suoi segnali, la chiusura o la decadenza registrata.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>«Apri l'accordo» apre la stessa finestra di «Rate scadute».</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>Gli interessi e le spese entrano in un accordo come rate loro, dopo che li hai registrati. Un addebito che un accordo riconosce non si annulla.</span></li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2"><Banknote class="w-4 h-4" /> I versamenti per conto di altri</h3>
                        <p>
                            Il riquadro «Versamenti per conto di altri» elenca le rate e gli acconti di altre persone versati da questa, con la data, la cifra, per conto di chi
                            e il protocollo. Sono nel conto di quelle persone e non cambiano il saldo di questa: per questo non sono righe della tabella. Un
                            versamento stornato resta, con «stornato».
                        </p>
                    </section>

                    <section>
                        <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2"><ShieldCheck class="w-4 h-4" /> Chi risponde in solido</h3>
                        <p>
                            Dopo una vendita registrata, chi compra risponde in solido con chi vende per i contributi dell'anno in corso e di quello precedente
                            (art. 63 co. 4 disp. att. c.c.).
                        </p>
                        <ul class="mt-2 list-disc space-y-1 pl-5">
                            <li>
                                Nell'estratto conto di chi è entrato, un riquadro per unità, chi risponde anche per chi ha venduto, dice per quali anni il
                                condominio può chiedere a chi compra ciò che chi ha venduto non ha pagato e, in evidenza, quanto risulta oggi non pagato, al netto di
                                quello che il conguaglio della vendita ha già messo a debito di chi compra.
                            </li>
                            <li>È una nota calcolata dai passaggi registrati: non è una quota e non è un sollecito.</li>
                            <li>Le rate di chi è uscito restano sue.</li>
                        </ul>
                    </section>

                    <section>
                        <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2"><Mail class="w-4 h-4" /> Le lettere e la corrispondenza</h3>
                        <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800">
                            <ul class="space-y-2">
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>La card «Lettere», sotto le unità, dice l'ultima lettera a questa persona in questo condominio, con il testo della colonna «Ultima lettera» di «Rate scadute», in due righe al massimo: il testo intero è nella scheda «Corrispondenza (N)».</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>Una lettera ancora in coda, o non partita, la dice sotto, dopo «poi:», in una riga. Senza lettere: «Nessuna lettera a questa persona in questo condominio.»</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>«Prepara una lettera», nella card e nel menu «Azioni», apre la finestra delle lettere per questa persona sola.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>Accanto a «Prepara una lettera», quando la corrispondenza ha almeno una voce, un collegamento che comincia con «Corrispondenza:» dice che cosa c'è, per esempio 3 ricevute, o 1 lettera e 2 ricevute: così una card senza lettere e con delle ricevute non si contraddice.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>Il collegamento apre la scheda «Corrispondenza (N)»: le lettere, le ricevute, gli avvisi di compensazione e le ricevute segnate «Non serve comunicarla», dalla più recente, con i filtri per tipo e per periodo, dieci per pagina. N è il numero delle voci dell'elenco.</span></li>
                            </ul>
                        </div>
                        <div class="mt-3 space-y-2 rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                            <p class="font-semibold text-slate-900 dark:text-white">Il fascicolo per il legale</p>
                            <p>In cima alla scheda «Corrispondenza», «Prepara il fascicolo per il legale» apre la finestra del fascicolo: un archivio .zip con:</p>
                            <ul class="list-disc space-y-1 pl-5">
                                <li>l'indice;</li>
                                <li>le rate non versate;</li>
                                <li>gli estratti conto degli esercizi dei piani;</li>
                                <li>le lettere conservate con le prove;</li>
                                <li>il rendiconto approvato con il verbale;</li>
                                <li>l'accordo di rientro con la sua stampa, la scansione firmata e la decadenza o la chiusura.</li>
                            </ul>
                            <p>Di serie c'è tutto: togli un esercizio, una rata o una parte, e l'indice dice solo ciò che resta, con «Che cosa manca»; dove si aggiunge lo dice la finestra, non l'indice, che va al legale.</p>
                            <p>Se basta per agire lo valuta il legale. Ogni fascicolo resta scritto nel registro della persona: l'indice e le rate non versate di quel giorno si riaprono da qui.</p>
                        </div>
                    </section>

                    <section data-testid="guida-corrispondenza-pec">
                        <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2"><Mail class="w-4 h-4" /> La lettera per PEC nella corrispondenza</h3>
                        <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800">
                            <ul class="space-y-2">
                                <li class="flex gap-2"><!-- prova: app/Services/Posta/ConsegnaDellaPec.php:50 «self::provata($r) => 'Consegnata',» --><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>Sulla riga di una lettera per PEC lo stato è un badge: «Partita» (il gestore l'ha accettata), «Consegnata» (con la ricevuta del gestore), «Non partita» (con il perché).</span></li>
                                <li class="flex gap-2"><!-- prova: app/Services/Posta/ConsegnaDellaPec.php:51 «self::nonConsegnata($r) => 'Non consegnata',» --><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>«Non consegnata»: l'avviso di mancata consegna del gestore, trascinato come la ricevuta. La lettera non conta come arrivata, e il termine non corre.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/components/gestionale/lettere/RegistroLettere.vue:303 «Stampala per la posta</Button>» --><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>Non partita o non consegnata, la riga offre «Manda di nuovo per PEC, con le cifre di oggi» e «Stampala per la posta»: la lettera rifatta in un PDF, poi registri la spedizione.</span></li>
                                <li class="flex gap-2"><!-- prova: app/Services/Posta/ConsegnaDellaPec.php:80 «si è fermata mentre la mandava» --><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>«In partenza» da più di un quarto d'ora: si è fermata mentre la mandava, e il programma non sa se il gestore l'ha presa. Guarda nella casella dello studio fra le PEC inviate: se non c'è, mandala di nuovo.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/components/gestionale/lettere/RegistroLettere.vue:21 «Carica la ricevuta» --><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>«Trascina qui la ricevuta di consegna (.eml)»: il file che salvi dalla casella PEC. Al telefono, e se non trascini, «Carica la ricevuta».</span></li>
                                <li class="flex gap-2"><!-- prova: app/Services/Posta/RicevutaDellInvio.php:81 «subMinutes(self::TOLLERANZA_IN_MINUTI)» --><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>Il programma legge il giorno e l'ora e controlla che sia la consegna di quella PEC, a quell'indirizzo, non dopo oggi né prima dell'invio (anche dell'ora, con cinque minuti di tolleranza): se no, lo dice e niente si scrive.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/components/gestionale/lettere/RegistroLettere.vue:323 «Il giorno e l'ora sono quelli dell'invio: confermali o correggili.» --><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>Se il file non si legge (una ricevuta in PDF): «Il giorno e l'ora sono quelli dell'invio: confermali o correggili.» Il file resta come prova, e la riga dice «scritta a mano, con la prova».</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/components/gestionale/lettere/RegistroLettere.vue:377 «prova della consegna · non si toglie» --><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>La ricevuta resta fra le prove: si scarica, e non si toglie («ricevuta di consegna · non si toglie»); la prova della consegna scritta a mano dice «prova della consegna · non si toglie». Un'altra ricevuta è una correzione: scrivi perché, salvo quella del gestore che conferma la consegna scritta a mano lo stesso giorno.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/components/gestionale/lettere/RegistroLettere.vue:344 «r.canale !== 'pec' && r.stato !== 'in_coda'» --><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>«Allega la prova» c'è sulle lettere su carta e per email; sulla PEC la prova è la ricevuta, nella sua zona.</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/lib/gestionale/lettere/lettere.ts:128 «dalla consegna del ${giorno(t.consegna)}» --><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>Con la consegna il termine «N giorni dal ricevimento» è contato da lì: «Entro il 18/12/2026: 15 giorni dal ricevimento, contati dalla consegna del 03/12/2026.»</span></li>
                                <li class="flex gap-2"><!-- prova: resources/js/components/gestionale/lettere/RegistroLettere.vue:23 «Manda di nuovo per PEC, con le cifre di oggi» --><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>Una PEC non partita, non consegnata o ferma in partenza si rifà con «Manda di nuovo per PEC, con le cifre di oggi».</span></li>
                                <li class="flex gap-2"><!-- prova: app/Services/Gestionale/Lettere/EmissioneLettere.php:1421 «$dati + ['tipo_indirizzo' => 'pec'] + ($conLaCarta ? ['pec_e_carta' => true] : []));» --><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>Con «PEC e carta» la lettera ha due righe: la PEC, con la sua ricevuta, e la stampa da spedire, con lo stesso PDF.</span></li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2"><Table2 class="w-4 h-4" /> La tabella dei movimenti</h3>
                        <p class="mb-2">«Movimenti contabili» è la scheda che si apre per prima. Ogni blocco ha, nell'ordine:</p>
                        <ol class="mb-2 list-decimal space-y-1 pl-5">
                            <li>«Saldo iniziale», al primo giorno dell'esercizio;</li>
                            <li>i movimenti della persona in questo condominio, in ordine di data;</li>
                            <li>in fondo «Saldo a oggi», o il saldo alla fine dell'esercizio.</li>
                        </ol>
                        <p class="mb-3">
                            Nello stesso giorno gli addebiti vengono prima dei pagamenti; uno storno fatto lo stesso giorno del movimento che annulla viene dopo di lui.
                        </p>
                        <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800">
                            <ul class="space-y-2">
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span><strong>«Data»</strong>: la data del movimento. Se il movimento è stato inserito un altro giorno, sotto c'è «Registrata il» con quel giorno: solo nella pagina, non nella stampa. Sotto ancora il protocollo.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span><strong>«Descrizione»</strong>: la causale, la gestione, la rata con la sua scadenza, l'unità e il bollino dello stato della rata.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span><strong>«Addebiti»</strong> e <strong>«Pagamenti»</strong>: il dare e l'avere della persona. <strong>«Saldo»</strong>: il saldo dopo la riga, in rosso un debito, in verde un credito.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>La «i» accanto a un addebito mostra il saldo prima, il movimento e il saldo dopo. Di una rata con un debito o un credito da esercizi precedenti mostra anche la quota della spesa, il recupero del debito o lo sconto del credito, e quanto si paga per quella quota.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span><strong>La legenda</strong>, in testa alla tabella, spiega le icone del tipo («Emissione», «Incasso», «Storno», «Compensazione», «Rimborso») e i colori dello stato («Saldata», «Parziale», «Non pagata», «Credito»).</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>Il bollino accanto a una rata è uno di questi: «PAGATA», «PARZIALE», «NON PAGATA», «COMPENSATA», «CREDITO».</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>«STORNATA» segna un incasso o una compensazione stornati, e le righe del loro storno: restano nella tabella, fuori dai totali.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>Su un esercizio chiuso il bollino della rata è lo stato che aveva alla sua fine: un versamento registrato dopo non conta.</span></li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2"><Printer class="w-4 h-4" /> La stampa</h3>
                        <div class="space-y-3 rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-800/50">
                            <ul class="space-y-2">
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>«Estratto conto», nel menu «Azioni», apre la finestra «Stampa l'estratto conto»: spunti gli esercizi, e «Apri il PDF» lo apre in un'altra scheda del browser.</span></li>
                            </ul>
                            <p class="font-semibold text-slate-900 dark:text-white">Il PDF ha:</p>
                            <ul class="list-disc space-y-1 pl-5">
                                <li>gli esercizi spuntati nella finestra, con gli stessi blocchi della pagina;</li>
                                <li>il giorno della stampa, la persona con il codice fiscale e l'email, le sue unità;</li>
                                <li>le quattro cifre (saldo iniziale, totale addebiti, totale versato, saldo finale);</li>
                                <li>il credito disponibile quando c'è, con la rata che copre;</li>
                                <li>le note di chi risponde in solido e i versamenti per conto di altri;</li>
                                <li>la tabella dei movimenti, con i totali in fondo.</li>
                            </ul>
                            <ul class="space-y-2">
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>Gli addebiti personali ci sono come righe della tabella. Non ci sono la data di registrazione, l'elenco degli addebiti, gli accordi e le lettere.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>Con un esercizio solo il titolo dice «Esercizio», con più d'uno «Esercizi».</span></li>
                            </ul>
                        </div>
                    </section>
                </div>
            </div>
        </SheetContent>
    </Sheet>
</template>
