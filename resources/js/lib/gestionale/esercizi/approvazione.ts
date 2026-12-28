// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * «Approva il 2026» (1.13.0-beta.3, tappa 5): la forma delle proprietà della pagina e le scelte che il clic manda. Le cifre arrivano in centesimi; l'importo di
 * «Due importi» si scrive in euro e diventa centesimi sul server, una volta sola.
 */
import { centesimiDaImporto } from '@/lib/gestionale/pianiRate/totaliPerTipo';
import { annoDetto } from '@/lib/gestionale/esercizi/nomeDellEsercizio';

export type Livello = 'a_posto' | 'da_guardare' | 'per_sapere';

export interface Passo { chiave: 'delibera' | 'controlli' | 'decidere' | 'rate' | 'conferma'; nome: string; sotto: string }

export interface RigaDelControllo {
    chiave: string; livello: Livello; frase: string; dettaglio: string | null; collegamento: { etichetta: string; href: string } | null;
    /** Il cassetto che la riga apre, al posto del collegamento: `controlli`, `controllo:{id}`, `fatture_da_pagare`, `sforo`. */
    cassetto?: string | null;
}

/** Le fatture attese per voce (Coda 960): la forma di `FattureAttese::per`. */
export interface FattureAttese {
    anno: string; anno_prima: string | null; confronto_non_fatto: string | null;
    righe: Array<{ voce_id: number; voce: string; prima: number; adesso: number; frase: string; fornitori: Array<{ nome: string; prima: number; adesso: number }>; href: string | null;
        /** `fatture_voce:{voce_id}`: le fatture dei due anni si guardano in un cassetto. */
        cassetto?: string }>;
}

export type CosaDellaRegistrazione = 'nuova' | 'cambiata' | 'tolta';
export interface RegistrazioneDopo {
    scrittura_id: number; cosa: CosaDellaRegistrazione | string; data: string | null; protocollo: string | null; causale: string | null; importo?: number | null;
    quando?: string | null; cassetto?: string | null;
    /** Cancellata del tutto (eliminare una fattura, un'emissione o un addebito la toglie per sempre): non resta che cosa era, e non si apre. */
    cancellata?: boolean;
}
export type QuanteRegistrazioni = Record<CosaDellaRegistrazione, number>;

/** Quante registrazioni per che cosa è successo: dal server se le manda, altrimenti dalle righe. */
export function quanteRegistrazioni(righe: RegistrazioneDopo[], dalServer?: Partial<QuanteRegistrazioni> | null): QuanteRegistrazioni {
    if (dalServer) return { nuova: dalServer.nuova ?? 0, cambiata: dalServer.cambiata ?? 0, tolta: dalServer.tolta ?? 0 };
    const q: QuanteRegistrazioni = { nuova: 0, cambiata: 0, tolta: 0 };
    for (const r of righe) if (r.cosa === 'nuova' || r.cosa === 'cambiata' || r.cosa === 'tolta') q[r.cosa]++;

    return q;
}

const PLURALE: Record<CosaDellaRegistrazione, [string, string]> = { nuova: ['nuova', 'nuove'], cambiata: ['cambiata', 'cambiate'], tolta: ['tolta', 'tolte'] };
const ORDINE: CosaDellaRegistrazione[] = ['nuova', 'cambiata', 'tolta'];

/**
 * La riga sotto il titolo della sezione: «1 registrazione nuova dopo l'assemblea del 10/02/2026.», «7 registrazioni dopo l'assemblea del 10/02/2026: 3 nuove,
 * 3 cambiate e 1 tolta.». Senza registrazioni, la stringa vuota.
 */
export function registrazioniDopoLAssemblea(q: QuanteRegistrazioni, giorno: string): string {
    const tipi = ORDINE.filter((c) => q[c] > 0);
    const tutte = tipi.reduce((n, c) => n + q[c], 0);
    if (tutte === 0) return '';
    const dopo = `dopo l'assemblea del ${giorno}`;
    if (tipi.length === 1) {
        const c = tipi[0];

        return tutte === 1 ? `1 registrazione ${PLURALE[c][0]} ${dopo}.` : `${tutte} registrazioni ${PLURALE[c][1]} ${dopo}.`;
    }
    const pezzi = tipi.map((c) => `${q[c]} ${PLURALE[c][q[c] === 1 ? 0 : 1]}`);

    return `${tutte} registrazioni ${dopo}: ${pezzi.slice(0, -1).join(', ')} e ${pezzi[pezzi.length - 1]}.`;
}

/** Per la tessera «Dall'approvazione a oggi»: «1 registrazione nuova», «2 registrazioni nuove, 1 cambiata e 1 tolta», «1 registrazione tolta». */
export function fraseDelleRegistrazioni(q: QuanteRegistrazioni): string {
    const tipi = ORDINE.filter((c) => q[c] > 0);
    if (!tipi.length) return '';
    const pezzi = tipi.map((c, i) => {
        const n = q[c];
        const parola = PLURALE[c][n === 1 ? 0 : 1];

        return i === 0 ? `${n} ${n === 1 ? 'registrazione' : 'registrazioni'} ${parola}` : `${n} ${parola}`;
    });

    return pezzi.length > 1 ? `${pezzi.slice(0, -1).join(', ')} e ${pezzi[pezzi.length - 1]}` : pezzi[0];
}

