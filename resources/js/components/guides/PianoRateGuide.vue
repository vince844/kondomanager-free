<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La guida in-app della creazione di un piano rate.
 *
 * Questa pagina è quella con più combinazioni di tutto il gestionale: due tipi di piano, tre
 * metodi di distribuzione dei saldi, due modi di scegliere il budget, e un calendario con
 * quattro leve. Le tre card in cima dicono *dove* sono le cose; qui si spiega **quale
 * scegliere e perché**, che è la domanda vera.
 *
 * La regola che governa il testo: non ripetere le etichette dei campi — chi legge le ha già
 * davanti — ma dire il criterio di scelta e le conseguenze che si vedono dopo, quando
 * cambiarle costa.
 */
import { Sheet, SheetContent, SheetHeader, SheetTitle, SheetDescription } from '@/components/ui/sheet';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Accordion, AccordionContent, AccordionItem, AccordionTrigger } from '@/components/ui/accordion';
import { AlertTriangle, CalendarDays, Info, Layers, Users, Wallet } from 'lucide-vue-next';
import { ref, watch } from 'vue';

/** `scheda`: la scheda da aprire («a-chi-va» dal «Come scelgo?» del carrello); senza, «Tipo». */
const props = defineProps<{ open: boolean; scheda?: string }>();
defineEmits(['update:open']);

const schedaAperta = ref(props.scheda ?? 'tipo');
watch(() => [props.open, props.scheda] as const, ([aperta, scheda]) => {
    if (aperta) schedaAperta.value = scheda ?? 'tipo';
});
</script>

