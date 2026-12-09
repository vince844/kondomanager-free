<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La guida a cassetto dell'apertura del nuovo esercizio («Apri il 2027»), a schede come le guide dei movimenti, con il caso di Via Roma 12 che apre il 2027
 * il 10/01/2027 (la bozza approvata, decisione 1145). La chiusura e l'apertura sono il passaggio più delicato dell'anno: la guida spiega ogni passo, a che
 * cosa serve e che cosa si fa.
 *
 * - **I momenti:** in corso, terminato, approvato, bloccato (decisione 1081), dove va una registrazione in ognuno (`EsercizioDellaData::per`), e la
 *   chiusura in due tempi: l'apertura rende terminato l'anno che finisce, l'approvazione del rendiconto lo renderà approvato e porterà le scritture nel
 *   giornale;
 * - **I passi:** una scheda per ognuno dei cinque passi della pagina (1090), con tre righe fisse: a che cosa serve, che cosa fai, che cosa succede al clic
 *   (o attenzione); quando si apre (1094), le date (1091), le gestioni (1089), il preventivo (1088, 1147, 1148);
 * - **I controlli:** una riga per ogni controllo che `AperturaDellEsercizio::controlli` può dare, con il livello, che cosa vuol dire e che cosa fai (la
 *   prova confronta le chiavi con quelle del servizio);
 * - **Dopo:** che cosa l'apertura non fa (nessuna scrittura nel giornale, 1082) e che cosa passa nel nuovo (1126) e che cosa si fa dopo, in ordine;
 * - **Il rifiuto:** «apri il 2027» nelle pagine che registrano (1095, 1125), e da dove nasce un esercizio: con il condominio, dall'apertura, dall'importazione
 *   («Nuovo esercizio» non c'è più, decisione 1216).
 *
 * Ogni frase dice ciò che la pagina e il server fanno oggi; ciò che farà l'approvazione del rendiconto, che arriva dopo, si dice al futuro (decisione
 * 1157). Se cambia uno di quei comportamenti, la guida si corregge insieme (e la sua prova).
 */
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { ArrowRight, CalendarCheck, CalendarOff, CalendarPlus, CalendarRange, CircleSlash, ListChecks, ListOrdered, MapPin, Route } from 'lucide-vue-next';

defineProps<{ open: boolean }>();
defineEmits(['update:open']);

const BADGE = 'inline-flex items-center whitespace-nowrap rounded-md px-1.5 py-px text-xs font-medium';
const VERDE = 'bg-emerald-50 text-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300';
const AMBRA = 'bg-amber-50 text-amber-800 dark:bg-amber-950/50 dark:text-amber-300';
const GRIGIO = 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300';

type Livello = 'a_posto' | 'da_guardare' | 'per_sapere';
const LIVELLI: Record<Livello, { testo: string; classi: string }> = {
    a_posto: { testo: 'A posto', classi: VERDE },
    da_guardare: { testo: 'Da guardare', classi: AMBRA },
    per_sapere: { testo: 'Per sapere', classi: GRIGIO },
};

const MOMENTI = [
    { nome: 'In corso', classi: VERDE, riga: 'Riceve le registrazioni del suo periodo. Ce n\'è uno solo per condominio.' },
    { nome: 'Terminato', classi: GRIGIO, riga: 'Il periodo è finito. Riceve ancora ciò che è datato nel suo periodo, fino alla chiusura dell\'esercizio.' },
    { nome: 'Approvato', classi: GRIGIO, riga: 'Il rendiconto è approvato: non riceve più niente.' },
    { nome: 'Bloccato', classi: GRIGIO, riga: 'Chiuso del tutto: non riceve più niente.' },
];

/** Un pezzo di frase: testo, o un badge. */
type Parte = string | { badge: string; classi: string };
type Frase = string | Parte[];
type Riga = { etichetta: 'A che cosa serve' | 'Che cosa fai' | 'Che cosa succede al clic' | 'Attenzione'; frasi: Frase[] };

const parti = (f: Frase): Parte[] => (typeof f === 'string' ? [f] : f);

