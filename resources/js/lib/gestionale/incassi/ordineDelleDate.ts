// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * I versamenti nell'ordine delle date (1.13.0-beta.4, Coda 1092, decisioni 1377, 1380 e 1381): le parole del riquadro del modulo dell'incasso, della
 * finestra «Rimetti in ordine», della casella dello storno e del controllo in «Incassi rate».
 *
 * Il calcolo è del server (`OrdineDelleDate::proposta`): qui solo le frasi. Le cifre arrivano in centesimi, le date `aaaa-mm-gg`.
 */

import { giornoItaliano } from '@/lib/giorno';

/** Una rata come la proposta la nomina, con quanto il versamento ci mette (centesimi). */
export interface RataDellaProposta {
    rata_id: number;
    numero: number;
    descrizione: string;
    scadenza: string;
    gestione_id: number;
    gestione: string;
    importo: number;
}

/** Un versamento registrato che si annulla e si registra di nuovo su altre rate. */
export interface VoceSpostata {
    scrittura_id: number;
    protocollo: string;
    data: string;
    importo: number;
    prima: RataDellaProposta[];
    dopo: RataDellaProposta[];
    parte_in_piu_prima: number;
    parte_in_piu_dopo: number;
    gestioni_prima: string[];
    gestioni_dopo: string[];
    cambia_gestione: boolean;
}

/** Un versamento che resta dove è, con il perché. */
export interface VoceFerma {
    scrittura_id: number;
    protocollo: string;
    data: string;
    importo: number;
    perche: string;
    rate: Array<{ rata_id: number; numero: number; importo: number }>;
}

/** Una rata che cambia il giorno in cui risulta pagata, con i giorni di ritardo prima e dopo (null: non risulta pagata). */
export interface GiorniDellaRata {
    rata_id: number;
    numero: number;
    descrizione: string;
    scadenza: string;
    pagata_prima: string | null;
    pagata_dopo: string | null;
    ritardo_prima: number | null;
    ritardo_dopo: number | null;
}

/** La proposta di «Rimetti in ordine», come la manda il server. */
export interface PropostaOrdine {
    persona: { id: number; nome: string };
    nuovo: { data: string; importo: number; rate: RataDellaProposta[] } | null;
    spostati: VoceSpostata[];
    restano: VoceFerma[];
    rate: GiorniDellaRata[];
    gestioni: string[];
    impronta: string | null;
    /** Gli interessi di mora già addebitati e la cifra con l'ordine giusto (1380 (4)); solo nella finestra, e solo se la cifra cambia. */
    interessi?: { al: string; registrati: number; con_l_ordine: number } | null;
}

/** La scelta del riquadro del modulo: rimettere in ordine, o dichiarare il versamento sulle rate di oggi. */
export type SceltaOrdineDate = 'rimetti' | 'indicata_dal_versante' | 'scelta_amministratore';

export const SCELTE_ORDINE_DATE: ReadonlyArray<{ valore: SceltaOrdineDate; titolo: string }> = [
    { valore: 'rimetti', titolo: 'Rimetti in ordine' },
    { valore: 'indicata_dal_versante', titolo: 'Indicata da chi ha versato' },
    { valore: 'scelta_amministratore', titolo: 'Scelta da te' },
];

/** «Rata 1», o la descrizione per la rata 0 (il pregresso) e gli addebiti senza numero. */
export function nomeRata(r: { numero: number; descrizione?: string }): string {
    return r.numero > 0 ? `Rata ${r.numero}` : (r.descrizione || 'Pregresso');
}

/** «Rata 1», «Rata 1 e Rata 2», «Rata 1, Rata 2 e Rata 3». */
export function nomiDelleRate(rate: Array<{ numero: number; descrizione?: string }>): string {
    const nomi = rate.map(nomeRata);
    if (nomi.length <= 1) return nomi[0] ?? '';

    return `${nomi.slice(0, -1).join(', ')} e ${nomi[nomi.length - 1]}`;
}

