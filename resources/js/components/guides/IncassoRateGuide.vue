<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La guida in-app della registrazione di un incasso rate.
 *
 * Perché esiste (beta.49). Questa schermata ha trenta comandi e una dozzina di comportamenti che
 * dal nome non si deducono: «Paga tutto» paga solo le righe visibili, «Mostra scadute» nasconde
 * invece di evidenziare, «Resetta» lascia la pagina in manuale, «Usa credito» premuto a mano
 * rifà l'intera distribuzione. Le tre schede in cima alla pagina non ci stavano — erano già le
 * più lunghe del gestionale — e occupavano 264 px della colonna che serve a vedere le rate.
 * Sono state assorbite qui dentro, dove il testo non costa spazio.
 *
 * La regola del testo, la stessa di PianoRateGuide: non ripetere le etichette dei campi — chi
 * legge le ha davanti — ma dire cosa succede davvero quando li si tocca, e in quale ordine.
 *
 * ⚠️ Ogni affermazione di questo file è stata verificata sul codice il 12/08/2026; il conto da cui esce
 * il credito riportato e lo storno (scheda «Credito» e «Conferma») il 10/10/2026, con la 1.11.0-beta.49, e
 * il credito delle entrate dell'anno e la quota rimasta fuori dall'emissione l'11/10/2026, nella stessa beta; il portale del condòmino, il badge «Credito attivo» e «In attesa della compensazione» il 17/10/2026, con la 1.11.0-beta.52; il bonifico
 * già segnalato dal portale il 22/12/2026, con la 1.13.0-beta.6.
 * Alcune descrivono comportamenti che sono difetti aperti, non scelte: sono segnati «per ora» e hanno
 * una voce in roadmap. Se li correggi, questo file va corretto con loro.
 */
import { Sheet, SheetContent, SheetHeader, SheetTitle, SheetDescription } from '@/components/ui/sheet';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { AlertTriangle, Info, Receipt, Search, Wallet } from 'lucide-vue-next';

defineProps<{ open: boolean }>();
defineEmits(['update:open']);
</script>

