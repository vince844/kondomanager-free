// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le parole dell'invio per email della stampa del riporto: le scelte di chi la riceve, l'ultimo invio di una persona, l'avviso dei saldi non ancora in un
 * piano, e le forme delle risposte del server (`InvioDellaStampaDelRiporto`). Le regole stanno nel server; il tetto, l'esito e le frasi degli errori sono
 * quelli dell'invio dei fogli del conguaglio, qui ripresi.
 */
import { quando } from '@/lib/gestionale/lettere/lettere';

export { email, fraseDellErroreDiInvio, partonoOra, persone, testoEsito, testoTetto } from '@/lib/gestionale/rendiconto/invioDeiFogli';

/** Le quattro rotte della finestra, come le dà la strada della chiusura. */
export interface IndirizziDellaStampaDelRiporto { opzioni: string; anteprima: string; invia: string; pdf: string }

export type ChiRiceve = 'con_riporto' | 'tutte' | 'a_debito' | 'a_credito' | 'con_email';

/** Le scelte di chi riceve la stampa, nell'ordine del menu; la prima è quella di partenza. */
export const SCELTE_DI_CHI_RICEVE: Array<{ valore: ChiRiceve; nome: string }> = [
    { valore: 'con_riporto', nome: 'Chi ha qualcosa che passa' },
    { valore: 'tutte', nome: 'Tutti i condòmini' },
    { valore: 'a_debito', nome: 'Chi è a debito' },
    { valore: 'a_credito', nome: 'Chi è a credito' },
    { valore: 'con_email', nome: 'Chi ha un indirizzo' },
];

export type Conteggi = Record<ChiRiceve, number>;

/** La voce del menu: il nome con quante persone ha la scelta. */
export function voceDelMenu(s: { valore: ChiRiceve; nome: string }, conteggi: Partial<Conteggi> | null | undefined): string {
    const n = conteggi?.[s.valore];

    return n === undefined ? s.nome : `${s.nome} (${n})`;
}

/** Sotto il menu: che cosa vuol dire la scelta, in una riga. */
export const AIUTO_DELLA_SCELTA: Record<ChiRiceve, string> = {
    con_riporto: 'Chi ha qualcosa che passa nel nuovo esercizio o una rata dell\'anno approvato ancora da pagare.',
    tutte: 'Una pagina per ogni condòmino, anche per chi non ha niente che passa.',
    a_debito: 'Chi deve in tutto, fra ciò che passa e ciò che resta da pagare sulle rate.',
    a_credito: 'Chi ha un credito in tutto: gli sarà scalato.',
    con_email: 'Tutti i condòmini che hanno almeno un indirizzo email.',
};

/** Il testo di partenza dell'oggetto e dei campi: lo stesso del server. */
export const FRASE_CAMPI = 'Nell\'oggetto e nel testo puoi usare [nome], [condominio] ed [esercizio]: si riempiono per ogni persona.';

/** Sotto il testo: che cosa ogni email dice sempre, fuori dal testo che si cambia. */
export const FRASE_FISSA = 'In fondo a ogni email, sempre: il giorno e l\'ora in cui il foglio è stato preparato. La rata e la scadenza, se ci sono, sono quelle di quel giorno.';

export const FRASE_CONSERVATO = 'Il programma conserva il PDF di ogni foglio partito, con la sua impronta: è la prova di che cosa è partito.';

/** Dopo un invio riuscito la finestra spegne il pulsante: un secondo clic non manda di nuovo le stesse stampe. */
export const FRASE_FATTO = 'Fatto. Per un altro invio rifai l\'anteprima.';

/** In testa alla finestra, finché ci sono saldi del riporto che nessun piano ha preso. */
export function avvisoDeiSaldiSenzaPiano(quandoSenzaPiano: string | null | undefined): string {
    return `Il foglio dirà «${quandoSenzaPiano ?? 'con le rate del nuovo esercizio'}». Se prima rendi incassabili i saldi, dirà la rata e la scadenza.`;
}

export interface RigaDellInvioDellaStampa { id: number; destinatario: string | null; tipo: string | null; stato: string; quando: string; errore: string | null }

export interface UltimoInvioDellaStampa { quando: string; stato: 'inviato' | 'in_coda' | 'non_partito' | 'in_parte'; righe: RigaDellInvioDellaStampa[] }

const dentroLaFrase = (errore: string): string => {
    const t = errore.trim().replace(/\.$/, '');

    return t.charAt(0).toLowerCase() + t.slice(1);
};

/** Lo stato di un indirizzo dell'ultimo invio, in parole. */
function testoRiga(r: RigaDellInvioDellaStampa): string {
    switch (r.stato) {
        case 'inviata':
            return `inviata${r.destinatario ? ` a ${r.destinatario}` : ''} il ${quando(r.quando)}`;
        case 'in_coda':
            return `in coda${r.destinatario ? `, per ${r.destinatario}` : ''}`;
        default:
            return `non partita${r.destinatario ? `, per ${r.destinatario}` : ''}${r.errore ? `: ${dentroLaFrase(r.errore)}` : ''}`;
    }
}

/**
 * L'ultimo invio di una persona, accanto al suo nome: «Stampa inviata il 12/12/2026 alle 11:00, consegna non provata.», «in coda», «non partita: …», e per un
 * invio in parte lo stato di ogni indirizzo. Per l'email il programma sa solo che il server l'ha accettata: mai «consegnata» né «ricevuta».
 */
export function testoUltimoInvio(u: UltimoInvioDellaStampa | null | undefined): string | null {
    if (!u) {
        return null;
    }
    switch (u.stato) {
        case 'inviato':
            return `Stampa inviata il ${quando(u.quando)}, consegna non provata.`;
        case 'in_coda':
            return `Stampa in coda dal ${quando(u.quando)}.`;
        case 'non_partito': {
            const errore = u.righe.find((r) => r.errore)?.errore;

            return `Stampa non partita il ${quando(u.quando)}${errore ? `: ${dentroLaFrase(errore)}` : ''}.`;
        }
        default:
            return `Stampa inviata in parte: ${u.righe.map(testoRiga).join('; ')}.`;
    }
}

/** Il PDF delle persone di una scelta, o di una persona sola. */
export function indirizzoDelPdf(base: string, chi: ChiRiceve, persona?: number): string {
    const sep = base.includes('?') ? '&' : '?';

    return persona === undefined ? `${base}${sep}chi=${chi}` : `${base}${sep}persone[]=${persona}`;
}

/** «Bianchi, Rossi e Verdi». */
export function elencoDiNomi(nomi: string[]): string {
    if (nomi.length <= 1) {
        return nomi.join('');
    }

    return `${nomi.slice(0, -1).join(', ')} e ${nomi[nomi.length - 1]}`;
}

/** Le righe della finestra «Annulla l'approvazione» su chi ha già ricevuto la stampa; vuoto se nessuno. */
export function righeDiChiLHaRicevuta(r: { partita: string[]; in_coda: string[] } | null | undefined): string[] {
    const righe: string[] = [];
    if (r?.partita.length) {
        righe.push(`La stampa del riporto è già partita a: ${elencoDiNomi(r.partita)}.`);
    }
    if (r?.in_coda.length) {
        righe.push(`È in coda per: ${elencoDiNomi(r.in_coda)}.`);
    }

    return righe;
}
