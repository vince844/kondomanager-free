// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Il portale dei condòmini: i dati che il server manda alle pagine (la Casa, «La mia posizione», il telaio, le assemblee,
 * le segnalazioni, il profilo e gli avvisi).
 *
 * Questo file è il contratto fra il server e le pagine. Lo scrive il core e non si cambia dal lato delle pagine: se un
 * campo manca o non basta, va chiesto al core.
 *
 * Tre regole valgono per ogni campo:
 * - gli importi sono **centesimi interi**, mai euro; positivo = da pagare;
 * - le date sono stringhe `AAAA-MM-GG`, o `null` (fanno eccezione `PromemoriaDellaRata`, che arriva com'è nell'agenda, e
 *   le date della Casa, che arrivano già scritte per il calendario: giorno, mese e giorno della settimana);
 * - **nessuna cifra si calcola nel browser**: i totali arrivano già fatti (`Riepilogo`, `GestioneDellUnita.totale`,
 *   `UnitaDellaPersona.totali`, `PosizioneDelPalazzo.versato_anno`), e le righe non si sommano. Contare gli elementi di
 *   un elenco non è un calcolo di denaro.
 */

/** Lo stato di una rata, deciso dal server. Le parole e i colori li sceglie la pagina a partire da questo codice. */
export type StatoRata = 'pagata' | 'parziale' | 'da_pagare' | 'scaduta' | 'non_emessa' | 'credito';

/** La segnalazione di un bonifico fatta dal condòmino: in attesa della verifica dell'amministratore, o rifiutata. */
export type StatoSegnalazione = 'in_verifica' | 'rifiutata';

/** Perché un palazzo non ha cifre da mostrare. */
export type MotivoSenzaCifre = 'spenta' | 'senza_piano';

/** La prossima rata da pagare, se ce n'è una. */
export interface ProssimaRata {
    numero: number;
    titolo: string;
    scadenza: string | null;
    /** Quanto resta da pagare di quella rata. */
    importo: number;
    /** Falso per una rata del piano che l'amministratore non ha ancora chiesto. */
    emessa: boolean;
    /**
     * Vero quando la prossima rata è già scaduta: è la più vecchia emessa con qualcosa da pagare (la regola della causale), e la pagina dice
     * «scaduta dal», non «entro il». Opzionale per le pagine di prima.
     */
    scaduta?: boolean;
}

/** I totali di un palazzo per la persona, già calcolati dal server alla data `alla`. */
export interface Riepilogo {
    alla: string;
    /** Da pagare per le rate scadute. */
    scaduto: number;
    /** I giorni di ritardo della rata scaduta più vecchia, o `null` (niente di scaduto, o un pregresso senza giorni). */
    giorni_ritardo: number | null;
    /** Tutto ciò che resta da pagare delle rate emesse, scadute e non. */
    da_pagare: number;
    /** Il credito disponibile. Si mostra accanto, non si sottrae. */
    credito: number;
    /**
     * Il credito meno lo scaduto, mai sotto zero (tappa 14, D6): «€ 358,19 a tuo favore, al netto dello scaduto». Lo calcola il server.
     * Opzionale per le pagine di prima.
     */
    credito_netto?: number;
    /** Vero quando non c'è niente di scaduto. Lo decide il server. */
    in_regola: boolean;
    rate_pagate: number;
    rate_totali: number;
    prossima_rata: ProssimaRata | null;
}

/** Un palazzo della persona: una riga della visione d'insieme e una voce del selettore. */
export interface PalazzoDelPortale {
    id: number;
    nome: string;
    /** «Proprietario», «Inquilino»…: un'etichetta, non un permesso. Può mancare. */
    qualifica: string | null;
    /** Le cifre ci sono: `riepilogo` è pieno e `motivo` è nullo. */
    disponibile: boolean;
    motivo: MotivoSenzaCifre | null;
    riepilogo: Riepilogo | null;
}

/** Una riga dello «scontrino» della finestra della rata: la quota della persona per una sua unità. */
export interface QuotaDelPromemoria {
    descrizione: string;
    importo: number;
    componente_spesa: number;
    componente_saldo: number;
}

/**
 * Il `meta` del promemoria di una rata, così come lo scrive il server e come lo riceve già il riquadro «Prossime scadenze in
 * agenda» della dashboard. Lo legge la finestra della rata (`EventDetailsDialog.vue`), non le pagine: le pagine lo passano
 * intero e non ne leggono nessuna cifra.
 *
 * Un promemoria salvato da una versione precedente non ha `importo_versato` né `da_compensare`: per questo sono facoltativi.
 */
export interface MetaDelPromemoria {
    type: 'scadenza_rata_condomino';
    /** `reported`: bonifico segnalato, in attesa della verifica. `rejected`: segnalazione non accolta. */
    status: 'pending' | 'partial' | 'paid' | 'reported' | 'rejected';
    /** Falso finché l'amministratore non ha chiesto la rata. */
    is_emitted: boolean;
    requires_action: boolean;
    numero_rata: number;
    gestione: string;
    condominio_nome: string;
    piano_nome: string;
    importo_originale: number;
    importo_pagato: number;
    importo_versato?: number;
    importo_restante: number;
    da_compensare?: number;
    dettaglio_quote: QuotaDelPromemoria[];
    /** Il credito della situazione a inizio gestione che la persona può ancora chiedere di usare. */
    credito_rata_zero: number;
    context: { piano_rate_id: number; rata_id: number };
    is_published?: boolean;
    reported_at?: string;
    rejected_at?: string;
    /** Il motivo scritto dall'amministratore quando non accoglie la segnalazione. */
    rejection_reason?: string;
    storico_arretrati?: number;
    storico_crediti?: number;
    storico_rate_rif?: string;
}

/**
 * Il promemoria di una rata: l'evento dell'agenda che il server crea per la persona quando il piano è approvato. È ciò
 * che la finestra della rata riceve nella prop `evento`, nella dashboard e in «La mia posizione»: stessi campi, stessi nomi.
 * È uno per rata e per persona: chi ha più unità nello stesso palazzo trova lo stesso promemoria sulle righe della stessa
 * rata, con una quota per unità in `meta.dettaglio_quote`.
 */
export interface PromemoriaDellaRata {
    /** L'id dell'evento: è quello che la finestra manda a `route('user.eventi.report_payment', id)`. */
    id: number;
    title: string;
    description: string | null;
    /** La scadenza, come data e ora ISO. */
    start_time: string;
    meta: MetaDelPromemoria;
    /**
     * Solo sulla rata che il credito della sua gestione copre per intero (decisioni 1536 e 1554 (4)): il credito di quella gestione e il suo nome se la
     * persona ne ha più d'una nel palazzo. La finestra della rata scrive «Coperta dal tuo credito» al posto dei pulsanti del bonifico e del credito.
     */
    coperta?: { credito: number; gestione: string | null } | null;
    /**
     * Rilievo V3 della tappa 5: il credito della sua gestione paga tutta la rata adesso. La finestra della rata porta a «La mia posizione» con «Chiedi
     * allo studio di usare il credito», non con il pulsante della segnalazione. Assente altrimenti.
     */
    paga_il_credito?: boolean;
}

/** Una rata della persona per un'unità. */
export interface RataDellaPersona {
    /** Chiave stabile della riga. */
    id: string;
    /**
     * Le righe di più unità con la stessa chiave sono la stessa rata, da mostrare insieme: la scrive il server, anche per un piano senza
     * promemoria. Opzionale per le pagine di prima, che accorpano per promemoria.
     */
    insieme?: string;
    numero: number;
    /** «Rata 3», oppure «Situazione a inizio gestione» per il pregresso. */
    titolo: string;
    /**
     * La sigla corta della rata per il grafico «Le rate dell'anno», scritta dal server (giro di correzioni 1 del compito 1):
     * «R3» per una rata della gestione ordinaria, la lettera della straordinaria e il numero («T1» per i lavori al tetto),
     * «Inizio» per la situazione a inizio gestione. Le rate di due unità con la stessa gestione e la stessa sigla sono la
     * stessa rata del piano: nel grafico fanno una barra sola.
     */
    sigla: string;
    /** Una riga scritta dal server sotto il titolo («lo studio la chiederà più avanti»), o `null`. */
    nota: string | null;
    /** Il nome della gestione, lo stesso di `GestioneDellUnita.nome`. */
    gestione: string;
    /** La chiave della gestione: la rata sta nel gruppo di `UnitaDellaPersona.gestioni` con la stessa `chiave`. */
    gestione_chiave: string;
    scadenza: string | null;
    dovuto: number;
    versato: number;
    /** Resta da pagare. */
    residuo: number;
    /** Versato oltre il dovuto, o il credito di una rata a credito. */
    credito: number;
    /**
     * Quanto della rata il credito degli anni prima ha già pagato (decisione 1537 (2)): il `dovuto` è già al netto. Con il dovuto a zero la rata è
     * «Coperta dal tuo credito»; altrimenti «€ 17,00 già scalati dal tuo credito» accanto ai € 66,00. Il server lo manda sempre; opzionale per i dati
     * di prova di prima.
     */
    dal_credito?: number;
    stato: StatoRata;
    giorni_ritardo: number | null;
    /** Vero per il debito o il credito portato dalle gestioni precedenti. */
    pregresso: boolean;
    segnalazione: StatoSegnalazione | null;
    /**
     * Il promemoria della rata, da passare così com'è alla finestra della rata. `null` quando la rata non ne ha uno: allora
     * dalla riga non si apre niente.
     */
    promemoria: PromemoriaDellaRata | null;
    /**
     * Vero quando il server accetterebbe adesso la segnalazione del bonifico per questa rata. Lo decide il server: la
     * pagina sceglie solo la parola del pulsante, e non lo deduce né dallo stato né dal promemoria.
     */
    segnalabile: boolean;
    /**
     * Coda 1147: il giorno (`AAAA-MM-GG`) in cui lo studio ha chiuso la rata con il credito della persona, senza denaro: «Pagata col credito il
     * 20/12/2026». La decide il server; `null` o assente per una rata pagata in altro modo, o non pagata.
     */
    pagata_col_credito_il?: string | null;
    /**
     * Rilievo U3 della tappa 5: la rata chiusa con denaro e credito insieme, il giorno della chiusura e la parte del credito: «Pagata il 15/12/2026,
     * € 40,00 dal tuo credito». `null` o assente altrimenti (anche per la rata chiusa tutta dal credito, che ha `pagata_col_credito_il`).
     */
    pagata_anche_col_credito?: { giorno: string; credito: number } | null;
    /**
     * Rilievo V1 della tappa 5: la segnalazione in verifica o rifiutata è la richiesta «Usa il credito», non un bonifico. Il badge dice «Richiesta del
     * credito in verifica». Assente nei dati di prova di prima.
     */
    richiesta_del_credito?: boolean;
    /** Rilievo V3: il credito della sua gestione paga tutta la rata adesso; il pulsante dice «Chiedi allo studio di usare il credito». */
    paga_il_credito?: boolean;
}

/**
 * Una gestione di un'unità (l'ordinaria, una straordinaria): il gruppo in cui stanno le sue rate nella tabella. Il
 * numero di rate e il totale li scrive il server.
 */
export interface GestioneDellUnita {
    chiave: string;
    nome: string;
    /** «deliberata il 12/05», o `null`. */
    nota: string | null;
    numero_rate: number;
    /** La somma di ciò che si deve per le rate della gestione (il `dovuto`), già fatta. */
    totale: number;
    /** La pagina dell'assemblea che l'ha deliberata, se c'è. */
    assemblea_href: string | null;
}

/** I totali di un'unità, già fatti dal server: la riga «Totale» della tabella. */
export interface TotaliDellUnita {
    dovuto: number;
    versato: number;
    /** Quanto resta delle rate già chieste: una rata `non_emessa` non conta. */
    residuo: number;
}

export interface UnitaDellaPersona {
    id: number;
    nome: string;
    rate: RataDellaPersona[];
    /** Le gestioni, nell'ordine in cui si mostrano. */
    gestioni: GestioneDellUnita[];
    totali: TotaliDellUnita;
}

/** Il conto su cui fare il bonifico, scelto dall'amministratore per il portale. */
export interface ComePagare {
    intestatario: string;
    /** Così come va mostrato e copiato: la stessa stringa. */
    iban: string;
    banca: string | null;
    /** La causale proposta per il bonifico, o `null`. */
    causale: string | null;
}

/** Un versamento che lo studio ha registrato per la persona. */
export interface Versamento {
    id: string;
    /** `AAAA-MM-GG`. */
    giorno: string;
    /** Per un versamento, il denaro entrato; per una compensazione, il credito usato sulle rate (non è denaro nuovo). */
    importo: number;
    /**
     * «Bonifico · rate 2 e 3», «Compensazione · rate A3, A4 e A5», «Bonifico · rata 2 · più € 50,00 dal tuo credito»: scritta dal server
     * (decisione 1503, Coda 1147).
     */
    descrizione: string;
    /** La ricevuta, se lo studio l'ha emessa. Una compensazione non ha ricevuta. */
    ricevuta_url: string | null;
    /**
     * `compensazione`: lo studio ha pagato delle rate con il credito della persona, senza denaro nuovo (Coda 1147); non entra in `versato_anno`, nei
     * mesi né nell'ultimo versamento. Opzionale per i dati di prima (vale `versamento`).
     */
    tipo?: 'versamento' | 'compensazione';
    /** In un incasso in parte credito: il credito usato accanto al denaro, già nella descrizione («più € 50,00 dal tuo credito»); 0 altrimenti. */
    dal_credito?: number;
    /** L'avviso di compensazione in PDF (`user.avvisi-compensazione.show`), solo se lo studio l'ha già emesso a nome della persona; altrimenti `null`. */
    avviso_url?: string | null;
}

