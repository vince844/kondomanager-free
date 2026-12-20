// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
/**
 * L'Action inbox fuori dalla pagina e senza Chart.js: le frasi delle card e delle righe, le schede e l'ordine dell'elenco, i gruppi con «e altri N» e
 * «Mostrati N di M», i filtri attivi, i parametri dell'indirizzo, i dati e le opzioni dei due grafici con le cifre sulle barre, le descrizioni per chi non vede
 * i grafici e la card «Sei mesi» mentre i condomini arrivano.
 *
 * I numeri arrivano tutti dal server (`ActionInboxController`, con la regola di «scaduto» di `FasceDeiCompiti`): qui non si conta niente dalla pagina
 * caricata, si scrive.
 */
import type { CompitoConRisposte } from '@/lib/inbox/risposteDelCompito';

export type Fascia = 'oltre_90' | 'da_31_a_90' | 'ultimi_30' | 'prossimi_7' | 'fra_8_e_30' | 'oltre_30' | 'segnalazioni' | 'bonifici' | 'da_moderare' | 'da_decidere';
export type Gruppo = 'da_decidere' | 'scaduti' | 'segnalazioni' | 'bonifici' | 'da_moderare' | 'avanti';
export type Scheda = 'tutti' | 'scaduti' | 'in_arrivo';

export interface Conteggi { all: number; scaduti: number; settimana: number; entro_30: number; bonifici: number; segnalazioni: number; da_moderare?: number; piu_vecchio: string | null }
/** Una barra per età: gli scaduti o quelli in arrivo (`valore`) e, nelle tre del passato, i compiti senza scadenza arrivati in quel periodo (la 982). */
export interface BarraEta { chiave: Fascia; etichetta: string; valore: number; scaduti: boolean; senza_scadenza?: number }
export interface BarraTipo { tipo: string; etichetta: string; valore: number }
export interface Grafici { eta: BarraEta[]; tipi: BarraTipo[]; fuori: { da_decidere?: number; segnalazioni?: number; bonifici: number; da_moderare?: number; oltre_30: number } }
export interface Dove { condominio_id: number | null; nome: string; valore: number }
export interface Schede { tutti: number; scaduti: number; in_arrivo: number }
export interface Gruppi { da_decidere?: number; scaduti: number; segnalazioni?: number; bonifici: number; da_moderare?: number; avanti: number }
/** I filtri dell'indirizzo; `mie` è «Le mie» (la 487 del registro delle decisioni): solo i compiti delle segnalazioni assegnate a chi guarda. */
export interface Filtri { quando: string | null; tipo: string | null; tipo_nome?: string | null; cerca: string | null; ordine: string; condominio_id: number | null; mie?: boolean; scheda?: Scheda }

export interface RigaCompito extends CompitoConRisposte {
    titolo: string;
    sotto: string;
    /** La riga sotto è la prima riga della descrizione, l'incipit (per esempio di una segnalazione), e non la rata o la cifra del tipo. */
    sotto_dalla_descrizione?: boolean;
    description?: string | null;
    date: string;
    giorno: string;
    giorni: number;
    fascia: Fascia;
    gruppo: Gruppo;
    condominio: string;
    condominio_id: number | null;
    azione: { testo: string; url: string | null };
    /** La priorità di una segnalazione, per il badge: solo «urgente» e «alta». */
    priorita?: 'urgente' | 'alta' | null;
    /** Chi segue la segnalazione del compito (la 487 del registro delle decisioni); null per gli altri compiti. `attivo` falso: non ha più il pannello, o è sospeso. */
    assegnata?: Assegnata | null;
    context?: { anagrafica_nome: string | null; action_url: string | null; related_id: number | null; apri?: string | null };
}
export interface Assegnata { nome: string | null; te: boolean; attivo: boolean }
export interface GruppoInAnteprima { gruppo: Gruppo; numero: number; righe: RigaCompito[] }

export const TITOLO = 'Da fare';

/** L'etichetta dei precaricamenti dell'Action inbox (le schede, le card, i gruppi, le statistiche): ogni risposta a un compito li svuota. */
export const ETICHETTA_PRECARICAMENTI = 'action-inbox';

/** Le schede dell'elenco e il loro filtro per data. */
export const SCHEDE: ReadonlyArray<{ chiave: Scheda; etichetta: string; quando: string | null }> = [
    { chiave: 'tutti', etichetta: 'Tutti', quando: null },
    { chiave: 'scaduti', etichetta: 'Scaduti', quando: 'scaduti' },
    { chiave: 'in_arrivo', etichetta: 'In arrivo', quando: 'in_arrivo' },
];

/** Gli ordini dell'elenco: il valore nell'indirizzo e il nome nel menu. */
export const ORDINI: ReadonlyArray<{ valore: string; etichetta: string }> = [
    { valore: 'vecchi', etichetta: 'I più vecchi prima' },
    { valore: 'recenti', etichetta: 'I più recenti prima' },
    { valore: 'condominio', etichetta: 'Per condominio' },
];
export const ORDINE_DI_SERIE = 'vecchi';

/** La ricerca: il segnaposto, corto, e il nome per chi non vede il campo, che dice dove cerca. */
export const SEGNAPOSTO_RICERCA = 'Cerca fra i compiti';
export const ETICHETTA_RICERCA = 'Cerca fra i compiti per titolo, condominio o persona';