/** Come sopra, con la minuscola, dentro una frase: «la rata 1», «la rata 1 e la rata 2». */
function leRate(rate: Array<{ numero: number; descrizione?: string }>): string {
    const nomi = rate.map((r) => (r.numero > 0 ? `la rata ${r.numero}` : `«${r.descrizione || 'Pregresso'}»`));
    if (nomi.length <= 1) return nomi[0] ?? '';

    return `${nomi.slice(0, -1).join(', ')} e ${nomi[nomi.length - 1]}`;
}

/** Con la preposizione articolata: «sulla rata 11», «sulle rate 11 e 12», «alla rata 11»; con una rata senza numero, «su «Pregresso»». */
function conLeRate(prep: 'su' | 'a', rate: Array<{ numero: number; descrizione?: string }>): string {
    const numeri = rate.map((r) => r.numero);
    if (numeri.length > 0 && numeri.every((n) => n > 0)) {
        const elenco = numeri.length === 1 ? String(numeri[0]) : `${numeri.slice(0, -1).join(', ')} e ${numeri[numeri.length - 1]}`;
        const una = numeri.length === 1;

        return `${prep === 'su' ? (una ? 'sulla' : 'sulle') : (una ? 'alla' : 'alle')} ${una ? 'rata' : 'rate'} ${elenco}`;
    }

    return `${prep} ${leRate(rate)}`;
}

/** Il giorno corto delle frasi del riquadro («25/02»): l'anno lo dice già il titolo. */
const giornoCorto = (data: string) => giornoItaliano(data).slice(0, 5);

/** Il titolo del riquadro del modulo: «Ugo ha un versamento registrato con una data dopo il 20/01/2026». */
export function titoloDellOrdine(p: PropostaOrdine, data: string): string {
    const n = p.spostati.length;

    return `${p.persona.nome} ha ${n === 1 ? 'un versamento registrato' : `${n} versamenti registrati`} con una data dopo il ${giornoItaliano(data)}`;
}

/**
 * La riga sotto il titolo: che cosa paga questo versamento nell'ordine delle date, e che cosa succede a quelli dopo. «Nell'ordine delle date questo
 * versamento paga la rata 10, e quello del 25/01 passa alla rata 11.»
 */
export function fraseDellOrdine(p: PropostaOrdine): string {
    const paga = p.nuovo && p.nuovo.rate.length > 0 ? `Nell'ordine delle date questo versamento paga ${leRate(p.nuovo.rate)}` : 'Nell\'ordine delle date';
    if (p.spostati.length === 1) {
        const v = p.spostati[0];
        const dove = v.dopo.length > 0 ? `passa ${conLeRate('a', v.dopo)}` : 'diventa credito';

        return `${paga}, e quello del ${giornoCorto(v.data)} ${dove}.`;
    }

    return `${paga}, e ${p.spostati.length} versamenti dopo cambiano rata.`;
}

/** La spiegazione di «Rimetti in ordine» sotto la scelta, nel modulo. */
export function spiegazioneRimetti(p: PropostaOrdine): string {
    if (p.spostati.length === 1) {
        const v = p.spostati[0];

        return `Annulla il versamento del ${giornoCorto(v.data)} e lo registra di nuovo ${v.dopo.length > 0 ? conLeRate('su', v.dopo) : 'nell\'ordine delle date'}: stessa data, stessa cifra, ricevuta nuova.`;
    }

    return `Annulla i ${p.spostati.length} versamenti dopo e li registra di nuovo nell'ordine delle date: stesse date, stesse cifre, ricevute nuove.`;
}

/** Sotto «Indicata da chi ha versato» e «Scelta da te»: dove va il versamento senza rimettere in ordine. */
export const SPIEGAZIONE_SULLE_RATE_DI_OGGI = 'Questo versamento va sulle rate aperte oggi, e niente si sposta.';

/** «Rata 10 → Rata 11», con la parte in più che diventa credito. */
export function daA(v: VoceSpostata, euro: (centesimi: number) => string): { da: string; a: string } {
    const conCredito = (rate: RataDellaProposta[], piu: number) => {
        const nomi = nomiDelleRate(rate);
        const credito = piu > 0 ? `${euro(piu)} a credito` : '';

        return [nomi, credito].filter(Boolean).join(' + ') || '—';
    };

    return { da: conCredito(v.prima, v.parte_in_piu_prima), a: conCredito(v.dopo, v.parte_in_piu_dopo) };
}