<template>
    <Sheet :open="open" @update:open="$emit('update:open', $event)">
        <SheetContent class="w-full overflow-y-auto p-0 sm:w-[600px] sm:max-w-2xl">
            <div class="px-6 py-8">
                <SheetHeader class="mb-8">
                    <div class="mb-2 flex items-center gap-3">
                        <div class="rounded-lg bg-emerald-100 p-2 text-emerald-700 dark:bg-emerald-900 dark:text-emerald-300">
                            <Receipt class="h-6 w-6" />
                        </div>
                        <SheetTitle class="text-2xl font-extrabold tracking-tight">Guida: registrare un incasso</SheetTitle>
                    </div>
                    <SheetDescription class="text-base text-slate-600 dark:text-slate-400">
                        Chi paga, come si distribuisce l'importo, quando entra in gioco il credito e
                        cosa viene scritto davvero alla conferma.
                    </SheetDescription>
                </SheetHeader>

                <Tabs default-value="ricerca" class="w-full">
                    <TabsList class="mb-6 grid w-full grid-cols-4">
                        <TabsTrigger value="ricerca">Chi paga</TabsTrigger>
                        <TabsTrigger value="distribuire">Distribuire</TabsTrigger>
                        <TabsTrigger value="credito">Credito</TabsTrigger>
                        <TabsTrigger value="conferma">Conferma</TabsTrigger>
                    </TabsList>

                    <!-- ── CHI PAGA ────────────────────────────────────────────── -->
                    <TabsContent value="ricerca" class="space-y-6 text-sm text-slate-700 dark:text-slate-300">
                        <section>
                            <h3 class="mb-3 flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100">
                                <Search class="h-4 w-4 text-emerald-600" /> Le due ricerche non sono equivalenti
                            </h3>
                            <p>
                                Cercando <strong>per persona</strong>, chi scegli è insieme il soggetto della ricerca
                                e il pagante: ogni riga contiene solo le sue quote, e il residuo che leggi è davvero
                                il suo.
                            </p>
                            <p class="mt-2">
                                Cercando <strong>per immobile</strong>, la riga somma le quote di
                                <strong>tutti gli intestatari dell'unità</strong> — proprietario, inquilino,
                                usufruttuario — e il residuo è la loro somma algebrica. Il pagante non è dedotto:
                                lo scegli a parte, in «Intestatario della ricevuta».
                            </p>
                        </section>

                        <div class="flex items-start gap-3 rounded-lg bg-amber-50 p-4 dark:bg-amber-900/20">
                            <AlertTriangle class="mt-0.5 h-5 w-5 shrink-0 text-amber-600" />
                            <div class="space-y-2 text-xs text-amber-900 dark:text-amber-200">
                                <p>
                                    In ricerca per immobile, finché non scegli l'intestatario il pulsante
                                    <strong>«Usa credito» non compare su nessuna riga</strong> e al suo posto trovi
                                    «N/D». Non manca il credito: manca la persona a cui attribuirlo.
                                </p>
                                <p>Allocando su una riga che porta anche il debito di un altro, i soldi saldano solo la quota del pagante su quell'unità,
                                anche se sulla stessa rata deve altro per un'altra sua unità:</p>
                                <ul class="ml-4 list-disc space-y-1">
                                    <li>se sulla riga ne distribuisci più di quanto vale la sua quota, la parte che non è sua non ha dove andare e
                                    l'incasso <strong>si ferma</strong>, senza scrivere niente: sopra il pulsante di conferma un messaggio dice quanto
                                    deve il pagante e di chi è il resto.</li>
                                    <li>Registra un incasso per persona, con «Versato da» se ha pagato uno solo, oppure cerca per persona.</li>
                                    <li>Se su quella rata il pagante non ha proprio nessuna quota, l'incasso viene <strong>rifiutato</strong> e il
                                    motivo compare sopra il pulsante di conferma.</li>
                                </ul>
                            </div>
                        </div>

                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Vedere com'è fatta una riga</h3>
                            <p>
                                L'icona <strong>«i»</strong> accanto al nome della gestione apre l'unico punto in cui
                                si legge la composizione reale: unità, nominativo, ruolo, quota e netto, una voce per
                                ciascun intestatario. In ricerca per immobile è lì che si scopre che la riga contiene
                                persone diverse.
                            </p>
                        </section>

                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">L'intestatario è il pagante</h3>
                            <p>
                                Non è solo il nome sulla ricevuta: decide quali quote vengono saldate, quale credito è
                                utilizzabile e, salvo «Versato da», a chi va accreditato l'eventuale anticipo. L'elenco propone
                                <strong>tutte</strong> le persone del condominio, non i soli intestatari dell'unità scelta:
                            </p>
                            <ul class="mt-1 list-disc space-y-0.5 pl-5">
                                <li>chi ha o ha avuto un'unità qui;</li>
                                <li>chi è fra le persone del condominio in rubrica;</li>
                                <li>chi ha rate in un piano di questo condominio, anche se è stato tolto dal condominio dopo una vendita o staccato dall'unità con «Dissocia»: il suo debito rimasto si incassa da qui.</li>
                            </ul>
                            <p class="mt-2 text-xs text-slate-500">
                                Cambiando persona a compilazione avviata la distribuzione viene buttata via: era
                                costruita per un altro. Cambiando scheda «Persona»/«Immobile» si azzerano pagante,
                                unità, elenco e importo — ma non cassa, data, causale, filtro gestione e «Mostra
                                scadute», che restano attivi sulla ricerca successiva.
                            </p>
                        </section>

                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Chi ha versato per un altro</h3>
                            <p>
                                Quando il bonifico l'ha fatto un'altra persona — chi ha comprato che salda l'arretrato di
                                chi ha venduto, un familiare —:
                            </p>
                            <ul class="mt-1 list-disc space-y-1 pl-5">
                                <li>come pagante resta chi deve, e chi ha versato si sceglie in <strong>«Versato da»</strong>;</li>
                                <li>il denaro chiude le rate del pagante, come sempre;</li>
                                <li>le note dell'incasso dicono chi ha versato, e l'estratto conto di chi ha versato lo elenca in «Versamenti per conto
                                di altri», senza toccare il suo saldo;</li>
                                <li>vale anche per un acconto: Bianchi non ha rate da pagare e il bonifico di € 200,00 lo fa Rossi. L'acconto è di Bianchi, e le note
                                dicono che l'ha versato Rossi.</li>
                            </ul>
                            <p class="mt-3">Due cose dipendono da come si sono accordati, e le scegli tu.</p>
                            <div class="mt-2 overflow-hidden rounded-xl border border-slate-200 dark:border-slate-800">
                                <div class="grid gap-1 border-b border-slate-100 p-3 sm:grid-cols-4 sm:gap-3 dark:border-slate-800">
                                    <p class="font-medium text-slate-900 dark:text-slate-100">Se il pagante ha un credito</p>
                                    <p class="sm:col-span-3">Il modulo chiede se <strong>resta suo</strong> — il debito si paga prima con i soldi versati — o <strong>si usa
                                    adesso</strong>, prima dei soldi versati: allora quello che avanza è la parte in più di chi ha versato.</p>
                                </div>
                                <div class="grid gap-1 p-3 sm:grid-cols-4 sm:gap-3">
                                    <p class="font-medium text-slate-900 dark:text-slate-100">La <strong>parte in più</strong></p>
                                    <p class="sm:col-span-3">Va su una rata di chi ha versato: è già proposta la prima ancora da pagare nella gestione che intesta l'incasso (la più pagata), o l'ultima
                                    se sono tutte pagate (lì diventa un suo credito); se in quella gestione non ne ha, la scegli tu, anche di un'altra gestione.</p>
                                </div>
                            </div>
                            <ul class="mt-2 list-disc space-y-1 pl-5 text-xs text-slate-500">
                                <li>Se chi ha versato non ha rate emesse in questo condominio, la parte in più non può diventare un suo credito: si
                                registra solo il debito e la differenza si restituisce.</li>
                                <li>«Versato da» si sceglie fra le persone del condominio: chi non ha un'unità si associa prima al condominio
                                dall'anagrafica.</li>
                                <li>Un bonifico che paga due posizioni si registra come due incassi.</li>
                            </ul>
                        </section>

                        <!-- Decisione 529: il pagamento di un erede si registra a nome suo e copre il suo debito ereditato. -->
                        <section data-testid="guida-debito-ereditato">
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Il debito ereditato</h3>
                            <p>
                                Dopo una successione con l'arretrato agli eredi, il debito del defunto è degli eredi, ognuno per la sua parte, finché un piano
                                non lo mette nelle loro rate. Quando paga un erede:
                            </p>
                            <ol class="mt-2 space-y-2">
                                <li class="flex gap-3">
                                    <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-md bg-emerald-100 text-xs font-bold text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300">1</span>
                                    <span class="pt-0.5">Scegli lui come pagante: il modulo mostra la riga <strong>«Debito ereditato da …»</strong> con quanto resta, anche se non ha altre rate.</span>
                                </li>
                                <li class="flex gap-3">
                                    <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-md bg-emerald-100 text-xs font-bold text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300">2</span>
                                    <span class="pt-0.5">Scrivi lì la parte del versamento che va al debito ereditato (con «Tutto» la propone il modulo).</span>
                                </li>
                                <li class="flex gap-3">
                                    <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-md bg-emerald-100 text-xs font-bold text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300">3</span>
                                    <span class="pt-0.5">Il resto va alle sue rate, come sempre.</span>
                                </li>
                            </ol>
                            <div class="mt-3 rounded-lg border border-slate-200 bg-slate-50 p-3 dark:border-slate-700 dark:bg-slate-800/50">
                                <p>Per esempio: Elena e Marco sono gli eredi di Ettore. Elena ha ereditato da Ettore € 150,00 della rata di aprile e versa € 150,00.</p>
                                <ul class="mt-1 list-disc space-y-1 pl-5">
                                    <li>Il versamento chiude la sua parte della rata di Ettore, con il suo nome.</li>
                                    <li>In «Saldi iniziali» una riga legata alla successione toglie i € 150,00 dal suo arretrato, così il prossimo piano non glieli
                                    chiede di nuovo.</li>
                                    <li>In «Rate scadute» e nella proposta degli interessi Elena non deve più niente, Marco deve ancora la sua parte.</li>
                                </ul>
                            </div>
                            <p class="mt-2">
                                Se registri un versamento sulla rata del defunto dopo la successione (un bonifico dal suo conto, o con «Versato da» un erede), il modulo
                                chiede che cosa copre: <strong>«Per il debito degli eredi»</strong> (di chi ha versato, o di tutti per quota) o
                                <strong>«Resta a …»</strong>, e in quel caso il prossimo piano chiederà agli eredi l'arretrato intero e al defunto resterà un credito.
                            </p>
                            <p class="mt-2">Nel totale del modulo e nel dettaglio dell'incasso il versamento si divide in:</p>
                            <ul class="mt-1 list-disc space-y-0.5 pl-5">
                                <li><strong>Sul debito ereditato</strong>;</li>
                                <li><strong>Sulle sue rate</strong>.</li>
                            </ul>
                            <p class="mt-2 text-xs text-slate-500">
                                Lo storno dell'incasso toglie anche la riga di «Saldi iniziali», o ne scrive una rovescia se un piano l'ha già presa; la riga non si
                                cambia a mano. Dopo che un piano ha messo l'arretrato nelle rate degli eredi, il debito si incassa da quelle rate: un
                                versamento sulla rata del defunto lo fa dire al modulo, che chiede se resta comunque al defunto.
                            </p>
                        </section>
                    </TabsContent>

                    <!-- ── DISTRIBUIRE ─────────────────────────────────────────── -->
                    <TabsContent value="distribuire" class="space-y-6 text-sm text-slate-700 dark:text-slate-300">
                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Automatico e manuale</h3>
                            <p>
                                In <strong>automatico</strong> i campi delle righe sono spenti e la cifra si spalma
                                nell'ordine che il programma propone: dalla scadenza più vecchia, emesse o no; a pari
                                scadenza prima il pregresso (la rata 0), poi le rate emesse. Ogni rata si riempie fino
                                al suo residuo prima di passare alla successiva.
                            </p>
                            <p class="mt-2">
                                In <strong>manuale</strong> scrivi riga per riga. Scrivendo più del residuo di una riga, la
                                casella si ferma al residuo. Appena tocchi una riga, «Importo versato» in alto viene
                                <strong>riscritto</strong> con la somma di tutte le righe.
                            </p>
                            <p class="mt-2 text-xs text-slate-500">
                                Conseguenza pratica: non puoi scrivere prima l'importo ricevuto e poi distribuirne
                                solo una parte. Un anticipo voluto si ottiene alzando l'importo in alto
                                <strong>dopo</strong> aver finito con le righe.
                            </p>
                        </section>

                        <section class="rounded-lg border border-slate-200 p-4 dark:border-slate-700">
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">«Paga scadute» e «Paga tutto»</h3>
                            <p>
                                Riempiono le righe e <strong>sovrascrivono «Importo versato»</strong> con la somma
                                ottenuta: non chiedono quanto hai ricevuto, dichiarano di aver ricevuto quella cifra.
                                Passano anche la pagina in manuale.
                            </p>
                            <p class="mt-2">
                                Se hai incassato meno, <strong>correggi le righe una per una</strong>: l'importo in
                                alto le segue da sé. Abbassarlo dall'alto non ridistribuisce niente, e l'incasso
                                viene rifiutato perché i conti non tornano.
                            </p>
                        </section>

                        <div class="flex items-start gap-3 rounded-lg bg-amber-50 p-4 dark:bg-amber-900/20">
                            <AlertTriangle class="mt-0.5 h-5 w-5 shrink-0 text-amber-600" />
                            <div class="space-y-2 text-xs text-amber-900 dark:text-amber-200">
                                <p>
                                    <strong>«Paga tutto» non paga tutto il dovuto:</strong> opera solo sulle righe
                                    visibili in quel momento, quindi risente del filtro gestione e di «Mostra
                                    scadute». Vale anche per «Debito totale» in cima all'elenco.
                                </p>
                                <p>
                                    Entrambi i pulsanti <strong>azzerano i crediti già applicati</strong>: se hai
                                    appena premuto «Usa credito», quel credito viene rilasciato.
                                </p>
                            </div>
                        </div>

                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Rate di più gestioni e rate con la stessa scadenza</h3>
                            <div class="mt-2 overflow-hidden rounded-xl border border-slate-200 dark:border-slate-800">
                                <div class="grid gap-1 border-b border-slate-100 p-3 sm:grid-cols-4 sm:gap-3 dark:border-slate-800">
                                    <p class="font-medium text-slate-900 dark:text-slate-100">Denaro in più</p>
                                    <p class="sm:col-span-3">Con rate di più gestioni il modulo chiede a quale va, e l'ordinaria è già scelta. Resta a credito della persona, per le rate di quella gestione.</p>
                                </div>
                                <div class="grid gap-1 p-3 sm:grid-cols-4 sm:gap-3">
                                    <p class="font-medium text-slate-900 dark:text-slate-100"><strong>«Dividi in proporzione»</strong></p>
                                    <p class="sm:col-span-3">Compare quando i soldi non bastano per tutte le rate della stessa scadenza: € 150,00 su € 120,00 e € 80,00 diventano € 90,00 e € 60,00. Le scadenze precedenti si pagano prima, per intero. «Torna alla proposta» annulla. Non c'è con il credito, con un accordo di rientro o in manuale.</p>
                                </div>
                            </div>
                        </section>

                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Quando il versamento non segue l'ordine delle scadenze</h3>
                            <p>
                                Prima di confermare il modulo chiede al programma se la distribuzione segue l'ordine. Se una
                                rata più vecchia resta aperta, anche di un'altra unità o di un'altra gestione, sopra
                                «Conferma incasso» compare quale, e la domanda «Chi ha scelto a che cosa va?»:
                            </p>
                            <div class="mt-2 overflow-hidden rounded-xl border border-slate-200 dark:border-slate-800">
                                <div class="grid gap-1 border-b border-slate-100 p-3 sm:grid-cols-5 sm:gap-3 dark:border-slate-800">
                                    <p class="font-medium text-slate-900 sm:col-span-2 dark:text-slate-100"><strong>«Indicata da chi ha versato»</strong> (la causale del bonifico, una telefonata)</p>
                                    <p class="sm:col-span-3">La nota va sulla ricevuta: scrivi le parole di chi ha versato.</p>
                                </div>
                                <div class="grid gap-1 p-3 sm:grid-cols-5 sm:gap-3">
                                    <p class="font-medium text-slate-900 sm:col-span-2 dark:text-slate-100"><strong>«Scelta da te»</strong></p>
                                    <p class="sm:col-span-3">La nota resta nella pagina dell'incasso e non va sulla ricevuta.</p>
                                </div>
                            </div>
                            <p class="mt-2">
                                La nota è facoltativa per tutte e due. Niente è già scelto, salvo quando arrivi da un pagamento
                                segnalato dal portale e il versamento va sulla rata segnalata.
                            </p>
                            <ul class="mt-2 list-disc space-y-1 pl-5 text-xs text-slate-500">
                                <li>Nel modulo il pulsante «Conferma incasso» si accende quando hai scelto.</li>
                                <li>Dividere i soldi in proporzione fra rate con la stessa scadenza non è un salto nell'ordine: la domanda non compare.</li>
                                <li>Per l'ordine delle scadenze il programma non rifiuta l'incasso: se la scelta non arriva (la verifica dell'ordine non è riuscita, o la
                                richiesta non viene da questo modulo) lo segna «fuori ordine, non dichiarata» nella pagina dell'incasso. Per l'ordine delle date, nella
                                sezione qui sotto, sì.</li>
                                <li>Una dichiarazione sbagliata si corregge stornando l'incasso (menu della riga, «Storna», «Registrazione
                                sbagliata») e registrandolo di nuovo.</li>
                            </ul>
                        </section>

                        <!-- 1.13.0-beta.6, Coda 1244 (decisione 1719): il bonifico segnalato dal portale, registrato da qui. -->
                        <section data-testid="guida-bonifico-segnalato">
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Un bonifico già segnalato dal portale</h3>
                            <p>
                                Se la persona scelta ha segnalato un bonifico dal portale e non è ancora registrato, il modulo lo dice sotto l'importo e
                                chiede se è questo versamento:
                            </p>
                            <ul class="mt-2 list-disc space-y-1 pl-5">
                                <li><strong>«Sì, è questo»</strong>: con l'incasso si chiude anche il compito della segnalazione, e nel portale la cifra da versare è aggiornata subito.</li>
                                <li><strong>«No, è un altro versamento»</strong>: il compito resta aperto e nel portale il bonifico resta in verifica.</li>
                            </ul>
                            <p class="mt-2">«Sì» è già scelto quando un solo bonifico segnalato può essere quel versamento:</p>
                            <ul class="mt-2 list-disc space-y-1 pl-5">
                                <li>ha la stessa cifra e una data che va bene per la segnalazione;</li>
                                <li>è del palazzo, o della gestione a parte, che stai registrando;</li>
                                <li>nessun incasso uguale è già nei conti.</li>
                            </ul>
                            <p class="mt-2">
                                In contanti, o con «Versato da» un'altra persona, niente è già scelto. Puoi registrare anche senza rispondere: il compito resta
                                aperto.
                            </p>
                        </section>

                        <!-- 1.13.0-beta.4, Coda 1092 (decisioni 1377, 1380): i versamenti nell'ordine delle loro date. -->
                        <section data-testid="guida-ordine-delle-date">
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Un versamento con una data prima di altri già registrati</h3>
                            <p>
                                I versamenti di una persona vanno sulle rate nell'ordine delle loro date. Se registri un versamento con una data prima di
                                altri della stessa persona già registrati, il modulo mostra le rate come erano quel giorno: sotto una rata può comparire
                                «oggi pagata dal versamento del …».
                            </p>
                            <p class="mt-2">
                                Se questo versamento pagherebbe ciò che oggi risulta pagato da un versamento registrato dopo, un riquadro chiede che cosa
                                fare. Niente è già scelto:
                            </p>
                            <div class="mt-2 overflow-hidden rounded-xl border border-slate-200 dark:border-slate-800">
                                <div class="grid gap-1 border-b border-slate-100 p-3 sm:grid-cols-5 sm:gap-3 dark:border-slate-800">
                                    <p class="font-medium text-slate-900 sm:col-span-2 dark:text-slate-100"><strong>«Rimetti in ordine»</strong></p>
                                    <div class="sm:col-span-3">
                                        <p>Annulla i versamenti dopo e li registra di nuovo nell'ordine delle date: stesse date, stesse cifre, ricevute
                                            nuove. Il pulsante diventa «Conferma e rimetti in ordine».</p>
                                        <p class="mt-1">Prima, una finestra dice:</p>
                                        <ul class="mt-1 list-disc space-y-0.5 pl-5">
                                            <li>che cosa si registra;</li>
                                            <li>che cosa si annulla e si registra di nuovo;</li>
                                            <li>che cosa resta dove è;</li>
                                            <li>per le rate pagate con un ritardo diverso, i giorni di ritardo prima e dopo.</li>
                                        </ul>
                                    </div>
                                </div>
                                <div class="grid gap-1 p-3 sm:grid-cols-5 sm:gap-3">
                                    <p class="font-medium text-slate-900 sm:col-span-2 dark:text-slate-100"><strong>«Indicata da chi ha versato»</strong> o <strong>«Scelta da te»</strong></p>
                                    <p class="sm:col-span-3">Questo versamento va sulle rate aperte oggi, e niente si sposta.</p>
                                </div>
                            </div>
                            <ul class="mt-2 list-disc space-y-1 pl-5 text-xs text-slate-500">
                                <li>Senza una scelta «Conferma incasso» resta spento. Anche il programma rifiuta il versamento se, con quella data, pagherebbe su
                                una rata più di quanto oggi le resta: «Indicata da chi ha versato» e «Scelta da te» riportano il modulo alle rate di oggi, dove
                                non succede.</li>
                                <li>Il totale di ogni versamento, la data e la cassa non cambiano: cambia quale rata è pagata. Se cambia anche la parte in più di
                                un versamento, che va a credito, o la sua gestione, la finestra lo scrive.</li>
                                <li>Restano dove sono, e la finestra dice perché:
                                    <ul class="mt-1 list-[circle] space-y-0.5 pl-5">
                                        <li>gli incassi con «Indicata da chi ha versato» o «Scelta da te», quelli dell'accordo di rientro, sul debito
                                        ereditato o fatti con il credito;</li>
                                        <li>quelli che usano anche un credito, di più persone, degli eredi o di una successione;</li>
                                        <li>quelli con una parte in più che è un credito di chi ha versato o è già scalata da una rata;</li>
                                        <li>quelli su una rata portata nel nuovo anno da una chiusura o con un piano rate da ricalcolare dopo un passaggio;</li>
                                        <li>quelli di un anno approvato o bloccato: se uno di loro ha già pagato la rata, il modulo lo dice nel messaggio,
                                        con la data del versamento, quanto ha pagato della rata e l'anno.</li>
                                    </ul>
                                </li>
                                <li>Gli interessi di mora già addebitati non cambiano da soli: se la cifra cambierebbe, la finestra dice quella con l'ordine
                                giusto, e per cambiarla annulli l'addebito e rifai la proposta in «Interessi di mora».</li>
                                <li>Due versamenti con la stessa data seguono l'ordine in cui sono stati registrati.</li>
                            </ul>
                        </section>

                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Con un accordo di rientro in corso</h3>
                            <p>
                                Sopra le rate un riquadro dice l'accordo, quanto è ancora nell'accordo e la prossima rata del
                                calendario; ogni riga dice la sua parte nell'accordo.
                            </p>
                            <div class="mt-2 overflow-hidden rounded-xl border border-slate-200 dark:border-slate-800">
                                <div class="grid gap-1 border-b border-slate-100 p-3 sm:grid-cols-4 sm:gap-3 dark:border-slate-800">
                                    <p class="font-medium text-slate-900 dark:text-slate-100">Senza una scelta</p>
                                    <p class="sm:col-span-3">Il versamento va alle rate fuori dall'accordo: la parte coperta esce dall'ordine proposto, e «Paga scadute» non la prende.</p>
                                </div>
                                <div class="grid gap-1 p-3 sm:grid-cols-4 sm:gap-3">
                                    <p class="font-medium text-slate-900 dark:text-slate-100">Con <strong>«Versamento dell'accordo»</strong></p>
                                    <p class="sm:col-span-3">Il versamento va prima alle rate che l'accordo copre, prima gli interessi e le spese, poi il capitale più vecchio, e quello
                                    che avanza alle altre rate nell'ordine di sempre; l'incasso lo dice anche sulla ricevuta.</p>
                                </div>
                            </div>
                            <p class="mt-2">È fuori dall'ordine, e il modulo chiede chi ha scelto, come sopra:</p>
                            <ul class="mt-1 list-disc space-y-1 pl-5">
                                <li>il denaro sulle rate dell'accordo senza la scelta;</li>
                                <li>quello sulle altre rate prima che l'accordo sia pagato con la scelta.</li>
                            </ul>
                            <p class="mt-2">La scelta c'è cercando la persona; dopo l'ultima rata del calendario le rate coperte tornano nell'ordine di sempre e la
                                scelta non c'è più.</p>
                        </section>

                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">«Resetta» non riporta all'inizio</h3>
                            <p>
                                Svuota l'importo e azzera tutte le righe, ma lascia la pagina in
                                <strong>manuale</strong>. Da lì digitare un importo non alloca più niente: tutta la
                                cifra diventa anticipo e «Conferma incasso» resta spento finché non spunti una rata. Per tornare a
                                distribuire riclicca <strong>«Automatico»</strong>.
                            </p>
                        </section>

                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">I due filtri dell'elenco</h3>
                            <p>
                                <strong>«Mostra scadute»</strong>, nonostante il nome, non evidenzia: <strong>nasconde
                                tutto il resto</strong>. Restano le rate con la scadenza passata, anche quelle non ancora
                                emesse (il badge «Scaduta» lo portano solo le emesse). Il giorno della scadenza non è
                                ancora scaduto. «Paga scadute» prende le stesse righe.
                            </p>
                            <p class="mt-2">
                                Il menu <strong>«Gestione»</strong> mostra solo le rate di quella gestione, e l'incasso va lì.
                                Lasciato su «Tutte», un versamento può pagare rate di più gestioni: il modulo chiede solo dove va la parte in più, se avanza.
                            </p>
                            <ul class="mt-2 list-disc space-y-1 pl-5">
                                <li>Ogni rata porta i soldi alla sua gestione: € 200,00 su € 120,00 di ordinaria e € 80,00 di tetto vanno € 120,00 e € 80,00.</li>
                                <li>Quanto va a ognuna lo dicono la striscia sotto «Anteprima registrazione», il registro, l'estratto conto e la ricevuta.</li>
                            </ul>
                            <p class="mt-2 text-xs text-slate-500">
                                Toccare uno dei due ricostruisce l'elenco da capo: le allocazioni fatte a mano si
                                perdono. In automatico la distribuzione si rifà da sola, in manuale no.
                            </p>
                        </section>

                        <!-- Tappa 7 della 1.13.0-beta.3, decisioni 1351 (2) e 1352 (2): il versamento per le rate dell'anno dopo. -->
                        <section data-testid="guida-versamento-anno-dopo">
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Il versamento per l'anno dopo</h3>
                            <p>
                                <strong>«In anticipo, per le rate del 2027»</strong> compare sotto «Gestione» quando la persona ha un'ordinaria. Acceso,
                                il versamento non va sulle rate del 2026: diventa un <strong>acconto</strong> di quella persona sull'ordinaria.
                            </p>
                            <ul class="mt-2 list-disc space-y-1 pl-5">
                                <li>Spento di partenza: senza il tuo clic il versamento va sulle rate, dalla più vecchia.</li>
                                <li>L'acconto ha il badge «Acconto 2027» e un segno suo: l'emissione di una rata del 2026 non lo propone, la prima rata del 2027 sì.</li>
                                <li>Non tocca le rate del 2026, il conguaglio e il riporto; nella stampa del riporto ha una riga sua.</li>
                                <li>Se la persona ha ancora rate del 2026 da pagare, la pagina lo dice con il numero e la cifra: decidi tu. Chi paga può dire quale debito salda (art. 1193 c.c.).</li>
                            </ul>
                            <p class="mt-2">
                                <strong>Il caso.</strong> Il 12/12/2026 Mario Rossi versa € 120,00 «per la rata di gennaio 2027» e ha ancora 9 rate del 2026
                                da pagare, € 1.238,99. Accendi «In anticipo»: € 120,00 restano da parte come acconto per il 2027. A gennaio l'emissione
                                della prima rata del 2027 propone di scalarli; le 9 rate del 2026 restano com'erano.
                            </p>
                        </section>

                        <!-- Coda 1078, decisioni 1354 e 1358: il versamento di chi non ha quote nella gestione. -->
                        <section data-testid="guida-acconto-senza-quote">
                            <!-- prova: resources/js/lib/gestionale/incassi/acconto.ts:105 «non ha quote» -->
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Il versamento di chi non ha quote nella gestione</h3>
                            <p>
                                Scegli la persona e la «Gestione»: se la persona non ha quote in quella gestione, sotto il campo compare in arancio
                                <em>Paola Galli non ha quote nella gestione Cortile.</em> Nessuna rata della gestione può ricevere il denaro.
                            </p>
                            <ul class="mt-2 list-disc space-y-1 pl-5">
                                <li>Il riquadro a destra dice «Senza quote» accanto ad «Acconto»: il versamento resta un acconto lì, e nessuna rata lo scalerà.</li>
                                <li>Se era per un'altra gestione, la scegli in «Gestione». Se no, registri l'acconto.</li>
                                <li>Dopo, lo sposti in una gestione dove la persona ha quote, o lo rimborsi: con «Sposta l'acconto…» e «Rimborsa l'acconto…» dal menu della riga dell'incasso, e con «Sposta…» e «Rimborsa…» dalla dashboard o dall'estratto conto.</li>
                                <li>Nell'elenco degli incassi la riga ha il segno «Senza quote» accanto ad «Acconto».</li>
                                <li>Chi ha quote nella gestione ma nessuna rata da pagare vede il riquadro di prima: il versamento resta un acconto, e la prima emissione propone di scalarlo.</li>
                            </ul>
                            <p class="mt-2">
                                <strong>Il caso.</strong> Paola Galli versa € 80,00 per il cortile, ma nel Cortile non ha millesimi. Il versamento resta un acconto
                                di € 80,00: lo rimborsi dalla banca, oppure lo sposti dove ha quote.
                            </p>
                        </section>
                    </TabsContent>

                    <!-- ── CREDITO ─────────────────────────────────────────────── -->
                    <TabsContent value="credito" class="space-y-6 text-sm text-slate-700 dark:text-slate-300">
                        <section>
                            <h3 class="mb-3 flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100">
                                <Wallet class="h-4 w-4 text-blue-600" /> Il credito non si usa da solo
                            </h3>
                            <p>
                                Nessun credito viene impiegato finché non premi <strong>«Usa credito»</strong> sulla
                                riga che lo porta, salvo:
                            </p>
                            <ul class="mt-1 list-disc space-y-1 pl-5">
                                <li>quando ha versato un'altra persona e scegli <strong>«Si usa adesso»</strong>, che lo include da sé;</li>
                                <li>quando arrivi da un link che indica già la rata — una segnalazione di pagamento, «Compensa» dall'estratto conto, il
                                riquadro «Crediti da compensare» — senza «Versato da»: lì il credito della stessa gestione della rata è già incluso.</li>
                            </ul>
                            <h4 class="mb-1 mt-4 font-semibold text-slate-900 dark:text-slate-100">Che cosa fa il pulsante</h4>
                            <ul class="list-disc space-y-1 pl-5">
                                <li>Il pulsante non applica l'importo da sé: marca la riga e lascia fare alla distribuzione automatica, impegnando il credito
                                <strong>per la parte che il contante lascia scoperta</strong>.</li>
                                <li>Un secondo clic lo rilascia.</li>
                            </ul>
                            <h4 class="mb-1 mt-4 font-semibold text-slate-900 dark:text-slate-100">Che cosa vede il condòmino</h4>
                            <p>Finché non lo usi, il portale lo dice al condòmino: quando non ha altro da versare ma una sua quota da pagare aspetta il credito che ha su un'altra quota della stessa rata, la rata emessa compare <strong>«In attesa della compensazione»</strong>, con la cifra da compensare e la frase che la compensazione la registra l'amministratore.</p>
                            <p class="mt-2 text-xs text-slate-500">
                                Premendolo mentre sei in manuale, la pagina <strong>torna in automatico</strong> e
                                rifà tutta la distribuzione: gli importi scritti a mano vengono ricalcolati.
                            </p>
                        </section>

                        <section class="rounded-lg border border-slate-200 p-4 dark:border-slate-700">
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Le righe «saldo misto»</h3>
                            <p>
                                Sono rate in cui un debito e un credito <strong>della stessa rata</strong> si
                                annullano: il netto è zero, ma dentro ci sono due quote distinte. Su queste righe non
                                esiste il campo importo — l'unica azione possibile è prelevarne il credito.
                            </p>
                            <p class="mt-2 text-xs text-slate-500">
                                Spendendo altrove quel credito, il debito che stava annullando
                                <strong>riemerge</strong>: la rata che oggi risulta a saldo tornerà a debito. È
                                corretto, ma conviene saperlo prima.
                            </p>
                        </section>

                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Da quale conto esce il credito</h3>
                            <p>
                                Un credito riportato da un esercizio precedente — la quota a credito della rata che dice la scelta
                                del piano per i «Crediti pregressi»: la rata 0, la prima, una rata a scelta, ogni rata con «Tutte le
                                rate in parti uguali», o le rate una dopo l'altra con «A esaurimento» — entra nel libro giornale con
                                l'emissione della sua rata.
                            </p>
                            <div class="mt-2 overflow-hidden rounded-xl border border-slate-200 dark:border-slate-800">
                                <div class="grid gap-1 border-b border-slate-100 p-3 sm:grid-cols-5 sm:gap-3 dark:border-slate-800">
                                    <p class="font-medium text-slate-900 sm:col-span-2 dark:text-slate-100">Finché la sua quota non è a giornale (la rata in bozza, o una quota rimasta fuori dall'emissione)</p>
                                    <p class="sm:col-span-3">«Usa credito» lo preleva da <strong>«Passate gestioni»</strong>, e il credito che avanza ci torna.</p>
                                </div>
                                <div class="grid gap-1 border-b border-slate-100 p-3 sm:grid-cols-5 sm:gap-3 dark:border-slate-800">
                                    <p class="font-medium text-slate-900 sm:col-span-2 dark:text-slate-100">Quando la quota è a giornale</p>
                                    <p class="sm:col-span-3">Lo preleva da <strong>«Crediti verso condomini»</strong>, dove l'emissione l'ha portato.</p>
                                </div>
                                <div class="grid gap-1 p-3 sm:grid-cols-5 sm:gap-3">
                                    <p class="font-medium text-slate-900 sm:col-span-2 dark:text-slate-100">Il credito di un versamento in eccesso</p>
                                    <p class="sm:col-span-3">Sta sempre fra i crediti verso condomini.</p>
                                </div>
                            </div>
                            <h4 class="mb-1 mt-4 font-semibold text-slate-900 dark:text-slate-100">Il credito delle entrate dell'anno</h4>
                            <ul class="list-disc space-y-1 pl-5">
                                <li>Anche le entrate dell'anno possono fare una quota a credito: una voce di tipo «entrata» (i
                                proventi dell'antenna, per esempio) ripartita su un'unità con poche o nessuna spesa.</li>
                                <li>Quel credito non viene da un esercizio precedente, e sta fra i crediti verso condomini anche con la rata in
                                bozza: l'emissione della rata lo chiude.</li>
                                <li>Una quota con tutte e due le parti si usa prima dal credito riportato, poi dalle entrate.</li>
                                <li>Il portale del condòmino mostra quel credito: se sulla stessa rata non ha altro da pagare dice che l'amministratore può usarlo o restituirlo, altrimenti che la compensazione la registra l'amministratore.</li>
                            </ul>
                            <p class="mt-2 text-xs text-slate-500">
                                Senza il conto «Fondo Passate Gestioni» (2301) la compensazione di un credito riportato con la
                                quota non ancora a giornale si rifiuta, come il suo rimborso. È un conto di sistema: dalle pagine
                                del programma non si ricrea, e va ripristinato da chi gestisce l'installazione.
                            </p>
                        </section>

                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Compensare fra gestioni diverse</h3>
                            <p>
                                Il credito di una gestione copre da sé solo le rate della sua gestione. Quando
                                potrebbe coprire anche rate di un'altra — l'ordinaria che paga il tetto — compare una
                                fascia ambra con due strade:
                            </p>
                            <ul class="mt-1 list-disc space-y-1 pl-5">
                                <li><strong>«Solo sulla sua gestione»</strong> (il credito che avanza resta al condòmino);</li>
                                <li><strong>«Anche sulle altre gestioni»</strong> (la nota dell'incasso dirà che l'hai scelto tu).</li>
                            </ul>
                            <p class="mt-2">
                                Niente è già scelto, e finché non scegli <strong>«Conferma incasso» resta spento</strong>:
                                dipende da come sono tenuti i conti e da cosa ha deliberato l'assemblea.
                            </p>
                        </section>

                        <div class="flex items-start gap-3 rounded-lg bg-slate-50 p-4 dark:bg-slate-800/50">
                            <Info class="mt-0.5 h-5 w-5 shrink-0 text-slate-400" />
                            <p class="text-xs text-slate-600 dark:text-slate-400">
                                Il badge <strong>«Credito attivo»</strong> segnala che su quella riga c'è un credito
                                che puoi usare con «Usa credito»: non dice che verrà usato.
                            </p>
                        </div>
                    </TabsContent>

                    <!-- ── CONFERMA ────────────────────────────────────────────── -->
                    <TabsContent value="conferma" class="space-y-6 text-sm text-slate-700 dark:text-slate-300">
                        <section data-testid="guida-pulsante-spento">
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Quando «Conferma incasso» è spento</h3>
                            <ul class="list-disc space-y-0.5 pl-5">
                                <li>nessuna rata spuntata, nemmeno a credito, e nessuna cifra sul debito ereditato: sotto il pulsante lo dice;</li>
                                <li>manca l'intestatario;</li>
                                <li>manca una scelta che tocca a te: sopra il pulsante dice quale.</li>
                            </ul>
                        </section>

                        <section data-testid="guida-rata-non-emessa" class="rounded-lg border border-amber-200 bg-amber-50 p-4 dark:border-amber-800 dark:bg-amber-950/30">
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Incassare una rata non ancora emessa</h3>
                            <p>Si può: sotto la rata la riga «Non ancora emessa» dice che cosa ne segue, e «Perché?» ne dà i motivi.</p>
                            <ul class="mt-1 list-disc space-y-0.5 pl-5">
                                <li>il piano non si ricalcola più: si emette com'è;</li>
                                <li>dopo una vendita o una successione la rata resta di chi l'ha pagata, e i giorni si pareggiano nel conguaglio;</li>
                                <li>finché non la emetti l'estratto conto mostra il versamento e dice «versato su una rata non ancora emessa»;</li>
                                <li>anche il credito preso da una rata non ancora emessa: il piano non si ricalcola più.</li>
                            </ul>
                        </section>

                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">«Totale allocato» non è il debito che stai chiudendo</h3>
                            <p>
                                È una somma <strong>algebrica</strong>: le righe a credito viaggiano negative e la
                                abbassano. Con €&nbsp;300,00 di debiti, €&nbsp;100,00 di contante e €&nbsp;200,00 di credito il
                                pannello scrive <strong>€&nbsp;100,00</strong>, pur estinguendo €&nbsp;300,00. In pratica
                                misura il contante allocato.
                            </p>
                        </section>

                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Cosa mostra l'anteprima</h3>
                            <p>
                                L'effetto <strong>sulle rate</strong>, riga per riga: saldata, parziale con quanto
                                resta, credito usato con quanto ne rimane. Non è un'anteprima in partita doppia — non
                                mostra i conti, il dare e l'avere, né la riga di cassa.
                            </p>
                            <p class="mt-2 text-xs text-slate-500">
                                «Resta da pagare» è calcolato sul residuo dell'<strong>intera riga</strong>: in
                                ricerca per immobile può indicare una cifra che al pagante non compete.
                            </p>
                        </section>

                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">L'anticipo</h3>
                            <p>
                                Il contante che avanza dopo aver coperto le righe viene registrato come
                                strapagamento sull'ultima quota toccata, così <strong>ricompare come credito</strong>
                                del condòmino, riutilizzabile al prossimo incasso.
                            </p>
                            <p class="mt-2">
                                Con <strong>«Versato da»</strong> la parte in più va invece su una rata di chi ha versato:
                                vedi «Chi ha versato per un altro», nella scheda «Chi paga».
                            </p>
                        </section>

                        <div class="flex items-start gap-3 rounded-lg bg-slate-50 p-4 dark:bg-slate-800/50">
                            <Info class="mt-0.5 h-5 w-5 shrink-0 text-slate-400" />
                            <div class="space-y-2 text-xs text-slate-600 dark:text-slate-400">
                                <p>
                                    Un incasso <strong>interamente compensato a credito</strong> è ammesso: l'importo
                                    versato resta €&nbsp;0,00 e in cassa non entra nulla. Nella lista degli incassi
                                    comparirà con importo €&nbsp;0,00, perché non ha una riga di cassa.
                                </p>
                                <p>
                                    Il badge <strong>«No emissione»</strong> avvisa che la rata non ha ancora la sua
                                    scrittura di emissione, ma non impedisce di incassarla: vedi «Incassare una rata non ancora emessa».
                                </p>
                                <p>
                                    Se il server rifiuta, il motivo compare nella fascia rossa sopra il pulsante e
                                    <strong>la compilazione resta in piedi</strong>: si corregge e si riprova, senza
                                    rifare la distribuzione.
                                </p>
                            </div>
                        </div>

                        <section data-testid="guida-riquadro-crediti">
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Nell'elenco degli incassi</h3>
                            <p>
                                Il riquadro <strong>«Crediti da riallineare»</strong>, quando non ha niente da scrivere né rate da emettere, si chiude con
                                <strong>«Chiudi»</strong>: solo per te, e torna da solo quando le voci cambiano. Chiuso, resta la riga con <strong>«Mostra»</strong>.
                            </p>
                            <p class="mt-2" data-testid="guida-riquadro-ordine-date">
                                Il riquadro <strong>«Versamenti fuori dall'ordine delle date»</strong> elenca le persone con versamenti registrati dopo altri con
                                una data più tarda, quando rimetterli in ordine sposta qualcosa. <strong>«Rimetti in ordine»</strong> apre la finestra, una persona
                                alla volta. Anche questo si chiude con <strong>«Chiudi»</strong>, e torna se i casi cambiano.
                            </p>
                        </section>

                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Dopo la conferma</h3>
                            <p>
                                Le scadenze del condòmino vengono aggiornate a saldata, parziale o da pagare, e le
                                attività di verifica collegate si chiudono da sole nella posta interna — compresa
                                quella generale della rata, quando risulta saldata da tutto il condominio.
                            </p>
                        </section>

                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Se poi l'incasso si storna</h3>
                            <p>Lo storno, dall'elenco degli incassi, chiede perché:</p>
                            <div class="mt-2 overflow-hidden rounded-xl border border-slate-200 dark:border-slate-800">
                                <div class="grid gap-1 border-b border-slate-100 p-3 sm:grid-cols-5 sm:gap-3 dark:border-slate-800">
                                    <p class="font-medium text-slate-900 sm:col-span-2 dark:text-slate-100">Una registrazione sbagliata (il versamento non c'è mai stato, o va registrato di nuovo in un altro modo)</p>
                                    <p class="sm:col-span-3">Vale dal giorno del versamento.</p>
                                </div>
                                <div class="grid gap-1 p-3 sm:grid-cols-5 sm:gap-3">
                                    <p class="font-medium text-slate-900 sm:col-span-2 dark:text-slate-100">Un versamento tornato indietro (assegno insoluto, addebito respinto, bonifico richiamato)</p>
                                    <p class="sm:col-span-3">Vale da oggi.</p>
                                </div>
                            </div>
                            <p class="mt-2">Se l'esercizio che contiene la data del versamento è approvato o bloccato, o non c'è, la registrazione sbagliata va nell'esercizio in corso, dal suo primo giorno; il versamento tornato vale da oggi.</p>
                            <p class="mt-2">Poi scrive lo specchio dell'incasso e della sua compensazione, sugli stessi conti, e le rate tornano da pagare.</p>
                            <p class="mt-2" data-testid="guida-storno-rifiutato"><!-- prova: app/Http/Controllers/Gestionale/Movimenti/StornoIncassoController.php «perLaPagina» -->Se lo storno non si può fare, la finestra
                                resta aperta e dice perché: per esempio, il condominio non ha un esercizio in corso dove registrarlo. L'incasso è com'era.</p>
                            <p class="mt-2" data-testid="guida-storno-rimetti-in-ordine">Se è il versamento di una persona sola e, tolto, i suoi versamenti dopo
                                cambierebbero rata, la finestra ha la casella <strong>«Rimetti in ordine anche i versamenti dopo»</strong>, già spuntata: i versamenti
                                dopo si registrano di nuovo nell'ordine delle date, con ricevute nuove.</p>
                            <!-- 1.13.0-beta.2: lo stornato con il predicato dello storno, nell'elenco e nel giornale. -->
                            <p class="mt-2" data-testid="guida-stornato-nell-elenco"><!-- prova: app/Services/Gestionale/IncassoRateService.php:65 «stornataSql» -->Nell'elenco l'incasso stornato dice «Stornato» e non offre più «Storna», anche quando è di un esercizio approvato o bloccato e lì resta com'era; il filtro «Stornata», la card degli stornati e il giornale lo contano, e «Fuori ordine, non dichiarata» non lo mostra.</p>
                            <p class="mt-2">Se il credito usato era riportato da una rata ancora in bozza e nel frattempo quella rata è stata emessa, una
                                seconda scrittura, legata all'emissione, porta il credito restituito fra i crediti verso condomini, come l'avrebbe
                                portato l'emissione.</p>
                            <p class="mt-2">
                                Se la parte in più dell'incasso è già stata usata in una compensazione o rimborsata, lo storno
                                non annulla quell'uso: la rata torna da pagare anche per quella parte. La conferma dello storno
                                lo dice prima, con la rata, l'importo e dove è stato usato.
                            </p>
                        </section>
                    </TabsContent>
                </Tabs>
            </div>
        </SheetContent>
    </Sheet>
</template>
