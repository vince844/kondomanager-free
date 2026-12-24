<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La guida in-app dell'interruttore «già versato» e dell'elenco che apre.
 *
 * ## Perché esiste (beta.70)
 *
 * ⚠️ **Su domanda di Vincenzo** — *«abbiamo spiegato nella guida a cosa serve questa opzione?»*.
 * La risposta, misurata su tutte e diciannove le guide del progetto, era **no**: `SaldiGuide` la
 * nomina una volta di sfuggita parlando d'altro, la pagina del piano dei conti ha due guide che non
 * la citano, la pagina «Già versato» non ha nessun pannello, e `PianoRateGuide` non la nomina
 * benché sia là che l'effetto si vede.
 *
 * L'unica spiegazione esistente era la riga sotto l'interruttore. Ma quell'interruttore apre una
 * funzione intera — una pagina, un elenco per unità, un modale — e cambia il risultato del riparto.
 *
 * ## Le due cose che nessuno poteva sapere
 *
 * Sono il motivo per cui questa guida non è un adempimento:
 *
 * 1. **La copertura di una riga «dell'unità» è per immobile, non per soggetto.** Su una voce
 *    ripartita fra proprietario e inquilino il versamento viene tolto dal lordo dell'unità
 *    **prima** della spaccatura fra i due: un versamento del solo proprietario finisce per
 *    scontare anche l'inquilino. È una decisione presa e dichiarata (D8 in
 *    `docs/fondo_accantonato_e_quadratura_sp.md`, «segnalare, non correggere»), non un difetto —
 *    e va detta a chi la subisce. Con «Versato da» (decisione 17) la riga ha una persona e lo
 *    sconto va solo alla sua quota: la guida dice le due strade.
 * 2. **La quota non scende mai sotto zero.** Chi ha versato più della sua parte non ottiene un
 *    credito automatico: l'eccedenza viene rilevata e finisce come attività nell'Inbox, con
 *    l'importo per unità.
 *
 * ## Aggiornata nella beta.75
 *
 * Aggiunta la scheda «Le due scelte» e agganciata la guida anche alla pagina di **dettaglio**
 * (`ContributiEdit.vue`), dove prima non c'era: la guida esisteva solo sull'elenco e sul piano
 * dei conti, mentre le due decisioni che contano — natura del versamento e stato della liquidità —
 * si prendono proprio lì. La terza opzione di liquidità («già nel saldo di apertura») nasce con
 * questa beta: senza di lei chi apriva la cassa dall'estratto conto si vedeva contare i soldi due
 * volte, e la guida non aveva modo di avvisarlo.
 *
 * ⚠️ Ogni affermazione di questo file è stata verificata sul codice il 22/08/2026, in
 * `CalcoloQuoteService::nettingGiaVersato()`, `ContributoVersatoController`, `ContoController` e
 * nella migrazione che ha introdotto la colonna. Se cambia uno di quei comportamenti, questo file
 * va corretto insieme.
 */
import { Sheet, SheetContent, SheetHeader, SheetTitle, SheetDescription } from '@/components/ui/sheet';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { AlertTriangle, HandCoins, Info, Users } from 'lucide-vue-next';

defineProps<{ open: boolean }>();
defineEmits(['update:open']);
</script>