/** I cinque passi della pagina, ognuno con le sue tre righe fisse. */
const PASSI: Array<{ chiave: string; nome: string; righe: [Riga, Riga, Riga] }> = [
    {
        chiave: 'controlli',
        nome: 'Controlli',
        righe: [
            { etichetta: 'A che cosa serve', frasi: ['Vedere prima ciò che dopo l\'apertura è più scomodo da sistemare.'] },
            { etichetta: 'Che cosa fai', frasi: [
                'Leggi i controlli, uno per riga.',
                'Apri un collegamento, sistemi e torni con «indietro» del browser: la pagina ricorda il passo e le scelte.',
            ] },
            { etichetta: 'Attenzione', frasi: [
                'Nessun controllo ferma l\'apertura: «Avanti» c\'è sempre.',
                [{ badge: 'A posto', classi: VERDE }, ' in ordine, niente da fare.'],
                [{ badge: 'Da guardare', classi: AMBRA }, ' meglio sistemarlo prima: dopo è più scomodo.'],
                [{ badge: 'Per sapere', classi: GRIGIO }, ' da fare, anche dopo l\'apertura.'],
            ] },
        ],
    },
    {
        chiave: 'date',
        nome: 'Le date',
        righe: [
            { etichetta: 'A che cosa serve', frasi: ['Il nome e il periodo del 2027.'] },
            { etichetta: 'Che cosa fai', frasi: [
                'Controlli la proposta: «Esercizio 2027», dal 01/01/2027 al 31/12/2027. È il giorno dopo la fine del 2026, per dodici mesi.',
                'Le cambi solo se il condominio cambia anno: per esempio dal 01/11 al 31/10.',
            ] },
            { etichetta: 'Attenzione', frasi: [
                'Se il 2027 comincia prima della fine del 2026, «Avanti» si spegne: i due si sovrapporrebbero.',
                'Se il 2027 c\'è già, le sue date sono ferme: si correggono dopo, dalla modifica dell\'esercizio.',
                'Se restano giorni scoperti fra il 2026 e il 2027, un avviso li conta: vanno nel 2027, al suo primo giorno. Non ferma.',
            ] },
        ],
    },
    {
        chiave: 'gestioni',
        nome: 'Le gestioni',
        righe: [
            { etichetta: 'A che cosa serve', frasi: ['Scegliere quali gestioni continuano nel 2027.'] },
            { etichetta: 'Che cosa fai', frasi: [
                'L\'ordinaria c\'è sempre.',
                '«Rifacimento facciata» è già spuntata: 3 rate su 6 scadono dopo il 31/12/2026.',
                '«Sostituzione ascensore» è finita: non è spuntata e resta nel 2026.',
                'Un\'altra ordinaria che continua, come un riscaldamento fino al 30/09/2027, è spuntata come una straordinaria.',
                'Nel 2027 vale dal 01/01/2027 al 30/09/2027, e la spunta si toglie.',
                'Un\'altra ordinaria già finita non è spuntata e resta nel 2026.',
                'Un\'altra ordinaria che finisce il 31/12/2026 la scegli tu: non è spuntata, e un controllo lo dice.',
            ] },
            // Dove si aggancia dopo (decisione 1161): «Aggancia al 2027» nell'elenco delle gestioni del 2026 (`GestioneController::aggancio`).
            { etichetta: 'Attenzione', frasi: [
                'Una gestione non spuntata resta nel 2026 e resta attiva.',
                'Per portarla nel 2027 dopo il clic: «Gestioni» del 2026, e nel menu della sua riga «Aggancia al 2027».',
                // 1148 con la 1161: come al clic, se ogni anno della gestione ha la fotografia (`FotografiaDellAggancio::tecnicheAZero`).
                'Un\'ordinaria agganciata così riparte da € 0,00 nelle voci tecniche, come al clic.',
            ] },
        ],
    },
    {
        chiave: 'preventivo',
        nome: 'Il preventivo',
        righe: [
            { etichetta: 'A che cosa serve', frasi: ['Decidere da dove parte il preventivo del 2027.'] },
            { etichetta: 'Che cosa fai', frasi: [
                'Scegli: dagli importi del 2026, o vuoto.',
                '«Pulizie scale» costa € 1.230,00 nel 2026: dagli importi parte da € 1.230,00, vuoto da € 0,00.',
            ] },
            { etichetta: 'Attenzione', frasi: [
                'Il preventivo del 2026 si conserva com\'è, prima: è la «fotografia» con cui si confronta il rendiconto del 2026.',
                'Le ordinarie di tutto l\'anno ripartono da € 0,00; un riscaldamento che continua e le straordinarie tengono il loro preventivo.',
                'Le voci tecniche (sopravvenienze, ripianamento del deficit) ripartono da € 0,00.',
                'Gli importi del 2027 si cambiano dopo, dal piano dei conti del 2027.',
                'In cima, le voci del 2026 che nessun piano chiede tutte, con preventivo, chiesto e speso: nessun pulsante le porta nel 2027.',
            ] },
        ],
    },
    {
        chiave: 'conferma',
        nome: 'Conferma',
        righe: [
            { etichetta: 'A che cosa serve', frasi: ['Rileggere che cosa succede, con le cifre, prima di aprire.'] },
            { etichetta: 'Che cosa fai', frasi: ['Leggi «Che cosa succede» e premi «Apri il 2027».'] },
            { etichetta: 'Che cosa succede al clic', frasi: [
                'Tutto insieme, o niente: se una parte non riesce, non cambia niente.',
                ['Il 2026 diventa ', { badge: 'Terminato', classi: GRIGIO }, ', il 2027 è ', { badge: 'In corso', classi: VERDE }, '.'],
                'Passano nel 2027 le registrazioni del 2026 datate nel 2027, con le fatture e le deleghe F24 a cui sono legate.',
                'Restano nel 2026 la gestione non spuntata e le emissioni di un piano che resta.',
                'Restano anche le catene con date miste, uno storno, il costo maturato nel 2026 e le fatture di un piano che resta.',
                'Un piano rate con tutte le rate nel 2027 passa nel 2027, con le sue emissioni.',
                'Resta nel 2026 se lo togli, se la sua gestione non è spuntata o se con il 2027 le quote cambiano.',
                'Resta anche con voci tecniche, o se «Parti vuoto» azzererebbe le sue voci: lo dice la sua riga.',
                'Un piano con le rate emesse prima del 2027 resta; se non sono incassate, annullane l\'emissione e passa.',
                'Lo scegli al passo 5: ogni piano ha la sua casella, e sotto c\'è il perché di chi resta.',
                'Con il rendiconto presentato o approvato resta tutto.',
                'Senza un esercizio in corso si parte dall\'ultimo, bloccato o approvato: resta com\'è, e resta tutto lì.',
                'Il perché è scritto sotto, in «Che cosa succede».',
                'Nessuna scrittura nel giornale.',
                'Nasce il riepilogo dell\'apertura in PDF, com\'erano le cose al clic: «Scarica il riepilogo».',
            ] },
        ],
    },
];

