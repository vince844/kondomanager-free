<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La guida a cassetto di «Approva il 2026» e della strada della chiusura (1.13.0-beta.3, tappa 5), a schede, con tre righe fisse per ogni passo: a che cosa
 * serve, che cosa fai, che cosa succede al clic. Ogni frase dice ciò che la pagina e il server fanno oggi.
 *
 * - **I passi:** La delibera, Controlli, Da decidere, Rate non pagate, Conferma; un passo senza niente da dire non c'è.
 * - **Le scelte:** una sezione per ogni carta di «Da decidere» (e per le rate non pagate): il caso, e per ogni scelta che cosa fa, quando si usa e dove si ritrova.
 * - **La strada:** Apri, Rendiconto presentato, Assemblea, Approva, Chiedi il conguaglio, Blocca, con il pulsante del passo di adesso.
 * - **I gesti:** «Riporta il conguaglio», «Registra l'approvazione del riparto», «Annulla l'approvazione», «Rifai le scelte», «Blocca».
 *
 * Si apre sulla scheda e sulla sezione che la pagina chiede (`scheda`, `sezione`: «Come funziona» di una carta apre «Le scelte» a quella carta) e scorre fino lì.
 * Le schede in alto sono solo parole, su una riga, come nelle altre guide.
 */
import { nextTick, ref, watch } from 'vue';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { ArrowLeftRight, FileText, Scale, Landmark, UserRound, CalendarOff, Layers, Handshake, PencilLine, PiggyBank, Printer, ReceiptText } from 'lucide-vue-next';

type SchedaDellaGuida = 'passi' | 'scelte' | 'strada' | 'gesti';

const props = withDefaults(defineProps<{ open: boolean; scheda?: SchedaDellaGuida; sezione?: string | null }>(), { scheda: 'passi', sezione: null });
defineEmits(['update:open']);

const corrente = ref<SchedaDellaGuida>(props.scheda);

/** All'apertura la guida va sulla scheda chiesta e, se c'è una sezione, scorre fino a lei (il cassetto arriva da destra: si aspetta che sia montato). */
watch(() => [props.open, props.scheda, props.sezione] as const, async ([aperta, scheda, sezione]) => {
    if (!aperta) return;
    corrente.value = scheda;
    if (!sezione) return;
    await nextTick();
    setTimeout(() => (document.querySelector(`[data-sezione="${sezione}"]`) as HTMLElement | null)?.scrollIntoView?.({ block: 'start', behavior: 'smooth' }), 80);
}, { immediate: true });

type Riga = { etichetta: 'A che cosa serve' | 'Che cosa fai' | 'Che cosa succede al clic' | 'Attenzione'; frasi: string[] };