/** Le barre del grafico «Da quanto aspettano», nell'ordine. */
export const FASCE_DEL_GRAFICO: Fascia[] = ['oltre_90', 'da_31_a_90', 'ultimi_30', 'prossimi_7', 'fra_8_e_30'];

/** Le etichette delle barre su due righe, per intero. */
const ETICHETTE_SU_DUE_RIGHE: Record<string, [string, string]> = {
    oltre_90: ['oltre 90', 'giorni fa'],
    da_31_a_90: ['da 31 a 90', 'giorni fa'],
    ultimi_30: ['ultimi', '30 giorni'],
    prossimi_7: ['prossimi', '7 giorni'],
    fra_8_e_30: ['fra 8 e', '30 giorni'],
};

/**
 * Il pezzo a righe di una barra del passato (la 982 e la 984 del registro delle decisioni): i compiti senza scadenza arrivati in quel periodo. La chiave è anche il filtro
 * dell'elenco, come `FasceDeiCompiti::SENZA_SCADENZA`.
 */
export const chiaveSenzaScadenza = (fascia: string): string => `senza_scadenza_${fascia}`;

/** Il nome di una barra scelta come filtro, sopra l'elenco. */
const NOMI_DELLE_FASCE: Record<string, string> = {
    oltre_90: 'Oltre 90 giorni fa', da_31_a_90: 'Da 31 a 90 giorni', ultimi_30: 'Ultimi 30 giorni', prossimi_7: 'Prossimi 7 giorni', fra_8_e_30: 'Fra 8 e 30 giorni',
    senza_scadenza_oltre_90: 'Senza scadenza, oltre 90 giorni fa', senza_scadenza_da_31_a_90: 'Senza scadenza, da 31 a 90 giorni',
    senza_scadenza_ultimi_30: 'Senza scadenza, ultimi 30 giorni',
};

/** Il pezzo a righe nel riquadro al passaggio del mouse e nella descrizione per chi non vede il grafico. */
const FRASI_ARRIVATI: Record<string, string> = {
    oltre_90: 'oltre 90 giorni fa', da_31_a_90: 'da 31 a 90 giorni fa', ultimi_30: 'negli ultimi 30 giorni',
};
/** «arrivato» con un compito solo, «arrivati» con più compiti. */
const arrivati = (fascia: string, n: number): string => `${n === 1 ? 'arrivato' : 'arrivati'} ${FRASI_ARRIVATI[fascia] ?? ''}`.trim();

/** Le barre nella descrizione per chi non vede il grafico. */
const FRASI_DESCRIZIONE: Record<string, string> = {
    oltre_90: 'scaduti da oltre 90 giorni', da_31_a_90: 'da 31 a 90 giorni', ultimi_30: 'negli ultimi 30 giorni', prossimi_7: 'nei prossimi 7 giorni', fra_8_e_30: 'fra 8 e 30 giorni',
};

/** Una cifra all'italiana, con il punto anche nelle quattro cifre («1.250»: `toLocaleString('it-IT')` scrive «1250»). */
export const numero = (n: number): string => new Intl.NumberFormat('it-IT', { useGrouping: 'always' } as Intl.NumberFormatOptions).format(n);

/** «29/12/2025». */
export const giornoItaliano = (g: string | null): string => (g ? g.slice(0, 10).split('-').reverse().join('/') : '');

/** I giorni della riga: «da 322 giorni», «da ieri», «oggi», «domani», «fra 12 giorni». */
export function testoQuando(giorni: number): string {
    if (giorni < -1) return `da ${numero(-giorni)} giorni`;
    if (giorni === -1) return 'da ieri';
    if (giorni === 0) return 'oggi';
    if (giorni === 1) return 'domani';

    return `fra ${numero(giorni)} giorni`;
}