/** Quanto la persona ha versato in un mese: una barra del grafico «Mese per mese». */
export interface VersatoNelMese {
    /** `AAAA-MM`. */
    mese: string;
    /** Il nome corto del mese, in italiano: «gen», «feb»… */
    etichetta: string;
    importo: number;
}

/** Il dettaglio di un palazzo scelto. */
export interface PosizioneDelPalazzo {
    palazzo: PalazzoDelPortale;
    /** `null` quando l'amministratore non ha ancora scelto il conto da mostrare. */
    come_pagare: ComePagare | null;
    unita: UnitaDellaPersona[];
    /** I versamenti registrati nell'anno di `anno`, dal più recente: il loro numero e il giorno del primo sono la riga sotto «Versato». */
    versamenti: Versamento[];
    /** Gli ultimi dodici mesi, dal più vecchio: l'ultimo è il mese di `palazzo.riepilogo.alla`. */
    mesi: VersatoNelMese[];
    /** La somma dei versamenti dell'anno (quelli di `versamenti`), già fatta. */
    versato_anno: number;
    /** L'anno della gestione, come si scrive nel badge: «2026», «2026/2027». */
    anno: string;
    /** Il PDF dell'estratto conto, se lo studio lo rende disponibile. */
    estratto_conto_url: string | null;
    /** «Le scadenze dell'anno» (tappa 14): la stessa linea del tempo della Casa. Opzionale per le pagine di prima. */
    rate_grafico?: RataNelGrafico[];
    /** «Da pagare adesso» (tappa 14, D10). Opzionale per le pagine di prima. */
    da_pagare_adesso?: DaPagareAdesso;
    /**
     * La riga sotto «Totale» di «Tutte le rate» (D9): il versato dell'anno non è il versato sulle rate. `null` quando coincidono.
     * Opzionale per le pagine di prima.
     */
    differenza_versato?: DifferenzaDelVersato | null;
    /**
     * La cifra unica (1.13.0-beta.6, Coda 1054): i bonifici della persona nel palazzo. Il primo è sempre quello del palazzo (`chiave` `palazzo`, anche
     * senza rate), poi uno per ogni gestione che si paga a parte con qualcosa da pagare. La finestra «Ho fatto il bonifico» si apre su uno di questi.
     * Opzionale per le pagine di prima.
     */
    bonifici?: Bonifico[];
    /** La finestra da aprire all'arrivo, se la pagina arriva da `?bonifico=` (la Casa, l'agenda); `null` altrimenti. */
    apri_bonifico?: BonificoDaAprire | null;
    /** «I condòmini possono usare il loro credito» (decisione 1614): acceso di serie, anche assente (i dati di prima). */
    usa_credito?: boolean;
    /** «I condòmini possono segnalare i bonifici» (decisione 1615): acceso di serie, anche assente. Spento, nessun pulsante della richiesta. */
    segnalazioni?: boolean;
    /** Con il credito spento, il credito della persona gestione per gestione, da dire a parte; vuoto con il credito acceso. */
    crediti_a_parte?: CreditoAParte[];
}

/** Il credito di una gestione, da dire a parte quando lo studio non lo lascia usare dal portale: «Il tuo credito: € 150,00 sulla gestione «Ordinaria 2026».» */
export interface CreditoAParte {
    gestione: string | null;
    importo: number;
}

/** La finestra «Ho fatto il bonifico» da aprire all'arrivo: il bonifico e, se l'arrivo è da una rata, il suo promemoria (quella sola spuntata). */
export interface BonificoDaAprire {
    /** La `chiave` di un `Bonifico`: `palazzo` o `gestione-<id>`. */
    chiave: string;
    /** L'id del promemoria della rata da spuntare da sola, o `null` per le rate di serie. */
    promemoria: number | null;
}

/**
 * Un bonifico della cifra unica (decisioni 1316, 1318, 1537 e 1611): le rate che si pagano con lo stesso bonifico sullo stesso conto, la cifra di serie
 * e la causale a pezzi. Le cifre le fa il server, in centesimi; la pagina somma solo `da_versare` delle rate spuntate. Il caso: Mario Rossi il
 * 20/01/2027, rata 1 dell'ordinaria (€ 120,00) e R3 del riscaldamento (€ 80,00) entro il 31/01 di serie, la F2 dei lavori (€ 250,00) da aggiungere:
 * `cifra` 20000, `numero_rate` 2, `entro` `2027-01-31`.
 */
export interface Bonifico {
    /** `palazzo`, o `gestione-<id>` per una gestione che si paga a parte: la stessa di `?bonifico=` e di `CosaDaFare.bonifico`. */
    chiave: string;
    /** Vero per una gestione che si paga a parte (badge «A parte», frase `portale.bonifico.a_parte_testo`). */
    a_parte: boolean;
    /** Il nome della gestione a parte; `null` per il palazzo. */
    gestione: string | null;
    /** Il conto su cui versare: quello della gestione a parte, o il conto del palazzo; `null` se lo studio non l'ha scelto o non ha un IBAN. */
    conto: ContoDelBonifico | null;
    /** Il prossimo giorno di scadenza con qualcosa da versare, `AAAA-MM-GG`; `null` se restano solo scadute (o niente). */
    entro: string | null;
    /** La cifra di serie: la somma di `da_versare` delle rate `di_serie`. Può essere 0 (tutto in verifica, o pagato dal credito). */
    cifra: number;
    /** Quante rate entrano nella cifra di serie. */
    numero_rate: number;
    /** La causale a pezzi, per rifarla in TypeScript quando la scelta cambia; `testo` è quella delle rate di serie. */
    causale: CausaleDelBonifico;
    /**
     * Le segnalazioni ancora in verifica fra le rate del bonifico, una per segnalazione: «Il bonifico di € 200,00 del 20/01 è in verifica». Una
     * segnalazione si dice una volta sola, nel primo bonifico in cui compare (prima il palazzo), con la cifra intera e tutte le sue rate.
     */
    in_verifica: SegnalazioneInVerifica[];
    /** Tutte le rate emesse con un resto, dalla scadenza più vecchia: quelle di serie, quelle in verifica o coperte, e quelle da aggiungere. */
    rate: RataDelBonifico[];
    /**
     * Le sigle delle rate di serie quando il credito le paga tutte e la cifra è € 0,00 (decisione 1614): «Non devi versare niente: il tuo credito paga la
     * rata 1.». Vuoto, o assente con i dati di prima, se c'è qualcosa da versare.
     */
    paga_il_credito?: string[];
}

/** Il conto di un bonifico. */
export interface ContoDelBonifico {
    intestatario: string;
    /** A gruppi di quattro, come si mostra e si copia. */
    iban: string;
    banca: string | null;
}

/**
 * La causale a pezzi. **La regola** (la stessa di `PosizioneDelPortale::testoDellaCausale()`, sempre in italiano): il nome, «int.» con gli interni delle
 * rate scelte uniti all'italiana («int. 8 e 12»; senza interni il pezzo non c'è), e «rata 1» o «rate 1 e R3» con le sigle delle rate scelte nel loro
 * ordine, separati da «, »: «Mario Rossi, int. 8 e 12, rate 1 e R3». Al massimo 140 caratteri: oltre, si tengono le prime sigle e le altre diventano
 * «e altre N» («e un'altra» se è una sola); se nemmeno la prima ci sta, si tronca a 140.
 */
export interface CausaleDelBonifico {
    /** Il nome della persona, come lo scrive lo studio. */
    nome: string;
    /** Gli interni di tutte le rate del bonifico, nell'ordine delle unità della persona: la pagina tiene quelli delle rate scelte (`RataDelBonifico.interni`). */
    interni: string[];
    /** Le sigle delle rate di serie, nel loro ordine. */
    sigle_di_serie: string[];
    /** La causale delle rate di serie, già fatta; `null` senza rate di serie. */
    testo: string | null;
}

/** Una segnalazione in verifica: la cifra segnalata, il giorno, quante rate. */
export interface SegnalazioneInVerifica {
    importo: number;
    /** `AAAA-MM-GG`, o `null` per una segnalazione di prima senza il giorno. */
    giorno: string | null;
    numero_rate: number;
    /** Rilievo V1: è la richiesta «Usa il credito», non un bonifico; «Hai chiesto allo studio di usare il credito per la rata 1». */
    credito?: boolean;
    /** Il credito chiesto insieme al bonifico: € 30,00 su due rate da € 94,95 segnalate con € 64,95. */
    dal_credito?: number;
    /** Le sigle delle rate della richiesta del credito («1», «R3»); vuoto per un bonifico. */
    rate?: string[];
}

/** Una rata nella finestra «Ho fatto il bonifico» e in «Da pagare adesso». Cifre in centesimi, del server. */
export interface RataDelBonifico {
    /** L'id del promemoria della rata: la chiave da mandare a `user.posizione.bonifico`. `null` senza promemoria: la rata non si segnala. */
    chiave: number | null;
    rata_id: number;
    /** «Rata 1 · Ordinaria 2027», «Rata R3 · Riscaldamento 2026-2027» (decisione 1503). */
    titolo: string;
    /** Il nome della rata da sola: «Rata 1», «Rata R3». */
    nome: string;
    /** Il nome del piano della rata. */
    gestione: string;
    gestione_id: number;
    /** `AAAA-MM-GG`, o `null`. */
    scadenza: string | null;
    scaduta: boolean;
    giorni_ritardo: number | null;
    /** Quanto resta della rata. */
    residuo: number;
    /** La parte già pagata dal credito degli anni prima (decisione 1537 (2)), già tolta dal dovuto. */
    dal_credito: number;
    /**
     * La parte che il credito della sua gestione paga adesso (decisione 1611 (2); il credito non passa da una gestione all'altra, 30.11): si dà alle rate
     * più vecchie della gestione, una volta per tutte, e non si sposta se la persona toglie una rata. «€ 120,00 · € 50,00 dal tuo credito».
     */
    dal_credito_ora: number;
    /** La parte già segnalata con un bonifico che lo studio non ha ancora registrato (Coda 1219): «€ 255,61 già segnalati: da versare € 52,79». */
    gia_segnalato?: number;
    /** Quanto va versato con il bonifico: `residuo − dal_credito_ora − gia_segnalato`. Può essere 0: la rata si segnala, e lo studio usa il credito. */
    da_versare: number;
    /** Le unità della persona con un resto sulla rata: «Int. 8 € 100,00 · Box 12 € 20,00». */
    unita: { nome: string; residuo: number }[];
    /** Gli interni della rata, per la causale: «8», «12». */
    interni: string[];
    /** Il pezzo della causale: «1», «R3», «F2», «situazione a inizio gestione». */
    sigla: string;
    /** Scaduta, o del prossimo giorno di scadenza. */
    nella_finestra: boolean;
    /** Spuntata di serie: nella finestra e segnalabile (con il promemoria, né in verifica né coperta). */
    di_serie: boolean;
    /** Il server accetterebbe adesso la segnalazione: ha un promemoria, non è in verifica né coperta né pagata. */
    segnalabile: boolean;
    /** Il credito della sua gestione la copre tutta (decisione 1536): «Coperta dal tuo credito», non entra nella cifra né si spunta. */
    coperta: boolean;
    segnalazione: StatoSegnalazione | null;
    /** Rilievo V1: la segnalazione è la richiesta «Usa il credito». */
    richiesta_del_credito?: boolean;
    /** Il motivo dello studio, per una segnalazione rifiutata («Da rivedere»); altrimenti `null`. */
    motivo: string | null;
}

/** Una rata di «Da pagare adesso»: scaduta, o la prossima da pagare. Cifre del server. */
export interface RataDaPagareAdesso {
    /** «rata-<id>». */
    id: string;
    /** Il nome della causale: «Rata 3» del piano principale, «Rata A3» di un altro piano. */
    titolo: string;
    /** Le unità con qualcosa da pagare su questa rata, già unite: «Interno 1A», «Interno 1A e 1B». */
    unita: string | null;
    /** Il piano: «Addebiti individuali – Gestione ordinaria 2026-2027». */
    gestione: string;
    scadenza: string | null;
    scaduta: boolean;
    /** I giorni di ritardo, solo per una scaduta. */
    giorni_ritardo: number | null;
    residuo: number;
    /** La parte della rata già pagata dal credito degli anni prima (decisione 1537 (2)): «€ 17,00 già scalati dal tuo credito». Opzionale per i dati di prima. */
    dal_credito?: number;
    segnalazione: StatoSegnalazione | null;
    promemoria: PromemoriaDellaRata | null;
    segnalabile: boolean;
    /** La cifra unica (1.13.0-beta.6): la parte che il credito della sua gestione paga adesso (vedi `RataDelBonifico.dal_credito_ora`). */
    dal_credito_ora?: number;
    /** La parte già segnalata con un bonifico ancora in verifica (vedi `RataDelBonifico.gia_segnalato`). */
    gia_segnalato?: number;
    /** Quanto va versato con il bonifico per questa rata. */
    da_versare?: number;
    /** Le unità con la loro cifra: «Int. 8 € 100,00 · Box 12 € 20,00». */
    spaccato?: { nome: string; residuo: number }[];
    /** Entra nella cifra di serie (segnalabile: con il promemoria, né in verifica né coperta). */
    di_serie?: boolean;
    /** Il credito della sua gestione la copre tutta (decisione 1536): «Coperta dal tuo credito», senza cifra da versare. */
    coperta?: boolean;
    /** L'id del promemoria della rata (`RataDelBonifico.chiave`), o `null`. */
    chiave?: number | null;
    /** Il motivo dello studio per una segnalazione rifiutata, o `null`. */
    motivo?: string | null;
    /** Rilievo V1: la segnalazione è la richiesta «Usa il credito». */
    richiesta_del_credito?: boolean;
}