/**
 * I controlli del passo 1, nell'ordine di `AperturaDellEsercizio::controlli` e con il suo livello. L'esempio è la frase del server con le cifre di Via Roma
 * 12; quelli che non trovano niente non compaiono nella pagina.
 */
const CONTROLLI: Array<{ chiave: string; livello: Livello; nome: string; esempio: string; vuolDire: string; fai: string | string[] }> = [
    { chiave: 'in_corso', livello: 'a_posto', nome: 'L\'esercizio in corso', esempio: 'Il 2026 è l\'esercizio in corso ed è finito il 31/12/2026',
        vuolDire: 'L\'anno che si chiude e il suo ultimo giorno. C\'è sempre. Senza un in corso è l\'ultimo, che resta com\'è: niente passa nel nuovo.',
        fai: 'Niente: è il punto di partenza.' },
    { chiave: 'buco_prima_del_nuovo', livello: 'per_sapere', nome: 'Giorni scoperti', esempio: 'Fra il 31/12/2026 e il 01/03/2027 restano scoperti 59 giorni',
        vuolDire: 'Il 2027 c\'era già e comincia più tardi: le registrazioni di quei giorni vanno nel 2027, al suo primo giorno.',
        fai: 'Dopo l\'apertura, se serve, correggi le date del 2027 dalla modifica dell\'esercizio.' },
    { chiave: 'anni_terminati', livello: 'per_sapere', nome: 'Anni prima non approvati', esempio: 'Il 2025 non è ancora approvato',
        vuolDire: 'Un esercizio prima del 2026 è ancora terminato: il suo rendiconto non è approvato.', fai: 'Approva il rendiconto del 2025: «Apri il rendiconto» ti ci porta.' },
    { chiave: 'piani_in_bozza', livello: 'da_guardare', nome: 'Piani in bozza', esempio: '1 piano del 2026 in bozza, «Rate 2026 bis»',
        vuolDire: 'Dopo l\'apertura un piano del 2026 in bozza non si approva e non si elimina.', fai: 'Approvali o eliminali prima: dopo l\'apertura non si può più.' },
    { chiave: 'buchi_titolarita', livello: 'da_guardare', nome: 'Unità senza proprietario', esempio: 'Interno 7: nessun proprietario dal 01/12/2026 al 15/01/2027',
        vuolDire: 'Giorni senza proprietario, dal 01/12/2026 a oggi.', fai: 'Apri l\'unità e completa i proprietari: un passaggio da registrare o una data da correggere.' },
    { chiave: 'oltre_il_confine_passano', livello: 'per_sapere', nome: 'Registrazioni che passano nel nuovo', esempio: 'Al clic passano nel 2027: 3 registrazioni (€ 640,00)',
        vuolDire: 'Hanno una data del 2027 e stavano nel 2026: al clic passano nel 2027, intere.', fai: 'Niente: le cifre del 2026 e del 2027 si aggiornano da sole.' },
    { chiave: 'oltre_il_confine', livello: 'da_guardare', nome: 'Registrazioni che restano nel vecchio', esempio: '1 registrazione datata nel 2027 e scritta nel 2026 (€ 300,00)',
        vuolDire: 'Hanno una data del 2027 ma al clic restano nel 2026: il motivo è tra parentesi.',
        fai: [
            'Se la data o l\'esercizio sono sbagliati: stornale e rifalle, la data le porta nel 2027.',
            'Le emissioni delle rate si spostano con il loro piano rate.',
            'Le altre restano nel 2026 con la registrazione a cui sono legate.',
            'Una gestione non spuntata si spunta al passo 3, se c\'è.',
        ] },
    { chiave: 'piani_del_nuovo_passano', livello: 'per_sapere', nome: 'Piani rate che passano nel nuovo',
        esempio: 'Al clic passa nel 2027 il piano rate «Rate 2027» (3 rate dal 31/01/2027 al 31/05/2027): al passo 5 puoi lasciarlo nel 2026',
        vuolDire: 'Ha tutte le rate nel 2027: al clic passa nel 2027, con le sue emissioni.',
        fai: 'Niente, se va bene così. Se lo vuoi nel 2026, togli la sua casella al passo 5.' },
    { chiave: 'piani_del_nuovo', livello: 'da_guardare', nome: 'Piani rate che restano nel vecchio',
        esempio: '1 piano rate con tutte le rate nel 2027 resta nel 2026',
        vuolDire: 'Ha tutte le rate nel 2027, ma un motivo lo tiene nel 2026: ogni riga lo dice. Si incassa lì.',
        fai: [
            'Leggi il motivo di ogni riga: spesso basta una gestione da spuntare al passo 3.',
            'Se resta, le sue quote contano nel rendiconto del 2026.',
        ] },
    { chiave: 'date_da_correggere', livello: 'da_guardare', nome: 'Date del 2026 forse sbagliate', esempio: 'Il 2026 tiene 5 registrazioni del 2027: correggi le date',
        vuolDire: 'Le registrazioni fuori dal periodo del 2026 sono più di quelle dentro.', fai: 'Se le date del 2026 sono sbagliate, correggile prima di aprire il 2027.' },
    { chiave: 'prima_dell_inizio', livello: 'per_sapere', nome: 'Registrazioni prima dell\'inizio',
        esempio: '2 registrazioni datate prima del 01/03/2026 e scritte nell\'«Esercizio 2026» (€ 500,00)',
        vuolDire: 'Le date del 2026 sono cambiate e queste sono rimaste fuori, in nessun esercizio. Restano nel 2026 e il suo riepilogo le conta.',
        fai: 'Se le date nuove sono giuste, niente: l\'apertura non le sposta. Se no, correggi le date del 2026.' },
    { chiave: 'ordinaria_con_date_sue', livello: 'da_guardare', nome: 'Ordinaria con date diverse dal 2026',
        esempio: 'La gestione «Ordinaria» va dal 01/01/2026 al 31/12/2026: non sono le date dell\'«Esercizio 2026», allineale',
        vuolDire: 'Le date del 2026 sono cambiate, quelle dell\'ordinaria nata con lui no. I suoi piani contano solo i giorni in comune, anche in una vendita.',
        fai: 'Dalle le date del 2026. Ora, se correggi le date dell\'esercizio, l\'ordinaria che aveva le stesse le segue da sola.' },
    { chiave: 'piani_senza_esercizio', livello: 'da_guardare', nome: 'Piani senza esercizio', esempio: '1 piano rate senza esercizio, «Rate box»',
        vuolDire: 'Dopo l\'apertura non si sa di quale anno è.', fai: 'Dagli il suo esercizio prima di aprire il 2027.' },
    { chiave: 'preventivo_non_a_rate', livello: 'da_guardare', nome: 'Preventivo non a rate', esempio: 'Pulizie: € 200,00 del preventivo 2026 non sono a rate',
        vuolDire: 'Una parte del preventivo del 2026 che nessun piano chiede, per esempio dopo «Sposta spesa». Dopo l\'apertura non si mette più a rate.',
        fai: 'Mettila a rate prima di aprire, con un piano sul 2026; altrimenti la recupererà il conguaglio, quando si approverà il rendiconto.' },
    { chiave: 'ordinarie_che_finiscono', livello: 'da_guardare', nome: 'Ordinarie che finiscono con il 2026', esempio: '3 ordinarie finiscono con il 2026, «Scala B», «Scala C» e «Scala D»: scegli quali continuano nel 2027',
        vuolDire: 'Un\'altra ordinaria che finisce il 31/12/2026: il programma non sceglie, ogni scala può tenere la sua gestione.', fai: 'Spunta nel passo «Le gestioni» quelle che continuano.' },
    { chiave: 'senza_ordinaria', livello: 'da_guardare', nome: 'Nessuna gestione ordinaria', esempio: 'Il condominio non ha una gestione ordinaria: il 2027 si apre senza preventivo',
        vuolDire: 'Il 2026 non ha un\'ordinaria da portare nel 2027. Si apre lo stesso.', fai: 'Se serve, crea l\'ordinaria dalle gestioni del 2026 prima di aprire.' },
    { chiave: 'saldi_liberi', livello: 'per_sapere', nome: 'Saldi liberi', esempio: '€ 85,00 a debito e € 40,00 a credito di saldi liberi del 2026: il piano del 2027 li prende se li spunti',
        vuolDire: 'Saldi del 2026 che nessun piano rate ha ancora preso; quelli dei passaggi si contano a parte.', fai: 'Quando crei il piano rate del 2027, spunta quelli che deve prendere.' },
    { chiave: 'passaggi_da_registrare', livello: 'per_sapere', nome: 'Vendite e successioni', esempio: '2 vendite o successioni registrate nel 2026. Se ce ne sono altre, registrale prima che il rendiconto 2026 sia approvato',
        vuolDire: 'Un promemoria che c\'è sempre, con il numero di quelle già registrate nel 2026.',
        fai: 'Registra quelle che mancano prima che il rendiconto del 2026 sia approvato.' },
    { chiave: 'da_emettere', livello: 'per_sapere', nome: 'Rate da emettere, fatture da approvare', esempio: '2 rate del piano «Rate 2026» da emettere e 1 fattura da approvare',
        vuolDire: 'Rate del 2026 non ancora emesse e fatture del 2026 non ancora approvate.', fai: 'Emetti le rate e approva le fatture che mancano.' },
    { chiave: 'ritenute', livello: 'per_sapere', nome: 'Ritenute da versare', esempio: '€ 340,00 di ritenute da versare entro il 16/01/2027',
        vuolDire: 'Le deleghe F24 aperte e le ritenute non ancora in una delega.', fai: 'Versale entro la scadenza: «Scadenze F24» ti ci porta.' },
    { chiave: 'termini', livello: 'per_sapere', nome: 'Il termine del rendiconto', esempio: 'Il rendiconto 2026 si presenta all\'assemblea entro il 29/06/2027',
        vuolDire: 'Centottanta giorni dalla fine del 2026. C\'è sempre.', fai: 'Prepara il rendiconto del 2026 e convoca l\'assemblea in tempo.' },
];