/** La ricevuta nella finestra: quella nuova dice quale sostituisce, e quella vecchia non va fra le annullate da comunicare (1380 (3)). */
export function fraseDelleRicevute(p: PropostaOrdine): string | null {
    if (p.spostati.length === 0) return null;
    if (p.spostati.length === 1) {
        const v = p.spostati[0];

        return `La ricevuta nuova dice «Sostituisce la ricevuta ${v.protocollo} del ${giornoItaliano(v.data)}: è cambiata solo la rata pagata».`;
    }

    return 'Ogni ricevuta nuova dice quale ricevuta sostituisce: è cambiata solo la rata pagata.';
}

/** Il cambio di gestione: «Il versamento del 15/03 passa dall'Ordinaria 2027 al Riscaldamento 2026/2027: cambiano gli incassi delle due gestioni.» */
export function fraseDelleGestioni(p: PropostaOrdine): string | null {
    const cambiano = p.spostati.filter((v) => v.cambia_gestione);
    if (cambiano.length === 0) return null;
    const frasi = cambiano.map((v) => `Il versamento del ${giornoCorto(v.data)} passa da ${v.gestioni_prima.join(' e ') || 'nessuna gestione'} a ${v.gestioni_dopo.join(' e ') || 'nessuna gestione'}`);

    return `${frasi.join('; ')}: cambiano gli incassi di ${p.gestioni.length === 2 ? 'tutte e due le gestioni' : 'quelle gestioni'}.`;
}

/**
 * Gli interessi di mora nella finestra: i giorni di ritardo che cambiano e, se ci sono interessi già addebitati che con l'ordine giusto darebbero un'altra
 * cifra, le due cifre e come cambiarli (1380 (4): non si toccano da soli). Null se niente cambia.
 */
export function fraseDegliInteressi(p: PropostaOrdine, euro: (centesimi: number) => string): string | null {
    const giorni = p.rate
        .filter((r) => r.ritardo_prima !== null && r.ritardo_dopo !== null && r.ritardo_prima !== r.ritardo_dopo)
        .map((r) => `${r.numero > 0 ? `la rata ${r.numero}` : `«${r.descrizione}»`} risulta pagata con ${r.ritardo_dopo} ${r.ritardo_dopo === 1 ? 'giorno' : 'giorni'} di ritardo, non ${r.ritardo_prima}`);
    const parti: string[] = [];
    if (giorni.length > 0) parti.push(`${giorni.join('; ')}.`);
    if (p.interessi) {
        parti.push(`Gli interessi già addebitati a ${p.persona.nome} al ${giornoItaliano(p.interessi.al)}, ${euro(p.interessi.registrati)}, con l'ordine giusto sarebbero `
            + `${euro(p.interessi.con_l_ordine)}: per cambiarli, annulla l'addebito e rifai la proposta in «Interessi di mora».`);
    }
    if (parti.length === 0) return null;
    const testo = parti.join(' ');

    return `Interessi di mora: ${testo.charAt(0).toLowerCase()}${testo.slice(1)}`;
}

/** La riga del controllo per una persona: «25/01/2027 · € 300,00 · Rata 10 → Rata 11 · uno resta dove è». */
export function rigaDelControllo(p: PropostaOrdine, euro: (centesimi: number) => string): string {
    const parti = p.spostati.length === 1
        ? (() => {
            const v = p.spostati[0];
            const { da, a } = daA(v, euro);

            return [giornoItaliano(v.data), euro(v.importo), `${da} → ${a}`];
        })()
        : [`${p.spostati.length} versamenti cambiano rata`, `dal ${giornoItaliano(p.spostati[0].data)}`];
    if (p.restano.length > 0) parti.push(p.restano.length === 1 ? 'uno resta dove è' : `${p.restano.length} restano dove sono`);

    return parti.join(' · ');
}

/** Il badge del riquadro del controllo: «1 persona», «2 persone». */
export const quantePersone = (n: number) => (n === 1 ? '1 persona' : `${n} persone`);

/** La casella dello storno: «Rimetti in ordine anche i versamenti dopo», con una riga per versamento. */
export const CASELLA_DELLO_STORNO = 'Rimetti in ordine anche i versamenti dopo';