/** L'icona e il colore del tipo: l'icona è una chiave, che la riga traduce nel suo disegno. */
const ASPETTI: Record<string, { icona: string; colore: string }> = {
    emissione_rata: { icona: 'emissione', colore: 'bg-indigo-50 text-indigo-600 dark:bg-indigo-950/50 dark:text-indigo-300' },
    emissione_rata_sopravvenienza: { icona: 'emissione', colore: 'bg-indigo-50 text-indigo-600 dark:bg-indigo-950/50 dark:text-indigo-300' },
    controllo_incassi: { icona: 'incassi', colore: 'bg-emerald-50 text-emerald-600 dark:bg-emerald-950/50 dark:text-emerald-300' },
    verifica_pagamento: { icona: 'bonifico', colore: 'bg-sky-50 text-sky-600 dark:bg-sky-950/50 dark:text-sky-300' },
    pagamento_fornitore: { icona: 'fattura', colore: 'bg-amber-50 text-amber-600 dark:bg-amber-950/50 dark:text-amber-300' },
    gia_versato_acconto_dichiarato: { icona: 'fattura', colore: 'bg-amber-50 text-amber-600 dark:bg-amber-950/50 dark:text-amber-300' },
    versamento_ritenuta: { icona: 'f24', colore: 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300' },
    f24: { icona: 'f24', colore: 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300' },
    scoperto_documentato: { icona: 'quote', colore: 'bg-violet-50 text-violet-600 dark:bg-violet-950/50 dark:text-violet-300' },
    eccedenza_gia_versato_rilevata: { icona: 'quote', colore: 'bg-violet-50 text-violet-600 dark:bg-violet-950/50 dark:text-violet-300' },
    pianifica_ripianamento_deficit: { icona: 'deficit', colore: 'bg-rose-50 text-rose-600 dark:bg-rose-950/50 dark:text-rose-300' },
    convocazione_urgenza: { icona: 'assemblea', colore: 'bg-rose-50 text-rose-600 dark:bg-rose-950/50 dark:text-rose-300' },
    ratifica_sforo: { icona: 'assemblea', colore: 'bg-rose-50 text-rose-600 dark:bg-rose-950/50 dark:text-rose-300' },
    memo_assemblea: { icona: 'assemblea', colore: 'bg-sky-50 text-sky-600 dark:bg-sky-950/50 dark:text-sky-300' },
    spedire_convocazione: { icona: 'assemblea', colore: 'bg-sky-50 text-sky-600 dark:bg-sky-950/50 dark:text-sky-300' },
    ricevute_mancanti: { icona: 'assemblea', colore: 'bg-amber-50 text-amber-600 dark:bg-amber-950/50 dark:text-amber-300' },
    nuovo_titolare_non_convocato: { icona: 'assemblea', colore: 'bg-amber-50 text-amber-600 dark:bg-amber-950/50 dark:text-amber-300' },
    registrare_verbale: { icona: 'assemblea', colore: 'bg-sky-50 text-sky-600 dark:bg-sky-950/50 dark:text-sky-300' },
    trasmettere_verbale: { icona: 'assemblea', colore: 'bg-sky-50 text-sky-600 dark:bg-sky-950/50 dark:text-sky-300' },
    riaprire_sala: { icona: 'assemblea', colore: 'bg-sky-50 text-sky-600 dark:bg-sky-950/50 dark:text-sky-300' },
    sala_in_corso: { icona: 'assemblea', colore: 'bg-amber-50 text-amber-600 dark:bg-amber-950/50 dark:text-amber-300' },
    due_versioni: { icona: 'assemblea', colore: 'bg-amber-50 text-amber-600 dark:bg-amber-950/50 dark:text-amber-300' },
    da_decidere_in_sala: { icona: 'assemblea', colore: 'bg-amber-50 text-amber-600 dark:bg-amber-950/50 dark:text-amber-300' },
    delibera_da_eseguire: { icona: 'assemblea', colore: 'bg-sky-50 text-sky-600 dark:bg-sky-950/50 dark:text-sky-300' },
    delibera_respinta: { icona: 'assemblea', colore: 'bg-rose-50 text-rose-600 dark:bg-rose-950/50 dark:text-rose-300' },
    segnalazione_guasto: { icona: 'segnalazione', colore: 'bg-orange-50 text-orange-600 dark:bg-orange-950/50 dark:text-orange-300' },
    commento: { icona: 'commento', colore: 'bg-indigo-50 text-indigo-600 dark:bg-indigo-950/50 dark:text-indigo-300' },
    da_moderare: { icona: 'commento', colore: 'bg-indigo-50 text-indigo-600 dark:bg-indigo-950/50 dark:text-indigo-300' },
    allegato: { icona: 'allegato', colore: 'bg-indigo-50 text-indigo-600 dark:bg-indigo-950/50 dark:text-indigo-300' },
    // L'avviso di un errore dalla pagina d'errore (1.12.0-beta.14, la 698 del registro delle decisioni): rosso, il guasto, come l'icona della pagina d'errore.
    errore_avvisato: { icona: 'errore', colore: 'bg-rose-50 text-rose-600 dark:bg-rose-950/50 dark:text-rose-300' },
    email_ferme: { icona: 'email', colore: 'bg-amber-50 text-amber-600 dark:bg-amber-950/50 dark:text-amber-300' },
    // Le richieste dal profilo del portale (1.13.0-beta.5): eliminare l'account, correggere i dati.
    richiesta_eliminazione_account: { icona: 'email', colore: 'bg-rose-50 text-rose-600 dark:bg-rose-950/50 dark:text-rose-300' },
    richiesta_correzione_dati: { icona: 'email', colore: 'bg-sky-50 text-sky-600 dark:bg-sky-950/50 dark:text-sky-300' },
};
const ASPETTO_DI_SERIE = { icona: 'scadenza', colore: 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300' };
export const aspettoDelTipo = (tipo: string): { icona: string; colore: string } => ASPETTI[tipo] ?? ASPETTO_DI_SERIE;

const TITOLI_DEI_GRUPPI: Record<Gruppo, string> = { da_decidere: 'Da decidere', scaduti: 'Scaduti', segnalazioni: 'Segnalazioni aperte', bonifici: 'Bonifici da verificare', da_moderare: 'Da moderare', avanti: 'Più avanti' };
export const titoloDelGruppo = (g: Gruppo): string => TITOLI_DEI_GRUPPI[g];

export type VoceDellElenco = { tipo: 'gruppo'; gruppo: Gruppo; titolo: string; numero: number } | { tipo: 'riga'; riga: RigaCompito };

/** Le righe con la testata del loro gruppo davanti alla prima: il numero è quello del server, non delle righe caricate. */
export function righeConIGruppi(righe: readonly RigaCompito[], gruppi: Gruppi): VoceDellElenco[] {
    const voci: VoceDellElenco[] = [];
    let ultimo: Gruppo | null = null;
    for (const riga of righe) {
        if (riga.gruppo !== ultimo) {
            voci.push({ tipo: 'gruppo', gruppo: riga.gruppo, titolo: titoloDelGruppo(riga.gruppo), numero: gruppi[riga.gruppo] ?? 0 });
            ultimo = riga.gruppo;
        }
        voci.push({ tipo: 'riga', riga });
    }

    return voci;
}

const UNO_E_TANTI: Record<Gruppo, [string, string]> = {
    da_decidere: ['e un altro da decidere', 'e altri N da decidere'],
    scaduti: ['e un altro scaduto', 'e altri N scaduti'],
    segnalazioni: ['e un\'altra segnalazione aperta', 'e altre N segnalazioni aperte'],
    bonifici: ['e un altro bonifico da verificare', 'e altri N bonifici da verificare'],
    da_moderare: ['e un altro da moderare', 'e altri N da moderare'],
    avanti: ['e un altro più avanti', 'e altri N più avanti'],
};

/** Sotto l'anteprima di un gruppo: «e altri 100 scaduti», «e altre 3 segnalazioni aperte». */
export function testoEAltri(gruppo: Gruppo, quanti: number): string {
    const [uno, tanti] = UNO_E_TANTI[gruppo];

    return quanti === 1 ? uno : tanti.replace('N', numero(quanti));
}

/**
 * La data della riga: il giorno del compito, e per una segnalazione il giorno in cui è stata aperta («aperta il 22/02/2026»), perché una segnalazione non
 * ha una scadenza; per ciò che è da decidere o da moderare il giorno da cui aspetta («dal 16/11/2026»), grigio come i giorni.
 */
export const testoDellaData = (r: Pick<RigaCompito, 'gruppo' | 'giorno'>): string => (r.gruppo === 'segnalazioni' ? `aperta il ${giornoItaliano(r.giorno)}`
    : r.gruppo === 'da_moderare' || r.gruppo === 'da_decidere' ? `dal ${giornoItaliano(r.giorno)}` : giornoItaliano(r.giorno));

/** In fondo all'elenco: «Mostrati 9 di 113». */
/**
 * Un indirizzo del sito («/admin/…»): la prossima azione si apre con un collegamento di Inertia, con il prefetch. Un indirizzo di un'altra origine (o un
 * indirizzo intero salvato in un compito di prima) resta un collegamento normale: Inertia non lo può aprire.
 */
export const eDelSito = (url: string): boolean => url.startsWith('/') && !url.startsWith('//');

/** «Mostra altri 15», o quanti ne mancano se sono meno: con 18 compiti e 15 mostrati, «Mostra altri 3». */
export const testoMostraAltri = (mostrati: number, di: number): string => `Mostra altri ${numero(Math.max(1, Math.min(15, di - mostrati)))}`;

/** «e un altro tipo», «e altri 4 tipi»: i tipi oltre le 8 barre del grafico «Per tipo». */
export const testoAltriTipi = (n: number): string => (n === 1 ? 'e un altro tipo' : `e altri ${numero(n)} tipi`);

export const testoMostrati = (mostrati: number, di: number): string => `${mostrati === 1 ? 'Mostrato' : 'Mostrati'} ${numero(mostrati)} di ${numero(di)}`;

/** I parametri dell'indirizzo: senza i vuoti e senza l'ordine di serie. */
export function parametri(f: Pick<Filtri, 'quando' | 'tipo' | 'cerca' | 'ordine' | 'condominio_id'> & Pick<Partial<Filtri>, 'mie'>): Record<string, string | number> {
    const p: Record<string, string | number> = {};
    if (f.mie) p.mie = 1;
    if (f.quando) p.quando = f.quando;
    if (f.tipo) p.tipo = f.tipo;
    if (f.cerca) p.cerca = f.cerca;
    if (f.ordine && f.ordine !== ORDINE_DI_SERIE) p.ordine = f.ordine;
    if (f.condominio_id) p.condominio_id = f.condominio_id;

    return p;
}

/**
 * I filtri attivi sopra l'elenco, oltre la scheda e la ricerca (che si vedono da sé): la barra del grafico scelta dentro la sua scheda, e il tipo. Il nome del
 * tipo arriva dal server, come quello del grafico.
 */
export type FiltroAttivo = 'quando' | 'tipo' | 'mie';
export function filtriAttivi(f: Pick<Filtri, 'quando' | 'tipo' | 'cerca' | 'tipo_nome'> & Pick<Partial<Filtri>, 'mie'>, grafici?: Grafici): Array<{ chiave: FiltroAttivo; testo: string }> {
    const attivi: Array<{ chiave: FiltroAttivo; testo: string }> = [];
    // «Le mie» si toglie da sé, come gli altri (la 487 del registro delle decisioni).
    if (f.mie) attivi.push({ chiave: 'mie', testo: LE_MIE });
    if (f.quando && NOMI_DELLE_FASCE[f.quando]) attivi.push({ chiave: 'quando', testo: NOMI_DELLE_FASCE[f.quando] });
    if (f.tipo) attivi.push({ chiave: 'tipo', testo: f.tipo_nome ?? grafici?.tipi.find((t) => t.tipo === f.tipo)?.etichetta ?? f.tipo });

    return attivi;
}

/** Il nome del filtro «Le mie» (la 487 del registro delle decisioni). */
export const LE_MIE = 'Le mie';

/**
 * Chi segue la segnalazione di un compito, sotto il titolo (la 487 del registro delle decisioni): «assegnata a te», «assegnata a Anna Neri», «non assegnata». Chi non può
 * più riceverla lo dice come la scheda della segnalazione.
 */
export function testoAssegnata(a: Assegnata): string {
    if (a.nome === null) return 'non assegnata';
    if (a.te) return 'assegnata a te';
    return `assegnata a ${a.nome}`;
}
export const FRASE_NON_ATTIVO = 'non ha più accesso al pannello';

/** I tipi senza una scadenza (`FasceDeiCompiti::A_PARTE`): le email ferme da decidere, le segnalazioni, i bonifici segnalati e ciò che è da moderare. */
export const TIPI_SENZA_SCADENZA: readonly string[] = ['email_ferme', 'segnalazione_guasto', 'verifica_pagamento', 'da_moderare'];

/**
 * Un filtro per data e un tipo che insieme non trovano mai niente (la 985 del registro delle decisioni): una scheda, una barra del grafico per età o la card
 * «Prossimi 7 giorni» con un tipo senza scadenza; un pezzo a righe del grafico (i compiti senza scadenza, la 982) con un tipo che una scadenza ce l'ha. La
 * stessa regola nel server, `FasceDeiCompiti::inContrasto()`, per un indirizzo scritto a mano.
 */
export function filtriInContrasto(quando: string | null | undefined, tipo: string | null | undefined): boolean {
    if (!quando || !tipo) return false;
    const senzaScadenza = TIPI_SENZA_SCADENZA.includes(tipo);

    return quando.startsWith('senza_scadenza_') ? !senzaScadenza : senzaScadenza;
}

/**
 * Il cambio dei filtri con la regola «vince l'ultimo clic» (la 985 del registro delle decisioni): se il filtro nuovo non può stare con quello acceso,
 * quello acceso si spegne, invece di dare un elenco vuoto. Un tipo spegne la data, e l'elenco torna su «Tutti»; una data spegne il tipo. Le combinazioni
 * che possono trovare compiti restano sommate, e «Le mie» resta com'è: oltre alle segnalazioni tiene i memo assegnati, che hanno una data.
 */
export function conLUltimoClic(attuali: Pick<Filtri, 'quando' | 'tipo'>, cambia: Partial<Filtri>): Partial<Filtri> {
    const quando = 'quando' in cambia ? cambia.quando : attuali.quando;
    const tipo = 'tipo' in cambia ? cambia.tipo : attuali.tipo;
    if (!filtriInContrasto(quando, tipo)) return cambia;

    return 'tipo' in cambia ? { ...cambia, quando: null } : { ...cambia, tipo: null };
}

/** La scheda di una barra del grafico: togliere la barra lascia la sua scheda. */
export const schedaDellaFascia = (fascia: string): string | null =>
    (['oltre_90', 'da_31_a_90', 'ultimi_30'].includes(fascia) ? 'scaduti' : ['prossimi_7', 'fra_8_e_30'].includes(fascia) ? 'in_arrivo' : null);

/** I colori dei grafici, letti dal tema quando si disegna. */
/**
 * I colori delle barre del grafico per età, «più scuro, più urgente» (la 984 del registro delle decisioni): tre rossi per il passato, dal più vecchio, e due
 * azzurri per ciò che arriva, dal più vicino; provati con il validatore dei colori (un colore per parte, chiarezza in ordine, passi visibili). Nel tema scuro
 * la scala si rovescia: sul fondo nero risalta il colore più chiaro. Li leggono il grafico e la sua chiave.
 */
export const SCALA_DELLE_FASCE: Record<'chiaro' | 'scuro', Record<string, string>> = {
    chiaro: { oltre_90: 'rgb(153, 27, 27)', da_31_a_90: 'rgb(220, 38, 38)', ultimi_30: 'rgb(248, 113, 113)', prossimi_7: 'rgb(3, 105, 161)', fra_8_e_30: 'rgb(56, 189, 248)' },
    scuro: { oltre_90: 'rgb(252, 165, 165)', da_31_a_90: 'rgb(239, 68, 68)', ultimi_30: 'rgb(185, 28, 28)', prossimi_7: 'rgb(125, 211, 252)', fra_8_e_30: 'rgb(2, 132, 199)' },
};

/** Le righe oblique del pezzo dei compiti senza scadenza (la 984): il fondo e la riga, grigi, in chiaro e in scuro. Le leggono il grafico e la sua chiave. */
export const RIGHE_SENZA_SCADENZA: Record<'chiaro' | 'scuro', { fondo: string; riga: string }> = {
    chiaro: { fondo: 'rgb(226, 232, 240)', riga: 'rgb(100, 116, 139)' },
    scuro: { fondo: 'rgb(51, 65, 85)', riga: 'rgb(148, 163, 184)' },
};

/** Le fasce di ogni parte della chiave: tre quadratini per «scaduti», due per «in arrivo» (la 984). */
export const FASCE_SCADUTE_DEL_GRAFICO = ['oltre_90', 'da_31_a_90', 'ultimi_30'] as const;
export const FASCE_IN_ARRIVO_DEL_GRAFICO = ['prossimi_7', 'fra_8_e_30'] as const;

export interface ColoriDeiGrafici {
    /**
     * Il colore di ogni barra del grafico per età, «più scuro, più urgente» (la 984 del registro delle decisioni): tre rossi per il passato, dal più vecchio, e
     * due azzurri per ciò che arriva, dal più vicino. Nel tema scuro la scala si rovescia: sul fondo nero risalta il colore più chiaro.
     */
    fasce: Record<string, string>;
    barre: string; testo: string; griglia: string; cifre: string;
    /**
     * Il pezzo dei compiti senza scadenza (la 982): righe grigie oblique, un disegno di Chart.js (la 984), o un grigio pieno dove il disegno non si può fare;
     * attenuato, quando un'altra barra filtra. Il fondo della card serve allo stacco di 2 pixel fra il rosso e il pezzo sopra.
     */
    grigio?: string | CanvasPattern; grigioAttenuato?: string | CanvasPattern; fondo?: string;
}

/** Le scritte dei grafici: 12 pixel le cifre e l'asse, 11 le etichette delle età su due righe. */
export const PIXEL_CIFRE = 12;
export const PIXEL_ETICHETTE = 11;

/** Lo stesso colore, trasparente: le barre non scelte quando una barra filtra l'elenco. */
export function conAlfa(colore: string, alfa: number): string {
    const parti = colore.match(/rgba?\(([^)]+)\)/)?.[1].split(/[\s,/]+/).filter(Boolean).slice(0, 3);

    return parti && parti.length === 3 ? `rgba(${parti.join(', ')}, ${alfa})` : colore;
}

const ATTENUATA = 0.3;

/** Il grigio pieno dei compiti senza scadenza, se i colori non danno le righe. */
const GRIGIO_DI_RISERVA = 'rgb(148, 163, 184)';

/**
 * I dati del grafico «Da quanto aspettano»: cinque barre, rosse gli scaduti e azzurre quelle in arrivo; sopra il rosso, a righe grigie, i compiti senza scadenza
 * arrivati in quel periodo (la 982 del registro delle decisioni), staccati di 2 pixel. Gli angoli tondi stanno in cima a ogni barra. Con un pezzo scelto come
 * filtro (una fascia per il rosso o l'azzurro, `senza_scadenza_…` per le righe) gli altri si attenuano.
 */
export function datiEta(g: Grafici, colori: ColoriDeiGrafici, scelta: string | null) {
    const barre = FASCE_DEL_GRAFICO.map((f) => g.eta.find((b) => b.chiave === f) ?? { chiave: f, etichetta: f, valore: 0, scaduti: false });
    const base = colori.fasce;
    const grigi = barre.map((b) => b.senza_scadenza ?? 0);
    const grigio = colori.grigio ?? GRIGIO_DI_RISERVA;
    const grigioAttenuato = colori.grigioAttenuato ?? (typeof grigio === 'string' ? conAlfa(grigio, ATTENUATA) : grigio);
    const TONDO = { topLeft: 6, topRight: 6, bottomLeft: 0, bottomRight: 0 };
    const PIATTO = { topLeft: 0, topRight: 0, bottomLeft: 0, bottomRight: 0 };

    return {
        labels: barre.map((b) => ETICHETTE_SU_DUE_RIGHE[b.chiave] ?? [b.etichetta]),
        datasets: [{
            label: 'Compiti',
            data: barre.map((b) => b.valore),
            backgroundColor: barre.map((b) => (scelta && scelta !== b.chiave ? conAlfa(base[b.chiave], ATTENUATA) : base[b.chiave])),
            borderRadius: barre.map((_, i) => (grigi[i] > 0 ? PIATTO : TONDO)),
            borderSkipped: false,
            maxBarThickness: 56,
            stack: 'eta',
        }, {
            label: 'Senza scadenza',
            data: grigi,
            backgroundColor: barre.map((b) => (scelta && scelta !== chiaveSenzaScadenza(b.chiave) ? grigioAttenuato : grigio)),
            borderRadius: TONDO,
            borderSkipped: false,
            borderWidth: { top: 0, right: 0, left: 0, bottom: 2 },
            borderColor: colori.fondo ?? 'rgb(255, 255, 255)',
            maxBarThickness: 56,
            stack: 'eta',
        }],
    };
}

/** I dati del grafico «Per tipo»: le barre nel colore del testo, un po' trasparenti; i tipi con più compiti prima (l'ordine del server); la barra scelta piena, le altre attenuate. */
export function datiTipi(g: Grafici, colori: ColoriDeiGrafici, scelta: string | null) {
    return {
        labels: g.tipi.map((t) => t.etichetta),
        datasets: [{
            label: 'Compiti',
            data: g.tipi.map((t) => t.valore),
            backgroundColor: g.tipi.map((t) => (scelta === t.tipo ? colori.cifre : scelta ? conAlfa(colori.barre, ATTENUATA) : colori.barre)),
            borderRadius: 4,
            maxBarThickness: 16,
        }],
    };
}

type ClicSulGrafico = (evento: unknown, elementi: Array<{ index: number; datasetIndex?: number }>) => void;
/** Il clic su una barra: il suo indice e la serie (nel grafico per età, 1 è il pezzo a righe dei compiti senza scadenza). */
const alClic = (scegli: (indice: number, serie: number) => void): ClicSulGrafico => (_evento, elementi) => {
    if (elementi?.length) scegli(elementi[0].index, elementi[0].datasetIndex ?? 0);
};
const piuCompiti = (n: number): string => `${numero(n)} ${n === 1 ? 'compito' : 'compiti'}`;

/**
 * Le opzioni del grafico «Da quanto aspettano»: nessuna legenda e nessun riquadro al passaggio del mouse, le età su due righe in basso, cifre italiane, le
 * righe impilate sul rosso; un clic sceglie il pezzo della barra.
 */
export function opzioniEta(g: Grafici, colori: ColoriDeiGrafici, scegli: (indice: number, serie: number) => void) {
    return {
        responsive: true,
        maintainAspectRatio: false,
        animation: false as const,
        layout: { padding: { top: 20 } },
        onClick: alClic(scegli),
        plugins: {
            legend: { display: false },
            // Niente riquadro al passaggio del mouse (la 1007 del registro): copriva le barre vicine e rendeva difficile il clic. Il totale è sopra la barra, le
            // righe le spiega la chiave sotto il grafico, e il clic dice il pezzo scelto nel filtro sopra l'elenco.
            tooltip: { enabled: false },
        },
        scales: {
            x: {
                stacked: true,
                grid: { display: false },
                border: { display: false },
                ticks: { color: colori.testo, font: { size: PIXEL_ETICHETTE }, maxRotation: 0, autoSkip: false },
            },
            y: {
                stacked: true,
                beginAtZero: true,
                grid: { color: colori.griglia },
                border: { display: false },
                ticks: { color: colori.testo, font: { size: PIXEL_CIFRE }, precision: 0, callback: (v: number | string) => numero(Number(v)) },
            },
        },
    };
}

/** Le opzioni del grafico «Per tipo»: barre orizzontali, la cifra accanto, nessun asse dei valori né riquadro al passaggio del mouse, un clic sceglie il tipo. */
export function opzioniTipi(g: Grafici, colori: ColoriDeiGrafici, scegli: (indice: number) => void) {
    return {
        indexAxis: 'y' as const,
        responsive: true,
        maintainAspectRatio: false,
        animation: false as const,
        layout: { padding: { right: 32 } },
        onClick: alClic(scegli),
        plugins: {
            legend: { display: false },
            // Niente riquadro al passaggio del mouse (la 1007 del registro): la cifra è già accanto alla barra.
            tooltip: { enabled: false },
        },
        scales: {
            x: { display: false, beginAtZero: true },
            y: { grid: { display: false }, border: { display: false }, ticks: { color: colori.testo, font: { size: PIXEL_CIFRE }, autoSkip: false } },
        },
    };
}

/**
 * Il disegno delle cifre sulle barre: sopra le barre verticali, accanto a quelle orizzontali. Con i pezzi impilati (le righe sul rosso del grafico per età, la
 * 982 del registro delle decisioni) la cifra è il totale della barra, sopra il pezzo più alto.
 */
export function pluginCifre(orizzontale: boolean, colore: string) {
    return {
        id: 'cifre',
        afterDatasetsDraw(chart: { ctx: CanvasRenderingContext2D; data: { datasets: Array<{ data: number[] }> }; getDatasetMeta: (i: number) => { data: Array<{ x: number; y: number }> } }) {
            const ctx = chart.ctx;
            ctx.save();
            ctx.font = `600 ${PIXEL_CIFRE}px system-ui, sans-serif`;
            ctx.fillStyle = colore;
            ctx.textAlign = orizzontale ? 'left' : 'center';
            ctx.textBaseline = orizzontale ? 'middle' : 'bottom';
            const serie = chart.data.datasets.map((_, s) => s);
            chart.getDatasetMeta(0).data.forEach((barra, i) => {
                const totale = serie.reduce((somma, s) => somma + (chart.data.datasets[s].data[i] ?? 0), 0);
                const testo = numero(totale);
                if (orizzontale) {
                    ctx.fillText(testo, barra.x + 6, barra.y);
                } else {
                    // La cima della barra: il pezzo più alto con qualcosa dentro; senza niente, il fondo del primo.
                    const cime = serie.filter((s) => (chart.data.datasets[s].data[i] ?? 0) > 0).map((s) => chart.getDatasetMeta(s).data[i]?.y ?? barra.y);
                    ctx.fillText(testo, barra.x, (cime.length ? Math.min(...cime) : barra.y) - 4);
                }
            });
            ctx.restore();
        },
    };
}

/** La descrizione del grafico per età, per chi non lo vede; con i compiti senza scadenza, anche il pezzo a righe (la 982 del registro delle decisioni). */
export function descrizioneEta(g: Grafici): string {
    const parti = FASCE_DEL_GRAFICO.map((f) => {
        const n = g.eta.find((b) => b.chiave === f)?.valore ?? 0;

        return `${n === 0 ? 'nessuno' : numero(n)} ${FRASI_DESCRIZIONE[f]}`;
    });
    const grigi = FASCE_DEL_GRAFICO.map((f) => [f, g.eta.find((b) => b.chiave === f)?.senza_scadenza ?? 0] as const).filter(([, n]) => n > 0);
    const senza = grigi.length ? ` Senza scadenza: ${grigi.map(([f, n]) => `${numero(n)} ${arrivati(f, n)}`).join(', ')}.` : '';

    return `Compiti per data: ${parti.join(', ')}.${senza}`;
}

/** La descrizione del grafico per tipo, per chi non lo vede. */
export function descrizioneTipi(g: Grafici): string {
    return g.tipi.length ? `Compiti per tipo: ${g.tipi.map((t) => `${t.etichetta} ${numero(t.valore)}`).join(', ')}.` : 'Nessun compito aperto.';
}

/**
 * La riga sotto il grafico per età, una sola (la 982 del registro delle decisioni): che cosa è a righe (ciò che è da decidere, le segnalazioni aperte, i
 * bonifici da verificare e ciò che è da moderare, che non hanno una scadenza), con i numeri e la parola della chiave (la 984: «Senza scadenza: 13 segnalazioni e 11 da
 * moderare.»), e i compiti fra più di 30 giorni, che restano fuori dal grafico. Vuota se non c'è niente da dire.
 */
export function testoSottoIlGrafico(fuori: Grafici['fuori']): string {
    const daDecidere = fuori.da_decidere ?? 0;
    const segnalazioni = fuori.segnalazioni ?? 0;
    const daModerare = fuori.da_moderare ?? 0;
    const grigi: string[] = [];
    if (daDecidere > 0) grigi.push(`${numero(daDecidere)} da decidere`);
    if (segnalazioni > 0) grigi.push(`${numero(segnalazioni)} ${segnalazioni === 1 ? 'segnalazione' : 'segnalazioni'}`);
    if (fuori.bonifici > 0) grigi.push(`${numero(fuori.bonifici)} ${fuori.bonifici === 1 ? 'bonifico' : 'bonifici'}`);
    if (daModerare > 0) grigi.push(`${numero(daModerare)} da moderare`);
    const elenco = (parti: string[]) => (parti.length === 1 ? parti[0] : `${parti.slice(0, -1).join(', ')} e ${parti[parti.length - 1]}`);
    const inGrigio = grigi.length ? `Senza scadenza: ${elenco(grigi)}` : '';
    const oltre = fuori.oltre_30 > 0 ? `${piuCompiti(fuori.oltre_30)} fra più di 30 giorni` : '';
    if (inGrigio && oltre) return `${inGrigio}; fuori dal grafico, ${oltre}.`;
    if (inGrigio) return `${inGrigio}.`;
    if (oltre) return `${fuori.oltre_30 === 1 ? 'Non è' : 'Non sono'} nel grafico: ${oltre}.`;

    return '';
}

/**
 * La riga sotto il titolo del grafico per età, su una riga sola a ogni larghezza (la 979 del registro delle decisioni), come quella di «Per tipo»: che i compiti
 * senza una scadenza sono a righe lo dice la riga sotto il grafico (`testoSottoIlGrafico`).
 */
export const DESCRIZIONE_ETA = 'Un clic su una barra filtra.';

/** Le prop dell'elenco che una risposta a un compito cambia subito. */
export interface ElencoDellaPagina { tasks?: { data: RigaCompito[]; total?: number }; anteprima?: GruppoInAnteprima[]; gruppi?: Gruppi }

/**
 * L'elenco senza un compito, mentre la sua risposta va al server (l'aggiornamento ottimistico di Inertia, che lo rimette se il server rifiuta): via dalle
 * righe e dall'anteprima, con un numero in meno nel suo gruppo e nel totale; un gruppo dell'anteprima che resta senza compiti sparisce. Le card, le
 * linguette e i grafici li rimette a posto la risposta del server, che arriva subito dopo.
 */
export function senzaIlCompito(p: ElencoDellaPagina, id: number): ElencoDellaPagina {
    const riga = p.tasks?.data.find((r) => r.id === id) ?? p.anteprima?.flatMap((g) => g.righe).find((r) => r.id === id);
    if (!riga) return {};
    const fuori: ElencoDellaPagina = {};
    if (p.tasks) {
        fuori.tasks = { ...p.tasks, data: p.tasks.data.filter((r) => r.id !== id), ...(typeof p.tasks.total === 'number' ? { total: Math.max(0, p.tasks.total - 1) } : {}) };
    }
    if (p.anteprima) {
        fuori.anteprima = p.anteprima
            .map((g) => (g.gruppo === riga.gruppo ? { ...g, numero: Math.max(0, g.numero - 1), righe: g.righe.filter((r) => r.id !== id) } : g))
            .filter((g) => g.numero > 0);
    }
    const nelGruppo = p.gruppi?.[riga.gruppo];
    if (p.gruppi && typeof nelGruppo === 'number') fuori.gruppi = { ...p.gruppi, [riga.gruppo]: Math.max(0, nelGruppo - 1) };

    return fuori;
}

/** Il compito delle email ferme non porta a una pagina: «Scegli quali mandare» apre la finestra con l'elenco, nell'Action inbox. */
export const siApreNellaFinestra = (r: Pick<RigaCompito, 'type'>): boolean => r.type === 'email_ferme';