/** «Da pagare adesso»: le rate, e le somme del badge e del piede fatte dal server. */
export interface DaPagareAdesso {
    rate: RataDaPagareAdesso[];
    /** Quante sono scadute, e quanto resta su quelle: il badge «3 scadute · € 1,09». */
    scadute: number;
    scaduto: number;
    /** «In tutto»: quanto resta su tutte le rate dell'elenco. */
    totale: number;
    /**
     * Il credito copre tutto l'elenco (`tutto`), una parte (`parte`), o nessun credito ne copre (`null`). Gestione per gestione (decisione 1554 (4)):
     * il credito di una gestione copre solo le rate della sua.
     */
    copre: 'tutto' | 'parte' | null;
    /** Il credito delle gestioni che hanno rate nell'elenco, per la frase del piede; 0 se non ne copre nessuna. */
    credito?: number;
    /** Il nome della gestione di quel credito, quando è una sola e la persona ne ha più d'una nel palazzo; altrimenti `null`. */
    gestione?: string | null;
    /** La cifra unica (1.13.0-beta.6): la cifra di serie del bonifico del palazzo (`Bonifico.cifra`), già sommata. */
    cifra?: number;
    /** Il prossimo giorno di scadenza della cifra, `AAAA-MM-GG`, o `null`. */
    entro?: string | null;
    /** Quante rate nella cifra di serie. */
    numero_rate?: number;
    /** Quanto del credito delle gestioni la cifra usa adesso: la somma di `dal_credito_ora` delle rate di serie. */
    dal_credito_ora?: number;
    /** Le segnalazioni in verifica del bonifico del palazzo: «Il bonifico di € 200,00 del 20/01 è in verifica: lo studio lo registra.» */
    in_verifica?: SegnalazioneInVerifica[];
    /** Le sigle delle rate che il credito paga tutte, con la cifra a € 0,00 (`Bonifico.paga_il_credito`). */
    paga_il_credito?: string[];
}

/** La differenza fra il versato dell'anno e il versato sulle rate (D9). */
export interface DifferenzaDelVersato {
    differenza: number;
    /** `anno`: l'anno ha versato di più (una parte non è su queste rate); `rate`: le rate contano anche versamenti di altri anni. */
    verso: 'anno' | 'rate';
    /** Su quante rate non ancora emesse è andata tutta la differenza; 0 se non è questo il motivo. */
    rate_non_emesse: number;
}

/** I numeri accanto alle voci del menu (elementi, non denaro). */
export interface ConteggiDelMenu {
    /** Le assemblee convocate che la persona non ha ancora aperto. */
    assemblee: number;
    /** I documenti nuovi. */
    documenti: number;
}

/** Le props della pagina «La mia posizione». */
export interface PaginaPosizione {
    /** Tutti i palazzi della persona: le voci del menu del palazzo. */
    palazzi: PalazzoDelPortale[];
    /** L'id del palazzo scelto; `null` solo senza palazzi. */
    scelto: number | null;
    /** Il dettaglio del palazzo scelto, se ha cifre da mostrare. */
    posizione: PosizioneDelPalazzo | null;
    /** I numeri del menu del portale, per il telaio. */
    conteggi: ConteggiDelMenu;
}

/** La prop `posizione` della dashboard del condòmino. Manca finché il server non la manda. */
export interface PosizioneNellaDashboard {
    palazzi: PalazzoDelPortale[];
}

/*
 * La Casa: la prima pagina del condòmino.
 */

/** Un'azione di una cosa da fare: o porta a una pagina (`href`), o apre la finestra della rata (`promemoria`). Mai tutte e due. */
export interface AzioneDaFare {
    /**
     * La chiave di traduzione: `portale.casa.azioni.*`, e per il bonifico `portale.rate.segnala`, le stesse parole della riga
     * della rata in «La mia posizione» («Ho fatto il bonifico»).
     */
    etichetta: string;
    /** Il pulsante nero: uno per cosa. */
    principale: boolean;
    href: string | null;
    promemoria: PromemoriaDellaRata | null;
}

/** Che cosa aspetta un gesto della persona: una rata da pagare, una delega da dare, una comunicazione da confermare, un verbale nuovo. */
export type TipoDaFare = 'rata' | 'delega' | 'conferma' | 'verbale';

/**
 * Lo stato di una cosa da fare, per il badge in cima alla card (compito 9, decisione 724): `scaduta` (una rata con la scadenza
 * passata), `da_rivedere` (una rata il cui bonifico segnalato lo studio non l'ha trovato), `da_pagare` (una rata non ancora
 * scaduta), `entro` (una delega, fino al giorno dell'assemblea), `da_confermare` (una comunicazione da confermare). Un verbale
 * nuovo non ha badge: `null`.
 */
export type StatoDellaCosaDaFare = 'scaduta' | 'da_rivedere' | 'da_pagare' | 'entro' | 'da_confermare';

/**
 * Una cosa da fare, in «Da fare per te». Le cose arrivano già nell'ordine in cui si mostrano: le rate dalla scadenza più vecchia,
 * poi le deleghe, le conferme e i verbali (decisione 724). L'ordine lo decide il server, la pagina lo mostra.
 */
export interface CosaDaFare {
    id: string;
    tipo: TipoDaFare;
    /** Il nome del palazzo, quando la persona ne ha più d'uno; altrimenti `null`. */
    palazzo: string | null;
    titolo: string;
    testo: string;
    /** Solo per una rata: quanto resta da pagare. */
    importo: number | null;
    /**
     * Solo per la voce di un bonifico con una parte già scaduta e una che scade il prossimo giorno (decisione 1672): le due cifre, in centesimi, e il
     * giorno, `AAAA-MM-GG`. «€ 240,00 già scaduti, € 60,00 entro il 05/01». `null`, o assente, quando la cifra è tutta scaduta o tutta da scadere.
     */
    spaccato?: { scaduto: number; resto: number; entro: string } | null;
    /** Lo stato del badge in cima alla card; `null` senza badge. */
    stato: StatoDellaCosaDaFare | null;
    /** Il giorno del badge, `AAAA-MM-GG`: la scadenza della rata, il giorno dell'assemblea per la delega; altrimenti `null`. */
    giorno: string | null;
    azioni: AzioneDaFare[];
    /**
     * Solo per la voce di un bonifico (1.13.0-beta.6, cifra unica: una voce per palazzo e una per gestione a parte): la `chiave` del `Bonifico`.
     * «Ho fatto il bonifico» porta a «La mia posizione» con `?bonifico=<chiave>`.
     */
    bonifico?: string;
}

/**
 * Una rata della persona nel palazzo scelto, nella linea del tempo di «La tua situazione» (compito 9, decisione 724: al posto del
 * grafico a barre). Le rate arrivano dalla prima scadenza dell'esercizio all'ultima.
 */
export interface RataNelGrafico {
    /** Il giorno della scadenza, «31/12». */
    etichetta: string;
    importo: number;
    stato: StatoRata;
    /** Centesimi già imputati dal server a questa rata, quando il dato è disponibile. */
    versato?: number;
    /** Il giorno del pagamento, `AAAA-MM-GG`, per una rata `pagata`; altrimenti `null`. */
    pagata_il: string | null;
    /** La scadenza è prima di oggi: «oggi» sulla linea sta dopo l'ultima rata passata. */
    passata: boolean;
    /** La scadenza intera, `AAAA-MM-GG`, per il titolo del cassetto (decisione 1533 (5)). Opzionale per i dati di prova di prima. */
    giorno?: string;
    /** Le rate del giorno, una per piano, per il cassetto del punto. Senza, il punto non si apre. */
    parti?: ParteDelPunto[];
    /** Coda 1147: tutte le rate del giorno pagate, e l'ultima chiusa col credito senza denaro: «pagata col credito il 20/12» (`portale.casa.linea.pagata_col_credito_il`). */
    pagata_col_credito?: boolean;
    /** Solo rate di gestioni che si pagano a parte (decisione 1611 (3)): il punto non è nella somma della linea della Casa. */
    a_parte?: boolean;
}

/** Una rata nel cassetto del punto della linea (decisione 1533 (5)). Cifre e stato del server. */
export interface ParteDelPunto {
    /** «rata-<id>». */
    id: string;
    /** Il nome della causale: «Rata 1» del piano principale, «Rata S1» di un altro piano. */
    titolo: string;
    /** L'unità, solo se la rata è di una unità sola: «Interno 1A». */
    unita: string | null;
    /** Il nome del piano, come lo scrive lo studio. */
    piano: string;
    importo: number;
    versato: number;
    residuo: number;
    /** La parte già pagata dal credito degli anni prima (decisione 1537 (2)); con l'importo a zero la rata è coperta. Opzionale per i dati di prima. */
    dal_credito?: number;
    stato: StatoRata;
    /** Il giorno del pagamento, `AAAA-MM-GG`, per una rata `pagata`; altrimenti `null`. */
    pagata_il: string | null;
    /** Da quanti giorni è scaduta, solo per una rata `scaduta`. */
    giorni_ritardo: number | null;
    /** Coda 1147: la rata è stata chiusa dal credito, senza denaro, il giorno di `pagata_il`. */
    pagata_col_credito?: boolean;
    /** La rata è di una gestione che si paga a parte (decisione 1611 (3)). */
    a_parte?: boolean;
}

/** La delega della persona per la prossima assemblea. */
export type DelegaNellaCasa = 'non_data' | 'data' | 'non_accettata';

/** La prossima assemblea del palazzo scelto, se lo studio l'ha messa nel portale. */
export interface AssembleaNellaCasa {
    /** «Assemblea ordinaria». */
    tipo: string;
    /** Il giorno, in due cifre: «15». */
    giorno: string;
    /** Il mese, in tre lettere maiuscole: «DIC». */
    mese: string;
    /** Il giorno della settimana, in tre lettere: «mar». */
    settimana: string;
    /** «Seconda convocazione alle 18:30 · sala condominiale». */
    dettaglio: string;
    /** «Convocazione per PEC del 20/11», o «Convocazione non ancora arrivata»: corta, su una riga con i pulsanti (decisione 1543). */
    convocazione: string | null;
    /** «8 punti, 3 con documenti». */
    punti: string;
    /** Giorni mancanti all'assemblea calcolati dal server, o `null`. */
    giorni_mancanti?: number | null;
    /** Tutti i punti dell'ordine del giorno: la card ne mostra tre, gli altri sono nel cassetto di «+ altri N punti» (decisione 1543). */
    punti_anteprima?: Array<{ numero: number; titolo: string; riservato?: boolean }>;
    /** Il giorno per il cassetto dell'ordine del giorno: «mercoledì 14/01». */
    quando?: string;
    /** Numero di eventuali ulteriori punti oltre l'anteprima. */
    altri_punti?: number;
    /** `null` quando la delega non si può dare. */
    delega: DelegaNellaCasa | null;
    /** Nome del delegato quando la delega è già data. */
    delega_delegato?: string | null;
    href: string | null;
    delega_href: string | null;
}

/** Il segno di ciò che la persona ha mandato e gli altri non vedono ancora: aspetta l'approvazione dello studio, o è approvato e non pubblicato. */
export type NonAncoraUscito = 'da_approvare' | 'bozza';

/** Una comunicazione della bacheca, nella Casa. */
export interface ComunicazioneNellaCasa {
    id: number;
    titolo: string;
    /** Estratto in testo semplice per la Casa, quando disponibile. */
    incipit?: string | null;
    mittente?: string | null;
    /** Giorno di pubblicazione `AAAA-MM-GG` per il formato relativo («ieri», «5 giorni fa», «il 15/11»). */
    giorno?: string | null;
    /** Data di pubblicazione già formattata per la Casa. */
    data?: string | null;
    /** Numero di allegati della comunicazione, quando disponibile. */
    allegati?: number | null;
    /** «Ieri · 2 allegati». */
    dettaglio: string;
    stato: 'da_confermare' | 'da_leggere' | 'letta';
    non_uscita?: NonAncoraUscito | null;
    href: string;
}

/** Una segnalazione della persona, nella Casa. */
export interface SegnalazioneNellaCasa {
    id: number;
    titolo: string;
    /** Estratto in testo semplice per la Casa, quando disponibile. */
    incipit?: string | null;
    mittente?: string | null;
    /** Giorno di invio `AAAA-MM-GG` per il formato relativo («ieri», «5 giorni fa», «il 10/11»). */
    giorno?: string | null;
    dettaglio: string;
    stato: 'aperta' | 'in_lavorazione' | 'chiusa';
    non_uscita?: NonAncoraUscito | null;
    href: string;
}

/** Una data dell'agenda, nella Casa. */
export interface DataNellaCasa {
    id: string;
    /** `AAAA-MM-GG`: la data intera, nel badge della riga (decisione 1528). */
    data?: string;
    tipo?: 'rata' | 'condominio';
    giorno: string;
    mese: string;
    settimana: string;
    titolo: string;
    dettaglio: string;
    href: string | null;
}

/** Un documento nuovo, nella Casa. */
export interface DocumentoNellaCasa {
    id: number;
    nome: string;
    /** «Regolamenti · 20/11». */
    dettaglio: string;
    /** Il tipo e il peso vanno nel badge della riga («PDF · 23 KB»), la cartella e il giorno sotto (decisione 1528). */
    tipo?: TipoDocumentoPortale;
    peso?: number;
    cartella?: string;
    /** `AAAA-MM-GG`. */
    caricato_il?: string;
    href: string;
    /** Il tuo documento non ancora uscito: il badge dice «Da approvare» o «Bozza» al posto del tipo (19/12/2026); `null` se è uscito. */
    stato?: StatoDelDocumentoPortale | null;
}

/** L'ultimo versamento della persona nel palazzo scelto: la riga «Ultimo versamento» di «La tua situazione». */
export interface UltimoVersamento {
    /** `AAAA-MM-GG`. */
    giorno: string;
    importo: number;
}

/**
 * Le props della Casa. «Da fare per te» raccoglie le cose di tutti i palazzi della persona; tutto il resto parla del
 * palazzo scelto. Un riquadro che arriva `null` non si mostra (lo studio non lo mostra, o la persona non ha il permesso);
 * un elenco vuoto si mostra con la sua frase.
 */