<template>
    <Sheet :open="open" @update:open="$emit('update:open', $event)">
        <SheetContent class="w-full overflow-y-auto p-0 sm:w-[600px] sm:max-w-2xl">
            <div class="px-6 py-8">
                <SheetHeader class="mb-8">
                    <div class="mb-2 flex items-center gap-3">
                        <div class="rounded-lg bg-teal-100 p-2 text-teal-700 dark:bg-teal-900 dark:text-teal-300">
                            <HandCoins class="h-6 w-6" />
                        </div>
                        <SheetTitle class="text-2xl font-extrabold tracking-tight">Guida: già versato</SheetTitle>
                    </div>
                    <SheetDescription class="text-base text-slate-600 dark:text-slate-400">
                        A cosa serve l'interruttore, cosa cambia nel riparto, e due comportamenti
                        che è meglio conoscere prima di usarlo.
                    </SheetDescription>
                </SheetHeader>

                <Tabs default-value="cosa" class="w-full">
                    <TabsList class="mb-6 grid h-auto w-full grid-cols-3 sm:grid-cols-5">
                        <TabsTrigger value="cosa">A cosa serve</TabsTrigger>
                        <TabsTrigger value="riparto">Nel riparto</TabsTrigger>
                        <TabsTrigger value="decisioni">Le scelte</TabsTrigger>
                        <TabsTrigger value="data">La data</TabsTrigger>
                        <TabsTrigger value="attenzione">Da sapere</TabsTrigger>
                    </TabsList>

                    <!-- ── A COSA SERVE ────────────────────────────────────────── -->
                    <TabsContent value="cosa" class="space-y-6 text-sm text-slate-700 dark:text-slate-300">
                        <section>
                            <h3 class="mb-3 flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100">
                                <Info class="h-4 w-4 text-teal-600" /> Il caso che risolve
                            </h3>
                            <p>
                                Stai preventivando una spesa che i condòmini hanno <strong>già cominciato a
                                pagare</strong> prima che questa contabilità esistesse — un lavoro deliberato
                                l'anno scorso con acconti già raccolti, un fondo messo da parte a mano, una
                                colletta gestita col vecchio programma.
                            </p>
                            <p class="mt-2">
                                Se metti la spesa a preventivo senza dire niente, il riparto la chiede
                                <strong>tutta un'altra volta</strong>. Se non la metti, il preventivo non
                                quadra con il rendiconto. L'interruttore serve a dire la terza cosa: la spesa
                                è quella, ma una parte è già in cassa.
                            </p>
                        </section>

                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Come si usa, in tre passi</h3>
                            <ol class="ml-5 list-decimal space-y-1.5">
                                <li>Accendi l'interruttore sulla voce di spesa.</li>
                                <li>La voce compare nell'elenco <strong>«Già versato»</strong>, dove registri
                                    quanto ha versato <strong>ciascuna unità</strong>.</li>
                                <li>Generi il piano rate: a ogni unità viene chiesto solo il residuo.</li>
                            </ol>
                            <p class="mt-2 text-xs text-slate-500">
                                Si registra per <strong>unità immobiliare</strong>, e puoi dire anche
                                <strong>chi ha versato</strong> («Versato da»): senza una persona il versamento
                                è dell'unità, ed è il dettaglio da cui dipende lo sconto, spiegato in «Da sapere».
                            </p>
                        </section>

                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Non è un saldo iniziale</h3>
                            <p>
                                I saldi iniziali sono la <strong>fotografia complessiva</strong> del dare e
                                avere di un'unità quando la contabilità comincia. Il già versato è legato a
                                <strong>una voce di spesa precisa</strong>, e serve a scontare quella e solo
                                quella. Se hai già caricato i saldi iniziali, quella cifra è dentro il saldo:
                                registrarla anche qui la conterebbe due volte.
                            </p>
                        </section>

                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Un capitolo non può averlo</h3>
                            <p>
                                L'interruttore vale solo sulle voci che portano un importo. Su un capitolo —
                                che raggruppa e basta — viene spento automaticamente: il denaro si registra
                                dove sta la spesa.
                            </p>
                        </section>
                    </TabsContent>

                    <!-- ── NEL RIPARTO ─────────────────────────────────────────── -->
                    <TabsContent value="riparto" class="space-y-6 text-sm text-slate-700 dark:text-slate-300">
                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">In che ordine avvengono le cose</h3>
                            <p>
                                Il motore prima <strong>ripartisce la spesa intera</strong> secondo la tabella
                                millesimale, poi <strong>sottrae</strong> a ciascuna unità quello che ha già
                                versato. Non è la stessa cosa che ripartire il residuo: la quota di ognuno
                                resta quella che gli spetta, e lo sconto è personale.
                            </p>
                            <p class="mt-2 text-xs text-slate-500">
                                Un esempio: spesa € 10.000,00, due unità a 500 millesimi ciascuna, una ha già
                                versato € 3.000,00. Le quote restano € 5.000,00 a testa, e a chi ha versato
                                viene chiesto € 2.000,00.
                            </p>
                        </section>

                        <div class="flex items-start gap-3 rounded-lg bg-amber-50 p-4 dark:bg-amber-900/20">
                            <AlertTriangle class="mt-0.5 h-5 w-5 shrink-0 text-amber-600" />
                            <div class="space-y-2 text-xs text-amber-900 dark:text-amber-200">
                                <p>
                                    <strong>La quota non scende mai sotto zero.</strong> Se un'unità ha versato
                                    più della sua parte, l'eccedenza <strong>non diventa un credito
                                    automatico</strong>: le viene chiesto zero, e la differenza ti arriva come
                                    attività in «Da fare», con l'importo unità per unità.
                                </p>
                                <p>
                                    È denaro dei condòmini che sta da qualche parte: va deciso cosa farne —
                                    restituirlo, o registrarlo come credito su un'altra gestione — e il
                                    programma non lo fa al posto tuo.
                                </p>
                            </div>
                        </div>

                        <section data-scheda="piu-piani">
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Più piani sulla stessa voce</h3>
                            <ul class="space-y-1.5">
                                <li><strong>Che cosa fa:</strong> il già versato si toglie una volta sola, fra tutti i piani della voce nell'esercizio. Ogni piano toglie quello che gli altri non hanno già tolto.</li>
                                <li><strong>Quando la voce cambia:</strong> se uno sforo alza la voce, o la abbassi da «Modifica», il piano dopo toglie il resto del già versato sulla parte della voce che resta da chiedere.</li>
                                <li><strong>Che cosa vedi:</strong> voce € 1.200,00, € 300,00 di già versato tolti dal preventivo, fattura da € 6.100,00: il piano integrativo chiede € 4.900,00, i due piani insieme € 5.800,00.</li>
                                <li><strong>Se correggi la cifra dopo:</strong> le rate già emesse non cambiano, e la differenza la chiede il conguaglio. Da € 200,00 a € 150,00, il conguaglio chiede € 50,00 a quell'unità; il messaggio del salvataggio lo dice. Se nessuna rata è emessa, ricalcola il piano.</li>
                                <li><strong>Che cosa fai:</strong> niente, per i piani nuovi. Sui piani di prima la pagina del piano dice «Il già versato è stato tolto due volte»: ricalcola il piano in bozza; se le rate sono emesse, prima annulla le emissioni.</li>
                            </ul>
                        </section>

                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Il preventivo non cambia</h3>
                            <p>
                                La voce resta a bilancio per il suo importo pieno: è quello che la spesa costa.
                                A cambiare è solo <strong>quanto viene chiesto adesso</strong>. È il motivo per
                                cui il piano rate può sommare meno del preventivo senza che ci sia niente di
                                sbagliato.
                            </p>
                        </section>
                    </TabsContent>

                    <!-- ── DA SAPERE ───────────────────────────────────────────── -->
                    <TabsContent value="decisioni" class="space-y-6 text-sm text-slate-700 dark:text-slate-300">
                        <p>
                            La pagina di dettaglio ti chiede <strong>tre cose che il programma non può
                            dedurre</strong>: che natura hanno quei soldi, dove si trovano oggi, e per quale
                            esercizio valgono. Sbagliarle non produce un errore — produce un bilancio che non torna, mesi dopo.
                        </p>

                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">1. Fondo deliberato o rate già riscosse?</h3>
                            <p class="mb-2">
                                <strong>Fondo deliberato:</strong> l'assemblea ha costituito un fondo per
                                quell'opera (art. 1135 c.c.). Le somme hanno un <strong>vincolo di
                                destinazione</strong> e non possono essere spese per altro senza una nuova
                                delibera. Il programma lo fa valere: non ti lascia appoggiarle su una cassa
                                liberamente utilizzabile per gli imprevisti.
                            </p>
                            <p>
                                <strong>Rate già riscosse:</strong> somme incassate e non ancora spese, senza
                                un fondo deliberato. Restano conguagliabili a fine gestione.
                            </p>
                            <div class="mt-3 flex items-start gap-3 rounded-lg bg-slate-50 p-4 dark:bg-slate-800/50">
                                <Info class="mt-0.5 h-5 w-5 shrink-0 text-slate-500" />
                                <p class="text-xs text-slate-600 dark:text-slate-400">
                                    La distinzione la stabilisce la <strong>delibera</strong>, non il software.
                                    Attribuire un vincolo che l'assemblea non ha deliberato — o ignorarne uno
                                    esistente — è un problema legale, non contabile.
                                </p>
                            </div>
                        </section>

                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">2. Dove sono quei soldi, oggi?</h3>
                            <p class="mb-3">
                                Il riparto non se ne occupa — a lui basta sapere quanto è già stato versato.
                                Ma quei soldi <strong>esistono anche fuori dal riparto</strong>, e la risposta
                                decide se il programma deve scriverli in cassa o no. Si risponde una volta sola per
                                le righe di un esercizio: quelle di un altro esercizio hanno la loro risposta.
                            </p>
                            <ul class="ml-5 list-disc space-y-2">
                                <li>
                                    <strong>Sono ancora fermi, mai spesi.</strong> Sono su un conto del
                                    condominio e il programma non li ha ancora visti: li accredita subito sulla
                                    cassa che scegli, come farebbe con un saldo di apertura. Se poi correggi gli
                                    importi, la cassa segue: da € 1.863,27 a € 1.683,27 scende di € 180,00, e
                                    azzerando le righe i soldi escono. La pagina lo dice sopra «Salva».
                                </li>
                                <li>
                                    <strong>Sono fermi, e già nel saldo di apertura.</strong> Sono in banca, ma
                                    il saldo di apertura che hai inserito nella cassa <strong>li comprende
                                    già</strong> — è il caso di chi parte dall'estratto conto, cioè quasi
                                    sempre. Qui il programma registra solo il vincolo e <strong>non scrive
                                    nulla</strong>: accreditarli li conterebbe due volte.
                                </li>
                                <li>
                                    <strong>Sono già stati spesi come acconto.</strong> Sono usciti verso il
                                    fornitore prima di KondoManager. Non c'è liquidità da registrare, e il
                                    debito verso quel fornitore va verificato a mano quando registrerai la
                                    fattura: potrebbe essere già scontato dell'acconto, oppure no.
                                </li>
                            </ul>
                            <div class="mt-3 flex items-start gap-3 rounded-lg bg-amber-50 p-4 dark:bg-amber-900/20">
                                <AlertTriangle class="mt-0.5 h-5 w-5 shrink-0 text-amber-600" />
                                <p class="text-xs text-amber-900 dark:text-amber-200">
                                    <strong>La domanda da farsi è una sola:</strong> il saldo che ho scritto
                                    aprendo la cassa comprendeva già questi soldi? Se l'hai preso dall'estratto
                                    conto, la risposta è sì — e la scelta giusta è la seconda.
                                </p>
                            </div>
                            <p class="mt-3">
                                Se correggi in meno e quei soldi sono già usciti, la cassa va sotto zero. Il programma salva
                                lo stesso, e ti dice di controllare le uscite già registrate.
                            </p>
                            <p class="mt-3" data-testid="guida-cassa-diversa">
                                Se l'elenco dice <strong>«La cassa non corrisponde»</strong>, un salvataggio fatto con una versione di
                                prima ha lasciato la cassa con di più o con di meno. Apri la voce: l'avviso in alto dice di quanto,
                                e «Salva» scrive la differenza.
                            </p>
                        </section>

                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">3. Per quale esercizio vale?</h3>
                            <ul class="space-y-2">
                                <li class="rounded-lg border border-slate-200 p-3 dark:border-slate-800"><strong>Un esercizio.</strong> Il piano rate di un esercizio toglie solo il già versato di quell'esercizio: se il versamento era per la spesa del 2026, il piano del 2027 sulla stessa voce lo chiede per intero.</li>
                                <li class="rounded-lg border border-slate-200 p-3 dark:border-slate-800">Con <strong>«Tutti gli esercizi»</strong> lo tolgono tutti i piani della voce, ognuno per la sua parte: è il caso di un fondo lavori chiesto in più anni. La somma degli importi che quei piani chiedono sulla voce non può superare l'importo della voce.</li>
                                <li class="rounded-lg border border-slate-200 p-3 dark:border-slate-800">Per una voce senza versamenti la pagina non propone nessun esercizio e non salva finché non ne scegli uno; i versamenti registrati prima di questa scelta valgono per «Tutti gli esercizi», come prima.</li>
                                <!-- Decisioni 1144 e 1139: una riga per esercizio; la conferma prima di cambiare «Vale per» con righe non salvate. -->
                                <li class="rounded-lg border border-slate-200 p-3 dark:border-slate-800" data-testid="guida-una-riga-per-esercizio"><strong>Una riga per esercizio.</strong> Bianchi ha versato € 2.000,00 per il 2026 e € 500,00 per il 2027 su «Lavori tetto», Interno 4: sono due righe, una con «Vale per» 2026 e una con «Vale per» 2027, e ogni piano toglie la sua. Una riga di un esercizio non sta accanto a una per «Tutti gli esercizi» della stessa persona, che vale anche lì.</li>
                                <li class="rounded-lg border border-slate-200 p-3 dark:border-slate-800" data-testid="guida-vale-per-non-salvate">La pagina mostra le righe dell'esercizio di «Vale per», e salvando sostituisce solo quelle. Se cambi «Vale per» con righe scritte e non salvate, la pagina chiede prima di riaprirsi con le righe dell'altro esercizio: «Annulla» le tiene, per salvarle.</li>
                            </ul>
                            <ul class="ml-5 mt-2 list-disc space-y-1">
                                <li>Conta anche il piano che chiede la voce con il suo capitolo, o senza un importo suo: allora con l'importo della voce.</li>
                                <li>Conta anche il piano senza voci associate, nato con le versioni di prima: con le voci che prende, quelle che nessun altro piano del suo esercizio ha già.</li>
                                <li>Se un piano non ancora generato la supera, l'anteprima della stampa del riparto lo dice al posto della tabella, con il messaggio della generazione.</li>
                            </ul>
                        </section>
                    </TabsContent>

                    <!-- La data del versamento: a chi va un versamento senza persona. -->
                    <TabsContent value="data" class="space-y-4 text-sm text-slate-700 dark:text-slate-300">
                        <section>
                            <h3 class="mb-1 font-bold text-slate-900 dark:text-slate-100">Che cosa fa</h3>
                            <p>Dice a chi va un versamento senza persona.</p>
                        </section>
                        <section>
                            <h3 class="mb-1 font-bold text-slate-900 dark:text-slate-100">Quando serve</h3>
                            <p>L'unità è stata venduta nell'anno.</p>
                        </section>
                        <section>
                            <h3 class="mb-1 font-bold text-slate-900 dark:text-slate-100">Che cosa succede</h3>
                            <ul class="ml-5 list-disc space-y-1">
                                <li>Va a chi era titolare quel giorno. Con più titolari, per le loro quote.</li>
                                <li>Senza data resta dell'unità e si divide in proporzione a quello che il piano chiede a ciascuno.</li>
                                <li>La frase sotto la riga dice a chi va, prima di salvare.</li>
                            </ul>
                        </section>
                        <section>
                            <h3 class="mb-1 font-bold text-slate-900 dark:text-slate-100">Usufrutto e nuda proprietà</h3>
                            <ul class="ml-5 list-disc space-y-1">
                                <li><strong>Quando:</strong> quel giorno l'unità ha un usufruttuario e un nudo proprietario.</li>
                                <li><strong>Chi paga la voce:</strong> già scelto. Va a chi paga la voce (l'ordinaria all'usufruttuario).</li>
                                <li><strong>Metà per uno:</strong> si divide per le quote di quel giorno.</li>
                                <li><strong>Perché:</strong> facoltativo; si vede sulla riga e nel registro delle modifiche.</li>
                                <li>Comproprietari con lo stesso ruolo: per quote, senza scelta.</li>
                            </ul>
                        </section>
                        <section>
                            <h3 class="mb-1 font-bold text-slate-900 dark:text-slate-100">Attenzione</h3>
                            <ul class="ml-5 list-disc space-y-1">
                                <li>Un giorno senza titolare lo lascia all'unità: la frase sotto la riga è gialla.</li>
                                <li>Due versamenti senza persona sulla stessa unità: intestane uno a una persona.</li>
                                <li>Mai dopo oggi.</li>
                            </ul>
                        </section>
                    </TabsContent>

                    <TabsContent value="attenzione" class="space-y-6 text-sm text-slate-700 dark:text-slate-300">
                        <div class="flex items-start gap-3 rounded-lg bg-amber-50 p-4 dark:bg-amber-900/20">
                            <Users class="mt-0.5 h-5 w-5 shrink-0 text-amber-600" />
                            <div class="space-y-2 text-xs text-amber-900 dark:text-amber-200">
                                <p><strong>Su una voce divisa fra proprietario e inquilino, lo sconto dipende da «Versato da».</strong></p>
                                <ul class="list-disc space-y-1.5 pl-4">
                                    <li>Se la riga è dell'<strong>unità</strong> (senza persona), il versamento viene tolto dal totale dell'unità <strong>prima</strong> che questo venga diviso fra i due ruoli: lo sconto vale per tutti e due.</li>
                                    <li>In pratica: se ha versato solo il proprietario e la riga è dell'unità, l'inquilino si trova la quota ridotta anche lui, in proporzione. Non è un errore di calcolo: è una conseguenza del fatto che quel versamento è dell'unità.</li>
                                    <li>Se i due versamenti vanno tenuti distinti, scegli la persona in «Versato da»: lo sconto va solo alla sua quota, e l'eventuale avanzo resta a suo nome.</li>
                                </ul>
                            </div>
                        </div>

                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Chi si può scegliere in «Versato da»</h3>
                            <ul class="ml-5 list-disc space-y-1.5">
                                <li>I titolari di oggi: proprietario, nudo proprietario, usufruttuario.</li>
                                <li>Chi lo è stato, per esempio chi ha venduto: accanto al nome c'è il periodo. L'inquilino non c'è.</li>
                                <li>Senza persona e senza data è dell'unità: dopo una vendita si divide in proporzione a quello che il piano chiede a ciascuno.</li>
                                <li>Quello che una persona ha versato oltre la sua parte resta suo, anche se ha venduto.</li>
                                <li>La sua parte si conta per i giorni dell'esercizio in cui è stata titolare, come nel piano: metà anno, metà spesa.</li>
                                <li>Dopo una vendita nell'esercizio la pagina propone «L'unità», non chi ha comprato: scegli tu la persona.</li>
                                <li>Chi non ha una riga paga la sua parte: la riga «Gli altri titolari dell'unità» dice quanto.</li>
                                <li>I giorni in cui nessuno è titolare, fra chi esce e chi entra, non si chiedono a nessuno: la riga «Giorni senza titolare» dice quanto.</li>
                            </ul>
                        </section>

                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Spegnere l'interruttore non cancella niente</h3>
                            <p>
                                Se hai già registrato dei versamenti e poi spegni l'interruttore, la voce
                                <strong>resta comunque nell'elenco</strong> e i dati restano dove sono.
                                L'interruttore decide cosa <em>compare</em>, non cosa esiste: una voce con
                                versamenti registrati non sparisce mai per una casella tolta.
                            </p>
                        </section>

                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Quando non serve</h3>
                            <ul class="ml-5 list-disc space-y-1.5">
                                <li>Se la spesa non è ancora stata pagata da nessuno: è un preventivo normale.</li>
                                <li>Se il denaro è su un <strong>fondo</strong> del condominio e non è stato
                                    versato per quella voce: là si usano i fondi e i giroconti.</li>
                                <li>Se stai caricando la situazione di partenza di un condominio che arriva da
                                    un altro gestionale: quelli sono i <strong>saldi iniziali</strong>.</li>
                            </ul>
                        </section>
                    </TabsContent>
                </Tabs>
            </div>
        </SheetContent>
    </Sheet>
</template>
