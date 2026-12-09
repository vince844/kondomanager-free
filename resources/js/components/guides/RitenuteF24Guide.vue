<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La guida in-app delle ritenute e dell'F24.
 *
 * Non ripete cosa fanno i pulsanti: spiega **le due soglie e le tre scadenze**, che sono la
 * parte che l'amministratore oggi ricostruisce a mano e che nessun gestionale gli racconta.
 * Dalla 1.12.0-beta.14 (Coda 717) anche il totale guardato sul mese, il confronto di ogni soglia e il
 * 20 agosto; e il promemoria per delega (Coda 718), con le parole della bozza approvata.
 * È anche il posto dove finisce il testo che prima stava accanto al pulsante di ricalcolo —
 * una spiegazione permanente non va in una riga che si legge una volta sola.
 */
import { Sheet, SheetContent, SheetHeader, SheetTitle, SheetDescription } from '@/components/ui/sheet';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { AlertTriangle, CalendarClock, Info, Landmark, Percent } from 'lucide-vue-next';

defineProps<{
    open: boolean;
    /** Le soglie vere, dal server: qui non si riscrivono a mano. */
    soglie: { appalti_cents: number; professionisti_cents: number };
}>();

defineEmits(['update:open']);

const soglia = (cents: number) =>
    `€ ${new Intl.NumberFormat('it-IT', { maximumFractionDigits: 0 }).format(cents / 100)}`;
</script>