export interface PaginaCasa {
    /** «Buongiorno, Mario». */
    saluto: string;
    /** «Condominio Via Roma 12 · interno 4, scala B · proprietario». */
    sottotitolo: string;
    palazzi: PalazzoDelPortale[];
    /** L'id del palazzo scelto: di serie il primo. */
    scelto: number | null;
    da_fare: CosaDaFare[];
    /** Il palazzo scelto, con le sue cifre o il motivo per cui non ne ha. */
    situazione: PalazzoDelPortale | null;
    /** L'anno della gestione del palazzo scelto («2026», «2026/2027»), come in «La mia posizione»; `null` senza le rate. */
    anno: string | null;
    /** L'ultimo versamento registrato nel palazzo scelto, lo stesso di «La mia posizione»; `null` se non ce n'è. */
    ultimo_versamento: UltimoVersamento | null;
    rate_grafico: RataNelGrafico[];
    /** Il giorno di oggi, `AAAA-MM-GG`, per «oggi» sulla linea del tempo (compito 9). */
    oggi: string;
    prossima_assemblea: AssembleaNellaCasa | null;
    bacheca: ComunicazioneNellaCasa[] | null;
    segnalazioni: SegnalazioneNellaCasa[] | null;
    agenda: DataNellaCasa[] | null;
    documenti: DocumentoNellaCasa[] | null;
    /** I numeri delle quattro linguette della scheda (tappa 14, Casa G), contati dal server. */
    linguette: NumeriDelleLinguette;
    conteggi: ConteggiDelMenu;
}

/**
 * I numeri delle linguette della Casa (tappa 14, decisione 1521). Li conta il server, perché le righe arrivano troncate:
 * la bacheca le comunicazioni da leggere e da confermare, le segnalazioni le tue aperte o in lavorazione, l'agenda tutte
 * le date da oggi, i documenti quelli nuovi. `null` quando il riquadro è `null` (manca il permesso, decisione 1493): la
 * linguetta non c'è.
 */
export interface NumeriDelleLinguette {
    bacheca: number | null;
    segnalazioni: number | null;
    agenda: number | null;
    documenti: number | null;
}

/*
 * Le assemblee nel portale (compito 2): l'elenco, la pagina prima e dopo la riunione, la delega, il verbale e le delibere.
 * Tutto arriva dal gestionale: le date come `AAAA-MM-GG`, le ore come `HH:MM`, le frasi dei punti già pubbliche
 * (decisione 492 (5)), i numeri già contati. La pagina non decide chi vede che cosa: un riquadro che arriva `null` non si
 * mostra. Le assemblee in preparazione non arrivano mai.
 */

/** Lo stato di un'assemblea nel portale. `tenuta`: la riunione c'è stata, il verbale non è ancora nel portale; `chiusa`: il verbale è nel portale; `deserta`: non si è tenuta. */
export type StatoAssembleaNelPortale = 'convocata' | 'tenuta' | 'deserta' | 'chiusa' | 'annullata';

/** Gli stessi valori del modulo delle assemblee (`resources/js/types/assemblee.ts`). */
export type TipoAssembleaNelPortale = 'ordinaria' | 'straordinaria';
export type MezzoDellaConvocazione = 'pec' | 'raccomandata' | 'a_mano' | 'fax';
export type EsitoDelPunto = 'approvata' | 'approvata_con_modifiche' | 'respinta' | 'rinviata' | 'senza_voto';
/** L'esito di una delibera nella pagina dell'assemblea: quello del voto, o `annullata` e `revocata` quando dopo non vale più (allora l'esito di prima non si mostra). */
export type EsitoDellaDelibera = EsitoDelPunto | 'annullata' | 'revocata';
export type VotoDellaPersona = 'favorevole' | 'contrario' | 'astenuto';
export type StatoDelSeguitoNelPortale = 'eseguita' | 'in_corso' | 'da_eseguire';

/** Com'era la persona in sala, dal verbale registrato. */
export type PresenzaDellaPersona = 'in_sala' | 'in_collegamento' | 'per_delega' | 'assente';

/** Una convocazione: il giorno e l'ora. */
export interface Convocazione {
    /** `AAAA-MM-GG`. */
    giorno: string;
    /** `HH:MM`. */
    ora: string;
}

/** La convocazione della persona: come le è arrivato l'avviso. */
export interface ConvocazioneDellaPersona {
    mezzo: MezzoDellaConvocazione;
    /** Il giorno della spedizione, `AAAA-MM-GG`. */
    spedita: string;
    /** Il giorno della consegna, `AAAA-MM-GG`; `null` finché la consegna non è registrata. */
    consegnata_il: string | null;
    /** L'ora della consegna, `HH:MM`, quando il mezzo la dà (la PEC); altrimenti `null`. */
    consegnata_alle: string | null;
    /** «Scarica il tuo avviso»: solo il suo PDF, mai il fascicolo con gli indirizzi degli altri (decisione 640 (3)). Un file. */
    avviso_url: string | null;
}

/** Un documento unito all'avviso per un punto. */
export interface DocumentoDelPunto {
    id: number;
    /** «Rendiconto (PDF)». */
    nome: string;
    /** Il file. */
    url: string;
}

/** La segnalazione della persona da cui è nato un punto (la catena della Coda 739). */
export interface SegnalazioneDelPunto {
    id: number;
    titolo: string;
    /** Il giorno della segnalazione, `AAAA-MM-GG`. */
    giorno: string;
    /** La scheda della segnalazione: una pagina. */
    href: string;
}

/** Un punto dell'ordine del giorno, con la sua frase pubblica. */
export interface PuntoDellOrdineDelGiorno {
    numero: number;
    /** La frase pubblica del punto: mai il testo che può portare un nome (decisione 492 (5), Cass. 29323/2022). */
    titolo: string;
    /** Il titolo breve, per le caselle della finestra della delega: «Rendiconto». */
    breve: string;
    /** Vero quando la frase pubblica copre un testo riservato: la riga dice che i dettagli sono nell'avviso. */
    riservato: boolean;
    documenti: DocumentoDelPunto[];
    segnalazione: SegnalazioneDelPunto | null;
}

/** La delega della persona per un'assemblea convocata. */
export type StatoDellaDelega = 'non_data' | 'ricevuta' | 'non_accettata';

/** Come si firma la delega dal portale (decisione 681 (2)). */
export type FirmaDellaDelega = 'accesso' | 'mano';

/** Perché lo studio non ha accettato una delega: `quinto` è il limite dell'art. 67 c. 1. Mai chi rappresenta il delegato né quante deleghe ha. */
export type MotivoDellaDelegaNonAccettata = 'quinto' | 'altro';

/**
 * Perché la delega non si cambia più dal portale, e la frase che lo dice: `cominciata` (la sala è aperta), `passata` (il giorno è passato senza sala),
 * `spenta` (lo studio riceve le deleghe solo su carta), `annullata`, `deserta`, `tenuta`; `chiusa` per gli altri casi.
 */
export type PercheLaDelegaNonSiCambia = 'cominciata' | 'passata' | 'spenta' | 'annullata' | 'deserta' | 'tenuta' | 'chiusa';

export interface DelegaDellaPersona {
    stato: StatoDellaDelega;
    /** Si può dare, cambiare o revocare: fino all'apertura della sala. Dopo, la card lo dice e non ha pulsanti. */
    modificabile: boolean;
    /** Perché non è modificabile; `null` quando lo è. */
    chiusa: PercheLaDelegaNonSiCambia | null;
    /** Le firme che lo studio accetta per questa assemblea: di serie tutte e due, nell'ordine `accesso`, `mano`; solo `mano` con «Solo firmate a mano». */
    firme: FirmaDellaDelega[];
    /** Quando la persona l'ha mandata, `AAAA-MM-GG HH:MM`; `null` per `non_data`. */
    mandata_il: string | null;
    /** Il nome del delegato; `null` per `non_data`. */
    delegato: string | null;
    /** I numeri dei punti della delega; `null` vuol dire tutti i punti. */
    punti: number[] | null;
    firma: FirmaDellaDelega | null;
    /** Solo per `non_accettata`. */
    motivo: MotivoDellaDelegaNonAccettata | null;
    /** «Scarica la delega»: la delega mandata, come lo studio la conserva (il file caricato, o il PDF della firma con l'accesso). Un file. */
    delega_url: string | null;
    /** «Scarica da firmare»: la delega già intestata, da stampare e firmare a mano; `null` quando la delega non si dà più. Un file. */
    modulo_url: string | null;
    /** Al delegato è partita l'email con la delega. */
    email_al_delegato: boolean;
    /**
     * L'email non gli è partita (ha spento «Aggiornamento delega», decisione 1554 (2)) e il delegato la trova nel suo portale, in «Rappresenti anche»:
     * un condòmino con l'accesso che vede l'assemblea, con la delega valida e non da decidere dal presidente.
     */
    nel_portale_del_delegato: boolean;
    /** Dove si manda la delega (POST). */
    manda_url: string;
    /** Dove si revoca (DELETE); `null` quando non c'è niente da revocare. */
    revoca_url: string | null;
    /** Dove si cercano i condòmini del palazzo a cui dare la delega (GET, con `cerca`). */
    cerca_url: string;
}

/** Una delega che la persona ha ricevuto per l'assemblea: «Rappresenti anche». */
export interface DelegaRicevuta {
    id: number;
    /** Il nome di chi l'ha data. */
    delegante: string;
    /** «scala A», o `null`. */
    scala: string | null;
    /** `null` vuol dire tutti i punti. */
    punti: number[] | null;
    /** Da quando, `AAAA-MM-GG`. */
    dal: string;
    firma: FirmaDellaDelega;
    /** La delega da portare in sala. Un file. */
    delega_url: string | null;
}

/** Un condòmino a cui si può dare la delega, come lo restituisce la ricerca: il nome e la scala, niente altro; `email` dice se gli si può mandare la delega per email (senza l'indirizzo). */
export interface CondominoDelegabile {
    id: number;
    nome: string;
    scala: string | null;
    /** La delega gli parte per email: lo studio ha il suo indirizzo e, se ha l'accesso, la sua voce «Aggiornamento delega» è accesa (decisione 1554 (2)). */
    email: boolean;
}

/** «Per farti un'idea»: i millesimi di proprietà della persona e la sua situazione, la stessa di «La mia posizione». */
export interface PerFartiUnIdea {
    /** I millesimi, come numero: 38.5. */
    millesimi: number;
    /** Quanto resta da pagare, in centesimi; zero vuol dire in regola. */
    da_pagare: number;
}

/** Quanti c'erano, dal verbale. */
export interface PresentiInSala {
    condomini: number;
    /** I millesimi presenti o rappresentati: 712. */
    millesimi: number;
}

/** Un passo della strada dell'assemblea, nel piede di una scheda e nella pagina (tappa 15): «Convocata il 20/11 → Svolta → Verbale registrato». */
export interface PassoDellAssemblea {
    chiave: 'convocata' | 'svolta' | 'deserta' | 'annullata' | 'verbale';
    /** `AAAA-MM-GG` quando è fatto. */
    giorno: string | null;
    fatto: boolean;
}

/**
 * Com'è la persona nell'assemblea. Prima della riunione lo stato della delega (`non_data`, `delega`, `non_accettata`); dopo, com'era
 * dal verbale nel portale (`in_sala`, `in_collegamento`, `per_delega`, `assente`).
 */
export interface TuNellAssemblea {
    come: 'non_data' | 'delega' | 'non_accettata' | 'in_sala' | 'in_collegamento' | 'per_delega' | 'assente';
    delegato: string | null;
}

/** La copia registrata del verbale, pubblicata dallo studio nel portale (decisione 640 (3)). */
export interface VerbaleNelPortale {
    /** `AAAA-MM-GG`. */
    registrato_il: string;
    /** Il numero del registro dei verbali. */
    numero: string;
    /** L'impronta della copia, già accorciata: «3f9a…c21e». */
    impronta: string;
    /** Vero per chi è convocato solo per alcuni punti: la copia intera la chiede allo studio, e gli indirizzi sono `null`. */
    per_alcuni_punti: boolean;
    /** Il PDF da leggere, in una scheda nuova. Un file. */
    apri_url: string | null;
    /** Il PDF da salvare. Un file. */
    scarica_url: string | null;
}

/** Un punto dopo la riunione: l'esito e il voto della persona. */
export interface DeliberaDelPunto {
    numero: number;
    titolo: string;
    esito: EsitoDellaDelibera;
    /** Il voto della persona, o del suo delegato con `per_delega`, letto dal verbale; `null` se non c'era o il punto non si è votato. */
    voto: VotoDellaPersona | null;
    per_delega: boolean;
    /** Vero quando la persona (o il delegato) non c'era al voto di questo punto. */
    assente: boolean;
    /** L'esito in breve, dal verbale: «incaricata Serramenti Marino». */
    nota: string | null;
    segnalazione: SegnalazioneDelPunto | null;
}

/** Com'era la persona, dal verbale registrato. */
export interface ComeCEri {
    presenza: PresenzaDellaPersona;
    /** L'ora d'ingresso, `HH:MM`, per `in_sala` e `in_collegamento`. */
    dalle: string | null;
    /** Il nome del delegato, per `per_delega`. */
    delegato: string | null;
    /** I punti votati nell'assemblea, e a quanti c'era la persona (o il suo delegato). */
    punti_votati: number;
    punti_presente: number;
}

/** Che cosa ha fatto lo studio con una delibera (il passo 6 dell'assemblea), con la frase pubblica del punto. */
export interface SeguitoDellaDelibera {
    /** Il numero del punto. */
    punto: number;
    /** «Il portone». */
    titolo: string;
    /** «Lavori ordinati il 10/01 a Serramenti Marino». */
    testo: string;
    stato: StatoDelSeguitoNelPortale;
}