/** Le parole della riga: «registrata il …», «cambiata il …», «tolta il …», e il badge. */
export const BADGE_DELLA_REGISTRAZIONE: Record<CosaDellaRegistrazione, string> = { nuova: 'Nuova', cambiata: 'Cambiata', tolta: 'Tolta' };
export const VERBO_DELLA_REGISTRAZIONE: Record<CosaDellaRegistrazione, string> = { nuova: 'registrata', cambiata: 'cambiata', tolta: 'tolta' };

export interface Delibera {
    versione: { numero: number; data: string; verbale: string | null; verbale_documento_id: number | null;
        /** Il documento del verbale e il PDF del rendiconto approvato: si guardano nel cassetto «Il verbale». */
        verbale_href?: string | null; pdf_href?: string | null; presentata_il?: string | null;
        /** Il nome e il tipo del documento del verbale: l'anteprima c'è solo per un PDF o un'immagine, per gli altri solo «Scarica il verbale». */
        verbale_nome?: string | null; verbale_mime?: string | null };
    rendiconto: { esito: string; frase: string };
    riparto: { esito: 'si' | 'no' | 'non_detto'; data: string | null; verbale: string | null; frase: string };
    confronto: {
        cambiato: boolean; frase: string | null;
        /** Le righe cambiate del conguaglio (una per persona, unità e gestione): la tabella e il suo «e altre N». */
        persone_cambiate: number;
        /** Le persone, non le righe: quante sono cambiate e su quante. La tessera e «È cambiato per 3 persone su 3.». */
        persone_diverse?: number; persone_su?: number;
        persone: Array<{ nome: string; unita: string | null; gestione: string; prima: number | null; oggi: number | null; saldo_prima: number | null; saldo_oggi: number | null }>;
        /** Una riga per ogni cifra cambiata; `sotto` = una voce dentro la riga prima («di cui Pulizia scale»). */
        /** Le frasi del confronto, una per cosa cambiata: quelle senza cifra restano sotto la tabella delle voci. */
        frasi?: string[];
        voci?: Array<{ etichetta: string; /** `null`: il valore non c'era (la riga è nata o sparita): la pagina scrive «—», non «€ 0,00». */ prima: number | null; oggi: number | null; sotto: boolean }>;
        /** Le registrazioni nuove, cambiate o tolte dopo l'approvazione, le prime 50. `quando` è il giorno del cambiamento; `cassetto` è `dopo:{cosa}:{id}`. */
        scritture: RegistrazioneDopo[];
        /** Quante sono in tutto, per che cosa è successo (le righe sono le prime 50). */
        scritture_quante?: QuanteRegistrazioni;
    };
    fuori: Array<{ nome: string; unita: string; gestione: string; perche: string; frase: string; spesa: number; href: string }>;
    avviso_dell_anno_prima: { esercizio_id: number; anno: string; etichetta: string; href: string; frase: string; nota: string } | null;
}

export type SceltaDellInquilino = 'proprietario_rimborsa' | 'inquilino' | 'fra_loro' | 'due_importi';

/** Ciò che ogni carta di «Da decidere» ha in più: il titolo corto e la riga del caso, con le cifre. */
export interface DellaCarta { titolo?: string; caso?: string }

export type Carta = DellaCarta & (
    | { chiave: 'riparto'; da_scegliere: boolean; scelta: 'riporta' | 'aspetta' | null; titolo?: string; frase: string; avviso: string; persone: number; netto: number }
    | { chiave: 'fondi'; da_scegliere: boolean; frase: string; quante: number }
    | { chiave: 'inquilino'; da_scegliere: boolean; gestione_id: number; immobile_id: number; anagrafica_id: number; nome: string; unita: string; parte: number; a_chi: string[];
        /** I nomi di chi ha le rate dell'unità, uniti con « e »: «Paola Galli». */
        proprietari?: string;
        scelta: SceltaDellInquilino | null; importo_inquilino: number | null; nota: string | null; scelte: Record<string, string>; frase: string }
    | { chiave: 'rate_mai_emesse'; da_scegliere: boolean; scelta: string | null; importo: number; frase: string; rate?: RataMaiEmessa[] }
    | { chiave: 'gestione'; da_scegliere: boolean; gestione_id: number; nome: string; importo: number; persone: number; ordinaria: { id: number; nome: string } | null;
        possibili: Array<'ordinaria' | 'sua'>; scelta: 'ordinaria' | 'sua' | null; frase: string }
    | { chiave: 'accordo'; da_scegliere: boolean; accordo_id: number; nome: string; data_accordo: string; fino_al: string; importo: number; scelta: 'restano' | 'nel_saldo' | null; frase: string;
        /** La nota che «Approva» scrive sull'accordo se le sue rate vanno nel saldo. */
        nota: string }
    | { chiave: 'acconti'; da_scegliere: boolean; frase: string; nel_conguaglio: string; resta_un_acconto: string; ordinaria: { id: number; nome: string } | null; persone: AccontoDaDecidere[] }
    | { chiave: 'saldo'; da_scegliere: boolean; saldo_id: number; nome: string; unita: string | null; importo: number; descrizione: string | null; scelta: 'gia' | 'tieni' | 'sostituisci' | null; frase: string;
        /** Il conguaglio di quel posto, senza le rate non pagate, e ciò che ne resta tolto il saldo a mano («È già questo conguaglio», Coda 1227). */
        conguaglio: number; differenza: number;
        /** «Sostituiscilo» si può, o il perché no: «è già in un piano rate». */
        si_sostituisce: boolean; perche: string | null; agli_eredi?: boolean;
        /** Il saldo scritto per tutta l'unità: le frasi delle prime due scelte, con la parte di ognuno (Coda 1257). */
        frase_gia?: string; frase_tieni?: string }
    | { chiave: 'compensa'; da_scegliere: boolean; facoltativa: true; frase: string;
        /** La riga grigia accanto a «Compensa tutti» e «Tutti per unità»; i due pulsanti ci sono da due persone in su che si compensano nella stessa gestione (`con_tutti`). */
        tutti: string | null; con_tutti: boolean; persone: PersonaDaCompensare[]; non_compaiono: string | null });