<template>
    <Sheet :open="open" @update:open="$emit('update:open', $event)">
        <SheetContent class="w-full overflow-y-auto p-0 sm:w-[600px] sm:max-w-2xl">
            <div class="px-6 py-8">
                <SheetHeader class="mb-8">
                    <div class="mb-2 flex items-center gap-3">
                        <div class="rounded-lg bg-amber-100 p-2 text-amber-700 dark:bg-amber-900 dark:text-amber-300">
                            <Percent class="h-6 w-6" />
                        </div>
                        <SheetTitle class="text-2xl font-extrabold tracking-tight">Guida: ritenute e F24</SheetTitle>
                    </div>
                    <SheetDescription class="text-base text-slate-600 dark:text-slate-400">
                        Quando si versa una ritenuta d'acconto, con quale codice tributo, e perché a volte
                        si aspetta e a volte no.
                    </SheetDescription>
                </SheetHeader>

                <Tabs default-value="quando" class="w-full">
                    <TabsList class="mb-6 grid w-full grid-cols-4">
                        <TabsTrigger value="quando">Quando</TabsTrigger>
                        <TabsTrigger value="soglie">Le soglie</TabsTrigger>
                        <TabsTrigger value="delega">La delega</TabsTrigger>
                        <TabsTrigger value="contabilita">Contabilità</TabsTrigger>
                    </TabsList>

                    <!-- TAB: Quando nasce la ritenuta -->
                    <TabsContent value="quando" class="space-y-6 text-sm text-slate-700 dark:text-slate-300">
                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">La ritenuta nasce al pagamento</h3>
                            <p>
                                Non alla registrazione della fattura: <strong>all'atto del pagamento</strong>
                                (art. 25-ter DPR 600/1973; dal 1° gennaio 2027 art. 40 del D.Lgs. 33/2025). È la data in
                                cui paghi il fornitore a decidere il
                                mese di riferimento in F24 e la scadenza del versamento — non la data del
                                documento, non quella di scadenza della fattura.
                            </p>
                        </section>

                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Dipende dal fornitore, non dalla spesa</h3>
                            <p>
                                L'aliquota discende dal <strong>regime di ritenuta</strong> del fornitore:
                                <strong>4%</strong> per gli appalti di opere e servizi, <strong>20%</strong> per
                                i professionisti. Non è il tipo di voce di spesa a stabilirla, ed è inutile
                                cercarla nella fattura.
                            </p>
                            <p class="mt-2">
                                La <strong>natura del percipiente</strong> è un'altra cosa, e sta accanto al
                                regime nella scheda del fornitore: dice se chi riceve il pagamento è soggetto a
                                IRPEF o a IRES, e decide il <strong>codice tributo</strong> con cui il denaro
                                arriva all'Erario — 1019 oppure 1020. Serve solo negli appalti al 4%: negli
                                altri regimi il codice è sempre lo stesso e non la si chiede.
                            </p>
                            <div class="mt-3 flex gap-2 rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200">
                                <AlertTriangle class="h-4 w-4 shrink-0" />
                                <p>
                                    Se un fornitore non è configurato come soggetto a ritenuta, nessuna spunta
                                    sulla fattura la applica: va corretta la sua anagrafica. Il flag nel modulo
                                    può solo <em>disattivare</em>, mai attivare.
                                </p>
                            </div>
                        </section>

                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Chi non la subisce</h3>
                            <p>
                                I fornitori in <strong>regime forfetario</strong> non subiscono ritenuta. E se
                                paghi con <strong>bonifico parlante</strong> per lavori che danno diritto a
                                detrazione, la ritenuta del 4% non si applica: la opera la banca, con
                                un'aliquota sua.
                            </p>
                        </section>
                    </TabsContent>

                    <!-- TAB: Le soglie -->
                    <TabsContent value="soglie" class="space-y-6 text-sm text-slate-700 dark:text-slate-300">
                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Perché a volte si aspetta</h3>
                            <ul class="list-disc space-y-1 pl-5">
                                <li>Il condominio non versa a ogni pagamento: <strong>accumula</strong>, e versa quando il totale fa scattare la soglia.</li>
                                <li>Il totale si guarda <strong>sul mese</strong>: tutte le ritenute operate nel mese, più quelle rinviate dai mesi prima.</li>
                                <li>Quando la soglia scatta, si versa <strong>tutto il mese</strong> entro il 16 del mese dopo, anche le ritenute venute dopo il pagamento che l'ha fatta scattare.</li>
                                <li>Le soglie sono due e non si sommano fra loro: sono due adempimenti distinti.</li>
                            </ul>
                        </section>

                        <section class="space-y-3">
                            <div class="rounded-lg border border-slate-200 p-3 dark:border-slate-700">
                                <p class="font-bold text-slate-900 dark:text-slate-100">
                                    Appalti 4% — soglia {{ soglia(soglie.appalti_cents) }}
                                </p>
                                <ul class="mt-1 list-disc space-y-1 pl-5 text-xs">
                                    <li>Si versa entro il 16 del mese dopo quello in cui il totale <strong>raggiunge</strong> la soglia: {{ soglia(soglie.appalti_cents) }} esatti bastano.</li>
                                    <li>Sotto la soglia si versa comunque entro il <strong>16 giugno</strong> (ritenute fino a maggio) e il <strong>16 dicembre</strong> (fino a novembre).</li>
                                </ul>
                            </div>

                            <div class="rounded-lg border border-slate-200 p-3 dark:border-slate-700">
                                <p class="font-bold text-slate-900 dark:text-slate-100">
                                    Professionisti 20% — soglia {{ soglia(soglie.professionisti_cents) }}
                                </p>
                                <ul class="mt-1 list-disc space-y-1 pl-5 text-xs">
                                    <li>Si versa entro il 16 del mese dopo solo quando il totale <strong>supera</strong> la soglia: {{ soglia(soglie.professionisti_cents) }} esatti si rinviano ancora.</li>
                                    <li><strong>Una sola</strong> data-limite annuale: il 16 dicembre. Non il 16 giugno.</li>
                                    <li>Esempio: € 120 il 5 aprile e € 30 il 20 aprile fanno € 150 ad aprile, e si versano insieme entro il 16 maggio.</li>
                                </ul>
                            </div>

                            <div class="rounded-lg border border-slate-200 p-3 dark:border-slate-700">
                                <p class="font-bold text-slate-900 dark:text-slate-100">Dicembre fa storia a sé</p>
                                <p class="mt-1 text-xs">
                                    Le ritenute operate a dicembre si versano entro il <strong>16 gennaio</strong>
                                    dell'anno dopo, in entrambi i regimi.
                                </p>
                            </div>
                        </section>

                        <div class="flex gap-2 rounded-lg border border-blue-200 bg-blue-50 p-3 text-xs text-blue-900 dark:border-blue-900 dark:bg-blue-950/40 dark:text-blue-200">
                            <Info class="h-4 w-4 shrink-0" />
                            <ul class="list-disc space-y-1 pl-4">
                                <li>
                                    Se una scadenza cade di sabato o in giorno festivo slitta al primo giorno
                                    lavorativo successivo — festività nazionali comprese, lunedì dell'Angelo incluso.
                                </li>
                                <li>
                                    Le scadenze <strong>dal 1° al 20 agosto</strong> valgono fino al <strong>20 agosto</strong>: le ritenute
                                    di luglio si versano entro il 20, non il 16. Se il 20 cade di sabato o domenica, il lunedì dopo.
                                </li>
                            </ul>
                        </div>
                    </TabsContent>

                    <!-- TAB: La delega -->
                    <TabsContent value="delega" class="space-y-6 text-sm text-slate-700 dark:text-slate-300">
                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">«Aggiorna scadenze»</h3>
                            <ul class="ml-5 list-disc space-y-1.5">
                                <li>Ricalcola le deleghe in bozza a partire dai pagamenti registrati.</li>
                                <li>
                                    Le bozze non sono documenti: si rifanno da capo ogni volta, e quelle di un esercizio chiuso passano
                                    all'esercizio corrente. Le deleghe confermate, versate, stornate o annullate non le tocca.
                                </li>
                                <li>
                                    Il pulsante <strong>diventa ambra con un numero</strong> quando ci sono ritenute
                                    operate che non stanno ancora in nessuna delega.
                                </li>
                            </ul>
                        </section>

                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">«Conferma la delega»</h3>
                            <p>
                                Serve a tenere ferma una delega che hai deciso di versare: «Aggiorna scadenze» non la rifà più
                                e le sue cifre restano quelle fino al versamento. Non scrive niente in contabilità.
                                Per cambiarla, «Riporta in bozza» dalla scheda della delega.
                            </p>
                            <p class="mt-2">
                                Finché è confermata, i pagamenti che porta non si stornano e non cambiano data:
                                il programma si ferma e ti chiede di riportarla in bozza prima.
                            </p>
                        </section>

                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Le ritenute non finiscono con l'esercizio</h3>
                            <p>
                                Lo scadenzario raccoglie le ritenute da versare e le deleghe non ancora versate di
                                <strong>tutti gli esercizi</strong> del condominio: chiudere l'esercizio vecchio per aprire
                                il nuovo non le toglie dall'elenco, e le ritenute di dicembre, che si versano entro il
                                16 gennaio, restano in vista. Il cumulo delle soglie non si interrompe al cambio di esercizio.
                            </p>
                            <ul class="ml-5 mt-2 list-disc space-y-1.5">
                                <li>«Aggiorna scadenze» rifà tutte le bozze, di qualunque esercizio, e le fa nascere nell'esercizio corrente.</li>
                                <li>Una delega di un altro esercizio ne porta il nome nell'elenco e nella sua scheda: se ne registri il versamento, la scrittura va nell'esercizio della data del versamento, non per forza in quello della delega.</li>
                                <li>
                                    Le deleghe già versate, stornate o annullate dei vecchi esercizi restano nell'elenco, con il nome del loro esercizio; il totale
                                    «Versato» è quello dell'esercizio corrente.
                                </li>
                            </ul>
                            <p class="mt-2">
                                Le ritenute degli esercizi chiusi che non sono mai finite in una delega ricompaiono qui, con la
                                loro scadenza di legge, anche se è già passata. Se una l'hai già versata con un altro programma,
                                segnala «Versata fuori dal programma» (sotto). Annullare la delega non basta: «Aggiorna scadenze»
                                la rifà al prossimo ricalcolo.
                            </p>
                        </section>

                        <section data-guida="versata-fuori">
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">«Versata fuori dal programma»</h3>
                            <ul class="list-disc space-y-1 pl-5">
                                <li><strong>Quando serve.</strong> Una ritenuta in bozza che hai già versato con l'F24 di un altro programma o della banca.</li>
                                <li><strong>Dove si trova.</strong> Sulla delega in bozza, sotto «Registra versamento»; nello scadenzario, nel menu «···» della bozza.</li>
                                <li><strong>Che cosa scegli.</strong> Le ritenute versate, la data del versamento, il riferimento dell'F24 se lo hai. La data non è dopo oggi, né prima del pagamento più vecchio fra quelli scelti.</li>
                                <li><strong>L'uscita dalla banca.</strong> «Da registrare»: il programma scrive il versamento, DARE 2202 / AVERE banca. «È già nel programma»: non scrive niente, se l'uscita l'avevi già registrata.</li>
                                <li><strong>Con un esercizio chiuso.</strong> Se la data cade in un esercizio chiuso, resta solo «È già nel programma»: la banca di quell'esercizio non si tocca più.</li>
                                <li><strong>Che cosa succede.</strong> Nasce una delega versata con le sole ritenute scelte, con il segno «Fuori dal programma». Esce dallo scadenzario e non torna con «Aggiorna scadenze». Le ritenute non scelte restano nella bozza.</li>
                                <li><strong>Che cosa resta.</strong> Il modello F24 non si stampa: c'è già stato. Con «È già nel programma» il debito verso l'Erario resta sul conto finché non lo chiude la registrazione che avevi fatto: la situazione patrimoniale lo dice.</li>
                                <li><strong>Come si torna indietro.</strong> Sulla delega, «Annulla la segnatura» con il motivo. Se avevi registrato l'uscita, si storna anche il versamento. Le ritenute tornano da versare.</li>
                                <li><strong>Senza l'uscita registrata</strong> l'annullamento vale anche per i giorni passati. Se la data è in un esercizio chiuso o con il rendiconto approvato, la scheda lo dice prima.</li>
                            </ul>
                        </section>

                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Due documenti, due gesti</h3>
                            <p>
                                <strong>Il prospetto</strong> ha i campi nell'ordine in cui si <em>digitano</em>:
                                codice tributo, rateazione, mese e anno di riferimento, importo. È quello da avere
                                accanto mentre si compila l'F24 nell'home banking o su F24 online. «Copia» li porta
                                negli appunti, «Stampa prospetto» produce il foglio da tenere agli atti o da
                                consegnare al commercialista.
                            </p>
                            <p class="mt-2">
                                <strong>Il modello F24</strong> è il foglio che si <em>consegna</em>: il modulo
                                ministeriale compilato, in tre copie — due per lo sportello, una per il condominio.
                                Si scarica come PDF dal pulsante «Modello F24».
                            </p>
                        </section>

                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Cosa c'è sul modello, e cosa no</h3>
                            <p>
                                Si compila la <strong>sezione Erario</strong>, l'unica che riguarda le ritenute di un
                                condominio. Le altre — INPS, Regioni, IMU, altri enti — restano vuote e presenti,
                                come sul modulo prestampato. Anche «codice ufficio» e «codice atto» restano in
                                bianco: servono solo per le somme dovute a seguito di accertamento.
                            </p>
                            <p class="mt-2">
                                Il <strong>domicilio fiscale</strong> arriva dall'anagrafica del condominio. Se manca,
                                la stampa funziona lo stesso e quelle caselle escono vuote da completare a penna: la
                                scheda della delega lo segnala prima, così non lo si scopre allo sportello.
                            </p>
                            <p class="mt-2 text-xs text-slate-500">
                                Il foglio è un facsimile: ricalca sezioni, ordine e nomi dei campi del modulo
                                ufficiale, ma non ne riproduce il logo, e l'accettazione resta dello sportello. Il
                                canale telematico è obbligatorio per i titolari di partita IVA e per chi compensa
                                crediti — un condominio ordinario non è né l'uno né l'altro.
                            </p>
                        </section>

                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Sei righe per modello</h3>
                            <p>
                                La sezione Erario ne ammette sei. Se le combinazioni di codice tributo, mese e
                                anno sono di più, la delega si spezza automaticamente in più modelli per la
                                stessa scadenza — è previsto dall'Agenzia.
                            </p>
                        </section>
                    </TabsContent>

                    <!-- TAB: Contabilità -->
                    <TabsContent value="contabilita" class="space-y-6 text-sm text-slate-700 dark:text-slate-300">
                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Cosa succede quando registri il versamento</h3>
                            <p>Due righe in partita doppia:</p>
                            <div class="mt-2 rounded-lg bg-slate-50 p-3 font-mono text-xs dark:bg-slate-800">
                                <p>DARE&nbsp;&nbsp;2202 Debiti v/Erario per Ritenute</p>
                                <p>AVERE&nbsp;Banca</p>
                            </div>
                            <p class="mt-2">
                                Il debito verso l'Erario si estingue e il denaro esce dal conto. È il movimento
                                che <strong>chiude il conto 2202</strong>.
                            </p>
                        </section>

                        <section>
                            <h3 class="mb-2 font-bold text-slate-900 dark:text-slate-100">Correggere: si storna, non si modifica</h3>
                            <p>
                                Una delega versata non si rettifica. Un versamento all'Erario è un fatto
                                avvenuto: si corregge con uno <strong>storno</strong>, che scrive il movimento
                                uguale e contrario invece di riscrivere il passato. Dopo lo storno le ritenute
                                tornano da versare e rientrano nel prossimo calcolo.
                            </p>
                            <div class="mt-3 rounded-lg border border-slate-200 p-3 dark:border-slate-700" data-guida="ritenuta-gia-versata">
                                <p class="font-semibold text-slate-900 dark:text-slate-100">Il pagamento stornato con la ritenuta già versata</p>
                                <ul class="mt-1 list-disc space-y-1 pl-5">
                                    <li><strong>Che cosa succede.</strong> La ritenuta di una fattura si versa una volta: il pagamento rifatto della stessa fattura riconosce quella già versata, e non la porta in una delega nuova. Lo storno e la registrazione del pagamento rifatto lo dicono, con la cifra e la data della delega.</li>
                                    <li><strong>Che cosa controllare.</strong> La riga della delega versata resta con il mese del primo pagamento. Se il bonifico non si rifà, la ritenuta versata resta un credito verso l'Erario.</li>
                                    <li><strong>Le deleghe di prima.</strong> Una delega nata prima con la stessa ritenuta lo dice nella scheda e nello scadenzario: in bozza si rifà con «Aggiorna scadenze», confermata si riporta in bozza. Se la stessa ritenuta è già stata versata due volte, lo scadenzario dice la cifra in più.</li>
                                </ul>
                            </div>
                            <div class="mt-3 flex gap-2 rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200">
                                <AlertTriangle class="h-4 w-4 shrink-0" />
                                <p>
                                    Lo storno riporta indietro la <em>scrittura</em>. Se l'Erario ha davvero
                                    incassato, il recupero di quel denaro è una pratica a parte.
                                </p>
                            </div>
                        </section>

                        <section>
                            <h3 class="mb-2 flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100">
                                <Landmark class="h-4 w-4" /> Il codice fiscale del condominio
                            </h3>
                            <p>
                                È obbligatorio sull'F24. Se manca, la scheda della delega lo segnala: va inserito
                                nell'anagrafica del condominio, poi basta premere «Aggiorna scadenze».
                            </p>
                        </section>

                        <section>
                            <h3 class="mb-2 flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100">
                                <CalendarClock class="h-4 w-4" /> Il promemoria
                            </h3>
                            <ul class="list-disc space-y-1 pl-5">
                                <li>
                                    Finché una ritenuta non è in una delega, nella tua Inbox c'è <strong>un promemoria solo</strong> per
                                    condominio, «Prepara le deleghe F24», con la data del cumulo: quella che avrà la delega.
                                </li>
                                <li>
                                    Dopo «Aggiorna scadenze», <strong>un promemoria per ogni delega</strong>, «F24 da versare», con la sua
                                    scadenza e «Apri la delega». Se la delega si rifà, il promemoria la segue.
                                </li>
                                <li>
                                    Registrato il versamento, il promemoria si chiude. Se storni il versamento o annulli la delega, torna
                                    «Prepara le deleghe F24».
                                </li>
                                <li>Un pagamento nuovo, modificato o stornato aggiorna la data e la cifra da solo.</li>
                                <li>«Segna come fatto» resta: il promemoria torna solo se la scadenza cambia.</li>
                            </ul>
                        </section>
                    </TabsContent>
                </Tabs>
            </div>
        </SheetContent>
    </Sheet>
</template>
