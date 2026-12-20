// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le parole dell'esito di un'importazione: i conti di ogni riga, le cose da controllare con i loro nomi, ciò che sparisce annullando.
 *
 * Gli avvisi arrivano come li raggruppa «Da controllare» (`ControlliPostImport::perLotto()`): una voce per tipo, con lo stato di oggi. Qui si
 * decide solo a quale riga appartengono e come si leggono.
 */

export interface PrerequisitoMancante { codice: string; cosa_manca: string; rimedio: string }
export interface RilievoEsito { messaggio: string; rimedio: string | null; riga: number | null }

export interface RigaRapporto {
    livello: string;
    etichetta: string;
    creati: number;
    uniti: number;
    saltati: number;
    riuscito: boolean;
    gia_a_posto: boolean;
    /** Saltato perché il dato non c'era: è un'assenza dichiarata, non un guasto. */
    saltato: boolean;
    /** I saldi lasciati fuori con «Importa senza i saldi»: il perché e il rimedio stanno nei prerequisiti. */
    per_scelta?: boolean;
    prerequisiti_mancanti: PrerequisitoMancante[];
    rilievi: RilievoEsito[];
    /** Gli avvisi del livello come li scrive il rapporto, con il codice: servono per le cifre diverse dei saldi (Coda 1040). */
    avvisi?: { codice?: string; messaggio: string; rimedio: string | null; riga: number | null }[];
}

/** I saldi che non sono entrati perché la posizione aveva già un'altra cifra (Coda 1040): «completo» o «già in archivio» direbbero che è tutto dentro. */
export const CIFRE_DIVERSE = ['saldi.posto_gia_occupato', 'saldi.posto_occupato_nell_in_corso'];
export const conCifreDiverse = (l: RigaRapporto) => (l.avvisi ?? []).some((a) => CIFRE_DIVERSE.includes(a.codice ?? ''));

/** Perché una riga dei file non ha creato niente (`SaltatiDelLotto`): c'era già, era ripetuta nei file, non è entrata. */
export interface Saltati { gia: number; ripetuti: number; fuori: number }

export interface Controllo {
    chiave: string;
    livello: string;
    codice: string;
    /** La frase viva di chi ricontrolla da solo, oppure quella del giorno dell'importazione. */
    titolo: string;
    messaggi: string[];
    rimedio: string | null;
    quante: number;
    /** Quante ne restano oggi, se c'è chi lo sa contare. */
    rimaste: number | null;
    stato: 'aperto' | 'risolto' | 'superato' | 'spuntato' | 'messo_da_parte' | 'nota';
    destinazione: { etichetta: string; url: string } | null;
}

export interface VoceEsito { chiave: string; riga: string; titolo: string; nomi: string[]; altre: string[]; testo: string | null; destinazione: Controllo['destinazione'] }

/** Le otto righe, nell'ordine in cui si scrivono. */
export const RIGHE: [chiave: string, titolo: string][] = [
    ['condominio', 'Condominio'], ['esercizi', 'Esercizi'], ['capitoli', 'Capitoli di spesa'], ['soggetti', 'Persone'],
    ['unita', 'Unità immobiliari'], ['titolarita', 'Chi possiede cosa'], ['tabelle', 'Tabelle millesimali'], ['saldi', 'Saldi di apertura'],
];

const MASCHILE = ['condominio', 'esercizi', 'titolarita', 'saldi'];
const scegli = (n: number, uno: string, piu: string) => (n === 1 ? uno : piu);
/** «nuova» o «nuovi»: l'accordo con la cosa contata. */
const accorda = (livello: string, n: number, radice: string) => radice + (MASCHILE.includes(livello) ? scegli(n, 'o', 'i') : scegli(n, 'a', 'e'));
const ceraGia = (n: number) => scegli(n, 'c\'era già', 'c\'erano già');

/** I conti di una riga in parole, solo quelli che ci sono: gli zeri non si scrivono. */
export function conti(l: RigaRapporto, s: Saltati = { gia: 0, ripetuti: 0, fuori: 0 }): string {
    const k = l.livello;

    if (k === 'condominio' || k === 'esercizi') {
        if (l.creati) return l.creati === 1 ? 'nuovo' : `${l.creati} nuovi`;
        if (l.uniti) return 'c\'era già, aggiornato';

        return l.saltati > 1 ? `${l.saltati} c'erano già` : l.saltati ? 'c\'era già' : '';
    }

    const nuovi = k === 'capitoli' ? `${scegli(l.creati, 'voce', 'voci')} ${accorda(k, l.creati, 'nuov')}`
        : k === 'titolarita' ? `${scegli(l.creati, 'legame', 'legami')} ${accorda(k, l.creati, 'nuov')}`
            : k === 'saldi' ? accorda(k, l.creati, 'entrat') : accorda(k, l.creati, 'nuov');

    return [
        l.creati ? `${l.creati} ${nuovi}` : '',
        l.uniti ? `${l.uniti} ${accorda(k, l.uniti, 'aggiornat')}` : '',
        s.gia ? `${s.gia} ${ceraGia(s.gia)}` : '',
        s.ripetuti ? `${s.ripetuti} ${accorda(k, s.ripetuti, 'ripetut')} nei file` : '',
        s.fuori ? `${s.fuori} non ${accorda(k, s.fuori, 'entrat')}` : '',
    ].filter(Boolean).join(', ');
}