/**
 * Le unità della stessa persona (Coda 1057): «Per unità» (di serie), «Compensa» (nella stessa gestione) e la casella «anche fra gestioni» (decisione 1385). La casella
 * sceglie anche «Compensa»: il credito va prima nella sua gestione.
 */
export type SceltaDelCompenso = 'unita' | 'compensa' | 'anche_fra_gestioni';

/** Una proposta del server: le cifre che ogni unità a debito prende (per chiave «arrivo|unità|origine»), le cifre dopo, i gruppi dei campi e le parole. */
export interface PropostaDelCompenso {
    importi: Record<string, number>; dopo: Record<string, number>; campi: boolean; testo: string;
    /** Un gruppo per gestione: le unità a debito, la cifra che deve fare la somma, se ha i campi, e la frase quando non torna. */
    gruppi: Array<{ chiavi: string[]; totale: number; campi: boolean; frase: string }>;
}

export interface PersonaDaCompensare {
    anagrafica_id: number; nome: string; ruolo: string;
    /** «Ordinaria · Box 3 − € 50,00 · Appartamento 2 € 200,00». */
    riassunto: string;
    righe: Array<{ chiave: string; immobile_id: number; unita: string; gestione_id: number; gestione: string; importo: number; finita: boolean }>;
    una_gestione: boolean; ha_stessa: boolean; ha_fra: boolean;
    /** «Usa il credito dell'Ordinaria per il Riscaldamento», solo se la casella cambia le cifre. */
    casella: string | null;
    /** Il credito viene da una straordinaria finita: la frase sull'art. 1135. */
    frase_1135: string | null;
    proposte: { unita: { testo: string }; compensa: PropostaDelCompenso | null; anche_fra_gestioni: PropostaDelCompenso | null };
    /** La scelta che il server ha letto, le cifre scritte (in centesimi) e le parole che ne vengono, o l'errore. */
    scelta: SceltaDelCompenso; importi: Record<string, number> | null; come_scritto: boolean; testo: string; errore: string | null; conferma: string | null;
}

/** Che cosa diventa un acconto rimasto in una gestione che finisce (Coda 1078): entra nel saldo a credito, o resta un acconto dell'ordinaria nuova. */
export type SceltaDellAcconto = 'conguaglio' | 'acconto';

/** Una riga della carta degli acconti: una persona e la gestione dove ha l'acconto. */
export interface AccontoDaDecidere {
    gestione_id: number; anagrafica_id: number; nome: string; gestione: string; importo: number; senza_quote: boolean; nel_rendiconto: boolean;
    scelta: SceltaDellAcconto | null; frase: string;
}

/** La chiave di una riga della carta degli acconti: la gestione e la persona. */
export const chiaveDellAcconto = (c: { gestione_id: number; anagrafica_id: number }) => `${c.gestione_id}|${c.anagrafica_id}`;

/** Una rata che nessuno ha emesso: le rotte sono quelle del suo piano (`emetti` e `acconti-da-scalare`). */
export interface RataMaiEmessa {
    piano_rate_id: number; piano: string; rata_id: number; numero: number; scadenza: string | null; importo: number; persone: number; emetti_href: string; acconti_href: string;
}