/** Un'assemblea, per la sua pagina nel portale. */
export interface AssembleaNelPortale {
    id: number;
    tipo: TipoAssembleaNelPortale;
    stato: StatoAssembleaNelPortale;
    /** Il giorno dell'assemblea, quello della seconda convocazione: `AAAA-MM-GG`. */
    giorno: string;
    /** La prima convocazione; `null` se l'avviso non la porta. */
    prima: Convocazione | null;
    seconda: Convocazione | null;
    /** «sala condominiale, Via Roma 12»; `null` se l'avviso non lo dice. */
    luogo: string | null;
    /** In quale convocazione si è tenuta; `null` prima della riunione. */
    tenuta_in: 'prima' | 'seconda' | null;
    /** Per un'assemblea annullata, il giorno dell'annullamento. */
    annullata_il: string | null;
    /** La convocazione della persona; `null` se lo studio non ha registrato l'invio. */
    convocazione: ConvocazioneDellaPersona | null;
    punti: PuntoDellOrdineDelGiorno[];
    /** «Tutti i documenti»: i documenti dei punti in un file solo. */
    documenti_url: string | null;
    /** «Nel mio calendario»: l'appuntamento per il telefono, un file `.ics`. */
    calendario_url: string | null;
    /** `null` quando la delega dal portale è spenta per questa assemblea. */
    delega: DelegaDellaPersona | null;
    deleghe_ricevute: DelegaRicevuta[];
    idea: PerFartiUnIdea | null;
    /** Dopo la riunione. */
    presenti: PresentiInSala | null;
    passi: PassoDellAssemblea[];
    /** Com'è la persona; `null` quando la delega dal portale è spenta e non c'è una sua delega. */
    tu: TuNellAssemblea | null;
    verbale: VerbaleNelPortale | null;
    delibere: DeliberaDelPunto[] | null;
    come_c_eri: ComeCEri | null;
    seguito: SeguitoDellaDelibera[];
}

/** Le props della pagina di un'assemblea. */
export interface PaginaAssemblea {
    assemblea: AssembleaNelPortale;
    /** Il nome del palazzo: per il telaio e per la finestra della delega. */
    palazzo: string;
    /** «Assemblee»: l'elenco del palazzo, una pagina (un `href` porta a una pagina; un `_url` è un file o l'indirizzo di una richiesta). */
    elenco_href: string;
    /** Vero quando si arriva da «Dai la delega» di un'altra pagina: la finestra si apre da sola, una volta. */
    apri_la_delega: boolean;
    /** Il giorno del server, `AAAA-MM-GG`. */
    oggi: string;
    conteggi: ConteggiDelMenu;
}

/** Le caselle dell'elenco: «In arrivo · Chiuse · Tutte» (di serie «Tutte»). */
export type FiltroDelleAssemblee = 'in_arrivo' | 'chiuse' | 'tutte';
export type OrdineDelleAssemblee = 'recenti' | 'vecchie';

export interface FiltriDelleAssemblee {
    filtro: FiltroDelleAssemblee;
    cerca: string;
    ordine: OrdineDelleAssemblee;
}

/** Una convocazione con il giorno e l'ora (come `Convocazione`): la prima e la seconda dell'elenco. */
export type ConvocazioneConLuogo = Convocazione;

/** Un'assemblea convocata e aperta, in testa all'elenco: «In arrivo». */
export interface AssembleaInArrivo {
    id: number;
    tipo: TipoAssembleaNelPortale;
    stato: 'convocata';
    /** Il giorno della riunione (la seconda, se c'è). */
    giorno: string;
    prima: ConvocazioneConLuogo | null;
    seconda: ConvocazioneConLuogo | null;
    luogo: string | null;
    /** Come le è arrivato l'avviso; `null` se lo studio non ha registrato l'invio. */
    convocazione: ConvocazioneDellaPersona | null;
    punti: PuntoDellOrdineDelGiorno[];
    passi: PassoDellAssemblea[];
    /** `null` quando la delega dal portale è spenta e non c'è una delega. */
    tu: TuNellAssemblea | null;
    puo_delegare: boolean;
    href: string;
    /** La pagina con la finestra della delega aperta: `href` + `?delega=1` quando `puo_delegare`. */
    delega_href: string | null;
}

/** Una riga dell'elenco delle altre assemblee. */
export interface AssembleaNellElenco {
    id: number;
    tipo: TipoAssembleaNelPortale;
    stato: StatoAssembleaNelPortale;
    giorno: string;
    /** Quanti punti vede la persona. */
    punti: number;
    tenuta_in: 'prima' | 'seconda' | null;
    /** Vero quando la prima convocazione è andata deserta. */
    prima_deserta: boolean;
    passi: PassoDellAssemblea[];
    /** Solo con il verbale nel portale (stato `chiusa`). */
    tu: TuNellAssemblea | null;
    href: string;
}

export interface AnnoDellElenco {
    /** «2026». */
    anno: string;
    assemblee: AssembleaNellElenco[];
}

/** Le props dell'elenco «Assemblee». */
export interface PaginaAssemblee {
    palazzi: PalazzoDelPortale[];
    /** L'id del palazzo scelto: di serie il primo. */
    scelto: number | null;
    /** Il nome del palazzo scelto. */
    palazzo: string | null;
    filtri: FiltriDelleAssemblee;
    /** Contati con la ricerca; `tutte` = `in_arrivo` + `chiuse`. */
    numeri: { in_arrivo: number; chiuse: number; tutte: number };
    /** In testa, aperte, dalla più vicina; vuoto con la casella «Chiuse». */
    in_arrivo: AssembleaInArrivo[];
    /** Le altre, per anno; vuoto con la casella «In arrivo». */
    anni: AnnoDellElenco[];
    /** Il giorno del server, `AAAA-MM-GG`. */
    oggi: string;
    conteggi: ConteggiDelMenu;
}

/*
 * Le segnalazioni nel portale (compito 2 la strada, compito 5 tutto il resto): l'elenco «Le tue / Del palazzo», la scheda
 * con quello che è stato scritto, le foto, i commenti, «A che punto è» e «Com'è andata», la finestra «Nuova segnalazione».
 * Lo stato lo decide lo studio: il condòmino non lo sceglie mai, e nemmeno la priorità (decisione 700 (2)); dice solo se è
 * urgente. Le segnalazioni degli altri arrivano solo se sono visibili a tutto il palazzo, con il solo nome di chi le ha
 * fatte, e solo se lo studio lo mostra (`autore` nullo altrimenti).
 */

/** Lo stato di una segnalazione, deciso dallo studio. «Risolta» è `chiusa`. */
export type StatoDellaSegnalazione = 'aperta' | 'in_lavorazione' | 'chiusa';

/**
 * La priorità di una segnalazione, decisa dallo studio (gli stessi valori di oggi). Il condòmino la vede e non la sceglie: nella
 * finestra c'è solo «È urgente?» (decisioni 700 (2) e 706).
 */
export type PrioritaDellaSegnalazione = 'bassa' | 'media' | 'alta' | 'urgente';

export type TappaDellaSegnalazioneTipo = 'segnalata' | 'presa_in_carico' | 'portata_in_assemblea' | 'deliberata' | 'lavori_ordinati' | 'chiusa';

export interface TappaDellaSegnalazione {
    tipo: TappaDellaSegnalazioneTipo;
    /** `AAAA-MM-GG`. */
    giorno: string;
    /** Il mese in tre lettere minuscole, «nov». */
    mese: string;
    /** Solo per `segnalata`: quante foto. */
    foto: number | null;
    /** Per `portata_in_assemblea` e `deliberata`: il numero del punto. */
    punto: number | null;
    /** Per `portata_in_assemblea`: l'assemblea. */
    assemblea: { tipo: TipoAssembleaNelPortale; giorno: string; href: string } | null;
    /** Per `deliberata`. */
    esito: EsitoDelPunto | null;
    /** «incaricata Serramenti Marino». */
    nota: string | null;
}

/**
 * «Dove»: le parti del palazzo, in un elenco fisso (decisione 700 (2)). È un dato nuovo: oggi la segnalazione ha solo il
 * titolo e il testo; il core lo aggiunge prima che le pagine passino ai dati veri. `casa_mia`: il problema viene dalle parti
 * comuni ma si vede in un appartamento (un'infiltrazione dal tetto). L'ordine dell'elenco è questo.
 */
export type DoveDellaSegnalazione = 'ingresso' | 'scale' | 'ascensore' | 'cortile' | 'tetto_facciata' | 'box_cantine' | 'casa_mia' | 'altro';

/**
 * Chi vede la segnalazione. `palazzo`: tutto il palazzo (pubblicata e approvata); `palazzo_dopo`: la vedrà tutto il palazzo
 * quando lo studio l'avrà approvata (oggi una segnalazione pubblica del condòmino nasce «da approvare», se non ha il
 * permesso di pubblicare); `studio`: solo lo studio (e chi è collegato alla stessa unità), la «privata» di oggi.
 */
export type ChiVedeLaSegnalazione = 'palazzo' | 'palazzo_dopo' | 'studio';

/**
 * La data dell'intervento, quando lo studio l'ha fissata (Coda 639: la scrive l'amministratore sulla segnalazione, con chi
 * interviene). Finché la Coda 639 non c'è, il server manda `null`.
 */
export interface InterventoFissato {
    /** `AAAA-MM-GG`. */
    giorno: string;
    /** `HH:MM`, o `null` se lo studio non l'ha scritta. */
    ora: string | null;
    /** Chi interviene, come lo scrive lo studio: «l'idraulico», «Serramenti Marino»; `null` se non l'ha scritto. */
    chi: string | null;
}

/** Una riga dell'elenco delle segnalazioni. */
export interface SegnalazioneNellElenco {
    id: number;
    titolo: string;
    incipit?: string | null;
    mittente?: string | null;
    stato: StatoDellaSegnalazione;
    non_uscita?: NonAncoraUscito | null;
    priorita: PrioritaDellaSegnalazione;
    /** Il giorno in cui è stata fatta, `AAAA-MM-GG`. */
    giorno: string;
    /** L'ultimo giorno in cui è cambiato qualcosa (una tappa, un commento pubblicato, una foto), `AAAA-MM-GG`. */
    aggiornata: string;
    dove: DoveDellaSegnalazione | null;
    /** Il posto scritto a parole con «Altro» (decisione 1601); `null` con le altre parti o senza testo. */
    dove_altro?: string | null;
    /** Quante foto (e PDF) vede la persona. */
    foto: number;
    /** Quanti commenti pubblicati. */
    commenti: number;
    /** Il nome di chi l'ha fatta, per le segnalazioni degli altri; `null` per le tue, o se lo studio non lo mostra. */
    autore: string | null;
    /** L'ultima tappa della strada (la stessa dell'ultima riga di «Com'è andata»). */
    ultima_tappa: TappaDellaSegnalazione;
    /** I passi del piede della scheda (tappa 14); senza, la pagina li disegna dallo stato. */
    passi?: PassiDellaSegnalazione;
    intervento: InterventoFissato | null;
    /** La scheda: una pagina. */
    href: string;
}

/**
 * I passi del piede (tappa 14, decisione 1488): i giorni della presa in carico e della chiusura dalle colonne nuove, `null` per quelle di prima;
 * l'ultimo punto d'assemblea che ne ha parlato, con l'esito della delibera se c'è.
 */
export interface PassiDellaSegnalazione {
    presa_in_carico: string | null;
    chiusa: string | null;
    assemblea: { punto: number; esito: EsitoDelPunto | null } | null;
}

/** Le due schede dell'elenco: le tue, e quelle degli altri visibili a tutto il palazzo. */
export type SchedaDelleSegnalazioni = 'tue' | 'palazzo';

/** Le caselle dello stato (tappa 14): `aperte` solo le aperte, `in_lavorazione`, `risolte`, `tutte`. */
export type FiltroDelloStato = 'tutte' | 'aperte' | 'in_lavorazione' | 'risolte';

export type OrdineDelleSegnalazioni = 'recenti' | 'vecchie';

/** I filtri di adesso, come il server li ha applicati. */
export interface FiltriDelleSegnalazioni {
    scheda: SchedaDelleSegnalazioni;
    stato: FiltroDelloStato;
    /** Il testo cercato nel titolo e nella descrizione; `''` senza ricerca. */
    cerca: string;
    /** Per giorno della segnalazione; senza, `recenti`. */
    ordine?: OrdineDelleSegnalazioni;
}

/** I numeri accanto alle schede e nelle caselle, contati dal server con la ricerca di adesso. */
export interface NumeriDelleSegnalazioni {
    /** Le tue, in ogni stato. */
    tue: number;
    /** Quelle del palazzo, in ogni stato. */
    palazzo: number;
    /** Le caselle, della scheda scelta: tutte, solo le aperte, in lavorazione, risolte. */
    tutte: number;
    aperte: number;
    in_lavorazione: number;
    risolte: number;
}

/**
 * Ciò che serve alla finestra «Nuova segnalazione», per il palazzo scelto. `null` quando la persona non può farne (il
 * permesso), e allora «Nuova segnalazione» non c'è.
 */
export interface NuovaSegnalazione {
    /** L'indirizzo a cui «Manda la segnalazione» manda `SegnalazioneDaMandare`: una richiesta. */
    manda_url: string;
    /** «Condominio Via Roma 12»: la riga sotto il titolo della finestra. */
    palazzo: string;
    /** Quante foto o PDF si possono mandare insieme (le impostazioni degli allegati dello studio). */
    massimo_foto: number;
    /** Vero quando una segnalazione per tutto il palazzo va approvata dallo studio prima che gli altri la vedano. */
    approvazione: boolean;
}