/** Che cosa si fa dopo l'apertura, in ordine. */
const DOPO = [
    'Scarica il riepilogo dell\'apertura dall\'elenco degli esercizi: dice com\'erano le cose al clic, e resta con il 2027.',
    'Crea il piano rate del 2027 dal preventivo. Se vuoi che prenda i saldi liberi del 2026, spuntali.',
    'Le fatture e gli incassi del 2026 che arrivano tardi si registrano con la loro data: vanno nel 2026 finché è terminato.',
    'Prepara il rendiconto del 2026 e presentalo all\'assemblea entro sei mesi, il 29/06/2027.',
    'L\'approvazione del rendiconto chiuderà il 2026: da lì una registrazione datata nel 2026 andrà nel 2027, al suo primo giorno.',
];
</script>

<template>
    <Sheet :open="open" @update:open="$emit('update:open', $event)">
        <SheetContent class="w-full overflow-y-auto p-0 sm:w-[600px] sm:max-w-2xl" data-testid="guida-apertura">
            <div class="px-6 py-8">
                <SheetHeader class="mb-8">
                    <div class="mb-2 flex items-center gap-3">
                        <div class="rounded-lg bg-emerald-100 p-2 text-emerald-700 dark:bg-emerald-900 dark:text-emerald-300">
                            <CalendarPlus class="h-6 w-6" />
                        </div>
                        <SheetTitle class="text-2xl font-extrabold tracking-tight">Guida: aprire il nuovo esercizio</SheetTitle>
                    </div>
                    <SheetDescription class="text-base text-slate-600 dark:text-slate-400">
                        Come si passa dal 2026 al 2027: i momenti di un esercizio, i cinque passi dell'apertura, i controlli e che cosa si fa dopo.
                    </SheetDescription>
                </SheetHeader>

                <Tabs default-value="momenti" class="w-full">
                    <TabsList class="mb-6 grid h-auto w-full grid-cols-3 sm:grid-cols-5">
                        <TabsTrigger value="momenti">I momenti</TabsTrigger>
                        <TabsTrigger value="passi">I passi</TabsTrigger>
                        <TabsTrigger value="controlli">I controlli</TabsTrigger>
                        <TabsTrigger value="dopo">Dopo</TabsTrigger>
                        <TabsTrigger value="rifiuto">Il rifiuto</TabsTrigger>
                    </TabsList>

                    <!-- ── I MOMENTI ─────────────────────────────────────────────── -->
                    <TabsContent value="momenti" class="space-y-6 text-sm text-slate-700 dark:text-slate-300" data-scheda="momenti">
                        <section>
                            <h3 class="mb-3 flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100">
                                <CalendarRange class="h-4 w-4 text-emerald-600" /> I quattro momenti di un esercizio
                            </h3>
                            <div class="grid gap-2 sm:grid-cols-2" data-testid="schema-momenti">
                                <div v-for="m in MOMENTI" :key="m.nome" class="rounded-lg border border-slate-200 bg-white p-3 dark:border-slate-800 dark:bg-slate-900">
                                    <span :class="[BADGE, m.classi]">{{ m.nome }}</span>
                                    <p class="mt-1.5 text-[13px] leading-snug text-slate-600 dark:text-slate-400">{{ m.riga }}</p>
                                </div>
                            </div>
                        </section>

                        <section>
                            <h3 class="mb-3 flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100">
                                <ArrowRight class="h-4 w-4 text-emerald-600" /> Da un momento all'altro
                            </h3>
                            <div class="flex flex-wrap items-center gap-1.5 text-xs" data-testid="schema-passaggi">
                                <span :class="[BADGE, VERDE]">In corso</span>
                                <ArrowRight class="h-3.5 w-3.5 text-slate-400" aria-hidden="true" />
                                <span class="text-slate-500 dark:text-slate-400">«Apri il 2027»</span>
                                <ArrowRight class="h-3.5 w-3.5 text-slate-400" aria-hidden="true" />
                                <span :class="[BADGE, GRIGIO]">Terminato</span>
                                <ArrowRight class="h-3.5 w-3.5 text-slate-400" aria-hidden="true" />
                                <span :class="[BADGE, GRIGIO]">Approvato</span>
                                <ArrowRight class="h-3.5 w-3.5 text-slate-400" aria-hidden="true" />
                                <span :class="[BADGE, GRIGIO]">Bloccato</span>
                            </div>
                            <ul class="mt-3 ml-5 list-disc space-y-1.5">
                                <li>Il 2026 diventa terminato con l'apertura del 2027: non c'è un campo «Stato» da cambiare a mano.</li>
                                <li>Una fattura del 20/12/2026 che arriva a gennaio va nel 2026 finché è terminato.</li>
                                <li>Con il 2026 approvato o bloccato va nel 2027, dal suo primo giorno; il documento tiene la sua data.</li>
                            </ul>
                        </section>

                        <section data-testid="chiusura-in-due-tempi">
                            <h3 class="mb-3 flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100">
                                <CalendarCheck class="h-4 w-4 text-emerald-600" /> Che cosa vuol dire «chiusura»
                            </h3>
                            <p class="mb-2">Il 2026 si chiude in due tempi.</p>
                            <div class="divide-y divide-slate-200 overflow-hidden rounded-xl border border-slate-200 dark:divide-slate-800 dark:border-slate-800">
                                <div class="grid gap-1 p-3 sm:grid-cols-[7rem_1fr] sm:gap-3">
                                    <p><span :class="[BADGE, GRIGIO]">Terminato</span></p>
                                    <p class="text-[13px] leading-snug">«Apri il 2027»: il 2026 riceve ancora ciò che è datato fino al 31/12/2026.</p>
                                </div>
                                <div class="grid gap-1 p-3 sm:grid-cols-[7rem_1fr] sm:gap-3">
                                    <p><span :class="[BADGE, GRIGIO]">Approvato</span></p>
                                    <p class="text-[13px] leading-snug">L'approvazione del rendiconto del 2026: le scritture di chiusura del 2026 e di apertura del 2027 andranno nel giornale.</p>
                                </div>
                            </div>
                        </section>
                    </TabsContent>

                    <!-- ── I PASSI ──────────────────────────────────────────────── -->
                    <TabsContent value="passi" class="space-y-6 text-sm text-slate-700 dark:text-slate-300" data-scheda="passi">
                        <section>
                            <h3 class="mb-2 flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100">
                                <ListOrdered class="h-4 w-4 text-emerald-600" /> I cinque passi
                            </h3>
                            <p class="mb-3 flex items-center gap-1.5 text-[13px] text-slate-600 dark:text-slate-400">
                                <MapPin class="h-3.5 w-3.5 shrink-0 text-emerald-600" aria-hidden="true" />Il caso: Via Roma 12 apre il 2027 il 10/01/2027.
                            </p>
                            <div class="space-y-3" data-testid="schema-passi">
                                <article v-for="(p, i) in PASSI" :key="p.chiave" class="rounded-xl border border-slate-200 bg-white p-3 dark:border-slate-800 dark:bg-slate-900" :data-passo="p.chiave">
                                    <h4 class="mb-1 flex items-center gap-2 font-semibold text-slate-900 dark:text-slate-100">
                                        <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full border-2 border-slate-300 text-xs font-medium dark:border-slate-600">{{ i + 1 }}</span>{{ p.nome }}
                                    </h4>
                                    <dl class="divide-y divide-slate-100 dark:divide-slate-800">
                                        <div v-for="r in p.righe" :key="r.etichetta" class="grid gap-0.5 py-2 sm:grid-cols-[9.5rem_1fr] sm:gap-3" :data-riga="r.etichetta">
                                            <dt class="text-[13px] font-medium text-slate-900 dark:text-slate-100">{{ r.etichetta }}</dt>
                                            <dd class="space-y-1 text-[13px] leading-snug">
                                                <p v-for="(f, j) in r.frasi" :key="j">
                                                    <template v-for="(parte, k) in parti(f)" :key="k">
                                                        <span v-if="typeof parte !== 'string'" :class="[BADGE, parte.classi]">{{ parte.badge }}</span>
                                                        <template v-else>{{ parte }}</template>
                                                    </template>
                                                </p>
                                            </dd>
                                        </div>
                                    </dl>
                                </article>
                            </div>
                            <ul class="mt-3 ml-5 list-disc space-y-1.5">
                                <li>Un passo fatto si riapre dalla strada in alto; quelli dopo no.</li>
                                <li>Niente si salva fino a «Apri il 2027».</li>
                                <li>Si apre dal giorno dopo la fine del 2026, il 01/01/2027. Prima il pulsante dice da quando.</li>
                            </ul>
                        </section>
                    </TabsContent>

                    <!-- ── I CONTROLLI ──────────────────────────────────────────── -->
                    <TabsContent value="controlli" class="space-y-6 text-sm text-slate-700 dark:text-slate-300" data-scheda="controlli">
                        <section>
                            <h3 class="mb-2 flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100">
                                <ListChecks class="h-4 w-4 text-emerald-600" /> I controlli del primo passo
                            </h3>
                            <ul class="mb-3 ml-5 list-disc space-y-1.5">
                                <li>Nessuno ferma l'apertura. Nella pagina ci sono solo quelli che trovano qualcosa.</li>
                                <li>L'esercizio in corso, le vendite e successioni e il termine del rendiconto ci sono sempre.</li>
                            </ul>
                            <div class="divide-y divide-slate-200 overflow-hidden rounded-xl border border-slate-200 dark:divide-slate-800 dark:border-slate-800" data-testid="schema-controlli">
                                <div class="hidden gap-4 bg-slate-50 px-3 py-2 text-xs font-semibold text-slate-600 sm:grid sm:grid-cols-2 dark:bg-slate-800/50 dark:text-slate-300" data-testid="testata-controlli">
                                    <span>Il controllo</span><span>Che cosa fai</span>
                                </div>
                                <div v-for="c in CONTROLLI" :key="c.chiave" class="grid gap-1.5 p-3 sm:grid-cols-2 sm:gap-4" :data-controllo="c.chiave">
                                    <div class="min-w-0 space-y-1">
                                        <p class="flex flex-wrap items-center gap-1.5">
                                            <span :class="[BADGE, LIVELLI[c.livello].classi]">{{ LIVELLI[c.livello].testo }}</span>
                                            <strong class="text-[13px] text-slate-900 dark:text-slate-100">{{ c.nome }}</strong>
                                        </p>
                                        <p class="text-xs text-slate-500 dark:text-slate-400">«{{ c.esempio }}»</p>
                                        <p class="text-[13px] leading-snug">{{ c.vuolDire }}</p>
                                    </div>
                                    <div class="min-w-0" data-testid="che-cosa-fai">
                                        <p class="text-xs font-semibold text-slate-600 sm:hidden dark:text-slate-300" data-testid="etichetta-al-telefono">Che cosa fai</p>
                                        <p v-for="f in [c.fai].flat()" :key="f" class="text-[13px] leading-snug text-slate-900 dark:text-slate-100" data-testid="fai">{{ f }}</p>
                                    </div>
                                </div>
                            </div>
                        </section>
                    </TabsContent>

                    <!-- ── DOPO ─────────────────────────────────────────────────── -->
                    <TabsContent value="dopo" class="space-y-6 text-sm text-slate-700 dark:text-slate-300" data-scheda="dopo">
                        <section>
                            <h3 class="mb-3 flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100">
                                <CircleSlash class="h-4 w-4 text-slate-500" /> Che cosa l'apertura non fa
                            </h3>
                            <div class="divide-y divide-slate-200 overflow-hidden rounded-xl border border-slate-200 dark:divide-slate-800 dark:border-slate-800" data-testid="schema-non-fa">
                                <div class="grid gap-1 p-3 sm:grid-cols-[11rem_1fr] sm:gap-3">
                                    <p class="font-medium text-slate-900 dark:text-slate-100">Il giornale</p>
                                    <p>Nessuna scrittura nel giornale. Le scritture di chiusura arriveranno con l'approvazione del rendiconto 2026.</p>
                                </div>
                                <div class="grid gap-1 p-3 sm:grid-cols-[11rem_1fr] sm:gap-3">
                                    <p class="font-medium text-slate-900 dark:text-slate-100">Il 2026</p>
                                    <p>Non perde niente: resta terminato e riceve ciò che è datato fino al 31/12/2026. Il suo preventivo resta com'è.</p>
                                </div>
                                <div class="grid gap-1 p-3 sm:grid-cols-[11rem_1fr] sm:gap-3">
                                    <p class="font-medium text-slate-900 dark:text-slate-100">Le registrazioni</p>
                                    <p>Non le sposta. Quelle datate nel 2027 e scritte nel 2026 sono nei controlli: si stornano e si rifanno.</p>
                                </div>
                                <div class="grid gap-1 p-3 sm:grid-cols-[11rem_1fr] sm:gap-3">
                                    <p class="font-medium text-slate-900 dark:text-slate-100">Le rate</p>
                                    <p>Le rate del 2026 non pagate restano sui loro piani e si incassano lì. Il piano del 2027 lo crei dopo, dal preventivo.</p>
                                </div>
                            </div>
                        </section>

                        <section>
                            <h3 class="mb-3 flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100">
                                <Route class="h-4 w-4 text-emerald-600" /> Che cosa fai dopo
                            </h3>
                            <ol class="ml-5 list-decimal space-y-1.5" data-testid="schema-dopo">
                                <li v-for="d in DOPO" :key="d">{{ d }}</li>
                            </ol>
                        </section>
                    </TabsContent>

                    <!-- ── IL RIFIUTO ───────────────────────────────────────────── -->
                    <TabsContent value="rifiuto" class="space-y-6 text-sm text-slate-700 dark:text-slate-300" data-scheda="rifiuto">
                        <section>
                            <h3 class="mb-3 flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100">
                                <CalendarOff class="h-4 w-4 text-amber-600" /> «Apri il 2027» nelle pagine che registrano
                            </h3>
                            <div class="flex flex-col gap-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900 sm:flex-row sm:items-center sm:justify-between dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200" data-testid="schema-rifiuto">
                                <span>Il 04/01/2027 non cade in nessun esercizio: il 2026 è finito il 31/12/2026. Apri il 2027 e registra di nuovo.</span>
                                <span class="inline-flex h-[30px] shrink-0 items-center justify-center rounded-lg bg-neutral-950 px-2.5 text-xs font-semibold text-white dark:bg-white dark:text-neutral-950">Apri il 2027</span>
                            </div>
                            <ol class="mt-3 ml-5 list-decimal space-y-1.5">
                                <li>Il 05/01/2027 registri il bonifico di Rossi del 04/01/2027, e il 2026 è ancora in corso.</li>
                                <li>La pagina lo rifiuta: il 04/01/2027 è dopo la fine del 2026. Non scrive niente.</li>
                                <li>«Apri il 2027» porta all'apertura; aperto il 2027, si torna alla pagina di prima.</li>
                                <li>Registri di nuovo: il bonifico va nel 2027.</li>
                            </ol>
                        </section>
                        <section>
                            <h3 class="mb-2 flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100">
                                <CalendarPlus class="h-4 w-4 text-emerald-600" /> Da dove nasce un esercizio
                            </h3>
                            <ul class="ml-5 list-disc space-y-1.5">
                                <li>Il primo nasce da solo, con il condominio.</li>
                                <li>L'anno dopo quello in corso nasce solo dall'apertura, con «Apri il 2027» dall'elenco degli esercizi.</li>
                                <li>Gli anni passati entrano solo con l'importazione.</li>
                                <li>Prima del 01/01/2027 il pulsante è spento e dice da quando.</li>
                            </ul>
                        </section>
                    </TabsContent>
                </Tabs>
            </div>
        </SheetContent>
    </Sheet>
</template>