/** I cinque passi della pagina, ognuno con le sue tre righe fisse. */
const PASSI: Array<{ chiave: string; nome: string; righe: [Riga, Riga, Riga] }> = [
    { chiave: 'delibera', nome: 'La delibera', righe: [
        { etichetta: 'A che cosa serve', frasi: ['A rileggere che cosa ha approvato l\'assemblea: la versione del rendiconto, il giorno, il verbale, e se ha approvato anche il riparto.'] },
        { etichetta: 'Che cosa fai', frasi: ['Guardi che cosa è cambiato dall\'approvazione a oggi: le voci, le registrazioni fatte dopo l\'assemblea, il conguaglio persona per persona, e le righe che resteranno fuori dal riporto.'] },
        { etichetta: 'Che cosa succede al clic', frasi: ['Niente: è un passo di lettura. Se l\'anno prima ha ancora il conguaglio da riportare, la pagina lo dice e non ti ferma.'] },
    ] },
    { chiave: 'controlli', nome: 'Controlli', righe: [
        { etichetta: 'A che cosa serve', frasi: ['A vedere ciò che torna e ciò che conviene guardare prima del clic, in due gruppi: «Per sapere» e «Da guardare».'] },
        { etichetta: 'Che cosa fai', frasi: ['Tocca una riga per aprire il cassetto con le sue cifre. Per correggere, dal cassetto apri la scheda del controllo e poi torni qui.'] },
        { etichetta: 'Che cosa succede al clic', frasi: ['Niente: nessun controllo ferma l\'approvazione.'] },
    ] },
    { chiave: 'decidere', nome: 'Da decidere', righe: [
        { etichetta: 'A che cosa serve', frasi: ['Alle scelte che il programma non può fare da solo: il riparto di cui il verbale non parla, i fondi da riallineare, l\'inquilino senza rate, le rate mai emesse, le gestioni finite, gli accordi di rientro, i saldi scritti a mano.'] },
        { etichetta: 'Che cosa fai', frasi: ['Scegli una voce per ogni carta. «Avanti» resta spento finché non sono tutte fatte.'] },
        { etichetta: 'Che cosa succede al clic', frasi: ['Le scelte restano scritte con l\'approvazione, e «Rifai le scelte» ti riporta qui con quelle di prima.'] },
    ] },
    { chiave: 'rate', nome: 'Rate non pagate', righe: [
        { etichetta: 'A che cosa serve', frasi: ['A decidere che cosa fare delle rate emesse e non pagate: restano sulle loro rate, o vanno nel saldo.'] },
        { etichetta: 'Che cosa fai', frasi: ['Scegli una delle due voci; l\'esempio sotto mostra una persona vera. La scelta è una per il condominio.'] },
        { etichetta: 'Che cosa succede al clic', frasi: ['Con «nel saldo» ognuno ha un solo saldo nel nuovo esercizio, con dentro ciò che non ha pagato.', 'Le rate non pagate di un inquilino vanno nel saldo del proprietario: la pagina dice quanto e di chi, prima del clic.'] },
    ] },
    { chiave: 'conferma', nome: 'Conferma', righe: [
        { etichetta: 'A che cosa serve', frasi: ['A rileggere che cosa succede, con le scelte di adesso.'] },
        { etichetta: 'Che cosa fai', frasi: ['Premi «Approva il 2026». Se una scelta manca, la pagina ti riporta al passo dove si fa.'] },
        { etichetta: 'Che cosa succede al clic', frasi: ['L\'esercizio diventa approvato e il conguaglio di ognuno va nel nuovo esercizio. Se l\'assemblea non ha approvato il riparto, il conguaglio resta una proposta e si riporta dopo.'] },
    ] },
];

const STRADA = [
    { nome: 'Apri', riga: 'Il nuovo esercizio è aperto: il vecchio è terminato.' },
    { nome: 'Rendiconto presentato', riga: 'La versione del rendiconto è fermata per l\'assemblea.' },
    { nome: 'Assemblea', riga: 'L\'assemblea ha approvato la versione; con la versione in un\'assemblea, «Apri l\'assemblea».' },
    { nome: 'Approva', riga: '«Approva il 2026» apre questa pagina.' },
    { nome: 'Chiedi il conguaglio', riga: 'I saldi del riporto sono dentro un piano rate: «Rendi incassabili questi saldi».' },
    { nome: 'Blocca', riga: 'Dal giorno dopo i trenta giorni per impugnare la delibera, «Blocca» ferma l\'esercizio per sempre.' },
];

const GESTI = [
    { nome: 'Riporta il conguaglio', riga: 'Quando il riparto è approvato dopo l\'assemblea, o una riga rimasta fuori ha adesso la sua cifra: la stessa pagina, con le scelte che mancano.' },
    { nome: 'Registra l\'approvazione del riparto', riga: 'Il giorno della delibera e il numero del verbale, sulla versione già approvata. Non cambia una cifra.' },
    { nome: 'Annulla l\'approvazione', riga: 'Rimette tutto com\'era, con un motivo e una nota; la finestra dice a chi era stato fatto il riporto.' },
    { nome: 'Rifai le scelte', riga: 'Rimette tutto com\'era e lascia approvata la versione: la pagina riparte con le scelte di prima.' },
    { nome: 'Blocca', riga: 'Con righe rimaste fuori senza una cifra le nomina e chiede la conferma «Blocco lo stesso»: da bloccato non si possono più riportare.' },
    { nome: 'Manda la stampa del riporto', riga: 'Dopo il conguaglio riportato: una pagina per condòmino con ciò che passa nel nuovo anno. Scegli chi la riceve: chi ha qualcosa che passa, tutti, chi è a debito, chi è a credito, chi ha un indirizzo.' },
];