export interface Conferma {
    rinviato: boolean;
    mancano: Array<{ chiave: string; frase: string; quali: unknown[]; passo?: 'decidere' | 'rate'; breve?: string }>;
    si_puo: boolean;
    riporto: { totale: number; conguaglio: number; non_pagate: number; mai_emesse: number; acconto?: number; persone: number; per_gestione?: ColonnaDelRiporto[]; chi_non_pagate?: string | null; rate_mai_emesse?: string | null; persone_degli_inquilini?: number;
        /** Le persone con un credito passato da una gestione all'altra (Coda 1057): la riga «Compensato con altre gestioni». */
        persone_compensate?: number } | null;
    /** Gli inquilini che hanno un saldo loro o una parte nel saldo di chi se la fa rimborsare. */
    inquilini?: Array<{ nome: string; unita: string | null; frase: string }>;
    /** Gli inquilini con rate non pagate che, «nel saldo», passano ai proprietari: di chi erano, quanto, e in quale saldo vanno (Coda 1301). */
    rate_degli_inquilini?: Array<{ nome: string; frase: string }>;
    /** Gli acconti rimasti in una gestione che finisce, con la scelta fatta: che cosa ne fa il clic. */
    acconti?: Array<{ chi: string; frase: string }>;
    /** Gli accordi di rientro e i saldi scritti a mano, con la scelta fatta: che cosa ne fa il clic. */
    accordi_e_saldi?: Array<{ chi: string; frase: string }>;
    /** Le persone con le unità compensate (Coda 1057): «Il credito del Box 3, € 50,00, paga l'Appartamento 2: nel 2027 € 0,00 e € 150,00.» */
    compensa?: Array<{ chi: string; frase: string }>;
    /** Chi resta «Per unità» nella carta della Coda 1057, in una frase; null se nessuno. */
    compensa_per_unita?: string | null;
    proposta: { totale: number; persone: number } | null;
    gestioni_finite: Array<{ nome: string; importo: number; dove: string | null }>;
    fuori: Array<{ nome: string; unita: string; spesa: number; frase: string }>;
    risultato: Array<{ importo: number; gestione: string | null; frase: string }>;
    in_corso: Array<{ gestione_id: number; nome: string }>;
    senza_piano: Array<{ gestione_id: number; nome: string; perche: string; importo: number; persone: number; href: string }>;
    /** I saldi del nuovo esercizio scritti a mano per l'intera unità, che il riporto non conta: un avviso con la strada per guardarli. */
    dell_unita?: Array<{ saldo_id: number; frase: string; href: string }>;
    /** I saldi del nuovo esercizio scritti a mano di chi dal conguaglio non riceve niente: lo stesso avviso, che non ferma (decisione 1751). */
    senza_conguaglio?: Array<{ saldo_id: number; frase: string; href: string }>;
    blocco: { dal: string | null; perche: string | null; frase: string };
    pulsante: string;
    rinviato_prima: boolean;
}

/** Una colonna della tabella «Come si compone il conguaglio»: una per gestione d'origine; `null` nelle cifre = «da scegliere». */
export interface ColonnaDelRiporto {
    gestione_id: number; nome: string; dove: string | null; conguaglio: number; non_pagate: number | null; mai_emesse: number | null; totale: number;
    /** L'acconto che passa nel saldo a credito (negativo), con «Nel conguaglio»; assente o zero altrimenti. */
    acconto?: number;
    /** Il credito passato a un'altra gestione (Coda 1057): più nella colonna che lo dà, meno in quella che lo prende; c'è solo se qualche colonna non è zero. */
    compensato?: number;
    /** Il conguaglio che il nuovo esercizio ha già in un saldo scritto a mano (Coda 1227), con il segno opposto: si toglie dal totale. Assente se non c'è. */
    gia_scritto?: number;
}

/** «Chi sono» (cassetto del passo «Rate non pagate»): una persona con le sue rate non pagate, per totale dal più alto. */
export interface ChiHaRateNonPagate {
    anagrafica_id: number; nome: string; unita: string[]; totale: number; href: string;
    /** `estratto:{anagrafica_id}`: l'estratto conto si guarda nello stesso cassetto. */
    estratto?: string;
    rate: Array<{ gestione: string; numero: number; scadenza: string | null; residuo: number }>;
}

export interface RateNonPagate {
    totale: number; scelta: 'restano' | 'nel_saldo' | null; frase: string; sceglie_gia_fatta: boolean; chi: ChiHaRateNonPagate[];
    /** Le carte dell'accordo di rientro: nascono dopo «Vanno nel saldo» e si scelgono qui, sotto le due schede. */
    carte?: Carta[];
    /** Quante persone hanno rate non pagate. */
    persone?: number;
    /** Chi ha anche un credito su un'altra rata dell'anno, in una frase: il credito non entra nel saldo (Coda 1086). */
    crediti?: string | null;
    /** Con «Vanno nel saldo» le rate di un inquilino passano ai proprietari: una frase per inquilino, scritta dal server (Coda 1301). */
    inquilini?: string[];
    /**
     * La persona dell'esempio, con le due cifre «dopo» già calcolate dal server (la somma di ciò che il riporto scrive per lei sulla gestione di arrivo): la pagina le
     * mostra e non somma niente.
     */
    esempio: { nome: string; unita: string; non_pagate: number; gestione?: string; rate?: string;
        /** La gestione dove arriva il saldo, e il saldo con «Restano» e con «Vanno nel saldo». */
        saldo_gestione?: string; restano: number; nel_saldo: number } | null;
}

/** Le scelte della pagina, nella forma che il server rilegge. */
export interface Scelte {
    riparto: 'riporta' | 'aspetta' | null;
    rate_non_pagate: 'restano' | 'nel_saldo' | null;
    rate_mai_emesse: string | null;
    gestioni: Record<number, string>;
    accordi: Record<number, string>;
    saldi: Record<number, string>;
    /** Per «gestione|persona»: che cosa diventa l'acconto rimasto in una gestione che finisce. */
    acconti: Record<string, SceltaDellAcconto>;
    /** Per «gestione|immobile|persona»: la scelta, l'importo di «Due importi» in euro come si scrive, la nota. */
    inquilini: Record<string, { scelta: SceltaDellInquilino | null; importo: string; nota: string }>;
    /** Per persona: la scelta, e le cifre scritte a mano in euro come si scrivono (per «arrivo|unità|origine»), `null` = la proposta in proporzione. */
    compensa: Record<number, { scelta: SceltaDelCompenso; importi: Record<string, string> | null }>;
}