<template>
    <Sheet :open="open" @update:open="$emit('update:open', $event)">
        <SheetContent class="w-full overflow-y-auto p-0 sm:w-[600px] sm:max-w-2xl">
            <div class="px-6 py-8">
                <SheetHeader class="mb-8">
                    <div class="mb-2 flex items-center gap-3">
                        <div class="rounded-lg bg-emerald-100 p-2 text-emerald-700 dark:bg-emerald-900 dark:text-emerald-300">
                            <CalendarDays class="h-6 w-6" />
                        </div>
                        <SheetTitle class="text-2xl font-extrabold tracking-tight">Guida: creare un piano rate</SheetTitle>
                    </div>
                    <SheetDescription class="text-base text-slate-600 dark:text-slate-400">
                        Quale tipo scegliere, cosa fare dei debiti dell'anno scorso, e quando cadono
                        davvero le rate.
                    </SheetDescription>
                </SheetHeader>

                <Tabs v-model="schedaAperta" class="w-full">
                    <TabsList class="mb-6 grid w-full grid-cols-5">
                        <TabsTrigger value="tipo">Tipo</TabsTrigger>
                        <TabsTrigger value="saldi">Saldi</TabsTrigger>
                        <TabsTrigger value="budget">Budget</TabsTrigger>
                        <TabsTrigger value="scadenze">Scadenze</TabsTrigger>
                        <TabsTrigger value="a-chi-va">A chi va</TabsTrigger>
                    </TabsList>

                    <!-- ── TIPO ────────────────────────────────────────────────── -->
                    <TabsContent value="tipo" class="space-y-6 text-sm text-slate-700 dark:text-slate-300">
                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Il criterio non è l'importanza della spesa</h3>
                            <p>
                                È l'errore più comune: si sceglie «Spese fuori preventivo» perché la spesa è grossa, o
                                perché la gestione è straordinaria. Il criterio vero è un altro — <strong>come è
                                registrata la fattura</strong>.
                            </p>
                        </section>

                        <!-- Decisione 1081, riga P01 (1.13.0-beta.2): dove nasce un piano. -->
                        <section data-testid="guida-nuovo-piano-in-corso">
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Un piano nasce nell'esercizio in corso</h3>
                            <ul class="list-disc space-y-1 pl-5">
                                <li><!-- prova: resources/js/lib/gestionale/pianiRate/nuovoPiano.ts:15 «I piani rate si creano nell'anno in corso» -->Nell'elenco dei piani di un esercizio terminato, approvato o bloccato «Nuovo piano rate» è spento, e la riga sotto dice perché.</li>
                                <li>I piani di quell'esercizio restano: si incassano e si emettono.</li>
                            </ul>
                        </section>

                        <!-- Decisione 510: le due schede dicono che cosa mettono a rate, non la natura della gestione (decisione 11). -->
                        <section class="rounded-lg border border-slate-200 p-4 dark:border-slate-700">
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">«Dalle voci del preventivo»</h3>
                            <p>
                                Mette a rate le <strong>voci del piano dei conti</strong> della gestione: le spese
                                approvate a bilancio, compresi i loro sforamenti, e le voci di una gestione
                                straordinaria. Il rifacimento della facciata deliberato in assemblea, con la sua
                                gestione e la sua voce, si mette a rate da qui, per quanto costi.
                            </p>
                            <p class="mt-2 text-xs text-slate-500">
                                Se per questa gestione hai già emesso il preventivo iniziale, accanto al nome della
                                scheda compare <strong>«Rata integrativa»</strong>: stai aggiungendo, non rifacendo.
                            </p>
                        </section>

                        <section class="rounded-lg border border-slate-200 p-4 dark:border-slate-700">
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">«Spese fuori preventivo» (art. 1135 c.c.)</h3>
                            <p>
                                Mette a rate le <strong>fatture che a bilancio non ci sono</strong>: quelle con una
                                riga «Fuori preventivo» (l'imprevisto, il guasto), addebitata a una sola unità (il
                                lavoro ad personam) o su una voce che nel preventivo vale € 0 (se il fondo di riserva non la copre già).
                            </p>
                            <ol class="mt-3 space-y-2">
                                <li class="flex gap-3">
                                    <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-md bg-emerald-100 text-xs font-bold text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300">1</span>
                                    <span class="pt-0.5">Non scegli le voci — scegli le <strong>fatture</strong>, una per una.</span>
                                </li>
                                <li class="flex gap-3">
                                    <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-md bg-emerald-100 text-xs font-bold text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300">2</span>
                                    <span class="pt-0.5">Dichiari con quale <strong>autorizzazione</strong> le stai finanziando, citando gli estremi del verbale.</span>
                                </li>
                            </ol>
                            <p class="mt-3">Il carrello mostra le fatture della gestione scelta; se è vuoto, dice che cosa non vede e dove andare.</p>
                            <p class="mt-2">
                                Con una voce a € 0, finché la fattura è nel piano la voce non cambia importo e la fattura non prende né perde righe di un'unità: per correggere l'una o l'altra, togli prima la fattura dal piano (si elimina il piano).
                                «Sposta spesa» non le dà budget, né al capitolo sopra di lei: la chiederebbe due volte.
                            </p>
                        </section>

                        <!-- Coda 743 (decisione 655): il debito ereditato da ripianare, a schema. -->
                        <section class="rounded-lg border border-slate-200 p-4 dark:border-slate-700" data-testid="guida-ripianamento">
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Il debito ereditato da ripianare</h3>
                            <ul class="list-disc space-y-1 pl-5">
                                <li>Si apre da «Prepara il piano di ripianamento», nel compito «Deficit da recuperare» o nel seguito della delibera.</li>
                                <li>Il riquadro dice il fornitore, lo scoperto di oggi e il massimo. Lo scoperto è il debito meno i pregressi chiesti ai condòmini, anche quelli scritti dopo; con più debiti ereditati è uno per tutti, e quanto su ogni debito lo decide l'assemblea.</li>
                                <li>Il programma non vede il denaro ereditato in banca: se c'è, lo scoperto vero è minore.</li>
                                <li>Scrivi quanto mettere a rate (quello che l'assemblea ha deciso) e scegli la tabella del riparto.</li>
                                <li>Con il piano la cifra diventa una spesa dell'esercizio sulla voce del ripianamento, a carico dei proprietari.</li>
                                <li>Si prepara nell'esercizio della pregressa: nel suo rendiconto è «da pagare» finché non paghi il fornitore. In un altro esercizio la pagina si ferma e dice dove.</li>
                                <li>Si scrive solo quando salvi il piano. Il compito del deficit si chiude quando non resta niente; con una parte, resta aperto con il resto.</li>
                                <li>Un pregresso scritto dopo il piano può renderlo più grande dello scoperto: la pagina «Saldi iniziali» lo dice con i numeri, e il compito torna aperto. Il piano non cambia da solo: decidi tu.</li>
                                <li>Con più debiti, se lo scoperto che resta lo ricorda il compito di un altro debito, il programma dice quale: prepara il piano da lì.</li>
                                <li>Se elimini il piano, si toglie con uno storno, e il compito torna da fare (se l'hai chiuso tu, resta chiuso).</li>
                            </ul>
                        </section>

                        <!-- Coda 688: i lavori urgenti su una gestione straordinaria, a schema. -->
                        <section class="rounded-lg border border-slate-200 p-4 dark:border-slate-700" data-testid="guida-lavori-urgenti">
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Lavori urgenti su una gestione straordinaria</h3>
                            <ul class="list-disc space-y-1 pl-5">
                                <li>Nel riquadro «La delibera, o l'urgenza» scegli «Urgenza (art. 1135 c.c.)»: la scelta è una sola, uguale sulle due schede.</li>
                                <li>Il motivo dell'urgenza è obbligatorio.</li>
                                <li>Su tutte e due le schede scrivi «Lavori ordinati il …», di serie oggi: chi era titolare quel giorno paga tutto, anche se poi vende.</li>
                                <li>Sulle fatture, la fattura senza periodo prende il giorno del piano; quella con il suo periodo tiene il suo.</li>
                                <li>Il giorno decide chi paga, non quanto: nessuna divisione a giorni.</li>
                                <li>Le rate si chiedono subito: il piano nasce approvato.</li>
                                <li>Lo riferisci alla prima assemblea: il punto ti viene proposto quando la prepari.</li>
                                <li>La fattura che registri dopo sulla voce propone lo stesso giorno; senza periodo, il conguaglio dell'opera usa il giorno del piano.</li>
                            </ul>
                        </section>

                        <div class="flex items-start gap-3 rounded-lg bg-amber-50 p-4 dark:bg-amber-900/20">
                            <AlertTriangle class="mt-0.5 h-5 w-5 shrink-0 text-amber-600" />
                            <p class="text-xs text-amber-900 dark:text-amber-200">
                                Una spesa imprevista <em>registrata su una voce del piano dei conti</em>, anche di una
                                gestione straordinaria, si mette a rate con «Dalle voci del preventivo»: è uno
                                sforamento, o la spesa della voce. La scheda segue la registrazione contabile, non la
                                sorpresa.
                            </p>
                        </div>
                    </TabsContent>

                    <!-- ── SALDI ───────────────────────────────────────────────── -->
                    <TabsContent value="saldi" class="space-y-6 text-sm text-slate-700 dark:text-slate-300">
                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Cosa sono i saldi pregressi</h3>
                            <p>
                                Debiti e crediti che i condòmini si portano dall'anno precedente. Compaiono qui solo
                                se sono <strong>liberi</strong>: quelli già assorbiti da un altro piano non si possono
                                chiedere due volte.
                            </p>
                        </section>

                        <!-- Decisione 1106 (1.13.0-beta.2): i saldi liberi di un altro esercizio. -->
                        <section data-testid="guida-includili">
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">I saldi di un altro esercizio</h3>
                            <ul class="list-disc space-y-1 pl-5">
                                <li><!-- prova: resources/js/pages/gestionale/pianiRate/PianiRateNew.vue:1588 «altro.frase» -->Scelta la gestione, i saldi liberi di un altro esercizio compaiono a parte, già spuntati: «€ 100,00 a debito e € 100,00 a credito di saldi dell'«Esercizio 2026», terminato: includili nel piano».</li>
                                <li>Spuntati, entrano nel piano con il loro esercizio: la quota dice da quale esercizio vengono.</li>
                                <li>Senza spunta restano liberi per un altro piano, e la card dei saldi non li conta.</li>
                            </ul>
                        </section>

                        <!-- PR 86 (Coda 782): due menu, uno per i debiti e uno per i crediti degli anni prima (PianiRateNew.vue, `sceltePregresso`). -->
                        <section>
                            <h3 class="mb-3 flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100">
                                <Wallet class="h-4 w-4 text-emerald-600" /> Debiti pregressi e crediti pregressi
                            </h3>
                            <div class="space-y-3" data-testid="guida-tre-modi">
                                <p>Due menu: «Debiti pregressi» e «Crediti pregressi». Le scelte sono le stesse; i crediti hanno in più «A esaurimento».</p>
                                <p>
                                    <strong class="text-emerald-700 dark:text-emerald-400">Rata 0 separata (consigliata)</strong> —
                                    il saldo resta una rata a sé, distinta dalle rate dell'anno, e si vede a colpo d'occhio cosa viene da prima.
                                </p>
                                <ul class="list-disc space-y-1 pl-5">
                                    <li>È la scelta migliore quando c'è stato un <strong>subentro</strong>.</li>
                                    <li>Le quote già emesse a chi è uscito si regolano con il conguaglio del passaggio (una coppia di saldi a somma zero, che
                                    la rata 0 assorbe).</li>
                                    <li>Le rate nuove il riparto le divide per giorni da sé.</li>
                                </ul>
                                <p>Le altre scelte mettono il saldo nelle rate dell'anno:</p>
                                <ul class="list-disc space-y-1 pl-5">
                                    <li><strong>Prima rata</strong>: il debito si aggiunge alla rata 1; il credito la riduce, anche sotto zero.</li>
                                    <li><strong>Una rata a scelta</strong>: come «Prima rata», nella rata che indichi; il menu dice ogni rata con la sua data, «Rata 3 · 15/04/2027».</li>
                                    <li><strong>Tutte le rate in parti uguali</strong>: il saldo si divide fra le rate.</li>
                                    <li><strong>A esaurimento</strong>, solo per i crediti: il credito scala le rate della stessa unità dalla prima, finché basta; quello che avanza resta sull'ultima rata, in negativo.</li>
                                </ul>
                                <p data-testid="guida-due-regole-esempio">Il caso, con tre rate da €&nbsp;300,00: €&nbsp;150,00 di debito in «Prima rata» danno €&nbsp;450,00 · €&nbsp;300,00 · €&nbsp;300,00. Un credito di €&nbsp;400,00 «A esaurimento» dà €&nbsp;0,00 · €&nbsp;200,00 · €&nbsp;300,00; in «Prima rata» −€&nbsp;100,00 · €&nbsp;300,00 · €&nbsp;300,00.</p>
                                <ul class="list-disc space-y-1 pl-5">
                                    <li>Un debito di prima resta riconoscibile: un versamento parziale lo paga per primo, e gli elenchi gli danno l'età della sua origine.</li>
                                    <li>Un credito di prima riduce la rata e non si vede più a parte.</li>
                                    <li>Per tenere il saldo in una rata sua: «Rata 0 separata». Il riquadro sotto il menu lo dice, con le cifre della gestione e il pulsante «Usa la rata separata».</li>
                                    <li>Dopo la creazione la scheda del piano dice le due scelte sotto il titolo, in «Distribuzione dei saldi pregressi», e così il registro delle modifiche.</li>
                                </ul>
                                <p>Il piano dei soli saldi, da «Rendi incassabili questi saldi», ha un menu solo, «Metodo di distribuzione», con i nomi di prima: «Crea rata separata (Rata 0)», «Somma alla prima rata» e «Spalma su tutte le rate».</p>
                            </div>
                        </section>

                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Nominali e solidali</h3>
                            <p>
                                I saldi <strong>nominali</strong> seguono la persona. Quelli <strong>solidali</strong>
                                (art. 63 disp. att. c.c.) sono dell'<strong>unità immobiliare</strong>, e il gestionale
                                li tiene separati invece di sommarli.
                            </p>
                            <ul class="mt-2 list-disc space-y-1 pl-5">
                                <li>Vanno a <strong>chi ne era titolare il primo giorno del loro esercizio</strong>, anche se dopo l'appartamento ha cambiato proprietario.</li>
                                <li>Se il passaggio è proprio di quel giorno, a chi era titolare il giorno prima.</li>
                                <li>Con una successione: con l'arretrato agli eredi vanno agli eredi, per le loro quote; con l'arretrato a nome del defunto restano al defunto.</li>
                                <li>Al defunto solo se è morto dall'inizio dell'esercizio prima di quello del saldo: con una morte di prima, o con una successione registrata senza la scelta sull'arretrato, vanno agli eredi.</li>
                                <li>Dove un passaggio li tocca, «Configura riparto saldi» lo dice e ti lascia scegliere: la regola, chi era titolare prima o dopo il passaggio, o un riparto a mano.</li>
                                <li>La scelta resta scritta nel piano, e un ricalcolo la rifà finché il passaggio resta com'era. Se il passaggio è stato annullato o cambiato, il ricalcolo, anche togliendo una voce, torna alla regola, e se il pregresso va a un'altra persona l'esito lo dice.</li>
                                <li>Se le quote dell'unità non fanno 100, un riquadro ambra dice a chi va il pregresso: correggi le quote o scegli «Divido a mano».</li>
                            </ul>
                        </section>
                    </TabsContent>

                    <!-- ── BUDGET ──────────────────────────────────────────────── -->
                    <TabsContent value="budget" class="space-y-6 text-sm text-slate-700 dark:text-slate-300">
                        <section>
                            <h3 class="mb-3 flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100">
                                <Layers class="h-4 w-4 text-blue-600" /> Tutto, o solo una parte
                            </h3>
                            <ul class="list-disc space-y-1 pl-5" data-testid="guida-piano-vuoto">
                                <li><strong>Lasciando vuoto</strong> il campo delle voci, il piano prende le voci del bilancio di questa gestione che nessun altro piano rate di questo esercizio chiede già.</li>
                                <li>Per il riscaldamento a cavallo di due anni e per i lavori straordinari che continuano contano anche i piani degli altri esercizi: il preventivo è uno solo.</li>
                                <li>Sotto un capitolo prende le sottovoci libere: quelle già in un altro piano restano lì.</li>
                                <li>Una voce che un altro piano chiede solo in parte non la prende: la pagina del piano la mostra fra le voci scoperte, con la cifra che resta.</li>
                            </ul>
                            <p class="mt-2">
                                <strong>Scegliendo delle voci</strong>, ne finanzi solo alcune — per esempio il solo
                                riscaldamento — e per ciascuna puoi chiedere un <strong>importo parziale</strong>
                                invece dell'intero.
                            </p>
                            <ul class="mt-2 list-disc space-y-1 pl-5">
                                <li>L'importo si scrive senza il segno, anche per una voce di entrata, come un affitto o un canone: ha l'etichetta <strong>«Entrata»</strong> e si sottrae alle spese, e con delle entrate il totale delle voci scelte si chiama <strong>«Da ripartire»</strong>, con le spese e le entrate fra parentesi.</li>
                                <li>Le versioni precedenti permettevano una voce di spesa con un importo negativo, che il calcolo delle quote addebita in positivo: se il piano ne prenderebbe una, con le voci scelte o con tutto il preventivo, non si crea, e il messaggio dice quale voce correggere nel piano dei conti.</li>
                            </ul>
                        </section>

                        <!-- Il tetto sulle voci (`TettoSulleVoci::primoSforo`, letto da `PianoRateController::store`, `updateEsercizio` e `SyncOrphanChaptersAction`), a schema. -->
                        <section class="rounded-lg border border-slate-200 p-4 dark:border-slate-700" data-testid="guida-tetto-voce">
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Una voce già chiesta da un altro piano</h3>
                            <ul class="list-disc space-y-1 pl-5">
                                <li>Una voce che i piani dell'esercizio chiedono già per intero non si chiede di nuovo: i condòmini la pagherebbero due volte.</li>
                                <li>Per il riscaldamento a cavallo di due anni e per i lavori straordinari che continuano contano anche i piani degli altri esercizi: il messaggio dice di quale esercizio è il piano che la chiede.</li>
                                <li>Ogni voce ha un tetto: il maggiore fra il preventivo e lo speso, meno quello che ne chiedono gli altri piani.</li>
                                <li>Con l'importo vuoto, o con la selezione rapida, il piano prende quello che resta.</li>
                                <li>Una cifra oltre quello che resta ferma la creazione: il messaggio dice quanto resta e quali piani chiedono già la voce.</li>
                                <li>Vale anche per le sottovoci di un capitolo: il capitolo passa a ognuna la sua parte, e ognuna ha il suo tetto. Un capitolo con un importo suo ha il tetto anche sulla sua parte.</li>
                                <li>Un capitolo vale la sua parte più le sue sottovoci, ed è il suo tetto quando lo chiedi con una cifra: con € 300,00 suoi, l'Ascensore € 600,00 e la Caldaia € 400,00 vale € 1.300,00.</li>
                                <li>Vale anche se nessun altro piano lo chiede: un piano che ne chiede € 5.000,00 si ferma, salvo fatture registrate per di più. Una sottovoce chiesta dopo ha anche il tetto del capitolo intero.</li>
                                <li>I piani di prima che chiedono un capitolo più di quanto vale: la loro pagina lo dice, con i piani e le cifre. Il programma non cambia niente, correggi tu il piano che serve.</li>
                                <li>Il tetto vale quando il piano nasce, quando «Ricalcola» gli aggiunge delle voci e quando «Cambia» lo porta in un altro esercizio: se non regge, il piano resta com'era e il messaggio dice perché.</li>
                                <li>«Sposta spesa» è l'eccezione voluta: sposta quanto il piano finanzia fra le sue voci, non il preventivo, e la parte ceduta si chiede dopo.</li>
                                <li>Se la spesa è più alta del preventivo, registra prima la fattura: lo speso alza il tetto, e un piano integrativo chiede la differenza.</li>
                            </ul>
                        </section>

                        <div class="flex items-start gap-3 rounded-lg bg-slate-50 p-4 dark:bg-slate-800/50">
                            <Info class="mt-0.5 h-5 w-5 shrink-0 text-slate-400" />
                            <p class="text-xs text-slate-600 dark:text-slate-400">
                                Una voce già finanziata da un altro piano attivo non è riselezionabile finché non ha un residuo, e vale per
                                tutto il suo ramo: prendendo un capitolo prendi anche i suoi sottoconti. Serve a non
                                chiedere due volte gli stessi soldi.
                            </p>
                        </div>
                    </TabsContent>

                    <!-- ── SCADENZE ────────────────────────────────────────────── -->
                    <TabsContent value="scadenze" class="space-y-6 text-sm text-slate-700 dark:text-slate-300">
                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Da dove parte il calendario</h3>
                            <p>
                                Lasciando vuota <strong>Prima scadenza</strong>, il piano parte dall'inizio della
                                gestione, o dell'esercizio se viene dopo: il piano del 2027 di una gestione cominciata
                                nel 2026 parte dal 01/01/2027. Un piano senza data propria <strong>continua a seguire
                                la gestione e l'esercizio</strong> anche se un domani la loro data cambia.
                            </p>
                            <p class="mt-2">
                                Indicando una data, la prima rata cade <strong>esattamente lì, con il suo giorno</strong>:
                                il 30 settembre resta il 30. Dalla seconda in poi comanda il <strong>giorno del
                                mese</strong>.
                            </p>
                        </section>

                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Genera subito, o dopo</h3>
                            <p>
                                Con <strong>«Genera calcolo scadenze subito»</strong> le rate nascono insieme al
                                piano. Togliendo la spunta il piano resta senza rate, e le generi quando il preventivo
                                è definitivo.
                            </p>
                        </section>

                        <!-- La distribuzione del preventivo fra le rate (PianiRateNew.vue, `regole_rate`; PianoRateController::store), a schema. -->
                        <section data-testid="guida-distribuzione-rate">
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Distribuzione delle rate</h3>
                            <p>Come si divide il preventivo fra le scadenze. Prima di salvare, la tabella mostra ogni rata con la data e la sua parte del preventivo, l'«Importo indicativo».</p>
                            <ul class="ml-4 mt-2 list-disc space-y-1">
                                <li><strong>Rate uguali</strong>: ogni rata ha la stessa parte. Le percentuali sono indicative: se ne cambi una, si passa a «Percentuali».</li>
                                <li><strong>Percentuali</strong>: una percentuale per rata, con al massimo due decimali. Il totale fa 100,00 %.</li>
                                <li><strong>Importi in euro</strong>: un importo per rata. La somma fa il preventivo da distribuire.</li>
                            </ul>
                            <p class="mt-2">Ogni rata ha un valore sopra zero. I saldi pregressi non seguono questa scelta: seguono «Debiti pregressi» e «Crediti pregressi». Con «A esaurimento» il credito scala ogni rata fino al suo importo.</p>
                            <p class="mt-2">Al ricalcolo il piano tiene le percentuali, o le proporzioni degli importi se il preventivo cambia. Se le scadenze non sono più quante le rate, il ricalcolo si ferma e lo dice. Con «Percentuali» o «Importi in euro» la pagina del piano mostra i valori scelti.</p>
                        </section>

                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Quando un'unità cambia titolare nell'anno</h3>
                            <p>Il riparto legge le date di ogni titolare.</p>
                            <div class="mt-2 overflow-hidden rounded-xl border border-slate-200 dark:border-slate-800">
                                <div class="grid gap-1 border-b border-slate-100 p-3 sm:grid-cols-4 sm:gap-3 dark:border-slate-800">
                                    <p class="font-medium text-slate-900 dark:text-slate-100">Sull'<strong>ordinario</strong></p>
                                    <p class="sm:col-span-3">La quota di un'unità che cambia mano si divide <strong>per giorni</strong> fra chi esce e chi entra, sul periodo
                                    della gestione o — se una voce ha una competenza propria, come il riscaldamento sulla sua stagione — sui giorni di quella voce.</p>
                                </div>
                                <div class="grid gap-1 border-b border-slate-100 p-3 sm:grid-cols-4 sm:gap-3 dark:border-slate-800">
                                    <p class="font-medium text-slate-900 dark:text-slate-100">Sullo <strong>straordinario</strong></p>
                                    <p class="sm:col-span-3">Conta un giorno solo: quello della delibera dell'assemblea, che per questo il piano chiede alla creazione; chi
                                    era titolare quel giorno risponde dell'intera spesa, anche se poi vende.</p>
                                </div>
                                <div class="grid gap-1 p-3 sm:grid-cols-4 sm:gap-3">
                                    <p class="font-medium text-slate-900 dark:text-slate-100">Fatture fuori preventivo</p>
                                    <p class="sm:col-span-3">Nel piano che finanzia le fatture fuori preventivo conta la <strong>competenza dichiarata sulla
                                    fattura</strong>, anche su una gestione ordinaria: una fattura pregressa del 2025 resta a chi era titolare nel 2025, anche se
                                    l'unità è stata venduta quest'anno.</p>
                                </div>
                            </div>

                            <h4 class="mb-1 mt-4 font-semibold text-slate-900 dark:text-slate-100">Quando il programma si ferma</h4>
                            <ul class="list-disc space-y-1 pl-5">
                                <li>Se generando il piano il programma vede che la competenza cambia i destinatari rispetto ai titolari di oggi, si ferma
                                e lo mostra: chi entra, chi esce, per quanti giorni.</li>
                                <li>Si ferma anche quando una fattura pregressa non ha il periodo in cui il costo è maturato: dice su quali giorni la
                                ripartirà e come rimediare.</li>
                                <li>Si va avanti con una nota — è una presa d'atto, non un'approvazione al buio.</li>
                            </ul>

                            <h4 class="mb-1 mt-4 font-semibold text-slate-900 dark:text-slate-100">Il defunto</h4>
                            <p>
                                Lo stesso cancello nomina il <strong>defunto</strong>: se dopo una successione con l'arretrato
                                agli eredi il piano calcola ancora le quote del defunto per i giorni fino al decesso, dice la
                                cifra, la parte di ogni erede per quota e la strada — i saldi legati alla successione, in «Saldi iniziali».
                            </p>
                            <p class="mt-2">Lo ripete a ogni ricalcolo:</p>
                            <ul class="mt-1 list-disc space-y-1 pl-5">
                                <li>Se il piano applica i saldi, e quelli legati alla successione o di prima sono la parte di ognuno, dice che
                                ci sono già; con saldi non legati di altra cifra dice che il programma non sa se la comprendono.</li>
                                <li>Se il piano non applica i saldi non legge quelli non legati, e la strada passa da un piano creato di nuovo, che li
                                assorbe; quelli legati alla successione li legge anche lì, e non li chiede di nuovo a chi li ha.</li>
                                <li>Se un altro piano della stessa gestione, non ancora emesso, li ha già assorbiti, non li chiede di nuovo: dice in quale
                                piano sono e le due strade, eliminare quel piano o registrare quelli di questo dopo aver emesso quell'altro.</li>
                            </ul>
                            <Accordion type="multiple" :unmount-on-hide="false" class="mt-3 rounded-lg border border-slate-200 px-3 dark:border-slate-700">
                                <AccordionItem value="due-defunti" class="border-slate-200 last:border-b-0 dark:border-slate-700">
                                    <AccordionTrigger class="py-3 text-left text-[13px] font-semibold text-slate-800 dark:text-slate-200">Due defunti sulla stessa unità</AccordionTrigger>
                                    <AccordionContent class="space-y-3 text-[13px] text-slate-700 dark:text-slate-300">
                                        <p>
                                            Con due defunti sulla stessa unità i saldi non legati di un erede sono gli stessi in tutte e due le voci: se sono già la sua
                                            parte per un defunto, per l'altro la voce chiede il saldo legato e lo dice; se il programma non sa se
                                            comprendono le parti, le voci dopo la prima dicono che le comprendono solo se le comprendono
                                            insieme.
                                        </p>
                                    </AccordionContent>
                                </AccordionItem>
                                <AccordionItem value="defunto-erede" class="border-slate-200 last:border-b-0 dark:border-slate-700">
                                    <AccordionTrigger class="py-3 text-left text-[13px] font-semibold text-slate-800 dark:text-slate-200">Un defunto che è anche erede di un altro</AccordionTrigger>
                                    <AccordionContent class="space-y-3 text-[13px] text-slate-700 dark:text-slate-300">
                                        <p>
                                            Se un defunto è anche erede di un altro defunto e tutte e due le successioni passano l'arretrato agli eredi, con la sua successione registrata sulla stessa unità la sua parte da erede
                                            passa ai suoi eredi per le loro quote.
                                        </p>
                                        <p>La voce dell'altro defunto li nomina al posto suo, con le cifre e la strada di «Saldi iniziali», e chiede di togliere un saldo legato rimasto a suo nome.</p>
                                        <p>
                                            Con la sua successione su un'altra unità, o con più successioni sull'unità e quote diverse, il cancello lo dice: la divisione la decide l'amministratore e i saldi scritti in «Saldi iniziali» non chiudono la voce.
                                        </p>
                                    </AccordionContent>
                                </AccordionItem>
                            </Accordion>
                        </section>

                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Ricorrenza avanzata</h3>
                            <p>
                                Serve quando «una rata al mese al giorno X» non basta: bimestrale, trimestrale, o
                                agganciata a un giorno della settimana. Se non ti serve, non aprirla — il calendario
                                mensile semplice copre la quasi totalità dei casi.
                            </p>
                        </section>

                        <div class="flex items-start gap-3 rounded-lg bg-amber-50 p-4 dark:bg-amber-900/20">
                            <AlertTriangle class="mt-0.5 h-5 w-5 shrink-0 text-amber-600" />
                            <div class="space-y-1 text-xs text-amber-900 dark:text-amber-200">
                                <p>Le date di un piano già creato non si cambiano: il ricalcolo rifà le rate con lo stesso calendario.</p>
                                <p>Per cambiarle si elimina il piano (in bozza) e lo si crea di nuovo, e non si può finché il piano ha:</p>
                                <ul class="ml-4 list-disc space-y-1">
                                    <li>rate emesse in contabilità;</li>
                                    <li>un movimento su una quota (un incasso, un credito usato o rimborsato);</li>
                                    <li>il conguaglio di un passaggio;</li>
                                    <li>una quota portata nel nuovo esercizio dalla chiusura (si annulla prima l'approvazione dell'esercizio);</li>
                                    <li>il conguaglio di un'opera già portato nel nuovo esercizio.</li>
                                </ul>
                                <p class="font-bold">Conviene decidere il calendario adesso.</p>
                            </div>
                        </div>
                    </TabsContent>

                    <!-- ── A CHI VA ────────────────────────────────────────────── -->
                    <!-- La spesa di un'unità con la data fuori dal periodo del piano (`AChiVaLaSpesaVecchia`), a schema. -->
                    <TabsContent value="a-chi-va" class="space-y-6 text-sm text-slate-700 dark:text-slate-300" data-testid="guida-a-chi-va">
                        <section>
                            <h3 class="mb-2 flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100">
                                <Users class="h-4 w-4 text-blue-600" /> Quando compare
                            </h3>
                            <ul class="list-disc space-y-1 pl-5">
                                <li>Nel carrello delle «Spese fuori preventivo», sotto una fattura con una riga di una sola unità e senza il periodo scritto.</li>
                                <li>Quando la fattura è di prima dell'inizio dell'esercizio, o di dopo la sua fine, e l'unità ha cambiato titolare in mezzo.</li>
                                <li>Su una gestione ordinaria: sulla straordinaria decide la delibera.</li>
                                <li>Non su una pregressa: la sua spesa sta sulle tabelle, non su un'unità.</li>
                            </ul>
                        </section>
                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Le tre scelte</h3>
                            <ul class="list-disc space-y-1 pl-5">
                                <li><strong>Sui giorni di quest'anno</strong> (già scelta): la spesa si divide fra chi è stato titolare nei giorni del piano, come le spese comuni.</li>
                                <li><strong>A chi era titolare il giorno della fattura</strong>: la paga tutta lui.</li>
                                <li><strong>Chi indico io</strong>: la paga tutta la persona che scegli, fra chi è stato titolare dell'unità dal giorno della fattura alla fine del piano.</li>
                                <li>Il programma non indovina quando il lavoro è stato fatto: se lo sai, scegli tu. Con il periodo scritto sulla fattura il menu non serve.</li>
                            </ul>
                        </section>
                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Le cifre</h3>
                            <ul class="list-disc space-y-1 pl-5">
                                <li>Sotto il menu, chi paga e quanto, prima di creare il piano: sono le cifre che il piano chiederà.</li>
                                <li>Il consuntivo per persona e il conguaglio dei passaggi usano la stessa scelta.</li>
                                <li>Una fattura di dopo la fine dell'esercizio, registrata in questo, conta nel consuntivo di questo esercizio.</li>
                            </ul>
                        </section>
                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Che cosa resta scritto</h3>
                            <ul class="list-disc space-y-1 pl-5">
                                <li>La scelta resta scritta con la spesa, anche quella già proposta, e nel registro delle modifiche del piano.</li>
                                <li>Sul piano già creato non si cambia: elimina il piano in bozza e ricrealo dal carrello per scegliere di nuovo (con le rate emesse, prima annulla le emissioni).</li>
                                <li>Se modifichi la fattura, la scelta resta sulla riga che non cambia unità, voce e importo; se la riga cambia, la spesa torna sui giorni del piano e il registro del piano lo dice.</li>
                                <li>Se la persona indicata non è più titolare dell'unità (un passaggio annullato), «Ricalcola» si ferma e dice quale fattura; il consuntivo intanto divide la spesa sui giorni del piano.</li>
                            </ul>
                        </section>
                    </TabsContent>
                </Tabs>
            </div>
        </SheetContent>
    </Sheet>
</template>
