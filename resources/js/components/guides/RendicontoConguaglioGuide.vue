<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La guida della scheda «Conguaglio» del rendiconto, nella finestra che si apre di lato: la proposta di conguaglio per persona e unità, come si legge una
 * riga, le gestioni e le uscite che nessuno paga con l'addebito a una persona, le stampe e i fogli per i condòmini (spiegati qui, dove si fanno), e il
 * conguaglio nelle altre schede. Ogni frase dice ciò che la pagina e il server fanno oggi.
 */
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { ChevronRight, Layers, ListFilter, Mail, Rows3, Scale, UserRound, Waypoints } from 'lucide-vue-next';

// Il caso del conguaglio (Coda 1050): la guida dice ciò che la pagina dice oggi, non sempre «una proposta».
const props = withDefaults(defineProps<{ open: boolean; caso?: 'proposta' | 'votato' | 'portato' | 'rinviato'; annoNuovo?: string | null }>(), { caso: 'proposta', annoNuovo: null });
defineEmits(['update:open']);
</script>

<template>
    <Sheet :open="open" @update:open="$emit('update:open', $event)">
        <SheetContent class="sm:max-w-2xl overflow-y-auto w-full sm:w-[600px] p-0" data-testid="guida-rendiconto-conguaglio">
            <div class="px-6 py-8">
                <SheetHeader class="mb-8">
                    <div class="flex items-center gap-3 mb-2">
                        <div class="p-2 bg-blue-100 text-blue-700 rounded-lg dark:bg-blue-900 dark:text-blue-300">
                            <Scale class="w-6 h-6" />
                        </div>
                        <SheetTitle class="text-2xl font-extrabold tracking-tight">Guida: il conguaglio</SheetTitle>
                    </div>
                    <SheetDescription class="text-base text-slate-600 dark:text-slate-400">
                        La proposta di conguaglio per persona e unità, le spese che nessuno paga, e il foglio di ogni persona da stampare o mandare per email.
                    </SheetDescription>
                </SheetHeader>

                <div class="space-y-8 text-sm text-slate-700 dark:text-slate-300">
                    <section>
                        <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2"><Scale class="w-4 h-4" /> {{ props.caso === 'proposta' || props.caso === 'rinviato' ? 'Una proposta' : 'Un conguaglio approvato' }}</h3>
                        <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800">
                            <ul class="space-y-2">
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>Per persona e unità, in ogni gestione: le spese dell'esercizio che le toccano, più le spese personali non ancora chieste, meno le quote dei piani.</span></li>
                                <li v-if="props.caso === 'votato'" class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>È approvato dall'assemblea: si registra con «Approva» e passa nei saldi del {{ props.annoNuovo }}.</span></li>
                                <li v-else-if="props.caso === 'portato'" class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>È approvato e portato nei saldi del {{ props.annoNuovo }}: si chiede con le rate del {{ props.annoNuovo }}.</span></li>
                                <li v-else-if="props.caso === 'rinviato'" class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>È ancora una proposta: l'assemblea ha approvato il rendiconto e non il riparto, e il conguaglio si porta quando il riparto è approvato.</span></li>
                                <li v-else class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>È una proposta, da approvare dall'assemblea: si registra quando il rendiconto è approvato.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>Per l'esercizio aperto è a oggi, e cambia a ogni registrazione; per uno finito è alla fine dell'esercizio. La riga in testa dice anche quando è stato calcolato; al passaggio del mouse, quanto ha chiesto la lettura.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>Sono i dati di tutti i condòmini. «Come si legge», sotto la data, apre questa guida.</span></li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2"><Rows3 class="w-4 h-4" /> Come si legge una riga</h3>
                        <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800">
                            <ul class="space-y-2">
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>«Conguaglio» è «Spese» (quelle dell'esercizio) più «Personali non chieste» meno «Quote dei piani».</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>«Saldo finale» è la «Posizione sulle rate», come nell'estratto conto della persona, più i saldi «Fuori dalle rate», più il conguaglio.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>Sotto la cifra c'è scritto «da versare» o «a credito»: il segno non serve.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>Ogni spesa è divisa per competenza, fra chi era titolare nei giorni a cui si riferisce, con le tabelle e i millesimi della voce. Sotto l'unità ci sono i giorni di chi l'ha avuta per una parte dell'anno; con più ruoli sulla stessa unità, i giorni di ogni ruolo.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>Ogni voce è divisa fino al centesimo, e i pochi centesimi che restano vanno a chi ne aveva la frazione più grande: per questo non c'è una riga di arrotondamenti.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>Una persona con più unità ha anche la riga del suo totale.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>Una colonna senza cifre non si vede: «Personali non chieste» e «Fuori dalle rate» ci sono solo se qualcuno ne ha una.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>A destra di ogni riga, il menu con i tre puntini: «Il suo foglio, in PDF» e «Il suo estratto conto».</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>Quando un piano dell'esercizio ha rate non ancora emesse, il saldo finale non le comprende: lo dice la testata della gestione, con la cifra, e sotto la quota di ogni persona c'è quanto resta da emettere.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>«Non disponibile», con il perché, quando il programma non ha la cifra: i totali non contano quelle righe. Sotto la riga ci sono anche le note dei passaggi.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>Le righe sono a pagine; «Il condominio», in fondo, ha i totali di tutte.</span></li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2"><UserRound class="w-4 h-4" /> L'inquilino senza rate</h3>
                        <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800">
                            <ul class="space-y-2">
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span><strong>Quando:</strong> un inquilino senza rate a suo nome (entrato dopo il piano).</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span><strong>Dove:</strong> la riga «(senza rate)», sotto chi ha la cifra. «Cambia» apre la finestra.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span><strong>Rimborsa:</strong> la chiede il condominio a chi ha le rate; l'inquilino gliela rimborsa con il prospetto.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span><strong>Al condominio:</strong> la chiede il condominio all'inquilino, nel suo conguaglio.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span><strong>Non rimborsa:</strong> la chiede a chi ha le rate; fra loro nessun rimborso.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span><strong>Due importi:</strong> all'inquilino l'importo scritto, il resto a chi ha le rate, che se lo fa rimborsare. Se la parte è a credito, anche l'importo lo è.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span><strong>Perché:</strong> facoltativo, resta nel registro delle modifiche.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span><strong>Proposta:</strong> finché non salvi, l'ultima scelta salvata in questo condominio; la prima volta «Rimborsa». Se salvando cambia quella di altri, la finestra lo dice.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span><strong>Invio dei fogli:</strong> se non hai ancora scelto, «Invia i fogli per email» elenca la riga e chiede di confermarla: confermata, si salva e i fogli partono. In un esercizio chiuso la conferma non si salva.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span><strong>Prospetto:</strong> nella pagina dell'unità, il prospetto sul consuntivo segue la scelta.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span><strong>Foglio e stampa per persona:</strong> sotto chi ha le rate una riga dice che comprende la parte dell'inquilino e che la rimborsa con il prospetto (con «Non rimborsa»: regolati fra voi; con «Al condominio» niente). Il perché non si stampa.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span><strong>Più persone con le rate:</strong> la parte va ai giorni in cui ognuna era titolare insieme all'inquilino.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span><strong>Esercizio chiuso:</strong> la scelta si legge, non si cambia.</span></li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2"><Layers class="w-4 h-4" /> Le gestioni e le uscite che nessuno paga</h3>
                        <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800">
                            <ul class="space-y-2">
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>Ogni gestione ha la sua scheda, con i totali in alto. Per un'opera straordinaria con i lavori in corso la scheda dice lo speso e il chiesto: il conguaglio si propone quando chiudi i lavori, con «Chiudi i lavori», che chiede il giorno in cui sono finiti e dice prima le cifre.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>Un'opera finita in un esercizio prima ha il conguaglio nel suo rendiconto; se qui ha spese scritte dopo la fine, c'è «Apri la gestione».</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>Se quel rendiconto è approvato la fine non si sposta più: le spese scritte dopo, e i piani rate fatti dopo l'approvazione, si conguagliano qui.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>Un'opera si divide tutta con i millesimi dell'anno della delibera, o dell'anno in cui è finita se la delibera è arrivata dopo. Se quelli di oggi sono diversi, la scheda lo dice.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span><strong>«Le uscite che nessuno paga»</strong>: le spese che il programma non ha potuto dividere, voce per voce, con il perché e che cosa fare. Il nome della voce apre il suo piano dei conti; «Apri il riepilogo» apre il riepilogo finanziario. Ci sono anche le spese fuori dai capitoli.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>Le spese di giorni senza un titolare si possono addebitare a una persona: «Addebita a una persona» apre la finestra dell'addebito con quello che resta. Il programma propone la persona, l'importo e la causale; scegli tu e registri. Gli addebiti già fatti sono scritti accanto, con a chi e quanto.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>Sotto la tabella, una riga dice che cosa diventano i crediti e i debiti verso i condòmini se l'assemblea approva e il conguaglio si registra.</span></li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2"><Layers class="w-4 h-4" /> La stagione</h3>
                        <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800">
                            <ul class="space-y-2">
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span><strong>Che cos'è:</strong> una gestione ordinaria con le due date, a cavallo di due esercizi (un riscaldamento da ottobre ad aprile). Il conguaglio è uno solo, alla fine.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span><strong>In corso:</strong> accanto al nome c'è «Stagione in corso fino al» e la data; a destra «Spesi finora» e «Rate emesse», sul totale delle rate. Non c'è nessuna proposta.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span><strong>A oggi:</strong> nella riga di ogni persona, la colonna «Al» con la data: quanto toccherebbe con le spese scritte fino a oggi contro le rate emesse. «Solo per sapere: non si riporta e non si paga.» Per un'unità che ha cambiato titolare la cifra non c'è e la riga dice perché.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span><strong>Finita:</strong> «Stagione finita il» e la data. Il conguaglio è sulle spese e sulle rate di tutta la stagione, ogni anno con i suoi millesimi. Sotto la persona, una riga per anno: «2026 € 900,00 · 2027 € 2.520,00».</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span><strong>Una gestione per stagione:</strong> per l'inverno dopo si crea la gestione nuova, con le sue date. Se un anno è già approvato, date che cambierebbero il suo conguaglio non si salvano.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span><strong>Stampe e fogli:</strong> dicono la stagione in una frase ferma. La cifra a oggi cambia ogni giorno: sulla carta e nelle versioni fermate non c'è.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span><strong>Se non si propone:</strong> la scheda «Controlli» dice se la gestione non ha le date, se la stagione finisce in un esercizio a cui non è legata, o se una tabella è cambiata a metà stagione.</span></li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2"><ListFilter class="w-4 h-4" /> Trovare una persona: i filtri</h3>
                        <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800">
                            <ul class="space-y-2">
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span><strong>«Persona o unità…»</strong>: scrivi un nome o un interno, e scegline anche più di uno. Di un'unità vedi tutti quelli che l'hanno avuta nell'anno.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span><strong>«Tutte le gestioni»</strong>: una gestione sola. <strong>«Da versare e a credito»</strong>: in ogni gestione, chi ha almeno un'unità con il conguaglio da versare, o a credito. Le sue altre unità restano accanto, con il totale.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span><strong>Le stampe e i fogli seguono i filtri</strong>: la stampa «Conguaglio per persona», i fogli da scaricare e «Invia per email» valgono per le persone che vedi. Quante sono lo dice la riga sotto.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>Con le persone scelte i totali non ci sono, né qui né nella stampa: accanto a due persone si leggerebbero come la loro somma. La stampa dice in testa di chi sono le righe.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>Chi ha solo la stagione in corso, senza rate, si vede nella scheda con la cifra a oggi. Nella stampa c'è il suo nome, senza cifre: il conguaglio si propone quando la stagione finisce.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span><strong>Un esempio</strong>: Anna Bianchi ti chiede il suo conguaglio. Scrivi «Bianchi», la scegli, apri «Stampa» e premi «Conguaglio per persona»: esce un foglio con le sole righe sue.</span></li>
                                <!-- Coda 1115 (decisione 1530): la testa della scheda su una persona sola, con il conguaglio riportato. -->
                                <li class="flex gap-2" data-testid="guida-testa-del-riporto"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span><strong>Una persona sola, con il conguaglio già riportato</strong>: sopra le righe c'è la sua riga del prospetto chiusura e apertura della scheda «Controlli», in parole: la cifra passata nel nuovo anno e, quando sono diversi, l'approvato con il perché e il conto di oggi. Gialla se la riga non torna, grigia se torna.</span></li>
                                <li class="flex gap-2" data-testid="guida-testa-riga-fuori"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span><strong>Una riga rimasta fuori dal riporto</strong>: non c'è una cifra riportata, c'è il perché, e la riga si porta con «Riporta il conguaglio». Alla testa ci arrivi anche dalla scritta di un saldo riportato, in «Saldi iniziali» e nell'estratto conto della persona.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span><strong>Un esempio</strong>: Rossi ha € 100,00 approvati e riportati nel 2027; una fattura del 2026 registrata dopo l'approvazione porta il suo conto di oggi a € 112,40. La riga, in giallo, dice: Riportato nel 2027: € 100,00, l'approvato. Il conto di oggi dà € 112,40, € 12,40 in più. Con le due cifre uguali è grigia, con la sola prima frase.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span><strong>Un altro esempio</strong>: Bianchi ha € 220,00 approvati, e dopo l'approvazione un addebito gliene chiede € 50,00. La riga dice: Riportato nel 2027: € 170,00. L'approvato è € 220,00: dopo la versione approvata sono stati chiesti € 50,00 con un piano o un addebito; nel 2027 si porta il resto.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>«Togli i filtri» rimette tutte le persone.</span></li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2"><Mail class="w-4 h-4" /> Le stampe e i fogli per i condòmini</h3>
                        <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800">
                            <ul class="space-y-2">
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span><strong>«Stampa»</strong> ha due voci. «Conguaglio per persona»: la proposta delle persone che vedi. «Consuntivo per tabella»: per ogni unità, i millesimi e la parte della spesa di ogni tabella, sempre di tutto il condominio.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span><strong>Il foglio di ogni persona</strong>: le sue unità, voce per voce, il conguaglio e il saldo, con la firma. Quello di una persona si apre dal menu con i tre puntini, a destra della riga.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>Nelle stampe e nei fogli non ci sono segni: accanto a ogni cifra c'è «da versare» o «a credito». Di una gestione ancora in corso, al posto della proposta, c'è «a fine stagione» o «a fine opera».</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span><strong>«Fogli per le persone»</strong> li fa tutti insieme: li scarichi in un archivio, con un PDF a testa, o li mandi con «Invia per email». Se le persone sono troppe per un archivio, scarichi quelli di una pagina dell'elenco, o scegli le persone con i filtri.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>«Invia per email» manda il foglio di ogni persona che vedi, in PDF, ai suoi indirizzi. Prima di inviare vedi l'anteprima: chi riceve il foglio, a quali indirizzi, e chi non ha un indirizzo, con il suo foglio da scaricare.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>Accanto a ogni persona c'è l'ultimo invio del suo foglio, con «il PDF del foglio» partito. Un foglio non partito si rimanda con «Invia di nuovo, con le cifre di oggi»; «Rimanda i fogli non partiti», che li rimanda insieme, vale per tutto l'esercizio, anche con un filtro.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>Le note dei passaggi e gli avvisi sono per te: stanno solo in questa scheda, e le stampe per i condòmini non li hanno.</span></li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2"><Waypoints class="w-4 h-4" /> Il conguaglio nelle altre schede</h3>
                        <div class="bg-slate-50 dark:bg-slate-800/50 p-4 rounded-xl border border-slate-200 dark:border-slate-800">
                            <ul class="space-y-2">
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>Quattro controlli leggono il conguaglio: «Il conguaglio divide le spese dell'esercizio», «Ogni unità ha la sua parte», «Le quote tornano con il riparto», «Le spese personali tornano con le anticipazioni». Sono nella scheda «Controlli».</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>Nella «Sintesi» il riquadro «Conguaglio» ha la cifra del condominio. Quando registri l'approvazione del rendiconto, la Sintesi chiede se l'assemblea ha approvato anche lo stato di riparto, cioè questo conguaglio per persona.</span></li>
                                <li class="flex gap-2"><ChevronRight class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" /><span>Gli interessi e le spese addebitati a singole persone, quando sono versati, riducono le spese da dividere: il «Riepilogo finanziario» li mostra.</span></li>
                            </ul>
                        </div>
                    </section>
                </div>
            </div>
        </SheetContent>
    </Sheet>
</template>