export const chiaveDellInquilino = (c: { gestione_id: number; immobile_id: number; anagrafica_id: number }) => `${c.gestione_id}|${c.immobile_id}|${c.anagrafica_id}`;

/** Le scelte da cui la pagina parte: quelle che il server ha già (le rifatte, le rate non pagate degli anni prima) e quelle delle carte. */
export function scelteIniziali(date: Record<string, unknown>, carte: Carta[]): Scelte {
    const s: Scelte = { riparto: null, rate_non_pagate: (date.rate_non_pagate as Scelte['rate_non_pagate']) ?? null, rate_mai_emesse: (date.rate_mai_emesse as string) ?? null,
        gestioni: {}, accordi: {}, saldi: {}, acconti: {}, inquilini: {}, compensa: {} };
    s.riparto = (date.riparto as Scelte['riparto']) ?? null;
    // Le scelte già fatte che il server rimanda (le rifatte): una lista di {gestione_id, anagrafica_id, scelta}.
    if (Array.isArray(date.acconti)) {
        for (const a of date.acconti as Array<{ gestione_id: number; anagrafica_id: number; scelta: SceltaDellAcconto }>) s.acconti[chiaveDellAcconto(a)] = a.scelta;
    }
    for (const c of carte) {
        if (c.chiave === 'acconti') for (const a of c.persone) if (a.scelta) s.acconti[chiaveDellAcconto(a)] = a.scelta;
        if (c.chiave === 'riparto' && c.scelta) s.riparto = c.scelta;
        if (c.chiave === 'rate_mai_emesse' && c.scelta) s.rate_mai_emesse = c.scelta;
        if (c.chiave === 'gestione' && c.scelta) s.gestioni[c.gestione_id] = c.scelta;
        if (c.chiave === 'accordo' && c.scelta) s.accordi[c.accordo_id] = c.scelta;
        if (c.chiave === 'saldo' && c.scelta) s.saldi[c.saldo_id] = c.scelta;
        if (c.chiave === 'inquilino') {
            // Su un credito l'importo salvato ha il meno, che il campo non fa scrivere: il segno è quello della parte, e lo rimette il server (Coda 1220).
            s.inquilini[chiaveDellInquilino(c)] = { scelta: c.scelta, importo: c.importo_inquilino === null ? '' : inEuro(Math.abs(c.importo_inquilino)), nota: c.nota ?? '' };
        }
        // Il server rimanda la scelta che ha letto (quelle rifatte con «Rifai le scelte»): «Per unità» è di serie e non si scrive.
        if (c.chiave === 'compensa') {
            for (const p of c.persone) {
                if (p.scelta !== 'unita') s.compensa[p.anagrafica_id] = { scelta: p.scelta, importi: p.importi ? Object.fromEntries(Object.entries(p.importi).map(([k, v]) => [k, inEuro(v)])) : null };
            }
        }
    }

    return s;
}

/** I centesimi come si scrivono in un campo: «50,00». */
const inEuro = (centesimi: number): string => (centesimi / 100).toFixed(2).replace('.', ',');

/* -------------------------------------------------
 * Le unità della stessa persona (Coda 1057)
 * ------------------------------------------------- */

/** La scelta che vale per la persona: la casella dove non cambia niente vale «Compensa», «Compensa» senza unità nella stessa gestione vale «Per unità» (come il server). */
export function modoDelCompenso(p: PersonaDaCompensare, s: Scelte): SceltaDelCompenso {
    const voluta = s.compensa[p.anagrafica_id]?.scelta ?? 'unita';
    if (voluta === 'anche_fra_gestioni' && p.ha_fra) return 'anche_fra_gestioni';
    if (voluta !== 'unita' && p.ha_stessa) return 'compensa';

    return 'unita';
}

/** Cambia la scelta di una persona: le cifre scritte a mano si perdono, e si riparte dalla proposta. */
export function scegliIlCompenso(s: Scelte, p: Pick<PersonaDaCompensare, 'anagrafica_id'>, scelta: SceltaDelCompenso): void {
    if (scelta === 'unita') delete s.compensa[p.anagrafica_id];
    else s.compensa[p.anagrafica_id] = { scelta, importi: null };
}

/** Le cifre che ogni unità a debito prende, in centesimi: quelle scritte a mano, o la proposta. Con «Per unità», nessuna. */
export function cifreDelCompenso(p: PersonaDaCompensare, s: Scelte): Record<string, number> {
    const modo = modoDelCompenso(p, s);
    const proposta = modo === 'unita' ? null : p.proposte[modo];
    if (!proposta) return {};
    const scritte = modo === 'compensa' ? s.compensa[p.anagrafica_id]?.importi : null;
    if (!scritte) return { ...proposta.importi };
    // Le cifre scritte contano solo nei gruppi con i campi: gli altri seguono la proposta, come sul server.
    const daiCampi = new Set(proposta.gruppi.filter((g) => g.campi).flatMap((g) => g.chiavi));

    return Object.fromEntries(Object.entries(proposta.importi).map(([k, v]) => [k, daiCampi.has(k) ? centesimiDaImporto(scritte[k] ?? '') : v]));
}