/** A quale riga appartiene un avviso: lo dice il suo nome, non il file in cui è stato letto («la quota sta nelle note» nasce leggendo le persone). */
const RIGA_DEL_CODICE: Record<string, string> = {
    condominio: 'condominio', esercizi: 'esercizi', esercizio: 'esercizi', capitolo: 'capitoli', capitoli: 'capitoli', soggetto: 'soggetti', soggetti: 'soggetti',
    unita: 'unita', titolarita: 'titolarita', tabella: 'tabelle', tabelle: 'tabelle', saldi: 'saldi', saldo: 'saldi', riparto: 'saldi',
};

/** Gli avvisi che nascono uno per riga e dicono tutti la stessa cosa: una frase sola, e sotto i nomi. */
const INSIEME: Record<string, (n: number) => string> = {
    'soggetto.cf_mancante': (n) => `${n} persone non hanno il codice fiscale.`,
    'tabella.parziale': (n) => `${n} tabelle riguardano solo una parte delle unità.`,
};

const primaFrase = (t: string) => /^.+?[.!?](?=\s|$)/.exec(t)?.[0] ?? t;

/** `presenti`: le parti di cui il rapporto parla. Se quella giusta non c'è (ci si è fermati prima), la cosa sta dov'è stata letta: nessuna resta contata e nascosta. */
export function voce(c: Controllo, presenti: string[]): VoceEsito {
    const sua = RIGA_DEL_CODICE[c.codice.split('.')[0]] ?? c.livello;
    const messaggi = c.messaggi.length ? c.messaggi : [c.titolo];
    const nomi = [...new Set(messaggi.map((m) => /«([^»]+)»/.exec(m)?.[1]?.replace(/\s+/g, ' ').trim()).filter(Boolean))] as string[];
    const insieme = INSIEME[c.codice] && nomi.length > 1 ? INSIEME[c.codice](nomi.length) : null;
    const allora = insieme ? nomi.length : Number(/^\d+/.exec(messaggi[0])?.[0] ?? 1);
    // Se da allora qualcosa è cambiato, le frasi e i nomi di quel giorno non valgono più: si legge quella viva.
    const cambiato = c.rimaste !== null && c.rimaste !== allora;
    const comune = { chiave: c.chiave, riga: presenti.includes(sua) ? sua : c.livello, destinazione: c.destinazione };

    if (cambiato) return { ...comune, titolo: primaFrase(c.titolo), nomi: [], altre: [], testo: c.rimedio };
    if (insieme) return { ...comune, titolo: insieme, nomi, altre: [], testo: c.rimedio };

    return { ...comune, titolo: messaggi[0], nomi: [], altre: messaggi.slice(1), testo: c.rimedio };
}

const SPARISCE: Record<string, [uno: string, piu: string]> = {
    esercizi: ['esercizio', 'esercizi'], capitoli: ['voce di spesa', 'voci di spesa'], soggetti: ['persona', 'persone'], unita: ['unità', 'unità'],
    titolarita: ['legame fra persone e unità', 'legami fra persone e unità'], tabelle: ['tabella millesimale', 'tabelle millesimali'],
    saldi: ['saldo di apertura', 'saldi di apertura'],
};

/** Che cosa sparisce annullando, con i numeri. Il condominio non c'è: è il soggetto della frase, non uno degli addendi. */
export const sparisce = (conteggi: Record<string, number>): string[] => Object.entries(conteggi)
    .filter(([livello]) => livello !== 'condominio')
    .map(([livello, n]) => `${n} ${SPARISCE[livello] ? scegli(n, ...SPARISCE[livello]) : livello}`);

/** Un'importazione fatta dopo nello stesso condominio, come la manda `AnnullamentoImportazione::importazioniDopo()`. */
export interface FattaDopo { giorno: string | null; ora: string | null; conteggi: Record<string, number> }

/**
 * Le importazioni fatte dopo nello stesso condominio, nella finestra «Annulla l'importazione» (decisione 1445 (1)): con il condominio sparisce anche
 * ciò che hanno portato, e la finestra lo dice con il giorno, l'ora e i numeri. Senza importazioni dopo, niente.
 */
export function fatteDopo(dopo: FattaDopo[]): { titolo: string; righe: string[] } | null {
    if (!dopo.length) return null;

    return {
        titolo: dopo.length === 1
            ? 'Sparisce anche ciò che ha portato l\'importazione fatta dopo in questo condominio:'
            : `Sparisce anche ciò che hanno portato le ${dopo.length} importazioni fatte dopo in questo condominio:`,
        righe: dopo.map((d) => `${d.giorno ? `il ${d.giorno}${d.ora ? ` alle ${d.ora}` : ''}: ` : ''}${sparisce(d.conteggi).join(', ') || 'niente di nuovo'}`),
    };
}