/** Le tre stampe conservate al clic di «Approva», con il fascicolo della versione approvata che si collega. */
const STAMPE = [
    { nome: 'Riepilogo della chiusura', riga: 'Per te: com\'erano le cose al clic, con le scelte fatte nei passi, ciò che passa per persona, il prospetto «chiusura e apertura» e i controlli.' },
    { nome: 'Stampa del riporto', riga: 'Per i condòmini: una pagina ciascuno, anche a € 0,00, con il conguaglio, le rate portate e ciò che passa. Con il riporto rinviato non c\'è: si fa dopo «Riporta il conguaglio».' },
    { nome: 'Rate non pagate', riga: 'L\'elenco delle rate non pagate al giorno del clic, prima che «Vanno nel saldo» le chiuda.' },
    { nome: 'Dove si trovano', riga: 'Nell\'elenco degli esercizi, sotto il nome dell\'anno: «Le stampe della chiusura». Con il fascicolo della versione approvata. Dopo «Annulla l\'approvazione» restano, in grigio.' },
];

/** Una scelta della carta: che cosa fa, quando si usa, e dove la ritrovi (o l'attenzione). */
type Scelta = { nome: string; fa: string; quando?: string; altre?: Array<{ etichetta: 'Dove la ritrovi' | 'Il rimborso dove si fa' | 'I fogli' | 'Attenzione'; testo: string }> };
type Sezione = { chiave: string; titolo: string; icona: typeof Scale; caso: string; succede?: string; scelte: Scelta[]; esempio?: string; nota?: string };