/** Ciò che la finestra «Nuova segnalazione» manda a `manda_url`. Senza foto la chiave `allegati` non si manda. */
export interface SegnalazioneDaMandare {
    titolo: string;
    descrizione: string;
    dove: DoveDellaSegnalazione;
    /** Con «Altro»: dove, a parole (obbligatorio, al massimo 60 caratteri); con le altre parti non si manda. */
    dove_altro?: string;
    /** «È urgente?»: diventa la priorità alta, e lo studio la può cambiare. */
    urgente: boolean;
    /** «Chi la vede»: vero = tutto il palazzo, falso = solo lo studio. */
    pubblica: boolean;
    /** Le foto e i PDF, nell'ordine in cui sono stati scelti (lo stesso nome del campo degli allegati di oggi). */
    allegati: File[];
}

/** Le props dell'elenco delle segnalazioni. */
export interface PaginaSegnalazioni {
    palazzi: PalazzoDelPortale[];
    /** L'id del palazzo scelto: di serie il primo. */
    scelto: number | null;
    /** Il nome del palazzo scelto, per il sottotitolo e il telaio. */
    palazzo: string | null;
    filtri: FiltriDelleSegnalazioni;
    numeri: NumeriDelleSegnalazioni;
    /** Le righe della scheda e del filtro di adesso, dalla più aggiornata. */
    segnalazioni: SegnalazioneNellElenco[];
    nuova: NuovaSegnalazione | null;
    /** Vero quando si arriva da «Nuova» di un'altra pagina (la Casa): la finestra è già aperta. */
    apri_la_nuova: boolean;
    /**
     * Compito 7: la segnalazione già scritta con cui la finestra si apre, quando si arriva da «Chiedi una correzione» del
     * profilo (con `apri_la_nuova` vero); `null` altrimenti.
     */
    gia_scritta: SegnalazioneGiaScritta | null;
    /** Il giorno del server, `AAAA-MM-GG`: «oggi» nella colonna «Aggiornata». */
    oggi: string;
    conteggi: ConteggiDelMenu;
}

/** Una foto (o un PDF) della segnalazione. */
export interface FotoDellaSegnalazione {
    id: number;
    /** Il nome del file, «portone.jpg». */
    nome: string;
    tipo: 'immagine' | 'pdf';
    /** L'immagine piccola da mostrare; `null` per un PDF. Un file. */
    anteprima_url: string | null;
    /** Il file intero, che si apre in una scheda nuova. Un file. */
    apri_url: string;
    /** Lo stesso file da scaricare, per «Scarica» nel visore delle foto (decisione 1534). Opzionale per i dati di prova di prima. */
    scarica_url?: string;
    /** Vero quando l'ha caricata la persona e lo studio non l'ha ancora approvata: la vede solo lei. */
    in_attesa: boolean;
    /** Vero quando l'ha caricata la persona: «lo hai aggiunto il …» (giro di correzioni 1, decisione 703). */
    tua: boolean;
    /** Il giorno in cui è stata caricata, `AAAA-MM-GG`. */
    caricata_il: string;
    /** Caricata da chi lavora nello studio: si scrive «Lo studio», mai il nome (decisione 1534). Opzionale per i dati di prova di prima. */
    dallo_studio?: boolean;
    /** Il peso in byte. */
    peso?: number;
    /** «Elimina»: l'indirizzo della richiesta, per i tuoi file quando lo studio te lo permette; altrimenti `null`. Non si rinominano (decisione 702). */
    elimina_url: string | null;
}

/** Un commento della segnalazione. Degli altri condòmini arrivano solo il nome e la scala (le risorse del portale di oggi). */
export interface CommentoDellaSegnalazione {
    id: number;
    /** Vero per un commento dello studio: si mostra «Lo studio», mai il nome di chi lavora nello studio. */
    dallo_studio: boolean;
    /** Il nome di chi l'ha scritto; `null` per lo studio. */
    autore: string | null;
    /** «scala A», o `null`. */
    scala: string | null;
    /** `AAAA-MM-GG`. */
    giorno: string;
    testo: string;
    /** Vero quando l'ha scritto la persona. */
    tuo: boolean;
    /** Vero per un tuo commento che lo studio non ha ancora pubblicato (i commenti moderati): lo vedi solo tu. */
    in_attesa: boolean;
    /** «Elimina»: l'indirizzo della richiesta, per i tuoi commenti quando lo puoi fare; altrimenti `null`. */
    elimina_url: string | null;
    /**
     * «Modifica»: l'indirizzo della richiesta (`{ corpo }`, come `user.commenti.update`), per i tuoi commenti quando hai il permesso
     * «Modifica propri commenti segnalazioni» (decisione 702: di serie il ruolo dei condòmini ce l'ha); altrimenti `null`.
     */
    modifica_url: string | null;
}

/** I commenti della segnalazione e se se ne possono scrivere. */
export interface CommentiDellaSegnalazione {
    /** Dal più vecchio: i pubblicati, e i tuoi in attesa. */
    elenco: CommentoDellaSegnalazione[];
    /** L'indirizzo a cui «Manda» manda `{ corpo }`: una richiesta. `null` quando non si può commentare. */
    manda_url: string | null;
    /** Vero quando lo studio ha chiuso i commenti: al posto del modulo la frase «chiusi». */
    chiusi: boolean;
    /** Vero quando lo studio legge i commenti prima di pubblicarli: sotto il modulo la riga che lo dice. */
    moderati: boolean;
}

/**
 * «Aggiungi foto o documenti» (e «Scatta una foto» sugli schermi a tocco), in fondo a «Che cosa succede» (decisione 703): dove si
 * mandano i file (`{ allegati: File[] }`), quanti se ne possono ancora mandare e quanto possono pesare.
 */
export interface AggiungiFoto {
    /** Una richiesta. */
    carica_url: string;
    /** Più di zero: con zero il server manda `null` al posto di tutto il riquadro. */
    rimaste: number;
    /** Il peso massimo di un file, come lo scrivono le impostazioni degli allegati: «10 MB». */
    limite: string;
    /** Lo stesso in byte, e le estensioni accettate senza il punto (Coda 1238). Assenti nei dati di prima: allora decide solo il server. */
    limite_byte?: number;
    formati?: string[];
}

/** Il prossimo passo che lo studio ha fissato: l'assemblea in cui la porta, o l'intervento. */
export interface ProssimoPasso {
    tipo: 'assemblea' | 'intervento';
    /** `AAAA-MM-GG`. */
    giorno: string;
    /** `HH:MM` per l'intervento, se c'è; `null` per l'assemblea. */
    ora: string | null;
}

export interface SegnalazioneNelPortale {
    id: number;
    titolo: string;
    stato: StatoDellaSegnalazione;
    priorita: PrioritaDellaSegnalazione;
    /** Il giorno della segnalazione, `AAAA-MM-GG`. */
    giorno: string;
    /** Vero quando l'ha fatta la persona: «Segnalata da te». */
    tua: boolean;
    /** Il nome di chi l'ha fatta, per una segnalazione degli altri; `null` per le tue, o se lo studio non lo mostra. */
    autore: string | null;
    dove: DoveDellaSegnalazione | null;
    /** Il posto scritto a parole con «Altro» (decisione 1601); `null` con le altre parti o senza testo. */
    dove_altro?: string | null;
    non_uscita?: NonAncoraUscito | null;
    chi_la_vede: ChiVedeLaSegnalazione;
    /** Quello che è stato scritto, com'è (a capo compresi). */
    descrizione: string;
    foto: FotoDellaSegnalazione[];
    /** `null` quando non si possono aggiungere foto (il permesso, o il massimo raggiunto). */
    aggiungi_foto: AggiungiFoto | null;
    /** `null` quando la persona non vede i commenti di questa segnalazione. */
    commenti: CommentiDellaSegnalazione | null;
    /** «Seguita da»: il nome di chi la segue nello studio, solo se lo studio lo mostra nel portale (Coda 591); altrimenti `null`. */
    seguita_da: string | null;
    prossimo: ProssimoPasso | null;
    /** Dalla più vecchia. */
    tappe: TappaDellaSegnalazione[];
    /** «Modifica»: la pagina di oggi, solo per chi ne ha il permesso (di serie il condòmino non ce l'ha); altrimenti `null`. */
    modifica_href: string | null;
}

/** Le props della scheda della segnalazione. */
export interface PaginaSegnalazione {
    segnalazione: SegnalazioneNelPortale;
    palazzo: string;
    /** «Segnalazioni»: l'elenco del palazzo, nella scheda da cui viene la segnalazione. Una pagina. */
    elenco_href: string;
    /** Il giorno del server, `AAAA-MM-GG`: le date dei commenti e del prossimo passo senza l'anno, se è quello di oggi. */
    oggi: string;
    conteggi: ConteggiDelMenu;
}

/** Ciò che la finestra «Dai la delega» manda a `manda_url`. Con `firma` = `mano` c'è anche il file; altrimenti `file` è `null`. */
export interface DelegaDaMandare {
    a_chi: 'condomino' | 'altra';
    /** Per `condomino`: l'id restituito dalla ricerca. */
    condomino_id: number | null;
    /** Per `altra`. */
    nome: string | null;
    cognome: string | null;
    /** Per `altra`, facoltativa: l'email a cui mandare la delega. */
    email?: string | null;
    tutti_i_punti: boolean;
    /** Per `tutti_i_punti` falso: i numeri scelti, in ordine. */
    punti: number[];
    firma: FirmaDellaDelega;
    file: File | null;
}

/*
 * Il profilo, gli avvisi per email e la pagina per chi non è ancora collegato (compito 7). Tre schede della persona («Il mio
 * profilo», «Password e accesso», «Avvisi per email») e la pagina di benvenuto. Tutto arriva dal gestionale: gli indirizzi
 * dall'anagrafica, il mezzo delle convocazioni dal modulo delle assemblee, i millesimi dalla tabella di proprietà, l'ultimo
 * accesso da `users.last_login_at`. Le date come `AAAA-MM-GG`, l'ultimo accesso come `AAAA-MM-GG HH:MM` all'ora italiana.
 */

/** Le tre schede del profilo, come pagine (`href`). */
export interface SchedeDelProfilo {
    profilo: string;
    accesso: string;
    avvisi: string;
}

/** Un palazzo della persona, con la sua qualifica: «Proprietario nel Condominio Via Roma 12». */
export interface QualificaNelPalazzo {
    /** «Proprietario», «Inquilino»…, come `PalazzoDelPortale.qualifica`; `null` se manca. */
    qualifica: string | null;
    /** «Condominio Via Roma 12». */
    palazzo: string;
}

/** La persona in testa alle tre schede. Il profilo parla della persona, non di un palazzo: non c'è la scelta del palazzo. */
export interface PersonaDelProfilo {
    /** «Mario Rossi»: il nome dell'account. */
    nome: string;
    /** I suoi palazzi, nell'ordine della Casa; vuoto se non ne ha ancora. */
    palazzi: QualificaNelPalazzo[];
    /** Il giorno in cui l'account è nato: «nel portale dal marzo 2025». */
    nel_portale_dal: string;
}

/** Le convocazioni delle assemblee: il mezzo con cui lo studio convoca la persona (art. 66 c. 3 disp. att.). */
export interface ConvocazioniDellaPersona {
    /** `null` se lo studio non ha un mezzo per la persona: niente PEC, niente indirizzo, nessuna scelta (decisione 1476, «Nessun mezzo»). */
    mezzo: MezzoDellaConvocazione | null;
    /** La PEC per `pec`, l'indirizzo di casa per `raccomandata`; `null` per `a_mano` e `fax`, o se manca. */
    indirizzo: string | null;
}

/** «Come ti raggiunge lo studio»: gli indirizzi che lo studio usa per la persona, dai suoi dati nel condominio. */
export interface ComeTiRaggiunge {
    convocazioni: ConvocazioniDellaPersona;
    /** Gli avvisi delle rate e le ricevute: l'email dell'anagrafica; `null` se lo studio non ne ha una. */
    rate: string | null;
    /** Il portale e i suoi avvisi: l'email con cui la persona entra. */
    portale: string;
    /**
     * «Chiedi una correzione»: la pagina delle segnalazioni con la finestra «Nuova segnalazione» già aperta e già scritta, solo
     * per lo studio (decisione 700 (4)), nel primo palazzo in cui la persona può fare segnalazioni. Una pagina. `null` quando
     * non ne può fare in nessuno.
     */
    correzione_href: string | null;
}

/** Un'unità a nome della persona. */
export interface UnitaNelProfilo {
    id: number;
    /** «Interno 4, scala B», «Box 2». */
    nome: string;
    /** «abitazione · secondo piano»: il tipo e il piano, già scritti; `null` se mancano. */
    descrizione: string | null;
    /** «Proprietario», «Usufruttuario», «Inquilino»: la qualifica su questa unità; `null` se manca. */
    qualifica: string | null;
    /** I millesimi della tabella di proprietà (`38.5`); `null` se l'unità non è nella tabella. */
    millesimi: number | null;
    /**
     * La quota sul totale della tabella, in percento e già calcolata dal server (`3.85` per 38,50 millesimi su 1.000): la
     * larghezza della barra. `null` con `millesimi` nullo.
     */
    quota: number | null;
}

/** «La tua casa nel condominio», un palazzo: le sue unità e il piede con le cifre. */
export interface CasaNelProfilo {
    /** Il palazzo con le sue cifre, lo stesso della Casa: il titolo della riga (con più palazzi) e il piede. */
    palazzo: PalazzoDelPortale;
    /** Le unità a nome della persona in quel palazzo; almeno una. */
    unita: UnitaNelProfilo[];
    /** «La mia posizione» di quel palazzo: una pagina; `null` finché la pagina non c'è, e il collegamento non si disegna. */
    posizione_href: string | null;
}

/** «Per entrare»: il nome e l'email dell'account. */
export interface PerEntrare {
    nome: string;
    email: string;
    /** «Salva»: l'indirizzo della richiesta, che riceve `DatiPerEntrare` (i campi di `profile.update` di oggi). */
    salva_url: string;
}