/** Le cifre sono diverse dalla proposta in proporzione? */
export function scrittoAMano(p: PersonaDaCompensare, s: Scelte): boolean {
    const modo = modoDelCompenso(p, s);
    if (modo !== 'compensa' || !s.compensa[p.anagrafica_id]?.importi || !p.proposte.compensa) return false;
    const cifre = cifreDelCompenso(p, s);

    return Object.entries(p.proposte.compensa.importi).some(([k, v]) => cifre[k] !== v);
}

/** Che cosa non va in un gruppo di campi: la somma che non fa il totale, e le unità che prendono più del loro debito. */
export interface TotaleDelGruppo { somma: number; totale: number; torna: boolean; troppe: string[] }

/** I gruppi dei campi della scelta che vale, con la somma di adesso. */
export function gruppiDelCompenso(p: PersonaDaCompensare, s: Scelte): Array<PropostaDelCompenso['gruppi'][number] & TotaleDelGruppo> {
    const modo = modoDelCompenso(p, s);
    const proposta = modo === 'unita' ? null : p.proposte[modo];
    if (!proposta) return [];
    const cifre = cifreDelCompenso(p, s);
    const debito = Object.fromEntries(p.righe.map((r) => [r.chiave, r.importo]));

    return proposta.gruppi.map((g) => {
        const somma = g.chiavi.reduce((x, k) => x + (cifre[k] ?? 0), 0);
        const troppe = g.chiavi.filter((k) => (cifre[k] ?? 0) < 0 || (cifre[k] ?? 0) > (debito[k] ?? 0));

        return { ...g, somma, torna: somma === g.totale && troppe.length === 0, troppe };
    });
}

/** La divisione di una persona torna? Con «Per unità» o con la proposta, sempre. */
export const divisioneCheTorna = (p: PersonaDaCompensare, s: Scelte): boolean => gruppiDelCompenso(p, s).every((g) => g.torna);

/** «La divisione del credito di Mario Rossi non torna»: per la riga in fondo alla pagina, la prima persona con le cifre sbagliate; `null` se tornano tutte. */
export function divisioneCheNonTorna(carte: Carta[], s: Scelte): string | null {
    for (const c of carte) {
        if (c.chiave !== 'compensa') continue;
        const p = c.persone.find((x) => !divisioneCheTorna(x, s));
        if (p) return `La divisione del credito di ${p.nome} non torna`;
    }

    return null;
}

/** Il campo di «Due importi» è un importo? Vuoto o «abc» no: la scelta resta da fare, e non vale «€ 0,00». «0,00» scritto davvero sì. */
export function eUnImporto(scritto: string | null | undefined): boolean {
    const testo = (scritto ?? '').trim();
    if (testo === '') return false;
    const numero = testo.includes(',') ? testo.replace(/\./g, '').replace(',', '.') : testo;

    return Number.isFinite(Number(numero));
}

/** Una carta ha la sua scelta? Quella dell'inquilino con «Due importi» vuole anche l'importo, che non può essere più della sua parte. */
export function haLaScelta(c: Carta, s: Scelte): boolean {
    switch (c.chiave) {
        case 'riparto': return s.riparto !== null;
        case 'fondi': return !c.da_scegliere;
        case 'rate_mai_emesse': return s.rate_mai_emesse !== null;
        case 'gestione': return s.gestioni[c.gestione_id] !== undefined;
        case 'accordo': return s.accordi[c.accordo_id] !== undefined;
        case 'saldo': return s.saldi[c.saldo_id] !== undefined;
        case 'acconti': return c.persone.every((a) => s.acconti[chiaveDellAcconto(a)] !== undefined);
        // Facoltativa: «Per unità» è già una scelta; manca solo se le cifre scritte a mano non tornano.
        case 'compensa': return c.persone.every((p) => divisioneCheTorna(p, s));
        case 'inquilino': {
            const x = s.inquilini[chiaveDellInquilino(c)];

            return !!x && x.scelta !== null && (x.scelta !== 'due_importi' || dueImporti(c.parte, x.importo) !== null);
        }
    }
}

/** Le carte che aspettano ancora una scelta. */
export const daScegliere = (carte: Carta[], s: Scelte): number => carte.filter((c) => !haLaScelta(c, s)).length;