/** Le registrazioni dopo l'approvazione (il passo «La delibera»), una sezione per ogni carta di «Da decidere», con la chiave della carta, e quella delle rate non pagate. */
const SEZIONI: Sezione[] = [
    { chiave: 'registrazioni_dopo', titolo: 'Le registrazioni dopo l\'approvazione', icona: FileText,
        caso: 'Dopo l\'assemblea che ha approvato il rendiconto, nell\'anno si è registrato, cambiato o tolto qualcosa: una fattura dimenticata, un pagamento, una correzione.',
        succede: 'Il conguaglio che porti nel nuovo anno è quello approvato. La differenza va sui «Riporti da esercizi precedenti», senza una persona: la conferma te la mostra.',
        scelte: [
            { nome: 'Va bene così', fa: 'niente: la differenza resta sui «Riporti da esercizi precedenti».', quando: 'la spesa è davvero di quell\'anno.' },
            { nome: 'È di un altro anno, o è sbagliata', fa: 'la correggi dalla fattura: con la data giusta passa all\'anno giusto, e qui sparisce.', quando: 'è stata registrata nell\'anno sbagliato, o per errore.',
                altre: [{ etichetta: 'Attenzione', testo: 'se è pagata, si storna prima il pagamento.' }] },
            { nome: 'Una versione nuova del rendiconto', fa: 'l\'assemblea approva il rendiconto con la registrazione dentro, e il conguaglio la divide fra i condòmini.',
                quando: 'la cifra conta, e vuoi che la paghino adesso le persone di quell\'anno.' },
        ],
        nota: '«Apri» su una riga mostra la fattura o il pagamento, con la registrazione e che cosa puoi fare.' },
    { chiave: 'riparto', titolo: 'Il riparto: il verbale non lo dice', icona: Scale,
        caso: 'Il verbale approva il rendiconto, ma non dice se l\'assemblea ha approvato anche lo stato di riparto, cioè chi deve quanto.',
        scelte: [
            { nome: 'Riporta il conguaglio', fa: 'i conguagli vanno subito nei saldi del nuovo anno, e resta scritto che il verbale non lo diceva.', quando: 'il riparto era allegato al rendiconto e l\'assemblea l\'ha visto.' },
            { nome: 'Aspetta il riparto', fa: 'l\'anno diventa approvato, ma i conguagli restano proposte. Li porti con «Riporta il conguaglio» dopo «Registra l\'approvazione del riparto».',
                quando: 'vuoi il riparto approvato prima di chiedere i soldi. Senza, il decreto ingiuntivo può non essere subito esecutivo (art. 63 disp. att. c.c.).' },
        ] },
    { chiave: 'fondi', titolo: 'I fondi da riallineare', icona: Landmark,
        caso: 'Alcune registrazioni dei fondi dell\'anno non sono allineate con le casse dei fondi, e dopo l\'approvazione l\'anno non si scrive più.',
        scelte: [{ nome: 'Riallinea i fondi', fa: 'scrive adesso i giroconti che mancano, e la carta sparisce. È lo stesso gesto di «Giroconti».' }] },
    { chiave: 'inquilino', titolo: 'L\'inquilino senza rate', icona: UserRound,
        caso: 'Un inquilino ha una parte del consuntivo, ma nell\'anno le rate della sua unità erano a nome del proprietario. Il programma non sa a chi chiederla: lo decidi tu.',
        scelte: [
            { nome: 'Rimborsa', fa: 'la chiede al proprietario, nel suo saldo. L\'inquilino gliela rimborsa, fuori dal condominio.',
                quando: 'il caso di tutti i giorni. Il contratto mette le spese a carico dell\'inquilino, ma il condominio le chiede al proprietario.',
                altre: [{ etichetta: 'Il rimborso dove si fa', testo: 'nel programma non c\'è un pulsante, perché il rimborso non passa dalla cassa del condominio.' },
                    { etichetta: 'I fogli', testo: 'il programma li prepara: il foglio del conguaglio del proprietario dice «Comprende € 90,00 di Giuseppe Verdi: li rimborsa con il prospetto», e il prospetto degli oneri accessori dell\'unità (Immobili → l\'unità → Anagrafiche) è il foglio da dare all\'inquilino.' }] },
            { nome: 'Al condominio', fa: 'la chiede all\'inquilino, che ha un saldo suo nel nuovo esercizio.', quando: 'l\'inquilino paga le spese direttamente al condominio, d\'accordo con il proprietario.',
                altre: [{ etichetta: 'Dove la ritrovi', testo: 'nei saldi iniziali del nuovo esercizio, a nome dell\'inquilino, e nel piano rate che li chiede.' }] },
            { nome: 'Non rimborsa', fa: 'come «Rimborsa», la chiede al proprietario. Ma i fogli non dicono di farsela rimborsare: «regolati fra voi».', quando: 'il canone comprende le spese, o proprietario e inquilino si sono accordati in un altro modo.' },
            { nome: 'Due importi', fa: 'scrivi quanto paga l\'inquilino al condominio. Il resto lo chiede al proprietario, che se lo fa rimborsare.', quando: 'l\'inquilino paga al condominio solo una parte, per esempio perché un\'altra l\'ha già data al proprietario.' },
        ],
        esempio: 'Esempio: la parte di Verdi è € 90,00. Con «Due importi» scrivi € 50,00: Verdi ha un saldo suo di € 50,00, gli altri € 40,00 vanno nel saldo di Galli, e il suo foglio le dice di farseli rimborsare.',
        nota: 'La stessa scelta c\'è nella scheda «Conguaglio» del rendiconto. Il prossimo anno si propone uguale, salvo «Due importi», perché la cifra è di quell\'anno. Se la parte è un credito, per esempio per una nota di credito dell\'acqua, anche i due importi lo sono: scrivi il primo senza il meno, e non più del credito.' },
    { chiave: 'rate_mai_emesse', titolo: 'Le rate mai emesse', icona: CalendarOff,
        caso: 'Una rata del piano dell\'anno non è mai stata mandata ai condòmini. Il conguaglio la conta come già chiesta: se non scegli, quei soldi non li chiede nessuno.',
        scelte: [
            { nome: 'Nel conguaglio', fa: 'la cifra va nei saldi del nuovo esercizio, persona per persona, e la rata vecchia risulta «portata» e non si emette più.', quando: 'l\'anno è finito e mandarla adesso non serve.' },
            { nome: 'Emettile adesso', fa: 'la finestra emette le rate che scegli nel nuovo esercizio, alla data che scegli. Restano rate del vecchio anno, con la loro scadenza: diventano rate da pagare, e decidi di loro al passo «Rate non pagate».', quando: 'vuoi che la rata resti com\'era, con la sua scadenza, anche per i solleciti.' },
        ] },
    { chiave: 'gestione', titolo: 'La gestione che il nuovo anno non ha', icona: Layers,
        caso: 'Una gestione dell\'anno, di solito un\'opera straordinaria, non c\'è nel nuovo esercizio. Il suo conguaglio dove va?',
        scelte: [
            { nome: 'Sull\'ordinaria', fa: 'si somma ai saldi dell\'ordinaria, e ognuno ha un saldo solo.', quando: 'l\'opera è finita e il conguaglio si chiede con le rate di sempre.' },
            { nome: 'Su una gestione sua', fa: 'la gestione continua nel nuovo esercizio con i suoi saldi, e li chiedi con un piano rate suo.', quando: 'vuoi tenere i conti dell\'opera separati.' },
        ],
        nota: 'Se il nuovo anno non ha una gestione ordinaria, la strada è una sola ed è già scelta: resta su una gestione sua.' },
    { chiave: 'accordo', titolo: 'L\'accordo di rientro', icona: Handshake,
        caso: 'Una persona ha un accordo per pagare a rate ciò che deve, e qualche rata dell\'accordo cade dopo la fine dell\'anno. La scelta compare al passo «Rate non pagate», dopo «Vanno nel saldo».',
        scelte: [
            { nome: 'Restano sull\'accordo', fa: 'le rate restano con le date concordate, e il saldo del nuovo anno non le conta.' },
            { nome: 'Nel saldo, e l\'accordo si chiude', fa: 'ciò che manca va nel saldo del nuovo anno, e l\'accordo si chiude con una nota che dice quali rate sono state portate e dove.' },
        ] },
    { chiave: 'acconti', titolo: 'Gli acconti dove non ci sono quote', icona: PiggyBank,
        caso: 'Una persona ha versato un acconto in una gestione che finisce, e nessuna rata l\'ha scalato: di solito perché lì non ha millesimi. La chiusura non sa se è un errore o un anticipo per l\'anno dopo: lo decidi tu, una riga per persona.',
        scelte: [
            { nome: 'Nel conguaglio', fa: 'l\'acconto entra nei saldi del nuovo anno a credito, con la persona: la prima rata che le chiedi lo scala.', quando: 'era un versamento di quell\'anno, e vuoi il credito nel suo saldo.',
                altre: [{ etichetta: 'Dove la ritrovi', testo: 'nei saldi iniziali del nuovo esercizio, a nome della persona, con la descrizione «acconto versato».' }] },
            { nome: 'Resta un acconto', fa: 'l\'acconto passa all\'ordinaria del nuovo anno come acconto, e la prossima emissione propone di scalarlo.', quando: 'è un anticipo per l\'anno dopo, e non vuoi un saldo.',
                altre: [{ etichetta: 'Attenzione', testo: 'se l\'acconto passato è già stato scalato, spostato o rimborsato, «Annulla» e «Rifai le scelte» non vanno: annulla prima lo scalo, lo spostamento o il rimborso.' }] },
        ],
        nota: 'Con due o più righe, «Tutti nel conguaglio» e «Tutti come acconto» scelgono per tutte. Senza una ordinaria nel nuovo anno, «Resta un acconto» non c\'è.' },
    { chiave: 'compensa', titolo: 'Le persone con un credito e un debito', icona: ArrowLeftRight,
        caso: 'Una persona ha due unità: una a credito, l\'altra a debito. Di serie ogni unità tiene il suo saldo; puoi usare il credito per pagare il debito. La carta è facoltativa: non ferma «Avanti». Se il debito sono rate non pagate, compare dopo «Vanno nel saldo»; la conferma ricorda chi resta per unità.',
        scelte: [
            { nome: 'Per unità', fa: 'ogni unità tiene il suo saldo. Il credito si usa nelle rate di quell\'unità, o all\'incasso.', quando: 'la persona vuole il credito restituito, o tieni separati i conti delle unità.' },
            { nome: 'Compensa', fa: 'il credito paga l\'altra unità della stessa persona, nella stessa gestione. Con più unità a debito si divide in proporzione ai debiti.', quando: 'la persona vuole pagare meno con le rate del nuovo anno.',
                altre: [{ etichetta: 'Dove la ritrovi', testo: 'nei saldi iniziali: l\'unità a debito dice «credito del Box 3 − € 50,00», l\'unità a credito non ha un saldo. La stampa del riporto ha una riga sua, e il giornale una scrittura «unità della stessa persona compensate».' },
                    { etichetta: 'Attenzione', testo: '«Compensa tutti» accende solo «Compensa»: la casella fra gestioni si accende persona per persona.' }] },
            { nome: 'Fra gestioni', fa: 'una casella, persona per persona: il credito di una gestione paga il debito di un\'altra. Prima si paga il debito della stessa gestione, poi gli altri, in proporzione.', quando: 'la persona lo chiede. I soldi sono sullo stesso conto del condominio: non serve un giroconto.',
                altre: [{ etichetta: 'Attenzione', testo: 'se il credito viene da una straordinaria finita, usalo per un\'altra gestione solo se l\'assemblea non ne ha deciso un altro uso (art. 1135 n. 3 c.c.). La carta lo scrive accanto alla casella.' }] },
        ],
        esempio: 'Esempio: Rossi ha il Box 3 a credito di € 60,00, l\'Appartamento 2 a debito di € 200,00 e la Cantina 5 di € 100,00. Con «Compensa» il credito si divide € 40,00 e € 20,00. Se Rossi ha detto quale debito pagare, scrivi le cifre: la somma resta € 60,00, e nessuna unità prende più del suo debito.',
        nota: 'Non compaiono: chi ha il credito da proprietario e il debito da inquilino, o il contrario. Il debito dell\'unità in affitto è del proprietario (art. 63 disp. att. c.c.): si registra all\'incasso, con «Versato da». E le opere in corso, che non passano nel nuovo anno con il riporto.' },
    { chiave: 'saldo', titolo: 'Il saldo scritto a mano', icona: PencilLine,
        caso: 'Sul nuovo esercizio c\'è già un saldo iniziale scritto a mano per quella persona, per esempio per emettere le prime rate prima di approvare. Per un saldo scritto come «Intero immobile (solidale)» la domanda si fa una volta per unità, e la cifra si divide fra i proprietari come nel piano rate: € 98,03 fra due a metà sono € 49,02 e € 49,01.',
        scelte: [
            { nome: 'È già questo conguaglio', fa: 'resta, e il riporto aggiunge solo la differenza. Se le due cifre sono uguali non si aggiunge niente.', quando: 'il conguaglio l\'hai scritto tu prima di approvare, anche se un piano rate lo ha già preso.' },
            { nome: 'Tieni il saldo scritto', fa: 'resta, e il riporto si aggiunge come riga in più: la persona ha due righe.', quando: 'il saldo è un\'altra cosa, per esempio un acconto o un debito di prima.' },
            { nome: 'Sostituiscilo con il riporto', fa: 'il saldo scritto si toglie, e resta il riporto.', quando: 'il saldo non è in un piano rate. Se c\'è già, la scelta è spenta e dice perché.' },
        ],
        esempio: 'Esempio: Ada ha un conguaglio di € 98,03 e nel nuovo anno hai già scritto € 98,03. Con «È già questo conguaglio» deve € 98,03 una volta sola; con «Tieni» ne dovrebbe € 196,06. Se avevi scritto € 100,00 per arrotondare, il riporto aggiunge − € 1,97.',
        nota: 'Con due o più saldi, «È già il conguaglio per tutti» sceglie per tutti. Il saldo contato così non si modifica e non si elimina finché l\'approvazione c\'è: si cambia dopo «Annulla l\'approvazione» o «Rifai le scelte».' },
    { chiave: 'rate_non_pagate', titolo: 'Le rate non pagate', icona: ReceiptText,
        caso: 'Rate emesse nell\'anno e non pagate, del tutto o in parte.',
        scelte: [
            { nome: 'Restano sulle loro rate', fa: 'la rata vecchia resta da pagare, con la sua scadenza; il saldo del nuovo esercizio è solo il conguaglio. L\'estratto conto le mostra tutte e due.', quando: 'c\'è già un sollecito o un decreto ingiuntivo su quella rata.' },
            { nome: 'Vanno nel saldo', fa: 'la rata vecchia risulta «portata», e ciò che manca entra nel saldo del nuovo esercizio. Se la rata è di un inquilino, entra nel saldo del proprietario. Le rate nuove lo chiedono: nel piano rate è il pallino rosso sulla rata.', quando: 'vuoi un conto solo per persona.',
                altre: [{ etichetta: 'Attenzione', testo: 'interessi e solleciti già addebitati restano sulla rata vecchia.' }] },
        ],
        nota: 'La scelta è una per il condominio, e la chiusura dopo la propone uguale. Se una persona ha versato di più su un\'altra rata, quel credito resta sulla sua rata e non entra nel saldo: la pagina lo dice qui, e la stampa del riporto lo scrive al condòmino.' },
];