/** Ciò che «Salva» manda a `salva_url`. `current_password` solo quando l'email cambia. */
export interface DatiPerEntrare {
    name: string;
    email: string;
    current_password?: string;
}

/** «La sicurezza» del profilo. */
export interface SicurezzaDelProfilo {
    /** La verifica in due passaggi è attiva. */
    due_passaggi: boolean;
    /** L'ultimo accesso (`users.last_login_at`), `AAAA-MM-GG HH:MM` all'ora italiana; `null` se non è registrato. */
    ultimo_accesso: string | null;
    /** «Attiva i due passaggi»: «Password e accesso» con la finestra già aperta (compito 8). Una pagina. */
    due_passaggi_href: string;
}

/**
 * «Elimina l'account» (decisione 709): non elimina subito, manda una richiesta allo studio, che la trova nell'Action inbox e la
 * decide (elimina l'account, o risponde senza eliminarlo). Finché lo studio non decide, la persona vede la richiesta e la può
 * annullare.
 */
export interface RichiestaDiEliminazione {
    /** «Manda la richiesta»: l'indirizzo della richiesta, che riceve `password`. */
    manda_url: string;
    /** Il giorno della richiesta in attesa, `AAAA-MM-GG`; `null` se non ce n'è una. */
    chiesta_il: string | null;
    /** «Annulla la richiesta»: l'indirizzo della richiesta; `null` senza una richiesta in attesa. */
    annulla_url: string | null;
}

/** Quali dati anagrafici il condòmino chiede allo studio di correggere. */
export type CampoDaCorreggere = 'convocazioni' | 'rate' | 'indirizzo' | 'telefono' | 'anagrafica' | 'altro';

/** I dati inviati dal modulo dedicato «Chiedi una correzione» nel profilo. */
export interface CorrezioneDatiDaMandare {
    campi: CampoDaCorreggere[];
    condominio_id: number | null;
    nuova_pec: string | null;
    nuova_email_rate: string | null;
    nuovo_telefono: string | null;
    nota: string | null;
}

/** Una richiesta di correzione dei dati già aperta in attesa di verifica dello studio. */
export interface RichiestaDiCorrezioneAperta {
    /** `AAAA-MM-GG`. */
    chiesta_il: string;
    campi: CampoDaCorreggere[];
    palazzo: string | null;
    riepilogo: string | null;
    annulla_url: string | null;
}

/** Stato della richiesta di correzione dei dati anagrafici dal profilo. */
export interface RichiestaDiCorrezioneDati {
    manda_url: string;
    aperta: RichiestaDiCorrezioneAperta | null;
    /** Vero nell'anteprima locale finché email e compito Action Inbox reali non sono collegati. */
    simulazione?: boolean;
}

/** Le props della scheda «Il mio profilo» (bozza del profilo, scene 1 e 5). */
export interface PaginaProfilo {
    persona: PersonaDelProfilo;
    schede: SchedeDelProfilo;
    raggiunge: ComeTiRaggiunge;
    /** Un elemento per palazzo, nell'ordine di `persona.palazzi`; vuoto quando la persona non ha unità. */
    casa: CasaNelProfilo[];
    per_entrare: PerEntrare;
    sicurezza: SicurezzaDelProfilo;
    /**
     * «Elimina l'account»: la richiesta allo studio (decisione 709), al posto dell'eliminazione subito. `null` per chi ha il pannello dello studio
     * (decisione 1483): la richiesta è solo dei condòmini, e «I tuoi dati» non si mostra.
     */
    eliminazione: RichiestaDiEliminazione | null;
    /** Modulo dedicato «Chiedi una correzione dei dati»: opzionale per compatibilità con i dati di prova precedenti. */
    correzione?: RichiestaDiCorrezioneDati | null;
    /** Il giorno del server, `AAAA-MM-GG`: «oggi alle 18:12». */
    oggi: string;
    conteggi: ConteggiDelMenu;
}

/**
 * La verifica in due passaggi, nella scheda «Password e accesso» (compito 8, decisione 716): si attiva, si cambiano i codici di
 * recupero e si disattiva in una finestra, senza uscire dal portale. Le richieste rispondono in JSON e le manda, sola,
 * `lib/portale/duePassaggi.ts`. Quando la password non è più recente, ogni richiesta che la vuole risponde 423 (come
 * `ConfermaPasswordRecente` di oggi): la finestra torna al passo della password.
 */
export interface DuePassaggi {
    attiva: boolean;
    /** Il giorno in cui sono stati attivati (`two_factor_confirmed_at`), `AAAA-MM-GG`; `null` se non sono attivi. */
    attiva_dal: string | null;
    /** Quanti codici di recupero restano: il numero, mai i codici; 0 senza la verifica. */
    codici_rimasti: number;
    /** La password è stata confermata da poco: la finestra comincia dal passo dopo la password. */
    password_recente: boolean;
    /** Conferma la password: POST `{ password }`; 422 con `errors.password` se è sbagliata (oggi `POST /confirm-password`). */
    password_url: string;
    /** Prepara l'attivazione: POST, risponde `PreparazioneDeiDuePassaggi`. */
    prepara_url: string;
    /** Conferma con il codice dell'app: POST `{ code }`, risponde `{ recovery_codes: string[] }`; 422 se il codice è sbagliato. */
    conferma_url: string;
    /** «Nuovi codici di recupero»: POST, risponde `{ recovery_codes: string[] }`. */
    codici_url: string;
    /** «Disattiva»: DELETE. */
    disattiva_url: string;
}

/** Ciò che serve al passo «Inquadra»: lo prepara il server a ogni attivazione. */
export interface PreparazioneDeiDuePassaggi {
    /** Il codice QR come immagine, `data:image/svg+xml;base64,…`: si mostra con un `<img>`, mai come HTML. */
    qr_immagine: string;
    /** La chiave da scrivere a mano nell'app, tutta attaccata («JBSWY3DPEHPK3PXPK7QM»). */
    chiave: string;
    /** «Aggiungi all'app dei codici»: il collegamento `otpauth://…` che sul telefono apre l'app dei codici. */
    collegamento: string;
}

/** Le props della scheda «Password e accesso» (bozza del profilo, scena 2). */
export interface PaginaAccesso {
    persona: PersonaDelProfilo;
    schede: SchedeDelProfilo;
    /** «Cambia la password»: l'indirizzo della richiesta, che riceve `PasswordDaCambiare` (i campi di `password.update` di oggi). */
    password_url: string;
    /** La lunghezza minima della password (`Password::defaults()`): «Almeno 10 caratteri». */
    minimo: number;
    due_passaggi: DuePassaggi;
    /** Si arriva da «Attiva i due passaggi» della card «La sicurezza»: la finestra si apre da sola (compito 8). */
    apri_attivazione: boolean;
    conteggi: ConteggiDelMenu;
}

/** Ciò che «Cambia la password» manda a `password_url`. */
export interface PasswordDaCambiare {
    current_password: string;
    password: string;
    password_confirmation: string;
}

/** I gruppi degli avvisi per email, nell'ordine della bozza. */
export type GruppoDegliAvvisi = 'bacheca' | 'segnalazioni' | 'assemblee' | 'rate';

/**
 * Le voci degli avvisi, in parole del condòmino. Ognuna raccoglie uno o più tipi di avviso del gestionale (la mappa è del
 * server); quelle delle assemblee, della conferma e del bonifico arrivano con le loro funzioni.
 */
export type VoceDegliAvvisi =
    | 'comunicazione_nuova'
    | 'comunicazione_da_confermare'
    | 'commento_comunicazione'
    | 'studio_risponde'
    | 'a_che_punto'
    | 'commento_vicino'
    | 'assemblea_nel_portale'
    | 'delega'
    | 'verbale'
    | 'bonifico';

/**
 * La scelta veloce: `tutti` (tutte le voci accese), `essenziale` (accese solo le voci dell'essenziale: la conferma, la
 * risposta dello studio, la delega, il bonifico), `nessuno` (tutte spente), altrimenti `su_misura`. La decide il server
 * dalle voci; di serie, per chi non ha mai scelto, è `essenziale` (decisione 700 (4)).
 */
export type SceltaDegliAvvisi = 'tutti' | 'su_misura' | 'essenziale' | 'nessuno';

export interface AvvisoNelProfilo {
    voce: VoceDegliAvvisi;
    acceso: boolean;
}

export interface GruppoDiAvvisi {
    gruppo: GruppoDegliAvvisi;
    /** Solo le voci che la persona può ricevere, nell'ordine della bozza. */
    voci: AvvisoNelProfilo[];
}

/** Gli avvisi per email della persona. */
export interface AvvisiDellaPersona {
    scelta: SceltaDegliAvvisi;
    /** Solo i gruppi con almeno una voce, nell'ordine di `GruppoDegliAvvisi`. */
    gruppi: GruppoDiAvvisi[];
    /** L'email a cui arrivano: quella con cui la persona entra. */
    email: string;
    /** L'indirizzo della richiesta, che riceve `CambioDegliAvvisi`. */
    cambia_url: string;
}

/** Ciò che un interruttore o una scelta veloce manda a `cambia_url`. «Su misura» non manda niente: è lo stato delle voci. */
export type CambioDegliAvvisi = { voce: VoceDegliAvvisi; acceso: boolean } | { scelta: 'tutti' | 'essenziale' | 'nessuno' };

/** Le props della scheda «Avvisi per email» (bozza del profilo, scene 3 e 5). */
export interface PaginaAvvisi {
    persona: PersonaDelProfilo;
    schede: SchedeDelProfilo;
    avvisi: AvvisiDellaPersona;
    conteggi: ConteggiDelMenu;
}

/** Il documento d'identità, con i valori che l'anagrafica usa oggi («Carta d'identità», «Passaporto»). */
export type TipoDiDocumento = 'id_card' | 'passport';

/** I dati della persona che non è ancora collegata: i campi dell'anagrafica di oggi che la bozza chiede. */
export interface DatiDellaPersona {
    nome: string;
    /** L'indirizzo di residenza: obbligatorio, serve allo studio per le carte (la 987 del registro delle decisioni). */
    indirizzo: string | null;
    codice_fiscale: string | null;
    cellulare: string | null;
    pec: string | null;
    tipologia_documento: TipoDiDocumento | null;
    numero_documento: string | null;
    /** `AAAA-MM-GG`. */
    scadenza_documento: string | null;
}

/** Le props della pagina per chi è entrato e non è ancora collegato a un condominio (bozza del profilo, scena 4). */
export interface PaginaBenvenuto {
    /** «Mario»: il nome di «Benvenuto, Mario». */
    nome_breve: string;
    /** L'email dell'account, nella nota «Scrivi allo studio dall'indirizzo …»: lo studio la ritrova nella rubrica. */
    email: string;
    /** «Scrivi allo studio»: un indirizzo `mailto:`, si apre con `<a>`; `null` se lo studio non ha un'email. */
    scrivi_url: string | null;
    dati: DatiDellaPersona;
    /** «Salva i miei dati»: l'indirizzo della richiesta, che riceve `DatiDellaPersona`. */
    salva_url: string;
    /** Il giorno dell'ultimo salvataggio, `AAAA-MM-GG`; `null` se la persona non li ha mai salvati. */
    salvati_il: string | null;
    /**
     * I condomìni dell'invito che la persona ha accettato, per nome; vuoto se si è registrata da sola. Con l'invito la pagina non spiega i tre passi:
     * dopo il salvataggio la persona entra nel portale (la 987 del registro delle decisioni).
     */
    invito_per: string[];
    /**
     * I condomìni in cui la persona è stata, per nome (le sue unità, anche chiuse, e i suoi saldi); vuoto per chi è nuovo. Pieno, la pagina dice che
     * l'account non è più collegato e che cosa resta nel portale, al posto dei tre passi (la 988 del registro delle decisioni).
     */
    scollegato_da: string[];
    /** «Apri l'agenda», per chi è stato scollegato: le scadenze delle sue rate restano lì. */
    agenda_href: string;
    conteggi: ConteggiDelMenu;
}

/**
 * La segnalazione già scritta con cui si apre la finestra «Nuova segnalazione» (da «Chiedi una correzione» del profilo): il
 * testo lo scrive il server, con gli indirizzi di adesso, e la persona lo completa.
 */
export interface SegnalazioneGiaScritta {
    titolo: string;
    descrizione: string;
    dove: DoveDellaSegnalazione;
    /** Con «Altro»: il testo già scritto. */
    dove_altro?: string | null;
    /** Falso: solo lo studio. */
    pubblica: boolean;
}

/*
 * La Bacheca del portale (compito 4, decisioni 700 e 724). Ordine, stati e conteggi arrivano dal server;
 * la conferma di lettura risponde al contratto di `LettureComunicazione::perPortale()` della 1.12.0-beta.14.
 */

export type FiltroDellaBacheca = 'tutte' | 'da_confermare' | 'nuove';

/** Il menu della priorità della bacheca (tappa 14): «Urgenti» è anche una casella. */
export type PrioritaDellaBacheca = 'urgente' | 'importante';

export type OrdineDellaBacheca = 'recenti' | 'vecchie';

/** «Bassa» e «Media» non arrivano: il portale dice la priorità solo quando conta (decisione 700). */
export type PrioritaDellaComunicazione = 'importante' | 'urgente' | null;

/** Come `LettureComunicazione::formattaDataOra`: `il` GG/MM/AAAA, `alle` HH:MM, nel fuso di Roma. */
export interface GiornoEOra {
    il: string;
    alle: string;
}