/** Ciò che il clic e la rilettura mandano: solo le scelte fatte, con l'importo di «Due importi» in euro. */
export function scelteDaMandare(carte: Carta[], s: Scelte): Record<string, unknown> {
    const fuori: Record<string, unknown> = {};
    if (s.riparto) fuori.riparto = s.riparto;
    if (s.rate_non_pagate) fuori.rate_non_pagate = s.rate_non_pagate;
    if (s.rate_mai_emesse) fuori.rate_mai_emesse = s.rate_mai_emesse;
    if (Object.keys(s.gestioni).length) fuori.gestioni = s.gestioni;
    if (Object.keys(s.accordi).length) fuori.accordi = s.accordi;
    if (Object.keys(s.saldi).length) fuori.saldi = s.saldi;
    const acconti = carte.flatMap((c) => (c.chiave === 'acconti' ? c.persone : []))
        .filter((a) => s.acconti[chiaveDellAcconto(a)] !== undefined)
        .map((a) => ({ gestione_id: a.gestione_id, anagrafica_id: a.anagrafica_id, scelta: s.acconti[chiaveDellAcconto(a)] }));
    if (acconti.length) fuori.acconti = acconti;
    const inquilini = carte.flatMap((c) => {
        if (c.chiave !== 'inquilino') return [];
        const x = s.inquilini[chiaveDellInquilino(c)];
        if (!x || x.scelta === null) return [];

        return [{ gestione_id: c.gestione_id, immobile_id: c.immobile_id, anagrafica_id: c.anagrafica_id, scelta: x.scelta, importo_inquilino: x.scelta === 'due_importi' && eUnImporto(x.importo) ? x.importo : null, nota: x.nota }];
    });
    if (inquilini.length) fuori.inquilini = inquilini;
    // Le unità della stessa persona: solo chi non è «Per unità», con le cifre in euro come si scrivono (il server le fa centesimi una volta sola).
    const compensa = carte.flatMap((c) => (c.chiave === 'compensa' ? c.persone : [])).flatMap((p) => {
        const modo = modoDelCompenso(p, s);
        if (modo === 'unita') return [];
        const importi = modo === 'compensa' ? s.compensa[p.anagrafica_id]?.importi : null;

        return [{ anagrafica_id: p.anagrafica_id, scelta: modo, ...(importi ? { importi } : {}) }];
    });
    if (compensa.length) fuori.compensa = compensa;

    return fuori;
}

/** Il passo che segue o precede quello dato, secondo i passi che ci sono. */
export const passoDopo = (passi: Passo[], chiave: string, verso: 1 | -1): Passo | null => {
    const i = passi.findIndex((p) => p.chiave === chiave);

    return passi[i + verso] ?? null;
};

/* -------------------------------------------------
 * I cassetti: una prop facoltativa sola, `cassetto`, che il server manda solo quando la pagina la chiede (`tipo:id`)
 * ------------------------------------------------- */
export type Cassetto =
    | { tipo: 'controlli'; titolo: string; sotto: string; controlli: Array<{ id: string; nome: string; esito: string; breve: string | null; nota: string | null }>; evidenzia: string | null; href: string }
    | { tipo: 'fatture_da_pagare'; titolo: string; sotto: string; href: string;
        fatture: Array<{ fattura_id: number; data: string; numero: string; fornitore: string; importo: number; da_pagare: number; pagata_il: string | null; cassetto: string }> }
    | { tipo: 'sforo'; titolo: string; sotto: string; voci: Array<{ voce: string; preventivo: number; speso: number; oltre: number }>; href: string }
    | { tipo: 'fatture_voce'; titolo: string; sotto: string; href: string; anni: Array<{ anno: string; fornitore: string; mesi: number[] }>;
        fatture: Array<{ fattura_id: number; data: string; numero: string; fornitore: string; importo: number; cassetto: string }> }
    | ({ tipo: 'fattura'; titolo: string; sotto: string; righe: Array<{ etichetta: string; valore: string; badge?: string | null }>; href: string;
        /** Solo dal cassetto `dopo:…`: la registrazione della fattura in dare e avere. */
        registrazione?: Array<{ conto: string; dare: number; avere: number }> } & DopoLApprovazione)
    | ({ tipo: 'scrittura'; titolo: string; sotto: string; righe: Array<{ conto: string; dare: number; avere: number }>; href: string | null;
        /** L'etichetta del collegamento in fondo, quando non è «Apri la registrazione» («Apri il pagamento»). */
        apri?: string } & DopoLApprovazione)
    | { tipo: 'estratto'; titolo: string; sotto: string; href: string;
        rate: Array<{ gestione: string; piano: string; numero: number; scadenza: string | null; chiesto: number; pagato: number; resta: number; portata: boolean }>;
        totali: { chiesto: number; pagato: number; resta: number } };

/** Ciò che il cassetto `dopo:{cosa}:{id}` aggiunge a una fattura o a una registrazione: quando è successo, che cosa puoi fare, e la nota dello storno. */
export interface DopoLApprovazione {
    avviso?: { titolo: string; testo: string };
    che_fare?: Array<{ titolo: string; testo: string }>;
    nota?: string | null;
}

/** Le tre viste che la pagina sa già e non chiede al server: l'elenco di «Chi sono», il verbale e l'elenco intero delle registrazioni dopo l'approvazione. */
export const CASSETTI_DELLA_PAGINA = ['chi', 'verbale', 'registrazioni'] as const;
export const eDellaPagina = (chiave: string): boolean => (CASSETTI_DELLA_PAGINA as readonly string[]).includes(chiave);

/** Un cassetto aperto nella pila: chi sta in cima si vede, e «‹ Torna a …» scende di uno. */
export interface VoceDellaPila { chiave: string; titolo: string }

/** Il testo di «‹ Torna a …» per il cassetto sotto quello che si vede. */
export function tornaA(sotto: VoceDellaPila | undefined, cassetto: Cassetto | null | undefined): string | null {
    if (!sotto) return null;
    if (sotto.chiave === 'chi') return 'Torna all\'elenco';
    if (sotto.chiave === 'registrazioni') return 'Torna alle registrazioni';
    if (cassetto?.tipo === 'fatture_voce') return `Torna alle fatture di ${cassetto.titolo.split(':')[0]}`;
    if (cassetto?.tipo === 'fatture_da_pagare') return 'Torna alle fatture da pagare';
    if (cassetto?.tipo === 'controlli') return 'Torna ai controlli';

    return `Torna a «${sotto.titolo}»`;
}