</script>

<template>
    <Sheet :open="open" @update:open="$emit('update:open', $event)">
        <SheetContent side="right" class="flex w-full flex-col gap-0 overflow-y-auto sm:max-w-xl" data-testid="guida-approva-esercizio">
            <SheetHeader class="border-b pb-3">
                <SheetTitle>Guida: approva l'esercizio</SheetTitle>
                <SheetDescription>I passi della pagina, ogni scelta, la strada della chiusura e i gesti intorno al clic.</SheetDescription>
            </SheetHeader>
            <Tabs v-model="corrente" class="px-4 pt-3">
                <TabsList class="grid w-full grid-cols-4">
                    <TabsTrigger value="passi">I passi</TabsTrigger>
                    <TabsTrigger value="scelte">Le scelte</TabsTrigger>
                    <TabsTrigger value="strada">La strada</TabsTrigger>
                    <TabsTrigger value="gesti">I gesti</TabsTrigger>
                </TabsList>
                <TabsContent value="passi" class="space-y-3 pt-3">
                    <section v-for="(p, i) in PASSI" :key="p.chiave" :data-passo="p.chiave" class="rounded-lg border border-border p-3">
                        <h3 class="text-sm font-semibold text-foreground">{{ i + 1 }} · {{ p.nome }}</h3>
                        <dl class="mt-1.5 grid gap-1.5 text-xs leading-snug">
                            <div v-for="r in p.righe" :key="r.etichetta">
                                <dt class="font-medium text-muted-foreground">{{ r.etichetta }}</dt>
                                <dd v-for="f in r.frasi" :key="f" class="text-foreground">{{ f }}</dd>
                            </div>
                        </dl>
                    </section>
                </TabsContent>
                <TabsContent value="scelte" class="space-y-3 pt-3">
                    <section v-for="s in SEZIONI" :key="s.chiave" :data-sezione="s.chiave" class="overflow-hidden rounded-lg border" :class="sezione === s.chiave ? 'border-neutral-950 dark:border-white' : 'border-border'">
                        <h3 class="flex items-center gap-2 bg-muted/60 px-3 py-2.5 text-sm font-semibold text-foreground"><component :is="s.icona" class="size-4 shrink-0" aria-hidden="true" />{{ s.titolo }}</h3>
                        <div class="grid gap-2.5 p-3 text-xs leading-snug">
                            <p class="text-foreground"><span class="font-semibold">Il caso.</span> {{ s.caso }}</p>
                            <p v-if="s.succede" class="text-foreground" data-testid="che-cosa-succede"><span class="font-semibold">Che cosa succede.</span> {{ s.succede }}</p>
                            <div v-for="x in s.scelte" :key="x.nome" class="grid gap-1 border-t border-border pt-2 first-of-type:border-t-0 first-of-type:pt-0" :data-scelta="x.nome">
                                <p class="font-semibold text-foreground">{{ x.nome }}</p>
                                <p><span class="font-medium text-muted-foreground">Che cosa fa: </span><span class="text-foreground">{{ x.fa }}</span></p>
                                <p v-if="x.quando"><span class="font-medium text-muted-foreground">Quando: </span><span class="text-foreground">{{ x.quando }}</span></p>
                                <p v-for="a in x.altre ?? []" :key="a.etichetta"><span class="font-medium text-muted-foreground">{{ a.etichetta }}: </span><span class="text-foreground">{{ a.testo }}</span></p>
                            </div>
                            <p v-if="s.esempio" class="rounded-lg bg-sky-50 px-2.5 py-2 text-sky-900 dark:bg-sky-950/40 dark:text-sky-200" data-testid="esempio-della-scelta">{{ s.esempio }}</p>
                            <p v-if="s.nota" class="text-muted-foreground">{{ s.nota }}</p>
                        </div>
                    </section>
                </TabsContent>
                <TabsContent value="strada" class="space-y-2 pt-3">
                    <p class="text-xs text-muted-foreground">Sopra la tabella degli esercizi e sopra le schede del rendiconto: un solo pulsante nero, quello del passo di adesso.</p>
                    <ol class="space-y-2">
                        <li v-for="(s, i) in STRADA" :key="s.nome" class="rounded-lg border border-border p-3 text-xs leading-snug">
                            <span class="font-semibold text-foreground">{{ i + 1 }} · {{ s.nome }}</span><br />{{ s.riga }}
                        </li>
                    </ol>
                </TabsContent>
                <TabsContent value="gesti" class="space-y-2 pt-3">
                    <ul class="space-y-2">
                        <li v-for="g in GESTI" :key="g.nome" class="rounded-lg border border-border p-3 text-xs leading-snug">
                            <span class="font-semibold text-foreground">{{ g.nome }}</span><br />{{ g.riga }}
                        </li>
                    </ul>
                    <section data-sezione="stampe_chiusura" class="overflow-hidden rounded-lg border border-border">
                        <h3 class="flex items-center gap-2 bg-muted/60 px-3 py-2.5 text-sm font-semibold text-foreground"><Printer class="size-4 shrink-0" aria-hidden="true" />Le stampe della chiusura</h3>
                        <ul class="grid gap-2 p-3 text-xs leading-snug">
                            <li v-for="x in STAMPE" :key="x.nome"><span class="font-semibold text-foreground">{{ x.nome }}.</span> {{ x.riga }}</li>
                        </ul>
                    </section>
                </TabsContent>
            </Tabs>
        </SheetContent>
    </Sheet>
</template>