export interface ComunicazioneNellaBacheca {
    id: number;
    titolo: string;
    non_uscita?: NonAncoraUscito | null;
    incipit?: string | null;
    mittente?: string | null;
    /** `AAAA-MM-GG`, la data di pubblicazione. */
    giorno: string;
    /** `AAAA-MM`: il gruppo del mese (le «In evidenza» stanno nel gruppo in testa). */
    mese: string;
    in_evidenza: boolean;
    priorita: PrioritaDellaComunicazione;
    /** Lo studio chiede la presa visione e non l'hai ancora data. */
    da_confermare: boolean;
    /** `null` quando lo studio non registra le aperture. */
    nuova: boolean | null;
    solo_per_te: boolean;
    /** Solo i tuoi palazzi (Coda 668); più di uno solo se va a più tuoi palazzi. */
    palazzi: string[];
    allegati: number;
    /** I pubblicati; per «Solo per te» i messaggi con lo studio. */
    commenti: number;
    href: string;
}

export interface PaginaBacheca {
    palazzi: PalazzoDelPortale[];
    scelto: number | null;
    registra_aperture: boolean;
    filtro: FiltroDellaBacheca;
    cerca: string;
    priorita: PrioritaDellaBacheca | null;
    ordine: OrdineDellaBacheca;
    /** I numeri delle caselle, contati dal server con la ricerca e senza i filtri. */
    conteggi: { tutte: number; da_confermare: number; nuove: number | null; urgenti: number };
    /** Già nell'ordine: in evidenza, poi dalla più recente (o dalla meno recente). */
    comunicazioni: ComunicazioneNellaBacheca[];
    /** «Mostra le precedenti»; `null` quando non ce ne sono altre. */
    precedenti_url: string | null;
    /** «Scegli gli avvisi per email». */
    avvisi_href: string;
    /** Solo con il permesso di scrivere comunicazioni (decisione 700). */
    nuova_href: string | null;
    /** Il giorno del server, `AAAA-MM-GG`, per le date relative («ieri», «3 giorni fa»). */
    oggi?: string;
    /** I numeri del menu del portale, per il telaio. */
    conteggi_menu: ConteggiDelMenu;
}

export interface AllegatoDellaComunicazione {
    id: number;
    nome: string;
    tipo: 'pdf' | 'immagine';
    /** Byte. */
    peso: number;
    scarica_url: string;
}

/** È `LettureComunicazione::perPortale()` della 1.12.0-beta.14. */
export interface LetturaDellaComunicazione {
    apertura: GiornoEOra | null;
    puo_confermare: boolean;
    presa_visione: GiornoEOra | null;
}

export interface CommentoDellaComunicazione {
    id: number;
    /** Solo il nome: niente palazzo, niente scala. */
    autore: string;
    sigla: string;
    dello_studio: boolean;
    tuo: boolean;
    /** `AAAA-MM-GG`. */
    giorno: string;
    /** `HH:MM`, per «oggi alle 18:02». */
    ora: string | null;
    testo: string;
    /** Arriva solo se è tuo. */
    in_attesa: boolean;
    modifica_url: string | null;
    elimina_url: string | null;
}

export interface DiscussioneDellaComunicazione {
    tipo: 'tutti' | 'con_lo_studio';
    /** `false`: «I commenti sono chiusi». */
    aperta: boolean;
    moderata: boolean;
    commenti: CommentoDellaComunicazione[];
    /** `null` quando è chiusa. */
    manda_url: string | null;
}

export interface PaginaComunicazione {
    comunicazione: {
        id: number;
        titolo: string;
        /** Testo semplice, paragrafi separati da una riga vuota. */
        testo: string;
        /**
         * Chi l'ha mandata, come nella riga della bacheca e nella Casa (decisione 1490, tappa 16): il nome dello studio delle stampe, o il nome del
         * condòmino che l'ha scritta; `null` senza il nome dello studio, e la pagina scrive «Inviata dallo studio».
         */
        mittente?: string | null;
        giorno: string;
        ora: string;
        palazzo: string;
        in_evidenza: boolean;
        priorita: PrioritaDellaComunicazione;
        solo_per_te: boolean;
        non_uscita?: NonAncoraUscito | null;
    };
    allegati: AllegatoDellaComunicazione[];
    chiedi_presa_visione: boolean;
    lettura: LetturaDellaComunicazione;
    /** `route('user.comunicazioni.presa-visione', id)`. */
    presa_visione_url: string | null;
    destinatari: { tipo: 'palazzi' | 'solo_a_te'; palazzi: string[]; email_il: string | null };
    /** La riga «Lo studio vede quando apri questa comunicazione». */
    registra_aperture: boolean;
    /** `null`: commenti chiusi e nessun commento, la card non c'è. */
    discussione: DiscussioneDellaComunicazione | null;
    bacheca_href: string;
    /** «Modifica» in alto (tappa 16): `route('user.comunicazioni.edit', id)` solo a chi il server apre il modulo, altrimenti `null`. */
    modifica_href: string | null;
    /** Il giorno del server, `AAAA-MM-GG`: per «oggi alle 18:02» e date corte. */
    oggi: string;
    /** I numeri del menu del portale, per il telaio. */
    conteggi_menu: ConteggiDelMenu;
}

/*
 * L'Agenda del portale (bozza portale_documenti_agenda_bozza.html, scene 3-4, decisione 700):
 * le scadenze delle rate della persona, le assemblee e le date del condominio, dalla più vicina.
 */

/** Le caselle dell'agenda (tappa 14): «Prossimi» da oggi, senza le rate scadute. */
export type FiltroDellAgenda = 'mese' | 'prossimi' | 'rate' | 'palazzo';

export type OrdineDellAgenda = 'vicina' | 'lontana';

export type TipoVoceDellAgenda = 'rata' | 'assemblea' | 'condominio';

export type StatoRataDellAgenda = 'da_pagare' | 'scaduta' | 'parziale' | 'non_emessa' | 'in_verifica' | 'rifiutata';

export interface VoceDellAgenda {
    id: string;
    tipo: TipoVoceDellAgenda;
    /** `AAAA-MM-GG`. */
    giorno: string;
    /** `AAAA-MM`, per il raggruppamento mensile. */
    mese: string;
    /** Giorno in due cifre («15», «01»). */
    giorno_numero: string;
    /** Mese in tre lettere maiuscole («NOV», «DIC»). */
    mese_corto: string;
    /** Giorno della settimana in tre lettere («gio», «mar»). */
    settimana: string;
    titolo: string;
    /** Un evento scritto da te che gli altri non vedono ancora. */
    non_uscita?: NonAncoraUscito | null;
    dettaglio: string;
    /** Solo per le rate: importo in centesimi interi, mai calcolato nel browser. */
    importo: number | null;
    stato_rata: StatoRataDellAgenda | null;
    /** Pagina di destinazione (assemblea o segnalazione); `null` per avvisi generici o rate con finestra. */
    href: string | null;
    /** Chiave azione (`apri_assemblea` | `apri` | null) per voci con link. */
    azione: 'apri_assemblea' | 'apri' | null;
    /** Promemoria della rata da passare intatto a `EventDetailsDialog.vue`. */
    promemoria: PromemoriaDellaRata | null;
    /** Vero se il server accetta la segnalazione bonifico per questa rata. */
    segnalabile: boolean;
    /** Il credito della persona copre tutte le rate da pagare adesso, questa compresa (decisione 1538): «Dettaglio» al posto di «Ho fatto il bonifico». Solo nella pagina dell'agenda. */
    coperta?: boolean;
    /** Rilievo V1: la rata in verifica o rifiutata è la richiesta «Usa il credito»; il badge non dice «Bonifico». */
    richiesta_del_credito?: boolean;
    /** Rilievo V3: il credito della sua gestione paga tutta la rata adesso; il pulsante dice «Chiedi allo studio di usare il credito». */
    paga_il_credito?: boolean;
    /** «dalle 18:30 alle 20», «in giornata»; `''` per una rata (tappa 14). */
    orario?: string;
    /** La descrizione della data, intera: la scheda la taglia a una riga; `''` per una rata. */
    descrizione?: string;
    /** Le unità della rata, «Interno 1A»; `''` per una data. */
    unita?: string;
    /** «Come pagare»: «La mia posizione» del palazzo della rata; `null` con le cifre spente o per una data. */
    posizione_href?: string | null;
    /** «Aggiungi al calendario»: il `.ics` della sola voce. */
    calendario_url?: string | null;
    /**
     * «Modifica» (tappa 16): `route('user.eventi.edit', …)` solo per una data che la persona può cambiare, mai per una rata; solo nella pagina
     * dell'agenda. Per una data che si ripete apre solo quella ripetizione (`mode=only_this` con la sua data).
     */
    modifica_href?: string | null;
    /** «Tutta la serie» (`mode=all`): solo per una data che si ripete, e allora «Modifica» chiede prima quale (`FinestraSerieDellaVoce.vue`). */
    modifica_serie_href?: string | null;
}

export interface GiornoDelCalendario {
    /** `AAAA-MM-GG`. */
    giorno: string;
    tipi: TipoVoceDellAgenda[];
}

export interface ProssimaRataDellAgenda {
    titolo: string;
    descrizione: string;
    /** Centesimi interi. */
    importo: number;
    /** `AAAA-MM-GG`. */
    scadenza: string;
    /** Giorni mancanti (negativo se scaduta, 0 se oggi), calcolati dal server. */
    giorni_mancanti: number;
    stato: StatoRataDellAgenda;
    /** «La mia posizione»: `null` finché la pagina non c'è, e il collegamento non si disegna. */
    posizione_href: string | null;
    promemoria: PromemoriaDellaRata | null;
    segnalabile: boolean;
}

export interface PaginaAgenda {
    palazzi: PalazzoDelPortale[];
    scelto: number | null;
    palazzo: string | null;
    /** Il giorno del server, `AAAA-MM-GG`. */
    oggi: string;
    filtro: FiltroDellAgenda;
    cerca?: string;
    ordine?: OrdineDellAgenda;
    /** I numeri delle caselle, contati dal server con la ricerca. */
    conteggi: {
        mese: number;
        prossimi: number;
        rate: number;
        palazzo: number;
    };
    voci: VoceDellAgenda[];
    /** Tutti i giorni con appuntamenti (anche mesi successivi), per i pallini del mini-calendario. */
    giorni_calendario: GiornoDelCalendario[];
    /** Vero se esistono ulteriori mesi oltre la finestra iniziale. */
    ha_mesi_dopo: boolean;
    /** Quante voci aspettano dietro «Mostra anche i mesi dopo». */
    mesi_dopo?: number;
    /** Vero quando l'utente ha chiesto di mostrare anche i mesi successivi. */
    mostra_tutti_mesi: boolean;
    prossima_rata: ProssimaRataDellAgenda | null;
    /** URL del file `.ics` («Nel mio calendario»), `null` se non disponibile. */
    calendario_url: string | null;
    /** URL per «Nuova data» solo se l'utente ha il permesso `CREATE_EVENTS`, altrimenti `null`. */
    nuova_href: string | null;
    conteggi_menu: ConteggiDelMenu;
}

/*
 * I Documenti del portale (bozza portale_documenti_agenda_bozza.html, scene 1-2, decisione 700):
 * ricerca in tutte le cartelle, i nuovi degli ultimi 30 giorni in testa, le cartelle (vuote nascoste) e la vista cartella.
 */

export type TipoDocumentoPortale = 'pdf' | 'foglio' | 'immagine' | 'testo' | 'altro';

/**
 * Il segno di un tuo documento non ancora uscito (19/12/2026, come la Coda 389 per le segnalazioni e le comunicazioni): `da_approvare` finché lo
 * studio non l'approva, `bozza` se l'ha approvato senza pubblicarlo. Gli altri non lo vedono; per un documento uscito il server manda `null`.
 */
export type StatoDelDocumentoPortale = NonAncoraUscito;

export interface DocumentoDelPortale {
    id: number;
    nome: string;
    descrizione: string | null;
    tipo: TipoDocumentoPortale;
    /** Peso in byte. */
    peso: number;
    /** Data di caricamento `AAAA-MM-GG`. */
    caricato_il: string;
    nuovo: boolean;
    cartella_id: number;
    cartella_nome: string;
    /** Collegamento diretto al file (`route('user.documenti.download', id)`), mai pagina Inertia. */
    scarica_url: string;
    /** «Modifica» nel piede (tappa 16): `route('user.documenti.edit', id)` solo a chi il server apre il modulo, altrimenti `null`. */
    modifica_href?: string | null;
    /** Il tuo documento non ancora uscito: «Da approvare» o «Bozza» (19/12/2026); `null` se è uscito. Opzionale per i dati di prova di prima. */
    stato?: StatoDelDocumentoPortale | null;
}

export interface CartellaDeiDocumenti {
    id: number;
    nome: string;
    descrizione: string;
    documenti: number;
    nuovi: number;
    href: string;
}

export interface PaginaDocumenti {
    palazzi: PalazzoDelPortale[];
    scelto: number | null;
    palazzo: string | null;
    cerca: string;
    totale_documenti: number;
    /** Documenti caricati negli ultimi 30 giorni (quando non c'è ricerca attiva). */
    nuovi: DocumentoDelPortale[];
    /** Solo le cartelle non vuote per il condòmino (decisione 700). */
    cartelle: CartellaDeiDocumenti[];
    /** Risultati della ricerca su tutte le cartelle insieme quando `cerca` è valorizzato. */
    risultati: DocumentoDelPortale[];
    /** «Carica documento» (tappa 16): `route('user.documenti.create')` senza cartella, solo con «Crea documenti archivio», altrimenti `null`. */
    carica_href?: string | null;
    conteggi_menu: ConteggiDelMenu;
}

export interface PaginaCartellaDocumenti {
    palazzo: string;
    cartella: {
        id: number;
        nome: string;
        descrizione: string;
    };
    cerca: string;
    documenti: DocumentoDelPortale[];
    documenti_href: string;
    /** «Carica documento» (tappa 16): `route('user.documenti.create', { categoria })` con questa cartella, solo con «Crea documenti archivio». */
    carica_href?: string | null;
    conteggi_menu: ConteggiDelMenu;
}