/* -------------------------------------------------
 * Le frasi delle scelte, scritte con i nomi e le cifre veri
 * ------------------------------------------------- */
type Euro = (centesimi: number) => string;
type DellInquilino = { nome: string; parte: number; a_chi: string[]; proprietari?: string };

/** Chi ha le rate dell'unità: «Paola Galli», o i nomi uniti con « e ». */
export const proprietariDi = (c: Pick<DellInquilino, 'a_chi' | 'proprietari'>): string => c.proprietari ?? c.a_chi.join(' e ');

/** Che cosa fa ogni scelta per un inquilino, e la riga grigia sotto: le frasi della bozza, con i nomi veri. */
export function paroleDellInquilino(c: DellInquilino, nuovo: string, euro: Euro): Record<SceltaDellInquilino, { cosa: string; nota: string | null }> {
    const p = proprietariDi(c);
    const parte = euro(c.parte);
    if (c.parte < 0) {
        // Una parte a credito: non c'è niente da chiedere né da rimborsare, il credito è dell'inquilino (come nel foglio di chi ha le rate).
        const credito = euro(-c.parte);

        return {
            proprietario_rimborsa: { cosa: `Il credito di ${credito} è compreso nel saldo di ${p}, ma spetta a ${c.nome}.`, nota: `Il foglio di ${p} lo scrive: «comprende un credito di ${credito} che spetta a ${c.nome}».` },
            inquilino: { cosa: `Il credito di ${credito} va nel saldo di ${c.nome}, che ha un saldo suo ${annoDetto(nuovo, 'nel')}.`, nota: `${p} non c'entra.` },
            fra_loro: { cosa: `Il credito di ${credito} è compreso nel saldo di ${p}, regolato fra voi.`, nota: `Il foglio di ${p} dice «regolato fra voi».` },
            due_importi: { cosa: `Una parte del credito va nel saldo di ${c.nome}, il resto resta compreso in quello di ${p}.`, nota: `Scrivi la parte di ${c.nome}: quella di ${p} si calcola.` },
        };
    }

    return {
        proprietario_rimborsa: { cosa: `Il condominio chiede ${parte} a ${p}. ${c.nome} glieli rimborsa, fuori dal condominio.`, nota: `Il foglio di ${p} e il prospetto degli oneri accessori lo scrivono.` },
        inquilino: { cosa: `Il condominio chiede ${parte} a ${c.nome}, con un saldo suo ${annoDetto(nuovo, 'nel')}.`, nota: `${p} non c'entra.` },
        fra_loro: { cosa: `Il condominio chiede ${parte} a ${p}, e ${c.nome} non glieli rimborsa.`, nota: `Il foglio di ${p} dice «regolati fra voi».` },
        due_importi: { cosa: `Una parte la paga ${c.nome} al condominio, il resto lo paga ${p} e se lo fa rimborsare.`, nota: `Scrivi la parte di ${c.nome}: quella di ${p} si calcola.` },
    };
}

/**
 * «Due importi»: la parte dell'inquilino come l'ha scritta l'amministratore e quella del proprietario, che si calcola. Le due cifre hanno il segno della parte: su un credito
 * l'importo vale anche scritto senza il meno, come in «Conguaglio» (Code 865 e 1220). `null` se la cifra non c'è, non è un importo o è più della parte: la scelta resta da fare.
 */
export function dueImporti(parte: number, scritto: string): { inquilino: number; proprietario: number } | null {
    if (!eUnImporto(scritto)) return null;
    const centesimi = centesimiDaImporto(scritto);
    const quanto = parte < 0 ? Math.abs(centesimi) : centesimi;
    if (quanto < 0 || quanto > Math.abs(parte)) return null;
    const inquilino = parte < 0 ? 0 - quanto : quanto;

    return { inquilino, proprietario: parte - inquilino };
}

/** «La rata 2 del 2025», «Le rate 2 e 3 del 2025»: i numeri delle rate mai emesse, senza ripetere quelli di piani diversi. */
/** «risulta «portata nel 2027»», e con più rate «risultano «portate nel 2027»»: l'etichetta che hanno poi le rate (`anni` è «2027» o «2026/2027»). */
export function risultanoPortate(quante: number, anni: string): string {
    return quante === 1 ? `risulta «portata nel ${anni}»` : `risultano «portate nel ${anni}»`;
}

export function fraseDelleRate(rate: Array<{ numero: number }>, anno: string): string {
    const numeri = [...new Set(rate.map((r) => r.numero))].sort((a, b) => a - b);
    if (numeri.length === 1) return `La rata ${numeri[0]} ${annoDetto(anno, 'del')}`;

    return `Le rate ${numeri.slice(0, -1).join(', ')} e ${numeri[numeri.length - 1]} ${annoDetto(anno, 'del')}`;
}

/** «Rata 4 del 2025» per la riga del mini prospetto: la frase del server senza l'articolo. */
export const rigaDelleRate = (frase: string): string => {
    const senza = frase.replace(/^(La|Le) /, '');

    return senza.charAt(0).toUpperCase() + senza.slice(1);
};
